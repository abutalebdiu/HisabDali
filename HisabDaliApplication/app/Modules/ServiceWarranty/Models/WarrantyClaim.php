<?php

namespace App\Modules\ServiceWarranty\Models;

use App\Models\Business;
use App\Modules\Complaints\Models\Complaint;
use App\Modules\ServiceBookings\Models\ServiceBooking;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * M81.13 "আবার আসুন": the buyer says that the work under warranty is not right.
 * Written only by App\Modules\ServiceWarranty\Support\Claims.
 *
 *     asked ─the provider gives a day─▶ visit ─does not come─▶ called_off ┐
 *       ├─no, with a reason─▶ refused ────────────────────────────────────┤
 *       ├─no answer in time─▶ late ───────────────────────────────────────┼─▶ a complaint for HisabDali
 *       ├─the provider is gone─▶ gone ────────────────────────────────────┘
 *       └─the buyer─▶ taken_back
 *
 * How the visit itself ends stands in its booking. Added by hand (batch 24).
 */
class WarrantyClaim extends Model
{
    use HasUuids;

    public const ASKED = 'asked';

    public const VISIT = 'visit';

    public const REFUSED = 'refused';

    public const LATE = 'late';

    public const CALLED_OFF = 'called_off';

    public const GONE = 'gone';

    public const TAKEN_BACK = 'taken_back';

    /** HisabDali looks at these; the provider can still say that it comes. */
    public const PASSED_ON = [self::REFUSED, self::LATE, self::CALLED_OFF];

    protected $table = 'service_warranty_claims';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['no' => 'integer', 'asked_at' => 'datetime', 'answer_by' => 'datetime', 'answered_at' => 'datetime'];
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(ServiceBooking::class, 'service_booking_id');
    }

    public function visit(): BelongsTo
    {
        return $this->belongsTo(ServiceBooking::class, 'visit_booking_id');
    }

    public function complaint(): BelongsTo
    {
        return $this->belongsTo(Complaint::class, 'complaint_id');
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function photos(): HasMany
    {
        return $this->hasMany(WarrantyPhoto::class, 'service_warranty_claim_id')->orderBy('position');
    }
}
