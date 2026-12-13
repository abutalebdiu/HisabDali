<?php

namespace Tests\Feature\Fixtures;

use App\Http\Requests\FormRequest;
use App\Support\FieldRules;

/**
 * A sample form used only by the tests. It shows the pattern every real
 * HisabDali form follows: list the fields by kind, then build the rules
 * from FieldRules.
 */
class SampleSaleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['discount', 'lines.*.qty', 'lines.*.rate'];
    }

    protected function mobileFields(): array
    {
        return ['mobile'];
    }

    protected function textFields(): array
    {
        return ['customer_name', 'note'];
    }

    public function rules(): array
    {
        return [
            'customer_name' => ['required', ...FieldRules::personName()],
            'mobile' => ['nullable', ...FieldRules::mobile()],
            'sold_on' => ['required', ...FieldRules::businessDate()],
            'discount' => ['nullable', ...FieldRules::moneyOrZero()],
            'note' => ['nullable', ...FieldRules::longText()],
            'lines' => ['required', 'array', 'min:1', 'max:200'],
            'lines.*.qty' => ['required', ...FieldRules::quantity()],
            'lines.*.rate' => ['required', ...FieldRules::money()],
        ];
    }
}
