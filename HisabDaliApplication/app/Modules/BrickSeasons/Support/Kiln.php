<?php

namespace App\Modules\BrickSeasons\Support;

use App\Modules\BrickSeasons\Models\BrickLot;
use App\Modules\BrickSeasons\Models\BrickSeason;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M72.01 How many bricks are where. Nothing is stored: every number is a sum
 * of the rows that stand, and always
 *
 *   made - lost + counted = field + loaded
 *   loaded = good + broken + short + kiln
 *
 * ("counted" is what a count of the field added or took off; "short" is what
 * did not come out of a round that was closed with a word.)
 * Added by hand (batch 42).
 */
final class Kiln
{
    public const NOTHING = ['made' => 0, 'lost' => 0, 'counted' => 0, 'loaded' => 0, 'field' => 0, 'good' => 0, 'broken' => 0, 'short' => 0, 'kiln' => 0];

    /** @return array{made: int, lost: int, counted: int, loaded: int, field: int, good: int, broken: int, short: int, kiln: int} */
    public static function now(BrickSeason $season): array
    {
        return self::ofMany([(string) $season->getKey()])[(string) $season->getKey()];
    }

    /** @param list<string> $ids seasons @return array<string, array<string, int>> */
    public static function ofMany(array $ids): array
    {
        $out = array_fill_keys($ids, self::NOTHING);

        foreach (DB::table('brick_raws')->whereIn('season_id', $ids)->whereNull('undone_at')->groupBy('season_id', 'kind')->selectRaw('season_id, kind, sum(qty) as qty')->get() as $r) {
            $key = ['made' => 'made', 'lost' => 'lost', 'count' => 'counted'][$r->kind];
            $out[$r->season_id][$key] = $key === 'lost' ? -(int) $r->qty : (int) $r->qty;
        }

        foreach (DB::table('brick_lots')->whereIn('season_id', $ids)->whereNull('undone_at')->groupBy('season_id')->selectRaw('season_id, sum(qty) as qty, sum(case when closed_on is not null then qty else 0 end) as closed')->get() as $r) {
            $out[$r->season_id]['loaded'] = (int) $r->qty;
            $out[$r->season_id]['short'] = (int) $r->closed;
        }

        foreach (DB::table('brick_outs as o')->join('brick_lots as l', 'l.id', '=', 'o.lot_id')->whereIn('o.season_id', $ids)->whereNull('o.undone_at')->groupBy('o.season_id')
            ->selectRaw('o.season_id, sum(o.good) as good, sum(o.broken) as broken, sum(case when l.closed_on is not null then o.good + o.broken else 0 end) as closed')->get() as $r) {
            $out[$r->season_id]['good'] = (int) $r->good;
            $out[$r->season_id]['broken'] = (int) $r->broken;
            $out[$r->season_id]['short'] -= (int) $r->closed;
        }

        return array_map(fn (array $n) => ['field' => $n['made'] - $n['lost'] + $n['counted'] - $n['loaded'], 'kiln' => $n['loaded'] - $n['good'] - $n['broken'] - $n['short']] + $n, $out);
    }

    /** Still in a round: nothing when it was closed. */
    public static function inLot(BrickLot $lot): int
    {
        return $lot->closed_on !== null || ! $lot->stands() ? 0 : $lot->qty - array_sum(self::outOf($lot));
    }

    /** @return array{good: int, broken: int} */
    public static function outOf(BrickLot $lot): array
    {
        $r = DB::table('brick_outs')->where('lot_id', $lot->getKey())->whereNull('undone_at')->selectRaw('coalesce(sum(good), 0) as good, coalesce(sum(broken), 0) as broken')->first();

        return ['good' => (int) $r->good, 'broken' => (int) $r->broken];
    }

    /**
     * The rounds of a season with what came out, the newest first.
     *
     * @return Collection<int, object{lot: BrickLot, good: int, broken: int, short: int, left: int, percent: ?int}> percent: good ones in tenths of a percent of what was loaded; null until all is out
     */
    public static function lots(BrickSeason $season): Collection
    {
        $lots = BrickLot::query()->withoutGlobalScope('business')->where('season_id', $season->getKey())->standing()->with('party')->orderByDesc('number')->get();
        $outs = DB::table('brick_outs')->where('season_id', $season->getKey())->whereNull('undone_at')->groupBy('lot_id')->selectRaw('lot_id, sum(good) as good, sum(broken) as broken')->get()->keyBy('lot_id');

        return $lots->map(function (BrickLot $lot) use ($outs) {
            [$good, $broken] = [(int) ($outs[$lot->getKey()]->good ?? 0), (int) ($outs[$lot->getKey()]->broken ?? 0)];
            $rest = $lot->qty - $good - $broken;
            $over = $lot->closed_on !== null || $rest === 0;

            return (object) ['lot' => $lot, 'good' => $good, 'broken' => $broken, 'short' => $lot->closed_on !== null ? $rest : 0, 'left' => $over ? 0 : $rest, 'percent' => $over ? (int) round($good * 1000 / $lot->qty) : null];
        });
    }

    /** What was done on each day or in each month, the newest first. @return array<string, array{made: int, lost: int, counted: int, loaded: int, good: int, broken: int}> "2026-12-29" or "2026-12" => bricks */
    public static function flow(BrickSeason $season, bool $months = false, ?string $from = null): array
    {
        $key = $months ? "to_char(day, 'YYYY-MM')" : "to_char(day, 'YYYY-MM-DD')";
        $out = [];
        $rows = fn (string $table, string $sums, string $by = '') => DB::table($table)->where('season_id', $season->getKey())->whereNull('undone_at')->when($from, fn ($q) => $q->where('day', '>=', $from))->groupByRaw($key.$by)->selectRaw($key.' as k, '.$sums)->get();
        $add = function (string $k, string $what, int $n) use (&$out) {
            $out[$k] ??= ['made' => 0, 'lost' => 0, 'counted' => 0, 'loaded' => 0, 'good' => 0, 'broken' => 0];
            $out[$k][$what] += $n;
        };

        foreach ($rows('brick_raws', 'kind, sum(qty) as qty', ', kind') as $r) {
            $add($r->k, ['made' => 'made', 'lost' => 'lost', 'count' => 'counted'][$r->kind], $r->kind === 'lost' ? -(int) $r->qty : (int) $r->qty);
        }

        foreach ($rows('brick_lots', 'sum(qty) as qty') as $r) {
            $add($r->k, 'loaded', (int) $r->qty);
        }

        foreach ($rows('brick_outs', 'sum(good) as good, sum(broken) as broken') as $r) {
            $add($r->k, 'good', (int) $r->good);
            $add($r->k, 'broken', (int) $r->broken);
        }

        krsort($out);

        return $out;
    }

    /** Who did how much; the last row (no party) is what was written without a name. @return list<array{party_id: ?string, name: ?string, contract: bool, raw: int, load: int, unload: int}> */
    public static function people(BrickSeason $season): array
    {
        $out = [];

        foreach (['raw' => ['brick_raws', 'qty', ['kind' => 'made']], 'load' => ['brick_lots', 'qty', []], 'unload' => ['brick_outs', 'good + broken', []]] as $step => [$table, $sum, $where]) {
            foreach (DB::table($table.' as s')->leftJoin('parties as p', 'p.id', '=', 's.party_id')->where('s.season_id', $season->getKey())->whereNull('s.undone_at')->where($where)->groupBy('s.party_id', 'p.name', 's.contract')->selectRaw("s.party_id, p.name, s.contract, sum($sum) as qty")->get() as $r) {
                $key = (string) $r->party_id;
                $out[$key] ??= ['party_id' => $r->party_id, 'name' => $r->name, 'contract' => (bool) $r->contract, 'raw' => 0, 'load' => 0, 'unload' => 0];
                $out[$key][$step] += (int) $r->qty;
            }
        }

        uasort($out, fn (array $a, array $b) => [$a['party_id'] === null, ! $a['contract'], $a['name']] <=> [$b['party_id'] === null, ! $b['contract'], $b['name']]);

        return array_values($out);
    }

    /** The first day a brick was written, or null. */
    public static function firstDay(BrickSeason $season): ?string
    {
        $first = array_filter(array_map(fn (string $t) => DB::table($t)->where('season_id', $season->getKey())->whereNull('undone_at')->min('day'), ['brick_raws', 'brick_lots', 'brick_outs']));

        return $first === [] ? null : min($first);
    }
}
