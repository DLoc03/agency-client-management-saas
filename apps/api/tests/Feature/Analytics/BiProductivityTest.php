<?php

namespace Tests\Feature\Analytics;

use App\Models\Client;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Project;
use App\Models\Role;
use App\Models\Task;
use App\Models\Team;
use App\Models\TimeEntry;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * BE-041 BI-2 backend (DEC-044, docs/BI_CONTRACT.md section 6).
 * Hand-computed fixture, period 2026-11-02..2026-11-29 (28 days):
 * An weekly capacity 2400 -> period capacity 9600; logged 8400
 * (billable 6300 + non-billable 2100) -> billable ratio 75%,
 * capacity utilization 87.5% — two different answers on purpose.
 * Binh is a task collaborator: his logged minutes count for him,
 * the estimate stays with An (DEC-043).
 */
class BiProductivityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->travelTo(Carbon::parse('2026-12-16 12:00:00', 'UTC'));
    }

    private function as(User $user): static
    {
        return $this->withFreshToken($this->boundTokenFor($user));
    }

    /** @return array<string, mixed> */
    private function seedFigures(): array
    {
        $owner = $this->makeMembershipUser([Role::OWNER], null, ['name' => 'Owner']);
        $agencyId = $owner->agency_id;
        $an = $this->makeMembershipUser([Role::TEAM_MEMBER], $agencyId, ['name' => 'An']);
        $binh = $this->makeMembershipUser([Role::TEAM_MEMBER], $agencyId, ['name' => 'Binh']);
        $pm = $this->makeMembershipUser([Role::PROJECT_MANAGER], $agencyId, ['name' => 'Pm']);
        $an->testMembership->update(['weekly_capacity_minutes' => 2400]);
        $binh->testMembership->update(['weekly_capacity_minutes' => 1200]);
        $pm->testMembership->update(['weekly_capacity_minutes' => 0]);

        $client = Client::factory()->create(['agency_id' => $agencyId]);
        $project = Project::factory()->create([
            'agency_id' => $agencyId, 'client_id' => $client->id,
            'status' => Project::STATUS_IN_PROGRESS,
        ]);
        $invoice = Invoice::factory()->create([
            'agency_id' => $agencyId, 'client_id' => $client->id,
            'project_id' => $project->id, 'status' => Invoice::STATUS_SENT,
        ]);
        $item = InvoiceItem::create([
            'invoice_id' => $invoice->id, 'description' => 'Time',
            'quantity' => 90, 'unit_price' => 50, 'amount' => 4500, 'sort_order' => 0,
        ]);

        $task = Task::factory()->create([
            'agency_id' => $agencyId, 'project_id' => $project->id,
            'assignee_id' => $an->id, 'status' => Task::STATUS_IN_PROGRESS,
            'estimated_minutes' => 1200, 'due_date' => '2026-12-20',
        ]);
        $task->collaborators()->attach($binh->id, ['agency_id' => $agencyId]);
        $doneTask = Task::factory()->create([
            'agency_id' => $agencyId, 'project_id' => $project->id,
            'assignee_id' => $an->id, 'status' => Task::STATUS_DONE,
        ]);
        Task::factory()->create([
            'agency_id' => $agencyId, 'project_id' => $project->id,
            'assignee_id' => $binh->id, 'status' => Task::STATUS_TODO,
            'estimated_minutes' => null,
        ]);

        $entry = fn (User $user, array $attrs) => TimeEntry::factory()->create(array_merge([
            'agency_id' => $agencyId,
            'membership_id' => $user->testMembership->id,
            'project_id' => $project->id,
        ], $attrs));
        // An in period: billed 5400 + unbilled 900 + non-billable 2100.
        $entry($an, ['started_at' => '2026-11-03 09:00:00', 'ended_at' => '2026-11-03 10:00:00',
            'duration_minutes' => 5400, 'billable' => true, 'invoice_item_id' => $item->id,
            'cost_rate_snapshot' => 30, 'billable_rate_snapshot' => 50]);
        $entry($an, ['started_at' => '2026-11-10 09:00:00', 'ended_at' => '2026-11-10 10:00:00',
            'duration_minutes' => 900, 'billable' => true,
            'cost_rate_snapshot' => 30, 'billable_rate_snapshot' => 50]);
        $entry($an, ['started_at' => '2026-11-17 09:00:00', 'ended_at' => '2026-11-17 10:00:00',
            'duration_minutes' => 2100, 'billable' => false, 'task_id' => $doneTask->id,
            'cost_rate_snapshot' => null, 'billable_rate_snapshot' => null]);
        // Binh collaborator work this week (Mon 2026-12-14), on An's task.
        $entry($binh, ['started_at' => '2026-12-14 09:00:00', 'ended_at' => '2026-12-14 10:00:00',
            'duration_minutes' => 600, 'billable' => true, 'task_id' => $task->id,
            'cost_rate_snapshot' => 25, 'billable_rate_snapshot' => 60]);
        $entry($binh, ['started_at' => '2026-12-14 11:00:00', 'ended_at' => '2026-12-14 12:00:00',
            'duration_minutes' => 600, 'billable' => false, 'task_id' => $task->id,
            'cost_rate_snapshot' => 25, 'billable_rate_snapshot' => null]);

        $teamOne = Team::factory()->create(['agency_id' => $agencyId, 'name' => 'Team One']);
        $teamOne->members()->attach([$an->id, $binh->id]);
        $teamTwo = Team::factory()->create(['agency_id' => $agencyId, 'name' => 'Team Two']);
        $teamTwo->members()->attach([$an->id]);

        return compact('owner', 'an', 'binh', 'pm', 'project', 'client', 'task', 'teamOne', 'teamTwo');
    }

    public function test_people_figures_match_hand_computed_values(): void
    {
        $f = $this->seedFigures();
        $response = $this->as($f['owner'])
            ->getJson('/api/v1/bi/productivity/people?from=2026-11-02&to=2026-11-29')
            ->assertOk();
        $rows = collect($response->json('data.rows'));
        $an = $rows->firstWhere('user_id', $f['an']->id);
        $this->assertSame(8400, $an['logged_minutes']);
        $this->assertSame(6300, $an['billable_minutes']);
        $this->assertSame(2100, $an['non_billable_minutes']);
        $this->assertEquals(75, $an['billable_ratio_percent']);
        $this->assertSame(9600, $an['period_capacity_minutes']);
        $this->assertEquals(87.5, $an['capacity_utilization_percent']);
        $this->assertSame(900, $an['unbilled_minutes']);
        $this->assertSame('750.00', $an['unbilled_estimated_value']);
        // Name order by default, never a ranking.
        $this->assertSame(['An', 'Binh', 'Owner', 'Pm'], $rows->pluck('name')->all());
        // Data quality: missing snapshot 2100, owner+pm+binh without
        // period entries, pm zero capacity, one open task no estimate.
        $dq = $response->json('data.data_quality');
        $this->assertSame(2100, $dq['missing_snapshot_minutes']);
        $this->assertSame(3, $dq['members_without_entries']);
        $this->assertSame(1, $dq['zero_capacity_members']);
        $this->assertSame(1, $dq['open_tasks_missing_estimate']);
        $this->assertSame(2100, $dq['entries_on_done_or_closed_minutes']);
    }

    public function test_collaborator_minutes_count_but_estimate_stays_with_assignee(): void
    {
        $f = $this->seedFigures();
        $response = $this->as($f['owner'])->getJson('/api/v1/bi/productivity/people')->assertOk();
        // Default period: three calendar months ending today.
        $response->assertJsonPath('data.from', '2026-10-01');
        $response->assertJsonPath('data.to', '2026-12-16');
        $rows = collect($response->json('data.rows'));
        $an = $rows->firstWhere('user_id', $f['an']->id);
        $binh = $rows->firstWhere('user_id', $f['binh']->id);
        // Binh logged 1200 this week; no estimate on his commitment.
        $this->assertSame(1200, $binh['committed_week']['logged_minutes']);
        $this->assertSame(0, $binh['committed_week']['remaining_estimate_minutes']);
        $this->assertEquals(100, $binh['committed_week']['utilization_percent']);
        $this->assertSame('busy', $binh['committed_week']['status']);
        // An: estimate 1200 - logged on task 1200 (Binh) = 0 remaining,
        // committed is only his own logged minutes this week (0).
        $this->assertSame(0, $an['committed_week']['remaining_estimate_minutes']);
        $drill = $this->as($f['owner'])
            ->getJson("/api/v1/bi/productivity/drill-down/committed-tasks?user_id={$f['an']->id}")
            ->assertOk();
        $row = collect($drill->json('data.rows'))->firstWhere('id', $f['task']->id);
        $this->assertSame(1200, $row['estimated_minutes']);
        $this->assertSame(1200, $row['logged_minutes']);
        $this->assertSame(0, $row['remaining_estimate_minutes']);
    }

    public function test_unbilled_aging_warning_and_value(): void
    {
        $f = $this->seedFigures();
        $response = $this->as($f['owner'])->getJson('/api/v1/bi/productivity/unbilled')->assertOk();
        // An 900min@50 = 750 (36 days old), Binh 600min@60 = 600 (2 days).
        $response->assertJsonPath('data.minutes', 1500);
        $response->assertJsonPath('data.estimated_value', '1350.00');
        $response->assertJsonPath('data.warning_over_30_days', true);
        $response->assertJsonPath('data.over_30_days_minutes', 900);
        $aging = collect($response->json('data.aging'))->keyBy('bucket');
        $this->assertSame(600, $aging['0_30']['minutes']);
        $this->assertSame(900, $aging['31_60']['minutes']);
        $this->assertSame(0, $aging['over_60']['minutes']);
        $byProject = collect($response->json('data.by_project'))->first();
        $this->assertSame(1500, $byProject['minutes']);
        // Drill-down total matches the summary.
        $drill = $this->as($f['owner'])
            ->getJson('/api/v1/bi/productivity/drill-down/time-entries?unbilled=1')->assertOk();
        $drill->assertJsonPath('data.total_minutes', 1500);
    }

    public function test_teams_double_count_but_agency_total_does_not(): void
    {
        $f = $this->seedFigures();
        $response = $this->as($f['owner'])
            ->getJson('/api/v1/bi/productivity/teams?from=2026-11-02&to=2026-11-29')
            ->assertOk();
        $rows = collect($response->json('data.rows'))->keyBy('team_name');
        $this->assertSame(8400, $rows['Team One']['logged_minutes']);
        $this->assertSame(14400, $rows['Team One']['period_capacity_minutes']);
        $this->assertSame(8400, $rows['Team Two']['logged_minutes']);
        $this->assertEquals(87.5, $rows['Team Two']['capacity_utilization_percent']);
        // Distinct people: 8400, not 8400 + 8400.
        $response->assertJsonPath('data.agency_totals.logged_minutes', 8400);
        $response->assertJsonPath('data.teams_overlap', true);
    }

    public function test_trend_week_buckets_zero_filled(): void
    {
        $f = $this->seedFigures();
        $response = $this->as($f['owner'])
            ->getJson('/api/v1/bi/productivity/trend?from=2026-11-02&to=2026-11-29&granularity=week')
            ->assertOk();
        $buckets = collect($response->json('data.buckets'));
        $this->assertSame([5400, 900, 2100, 0], $buckets->pluck('logged_minutes')->all());
        $this->assertSame('2026-11-02', $buckets->first()['period_start']);
    }

    public function test_permissions_pm_no_money_member_own_row_sales_accountant_blocked(): void
    {
        $f = $this->seedFigures();
        // PM: whole team hours, no money keys anywhere.
        $pm = $this->as($f['pm'])
            ->getJson('/api/v1/bi/productivity/people?from=2026-11-02&to=2026-11-29')
            ->assertOk();
        $this->assertCount(4, $pm->json('data.rows'));
        foreach ($pm->json('data.rows') as $row) {
            $this->assertArrayNotHasKey('unbilled_estimated_value', $row);
        }
        $this->assertArrayNotHasKey('unbilled_estimated_value', $pm->json('data.totals'));
        $pmUnbilled = $this->as($f['pm'])->getJson('/api/v1/bi/productivity/unbilled')->assertOk();
        $this->assertArrayNotHasKey('estimated_value', $pmUnbilled->json('data'));
        $this->assertSame(1500, $pmUnbilled->json('data.minutes'));
        $pmCsv = $this->as($f['pm'])
            ->get('/api/v1/bi/productivity/people/export?from=2026-11-02&to=2026-11-29&locale=en')
            ->assertOk()->streamedContent();
        $this->assertStringNotContainsString('Unbilled estimated value', $pmCsv);
        $this->assertStringNotContainsString('750.00', $pmCsv);

        // Team Member: only own row, drill into someone else is empty.
        $member = $this->as($f['binh'])->getJson('/api/v1/bi/productivity/people')->assertOk();
        $this->assertCount(1, $member->json('data.rows'));
        $this->assertSame($f['binh']->id, $member->json('data.rows.0.user_id'));
        $drill = $this->as($f['binh'])
            ->getJson("/api/v1/bi/productivity/drill-down/time-entries?user_id={$f['an']->id}")
            ->assertOk();
        $drill->assertJsonPath('data.total_minutes', 0);

        // Sales / Accountant have no workload.view.
        foreach ([Role::SALES_MANAGER, Role::ACCOUNTANT] as $role) {
            $user = $this->makeMembershipUser([$role], $f['owner']->agency_id);
            $this->as($user)->getJson('/api/v1/bi/productivity/people')->assertForbidden();
            $this->as($user)->getJson('/api/v1/bi/productivity/unbilled')->assertForbidden();
            $this->as($user)->get('/api/v1/bi/productivity/people/export')->assertForbidden();
        }
    }

    public function test_owner_csv_contains_money_and_matches_screen(): void
    {
        $f = $this->seedFigures();
        $csv = $this->as($f['owner'])
            ->get('/api/v1/bi/productivity/people/export?from=2026-11-02&to=2026-11-29&locale=en')
            ->assertOk()->streamedContent();
        $this->assertStringContainsString('Member,"Logged minutes"', $csv);
        $this->assertStringContainsString('8400', $csv);
        $this->assertStringContainsString('750.00', $csv);
    }

    public function test_unbilled_age_uses_agency_calendar_days(): void
    {
        $owner = $this->makeMembershipUser([Role::OWNER]);
        \App\Models\Agency::whereKey($owner->agency_id)
            ->update(['timezone' => 'Asia/Ho_Chi_Minh']);
        $client = Client::factory()->create(['agency_id' => $owner->agency_id]);
        $project = Project::factory()->create([
            'agency_id' => $owner->agency_id, 'client_id' => $client->id,
        ]);
        // 2026-11-15 18:00 UTC = 2026-11-16 01:00 agency time, so on
        // 2026-12-16 agency time the entry is exactly 30 days old:
        // bucket 0-30, no over-30 warning.
        TimeEntry::factory()->create([
            'agency_id' => $owner->agency_id,
            'membership_id' => $owner->testMembership->id,
            'project_id' => $project->id,
            'started_at' => '2026-11-15 18:00:00', 'ended_at' => '2026-11-15 19:00:00',
            'duration_minutes' => 60, 'billable' => true,
            'cost_rate_snapshot' => 30, 'billable_rate_snapshot' => 50,
        ]);
        $response = $this->as($owner)->getJson('/api/v1/bi/productivity/unbilled')->assertOk();
        $response->assertJsonPath('data.oldest_age_days', 30);
        $response->assertJsonPath('data.warning_over_30_days', false);
        $aging = collect($response->json('data.aging'))->keyBy('bucket');
        $this->assertSame(60, $aging['0_30']['minutes']);
    }

    public function test_project_filter_nulls_period_capacity(): void
    {
        $f = $this->seedFigures();
        $response = $this->as($f['owner'])
            ->getJson("/api/v1/bi/productivity/people?from=2026-11-02&to=2026-11-29&project_id={$f['project']->id}")
            ->assertOk();
        $an = collect($response->json('data.rows'))->firstWhere('user_id', $f['an']->id);
        $this->assertNull($an['period_capacity_minutes']);
        $this->assertNull($an['capacity_utilization_percent']);
        $this->assertSame(8400, $an['logged_minutes']);
    }

    public function test_tenant_isolation(): void
    {
        $this->seedFigures();
        $other = $this->makeMembershipUser([Role::OWNER]);
        $response = $this->as($other)->getJson('/api/v1/bi/productivity/unbilled')->assertOk();
        $response->assertJsonPath('data.minutes', 0);
        $response->assertJsonPath('data.warning_over_30_days', false);
    }
}
