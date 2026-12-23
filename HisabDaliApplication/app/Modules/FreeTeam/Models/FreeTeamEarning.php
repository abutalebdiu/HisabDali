<?php

namespace App\Modules\FreeTeam\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\Voucher;
use App\Modules\FreeProjects\Models\FreeProject;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M47.04 What somebody earned on a project: hours, a piece of work or percent. It stands while its voucher stands. Written only by Support\Earnings. Added by hand (batch 29). */
class FreeTeamEarning extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const HOURS = 'hours';

    public const PIECE = 'piece';

    public const PERCENT = 'percent';

    public const BASES = [self::HOURS, self::PIECE, self::PERCENT];

    protected $table = 'free_team_earnings';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['on_day' => 'date:Y-m-d', 'minutes' => 'integer', 'hour_paisa' => 'integer', 'percent_bp' => 'integer', 'base_paisa' => 'integer', 'amount_paisa' => 'integer'];
    }

    public function person(): BelongsTo
    {
        return $this->belongsTo(FreeTeamPerson::class, 'person_id')->withoutGlobalScope('business');
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(FreeProject::class, 'project_id')->withoutGlobalScope('business');
    }

    public function work(): BelongsTo
    {
        return $this->belongsTo(FreeTeamWork::class, 'work_id')->withoutGlobalScope('business');
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class)->withoutGlobalScope('business');
    }

    /** Only those whose voucher was not taken back. */
    public function scopeStanding(Builder $query): Builder
    {
        return $query->whereExists(fn ($q) => $q->selectRaw('1')->from('vouchers')->whereColumn('vouchers.id', 'free_team_earnings.voucher_id')->where('vouchers.status', Voucher::POSTED));
    }

    public function stands(): bool
    {
        return (bool) $this->voucher?->isPosted();
    }

    public function auditType(): string
    {
        return 'free_team_earning';
    }

    public function auditLabel(): string
    {
        return (string) ($this->what ?: __('free_team.bases.'.$this->basis, [], 'bn'));
    }
}
