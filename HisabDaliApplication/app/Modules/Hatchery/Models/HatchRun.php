<?php

namespace App\Modules\Hatchery\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\Operation;
use App\Models\User;
use App\Modules\Livestock\Models\LivestockUnit;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** M85.05 One round of breeding, an operation of type hatch_run. Its costs and sales stand on that operation. Written only by Support\Rounds. Added by hand (batch 47). */
class HatchRun extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const RUNNING = 'running';

    public const DONE = 'done';

    public const CANCELLED = 'cancelled';

    protected $table = 'hatch_runs';

    protected $guarded = ['*'];

    protected $hidden = ['form_key'];

    protected function casts(): array
    {
        return ['day' => 'date:Y-m-d', 'finished_on' => 'date:Y-m-d', 'females' => 'integer', 'males' => 'integer', 'eggs_gram' => 'integer'];
    }

    public function operation(): BelongsTo
    {
        return $this->belongsTo(Operation::class)->withoutGlobalScope('business');
    }

    public function brood(): BelongsTo
    {
        return $this->belongsTo(HatchBrood::class, 'hatch_brood_id')->withoutGlobalScope('business');
    }

    public function pond(): BelongsTo
    {
        return $this->belongsTo(LivestockUnit::class, 'livestock_unit_id')->withoutGlobalScope('business');
    }

    public function costs(): HasMany
    {
        return $this->hasMany(HatchCost::class)->withoutGlobalScope('business')->orderBy('day')->orderBy('created_at')->orderBy('id');
    }

    public function lots(): HasMany
    {
        return $this->hasMany(HatchLot::class)->withoutGlobalScope('business')->orderBy('day')->orderBy('created_at')->orderBy('id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** The pond or tank, or the place in his own words; "" when neither was said. Needs pond.asset. */
    public function spot(): string
    {
        return $this->pond?->asset?->name ?? (string) $this->place;
    }

    /** "HY-26-0001 · রুই" for lists. Needs operation. */
    public function label(): string
    {
        return $this->operation?->code.' · '.$this->species;
    }

    public function isRunning(): bool
    {
        return $this->state === self::RUNNING;
    }

    public function auditType(): string
    {
        return 'hatch_run';
    }

    public function auditLabel(): string
    {
        return (string) $this->operation?->code;
    }
}
