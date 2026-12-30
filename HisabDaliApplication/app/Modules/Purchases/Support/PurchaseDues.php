<?php

namespace App\Modules\Purchases\Support;

use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\Stock\Support\Num;
use Illuminate\Support\Collection;

/**
 * What is still open on purchases (M11.02, M11.03):
 *
 *  - open due of a purchase = its due − what unreversed returns of it took
 *    off the balance owed − what unreversed supplier payments allocated to
 *    it (never below zero). The SRS does not match payments to purchases
 *    (FR-M11.02-10, OI-110): the balance owed on 2010 stays the truth, and
 *    the allocation is only a note in vouchers.meta.allocations, kept so the
 *    owner can see which memos are paid.
 *  - returnable quantity of a purchase line = bought − Σ unreversed return
 *    lines that point to it (BR-M11.03-01).
 */
final class PurchaseDues
{
    /**
     * Open due of each given purchase, id => paisa.
     *
     * @param  Collection<int, Voucher>  $purchases
     * @return array<string, int>
     */
    public static function openDue(Collection $purchases): array
    {
        if ($purchases->isEmpty()) {
            return [];
        }

        $ids = $purchases->pluck('id')->all();
        $businessId = $purchases->first()->business_id;

        $returned = Voucher::withoutGlobalScope('business')->where('business_id', $businessId)
            ->ofType('purchase_return')->posted()->whereIn('ref_voucher_id', $ids)
            ->get(['ref_voucher_id', 'total_paisa', 'paid_paisa'])
            ->groupBy('ref_voucher_id')
            ->map(fn ($rows) => $rows->sum(fn (Voucher $v) => $v->total_paisa - $v->paid_paisa));

        $allocated = self::allocated($businessId, $purchases->pluck('party_id')->filter()->unique()->all());
        $out = [];

        foreach ($purchases as $p) {
            $due = $p->isPosted() ? (int) $p->total_paisa - (int) $p->paid_paisa : 0;
            $out[$p->id] = max(0, $due - (int) ($returned[$p->id] ?? 0) - (int) ($allocated[$p->id] ?? 0));
        }

        return $out;
    }

    /** Posted purchases of a supplier with something still open, oldest first. */
    public static function openPurchases(string $businessId, string $partyId): Collection
    {
        return self::openPurchasesOf($businessId, [$partyId]);
    }

    /** The same of several suppliers in as many queries as for one (batch 36, M60.03). @param list<string> $partyIds */
    public static function openPurchasesOf(string $businessId, array $partyIds): Collection
    {
        $purchases = Voucher::withoutGlobalScope('business')->where('business_id', $businessId)
            ->ofType('purchase')->posted()->whereIn('party_id', $partyIds)
            ->whereRaw('total_paisa > paid_paisa')
            ->orderBy('voucher_date')->orderBy('created_at')->get();

        $open = self::openDue($purchases);

        return $purchases->filter(fn (Voucher $p) => ($open[$p->id] ?? 0) > 0)
            ->each(fn (Voucher $p) => $p->setAttribute('open_due_paisa', $open[$p->id]))
            ->values();
    }

    /**
     * Spread an amount over open purchases in the given order (oldest
     * first): list of ['voucher_id', 'number', 'amount_paisa']. What is left
     * over is an advance.
     *
     * @param  Collection<int, Voucher>  $open  with open_due_paisa set
     * @return list<array{voucher_id: string, number: string, amount_paisa: int}>
     */
    public static function allocate(int $amount, Collection $open): array
    {
        $out = [];

        foreach ($open as $p) {
            if ($amount <= 0) {
                break;
            }

            $take = min($amount, (int) $p->open_due_paisa);

            if ($take > 0) {
                $out[] = ['voucher_id' => (string) $p->id, 'number' => (string) $p->number, 'amount_paisa' => $take];
                $amount -= $take;
            }
        }

        return $out;
    }

    /**
     * Returnable quantity (thousandths of the base unit) of each stocked
     * line of a purchase: line id => ['bought', 'returned', 'left'].
     *
     * @return array<string, array{bought: int, returned: int, left: int}>
     */
    public static function returnable(Voucher $purchase, ?string $exceptReturnId = null): array
    {
        $lines = $purchase->relationLoaded('lines') ? $purchase->lines : $purchase->lines()->get();
        $lineIds = $lines->where('line_kind', VoucherLine::ITEM)->pluck('id')->all();

        $returned = VoucherLine::withoutGlobalScope('business')
            ->join('vouchers', 'vouchers.id', '=', 'voucher_lines.voucher_id')
            ->whereIn('voucher_lines.ref_line_id', $lineIds)
            ->where('vouchers.voucher_type', 'purchase_return')
            ->where('vouchers.status', Voucher::POSTED)
            ->when($exceptReturnId, fn ($q) => $q->where('vouchers.id', '!=', $exceptReturnId))
            ->get(['voucher_lines.ref_line_id', 'voucher_lines.qty_base'])
            ->groupBy('ref_line_id')
            ->map(fn ($rows) => $rows->sum(fn ($r) => Num::parse((string) $r->qty_base, Num::QTY)));

        $out = [];

        foreach ($lines as $line) {
            if ($line->line_kind !== VoucherLine::ITEM || ! $line->stock_location_id) {
                continue;
            }

            $bought = Num::parse((string) $line->qty_base, Num::QTY);
            $back = (int) ($returned[$line->id] ?? 0);
            $out[$line->id] = ['bought' => $bought, 'returned' => $back, 'left' => max(0, $bought - $back)];
        }

        return $out;
    }

    /** Σ allocations of unreversed supplier payments, purchase id => paisa. */
    private static function allocated(string $businessId, array $partyIds): array
    {
        if ($partyIds === []) {
            return [];
        }

        $out = [];

        Voucher::withoutGlobalScope('business')->where('business_id', $businessId)
            ->whereIn('voucher_type', ['supplier_payment', 'party_set_off', 'supplier_bonus', 'med_return_end'])->posted()->whereIn('party_id', $partyIds) // batch 35: and what was set off against what they owe; batch 36: and a commission of a company (M60.03); batch 46: and what it took off for medicine given back (M83.04)
            ->get(['id', 'meta'])
            ->each(function (Voucher $v) use (&$out) {
                foreach ((array) data_get($v->meta, 'allocations', []) as $a) {
                    $id = (string) ($a['voucher_id'] ?? '');
                    if ($id !== '') {
                        $out[$id] = ($out[$id] ?? 0) + (int) ($a['amount_paisa'] ?? 0);
                    }
                }
            });

        return $out;
    }
}
