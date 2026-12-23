<?php

namespace App\Modules\RentalHandovers\Models;

use App\Models\Asset;
use App\Models\Concerns\BelongsToBusiness;
use App\Models\User;
use App\Modules\AssetCare\Models\AssetReading;
use App\Modules\Rentals\Models\Rental;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** M39.02 One side of a booking: the vehicle as it was given, or as it came back. Written only by Handovers and Extras. Added by hand (batch 24). */
class RentalHandover extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const OUT = 'out';

    public const BACK = 'back';

    public const SIDES = [self::OUT, self::BACK];

    public const OK = 'ok';

    /** How a thing of the list is, the best first. */
    public const STATES = [self::OK, 'missing', 'damaged'];

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['at' => 'immutable_datetime', 'km' => 'float', 'km_total' => 'float', 'fuel' => 'integer', 'things' => 'array', 'papers_over' => 'array', 'extras' => 'array', 'extras_at' => 'immutable_datetime', 'undone_at' => 'immutable_datetime'];
    }

    public function rental(): BelongsTo
    {
        return $this->belongsTo(Rental::class, 'operation_id', 'operation_id')->withoutGlobalScope('business');
    }

    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class)->withoutGlobalScope('business');
    }

    public function reading(): BelongsTo
    {
        return $this->belongsTo(AssetReading::class, 'asset_reading_id')->withoutGlobalScope('business');
    }

    public function photos(): HasMany
    {
        return $this->hasMany(RentalHandoverPhoto::class)->withoutGlobalScope('business')->orderBy('sort')->orderBy('id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function undoer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'undone_by');
    }

    /** Not undone. */
    public function scopeStanding(Builder $query): Builder
    {
        return $query->whereNull('rental_handovers.undone_at');
    }

    public function auditType(): string
    {
        return 'rental_handover';
    }

    public function auditLabel(): string
    {
        return $this->side;
    }
}
