<?php

namespace App\Modules\DairyMilk\Support\Cards;

use App\Models\Business;
use App\Models\User;
use App\Modules\DairyCows\Support\Cows;
use App\Modules\DairyMilk\Support\MilkFigures;
use App\Modules\Livestock\Support\LivestockSettings;
use App\Modules\Reports\Support\CardProvider;
use App\Modules\Reports\Support\ReportPeriod;
use App\Support\Display;
use Carbon\CarbonImmutable;

/** M58.02 Milk of today and yesterday on the first page of a dairy farm. Added by hand (batch 35). */
final class MilkTodayCard implements CardProvider
{
    public function card(Business $b, User $u, ReportPeriod $p, bool $money): array
    {
        $today = LivestockSettings::today();
        $yesterday = CarbonImmutable::parse($today)->subDay()->toDateString();
        $sum = ['morning' => null, 'evening' => null, 'yesterday' => null];

        foreach (MilkFigures::days($b, null, $yesterday, $today) as $days) {
            foreach (MilkFigures::TIMES as $t) {
                isset($days[$today][$t]) && $sum[$t] = (float) $sum[$t] + $days[$today][$t];
            }

            ($y = MilkFigures::sum($days[$yesterday] ?? null)) !== null && $sum['yesterday'] = (float) $sum['yesterday'] + $y;
        }

        $cows = Cows::milking($b)->count();
        $show = fn (?float $v) => $v === null ? __('dairy_milk.card.open') : __('dairy_milk.litre', ['n' => Display::quantity($v)]);

        return ['empty' => $cows === 0 && array_filter($sum, fn ($v) => $v !== null) === [], 'figures' => [
            ['label' => __('dairy_milk.time_title.morning'), 'value' => $show($sum['morning']), 'sub' => __('dairy_milk.card.cows', ['n' => Display::number($cows)])],
            ['label' => __('dairy_milk.time_title.evening'), 'value' => $show($sum['evening'])],
            ['label' => __('dairy_milk.curve.yesterday'), 'value' => $sum['yesterday'] === null ? '–' : $show($sum['yesterday'])],
        ]];
    }
}
