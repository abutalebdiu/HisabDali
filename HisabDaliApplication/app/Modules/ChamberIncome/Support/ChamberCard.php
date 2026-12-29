<?php

namespace App\Modules\ChamberIncome\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\Ledger\Support\Money;
use App\Modules\Reports\Support\CardProvider;
use App\Modules\Reports\Support\ReportPeriod;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** M76 First page of a chamber: serials of today (given, waiting, seen), and for who sees fees what was taken today and this month. Numbers only. Added by hand (batch 44). */
final class ChamberCard implements CardProvider
{
    public function card(Business $b, User $u, ReportPeriod $p, bool $money): array
    {
        $n = DB::table('chamber_serials')->where('business_id', $b->getKey())->where('day', CarbonImmutable::now('Asia/Dhaka')->toDateString())->where('state', '!=', 'cancelled')
            ->selectRaw("count(*) as given, coalesce(sum(case when state = 'waiting' then 1 else 0 end), 0) as waiting, coalesce(sum(case when state = 'done' then 1 else 0 end), 0) as done")->first();
        $sums = $money ? IncomeBook::now($b) : [];
        $row = fn (string $k, string $v) => ['label' => __('chamber_income.card.'.$k), 'amount' => $v];

        return ['empty' => (int) $n->given === 0 && array_filter($sums) === [], 'rows' => [...array_map(fn (string $k) => $row($k, Display::number($n->{$k})), ['given', 'waiting', 'done']), ...array_map(fn (string $k) => $row($k, Money::show($sums[$k])), array_keys($sums))]];
    }
}
