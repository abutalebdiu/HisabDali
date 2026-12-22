<?php

namespace App\Modules\StaffMoney\Models;

use App\Models\Account;
use App\Models\Concerns\BelongsToBusiness;
use App\Models\User;
use App\Modules\Hr\Models\Employee;
use App\Support\Security\EncryptsSensitive;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * M79.06 An advance or loan to an employee.
 *
 *     asked ─▶ given ─(nothing came back yet)─▶ cancelled
 *           ─▶ refused, withdrawn
 *
 * reason reads and writes as plain text and is encrypted in the table.
 * Written only by Advances. Added by hand (batch 19).
 */
class StaffAdvance extends Model
{
    use BelongsToBusiness;
    use EncryptsSensitive;
    use HasUuids;

    public const ASKED = 'asked';

    public const REFUSED = 'refused';

    public const WITHDRAWN = 'withdrawn';

    public const GIVEN = 'given';

    public const CANCELLED = 'cancelled';

    /** Paid out here, or standing on 1110 from before. */
    public const MONEY = 'money';

    public const BEFORE = 'before';

    protected $table = 'staff_advances';

    protected $guarded = ['*'];

    protected $hidden = ['reason_enc'];

    protected function casts(): array
    {
        return ['amount_paisa' => 'integer', 'instalment_paisa' => 'integer', 'by_self' => 'boolean', 'given_on' => 'date:Y-m-d', 'decided_at' => 'datetime', 'cancelled_at' => 'datetime'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class)->withoutGlobalScope('business');
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class)->withoutGlobalScope('business');
    }

    public function entries(): HasMany
    {
        return $this->hasMany(StaffAdvanceEntry::class)->withoutGlobalScope('business')->orderBy('day')->orderBy('created_at')->orderBy('id');
    }

    public function planChanges(): HasMany
    {
        return $this->hasMany(StaffAdvanceChange::class)->withoutGlobalScope('business')->orderBy('created_at')->orderBy('id');
    }

    public function asker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'asked_by');
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function isAsked(): bool
    {
        return $this->state === self::ASKED;
    }

    public function isGiven(): bool
    {
        return $this->state === self::GIVEN;
    }

    public function stateLabel(?string $locale = null): string
    {
        return (string) __('staff_advances.states.'.$this->state, [], $locale);
    }

    public function auditType(): string
    {
        return 'staff_advance';
    }

    public function auditLabel(): string
    {
        return (string) $this->number;
    }
}
