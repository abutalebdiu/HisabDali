<?php

namespace App\Modules\Locations\Support;

use App\Models\Setting;

/**
 * M03.05 The platform's "locations.version" (FR-M03.05-06): + 1 when an
 * import was applied or an admin changed a place, so phones can see that
 * their copy is old. Kept in the settings table, like FieldsVersion. Added
 * by hand (batch 50).
 */
final class LocationsVersion
{
    public const KEY = 'locations.version';

    public static function current(): int
    {
        return (int) (Setting::query()->find(self::KEY)?->value['version'] ?? 0);
    }

    /** Add one and return it. Call it inside the change's transaction. */
    public static function bump(): int
    {
        $row = Setting::query()->lockForUpdate()->find(self::KEY);
        $next = (int) ($row?->value['version'] ?? 0) + 1;
        Setting::query()->updateOrCreate(['key' => self::KEY], ['value' => ['version' => $next]]);

        return $next;
    }
}
