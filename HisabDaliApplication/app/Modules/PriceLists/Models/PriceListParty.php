<?php

namespace App\Modules\PriceLists\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Modules\Parties\Models\Party;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * M12.06 A customer given a price list (one member of the list's customer
 * group). Written by hand (batch 9).
 */
class PriceListParty extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'price_list_parties';

    protected $guarded = ['id'];

    public function priceList(): BelongsTo
    {
        return $this->belongsTo(PriceList::class)->withoutGlobalScope('business');
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class)->withoutGlobalScope('business');
    }
}
