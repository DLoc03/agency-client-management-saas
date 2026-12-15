<?php

namespace Tests\Feature\Platform;

use App\Models\Agency;
use App\Models\Client;
use App\Models\Membership;
use App\Models\PlatformAuditLog;
use App\Models\PlatformUser;
use App\Models\Role;
use App\Models\User;
use App\Support\PlatformAudit;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Platform Console cross-agency user management (BE-027, SA-4,
 * DEC-040 D4 level b): search identities, inspect memberships
 * across agencies, deactivate/reactivate the identity with
 * immediate token revocation. Customer Service looks up only.
 */
class PlatformUserManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    private function makePlatformUser(string $role): PlatformUser
    {
        return PlatformUser::create([
            'name' => 'Platform Person',
            'email' => $role.'@platform.test',
            'password' => 'password',
            'role' => $role,
        ]);
    }

    private function tokenFor(PlatformUser $user): string
    {
        return $user->createToken('platform', ['platform'])->plainTextToken;
    }

    public function test_search_and_detail_show_memberships_across_agencies(): void
    {
        $token = $this->tokenFor($this->makePlatformUser(PlatformUser::ROLE_CUSTOMER_SERVICE));

        $staffAgency = Agency::factory()->create(['name' => 'Staff Co', 'slug' => 'staff-co']);
        $person = $this->makeMembershipUser(
            [Role::OWNER],
            $staffAgency->id,
            ['name' => 'Pat Person', 'email' => 'pat@person.test'],
        );

        $portalAgency = Agency::factory()->create(['name' => 'Portal Co', 'slug' => 'portal-co', 'is_locked' => true]);
        $client = Client::factory()->create(['agency_id' => $portalAgency->id, 'name' => 'Pat Client Co']);
        Membership::create([
            'user_id' => $person->id,
            'agency_id' => $portalAgency->id,
            'kind' => Membership::KIND_CLIENT,
            'client_id' => $client->id,
            'is_active' => true,
        ]);
        User::factory()->create(['name' => 'Someone Else', 'email' => 'else@person.test']);

        // Search by name fragment and by exact email.
        $bySearch = $this->withFreshToken($token)
            ->getJson('/api/v1/platform/users?search=pat@person')
            ->assertOk();
        $this->assertSame([$person->id], array_column($bySearch->json('data'), 'id'));
        $this->assertSame(2, $bySearch->json('data.0.memberships_count'));
        $this->assertSame(2, $bySearch->json('data.0.active_memberships_count'));
        $this->assertArrayNotHasKey('password', $bySearch->json('data.0'));

        $byEmail = $this->withFreshToken($token)
            ->getJson('/api/v1/platform/users?email=else@person.test')
            ->assertOk();
        $this->assertCount(1, $byEmail->json('data'));
        $this->assertSame('Someone Else', $byEmail->json('data.0.name'));

        // Detail: both memberships, kinds, roles, client, lock state.
        $detail = $this->withFreshToken($token)
            ->getJson("/api/v1/platform/users/{$person->id}")
            ->assertOk()
            ->assertJsonPath('data.email', 'pat@person.test')
            ->assertJsonPath('data.is_active', true);
        $memberships = collect($detail->json('data.memberships'));
        $this->assertCount(2, $memberships);

        $staff = $memberships->firstWhere('kind', 'staff');
        $this->assertSame('staff-co', $staff['agency']['slug']);
        $this->assertFalse($staff['agency']['is_locked']);
        $this->assertContains(Role::OWNER, $staff['roles']);
        $this->assertNull($staff['client']);

        $portal = $memberships->firstWhere('kind', 'client');
        $this->assertSame('portal-co', $portal['agency']['slug']);
        $this->assertTrue($portal['agency']['is_locked']);
        $this->assertSame('Pat Client Co', $portal['client']['name']);
        $this->assertSame([], $portal['roles']);

        $this->withFreshToken($token)
            ->getJson('/api/v1/platform/users/999999')
            ->assertNotFound();
    }

    public function test_deactivate_kills_tokens_and_blocks_login_then_reactivate_restores(): void
    {
        $token = $this->tokenFor($this->makePlatformUser(PlatformUser::ROLE_PLATFORM_ADMIN));
        $agency = Agency::factory()->create(['slug' => 'home-co']);
        $person = $this->makeMembershipUser(
            [Role::OWNER],
            $agency->id,
            ['email' => 'victim@person.test', 'password' => 'password'],
        );
        $staffToken = $this->boundTokenFor($person, 'app');
        $bystander = $this->makeMembershipUser([Role::OWNER], $agency->id, ['email' => 'safe@person.test']);
        $bystanderToken = $this->boundTokenFor($bystander, 'app');

        // The staff session works before deactivation.
        $this->withFreshToken($staffToken)->getJson('/api/v1/auth/me')->assertOk();

        $this->withFreshToken($token)
            ->postJson("/api/v1/platform/users/{$person->id}/deactivate")
            ->assertOk()
            ->assertJsonPath('data.is_active', false);

        // Token rows are gone; the live session and login both refuse.
        $this->assertSame(0, $person->tokens()->count());
        $this->withFreshToken($staffToken)->getJson('/api/v1/auth/me')->assertUnauthorized();
        $this->postJson('/api/v1/auth/login', [
            'email' => 'victim@person.test',
            'password' => 'password',
        ])->assertForbidden()->assertJsonPath('error.code', 'ACCOUNT_DISABLED');

        // A token minted after deactivation (race/restore) still dies
        // on first tenant use and is dropped.
        $survivor = $this->boundTokenFor($person->fresh(), 'app');
        $this->withFreshToken($survivor)
            ->getJson('/api/v1/auth/me')
            ->assertForbidden()
            ->assertJsonPath('error.code', 'ACCOUNT_DISABLED');
        $this->assertSame(0, $person->tokens()->count());

        // The bystander is untouched; exactly one audit row.
        $this->withFreshToken($bystanderToken)->getJson('/api/v1/auth/me')->assertOk();
        $rows = PlatformAuditLog::where('action', PlatformAudit::USER_DEACTIVATED)->get();
        $this->assertCount(1, $rows);
        $this->assertSame($person->id, $rows[0]->target_id);
        $this->assertSame('victim@person.test', $rows[0]->target_label);

        // Deactivating again is a no-op: no second audit row.
        $this->withFreshToken($token)
            ->postJson("/api/v1/platform/users/{$person->id}/deactivate")
            ->assertOk();
        $this->assertSame(1, PlatformAuditLog::where('action', PlatformAudit::USER_DEACTIVATED)->count());

        // Reactivate: login works again, old tokens stay dead.
        $this->withFreshToken($token)
            ->postJson("/api/v1/platform/users/{$person->id}/reactivate")
            ->assertOk()
            ->assertJsonPath('data.is_active', true);
        $this->assertSame(1, PlatformAuditLog::where('action', PlatformAudit::USER_REACTIVATED)->count());
        $this->postJson('/api/v1/auth/login', [
            'email' => 'victim@person.test',
            'password' => 'password',
        ])->assertOk();
    }

    public function test_membership_in_deleted_agency_is_not_counted_active(): void
    {
        // FIX-090: the list read "1 active" for a person whose only
        // agency was soft-deleted; the detail flagged it deleted.
        $token = $this->tokenFor($this->makePlatformUser(PlatformUser::ROLE_CUSTOMER_SERVICE));

        $liveAgency = Agency::factory()->create(['slug' => 'live-co']);
        $person = $this->makeMembershipUser(
            [Role::OWNER],
            $liveAgency->id,
            ['email' => 'gone@person.test'],
        );
        $deletedAgency = Agency::factory()->create(['slug' => 'gone-co']);
        Membership::create([
            'user_id' => $person->id,
            'agency_id' => $deletedAgency->id,
            'kind' => Membership::KIND_STAFF,
            'is_active' => true,
        ]);
        $deletedAgency->delete();

        $list = $this->withFreshToken($token)
            ->getJson('/api/v1/platform/users?email=gone@person.test')
            ->assertOk();
        // Total still matches the detail list; active excludes the
        // membership in the deleted agency.
        $this->assertSame(2, $list->json('data.0.memberships_count'));
        $this->assertSame(1, $list->json('data.0.active_memberships_count'));
        // FIX-091: the list labels the deleted agency explicitly.
        $this->assertSame(1, $list->json('data.0.deleted_agency_memberships_count'));
        // Still has a usable membership, so the status stays active.
        $this->assertSame('active', $list->json('data.0.platform_status'));

        // FIX-091 follow-up: a person whose ONLY agency was deleted
        // must not read "active" in the Status column.
        $stranded = $this->makeMembershipUser(
            [Role::OWNER],
            $deletedAgency->id,
            ['email' => 'stranded@person.test'],
        );
        $strandedList = $this->withFreshToken($token)
            ->getJson('/api/v1/platform/users?email=stranded@person.test')
            ->assertOk();
        $this->assertSame(0, $strandedList->json('data.0.active_memberships_count'));
        $this->assertSame('agency_deleted', $strandedList->json('data.0.platform_status'));
        $strandedDetail = $this->withFreshToken($token)
            ->getJson("/api/v1/platform/users/{$stranded->id}")
            ->assertOk();
        $this->assertSame('agency_deleted', $strandedDetail->json('data.platform_status'));

        // A deactivated identity keeps its own status even when its
        // only agency is deleted.
        User::whereKey($stranded->id)->update(['is_active' => false]);
        $deactivatedList = $this->withFreshToken($token)
            ->getJson('/api/v1/platform/users?email=stranded@person.test')
            ->assertOk();
        $this->assertSame('deactivated', $deactivatedList->json('data.0.platform_status'));

        $detail = $this->withFreshToken($token)
            ->getJson("/api/v1/platform/users/{$person->id}")
            ->assertOk();
        $gone = collect($detail->json('data.memberships'))
            ->firstWhere('agency.slug', 'gone-co');
        $this->assertTrue($gone['agency']['is_deleted']);
    }

    public function test_customer_service_can_look_up_but_not_deactivate(): void
    {
        $token = $this->tokenFor($this->makePlatformUser(PlatformUser::ROLE_CUSTOMER_SERVICE));
        $person = User::factory()->create();

        $this->withFreshToken($token)->getJson('/api/v1/platform/users')->assertOk();
        $this->withFreshToken($token)
            ->postJson("/api/v1/platform/users/{$person->id}/deactivate")
            ->assertForbidden()
            ->assertJsonPath('error.code', 'FORBIDDEN');
        $this->assertTrue($person->fresh()->is_active);
        $this->assertSame(0, PlatformAuditLog::count());
    }

    public function test_staff_portal_and_guest_tokens_are_rejected(): void
    {
        $agency = Agency::factory()->create();
        $staff = $this->makeMembershipUser([Role::OWNER], $agency->id);
        $client = Client::factory()->create(['agency_id' => $agency->id]);
        $portal = $this->makePortalIdentity($agency->id, $client->id);
        $person = User::factory()->create();

        foreach ([$this->boundTokenFor($staff, 'app'), $this->boundTokenFor($portal, 'portal')] as $token) {
            $this->withFreshToken($token)->getJson('/api/v1/platform/users')->assertUnauthorized();
            $this->withFreshToken($token)
                ->postJson("/api/v1/platform/users/{$person->id}/deactivate")
                ->assertUnauthorized();
        }

        auth()->forgetGuards();
        $this->withHeader('Authorization', '')->getJson('/api/v1/platform/users')->assertUnauthorized();
    }
}
