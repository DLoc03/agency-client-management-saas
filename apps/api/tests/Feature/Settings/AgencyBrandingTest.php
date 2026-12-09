<?php

namespace Tests\Feature\Settings;

use App\Models\Agency;
use App\Models\Client;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * BE-021 (FE-038 Part 4 items 1, DEC-039): agency branding for the
 * white-label Portal — the brand colour in Workspace Settings, the
 * logo lifecycle on the private disk (same discipline as the
 * payment QR of BE-017), tenant isolation on both stream surfaces,
 * and the branding fields on the Portal session payload.
 */
class AgencyBrandingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        Storage::fake('local');
    }

    private function as(User $user): static
    {
        return $this->withFreshToken($this->boundTokenFor($user));
    }

    private function asPortal(User $user): static
    {
        return $this->withFreshToken($this->boundTokenFor($user, 'portal'));
    }

    /** A real PNG (magic bytes + padding) of roughly $kb kilobytes. */
    private function pngFile(string $name = 'logo.png', int $kb = 10): UploadedFile
    {
        $content = "\x89PNG\r\n\x1a\n".str_repeat('x', $kb * 1024);

        return UploadedFile::fake()->createWithContent($name, $content);
    }

    public function test_brand_color_defaults_to_null_and_logo_absent(): void
    {
        $owner = $this->makeMembershipUser([Role::OWNER]);

        $this->as($owner)->getJson('/api/v1/agencies/current/settings')
            ->assertOk()
            ->assertJsonPath('data.brand_color', null)
            ->assertJsonPath('data.logo.present', false)
            ->assertJsonMissingPath('data.logo_path');
    }

    public function test_owner_can_set_and_clear_brand_color(): void
    {
        $owner = $this->makeMembershipUser([Role::OWNER]);
        $base = ['name' => 'Agency', 'base_currency' => 'USD', 'timezone' => 'UTC'];

        $this->as($owner)->patchJson('/api/v1/agencies/current/settings', [
            ...$base, 'brand_color' => '#1D4ED8',
        ])->assertOk()->assertJsonPath('data.brand_color', '#1D4ED8');

        $this->assertSame('#1D4ED8', Agency::findOrFail($owner->agency_id)->brand_color);

        // An empty string clears back to the Portal default.
        $this->as($owner)->patchJson('/api/v1/agencies/current/settings', [
            ...$base, 'brand_color' => '',
        ])->assertOk()->assertJsonPath('data.brand_color', null);

        $this->assertNull(Agency::findOrFail($owner->agency_id)->brand_color);

        // Explicit null clears too.
        $this->as($owner)->patchJson('/api/v1/agencies/current/settings', [
            ...$base, 'brand_color' => '#0E7C66',
        ])->assertOk();
        $this->as($owner)->patchJson('/api/v1/agencies/current/settings', [
            ...$base, 'brand_color' => null,
        ])->assertOk()->assertJsonPath('data.brand_color', null);
    }

    public function test_brand_color_rejects_invalid_formats(): void
    {
        $owner = $this->makeMembershipUser([Role::OWNER]);
        $base = ['name' => 'Agency', 'base_currency' => 'USD', 'timezone' => 'UTC'];

        foreach (['red', '1D4ED8', '#12345', '#1234567', '#GGGGGG'] as $bad) {
            $this->as($owner)->patchJson('/api/v1/agencies/current/settings', [
                ...$base, 'brand_color' => $bad,
            ])->assertStatus(422)->assertJsonPath('error.code', 'VALIDATION_FAILED');
        }

        $this->assertNull(Agency::findOrFail($owner->agency_id)->brand_color);
    }

    public function test_settings_without_brand_color_leave_it_unchanged(): void
    {
        $owner = $this->makeMembershipUser([Role::OWNER]);
        Agency::findOrFail($owner->agency_id)->update(['brand_color' => '#123ABC']);

        $this->as($owner)->patchJson('/api/v1/agencies/current/settings', [
            'name' => 'Renamed', 'base_currency' => 'EUR', 'timezone' => 'Europe/Berlin',
        ])->assertOk()->assertJsonPath('data.brand_color', '#123ABC');
    }

    public function test_logo_lifecycle_upload_stream_replace_delete(): void
    {
        $owner = $this->makeMembershipUser([Role::OWNER]);
        $disk = Storage::disk('local');

        // Upload.
        $this->as($owner)->postJson('/api/v1/agencies/current/logo', ['file' => $this->pngFile()])
            ->assertOk()
            ->assertJsonPath('data.logo.present', true);

        $agency = Agency::findOrFail($owner->agency_id);
        $firstPath = $agency->logo_path;
        $this->assertNotNull($firstPath);
        $this->assertStringStartsWith('agency-'.$agency->id.'/logo/', $firstPath);
        $disk->assertExists($firstPath);

        $this->as($owner)->getJson('/api/v1/agencies/current/settings')
            ->assertJsonPath('data.logo.present', true)
            ->assertJsonMissingPath('data.logo_path');

        // Stream returns the image bytes with an image content type.
        $response = $this->as($owner)->get('/api/v1/agencies/current/logo');
        $response->assertOk();
        $this->assertStringContainsString('image/png', $response->headers->get('content-type'));
        $this->assertStringStartsWith("\x89PNG", $response->streamedContent());

        // Replace: the old file is removed, the new one is stored.
        $this->as($owner)->postJson('/api/v1/agencies/current/logo', [
            'file' => $this->pngFile('new-logo.png'),
        ])->assertOk();

        $agency->refresh();
        $this->assertNotSame($firstPath, $agency->logo_path);
        $disk->assertMissing($firstPath);
        $disk->assertExists($agency->logo_path);

        // Delete: file and flag both gone, stream 404s; a second
        // delete is a no-op success (idempotent, like the QR).
        $this->as($owner)->deleteJson('/api/v1/agencies/current/logo')
            ->assertOk()
            ->assertJsonPath('data.logo.present', false);

        $disk->assertMissing($agency->logo_path ?? 'gone');
        $this->assertNull($agency->refresh()->logo_path);
        $this->as($owner)->get('/api/v1/agencies/current/logo')->assertNotFound();
        $this->as($owner)->deleteJson('/api/v1/agencies/current/logo')
            ->assertOk()
            ->assertJsonPath('data.logo.present', false);
    }

    public function test_logo_upload_rejects_non_images_and_oversized_files(): void
    {
        $owner = $this->makeMembershipUser([Role::OWNER]);

        $this->as($owner)->postJson('/api/v1/agencies/current/logo', [
            'file' => UploadedFile::fake()->createWithContent('evil.txt', 'not an image'),
        ])->assertStatus(422)->assertJsonPath('error.code', 'VALIDATION_FAILED');

        $this->as($owner)->postJson('/api/v1/agencies/current/logo', [
            'file' => $this->pngFile('big.png', 6000),
        ])->assertStatus(422);

        $this->assertNull(Agency::findOrFail($owner->agency_id)->logo_path);
    }

    public function test_other_roles_cannot_manage_logo(): void
    {
        $owner = $this->makeMembershipUser([Role::OWNER]);

        foreach ([Role::SALES_MANAGER, Role::PROJECT_MANAGER, Role::TEAM_MEMBER, Role::ACCOUNTANT] as $role) {
            $user = $this->makeMembershipUser([$role], $owner->agency_id);

            $this->as($user)->postJson('/api/v1/agencies/current/logo', ['file' => $this->pngFile()])->assertForbidden();
            $this->as($user)->deleteJson('/api/v1/agencies/current/logo')->assertForbidden();
            // Reading the stream stays open to any active staff.
            $this->as($user)->get('/api/v1/agencies/current/logo')->assertNotFound();
        }
    }

    public function test_portal_streams_only_its_own_agencys_logo(): void
    {
        $owner = $this->makeMembershipUser([Role::OWNER]);
        $client = Client::factory()->create(['agency_id' => $owner->agency_id]);
        $portalUser = $this->makePortalIdentity($owner->agency_id, $client->id);

        $this->asPortal($portalUser)->get('/api/v1/portal/agency-logo')->assertNotFound();

        $this->as($owner)->postJson('/api/v1/agencies/current/logo', ['file' => $this->pngFile()])->assertOk();

        $response = $this->asPortal($portalUser)->get('/api/v1/portal/agency-logo');
        $response->assertOk();
        $this->assertStringContainsString('image/png', $response->headers->get('content-type'));

        // A client of another agency never receives this agency's logo.
        $ownerB = $this->makeMembershipUser([Role::OWNER]);
        $clientB = Client::factory()->create(['agency_id' => $ownerB->agency_id]);
        $portalUserB = $this->makePortalIdentity($ownerB->agency_id, $clientB->id);
        $this->asPortal($portalUserB)->get('/api/v1/portal/agency-logo')->assertNotFound();
    }

    public function test_portal_session_payload_carries_branding(): void
    {
        $owner = $this->makeMembershipUser([Role::OWNER]);
        $agency = Agency::findOrFail($owner->agency_id);
        $client = Client::factory()->create(['agency_id' => $owner->agency_id]);
        $identity = $this->makePortalIdentity($owner->agency_id, $client->id, [
            'email' => 'branding@acme.test',
            'password' => Hash::make('secret123'),
        ]);

        // Before branding is set: null colour, no logo.
        $this->postJson('/api/v1/portal/auth/login', [
            'email' => 'branding@acme.test', 'password' => 'secret123',
        ])->assertOk()
            ->assertJsonPath('data.agency.brand_color', null)
            ->assertJsonPath('data.agency.has_logo', false);

        $agency->update(['brand_color' => '#B45309']);
        $this->as($owner)->postJson('/api/v1/agencies/current/logo', ['file' => $this->pngFile()])->assertOk();

        $this->postJson('/api/v1/portal/auth/login', [
            'email' => 'branding@acme.test', 'password' => 'secret123',
        ])->assertOk()
            ->assertJsonPath('data.agency.brand_color', '#B45309')
            ->assertJsonPath('data.agency.has_logo', true);

        // /me carries the same agency block.
        $this->asPortal($identity)->getJson('/api/v1/portal/auth/me')
            ->assertOk()
            ->assertJsonPath('data.agency.brand_color', '#B45309')
            ->assertJsonPath('data.agency.has_logo', true);
    }
}
