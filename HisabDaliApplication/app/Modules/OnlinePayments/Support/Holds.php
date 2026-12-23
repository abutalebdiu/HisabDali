<?php

namespace App\Modules\OnlinePayments\Support;

use App\Models\Account;
use App\Models\Business;
use App\Models\Voucher;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\Commission\Models\SellerLedgerEntry;
use App\Modules\Commission\Support\SellerLedger;
use App\Modules\Commission\Support\SellerStanding;
use App\Modules\Complaints\Support\Complaints;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Ledger\Support\Money;
use App\Modules\OnlinePayments\Models\OnlinePayment;
use App\Modules\OnlinePayments\Models\PaymentHold;
use App\Modules\OrderReturns\Support\OrderReturns;
use App\Modules\SellerOrders\Models\SellerOrder;
use App\Modules\SellerOrders\Support\OrderNotices;
use App\Modules\SellerOrders\Support\SellerOrderException;
use App\Modules\ServiceBills\Models\ServiceBill;
use App\Modules\ServiceBookings\Support\BookingNotices;
use App\Modules\Settings\ShopRules;
use App\Modules\Stock\Support\Num;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * M18.04 Money of orders paid online, kept by the licensed provider until
 * the buyer has the goods. HisabDali holds none of it; this follows what the
 * provider holds and says when it may be sent on:
 *
 *     paid ─▶ held ─(goods with the buyer, the days over, no return or complaint)─▶ released to the seller less commission
 *               └─(called off, came back, less taken, returned)─▶ that part goes back to the buyer (Refunds)
 *
 * SellerOrders and OrderReturns call it inside their own step, with the
 * order's row locked; it locks the hold after the order, the seller's
 * account last. In the seller's books the money sits in an account of its
 * own until the seller writes it into theirs (write()). Added by hand
 * (batch 15).
 *
 * M81.09 (batch 23): a hold can also be of the bill of a service, paid after
 * the work: its days begin at once, a complaint about the booking stops it,
 * and it goes to the provider with the same payouts. Locks: the bill, the
 * hold, the seller's account.
 */
final class Holds
{
    /** The accounts key of "at the payment gateway". */
    private const ACCOUNT = 'online_payments';

    public static function make(SellerOrder $order, OnlinePayment $payment): PaymentHold
    {
        $gateway = Gateways::row($payment->gateway);
        $hold = new PaymentHold;
        $hold->forceFill([
            'business_id' => $order->business_id, 'seller_order_id' => $order->getKey(), 'online_payment_id' => $payment->getKey(), 'amount_paisa' => (int) $order->total_paisa,
            'fee_paisa' => $gateway->seller_pays_fee ? Num::mulDiv((int) $order->total_paisa, $gateway->fee_bp, 10000) : 0,
        ])->save();

        return $hold;
    }

    /** Money of a service bill (M81.09), inside the transaction in which the bill was paid; the bill is locked by the caller. */
    public static function makeForBill(ServiceBill $bill, OnlinePayment $payment, int $paisa): PaymentHold
    {
        $gateway = Gateways::row($payment->gateway);
        $hold = new PaymentHold;
        $hold->forceFill([
            'business_id' => $bill->business_id, 'service_bill_id' => $bill->getKey(), 'online_payment_id' => $payment->getKey(), 'amount_paisa' => $paisa,
            'fee_paisa' => $gateway->seller_pays_fee ? Num::mulDiv($paisa, $gateway->fee_bp, 10000) : 0,
            // The work is done when somebody pays: a short time to say that something is wrong with it, no more.
            'release_from' => now()->addDays(max(0, (int) (config('hisabdali.services.online_release_days') ?? 1))),
        ])->save();
        // The commission stood in the ledger since the bill was made; from now on it is covered by this money and nobody's debt.
        SellerStanding::look(SellerLedger::locked((string) $bill->business_id));

        return $hold;
    }

    public static function ofBill(ServiceBill $bill): ?PaymentHold
    {
        return PaymentHold::query()->withoutGlobalScope('business')->where('service_bill_id', $bill->getKey())->with('payment')->first();
    }

    public static function of(SellerOrder $order): ?PaymentHold
    {
        return PaymentHold::query()->withoutGlobalScope('business')->where('seller_order_id', $order->getKey())->with('payment')->first();
    }

    // ---------------------------------------- called by the order's own steps

    /** Called off, or the goods came back: all of it goes back. Nothing to do for an order that was never paid. @param string $reason called_off or came_back */
    public static function backToBuyer(SellerOrder $order, string $reason): void
    {
        $hold = self::locked($order);

        if ($hold !== null && $hold->state === PaymentHold::HELD) {
            self::giveBack($hold, $order, $hold->left(), $reason);
        }
    }

    /** The buyer has the goods: what they cost less than was paid goes back, and the days before the seller's money start. */
    public static function delivered(SellerOrder $order): void
    {
        $hold = self::locked($order) ?? throw new RuntimeException('An order paid online has no money held: '.$order->number);
        self::giveBack($hold, $order, $hold->left() - (int) $order->total_paisa, 'less');
        $hold->forceFill(['release_from' => now()->addDays((int) ShopRules::get('release_days'))])->save();
    }

    /** Goods sent back while the money is still there: the buyer gets it from the provider, not from the seller. */
    public static function returned(SellerOrder $order, int $paisa): void
    {
        $hold = self::locked($order);

        if ($hold === null || $hold->state !== PaymentHold::HELD || $hold->left() < $paisa) {
            throw new OnlinePaymentException('hold_gone');
        }

        self::giveBack($hold, $order, $paisa, 'returned');
    }

    /** M20.02 (batch 16): HisabDali decided that the buyer gets so much back and keeps the goods. The order's row is locked by the caller. @throws OnlinePaymentException hold_gone */
    public static function dispute(SellerOrder $order, int $paisa): void
    {
        $hold = self::locked($order);

        if ($hold === null || $hold->state !== PaymentHold::HELD || $paisa < 1 || $hold->left() < $paisa) {
            throw new OnlinePaymentException('hold_gone');
        }

        self::giveBack($hold, $order, $paisa, 'dispute');
    }

    /** Does money for this order still come from the provider when goods are returned? */
    public static function pays(SellerOrder $order): bool
    {
        return $order->isOnline() && self::of($order)?->state === PaymentHold::HELD;
    }

    /** The most the order may cost: what was paid and not given back. Null for an order paid at the door. */
    public static function most(SellerOrder $order): ?int
    {
        return $order->isOnline() ? self::of($order)?->left() : null;
    }

    /** That account when it is there already. */
    public static function ownAccount(Business $business): ?string
    {
        return Account::withoutGlobalScope('business')->where('business_id', $business->getKey())->where('template_key', self::ACCOUNT)->value('id');
    }

    /** The account in the seller's books for money that is still at the provider; made at the first need. */
    public static function accountId(Business $business): string
    {
        return DB::transaction(function () use ($business) {
            Business::query()->whereKey($business->getKey())->lockForUpdate()->first();
            $found = Account::withoutGlobalScope('business')->where('business_id', $business->getKey())->where('template_key', self::ACCOUNT)->first();

            if ($found === null) {
                $found = MoneyAccounts::create($business, 'mobile_wallet', (string) __('online_payment.account', [], 'bn'), (string) __('online_payment.account', [], 'en'), null, null)
                    ?? throw new SellerOrderException('no_online_account');
                $found->forceFill(['template_key' => self::ACCOUNT])->save();
            } elseif ($found->status !== Account::ACTIVE) {
                $found->forceFill(['status' => Account::ACTIVE])->save();
            }

            return (string) $found->getKey();
        });
    }

    // ------------------------------------------------------- to the seller

    /** Why the money cannot go to the seller yet (lang online_payment.not_yet.*), or null when it can. */
    public static function whyNot(PaymentHold $hold): ?string
    {
        if ($hold->service_bill_id !== null) {
            return match (true) {
                $hold->state !== PaymentHold::HELD => $hold->state,
                $hold->release_from === null || $hold->release_from->isFuture() => 'days',
                Complaints::holdsService((string) $hold->bill?->service_booking_id) => 'complaint',
                default => null,
            };
        }

        $order = $hold->order;

        return match (true) {
            $hold->state !== PaymentHold::HELD => $hold->state,
            $order === null || ! $order->isSold() || $hold->release_from === null => 'not_delivered',
            $hold->release_from->isFuture() => 'days',
            OrderReturns::current($order) !== null => 'return',
            Complaints::holds($order) => 'complaint',
            default => null,
        };
    }

    /** Those whose days are over; a return or a complaint may still stop one. */
    public static function ready(): Builder
    {
        return PaymentHold::query()->withoutGlobalScope('business')->where('payment_holds.state', PaymentHold::HELD)->where('payment_holds.release_from', '<=', now());
    }

    /**
     * What the seller gets now.
     *
     * @return array{left: int, withheld: int, fee: int, net: int}
     */
    public static function figures(PaymentHold $hold): array
    {
        $left = $hold->left();
        $fee = min($left, $hold->fee_paisa);
        $withheld = min($left - $fee, max(0, (int) SellerLedgerEntry::query()->where($hold->service_bill_id !== null ? 'service_bill_id' : 'seller_order_id', $hold->service_bill_id ?? $hold->seller_order_id)->sum('amount_paisa')));

        return ['left' => $left, 'withheld' => $withheld, 'fee' => $fee, 'net' => $left - $fee - $withheld];
    }

    /**
     * It was sent to the seller; the provider's or the bank's reference is written.
     *
     * @param  int  $offset  of it kept for other dues of the seller (SellerPayouts)
     * @param  string|null  $payoutId  the payout it went with (M18.11); one alone has none
     *
     * @throws OnlinePaymentException not_yet, in_payout
     */
    public static function release(PaymentHold $hold, string $reference, string $sentOn, ?string $adminId, int $offset = 0, ?string $payoutId = null): PaymentHold
    {
        return DB::transaction(function () use ($hold, $reference, $sentOn, $adminId, $offset, $payoutId) {
            $order = $hold->seller_order_id === null ? null : SellerOrder::query()->withoutGlobalScope('business')->whereKey($hold->seller_order_id)->lockForUpdate()->firstOrFail();
            $bill = $order !== null ? null : ServiceBill::query()->whereKey($hold->service_bill_id)->lockForUpdate()->firstOrFail();
            $row = $order !== null ? self::locked($order) : PaymentHold::query()->withoutGlobalScope('business')->where('service_bill_id', $bill->getKey())->lockForUpdate()->firstOrFail();

            if (($why = self::whyNot($row)) !== null) {
                throw new OnlinePaymentException('not_yet', ['why' => __('online_payment.not_yet.'.$why)]);
            }

            if ($row->payout_id !== $payoutId) {
                throw new OnlinePaymentException('in_payout');
            }

            $f = self::figures($row);
            $row->forceFill([
                'state' => PaymentHold::RELEASED, 'withheld_paisa' => $f['withheld'], 'fee_paisa' => $f['fee'], 'offset_paisa' => $offset, 'released_paisa' => $f['net'] - $offset,
                'released_at' => now(), 'sent_on' => $sentOn, 'reference' => $reference, 'released_by' => $adminId,
            ])->save();
            $order !== null ? SellerLedger::withheld($order, $f['withheld'], $adminId) : SellerLedger::withheldOfBill($bill, $f['withheld'], $adminId);
            Audit::record('platform.online_payment.released', $row, summary: __(($order !== null ? 'online_payment' : 'service_online').'.audit.released', ['number' => $row->number()], 'bn'),
                meta: ['reference' => $reference, 'net_paisa' => $f['net'] - $offset, 'withheld_paisa' => $f['withheld'], 'offset_paisa' => $offset], business: (string) $row->business_id);

            if ($payoutId === null) {
                // Of a payout with many orders the seller hears once (Payouts).
                DB::afterCommit(fn () => $order !== null ? OrderNotices::moneySent($order)
                    : BookingNotices::provider($bill->booking, 'service_online.notice.provider.money_sent', (string) $bill->business_id, (string) $row->getKey(), ['bill' => fn () => Display::digits($bill->number), 'amount' => fn () => Money::show($row->released_paisa)]));
            }

            return $row;
        });
    }

    /**
     * The seller writes what came into their own books: out of "at the
     * payment gateway" into their account, and what was kept as an expense.
     *
     * @param  string|null  $categoryId  the expense heading, needed when something was kept
     *
     * @throws OnlinePaymentException written, category
     */
    public static function write(Business $business, PaymentHold $hold, string $accountId, ?string $categoryId, ?string $userId): PaymentHold
    {
        return DB::transaction(function () use ($business, $hold, $accountId, $categoryId, $userId) {
            $row = PaymentHold::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereKey($hold->getKey())->lockForUpdate()->firstOrFail();
            $kept = $row->kept();

            if ($row->state !== PaymentHold::RELEASED || self::written($row)) {
                throw new OnlinePaymentException('written');
            }

            if ($kept > 0 && $categoryId === null) {
                throw new OnlinePaymentException('category', field: 'category_id');
            }

            $from = self::accountId($business);
            $day = $row->sent_on->toDateString();
            $note = __(($row->service_bill_id !== null ? 'service_online.books_note' : 'online_payment.books.note'), ['number' => $row->number()], 'bn');

            if ($accountId === $from) {
                throw new OnlinePaymentException('same_account', field: 'account_id');
            }

            if ($row->released_paisa > 0) {
                $row->transfer_voucher_id = Vouchers::create($business, 'account_transfer', ['voucher_date' => $day, 'notes' => $note], [
                    ['line_kind' => 'account', 'account_id' => $accountId, 'amount_paisa' => $row->released_paisa],
                    ['line_kind' => 'payment', 'account_id' => $from, 'amount_paisa' => $row->released_paisa],
                ], $userId)->getKey();
            }

            if ($kept > 0) {
                $row->expense_voucher_id = CategoryVouchers::record($business, 'expense', [
                    'voucher_date' => $day, 'receipt_no' => $row->reference, 'notes' => $note,
                    'lines' => [['account_id' => $categoryId, 'amount_paisa' => $kept, 'description' => __('online_payment.books.kept', [], 'bn')]],
                    'payments' => [['account_id' => $from, 'amount_paisa' => $kept]],
                ], $userId)->getKey();
                // Batch 23 (M81.11): of it the fee that buyers of services paid for HisabDali is no cost of the business.
                \App\Modules\ServiceBooks\Support\ServiceFees::handedOn($business, Voucher::withoutGlobalScope('business')->findOrFail($row->expense_voucher_id), $userId);
            }

            $row->save();

            return $row;
        });
    }

    /** In the seller's books already, and not taken back there. */
    public static function written(PaymentHold $hold): bool
    {
        $ids = array_filter([$hold->transfer_voucher_id, $hold->expense_voucher_id]);

        return $ids !== [] && Voucher::query()->withoutGlobalScope('business')->whereKey($ids)->get()->contains(fn (Voucher $v) => ! $v->isReversed());
    }

    // ------------------------------------------------------------- figures

    /**
     * A seller's money at the provider: held (goods not with the buyer yet or the days after it not over), due (may be sent
     * to the seller now), released (sent, all time).
     *
     * @return array{held: array{n: int, paisa: int}, due: array{n: int, paisa: int}, released: array{n: int, paisa: int}}
     */
    public static function summary(Business $business): array
    {
        $row = PaymentHold::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->toBase()->selectRaw(
            "count(*) filter (where state = 'held' and (release_from is null or release_from > now())) as held_n, coalesce(sum(amount_paisa - refund_paisa) filter (where state = 'held' and (release_from is null or release_from > now())), 0) as held_p,
             count(*) filter (where state = 'held' and release_from <= now()) as due_n, coalesce(sum(amount_paisa - refund_paisa) filter (where state = 'held' and release_from <= now()), 0) as due_p,
             count(*) filter (where state = 'released') as released_n, coalesce(sum(released_paisa) filter (where state = 'released'), 0) as released_p")->first();

        return array_map(fn (string $k) => ['n' => (int) $row->{$k.'_n'}, 'paisa' => (int) $row->{$k.'_p'}], ['held' => 'held', 'due' => 'due', 'released' => 'released']);
    }

    /** Commission a seller owes that will be kept out of money still held: it is no debt anybody has to pay. */
    public static function covers(string $businessId): int
    {
        return (int) DB::table('payment_holds as h')->where('h.business_id', $businessId)->where('h.state', PaymentHold::HELD)
            ->selectRaw('coalesce(sum(least(h.amount_paisa - h.refund_paisa - h.fee_paisa, greatest(0, case when h.service_bill_id is not null then (select coalesce(sum(e.amount_paisa), 0) from seller_ledger_entries e where e.service_bill_id = h.service_bill_id) else (select coalesce(sum(e.amount_paisa), 0) from seller_ledger_entries e where e.seller_order_id = h.seller_order_id) end))), 0) as p')->value('p');
    }

    // -------------------------------------------------------------- inside

    private static function giveBack(PaymentHold $hold, SellerOrder $order, int $paisa, string $reason): void
    {
        if ($paisa < 1) {
            return;
        }

        $hold->refund_paisa += $paisa;
        $hold->state = $hold->left() === 0 ? PaymentHold::CLOSED : $hold->state;
        $hold->save();
        Refunds::owe($hold->payment, $order, $paisa, $reason);
    }

    private static function locked(SellerOrder $order): ?PaymentHold
    {
        return PaymentHold::query()->withoutGlobalScope('business')->where('seller_order_id', $order->getKey())->lockForUpdate()->first();
    }
}
