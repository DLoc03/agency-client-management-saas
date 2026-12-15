<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\ApiException;
use App\Http\Controllers\Api\Concerns\GuardsTeamMemberTasks;
use App\Http\Controllers\Controller;
use App\Http\Resources\TaskResource;
use App\Models\Task;
use App\Models\User;
use App\Support\TaskCollaborators;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Task collaborators (DEC-043, BE-038): one accountable assignee
 * plus collaborators who follow the task. Managing the list follows
 * the DEC-027 action rule — assignee, project manager, Owner/Admin/
 * PM — so collaborators cannot add or remove people themselves.
 */
class TaskCollaboratorController extends Controller
{
    use GuardsTeamMemberTasks;

    public function store(Request $request, Task $task): TaskResource
    {
        $this->guardTeamMemberMutation($request->user(), $task);

        $data = $request->validate(['user_id' => ['required', 'integer']]);
        $user = User::find($data['user_id']);

        if (! $user) {
            throw ValidationException::withMessages(['user_id' => 'User not found.']);
        }

        if (! $user->hasActiveMembershipIn(Tenant::id())) {
            throw new ApiException('CROSS_TENANT_REFERENCE', 422, ['field' => 'user_id']);
        }

        if ($task->assignee_id === $user->id) {
            throw new ApiException('TASK_COLLABORATOR_IS_ASSIGNEE', 422, ['field' => 'user_id']);
        }

        TaskCollaborators::sync(
            $task,
            [...$task->collaboratorIds(), $user->id],
            $request->user(),
        );

        return TaskResource::make($task->refresh()->load(['assignee', 'milestone', 'collaborators']));
    }

    public function destroy(Request $request, Task $task, int $userId): TaskResource
    {
        $this->guardTeamMemberMutation($request->user(), $task);

        TaskCollaborators::remove($task, $userId);

        return TaskResource::make($task->refresh()->load(['assignee', 'milestone', 'collaborators']));
    }
}
