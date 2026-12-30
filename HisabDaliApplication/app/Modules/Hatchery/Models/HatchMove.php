<?php

namespace App\Modules\Hatchery\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Modules\Livestock\Models\LivestockBatch;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M85.05 Spawn or fry that was made, put into the nursery, sold, put into an own pond, died, given or counted; qty is signed. Written only by Support\Lots. Added by hand (batch 47). */
class HatchMove extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const KINDS = ['made', 'nursed', 'sold', 'own_pond', 'dead', 'given', 'count'];

    /** What a person writes on the page of the lot itself. */
    public const BY_HAND = ['dead', 'given', 'count'];

    protected $table = 'hatch_moves';

    protected $guarded = ['*'];

    protected $hidden = ['form_key'];

    protected function casts(): array
    {
        return ['day' => 'date:Y-m-d', 'qty' => 'integer', 'worth_paisa' => 'integer', 'undone_at' => 'datetime'];
    }

    public function lot(): BelongsTo
    {
        return $this->belongsTo(HatchLot::class, 'hatch_lot_id')->withoutGlobalScope('business');
    }

    public function toLot(): BelongsTo
    {
        return $this->belongsTo(HatchLot::class, 'to_lot_id')->withoutGlobalScope('business');
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(LivestockBatch::class, 'livestock_batch_id')->withoutGlobalScope('business');
    }

    public function saleLine(): BelongsTo
    {
        return $this->belongsTo(HatchSaleLine::class, 'hatch_sale_line_id')->withoutGlobalScope('business');
    }

    public function isUndone(): bool
    {
        return $this->undone_at !== null;
    }

    public function scopeStanding(Builder $query): Builder
    {
        return $query->whereNull($this->qualifyColumn('undone_at'));
    }

    public function auditType(): string
    {
        return 'hatch_move';
    }

    public function auditLabel(): string
    {
        return (string) $this->lot?->species;
    }
}
