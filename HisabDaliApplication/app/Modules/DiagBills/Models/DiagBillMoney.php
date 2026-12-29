<?php

namespace App\Modules\DiagBills\Models;

use App\Models\Account;
use App\Models\Concerns\BelongsToBusiness;
use App\Models\User;
use App\Models\Voucher;
use App\Modules\ChamberPatients\Support\ChamberSettings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M77.02 Money of a bill: taken or given back, each with its voucher. Written by Support\Bills only. Added by hand (batch 45). */
class DiagBillMoney extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const IN = 'in';

    public const BACK = 'back';

    protected $table = 'diag_bill_money';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['number' => 'integer', 'day' => 'date:Y-m-d', 'amount_paisa' => 'integer', 'undone_at' => 'datetime'];
    }

    public function bill(): BelongsTo
    {
        return $this->belongsTo(DiagBill::class, 'bill_id')->withoutGlobalScope('business');
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class)->withoutGlobalScope('business');
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class)->withoutGlobalScope('business');
    }

    public function writer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function scopeStanding(Builder $query): Builder
    {
        return $query->whereNull('diag_bill_money.undone_at');
    }

    public function stands(): bool
    {
        return $this->undone_at === null;
    }

    /** + for money taken, - for money given back. */
    public function signed(): int
    {
        return $this->kind === self::IN ? $this->amount_paisa : -$this->amount_paisa;
    }

    /** "রসিদ ১২". */
    public function receiptLabel(?string $locale = null): string
    {
        return (string) __('diag_bills.receipt_no', ['n' => ChamberSettings::num($this->number, $locale)], $locale);
    }

    public function auditType(): string
    {
        return 'diag_bill_money';
    }

    public function auditLabel(): string
    {
        return $this->receiptLabel('bn');
    }
}
