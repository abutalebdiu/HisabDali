<?php

namespace App\Modules\ConBills\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Ledger\Support\Money;
use App\Modules\Vouchers\Support\VoucherSettings;
use App\Support\FieldRules;

/**
 * M45.05 The small forms: give a bill to the client, pass it, take something
 * back, a guarantee that ended, money that will not come back, the paper of
 * a deduction, settling deductions. The last word of the route says which.
 * Added by hand (batch 28).
 */
class StepRequest extends FormRequest
{
    private const SUMS = ['upto', 'this', 'retention', 'advance', 'other', 'amount'];

    private const BOXES = [
        'send' => ['sent_on'],
        'certify' => ['day', 'upto', 'this', 'retention', 'advance', 'other', 'other_words', 'over_ok'],
        'cancel' => ['why'],
        'reverse' => ['why'],
        'close' => ['day', 'words'],
        'lose' => ['kind', 'security_id', 'amount', 'day', 'why', 'form_key'],
        'give_back' => ['amount', 'day', 'account_id', 'words', 'form_key'],
        'paper' => ['no', 'on', 'got'],
        'settle' => ['ids', 'ids.*', 'to', 'kind', 'day', 'words', 'form_key'],
    ];

    public function authorize(): bool
    {
        return true;
    }

    public function step(): string
    {
        return (string) last(explode('.', (string) $this->route()?->getName()));
    }

    protected function numericFields(): array
    {
        return self::SUMS;
    }

    protected function textFields(): array
    {
        return ['why', 'words', 'other_words', 'no'];
    }

    public function rules(): array
    {
        [$min, $max] = VoucherSettings::range('reason');
        $sum = ['nullable', ...FieldRules::moneyOrZero()];
        $all = [
            'sent_on' => ['required', ...FieldRules::businessDate()], 'day' => ['required', ...FieldRules::businessDate()], 'upto' => ['nullable', ...FieldRules::money()], 'this' => ['nullable', ...FieldRules::money()], 'retention' => $sum, 'advance' => $sum, 'other' => $sum,
            'other_words' => ['nullable', ...FieldRules::shortText(150)], 'over_ok' => ['nullable', 'boolean'], 'why' => ['required', 'string', 'min:'.$min, 'max:'.min($max, 200)], 'words' => ['nullable', ...FieldRules::shortText(150)],
            'kind' => ['required', ...FieldRules::oneOf($this->step() === 'settle' ? ['vat', 'tax'] : ['retention', 'security'])], 'security_id' => ['nullable', 'uuid', 'required_if:kind,security'], 'amount' => ['required', ...FieldRules::money()], 'form_key' => ['required', 'uuid'], 'account_id' => ['required', 'uuid'],
            'no' => ['nullable', ...FieldRules::shortText(80)], 'on' => ['nullable', ...FieldRules::businessDate()], 'got' => ['nullable', 'boolean'],
            'ids' => ['required', 'array', 'min:1', 'max:200'], 'ids.*' => ['uuid'], 'to' => ['required', ...FieldRules::oneOf(['cost', 'owner'])],
        ];

        return array_intersect_key($all, array_flip(self::BOXES[$this->step()] ?? []));
    }

    public function attributes(): array
    {
        return collect(['sent_on', 'day', 'upto', 'this', 'retention', 'advance', 'other', 'other_words', 'why', 'words', 'amount', 'account_id', 'no', 'on', 'ids', 'to'])->mapWithKeys(fn (string $f) => [$f => __('con_bills.fields.'.$f)])->all();
    }

    /** Null when the box was left empty. */
    public function sum(string $box): ?int
    {
        return blank($this->validated($box)) ? null : Money::toPaisa((string) $this->validated($box));
    }
}
