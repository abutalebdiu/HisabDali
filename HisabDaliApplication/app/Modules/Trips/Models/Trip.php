<?php

namespace App\Modules\Trips\Models;

use App\Models\Asset;
use App\Models\Concerns\BelongsToBusiness;
use App\Models\Operation;
use App\Models\User;
use App\Modules\Drivers\Models\Driver;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** M39.04 One trip of a truck or bus; its operation (TP-…, before batch 26 TR-…) has the same key. Written only by App\Modules\Trips\Support. Added by hand (batch 24). */
class Trip extends Model
{
    use BelongsToBusiness;

    public const PLANNED = 'planned';

    public const ACTIVE = 'active';

    public const COMPLETED = 'completed';

    public const CANCELLED = 'cancelled';

    public const STATES = [self::PLANNED, self::ACTIVE, self::COMPLETED, self::CANCELLED];

    /** Goods of customers. */
    public const LOAD = 'load';

    /** Tickets of a bus. */
    public const FARE = 'fare';

    public const KINDS = [self::LOAD, self::FARE];

    protected $table = 'trips';

    protected $primaryKey = 'operation_id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['from_on' => 'immutable_date:Y-m-d', 'to_on' => 'immutable_date:Y-m-d', 'odometer_out' => 'float', 'odometer_in' => 'float', 'fuel_litres' => 'float'];
    }

    public function operation(): BelongsTo
    {
        return $this->belongsTo(Operation::class)->withoutGlobalScope('business');
    }

    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class)->withoutGlobalScope('business');
    }

    public function driver(): BelongsTo
    {
        return $this->belongsTo(Driver::class)->withoutGlobalScope('business');
    }

    public function loads(): HasMany
    {
        return $this->hasMany(TripLoad::class, 'operation_id', 'operation_id')->withoutGlobalScope('business')->orderBy('position');
    }

    public function entries(): HasMany
    {
        return $this->hasMany(TripEntry::class, 'operation_id', 'operation_id')->withoutGlobalScope('business')->orderBy('created_at')->orderBy('id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function code(): string
    {
        return (string) $this->operation?->code;
    }

    /** Still to go, or on the road. */
    public function isOpen(): bool
    {
        return in_array($this->state, [self::PLANNED, self::ACTIVE], true);
    }

    /** Km of this trip, or null while one of the two readings is missing. */
    public function km(): ?float
    {
        return $this->odometer_out === null || $this->odometer_in === null || $this->odometer_in <= $this->odometer_out ? null : round($this->odometer_in - $this->odometer_out, 1);
    }
}
