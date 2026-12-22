<?php

namespace App\Modules\OrderReturns\Support;

use App\Models\Business;
use App\Modules\BuyerEntries\Support\BuyerEntries;
use App\Modules\Commission\Support\SellerLedger;
use App\Modules\Ledger\Support\Money;
use App\Modules\OrderReturns\Models\OrderReturn;
use App\Modules\OrderReturns\Models\OrderReturnLine;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\Sales\Support\SalesService;
use App\Modules\OnlinePayments\Support\Holds;
use App\Modules\SellerOrders\Models\SellerOrder;
use App\Modules\SellerOrders\Models\SellerOrderLine;
use App\Modules\SellerOrders\Support\OrderNotices;
use App\Modules\Settings\ShopRules;
use App\Modules\Stock\Support\Adjustments;
use App\Modules\Stock\Support\Num;
use App\Support\Audit\Audit;
use App\Support\Display;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M17.04 Goods a buyer sends back after they have them: the only place that
 * writes order_returns. Wrong or damaged goods can always be sent back for
 * the admin's number of days (shop.wrong_days); goods no longer wanted only
 * as long as the product's own rule said when it was ordered (3 or 7 days).
 *
 * When the goods are back the seller presses once: the sale return is
 * written (M12.03: stock, income and VAT back), what is spoiled leaves as
 * damage, and the price goes back to the buyer from the chosen account, or
 * is taken off what they still owe. The delivery charge is not given back.
 *
 * The order's row is locked first, then the return, then the stock, as in
 * SellerOrders. Added by hand (batch 13).
 */
final class OrderReturns
{
    /** Days a product's own rule gives after the buyer has it. */
    private const RULE_DAYS = ['none' => 0, 'on_delivery' => 0, 'days_3' => 3, 'days_7' => 7];

    /**
     * What can still be sent back now, and why.
     *
     * @return array<string, array{line: SellerOrderLine, left: int, reasons: list<string>, until: Carbon}> order line id => thousandths of its unit
     */
    public static function open(SellerOrder $order): array
    {
        if (! $order->isSold() || $order->delivered_at === null || $order->sale_voucher_id === null) {
            return [];
        }

        $wrongUntil = $order->delivered_at->copy()->addDays((int) ShopRules::get('wrong_days'));
        $out = [];
        $gone = self::returned($order);

        foreach ($order->lines as $line) {
            $ruleUntil = $order->delivered_at->copy()->addDays(self::RULE_DAYS[$line->return_rule] ?? 0);
            $left = Num::parse((string) $line->qty, Num::QTY) - ($gone[(string) $line->getKey()] ?? 0);
            $reasons = [...($wrongUntil->isFuture() ? ['wrong', 'damaged'] : []), ...($ruleUntil->isFuture() ? ['changed'] : [])];

            if ($left > 0 && $reasons !== []) {
                $out[(string) $line->getKey()] = ['line' => $line, 'left' => $left, 'reasons' => $reasons, 'until' => $wrongUntil->max($ruleUntil)];
            }
        }

        return $out;
    }

    /** The return being talked about now, or null. */
    public static function current(SellerOrder $order): ?OrderReturn
    {
        return self::of($order)->first(fn (OrderReturn $r) => $r->isOpen());
    }

    /** Every return of an order, the newest first. */
    public static function of(SellerOrder $order): Collection
    {
        return OrderReturn::query()->withoutGlobalScope('business')->where('seller_order_id', $order->getKey())->with('lines.line')->orderByDesc('asked_at')->orderByDesc('id')->get();
    }

    /**
     * The buyer asks.
     *
     * @param  array<string, int>  $wanted  order line id => thousandths of the line's unit; zero is left out
     */
    public static function ask(SellerOrder $order, array $wanted, string $reason, ?string $note, ?string $userId): OrderReturn
    {
        $wanted = array_filter($wanted, fn (int $qty) => $qty > 0);

        if ($wanted === []) {
            throw new OrderReturnException('nothing');
        }

        try {
            return DB::transaction(function () use ($order, $wanted, $reason, $note, $userId) {
                $row = SellerOrder::query()->withoutGlobalScope('business')->whereKey($order->getKey())->lockForUpdate()->firstOrFail();
                $can = self::open($row);

                foreach ($wanted as $id => $qty) {
                    $line = $can[$id] ?? throw new OrderReturnException('too_late');

                    if ($qty > $line['left']) {
                        throw new OrderReturnException('too_many', ['item' => $line['line']->title(), 'qty' => self::text($line['line'], $line['left'])], 'lines.'.$id);
                    }

                    if (! in_array($reason, $line['reasons'], true)) {
                        throw new OrderReturnException($reason === 'changed' ? 'not_for_this' : 'too_late', ['item' => $line['line']->title()], 'reason');
                    }
                }

                $return = new OrderReturn;
                $return->forceFill([
                    'business_id' => $row->business_id,
                    'seller_order_id' => $row->getKey(),
                    'number' => self::nextNumber(),
                    'reason' => $reason,
                    'note' => mb_substr(trim((string) $note), 0, 500) ?: null,
                    'asked_at' => now(),
                    'asked_by' => $userId,
                ])->save();

                foreach ($wanted as $id => $qty) {
                    (new OrderReturnLine)->forceFill([
                        'business_id' => $row->business_id, 'order_return_id' => $return->getKey(), 'seller_order_line_id' => $id, 'qty' => Num::format($qty, 3),
                    ])->save();
                }

                self::audit($return, 'asked', $row);
                DB::afterCommit(fn () => OrderNotices::returnAsked($row, (string) $return->getKey()));

                return $return;
            });
        } catch (UniqueConstraintViolationException) {
            throw new OrderReturnException('one_at_a_time');
        }
    }

    /** The buyer keeps the goods after all. */
    public static function withdraw(OrderReturn $return, ?string $userId): OrderReturn
    {
        return self::move($return, OrderReturn::OPEN, function (OrderReturn $row, SellerOrder $order) use ($userId) {
            $row->forceFill(['state' => OrderReturn::WITHDRAWN, 'closed_at' => now(), 'closed_by' => $userId])->save();
            self::audit($row, 'withdrawn', $order);
            DB::afterCommit(fn () => OrderNotices::returnAsked($order, (string) $row->getKey(), true));
        });
    }

    /** The seller will take it back; the note says how it should come. */
    public static function agree(OrderReturn $return, ?string $note, ?string $userId): OrderReturn
    {
        return self::move($return, [OrderReturn::ASKED], function (OrderReturn $row, SellerOrder $order) use ($note) {
            $row->forceFill(['state' => OrderReturn::AGREED, 'answered_at' => now(), 'answer_note' => mb_substr(trim((string) $note), 0, 300) ?: null])->save();
            self::audit($row, 'agreed', $order);
            DB::afterCommit(fn () => self::tellBuyer($order, $row));
        });
    }

    /** The seller does not take it back; the buyer reads why. */
    public static function refuse(OrderReturn $return, string $reason, ?string $userId): OrderReturn
    {
        return self::move($return, OrderReturn::OPEN, function (OrderReturn $row, SellerOrder $order) use ($reason, $userId) {
            $row->forceFill([
                'state' => OrderReturn::REFUSED, 'answered_at' => $row->answered_at ?? now(), 'answer_note' => mb_substr(trim($reason), 0, 300), 'closed_at' => now(), 'closed_by' => $userId,
            ])->save();
            self::audit($row, 'refused', $order);
            DB::afterCommit(fn () => self::tellBuyer($order, $row));
        });
    }

    /**
     * The goods are back with the seller: stock, books and money in one step.
     *
     * @param  string|null  $accountId  where the money given back came out of; not needed while the order is not paid yet
     * @param  array<string, int>  $spoiled  order line id => thousandths of the line's unit that cannot be sold again
     */
    public static function receive(Business $business, OrderReturn $return, ?string $accountId, array $spoiled, ?string $userId): OrderReturn
    {
        return self::move($return, OrderReturn::OPEN, function (OrderReturn $row, SellerOrder $order) use ($business, $accountId, $spoiled, $userId) {
            $sale = $order->sale ?? throw new OrderReturnException('no_sale');
            // The sale was written from the order's lines in the same order, without those of nothing (SellerOrders::saleInput).
            $saleLines = SalesBook::lines($sale, 'item')->values();
            $orderLines = $order->takenLines();
            $input = [];
            $back = [];

            foreach ($row->lines()->get() as $line) {
                $i = $orderLines->search(fn (SellerOrderLine $l) => (string) $l->getKey() === (string) $line->seller_order_line_id);
                $input[(string) $saleLines[$i]->getKey()] = ['qty' => (string) $line->qty, 'stock_location_id' => (string) $orderLines[$i]->stock_location_id];
                $back[] = [$line, $orderLines[$i], (string) $saleLines[$i]->getKey()];
            }

            $refund = $order->isPaid() ? SalesService::returnTotal($business, $sale, $input) : 0;
            // M18.04 (batch 15): while the online money is still at the provider, the buyer gets it from there.
            $fromHold = $refund > 0 && Holds::pays($order);
            $accountId = $fromHold ? Holds::accountId($business) : $accountId;

            if ($refund > 0 && $accountId === null) {
                throw new OrderReturnException('account', [], 'account_id');
            }

            $voucher = SalesService::createReturn($business, $sale, [
                'voucher_date' => Carbon::now('Asia/Dhaka')->toDateString(),
                'return_reason' => __('order_returns.options.reason.'.$row->reason, [], 'bn'),
                'notes' => __('order_return.sale_note', ['number' => $row->number, 'order' => $order->number], 'bn'),
                'lines' => $input,
                'refunds' => $refund > 0 ? [['account_id' => $accountId, 'amount' => Money::toTaka($refund)]] : [],
            ], $userId);
            $amounts = SalesBook::lines($voucher, 'item')->pluck('amount_paisa', 'ref_line_id');
            $gone = [];

            foreach ($back as [$line, $orderLine, $saleLineId]) {
                $qty = Num::parse((string) $line->qty, Num::QTY);
                $bad = min($qty, max(0, $spoiled[(string) $orderLine->getKey()] ?? 0));

                if ($bad > 0) {
                    Adjustments::create($business, 'damage', [
                        'item_id' => (string) $orderLine->item_id,
                        'store_id' => (string) $orderLine->stock_location_id,
                        'qty' => Num::format($bad, 3),
                        'unit_id' => (string) $orderLine->unit_id,
                        'reason' => mb_substr(__('order_return.damage_note', ['number' => $row->number], 'bn'), 0, 200),
                        'date' => Carbon::now('Asia/Dhaka')->toDateString(),
                    ], userId: $userId);
                }

                $line->forceFill(['spoiled_qty' => Num::format($bad, 3), 'amount_paisa' => (int) $amounts[$saleLineId]])->save();
                $gone[(string) $orderLine->getKey()] = ['qty' => $qty, 'amount_paisa' => (int) $amounts[$saleLineId]];
            }

            $row->forceFill([
                'state' => OrderReturn::DONE, 'answered_at' => $row->answered_at ?? now(), 'closed_at' => now(), 'closed_by' => $userId,
                'return_voucher_id' => $voucher->getKey(), 'refund_paisa' => $refund,
            ])->save();
            self::audit($row, 'done', $order);
            // M18.05 (batch 14): the commission of what came back is given back as well.
            SellerLedger::returned($order, $row);

            if ($fromHold) {
                Holds::returned($order, $refund);
            }

            DB::afterCommit(function () use ($order, $row, $gone) {
                self::tellBuyer($order, $row);
                BuyerEntries::cameBack($order, $gone);
            });
        });
    }

    // -------------------------------------------------------------- inside

    /** Already taken back, or on its way, by order line. @return array<string, int> thousandths */
    private static function returned(SellerOrder $order): array
    {
        $out = [];

        foreach (self::of($order)->whereIn('state', [OrderReturn::DONE, ...OrderReturn::OPEN]) as $return) {
            foreach ($return->lines as $line) {
                $id = (string) $line->seller_order_line_id;
                $out[$id] = ($out[$id] ?? 0) + Num::parse((string) $line->qty, Num::QTY);
            }
        }

        return $out;
    }

    /** @param list<string> $from */
    private static function move(OrderReturn $return, array $from, Closure $do): OrderReturn
    {
        return DB::transaction(function () use ($return, $from, $do) {
            $order = SellerOrder::query()->withoutGlobalScope('business')->whereKey($return->seller_order_id)->lockForUpdate()->firstOrFail();
            $row = OrderReturn::query()->withoutGlobalScope('business')->whereKey($return->getKey())->lockForUpdate()->firstOrFail();

            if (! in_array($row->state, $from, true)) {
                throw new OrderReturnException('state', ['number' => $row->number, 'state' => $row->stateLabel()]);
            }

            $do($row, $order);

            return $row->refresh();
        });
    }

    private static function tellBuyer(SellerOrder $order, OrderReturn $return): void
    {
        OrderNotices::toBuyer($order, 'return_'.$return->state, (string) $return->getKey(), ['return' => $return->number, 'answer' => (string) $return->answer_note]);
    }

    private static function audit(OrderReturn $return, string $action, SellerOrder $order): void
    {
        Audit::record('commerce.seller.return.'.$action, $return,
            summary: __('order_return.audit.'.$action, ['number' => $return->number, 'order' => $order->number], 'bn'),
            meta: array_filter(['reason' => $return->reason]), business: Business::query()->find($return->business_id));
    }

    private static function text(SellerOrderLine $line, int $qty): string
    {
        return Display::quantity(Num::format($qty, 3)).' '.$line->unit_label;
    }

    /** RT-26-000001. */
    private static function nextNumber(): string
    {
        $stem = 'RT-'.Carbon::now('Asia/Dhaka')->format('y').'-';

        if (DB::getDriverName() === 'pgsql') {
            DB::select("SELECT pg_advisory_xact_lock(hashtext('order_returns.number'))");
        }

        $last = DB::table('order_returns')->where('number', 'like', $stem.'%')->orderByRaw('length(number) DESC, number DESC')->value('number');

        return $stem.str_pad((string) ((int) mb_substr((string) $last, mb_strlen($stem)) + 1), 6, '0', STR_PAD_LEFT);
    }
}
