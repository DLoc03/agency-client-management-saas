<?php

namespace Tests\Feature\Portal;

use App\Mail\ApprovalReminderMail;
use App\Models\Agency;
use App\Models\ApprovalRequest;
use App\Models\Client;
use App\Models\Notification as AppNotification;
use App\Models\Project;
use App\Models\Role;
use App\Models\User;
use App\Support\Notifier;
use App\Support\Tenant;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * BE-034 AP-2 approval due dates + reminders (DEC-042): optional
 * due_date set at creation or moved afterwards, overdue derived at
 * read time in the agency timezone, client emailed one day before
 * and once overdue (max two per due date, never twice), staff
 * creator notified in-app, mail rendered in the client locale.
 */
class ApprovalDueReminderTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        Mail::fake();
    }

    private function as(User $user): static
    {
        return $this->withFreshToken($this->boundTokenFor($user));
    }

    private function makeProject(User $owner, int $clientId): Project
    {
        return Project::factory()->create([
            'agency_id' => $owner->agency_id,
            'client_id' => $clientId,
            'status' => Project::STATUS_IN_PROGRESS,
        ]);
    }

    private function makeApproval(User $owner, Project $project, array $attrs = []): ApprovalRequest
    {
        return Tenant::run($owner->agency_id, fn () => ApprovalRequest::create(array_merge([
            'project_id' => $project->id,
            'title' => 'Approve the homepage design',
            'created_by' => $owner->id,
            'status' => ApprovalRequest::STATUS_PENDING,
        ], $attrs)));
    }

    public function test_due_date_set_at_creation_and_overdue_derived_in_agency_timezone(): void
    {
        // Agency ahead of UTC: at 2026-12-15 20:00 UTC it is already
        // 2026-12-16 in Ho Chi Minh, so a 15/12 deadline is overdue
        // there even though UTC still calls it due today.
        $agency = Agency::factory()->create(['timezone' => 'Asia/Ho_Chi_Minh']);
        $owner = $this->makeMembershipUser([Role::OWNER], $agency->id);
        $client = Client::factory()->create(['agency_id' => $agency->id]);
        $project = $this->makeProject($owner, $client->id);

        Carbon::setTestNow(Carbon::parse('2026-12-15 20:00:00', 'UTC'));
        try {
            $response = $this->as($owner)
                ->postJson("/api/v1/projects/{$project->id}/approvals", [
                    'title' => 'Approve the homepage design',
                    'due_date' => '2026-12-15',
                ])
                ->assertCreated()
                ->assertJsonPath('data.due_date', '2026-12-15')
                ->assertJsonPath('data.is_overdue', true);

            // Due tomorrow agency-local is not overdue.
            $this->as($owner)
                ->postJson("/api/v1/projects/{$project->id}/approvals", [
                    'title' => 'Approve the logo',
                    'due_date' => '2026-12-16',
                ])
                ->assertCreated()
                ->assertJsonPath('data.is_overdue', false);

            // No deadline: null due date, never overdue.
            $this->as($owner)
                ->postJson("/api/v1/projects/{$project->id}/approvals", [
                    'title' => 'Written hand-over',
                ])
                ->assertCreated()
                ->assertJsonPath('data.due_date', null)
                ->assertJsonPath('data.is_overdue', false);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_due_date_moved_or_cleared_after_creation_resets_reminder_stamps(): void
    {
        $owner = $this->makeMembershipUser([Role::OWNER]);
        $client = Client::factory()->create(['agency_id' => $owner->agency_id]);
        $project = $this->makeProject($owner, $client->id);
        $approval = $this->makeApproval($owner, $project, [
            'due_date' => '2026-12-20',
            'reminder_due_sent_at' => now(),
            'reminder_overdue_sent_at' => now(),
        ]);

        $this->as($owner)
            ->patchJson("/api/v1/projects/{$project->id}/approvals/{$approval->id}", [
                'due_date' => '2026-12-25',
            ])
            ->assertOk()
            ->assertJsonPath('data.due_date', '2026-12-25');

        $approval->refresh();
        $this->assertNull($approval->reminder_due_sent_at);
        $this->assertNull($approval->reminder_overdue_sent_at);

        $this->as($owner)
            ->patchJson("/api/v1/projects/{$project->id}/approvals/{$approval->id}", [
                'due_date' => null,
            ])
            ->assertOk()
            ->assertJsonPath('data.due_date', null)
            ->assertJsonPath('data.is_overdue', false);
    }

    public function test_responded_approval_deadline_is_immutable_and_member_cannot_move_it(): void
    {
        $owner = $this->makeMembershipUser([Role::OWNER]);
        $member = $this->makeMembershipUser([Role::TEAM_MEMBER], $owner->agency_id);
        $client = Client::factory()->create(['agency_id' => $owner->agency_id]);
        $project = $this->makeProject($owner, $client->id);
        $pending = $this->makeApproval($owner, $project, ['due_date' => '2026-12-20']);
        $responded = $this->makeApproval($owner, $project, [
            'status' => ApprovalRequest::STATUS_APPROVED,
            'due_date' => '2026-12-20',
        ]);

        $this->as($owner)
            ->patchJson("/api/v1/projects/{$project->id}/approvals/{$responded->id}", [
                'due_date' => '2026-12-25',
            ])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'APPROVAL_ALREADY_RESPONDED');

        $this->as($member)
            ->patchJson("/api/v1/projects/{$project->id}/approvals/{$pending->id}", [
                'due_date' => '2026-12-25',
            ])
            ->assertForbidden();
    }

    public function test_reminders_email_client_once_per_milestone_and_notify_creator(): void
    {
        $agency = Agency::factory()->create(['timezone' => 'UTC']);
        $owner = $this->makeMembershipUser([Role::OWNER], $agency->id);
        $client = Client::factory()->create(['agency_id' => $agency->id]);
        $clientUser = $this->makePortalIdentity($agency->id, $client->id, ['locale' => 'vi']);
        $project = $this->makeProject($owner, $client->id);

        Carbon::setTestNow(Carbon::parse('2026-12-15 08:00:00', 'UTC'));
        try {
            $dueSoon = $this->makeApproval($owner, $project, ['due_date' => '2026-12-16']);
            $overdue = $this->makeApproval($owner, $project, [
                'title' => 'Approve the logo',
                'due_date' => '2026-12-14',
            ]);
            $noDeadline = $this->makeApproval($owner, $project, ['title' => 'No deadline']);
            $responded = $this->makeApproval($owner, $project, [
                'title' => 'Already approved',
                'status' => ApprovalRequest::STATUS_APPROVED,
                'due_date' => '2026-12-14',
            ]);

            $this->artisan('reminders:run')->assertSuccessful();
            // Second run same day: nothing resends.
            $this->artisan('reminders:run')->assertSuccessful();

            Mail::assertSent(ApprovalReminderMail::class, 2);
            Mail::assertSent(ApprovalReminderMail::class, fn (ApprovalReminderMail $mail) => $mail->hasTo($clientUser->email)
                && $mail->milestone === 'due'
                && $mail->approval->id === $dueSoon->id
                && $mail->mailLocale === 'vi');
            Mail::assertSent(ApprovalReminderMail::class, fn (ApprovalReminderMail $mail) => $mail->hasTo($clientUser->email)
                && $mail->milestone === 'overdue'
                && $mail->approval->id === $overdue->id);

            $this->assertNotNull($dueSoon->refresh()->reminder_due_sent_at);
            $this->assertNull($dueSoon->reminder_overdue_sent_at);
            $this->assertNotNull($overdue->refresh()->reminder_overdue_sent_at);
            $this->assertNull($noDeadline->refresh()->reminder_due_sent_at);
            $this->assertNull($responded->refresh()->reminder_overdue_sent_at);

            $types = Tenant::bypass(fn () => AppNotification::query()
                ->where('user_id', $owner->id)
                ->pluck('type')
                ->all());
            $this->assertContains(Notifier::TYPE_REMINDER_APPROVAL_DUE, $types);
            $this->assertContains(Notifier::TYPE_REMINDER_APPROVAL_OVERDUE, $types);
            $this->assertCount(2, $types);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_portal_payload_carries_due_date_and_overdue_sorted_by_deadline(): void
    {
        $agency = Agency::factory()->create(['timezone' => 'UTC']);
        $owner = $this->makeMembershipUser([Role::OWNER], $agency->id);
        $client = Client::factory()->create(['agency_id' => $agency->id]);
        $clientUser = $this->makePortalIdentity($agency->id, $client->id);
        $project = $this->makeProject($owner, $client->id);

        Carbon::setTestNow(Carbon::parse('2026-12-15 08:00:00', 'UTC'));
        try {
            $this->makeApproval($owner, $project, ['title' => 'Later', 'due_date' => '2026-12-20']);
            $this->makeApproval($owner, $project, ['title' => 'Overdue first', 'due_date' => '2026-12-14']);
            $this->makeApproval($owner, $project, ['title' => 'No deadline last']);

            $response = $this->withFreshToken($this->boundTokenFor($clientUser, 'portal'))
                ->getJson("/api/v1/portal/projects/{$project->id}/approvals")
                ->assertOk();

            $titles = collect($response->json('data'))->pluck('title')->all();
            $this->assertSame(['Overdue first', 'Later', 'No deadline last'], $titles);
            $response->assertJsonPath('data.0.due_date', '2026-12-14')
                ->assertJsonPath('data.0.is_overdue', true)
                ->assertJsonPath('data.1.is_overdue', false);
        } finally {
            Carbon::setTestNow();
        }
    }
}
