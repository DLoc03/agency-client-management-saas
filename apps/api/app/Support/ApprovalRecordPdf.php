<?php

namespace App\Support;

use App\Models\ApprovalRequest;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;

/**
 * Acceptance-record PDF builder (DEC-042 AP-5, BE-037): one
 * responded approval request is one record, generated on download
 * from the immutable approval history and never stored — the same
 * single-builder discipline as InvoicePdf, so the staff and Portal
 * downloads can never drift apart. The caller decides who may
 * download and refuses pending requests; the record renders in the
 * downloader's locale (SetApiLocale) with every timestamp shown in
 * the agency timezone. No electronic signature (out of scope).
 */
class ApprovalRecordPdf
{
    /** Portal default brand when the agency has not picked one. */
    private const DEFAULT_BRAND = '#0E7C66';

    public static function download(ApprovalRequest $approval, string $locale): Response
    {
        $approval->load(['agency', 'project.client', 'file', 'milestone', 'creator', 'responder']);
        $agency = $approval->agency;
        $timezone = $agency?->timezone ?: config('app.timezone');

        // Agency logo embedded as a data URI read straight from the
        // private disk, exactly like the invoice payment QR; the
        // stored path never leaves the server.
        $logo = null;
        $logoPath = $agency ? AgencyLogoStore::presentPath($agency) : null;
        if ($logoPath !== null) {
            $disk = AgencyLogoStore::disk();
            $logo = 'data:'.($disk->mimeType($logoPath) ?: 'image/png').';base64,'.base64_encode($disk->get($logoPath));
        }

        $brand = self::brandColor($agency?->brand_color);

        $pdf = Pdf::loadView('pdf.approval-record', [
            'approval' => $approval,
            'locale' => $locale,
            'logo' => $logo,
            'brand' => $brand,
            // White/near-white brands keep readable text (FE-053
            // guard, server-side twin): dark ink on a light brand.
            'brandInk' => self::isLight($brand) ? '#0f172a' : '#ffffff',
            'timezone' => $timezone,
            'formatDateTime' => fn (?Carbon $at) => $at
                ? $at->copy()->setTimezone($timezone)->format($locale === 'vi' ? 'd/m/Y H:i' : 'Y-m-d H:i')
                : null,
            'formatDate' => fn (?Carbon $at) => $at
                ? $at->copy()->setTimezone($timezone)->format($locale === 'vi' ? 'd/m/Y' : 'Y-m-d')
                : null,
            'generatedAt' => Carbon::now($timezone),
        ]);

        $filename = ($locale === 'vi' ? 'bien-ban-nghiem-thu-' : 'acceptance-record-')
            .$approval->id.'.pdf';

        return $pdf->download($filename);
    }

    private static function brandColor(?string $brand): string
    {
        return $brand && preg_match('/^#[0-9A-Fa-f]{6}$/', $brand)
            ? $brand
            : self::DEFAULT_BRAND;
    }

    private static function isLight(string $hex): bool
    {
        [$r, $g, $b] = sscanf($hex, '#%02x%02x%02x');
        // Perceived luminance; above this the brand is too light
        // for white text on top of it.
        return (0.299 * $r + 0.587 * $g + 0.114 * $b) > 180;
    }
}
