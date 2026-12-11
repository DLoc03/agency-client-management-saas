<?php

namespace Tests\Feature\Platform;

use App\Models\Agency;
use App\Models\Client;
use App\Models\PlatformAuditLog;
use App\Models\PlatformUser;
use App\Models\Role;
use App\Support\PlatformAudit;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Platform Console account management (BE-027, SA-4, DEC-040 D7
 * flipped): Super Admin only; create / rename / re-role /
 * deactivate / reactivate, with the self-deactivation and
 * last-Super-Admin safety rails, every action audited.
 */
class PlatformAccountManagementTest extends TestCase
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
            'email' => $role.'-'.uniqid().'@platform.test',
            'password' => 'password',
            'role' => $role,
        ], $attrs));
    }

    private function tokenFor(PlatformUser $user): string
    {
        return $user->createToken('platform', ['platform'])->plainTextToken;
    }

    public function test_super_admin_manages_accounts_end_to_end(): void
    {
        $admin = $this->makePlatformUser(PlatformUser::ROLE_SUPER_ADMIN, ['email' => 'root@platform.test']);
        $token = $this->tokenFor($admin);

        // Create.
        $created = $this->withFreshToken($token)
            ->postJson('/api/v1/platform/accounts', [
                'name' => 'Casey Service',
                'email' => 'casey@platform.test',
                'password' => 'secret-password',
                'role' => PlatformUser::ROLE_CUSTOMER_SERVICE,
            ])
            ->assertCreated()
            ->assertJsonPath('data.role', 'customer_service')
            ->assertJsonPath('data.is_active', true)
            ->assertJsonPath('data.is_current', false);
        $accountId = $created->json('data.id');
        $this->assertArrayNotHasKey('password', $created->json('data'));

        // Duplicate email and weak password are refused.
        $this->withFreshToken($token)
            ->postJson('/api/v1/platform/accounts', [
                'name' => 'Copy Cat',
                'email' => 'casey@platform.test',
                'password' => 'secret-password',
                'role' => PlatformUser::ROLE_PLATFORM_ADMIN,
            ])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_FAILED');
        $this->withFreshToken($token)
            ->postJson('/api/v1/platform/accounts', [
                'name' => 'Weak Pass',
                'email' => 'weak@platform.test',
                'password' => 'short',
                'role' => PlatformUser::ROLE_PLATFORM_ADMIN,
            ])
            ->assertStatus(422);

        // The new account can sign in; list marks the caller.
        $this->postJson('/api/v1/platform/auth/login', [
            'email' => 'casey@platform.test',
            'password' => 'secret-password',
        ])->assertOk();
        $list = $this->withFreshToken($token)->getJson('/api/v1/platform/accounts')->assertOk();
        $this->assertCount(2, $list->json('data'));
        $mine = collect($list->json('data'))->firstWhere('id', $admin->id);
        $this->assertTrue($mine['is_current']);

        // Rename + promote.
        $this->withFreshToken($token)
            ->patchJson("/api/v1/platform/accounts/{$accountId}", [
                'name' => 'Casey Admin',
                'role' => PlatformUser::ROLE_PLATFORM_ADMIN,
            ])
            ->assertOk()
            ->assertJsonPath('data.name', 'Casey Admin')
            ->assertJsonPath('data.role', 'platform_admin');

        // Deactivate kills its sessions and login; reactivate restores login.
        $account = PlatformUser::findOrFail($accountId);
        $accountToken = $this->tokenFor($account);
        $this->withFreshToken($accountToken)->getJson('/api/v1/platform/auth/me')->assertOk();

        $this->withFreshToken($token)
            ->postJson("/api/v1/platform/accounts/{$accountId}/deactivate")
            ->assertOk()
            ->assertJsonPath('data.is_active', false);
        $this->assertSame(0, $account->tokens()->count());
        $this->withFreshToken($accountToken)->getJson('/api/v1/platform/auth/me')->assertUnauthorized();
        $this->postJson('/api/v1/platform/auth/login', [
            'email' => 'casey@platform.test',
            'password' => 'secret-password',
        ])->assertForbidden()->assertJsonPath('error.code', 'ACCOUNT_DISABLED');

        $this->withFreshToken($token)
            ->postJson("/api/v1/platform/accounts/{$accountId}/reactivate")
            ->assertOk()
            ->assertJsonPath('data.is_active', true);
        $this->postJson('/api/v1/platform/auth/login', [
            'email' => 'casey@platform.test',
            'password' => 'secret-password',
        ])->assertOk();

        // One audit row per action; the password is nowhere in the log.
        foreach ([
            PlatformAudit::ACCOUNT_CREATED,
            PlatformAudit::ACCOUNT_UPDATED,
            PlatformAudit::ACCOUNT_DEACTIVATED,
            PlatformAudit::ACCOUNT_REACTIVATED,
        ] as $action) {
            $rows = PlatformAuditLog::where('action', $action)->get();
            $this->assertCount(1, $rows, $action);
            $this->assertSame($accountId, $rows[0]->target_id);
            $this->assertStringNotContainsString(
                'secret-password',
                json_encode($rows[0]->metadata),
            );
        }
        $updated = PlatformAuditLog::where('action', PlatformAudit::ACCOUNT_UPDATED)->first();
        $this->assertSame('customer_service', $updated->metadata['changes']['role']['from']);
        $this->assertSame('platform_admin', $updated->metadata['changes']['role']['to']);
    }

    public function test_safety_rails_self_and_last_super_admin(): void
    {
        $admin = $this->makePlatformUser(PlatformUser::ROLE_SUPER_ADMIN, ['email' => 'only@platform.test']);
        $token = $this->tokenFor($admin);

        // Cannot deactivate yourself.
        $this->withFreshToken($token)
            ->postJson("/api/v1/platform/accounts/{$admin->id}/deactivate")
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'CANNOT_DEACTIVATE_SELF');

        // Cannot demote the last active Super Admin (even yourself).
        $this->withFreshToken($token)
            ->patchJson("/api/v1/platform/accounts/{$admin->id}", [
                'role' => PlatformUser::ROLE_PLATFORM_ADMIN,
            ])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'PLATFORM_LAST_SUPER_ADMIN');
        $this->assertSame(PlatformUser::ROLE_SUPER_ADMIN, $admin->fresh()->role);

        // With a second Super Admin, demotion works; then the
        // remaining one is protected again.
        $second = $this->makePlatformUser(PlatformUser::ROLE_SUPER_ADMIN, ['email' => 'second@platform.test']);
        $this->withFreshToken($token)
            ->patchJson("/api/v1/platform/accounts/{$second->id}", [
                'role' => PlatformUser::ROLE_PLATFORM_ADMIN,
            ])
            ->assertOk();
        $this->withFreshToken($token)
            ->patchJson("/api/v1/platform/accounts/{$admin->id}", [
                'role' => PlatformUser::ROLE_PLATFORM_ADMIN,
            ])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'PLATFORM_LAST_SUPER_ADMIN');

        // Deactivating an inactive Super Admin is not blocked by
        // the last-admin rail (it holds no active seat).
        $sleeping = $this->makePlatformUser(PlatformUser::ROLE_SUPER_ADMIN, [
            'email' => 'sleeping@platform.test',
            'is_active' => false,
        ]);
        $this->withFreshToken($token)
            ->patchJson("/api/v1/platform/accounts/{$sleeping->id}", [
                'role' => PlatformUser::ROLE_CUSTOMER_SERVICE,
            ])
            ->assertOk();

        $this->withFreshToken($token)
            ->patchJson('/api/v1/platform/accounts/999999', ['name' => 'Ghost'])
            ->assertNotFound();
    }

    public function test_only_super_admin_manages_accounts(): void
    {
        foreach ([PlatformUser::ROLE_PLATFORM_ADMIN, PlatformUser::ROLE_CUSTOMER_SERVICE] as $role) {
            $token = $this->tokenFor($this->makePlatformUser($role));
            $this->withFreshToken($token)->getJson('/api/v1/platform/accounts')->assertForbidden();
            $this->withFreshToken($token)
                ->postJson('/api/v1/platform/accounts', [
                    'name' => 'Nope',
                    'email' => 'nope-'.$role.'@platform.test',
                    'password' => 'secret-password',
                    'role' => PlatformUser::ROLE_CUSTOMER_SERVICE,
                ])
                ->assertForbidden()
                ->assertJsonPath('error.code', 'FORBIDDEN');
        }
        $this->assertSame(0, PlatformAuditLog::count());
    }

    public function test_staff_portal_and_guest_tokens_are_rejected(): void
    {
        $agency = Agency::factory()->create();
        $staff = $this->makeMembershipUser([Role::OWNER], $agency->id);
        $client = Client::factory()->create(['agency_id' => $agency->id]);
        $portal = $this->makePortalIdentity($agency->id, $client->id);

        foreach ([$this->boundTokenFor($staff, 'app'), $this->boundTokenFor($portal, 'portal')] as $token) {
            $this->withFreshToken($token)->getJson('/api/v1/platform/accounts')->assertUnauthorized();
            $this->withFreshToken($token)
                ->postJson('/api/v1/platform/accounts', [
                    'name' => 'Nope',
                    'email' => 'nope@platform.test',
                    'password' => 'secret-password',
                    'role' => PlatformUser::ROLE_SUPER_ADMIN,
                ])
                ->assertUnauthorized();
        }

        auth()->forgetGuards();
        $this->withHeader('Authorization', '')->getJson('/api/v1/platform/accounts')->assertUnauthorized();
    }
}
