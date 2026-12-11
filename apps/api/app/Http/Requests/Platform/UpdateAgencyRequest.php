<?php

namespace App\Http\Requests\Platform;

use App\Models\Agency;
use App\Support\Tenant;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Edit an agency's basic information from the Platform Console
 * (BE-024, SA-2, DEC-040 D6; docs/PLATFORM_CONTRACT.md §5.2).
 *
 * Only `name`, `base_currency` and `timezone` may change, validated
 * exactly like Workspace Settings (UpdateWorkspaceSettingsRequest):
 * currency is a 3-letter uppercase ISO code, timezone must be an
 * IANA identifier. The slug is immutable — sending a different slug
 * is a 422 validation error, never a silent rename; sending the
 * current slug back (a form resubmitting what it loaded) is fine.
 * Brand colour / logo are the agency's own assets (BE-021) and are
 * not editable from the console in this slice; unknown fields are
 * ignored by validation and never applied.
 */
class UpdateAgencyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // permission middleware guards the route
    }

    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'string', 'max:255'],
            'base_currency' => ['sometimes', 'string', 'size:3', 'regex:/^[A-Z]{3}$/'],
            'timezone' => ['sometimes', 'string', Rule::in(timezone_identifiers_list())],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            if (! $this->has('slug')) {
                return;
            }

            // Bypass reason: the console addresses agencies by id
            // across the whole platform; agencies are the tenant
            // root and are not themselves tenant-scoped. A missing
            // agency stays the controller's 404, so only a real
            // slug mismatch is reported here.
            $agency = Tenant::bypass(fn () => Agency::find($this->route('agencyId')));

            if ($agency && $this->input('slug') !== $agency->slug) {
                $validator->errors()->add('slug', __('api.AGENCY_SLUG_IMMUTABLE'));
            }
        });
    }
}
