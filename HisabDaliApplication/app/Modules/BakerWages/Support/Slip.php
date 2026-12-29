<?php

namespace App\Modules\BakerWages\Support;

use App\Modules\BakerWages\Models\BakerWageLine;
use App\Modules\BakerWages\Models\BakerWageRun;
use App\Modules\Ledger\Support\Money;
use App\Support\Display;

/** M67.05 The slip of a reckoning: what he made by good, his days, more and less, sum, given, left. On paper, and as words to copy into a message; nothing is sent by the software. Added by hand (batch 40). */
final class Slip
{
    /** @return list<array{what: string, n: string, paisa: int}> batches by good, days, then what was more or less by hand; n is empty for the last */
    public static function rows(BakerWageRun $run, ?string $locale = null): array
    {
        $rows = [];

        foreach ($run->lines as $l) {
            if ($l->kind === BakerWageLine::HAND) {
                $rows[] = ['what' => (string) $l->words, 'n' => '', 'paisa' => $l->amount_paisa];

                continue;
            }

            $key = $l->kind.$l->item_id;
            $rows[$key] ??= ['what' => $l->kind === BakerWageLine::DAY ? (string) __('baker_wages.slip.days_worked', [], $locale) : ($l->item?->name ?? (string) __('baker_wages.gone', [], $locale)), 'sort' => $l->kind, 'count' => 0, 'unit' => $l->item?->unitSymbol() ?? '', 'paisa' => 0];
            // His part of a batch that several made.
            $rows[$key]['count'] += $l->kind === BakerWageLine::DAY ? 1 : (float) $l->qty * $l->share / max(1, $l->shares);
            $rows[$key]['paisa'] += $l->amount_paisa;
        }

        uasort($rows, fn (array $a, array $b) => ($a['sort'] ?? 'z') <=> ($b['sort'] ?? 'z'));

        return array_values(array_map(fn (array $r) => ['what' => $r['what'], 'n' => $r['n'] ?? trim(Display::quantity(round($r['count'], 3)).' '.$r['unit']), 'paisa' => $r['paisa']], $rows));
    }

    public static function text(BakerWageRun $run, string $shop): string
    {
        $sums = WageBook::around($run);
        $lines = [$shop, __('baker_wages.slip.text_head', ['name' => $run->party->name, 'days' => $run->days()])];

        foreach (self::rows($run) as $r) {
            // Paid by the day, what he made is told without a sum of its own.
            $lines[] = $r['what'].($r['n'] !== '' ? ' '.$r['n'] : '').($r['n'] !== '' && $r['paisa'] === 0 ? '' : ' = '.Money::signed($r['paisa']));
        }

        $lines[] = __('baker_wages.slip.total').': '.Money::show($run->total_paisa);
        $sums['before'] === 0 || $lines[] = __('baker_wages.slip.'.($sums['before'] > 0 ? 'before' : 'ahead')).': '.Money::show(abs($sums['before']));
        $lines[] = __('baker_wages.slip.paid').': '.Money::show($sums['paid']);
        $lines[] = __('baker_wages.slip.'.($sums['left'] < 0 ? 'left_ahead' : 'left')).': '.Money::show(abs($sums['left']));

        return implode("\n", $lines);
    }
}
