<?php

namespace App\Modules\DiagIncome\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\DiagBills\Support\Bills;
use App\Modules\Ledger\Support\Money;
use App\Modules\Reports\Support\CardProvider;
use App\Modules\Reports\Support\ReportPeriod;
use App\Support\Display;
use Carbon\CarbonImmutable;

/** M77 First page of a centre: bills of today, bills whose papers are not ready, what was taken today and what is owed. Numbers only. Added by hand (batch 45). */
final class DiagCard implements CardProvider
{
    public function card(Business $b, User $u, ReportPeriod $p, bool $money): array
    {
        $today = CarbonImmutable::now('Asia/Dhaka')->toDateString();
        $row = fn (string $k, string $v) => ['label' => __('diag_income.card.'.$k), 'amount' => $v];
        $counts = ['bills' => Bills::query($b)->open()->where('day', $today)->count(), 'waiting' => Bills::query($b)->open()->whereHas('live', fn ($q) => $q->whereNull('ready_at'))->count()];
        $sums = $money ? ['taken' => IncomeBook::takenOn($b, $today), 'owed' => Bills::owedTotal($b)['paisa']] : [];

        return ['empty' => array_filter($counts + $sums) === [], 'rows' => [...array_map(fn (string $k) => $row($k, Display::number($counts[$k])), array_keys($counts)), ...array_map(fn (string $k) => $row($k, Money::signed($sums[$k])), array_keys($sums))]];
    }
}
