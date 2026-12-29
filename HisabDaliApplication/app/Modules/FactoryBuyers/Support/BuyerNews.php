<?php

namespace App\Modules\FactoryBuyers\Support;

use App\Models\Business;
use App\Modules\Notifications\Support\Notify;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Throwable;

/** M70.05 One line in the morning, in the app only: how many deliveries to buyers are due today and how many are late. Numbers only: no names, no sums; no word on a day without any. A day is told once. Added by hand (batch 42). */
final class BuyerNews
{
    /** @return int businesses told */
    public static function run(): int
    {
        [$from, $before] = (array) BuyerSettings::get('news_hours');
        $now = CarbonImmutable::now('Asia/Dhaka');

        if ($now->hour < $from || $now->hour >= $before) {
            return 0;
        }

        $today = $now->toDateString();
        $told = 0;
        $businesses = Business::query()->whereNotIn('status', ['suspended', 'closed'])->whereIn('id', DB::table('factory_buyer_orders')->whereNull('ended_on')->where('needed_on', '<=', $today)->select('business_id'))
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('business_modules')->whereColumn('business_modules.business_id', 'businesses.id')->where('module', 'M70')->where('enabled', true))->get();

        foreach ($businesses as $business) {
            // One business that fails does not hold up the others.
            try {
                $open = fn () => BuyerBook::only(BuyerOrders::query($business), BuyerBook::OPEN);
                $counts = array_filter(['today' => $open()->where('needed_on', $today)->count(), 'late' => $open()->where('needed_on', '<', $today)->count()]);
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
                $texts['title'][$locale] = (string) __('factory_buyers.news.title');
                $texts['body'][$locale] = implode(' ', array_map(fn (string $k) => (string) __('factory_buyers.news.'.$k, ['n' => Display::number($counts[$k])]), array_keys($counts)));
            }
        } finally {
            app()->setLocale($now);
        }

        return Notify::send($business, null, 'factory.buyer_due', $texts + ['_dedupe' => $business->getKey().':'.$day], route('panel.factory_buyers.due', absolute: false)) > 0;
    }
}
