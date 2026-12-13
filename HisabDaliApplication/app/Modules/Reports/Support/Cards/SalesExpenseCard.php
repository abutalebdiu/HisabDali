<?php

namespace App\Modules\Reports\Support\Cards;

use App\Models\Business;
use App\Models\User;
use App\Models\Voucher;
use App\Modules\ProfitLoss\Support\ProfitFormat;
use App\Modules\Reports\Support\CardProvider;
use App\Modules\Reports\Support\ModuleSwitch;
use App\Modules\Reports\Support\ReportAccess;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportSettings;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Support\Display;

/**
 * M23.03 Card "বিক্রি ও খরচ" for the chosen period: the count and total of
 * posted sale vouchers and of posted expense vouchers, the same sums as the
 * totals strip of the voucher list (M13.12: posted only; a reversed voucher
 * is shown there but not counted). Each figure needs the view key of its
 * voucher type (vouchers.view_keys); sales also need core.sales on.
 * Without the money key only the counts are shown (data entry). Added by hand.
 */
final class SalesExpenseCard implements CardProvider
{
    public function card(Business $b, User $u, ReportPeriod $p, bool $money): array
    {
        $parts = [];

        if (ModuleSwitch::on($b, 'core.sales')) {
            $parts['sales'] = (array) ReportSettings::get('dashboard.sales_types');
        }
        $parts['expense'] = (array) ReportSettings::get('dashboard.expense_types');

        $figures = [];

        foreach ($parts as $word => $types) {
            $types = array_values(array_filter($types, fn (string $t) => ReportAccess::holds($b, $u, VoucherAccess::viewKey($t))));

            if ($types === []) {
                continue;
            }

            $sums = Voucher::query()->withoutGlobalScope('business')
                ->where('business_id', $b->getKey())
                ->whereIn('voucher_type', $types)
                ->where('status', Voucher::POSTED)
                ->whereBetween('voucher_date', [$p->from->toDateString(), $p->to->toDateString()])
                ->selectRaw('COUNT(*) AS n, COALESCE(SUM(total_paisa), 0) AS total')
                ->first();

            $count = Display::number((int) $sums->n);
            $figures[] = [
                'label' => __('reports.cards.'.$word),
                'value' => $money ? ProfitFormat::money((int) $sums->total) : __('reports.cards.count', ['n' => $count]),
                'sub' => $money ? __('reports.cards.count', ['n' => $count]) : null,
                'tone' => null,
            ];
        }

        return ['figures' => $figures, 'empty' => $figures === []];
    }
}
