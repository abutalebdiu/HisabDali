<?php

namespace App\Modules\Vat\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Modules\Parties\Models\Party;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * M13.18 The BIN of one buyer or supplier (vat_party_bins). Saved only by
 * App\Modules\Vat\Support\VatParties::setBin. Written by hand.
 */
class VatPartyBin extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'vat_party_bins';

    protected $guarded = ['id'];

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class, 'party_id')->withoutGlobalScope('business');
    }
}
