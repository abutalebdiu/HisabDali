<?php

namespace App\Modules\TravelCosts\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** M44.05 What a group is thought to cost, by kind: for each person and once for all. Only to compare, never in the books. Written only by Support\Costs. Added by hand (batch 28). */
class TravelCostPlan extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'travel_cost_plans';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['each_paisa' => 'integer', 'fixed_paisa' => 'integer'];
    }
}
