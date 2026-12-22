<?php

namespace App\Modules\Featured\Models;

use App\Models\Business;
use App\Models\User;
use App\Modules\Listings\Models\OnlineListing;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * M21.03 One product put in front for some days: waiting (the money is
 * being checked) → approved (its days are to come or run) → ended or
 * stopped; or rejected. Made and changed only by FeaturedListings, and its
 * turn by FeaturedShow. Not tied to the open business: every page of the
 * seller asks by business_id. Added by hand (batch 18).
 */
class FeaturedListing extends Model
{
    use HasUuids;

    public const HOME = 'home';

    public const CATEGORY = 'category';

    public const SEARCH = 'search';

    public const PLACES = [self::HOME, self::CATEGORY, self::SEARCH];

    public const WAITING = 'waiting';

    public const APPROVED = 'approved';

    public const REJECTED = 'rejected';

    public const STOPPED = 'stopped';

    public const ENDED = 'ended';

    /** The admin's tabs: "running" and "later" are the two halves of approved. */
    public const TABS = [self::WAITING, 'running', 'later', self::ENDED, self::REJECTED, self::STOPPED];

    protected $table = 'featured_listings';

    protected $guarded = ['*'];

    protected $hidden = ['sender_account'];

    protected $attributes = ['state' => self::WAITING, 'is_free' => false, 'last_turn' => 0, 'day_paisa' => 0, 'fee_paisa' => 0];

    protected function casts(): array
    {
        return [
            'from_on' => 'date:Y-m-d', 'to_on' => 'date:Y-m-d', 'paid_on' => 'date:Y-m-d', 'days' => 'integer', 'is_free' => 'boolean',
            'day_paisa' => 'integer', 'fee_paisa' => 'integer', 'received_paisa' => 'integer', 'last_turn' => 'integer',
            'sender_account' => 'encrypted', 'decided_at' => 'datetime', 'stopped_at' => 'datetime',
        ];
    }

    public static function today(): string
    {
        return CarbonImmutable::now('Asia/Dhaka')->toDateString();
    }

    /** Its days run today. */
    public function scopeRunning(Builder $query): Builder
    {
        return $query->where('featured_listings.state', self::APPROVED)->where('from_on', '<=', self::today())->where('to_on', '>=', self::today());
    }

    public function scopeTab(Builder $query, string $tab): Builder
    {
        return match ($tab) {
            'running' => $query->running(),
            'later' => $query->where('state', self::APPROVED)->where('from_on', '>', self::today()),
            // Its last day is over and the job did not come by yet.
            self::ENDED => $query->where(fn (Builder $q) => $q->where('state', self::ENDED)->orWhere(fn (Builder $w) => $w->where('state', self::APPROVED)->where('to_on', '<', self::today()))),
            default => $query->where('state', $tab),
        };
    }

    /** By transaction ID, the business's name or the product's. */
    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $term = trim((string) $term);

        if ($term === '') {
            return $query;
        }

        $like = '%'.addcslashes(mb_strtolower($term), '%_\\').'%';

        return $query->where(fn (Builder $q) => $q->whereRaw('lower(txn_id) like ?', [$like])
            ->orWhereHas('business', fn (Builder $b) => $b->whereRaw('lower(name) like ?', [$like]))
            ->orWhereHas('listing', fn (Builder $l) => $l->whereRaw('lower(name) like ?', [$like])));
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function listing(): BelongsTo
    {
        return $this->belongsTo(OnlineListing::class, 'online_listing_id')->withoutGlobalScope('business');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function stopper(): BelongsTo
    {
        return $this->belongsTo(User::class, 'stopped_by');
    }

    public function isWaiting(): bool
    {
        return $this->state === self::WAITING;
    }

    /** What the pages call it: one of TABS. */
    public function stage(): string
    {
        return match (true) {
            $this->state !== self::APPROVED => $this->state,
            $this->from_on->toDateString() > self::today() => 'later',
            $this->to_on->toDateString() < self::today() => self::ENDED,
            default => 'running',
        };
    }

    public function canStop(): bool
    {
        return in_array($this->stage(), ['running', 'later'], true);
    }

    public function placeLabel(?string $locale = null): string
    {
        return (string) __('featured.places.'.$this->place, [], $locale);
    }

    public function methodLabel(): string
    {
        return $this->method === null ? '' : (string) __('invoice_payments.options.method.'.$this->method);
    }

    /** "••••5678", or a dash. */
    public function maskedAccount(): string
    {
        return $this->sender_last4 ? '••••'.$this->sender_last4 : '—';
    }

    public function auditType(): string
    {
        return 'featured_listing';
    }

    public function auditLabel(): string
    {
        return trim(($this->listing?->name ?? '').' '.($this->txn_id ?? ''));
    }
}
