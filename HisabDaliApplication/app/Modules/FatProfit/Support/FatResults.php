<?php

namespace App\Modules\FatProfit\Support;

use App\Models\Business;
use App\Modules\DairyCosts\Support\CowCosts;
use App\Modules\FatCosts\Support\FatFarm;
use App\Modules\Livestock\Models\LivestockUnit;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * M59.05 What each animal cost and brought in from its first day until today,
 * with its days and its growth, and the same by lot. Money out of the ledger
 * (AnimalResult), weights out of FatWeights. What cannot be worked out is
 * null. Reads only. Added by hand (batch 36).
 */
final class FatResults
{
    /** The books of a farm may have costs from before the first day of an animal. */
    public const START = '1900-01-01';

    /**
     * @param  Collection<int, LivestockUnit>  $units
     * @return Collection<int, object> in the order of $units: {unit, lot, state, there, since, until, days, money, weight, grown, per_day, day_cost}
     *                                 state: here|sold|home|given|other|died; grown: null or {paisa, cost, kg, from, to}; paisa is the cost of a kilo grown
     */
    public static function of(Business $b, Collection $units): Collection
    {
        $ids = $units->map(fn (LivestockUnit $u) => (string) $u->getKey())->values()->all();
        $today = FatProfitSettings::today();
        $money = AnimalResult::many($b, $units);
        $left = FatFarm::left($ids);
        $lotOf = FatFarm::lotOf($b);
        $weights = FatFarm::weights($b, $ids);
        $grew = array_filter($weights, fn (array $w) => ($w['gain'] ?? 0) > 0 && $w['first_on'] < $w['last_on']);
        $kept = AnimalResult::kept($b, array_map(fn (array $w) => [(string) $w['first_on'], (string) $w['last_on']], $grew));

        return $units->map(function (LivestockUnit $u) use ($today, $money, $left, $lotOf, $weights, $grew, $kept) {
            $id = (string) $u->getKey();
            $there = FatFarm::there($u);
            $gone = $there ? null : ($left[$id] ?? null);
            $since = FatFarm::since($u);
            $until = $there ? $today : ($gone->on ?? $u->asset->status_on?->toDateString() ?? $today);
            $days = max(1, (int) CarbonImmutable::parse($since)->diffInDays(CarbonImmutable::parse($until)));
            $m = $money[$id];
            $w = $grew[$id] ?? null;
            $keep = array_sum(array_intersect_key($m, array_flip(AnimalResult::KEEP)));

            return (object) [
                'unit' => $u, 'lot' => $lotOf[$id] ?? null, 'state' => $there ? 'here' : ($gone->why ?? 'other'), 'there' => $there, 'since' => $since, 'until' => $until, 'days' => $days, 'money' => $m, 'weight' => $weights[$id] ?? null,
                'grown' => $w === null || $kept[$id] <= 0 ? null : (object) ['paisa' => (int) round($kept[$id] / $w['gain']), 'cost' => $kept[$id], 'kg' => (float) $w['gain'], 'from' => (string) $w['first_on'], 'to' => (string) $w['last_on']],
                'per_day' => $there ? null : (int) round($m['left'] / $days), 'day_cost' => $keep > 0 ? (int) round($keep / $days) : null,
            ];
        })->values();
    }

    /**
     * All of the farm by lot: in a lot the sold ones first, who left most on
     * top, then those that are there, then those that died.
     *
     * @return list<array{id: ?string, name: string, rows: Collection<int, object>, sum: array<string, int>, here: int, best: ?object}>
     */
    public static function lots(Business $b, ?string $lot = null): array
    {
        $units = FatFarm::units($b);
        // Bought by mistake and taken back: not in the lot, unless money still stands in its name.
        $mistaken = FatFarm::mistaken($units->map(fn (LivestockUnit $u) => (string) $u->getKey())->all());
        $rows = self::of($b, $units)->filter(fn (object $r) => $r->there || $r->money !== AnimalResult::NONE || ($r->lot !== null && ! isset($mistaken[(string) $r->unit->getKey()])));
        $order = ['sold' => 0, 'home' => 1, 'here' => 2, 'given' => 3, 'other' => 4, 'died' => 5];
        $out = [];

        foreach ([...FatFarm::lots($b), '' => (string) __('fat_costs.no_lot')] as $id => $name) {
            if ($lot !== null && (string) $id !== $lot) {
                continue;
            }

            $mine = $rows->filter(fn (object $r) => (string) $r->lot === (string) $id)->sortBy([fn (object $x, object $y) => $order[$x->state] <=> $order[$y->state], fn (object $x, object $y) => $y->money['left'] <=> $x->money['left']])->values();

            if ($mine->isNotEmpty()) {
                $sold = $mine->where('state', 'sold');
                $out[] = ['id' => $id === '' ? null : (string) $id, 'name' => $name, 'rows' => $mine, 'sum' => AnimalResult::sum($mine->map(fn (object $r) => $r->money)), 'here' => $mine->where('there', true)->count(), 'best' => $sold->count() > 1 ? $sold->first() : null];
            }
        }

        return $out;
    }

    /** What stands in no animal's name, from the start until today. @return array{costs: list<array{name: string, paisa: int}>, incomes: list<array{name: string, paisa: int}>, cost: int, income: int} */
    public static function apart(Business $b): array
    {
        $today = FatProfitSettings::today();
        [$loose, $bought] = CowCosts::loose($b, self::START, $today);
        $costs = $loose->map(fn (object $l) => ['name' => $l->name, 'paisa' => $l->paisa])->when($bought !== 0, fn (Collection $c) => $c->push(['name' => (string) __('fat_profit.bought_loose'), 'paisa' => $bought]))->values()->all();
        $incomes = LooseIncome::of($b, self::START, $today)->map(fn (object $l) => ['name' => $l->name, 'paisa' => $l->paisa])->all();

        return ['costs' => $costs, 'incomes' => $incomes, 'cost' => array_sum(array_column($costs, 'paisa')), 'income' => array_sum(array_column($incomes, 'paisa'))];
    }

    /** What has to come in so that the cost so far is covered, with what selling its dung cost. @param array<string, int> $money of AnimalResult */
    public static function least(array $money): int
    {
        return max(0, $money['cost'] + $money['sale_cost'] - $money['produce']);
    }

    /**
     * If it were sold now: for this price, or for a price of a kilo and its
     * weight. What the sale itself would cost is not in it. Nothing is kept.
     *
     * @param  array<string, int>  $money  of AnimalResult
     * @return array{sale: int, left: int}|null when neither can be worked out
     */
    public static function ifSold(array $money, ?int $price, ?int $perKilo, ?float $kg): ?array
    {
        $sale = $price ?? ($perKilo !== null && $kg !== null && $kg > 0 ? (int) round($perKilo * $kg) : null);

        return $sale === null ? null : ['sale' => $sale, 'left' => $money['left'] + $sale];
    }
}
