<?php

namespace App\Modules\Sales\Support;

use App\Models\Account;
use App\Models\Business;
use App\Models\JournalLine;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\Stock\Support\Num;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Read side of M12: what a buyer owes, the accounts the forms offer, the
 * lines of a sale and what is left to return or collect.
 *
 * Stand-in: the SRS reads a buyer's balance from party_balances (a read
 * model the posting service keeps). That table is not built yet, so the
 * buyer's lines on 1100 are summed here (Σ debit − Σ credit); the figure
 * is the same. Positive = the buyer owes (বাকি), negative = an advance
 * (অগ্রিম, FR-M12.02-04).
 */
final class SalesBook
{
    public const POSTED = 'posted';

    public const REVERSED = 'reversed';

    /**
     * Vouchers whose meta "allocations" close sales. Batch 23 (M81.11): what was let off of a service bill closes its sale too; batch 26
     * (M42.03): so does a use of a package; batch 27 (M43.05): and what a laundry pays for clothes, set against what the customer owes;
     * batch 35 (M57.06): and what was set off against what we owe them. A list of its own since batch 38 (dues by site, M64.02);
     * batch 41 (M68.05): what is taken from a deposit for things lent.
     */
    public const CLOSERS = ['collection', 'service_let_off', 'salon_package_use', 'laundry_claim', 'party_set_off', 'gear_deposit_back', 'hotel_agent_due'];

    /** Account id of a code in a business, or null. */
    public static function accountId(string $businessId, string $code): ?string
    {
        return Account::withoutGlobalScope('business')->where('business_id', $businessId)->where('code', $code)->value('id');
    }

    /**
     * What buyers owe on 1100, party id => paisa (positive বাকি, negative অগ্রিম).
     * With $partyIds null, every party with a 1100 line.
     *
     * @param  list<string>|null  $partyIds
     * @return array<string, int>
     */
    public static function receivables(string $businessId, ?array $partyIds = null): array
    {
        $accountId = self::accountId($businessId, SalesSettings::account('receivable'));

        if ($accountId === null || $partyIds === []) {
            return [];
        }

        return JournalLine::withoutGlobalScope('business')
            ->where('business_id', $businessId)
            ->where('account_id', $accountId)
            ->whereNotNull('party_id')
            ->when($partyIds !== null, fn ($q) => $q->whereIn('party_id', $partyIds))
            ->groupBy('party_id')
            ->select('party_id', DB::raw('COALESCE(SUM(debit), 0) - COALESCE(SUM(credit), 0) AS owed'))
            ->pluck('owed', 'party_id')
            ->map(fn ($v) => (int) $v)
            ->all();
    }

    public static function receivable(string $businessId, string $partyId): int
    {
        return self::receivables($businessId, [$partyId])[$partyId] ?? 0;
    }

    /**
     * Active money accounts (cash, bKash, bank) for "কীভাবে পেলেন", cash first: id => label.
     *
     * @return array<string, string>
     */
    public static function paymentAccounts(Business $business): array
    {
        $en = app()->getLocale() === 'en';

        return Account::withoutGlobalScope('business')->where('business_id', $business->getKey())
            ->pickable()->where('is_payment_account', true)
            ->orderBy('code')->get()
            ->mapWithKeys(fn (Account $a) => [(string) $a->id => $en ? $a->name_en : $a->name_bn])
            ->all();
    }

    /**
     * Expense headings a selling cost can go to (FR-M12.01 charges): id => label.
     *
     * @return array<string, string>
     */
    public static function chargeAccounts(Business $business): array
    {
        $en = app()->getLocale() === 'en';

        return Account::withoutGlobalScope('business')->where('business_id', $business->getKey())
            ->pickable()->headings('expense')->get()
            ->mapWithKeys(fn (Account $a) => [(string) $a->id => $en ? $a->name_en : $a->name_bn])
            ->all();
    }

    /** Id of the cash account (1010), the default money line. */
    public static function cashAccountId(Business $business): ?string
    {
        return self::accountId((string) $business->getKey(), SalesSettings::account('cash'));
    }

    /** A voucher of this business by id and type, without the panel's scope (for sync, seeders, public memo). */
    public static function find(string $businessId, string $id, ?string $type = null): ?Voucher
    {
        return Voucher::withoutGlobalScope('business')->where('business_id', $businessId)
            ->when($type, fn ($q) => $q->where('voucher_type', $type))
            ->whereKey($id)->first();
    }

    /** Lines of a voucher in line order, optionally of one kind. */
    public static function lines(Voucher $voucher, ?string $kind = null): Collection
    {
        return VoucherLine::withoutGlobalScope('business')
            ->where('voucher_id', $voucher->getKey())
            ->when($kind, fn ($q) => $q->where('line_kind', $kind))
            ->orderBy('line_no')->get();
    }

    /** Posted (or all) returns of a sale. */
    public static function returnsOf(Voucher $sale, bool $postedOnly = true): Collection
    {
        return Voucher::withoutGlobalScope('business')->where('business_id', $sale->business_id)
            ->where('voucher_type', 'sale_return')->where('ref_voucher_id', $sale->getKey())
            ->when($postedOnly, fn ($q) => $q->where('status', self::POSTED))
            ->orderBy('voucher_date')->orderBy('created_at')->get();
    }

    /**
     * Quantity (thousandths of the entered unit) and value (paisa) already
     * returned per sale line, from posted returns only (FR-M12.03-03).
     *
     * @param  list<string>  $saleLineIds
     * @return array<string, array{qty: int, amount: int, base: int}>  base: thousandths of the base unit (batch 38)
     */
    public static function returned(array $saleLineIds): array
    {
        if ($saleLineIds === []) {
            return [];
        }

        $rows = VoucherLine::withoutGlobalScope('business')
            ->join('vouchers', 'vouchers.id', '=', 'voucher_lines.voucher_id')
            ->whereIn('voucher_lines.ref_line_id', $saleLineIds)
            ->where('vouchers.voucher_type', 'sale_return')
            ->where('vouchers.status', self::POSTED)
            ->get(['voucher_lines.ref_line_id', 'voucher_lines.qty', 'voucher_lines.qty_base', 'voucher_lines.amount_paisa']);

        $out = [];

        foreach ($rows as $row) {
            $key = (string) $row->ref_line_id;
            $out[$key] ??= ['qty' => 0, 'amount' => 0, 'base' => 0];
            $out[$key]['qty'] += Num::parse((string) ($row->qty ?? '0'), Num::QTY);
            $out[$key]['amount'] += (int) $row->amount_paisa;
            $out[$key]['base'] += Num::parse((string) ($row->qty_base ?? '0'), Num::QTY);
        }

        return $out;
    }

    /**
     * Money set against a sale by posted collections (their meta allocations).
     *
     * @return array<string, int> sale id => paisa
     */
    public static function collectedAgainst(string $businessId, string $partyId): array
    {
        $out = [];

        $collections = Voucher::withoutGlobalScope('business')->where('business_id', $businessId)
            ->whereIn('voucher_type', self::CLOSERS)->where('party_id', $partyId)->where('status', self::POSTED)
            ->get(['id', 'meta']);

        foreach ($collections as $c) {
            foreach ((array) (((array) $c->meta)['allocations'] ?? []) as $a) {
                $saleId = (string) ($a['voucher_id'] ?? '');
                if ($saleId !== '') {
                    $out[$saleId] = ($out[$saleId] ?? 0) + (int) ($a['amount_paisa'] ?? 0);
                }
            }
        }

        return $out;
    }

    /**
     * A buyer's posted sales that still have money open on them, oldest
     * first: sale due − collections set against it − returns credited to
     * the due. The buyer's real balance is on 1100; this only shows which
     * sales a collection pays (M12.02 allocation, FIFO by default).
     *
     * @return list<array{sale: Voucher, open: int}>
     */
    public static function openSales(string $businessId, string $partyId): array
    {
        $sales = Voucher::withoutGlobalScope('business')->where('business_id', $businessId)
            ->where('voucher_type', 'sale')->where('party_id', $partyId)->where('status', self::POSTED)
            ->where('due_paisa', '>', 0)
            ->orderBy('voucher_date')->orderBy('created_at')->get();

        if ($sales->isEmpty()) {
            return [];
        }

        $collected = self::collectedAgainst($businessId, $partyId);
        $credited = Voucher::withoutGlobalScope('business')->where('business_id', $businessId)
            ->where('voucher_type', 'sale_return')->where('status', self::POSTED)
            ->whereIn('ref_voucher_id', $sales->pluck('id'))
            ->groupBy('ref_voucher_id')
            ->select('ref_voucher_id', DB::raw('COALESCE(SUM(due_paisa), 0) AS credited'))
            ->pluck('credited', 'ref_voucher_id');

        $out = [];

        foreach ($sales as $sale) {
            $open = (int) $sale->due_paisa - ($collected[$sale->id] ?? 0) - (int) ($credited[$sale->id] ?? 0);

            if ($open > 0) {
                $out[] = ['sale' => $sale, 'open' => $open];
            }
        }

        return $out;
    }

    /** Money still open on one sale (see openSales). */
    public static function openOn(Voucher $sale): int
    {
        if ($sale->party_id === null || $sale->status !== self::POSTED) {
            return 0;
        }

        foreach (self::openSales((string) $sale->business_id, (string) $sale->party_id) as $row) {
            if ($row['sale']->getKey() === $sale->getKey()) {
                return $row['open'];
            }
        }

        return 0;
    }

    /**
     * Allocate a collection over the open sales oldest first (FIFO), or as
     * the user typed it. Returns the list kept in the collection's meta.
     *
     * @param  array<string, int>|null  $typed  sale id => paisa, null for FIFO
     * @return list<array{voucher_id: string, number: string, amount_paisa: int}>
     */
    public static function allocate(string $businessId, string $partyId, int $amount, ?array $typed = null): array
    {
        $out = [];
        $left = $amount;

        foreach (self::openSales($businessId, $partyId) as ['sale' => $sale, 'open' => $open]) {
            if ($left <= 0) {
                break;
            }

            $want = $typed === null ? $open : (int) ($typed[$sale->id] ?? 0);
            $take = max(0, min($want, $open, $left));

            if ($take > 0) {
                $out[] = ['voucher_id' => (string) $sale->id, 'number' => (string) $sale->number, 'amount_paisa' => $take];
                $left -= $take;
            }
        }

        return $out;
    }

    /** Buyers who owe money, largest first (FR-M12.02-10): list of [party id, owed]. */
    public static function debtors(string $businessId, int $limit = 50): array
    {
        $owed = array_filter(self::receivables($businessId), fn (int $v) => $v > 0);
        arsort($owed);

        return array_slice($owed, 0, $limit, true);
    }
}
