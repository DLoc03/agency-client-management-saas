<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Agency as seen by the Platform Console (BE-022, DEC-040;
 * docs/PLATFORM_CONTRACT.md). The four counters are computed across
 * tenants by PlatformAgencyController and carried on the model's
 * `counters` attribute; `owner` is only set on the creation response.
 */
class PlatformAgencyResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $counters = $this->counters ?? [
            'staff_members' => 0,
            'clients' => 0,
            'projects' => 0,
            'invoices' => 0,
        ];

        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'base_currency' => $this->base_currency,
            'timezone' => $this->timezone,
            'is_locked' => (bool) $this->is_locked,
            // FIX-091: a soft-deleted agency stays listed in the
            // console, explicitly flagged, instead of silently
            // vanishing while its members read "0 active".
            'is_deleted' => $this->deleted_at !== null,
            'deleted_at' => $this->deleted_at?->toISOString(),
            'locked_at' => $this->locked_at?->toISOString(),
            'locked_by' => $this->locked_by,
            'created_at' => $this->created_at?->toISOString(),
            'counters' => $counters,
            'owner' => $this->when(isset($this->ownerSummary), $this->ownerSummary ?? null),
        ];
    }
}
