<?php

namespace App\Modules\FuelLogs\Support;

use App\Models\Business;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M40.02 How far a vehicle goes on its fuel. A round runs from one full tank
 * to the next full tank of the same fuel, both with the km of the meter:
 * what was put in after the first one, up to and with the second, is what
 * those km took. A part fill never says anything by itself; it only counts
 * towards the round it is in. Nothing is told
 *
 *  - over a gap (a fill that was not written down begins anew);
 *  - for km that also took another fuel (gas and octane in one car): the
 *    round is shown, marked mixed, and is in no average.
 *
 * A full fill without a meter does not end a round; the next one with a
 * meter does. Km are the running total of the readings (AssetCare), so a new
 * meter does not break them. Always worked out from the fills, never stored.
 * Reads only. Added by hand (batch 25).
 */
final class Rounds
{
    /**
     * Every standing fill of these vehicles in the days, with the time to
     * look back in front, in time order.
     *
     * @param  list<string>  $vehicleIds
     * @return Collection<int, object{id: string, asset_id: string, tank: string, kind: string, qty: float, paisa: int, full: bool, missed: bool, day: string, at: CarbonImmutable, driver_id: ?string, total: ?float, value: ?float, checked: bool, told: bool, written: CarbonImmutable}>
     */
    public static function fills(array $vehicleIds, string $from, ?string $to = null): Collection
    {
        if ($vehicleIds === []) {
            return collect();
        }

        $since = CarbonImmutable::parse($from)->subDays((int) FuelSettings::get('look_back_days'))->toDateString();

        return DB::table('fuel_fills as f')->leftJoin('asset_readings as r', fn ($j) => $j->on('r.id', '=', 'f.asset_reading_id')->whereNull('r.cancelled_at'))
            ->whereIn('f.asset_id', $vehicleIds)->whereNull('f.undone_at')->where('f.filled_on', '>=', $since)->when($to !== null, fn ($q) => $q->where('f.filled_on', '<=', $to))
            ->orderBy('f.asset_id')->orderBy('f.filled_at')->orderBy('f.created_at')->orderBy('f.id')
            ->get(['f.id', 'f.asset_id', 'f.tank', 'f.kind', 'f.qty', 'f.amount_paisa', 'f.is_full', 'f.missed_before', 'f.filled_on', 'f.filled_at', 'f.driver_id', 'f.checked_at', 'f.told_at', 'f.created_at', 'r.total', 'r.value'])
            ->map(fn (object $f) => (object) [
                'id' => (string) $f->id, 'asset_id' => (string) $f->asset_id, 'tank' => $f->tank, 'kind' => $f->kind, 'qty' => (float) $f->qty, 'paisa' => (int) $f->amount_paisa, 'full' => (bool) $f->is_full, 'missed' => (bool) $f->missed_before,
                'day' => substr((string) $f->filled_on, 0, 10), 'at' => CarbonImmutable::parse($f->filled_at, 'UTC'), 'driver_id' => $f->driver_id === null ? null : (string) $f->driver_id,
                'total' => $f->total === null ? null : (float) $f->total, 'value' => $f->value === null ? null : (float) $f->value, 'checked' => $f->checked_at !== null, 'told' => $f->told_at !== null, 'written' => CarbonImmutable::parse($f->created_at, 'UTC'),
            ]);
    }

    /**
     * The rounds of fills(), oldest first, each with what it is measured by.
     * from, to = days; fill_id = the one it ends at; per = km for one litre;
     * driver_id = when one driver did all of it; base = the figure set, else
     * the usual one before it; off = percent less than that.
     *
     * @param  Collection<int, object>  $fills
     * @return list<array{asset_id: string, tank: string, from: string, to: string, fill_id: string, km: float, qty: float, paisa: int, per: float, mixed: bool, driver_id: ?string, base: ?float, base_set: bool, off: ?float}>
     */
    public static function of(Collection $fills): array
    {
        $expected = Tanks::of($fills->pluck('asset_id')->unique()->values()->all());
        $out = [];

        foreach ($fills->groupBy('asset_id') as $assetId => $own) {
            foreach ($own->pluck('tank')->unique() as $tank) {
                $set = $expected[$assetId][$tank]?->expected ?? null;
                $before = [];

                foreach (self::ofTank($own, $tank) as $round) {
                    $base = $set ?? self::usual($before);
                    $out[] = ['asset_id' => (string) $assetId, 'tank' => $tank] + $round + ['base' => $base, 'base_set' => $set !== null, 'off' => $base === null || $round['mixed'] ? null : round(($base - $round['per']) / $base * 100, 1)];

                    if (! $round['mixed']) {
                        $before[] = $round['per'];
                    }
                }
            }
        }

        return $out;
    }

    /** Km for one litre over many rounds: all km by all litres, without the mixed ones. @param iterable<array<string, mixed>> $rounds */
    public static function average(iterable $rounds): ?float
    {
        [$km, $qty] = [0.0, 0.0];

        foreach ($rounds as $r) {
            if (! $r['mixed']) {
                $km += $r['km'];
                $qty += $r['qty'];
            }
        }

        return $qty > 0 ? $km / $qty : null;
    }

    /**
     * What the fuel of one km cost, whoever paid it and whatever fuel it
     * was: from the first meter of the days to the last one, and what was
     * put in after the first. About right, since the tank is not always as
     * full; null while the vehicle has not run enough.
     *
     * @param  Collection<int, object>  $fills  of one vehicle
     * @return array{from: string, to: string, km: float, paisa: int, per_km: int}|null
     */
    public static function perKm(Collection $fills, string $from, string $to): ?array
    {
        $with = $fills->filter(fn (object $f) => $f->total !== null && $f->day <= $to)->values();
        $first = $with->last(fn (object $f) => $f->day < $from) ?? $with->first();
        $last = $with->last();

        if ($first === null || $last === null || $last->day < $from || ($km = $last->total - $first->total) < (float) FuelSettings::get('km_least')) {
            return null;
        }

        $order = $fills->pluck('id')->flip();
        $between = $fills->filter(fn (object $f) => $order[$f->id] > $order[$first->id] && $order[$f->id] <= $order[$last->id]);

        // A gap, or fuel nobody knows the price of, makes the sum too small.
        if ($between->contains(fn (object $f) => $f->missed || $f->paisa === 0)) {
            return null;
        }

        $paisa = (int) $between->sum('paisa');

        return ['from' => $first->day, 'to' => $last->day, 'km' => round($km, 1), 'paisa' => $paisa, 'per_km' => (int) round($paisa / $km)];
    }

    /** @param list<float> $before @return ?float the middle of the last ones, once there are enough */
    private static function usual(array $before): ?float
    {
        $last = array_slice($before, -(int) FuelSettings::get('usual_rounds'));

        if (count($last) < (int) FuelSettings::get('usual_least')) {
            return null;
        }

        sort($last);
        $n = count($last);

        return $n % 2 === 1 ? $last[intdiv($n, 2)] : ($last[$n / 2 - 1] + $last[$n / 2]) / 2;
    }

    /** @param Collection<int, object> $fills of one vehicle, all its tanks @return list<array<string, mixed>> */
    private static function ofTank(Collection $fills, string $tank): array
    {
        [$out, $start, $in, $mixed] = [[], null, [], false];

        foreach ($fills as $f) {
            if ($f->tank !== $tank) {
                $mixed = $mixed || $start !== null;

                continue;
            }
            if ($f->missed) {
                $start = null;
            }
            if ($start !== null) {
                $in[] = $f;
            }
            // Only a full tank with a meter begins or ends a round.
            if (! $f->full || $f->total === null) {
                continue;
            }

            $km = $start === null ? 0.0 : round($f->total - $start->total, 1);

            if ($start !== null && $km > 0) {
                $qty = array_sum(array_map(fn (object $i) => $i->qty, $in));
                $drivers = array_unique(array_map(fn (object $i) => $i->driver_id, [$start, ...$in]));
                $out[] = ['from' => $start->day, 'to' => $f->day, 'fill_id' => $f->id, 'km' => $km, 'qty' => round($qty, 3), 'paisa' => (int) array_sum(array_map(fn (object $i) => $i->paisa, $in)), 'per' => $km / $qty, 'mixed' => $mixed,
                    'driver_id' => count($drivers) === 1 ? reset($drivers) : null];
            }
            // The same km twice: what went in is not used yet, so it goes on.
            if ($start === null || $km !== 0.0) {
                [$start, $in, $mixed] = [$f, [], false];
            }
        }

        return $out;
    }

    /** All vehicles of a business that were filled in the days. @return list<string> */
    public static function vehicles(Business $business, string $from, string $to): array
    {
        return DB::table('fuel_fills')->where('business_id', $business->getKey())->whereNull('undone_at')->whereBetween('filled_on', [$from, $to])->distinct()->pluck('asset_id')->map(fn ($id) => (string) $id)->all();
    }
}
