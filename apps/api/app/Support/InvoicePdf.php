<?php

namespace App\Support;

use App\Models\Invoice;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;

/**
 * Shared invoice PDF builder (DEC-036 D1): the single source used by
 * both the staff download (docs/FINANCE_CONTRACT.md section 5) and the
 * Portal download (docs/PORTAL_COMPLETION_CONTRACT.md section 2), so
 * the two surfaces can never drift apart. Renders the same template
 * with the same payment block; the caller decides who may download.
 */
class InvoicePdf
{
    public static function download(Invoice $invoice): Response
    {
        $invoice->load(['client', 'project', 'items', 'agency']);

        // Payment QR (DEC-034 D5): embedded as a data URI read
        // straight from the private disk when the agency has one;
        // without one the PDF is exactly as before.
        $paymentQr = null;
        $qrPath = PaymentQrStore::presentPath($invoice->agency);
        if ($qrPath !== null) {
            $disk = PaymentQrStore::disk();
            $paymentQr = 'data:'.($disk->mimeType($qrPath) ?: 'image/png').';base64,'.base64_encode($disk->get($qrPath));
        }

        $pdf = Pdf::loadView('pdf.invoice', [
            'invoice' => $invoice,
            'paidTotal' => $invoice->paidTotal(),
            'balanceDue' => $invoice->balanceDue(),
            'paymentQr' => $paymentQr,
        ]);

        return $pdf->download($invoice->number.'.pdf');
    }
}
