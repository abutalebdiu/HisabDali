<?php

namespace App\Modules\RestMarket\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Modules\Items\Models\Item;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M82.04 One thing to buy at the market, in words, without a sum. Written only by Support\BuyRows. Added by hand (batch 46). */
class RestBuyRow extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['bought_at' => 'datetime'];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class)->withoutGlobalScope('business');
    }
}
