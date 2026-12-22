<?php

namespace App\Modules\OrderReturns\Support;

use App\Models\Business;
use App\Modules\BuyerEntries\Support\BuyerEntries;
use App\Modules\Commission\Support\SellerLedger;
use App\Modules\Coupons\Support\CouponUses;
use App\Modules\Disputes\Support\Disputes;
use App\Modules\Disputes\Support\DisputeSettings;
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
 * When HisabDali decided that goods go back (M20.02, batch 16) the return is
 * made or opened again by byDispute(), and the seller cannot refuse it while
 * the buyer has days to send it. No return gives more back than the buyer
 * paid and did not get back yet (Disputes::most).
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

    /** What is still with the buyer, whatever the day: order line id => thousandths of its unit (M20.02). @return array<string, int> */
    public static function left(SellerOrder $order): array
    {
        $gone = self::returned($order);

        return array_filter($order->takenLines()->mapWithKeys(fn (SellerOrderLine $l) => [(string) $l->getKey() => Num::parse((string) $l->qty, Num::QTY) - ($gone[(string) $l->getKey()] ?? 0)])->all(), fn (int $qty) => $qty > 0);
    }

    /** The seller did not answer it, or did not finish it, in the time HisabDali gives (M20.02, disputes.settings). */
    public static function isLate(OrderReturn $return): bool
    {
        return match ($return->state) {
            OrderReturn::ASKED => $return->asked_at->copy()->addHours((int) DisputeSettings::get('return_answer_hours'))->isPast(),
            OrderReturn::AGREED => ($return->send_by ?? $return->answered_at->copy()->addDays((int) DisputeSettings::get('return_finish_days')))->isPast(),
            default => false,
        };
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

                // While HisabDali has something about this order to decide, goods do not go back beside it.
                if (Disputes::waits($row)) {
                    throw new OrderReturnException('dispute');
                }

                foreach ($wanted as $id => $qty) {
                    $line = $can[$id] ?? throw new OrderReturnException('too_late');

                    if ($qty > $line['left']) {
                        throw new OrderReturnException('too_many', ['item' => $line['line']->title(), 'qty' => self::text($line['line'], $line['left'])], 'lines.'.$id);
                    }

                    if (! in_array($reason, $line['reasons'], true)) {
                        throw new OrderReturnException($reason === 'changed' ? 'not_for_this' : 'too_late', ['item' => $line['line']->title()], 'reason');
                    }
                }

                self::mustFit($row, $wanted);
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
            Disputes::followReturn($order, $row);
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
            if (self::isDecided($row)) {
                throw new OrderReturnException('decided', ['day' => Display::date($row->send_by->copy()->timezone('Asia/Dhaka'))]);
            }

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
            $lines = $row->lines()->get();
            [$input, $of] = self::saleInput($order, $lines->mapWithKeys(fn (OrderReturnLine $l) => [(string) $l->seller_order_line_id => Num::parse((string) $l->qty, Num::QTY)])->all());
            $back = $lines->map(fn (OrderReturnLine $l) => [$l, ...$of[(string) $l->seller_order_line_id]])->all();

            $refund = $order->isPaid() ? SalesService::returnTotal($business, $sale, $input) : 0;

            if ($refund > 0 && $refund > ($most = Disputes::most($order))) {
                throw new OrderReturnException('over_paid', ['most' => Money::show($most)]);
            }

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
            Disputes::followReturn($order, $row);
            // M18.05 (batch 14): the commission of what came back is given back as well.
            SellerLedger::returned($order, $row);
            CouponUses::returned($order, $row);

            if ($fromHold) {
                Holds::returned($order, $refund);
            }

            DB::afterCommit(function () use ($order, $row, $gone) {
                self::tellBuyer($order, $row);
                BuyerEntries::cameBack($order, $gone);
            });
        });
    }

    // ------------------------------------------------ HisabDali decided (M20.02)

    /** HisabDali said that it goes back, and the buyer still has days to send it: the seller cannot refuse it. */
    public static function isDecided(OrderReturn $return): bool
    {
        return $return->dispute_id !== null && $return->send_by !== null && $return->send_by->isFuture();
    }

    /**
     * Goods a decision may send back, looked at under the order's lock: those of the return itself, else the ones named,
     * else all that is left.
     *
     * @param  array<string, int>  $lines  order line id => thousandths of its unit
     * @return array<string, int>
     *
     * @throws OrderReturnException nothing, too_many, over_paid
     */
    public static function checkLines(SellerOrder $order, array $lines, ?OrderReturn $return = null): array
    {
        $left = self::left($order);

        if ($return !== null) {
            $lines = $return->lines()->get()->mapWithKeys(fn (OrderReturnLine $l) => [(string) $l->seller_order_line_id => Num::parse((string) $l->qty, Num::QTY)])->all();

            // An open one is counted as gone already.
            foreach ($return->isOpen() ? $lines : [] as $id => $qty) {
                $left[$id] = ($left[$id] ?? 0) + $qty;
            }
        }

        $lines = array_filter(array_map(intval(...), $lines), fn (int $qty) => $qty > 0) ?: $left;

        if ($lines === []) {
            throw new OrderReturnException('nothing');
        }

        foreach ($lines as $id => $qty) {
            if ($qty > ($left[$id] ?? 0)) {
                $line = $order->lines->first(fn (SellerOrderLine $l) => (string) $l->getKey() === (string) $id);
                throw new OrderReturnException($line === null ? 'nothing' : 'too_many', $line === null ? [] : ['item' => $line->title(), 'qty' => self::text($line, $left[$id] ?? 0)], 'lines.'.$id);
            }
        }

        self::mustFit($order, $lines);

        return $lines;
    }

    /**
     * Inside Disputes' own step: the refused or waiting return becomes agreed, or a new one is made.
     *
     * @param  array<string, int>  $lines  for a new one
     * @param  string  $wayBackBy  who pays for sending it back: buyer or seller
     */
    public static function byDispute(SellerOrder $order, ?OrderReturn $return, array $lines, string $reason, string $disputeId, string $wayBackBy, Carbon $sendBy, string $note): OrderReturn
    {
        $lines = self::checkLines($order, $lines, $return);
        $row = $return === null ? null : OrderReturn::query()->withoutGlobalScope('business')->whereKey($return->getKey())->lockForUpdate()->firstOrFail();

        if ($row === null) {
            $row = new OrderReturn;
            $row->forceFill([
                'business_id' => $order->business_id, 'seller_order_id' => $order->getKey(), 'number' => self::nextNumber(), 'reason' => $reason, 'asked_at' => now(), 'asked_by' => $order->buyer_user_id,
            ])->save();

            foreach ($lines as $id => $qty) {
                (new OrderReturnLine)->forceFill(['business_id' => $order->business_id, 'order_return_id' => $row->getKey(), 'seller_order_line_id' => $id, 'qty' => Num::format($qty, 3)])->save();
            }
        }

        $row->forceFill([
            'state' => OrderReturn::AGREED, 'answered_at' => now(), 'answer_note' => mb_substr($note, 0, 300), 'closed_at' => null, 'closed_by' => null,
            'dispute_id' => $disputeId, 'way_back_by' => $wayBackBy, 'send_by' => $sendBy,
        ])->save();
        self::audit($row, 'decided', $order);

        return $row;
    }

    // -------------------------------------------------------------- inside

    /** What goes back costs no more than the buyer paid and did not get back yet; nothing to check while they still owe it. @param array<string, int> $lines */
    private static function mustFit(SellerOrder $order, array $lines): void
    {
        if (! $order->isPaid() && ! Disputes::isPaidAtDoor($order)) {
            return;
        }

        [$input] = self::saleInput($order, $lines);
        $most = Disputes::most($order);

        if (SalesService::returnTotal($order->business, $order->sale, $input) > $most) {
            throw new OrderReturnException('over_paid', ['most' => Money::show($most)]);
        }
    }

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

    /**
     * The same goods as lines of the sale. It was written from the order's lines in the same order, without those of nothing
     * (SellerOrders::saleInput).
     *
     * @param  array<string, int>  $lines  order line id => thousandths
     * @return array{0: array<string, array{qty: string, stock_location_id: string}>, 1: array<string, array{0: SellerOrderLine, 1: string}>}
     */
    private static function saleInput(SellerOrder $order, array $lines): array
    {
        $saleLines = SalesBook::lines($order->sale ?? throw new OrderReturnException('no_sale'), 'item')->values();
        $input = [];
        $of = [];

        foreach ($order->takenLines() as $i => $line) {
            $id = (string) $line->getKey();

            if (isset($lines[$id])) {
                $input[(string) $saleLines[$i]->getKey()] = ['qty' => Num::format($lines[$id], 3), 'stock_location_id' => (string) $line->stock_location_id];
                $of[$id] = [$line, (string) $saleLines[$i]->getKey()];
            }
        }

        return [$input, $of];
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
