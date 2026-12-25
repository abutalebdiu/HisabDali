<?php

namespace App\Modules\Mess\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\Membership;
use App\Modules\Parties\Models\Party;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * M54.01 One time somebody belongs to a mess, from joined_on until left_on
 * (both days count). Written by MessPeople\Support\Members only. Added by
 * hand (batch 33).
 */
class MessMember extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'mess_members';

    protected $guarded = ['*'];

    protected $attributes = ['eats' => true, 'sms_ok' => false, 'usual' => '{"breakfast":0,"lunch":100,"dinner":100}'];

    protected function casts(): array
    {
        return ['joined_on' => 'date:Y-m-d', 'left_on' => 'date:Y-m-d', 'eats' => 'boolean', 'usual' => 'array', 'sms_ok' => 'boolean', 'sms_ok_on' => 'date:Y-m-d'];
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class)->withoutGlobalScope('business');
    }

    public function membership(): BelongsTo
    {
        return $this->belongsTo(Membership::class)->withoutGlobalScope('business');
    }

    public function stays(): HasMany
    {
        return $this->hasMany(MessStay::class, 'member_id')->withoutGlobalScope('business');
    }

    public function name(): string
    {
        return (string) $this->party?->name;
    }

    /** The log names nobody of a mess. */
    public function auditLabel(): ?string
    {
        return null;
    }

    public function isHere(?string $day = null): bool
    {
        $day ??= \App\Modules\Mess\Support\Mess::today();

        return $this->joined_on->toDateString() <= $day && ($this->left_on === null || $this->left_on->toDateString() >= $day);
    }

    /** Somebody who was here on at least one day of a time. */
    public function scopeBetween(Builder $query, string $from, string $until): Builder
    {
        return $query->where('mess_members.joined_on', '<=', $until)->where(fn (Builder $q) => $q->whereNull('mess_members.left_on')->orWhere('mess_members.left_on', '>=', $from));
    }
}
