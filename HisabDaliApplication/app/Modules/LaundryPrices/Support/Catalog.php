<?php

namespace App\Modules\LaundryPrices\Support;

use App\Models\Business;
use App\Modules\Items\Models\Item;
use App\Modules\LaundryPrices\Models\LaundryGarment;
use App\Modules\LaundryPrices\Models\LaundryWork;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M43.02 The only writer of laundry_garments and laundry_works, and of the
 * item behind each kind of work. Nothing is deleted, only taken out of use:
 * old orders name them. Added by hand (batch 27).
 */
final class Catalog
{
    /** @return Collection<int, LaundryGarment> in use, in the order of the list */
    public static function garments(Business $business, bool $all = false): Collection
    {
        return self::rows(LaundryGarment::class, $business, $all);
    }

    /** @return Collection<int, LaundryWork> in use, in the order of the list */
    public static function works(Business $business, bool $all = false): Collection
    {
        return self::rows(LaundryWork::class, $business, $all);
    }

    /** @param array<string, mixed> $data name_bn, name_en, pieces, sort, icon, key @throws LaundryException name_used, many */
    public static function saveGarment(Business $business, ?LaundryGarment $garment, array $data, ?string $userId): LaundryGarment
    {
        return DB::transaction(function () use ($business, $garment, $data, $userId) {
            self::lock($business);
            $row = $garment === null ? self::fresh(new LaundryGarment, $business, 'garments_max', $userId) : LaundryGarment::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->findOrFail($garment->getKey());
            self::nameFree($business, $row, (string) $data['name_bn']);

            return self::write($business, $row, array_intersect_key($data, array_flip(['name_bn', 'name_en', 'pieces', 'sort', 'icon', 'key'])), 'garment');
        });
    }

    /** By the piece or by the kilo is fixed once it is written: prices and old orders stand on it. @param array<string, mixed> $data name_bn, name_en, unit, days, sort, key @throws LaundryException name_used, many */
    public static function saveWork(Business $business, ?LaundryWork $work, array $data, ?string $userId): LaundryWork
    {
        return DB::transaction(function () use ($business, $work, $data, $userId) {
            self::lock($business);
            $row = $work === null ? self::fresh(new LaundryWork, $business, 'works_max', $userId) : LaundryWork::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->findOrFail($work->getKey());
            self::nameFree($business, $row, (string) $data['name_bn']);
            $data = array_intersect_key($data, array_flip(['name_bn', 'name_en', 'days', 'sort', 'key', ...($row->exists ? [] : ['unit'])]));

            if (! $row->exists) {
                $row->forceFill(['item_id' => LaundryItems::forWork($business->fresh(), (string) $data['name_bn'], $data['name_en'] ?? null, (string) ($data['unit'] ?? LaundryWork::PIECE))->getKey()]);
            } elseif ($row->name_bn !== $data['name_bn'] || $row->name_en !== ($data['name_en'] ?? null)) {
                $row->item()->first()?->fill(['name' => $data['name_bn'], 'name_en' => $data['name_en'] ?? null])->save();
            }

            return self::write($business, $row, $data, 'work');
        });
    }

    /** Take out of use, or into use again. @throws LaundryException name_used */
    public static function setActive(LaundryGarment|LaundryWork $given, bool $on): void
    {
        DB::transaction(function () use ($given, $on) {
            $business = Business::query()->whereKey($given->business_id)->lockForUpdate()->firstOrFail();
            $row = $given::query()->withoutGlobalScope('business')->findOrFail($given->getKey());

            if ($row->active !== $on) {
                $on && self::nameFree($business, $row, (string) $row->name_bn);
                $row->forceFill(['active' => $on])->save();
                Audit::record('service.laundry.'.$row->auditType().'.'.($on ? 'restored' : 'archived'), $row, summary: __('laundry_prices.audit.'.($on ? 'restored' : 'archived'), ['name' => $row->name_bn], 'bn'), business: $business);
            }
        });
    }

    /**
     * Names to start from, never a price. What the laundry has already, by key or by name, is left out.
     *
     * @param  list<string>  $garments
     * @param  list<string>  $works  keys of config('hisabdali.laundry.garments') and .works
     */
    public static function fromSamples(Business $business, array $garments, array $works, ?string $userId): int
    {
        return DB::transaction(function () use ($business, $garments, $works, $userId) {
            self::lock($business);
            $done = 0;

            foreach ([['garments', $garments, LaundryGarment::class], ['works', $works, LaundryWork::class]] as [$list, $keys, $class]) {
                $have = self::rows($class, $business, true);
                $names = $have->mapWithKeys(fn (Model $r) => [Item::normalizeName((string) $r->name_bn) => true])->all();
                $sort = (int) $have->max('sort');

                foreach (array_intersect_key((array) LaundrySettings::get($list), array_flip($keys)) as $key => $sample) {
                    if (isset($names[Item::normalizeName($sample['bn'])]) || $have->contains('key', $key)) {
                        continue;
                    }

                    $data = ['key' => $key, 'name_bn' => $sample['bn'], 'name_en' => $sample['en'], 'sort' => ++$sort];
                    $class === LaundryGarment::class
                        ? self::saveGarment($business, null, $data + ['pieces' => $sample['pieces'] ?? 1], $userId)
                        : self::saveWork($business, null, $data + ['unit' => $sample['unit'] ?? LaundryWork::PIECE, 'days' => $sample['days'] ?? 2], $userId);
                    $done++;
                }
            }

            return $done;
        });
    }

    private static function rows(string $class, Business $business, bool $all): Collection
    {
        return $class::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->when(! $all, fn ($q) => $q->where('active', true))->orderBy('sort')->orderBy('name_bn')->get();
    }

    private static function fresh(Model $row, Business $business, string $limit, ?string $userId): Model
    {
        if ($row::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->count() >= ($most = (int) LaundrySettings::get($limit))) {
            throw new LaundryException('many', ['n' => Display::number($most)], 'name_bn');
        }

        return $row->forceFill(['business_id' => $business->getKey(), 'created_by' => $userId]);
    }

    private static function write(Business $business, Model $row, array $data, string $what): Model
    {
        // An empty box for the order in the list: it stays (a new row: at the end).
        if (array_key_exists('sort', $data) && blank($data['sort'])) {
            unset($data['sort']);
        }

        $fresh = ! $row->exists;
        $facts = fn () => $row->only(['name_bn', 'name_en', $what === 'work' ? 'days' : 'pieces', 'sort']);
        $before = $fresh ? [] : $facts();
        $row->forceFill($data)->save();
        $changes = $fresh ? [] : Audit::compare($before, $facts());

        if ($fresh || $changes !== []) {
            Audit::record('service.laundry.'.$row->auditType().'.'.($fresh ? 'created' : 'updated'), $row, summary: __('laundry_prices.audit.'.($fresh ? 'created' : 'updated'), ['name' => $row->name_bn], 'bn'), changes: $changes, business: $business);
        }

        return $row;
    }

    /** @throws LaundryException name_used */
    private static function nameFree(Business $business, Model $row, string $name): void
    {
        $taken = $row::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('active', true)->when($row->exists, fn ($q) => $q->whereKeyNot($row->getKey()))
            ->pluck('name_bn')->contains(fn ($n) => Item::normalizeName((string) $n) === Item::normalizeName($name));

        if ($taken) {
            throw new LaundryException('name_used', ['name' => $name], 'name_bn');
        }
    }

    private static function lock(Business $business): void
    {
        Business::query()->whereKey($business->getKey())->lockForUpdate()->first();
    }
}
