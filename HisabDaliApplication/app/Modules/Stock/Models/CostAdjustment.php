<?php

namespace App\Modules\Stock\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** M13.07 A harvest cost true-up or a shortage revaluation, with its inputs (FR-M13.07-13). */
class CostAdjustment extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const TRUE_UP = 'harvest_true_up';

    public const SHORTAGE = 'shortage_revaluation';

    /** Goods that came in at a cost that was put right later; one entry may hold several items (batch 44, M72.04). */
    public const PUT_RIGHT = 'worth_put_right';

    protected $table = 'cost_adjustments';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'adjusted_on' => 'date',
            'amount_paisa' => 'integer',
            'inputs' => 'array',
            'completion_seq' => 'integer',
            'reversed_at' => 'datetime',
        ];
    }
}
