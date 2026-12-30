<?php

namespace App\Modules\Listings\Support;

use App\Models\Business;
use App\Models\ProductCategory;
use App\Modules\BigListings\Support\BigListings;
use App\Modules\Listings\Models\OnlineListing;
use App\Modules\OnlineStock\Support\Allotments;
use App\Modules\Pos\Models\Outlet;
use App\Modules\Sellers\Support\DecisionLog;
use App\Modules\Sellers\Support\ClosedGoods;
use App\Modules\Sellers\Support\ListingPolicy;
use App\Modules\Sellers\Support\ListingVerdict;
use App\Modules\Sellers\Support\SellerSettings;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Support\Facades\DB;

/**
 * M15.12 The states of a listing, the only place that changes them:
 *
 *     draft ──submit──▶ in_review ──approve──▶ live ◀──resume── paused
 *       ▲                 │  │                  │  ──pause──▶
 *       └────withdraw─────┘  └──reject──▶ rejected ◀──stop (admin)
 *
 * submit() goes straight to live unless the admin must look first: one of
 * the seller's first few listings, a category with limits, a rule of M24.05
 * that says so, or a listing the admin refused or stopped before.
 *
 * On top of that a live listing is held (hold_reason) and shown again by
 * itself: product archived, no price, no stock, or not allowed any more
 * (refresh(), called after every stock and product change and each night).
 * Every step is kept with its reason. Added by hand (batch 12).
 */
final class ListingStatus
{
    public const DECISIONS = ['approve', 'reject', 'stop', 'restore'];

    /** Decision of the admin => states it may start from. */
    private const FROM = [
        'approve' => [OnlineListing::IN_REVIEW],
        'reject' => [OnlineListing::IN_REVIEW],
        'stop' => [OnlineListing::LIVE, OnlineListing::PAUSED],
        'restore' => [OnlineListing::REJECTED],
    ];

    /** @return list<string> submit, pause, resume, withdraw */
    public static function sellerActions(OnlineListing $listing): array
    {
        return match ($listing->status) {
            OnlineListing::DRAFT, OnlineListing::REJECTED => ['submit'],
            OnlineListing::IN_REVIEW => ['withdraw'],
            OnlineListing::LIVE => ['pause'],
            OnlineListing::PAUSED => ['resume'],
            default => [],
        };
    }

    /**
     * The seller puts it online (from draft, rejected or paused).
     *
     * @return string the new state: live or in_review
     *
     * @throws ListingException not_ready (values: list), refused (values: list), or state
     */
    public static function submit(Business $business, OnlineListing $listing, ?string $userId): string
    {
        $to = DB::transaction(function () use ($business, $listing, $userId) {
            $row = self::lock($listing);

            if (array_intersect(['submit', 'resume'], self::sellerActions($row)) === []) {
                throw new ListingException('state', ['status' => $row->statusLabel()]);
            }

            if (($missing = self::missing($business, $row)) !== []) {
                throw new ListingException('not_ready', ['list' => implode(', ', $missing)]);
            }

            $verdict = self::verdict($business, $row);

            if ($verdict->isBlocked()) {
                throw new ListingException('refused', ['list' => implode(' ', $verdict->messages())]);
            }

            $why = self::whyReview($business, $row, $verdict);
            $to = $why === null ? OnlineListing::LIVE : OnlineListing::IN_REVIEW;
            self::move($row, $to, $to === OnlineListing::LIVE ? 'live' : 'submitted', $why === null ? null : __('online_listings.review_why.'.$why, [], 'bn'), 'user', $userId);
            self::copyTo($listing, $row);

            return $to;
        });

        self::afterMove($business, $listing);

        return $to;
    }

    /** The seller takes it off (live → paused) or back from the queue (in review → draft). */
    public static function pause(Business $business, OnlineListing $listing, ?string $userId): void
    {
        DB::transaction(function () use ($listing, $userId) {
            $row = self::lock($listing);
            [$to, $action] = match ($row->status) {
                OnlineListing::LIVE => [OnlineListing::PAUSED, 'paused'],
                OnlineListing::IN_REVIEW => [OnlineListing::DRAFT, 'withdrawn'],
                default => throw new ListingException('state', ['status' => $row->statusLabel()]),
            };
            self::move($row, $to, $action, null, 'user', $userId);
            self::copyTo($listing, $row);
        });

        self::afterMove($business, $listing);
    }

    /** Can the admin take this decision now? */
    public static function canDecide(OnlineListing $listing, string $action): bool
    {
        return in_array($listing->status, self::FROM[$action] ?? [], true)
            // Only what the admin stopped is given back by the admin; a refused one is sent again by the seller.
            && ($action !== 'restore' || $listing->stopped_by_admin);
    }

    /** The admin's decision, always with a reason the seller reads (M15.12, M24.05). */
    public static function decide(OnlineListing $listing, string $action, string $reason, string $adminId): OnlineListing
    {
        $row = DB::transaction(function () use ($listing, $action, $reason, $adminId) {
            $row = self::lock($listing);
            $business = Business::query()->findOrFail($row->business_id);

            if (! self::canDecide($row, $action)) {
                throw new ListingException('already_decided', ['status' => $row->statusLabel()], 'reason');
            }

            // Nobody decides on their own business.
            if ((string) $business->owner_id === $adminId) {
                throw new ListingException('own_business', field: 'reason');
            }

            if (in_array($action, ['approve', 'restore'], true)) {
                $verdict = self::verdict($business, $row);

                if ($verdict->isBlocked()) {
                    throw new ListingException('refused', ['list' => implode(' ', $verdict->messages())], 'reason');
                }
            }

            $to = match ($action) {
                'approve' => OnlineListing::LIVE,
                'restore' => $row->first_live_at !== null ? OnlineListing::LIVE : OnlineListing::DRAFT,
                default => OnlineListing::REJECTED,
            };
            $row->forceFill(['stopped_by_admin' => $action === 'stop']);
            self::move($row, $to, $action, $reason, 'admin', $adminId);

            Audit::record('admin.listing.'.$action, $row,
                summary: __('online_listings.audit.'.$action, ['name' => $row->name, 'business' => $business->name], 'bn'),
                meta: ['reason' => $reason], business: $business);

            return $row;
        });

        self::afterMove(Business::query()->findOrFail($row->business_id), $row);
        ListingNotices::decided($row, $action, $reason);

        return $row->refresh();
    }

    /**
     * After the seller changed a live listing. What buyers read (name,
     * words, category, photos) is looked at again where submit() would send
     * it to the admin; a refused product is held at once.
     */
    public static function afterEdit(Business $business, OnlineListing $listing, bool $wordsChanged, ?string $userId): void
    {
        if ($listing->isLive() && $wordsChanged) {
            DB::transaction(function () use ($business, $listing, $userId) {
                $row = self::lock($listing);
                $verdict = self::verdict($business, $row);
                $why = $verdict->isBlocked() ? null : self::whyReview($business, $row, $verdict, edit: true);

                if ($row->isLive() && $why !== null) {
                    self::move($row, OnlineListing::IN_REVIEW, 'recheck', __('online_listings.review_why.'.$why, [], 'bn'), 'user', $userId);
                }

                self::copyTo($listing, $row);
            });
        }

        self::afterMove($business, $listing, $wordsChanged);
    }

    /**
     * What must be there before it can go online, ready to read out.
     *
     * @return array<string, string>
     */
    public static function missing(Business $business, OnlineListing $listing): array
    {
        if ($listing->isBig()) {
            return BigListings::missing($listing);
        }

        $missing = [];
        $variants = $listing->variants()->with(['item.baseUnit', 'item.packUnit', 'unit'])->get();
        $photos = (int) ListingSettings::get('min_photos');

        if (mb_strlen(trim((string) $listing->description)) < (int) ListingSettings::get('min_description')) {
            $missing['description'] = (string) __('online_listings.missing.description');
        }

        if ($listing->photos()->count() < $photos) {
            $missing['photos'] = (string) __('online_listings.missing.photos', ['min' => Display::number($photos)]);
        }

        if ($variants->isEmpty()) {
            $missing['variants'] = (string) __('online_listings.missing.variants');
        }

        foreach ($variants as $variant) {
            if (! Allotments::usable($variant->item)) {
                $missing['item:'.$variant->id] = (string) __('online_listings.missing.item', ['name' => $variant->title()]);
            } elseif (ListingPrices::base($business, $variant) === null) {
                $missing['price:'.$variant->id] = (string) __('online_listings.missing.price', ['name' => $variant->title()]);
            }
        }

        return $missing;
    }

    /** The strictest answer of ListingPolicy for every product of the listing (M24.05, M15.02). */
    public static function verdict(Business $business, OnlineListing $listing): ListingVerdict
    {
        $outletId = Outlet::withoutGlobalScope('business')->where('business_id', $business->getKey())
            ->where('stock_location_id', $listing->stock_location_id)->value('id');
        $variants = $listing->variants()->with(['item', 'tiers'])->get();
        $specs = implode(' | ', [...array_map(fn ($r) => $r['label'].' '.$r['value'], $listing->specRows()), ...($listing->isBig() ? [BigListings::words($listing)] : [])]);
        $out = new ListingVerdict;

        foreach ($variants->isEmpty() ? [null] : $variants as $variant) {
            $verdict = ListingPolicy::mayGoLive($business, [
                'name' => implode(' | ', array_filter([$listing->name, $variant?->label, $variant?->item?->name])),
                'name_en' => $listing->name_en,
                'description' => implode(' | ', array_filter([$listing->description, $specs])),
                // The product's own category counts as well, so a listing cannot hide it under another one.
                'category_id' => $listing->category_id,
                'barcode' => $variant?->item?->code,
                'outlet_id' => $outletId,
                'scale' => $variant !== null && $variant->tiers->isNotEmpty() ? 'both' : 'retail',
            ]);
            self::add($out, $verdict);

            if ($variant?->item !== null && (string) $variant->item->category_id !== (string) $listing->category_id) {
                self::add($out, ListingPolicy::check($business, [
                    'name' => $variant->item->name, 'category_id' => $variant->item->category_id, 'barcode' => $variant->item->code, 'outlet_id' => $outletId,
                ]));
            }
        }

        // Batch 46 (M83.05): medicine of a pharmacy counts as the closed category, whatever its name and category.
        if (ClosedGoods::inListing($business, $listing)) {
            self::add($out, ListingPolicy::check($business, ['category_id' => ClosedGoods::categoryId(), 'outlet_id' => $outletId]));
        }

        return $out;
    }

    /** Why the admin looks before buyers do: refused, rule, category or first; null when it may go live at once. */
    public static function whyReview(Business $business, OnlineListing $listing, ListingVerdict $verdict, bool $edit = false): ?string
    {
        if ($listing->stopped_by_admin || $listing->status === OnlineListing::REJECTED) {
            return 'refused';
        }

        if ($verdict->needsReview()) {
            return 'rule';
        }

        if (self::isLimited($listing->category()->with('parent')->first()) || ClosedGoods::inListing($business, $listing)) {
            return 'category';
        }

        // Switched off by the seller and on again, with nothing new to read.
        if (! $edit && $listing->status === OnlineListing::PAUSED && $listing->first_live_at !== null) {
            return null;
        }

        $approved = OnlineListing::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())
            ->whereNotNull('first_live_at')->whereKeyNot($listing->getKey())->count();

        return $approved < ListingSettings::reviewFirst() ? 'first' : null;
    }

    /** A category with limits (pesticide, seed ...): opened by a licence, still always looked at. */
    private static function isLimited(?ProductCategory $category): bool
    {
        foreach (array_filter([$category, $category?->parent]) as $c) {
            if ($c->is_restricted || $c->requires_registration || in_array($c->key, (array) SellerSettings::get('closed_categories'), true)) {
                return true;
            }
        }

        return false;
    }

    private static function add(ListingVerdict $to, ListingVerdict $from): void
    {
        foreach ($from->reasons as $r) {
            $to->add($from->status, $r['code'], $r['text_bn'], $r['text_en'], $r['rule_id'], $r['licence_type'], $r['term']);
        }
    }

    private static function lock(OnlineListing $listing): OnlineListing
    {
        return OnlineListing::query()->withoutGlobalScope('business')->whereKey($listing->getKey())->lockForUpdate()->firstOrFail();
    }

    /** Write the new state on a locked row, and its step. */
    private static function move(OnlineListing $row, string $to, string $action, ?string $reason, string $actorType, ?string $actorId): void
    {
        $from = (string) $row->status;
        $row->forceFill([
            'status' => $to,
            'status_reason' => $actorType === 'admin' ? $reason : null,
            'submitted_at' => $to === OnlineListing::IN_REVIEW ? now() : $row->submitted_at,
            'live_at' => $to === OnlineListing::LIVE ? now() : $row->live_at,
            'first_live_at' => $to === OnlineListing::LIVE ? ($row->first_live_at ?? now()) : $row->first_live_at,
            'stopped_by_admin' => $to === OnlineListing::LIVE ? false : $row->stopped_by_admin,
        ])->save();

        DecisionLog::add($row, $action, $from, $to, $reason, $actorType, $actorId);

        if ($actorType === 'user') {
            Audit::record('commerce.seller.listing.'.$action, $row,
                summary: __('online_listings.audit.'.$action, ['name' => $row->name], 'bn'),
                changes: ['status' => [$from, $to]], business: (string) $row->business_id);
        }
    }

    /** The caller's own copy shows the new state too. */
    private static function copyTo(OnlineListing $listing, OnlineListing $row): void
    {
        $listing->setRawAttributes($row->getAttributes(), true);
    }

    private static function afterMove(Business $business, OnlineListing $listing, bool $withRules = true): void
    {
        ListingRefresh::listing($business, $listing, $withRules);
        PublicListings::forget();
        $listing->refresh();
    }
}
