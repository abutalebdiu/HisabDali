<?php

namespace App\Modules\GarageReports\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\GarageBills\Support\BillList;
use App\Modules\Ledger\Support\Money;
use App\Modules\Reports\Support\CardProvider;
use App\Modules\Reports\Support\ReportPeriod;
use App\Support\Display;
use Carbon\CarbonImmutable;

/** M84 First page of a garage: vehicles here now, ready and waiting, late, and for who may see money what was taken today and what is owed on bills. No name in it. Added by hand (batch 47). */
final class GarageCard implements CardProvider
{
    public function card(Business $b, User $u, ReportPeriod $p, bool $money): array
    {
        $today = CarbonImmutable::now('Asia/Dhaka')->toDateString();
        $n = GarageBook::now($b, $today);
        $sums = $money ? ['taken' => GarageBook::taken($b, $today), 'owed' => (int) BillList::owed($b)->sum('money.due')] : [];
        $row = fn (string $k, string $v, bool $bad = false) => ['label' => __('garage_bills.home.tiles.'.$k), 'amount' => $v] + ($bad ? ['tone' => 'bad'] : []);

        return ['empty' => array_filter([...$n, ...$sums]) === [], 'rows' => [
            $row('here', Display::number($n['here'])), $row('ready', Display::number($n['ready'])), $row('late', Display::number($n['late']), $n['late'] > 0), ...array_map(fn (string $k) => $row($k, Money::signed($sums[$k])), array_keys($sums)),
        ]];
    }
}
