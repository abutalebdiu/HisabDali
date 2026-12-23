<?php

namespace App\Modules\Trips\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Modules\Parties\Models\Party;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** M39.04 What a trip carries for one customer, with its own challan and rate. Written only by Loads. Added by hand (batch 24). */
class TripLoad extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const WEIGHT_UNITS = ['ton', 'kg', 'maund'];

    /** trip: one sum for the whole load. */
    public const RATE_UNITS = ['trip', 'ton', 'kg', 'maund'];

    public const WEIGH_BY = ['loaded', 'unloaded'];

    protected $table = 'trip_loads';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['position' => 'integer', 'weight_loaded' => 'decimal:3', 'weight_unloaded' => 'decimal:3', 'rate_paisa' => 'integer'];
    }

    public function trip(): BelongsTo
    {
        return $this->belongsTo(Trip::class, 'operation_id', 'operation_id')->withoutGlobalScope('business');
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class)->withoutGlobalScope('business');
    }

    public function entries(): HasMany
    {
        return $this->hasMany(TripEntry::class, 'load_id')->withoutGlobalScope('business')->orderBy('created_at')->orderBy('id');
    }

    /** One sum, whatever it weighs. */
    public function isFixed(): bool
    {
        return $this->rate_unit === 'trip';
    }
}
