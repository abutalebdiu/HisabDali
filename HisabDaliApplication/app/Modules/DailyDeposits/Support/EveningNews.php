<?php

namespace App\Modules\DailyDeposits\Support;

use App\Models\Business;
use App\Modules\Ledger\Support\Money;
use App\Modules\Notifications\Support\Notify;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Throwable;

/**
 * M38.03 One notice in the evening for those who may see the deposits: who
 * handed in nothing, who gave less, and what is owed in all. In the app
 * only, never an SMS. The job looks every hour; a business is told once a
 * day, from its own hour on (the server may have been off at that hour).
 * No word on a day on which nobody had to bring anything. Added by hand
 * (batch 22).
 */
final class EveningNews
{
    /** @return int businesses told */
    public static function run(): int
    {
        $told = 0;
        $hour = CarbonImmutable::now('Asia/Dhaka')->hour;

        Business::query()->whereNotIn('status', ['suspended', 'closed'])
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('business_modules')->whereColumn('business_modules.business_id', 'businesses.id')->where('module', 'M38')->where('enabled', true))
            ->orderBy('id')->chunkById(100, function ($businesses) use (&$told, $hour) {
                foreach ($businesses as $business) {
                    $set = DailySettings::of($business);

                    if ((int) $set['notice'] !== 1 || $hour < (int) $set['notice_hour']) {
                        continue;
                    }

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
        $day = DailySettings::today();
        DayBook::open($business, $day);
        $sums = ArrearsList::of($business->fresh(), $day)['sums'];

        if ($sums['had'] === 0) {
            return false;
        }

        $texts = [];
        $now = app()->getLocale();

        try {
            foreach (['bn', 'en'] as $locale) {
                app()->setLocale($locale);
                $texts['title'][$locale] = __('daily_arrears.notice.title');
                $texts['body'][$locale] = self::words($sums);
            }
        } finally {
            app()->setLocale($now);
        }

        return Notify::send($business, null, 'transport.evening', $texts + ['_dedupe' => $business->getKey().':'.$day], route('panel.daily_arrears.index', ['day' => $day], absolute: false)) > 0;
    }

    /** "আজ ২ জন কিছু দেননি, ৩ জন কম দিয়েছেন, মোট বাকি ৳…।" @param array<string, int> $sums */
    private static function words(array $sums): string
    {
        $who = array_filter([
            $sums['nothing'] > 0 ? trans_choice('daily_arrears.notice.nothing', $sums['nothing'], ['count' => Display::number($sums['nothing'])]) : null,
            $sums['part'] > 0 ? trans_choice('daily_arrears.notice.part', $sums['part'], ['count' => Display::number($sums['part'])]) : null,
            $sums['variable_nothing'] > 0 ? trans_choice('daily_arrears.notice.variable', $sums['variable_nothing'], ['count' => Display::number($sums['variable_nothing'])]) : null,
        ]);

        return __('daily_arrears.notice.body', ['who' => $who === [] ? __('daily_arrears.notice.all') : implode(', ', $who), 'owed' => $sums['next'] > 0 ? __('daily_arrears.notice.owed', ['amount' => Money::show($sums['next'])]) : __('daily_arrears.notice.nothing_owed')]);
    }
}
