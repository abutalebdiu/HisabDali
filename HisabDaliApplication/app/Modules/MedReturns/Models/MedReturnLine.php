<?php

namespace App\Modules\MedReturns\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Modules\Items\Models\Item;
use App\Modules\Lots\Models\Lot;
use App\Models\Unit;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M83.04 A lot on a paper: how much of it was given, why, and what it had cost. Written only by Support\Returns. Added by hand (batch 46). */
class MedReturnLine extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const WHY = ['over', 'soon', 'spoilt'];

    protected $table = 'med_return_lines';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['cost_paisa' => 'integer', 'line_no' => 'integer'];
    }

    public function paper(): BelongsTo
    {
        return $this->belongsTo(MedReturn::class, 'med_return_id')->withoutGlobalScope('business');
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class)->withoutGlobalScope('business');
    }

    public function lot(): BelongsTo
    {
        return $this->belongsTo(Lot::class)->withoutGlobalScope('business');
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }
}
