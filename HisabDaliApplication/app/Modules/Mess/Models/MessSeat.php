<?php

namespace App\Modules\Mess\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** M54.01 A seat in a room of a mess, with its own rent when seats differ. Written by MessPeople\Support\Rooms only. Added by hand (batch 33). */
class MessSeat extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'mess_seats';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['rent_paisa' => 'integer', 'archived_at' => 'datetime'];
    }

    public function room(): BelongsTo
    {
        return $this->belongsTo(MessRoom::class)->withoutGlobalScope('business');
    }

    public function stays(): HasMany
    {
        return $this->hasMany(MessStay::class, 'seat_id')->withoutGlobalScope('business');
    }

    /** "রুম ২, সিট ক". */
    public function label(): string
    {
        return trim(($this->room?->name ?? '').', '.$this->label, ', ');
    }
}
