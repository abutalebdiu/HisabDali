<?php

namespace App\Modules\Vehicles\Models;

use App\Models\Asset;
use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * M37.01 What the vehicle pages keep next to an asset of type vehicle; its
 * id is the asset's id. Kind and registration number are in the asset's own
 * fields. Written only by App\Modules\Vehicles\Support\Vehicles. Added by
 * hand (batch 21).
 */
class VehicleDetail extends Model
{
    use BelongsToBusiness;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $table = 'vehicle_details';

    protected $guarded = ['*'];

    /** Never in the change log or in lists as they are: only for people who may change vehicles. */
    protected $hidden = ['engine_no', 'chassis_no'];

    protected function casts(): array
    {
        return ['made_year' => 'integer', 'seats' => 'integer', 'load_kg' => 'integer'];
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Asset::class, 'id')->withoutGlobalScope('business');
    }
}
