<?php

namespace App\Modules\CompanyDues\Support;

use App\Modules\CompanyDues\Models\CompanyTarget;
use App\Modules\Ledger\Support\Money;
use App\Modules\Stock\Support\Num;
use App\Support\Display;

/** M60.03 Targets in words, the same on every page. Added by hand (batch 36). */
final class Words
{
    /** Paisa as money, thousandths as kilos or bags. */
    public static function amount(CompanyTarget $t, int $amount): string
    {
        return $t->measure === 'money' ? Money::show($amount) : (string) __('company_dues.target.amounts.'.$t->measure, ['n' => ($amount < 0 ? '−' : '').Display::quantity(Num::format(abs($amount), Num::QTY))]);
    }

    public static function days(CompanyTarget $t): string
    {
        return (string) __('company_dues.target.from_to', ['from' => Display::date($t->from_on), 'to' => Display::date($t->to_on)]);
    }

    /** "০১-১২-২০২৬ থেকে ৩১-১২-২০২৬: ৫০০ বস্তা" */
    public static function target(CompanyTarget $t): string
    {
        return self::days($t).': '.self::amount($t, $t->target_amount);
    }
}
