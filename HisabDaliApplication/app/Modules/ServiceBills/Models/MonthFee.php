<?php

namespace App\Modules\ServiceBills\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** M81.14 A provider's fee for one month, once. Written only by App\Modules\ServiceBills\Support\MonthlyFees. Added by hand (batch 23). */
class MonthFee extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $table = 'service_month_fees';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['month' => 'date:Y-m-d', 'amount_paisa' => 'integer', 'created_at' => 'datetime'];
    }
}
