<?php

namespace App\Modules\ColdLots\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Modules\ColdRooms\Models\ColdRoom;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M61.02 How many sacks of a lot lie in a room now. Added by hand (batch 37). */
class ColdPlace extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'cold_places';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['sacks' => 'integer'];
    }

    public function lot(): BelongsTo
    {
        return $this->belongsTo(ColdLot::class, 'lot_id')->withoutGlobalScope('business');
    }

    public function room(): BelongsTo
    {
        return $this->belongsTo(ColdRoom::class, 'room_id')->withoutGlobalScope('business');
    }
}
