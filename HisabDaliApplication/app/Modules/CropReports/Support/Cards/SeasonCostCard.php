<?php

namespace App\Modules\CropReports\Support\Cards;

use App\Models\Business;
use App\Models\Operation;
use App\Models\User;
use App\Modules\Assets\Support\AreaUnits;
use App\Modules\CropCycles\Support\CropSeasons;
use App\Modules\CropReports\Support\CropResults;
use App\Modules\ProfitLoss\Support\ProfitFormat;
use App\Modules\Reports\Support\CardProvider;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Stock\Support\Costing;
use App\Support\Display;
use Carbon\CarbonImmutable;

/**
 * Farm dashboard card "এই মৌসুম": the crop cycles of the season that holds
 * today (its own season_key and crop_year, BR-M06.01-02), the area under
 * them and, for users who may see money, their production cost so far
 * (Costing::cycleCost, FR-M13.07-05) and harvested quantity. Declared in
 * ../../reports.php (agri.harvest.season_cost). Added by hand; reads only.
 */
final class SeasonCostCard implements CardProvider
{
    public function card(Business $b, User $u, ReportPeriod $p, bool $money): array
    {
        $today = CarbonImmutable::now('Asia/Dhaka')->toDateString();
        $season = CropSeasons::suggest($today);
        $year = CropSeasons::cropYear($season, $today);

        $cycles = Operation::withoutGlobalScope('business')->where('business_id', $b->getKey())
            ->where('operation_type', Operation::CROP_CYCLE)->where('season_key', $season)->where('crop_year', $year)
            ->whereNotIn('status', ['abandoned', 'cancelled'])->get(['id', 'area_dec']);

        $figures = [
            ['label' => __('crop_reports.cards.season', ['season' => CropSeasons::label($season).' '.CropSeasons::yearLabel($year)]), 'value' => Display::number($cycles->count()).' '.__('crop_reports.cards.cycles'), 'tone' => null],
            ['label' => __('crop_reports.cards.area'), 'value' => AreaUnits::show((float) $cycles->sum(fn ($c) => (float) $c->area_dec), $b), 'tone' => null],
        ];

        $h = 0;
        foreach ($cycles as $cycle) {
            $h += Costing::harvested((string) $cycle->id);
        }
        $figures[] = ['label' => __('crop_reports.cards.harvested'), 'value' => \App\Modules\CropReports\Support\CropResultsTable::qty($h, CropResults::units($b)), 'tone' => null];

        if ($money) {
            $cost = 0;
            foreach ($cycles as $cycle) {
                $cost += Costing::cycleCost($b, (string) $cycle->id);
            }
            $figures[] = ['label' => __('crop_reports.cards.cost'), 'value' => ProfitFormat::money($cost), 'tone' => null];
        }

        return ['figures' => $figures, 'empty' => $cycles->isEmpty()];
    }
}
