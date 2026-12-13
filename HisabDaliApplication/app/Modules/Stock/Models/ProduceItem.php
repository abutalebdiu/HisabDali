<?php

namespace App\Modules\Stock\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\Crop;
use App\Models\CropVariety;
use App\Modules\Items\Models\Item;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An item that is produce (ফসল), linked to its crop or variety when it has
 * one. Stand-in for items of type crop / crop_variety (see the migration).
 */
class ProduceItem extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'produce_items';

    protected $fillable = ['item_id', 'crop_id', 'crop_variety_id'];

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class)->withoutGlobalScope('business');
    }

    public function crop(): BelongsTo
    {
        return $this->belongsTo(Crop::class);
    }

    public function variety(): BelongsTo
    {
        return $this->belongsTo(CropVariety::class, 'crop_variety_id');
    }
}
