<?php

namespace App\Modules\HotelRooms\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Support\Display;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M69.01 Nights a room is shut, "মেরামত": the first and the last one; no last = until somebody opens it. Written by App\Modules\HotelRooms\Support\Rooms only. Added by hand (batch 41). */
class HotelRoomShut extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['from_on' => 'date:Y-m-d', 'to_on' => 'date:Y-m-d'];
    }

    public function room(): BelongsTo
    {
        return $this->belongsTo(HotelRoom::class, 'room_id')->withoutGlobalScope('business');
    }

    /** Shut in at least one night from $from up to $to, both counted. @param Builder<HotelRoomShut> $query */
    public function scopeTouching(Builder $query, string $from, string $to): void
    {
        $query->where('hotel_room_shuts.from_on', '<=', $to)->where(fn ($q) => $q->whereNull('hotel_room_shuts.to_on')->orWhere('hotel_room_shuts.to_on', '>=', $from));
    }

    public function covers(string $day): bool
    {
        return $this->from_on->toDateString() <= $day && ($this->to_on === null || $this->to_on->toDateString() >= $day);
    }

    /** "২৯-১২-২০২৬ থেকে ০২-০১-২০২৭" */
    public function daysLabel(): string
    {
        return $this->to_on === null ? (string) __('hotel_rooms.shut.from_only', ['from' => Display::date($this->from_on)])
            : (string) __('hotel_rooms.shut.from_to', ['from' => Display::date($this->from_on), 'to' => Display::date($this->to_on)]);
    }
}
