<?php

namespace App\Modules\BakeRecipes\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\Unit;
use App\Modules\Items\Models\Item;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M67.01 One material of a recipe, as it was typed (250 gram). Added by hand (batch 40). */
class BakeRecipeLine extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public $timestamps = false;

    protected $table = 'bake_recipe_lines';

    protected $guarded = ['*'];

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class)->withoutGlobalScope('business');
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }
}
