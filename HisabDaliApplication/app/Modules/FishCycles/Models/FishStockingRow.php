<?php

namespace App\Modules\FishCycles\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M85.02 One species of a stocking. Written only by Support\Cycles. Added by hand (batch 47). */
class FishStockingRow extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'fish_stocking_rows';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['line_no' => 'integer', 'heads' => 'integer', 'kg' => 'float', 'per_kg' => 'float', 'dead' => 'integer', 'amount_paisa' => 'integer', 'own_value_paisa' => 'integer'];
    }

    public function stocking(): BelongsTo
    {
        return $this->belongsTo(FishStocking::class, 'fish_stocking_id')->withoutGlobalScope('business');
    }
}
