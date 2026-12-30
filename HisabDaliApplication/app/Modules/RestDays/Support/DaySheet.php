<?php

namespace App\Modules\RestDays\Support;

use App\Modules\Ledger\Support\Money;

/** M82.05 The sheet of a day as rows of words and sums, the same on the page, on paper and in Excel; and the columns of a month. Added by hand (batch 46). */
final class DaySheet
{
    /**
     * Three parts, each a sum that adds up to its last row.
     *
     * @param  array<string, int>  $t  DayBook::total()
     * @param  array<string, array>  $lists  places, costs, income
     * @return array<string, list<array{words: string, paisa: int, strong?: bool, help?: string}>> sales, money, left
     */
    public static function parts(array $t, array $lists, bool $seesLeft, bool $seesPay): array
    {
        $w = fn (string $k, array $with = []) => (string) __('rest_days.rows.'.$k, $with);
        $some = fn (array $rows) => array_values(array_filter($rows, fn (array $r) => $r['paisa'] !== 0 || ($r['strong'] ?? false)));
        $inside = $t['vat'] - $t['vat_top'];

        $sales = $some([
            ['words' => $w('food'), 'paisa' => $t['food']], ['words' => $w('less'), 'paisa' => -$t['less']], ['words' => $w('service'), 'paisa' => $t['service']], ['words' => $w('vat'), 'paisa' => $t['vat_top']],
            ['words' => $w('total'), 'paisa' => $t['total'], 'strong' => true],
        ]);
        $money = [
            ...array_map(fn (string $name, int $n) => ['words' => $name, 'paisa' => $n], array_keys($lists['places']), $lists['places']),
            ['words' => $w('taken'), 'paisa' => $t['taken'], 'strong' => true],
            ...$some([['words' => $w('collected'), 'paisa' => $t['collected']], ['words' => $w('back'), 'paisa' => $t['back']], ['words' => $w('owed'), 'paisa' => $t['owed']]]),
        ];
        $left = $some([
            ['words' => $w('sold'), 'paisa' => $t['sold'], 'strong' => true],
            ...array_map(fn (string $name, int $n) => ['words' => $name, 'paisa' => $n], array_keys($lists['income']), $lists['income']),
            ['words' => $w('raw'), 'paisa' => -$t['raw']], ['words' => $w('bought'), 'paisa' => -$t['bought']], ['words' => $w('wasted'), 'paisa' => -$t['wasted']],
            ...array_map(fn (string $name, int $n) => ['words' => $name, 'paisa' => -$n], array_keys($lists['costs']), $lists['costs']),
            ...($seesPay ? [['words' => $w('pay'), 'paisa' => -$t['pay']]] : []),
            ...($seesLeft ? [['words' => $w('left'), 'paisa' => $t['left'], 'strong' => true]] : []),
        ]);

        return ['sales' => $sales, 'money' => $money, 'left' => $left, 'aside' => $some([['words' => $w('vat_inside'), 'paisa' => $inside], ['words' => $w('vat_all'), 'paisa' => $t['vat']], ['words' => $w('market'), 'paisa' => $t['market']]])];
    }

    /** The sheet as one table for paper and Excel. @param array<string, list<array<string, mixed>>> $sheet @return array{0: list<array<string, mixed>>, 1: list<array<string, string>>, 2: null} */
    public static function table(array $sheet): array
    {
        $rows = [];

        foreach ($sheet as $part => $lines) {
            foreach ($lines as $line) {
                $rows[] = ['part' => (string) __('rest_days.parts.'.$part), 'label' => $line['words'], 'paisa' => Money::signed($line['paisa'])];
            }
        }

        return [[['key' => 'part', 'label' => (string) __('rest_days.part')], ['key' => 'label', 'label' => (string) __('rest_days.what')], ['key' => 'paisa', 'label' => (string) __('rest_days.sum'), 'align' => 'right', 'numeric' => true, 'money' => true]], $rows, null];
    }

    /** @return list<array<string, mixed>> */
    public static function columns(bool $seesLeft, bool $seesPay): array
    {
        $keys = ['bills', 'food', 'less', 'service', 'vat', 'total', 'back', 'taken', 'owed', 'sold', 'income', 'raw', 'bought', 'wasted', 'costs', ...($seesPay ? ['pay'] : []), ...($seesLeft ? ['left'] : [])];

        return [['key' => 'label', 'label' => (string) __('rest_days.day')], ...array_map(fn (string $k) => ['key' => $k, 'label' => (string) __('rest_days.columns.'.$k), 'align' => 'right', 'numeric' => true] + ($k === 'bills' ? [] : ['money' => true]), $keys)];
    }
}
