<?php

namespace App\Modules\Budgets\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** M23.07 A line of the budget that was told at a level (first, second). Written only by Budgets\Support\Alerts. Added by hand (batch 23). */
class BudgetAlert extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const FIRST = 'first';

    public const SECOND = 'second';

    protected $table = 'budget_alerts';

    public $timestamps = false;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['month' => 'date:Y-m-d', 'percent' => 'integer', 'amount_paisa' => 'integer', 'used_paisa' => 'integer', 'told_at' => 'datetime'];
    }
}
