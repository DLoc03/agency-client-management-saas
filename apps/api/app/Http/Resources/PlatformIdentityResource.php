<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One identity seen from the Platform Console (BE-027, SA-4,
 * DEC-040 D4): the person across every agency, never their
 * credentials. The detail shape adds `memberships` (attached by
 * the controller as `detailMemberships`); the list shape carries
 * membership counters instead.
 */
class PlatformIdentityResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'locale' => $this->locale,
            'is_active' => (bool) $this->is_active,
            'last_login_at' => $this->last_login_at?->toISOString(),
            'created_at' => $this->created_at?->toISOString(),
            'memberships_count' => $this->when(
                isset($this->memberships_count),
                fn () => (int) $this->memberships_count,
            ),
            'active_memberships_count' => $this->when(
                isset($this->active_memberships_count),
                fn () => (int) $this->active_memberships_count,
            ),
            'deleted_agency_memberships_count' => $this->when(
                isset($this->deleted_agency_memberships_count),
                fn () => (int) $this->deleted_agency_memberships_count,
            ),
            'memberships' => $this->when(
                isset($this->detailMemberships),
                fn () => $this->detailMemberships->map(fn ($membership) => [
                    'membership_id' => $membership->id,
                    'kind' => $membership->kind,
                    'agency' => $membership->agency === null ? null : [
                        'id' => $membership->agency->id,
                        'name' => $membership->agency->name,
                        'slug' => $membership->agency->slug,
                        'is_locked' => (bool) $membership->agency->is_locked,
                        'is_deleted' => $membership->agency->deleted_at !== null,
                    ],
                    'client' => $membership->client === null ? null : [
                        'id' => $membership->client->id,
                        'name' => $membership->client->name,
                    ],
                    'roles' => $membership->kind === 'staff' ? $membership->roleKeys() : [],
                    'is_active' => (bool) $membership->is_active,
                    'deactivated_at' => $membership->deactivated_at?->toISOString(),
                    'deactivated_by' => $membership->deactivated_by,
                ])->all(),
            ),
        ];
    }
}
