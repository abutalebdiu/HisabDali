<?php

namespace App\Modules\FatCattle\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Modules\Livestock\Models\LivestockUnit;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M59.01 What a fattening farm knows of one animal beside livestock_units. Written only by Support\FatCattle. Added by hand (batch 36). */
class FatAnimal extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'fat_animals';

    protected $guarded = ['*'];

    protected $attributes = ['is_ox' => false];

    protected function casts(): array
    {
        return ['is_ox' => 'boolean', 'bought_kg' => 'float', 'girth_in' => 'float', 'length_in' => 'float'];
    }

    public function unitRow(): BelongsTo
    {
        return $this->belongsTo(LivestockUnit::class, 'livestock_unit_id')->withoutGlobalScope('business');
    }

    public function lot(): BelongsTo
    {
        return $this->belongsTo(FatLot::class, 'fat_lot_id')->withoutGlobalScope('business');
    }

    public function buy(): BelongsTo
    {
        return $this->belongsTo(FatBuy::class, 'fat_buy_id')->withoutGlobalScope('business');
    }
}
