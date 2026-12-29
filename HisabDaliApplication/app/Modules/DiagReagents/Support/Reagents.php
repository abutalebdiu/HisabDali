<?php

namespace App\Modules\DiagReagents\Support;

use App\Models\Business;
use App\Models\ProductCategory;
use App\Modules\DiagReagents\Models\DiagReagent;
use App\Modules\Items\Models\Item;
use App\Modules\Items\Support\ItemBook;
use App\Modules\Lots\Support\LotService;
use App\Modules\Lots\Support\LotTracker;
use App\Modules\Stock\Support\Num;
use App\Modules\Stock\Support\OpeningStock;
use App\Modules\Stock\Support\StockAccounts;
use App\Modules\Stock\Support\Stores;
use App\Support\Audit\Audit;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M77.04 The only writer of diag_reagents. The item is made by
 * Items\Support\ItemBook, lots and expiry are switched on by LotService, the
 * first stock is an opening paper with its lot: the way of
 * FeedGoods\Support\Goods, whose lots() and days() read what is there.
 * Quantities and days are read from M09 each time. Added by hand (batch 45).
 */
final class Reagents
{
    /** Those whose item is in use, by name; with item. @return Builder<DiagReagent> */
    public static function query(Business $b): Builder
    {
        return DiagReagent::query()->withoutGlobalScope('business')->select('diag_reagents.*')->join('items', 'items.id', '=', 'diag_reagents.item_id')->where('diag_reagents.business_id', $b->getKey())->where('items.status', Item::ACTIVE)
            ->with(['item.baseUnit', 'item.packUnit', 'item.stockCost'])->orderByRaw('lower(items.name)')->orderBy('diag_reagents.id');
    }

    /** @return Builder<DiagReagent> */
    public static function filtered(Business $b, string $kind, string $q): Builder
    {
        $like = '%'.addcslashes(mb_strtolower($q), '%_\\').'%';

        return self::query($b)->when($kind !== '', fn ($w) => $w->where('diag_reagents.kind', $kind))->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->whereRaw('lower(items.name) like ?', [$like])->orWhereRaw('lower(items.code) like ?', [$like])->orWhereRaw('lower(diag_reagents.company_name) like ?', [$like])));
    }

    /** By the item, or 404. */
    public static function find(Business $b, string $itemId): DiagReagent
    {
        Str::isUuid($itemId) || abort(404);

        return DiagReagent::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('item_id', $itemId)->with(['item.baseUnit', 'item.packUnit', 'item.stockCost'])->first() ?? abort(404);
    }

    /** Old items of the centre that are not on this list yet: id => name. @return array<string, string> */
    public static function others(Business $b): array
    {
        return Item::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('status', Item::ACTIVE)->where('track_stock', true)->where('item_type', '!=', 'service')
            ->whereNotIn('id', DiagReagent::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->select('item_id'))->orderBy('name')->limit(500)->pluck('name', 'id')->all();
    }

    /**
     * A new item with what the centre has to know of it, in one go. $item is
     * what ItemBook takes; $about: kind, keep_cool, tests_each, company_name;
     * $opening: null, or qty, unit_id, rate (taka of that unit), date, lot_no,
     * expires_on.
     *
     * @param  array<string, mixed>  $item
     * @param  array<string, mixed>  $about
     * @param  array<string, mixed>|null  $opening
     *
     * @throws ReagentException name_taken, and those of Lots and Stock
     */
    public static function create(Business $b, array $item, array $about, ?array $opening, ?string $userId): DiagReagent
    {
        return DB::transaction(function () use ($b, $item, $about, $opening, $userId) {
            // Two with the same name at once: the second waits and is refused.
            Business::query()->whereKey($b->getKey())->lockForUpdate()->first();
            $name = Item::normalizeName((string) $item['name']);
            Item::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('status', Item::ACTIVE)->get(['name'])->contains(fn (Item $i) => Item::normalizeName($i->name) === $name) && throw new ReagentException('name_taken', ['name' => $item['name']], 'name');

            $made = ItemBook::create(array_diff_key($item, array_flip(['opening_qty', 'opening_rate', 'opening_date'])));
            $row = self::attach($b, $made, $about, $userId);

            if ($opening !== null) {
                $lot = array_filter(['lot_no' => $opening['lot_no'] ?? null, 'expires_on' => $opening['expires_on'] ?? null], filled(...));
                StockAccounts::ensureBooks($b);
                OpeningStock::create($b, [['item_id' => (string) $made->getKey(), 'store_id' => (string) Stores::ensureDefault($b)->id, 'qty' => (string) $opening['qty'], 'unit_id' => (string) $opening['unit_id'], 'rate' => (string) $opening['rate']] + ($lot === [] || ! LotTracker::tracks($row->item) ? [] : ['new_lot' => $lot])], (string) $opening['date'], userId: $userId);
            }

            return $row;
        });
    }

    /** An item the centre has already, put on this list. @param array<string, mixed> $about @throws ReagentException item, already */
    public static function adopt(Business $b, string $itemId, array $about, ?string $userId): DiagReagent
    {
        return DB::transaction(function () use ($b, $itemId, $about, $userId) {
            $item = Item::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('status', Item::ACTIVE)->whereKey($itemId)->lockForUpdate()->first();
            ($item === null || ! $item->track_stock || $item->item_type === 'service') && throw new ReagentException('item', [], 'item_id');
            DiagReagent::query()->withoutGlobalScope('business')->where('item_id', $itemId)->exists() && throw new ReagentException('already', ['name' => $item->name], 'item_id');

            return self::attach($b, $item, $about, $userId);
        });
    }

    /** @param array<string, mixed> $about */
    public static function change(Business $b, DiagReagent $row, array $about, ?string $userId): void
    {
        DB::transaction(function () use ($b, $row, $about, $userId) {
            $row->forceFill(self::words($about));
            $changed = array_keys($row->getDirty());
            $row->save();
            self::track($b, $row, $userId);
            $changed === [] || Audit::record('health.diagnostic.reagent.updated', $row, summary: (string) __('diag_reagents.audit.updated', ['name' => $row->item->name], 'bn'), meta: ['fields' => $changed], business: $b);
        });
    }

    /** Off this list; the item, its stock and its lots stay, and so does what tests use of it. */
    public static function remove(Business $b, DiagReagent $row): void
    {
        $row->delete();
        Audit::record('health.diagnostic.reagent.removed', $row, summary: (string) __('diag_reagents.audit.removed', ['name' => $row->item->name], 'bn'), business: $b);
    }

    /**
     * What is there and not out of date, in thousandths of the base unit.
     *
     * @param  list<string>  $itemIds
     * @return array<string, int> by item id
     */
    public static function usable(Business $b, array $itemIds): array
    {
        if ($itemIds === []) {
            return [];
        }

        $held = DB::table('stock_balances')->where('business_id', $b->getKey())->whereIn('item_id', $itemIds)->groupBy('item_id')->selectRaw('item_id, sum(qty_base) as n')->pluck('n', 'item_id');
        $over = DB::table('lots')->where('business_id', $b->getKey())->whereIn('item_id', $itemIds)->where('qty_balance', '>', 0)->where('expires_on', '<', self::today())->groupBy('item_id')->selectRaw('item_id, sum(qty_balance) as n')->pluck('n', 'item_id');
        $out = [];

        foreach ($itemIds as $id) {
            $out[$id] = Num::parse((string) ($held[$id] ?? '0'), Num::QTY) - Num::parse((string) ($over[$id] ?? '0'), Num::QTY);
        }

        return $out;
    }

    /** About how many tests one of them still gives by the number on its page; null when none is written. @param int $usable of usable() */
    public static function testsLeft(DiagReagent $row, int $usable): ?int
    {
        if ($row->tests_each === null) {
            return null;
        }

        $pack = $row->item->pack_unit_id && $row->item->pack_factor ? Num::parse((string) $row->item->pack_factor, Num::FACTOR) : 1000000;

        // thousandths of the base unit, over a pack in millionths of it
        return Num::mulDiv(max(0, $usable), $row->tests_each * 1000, max(1, $pack));
    }

    public static function today(): string
    {
        return CarbonImmutable::now('Asia/Dhaka')->toDateString();
    }

    // --------------------------------------------------------------- steps

    /** @param array<string, mixed> $about */
    private static function attach(Business $b, Item $item, array $about, ?string $userId): DiagReagent
    {
        $row = new DiagReagent;
        $row->forceFill(['business_id' => $b->getKey(), 'item_id' => $item->getKey(), 'created_by' => $userId] + self::words($about))->save();
        $row->setRelation('item', $item);
        self::track($b, $row, $userId);
        Audit::record('health.diagnostic.reagent.created', $row, summary: (string) __('diag_reagents.audit.created', ['name' => $item->name], 'bn'), meta: ['kind' => $row->kind], business: $b);

        return $row;
    }

    /** What has a day on its packet is kept by lot and expiry; never switched off here. */
    private static function track(Business $b, DiagReagent $row, ?string $userId): void
    {
        if (in_array($row->kind, DiagReagent::EXPIRES, true) && ! (LotTracker::tracks($row->item) && LotTracker::tracksExpiry($row->item))) {
            LotService::setTracking($b, $row->item, true, true, $userId);
            $row->item->refresh();
        }
    }

    /** @param array<string, mixed> $about @return array<string, mixed> */
    private static function words(array $about): array
    {
        return ['kind' => $about['kind'], 'keep_cool' => (bool) ($about['keep_cool'] ?? false), 'tests_each' => filled($about['tests_each'] ?? null) ? (int) $about['tests_each'] : null, 'company_name' => ($about['company_name'] ?? null) ?: null];
    }

    public static function categoryId(): ?string
    {
        return ProductCategory::query()->active()->where('key', 'other')->value('id') ?? ProductCategory::query()->active()->value('id');
    }
}
