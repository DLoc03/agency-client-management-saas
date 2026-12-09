<?php

namespace App\Http\Requests\Settings;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * General workspace settings (docs/WORKSPACE_SETTINGS_CONTRACT.md
 * D1–D4): the agency's display name, base currency and timezone.
 * The slug is deliberately absent — it is immutable after creation
 * (D2). Currency stays format-validated only (a 3-letter uppercase
 * ISO code); the curated dropdown list is a frontend concern (D6).
 */
class UpdateWorkspaceSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // permission middleware guards the route
    }

    /**
     * BE-021: an empty brand colour means "clear back to the Portal
     * default" — normalize it to null before validation so the hex
     * rule below only ever sees a real value or nothing.
     */
    protected function prepareForValidation(): void
    {
        if ($this->input('brand_color') === '') {
            $this->merge(['brand_color' => null]);
        }
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'base_currency' => ['required', 'string', 'size:3', 'regex:/^[A-Z]{3}$/'],
            'timezone' => ['required', 'string', Rule::in(timezone_identifiers_list())],
            // Portal brand colour (BE-021, DEC-039): optional; when
            // present it must be a #RRGGBB hex, null clears it.
            'brand_color' => ['sometimes', 'nullable', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
        ];
    }
}
