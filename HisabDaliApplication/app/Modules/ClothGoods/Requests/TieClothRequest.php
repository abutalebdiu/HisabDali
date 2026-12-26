<?php

namespace App\Modules\ClothGoods\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\ClothGoods\Support\ClothGrid;
use App\Support\FieldRules;

/** M62.01 An item the shop has already and which size, colour and design of the good it is. Added by hand (batch 37). */
class TieClothRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function textFields(): array
    {
        return ['size', 'colour', 'design'];
    }

    public function rules(): array
    {
        return ['item_id' => ['required', 'uuid']] + array_map(fn (int $n) => ['nullable', ...FieldRules::shortText($n)], ClothGrid::LENGTHS);
    }

    /** @return array{size: string, colour: string, design: string} */
    public function cell(): array
    {
        return array_combine(array_keys(ClothGrid::LENGTHS), array_map(fn (string $k) => ClothGrid::word($this->validated($k), $k), array_keys(ClothGrid::LENGTHS)));
    }

    public function attributes(): array
    {
        return array_map(strval(...), (array) __('cloth_goods.fields'));
    }
}
