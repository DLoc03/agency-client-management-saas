<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Manual time entry (BE-028, DEC-041 RC-1). Rate snapshots are
 * deliberately absent: they belong to RC-2 and cost rates are
 * Owner-only, so this resource never carries money.
 */
class TimeEntryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'membership_id' => $this->membership_id,
            'member' => $this->whenLoaded('membership', fn () => $this->membership?->user ? [
                'id' => $this->membership->user->id,
                'name' => $this->membership->user->name,
                'email' => $this->membership->user->email,
            ] : null),
            'project' => $this->whenLoaded('project', fn () => $this->project ? [
                'id' => $this->project->id,
                'name' => $this->project->name,
            ] : null),
            'task' => $this->whenLoaded('task', fn () => $this->task ? [
                'id' => $this->task->id,
                'title' => $this->task->title,
            ] : null),
            'started_at' => $this->started_at?->toISOString(),
            'ended_at' => $this->ended_at?->toISOString(),
            'duration_minutes' => $this->duration_minutes,
            'billable' => (bool) $this->billable,
            'note' => $this->note,
            'source' => $this->source,
            'billed' => $this->isBilled(),
            'edited_by' => $this->edited_by,
            'edited_at' => $this->edited_at?->toISOString(),
            'original_started_at' => $this->original_started_at?->toISOString(),
            'original_ended_at' => $this->original_ended_at?->toISOString(),
            'original_duration_minutes' => $this->original_duration_minutes,
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
