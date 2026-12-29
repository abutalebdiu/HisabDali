<?php

namespace App\Modules\FurnitureOrders\Support;

use App\Models\Business;
use App\Modules\FurnitureOrders\Models\FurnitureOrder;
use App\Modules\Notifications\Support\Notify;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Throwable;

/** M71.01 One line in the morning, in the app only: how many orders for furniture are to be delivered today, and how many are past their day. Numbers only, no names; no word on a day without any. A day is told once. Added by hand (batch 42). */
final class DueNews
{
    /** @return int businesses told */
    public static function run(): int
    {
        [$from, $before] = (array) FurnitureSettings::get('news_hours');
        $now = CarbonImmutable::now('Asia/Dhaka');

        if ($now->hour < $from || $now->hour >= $before) {
            return 0;
        }

        $told = 0;
        $today = $now->toDateString();
        $counts = DB::table('furniture_orders')->whereIn('state', FurnitureOrder::OPEN)->where('ready_on', '<=', $today)->groupBy('business_id')
            ->selectRaw('business_id, count(*) filter (where ready_on = ?) as due, count(*) filter (where ready_on < ?) as late', [$today, $today])->get()->keyBy('business_id');
        $businesses = Business::query()->whereNotIn('status', ['suspended', 'closed'])->whereIn('id', $counts->keys())
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('business_modules')->whereColumn('business_modules.business_id', 'businesses.id')->where('module', 'M71')->where('enabled', true))->get();

        foreach ($businesses as $business) {
            // One business that fails does not hold up the others.
            try {
                $n = $counts[(string) $business->getKey()];
                $told += self::tell($business, ['due' => (int) $n->due, 'late' => (int) $n->late], $today) ? 1 : 0;
            } catch (Throwable $e) {
                report($e);
            }
        }

        return $told;
    }

    /** @param array{due: int, late: int} $n */
    private static function tell(Business $business, array $n, string $day): bool
    {
        $texts = [];
        $now = app()->getLocale();

        try {
            foreach (['bn', 'en'] as $locale) {
                app()->setLocale($locale);
                $texts['title'][$locale] = (string) __('furniture_orders.news.title');
                $texts['body'][$locale] = implode(' ', array_map(fn (string $k) => (string) __('furniture_orders.news.'.$k, ['n' => Display::number($n[$k])]), array_keys(array_filter($n))));
            }
        } finally {
            app()->setLocale($now);
        }

        return Notify::send($business, null, 'furniture.day', $texts + ['_dedupe' => $business->getKey().':'.$day], route('panel.furniture_orders.index', ['tab' => $n['late'] > 0 ? 'late' : 'open'], absolute: false)) > 0;
    }
}
