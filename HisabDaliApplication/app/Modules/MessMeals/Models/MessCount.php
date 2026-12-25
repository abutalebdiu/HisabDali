<?php

namespace App\Modules\MessMeals\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** M54.02 What a meal of each kind counts from a month on. Written by MessMeals\Support\Counts only. Added by hand (batch 33). */
class MessCount extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'mess_day_counts';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['counts' => 'array'];
    }
}
