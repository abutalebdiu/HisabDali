<?php

namespace App\Modules\SalePlans\Support;

use App\Models\Business;
use App\Modules\FurnitureGoods\Models\FurnitureGood;
use App\Modules\Items\Models\Item;
use App\Modules\Reports\Support\ModuleSwitch;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;

/**
 * M63.05, M71.04 Whose instalments these are: a phone shop (M63) or a
 * furniture workshop (M71). Each has its own permissions, notice and report,
 * so a furniture workshop needs no key of a phone shop; with both on, either
 * key opens the pages and everything runs as in a phone shop. Added by hand
 * (batch 42).
 */
final class PlanShop
{
    /** Module => its key; the first that is on speaks for the business. */
    private const MODULES = ['M63' => 'commerce.phone_shop', 'M71' => 'commerce.furniture'];

    /** The module key of this business, a phone shop when neither is on. */
    public static function key(Business $b): string
    {
        return ! self::phones($b) && ModuleSwitch::on($b, 'M71') ? self::MODULES['M71'] : self::MODULES['M63'];
    }

    public static function on(Business $b): bool
    {
        return self::phones($b) || ModuleSwitch::on($b, 'M71');
    }

    /** Goods may have an IMEI or serial number, and the pages speak of it. */
    public static function phones(Business $b): bool
    {
        return ModuleSwitch::on($b, 'M63');
    }

    /** The signed-in person may see (view) or work with (manage) the instalments of the open business. */
    public static function may(string $what): bool
    {
        $b = CurrentBusiness::get();

        foreach ($b === null ? [] : self::MODULES as $module => $key) {
            if (ModuleSwitch::on($b, $module) && Access::allows($key.'.plan.'.$what)) {
                return true;
            }
        }

        return false;
    }

    /** What a furniture workshop can sell by instalments: its goods without the wood, board and hardware they are made of. @return array<string, string> item id => name */
    public static function goods(Business $b): array
    {
        $raw = class_exists(FurnitureGood::class) ? FurnitureGood::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->whereIn('kind', ['log', 'wood', 'board', 'hardware', 'polish'])->select('item_id') : null;

        return Item::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('status', Item::ACTIVE)->when($raw, fn ($q) => $q->whereNotIn('id', $raw))->orderBy('name')->limit(500)->pluck('name', 'id')->all();
    }
}
