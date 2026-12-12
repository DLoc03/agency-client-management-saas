<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Time\TimeEntryRequest;
use App\Http\Resources\TimeEntryResource;
use App\Models\Role;
use App\Models\TimeEntry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

/**
 * Manual time entries (BE-028, DEC-041 RC-1; docs/TIME_CONTRACT.md).
 * Staff record their own time; Owner/Admin/Project Manager see and
 * may correct the whole team's entries (same scope pattern as
 * workload), everyone else only their own. Every correction leaves
 * an edit trace, and a billed entry (invoice_item_id set, RC-4) is
 * locked against edits and deletion. No timer in this slice.
 */
class TimeEntryController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $query = TimeEntry::query()
            ->with(['membership.user', 'project', 'task'])
            ->when(! $this->seesWholeTeam($request),
                fn ($q) => $q->where('membership_id', $request->user()->currentMembership()->id))
            ->when($request->filled('project_id'),
                fn ($q) => $q->where('project_id', $request->integer('project_id')))
            ->when($request->filled('task_id'),
                fn ($q) => $q->where('task_id', $request->integer('task_id')))
            ->when($request->filled('membership_id'),
                fn ($q) => $q->where('membership_id', $request->integer('membership_id')))
            ->when($request->filled('billable'),
                fn ($q) => $q->where('billable', $request->boolean('billable')))
            ->when($request->filled('from'),
                fn ($q) => $q->where('started_at', '>=', $request->date('from')))
            ->when($request->filled('to'),
                fn ($q) => $q->where('started_at', '<=', $request->date('to')));

        // Totals cover the whole filtered set, not just this page.
        $totals = [
            'total_minutes' => (int) (clone $query)->sum('duration_minutes'),
            'billable_minutes' => (int) (clone $query)->where('billable', true)->sum('duration_minutes'),
            'non_billable_minutes' => (int) (clone $query)->where('billable', false)->sum('duration_minutes'),
        ];

        $entries = $query->orderByDesc('started_at')->orderByDesc('id')
            ->paginate(min($request->integer('per_page', 15), 100));

        return TimeEntryResource::collection($entries)->additional(['totals' => $totals]);
    }

    public function store(TimeEntryRequest $request): JsonResponse
    {
        $data = $request->validated();
        $started = $request->date('started_at');
        $ended = $request->date('ended_at');

        $membership = $request->user()->currentMembership();

        $entry = TimeEntry::create([
            'membership_id' => $membership->id,
            // RC-2 snapshot: rates as they stand at record time.
            // Later rate changes never rewrite history; entries
            // recorded before rates were set keep null snapshots
            // (RC-3 profitability must surface that, not count 0).
            'cost_rate_snapshot' => $membership->cost_rate,
            'billable_rate_snapshot' => $membership->billable_rate,
            'project_id' => $data['project_id'],
            'task_id' => $data['task_id'] ?? null,
            'started_at' => $started,
            'ended_at' => $ended,
            'duration_minutes' => (int) $started->diffInMinutes($ended),
            'billable' => $data['billable'] ?? true,
            'note' => $data['note'] ?? null,
            'source' => TimeEntry::SOURCE_MANUAL,
        ]);

        return TimeEntryResource::make($entry->load(['membership.user', 'project', 'task']))
            ->response()->setStatusCode(201);
    }

    public function show(Request $request, TimeEntry $timeEntry): TimeEntryResource
    {
        $this->guardVisible($request, $timeEntry);

        return TimeEntryResource::make($timeEntry->load(['membership.user', 'project', 'task']));
    }

    public function update(TimeEntryRequest $request, TimeEntry $timeEntry): TimeEntryResource
    {
        $this->guardMutable($request, $timeEntry);

        $data = $request->validated();
        $started = $request->date('started_at');
        $ended = $request->date('ended_at');

        // First correction pins the original interval; later edits
        // keep pointing at what was first recorded.
        if ($timeEntry->original_started_at === null
            && (! $started->equalTo($timeEntry->started_at) || ! $ended->equalTo($timeEntry->ended_at))) {
            $timeEntry->original_started_at = $timeEntry->started_at;
            $timeEntry->original_ended_at = $timeEntry->ended_at;
            $timeEntry->original_duration_minutes = $timeEntry->duration_minutes;
        }

        $timeEntry->fill([
            'project_id' => $data['project_id'] ?? $timeEntry->project_id,
            // Moving to another project without naming a task drops
            // the old task link instead of leaving a mismatch.
            'task_id' => array_key_exists('task_id', $data)
                ? $data['task_id']
                : ((isset($data['project_id']) && $data['project_id'] !== $timeEntry->project_id)
                    ? null
                    : $timeEntry->task_id),
            'started_at' => $started,
            'ended_at' => $ended,
            'duration_minutes' => (int) $started->diffInMinutes($ended),
            'billable' => $data['billable'] ?? $timeEntry->billable,
            'note' => array_key_exists('note', $data) ? $data['note'] : $timeEntry->note,
            'edited_by' => $request->user()->id,
            'edited_at' => now(),
        ])->save();

        return TimeEntryResource::make($timeEntry->load(['membership.user', 'project', 'task']));
    }

    public function destroy(Request $request, TimeEntry $timeEntry): Response
    {
        $this->guardMutable($request, $timeEntry);
        $timeEntry->delete();

        return response()->noContent();
    }

    private function seesWholeTeam(Request $request): bool
    {
        return $request->user()->hasAnyRole([Role::OWNER, Role::ADMIN, Role::PROJECT_MANAGER]);
    }

    private function guardVisible(Request $request, TimeEntry $entry): void
    {
        $own = $entry->membership_id === $request->user()->currentMembership()->id;
        abort_unless($own || $this->seesWholeTeam($request), 404);
    }

    private function guardMutable(Request $request, TimeEntry $entry): void
    {
        $own = $entry->membership_id === $request->user()->currentMembership()->id;
        if (! $own && ! $this->seesWholeTeam($request)) {
            throw new ApiException('FORBIDDEN', 403);
        }
        if ($entry->isBilled()) {
            throw new ApiException('TIME_ENTRY_BILLED_LOCKED', 422);
        }
    }
}
