<?php

namespace App\Modules\ServiceBills\Models;

use App\Models\Business;
use App\Modules\ServiceBookings\Models\ServiceBooking;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** M81.09 The bill of a job (work), or of a cancel that came too late (cancel, M81.08). Written only by App\Modules\ServiceBills\Support\Bills. Added by hand (batch 23). */
class ServiceBill extends Model
{
    use HasUuids;

    protected $table = 'service_bills';

    protected $guarded = ['*'];

    public const WORK = 'work';

    public const CANCEL = 'cancel';

    public const DUE = 'due';

    public const PART = 'part';

    public const PAID = 'paid';

    public const LET_OFF = 'let_off';

    /** Money is still owed. */
    public const OPEN = [self::DUE, self::PART];

    protected function casts(): array
    {
        return ['labour_paisa' => 'integer', 'parts_paisa' => 'integer', 'visit_paisa' => 'integer', 'cancel_paisa' => 'integer', 'service_fee_paisa' => 'integer', 'less_paisa' => 'integer', 'less_parts_paisa' => 'integer', 'total_paisa' => 'integer', 'paid_paisa' => 'integer', 'let_off_paisa' => 'integer',
            'commission_bp' => 'integer', 'commission_base_paisa' => 'integer', 'commission_paisa' => 'integer', 'vat_paisa' => 'integer', 'job_fee_paisa' => 'integer', 'pay_by' => 'date:Y-m-d', 'pay_reminded_at' => 'datetime', 'issued_at' => 'datetime', 'paid_at' => 'datetime', 'let_off_at' => 'datetime'];
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(ServiceBooking::class, 'service_booking_id');
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function lines(): HasMany
    {
        return $this->hasMany(ServiceBillLine::class, 'service_bill_id')->orderBy('position');
    }

    /** All that was written, also what was undone. */
    public function payments(): HasMany
    {
        return $this->hasMany(ServiceBillPayment::class, 'service_bill_id')->orderBy('taken_at')->orderBy('id');
    }

    public function isOpen(): bool
    {
        return in_array($this->state, self::OPEN, true);
    }

    /** Still to pay. */
    public function left(): int
    {
        return $this->total_paisa - $this->paid_paisa - $this->let_off_paisa;
    }

    public function auditType(): string
    {
        return 'service_bill';
    }

    public function auditLabel(): string
    {
        return (string) $this->number;
    }
}
