<?php

namespace App\Modules\VetReports\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\Ledger\Support\Money;
use App\Modules\Reports\Support\CardProvider;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\VetVaccines\Support\Vaccines;
use App\Support\Display;
use Illuminate\Support\Facades\DB;

/** M78 First page of a vet clinic: visits of today, vaccines of these seven days, and for who sees the money what was taken today and what owners owe. Numbers only. Added by hand (batch 45). */
final class VetCard implements CardProvider
{
    public function card(Business $b, User $u, ReportPeriod $p, bool $money): array
    {
        $today = ClinicBook::today();
        $visits = DB::table('vet_visits')->where('business_id', $b->getKey())->where('day', $today)->whereIn('state', ['booked', 'here', 'done'])->count();
        $n = ['visits' => $visits, 'vaccines' => Vaccines::counts($b, $today)['week']];
        $sums = $money ? ['taken' => (int) (ClinicBook::total(ClinicBook::days($b, $today, $today))['taken']), 'owed' => self::owed($b)] : [];
        $row = fn (string $k, string $v) => ['label' => __('vet_report.card.'.$k), 'amount' => $v];

        return ['empty' => array_filter([...$n, ...$sums]) === [], 'rows' => [...array_map(fn (string $k) => $row($k, Display::number($n[$k])), array_keys($n)), ...array_map(fn (string $k) => $row($k, Money::signed($sums[$k])), array_keys($sums))]];
    }

    /** What owners owe by the books (1100). */
    private static function owed(Business $b): int
    {
        return (int) DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $b->getKey())->where('a.code', '1100')->selectRaw('coalesce(sum(l.debit - l.credit), 0) as n')->value('n');
    }
}
