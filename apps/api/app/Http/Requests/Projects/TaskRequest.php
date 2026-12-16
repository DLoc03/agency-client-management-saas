<?php

namespace App\Http\Requests\Projects;

use App\Exceptions\ApiException;
use App\Models\Milestone;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Support\Tenant;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Shared payload rules for creating/updating a task. Cross references
 * follow docs/PROJECT_CONTRACT.md section 6: an assignee from another
 * agency, or a milestone from another agency or another project, is a
 * 422 CROSS_TENANT_REFERENCE.
 */
abstract class TaskRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // permission middleware guards the route
    }

    abstract protected function creating(): bool;

    /** The project the task belongs (or will belong) to. */
    abstract protected function project(): ?Project;

    public function rules(): array
    {
        $required = $this->creating() ? ['required'] : ['sometimes'];

        return [
            'title' => [...$required, 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'status' => ['sometimes', Rule::in(Task::STATUSES)],
            'priority' => ['sometimes', Rule::in(Task::PRIORITIES)],
            'milestone_id' => ['nullable', 'integer'],
            'assignee_id' => ['nullable', 'integer'],
            // BE-039: on reassignment, keep the previous assignee
            // following the task as a collaborator (DEC-043).
            'keep_previous_assignee_as_collaborator' => ['sometimes', 'boolean'],
            // DEC-043: collaborators follow the task; the assignee
            // stays the one accountable person.
            'collaborator_ids' => ['sometimes', 'array', 'max:50'],
            'collaborator_ids.*' => ['integer', 'distinct'],
            'due_date' => ['nullable', 'date'],
            'position' => ['sometimes', 'integer', 'min:0'],
            // Group 7 (DEC-028 Q1): per-task Portal visibility flag,
            // set through this same endpoint — no parallel endpoint.
            'client_visible' => ['sometimes', 'boolean'],
            // DEC-041 RC-1: optional estimate, shown against logged time.
            'estimated_minutes' => ['nullable', 'integer', 'min:0', 'max:100000'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            if ($this->filled('assignee_id')) {
                $assignee = User::find($this->input('assignee_id'));
                if (! $assignee) {
                    $validator->errors()->add('assignee_id', 'User not found.');
                } elseif (! $assignee->hasActiveMembershipIn(Tenant::id())) {
                    throw new ApiException('CROSS_TENANT_REFERENCE', 422, ['field' => 'assignee_id']);
                }
            }

            if ($this->filled('collaborator_ids')) {
                foreach ((array) $this->input('collaborator_ids') as $collaboratorId) {
                    $collaborator = User::find($collaboratorId);
                    if (! $collaborator) {
                        $validator->errors()->add('collaborator_ids', 'User not found.');
                    } elseif (! $collaborator->hasActiveMembershipIn(Tenant::id())) {
                        throw new ApiException('CROSS_TENANT_REFERENCE', 422, ['field' => 'collaborator_ids']);
                    }
                }
            }

            if ($this->filled('milestone_id')) {
                $milestone = Milestone::withoutGlobalScopes()->find($this->input('milestone_id'));
                if (! $milestone) {
                    $validator->errors()->add('milestone_id', 'Milestone not found.');
                } elseif ($milestone->agency_id !== Tenant::id()
                    || $milestone->project_id !== $this->project()?->id) {
                    throw new ApiException('CROSS_TENANT_REFERENCE', 422, ['field' => 'milestone_id']);
                }
            }
        });
    }
}
