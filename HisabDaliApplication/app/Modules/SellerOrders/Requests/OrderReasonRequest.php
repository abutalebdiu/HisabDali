<?php

namespace App\Modules\SellerOrders\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\SellerOrders\Support\SellerOrderSettings;

/** M15.08 The reason for refusing or cancelling an order; the buyer reads it. Added by hand (batch 12). */
class OrderReasonRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function textFields(): array
    {
        return ['reason'];
    }

    public function rules(): array
    {
        [$min, $max] = SellerOrderSettings::reason();

        return ['reason' => ['required', 'string', "min:{$min}", "max:{$max}"]];
    }

    public function attributes(): array
    {
        return ['reason' => __('seller_order.reason')];
    }
}
