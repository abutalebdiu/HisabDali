<?php

namespace App\Modules\OnlineStock\Support;

use App\Models\Business;

/**
 * Settings of M09.05 from config('hisabdali.online_stock.*'), with the
 * defaults below used until that block is added to config/hisabdali.php
 * (wiring C.md, batch 11). The owner's own choice of the shop rule
 * (businesses.settings "online_stock_shop_rule") wins. Code reads these
 * settings only through here. Added by hand (batch 11).
 */
final class OnlineStockSettings
{
    public const DEFAULTS = [
        // An unpaid order keeps its goods this long (Plan/02: 30 minutes); a caller may ask for less or more, up to the maximum.
        'hold_minutes' => 30,
        'hold_minutes_max' => 1440,
        // What the shop counter and other entries may take (Plan/02: only open stock):
        // refuse = only open stock; free = also what is given to online but no order has taken; allow = always,
        // then the online quantity shrinks and the owner is told [default to confirm].
        'shop_rule' => 'refuse',
        'shop_rules' => ['refuse', 'free', 'allow'],
        // Never refused, because it already happened: counted less, spoiled or lost.
        'always_through' => ['adjust_out', 'damage_out'],
        // The store that holds goods out for delivery.
        'transit_store_name' => 'পথে থাকা পণ্য',
        // Reason of a release by hand, characters.
        'reason' => [5, 250],
        // Lists.
        'items_per_page' => 25,
        'per_page' => 25,
        // Timed-out reservations let go in one run of the job.
        'expire_batch' => 500,
    ];

    public static function get(string $key, mixed $default = null): mixed
    {
        return config('hisabdali.online_stock.'.$key, data_get(self::DEFAULTS, $key, $default));
    }

    /** @return array{0: int, 1: int} */
    public static function range(string $key): array
    {
        $value = array_values((array) self::get($key));

        return [(int) ($value[0] ?? 0), (int) ($value[1] ?? 0)];
    }

    /** refuse, free or allow. */
    public static function shopRule(Business $business): string
    {
        $own = ($business->settings ?? [])['online_stock_shop_rule'] ?? null;
        $rules = (array) self::get('shop_rules');

        return in_array($own, $rules, true) ? (string) $own : (string) self::get('shop_rule');
    }
}
