<?php

namespace App\Modules\AdPackages\Models;

use App\Modules\Classifieds\Models\Ad;
use App\Modules\Classifieds\Models\AdCategory;
use App\Modules\Classifieds\Support\AdTree;
use App\Support\Display;
use App\Support\Site\Locations;
use App\Support\Site\SampleCatalog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M80.12 What a package gives, the same columns on the package and on the order that copied them: its name, the ads it holds for, and its lines. Added by hand (batch 22). */
trait GivesPackage
{
    public function category(): BelongsTo
    {
        return $this->belongsTo(AdCategory::class, 'ad_category_id');
    }

    public function label(?string $locale = null): string
    {
        return (string) (($locale ?? app()->getLocale()) === 'en' ? $this->name_en : $this->name_bn);
    }

    public function categoryLabel(): string
    {
        return $this->ad_category_id === null ? (string) __('ad_boosts.every_category') : (string) $this->category?->path();
    }

    public function districtLabel(): string
    {
        $district = Locations::district($this->district);

        return $district === null ? (string) __('ad_boosts.every_district') : SampleCatalog::t($district);
    }

    /** Does it hold for an ad of this category in this district? Whose ad it is, the caller asks. */
    public function fits(Ad $ad): bool
    {
        return ($this->ad_category_id === null || ($ad->category !== null && in_array((string) $this->ad_category_id, array_map(strval(...), AdTree::ids($ad->category)), true)))
            && ($this->district === null || $this->district === $ad->district);
    }

    /** The same question for a list of ads. */
    public function onFitting(Builder $ads): Builder
    {
        return $ads->when($this->ad_category_id !== null, fn (Builder $q) => $q->whereIn('ads.ad_category_id', AdCategory::query()->select('id')->whereKey($this->ad_category_id)->orWhere('parent_id', $this->ad_category_id)))
            ->when($this->district !== null, fn (Builder $q) => $q->where('ads.district', $this->district));
    }

    /** @return list<string> what it gives, one line each, in the language of the page */
    public function points(int $days): array
    {
        return array_values(array_filter([
            $this->ads_more > 0 ? __('ad_package.gives.ads', ['count' => Display::number($this->ads_more), 'days' => Display::number($days)]) : null,
            $this->lift_hours !== null ? __('ad_package.gives.lift', ['hours' => Display::number($this->lift_hours)]) : null,
            $this->top_count > 0 ? __('ad_package.gives.top', ['count' => Display::number($this->top_count)]) : null,
            $this->has_stats ? __('ad_package.gives.stats') : null,
            $this->has_shop_page ? __('ad_package.gives.shop') : null,
        ]));
    }

    /** "যানবাহন, ঢাকা", or that it holds everywhere. */
    public function holdsFor(): string
    {
        return $this->ad_category_id === null && $this->district === null ? (string) __('ad_package.gives.everywhere')
            : (string) __('ad_package.gives.only', ['category' => $this->categoryLabel(), 'district' => $this->districtLabel()]);
    }
}
