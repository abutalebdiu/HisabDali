<?php

namespace App\Modules\ExpiryWatch\Support;

use App\Models\Business;
use App\Modules\Items\Models\Item;
use App\Modules\Ledger\Support\Posting;
use App\Modules\Lots\Models\Lot;
use App\Modules\Lots\Support\LotTracker;
use App\Modules\Notifications\Support\Notify;
use App\Modules\OnlineStock\Support\Transit;
use App\Modules\Reports\Support\ModuleSwitch;
use App\Modules\Stock\Models\StockLocation;
use App\Modules\Stock\Support\Num;
use App\Modules\Stock\Support\StockQty;
use App\Support\Access\Access;
use App\Support\Display;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * M60.04 In a feed shop what is out of date is not sold. Medicine, vaccine
 * and supplement never (ঔষধ ও কসমেটিকস আইন ২০২৩, section 40); feed only when
 * somebody who may put the stock right (core.inventory.stock.adjust) says
 * "sold knowingly" with a word. Asked by Lots\Support\LotTracker::plan, the
 * one place under every sale: named lot, picked by itself, counter, sale
 * form, credit of a farmer, order. For every other business and every other
 * good rule() is null and nothing changes; so do returns to the supplier,
 * throwing away and moving to another store.
 *
 * A sale that has happened already is kept: a bill of a counter that was
 * offline, or goods on the way to the buyer when their day came. The owner
 * hears of it (tell()).
 *
 * A vet clinic (M78, batch 45) keeps the same rule, on the bill of a visit too.
 *
 * Added by hand (batch 37).
 */
final class SaleStops
{
    public const NEVER = 'never';

    public const ASK = 'ask';

    public const KEY = 'core.inventory.stock.adjust';

    public const NOTICE = 'feed_shop.expiry';

    private const RULES = ['medicine' => self::NEVER, 'vaccine' => self::NEVER, 'supplement' => self::NEVER, 'feed' => self::ASK];

    /** Does this line give goods to a buyer? A sale, or an order that leaves the store for the way. @param array<string, mixed> $l a prepared line of StockService */
    private static function toBuyer(array $l): bool
    {
        return $l['type'] === 'sale_out' || ($l['type'] === 'transfer_out' && ! $l['store']->isTransit() && Transit::isOpen());
    }

    public static function rule(Business $business, string $itemId): ?string
    {
        if (! ModuleSwitch::on($business, 'commerce.feed_shop')) {
            return null;
        }

        return self::RULES[(string) DB::table('feed_goods')->where('business_id', $business->getKey())->where('item_id', $itemId)->value('kind')] ?? null;
    }

    /**
     * Would this good be sold more easily with another kind (null: off the
     * list) while pieces that are out of date still lie in the shop? Then the
     * list would be a way round the rule: they go back or are thrown away first.
     */
    public static function loosens(string $itemId, string $from, ?string $to): bool
    {
        return (self::RULES[$from] ?? null) === self::NEVER && (self::RULES[$to ?? ''] ?? null) !== self::NEVER
            && Lot::query()->withoutGlobalScope('business')->where('item_id', $itemId)->where('status', '!=', Lot::VOID)->where('qty_balance', '>', 0)->where('expires_on', '<', WatchSettings::today())->exists();
    }

    /**
     * What holds for this line: 'stop' = the rule to keep to now, 'tell' = it
     * has happened already, so the owner only hears of it.
     *
     * @param  array<string, mixed>  $l
     * @return array{stop: ?string, tell: bool}
     */
    public static function forLine(Business $business, array $l, string $channel): array
    {
        $rule = ($l['reverses'] ?? null) === null && self::toBuyer($l) ? self::rule($business, (string) $l['item']->id) : null;
        $over = $channel !== Posting::ONLINE || $l['store']->isTransit();

        return ['stop' => $over ? null : $rule, 'tell' => $over && $rule !== null];
    }

    /** Feed that is sold knowingly: ticked, with a word, by who may. @param array<string, mixed> $l @throws ExpiredSaleException not_yours */
    public static function knowingly(string $stop, array $l): bool
    {
        if ($stop !== self::ASK || empty($l['confirm_expired']) || blank($l['expired_note'] ?? null)) {
            return false;
        }

        return Access::allows(self::KEY) || throw ExpiredSaleException::of('not_yours', ['item' => $l['item']->name]);
    }

    /** The lot was named. @param array<string, mixed> $l @throws ExpiredSaleException */
    public static function named(string $stop, Lot $lot, string $date, array $l): void
    {
        if ($lot->isExpired($date) && ! self::knowingly($stop, $l)) {
            throw self::refuse($stop, $l['item'], $lot);
        }
    }

    /** The lots that are not out of date did not cover it: refused when the store has some that are. @throws ExpiredSaleException */
    public static function short(string $stop, Business $business, Item $item, StockLocation $store, string $date, int $covered): void
    {
        foreach (LotTracker::lotsInStore($item, $store, $date) as $row) {
            if ($row['expired']) {
                throw self::refuse($stop, $item, $row['lot'], $covered > 0 ? StockQty::text($item, Num::format($covered, 3), $business) : null);
            }
        }
    }

    /** Sold already, and out of date: one notice for a bill. Never the name of the buyer. */
    public static function tell(Business $business, string $itemId, string $lotNo, string $sourceId): void
    {
        DB::afterCommit(function () use ($business, $itemId, $lotNo, $sourceId) {
            try {
                $name = (string) Item::query()->withoutGlobalScope('business')->whereKey($itemId)->value('name');
                Notify::send($business, null, self::NOTICE, [
                    'title' => ['bn' => __('expiry_watch.notice.sold_title', [], 'bn'), 'en' => __('expiry_watch.notice.sold_title', [], 'en')],
                    'body' => ['bn' => __('expiry_watch.notice.sold', ['item' => $name, 'lot' => $lotNo], 'bn'), 'en' => __('expiry_watch.notice.sold', ['item' => $name, 'lot' => $lotNo], 'en')],
                    '_dedupe' => 'sold:'.$sourceId,
                ], route('panel.expiry_watch.index', ['tab' => 'over'], false));
            } catch (Throwable $e) {
                report($e);
            }
        });
    }

    private static function refuse(string $stop, Item $item, Lot $lot, ?string $left = null): ExpiredSaleException
    {
        $values = ['item' => $item->name, 'lot' => $lot->lot_no, 'date' => Display::date($lot->expires_on), 'left' => (string) $left];

        return $stop === self::ASK
            ? ExpiredSaleException::of($left === null ? 'ask' : 'ask_left', $values, ExpiredSaleException::FIELD)
            : ExpiredSaleException::of($left === null ? 'never' : 'never_left', $values);
    }
}
