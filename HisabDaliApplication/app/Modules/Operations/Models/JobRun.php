<?php

namespace App\Modules\Operations\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * One run of a nightly job (M41.03 schedule generation, reminders), so a
 * run can be checked and the same day is not processed twice by mistake.
 * Written by hand; a stand-in for the platform job log (M32) until it is
 * built. Not scoped to a business: one row covers every business.
 */
class JobRun extends Model
{
    use HasUuids;

    public const RUNNING = 'running';

    public const DONE = 'done';

    public const FAILED = 'failed';

    protected $table = 'job_runs';

    protected $fillable = ['job', 'run_for', 'status', 'counts', 'error', 'started_at', 'finished_at'];

    protected $attributes = [
        'status' => self::RUNNING,
        'counts' => '{}',
    ];

    protected function casts(): array
    {
        return [
            'run_for' => 'date:Y-m-d',
            'counts' => 'array',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }
}
