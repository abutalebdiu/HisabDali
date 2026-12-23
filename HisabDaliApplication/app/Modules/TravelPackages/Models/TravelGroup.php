<?php

namespace App\Modules\TravelPackages\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\Operation;
use App\Support\Display;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * M44.01 A package on a day of departure, with seats and prices:
 *
 *     planned ─▶ active (bookings may be taken) ─▶ travelling ─▶ completed
 *        └──────────┴─▶ cancelled (only when no booking stands)
 *
 * state is the status of its operation (type travel_group), which also holds
 * its number (TG-…). Written only by Support\Groups. Added by hand (batch 27).
 */
class TravelGroup extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const PLANNED = 'planned';

    public const ACTIVE = 'active';

    public const TRAVELLING = 'travelling';

    public const COMPLETED = 'completed';

    public const CANCELLED = 'cancelled';

    public const STATES = [self::PLANNED, self::ACTIVE, self::TRAVELLING, self::COMPLETED, self::CANCELLED];

    protected $table = 'travel_groups';

    protected $guarded = ['*'];

    protected $attributes = ['booking_open' => true, 'state' => self::PLANNED];

    protected function casts(): array
    {
        return ['departs_on' => 'date:Y-m-d', 'returns_on' => 'date:Y-m-d', 'book_until' => 'date:Y-m-d', 'seats' => 'integer', 'booking_open' => 'boolean', 'gather_at' => 'immutable_datetime'];
    }

    public function operation(): BelongsTo
    {
        return $this->belongsTo(Operation::class)->withoutGlobalScope('business');
    }

    public function package(): BelongsTo
    {
        return $this->belongsTo(TravelPackage::class, 'package_id')->withoutGlobalScope('business');
    }

    /** Also rows no longer offered; use prices->where('active', true) for a form. */
    public function prices(): HasMany
    {
        return $this->hasMany(TravelPrice::class, 'group_id')->withoutGlobalScope('business')->orderBy('sort')->orderBy('id');
    }

    public function scopeInState(Builder $query, string ...$states): Builder
    {
        return $query->whereIn('travel_groups.state', $states);
    }

    /** "TG-2027-0001". */
    public function number(): string
    {
        return (string) $this->operation?->code;
    }

    public function isOver(): bool
    {
        return in_array($this->state, [self::COMPLETED, self::CANCELLED], true);
    }

    /** May a booking be taken today? */
    public function takesBookings(?string $today = null): bool
    {
        $today ??= now('Asia/Dhaka')->toDateString();

        return $this->state === self::ACTIVE && $this->booking_open && $this->departs_on->toDateString() >= $today
            && ($this->book_until === null || $this->book_until->toDateString() >= $today);
    }

    public function stateLabel(?string $locale = null): string
    {
        return (string) __('travel_packages.states.'.$this->state, [], $locale);
    }

    /** "১০ মার্চ ২০২৭ থেকে ২৪ মার্চ ২০২৭". */
    public function daysText(): string
    {
        return (string) __('travel_packages.days_text', ['from' => Display::date($this->departs_on), 'to' => Display::date($this->returns_on)]);
    }

    /** "ওমরাহ মার্চ (১০ মার্চ ২০২৭)". */
    public function label(): string
    {
        return $this->name.' ('.Display::date($this->departs_on).')';
    }

    public function auditType(): string
    {
        return 'travel_group';
    }

    public function auditLabel(): string
    {
        return trim($this->number().' '.$this->name);
    }
}
