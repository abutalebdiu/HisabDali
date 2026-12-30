<?php

namespace App\Modules\DataRetention\Support;

use App\Modules\DataRetention\Models\DataClass;
use App\Modules\DataRetention\Models\DataClassChange;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * M26.06 The period of a class that holds TODAY. An admin who makes a period
 * longer, or says "keep for the law", is obeyed at once. One who makes it
 * shorter is obeyed after wait_days (1), so a slip of the finger can be
 * taken back: until then the longest period of the last days counts. It is
 * read from the history of the class (data_class_changes), which every save
 * writes. Added by hand (batch 49).
 */
final class Periods
{
    /** Months in force for every class; null: nothing goes by a period. @return array<string, ?int> */
    public static function all(?CarbonInterface $now = null): array
    {
        $since = CarbonImmutable::instance($now ?? now())->subDays((int) RetentionSettings::get('wait_days'));
        $classes = DataClass::query()->orderBy('sort')->orderBy('key')->get();
        $before = DataClassChange::query()->whereIn('data_class_id', $classes->modelKeys())->where('created_at', '>', $since)->whereNotNull('before')
            ->get(['data_class_id', 'before'])->groupBy('data_class_id');
        $out = [];

        foreach ($classes as $class) {
            $out[$class->key] = self::longest([[$class->retention_months, $class->end_action],
                ...($before[$class->getKey()] ?? collect())->map(fn (DataClassChange $c) => [($c->before ?? [])['retention_months'] ?? null, ($c->before ?? [])['end_action'] ?? 'keep_for_law'])->all()]);
        }

        return $out;
    }

    public static function of(string $class, ?CarbonInterface $now = null): ?int
    {
        return self::all($now)[$class] ?? null;
    }

    /** Is a shorter period of this class still waiting? */
    public static function waits(DataClass $class, ?int $inForce): bool
    {
        return self::longest([[$class->retention_months, $class->end_action]]) !== $inForce;
    }

    /** Older than this has passed the period. */
    public static function cut(int $months, ?CarbonInterface $now = null): CarbonImmutable
    {
        return CarbonImmutable::instance($now ?? now())->setTimezone('Asia/Dhaka')->subMonthsNoOverflow($months);
    }

    /** @param list<array{0: ?int, 1: ?string}> $values */
    private static function longest(array $values): ?int
    {
        $most = 0;

        foreach ($values as [$months, $end]) {
            if ($months === null || ! in_array($end, ['delete', 'anonymise'], true)) {
                return null;
            }

            $most = max($most, (int) $months);
        }

        return $most > 0 ? $most : null;
    }
}
