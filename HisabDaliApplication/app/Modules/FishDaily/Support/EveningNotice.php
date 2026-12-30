<?php

namespace App\Modules\FishDaily\Support;

use App\Models\Business;
use App\Modules\Livestock\Models\LivestockBatch;
use App\Modules\Livestock\Models\LivestockRecord;
use App\Modules\Notifications\Support\Notify;
use App\Support\Display;
use Illuminate\Support\Collection;
use Throwable;

/**
 * M85.03 In the evening, a word in the app for those who write the day, when
 * nothing of today is written for a pond with fish. Once a day, never an SMS,
 * and not on the day the fish came. A farm switches it off on the sheet. The
 * way of PoultryDaily\Support\EveningNotice. Added by hand (batch 47).
 */
final class EveningNotice
{
    public const TYPE = 'fish.evening';

    /** @return int farms told */
    public static function run(): int
    {
        $told = 0;

        Business::query()->whereNotIn('status', ['suspended', 'closed'])
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('business_modules')->whereColumn('business_modules.business_id', 'businesses.id')->where('module', 'M85')->where('enabled', true))
            ->orderBy('id')->chunkById(100, function ($businesses) use (&$told) {
                foreach ($businesses as $business) {
                    try {
                        $told += self::tell($business) ? 1 : 0;
                    } catch (Throwable $e) {
                        report($e);
                    }
                }
            });

        return $told;
    }

    public static function tell(Business $business): bool
    {
        if (! FarmChoices::of($business)['notice']) {
            return false;
        }

        $open = self::unwritten($business);

        if ($open->isEmpty()) {
            return false;
        }

        $texts = [];
        $now = app()->getLocale();

        try {
            foreach (['bn', 'en'] as $locale) {
                app()->setLocale($locale);
                $texts['title'][$locale] = __('fish_daily.notice.title');
                $texts['body'][$locale] = $open->count() === 1 ? __('fish_daily.notice.one', ['name' => $open->first()->unit->asset->name]) : __('fish_daily.notice.many', ['n' => Display::number($open->count())]);
            }
        } finally {
            app()->setLocale($now);
        }

        return Notify::send($business, null, self::TYPE, $texts + ['_dedupe' => $business->getKey().':'.FishDailySettings::today()], route('panel.fish_daily.index', absolute: false)) > 0;
    }

    /** Ponds with fish of which nothing is written today; those that got their fish today are left out. @return Collection<int, LivestockBatch> */
    public static function unwritten(Business $business): Collection
    {
        $today = FishDailySettings::today();
        $batches = Ponds::running($business)->filter(fn (LivestockBatch $b) => $b->operation->starts_on->toDateString() < $today)->values();
        $written = LivestockRecord::query()->withoutGlobalScope('business')->standing()->whereIn('livestock_batch_id', $batches->map(fn (LivestockBatch $b) => (string) $b->getKey()))->where('done_on', $today)->whereIn('kind', ['feed', 'death', 'weight', 'treatment', 'water', 'note'])->distinct()->pluck('livestock_batch_id')->map(strval(...))->flip();

        return $batches->reject(fn (LivestockBatch $b) => $written->has((string) $b->getKey()))->values();
    }
}
