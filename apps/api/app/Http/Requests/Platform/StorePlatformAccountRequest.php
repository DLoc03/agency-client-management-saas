<?php

namespace App\Http\Requests\Platform;

use App\Models\PlatformUser;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/**
 * Create a Platform Console account from the console (BE-027, SA-4,
 * DEC-040 D7 flipped): Super Admin only via the route permission,
 * validated exactly like the `platform:create` Artisan bootstrap —
 * unique email, password of at least 8 characters, one of the
 * three realm roles. Artisan stays the bootstrap/recovery path.
 */
class StorePlatformAccountRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('platform_users', 'email')],
            'password' => ['required', 'string', Password::min(8)],
            'role' => ['required', Rule::in(PlatformUser::ROLES)],
        ];
    }
}
