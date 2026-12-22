<?php

namespace App\Modules\HrLeave\Support;

use App\Modules\Hr\Models\Employee;
use App\Modules\HrLeave\Models\HrLeave;
use App\Modules\Notifications\Support\Notify;
use App\Support\Display;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * M79.03 Who hears of a leave: those who decide (leave.for_office) when an
 * employee asks, and the employee with a login (leave.for_employee) of what
 * the office did. The kind, the reason and the note are never in it. A
 * notice that fails never undoes anything. Added by hand (batch 19).
 */
final class LeaveNotices
{
    public static function asked(HrLeave $leave): void
    {
        self::send($leave, null, 'leave.for_office', 'asked', route('panel.hr_leave.show', $leave, absolute: false));
    }

    public static function withdrawn(HrLeave $leave): void
    {
        self::send($leave, null, 'leave.for_office', 'withdrawn', route('panel.hr_leave.show', $leave, absolute: false));
    }

    /** approved, refused, cancelled; nothing when they did it themselves. */
    public static function decided(HrLeave $leave, string $userId): void
    {
        $to = self::loginOf($leave->employee);

        if ($to !== null && $to !== $userId) {
            self::send($leave, [$to], 'leave.for_employee', $leave->state, route('panel.my_leave.index', absolute: false));
        }
    }

    public static function loginOf(?Employee $employee): ?string
    {
        $id = $employee?->membership?->user_id;

        return $id === null ? null : (string) $id;
    }

    /** @param list<string>|null $userIds */
    private static function send(HrLeave $leave, ?array $userIds, string $type, string $key, string $url): void
    {
        $texts = [];
        $now = app()->getLocale();

        foreach (['bn', 'en'] as $locale) {
            app()->setLocale($locale);
            $fill = ['name' => $leave->employee->displayName(), 'from' => Display::date(Carbon::parse($leave->from_day)), 'to' => Display::date(Carbon::parse($leave->to_day))];
            foreach (['title', 'body'] as $part) {
                $texts[$part][$locale] = strtr((string) __('hr_leave.notice.'.$key.'.'.$part, $fill, $locale), '{}', '()');
            }
        }

        app()->setLocale($now);

        try {
            Notify::send($leave->employee->business, $userIds, $type, $texts + ['_dedupe' => $leave->getKey().':'.$key], $url);
        } catch (Throwable $e) {
            Log::warning('hr_leave.notice failed', ['type' => $type, 'leave' => $leave->number, 'error' => $e->getMessage()]);
        }
    }
}
