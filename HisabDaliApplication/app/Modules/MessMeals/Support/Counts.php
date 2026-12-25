<?php

namespace App\Modules\MessMeals\Support;

use App\Models\Business;
use App\Modules\Mess\Support\Mess;
use App\Modules\Mess\Support\MessSettings;
use App\Modules\MessMeals\Models\MessCount;
use App\Modules\MessMeals\Models\MessDay;
use App\Support\Audit\Audit;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * M54.02 What one meal of each kind counts (morning ½ at the start; 0 = the
 * mess has no such meal), always for a whole month. A change counts from the
 * next month on, or from this one while no day of it is checked, and months
 * gone by keep what held then. Added by hand (batch 33).
 */
final class Counts
{
    /** The month of the row that keeps what held before the first change. */
    private const BEFORE = '2000-01';

    /** What a meal may count, in hundredths. */
    public const VALUES = [0, 50, 100, 150, 200];

    /** @return array{breakfast: int, lunch: int, dinner: int} */
    public static function of(Business $business, string $month): array
    {
        $row = MessCount::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('month', '<=', $month)->orderByDesc('month')->first();

        return self::clean($row?->counts ?? (array) MessSettings::of($business)['counts']);
    }

    /** The kinds this mess has in a month. @return list<string> */
    public static function kinds(Business $business, string $month): array
    {
        return array_keys(array_filter(self::of($business, $month)));
    }

    /** The first month a change made now holds for. */
    public static function nextChange(Business $business): string
    {
        $month = Mess::thisMonth();
        [$from, $until] = Mess::days($month);
        $begun = MessDay::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereBetween('day', [$from, $until])->exists() || Meals::closed($business, $month);

        return $begun ? CarbonImmutable::parse($from)->addMonth()->format('Y-m') : $month;
    }

    /** @param array<string, int> $counts @return string the month from which it holds */
    public static function set(Business $business, array $counts, ?string $userId): string
    {
        $counts = self::clean($counts);

        if (array_sum($counts) === 0 || array_diff($counts, self::VALUES) !== []) {
            throw new \App\Modules\Mess\Support\MessException('mess_meals.errors.counts', 'counts');
        }

        return DB::transaction(function () use ($business, $counts, $userId) {
            Mess::lock($business);
            $month = self::nextChange($business);

            if ($counts === self::of($business, $month)) {
                return $month;
            }

            $rows = MessCount::query()->withoutGlobalScope('business')->where('business_id', $business->getKey());
            (clone $rows)->exists() || self::keep($business, self::BEFORE, self::of($business, $month), $userId);
            self::keep($business, $month, $counts, $userId);
            Audit::record('home.mess.meal.counts', $business, summary: __('mess_meals.audit.counts', ['month' => $month], 'bn'), business: $business);

            return $month;
        });
    }

    /** @param array<string, int> $counts */
    private static function keep(Business $business, string $month, array $counts, ?string $userId): void
    {
        $row = MessCount::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('month', $month)->first() ?? new MessCount;
        $row->forceFill(['business_id' => $business->getKey(), 'month' => $month, 'counts' => $counts, 'created_by' => $userId])->save();
    }

    /** @return array{breakfast: int, lunch: int, dinner: int} */
    private static function clean(array $counts): array
    {
        return ['breakfast' => max(0, (int) ($counts['breakfast'] ?? 0)), 'lunch' => max(0, (int) ($counts['lunch'] ?? 0)), 'dinner' => max(0, (int) ($counts['dinner'] ?? 0))];
    }
}
