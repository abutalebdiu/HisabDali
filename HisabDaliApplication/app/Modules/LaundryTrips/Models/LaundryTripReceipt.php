<?php

namespace App\Modules\LaundryTrips\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\User;
use App\Models\Voucher;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M43.04 Money of a trip the counter took over, with the voucher that has it in the books. Written by App\Modules\LaundryTrips\Support\TripMoney. Added by hand (batch 27). */
class LaundryTripReceipt extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['amount_paisa' => 'integer', 'received_at' => 'immutable_datetime'];
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class)->withoutGlobalScope('business');
    }

    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }
}
