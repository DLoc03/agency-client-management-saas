<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Project expense (BE-030, DEC-041 RC-3). The receipt's stored
 * path is never serialized — downloads stream through the
 * authorized receipt endpoint, like Portal project files.
 */
class ProjectExpenseResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'project_id' => $this->project_id,
            'membership_id' => $this->membership_id,
            'recorded_by' => $this->whenLoaded('membership', fn () => $this->membership?->user ? [
                'id' => $this->membership->user->id,
                'name' => $this->membership->user->name,
                'email' => $this->membership->user->email,
            ] : null),
            'kind' => $this->kind,
            'category' => $this->category,
            'description' => $this->description,
            'amount' => number_format((float) $this->amount, 2, '.', ''),
            'currency' => $this->currency,
            'converted_amount' => number_format((float) $this->converted_amount, 2, '.', ''),
            'markup_percent' => number_format((float) $this->markup_percent, 2, '.', ''),
            'spent_on' => $this->spent_on?->toDateString(),
            'has_receipt' => $this->receipt_path !== null,
            'receipt_name' => $this->receipt_original_name,
            'billed' => $this->isBilled(),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
