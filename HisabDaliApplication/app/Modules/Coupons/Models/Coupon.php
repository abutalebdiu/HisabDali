<?php

namespace App\Modules\Coupons\Models;

use App\Models\Business;
use App\Models\ProductCategory;
use App\Modules\Ledger\Support\Money;
use App\Modules\Listings\Models\OnlineListing;
use App\Modules\ShopOffers\Models\ShopOffer;
use App\Modules\Stock\Support\Num;
use App\Support\Display;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * M21.01 A code that makes an order cheaper: a seller's, or HisabDali's own
 * when it has no business. Written only by Coupons. It belongs to no open
 * business by itself, so every page asks with ofSeller() or ofPlatform().
 * Added by hand (batch 18).
 */
class Coupon extends Model
{
    use HasUuids;

    public const PERCENT = 'percent';

    public const AMOUNT = 'amount';

    public const KINDS = [self::PERCENT, self::AMOUNT];

    public const ALL = 'all';

    public const LISTINGS = 'listings';

    protected $table = 'coupons';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'percent_bp' => 'integer', 'off_paisa' => 'integer', 'max_off_paisa' => 'integer', 'min_items_paisa' => 'integer', 'budget_paisa' => 'integer',
            'max_uses' => 'integer', 'per_buyer' => 'integer', 'first_order' => 'boolean', 'is_public' => 'boolean',
            'starts_on' => 'date:Y-m-d', 'ends_on' => 'date:Y-m-d', 'stopped_at' => 'datetime',
        ];
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ProductCategory::class, 'category_id');
    }

    public function listings(): BelongsToMany
    {
        return $this->belongsToMany(OnlineListing::class, 'coupon_listings', 'coupon_id', 'online_listing_id')->withoutGlobalScope('business');
    }

    public function uses(): HasMany
    {
        return $this->hasMany(CouponUse::class);
    }

    public function scopeOfSeller(Builder $query, Business $business): Builder
    {
        return $query->where('coupons.business_id', $business->getKey());
    }

    public function scopeOfPlatform(Builder $query): Builder
    {
        return $query->whereNull('coupons.business_id');
    }

    public function scopeInState(Builder $query, string $state): Builder
    {
        $today = ShopOffer::today();

        return match ($state) {
            'running' => $query->whereNull('stopped_at')->where('starts_on', '<=', $today)->where('ends_on', '>=', $today),
            'waiting' => $query->whereNull('stopped_at')->where('starts_on', '>', $today),
            'over' => $query->whereNull('stopped_at')->where('ends_on', '<', $today),
            default => $query->whereNotNull('stopped_at'),
        };
    }

    public function stateNow(): string
    {
        $today = ShopOffer::today();

        return match (true) {
            $this->stopped_at !== null => 'stopped',
            $this->starts_on->format('Y-m-d') > $today => 'waiting',
            $this->ends_on->format('Y-m-d') < $today => 'over',
            default => 'running',
        };
    }

    public function isPlatform(): bool
    {
        return $this->business_id === null;
    }

    /** "১০% ছাড়, সর্বোচ্চ ৳২০০", "৳১০০ ছাড়". */
    public function offLabel(): string
    {
        if ($this->kind === self::AMOUNT) {
            return (string) __('coupon.off.amount', ['amount' => Money::show((int) $this->off_paisa)]);
        }

        $percent = Display::digits(rtrim(rtrim(Num::format((int) $this->percent_bp, 2), '0'), '.'));

        return (string) ($this->max_off_paisa === null ? __('coupon.off.percent', ['percent' => $percent]) : __('coupon.off.percent_max', ['percent' => $percent, 'max' => Money::show((int) $this->max_off_paisa)]));
    }
}
