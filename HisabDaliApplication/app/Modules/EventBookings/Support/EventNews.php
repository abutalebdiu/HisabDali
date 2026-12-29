<?php

namespace App\Modules\EventBookings\Support;

use App\Models\Business;
use App\Modules\EventBookings\Models\EventBooking;
use App\Modules\Notifications\Support\Notify;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Throwable;

/** M68.01 One line in the morning, in the app only: how many events there are today and in some days (setting, 2), and how many held dates end today. Numbers only, no names; no word on a day without any. A day is told once. Added by hand (batch 40). */
final class EventNews
{
    /** @return int businesses told */
    public static function run(): int
    {
        [$from, $before] = (array) EventSettings::get('news_hours');
        $now = CarbonImmutable::now('Asia/Dhaka');

        if ($now->hour < $from || $now->hour >= $before) {
            return 0;
        }

        $today = $now->toDateString();
        $told = 0;
        $businesses = Business::query()->whereNotIn('status', ['suspended', 'closed'])->whereIn('id', DB::table('event_bookings')->whereIn('state', [EventBooking::HELD, EventBooking::BOOKED])->where('event_on', '>=', $today)->select('business_id'))
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('business_modules')->whereColumn('business_modules.business_id', 'businesses.id')->where('module', 'M68')->where('enabled', true))->get();

        foreach ($businesses as $business) {
            // One business that fails does not hold up the others.
            try {
                $days = EventSettings::of($business)['remind_days'];
                $on = fn (string $day) => Bookings::query($business)->standing()->where('event_on', $day)->count();
                $counts = ['today' => $on($today), 'soon' => $days > 0 ? $on($now->addDays($days)->toDateString()) : 0, 'holds' => Bookings::query($business)->where('state', EventBooking::HELD)->where('held_until', $today)->count()];
                $told += array_sum($counts) > 0 && self::tell($business, $counts, $days, $today) ? 1 : 0;
            } catch (Throwable $e) {
                report($e);
            }
        }

        return $told;
    }

    /** @param array<string, int> $counts */
    private static function tell(Business $business, array $counts, int $days, string $day): bool
    {
        $texts = [];
        $now = app()->getLocale();

        try {
            foreach (['bn', 'en'] as $locale) {
                app()->setLocale($locale);
                $texts['title'][$locale] = (string) __('event_bookings.news.title');
                $texts['body'][$locale] = implode(' ', array_map(fn (string $k) => (string) __('event_bookings.news.'.$k, ['n' => Display::number($counts[$k]), 'days' => Display::number($days)]), array_keys(array_filter($counts))));
            }
        } finally {
            app()->setLocale($now);
        }

        return Notify::send($business, null, 'event.day', $texts + ['_dedupe' => $business->getKey().':'.$day], route('panel.event_bookings.list', absolute: false)) > 0;
    }
}
