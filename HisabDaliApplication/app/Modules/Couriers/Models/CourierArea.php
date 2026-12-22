<?php

namespace App\Modules\Couriers\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** M19.04 A district (upazila empty) or upazila a courier serves or not, with the courier's own numbers of it; written only by Couriers. Added by hand (batch 17). */
class CourierArea extends Model
{
    use HasUuids;

    protected $table = 'courier_areas';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['served' => 'boolean'];
    }
}
