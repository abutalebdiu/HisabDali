<?php

namespace App\Modules\FishSales\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\Voucher;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M85.04 Net, labour, ice or carriage of a harvest, the part of one cycle; it stands while its voucher does. Written only by Support\HarvestCosts. Added by hand (batch 47). */
class FishSaleCost extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'fish_sale_costs';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['parts' => 'array'];
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class)->withoutGlobalScope('business');
    }
}
