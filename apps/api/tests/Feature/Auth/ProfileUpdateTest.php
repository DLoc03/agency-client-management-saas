<?php

namespace Tests\Feature\Auth;

use App\Models\Agency;
use App\Models\Client;
use App\Models\Membership;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * BE-018 (DEC-035): the profile PATCH grows from locale-only
 * (BE-013) into a real self-service profile — `name` lands on the
 * identity, `job_title` / `phone` land on the membership the token
 * is bound to and nowhere else, the response carries the bound
 * membership payload (D2) and the identity payload gains
 * `last_login_at` (D7). The Portal mirror applies name/locale only
 * (D8) and gains the change-password endpoint the staff surface has
 * always had, with identical semantics (D3).
 */
class ProfileUpdateTest extends TestCase
{
    use RefreshDatabase;

    public function test_staff_patch_name_only_updates_the_identity_and_keeps_locale(): void
    {
        $user = $this->makeMembershipUser(userAttrs: [
            'name' => 'Old Name',
            'locale' => 'en',
            'last_login_at' => now()->subDay(),
        ]);
        $token = $this->boundTokenFor($user);

        $this->withFreshToken($token)
            ->patchJson('/api/v1/auth/profile', ['name' => 'New Name'])
            ->assertOk()
            ->assertJsonPath('data.name', 'New Name')
            ->assertJsonPath('data.locale', 'en')
            ->assertJsonPath('data.membership.id', $user->testMembership->id)
            ->assertJsonStructure(['data' => ['last_login_at', 'membership' => ['job_title', 'phone']]]);

        $this->assertDatabaseHas('users', ['id' => $user->id, 'name' => 'New Name', 'locale' => 'en']);
    }

    public function test_staff_patch_job_title_and_phone_land_on_the_current_membership_only(): void
    {
        $user = $this->makeMembershipUser();
        $current = $user->testMembership;

        $otherAgency = Agency::factory()->create();
        $other = Membership::create([
            'user_id' => $user->id,
            'agency_id' => $otherAgency->id,
            'kind' => Membership::KIND_STAFF,
            'is_active' => true,
            'job_title' => 'Other Role',
            'phone' => '111',
        ]);

        $token = $this->boundTokenFor($user);

        $this->withFreshToken($token)
            ->patchJson('/api/v1/auth/profile', ['job_title' => 'Delivery Lead', 'phone' => '0909000111'])
            ->assertOk()
            ->assertJsonPath('data.membership.job_title', 'Delivery Lead')
            ->assertJsonPath('data.membership.phone', '0909000111');

        $this->assertDatabaseHas('memberships', [
            'id' => $current->id, 'job_title' => 'Delivery Lead', 'phone' => '0909000111',
        ]);
        // The same identity's membership in the other workspace is
        // untouched — job title and phone are per-workspace (D1).
        $this->assertDatabaseHas('memberships', [
            'id' => $other->id, 'job_title' => 'Other Role', 'phone' => '111',
        ]);

        // An empty string clears the value, like the member detail form.
        $this->withFreshToken($token)
            ->patchJson('/api/v1/auth/profile', ['job_title' => ''])
            ->assertOk()
            ->assertJsonPath('data.membership.job_title', null);

        $this->assertDatabaseHas('memberships', ['id' => $current->id, 'job_title' => null]);
    }

    public function test_profile_patch_rejects_overlong_fields(): void
    {
        $user = $this->makeMembershipUser();
        $token = $this->boundTokenFor($user);

        $this->withFreshToken($token)
            ->patchJson('/api/v1/auth/profile', ['name' => str_repeat('a', 256)])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_FAILED');

        $this->withFreshToken($token)
            ->patchJson('/api/v1/auth/profile', ['phone' => str_repeat('1', 51)])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_FAILED');
    }

    public function test_membership_payload_carries_job_title_and_phone(): void
    {
        $user = $this->makeMembershipUser();
        $user->testMembership->forceFill(['job_title' => 'Founder', 'phone' => '0123'])->save();
        $token = $this->boundTokenFor($user);

        $this->withFreshToken($token)
            ->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.membership.job_title', 'Founder')
            ->assertJsonPath('data.membership.phone', '0123');
    }

    public function test_portal_patch_name_updates_identity_but_job_title_is_never_applied(): void
    {
        $agency = Agency::factory()->create();
        $client = Client::factory()->create(['agency_id' => $agency->id]);
        $user = $this->makePortalIdentity($agency->id, $client->id, ['name' => 'Client Old']);
        $token = $this->boundTokenFor($user, 'portal');

        $this->withFreshToken($token)
            ->patchJson('/api/v1/portal/auth/profile', [
                'name' => 'Client New',
                'job_title' => 'Boss',
                'phone' => '999',
            ])
            ->assertOk()
            ->assertJsonPath('data.name', 'Client New')
            ->assertJsonPath('data.membership.client.id', $client->id)
            ->assertJsonPath('data.membership.job_title', null);

        $this->assertDatabaseHas('users', ['id' => $user->id, 'name' => 'Client New']);
        // A client membership has no internal job title: the fields
        // are accepted by the shared request but never written (D8).
        $this->assertDatabaseHas('memberships', [
            'id' => $user->testMembership->id, 'job_title' => null, 'phone' => null,
        ]);
    }

    public function test_portal_change_password_happy_path_and_token_policy(): void
    {
        $agency = Agency::factory()->create();
        $client = Client::factory()->create(['agency_id' => $agency->id]);
        $user = $this->makePortalIdentity($agency->id, $client->id);
        $current = $this->boundTokenFor($user, 'portal');
        $otherDevice = $this->boundTokenFor($user, 'portal');

        $this->withFreshToken($current)
            ->postJson('/api/v1/portal/auth/change-password', [
                'current_password' => 'password',
                'new_password' => 'newsecret123',
            ])
            ->assertOk()
            ->assertJsonPath('data.changed', true);

        $this->assertTrue(Hash::check('newsecret123', $user->fresh()->password));

        // Every other token of the identity is revoked; the token
        // that made the change stays valid (staff semantics, D3).
        $this->withFreshToken($otherDevice)
            ->getJson('/api/v1/portal/auth/me')
            ->assertUnauthorized();

        $this->withFreshToken($current)
            ->getJson('/api/v1/portal/auth/me')
            ->assertOk();

        // And the new password signs in.
        $this->postJson('/api/v1/portal/auth/login', [
            'email' => $user->email,
            'password' => 'newsecret123',
        ])->assertOk();
    }

    public function test_portal_change_password_wrong_current_and_short_new_password(): void
    {
        $agency = Agency::factory()->create();
        $client = Client::factory()->create(['agency_id' => $agency->id]);
        $user = $this->makePortalIdentity($agency->id, $client->id, ['locale' => 'en']);
        $token = $this->boundTokenFor($user, 'portal');

        $this->withFreshToken($token)
            ->postJson('/api/v1/portal/auth/change-password', [
                'current_password' => 'not-the-password',
                'new_password' => 'newsecret123',
            ])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'CURRENT_PASSWORD_MISMATCH')
            ->assertJsonPath('error.message', 'The current password is incorrect.');

        $this->withFreshToken($token)
            ->postJson('/api/v1/portal/auth/change-password', [
                'current_password' => 'password',
                'new_password' => 'short',
            ])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_FAILED');

        $this->assertTrue(Hash::check('password', $user->fresh()->password));
    }

    public function test_staff_change_password_still_revokes_other_tokens(): void
    {
        $user = $this->makeMembershipUser();
        $current = $this->boundTokenFor($user);
        $otherDevice = $this->boundTokenFor($user);

        $this->withFreshToken($current)
            ->postJson('/api/v1/auth/change-password', [
                'current_password' => 'password',
                'new_password' => 'newsecret123',
            ])
            ->assertOk()
            ->assertJsonPath('data.changed', true);

        $this->withFreshToken($otherDevice)
            ->getJson('/api/v1/auth/me')
            ->assertUnauthorized();

        $this->withFreshToken($current)
            ->getJson('/api/v1/auth/me')
            ->assertOk();
    }

    public function test_change_password_routes_reject_foreign_surface_tokens(): void
    {
        $staff = $this->makeMembershipUser();
        $staffToken = $this->boundTokenFor($staff);

        $this->withFreshToken($staffToken)
            ->postJson('/api/v1/portal/auth/change-password', [
                'current_password' => 'password',
                'new_password' => 'newsecret123',
            ])
            ->assertForbidden();

        $agency = Agency::factory()->create();
        $client = Client::factory()->create(['agency_id' => $agency->id]);
        $portal = $this->makePortalIdentity($agency->id, $client->id);
        $portalToken = $this->boundTokenFor($portal, 'portal');

        $this->withFreshToken($portalToken)
            ->postJson('/api/v1/auth/change-password', [
                'current_password' => 'password',
                'new_password' => 'newsecret123',
            ])
            ->assertForbidden();
    }

    public function test_selection_and_invitation_tokens_are_rejected_on_the_new_portal_routes(): void
    {
        $agency = Agency::factory()->create();
        $client = Client::factory()->create(['agency_id' => $agency->id]);
        $user = $this->makePortalIdentity($agency->id, $client->id);

        $selection = $user->createToken('select', ['select'], now()->addMinutes(30))->plainTextToken;
        $invitation = $user->createToken('invitation', ['invitation'], now()->addMinutes(60))->plainTextToken;

        foreach ([$selection, $invitation] as $scoped) {
            $this->withFreshToken($scoped)
                ->postJson('/api/v1/portal/auth/change-password', [
                    'current_password' => 'password',
                    'new_password' => 'newsecret123',
                ])
                ->assertForbidden();

            $this->withFreshToken($scoped)
                ->patchJson('/api/v1/portal/auth/profile', ['name' => 'Nope'])
                ->assertForbidden();
        }

        $this->assertDatabaseHas('users', ['id' => $user->id, 'name' => $user->name]);
        $this->assertTrue(Hash::check('password', $user->fresh()->password));
    }

    /**
     * FIX-062 (QA-012 finding 1): tokenBoundMembership must apply
     * the same ownership check as ResolveTenant. A token manually
     * stamped with ANOTHER identity's membership id resolves to no
     * membership at all: nothing is written to the foreign
     * membership and no membership block is returned.
     */
    public function test_staff_patch_with_a_token_stamped_with_a_foreign_membership_resolves_to_none(): void
    {
        $caller = $this->makeMembershipUser();
        $victim = $this->makeMembershipUser();
        $victim->testMembership->forceFill(['job_title' => 'Victim Title', 'phone' => '555'])->save();

        // Forge the binding directly on the token row — the state
        // the verified issue/select flows can never produce.
        $forged = $caller->createToken('app', ['app']);
        $forged->accessToken->forceFill([
            'agency_id' => $victim->testMembership->agency_id,
            'membership_id' => $victim->testMembership->id,
        ])->save();

        $this->withFreshToken($forged->plainTextToken)
            ->patchJson('/api/v1/auth/profile', [
                'name' => 'Caller New Name',
                'job_title' => 'Forged Title',
                'phone' => '666',
            ])
            ->assertOk()
            ->assertJsonPath('data.name', 'Caller New Name')
            ->assertJsonMissingPath('data.membership');

        // The foreign membership is untouched …
        $this->assertDatabaseHas('memberships', [
            'id' => $victim->testMembership->id, 'job_title' => 'Victim Title', 'phone' => '555',
        ]);
        // … and so is the caller's own membership (the write had no
        // resolved target), while the identity-level name applies.
        $this->assertDatabaseHas('memberships', [
            'id' => $caller->testMembership->id, 'job_title' => null, 'phone' => null,
        ]);
        $this->assertDatabaseHas('users', ['id' => $caller->id, 'name' => 'Caller New Name']);
    }

    /**
     * FIX-062 (QA-012 finding 2): the Portal PATCH response builds
     * its identity payload with the bound membership, so
     * `data.client_id` matches what login and /me return instead of
     * coming back null.
     */
    public function test_portal_patch_response_carries_the_client_id_like_me(): void
    {
        $agency = Agency::factory()->create();
        $client = Client::factory()->create(['agency_id' => $agency->id]);
        $user = $this->makePortalIdentity($agency->id, $client->id);
        $token = $this->boundTokenFor($user, 'portal');

        $this->withFreshToken($token)
            ->patchJson('/api/v1/portal/auth/profile', ['name' => 'Client Renamed'])
            ->assertOk()
            ->assertJsonPath('data.client_id', $client->id)
            ->assertJsonPath('data.membership.client.id', $client->id);

        $this->withFreshToken($token)
            ->getJson('/api/v1/portal/auth/me')
            ->assertOk()
            ->assertJsonPath('data.client.client_id', $client->id);
    }

    /**
     * FIX-062 (QA-012 finding 2, staff mirror): the staff PATCH
     * response builds its identity payload with the bound
     * membership, so `roles` / `permissions` match /me instead of
     * coming back empty.
     */
    public function test_staff_patch_response_carries_roles_and_permissions_like_me(): void
    {
        // Roles are reference data: without the seeder the fixture
        // membership simply holds none (as in the rest of this file).
        $this->seed(RoleSeeder::class);

        $user = $this->makeMembershipUser();
        $token = $this->boundTokenFor($user);

        $me = $this->withFreshToken($token)
            ->getJson('/api/v1/auth/me')
            ->assertOk();

        $this->withFreshToken($token)
            ->patchJson('/api/v1/auth/profile', ['name' => 'Renamed'])
            ->assertOk()
            ->assertJsonPath('data.roles', $me->json('data.user.roles'))
            ->assertJsonPath('data.permissions', $me->json('data.user.permissions'));

        $this->assertNotEmpty($me->json('data.user.roles'));
    }
}
