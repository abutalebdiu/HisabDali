<?php

namespace App\Modules\FishPonds\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Modules\Livestock\Models\LivestockUnit;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M85.01 A pond in a lease and its part of the money of one period. Written only by Support\Leases. Added by hand (batch 47). */
class FishLeasePond extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'fish_lease_ponds';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['area_dec' => 'float', 'amount_paisa' => 'integer'];
    }

    public function lease(): BelongsTo
    {
        return $this->belongsTo(FishLease::class, 'fish_lease_id')->withoutGlobalScope('business');
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(LivestockUnit::class, 'livestock_unit_id')->withoutGlobalScope('business');
    }
}
