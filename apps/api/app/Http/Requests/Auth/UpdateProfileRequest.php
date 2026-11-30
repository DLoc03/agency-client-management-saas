<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            // Supported locales follow the SetApiLocale source of
            // truth (DEC-006): `en` + `vi`, same as every other
            // locale field in the codebase. BE-018 (DEC-035, D8):
            // `sometimes` replaces the BE-013 `required` so a PATCH
            // may carry any subset of the profile fields; the
            // locale-only request FE-025 already sends keeps working.
            'locale' => ['sometimes', 'string', Rule::in(['en', 'vi'])],
            // BE-018 (DEC-035, D8): the remaining rules mirror the
            // directory update an admin performs on a member
            // (UpdateDirectoryUserRequest). `name` lands on the
            // identity; `job_title` / `phone` land on the membership
            // the caller's token is bound to (staff surface only —
            // the Portal controller accepts but never applies them).
            // An empty string arrives as null (framework middleware)
            // and clears the value, like the member detail form.
            'name' => ['sometimes', 'string', 'max:255'],
            'job_title' => ['sometimes', 'nullable', 'string', 'max:255'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:50'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            // D8: a PATCH carrying none of the profile fields is a
            // client error (422 VALIDATION_FAILED), never a silent
            // no-op success.
            if (! $this->hasAny(['locale', 'name', 'job_title', 'phone'])) {
                $validator->errors()->add('profile', 'At least one profile field must be provided.');
            }
        });
    }
}
