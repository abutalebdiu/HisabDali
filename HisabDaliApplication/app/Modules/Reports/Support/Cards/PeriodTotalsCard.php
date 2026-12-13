<?php

namespace App\Modules\Reports\Support\Cards;

use App\Models\Business;
use App\Models\User;
use App\Modules\ProfitLoss\Support\ProfitFormat;
use App\Modules\ProfitLoss\Support\ProfitService;
use App\Modules\Reports\Support\CardProvider;
use App\Modules\Reports\Support\ReportPeriod;
use App\Support\Display;

/**
 * M23.03 Card "আয়, খরচ, লাভ" (FR-M23.03-04, BR-M23.03-01): income, expense
 * and profit of the whole business for the chosen period, straight from
 * ProfitService::totals (M13.06, RPT-01 totals). A loss reads "ক্ষতি" in red.
 * Late entries in the period give MSG-M13.06-17 as the note. Added by hand.
 */
final class PeriodTotalsCard implements CardProvider
{
    public function card(Business $b, User $u, ReportPeriod $p, bool $money): array
    {
        $id = (string) $b->getKey();
        $from = $p->from->toDateString();
        $to = $p->to->toDateString();
        [$t, $late] = ProfitService::snapshot(fn () => [ProfitService::totals($id, $from, $to), ProfitService::lateEntries($id, $from, $to)]);

        $income = (int) $t['income'];
        $expense = (int) $t['expense'];
        $profit = (int) $t['profit'];

        if (! $money) {
            return ['figures' => [], 'empty' => true];
        }

        return [
            'figures' => [
                ['label' => __('reports.cards.income'), 'value' => ProfitFormat::money($income), 'tone' => null],
                ['label' => __('reports.cards.expense'), 'value' => ProfitFormat::money($expense), 'tone' => null],
                ['label' => $profit < 0 ? __('reports.cards.loss') : __('reports.cards.profit'), 'value' => ProfitFormat::money(abs($profit)), 'tone' => $profit < 0 ? 'bad' : 'good'],
            ],
            'empty' => false,
            'note' => $late > 0 ? __('reports.cards.late_entries', ['count' => Display::number($late)]) : null,
        ];
    }
}
