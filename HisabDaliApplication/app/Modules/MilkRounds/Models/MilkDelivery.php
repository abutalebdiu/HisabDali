<?php

namespace App\Modules\MilkRounds\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** M58.05 Litres one customer got at one time of a day; 0 is "took none". Written only by Support\Deliveries and, for the bill, MilkBills. Added by hand (batch 36). */
class MilkDelivery extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'milk_deliveries';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['day' => 'date:Y-m-d', 'qty' => 'float', 'price_paisa' => 'integer', 'billed_price_paisa' => 'integer'];
    }
}
