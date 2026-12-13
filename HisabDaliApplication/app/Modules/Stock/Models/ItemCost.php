<?php

namespace App\Modules\Stock\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Modules\Items\Models\Item;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M13.07 Moving average of one item: quantity on hand, value (paisa) and average per base unit. Kept by Costing only. */
class ItemCost extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'item_costs';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'qty_on_hand' => 'decimal:3',
            'value_paisa' => 'integer',
            'avg_unit_cost' => 'decimal:4',
        ];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class)->withoutGlobalScope('business');
    }
}
