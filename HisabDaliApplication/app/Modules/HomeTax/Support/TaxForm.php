<?php

namespace App\Modules\HomeTax\Support;

use App\Modules\Budgets\Support\Months;
use App\Support\Display;
use Carbon\CarbonImmutable;

/**
 * M52.06 The lines of the return form as NBR printed it in 2023 (IT-11GA,
 * IT-10BB and IT-10B in one PDF), and which line each heading of a home is
 * proposed for (config hisabdali.home_tax). The lines only sort what the
 * person wrote; no tax, rate or limit is worked out anywhere. Added by hand
 * (batch 32).
 */
final class TaxForm
{
    /** IT-11GA: 1 to 10; 11 is the total. */
    public const INCOME = ['1', '2', '3', '4', '5', '6', '7', '8', '9', '10'];

    /** Money that came in and is on no line of the income: income without tax and gifts are sources in IT-10B; "ask" is not settled yet; "skip" is none of these. */
    public const INCOME_ASIDE = ['exempt', 'gift', 'ask', 'skip'];

    /** IT-10BB: 1 to 9. */
    public const COSTS = ['1', '2', '3', '4', '5', '6', '7', '8', '9'];

    /** IT-10B, line 4b: gifts, costs and losses that are not in IT-10BB. */
    public const OUT = 'out';

    /** IT-10B, lines 8 and 9. */
    public const ASSETS = ['a', 'b', 'c', 'd', 'e', 'f1', 'f2', 'f3', 'f4', 'f5', 'f6', 'g', 'h', 'i', 'j', 'k1', 'k2', 'k3', 'abroad'];

    /** IT-10B, line 6: owed to institutions, to others, other. */
    public const DEBTS = ['da', 'db', 'dc'];

    /** Something in the book that belongs on no line of assets or debts (a rounding, a thing of somebody else). */
    public const LEAVE = 'skip';

    public static function get(string $key): mixed
    {
        return config('hisabdali.home_tax.'.$key);
    }

    /** The proposed line of a heading of income or costs. */
    public static function head(string $side, string $code): string
    {
        return (string) (self::get($side)[$code] ?? self::get($side)['other']);
    }

    /** The proposed line of something of the book on the last day. */
    public static function place(string $side, string $group, string $kind): string
    {
        $map = (array) self::get($side === 'have' ? 'assets' : 'debts');

        return (string) ($map[$group.'.'.$kind] ?? $map[$group] ?? $map['other']);
    }

    // ------------------------------------------------------------------ income years, 1 July to 30 June

    /** The income year that runs today, by the year it begins in. */
    public static function yearNow(): int
    {
        $today = Months::today();

        return $today->month >= 7 ? $today->year : $today->year - 1;
    }

    public static function allowed(int $year): bool
    {
        return $year <= self::yearNow() && $year >= self::yearNow() - (int) self::get('back_years');
    }

    /** @return array{0: string, 1: string} */
    public static function days(int $year): array
    {
        return [sprintf('%04d-07-01', $year), sprintf('%04d-06-30', $year + 1)];
    }

    /** The last day of the year, or today while it runs. */
    public static function lastDay(int $year): string
    {
        return min(self::days($year)[1], Months::today()->toDateString());
    }

    /** "2026-27" */
    public static function name(int $year): string
    {
        return Display::number($year.'-'.substr((string) ($year + 1), -2));
    }

    /** "1 July 2026 to 30 June 2027" in figures. */
    public static function span(int $year): string
    {
        return (string) __('home_tax.span', array_combine(['from', 'to'], array_map(fn (string $d) => Display::date(CarbonImmutable::parse($d)), self::days($year))));
    }
}
