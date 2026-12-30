<?php

namespace App\Modules\FeedGoods\Requests;

use App\Models\Unit;
use App\Modules\FeedGoods\Support\Goods;
use App\Modules\Items\Requests\ItemRequest;
use App\Modules\PriceChanges\Support\PriceNow;
use App\Modules\Stock\Support\Num;
use App\Support\BanglaInput;
use App\Support\FieldRules;
use Illuminate\Validation\Validator;

/**
 * M60.01 A new feed or medicine with its item in one form: the rules of an
 * item are those of ItemRequest; the prices and the first stock may be typed
 * for a bag or carton (per = pack) and become those of a kilo or piece here.
 * Added by hand (batch 36).
 */
class NewFeedGoodRequest extends ItemRequest
{
    use GoodRules;

    protected function creating(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return [...parent::numericFields(), 'expiry_days'];
    }

    protected function textFields(): array
    {
        return [...parent::textFields(), 'company_name', 'after_days', 'note', 'lot_no'];
    }

    protected function prepareForValidation(): void
    {
        $kind = is_string($this->input('kind')) ? $this->input('kind') : '';
        $day = fn (string $key) => is_string($this->input($key)) ? trim((string) BanglaInput::digits($this->input($key))) : $this->input($key);
        // What an item needs and this form does not ask.
        $this->merge([
            'item_type' => 'goods', 'track_stock' => '1', 'category_id' => Goods::categoryId($kind), 'keep_cool' => $this->boolean('keep_cool'), 'opening_zero_ok' => '1',
            'opening_date' => $day('opening_date'), 'expires_on' => $day('expires_on'),
            // The unit of a bag stands on the form from the start; without a number of kilos there is no bag.
            'pack_unit_id' => filled($this->input('pack_factor')) ? $this->input('pack_unit_id') : null,
        ]);
        parent::prepareForValidation();
    }

    public function rules(): array
    {
        return array_diff_key(parent::rules(), array_flip(['opening_rate', 'name_en', 'registration_no', 'brand', 'pack_size'])) + $this->goodRules() + [
            'per' => ['required', ...FieldRules::oneOf(['base', 'pack'])],
            'lot_no' => ['nullable', 'string', 'max:40'],
            'expires_on' => ['nullable', 'date_format:Y-m-d'],
        ];
    }

    public function after(): array
    {
        return [...parent::after(), function (Validator $v) {
            if ($this->input('per') === 'pack' && ! $this->filled('pack_factor') && ! $v->errors()->has('pack_factor')) {
                $v->errors()->add('pack_factor', __('feed_goods.errors.pack'));
            }
            if ((float) $this->input('opening_qty') > 0 && ! $v->errors()->hasAny(['opening_qty', 'buy_price'])) {
                (float) $this->input('buy_price') > 0 || $v->errors()->add('buy_price', \App\Modules\FeedGoods\Support\ShopWords::say('feed_goods.errors.buy_price'));
            }
        }];
    }

    public function attributes(): array
    {
        return array_map(strval(...), (array) __('feed_goods.fields')) + array_filter((array) __('items.fields'), is_string(...));
    }

    /** @return array<string, mixed> as Items\Support\ItemBook takes it, prices and least stock by the base unit */
    public function item(): array
    {
        $v = $this->validated();

        if ($v['per'] === 'pack') {
            $factor = Num::parse((string) $v['pack_factor'], Num::FACTOR);

            filled($v['buy_price'] ?? null) && $v['buy_price'] = Goods::perBase((string) $v['buy_price'], $factor);
            // Batch 51: the price of a sack stays beside that of a kilo as it was typed.
            filled($v['sell_price'] ?? null) && $v = PriceNow::typedSell(Num::parse((string) $v['sell_price'], 2), $factor) + $v;

            filled($v['low_stock_qty'] ?? null) && $v['low_stock_qty'] = Num::format(Num::toBase(Num::parse((string) $v['low_stock_qty'], Num::QTY), $factor), Num::QTY);
        }

        return array_diff_key($v, array_flip(['per', 'lot_no', 'expires_on', 'kind', 'animals', 'company_party_id', 'company_name', 'keep_cool', 'after_days', 'note']));
    }

    /** What is in the shop already, in the unit and at the price it was typed. @return array<string, mixed>|null */
    public function opening(): ?array
    {
        $v = $this->validated();

        return (float) ($v['opening_qty'] ?? 0) <= 0 ? null : [
            'qty' => $v['opening_qty'], 'rate' => $v['buy_price'], 'unit_id' => $v['per'] === 'pack' ? $v['pack_unit_id'] : $v['base_unit_id'], 'date' => $v['opening_date'] ?? Goods::today(), 'lot_no' => $v['lot_no'] ?? null, 'expires_on' => $v['expires_on'] ?? null,
        ];
    }

    /** Units offered: what it is kept in, and what a full bag or carton is called. @return array{base: array<string, string>, pack: array<string, string>, start: array<string, ?string>} */
    public static function units(): array
    {
        $units = Unit::query()->whereIn('key', ['kg', 'piece', 'litre', 'bag', 'packet'])->get()->keyBy('key');
        $words = fn (array $keys) => $units->only($keys)->sortBy(fn (Unit $u) => array_search($u->key, $keys, true))->mapWithKeys(fn (Unit $u) => [(string) $u->id => (string) __('feed_goods.units.'.$u->key)])->all();

        return ['base' => $words(['kg', 'piece', 'litre']), 'pack' => $words(['bag', 'packet']), 'start' => ['base' => $units->get('kg')?->id, 'pack' => $units->get('bag')?->id]];
    }
}
