<?php

namespace App\Modules\MfsCommissions\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Ledger\Support\Money;
use App\Modules\MfsCommissions\Models\MfsFloatRule;
use App\Modules\MfsCommissions\Support\CommissionSettings;
use App\Support\FieldRules;

/** M65.03 The forms beside the rates: commission that came later, and how the commission of a company comes. No field for words. Added by hand (batch 39). */
class MfsCommissionRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Who may do this is checked on the route (permission middleware).
        return true;
    }

    protected function numericFields(): array
    {
        return ['amount', 'from_on', 'to_on', 'came_on'];
    }

    public function rules(): array
    {
        if ($this->routeIs('panel.mfs_commission_rates.rule')) {
            return ['way' => ['required', ...FieldRules::oneOf(MfsFloatRule::WAYS)], 'sells_recharge' => ['nullable', 'boolean']];
        }

        return [
            'float_id' => ['required', 'uuid'],
            'account_id' => ['nullable', 'uuid'],
            'amount' => ['required', ...FieldRules::money(), 'max:'.CommissionSettings::get('sum_max')],
            'from_on' => ['required', ...FieldRules::businessDate()],
            'to_on' => ['required', ...FieldRules::businessDate(), 'after_or_equal:from_on'],
            'came_on' => ['required', ...FieldRules::businessDate(), 'after_or_equal:to_on'],
            'again' => ['nullable', 'boolean'],
            'form_key' => ['required', 'uuid'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['to_on.after_or_equal' => (string) __('mfs_commissions.errors.days'), 'came_on.after_or_equal' => (string) __('mfs_commissions.errors.days')];
    }

    /** As Received::write() takes it. @return array<string, mixed> */
    public function values(): array
    {
        $v = $this->validated();

        return ['float_id' => strtolower($v['float_id']), 'account_id' => blank($v['account_id'] ?? null) ? null : strtolower($v['account_id']), 'amount_paisa' => Money::toPaisa((string) $v['amount']), 'from_on' => $v['from_on'], 'to_on' => $v['to_on'], 'came_on' => $v['came_on'], 'key' => strtolower($v['form_key']), 'again' => $this->boolean('again')];
    }

    public function attributes(): array
    {
        return (array) __('mfs_commissions.fields');
    }
}
