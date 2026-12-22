<?php

namespace App\Modules\AssetCare\Models;

use App\Models\Asset;
use App\Models\Concerns\BelongsToBusiness;
use App\Models\Schedule;
use App\Modules\Parties\Models\Party;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * M33.03 A service an asset needs again and again, by days and/or by km or
 * hours. Written only by App\Modules\AssetCare\Support\AssetServices; how
 * near it is: ServiceState. Added by hand (batch 21).
 */
class AssetService extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const ACTIVE = 'active';

    public const STOPPED = 'stopped';

    public const UNITS = ['day', 'week', 'month'];

    protected $table = 'asset_services';

    protected $guarded = ['*'];

    protected $attributes = ['state' => self::ACTIVE, 'remind_days' => 0];

    protected function casts(): array
    {
        return [
            'every_n' => 'integer', 'every_run' => 'float', 'start_on' => 'date:Y-m-d', 'start_value' => 'float', 'start_total' => 'float', 'last_on' => 'date:Y-m-d', 'last_total' => 'float',
            'next_on' => 'date:Y-m-d', 'next_total' => 'float', 'told_total' => 'float', 'remind_days' => 'integer', 'remind_run' => 'float', 'expected_paisa' => 'integer', 'stopped_at' => 'datetime',
        ];
    }

    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class)->withoutGlobalScope('business');
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class)->withoutGlobalScope('business');
    }

    public function schedule(): BelongsTo
    {
        return $this->belongsTo(Schedule::class)->withoutGlobalScope('business');
    }

    public function logs(): HasMany
    {
        return $this->hasMany(AssetServiceLog::class)->withoutGlobalScope('business')->orderByDesc('done_on')->orderByDesc('created_at');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('asset_services.state', self::ACTIVE);
    }

    public function isActive(): bool
    {
        return $this->state === self::ACTIVE;
    }

    public function auditType(): string
    {
        return 'asset_service';
    }

    public function auditLabel(): string
    {
        return $this->name.' ('.($this->asset?->label() ?? '').')';
    }
}
