<?php

namespace App\Modules\FreeTeam\Models;

use App\Models\Account;
use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** M47.04 One time of paying the team. Written only by Support\Pays. Added by hand (batch 29). */
class FreeTeamRun extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'free_team_runs';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['paid_on' => 'date:Y-m-d'];
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class)->withoutGlobalScope('business');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(FreeTeamPayment::class, 'run_id')->withoutGlobalScope('business');
    }

    public function auditType(): string
    {
        return 'free_team_run';
    }

    public function auditLabel(): string
    {
        return (string) $this->paid_on?->format('d-m-Y');
    }
}
