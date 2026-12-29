<?php

namespace App\Modules\BakeSupplies\Support;

use App\Models\Business;
use App\Modules\BakeOrders\Support\BakeOrderException;
use App\Modules\BakeOrders\Support\Customers;
use App\Modules\BakeSupplies\Models\BakeOutlet;
use App\Modules\BakeSupplies\Models\BakeOutletPrice;
use App\Modules\Items\Models\Item;
use App\Modules\SchoolOrders\Support\Goods;
use App\Modules\Stock\Models\StockLocation;
use App\Modules\Stock\Support\Stores;
use App\Support\Audit\Audit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M67.04 The only writer of outlets and of what they take. A shop is an
 * ordinary customer, chosen or new; days to pay are written on that customer
 * (credit_days). An own outlet is a store of the business, never the main one.
 * With entries it is closed, not deleted. Prices count from a day on, so a new
 * one never touches what was given before. Added by hand (batch 40).
 */
final class Outlets
{
    /** @return Builder<BakeOutlet> */
    public static function query(Business $b): Builder
    {
        return BakeOutlet::query()->withoutGlobalScope('business')->where('bake_outlets.business_id', $b->getKey());
    }

    /** One, or 404. */
    public static function find(Business $b, string $id): BakeOutlet
    {
        Str::isUuid($id) || abort(404);

        return self::query($b)->with(['party', 'store'])->find($id) ?? abort(404);
    }

    /** In the order of the round. @return Collection<string, BakeOutlet> by id */
    public static function round(Business $b, bool $open = true): Collection
    {
        return self::query($b)->with(['party', 'store'])->when($open, fn ($q) => $q->where('state', BakeOutlet::OPEN))->orderBy('sort')->orderBy('created_at')->orderBy('id')->get()->keyBy(fn (BakeOutlet $o) => (string) $o->getKey());
    }

    /**
     * $data: kind; of a shop: party_id, or party_name and party_mobile; credit_days; of an own outlet: stock_location_id or store_name; sort, note.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws SupplyException taken, store, store_name; BakeOrderException party, same_name
     */
    public static function add(Business $b, array $data, ?string $userId): BakeOutlet
    {
        return DB::transaction(function () use ($b, $data, $userId) {
            Business::query()->whereKey($b->getKey())->lockForUpdate()->first();
            $row = new BakeOutlet;
            $row->forceFill(['business_id' => $b->getKey(), 'kind' => $data['kind'], 'created_by' => $userId] + self::words($data, 1 + (int) self::query($b)->max('sort')));

            if ($row->isShop()) {
                $party = Customers::pick($b, $data, 'bake_supplies');
                self::query($b)->where('party_id', $party->getKey())->exists() && throw new SupplyException('taken', ['name' => $party->name], 'party_id');
                $row->forceFill(['party_id' => $party->getKey()])->setRelation('party', $party);
                self::days($row, $data);
            } else {
                $store = self::store($b, $data);
                self::query($b)->where('stock_location_id', $store->getKey())->exists() && throw new SupplyException('taken', ['name' => $store->name], 'stock_location_id');
                $row->forceFill(['stock_location_id' => $store->getKey()])->setRelation('store', $store);
            }

            $row->save();
            Audit::record('commerce.bakery.outlet.created', $row, summary: (string) __('bake_supplies.audit.outlet_created', ['name' => $row->label()], 'bn'), meta: ['kind' => $row->kind], business: $b);

            return $row;
        });
    }

    /** Place on the round, days to pay, note. @param array<string, mixed> $data */
    public static function change(Business $b, BakeOutlet $outlet, array $data): void
    {
        DB::transaction(function () use ($b, $outlet, $data) {
            $row = self::lock($b, $outlet);
            $row->forceFill(self::words($data, (int) $row->sort));
            $fields = array_keys($row->getDirty());
            $row->save();
            $row->isShop() && self::days($row, $data) && $fields[] = 'credit_days';
            $fields === [] || Audit::record('commerce.bakery.outlet.updated', $row, summary: (string) __('bake_supplies.audit.outlet_updated', ['name' => $row->label()], 'bn'), meta: ['fields' => $fields], business: $b);
        });
    }

    /** Off the round, or on it again; what it owes stays. */
    public static function setOpen(Business $b, BakeOutlet $outlet, bool $open): void
    {
        DB::transaction(function () use ($b, $outlet, $open) {
            $row = self::lock($b, $outlet);

            if ($row->isOpen() !== $open) {
                $row->forceFill(['state' => $open ? BakeOutlet::OPEN : BakeOutlet::CLOSED])->save();
                Audit::record('commerce.bakery.outlet.'.($open ? 'opened' : 'closed'), $row, summary: (string) __('bake_supplies.audit.outlet_'.($open ? 'opened' : 'closed'), ['name' => $row->label()], 'bn'), business: $b);
            }
        });
    }

    /** Written by mistake: gone; the customer or the store stays. @throws SupplyException in_use */
    public static function remove(Business $b, BakeOutlet $outlet): void
    {
        DB::transaction(function () use ($b, $outlet) {
            $row = self::lock($b, $outlet);
            $row->supplies()->exists() && throw new SupplyException('in_use', ['name' => $row->label()]);
            Audit::record('commerce.bakery.outlet.deleted', $row, summary: (string) __('bake_supplies.audit.outlet_deleted', ['name' => $row->label()], 'bn'), business: $b);
            $row->delete();
        });
    }

    /** Stores that can be an own outlet: not the main one, no field, no site, not taken yet. @return array<string, string> */
    public static function stores(Business $b): array
    {
        return self::freeStores($b)->orderBy('name')->pluck('name', 'id')->all();
    }

    // -------------------------------------------------------------- what they take

    /**
     * What each outlet takes on a day and its own price.
     *
     * @param  list<string>  $outletIds
     * @return array<string, array<string, array{usual: bool, price: ?int, from: string}>> by outlet, by item
     */
    public static function terms(Business $b, array $outletIds, string $day): array
    {
        $out = array_fill_keys($outletIds, []);

        foreach (BakeOutletPrice::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->whereIn('bake_outlet_id', $outletIds)->where('from_on', '<=', $day)->orderBy('from_on')->get() as $p) {
            // The later row stands over the earlier one.
            $out[(string) $p->bake_outlet_id][(string) $p->item_id] = ['usual' => $p->usual, 'price' => $p->price_paisa, 'from' => $p->from_on->toDateString()];
        }

        return $out;
    }

    /**
     * Price of these goods for a shop on a day: its own, else the common price list or selling price.
     *
     * @param  Collection<string, Item>  $items
     * @param  array<string, array{usual: bool, price: ?int, from: string}>  $terms  of terms()
     * @return array<string, ?int> paisa by item id, null when there is none
     */
    public static function rates(Business $b, BakeOutlet $outlet, Collection $items, array $terms, string $day): array
    {
        $common = Goods::rates($b, $items, $outlet->party_id === null ? null : (string) $outlet->party_id, $day);

        return $items->map(fn (Item $i, string $id) => $terms[$id]['price'] ?? $common[$id] ?? null)->all();
    }

    /**
     * Usual goods and own prices from a day on; only what differs from what stood is written.
     *
     * @param  array<string, array{usual: bool, price: ?int}>  $goods  by item id
     *
     * @throws SupplyException goods
     */
    public static function setGoods(Business $b, BakeOutlet $outlet, string $from, array $goods, ?string $userId): int
    {
        return DB::transaction(function () use ($b, $outlet, $from, $goods, $userId) {
            $row = self::lock($b, $outlet);
            $items = Goods::items($b, array_map(strval(...), array_keys($goods)));
            $stood = self::terms($b, [(string) $row->getKey()], $from)[(string) $row->getKey()];
            $names = [];

            foreach ($goods as $id => $new) {
                $item = $items->get((string) $id) ?? throw new SupplyException('goods', [], 'goods');
                $was = $stood[(string) $id] ?? ['usual' => false, 'price' => null];

                if ($was['usual'] === $new['usual'] && $was['price'] === $new['price']) {
                    continue;
                }

                $p = BakeOutletPrice::query()->withoutGlobalScope('business')->where('bake_outlet_id', $row->getKey())->where('item_id', $id)->where('from_on', $from)->first()
                    ?? (new BakeOutletPrice)->forceFill(['business_id' => $b->getKey(), 'bake_outlet_id' => $row->getKey(), 'item_id' => $id, 'from_on' => $from, 'created_by' => $userId]);
                $p->forceFill(['usual' => $new['usual'], 'price_paisa' => $new['price']])->save();
                $names[] = (string) $item->name;
            }

            $names === [] || Audit::record('commerce.bakery.outlet.prices', $row, summary: (string) __('bake_supplies.audit.outlet_goods', ['name' => $row->label()], 'bn'), meta: ['goods' => $names, 'from' => $from], business: $b);

            return count($names);
        });
    }

    /** Locked, inside a transaction. */
    public static function lock(Business $b, BakeOutlet $outlet): BakeOutlet
    {
        return self::query($b)->lockForUpdate()->findOrFail($outlet->getKey())->load(['party', 'store']);
    }

    /** Words of businesses this owner had; the books stay. */
    public static function forget(string $userId): void
    {
        $closed = DB::table('businesses')->where('owner_id', $userId)->where('status', 'closed')->select('id');
        DB::table('bake_outlets')->whereIn('business_id', $closed)->update(['note' => null]);
        DB::table('bake_supplies')->whereIn('business_id', $closed)->update(['note' => null, 'undone_word' => null]);
    }

    // ------------------------------------------------------------------ steps

    /** @return Builder<StockLocation> */
    private static function freeStores(Business $b): Builder
    {
        return StockLocation::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->active()->noSites()->where('is_default', false)->where('kind', '!=', 'field')->whereNotIn('id', self::query($b)->whereNotNull('stock_location_id')->select('stock_location_id'));
    }

    /** @param array<string, mixed> $data @throws SupplyException store, store_name */
    private static function store(Business $b, array $data): StockLocation
    {
        if (filled($data['stock_location_id'] ?? null)) {
            return self::freeStores($b)->find($data['stock_location_id']) ?? throw new SupplyException('store', [], 'stock_location_id');
        }

        $name = trim((string) ($data['store_name'] ?? ''));
        $name === '' && throw new SupplyException('store', [], 'store_name');
        Stores::ensureDefault($b);
        Stores::nameTaken((string) $b->getKey(), $name) && throw new SupplyException('store_name', ['name' => $name], 'store_name');
        $store = new StockLocation(['name' => $name, 'kind' => 'own_store']);
        $store->forceFill(['business_id' => $b->getKey()])->save();

        return $store;
    }

    /** @param array<string, mixed> $data @return array<string, mixed> */
    private static function words(array $data, int $sort): array
    {
        return ['sort' => filled($data['sort'] ?? null) ? (int) $data['sort'] : $sort, 'note' => ($data['note'] ?? null) ?: null];
    }

    /** Only who may set the terms of a customer sends it. @param array<string, mixed> $data */
    private static function days(BakeOutlet $row, array $data): bool
    {
        if (! array_key_exists('credit_days', $data)) {
            return false;
        }

        $days = filled($data['credit_days']) ? (int) $data['credit_days'] : null;

        if ($row->party->credit_days === $days) {
            return false;
        }

        $row->party->forceFill(['credit_days' => $days])->save();

        return true;
    }
}
