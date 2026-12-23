<?php

namespace App\Modules\Appointments\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Modules\SalonServices\Models\SalonService;
use App\Modules\SalonServices\Models\SalonStaff;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M42.02 One service of a visit, who does it and when. Written only by App\Modules\Appointments\Support\Visits. Added by hand (batch 26). */
class AppointmentLine extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['position' => 'integer', 'any_staff' => 'boolean', 'starts_at' => 'immutable_datetime', 'ends_at' => 'immutable_datetime', 'minutes' => 'integer', 'price_paisa' => 'integer', 'held' => 'boolean'];
    }

    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class)->withoutGlobalScope('business');
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(SalonService::class, 'service_id')->withoutGlobalScope('business');
    }

    public function staff(): BelongsTo
    {
        return $this->belongsTo(SalonStaff::class, 'staff_id')->withoutGlobalScope('business');
    }
}
