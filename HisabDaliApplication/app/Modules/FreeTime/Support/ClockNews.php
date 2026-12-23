<?php

namespace App\Modules\FreeTime\Support;

use App\Models\Business;
use App\Modules\FreeTime\Models\FreeClock;
use App\Modules\Notifications\Support\Notify;
use Illuminate\Support\Facades\DB;
use Throwable;

/** M47.01 A clock that runs longer than clock_hours: the person is asked once, in the app only, without the name of the project. Added by hand (batch 29). */
final class ClockNews
{
    /** @return int people told */
    public static function run(): int
    {
        $told = 0;

        foreach (Clocks::forgotten() as $clock) {
            try {
                $told += self::tell($clock) ? 1 : 0;
            } catch (Throwable $e) {
                report($e);
            }
        }

        return $told;
    }

    private static function tell(FreeClock $clock): bool
    {
        $business = Business::query()->find($clock->business_id);
        $user = $clock->membership?->user_id;

        return DB::transaction(function () use ($clock, $business, $user) {
            // Marked first: a run beside this one does not tell it again.
            if (FreeClock::query()->withoutGlobalScope('business')->whereKey($clock->getKey())->whereNull('told_at')->update(['told_at' => now()]) === 0 || $business === null || $user === null) {
                return false;
            }

            $texts = [];

            foreach (['bn', 'en'] as $locale) {
                $texts['title'][$locale] = __('free_time.notice.title', [], $locale);
                $texts['body'][$locale] = __('free_time.notice.body', [], $locale);
            }

            return Notify::send($business, [(string) $user], 'freelance.clock_open', $texts + ['_dedupe' => (string) $clock->getKey()], route('panel.free_time.index', absolute: false)) > 0;
        });
    }
}
