<?php

namespace App\Modules\FeedGoods\Support;

use App\Models\Business;
use App\Modules\Reports\Support\ModuleSwitch;
use App\Support\Access\CurrentBusiness;
use Illuminate\Support\Facades\Lang;

/**
 * The goods of a feed shop (M60.01, M60.04) are the medicine of a vet clinic
 * (M78) too: the same pages, with a few words of their own under "clinic" of
 * the same lang file. Added by hand (batch 45).
 */
final class ClinicWords
{
    /** A clinic, and no shop beside it. */
    public static function on(?Business $business = null): bool
    {
        $business ??= CurrentBusiness::get();

        return $business !== null && ModuleSwitch::on($business, 'M78') && ! ModuleSwitch::on($business, 'M60');
    }

    /** feed_goods.title for a shop, feed_goods.clinic.title for a clinic when it is there. @param array<string, mixed> $values */
    public static function say(string $key, array $values = [], ?Business $business = null): string
    {
        [$file, $rest] = explode('.', $key, 2);
        $own = $file.'.clinic.'.$rest;

        return (string) __(self::on($business) && Lang::has($own) ? $own : $key, $values);
    }
}
