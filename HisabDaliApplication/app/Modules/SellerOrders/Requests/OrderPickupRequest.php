<?php

namespace App\Modules\SellerOrders\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Support\FieldRules;

/** M15.08 The buyer paid at the shop: which cash or bank account the money went into. Added by hand (batch 12). */
class OrderPickupRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['account_id' => ['required', ...FieldRules::oneOf(array_map(strval(...), array_keys(MoneyAccounts::options())))]];
    }

    public function attributes(): array
    {
        return ['account_id' => __('seller_order.account')];
    }
}
