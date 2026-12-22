<?php

namespace App\Modules\SellerOrders\Requests;

use App\Modules\Stock\Support\Num;

/** M17.03 The goods came back unsold: why, and what of them is spoiled, by order line. Added by hand (batch 13). */
class OrderCameBackRequest extends OrderReasonRequest
{
    protected function numericFields(): array
    {
        return ['spoiled.*'];
    }

    public function rules(): array
    {
        return parent::rules() + ['spoiled' => ['nullable', 'array', 'max:50'], 'spoiled.*' => ['nullable', 'numeric', 'decimal:0,3', 'min:0', 'max:99999999']];
    }

    /** @return array<string, int> order line id => thousandths */
    public function spoiled(): array
    {
        return array_map(fn ($qty) => Num::parse((string) $qty, Num::QTY), array_filter((array) $this->validated('spoiled'), filled(...)));
    }

    public function attributes(): array
    {
        return parent::attributes() + ['spoiled.*' => __('seller_order.spoiled')];
    }
}
