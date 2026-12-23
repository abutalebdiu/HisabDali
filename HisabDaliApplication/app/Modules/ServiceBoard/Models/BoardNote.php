<?php

namespace App\Modules\ServiceBoard\Models;

use App\Models\User;
use App\Modules\ServiceBookings\Models\ServiceBooking;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M81.15 One thing HisabDali did with a booking, and why, or a note of its own; only added, by BoardActs. Added by hand (batch 23). */
class BoardNote extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    public const CANCEL = 'cancel';

    public const OPEN = 'open';

    public const PROLONG = 'prolong';

    public const NOTE = 'note';

    public const LOOK = 'look';

    /** The buyer and the provider read these. */
    public const TOLD = [self::CANCEL, self::OPEN, self::PROLONG];

    protected $table = 'service_board_notes';

    protected $guarded = ['*'];

    public function booking(): BelongsTo
    {
        return $this->belongsTo(ServiceBooking::class, 'service_booking_id');
    }

    public function admin(): BelongsTo
    {
        return $this->belongsTo(User::class, 'admin_id');
    }
}
