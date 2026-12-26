<?php

namespace App\Modules\PhoneGoods\Requests;

use App\Models\Unit;
use App\Modules\Items\Requests\ItemRequest;
use App\Modules\PhoneGoods\Support\PhoneBook;
use App\Support\BanglaInput;
use Illuminate\Validation\Validator;

/**
 * M63.01 A new good with its item in one form: the rules of an item are those
 * of ItemRequest; it is counted by the piece. Without a name it is called by
 * its brand and model. Added by hand (batch 38).
 */
class NewPhoneGoodRequest extends ItemRequest
{
    use GoodRules;

    protected function creating(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return [...parent::numericFields(), 'warranty_months', 'replace_days'];
    }

    protected function textFields(): array
    {
        return [...parent::textFields(), 'model', 'warranty_words'];
    }

    protected function prepareForValidation(): void
    {
        $text = fn (string $key) => is_string($this->input($key)) ? trim($this->input($key)) : '';
        // What an item needs and this form does not ask.
        $this->merge([
            'item_type' => 'goods', 'track_stock' => '1', 'category_id' => PhoneBook::categoryId(), 'base_unit_id' => Unit::query()->where('key', 'piece')->value('id'), 'opening_zero_ok' => '1',
            'two_numbers' => $this->boolean('two_numbers'), 'opening_date' => trim((string) BanglaInput::digits($text('opening_date'))) ?: null,
        ] + ($text('name') === '' ? ['name' => mb_substr(trim($text('brand').' '.$text('model')), 0, 120)] : []));
        parent::prepareForValidation();
    }

    public function rules(): array
    {
        return array_diff_key(parent::rules(), array_flip(['opening_rate', 'name_en', 'registration_no', 'pack_size', 'pack_unit_id', 'pack_factor', 'brand'])) + $this->goodRules();
    }

    public function after(): array
    {
        return [...parent::after(), function (Validator $v) {
            if ((float) $this->input('opening_qty') > 0 && ! $v->errors()->hasAny(['opening_qty', 'buy_price'])) {
                (float) $this->input('buy_price') > 0 || $v->errors()->add('buy_price', __('phone_goods.errors.buy_price'));

                if ($this->input('number_kind') !== 'none' && floor((float) $this->input('opening_qty')) !== (float) $this->input('opening_qty')) {
                    $v->errors()->add('opening_qty', __('phone_goods.errors.whole'));
                }
            }
        }];
    }

    public function attributes(): array
    {
        return array_map(strval(...), (array) __('phone_goods.fields')) + array_filter((array) __('items.fields'), is_string(...));
    }

    /** @return array<string, mixed> as Items\Support\ItemBook takes it */
    public function item(): array
    {
        return array_diff_key($this->validated(), array_flip(array_diff(PhoneBook::FIELDS, ['brand'])));
    }
}
