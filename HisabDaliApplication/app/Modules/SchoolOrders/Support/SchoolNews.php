<?php

namespace App\Modules\SchoolOrders\Support;

use App\Models\Business;
use App\Modules\Notifications\Support\Notify;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * M66.03 One line in the morning, in the app only: how many orders of schools
 * are needed in the next days and how many are over their day. Numbers only,
 * no names; no word on a day without any. A day is told once. Added by hand
 * (batch 39).
 */
final class SchoolNews
{
    /** @return int businesses told */
    public static function run(): int
    {
        [$from, $before] = (array) SchoolSettings::get('news_hours');
        $now = CarbonImmutable::now('Asia/Dhaka');

        if ($now->hour < $from || $now->hour >= $before) {
            return 0;
        }

        $today = $now->toDateString();
        $soon = $now->addDays((int) SchoolSettings::get('soon_days'))->toDateString();
        $told = 0;
        $businesses = Business::query()->whereNotIn('status', ['suspended', 'closed'])->whereIn('id', DB::table('school_orders')->whereNull('ended_on')->where('needed_by', '<=', $soon)->select('business_id'))
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('business_modules')->whereColumn('business_modules.business_id', 'businesses.id')->where('module', 'M66')->where('enabled', true))->get();

        foreach ($businesses as $business) {
            // One business that fails does not hold up the others.
            try {
                $days = OrderBook::only(SchoolOrders::query($business), OrderBook::DELIVER)->where('needed_by', '<=', $soon)->pluck('needed_by')->map(fn ($d) => substr((string) $d, 0, 10));
                $counts = ['soon' => $days->filter(fn (string $d) => $d >= $today)->count(), 'late' => $days->filter(fn (string $d) => $d < $today)->count()];
                $told += array_sum($counts) > 0 && self::tell($business, $counts, $today) ? 1 : 0;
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
                $texts['title'][$locale] = (string) __('school_orders.news.title');
                $texts['body'][$locale] = implode(' ', array_map(fn (string $k) => (string) __('school_orders.news.'.$k, ['n' => Display::number($counts[$k]), 'days' => Display::number(SchoolSettings::get('soon_days'))]), array_keys(array_filter($counts))));
            }
        } finally {
            app()->setLocale($now);
        }

        return Notify::send($business, null, 'school_order.day', $texts + ['_dedupe' => $business->getKey().':'.$day], route('panel.school_orders.index', absolute: false)) > 0;
    }
}
