<?php

namespace App\Modules\PriceChanges\Support;

use App\Modules\Ledger\Support\Money;
use App\Modules\Stock\Support\Num;

/** M64.04 "The same taka or percent on all of them": fills the new prices of the form; nothing is saved. Added by hand (batch 39). */
final class Fill
{
    /**
     * @param  array<string, array<string, mixed>>  $lines  as typed, by item id
     * @param  array<string, array<string, mixed>>  $rows  ChangeGoods::of()
     * @param  array{fill_by: string, fill_way: string, fill_dir: string, fill_what: string}  $f
     * @return array<string, array<string, mixed>>
     */
    public static function lines(array $lines, array $rows, array $f, bool $costs): array
    {
        $what = $f['fill_what'] === 'both' ? ['buy', 'sell'] : [$f['fill_what']];

        foreach ($lines as $id => $l) {
            $row = $rows[$id] ?? null;

            if ($row === null) {
                continue;
            }

            $old = ['buy' => $costs && filled($l['old_buy'] ?? null) ? Money::toPaisa((string) $l['old_buy']) : null, 'sell' => $row['old_sell']];

            foreach ($what as $of) {
                if (($of === 'buy' && ! $costs) || $old[$of] === null || $old[$of] <= 0) {
                    continue;
                }

                $by = Num::parse((string) $f['fill_by'], 2) * ($f['fill_dir'] === 'down' ? -1 : 1);
                $new = $f['fill_way'] === 'percent' ? Num::mulDiv($old[$of], 10000 + $by, 10000) : $old[$of] + $by;
                $lines[$id]['new_'.$of] = $new > 0 ? self::box($new) : '';
            }
        }

        return $lines;
    }

    /** A price as it stands in a box: "92500", "543.25", in the digits of the page. */
    public static function box(?int $paisa): string
    {
        return $paisa === null ? '' : \App\Support\Display::digits(preg_replace('/\.00$/', '', Num::taka($paisa)));
    }
}
