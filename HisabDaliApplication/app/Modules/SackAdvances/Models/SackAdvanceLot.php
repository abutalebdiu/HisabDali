<?php

namespace App\Modules\SackAdvances\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Modules\ColdLots\Models\ColdLot;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M61.04 Sacks of one lot that stand for an advance; those let go since are steps of the kind freed. Written only by Support\SackAdvances. Added by hand (batch 37). */
class SackAdvanceLot extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'sack_advance_lots';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['sacks' => 'integer'];
    }

    public function lot(): BelongsTo
    {
        return $this->belongsTo(ColdLot::class, 'cold_lot_id')->withoutGlobalScope('business');
    }
}
