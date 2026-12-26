<?php

namespace App\Modules\Repairs\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\Operation;
use App\Models\User;
use App\Modules\Parties\Models\Party;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * M63.03 A thing taken in for repair; its operation (MR-…) has the same key.
 * Written by App\Modules\Repairs\Support\Tickets, its steps by Steps, its
 * parts by Parts, its money by RepairMoney. No lock or password of a phone is
 * kept anywhere. Added by hand (batch 38).
 */
class RepairTicket extends Model
{
    use BelongsToBusiness;

    /** states (as the operation): taken in, being worked on, ready to go back, handed back, called off. */
    public const PLANNED = 'planned';

    public const ACTIVE = 'active';

    public const READY = 'ready';

    public const DELIVERED = 'delivered';

    public const CANCELLED = 'cancelled';

    public const STATES = [self::PLANNED, self::ACTIVE, self::READY, self::DELIVERED, self::CANCELLED];

    public const OPEN = [self::PLANNED, self::ACTIVE, self::READY];

    /** steps: where the work is. "ready" stands for repaired and for "could not be done" (outcome). */
    public const TAKEN = 'taken';

    public const LOOKED = 'looked';

    public const TOLD = 'told';

    public const AGREED = 'agreed';

    public const FIXING = 'fixing';

    public const PARTS = 'parts';

    public const GIVEN = 'given';

    /** Before it is ready, in the order of the work. */
    public const WORK = [self::TAKEN, self::LOOKED, self::TOLD, self::AGREED, self::FIXING, self::PARTS];

    public const FIXED = 'fixed';

    public const FAILED = 'failed';

    public const KINDS = ['phone', 'tablet', 'laptop', 'tv_fridge', 'fan', 'other'];

    public const MARKS = ['scratch', 'glass', 'dent'];

    public const CAME = ['sim', 'memory', 'cover', 'charger'];

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'serial' => 'integer', 'free' => 'boolean', 'needs_yes' => 'boolean', 'price_paisa' => 'integer', 'warranty_days' => 'integer', 'look' => 'array', 'came' => 'array',
            'taken_on' => 'date:Y-m-d', 'due_on' => 'date:Y-m-d', 'agreed_on' => 'date:Y-m-d', 'warranty_until' => 'date:Y-m-d', 'told_on' => 'date:Y-m-d',
            'ready_at' => 'immutable_datetime', 'delivered_at' => 'immutable_datetime', 'cancelled_at' => 'immutable_datetime',
        ];
    }

    public function operation(): BelongsTo
    {
        return $this->belongsTo(Operation::class)->withoutGlobalScope('business');
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class)->withoutGlobalScope('business');
    }

    public function faultKind(): BelongsTo
    {
        return $this->belongsTo(RepairFault::class, 'fault_id')->withoutGlobalScope('business');
    }

    public function earlier(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id')->withoutGlobalScope('business');
    }

    public function again(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->withoutGlobalScope('business')->orderBy('serial');
    }

    public function parts(): HasMany
    {
        return $this->hasMany(RepairPart::class, 'ticket_id')->withoutGlobalScope('business')->orderBy('created_at')->orderBy('id');
    }

    public function moves(): HasMany
    {
        return $this->hasMany(RepairMove::class, 'ticket_id')->withoutGlobalScope('business')->orderBy('made_at')->orderBy('id');
    }

    public function bills(): HasMany
    {
        return $this->hasMany(RepairBill::class, 'ticket_id')->withoutGlobalScope('business')->orderBy('created_at');
    }

    /** The one that stands. */
    public function bill(): HasOne
    {
        return $this->hasOne(RepairBill::class, 'ticket_id')->withoutGlobalScope('business')->where('state', RepairBill::OPEN);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** "১২৩" */
    public function number(): string
    {
        return Display::digits((string) $this->serial);
    }

    /** "MR-26-…-0007" */
    public function code(): string
    {
        return (string) $this->operation?->code;
    }

    public function name(): string
    {
        return (string) $this->party?->name;
    }

    /** "মোবাইল Samsung A12, কালো" */
    public function thing(?string $locale = null): string
    {
        return trim(__('repairs.kinds.'.$this->kind, [], $locale).' '.$this->model).(filled($this->colour) ? ', '.$this->colour : '');
    }

    /** What is wrong: the chip and his words. */
    public function wrong(?string $locale = null): string
    {
        return implode(': ', array_filter([$this->faultKind?->label($locale), $this->fault]));
    }

    /** "…4321", or null. */
    public function lastFour(): ?string
    {
        return filled($this->imei) ? '…'.mb_substr((string) $this->imei, -4) : null;
    }

    public function isOpen(): bool
    {
        return in_array($this->state, self::OPEN, true);
    }

    public function failed(): bool
    {
        return $this->outcome === self::FAILED;
    }

    /** The day is over and it is not ready yet. */
    public function isLate(): bool
    {
        return in_array($this->state, [self::PLANNED, self::ACTIVE], true) && $this->due_on !== null && $this->due_on->toDateString() < CarbonImmutable::now('Asia/Dhaka')->toDateString();
    }

    /** Whole days it has been ready. */
    public function waits(): int
    {
        return $this->ready_at === null ? 0 : max(0, (int) $this->ready_at->setTimezone('Asia/Dhaka')->startOfDay()->diffInDays(CarbonImmutable::now('Asia/Dhaka')->startOfDay()));
    }

    /** Audit log subject type; the same as the operation. */
    public function auditType(): string
    {
        return 'operation';
    }

    public function auditLabel(): string
    {
        return $this->code();
    }
}
