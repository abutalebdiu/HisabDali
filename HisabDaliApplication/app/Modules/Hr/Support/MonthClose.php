<?php

namespace App\Modules\Hr\Support;

use App\Models\Business;
use App\Modules\Hr\Models\Employee;
use App\Modules\Hr\Models\HrAttendance;
use App\Modules\Hr\Models\HrMonth;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M79.02 Closing a month: from then on nothing in it changes, and its days are
 * kept as they were, whatever happens to weekly days off, holidays or the
 * farm's wage sheet later. The owner can open it again with a reason; payroll
 * (M79.05) refuses that once a salary of the month is approved. Added by hand (batch 18).
 */
final class MonthClose
{
    /** @throws HrException month_not_over, month_closed, month_gaps */
    public static function close(Business $business, string $month, bool $withGaps, string $userId): HrMonth
    {
        return DB::transaction(function () use ($business, $month, $withGaps, $userId) {
            $row = AttendanceWriter::lockMonth($business, $month);

            if ($row->isClosed()) {
                throw new HrException('month_closed', ['month' => self::label($month)], 'month');
            }

            if (AttendanceBook::span($month)[1] >= Employees::today()) {
                throw new HrException('month_not_over', [], 'month');
            }

            $gaps = self::gaps($business, $month);

            if (! $withGaps && array_sum($gaps) > 0) {
                throw new HrException('month_gaps', ['not_marked' => Display::number($gaps['not_marked']), 'open' => Display::number($gaps['open'])], 'with_gaps');
            }

            $days = AttendanceBook::live($business, self::people($business, $month)->modelKeys(), $month);
            $row->forceFill(['closed_at' => now(), 'closed_by' => $userId, 'totals' => array_map(fn ($all) => array_map(AttendanceBook::pack(...), $all), $days)])->save();
            Audit::record('hr.month.closed', $row, summary: __('hr_attendance.audit.closed', ['month' => $month], 'bn'), meta: ['employees' => count($days)] + $gaps, business: $business);

            return $row;
        });
    }

    /** @throws HrException month_open */
    public static function reopen(Business $business, string $month, string $reason): HrMonth
    {
        return DB::transaction(function () use ($business, $month, $reason) {
            $row = AttendanceWriter::lockMonth($business, $month);

            if (! $row->isClosed()) {
                throw new HrException('month_open', [], 'month');
            }

            // Batch 19 (M79.05): not while a salary stands on it.
            \App\Modules\Payroll\Support\PayRuns::mayReopen($business, $month);

            $row->forceFill(['closed_at' => null, 'closed_by' => null, 'totals' => null])->save();
            Audit::record('hr.month.reopened', $row, summary: __('hr_attendance.audit.reopened', ['month' => $month], 'bn'), meta: ['reason' => $reason], business: $business);

            return $row;
        });
    }

    /** Working days nobody marked, and people who came and never pressed "I am leaving". @return array{not_marked: int, open: int} */
    public static function gaps(Business $business, string $month): array
    {
        $people = self::people($business, $month)->modelKeys();
        [$from, $to] = AttendanceBook::span($month);

        return [
            'not_marked' => (int) array_sum(array_column(AttendanceBook::month($business, $people, $month), 'not_marked')),
            'open' => HrAttendance::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereBetween('day', [$from, $to])->whereNotNull('in_at')->whereNull('out_at')->count(),
        ];
    }

    /** Everybody who worked there in that month, by name. @return Collection<int, Employee>&\Illuminate\Database\Eloquent\Collection<int, Employee> */
    public static function people(Business $business, string $month, ?string $sectionId = null): \Illuminate\Database\Eloquent\Collection
    {
        return Employee::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->thereBetween(...AttendanceBook::span($month))
            ->when($sectionId, fn ($q) => $q->where('section_id', $sectionId))->with(['party', 'post', 'section'])->get()
            ->sortBy(fn (Employee $e) => $e->displayName())->values();
    }

    /** "12-2026" in the digits of the page. */
    public static function label(string $month): string
    {
        return Display::digits(substr($month, 5, 2).'-'.substr($month, 0, 4));
    }
}
