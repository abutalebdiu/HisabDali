<?php

namespace App\Modules\ServiceWarranty\Models;

use App\Models\Business;
use App\Models\User;
use App\Modules\Complaints\Models\Complaint;
use App\Modules\ServiceBookings\Models\ServiceBooking;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M81.13 A sum HisabDali decided for a buyer on a complaint about a service. Written only by App\Modules\ServiceWarranty\Support\Compensations. Added by hand (batch 24). */
class ServiceCompensation extends Model
{
    use HasUuids;

    public const DECIDED = 'decided';

    public const PAID = 'paid';

    public const CANCELLED = 'cancelled';

    public const STATES = [self::DECIDED, self::PAID, self::CANCELLED];

    /** Whose money it was. */
    public const FROM_US = 'hisabdali';

    public const FROM_PROVIDER = 'provider';

    protected $table = 'service_compensations';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['amount_paisa' => 'integer', 'limit_paisa' => 'integer', 'bill_paisa' => 'integer', 'decided_at' => 'datetime', 'paid_at' => 'datetime', 'cancelled_at' => 'datetime'];
    }

    public function complaint(): BelongsTo
    {
        return $this->belongsTo(Complaint::class);
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(ServiceBooking::class, 'service_booking_id');
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function auditType(): string
    {
        return 'service_compensation';
    }

    public function auditLabel(): string
    {
        return (string) $this->booking?->number;
    }
}
