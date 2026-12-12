<?php

namespace App\Http\Requests\Time;

use App\Exceptions\ApiException;
use App\Models\Project;
use App\Models\Task;
use App\Support\Tenant;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Manual time entry payload (BE-028, DEC-041 RC-1). The recorder is
 * always the caller's own membership — there is no membership_id in
 * the payload. Cross references follow the project module pattern:
 * a project/task from another agency (or a task from another
 * project) is a 422 CROSS_TENANT_REFERENCE.
 */
class TimeEntryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // permission middleware + controller scope guard
    }

    protected function prepareForValidation(): void
    {
        // Partial updates validate against the stored interval so
        // ended_at > started_at holds even when only one side is sent.
        $entry = $this->route('timeEntry');
        if ($entry && ! $this->isMethod('post')) {
            $this->merge([
                'started_at' => $this->input('started_at', $entry->started_at?->toISOString()),
                'ended_at' => $this->input('ended_at', $entry->ended_at?->toISOString()),
            ]);
        }
    }

    public function rules(): array
    {
        $creating = $this->isMethod('post');
        $required = $creating ? ['required'] : ['sometimes'];

        return [
            'project_id' => [...$required, 'integer'],
            'task_id' => ['nullable', 'integer'],
            'started_at' => [...$required, 'date'],
            'ended_at' => [...$required, 'date', 'after:started_at'],
            'billable' => ['sometimes', 'boolean'],
            'note' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            // One manual entry covers at most one day; longer spans
            // are data-entry mistakes, not work blocks.
            $started = $this->date('started_at');
            $ended = $this->date('ended_at');
            if ($started && $ended && $started->diffInMinutes($ended) > 1440) {
                $validator->errors()->add('ended_at', 'A time entry may cover at most 24 hours.');
            }

            $projectId = $this->input('project_id')
                ?? $this->route('timeEntry')?->project_id;

            if ($this->filled('project_id')) {
                // Unscoped lookup only to tell "missing" apart from
                // "belongs to another agency" (cross-tenant guard).
                $project = Project::withoutGlobalScopes()->find($this->input('project_id'));
                if (! $project) {
                    $validator->errors()->add('project_id', 'Project not found.');
                } elseif ($project->agency_id !== Tenant::id()) {
                    throw new ApiException('CROSS_TENANT_REFERENCE', 422, ['field' => 'project_id']);
                }
            }

            if ($this->filled('task_id')) {
                // Same cross-tenant guard as project_id above.
                $task = Task::withoutGlobalScopes()->find($this->input('task_id'));
                if (! $task) {
                    $validator->errors()->add('task_id', 'Task not found.');
                } elseif ($task->agency_id !== Tenant::id()
                    || ($projectId !== null && $task->project_id !== (int) $projectId)) {
                    throw new ApiException('CROSS_TENANT_REFERENCE', 422, ['field' => 'task_id']);
                }
            }
        });
    }
}
