<?php

namespace App\Modules\Repairs\Support;

use App\Models\Business;
use App\Modules\Notifications\Support\Notify;
use App\Modules\Repairs\Models\RepairTicket as T;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * M63.03 One line in the morning, in the app only, for whoever repairs: how
 * many things are due today, how many are over their day, and how many are
 * ready and not collected. Numbers only, no names; no word on a day without
 * any. A day is told once. Added by hand (batch 38).
 */
final class DayNews
{
    /** @return int businesses told */
    public static function run(): int
    {
        [$from, $before] = (array) RepairSettings::get('news_hours');
        $now = CarbonImmutable::now('Asia/Dhaka');

        if ($now->hour < $from || $now->hour >= $before) {
            return 0;
        }

        $today = $now->toDateString();
        $wait = $now->startOfDay()->subDays((int) RepairSettings::get('waits_days') - 1)->utc()->toDateTimeString();
        $told = 0;
        $rows = DB::table('repair_tickets')->whereIn('state', T::OPEN)->groupBy('business_id')
            ->selectRaw("business_id, count(*) filter (where due_on = ? and state in ('planned', 'active')) as due, count(*) filter (where due_on < ? and state in ('planned', 'active')) as late, count(*) filter (where state = 'ready' and ready_at < ?::timestamp at time zone 'UTC') as waits", [$today, $today, $wait])->get();

        foreach ($rows as $row) {
            // One business that fails does not hold up the others.
            try {
                $business = $row->due + $row->late + $row->waits === 0 ? null : Business::query()->whereNotIn('status', ['suspended', 'closed'])->whereExists(fn ($q) => $q->selectRaw('1')->from('business_modules')->whereColumn('business_modules.business_id', 'businesses.id')->where('module', 'M63')->where('enabled', true))->find($row->business_id);
                $told += $business !== null && self::tell($business, ['due' => (int) $row->due, 'late' => (int) $row->late, 'waits' => (int) $row->waits], $today) ? 1 : 0;
            } catch (Throwable $e) {
                report($e);
            }
        }

        return $told;
    }

    /** @param array<string, int> $counts */
    private static function tell(Business $business, array $counts, string $day): bool
    {
        $texts = [];
        $now = app()->getLocale();

        try {
            foreach (['bn', 'en'] as $locale) {
                app()->setLocale($locale);
                $texts['title'][$locale] = (string) __('repairs.news.title');
                $texts['body'][$locale] = implode(' ', array_map(fn (string $k) => (string) __('repairs.news.'.$k, ['n' => Display::number($counts[$k])]), array_keys(array_filter($counts))));
            }
        } finally {
            app()->setLocale($now);
        }

        return Notify::send($business, null, 'repair.day', $texts + ['_dedupe' => $business->getKey().':'.$day], route('panel.repair_work.index', absolute: false)) > 0;
    }
}
