<?php

namespace App\Modules\FreeTeam\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Modules\FreeProjects\Models\FreeProject;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** M47.04 Work agreed with a person for a project, for a sum or for percent of the money of the project. Written only by Support\Works. Added by hand (batch 29). */
class FreeTeamWork extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const OPEN = 'open';

    public const DONE = 'done';

    public const CANCELLED = 'cancelled';

    public const STATES = [self::OPEN, self::DONE, self::CANCELLED];

    public const BASES = [FreeTeamEarning::PIECE, FreeTeamEarning::PERCENT];

    protected $table = 'free_team_works';

    protected $guarded = ['*'];

    protected $attributes = ['state' => self::OPEN];

    protected function casts(): array
    {
        return ['total_paisa' => 'integer', 'percent_bp' => 'integer', 'agreed_on' => 'date:Y-m-d', 'due_on' => 'date:Y-m-d'];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(FreeProject::class, 'project_id')->withoutGlobalScope('business');
    }

    public function person(): BelongsTo
    {
        return $this->belongsTo(FreeTeamPerson::class, 'person_id')->withoutGlobalScope('business');
    }

    public function earnings(): HasMany
    {
        return $this->hasMany(FreeTeamEarning::class, 'work_id')->withoutGlobalScope('business');
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->where($this->qualifyColumn('state'), self::OPEN);
    }

    public function isOpen(): bool
    {
        return $this->state === self::OPEN;
    }

    public function auditType(): string
    {
        return 'free_team_work';
    }

    public function auditLabel(): string
    {
        return (string) $this->what;
    }
}
