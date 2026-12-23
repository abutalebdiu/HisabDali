<?php

namespace App\Modules\PressSteps\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M46.03 One step of one job: when it began, who finished it and when. Written by Support\JobSteps. Added by hand (batch 29). */
class PressJobStep extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'press_job_steps';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['needs_proof' => 'boolean', 'sort' => 'integer', 'started_at' => 'datetime', 'done_at' => 'datetime'];
    }

    public function doneBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'done_by');
    }

    /** Begun or finished: it stays where it is. */
    public function isFixed(): bool
    {
        return $this->started_at !== null || $this->done_at !== null;
    }
}
