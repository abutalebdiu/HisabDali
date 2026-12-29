<?php

namespace App\Modules\VetVaccines\Requests;

use App\Http\Requests\FormRequest;
use App\Support\BanglaInput;
use App\Support\FieldRules;

/** M78.03 A common sale of vaccines that were given out of the goods. Added by hand (batch 45). */
class SellVaccineRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['amount'];
    }

    protected function textFields(): array
    {
        return ['override_reason'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        // Only the rows he ticked; Bangla digits in their numbers too.
        $rows = array_filter((array) $this->input('rows'), fn ($r) => is_array($r) && ! empty($r['on']));
        $this->merge(['rows' => array_map(fn (array $r) => ['qty' => BanglaInput::number($r['qty'] ?? null), 'rate' => BanglaInput::number($r['rate'] ?? null)], $rows)]);
        is_string($this->input('day')) && $this->merge(['day' => trim((string) BanglaInput::digits($this->input('day')))]);
    }

    public function rules(): array
    {
        return [
            'rows' => ['required', 'array', 'min:1', 'max:50'], 'rows.*.qty' => ['required', ...FieldRules::quantity()], 'rows.*.rate' => ['nullable', ...FieldRules::moneyOrZero()],
            'day' => ['required', ...FieldRules::businessDate()], 'pay' => ['required', ...FieldRules::oneOf(['now', 'part', 'due'])], 'amount' => ['nullable', 'required_if:pay,part', ...FieldRules::money()], 'account_id' => ['nullable', 'uuid'], 'override_reason' => ['nullable', ...FieldRules::shortText(200)],
        ];
    }

    public function messages(): array
    {
        return ['rows.required' => __('vet_vaccines.errors.rows')];
    }

    public function attributes(): array
    {
        return ['rows.*.qty' => __('vet_vaccines.sell.qty'), 'rows.*.rate' => __('vet_vaccines.sell.rate'), 'day' => __('vet_vaccines.sell.day'), 'amount' => __('vet_vaccines.sell.amount'), 'pay' => __('vet_vaccines.sell.pay'), 'override_reason' => __('vet_visits.fields.override_reason')];
    }
}
