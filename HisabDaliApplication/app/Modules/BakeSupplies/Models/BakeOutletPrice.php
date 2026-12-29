<?php

namespace App\Modules\BakeSupplies\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** M67.04 A good an outlet takes, with its own price or the common one, from a day on. Added by hand (batch 40). */
class BakeOutletPrice extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'bake_outlet_prices';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['from_on' => 'date:Y-m-d', 'usual' => 'boolean', 'price_paisa' => 'integer'];
    }
}
