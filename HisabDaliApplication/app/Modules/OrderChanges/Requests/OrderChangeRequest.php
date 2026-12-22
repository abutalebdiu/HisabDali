<?php

namespace App\Modules\OrderChanges\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Ledger\Support\Money;
use App\Modules\OrderChanges\Models\OrderChange;
use App\Modules\Stock\Support\Num;
use App\Support\FieldRules;

/** M17.08 The real weight or a lower price of one order's lines; an empty field stays as it is. Added by hand (batch 14). */
class OrderChangeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['qty.*', 'rates.*'];
    }

    protected function textFields(): array
    {
        return ['note'];
    }

    public function rules(): array
    {
        return [
            'qty' => ['nullable', 'array', 'max:50'],
            'qty.*' => ['nullable', 'numeric', 'decimal:0,3', 'min:0', 'max:99999999'],
            'rates' => ['nullable', 'array', 'max:50'],
            'rates.*' => ['nullable', 'numeric', 'decimal:0,2', 'gt:0', 'max:999999999'],
            'change_reason' => ['required', ...FieldRules::oneOf(OrderChange::REASONS)],
            'note' => ['nullable', ...FieldRules::longText(300)],
        ];
    }

    /** @return array<string, array{qty?: int, rate_paisa?: int}> */
    public function wanted(): array
    {
        $out = [];

        foreach (array_filter((array) $this->validated('qty'), filled(...)) as $id => $qty) {
            $out[$id]['qty'] = Num::parse((string) $qty, Num::QTY);
        }

        foreach (array_filter((array) $this->validated('rates'), filled(...)) as $id => $rate) {
            $out[$id]['rate_paisa'] = Money::toPaisa((string) $rate);
        }

        return $out;
    }

    public function attributes(): array
    {
        return ['qty.*' => __('order_change.qty'), 'rates.*' => __('order_change.rate'), 'change_reason' => __('order_change.reason'), 'note' => __('order_change.note')];
    }
}
