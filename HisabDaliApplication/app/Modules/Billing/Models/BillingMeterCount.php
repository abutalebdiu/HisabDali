<?php

namespace App\Modules\Billing\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * M32.02 How many people, outlets or vehicles a business had on one day.
 * Added by hand; written once a day by App\Modules\Billing\Support\Meters.
 */
class BillingMeterCount extends Model
{
    use HasUuids;

    protected $table = 'billing_meter_counts';

    protected $fillable = ['business_id', 'meter_key', 'day', 'units'];

    protected function casts(): array
    {
        return ['day' => 'date:Y-m-d', 'units' => 'integer'];
    }
}
