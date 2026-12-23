<?php

namespace App\Modules\DriverLedger\Support;

use App\Support\Display;

/** M38.06 Words that the page, the paper and the file say alike. Added by hand (batch 24). */
final class DriverLedgerWords
{
    /** "৭ দিন পর্যন্ত", "৮–৩০ দিন", "৩১–৯০ দিন", "৯০ দিনের বেশি". @return list<string> */
    public static function ages(): array
    {
        [$a, $b, $c] = (array) LedgerSettings::get('ages');
        $n = fn (int $v) => Display::number($v);

        return [__('driver_ledger.ages.first', ['to' => $n($a)]), __('driver_ledger.ages.between', ['from' => $n($a + 1), 'to' => $n($b)]), __('driver_ledger.ages.between', ['from' => $n($b + 1), 'to' => $n($c)]), __('driver_ledger.ages.over', ['from' => $n($c)])];
    }

    /** "২৪/২৬ দিন (৯২%)", or nothing when he had no due. @param array{full: int, days: int} $row */
    public static function share(array $row): string
    {
        return $row['days'] === 0 ? '' : __('driver_ledger.share', ['full' => Display::number($row['full']), 'days' => Display::number($row['days']), 'percent' => Display::number(intdiv($row['full'] * 100, $row['days']))]);
    }
}
