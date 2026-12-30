<?php

namespace App\Modules\DishUses\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Modules\Items\Models\Item;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M82.03 One material of a use: wait, taken, off (left out by hand) or undone. Written only by Support\Uses. Added by hand (batch 46). */
class RestUseLine extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public $timestamps = false;

    protected $table = 'rest_use_lines';

    protected $guarded = ['*'];

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class)->withoutGlobalScope('business');
    }

    public function ofUse(): BelongsTo
    {
        return $this->belongsTo(RestUse::class, 'use_id')->withoutGlobalScope('business');
    }
}
