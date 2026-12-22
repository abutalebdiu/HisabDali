<?php

namespace App\Modules\OrderReturns\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\Stock\Support\Num;
use App\Support\FieldRules;

/** M17.04 The goods are back: where the money given back came out of, and what is spoiled, by order line. Added by hand (batch 13). */
class ReturnReceiveRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['spoiled.*'];
    }

    public function rules(): array
    {
        return [
            // Needed only when money goes back; OrderReturns::receive says so then.
            'account_id' => ['nullable', ...FieldRules::oneOf(array_map(strval(...), array_keys(MoneyAccounts::options())))],
            'spoiled' => ['nullable', 'array', 'max:50'],
            'spoiled.*' => ['nullable', 'numeric', 'decimal:0,3', 'min:0', 'max:99999999'],
        ];
    }

    /** @return array<string, int> order line id => thousandths */
    public function spoiled(): array
    {
        return array_map(fn ($qty) => Num::parse((string) $qty, Num::QTY), array_filter((array) $this->validated('spoiled'), filled(...)));
    }

    public function attributes(): array
    {
        return ['account_id' => __('order_return.account'), 'spoiled.*' => __('seller_order.spoiled')];
    }
}
