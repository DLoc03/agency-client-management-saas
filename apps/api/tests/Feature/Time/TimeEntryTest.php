<?php

namespace Tests\Feature\Time;

use App\Models\InvoiceItem;
use App\Models\Project;
use App\Models\Role;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Models\User;
use App\Support\Tenant;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * BE-028 RC-1 (DEC-041): manual time entries + task estimates.
 * Staff record their own time; Owner/Admin/PM see and may correct
 * the whole team; corrections leave a trace; billed entries lock.
 */
class TimeEntryTest extends TestCase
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

    private function projectFor(User $user): Project
    {
        return Tenant::run($user->agency_id, fn () => Project::factory()->create([
            'agency_id' => $user->agency_id,
        ]));
    }

    private function payload(Project $project, array $overrides = []): array
    {
        return array_merge([
            'project_id' => $project->id,
            'started_at' => '2026-12-12T09:00:00Z',
            'ended_at' => '2026-12-12T10:30:00Z',
            'billable' => true,
            'note' => 'Design work',
        ], $overrides);
    }

    public function test_member_records_own_manual_time_with_duration(): void
    {
        $owner = $this->makeMembershipUser();
        $member = $this->makeMembershipUser([Role::TEAM_MEMBER], $owner->agency_id);
        $project = $this->projectFor($owner);

        $this->as($member)->postJson('/api/v1/time-entries', $this->payload($project))
            ->assertCreated()
            ->assertJsonPath('data.duration_minutes', 90)
            ->assertJsonPath('data.source', 'manual')
            ->assertJsonPath('data.billable', true)
            ->assertJsonPath('data.billed', false)
            ->assertJsonPath('data.member.id', $member->id)
            ->assertJsonPath('data.project.id', $project->id);

        $this->assertDatabaseHas('time_entries', [
            'agency_id' => $owner->agency_id,
            'membership_id' => $member->testMembership->id,
            'duration_minutes' => 90,
        ]);
    }

    public function test_non_billable_entry_attaches_to_real_project(): void
    {
        $owner = $this->makeMembershipUser();
        $project = $this->projectFor($owner);

        $this->as($owner)->postJson('/api/v1/time-entries',
            $this->payload($project, ['billable' => false, 'note' => 'Internal meeting']))
            ->assertCreated()
            ->assertJsonPath('data.billable', false);
    }

    public function test_invalid_interval_and_overlong_entry_are_422(): void
    {
        $owner = $this->makeMembershipUser();
        $project = $this->projectFor($owner);

        $this->as($owner)->postJson('/api/v1/time-entries', $this->payload($project, [
            'ended_at' => '2026-12-12T08:00:00Z',
        ]))->assertStatus(422);

        $this->as($owner)->postJson('/api/v1/time-entries', $this->payload($project, [
            'ended_at' => '2026-12-13T10:00:00Z',
        ]))->assertStatus(422);
    }

    public function test_cross_tenant_project_and_task_are_422(): void
    {
        $owner = $this->makeMembershipUser();
        $foreignOwner = $this->makeMembershipUser();
        $foreignProject = $this->projectFor($foreignOwner);
        $project = $this->projectFor($owner);
        $foreignTask = Tenant::run($foreignOwner->agency_id, fn () => Task::factory()->create([
            'agency_id' => $foreignOwner->agency_id,
            'project_id' => $foreignProject->id,
        ]));

        $this->as($owner)->postJson('/api/v1/time-entries', $this->payload($foreignProject))
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'CROSS_TENANT_REFERENCE');

        $this->as($owner)->postJson('/api/v1/time-entries',
            $this->payload($project, ['task_id' => $foreignTask->id]))
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'CROSS_TENANT_REFERENCE');
    }

    public function test_scope_own_vs_whole_team_and_totals(): void
    {
        $owner = $this->makeMembershipUser();
        $member = $this->makeMembershipUser([Role::TEAM_MEMBER], $owner->agency_id);
        $pm = $this->makeMembershipUser([Role::PROJECT_MANAGER], $owner->agency_id);
        $project = $this->projectFor($owner);

        $this->as($member)->postJson('/api/v1/time-entries', $this->payload($project))->assertCreated();
        $this->as($owner)->postJson('/api/v1/time-entries',
            $this->payload($project, ['billable' => false]))->assertCreated();

        // Team member sees only own rows and own totals.
        $this->as($member)->getJson('/api/v1/time-entries')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('totals.total_minutes', 90)
            ->assertJsonPath('totals.billable_minutes', 90)
            ->assertJsonPath('totals.non_billable_minutes', 0);

        // PM sees the whole team with combined totals.
        $this->as($pm)->getJson('/api/v1/time-entries')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('totals.total_minutes', 180)
            ->assertJsonPath('totals.non_billable_minutes', 90);

        // Filters narrow the set.
        $this->as($pm)->getJson("/api/v1/time-entries?membership_id={$member->testMembership->id}")
            ->assertOk()->assertJsonCount(1, 'data');
        $this->as($pm)->getJson('/api/v1/time-entries?billable=0')
            ->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_edit_leaves_trace_and_keeps_first_original(): void
    {
        $owner = $this->makeMembershipUser();
        $member = $this->makeMembershipUser([Role::TEAM_MEMBER], $owner->agency_id);
        $project = $this->projectFor($owner);

        $id = $this->as($member)->postJson('/api/v1/time-entries', $this->payload($project))
            ->assertCreated()->json('data.id');

        $this->as($member)->patchJson("/api/v1/time-entries/{$id}", [
            'ended_at' => '2026-12-12T11:00:00Z',
        ])->assertOk()
            ->assertJsonPath('data.duration_minutes', 120)
            ->assertJsonPath('data.edited_by', $member->id)
            ->assertJsonPath('data.original_duration_minutes', 90);

        // Second edit keeps the first original values.
        $this->as($member)->patchJson("/api/v1/time-entries/{$id}", [
            'ended_at' => '2026-12-12T12:00:00Z',
        ])->assertOk()
            ->assertJsonPath('data.duration_minutes', 180)
            ->assertJsonPath('data.original_duration_minutes', 90);
    }

    public function test_member_cannot_touch_others_entry_but_pm_can(): void
    {
        $owner = $this->makeMembershipUser();
        $member = $this->makeMembershipUser([Role::TEAM_MEMBER], $owner->agency_id);
        $other = $this->makeMembershipUser([Role::TEAM_MEMBER], $owner->agency_id);
        $pm = $this->makeMembershipUser([Role::PROJECT_MANAGER], $owner->agency_id);
        $project = $this->projectFor($owner);

        $id = $this->as($member)->postJson('/api/v1/time-entries', $this->payload($project))
            ->assertCreated()->json('data.id');

        $this->as($other)->getJson("/api/v1/time-entries/{$id}")->assertNotFound();
        $this->as($other)->patchJson("/api/v1/time-entries/{$id}", ['note' => 'x'])
            ->assertForbidden();
        $this->as($other)->deleteJson("/api/v1/time-entries/{$id}")->assertForbidden();

        $this->as($pm)->patchJson("/api/v1/time-entries/{$id}", ['note' => 'Corrected'])
            ->assertOk()
            ->assertJsonPath('data.edited_by', $pm->id);

        $this->as($member)->deleteJson("/api/v1/time-entries/{$id}")->assertNoContent();
        $this->assertDatabaseMissing('time_entries', ['id' => $id]);
    }

    public function test_billed_entry_is_locked(): void
    {
        $owner = $this->makeMembershipUser();
        $project = $this->projectFor($owner);

        $id = $this->as($owner)->postJson('/api/v1/time-entries', $this->payload($project))
            ->assertCreated()->json('data.id');

        $item = Tenant::run($owner->agency_id, fn () => InvoiceItem::factory()->create());
        Tenant::run($owner->agency_id, fn () => TimeEntry::whereKey($id)
            ->update(['invoice_item_id' => $item->id]));

        $this->as($owner)->patchJson("/api/v1/time-entries/{$id}", ['note' => 'x'])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'TIME_ENTRY_BILLED_LOCKED');
        $this->as($owner)->deleteJson("/api/v1/time-entries/{$id}")
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'TIME_ENTRY_BILLED_LOCKED');
    }

    public function test_foreign_entry_is_404(): void
    {
        $owner = $this->makeMembershipUser();
        $foreignOwner = $this->makeMembershipUser();
        $foreignProject = $this->projectFor($foreignOwner);

        $id = $this->as($foreignOwner)->postJson('/api/v1/time-entries', $this->payload($foreignProject))
            ->assertCreated()->json('data.id');

        $this->as($owner)->getJson("/api/v1/time-entries/{$id}")->assertNotFound();
        $this->as($owner)->getJson('/api/v1/time-entries')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_task_estimate_and_logged_minutes(): void
    {
        $owner = $this->makeMembershipUser();
        $project = $this->projectFor($owner);

        $taskId = $this->as($owner)->postJson("/api/v1/projects/{$project->id}/tasks", [
            'title' => 'Homepage',
            'estimated_minutes' => 240,
        ])->assertCreated()
            ->assertJsonPath('data.estimated_minutes', 240)
            ->assertJsonPath('data.logged_minutes', 0)
            ->json('data.id');

        $this->as($owner)->postJson('/api/v1/time-entries',
            $this->payload($project, ['task_id' => $taskId]))->assertCreated();

        $this->as($owner)->getJson("/api/v1/tasks/{$taskId}")
            ->assertOk()
            ->assertJsonPath('data.estimated_minutes', 240)
            ->assertJsonPath('data.logged_minutes', 90);

        $this->as($owner)->patchJson("/api/v1/tasks/{$taskId}", ['estimated_minutes' => 300])
            ->assertOk()
            ->assertJsonPath('data.estimated_minutes', 300);

        $this->as($owner)->getJson("/api/v1/projects/{$project->id}/tasks")
            ->assertOk()
            ->assertJsonPath('data.0.logged_minutes', 90);
    }
}
