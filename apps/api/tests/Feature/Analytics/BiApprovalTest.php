<?php

namespace Tests\Feature\Analytics;

use App\Models\Agency;
use App\Models\ApprovalRequest;
use App\Models\Client;
use App\Models\Invoice;
use App\Models\Milestone;
use App\Models\Payment;
use App\Models\Project;
use App\Models\ProjectFile;
use App\Models\Role;
use App\Models\User;
use App\Models\WorkspaceAuditLog;
use App\Support\WorkspaceAudit;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * BE-042 BI-3 backend (DEC-044, docs/BI_CONTRACT.md section 7).
 * Hand-computed fixture, now 2026-12-16 12:00 UTC (19:00 agency
 * Asia/Ho_Chi_Minh), period 2026-10-01..2026-12-16, one project:
 * sent 8, responded 4 (approved 3, changes 1), completion 50%;
 * response hours 24/48/24/240 -> median 36, mean 84 (the 240h
 * outlier moves the mean, not the median); on-time 2/3 by final
 * due date; file object approved on its 2nd request, milestone on
 * its 1st, text approval excluded from chaining; internal gap
 * 24h; pending 4 split overdue/due-today/due-soon/long-wait.
 */
class BiApprovalTest extends TestCase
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
        Agency::whereKey($agencyId)->update([
            'timezone' => 'Asia/Ho_Chi_Minh', 'base_currency' => 'EUR',
        ]);
        $pm = $this->makeMembershipUser([Role::PROJECT_MANAGER], $agencyId, ['name' => 'Pm']);
        $member = $this->makeMembershipUser([Role::TEAM_MEMBER], $agencyId, ['name' => 'Member']);
        $sales = $this->makeMembershipUser([Role::SALES_MANAGER], $agencyId, ['name' => 'Sales']);
        $accountant = $this->makeMembershipUser([Role::ACCOUNTANT], $agencyId, ['name' => 'Acct']);

        $client = Client::factory()->create(['agency_id' => $agencyId, 'name' => 'Client A']);
        $project = Project::factory()->create([
            'agency_id' => $agencyId, 'client_id' => $client->id,
            'name' => 'Project A', 'status' => Project::STATUS_IN_PROGRESS,
        ]);
        $project->members()->attach($member->id);
        $file = ProjectFile::factory()->create([
            'agency_id' => $agencyId, 'project_id' => $project->id,
            'original_name' => 'deliverable.pdf', 'download_locked' => true,
            'version_number' => 1,
        ]);
        $file->forceFill(['version_group_id' => $file->id])->save();
        $milestone = Milestone::factory()->create([
            'agency_id' => $agencyId, 'project_id' => $project->id, 'name' => 'Launch',
        ]);

        $mk = function (array $attrs) use ($agencyId, $project, $owner) {
            $request = ApprovalRequest::factory()->create(array_merge([
                'agency_id' => $agencyId, 'project_id' => $project->id,
                'created_by' => $owner->id,
            ], $attrs));
            // Factory timestamps are "now"; pin the cohort dates.
            $request->forceFill([
                'created_at' => $attrs['created_at'],
                'updated_at' => $attrs['created_at'],
            ])->save();

            return $request;
        };
        // File round 1: changes after 24h, due Oct 5 (on time).
        $mk(['file_id' => $file->id, 'status' => ApprovalRequest::STATUS_CHANGES_REQUESTED,
            'created_at' => '2026-10-01 00:00:00', 'responded_at' => '2026-10-02 00:00:00',
            'responded_by' => $owner->id, 'due_date' => '2026-10-05']);
        // File round 2: approved after 48h, final due Oct 4 (late).
        $mk(['file_id' => $file->id, 'status' => ApprovalRequest::STATUS_APPROVED,
            'created_at' => '2026-10-03 00:00:00', 'responded_at' => '2026-10-05 00:00:00',
            'responded_by' => $owner->id, 'due_date' => '2026-10-04']);
        // Milestone: approved after 24h on its due date (on time).
        $mk(['milestone_id' => $milestone->id, 'status' => ApprovalRequest::STATUS_APPROVED,
            'created_at' => '2026-11-01 00:00:00', 'responded_at' => '2026-11-02 00:00:00',
            'responded_by' => $owner->id, 'due_date' => '2026-11-02']);
        // Text outlier: 240h, no due date, cannot chain.
        $mk(['status' => ApprovalRequest::STATUS_APPROVED,
            'created_at' => '2026-11-10 00:00:00', 'responded_at' => '2026-11-20 00:00:00',
            'responded_by' => $owner->id]);
        // Pending: overdue + long wait, reminded.
        $mk(['status' => ApprovalRequest::STATUS_PENDING,
            'created_at' => '2026-12-01 00:00:00', 'due_date' => '2026-12-10',
            'reminder_overdue_sent_at' => '2026-12-11 01:00:00']);
        // Pending: long wait without a due date.
        $mk(['status' => ApprovalRequest::STATUS_PENDING,
            'created_at' => '2026-11-20 00:00:00']);
        // Pending: due today (agency calendar).
        $mk(['status' => ApprovalRequest::STATUS_PENDING,
            'created_at' => '2026-12-16 00:00:00', 'due_date' => '2026-12-16']);
        // Pending: due soon.
        $mk(['status' => ApprovalRequest::STATUS_PENDING,
            'created_at' => '2026-12-15 00:00:00', 'due_date' => '2026-12-18']);

        // Locked file behind an issued invoice: 500 - 100 = 400 due.
        $invoice = Invoice::factory()->create([
            'agency_id' => $agencyId, 'client_id' => $client->id,
            'project_id' => $project->id, 'status' => Invoice::STATUS_SENT,
            'total' => 500, 'subtotal' => 500,
        ]);
        Payment::factory()->create([
            'agency_id' => $agencyId, 'invoice_id' => $invoice->id, 'amount' => 100,
        ]);
        // Armed but downloadable: second project, no invoice at all.
        $project2 = Project::factory()->create([
            'agency_id' => $agencyId, 'client_id' => $client->id,
            'name' => 'Project B', 'status' => Project::STATUS_IN_PROGRESS,
        ]);
        $openFile = ProjectFile::factory()->create([
            'agency_id' => $agencyId, 'project_id' => $project2->id,
            'original_name' => 'open.pdf', 'download_locked' => true, 'version_number' => 1,
        ]);
        $openFile->forceFill(['version_group_id' => $openFile->id])->save();

        // One manual unlock in period; a non-manual one is ignored.
        foreach ([true, false] as $manual) {
            $log = WorkspaceAuditLog::create([
                'agency_id' => $agencyId, 'actor_id' => $owner->id,
                'action' => WorkspaceAudit::FILE_DOWNLOAD_UNLOCKED,
                'target_type' => WorkspaceAudit::TARGET_PROJECT_FILE,
                'target_id' => $file->id,
                'metadata' => ['project_id' => $project->id, 'manual' => $manual],
            ]);
            $log->forceFill(['created_at' => '2026-12-05 00:00:00'])->save();
        }

        return compact('owner', 'pm', 'member', 'sales', 'accountant',
            'agencyId', 'client', 'project', 'project2', 'file', 'invoice');
    }

    public function test_summary_matches_hand_computed_figures(): void
    {
        $f = $this->seedFigures();

        $data = $this->as($f['owner'])
            ->getJson('/api/v1/bi/approvals/summary?from=2026-10-01&to=2026-12-16')
            ->assertOk()->json('data');

        $fig = $data['figures'];
        $this->assertSame(8, $fig['sent_count']);
        $this->assertSame(4, $fig['responded_count']);
        $this->assertSame(4, $fig['pending_in_cohort_count']);
        $this->assertEqualsWithDelta(50.0, $fig['cohort_completion_percent'], 0.001);
        $this->assertSame(3, $fig['approved_count']);
        $this->assertSame(1, $fig['changes_requested_count']);
        $this->assertEqualsWithDelta(75.0, $fig['approval_rate_percent'], 0.001);
        $this->assertEqualsWithDelta(36.0, $fig['median_response_hours'], 0.001);
        $this->assertEqualsWithDelta(84.0, $fig['mean_response_hours'], 0.001);
        $this->assertSame(2, $fig['on_time_count']);
        $this->assertSame(3, $fig['responded_with_due_count']);
        $this->assertEqualsWithDelta(66.67, $fig['on_time_rate_percent'], 0.001);

        $repeat = $data['repeat_requests'];
        $this->assertSame(2, $repeat['approved_objects_count']);
        $this->assertEqualsWithDelta(1.5, $repeat['average_requests_per_approved_object'], 0.001);
        $this->assertSame(['one' => 1, 'two' => 1, 'three_plus' => 0], $repeat['distribution']);
        $this->assertSame(1, $repeat['text_approvals_excluded_count']);
        $this->assertSame(1, $repeat['internal_processing']['pairs_count']);
        $this->assertEqualsWithDelta(24.0, $repeat['internal_processing']['median_hours'], 0.001);

        $pending = $data['pending'];
        $this->assertSame(4, $pending['pending_count']);
        $this->assertSame(1, $pending['overdue_count']);
        $this->assertSame(1, $pending['due_today_count']);
        $this->assertSame(1, $pending['due_soon_count']);
        $this->assertSame(2, $pending['long_wait_count']);
        $this->assertSame(1, $pending['long_wait_no_due_count']);
        $this->assertSame(1, $pending['no_due_date_count']);
        $this->assertSame(1, $pending['reminded_count']);
        $this->assertTrue($pending['warning_long_wait']);

        $locked = $data['locked_files'];
        $this->assertSame(2, $locked['armed_count']);
        $this->assertSame(1, $locked['effective_locked_count']);
        $this->assertSame(1, $locked['armed_but_downloadable_count']);
        $this->assertSame(1, $locked['outstanding_invoice_count']);
        $this->assertSame('400.00', $locked['outstanding_balance_total']);
        $this->assertSame(1, $data['manual_unlocks_count']);
    }

    public function test_clients_projects_trend_and_drill_down_totals_match(): void
    {
        $f = $this->seedFigures();
        $q = '?from=2026-10-01&to=2026-12-16';

        $clients = $this->as($f['owner'])->getJson("/api/v1/bi/approvals/clients$q")
            ->assertOk()->json('data.rows');
        $this->assertCount(1, $clients);
        $this->assertSame(8, $clients[0]['sent_count']);
        $this->assertEqualsWithDelta(50.0, $clients[0]['cohort_completion_percent'], 0.001);

        $projects = $this->as($f['owner'])->getJson("/api/v1/bi/approvals/projects$q")
            ->assertOk()->json('data.rows');
        $this->assertSame(8, collect($projects)->sum('sent_count'));

        $trend = $this->as($f['owner'])
            ->getJson("/api/v1/bi/approvals/trend$q&granularity=month")
            ->assertOk()->json('data.buckets');
        $this->assertSame(8, collect($trend)->sum('sent_count'));
        $this->assertSame(4, collect($trend)->sum('responded_count'));

        // Drill-down paginates; totals cover the whole filtered set.
        $page1 = $this->as($f['owner'])
            ->getJson("/api/v1/bi/approvals/drill-down/approvals$q&per_page=3&page=1")
            ->assertOk()->json('data');
        $this->assertCount(3, $page1['rows']);
        $this->assertSame(8, $page1['total']);
        $this->assertSame(3, $page1['last_page']);
        $this->assertSame(8, $page1['figures']['sent_count']);
        $this->assertEqualsWithDelta(36.0, $page1['figures']['median_response_hours'], 0.001);
        $page3 = $this->as($f['owner'])
            ->getJson("/api/v1/bi/approvals/drill-down/approvals$q&per_page=3&page=3")
            ->assertOk()->json('data');
        $this->assertCount(2, $page3['rows']);
        $this->assertSame($page1['figures'], $page3['figures']);

        // Pending group drill-down matches the backlog card.
        $longNoDue = $this->as($f['owner'])
            ->getJson('/api/v1/bi/approvals/drill-down/approvals?group=long_wait_no_due')
            ->assertOk()->json('data');
        $this->assertSame(1, $longNoDue['total']);
        $overdue = $this->as($f['owner'])
            ->getJson('/api/v1/bi/approvals/drill-down/approvals?group=overdue')
            ->assertOk()->json('data');
        $this->assertSame(1, $overdue['total']);
        $this->assertTrue($overdue['rows'][0]['is_overdue']);
    }

    public function test_permissions_split_operational_and_financial(): void
    {
        $f = $this->seedFigures();
        $q = '?from=2026-10-01&to=2026-12-16';

        // PM holds both permissions: operational + money.
        $pmLocked = $this->as($f['pm'])->getJson("/api/v1/bi/approvals/locked-files$q")
            ->assertOk()->json('data');
        $this->assertArrayHasKey('outstanding_balance_total', $pmLocked['totals']);

        // Team Member: visible project only, no money keys anywhere.
        $memberSummary = $this->as($f['member'])->getJson("/api/v1/bi/approvals/summary$q")
            ->assertOk()->json('data');
        $this->assertSame(8, $memberSummary['figures']['sent_count']);
        $this->assertArrayNotHasKey('outstanding_balance_total', $memberSummary['locked_files']);
        $this->assertArrayNotHasKey('outstanding_invoice_count', $memberSummary['locked_files']);
        $memberLocked = $this->as($f['member'])->getJson("/api/v1/bi/approvals/locked-files$q")
            ->assertOk()->json('data');
        $this->assertSame(1, $memberLocked['totals']['armed_count']); // Project B invisible
        $this->assertArrayNotHasKey('outstanding_balance', $memberLocked['rows'][0]);
        $csv = $this->as($f['member'])->get("/api/v1/bi/approvals/locked-files/export$q")
            ->assertOk()->streamedContent();
        $this->assertStringNotContainsString('400', $csv);
        $this->assertStringNotContainsString('Số dư', $csv);

        // Sales/Accountant hold invoices.view but stay out of BI-3.
        $this->as($f['sales'])->getJson("/api/v1/bi/approvals/summary$q")->assertForbidden();
        $this->as($f['accountant'])->getJson("/api/v1/bi/approvals/summary$q")->assertForbidden();
        $this->as($f['accountant'])->getJson("/api/v1/bi/approvals/locked-files$q")->assertForbidden();

        // Approvals permission without invoices.view: full
        // operational data, money keys omitted (independent check).
        config(['rbac.roles.approvals_only' => ['workspace.view', 'projects.view', 'portal.approvals.manage']]);
        Role::create(['key' => 'approvals_only', 'name' => 'Approvals only']);
        $approver = $this->makeMembershipUser(['approvals_only'], $f['agencyId'], ['name' => 'Approver']);
        $locked = $this->as($approver)->getJson("/api/v1/bi/approvals/locked-files$q")
            ->assertOk()->json('data');
        $this->assertSame(2, $locked['totals']['armed_count']);
        $this->assertArrayNotHasKey('outstanding_balance_total', $locked['totals']);
        foreach ($locked['rows'] as $row) {
            $this->assertArrayNotHasKey('outstanding_invoices', $row);
        }
    }

    public function test_team_member_scope_and_tenant_isolation(): void
    {
        $f = $this->seedFigures();
        // A request on the invisible project never reaches the member.
        $hidden = ApprovalRequest::factory()->create([
            'agency_id' => $f['agencyId'], 'project_id' => $f['project2']->id,
            'created_by' => $f['owner']->id, 'status' => ApprovalRequest::STATUS_APPROVED,
            'responded_at' => '2026-10-02 00:00:00', 'responded_by' => $f['owner']->id,
        ]);
        $hidden->forceFill(['created_at' => '2026-10-01 00:00:00'])->save();
        // Another agency's request never leaks either.
        $other = $this->makeMembershipUser([Role::OWNER], null, ['name' => 'Other']);
        $otherProject = Project::factory()->create(['agency_id' => $other->agency_id]);
        $foreign = ApprovalRequest::factory()->create([
            'agency_id' => $other->agency_id, 'project_id' => $otherProject->id,
            'created_by' => $other->id, 'status' => ApprovalRequest::STATUS_APPROVED,
            'responded_at' => '2026-10-02 00:00:00', 'responded_by' => $other->id,
        ]);
        $foreign->forceFill(['created_at' => '2026-10-01 00:00:00'])->save();

        $q = '?from=2026-10-01&to=2026-12-16';
        $member = $this->as($f['member'])->getJson("/api/v1/bi/approvals/summary$q")
            ->assertOk()->json('data');
        $this->assertSame(8, $member['figures']['sent_count']);
        $owner = $this->as($f['owner'])->getJson("/api/v1/bi/approvals/summary$q")
            ->assertOk()->json('data');
        $this->assertSame(9, $owner['figures']['sent_count']);
    }

    public function test_csv_exports_carry_cohort_completion_and_locale(): void
    {
        $f = $this->seedFigures();
        $q = '?from=2026-10-01&to=2026-12-16';

        $vi = $this->as($f['owner'])->get("/api/v1/bi/approvals/clients/export$q&locale=vi")
            ->assertOk()->streamedContent();
        $this->assertStringContainsString('Tỷ lệ hoàn thiện cohort %', $vi);
        $this->assertStringContainsString('Client A', $vi);
        $en = $this->as($f['owner'])->get("/api/v1/bi/approvals/clients/export$q&locale=en")
            ->assertOk()->streamedContent();
        $this->assertStringContainsString('Cohort completion %', $en);
        $locked = $this->as($f['owner'])->get("/api/v1/bi/approvals/locked-files/export$q&locale=en")
            ->assertOk()->streamedContent();
        $this->assertStringContainsString('Outstanding balance', $locked);
        $this->assertStringContainsString('400.00', $locked);
    }

    public function test_missing_responded_at_is_reported_not_zeroed(): void
    {
        $f = $this->seedFigures();
        $legacy = ApprovalRequest::factory()->create([
            'agency_id' => $f['agencyId'], 'project_id' => $f['project']->id,
            'created_by' => $f['owner']->id, 'status' => ApprovalRequest::STATUS_APPROVED,
            'responded_at' => null, 'responded_by' => null,
        ]);
        $legacy->forceFill(['created_at' => '2026-11-15 00:00:00'])->save();

        $data = $this->as($f['owner'])
            ->getJson('/api/v1/bi/approvals/summary?from=2026-10-01&to=2026-12-16')
            ->assertOk()->json('data');
        $this->assertSame(9, $data['figures']['sent_count']);
        $this->assertSame(5, $data['figures']['responded_count']);
        $this->assertSame(1, $data['figures']['missing_responded_at_count']);
        // Median unchanged: the legacy row adds no fake 0h duration.
        $this->assertEqualsWithDelta(36.0, $data['figures']['median_response_hours'], 0.001);
        $this->assertSame(1, $data['data_quality']['missing_responded_by_count']);
    }
}
