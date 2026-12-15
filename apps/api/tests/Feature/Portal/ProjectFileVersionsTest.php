<?php

namespace Tests\Feature\Portal;

use App\Models\Client;
use App\Models\Project;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * BE-033 AP-1 file versions (DEC-042): one logical file, a chain
 * of versions, lists show only the current version, history and
 * old-version downloads stay permission/visibility gated, and an
 * approval pins the concrete version it was created for.
 */
class ProjectFileVersionsTest extends TestCase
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

    private function makeProject(User $owner, int $clientId): Project
    {
        return Project::factory()->create([
            'agency_id' => $owner->agency_id,
            'client_id' => $clientId,
            'status' => Project::STATUS_IN_PROGRESS,
        ]);
    }

    public function test_new_version_replaces_current_and_history_keeps_old(): void
    {
        $owner = $this->makeMembershipUser([Role::OWNER]);
        $client = Client::factory()->create(['agency_id' => $owner->agency_id]);
        $project = $this->makeProject($owner, $client->id);

        $v1 = $this->as($owner)->postJson("/api/v1/projects/{$project->id}/files", [
            'file' => UploadedFile::fake()->createWithContent('design.pdf', 'V1'),
        ])->assertCreated()
            ->assertJsonPath('data.version_number', 1)
            ->assertJsonPath('data.is_current_version', true)
            ->json('data.id');

        $v2 = $this->as($owner)->postJson("/api/v1/projects/{$project->id}/files/{$v1}/versions", [
            'file' => UploadedFile::fake()->createWithContent('design.pdf', 'V2-CONTENT'),
        ])->assertCreated()
            ->assertJsonPath('data.version_number', 2)
            ->assertJsonPath('data.is_current_version', true)
            ->json('data.id');

        // Staff list shows one logical file: the current version.
        $this->as($owner)->getJson("/api/v1/projects/{$project->id}/files")
            ->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $v2)
            ->assertJsonPath('data.0.version_number', 2);

        // History newest first, old version marked superseded.
        $this->as($owner)->getJson("/api/v1/projects/{$project->id}/files/{$v1}/versions")
            ->assertOk()->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.id', $v2)
            ->assertJsonPath('data.0.is_current_version', true)
            ->assertJsonPath('data.1.id', $v1)
            ->assertJsonPath('data.1.is_current_version', false);

        // Old version still downloadable by id.
        $download = $this->as($owner)->get("/api/v1/projects/{$project->id}/files/{$v1}/download");
        $download->assertOk();
        $this->assertSame('V1', $download->streamedContent());
    }

    public function test_portal_sees_current_and_history_but_hidden_versions_stay_hidden(): void
    {
        $owner = $this->makeMembershipUser([Role::OWNER]);
        $client = Client::factory()->create(['agency_id' => $owner->agency_id]);
        $project = $this->makeProject($owner, $client->id);
        $portal = $this->makePortalIdentity($owner->agency_id, $client->id);

        $v1 = $this->as($owner)->postJson("/api/v1/projects/{$project->id}/files", [
            'file' => UploadedFile::fake()->createWithContent('deck.pdf', 'V1'),
        ])->assertCreated()->json('data.id');
        $v2 = $this->as($owner)->postJson("/api/v1/projects/{$project->id}/files/{$v1}/versions", [
            'file' => UploadedFile::fake()->createWithContent('deck.pdf', 'V2'),
        ])->assertCreated()->json('data.id');

        $this->asPortal($portal)->getJson("/api/v1/portal/projects/{$project->id}/files")
            ->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $v2)
            ->assertJsonPath('data.0.version_number', 2);
        $this->asPortal($portal)->getJson("/api/v1/portal/projects/{$project->id}/files/{$v2}/versions")
            ->assertOk()->assertJsonCount(2, 'data');
        $this->asPortal($portal)->get("/api/v1/portal/projects/{$project->id}/files/{$v1}/download")
            ->assertOk();

        // A hidden new version must not leak: Portal keeps seeing v2
        // as its current visible version.
        $this->as($owner)->postJson("/api/v1/projects/{$project->id}/files/{$v2}/versions", [
            'file' => UploadedFile::fake()->createWithContent('deck.pdf', 'V3-SECRET'),
            'client_visible' => false,
        ])->assertCreated()->assertJsonPath('data.version_number', 3);

        $this->asPortal($portal)->getJson("/api/v1/portal/projects/{$project->id}/files")
            ->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $v2);
        $this->asPortal($portal)->getJson("/api/v1/portal/projects/{$project->id}/files/{$v2}/versions")
            ->assertOk()->assertJsonCount(2, 'data');
    }

    public function test_client_versions_only_own_uploads(): void
    {
        $owner = $this->makeMembershipUser([Role::OWNER]);
        $client = Client::factory()->create(['agency_id' => $owner->agency_id]);
        $project = $this->makeProject($owner, $client->id);
        $portal = $this->makePortalIdentity($owner->agency_id, $client->id);

        $own = $this->asPortal($portal)->postJson("/api/v1/portal/projects/{$project->id}/files", [
            'file' => UploadedFile::fake()->createWithContent('brief.pdf', 'B1'),
        ])->assertCreated()->json('data.id');
        $this->asPortal($portal)->postJson("/api/v1/portal/projects/{$project->id}/files/{$own}/versions", [
            'file' => UploadedFile::fake()->createWithContent('brief.pdf', 'B2'),
        ])->assertCreated()->assertJsonPath('data.version_number', 2);

        $agencyFile = $this->as($owner)->postJson("/api/v1/projects/{$project->id}/files", [
            'file' => UploadedFile::fake()->createWithContent('deliverable.pdf', 'D1'),
        ])->assertCreated()->json('data.id');
        $this->asPortal($portal)->postJson("/api/v1/portal/projects/{$project->id}/files/{$agencyFile}/versions", [
            'file' => UploadedFile::fake()->createWithContent('deliverable.pdf', 'HACK'),
        ])->assertNotFound();
    }

    public function test_approval_pins_concrete_version(): void
    {
        $owner = $this->makeMembershipUser([Role::OWNER]);
        $client = Client::factory()->create(['agency_id' => $owner->agency_id]);
        $project = $this->makeProject($owner, $client->id);

        $v1 = $this->as($owner)->postJson("/api/v1/projects/{$project->id}/files", [
            'file' => UploadedFile::fake()->createWithContent('logo.png', 'PNG1'),
        ])->assertCreated()->json('data.id');
        $this->as($owner)->postJson("/api/v1/projects/{$project->id}/files/{$v1}/versions", [
            'file' => UploadedFile::fake()->createWithContent('logo.png', 'PNG2'),
        ])->assertCreated();

        $this->as($owner)->postJson("/api/v1/projects/{$project->id}/approvals", [
            'file_id' => $v1,
        ])->assertCreated()
            ->assertJsonPath('data.file_id', $v1)
            ->assertJsonPath('data.file_version_number', 1);
    }

    public function test_deleting_current_version_resurfaces_previous_and_numbers_never_reuse(): void
    {
        $owner = $this->makeMembershipUser([Role::OWNER]);
        $client = Client::factory()->create(['agency_id' => $owner->agency_id]);
        $project = $this->makeProject($owner, $client->id);

        $v1 = $this->as($owner)->postJson("/api/v1/projects/{$project->id}/files", [
            'file' => UploadedFile::fake()->createWithContent('a.pdf', 'A1'),
        ])->assertCreated()->json('data.id');
        $v2 = $this->as($owner)->postJson("/api/v1/projects/{$project->id}/files/{$v1}/versions", [
            'file' => UploadedFile::fake()->createWithContent('a.pdf', 'A2'),
        ])->assertCreated()->json('data.id');

        $this->as($owner)->deleteJson("/api/v1/projects/{$project->id}/files/{$v2}")
            ->assertNoContent();
        $this->as($owner)->getJson("/api/v1/projects/{$project->id}/files")
            ->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $v1)
            ->assertJsonPath('data.0.is_current_version', true);

        // Next upload continues at 3 — deleted numbers are not reused.
        $this->as($owner)->postJson("/api/v1/projects/{$project->id}/files/{$v1}/versions", [
            'file' => UploadedFile::fake()->createWithContent('a.pdf', 'A3'),
        ])->assertCreated()->assertJsonPath('data.version_number', 3);
    }

    public function test_version_pinned_to_approval_cannot_be_deleted(): void
    {
        $owner = $this->makeMembershipUser([Role::OWNER]);
        $client = Client::factory()->create(['agency_id' => $owner->agency_id]);
        $project = $this->makeProject($owner, $client->id);

        $v1 = $this->as($owner)->postJson("/api/v1/projects/{$project->id}/files", [
            'file' => UploadedFile::fake()->createWithContent('logo.png', 'PNG1'),
        ])->assertCreated()->json('data.id');
        $v2 = $this->as($owner)->postJson("/api/v1/projects/{$project->id}/files/{$v1}/versions", [
            'file' => UploadedFile::fake()->createWithContent('logo.png', 'PNG2'),
        ])->assertCreated()->json('data.id');

        $this->as($owner)->postJson("/api/v1/projects/{$project->id}/approvals", [
            'file_id' => $v2,
        ])->assertCreated();

        // FE-059: deleting the pinned version is blocked, the
        // unpinned older version still deletes cleanly.
        $this->as($owner)->deleteJson("/api/v1/projects/{$project->id}/files/{$v2}")
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'FILE_VERSION_IN_APPROVAL');
        $this->as($owner)->deleteJson("/api/v1/projects/{$project->id}/files/{$v1}")
            ->assertNoContent();
    }

    public function test_cross_tenant_version_access_is_404(): void
    {
        $owner = $this->makeMembershipUser([Role::OWNER]);
        $client = Client::factory()->create(['agency_id' => $owner->agency_id]);
        $project = $this->makeProject($owner, $client->id);
        $fileId = $this->as($owner)->postJson("/api/v1/projects/{$project->id}/files", [
            'file' => UploadedFile::fake()->createWithContent('x.pdf', 'X'),
        ])->assertCreated()->json('data.id');

        $other = $this->makeMembershipUser([Role::OWNER]);
        $this->as($other)->getJson("/api/v1/projects/{$project->id}/files/{$fileId}/versions")
            ->assertNotFound();
        $this->as($other)->postJson("/api/v1/projects/{$project->id}/files/{$fileId}/versions", [
            'file' => UploadedFile::fake()->createWithContent('x.pdf', 'Y'),
        ])->assertNotFound();
    }

    public function test_hiding_a_file_hides_every_version_from_the_portal(): void
    {
        // AP-3 acceptance regression: staff hid the current version
        // but the older still-visible version resurfaced on the
        // Portal. The visibility toggle is a whole-file action.
        $owner = $this->makeMembershipUser([Role::OWNER]);
        $client = Client::factory()->create(['agency_id' => $owner->agency_id]);
        $project = $this->makeProject($owner, $client->id);
        $portal = $this->makePortalIdentity($owner->agency_id, $client->id);

        $v1 = $this->as($owner)->postJson("/api/v1/projects/{$project->id}/files", [
            'file' => UploadedFile::fake()->createWithContent('deck.pdf', 'V1'),
        ])->assertCreated()->json('data.id');
        $v2 = $this->as($owner)->postJson("/api/v1/projects/{$project->id}/files/{$v1}/versions", [
            'file' => UploadedFile::fake()->createWithContent('deck.pdf', 'V2'),
        ])->assertCreated()->json('data.id');

        $this->asPortal($portal)->getJson("/api/v1/portal/projects/{$project->id}/files")
            ->assertOk()->assertJsonCount(1, 'data');

        // Hide from the current version row, as the Workspace UI does.
        $this->as($owner)->patchJson("/api/v1/projects/{$project->id}/files/{$v2}", [
            'client_visible' => false,
        ])->assertOk()->assertJsonPath('data.client_visible', false);

        // Gone everywhere on the Portal: list, version history,
        // downloads of both versions, dashboard recent files.
        $this->asPortal($portal)->getJson("/api/v1/portal/projects/{$project->id}/files")
            ->assertOk()->assertJsonCount(0, 'data');
        $this->asPortal($portal)->getJson("/api/v1/portal/projects/{$project->id}/files/{$v2}/versions")
            ->assertNotFound();
        $this->asPortal($portal)->get("/api/v1/portal/projects/{$project->id}/files/{$v2}/download")
            ->assertNotFound();
        $this->asPortal($portal)->get("/api/v1/portal/projects/{$project->id}/files/{$v1}/download")
            ->assertNotFound();
        $this->asPortal($portal)->getJson('/api/v1/portal/dashboard')
            ->assertOk()->assertJsonCount(0, 'data.recent_files');

        // Showing again restores the whole file for the client.
        $this->as($owner)->patchJson("/api/v1/projects/{$project->id}/files/{$v2}", [
            'client_visible' => true,
        ])->assertOk();
        $this->asPortal($portal)->getJson("/api/v1/portal/projects/{$project->id}/files")
            ->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $v2);
        $this->asPortal($portal)->getJson("/api/v1/portal/projects/{$project->id}/files/{$v2}/versions")
            ->assertOk()->assertJsonCount(2, 'data');
    }
}
