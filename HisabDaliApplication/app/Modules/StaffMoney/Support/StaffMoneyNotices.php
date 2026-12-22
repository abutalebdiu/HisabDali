<?php

namespace App\Modules\StaffMoney\Support;

use App\Modules\Hr\Models\Employee;
use App\Modules\Notifications\Support\Notify;
use App\Modules\StaffMoney\Models\StaffAdvance;
use App\Modules\StaffMoney\Models\StaffPayment;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * M79.06, M79.09 Who hears of money: those who pay (staff_money.for_office)
 * when an employee asks for an advance, and the employee with a login
 * (staff_money.for_employee). Never how much and never why. A notice that
 * fails never undoes anything. Added by hand (batch 19).
 */
final class StaffMoneyNotices
{
    public static function asked(StaffAdvance $row): void
    {
        self::send($row->employee, null, 'staff_money.for_office', 'asked', (string) $row->getKey(), $row->number, route('panel.staff_advances.show', $row, absolute: false));
    }

    /** given, refused, cancelled; nothing when they did it themselves. */
    public static function advance(StaffAdvance $row, string $key, string $userId): void
    {
        self::employee($row->employee, 'advance_'.$key, (string) $row->getKey(), $row->number, $userId);
    }

    /** paid, undone. */
    public static function payment(StaffPayment $row, string $key, string $userId): void
    {
        self::employee($row->employee, $key, (string) $row->getKey(), $row->number, $userId);
    }

    public static function loginOf(Employee $employee): ?string
    {
        $id = $employee->membership?->user_id;

        return $id === null ? null : (string) $id;
    }

    private static function employee(Employee $employee, string $key, string $subject, string $number, string $userId): void
    {
        $to = self::loginOf($employee);

        if ($to !== null && $to !== $userId) {
            self::send($employee, [$to], 'staff_money.for_employee', $key, $subject, $number, route('panel.my_salary.index', absolute: false));
        }
    }

    /** @param list<string>|null $userIds */
    private static function send(Employee $employee, ?array $userIds, string $type, string $key, string $subject, string $number, string $url): void
    {
        $texts = [];

        foreach (['bn', 'en'] as $locale) {
            $fill = ['name' => $employee->displayName(), 'number' => $locale === 'bn' ? strtr($number, array_combine(range('0', '9'), ['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯'])) : $number];
            foreach (['title', 'body'] as $part) {
                $texts[$part][$locale] = strtr((string) __('staff_money.notice.'.$key.'.'.$part, $fill, $locale), '{}', '()');
            }
        }

        try {
            Notify::send($employee->business, $userIds, $type, $texts + ['_dedupe' => $subject.':'.$key], $url);
        } catch (Throwable $e) {
            Log::warning('staff_money.notice failed', ['type' => $type, 'number' => $number, 'error' => $e->getMessage()]);
        }
    }
}
