<?php

namespace App\Modules\Featured\Support;

use App\Modules\Featured\Models\FeaturedListing;
use App\Modules\Storefront\Support\BuyerArea;
use App\Modules\Storefront\Support\ShopFilters;
use App\Support\Access\CurrentBusiness;
use App\Support\Site\ShopCatalog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * M21.03 The products in front, as the shop's pages show them: on the front
 * page, on top of a category, on top of a search (words typed). They are
 * products as ShopCatalog gives them, with their row in "ad", so the same
 * card draws them, with its label and with a link that counts the press.
 *
 * Only what a buyer could find there anyway: on sale, its seller may sell,
 * it reaches the buyer, it fits the category, the words and the filters.
 * When there are more than places, the one that waited longest since it was
 * shown is next (last_turn). Nothing about the person is written down.
 * A fault here never breaks a page of the shop. Added by hand (batch 18).
 */
final class FeaturedShow
{
    private const PRESSED = 'featured.pressed';

    /** @return list<array<string, mixed>> */
    public static function home(): array
    {
        return self::pick(FeaturedListing::HOME, null, null, ['reach' => BuyerArea::district()]);
    }

    /** On top of the product list or of the search; on its first page only. @return list<array<string, mixed>> */
    public static function forList(ShopFilters $filters): array
    {
        $place = match (true) {
            $filters->words !== '' => FeaturedListing::SEARCH,
            $filters->category !== null => FeaturedListing::CATEGORY,
            default => null,
        };

        return $place === null || (int) request()->query('page', '1') > 1 ? [] : self::pick($place, $filters->category, $filters->words, $filters->forFeatured());
    }

    /** @param array<string, mixed> $filters */
    private static function pick(string $place, ?string $category, ?string $words, array $filters): array
    {
        try {
            if (! FeaturedSettings::get('on') || ! Schema::hasTable('featured_listings')) {
                return [];
            }

            $slots = max(1, (int) FeaturedSettings::get('slots_'.$place));
            $waiting = FeaturedListing::query()->running()->where('place', $place)->whereNull('hold_reason')->orderBy('last_turn')->orderBy('id')->pluck('id', 'online_listing_id')->all();

            if ($waiting === []) {
                return [];
            }

            $shown = [];

            // A few more than fit, since one may turn out not to be allowed any more.
            foreach (ShopCatalog::among(array_map(strval(...), array_keys($waiting)), $slots * 2, $category, $words, $filters) as $product) {
                $row = FeaturedListing::query()->with(['business', 'listing'])->find($waiting[$product['id']]);
                $why = $row === null ? 'gone' : FeaturedRules::whyNot($row->business, $row->listing);

                if ($why !== null) {
                    $row === null ?: FeaturedListings::hold($row, $why);

                    continue;
                }

                $shown[] = ['ad' => (string) $row->getKey()] + $product;

                if (count($shown) === $slots) {
                    break;
                }
            }

            self::viewed($shown);

            return $shown;
        } catch (Throwable $e) {
            Log::warning('featured.show failed', ['place' => $place, 'error' => $e->getMessage()]);

            return [];
        }
    }

    /** A buyer opened one: counted once a day for one visit. Returns the address of the product. */
    public static function press(FeaturedListing $row, Request $request): string
    {
        $today = FeaturedListing::today();
        $pressed = array_filter((array) $request->session()->get(self::PRESSED, []), fn ($day) => $day === $today);

        if ($row->stage() === 'running' && ! isset($pressed[$row->getKey()]) && self::counts($request, (string) $row->business_id)) {
            self::add((string) $row->getKey(), 'presses');
        }

        $request->session()->put(self::PRESSED, array_slice([(string) $row->getKey() => $today] + $pressed, 0, 100, true));

        return route('shop.show', $row->listing->slug);
    }

    /** Views and presses of one, or of all of a shop. @return array{views: int, presses: int} */
    public static function sums(array $ids): array
    {
        $sum = DB::table('featured_days')->whereIn('featured_listing_id', $ids)->selectRaw('coalesce(sum(views), 0) as views, coalesce(sum(presses), 0) as presses')->first();

        return ['views' => (int) $sum->views, 'presses' => (int) $sum->presses];
    }

    /** @param list<array<string, mixed>> $shown */
    private static function viewed(array $shown): void
    {
        foreach ($shown as $product) {
            // One row at a time, so that two pages never wait for each other.
            FeaturedListing::query()->whereKey($product['ad'])->toBase()->update(['last_turn' => (int) (microtime(true) * 1000000)]);

            if (self::counts(request(), substr((string) $product['seller_key'], 2))) {
                self::add($product['ad'], 'views');
            }
        }
    }

    /** Not a robot, not an admin who looks, not the shop itself. */
    private static function counts(Request $request, string $businessId): bool
    {
        $agent = mb_strtolower((string) $request->userAgent());

        foreach ((array) FeaturedSettings::get('bots') as $word) {
            if (str_contains($agent, (string) $word)) {
                return false;
            }
        }

        return $agent !== '' && ! auth('admin')->check() && ! ($request->hasSession() && (string) $request->session()->get(CurrentBusiness::SESSION_KEY) === $businessId);
    }

    private static function add(string $id, string $what): void
    {
        DB::table('featured_days')->upsert([['featured_listing_id' => $id, 'day' => FeaturedListing::today(), $what => 1]], ['featured_listing_id', 'day'], [$what => DB::raw('featured_days.'.$what.' + 1')]);
    }
}
