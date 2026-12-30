<?php

namespace App\Modules\FishPonds\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Modules\Livestock\Models\LivestockUnit;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * M85.01 What only a fish farm knows of a pond: what it is used for, what it
 * is, its size as typed. Written only by Support\Ponds. Added by hand (batch 47).
 */
class FishPond extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    /** Used for: to grow fish, as a nursery, for brood fish, or a tank of the hatchery. */
    public const USES = ['grow', 'nursery', 'brood', 'tank'];

    public const KINDS = ['pond', 'gher', 'canal', 'tank'];

    protected $table = 'fish_ponds';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['size' => 'float'];
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(LivestockUnit::class, 'livestock_unit_id')->withoutGlobalScope('business');
    }

    public function auditType(): string
    {
        return 'fish_pond';
    }

    public function auditLabel(): string
    {
        return (string) $this->unit?->loadMissing('asset')->label();
    }
}
