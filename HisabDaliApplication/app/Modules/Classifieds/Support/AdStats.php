<?php

namespace App\Modules\Classifieds\Support;

use App\Models\User;
use App\Modules\Classifieds\Models\Ad;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * M80.09 How often an ad was seen and somebody got in touch, by the day in
 * Dhaka: the only place that writes ad_days. No name is kept here. The
 * poster's own looks and machines are not counted. A figure that cannot be
 * written never stops the page. Added by hand (batch 20).
 */
final class AdStats
{
    public const WHAT = ['views', 'numbers', 'chats', 'offers', 'calls', 'saves'];

    private const BOTS = ['bot', 'crawl', 'spider', 'slurp', 'preview', 'facebookexternalhit', 'curl', 'wget', 'python', 'headless'];

    /** The page of the ad was opened: once for each visitor in one session. */
    public static function view(Ad $ad, Request $request): void
    {
        $key = 'ads.seen.'.$ad->getKey();
        $agent = mb_strtolower((string) $request->userAgent());

        if ($request->session()->has($key) || $agent === '' || array_filter(self::BOTS, fn (string $b) => str_contains($agent, $b)) !== []) {
            return;
        }

        $request->session()->put($key, 1);
        self::count($ad, 'views', $request->user());
    }

    /** @param string $what one of WHAT */
    public static function count(Ad $ad, string $what, ?User $by = null): void
    {
        if (! in_array($what, self::WHAT, true) || ($by !== null && (string) $by->getKey() === (string) $ad->user_id)) {
            return;
        }

        try {
            DB::transaction(fn () => DB::table('ad_days')->upsert(
                [['ad_id' => $ad->getKey(), 'day' => Carbon::now('Asia/Dhaka')->toDateString(), $what => 1]], ['ad_id', 'day'], [$what => DB::raw('ad_days.'.$what.' + 1')],
            ));
        } catch (Throwable $e) {
            Log::warning('ads.stats failed', ['error' => $e->getMessage()]);
        }
    }

    /** All days together. @param list<string> $adIds @return array<string, array<string, int>> ad id => what => how often */
    public static function sums(array $adIds): array
    {
        $empty = array_fill_keys(self::WHAT, 0);
        $rows = DB::table('ad_days')->whereIn('ad_id', $adIds)->groupBy('ad_id')->selectRaw('ad_id, '.implode(', ', array_map(fn ($w) => 'sum('.$w.') as '.$w, self::WHAT)))->get()
            ->mapWithKeys(fn ($r) => [(string) $r->ad_id => array_map(intval(...), array_intersect_key((array) $r, $empty))])->all();

        return array_replace(array_fill_keys($adIds, $empty), $rows);
    }

    /** The last days with something to count, the newest first. @return list<array{day: string, views: int, numbers: int, chats: int, offers: int, calls: int, saves: int}> */
    public static function days(Ad $ad, int $days = 30): array
    {
        return DB::table('ad_days')->where('ad_id', $ad->getKey())->where('day', '>', Carbon::now('Asia/Dhaka')->subDays($days)->toDateString())->orderByDesc('day')->get()
            ->map(fn ($r) => ['day' => (string) $r->day] + array_map(intval(...), array_intersect_key((array) $r, array_flip(self::WHAT))))->all();
    }
}
