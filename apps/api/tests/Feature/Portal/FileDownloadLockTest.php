<?php

namespace Tests\Feature\Portal;

use App\Models\Client;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Project;
use App\Models\ProjectFile;
use App\Models\Role;
use App\Models\User;
use App\Models\WorkspaceAuditLog;
use App\Support\Tenant;
use App\Support\WorkspaceAudit;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** AP-4 payment download lock (DEC-042, BE-036). */
class FileDownloadLockTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        Storage::fake('local');
    }

    private function as(User $user): static
    {
        return $this->withFreshToken($this->boundTokenFor($user));
    }

    private function asPortal(User $user): static
    {
        return $this->withFreshToken($this->boundTokenFor($user, 'portal'));
    }

    /** @return array{User, User, Project, ProjectFile, ProjectFile} owner, portal, project, v1, v2 */
    private function fixture(): array
    {
        $owner = $this->makeMembershipUser([Role::OWNER]);
        $client = Client::factory()->create(['agency_id' => $owner->agency_id]);
        $portal = $this->makePortalIdentity($owner->agency_id, $client->id);
        $project = Project::factory()->create([
            'agency_id' => $owner->agency_id, 'client_id' => $client->id,
            'status' => Project::STATUS_IN_PROGRESS,
            'project_manager_id' => $owner->id,
        ]);
        Storage::disk('local')->put('deliverable-v1.pdf', 'V1');
        Storage::disk('local')->put('deliverable-v2.pdf', 'V2');
        $v1 = ProjectFile::factory()->create([
            'agency_id' => $owner->agency_id, 'project_id' => $project->id,
            'uploaded_by' => $owner->id, 'uploader_kind' => 'staff',
            'original_name' => 'deliverable.pdf', 'stored_path' => 'deliverable-v1.pdf',
            'client_visible' => true, 'version_number' => 1,
        ]);
        $v1->forceFill(['version_group_id' => $v1->id])->save();
        $v2 = ProjectFile::factory()->create([
            'agency_id' => $owner->agency_id, 'project_id' => $project->id,
            'uploaded_by' => $owner->id, 'uploader_kind' => 'staff',
            'original_name' => 'deliverable.pdf', 'stored_path' => 'deliverable-v2.pdf',
            'client_visible' => true, 'version_number' => 2,
            'version_group_id' => $v1->id,
        ]);

        return [$owner, $portal, $project, $v1, $v2];
    }

    private function invoice(Project $project, User $owner, string $status, float $total): Invoice
    {
        return Invoice::factory()->create([
            'agency_id' => $owner->agency_id,
            'client_id' => $project->client_id,
            'project_id' => $project->id,
            'status' => $status,
            'sent_at' => $status === Invoice::STATUS_DRAFT ? null : now(),
            'paid_at' => $status === Invoice::STATUS_PAID ? now() : null,
            'subtotal' => $total, 'tax_amount' => 0, 'total' => $total,
        ]);
    }

    public function test_armed_lock_blocks_client_download_until_project_invoices_are_paid(): void
    {
        [$owner, $portal, $project, $v1, $v2] = $this->fixture();
        $invoice = $this->invoice($project, $owner, Invoice::STATUS_SENT, 1000);
        // Draft and cancelled invoices never hold the lock.
        $this->invoice($project, $owner, Invoice::STATUS_DRAFT, 500);
        $this->invoice($project, $owner, Invoice::STATUS_CANCELLED, 500);

        // Arm from the current version row: whole group locks.
        $this->as($owner)
            ->patchJson("/api/v1/projects/{$project->id}/files/{$v2->id}", ['download_locked' => true])
            ->assertOk()
            ->assertJsonPath('data.download_locked', true)
            ->assertJsonPath('data.download_lock.effective_locked', true)
            ->assertJsonPath('data.download_lock.reason', 'outstanding_invoices')
            ->assertJsonPath('data.download_lock.outstanding_invoices.0.number', $invoice->number)
            ->assertJsonPath('data.download_lock.outstanding_invoices.0.balance_due', 1000);
        $this->assertTrue((bool) $v1->refresh()->download_locked);

        // Client still sees the file with its lock state...
        $this->asPortal($portal)->getJson("/api/v1/portal/projects/{$project->id}/files")
            ->assertOk()
            ->assertJsonPath('data.0.download_lock.effective_locked', true);

        // ...but both versions refuse the download, staff do not.
        $this->asPortal($portal)
            ->getJson("/api/v1/portal/projects/{$project->id}/files/{$v2->id}/download")
            ->assertForbidden()
            ->assertJsonPath('error.code', 'FILE_DOWNLOAD_LOCKED')
            ->assertJsonPath('error.details.outstanding_invoices.0.number', $invoice->number);
        $this->asPortal($portal)
            ->get("/api/v1/portal/projects/{$project->id}/files/{$v1->id}/download")
            ->assertForbidden();
        $this->as($owner)->get("/api/v1/projects/{$project->id}/files/{$v2->id}/download")
            ->assertOk();

        // A partial payment keeps the lock closed with the rest owed.
        Payment::factory()->create([
            'agency_id' => $owner->agency_id, 'invoice_id' => $invoice->id,
            'amount' => 400, 'recorded_by' => $owner->id,
        ]);
        $this->asPortal($portal)
            ->getJson("/api/v1/portal/projects/{$project->id}/files/{$v2->id}/download")
            ->assertForbidden()
            ->assertJsonPath('error.details.outstanding_invoices.0.balance_due', 600);

        // Paying in full opens the armed lock by itself.
        Payment::factory()->create([
            'agency_id' => $owner->agency_id, 'invoice_id' => $invoice->id,
            'amount' => 600, 'recorded_by' => $owner->id,
        ]);
        $invoice->forceFill(['status' => Invoice::STATUS_PAID, 'paid_at' => now()])->save();
        $this->asPortal($portal)
            ->get("/api/v1/portal/projects/{$project->id}/files/{$v2->id}/download")
            ->assertOk();
        $this->asPortal($portal)->getJson("/api/v1/portal/projects/{$project->id}/files")
            ->assertOk()
            ->assertJsonPath('data.0.download_lock.effective_locked', false)
            ->assertJsonPath('data.0.download_lock.reason', 'payment_complete');
    }

    public function test_manual_unlock_is_audited_and_history_records_lock_events(): void
    {
        [$owner, $portal, $project, $v1, $v2] = $this->fixture();
        $this->invoice($project, $owner, Invoice::STATUS_SENT, 1000);

        $this->as($owner)
            ->patchJson("/api/v1/projects/{$project->id}/files/{$v2->id}", ['download_locked' => true])
            ->assertOk();
        // Manual unlock while money is still owed.
        $this->as($owner)
            ->patchJson("/api/v1/projects/{$project->id}/files/{$v2->id}", ['download_locked' => false])
            ->assertOk()
            ->assertJsonPath('data.download_lock.effective_locked', false)
            ->assertJsonPath('data.download_lock.reason', 'not_locked');
        $this->asPortal($portal)
            ->get("/api/v1/portal/projects/{$project->id}/files/{$v2->id}/download")
            ->assertOk();

        $logs = Tenant::bypass(fn () => WorkspaceAuditLog::query()
            ->where('target_type', WorkspaceAudit::TARGET_PROJECT_FILE)
            ->orderBy('id')->get());
        $this->assertCount(2, $logs);
        $this->assertSame(WorkspaceAudit::FILE_DOWNLOAD_LOCKED, $logs[0]->action);
        $this->assertSame(WorkspaceAudit::FILE_DOWNLOAD_UNLOCKED, $logs[1]->action);
        $this->assertTrue((bool) $logs[1]->metadata['manual']);
        $this->assertSame($owner->id, $logs[1]->actor_id);

        // Both history feeds name the lock events.
        foreach ([
            fn () => $this->as($owner)->getJson("/api/v1/projects/{$project->id}/history"),
            fn () => $this->asPortal($portal)->getJson("/api/v1/portal/projects/{$project->id}/history"),
        ] as $fetch) {
            $types = collect($fetch()->assertOk()->json('data'))->pluck('type');
            $this->assertTrue($types->contains('file_download_locked'));
            $this->assertTrue($types->contains('file_download_unlocked'));
        }
    }

    public function test_armed_lock_without_outstanding_invoices_stays_open_and_member_cannot_toggle(): void
    {
        [$owner, $portal, $project, $v1, $v2] = $this->fixture();

        // No invoices at all: arming early is safe, file stays open.
        $this->as($owner)
            ->patchJson("/api/v1/projects/{$project->id}/files/{$v2->id}", ['download_locked' => true])
            ->assertOk()
            ->assertJsonPath('data.download_lock.effective_locked', false)
            ->assertJsonPath('data.download_lock.reason', 'no_outstanding_invoices');
        $this->asPortal($portal)
            ->get("/api/v1/portal/projects/{$project->id}/files/{$v2->id}/download")
            ->assertOk();

        // Issuing an invoice afterwards closes the armed lock.
        $this->invoice($project, $owner, Invoice::STATUS_SENT, 1000);
        $this->asPortal($portal)
            ->get("/api/v1/portal/projects/{$project->id}/files/{$v2->id}/download")
            ->assertForbidden();

        // Toggling needs portal.files.manage (Owner/Admin/PM).
        $member = $this->makeMembershipUser([Role::TEAM_MEMBER], $owner->agency_id);
        $this->as($member)
            ->patchJson("/api/v1/projects/{$project->id}/files/{$v2->id}", ['download_locked' => false])
            ->assertForbidden();
    }
}
