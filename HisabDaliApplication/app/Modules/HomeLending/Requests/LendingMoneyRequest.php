<?php

namespace App\Modules\HomeLending\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Ledger\Support\Money;
use App\Support\FieldRules;

/** M52.04 Money that came back or was given back, or that need not come back any more. Added by hand (batch 32). */
class LendingMoneyRequest extends FormRequest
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
        $letOff = $this->routeIs('panel.home_lending.let_off');

        return [
            // Empty = all that is left.
            'amount' => ['nullable', ...FieldRules::money()],
            'day' => ['required', ...FieldRules::businessDate()],
            'account_id' => $letOff ? ['exclude'] : ['required', 'uuid'],
            'sure' => $letOff ? ['nullable', 'boolean'] : ['exclude'],
            'words' => ['nullable', ...FieldRules::shortText(300)],
            'form_key' => ['required', 'uuid'],
        ];
    }

    public function attributes(): array
    {
        return (array) __('home_lending.fields');
    }

    /** @return array<string, mixed> */
    public function values(): array
    {
        $v = $this->validated();

        return ['amount_paisa' => blank($v['amount'] ?? null) ? null : Money::toPaisa((string) $v['amount']), 'sure' => $this->boolean('sure')] + $v;
    }
}
