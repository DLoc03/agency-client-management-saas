<?php

namespace Tests\Feature\Portal;

use App\Mail\FileCommentMail;
use App\Models\Client;
use App\Models\Notification as AppNotification;
use App\Models\Project;
use App\Models\ProjectFile;
use App\Models\Role;
use App\Models\User;
use App\Support\Notifier;
use App\Support\Tenant;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** AP-3 file comments (DEC-042, BE-035). */
class FileCommentsTest extends TestCase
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

    private function asPortal(User $user): static
    {
        return $this->withFreshToken($this->boundTokenFor($user, 'portal'));
    }

    /** @return array{User, User, Project, ProjectFile, ProjectFile} */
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
        $visible = ProjectFile::factory()->create([
            'agency_id' => $owner->agency_id, 'project_id' => $project->id,
            'uploaded_by' => $owner->id, 'uploader_kind' => 'staff',
            'client_visible' => true, 'version_number' => 2,
        ]);
        $visible->forceFill(['version_group_id' => $visible->id])->save();
        $hidden = ProjectFile::factory()->create([
            'agency_id' => $owner->agency_id, 'project_id' => $project->id,
            'uploaded_by' => $owner->id, 'uploader_kind' => 'staff',
            'client_visible' => false,
        ]);
        $hidden->forceFill(['version_group_id' => $hidden->id])->save();

        return [$owner, $portal, $project, $visible, $hidden];
    }

    public function test_client_comments_on_visible_version_and_staff_is_notified(): void
    {
        [$owner, $portal, $project, $visible] = $this->fixture();

        $this->asPortal($portal)
            ->postJson("/api/v1/portal/projects/{$project->id}/files/{$visible->id}/comments", ['body' => 'Logo hơi nhỏ.'])
            ->assertCreated()
            ->assertJsonPath('data.file_id', $visible->id)
            ->assertJsonPath('data.file_version_number', 2)
            ->assertJsonPath('data.author_kind', 'client');

        $notes = Tenant::bypass(fn () => AppNotification::query()
            ->where('user_id', $owner->id)->where('type', Notifier::TYPE_PORTAL_COMMENT)->get());
        $this->assertCount(1, $notes);
        $this->assertSame($visible->id, $notes[0]->data['file_id']);

        $this->as($owner)
            ->getJson("/api/v1/projects/{$project->id}/files/{$visible->id}/comments")
            ->assertOk()->assertJsonCount(1, 'data');

        // Count rides the file list payload.
        $this->as($owner)->getJson("/api/v1/projects/{$project->id}/files")
            ->assertOk()
            ->assertJsonPath('data.0.comments_count', 1);
    }

    public function test_hidden_file_is_404_for_client_and_history_never_leaks(): void
    {
        [$owner, $portal, $project, $visible, $hidden] = $this->fixture();

        $this->asPortal($portal)
            ->postJson("/api/v1/portal/projects/{$project->id}/files/{$hidden->id}/comments", ['body' => 'x'])
            ->assertNotFound();
        $this->asPortal($portal)
            ->getJson("/api/v1/portal/projects/{$project->id}/files/{$hidden->id}/comments")
            ->assertNotFound();

        // Staff may comment internally on the hidden version; no
        // email leaves and the client history stays clean.
        $this->as($owner)
            ->postJson("/api/v1/projects/{$project->id}/files/{$hidden->id}/comments", ['body' => 'Nội bộ thôi.'])
            ->assertCreated();
        Mail::assertNothingSent();

        $history = $this->asPortal($portal)
            ->getJson("/api/v1/portal/projects/{$project->id}/history")
            ->assertOk()->json('data');
        $this->assertSame([], array_filter($history, fn ($e) => ($e['body'] ?? null) === 'Nội bộ thôi.'));

        $staffHistory = $this->as($owner)
            ->getJson("/api/v1/projects/{$project->id}/history")
            ->assertOk()->json('data');
        $event = collect($staffHistory)->firstWhere('body', 'Nội bộ thôi.');
        $this->assertSame($hidden->id, $event['file_id']);
    }

    public function test_staff_comment_on_visible_file_emails_client(): void
    {
        [$owner, $portal, $project, $visible] = $this->fixture();

        $this->as($owner)
            ->postJson("/api/v1/projects/{$project->id}/files/{$visible->id}/comments", ['body' => 'Bản v2 đã sửa logo.'])
            ->assertCreated()->assertJsonPath('data.author_kind', 'staff');

        Mail::assertSent(FileCommentMail::class, fn ($mail) => $mail->hasTo($portal->email));
    }

    public function test_edit_and_delete_rules_both_sides(): void
    {
        [$owner, $portal, $project, $visible] = $this->fixture();
        $member = $this->makeMembershipUser([Role::TEAM_MEMBER], $owner->agency_id);
        $project->members()->attach($member->id);

        $staffComment = $this->as($owner)
            ->postJson("/api/v1/projects/{$project->id}/files/{$visible->id}/comments", ['body' => 'Gốc.'])
            ->assertCreated()->json('data.id');

        // Another staff member cannot edit the owner's comment.
        $this->as($member)
            ->patchJson("/api/v1/projects/{$project->id}/files/{$visible->id}/comments/{$staffComment}", ['body' => 'Sửa trộm.'])
            ->assertForbidden();
        // Author edits fine.
        $this->as($owner)
            ->patchJson("/api/v1/projects/{$project->id}/files/{$visible->id}/comments/{$staffComment}", ['body' => 'Đã sửa.'])
            ->assertOk()->assertJsonPath('data.body', 'Đã sửa.');

        $clientComment = $this->asPortal($portal)
            ->postJson("/api/v1/portal/projects/{$project->id}/files/{$visible->id}/comments", ['body' => 'Khách góp ý.'])
            ->assertCreated()->json('data.id');

        // Client cannot delete the staff comment; deletes its own.
        $this->asPortal($portal)
            ->deleteJson("/api/v1/portal/projects/{$project->id}/files/{$visible->id}/comments/{$staffComment}")
            ->assertForbidden();
        $this->asPortal($portal)
            ->deleteJson("/api/v1/portal/projects/{$project->id}/files/{$visible->id}/comments/{$clientComment}")
            ->assertNoContent();

        // Owner moderation deletes any staff-side comment.
        $this->as($owner)
            ->deleteJson("/api/v1/projects/{$project->id}/files/{$visible->id}/comments/{$staffComment}")
            ->assertNoContent();
    }
}
