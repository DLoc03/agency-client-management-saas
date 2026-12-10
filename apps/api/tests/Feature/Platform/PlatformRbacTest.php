<?php

namespace Tests\Feature\Platform;

use App\Models\Agency;
use App\Models\PlatformUser;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Platform Console RBAC (BE-022, DEC-040): the three v1 roles and the
 * permission matrix of config/platform_rbac.php, account deactivation,
 * and the default-deny route declaration rule.
 */
class PlatformRbacTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    private function makePlatformUser(string $role, array $attrs = []): PlatformUser
    {
        return PlatformUser::create(array_merge([
            'name' => 'Platform Person',
            'email' => $role.'@platform.test',
            'password' => 'password',
            'role' => $role,
        ], $attrs));
    }

    private function tokenFor(PlatformUser $user): string
    {
        return $user->createToken('platform', ['platform'])->plainTextToken;
    }

    public function test_customer_service_is_read_only_on_agencies(): void
    {
        $agency = Agency::factory()->create();
        $token = $this->tokenFor($this->makePlatformUser(PlatformUser::ROLE_CUSTOMER_SERVICE));

        // Lookup is allowed (the CS space in v1 is read-only + tickets).
        $this->withFreshToken($token)->getJson('/api/v1/platform/agencies')->assertOk();
        $this->withFreshToken($token)->getJson("/api/v1/platform/agencies/{$agency->id}")->assertOk();

        $this->withFreshToken($token)
            ->postJson('/api/v1/platform/agencies', [])
            ->assertForbidden()
            ->assertJsonPath('error.code', 'FORBIDDEN');

        $this->withFreshToken($token)
            ->postJson("/api/v1/platform/agencies/{$agency->id}/lock")
            ->assertForbidden()
            ->assertJsonPath('error.code', 'FORBIDDEN');

        $this->withFreshToken($token)
            ->postJson("/api/v1/platform/agencies/{$agency->id}/unlock")
            ->assertForbidden();

        $this->assertFalse($agency->fresh()->is_locked);
    }

    public function test_platform_admin_operates_agencies_but_holds_no_destructive_permission(): void
    {
        $agency = Agency::factory()->create();
        $token = $this->tokenFor($this->makePlatformUser(PlatformUser::ROLE_PLATFORM_ADMIN));

        $this->withFreshToken($token)
            ->postJson("/api/v1/platform/agencies/{$agency->id}/lock")
            ->assertOk()
            ->assertJsonPath('data.is_locked', true);

        $this->withFreshToken($token)
            ->postJson("/api/v1/platform/agencies/{$agency->id}/unlock")
            ->assertOk()
            ->assertJsonPath('data.is_locked', false);

        $permissions = $this->withFreshToken($token)
            ->getJson('/api/v1/platform/auth/me')
            ->assertOk()
            ->assertJsonPath('data.role', PlatformUser::ROLE_PLATFORM_ADMIN)
            ->json('data.permissions');

        $this->assertContains('platform.agencies.lock', $permissions);
        $this->assertContains('platform.agencies.create', $permissions);
        // Destructive permissions stay with Super Admin in v1 (DEC-040).
        $this->assertNotContains('platform.agencies.delete', $permissions);
        $this->assertNotContains('platform.accounts.manage', $permissions);
    }

    public function test_me_returns_role_and_permissions_per_role(): void
    {
        $superToken = $this->tokenFor($this->makePlatformUser(PlatformUser::ROLE_SUPER_ADMIN));
        $this->withFreshToken($superToken)
            ->getJson('/api/v1/platform/auth/me')
            ->assertOk()
            ->assertJsonPath('data.role', PlatformUser::ROLE_SUPER_ADMIN)
            ->assertJsonPath('data.permissions', config('platform_rbac.permissions'));

        $csToken = $this->tokenFor($this->makePlatformUser(PlatformUser::ROLE_CUSTOMER_SERVICE));
        $this->withFreshToken($csToken)
            ->getJson('/api/v1/platform/auth/me')
            ->assertOk()
            ->assertJsonPath('data.role', PlatformUser::ROLE_CUSTOMER_SERVICE)
            ->assertJsonPath('data.permissions', config('platform_rbac.roles.customer_service'));
    }

    public function test_login_payload_carries_role_and_permissions(): void
    {
        $this->makePlatformUser(PlatformUser::ROLE_PLATFORM_ADMIN);

        $this->postJson('/api/v1/platform/auth/login', [
            'email' => 'platform_admin@platform.test',
            'password' => 'password',
        ])->assertOk()
            ->assertJsonPath('data.platform_user.role', PlatformUser::ROLE_PLATFORM_ADMIN)
            ->assertJsonPath('data.platform_user.permissions', config('platform_rbac.roles.platform_admin'));
    }

    public function test_deactivated_account_cannot_log_in_and_its_token_dies_immediately(): void
    {
        $user = $this->makePlatformUser(PlatformUser::ROLE_PLATFORM_ADMIN);
        $token = $this->tokenFor($user);

        $this->withFreshToken($token)->getJson('/api/v1/platform/auth/me')->assertOk();

        $user->deactivate();

        // The live token was revoked by the deactivation itself.
        $this->withFreshToken($token)
            ->getJson('/api/v1/platform/auth/me')
            ->assertUnauthorized();

        $this->postJson('/api/v1/platform/auth/login', [
            'email' => 'platform_admin@platform.test',
            'password' => 'password',
        ])->assertForbidden()
            ->assertJsonPath('error.code', 'ACCOUNT_DISABLED');
    }

    public function test_token_of_account_disabled_in_database_is_killed_on_first_use(): void
    {
        $user = $this->makePlatformUser(PlatformUser::ROLE_SUPER_ADMIN);
        $token = $this->tokenFor($user);

        // Bypass deactivate(): flip the flag directly, token still live.
        $user->forceFill(['is_active' => false])->save();

        $this->withFreshToken($token)
            ->getJson('/api/v1/platform/auth/me')
            ->assertForbidden()
            ->assertJsonPath('error.code', 'ACCOUNT_DISABLED');

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_old_super_admin_routes_are_gone(): void
    {
        $token = $this->tokenFor($this->makePlatformUser(PlatformUser::ROLE_SUPER_ADMIN));

        $this->withFreshToken($token)
            ->getJson('/api/v1/super-admin/auth/me')
            ->assertNotFound();

        $this->postJson('/api/v1/super-admin/auth/login', [
            'email' => 'super_admin@platform.test',
            'password' => 'password',
        ])->assertNotFound();
    }

    public function test_every_non_auth_platform_route_declares_a_permission(): void
    {
        // Default-deny (DEC-040): a platform route outside auth/* that
        // forgets its permission declaration fails this test instead of
        // silently opening to every role.
        $checked = 0;
        foreach (Route::getRoutes() as $route) {
            $uri = $route->uri();
            if (! str_starts_with($uri, 'api/v1/platform/') || str_starts_with($uri, 'api/v1/platform/auth/')) {
                continue;
            }
            $checked++;
            $permissions = array_filter(
                $route->gatherMiddleware(),
                fn ($middleware) => is_string($middleware) && str_starts_with($middleware, 'permission:platform.')
            );
            $this->assertNotEmpty($permissions, "Route {$uri} declares no platform permission.");
        }
        $this->assertGreaterThan(0, $checked);
    }

    public function test_artisan_command_creates_account_with_role_option(): void
    {
        $this->artisan('platform:create', ['--role' => 'customer_service'])
            ->expectsQuestion('Name', 'Casey Support')
            ->expectsQuestion('Email', 'casey@platform.test')
            ->expectsQuestion('Password', 'password123')
            ->assertExitCode(0);

        $this->assertDatabaseHas('platform_users', [
            'email' => 'casey@platform.test',
            'role' => PlatformUser::ROLE_CUSTOMER_SERVICE,
            'is_active' => true,
        ]);
    }

    public function test_artisan_command_rejects_an_unknown_role(): void
    {
        $this->artisan('platform:create', ['--role' => 'auditor'])
            ->expectsQuestion('Name', 'Casey Support')
            ->expectsQuestion('Email', 'casey@platform.test')
            ->expectsQuestion('Password', 'password123')
            ->assertExitCode(1);

        $this->assertDatabaseCount('platform_users', 0);
    }
}
