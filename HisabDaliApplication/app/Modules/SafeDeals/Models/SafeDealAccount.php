<?php

namespace App\Modules\SafeDeals\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M80.18 Where a private seller wants the money of safe deals: typed only by the person, with the password; the number is encrypted and only its last digits are shown. Added by hand (batch 48). */
class SafeDealAccount extends Model
{
    use HasUuids;

    public const KINDS = ['bkash', 'nagad', 'rocket', 'bank'];

    protected $table = 'safe_deal_accounts';

    protected $guarded = ['*'];

    protected $hidden = ['number'];

    protected function casts(): array
    {
        return ['number' => 'encrypted', 'usable_from' => 'datetime', 'replaced_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** May money go there now? */
    public function isUsable(): bool
    {
        return $this->replaced_at === null && ! $this->usable_from->isFuture();
    }

    public function kindLabel(?string $locale = null): string
    {
        return (string) __('seller_payout.kinds.'.$this->kind, [], $locale);
    }

    /** "বিকাশ ••••5678". */
    public function short(?string $locale = null): string
    {
        return ($this->kind === 'bank' ? $this->bank_name : $this->kindLabel($locale)).' ••••'.$this->last4;
    }

    public function auditLabel(): string
    {
        return $this->short('bn');
    }
}
