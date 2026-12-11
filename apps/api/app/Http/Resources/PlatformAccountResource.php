<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One Platform Console account (BE-027, SA-4, DEC-040 D7 flipped):
 * managed from the console by Super Admin only. The password never
 * crosses this surface; `is_current` marks the caller's own account
 * so the UI can hide self-deactivation.
 */
class PlatformAccountResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'role' => $this->role,
            'is_active' => (bool) $this->is_active,
            'is_current' => $request->user()?->id === $this->id,
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
