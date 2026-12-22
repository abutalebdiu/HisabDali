<?php

namespace App\Modules\Drivers\Models;

use App\Models\Asset;
use App\Models\Concerns\BelongsToBusiness;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * M37.03 Who drives a vehicle in which shift, from a day to a day, on every
 * day or on some week days (0 = Sunday … 6 = Saturday, as Carbon's
 * dayOfWeek; null = every day). A night shift belongs to the day it starts
 * on. Which rows count on a day, with substitutes, is Duties::on(). Written
 * only by App\Modules\Drivers\Support\Duties. Added by hand (batch 21).
 */
class VehicleDuty extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const FULL = 'full';

    public const DAY = 'day';

    public const NIGHT = 'night';

    public const SHIFTS = [self::FULL, self::DAY, self::NIGHT];

    protected $table = 'vehicle_duties';

    protected $guarded = ['*'];

    protected $attributes = ['shift' => self::FULL, 'is_substitute' => false];

    protected function casts(): array
    {
        return ['weekdays' => 'array', 'from_on' => 'date:Y-m-d', 'to_on' => 'date:Y-m-d', 'is_substitute' => 'boolean'];
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Asset::class, 'asset_id')->withoutGlobalScope('business');
    }

    public function driver(): BelongsTo
    {
        return $this->belongsTo(Driver::class)->withoutGlobalScope('business');
    }

    /** The regular duty a substitute stands in for. */
    public function replaces(): BelongsTo
    {
        return $this->belongsTo(self::class, 'replaces_id')->withoutGlobalScope('business');
    }

    /** Those who stand in for this duty. */
    public function substitutes(): HasMany
    {
        return $this->hasMany(self::class, 'replaces_id')->withoutGlobalScope('business')->orderBy('from_on');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** Rows with at least one day in the span (2026-12-22). */
    public function scopeBetween(Builder $query, string $from, ?string $to): Builder
    {
        return $query->when($to !== null, fn (Builder $q) => $q->where('vehicle_duties.from_on', '<=', $to))
            ->where(fn (Builder $q) => $q->whereNull('vehicle_duties.to_on')->orWhere('vehicle_duties.to_on', '>=', $from));
    }

    /** "18:00", or null. */
    public function clock(string $field): ?string
    {
        $time = $this->getAttribute($field);

        return $time === null ? null : substr((string) $time, 0, 5);
    }

    public function auditType(): string
    {
        return 'vehicle_duty';
    }

    public function auditLabel(): string
    {
        return implode(' · ', array_filter([(string) $this->vehicle?->name, (string) $this->driver?->displayName()]));
    }
}
