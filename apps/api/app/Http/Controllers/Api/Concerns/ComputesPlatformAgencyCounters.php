<?php

namespace App\Http\Controllers\Api\Concerns;

use App\Models\Client;
use App\Models\Invoice;
use App\Models\Membership;
use App\Models\Project;
use App\Support\Tenant;

/**
 * The four basic per-agency counters of the Platform Console
 * (docs/PLATFORM_CONTRACT.md D4), shared by the agency list/detail
 * and the SA-1 overview lists so every surface counts the same way:
 * staff members are ACTIVE staff memberships only (DEC-040 D5 —
 * deactivated memberships never inflate the number), the rest are
 * live (non-soft-deleted) rows.
 */
trait ComputesPlatformAgencyCounters
{
    /**
     * Counters for a set of agencies, as one grouped query per
     * entity — no per-agency N+1 on lists.
     *
     * @param  int[]  $agencyIds
     * @return array<int, array{staff_members: int, clients: int, projects: int, invoices: int}>
     */
    private function countersFor(array $agencyIds): array
    {
        $counters = [];
        foreach ($agencyIds as $id) {
            $counters[$id] = ['staff_members' => 0, 'clients' => 0, 'projects' => 0, 'invoices' => 0];
        }

        if ($agencyIds === []) {
            return $counters;
        }

        // Bypass reason: counters aggregate across tenants for the
        // operator console; every query carries an explicit
        // agency_id filter over exactly the agencies being shown.
        Tenant::bypass(function () use ($agencyIds, &$counters) {
            $sources = [
                'staff_members' => Membership::query()
                    ->where('kind', Membership::KIND_STAFF)
                    ->where('is_active', true),
                'clients' => Client::query(),
                'projects' => Project::query(),
                'invoices' => Invoice::query(),
            ];

            foreach ($sources as $key => $query) {
                $rows = $query->whereIn('agency_id', $agencyIds)
                    ->selectRaw('agency_id, count(*) as aggregate')
                    ->groupBy('agency_id')
                    ->pluck('aggregate', 'agency_id');

                foreach ($rows as $agencyId => $count) {
                    $counters[$agencyId][$key] = (int) $count;
                }
            }
        });

        return $counters;
    }
}
