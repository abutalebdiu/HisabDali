<?php

namespace App\Modules\WorkWages\Support;

use App\Modules\Ledger\Support\Money;
use App\Modules\WorkWages\Models\WorkWageLine;
use App\Modules\WorkWages\Models\WorkWageRun;
use App\Support\Display;

/** M70.03, M71.03, M72.03 The slip of a reckoning: what somebody did by good, step and rate, days, jobs, more and less, sum, given, left. On paper, and as words to copy into a message; nothing is sent by the software. Added by hand (batch 42). */
final class Slip
{
    /** @return list<array{what: string, n: string, paisa: int}> pieces, jobs, days, then what was more or less by hand; n is empty for jobs without a number and the last */
    public static function rows(WorkWageRun $run, ?string $locale = null): array
    {
        $rows = [];

        foreach ($run->lines as $l) {
            $words = implode(', ', array_filter([$l->item?->name, Steps::label($l->step, $locale)], filled(...)));

            if ($l->kind === WorkWageLine::HAND || $l->kind === 'job') {
                $rows[] = ['sort' => $l->kind === 'job' ? 'job' : 'zz', 'what' => implode(', ', array_filter([$words, $l->words], filled(...))) ?: (string) __('work_wages.kinds.job', [], $locale), 'n' => '', 'paisa' => $l->amount_paisa];

                continue;
            }

            $key = implode('|', [$l->kind, $l->item_id, Steps::key($l->step), $l->rate_paisa, $l->per_qty]);
            $rows[$key] ??= ['sort' => $l->kind === 'day' ? 'x' : 'a', 'what' => $l->kind === 'day' ? (string) __('work_wages.slip.days_worked', [], $locale) : ($words !== '' ? $words : (string) __('work_wages.kinds.piece', [], $locale)), 'count' => 0, 'unit' => $l->kind === 'day' ? '' : ($l->item?->unitSymbol() ?? (string) __('work_wages.pieces', [], $locale)), 'paisa' => 0];
            $rows[$key]['count'] += (float) $l->qty;
            $rows[$key]['paisa'] += $l->amount_paisa;
        }

        uasort($rows, fn (array $a, array $b) => $a['sort'] <=> $b['sort']);

        return array_values(array_map(fn (array $r) => ['what' => $r['what'], 'n' => $r['n'] ?? trim(Display::quantity(round($r['count'], 3)).' '.$r['unit']), 'paisa' => $r['paisa']], $rows));
    }

    public static function text(WorkWageRun $run, string $shop): string
    {
        $sums = WageBook::around($run);
        $lines = [$shop, __('work_wages.slip.text_head', ['name' => $run->party->name, 'days' => $run->days()])];

        foreach (self::rows($run) as $r) {
            // Paid by the day, the pieces are told without a sum of their own.
            $lines[] = $r['what'].($r['n'] !== '' ? ' '.$r['n'] : '').($r['n'] !== '' && $r['paisa'] === 0 ? '' : ' = '.Money::signed($r['paisa']));
        }

        $lines[] = __('work_wages.slip.total').': '.Money::show($run->total_paisa);
        $sums['before'] === 0 || $lines[] = __('work_wages.slip.'.($sums['before'] > 0 ? 'before' : 'ahead')).': '.Money::show(abs($sums['before']));
        $lines[] = __('work_wages.slip.paid').': '.Money::show($sums['paid']);
        $lines[] = __('work_wages.slip.'.($sums['left'] < 0 ? 'left_ahead' : 'left')).': '.Money::show(abs($sums['left']));

        return implode("\n", $lines);
    }
}
