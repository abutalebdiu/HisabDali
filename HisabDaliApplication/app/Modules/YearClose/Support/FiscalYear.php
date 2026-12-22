<?php

namespace App\Modules\YearClose\Support;

use App\Models\Business;
use App\Modules\Ledger\Support\LedgerSettings;
use App\Support\Access\CurrentBusiness;
use Carbon\CarbonImmutable;

/**
 * M13.20 The fiscal year of a business. Its first month is a setting of the
 * business (businesses.fiscal_start_month); empty is the setting of the
 * software (hisabdali.ledger.fiscal_year_start_month, July). Every "this
 * fiscal year" of the software asks here: LedgerReport::fiscalYearStart,
 * ProfitPeriod::fyStart, ReportPeriod and QuestionPeriods.
 *
 *     FiscalYear::start('2027-03-10');                   // of the business that is open: 2026-07-01
 *     FiscalYear::of('2027-03-10', $business);           // ['name' => '2026-27', 'starts_on' => …, 'ends_on' => '2027-06-30']
 *
 * With no business given, the business open in the panel counts; with none
 * open (admin pages, the list of all my businesses, jobs) the setting of the
 * software does. The YY in the numbers of papers (SA-26-…) stays on the
 * software's setting: phones make such numbers too, and a series may not
 * change under them. Added by hand (batch 21).
 */
final class FiscalYear
{
    /** First month, 1 to 12. */
    public static function month(?Business $business = null): int
    {
        $business ??= CurrentBusiness::get();
        $month = (int) ($business?->getAttribute('fiscal_start_month') ?: LedgerSettings::get('fiscal_year_start_month'));

        return $month >= 1 && $month <= 12 ? $month : 7;
    }

    /** First day (Y-m-d) of the year that holds the day. */
    public static function start(string $day, ?Business $business = null): string
    {
        $d = CarbonImmutable::parse($day);
        $month = self::month($business);

        return sprintf('%04d-%02d-01', $d->month >= $month ? $d->year : $d->year - 1, $month);
    }

    /** Last day of the year that begins on the day: the day before the same day a year later (29 February too). */
    public static function end(string $startsOn): string
    {
        return CarbonImmutable::parse($startsOn)->addYearNoOverflow()->subDay()->toDateString();
    }

    /** @return array{name: string, starts_on: string, ends_on: string} */
    public static function of(string $day, ?Business $business = null): array
    {
        $start = self::start($day, $business);

        return ['name' => self::name($start), 'starts_on' => $start, 'ends_on' => self::end($start)];
    }

    /** "2026-27", or "2026" for a year that begins in January. */
    public static function name(string $startsOn): string
    {
        $year = (int) substr($startsOn, 0, 4);

        return substr($startsOn, 5, 2) === '01' ? (string) $year : $year.'-'.substr((string) ($year + 1), -2);
    }
}
