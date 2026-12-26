<?php

namespace App\Modules\FarmerCredits\Support;

use App\Models\Business;
use App\Modules\FarmerCredits\Models\FarmerBatch;
use App\Modules\FarmerCredits\Models\FarmerFarm;
use App\Modules\Notifications\Support\Notify;
use App\Modules\Reports\Support\ModuleSwitch;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * M60.02 Collection days for the rest of the app: the common list of whom to
 * remind first (DuesPromises reads ahead()), and the one notice in the app in
 * the morning of a day (run()). Nothing is copied: the day lives in
 * farmer_batches only. Added by hand (batch 36).
 */
final class CollectDays
{
    /**
     * Farmers who are not to be reminded yet: all they owe is for batches whose day is today or still to come.
     *
     * @return array<string, array{day: string, set_at: string}> party id => the first of the days, and when a day was last set
     */
    public static function ahead(Business $b, string $today): array
    {
        // None of it counts once the shop has put the module off: nobody could see or move the days any more.
        if (! ModuleSwitch::on($b, 'M60') || ! DB::table('farmer_batches')->where('business_id', $b->getKey())->whereNotNull('collect_on')->exists()) {
            return [];
        }

        $farms = Farmers::all($b);
        $out = [];

        foreach (FarmerBook::farms($b, $farms, $today) as $id => $of) {
            $open = array_filter($of['batches'], fn (array $r) => $r['left'] > 0);

            if ($open === [] || $of['other'] > 0 || array_filter($open, fn (array $r) => in_array($r['when'], ['late', 'none'], true)) !== []) {
                continue;
            }

            $batches = array_column($open, 'batch');
            $out[(string) $farms->firstWhere('id', $id)->party_id] = ['day' => min(array_map(fn (FarmerBatch $x) => $x->collect_on->toDateString(), $batches)), 'set_at' => max(array_map(fn (FarmerBatch $x) => (string) $x->day_set_at, $batches))];
        }

        return $out;
    }

    /** @return int businesses told */
    public static function run(): int
    {
        $told = 0;

        if ((int) FarmerSettings::get('notice') !== 1) {
            return 0;
        }

        $today = Farmers::today();
        Business::query()->whereNotIn('status', ['suspended', 'closed'])
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('business_modules')->whereColumn('business_modules.business_id', 'businesses.id')->where('module', 'M60')->where('enabled', true))
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('farmer_batches')->whereColumn('farmer_batches.business_id', 'businesses.id')->where('collect_on', $today))
            ->orderBy('id')->chunkById(100, function ($businesses) use (&$told, $today) {
                foreach ($businesses as $b) {
                    try {
                        $told += self::tell($b, $today) ? 1 : 0;
                    } catch (Throwable $e) {
                        report($e);
                    }
                }
            });

        return $told;
    }

    /** One notice for all farmers of the day: how many, no name and no sum. */
    public static function tell(Business $b, string $today): bool
    {
        $farms = FarmerFarm::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->whereHas('batches', fn ($q) => $q->where('collect_on', $today))->get();
        $n = count(array_filter(FarmerBook::farms($b, $farms, $today), fn (array $of) => array_filter($of['batches'], fn (array $r) => $r['left'] > 0 && $r['batch']->collect_on?->toDateString() === $today) !== []));

        if ($n === 0) {
            return false;
        }

        $texts = [];

        foreach (['bn', 'en'] as $locale) {
            $texts['title'][$locale] = (string) __('farmer_credits.notice.title', [], $locale);
            $texts['body'][$locale] = (string) __('farmer_credits.notice.body', ['n' => $locale === 'bn' ? strtr((string) $n, array_combine(range(0, 9), mb_str_split('০১২৩৪৫৬৭৮৯'))) : $n], $locale);
        }

        return Notify::send($b, null, 'feed_shop.collect', $texts + ['_dedupe' => $b->getKey().':'.$today], route('panel.farmer_credits.index', absolute: false)) > 0;
    }
}
