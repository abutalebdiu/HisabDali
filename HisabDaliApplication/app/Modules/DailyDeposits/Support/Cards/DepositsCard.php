<?php

namespace App\Modules\DailyDeposits\Support\Cards;

use App\Models\Business;
use App\Models\User;
use App\Modules\DailyDeposits\Support\DailySettings;
use App\Modules\DailyDeposits\Support\DriverMoney;
use App\Modules\Ledger\Support\Money;
use App\Modules\Reports\Support\CardProvider;
use App\Modules\Reports\Support\ReportPeriod;
use App\Support\Display;

/** M38.02 Dashboard card "দৈনিক জমা": what came in today, what is missing and from how many. Reads only. Added by hand (batch 21). */
final class DepositsCard implements CardProvider
{
    public function card(Business $b, User $u, ReportPeriod $p, bool $money): array
    {
        $d = DriverMoney::ofDay((string) $b->getKey(), DailySettings::today());
        $figures = [['label' => __('daily_deposits.card.waiting'), 'value' => Display::number($d['waiting']), 'tone' => $d['waiting'] > 0 ? 'bad' : 'good', 'sub' => __('daily_deposits.card.of', ['count' => Display::number($d['drivers'])])]];

        if ($money) {
            array_unshift($figures, ['label' => __('daily_deposits.card.in'), 'value' => Money::show($d['in']), 'tone' => 'good'], ['label' => __('daily_deposits.card.left'), 'value' => Money::show($d['left']), 'tone' => $d['left'] > 0 ? 'bad' : null]);
        }

        return ['figures' => $figures, 'empty' => $d['drivers'] === 0 && $d['in'] === 0];
    }
}
