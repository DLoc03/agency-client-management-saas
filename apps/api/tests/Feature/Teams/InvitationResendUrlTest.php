<?php

namespace Tests\Feature\Teams;

use App\Mail\InvitationMail;
use App\Models\Client;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * BE-020: the shared resend path (InvitationController::sendMail)
 * must build the accept URL from the invitation's kind, exactly
 * like the two creation paths — staff invitations land on
 * /accept-invitation, client invitations on
 * /portal/accept-invitation. Before this fix a resent CLIENT
 * invitation mailed the staff path, which cannot complete a
 * Portal acceptance.
 */
class InvitationResendUrlTest extends TestCase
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

    /** Every InvitationMail sent so far, in send order. */
    private function sentInvitationMails(): array
    {
        $mails = [];
        Mail::assertSent(InvitationMail::class, function ($mail) use (&$mails) {
            $mails[] = $mail;

            return true;
        });

        return $mails;
    }

    public function test_resent_staff_invitation_mails_the_staff_accept_path(): void
    {
        Mail::fake();
        $owner = $this->makeMembershipUser();
        $created = $this->as($owner)->postJson('/api/v1/invitations', [
            'email' => 'staff.invitee@example.com',
            'role_ids' => [Role::where('key', Role::TEAM_MEMBER)->value('id')],
        ])->assertCreated();

        $this->as($owner)->postJson('/api/v1/invitations/'.$created->json('data.id').'/resend')
            ->assertOk();

        $mails = $this->sentInvitationMails();
        $this->assertCount(2, $mails);
        $resent = $mails[1];
        $this->assertStringContainsString('/accept-invitation?token=', $resent->acceptUrl);
        $this->assertStringNotContainsString('/portal/accept-invitation', $resent->acceptUrl);
    }

    public function test_resent_client_invitation_mails_the_portal_accept_path(): void
    {
        Mail::fake();
        $owner = $this->makeMembershipUser();
        $client = Client::factory()->create(['agency_id' => $owner->agency_id]);
        $created = $this->as($owner)->postJson("/api/v1/clients/{$client->id}/portal-accounts", [
            'email' => 'client.invitee@example.com',
        ])->assertCreated()
            ->assertJsonPath('data.kind', 'client');

        // The creation mail already used the Portal path; the resend
        // (the shared InvitationController path) must match it.
        $this->as($owner)->postJson('/api/v1/invitations/'.$created->json('data.id').'/resend')
            ->assertOk();

        $mails = $this->sentInvitationMails();
        $this->assertCount(2, $mails);
        $this->assertStringContainsString('/portal/accept-invitation?token=', $mails[0]->acceptUrl);
        $this->assertStringContainsString('/portal/accept-invitation?token=', $mails[1]->acceptUrl);
    }
}
