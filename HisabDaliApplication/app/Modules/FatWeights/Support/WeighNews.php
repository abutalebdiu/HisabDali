<?php

namespace App\Modules\FatWeights\Support;

use App\Models\Asset;
use App\Models\Business;
use App\Modules\FatCattle\Support\FatSettings;
use App\Modules\Livestock\Support\LivestockSettings;
use App\Modules\Notifications\Support\Notify;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * M59.03 In the app only and once after each weighing: so many days (setting)
 * have passed since the last one. Only for a farm that has animals now, wrote
 * a weight before and did not switch the notice off. Added by hand (batch 36).
 */
final class WeighNews
{
    /** @return int businesses told */
    public static function run(): int
    {
        $told = 0;

        Business::query()->whereNotIn('status', ['suspended', 'closed'])
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('business_modules')->whereColumn('business_modules.business_id', 'businesses.id')->where('module', 'M59')->where('enabled', true))
            ->orderBy('id')->chunkById(100, function ($businesses) use (&$told) {
                foreach ($businesses as $b) {
                    try {
                        $told += FatSettings::of($b)['weigh_notice'] === 1 && self::tell($b) ? 1 : 0;
                    } catch (Throwable $e) {
                        report($e);
                    }
                }
            });

        return $told;
    }

    public static function tell(Business $b): bool
    {
        $last = self::last($b);

        if ($last === null || Weights::days($last, LivestockSettings::today()) < FatSettings::of($b)['weigh_days']) {
            return false;
        }

        $texts = [];

        foreach (['bn', 'en'] as $locale) {
            $texts['title'][$locale] = (string) __('fat_cattle.notice.title', [], $locale);
            $texts['body'][$locale] = (string) __('fat_cattle.notice.body', ['day' => self::day($last, $locale)], $locale);
        }

        // One notice for each weighing that is long ago, however often this runs.
        return Notify::send($b, null, 'fat.weigh', $texts + ['_dedupe' => $b->getKey().':'.$last], route('panel.fat_weights.index', absolute: false)) > 0;
    }

    /** The last day an animal that is here was weighed: a weighing, or its first weight. */
    public static function last(Business $b): ?string
    {
        $here = fn ($q, string $key) => $q->join('livestock_units as u', 'u.id', '=', $key)->join('assets as a', 'a.id', '=', 'u.asset_id')->where('u.business_id', $b->getKey())->where('u.form', 'animal')->where('a.status', Asset::ACTIVE);
        $weighed = $here(DB::table('livestock_records as r'), 'r.livestock_unit_id')->where('r.kind', 'weight')->whereNull('r.cancelled_at')->max('r.done_on');
        $first = $here(DB::table('fat_animals as f'), 'f.livestock_unit_id')->whereNotNull('f.bought_kg')->max('u.got_on');
        $days = array_map(fn ($d) => substr((string) $d, 0, 10), array_filter([$weighed, $first]));

        return $days === [] ? null : max($days);
    }

    /** The day in the digits of the language of the notice. */
    private static function day(string $day, string $locale): string
    {
        $now = app()->getLocale();
        app()->setLocale($locale);

        try {
            return Display::date(CarbonImmutable::parse($day));
        } finally {
            app()->setLocale($now);
        }
    }
}
