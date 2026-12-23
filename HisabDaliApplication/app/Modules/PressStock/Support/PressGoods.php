<?php

namespace App\Modules\PressStock\Support;

use App\Models\Business;
use App\Models\ProductCategory;
use App\Models\Unit;
use App\Models\Voucher;
use App\Modules\Items\Models\Item;
use App\Modules\PressRates\Models\PressPaper;
use App\Modules\PressRates\Support\PressSettings;
use App\Modules\PressRates\Support\Rates;
use App\Modules\PressStock\Models\PressGood;
use App\Modules\Stock\Support\Num;
use App\Support\Audit\Audit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M46.04 Makes the items of a press: a paper by the sheet with its ream,
 * ink, plates and chemicals; the only writer of press_goods. And brings the
 * prices of papers up to what was paid last, when somebody says so.
 * The row of the business is locked first. Added by hand (batch 29).
 */
final class PressGoods
{
    /**
     * The item of a paper: kept by the sheet, bought by the ream. Pressed twice it is made once.
     *
     * @param  int  $ream  sheets in a ream of this paper
     * @param  ?int  $low  warn below so many reams
     *
     * @throws PressStockException ream, name_other
     */
    public static function ofPaper(Business $business, PressPaper $paper, int $ream, ?int $low = null): Item
    {
        if ($ream < 1 || $ream > 1000) {
            throw new PressStockException('ream', [], 'ream');
        }

        return DB::transaction(function () use ($business, $paper, $ream, $low) {
            self::lock($business);
            $row = PressPaper::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->lockForUpdate()->findOrFail($paper->getKey());

            if ($row->item_id !== null) {
                return Item::query()->withoutGlobalScope('business')->findOrFail($row->item_id);
            }

            $units = Unit::query()->whereIn('key', ['sheet', 'ream'])->pluck('id', 'key');
            $name = mb_substr($row->label(), 0, 120);
            $item = self::make($business, $name, (string) $units['sheet'], 'stationery', ['pack_unit_id' => (string) $units['ream'], 'pack_factor' => (string) $ream, 'low_stock_qty' => $low === null ? null : (string) ($low * $ream)]);
            Rates::link($business, $row, $item);
            $paper->setRawAttributes($row->refresh()->getAttributes(), true);

            return $item;
        });
    }

    /**
     * Ink, a plate, a chemical: a new item, or one of the stock that is taken into this page.
     *
     * @param  array<string, mixed>  $data  kind, item_id, or name and unit (key of config press.goods_units), low
     *
     * @throws PressStockException item, name, unit, name_other
     */
    public static function add(Business $business, array $data): Item
    {
        return DB::transaction(function () use ($business, $data) {
            self::lock($business);
            $kind = in_array($data['kind'] ?? null, PressGood::KINDS, true) ? (string) $data['kind'] : 'other';

            if (filled($data['item_id'] ?? null)) {
                $item = (Str::isUuid($data['item_id']) ? Item::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('track_stock', true)->where('item_type', '<>', 'service')->find($data['item_id']) : null) ?? throw new PressStockException('item', [], 'item_id');
            } else {
                $name = trim((string) preg_replace('/\s+/u', ' ', (string) ($data['name'] ?? '')));
                $name === '' && throw new PressStockException('name', [], 'name');
                $unit = in_array($data['unit'] ?? null, (array) PressSettings::get('goods_units'), true) ? Unit::query()->where('key', $data['unit'])->value('id') : null;
                $unit === null && throw new PressStockException('unit', [], 'unit');
                $item = self::make($business, mb_substr($name, 0, 120), (string) $unit, 'other', ['low_stock_qty' => filled($data['low'] ?? null) ? (string) $data['low'] : null]);
            }

            $row = PressGood::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('item_id', $item->getKey())->first() ?? new PressGood;
            $row->forceFill(['business_id' => $business->getKey(), 'item_id' => $item->getKey(), 'kind' => $kind])->save();

            return $item;
        });
    }

    /** Goods of the stock that are not on the page yet. @return array<string, string> */
    public static function others(Business $business): array
    {
        return Item::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('status', Item::ACTIVE)->where('track_stock', true)->where('item_type', '<>', 'service')->whereKeyNot(array_keys(PaperStock::goods($business)))
            ->orderBy('name')->limit(500)->pluck('name', 'id')->map(fn ($n) => (string) $n)->all();
    }

    /**
     * Papers whose rate is not what was paid for them last (carriage that was added to the cost is in it).
     *
     * @return list<array{paper: PressPaper, old: ?int, new: int, day: string}> in paisa, for a ream or a sheet as the paper is priced
     */
    public static function prices(Business $business): array
    {
        $papers = PressPaper::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('active', true)->whereNotNull('item_id')->with('item.baseUnit')->orderBy('sort')->orderBy('name')->get();
        $last = DB::table('stock_movements as m')->join('vouchers as v', fn ($j) => $j->whereRaw('v.id::text = m.source_id'))->where('m.business_id', $business->getKey())->whereIn('m.item_id', $papers->pluck('item_id')->unique()->all())
            ->where('m.movement_type', 'purchase_in')->where('v.voucher_type', 'purchase')->where('v.status', Voucher::POSTED)->where('m.qty_base', '>', 0)->where('m.total_cost_paisa', '>', 0)
            ->selectRaw('distinct on (m.item_id) m.item_id, m.qty_base, m.total_cost_paisa, m.occurred_on')->orderBy('m.item_id')->orderByDesc('m.occurred_on')->orderByDesc('m.created_at')->orderByDesc('m.id')->get()->keyBy('item_id');
        $out = [];

        foreach ($papers as $paper) {
            $buy = $last->get((string) $paper->item_id);

            if ($buy === null || $paper->item === null || ! PackQty::whole($paper->item)) {
                continue;
            }

            // The estimate divides the price of a ream by the sheets of config press.ream, whatever the ream that was bought held.
            $new = Num::mulDiv((int) $buy->total_cost_paisa, 1000 * ($paper->price_per === 'ream' ? (int) PressSettings::get('ream') : 1), Num::parse((string) $buy->qty_base, Num::QTY));
            $new !== $paper->price_paisa && $out[] = ['paper' => $paper, 'old' => $paper->price_paisa, 'new' => $new, 'day' => (string) $buy->occurred_on];
        }

        return $out;
    }

    /**
     * Takes the new prices that somebody saw and ticked. One that has changed since is not taken.
     *
     * @param  array<string, int>  $seen  paper id => the new price that was shown
     * @return int how many
     *
     * @throws PressStockException none_picked, price_moved
     */
    public static function takePrices(Business $business, array $seen): int
    {
        $seen === [] && throw new PressStockException('none_picked', [], 'papers');

        return DB::transaction(function () use ($business, $seen) {
            self::lock($business);
            $now = collect(self::prices($business))->keyBy(fn (array $r) => (string) $r['paper']->getKey());

            foreach ($seen as $id => $paisa) {
                ($now->get($id)['new'] ?? null) === $paisa || throw new PressStockException('price_moved', [], 'papers');
                Rates::price($business, $now->get($id)['paper'], $paisa);
            }

            return count($seen);
        });
    }

    /** One of this name that is kept in the same unit is taken, archived or not. @param array<string, mixed> $more */
    private static function make(Business $business, string $name, string $unitId, string $category, array $more): Item
    {
        $there = Item::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereRaw('lower(name) = ?', [mb_strtolower($name)])->orderByRaw("status = 'active' desc")->first();

        if ($there !== null) {
            if ((string) $there->base_unit_id !== $unitId || ! $there->track_stock || $there->item_type === 'service') {
                throw new PressStockException('name_other', ['item' => $there->name], 'name');
            }

            $there->isArchived() && $there->forceFill(['status' => Item::ACTIVE, 'archived_at' => null])->save();

            return $there;
        }

        $item = new Item;
        // "input": used in the business's own work, not sold.
        $item->forceFill(['business_id' => $business->getKey(), 'item_type' => 'input', 'name' => $name, 'category_id' => ProductCategory::query()->where('key', $category)->value('id') ?? ProductCategory::query()->where('status', 'active')->value('id'), 'base_unit_id' => $unitId, 'track_stock' => true] + $more)->save();
        Audit::record('core.inventory.item.created', $item, summary: __('press_stock.audit.item', ['name' => $item->name], 'bn'), meta: ['source' => 'press'], business: $business);

        return $item;
    }

    private static function lock(Business $business): void
    {
        Business::query()->whereKey($business->getKey())->lockForUpdate()->first();
    }
}
