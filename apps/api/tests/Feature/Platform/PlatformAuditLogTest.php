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
 * Platform Console audit log (BE-025, SA-5, DEC-040): every
 * state-changing platform action writes exactly one row through
 * PlatformAudit with the actor + role snapshot (no FK, E7), PATCH
 * records field-level old/new values without secrets, and
 * GET /v1/platform/audit-logs lists newest first behind
 * `platform.audit.view` with action/target filters.
 */
class PlatformAuditLogTest extends TestCase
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

    public function test_create_lock_unlock_each_write_one_audit_row_with_actor_snapshot(): void
    {
        $actor = $this->makePlatformUser(PlatformUser::ROLE_PLATFORM_ADMIN, [
            'name' => 'Paula Platform',
            'email' => 'paula@platform.test',
        ]);
        $token = $this->tokenFor($actor);

        $agencyId = $this->withFreshToken($token)
            ->postJson('/api/v1/platform/agencies', [
                'name' => 'Audited Co',
                'slug' => 'audited-co',
                'base_currency' => 'VND',
                'timezone' => 'Asia/Ho_Chi_Minh',
                'owner' => [
                    'name' => 'Olivia Owner',
                    'email' => 'owner@audited.test',
                    'password' => 'owner-secret-password',
                ],
            ])
            ->assertCreated()
            ->json('data.id');

        $this->withFreshToken($token)
            ->postJson("/api/v1/platform/agencies/{$agencyId}/lock")
            ->assertOk();
        $this->withFreshToken($token)
            ->postJson("/api/v1/platform/agencies/{$agencyId}/unlock")
            ->assertOk();

        $rows = PlatformAuditLog::orderBy('id')->get();
        $this->assertCount(3, $rows);
        $this->assertSame(
            [PlatformAudit::AGENCY_CREATED, PlatformAudit::AGENCY_LOCKED, PlatformAudit::AGENCY_UNLOCKED],
            $rows->pluck('action')->all(),
        );

        foreach ($rows as $row) {
            $this->assertSame($actor->id, $row->actor_id);
            $this->assertSame('Paula Platform', $row->actor_name);
            $this->assertSame('paula@platform.test', $row->actor_email);
            $this->assertSame(PlatformUser::ROLE_PLATFORM_ADMIN, $row->actor_role);
            $this->assertSame(PlatformAudit::TARGET_AGENCY, $row->target_type);
            $this->assertSame($agencyId, $row->target_id);
            $this->assertSame('audited-co', $row->target_label);
            $this->assertNotNull($row->created_at);
        }

        $created = $rows->first();
        $this->assertSame('owner@audited.test', $created->metadata['owner_email']);
        $this->assertSame('VND', $created->metadata['base_currency']);
        // The Owner password from the create payload never reaches
        // the audit row, in any field.
        $this->assertStringNotContainsString(
            'owner-secret-password',
            json_encode($rows->toArray()),
        );
    }

    public function test_update_records_changed_fields_old_and_new_without_secrets(): void
    {
        $agency = Agency::factory()->create([
            'name' => 'Old Name',
            'slug' => 'old-name',
            'base_currency' => 'USD',
            'timezone' => 'UTC',
        ]);
        $actor = $this->makePlatformUser(PlatformUser::ROLE_SUPER_ADMIN);

        $this->withFreshToken($this->tokenFor($actor))
            ->patchJson("/api/v1/platform/agencies/{$agency->id}", [
                'name' => 'New Name',
                'base_currency' => 'USD',
                'timezone' => 'Asia/Ho_Chi_Minh',
            ])
            ->assertOk();

        $row = PlatformAuditLog::sole();
        $this->assertSame(PlatformAudit::AGENCY_UPDATED, $row->action);
        $this->assertSame(PlatformUser::ROLE_SUPER_ADMIN, $row->actor_role);
        $this->assertSame('old-name', $row->target_label);
        // Only fields that actually changed are recorded; the
        // resubmitted identical currency is not a change.
        $this->assertSame([
            'name' => ['from' => 'Old Name', 'to' => 'New Name'],
            'timezone' => ['from' => 'UTC', 'to' => 'Asia/Ho_Chi_Minh'],
        ], $row->metadata['changes']);
    }

    public function test_failed_actions_write_no_audit_row(): void
    {
        $agency = Agency::factory()->create(['slug' => 'taken-slug']);
        $token = $this->tokenFor($this->makePlatformUser(PlatformUser::ROLE_SUPER_ADMIN));

        // Duplicate slug: creation rolls back, no audit row.
        $this->withFreshToken($token)
            ->postJson('/api/v1/platform/agencies', [
                'name' => 'Copycat',
                'slug' => 'taken-slug',
                'base_currency' => 'USD',
                'timezone' => 'UTC',
                'owner' => [
                    'name' => 'Copy Owner',
                    'email' => 'copy@audited.test',
                    'password' => 'password-123',
                ],
            ])
            ->assertUnprocessable();

        // Invalid PATCH: validation refuses, no audit row.
        $this->withFreshToken($token)
            ->patchJson("/api/v1/platform/agencies/{$agency->id}", ['base_currency' => 'vnd'])
            ->assertUnprocessable();

        $this->assertSame(0, PlatformAuditLog::count());
    }

    public function test_audit_rows_survive_platform_account_deletion(): void
    {
        $actor = $this->makePlatformUser(PlatformUser::ROLE_PLATFORM_ADMIN, [
            'name' => 'Soon Gone',
            'email' => 'gone@platform.test',
        ]);
        $agency = Agency::factory()->create(['slug' => 'survivor-co']);

        $this->withFreshToken($this->tokenFor($actor))
            ->postJson("/api/v1/platform/agencies/{$agency->id}/lock")
            ->assertOk();

        $actor->delete();

        $row = PlatformAuditLog::sole();
        $this->assertSame('Soon Gone', $row->actor_name);
        $this->assertSame('gone@platform.test', $row->actor_email);
        $this->assertSame(PlatformUser::ROLE_PLATFORM_ADMIN, $row->actor_role);
        $this->assertSame('survivor-co', $row->target_label);
    }

    public function test_index_paginates_newest_first_and_filters(): void
    {
        $actor = $this->makePlatformUser(PlatformUser::ROLE_SUPER_ADMIN);
        $token = $this->tokenFor($actor);
        $agencyA = Agency::factory()->create(['slug' => 'agency-a']);
        $agencyB = Agency::factory()->create(['slug' => 'agency-b']);

        $this->withFreshToken($token)->postJson("/api/v1/platform/agencies/{$agencyA->id}/lock")->assertOk();
        $this->withFreshToken($token)->postJson("/api/v1/platform/agencies/{$agencyB->id}/lock")->assertOk();
        $this->withFreshToken($token)->postJson("/api/v1/platform/agencies/{$agencyA->id}/unlock")->assertOk();

        // Newest first, standard pagination envelope.
        $this->withFreshToken($token)
            ->getJson('/api/v1/platform/audit-logs?per_page=2')
            ->assertOk()
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('meta.per_page', 2)
            ->assertJsonPath('data.0.action', PlatformAudit::AGENCY_UNLOCKED)
            ->assertJsonPath('data.0.target.label', 'agency-a')
            ->assertJsonPath('data.0.actor.role', PlatformUser::ROLE_SUPER_ADMIN)
            ->assertJsonPath('data.1.action', PlatformAudit::AGENCY_LOCKED)
            ->assertJsonPath('data.1.target.label', 'agency-b');

        // Filter by action.
        $this->withFreshToken($token)
            ->getJson('/api/v1/platform/audit-logs?action='.PlatformAudit::AGENCY_LOCKED)
            ->assertOk()
            ->assertJsonPath('meta.total', 2);

        // Filter by target.
        $this->withFreshToken($token)
            ->getJson("/api/v1/platform/audit-logs?target_type=agency&target_id={$agencyA->id}")
            ->assertOk()
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('data.0.action', PlatformAudit::AGENCY_UNLOCKED);
    }

    public function test_index_requires_audit_permission_and_platform_token(): void
    {
        // Platform Admin holds platform.audit.view; Customer
        // Service does not.
        $admin = $this->makePlatformUser(PlatformUser::ROLE_PLATFORM_ADMIN);
        $this->withFreshToken($this->tokenFor($admin))
            ->getJson('/api/v1/platform/audit-logs')
            ->assertOk();

        $cs = $this->makePlatformUser(PlatformUser::ROLE_CUSTOMER_SERVICE);
        $this->withFreshToken($this->tokenFor($cs))
            ->getJson('/api/v1/platform/audit-logs')
            ->assertForbidden()
            ->assertJsonPath('error.code', 'FORBIDDEN');

        // Staff and Portal tokens are cross-surface: 401.
        $staff = $this->makeMembershipUser([Role::OWNER]);
        $this->withFreshToken($this->boundTokenFor($staff, 'app'))
            ->getJson('/api/v1/platform/audit-logs')
            ->assertUnauthorized();

        $client = Client::factory()->create(['agency_id' => $staff->agency_id]);
        $portal = $this->makePortalIdentity($staff->agency_id, $client->id);
        $this->withFreshToken($this->boundTokenFor($portal, 'portal'))
            ->getJson('/api/v1/platform/audit-logs')
            ->assertUnauthorized();

        // Guest: 401.
        auth()->forgetGuards();
        $this->withHeader('Authorization', '')
            ->getJson('/api/v1/platform/audit-logs')
            ->assertUnauthorized();
    }
}
