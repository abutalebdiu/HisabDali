<?php

namespace App\Modules\SellerOrders\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Support\FieldRules;

/** M17.03 The money of an order delivered before came in: into which account. Added by hand (batch 14). */
class OrderPaidRequest extends FormRequest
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
