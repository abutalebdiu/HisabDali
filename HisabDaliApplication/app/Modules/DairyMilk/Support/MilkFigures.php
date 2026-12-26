<?php

namespace App\Modules\DairyMilk\Support;

use App\Models\Business;
use App\Modules\DairyCows\Support\DairySettings;
use App\Modules\DairyMilk\Models\DairyMilkDay;
use App\Modules\LivestockBooks\Models\LivestockTrade;
use App\Modules\LivestockBooks\Support\KeptMilk;
use App\Modules\MilkRounds\Support\Deliveries;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * M58.02 The milk that was written, by cow, day and time of day, and where it
 * went. Reads only, for many cows in one query. A row of livestock_records
 * made here is of one time ("at"); a row of the older form holds both and
 * counts for each time that has litres. Added by hand (batch 35).
 */
final class MilkFigures
{
    public const TIMES = ['morning', 'evening'];

    /**
     * Litres by cow and day.
     *
     * @param  list<string>|null  $ids  null: all of the farm
     * @return array<string, array<string, array{morning: ?float, evening: ?float}>> [unit id][Y-m-d]; null = not written
     */
    public static function days(Business $b, ?array $ids, string $from, string $until): array
    {
        if ($ids === []) {
            return [];
        }

        $time = fn (string $t) => "sum((details->>'{$t}')::numeric) filter (where details->>'at' = '{$t}' or (details->>'at' is null and coalesce((details->>'{$t}')::numeric, 0) > 0)) as {$t}";
        $out = [];

        foreach (DB::table('livestock_records')->where('business_id', $b->getKey())->where('kind', 'milk')->whereNull('cancelled_at')->whereNull('livestock_batch_id')->whereBetween('done_on', [$from, $until])
            ->when($ids !== null, fn ($q) => $q->whereIn('livestock_unit_id', $ids))->groupBy('livestock_unit_id', 'done_on')->orderBy('done_on')->selectRaw('livestock_unit_id as id, done_on, '.$time('morning').', '.$time('evening'))->get() as $r) {
            $out[$r->id][substr((string) $r->done_on, 0, 10)] = ['morning' => $r->morning === null ? null : (float) $r->morning, 'evening' => $r->evening === null ? null : (float) $r->evening];
        }

        return $out;
    }

    /** Both times of a day together, or null when neither was written. @param array{morning: ?float, evening: ?float}|null $day */
    public static function sum(?array $day): ?float
    {
        return $day === null || ($day['morning'] === null && $day['evening'] === null) ? null : round((float) $day['morning'] + (float) $day['evening'], 3);
    }

    /**
     * Her own average of a time over the last days before one, or null when
     * too few of them were written.
     *
     * @param  array<string, array{morning: ?float, evening: ?float}>  $days  days() of one cow
     */
    public static function own(array $days, string $before, string $time): ?float
    {
        $from = CarbonImmutable::parse($before)->subDays((int) DairySettings::get('own_days'))->toDateString();
        $had = [];

        foreach ($days as $day => $v) {
            $day >= $from && $day < $before && $v[$time] !== null && $had[] = $v[$time];
        }

        return count($had) < (int) DairySettings::get('own_least') ? null : array_sum($had) / count($had);
    }

    /** So much less than her own average that the farmer may want to look. */
    public static function less(?float $now, ?float $own, int $pct): bool
    {
        return $now !== null && $own !== null && $own > 0 && $now * 100 < $own * (100 - $pct);
    }

    /**
     * Where the milk of the days went: written in dairy_milk_days (calf, home,
     * spoiled) and in the trades (sold; at_home and given are milk that was
     * written on the page of buying and selling). Milk given on the round
     * (MilkRounds, batch 36) counts as sold on its day, so the sale of a bill
     * does not count again; kept is milk of cows after a medicine that was
     * kept apart and not sold.
     *
     * @return array<string, array{calf: float, home: float, spoiled: float, sold: float, at_home: float, given: float, kept: float, note: ?string}> by day, only days with something
     */
    public static function went(Business $b, string $from, string $until): array
    {
        $blank = ['calf' => 0.0, 'home' => 0.0, 'spoiled' => 0.0, 'sold' => 0.0, 'at_home' => 0.0, 'given' => 0.0, 'kept' => 0.0, 'note' => null];
        $out = [];

        foreach (DairyMilkDay::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->whereBetween('day', [$from, $until])->get() as $d) {
            $out[$d->day->toDateString()] = ['calf' => $d->calf, 'home' => $d->home, 'spoiled' => $d->spoiled, 'note' => $d->note] + $blank;
        }

        foreach (DB::table('livestock_trades as t')->join('livestock_trade_lines as l', 'l.livestock_trade_id', '=', 't.id')->where('t.business_id', $b->getKey())->whereNull('t.undone_at')->where('l.what', 'milk')->whereBetween('t.done_on', [$from, $until])
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('milk_bills as m')->whereColumn('m.livestock_trade_id', 't.id'))
            ->groupBy('t.done_on', 't.kind')->selectRaw('t.done_on, t.kind, sum(l.qty) as qty')->get() as $r) {
            $key = [LivestockTrade::SALE => 'sold', LivestockTrade::HOME => 'at_home', LivestockTrade::GIVE => 'given'][$r->kind] ?? null;

            if ($key !== null) {
                $day = substr((string) $r->done_on, 0, 10);
                $out[$day] ??= $blank;
                $out[$day][$key] += (float) $r->qty;
            }
        }

        foreach (['sold' => Deliveries::given($b, $from, $until), 'kept' => KeptMilk::litres($b, $from, $until)] as $key => $days) {
            foreach ($days as $day => $litre) {
                $out[$day] ??= $blank;
                $out[$day][$key] += $litre;
            }
        }

        ksort($out);

        return $out;
    }

    /** What is left of the milk of a day; below 0 when more is written as gone. @param array<string, mixed>|null $went one day of went() */
    public static function left(float $total, ?array $went): float
    {
        return round($total - ($went === null ? 0 : $went['calf'] + $went['home'] + $went['spoiled'] + $went['sold'] + $went['at_home'] + $went['given'] + $went['kept']), 3);
    }

    /**
     * The last days of one cow for the line on her page: every day from the
     * first written one, so that a gap is seen.
     *
     * @return list<array{day: string, litre: ?float}>
     */
    public static function curve(Business $b, string $unitId): array
    {
        $today = CarbonImmutable::now('Asia/Dhaka');
        $days = self::days($b, [$unitId], $today->subDays((int) DairySettings::get('curve_days') - 1)->toDateString(), $today->toDateString())[$unitId] ?? [];

        if ($days === []) {
            return [];
        }

        $out = [];

        for ($at = CarbonImmutable::parse(array_key_first($days)); ($d = $at->toDateString()) <= array_key_last($days); $at = $at->addDay()) {
            $out[] = ['day' => $d, 'litre' => self::sum($days[$d] ?? null)];
        }

        return $out;
    }

    /** Milk of a cow by month, newest first. @return array<string, array{litre: float, days: int}> by Y-m */
    public static function months(string $unitId, int $most = 24): array
    {
        return DB::table('livestock_records')->where('livestock_unit_id', $unitId)->where('kind', 'milk')->whereNull('cancelled_at')->groupByRaw('1')->orderByRaw('1 desc')->limit($most)
            ->selectRaw("to_char(done_on, 'YYYY-MM') as month, sum(qty) as litre, count(distinct done_on)::int as days")->get()->mapWithKeys(fn (object $r) => [$r->month => ['litre' => (float) $r->litre, 'days' => (int) $r->days]])->all();
    }
}
