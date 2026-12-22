<?php

namespace App\Modules\SellerOrders\Requests;

use App\Http\Requests\FormRequest;
use App\Support\FieldRules;

/** M15.08 The buyer's question on /shop/order-status: order number and mobile. Added by hand (batch 12). */
class OrderStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function mobileFields(): array
    {
        return ['mobile'];
    }

    protected function textFields(): array
    {
        return ['number'];
    }

    public function rules(): array
    {
        return [
            'number' => ['required', ...FieldRules::shortText(30)],
            'mobile' => ['required', ...FieldRules::mobile()],
        ];
    }

    public function attributes(): array
    {
        return ['number' => __('seller_order.public.number'), 'mobile' => __('seller_order.public.mobile')];
    }
}
