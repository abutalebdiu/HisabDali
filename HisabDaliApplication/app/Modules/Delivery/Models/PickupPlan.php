<?php

namespace App\Modules\Delivery\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** M19.03 When the buyer comes for goods packed at the shop. Written by PickupPlans alone. Added by hand (batch 14). */
class PickupPlan extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'pickup_plans';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['comes_on' => 'date', 'longer_days' => 'integer', 'longer_at' => 'datetime', 'reminded_at' => 'datetime'];
    }
}
