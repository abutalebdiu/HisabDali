<?php

namespace App\Modules\ServiceBookings\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M81.04 What happened to a booking, and who did it. Written only by App\Modules\ServiceBookings\Support. Added by hand (batch 22). */
class BookingStep extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $table = 'service_booking_steps';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(ServiceBooking::class, 'service_booking_id');
    }
}
