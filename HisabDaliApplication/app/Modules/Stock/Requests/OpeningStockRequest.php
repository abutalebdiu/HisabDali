<?php

namespace App\Modules\Stock\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\ConProjects\Support\OwnSites;
use App\Modules\Items\Models\Item;
use App\Modules\Stock\Models\StockLocation;
use App\Modules\Stock\Support\ItemUnits;
use App\Modules\Stock\Support\StockSettings;
use App\Support\Access\CurrentBusiness;
use App\Support\FieldRules;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * M09.01 Opening stock form: up to 50 lines (FR-M09.01-03). A line with no
 * item and no quantity is left out; a line with an item needs quantity,
 * unit, store and price (0 allowed after MSG-M09.01-07).
 */
class OpeningStockRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['lines.*.qty', 'lines.*.rate'];
    }

    protected function textFields(): array
    {
        return ['notes'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();

        $lines = collect((array) $this->input('lines', []))
            ->filter(fn ($l) => is_array($l) && (filled($l['item_id'] ?? null) || filled($l['qty'] ?? null)))
            ->values()->all();

        $this->merge([
            'lines' => $lines,
            'confirm_duplicate' => $this->boolean('confirm_duplicate'),
            'confirm_zero' => $this->boolean('confirm_zero'),
        ]);
    }

    public function rules(): array
    {
        $business = CurrentBusiness::id();

        return [
            'entry_date' => ['required', ...FieldRules::businessDate()],
            'notes' => ['nullable', ...FieldRules::longText(500)],
            'lines' => ['required', 'array', 'min:1', 'max:'.StockSettings::get('max_opening_lines')],
            'lines.*.item_id' => ['required', 'uuid', Rule::exists('items', 'id')->where('business_id', $business)->where('track_stock', true)->where('status', Item::ACTIVE)->whereNot('item_type', 'service')],
            'lines.*.store_id' => ['required', 'uuid', Rule::exists('stock_locations', 'id')->where('business_id', $business)->where('status', StockLocation::ACTIVE), OwnSites::storeRule()],
            'lines.*.qty' => ['required', ...FieldRules::quantity()],
            'lines.*.unit_id' => ['required', 'uuid'],
            'lines.*.rate' => ['required', ...FieldRules::rate()],
            'confirm_duplicate' => ['boolean'],
            'confirm_zero' => ['boolean'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            $business = CurrentBusiness::get();

            foreach ((array) $this->input('lines', []) as $i => $line) {
                $item = Item::query()->find($line['item_id'] ?? null);

                if ($item && $business && ItemUnits::factor($item, $business, $line['unit_id'] ?? null, $this->input('entry_date')) === null) {
                    $validator->errors()->add("lines.{$i}.unit_id", __('stock.errors.unit_not_allowed'));
                }
            }
        }];
    }

    public function messages(): array
    {
        return [
            'lines.required' => __('stock.opening.no_lines'),
            'lines.max' => __('stock.opening.max_lines', ['max' => StockSettings::get('max_opening_lines')]),
            'lines.*.item_id.required' => __('stock.errors.item_required'),
        ];
    }

    public function attributes(): array
    {
        return [
            'entry_date' => __('stock.date'),
            'notes' => __('stock.notes'),
            'lines.*.item_id' => __('stock.item'),
            'lines.*.store_id' => __('stock.store'),
            'lines.*.qty' => __('stock.qty'),
            'lines.*.unit_id' => __('stock.unit'),
            'lines.*.rate' => __('stock.rate'),
        ];
    }
}
