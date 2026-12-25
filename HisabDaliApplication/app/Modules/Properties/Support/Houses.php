<?php

namespace App\Modules\Properties\Support;

use App\Models\Asset;
use App\Models\Business;
use App\Modules\Assets\Support\AssetRegister;
use App\Modules\Properties\Models\RentHouse;
use App\Modules\Properties\Models\RentUnit;
use App\Support\Audit\Audit;
use App\Support\BanglaInput;
use App\Support\Display;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M55.01 The only writer of rent_houses. Each is an asset of M33 (type
 * rent_house, made and put away through AssetRegister). The change log says
 * which house, never an address. Added by hand (batch 33).
 */
final class Houses
{
    /** Houses in use by name, as people count. @return Collection<int, RentHouse> */
    public static function active(Business $business): Collection
    {
        return self::query($business)->active()->get()->sort(fn (RentHouse $a, RentHouse $b) => strnatcasecmp((string) $a->name, (string) $b->name))->values();
    }

    /** @return Collection<int, RentHouse> */
    public static function away(Business $business): Collection
    {
        return self::query($business)->whereNotNull('archived_at')->orderBy('name')->get();
    }

    /** id => name for a picker. @return array<string, string> */
    public static function options(Business $business, ?string $keep = null): array
    {
        $all = self::active($business);

        if ($keep !== null && ! $all->contains(fn (RentHouse $h) => (string) $h->getKey() === $keep) && ($one = self::find($business, $keep)) !== null) {
            $all = $all->push($one);
        }

        return $all->mapWithKeys(fn (RentHouse $h) => [(string) $h->getKey() => $h->label()])->all();
    }

    public static function find(Business $business, ?string $id): ?RentHouse
    {
        return $id !== null && Str::isUuid($id) ? self::query($business)->find($id) : null;
    }

    /** Where the business is, for the form of a new house: asked once, only proposed here. @return array{district: ?string, upazila: ?string, address: ?string} */
    public static function place(Business $business): array
    {
        return ['district' => $business->district, 'upazila' => $business->upazila, 'address' => $business->address];
    }

    /**
     * @param  array<string, mixed>  $data  name, kind, district, upazila, address, floors, words
     *
     * @throws RentException name, there, too_many
     */
    public static function add(Business $business, array $data, string $userId): RentHouse
    {
        return DB::transaction(function () use ($business, $data, $userId) {
            RentSettings::lock($business);
            $most = (int) RentSettings::get('houses_max');
            self::query($business)->active()->count() < $most || throw new RentException('too_many', ['n' => Display::number($most)], 'name', 'rent_houses');
            $house = new RentHouse;
            $house->forceFill(['business_id' => $business->getKey(), 'created_by' => $userId]);
            self::fill($business, $house, $data);
            $asset = AssetRegister::create(RentHouse::ASSET, ['name' => self::assetName($house), 'ownership' => 'own'], [], $business);
            $house->forceFill(['asset_id' => (string) $asset->getKey()])->save();
            self::log('created', $house->setRelation('asset', $asset));

            return $house;
        });
    }

    /** @param array<string, mixed> $data @throws RentException name, there */
    public static function update(RentHouse $house, array $data): RentHouse
    {
        return DB::transaction(function () use ($house, $data) {
            [$business, $row] = self::fresh($house);
            self::fill($business, $row, $data);

            if (! $row->isDirty()) {
                return $row;
            }

            $renamed = $row->isDirty('name');
            $fields = array_values(array_diff(array_keys($row->getDirty()), ['name_key', 'data_enc']));
            $row->save();

            if ($renamed) {
                self::rename($row->asset, self::assetName($row), $business);

                foreach ($row->units()->with('asset')->get() as $unit) {
                    self::rename($unit->asset, Units::assetName($row, $unit), $business);
                }
            }

            self::log('updated', $row, ['fields' => $fields]);

            return $row;
        });
    }

    /** Out of the lists; the units go first, one by one or let go by themselves. @throws RentException away, has_units */
    public static function putAway(RentHouse $house): RentHouse
    {
        return DB::transaction(function () use ($house) {
            [, $row] = self::fresh($house);
            $row->isActive() || throw new RentException('away', ['name' => $row->label()], 'form', 'rent_houses');
            $n = RentUnit::query()->withoutGlobalScope('business')->where('house_id', $row->getKey())->active()->count();
            $n === 0 || throw new RentException('has_units', ['n' => Display::number($n)], 'form', 'rent_houses');
            // First the row: AssetRegister asks holding(), and a house in use is closed only here.
            $row->forceFill(['archived_at' => now()])->save();
            AssetRegister::changeStatus($row->asset, Asset::ARCHIVED, null, RentSettings::today());
            self::log('put_away', $row);

            return $row;
        });
    }

    /** @throws RentException there */
    public static function back(RentHouse $house): RentHouse
    {
        return DB::transaction(function () use ($house) {
            [$business, $row] = self::fresh($house);

            if ($row->isActive()) {
                return $row;
            }

            self::free($business, $row);
            AssetRegister::restore($row->asset);
            $row->forceFill(['archived_at' => null])->save();
            self::log('back', $row);

            return $row;
        });
    }

    /** For AssetRegister::uses(): a house or unit in use is put away on its own page, not on the page of assets. @return list<string> */
    public static function holding(Asset $asset): array
    {
        $class = [RentHouse::ASSET => RentHouse::class, RentUnit::ASSET => RentUnit::class][$asset->asset_type] ?? null;

        return $class !== null && $class::query()->withoutGlobalScope('business')->active()->whereKey($asset->getKey())->exists() ? [(string) __('rent_houses.asset_in_use')] : [];
    }

    /** M01.05: the owner's account is deleted and the business closed with it: addresses, words, meters and rents asked for go. */
    public static function forget(string $userId): void
    {
        $closed = DB::table('businesses')->where('owner_id', $userId)->where('status', 'closed')->select('id');
        DB::table('rent_houses')->whereIn('business_id', clone $closed)->update(['data_enc' => null]);
        DB::table('rent_units')->whereIn('business_id', clone $closed)->update(['data_enc' => null]);
    }

    /** Encrypted part of a house or unit, as it is written; null when there is nothing in it. @param array<string, mixed> $content */
    public static function pack(array $content): ?string
    {
        $content = array_filter($content, fn ($v) => $v !== null && $v !== '');
        ksort($content);

        return $content === [] ? null : (string) json_encode($content, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    /** @param array<string, mixed> $data */
    public static function clean(array $data): array
    {
        return array_map(fn ($v) => is_string($v) ? (trim($v) === '' ? null : trim($v)) : $v, $data);
    }

    // ------------------------------------------------------------------ steps

    /** @param array<string, mixed> $data */
    private static function fill(Business $business, RentHouse $house, array $data): void
    {
        $given = self::clean($data);
        $house->forceFill(array_filter(array_intersect_key($given, array_flip(['name', 'kind', 'district', 'upazila', 'floors'])), fn ($v, $k) => $v !== null || ! in_array($k, ['name', 'kind'], true), ARRAY_FILTER_USE_BOTH));
        $house->name_key = mb_substr(mb_strtolower((string) preg_replace('/[^\p{L}\p{M}\p{N}]+/u', '', (string) BanglaInput::digits((string) $house->name))), 0, 80);
        $house->name_key === '' && throw new RentException('name', [], 'name', 'rent_houses');
        $packed = self::pack(array_replace($house->content(), array_intersect_key($given, array_flip(RentHouse::HIDDEN))));
        // The same words in a new envelope are no change.
        $packed === $house->data || $house->data = $packed;
        $house->isDirty('name_key') && self::free($business, $house);
    }

    private static function free(Business $business, RentHouse $house): void
    {
        self::query($business)->active()->where('name_key', $house->name_key)->when($house->exists, fn ($q) => $q->whereKeyNot($house->getKey()))->exists()
            && throw new RentException('there', ['name' => $house->label()], 'name', 'rent_houses');
    }

    private static function rename(?Asset $asset, string $name, Business $business): void
    {
        $asset === null || $asset->name === $name || AssetRegister::update($asset, ['name' => $name], $asset->typeAttributes(), $business);
    }

    private static function assetName(RentHouse $house): string
    {
        return mb_substr((string) $house->name, 0, 120);
    }

    /** @return array{0: Business, 1: RentHouse} */
    private static function fresh(RentHouse $house): array
    {
        $business = Business::query()->findOrFail($house->business_id);
        RentSettings::lock($business);

        return [$business, RentHouse::query()->withoutGlobalScope('business')->whereKey($house->getKey())->lockForUpdate()->firstOrFail()];
    }

    private static function query(Business $business): Builder
    {
        return RentHouse::query()->withoutGlobalScope('business')->where('rent_houses.business_id', $business->getKey());
    }

    /** @param array<string, mixed> $meta */
    private static function log(string $what, RentHouse $house, array $meta = []): void
    {
        Audit::record('home.rent.house.'.$what, $house, summary: __('rent_houses.audit.'.$what, [], 'bn'), meta: $meta, business: (string) $house->business_id);
    }
}
