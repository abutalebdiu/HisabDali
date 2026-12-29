<?php

namespace App\Modules\BookSeasons\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** M66.04 How many of a good the shop plans to sell in a season. Added by hand (batch 40): written by App\Modules\BookSeasons\Support\SeasonPlan only. */
class BookSeasonLine extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $guarded = ['*'];
}
