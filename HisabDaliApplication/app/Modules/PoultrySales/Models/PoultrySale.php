<?php

namespace App\Modules\PoultrySales\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Modules\LivestockBooks\Models\LivestockTrade;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M57.04 How one sale was counted and priced; the sale itself is a LivestockTrade. Written only by Support\FarmSales. Added by hand (batch 35). */
class PoultrySale extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'poultry_sales';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['count' => 'float', 'loose' => 'integer', 'rate_paisa' => 'integer', 'cut_kg' => 'float', 'cut_paisa' => 'integer', 'shared_from' => 'date:Y-m-d'];
    }

    public function trade(): BelongsTo
    {
        return $this->belongsTo(LivestockTrade::class, 'livestock_trade_id')->withoutGlobalScope('business');
    }
}
