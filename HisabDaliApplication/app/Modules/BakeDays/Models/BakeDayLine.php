<?php

namespace App\Modules\BakeDays\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Modules\Stock\Models\StockEntry;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M67.02 Why a good was thrown away at the end of the day, or that it was only counted again; the rest stands on its stock paper. Written only by Support\DayClose. Added by hand (batch 40). */
class BakeDayLine extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const WASTE = 'waste';

    public const COUNT = 'count';

    public const REASONS = ['stale', 'burnt', 'broken', 'dropped', 'other'];

    protected $table = 'bake_day_lines';

    protected $guarded = ['*'];

    protected $hidden = ['form_key'];

    protected function casts(): array
    {
        return ['day' => 'date:Y-m-d'];
    }

    public function entry(): BelongsTo
    {
        return $this->belongsTo(StockEntry::class, 'stock_entry_id')->withoutGlobalScope('business');
    }
}
