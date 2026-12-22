<?php

namespace App\Modules\ShopOrders\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\SellerOrders\Support\SellerOrderSettings;

/** M24.07 Why HisabDali calls off an order; the seller and the buyer read it. Added by hand (batch 15). */
class AdminCallOffRequest extends FormRequest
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

        return ['reason' => ['required', 'string', 'min:'.$min, 'max:'.min(250, $max)]];
    }

    public function attributes(): array
    {
        return ['reason' => __('seller_order.reason')];
    }
}
