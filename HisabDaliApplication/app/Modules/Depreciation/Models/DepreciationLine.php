<?php

namespace App\Modules\Depreciation\Models;

use App\Models\Asset;
use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M33.05 One asset in one posted period, or its last days before it went. Written only by Runs, Disposals and DepreciationKeeper. Added by hand (batch 25). */
class DepreciationLine extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'asset_depreciation_lines';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['from_on' => 'date:Y-m-d', 'to_on' => 'date:Y-m-d', 'amount_paisa' => 'integer', 'undone_at' => 'datetime'];
    }

    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class)->withoutGlobalScope('business');
    }

    public function run(): BelongsTo
    {
        return $this->belongsTo(DepreciationRun::class, 'run_id')->withoutGlobalScope('business');
    }
}
