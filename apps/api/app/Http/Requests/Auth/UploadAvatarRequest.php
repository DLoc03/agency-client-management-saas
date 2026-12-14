<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The identity's profile picture (FE-052): image files only
 * (png/jpg/webp), at most 5 MB — the same limits as the agency
 * logo upload (BE-021). Anything else is a plain 422
 * VALIDATION_FAILED through the shared error shape.
 */
class UploadAvatarRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // ability middleware guards the route
    }

    public function rules(): array
    {
        return [
            'file' => ['required', 'file', 'mimes:png,jpg,jpeg,webp', 'max:5120'],
        ];
    }
}
