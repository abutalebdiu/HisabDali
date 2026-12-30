<?php

namespace App\Modules\GarageJobs\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M84.02 One problem of a job card: the customer's words, and what the mechanic found. Written by App\Modules\GarageJobs\Support\Problems. Added by hand (batch 47). */
class GarageJobProblem extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const OPEN = 'open';

    public const DONE = 'done';

    public const NOT_DONE = 'not_done';

    public const STATES = [self::OPEN, self::DONE, self::NOT_DONE];

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['position' => 'integer'];
    }

    public function job(): BelongsTo
    {
        return $this->belongsTo(GarageJob::class, 'job_id')->withoutGlobalScope('business');
    }
}
