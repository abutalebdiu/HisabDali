<?php

namespace App\Modules\Depreciation\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\User;
use App\Models\Voucher;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** M33.05 The depreciation of a period, posted in one voucher. Written only by Runs and DepreciationKeeper. Added by hand (batch 25). */
class DepreciationRun extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'asset_depreciation_runs';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['starts_on' => 'date:Y-m-d', 'ends_on' => 'date:Y-m-d', 'total_paisa' => 'integer', 'undone_at' => 'datetime'];
    }

    public function lines(): HasMany
    {
        return $this->hasMany(DepreciationLine::class, 'run_id')->withoutGlobalScope('business');
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class)->withoutGlobalScope('business');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isUndone(): bool
    {
        return $this->undone_at !== null;
    }
}
