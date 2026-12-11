<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\PlatformAuditLogResource;
use App\Models\PlatformAuditLog;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Platform Console audit log read side (BE-025, SA-5, DEC-040).
 * Rows are written only through App\Support\PlatformAudit; this
 * endpoint lists them newest first behind `platform.audit.view`
 * (Super Admin + Platform Admin; Customer Service has no audit
 * space). The table belongs to the platform realm — it is not a
 * tenant table and carries no agency scope.
 */
class PlatformAuditLogController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $logs = PlatformAuditLog::query()
            ->when($request->filled('action'), fn ($query) => $query->where('action', $request->string('action')))
            ->when($request->filled('target_type'), fn ($query) => $query->where('target_type', $request->string('target_type')))
            ->when($request->filled('target_id'), fn ($query) => $query->where('target_id', $request->integer('target_id')))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(min($request->integer('per_page', 15), 100));

        return PlatformAuditLogResource::collection($logs);
    }
}
