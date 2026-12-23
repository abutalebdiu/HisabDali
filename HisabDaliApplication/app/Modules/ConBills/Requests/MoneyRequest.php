<?php

namespace App\Modules\ConBills\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\ConBills\Support\ClientMoney;
use App\Modules\Ledger\Support\Money;
use App\Support\FieldRules;

/** M45.05 Money of a client: for a bill, ahead of the work, retention or security coming back; with what the client took off and the numbers of the papers. Added by hand (batch 28). */
class MoneyRequest extends FormRequest
{
    private const SUMS = ['cash', 'vat', 'tax', 'retention', 'other'];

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
        return ['other_words', 'note', 'vat_no', 'tax_no'];
    }

    public function rules(): array
    {
        return [
            'form_key' => ['required', 'uuid'], 'kind' => ['required', ...FieldRules::oneOf(array_keys(ClientMoney::PARTS))], 'day' => ['required', ...FieldRules::businessDate()],
            'bill_id' => ['nullable', 'uuid'], 'security_id' => ['nullable', 'uuid', 'required_if:kind,security'], 'account_id' => ['nullable', 'uuid'],
            'other_words' => ['nullable', ...FieldRules::shortText(150)], 'note' => ['nullable', ...FieldRules::shortText(150)],
        ] + array_fill_keys(self::SUMS, ['nullable', ...FieldRules::moneyOrZero()])
          + ['vat_no' => ['nullable', ...FieldRules::shortText(80)], 'tax_no' => ['nullable', ...FieldRules::shortText(80)], 'vat_on' => ['nullable', ...FieldRules::businessDate()], 'tax_on' => ['nullable', ...FieldRules::businessDate()], 'vat_got' => ['nullable', 'boolean'], 'tax_got' => ['nullable', 'boolean']];
    }

    public function attributes(): array
    {
        return collect(['day', 'bill_id', 'security_id', 'account_id', 'other_words', 'note', ...self::SUMS, 'vat_no', 'tax_no', 'vat_on', 'tax_on'])->mapWithKeys(fn (string $f) => [$f => __('con_bills.fields.'.$f)])->all();
    }

    /** As ClientMoney::receive() wants it. @return array<string, mixed> */
    public function details(): array
    {
        $sums = collect(self::SUMS)->mapWithKeys(fn (string $f) => [$f => blank($this->validated($f)) ? 0 : Money::toPaisa((string) $this->validated($f))])->all();
        $paper = fn (string $of) => ['no' => $this->validated($of.'_no'), 'on' => $this->validated($of.'_on'), 'got' => $this->boolean($of.'_got')];

        return $sums + ['papers' => ['vat' => $paper('vat'), 'tax' => $paper('tax')]] + $this->safe()->only(['form_key', 'kind', 'day', 'bill_id', 'security_id', 'account_id', 'other_words', 'note']);
    }
}
