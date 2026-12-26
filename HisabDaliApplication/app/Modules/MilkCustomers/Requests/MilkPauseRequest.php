<?php

namespace App\Modules\MilkCustomers\Requests;

use App\Http\Requests\FormRequest;
use App\Support\FieldRules;

/** M58.05 "No milk these days": the first and the last day without. Added by hand (batch 36). */
class MilkPauseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['pause_from' => ['required', ...FieldRules::planDate()], 'pause_to' => ['required', ...FieldRules::planDate(), 'after_or_equal:pause_from']];
    }

    public function messages(): array
    {
        return ['pause_to.after_or_equal' => __('milk_customers.errors.pause_days')];
    }

    public function attributes(): array
    {
        return array_map(strval(...), (array) __('milk_customers.fields'));
    }
}
