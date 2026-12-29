<?php

namespace App\Modules\FactoryBuyers\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Modules\FactoryOrders\Models\FactoryOrder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M70.05 A production order that was given for one line of a buyer's order. Added by hand (batch 42). */
class FactoryBuyerMake extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'factory_buyer_makes';

    protected $guarded = ['*'];

    public function buyerOrder(): BelongsTo
    {
        return $this->belongsTo(FactoryBuyerOrder::class)->withoutGlobalScope('business');
    }

    public function production(): BelongsTo
    {
        return $this->belongsTo(FactoryOrder::class, 'order_id')->withoutGlobalScope('business');
    }
}
