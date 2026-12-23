<?php

namespace App\Modules\ServiceBookings\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M81.04 A provider that was asked, its price at that moment and what came of it. Written only by App\Modules\ServiceBookings\Support. Added by hand (batch 22). */
class BookingAsk extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $table = 'service_booking_asks';

    protected $guarded = ['*'];

    public const WAITING = 'waiting';

    public const CONFIRMED = 'confirmed';

    public const DECLINED = 'declined';

    public const LATE = 'late';

    public const CALLED_OFF = 'called_off';

    public const LEFT = 'left';

    /** The job is over (M81.06). */
    public const DONE = 'done';

    /** Confirmed and never came: the buyer said so (M81.06); counts for M81.12. */
    public const NO_SHOW = 'no_show';

    /** The one that counts now; at most one of a booking. */
    public const OPEN = [self::WAITING, self::CONFIRMED];

    protected function casts(): array
    {
        return ['day' => 'date:Y-m-d', 'unit_paisa' => 'integer', 'visit_paisa' => 'integer', 'estimate_paisa' => 'integer', 'asked_at' => 'datetime', 'answer_by' => 'datetime', 'answered_at' => 'datetime'];
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(ServiceBooking::class, 'service_booking_id');
    }
}
