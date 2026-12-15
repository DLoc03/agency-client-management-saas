<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\Concerns\ComputesPlatformAgencyCounters;
use App\Http\Controllers\Controller;
use App\Http\Resources\PlatformAgencyResource;
use App\Models\Agency;
use App\Models\Invoice;
use App\Models\Membership;
use App\Models\Project;
use App\Models\User;
use App\Support\Tenant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Platform Console system overview (BE-023, SA-1, DEC-040 D5;
 * docs/PLATFORM_CONTRACT.md). One read-only snapshot for the
 * dashboard: the basic metric set plus the two short agency lists.
 * No system-wide revenue — agencies carry different base currencies
 * and revenue analytics belongs to Phase 3 BI (DEC-040).
 *
 * Runs behind the `platform` guard, gated by
 * `platform.overview.view` in the routes, inside Tenant::bypass():
 * a platform account operates across all tenants by design and every
 * query below is an aggregate or a bounded list, never tenant data
 * beyond the agency summary the console already shows.
 */
class PlatformOverviewController extends Controller
{
    use ComputesPlatformAgencyCounters;

    /** Short-list size for recent / locked agencies (SA-1 survey). */
    private const LIST_LIMIT = 5;

    public function index(Request $request): JsonResponse
    {
        // Bypass reason: system-wide aggregates for the operator
        // dashboard; there is no tenant to scope to, and the counts
        // expose no tenant content.
        $payload = Tenant::bypass(function () {
            $recent = Agency::query()->latest()->limit(self::LIST_LIMIT)->get();
            $locked = Agency::query()
                ->where('is_locked', true)
                ->orderByDesc('locked_at')
                ->limit(self::LIST_LIMIT)
                ->get();

            $counters = $this->countersFor(
                $recent->pluck('id')->merge($locked->pluck('id'))->unique()->all()
            );
            foreach ($recent->merge($locked) as $agency) {
                $agency->counters = $counters[$agency->id];
            }

            return [
                'metrics' => [
                    'agencies_total' => Agency::query()->count(),
                    'agencies_locked' => Agency::query()->where('is_locked', true)->count(),
                    'users_total' => User::query()->count(),
                    // Active memberships only (DEC-040 D5): a
                    // deactivated membership is not a working seat,
                    // and neither is one in a soft-deleted agency
                    // (FIX-090; whereHas applies the agency
                    // soft-delete scope).
                    'staff_memberships_active' => Membership::query()
                        ->where('kind', Membership::KIND_STAFF)
                        ->where('is_active', true)
                        ->whereHas('agency')
                        ->count(),
                    'client_memberships_active' => Membership::query()
                        ->where('kind', Membership::KIND_CLIENT)
                        ->where('is_active', true)
                        ->whereHas('agency')
                        ->count(),
                    'projects_total' => Project::query()->count(),
                    'invoices_total' => Invoice::query()->count(),
                    'agencies_created_last_30_days' => Agency::query()
                        ->where('created_at', '>=', now()->subDays(30))
                        ->count(),
                ],
                'recent_agencies' => PlatformAgencyResource::collection($recent),
                'locked_agencies' => PlatformAgencyResource::collection($locked),
            ];
        });

        return response()->json(['data' => $payload]);
    }
}
