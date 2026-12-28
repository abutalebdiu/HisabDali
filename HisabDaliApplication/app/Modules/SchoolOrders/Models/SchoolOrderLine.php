<?php

namespace App\Modules\SchoolOrders\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** M66.03 For which class a line of the order is, and for how many pupils. Added by hand (batch 39). */
class SchoolOrderLine extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public $timestamps = false;

    protected $table = 'school_order_lines';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['pupils' => 'integer'];
    }
}
