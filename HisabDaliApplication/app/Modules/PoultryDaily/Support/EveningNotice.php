<?php

namespace App\Modules\PoultryDaily\Support;

use App\Models\Business;
use App\Modules\Livestock\Models\LivestockBatch;
use App\Modules\Notifications\Support\Notify;
use App\Modules\PoultryFlocks\Support\FlockCards;
use App\Modules\PoultryFlocks\Support\Flocks;
use App\Modules\PoultryFlocks\Support\PoultrySettings;
use App\Support\Display;
use Throwable;

/**
 * M57.02 In the evening, a word in the app for those who write the day, when
 * a running flock has no line of today. Once a day, never an SMS, and not on
 * the day the chicks came. A farm switches it off on the sheet. Added by hand
 * (batch 35).
 */
final class EveningNotice
{
    public const TYPE = 'poultry.evening';

    /** @return int farms told */
    public static function run(): int
    {
        $told = 0;

        Business::query()->whereNotIn('status', ['suspended', 'closed'])
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('business_modules')->whereColumn('business_modules.business_id', 'businesses.id')->where('module', 'M57')->where('enabled', true))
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

        $today = PoultrySettings::today();
        $flocks = Flocks::running($business)->filter(fn (LivestockBatch $b) => $b->operation->starts_on->toDateString() < $today);
        $written = FlockCards::written($flocks->map(fn (LivestockBatch $b) => (string) $b->getKey())->values()->all(), $today);
        $open = $flocks->reject(fn (LivestockBatch $b) => isset($written[(string) $b->getKey()]))->values();

        if ($open->isEmpty()) {
            return false;
        }

        $texts = [];
        $now = app()->getLocale();

        try {
            foreach (['bn', 'en'] as $locale) {
                app()->setLocale($locale);
                $texts['title'][$locale] = __('poultry_daily.notice.title');
                $texts['body'][$locale] = $open->count() === 1 ? __('poultry_daily.notice.one', ['name' => Flocks::name($open->first())]) : __('poultry_daily.notice.many', ['n' => Display::number($open->count())]);
            }
        } finally {
            app()->setLocale($now);
        }

        return Notify::send($business, null, self::TYPE, $texts + ['_dedupe' => $business->getKey().':'.$today], route('panel.poultry_daily.index', absolute: false)) > 0;
    }
}
