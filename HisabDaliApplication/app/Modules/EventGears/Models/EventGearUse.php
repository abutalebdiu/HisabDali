<?php

namespace App\Modules\EventGears\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M68.05 A thing that goes along to an own event: asked, out, back. Written by App\Modules\EventGears\Support\GearUses. Added by hand (batch 41). */
class EventGearUse extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['qty' => 'integer', 'came' => 'integer', 'broken' => 'integer', 'missing' => 'integer', 'out_at' => 'immutable_datetime', 'back_at' => 'immutable_datetime'];
    }

    public function gear(): BelongsTo
    {
        return $this->belongsTo(EventGear::class, 'gear_id')->withoutGlobalScope('business');
    }
}
