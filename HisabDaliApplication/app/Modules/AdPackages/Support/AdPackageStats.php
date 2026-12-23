<?php

namespace App\Modules\AdPackages\Support;

use App\Modules\Classifieds\Models\Ad;
use App\Modules\Classifieds\Support\AdStats;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** M80.12 The figures of all ads of a business together, from ad_days (written only by AdStats): by the day in Dhaka and by ad. Who looked is known to nobody. Ads that are drafts are their poster's own and stay out. Added by hand (batch 22). */
final class AdPackageStats
{
    /** Days that can be picked. */
    public const SPANS = [7, 30, 90];

    /** @return array<string, int> what => how often in these days */
    public static function sums(string $businessId, int $days): array
    {
        $row = (array) self::rows($businessId, $days)->selectRaw(self::sum())->first();

        return array_map(intval(...), $row);
    }

    /** Every day of the span, also those with nothing, the newest first. @return array<string, array<string, int>> */
    public static function byDay(string $businessId, int $days): array
    {
        $found = self::rows($businessId, $days)->groupBy('ad_days.day')->selectRaw('ad_days.day as day, '.self::sum())->get()->keyBy(fn (object $r) => Carbon::parse($r->day)->toDateString());
        $out = [];

        for ($i = 0; $i < $days; $i++) {
            $day = Carbon::now('Asia/Dhaka')->subDays($i)->toDateString();
            $out[$day] = array_map(intval(...), array_intersect_key((array) ($found[$day] ?? []), array_flip(AdStats::WHAT))) + array_fill_keys(AdStats::WHAT, 0);
        }

        return $out;
    }

    /** Ads with something to count in these days, the most seen first. @return list<array{ad: Ad, sums: array<string, int>}> */
    public static function byAd(string $businessId, int $days, int $most = 100): array
    {
        $rows = self::rows($businessId, $days)->groupBy('ad_days.ad_id')->selectRaw('ad_days.ad_id as ad_id, '.self::sum())->orderByDesc('views')->orderBy('ad_days.ad_id')->limit($most)->get();
        $ads = Ad::query()->with(['category.parent'])->findMany($rows->pluck('ad_id'))->keyBy(fn (Ad $a) => (string) $a->getKey());

        return $rows->filter(fn (object $r) => $ads->has($r->ad_id))->map(fn (object $r) => ['ad' => $ads[$r->ad_id], 'sums' => array_map(intval(...), array_intersect_key((array) $r, array_flip(AdStats::WHAT)))])->values()->all();
    }

    private static function rows(string $businessId, int $days): Builder
    {
        return DB::table('ad_days')->join('ads', 'ads.id', '=', 'ad_days.ad_id')->where('ads.business_id', $businessId)->where('ads.state', '!=', Ad::DRAFT)
            ->where('ad_days.day', '>', Carbon::now('Asia/Dhaka')->subDays($days)->toDateString());
    }

    private static function sum(): string
    {
        return implode(', ', array_map(fn (string $w) => 'coalesce(sum(ad_days.'.$w.'), 0) as '.$w, AdStats::WHAT));
    }
}
