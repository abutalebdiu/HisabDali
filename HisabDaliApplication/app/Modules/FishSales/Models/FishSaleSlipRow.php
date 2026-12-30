<?php

namespace App\Modules\FishSales\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M85.04 The price of one row of a harvest on one slip. Written only by Support\Slips. Added by hand (batch 47). */
class FishSaleSlipRow extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'fish_sale_slip_rows';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['kg' => 'float', 'rate_paisa' => 'integer', 'amount_paisa' => 'integer'];
    }

    public function row(): BelongsTo
    {
        return $this->belongsTo(FishSaleRow::class, 'fish_sale_row_id')->withoutGlobalScope('business');
    }
}
