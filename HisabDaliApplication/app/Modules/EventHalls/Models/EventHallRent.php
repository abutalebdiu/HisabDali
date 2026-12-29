<?php

namespace App\Modules\EventHalls\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** M68.01 The rent of a hall for one shift, as the business typed it. Added by hand (batch 40): written by App\Modules\EventHalls\Support\Halls only. */
class EventHallRent extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['rent_paisa' => 'integer'];
    }
}
