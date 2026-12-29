<?php

namespace App\Modules\HotelBills\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\HotelStays\Models\HotelStay;
use App\Modules\HotelStays\Support\Availability;
use App\Modules\HotelStays\Support\DayBoard;
use App\Modules\Reports\Support\CardProvider;
use App\Modules\Reports\Support\ReportPeriod;
use App\Support\Display;

/** M69 Dashboard card "in the hotel today": who comes, who leaves, how many rooms are taken tonight. Numbers only, no names and no money. Reads only. Added by hand (batch 41). */
final class HotelTodayCard implements CardProvider
{
    public function card(Business $b, User $u, ReportPeriod $p, bool $money): array
    {
        $today = HotelStay::today();
        $night = Availability::day($b, $today);
        $counts = DayBoard::counts($b, $today);
        $late = fn (int $n) => $n > 0 ? __('hotel_bills.home.late', ['n' => Display::number($n)]) : null;

        return ['empty' => $night['rooms'] === 0, 'figures' => [
            ['label' => __('hotel_bills.home.arrive'), 'value' => Display::number($counts['come']), 'sub' => $late($counts['late']), 'tone' => $counts['late'] > 0 ? 'bad' : null],
            ['label' => __('hotel_bills.home.leave'), 'value' => Display::number($counts['leave']), 'sub' => $late($counts['over']), 'tone' => $counts['over'] > 0 ? 'bad' : null],
            ['label' => __('hotel_bills.home.full'), 'value' => __('hotel_bills.home.of', ['n' => Display::number($night['sold']), 'total' => Display::number($night['rooms'])]),
                'sub' => __('hotel_bills.home.free', ['n' => Display::number($night['free'])]).($night['shut'] > 0 ? ' · '.__('hotel_bills.home.shut', ['n' => Display::number($night['shut'])]) : '')],
        ]];
    }
}
