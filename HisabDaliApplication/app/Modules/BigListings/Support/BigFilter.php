<?php

namespace App\Modules\BigListings\Support;

use App\Modules\BigListings\Models\BigBrand;
use App\Modules\BigListings\Models\BigKind;
use App\Modules\BigListings\Models\BigListing;
use App\Modules\Listings\Models\OnlineListing;
use App\Modules\Listings\Support\PublicListings;
use App\Support\BanglaInput;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * M15.14 The shop's own filters for vehicles and machines: kind, brand,
 * year, new or used. Read from the address by ShopFilters and used by
 * ShopCatalog; price and district are the filters every product has. Added
 * by hand (batch 17).
 */
final class BigFilter
{
    /** Their names in the address. */
    public const KEYS = ['vkind', 'vbrand', 'vfrom', 'vto', 'vstate'];

    /** @return array<string, string|int> only what was chosen, and is on a list */
    public static function read(Request $request): array
    {
        $text = fn (string $key) => is_string($v = $request->query($key)) ? trim($v) : '';
        $year = function (string $key) use ($text): ?int {
            $value = BanglaInput::number($text($key));

            return is_string($value) && preg_match('/^(19|20)\d{2}$/', $value) === 1 ? (int) $value : null;
        };

        return array_filter([
            'vkind' => $text('vkind') !== '' && BigKind::query()->where('key', $text('vkind'))->exists() ? $text('vkind') : null,
            'vbrand' => $text('vbrand') !== '' && BigBrand::query()->where('name_en', $text('vbrand'))->exists() ? $text('vbrand') : null,
            'vfrom' => $year('vfrom'),
            'vto' => $year('vto'),
            'vstate' => in_array($text('vstate'), BigListing::CONDITIONS, true) ? $text('vstate') : null,
        ], fn ($v) => $v !== null);
    }

    /** @param array<string, string|int> $chosen as read() gives it; an empty one leaves only the kind "big" */
    public static function apply(Builder $query, array $chosen): Builder
    {
        return $query->where('online_listings.kind', OnlineListing::BIG)->when($chosen !== [], fn (Builder $q) => $q->whereIn('online_listings.id', BigListing::query()->select('online_listing_id')
            ->when($chosen['vkind'] ?? null, fn ($b, $key) => $b->whereIn('big_kind_id', BigKind::query()->select('id')->where('key', $key)))
            ->when($chosen['vbrand'] ?? null, fn ($b, $name) => $b->whereIn('big_brand_id', BigBrand::query()->select('id')->where('name_en', $name)))
            ->when($chosen['vfrom'] ?? null, fn ($b, $year) => $b->where('made_year', '>=', $year))
            ->when($chosen['vto'] ?? null, fn ($b, $year) => $b->where('made_year', '<=', $year))
            ->when($chosen['vstate'] ?? null, fn ($b, $state) => $b->where('condition', $state))));
    }

    /** Kinds and brands with something in the shop now. @return array{kinds: array<string, string>, brands: array<string, string>} */
    public static function choices(): array
    {
        $on = fn () => BigListing::query()->whereIn('online_listing_id', PublicListings::query()->setEagerLoads([])->where('online_listings.kind', OnlineListing::BIG)->select('online_listings.id'));

        return [
            'kinds' => BigKind::query()->whereIn('id', $on()->select('big_kind_id'))->orderBy('sort')->get()->mapWithKeys(fn (BigKind $k) => [$k->key => $k->label()])->all(),
            'brands' => BigBrand::query()->whereIn('id', $on()->whereNotNull('big_brand_id')->select('big_brand_id'))->orderBy('name_en')->get()->mapWithKeys(fn (BigBrand $b) => [$b->name_en => $b->label()])->all(),
        ];
    }
}
