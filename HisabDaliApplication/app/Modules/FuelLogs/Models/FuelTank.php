<?php

namespace App\Modules\FuelLogs\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** M40.02 What goes into one tank of a vehicle and how far it should go on a litre. Written only by App\Modules\FuelLogs\Support\Tanks. Added by hand (batch 25). */
class FuelTank extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'fuel_tanks';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['size' => 'float', 'expected' => 'float'];
    }
}
