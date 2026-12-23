<?php

namespace App\Modules\VehicleCosts\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Modules\Items\Models\Item;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M37.05 One line of a repair: labour, a part bought for it, a part out of the own stock. Written only by VehicleJobs. Added by hand (batch 24). */
class VehicleJobLine extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const LABOUR = 'labour';

    public const BOUGHT = 'bought';

    public const STOCK = 'stock';

    /** The kinds that are parts. */
    public const PARTS = [self::BOUGHT, self::STOCK];

    protected $table = 'vehicle_job_lines';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['qty' => 'float', 'amount_paisa' => 'integer', 'line_no' => 'integer'];
    }

    public function job(): BelongsTo
    {
        return $this->belongsTo(VehicleJob::class, 'vehicle_job_id')->withoutGlobalScope('business');
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class)->withoutGlobalScope('business');
    }
}
