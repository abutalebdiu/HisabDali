<?php

namespace App\Modules\RestBills\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Modules\RestOrders\Models\RestOrderLine;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M82.05 How many plates of a line of the order are in a bill. Added by hand (batch 46). */
class RestBillLine extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'rest_bill_lines';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['qty' => 'integer'];
    }

    public function orderLine(): BelongsTo
    {
        return $this->belongsTo(RestOrderLine::class, 'order_line_id')->withoutGlobalScope('business');
    }
}
