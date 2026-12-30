<?php

namespace App\Modules\RestOrders\Support;

use App\Models\Business;
use App\Modules\RestKitchen\Models\RestSlip;
use App\Modules\RestOrders\Models\RestOrder;
use App\Modules\RestTables\Support\Tables;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/** M82.02 What is going on now: each table with its open orders (there may be two), parcels and deliveries that wait. The same few queries for 5 tables or 100. Added by hand (batch 46). */
final class Floor
{
    /**
     * @return array{places: Collection<string, Collection<int, object>>, away: Collection<int, object>, busy: int, tables: int}
     *                                                                                                                           places: place ('' = none) => rows {table, orders}; an order row: {order, since, owed, ready, unsent}
     */
    public static function of(Business $business): array
    {
        $orders = Orders::query($business)->where(fn ($q) => $q->open()->orWhere(fn ($q) => $q
            // Paid already and not given yet.
            ->where('rest_orders.state', RestOrder::BILLED)->where('kind', '!=', RestOrder::TABLE)->where('day', '>=', CarbonImmutable::now('Asia/Dhaka')->subDay()->toDateString())
            ->whereExists(fn ($q) => $q->from('rest_slips')->whereColumn('rest_slips.order_id', 'rest_orders.id')->where('kind', RestSlip::NEW)->where('rest_slips.state', '!=', RestSlip::SERVED))))
            ->with(['lines', 'waiter:id,name', 'party:id,name', 'restTable', 'slips' => fn ($q) => $q->where('kind', RestSlip::NEW)->where('state', RestSlip::READY)])->orderBy('opened_at')->orderBy('number')->get()
            ->map(fn (RestOrder $o) => (object) ['order' => $o, 'since' => self::since($o->opened_at), 'owed' => $o->owedPaisa(), 'ready' => $o->slips->count(), 'unsent' => $o->unsent()]);
        [$sat, $away] = $orders->partition(fn ($r) => $r->order->atTable());
        $sat = $sat->groupBy(fn ($r) => (string) $r->order->table_id);
        $tables = Tables::all($business);

        return [
            'places' => $tables->map(fn ($t) => (object) ['table' => $t, 'orders' => $sat->get((string) $t->getKey(), collect())->values()])->groupBy(fn ($r) => (string) $r->table->place),
            'away' => $away->values(), 'busy' => $sat->count(), 'tables' => $tables->count(),
        ];
    }

    /** "২৫ মিনিট", "৩ ঘণ্টা", and for one that was left open since yesterday its day. */
    public static function since(CarbonImmutable $at): string
    {
        $minutes = max(0, (int) $at->diffInMinutes(now()));

        return $minutes < 120 ? __('rest_orders.floor.minutes', ['n' => Display::number($minutes)]) : ($minutes < 1440 ? __('rest_orders.floor.hours', ['n' => Display::number(intdiv($minutes, 60))]) : Display::date($at->setTimezone('Asia/Dhaka')));
    }
}
