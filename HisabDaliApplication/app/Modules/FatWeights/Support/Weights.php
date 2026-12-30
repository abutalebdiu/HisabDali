<?php

namespace App\Modules\FatWeights\Support;

use App\Models\Business;
use App\Modules\FatCattle\Support\FatCattle;
use App\Modules\FatCattle\Support\FatSettings;
use App\Modules\Livestock\Models\LivestockUnit;
use App\Modules\Livestock\Support\LivestockSettings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * M59.03 What the animals weigh and how they grow, always from what was
 * written: the first weight (when bought or put on the list), the weighings
 * of the engine and the weight at the sale. A few queries for the whole farm.
 * Reads only. Added by hand (batch 36).
 */
final class Weights
{
    public const NONE = ['first' => null, 'first_on' => null, 'last' => null, 'last_on' => null, 'days' => 0, 'gain' => null, 'per_day' => null];

    /**
     * First and last weight and what lies between, in kilos.
     *
     * @param  list<string>  $unitIds
     * @return array<string, array{first: ?float, first_on: ?string, last: ?float, last_on: ?string, days: int, gain: ?float, per_day: ?float}>
     */
    public static function many(Business $b, array $unitIds): array
    {
        return array_map(self::figures(...), self::series($b, $unitIds));
    }

    /**
     * The weight known on a day, for something that is written later (batch 51): the last one up to that day, else the
     * first one after it; an animal without any is left out.
     *
     * @param  list<string>  $unitIds
     * @return array<string, float> unit id => kilos
     */
    public static function on(Business $b, array $unitIds, string $day): array
    {
        return array_map(fn (array $list) => (float) (collect($list)->last(fn (array $w) => $w['on'] <= $day) ?? $list[0])['kg'], array_filter(self::series($b, $unitIds)));
    }

    /**
     * Every weight of each animal by day.
     *
     * @param  list<string>  $unitIds
     * @return array<string, list<array{on: string, kg: float, from: string, how: ?string, girth: ?float, length: ?float, id: ?string, by: ?string}>> from: bought, weight or sold
     */
    public static function series(Business $b, array $unitIds): array
    {
        $out = array_fill_keys($unitIds, []);

        if ($unitIds === []) {
            return [];
        }

        $row = fn (string $on, mixed $kg, string $from, ?string $how = null, mixed $girth = null, mixed $length = null, ?string $id = null, ?string $by = null) => ['on' => substr($on, 0, 10), 'kg' => (float) $kg, 'from' => $from, 'how' => $how, 'girth' => $girth === null ? null : (float) $girth, 'length' => $length === null ? null : (float) $length, 'id' => $id, 'by' => $by];
        $known = [];

        foreach (DB::table('fat_animals as f')->join('livestock_units as u', 'u.id', '=', 'f.livestock_unit_id')->where('u.business_id', $b->getKey())->whereIn('u.id', $unitIds)->whereNotNull('f.bought_kg')->get(['u.id', 'u.got_on', 'f.bought_kg', 'f.bought_how', 'f.girth_in', 'f.length_in']) as $r) {
            $out[$r->id][] = $row((string) $r->got_on, $r->bought_kg, 'bought', $r->bought_how, $r->girth_in, $r->length_in);
            $known[$r->id] = true;
        }

        $sold = [];

        foreach (DB::table('livestock_trades as t')->join('livestock_trade_lines as l', 'l.livestock_trade_id', '=', 't.id')->where('t.business_id', $b->getKey())->whereIn('t.livestock_unit_id', $unitIds)->whereNull('t.undone_at')->whereIn('t.kind', ['buy', 'sale'])->where('l.what', 'heads')->where('l.qty', '>', 0)->get(['t.livestock_unit_id as id', 't.kind', 't.done_on', 'l.qty']) as $r) {
            if ($r->kind === 'sale') {
                $sold[$r->id] = $row((string) $r->done_on, $r->qty, 'sold');
            } elseif (! isset($known[$r->id])) {
                $out[$r->id][] = $row((string) $r->done_on, $r->qty, 'bought');
            }
        }
        foreach (DB::table('livestock_records')->where('business_id', $b->getKey())->whereIn('livestock_unit_id', $unitIds)->whereNull('livestock_batch_id')->whereNull('cancelled_at')->where('kind', 'weight')->where('qty', '>', 0)->orderBy('done_on')->orderBy('created_at')->get(['id', 'livestock_unit_id', 'done_on', 'qty', 'details', 'created_by']) as $r) {
            $d = (array) json_decode((string) $r->details, true);
            $out[$r->livestock_unit_id][] = $row((string) $r->done_on, $r->qty, 'weight', $d['how'] ?? null, $d['girth'] ?? null, $d['length'] ?? null, $r->id, $r->created_by);
        }
        foreach ($sold as $id => $last) {
            $out[$id][] = $last;
        }
        foreach ($out as $id => $list) {
            // sortBy keeps the order of one day: bought, weighed, sold.
            $out[$id] = collect($list)->sortBy('on')->values()->all();
        }

        return $out;
    }

    /** @param list<array{on: string, kg: float}> $list by day @return array{first: ?float, first_on: ?string, last: ?float, last_on: ?string, days: int, gain: ?float, per_day: ?float} */
    public static function figures(array $list): array
    {
        if ($list === []) {
            return self::NONE;
        }

        $first = $list[0];
        $last = end($list);
        $days = self::days($first['on'], $last['on']);
        $gain = $days > 0 ? round($last['kg'] - $first['kg'], 2) : null;

        return ['first' => $first['kg'], 'first_on' => $first['on'], 'last' => $last['kg'], 'last_on' => $last['on'], 'days' => $days, 'gain' => $gain, 'per_day' => $gain === null ? null : round($gain / $days, 3)];
    }

    /** Whether the first and the last weight are only estimates, by tape or by eye: every page says so beside them. @param list<array{how: ?string}> $list by day @return array{first: bool, last: bool} */
    public static function estimates(array $list): array
    {
        $guess = fn (array|false $w) => $w !== false && in_array($w['how'], ['tape', 'eye'], true);

        return ['first' => $guess(reset($list)), 'last' => $guess(end($list))];
    }

    /** The last two weights of different days, or null. @param list<array<string, mixed>> $list @return array{gain: float, days: int, per_day: float, about: bool}|null about: one of them is an estimate */
    public static function step(array $list): ?array
    {
        $last = end($list) ?: null;
        $before = collect($list)->last(fn (array $w) => $w['on'] < $last['on']);

        if ($last === null || $before === null) {
            return null;
        }

        $days = self::days($before['on'], $last['on']);
        $gain = round($last['kg'] - $before['kg'], 2);

        return ['gain' => $gain, 'days' => $days, 'per_day' => round($gain / $days, 3), 'about' => in_array($last['how'], ['tape', 'eye'], true) || in_array($before['how'], ['tape', 'eye'], true)];
    }

    /**
     * Who to look at first: those that weigh less than last time, then those
     * that grew much less a day than the others of their kind. Only the
     * farm's own numbers; no usual growth is assumed.
     *
     * @param  iterable<LivestockUnit>  $units
     * @param  array<string, list<array<string, mixed>>>  $series
     * @return array<string, array{why: 'less'|'slow', step: array<string, mixed>, others: ?float}>
     */
    public static function look(iterable $units, array $series): array
    {
        $steps = $kinds = [];

        foreach ($units as $u) {
            $id = (string) $u->getKey();
            $step = self::step($series[$id] ?? []);

            if ($step !== null) {
                $steps[$id] = $step;
                $step['days'] < (int) FatSettings::get('judge_days') || $kinds[$u->kind][$id] = $step['per_day'];
            }
        }

        $less = array_map(fn (array $s) => ['why' => 'less', 'step' => $s, 'others' => null], array_filter($steps, fn (array $s) => $s['gain'] < 0));
        $slow = [];

        foreach ($kinds as $of) {
            foreach (count($of) < (int) FatSettings::get('judge_least') ? [] : $of as $id => $mine) {
                $others = array_diff_key($of, [$id => 1]);
                $average = array_sum($others) / count($others);
                isset($less[$id]) || $average <= 0 || $mine >= $average * (int) FatSettings::get('slow_pct') / 100 || $slow[$id] = ['why' => 'slow', 'step' => $steps[$id], 'others' => round($average, 3)];
            }
        }

        return $less + $slow;
    }

    /** The last weighing of the farm, or null. */
    public static function lastDay(Business $b): ?string
    {
        $day = DB::table('livestock_records')->where('business_id', $b->getKey())->where('kind', 'weight')->whereNull('livestock_batch_id')->whereNull('cancelled_at')->max('done_on');

        return $day === null ? null : substr((string) $day, 0, 10);
    }

    /**
     * Animals by month: the last weight of each month.
     *
     * @return array{months: list<string>, rows: list<array{unit: LivestockUnit, cells: array<string, float>, all: array<string, mixed>}>, sums: array<string, array{n: int, kg: float}>}
     */
    public static function months(Business $b, int $most = 12, ?string $lot = null): array
    {
        $units = ($lot === null ? FatCattle::all($b)->concat(FatCattle::all($b, true)) : FatCattle::ofLot($b, $lot));
        $series = self::series($b, $units->map(fn (LivestockUnit $u) => (string) $u->getKey())->all());
        $from = CarbonImmutable::parse(LivestockSettings::today())->startOfMonth()->subMonthsNoOverflow($most - 1)->format('Y-m');
        $rows = $sums = [];

        foreach ($units as $u) {
            $cells = [];

            foreach ($series[(string) $u->getKey()] as $w) {
                ($m = substr($w['on'], 0, 7)) < $from || $cells[$m] = $w['kg'];
            }
            if ($cells === []) {
                continue;
            }
            foreach ($cells as $m => $kg) {
                $sums[$m] = ['n' => ($sums[$m]['n'] ?? 0) + 1, 'kg' => ($sums[$m]['kg'] ?? 0.0) + $kg];
            }

            $rows[] = ['unit' => $u, 'cells' => $cells, 'all' => self::figures($series[(string) $u->getKey()])];
        }

        ksort($sums);

        return ['months' => array_keys($sums), 'rows' => $rows, 'sums' => $sums];
    }

    public static function days(string $from, string $to): int
    {
        return (int) CarbonImmutable::parse($from)->diffInDays(CarbonImmutable::parse($to));
    }
}
