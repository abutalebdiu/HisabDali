<?php

namespace App\Modules\ChargingGarage\Support;

use App\Modules\ChargingGarage\Models\ChargingBill;
use App\Modules\ChargingGarage\Models\ChargingLog;
use App\Modules\Ledger\Support\Money;
use App\Modules\Stock\Support\Num;
use App\Support\Display;

/** M40.04 How units, sums and what was paid read on the pages. Added by hand (batch 26). */
final class Words
{
    /** "১২.৫ ইউনিট" */
    public static function units(float|string $units): string
    {
        return __('charging.units', ['count' => Display::quantity($units)]);
    }

    /** The same from thousandths. */
    public static function milli(int $milli): string
    {
        return self::units(Num::format($milli, Num::QTY));
    }

    /** "700", or "700.50", for a box. */
    public static function short(?int $paisa): ?string
    {
        return $paisa === null ? null : ($paisa % 100 === 0 ? (string) intdiv($paisa, 100) : Money::toTaka($paisa));
    }

    /** "টাকা পেয়েছি", "বাকি", or how much of it. */
    public static function paid(ChargingLog|ChargingBill $row): string
    {
        return match (true) {
            $row->amount_paisa === 0 => '',
            $row->duePaisa() === 0 => __('charging.paid.now'),
            $row->paidPaisa() === 0 => __('charging.paid.credit'),
            default => __('charging.paid.part', ['paid' => Money::show($row->paidPaisa()), 'due' => Money::show($row->duePaisa())]),
        };
    }

    /** "রাত ৮:১৫ থেকে" in 24 hours, as typed. */
    public static function hours(ChargingLog $log): string
    {
        return match (true) {
            $log->time_in !== null && $log->time_out !== null => __('charging.hours.both', ['in' => Display::digits($log->time_in), 'out' => Display::digits($log->time_out)]),
            $log->time_in !== null => __('charging.hours.in', ['in' => Display::digits($log->time_in)]),
            $log->time_out !== null => __('charging.hours.out', ['out' => Display::digits($log->time_out)]),
            default => '',
        };
    }
}
