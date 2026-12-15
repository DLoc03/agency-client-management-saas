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
            // FIX-091 (PO follow-up): the Status column must tell the
            // person's real platform situation, not just the identity
            // flag — "Active" beside "0 active · Agency deleted" read
            // as contradictory data.
            'platform_status' => $this->platformStatus(),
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

    /**
     * Derived status for the directory: a deactivated identity keeps
     * its own status; a person whose every membership sits in a
     * soft-deleted agency reads "agency_deleted", never "active";
     * anyone with a usable membership is active; otherwise there is
     * simply no active membership. Works for both shapes: the list
     * carries counters, the detail carries the memberships.
     */
    private function platformStatus(): string
    {
        if (! $this->is_active) {
            return 'deactivated';
        }

        if (isset($this->detailMemberships)) {
            $memberships = $this->detailMemberships;
            if ($memberships->isNotEmpty()
                && $memberships->every(fn ($m) => $m->agency?->deleted_at !== null)) {
                return 'agency_deleted';
            }
            $usable = $memberships->contains(
                fn ($m) => $m->is_active && $m->agency?->deleted_at === null
            );
        } else {
            $total = (int) ($this->memberships_count ?? 0);
            $deleted = (int) ($this->deleted_agency_memberships_count ?? 0);
            if ($total > 0 && $deleted >= $total) {
                return 'agency_deleted';
            }
            $usable = (int) ($this->active_memberships_count ?? 0) > 0;
        }

        return $usable ? 'active' : 'no_active_membership';
    }
}
