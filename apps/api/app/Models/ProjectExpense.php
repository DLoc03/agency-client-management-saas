<?php

namespace App\Models;

use App\Models\Concerns\BelongsToAgency;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * One project expense (BE-030, DEC-041 RC-3). Two kinds:
 * pass_through — paid on the client's behalf, billed back as its
 * own invoice line in RC-4 (optional markup_percent management
 * fee); internal — project cost only, feeds profitability and is
 * never billed. The original amount + currency are kept beside a
 * hand-entered converted amount in the agency base currency.
 * Receipts sit on the private disk; receipt_path is internal only.
 * A billed expense (invoice_item_id set) is locked.
 */
class ProjectExpense extends Model
{
    use BelongsToAgency, HasFactory, SoftDeletes;

    public const KIND_PASS_THROUGH = 'pass_through';

    public const KIND_INTERNAL = 'internal';

    public const KINDS = [self::KIND_PASS_THROUGH, self::KIND_INTERNAL];

    /** Fixed category list this round (proposal section 2.5). */
    public const CATEGORIES = [
        'domain', 'hosting', 'stock', 'printing', 'outsourcing', 'other',
    ];

    protected $fillable = [
        'agency_id', 'project_id', 'membership_id', 'kind', 'category',
        'description', 'amount', 'currency', 'converted_amount',
        'markup_percent', 'spent_on', 'receipt_path',
        'receipt_original_name', 'receipt_mime_type',
        'receipt_size_bytes', 'invoice_item_id',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'converted_amount' => 'decimal:2',
            'markup_percent' => 'decimal:2',
            'spent_on' => 'date',
            'receipt_size_bytes' => 'integer',
        ];
    }

    public function isBilled(): bool
    {
        return $this->invoice_item_id !== null;
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function membership(): BelongsTo
    {
        return $this->belongsTo(Membership::class);
    }

    public function invoiceItem(): BelongsTo
    {
        return $this->belongsTo(InvoiceItem::class);
    }
}
