<?php

namespace App\Modules\MfsRecharges\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Ledger\Support\Money;
use App\Modules\MfsCommissions\Support\CommissionSettings;
use App\Support\FieldRules;

/** M65.04 Recharge sold (one, or the total of a day) and balance bought. No field for a customer, his number or any words. Added by hand (batch 39). */
class MfsRechargeRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Who may do this is checked on the route (permission middleware).
        return true;
    }

    protected function numericFields(): array
    {
        return ['amount', 'chip', 'taken', 'n', 'day', 'paid', 'got'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();

        // A sum that was typed comes before a button that is still pressed.
        if (blank($this->input('amount')) && is_scalar($this->input('chip'))) {
            $this->merge(['amount' => (string) $this->input('chip')]);
        }
    }

    public function rules(): array
    {
        $sum = ['required', ...FieldRules::money(), 'max:'.CommissionSettings::get('load_max')];

        if ($this->routeIs('panel.mfs_recharges.loads.store')) {
            return ['float_id' => ['required', 'uuid'], 'account_id' => ['required', 'uuid'], 'paid' => $sum, 'got' => $sum, 'day' => ['required', ...FieldRules::businessDate()], 'form_key' => ['required', 'uuid']];
        }

        return [
            'float_id' => ['required', 'uuid'],
            // How much at most, and that it is whole taka, says the writer (Entries).
            'amount' => ['required', ...FieldRules::money()],
            'taken' => ['nullable', ...FieldRules::money()],
            'n' => [$this->boolean('total') ? 'required' : 'nullable', ...FieldRules::count(1, 1000000)],
            'day' => ['nullable', ...FieldRules::businessDate()],
            'total' => ['nullable', 'boolean'],
            'form_key' => ['required', 'uuid'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['float_id.required' => (string) __('mfs_recharges.errors.company')];
    }

    public function attributes(): array
    {
        return (array) __('mfs_recharges.fields');
    }

    /** As Entries::write() takes them. @return array{key: string, day: ?string, taken: ?int} */
    public function options(): array
    {
        $v = $this->validated();

        return ['key' => strtolower($v['form_key']), 'day' => $v['day'] ?? null, 'taken' => blank($v['taken'] ?? null) ? null : Money::toPaisa((string) $v['taken'])];
    }

    /** As Loads::write() takes it. @return array<string, mixed> */
    public function bought(): array
    {
        $v = $this->validated();

        return ['float_id' => strtolower($v['float_id']), 'account_id' => strtolower($v['account_id']), 'paid_paisa' => Money::toPaisa((string) $v['paid']), 'got_paisa' => Money::toPaisa((string) $v['got']), 'day' => $v['day'], 'key' => strtolower($v['form_key'])];
    }
}
