<?php

namespace App\Modules\AdminBusinesses\Requests;

use App\Http\Requests\FormRequest;
use App\Support\FieldRules;

/**
 * M24.02 Suspend and restore a business (PG-D05): a reason of 10 to 250
 * characters (SRS M24.02 field "reason", FR-M24.02-10). Written by hand:
 * admins never add or edit a business, so the generated BusinessRequest
 * for add / edit forms is not used.
 */
class BusinessActionRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Who may do this is checked on the route (permission middleware).
        return true;
    }

    protected function textFields(): array
    {
        return ['reason'];
    }

    public function rules(): array
    {
        return [
            'reason' => ['required', 'min:'.config('hisabdali.admin_businesses.reason_min', 10), ...FieldRules::shortText(config('hisabdali.admin_businesses.reason_max', 250))],
        ];
    }

    public function attributes(): array
    {
        return ['reason' => __('businesses.reason')];
    }
}
