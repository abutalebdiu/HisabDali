<?php

namespace App\Modules\BuildGoods\Requests;

use App\Modules\BuildGoods\Models\BuildGood;
use App\Modules\BuildGoods\Support\BuildUnits;
use App\Support\BanglaInput;
use App\Support\FieldRules;
use Illuminate\Validation\Validator;

/** M64.01 One new item of building materials with its units, price and what is there of it. Added by hand (batch 38). */
class NewBuildGoodRequest extends BuildGoodRequest
{
    protected function numericFields(): array
    {
        return [...BuildGood::FIGURES, 'buy_price', 'sell_price', 'low_stock_qty', 'opening_qty'];
    }

    protected function textFields(): array
    {
        return ['name', 'size', 'brand', 'note'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->merge(['opening_date' => is_string($this->input('opening_date')) ? trim((string) BanglaInput::digits($this->input('opening_date'))) : null]);
    }

    public function rules(): array
    {
        $units = array_values(array_unique([...array_merge(...array_values(BuildUnits::BASES)), 'ton', 'thousand', 'box', 'bundle', 'sqft']));

        return self::figures() + [
            'kind' => ['required', ...FieldRules::oneOf(BuildGood::KINDS)],
            'name' => ['nullable', ...FieldRules::shortText(120)],
            'base' => ['nullable', ...FieldRules::oneOf($units)],
            'per' => ['nullable', ...FieldRules::oneOf($units)],
            'buy_price' => ['nullable', ...FieldRules::moneyOrZero()], 'sell_price' => ['nullable', ...FieldRules::moneyOrZero()],
            'low_stock_qty' => ['nullable', 'numeric', 'decimal:0,3', 'min:0', 'max:99999999.999'],
            'opening_qty' => ['nullable', ...FieldRules::quantity()], 'opening_date' => ['nullable', ...FieldRules::businessDate()],
        ];
    }

    public function after(): array
    {
        return [function (Validator $v) {
            // Stock that cost nothing would show too much profit later.
            if ($this->filled('opening_qty') && (float) $this->input('buy_price') <= 0 && ! $v->errors()->hasAny(['opening_qty', 'buy_price'])) {
                $v->errors()->add('buy_price', __('build_goods.errors.opening_price'));
            }
        }];
    }

    /** @return array<string, mixed> */
    public function item(): array
    {
        return array_intersect_key($this->validated(), array_flip(['name', 'base', 'per', 'buy_price', 'sell_price', 'low_stock_qty']));
    }

    /** @return array<string, mixed>|null */
    public function opening(): ?array
    {
        $v = $this->validated();

        return filled($v['opening_qty'] ?? null) ? ['qty' => (string) $v['opening_qty'], 'date' => ($v['opening_date'] ?? null) ?: now('Asia/Dhaka')->toDateString()] : null;
    }
}
