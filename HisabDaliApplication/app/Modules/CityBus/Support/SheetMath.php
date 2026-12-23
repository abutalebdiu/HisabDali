<?php

namespace App\Modules\CityBus\Support;

use App\Modules\CityBus\Models\BusCost;
use App\Modules\CityBus\Models\BusSheet;
use App\Modules\CityBus\Models\BusTicket;

/**
 * M40.03 The sums of a sheet from its rows, in paisa. Needs tickets, costs and
 * rounds loaded on a list, or reads them.
 *
 *     expected = tickets - costs      what should come in cash
 *     diff     = handed - expected    below zero it does not add up: short
 *
 * Added by hand (batch 26).
 */
final class SheetMath
{
    /** @return array{tickets: int, count: int, rounds: int, costs: int, expected: int, handed: ?int, diff: ?int} */
    public static function of(BusSheet $sheet): array
    {
        $tickets = (int) $sheet->tickets->sum('amount_paisa');
        $costs = (int) $sheet->costs->sum('amount_paisa');
        $handed = $sheet->handed_paisa;

        return ['tickets' => $tickets, 'count' => (int) $sheet->tickets->sum('count'), 'rounds' => $sheet->rounds->count() ?: (int) $sheet->rounds_typed, 'costs' => $costs, 'expected' => $tickets - $costs,
            'handed' => $handed, 'diff' => $handed === null ? null : $handed - ($tickets - $costs)];
    }

    /** Hundredths of a percent of a sum, half up. */
    public static function part(int $paisa, int $bp): int
    {
        return intdiv($paisa * $bp + 5000, 10000);
    }

    /** @return array{count: int, amount: int} */
    public static function book(int $first, int $last, int $returned, int $fare): array
    {
        $count = max(0, $last - $first + 1 - $returned);

        return ['count' => $count, 'amount' => $count * $fare];
    }

    /** The one sum for the whole day, or null. */
    public static function daySum(BusSheet $sheet): ?BusTicket
    {
        return $sheet->tickets->first(fn (BusTicket $t) => $t->kind === BusTicket::SUM && $t->bus_round_id === null);
    }

    public static function cost(BusSheet $sheet, string $kind): ?BusCost
    {
        return $sheet->costs->firstWhere('kind', $kind);
    }

    /**
     * A sum cut into shares of hundredths of a percent that come to 10000;
     * what is left of rounding goes to the first (the own share), or the
     * largest when that is nothing.
     *
     * @param  array<string, int>  $shares  key => hundredths of a percent
     * @return array<string, int> key => paisa, together the sum
     */
    public static function split(int $paisa, array $shares): array
    {
        $out = array_map(fn (int $bp) => intdiv($paisa * $bp, 10000), $shares);
        $rest = $paisa - array_sum($out);
        $first = array_key_first($shares);

        if ($rest !== 0 && $first !== null) {
            $to = $shares[$first] > 0 ? $first : array_search(max($shares), $shares, true);
            $out[$to] += $rest;
        }

        return $out;
    }
}
