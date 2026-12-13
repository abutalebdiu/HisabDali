<?php

namespace App\Support\Fields;

use App\Models\Setting;
use Illuminate\Database\QueryException;

/**
 * M31.06 The platform-wide "fields.version" (SRS platform_settings key
 * `fields.version`): + 1 on every saved change to an entity type or a field
 * definition (FR-M31.06-12). Phones compare it with their copy
 * (`field_definitions_version` in the sync pull) and fetch the definitions
 * again when it differs; the definitions API sends it as its ETag.
 *
 * Kept in the settings table as {"version": n} under the key
 * "fields.version" (stand-in for platform_settings).
 */
class FieldsVersion
{
    public const KEY = 'fields.version';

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
        CustomFields::flush();

        return $next;
    }
}
