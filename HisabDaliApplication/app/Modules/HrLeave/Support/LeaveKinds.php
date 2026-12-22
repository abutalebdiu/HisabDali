<?php

namespace App\Modules\HrLeave\Support;

use App\Models\Business;
use App\Modules\HrLeave\Models\HrLeaveKind;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M79.03 The usual kinds of leave, written once for a business when leave is
 * opened for the first time, from config('hisabdali.leave.kinds'). They are
 * only a start (Labour Act 2006, not checked by a lawyer); the owner changes
 * them, and one deleted does not come back. Added by hand (batch 19).
 */
final class LeaveKinds
{
    /** Starting values; days as whole days. name: lang hr_leave.start_kinds.<key>. */
    public const START = [
        // s.115: 10 days a year with pay, not kept.
        'casual' => ['paid' => true, 'days_a_year' => 10, 'part_year' => true],
        // s.116: 14 days a year with pay, not kept.
        'sick' => ['paid' => true, 'days_a_year' => 14, 'paper_after' => 2],
        // s.117: a day for every 18 days of work, after a year; kept up to 60 days (a shop or office; a factory 40).
        'annual' => ['paid' => true, 'worked_days' => 18, 'after_months' => 12, 'carry' => true, 'carry_most' => 60],
        // s.46: 120 days, days off in between counted.
        'maternity' => ['paid' => true, 'days_a_year' => 120, 'most_at_once' => 120, 'half_days' => false, 'count_off' => true],
        'unpaid' => ['paid' => false],
    ];

    public static function ensure(Business $business): void
    {
        if (self::made($business)) {
            return;
        }

        DB::transaction(function () use ($business) {
            $row = Business::query()->whereKey($business->getKey())->lockForUpdate()->firstOrFail();

            if (! self::made($row)) {
                foreach ((array) config('hisabdali.leave.kinds', self::START) as $key => $values) {
                    $name = (string) __('hr_leave.start_kinds.'.$key);

                    if (! HrLeaveKind::query()->withoutGlobalScope('business')->where('business_id', $row->getKey())->where('name', $name)->exists()) {
                        (new HrLeaveKind)->forceFill(['business_id' => $row->getKey(), 'name' => $name] + (array) $values)->save();
                    }
                }

                LeaveSettings::write($row, ['kinds_made' => 1]);
            }

            $business->setRawAttributes($row->getAttributes(), true);
        });
    }

    /** @return Collection<int, HrLeaveKind> */
    public static function of(Business $business, bool $onlyActive = true): Collection
    {
        return HrLeaveKind::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->when($onlyActive, fn ($q) => $q->where('active', true))
            ->orderByDesc('paid')->orderBy('created_at')->orderBy('name')->get();
    }

    private static function made(Business $business): bool
    {
        return (bool) (((array) (($business->settings ?? [])['leave'] ?? []))['kinds_made'] ?? false);
    }
}
