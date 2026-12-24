<?php

namespace App\Modules\HomeSavings\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\HomeSavings\Support\Savings;
use App\Modules\Ledger\Support\Money;
use App\Support\FieldRules;

/** M52.03 Money out of a saving, as the paper of the bank says. Added by hand (batch 32). */
class SavingBackRequest extends FormRequest
{
    private const SUMS = ['principal', 'profit', 'tax', 'charge', 'got'];

    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return self::SUMS;
    }

    protected function textFields(): array
    {
        return ['words'];
    }

    public function rules(): array
    {
        $way = $this->input('way');

        return [
            'way' => ['required', ...FieldRules::oneOf(Savings::WAYS)],
            'principal' => $way === 'part' ? ['required', ...FieldRules::money()] : ['exclude'],
            'profit' => ['nullable', ...FieldRules::moneyOrZero()],
            'tax' => ['nullable', ...FieldRules::moneyOrZero()],
            'charge' => ['nullable', ...FieldRules::moneyOrZero()],
            'got' => [$way === 'renew' ? 'nullable' : 'required', ...FieldRules::moneyOrZero()],
            'until_on' => $way === 'renew' ? ['required', ...FieldRules::planDate(), 'before_or_equal:2099-12-31'] : ['exclude'],
            'day' => ['required', ...FieldRules::businessDate()],
            'account_id' => ['nullable', 'uuid'],
            'words' => ['nullable', ...FieldRules::shortText(300)],
            'form_key' => ['required', 'uuid'],
        ];
    }

    public function attributes(): array
    {
        return ['account_id' => __('home_savings.fields.into'), 'until_on' => __('home_savings.renew_until')] + (array) __('home_savings.fields');
    }

    /** @return array<string, mixed> */
    public function values(): array
    {
        $v = $this->validated();

        foreach (self::SUMS as $key) {
            $v[$key.'_paisa'] = blank($v[$key] ?? null) ? null : Money::toPaisa((string) $v[$key]);
        }

        return $v;
    }
}
