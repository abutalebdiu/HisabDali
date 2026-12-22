<?php

namespace App\Modules\CropReports\Support\Cards;

use App\Models\Business;
use App\Models\Operation;
use App\Models\User;
use App\Modules\CropReports\Support\CropReportSettings;
use App\Modules\ProfitLoss\Support\ProfitFormat;
use App\Modules\Reports\Support\CardProvider;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Stock\Support\Costing;

/**
 * Farm dashboard card "চলমান ফসল": the newest running crop cycles (active or
 * harvesting), each with its crop and plot, and its production cost so far
 * when the user may see money. Declared in ../../reports.php
 * (agri.harvest.running_cycles). Added by hand; reads only.
 */
final class RunningCyclesCard implements CardProvider
{
    public function card(Business $b, User $u, ReportPeriod $p, bool $money): array
    {
        $statuses = CropReportSettings::list('running_statuses');
        $query = Operation::withoutGlobalScope('business')->with('crop')
            ->where('business_id', $b->getKey())->where('operation_type', Operation::CROP_CYCLE)->whereIn('status', $statuses);
        $count = (clone $query)->count();
        $rows = [];

        foreach ($query->orderByDesc('starts_on')->orderBy('code')->limit((int) CropReportSettings::get('card_rows'))->get() as $cycle) {
            $sub = mb_trim(($cycle->crop?->label() ?? '').' · '.__('operations.status.'.$cycle->status), ' ·');

            if ($money) {
                $sub .= ' · '.__('crop_reports.cards.cost_so_far', ['amount' => ProfitFormat::money(Costing::cycleCost($b, (string) $cycle->getKey()))]);
            }

            $rows[] = ['title' => $cycle->code.' · '.$cycle->title, 'sub' => $sub, 'url' => route('panel.crop_cycles.show', $cycle->getKey())];
        }

        return [
            'rows' => $rows,
            'empty' => $rows === [],
            'note' => $count > count($rows) ? __('crop_reports.cards.more', ['n' => \App\Support\Display::number($count - count($rows))]) : null,
        ];
    }
}
