<?php

namespace App\Modules\ChargingGarage\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** M40.04 The electricity bill of the garage for a month, typed from the paper; it books nothing. Written only by App\Modules\ChargingGarage\Support\Power. Added by hand (batch 26). */
class ChargingPowerBill extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'charging_power_bills';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['month_on' => 'date:Y-m-d', 'units' => 'decimal:3', 'amount_paisa' => 'integer'];
    }

    public function auditType(): string
    {
        return 'charging_power_bill';
    }
}
