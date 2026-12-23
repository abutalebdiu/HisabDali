<?php

namespace App\Modules\Trips\Support\Cards;

use App\Models\Business;
use App\Models\User;
use App\Modules\Ledger\Support\Money;
use App\Modules\Reports\Support\CardProvider;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Trips\Models\Trip;
use App\Modules\Trips\Support\TripDues;
use App\Modules\Trips\Support\TripMoney;
use App\Modules\Trips\Support\TripSettings;
use App\Support\Display;

/** M39.04 Dashboard card "ট্রিপ": how many are on the road, the profit of the trips of this month, and what customers owe for trips. Reads only. Added by hand (batch 24). */
final class TripsCard implements CardProvider
{
    public function card(Business $b, User $u, ReportPeriod $p, bool $money): array
    {
        $id = (string) $b->getKey();
        $road = Trip::query()->withoutGlobalScope('business')->where('business_id', $id)->where('state', Trip::ACTIVE)->count();
        $month = Trip::query()->withoutGlobalScope('business')->where('business_id', $id)->where('state', '!=', Trip::CANCELLED)->where('from_on', '>=', substr(TripSettings::today(), 0, 8).'01')->where('from_on', '<=', TripSettings::today())->pluck('operation_id')->map(fn ($v) => (string) $v)->all();
        $owed = array_sum(array_column(TripDues::customers($id), 'owed'));
        $figures = [['label' => __('trips.card.road'), 'value' => Display::number($road)]];

        if ($money) {
            $profit = array_sum(array_column(TripMoney::ofMany($id, $month), 'profit'));
            $figures[] = ['label' => __('trips.card.profit'), 'value' => Money::signed($profit), 'tone' => $profit < 0 ? 'bad' : 'good', 'sub' => __('trips.card.of', ['count' => Display::number(count($month))])];
            $figures[] = ['label' => __('trips.card.owed'), 'value' => Money::show($owed), 'tone' => $owed > 0 ? 'bad' : null];
        }

        return ['figures' => $figures, 'empty' => $road === 0 && $month === [] && $owed === 0];
    }
}
