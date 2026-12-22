<?php

namespace App\Modules\PriceOffers\Models;

use App\Models\Business;
use App\Models\User;
use App\Modules\Quotations\Models\Quotation;
use App\Support\BanglaInput;
use App\Support\Display;
use App\Support\Site\Locations;
use App\Support\Site\SampleCatalog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * M16.05 One talk about a price, or one request for several goods; made and
 * moved only by PriceOffers. It has no business scope because buyers have
 * no business open: the seller's pages ask with ofSeller(). Added by hand
 * (batch 17).
 */
class PriceOffer extends Model
{
    use HasUuids;

    public const TALK = 'talk';

    public const QUOTE = 'quote';

    public const OPEN = 'open';

    public const AGREED = 'agreed';

    public const REFUSED = 'refused';

    public const WITHDRAWN = 'withdrawn';

    public const EXPIRED = 'expired';

    /** Everything agreed was ordered. */
    public const DONE = 'done';

    public const BUYER = 'buyer';

    public const SELLER = 'seller';

    public const SYSTEM = 'system';

    protected $table = 'price_offers';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['rounds' => 'integer', 'valid_until' => 'datetime', 'opened_at' => 'datetime', 'agreed_at' => 'datetime', 'closed_at' => 'datetime'];
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function buyer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function quotation(): BelongsTo
    {
        return $this->belongsTo(Quotation::class)->withoutGlobalScope('business');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(PriceOfferLine::class)->orderBy('line_no');
    }

    public function steps(): HasMany
    {
        return $this->hasMany(PriceOfferStep::class)->orderBy('step_no');
    }

    public function scopeOfSeller(Builder $query, Business $business): Builder
    {
        return $query->where('price_offers.business_id', $business->getKey());
    }

    public function scopeOfBuyer(Builder $query, User $user): Builder
    {
        return $query->where('price_offers.user_id', $user->getKey());
    }

    /** By its number, the buyer's name or a product. */
    public function scopeSearch(Builder $query, string $term): Builder
    {
        if ($term === '') {
            return $query;
        }

        $like = '%'.addcslashes(mb_strtolower($term), '%_\\').'%';
        $number = '%'.addcslashes(mb_strtolower((string) BanglaInput::digits($term)), '%_\\').'%';

        return $query->where(fn (Builder $q) => $q->whereRaw('lower(price_offers.number) like ?', [$number])->orWhereRaw('lower(price_offers.person_name) like ?', [$like])
            ->orWhereHas('lines', fn (Builder $l) => $l->whereRaw('lower(name) like ?', [$like])));
    }

    public function isOpen(): bool
    {
        return $this->state === self::OPEN;
    }

    public function waitsOn(string $side): bool
    {
        return $this->isOpen() && $this->waits_on === $side && $this->valid_until->isFuture();
    }

    /** The buyer can order at the agreed price now. */
    public function isLive(): bool
    {
        return $this->state === self::AGREED && $this->valid_until->isFuture();
    }

    public function stateLabel(): string
    {
        return (string) __($this->isOpen() ? 'price_offer.waits_on.'.$this->waits_on : 'price_offer.states.'.$this->state);
    }

    /** "মসুর ডাল" or "মসুর ডাল, ৩টা আরও". */
    public function title(?string $locale = null): string
    {
        $first = (string) $this->lines->first()?->name;
        $more = $this->lines->count() - 1;

        return $more > 0 ? (string) __('price_offer.and_more', ['name' => $first, 'count' => Display::number($more)], $locale) : $first;
    }

    public function areaLabel(): string
    {
        $district = Locations::district($this->district);

        return collect([$this->upazila, $district ? SampleCatalog::t($district) : null])->filter()->join(', ');
    }

    public function auditType(): string
    {
        return 'price_offer';
    }

    public function auditLabel(): string
    {
        return (string) $this->number;
    }
}
