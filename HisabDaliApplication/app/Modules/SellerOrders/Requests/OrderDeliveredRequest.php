<?php

namespace App\Modules\SellerOrders\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Support\FieldRules;

/** M17.03 The buyer has it: the account the money went into, or "not paid yet". Added by hand (batch 13). */
class OrderDeliveredRequest extends FormRequest
{
    public const LATER = 'later';

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['account_id' => ['required', ...FieldRules::oneOf([self::LATER, ...array_map(strval(...), array_keys(MoneyAccounts::options()))])]];
    }

    public function accountId(): ?string
    {
        return $this->validated('account_id') === self::LATER ? null : (string) $this->validated('account_id');
    }

    public function attributes(): array
    {
        return ['account_id' => __('seller_order.account')];
    }
}
