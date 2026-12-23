<?php

namespace App\Modules\ChargingGarage\Support;

use App\Models\Business;
use App\Modules\Budgets\Support\Months;
use App\Modules\Notifications\Support\Notify;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Throwable;

/** M40.04 One notice a month (type charging.unbilled) when customers who pay by the month have no bill for the month that is over, from the day the business chose. In the app only, never an SMS. Added by hand (batch 26). */
final class ChargingNews
{
    /** @return int businesses told */
    public static function run(): int
    {
        $told = 0;
        $month = Months::add(Months::now(), -1);

        Business::query()->whereNotIn('status', ['suspended', 'closed'])
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('business_modules')->whereColumn('business_modules.business_id', 'businesses.id')->where('module', 'M40')->where('enabled', true))
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('charging_vehicles')->whereColumn('charging_vehicles.business_id', 'businesses.id')->whereNotNull('charging_vehicles.party_id'))
            ->orderBy('id')->chunkById(100, function ($businesses) use (&$told, $month) {
                foreach ($businesses as $business) {
                    try {
                        $told += self::tell($business, $month) ? 1 : 0;
                    } catch (Throwable $e) {
                        report($e);
                    }
                }
            });

        return $told;
    }

    public static function tell(Business $business, string $month): bool
    {
        $set = ChargingSettings::of($business);

        if ($set['notice'] !== 1 || CarbonImmutable::now('Asia/Dhaka')->day < $set['notice_day'] || ($count = MonthBills::waitingCount($business, $month)) === 0) {
            return false;
        }

        $texts = [];
        $now = app()->getLocale();

        try {
            foreach (['bn', 'en'] as $locale) {
                app()->setLocale($locale);
                $texts['title'][$locale] = __('charging.notice.title');
                $texts['body'][$locale] = trans_choice('charging.notice.body', $count, ['count' => Display::number($count), 'month' => Months::label($month)]);
            }
        } finally {
            app()->setLocale($now);
        }

        return Notify::send($business, null, 'charging.unbilled', $texts + ['_dedupe' => $business->getKey().':'.$month], route('panel.charging.bills', ['month' => $month], absolute: false)) > 0;
    }
}
