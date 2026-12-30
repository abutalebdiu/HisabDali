<?php

namespace App\Modules\FeedGoods\Support;

use App\Models\Business;
use App\Models\ProductCategory;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\ExpiryWatch\Support\SaleStops;
use App\Modules\FeedGoods\Models\FeedGood;
use App\Modules\Items\Models\Item;
use App\Modules\Items\Support\ItemBook;
use App\Modules\Lots\Models\Lot;
use App\Modules\Lots\Support\LotService;
use App\Modules\Lots\Support\LotTracker;
use App\Modules\Parties\Models\Party;
use App\Modules\Purchases\Support\Suppliers;
use App\Modules\Sellers\Support\ClosedGoods;
use App\Modules\Stock\Support\Num;
use App\Modules\Stock\Support\OpeningStock;
use App\Modules\Stock\Support\StockAccounts;
use App\Modules\Stock\Support\Stores;
use App\Support\Audit\Audit;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M60.01 The only writer of feed_goods, and what the shop has of them. The
 * item is made by Items\Support\ItemBook, lots and expiry are switched on by
 * LotService, the first stock is an opening paper with its lot; quantities
 * and days are read from M09 each time, nothing is kept here.
 *
 * Added by hand (batch 36).
 */
final class Goods
{
    /** What it is => category of a new item. */
    public const CATEGORIES = ['feed' => 'feed', 'medicine' => 'medicine', 'vaccine' => 'medicine', 'supplement' => 'feed', 'tool' => 'other'];

    /** For a form: item id => name (with the company). @return array<string, string> */
    public static function options(Business $b): array
    {
        return self::query($b)->with('company')->get()->mapWithKeys(fn (FeedGood $g) => [(string) $g->item_id => $g->item->name.($g->companyLabel() === '' ? '' : ' · '.$g->companyLabel())])->all();
    }

    /** Goods whose item is in use, by name; with item. @return Builder<FeedGood> */
    public static function query(Business $b): Builder
    {
        return FeedGood::query()->withoutGlobalScope('business')->select('feed_goods.*')->join('items', 'items.id', '=', 'feed_goods.item_id')->where('feed_goods.business_id', $b->getKey())->where('items.status', Item::ACTIVE)
            ->with(['item.baseUnit', 'item.packUnit', 'item.stockCost', 'company'])->orderByRaw('lower(items.name)')->orderBy('feed_goods.id');
    }

    /** $f: kind, company (party id, or 'n:' and a name), cool, q; what the list shows. @param array<string, mixed> $f @return Builder<FeedGood> */
    public static function filtered(Business $b, array $f): Builder
    {
        $company = (string) ($f['company'] ?? '');
        $like = '%'.addcslashes(mb_strtolower((string) ($f['q'] ?? '')), '%_\\').'%';

        return self::query($b)->when(filled($f['kind'] ?? null), fn ($q) => $q->where('feed_goods.kind', $f['kind']))->when(! empty($f['cool']), fn ($q) => $q->where('feed_goods.keep_cool', true))
            ->when(Str::isUuid($company), fn ($q) => $q->where('feed_goods.company_party_id', $company))
            ->when(str_starts_with($company, 'n:'), fn ($q) => $q->whereNull('feed_goods.company_party_id')->whereRaw('lower(feed_goods.company_name) = ?', [mb_strtolower(mb_substr($company, 2))]))
            ->when($like !== '%%', fn ($q) => $q->where(fn ($w) => $w->whereRaw('lower(items.name) like ?', [$like])->orWhereRaw('lower(items.name_en) like ?', [$like])->orWhereRaw('lower(items.code) like ?', [$like])->orWhereRaw('lower(feed_goods.company_name) like ?', [$like])
                ->orWhereIn('feed_goods.company_party_id', Party::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->whereRaw('lower(name) like ?', [$like])->select('id'))));
    }

    /** The companies on the goods, for the filter: key of filtered() => name. @return array<string, string> */
    public static function companies(Business $b): array
    {
        return FeedGood::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->with('company')->get(['company_party_id', 'company_name'])
            ->filter(fn (FeedGood $g) => $g->companyLabel() !== '')->mapWithKeys(fn (FeedGood $g) => [$g->company !== null ? (string) $g->company_party_id : 'n:'.mb_strtolower((string) $g->company_name) => $g->companyLabel()])->sort()->all();
    }

    /** By the item, or 404. */
    public static function find(Business $b, string $itemId): FeedGood
    {
        Str::isUuid($itemId) || abort(404);

        return FeedGood::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('item_id', $itemId)->with(['item.baseUnit', 'item.packUnit', 'item.stockCost', 'company'])->first() ?? abort(404);
    }

    /** Old items of the shop that are not on this list yet: id => name. @return array<string, string> */
    public static function others(Business $b): array
    {
        return Item::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('status', Item::ACTIVE)->where('track_stock', true)->where('item_type', '!=', 'service')
            ->whereNotIn('id', FeedGood::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->select('item_id'))->orderBy('name')->limit(500)->pluck('name', 'id')->all();
    }

    /**
     * A new item with what the shop has to know of it, in one go. $item is
     * what ItemBook takes; $good: kind, animals, company_party_id,
     * company_name, keep_cool, after_days, note, expiry_days; $opening: null, or qty,
     * unit_id, rate (taka of that unit), date, lot_no, expires_on. $named:
     * the caller holds the lock of the business and has looked at the name
     * (MedGoods\Support\Medicines, batch 46: hundreds in one go).
     *
     * @param  array<string, mixed>  $item
     * @param  array<string, mixed>  $good
     * @param  array<string, mixed>|null  $opening
     *
     * @throws FeedGoodException and those of Lots and Stock
     */
    public static function create(Business $b, array $item, array $good, ?array $opening, ?string $userId, bool $named = false): FeedGood
    {
        return DB::transaction(function () use ($b, $item, $good, $opening, $userId, $named) {
            // Two with the same name at once: the second waits and is refused.
            Business::query()->whereKey($b->getKey())->lockForUpdate()->first();
            $name = Item::normalizeName((string) $item['name']);
            $taken = ! $named && Item::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('status', Item::ACTIVE)->get(['name'])->contains(fn (Item $i) => Item::normalizeName($i->name) === $name);
            $taken && throw new FeedGoodException('name_taken', ['name' => $item['name']], 'name');

            $made = ItemBook::create(array_diff_key($item, array_flip(['opening_qty', 'opening_rate', 'opening_date'])));
            // Batch 51: a sack at ৳1,333 costs that at the counter (PriceNow::typedSell).
            isset($item['sell_unit_paisa']) && $made->forceFill(array_intersect_key($item, ['sell_unit_paisa' => 1, 'sell_unit_factor' => 1]))->save();
            $row = self::attach($b, $made, $good, $userId);

            $opening === null || self::open($b, $row, $opening, $userId);

            return $row;
        });
    }

    /** What is in the shop already, as an opening paper with its lot. @param array<string, mixed> $opening as create() takes it */
    public static function open(Business $b, FeedGood $row, array $opening, ?string $userId): void
    {
        $lot = array_filter(['lot_no' => $opening['lot_no'] ?? null, 'expires_on' => $opening['expires_on'] ?? null], filled(...));
        StockAccounts::ensureBooks($b);
        OpeningStock::create($b, [['item_id' => (string) $row->item_id, 'store_id' => (string) Stores::ensureDefault($b)->id, 'qty' => (string) $opening['qty'], 'unit_id' => (string) $opening['unit_id'], 'rate' => (string) $opening['rate']] + ($lot === [] || ! self::tracked($row) ? [] : ['new_lot' => $lot])], (string) $opening['date'], userId: $userId);
    }

    /** An item the shop has already, put on this list. @param array<string, mixed> $good @throws FeedGoodException item, already */
    public static function adopt(Business $b, string $itemId, array $good, ?string $userId): FeedGood
    {
        return DB::transaction(function () use ($b, $itemId, $good, $userId) {
            $item = Item::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('status', Item::ACTIVE)->whereKey($itemId)->lockForUpdate()->first();

            if ($item === null || ! $item->track_stock || $item->item_type === 'service') {
                throw new FeedGoodException('item', [], 'item_id');
            }
            if (FeedGood::query()->withoutGlobalScope('business')->where('item_id', $itemId)->exists()) {
                throw new FeedGoodException('already', ['name' => $item->name], 'item_id');
            }

            return self::attach($b, $item, $good, $userId);
        });
    }

    /** @param array<string, mixed> $good @throws FeedGoodException old_stock */
    public static function change(Business $b, FeedGood $row, array $good, ?string $userId): void
    {
        DB::transaction(function () use ($b, $row, $good, $userId) {
            SaleStops::loosens((string) $row->item_id, (string) $row->kind, (string) $good['kind']) && throw new FeedGoodException('old_stock', ['name' => $row->item->name], 'kind'); // batch 37 (M60.04)
            $row->forceFill(self::words($b, $good));
            $changed = array_keys($row->getDirty());
            $row->save();
            self::track($b, $row, $userId);
            $changed === [] || Audit::record('commerce.feed_shop.good.updated', $row, summary: (string) __('feed_goods.audit.updated', ['name' => $row->item->name], 'bn'), meta: ['fields' => $changed], business: $b);
        });
    }

    /** Off this list; the item, its stock and its lots stay, and what was medicine stays closed online (batch 48). @throws FeedGoodException old_stock */
    public static function remove(Business $b, FeedGood $row): void
    {
        SaleStops::loosens((string) $row->item_id, (string) $row->kind, null) && throw new FeedGoodException('old_stock', ['name' => $row->item->name], 'kind'); // batch 37 (M60.04)
        DB::transaction(function () use ($b, $row) {
            ClosedGoods::remember($b, (string) $row->item_id);
            $row->delete();
            Audit::record('commerce.feed_shop.good.removed', $row, summary: (string) __('feed_goods.audit.removed', ['name' => $row->item->name], 'bn'), meta: ['kind' => $row->kind], business: $b);
        });
    }

    /**
     * The next day on a packet that is in the store and not over: item id =>
     * day; and how much is over already. In two queries.
     *
     * @param  list<string>  $itemIds
     * @return array<string, array{next: ?string, over: float}>
     */
    public static function days(Business $b, array $itemIds): array
    {
        if ($itemIds === []) {
            return [];
        }

        $today = self::today();
        $rows = DB::table('lots')->where('business_id', $b->getKey())->whereIn('item_id', $itemIds)->where('status', '!=', Lot::VOID)->where('qty_balance', '>', 0)->whereNotNull('expires_on')->groupBy('item_id')
            ->selectRaw('item_id, min(case when expires_on >= ? then expires_on end) as next, coalesce(sum(case when expires_on < ? then qty_balance else 0 end), 0) as over', [$today, $today])->get();

        return $rows->mapWithKeys(fn ($r) => [(string) $r->item_id => ['next' => $r->next === null ? null : substr((string) $r->next, 0, 10), 'over' => (float) $r->over]])->all();
    }

    /**
     * Lots in the store of all goods or of some: what goes out first on top,
     * those without a day at the end, those that are over apart.
     *
     * @param  Collection<int, FeedGood>  $goods
     * @return array{over: list<array{lot: Lot, good: FeedGood}>, good: list<array{lot: Lot, good: FeedGood}>}
     */
    public static function lots(Business $b, Collection $goods): array
    {
        $by = $goods->keyBy('item_id');
        $out = ['over' => [], 'good' => []];
        $today = self::today();
        $lots = $by->isEmpty() ? collect() : Lot::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->whereIn('item_id', $by->keys())->where('status', '!=', Lot::VOID)->where('qty_balance', '!=', 0)->with('party')
            ->orderByRaw('expires_on is null')->orderBy('expires_on')->orderBy('lot_date')->orderBy('lot_no')->get();

        foreach ($lots as $lot) {
            $good = $by[$lot->item_id];
            $lot->setRelation('item', $good->item);
            $out[$lot->isExpired($today) ? 'over' : 'good'][] = ['lot' => $lot, 'good' => $good];
        }

        return $out;
    }

    /** Lots of one that are used up, the latest first. @return Collection<int, Lot> */
    public static function usedLots(FeedGood $good, int $most = 10): Collection
    {
        return Lot::query()->withoutGlobalScope('business')->where('business_id', $good->business_id)->where('item_id', $good->item_id)->where('status', '!=', Lot::VOID)->where('qty_balance', 0)->with('party')->orderByDesc('lot_date')->orderByDesc('created_at')->limit($most)->get()
            ->each(fn (Lot $l) => $l->setRelation('item', $good->item));
    }

    /**
     * What was sold of one in the last days, less what came back: base units
     * and paisa after discounts, and the latest sales.
     *
     * @return array{qty: float, paisa: int, last: Collection<int, VoucherLine>}
     */
    public static function sold(FeedGood $good, int $days): array
    {
        $from = CarbonImmutable::parse(self::today())->subDays($days - 1)->toDateString();
        $lines = fn () => VoucherLine::withoutGlobalScope('business')->join('vouchers as v', 'v.id', '=', 'voucher_lines.voucher_id')->where('v.business_id', $good->business_id)->where('v.status', Voucher::POSTED)->where('voucher_lines.item_id', $good->item_id);
        $sums = $lines()->whereIn('v.voucher_type', ['sale', 'sale_return'])->where('v.voucher_date', '>=', $from)
            ->selectRaw("coalesce(sum(case when v.voucher_type = 'sale' then voucher_lines.qty_base else -voucher_lines.qty_base end), 0) as qty, coalesce(sum(case when v.voucher_type = 'sale' then voucher_lines.amount_paisa - coalesce(voucher_lines.discount_paisa, 0) else -(voucher_lines.amount_paisa - coalesce(voucher_lines.discount_paisa, 0)) end), 0) as paisa")->toBase()->first();

        return ['qty' => (float) $sums->qty, 'paisa' => (int) $sums->paisa, 'last' => $lines()->where('v.voucher_type', 'sale')->with('unit')->orderByDesc('v.voucher_date')->orderByDesc('v.created_at')->limit(10)
            ->get(['voucher_lines.*', 'v.number as sale_number', 'v.voucher_date as sale_day'])];
    }

    /** Words from the packet of what is on a sale, for who sells it to say: name => words. @param list<string> $itemIds @return array<string, string> */
    public static function toSay(string $businessId, array $itemIds): array
    {
        return $itemIds === [] ? [] : FeedGood::query()->withoutGlobalScope('business')->where('business_id', $businessId)->whereIn('item_id', $itemIds)->whereNotNull('after_days')->with('item')->get()->mapWithKeys(fn (FeedGood $g) => [(string) $g->item->name => (string) $g->after_days])->all();
    }

    /** Does the shop sell something a vet has to be asked about? */
    public static function hasMedicine(string $businessId): bool
    {
        return FeedGood::query()->withoutGlobalScope('business')->where('business_id', $businessId)->whereIn('kind', FeedGood::VET)->exists();
    }

    public static function categoryId(string $kind): ?string
    {
        return ProductCategory::query()->active()->where('key', self::CATEGORIES[$kind] ?? 'other')->value('id') ?? ProductCategory::query()->active()->value('id');
    }

    /** Taka of a bag or carton as taka of one kilo or piece, to the nearest paisa. $factor6 in millionths. */
    public static function perBase(string $taka, int $factor6): string
    {
        return Num::taka(Num::mulDiv(Num::parse($taka, 2), 1000000, $factor6));
    }

    public static function today(): string
    {
        return CarbonImmutable::now('Asia/Dhaka')->toDateString();
    }

    // ------------------------------------------------------------------ steps

    /** @param array<string, mixed> $good */
    private static function attach(Business $b, Item $item, array $good, ?string $userId): FeedGood
    {
        $row = new FeedGood;
        $row->forceFill(['business_id' => $b->getKey(), 'item_id' => $item->getKey(), 'created_by' => $userId] + self::words($b, $good))->save();
        $row->setRelation('item', $item);
        ClosedGoods::forget((string) $item->getKey());
        self::track($b, $row, $userId);
        Audit::record('commerce.feed_shop.good.created', $row, summary: (string) __('feed_goods.audit.created', ['name' => $item->name], 'bn'), meta: ['kind' => $row->kind], business: $b);

        return $row;
    }

    /** What has a day on its packet is kept by lot and expiry; never switched off here. */
    private static function track(Business $b, FeedGood $row, ?string $userId): void
    {
        $item = $row->item;

        if (in_array($row->kind, FeedGood::EXPIRES, true) && ! (LotTracker::tracks($item) && LotTracker::tracksExpiry($item))) {
            LotService::setTracking($b, $item, true, true, $userId);
            $item->refresh();
        }
    }

    private static function tracked(FeedGood $row): bool
    {
        return LotTracker::tracks($row->item);
    }

    /** @param array<string, mixed> $good @return array<string, mixed> @throws FeedGoodException company */
    private static function words(Business $b, array $good): array
    {
        $company = null;

        if (filled($good['company_party_id'] ?? null)) {
            $company = Party::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->find($good['company_party_id']) ?? throw new FeedGoodException('company', [], 'company_party_id');
            Suppliers::ensureRole($company);
        }

        return [
            'kind' => $good['kind'], 'animals' => array_values((array) ($good['animals'] ?? [])) ?: null, 'company_party_id' => $company?->getKey(), 'company_name' => $company !== null ? null : (($good['company_name'] ?? null) ?: null),
            'keep_cool' => (bool) ($good['keep_cool'] ?? false), 'after_days' => ($good['after_days'] ?? null) ?: null, 'note' => ($good['note'] ?? null) ?: null,
            'expiry_days' => filled($good['expiry_days'] ?? null) ? (int) $good['expiry_days'] : null, // batch 37 (M60.04)
        ];
    }
}
