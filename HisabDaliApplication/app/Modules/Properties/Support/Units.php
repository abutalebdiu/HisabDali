<?php

namespace App\Modules\Properties\Support;

use App\Models\Asset;
use App\Models\Business;
use App\Modules\Assets\Support\AssetRegister;
use App\Modules\Flats\Support\Flats;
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
 * M55.01 The only writer of rent_units: what is let in a house. Each is an
 * asset of M33 (type rent_unit). Whether it is let is read from the tenants
 * (Tenants\Support\Tenancies); here stands only what the owner says while
 * nobody rents it. The rent asked for is a note of the owner: no bill comes
 * from it. Added by hand (batch 33).
 */
final class Units
{
    /** Units in use: empty ones first, then by house and number; with house and tenants of now. @return Collection<int, RentUnit> */
    public static function active(Business $business, ?string $houseId = null): Collection
    {
        return self::sorted(self::query($business)->active()->when($houseId !== null, fn ($q) => $q->where('house_id', $houseId))->with(['house', 'tenanciesNow.party'])->get());
    }

    /** @return Collection<int, RentUnit> */
    public static function away(Business $business): Collection
    {
        return self::sorted(self::query($business)->whereNotNull('rent_units.archived_at')->with(['house', 'tenanciesNow'])->get());
    }

    public static function find(Business $business, ?string $id): ?RentUnit
    {
        return $id !== null && Str::isUuid($id) ? self::query($business)->with(['house', 'tenanciesNow.party'])->find($id) : null;
    }

    /** Units somebody can move into: empty, or shared with room for more. @return array<string, string> id => "শাপলা ভবন, A1" */
    public static function open(Business $business, ?string $not = null): array
    {
        $most = (int) RentSettings::get('shared_max');

        return self::active($business)->filter(fn (RentUnit $u) => (string) $u->getKey() !== $not && ($u->tenanciesNow->isEmpty() || ($u->shared && $u->tenanciesNow->count() < $most)))
            ->mapWithKeys(fn (RentUnit $u) => [(string) $u->getKey() => $u->fullLabel().' ('.$u->stateLabel().')'])->all();
    }

    /** How many of each state. @param Collection<int, RentUnit> $units @return array<string, int> */
    public static function counts(Collection $units): array
    {
        return array_replace(array_fill_keys(RentUnit::STATES, 0), $units->countBy(fn (RentUnit $u) => $u->state())->all());
    }

    /**
     * @param  array<string, mixed>  $data  number, kind, floor, sq_ft, rooms, use, use_on, shared, rent (paisa), power_meter, gas_meter, words
     *
     * @throws RentException number, there, too_many, house_away
     */
    public static function add(RentHouse $house, array $data, string $userId): RentUnit
    {
        return DB::transaction(function () use ($house, $data, $userId) {
            [$business, $house] = self::house($house);
            $unit = self::make($business, $house, $data, $userId);
            self::log('created', $unit);

            return $unit;
        });
    }

    /**
     * Many in one go, all or none. A number that is there already is left
     * out, so a form sent twice makes them once.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return Collection<int, RentUnit> the new ones
     *
     * @throws RentException nothing, twice, too_many, house_away
     */
    public static function many(RentHouse $house, array $rows, string $userId): Collection
    {
        return DB::transaction(function () use ($house, $rows, $userId) {
            [$business, $house] = self::house($house);
            $rows = array_values(array_filter($rows, fn (array $r) => trim((string) ($r['number'] ?? '')) !== ''));
            $rows === [] && throw new RentException('nothing', [], 'rows');
            $have = self::numbers($house);
            $seen = [];
            $made = collect();

            foreach ($rows as $row) {
                $key = Flats::key($row['number']);
                isset($seen[$key]) && throw new RentException('twice', ['number' => Display::digits((string) $row['number'])], 'rows');
                $seen[$key] = true;
                isset($have[$key]) || $made->push(self::make($business, $house, $row, $userId));
            }

            $made->isEmpty() || Audit::record('home.rent.unit.many', $house, summary: __('rent_units.audit.many', [], 'bn'), meta: ['units' => $made->count()], business: $business);

            return $made;
        });
    }

    /** Keys of the numbers in use in a house. @return array<string, true> */
    public static function numbers(RentHouse $house): array
    {
        return RentUnit::query()->withoutGlobalScope('business')->where('house_id', $house->getKey())->active()->pluck('number_key')->mapWithKeys(fn ($k) => [(string) $k => true])->all();
    }

    /** @param array<string, mixed> $data @throws RentException number, there, use_let, not_shared */
    public static function update(RentUnit $unit, array $data): RentUnit
    {
        return DB::transaction(function () use ($unit, $data) {
            [$business, $row] = self::fresh($unit);
            $now = $row->tenanciesNow()->count();
            self::fill($row->house, $row, $data);

            // Who rents it says it is let; the owner's word counts again when it is empty.
            if ($now > 0 && $row->use !== RentUnit::FREE) {
                throw new RentException('use_let', [], 'use');
            }
            if ($row->isDirty('shared') && ! $row->shared && $now > 1) {
                throw new RentException('not_shared', ['n' => Display::number($now)], 'shared');
            }
            if (! $row->isDirty()) {
                return $row;
            }

            $fields = array_values(array_diff(array_keys($row->getDirty()), ['number_key', 'data_enc']));
            $row->isDirty('shared') && $row->tenanciesNow()->update(['shared' => $row->shared]);
            $row->save();
            $asset = $row->asset;
            $name = self::assetName($row->house, $row);
            $asset->name === $name || AssetRegister::update($asset, ['name' => $name], $asset->typeAttributes(), $business);
            self::log('updated', $row, ['fields' => $fields]);

            return $row;
        });
    }

    /** Out of the lists: it is not there any more, or was written by mistake. @throws RentException away, lives */
    public static function putAway(RentUnit $unit): RentUnit
    {
        return DB::transaction(function () use ($unit) {
            [, $row] = self::fresh($unit);
            $row->isActive() || throw new RentException('away', ['unit' => $row->fullLabel()]);
            $row->tenanciesNow()->exists() && throw new RentException('lives');
            $row->forceFill(['archived_at' => now()])->save();
            AssetRegister::changeStatus($row->asset, Asset::ARCHIVED, null, RentSettings::today());
            self::log('put_away', $row);

            return $row;
        });
    }

    /** @throws RentException there, house_away */
    public static function back(RentUnit $unit): RentUnit
    {
        return DB::transaction(function () use ($unit) {
            [, $row] = self::fresh($unit);

            if ($row->isActive()) {
                return $row;
            }

            $row->house->isActive() || throw new RentException('house_away', ['house' => $row->house->label()]);
            self::free($row->house, $row);
            AssetRegister::restore($row->asset);
            $row->forceFill(['archived_at' => null])->save();
            self::log('back', $row);

            return $row;
        });
    }

    /** "শাপলা ভবন, A1" in the list of assets. */
    public static function assetName(RentHouse $house, RentUnit $unit): string
    {
        return mb_substr($house->name.', '.$unit->number, 0, 120);
    }

    // ------------------------------------------------------------------ steps

    /** @param Collection<int, RentUnit> $units @return Collection<int, RentUnit> */
    private static function sorted(Collection $units): Collection
    {
        $order = array_flip(RentUnit::STATES);

        return $units->sort(fn (RentUnit $a, RentUnit $b) => $order[$a->state()] <=> $order[$b->state()] ?: strnatcasecmp((string) $a->house?->name, (string) $b->house?->name)
            ?: ($a->floor ?? 999) <=> ($b->floor ?? 999) ?: strnatcasecmp((string) $a->number, (string) $b->number))->values();
    }

    /** @param array<string, mixed> $data */
    private static function make(Business $business, RentHouse $house, array $data, string $userId): RentUnit
    {
        $most = (int) RentSettings::get('units_max');
        self::query($business)->active()->count() < $most || throw new RentException('too_many', ['n' => Display::number($most)], 'number');
        $unit = new RentUnit;
        $unit->forceFill(['business_id' => $business->getKey(), 'house_id' => $house->getKey(), 'created_by' => $userId]);
        self::fill($house, $unit, $data);
        $asset = AssetRegister::create(RentUnit::ASSET, ['name' => self::assetName($house, $unit), 'ownership' => 'own'], [], $business);
        $unit->forceFill(['asset_id' => (string) $asset->getKey()])->save();

        return $unit->setRelation('asset', $asset)->setRelation('house', $house);
    }

    /** @param array<string, mixed> $data */
    private static function fill(RentHouse $house, RentUnit $unit, array $data): void
    {
        $given = Houses::clean($data);
        isset($given['number']) && $given['number'] = (string) BanglaInput::digits((string) $given['number']);
        $old = $unit->use;
        $unit->forceFill(array_filter(array_intersect_key($given, array_flip(['number', 'kind', 'floor', 'sq_ft', 'rooms', 'use', 'use_on', 'shared'])), fn ($v, $k) => $v !== null || ! in_array($k, ['number', 'kind', 'use', 'shared'], true), ARRAY_FILTER_USE_BOTH));
        $unit->use_on !== null && $unit->use_on->toDateString() > RentSettings::today() && throw new RentException('day_later', [], 'use_on');
        // Another word without a day begins today.
        $unit->exists && $old !== $unit->use && blank($given['use_on'] ?? null) && $unit->use_on = RentSettings::today();
        $unit->number_key = Flats::key($unit->number);
        $unit->number_key === '' && throw new RentException('number', [], 'number');
        $packed = Houses::pack(array_replace($unit->content(), array_intersect_key($given, array_flip(RentUnit::HIDDEN))));
        $packed === $unit->data || $unit->data = $packed;
        $unit->isDirty('number_key') && self::free($house, $unit);
    }

    private static function free(RentHouse $house, RentUnit $unit): void
    {
        RentUnit::query()->withoutGlobalScope('business')->where('house_id', $house->getKey())->active()->where('number_key', $unit->number_key)->when($unit->exists, fn ($q) => $q->whereKeyNot($unit->getKey()))->exists()
            && throw new RentException('there', ['number' => $unit->label()], 'number');
    }

    /** @return array{0: Business, 1: RentHouse} @throws RentException house_away */
    private static function house(RentHouse $house): array
    {
        $business = Business::query()->findOrFail($house->business_id);
        RentSettings::lock($business);
        $row = RentHouse::query()->withoutGlobalScope('business')->whereKey($house->getKey())->lockForUpdate()->firstOrFail();
        $row->isActive() || throw new RentException('house_away', ['house' => $row->label()], 'house_id');

        return [$business, $row];
    }

    /** @return array{0: Business, 1: RentUnit} */
    private static function fresh(RentUnit $unit): array
    {
        $business = Business::query()->findOrFail($unit->business_id);
        RentSettings::lock($business);

        return [$business, RentUnit::query()->withoutGlobalScope('business')->with('house')->whereKey($unit->getKey())->lockForUpdate()->firstOrFail()];
    }

    private static function query(Business $business): Builder
    {
        return RentUnit::query()->withoutGlobalScope('business')->where('rent_units.business_id', $business->getKey())->withMax('tenancies as last_until', 'until_on');
    }

    /** @param array<string, mixed> $meta */
    private static function log(string $what, RentUnit $unit, array $meta = []): void
    {
        Audit::record('home.rent.unit.'.$what, $unit, summary: __('rent_units.audit.'.$what, ['unit' => $unit->fullLabel()], 'bn'), meta: $meta, business: (string) $unit->business_id);
    }
}
