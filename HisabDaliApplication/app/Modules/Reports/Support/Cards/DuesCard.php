<?php

namespace App\Modules\Reports\Support\Cards;

use App\Models\Business;
use App\Models\User;
use App\Modules\ProfitLoss\Support\ProfitFormat;
use App\Modules\Receivables\Support\DuesBook;
use App\Modules\Reports\Support\CardProvider;
use App\Modules\Reports\Support\ReportPeriod;
use App\Support\Display;

/**
 * M23.03 Card "পাবো ও দেবো" (FR-M23.03-06): totals.receive and totals.pay of
 * the dues list (DuesBook::filter, M13.04, RPT-04) for today and all
 * groups, with the party counts (a party in two groups counts once). When
 * the "more than 90 days" bucket of পাবো is above zero the note shows
 * MSG-M23.03-11. Each row opens the dues list on its side. Added by hand.
 */
final class DuesCard implements CardProvider
{
    public function card(Business $b, User $u, ReportPeriod $p, bool $money): array
    {
        $today = now('Asia/Dhaka')->toDateString();
        $totals = DuesBook::filter(DuesBook::rows((string) $b->getKey(), $today), ['group' => 'all'])['totals'];
        $rows = [];

        foreach ([DuesBook::RECEIVE => 'receive', DuesBook::PAY => 'pay'] as $side => $word) {
            $t = $totals[$side];
            $rows[] = [
                'label' => __('reports.cards.parties', ['side' => __('reports.cards.'.$word), 'n' => Display::number((int) $t['parties'])]),
                'amount' => $money ? ProfitFormat::money((int) $t['amount']) : null,
                'url' => route('panel.dues.index', ['side' => $side]),
            ];
        }

        $old = (int) ($totals[DuesBook::RECEIVE]['buckets']['91_plus'] ?? 0);

        return [
            'rows' => $rows,
            'empty' => false,
            'note' => $money && $old > 0 ? __('reports.cards.old_dues', ['amount' => ProfitFormat::money($old)]) : null,
        ];
    }
}
