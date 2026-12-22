<?php

namespace App\Modules\Hr\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\Membership;
use App\Modules\Parties\Models\Party;
use App\Support\Security\EncryptsSensitive;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * M79.01 Somebody who works for pay in a business: a party with the role
 * "worker" (name and mobile are the party's) and what HR keeps next to it.
 * Written only by App\Modules\Hr\Support\Employees.
 *
 *     working ◀─▶ on_leave, either ─▶ left ─(works again)─▶ working
 *
 * nid and emergency_mobile read and write as plain text and are encrypted in
 * the table. Added by hand (batch 18).
 */
class Employee extends Model
{
    use BelongsToBusiness;
    use EncryptsSensitive;
    use HasUuids;

    public const WORKING = 'working';

    public const ON_LEAVE = 'on_leave';

    public const LEFT = 'left';

    public const STATES = [self::WORKING, self::ON_LEAVE, self::LEFT];

    /** How somebody is paid; the amounts come with M79.04. */
    public const PAY_KINDS = ['monthly', 'daily', 'hourly', 'piece', 'commission'];

    protected $table = 'employees';

    protected $guarded = ['*'];

    protected $hidden = ['photo_path'];

    protected $attributes = ['state' => self::WORKING, 'pay_kind' => 'monthly', 'away' => '[]'];

    protected function casts(): array
    {
        return ['joined_on' => 'date:Y-m-d', 'left_on' => 'date:Y-m-d', 'away' => 'array'];
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class)->withoutGlobalScope('business');
    }

    public function membership(): BelongsTo
    {
        return $this->belongsTo(Membership::class)->withoutGlobalScope('business');
    }

    public function post(): BelongsTo
    {
        return $this->belongsTo(HrPost::class, 'post_id')->withoutGlobalScope('business');
    }

    public function section(): BelongsTo
    {
        return $this->belongsTo(HrPost::class, 'section_id')->withoutGlobalScope('business');
    }

    public function shift(): BelongsTo
    {
        return $this->belongsTo(HrShift::class, 'shift_id')->withoutGlobalScope('business');
    }

    public function steps(): HasMany
    {
        return $this->hasMany(EmployeeStep::class)->withoutGlobalScope('business')->orderByDesc('created_at')->orderByDesc('id');
    }

    public function attendances(): HasMany
    {
        return $this->hasMany(HrAttendance::class)->withoutGlobalScope('business');
    }

    /** By name, number, or the last digits of the mobile. */
    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $term = trim((string) $term);

        if ($term === '') {
            return $query;
        }

        $like = '%'.addcslashes(mb_strtolower((string) \App\Support\BanglaInput::digits($term)), '%_\\').'%';

        return $query->where(fn (Builder $q) => $q->whereHas('party', fn (Builder $p) => $p->search($term))
            ->orWhereRaw('lower(employees.number) like ?', [$like]));
    }

    /** Working there on at least one day of the span (days as 2026-12-22). */
    public function scopeThereBetween(Builder $query, string $from, string $to): Builder
    {
        return $query->where('employees.joined_on', '<=', $to)
            ->where(fn (Builder $q) => $q->whereNull('employees.left_on')->orWhere('employees.left_on', '>=', $from));
    }

    public function isLeft(): bool
    {
        return $this->state === self::LEFT;
    }

    /** Joined by that day, not gone before it, and not between leaving and coming back. */
    public function wasThereOn(string $day): bool
    {
        foreach ((array) $this->away as [$from, $to]) {
            if ($from <= $day && $day <= $to) {
                return false;
            }
        }

        return $this->joined_on->toDateString() <= $day && ($this->left_on === null || $this->left_on->toDateString() >= $day);
    }

    public function displayName(): string
    {
        return (string) $this->party?->name;
    }

    public function stateLabel(?string $locale = null): string
    {
        return (string) __('hr.states.'.$this->state, [], $locale);
    }

    public function auditType(): string
    {
        return 'employee';
    }

    public function auditLabel(): string
    {
        return trim($this->number.' '.$this->displayName());
    }
}
