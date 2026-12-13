<?php

namespace App\Modules\ProfitLoss\Support;

use App\Modules\Stock\Support\Num;
use App\Support\Display;

/** Money with its sign for the report (Display::money drops the sign): −৳৬,৫০০.০০. Added by hand. */
final class ProfitFormat
{
    public static function money(int $paisa): string
    {
        return ($paisa < 0 ? '−' : '').Display::money(Num::taka(abs($paisa)));
    }
}
