<?php

namespace App\Support\Privacy;

use App\Modules\DataRetention\Models\DataClass;

/**
 * M26.06 Read the data classes from any module (the admin keeps them on
 * /admin/data-retention):
 *
 *     Retention::for('otp')?->months;                 // 1
 *     Retention::for('otp')?->cutoff();               // rows older than this are past their period
 *     Retention::for('ai_inputs')?->sendsTo('ai_provider');
 *     Retention::months('notifications', 12);         // with a fallback when the class is missing
 *     Retention::sendingTo('gps_partner');            // classes that go to that service
 *
 * Loaded once per request; DataClassController calls flush() after a save.
 * An unknown key gives null: the caller decides (usually: keep the data).
 */
class Retention
{
    /** @var array<string, RetentionRule>|null */
    private static ?array $rules = null;

    public static function for(string $classKey): ?RetentionRule
    {
        return self::all()[$classKey] ?? null;
    }

    /** Months the class is kept, the fallback when the class is missing, null for "while it exists". */
    public static function months(string $classKey, ?int $fallback = null): ?int
    {
        $rule = self::for($classKey);

        return $rule === null ? $fallback : $rule->months;
    }

    /** @return list<RetentionRule> classes that go to this outside service */
    public static function sendingTo(string $partner): array
    {
        return array_values(array_filter(self::all(), fn (RetentionRule $rule) => $rule->sendsTo($partner)));
    }

    /** @return array<string, RetentionRule> key => rule */
    public static function all(): array
    {
        if (self::$rules !== null) {
            return self::$rules;
        }

        $rules = [];

        foreach (DataClass::query()->orderBy('sort')->orderBy('key')->get() as $class) {
            $rules[$class->key] = new RetentionRule(
                key: $class->key,
                sensitivity: $class->sensitivity,
                months: $class->retention_months,
                endAction: $class->end_action,
                hostingLocation: $class->hosting_location,
                partners: array_values((array) $class->partners),
                tables: $class->tableList(),
            );
        }

        return self::$rules = $rules;
    }

    public static function flush(): void
    {
        self::$rules = null;
    }
}
