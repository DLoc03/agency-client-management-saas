<?php

namespace Tests\Feature\Portal;

use App\Models\Agency;
use App\Models\Client;
use App\Models\Invoice;
use App\Models\Milestone;
use App\Models\Payment;
use App\Models\Project;
use App\Models\Role;
use App\Models\Task;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * BE-021 (FE-038 Part 4 items 2, 4, 5 — DEC-039): the Portal data
 * additions — the project manager's display name on Portal project
 * payloads, the dashboard's next unpaid due date + workspace
 * currency, and the PM-set milestone progress override winning
 * over the task-derived percent on the Portal (staff keeps the
 * computed percent and stores the override).
 */
class Be021PortalDataTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    private function as(User $user): static
    {
        return $this->withFreshToken($this->boundTokenFor($user));
    }

    private function asPortal(User $user): static
    {
        return $this->withFreshToken($this->boundTokenFor($user, 'portal'));
    }

    private function makeProject(User $owner, int $clientId, array $attrs = []): Project
    {
        return Project::factory()->create(array_merge([
            'agency_id' => $owner->agency_id,
            'client_id' => $clientId,
            'status' => Project::STATUS_IN_PROGRESS,
        ], $attrs));
    }

    public function test_portal_project_payload_exposes_project_manager_name_only(): void
    {
        $owner = $this->makeMembershipUser([Role::OWNER]);
        $manager = $this->makeMembershipUser([Role::PROJECT_MANAGER], $owner->agency_id, [
            'name' => 'Linh Tran',
        ]);
        $client = Client::factory()->create(['agency_id' => $owner->agency_id]);
        $project = $this->makeProject($owner, $client->id, ['project_manager_id' => $manager->id]);
        $unmanaged = $this->makeProject($owner, $client->id);

        $portal = $this->makePortalIdentity($owner->agency_id, $client->id);

        $this->asPortal($portal)->getJson("/api/v1/portal/projects/{$project->id}")
            ->assertOk()
            ->assertJsonPath('data.project_manager.id', $manager->id)
            ->assertJsonPath('data.project_manager.name', 'Linh Tran')
            // No internal user details beyond the display name.
            ->assertJsonMissingPath('data.project_manager.email');

        $this->asPortal($portal)->getJson("/api/v1/portal/projects/{$unmanaged->id}")
            ->assertOk()
            ->assertJsonPath('data.project_manager', null);

        // The dashboard project cards carry the same block.
        $response = $this->asPortal($portal)->getJson('/api/v1/portal/dashboard')->assertOk();
        $byId = collect($response->json('data.projects'))->keyBy('id');
        $this->assertSame('Linh Tran', $byId[$project->id]['project_manager']['name'] ?? null);
        $this->assertNull($byId[$unmanaged->id]['project_manager'] ?? null);
    }

    public function test_dashboard_reports_next_due_date_and_workspace_currency(): void
    {
        $owner = $this->makeMembershipUser([Role::OWNER]);
        Agency::findOrFail($owner->agency_id)->update(['base_currency' => 'VND']);
        $client = Client::factory()->create(['agency_id' => $owner->agency_id]);
        $project = $this->makeProject($owner, $client->id);
        $portal = $this->makePortalIdentity($owner->agency_id, $client->id);

        // Nothing open yet: count 0, no next due date, currency present.
        $this->asPortal($portal)->getJson('/api/v1/portal/dashboard')
            ->assertOk()
            ->assertJsonPath('data.unpaid_invoices.count', 0)
            ->assertJsonPath('data.unpaid_invoices.next_due_date', null)
            ->assertJsonPath('data.unpaid_invoices.currency', 'VND');

        $mkInvoice = fn (array $attrs) => Invoice::factory()->create(array_merge([
            'agency_id' => $owner->agency_id, 'client_id' => $client->id,
            'project_id' => $project->id, 'status' => Invoice::STATUS_SENT,
            'sent_at' => now(), 'total' => 500,
        ], $attrs));

        $mkInvoice(['due_date' => '2027-01-15']);
        $mkInvoice(['due_date' => '2026-12-30']);
        // Fully paid: not open, its earlier due date must not win.
        $paid = $mkInvoice(['due_date' => '2026-12-01']);
        Payment::factory()->create([
            'agency_id' => $owner->agency_id, 'invoice_id' => $paid->id,
            'amount' => 500, 'recorded_by' => $owner->id,
        ]);
        // A draft is not an issued debt either.
        Invoice::factory()->create([
            'agency_id' => $owner->agency_id, 'client_id' => $client->id,
            'project_id' => $project->id, 'status' => Invoice::STATUS_DRAFT,
            'due_date' => '2026-11-01', 'total' => 700,
        ]);

        $this->asPortal($portal)->getJson('/api/v1/portal/dashboard')
            ->assertOk()
            ->assertJsonPath('data.unpaid_invoices.count', 2)
            ->assertJsonPath('data.unpaid_invoices.next_due_date', '2026-12-30')
            ->assertJsonPath('data.unpaid_invoices.currency', 'VND');
    }

    public function test_manual_progress_wins_on_portal_and_computed_is_the_fallback(): void
    {
        $owner = $this->makeMembershipUser([Role::OWNER]);
        $client = Client::factory()->create(['agency_id' => $owner->agency_id]);
        $project = $this->makeProject($owner, $client->id);

        $manual = Milestone::factory()->create([
            'agency_id' => $owner->agency_id, 'project_id' => $project->id,
            'client_visible' => true, 'manual_progress_percent' => 80,
        ]);
        $computed = Milestone::factory()->create([
            'agency_id' => $owner->agency_id, 'project_id' => $project->id,
            'client_visible' => true,
        ]);

        // Both milestones carry visible tasks at 1 of 2 done (= 50).
        foreach ([$manual, $computed] as $milestone) {
            Task::factory()->create([
                'agency_id' => $owner->agency_id, 'project_id' => $project->id,
                'milestone_id' => $milestone->id,
                'status' => Task::STATUS_DONE, 'client_visible' => true,
            ]);
            Task::factory()->create([
                'agency_id' => $owner->agency_id, 'project_id' => $project->id,
                'milestone_id' => $milestone->id,
                'status' => Task::STATUS_TODO, 'client_visible' => true,
            ]);
        }

        $portal = $this->makePortalIdentity($owner->agency_id, $client->id);
        $response = $this->asPortal($portal)->getJson("/api/v1/portal/projects/{$project->id}")->assertOk();

        $byId = collect($response->json('data.milestones'))->keyBy('id');
        $this->assertSame(80, $byId[$manual->id]['progress_percent']);
        $this->assertSame(50, $byId[$computed->id]['progress_percent']);
    }

    public function test_staff_can_store_and_clear_manual_progress_with_range_validation(): void
    {
        $owner = $this->makeMembershipUser([Role::OWNER]);
        $client = Client::factory()->create(['agency_id' => $owner->agency_id]);
        $project = $this->makeProject($owner, $client->id);

        // Create with an override.
        $created = $this->as($owner)->postJson("/api/v1/projects/{$project->id}/milestones", [
            'name' => 'Kickoff', 'manual_progress_percent' => 55,
        ])->assertCreated()
            ->assertJsonPath('data.manual_progress_percent', 55)
            // Staff progress stays the task-derived figure (0 tasks).
            ->assertJsonPath('data.progress_percent', 0);

        $milestoneId = $created->json('data.id');
        $this->assertSame(55, Milestone::findOrFail($milestoneId)->manual_progress_percent);

        // Out of range is a plain 422, both ends.
        $this->as($owner)->postJson("/api/v1/projects/{$project->id}/milestones", [
            'name' => 'Nope', 'manual_progress_percent' => 101,
        ])->assertStatus(422)->assertJsonPath('error.code', 'VALIDATION_FAILED');
        $this->as($owner)->patchJson("/api/v1/projects/{$project->id}/milestones/{$milestoneId}", [
            'manual_progress_percent' => -1,
        ])->assertStatus(422);

        // Clearing returns the milestone to the computed percent.
        $this->as($owner)->patchJson("/api/v1/projects/{$project->id}/milestones/{$milestoneId}", [
            'manual_progress_percent' => null,
        ])->assertOk()->assertJsonPath('data.manual_progress_percent', null);
        $this->assertNull(Milestone::findOrFail($milestoneId)->manual_progress_percent);
    }
}
