<?php

namespace Tests\Feature\Platform;

use App\Models\Agency;
use App\Models\PlatformAuditLog;
use App\Models\PlatformUser;
use App\Models\Role;
use App\Support\PlatformAudit;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Platform Console soft-delete agency (BE-026, SA-3, DEC-040 D3):
 * only Super Admin (platform.agencies.delete), only an already
 * locked agency, only with the exact slug repeated in the body.
 * After deletion the agency vanishes from list/detail/overview,
 * one agency.deleted audit row is written, members can no longer
 * sign in to that workspace, and the slug stays taken.
 */
class PlatformAgencyDeleteTest extends TestCase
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

    private function makeLockedAgency(array $attrs = []): Agency
    {
        return Agency::factory()->create(array_merge([
            'name' => 'Doomed Co',
            'slug' => 'doomed-co',
            'is_locked' => true,
            'locked_at' => now(),
        ], $attrs));
    }

    public function test_super_admin_soft_deletes_locked_agency_with_exact_slug(): void
    {
        $token = $this->tokenFor($this->makePlatformUser(PlatformUser::ROLE_SUPER_ADMIN));
        $agency = $this->makeLockedAgency();
        $other = Agency::factory()->create(['slug' => 'survivor-co']);

        $this->withFreshToken($token)
            ->deleteJson("/api/v1/platform/agencies/{$agency->id}", ['slug' => 'doomed-co'])
            ->assertOk()
            ->assertJsonPath('data.deleted', true);

        $this->assertSoftDeleted('agencies', ['id' => $agency->id]);

        // FIX-091: still in the list, flagged deleted and sorted
        // after live agencies; gone from detail and overview.
        $list = $this->withFreshToken($token)->getJson('/api/v1/platform/agencies')->assertOk();
        $this->assertSame([$other->id, $agency->id], array_column($list->json('data'), 'id'));
        $this->assertTrue($list->json('data.1.is_deleted'));
        $this->withFreshToken($token)
            ->getJson("/api/v1/platform/agencies/{$agency->id}")
            ->assertNotFound();
        $overview = $this->withFreshToken($token)->getJson('/api/v1/platform/overview')->assertOk();
        $this->assertSame(1, $overview->json('data.metrics.agencies_total'));
        $this->assertSame([], $overview->json('data.locked_agencies'));

        // Exactly one audit row with the snapshot label.
        $rows = PlatformAuditLog::where('action', PlatformAudit::AGENCY_DELETED)->get();
        $this->assertCount(1, $rows);
        $this->assertSame($agency->id, $rows[0]->target_id);
        $this->assertSame('doomed-co', $rows[0]->target_label);
        $this->assertSame('Doomed Co', $rows[0]->metadata['name']);

        // Deleting again answers 404, no second audit row.
        $this->withFreshToken($token)
            ->deleteJson("/api/v1/platform/agencies/{$agency->id}", ['slug' => 'doomed-co'])
            ->assertNotFound();
        $this->assertSame(1, PlatformAuditLog::where('action', PlatformAudit::AGENCY_DELETED)->count());
    }

    public function test_unlocked_agency_is_refused_and_not_deleted(): void
    {
        $token = $this->tokenFor($this->makePlatformUser(PlatformUser::ROLE_SUPER_ADMIN));
        $agency = Agency::factory()->create(['slug' => 'open-co', 'is_locked' => false]);

        $this->withFreshToken($token)
            ->deleteJson("/api/v1/platform/agencies/{$agency->id}", ['slug' => 'open-co'])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'AGENCY_DELETE_REQUIRES_LOCK');

        $this->assertNotSoftDeleted('agencies', ['id' => $agency->id]);
        $this->assertSame(0, PlatformAuditLog::count());
    }

    public function test_wrong_or_missing_slug_is_refused_and_not_deleted(): void
    {
        $token = $this->tokenFor($this->makePlatformUser(PlatformUser::ROLE_SUPER_ADMIN));
        $agency = $this->makeLockedAgency();

        $this->withFreshToken($token)
            ->deleteJson("/api/v1/platform/agencies/{$agency->id}", ['slug' => 'not-the-slug'])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'AGENCY_DELETE_SLUG_MISMATCH');
        $this->withFreshToken($token)
            ->deleteJson("/api/v1/platform/agencies/{$agency->id}")
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'AGENCY_DELETE_SLUG_MISMATCH');

        $this->assertNotSoftDeleted('agencies', ['id' => $agency->id]);
        $this->assertSame(0, PlatformAuditLog::count());
    }

    public function test_only_super_admin_may_delete(): void
    {
        $agency = $this->makeLockedAgency();

        foreach ([PlatformUser::ROLE_PLATFORM_ADMIN, PlatformUser::ROLE_CUSTOMER_SERVICE] as $role) {
            $token = $this->tokenFor($this->makePlatformUser($role));
            $this->withFreshToken($token)
                ->deleteJson("/api/v1/platform/agencies/{$agency->id}", ['slug' => 'doomed-co'])
                ->assertForbidden()
                ->assertJsonPath('error.code', 'FORBIDDEN');
        }

        $this->assertNotSoftDeleted('agencies', ['id' => $agency->id]);
    }

    public function test_staff_portal_and_guest_tokens_are_refused(): void
    {
        $agency = $this->makeLockedAgency();
        $staff = $this->makeMembershipUser([Role::OWNER], $agency->id);

        $this->withFreshToken($this->boundTokenFor($staff, 'app'))
            ->deleteJson("/api/v1/platform/agencies/{$agency->id}", ['slug' => 'doomed-co'])
            ->assertUnauthorized();
        $this->withFreshToken($this->boundTokenFor($staff, 'portal'))
            ->deleteJson("/api/v1/platform/agencies/{$agency->id}", ['slug' => 'doomed-co'])
            ->assertUnauthorized();

        auth()->forgetGuards();
        $this->withHeader('Authorization', '')
            ->deleteJson("/api/v1/platform/agencies/{$agency->id}", ['slug' => 'doomed-co'])
            ->assertUnauthorized();

        $this->assertNotSoftDeleted('agencies', ['id' => $agency->id]);
    }

    public function test_members_cannot_sign_in_to_a_deleted_workspace(): void
    {
        $token = $this->tokenFor($this->makePlatformUser(PlatformUser::ROLE_SUPER_ADMIN));
        $agency = $this->makeLockedAgency();
        $owner = $this->makeMembershipUser([Role::OWNER], $agency->id, [
            'email' => 'owner@doomed.test',
        ]);

        $this->withFreshToken($token)
            ->deleteJson("/api/v1/platform/agencies/{$agency->id}", ['slug' => 'doomed-co'])
            ->assertOk();

        // The deleted workspace is the owner's only membership:
        // login refuses cleanly instead of offering it.
        auth()->forgetGuards();
        $this->withHeader('Authorization', '')
            ->postJson('/api/v1/auth/login', [
                'email' => 'owner@doomed.test',
                'password' => 'password',
            ])
            ->assertForbidden()
            ->assertJsonPath('error.code', 'NO_ACTIVE_MEMBERSHIP');

        // A token bound to the deleted agency (minted here directly,
        // bypassing the lock revocation) is refused by ResolveTenant.
        $this->withFreshToken($this->boundTokenFor($owner, 'app'))
            ->getJson('/api/v1/clients')
            ->assertForbidden()
            ->assertJsonPath('error.code', 'AGENCY_LOCKED');
    }

    public function test_deleted_slug_stays_taken(): void
    {
        $token = $this->tokenFor($this->makePlatformUser(PlatformUser::ROLE_SUPER_ADMIN));
        $agency = $this->makeLockedAgency();

        $this->withFreshToken($token)
            ->deleteJson("/api/v1/platform/agencies/{$agency->id}", ['slug' => 'doomed-co'])
            ->assertOk();

        $this->withFreshToken($token)
            ->postJson('/api/v1/platform/agencies', [
                'name' => 'Doomed Again',
                'slug' => 'doomed-co',
                'base_currency' => 'VND',
                'timezone' => 'Asia/Ho_Chi_Minh',
                'owner' => [
                    'name' => 'New Owner',
                    'email' => 'new@doomed.test',
                    'password' => 'owner-secret-password',
                ],
            ])
            ->assertStatus(422);
    }
}
