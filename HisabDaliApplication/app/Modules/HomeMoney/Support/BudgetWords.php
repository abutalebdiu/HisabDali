<?php

namespace App\Modules\HomeMoney\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\Budgets\Support\Headings;
use App\Modules\Budgets\Support\Months;
use App\Modules\Budgets\Support\Sheet;
use App\Modules\Budgets\Support\Spending;
use App\Modules\Budgets\Support\Suggestions;
use App\Modules\Ledger\Support\Money;
use App\Support\Access\Access;
use App\Support\Display;

/**
 * M52.02 What the pages of a home say of the budget; the budget itself is the
 * module Budgets (M23.07). Right after an expense: how much of its heading is
 * left or that it is over; on the first page the month in one line; and rows
 * for a first budget. For who may see the budget only. Added by hand (batch 32).
 */
final class BudgetWords
{
    /** The month in one line, or null without a budget. @return ?array{limit: int, used: int, left: int, percent: int, state: string} */
    public static function month(Business $business): ?array
    {
        $sheet = self::sheet($business, Months::now());

        return $sheet === null ? null : $sheet->top();
    }

    /** After an expense. @return list<array{text: string, bad: bool}> */
    public static function after(Business $business, Voucher $voucher): array
    {
        $month = $voucher->voucher_date->format('Y-m');

        if ($voucher->voucher_type !== Entries::EXPENSE || ($sheet = self::sheet($business, $month)) === null) {
            return [];
        }

        $byHeading = $sheet->byHeading(Headings::of((string) $business->getKey()));
        $lines = [];

        foreach ($voucher->lines->where('line_kind', VoucherLine::ACCOUNT) as $line) {
            $found = $byHeading[(string) $line->account_id] ?? null;
            $found === null || $lines[(string) $found['id']] = $found;
        }

        if ($sheet->whole !== null && ($lines === [] || $sheet->whole['state'] !== 'ok')) {
            $lines[''] = $sheet->whole;
        }

        return array_values(array_map(fn (array $l) => [
            'text' => __($l['left'] < 0 ? 'home_money.budget.over' : 'home_money.budget.left', ['name' => $l['label'], 'amount' => Money::show(abs($l['left'])), 'percent' => Display::number($l['percent'])]),
            'bad' => $l['state'] !== 'ok',
        ], $lines));
    }

    /**
     * Boxes for a first budget: the headings that cost most in the last full
     * months (this month's when there is none yet) with a round proposal, then
     * the usual ones with an empty box.
     *
     * @return list<array{id: string, label: string, paisa: ?int}>
     */
    public static function first(Business $business): array
    {
        $id = (string) $business->getKey();
        $headings = Headings::of($id);
        $was = array_map(fn (array $r) => $r['average'], Suggestions::for($id, Months::now(), $headings)['rows']);

        if (array_sum($was) === 0) {
            $was = Spending::paisa(Spending::monthly($id, Months::first(Months::now()), Months::last(Months::now()), $headings->ids())[Months::now()] ?? []);
        }

        $was = array_filter($was, fn (int $paisa, string $a) => $paisa > 0 && ($headings->rows[$a]['offered'] ?? false), ARRAY_FILTER_USE_BOTH);
        arsort($was);
        $codes = array_column($headings->rows, 'id', 'code');
        $usual = array_filter(array_map(fn (string $code) => $codes[$code] ?? null, (array) HomeMoneySettings::get('start_tiles')['expense']));
        $ids = array_slice(array_values(array_unique([...array_keys($was), ...$usual])), 0, (int) HomeMoneySettings::get('budget_rows'));

        return array_map(fn (string $a) => ['id' => $a, 'label' => $headings->name($a), 'paisa' => isset($was[$a]) ? self::round($was[$a]) : null], $ids);
    }

    /** Up to the next ৳100, from ৳5,000 on to the next ৳500. */
    public static function round(int $paisa): int
    {
        $step = $paisa >= 5000_00 ? 500_00 : 100_00;

        return intdiv($paisa + $step - 1, $step) * $step;
    }

    private static function sheet(Business $business, string $month): ?Sheet
    {
        return Access::allows('core.report.budget.view') && Sheet::exists((string) $business->getKey(), $month) ? Sheet::of($business, $month) : null;
    }
}
