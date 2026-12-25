<?php

namespace App\Modules\MyDays\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\Reports\Support\ReportAccess;
use Carbon\CarbonImmutable;

/**
 * M56.04 The personal calendar: one month of the English calendar with
 * special days, bills, papers and tasks, each only when the reader may see
 * it. The special days of days that are over are shown too; of the rest only
 * what is still open. It only reads. Added by hand (batch 34).
 */
final class Calendar
{
    /** Kind => what gives its rows. MyTasks is another part of M56. */
    private const FROM = [\App\Modules\MyBills\Support\Today::class, \App\Modules\MyPapers\Support\Today::class, 'App\\Modules\\MyTasks\\Support\\Today'];

    /** @return array{month: string, first: CarbonImmutable, today: string, before: ?string, after: ?string, blanks: int, days: array<string, list<array{day: string, time: ?string, title: string, url: string, late: bool, kind: string}>>} */
    public static function month(Business $business, User $user, ?string $month): array
    {
        $today = Days::today();
        $now = CarbonImmutable::parse($today)->startOfMonth();
        $first = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', (string) $month) === 1 ? CarbonImmutable::parse($month.'-01') : $now;
        // A year back and a year ahead.
        $first = $first->lt($now->subYear()) ? $now->subYear() : ($first->gt($now->addYear()) ? $now->addYear() : $first);
        $last = $first->endOfMonth()->toDateString();
        $days = [];

        for ($i = 0; $i < $first->daysInMonth; $i++) {
            $days[$first->addDays($i)->toDateString()] = [];
        }

        $rows = ReportAccess::holds($business, $user, 'home.assistant.day.view') ? self::special($business, $first) : [];

        foreach (self::FROM as $class) {
            $last >= $today && class_exists($class) && $rows = [...$rows, ...$class::rows($business, $user, $last)];
        }

        foreach ($rows as $row) {
            isset($days[$row['day']]) && $days[$row['day']][] = $row;
        }

        return ['month' => $first->format('Y-m'), 'first' => $first, 'today' => $today, 'before' => $first->gt($now->subYear()) ? $first->subMonth()->format('Y-m') : null, 'after' => $first->lt($now->addYear()) ? $first->addMonth()->format('Y-m') : null,
            // The week starts on Saturday.
            'blanks' => ($first->dayOfWeek + 1) % 7,
            'days' => array_map(function (array $rows) {
                usort($rows, fn (array $a, array $b) => [$a['time'] ?? '', $a['kind']] <=> [$b['time'] ?? '', $b['kind']]);

                return $rows;
            }, $days)];
    }

    /** Special days of that month, those that are over too. @return list<array{day: string, time: ?string, title: string, url: string, late: bool, kind: string}> */
    private static function special(Business $business, CarbonImmutable $first): array
    {
        return Days::coming($business, $first->toDateString())->filter(fn (object $d) => $d->next->format('Y-m') === $first->format('Y-m'))
            ->map(fn (object $d) => ['day' => $d->next->toDateString(), 'time' => null, 'title' => Today::title($d), 'url' => route('panel.my_days.show', $d->row), 'late' => false, 'kind' => 'day'])->values()->all();
    }
}
