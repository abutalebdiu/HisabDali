<?php

namespace App\Modules\RentCharges\Support;

use App\Models\Business;
use App\Modules\Meters\Models\Meter;
use App\Modules\Meters\Models\MeterReading;
use App\Modules\Meters\Support\MeterException;
use App\Modules\Meters\Support\MeterReadings;
use App\Modules\RentCharges\Models\RentCharge;
use App\Modules\Stock\Support\Num;
use App\Support\BanglaInput;
use Illuminate\Support\Collection;

/**
 * M55.04 The round with the notebook: every sub-meter of the units on one
 * page, and the main meters over them. Readings are those of M13.14
 * (MeterReadings::record), with its rules for a reset and for unusual units.
 * Added by hand (batch 34).
 */
final class MeterSheet
{
    /** @return Collection<int, object{meter: Meter, charge: ?RentCharge, main: bool, last: ?MeterReading}> the meters of units by house, then the main ones */
    public static function rows(Business $business, string $month): Collection
    {
        $charges = Charges::query($business)->in($month)->where('way', RentCharge::METER)->whereNotNull('meter_id')->with(['meter', 'unit.house'])->get()->filter(fn (RentCharge $c) => $c->meter?->active && $c->unit?->isActive())
            ->sort(fn (RentCharge $a, RentCharge $b) => strnatcasecmp($a->unit->fullLabel(), $b->unit->fullLabel()) ?: strcmp($a->kind, $b->kind))->values();
        $mains = Meter::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->active()->whereKey($charges->pluck('meter.parent_meter_id')->filter()->unique()->values())->orderBy('name')->get();
        $last = MeterReading::query()->withoutGlobalScope('business')->where('entry_kind', MeterReading::READING)->whereIn('meter_id', $charges->pluck('meter_id')->merge($mains->modelKeys())->unique())->orderBy('reading_on')->get()->keyBy('meter_id');

        return collect([...$charges->unique('meter_id')->map(fn (RentCharge $c) => (object) ['meter' => $c->meter, 'charge' => $c, 'main' => false, 'last' => $last[$c->meter_id] ?? null])->all(),
            ...$mains->map(fn (Meter $m) => (object) ['meter' => $m, 'charge' => null, 'main' => true, 'last' => $last[(string) $m->getKey()] ?? null])->all()]);
    }

    /** "The main meter 420, the flats together 380." @param Collection<int, object> $rows @return list<array{name: string, main: string, subs: string, over: bool}> */
    public static function compared(Collection $rows): array
    {
        return $rows->where('main', true)->map(function (object $r) {
            $c = MeterReadings::subCheck($r->meter);

            return $c === null ? null : ['name' => $r->meter->name, 'main' => self::units($c['main']), 'subs' => self::units($c['subs']), 'over' => $c['over']];
        })->filter()->values()->all();
    }

    /**
     * What was typed, meter by meter; an empty box is no reading. Good ones
     * are kept even when another one is refused.
     *
     * @param  Collection<int, object>  $rows
     * @param  array<string, mixed>  $values  meter id => reading as typed
     * @param  list<string>  $resets
     * @param  list<string>  $sure
     * @return array{saved: list<string>, refused: array<string, string>, sure: list<string>} sure = asks for a yes because the units are unusual
     */
    public static function write(Business $business, Collection $rows, array $values, string $day, array $resets, array $sure, string $userId): array
    {
        $out = ['saved' => [], 'refused' => [], 'sure' => []];

        foreach ($rows as $r) {
            $id = (string) $r->meter->getKey();
            $typed = BanglaInput::number(is_scalar($values[$id] ?? null) ? (string) $values[$id] : '');

            if (blank($typed)) {
                continue;
            }
            if (preg_match('/^\d{1,11}(\.\d{1,3})?$/', (string) $typed) !== 1) {
                $out['refused'][$id] = (string) __('rent_charges.errors.reading');

                continue;
            }

            try {
                MeterReadings::record($business, $r->meter, ['reading_on' => $day, 'reading_value' => Num::parse((string) $typed, Num::QTY), 'meter_reset' => in_array($id, $resets, true), 'confirm_unusual' => in_array($id, $sure, true)], $userId);
                $out['saved'][] = $id;
            } catch (MeterException $e) {
                $out['refused'][$id] = $e->userMessage();
                $e->field() === 'confirm_unusual' && $out['sure'][] = $id;
            }
        }

        return $out;
    }

    /** "380", "12.5" */
    public static function units(int|string|null $value): string
    {
        $value = is_int($value) ? Num::format($value, Num::QTY) : (string) $value;

        return \App\Support\Display::number(str_contains($value, '.') ? rtrim(rtrim($value, '0'), '.') : $value);
    }
}
