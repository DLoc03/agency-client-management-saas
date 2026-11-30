<?php

namespace Tests\Feature\SystemAdmin;

use App\Models\Client;
use App\Models\SuperAdmin;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * System Admin authentication (BE-016, docs/SYSTEM_ADMIN_CONTRACT.md
 * D1/D2): dedicated guard, cross-guard rejection, Artisan-only
 * account creation.
 */
class SuperAdminAuthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    private function makeSuperAdmin(array $attrs = []): SuperAdmin
    {
        return SuperAdmin::create(array_merge([
            'name' => 'Root Admin',
            'email' => 'root@system.test',
            'password' => 'password',
        ], $attrs));
    }

    private function superAdminToken(SuperAdmin $admin): string
    {
        return $admin->createToken('super-admin', ['super_admin'])->plainTextToken;
    }

    public function test_login_succeeds_and_token_carries_only_the_super_admin_ability(): void
    {
        $admin = $this->makeSuperAdmin();

        $response = $this->postJson('/api/v1/super-admin/auth/login', [
            'email' => 'root@system.test',
            'password' => 'password',
        ])->assertOk()
            ->assertJsonPath('data.super_admin.id', $admin->id)
            ->assertJsonPath('data.super_admin.email', 'root@system.test');

        $token = $response->json('data.token');
        $this->assertNotEmpty($token);

        // The token row carries no tenant binding (DEC-033 D1).
        $this->assertDatabaseHas('personal_access_tokens', [
            'tokenable_type' => SuperAdmin::class,
            'tokenable_id' => $admin->id,
            'agency_id' => null,
            'membership_id' => null,
        ]);

        $this->withFreshToken($token)
            ->getJson('/api/v1/super-admin/auth/me')
            ->assertOk()
            ->assertJsonPath('data.email', 'root@system.test');
    }

    public function test_login_with_wrong_password_is_401_invalid_credentials(): void
    {
        $this->makeSuperAdmin();

        $this->postJson('/api/v1/super-admin/auth/login', [
            'email' => 'root@system.test',
            'password' => 'wrong-password',
        ])->assertUnauthorized()
            ->assertJsonPath('error.code', 'INVALID_CREDENTIALS');
    }

    public function test_login_with_unknown_email_is_401_invalid_credentials(): void
    {
        $this->postJson('/api/v1/super-admin/auth/login', [
            'email' => 'nobody@system.test',
            'password' => 'password',
        ])->assertUnauthorized()
            ->assertJsonPath('error.code', 'INVALID_CREDENTIALS');
    }

    public function test_super_admin_credentials_do_not_work_on_the_internal_login(): void
    {
        $this->makeSuperAdmin();

        // The internal login only knows identities (users table).
        $this->postJson('/api/v1/auth/login', [
            'email' => 'root@system.test',
            'password' => 'password',
        ])->assertUnauthorized()
            ->assertJsonPath('error.code', 'INVALID_CREDENTIALS');
    }

    public function test_super_admin_token_is_rejected_on_business_routes(): void
    {
        $token = $this->superAdminToken($this->makeSuperAdmin());

        $this->withFreshToken($token)
            ->getJson('/api/v1/auth/me')
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'UNAUTHENTICATED');

        $this->withFreshToken($token)
            ->getJson('/api/v1/clients')
            ->assertUnauthorized();
    }

    public function test_internal_and_portal_tokens_are_rejected_on_super_admin_routes(): void
    {
        $staff = $this->makeMembershipUser();
        $staffToken = $this->boundTokenFor($staff);

        $this->withFreshToken($staffToken)
            ->getJson('/api/v1/super-admin/auth/me')
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'UNAUTHENTICATED');

        $this->withFreshToken($staffToken)
            ->getJson('/api/v1/super-admin/agencies')
            ->assertUnauthorized();

        $client = Client::factory()->create(['agency_id' => $staff->agency_id]);
        $portal = $this->makePortalIdentity($staff->agency_id, $client->id);
        $portalToken = $this->boundTokenFor($portal, 'portal');

        $this->withFreshToken($portalToken)
            ->getJson('/api/v1/super-admin/auth/me')
            ->assertUnauthorized();
    }

    public function test_guest_is_rejected_on_all_protected_super_admin_routes(): void
    {
        $this->getJson('/api/v1/super-admin/auth/me')->assertUnauthorized();
        $this->getJson('/api/v1/super-admin/agencies')->assertUnauthorized();
        $this->postJson('/api/v1/super-admin/agencies', [])->assertUnauthorized();
        $this->postJson('/api/v1/super-admin/auth/logout')->assertUnauthorized();
    }

    public function test_logout_revokes_the_current_token(): void
    {
        $token = $this->superAdminToken($this->makeSuperAdmin());

        $this->withFreshToken($token)
            ->postJson('/api/v1/super-admin/auth/logout')
            ->assertNoContent();

        $this->withFreshToken($token)
            ->getJson('/api/v1/super-admin/auth/me')
            ->assertUnauthorized();
    }

    public function test_change_password_flow(): void
    {
        $admin = $this->makeSuperAdmin();
        $token = $this->superAdminToken($admin);

        // Wrong current password → 422 CURRENT_PASSWORD_MISMATCH.
        $this->withFreshToken($token)
            ->postJson('/api/v1/super-admin/auth/change-password', [
                'current_password' => 'not-the-password',
                'new_password' => 'new-password-1',
            ])->assertUnprocessable()
            ->assertJsonPath('error.code', 'CURRENT_PASSWORD_MISMATCH');

        $this->withFreshToken($token)
            ->postJson('/api/v1/super-admin/auth/change-password', [
                'current_password' => 'password',
                'new_password' => 'new-password-1',
            ])->assertOk()
            ->assertJsonPath('data.changed', true);

        // Old password no longer works; the new one does.
        $this->postJson('/api/v1/super-admin/auth/login', [
            'email' => 'root@system.test',
            'password' => 'password',
        ])->assertUnauthorized();

        $this->postJson('/api/v1/super-admin/auth/login', [
            'email' => 'root@system.test',
            'password' => 'new-password-1',
        ])->assertOk();
    }

    public function test_artisan_command_creates_a_super_admin(): void
    {
        $this->artisan('super-admin:create')
            ->expectsQuestion('Name', 'Root Admin')
            ->expectsQuestion('Email', 'root@system.test')
            ->expectsQuestion('Password', 'password123')
            ->assertExitCode(0);

        $admin = SuperAdmin::where('email', 'root@system.test')->first();
        $this->assertNotNull($admin);
        $this->assertTrue(Hash::check('password123', $admin->password));

        // And the created account can actually sign in.
        $this->postJson('/api/v1/super-admin/auth/login', [
            'email' => 'root@system.test',
            'password' => 'password123',
        ])->assertOk();
    }

    public function test_artisan_command_rejects_a_duplicate_email(): void
    {
        $this->makeSuperAdmin();

        $this->artisan('super-admin:create')
            ->expectsQuestion('Name', 'Second Admin')
            ->expectsQuestion('Email', 'root@system.test')
            ->expectsQuestion('Password', 'password123')
            ->assertExitCode(1);

        $this->assertSame(1, SuperAdmin::count());
    }
}
