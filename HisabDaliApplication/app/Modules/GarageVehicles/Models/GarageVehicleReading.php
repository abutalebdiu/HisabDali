<?php

namespace App\Modules\GarageVehicles\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M84.01 What the meter of a vehicle said on a day. Written by App\Modules\GarageVehicles\Support\Vehicles. Added by hand (batch 47). */
class GarageVehicleReading extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['read_on' => 'date:Y-m-d', 'km' => 'integer', 'odd' => 'boolean'];
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(GarageVehicle::class, 'vehicle_id')->withoutGlobalScope('business');
    }
}
