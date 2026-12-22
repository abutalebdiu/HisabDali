<?php

namespace App\Modules\Payroll\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\User;
use App\Modules\Hr\Models\Employee;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M79.04 What an employee is paid from a day on. Written only by Structures. Added by hand (batch 19). */
class PayStructure extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const KINDS = Employee::PAY_KINDS;

    /** Paid by the month, with days away taken off; the others by what they worked. */
    public const BY_MONTH = ['monthly', 'piece', 'commission'];

    public const OVER_WAYS = ['none', 'times', 'fixed'];

    protected $table = 'pay_structures';

    protected $guarded = ['*'];

    protected $attributes = ['kind' => 'monthly', 'basic_paisa' => 0, 'allowances' => '[]', 'pieces' => '[]', 'over_way' => 'none', 'over_times' => 0, 'over_paisa' => 0, 'commission_from' => 'hand', 'commission_bp' => 0];

    protected function casts(): array
    {
        return ['starts_on' => 'date:Y-m-d', 'basic_paisa' => 'integer', 'allowances' => 'array', 'pieces' => 'array', 'over_times' => 'integer', 'over_paisa' => 'integer', 'commission_bp' => 'integer', 'taken_back_at' => 'datetime'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class)->withoutGlobalScope('business');
    }

    public function writer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function scopeStanding(Builder $query): Builder
    {
        return $query->whereNull('taken_back_at');
    }

    /** What the sums need. @return array<string, mixed> */
    public function terms(): array
    {
        return $this->only(['id', 'kind', 'basic_paisa', 'allowances', 'pieces', 'over_way', 'over_times', 'over_paisa', 'commission_from', 'commission_bp', 'absence_by']);
    }

    public function auditType(): string
    {
        return 'pay_structure';
    }
}
