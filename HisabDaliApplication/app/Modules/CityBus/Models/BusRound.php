<?php

namespace App\Modules\CityBus\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** M40.03 One round of a bus: there and back. Written only by Sheets. Added by hand (batch 26). */
class BusRound extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'bus_rounds';

    protected $guarded = ['*'];

    protected $hidden = ['form_key'];

    protected function casts(): array
    {
        return ['position' => 'integer'];
    }

    public function sheet(): BelongsTo
    {
        return $this->belongsTo(BusSheet::class, 'bus_sheet_id')->withoutGlobalScope('business');
    }

    public function busRoute(): BelongsTo
    {
        return $this->belongsTo(BusRoute::class)->withoutGlobalScope('business');
    }

    public function tickets(): HasMany
    {
        return $this->hasMany(BusTicket::class)->withoutGlobalScope('business')->orderBy('created_at')->orderBy('id');
    }

    /** "18:00", or null. */
    public function clock(string $field): ?string
    {
        $time = $this->getAttribute($field);

        return $time === null ? null : substr((string) $time, 0, 5);
    }
}
