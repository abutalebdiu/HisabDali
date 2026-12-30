<?php

namespace App\Modules\GarageMechanics\Requests;

use App\Http\Requests\FormRequest;
use App\Support\FieldRules;

/** M84.04 From which day the commission that was only counted goes into the books. Added by hand (batch 47). */
class ToBooksRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['from'];
    }

    public function rules(): array
    {
        return ['from' => ['required', ...FieldRules::businessDate()]];
    }

    public function attributes(): array
    {
        return ['from' => __('garage_commission.fields.from')];
    }
}
