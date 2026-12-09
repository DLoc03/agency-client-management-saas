<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Agency;
use App\Support\Tenant;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The branding logo of the client's own agency, streamed to Portal
 * accounts (BE-021, DEC-039): the agency is pinned by the tenant
 * context of the portal token, so a client can only ever receive
 * its own agency's logo — or a 404 when that agency has not
 * uploaded one. Mirrors PortalPaymentQrController (DEC-034 D5).
 */
class PortalAgencyLogoController extends Controller
{
    public function show(WorkspaceSettingsController $settings): StreamedResponse
    {
        return $settings->streamLogo(Agency::findOrFail(Tenant::id()));
    }
}
