<?php

namespace App\Modules\DairyBreeding\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Modules\Livestock\Models\LivestockRecord;
use App\Modules\Livestock\Models\LivestockUnit;
use App\Support\Casts\JsonObject;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M58.03 One round of a cow, from heat to calving. Written only by Support\Breeding. Added by hand (batch 35). */
class DairyBreeding extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const OPEN = 'open';

    public const PREGNANT = 'pregnant';

    public const EMPTY = 'empty';

    public const LOST = 'lost';

    public const CALVED = 'calved';

    protected $table = 'dairy_breedings';

    protected $guarded = ['*'];

    protected $hidden = ['steps', 'schedules'];

    protected $attributes = ['result' => self::OPEN, 'calves' => '[]', 'steps' => '[]', 'schedules' => '{}'];

    protected function casts(): array
    {
        return array_fill_keys(['heat_on', 'served_on', 'checked_on', 'result_on', 'expected_on', 'dry_on', 'dried_on'], 'date:Y-m-d') + ['turn' => 'integer', 'calves' => 'array', 'steps' => 'array', 'schedules' => JsonObject::class];
    }

    public function cow(): BelongsTo
    {
        return $this->belongsTo(LivestockUnit::class, 'livestock_unit_id')->withoutGlobalScope('business');
    }

    /** The service, with its cost. */
    public function record(): BelongsTo
    {
        return $this->belongsTo(LivestockRecord::class, 'livestock_record_id')->withoutGlobalScope('business');
    }

    public function birth(): BelongsTo
    {
        return $this->belongsTo(LivestockRecord::class, 'calving_record_id')->withoutGlobalScope('business');
    }

    /** Served and nobody knows yet. */
    public function waits(): bool
    {
        return $this->result === self::OPEN && $this->served_on !== null;
    }

    /** Only a heat was seen. */
    public function onlyHeat(): bool
    {
        return $this->result === self::OPEN && $this->served_on === null;
    }

    public function isPregnant(): bool
    {
        return $this->result === self::PREGNANT;
    }

    /** What was written last, or null. */
    public function lastStep(): ?string
    {
        $steps = $this->steps;

        return $steps === [] ? null : $steps[count($steps) - 1]['step'];
    }

    /** The last day something was written for. */
    public function lastDay(): ?string
    {
        return collect([$this->heat_on, $this->served_on, $this->checked_on, $this->dried_on, $this->result_on])->filter()->map(fn ($d) => $d->toDateString())->max();
    }

    public function auditType(): string
    {
        return 'dairy_breeding';
    }

    public function auditLabel(): string
    {
        return (string) $this->cow?->loadMissing('asset')->label();
    }
}
