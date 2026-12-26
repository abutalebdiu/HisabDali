<?php

namespace App\Modules\FarmerCredits\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\Voucher;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M60.02 This sale was for that batch; a sale is for one batch only. Written only by CreditSales. Added by hand (batch 36). */
class FarmerBatchSale extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'farmer_batch_sales';

    protected $guarded = ['*'];

    protected $hidden = ['form_key'];

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class)->withoutGlobalScope('business');
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(FarmerBatch::class, 'farmer_batch_id')->withoutGlobalScope('business');
    }
}
