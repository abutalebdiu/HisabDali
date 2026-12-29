<?php

namespace App\Modules\BrickSeasons\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

/** M72.01 A round of the kiln: raw bricks loaded, the day the fire was lit and the day it went out. Added by hand (batch 42). */
class BrickLot extends BrickStep
{
    protected $table = 'brick_lots';

    protected function casts(): array
    {
        return ['day' => 'date:Y-m-d', 'qty' => 'integer', 'number' => 'integer', 'fire_on' => 'date:Y-m-d', 'out_on' => 'date:Y-m-d', 'closed_on' => 'date:Y-m-d', 'contract' => 'boolean', 'undone_at' => 'datetime'];
    }

    public function outs(): HasMany
    {
        return $this->hasMany(BrickOut::class, 'lot_id')->withoutGlobalScope('business')->orderBy('day')->orderBy('created_at')->orderBy('id');
    }

    public static function source(): string
    {
        return 'brick_lot';
    }

    public function auditType(): string
    {
        return 'brick_lot';
    }
}
