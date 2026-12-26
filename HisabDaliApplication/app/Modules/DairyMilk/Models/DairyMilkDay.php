<?php

namespace App\Modules\DairyMilk\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** M58.02 Milk of a day for the calves, for home and spoiled. Written only by Support\MilkDays. Added by hand (batch 35). */
class DairyMilkDay extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'dairy_milk_days';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['day' => 'date:Y-m-d', 'calf' => 'float', 'home' => 'float', 'spoiled' => 'float'];
    }
}
