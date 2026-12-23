<?php

namespace App\Modules\StaffLeaving\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\User;
use App\Modules\Hr\Models\Employee;
use App\Modules\Parties\Models\Party;
use App\Support\Casts\JsonObject;
use App\Support\Security\EncryptsSensitive;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * M79.11 The final settlement of an employee.
 *
 *     draft ◀─▶ checked ─▶ approved ─▶ reversed
 *       └─▶ dropped
 *
 * Whether it is paid is never stored: Settlements::paid() reads it from the
 * payments. note reads and writes as plain text and is encrypted in the
 * table. Written only by Settlements. Added by hand (batch 26).
 */
class StaffLeaving extends Model
{
    use BelongsToBusiness;
    use EncryptsSensitive;
    use HasUuids;

    public const DRAFT = 'draft';

    public const CHECKED = 'checked';

    public const APPROVED = 'approved';

    public const REVERSED = 'reversed';

    public const DROPPED = 'dropped';

    public const OPEN = [self::DRAFT, self::CHECKED];

    /** Why a job ends; what the law says of each is config hisabdali.staff_leaving.rules. */
    public const WHYS = ['resigned', 'terminated', 'no_work', 'health', 'misconduct', 'retired', 'contract_over', 'agreed', 'died'];

    public const JOB_KINDS = ['permanent', 'temporary'];

    protected $table = 'staff_leavings';

    protected $guarded = ['*'];

    protected $attributes = ['state' => self::DRAFT, 'version' => 1, 'facts' => '{}', 'earn_paisa' => 0, 'cut_paisa' => 0, 'advance_paisa' => 0, 'net_paisa' => 0, 'short_paisa' => 0, 'owed_before_paisa' => 0];

    protected function casts(): array
    {
        return [
            'service_from' => 'date:Y-m-d', 'last_day' => 'date:Y-m-d', 'notice_on' => 'date:Y-m-d', 'pay_by' => 'date:Y-m-d', 'entry_date' => 'date:Y-m-d', 'facts' => JsonObject::class, 'version' => 'integer',
            'earn_paisa' => 'integer', 'cut_paisa' => 'integer', 'advance_paisa' => 'integer', 'net_paisa' => 'integer', 'short_paisa' => 'integer', 'owed_before_paisa' => 'integer',
            'checked_at' => 'datetime', 'approved_at' => 'datetime', 'reversed_at' => 'datetime',
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class)->withoutGlobalScope('business');
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class)->withoutGlobalScope('business');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(StaffLeavingLine::class)->withoutGlobalScope('business')->orderBy('sort')->orderBy('created_at')->orderBy('id');
    }

    public function maker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function checker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'checked_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function isOpen(): bool
    {
        return in_array($this->state, self::OPEN, true);
    }

    public function isApproved(): bool
    {
        return $this->state === self::APPROVED;
    }

    public function whyLabel(?string $locale = null): string
    {
        return (string) __('staff_leaving.whys.'.$this->why, [], $locale);
    }

    public function auditType(): string
    {
        return 'staff_leaving';
    }

    public function auditLabel(): string
    {
        return trim($this->number.' '.$this->getAttribute('name'));
    }
}
