<?php

namespace App\Modules\FreeTime\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\Membership;
use App\Modules\FreeProjects\Models\FreeProject;
use App\Modules\FreeProjects\Support\FreeSettings;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M47.01 A clock that runs now, one for each member. Written only by Support\Clocks. Added by hand (batch 29). */
class FreeClock extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'free_clocks';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['started_at' => 'datetime', 'told_at' => 'datetime', 'billable' => 'boolean'];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(FreeProject::class, 'project_id')->withoutGlobalScope('business');
    }

    public function membership(): BelongsTo
    {
        return $this->belongsTo(Membership::class)->withoutGlobalScope('business');
    }

    /** Whole minutes since it was started, at least one. */
    public function minutes(): int
    {
        return max(1, (int) floor($this->started_at->diffInSeconds(now(), true) / 60));
    }

    /** So long that it was surely forgotten: how long the work took is asked, not taken from the clock. */
    public function isForgotten(): bool
    {
        return $this->minutes() > (int) FreeSettings::get('clock_hours') * 60;
    }
}
