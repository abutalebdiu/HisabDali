<?php

namespace App\Modules\RestDays\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\Items\Models\Item;
use App\Modules\Ledger\Support\Money;
use App\Modules\Reports\Support\CardProvider;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\RestOrders\Models\RestOrder;
use App\Modules\RestOrders\Support\Orders;
use App\Modules\RestTables\Support\Tables;
use App\Support\Display;
use Carbon\CarbonImmutable;

/** M82 First page of a restaurant: sold and taken today, tables with guests, raw material that runs out. Numbers only. Added by hand (batch 46). */
final class RestCard implements CardProvider
{
    public function card(Business $b, User $u, ReportPeriod $p, bool $money): array
    {
        $row = fn (string $k, string $v) => ['label' => __('rest_days.card.'.$k), 'amount' => $v];
        $sums = $money ? DayBook::short($b, CarbonImmutable::now('Asia/Dhaka')->toDateString()) : [];
        $busy = Orders::query($b)->open()->where('kind', RestOrder::TABLE)->distinct()->count('table_id');
        $all = Tables::query($b)->active()->count();
        $low = Item::query()->withoutGlobalScope('business')->where('items.business_id', $b->getKey())->where('status', Item::ACTIVE)->where('track_stock', true)->whereNotNull('low_stock_qty')->whereRaw(Item::onHandSql().' <= items.low_stock_qty')->count();

        return ['empty' => $all === 0 && array_filter($sums) === [] && $low === 0, 'rows' => [
            ...array_map(fn (string $k) => $row($k, Money::signed($sums[$k])), array_keys($sums)),
            $row('busy', __('rest_days.card.busy_of', ['n' => Display::number($busy), 'of' => Display::number($all)])), $row('low', __('rest_days.card.low_n', ['n' => Display::number($low)])),
        ]];
    }
}
