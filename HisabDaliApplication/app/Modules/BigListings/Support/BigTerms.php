<?php

namespace App\Modules\BigListings\Support;

use App\Models\Business;
use App\Modules\BigListings\Models\BigListing;
use App\Modules\BigListings\Models\BigListingFee;
use App\Modules\Listings\Models\OnlineListing;
use App\Modules\Listings\Support\ListingRefresh;
use App\Modules\Settings\ShopRules;
use App\Support\Audit\Audit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M15.14 How long a vehicle or machine may stand in the shop: the only place
 * that writes on_since and shown_until. While the admin takes a fee
 * (ShopRules::vehicleFee) the days begin when it was paid AND the listing
 * may be shown; until then it is held ("fee"), and when they are over it is
 * taken off ("ended") until the seller pays again. Without a fee it stays
 * without end, or for the free days of BigSettings. What stood in the shop
 * before a fee was switched on keeps its days. A pause or a sale does not
 * stop the clock. Added by hand (batch 17).
 */
final class BigTerms
{
    /** Days before the end from which the next days can be paid for. */
    public const RENEW_DAYS = 10;

    /** What it costs now, or null when it is free. @return array{paisa: int, days: int}|null */
    public static function fee(): ?array
    {
        $taka = ShopRules::vehicleFee();

        return $taka === null || $taka < 1 ? null : ['paisa' => $taka * 100, 'days' => max(1, (int) ShopRules::get('vehicle_days'))];
    }

    public static function running(BigListing $big): bool
    {
        return $big->on_since !== null && ($big->shown_until === null || $big->shown_until->isFuture());
    }

    /**
     * Its price and why it is held now, for ListingRefresh; begins its days
     * when they may begin.
     *
     * @return array{price_paisa: ?int, hold_reason: ?string}
     */
    public static function look(OnlineListing $listing, bool $forbidden): array
    {
        $big = BigListing::query()->where('online_listing_id', $listing->getKey())->first();
        $price = $big?->price_kind === BigListing::ASK ? null : $big?->price_paisa;

        if (! $listing->isLive()) {
            return ['price_paisa' => $price, 'hold_reason' => null];
        }

        return ['price_paisa' => $price, 'hold_reason' => match (true) {
            $big === null => 'item',
            $price === null && $big->price_kind !== BigListing::ASK => 'price',
            $forbidden => 'rule',
            default => self::begin($big),
        }];
    }

    /** May the seller pay for (more) days now? */
    public static function mayPay(BigListing $big): bool
    {
        return self::fee() !== null && ! $big->isSold() && $big->paid_days === 0
            && ! $big->fees()->where('state', BigListingFee::PENDING)->exists()
            && (! self::running($big) || ($big->shown_until !== null && $big->shown_until->lte(now()->addDays(self::RENEW_DAYS))));
    }

    /** Its free days are over and it may have as many again. */
    public static function mayRenew(BigListing $big): bool
    {
        return self::fee() === null && $big->on_since !== null && ! $big->isSold() && ! self::running($big);
    }

    public static function renew(Business $business, OnlineListing $listing, BigListing $big): void
    {
        DB::transaction(function () use ($business, $listing, $big) {
            $row = BigListing::query()->whereKey($big->getKey())->lockForUpdate()->firstOrFail();

            if (! self::mayRenew($row)) {
                throw new BigListingException('no_renew');
            }

            self::start($row, BigSettings::get('free_days'));
            Audit::record('commerce.seller.listing.renewed', $listing, summary: __('big_listings.audit.renewed', ['name' => $listing->name], 'bn'), business: $business);
        });

        ListingRefresh::listing($business, $listing->refresh());
    }

    /** Every hour: those whose days are over go off, and the seller hears it, once before and once after. */
    public static function run(): int
    {
        if (! Schema::hasTable('listing_viewings')) {
            return 0;
        }

        $told = 0;
        $free = self::fee() === null && BigSettings::get('free_days') === 0;
        $rows = BigListing::query()->whereNull('sold_at')->where('shown_until', '<=', now()->addDays(BigSettings::get('end_notice_days')))
            ->where(fn ($q) => $q->whereNull('end_told_at')->orWhere(fn ($w) => $w->where('shown_until', '<=', now())->whereColumn('end_told_at', '<', 'shown_until')))
            ->whereHas('listing', fn ($q) => $q->where('status', OnlineListing::LIVE))->with(['listing', 'business'])->get();

        foreach ($rows as $big) {
            $over = $big->shown_until->isPast();

            if ($over) {
                ListingRefresh::listing($big->business, $big->listing);
            }

            // Nothing to do for the seller: it goes on by itself, or was paid for in time.
            if ($free || $big->paid_days > 0 || ($over && self::running($big->refresh()))) {
                continue;
            }

            $big->forceFill(['end_told_at' => now()])->save();
            BigNotices::listing($big, $over ? 'ended' : 'ending');
            $told++;
        }

        return $told;
    }

    /** Null when it may be shown now, else fee or ended. */
    private static function begin(BigListing $big): ?string
    {
        return DB::transaction(function () use ($big) {
            $row = BigListing::query()->whereKey($big->getKey())->lockForUpdate()->firstOrFail();
            $running = self::running($row);

            if ($running && ($row->paid_days === 0 || $row->shown_until === null)) {
                return null;
            }

            if ($row->paid_days > 0) {
                self::start($row, $row->paid_days, $running);

                return null;
            }

            $free = BigSettings::get('free_days');

            if (self::fee() === null && ($row->on_since === null || $free === 0)) {
                self::start($row, $free);

                return null;
            }

            return $row->on_since === null ? 'fee' : 'ended';
        });
    }

    /** @param int $days 0 = without end */
    private static function start(BigListing $row, int $days, bool $after = false): void
    {
        $from = $after ? $row->shown_until->copy() : now();
        $row->forceFill([
            'on_since' => $after ? $row->on_since : now(), 'shown_until' => $days === 0 ? null : $from->addDays($days),
            'paid_days' => 0, 'end_told_at' => null,
        ])->save();
    }
}
