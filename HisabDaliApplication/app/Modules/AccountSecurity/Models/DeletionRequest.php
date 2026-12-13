<?php

namespace App\Modules\AccountSecurity\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * M01.05 A person's request to delete their account. Written by hand.
 *
 * requested → cancelled (the person, before effective_at, from a signed-in
 * session only, FR-M01.05-04) or completed (the nightly job,
 * Support/AccountDeletion::runDue). One open request per person
 * (BR-M01.05-03). The number for the completion SMS is kept encrypted and
 * emptied at the end.
 */
class DeletionRequest extends Model
{
    use HasUuids;

    public const REQUESTED = 'requested';

    public const CANCELLED = 'cancelled';

    public const COMPLETED = 'completed';

    public const STATUSES = [self::REQUESTED, self::CANCELLED, self::COMPLETED];

    public const REASONS = ['not_useful', 'privacy', 'other_app', 'other'];

    protected $table = 'deletion_requests';

    protected $fillable = ['reason'];

    protected $hidden = ['notice_mobile_enc'];

    protected $attributes = [
        'status' => self::REQUESTED,
    ];

    protected function casts(): array
    {
        return [
            'notice_mobile_enc' => 'encrypted',
            'requested_at' => 'datetime',
            'effective_at' => 'datetime',
            'completed_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->where('status', self::REQUESTED);
    }

    public function isOpen(): bool
    {
        return $this->status === self::REQUESTED;
    }

    public function auditType(): string
    {
        return 'deletion_request';
    }

    public function auditLabel(): string
    {
        return __('account_deletion.audit_label', [], 'bn');
    }

    /** The person's open request, or null. */
    public static function openFor(User|string $user): ?self
    {
        $id = $user instanceof User ? $user->getKey() : $user;

        return self::query()->open()->where('user_id', $id)->latest('requested_at')->first();
    }
}
