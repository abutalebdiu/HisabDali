<?php

namespace App\Modules\FactoryOrders\Support;

use App\Models\Business;
use App\Modules\FactoryGoods\Support\FactorySettings;
use App\Modules\FactoryOrders\Models\FactoryOrder;
use App\Modules\Notifications\Support\Notify;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * M70.02 One line in the morning, in the app only: how many production orders
 * are past their day and still open. A number only, no names; no word on a day
 * without any. A day is told once. Added by hand (batch 41).
 */
final class LateNews
{
    /** @return int businesses told */
    public static function run(): int
    {
        [$from, $before] = (array) FactorySettings::get('news_hours');
        $now = CarbonImmutable::now('Asia/Dhaka');

        if ($now->hour < $from || $now->hour >= $before) {
            return 0;
        }

        $told = 0;
        $today = $now->toDateString();
        $counts = DB::table('factory_orders')->whereIn('state', FactoryOrder::OPEN)->where('ready_on', '<', $today)->groupBy('business_id')->selectRaw('business_id, count(*) as n')->pluck('n', 'business_id');
        $businesses = Business::query()->whereNotIn('status', ['suspended', 'closed'])->whereIn('id', $counts->keys())
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('business_modules')->whereColumn('business_modules.business_id', 'businesses.id')->where('module', 'M70')->where('enabled', true))->get();

        foreach ($businesses as $business) {
            // One business that fails does not hold up the others.
            try {
                $told += self::tell($business, (int) $counts[(string) $business->getKey()], $today) ? 1 : 0;
            } catch (Throwable $e) {
                report($e);
            }
        }

        return $told;
    }

    private static function tell(Business $business, int $late, string $day): bool
    {
        $texts = [];
        $now = app()->getLocale();

        try {
            foreach (['bn', 'en'] as $locale) {
                app()->setLocale($locale);
                $texts['title'][$locale] = (string) __('factory_orders.news.title');
                $texts['body'][$locale] = (string) __('factory_orders.news.late', ['n' => Display::number($late)]);
            }
        } finally {
            app()->setLocale($now);
        }

        return Notify::send($business, null, 'factory.late', $texts + ['_dedupe' => $business->getKey().':'.$day], route('panel.factory_orders.index', ['show' => 'late'], absolute: false)) > 0;
    }
}
