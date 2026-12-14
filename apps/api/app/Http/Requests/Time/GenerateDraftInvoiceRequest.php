<?php

namespace App\Http\Requests\Time;

use Illuminate\Foundation\Http\FormRequest;

/**
 * BE-031 (DEC-041 RC-4): generate a draft invoice from selected
 * unbilled billable time entries and pass-through expenses of one
 * project. Omitting an id list means "everything eligible"; an
 * explicitly empty list selects nothing from that side. Optional
 * invoice fields mirror the Finance store request.
 */
class GenerateDraftInvoiceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'time_entry_ids' => ['sometimes', 'array'],
            'time_entry_ids.*' => ['integer', 'distinct'],
            'expense_ids' => ['sometimes', 'array'],
            'expense_ids.*' => ['integer', 'distinct'],
            'issue_date' => ['sometimes', 'nullable', 'date'],
            'due_date' => ['sometimes', 'nullable', 'date'],
            'tax_rate' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:100'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ];
    }
}
