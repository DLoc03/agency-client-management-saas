<?php

namespace Tests\Feature\Platform;

use App\Models\Client;
use App\Models\PlatformUser;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Platform Console authentication (BE-022, DEC-040;
 * docs/PLATFORM_CONTRACT.md): dedicated guard, cross-surface
 * rejection, Artisan bootstrap account creation.
 */
class PlatformAuthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    private function makePlatformUser(array $attrs = []): PlatformUser
    {
        return PlatformUser::create(array_merge([
            'name' => 'Root Admin',
            'email' => 'root@system.test',
            'password' => 'password',
        ], $attrs));
    }

    private function platformToken(PlatformUser $admin): string
    {
        return $admin->createToken('platform', ['platform'])->plainTextToken;
    }

    public function test_login_succeeds_and_token_carries_only_the_platform_ability(): void
    {
        $admin = $this->makePlatformUser();

        $response = $this->postJson('/api/v1/platform/auth/login', [
            'email' => 'root@system.test',
            'password' => 'password',
        ])->assertOk()
            ->assertJsonPath('data.platform_user.id', $admin->id)
            ->assertJsonPath('data.platform_user.email', 'root@system.test');

        $token = $response->json('data.token');
        $this->assertNotEmpty($token);

        // The token row carries no tenant binding (DEC-033 D1).
        $this->assertDatabaseHas('personal_access_tokens', [
            'tokenable_type' => PlatformUser::class,
            'tokenable_id' => $admin->id,
            'agency_id' => null,
            'membership_id' => null,
        ]);

        $this->withFreshToken($token)
            ->getJson('/api/v1/platform/auth/me')
            ->assertOk()
            ->assertJsonPath('data.email', 'root@system.test');
    }

    public function test_login_with_wrong_password_is_401_invalid_credentials(): void
    {
        $this->makePlatformUser();

        $this->postJson('/api/v1/platform/auth/login', [
            'email' => 'root@system.test',
            'password' => 'wrong-password',
        ])->assertUnauthorized()
            ->assertJsonPath('error.code', 'INVALID_CREDENTIALS');
    }

    public function test_login_with_unknown_email_is_401_invalid_credentials(): void
    {
        $this->postJson('/api/v1/platform/auth/login', [
            'email' => 'nobody@system.test',
            'password' => 'password',
        ])->assertUnauthorized()
            ->assertJsonPath('error.code', 'INVALID_CREDENTIALS');
    }

    public function test_platform_credentials_do_not_work_on_the_internal_login(): void
    {
        $this->makePlatformUser();

        // The internal login only knows identities (users table).
        $this->postJson('/api/v1/auth/login', [
            'email' => 'root@system.test',
            'password' => 'password',
        ])->assertUnauthorized()
            ->assertJsonPath('error.code', 'INVALID_CREDENTIALS');
    }

    public function test_platform_token_is_rejected_on_business_routes(): void
    {
        $token = $this->platformToken($this->makePlatformUser());

        $this->withFreshToken($token)
            ->getJson('/api/v1/auth/me')
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'UNAUTHENTICATED');

        $this->withFreshToken($token)
            ->getJson('/api/v1/clients')
            ->assertUnauthorized();
    }

    public function test_internal_and_portal_tokens_are_rejected_on_platform_routes(): void
    {
        $staff = $this->makeMembershipUser();
        $staffToken = $this->boundTokenFor($staff);

        $this->withFreshToken($staffToken)
            ->getJson('/api/v1/platform/auth/me')
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'UNAUTHENTICATED');

        $this->withFreshToken($staffToken)
            ->getJson('/api/v1/platform/agencies')
            ->assertUnauthorized();

        $client = Client::factory()->create(['agency_id' => $staff->agency_id]);
        $portal = $this->makePortalIdentity($staff->agency_id, $client->id);
        $portalToken = $this->boundTokenFor($portal, 'portal');

        $this->withFreshToken($portalToken)
            ->getJson('/api/v1/platform/auth/me')
            ->assertUnauthorized();
    }

    public function test_guest_is_rejected_on_all_protected_platform_routes(): void
    {
        $this->getJson('/api/v1/platform/auth/me')->assertUnauthorized();
        $this->getJson('/api/v1/platform/agencies')->assertUnauthorized();
        $this->postJson('/api/v1/platform/agencies', [])->assertUnauthorized();
        $this->postJson('/api/v1/platform/auth/logout')->assertUnauthorized();
    }

    public function test_logout_revokes_the_current_token(): void
    {
        $token = $this->platformToken($this->makePlatformUser());

        $this->withFreshToken($token)
            ->postJson('/api/v1/platform/auth/logout')
            ->assertNoContent();

        $this->withFreshToken($token)
            ->getJson('/api/v1/platform/auth/me')
            ->assertUnauthorized();
    }

    public function test_change_password_flow(): void
    {
        $admin = $this->makePlatformUser();
        $token = $this->platformToken($admin);

        // Wrong current password → 422 CURRENT_PASSWORD_MISMATCH.
        $this->withFreshToken($token)
            ->postJson('/api/v1/platform/auth/change-password', [
                'current_password' => 'not-the-password',
                'new_password' => 'new-password-1',
            ])->assertUnprocessable()
            ->assertJsonPath('error.code', 'CURRENT_PASSWORD_MISMATCH');

        $this->withFreshToken($token)
            ->postJson('/api/v1/platform/auth/change-password', [
                'current_password' => 'password',
                'new_password' => 'new-password-1',
            ])->assertOk()
            ->assertJsonPath('data.changed', true);

        // Old password no longer works; the new one does.
        $this->postJson('/api/v1/platform/auth/login', [
            'email' => 'root@system.test',
            'password' => 'password',
        ])->assertUnauthorized();

        $this->postJson('/api/v1/platform/auth/login', [
            'email' => 'root@system.test',
            'password' => 'new-password-1',
        ])->assertOk();
    }

    public function test_artisan_command_creates_a_platform_account(): void
    {
        $this->artisan('super-admin:create')
            ->expectsQuestion('Name', 'Root Admin')
            ->expectsQuestion('Email', 'root@system.test')
            ->expectsQuestion('Password', 'password123')
            ->assertExitCode(0);

        $admin = PlatformUser::where('email', 'root@system.test')->first();
        $this->assertNotNull($admin);
        $this->assertTrue(Hash::check('password123', $admin->password));

        // And the created account can actually sign in.
        $this->postJson('/api/v1/platform/auth/login', [
            'email' => 'root@system.test',
            'password' => 'password123',
        ])->assertOk();
    }

    public function test_artisan_command_rejects_a_duplicate_email(): void
    {
        $this->makePlatformUser();

        $this->artisan('super-admin:create')
            ->expectsQuestion('Name', 'Second Admin')
            ->expectsQuestion('Email', 'root@system.test')
            ->expectsQuestion('Password', 'password123')
            ->assertExitCode(1);

        $this->assertSame(1, PlatformUser::count());
    }
}
