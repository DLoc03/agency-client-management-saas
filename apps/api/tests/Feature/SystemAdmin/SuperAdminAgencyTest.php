<?php

namespace Tests\Feature\SystemAdmin;

use App\Models\Agency;
use App\Models\Client;
use App\Models\Invoice;
use App\Models\Project;
use App\Models\Role;
use App\Models\SuperAdmin;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * System Admin agency management (BE-016, docs/SYSTEM_ADMIN_CONTRACT.md
 * D3/D4/D6): creation with first Owner, counters, lock/unlock.
 */
class SuperAdminAgencyTest extends TestCase
{
    use RefreshDatabase;

    private SuperAdmin $admin;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);

        $this->admin = SuperAdmin::create([
            'name' => 'Root Admin',
            'email' => 'root@system.test',
            'password' => 'password',
        ]);
        $this->token = $this->admin->createToken('super-admin', ['super_admin'])->plainTextToken;
    }

    private function asSuperAdmin(): static
    {
        return $this->withFreshToken($this->token);
    }

    private function agencyPayload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Acme Agency',
            'slug' => 'acme-agency',
            'base_currency' => 'USD',
            'timezone' => 'Asia/Ho_Chi_Minh',
            'owner' => [
                'name' => 'Olivia Owner',
                'email' => 'owner@acme.test',
                'password' => 'password123',
            ],
        ], $overrides);
    }

    public function test_create_agency_with_first_owner_and_owner_can_log_in_as_owner(): void
    {
        $response = $this->asSuperAdmin()
            ->postJson('/api/v1/super-admin/agencies', $this->agencyPayload())
            ->assertCreated()
            ->assertJsonPath('data.name', 'Acme Agency')
            ->assertJsonPath('data.slug', 'acme-agency')
            ->assertJsonPath('data.is_locked', false)
            ->assertJsonPath('data.owner.email', 'owner@acme.test')
            ->assertJsonPath('data.counters.staff_members', 1);

        $agencyId = $response->json('data.id');
        $this->assertDatabaseHas('agencies', ['id' => $agencyId, 'slug' => 'acme-agency']);
        $this->assertDatabaseHas('users', ['email' => 'owner@acme.test']);

        // The first Owner signs in through the normal internal login
        // and lands directly on the new agency with the Owner role.
        $login = $this->postJson('/api/v1/auth/login', [
            'email' => 'owner@acme.test',
            'password' => 'password123',
        ])->assertOk()
            ->assertJsonPath('data.agency.id', $agencyId);

        $this->assertContains(Role::OWNER, $login->json('data.user.roles'));
    }

    public function test_create_agency_with_duplicate_slug_is_422(): void
    {
        Agency::factory()->create(['slug' => 'acme-agency']);

        $this->asSuperAdmin()
            ->postJson('/api/v1/super-admin/agencies', $this->agencyPayload())
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'VALIDATION_FAILED')
            ->assertJsonStructure(['error' => ['details' => ['slug']]]);

        $this->assertSame(1, Agency::count());
        $this->assertDatabaseMissing('users', ['email' => 'owner@acme.test']);
    }

    public function test_create_agency_with_duplicate_owner_email_rolls_back_fully(): void
    {
        // An existing identity already owns this email globally.
        $this->makeMembershipUser([], null, ['email' => 'owner@acme.test']);

        $this->asSuperAdmin()
            ->postJson('/api/v1/super-admin/agencies', $this->agencyPayload())
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'VALIDATION_FAILED')
            ->assertJsonStructure(['error' => ['details' => ['owner.email']]]);

        // Full rollback: no agency row, no membership for it.
        $this->assertDatabaseMissing('agencies', ['slug' => 'acme-agency']);
        $this->assertSame(1, Agency::count());
    }

    public function test_counters_match_fixtures_on_list_and_detail(): void
    {
        $owner = $this->makeMembershipUser([Role::OWNER]);
        $agencyId = $owner->agency_id;
        $this->makeMembershipUser([Role::TEAM_MEMBER], $agencyId);

        $clientA = Client::factory()->create(['agency_id' => $agencyId]);
        Client::factory()->create(['agency_id' => $agencyId]);
        // A Portal (client-kind) membership must not inflate the
        // staff counter.
        $this->makePortalIdentity($agencyId, $clientA->id);

        Project::factory()->create(['agency_id' => $agencyId, 'client_id' => $clientA->id]);
        Invoice::factory()->count(3)->create(['agency_id' => $agencyId, 'client_id' => $clientA->id]);

        // A second agency with its own data must not leak in.
        $other = $this->makeMembershipUser([Role::OWNER]);
        Client::factory()->count(5)->create(['agency_id' => $other->agency_id]);

        $this->asSuperAdmin()
            ->getJson('/api/v1/super-admin/agencies?per_page=100')
            ->assertOk()
            ->assertJsonPath('meta.total', 2);

        $this->asSuperAdmin()
            ->getJson("/api/v1/super-admin/agencies/{$agencyId}")
            ->assertOk()
            ->assertJsonPath('data.counters.staff_members', 2)
            ->assertJsonPath('data.counters.clients', 2)
            ->assertJsonPath('data.counters.projects', 1)
            ->assertJsonPath('data.counters.invoices', 3)
            ->assertJsonPath('data.is_locked', false)
            ->assertJsonPath('data.locked_by', null)
            ->assertJsonPath('data.locked_at', null);
    }

    public function test_lock_blocks_staff_and_portal_login_and_revokes_live_tokens_then_unlock_restores(): void
    {
        $owner = $this->makeMembershipUser([Role::OWNER]);
        $agencyId = $owner->agency_id;
        $staffToken = $this->boundTokenFor($owner);

        $client = Client::factory()->create(['agency_id' => $agencyId]);
        // Factory identities all use the password "password".
        $this->makePortalIdentity($agencyId, $client->id, ['email' => 'client@portal.test']);

        // Both surfaces work before the lock.
        $this->withFreshToken($staffToken)->getJson('/api/v1/auth/me')->assertOk();
        $this->postJson('/api/v1/portal/auth/login', [
            'email' => 'client@portal.test',
            'password' => 'password',
        ])->assertOk();

        $this->asSuperAdmin()
            ->postJson("/api/v1/super-admin/agencies/{$agencyId}/lock")
            ->assertOk()
            ->assertJsonPath('data.is_locked', true)
            ->assertJsonPath('data.locked_by', $this->admin->id)
            ->assertJsonPath('data.locked_at', fn ($v) => ! empty($v));

        // Staff login is refused with AGENCY_LOCKED.
        $this->postJson('/api/v1/auth/login', [
            'email' => $owner->email,
            'password' => 'password',
        ])->assertForbidden()
            ->assertJsonPath('error.code', 'AGENCY_LOCKED');

        // Portal login into the locked agency is refused too.
        $this->postJson('/api/v1/portal/auth/login', [
            'email' => 'client@portal.test',
            'password' => 'password',
        ])->assertForbidden()
            ->assertJsonPath('error.code', 'AGENCY_LOCKED');

        // The previously issued staff token was revoked by the lock.
        $this->withFreshToken($staffToken)
            ->getJson('/api/v1/auth/me')
            ->assertUnauthorized();

        // Unlock clears the lock metadata; login works again (the old
        // token stays dead — users sign in again, D3).
        $this->asSuperAdmin()
            ->postJson("/api/v1/super-admin/agencies/{$agencyId}/unlock")
            ->assertOk()
            ->assertJsonPath('data.is_locked', false)
            ->assertJsonPath('data.locked_by', null)
            ->assertJsonPath('data.locked_at', null);

        $this->postJson('/api/v1/auth/login', [
            'email' => $owner->email,
            'password' => 'password',
        ])->assertOk();

        $this->withFreshToken($staffToken)
            ->getJson('/api/v1/auth/me')
            ->assertUnauthorized();
    }

    public function test_unknown_agency_is_404_on_show_lock_and_unlock(): void
    {
        $this->asSuperAdmin()
            ->getJson('/api/v1/super-admin/agencies/999999')
            ->assertNotFound()
            ->assertJsonPath('error.code', 'NOT_FOUND');

        $this->asSuperAdmin()
            ->postJson('/api/v1/super-admin/agencies/999999/lock')
            ->assertNotFound();

        $this->asSuperAdmin()
            ->postJson('/api/v1/super-admin/agencies/999999/unlock')
            ->assertNotFound();
    }
}
