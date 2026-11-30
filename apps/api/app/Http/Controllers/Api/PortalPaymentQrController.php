<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Agency;
use App\Support\Tenant;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The payment QR of the client's own agency, streamed to Portal
 * accounts (docs/WORKSPACE_SETTINGS_CONTRACT.md D5): the agency is
 * pinned by the tenant context of the portal token, so a client can
 * only ever receive its own agency's QR — or a 404 when that agency
 * has not uploaded one.
 */
class PortalPaymentQrController extends Controller
{
    public function show(WorkspaceSettingsController $settings): StreamedResponse
    {
        return $settings->stream(Agency::findOrFail(Tenant::id()));
    }
}
