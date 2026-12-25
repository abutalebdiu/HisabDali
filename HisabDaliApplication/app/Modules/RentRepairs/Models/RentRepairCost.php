<?php

namespace App\Modules\RentRepairs\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Model;

/** M55.06 Which entry of the books belongs to which repair. Written by Support\Costs only. Added by hand (batch 34). */
class RentRepairCost extends Model
{
    use BelongsToBusiness;

    public $incrementing = false;

    public $timestamps = false;

    protected $table = 'rent_repair_costs';

    protected $primaryKey = 'voucher_id';

    protected $keyType = 'string';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }
}
