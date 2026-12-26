<?php

namespace App\Modules\BuildGoods\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\BuildGoods\Support\BuildSettings;
use App\Support\FieldRules;

/** M64.01 The usual goods with one press: which sizes of rod, cement, bricks, sand and stone, and their prices if known. Added by hand (batch 38). */
class UsualGoodsRequest extends FormRequest
{
    /** What can be ticked beside the rods; bricks and the rest have no figures to ask for. */
    public const MORE = ['cement', 'brick', 'sand', 'stone'];

    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['feet_piece', 'pieces_bundle', 'kg_bag', 'price.*'];
    }

    protected function textFields(): array
    {
        return ['rod_brand', 'cement_brand'];
    }

    public function rules(): array
    {
        $figures = BuildGoodRequest::figures();

        return [
            'rods' => ['nullable', 'array'], 'rods.*' => ['string', ...FieldRules::oneOf(BuildSettings::rodSizes())],
            'more' => ['nullable', 'array'], 'more.*' => ['string', ...FieldRules::oneOf(self::MORE)],
            'rod_brand' => ['nullable', ...FieldRules::shortText(40)], 'cement_brand' => ['nullable', ...FieldRules::shortText(40)],
            'feet_piece' => $figures['feet_piece'], 'pieces_bundle' => $figures['pieces_bundle'], 'kg_bag' => $figures['kg_bag'],
            'price' => ['nullable', 'array'], 'price.*' => ['nullable', ...FieldRules::moneyOrZero()],
        ];
    }

    public function attributes(): array
    {
        return array_map(strval(...), (array) __('build_goods.fields')) + ['rods.*' => __('build_goods.usual.rods'), 'price.*' => __('build_goods.fields.sell_price')];
    }

    /** As BuildBook::many() takes them. @return list<array{0: array<string, mixed>, 1: array<string, mixed>}> */
    public function picks(): array
    {
        $v = $this->validated();
        $price = fn (string $kind) => ['sell_price' => $v['price'][$kind] ?? null];
        $out = array_map(fn (string $mm) => [['kind' => 'rod', 'size' => $mm, 'brand' => $v['rod_brand'] ?? null, 'feet_piece' => $v['feet_piece'] ?? null, 'pieces_bundle' => $v['pieces_bundle'] ?? null], $price('rod')], array_values(array_unique($v['rods'] ?? [])));

        foreach (array_unique($v['more'] ?? []) as $kind) {
            $out[] = [['kind' => $kind] + ($kind === 'cement' ? ['brand' => $v['cement_brand'] ?? null, 'kg_bag' => $v['kg_bag'] ?? null] : []), $price($kind)];
        }

        return $out;
    }
}
