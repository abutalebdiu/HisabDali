<?php

namespace App\Modules\MilkCustomers\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** M58.05 Days on which a customer needs no milk, both ends included. Written only by Support\Customers. Added by hand (batch 36). */
class MilkPause extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'milk_pauses';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['from_on' => 'date:Y-m-d', 'to_on' => 'date:Y-m-d'];
    }
}
