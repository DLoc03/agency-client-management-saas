<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\PortalInvoiceResource;
use App\Models\Agency;
use App\Models\Invoice;
use App\Support\InvoicePdf;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;

/**
 * Read-only Portal view of the signed-in client's own invoices
 * (docs/FINANCE_CONTRACT.md section 4.6). Same scoping pattern as
 * the Portal project view: the tenant context comes from the client
 * membership bound to the token, and the query is pinned to that
 * membership's client record. Recording payments stays internal.
 * Slice 3 (docs/PORTAL_COMPLETION_CONTRACT.md, DEC-036) adds the
 * status filter and the PDF download of issued invoices.
 */
class PortalInvoiceController extends Controller
{
    /** Current date in the workspace timezone (Overdue derivation). */
    private function workspaceToday(): string
    {
        $timezone = Agency::find(Tenant::id())?->timezone ?: config('app.timezone');

        return Carbon::now($timezone)->toDateString();
    }

    private function scopedQuery()
    {
        return Invoice::query()
            ->where('client_id', Tenant::membership()->client_id)
            ->withSum('payments', 'amount');
    }

    public function index(Request $request): AnonymousResourceCollection
    {
        $invoices = $this->scopedQuery()
            ->with(['project', 'agency'])
            ->when($request->filled('status'), function ($q) use ($request) {
                $status = $request->string('status')->toString();
                if ($status === Invoice::STATUS_OVERDUE) {
                    // Derived status, same query shape as the staff
                    // index (contract 4.3): stored "sent", past the
                    // due date, with a balance still due.
                    $q->where('status', Invoice::STATUS_SENT)
                        ->whereNotNull('due_date')
                        ->whereDate('due_date', '<', $this->workspaceToday())
                        ->whereRaw('invoices.total > (SELECT COALESCE(SUM(amount), 0) FROM payments WHERE payments.invoice_id = invoices.id AND payments.deleted_at IS NULL)');
                } elseif ($status === 'unpaid') {
                    // Client-facing grouping (DEC-036 D4): everything
                    // issued and not yet settled — stored "sent",
                    // which includes the derived-overdue invoices.
                    $q->where('status', Invoice::STATUS_SENT);
                } else {
                    $q->where('status', $status);
                }
            })
            ->latest()
            ->paginate(min($request->integer('per_page', 15), 100));

        return PortalInvoiceResource::collection($invoices);
    }

    public function show(int $invoiceId): PortalInvoiceResource
    {
        $invoice = $this->scopedQuery()
            ->with(['project', 'items', 'agency'])
            ->findOrFail($invoiceId);

        return PortalInvoiceResource::make($invoice);
    }

    public function pdf(int $invoiceId): Response
    {
        // InvoicePdf::download() loads the relations it needs.
        $invoice = $this->scopedQuery()->findOrFail($invoiceId);

        // DEC-036 D3: only issued invoices may leave the system —
        // derived status sent / overdue / paid. A draft or cancelled
        // invoice answers the same 404 as a foreign one, so the
        // response never distinguishes the two cases.
        if (! in_array($invoice->derivedStatus(), [Invoice::STATUS_SENT, Invoice::STATUS_OVERDUE, Invoice::STATUS_PAID], true)) {
            abort(404);
        }

        return InvoicePdf::download($invoice);
    }
}
