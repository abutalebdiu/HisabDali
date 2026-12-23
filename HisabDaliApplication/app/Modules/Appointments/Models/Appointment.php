<?php

namespace App\Modules\Appointments\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\Operation;
use App\Models\User;
use App\Modules\Parties\Models\Party;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * M42.02 A visit to a salon; its operation (AT-…) has the same key. Written
 * only by App\Modules\Appointments\Support\Visits. Added by hand (batch 26).
 */
class Appointment extends Model
{
    use BelongsToBusiness;

    public const PLANNED = 'planned';

    public const WAITING = 'waiting';

    public const ACTIVE = 'active';

    public const COMPLETED = 'completed';

    public const NO_SHOW = 'no_show';

    public const CANCELLED = 'cancelled';

    public const STATES = [self::PLANNED, self::WAITING, self::ACTIVE, self::COMPLETED, self::NO_SHOW, self::CANCELLED];

    /** Still to be done: it takes time of somebody. */
    public const OPEN = [self::PLANNED, self::WAITING, self::ACTIVE];

    public const BOOKING = 'booking';

    public const WALK_IN = 'walk_in';

    public const CANCELLED_BY = ['customer', 'salon', 'mistake'];

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'day' => 'date:Y-m-d', 'serial' => 'integer', 'outside' => 'boolean',
            'starts_at' => 'immutable_datetime', 'ends_at' => 'immutable_datetime', 'booked_at' => 'immutable_datetime', 'came_at' => 'immutable_datetime', 'began_at' => 'immutable_datetime', 'done_at' => 'immutable_datetime',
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

    public function lines(): HasMany
    {
        return $this->hasMany(AppointmentLine::class)->withoutGlobalScope('business')->orderBy('position');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isBooking(): bool
    {
        return $this->kind === self::BOOKING;
    }

    public function isOpen(): bool
    {
        return in_array($this->state, self::OPEN, true);
    }

    public function isBilled(): bool
    {
        return $this->salon_bill_id !== null;
    }

    /** "2026-12-22" */
    public function dayText(): string
    {
        return $this->day->toDateString();
    }

    /** Booked, the time and the minutes of patience are over, and nobody came. */
    public function isLate(int $grace): bool
    {
        return $this->state === self::PLANNED && $this->starts_at->addMinutes($grace)->lessThanOrEqualTo(CarbonImmutable::now());
    }

    /** The customer's name, or "সিরিয়াল ৫" when none was given. */
    public function name(): string
    {
        return filled($this->customer_name) ? (string) $this->customer_name : (string) __('appointments.serial_name', ['n' => Display::number((int) $this->serial)]);
    }

    /** "রিনা" of "রিনা আক্তার": for the screen of the waiting room. */
    public function firstName(): string
    {
        $words = preg_split('/\s+/u', trim((string) $this->customer_name)) ?: [''];
        // "মোঃ করিম", "Md. Karim": the title alone says nothing.
        $title = in_array(rtrim(mb_strtolower($words[0]), '.ঃ:'), ['মো', 'মোছা', 'মোসা', 'মিস', 'ডা', 'md', 'mst', 'mr', 'mrs', 'ms', 'dr', 'মোহাম্মদ'], true);

        return $title && isset($words[1]) ? $words[0].' '.$words[1] : $words[0];
    }

    /** "AT-26-SRV0-0007" */
    public function code(): string
    {
        return (string) $this->operation?->code;
    }

    /** Audit log subject type; the same as the visit's operation. */
    public function auditType(): string
    {
        return 'operation';
    }

    public function auditLabel(): string
    {
        return $this->code();
    }
}
