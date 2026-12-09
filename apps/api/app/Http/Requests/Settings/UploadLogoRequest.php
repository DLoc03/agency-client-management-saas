<?php

namespace App\Http\Requests\Settings;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The agency's single branding logo image (BE-021, DEC-039): image
 * files only (png/jpg/webp), at most 5 MB — the same limits as the
 * payment QR upload (BE-017). Anything else is a plain 422
 * VALIDATION_FAILED through the shared error shape.
 */
class UploadLogoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // permission middleware guards the route
    }

    public function rules(): array
    {
        return [
            'file' => ['required', 'file', 'mimes:png,jpg,jpeg,webp', 'max:5120'],
        ];
    }
}
