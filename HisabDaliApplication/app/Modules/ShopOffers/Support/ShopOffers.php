<?php

namespace App\Modules\ShopOffers\Support;

use App\Models\Business;
use App\Modules\Ledger\Support\Money;
use App\Modules\Listings\Models\OnlineListing;
use App\Modules\Listings\Support\ListingPrices;
use App\Modules\Listings\Support\ListingRefresh;
use App\Modules\Sales\Support\DiscountLimits;
use App\Modules\ShopOffers\Models\ShopCampaign;
use App\Modules\ShopOffers\Models\ShopOffer;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * M21.02 A seller's offers: the only writer of shop_offers. An offer lowers
 * the price itself (ListingPrices), so the sale, the VAT and HisabDali's
 * commission count from what the buyer really pays. Nobody gives more off
 * than the owner allows their role (M12.05, DiscountLimits). Once it has
 * begun, only its name and last day change: buyers must be able to trust
 * what they saw. Added by hand (batch 18).
 */
final class ShopOffers
{
    /**
     * @param  array{name: string, kind: string, percent_bp: ?int, off_paisa: ?int, scope: string, starts_on: string, ends_on: string, shop_campaign_id: ?string, listings: list<string>}  $data
     *
     * @throws PromotionException
     */
    public static function save(Business $business, ?ShopOffer $offer, array $data, ?string $userId): ShopOffer
    {
        if (! PromotionSettings::get('offers_on')) {
            throw new PromotionException('off');
        }

        return DB::transaction(function () use ($business, $offer, $data, $userId) {
            // One change of a shop's offers after the other, so the number of them is counted right.
            Business::query()->whereKey($business->getKey())->lockForUpdate()->first();
            $row = $offer === null ? new ShopOffer : ShopOffer::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereKey($offer->getKey())->lockForUpdate()->firstOrFail();
            $new = ! $row->exists;
            $begun = ! $new && $row->stateNow() !== 'waiting';

            if (! $new && in_array($row->stateNow(), ['over', 'stopped'], true)) {
                throw new PromotionException('closed');
            }

            if ($begun) {
                $data = ['name' => $data['name'], 'ends_on' => $data['ends_on']];
            }

            $row->forceFill(['business_id' => $business->getKey(), 'updated_by' => $userId] + ($new ? ['created_by' => $userId] : []) + array_diff_key($data, ['listings' => 1]));
            self::checkDays($row, $new);

            if ($new && ShopOffer::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereNull('stopped_at')->where('ends_on', '>=', ShopOffer::today())->count() >= (int) PromotionSettings::get('max_offers')) {
                throw new PromotionException('too_many', ['max' => Display::number(PromotionSettings::get('max_offers'))]);
            }

            if (! $begun) {
                $ids = $row->scope === ShopOffer::ALL ? [] : array_values(array_unique($data['listings'] ?? []));
                $listings = OnlineListing::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->goods()
                    ->when($row->scope !== ShopOffer::ALL, fn ($q) => $q->whereKey($ids))->with(['variants.item.baseUnit', 'variants.item.packUnit', 'variants.tiers'])->get();

                if ($row->scope !== ShopOffer::ALL && ($ids === [] || $listings->count() !== count($ids))) {
                    throw new PromotionException('no_products', field: 'listings');
                }

                self::checkOff($business, $row, $listings, $userId);
                $row->save();
                $row->listings()->sync($ids);
            } else {
                $row->save();
            }

            OfferBook::now()->forget();
            Audit::record('commerce.seller.shop_offer.'.($new ? 'created' : 'updated'), $row,
                summary: __('shop_offer.audit.'.($new ? 'created' : 'updated'), ['name' => $row->name, 'off' => $row->offLabel()], 'bn'), business: $business);
            DB::afterCommit(fn () => self::refresh($row));

            return $row;
        });
    }

    /** It ends now; orders already made keep their price. @param string $side seller or admin */
    public static function stop(ShopOffer $offer, string $side, ?string $reason, ?string $userId): ShopOffer
    {
        return DB::transaction(function () use ($offer, $side, $reason, $userId) {
            $row = ShopOffer::query()->withoutGlobalScope('business')->whereKey($offer->getKey())->lockForUpdate()->firstOrFail();

            if (in_array($row->stateNow(), ['over', 'stopped'], true)) {
                throw new PromotionException('closed');
            }

            $row->forceFill(['stopped_at' => now(), 'stopped_side' => $side, 'stop_reason' => $reason, 'updated_by' => $userId])->save();
            Audit::record('commerce.seller.shop_offer.stopped', $row,
                summary: __('shop_offer.audit.stopped', ['name' => $row->name], 'bn'), meta: array_filter(['reason' => $reason, 'side' => $side]), business: Business::query()->find($row->business_id));
            DB::afterCommit(fn () => self::refresh($row));

            return $row;
        });
    }

    /**
     * Every five minutes (routes/console.php): the price kept on the listings (order and filters of the shop's lists) follows
     * offers that began or ended. What a buyer pays never waits for this: ListingPrices asks the day itself.
     *
     * @return array{begun: int, over: int}
     */
    public static function run(): array
    {
        $done = ['begun' => 0, 'over' => 0];
        $today = ShopOffer::today();
        OfferBook::now()->forget();

        foreach (['begun' => fn ($q) => $q->whereNull('stopped_at')->where('starts_on', '<=', $today), 'over' => fn ($q) => $q->where(fn ($w) => $w->whereNotNull('stopped_at')->orWhere('ends_on', '<', $today))] as $key => $which) {
            foreach ($which(ShopOffer::query()->withoutGlobalScope('business')->whereNull($key.'_at'))->orderBy('id')->limit((int) PromotionSettings::get('batch'))->get() as $offer) {
                try {
                    self::refresh($offer);
                    $offer->forceFill([$key.'_at' => now()])->saveQuietly();
                    $done[$key]++;
                } catch (Throwable $e) {
                    Log::error('shop_offers.refresh failed', ['offer_id' => (string) $offer->getKey(), 'error' => $e->getMessage()]);
                }
            }
        }

        return $done;
    }

    /** After the switch for all shops. */
    public static function refreshAll(): void
    {
        ShopOffer::query()->withoutGlobalScope('business')->running()->each(fn (ShopOffer $o) => self::refresh($o));
    }

    private static function refresh(ShopOffer $offer): void
    {
        $business = Business::query()->find($offer->business_id);
        OfferBook::now()->forget();

        if ($business === null) {
            return;
        }

        OnlineListing::query()->withoutGlobalScope('business')->where('business_id', $offer->business_id)->goods()->where('status', OnlineListing::LIVE)
            ->when($offer->scope !== ShopOffer::ALL, fn ($q) => $q->whereIn('id', $offer->listings()->select('online_listings.id')))
            ->each(fn (OnlineListing $l) => ListingRefresh::listing($business, $l));
    }

    // -------------------------------------------------------------- inside

    private static function checkDays(ShopOffer $row, bool $new): void
    {
        [$from, $to] = [$row->starts_on->format('Y-m-d'), $row->ends_on->format('Y-m-d')];

        if ($new && $from < ShopOffer::today()) {
            throw new PromotionException('past', field: 'starts_on');
        }

        if ($to < $from || $to < ShopOffer::today()) {
            throw new PromotionException('ends_before', field: 'ends_on');
        }

        if (Carbon::parse($from)->diffInDays(Carbon::parse($to)) + 1 > ($max = (int) PromotionSettings::get('max_days'))) {
            throw new PromotionException('too_long', ['max' => Display::number($max)], 'ends_on');
        }

        if ($row->shop_campaign_id !== null) {
            $campaign = ShopCampaign::query()->find($row->shop_campaign_id);

            if ($campaign === null || ! $campaign->is_active) {
                throw new PromotionException('no_campaign', field: 'shop_campaign_id');
            }

            if ($from < $campaign->starts_on->format('Y-m-d') || $to > $campaign->ends_on->format('Y-m-d')) {
                throw new PromotionException('campaign_days', ['from' => Display::date($campaign->starts_on), 'to' => Display::date($campaign->ends_on)], 'ends_on');
            }
        }
    }

    /** Percent of every price against the admin's limit, the fair's least, and what the person's role may give. @param Collection<int, OnlineListing> $listings */
    private static function checkOff(Business $business, ShopOffer $row, Collection $listings, ?string $userId): void
    {
        $field = $row->kind === ShopOffer::PERCENT ? 'percent' : 'off';
        $limit = DiscountLimits::limitFor($business, $userId);
        $most = (int) PromotionSettings::get('max_percent') * 100;
        $least = $row->shop_campaign_id === null ? 0 : (int) $row->campaign->min_percent * 100;
        $rows = [];

        foreach ($listings as $listing) {
            foreach ($listing->variants as $variant) {
                if (($price = ListingPrices::base($business, $variant)) !== null) {
                    $rows[] = [$listing->title().(filled($variant->label) ? ' ('.$variant->label.')' : ''), $price];
                }
            }
        }

        // No price anywhere yet: the percent itself still has to keep the limits.
        foreach ($rows === [] ? [['', 1000000]] : $rows as [$name, $price]) {
            $new = $row->priceOf($price) ?? throw new PromotionException('nothing_left', ['item' => $name, 'price' => Money::show($price)], $field);
            $off = $price - $new;

            if ($off * 10000 > $price * $most) {
                throw new PromotionException('too_much', ['item' => $name, 'max' => Display::number(intdiv($most, 100))], $field);
            }

            if ($limit !== null && ! DiscountLimits::within($off, $price, $limit)) {
                throw new PromotionException('over_role', ['max' => Display::digits(rtrim(rtrim(number_format($limit, 2, '.', ''), '0'), '.'))], $field);
            }

            // Whole paisa: a hair under the least is still the least.
            if (($off + 1) * 10000 < $price * $least) {
                throw new PromotionException('campaign_less', ['item' => $name, 'min' => Display::number(intdiv($least, 100))], $field);
            }
        }
    }

    /** Percent off between two prices, whole, rounded down. */
    public static function percentOff(int $before, int $now): int
    {
        return $before > 0 && $now < $before ? intdiv(($before - $now) * 100, $before) : 0;
    }
}
