<?php

namespace App\Modules\Commission\Support;

use App\Models\Business;
use App\Modules\Commission\Models\SellerAccount;
use App\Modules\Commission\Models\SellerLedgerEntry as Entry;
use App\Modules\Commission\Models\SellerPayment;
use App\Modules\OrderReturns\Models\OrderReturn;
use App\Modules\OrderReturns\Models\OrderReturnLine;
use App\Modules\SellerOrders\Models\SellerOrder;
use App\Modules\ServiceBills\Models\ServiceBill;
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
 *  - disputed(): a share of them for money HisabDali gave back to the buyer
 *    in a dispute (M20.02);
 *  - paid(): an approved payment (SellerPayments);
 *  - withheld(): commission kept out of money paid online (Holds, M18.04);
 *  - offset(): other dues kept out of a payout (Payouts, M18.11);
 *  - coupon(), couponBack(): what HisabDali's own coupon took off (M21.01);
 *  - service(), monthly(): of a provider of services (M81, batch 23), who has
 *    the buyer's money in hand like a seller: commission of a bill with VAT,
 *    the buyer's fee, the fee for the job, and the fee of a month;
 *  - adjust(): the admin, with a reason; also the way to put a mistake right.
 *
 * Entries are only added, under the lock of the seller's account; the limit
 * and the invoices are looked at after each (SellerStanding). Added by hand
 * (batch 14).
 */
final class SellerLedger
{
    private const BACK = [Entry::COMMISSION => Entry::COMMISSION_BACK, Entry::VAT => Entry::VAT_BACK, Entry::TAX => Entry::TAX_BACK];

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

        foreach (self::BACK as $kind => $kindBack) {
            $entries[] = [
                // A dispute may have taken some off before (M20.02): never more back than is still there.
                'kind' => $kindBack, 'amount_paisa' => max($after[$kind] - $before[$kind], -self::remaining($order, $kind)), 'base_paisa' => (int) $back->where('order_return_id', $return->getKey())->sum('amount_paisa'),
                'rate_bp' => $was->get($kind)?->rate_bp, 'seller_order_id' => $order->getKey(), 'order_return_id' => $return->getKey(),
            ];
        }

        self::write((string) $order->business_id, $entries);
    }

    /**
     * M20.02 (batch 16): HisabDali decided that the buyer gets so much of the price back and keeps the goods. The same share
     * of what is left of the order's commission, VAT and tax is taken off, once for each dispute.
     */
    public static function disputed(SellerOrder $order, string $disputeId, string $number, int $paisa): void
    {
        $back = OrderReturnLine::query()->withoutGlobalScope('business')->whereIn('order_return_id', OrderReturn::query()->withoutGlobalScope('business')->select('id')
            ->where('seller_order_id', $order->getKey())->where('state', OrderReturn::DONE))->sum('amount_paisa');
        $earlier = Entry::query()->where('seller_order_id', $order->getKey())->whereNotNull('dispute_id')->get(['dispute_id', 'base_paisa']);
        $goods = (int) $order->takenLines()->sum('amount_paisa') - (int) $back - (int) $earlier->unique('dispute_id')->sum('base_paisa');
        // What is over the price of the goods is the delivery charge: there is no commission on it.
        $base = min($paisa, $goods);

        if ($base < 1 || $earlier->contains('dispute_id', $disputeId)) {
            return;
        }

        self::write((string) $order->business_id, array_map(fn (string $kind, string $kindBack) => [
            'kind' => $kindBack, 'amount_paisa' => -Num::mulDiv(self::remaining($order, $kind), $base, $goods), 'base_paisa' => $base,
            'seller_order_id' => $order->getKey(), 'dispute_id' => $disputeId, 'note' => $number,
        ], array_keys(self::BACK), array_values(self::BACK)));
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

    /** What was kept out of the online money of a service bill when it went to the provider, inside that transaction (M81.09, batch 23). */
    public static function withheldOfBill(ServiceBill $bill, int $paisa, ?string $adminId): void
    {
        self::write((string) $bill->business_id, [['kind' => Entry::WITHHELD, 'amount_paisa' => -$paisa, 'service_bill_id' => $bill->getKey(), 'note' => $bill->number]], $adminId);
    }

    /** Other dues of the seller kept out of a payout, inside its transaction (M18.11, batch 16). */
    public static function offset(string $businessId, int $paisa, string $payoutNumber, ?string $adminId): void
    {
        self::write($businessId, [['kind' => Entry::OFFSET, 'amount_paisa' => -$paisa, 'note' => $payoutNumber]], $adminId);
    }

    /** HisabDali's own coupon made this order cheaper: the seller gets that from HisabDali (M21.01, batch 18). After sold(), in its transaction. */
    public static function coupon(SellerOrder $order, int $paisa, string $code): void
    {
        self::write((string) $order->business_id, [['kind' => Entry::COUPON, 'amount_paisa' => -$paisa, 'seller_order_id' => $order->getKey(), 'note' => $code]]);
    }

    /** That part of it whose goods came back. */
    public static function couponBack(SellerOrder $order, OrderReturn $return, int $paisa, string $code): void
    {
        self::write((string) $order->business_id, [['kind' => Entry::COUPON_BACK, 'amount_paisa' => $paisa, 'seller_order_id' => $order->getKey(), 'order_return_id' => $return->getKey(), 'note' => $code]]);
    }

    /** M81.09, M81.14 (batch 23): what HisabDali gets of the bill of a job, once, inside the transaction that makes the bill. */
    public static function service(ServiceBill $bill): void
    {
        if ($bill->business_id === null || Entry::query()->where('service_bill_id', $bill->getKey())->exists()) {
            return;
        }

        $own = $bill->total_paisa - $bill->service_fee_paisa;
        self::write((string) $bill->business_id, array_map(fn (array $e) => ['kind' => $e[0], 'amount_paisa' => $e[1], 'base_paisa' => $e[2], 'rate_bp' => $e[3], 'service_bill_id' => $bill->getKey(), 'note' => $bill->number], [
            [Entry::COMMISSION, $bill->commission_paisa, $bill->commission_base_paisa, $bill->commission_bp],
            [Entry::VAT, $bill->vat_paisa, $bill->commission_paisa, CommissionSettings::bp('vat_percent')],
            [Entry::SERVICE_FEE, $bill->service_fee_paisa, $own, null],
            [Entry::JOB_FEE, $bill->job_fee_paisa, $own, null],
        ]));
    }

    /** M81.14 (batch 23): the fee of a provider for a month that begins, inside the transaction of its row (MonthlyFees). @param string $month "01-2027" */
    public static function monthly(string $businessId, int $paisa, string $month): void
    {
        self::write($businessId, [['kind' => Entry::MONTHLY_FEE, 'amount_paisa' => $paisa, 'note' => $month]]);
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

    /** What of an order's commission, VAT or tax was not taken off yet. */
    private static function remaining(SellerOrder $order, string $kind): int
    {
        return max(0, (int) Entry::query()->where('seller_order_id', $order->getKey())->whereIn('kind', [$kind, self::BACK[$kind]])->sum('amount_paisa'));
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
