<?php

namespace App\Modules\PoultryFlocks\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Modules\Livestock\Models\LivestockBatch;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * M57.01 What only a poultry farm knows of a batch: broiler or layer, when he
 * means to sell. Name, days and state are the operation's, heads are in the
 * records. Written only by Support\Flocks. Added by hand (batch 35).
 */
class PoultryFlock extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'poultry_flocks';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['bought' => 'integer', 'free' => 'integer', 'dead_arrival' => 'integer', 'was_there' => 'boolean', 'before_paisa' => 'integer', 'target_days' => 'integer'];
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(LivestockBatch::class, 'livestock_batch_id')->withoutGlobalScope('business');
    }

    /** "ব্রয়লার", "লেয়ার" in the page language. */
    public function useName(): string
    {
        return (string) __('poultry_flocks.uses.'.$this->use);
    }

    public function auditType(): string
    {
        return 'poultry_flock';
    }

    public function auditLabel(): string
    {
        return (string) $this->batch?->loadMissing('operation')->label();
    }
}
