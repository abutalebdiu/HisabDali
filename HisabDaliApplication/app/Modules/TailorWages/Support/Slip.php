<?php

namespace App\Modules\TailorWages\Support;

use App\Modules\Ledger\Support\Money;
use App\Modules\TailorWages\Models\TailorWageLine;
use App\Modules\TailorWages\Models\TailorWageRun;
use App\Support\Display;

/** M62.04 The slip of a reckoning: pieces by garment, sum, given, left; no name of a customer. On paper, and as words to copy into a message; nothing is sent by the software. Added by hand (batch 38). */
final class Slip
{
    /** @return list<array{what: string, n: int, paisa: int}> pieces by garment, part and rate, then what was more or less by hand */
    public static function rows(TailorWageRun $run, ?string $locale = null): array
    {
        $rows = [];

        foreach ($run->lines as $l) {
            if ($l->kind === TailorWageLine::HAND) {
                $rows[] = ['what' => (string) $l->words, 'n' => 0, 'paisa' => $l->amount_paisa];

                continue;
            }

            $what = ($l->garment?->label($locale) ?? (string) __('tailor_wages.gone', [], $locale)).($l->part === 'whole' ? '' : ' ('.__('tailor_wage_rates.options.part.'.$l->part, [], $locale).')').($l->urgent ? ' · '.__('tailor_orders.urgent', [], $locale) : '');
            $key = $what.'|'.$l->amount_paisa;
            $rows[$key] = ['what' => $what, 'n' => ($rows[$key]['n'] ?? 0) + 1, 'paisa' => ($rows[$key]['paisa'] ?? 0) + $l->amount_paisa];
        }

        return array_values($rows);
    }

    public static function text(TailorWageRun $run, string $shop): string
    {
        $sums = WageBook::around($run);
        $lines = [$shop, __('tailor_wages.slip.text_head', ['name' => $run->party->name, 'days' => $run->days()])];

        foreach (self::rows($run) as $r) {
            $lines[] = $r['what'].($r['n'] > 0 ? ' × '.Display::number($r['n']) : '').' = '.Money::show($r['paisa']);
        }

        $lines[] = __('tailor_wages.slip.total').': '.Money::show($run->total_paisa);
        $sums['before'] === 0 || $lines[] = __('tailor_wages.slip.'.($sums['before'] > 0 ? 'before' : 'ahead')).': '.Money::show(abs($sums['before']));
        $lines[] = __('tailor_wages.slip.paid').': '.Money::show($sums['paid']);
        $lines[] = __('tailor_wages.slip.'.($sums['left'] < 0 ? 'left_ahead' : 'left')).': '.Money::show(abs($sums['left']));

        return implode("\n", $lines);
    }
}
