<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One Platform Console audit row (BE-025, SA-5, DEC-040). Written
 * only through App\Support\PlatformAudit, read through
 * GET /v1/platform/audit-logs behind `platform.audit.view`.
 *
 * Actor and target are snapshots without foreign keys (E7), so a
 * row survives the platform account or the target being deleted.
 * Append-only: no updated_at, never updated or deleted via API.
 */
class PlatformAuditLog extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'actor_id',
        'actor_name',
        'actor_email',
        'actor_role',
        'action',
        'target_type',
        'target_id',
        'target_label',
        'metadata',
        'ip_address',
    ];

    protected function casts(): array
    {
        return [
            'metadata' => 'array',
        ];
    }
}
