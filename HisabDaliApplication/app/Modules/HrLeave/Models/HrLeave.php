<?php

namespace App\Modules\HrLeave\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\User;
use App\Modules\Hr\Models\Employee;
use App\Support\Security\EncryptsSensitive;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * M79.03 One leave: asked for, then approved or refused.
 *
 *     asked ─▶ approved ─(taken back)─▶ cancelled
 *           ─▶ refused, withdrawn
 *
 * reason reads and writes as plain text and is encrypted in the table; it is
 * for the employee and hr.leave.* only. Written only by Leaves. Added by
 * hand (batch 19).
 */
class HrLeave extends Model
{
    use BelongsToBusiness;
    use EncryptsSensitive;
    use HasUuids;

    public const ASKED = 'asked';

    public const APPROVED = 'approved';

    public const REFUSED = 'refused';

    public const WITHDRAWN = 'withdrawn';

    public const CANCELLED = 'cancelled';

    public const STATES = [self::ASKED, self::APPROVED, self::REFUSED, self::WITHDRAWN, self::CANCELLED];

    public const PARTS = ['first', 'second'];

    protected $table = 'hr_leaves';

    protected $guarded = ['*'];

    protected $hidden = ['paper_path', 'reason_enc'];

    protected function casts(): array
    {
        return ['from_day' => 'date:Y-m-d', 'to_day' => 'date:Y-m-d', 'halves' => 'integer', 'by_self' => 'boolean', 'decided_at' => 'datetime', 'cancelled_at' => 'datetime'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class)->withoutGlobalScope('business');
    }

    public function kind(): BelongsTo
    {
        return $this->belongsTo(HrLeaveKind::class, 'hr_leave_kind_id')->withoutGlobalScope('business');
    }

    public function days(): HasMany
    {
        return $this->hasMany(HrLeaveDay::class)->withoutGlobalScope('business')->orderBy('day');
    }

    public function asker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'asked_by');
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function canceller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    public function isAsked(): bool
    {
        return $this->state === self::ASKED;
    }

    public function isApproved(): bool
    {
        return $this->state === self::APPROVED;
    }

    public function stateLabel(?string $locale = null): string
    {
        return (string) __('hr_leave.states.'.$this->state, [], $locale);
    }

    public function auditType(): string
    {
        return 'hr_leave';
    }

    public function auditLabel(): string
    {
        return (string) $this->number;
    }
}
