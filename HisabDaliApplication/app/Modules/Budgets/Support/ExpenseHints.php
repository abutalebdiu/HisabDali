<?php

namespace App\Modules\Budgets\Support;

use App\Models\Business;
use App\Modules\Ledger\Support\Money;
use App\Support\Access\Access;
use App\Support\Display;

/**
 * M23.07 "85% of this heading's budget is spent", on the form of an expense
 * (budgets::partials.expense_hint). For who may see the budget, and for the
 * running month only. A business without a budget costs that page one small
 * question. Added by hand (batch 23).
 */
final class ExpenseHints
{
    /** @return array{lines: array<string, array{text: string, bad: bool}>, full: list<string>} text by heading; and those near or over the budget */
    public static function of(?Business $business): array
    {
        $month = Months::now();

        if ($business === null || ! Access::allows('core.report.budget.view') || ! Sheet::exists((string) $business->getKey(), $month)) {
            return ['lines' => [], 'full' => []];
        }

        $headings = Headings::of((string) $business->getKey());
        $sheet = Sheet::of($business, $month, headings: $headings);
        $lines = array_map(fn (array $l) => ['text' => self::text($l), 'bad' => $l['state'] !== 'ok'], $sheet->byHeading($headings));
        $near = array_filter([...($sheet->whole === null ? [] : [$sheet->whole]), ...$sheet->lines], fn (array $l) => $l['state'] !== 'ok');

        return ['lines' => $lines, 'full' => array_values(array_map(fn (array $l) => $l['label'].': '.self::text($l), $near))];
    }

    private static function text(array $l): string
    {
        return __($l['left'] < 0 ? 'budgets.hint_over' : 'budgets.hint', ['percent' => Display::number($l['percent']), 'amount' => Money::show(abs($l['left']))]);
    }
}
