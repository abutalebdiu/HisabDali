<?php

namespace App\Modules\FishCycles\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M85.02 One species of a move. Written only by Support\Moves. Added by hand (batch 47). */
class FishMoveRow extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'fish_move_rows';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['line_no' => 'integer', 'heads' => 'integer', 'kg' => 'float'];
    }

    public function move(): BelongsTo
    {
        return $this->belongsTo(FishMove::class, 'fish_move_id')->withoutGlobalScope('business');
    }
}
