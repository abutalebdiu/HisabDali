<?php

namespace App\Modules\TravelCosts\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\Voucher;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M44.05 The one voucher (TJ) by which the costs of a group that left are taken in. Written only by Support\Costs. Added by hand (batch 28). */
class TravelCostDone extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'travel_cost_dones';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['sums' => 'array'];
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class)->withoutGlobalScope('business');
    }
}
