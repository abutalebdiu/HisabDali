<?php

namespace App\Modules\FlatCosts\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\FlatCosts\Support\FlatAsks;
use App\Modules\Flats\Support\FlatSettings;
use App\Modules\Ledger\Support\Money;
use App\Support\FieldRules;

/** M50.04 Money for a big repair from the flats. Added by hand (batch 31). */
class FlatAskRequest extends FormRequest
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
        return ['title'];
    }

    public function rules(): array
    {
        return [
            'form_key' => ['required', 'uuid'], 'yes' => ['nullable', 'boolean'],
            'title' => ['required', ...FieldRules::shortText(100), 'min:3'],
            'amount' => ['required', ...FieldRules::money()],
            'way' => ['required', ...FieldRules::oneOf(FlatAsks::WAYS)],
            'day' => ['required', 'date_format:Y-m-d', 'after_or_equal:2020-01-01', 'before_or_equal:'.now('Asia/Dhaka')->addYear()->toDateString()],
            'fund_id' => ['nullable', 'uuid'], 'work_id' => ['nullable', 'uuid'],
            'leave_out' => ['nullable', 'array', 'max:'.FlatSettings::get('flats_max')], 'leave_out.*' => ['uuid'],
        ];
    }

    public function attributes(): array
    {
        return (array) __('flat_costs.fields');
    }

    /** @return array<string, mixed> */
    public function details(): array
    {
        $v = $this->validated();

        return array_diff_key($v, ['amount' => 1, 'yes' => 1]) + ['paisa' => Money::toPaisa((string) $v['amount'])];
    }
}
