<?php

namespace App\Modules\GarageVehicles\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Modules\GarageJobs\Models\GarageJob;
use App\Modules\Parties\Models\Party;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * M84.01 A vehicle of a customer of a garage. Written by
 * App\Modules\GarageVehicles\Support\Vehicles. No chassis or engine number and
 * no papers are kept. Started from "php artisan hisab:crud garage_vehicles",
 * then changed by hand (batch 47).
 */
class GarageVehicle extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const KINDS = ['motorcycle', 'cng', 'auto', 'car', 'micro', 'pickup', 'truck', 'bus', 'tractor', 'other'];

    public const ON = 'on';

    /** Sold away or comes no more. */
    public const AWAY = 'away';

    protected $table = 'garage_vehicles';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['year' => 'integer'];
    }

    /** Whose it is now. */
    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class)->withoutGlobalScope('business');
    }

    public function owners(): HasMany
    {
        return $this->hasMany(GarageVehicleOwner::class, 'vehicle_id')->withoutGlobalScope('business')->orderBy('from_on')->orderBy('created_at');
    }

    public function readings(): HasMany
    {
        return $this->hasMany(GarageVehicleReading::class, 'vehicle_id')->withoutGlobalScope('business')->orderByDesc('read_on')->orderByDesc('created_at')->orderByDesc('id');
    }

    public function jobs(): HasMany
    {
        return $this->hasMany(GarageJob::class, 'vehicle_id')->withoutGlobalScope('business')->orderByDesc('taken_at')->orderByDesc('serial');
    }

    /** What everybody calls it: the number, or the name in own words. */
    public function label(): string
    {
        return (string) ($this->reg_no ?? $this->name);
    }

    /** The same on a paper or in a text for the customer. The name in own words often holds that of its owner: once the vehicle was sold, its kind stands there instead. */
    public function paperLabel(?string $locale = null): string
    {
        return $this->reg_no === null && $this->owners()->count() > 1 ? $this->about($locale) : $this->label();
    }

    /** "মোটরসাইকেল · Honda CB Shine · লাল" */
    public function about(?string $locale = null): string
    {
        return implode(' · ', array_filter([(string) __('garage_vehicles.options.kind.'.$this->kind, [], $locale), $this->model, $this->colour]));
    }

    /** Audit log subject type. */
    public function auditType(): string
    {
        return 'garage_vehicle';
    }

    public function auditLabel(): string
    {
        return $this->label();
    }
}
