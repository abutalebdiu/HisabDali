<?php

namespace App\Modules\PoultryProfit\Support;

use App\Models\Business;
use App\Modules\Livestock\Models\LivestockBatch;
use App\Modules\Livestock\Support\HeadCount;
use App\Modules\Livestock\Support\Heads;
use App\Modules\LivestockBooks\Support\Facts;
use App\Modules\LivestockBooks\Support\UnitMoney;
use App\Modules\PoultryDaily\Support\FarmChoices;
use App\Modules\PoultryEggs\Support\EggSettings;
use App\Modules\PoultryEggs\Support\HeadDays;
use App\Modules\PoultryFlocks\Support\Flocks;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M57.05 What one flock cost and brought in, from its first day until today
 * (or until it ended). Money always out of the ledger (UnitMoney), growth and
 * feed out of what was written (Facts). A number that cannot be worked out is
 * null, and needs says what is missing. Reads only.
 *
 * Added by hand (batch 35).
 */
final class FlockResult
{
    /**
     * @return array{
     *  use: string, running: bool, from: string, to: string, days: int, age: ?int, heads: HeadCount,
     *  money: array<string, int>, others: list<array{name: string, paisa: int}>, parts: array{birds: int, eggs: int, litter: int, rest: int},
     *  feed: array{kg: ?float, bags: ?float, unknown: bool}, dead_pct: ?float,
     *  birds: array{heads: int, kg: ?float, paisa: int, avg_kg: ?float, avg_price: ?int},
     *  now: array{alive: int, weight: ?float, on: ?string}, live: array{kg: ?float, paisa: ?int, need: ?string, feed: ?float, said?: ?string},
     *  eggs: array{good: int, broken: int, share: ?float, cost: ?int}, fcr: ?string, facts: list<array{key: string, value: string, from: list<string>}>, needs: list<string>,
     *  profit: int, per_bird: ?int, per_day: ?int}
     */
    public static function of(Business $business, LivestockBatch $batch): array
    {
        $id = (string) $batch->getKey();
        $today = EggSettings::today();
        $running = $batch->isRunning();
        $from = $batch->operation->starts_on->toDateString();
        $ended = $running ? $today : ($batch->operation->ends_on?->toDateString() ?? $today);
        // A bill may come after the flock is gone: the money is looked at until today.
        $money = UnitMoney::of($business, null, $today)['b-'.$id] ?? UnitMoney::NONE;
        $heads = Heads::of($batch);
        $rows = DB::table('livestock_records')->where('livestock_batch_id', $id)->whereNull('cancelled_at')->whereIn('kind', ['feed', 'weight', 'eggs', 'out'])->orderBy('done_on')->orderBy('created_at')
            ->selectRaw("kind, why, done_on, heads, qty, unit, coalesce((details->>'broken')::int, 0) as broken")->get();
        $feed = $rows->where('kind', 'feed')->map(fn (object $r) => Facts::kilos($r->unit, $r->qty));
        $kg = $feed->isEmpty() ? null : (float) $feed->sum();
        $weight = $rows->where('kind', 'weight')->whereNotNull('qty')->last();
        $eggs = $rows->where('kind', 'eggs');
        $good = (int) $eggs->sum('qty');
        $parts = self::parts($business, $batch, $money);
        $sold = self::sold($business, $id);
        $worked = Facts::of($business, $batch->unit, $batch, $money, null, $today);
        $days = max(1, (int) CarbonImmutable::parse($from)->diffInDays(CarbonImmutable::parse($ended)) + 1);
        $birds = $heads->in + max(0, $heads->counted);

        $fcr = collect($worked['facts'])->firstWhere('key', 'fcr')['value'] ?? null;
        $live = $good > 0 ? ['kg' => null, 'paisa' => null, 'need' => null] : self::live($money['cost'], $rows->where('kind', 'out')->whereIn('why', ['sold', 'home', 'given']), $heads->alive, $weight?->qty);
        // Chicks are seldom weighed on their first day. A flock that is over then still shows its feed for a kilo of bird, under a name of its own.
        $live['feed'] = ! $running && $fcr === null && $kg > 0 && ! $feed->contains(null) && $live['kg'] > 0 ? round($kg / $live['kg'], 2) : null;

        return [
            'use' => Flocks::use($batch), 'running' => $running, 'from' => $from, 'to' => $ended, 'days' => $days, 'age' => $batch->ageOn($ended), 'heads' => $heads,
            'money' => $money, 'others' => self::others($business, $batch), 'parts' => $parts,
            'feed' => ['kg' => $kg, 'bags' => $kg === null ? null : round($kg / max(1, FarmChoices::of($business)['bag_kg']), 1), 'unknown' => $feed->contains(null)],
            'dead_pct' => $birds < 1 ? null : round($heads->dead * 100 / $birds, 1),
            'birds' => $sold,
            'now' => ['alive' => $heads->alive, 'weight' => $weight === null ? null : (float) $weight->qty, 'on' => $weight === null ? null : substr((string) $weight->done_on, 0, 10)],
            'live' => $live,
            'eggs' => ['good' => $good, 'broken' => (int) $eggs->sum('broken'), 'share' => self::laid($id, $eggs, $today), 'cost' => $good > 0 && $money['cost'] > 0 ? (int) round($money['cost'] / $good) : null],
            'fcr' => $fcr, 'facts' => $worked['facts'], 'needs' => $worked['needs'],
            'profit' => $money['left'], 'per_bird' => $heads->in > 0 ? (int) round($money['left'] / $heads->in) : null, 'per_day' => (int) round($money['left'] / $days),
        ];
    }

    /**
     * If all that are there were sold now at this price for a kilo. Nothing is kept.
     *
     * @param  array<string, mixed>  $result  of()
     * @return array{kg: float, sale: int, left: int}|null without a weight
     */
    public static function ifSold(array $result, int $pricePaisa, ?float $weight): ?array
    {
        $weight ??= $result['now']['weight'];

        if ($weight === null || $weight <= 0 || $result['now']['alive'] < 1) {
            return null;
        }

        $kg = $result['now']['alive'] * $weight;
        $sale = (int) round($kg * $pricePaisa);

        return ['kg' => $kg, 'sale' => $sale, 'left' => $result['money']['left'] + $sale];
    }

    // ------------------------------------------------------------------ steps

    /** Wages, electricity and the like by their heading. @return list<array{name: string, paisa: int}> */
    private static function others(Business $business, LivestockBatch $batch): array
    {
        $sums = [];

        foreach (UnitMoney::lines($business, $batch->unit, $batch, null, EggSettings::today(), 100000) as $line) {
            if ($line->kind === 'other') {
                $sums[$line->heading] = ($sums[$line->heading] ?? 0) + $line->paisa;
            }
        }

        arsort($sums);

        return array_map(fn (string $name, int $paisa) => ['name' => $name, 'paisa' => $paisa], array_keys(array_filter($sums)), array_filter($sums));
    }

    /**
     * What came in, apart: birds as the books say; of the rest what sales of eggs and of litter put on this flock, and what is left over.
     *
     * @param  array<string, int>  $money
     * @return array{birds: int, eggs: int, litter: int, rest: int}
     */
    private static function parts(Business $business, LivestockBatch $batch, array $money): array
    {
        $by = DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->join('ledger_entries as e', 'e.id', '=', 'l.entry_id')->join('livestock_trades as t', 't.voucher_id', '=', 'e.voucher_id')
            ->where('l.business_id', $business->getKey())->where('l.operation_id', $batch->operation_id)->where('l.is_closing', false)->where('a.code', '4986')->whereNull('t.undone_at')
            ->selectRaw('(select what from livestock_trade_lines x where x.livestock_trade_id = t.id order by line_no limit 1) as what, sum(l.credit - l.debit)::bigint as paisa')->groupByRaw('1')->pluck('paisa', 'what');
        [$eggs, $litter] = [(int) ($by['eggs'] ?? 0), (int) ($by['dung'] ?? 0)];

        return ['birds' => $money['sold'], 'eggs' => $eggs, 'litter' => $litter, 'rest' => $money['produce'] - $eggs - $litter];
    }

    /** Birds that were sold: how many, how heavy, for how much. @return array{heads: int, kg: ?float, paisa: int, avg_kg: ?float, avg_price: ?int} */
    private static function sold(Business $business, string $batchId): array
    {
        $rows = DB::table('livestock_trade_lines as l')->join('livestock_trades as t', 't.id', '=', 'l.livestock_trade_id')->where('t.business_id', $business->getKey())->where('t.livestock_batch_id', $batchId)->whereNull('t.undone_at')->where('t.kind', 'sale')->where('l.what', 'heads')
            ->get(['l.heads', 'l.qty', 'l.amount_paisa']);
        // Averages only of those that were weighed.
        $weighed = $rows->whereNotNull('qty');
        $kg = (float) $weighed->sum('qty');
        $n = (int) $weighed->sum('heads');

        return ['heads' => (int) $rows->sum('heads'), 'kg' => $weighed->isEmpty() ? null : $kg, 'paisa' => (int) $rows->sum('amount_paisa'), 'avg_kg' => $n > 0 && $kg > 0 ? round($kg / $n, 2) : null, 'avg_price' => $kg > 0 ? (int) round($weighed->sum('amount_paisa') / $kg) : null];
    }

    /**
     * All that was spent, chicks too, for a kilo of live bird: those that left alive, and those that are there at their last weight.
     *
     * @param  Collection<int, object>  $gone
     * @return array{kg: ?float, paisa: ?int, need: ?string, said?: ?string} said: what stands for a weight that was not written
     */
    private static function live(int $cost, $gone, int $alive, mixed $weight): array
    {
        $filled = Facts::withoutWeight($gone, $weight === null ? null : (float) $weight);
        $gone = $filled['rows'];

        if ($gone->contains(fn (object $r) => $r->qty === null)) {
            return ['kg' => null, 'paisa' => null, 'need' => 'out_kg'];
        }
        if ($alive > 0 && $weight === null) {
            return ['kg' => null, 'paisa' => null, 'need' => 'now'];
        }

        $kg = (float) $gone->sum('qty') + $alive * (float) $weight;

        return ['kg' => $kg > 0 ? $kg : null, 'paisa' => $kg > 0 && $cost > 0 ? (int) round($cost / $kg) : null, 'need' => null, 'said' => $filled['n'] < 1 ? null : (string) __('livestock_books.facts_from.no_weight', ['n' => Display::number($filled['n']), 'avg' => Display::quantity(round($filled['avg'], 2))])];
    }

    /** Eggs of 100 birds on the days with eggs written, on average. @param \Illuminate\Support\Collection<int, object> $eggs */
    private static function laid(string $batchId, $eggs, string $today): ?float
    {
        if ($eggs->isEmpty()) {
            return null;
        }

        $birds = HeadDays::of([$batchId], substr((string) $eggs->first()->done_on, 0, 10), $today)[$batchId];
        $days = $eggs->pluck('done_on')->map(fn ($d) => substr((string) $d, 0, 10))->unique();
        $there = $days->sum(fn (string $d) => $birds[$d] ?? 0);

        return $there < 1 ? null : round(((int) $eggs->sum('qty') + (int) $eggs->sum('broken')) * 100 / $there, 1);
    }
}
