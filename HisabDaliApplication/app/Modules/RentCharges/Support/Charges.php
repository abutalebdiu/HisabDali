<?php

namespace App\Modules\RentCharges\Support;

use App\Models\Business;
use App\Modules\Meters\Models\Meter;
use App\Modules\Meters\Support\MeterException;
use App\Modules\Meters\Support\Meters;
use App\Modules\Properties\Models\RentUnit;
use App\Modules\Properties\Support\Houses;
use App\Modules\Properties\Support\RentException;
use App\Modules\Properties\Support\RentSettings;
use App\Modules\RentCharges\Models\RentCharge;
use App\Support\Audit\Audit;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M55.04 The only writer of rent_charges: how electricity, gas, water and the
 * like of a unit are charged. A new sum from a later month ends the old one
 * the month before, so what was charged stays readable; bills that are made
 * keep their lines anyway. The change log says which unit and kind, never a
 * sum. Added by hand (batch 34).
 */
final class Charges
{
    /** @return Builder<RentCharge> */
    public static function query(Business $business): Builder
    {
        return RentCharge::query()->withoutGlobalScope('business')->where('rent_charges.business_id', $business->getKey());
    }

    /** What holds now or later, by unit. @return Collection<string, Collection<int, RentCharge>> */
    public static function byUnit(Business $business): Collection
    {
        $month = substr(RentSettings::today(), 0, 7);

        return self::query($business)->where(fn (Builder $q) => $q->whereNull('until_month')->orWhere('until_month', '>=', $month))->with('meter')->get()->sortBy(fn (RentCharge $c) => [array_search($c->kind, RentCharge::KINDS, true), $c->from_month])->groupBy('unit_id');
    }

    /** Every charge of a unit, the last one first. @return Collection<int, RentCharge> */
    public static function of(RentUnit $unit): Collection
    {
        return RentCharge::query()->withoutGlobalScope('business')->where('unit_id', $unit->getKey())->with('meter')->orderByRaw('until_month is not null')->orderByDesc('from_month')->orderBy('kind')->get();
    }

    public static function find(Business $business, string $id): ?RentCharge
    {
        return Str::isUuid($id) ? self::query($business)->with(['unit.house', 'meter'])->find($id) : null;
    }

    /**
     * A charge of a unit from a month on. One of the same kind that runs is
     * ended the month before; from the same month it is put right.
     *
     * @param  array<string, mixed>  $data  kind, way, sum (paisa), split, meter_id, from_month, words
     *
     * @throws RentException sum, meter, meter_kind, later, month
     */
    public static function add(RentUnit $unit, array $data, string $userId): RentCharge
    {
        return DB::transaction(function () use ($unit, $data, $userId) {
            $business = self::ready($unit);
            $data = self::checked($business, $data);
            $old = $data['kind'] === 'other' ? null : RentCharge::query()->withoutGlobalScope('business')->where('unit_id', $unit->getKey())->where('kind', $data['kind'])->whereNull('until_month')->lockForUpdate()->first();

            if ($old !== null) {
                $old->from_month > $data['from_month'] && throw self::no('later', ['month' => self::month($old->from_month)], 'from_month');

                if ($old->from_month === $data['from_month']) {
                    return self::put($old, $data, 'changed');
                }

                $old->forceFill(['until_month' => self::before($data['from_month'])])->save();
            }

            $row = new RentCharge;
            $row->forceFill(['business_id' => $business->getKey(), 'unit_id' => $unit->getKey(), 'created_by' => $userId]);

            return self::put($row, $data, 'added');
        });
    }

    /** The same charge for several units at once. @param array<string, array<string, mixed>> $units unit id => what differs (sum, meter_id) @param array<string, mixed> $data */
    public static function addMany(Business $business, array $units, array $data, string $userId): int
    {
        return DB::transaction(function () use ($business, $units, $data, $userId) {
            $rows = RentUnit::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->active()->whereKey(array_keys($units))->with('house')->get();
            $rows->count() === count($units) || throw self::no('unit', [], 'units');

            foreach ($rows as $unit) {
                self::add($unit, $units[(string) $unit->getKey()] + $data, $userId);
            }

            return $rows->count();
        });
    }

    /** Put right; bills that are made keep their lines. @param array<string, mixed> $data @throws RentException as add() */
    public static function change(RentCharge $charge, array $data): RentCharge
    {
        return DB::transaction(function () use ($charge, $data) {
            $business = self::ready($charge->unit);
            $row = RentCharge::query()->withoutGlobalScope('business')->whereKey($charge->getKey())->lockForUpdate()->firstOrFail();
            $data = self::checked($business, ['kind' => $row->kind] + $data);
            $row->until_month !== null && $data['from_month'] > $row->until_month && throw self::no('until_first', ['month' => self::month($row->until_month)], 'from_month');
            RentCharge::query()->withoutGlobalScope('business')->where('unit_id', $row->unit_id)->where('kind', $row->kind)->where('kind', '<>', 'other')->whereKeyNot($row->getKey())->whereNotNull('until_month')->where('until_month', '>=', $data['from_month'])->where('from_month', '<=', $row->until_month ?? '9999-12')->exists()
                && throw self::no('meets', [], 'from_month');

            return self::put($row, $data, 'changed');
        });
    }

    /** No more after this month. @throws RentException before */
    public static function end(RentCharge $charge, string $month): RentCharge
    {
        return DB::transaction(function () use ($charge, $month) {
            self::ready($charge->unit);
            $row = RentCharge::query()->withoutGlobalScope('business')->whereKey($charge->getKey())->lockForUpdate()->firstOrFail();
            $month < $row->from_month && throw self::no('before', ['month' => self::month($row->from_month)], 'month');
            $row->forceFill(['until_month' => $month])->save();
            self::log('ended', $row);

            return $row;
        });
    }

    /** Written by mistake. The lines of bills that are made stay as they are. */
    public static function remove(RentCharge $charge): void
    {
        DB::transaction(function () use ($charge) {
            self::ready($charge->unit);
            self::log('removed', $charge);
            $charge->delete();
        });
    }

    /**
     * A sub-meter for a unit (M13.14), in one step from the page of the unit.
     *
     * @param  array<string, mixed>  $data  name, meter_no, unit_price (taka), fixed_charge_paisa, vat_percent, parent_meter_id
     *
     * @throws RentException meter_kind, or the words of M13.14
     */
    public static function meter(RentUnit $unit, string $kind, array $data, string $userId): Meter
    {
        $utility = RentCharge::METERED[$kind] ?? throw self::no('meter_kind', [], 'way');

        try {
            return Meters::save(Business::query()->findOrFail($unit->business_id), null, ['name' => mb_substr($data['name'] ?? $unit->fullLabel(), 0, 80), 'utility' => $utility, 'kind' => 'postpaid', 'unit' => $utility === 'electricity' ? 'kwh' : 'm3'] + $data, $userId);
        } catch (MeterException $e) {
            throw new RentException('meter_says', ['words' => $e->userMessage()], 'meter_id', 'rent_charges');
        }
    }

    public static function month(string $month): string
    {
        return \App\Modules\MessMoney\Support\Months::label($month);
    }

    // ------------------------------------------------------------------ steps

    /** @param array<string, mixed> $data @return array<string, mixed> */
    private static function checked(Business $business, array $data): array
    {
        $way = (string) $data['way'];
        preg_match('/^20\d\d-(0[1-9]|1[0-2])$/', (string) ($data['from_month'] ?? '')) === 1 || throw self::no('month', [], 'from_month');
        $way === RentCharge::FIXED && (int) ($data['sum'] ?? 0) <= 0 && throw self::no('sum', [], 'sum');
        $meter = null;

        if ($way === RentCharge::METER) {
            isset(RentCharge::METERED[$data['kind']]) || throw self::no('meter_kind', [], 'way');
            $meter = Str::isUuid((string) ($data['meter_id'] ?? '')) ? Meter::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('active', true)->where('utility', RentCharge::METERED[$data['kind']])->find($data['meter_id']) : null;
            $meter === null && throw self::no('meter', [], 'meter_id');
        }

        return ['sum' => $way === RentCharge::FIXED ? (int) $data['sum'] : null, 'meter_id' => $meter?->getKey(), 'split' => $data['split'] ?? 'alike', 'words' => $data['words'] ?? null] + $data;
    }

    /** @param array<string, mixed> $data */
    private static function put(RentCharge $row, array $data, string $what): RentCharge
    {
        $row->forceFill(['kind' => $data['kind'], 'way' => $data['way'], 'meter_id' => $data['meter_id'], 'split' => $data['split'], 'from_month' => $data['from_month']]);
        $packed = Houses::pack(Houses::clean(['sum' => $data['sum'], 'words' => $data['words']]));
        // The same words in a new envelope are no change.
        $packed === $row->data || $row->data = $packed;

        if ($row->isDirty()) {
            $row->save();
            self::log($what, $row);
        }

        return $row;
    }

    private static function ready(RentUnit $unit): Business
    {
        $business = Business::query()->findOrFail($unit->business_id);
        RentSettings::lock($business);

        return $business;
    }

    private static function before(string $month): string
    {
        return CarbonImmutable::parse($month.'-01')->subMonth()->format('Y-m');
    }

    /** @param array<string, string> $values */
    private static function no(string $reason, array $values = [], string $field = 'form'): RentException
    {
        return new RentException($reason, $values, $field, 'rent_charges');
    }

    private static function log(string $what, RentCharge $row): void
    {
        Audit::record('home.rent.charge.'.$what, $row, summary: __('rent_charges.audit.'.$what, ['unit' => $row->unit?->fullLabel(), 'kind' => __('rent_charges.options.kind.'.$row->kind, [], 'bn')], 'bn'), meta: ['kind' => $row->kind, 'way' => $row->way, 'from' => $row->from_month], business: (string) $row->business_id);
    }
}
