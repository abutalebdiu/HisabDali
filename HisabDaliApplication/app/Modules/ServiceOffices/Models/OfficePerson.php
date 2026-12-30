<?php

namespace App\Modules\ServiceOffices\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M81.16 Somebody of an office and what they may do there. No name and no number of their own: both are read from the account. Written only by Support\OfficePeople. Added by hand (batch 48). */
class OfficePerson extends Model
{
    use HasUuids;

    public const RIGHTS = ['ask', 'approve', 'pay', 'manage'];

    public const INVITED = 'invited';

    public const ACTIVE = 'active';

    public const LEFT = 'left';

    public const REMOVED = 'removed';

    protected $table = 'service_office_people';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['can_ask' => 'boolean', 'can_approve' => 'boolean', 'can_pay' => 'boolean', 'can_manage' => 'boolean', 'invited_at' => 'datetime', 'expires_at' => 'datetime', 'joined_at' => 'datetime', 'ended_at' => 'datetime'];
    }

    public function office(): BelongsTo
    {
        return $this->belongsTo(ServiceOffice::class, 'service_office_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function inviter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'invited_by');
    }

    /** @param string $right ask, approve, pay or manage */
    public function may(string $right): bool
    {
        return $this->state === self::ACTIVE && (bool) $this->{'can_'.$right};
    }

    /** Sees the bookings and bills of the whole office, not only those they asked for. */
    public function seesAll(): bool
    {
        return $this->may('approve') || $this->may('pay') || $this->may('manage');
    }

    /** @return list<string> */
    public function rights(): array
    {
        return array_values(array_filter(self::RIGHTS, fn (string $r) => (bool) $this->{'can_'.$r}));
    }

    /** An invite that can still be taken. */
    public function scopeOpenInvite(Builder $query): Builder
    {
        return $query->where('state', self::INVITED)->where(fn (Builder $q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()));
    }

    public function auditLabel(): string
    {
        return implode(', ', $this->rights());
    }
}
