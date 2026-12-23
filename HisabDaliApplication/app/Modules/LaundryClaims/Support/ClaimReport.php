<?php

namespace App\Modules\LaundryClaims\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Modules\LaundryBills\Models\LaundryBill;
use App\Modules\LaundryClaims\Models\LaundryClaim;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * M43.05 The claims of a month (by the day they were seen) by garment and by
 * what happened, and beside them what was paid in that month (5991 in the
 * books) next to what the laundry billed. Reads only. Added by hand (batch 27).
 */
final class ClaimReport
{
    /** @return array{rows: list<array{garment: string, kind: string, n: int, agreed: int, closed: int}>, kinds: array<string, int>, count: int, cost: int, income: int, washing: int} */
    public static function of(Business $business, string $month): array
    {
        $from = CarbonImmutable::parse($month.'-01');
        [$a, $b] = [$from->toDateString(), $from->endOfMonth()->toDateString()];
        $claims = Claims::query($business)->whereBetween('seen_on', [$a, $b])->with('garment')->get();
        $rows = $claims->groupBy(fn (LaundryClaim $c) => $c->garment_id.'|'.$c->kind)->map(fn ($g) => [
            'garment' => $g[0]->garment?->label() ?? (string) __('laundry_claims.report.no_garment'), 'kind' => $g[0]->kind, 'n' => $g->count(),
            'agreed' => (int) $g->whereIn('state', [LaundryClaim::AGREED, LaundryClaim::SETTLED])->sum('agreed_paisa'), 'closed' => $g->whereNotIn('state', [LaundryClaim::OPEN, LaundryClaim::AGREED])->count(),
        ])->sortBy([['n', 'desc'], ['garment', 'asc'], ['kind', 'asc']])->values()->all();

        // As the books have it: a payment that was taken back counts on the day it was taken back.
        $cost = (int) DB::table('ledger_lines')->join('accounts', 'accounts.id', '=', 'ledger_lines.account_id')->join('ledger_entries', 'ledger_entries.id', '=', 'ledger_lines.entry_id')
            ->where('accounts.business_id', $business->getKey())->where('accounts.code', Types\LaundryClaimType::COST)->whereBetween('ledger_entries.entry_date', [$a, $b])->sum(DB::raw('ledger_lines.debit - ledger_lines.credit'));
        $bills = LaundryBill::query()->withoutGlobalScope('business')->standing()->where('laundry_bills.business_id', $business->getKey())->whereBetween('day', [$a, $b]);
        $back = (int) Voucher::query()->withoutGlobalScope('business')->where('voucher_type', 'sale_return')->where('status', Voucher::POSTED)->whereIn('ref_voucher_id', (clone $bills)->select('voucher_id'))->sum('total_paisa');

        return [
            'rows' => $rows, 'kinds' => $claims->countBy('kind')->all(), 'count' => $claims->count(), 'cost' => $cost,
            'income' => (int) (clone $bills)->sum(DB::raw('total_paisa - vat_paisa')) - $back,
            'washing' => (int) $claims->whereIn('letoff_how', [LaundryClaim::BEFORE_BILL, LaundryClaim::BY_RETURN])->whereIn('state', [LaundryClaim::AGREED, LaundryClaim::SETTLED])->sum('letoff_paisa'),
        ];
    }
}
