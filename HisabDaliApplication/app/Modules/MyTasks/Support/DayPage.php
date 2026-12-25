<?php

namespace App\Modules\MyTasks\Support;

use App\Models\Business;
use App\Models\User;
use Carbon\CarbonImmutable;

/** M56 What stands on the page of today: late first, then today by time, then the next seven days by day. Each module gives its own rows (Support\Today::rows) and checks who may see them. Added by hand (batch 34). */
final class DayPage
{
    private const MODULES = ['MyTasks', 'MyBills', 'MyPapers', 'MyDays'];

    /** @return array{late: list<array<string, mixed>>, today: list<array<string, mixed>>, coming: array<string, list<array<string, mixed>>>} */
    public static function of(Business $b, User $u): array
    {
        $today = TaskSettings::today();
        $until = CarbonImmutable::parse($today)->addDays((int) TaskSettings::get('soon_days'))->toDateString();
        $rows = [];

        foreach (self::MODULES as $n => $module) {
            $class = 'App\\Modules\\'.$module.'\\Support\\Today';

            foreach (class_exists($class) ? $class::rows($b, $u, $until) : [] as $i => $row) {
                $rows[] = $row + ['order' => [$n, $i]];
            }
        }

        // What has a time comes at its time, what has none before it.
        usort($rows, fn (array $x, array $y) => [$x['day'], $x['time'] ?? '', $x['order']] <=> [$y['day'], $y['time'] ?? '', $y['order']]);
        $late = array_values(array_filter($rows, fn (array $r) => $r['late']));
        $rest = array_filter($rows, fn (array $r) => ! $r['late'] && $r['day'] <= $until);
        $coming = [];

        foreach ($rest as $row) {
            $row['day'] > $today && $coming[$row['day']][] = $row;
        }

        return ['late' => $late, 'today' => array_values(array_filter($rest, fn (array $r) => $r['day'] <= $today)), 'coming' => $coming];
    }

    public static function greeting(CarbonImmutable $now): string
    {
        return (string) __('my_day.greeting.'.match (true) {
            $now->hour < 4 => 'night', $now->hour < 12 => 'morning', $now->hour < 15 => 'noon', $now->hour < 18 => 'afternoon', default => 'evening',
        });
    }
}
