<?php

namespace App\Modules\VehicleIncidents\Models;

use App\Models\Activity;
use App\Models\Asset;
use App\Models\Concerns\BelongsToBusiness;
use App\Models\User;
use App\Modules\Drivers\Models\Driver;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * M37.06 An accident, damage or a fine of a vehicle: the side of an activity
 * that needs columns. Story, place, other side and who was hurt are read
 * from the activity. Written only by Support\Incidents.
 *
 *     open ⇄ settled,  open ─▶ cancelled (written by mistake, no money on it)
 *
 * Added by hand (batch 24).
 */
class VehicleIncident extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const ACCIDENT = 'accident';

    public const DAMAGE = 'damage';

    public const FINE = 'fine';

    public const KINDS = [self::ACCIDENT, self::DAMAGE, self::FINE];

    public const OPEN = 'open';

    public const SETTLED = 'settled';

    public const CANCELLED = 'cancelled';

    public const STATES = [self::OPEN, self::SETTLED, self::CANCELLED];

    /** Was anybody hurt? */
    public const HURT = ['none', 'injured', 'dead'];

    /** No claim; asked for; the insurer agreed; the insurer said no. What was paid is in the money. */
    public const INSURANCE = ['none', 'asked', 'agreed', 'refused'];

    protected $table = 'vehicle_incidents';

    protected $guarded = ['*'];

    protected $attributes = ['state' => self::OPEN, 'insurance' => 'none'];

    protected function casts(): array
    {
        return ['day' => 'date:Y-m-d', 'settled_on' => 'date:Y-m-d', 'deadline_on' => 'date:Y-m-d', 'expected_paisa' => 'integer'];
    }

    public function activity(): BelongsTo
    {
        return $this->belongsTo(Activity::class)->withoutGlobalScope('business');
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Asset::class, 'asset_id')->withoutGlobalScope('business');
    }

    public function driver(): BelongsTo
    {
        return $this->belongsTo(Driver::class)->withoutGlobalScope('business');
    }

    public function money(): HasMany
    {
        return $this->hasMany(VehicleIncidentMoney::class)->withoutGlobalScope('business')->orderBy('day')->orderBy('created_at')->orderBy('id');
    }

    public function photos(): HasMany
    {
        return $this->hasMany(VehicleIncidentPhoto::class)->withoutGlobalScope('business')->orderBy('created_at')->orderBy('id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function scopeStanding(Builder $query): Builder
    {
        return $query->where('vehicle_incidents.state', '!=', self::CANCELLED);
    }

    /** What the activity keeps: place, other_side, hurt. */
    public function detail(string $key): ?string
    {
        $value = $this->activity?->fields()[$key] ?? null;

        return is_string($value) && $value !== '' ? $value : null;
    }

    public function story(): ?string
    {
        return $this->activity?->notes;
    }

    /** "14:30", or null. */
    public function clock(): ?string
    {
        return $this->at === null ? null : substr((string) $this->at, 0, 5);
    }

    public function isOpen(): bool
    {
        return $this->state === self::OPEN;
    }

    public function isFine(): bool
    {
        return $this->kind === self::FINE;
    }

    public function auditType(): string
    {
        return 'vehicle_incident';
    }

    public function auditLabel(): string
    {
        return __('vehicle_incidents.kinds.'.$this->kind, [], 'bn').' '.$this->day?->format('d-m-Y');
    }
}
