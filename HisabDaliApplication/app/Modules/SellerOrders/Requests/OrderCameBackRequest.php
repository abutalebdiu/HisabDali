<?php

namespace App\Modules\SellerOrders\Requests;

use App\Modules\Stock\Support\Num;
use App\Support\FieldRules;

/** M17.03 The goods came back unsold: why, and what of them is spoiled, by order line. Added by hand (batch 13). */
class OrderCameBackRequest extends OrderReasonRequest
{
    /** Whose doing it was; the first two count against the buyer's number (M18.10, batch 14). */
    public const KINDS = ['buyer', 'away', 'seller'];

    protected function numericFields(): array
    {
        return ['spoiled.*'];
    }

    public function rules(): array
    {
        return parent::rules() + ['kind' => ['required', ...FieldRules::oneOf(self::KINDS)], 'spoiled' => ['nullable', 'array', 'max:50'], 'spoiled.*' => ['nullable', 'numeric', 'decimal:0,3', 'min:0', 'max:99999999']];
    }

    /** @return array<string, int> order line id => thousandths */
    public function spoiled(): array
    {
        return array_map(fn ($qty) => Num::parse((string) $qty, Num::QTY), array_filter((array) $this->validated('spoiled'), filled(...)));
    }

    public function attributes(): array
    {
        return parent::attributes() + ['kind' => __('seller_order.came_back_kind'), 'spoiled.*' => __('seller_order.spoiled')];
    }
}
