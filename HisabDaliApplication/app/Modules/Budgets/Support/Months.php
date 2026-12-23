<?php

namespace App\Modules\Budgets\Support;

use App\Modules\CoreReports\Support\Fmt;
use App\Support\BanglaInput;
use Carbon\CarbonImmutable;

/** M23.07 Months as "2026-12", always by the calendar of Dhaka. Added by hand (batch 23). */
final class Months
{
    public static function today(): CarbonImmutable
    {
        return CarbonImmutable::now('Asia/Dhaka')->startOfDay();
    }

    public static function now(): string
    {
        return self::today()->format('Y-m');
    }

    /** "2026-12" or "২০২৬-১২" to "2026-12"; null when it is no month. */
    public static function parse(mixed $value): ?string
    {
        $value = is_string($value) ? BanglaInput::digits(trim($value)) : '';

        return is_string($value) && preg_match('/^20\d{2}-(0[1-9]|1[0-2])$/', $value) === 1 ? $value : null;
    }

    /** Can a budget be set for this month? */
    public static function inReach(string $month): bool
    {
        return $month >= self::add(self::now(), -(int) BudgetSettings::get('back_months')) && $month <= self::add(self::now(), (int) BudgetSettings::get('ahead_months'));
    }

    public static function add(string $month, int $by): string
    {
        return CarbonImmutable::parse($month.'-01')->addMonthsNoOverflow($by)->format('Y-m');
    }

    public static function first(string $month): string
    {
        return $month.'-01';
    }

    public static function last(string $month): string
    {
        return CarbonImmutable::parse($month.'-01')->endOfMonth()->toDateString();
    }

    public static function days(string $month): int
    {
        return CarbonImmutable::parse($month.'-01')->daysInMonth;
    }

    /** "ডিসেম্বর ২০২৬" */
    public static function label(string $month): string
    {
        return Fmt::month($month);
    }

    /** The full months behind the suggestion for a month: the last ones that are over, oldest first. @return list<string> */
    public static function before(string $month): array
    {
        $end = min($month, self::now());

        return array_map(fn (int $n) => self::add($end, -$n), range((int) BudgetSettings::get('average_months'), 1));
    }
}
