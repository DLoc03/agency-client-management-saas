<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Agency;
use App\Models\Membership;
use App\Models\Role;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Support\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Weekly capacity (BE-029, DEC-041 RC-2): per staff member, the
 * week's capacity vs minutes already logged vs remaining estimate
 * on open assigned tasks, computed at read time like workload-lite
 * (which stays untouched). The week runs Monday–Sunday in the
 * agency timezone; `?week=YYYY-MM-DD` picks any day inside the
 * wanted week. Scope matches workload: Owner/Admin/PM see the
 * whole team, everyone else only their own row. No rate or money
 * field is present here.
 */
class CapacityController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'week' => ['sometimes', 'date_format:Y-m-d'],
        ]);

        $agency = Agency::find(Tenant::id());
        $timezone = $agency->timezone ?? 'UTC';

        $anchor = $request->filled('week')
            ? CarbonImmutable::parse($request->string('week'), $timezone)
            : CarbonImmutable::now($timezone);
        $weekStart = $anchor->startOfWeek(CarbonImmutable::MONDAY)->startOfDay();
        $weekEnd = $weekStart->addDays(7);

        $memberships = Membership::query()
            ->where('kind', Membership::KIND_STAFF)
            ->where('is_active', true)
            ->with(['user', 'roles'])
            ->when(! $request->user()->hasAnyRole([Role::OWNER, Role::ADMIN, Role::PROJECT_MANAGER]),
                fn ($q) => $q->whereKey($request->user()->currentMembership()->id))
            ->get()
            ->sortBy(fn (Membership $m) => $m->user->name);

        // Logged minutes inside the agency-local week, compared in
        // UTC because started_at is stored in UTC.
        $logged = TimeEntry::query()
            ->whereIn('membership_id', $memberships->pluck('id'))
            ->where('started_at', '>=', $weekStart->utc())
            ->where('started_at', '<', $weekEnd->utc())
            ->groupBy('membership_id')
            ->selectRaw('membership_id, SUM(duration_minutes) as minutes')
            ->pluck('minutes', 'membership_id');

        $rows = $memberships->map(function (Membership $membership) use ($logged) {
            $capacity = (int) $membership->weekly_capacity_minutes;
            $loggedMinutes = (int) ($logged[$membership->id] ?? 0);
            $remaining = $this->remainingEstimateMinutes($membership->user_id);
            $committed = $loggedMinutes + $remaining;
            $ratio = $capacity > 0 ? $committed / $capacity : ($committed > 0 ? 2.0 : 0.0);

            return [
                'membership_id' => $membership->id,
                'user_id' => $membership->user_id,
                'name' => $membership->user->name,
                'email' => $membership->user->email,
                'roles' => $membership->roleKeys(),
                'weekly_capacity_minutes' => $capacity,
                'logged_minutes' => $loggedMinutes,
                'remaining_estimate_minutes' => $remaining,
                'committed_minutes' => $committed,
                'utilization_percent' => $capacity > 0
                    ? (int) round($committed * 100 / $capacity)
                    : null,
                'status' => $ratio > 1.0 ? 'overloaded' : ($ratio >= 0.8 ? 'busy' : 'available'),
            ];
        })->values();

        return response()->json([
            'data' => $rows,
            'week' => [
                'start' => $weekStart->toDateString(),
                'end' => $weekEnd->subDay()->toDateString(),
                'timezone' => $timezone,
            ],
        ]);
    }

    /**
     * Estimate still ahead on open tasks assigned to the user:
     * per task max(estimate - logged on that task, 0); tasks with
     * no estimate contribute nothing.
     */
    private function remainingEstimateMinutes(int $userId): int
    {
        $tasks = Task::query()
            ->where('assignee_id', $userId)
            ->where('status', '!=', Task::STATUS_DONE)
            ->whereNotNull('estimated_minutes')
            ->withSum('timeEntries as logged_minutes', 'duration_minutes')
            ->get();

        return (int) $tasks->sum(
            fn (Task $task) => max($task->estimated_minutes - (int) $task->logged_minutes, 0)
        );
    }
}
