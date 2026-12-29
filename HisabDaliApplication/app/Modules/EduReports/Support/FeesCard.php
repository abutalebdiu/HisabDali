<?php

namespace App\Modules\EduReports\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\Ledger\Support\Money;
use App\Modules\Reports\Support\CardProvider;
use App\Modules\Reports\Support\ReportPeriod;

/** M73.06 First page: fees taken this month, owed and late, for one house. It only reads. Added by hand (batch 43). */
abstract class FeesCard implements CardProvider
{
    protected const HOUSE = '';

    public function card(Business $b, User $u, ReportPeriod $p, bool $money): array
    {
        $now = FeeReport::now($b, static::HOUSE);

        return ['empty' => array_filter($now) === [], 'rows' => array_map(fn (string $k) => ['label' => __('edu_reports.card.'.$k), 'amount' => $money ? Money::show($now[$k]) : ''], ['taken', 'owed', 'late'])];
    }
}
