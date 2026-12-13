<?php

namespace App\Modules\Lots\Support;

use App\Models\Business;
use App\Modules\Items\Models\Item;
use App\Modules\Lots\Models\Lot;
use App\Modules\Stock\Support\Num;
use App\Support\Audit\Audit;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * M09.04 Low-stock state. Added by hand (batch 7).
 *
 * An item is low when it has a level (items.low_stock_qty) and its usable
 * quantity is at or below it (FR-M09.04-01, BR-M09.04-01: level 0 means
 * "tell me when it runs out"). Usable = item_costs.qty_on_hand (all
 * stores) minus the positive balances of its expired lots when the item
 * tracks expiry. Archived items are never low.
 *
 * recompute() runs inside every StockService transaction for the items it
 * moved, and from the daily check. It sets item_costs.low_since when an
 * item turns low and clears it when it stops (FR-M09.04-03); on turning
 * low it raises NTF-22 at most once per low_stock_repeat_hours
 * (item_costs.low_notified_at), only when the business's low_stock_alert
 * is on (FR-M09.04-04). A level change on the item form never notifies
 * (that page is the Items module's; it calls recompute(..., notify: false)
 * when the lead wires it, see the batch report).
 */
final class LowStock
{
    /** Usable quantity of an item (thousandths) and the expired part left out. @return array{usable: int, expired: int, on_hand: int} */
    public static function usable(Item $item, ?string $today = null): array
    {
        $onHand = Num::parse((string) (DB::table('item_costs')->where('item_id', $item->id)->value('qty_on_hand') ?? $item->opening_qty ?? '0'), Num::QTY);
        $expired = 0;

        if (LotTracker::tracksExpiry($item)) {
            $day = $today ?? CarbonImmutable::now('Asia/Dhaka')->toDateString();
            $expired = Num::parse((string) (DB::table('lots')->where('item_id', $item->id)->where('status', '!=', Lot::VOID)
                ->whereNotNull('expires_on')->where('expires_on', '<', $day)->where('qty_balance', '>', 0)->sum('qty_balance') ?? '0'), Num::QTY);
        }

        return ['usable' => $onHand - $expired, 'expired' => $expired, 'on_hand' => $onHand];
    }

    /** Is the item low now? */
    public static function isLow(Item $item, ?string $today = null): bool
    {
        if ($item->low_stock_qty === null || ! $item->track_stock || $item->status !== Item::ACTIVE) {
            return false;
        }

        return self::usable($item, $today)['usable'] <= Num::parse((string) $item->low_stock_qty, Num::QTY);
    }

    /**
     * Work out the low state of these items and store it.
     *
     * @param  list<string>  $itemIds
     * @return list<string> ids of the items that turned low now
     */
    public static function recompute(Business $business, array $itemIds, bool $notify = true, ?string $today = null): array
    {
        if ($itemIds === []) {
            return [];
        }

        $turned = [];
        $now = now();
        $repeat = (int) LotSettings::get('low_stock_repeat_hours');
        $alertsOn = LotSettings::lowStockAlert($business);

        $items = Item::withoutGlobalScope('business')->where('business_id', $business->getKey())->whereIn('id', $itemIds)->get();
        $costs = DB::table('item_costs')->whereIn('item_id', $itemIds)->get()->keyBy('item_id');

        foreach ($items as $item) {
            $cost = $costs[$item->id] ?? null;

            if ($cost === null) {
                continue; // never moved: no stored state (the list still shows the chip from the quantity).
            }

            $low = self::isLow($item, $today);
            $since = $cost->low_since;

            if ($low && $since === null) {
                $update = ['low_since' => $now];
                $last = $cost->low_notified_at ? CarbonImmutable::parse($cost->low_notified_at) : null;
                $send = $notify && $alertsOn && ($last === null || $last->addHours($repeat)->lessThanOrEqualTo($now));

                if ($send) {
                    $update['low_notified_at'] = $now;
                }

                DB::table('item_costs')->where('item_id', $item->id)->update($update);
                $turned[] = $item->id;
                $u = self::usable($item, $today);

                Audit::record('core.inventory.low_stock.raised', $item,
                    summary: __('lots.audit.low_raised', ['item' => $item->name], 'bn'),
                    meta: ['usable' => Num::format($u['usable'], 3), 'level' => (string) $item->low_stock_qty, 'notified' => $send],
                    business: $business);

                if ($send) {
                    StockAlerts::raise($business, 'low_stock', $item, null, $item->id.':'.$now->format('Y-m-d\TH:i:s'), [
                        'usable' => Num::format($u['usable'], 3),
                        'expired' => Num::format($u['expired'], 3),
                        'level' => (string) $item->low_stock_qty,
                    ]);
                }
            } elseif (! $low && $since !== null) {
                DB::table('item_costs')->where('item_id', $item->id)->update(['low_since' => null]);

                Audit::record('core.inventory.low_stock.cleared', $item,
                    summary: __('lots.audit.low_cleared', ['item' => $item->name], 'bn'),
                    business: $business);
            }
        }

        return $turned;
    }

    /**
     * Low items of a business for the alerts page, lowest share of the level first.
     *
     * @return list<array{item: Item, usable: int, expired: int, level: int}>
     */
    public static function lowItems(Business $business, ?string $today = null): array
    {
        $rows = [];

        $items = Item::withoutGlobalScope('business')->where('business_id', $business->getKey())
            ->where('status', Item::ACTIVE)->where('track_stock', true)->whereNotNull('low_stock_qty')
            ->with(['baseUnit', 'packUnit'])->get();

        foreach ($items as $item) {
            $u = self::usable($item, $today);
            $level = Num::parse((string) $item->low_stock_qty, Num::QTY);

            if ($u['usable'] <= $level) {
                $rows[] = ['item' => $item, 'usable' => $u['usable'], 'expired' => $u['expired'], 'level' => $level];
            }
        }

        usort($rows, fn ($a, $b) => [$a['level'] > 0 ? $a['usable'] / $a['level'] : $a['usable'], $a['item']->name]
            <=> [$b['level'] > 0 ? $b['usable'] / $b['level'] : $b['usable'], $b['item']->name]);

        return $rows;
    }
}
