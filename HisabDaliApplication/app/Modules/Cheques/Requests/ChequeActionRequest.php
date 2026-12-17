<?php

namespace App\Modules\Cheques\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Cheques\Support\ChequeSettings;
use App\Support\BanglaInput;
use App\Support\FieldRules;

/**
 * M13.15 One step on a cheque: deposit, clear, bounce, return or cancel.
 * The date (Bangla digits accepted), the bank account for deposit/clear,
 * the reason (required to bounce and cancel), a note, and the optional
 * bank charge on a bounce. Which step is the route's {action}. Written by
 * hand (batch 9).
 */
class ChequeActionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['charge'];
    }

    protected function textFields(): array
    {
        return ['reason'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();

        $date = $this->input('on_date');
        if (is_string($date)) {
            $this->merge(['on_date' => trim((string) BanglaInput::digits($date))]);
        }
    }

    public function rules(): array
    {
        [$min, $max] = ChequeSettings::range('reason');
        $action = (string) $this->route('action');
        $needsReason = in_array($action, ['bounce', 'cancel'], true);

        return [
            'on_date' => ['required', ...FieldRules::businessDate()],
            'money_account_id' => ['nullable', 'uuid'],
            'reason' => [$needsReason ? 'required' : 'nullable', 'string', "min:{$min}", "max:{$max}"],
            'charge' => ['nullable', ...FieldRules::moneyOrZero()],
        ];
    }

    public function attributes(): array
    {
        return [
            'on_date' => __('cheques.action_form.on_date'),
            'money_account_id' => __('cheques.fields.money_account_id'),
            'reason' => __('cheques.action_form.reason'),
            'charge' => __('cheques.action_form.charge'),
        ];
    }
}
