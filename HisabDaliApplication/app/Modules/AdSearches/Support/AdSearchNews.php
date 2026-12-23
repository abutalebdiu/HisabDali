<?php

namespace App\Modules\AdSearches\Support;

use App\Models\User;
use App\Modules\AdSearches\Models\AdSearch;
use App\Modules\Classifieds\Models\Ad;
use App\Modules\Classifieds\Models\AdSms;
use App\Modules\Classifieds\Support\AdSettings;
use App\Modules\Classifieds\Support\AdSmsSender;
use App\Modules\Notifications\Support\Notify;
use App\Modules\Notifications\Support\QuietHours;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * M80.15 The job of kept searches, every five minutes: finds what is new
 * (AdSearchMatch), tells it, and lets searches end that nobody opens.
 *
 *  - a person hears of several ads in one notice in the app (ad.search): of
 *    searches "now" at most once in search_gap minutes, of searches "once a
 *    day" at search_hour (Dhaka) what was found until then;
 *  - of one ad a person hears once, whatever searches it fits, and not at
 *    all when it is gone before the notice;
 *  - an SMS only when the admin switched it on, the person asked for it, and
 *    not more than search_sms_day a day;
 *  - who did not open a search for search_days hears it search_warn days
 *    before it ends. It stays in the list and can be switched on again.
 *
 * Added by hand (batch 24).
 */
final class AdSearchNews
{
    private const HEAP = 500;

    /** What was told is kept so many days, so that no ad is told twice. */
    private const KEEP_DAYS = 180;

    /** @return array{ads: int, told: int, warned: int, ended: int} */
    public static function run(): array
    {
        if (! AdSettings::get('searches_on')) {
            AdSearchMatch::skip();

            return ['ads' => 0, 'told' => 0, 'warned' => 0, 'ended' => 0];
        }

        $done = ['ads' => AdSearchMatch::run(), 'told' => self::tell(), 'warned' => self::warn(), 'ended' => self::end()];
        DB::table('ad_search_hits')->whereNotNull('told_at')->where('found_at', '<', now()->subDays(self::KEEP_DAYS))->delete();

        return $done;
    }

    /** @return int how many people were told */
    public static function tell(): int
    {
        $told = 0;
        $last = '00000000-0000-0000-0000-000000000000';

        do {
            $people = self::due()->where('s.user_id', '>', $last)->distinct()->orderBy('s.user_id')->limit(self::HEAP)->pluck('s.user_id')->map(strval(...))->all();

            foreach ($people as $userId) {
                $last = $userId;

                try {
                    $told += self::person($userId) ? 1 : 0;
                } catch (Throwable $e) {
                    Log::warning('ad_searches.tell failed', ['user' => $userId, 'error' => $e->getMessage()]);
                }
            }
        } while (count($people) === self::HEAP);

        return $told;
    }

    // -------------------------------------------------------------- inside

    /** What waits to be told now. */
    private static function due(): Builder
    {
        $dhaka = CarbonImmutable::now('Asia/Dhaka');
        $hour = $dhaka->setTime((int) AdSettings::get('search_hour'), 0);
        $slot = ($hour->gt($dhaka) ? $hour->subDay() : $hour)->utc();

        return DB::table('ad_search_hits as h')->join('ad_searches as s', 's.id', '=', 'h.ad_search_id')->whereNull('h.told_at')->where('s.is_on', true)
            ->where(fn ($q) => $q->where(fn ($w) => $w->where('s.how', AdSearch::DAILY)->where('h.found_at', '<', $slot))
                ->orWhere(fn ($w) => $w->where('s.how', AdSearch::NOW)->whereNotExists(fn ($e) => $e->selectRaw('1')->from('ad_searches as t')->whereColumn('t.user_id', 's.user_id')
                    ->where('t.how', AdSearch::NOW)->where('t.told_at', '>', now()->subMinutes((int) AdSettings::get('search_gap'))))));
    }

    private static function person(string $userId): bool
    {
        $news = DB::transaction(function () use ($userId) {
            $rows = self::due()->where('s.user_id', $userId)->where('h.user_id', $userId)->orderBy('h.id')->lock('for update of h')->get(['h.id', 'h.ad_id', 'h.ad_search_id']);

            if ($rows->isEmpty()) {
                return null;
            }

            DB::table('ad_search_hits')->whereIn('id', $rows->pluck('id'))->update(['told_at' => now()]);
            // Heard of before through another search, gone or blocked meanwhile: nothing to tell.
            $before = DB::table('ad_search_hits')->where('user_id', $userId)->whereIn('ad_id', $rows->pluck('ad_id')->unique())->whereNotNull('told_at')->whereNotIn('id', $rows->pluck('id'))->pluck('ad_id')->all();
            $shown = Ad::query()->shown()->whereIn('ads.id', $rows->pluck('ad_id')->unique())->whereKeyNot($before)
                ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('ad_chat_blocks as b')->where(fn ($w) => $w->where(fn ($o) => $o->where('b.user_id', $userId)->whereColumn('b.by_id', 'ads.user_id'))
                    ->orWhere(fn ($o) => $o->whereColumn('b.user_id', 'ads.user_id')->where(fn ($n) => $n->whereNull('b.by_id')->orWhere('b.by_id', $userId)))))
                ->orderByDesc('ads.listed_at')->get(['ads.id', 'ads.title']);
            $rows = $rows->whereIn('ad_id', $shown->modelKeys());

            if ($rows->isEmpty()) {
                return null;
            }

            $searches = AdSearch::query()->whereKey($rows->pluck('ad_search_id')->unique())->get();
            AdSearch::query()->whereKey($searches->modelKeys())->toBase()->update(['told_at' => now()]);

            return ['key' => (string) $rows->first()->id, 'ads' => $shown, 'searches' => $searches];
        });

        if ($news === null) {
            return false;
        }

        $count = $news['ads']->count();
        $one = $news['searches']->count() === 1 ? $news['searches']->first() : null;
        self::notice($userId, 'new.'.($one === null ? 'many' : ($count === 1 ? 'one' : 'some')),
            fn (string $locale) => ['name' => (string) $one?->name, 'title' => (string) $news['ads']->first()->title, 'count' => self::digits($count, $locale), 'searches' => self::digits($news['searches']->count(), $locale)],
            'new:'.$news['key'], $one === null ? route('account.ad_searches.index', absolute: false) : route('account.ad_searches.open', $one, absolute: false));

        if ($news['searches']->contains(fn (AdSearch $s) => $s->with_sms)) {
            self::sms($userId, $count, $news['key']);
        }

        return true;
    }

    private static function sms(string $userId, int $count, string $key): void
    {
        $user = User::query()->find($userId);

        if ($user === null || $user->mobile_verified_at === null
            || AdSms::query()->where('user_id', $userId)->where('event', 'search')->where('created_at', '>=', QuietHours::dayStart(now()))->count() >= (int) AdSettings::get('search_sms_day')) {
            return;
        }

        AdSmsSender::queue($user, 'search', 'ad_search.sms', ['count' => self::digits($count, $user->locale === 'en' ? 'en' : 'bn')], $key);
    }

    /** @return int searches whose person was told that they will end */
    private static function warn(): int
    {
        $rows = AdSearch::query()->where('is_on', true)->whereNull('warned_at')->where('visited_at', '<', now()->subDays(max(0, (int) AdSettings::get('search_days') - (int) AdSettings::get('search_warn'))))
            ->orderBy('user_id')->orderBy('id')->limit(self::HEAP)->get();
        $done = 0;

        foreach ($rows->groupBy('user_id') as $userId => $of) {
            // Opened this very moment: no warning.
            $n = AdSearch::query()->whereKey($of->modelKeys())->whereNull('warned_at')->where('is_on', true)->toBase()->update(['warned_at' => now()]);
            $done += $n;
            $n === 0 || self::notice((string) $userId, 'ending.'.($of->count() === 1 ? 'one' : 'many'),
                fn (string $locale) => ['name' => (string) $of->first()->name, 'count' => self::digits($of->count(), $locale), 'days' => self::digits((int) AdSettings::get('search_warn'), $locale)],
                'ending:'.$of->first()->getKey().':'.now()->toDateString(), route('account.ad_searches.index', absolute: false));
        }

        return $done;
    }

    /** Never one whose person was not told before, also when the job did not run for some days. */
    private static function end(): int
    {
        $rows = AdSearch::query()->where('is_on', true)->where('visited_at', '<', now()->subDays((int) AdSettings::get('search_days')))->where('warned_at', '<=', now()->subDays((int) AdSettings::get('search_warn')))->limit(self::HEAP)->pluck('id')->all();

        return $rows === [] ? 0 : DB::transaction(function () use ($rows) {
            DB::table('ad_search_hits')->whereIn('ad_search_id', $rows)->whereNull('told_at')->update(['told_at' => now()]);

            return AdSearch::query()->whereKey($rows)->where('is_on', true)->whereNotNull('warned_at')->toBase()->update(['is_on' => false, 'ended_at' => now(), 'updated_at' => now()]);
        });
    }

    /** @param Closure(string): array<string, string> $fill the values in the digits of each language */
    private static function notice(string $userId, string $key, Closure $fill, string $dedupe, string $path): void
    {
        $texts = [];

        foreach (['bn', 'en'] as $locale) {
            foreach (['title', 'body'] as $part) {
                $texts[$part][$locale] = strtr((string) __('ad_search.notice.'.$key.'.'.$part, $fill($locale), $locale), '{}', '()');
            }
        }

        try {
            Notify::send(null, [$userId], 'ad.search', $texts + ['_dedupe' => mb_substr($dedupe, 0, 80)], $path);
        } catch (Throwable $e) {
            Log::warning('ad_searches.notice failed', ['about' => $key, 'error' => $e->getMessage()]);
        }
    }

    private static function digits(int $n, string $locale): string
    {
        return $locale === 'en' ? (string) $n : strtr((string) $n, ['0' => '০', '1' => '১', '2' => '২', '3' => '৩', '4' => '৪', '5' => '৫', '6' => '৬', '7' => '৭', '8' => '৮', '9' => '৯']);
    }
}
