<?php

namespace App\Modules\FreeMoney\Models;

use App\Models\Account;
use App\Models\Concerns\BelongsToBusiness;
use App\Models\User;
use App\Models\Voucher;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M47.03 Money that left a wallet: to an account of the business or to another wallet; on the way (no voucher yet), arrived, or cancelled. Written only by Support\Withdrawals. Added by hand (batch 29). */
class FreeWithdrawal extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const WAY = 'way';

    public const ARRIVED = 'arrived';

    public const CANCELLED = 'cancelled';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['left_on' => 'date:Y-m-d', 'came_on' => 'date:Y-m-d', 'paper_on' => 'date:Y-m-d', 'minor' => 'integer', 'fee_minor' => 'integer', 'got_paisa' => 'integer', 'fee_paisa' => 'integer', 'tax_paisa' => 'integer', 'booked_paisa' => 'integer'];
    }

    public function wallet(): BelongsTo
    {
        return $this->belongsTo(FreeWallet::class, 'wallet_id')->withoutGlobalScope('business');
    }

    public function toWallet(): BelongsTo
    {
        return $this->belongsTo(FreeWallet::class, 'to_wallet_id')->withoutGlobalScope('business');
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class)->withoutGlobalScope('business');
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class)->withoutGlobalScope('business');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function toLabel(): string
    {
        return (string) ($this->to_wallet_id !== null ? $this->toWallet?->label() : $this->account?->label());
    }

    /** What of it was sent on after the fee in the wallet's own money. */
    public function sentMinor(): int
    {
        return $this->minor - $this->fee_minor;
    }

    public function auditType(): string
    {
        return 'free_withdrawal';
    }

    public function auditLabel(): string
    {
        return (string) $this->wallet?->label();
    }
}
