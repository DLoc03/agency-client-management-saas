<?php

namespace App\Models;

use App\Models\Concerns\BelongsToAgency;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One manually recorded block of work (BE-028, DEC-041 RC-1).
 * Tenant-scoped like every agency table; the recorder is a staff
 * membership, the work hangs off a project and optionally a task.
 * Non-billable time still attaches to a real project with
 * billable=false so its cost lands in project profitability later.
 *
 * An entry whose invoice_item_id is set has been billed (RC-4) and
 * is locked against edits and deletion. Rate snapshot columns are
 * written by RC-2; until then they stay null and are never
 * serialized.
 */
class TimeEntry extends Model
{
    use BelongsToAgency, HasFactory;

    public const SOURCE_MANUAL = 'manual';

    protected $fillable = [
        'agency_id', 'membership_id', 'project_id', 'task_id',
        'started_at', 'ended_at', 'duration_minutes', 'billable',
        'note', 'source', 'cost_rate_snapshot', 'billable_rate_snapshot',
        'invoice_item_id', 'edited_by', 'edited_at',
        'original_started_at', 'original_ended_at', 'original_duration_minutes',
    ];

    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'ended_at' => 'datetime',
            'duration_minutes' => 'integer',
            'billable' => 'boolean',
            'cost_rate_snapshot' => 'decimal:2',
            'billable_rate_snapshot' => 'decimal:2',
            'edited_at' => 'datetime',
            'original_started_at' => 'datetime',
            'original_ended_at' => 'datetime',
            'original_duration_minutes' => 'integer',
        ];
    }

    public function isBilled(): bool
    {
        return $this->invoice_item_id !== null;
    }

    public function membership(): BelongsTo
    {
        return $this->belongsTo(Membership::class);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }

    public function editor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'edited_by');
    }

    public function invoiceItem(): BelongsTo
    {
        return $this->belongsTo(InvoiceItem::class);
    }
}
