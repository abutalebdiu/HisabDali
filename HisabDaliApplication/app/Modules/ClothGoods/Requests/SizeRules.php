<?php

namespace App\Modules\ClothGoods\Requests;

use App\Modules\ClothGoods\Support\ClothGrid;
use App\Modules\ClothGoods\Support\ClothSettings;
use App\Support\FieldRules;
use Illuminate\Validation\Validator;

/**
 * M62.01 Sizes, colours and designs of a form, the ticks of its grid and the
 * prices; for a new good and for more sizes of one. "step" says which button
 * was pressed: grid (show me what comes of it) or save. Added by hand (batch 37).
 */
trait SizeRules
{
    private ?ClothGrid $grid = null;

    protected function numericFields(): array
    {
        return ['buy_price', 'sell_price', 'low_stock_qty', 'size_sell.*'];
    }

    /** @return array<string, mixed> */
    protected function sizeRules(): array
    {
        return [
            'step' => ['nullable', ...FieldRules::oneOf(['grid', 'save', 'tie'])],
            'sizes' => ['nullable', 'array', 'max:60'],
            'sizes.*' => ['nullable', 'string', 'max:10'],
            'sizes_more' => ['nullable', 'string', 'max:300'],
            'colours' => ['nullable', 'string', 'max:500'],
            'designs' => ['nullable', 'string', 'max:300'],
            'buy_price' => ['nullable', ...FieldRules::moneyOrZero()],
            'sell_price' => ['nullable', ...FieldRules::moneyOrZero()],
            'low_stock_qty' => ['nullable', 'numeric', 'decimal:0,3', 'min:0', 'max:9999999'],
            'codes' => ['nullable', 'boolean'],
            'shown' => ['nullable', 'string', 'max:20'],
            'take' => ['nullable', 'array', 'max:1000'],
            'take.*' => ['nullable', 'string', 'max:20'],
            'size_sell' => ['nullable', 'array', 'max:60'],
            'size_sell.*' => ['nullable', ...FieldRules::moneyOrZero()],
        ];
    }

    /** Words that are too long, or a grid nobody could read. */
    protected function sizeChecks(): \Closure
    {
        return function (Validator $v) {
            $grid = $this->grid();

            foreach (['sizes_more' => ['size', $grid->sizes], 'colours' => ['colour', $grid->colours], 'designs' => ['design', $grid->designs]] as $field => [$kind, $words]) {
                foreach ($words as $word) {
                    mb_strlen($word) <= ClothGrid::LENGTHS[$kind] || $v->errors()->add($field, __('cloth_goods.errors.long', ['word' => $word, 'n' => ClothGrid::LENGTHS[$kind]]));
                }

                count($words) <= ClothGrid::MOST[$kind] || $v->errors()->add($field, __('cloth_goods.errors.too_many_words', ['n' => ClothGrid::MOST[$kind]]));
            }

            $grid->count() <= ClothSettings::most() * 5 || $v->errors()->has('sizes_more') || $v->errors()->add('sizes_more', __('cloth_goods.errors.grid_big', ['n' => $grid->count()]));
        };
    }

    public function grid(): ClothGrid
    {
        return $this->grid ??= ClothGrid::of($this->only(['sizes', 'sizes_more', 'colours', 'designs']));
    }

    /** The grid has to be shown first: asked for, or the words were changed after it was shown. */
    public function mustShow(): bool
    {
        return $this->input('step') === 'grid' || $this->input('shown') !== $this->grid()->mark();
    }

    /** The cells that are ticked. @return list<array{size: string, colour: string, design: string, key: string}> */
    public function cells(): array
    {
        $take = array_filter((array) $this->input('take', []), is_string(...));

        return array_values(array_filter($this->grid()->cells(), fn (array $c) => in_array($c['key'], $take, true)));
    }

    /** What the items get beside their names. @return array<string, mixed> as ClothBook takes it */
    public function extra(): array
    {
        $v = $this->validated();
        $sell = [];

        foreach ($this->grid()->sizes as $i => $size) {
            filled($v['size_sell'][$i] ?? null) && $sell[$size] = $v['size_sell'][$i];
        }

        return ['low_stock_qty' => $v['low_stock_qty'] ?? null, 'codes' => (bool) ($v['codes'] ?? false), 'size_sell' => $sell, 'buy_price' => $v['buy_price'] ?? null, 'sell_price' => $v['sell_price'] ?? null, 'category_id' => $v['category_id'] ?? null];
    }
}
