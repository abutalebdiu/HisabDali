<?php

namespace App\Modules\Classifieds\Models;

use App\Models\Business;
use App\Models\User;
use App\Modules\AccountSecurity\Support\Mobile;
use App\Modules\AdBoosts\Support\AdBoosts;
use App\Modules\AdPackages\Support\AdPackages;
use App\Modules\AdRatings\Models\AdRatingSum;
use App\Modules\Classifieds\Support\AdTree;
use App\Modules\Classifieds\Support\OptionLines;
use App\Modules\IdentityChecks\Models\IdentityCheck;
use App\Modules\SafeDeals\Support\SafeDealAds;
use App\Support\Audit\Mask;
use App\Support\Casts\JsonObject;
use App\Support\Display;
use App\Support\Site\Locations;
use App\Support\Site\SampleCatalog;
use App\Support\Site\Unions;
use App\Support\Site\Upazilas;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * M80.02 One personal ad, from the first words of a draft on. Written only by
 * App\Modules\Classifieds\Support\Ads and AdPhotos. Never bound to a route:
 * the poster's pages ask Ads::mine(), the admin's never see a draft, and the
 * public pages (M80.04) take only live().
 * Added by hand (batch 19).
 */
class Ad extends Model
{
    use HasUuids;

    /** Being written; waits for the admin; the admin wants something changed; seen by all; sold; the poster ended it; its days are over; refused or taken down. */
    public const STATES = [self::DRAFT, self::REVIEW, self::FIX, self::LIVE, self::SOLD, self::CLOSED, self::EXPIRED, self::REJECTED];

    public const DRAFT = 'draft';

    public const REVIEW = 'review';

    public const FIX = 'fix';

    public const LIVE = 'live';

    public const SOLD = 'sold';

    public const CLOSED = 'closed';

    public const EXPIRED = 'expired';

    public const REJECTED = 'rejected';

    public const PRICE_TYPES = ['total', 'per_month', 'from'];

    public const CONTACTS = ['phone_chat', 'chat'];

    protected $table = 'ads';

    protected $guarded = ['*'];

    protected $attributes = [
        'state' => self::DRAFT, 'title' => '', 'price_type' => 'total', 'negotiable' => false, 'exchange' => false,
        'details' => '{}', 'contact_mode' => 'phone_chat', 'whatsapp' => false, 'flags' => '[]',
    ];

    /** Numbers never travel with the ad by accident. */
    protected $hidden = ['contact_mobile', 'proved_mobile'];

    protected function casts(): array
    {
        return [
            'price_paisa' => 'integer', 'negotiable' => 'boolean', 'exchange' => 'boolean', 'whatsapp' => 'boolean', 'details' => JsonObject::class,
            'rules_version' => 'integer', 'rules_agreed_at' => 'datetime', 'submitted_at' => 'datetime', 'counted_at' => 'datetime', 'live_at' => 'datetime',
            'expires_at' => 'datetime', 'closed_at' => 'datetime', 'touched_at' => 'datetime',
            // Batch 20.
            'flags' => 'array', 'reviewed_at' => 'datetime', 'listed_at' => 'datetime', 'renewed_at' => 'datetime', 'warned_at' => 'datetime', 'low_until' => 'datetime', 'held_at' => 'datetime',
            'top_until' => 'datetime', 'urgent_until' => 'datetime', 'highlight_until' => 'datetime', 'spotlight_until' => 'datetime', 'sold_at' => 'datetime', 'sold_paisa' => 'integer',
            // Batch 22 (M80.12): TOP by the package of its business.
            'package_top_until' => 'datetime',
            // Batch 48 (M80.18): a safe deal has it now; written only by SafeDealAds.
            'reserved_at' => 'datetime',
            // Batch 48 (M80.17): words of the AI are still in it; "is it still there?" is answered by itself.
            'ai_words' => 'boolean', 'auto_there' => 'boolean',
        ];
    }

    /** M80.11: what was paid for the ad starts when it goes live, and its money goes back when we end it. Whoever moves the state holds the row. */
    protected static function booted(): void
    {
        // One listener that answers nothing: "false" would stop the ones after it.
        static::updated(function (Ad $ad): void {
            if ($ad->wasChanged('state')) {
                AdBoosts::stateChanged($ad);
                // M80.12: one that is over leaves its place on top of the package to another.
                AdPackages::stateChanged($ad);
                // M80.18 (batch 48): wishes for a safe deal end with the ad.
                SafeDealAds::stateChanged($ad);
            }
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    /** M80.13: there while the poster has the verified mark. */
    public function identityMark(): HasOne
    {
        return $this->hasOne(IdentityCheck::class, 'user_id', 'user_id')->where('state', IdentityCheck::VERIFIED)->select(['id', 'user_id']);
    }

    /** M80.13: whose mark counts is who the ad is from: the owner of the shop, or the person. No question more when AdCatalog::WITH is loaded. */
    public function isVerified(): bool
    {
        return $this->business_id === null ? $this->identityMark !== null : $this->business?->ownerMark !== null;
    }

    /** The same as a condition; both lists of people are read once for the whole query. */
    public static function verifiedSql(): string
    {
        return "(case when ads.business_id is null then ads.user_id in (select ic.user_id from identity_checks ic where ic.state = 'verified')"
            ." else ads.business_id in (select b.id from businesses b join identity_checks ic on ic.user_id = b.owner_id and ic.state = 'verified') end)";
    }

    /** M80.15 (batch 24): the added stars of the poster; none while nobody said anything. */
    public function posterStars(): HasOne
    {
        return $this->hasOne(AdRatingSum::class, 'user_id', 'user_id');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(AdCategory::class, 'ad_category_id');
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(AdBrand::class, 'ad_brand_id');
    }

    public function brandModel(): BelongsTo
    {
        return $this->belongsTo(AdModel::class, 'ad_model_id');
    }

    public function photos(): HasMany
    {
        return $this->hasMany(AdPhoto::class)->orderBy('sort')->orderBy('id');
    }

    public function isDraft(): bool
    {
        return $this->state === self::DRAFT;
    }

    /** Approved and its days are not over; isShown() says whether everybody really sees it. */
    public function isLive(): bool
    {
        return $this->state === self::LIVE && ($this->expires_at === null || $this->expires_at->isFuture());
    }

    public function scopeLive(Builder $query): Builder
    {
        return $query->where('ads.state', self::LIVE)->where(fn (Builder $q) => $q->whereNull('ads.expires_at')->orWhere('ads.expires_at', '>', now()));
    }

    /**
     * What everybody sees: live, not held for an admin's look, and the poster
     * is there and neither hidden nor shut out. The one question of every
     * public page, list and search (batch 20).
     */
    public function scopeShown(Builder $query): Builder
    {
        return $query->live()->whereNull('ads.held_at')
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('users')->whereColumn('users.id', 'ads.user_id')->where('users.status', 'active'))
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('ad_sanctions')->whereColumn('ad_sanctions.user_id', 'ads.user_id')->whereIn('ad_sanctions.kind', [AdSanction::HIDDEN, AdSanction::BANNED])
                ->whereNull('ad_sanctions.lifted_at')->where('ad_sanctions.from_at', '<=', now())->where(fn ($w) => $w->whereNull('ad_sanctions.until_at')->orWhere('ad_sanctions.until_at', '>', now())));
    }

    public function isShown(): bool
    {
        return $this->exists && $this->isLive() && $this->held_at === null && static::query()->shown()->whereKey($this->getKey())->exists();
    }

    /** One of top, urgent, highlight, spotlight runs now (M80.11). */
    public function has(string $mark): bool
    {
        return $this->{$mark.'_until'}?->isFuture() ?? false;
    }

    /** On top now: paid for this ad (M80.11), or by the package of its business (M80.12); not while it is put at the end. */
    public function onTop(): bool
    {
        return $this->has('top') || (($this->package_top_until?->isFuture() ?? false) && ! ($this->low_until?->isFuture() ?? false));
    }

    /** What an admin may see: never a draft, also not one that was taken back to be changed. */
    public function scopeSent(Builder $query): Builder
    {
        return $query->where('state', '!=', self::DRAFT);
    }

    /** With a picture that stands in somebody else's ad as well (M80.03). */
    public function scopeRepeated(Builder $query): Builder
    {
        return $query->whereExists(fn ($q) => $q->selectRaw('1')->from('ad_photos')->join('ad_photo_matches', fn ($j) => $j->on('ad_photo_matches.ad_photo_id', '=', 'ad_photos.id')->orOn('ad_photo_matches.earlier_photo_id', '=', 'ad_photos.id'))
            ->whereColumn('ad_photos.ad_id', 'ads.id'));
    }

    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $term = trim((string) $term);

        if ($term === '') {
            return $query;
        }

        $like = '%'.addcslashes(mb_strtolower($term), '%_\\').'%';

        return $query->where(fn (Builder $q) => $q->whereRaw('lower(number) like ?', [$like])->orWhereRaw('lower(title) like ?', [$like])->orWhereRaw('lower(contact_name) like ?', [$like]));
    }

    public function shownTitle(): string
    {
        return $this->title === '' ? (string) __('classifieds.no_title') : (string) $this->title;
    }

    /** "৳১৮,০০০/মাস"; null while there is no price. */
    public function priceLabel(): ?string
    {
        if ($this->price_paisa === null) {
            return null;
        }

        $amount = preg_replace('/\.[0০]{2}$/u', '', Display::money(intdiv($this->price_paisa, 100)));

        return match ($this->price_type) {
            'per_month' => (string) __('market.ads.per_month', ['amount' => $amount]),
            'from' => (string) __('market.ads.price_from', ['amount' => $amount]),
            default => (string) $amount,
        };
    }

    public function conditionLabel(?string $locale = null): ?string
    {
        if ($this->condition === null) {
            return null;
        }

        $names = $this->category === null ? null : (AdTree::conditions($this->category)[$this->condition] ?? null);

        return $names === null ? $this->condition : OptionLines::label($names, $locale);
    }

    public function brandLabel(): ?string
    {
        return $this->brand?->label() ?? $this->brand_name;
    }

    public function modelLabel(): ?string
    {
        return $this->brandModel?->name ?? $this->model_name;
    }

    /** "মিরপুর ১০, সাভার, ঢাকা". */
    public function placeLabel(): string
    {
        $district = Locations::district($this->district);

        return collect([$this->area, $this->union_name === null || $this->union_name === $this->area ? null : Unions::label($this->district, $this->upazila, $this->union_name), $this->upazila === null ? null : Upazilas::label($this->district, $this->upazila), $district ? SampleCatalog::t($district) : null])->filter()->join(', ');
    }

    /** What the poster filled in, in the category's order. @return list<array{key: string, label: string, value: string, in_list: bool}> */
    public function facts(): array
    {
        $out = [];

        foreach ([['brand', $this->brandLabel()], ['model', $this->modelLabel()]] as [$key, $value]) {
            if ($value !== null && $value !== '') {
                $out[] = ['key' => $key, 'label' => (string) __('classifieds.fields.'.$key), 'value' => (string) $value, 'in_list' => true];
            }
        }

        if ($this->category === null) {
            return $out;
        }

        $details = (array) $this->details;

        foreach (AdTree::fields($this->category, all: true) as $field) {
            if (isset($details[$field->key]) && $details[$field->key] !== '') {
                $out[] = ['key' => $field->key, 'label' => $field->label(), 'value' => $field->show((string) $details[$field->key]), 'in_list' => $field->in_list];
            }
        }

        return $out;
    }

    /** The number buyers would call is the account's proved one, or passed its own code. */
    public function contactProved(?User $user = null): bool
    {
        $user ??= $this->user;
        $mobile = Mobile::normalize($this->contact_mobile);

        return $mobile !== null && (($user?->mobile_verified_at !== null && $mobile === Mobile::normalize($user->mobile)) || $mobile === Mobile::normalize($this->proved_mobile));
    }

    /** Only the last four digits, for the admin. */
    public function maskedMobile(): string
    {
        return $this->contact_mobile === null ? '—' : Display::digits(Mask::mobile($this->contact_mobile));
    }

    /** Never the title: the audit log is no second copy of the ad. */
    public function auditLabel(): string
    {
        return (string) ($this->number ?? '-');
    }
}
