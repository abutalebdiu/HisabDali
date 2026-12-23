<?php

namespace App\Modules\ConLabour\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Modules\ConProjects\Models\ConProject;
use App\Modules\Parties\Models\Party;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** M45.03 A piece of work given to a gang for a fixed price: open, done or cancelled. Written only by Support\GangJobs. Added by hand (batch 28). */
class ConGangJob extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const OPEN = 'open';

    public const DONE = 'done';

    public const CANCELLED = 'cancelled';

    public const STATES = [self::OPEN, self::DONE, self::CANCELLED];

    protected $table = 'con_gang_jobs';

    protected $guarded = ['*'];

    protected $attributes = ['state' => self::OPEN];

    protected function casts(): array
    {
        return ['quantity' => 'decimal:3', 'rate_paisa' => 'integer', 'total_paisa' => 'integer', 'agreed_on' => 'date:Y-m-d'];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(ConProject::class, 'project_id')->withoutGlobalScope('business');
    }

    /** The leader of the gang. */
    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class)->withoutGlobalScope('business');
    }

    public function works(): HasMany
    {
        return $this->hasMany(ConGangWork::class, 'job_id')->withoutGlobalScope('business');
    }

    public function isOpen(): bool
    {
        return $this->state === self::OPEN;
    }

    public function auditLabel(): string
    {
        return (string) $this->what;
    }
}
