<?php

namespace App\Modules\AdPackages\Support;

use App\Models\Business;
use App\Modules\AdPackages\Models\AdShop;
use App\Modules\Classifieds\Models\Ad;
use App\Modules\Classifieds\Support\AdText;
use App\Modules\Sellers\Support\SellerStores;
use App\Support\Audit\Audit;
use App\Support\Site\Locations;
use App\Support\Site\SampleCatalog;
use App\Support\Site\Upazilas;
use Illuminate\Support\Facades\DB;

/**
 * M80.12 The page of a shop among the ads, /ads/shop/{slug}: the only place
 * that writes ad_shops. Everybody sees it while a package with such a page
 * runs. The words follow the rules of an ad: no number, no link, no banned
 * word; what an admin should look at first cannot stand there either. An
 * admin can take them down. Added by hand (batch 22).
 */
final class AdShops
{
    /** The row of a business, made when it is first asked for: a page of its own for its ads needs an address. */
    public static function of(Business $business): AdShop
    {
        return AdShop::query()->where('business_id', $business->getKey())->first() ?? DB::transaction(function () use ($business) {
            DB::select("SELECT pg_advisory_xact_lock(hashtext('ad_shops.slug'))");

            if (($there = AdShop::query()->where('business_id', $business->getKey())->first()) !== null) {
                return $there;
            }

            // The address the shop has already, or one from its name.
            $slug = SellerStores::for($business)?->slug ?: SellerStores::suggestSlug($business);

            if (AdShop::query()->where('slug', $slug)->exists()) {
                $slug = mb_substr($slug, 0, 55).'-'.substr(str_replace('-', '', (string) $business->getKey()), -8);
            }

            $shop = new AdShop;
            $shop->forceFill(['business_id' => $business->getKey(), 'slug' => $slug])->save();

            return $shop;
        });
    }

    /** What is wrong with these words (lang ad_package.errors.*), or null. @return array{0: string, 1: array<string, string>}|null */
    public static function problem(string $about): ?array
    {
        return match (true) {
            AdText::hasContact($about) => ['about_contact', []],
            ($word = AdText::banned($about) ?? AdText::toCheck($about)) !== null => ['about_banned', ['word' => $word]],
            default => null,
        };
    }

    /** @throws AdPackageException about_contact, about_banned */
    public static function write(Business $business, ?string $about): AdShop
    {
        $about = trim((string) $about);

        if ($about !== '' && ($problem = self::problem($about)) !== null) {
            throw new AdPackageException($problem[0], $problem[1], 'about');
        }

        $shop = self::of($business);
        $shop->forceFill(['about' => $about === '' ? null : $about, 'removed_reason' => null])->save();
        $shop->wasChanged() && Audit::record('commerce.ad_package.shop_words', $shop, summary: __('ad_package.audit.shop_words', [], 'bn'), business: $business);

        return $shop;
    }

    /** An admin takes the words down; the business reads why and can write new ones. */
    public static function takeDown(AdShop $shop, string $reason): void
    {
        $shop->forceFill(['about' => null, 'removed_reason' => $reason])->save();
        Audit::record('platform.ad_package.shop_words_down', $shop, summary: __('ad_package.audit.shop_words_down', ['name' => (string) $shop->business?->name], 'bn'), meta: ['reason' => $reason], business: (string) $shop->business_id);
        $shop->business === null || AdPackageNotices::words($shop->business, $reason, (string) $shop->updated_at?->getTimestamp());
    }

    /** The shop at this address while its page is there. */
    public static function shown(string $slug): ?AdShop
    {
        $shop = AdShop::query()->where('slug', $slug)->with('business')->first();

        return $shop !== null && AdPackages::running((string) $shop->business_id)?->has_shop_page ? $shop : null;
    }

    /** The address of the page of the business whose ad this is, or null. */
    public static function urlOf(Ad $ad): ?string
    {
        return $ad->business_id !== null && AdPackages::running((string) $ad->business_id)?->has_shop_page && $ad->business !== null ? route('ads.shop', self::of($ad->business)->slug) : null;
    }

    /** Where an old address leads while the page is not there: who gives the ads of that shop, or null. */
    public static function giverOf(string $slug): ?string
    {
        $businessId = AdShop::query()->where('slug', $slug)->value('business_id');

        return $businessId === null ? null : Ad::query()->shown()->where('ads.business_id', $businessId)->orderByDesc('ads.listed_at')->value('ads.user_id');
    }

    /** "সাভার, ঢাকা", never the address. */
    public static function place(Business $business): string
    {
        $district = Locations::district($business->district);

        return collect([Upazilas::valid($business->district, $business->upazila) ? Upazilas::label($business->district, $business->upazila) : null, $district === null ? null : SampleCatalog::t($district)])->filter()->join(', ');
    }

    /** @param list<string> $businessIds */
    public static function forget(array $businessIds): void
    {
        AdShop::query()->whereIn('business_id', $businessIds)->delete();
    }
}
