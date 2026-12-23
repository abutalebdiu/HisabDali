<?php

namespace App\Modules\ChargingGarage\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M40.04 A price of the garage from a day on. Written only by App\Modules\ChargingGarage\Support\Rates. Added by hand (batch 26). */
class ChargingRate extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const CHARGE = 'charge';

    public const UNIT = 'unit';

    public const MONTH = 'month';

    /** Standing there for a night, on top of a charge or a unit. */
    public const NIGHT = 'night';

    public const WHAT = [self::CHARGE, self::UNIT, self::MONTH, self::NIGHT];

    protected $table = 'charging_rates';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['from_on' => 'date:Y-m-d', 'price_paisa' => 'integer'];
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(ChargingVehicle::class, 'charging_vehicle_id')->withoutGlobalScope('business');
    }

    public function auditType(): string
    {
        return 'charging_rate';
    }
}
