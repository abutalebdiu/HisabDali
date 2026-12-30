<?php

namespace App\Modules\FishPonds\Support;

use App\Models\Asset;
use App\Models\Business;
use App\Modules\Assets\Support\AreaUnits;
use App\Modules\Assets\Support\AssetRegister;
use App\Modules\Assets\Support\AssetRuleException;
use App\Modules\FishPonds\Models\FishLeasePond;
use App\Modules\FishPonds\Models\FishPond;
use App\Modules\Livestock\Models\LivestockUnit;
use App\Modules\Livestock\Support\Heads;
use App\Modules\Livestock\Support\LivestockException;
use App\Modules\Livestock\Support\Records;
use App\Modules\Livestock\Support\Units;
use App\Support\Access\CurrentBusiness;
use App\Support\Audit\Audit;
use App\Support\BanglaInput;
use App\Support\Display;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M85.01 The ponds of a fish farm: a front on Livestock\Support\Units (form
 * pond) and the only writer of fish_ponds. A pond made on the pages of M30
 * is here too, as a pond to grow fish, until he says otherwise.
 *
 *     Ponds::all($business);                       // ponds in use, by name, with asset and fish
 *     Ponds::ofUse($business, ['brood', 'tank']);  // for the hatchery (M85.05)
 *     Ponds::name($unit); Ponds::use($unit); Ponds::area($unit);   // area in শতাংশ
 *     Ponds::shares(1000_00, $units);              // paisa by id of the unit, by size, exact
 *
 * Added by hand (batch 47).
 */
final class Ponds
{
    /** Ponds in use by name (closed ones too with $closed). @return Collection<int, LivestockUnit> with asset and fish */
    public static function all(Business $business, bool $closed = false): Collection
    {
        return self::query($business)->when(! $closed, fn ($q) => $q->whereHas('asset', fn ($a) => $a->withoutGlobalScope('business')->where('status', Asset::ACTIVE)))->get()->sortBy(fn (LivestockUnit $u) => $u->asset->name, SORT_NATURAL)->values();
    }

    /** One pond of this business, or 404. */
    public static function find(Business $business, string $unitId): LivestockUnit
    {
        Str::isUuid($unitId) || abort(404);

        return self::query($business)->whereKey($unitId)->first() ?? abort(404);
    }

    /** grow, nursery, brood or tank. */
    public static function use(LivestockUnit $unit): string
    {
        return $unit->fish?->use ?? 'grow';
    }

    /** pond, gher, canal or tank. */
    public static function kind(LivestockUnit $unit): string
    {
        return $unit->fish?->kind ?? 'pond';
    }

    public static function name(LivestockUnit $unit): string
    {
        return (string) $unit->asset->name;
    }

    /** @param list<string> $uses @return Collection<int, LivestockUnit> */
    public static function ofUse(Business $business, array $uses): Collection
    {
        return self::all($business)->filter(fn (LivestockUnit $u) => in_array(self::use($u), $uses, true))->values();
    }

    /** For a select. @param list<string>|null $uses @return array<string, string> id => name */
    public static function options(Business $business, ?array $uses = null): array
    {
        return ($uses === null ? self::all($business) : self::ofUse($business, $uses))->mapWithKeys(fn (LivestockUnit $u) => [(string) $u->getKey() => self::name($u)])->all();
    }

    /** Water area in শতাংশ, or null when he never said it. */
    public static function area(LivestockUnit $unit): ?float
    {
        $area = (float) ($unit->asset->typeAttributes()['water_area'] ?? 0);

        return $area > 0 ? $area : null;
    }

    /** "৩ বিঘা (৯৯ শতাংশ)" as he typed it, or "৬৬ শতাংশ"; null when unknown. */
    public static function size(LivestockUnit $unit): ?string
    {
        $dec = self::area($unit);

        if ($dec === null) {
            return null;
        }

        $base = Display::quantity(round($dec, 2)).' '.self::unitName(self::base(), app()->getLocale());
        [$size, $in] = self::typed($unit) ?? [$dec, self::base()];

        return $in === self::base() ? $base : Display::quantity($size).' '.self::unitName($in, app()->getLocale()).' ('.$base.')';
    }

    /** The size and unit he typed, while they still say the same as the asset (it can be changed on the pages of animals too). @return array{0: float, 1: string}|null */
    public static function typed(LivestockUnit $unit): ?array
    {
        $row = $unit->fish;
        $business = CurrentBusiness::get();
        $business = (string) $business?->getKey() === (string) $unit->business_id ? $business : Business::query()->find($unit->business_id);
        $factor = $row?->size === null ? null : ($row->size_unit === self::base() ? 1.0 : AreaUnits::factor((string) $row->size_unit, $business));

        return $factor !== null && abs(AreaUnits::toDecimal((float) $row->size, $factor) - (self::area($unit) ?? 0)) < 0.01 ? [(float) $row->size, (string) $row->size_unit] : null;
    }

    /**
     * A sum shared over ponds by their size, exact to the paisa. With one
     * pond its size does not matter; with several each must have one.
     *
     * @param  iterable<LivestockUnit>  $units
     * @return array<string, int> by id of the unit
     *
     * @throws PondException area
     */
    public static function shares(int $total, iterable $units): array
    {
        $units = collect($units)->values();
        $weights = $units->map(fn (LivestockUnit $u) => (int) round((self::area($u) ?? 0) * 100))->all();

        if ($units->count() === 1) {
            $weights = [1];
        }
        foreach ($weights as $i => $w) {
            if ($w < 1) {
                throw new PondException('area', ['name' => self::name($units[$i])], 'ponds');
            }
        }

        return $units->isEmpty() ? [] : array_combine($units->map(fn (LivestockUnit $u) => (string) $u->getKey())->all(), Records::split($total, $weights));
    }

    /**
     * $data: form_key, name, use, kind, size, size_unit, depth_ft, water, notes. Sent twice it is one pond.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws PondException and LivestockException (name_taken)
     */
    public static function create(Business $business, array $data, ?string $userId): LivestockUnit
    {
        return DB::transaction(function () use ($business, $data, $userId) {
            $unit = Units::create($business, ['form' => LivestockUnit::POND, 'kind' => 'fish', 'got' => 'had', 'got_on' => PondSettings::today(), 'form_key' => $data['form_key'], 'name' => trim((string) $data['name']),
                'water_area' => self::decimals($business, $data), 'depth_ft' => $data['depth_ft'] ?? null, 'notes' => $data['notes'] ?? null], $userId);
            FishPond::query()->withoutGlobalScope('business')->where('livestock_unit_id', $unit->getKey())->exists() || (new FishPond)->forceFill(['business_id' => $business->getKey(), 'livestock_unit_id' => $unit->getKey(), 'created_by' => $userId] + self::own($data))->save();

            return self::find($business, (string) $unit->getKey());
        });
    }

    /**
     * Several at once, a line for each: "উত্তর পুকুর, ৩৩" (শতাংশ). A blank line is nothing; one wrong line and none is written.
     *
     * @return int how many
     *
     * @throws PondException line, many_none, many_max and LivestockException
     */
    public static function createMany(Business $business, string $lines, string $formKey, array $same, ?string $userId): int
    {
        $rows = self::lines($lines);

        return DB::transaction(function () use ($business, $rows, $formKey, $same, $userId) {
            foreach ($rows as $i => [$name, $size]) {
                self::create($business, ['form_key' => (string) \Ramsey\Uuid\Uuid::uuid5($formKey, 'pond-'.$i), 'name' => $name, 'size' => $size, 'size_unit' => $same['size_unit'] ?? AreaUnits::base()] + $same, $userId);
            }

            return count($rows);
        });
    }

    /** @return list<array{0: string, 1: ?string}> @throws PondException */
    public static function lines(string $lines): array
    {
        $out = [];

        foreach (preg_split('/\R/u', $lines) ?: [] as $i => $line) {
            $line = trim((string) BanglaInput::text($line));

            if ($line === '') {
                continue;
            }

            $parts = preg_split('/\s*[,;\t]\s*/u', $line, 2) ?: [$line];
            $size = isset($parts[1]) ? trim((string) preg_replace('/[^\d.]+$/u', '', (string) BanglaInput::digits($parts[1]))) : null;

            if ($parts[0] === '' || mb_strlen($parts[0]) > 100 || ($size !== null && ($size === '' || ! is_numeric($size) || (float) $size <= 0 || (float) $size > (float) PondSettings::get('area_max')))) {
                throw new PondException('line', ['n' => Display::number($i + 1)], 'lines');
            }

            $out[] = [$parts[0], $size];
        }

        if ($out === []) {
            throw new PondException('many_none', [], 'lines');
        }
        if (count($out) > (int) PondSettings::get('many_max')) {
            throw new PondException('many_max', ['n' => Display::number((int) PondSettings::get('many_max'))], 'lines');
        }

        return $out;
    }

    /** @param array<string, mixed> $data as create() without form_key */
    public static function update(LivestockUnit $unit, array $data, ?string $userId): LivestockUnit
    {
        return DB::transaction(function () use ($unit, $data, $userId) {
            $business = Business::query()->findOrFail($unit->business_id);
            $row = Heads::lock($unit);
            // Own or lease, from whom and until when are said by the lease (Leases).
            $asset = Asset::query()->withoutGlobalScope('business')->findOrFail($row->asset_id);
            Units::update($row, ['name' => trim((string) $data['name']), 'notes' => $data['notes'] ?? null, 'water_area' => self::decimals($business, $data), 'depth_ft' => $data['depth_ft'] ?? null, 'ownership' => $asset->ownership === 'lease' ? 'lease' : 'own', 'owner_party_id' => $asset->owner_party_id, 'lease_to' => $row->lease_to?->toDateString()]);
            $pond = FishPond::query()->withoutGlobalScope('business')->where('livestock_unit_id', $row->getKey())->first() ?? (new FishPond)->forceFill(['business_id' => $row->business_id, 'livestock_unit_id' => $row->getKey(), 'created_by' => $userId]);
            $pond->forceFill(self::own($data))->save();
            $changes = Audit::diff($pond);
            $changes === [] || Audit::record('agri.livestock.unit.pond_updated', $pond, summary: (string) __('fish_ponds.audit.updated', ['who' => $row->label()], 'bn'), changes: $changes, business: $business);

            return self::find($business, (string) $row->getKey());
        });
    }

    /** The pond is on a lease (or his own again): for Leases, inside its transaction. */
    public static function held(LivestockUnit $unit, ?string $landlordId, ?string $until): void
    {
        $asset = Asset::query()->withoutGlobalScope('business')->findOrFail($unit->asset_id);
        $attributes = $asset->typeAttributes();
        Units::update($unit, ['name' => $asset->name, 'notes' => $asset->notes, 'water_area' => $attributes['water_area'] ?? null, 'depth_ft' => $attributes['avg_depth_ft'] ?? null, 'ownership' => $landlordId === null ? 'own' : 'lease', 'owner_party_id' => $landlordId, 'lease_to' => $until]);
    }

    /**
     * Not used any more (filled up, given back). Its history stays; it may be opened again.
     *
     * @throws PondException running, leased, asset
     */
    public static function close(LivestockUnit $unit, string $reason, ?string $on = null): void
    {
        DB::transaction(function () use ($unit, $reason, $on) {
            $row = Heads::lock($unit);

            if (\App\Modules\Livestock\Models\LivestockBatch::query()->withoutGlobalScope('business')->where('running_pond_id', $row->getKey())->exists()) {
                throw new PondException('running', [], 'reason');
            }
            if (FishLeasePond::query()->withoutGlobalScope('business')->where('running_pond_id', $row->getKey())->exists()) {
                throw new PondException('leased', [], 'reason');
            }

            self::register(fn () => AssetRegister::changeStatus(Asset::query()->withoutGlobalScope('business')->findOrFail($row->asset_id), Asset::RETIRED, $reason, $on));
        });
    }

    /** @throws PondException asset */
    public static function reopen(LivestockUnit $unit): void
    {
        DB::transaction(function () use ($unit) {
            $row = Heads::lock($unit);
            self::register(fn () => AssetRegister::restore(Asset::query()->withoutGlobalScope('business')->findOrFail($row->asset_id)));
        });
    }

    // ------------------------------------------------------------------ steps

    /** @param array<string, mixed> $data @return array<string, mixed> */
    private static function own(array $data): array
    {
        $size = filled($data['size'] ?? null) ? $data['size'] : null;

        return ['use' => in_array($data['use'] ?? null, FishPond::USES, true) ? $data['use'] : 'grow', 'kind' => in_array($data['kind'] ?? null, FishPond::KINDS, true) ? $data['kind'] : 'pond', 'size' => $size, 'size_unit' => $size === null ? null : ($data['size_unit'] ?? AreaUnits::base()), 'water' => trim((string) ($data['water'] ?? '')) ?: null];
    }

    /** The typed size in শতাংশ. @param array<string, mixed> $data @throws PondException unit */
    private static function decimals(Business $business, array $data): ?float
    {
        if (blank($data['size'] ?? null)) {
            return null;
        }

        $factor = AreaUnits::factor((string) ($data['size_unit'] ?? AreaUnits::base()), $business);

        return $factor === null ? throw new PondException('unit', [], 'size_unit') : AreaUnits::toDecimal((float) $data['size'], $factor);
    }

    /** Asked for each pond of a list, so read once. */
    private static function base(): string
    {
        return once(fn () => AreaUnits::base());
    }

    private static function unitName(string $unit, string $locale): string
    {
        return once(function () use ($unit, $locale) {
            return $locale === '' ? $unit : AreaUnits::name($unit);
        });
    }

    private static function register(\Closure $do): void
    {
        try {
            $do();
        } catch (AssetRuleException $e) {
            throw new PondException('asset', ['why' => $e->getMessage()], 'reason');
        }
    }

    private static function query(Business $business): Builder
    {
        return LivestockUnit::query()->withoutGlobalScope('business')->where('livestock_units.business_id', $business->getKey())->where('form', LivestockUnit::POND)->with(['asset', 'fish']);
    }
}
