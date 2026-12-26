<?php

namespace App\Modules\ClothGoods\Requests;

use App\Models\Unit;
use Illuminate\Validation\Rule;

/** M62.01 A new good with its sizes, colours and designs in one form. Added by hand (batch 37). */
class NewClothGoodRequest extends ClothGoodRequest
{
    use SizeRules;

    public function rules(): array
    {
        return parent::rules() + $this->sizeRules() + [
            'unit_id' => ['required', 'uuid', Rule::in(array_keys(self::units()))],
            'category_id' => ['nullable', 'uuid', Rule::exists('product_categories', 'id')->where('status', 'active')],
        ];
    }

    public function after(): array
    {
        return [$this->sizeChecks()];
    }

    /** @return array<string, mixed> */
    public function good(): array
    {
        return array_intersect_key($this->validated(), array_flip(['name', 'kind', 'brand', 'note', 'unit_id', 'buy_price', 'sell_price']));
    }

    /** By the piece, or cloth by the yard: id => word, the piece first. @return array<string, string> */
    public static function units(): array
    {
        $units = Unit::query()->itemBase()->whereIn('key', ['piece', 'yard'])->get()->sortBy(fn (Unit $u) => $u->key === 'piece' ? 0 : 1);

        return $units->mapWithKeys(fn (Unit $u) => [(string) $u->id => (string) (app()->getLocale() === 'en' ? $u->name_en : $u->name_bn)])->all();
    }
}
