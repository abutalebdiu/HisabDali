<?php

namespace App\Modules\Stock\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\ConProjects\Support\OwnSites;
use App\Modules\Items\Models\Item;
use App\Modules\Stock\Models\StockEntry;
use App\Modules\Stock\Models\StockLocation;
use App\Modules\Stock\Support\ItemUnits;
use App\Modules\Stock\Support\StockSettings;
use App\Support\Access\CurrentBusiness;
use App\Support\FieldRules;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * M09.02 Stock change form, one item: transfer, adjust in/out, damage or
 * count. Reason 5–200 characters except for a transfer (MSG-M09.02-02);
 * the two stores of a transfer differ (MSG-M09.02-03). For a count the
 * quantity is what was counted and may be zero.
 */
class StockMoveRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['qty', 'rate'];
    }

    protected function textFields(): array
    {
        return ['reason'];
    }

    public function rules(): array
    {
        $business = CurrentBusiness::id();
        [$min, $max] = StockSettings::range('reason');
        $kind = (string) $this->input('kind');
        $activeStore = Rule::exists('stock_locations', 'id')->where('business_id', $business)->where('status', StockLocation::ACTIVE);

        return [
            'kind' => ['required', ...FieldRules::oneOf(StockEntry::KINDS)],
            'entry_date' => ['required', ...FieldRules::businessDate()],
            'item_id' => ['required', 'uuid', Rule::exists('items', 'id')->where('business_id', $business)->where('track_stock', true)->whereNot('item_type', 'service')],
            'store_id' => ['required', 'uuid', Rule::exists('stock_locations', 'id')->where('business_id', $business), OwnSites::storeRule()],
            'to_store_id' => $kind === 'transfer' ? ['required', 'uuid', $activeStore, 'different:store_id', OwnSites::storeRule()] : ['nullable'],
            'qty' => $kind === 'count'
                ? ['required', 'numeric', 'decimal:0,3', 'min:0', 'max:99999999999.999']
                : ['required', ...FieldRules::quantity()],
            'unit_id' => ['required', 'uuid'],
            'rate' => ['nullable', ...FieldRules::rate()],
            'reason' => $kind === 'transfer'
                ? ['nullable', ...FieldRules::shortText($max)]
                : ['required', ...FieldRules::shortText($max), "min:{$min}"],
            // M09.03 (batch 7, Lots module): the lot picked for a move, found-less or damaged line; empty = pick order.
            'lot_id' => $this->lotsReady() && in_array($kind, ['transfer', 'adjust_out', 'damage'], true)
                ? ['nullable', 'uuid', Rule::exists('lots', 'id')->where('business_id', $business)->where('item_id', (string) $this->input('item_id'))]
                : ['exclude'],
            'confirm_expired' => ['nullable', 'boolean'],
        ];
    }

    /** The Lots module's tables are there (batch 7). */
    private function lotsReady(): bool
    {
        return class_exists(\App\Modules\Lots\Support\LotTracker::class) && \App\Modules\Lots\Support\LotTracker::ready();
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            $business = CurrentBusiness::get();
            $item = Item::query()->find($this->input('item_id'));

            if ($item && $business && ItemUnits::factor($item, $business, $this->input('unit_id'), $this->input('entry_date')) === null) {
                $validator->errors()->add('unit_id', __('stock.errors.unit_not_allowed'));
            }
        }];
    }

    public function messages(): array
    {
        return [
            'reason.required' => __('stock.movement.reason_required'),
            'reason.min' => __('stock.movement.reason_required'),
            'reason.max' => __('stock.movement.reason_required'),
            'to_store_id.different' => __('stock.errors.same_store'),
            'item_id.required' => __('stock.errors.item_required'),
        ];
    }

    public function attributes(): array
    {
        return [
            'kind' => __('stock.movement.choose_kind'),
            'entry_date' => __('stock.date'),
            'item_id' => __('stock.item'),
            'store_id' => __('stock.store'),
            'to_store_id' => __('stock.movement.to_store'),
            'qty' => __('stock.qty'),
            'unit_id' => __('stock.unit'),
            'rate' => __('stock.rate'),
            'reason' => __('stock.reason'),
        ];
    }
}
