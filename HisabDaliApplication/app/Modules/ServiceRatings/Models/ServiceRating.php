<?php

namespace App\Modules\ServiceRatings\Models;

use App\Models\Business;
use App\Models\User;
use App\Modules\ServiceBookings\Models\ServiceBooking;
use App\Modules\ServiceProviders\Models\Provider;
use App\Support\BanglaInput;
use App\Support\Site\Locations;
use App\Support\Site\SampleCatalog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * M81.12 What one side of a job thinks of the other; written only by
 * App\Modules\ServiceRatings\Support\Ratings and RatingDesk. It has no
 * business scope: the buyer, everybody and HisabDali read it with no
 * business open. Added by hand (batch 24).
 */
class ServiceRating extends Model
{
    use HasUuids;

    /** Who wrote it. */
    public const BUYER = 'buyer';

    public const PROVIDER = 'provider';

    /** The ready words of each side (lang service_rating.words); each stands with its opposite. */
    public const WORDS = [
        self::BUYER => ['on_time', 'good_work', 'agreed_price', 'clean', 'polite', 'late', 'poor_work', 'higher_price', 'messy', 'rude'],
        self::PROVIDER => ['at_home', 'paid', 'right_address', 'polite', 'not_home', 'paid_late', 'wrong_address', 'rude'],
    ];

    /** The only reasons one can be looked at and hidden for. Few stars are none. */
    public const REASONS = ['abuse', 'private', 'wrong_job'];

    /** Hidden for one of these, the stars do not count: they are about something else. The others keep their stars in the average. */
    public const NOT_COUNTED = ['wrong_job'];

    public const ASKED = 'open';

    public const KEPT = 'kept';

    public const HID = 'hidden';

    protected $table = 'service_ratings';

    protected $guarded = ['*'];

    protected $attributes = ['words' => '[]', 'earlier' => '[]', 'shown_name' => ''];

    protected function casts(): array
    {
        return ['stars' => 'integer', 'words' => 'array', 'earlier' => 'array', 'written_at' => 'datetime', 'changed_at' => 'datetime', 'opened_at' => 'datetime',
            'answered_at' => 'datetime', 'reported_at' => 'datetime', 'hidden_at' => 'datetime', 'decided_at' => 'datetime'];
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(ServiceBooking::class, 'service_booking_id');
    }

    public function provider(): BelongsTo
    {
        return $this->belongsTo(Provider::class, 'service_provider_id');
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function person(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** Of buyers, and to be seen by everybody (hidden ones stand there with their reason). */
    public function scopeShown(Builder $query): Builder
    {
        return $query->where('service_ratings.side', self::BUYER)->whereNotNull('service_ratings.opened_at');
    }

    /** Its stars are in the average. */
    public function scopeCounted(Builder $query): Builder
    {
        return $query->whereNotNull('service_ratings.opened_at')->where(fn (Builder $q) => $q->whereNull('service_ratings.hidden_reason')->orWhereNotIn('service_ratings.hidden_reason', self::NOT_COUNTED));
    }

    /** By the number of the booking, the provider or the words. */
    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $term = trim((string) $term);
        $like = fn (string $s) => '%'.addcslashes(mb_strtolower($s), '%_\\').'%';

        return $term === '' ? $query : $query->where(fn (Builder $q) => $q->whereRaw('lower(service_ratings.body) like ?', [$like($term)])
            ->orWhereHas('booking', fn (Builder $b) => $b->whereRaw('lower(service_bookings.number) like ?', [$like((string) BanglaInput::digits($term))]))
            ->orWhereHas('provider', fn (Builder $p) => $p->whereRaw('lower(service_providers.name) like ?', [$like($term)])));
    }

    public function isHidden(): bool
    {
        return $this->hidden_at !== null;
    }

    public function isOpen(): bool
    {
        return $this->opened_at !== null;
    }

    public function counts(): bool
    {
        return ! $this->isHidden() || ! in_array($this->hidden_reason, self::NOT_COUNTED, true);
    }

    /** "সময়মতো এসেছেন, ভালো কাজ" @return list<string> */
    public function wordLabels(): array
    {
        return array_map(fn (string $w) => (string) __('service_rating.words.'.$this->side.'.'.$w), array_values(array_intersect(self::WORDS[$this->side], (array) $this->words)));
    }

    /** "করিম, ঢাকা"; somebody whose account is gone is "একজন ক্রেতা". */
    public function personLabel(): string
    {
        $district = Locations::district($this->district);

        return collect([$this->shown_name !== '' ? $this->shown_name : __('service_rating.somebody'), $district === null ? null : SampleCatalog::t($district)])->filter()->join(', ');
    }

    public function auditType(): string
    {
        return 'service_rating';
    }

    public function auditLabel(): string
    {
        return (string) $this->booking?->number;
    }
}
