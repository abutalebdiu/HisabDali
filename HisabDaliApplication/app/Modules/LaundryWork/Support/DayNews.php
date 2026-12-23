<?php

namespace App\Modules\LaundryWork\Support;

use App\Models\Business;
use App\Modules\LaundryOrders\Models\LaundryOrder;
use App\Modules\LaundryPrices\Support\LaundrySettings;
use App\Modules\LaundryPrices\Support\LaundryWords;
use App\Modules\Notifications\Support\Notify;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * M43.03 One line in the morning, in the app only, for whoever moves orders
 * through the work: how many are to be ready today and how many are over
 * their day. No names; no word on a day without either. The job looks every
 * hour of the morning, a day is told once. Added by hand (batch 27).
 */
final class DayNews
{
    /** @return int businesses told */
    public static function run(): int
    {
        [$from, $before] = (array) LaundrySettings::get('news_hours');
        $hour = CarbonImmutable::now('Asia/Dhaka')->hour;

        if ($hour < $from || $hour >= $before) {
            return 0;
        }

        $today = LaundryWords::today();
        $told = 0;
        $rows = DB::table('laundry_orders')->whereIn('state', [LaundryOrder::PLANNED, LaundryOrder::ACTIVE])->where('due_on', '<=', $today)
            ->groupBy('business_id')->selectRaw('business_id, count(*) filter (where due_on = ?) as today, count(*) filter (where due_on < ?) as late', [$today, $today])->get();

        foreach ($rows as $row) {
            // One business that fails does not hold up the others.
            try {
                $business = Business::query()->whereNotIn('status', ['suspended', 'closed'])->find($row->business_id);
                $told += $business !== null && self::tell($business, (int) $row->today, (int) $row->late, $today) ? 1 : 0;
            } catch (Throwable $e) {
                report($e);
            }
        }

        return $told;
    }

    private static function tell(Business $business, int $today, int $late, string $day): bool
    {
        $texts = [];
        $now = app()->getLocale();
        $key = match (true) {
            $late === 0 => 'today', $today === 0 => 'late', default => 'both'
        };

        try {
            foreach (['bn', 'en'] as $locale) {
                app()->setLocale($locale);
                $texts['title'][$locale] = (string) __('laundry_work.news.title');
                $texts['body'][$locale] = (string) __('laundry_work.news.'.$key, ['today' => Display::number($today), 'late' => Display::number($late)]);
            }
        } finally {
            app()->setLocale($now);
        }

        return Notify::send($business, null, 'laundry.day', $texts + ['_dedupe' => $business->getKey().':'.$day], route('panel.laundry_work.index', absolute: false)) > 0;
    }
}
