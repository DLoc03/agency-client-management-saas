<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Agency;
use App\Models\Membership;
use App\Support\Tenant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Member hourly rates + weekly capacity settings (BE-029, DEC-041
 * RC-2). PO ruling: cost rate is Owner-only this round — both
 * endpoints sit behind time.rates.* permissions that no non-Owner
 * role holds, and rates are serialized nowhere else. Billable rate
 * travels with the same permission for simplicity and safety.
 * Rates are hourly, in the agency base currency.
 */
class MemberRateController extends Controller
{
    public function index(): JsonResponse
    {
        $agency = Agency::find(Tenant::id());

        $rows = Membership::query()
            ->where('kind', Membership::KIND_STAFF)
            ->where('is_active', true)
            ->with(['user', 'roles'])
            ->get()
            ->sortBy(fn (Membership $m) => $m->user->name)
            ->map(fn (Membership $m) => $this->present($m))
            ->values();

        return response()->json([
            'data' => $rows,
            'currency' => $agency->base_currency,
        ]);
    }

    public function update(Request $request, Membership $membership): JsonResponse
    {
        // Route-model binding already tenant-scopes the membership;
        // client memberships have no rates.
        abort_unless($membership->kind === Membership::KIND_STAFF, 404);

        $data = $request->validate([
            'cost_rate' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:999999999999.99'],
            'billable_rate' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:999999999999.99'],
            'weekly_capacity_minutes' => ['sometimes', 'integer', 'min:0', 'max:10080'],
        ]);

        $membership->fill($data)->save();

        return response()->json([
            'data' => $this->present($membership->load(['user', 'roles'])),
        ]);
    }

    private function present(Membership $membership): array
    {
        return [
            'membership_id' => $membership->id,
            'user_id' => $membership->user_id,
            'name' => $membership->user->name,
            'email' => $membership->user->email,
            'roles' => $membership->roleKeys(),
            'cost_rate' => $membership->cost_rate !== null ? (float) $membership->cost_rate : null,
            'billable_rate' => $membership->billable_rate !== null ? (float) $membership->billable_rate : null,
            'weekly_capacity_minutes' => (int) $membership->weekly_capacity_minutes,
        ];
    }
}
