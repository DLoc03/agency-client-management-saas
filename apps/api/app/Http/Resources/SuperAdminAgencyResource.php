<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Agency as seen by the System Admin console (BE-016,
 * docs/SYSTEM_ADMIN_CONTRACT.md D4). The four counters are computed
 * across tenants by SuperAdminAgencyController and carried on the
 * model's `counters` attribute; `owner` is only set on the creation
 * response (D6).
 */
class SuperAdminAgencyResource extends JsonResource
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
            'locked_at' => $this->locked_at?->toISOString(),
            'locked_by' => $this->locked_by,
            'created_at' => $this->created_at?->toISOString(),
            'counters' => $counters,
            'owner' => $this->when(isset($this->ownerSummary), $this->ownerSummary ?? null),
        ];
    }
}
