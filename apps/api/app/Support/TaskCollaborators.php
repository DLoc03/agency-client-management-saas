<?php

namespace App\Support;

use App\Models\Task;
use App\Models\TaskCollaborator;
use App\Models\User;

/**
 * Single write point for task collaborators (DEC-043, BE-038), so
 * the create/update payload sync and the dedicated add/remove
 * endpoints share one rule set:
 * - the assignee is never also a collaborator (they are accountable);
 * - only active staff of the current agency may collaborate (the
 *   callers validate cross-tenant references before reaching here,
 *   and Notifier re-checks membership before notifying);
 * - newly added collaborators get one in-app notification.
 */
class TaskCollaborators
{
    /**
     * Replace the collaborator set with $userIds (assignee filtered
     * out), notifying only the people who were not already on it.
     *
     * @param  list<int>  $userIds
     */
    public static function sync(Task $task, array $userIds, User $actor): void
    {
        $wanted = collect($userIds)
            ->map(fn ($id) => (int) $id)
            ->reject(fn (int $id) => $id === $task->assignee_id)
            ->unique()
            ->values();

        $existing = $task->collaboratorIds();

        TaskCollaborator::query()
            ->where('task_id', $task->id)
            ->whereNotIn('user_id', $wanted->all())
            ->delete();

        foreach ($wanted->diff($existing) as $userId) {
            TaskCollaborator::create([
                'task_id' => $task->id,
                'user_id' => $userId,
                'added_by' => $actor->id,
            ]);

            Notifier::notify($userId, Notifier::TYPE_TASK_COLLABORATOR_ADDED, [
                'task_id' => $task->id,
                'task_title' => $task->title,
                'project_id' => $task->project_id,
                'actor_name' => $actor->name,
            ], actorId: $actor->id);
        }

        $task->unsetRelation('collaborators');
    }

    /**
     * Add one collaborator without the collaborator-added notice
     * (BE-039: the previous assignee already gets the reassigned
     * notice, which says they stay on as collaborator).
     */
    public static function addSilently(Task $task, int $userId, User $actor): void
    {
        if ($userId === $task->assignee_id
            || in_array($userId, $task->collaboratorIds(), true)) {
            return;
        }

        TaskCollaborator::create([
            'task_id' => $task->id,
            'user_id' => $userId,
            'added_by' => $actor->id,
        ]);

        $task->unsetRelation('collaborators');
    }

    /** Drop one collaborator row (no notification on removal). */
    public static function remove(Task $task, int $userId): void
    {
        TaskCollaborator::query()
            ->where('task_id', $task->id)
            ->where('user_id', $userId)
            ->delete();

        $task->unsetRelation('collaborators');
    }
}
