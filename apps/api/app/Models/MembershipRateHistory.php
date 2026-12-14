<?php

namespace App\Models;

use App\Models\Concerns\BelongsToAgency;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One effective-dated member rate period (BE-032, RC-5a).
 * memberships.cost_rate/billable_rate remain the current rates;
 * this table is the history Historical Effective Rate backfill
 * prices old entries from. Periods never overlap for one
 * membership (enforced in MemberRateController inside a locked
 * transaction); effective_to null means currently in force.
 * Rows are never edited after creation except closing the open
 * period when a newer rate takes effect.
 */
class MembershipRateHistory extends Model
{
    use BelongsToAgency;

    protected $table = 'membership_rate_history';

    protected $fillable = [
        'agency_id', 'membership_id', 'cost_rate', 'billable_rate',
        'effective_from', 'effective_to', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'cost_rate' => 'decimal:2',
            'billable_rate' => 'decimal:2',
            'effective_from' => 'date',
            'effective_to' => 'date',
        ];
    }

    public function membership(): BelongsTo
    {
        return $this->belongsTo(Membership::class);
    }
}
