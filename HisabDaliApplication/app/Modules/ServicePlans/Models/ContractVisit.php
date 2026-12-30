<?php

namespace App\Modules\ServicePlans\Models;

use App\Modules\ServiceBookings\Models\ServiceBooking;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * M81.16 A visit of a contract that is due in a month, or a free call-out in
 * between. The work itself is a usual booking (booking_id); the state here
 * follows it (ContractVisits::follow). Missed = its month went by; it can
 * still be done within the term. Added by hand (batch 48).
 */
class ContractVisit extends Model
{
    use HasUuids;

    public const VISIT = 'visit';

    public const CALLOUT = 'callout';

    public const DUE = 'due';

    public const BOOKED = 'booked';

    public const DONE = 'done';

    public const MISSED = 'missed';

    public const SKIPPED = 'skipped';

    /** Can still be booked. */
    public const OPEN = [self::DUE, self::MISSED];

    protected $table = 'service_contract_visits';

    protected $guarded = ['*'];

    protected $attributes = ['kind' => self::VISIT, 'state' => self::DUE, 'worth_paisa' => 0];

    protected function casts(): array
    {
        return ['no' => 'integer', 'due_month' => 'date:Y-m-d', 'worth_paisa' => 'integer', 'done_at' => 'datetime', 'told_at' => 'datetime'];
    }

    public function contract(): BelongsTo
    {
        return $this->belongsTo(ServiceContract::class, 'service_contract_id');
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(ServiceBooking::class, 'booking_id');
    }

    public function isOpen(): bool
    {
        return in_array($this->state, self::OPEN, true);
    }
}
