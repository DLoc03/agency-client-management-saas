<?php

namespace App\Http\Requests\Settings;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The agency's single bank-transfer QR image (docs/
 * WORKSPACE_SETTINGS_CONTRACT.md D5): image files only (png/jpg/
 * webp), at most 5 MB. Anything else is a plain 422
 * VALIDATION_FAILED through the shared error shape.
 */
class UploadPaymentQrRequest extends FormRequest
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
