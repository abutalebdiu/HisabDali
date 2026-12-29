<?php

namespace App\Modules\HotelStays\Support;

use App\Models\Business;
use App\Modules\HotelRooms\Support\HotelSettings;
use App\Modules\HotelStays\Models\HotelStay;
use App\Modules\Notifications\Support\Notify;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Throwable;

/** M69.02 One line in the morning, in the app only: how many bookings arrive and leave today, and how many should have come already. Numbers only, no names; no word on a day without any. A day is told once. Added by hand (batch 41). */
final class HotelNews
{
    /** @return int businesses told */
    public static function run(): int
    {
        [$from, $before] = (array) HotelSettings::get('news_hours');
        $now = CarbonImmutable::now('Asia/Dhaka');

        if ($now->hour < $from || $now->hour >= $before) {
            return 0;
        }

        $today = $now->toDateString();
        $told = 0;
        $businesses = Business::query()->whereNotIn('status', ['suspended', 'closed'])->whereIn('id', DB::table('hotel_stays')->whereIn('state', [HotelStay::BOOKED, HotelStay::IN])->where(fn ($q) => $q->where('arrive_on', '<=', $today)->orWhere('leave_on', $today))->select('business_id'))
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('business_modules')->whereColumn('business_modules.business_id', 'businesses.id')->where('module', 'M69')->where('enabled', true))->get();

        foreach ($businesses as $business) {
            // One business that fails does not hold up the others.
            try {
                $counts = array_filter(Arr::only(DayBoard::counts($business, $today), ['come', 'leave', 'late']));
                $told += $counts !== [] && self::tell($business, $counts, $today) ? 1 : 0;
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
                $texts['title'][$locale] = (string) __('hotel_stays.news.title');
                $texts['body'][$locale] = implode(' ', array_map(fn (string $k, int $n) => (string) __('hotel_stays.news.'.$k, ['n' => Display::number($n)]), array_keys($counts), $counts));
            }
        } finally {
            app()->setLocale($now);
        }

        return Notify::send($business, null, 'hotel.day', $texts + ['_dedupe' => $business->getKey().':'.$day], route('panel.hotel_stays.index', absolute: false)) > 0;
    }
}
