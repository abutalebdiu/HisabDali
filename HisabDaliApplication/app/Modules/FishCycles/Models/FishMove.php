<?php

namespace App\Modules\FishCycles\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Modules\Livestock\Models\LivestockBatch;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** M85.02 Fish taken out of one cycle and put into the one of another pond. Written only by Support\Moves. Added by hand (batch 47). */
class FishMove extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'fish_moves';

    protected $guarded = ['*'];

    protected $hidden = ['form_key'];

    protected function casts(): array
    {
        return ['done_on' => 'date:Y-m-d', 'opened' => 'boolean', 'undone_at' => 'datetime'];
    }

    public function from(): BelongsTo
    {
        return $this->belongsTo(LivestockBatch::class, 'from_batch_id')->withoutGlobalScope('business');
    }

    public function to(): BelongsTo
    {
        return $this->belongsTo(LivestockBatch::class, 'to_batch_id')->withoutGlobalScope('business');
    }

    public function rows(): HasMany
    {
        return $this->hasMany(FishMoveRow::class)->withoutGlobalScope('business')->orderBy('line_no');
    }

    public function scopeStanding(Builder $query): Builder
    {
        return $query->whereNull('fish_moves.undone_at');
    }

    public function auditType(): string
    {
        return 'fish_move';
    }

    public function auditLabel(): string
    {
        return (string) $this->from?->loadMissing('operation')->label();
    }
}
