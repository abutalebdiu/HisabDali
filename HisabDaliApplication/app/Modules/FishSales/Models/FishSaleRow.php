<?php

namespace App\Modules\FishSales\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Modules\Livestock\Models\LivestockBatch;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M85.04 What came out of one cycle in a harvest: kind, size, kilos, pieces. Written only by Support\FishSales. Added by hand (batch 47). */
class FishSaleRow extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'fish_sale_rows';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['kg' => 'float', 'pieces' => 'integer', 'pieces_estimated' => 'boolean'];
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(LivestockBatch::class, 'livestock_batch_id')->withoutGlobalScope('business');
    }

    public function sale(): BelongsTo
    {
        return $this->belongsTo(FishSale::class, 'fish_sale_id')->withoutGlobalScope('business');
    }
}
