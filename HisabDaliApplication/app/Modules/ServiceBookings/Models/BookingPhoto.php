<?php

namespace App\Modules\ServiceBookings\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M81.04 A picture of what is wrong; on the private disk, for the buyer and the provider that was asked. Written only by App\Modules\ServiceBookings\Support. Added by hand (batch 22). */
class BookingPhoto extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $table = 'service_booking_photos';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['position' => 'integer', 'created_at' => 'datetime'];
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(ServiceBooking::class, 'service_booking_id');
    }
}
