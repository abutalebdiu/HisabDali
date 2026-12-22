<?php

namespace App\Modules\ShopOffers\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Modules\Ledger\Support\Money;
use App\Modules\Listings\Models\OnlineListing;
use App\Modules\ShopOffers\Support\OfferBook;
use App\Modules\Stock\Support\Num;
use App\Support\Display;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Carbon;

/** M21.02 What a seller takes off the price from a first to a last day; written only by ShopOffers, read for prices by OfferBook. Added by hand (batch 18). */
class ShopOffer extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const PERCENT = 'percent';

    public const AMOUNT = 'amount';

    public const KINDS = [self::PERCENT, self::AMOUNT];

    public const ALL = 'all';

    public const LISTINGS = 'listings';

    public const SCOPES = [self::LISTINGS, self::ALL];

    /** What the lists say about it today. */
    public const STATES = ['running', 'waiting', 'over', 'stopped'];

    protected $table = 'shop_offers';

    protected $guarded = ['*'];

    protected static function booted(): void
    {
        $forget = fn () => OfferBook::now()->forget();
        static::saved($forget);
        static::deleted($forget);
    }

    protected function casts(): array
    {
        return [
            'percent_bp' => 'integer', 'off_paisa' => 'integer', 'starts_on' => 'date:Y-m-d', 'ends_on' => 'date:Y-m-d',
            'stopped_at' => 'datetime', 'begun_at' => 'datetime', 'over_at' => 'datetime',
        ];
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(ShopCampaign::class, 'shop_campaign_id');
    }

    public function listings(): BelongsToMany
    {
        return $this->belongsToMany(OnlineListing::class, 'shop_offer_listings', 'shop_offer_id', 'online_listing_id')->withoutGlobalScope('business');
    }

    public static function today(): string
    {
        return Carbon::now('Asia/Dhaka')->toDateString();
    }

    public function scopeRunning(Builder $query): Builder
    {
        return $query->whereNull('stopped_at')->where('starts_on', '<=', self::today())->where('ends_on', '>=', self::today());
    }

    public function scopeInState(Builder $query, string $state): Builder
    {
        return match ($state) {
            'running' => $this->scopeRunning($query),
            'waiting' => $query->whereNull('stopped_at')->where('starts_on', '>', self::today()),
            'over' => $query->whereNull('stopped_at')->where('ends_on', '<', self::today()),
            default => $query->whereNotNull('stopped_at'),
        };
    }

    public function stateNow(): string
    {
        $today = self::today();

        return match (true) {
            $this->stopped_at !== null => 'stopped',
            $this->starts_on->format('Y-m-d') > $today => 'waiting',
            $this->ends_on->format('Y-m-d') < $today => 'over',
            default => 'running',
        };
    }

    /** What one costs with it, or null when the offer would make it free. */
    public function priceOf(int $paisa): ?int
    {
        $new = $this->kind === self::PERCENT ? $paisa - Num::mulDiv($paisa, (int) $this->percent_bp, 10000) : $paisa - (int) $this->off_paisa;

        return $new >= 1 && $new < $paisa ? $new : null;
    }

    /** "১০% ছাড়", "প্রতি এককে ৳৫ ছাড়". */
    public function offLabel(): string
    {
        return (string) ($this->kind === self::PERCENT ? __('shop_offer.off.percent', ['percent' => Display::digits(rtrim(rtrim(Num::format((int) $this->percent_bp, 2), '0'), '.'))])
            : __('shop_offer.off.amount', ['amount' => Money::show((int) $this->off_paisa)]));
    }
}
