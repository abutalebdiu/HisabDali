<?php

namespace App\Modules\FishProfit\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** M85.06 What counts in the cost of one cycle beside its own papers. Read and written only by Support\Counted. Added by hand (batch 48). */
class FishProfitChoice extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'fish_profit_choices';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['lease' => 'boolean', 'linked' => 'boolean', 'before' => 'boolean', 'own' => 'boolean'];
    }
}
