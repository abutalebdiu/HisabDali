<?php

namespace App\Modules\Agents\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M19.06 One agent asked for one job, and the answer. Written only by AgentJobs. Added by hand (batch 17). */
class AgentOffer extends Model
{
    use HasUuids;

    public const ASKED = 'asked';

    public const TAKEN = 'taken';

    public const NO = 'no';

    /** Not answered in time, or somebody else was quicker. */
    public const MISSED = 'missed';

    public $timestamps = false;

    protected $table = 'agent_offers';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['answered_at' => 'datetime'];
    }

    public function agent(): BelongsTo
    {
        return $this->belongsTo(DeliveryAgent::class, 'delivery_agent_id');
    }

    public function job(): BelongsTo
    {
        return $this->belongsTo(AgentJob::class, 'agent_job_id')->withoutGlobalScope('business');
    }
}
