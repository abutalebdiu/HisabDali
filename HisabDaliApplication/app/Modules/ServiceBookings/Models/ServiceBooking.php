<?php

namespace App\Modules\ServiceBookings\Models;

use App\Models\Business;
use App\Models\User;
use App\Modules\ServiceCatalog\Models\ServiceItem;
use App\Modules\ServiceCatalog\Models\ServiceOption;
use App\Modules\ServiceProviders\Models\Provider;
use App\Support\Audit\Mask;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * M81.04 One booking of a service. Written only by
 * App\Modules\ServiceBookings\Support\Bookings.
 *
 *     requested ─provider confirms─▶ confirmed   (M81.06 goes on from here)
 *         │  ▲                           │
 *   says no, or no answer in time    calls it off
 *         ▼  │ the buyer picks another   │
 *        pick ◀──────────────────────────┘
 *
 *     requested, pick, confirmed ─the buyer─▶ cancelled
 *     requested, pick ─its time came─▶ lapsed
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

    public const CANCELLED = 'cancelled';

    public const LAPSED = 'lapsed';

    public const STATES = [self::REQUESTED, self::PICK, self::CONFIRMED, self::CANCELLED, self::LAPSED];

    /** These take a place in the provider's slot. */
    public const HOLDS = [self::REQUESTED, self::CONFIRMED];

    public const PAYMENTS = ['cash', 'bkash', 'nagad'];

    protected $table = 'service_bookings';

    protected $guarded = ['*'];

    protected $attributes = ['state' => self::REQUESTED, 'quantity' => 1, 'payment' => 'cash', 'warranty_days' => 0];

    protected function casts(): array
    {
        return ['service_name' => 'array', 'option_name' => 'array', 'quantity' => 'integer', 'unit_paisa' => 'integer', 'visit_paisa' => 'integer', 'estimate_paisa' => 'integer', 'warranty_days' => 'integer', 'day' => 'date:Y-m-d',
            'starts_at' => 'datetime', 'ends_at' => 'datetime', 'answer_by' => 'datetime', 'confirmed_at' => 'datetime', 'closed_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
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
