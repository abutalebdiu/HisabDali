<?php

namespace App\Modules\FatCosts\Support;

use App\Models\Business;
use App\Modules\DairyCosts\Support\CowCosts;
use App\Modules\FatProfit\Support\AnimalResult;
use App\Modules\Livestock\Models\LivestockUnit;
use Illuminate\Support\Collection;

/**
 * M59.02 What keeping the animals cost in some days, by animal and by lot,
 * from the ledger. What names no animal stands apart by heading, and so does
 * what buying and selling cost. Together it is every cost in the books of
 * these days. Reads only. Added by hand (batch 36).
 */
final class FatBook
{
    /** Columns of the page and the file. */
    public const PARTS = [...AnimalResult::KEEP, 'keep'];

    /**
     * @return array{rows: Collection<int, object>, sum: array<string, int>, lots: list<array{id: ?string, name: string, n: int, money: array<string, int>}>, loose: Collection<int, object>, loose_sum: int, trade: int, running: int}
     *                                                                                                                                                                                                                      rows: {unit, there, lot (id or null), money}, the dearest first; money has PARTS; trade: bought, toll, carriage and what sales cost
     */
    public static function of(Business $b, string $from, string $to): array
    {
        $units = FatFarm::units($b);
        $money = AnimalResult::many($b, $units, $from, $to);
        $lotOf = FatFarm::lotOf($b);
        $rows = $units->map(fn (LivestockUnit $u) => (object) ['unit' => $u, 'there' => FatFarm::there($u), 'lot' => $lotOf[(string) $u->getKey()] ?? null, 'money' => self::keep($money[(string) $u->getKey()])])
            ->filter(fn (object $r) => $r->there || $r->money['keep'] !== 0)->sortByDesc(fn (object $r) => $r->money['keep'])->values();
        $all = AnimalResult::sum($money);
        [$loose, $looseBought] = CowCosts::loose($b, $from, $to);
        $lots = [];

        foreach ([...FatFarm::lots($b), '' => (string) __('fat_costs.no_lot')] as $id => $name) {
            $mine = $rows->filter(fn (object $r) => (string) $r->lot === (string) $id);
            $mine->isEmpty() || $lots[] = ['id' => $id === '' ? null : (string) $id, 'name' => $name, 'n' => $mine->count(), 'money' => self::sum($mine)];
        }

        $sum = self::keep($all);

        return ['rows' => $rows, 'sum' => $sum, 'lots' => $lots, 'loose' => $loose, 'loose_sum' => (int) $loose->sum('paisa'), 'trade' => $all['bought'] + $all['bought_other'] + $all['sale_cost'] + $looseBought, 'running' => $sum['keep'] + (int) $loose->sum('paisa')];
    }

    /** @param array<string, int> $m of AnimalResult @return array<string, int> */
    public static function keep(array $m): array
    {
        $m = array_intersect_key($m, array_flip(AnimalResult::KEEP));

        return $m + ['keep' => array_sum($m)];
    }

    /** @param Collection<int, object> $rows @return array<string, int> */
    public static function sum(Collection $rows): array
    {
        return array_combine(self::PARTS, array_map(fn (string $p) => (int) $rows->sum(fn (object $r) => $r->money[$p]), self::PARTS));
    }
}
