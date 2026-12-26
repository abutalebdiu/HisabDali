<?php

namespace App\Modules\ColdLots\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Modules\ColdRooms\Models\ColdRoom;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M61.02 Sacks of a lot carried to another room. Added by hand (batch 37). */
class ColdMove extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'cold_moves';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['sacks' => 'integer', 'moved_on' => 'date:Y-m-d'];
    }

    public function from(): BelongsTo
    {
        return $this->belongsTo(ColdRoom::class, 'from_room_id')->withoutGlobalScope('business');
    }

    public function to(): BelongsTo
    {
        return $this->belongsTo(ColdRoom::class, 'to_room_id')->withoutGlobalScope('business');
    }
}
