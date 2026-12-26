<?php

namespace App\Modules\MillRuns\Support;

use App\Models\Business;

/**
 * M61 What a business of the type "rice mill / cold storage" does: it mills
 * (M61.01), it stores sacks for farmers (M61.02 to M61.04), or both. Chosen
 * once on /panel/mill_settings, kept in businesses.settings.rice_mill.does;
 * both until somebody says otherwise. It only hides entries of the menu and
 * tabs: what was written stays readable. Added by hand (batch 37).
 */
final class MillKinds
{
    public const MILL = 'mill';

    public const STORAGE = 'storage';

    public const ALL = [self::MILL, self::STORAGE];

    /** Entries of the menu that belong to one of the two. */
    private const MENU = [self::MILL => ['paddy_buys', 'mill_runs'], self::STORAGE => ['cold_lots', 'cold_outs', 'cold_rents', 'sack_advances']];

    /** @return list<string> */
    public static function of(Business $business): array
    {
        $does = array_values(array_intersect(self::ALL, (array) data_get($business->settings, 'rice_mill.does', [])));

        return $does === [] ? self::ALL : $does;
    }

    public static function does(Business $business, string $kind): bool
    {
        return in_array($kind, self::of($business), true);
    }

    /** @param list<array<string, mixed>|null> $items @return list<array<string, mixed>|null> */
    public static function menu(Business $business, array $items): array
    {
        $hide = array_merge(...array_values(array_diff_key(self::MENU, array_flip(self::of($business)))), ...[[]]);

        return array_values(array_filter($items, fn ($i) => $i === null || ! in_array($i['key'], $hide, true)));
    }
}
