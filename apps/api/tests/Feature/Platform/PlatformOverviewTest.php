<?php

namespace Tests\Feature\Platform;

use App\Models\Agency;
use App\Models\Client;
use App\Models\Invoice;
use App\Models\Membership;
use App\Models\PlatformUser;
use App\Models\Project;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Platform Console system overview (BE-023, SA-1, DEC-040 D5):
 * the basic metric set, active-only membership counting, and the
 * recent / locked short lists behind `platform.overview.view`.
 */
class PlatformOverviewTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    private function tokenForRole(string $role): string
    {
        $user = PlatformUser::create([
            'name' => 'Platform Person',
            'email' => $role.'@platform.test',
            'password' => 'password',
            'role' => $role,
        ]);

        return $user->createToken('platform', ['platform'])->plainTextToken;
    }

    public function test_all_three_roles_can_view_the_overview(): void
    {
        foreach (PlatformUser::ROLES as $role) {
            $this->withFreshToken($this->tokenForRole($role))
                ->getJson('/api/v1/platform/overview')
                ->assertOk()
                ->assertJsonStructure([
                    'data' => [
                        'metrics' => [
                            'agencies_total',
                            'agencies_locked',
                            'users_total',
                            'staff_memberships_active',
                            'client_memberships_active',
                            'projects_total',
                            'invoices_total',
                            'agencies_created_last_30_days',
                        ],
                        'recent_agencies',
                        'locked_agencies',
                    ],
                ]);
        }
    }

    public function test_overview_requires_a_platform_token(): void
    {
        // Guest.
        $this->getJson('/api/v1/platform/overview')->assertUnauthorized();

        // Staff token (cross-surface isolation, DEC-040).
        $owner = $this->makeMembershipUser([Role::OWNER]);
        $this->withFreshToken($this->boundTokenFor($owner, 'app'))
            ->getJson('/api/v1/platform/overview')
            ->assertUnauthorized();

        // Portal token (cross-surface isolation, DEC-040).
        $client = Client::factory()->create(['agency_id' => $owner->agency_id]);
        $portalIdentity = $this->makePortalIdentity($owner->agency_id, $client->id);
        $this->withFreshToken($this->boundTokenFor($portalIdentity, 'portal'))
            ->getJson('/api/v1/platform/overview')
            ->assertUnauthorized();
    }

    public function test_metrics_count_the_system_with_active_memberships_only(): void
    {
        // Two agencies inside the 30-day window (one locked), one old.
        $recent = Agency::factory()->create(['created_at' => now()->subDays(2)]);
        $locked = Agency::factory()->create([
            'created_at' => now()->subDays(10),
            'is_locked' => true,
            'locked_at' => now()->subDay(),
        ]);
        Agency::factory()->create(['created_at' => now()->subDays(45)]);

        // Memberships: 2 active staff, 1 deactivated staff, 1 active
        // client, 1 deactivated client. Deactivated seats must not
        // be counted (DEC-040 D5).
        $this->makeMembershipUser([Role::OWNER], $recent->id);
        $this->makeMembershipUser([Role::TEAM_MEMBER], $locked->id);
        $deactivatedStaff = $this->makeMembershipUser([Role::TEAM_MEMBER], $recent->id);
        $deactivatedStaff->testMembership->forceFill(['is_active' => false])->save();

        $client = Client::factory()->create(['agency_id' => $recent->id]);
        $this->makePortalIdentity($recent->id, $client->id);
        $deactivatedClient = $this->makePortalIdentity($locked->id, $client->id);
        $deactivatedClient->testMembership->forceFill(['is_active' => false])->save();

        // One identity with no membership at all still counts as a
        // user; soft-deleted business rows do not count anywhere.
        User::factory()->create();
        $project = Project::factory()->create(['agency_id' => $recent->id, 'client_id' => $client->id]);
        Project::factory()->create(['agency_id' => $recent->id, 'client_id' => $client->id])
            ->delete();
        Invoice::factory()->count(2)->create(['agency_id' => $recent->id, 'client_id' => $client->id]);
        Invoice::factory()->create(['agency_id' => $recent->id, 'client_id' => $client->id])
            ->delete();
        $this->assertNotNull($project);

        $this->withFreshToken($this->tokenForRole(PlatformUser::ROLE_SUPER_ADMIN))
            ->getJson('/api/v1/platform/overview')
            ->assertOk()
            ->assertJsonPath('data.metrics.agencies_total', 3)
            ->assertJsonPath('data.metrics.agencies_locked', 1)
            // 5 membership identities + 1 bare identity.
            ->assertJsonPath('data.metrics.users_total', 6)
            ->assertJsonPath('data.metrics.staff_memberships_active', 2)
            ->assertJsonPath('data.metrics.client_memberships_active', 1)
            ->assertJsonPath('data.metrics.projects_total', 1)
            ->assertJsonPath('data.metrics.invoices_total', 2)
            ->assertJsonPath('data.metrics.agencies_created_last_30_days', 2);
    }

    public function test_recent_and_locked_lists_are_bounded_and_ordered(): void
    {
        // Seven agencies, newest last; three of them locked at
        // different times.
        $agencies = [];
        for ($i = 0; $i < 7; $i++) {
            $agencies[] = Agency::factory()->create([
                'created_at' => now()->subDays(7 - $i),
            ]);
        }
        foreach ([1 => 3, 4 => 1, 6 => 2] as $index => $lockedDaysAgo) {
            $agencies[$index]->forceFill([
                'is_locked' => true,
                'locked_at' => now()->subDays($lockedDaysAgo),
            ])->save();
        }

        $response = $this->withFreshToken($this->tokenForRole(PlatformUser::ROLE_CUSTOMER_SERVICE))
            ->getJson('/api/v1/platform/overview')
            ->assertOk();

        // Recent: newest first, capped at 5, counters attached.
        $recentIds = collect($response->json('data.recent_agencies'))->pluck('id')->all();
        $this->assertSame(
            [$agencies[6]->id, $agencies[5]->id, $agencies[4]->id, $agencies[3]->id, $agencies[2]->id],
            $recentIds
        );
        $response->assertJsonPath('data.recent_agencies.0.counters.staff_members', 0)
            ->assertJsonPath('data.recent_agencies.0.is_locked', true);

        // Locked: only locked agencies, most recently locked first.
        $lockedIds = collect($response->json('data.locked_agencies'))->pluck('id')->all();
        $this->assertSame(
            [$agencies[4]->id, $agencies[6]->id, $agencies[1]->id],
            $lockedIds
        );
        $response->assertJsonPath('data.locked_agencies.0.is_locked', true);
        $this->assertNotNull($response->json('data.locked_agencies.0.locked_at'));
    }

    public function test_active_membership_metrics_exclude_deleted_agencies(): void
    {
        // FIX-090: same rule as the user directory — a membership in
        // a soft-deleted agency is not a working seat.
        $live = Agency::factory()->create();
        $this->makeMembershipUser([Role::OWNER], $live->id);
        $client = Client::factory()->create(['agency_id' => $live->id]);
        $this->makePortalIdentity($live->id, $client->id);

        $deleted = Agency::factory()->create();
        $this->makeMembershipUser([Role::OWNER], $deleted->id);
        $deletedClient = Client::factory()->create(['agency_id' => $deleted->id]);
        $this->makePortalIdentity($deleted->id, $deletedClient->id);
        $deleted->delete();

        $this->withFreshToken($this->tokenForRole(PlatformUser::ROLE_SUPER_ADMIN))
            ->getJson('/api/v1/platform/overview')
            ->assertOk()
            ->assertJsonPath('data.metrics.agencies_total', 1)
            ->assertJsonPath('data.metrics.staff_memberships_active', 1)
            ->assertJsonPath('data.metrics.client_memberships_active', 1);
    }

    public function test_staff_counter_excludes_deactivated_memberships(): void
    {
        // DEC-040 D5 unified counting: the per-agency staff counter
        // follows the same active-only rule as the overview metrics.
        $owner = $this->makeMembershipUser([Role::OWNER]);
        $deactivated = $this->makeMembershipUser([Role::TEAM_MEMBER], $owner->agency_id);
        $deactivated->testMembership->forceFill(['is_active' => false])->save();

        $this->withFreshToken($this->tokenForRole(PlatformUser::ROLE_SUPER_ADMIN))
            ->getJson("/api/v1/platform/agencies/{$owner->agency_id}")
            ->assertOk()
            ->assertJsonPath('data.counters.staff_members', 1);
    }
}
