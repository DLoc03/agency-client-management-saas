<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Platform\StoreAgencyRequest;
use App\Http\Resources\PlatformAgencyResource;
use App\Models\Agency;
use App\Models\Client;
use App\Models\Invoice;
use App\Models\Membership;
use App\Models\PersonalAccessToken;
use App\Models\Project;
use App\Models\Role;
use App\Models\User;
use App\Support\Tenant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;

/**
 * Platform Console agency management (BE-022, DEC-040;
 * docs/PLATFORM_CONTRACT.md). Every action runs behind the `platform`
 * guard, is gated by its `platform.agencies.*` permission in the
 * routes, and runs inside Tenant::bypass(): a platform account operates
 * across all tenants by design, and each query below is either on the
 * tenant root (agencies) or carries an explicit agency_id filter.
 */
class PlatformAgencyController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        // Bypass reason: the console lists every agency on the
        // platform; there is no tenant to scope to.
        $agencies = Tenant::bypass(fn () => Agency::query()
            ->latest()
            ->paginate(min($request->integer('per_page', 15), 100)));

        $counters = $this->countersFor($agencies->getCollection()->pluck('id')->all());
        $agencies->getCollection()->each(function (Agency $agency) use ($counters) {
            $agency->counters = $counters[$agency->id];
        });

        return PlatformAgencyResource::collection($agencies);
    }

    public function show(int $agencyId): PlatformAgencyResource
    {
        $agency = $this->findAgency($agencyId);
        $agency->counters = $this->countersFor([$agency->id])[$agency->id];

        return new PlatformAgencyResource($agency);
    }

    public function store(StoreAgencyRequest $request): JsonResponse
    {
        $validated = $request->validated();

        // Bypass reason: creating a brand-new tenant — no tenant
        // context can exist yet; the whole creation runs as one
        // transaction so a failure leaves no partial agency (D6).
        $agency = Tenant::bypass(fn () => DB::transaction(function () use ($validated) {
            $agency = Agency::create([
                'name' => $validated['name'],
                'slug' => $validated['slug'],
                'base_currency' => $validated['base_currency'],
                'timezone' => $validated['timezone'],
            ]);

            $owner = User::create([
                'name' => $validated['owner']['name'],
                'email' => $validated['owner']['email'],
                'password' => Hash::make($validated['owner']['password']),
                'locale' => 'en',
                'is_active' => true,
            ]);

            $membership = Membership::create([
                'user_id' => $owner->id,
                'agency_id' => $agency->id,
                'kind' => Membership::KIND_STAFF,
                'is_active' => true,
            ]);
            $membership->roles()->attach(Role::where('key', Role::OWNER)->firstOrFail()->id);

            $agency->ownerSummary = [
                'user_id' => $owner->id,
                'membership_id' => $membership->id,
                'name' => $owner->name,
                'email' => $owner->email,
            ];

            return $agency;
        }));

        Log::info('Agency created from the Platform Console.', [
            'agency_id' => $agency->id,
            'platform_user_id' => $request->user()->id,
        ]);

        $agency->counters = $this->countersFor([$agency->id])[$agency->id];

        return (new PlatformAgencyResource($agency))
            ->response()
            ->setStatusCode(201);
    }

    public function lock(Request $request, int $agencyId): PlatformAgencyResource
    {
        $agency = $this->findAgency($agencyId);

        $agency->forceFill([
            'is_locked' => true,
            'locked_by' => $request->user()->id,
            'locked_at' => now(),
        ])->save();

        // Immediate revocation (D3): every token bound to this agency
        // — staff and Portal alike — is deleted, so live sessions die
        // with the lock instead of expiring on their own schedule.
        // The query is on the token table with an explicit agency_id
        // filter; tokens are never tenant-scoped models.
        PersonalAccessToken::where('agency_id', $agency->id)->delete();

        Log::info('Agency locked from the Platform Console.', [
            'agency_id' => $agency->id,
            'platform_user_id' => $request->user()->id,
        ]);

        $agency->counters = $this->countersFor([$agency->id])[$agency->id];

        return new PlatformAgencyResource($agency);
    }

    public function unlock(Request $request, int $agencyId): PlatformAgencyResource
    {
        $agency = $this->findAgency($agencyId);

        // Old tokens are NOT restored (D3): users sign in again.
        $agency->forceFill([
            'is_locked' => false,
            'locked_by' => null,
            'locked_at' => null,
        ])->save();

        Log::info('Agency unlocked from the Platform Console.', [
            'agency_id' => $agency->id,
            'platform_user_id' => $request->user()->id,
        ]);

        $agency->counters = $this->countersFor([$agency->id])[$agency->id];

        return new PlatformAgencyResource($agency);
    }

    private function findAgency(int $agencyId): Agency
    {
        // Bypass reason: the console addresses agencies by id across
        // the whole platform; agencies are the tenant root and are
        // not themselves tenant-scoped.
        $agency = Tenant::bypass(fn () => Agency::find($agencyId));

        if (! $agency) {
            throw new ApiException('NOT_FOUND', 404);
        }

        return $agency;
    }

    /**
     * The four basic counters (D4) for a set of agencies, as one
     * grouped query per entity — no per-agency N+1 on the list.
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
                'staff_members' => Membership::query()->where('kind', Membership::KIND_STAFF),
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
