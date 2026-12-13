<?php

namespace App\Modules\Help\Support;

use App\Models\Setting;
use Illuminate\Database\QueryException;

/**
 * M01.07 The platform counter "help.version" (SRS platform_settings key
 * help.version): + 1 in the same transaction as every publish, unpublish or
 * edit of a published article (FR-M01.07-02). Phones compare it with their
 * copy (help_version in the sync pull config block and in GET bundle) and
 * download the bundle again when it is higher.
 *
 * Kept in the settings table as {"version": n} under the key "help.version"
 * (stand-in for platform_settings, like App\Support\Fields\FieldsVersion).
 */
final class HelpVersion
{
    public const KEY = 'help.version';

    public static function current(): int
    {
        try {
            return (int) (Setting::query()->find(self::KEY)?->value['version'] ?? 0);
        } catch (QueryException) {
            return 0;
        }
    }

    /** Add one and return the new value. Call it inside the change's DB transaction. */
    public static function bump(): int
    {
        $row = Setting::query()->lockForUpdate()->find(self::KEY);
        $next = (int) ($row?->value['version'] ?? 0) + 1;

        Setting::query()->updateOrCreate(['key' => self::KEY], ['value' => ['version' => $next]]);

        return $next;
    }
}
