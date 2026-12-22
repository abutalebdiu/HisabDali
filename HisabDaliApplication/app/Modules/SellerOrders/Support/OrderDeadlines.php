<?php

namespace App\Modules\SellerOrders\Support;

use App\Models\Business;
use App\Modules\OrderChanges\Support\OrderChanges;
use App\Modules\SellerOrders\Models\SellerOrder;
use App\Modules\Settings\ShopRules;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * M17.07 No order waits for ever. The job (every half hour):
 *
 *  - not answered: the seller is told when it is late (shop.answer_hours),
 *    and at answer_by (shop.cancel_hours after placing) it is called off;
 *  - taken but not sent by deliver_by, or packed for pickup and not
 *    fetched: called off while shop.cancel_unsent is on, else only late;
 *  - on the way past deliver_by: the seller is told and the order is marked
 *    overdue, which HisabDali's admins see (/admin/shop_orders). It is never
 *    called off then: the goods are out.
 *
 * Calling off gives the goods back to the shop and tells both sides.
 * One order that cannot be handled never stops the others. Added by hand
 * (batch 13).
 */
final class OrderDeadlines
{
    /** @return array{late: int, cancelled: int, overdue: int} */
    public static function run(): array
    {
        $done = ['late' => 0, 'cancelled' => 0, 'overdue' => 0];

        if (! Schema::hasColumn('seller_orders', 'deliver_by')) {
            return $done;
        }

        // M17.08 (batch 14): changes the buyer did not answer in time are dropped first, the order goes on as it was.
        OrderChanges::lapse();

        $done['cancelled'] += self::each(fn (Builder $q) => $q->where('state', SellerOrder::NEW)->where('answer_by', '<=', now()),
            fn (SellerOrder $o, Business $b) => self::callOff($b, $o, 'unanswered'));

        if (ShopRules::get('cancel_unsent')) {
            $done['cancelled'] += self::each(fn (Builder $q) => $q->whereIn('state', [SellerOrder::ACCEPTED, SellerOrder::PACKED])->where('deliver_by', '<=', now()),
                fn (SellerOrder $o, Business $b) => self::callOff($b, $o, $o->isPickup() && $o->state === SellerOrder::PACKED ? 'not_fetched' : 'unsent'));
        }

        $done['overdue'] += self::each(fn (Builder $q) => $q->where('state', SellerOrder::HANDED_OVER)->where('deliver_by', '<=', now())->whereNull('overdue_at'), function (SellerOrder $o) {
            $o->forceFill(['overdue_at' => now()])->save();
            OrderNotices::late($o);

            return true;
        });

        $done['late'] += self::each(fn (Builder $q) => $q->where(fn (Builder $w) => $w
            ->where(fn (Builder $n) => $n->where('state', SellerOrder::NEW)->where('placed_at', '<=', now()->subHours((int) ShopRules::get('answer_hours')))->whereNull('late_told_at'))
            // Told before its answer does not count: "late" again when it is not ready in time.
            ->orWhere(fn (Builder $n) => $n->where('state', SellerOrder::ACCEPTED)->where('ready_by', '<=', now())->where(fn (Builder $t) => $t->whereNull('late_told_at')->orWhereColumn('late_told_at', '<', 'accepted_at')))),
            function (SellerOrder $o) {
                $o->forceFill(['late_told_at' => now()])->save();
                OrderNotices::late($o);

                return true;
            });

        return $done;
    }

    private static function callOff(Business $business, SellerOrder $order, string $why): bool
    {
        SellerOrders::cancel($business, $order, (string) __('seller_order.system.'.$why, [], 'bn'), null, 'system');

        return true;
    }

    /** @param Closure(Builder): Builder $which @param Closure(SellerOrder, Business): bool $do */
    private static function each(Closure $which, Closure $do): int
    {
        $done = 0;
        $ids = $which(SellerOrder::query()->withoutGlobalScope('business'))->orderBy('placed_at')->limit((int) SellerOrderSettings::get('deadline_batch'))->pluck('id');

        foreach ($ids as $id) {
            try {
                $order = SellerOrder::query()->withoutGlobalScope('business')->with('business')->find($id);
                $done += $order?->business !== null && $do($order, $order->business) ? 1 : 0;
            } catch (Throwable $e) {
                // Answered a moment ago, or a closed month: the next run looks again.
                Log::warning('seller_orders.deadline failed', ['order' => (string) $id, 'error' => $e->getMessage()]);
            }
        }

        return $done;
    }
}
