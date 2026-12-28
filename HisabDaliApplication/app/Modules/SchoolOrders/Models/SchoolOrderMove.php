<?php

namespace App\Modules\SchoolOrders\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** M66.03 One press of "deliver" or "bill" and the papers it made. Added by hand (batch 39). */
class SchoolOrderMove extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'school_order_moves';

    protected $guarded = ['*'];
}
