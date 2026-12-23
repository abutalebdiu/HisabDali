<?php

namespace App\Modules\Rentals\Models;

use App\Models\Asset;
use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M39.01 What renting a vehicle usually costs; without a vehicle it holds for all of the business. Written only by App\Modules\Rentals\Support\Rates. Added by hand (batch 24). */
class RentalRate extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    /** What can be set, in the order of the page. day_km is a number of km, the others are money. */
    public const FIELDS = ['hour_paisa', 'half_paisa', 'day_paisa', 'day_km', 'extra_km_paisa', 'extra_hour_paisa', 'deposit_paisa'];

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return array_fill_keys(self::FIELDS, 'integer');
    }

    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class)->withoutGlobalScope('business');
    }
}
