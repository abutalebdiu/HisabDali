<?php

namespace App\Modules\ServiceBookings\Models;

use App\Models\Business;
use App\Models\User;
use App\Modules\ServiceBills\Models\ServiceBill;
use App\Modules\ServiceBookings\Support\BookingRules;
use App\Modules\ServiceCatalog\Models\ServiceItem;
use App\Modules\ServiceCatalog\Models\ServiceOption;
use App\Modules\ServiceCatalog\Support\ServiceTerms;
use App\Modules\ServiceJobs\Models\ServiceQuote;
use App\Modules\ServiceProviders\Models\Provider;
use App\Support\Audit\Mask;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * M81.04 One booking of a service. Written only by
 * App\Modules\ServiceBookings\Support\Bookings.
 *
 *     requested ─provider confirms─▶ confirmed ─sets off─▶ on_the_way ─buyer's code─▶ started ─buyer's code─▶ done   (M81.06, batch 23)
 *         │  ▲                           │
 *   says no, or no answer in time    calls it off
 *         ▼  │ the buyer picks another   │
 *        pick ◀──────────────────────────┘
 *
 *     confirmed, on_the_way ─nobody came, says the buyer─▶ pick (another day, ServiceJobs\Support\Jobs)
 *     requested, pick, confirmed, on_the_way ─the buyer─▶ cancelled; on_the_way ─nobody at home, says the provider─▶ cancelled
 *     requested, pick ─its time came─▶ lapsed; confirmed, on_the_way ─nobody touched it for days─▶ lapsed
 *
 * HisabDali never picks a provider by itself (owner). It has no business
 * scope: buyers read their own, the panel asks for its business. Added by
 * hand (batch 22).
 */
class ServiceBooking extends Model
{
    use HasUuids;

    public const REQUESTED = 'requested';

    public const PICK = 'pick';

    public const CONFIRMED = 'confirmed';

    public const ON_THE_WAY = 'on_the_way';

    public const STARTED = 'started';

    public const DONE = 'done';

    public const CANCELLED = 'cancelled';

    public const LAPSED = 'lapsed';

    public const STATES = [self::REQUESTED, self::PICK, self::CONFIRMED, self::ON_THE_WAY, self::STARTED, self::DONE, self::CANCELLED, self::LAPSED];

    /** The provider said yes and the job is not over. */
    public const GOING_ON = [self::CONFIRMED, self::ON_THE_WAY, self::STARTED];

    /** These take a place in the provider's slot. */
    public const HOLDS = [self::REQUESTED, ...self::GOING_ON];

    public const PAYMENTS = ['cash', 'bkash', 'nagad'];

    protected $table = 'service_bookings';

    protected $guarded = ['*'];

    protected $attributes = ['state' => self::REQUESTED, 'quantity' => 1, 'payment' => 'cash', 'warranty_days' => 0, 'terms' => '{}', 'moves' => 0];

    protected function casts(): array
    {
        return ['service_name' => 'array', 'option_name' => 'array', 'quantity' => 'integer', 'unit_paisa' => 'integer', 'visit_paisa' => 'integer', 'estimate_paisa' => 'integer', 'warranty_days' => 'integer', 'day' => 'date:Y-m-d',
            'starts_at' => 'datetime', 'ends_at' => 'datetime', 'answer_by' => 'datetime', 'confirmed_at' => 'datetime', 'closed_at' => 'datetime',
            'on_the_way_at' => 'datetime', 'started_at' => 'datetime', 'done_at' => 'datetime', 'reminded_at' => 'datetime', 'pick_until' => 'datetime', 'moves' => 'integer', 'terms' => 'array'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** M81.16 (batch 48): booked for an office or institution, at one of its places. */
    public function office(): BelongsTo
    {
        return $this->belongsTo(\App\Modules\ServiceOffices\Models\ServiceOffice::class, 'service_office_id');
    }

    /** Who of the office asked for it; user_id goes on to somebody else when they leave. */
    public function officeAsker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'office_asked_by');
    }

    public function officePlace(): BelongsTo
    {
        return $this->belongsTo(\App\Modules\ServiceOffices\Models\OfficePlace::class, 'office_place_id');
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(ServiceItem::class, 'service_item_id');
    }

    public function option(): BelongsTo
    {
        return $this->belongsTo(ServiceOption::class, 'service_option_id');
    }

    public function provider(): BelongsTo
    {
        return $this->belongsTo(Provider::class, 'service_provider_id');
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function asks(): HasMany
    {
        return $this->hasMany(BookingAsk::class, 'service_booking_id')->orderBy('asked_at')->orderBy('id');
    }

    public function photos(): HasMany
    {
        return $this->hasMany(BookingPhoto::class, 'service_booking_id')->orderBy('position');
    }

    public function steps(): HasMany
    {
        return $this->hasMany(BookingStep::class, 'service_booking_id')->orderBy('created_at')->orderBy('id');
    }

    public function quotes(): HasMany
    {
        return $this->hasMany(ServiceQuote::class, 'service_booking_id')->orderBy('no');
    }

    public function bills(): HasMany
    {
        return $this->hasMany(ServiceBill::class, 'service_booking_id')->orderBy('issued_at');
    }

    /** M81.13 (batch 24): the booking this free visit belongs to; null for every other one (ServiceWarranty\Support\Visits::isFree). */
    public function original(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function isGoingOn(): bool
    {
        return in_array($this->state, self::GOING_ON, true);
    }

    /** The buyer may pick somebody (else) until then: until the slot begins, or some days when it came back after its time. */
    public function pickUntil(): Carbon
    {
        return $this->pick_until ?? $this->starts_at;
    }

    /** Who and where show to the provider, and the provider's number to the buyer, so long after the work: the warranty, at least 7 days. Null while it is not done. */
    public function contactUntil(): ?Carbon
    {
        return $this->done_at?->copy()->addDays(max((int) BookingRules::get('contact_days'), $this->warranty_days));
    }

    public function contactOpen(): bool
    {
        return $this->isGoingOn() || ($this->state === self::DONE && (bool) $this->contactUntil()?->isFuture());
    }

    /** A rule about money as it stood when it was booked (ServiceTerms). */
    public function term(string $key): int|string
    {
        return ((array) $this->terms)[$key] ?? ServiceTerms::NONE[$key];
    }

    public function scopeHolding(Builder $query): Builder
    {
        return $query->whereIn('service_bookings.state', self::HOLDS);
    }

    /** The name of the service or of the option, in the language of the page. */
    public function words(string $what = 'service_name'): string
    {
        $names = (array) $this->{$what};

        return (string) ($names[app()->getLocale() === 'en' ? 'en' : 'bn'] ?? $names['bn'] ?? '');
    }

    public function maskedMobile(): string
    {
        return (string) Mask::mobile((string) $this->buyer_mobile);
    }

    public function auditType(): string
    {
        return 'service_booking';
    }

    public function auditLabel(): string
    {
        return (string) $this->number;
    }
}
