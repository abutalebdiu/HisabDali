<?php

namespace App\Modules\AdBoosts\Support;

use App\Modules\AdBoosts\Models\AdPrice;
use App\Modules\Classifieds\Models\Ad;
use App\Modules\Classifieds\Support\AdSettings;
use App\Modules\Classifieds\Support\AdTree;
use Illuminate\Support\Collection;

/**
 * M80.10, M80.11 What a thing costs for one ad. A feature is only there while
 * its switch is on (AdSettings "<feature>_on"). Of the rows that fit, the most
 * exact one counts: the ad's own sub-category before the category above it,
 * with the district before without, then the district alone, then the general
 * price. Each number of days is looked up on its own. Added by hand (batch 20).
 */
final class AdPrices
{
    /** Paisa, or null when it cannot be bought for this ad. @param int $days no matter for extra and bump */
    public static function price(string $feature, Ad $ad, int $days): ?int
    {
        return self::row($feature, $ad, $days)?->price_paisa;
    }

    /** The price row that counts. */
    public static function row(string $feature, Ad $ad, int $days): ?AdPrice
    {
        $days = in_array($feature, AdPrice::FOR_DAYS, true) ? $days : null;

        return self::fitting($ad, [$feature])->first(fn (AdPrice $p) => $p->days === $days);
    }

    /**
     * Everything that has a price for this ad now, the shortest time first.
     *
     * @return array<string, list<array{days: ?int, paisa: int}>> feature => what can be picked
     */
    public static function offered(Ad $ad): array
    {
        $rows = self::fitting($ad, AdPrice::FEATURES)->groupBy('feature');
        $out = [];

        foreach (AdPrice::FEATURES as $feature) {
            if ($rows->has($feature)) {
                $out[$feature] = $rows[$feature]->sortBy('days')->map(fn (AdPrice $p) => ['days' => $p->days, 'paisa' => $p->price_paisa])->values()->all();
            }
        }

        return $out;
    }

    /** Is any way to lift an ad switched on? Costs no query. */
    public static function selling(): bool
    {
        return array_filter(AdSettings::SELLING, fn (string $f) => $f !== 'extra' && AdSettings::get($f.'_on')) !== [];
    }

    /** An active price that counts everywhere: without one the switch stays off. */
    public static function hasGeneral(string $feature, ?string $exceptId = null): bool
    {
        return AdPrice::query()->general()->where('feature', $feature)->where('is_active', true)->when($exceptId, fn ($q) => $q->whereKeyNot($exceptId))->exists();
    }

    /**
     * The row that counts for each feature and number of days.
     *
     * @param  list<string>  $features
     * @return Collection<int, AdPrice>
     */
    private static function fitting(Ad $ad, array $features): Collection
    {
        $features = array_values(array_filter($features, fn (string $f) => in_array($f, AdSettings::SELLING, true) && AdSettings::get($f.'_on')));

        if ($features === [] || $ad->category === null) {
            return collect();
        }

        $ids = AdTree::ids($ad->category);
        $exact = fn (AdPrice $p) => ($p->ad_category_id === null ? 0 : ($p->ad_category_id === $ids[0] ? 4 : 2)) + ($p->district === null ? 0 : 1);

        return AdPrice::query()->whereIn('feature', $features)->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('ad_category_id')->orWhereIn('ad_category_id', $ids))
            ->where(fn ($q) => $q->whereNull('district')->when($ad->district !== null, fn ($w) => $w->orWhere('district', $ad->district)))->get()
            ->sortByDesc($exact)->unique(fn (AdPrice $p) => $p->feature.':'.$p->days)->values();
    }
}
