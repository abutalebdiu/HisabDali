<?php

namespace App\Modules\Hr\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Hr\Support\HrSettings;

/** M79 Why: seeing a whole NID number, opening a closed month. Added by hand (batch 18). */
class HrReasonRequest extends FormRequest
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
        [$min, $max] = (array) HrSettings::get('reason');

        return ['reason' => ['required', 'string', 'min:'.$min, 'max:'.$max]];
    }

    public function attributes(): array
    {
        return ['reason' => __('hr.fields.reason')];
    }
}
