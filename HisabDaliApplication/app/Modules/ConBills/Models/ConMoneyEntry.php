<?php

namespace App\Modules\ConBills\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\User;
use App\Models\Voucher;
use App\Modules\ConProjects\Models\ConProject;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** M45.05 One step of money with its voucher: a client pays or gives an advance, retention or security comes back or does not, VAT or tax taken off is settled. Counts while the voucher stands. Written only by Support\ClientMoney, Securities and Deductions. Added by hand (batch 28). */
class ConMoneyEntry extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    /** What the client pays or gives back: vouchers con_receipt. */
    public const RECEIPTS = ['bill', 'advance', 'retention', 'security'];

    /** An advance the client gets back, not all worked off: the money goes out, also a con_receipt (batch 29). */
    public const ADVANCE_BACK = 'advance_back';

    /** Written off or used: vouchers con_settle. */
    public const SETTLES = ['retention_lost', 'security_lost', 'vat_settled', 'tax_settled'];

    protected $table = 'con_money_entries';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['day' => 'date:Y-m-d', 'amount_paisa' => 'integer', 'cash_paisa' => 'integer', 'retention_paisa' => 'integer', 'other_paisa' => 'integer'];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(ConProject::class, 'project_id')->withoutGlobalScope('business');
    }

    public function security(): BelongsTo
    {
        return $this->belongsTo(ConSecurity::class, 'security_id')->withoutGlobalScope('business');
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class)->withoutGlobalScope('business');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(ConBillPayment::class, 'entry_id')->withoutGlobalScope('business');
    }

    public function deductions(): HasMany
    {
        return $this->hasMany(ConDeduction::class, 'entry_id')->withoutGlobalScope('business')->orderByDesc('kind');
    }

    /** Only entries whose voucher was not taken back. */
    public function scopeStanding(Builder $query): Builder
    {
        return $query->whereExists(fn ($q) => $q->selectRaw('1')->from('vouchers')->whereColumn('vouchers.id', 'con_money_entries.voucher_id')->where('vouchers.status', Voucher::POSTED));
    }

    public function stands(): bool
    {
        return (bool) $this->voucher?->isPosted();
    }

    /** Is there a paper for the client: money that came from him, or went back to him? */
    public function hasReceipt(): bool
    {
        return $this->project_id !== null && in_array($this->kind, [...self::RECEIPTS, self::ADVANCE_BACK], true);
    }

    public function kindLabel(?string $locale = null): string
    {
        return (string) __('con_bills.kinds.'.$this->kind, [], $locale);
    }

    public function auditType(): string
    {
        return 'con_money_entry';
    }

    public function auditLabel(): string
    {
        return $this->kindLabel('bn');
    }
}
