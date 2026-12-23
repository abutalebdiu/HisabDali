<?php

namespace App\Modules\PriceBoard\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\MarketPrices\Support\MarketNow;
use App\Modules\MarketPrices\Support\PriceNow;
use App\Modules\MarketPrices\Support\PriceUnits;
use App\Modules\Notifications\Support\Notify;
use App\Modules\PriceBoard\Models\PriceWatch;
use App\Modules\Reports\Support\ReportAccess;
use App\Support\Display;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * M29.02 News of followed prices, once an evening (setting news_hour): the
 * price moved by the percent the person chose since the one the person knows,
 * or it reached a typed sum. One notice a day for a person, all in it, in the
 * app only. A price that is some days old is no news, and one that comes from
 * another area than before is only the new start. Added by hand (batch 25).
 */
final class WatchNews
{
    private const HEAP = 500;

    /** Lines in one notice; the rest is counted. */
    private const LINES = 3;

    /** Called every hour. */
    public static function hourly(): int
    {
        return Carbon::now('Asia/Dhaka')->hour === BoardSettings::get('news_hour') ? self::run() : 0;
    }

    /** @return int people who were told */
    public static function run(): int
    {
        if (! BoardSettings::get('news_on')) {
            return 0;
        }

        $told = 0;
        $last = '00000000-0000-0000-0000-000000000000';

        do {
            $people = PriceWatch::query()->where('news_on', true)->where('user_id', '>', $last)->distinct()->orderBy('user_id')->limit(self::HEAP)->pluck('user_id')->map(strval(...))->all();

            foreach ($people as $userId) {
                $last = $userId;

                try {
                    $told += DB::transaction(fn () => self::person($userId)) ? 1 : 0;
                } catch (Throwable $e) {
                    Log::warning('price_board.news failed', ['user' => $userId, 'error' => $e->getMessage()]);
                }
            }
        } while (count($people) === self::HEAP);

        return $told;
    }

    private static function person(string $userId): bool
    {
        $user = User::query()->find($userId);
        $watches = PriceWatch::query()->with(['subject', 'market'])->where('user_id', $userId)->orderByRaw('told_at nulls first')->orderBy('id')->lockForUpdate()->get();
        $today = Carbon::now('Asia/Dhaka')->startOfDay();

        if ($user === null || $watches->contains(fn (PriceWatch $w) => $w->told_at !== null && $w->told_at->gte($today))) {
            return false;
        }

        // Somebody in two businesses hears of one of them today, of the other one tomorrow.
        foreach ($watches->where('news_on', true)->groupBy('business_id') as $businessId => $of) {
            $business = Business::query()->find($businessId);

            if ($business === null || ! ReportAccess::holds($business, $user, 'agri.market.watch.manage')) {
                continue;
            }

            $news = [];

            foreach ($of as $watch) {
                if (($line = self::look($watch, $business)) !== null) {
                    $news[] = $line;
                }
            }

            if ($news !== [] && self::tell($business, $user, $news, $today->toDateString())) {
                PriceWatch::query()->whereKey(array_map(fn (array $n) => $n['watch']->getKey(), $news))->update(['told_at' => now()]);

                return true;
            }
        }

        return false;
    }

    /** @return ?array{watch: PriceWatch, now: PriceNow|MarketNow, was: ?int, why: string} */
    private static function look(PriceWatch $watch, Business $business): ?array
    {
        if ($watch->subject === null || ! $watch->subject->is_active) {
            return null;
        }

        $now = Watches::price($watch, $business);

        // Nothing told, nothing new, or too old to be news.
        if ($now === null || $now->ageDays > BoardSettings::get('news_age_days') || ($watch->seen_day !== null && $now->day <= $watch->seen_day->toDateString() && $now->middle === $watch->seen_milli)) {
            return null;
        }

        $was = $watch->seen_milli;
        [$above, $below] = [$watch->above_hit, $watch->below_hit];
        $first = $was === null || $watch->seen_area !== Watches::area($now);
        $moved = ! $first && abs($now->middle - $was) * 100 >= $watch->percent * $was;
        $aboveNow = $watch->above_milli !== null && $now->middle >= $watch->above_milli;
        $belowNow = $watch->below_milli !== null && $now->middle <= $watch->below_milli;
        $why = match (true) {
            $aboveNow && ! $above => 'above', $belowNow && ! $below => 'below', $moved => $now->middle > $was ? 'up' : 'down', default => null
        };

        if ($why === null) {
            // Small steps add up: the known price stays until there was news, only the start and the sides are kept.
            $first ? Watches::see($watch, $now) : $watch->forceFill(['above_hit' => $aboveNow, 'below_hit' => $belowNow]);
            $watch->save();

            return null;
        }

        Watches::see($watch, $now);
        $watch->save();

        return ['watch' => $watch, 'now' => $now, 'was' => $first ? null : $was, 'why' => $why];
    }

    /** @param list<array{watch: PriceWatch, now: PriceNow|MarketNow, was: ?int, why: string}> $news */
    private static function tell(Business $business, User $user, array $news, string $day): bool
    {
        $texts = [];
        $page = app()->getLocale();

        try {
            foreach (['bn', 'en'] as $locale) {
                app()->setLocale($locale);
                $lines = array_map(self::line(...), array_slice($news, 0, self::LINES));

                if (count($news) > self::LINES) {
                    $lines[] = (string) __('price_board.notice.more', ['count' => Display::number(count($news) - self::LINES)]);
                }

                $texts['title'][$locale] = (string) __('price_board.notice.title');
                $texts['body'][$locale] = strtr(implode(' ', $lines), '{}', '()');
            }
        } finally {
            app()->setLocale($page);
        }

        $url = count($news) === 1 ? route('panel.market_prices.show', $news[0]['watch']->price_subject_id, absolute: false) : route('panel.market_prices.watches', absolute: false);

        return Notify::send($business, [(string) $user->getKey()], 'market.price', $texts + ['_dedupe' => $day], $url) > 0;
    }

    /** @param array{watch: PriceWatch, now: PriceNow|MarketNow, was: ?int, why: string} $n */
    private static function line(array $n): string
    {
        $watch = $n['watch'];
        $unit = $watch->unit;

        return (string) __('price_board.notice.'.$n['why'], [
            'name' => $watch->subject->label(), 'place' => $watch->market?->label() ?? __('price_board.notice.around'), 'unit' => PriceUnits::label($unit, true),
            'price' => PriceUnits::money($n['now']->middle, $unit), 'percent' => $n['was'] === null ? '' : Words::percent(($n['now']->middle - $n['was']) * 100 / $n['was']),
            'mark' => PriceUnits::money((int) ($n['why'] === 'below' ? $watch->below_milli : $watch->above_milli), $unit),
        ]);
    }
}
