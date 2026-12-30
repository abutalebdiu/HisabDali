<?php

namespace App\Modules\Hatchery\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Modules\Livestock\Models\LivestockUnit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** M85.05 Spawn (grams) or fry (pieces) of one round. What is left is the sum of its moves. Written only by Support\Lots. Added by hand (batch 47). */
class HatchLot extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const SPAWN = 'spawn';

    public const FRY = 'fry';

    public const STAGES = [self::SPAWN, self::FRY];

    /** What a lot of this stage is counted in. */
    public const UNITS = [self::SPAWN => 'gram', self::FRY => 'piece'];

    protected $table = 'hatch_lots';

    protected $guarded = ['*'];

    protected $hidden = ['form_key'];

    protected function casts(): array
    {
        return ['day' => 'date:Y-m-d', 'per_kg' => 'integer', 'undone_at' => 'datetime'];
    }

    public function run(): BelongsTo
    {
        return $this->belongsTo(HatchRun::class, 'hatch_run_id')->withoutGlobalScope('business');
    }

    public function fromLot(): BelongsTo
    {
        return $this->belongsTo(self::class, 'from_lot_id')->withoutGlobalScope('business');
    }

    public function pond(): BelongsTo
    {
        return $this->belongsTo(LivestockUnit::class, 'livestock_unit_id')->withoutGlobalScope('business');
    }

    public function moves(): HasMany
    {
        return $this->hasMany(HatchMove::class)->withoutGlobalScope('business')->orderBy('day')->orderBy('created_at')->orderBy('id');
    }

    public function isUndone(): bool
    {
        return $this->undone_at !== null;
    }

    public function scopeStanding(Builder $query): Builder
    {
        return $query->whereNull($this->qualifyColumn('undone_at'));
    }

    /** The pond or tank, or the place in his own words; "" when neither was said. Needs pond.asset. */
    public function spot(): string
    {
        return $this->pond?->asset?->name ?? (string) $this->place;
    }

    public function isSpawn(): bool
    {
        return $this->stage === self::SPAWN;
    }

    public function auditType(): string
    {
        return 'hatch_lot';
    }

    public function auditLabel(): string
    {
        return (string) $this->species;
    }
}
