<?php

namespace Tests\Feature\Time;

use App\Models\Agency;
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
 * BE-029 RC-2 (DEC-041): member rates are Owner-only this round,
 * entries snapshot rates at record time, weekly capacity is
 * computed in the agency timezone.
 */
class MemberRateCapacityTest extends TestCase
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

    public function test_owner_sets_and_reads_rates_and_capacity(): void
    {
        $owner = $this->makeMembershipUser();
        $member = $this->makeMembershipUser([Role::TEAM_MEMBER], $owner->agency_id);

        $this->as($owner)
            ->patchJson("/api/v1/time/rates/{$member->testMembership->id}", [
                'cost_rate' => 250000,
                'billable_rate' => 500000,
                'weekly_capacity_minutes' => 1800,
            ])
            ->assertOk()
            ->assertJsonPath('data.cost_rate', 250000)
            ->assertJsonPath('data.billable_rate', 500000)
            ->assertJsonPath('data.weekly_capacity_minutes', 1800);

        $response = $this->as($owner)->getJson('/api/v1/time/rates')->assertOk();
        $row = collect($response->json('data'))
            ->firstWhere('membership_id', $member->testMembership->id);
        $this->assertSame(250000.0, (float) $row['cost_rate']);
        $this->assertArrayHasKey('currency', $response->json());
    }

    public function test_non_owner_roles_cannot_see_or_set_rates(): void
    {
        $owner = $this->makeMembershipUser();
        $member = $this->makeMembershipUser([Role::TEAM_MEMBER], $owner->agency_id);
        $member->testMembership->update(['cost_rate' => 111, 'billable_rate' => 222]);

        foreach ([Role::ADMIN, Role::ACCOUNTANT, Role::PROJECT_MANAGER, Role::TEAM_MEMBER] as $role) {
            $actor = $this->makeMembershipUser([$role], $owner->agency_id);

            $this->as($actor)->getJson('/api/v1/time/rates')->assertForbidden();
            $this->as($actor)
                ->patchJson("/api/v1/time/rates/{$member->testMembership->id}", ['cost_rate' => 1])
                ->assertForbidden();
            // Directory surfaces never serialize rates either.
            $this->as($actor)->getJson('/api/v1/users')
                ->assertOk()
                ->assertDontSee('cost_rate')
                ->assertDontSee('billable_rate');
        }

        $this->assertSame('111.00', (string) $member->testMembership->fresh()->cost_rate);
    }

    public function test_negative_rate_is_422_and_cross_tenant_membership_is_404(): void
    {
        $owner = $this->makeMembershipUser();
        $outsider = $this->makeMembershipUser();

        $this->as($owner)
            ->patchJson("/api/v1/time/rates/{$owner->testMembership->id}", ['cost_rate' => -5])
            ->assertStatus(422);

        $this->as($owner)
            ->patchJson("/api/v1/time/rates/{$outsider->testMembership->id}", ['cost_rate' => 100])
            ->assertNotFound();
    }

    public function test_entry_snapshots_rates_and_history_survives_rate_change(): void
    {
        $owner = $this->makeMembershipUser();
        $member = $this->makeMembershipUser([Role::TEAM_MEMBER], $owner->agency_id);
        $project = $this->projectFor($owner);
        $member->testMembership->update(['cost_rate' => 200, 'billable_rate' => 400]);

        $this->as($member)->postJson('/api/v1/time-entries', [
            'project_id' => $project->id,
            'started_at' => '2026-12-12T09:00:00Z',
            'ended_at' => '2026-12-12T10:00:00Z',
        ])->assertCreated()->assertDontSee('cost_rate');

        $entry = TimeEntry::query()->withoutGlobalScopes()->firstOrFail();
        $this->assertSame('200.00', (string) $entry->cost_rate_snapshot);
        $this->assertSame('400.00', (string) $entry->billable_rate_snapshot);

        $member->testMembership->update(['cost_rate' => 300, 'billable_rate' => 600]);
        $this->assertSame('200.00', (string) $entry->fresh()->cost_rate_snapshot);
    }

    public function test_entry_before_rates_keeps_null_snapshot(): void
    {
        $owner = $this->makeMembershipUser();
        $project = $this->projectFor($owner);

        $this->as($owner)->postJson('/api/v1/time-entries', [
            'project_id' => $project->id,
            'started_at' => '2026-12-12T09:00:00Z',
            'ended_at' => '2026-12-12T10:00:00Z',
        ])->assertCreated();

        $entry = TimeEntry::query()->withoutGlobalScopes()->firstOrFail();
        $this->assertNull($entry->cost_rate_snapshot);
        $this->assertNull($entry->billable_rate_snapshot);
    }

    public function test_capacity_week_in_agency_timezone_with_remaining_estimate(): void
    {
        $owner = $this->makeMembershipUser();
        Tenant::run($owner->agency_id, fn () => Agency::whereKey($owner->agency_id)
            ->update(['timezone' => 'Asia/Ho_Chi_Minh']));
        $member = $this->makeMembershipUser([Role::TEAM_MEMBER], $owner->agency_id);
        $member->testMembership->update(['weekly_capacity_minutes' => 600]);
        $project = $this->projectFor($owner);

        $task = Tenant::run($owner->agency_id, fn () => Task::factory()->create([
            'agency_id' => $owner->agency_id,
            'project_id' => $project->id,
            'assignee_id' => $member->id,
            'status' => Task::STATUS_TODO ?? 'todo',
            'estimated_minutes' => 480,
        ]));

        // Monday 2026-12-07 01:00 in Ho Chi Minh is still Sunday in
        // UTC; the entry belongs to the week of 2026-12-07 locally.
        $this->as($member)->postJson('/api/v1/time-entries', [
            'project_id' => $project->id,
            'task_id' => $task->id,
            'started_at' => '2026-12-06T18:00:00Z',
            'ended_at' => '2026-12-06T20:00:00Z',
        ])->assertCreated();

        $response = $this->as($owner)
            ->getJson('/api/v1/time/capacity?week=2026-12-09')
            ->assertOk()
            ->assertJsonPath('week.start', '2026-12-07')
            ->assertJsonPath('week.end', '2026-12-13')
            ->assertDontSee('cost_rate');

        $row = collect($response->json('data'))
            ->firstWhere('membership_id', $member->testMembership->id);
        $this->assertSame(600, $row['weekly_capacity_minutes']);
        $this->assertSame(120, $row['logged_minutes']);
        // 480 estimate - 120 logged on the task.
        $this->assertSame(360, $row['remaining_estimate_minutes']);
        $this->assertSame(480, $row['committed_minutes']);
        $this->assertSame(80, $row['utilization_percent']);
        $this->assertSame('busy', $row['status']);

        // Team member sees only their own capacity row.
        $own = $this->as($member)->getJson('/api/v1/time/capacity?week=2026-12-09')->assertOk();
        $this->assertCount(1, $own->json('data'));
    }

    public function test_capacity_overloaded_and_available_statuses(): void
    {
        $owner = $this->makeMembershipUser();
        $busy = $this->makeMembershipUser([Role::TEAM_MEMBER], $owner->agency_id);
        $busy->testMembership->update(['weekly_capacity_minutes' => 60]);
        $project = $this->projectFor($owner);

        $this->as($busy)->postJson('/api/v1/time-entries', [
            'project_id' => $project->id,
            'started_at' => '2026-12-08T09:00:00Z',
            'ended_at' => '2026-12-08T11:00:00Z',
        ])->assertCreated();

        $response = $this->as($owner)->getJson('/api/v1/time/capacity?week=2026-12-08')->assertOk();
        $rows = collect($response->json('data'))->keyBy('membership_id');
        $this->assertSame('overloaded', $rows[$busy->testMembership->id]['status']);
        $this->assertSame('available', $rows[$owner->testMembership->id]['status']);
        // Default capacity is a 40-hour week.
        $this->assertSame(2400, $rows[$owner->testMembership->id]['weekly_capacity_minutes']);
    }

    // BE-032 (RC-5a): every rate edit writes effective-dated
    // history; capacity-only edits do not.
    public function test_rate_edits_write_history_capacity_edits_do_not(): void
    {
        $owner = $this->makeMembershipUser();
        $member = $this->makeMembershipUser([Role::TEAM_MEMBER], $owner->agency_id);

        $this->as($owner)->patchJson("/api/v1/time/rates/{$member->testMembership->id}", [
            'weekly_capacity_minutes' => 1800,
        ])->assertOk();

        $count = fn () => Tenant::run($owner->agency_id, fn () => \App\Models\MembershipRateHistory::query()
            ->where('membership_id', $member->testMembership->id)->count());
        $this->assertSame(0, $count());

        $this->as($owner)->patchJson("/api/v1/time/rates/{$member->testMembership->id}", [
            'cost_rate' => 60000,
            'effective_from' => '2026-11-01',
        ])->assertOk();
        $this->assertSame(1, $count());
    }
}
