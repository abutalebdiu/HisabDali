<?php

namespace App\Modules\HotelRooms\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * M69.01 The price of a kind of room on certain days: days from and to (both
 * or none), days of the week (null = every day). Which one counts:
 * App\Modules\HotelRooms\Support\Rates. Added by hand (batch 41).
 */
class HotelRate extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['from_on' => 'date:Y-m-d', 'to_on' => 'date:Y-m-d', 'weekdays' => 'array', 'price_paisa' => 'integer'];
    }

    public function type(): BelongsTo
    {
        return $this->belongsTo(HotelRoomType::class, 'type_id')->withoutGlobalScope('business');
    }

    /** Days and weekdays 1, days 2, weekdays alone 3: the smallest that fits wins. */
    public function kind(): int
    {
        return $this->from_on === null ? 3 : ($this->weekdays === null ? 2 : 1);
    }

    public function auditLabel(): string
    {
        return (string) $this->name;
    }
}
