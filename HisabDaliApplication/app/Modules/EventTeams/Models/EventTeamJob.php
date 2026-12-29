<?php

namespace App\Modules\EventTeams\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\Voucher;
use App\Modules\EventBookings\Models\EventBooking;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M68.04 A team asked for an event: for what, for how much, how sure, and its bill. Written only by App\Modules\EventTeams\Support\Teams. Added by hand (batch 40). */
class EventTeamJob extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const ASKED = 'asked';

    public const SURE = 'sure';

    public const DONE = 'done';

    public const OFF = 'off';

    public const STATES = [self::ASKED, self::SURE, self::DONE, self::OFF];

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['agreed_paisa' => 'integer'];
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(EventTeam::class, 'team_id')->withoutGlobalScope('business');
    }

    /** The booking has the key of its operation. */
    public function booking(): BelongsTo
    {
        return $this->belongsTo(EventBooking::class, 'operation_id')->withoutGlobalScope('business');
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class)->withoutGlobalScope('business');
    }

    public function scopeUnbilled(Builder $query): void
    {
        $query->whereDoesntHave('voucher', fn ($v) => $v->withoutGlobalScope('business')->where('status', Voucher::POSTED));
    }

    /** Its bill is written and stands. */
    public function isBilled(): bool
    {
        return $this->voucher?->isPosted() ?? false;
    }

    public function auditLabel(): string
    {
        return $this->team?->party?->name.', '.$this->booking?->code();
    }
}
