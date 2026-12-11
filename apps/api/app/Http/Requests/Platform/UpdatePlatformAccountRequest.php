<?php

namespace App\Http\Requests\Platform;

use App\Models\PlatformUser;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Edit a Platform Console account (BE-027, SA-4): name and role
 * only, any subset. The email is the account's identity and the
 * password is never set for somebody else in this slice — account
 * holders change their own password, Artisan is the recovery path.
 */
class UpdatePlatformAccountRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'string', 'max:255'],
            'role' => ['sometimes', Rule::in(PlatformUser::ROLES)],
        ];
    }
}
