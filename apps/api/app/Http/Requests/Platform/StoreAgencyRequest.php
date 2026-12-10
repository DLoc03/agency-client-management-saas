<?php

namespace App\Http\Requests\Platform;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/**
 * Create agency + first Owner (BE-022, DEC-040;
 * docs/PLATFORM_CONTRACT.md). Slug and the Owner's email are globally
 * unique; violations go
 * through the standard validation path (422 VALIDATION_FAILED) before
 * any row is written, so a rejected request can never leave a partial
 * agency behind.
 */
class StoreAgencyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'slug' => ['required', 'string', 'max:255', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', Rule::unique('agencies', 'slug')],
            'base_currency' => ['required', 'string', 'size:3'],
            'timezone' => ['required', 'string', Rule::in(\DateTimeZone::listIdentifiers())],
            'owner' => ['required', 'array'],
            'owner.name' => ['required', 'string', 'max:255'],
            'owner.email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')],
            'owner.password' => ['required', 'string', Password::min(8)],
        ];
    }
}
