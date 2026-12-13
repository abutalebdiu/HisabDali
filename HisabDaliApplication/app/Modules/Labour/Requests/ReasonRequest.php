<?php

namespace App\Modules\Labour\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Labour\Support\LabourSettings;
use App\Support\FieldRules;

/**
 * A reason for cancelling an attendance row or reversing a wage payment
 * (SRS M07.02 field reason: 10–250 characters; BR-POST-04).
 */
class ReasonRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function textFields(): array
    {
        return ['reason'];
    }

    public function rules(): array
    {
        [$min, $max] = LabourSettings::range('reason');

        return [
            'reason' => ['required', ...FieldRules::shortText($max), 'min:'.$min],
        ];
    }

    public function attributes(): array
    {
        return ['reason' => __('attendance.fields.reason')];
    }
}
