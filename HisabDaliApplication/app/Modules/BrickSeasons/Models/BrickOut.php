<?php

namespace App\Modules\BrickSeasons\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M72.01 Bricks taken out of a round on one day: good ones, and broken or badly burnt ones. Added by hand (batch 42). */
class BrickOut extends BrickStep
{
    protected $table = 'brick_outs';

    protected function casts(): array
    {
        return ['day' => 'date:Y-m-d', 'good' => 'integer', 'broken' => 'integer', 'contract' => 'boolean', 'undone_at' => 'datetime'];
    }

    public function lot(): BelongsTo
    {
        return $this->belongsTo(BrickLot::class, 'lot_id')->withoutGlobalScope('business');
    }

    public static function source(): string
    {
        return 'brick_out';
    }

    public function auditType(): string
    {
        return 'brick_out';
    }
}
