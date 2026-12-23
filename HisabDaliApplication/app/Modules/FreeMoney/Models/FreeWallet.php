<?php

namespace App\Modules\FreeMoney\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** M47.03 A marketplace, an online wallet or a bank abroad that holds money of the business, in one currency. No key and nothing to sign in with is kept. Written only by Support\Wallets. Added by hand (batch 29). */
class FreeWallet extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const MARKETPLACE = 'marketplace';

    public const KINDS = ['marketplace', 'payment', 'bank_abroad'];

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['active' => 'boolean', 'usual_fee_bp' => 'integer'];
    }

    public function moves(): HasMany
    {
        return $this->hasMany(FreeWalletMove::class, 'wallet_id')->withoutGlobalScope('business');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function kindLabel(?string $locale = null): string
    {
        return (string) __('free_money.kinds.'.$this->kind, [], $locale);
    }

    /** "Upwork (USD)": two wallets may share a name when their money differs. */
    public function label(): string
    {
        return $this->name.' ('.$this->currency.')';
    }

    /** "10" or "12.5"; null while the person typed none. */
    public function usualFee(): ?string
    {
        return $this->usual_fee_bp === null ? null : rtrim(rtrim(sprintf('%d.%02d', intdiv($this->usual_fee_bp, 100), $this->usual_fee_bp % 100), '0'), '.');
    }

    public function auditType(): string
    {
        return 'free_wallet';
    }

    public function auditLabel(): string
    {
        return $this->label();
    }
}
