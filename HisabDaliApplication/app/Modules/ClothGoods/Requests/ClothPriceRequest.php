<?php

namespace App\Modules\ClothGoods\Requests;

use App\Http\Requests\FormRequest;
use App\Support\FieldRules;

/** M62.01 New prices of all sizes, or of one size; what is left empty stays as it is. Added by hand (batch 37). */
class ClothPriceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['new_buy', 'new_sell', 'size_sell.*'];
    }

    public function rules(): array
    {
        return [
            'new_buy' => ['nullable', ...FieldRules::moneyOrZero()],
            'new_sell' => ['nullable', ...FieldRules::moneyOrZero()],
            'sizes' => ['nullable', 'array', 'max:60'],
            'sizes.*' => ['nullable', 'string', 'max:10'],
            'size_sell' => ['nullable', 'array', 'max:60'],
            'size_sell.*' => ['nullable', ...FieldRules::moneyOrZero()],
        ];
    }

    /** @return array<string, string> size => taka */
    public function bySize(): array
    {
        $v = $this->validated();
        $out = [];

        foreach ((array) ($v['size_sell'] ?? []) as $i => $taka) {
            filled($taka) && array_key_exists($i, (array) ($v['sizes'] ?? [])) && $out[(string) $v['sizes'][$i]] = (string) $taka;
        }

        return $out;
    }

    public function attributes(): array
    {
        return ['size_sell.*' => __('cloth_goods.fields.sell_price'), 'new_buy' => __('cloth_goods.fields.buy_price'), 'new_sell' => __('cloth_goods.fields.sell_price')];
    }
}
