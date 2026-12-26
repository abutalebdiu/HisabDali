<?php

namespace App\Modules\ColdLots\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Modules\ColdRooms\Models\ColdRoom;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M61.02 A count that found less, spoilt or more sacks of a lot, with a word. Added by hand (batch 37). */
class ColdCount extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'cold_counts';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['sacks' => 'integer', 'counted_on' => 'date:Y-m-d'];
    }

    public function room(): BelongsTo
    {
        return $this->belongsTo(ColdRoom::class, 'room_id')->withoutGlobalScope('business');
    }
}
