<?php

namespace App\Modules\ServicePlans\Requests;

use App\Http\Requests\FormRequest;
use App\Support\FieldRules;

/** M81.16 How much goes back after an early end; 0 is an answer too. Added by hand (batch 48). */
class ContractBackRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['back'];
    }

    public function rules(): array
    {
        return ['back' => ['required', ...FieldRules::moneyOrZero()]];
    }

    public function attributes(): array
    {
        return (array) __('service_contracts.fields');
    }
}
