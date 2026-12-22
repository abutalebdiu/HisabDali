<?php

namespace App\Modules\Coupons\Support;

use App\Models\Business;
use App\Models\ProductCategory;
use App\Modules\Coupons\Models\Coupon;
use App\Modules\Listings\Models\OnlineListing;
use App\Modules\Sales\Support\DiscountLimits;
use App\Modules\ShopOffers\Models\ShopOffer;
use App\Modules\ShopOffers\Support\PromotionSettings;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M21.01 Making, changing and stopping coupons: the only writer of coupons.
 * A seller's own is paid by the seller (less sales income); one of HisabDali
 * is paid by HisabDali, needs a limit of money and its own switch. After the
 * first use only the name, the last day, the limits and "show it" change.
 * What it takes off an order is CouponCount, who used it CouponUses. Added
 * by hand (batch 18).
 */
final class Coupons
{
    /** What may change after the first day. */
    private const LATER = ['name', 'ends_on', 'max_uses', 'per_buyer', 'is_public', 'budget_paisa'];

    /** Are coupons of this side switched on? */
    public static function on(bool $platform): bool
    {
        return (bool) PromotionSettings::get($platform ? 'platform_coupons_on' : 'coupons_on');
    }

    /**
     * @param  Business|null  $business  null for one of HisabDali
     * @param  array<string, mixed>  $data  the columns, and listings (ids)
     *
     * @throws CouponException
     */
    public static function save(?Business $business, ?Coupon $coupon, array $data, ?string $userId): Coupon
    {
        if (! self::on($business === null)) {
            throw new CouponException('off');
        }

        try {
            return DB::transaction(function () use ($business, $coupon, $data, $userId) {
                $business === null ? DB::select("SELECT pg_advisory_xact_lock(hashtext('coupons.platform'))") : Business::query()->whereKey($business->getKey())->lockForUpdate()->first();
                $row = $coupon === null ? new Coupon : self::own($business)->whereKey($coupon->getKey())->lockForUpdate()->firstOrFail();
                $new = ! $row->exists;

                if (! $new && in_array($row->stateNow(), ['over', 'stopped'], true)) {
                    throw new CouponException('closed');
                }

                $fixed = ! $new && ($row->stateNow() === 'running' || $row->uses()->exists());
                $row->forceFill(['business_id' => $business?->getKey(), 'updated_by' => $userId] + ($new ? ['created_by' => $userId] : [])
                    + ($fixed ? array_intersect_key($data, array_flip(self::LATER)) : array_diff_key($data, ['listings' => 1])));
                self::check($business, $row, $new, $userId);
                $ids = $row->scope === Coupon::LISTINGS && ! $fixed ? array_values(array_unique($data['listings'] ?? [])) : [];

                if ($row->scope === Coupon::LISTINGS && ! $fixed && ($ids === [] || $business === null
                    || OnlineListing::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->goods()->whereKey($ids)->count() !== count($ids))) {
                    throw new CouponException('no_products', field: 'listings');
                }

                $row->save();
                $fixed || $row->listings()->sync($ids);
                Audit::record(($business === null ? 'platform' : 'commerce.seller').'.coupon.'.($new ? 'created' : 'updated'), $row,
                    summary: __('coupon.audit.'.($new ? 'created' : 'updated'), ['code' => $row->code, 'off' => $row->offLabel()], 'bn'), business: $business ?? false);

                return $row;
            });
        } catch (UniqueConstraintViolationException) {
            throw new CouponException('code_taken', field: 'code');
        }
    }

    /** Nobody can use it any more; orders already made keep it. @param string $side seller or admin */
    public static function stop(Coupon $coupon, string $side, ?string $reason, ?string $userId): Coupon
    {
        return DB::transaction(function () use ($coupon, $side, $reason, $userId) {
            $row = Coupon::query()->whereKey($coupon->getKey())->lockForUpdate()->firstOrFail();

            if (in_array($row->stateNow(), ['over', 'stopped'], true)) {
                throw new CouponException('closed');
            }

            $row->forceFill(['stopped_at' => now(), 'stopped_side' => $side, 'stop_reason' => $reason, 'updated_by' => $userId])->save();
            Audit::record(($row->isPlatform() ? 'platform' : 'commerce.seller').'.coupon.stopped', $row,
                summary: __('coupon.audit.stopped', ['code' => $row->code], 'bn'), meta: array_filter(['reason' => $reason, 'side' => $side]), business: $row->business ?? false);

            return $row;
        });
    }

    /** Codes a shop shows to everybody, for its pages. @return Collection<int, Coupon> */
    public static function shown(Business|string $business, ?OnlineListing $listing = null): Collection
    {
        $id = $business instanceof Business ? $business->getKey() : $business;

        return Coupon::query()->inState('running')->where('is_public', true)
            ->where(fn ($q) => $q->when(self::on(false), fn ($w) => $w->where('business_id', $id), fn ($w) => $w->whereRaw('false'))
                ->when(self::on(true), fn ($w) => $w->orWhereNull('business_id')))
            ->with(['category', 'listings:id'])->orderByRaw('business_id is null')->orderBy('ends_on')->limit(5)->get()
            ->filter(fn (Coupon $c) => $listing === null || CouponCount::fits($c, $listing))->values();
    }

    private static function own(?Business $business)
    {
        return $business === null ? Coupon::query()->ofPlatform() : Coupon::query()->ofSeller($business);
    }

    private static function check(?Business $business, Coupon $row, bool $new, ?string $userId): void
    {
        [$from, $to, $today] = [$row->starts_on->format('Y-m-d'), $row->ends_on->format('Y-m-d'), ShopOffer::today()];

        if ($new && $from < $today) {
            throw new CouponException('past', field: 'starts_on');
        }

        if ($to < $from || $to < $today) {
            throw new CouponException('ends_before', field: 'ends_on');
        }

        if (Carbon::parse($from)->diffInDays(Carbon::parse($to)) + 1 > ($max = (int) PromotionSettings::get('max_days'))) {
            throw new CouponException('too_long', ['max' => Display::number($max)], 'ends_on');
        }

        if ($new && self::own($business)->whereNull('stopped_at')->where('ends_on', '>=', $today)->count() >= ($most = (int) PromotionSettings::get('max_coupons'))) {
            throw new CouponException('too_many', ['max' => Display::number($most)]);
        }

        if ($row->max_uses !== null && $row->exists && $row->max_uses < CouponUses::count($row)) {
            throw new CouponException('fewer_than_used', field: 'max_uses');
        }

        if ($row->category_id !== null && ProductCategory::query()->whereKey($row->category_id)->doesntExist()) {
            throw new CouponException('no_category', field: 'category_id');
        }

        $percent = $row->kind === Coupon::PERCENT;

        if ($percent && $row->percent_bp > (int) PromotionSettings::get('max_percent') * 100) {
            throw new CouponException('too_much', ['max' => Display::number(PromotionSettings::get('max_percent'))], 'percent');
        }

        if ($business === null) {
            return;
        }

        // The owner's limit of the person's role (M12.05): a fixed sum counts against the smallest order it is for.
        $limit = DiscountLimits::limitFor($business, $userId);

        if ($limit !== null && ! ($percent ? DiscountLimits::within((int) $row->percent_bp, 10000, $limit) : DiscountLimits::within((int) $row->off_paisa, (int) $row->min_items_paisa, $limit))) {
            throw new CouponException($percent ? 'over_role' : 'over_role_amount', ['max' => Display::digits(rtrim(rtrim(number_format($limit, 2, '.', ''), '0'), '.'))], $percent ? 'percent' : 'off');
        }
    }
}
