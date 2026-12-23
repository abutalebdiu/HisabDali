<?php

namespace App\Modules\Depreciation\Support;

use App\Models\Business;
use App\Modules\Depreciation\Models\AssetBook;
use App\Modules\Ledger\Support\Money;
use App\Modules\Notifications\Support\Notify;
use App\Support\Display;
use Throwable;

/**
 * M33.05 One notice when a period is over and its depreciation waits: once
 * for each period, and only in the days after its last one. In the app, and
 * push; never an SMS. Nothing is posted by itself. Added by hand (batch 25).
 */
final class PeriodNews
{
    /** @return int businesses told */
    public static function run(): int
    {
        $told = 0;

        Business::query()->whereNotIn('status', ['suspended', 'closed'])
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('asset_books')->whereColumn('asset_books.business_id', 'businesses.id')->where('state', AssetBook::ACTIVE))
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
        if (DepreciationSettings::of($business)['remind'] !== 1) {
            return false;
        }

        $periods = Runs::waiting($business)['periods'];
        $last = end($periods);

        if ($last === false || $last['ends_on'] < now('Asia/Dhaka')->subDays((int) DepreciationSettings::get('news_days'))->toDateString()) {
            return false;
        }

        $texts = [];
        $now = app()->getLocale();

        try {
            foreach (['bn', 'en'] as $locale) {
                app()->setLocale($locale);
                $texts['title'][$locale] = __('depreciation.notice.title');
                $texts['body'][$locale] = trans_choice('depreciation.notice.body', count($last['rows']), ['period' => Runs::label($last['kind'], $last['starts_on'], $last['ends_on']), 'count' => Display::number(count($last['rows'])), 'amount' => Money::show($last['total'])]);
            }
        } finally {
            app()->setLocale($now);
        }

        return Notify::send($business, null, 'asset.depreciation', $texts + ['_dedupe' => $business->getKey().':'.$last['ends_on']], route('panel.depreciation.runs.index', absolute: false)) > 0;
    }
}
