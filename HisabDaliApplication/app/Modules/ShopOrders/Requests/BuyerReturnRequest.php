<?php

namespace App\Modules\ShopOrders\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Stock\Support\Num;
use App\Support\FieldRules;

/** M17.04 What the buyer wants to send back, how much and why. Added by hand (batch 13). */
class BuyerReturnRequest extends FormRequest
{
    public const REASONS = ['wrong', 'damaged', 'changed'];

    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['lines.*'];
    }

    protected function textFields(): array
    {
        return ['note'];
    }

    public function rules(): array
    {
        return [
            'reason' => ['required', ...FieldRules::oneOf(self::REASONS)],
            'note' => ['nullable', 'string', 'max:500'],
            'lines' => ['required', 'array', 'max:50'],
            'lines.*' => ['nullable', 'numeric', 'decimal:0,3', 'min:0', 'max:99999999'],
        ];
    }

    /** @return array<string, int> order line id => thousandths */
    public function wanted(): array
    {
        return array_map(fn ($qty) => Num::parse((string) $qty, Num::QTY), array_filter((array) $this->validated('lines'), filled(...)));
    }

    public function attributes(): array
    {
        return ['reason' => __('order_return.buyer.reason'), 'note' => __('order_return.buyer.note'), 'lines.*' => __('site.shop.qty')];
    }
}
