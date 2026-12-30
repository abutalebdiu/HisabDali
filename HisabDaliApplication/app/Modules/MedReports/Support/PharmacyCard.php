<?php

namespace App\Modules\MedReports\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\ExpiryWatch\Support\Watch;
use App\Modules\ExpiryWatch\Support\WatchSettings;
use App\Modules\Ledger\Support\Money;
use App\Modules\Reports\Support\CardProvider;
use App\Modules\Reports\Support\ReportPeriod;
use App\Support\Access\Access;
use App\Support\Display;
use Illuminate\Support\Facades\DB;

/** M83 First page of a pharmacy: sold and taken today, batches that are or soon will be out of date, what runs low, what companies are owed. Sums only for who may see them. Added by hand (batch 46). */
final class PharmacyCard implements CardProvider
{
    public function card(Business $b, User $u, ReportPeriod $p, bool $money): array
    {
        $today = MedBook::today();
        $row = fn (string $k, string $v) => ['label' => __('med_report.card.'.$k), 'amount' => $v];
        $rows = $all = [];

        if ($money) {
            $t = MedBook::total(MedBook::days($b, $today, $today));
            $rows = [$row('sold', Money::signed($t['sold'])), $row('taken', Money::signed($t['taken']))];
            $all = [$t['sold'], $t['taken']];
        }

        if (Access::allows('core.inventory.lot.view')) {
            // By the days this shop wants to hear before (medicine), as its notices do.
            $n = ['over' => Watch::tab(Watch::query($b), Watch::OVER, $today)->count(), 'soon' => Watch::tab(Watch::query($b), (string) WatchSettings::of($b)['days']['medicine'], $today)->count()];
            $n['over'] > 0 && $rows[] = $row('over', Display::number($n['over']));
            $rows[] = $row('soon', Display::number($n['soon']));
            array_push($all, ...array_values($n));
        }

        $rows[] = $row('low', Display::number($low = self::low($b)));
        $all[] = $low;

        if ($money && Access::allows('commerce.pharmacy.company.view')) {
            $rows[] = $row('owed', Money::signed($owed = MedBook::companies($b, $today)['owed']));
            $all[] = $owed;
        }

        return ['empty' => array_filter($all) === [], 'rows' => $rows];
    }

    /** Things at or below their level, as the stock keeps it (Lots\Support\LowStock). */
    private static function low(Business $b): int
    {
        return DB::table('items as i')->join('item_costs as c', 'c.item_id', '=', 'i.id')->where('i.business_id', $b->getKey())->where('i.status', 'active')->where('i.track_stock', true)->whereNotNull('i.low_stock_qty')->whereNotNull('c.low_since')->count();
    }
}
