<?php

namespace App\Modules\Funds\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Modules\Payroll\Support\SalaryVeil;
use App\Modules\Vouchers\Support\VoucherAccess;
use Illuminate\Support\Facades\DB;

/**
 * M48.05 Every entry of one fund between two days with a running sum: money
 * that came and went, and what was moved between funds. The words of a
 * voucher, which may hold a name, only for whoever may see that kind of
 * voucher. Added by hand (batch 30).
 */
final class FundEntries
{
    /** @return array{opening: int, closing: int, rows: list<array{day: string, label: string, words: ?string, number: ?string, voucher_id: ?string, back: bool, in: int, out: int, left: int}>} newest first */
    public static function between(Business $business, ?string $fundId, string $from, string $until): array
    {
        $id = (string) $business->getKey();
        $left = $opening = Funds::money($id, $fundId, date('Y-m-d', strtotime($from.' -1 day')));
        $lines = DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->join('ledger_entries as e', 'e.id', '=', 'l.entry_id')->leftJoin('vouchers as v', 'v.id', '=', 'e.voucher_id')
            ->where('l.business_id', $id)->whereBetween('l.entry_date', [$from, $until])->when($fundId === null, fn ($q) => $q->whereNull('l.fund_id'), fn ($q) => $q->where('l.fund_id', $fundId))
            ->where(fn ($q) => $q->where('a.is_payment_account', true)->orWhere('a.code', FundMoves::ACCOUNT))
            ->groupBy('e.id', 'e.entry_date', 'e.posted_at', 'e.entry_kind', 'e.description', 'e.posting_rule', 'v.id', 'v.voucher_type', 'v.number', 'v.notes')
            ->selectRaw('e.entry_date as day, e.entry_kind, e.description, e.posting_rule, v.id as voucher_id, v.voucher_type, v.number, v.notes, sum(case when a.is_payment_account then l.debit - l.credit else l.credit - l.debit end) as paisa')
            ->orderBy('e.entry_date')->orderBy('e.posted_at')->orderBy('e.id')->get();
        $rows = [];

        foreach ($lines as $line) {
            $paisa = (int) $line->paisa;

            if ($paisa === 0) {
                continue;
            }

            $left += $paisa;
            $sees = $line->voucher_type === null || VoucherAccess::canView((string) $line->voucher_type);
            $rows[] = [
                'day' => (string) $line->day, 'label' => $line->voucher_type === null ? (SalaryVeil::hides($line->posting_rule) ? (string) __('payroll.hidden_person') : ((string) $line->description ?: (string) Funds::say('entry'))) : (string) __('vouchers.types.'.$line->voucher_type),
                'words' => $sees ? $line->notes : null, 'number' => $line->number, 'voucher_id' => $sees ? $line->voucher_id : null, 'back' => $line->entry_kind === 'reversal', 'in' => max(0, $paisa), 'out' => max(0, -$paisa), 'left' => $left,
            ];
        }

        return ['opening' => $opening, 'closing' => $left, 'rows' => array_reverse($rows)];
    }
}
