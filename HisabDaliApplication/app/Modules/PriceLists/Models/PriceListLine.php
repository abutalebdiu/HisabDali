<?php

namespace App\Modules\PriceLists\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\Unit;
use App\Modules\Items\Models\Item;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * M12.06 One rate of a price list: an item in one unit, rate in paisa per
 * that unit. Written by hand (batch 9); saved only by PriceLists::saveLines.
 */
class PriceListLine extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'price_list_lines';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['rate_paisa' => 'integer'];
    }

    public function priceList(): BelongsTo
    {
        return $this->belongsTo(PriceList::class)->withoutGlobalScope('business');
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class)->withoutGlobalScope('business');
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }
}
