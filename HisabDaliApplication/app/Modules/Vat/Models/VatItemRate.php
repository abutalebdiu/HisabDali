<?php

namespace App\Modules\Vat\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Modules\Items\Models\Item;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * M13.18 The VAT rate of one item or service (vat_item_rates). Saved only
 * by App\Modules\Vat\Support\VatRates::assign. Written by hand.
 */
class VatItemRate extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'vat_item_rates';

    protected $guarded = ['id'];

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class, 'item_id')->withoutGlobalScope('business');
    }

    public function rate(): BelongsTo
    {
        return $this->belongsTo(VatRate::class, 'vat_rate_id')->withoutGlobalScope('business');
    }
}
