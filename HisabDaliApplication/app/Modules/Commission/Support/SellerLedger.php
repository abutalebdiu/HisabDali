<?php

namespace App\Modules\Commission\Support;

use App\Models\Business;
use App\Modules\Commission\Models\SellerAccount;
use App\Modules\Commission\Models\SellerLedgerEntry as Entry;
use App\Modules\Commission\Models\SellerPayment;
use App\Modules\OrderReturns\Models\OrderReturn;
use App\Modules\OrderReturns\Models\OrderReturnLine;
use App\Modules\SellerOrders\Models\SellerOrder;
use App\Modules\Stock\Support\Num;
use App\Support\Audit\Audit;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * M18.05 What a seller owes HisabDali: the only place that writes
 * seller_ledger_entries and the balance. Orders are paid in cash to the
 * seller, so HisabDali holds none of their money: plus means the seller owes
 * it, minus that they paid too much.
 *
 *  - sold(): commission of every line at the percent it was ordered with,
 *    on the price of the goods only (no delivery charge, no VAT the seller
 *    adds), VAT on that commission, and tax at source on the goods;
 *  - returned(): the same shares of what came back, to the paisa: after a
 *    full return nothing of the order is left;
 *  - paid(): an approved payment (SellerPayments);
 *  - withheld(): commission kept out of money paid online (Holds, M18.04);
 *  - adjust(): the admin, with a reason; also the way to put a mistake right.
 *
 * Entries are only added, under the lock of the seller's account; the limit
 * and the invoices are looked at after each (SellerStanding). Added by hand
 * (batch 14).
 */
final class SellerLedger
{
    /** Inside the order's transaction, once its figures are final. */
    public static function sold(SellerOrder $order): void
    {
        $lines = $order->takenLines();
        $commission = $lines->sum(fn ($l) => self::share((int) $l->amount_paisa, (int) $l->commission_bp));
        $goods = (int) $lines->sum('amount_paisa');
        $taxBp = CommissionSettings::enabled() ? CommissionSettings::bp('tax_percent') : 0;
        $vatBp = CommissionSettings::bp('vat_percent');
        $rates = $lines->pluck('commission_bp')->unique();
        $entries = [
            [Entry::COMMISSION, $commission, $goods, $rates->count() === 1 ? (int) $rates->first() : null],
            [Entry::VAT, self::share($commission, $vatBp), $commission, $vatBp],
            [Entry::TAX, self::share($goods, $taxBp), $goods, $taxBp],
        ];

        if ($commission + $entries[2][1] < 1 || Entry::query()->where('seller_order_id', $order->getKey())->exists()) {
            return;
        }

        self::write((string) $order->business_id, array_map(fn (array $e) => ['kind' => $e[0], 'amount_paisa' => $e[1], 'base_paisa' => $e[2], 'rate_bp' => $e[3], 'seller_order_id' => $order->getKey()], $entries));
    }

    /** Inside the return's transaction, when it is done and its lines have their amounts. */
    public static function returned(SellerOrder $order, OrderReturn $return): void
    {
        $was = Entry::query()->where('seller_order_id', $order->getKey())->whereNull('order_return_id')->get()->keyBy('kind');

        if ($was->isEmpty()) {
            return;
        }

        $back = OrderReturnLine::query()->withoutGlobalScope('business')->join('order_returns as r', 'r.id', '=', 'order_return_lines.order_return_id')
            ->where('r.seller_order_id', $order->getKey())->where('r.state', OrderReturn::DONE)
            ->get(['order_return_lines.seller_order_line_id', 'order_return_lines.order_return_id', 'order_return_lines.amount_paisa']);
        $before = self::left($order, $was, $back->where('order_return_id', '!=', $return->getKey()));
        $after = self::left($order, $was, $back);
        $entries = [];

        foreach ([Entry::COMMISSION => Entry::COMMISSION_BACK, Entry::VAT => Entry::VAT_BACK, Entry::TAX => Entry::TAX_BACK] as $kind => $kindBack) {
            $entries[] = [
                'kind' => $kindBack, 'amount_paisa' => $after[$kind] - $before[$kind], 'base_paisa' => (int) $back->where('order_return_id', $return->getKey())->sum('amount_paisa'),
                'rate_bp' => $was->get($kind)?->rate_bp, 'seller_order_id' => $order->getKey(), 'order_return_id' => $return->getKey(),
            ];
        }

        self::write((string) $order->business_id, $entries);
    }

    /** An approved payment, inside its transaction. */
    public static function paid(SellerPayment $payment, ?string $adminId): void
    {
        self::write((string) $payment->business_id, [['kind' => Entry::PAYMENT, 'amount_paisa' => -(int) $payment->amount_received_paisa, 'seller_payment_id' => $payment->getKey()]], $adminId);
    }

    /** What was kept out of an order's online money when it went to the seller, inside that transaction (M18.04, batch 15). */
    public static function withheld(SellerOrder $order, int $paisa, ?string $adminId): void
    {
        self::write((string) $order->business_id, [['kind' => Entry::WITHHELD, 'amount_paisa' => -$paisa, 'seller_order_id' => $order->getKey()]], $adminId);
    }

    /** The admin puts something right: plus = the seller owes more. */
    public static function adjust(Business $business, int $paisa, string $reason, ?string $adminId): void
    {
        DB::transaction(function () use ($business, $paisa, $reason, $adminId) {
            $account = self::write((string) $business->getKey(), [['kind' => Entry::ADJUSTMENT, 'amount_paisa' => $paisa, 'note' => $reason]], $adminId);
            Audit::record('platform.commission.ledger.adjusted', $account,
                summary: __('seller_dues.audit.adjusted', ['seller' => $business->name], 'bn'), meta: ['amount_paisa' => $paisa, 'reason' => $reason], business: $business);
        });
    }

    /** The seller's account, or a new one with nothing in it (not saved). */
    public static function account(Business|string $business): SellerAccount
    {
        $id = $business instanceof Business ? (string) $business->getKey() : $business;

        return SellerAccount::query()->where('business_id', $id)->first() ?? (new SellerAccount)->forceFill(['business_id' => $id]);
    }

    /** The account's row, made when it is missing, locked until the transaction ends. */
    public static function locked(string $businessId): SellerAccount
    {
        DB::table('seller_accounts')->insertOrIgnore(['id' => (string) \Illuminate\Support\Str::uuid7(), 'business_id' => $businessId, 'created_at' => now(), 'updated_at' => now()]);

        return SellerAccount::query()->where('business_id', $businessId)->lockForUpdate()->firstOrFail();
    }

    // -------------------------------------------------------------- inside

    /** @param list<array<string, mixed>> $entries one without an amount is left out */
    private static function write(string $businessId, array $entries, ?string $userId = null): SellerAccount
    {
        return DB::transaction(function () use ($businessId, $entries, $userId) {
            $account = self::locked($businessId);
            $no = (int) Entry::query()->where('business_id', $businessId)->max('entry_no');

            foreach ($entries as $entry) {
                if ((int) $entry['amount_paisa'] === 0) {
                    continue;
                }

                $account->balance_paisa += (int) $entry['amount_paisa'];
                (new Entry)->forceFill($entry + [
                    'business_id' => $businessId, 'entry_no' => ++$no, 'entry_on' => Carbon::now('Asia/Dhaka')->toDateString(),
                    'balance_after_paisa' => $account->balance_paisa, 'created_by' => $userId,
                ])->save();
            }

            $account->save();
            CommissionInvoices::settle($account);
            SellerStanding::look($account);

            return $account;
        });
    }

    /**
     * What still counts of an order's commission, VAT and tax after some of
     * its goods came back.
     *
     * @param  \Illuminate\Support\Collection<int, OrderReturnLine>  $back
     * @return array<string, int>
     */
    private static function left(SellerOrder $order, $was, $back): array
    {
        $gone = $back->groupBy('seller_order_line_id')->map(fn ($rows) => (int) $rows->sum('amount_paisa'));
        $commission = 0;
        $goods = 0;

        foreach ($order->takenLines() as $line) {
            $amount = (int) $line->amount_paisa;
            $out = min($amount, $gone[(string) $line->getKey()] ?? 0);
            $commission += self::share($amount, (int) $line->commission_bp) - self::share($out, (int) $line->commission_bp);
            $goods += $amount - $out;
        }

        return [
            Entry::COMMISSION => $commission,
            Entry::VAT => self::share($commission, (int) $was->get(Entry::VAT)?->rate_bp),
            Entry::TAX => self::share($goods, (int) $was->get(Entry::TAX)?->rate_bp),
        ];
    }

    private static function share(int $paisa, int $bp): int
    {
        return Num::mulDiv($paisa, $bp, 10000);
    }
}
