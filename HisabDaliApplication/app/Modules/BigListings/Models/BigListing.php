<?php

namespace App\Modules\BigListings\Models;

use App\Models\Business;
use App\Modules\BigListings\Support\BigTerms;
use App\Modules\Items\Models\Item;
use App\Modules\Listings\Models\OnlineListing;
use App\Support\Display;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * M15.14 The facts of a vehicle or big machine beside its online listing.
 * Written by BigListings, BigTerms and BigFees only. The registration number
 * itself is never printed anywhere: pages use registration_shown. No
 * business scope, because buyers and admins read it too. Added by hand
 * (batch 17).
 */
class BigListing extends Model
{
    use HasUuids;

    public const FUELS = ['petrol', 'octane', 'diesel', 'cng', 'lpg', 'battery', 'hybrid', 'none'];

    public const CONDITIONS = ['new', 'recondition', 'used'];

    /** The same codes as the vehicle fields of personal ads (M80.16, batch 20). */
    public const GEARS = ['manual', 'auto'];

    public const PASTS = ['first_owner', 'second_owner', 'needs_repair', 'accident'];

    /** Papers: there, not there, or this thing has no such paper. */
    public const PAPER = ['yes', 'no', 'none'];

    public const FIXED = 'fixed';

    public const TALK = 'talk';

    public const ASK = 'ask';

    public const PRICES = [self::FIXED, self::TALK, self::ASK];

    protected $table = 'big_listings';

    protected $fillable = ['big_kind_id', 'big_brand_id', 'brand_text', 'model', 'made_year', 'km', 'fuel', 'gear', 'cc', 'past', 'condition', 'registration', 'fitness', 'fitness_until',
        'tax_token', 'tax_until', 'price_kind', 'price_paisa', 'item_id', 'call_mobile', 'view_days', 'view_from', 'view_to', 'view_place'];

    /** Not in the audit log, in JSON or in an export. */
    protected $hidden = ['registration_no', 'search_words'];

    protected $attributes = ['registration' => 'none', 'fitness' => 'none', 'tax_token' => 'none', 'price_kind' => self::FIXED, 'view_from' => '10:00', 'view_to' => '18:00', 'paid_days' => 0, 'calls' => 0];

    protected function casts(): array
    {
        return [
            'registration_no' => 'encrypted', 'made_year' => 'integer', 'km' => 'integer', 'cc' => 'integer', 'price_paisa' => 'integer', 'paid_days' => 'integer', 'calls' => 'integer',
            'fitness_until' => 'date:Y-m-d', 'tax_until' => 'date:Y-m-d', 'view_days' => 'array',
            'on_since' => 'datetime', 'shown_until' => 'datetime', 'end_told_at' => 'datetime', 'sold_at' => 'datetime',
        ];
    }

    public function listing(): BelongsTo
    {
        return $this->belongsTo(OnlineListing::class, 'online_listing_id')->withoutGlobalScope('business');
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function bigKind(): BelongsTo
    {
        return $this->belongsTo(BigKind::class);
    }

    public function bigBrand(): BelongsTo
    {
        return $this->belongsTo(BigBrand::class);
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class)->withoutGlobalScope('business');
    }

    public function fees(): HasMany
    {
        return $this->hasMany(BigListingFee::class)->orderByDesc('created_at');
    }

    public function isSold(): bool
    {
        return $this->sold_at !== null;
    }

    /** Its days in the shop have begun and are not over. */
    public function isRunning(): bool
    {
        return BigTerms::running($this);
    }

    /** The brand in the page language, or as the seller wrote it. */
    public function brandName(): ?string
    {
        return $this->bigBrand?->label() ?? (filled($this->brand_text) ? (string) $this->brand_text : null);
    }

    public function fuelLabel(?string $locale = null): ?string
    {
        return $this->fuel === null ? null : (string) __('big_listings.options.fuel.'.$this->fuel, [], $locale);
    }

    /** @param string $field gear or past */
    public function pickLabel(string $field, ?string $locale = null): ?string
    {
        return $this->{$field} === null ? null : (string) __('big_listings.options.'.$field.'.'.$this->{$field}, [], $locale);
    }

    public function conditionLabel(?string $locale = null): ?string
    {
        return $this->condition === null ? null : (string) __('big_listings.options.condition.'.$this->condition, [], $locale);
    }

    /** "আছে, 12-03-2027 পর্যন্ত"; null when this thing has no such paper. @param string $paper registration, fitness or tax_token */
    public function paperText(string $paper): ?string
    {
        if ($this->{$paper} === 'none') {
            return null;
        }

        $until = ['fitness' => $this->fitness_until, 'tax_token' => $this->tax_until][$paper] ?? null;

        return match (true) {
            $this->{$paper} === 'no' => (string) __('big_listings.paper.no'),
            $paper === 'registration' && filled($this->registration_shown) => (string) $this->registration_shown,
            $until !== null => (string) __($until->isPast() && ! $until->isToday() ? 'big_listings.paper.ended' : 'big_listings.paper.until', ['date' => Display::date($until)]),
            default => (string) __('big_listings.paper.yes'),
        };
    }

    public function auditType(): string
    {
        return 'big_listing';
    }

    public function auditLabel(): string
    {
        return (string) $this->listing()->value('name');
    }
}
