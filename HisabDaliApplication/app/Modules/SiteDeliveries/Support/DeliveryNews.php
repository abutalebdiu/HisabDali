<?php

namespace App\Modules\SiteDeliveries\Support;

use App\Models\Business;
use App\Modules\BuildGoods\Support\BuildSettings;
use App\Modules\Notifications\Support\Notify;
use App\Modules\SiteDeliveries\Models\SiteDelivery;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * M64.03 One line in the morning, in the app only: how many deliveries to
 * sites there are today and how many are over their day. Numbers only, no
 * names; no word on a day without any. A day is told once. Added by hand
 * (batch 38).
 */
final class DeliveryNews
{
    /** @return int businesses told */
    public static function run(): int
    {
        [$from, $before] = (array) BuildSettings::get('news_hours');
        $now = CarbonImmutable::now('Asia/Dhaka');

        if ($now->hour < $from || $now->hour >= $before) {
            return 0;
        }

        $today = $now->toDateString();
        $told = 0;
        $rows = DB::table('site_deliveries')->whereIn('state', [SiteDelivery::PLANNED, SiteDelivery::ON_WAY])->where('day', '<=', $today)->groupBy('business_id')->selectRaw('business_id, count(*) filter (where day = ?) as due, count(*) filter (where day < ?) as late', [$today, $today])->get();

        foreach ($rows as $row) {
            // One business that fails does not hold up the others.
            try {
                $business = Business::query()->whereNotIn('status', ['suspended', 'closed'])->whereExists(fn ($q) => $q->selectRaw('1')->from('business_modules')->whereColumn('business_modules.business_id', 'businesses.id')->where('module', 'M64')->where('enabled', true))->find($row->business_id);
                $told += $business !== null && self::tell($business, ['due' => (int) $row->due, 'late' => (int) $row->late], $today) ? 1 : 0;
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
                $texts['title'][$locale] = (string) __('site_deliveries.news.title');
                $texts['body'][$locale] = implode(' ', array_map(fn (string $k) => (string) __('site_deliveries.news.'.$k, ['n' => Display::number($counts[$k])]), array_keys(array_filter($counts))));
            }
        } finally {
            app()->setLocale($now);
        }

        return Notify::send($business, null, 'site_delivery.day', $texts + ['_dedupe' => $business->getKey().':'.$day], route('panel.site_deliveries.index', absolute: false)) > 0;
    }
}
