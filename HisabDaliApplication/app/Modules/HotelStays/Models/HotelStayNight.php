<?php

namespace App\Modules\HotelStays\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\Voucher;
use App\Modules\HotelRooms\Models\HotelRoom;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * M69.02 One room in one night of one booking. released_at: not kept any
 * more, the room is free that night (a unique index lets a room be sold once
 * a night). voucher_id: the sale it is billed with, written by HotelBills
 * through Stays::billed(). Added by hand (batch 41).
 */
class HotelStayNight extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    /** Why it is not kept any more. */
    public const CHANGED = 'changed';

    public const MOVED = 'moved';

    public const LEFT = 'left';

    public const CANCELLED = 'cancelled';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['night' => 'date:Y-m-d', 'list_paisa' => 'integer', 'price_paisa' => 'integer', 'released_at' => 'immutable_datetime'];
    }

    public function stay(): BelongsTo
    {
        return $this->belongsTo(HotelStay::class, 'stay_id')->withoutGlobalScope('business');
    }

    public function room(): BelongsTo
    {
        return $this->belongsTo(HotelRoom::class, 'room_id')->withoutGlobalScope('business');
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class)->withoutGlobalScope('business');
    }

    /** Kept or slept. @param Builder<HotelStayNight> $query */
    public function scopeKept(Builder $query): void
    {
        $query->whereNull('hotel_stay_nights.released_at');
    }

    public function isBilled(): bool
    {
        return $this->voucher_id !== null;
    }

    /** Nobody typed a price yet: neither the list has one nor was one agreed. */
    public function priceMissing(): bool
    {
        return $this->list_paisa === null && $this->price_paisa === 0;
    }
}
