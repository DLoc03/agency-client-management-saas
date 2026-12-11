<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One Platform Console audit row (BE-025, SA-5, DEC-040). Actor
 * and target are the snapshots stored on the row — the account or
 * target may no longer exist, and the row still reads correctly.
 * `action` is a stable machine key; the FE translates it.
 */
class PlatformAuditLogResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'actor' => [
                'id' => $this->actor_id,
                'name' => $this->actor_name,
                'email' => $this->actor_email,
                'role' => $this->actor_role,
            ],
            'action' => $this->action,
            'target' => [
                'type' => $this->target_type,
                'id' => $this->target_id,
                'label' => $this->target_label,
            ],
            'metadata' => $this->metadata ?? [],
            'ip_address' => $this->ip_address,
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
