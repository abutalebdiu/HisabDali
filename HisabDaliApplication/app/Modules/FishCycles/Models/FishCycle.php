<?php

namespace App\Modules\FishCycles\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Modules\Livestock\Models\LivestockBatch;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * M85.02 What only a fish farm knows of a cycle: what weight he means to
 * catch at and about when. Name, days and state are the operation's, fish are
 * in the records. Written only by Support\Cycles. Added by hand (batch 47).
 */
class FishCycle extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'fish_cycles';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['target_g' => 'integer', 'planned_end_on' => 'date:Y-m-d', 'was_there' => 'boolean', 'before_paisa' => 'integer', 'cancelled_at' => 'datetime'];
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(LivestockBatch::class, 'livestock_batch_id')->withoutGlobalScope('business');
    }

    public function auditType(): string
    {
        return 'fish_cycle';
    }

    public function auditLabel(): string
    {
        return (string) $this->batch?->loadMissing('operation')->label();
    }
}
