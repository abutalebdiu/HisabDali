<?php

namespace App\Modules\FishCycles\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\User;
use App\Modules\Livestock\Models\LivestockBatch;
use App\Modules\LivestockBooks\Models\LivestockTrade;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** M85.02 Fish put into a cycle on one day: bought, of the own hatchery, given, or there already. Written only by Support\Cycles. Added by hand (batch 47). */
class FishStocking extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const BOUGHT = 'bought';

    public const OWN = 'own';

    public const FREE = 'free';

    public const HAD = 'had';

    public const ORIGINS = [self::BOUGHT, self::OWN, self::FREE, self::HAD];

    protected $table = 'fish_stockings';

    protected $guarded = ['*'];

    protected $hidden = ['form_key'];

    protected function casts(): array
    {
        return ['done_on' => 'date:Y-m-d', 'undone_at' => 'datetime'];
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(LivestockBatch::class, 'livestock_batch_id')->withoutGlobalScope('business');
    }

    public function rows(): HasMany
    {
        return $this->hasMany(FishStockingRow::class)->withoutGlobalScope('business')->orderBy('line_no');
    }

    public function trade(): BelongsTo
    {
        return $this->belongsTo(LivestockTrade::class, 'livestock_trade_id')->withoutGlobalScope('business');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function scopeStanding(Builder $query): Builder
    {
        return $query->whereNull('fish_stockings.undone_at');
    }

    public function auditType(): string
    {
        return 'fish_stocking';
    }

    public function auditLabel(): string
    {
        return (string) $this->batch?->loadMissing('operation')->label();
    }
}
