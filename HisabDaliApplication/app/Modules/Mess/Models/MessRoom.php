<?php

namespace App\Modules\Mess\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** M54.01 A room of a mess. Written by MessPeople\Support\Rooms only. Added by hand (batch 33). */
class MessRoom extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'mess_rooms';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['archived_at' => 'datetime'];
    }

    public function seats(): HasMany
    {
        return $this->hasMany(MessSeat::class, 'room_id')->withoutGlobalScope('business');
    }
}
