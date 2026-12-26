<?php

namespace App\Modules\ColdOuts\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Modules\ColdLots\Models\ColdLot;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M61.03 Sacks of one lot in a going out, and the rooms they were taken from. Added by hand (batch 37). */
class ColdOutLine extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'cold_out_lines';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['sacks' => 'integer', 'took_from' => 'array'];
    }

    public function out(): BelongsTo
    {
        return $this->belongsTo(ColdOut::class, 'out_id')->withoutGlobalScope('business');
    }

    public function lot(): BelongsTo
    {
        return $this->belongsTo(ColdLot::class, 'lot_id')->withoutGlobalScope('business');
    }
}
