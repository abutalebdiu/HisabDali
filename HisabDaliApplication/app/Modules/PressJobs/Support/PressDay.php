<?php

namespace App\Modules\PressJobs\Support;

use App\Models\Business;
use App\Modules\Notifications\Support\Notify;
use App\Modules\PressJobs\Models\PressJob;
use App\Modules\PressRates\Support\PressSettings;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * M46.01 One line in the morning, in the app only, for whoever moves the jobs
 * of a press: how many are to be handed over today and how many are late. No
 * names; no word on a day without either; never an SMS. The job looks every
 * hour of the morning, a day is told once. Added by hand (batch 28).
 */
final class PressDay
{
    /** @return int businesses told */
    public static function run(): int
    {
        [$from, $before] = (array) PressSettings::get('news_hours');
        $hour = CarbonImmutable::now('Asia/Dhaka')->hour;

        if ($hour < $from || $hour >= $before) {
            return 0;
        }

        $today = PressSettings::today();
        $told = 0;
        // Ready ones still have to go out today, but are not late work.
        $rows = DB::table('press_jobs')->where('due_on', '<=', $today)->whereIn('state', [PressJob::PLANNED, PressJob::ACTIVE, PressJob::READY])
            ->groupBy('business_id')->selectRaw('business_id, count(*) filter (where due_on = ?) as today, count(*) filter (where due_on < ? and state <> ?) as late', [$today, $today, PressJob::READY])->get();

        foreach ($rows as $row) {
            // One business that fails does not hold up the others.
            try {
                $business = $row->today + $row->late === 0 ? null : Business::query()->whereNotIn('status', ['suspended', 'closed'])->find($row->business_id);
                $told += $business !== null && in_array('M46', $business->enabledModules(), true) && PressSettings::of($business)['day_notice'] && self::tell($business, (int) $row->today, (int) $row->late, $today) ? 1 : 0;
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
                $texts['title'][$locale] = (string) __('press_jobs.news.title');
                $texts['body'][$locale] = (string) __('press_jobs.news.'.$key, ['today' => Display::number($today), 'late' => Display::number($late)]);
            }
        } finally {
            app()->setLocale($now);
        }

        return Notify::send($business, null, 'press.day', $texts + ['_dedupe' => $business->getKey().':'.$day, '_push_dedupe' => $business->getKey().':press.day:'.$day], route('panel.press_jobs.index', absolute: false)) > 0;
    }
}
