<?php

namespace App\Modules\GarageWarranties\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Modules\GarageJobs\Models\GarageJob;
use App\Modules\GarageJobs\Models\GarageJobLine;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M84.05 A line of a job that a person took under warranty after looking. Written only by Support\Comebacks. Added by hand (batch 47). */
class GarageFreeLine extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $guarded = ['*'];

    public function job(): BelongsTo
    {
        return $this->belongsTo(GarageJob::class, 'job_id')->withoutGlobalScope('business');
    }

    public function line(): BelongsTo
    {
        return $this->belongsTo(GarageJobLine::class, 'job_line_id')->withoutGlobalScope('business');
    }

    public function warranty(): BelongsTo
    {
        return $this->belongsTo(GarageWarranty::class, 'warranty_id')->withoutGlobalScope('business');
    }
}
