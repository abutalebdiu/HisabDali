<?php

namespace App\Modules\FeedGoods\Support;

use App\Models\Business;
use App\Modules\Reports\Support\ModuleSwitch;
use App\Support\Access\CurrentBusiness;
use Illuminate\Support\Facades\Lang;

/**
 * The goods, expiry, companies and licences of a feed shop (M60) serve a vet
 * clinic (M78, batch 45) and a pharmacy (M83, batch 46) too: the same pages,
 * with a few words of their own under "clinic" or "pharmacy" of the same lang
 * file. A business that is a feed shop as well reads the words of the shop.
 * Added by hand (batch 45, as ClinicWords; batch 46: one more house).
 */
final class ShopWords
{
    public const SHOP = 'shop';

    public const CLINIC = 'clinic';

    public const PHARMACY = 'pharmacy';

    /** Which house's words the pages speak: shop, clinic or pharmacy. */
    public static function house(?Business $business = null): string
    {
        $business ??= CurrentBusiness::get();

        return match (true) {
            $business === null || ModuleSwitch::on($business, 'M60') => self::SHOP,
            ModuleSwitch::on($business, 'M83') => self::PHARMACY,
            ModuleSwitch::on($business, 'M78') => self::CLINIC,
            default => self::SHOP,
        };
    }

    /** A clinic, and no shop beside it. */
    public static function clinic(?Business $business = null): bool
    {
        return self::house($business) === self::CLINIC;
    }

    /** A pharmacy, and no feed shop beside it. */
    public static function pharmacy(?Business $business = null): bool
    {
        return self::house($business) === self::PHARMACY;
    }

    /** feed_goods.title for a shop, feed_goods.clinic.title or feed_goods.pharmacy.title for the others when it is there. @param array<string, mixed> $values */
    public static function say(string $key, array $values = [], ?Business $business = null): string
    {
        [$file, $rest] = explode('.', $key, 2);
        $house = self::house($business);
        $own = $file.'.'.$house.'.'.$rest;

        return (string) __($house !== self::SHOP && Lang::has($own) ? $own : $key, $values);
    }

    /** Kinds of goods this house may have: no feed in a pharmacy. @param list<string> $kinds @return list<string> */
    public static function kinds(array $kinds, ?Business $business = null): array
    {
        return self::pharmacy($business) ? array_values(array_diff($kinds, ['feed'])) : $kinds;
    }

    /** The list of the goods: a pharmacy has its own page (M83.01). */
    public static function goodsRoute(): string
    {
        return self::pharmacy() ? 'panel.med_goods.index' : 'panel.feed_goods.index';
    }
}
