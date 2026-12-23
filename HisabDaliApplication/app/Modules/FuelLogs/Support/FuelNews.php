<?php

namespace App\Modules\FuelLogs\Support;

use App\Models\Business;
use App\Modules\FuelLogs\Models\FuelFill;
use App\Modules\Notifications\Support\Notify;
use App\Modules\Vehicles\Support\Vehicles;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * M40.02 One notice a day at most (type fuel.unusual) about fills that are
 * worth comparing once more, for those who may see the fuel. In the app
 * only, never an SMS. The job looks every hour; a business is told from its
 * own hour on, each fill once. Added by hand (batch 25).
 */
final class FuelNews
{
    /** @return int businesses told */
    public static function run(): int
    {
        $told = 0;
        $hour = CarbonImmutable::now('Asia/Dhaka')->hour;
        $since = now()->subHours((int) FuelSettings::get('news_hours'));

        Business::query()->whereNotIn('status', ['suspended', 'closed'])
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('business_modules')->whereColumn('business_modules.business_id', 'businesses.id')->where('module', 'M40')->where('enabled', true))
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('fuel_fills')->whereColumn('fuel_fills.business_id', 'businesses.id')->whereNull('undone_at')->whereNull('told_at')->whereNull('checked_at')->where('fuel_fills.created_at', '>=', $since))
            ->orderBy('id')->chunkById(100, function ($businesses) use (&$told, $hour) {
                foreach ($businesses as $business) {
                    $set = FuelSettings::of($business);

                    if ($set['notice'] !== 1 || $hour < $set['notice_hour']) {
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
        return DB::transaction(function () use ($business) {
            Business::query()->whereKey($business->getKey())->lockForUpdate()->first();
            $today = FuelSettings::today();
            $since = CarbonImmutable::now()->subHours((int) FuelSettings::get('news_hours'));

            // One a day: what comes later the same evening waits for tomorrow.
            if (FuelFill::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('told_at', '>=', CarbonImmutable::parse($today, 'Asia/Dhaka')->utc())->exists()) {
                return false;
            }

            $new = array_values(array_filter(FuelWatch::open($business), fn (array $w) => ! $w['fill']->told && $w['fill']->written->greaterThanOrEqualTo($since)));

            if ($new === []) {
                return false;
            }

            FuelFill::query()->withoutGlobalScope('business')->whereIn('id', array_map(fn (array $w) => $w['fill']->id, $new))->update(['told_at' => now()]);
            $vehicles = Vehicles::query($business)->whereIn('assets.id', array_unique(array_map(fn (array $w) => $w['fill']->asset_id, $new)))->get();
            $texts = [];
            $now = app()->getLocale();

            try {
                foreach (['bn', 'en'] as $locale) {
                    app()->setLocale($locale);
                    $texts['title'][$locale] = __('fuel_logs.notice.title');
                    $texts['body'][$locale] = trans_choice('fuel_logs.notice.body', count($new), ['count' => Display::number(count($new)), 'vehicles' => $vehicles->take(3)->map(fn ($v) => Vehicles::label($v))->implode(', ')]);
                }
            } finally {
                app()->setLocale($now);
            }

            return Notify::send($business, null, 'fuel.unusual', $texts + ['_dedupe' => $business->getKey().':'.$today], route('panel.fuel_logs.index', ['show' => 'unusual'], absolute: false)) > 0;
        });
    }
}
