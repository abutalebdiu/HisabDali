<?php

namespace App\Modules\IdentityChecks\Models;

use App\Models\User;
use App\Support\Security\EncryptsSensitive;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * M80.13 One time a person asked for the verified mark; written only by
 * IdentityChecks. One open (waiting or verified) of a person, the others
 * are history.
 *
 *     waiting ─verify─▶ verified ─end─▶ ended
 *        ├─refuse─▶ refused      (the person may send again)
 *        └─taken back─▶ ended
 *
 * name, nid and birth_date read and write as plain text and are encrypted in
 * the table. The number is never shown whole, to nobody: maskedSensitive().
 * Added by hand (batch 22).
 */
class IdentityCheck extends Model
{
    use EncryptsSensitive;
    use HasUuids;

    public const WAITING = 'waiting';

    public const VERIFIED = 'verified';

    public const REFUSED = 'refused';

    public const ENDED = 'ended';

    public const STATES = [self::WAITING, self::VERIFIED, self::REFUSED, self::ENDED];

    /** Why an admin refuses. */
    public const REFUSE = ['unreadable', 'other_person', 'differs', 'other'];

    /** Why an admin ends a mark. */
    public const END = ['other_person', 'misused', 'sold', 'other'];

    /** Written by the system: the number is somebody else's mark; the person took it back; the account was deleted. */
    public const OWN = ['nid_used', 'taken_back', 'deleted'];

    protected $table = 'identity_checks';

    protected $guarded = ['*'];

    protected $attributes = ['state' => self::WAITING];

    protected $hidden = ['nid_key'];

    protected function casts(): array
    {
        return ['agreed_at' => 'datetime', 'sent_at' => 'datetime', 'decided_at' => 'datetime', 'ended_at' => 'datetime', 'purge_on' => 'date:Y-m-d'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function papers(): HasMany
    {
        return $this->hasMany(IdentityPaper::class);
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereIn('identity_checks.state', [self::WAITING, self::VERIFIED]);
    }

    public function isWaiting(): bool
    {
        return $this->state === self::WAITING;
    }

    public function isVerified(): bool
    {
        return $this->state === self::VERIFIED;
    }

    public function stateLabel(?string $locale = null): string
    {
        return (string) __('identity_checks.states.'.$this->state, [], $locale);
    }

    /** The words for why, in the reader's language; null when there is none. */
    public function reasonLabel(?string $locale = null): ?string
    {
        return $this->reason === null ? null : (string) __('identity_checks.reasons.'.$this->reason, [], $locale);
    }

    public function auditType(): string
    {
        return 'identity_check';
    }

    /** Never the name: the audit log is no second copy of the NID. */
    public function auditLabel(): string
    {
        return (string) $this->number;
    }
}
