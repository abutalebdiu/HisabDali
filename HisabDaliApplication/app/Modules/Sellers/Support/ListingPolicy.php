<?php

namespace App\Modules\Sellers\Support;

use App\Models\Business;
use App\Models\ProductCategory;
use App\Modules\Sellers\Models\ModerationRule;
use App\Support\BanglaInput;

/**
 * M24.05 / M15.02 Whether a product may be sold online. Every listing asks
 * this before it is saved as live, and again when its name, category,
 * price or shop changes (M15.11, M15.12, batch after MS5):
 *
 *     $verdict = ListingPolicy::mayGoLive($business, [
 *         'name' => 'ইউরিয়া ৫০ কেজি', 'name_en' => null, 'description' => null,
 *         'category_id' => $item->category_id, 'barcode' => $item->code, 'outlet_id' => null, 'scale' => 'retail',
 *     ]);
 *     $verdict->allowed();       // go live
 *     $verdict->needsReview();   // wait for the admin
 *     $verdict->messages();      // reasons for the seller
 *
 * Rules (BR-M04.02-06, G3, M15.02):
 *  - an active rule matches by word, category (or its parent) or barcode;
 *  - "block" stops it; "review" sends it to the admin;
 *  - "licence" stops it for everybody until the rule has legal permission,
 *    then asks for a checked licence of that type for the shop it is sold
 *    from (outlet_id, or the main address) and the scale;
 *  - a category that is restricted (M04.02) or on sellers.closed_categories
 *    stays closed while no active licence rule covers it, so deleting a
 *    rule never opens a category.
 * Added by hand (batch 10).
 */
final class ListingPolicy
{
    /** The seller's own standing first (Sellers::canPublish), then the product. */
    public static function mayGoLive(Business $business, array $product): ListingVerdict
    {
        $verdict = self::check($business, $product);

        if (($why = Sellers::whyNotPublish($business)) !== null) {
            $verdict->add(ListingVerdict::BLOCKED, 'seller_'.$why,
                (string) __('sellers.not_publish.'.$why, [], 'bn'), (string) __('sellers.not_publish.'.$why, [], 'en'));
        }

        return $verdict;
    }

    /**
     * Only the product against the list. With no business (the admin's try
     * box) a product that needs a licence gets the status "licence".
     *
     * @param  array{name?: ?string, name_en?: ?string, description?: ?string, category_id?: ?string, barcode?: ?string, outlet_id?: ?string, scale?: ?string}  $product
     */
    public static function check(?Business $business, array $product): ListingVerdict
    {
        $verdict = new ListingVerdict;
        $text = implode(' | ', array_filter([$product['name'] ?? null, $product['name_en'] ?? null, $product['description'] ?? null]));
        $barcode = mb_strtolower(trim((string) BanglaInput::digits((string) ($product['barcode'] ?? ''))));
        $category = filled($product['category_id'] ?? null) ? ProductCategory::query()->with('parent')->find($product['category_id']) : null;
        $categories = array_filter([$category, $category?->parent]);
        $categoryIds = array_map(fn (ProductCategory $c) => (string) $c->getKey(), $categories);
        $covered = false;

        foreach (ModerationRule::query()->active()->orderBy('created_at')->get() as $rule) {
            $term = null;
            $hit = match ($rule->match_type) {
                ModerationRule::CATEGORY => $rule->category_id !== null && in_array((string) $rule->category_id, $categoryIds, true),
                ModerationRule::BARCODE => $barcode !== '' && in_array($barcode, $rule->termList(), true),
                default => ($term = WordMatch::find($text, $rule->termList())) !== null,
            };

            if (! $hit) {
                continue;
            }

            if ($rule->match_type === ModerationRule::CATEGORY && $rule->action !== ModerationRule::REVIEW) {
                $covered = true;
            }

            self::apply($verdict, $rule, $business, $product, $term);
        }

        if (! $covered && self::isClosedCategory($categories)) {
            $verdict->add(ListingVerdict::BLOCKED, 'category_closed',
                (string) __('sellers.listing.category_closed', ['category' => $category?->name_bn], 'bn'),
                (string) __('sellers.listing.category_closed', ['category' => $category?->name_en], 'en'));
        }

        return $verdict;
    }

    private static function apply(ListingVerdict $verdict, ModerationRule $rule, ?Business $business, array $product, ?string $term): void
    {
        $id = (string) $rule->getKey();
        $bn = $rule->reason('bn');
        $en = $rule->reason('en');

        if ($rule->action === ModerationRule::BLOCK) {
            $verdict->add(ListingVerdict::BLOCKED, 'blocked', $bn, $en, $id, null, $term);

            return;
        }

        if ($rule->action === ModerationRule::REVIEW) {
            $verdict->add(ListingVerdict::REVIEW, 'review', $bn, $en, $id, null, $term);

            return;
        }

        $type = (string) $rule->licence_type;

        if ($rule->isLegallyClosed()) {
            $verdict->add(ListingVerdict::BLOCKED, 'legal_closed',
                (string) __('sellers.listing.legal_closed', ['title' => $rule->title_bn], 'bn'),
                (string) __('sellers.listing.legal_closed', ['title' => $rule->title_en], 'en'), $id, $type, $term);

            return;
        }

        if ($business === null) {
            $verdict->add(ListingVerdict::LICENCE, 'licence_needed', $bn, $en, $id, $type, $term);

            return;
        }

        $scale = in_array($product['scale'] ?? null, ['retail', 'wholesale', 'both'], true) ? $product['scale'] : 'retail';

        if (Licences::valid($business, $type, filled($product['outlet_id'] ?? null) ? (string) $product['outlet_id'] : null, $scale) === null) {
            $verdict->add(ListingVerdict::BLOCKED, 'licence_missing', $bn, $en, $id, $type, $term);
        }
    }

    /** @param  array<ProductCategory>  $categories  the category and its parent */
    private static function isClosedCategory(array $categories): bool
    {
        $closed = (array) SellerSettings::get('closed_categories');

        foreach ($categories as $category) {
            if ($category->is_restricted || in_array($category->key, $closed, true)) {
                return true;
            }
        }

        return false;
    }
}
