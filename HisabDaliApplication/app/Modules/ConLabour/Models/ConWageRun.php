<?php

namespace App\Modules\ConLabour\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\Account;
use App\Modules\ConProjects\Models\ConProject;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** M45.03 People paid at one time. Written only by Support\WageRuns. Added by hand (batch 28). */
class ConWageRun extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'con_wage_runs';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['paid_on' => 'date:Y-m-d'];
    }

    public function rows(): HasMany
    {
        return $this->hasMany(ConWageRunRow::class, 'run_id')->withoutGlobalScope('business');
    }

    /** What was taken off advances at this time (batch 29). */
    public function advances(): HasMany
    {
        return $this->hasMany(ConLabourAdvance::class, 'run_id')->withoutGlobalScope('business');
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(ConProject::class, 'project_id')->withoutGlobalScope('business');
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class)->withoutGlobalScope('business');
    }
}
