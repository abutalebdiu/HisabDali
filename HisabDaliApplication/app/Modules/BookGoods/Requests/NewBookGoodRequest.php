<?php

namespace App\Modules\BookGoods\Requests;

use App\Models\Unit;
use App\Modules\BookGoods\Support\BookShelf;
use App\Modules\Items\Requests\ItemRequest;
use App\Support\BanglaInput;
use Illuminate\Validation\Validator;

/**
 * M66.01 A new book or good with its item in one form, also the next edition
 * of a book: the rules of an item are those of ItemRequest; it is counted by
 * the piece. Added by hand (batch 39).
 */
class NewBookGoodRequest extends ItemRequest
{
    use BookRules;

    protected function creating(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return [...parent::numericFields(), ...self::BOOK_NUMBERS];
    }

    protected function textFields(): array
    {
        return [...parent::textFields(), ...self::BOOK_TEXTS];
    }

    protected function prepareForValidation(): void
    {
        // What an item needs and this form does not ask.
        $this->merge([
            'item_type' => 'goods', 'track_stock' => '1', 'category_id' => BookShelf::categoryId(), 'base_unit_id' => Unit::query()->where('key', 'piece')->value('id'), 'opening_zero_ok' => '1',
            'opening_date' => is_string($this->input('opening_date')) ? (trim((string) BanglaInput::digits($this->input('opening_date'))) ?: null) : null,
        ]);
        parent::prepareForValidation();
        $this->cleanBook();
    }

    public function rules(): array
    {
        return array_diff_key(parent::rules(), array_flip(['opening_rate', 'name_en', 'registration_no', 'pack_size', 'pack_unit_id', 'pack_factor', 'brand'])) + $this->bookRules();
    }

    public function after(): array
    {
        return [...parent::after(), function (Validator $v) {
            (float) $this->input('opening_qty') > 0 && ! $v->errors()->hasAny(['opening_qty', 'buy_price']) && (float) $this->input('buy_price') <= 0 && $v->errors()->add('buy_price', __('book_goods.errors.buy_price'));
        }];
    }

    public function attributes(): array
    {
        return $this->bookWords() + array_filter((array) __('items.fields'), is_string(...));
    }

    public function messages(): array
    {
        return parent::messages() + $this->bookMessages();
    }

    /** @return array<string, mixed> as Items\Support\ItemBook takes it */
    public function item(): array
    {
        return ['sell_price' => $this->sell(true)] + array_diff_key($this->validated(), array_flip([...BookShelf::FIELDS, 'printed', 'off_percent', 'keep_isbn']));
    }
}
