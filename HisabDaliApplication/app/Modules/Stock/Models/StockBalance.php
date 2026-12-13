<?php

namespace App\Modules\Stock\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Modules\Items\Models\Item;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M09.02 Quantity of one item in one store. Kept by StockService only. */
class StockBalance extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'stock_balances';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'qty_base' => 'decimal:3',
            'last_in_at' => 'datetime',
        ];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class)->withoutGlobalScope('business');
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(StockLocation::class, 'stock_location_id')->withoutGlobalScope('business');
    }
}
