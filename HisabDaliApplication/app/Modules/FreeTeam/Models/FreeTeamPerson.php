<?php

namespace App\Modules\FreeTeam\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\Membership;
use App\Modules\Parties\Models\Party;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** M47.04 Somebody who works for the agency: a member of the team or a subcontractor, a party of M10. Written only by Support\People. Added by hand (batch 29). */
class FreeTeamPerson extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    /** Owed on 2020, party role worker. */
    public const MEMBER = 'member';

    /** Owed on 2010, party role supplier. */
    public const SUBCONTRACTOR = 'subcontractor';

    public const KINDS = [self::MEMBER, self::SUBCONTRACTOR];

    protected $table = 'free_team_people';

    protected $guarded = ['*'];

    protected $attributes = ['kind' => self::MEMBER];

    protected function casts(): array
    {
        return ['hour_paisa' => 'integer', 'percent_bp' => 'integer', 'archived_at' => 'datetime'];
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class)->withoutGlobalScope('business');
    }

    /** The login of the person, if there is one. */
    public function membership(): BelongsTo
    {
        return $this->belongsTo(Membership::class)->withoutGlobalScope('business');
    }

    public function works(): HasMany
    {
        return $this->hasMany(FreeTeamWork::class, 'person_id')->withoutGlobalScope('business');
    }

    public function earnings(): HasMany
    {
        return $this->hasMany(FreeTeamEarning::class, 'person_id')->withoutGlobalScope('business');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(FreeTeamPayment::class, 'person_id')->withoutGlobalScope('business');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNull($this->qualifyColumn('archived_at'));
    }

    public function name(): string
    {
        return (string) $this->party?->name;
    }

    public function isArchived(): bool
    {
        return $this->archived_at !== null;
    }

    /** The account the person is owed on. */
    public function account(): string
    {
        return $this->kind === self::MEMBER ? '2020' : '2010';
    }

    public function kindLabel(?string $locale = null): string
    {
        return (string) __('free_team.kinds.'.$this->kind, [], $locale);
    }

    public function auditType(): string
    {
        return 'free_team_person';
    }

    public function auditLabel(): string
    {
        return $this->name();
    }
}
