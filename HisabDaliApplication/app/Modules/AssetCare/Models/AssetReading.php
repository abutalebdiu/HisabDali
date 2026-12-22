<?php

namespace App\Modules\AssetCare\Models;

use App\Models\Asset;
use App\Models\Concerns\BelongsToBusiness;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M33.03 What a meter showed on a day (km or hours). Written only by Readings. Added by hand (batch 21). */
class AssetReading extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const KM = 'km';

    public const HOUR = 'hour';

    public const KINDS = [self::KM, self::HOUR];

    protected $table = 'asset_readings';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['read_on' => 'date:Y-m-d', 'value' => 'float', 'carried' => 'float', 'total' => 'float', 'new_meter' => 'boolean', 'cancelled_at' => 'datetime'];
    }

    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class)->withoutGlobalScope('business');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** Readings that count. */
    public function scopeStanding(Builder $query): Builder
    {
        return $query->whereNull('asset_readings.cancelled_at');
    }

    public function auditType(): string
    {
        return 'asset_reading';
    }

    public function auditLabel(): string
    {
        return $this->value.' '.$this->kind;
    }
}
