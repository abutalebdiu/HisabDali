<?php

namespace App\Modules\ChamberPlaces\Support;

use App\Models\Business;
use App\Modules\ChamberIncome\Support\IncomeBook;

/**
 * M76.04 Accounts by chamber for some days: one line for each thing, one
 * column for each chamber, one for what belongs to none (from before the
 * chambers were kept apart, or paid for all of them) and the whole. Every
 * figure is IncomeBook's, so the columns add up to the page of the income and
 * to the ledger. Nothing is shared out. It only reads. Added by hand (batch
 * 45).
 */
final class PlaceBook
{
    /**
     * @return array{columns: array<string, string>, lines: list<array{key: string, label: string, money: bool, sum: bool, values: array<string, int>, total: int}>} columns: chamber id (or IncomeBook::NONE) => name
     */
    public static function of(Business $business, string $from, string $until): array
    {
        $columns = Places::options($business, true) + [IncomeBook::NONE => (string) __('chamber_places.report.none')];
        [$total, $kinds, $costs] = [[], [], []];

        foreach (array_keys($columns) as $id) {
            $total[$id] = IncomeBook::total(IncomeBook::days($business, $from, $until, $id));
            $kinds[$id] = IncomeBook::kinds($business, $from, $until, $id);
            $costs[$id] = IncomeBook::costs($business, $from, $until, $id);
        }

        $lines = [];
        $line = function (string $key, string $label, callable $of, bool $money = true, bool $sum = false, bool $always = false) use (&$lines, $columns) {
            $values = array_combine(array_keys($columns), array_map(fn ($id) => (int) $of((string) $id), array_keys($columns)));
            ($always || array_filter($values) !== []) && $lines[] = ['key' => $key, 'label' => $label, 'money' => $money, 'sum' => $sum, 'values' => $values, 'total' => array_sum($values)];
        };
        $say = fn (string $k, array $v = []) => (string) __('chamber_places.report.'.$k, $v);

        $line('patients', $say('patients'), fn (string $id) => $total[$id]['patients'], false, false, true);

        foreach (array_keys(reset($kinds)) as $kind) {
            $line('fee_'.$kind, $say('fee', ['kind' => __('chamber_fee_rates.options.kind.'.$kind)]), fn (string $id) => $kinds[$id][$kind]['fees']);
        }

        $line('gone', $say('gone'), fn (string $id) => $total[$id]['fees'] - array_sum(array_column($kinds[$id], 'fees')));
        $line('fees', $say('fees'), fn (string $id) => $total[$id]['fees'], sum: true, always: true);
        $line('less', $say('less'), fn (string $id) => $total[$id]['less']);
        $line('income', $say('income'), fn (string $id) => $total[$id]['income']);

        foreach (array_unique(array_merge(...array_values(array_map(array_keys(...), $costs)))) as $name) {
            $line('cost', $say('cost', ['name' => $name]), fn (string $id) => $costs[$id][$name] ?? 0);
        }

        $line('costs', $say('costs'), fn (string $id) => $total[$id]['costs'], sum: true, always: true);

        if (IncomeBook::seesPay()) {
            $line('pay', $say('pay'), fn (string $id) => $total[$id]['pay']);
            $line('left', $say('left'), fn (string $id) => $total[$id]['left'], sum: true, always: true);
        }

        // Nothing without a chamber in these days: no empty column.
        if (array_filter(array_map(fn (array $l) => $l['values'][IncomeBook::NONE], $lines)) === []) {
            unset($columns[IncomeBook::NONE]);
            array_walk($lines, function (array &$l) {
                unset($l['values'][IncomeBook::NONE]);
            });
        }

        return ['columns' => $columns, 'lines' => $lines];
    }
}
