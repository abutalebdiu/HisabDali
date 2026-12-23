<?php

namespace App\Modules\StaffFunds\Support;

use App\Modules\StaffFunds\Models\SalaryTaxYear;
use App\Support\Audit\Audit;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * M79.10 The only writer of salary_tax_years, and which one counts. The
 * figures come from the admin (or the seeder, with their source); a year a
 * salary has used is never changed: change() makes a new version, the old
 * one stays to be read. Confirming only says who looked at the figures.
 * Added by hand (batch 26).
 */
final class TaxYears
{
    /** "2026-27" for a month or day from July 2026 to June 2027. */
    public static function of(string $monthOrDay): string
    {
        $year = (int) substr($monthOrDay, 0, 4) - ((int) substr($monthOrDay, 5, 2) < 7 ? 1 : 0);

        return $year.'-'.substr((string) ($year + 1), 2);
    }

    /** First and last month of an income year. @return array{0: string, 1: string} */
    public static function months(string $incomeYear): array
    {
        $year = (int) substr($incomeYear, 0, 4);

        return [$year.'-07', ($year + 1).'-06'];
    }

    /** @return list<string> the twelve months "2026-07" … "2027-06" */
    public static function every(string $incomeYear): array
    {
        $first = Carbon::parse(self::months($incomeYear)[0].'-01');

        return array_map(fn (int $i) => $first->copy()->addMonths($i)->format('Y-m'), range(0, 11));
    }

    public static function current(string $incomeYear): ?SalaryTaxYear
    {
        return SalaryTaxYear::query()->where('income_year', $incomeYear)->where('is_current', true)->first();
    }

    /** @param array<string, mixed> $figures SalaryTaxYearRequest::columns() @throws StaffFundException year_there */
    public static function add(array $figures): SalaryTaxYear
    {
        return DB::transaction(function () use ($figures) {
            self::lock((string) $figures['income_year']);

            if (SalaryTaxYear::query()->where('income_year', $figures['income_year'])->exists()) {
                throw new StaffFundException('year_there', [], 'income_year');
            }

            $row = new SalaryTaxYear;
            $row->forceFill($figures)->save();
            self::note('created', $row);

            return $row;
        });
    }

    /** The row itself, or a new version when a salary has used it. The year stays the same. @param array<string, mixed> $figures */
    public static function change(SalaryTaxYear $year, array $figures): SalaryTaxYear
    {
        unset($figures['income_year'], $figures['assessment_year']);

        return DB::transaction(function () use ($year, $figures) {
            self::lock((string) $year->income_year);
            $row = SalaryTaxYear::query()->whereKey($year->getKey())->lockForUpdate()->firstOrFail();

            if (! $row->is_current) {
                throw new StaffFundException('year_old', [], 'income_year');
            }

            $row->forceFill($figures);

            if (! $row->isDirty()) {
                return $row;
            }

            // Other figures: whoever confirmed the old ones has not seen these.
            $new = ['confirmed_by' => null, 'confirmed_on' => null];

            if ($row->used_at === null) {
                $row->forceFill($new)->save();
                self::note('updated', $row);

                return $row;
            }

            $fresh = (new SalaryTaxYear)->forceFill($figures + $new + $row->only(['income_year', 'assessment_year']) + ['version' => 1 + (int) SalaryTaxYear::query()->where('income_year', $row->income_year)->max('version'), 'is_current' => true]);
            SalaryTaxYear::query()->whereKey($row->getKey())->update(['is_current' => false]);
            $fresh->save();
            self::note('new_version', $fresh);

            return $fresh;
        });
    }

    /** Who looked at the figures and on what day; empty takes it back. */
    public static function confirm(SalaryTaxYear $year, ?string $by, ?string $day): void
    {
        $year->forceFill(['confirmed_by' => $by, 'confirmed_on' => $by === null ? null : $day])->save();
        self::note($by === null ? 'unconfirmed' : 'confirmed', $year);
    }

    /** @throws StaffFundException year_used */
    public static function delete(SalaryTaxYear $year): void
    {
        DB::transaction(function () use ($year) {
            self::lock((string) $year->income_year);
            $row = SalaryTaxYear::query()->whereKey($year->getKey())->lockForUpdate()->firstOrFail();

            if ($row->used_at !== null || $row->version > 1) {
                throw new StaffFundException('year_used', [], 'income_year');
            }

            $row->delete();
            self::note('deleted', $row);
        });
    }

    private static function lock(string $incomeYear): void
    {
        DB::select('select pg_advisory_xact_lock(hashtext(?))', ['salary_tax_years.'.$incomeYear]);
    }

    private static function note(string $what, SalaryTaxYear $row): void
    {
        Audit::record('platform.salary_tax_year.'.$what, $row, summary: __('salary_tax.audit.year_'.$what, ['year' => $row->auditLabel()], 'bn'), business: false);
    }
}
