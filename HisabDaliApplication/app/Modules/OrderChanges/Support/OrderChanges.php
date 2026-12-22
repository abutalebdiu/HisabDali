<?php

namespace App\Modules\OrderChanges\Support;

use App\Models\Business;
use App\Modules\Ledger\Support\Money;
use App\Modules\OrderChanges\Models\OrderChange;
use App\Modules\SellerOrders\Models\SellerOrder;
use App\Modules\SellerOrders\Support\OrderNotices;
use App\Modules\SellerOrders\Support\SellerOrderException;
use App\Modules\SellerOrders\Support\SellerOrders;
use App\Modules\Settings\ShopRules;
use App\Modules\Stock\Support\Num;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * M17.08 The real weight, quantity or price while the goods are still in
 * the store. The seller writes what it is; the order, the goods kept and
 * the money follow:
 *
 *  - a little less than ordered (shop.weight_less percent of the line) at
 *    the same or a lower price: at once, the buyer pays less and is told;
 *  - anything else (much less, nothing of a line, more, dearer never): the
 *    buyer has to say yes on their order page within shop.change_hours. Until
 *    then the order cannot be packed or sent. No, or no answer: it stays as
 *    it was, and the seller sends what was ordered or cancels.
 *
 * What the buyer does not take at the door is written with the delivery
 * itself (SellerOrders::delivered). The order's row is locked first, as in
 * SellerOrders. Added by hand (batch 14).
 */
final class OrderChanges
{
    /** The change the buyer has not answered yet. */
    public static function current(SellerOrder $order): ?OrderChange
    {
        return OrderChange::query()->withoutGlobalScope('business')->where('seller_order_id', $order->getKey())->where('state', OrderChange::ASKED)->first();
    }

    /** Can the seller write another weight or price now? */
    public static function may(SellerOrder $order): bool
    {
        return in_array($order->state, [SellerOrder::ACCEPTED, SellerOrder::PACKED], true);
    }

    /** @throws SellerOrderException change_waits */
    public static function mustBeAnswered(SellerOrder $order): void
    {
        if (self::current($order) !== null) {
            throw new SellerOrderException('change_waits', ['number' => $order->number]);
        }
    }

    /**
     * The seller's real figures.
     *
     * @param  array<string, array{qty?: ?int, rate_paisa?: ?int}>  $wanted  order line id => thousandths of its unit and paisa; what is left out stays
     *
     * @throws SellerOrderException
     */
    public static function write(Business $business, SellerOrder $order, array $wanted, string $reason, ?string $note, ?string $userId): OrderChange
    {
        return self::locked($order, function (SellerOrder $row) use ($business, $wanted, $reason, $note, $userId) {
            if (! self::may($row)) {
                throw new SellerOrderException(SellerOrderException::STATE, ['number' => $row->number, 'state' => $row->stateLabel()]);
            }

            self::mustBeAnswered($row);
            $real = self::differences($row, $wanted);

            if ($real === []) {
                throw new SellerOrderException('nothing_changed');
            }

            $new = SellerOrders::figuresFor($business, $row, $real);
            $ask = self::needsYes($row, $real) || $new['total_paisa'] > (int) $row->total_paisa;
            $change = new OrderChange;
            $change->forceFill([
                'business_id' => $row->business_id, 'seller_order_id' => $row->getKey(), 'state' => $ask ? OrderChange::ASKED : OrderChange::DONE,
                'reason' => $reason, 'note' => mb_substr(trim((string) $note), 0, 300) ?: null, 'lines' => $real,
                'old_total_paisa' => (int) $row->total_paisa, 'new_total_paisa' => $new['total_paisa'], 'needs_yes' => $ask,
                'asked_at' => now(), 'answer_by' => $ask ? now()->addHours((int) ShopRules::get('change_hours')) : null, 'closed_at' => $ask ? null : now(), 'created_by' => $userId,
            ])->save();

            if ($ask) {
                DB::afterCommit(fn () => self::tellBuyer($row, $change, 'change_asked'));
            } else {
                SellerOrders::change($business, $row, $real, $userId, note: self::text($change));
                DB::afterCommit(fn () => self::tellBuyer($row, $change, 'changed'));
            }

            return $change;
        });
    }

    /** The buyer's answer on their own order page. */
    public static function answer(SellerOrder $order, bool $yes, ?string $userId): OrderChange
    {
        return self::locked($order, function (SellerOrder $row) use ($yes, $userId) {
            $change = self::waiting($row);

            if ($yes) {
                SellerOrders::change($row->business, $row, $change->lines, $userId, 'buyer', self::text($change));
            }

            $change->forceFill(['state' => $yes ? OrderChange::DONE : OrderChange::REFUSED, 'closed_at' => now()])->save();
            DB::afterCommit(fn () => OrderNotices::changeAnswered($row, (string) $change->getKey(), $yes));

            return $change;
        });
    }

    /** The seller sends what was ordered after all, or typed something wrong. */
    public static function withdraw(SellerOrder $order, ?string $userId): OrderChange
    {
        return self::locked($order, function (SellerOrder $row) {
            $change = self::waiting($row);
            $change->forceFill(['state' => OrderChange::WITHDRAWN, 'closed_at' => now()])->save();
            DB::afterCommit(fn () => self::tellBuyer($row, $change, 'change_withdrawn'));

            return $change;
        });
    }

    /** The order is over (called off): what was asked is over as well. */
    public static function drop(SellerOrder $order): void
    {
        OrderChange::query()->withoutGlobalScope('business')->where('seller_order_id', $order->getKey())->where('state', OrderChange::ASKED)
            ->update(['state' => OrderChange::WITHDRAWN, 'closed_at' => now(), 'updated_at' => now()]);
    }

    /** With the time limits' job: nobody answered in time, the order stays as it was. Returns how many. */
    public static function lapse(): int
    {
        $done = 0;

        foreach (OrderChange::query()->withoutGlobalScope('business')->where('state', OrderChange::ASKED)->where('answer_by', '<=', now())->with('order')->limit(500)->get() as $change) {
            try {
                self::locked($change->order, function (SellerOrder $row) use ($change) {
                    self::waiting($row)->forceFill(['state' => OrderChange::LAPSED, 'closed_at' => now()])->save();
                    DB::afterCommit(fn () => OrderNotices::changeAnswered($row, (string) $change->getKey(), null));
                });
                $done++;
            } catch (Throwable $e) {
                Log::warning('order_changes.lapse failed', ['change' => (string) $change->getKey(), 'error' => $e->getMessage()]);
            }
        }

        return $done;
    }

    /**
     * What would become of each line, for the pages.
     *
     * @return list<array{title: string, was: string, now: string, was_rate: int, now_rate: int, gone: bool}>
     */
    public static function rows(OrderChange $change, SellerOrder $order): array
    {
        $out = [];

        foreach ($order->lines as $line) {
            $new = $change->lines[(string) $line->getKey()] ?? null;

            if ($new !== null) {
                $out[] = [
                    'title' => $line->title(), 'was' => $line->qtyText(), 'now' => $line->qtyText(Num::format((int) $new['qty'], 3)),
                    'was_rate' => (int) $line->rate_paisa, 'now_rate' => (int) $new['rate_paisa'], 'gone' => (int) $new['qty'] === 0,
                ];
            }
        }

        return $out;
    }

    // -------------------------------------------------------------- inside

    /** @return array<string, array{qty: int, rate_paisa: int}> the lines that really differ */
    private static function differences(SellerOrder $row, array $wanted): array
    {
        $out = [];

        foreach ($row->lines as $line) {
            $id = (string) $line->getKey();
            $was = Num::parse((string) $line->qty, Num::QTY);
            $qty = $wanted[$id]['qty'] ?? $was;
            $rate = $wanted[$id]['rate_paisa'] ?? (int) $line->rate_paisa;

            if ($rate < 1 || $rate > (int) $line->rate_paisa) {
                throw new SellerOrderException('rate_higher', ['item' => $line->title(), 'rate' => Money::show($line->rate_paisa)], 'rates.'.$id);
            }

            if ($was === 0 && $qty > 0) {
                throw new SellerOrderException('line_is_gone', ['item' => $line->title()], 'qty.'.$id);
            }

            if ($qty !== $was || $rate !== (int) $line->rate_paisa) {
                $out[$id] = ['qty' => $qty, 'rate_paisa' => $rate];
            }
        }

        return $out;
    }

    /** More than ordered, or less by more than the admin's percent, counted from what was ordered so that many small steps add up. */
    private static function needsYes(SellerOrder $row, array $real): bool
    {
        $less = (int) ShopRules::get('weight_less');

        foreach ($row->lines as $line) {
            $new = $real[(string) $line->getKey()] ?? null;

            if ($new === null) {
                continue;
            }

            $ordered = Num::parse((string) $line->ordered_qty, Num::QTY);

            if ($new['qty'] > Num::parse((string) $line->qty, Num::QTY) || $new['qty'] * 100 < $ordered * (100 - $less)) {
                return true;
            }
        }

        return false;
    }

    private static function waiting(SellerOrder $row): OrderChange
    {
        return self::current($row) ?? throw new SellerOrderException('change_over', ['number' => $row->number]);
    }

    private static function text(OrderChange $change): string
    {
        return mb_substr(trim(__('order_change.reasons.'.$change->reason, [], 'bn').'. '.$change->note), 0, 300);
    }

    private static function tellBuyer(SellerOrder $order, OrderChange $change, string $key): void
    {
        OrderNotices::toBuyer($order, $key, (string) $change->getKey(), ['total' => Money::show($change->new_total_paisa)]);
    }

    private static function locked(SellerOrder $order, Closure $do): mixed
    {
        return DB::transaction(fn () => $do(SellerOrder::query()->withoutGlobalScope('business')->whereKey($order->getKey())->lockForUpdate()->firstOrFail()));
    }
}
