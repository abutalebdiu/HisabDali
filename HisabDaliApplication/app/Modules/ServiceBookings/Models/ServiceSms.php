<?php

namespace App\Modules\ServiceBookings\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M81.05 An SMS about a booking, at HisabDali's cost; written and sent by ServiceSmsSender. Added by hand (batch 22). */
class ServiceSms extends Model
{
    use HasUuids;

    protected $table = 'service_sms';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['segments' => 'integer', 'scheduled_for' => 'datetime', 'sent_at' => 'datetime'];
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(ServiceBooking::class, 'service_booking_id');
    }
}
