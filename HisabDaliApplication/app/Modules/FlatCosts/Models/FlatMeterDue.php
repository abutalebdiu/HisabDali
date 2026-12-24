<?php

namespace App\Modules\FlatCosts\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** M50.03 What the sub-meter of a flat used, asked from that flat once. Written by Support\FlatAsks only. Added by hand (batch 31). */
class FlatMeterDue extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'flat_meter_dues';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['amount_paisa' => 'integer'];
    }
}
