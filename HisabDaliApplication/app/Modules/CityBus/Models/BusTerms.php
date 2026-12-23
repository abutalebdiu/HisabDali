<?php

namespace App\Modules\CityBus\Models;

use App\Models\Asset;
use App\Models\Concerns\BelongsToBusiness;
use App\Modules\Vehicles\Support\Vehicles;
use App\Support\Display;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** M40.03 Whose a bus is from a day on, and the management fee. Written only by App\Modules\CityBus\Support\Owners. Added by hand (batch 26). */
class BusTerms extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const NONE = 'none';

    public const DAY = 'day';

    public const PERCENT = 'percent';

    public const FEES = [self::NONE, self::DAY, self::PERCENT];

    protected $table = 'bus_terms';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['from_on' => 'date:Y-m-d', 'fee_paisa' => 'integer', 'fee_bp' => 'integer'];
    }

    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class)->withoutGlobalScope('business');
    }

    /** The own share first, then the largest. */
    public function owners(): HasMany
    {
        return $this->hasMany(BusOwner::class)->withoutGlobalScope('business')->orderByRaw('party_id IS NOT NULL')->orderByDesc('percent_bp')->orderBy('id');
    }

    public function auditType(): string
    {
        return 'bus_terms';
    }

    public function auditLabel(): string
    {
        return ($this->asset === null ? '' : Vehicles::label($this->asset).' · ').Display::date($this->from_on);
    }
}
