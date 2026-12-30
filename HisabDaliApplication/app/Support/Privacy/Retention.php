<?php

namespace App\Support\Privacy;

use App\Modules\DataRetention\Models\DataClass;
use App\Modules\DataRetention\Support\Holds;
use App\Modules\DataRetention\Support\Periods;
use App\Modules\DataRetention\Support\RetentionMode;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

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
 * A job that deletes by age (batch 49) asks for its day and leaves out what is on hold:
 *
 *     $before = Retention::before('messages', now()->subMonths($own));
 *     Retention::free(AdLook::query(), 'messages', people: ['user_id'])->where('created_at', '<', $before)->delete();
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

    /**
     * The day before which rows of this class go: the module's own ($own), or a later one when the class is kept for a shorter time.
     * The class shortens it only once a super admin has switched the deleting on, and a new shorter period waits a day (Periods). A
     * class that is kept for the law gives a day of long ago, so nothing goes.
     */
    public static function before(string $classKey, CarbonInterface $own, ?CarbonInterface $now = null): CarbonImmutable
    {
        $own = CarbonImmutable::instance($own);
        $never = CarbonImmutable::create(1970, 1, 1, 0, 0, 0, $own->getTimezone());

        // A period of 0 or an empty one is a slip in the settings, never "delete all".
        if ($own->gt(CarbonImmutable::instance($now ?? now())->subHours(23))) {
            return $never;
        }

        $class = DataClass::query()->where('key', $classKey)->first(['id', 'end_action']);

        if ($class === null) {
            return $own;
        }

        if ($class->end_action === 'keep_for_law') {
            return $never;
        }

        $months = RetentionMode::isReal() ? Periods::of($classKey, $now) : null;
        $cut = $months === null ? $own : Periods::cut($months, $now);

        return $cut->gt($own) ? $cut->setTimezone($own->getTimezone()) : $own;
    }

    /**
     * Leaves out what a super admin put on hold (DataRetention\Support\Holds::free).
     *
     * @template T
     *
     * @param  T  $query
     * @param  list<string>  $people
     * @param  array<string, string>  $numbers
     * @return T
     */
    public static function free($query, string $classKey, ?string $business = null, array $people = [], array $numbers = [])
    {
        return Holds::free($query, $classKey, $business, $people, $numbers);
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
