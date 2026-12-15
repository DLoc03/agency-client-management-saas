<?php

namespace Tests\Feature\Auth;

use App\Models\PlatformUser;
use App\Models\Role;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * FE-053: profile picture on the Workspace and Platform surfaces,
 * mirroring the Portal avatar (FE-052) — upload/replace/remove/
 * stream of the caller's OWN avatar only, presence flag on the
 * session payload, storage path never exposed, cross-surface
 * tokens rejected.
 */
class WorkspacePlatformAvatarTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        Storage::fake(config('portal.files.disk'));
    }

    public function test_workspace_avatar_upload_stream_and_delete(): void
    {
        $owner = $this->makeMembershipUser([Role::OWNER]);
        $token = $this->boundTokenFor($owner);

        $this->withFreshToken($token)->get('/api/v1/auth/avatar')->assertNotFound();
        $this->withFreshToken($token)->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.user.has_avatar', false);

        $this->withFreshToken($token)->post('/api/v1/auth/avatar', [
            'file' => UploadedFile::fake()->image('me.png', 64, 64),
        ])->assertOk()->assertJsonPath('data.avatar.present', true);

        $owner->refresh();
        $this->assertNotNull($owner->avatar_path);
        Storage::disk(config('portal.files.disk'))->assertExists($owner->avatar_path);

        $this->withFreshToken($token)->get('/api/v1/auth/avatar')->assertOk();
        $this->withFreshToken($token)->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.user.has_avatar', true)
            ->assertJsonMissingPath('data.user.avatar_path');

        $this->withFreshToken($token)->deleteJson('/api/v1/auth/avatar')
            ->assertOk()->assertJsonPath('data.avatar.present', false);
        $this->withFreshToken($token)->get('/api/v1/auth/avatar')->assertNotFound();

        // Non-image rejected; a Portal token cannot use staff routes.
        $this->withFreshToken($token)->postJson('/api/v1/auth/avatar', [
            'file' => UploadedFile::fake()->create('notes.txt', 10, 'text/plain'),
        ])->assertStatus(422);
        $this->withFreshToken($this->boundTokenFor($owner, 'portal'))
            ->getJson('/api/v1/auth/avatar')
            ->assertStatus(403);
    }

    public function test_member_avatar_streams_within_agency_only(): void
    {
        $owner = $this->makeMembershipUser([Role::OWNER]);
        $member = $this->makeMembershipUser([Role::TEAM_MEMBER], $owner->agency_id);
        $outsider = $this->makeMembershipUser([Role::OWNER]);

        // Member uploads a picture; a fellow member can stream it,
        // an outsider agency cannot (FE-059 avatar sync).
        $this->withFreshToken($this->boundTokenFor($member))->post('/api/v1/auth/avatar', [
            'file' => UploadedFile::fake()->image('member.png', 64, 64),
        ])->assertOk();

        $this->withFreshToken($this->boundTokenFor($owner))
            ->get("/api/v1/users/{$member->id}/avatar")->assertOk();
        $this->withFreshToken($this->boundTokenFor($outsider))
            ->get("/api/v1/users/{$member->id}/avatar")->assertNotFound();

        // No picture set -> 404 so the UI keeps the initial disc.
        $this->withFreshToken($this->boundTokenFor($member))
            ->get("/api/v1/users/{$owner->id}/avatar")->assertNotFound();
    }

    public function test_platform_avatar_upload_stream_and_delete(): void
    {
        $admin = PlatformUser::create([
            'name' => 'Platform Person',
            'email' => 'avatar@platform.test',
            'password' => 'password',
            'role' => PlatformUser::ROLE_CUSTOMER_SERVICE,
        ]);
        $token = $admin->createToken('platform', ['platform'])->plainTextToken;

        $this->withFreshToken($token)->get('/api/v1/platform/auth/avatar')->assertNotFound();
        $this->withFreshToken($token)->getJson('/api/v1/platform/auth/me')
            ->assertOk()
            ->assertJsonPath('data.has_avatar', false);

        // Every platform role manages its own avatar (no permission key).
        $this->withFreshToken($token)->post('/api/v1/platform/auth/avatar', [
            'file' => UploadedFile::fake()->image('me.png', 64, 64),
        ])->assertOk()->assertJsonPath('data.avatar.present', true);

        $admin->refresh();
        $this->assertNotNull($admin->avatar_path);
        $this->assertStringStartsWith('platform-user-'.$admin->id.'/', $admin->avatar_path);
        Storage::disk(config('portal.files.disk'))->assertExists($admin->avatar_path);

        $this->withFreshToken($token)->get('/api/v1/platform/auth/avatar')->assertOk();
        $this->withFreshToken($token)->getJson('/api/v1/platform/auth/me')
            ->assertOk()
            ->assertJsonPath('data.has_avatar', true)
            ->assertJsonMissingPath('data.avatar_path');

        $this->withFreshToken($token)->deleteJson('/api/v1/platform/auth/avatar')
            ->assertOk()->assertJsonPath('data.avatar.present', false);
        $this->withFreshToken($token)->get('/api/v1/platform/auth/avatar')->assertNotFound();

        // A staff token cannot reach the platform avatar routes.
        $owner = $this->makeMembershipUser([Role::OWNER]);
        $this->withFreshToken($this->boundTokenFor($owner))
            ->getJson('/api/v1/platform/auth/avatar')
            ->assertStatus(401);
    }
}
