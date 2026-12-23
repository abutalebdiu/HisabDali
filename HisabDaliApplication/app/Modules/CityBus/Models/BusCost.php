<?php

namespace App\Modules\CityBus\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** M40.03 A cost paid out of the day's cash; one row for each kind. Written only by Sheets. Added by hand (batch 26). */
class BusCost extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'bus_costs';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['amount_paisa' => 'integer', 'percent_bp' => 'integer'];
    }
}
