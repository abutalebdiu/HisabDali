<?php

namespace App\Modules\DairyCows\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Modules\Livestock\Models\LivestockUnit;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M58.01 What a dairy farm knows of one animal beside livestock_units. Written only by Support\Cows. Generated with hisab:crud, changed by hand (batch 35). */
class DairyCow extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'dairy_cows';

    protected $guarded = ['*'];

    protected $attributes = ['calvings_before' => 0];

    protected function casts(): array
    {
        return ['in_milk_since' => 'date:Y-m-d', 'dry_since' => 'date:Y-m-d', 'calvings_before' => 'integer', 'birth_kg' => 'float', 'mother_before' => 'array'];
    }

    public function unitRow(): BelongsTo
    {
        return $this->belongsTo(LivestockUnit::class, 'livestock_unit_id')->withoutGlobalScope('business');
    }
}
