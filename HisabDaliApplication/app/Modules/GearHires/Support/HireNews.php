<?php

namespace App\Modules\GearHires\Support;

use App\Models\Business;
use App\Modules\EventGears\Support\GearSettings;
use App\Modules\GearHires\Models\GearHire;
use App\Modules\Notifications\Support\Notify;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Throwable;

/** M68.05 One line in the morning, in the app only: how many times things go out today, how many should come back, how many are late. Numbers only, no names; no word on a day without any; once a day. Added by hand (batch 41). */
final class HireNews
{
    /** @return int businesses told */
    public static function run(): int
    {
        [$from, $before] = (array) GearSettings::get('news_hours');
        $now = CarbonImmutable::now('Asia/Dhaka');

        if ($now->hour < $from || $now->hour >= $before) {
            return 0;
        }

        $today = $now->toDateString();
        $told = 0;
        $businesses = Business::query()->whereNotIn('status', ['suspended', 'closed'])->whereIn('id', DB::table('gear_hires')->whereIn('state', [GearHire::PROMISED, GearHire::OUT])->select('business_id'))
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('business_modules')->whereColumn('business_modules.business_id', 'businesses.id')->where('module', 'M68')->where('enabled', true))->get();

        foreach ($businesses as $business) {
            // One business that fails does not hold up the others.
            try {
                $counts = ['out' => Hires::query($business)->where('state', GearHire::PROMISED)->where('out_on', $today)->count(), 'back' => HireList::query($business, 'out')->where('back_on', $today)->count(), 'late' => HireList::query($business, 'late')->count()];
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
                $texts['title'][$locale] = (string) __('gear_hires.news.title');
                $texts['body'][$locale] = implode(' ', array_map(fn (string $k) => (string) __('gear_hires.news.'.$k, ['n' => Display::number($counts[$k])]), array_keys(array_filter($counts))));
            }
        } finally {
            app()->setLocale($now);
        }

        return Notify::send($business, null, 'gear_hire.day', $texts + ['_dedupe' => $business->getKey().':'.$day], route('panel.gear_hires.index', absolute: false)) > 0;
    }
}
