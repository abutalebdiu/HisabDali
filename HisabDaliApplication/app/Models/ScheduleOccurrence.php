<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * M41.03 One dated task or reminder made from a schedule (SRS R1 Part 3a
 * M41.03 "schedule_occurrences"). Written by hand. Status: pending, done,
 * skipped, missed. Made and moved only by
 * App\Modules\Operations\Support\ScheduleEngine; an activity marks it done
 * through ActivityRecorder.
 */
class ScheduleOccurrence extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const PENDING = 'pending';

    public const DONE = 'done';

    public const SKIPPED = 'skipped';

    public const MISSED = 'missed';

    public const STATUSES = [self::PENDING, self::DONE, self::SKIPPED, self::MISSED];

    protected $table = 'schedule_occurrences';

    protected $fillable = ['schedule_id', 'due_on'];

    protected $attributes = [
        'status' => self::PENDING,
    ];

    protected function casts(): array
    {
        return [
            'due_on' => 'date:Y-m-d',
            'done_on' => 'date:Y-m-d',
            'notified_at' => 'datetime',
        ];
    }

    public function schedule(): BelongsTo
    {
        return $this->belongsTo(Schedule::class);
    }

    public function activity(): BelongsTo
    {
        return $this->belongsTo(Activity::class, 'done_activity_id');
    }

    /** Pending or missed: an activity may still fulfil it (FR-M41.03-04). */
    public function isOpen(): bool
    {
        return in_array($this->status, [self::PENDING, self::MISSED], true);
    }
}
