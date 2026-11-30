<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\UpdateWorkspaceSettingsRequest;
use App\Http\Requests\Settings\UploadPaymentQrRequest;
use App\Models\Agency;
use App\Support\PaymentQrStore;
use App\Support\Tenant;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Workspace Settings (docs/WORKSPACE_SETTINGS_CONTRACT.md, DEC-034):
 * the current agency's general settings and payment presentation.
 * The agency always comes from the tenant context of the token —
 * no agency id is ever accepted from the client (DEC-018 rule 1).
 * `payment_qr_path` is storage-internal and never serialized; the
 * API only exposes whether a QR image is present, and the image
 * itself through the authenticated stream endpoints.
 */
class WorkspaceSettingsController extends Controller
{
    /** Any active staff membership may read its own workspace settings. */
    public function show(): JsonResponse
    {
        return response()->json(['data' => $this->payload($this->agency())]);
    }

    public function update(UpdateWorkspaceSettingsRequest $request): JsonResponse
    {
        $agency = $this->agency();
        $agency->update($request->validated());

        return response()->json(['data' => $this->payload($agency)]);
    }

    /** Upload or replace the single payment QR image. */
    public function uploadQr(UploadPaymentQrRequest $request): JsonResponse
    {
        $agency = $this->agency();
        PaymentQrStore::store($request->file('file'), $agency);

        return response()->json(['data' => ['payment_qr' => $this->qrPayload($agency)]]);
    }

    /** Remove the QR image (physical file + column). Idempotent. */
    public function destroyQr(): JsonResponse
    {
        $agency = $this->agency();
        PaymentQrStore::delete($agency);

        return response()->json(['data' => ['payment_qr' => $this->qrPayload($agency)]]);
    }

    /** Stream the QR image to staff of the same agency. */
    public function showQr(): StreamedResponse
    {
        return $this->stream($this->agency());
    }

    /** Shared stream used by the staff and Portal QR endpoints. */
    public function stream(Agency $agency): StreamedResponse
    {
        $path = PaymentQrStore::presentPath($agency);
        abort_if($path === null, 404);

        $disk = PaymentQrStore::disk();

        return $disk->response($path, null, [
            'Content-Type' => $disk->mimeType($path) ?: 'application/octet-stream',
        ]);
    }

    private function agency(): Agency
    {
        return Agency::findOrFail(Tenant::id());
    }

    /** @return array<string, mixed> */
    private function payload(Agency $agency): array
    {
        return [
            'name' => $agency->name,
            'slug' => $agency->slug,
            'base_currency' => $agency->base_currency,
            'timezone' => $agency->timezone,
            // Same shape as AgencyPaymentDetailsController::payload so
            // the Settings screen reuses one payment block (FIX-031).
            'payment_details' => [
                'id' => $agency->id,
                'bank_name' => $agency->bank_name,
                'bank_account_number' => $agency->bank_account_number,
                'bank_account_holder' => $agency->bank_account_holder,
                'vietqr_payload' => $agency->vietqr_payload,
            ],
            'payment_qr' => $this->qrPayload($agency),
        ];
    }

    /** @return array<string, mixed> */
    private function qrPayload(Agency $agency): array
    {
        return [
            'present' => PaymentQrStore::presentPath($agency) !== null,
            'url' => '/api/v1/agencies/current/payment-qr',
        ];
    }
}
