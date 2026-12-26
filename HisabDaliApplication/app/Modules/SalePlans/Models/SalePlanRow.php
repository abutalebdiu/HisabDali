<?php

namespace App\Modules\SalePlans\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** M63.05 One instalment: its day and its sum. Added by hand (batch 38). */
class SalePlanRow extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'sale_plan_rows';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['due_on' => 'date:Y-m-d', 'amount_paisa' => 'integer', 'no' => 'integer'];
    }
}
