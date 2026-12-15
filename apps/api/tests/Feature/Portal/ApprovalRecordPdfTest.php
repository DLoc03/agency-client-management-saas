<?php

namespace Tests\Feature\Portal;

use App\Models\ApprovalRequest;
use App\Models\Client;
use App\Models\Project;
use App\Models\ProjectFile;
use App\Models\Role;
use App\Models\User;
use App\Support\Tenant;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** AP-5 acceptance-record PDF (DEC-042, BE-037). */
class ApprovalRecordPdfTest extends TestCase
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

    /** @return array{User, User, Project, ApprovalRequest} owner, portal, project, approved request */
    private function fixture(array $portalAttrs = []): array
    {
        $owner = $this->makeMembershipUser([Role::OWNER], null, ['name' => 'Demo Owner']);
        $client = Client::factory()->create([
            'agency_id' => $owner->agency_id, 'name' => 'Demo Client Co',
        ]);
        $portal = $this->makePortalIdentity($owner->agency_id, $client->id, [
            'name' => 'Client Reviewer', ...$portalAttrs,
        ]);
        $project = Project::factory()->create([
            'agency_id' => $owner->agency_id, 'client_id' => $client->id,
            'name' => 'Website Redesign', 'status' => Project::STATUS_IN_PROGRESS,
            'project_manager_id' => $owner->id,
        ]);
        $file = ProjectFile::factory()->create([
            'agency_id' => $owner->agency_id, 'project_id' => $project->id,
            'uploaded_by' => $owner->id, 'uploader_kind' => 'staff',
            'original_name' => 'homepage-design.pdf', 'stored_path' => 'homepage-v2.pdf',
            'client_visible' => true, 'version_number' => 2,
        ]);
        $approval = Tenant::run($owner->agency_id, fn () => ApprovalRequest::factory()->create([
            'agency_id' => $owner->agency_id, 'project_id' => $project->id,
            'file_id' => $file->id, 'title' => 'Homepage design v2',
            'description' => 'Please review the new homepage.',
            'created_by' => $owner->id,
            'status' => ApprovalRequest::STATUS_APPROVED,
            'response_comment' => 'Approved, ship it.',
            'responded_by' => $portal->id,
            'responded_at' => Carbon::parse('2026-12-15 10:30:00'),
            'due_date' => '2026-12-16',
        ]));

        return [$owner, $portal, $project, $approval];
    }

    public function test_staff_and_client_download_the_record_of_a_responded_request(): void
    {
        [$owner, $portal, $project, $approval] = $this->fixture();

        $staff = $this->as($owner)
            ->get("/api/v1/projects/{$project->id}/approvals/{$approval->id}/record.pdf")
            ->assertOk();
        $this->assertStringContainsString('application/pdf', $staff->headers->get('content-type'));
        $this->assertStringContainsString(
            "acceptance-record-{$approval->id}.pdf",
            $staff->headers->get('content-disposition'),
        );
        $this->assertStringStartsWith('%PDF', $staff->getContent());

        $this->asPortal($portal)
            ->get("/api/v1/portal/projects/{$project->id}/approvals/{$approval->id}/record.pdf")
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
    }

    public function test_record_renders_in_the_downloaders_locale(): void
    {
        [$owner, $portal, $project, $approval] = $this->fixture(['locale' => 'vi']);

        $response = $this->asPortal($portal)
            ->get("/api/v1/portal/projects/{$project->id}/approvals/{$approval->id}/record.pdf")
            ->assertOk();
        $this->assertStringContainsString(
            "bien-ban-nghiem-thu-{$approval->id}.pdf",
            $response->headers->get('content-disposition'),
        );

        // The template itself carries the full record content in
        // both languages (the PDF body is compressed).
        $approval->load(['agency', 'project.client', 'file', 'milestone', 'creator', 'responder']);
        $data = [
            'approval' => $approval, 'logo' => null, 'brand' => '#0E7C66',
            'brandInk' => '#ffffff', 'timezone' => 'Asia/Saigon',
            'formatDateTime' => fn ($at) => $at?->format('d/m/Y H:i'),
            'formatDate' => fn ($at) => $at?->format('d/m/Y'),
            'generatedAt' => Carbon::parse('2026-12-15 11:00:00'),
        ];
        $vi = view('pdf.approval-record', [...$data, 'locale' => 'vi'])->render();
        $this->assertStringContainsString('Biên bản nghiệm thu', $vi);
        $this->assertStringContainsString('Đã chấp thuận', $vi);
        $this->assertStringContainsString('homepage-design.pdf', $vi);
        $this->assertStringContainsString('phiên bản v2', $vi);
        $this->assertStringContainsString('Client Reviewer', $vi);
        $this->assertStringContainsString('Approved, ship it.', $vi);
        $this->assertStringContainsString('16/12/2026', $vi);

        $en = view('pdf.approval-record', [...$data, 'locale' => 'en'])->render();
        $this->assertStringContainsString('Acceptance record', $en);
        $this->assertStringContainsString('Approved', $en);
        $this->assertStringContainsString('version v2', $en);
    }

    public function test_pending_request_has_no_record_and_changes_requested_does(): void
    {
        [$owner, $portal, $project, $approval] = $this->fixture();
        $pending = Tenant::run($owner->agency_id, fn () => ApprovalRequest::factory()->create([
            'agency_id' => $owner->agency_id, 'project_id' => $project->id,
            'title' => 'Still waiting', 'created_by' => $owner->id,
            'status' => ApprovalRequest::STATUS_PENDING,
        ]));

        $this->as($owner)
            ->getJson("/api/v1/projects/{$project->id}/approvals/{$pending->id}/record.pdf")
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'APPROVAL_NOT_RESPONDED');
        $this->asPortal($portal)
            ->getJson("/api/v1/portal/projects/{$project->id}/approvals/{$pending->id}/record.pdf")
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'APPROVAL_NOT_RESPONDED');

        // A changes-requested outcome is still a recordable result.
        Tenant::run($owner->agency_id, fn () => $approval->forceFill([
            'status' => ApprovalRequest::STATUS_CHANGES_REQUESTED,
            'response_comment' => 'Please fix the header.',
        ])->save());
        $this->asPortal($portal)
            ->get("/api/v1/portal/projects/{$project->id}/approvals/{$approval->id}/record.pdf")
            ->assertOk();
    }

    public function test_record_is_pinned_to_the_clients_own_project(): void
    {
        [$owner, $portal, $project, $approval] = $this->fixture();

        // Another client of the same agency cannot reach the record.
        $otherClient = Client::factory()->create(['agency_id' => $owner->agency_id]);
        $otherPortal = $this->makePortalIdentity($owner->agency_id, $otherClient->id);
        $this->asPortal($otherPortal)
            ->get("/api/v1/portal/projects/{$project->id}/approvals/{$approval->id}/record.pdf")
            ->assertNotFound();

        // A staff token cannot use the Portal route and vice versa.
        $this->as($owner)
            ->get("/api/v1/portal/projects/{$project->id}/approvals/{$approval->id}/record.pdf")
            ->assertForbidden();
        $this->asPortal($portal)
            ->get("/api/v1/projects/{$project->id}/approvals/{$approval->id}/record.pdf")
            ->assertForbidden();
    }
}
