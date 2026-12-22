<?php

namespace App\Modules\Delivery\Support;

use App\Models\Business;
use App\Modules\Delivery\Models\PickupPlan;
use App\Modules\SellerOrders\Models\SellerOrder;
use App\Modules\SellerOrders\Support\OrderNotices;
use App\Modules\SellerOrders\Support\SellerOrderException;
use App\Modules\Settings\ShopRules;
use App\Support\Audit\Audit;
use App\Support\Display;
use Closure;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * M19.03 Goods packed at the shop and waiting: the buyer says which day they
 * come, hears once more the day before the goods go back on sale, and the
 * seller may keep them longer, once. The only place that writes
 * pickup_plans; keepLonger() also moves the order's deliver_by.
 * Added by hand (batch 14).
 */
final class PickupPlans
{
    /** Days of the week as Carbon counts them. */
    private const DAYS = ['sun', 'mon', 'tue', 'wed', 'thu', 'fri', 'sat'];

    public static function of(SellerOrder $order): ?PickupPlan
    {
        return PickupPlan::withoutGlobalScope('business')->where('seller_order_id', $order->getKey())->first();
    }

    /**
     * The days the buyer can choose from: the shop's own pickup days, from
     * today until the goods go back on sale.
     *
     * @return array<string, string> Y-m-d => "মঙ্গলবার, 22-12-2026"
     */
    public static function days(SellerOrder $order): array
    {
        if (! self::waits($order) || $order->deliver_by === null) {
            return [];
        }

        $open = (array) ($order->pickup_info['days'] ?? []);
        $day = Carbon::now('Asia/Dhaka')->startOfDay();
        $until = $order->deliver_by->copy()->timezone('Asia/Dhaka');
        $out = [];

        while ($day <= $until && count($out) < 40) {
            $name = self::DAYS[$day->dayOfWeek];

            if ($open === [] || in_array($name, $open, true)) {
                $out[$day->toDateString()] = __('seller_store.days.'.$name).', '.Display::digits($day->format('d-m-Y'));
            }

            $day->addDay();
        }

        return $out;
    }

    /** The buyer says when they come; they may change it. @throws SellerOrderException */
    public static function choose(SellerOrder $order, string $day): PickupPlan
    {
        return self::under($order, function (SellerOrder $row, PickupPlan $plan) use ($day) {
            if (! isset(self::days($row)[$day])) {
                throw new SellerOrderException('pickup_day', [], 'comes_on');
            }

            $plan->forceFill(['comes_on' => $day])->save();
        });
    }

    public static function mayKeepLonger(SellerOrder $order, ?PickupPlan $plan): bool
    {
        return self::waits($order) && $order->deliver_by !== null && (int) ShopRules::get('pickup_more_days') > 0 && $plan?->longer_at === null;
    }

    /** The seller waits some more days for the buyer; once for an order. @throws SellerOrderException */
    public static function keepLonger(Business $business, SellerOrder $order, ?string $userId): PickupPlan
    {
        return self::under($order, function (SellerOrder $row, PickupPlan $plan) use ($business, $userId) {
            if (! self::mayKeepLonger($row, $plan)) {
                throw new SellerOrderException('longer_once');
            }

            $days = (int) ShopRules::get('pickup_more_days');
            $row->forceFill(['deliver_by' => $row->deliver_by->copy()->addDays($days), 'late_told_at' => null])->save();
            $plan->forceFill(['longer_days' => $days, 'longer_at' => now(), 'reminded_at' => null])->save();
            Audit::record('commerce.seller.order.kept_longer', $row,
                summary: __('delivery.audit.kept_longer', ['number' => $row->number], 'bn'), meta: ['days' => $days, 'by' => $userId], business: $business);
            DB::afterCommit(fn () => OrderNotices::toBuyer($row, 'kept_longer', '', ['day' => self::date($row)]));
        });
    }

    /** The job (every hour): the buyer hears it once, a day before the goods go back on sale. */
    public static function remind(): int
    {
        if (! Schema::hasTable('pickup_plans')) {
            return 0;
        }

        $done = 0;
        $ids = SellerOrder::query()->withoutGlobalScope('business')->where('state', SellerOrder::PACKED)->where('method', SellerOrder::PICKUP)
            ->where('deliver_by', '>', now())->where('deliver_by', '<=', now()->addHours((int) DeliverySettings::get('remind_hours')))
            ->whereNotExists(fn ($q) => $q->from('pickup_plans')->whereColumn('pickup_plans.seller_order_id', 'seller_orders.id')->whereNotNull('reminded_at'))
            ->orderBy('deliver_by')->limit((int) DeliverySettings::get('remind_batch'))->pluck('id');

        foreach ($ids as $id) {
            try {
                self::under(SellerOrder::query()->withoutGlobalScope('business')->findOrFail($id), function (SellerOrder $row, PickupPlan $plan) {
                    $plan->forceFill(['reminded_at' => now()])->save();
                    // Longer once gives another reminder, so the day is part of what makes it one notice.
                    DB::afterCommit(fn () => OrderNotices::toBuyer($row, 'fetch_soon', $row->deliver_by->toDateString(), ['day' => self::date($row)]));
                });
                $done++;
            } catch (Throwable $e) {
                Log::warning('delivery.pickup_reminder failed', ['order' => (string) $id, 'error' => $e->getMessage()]);
            }
        }

        return $done;
    }

    // -------------------------------------------------------------- inside

    /** Packed and waiting at the counter. */
    private static function waits(SellerOrder $order): bool
    {
        return $order->isPickup() && $order->state === SellerOrder::PACKED;
    }

    /** @param Closure(SellerOrder, PickupPlan): void $do */
    private static function under(SellerOrder $order, Closure $do): PickupPlan
    {
        return DB::transaction(function () use ($order, $do) {
            $row = SellerOrder::query()->withoutGlobalScope('business')->whereKey($order->getKey())->lockForUpdate()->firstOrFail();

            if (! self::waits($row)) {
                throw new SellerOrderException(SellerOrderException::STATE, ['number' => $row->number, 'state' => $row->stateLabel()]);
            }

            $plan = self::of($row) ?? (new PickupPlan)->forceFill(['business_id' => $row->business_id, 'seller_order_id' => $row->getKey()]);
            $do($row, $plan);

            return $plan;
        });
    }

    private static function date(SellerOrder $order): string
    {
        return Display::digits($order->deliver_by->copy()->timezone('Asia/Dhaka')->format('d-m-Y H:i'));
    }
}
