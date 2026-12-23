<?php

namespace App\Modules\TravelBookings\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M44.03 One instalment as it was agreed; whether it is paid follows the money. Written only by Support\Dues. Added by hand (batch 27). */
class TravelDue extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'travel_dues';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['no' => 'integer', 'due_on' => 'immutable_date:Y-m-d', 'amount_paisa' => 'integer'];
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(TravelBooking::class, 'booking_id')->withoutGlobalScope('business');
    }
}
