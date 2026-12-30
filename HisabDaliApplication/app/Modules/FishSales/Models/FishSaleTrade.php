<?php

namespace App\Modules\FishSales\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Modules\LivestockBooks\Models\LivestockTrade;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M85.04 The sale in the books of one cycle on one slip. Written only by Support\Slips. Added by hand (batch 47). */
class FishSaleTrade extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'fish_sale_trades';

    protected $guarded = ['*'];

    public function trade(): BelongsTo
    {
        return $this->belongsTo(LivestockTrade::class, 'livestock_trade_id')->withoutGlobalScope('business');
    }

    public function slip(): BelongsTo
    {
        return $this->belongsTo(FishSaleSlip::class, 'fish_sale_slip_id')->withoutGlobalScope('business');
    }
}
