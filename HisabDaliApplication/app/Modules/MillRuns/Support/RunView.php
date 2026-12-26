<?php

namespace App\Modules\MillRuns\Support;

use App\Models\Business;
use App\Modules\MillRuns\Models\MillRun;
use App\Modules\Stock\Support\Num;
use Carbon\CarbonImmutable;

/** M61.01 What the page of one run says. Only his own figures are compared; the moisture is reckoning, no advice. Reads only. Added by hand (batch 37). */
final class RunView
{
    /**
     * @return array{in: int, out: int, lost: int, lost_pct: ?float, cost: int, lines: list<array<string, mixed>>, rice: int, rice_value: int, own: ?array{n: int, pct: ?float}, dry: ?array{want: int, more: int}, costs: ?int}
     */
    public static function of(Business $b, MillRun $run): array
    {
        $o = MillFigures::outs([(string) $run->getKey()])[(string) $run->getKey()] ?? ['in' => Num::parse((string) $run->qty, Num::QTY), 'cost' => 0, 'out' => 0, 'lines' => []];
        $rice = array_filter($o['lines'], fn (array $l) => $l['kind'] === 'rice');
        $mill = $run->kind === MillRun::MILL;

        return [
            'in' => $o['in'], 'out' => $o['out'], 'lost' => $o['in'] - $o['out'], 'lost_pct' => Kilos::pct($o['in'] - $o['out'], $o['in']), 'cost' => $o['cost'],
            'lines' => array_map(fn (array $l) => $l + ['pct' => Kilos::pct($l['qty'], $o['in'])], $o['lines']),
            'rice' => (int) array_sum(array_column($rice, 'qty')), 'rice_value' => (int) array_sum(array_column($rice, 'value')),
            'own' => $mill ? MillFigures::ownAverage($b, $run) : null, 'dry' => $mill ? null : self::dry($run, $o['in'], $o['out']), 'costs' => $mill && $run->isDone() ? self::costs($b, $run, $o['in']) : null,
        ];
    }

    /** What the paddy would weigh by its moisture before and after: (100 - a) / (100 - b) of before. @return array{want: int, more: int}|null */
    private static function dry(MillRun $run, int $in, int $out): ?array
    {
        if ($run->moisture_from === null || $run->moisture_to === null) {
            return null;
        }

        $want = self::dried($in, (string) $run->moisture_from, (string) $run->moisture_to);

        return ['want' => $want, 'more' => $out - $want];
    }

    /** @param string $from percent of moisture with one decimal */
    public static function dried(int $milli, string $from, string $to): int
    {
        return Num::mulDiv($milli, 1000 - Num::parse($from, 1), 1000 - Num::parse($to, 1));
    }

    /** Electricity, labour and the like of the month of this run, by what was milled in it: what falls on this run; null when nothing was written. */
    private static function costs(Business $b, MillRun $run, int $in): ?int
    {
        $costs = 'App\\Modules\\MillCosts\\Support\\Costs';

        if (! class_exists($costs)) {
            return null;
        }

        $day = CarbonImmutable::parse($run->day->toDateString());
        [$from, $to] = [$day->startOfMonth()->toDateString(), $day->endOfMonth()->toDateString()];
        $paisa = (int) $costs::of($b, MillKinds::MILL, $from, $to);
        $milled = MillFigures::milled($b, $from, $to)['paddy'];

        return $paisa <= 0 || $milled <= 0 ? null : Num::mulDiv($paisa, $in, $milled);
    }
}
