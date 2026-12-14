<?php

namespace App\Models;

use App\Models\Concerns\BelongsToAgency;
use Illuminate\Database\Eloquent\Model;

/**
 * One Workspace audit row (BE-032, RC-5a), mirroring the Platform
 * Console audit design (SA-5): tenant-scoped, actor and target
 * snapshotted without foreign keys so the row survives account
 * changes, append-only (no updated_at, no API updates or deletes).
 * Written only through App\Support\WorkspaceAudit.
 */
class WorkspaceAuditLog extends Model
{
    use BelongsToAgency;

    public const UPDATED_AT = null;

    protected $fillable = [
        'agency_id',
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
