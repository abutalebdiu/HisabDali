<?php

namespace App\Modules\ConCosts\Requests;

use App\Http\Requests\FormRequest;
use App\Support\FieldRules;

/** M45.02 Why a cost is taken back. Added by hand (batch 28). */
class UndoCostRequest extends FormRequest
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
        return ['reason' => ['required', ...FieldRules::shortText(200), 'min:5']];
    }

    public function attributes(): array
    {
        return ['reason' => __('con_costs.fields.reason')];
    }
}
