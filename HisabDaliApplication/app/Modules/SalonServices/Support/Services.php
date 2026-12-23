<?php

namespace App\Modules\SalonServices\Support;

use App\Models\Business;
use App\Models\ProductCategory;
use App\Models\Unit;
use App\Modules\Items\Models\Item;
use App\Modules\Ledger\Support\Money;
use App\Modules\SalonServices\Models\SalonService;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M42.01 The only writer of salon_services and salon_service_parts, and of
 * the item behind each.
 *
 *  - name, price and "in use" are the item's: an old bill keeps its own price.
 *  - a service is never deleted, only taken out of use (the item is archived).
 *  - a package is made of single services; what is in a package in use stays
 *    in use.
 *
 * Added by hand (batch 26).
 */
final class Services
{
    /** Offered now, in the order of the list. @return Collection<int, SalonService> */
    public static function active(Business $business): Collection
    {
        return self::all($business)->filter(fn (SalonService $s) => $s->active)->values();
    }

    /** Also those out of use. @return Collection<int, SalonService> */
    public static function all(Business $business): Collection
    {
        $kinds = array_flip((array) SalonSettings::get('kinds'));

        return SalonService::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->with('parts')->get()
            ->sortBy(fn (SalonService $s) => [$kinds[$s->kind] ?? 99, $s->is_package ? 1 : 0, $s->sort, $s->name_bn])->values();
    }

    /** The product row (type service) that POS, price lists, VAT and reports use. */
    public static function item(SalonService $service): Item
    {
        return $service->item;
    }

    /** The service behind an item, or null. */
    public static function ofItem(string $itemId): ?SalonService
    {
        return SalonService::query()->withoutGlobalScope('business')->where('item_id', $itemId)->first();
    }

    /**
     * How the income of a service is shared among the services in it, by their usual prices; in basis points, together
     * 10000. A service that is not a package has one part, itself. While no part has a price, each gets the same.
     *
     * @return list<array{service: SalonService, share_bp: int}>
     */
    public static function parts(SalonService $service): array
    {
        $parts = $service->is_package ? $service->parts->values() : collect();

        if ($parts->isEmpty()) {
            return [['service' => $service, 'share_bp' => 10000]];
        }

        $prices = $parts->map(fn (SalonService $p) => max(0, (int) $p->price_paisa))->all();

        if (array_sum($prices) === 0) {
            $prices = array_fill(0, count($prices), 1);
        }

        $total = array_sum($prices);
        $shares = array_map(fn (int $p) => intdiv($p * 10000, $total), $prices);
        $rests = array_map(fn (int $p) => ($p * 10000) % $total, $prices);
        arsort($rests);

        // What rounding left over goes to the largest rests, one each.
        foreach (array_slice(array_keys($rests), 0, 10000 - array_sum($shares)) as $i) {
            $shares[$i]++;
        }

        return $parts->map(fn (SalonService $p, int $i) => ['service' => $p, 'share_bp' => $shares[$i]])->all();
    }

    /**
     * @param  array<string, mixed>  $data  name_bn, name_en, kind, for_whom, minutes, price_paisa (null = none yet), price_from, is_package, parts (ids), note, sort
     *
     * @throws SalonException name_used, parts
     */
    public static function save(Business $business, ?SalonService $service, array $data, string $userId): SalonService
    {
        return DB::transaction(function () use ($business, $service, $data, $userId) {
            // One at a time per business: names are compared, parts have to stay.
            Business::query()->whereKey($business->getKey())->lockForUpdate()->first();
            $row = $service === null ? null : SalonService::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->findOrFail($service->getKey());
            $fresh = $row === null;
            $row ??= (new SalonService)->forceFill(['business_id' => $business->getKey(), 'created_by' => $userId]);
            $item = $fresh ? (self::loose($business, (string) $data['name_bn']) ?? self::newItem($business)) : Item::query()->withoutGlobalScope('business')->whereKey($row->item_id)->lockForUpdate()->firstOrFail();
            $before = $fresh ? [] : self::facts($row->setRelation('item', $item));

            if (! $item->isArchived()) {
                self::nameFree($business, (string) $data['name_bn'], $item->exists ? (string) $item->getKey() : null);
            }

            // A service sold before under this name keeps its price until another one is written.
            if ($fresh && $item->exists && ($data['price_paisa'] ?? null) === null && $item->sell_price !== null) {
                $data['price_paisa'] = Money::toPaisa((string) $item->sell_price);
            }

            $item->fill(['name' => $data['name_bn'], 'name_en' => $data['name_en'] ?? null, 'sell_price' => ($data['price_paisa'] ?? null) === null ? null : number_format($data['price_paisa'] / 100, 2, '.', '')])->save();
            $row->forceFill([
                'item_id' => $item->getKey(), 'kind' => $data['kind'], 'for_whom' => $data['for_whom'] ?? 'all', 'minutes' => (int) $data['minutes'],
                'price_from' => ($data['price_paisa'] ?? null) !== null && (bool) ($data['price_from'] ?? false), 'note' => $data['note'] ?? null, 'sort' => (int) ($data['sort'] ?? $row->sort ?? 0),
                // What it is does not change later: bills and commission of a package are shared by its parts.
                'is_package' => $fresh ? (bool) ($data['is_package'] ?? false) : $row->is_package,
            ])->save();
            $row->setRelation('item', $item);

            if ($row->is_package) {
                self::setParts($business, $row, array_values(array_unique((array) ($data['parts'] ?? []))));
            }

            $row->load('parts');
            $changes = $fresh ? [] : Audit::compare($before, self::facts($row));

            if ($fresh || $changes !== []) {
                Audit::record('service.salon.service.'.($fresh ? 'created' : 'updated'), $row, summary: __('salon_services.audit.'.($fresh ? 'created' : 'updated'), ['name' => $row->name_bn], 'bn'), changes: $changes, business: $business);
            }

            return $row;
        });
    }

    /**
     * Prices only, for many at once (the price page). Without a key the price stays; null takes it away.
     *
     * @param  array<string, int|null>  $prices  service id => paisa
     */
    public static function prices(Business $business, array $prices): int
    {
        return DB::transaction(function () use ($business, $prices) {
            Business::query()->whereKey($business->getKey())->lockForUpdate()->first();
            $done = 0;

            foreach (SalonService::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereIn('id', array_keys($prices))->get() as $row) {
                $new = $prices[(string) $row->getKey()];

                if ($row->price_paisa === $new) {
                    continue;
                }

                $before = self::facts($row);
                $row->item->forceFill(['sell_price' => $new === null ? null : number_format($new / 100, 2, '.', '')])->save();
                $new === null && $row->price_from && $row->forceFill(['price_from' => false])->save();
                Audit::record('service.salon.service.updated', $row, summary: __('salon_services.audit.updated', ['name' => $row->name_bn], 'bn'), changes: Audit::compare($before, self::facts($row)), business: $business);
                $done++;
            }

            return $done;
        });
    }

    /** Take a service out of use, or into use again. @throws SalonException in_package, part_off, name_used */
    public static function setActive(SalonService $service, bool $on): void
    {
        DB::transaction(function () use ($service, $on) {
            $business = Business::query()->whereKey($service->business_id)->lockForUpdate()->firstOrFail();
            $row = SalonService::query()->withoutGlobalScope('business')->with('parts')->findOrFail($service->getKey());

            if ($row->active === $on) {
                return;
            }

            if (! $on && ($in = $row->packages()->get()->first(fn (SalonService $p) => $p->active)) !== null) {
                throw new SalonException('in_package', ['name' => $in->label()]);
            }

            if ($on) {
                self::nameFree($business, $row->name_bn, (string) $row->item_id);

                if (($part = $row->parts->first(fn (SalonService $p) => ! $p->active)) !== null) {
                    throw new SalonException('part_off', ['name' => $part->label()]);
                }
            }

            $row->item->forceFill(['status' => $on ? Item::ACTIVE : Item::ARCHIVED, 'archived_at' => $on ? null : now()])->save();
            Audit::record('service.salon.service.'.($on ? 'restored' : 'archived'), $row, summary: __('salon_services.audit.'.($on ? 'restored' : 'archived'), ['name' => $row->name_bn], 'bn'), business: $business);
            $service->setRelation('item', $row->item);
        });
    }

    /**
     * The first list: names and minutes, no prices. What the salon has already by name is left out.
     *
     * @param  list<string>  $keys  keys of config('hisabdali.salon.samples')
     */
    public static function fromSamples(Business $business, array $keys, string $userId): int
    {
        $have = array_flip(self::names($business)->all());
        $done = 0;

        DB::transaction(function () use ($business, $keys, $userId, $have, &$done) {
            foreach (array_intersect_key((array) SalonSettings::get('samples'), array_flip($keys)) as $sample) {
                if (! isset($have[Item::normalizeName($sample['bn'])])) {
                    self::save($business, null, ['name_bn' => $sample['bn'], 'name_en' => $sample['en'], 'kind' => $sample['kind'], 'for_whom' => $sample['for'], 'minutes' => $sample['minutes'], 'price_paisa' => null], $userId);
                    $done++;
                }
            }
        });

        return $done;
    }

    /** May the page of the salon's QR code (M35.02) carry the price list? Only where M42 is on. */
    public static function hasPublicList(Business $business): bool
    {
        return in_array('M42', \App\Support\Fields\CustomFields::modulesOn($business), true);
    }

    /** Services in use that have a price, one on a line, or null; nothing about staff or income. */
    public static function publicList(Business $business): ?string
    {
        return self::active($business)->whereNotNull('price_paisa')->map(fn (SalonService $s) => $s->label().': '.$s->priceText())->implode("\n") ?: null;
    }

    /** Names of the services in use as they are compared. @return Collection<int, string> */
    public static function names(Business $business): Collection
    {
        return Item::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('item_type', 'service')->where('status', Item::ACTIVE)
            ->whereIn('id', SalonService::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->select('item_id'))->pluck('name')->map(fn ($n) => Item::normalizeName($n));
    }

    /** As the products page asks it: one item of a kind per name in use. @throws SalonException name_used */
    private static function nameFree(Business $business, string $name, ?string $itemId): void
    {
        $taken = Item::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('item_type', 'service')->where('status', Item::ACTIVE)
            ->when($itemId, fn ($q) => $q->whereKeyNot($itemId))->pluck('name')->contains(fn ($n) => Item::normalizeName($n) === Item::normalizeName($name));

        if ($taken) {
            throw new SalonException('name_used', ['name' => $name], 'name_bn');
        }
    }

    /**
     * A service on the list of products (M09) that is not in the salon's list yet: it is the same service, so its old
     * sales go on under one item instead of a second one with the same name.
     */
    private static function loose(Business $business, string $name): ?Item
    {
        return Item::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('item_type', 'service')->where('status', Item::ACTIVE)
            ->whereNotIn('id', SalonService::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->select('item_id'))->orderBy('created_at')->lockForUpdate()->get()
            ->first(fn (Item $i) => Item::normalizeName($i->name) === Item::normalizeName($name));
    }

    private static function newItem(Business $business): Item
    {
        $item = new Item(['item_type' => 'service', 'track_stock' => false, 'category_id' => ProductCategory::query()->where('key', 'other')->value('id'), 'base_unit_id' => Unit::query()->where('key', 'piece')->value('id')]);

        return $item->forceFill(['business_id' => $business->getKey()]);
    }

    /** @param list<string> $ids @throws SalonException parts, parts_nested */
    private static function setParts(Business $business, SalonService $package, array $ids): void
    {
        [$least, $most] = SalonSettings::get('package_parts');
        $had = DB::table('salon_service_parts')->where('package_id', $package->getKey())->pluck('service_id')->all();
        $parts = SalonService::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('is_package', false)->whereIn('id', $ids)->get()
            ->filter(fn (SalonService $s) => $s->active || in_array((string) $s->getKey(), $had, true));

        if (count($ids) < $least || count($ids) > $most || $parts->count() !== count($ids)) {
            throw new SalonException('parts', ['least' => Display::number($least), 'most' => Display::number($most)], 'parts');
        }

        DB::table('salon_service_parts')->where('package_id', $package->getKey())->delete();
        DB::table('salon_service_parts')->insert(array_map(fn (string $id, int $i) => [
            'id' => (string) \Illuminate\Support\Str::uuid7(), 'business_id' => $business->getKey(), 'package_id' => $package->getKey(), 'service_id' => $id, 'sort' => $i,
        ], $ids, array_keys($ids)));
    }

    /** What the change log compares. @return array<string, mixed> */
    private static function facts(SalonService $row): array
    {
        return ['name' => $row->name_bn, 'name_en' => $row->name_en, 'price_paisa' => $row->price_paisa, 'price_from' => $row->price_from, 'minutes' => $row->minutes, 'kind' => $row->kind, 'for_whom' => $row->for_whom, 'note' => $row->note, 'sort' => $row->sort,
            'parts' => $row->is_package ? $row->parts()->get()->map(fn (SalonService $p) => $p->name_bn)->implode(', ') : null];
    }
}
