<?php

namespace App\Modules\BakeOrders\Support;

use App\Models\Business;
use App\Modules\Notifications\Support\Notify;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Throwable;

/** M67.03 One line in the morning, in the app only: how many orders are needed today and tomorrow. Numbers only: no names, no sums; no word on a day without any. A day is told once. Added by hand (batch 40). */
final class OrderNews
{
    /** @return int businesses told */
    public static function run(): int
    {
        [$from, $before] = (array) OrderSettings::get('news_hours');
        $now = CarbonImmutable::now('Asia/Dhaka');

        if ($now->hour < $from || $now->hour >= $before) {
            return 0;
        }

        $days = ['today' => $now->toDateString(), 'tomorrow' => $now->addDay()->toDateString()];
        $told = 0;
        $businesses = Business::query()->whereNotIn('status', ['suspended', 'closed'])->whereIn('id', DB::table('bake_orders')->whereNull('ended_on')->whereIn('needed_on', $days)->select('business_id'))
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('business_modules')->whereColumn('business_modules.business_id', 'businesses.id')->where('module', 'M67')->where('enabled', true))->get();

        foreach ($businesses as $business) {
            // One business that fails does not hold up the others.
            try {
                $counts = array_filter(array_map(fn (string $day) => OrderBook::only(BakeOrders::query($business), OrderBook::OPEN)->where('needed_on', $day)->count(), $days));
                $told += $counts !== [] && self::tell($business, $counts, $days['today']) ? 1 : 0;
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
                $texts['title'][$locale] = (string) __('bake_orders.news.title');
                $texts['body'][$locale] = implode(' ', array_map(fn (string $k) => (string) __('bake_orders.news.'.$k, ['n' => Display::number($counts[$k])]), array_keys($counts)));
            }
        } finally {
            app()->setLocale($now);
        }

        return Notify::send($business, null, 'bake_order.day', $texts + ['_dedupe' => $business->getKey().':'.$day], route('panel.bake_orders.index', absolute: false)) > 0;
    }
}
