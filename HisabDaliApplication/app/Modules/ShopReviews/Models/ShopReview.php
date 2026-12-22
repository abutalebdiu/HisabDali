<?php

namespace App\Modules\ShopReviews\Models;

use App\Models\Business;
use App\Models\User;
use App\Modules\Listings\Models\OnlineListing;
use App\Modules\SellerOrders\Models\SellerOrder;
use App\Modules\SellerOrders\Models\SellerOrderLine;
use App\Support\BanglaInput;
use App\Support\Site\Locations;
use App\Support\Site\SampleCatalog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * M20.03 What a buyer thinks of one line of an order they got; made and
 * moved only by Reviews. It has no business scope because the buyer and
 * HisabDali open it with no business open: the seller's pages ask with
 * ofSeller(). Added by hand (batch 17).
 */
class ShopReview extends Model
{
    use HasUuids;

    /** The only reasons a review can be looked at and hidden for. Few stars are none. */
    public const REASONS = ['abuse', 'private', 'wrong_product'];

    /** Hidden for one of these, the stars do not count: they are about something else. The others keep their stars in the average. */
    public const NOT_COUNTED = ['wrong_product'];

    public const ASKED = 'open';

    public const KEPT = 'kept';

    public const HID = 'hidden';

    protected $table = 'shop_reviews';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'stars' => 'integer', 'written_at' => 'datetime', 'changed_at' => 'datetime', 'answered_at' => 'datetime', 'reported_at' => 'datetime',
            'hidden_at' => 'datetime', 'decided_at' => 'datetime',
        ];
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(SellerOrder::class, 'seller_order_id')->withoutGlobalScope('business');
    }

    public function line(): BelongsTo
    {
        return $this->belongsTo(SellerOrderLine::class, 'seller_order_line_id')->withoutGlobalScope('business');
    }

    public function listing(): BelongsTo
    {
        return $this->belongsTo(OnlineListing::class, 'online_listing_id')->withoutGlobalScope('business');
    }

    public function person(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function photos(): HasMany
    {
        return $this->hasMany(ShopReviewPhoto::class)->orderBy('sort');
    }

    /** What stood there before, the newest first; for HisabDali only. */
    public function versions(): HasMany
    {
        return $this->hasMany(ShopReviewVersion::class)->orderByDesc('created_at')->orderByDesc('id');
    }

    public function scopeOfSeller(Builder $query, Business $business): Builder
    {
        return $query->where('shop_reviews.business_id', $business->getKey());
    }

    /** By the product, the order's number, the seller or the words. */
    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $term = trim((string) $term);

        if ($term === '') {
            return $query;
        }

        $like = '%'.addcslashes(mb_strtolower($term), '%_\\').'%';
        $number = '%'.addcslashes(mb_strtolower((string) BanglaInput::digits($term)), '%_\\').'%';

        return $query->where(fn (Builder $q) => $q->whereRaw('lower(shop_reviews.body) like ?', [$like])
            ->orWhereHas('line', fn (Builder $l) => $l->whereRaw('lower(seller_order_lines.name) like ?', [$like]))
            ->orWhereHas('order', fn (Builder $o) => $o->whereRaw('lower(seller_orders.number) like ?', [$number]))
            ->orWhereHas('business', fn (Builder $b) => $b->whereRaw('lower(name) like ?', [$like])));
    }

    public function isHidden(): bool
    {
        return $this->hidden_at !== null;
    }

    /** Its stars are in the average. */
    public function counts(): bool
    {
        return ! $this->isHidden() || ! in_array($this->hidden_reason, self::NOT_COUNTED, true);
    }

    /** "করিম, ঢাকা"; somebody whose account is gone is "একজন ক্রেতা". */
    public function personLabel(): string
    {
        $district = Locations::district($this->district);

        return collect([$this->shown_name !== '' ? $this->shown_name : __('shop_review.somebody'), $district === null ? null : SampleCatalog::t($district)])->filter()->join(', ');
    }

    public function auditType(): string
    {
        return 'shop_review';
    }

    public function auditLabel(): string
    {
        return (string) $this->line?->title();
    }
}
