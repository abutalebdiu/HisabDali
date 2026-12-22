<?php

namespace App\Modules\StaffMoney\Support;

use App\Models\AuditLog;
use App\Modules\Hr\Models\Employee;
use App\Support\Audit\Audit;
use Illuminate\Support\Carbon;

/**
 * M79 (M02.05) Who looked at whose salary: one line in the change log for a
 * person, an employee and a day, without any amount; his own is not written.
 *
 *     SalaryLook::at($employee);        // a page of one employee
 *     SalaryLook::list('staff_book');   // a page or file with everybody
 *
 * Added by hand (batch 19).
 */
final class SalaryLook
{
    public static function at(Employee $employee): void
    {
        if (StaffMoneyNotices::loginOf($employee) !== (string) auth()->id()) {
            self::once('hr.salary.viewed', $employee, (string) $employee->business_id, __('staff_money.audit.viewed', ['name' => $employee->auditLabel()], 'bn'));
        }
    }

    /** @param string $page lang staff_money.pages.<page> */
    public static function list(string $page): void
    {
        self::once('hr.salary.list_viewed', null, null, __('staff_money.audit.list_viewed', ['page' => __('staff_money.pages.'.$page, [], 'bn')], 'bn'), ['page' => $page]);
    }

    /** @param array<string, mixed> $meta */
    private static function once(string $event, ?Employee $subject, ?string $businessId, string $summary, array $meta = []): void
    {
        $business = $businessId ?? \App\Support\Access\CurrentBusiness::id();
        $seen = AuditLog::query()->withoutGlobalScopes()->where('business_id', $business)->where('event', $event)->where('actor_user_id', auth()->id())
            ->when($subject, fn ($q) => $q->where('subject_id', (string) $subject->getKey()))->when($meta !== [], fn ($q) => $q->where('meta->page', $meta['page']))
            ->where('created_at', '>=', Carbon::now('Asia/Dhaka')->startOfDay()->utc())->exists();

        $seen || Audit::record($event, $subject, summary: $summary, meta: $meta, business: $business);
    }
}
