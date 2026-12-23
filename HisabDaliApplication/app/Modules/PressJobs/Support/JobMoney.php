<?php

namespace App\Modules\PressJobs\Support;

use App\Models\Voucher;
use App\Modules\Quotations\Models\Quotation;
use App\Modules\Quotations\Models\QuotationLink;
use App\Modules\Sales\Support\SalesBook;

/**
 * M46.01 What was billed and paid for a job, read from the quotation it
 * belongs to: its invoices and advances (M12.07). There is no other way to
 * bill a job. Reads only. Added by hand (batch 28).
 */
final class JobMoney
{
    /**
     * Of the whole quotation, all its lines together, in paisa: what was agreed (with VAT), billed, paid (advances
     * included), still due on the bills, and not billed yet.
     *
     * @return array{agreed: int, billed: int, paid: int, due: int, to_bill: int, advance: int}
     */
    public static function of(Quotation $quotation): array
    {
        $links = QuotationLink::query()->withoutGlobalScope('business')->where('quotation_id', $quotation->getKey())->get(['kind', 'voucher_id']);
        $vouchers = Voucher::query()->withoutGlobalScope('business')->where('business_id', $quotation->business_id)->whereIn('id', $links->pluck('voucher_id'))->where('status', Voucher::POSTED)->get();
        [$sales, $advances] = $vouchers->partition(fn (Voucher $v) => $links->firstWhere('voucher_id', $v->getKey())?->kind === QuotationLink::INVOICE);
        $party = (string) $quotation->party_id;
        $set = $party === '' ? [] : SalesBook::collectedAgainst((string) $quotation->business_id, $party);
        $open = $party === '' || $sales->isEmpty() ? [] : collect(SalesBook::openSales((string) $quotation->business_id, $party))->mapWithKeys(fn (array $row) => [(string) $row['sale']->getKey() => $row['open']])->all();
        // Paid at the counter, and money set against the bills later: advances that were set against a bill are in there.
        $paid = $sales->sum(fn (Voucher $s) => $s->total_paisa - $s->due_paisa + min($s->due_paisa, $set[(string) $s->getKey()] ?? 0));
        $live = $sales->map(fn (Voucher $s) => (string) $s->getKey())->all();
        $free = $advances->sum(fn (Voucher $a) => $a->total_paisa - array_sum(array_map(fn ($x) => in_array((string) ($x['voucher_id'] ?? ''), $live, true) ? (int) ($x['amount_paisa'] ?? 0) : 0, (array) (((array) $a->meta)['allocations'] ?? []))));
        [$agreed, $billed] = [$quotation->grandPaisa(), (int) $sales->sum('total_paisa')];

        return ['agreed' => $agreed, 'billed' => $billed, 'paid' => (int) ($paid + $free), 'due' => (int) array_sum(array_intersect_key($open, array_flip($live))), 'to_bill' => max(0, $agreed - $billed), 'advance' => (int) $free];
    }
}
