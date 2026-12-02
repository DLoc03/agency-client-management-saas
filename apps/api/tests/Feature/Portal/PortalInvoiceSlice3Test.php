<?php

namespace Tests\Feature\Portal;

use App\Models\Client;
use App\Models\Invoice;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * BE-019 Portal completion (docs/PORTAL_COMPLETION_CONTRACT.md,
 * DEC-036): the client downloads the PDF of their own issued
 * invoices, and the Portal invoice list filters by status with the
 * staff semantics (Overdue derived, plus the "unpaid" grouping).
 */
class PortalInvoiceSlice3Test extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    private function asPortal(User $user): static
    {
        return $this->withFreshToken($this->boundTokenFor($user, 'portal'));
    }

    private function makeInvoice(int $agencyId, int $clientId, array $attrs = []): Invoice
    {
        $invoice = Invoice::factory()->create(array_merge([
            'agency_id' => $agencyId,
            'client_id' => $clientId,
            'status' => Invoice::STATUS_SENT,
            'sent_at' => now(),
            'due_date' => now()->addDays(14)->toDateString(),
            'subtotal' => 500,
            'tax_amount' => 0,
            'total' => 500,
        ], $attrs));
        $invoice->items()->create([
            'description' => 'Monthly retainer', 'quantity' => 1, 'unit_price' => 500,
            'amount' => 500, 'sort_order' => 0,
        ]);

        return $invoice;
    }

    private function payInFull(Invoice $invoice, int $recordedBy): void
    {
        $invoice->payments()->create([
            'agency_id' => $invoice->agency_id,
            'amount' => $invoice->total,
            'paid_on' => now()->toDateString(),
            'method' => 'bank_transfer',
            'recorded_by' => $recordedBy,
        ]);
    }

    // ---- PDF download -------------------------------------------------

    public function test_portal_downloads_own_sent_invoice_pdf(): void
    {
        $owner = $this->makeMembershipUser([Role::OWNER]);
        $agencyId = $owner->agency_id;
        $client = Client::factory()->create(['agency_id' => $agencyId]);
        // The factory agency carries no payment QR — the download
        // must still work without one.
        $invoice = $this->makeInvoice($agencyId, $client->id);
        $portal = $this->makePortalIdentity($agencyId, $client->id);

        $response = $this->asPortal($portal)->get("/api/v1/portal/invoices/{$invoice->id}/pdf");
        $response->assertOk();
        $this->assertStringContainsString('application/pdf', $response->headers->get('content-type'));
        $this->assertStringContainsString($invoice->number.'.pdf', $response->headers->get('content-disposition'));
        $this->assertStringStartsWith('%PDF', $response->getContent());
    }

    public function test_portal_downloads_own_overdue_and_paid_invoice_pdfs(): void
    {
        $owner = $this->makeMembershipUser([Role::OWNER]);
        $agencyId = $owner->agency_id;
        $client = Client::factory()->create(['agency_id' => $agencyId]);

        $overdue = $this->makeInvoice($agencyId, $client->id, [
            'due_date' => now()->subDays(5)->toDateString(),
        ]);
        $paid = $this->makeInvoice($agencyId, $client->id, [
            'status' => Invoice::STATUS_PAID, 'paid_at' => now(),
        ]);
        $this->payInFull($paid, $owner->id);

        $portal = $this->makePortalIdentity($agencyId, $client->id);

        $this->asPortal($portal)->get("/api/v1/portal/invoices/{$overdue->id}/pdf")->assertOk();
        $response = $this->asPortal($portal)->get("/api/v1/portal/invoices/{$paid->id}/pdf");
        $response->assertOk();
        $this->assertStringStartsWith('%PDF', $response->getContent());
    }

    public function test_portal_pdf_own_draft_and_cancelled_are_not_found(): void
    {
        $owner = $this->makeMembershipUser([Role::OWNER]);
        $agencyId = $owner->agency_id;
        $client = Client::factory()->create(['agency_id' => $agencyId]);

        $draft = $this->makeInvoice($agencyId, $client->id, [
            'status' => Invoice::STATUS_DRAFT, 'sent_at' => null,
        ]);
        $cancelled = $this->makeInvoice($agencyId, $client->id, [
            'status' => Invoice::STATUS_CANCELLED,
        ]);

        $portal = $this->makePortalIdentity($agencyId, $client->id);

        // DEC-036 D3: unissued invoices answer the same 404 as a
        // foreign one — no distinction leaks.
        $this->asPortal($portal)->get("/api/v1/portal/invoices/{$draft->id}/pdf")->assertNotFound();
        $this->asPortal($portal)->get("/api/v1/portal/invoices/{$cancelled->id}/pdf")->assertNotFound();
    }

    public function test_portal_pdf_of_another_clients_invoice_is_not_found(): void
    {
        $owner = $this->makeMembershipUser([Role::OWNER]);
        $agencyId = $owner->agency_id;
        $clientA = Client::factory()->create(['agency_id' => $agencyId]);
        $clientB = Client::factory()->create(['agency_id' => $agencyId]);
        $foreign = $this->makeInvoice($agencyId, $clientB->id);

        $portal = $this->makePortalIdentity($agencyId, $clientA->id);
        $this->asPortal($portal)->get("/api/v1/portal/invoices/{$foreign->id}/pdf")->assertNotFound();
    }

    public function test_staff_token_cannot_use_the_portal_pdf_route(): void
    {
        $owner = $this->makeMembershipUser([Role::OWNER]);
        $agencyId = $owner->agency_id;
        $client = Client::factory()->create(['agency_id' => $agencyId]);
        $invoice = $this->makeInvoice($agencyId, $client->id);

        // Cross-surface: an "app" ability token is rejected by the
        // Portal route group exactly like on every Portal route.
        $this->withFreshToken($this->boundTokenFor($owner, 'app'))
            ->get("/api/v1/portal/invoices/{$invoice->id}/pdf")
            ->assertForbidden();
    }

    // ---- Status filter --------------------------------------------------

    /**
     * Seeds one invoice per relevant state for the same client and
     * returns them keyed by label.
     */
    private function seedStatusSet(int $agencyId, int $clientId, int $recordedBy): array
    {
        $set = [
            'draft' => $this->makeInvoice($agencyId, $clientId, [
                'status' => Invoice::STATUS_DRAFT, 'sent_at' => null,
            ]),
            'sent' => $this->makeInvoice($agencyId, $clientId),
            'overdue' => $this->makeInvoice($agencyId, $clientId, [
                'due_date' => now()->subDays(5)->toDateString(),
            ]),
            'paid' => $this->makeInvoice($agencyId, $clientId, [
                'status' => Invoice::STATUS_PAID, 'paid_at' => now(),
            ]),
            'cancelled' => $this->makeInvoice($agencyId, $clientId, [
                'status' => Invoice::STATUS_CANCELLED,
            ]),
        ];
        $this->payInFull($set['paid'], $recordedBy);

        return $set;
    }

    private function filteredIds(User $portal, string $query): array
    {
        return collect($this->asPortal($portal)->getJson("/api/v1/portal/invoices?{$query}")->assertOk()->json('data'))
            ->pluck('id')->all();
    }

    public function test_filter_overdue_finds_only_the_derived_overdue_invoice(): void
    {
        $owner = $this->makeMembershipUser([Role::OWNER]);
        $agencyId = $owner->agency_id;
        $client = Client::factory()->create(['agency_id' => $agencyId]);
        $set = $this->seedStatusSet($agencyId, $client->id, $owner->id);
        $portal = $this->makePortalIdentity($agencyId, $client->id);

        $this->assertSame([$set['overdue']->id], $this->filteredIds($portal, 'status=overdue'));
    }

    public function test_filter_unpaid_groups_sent_and_overdue_only(): void
    {
        $owner = $this->makeMembershipUser([Role::OWNER]);
        $agencyId = $owner->agency_id;
        $client = Client::factory()->create(['agency_id' => $agencyId]);
        $set = $this->seedStatusSet($agencyId, $client->id, $owner->id);
        $portal = $this->makePortalIdentity($agencyId, $client->id);

        $ids = $this->filteredIds($portal, 'status=unpaid');
        sort($ids);
        $expected = [$set['sent']->id, $set['overdue']->id];
        sort($expected);
        $this->assertSame($expected, $ids);
    }

    public function test_filter_paid_and_stored_statuses_are_exact(): void
    {
        $owner = $this->makeMembershipUser([Role::OWNER]);
        $agencyId = $owner->agency_id;
        $client = Client::factory()->create(['agency_id' => $agencyId]);
        $set = $this->seedStatusSet($agencyId, $client->id, $owner->id);
        $portal = $this->makePortalIdentity($agencyId, $client->id);

        $this->assertSame([$set['paid']->id], $this->filteredIds($portal, 'status=paid'));
        $this->assertSame([$set['draft']->id], $this->filteredIds($portal, 'status=draft'));
        $this->assertSame([$set['cancelled']->id], $this->filteredIds($portal, 'status=cancelled'));

        // Stored-status semantics, mirroring the staff index: the
        // derived-overdue invoice is stored "sent", so status=sent
        // returns both issued-and-unsettled invoices.
        $sentIds = $this->filteredIds($portal, 'status=sent');
        sort($sentIds);
        $expected = [$set['sent']->id, $set['overdue']->id];
        sort($expected);
        $this->assertSame($expected, $sentIds);

        // No filter keeps the pre-slice behaviour: everything shows.
        $this->assertCount(5, $this->filteredIds($portal, 'per_page=100'));
    }

    public function test_filter_overdue_keeps_partially_paid_invoice(): void
    {
        $owner = $this->makeMembershipUser([Role::OWNER]);
        $agencyId = $owner->agency_id;
        $client = Client::factory()->create(['agency_id' => $agencyId]);
        $overdue = $this->makeInvoice($agencyId, $client->id, [
            'due_date' => now()->subDays(5)->toDateString(),
        ]);
        // Partial payment (200 of 500): a balance remains, so the
        // invoice is still derived-overdue (QA-013 probe case).
        $overdue->payments()->create([
            'agency_id' => $agencyId,
            'amount' => 200,
            'paid_on' => now()->toDateString(),
            'method' => 'bank_transfer',
            'recorded_by' => $owner->id,
        ]);
        $portal = $this->makePortalIdentity($agencyId, $client->id);

        $this->assertSame([$overdue->id], $this->filteredIds($portal, 'status=overdue'));
        $this->assertSame([$overdue->id], $this->filteredIds($portal, 'status=unpaid'));
    }

    public function test_filter_overdue_excludes_fully_paid_invoice_still_stored_as_sent(): void
    {
        $owner = $this->makeMembershipUser([Role::OWNER]);
        $agencyId = $owner->agency_id;
        $client = Client::factory()->create(['agency_id' => $agencyId]);
        // Past due and stored "sent", but the payments cover the total:
        // nothing is outstanding, so it is NOT derived-overdue even
        // before refreshStatusFromPayments flips the stored status.
        $settled = $this->makeInvoice($agencyId, $client->id, [
            'due_date' => now()->subDays(5)->toDateString(),
        ]);
        $this->payInFull($settled, $owner->id);
        $portal = $this->makePortalIdentity($agencyId, $client->id);

        $this->assertSame([], $this->filteredIds($portal, 'status=overdue'));
        $this->assertSame([$settled->id], $this->filteredIds($portal, 'status=sent'));
    }
}
