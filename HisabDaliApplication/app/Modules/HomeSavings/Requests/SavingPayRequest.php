<?php

namespace App\Modules\HomeSavings\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Ledger\Support\Money;
use App\Support\FieldRules;

/** M52.03 Money put into a saving. Added by hand (batch 32). */
class SavingPayRequest extends FormRequest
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
        return ['words'];
    }

    public function rules(): array
    {
        return [
            'amount' => ['required', ...FieldRules::money()],
            'day' => ['required', ...FieldRules::businessDate()],
            'account_id' => ['required', 'uuid'],
            'for_day' => ['nullable', 'date_format:Y-m-d'],
            'words' => ['nullable', ...FieldRules::shortText(300)],
            'form_key' => ['required', 'uuid'],
        ];
    }

    public function attributes(): array
    {
        return (array) __('home_savings.fields');
    }

    /** @return array<string, mixed> */
    public function values(): array
    {
        $v = $this->validated();

        return $v + ['amount_paisa' => Money::toPaisa((string) $v['amount'])];
    }
}
