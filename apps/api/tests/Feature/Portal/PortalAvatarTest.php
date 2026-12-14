<?php

namespace Tests\Feature\Portal;

use App\Models\Client;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * FE-052: the identity's profile picture on the Portal surface —
 * upload/replace/remove/stream of the caller's OWN avatar only,
 * presence flag on the identity payload, storage path never exposed.
 */
class PortalAvatarTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        Storage::fake(config('portal.files.disk'));
    }

    private function asPortal(User $user): static
    {
        return $this->withFreshToken($this->boundTokenFor($user, 'portal'));
    }

    private function portalUser(): User
    {
        $owner = $this->makeMembershipUser([Role::OWNER]);
        $client = Client::factory()->create(['agency_id' => $owner->agency_id]);

        return $this->makePortalIdentity($owner->agency_id, $client->id);
    }

    public function test_upload_stream_replace_and_delete_own_avatar(): void
    {
        $portal = $this->portalUser();

        // No avatar yet: stream 404s, payload flag is false.
        $this->asPortal($portal)->get('/api/v1/portal/auth/avatar')->assertNotFound();
        $this->asPortal($portal)->getJson('/api/v1/portal/auth/me')
            ->assertOk()
            ->assertJsonPath('data.client.has_avatar', false);

        $this->asPortal($portal)->post('/api/v1/portal/auth/avatar', [
            'file' => UploadedFile::fake()->image('me.png', 64, 64),
        ])->assertOk()->assertJsonPath('data.avatar.present', true);

        $portal->refresh();
        $this->assertNotNull($portal->avatar_path);
        Storage::disk(config('portal.files.disk'))->assertExists($portal->avatar_path);
        $firstPath = $portal->avatar_path;

        $this->asPortal($portal)->get('/api/v1/portal/auth/avatar')->assertOk();
        $this->asPortal($portal)->getJson('/api/v1/portal/auth/me')
            ->assertOk()
            ->assertJsonPath('data.client.has_avatar', true)
            ->assertJsonMissingPath('data.client.avatar_path');

        // Replace removes the old file.
        $this->asPortal($portal)->post('/api/v1/portal/auth/avatar', [
            'file' => UploadedFile::fake()->image('new.jpg', 64, 64),
        ])->assertOk();
        $portal->refresh();
        $this->assertNotSame($firstPath, $portal->avatar_path);
        Storage::disk(config('portal.files.disk'))->assertMissing($firstPath);

        // Delete is idempotent and clears the flag.
        $this->asPortal($portal)->deleteJson('/api/v1/portal/auth/avatar')
            ->assertOk()->assertJsonPath('data.avatar.present', false);
        $this->asPortal($portal)->deleteJson('/api/v1/portal/auth/avatar')->assertOk();
        $this->asPortal($portal)->get('/api/v1/portal/auth/avatar')->assertNotFound();
    }

    public function test_avatar_rejects_non_image_and_staff_token(): void
    {
        $portal = $this->portalUser();

        $this->asPortal($portal)->postJson('/api/v1/portal/auth/avatar', [
            'file' => UploadedFile::fake()->create('notes.txt', 10, 'text/plain'),
        ])->assertStatus(422);

        // A staff (app ability) token cannot use the Portal avatar routes.
        $owner = $this->makeMembershipUser([Role::OWNER]);
        $this->withFreshToken($this->boundTokenFor($owner))
            ->getJson('/api/v1/portal/auth/avatar')
            ->assertStatus(403);
    }
}
