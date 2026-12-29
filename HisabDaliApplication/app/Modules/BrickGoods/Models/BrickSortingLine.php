<?php

namespace App\Modules\BrickGoods\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M72.04 How many of one class. Written only by Support\Sortings. Added by hand (batch 43). */
class BrickSortingLine extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'brick_sorting_lines';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['qty' => 'integer'];
    }

    public function good(): BelongsTo
    {
        return $this->belongsTo(BrickGood::class, 'brick_good_id')->withoutGlobalScope('business');
    }
}
