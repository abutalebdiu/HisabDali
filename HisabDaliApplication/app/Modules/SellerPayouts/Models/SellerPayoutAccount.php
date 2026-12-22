<?php

namespace App\Modules\SellerPayouts\Models;

use App\Models\Business;
use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * M18.11 Where a seller wants the money of online orders. The number is
 * encrypted. Written only by PayoutAccounts. Added by hand (batch 16).
 *
 *     waiting ─▶ approved ─▶ replaced (another one was approved)
 *        ├─▶ refused
 *        └─▶ replaced (the seller sent another one)
 */
class SellerPayoutAccount extends Model
{
    use HasUuids;

    public const WAITING = 'waiting';

    public const APPROVED = 'approved';

    public const REFUSED = 'refused';

    public const REPLACED = 'replaced';

    public const KINDS = ['bank', 'bkash', 'nagad', 'rocket'];

    protected $table = 'seller_payout_accounts';

    protected $guarded = ['*'];

    protected $hidden = ['number'];

    protected $attributes = ['state' => self::WAITING];

    protected function casts(): array
    {
        return ['number' => 'encrypted', 'usable_from' => 'datetime', 'decided_at' => 'datetime'];
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    /** May money go there now? */
    public function isUsable(): bool
    {
        return $this->state === self::APPROVED && $this->usable_from !== null && ! $this->usable_from->isFuture();
    }

    public function kindLabel(?string $locale = null): string
    {
        return (string) __('seller_payout.kinds.'.$this->kind, [], $locale);
    }

    /** "বিকাশ ••••5678". */
    public function short(): string
    {
        return ($this->kind === 'bank' ? $this->bank_name : $this->kindLabel()).' ••••'.$this->last4;
    }

    public function stateLabel(): string
    {
        return (string) __('seller_payout.account_states.'.$this->state);
    }

    public function auditType(): string
    {
        return 'seller_payout_account';
    }

    public function auditLabel(): string
    {
        return $this->short();
    }
}
