<?php

namespace App\Modules\LaundryOrders\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M43.01 A picture of clothes as they were taken in, on the private disk. Written by App\Modules\LaundryOrders\Support\Photos. Added by hand (batch 27). */
class LaundryPhoto extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['bytes' => 'integer'];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(LaundryOrder::class, 'order_id')->withoutGlobalScope('business');
    }
}
