<?php

namespace App\Modules\Mess\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** M54.05 What a seat costs from a month on. Written by MessPeople\Support\SeatRents only. Added by hand (batch 51). */
class MessSeatRent extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    /** The month of the line that says what the rent was before its first change. */
    public const BEFORE = '2000-01';

    protected $table = 'mess_seat_rents';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['rent_paisa' => 'integer'];
    }
}
