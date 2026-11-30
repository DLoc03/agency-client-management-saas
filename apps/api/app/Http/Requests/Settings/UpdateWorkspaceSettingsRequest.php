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

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'base_currency' => ['required', 'string', 'size:3', 'regex:/^[A-Z]{3}$/'],
            'timezone' => ['required', 'string', Rule::in(timezone_identifiers_list())],
        ];
    }
}
