<?php

namespace App\Modules\Drivers\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Modules\Parties\Models\Party;
use App\Support\Security\EncryptsSensitive;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** M37.02 Who stands guarantee for a driver: a party with the role "guarantor". Written only by Drivers. Added by hand (batch 21). */
class DriverGuarantor extends Model
{
    use BelongsToBusiness;
    use EncryptsSensitive;
    use HasUuids;

    protected $table = 'driver_guarantors';

    protected $guarded = ['*'];

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class)->withoutGlobalScope('business');
    }

    public function driver(): BelongsTo
    {
        return $this->belongsTo(Driver::class)->withoutGlobalScope('business');
    }

    public function paper(): HasOne
    {
        return $this->hasOne(DriverPaper::class, 'guarantor_id')->withoutGlobalScope('business');
    }
}
