<?php

namespace App\Modules\ShopOrders\Requests;

use App\Http\Requests\FormRequest;
use App\Support\FieldRules;

/** M17.04 The buyer calls off one seller's part before it is sent; the seller reads the reason. Added by hand (batch 13). */
class BuyerCancelRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['reason' => ['required', ...FieldRules::oneOf(array_keys((array) __('shop_order.cancel_reasons')))]];
    }

    public function attributes(): array
    {
        return ['reason' => __('shop_order.cancel_reason')];
    }
}
