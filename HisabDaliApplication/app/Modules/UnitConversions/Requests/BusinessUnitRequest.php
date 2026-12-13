<?php

namespace App\Modules\UnitConversions\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\UnitConversions\Support\ConversionRules;
use App\Support\Access\CurrentBusiness;
use App\Support\FieldRules;
use Illuminate\Validation\Validator;

/**
 * M04.03: the owner sets one unit's value for the business ("১ মণ = ? কেজি").
 * Same checks as the admin form: up to 6 decimals, the unit's allowed
 * range, and a "from" date later than the newest business value.
 */
class BusinessUnitRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['factor'];
    }

    protected function mobileFields(): array
    {
        return [];
    }

    protected function textFields(): array
    {
        return [];
    }

    public function rules(): array
    {
        return [
            'factor' => ['required', ...ConversionRules::factor()],
            'valid_from' => ['required', ...FieldRules::planDate()],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                ConversionRules::check($validator, $this->route('unit'), $this->input('factor'), $this->input('valid_from'), [
                    'scope' => 'business',
                    'business_id' => CurrentBusiness::id(),
                ]);
            },
        ];
    }

    public function attributes(): array
    {
        return [
            'factor' => __('unit_conversions.fields.factor'),
            'valid_from' => __('unit_conversions.fields.valid_from'),
        ];
    }
}
