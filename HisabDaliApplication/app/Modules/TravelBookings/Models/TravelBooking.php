<?php

namespace App\Modules\TravelBookings\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\Operation;
use App\Models\User;
use App\Models\Voucher;
use App\Modules\Parties\Models\Party;
use App\Modules\TravelPackages\Models\TravelGroup;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * M44.03 A booking in a group:
 *
 *     waiting (no seat yet) ─▶ active (seats held) ─▶ completed (travelled)
 *        └───────────────────────┴─▶ cancelled
 *
 * state is the status of its operation (TV-…). Written only by
 * App\Modules\TravelBookings\Support\Bookings. Added by hand (batch 27).
 */
class TravelBooking extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const WAITING = 'waiting';

    public const ACTIVE = 'active';

    public const COMPLETED = 'completed';

    public const CANCELLED = 'cancelled';

    public const STATES = [self::WAITING, self::ACTIVE, self::COMPLETED, self::CANCELLED];

    /** These have their seats. */
    public const SEATED = [self::ACTIVE, self::COMPLETED];

    protected $table = 'travel_bookings';

    protected $guarded = ['*'];

    protected $attributes = ['state' => self::WAITING, 'goods_paisa' => 0, 'discount_paisa' => 0, 'total_paisa' => 0];

    protected function casts(): array
    {
        return ['goods_paisa' => 'integer', 'discount_paisa' => 'integer', 'total_paisa' => 'integer', 'cancelled_at' => 'immutable_datetime'];
    }

    public function operation(): BelongsTo
    {
        return $this->belongsTo(Operation::class)->withoutGlobalScope('business');
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(TravelGroup::class, 'group_id')->withoutGlobalScope('business');
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class)->withoutGlobalScope('business');
    }

    /** Everybody ever written on it, those who dropped out too. */
    public function allLines(): HasMany
    {
        return $this->hasMany(TravelBookingLine::class, 'booking_id')->withoutGlobalScope('business')->orderBy('sort')->orderBy('id');
    }

    /** Those who travel. */
    public function lines(): HasMany
    {
        return $this->allLines()->where('state', TravelBookingLine::IN);
    }

    /** The instalments, in order. */
    public function dues(): HasMany
    {
        return $this->hasMany(TravelDue::class, 'booking_id')->withoutGlobalScope('business')->orderBy('no');
    }

    public function income(): BelongsTo
    {
        return $this->belongsTo(Voucher::class, 'income_voucher_id')->withoutGlobalScope('business');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** The journey is in the books as income. */
    public function isIncome(): bool
    {
        return $this->income_voucher_id !== null;
    }

    public function isOpen(): bool
    {
        return in_array($this->state, [self::WAITING, self::ACTIVE], true);
    }

    /** "TV-26-SRV0-0007" */
    public function number(): string
    {
        return (string) $this->operation?->code;
    }

    public function stateLabel(?string $locale = null): string
    {
        return (string) __('travel_bookings.states.'.$this->state, [], $locale);
    }

    /** Audit log subject type; the same as the booking's operation. */
    public function auditType(): string
    {
        return 'operation';
    }

    public function auditLabel(): string
    {
        return $this->number();
    }
}
