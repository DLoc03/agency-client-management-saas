<?php

namespace App\Models;

use App\Models\Concerns\BelongsToAgency;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A task collaborator (DEC-043, BE-038): follows one task without
 * being accountable for it. The single accountable person stays
 * `tasks.assignee_id`; collaborators receive notifications and may
 * comment and log time, but never change status, edit the checklist
 * or delete the task, and capacity keeps counting the assignee only.
 */
class TaskCollaborator extends Model
{
    use BelongsToAgency;

    protected $fillable = [
        'agency_id', 'task_id', 'user_id', 'added_by',
    ];

    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function addedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'added_by');
    }
}
