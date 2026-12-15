<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TaskResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'project_id' => $this->project_id,
            'title' => $this->title,
            'description' => $this->description,
            'status' => $this->status,
            'priority' => $this->priority,
            'milestone' => $this->whenLoaded('milestone', fn () => $this->milestone ? [
                'id' => $this->milestone->id,
                'name' => $this->milestone->name,
            ] : null),
            'assignee' => $this->whenLoaded('assignee', fn () => $this->assignee ? [
                'id' => $this->assignee->id,
                'name' => $this->assignee->name,
                'email' => $this->assignee->email,
                'has_avatar' => $this->assignee->avatar_path !== null,
            ] : null),
            // DEC-043: collaborators follow the task; has_avatar lets
            // the FE stream the profile picture by identity id.
            'collaborators' => $this->whenLoaded('collaborators', fn () => $this->collaborators
                ->map(fn ($user) => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'has_avatar' => $user->avatar_path !== null,
                ])->values()->all()),
            'project' => $this->whenLoaded('project', fn () => $this->project ? [
                'id' => $this->project->id,
                'name' => $this->project->name,
            ] : null),
            // DEC-027: whether the requesting user may act on this
            // task (same rule the API enforces) so the FE can gate
            // its controls. False without an authenticated app user
            // (e.g. Portal reads carry a client membership, which the
            // rule never privileges).
            'can_act' => $request->user() !== null && $this->canBeActedOnBy($request->user()),
            // DEC-043: collaborators may comment without acting.
            'can_comment' => $request->user() !== null && $this->canBeCommentedOnBy($request->user()),
            'is_collaborator' => $request->user() !== null && $this->isCollaborator($request->user()),
            // Group 7 (DEC-028): Portal visibility flag for the
            // internal Client Portal section toggle.
            'client_visible' => (bool) $this->client_visible,
            // DEC-041 RC-1: estimate vs actually logged minutes.
            'estimated_minutes' => $this->estimated_minutes,
            'logged_minutes' => (int) ($this->logged_minutes ?? $this->timeEntries()->sum('duration_minutes')),
            'due_date' => $this->due_date?->toISOString(),
            'completed_at' => $this->completed_at?->toISOString(),
            'position' => $this->position,
            'checklist' => TaskChecklistItemResource::collection($this->whenLoaded('checklistItems')),
            'comments' => TaskCommentResource::collection($this->whenLoaded('comments')),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
