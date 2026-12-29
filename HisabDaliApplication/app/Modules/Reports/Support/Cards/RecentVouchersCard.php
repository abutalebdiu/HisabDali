<?php

namespace App\Modules\Reports\Support\Cards;

use App\Models\Business;
use App\Models\User;
use App\Models\Voucher;
use App\Modules\ProfitLoss\Support\ProfitFormat;
use App\Modules\Reports\Support\CardProvider;
use App\Modules\Reports\Support\ReportAccess;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportSettings;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Modules\Vouchers\Support\VoucherSettings;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Display;

/**
 * M23.03 Card "সাম্প্রতিক লেনদেন": the newest vouchers (M13.12) of the types
 * this member may see (vouchers.view_keys; owner money and money between
 * own businesses only for their keys), newest first, at most
 * dashboard.recent_max. Each row: party or type, number and date, and the
 * total when the money key is held. A reversed voucher says so. Opens the
 * voucher. Added by hand.
 */
final class RecentVouchersCard implements CardProvider
{
    public function card(Business $b, User $u, ReportPeriod $p, bool $money): array
    {
        $skip = (array) ReportSettings::get('dashboard.recent_skip_types');
        $types = array_values(array_filter(VoucherSettings::typeKeys(), fn (string $t) => ! in_array($t, $skip, true) && ReportAccess::holds($b, $u, VoucherAccess::viewKey($t))));

        if ($types === []) {
            return ['rows' => [], 'empty' => true];
        }

        $vouchers = Voucher::query()->withoutGlobalScope('business')
            ->where('business_id', $b->getKey())
            ->whereIn('voucher_type', $types)
            // Batch 30 (M49.03): what an association lent to a member only for who may see such loans.
            ->tap(fn ($q) => VoucherAccess::withoutMemberLoans($q, ReportAccess::holds($b, $u, 'community.association.loan.view'), ReportAccess::holds($b, $u, 'commerce.brick.dadon.view')))
            ->with(['party' => fn ($q) => $q->withoutGlobalScope('business')->select('id', 'name')])
            ->orderByDesc('created_at')->orderByDesc('number')
            ->limit((int) ReportSettings::get('dashboard.recent_max'))
            ->get();

        $rows = $vouchers->map(fn (Voucher $v) => [
            'title' => $v->party?->name ?: Vouchers::label($v->voucher_type),
            'sub' => implode(' · ', array_filter([
                Vouchers::label($v->voucher_type),
                $v->number,
                Display::date($v->voucher_date),
                $v->isReversed() ? __('reports.cards.reversed') : null,
            ])),
            'amount' => $money ? ProfitFormat::money((int) $v->total_paisa) : null,
            'url' => route('panel.vouchers.show', $v->getKey()),
            'tone' => $v->isReversed() ? 'muted' : null,
        ])->all();

        return ['rows' => $rows, 'empty' => $rows === []];
    }
}
