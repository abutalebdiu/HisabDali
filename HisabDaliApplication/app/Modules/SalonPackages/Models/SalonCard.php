<?php

namespace App\Modules\SalonPackages\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\User;
use App\Modules\Parties\Models\Party;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/** M42.03 The membership card of a customer: one number that stays when it is renewed. The days and the percent off are in its terms. Written only by Cards. Added by hand (batch 26). */
class SalonCard extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const OPEN = 'open';

    public const CANCELLED = 'cancelled';

    protected $table = 'salon_cards';

    protected $guarded = ['*'];

    public function terms(): HasMany
    {
        return $this->hasMany(SalonCardTerm::class, 'card_id')->withoutGlobalScope('business')->orderBy('starts_on')->orderBy('created_at');
    }

    public function events(): HasMany
    {
        return $this->hasMany(SalonPlanEvent::class, 'card_id')->withoutGlobalScope('business');
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class)->withoutGlobalScope('business');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** The term that counts on a day, or null. */
    public function termOn(?string $day = null): ?SalonCardTerm
    {
        $day ??= Carbon::now('Asia/Dhaka')->toDateString();

        return $this->state !== self::OPEN ? null : $this->terms->first(fn (SalonCardTerm $t) => $t->state === SalonCardTerm::RUNNING && $t->starts_on->toDateString() <= $day && $t->ends_on->toDateString() >= $day);
    }

    /** The last day it is paid for, or null. */
    public function endsOn(): ?Carbon
    {
        return $this->terms->where('state', SalonCardTerm::RUNNING)->sortBy(fn (SalonCardTerm $t) => $t->ends_on->toDateString())->last()?->ends_on;
    }

    /** valid, over (its last day is past), or cancelled. */
    public function standing(): string
    {
        if ($this->state !== self::OPEN || ($end = $this->endsOn()) === null) {
            return self::CANCELLED;
        }

        return $end->toDateString() < Carbon::now('Asia/Dhaka')->toDateString() ? 'over' : 'valid';
    }

    public function auditType(): string
    {
        return 'salon_card';
    }

    public function auditLabel(): string
    {
        return (string) $this->number;
    }
}
