<?php

namespace App\Modules\PoultryDaily\Support\Cards;

use App\Models\Business;
use App\Models\User;
use App\Modules\PoultryDaily\Support\FlockDays;
use App\Modules\PoultryFlocks\Support\Flocks;
use App\Modules\PoultryFlocks\Support\PoultrySettings;
use App\Modules\Reports\Support\CardProvider;
use App\Modules\Reports\Support\ReportPeriod;
use App\Support\Display;

/** M57.02 Dashboard card "আজকের খামার": birds, deaths of today and flocks without a line of today. No money. Reads only. Added by hand (batch 35). */
final class FarmTodayCard implements CardProvider
{
    public function card(Business $b, User $u, ReportPeriod $p, bool $money): array
    {
        $flocks = Flocks::running($b);
        $today = PoultrySettings::today();
        $days = array_map(fn (array $d) => $d[$today] ?? null, FlockDays::many($flocks, $today, $today));
        $alive = $dead = $open = 0;

        foreach ($days as $d) {
            $alive += $d['alive'] ?? 0;
            $dead += $d['dead'] ?? 0;
            $open += ($d['written'] ?? false) ? 0 : 1;
        }

        return ['empty' => $flocks->isEmpty(), 'figures' => [
            ['label' => __('poultry_daily.card.alive'), 'value' => Display::number($alive), 'sub' => __('poultry_daily.card.flocks', ['n' => Display::number($flocks->count())])],
            ['label' => __('poultry_daily.card.dead'), 'value' => Display::number($dead), 'tone' => $dead > 0 ? 'bad' : 'good'],
            ['label' => __('poultry_daily.card.open'), 'value' => Display::number($open), 'tone' => $open > 0 ? 'bad' : 'good'],
        ]];
    }
}
