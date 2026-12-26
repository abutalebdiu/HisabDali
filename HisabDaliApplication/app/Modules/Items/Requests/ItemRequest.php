<?php

namespace App\Modules\Items\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Items\Models\Item;
use App\Models\ProductCategory;
use App\Models\Unit;
use App\Support\BanglaInput;
use App\Support\FieldRules;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * M04.02 / M09.01 Product form (PG-A32): তথ্য, একক ও দাম, মজুদ, বাড়তি তথ্য.
 * Field rules from SRS R1 Part 2a M04.02 section 2, M04.03 guard ranges
 * and Part 3a M09.01 section 2. Bangla digits are turned into English first.
 */
class ItemRequest extends FormRequest
{
    // Pack unit guard ranges (M04.03): config('hisabdali.items.pack_range') and 'pack_default_range'.

    public function authorize(): bool
    {
        // Checked on the route (permission middleware).
        return true;
    }

    protected function creating(): bool
    {
        return $this->isMethod('POST');
    }

    protected function numericFields(): array
    {
        return ['pack_factor', 'buy_price', 'sell_price', 'low_stock_qty', 'opening_qty', 'opening_rate'];
    }

    protected function textFields(): array
    {
        return ['name', 'name_en', 'code', 'registration_no', 'brand', 'pack_size'];
    }

    protected function prepareForValidation(): void
    {
        $this->normalizeBanglaInput();

        // A code is stored with English digits so a barcode scan and a typed code match.
        if (is_string($this->input('code'))) {
            $this->merge(['code' => BanglaInput::digits($this->input('code'))]);
        }
        // FR-M04.02-05: a service keeps no stock, whatever the form sent.
        if ($this->input('item_type') === 'service') {
            $this->merge(['track_stock' => '0', 'low_stock_qty' => null, 'opening_qty' => null, 'opening_rate' => null]);
        }
    }

    /** The item already has stock, so its base unit and "keep stock" stay as they are. */
    protected function stockLocked(): bool
    {
        $item = $this->route('item');

        // Batch 36: also when it only has movements (a purchase), as the form says; the unit could still be changed by a request.
        return $item instanceof Item && $item->exists && ((float) $item->opening_qty > 0 || \Illuminate\Support\Facades\DB::table('stock_movements')->where('item_id', $item->getKey())->exists());
    }

    public function rules(): array
    {
        $locked = $this->stockLocked();

        return [
            'item_type' => ['required', ...FieldRules::oneOf(Item::TYPES)],
            'name' => ['required', 'string', 'min:1', 'max:120'],
            'name_en' => ['nullable', ...FieldRules::shortText(120)],
            'category_id' => ['required', 'uuid', Rule::exists('product_categories', 'id')->where('status', 'active')],
            'code' => ['nullable', 'string', 'max:40', 'regex:/^[A-Za-z0-9\-_.\/]+$/'],
            // BR-M04.02-02: the base unit cannot change once the item has stock.
            'base_unit_id' => $locked ? ['exclude'] : ['required', 'uuid', Rule::in(Unit::query()->itemBase()->pluck('id')->map(strval(...))->all())],
            'pack_unit_id' => ['nullable', 'uuid', Rule::exists('units', 'id')->where('is_base', false), 'required_with:pack_factor'],
            'pack_factor' => ['nullable', 'required_with:pack_unit_id', 'numeric', 'decimal:0,6', 'min:0.001', 'max:1000'],
            'buy_price' => ['nullable', ...FieldRules::moneyOrZero()],
            'sell_price' => ['nullable', ...FieldRules::moneyOrZero()],
            // FR-M09.01-05: "keep stock" cannot change once the item has stock.
            'track_stock' => $locked ? ['exclude'] : ['required', 'boolean'],
            'low_stock_qty' => ['nullable', 'numeric', 'decimal:0,3', 'min:0', 'max:99999999999.999'],
            'registration_no' => ['nullable', ...FieldRules::shortText(60)],
            'brand' => ['nullable', ...FieldRules::shortText(60)],
            'pack_size' => ['nullable', ...FieldRules::shortText(30)],
            // M09.01 opening stock (BN-11: kept on the item until stock movements exist). Only on create.
            'opening_qty' => $this->creating() ? ['nullable', ...FieldRules::quantity()] : ['exclude'],
            'opening_rate' => $this->creating() ? ['nullable', ...FieldRules::rate()] : ['exclude'],
            'opening_date' => $this->creating() ? ['nullable', ...FieldRules::businessDate()] : ['exclude'],
            'opening_zero_ok' => $this->creating() ? ['nullable', 'boolean'] : ['exclude'],
        ];
    }

    /** Names of fields in the page language, for error messages. */
    public function attributes(): array
    {
        return __('items.fields');
    }

    public function messages(): array
    {
        return [
            'code.regex' => __('items.code_format'),
        ];
    }

    public function after(): array
    {
        return [
            // An item with stock cannot become a service, which keeps none (FR-M04.02-05).
            function (Validator $validator) {
                if ($this->stockLocked() && $this->input('item_type') === 'service') {
                    $validator->errors()->add('item_type', __('items.service_has_stock'));
                }
            },
            // Batch 26 (M42.01): a service of the salon stays a service, or its bills would sell a thing.
            function (Validator $validator) {
                $item = $this->route('item');
                if ($item instanceof Item && $item->item_type === 'service' && $this->input('item_type') !== 'service' && \App\Modules\SalonServices\Support\Services::ofItem((string) $item->getKey()) !== null) {
                    $validator->errors()->add('item_type', __('salon_services.errors.is_salon'));
                }
            },
            // Batch 27 (M43.02): so does the work of a laundry, and by the piece or by the kilo stays too.
            function (Validator $validator) {
                $item = $this->route('item');
                if ($item instanceof Item && $item->item_type === 'service' && \App\Modules\LaundryPrices\Support\LaundryItems::isOurs($item) && ($this->input('item_type') !== 'service' || ($this->filled('base_unit_id') && $this->input('base_unit_id') !== (string) $item->base_unit_id))) {
                    $validator->errors()->add($this->input('item_type') !== 'service' ? 'item_type' : 'base_unit_id', __('laundry_prices.errors.is_laundry'));
                }
            },
            // BR-M04.02-04: one active item of a kind per name in a business.
            function (Validator $validator) {
                if ($validator->errors()->has('name') || ! $this->filled('name')) {
                    return;
                }
                $item = $this->route('item');
                $taken = Item::query()->where('status', Item::ACTIVE)->where('item_type', $this->input('item_type'))
                    ->when($item?->exists, fn ($q) => $q->whereKeyNot($item->getKey()))
                    ->get(['name'])->contains(fn ($other) => Item::normalizeName($other->name) === Item::normalizeName($this->input('name')));
                if ($taken) {
                    $validator->errors()->add('name', __('items.name_exists'));
                }
            },
            // The code is unique among the business's active items.
            function (Validator $validator) {
                if ($validator->errors()->has('code') || ! $this->filled('code')) {
                    return;
                }
                $item = $this->route('item');
                $other = Item::query()->where('status', Item::ACTIVE)->whereRaw('LOWER(code) = ?', [mb_strtolower($this->input('code'))])
                    ->when($item?->exists, fn ($q) => $q->whereKeyNot($item->getKey()))->first();
                if ($other) {
                    $validator->errors()->add('code', __('items.code_taken', ['name' => $other->name]));
                }
            },
            // The pack unit must measure the same thing as the base unit, or be a package; guard ranges (M04.03).
            function (Validator $validator) {
                if (! $this->filled('pack_unit_id') || $validator->errors()->hasAny(['pack_unit_id', 'pack_factor', 'base_unit_id'])) {
                    return;
                }
                $item = $this->route('item');
                $base = Unit::find($this->stockLocked() ? $item->base_unit_id : $this->input('base_unit_id'));
                $pack = Unit::find($this->input('pack_unit_id'));
                if (! $base || ! $pack) {
                    return;
                }
                // Batch 29: sand is kept by the cubic foot; a larger unit is another one.
                if ($pack->is($base)) {
                    $validator->errors()->add('pack_unit_id', __('items.pack_same'));

                    return;
                }
                if ($pack->dimension !== 'package' && $pack->dimension !== $base->dimension) {
                    $validator->errors()->add('pack_unit_id', __('items.pack_dimension', ['base' => $this->unitName($base)]));

                    return;
                }
                [$min, $max] = config('hisabdali.items.pack_range.'.$pack->key) ?? config('hisabdali.items.pack_default_range');
                $factor = (float) $this->input('pack_factor');
                if ($factor < $min || $factor > $max) {
                    $validator->errors()->add('pack_factor', __('items.pack_range', ['unit' => $this->unitName($pack), 'min' => $min, 'max' => $max, 'base' => $this->unitName($base)]));
                }
            },
            // MSG-M09.01-07: a zero price on opening stock needs a yes, or later sales show too much profit.
            function (Validator $validator) {
                if (! $this->creating() || (float) $this->input('opening_qty') <= 0 || $validator->errors()->hasAny(['opening_qty', 'opening_rate', 'buy_price'])) {
                    return;
                }
                $rate = $this->filled('opening_rate') ? (float) $this->input('opening_rate') : (float) $this->input('buy_price');
                if ($rate <= 0 && ! $this->boolean('opening_zero_ok')) {
                    $validator->errors()->add('opening_rate', __('items.zero_price'));
                }
            },
        ];
    }

    private function unitName(Unit $unit): string
    {
        return app()->getLocale() === 'en' ? $unit->name_en : $unit->name_bn;
    }
}
