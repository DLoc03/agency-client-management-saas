<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\Concerns\GuardsTeamMemberTasks;
use App\Http\Controllers\Controller;
use App\Http\Requests\Projects\StoreTaskRequest;
use App\Http\Requests\Projects\UpdateTaskRequest;
use App\Http\Resources\TaskResource;
use App\Models\Project;
use App\Models\Task;
use App\Support\Notifier;
use App\Support\TaskCollaborators;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

/**
 * Tasks (docs/PROJECT_CONTRACT.md). List/create are nested under a
 * project; detail/update/delete are standalone. `completed_at` follows
 * the status via the Task model hook.
 */
class TaskController extends Controller
{
    use GuardsTeamMemberTasks;

    public function index(Request $request, Project $project): AnonymousResourceCollection
    {
        abort_unless($project->isVisibleTo($request->user()), 404);

        $tasks = $project->tasks()
            ->with(['assignee', 'milestone', 'collaborators'])
            ->withSum('timeEntries as logged_minutes', 'duration_minutes')
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')))
            ->when($request->filled('priority'), fn ($q) => $q->where('priority', $request->string('priority')))
            ->when($request->filled('assignee_id'), fn ($q) => $q->where('assignee_id', $request->integer('assignee_id')))
            // DEC-043: tasks a given user follows as collaborator.
            ->when($request->filled('collaborator_id'), fn ($q) => $q->whereHas('collaborators', fn ($c) => $c->where('users.id', $request->integer('collaborator_id'))))
            ->when($request->filled('milestone_id'), fn ($q) => $q->where('milestone_id', $request->integer('milestone_id')))
            ->when($request->filled('due_before'), fn ($q) => $q->where('due_date', '<=', $request->date('due_before')))
            ->when($request->filled('due_after'), fn ($q) => $q->where('due_date', '>=', $request->date('due_after')))
            ->orderBy('position')
            ->latest()
            ->paginate(min($request->integer('per_page', 15), 100));

        // Every row belongs to the route project: pin the relation so
        // TaskResource's `can_act` flag (DEC-027) needs no extra query.
        $tasks->getCollection()->each->setRelation('project', $project);

        return TaskResource::collection($tasks);
    }

    public function store(StoreTaskRequest $request, Project $project): JsonResponse
    {
        $data = $request->validated();
        $collaboratorIds = $data['collaborator_ids'] ?? null;
        unset($data['collaborator_ids'], $data['keep_previous_assignee_as_collaborator']);

        $task = $project->tasks()->create(array_merge($data, [
            'created_by' => $request->user()->id,
        ]));

        if ($collaboratorIds !== null) {
            TaskCollaborators::sync($task, $collaboratorIds, $request->user());
        }

        // BE-009 (docs/WORKFLOW_CONTRACT.md section 4): a task created
        // with an assignee notifies the new assignee.
        if ($task->assignee_id) {
            Notifier::notify($task->assignee_id, Notifier::TYPE_TASK_ASSIGNED, [
                'task_id' => $task->id,
                'task_title' => $task->title,
                'project_id' => $project->id,
                'actor_name' => $request->user()->name,
            ], actorId: $request->user()->id);
        }

        // FIX-005 pattern: reload so column defaults are reflected.
        return TaskResource::make($task->refresh()->load(['assignee', 'milestone', 'collaborators']))
            ->response()->setStatusCode(201);
    }

    public function show(Request $request, Task $task): TaskResource
    {
        abort_unless($task->project->isVisibleTo($request->user()), 404);

        $task->loadSum('timeEntries as logged_minutes', 'duration_minutes');

        return TaskResource::make($task->load([
            'assignee',
            'milestone',
            'collaborators',
            'project',
            'checklistItems' => fn ($q) => $q->orderBy('position'),
            'comments.author',
        ]));
    }

    public function update(UpdateTaskRequest $request, Task $task): TaskResource
    {
        $user = $request->user();
        $this->guardTeamMemberMutation($user, $task);

        $data = $request->validated();
        $collaboratorIds = $data['collaborator_ids'] ?? null;
        $keepPreviousAsCollaborator = (bool) ($data['keep_previous_assignee_as_collaborator'] ?? false);
        unset($data['collaborator_ids'], $data['keep_previous_assignee_as_collaborator']);
        if ($this->isTeamMemberOnly($user)) {
            // Team Members may move their own tasks' status and hand
            // the task over to a new assignee (BE-039); managing
            // collaborators stays with the DEC-027 actors above them
            // (DEC-043).
            $data = array_intersect_key($data, array_flip(['status', 'assignee_id']));
            $collaboratorIds = null;
        }

        $previousStatus = $task->status;
        $previousAssigneeId = $task->assignee_id;

        $task->update($data);

        $reassigned = $task->assignee_id !== $previousAssigneeId;

        // DEC-043: the new assignee is accountable, so a collaborator
        // row for them is dropped before any explicit sync.
        if ($reassigned && $task->assignee_id) {
            TaskCollaborators::remove($task, $task->assignee_id);
        }

        // BE-039: optionally the previous assignee stays on as a
        // collaborator, following the task without accountability.
        // Capacity needs no move: the estimate counts for whoever
        // the assignee is at read time (DEC-041/DEC-043).
        if ($reassigned && $keepPreviousAsCollaborator && $previousAssigneeId) {
            TaskCollaborators::addSilently($task, $previousAssigneeId, $user);
        }

        if ($collaboratorIds !== null) {
            TaskCollaborators::sync($task, $collaboratorIds, $user);
        }

        // BE-009 (docs/WORKFLOW_CONTRACT.md section 4): reassignment
        // notifies the NEW assignee; a status change notifies the
        // assignee and the task creator. The Notifier drops the actor.
        if ($reassigned && $task->assignee_id) {
            Notifier::notify($task->assignee_id, Notifier::TYPE_TASK_ASSIGNED, [
                'task_id' => $task->id,
                'task_title' => $task->title,
                'project_id' => $task->project_id,
                'actor_name' => $user->name,
            ], actorId: $user->id);
        }

        // BE-039: the previous assignee hears the task moved away
        // (and whether they stay on as collaborator).
        if ($reassigned && $previousAssigneeId) {
            Notifier::notify($previousAssigneeId, Notifier::TYPE_TASK_REASSIGNED, [
                'task_id' => $task->id,
                'task_title' => $task->title,
                'project_id' => $task->project_id,
                'actor_name' => $user->name,
                'new_assignee_name' => $task->assignee?->name,
                'kept_as_collaborator' => $keepPreviousAsCollaborator,
            ], actorId: $user->id);
        }

        if ($task->status !== $previousStatus) {
            Notifier::notifyMany(
                [$task->assignee_id, $task->created_by, ...$task->collaboratorIds()],
                Notifier::TYPE_TASK_STATUS_CHANGED, [
                'task_id' => $task->id,
                'task_title' => $task->title,
                'project_id' => $task->project_id,
                'from_status' => $previousStatus,
                'to_status' => $task->status,
                'actor_name' => $user->name,
            ], actorId: $user->id);
        }

        return TaskResource::make($task->refresh()->load(['assignee', 'milestone', 'collaborators']));
    }

    public function destroy(Request $request, Task $task): Response
    {
        $this->guardTeamMemberMutation($request->user(), $task);

        $task->delete();

        return response()->noContent();
    }

    /** Open tasks due now or within the next N days, agency-wide. */
    public function due(Request $request): AnonymousResourceCollection
    {
        $days = max($request->integer('days', 0), 0);
        $user = $request->user();

        $tasks = Task::query()
            ->with(['assignee', 'milestone', 'collaborators', 'project'])
            ->where('status', '!=', Task::STATUS_DONE)
            ->whereNotNull('due_date')
            ->where('due_date', '<=', now()->addDays($days)->endOfDay())
            ->when($this->isTeamMemberOnly($user), fn ($q) => $q->where(fn ($w) => $w
                ->where('assignee_id', $user->id)
                ->orWhereHas('collaborators', fn ($c) => $c->where('users.id', $user->id))))
            ->orderBy('due_date')
            ->paginate(min($request->integer('per_page', 15), 100));

        return TaskResource::collection($tasks);
    }
}
