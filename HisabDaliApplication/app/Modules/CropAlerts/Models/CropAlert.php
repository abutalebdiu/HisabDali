<?php

namespace App\Modules\CropAlerts\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\Operation;
use App\Models\Schedule;
use App\Models\ScheduleOccurrence;
use App\Models\User;
use App\Modules\Operations\Support\OperationSettings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M28.02 One thing the crops need a look at. The words are made by AlertWords when it is read. Written only by Alerts. Added by hand (batch 25). */
class CropAlert extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const TASK = 'task';

    public const DANGER = 'danger';

    public const LATE = 'late';

    public const NO_LIST = 'no_list';

    /** In the order they are told. */
    public const KINDS = [self::DANGER, self::TASK, self::LATE, self::NO_LIST];

    /** What comes out of the crop calendar: only for those who may see it. */
    public const CALENDAR_KINDS = [self::TASK, self::LATE, self::NO_LIST];

    public const NEW = 'new';

    public const SEEN = 'seen';

    public const DONE = 'done';

    public const LATER = 'later';

    /** What a person can press. */
    public const MARKS = [self::SEEN, self::DONE, self::LATER];

    protected $table = 'crop_alerts';

    protected $guarded = ['*'];

    protected $attributes = ['state' => self::NEW, 'data' => '{}'];

    protected function casts(): array
    {
        return ['day' => 'date:Y-m-d', 'for_day' => 'date:Y-m-d', 'until_day' => 'date:Y-m-d', 'severity' => 'integer', 'data' => 'array', 'state_at' => 'datetime'];
    }

    public function operation(): BelongsTo
    {
        return $this->belongsTo(Operation::class)->withoutGlobalScope('business');
    }

    public function occurrence(): BelongsTo
    {
        return $this->belongsTo(ScheduleOccurrence::class, 'schedule_occurrence_id')->withoutGlobalScope('business');
    }

    public function marker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'state_by');
    }

    /** The work was done, skipped or moved to another day meanwhile, or the days are over: nothing is left to do about it. */
    public function isOver(string $today): bool
    {
        if ($this->kind === self::DANGER) {
            return $this->until_day->toDateString() < $today;
        }

        if ($this->schedule_occurrence_id !== null) {
            return ! $this->occurrence?->isOpen() || $this->occurrence->due_on->toDateString() !== $this->for_day->toDateString();
        }

        return $this->operation === null || in_array($this->operation->status, OperationSettings::finalStatuses(), true) || (int) $this->operation->getAttribute('crop_tasks') > 0;
    }

    /** What isOver() and the words need, in as few queries as can be. */
    public function scopeForReading(Builder $query): Builder
    {
        return $query->with([
            'operation' => fn ($q) => $q->withoutGlobalScope('business')->withCount(['schedules as crop_tasks' => fn ($s) => $s->withoutGlobalScope('business')->where('schedule_type', Schedule::CROP_TASK)]),
            'occurrence' => fn ($q) => $q->withoutGlobalScope('business')->with(['schedule' => fn ($s) => $s->withoutGlobalScope('business')]),
        ]);
    }

    public function scopeOfKinds(Builder $query, array $kinds): Builder
    {
        return $query->whereIn('kind', $kinds);
    }
}
