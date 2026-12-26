<?php

namespace App\Modules\MilkCustomers\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** M58.05 The price of a litre from a day on: of one customer, or of the farm (no customer). Written only by Support\Prices. Added by hand (batch 36). */
class MilkPrice extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'milk_prices';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['price_paisa' => 'integer', 'from_on' => 'date:Y-m-d'];
    }
}
