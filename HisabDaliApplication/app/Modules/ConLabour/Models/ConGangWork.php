<?php

namespace App\Modules\ConLabour\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Modules\Labour\Models\Attendance;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M45.03 Work measured of a job; its day, wage and state are the attendance row. Written only by Support\GangJobs. Added by hand (batch 28). */
class ConGangWork extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'con_gang_works';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['quantity' => 'decimal:3'];
    }

    public function attendance(): BelongsTo
    {
        return $this->belongsTo(Attendance::class)->withoutGlobalScope('business');
    }

    public function job(): BelongsTo
    {
        return $this->belongsTo(ConGangJob::class, 'job_id')->withoutGlobalScope('business');
    }
}
