<?php

namespace App\Modules\FreeTeam\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\Voucher;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M47.04 What one person got at one time of paying; it stands while its voucher stands. Written only by Support\Pays. Added by hand (batch 29). */
class FreeTeamPayment extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'free_team_payments';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['amount_paisa' => 'integer'];
    }

    public function run(): BelongsTo
    {
        return $this->belongsTo(FreeTeamRun::class, 'run_id')->withoutGlobalScope('business');
    }

    public function person(): BelongsTo
    {
        return $this->belongsTo(FreeTeamPerson::class, 'person_id')->withoutGlobalScope('business');
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class)->withoutGlobalScope('business');
    }

    /** Only those whose voucher was not taken back. */
    public function scopeStanding(Builder $query): Builder
    {
        return $query->whereExists(fn ($q) => $q->selectRaw('1')->from('vouchers')->whereColumn('vouchers.id', 'free_team_payments.voucher_id')->where('vouchers.status', Voucher::POSTED));
    }

    public function stands(): bool
    {
        return (bool) $this->voucher?->isPosted();
    }

    public function auditType(): string
    {
        return 'free_team_payment';
    }

    public function auditLabel(): string
    {
        return (string) $this->person?->name();
    }
}
