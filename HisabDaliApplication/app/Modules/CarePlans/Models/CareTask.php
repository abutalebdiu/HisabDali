<?php

namespace App\Modules\CarePlans\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Modules\Livestock\Models\LivestockBatch;
use App\Modules\Livestock\Models\LivestockRecord;
use App\Modules\Livestock\Models\LivestockUnit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * M57.03 One thing to give on one day to one flock or one animal, from a plan
 * or added by hand. "done" always has its record. Written only by
 * Support\CareTasks. Added by hand (batch 35).
 */
class CareTask extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const OPEN = 'open';

    public const DONE = 'done';

    public const DROPPED = 'dropped';

    protected $table = 'care_tasks';

    protected $guarded = ['*'];

    protected $hidden = ['form_key'];

    protected $attributes = ['state' => self::OPEN, 'rests' => false, 'of_record' => false, 'every_unit' => 'day', 'remind_days' => 1, 'line_no' => 0];

    protected function casts(): array
    {
        return ['due_on' => 'date:Y-m-d', 'every' => 'integer', 'remind_days' => 'integer', 'rests' => 'boolean', 'of_record' => 'boolean', 'line_no' => 'integer'];
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(LivestockUnit::class, 'livestock_unit_id')->withoutGlobalScope('business');
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(LivestockBatch::class, 'livestock_batch_id')->withoutGlobalScope('business');
    }

    public function record(): BelongsTo
    {
        return $this->belongsTo(LivestockRecord::class, 'livestock_record_id')->withoutGlobalScope('business');
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(CarePlan::class, 'care_plan_id')->withoutGlobalScope('business');
    }

    /** Still to be given, of what is there. */
    public function scopeWaiting(Builder $query): Builder
    {
        return $query->where('care_tasks.state', self::OPEN)->where('care_tasks.rests', false);
    }

    public function isOpen(): bool
    {
        return $this->state === self::OPEN;
    }

    /** "১ নং শেড: ব্রয়লার ডিসেম্বর" or "লালী · AN-001". Needs unit.asset and batch.operation. */
    public function who(): string
    {
        return $this->batch !== null ? $this->unit->asset->name.': '.$this->batch->operation->title : $this->unit->label();
    }

    public function auditType(): string
    {
        return 'care_task';
    }

    public function auditLabel(): string
    {
        return $this->name.' '.$this->due_on?->toDateString();
    }
}
