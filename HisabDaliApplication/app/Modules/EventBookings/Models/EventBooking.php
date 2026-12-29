<?php

namespace App\Modules\EventBookings\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\Operation;
use App\Models\User;
use App\Models\Voucher;
use App\Modules\EventHalls\Models\EventHall;
use App\Modules\EventHalls\Models\EventShift;
use App\Modules\Parties\Models\Party;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * M68.01 A booked event; its operation (EV-…) has the same key.
 *
 *     held (the date is kept) ─▶ booked ─▶ done (it took place, billed)
 *       └──────────────────────────┴─▶ cancelled
 *
 * Written only by App\Modules\EventBookings\Support\Bookings, its bill and
 * its money by App\Modules\EventMoney\Support\EventMoney. A hold whose last
 * day is over does not count any more, also before the nightly job has put it
 * away (holds()). Added by hand (batch 40).
 */
class EventBooking extends Model
{
    use BelongsToBusiness;

    public const HELD = 'held';

    public const BOOKED = 'booked';

    public const DONE = 'done';

    public const CANCELLED = 'cancelled';

    public const STATES = [self::HELD, self::BOOKED, self::DONE, self::CANCELLED];

    /** The same as the status of the operation. */
    public const OPERATION = [self::HELD => 'planned', self::BOOKED => 'active', self::DONE => 'completed', self::CANCELLED => 'cancelled'];

    public const OCCASIONS = ['wedding', 'holud', 'boubhat', 'aqiqah', 'birthday', 'milad', 'meeting', 'other'];

    /** A purely religious gathering or a meeting is not a social event in the sense of the Guest Control Order. */
    public const SOCIAL = ['wedding', 'holud', 'boubhat', 'aqiqah', 'birthday', 'other'];

    public const WANTS = ['hall', 'food', 'decor'];

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = ['*'];

    protected $hidden = ['place'];

    protected $attributes = ['wants' => '[]'];

    protected function casts(): array
    {
        return [
            'wants' => 'array', 'place' => 'encrypted', 'event_on' => 'date:Y-m-d', 'held_until' => 'date:Y-m-d', 'billed_on' => 'date:Y-m-d', 'guests' => 'integer', 'charged_guests' => 'integer', 'booked_at' => 'immutable_datetime', 'cancelled_at' => 'immutable_datetime',
            'goods_paisa' => 'integer', 'discount_paisa' => 'integer', 'total_paisa' => 'integer', 'rules' => 'array',
        ];
    }

    public function operation(): BelongsTo
    {
        return $this->belongsTo(Operation::class)->withoutGlobalScope('business');
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class)->withoutGlobalScope('business');
    }

    public function hall(): BelongsTo
    {
        return $this->belongsTo(EventHall::class)->withoutGlobalScope('business');
    }

    public function shift(): BelongsTo
    {
        return $this->belongsTo(EventShift::class)->withoutGlobalScope('business');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(EventBookingLine::class, 'booking_id')->withoutGlobalScope('business')->orderBy('position');
    }

    public function changes(): HasMany
    {
        return $this->hasMany(EventBookingChange::class, 'booking_id')->withoutGlobalScope('business')->orderByDesc('created_at')->orderByDesc('id');
    }

    public function bill(): BelongsTo
    {
        return $this->belongsTo(Voucher::class, 'voucher_id')->withoutGlobalScope('business');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** Takes its hall and shift: not called off, and not a hold whose last day is over. @param Builder<EventBooking> $query */
    public function scopeStanding(Builder $query): void
    {
        $query->where(fn ($q) => $q->whereIn('event_bookings.state', [self::BOOKED, self::DONE])
            ->orWhere(fn ($h) => $h->where('event_bookings.state', self::HELD)->where(fn ($d) => $d->whereNull('event_bookings.held_until')->orWhere('event_bookings.held_until', '>=', self::today()))));
    }

    public static function today(): string
    {
        return CarbonImmutable::now('Asia/Dhaka')->toDateString();
    }

    /** A hold whose last day is over: the date is free again. */
    public function holdIsOver(): bool
    {
        return $this->state === self::HELD && $this->held_until !== null && $this->held_until->toDateString() < self::today();
    }

    public function isStanding(): bool
    {
        return $this->state !== self::CANCELLED && ! $this->holdIsOver();
    }

    /** Held or booked: it is still to come, or to be billed. */
    public function isOpen(): bool
    {
        return in_array($this->state, [self::HELD, self::BOOKED], true);
    }

    /** Guests that are charged. */
    public function charged(): int
    {
        return $this->charged_guests ?? $this->guests;
    }

    /** "EV-26-…-0007" */
    public function code(): string
    {
        return (string) $this->operation?->code;
    }

    public function customer(): string
    {
        return (string) $this->party?->name;
    }

    public function stateLabel(?string $locale = null): string
    {
        return (string) __($this->holdIsOver() ? 'event_bookings.hold_over' : 'event_bookings.states.'.$this->state, [], $locale);
    }

    public function occasionLabel(): string
    {
        return (string) __('event_bookings.occasions.'.$this->occasion);
    }

    /** "মেঘনা হল, রাত", or "গ্রাহকের জায়গায়, দুপুর". */
    public function whereLabel(): string
    {
        return implode(', ', array_filter([$this->hall_id === null ? (string) __('event_bookings.outside') : (string) $this->hall?->name, $this->shift?->name]));
    }

    /** Own times, "৭:০০ থেকে ১১:০০", or empty. */
    public function hours(): string
    {
        $from = $this->starts_at ? Display::digits(ltrim(substr((string) $this->starts_at, 0, 5), '0')) : null;
        $to = $this->ends_at ? Display::digits(ltrim(substr((string) $this->ends_at, 0, 5), '0')) : null;

        return match (true) {
            $from !== null && $to !== null => (string) __('event_bookings.hours', ['from' => $from, 'to' => $to]),
            $from !== null => (string) __('event_bookings.hours_from', ['from' => $from]),
            $to !== null => (string) __('event_bookings.hours_to', ['to' => $to]),
            default => '',
        };
    }

    /** Audit log subject type; the same as the booking's operation. */
    public function auditType(): string
    {
        return 'operation';
    }

    public function auditLabel(): string
    {
        return $this->code();
    }
}
