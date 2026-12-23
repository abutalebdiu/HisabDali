<?php

namespace App\Modules\Imports\Support\Kinds;

use App\Models\Business;
use App\Models\ProductCategory;
use App\Models\Unit;
use App\Models\UnitConversion;
use App\Modules\Imports\Models\Import;
use App\Modules\Imports\Support\ImportSettings;
use App\Modules\Items\Models\Item;
use App\Modules\Stock\Models\StockLocation;
use App\Modules\Stock\Support\ItemUnits;
use App\Modules\Stock\Support\Num;
use App\Modules\Stock\Support\OpeningStock;
use App\Modules\Stock\Support\StockSettings;
use App\Support\Display;
use App\Support\FieldRules;

/**
 * M26.10 Items with opening stock (kind items_opening_stock, §7.10 table):
 *
 *  - name: 1 to 120 characters (M04.02); an active item with the same name
 *    (spaces and case ignored, Item::normalizeName) is used, else a new
 *    item is made (kind goods, category "other", buying price = the rate
 *    when the unit is the base unit);
 *  - unit: a unit of M04 by key, Bangla or English name or symbol; for an
 *    existing item it must be one the item can be counted in (ItemUnits);
 *    a new item's base unit is the unit itself, or the base unit of its
 *    dimension when a value is known (মণ → কেজি through UnitConversion);
 *  - qty: quantity rule; rate: rate rule; sell_price (optional): money.
 *
 * The same item twice in the file is an error on both rows. Notes: zero
 * price (MSG-M09.01-07) and "already has opening stock in this store"
 * (MSG-M09.01-06). The posting is OpeningStock::create (Stock module) in
 * papers of at most stock.max_opening_lines lines, all in the import's
 * transaction, into the store chosen on the upload form.
 */
class ItemsKind extends ImportKind
{
    public function key(): string
    {
        return 'items_opening_stock';
    }

    public function usesStore(): bool
    {
        return true;
    }

    public function columns(): array
    {
        return ['name' => true, 'unit' => true, 'qty' => true, 'rate' => true, 'sell_price' => false];
    }

    protected function textColumns(): array
    {
        return ['name'];
    }

    public function check(Business $business, Import $import, array $rows): array
    {
        $units = $this->unitLookup();
        $items = $this->itemLookup($business);
        $store = $import->store_id ? StockLocation::withoutGlobalScope('business')->where('business_id', $business->getKey())->where('status', StockLocation::ACTIVE)->find($import->store_id) : null;
        $date = $import->opening_date->toDateString();

        $out = [];
        $errors = [];
        $names = [];

        foreach ($rows as $row) {
            $rowNo = $row['row_no'];
            $v = $this->cleanRow($row['values']);
            $data = [
                'name' => $v['name'],
                'unit' => $v['unit'],
                'qty' => $this->number($v['qty']),
                'rate' => $this->number($v['rate']),
                'sell_price' => $v['sell_price'] === '' ? null : $this->number($v['sell_price']),
            ];

            $errors[$rowNo] = $this->validate($data, [
                'name' => ['required', 'string', 'min:1', 'max:120'],
                'unit' => ['required', 'string'],
                'qty' => ['required', ...FieldRules::quantity()],
                'rate' => ['required', ...FieldRules::rate()],
                'sell_price' => ['nullable', ...FieldRules::moneyOrZero()],
            ]);

            if ($store === null) {
                $errors[$rowNo][] = $this->error('store_id', __('imports.errors.store_needed'));
            }

            $values = $data;
            $result = 'create';
            $note = null;
            $names[$rowNo] = $data['name'] === '' ? null : Item::normalizeName($data['name']);
            $unit = $data['unit'] === '' ? null : ($units[self::normal($data['unit'])] ?? null);

            if ($data['unit'] !== '' && $unit === null) {
                $errors[$rowNo][] = $this->error('unit', __('imports.errors.unit_unknown', ['unit' => $data['unit']]));
            }

            $item = $names[$rowNo] !== null ? ($items[$names[$rowNo]] ?? null) : null;

            if ($item && $unit) {
                $result = 'ok';
                $values['item_id'] = $item->getKey();
                $values['unit_id'] = $unit->getKey();

                if (! $item->track_stock || $item->item_type === 'service') {
                    $errors[$rowNo][] = $this->error('name', __('imports.errors.not_stock_item', ['name' => $item->name]));
                } elseif (ItemUnits::factor($item, $business, $unit->getKey(), $date) === null) {
                    $errors[$rowNo][] = $this->error('unit', __('stock.errors.unit_not_allowed'));
                } elseif ($store) {
                    $warn = OpeningStock::warnings($business, [['item_id' => $item->getKey(), 'store_id' => $store->getKey(), 'rate' => '1']]);
                    $note = $warn['duplicates'][0] ?? null;
                }
            } elseif ($unit) {
                $base = $unit->is_base ? $unit : Unit::query()->where('dimension', $unit->dimension)->where('is_base', true)->orderBy('sort')->first();
                // Batch 29: a cubic foot has no base unit; the product is kept by it.
                $base ??= $unit->isItemBase() ? $unit : null;
                $values['item_id'] = null;
                $values['unit_id'] = $unit->getKey();
                $values['base_unit_id'] = $base?->getKey();

                if ($base === null || (! $base->is($unit) && ! $this->hasValue($unit, $business, $date))) {
                    $errors[$rowNo][] = $this->error('unit', __('imports.errors.unit_no_value', ['unit' => $data['unit']]));
                }
            }

            if ($errors[$rowNo] === [] && Num::parse($data['rate'], Num::RATE) === 0) {
                $note = trim(($note ? $note.' ' : '').__('imports.notes.zero_rate'));
            }

            $out[$rowNo] = ['result' => $result, 'values' => $values, 'note' => $note];
        }

        $this->duplicates($names, 'name', $errors);

        foreach ($out as $rowNo => $row) {
            $out[$rowNo]['errors'] = $errors[$rowNo] ?? [];
            if ($out[$rowNo]['errors'] !== []) {
                $out[$rowNo]['result'] = 'error';
            }
        }

        return $out;
    }

    public function post(Business $business, Import $import, array $rows, ?string $userId): array
    {
        $category = ProductCategory::query()->where('key', ImportSettings::get('new_item_category'))->first()
            ?? ProductCategory::query()->where('status', 'active')->orderBy('sort')->first();
        $created = ['items' => [], 'stock_entries' => []];
        $records = [];
        $lines = [];

        foreach ($rows as $row) {
            $v = $row->values;
            $itemId = $v['item_id'] ?? null;

            if ($itemId === null) {
                $unit = Unit::query()->find($v['unit_id']);
                $item = new Item;
                $item->forceFill([
                    'business_id' => $business->getKey(),
                    'item_type' => (string) ImportSettings::get('new_item_type'),
                    'name' => $v['name'],
                    'category_id' => $category?->getKey(),
                    'base_unit_id' => $v['base_unit_id'],
                    // The buying price is per base unit: taken from the rate only when the rate is per base unit.
                    'buy_price' => $unit && (string) $unit->getKey() === (string) $v['base_unit_id'] ? Num::format(Num::parse($v['rate'], 2), 2) : null,
                    'sell_price' => isset($v['sell_price']) && $v['sell_price'] !== null && $v['sell_price'] !== '' ? $v['sell_price'] : null,
                    'track_stock' => true,
                    'is_restricted' => (bool) $category?->is_restricted,
                ])->save();

                $itemId = $item->getKey();
                $created['items'][] = $itemId;
            }

            $records[$row->row_no] = ['item', $itemId];
            $lines[] = [
                'item_id' => $itemId,
                'store_id' => $import->store_id,
                'qty' => $v['qty'],
                'unit_id' => $v['unit_id'],
                'rate' => $v['rate'],
            ];
        }

        $size = max(1, (int) StockSettings::get('max_opening_lines'));
        $date = $import->opening_date->toDateString();
        $chunks = array_chunk($lines, $size);

        foreach ($chunks as $i => $chunk) {
            $entry = OpeningStock::create($business, $chunk, $date,
                notes: __('imports.paper_note', ['file' => mb_substr($import->original_name, 0, 150), 'part' => Display::number($i + 1), 'parts' => Display::number(count($chunks))], 'bn'),
                userId: $userId);
            $created['stock_entries'][] = $entry->getKey();
        }

        return ['created' => $created, 'records' => $records];
    }

    /** Every unit by key, names and symbols, normalized. @return array<string, Unit> */
    private function unitLookup(): array
    {
        $out = [];

        foreach (Unit::query()->orderBy('is_base', 'desc')->orderBy('sort')->get() as $unit) {
            foreach ([$unit->key, $unit->name_bn, $unit->name_en, $unit->symbol_bn, $unit->symbol_en] as $name) {
                $key = self::normal((string) $name);
                if ($key !== '' && ! isset($out[$key])) {
                    $out[$key] = $unit;
                }
            }
        }

        return $out;
    }

    /** Active items of the business by normalized name; an item that keeps stock wins a tie. @return array<string, Item> */
    private function itemLookup(Business $business): array
    {
        $out = [];
        $items = Item::withoutGlobalScope('business')->where('business_id', $business->getKey())->where('status', Item::ACTIVE)
            ->with(['baseUnit', 'packUnit'])->orderByDesc('track_stock')->orderBy('created_at')->get();

        foreach ($items as $item) {
            $key = Item::normalizeName($item->name);
            if (! isset($out[$key])) {
                $out[$key] = $item;
            }
        }

        return $out;
    }

    /** Does a non-base unit have a value for this business (business, area or platform), as ItemUnits would find it? */
    private function hasValue(Unit $unit, Business $business, string $date): bool
    {
        $row = UnitConversion::resolve($unit, $business, null, $date);

        return $row !== null && (float) $row->factor > 0;
    }
}
