<?php

namespace App\Modules\TailorWork\Support;

use App\Models\Business;
use App\Modules\Notifications\Support\Notify;
use App\Modules\TailorMeasures\Support\TailorSettings;
use App\Modules\TailorOrders\Models\TailorOrder;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * M62.03 One line in the morning, in the app only, for whoever moves the work
 * along: how many trials and deliveries there are today, and how many are
 * over their day. Numbers only, no names; no word on a day without any. A day
 * is told once. Added by hand (batch 37).
 */
final class DayNews
{
    /** @return int businesses told */
    public static function run(): int
    {
        [$from, $before] = (array) TailorSettings::get('news_hours');
        $hour = CarbonImmutable::now('Asia/Dhaka')->hour;

        if ($hour < $from || $hour >= $before) {
            return 0;
        }

        $today = CarbonImmutable::now('Asia/Dhaka')->toDateString();
        $told = 0;
        $rows = DB::table('tailor_orders')->whereIn('state', TailorOrder::OPEN)->where(fn ($q) => $q->where('due_on', '<=', $today)->orWhere('trial_on', $today))->groupBy('business_id')
            ->selectRaw("business_id, count(*) filter (where due_on = ?) as due, count(*) filter (where due_on < ? and state in ('planned', 'active')) as late, count(*) filter (where trial_on = ? and exists (select 1 from tailor_pieces p where p.order_id = tailor_orders.id and p.tried_at is null and p.step in ('new', 'cut', 'sew', 'trial'))) as trials", [$today, $today, $today])->get();

        foreach ($rows as $row) {
            // One business that fails does not hold up the others.
            try {
                $business = $row->due + $row->late + $row->trials === 0 ? null : Business::query()->whereNotIn('status', ['suspended', 'closed'])->whereExists(fn ($q) => $q->selectRaw('1')->from('business_modules')->whereColumn('business_modules.business_id', 'businesses.id')->where('module', 'M62')->where('enabled', true))->find($row->business_id);
                $told += $business !== null && self::tell($business, ['trials' => (int) $row->trials, 'due' => (int) $row->due, 'late' => (int) $row->late], $today) ? 1 : 0;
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
                $texts['title'][$locale] = (string) __('tailor_work.news.title');
                $texts['body'][$locale] = implode(' ', array_map(fn (string $k) => (string) __('tailor_work.news.'.$k, ['n' => Display::number($counts[$k])]), array_keys(array_filter($counts))));
            }
        } finally {
            app()->setLocale($now);
        }

        return Notify::send($business, null, 'tailor.day', $texts + ['_dedupe' => $business->getKey().':'.$day], route('panel.tailor_work.index', absolute: false)) > 0;
    }
}
