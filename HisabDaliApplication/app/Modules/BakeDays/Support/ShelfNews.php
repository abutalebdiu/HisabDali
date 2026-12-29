<?php

namespace App\Modules\BakeDays\Support;

use App\Models\Business;
use App\Modules\BakeGoods\Support\BakeSettings;
use App\Modules\Notifications\Support\Notify;
use App\Modules\Stock\Support\Stores;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * M67.02 One line in the morning, in the app only: how many goods are past
 * their days by the estimate of the shelf. A number only, no names; no word on
 * a day without any. A day is told once. Added by hand (batch 40).
 */
final class ShelfNews
{
    /** @return int businesses told */
    public static function run(): int
    {
        [$from, $before] = (array) BakeSettings::get('news_hours');
        $now = CarbonImmutable::now('Asia/Dhaka');

        if ($now->hour < $from || $now->hour >= $before) {
            return 0;
        }

        $told = 0;
        $businesses = Business::query()->whereNotIn('status', ['suspended', 'closed'])->whereIn('id', DB::table('bake_goods')->whereNotNull('shelf_days')->select('business_id'))
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('business_modules')->whereColumn('business_modules.business_id', 'businesses.id')->where('module', 'M67')->where('enabled', true))->get();

        foreach ($businesses as $business) {
            // One business that fails does not hold up the others.
            try {
                $past = Shelf::counts($business, (string) Stores::ensureDefault($business)->getKey())['past'];
                $told += $past > 0 && self::tell($business, $past, $now->toDateString()) ? 1 : 0;
            } catch (Throwable $e) {
                report($e);
            }
        }

        return $told;
    }

    private static function tell(Business $business, int $past, string $day): bool
    {
        $texts = [];
        $now = app()->getLocale();

        try {
            foreach (['bn', 'en'] as $locale) {
                app()->setLocale($locale);
                $texts['title'][$locale] = (string) __('bake_days.news.title');
                $texts['body'][$locale] = (string) __('bake_days.news.past', ['n' => Display::number($past)]);
            }
        } finally {
            app()->setLocale($now);
        }

        return Notify::send($business, null, 'bakery.shelf', $texts + ['_dedupe' => $business->getKey().':'.$day], route('panel.bake_days.shelf', absolute: false)) > 0;
    }
}
