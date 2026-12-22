<?php

namespace App\Modules\StaffMoney\Models;

use App\Models\Account;
use App\Models\Concerns\BelongsToBusiness;
use App\Models\User;
use App\Modules\Hr\Models\Employee;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** M79.09 Money paid to one employee of what he is owed: Dr 2020 / Cr the account. Never changed; undone with a reason. Written only by StaffPayments. Added by hand (batch 19). */
class StaffPayment extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const DONE = 'done';

    public const UNDONE = 'undone';

    protected $table = 'staff_payments';

    protected $guarded = ['*'];

    protected $attributes = ['state' => self::DONE];

    protected function casts(): array
    {
        return ['amount_paisa' => 'integer', 'paid_on' => 'date:Y-m-d', 'undone_at' => 'datetime'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class)->withoutGlobalScope('business');
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class)->withoutGlobalScope('business');
    }

    public function runs(): HasMany
    {
        return $this->hasMany(StaffPaymentRun::class)->withoutGlobalScope('business')->orderBy('created_at')->orderBy('id');
    }

    public function writer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function undoer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'undone_by');
    }

    public function isDone(): bool
    {
        return $this->state === self::DONE;
    }

    public function auditType(): string
    {
        return 'staff_payment';
    }

    public function auditLabel(): string
    {
        return (string) $this->number;
    }
}
