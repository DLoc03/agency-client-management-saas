<?php

namespace App\Http\Requests\Time;

use App\Models\ProjectExpense;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Project expense create/update (BE-030, DEC-041 RC-3). The receipt
 * follows the Portal file limits (config/portal.php): size cap plus
 * an extension allowlist checked against the real uploaded file.
 * Updates may arrive as multipart POST with _method=PATCH so a
 * replacement receipt can ride along.
 */
class ProjectExpenseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // permission middleware guards the route
    }

    public function rules(): array
    {
        $required = $this->isMethod('post') && ! $this->route('expenseId')
            ? 'required'
            : 'sometimes';

        return [
            'kind' => [$required, Rule::in(ProjectExpense::KINDS)],
            'category' => [$required, Rule::in(ProjectExpense::CATEGORIES)],
            'description' => [$required, 'string', 'max:500'],
            'amount' => [$required, 'numeric', 'min:0'],
            'currency' => [$required, 'string', 'size:3', 'alpha'],
            // Hand-entered conversion into the agency base currency;
            // defaults to amount when omitted (same-currency expense).
            'converted_amount' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'markup_percent' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:1000'],
            'spent_on' => [$required, 'date'],
            'receipt' => ['sometimes', 'nullable', 'file', 'max:'.config('portal.files.max_size_kb')],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            $file = $this->file('receipt');
            if (! $file) {
                return;
            }

            $extension = $file->extension();
            if ($extension === null || ! in_array($extension, config('portal.files.extensions', []), true)) {
                $validator->errors()->add('receipt', 'This file type is not allowed.');
            }
        });
    }
}
