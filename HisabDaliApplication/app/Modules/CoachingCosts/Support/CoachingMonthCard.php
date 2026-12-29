<?php

namespace App\Modules\CoachingCosts\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\Ledger\Support\Money;
use App\Modules\Reports\Support\CardProvider;
use App\Modules\Reports\Support\ReportPeriod;

/** M74.05 First page of a coaching centre: what came in this month, what it cost and what is left; without the pay of teachers for who may not see it, and then not what is left. It only reads. Added by hand (batch 44). */
final class CoachingMonthCard implements CardProvider
{
    public function card(Business $b, User $u, ReportPeriod $p, bool $money): array
    {
        $pay = BatchProfit::maySeePay();
        $now = BatchProfit::now($b, $pay);

        return ['empty' => array_filter($now) === [], 'rows' => array_map(fn (string $k) => ['label' => __('coaching_profit.card.'.($k === 'out' && ! $pay ? 'out_no_pay' : $k)), 'amount' => $money ? Money::signed($now[$k]) : ''], $pay ? ['in', 'out', 'left'] : ['in', 'out'])];
    }
}
