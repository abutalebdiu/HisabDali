<?php

namespace App\Modules\FreeMoney\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\Operation;
use App\Models\Voucher;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M47.03 One movement of a wallet: minor units of its own money and paisa as booked on 1190, both plus (came) or both minus (left). Counts until its voucher is taken back. Written only by Support\Wallets. Added by hand (batch 29). */
class FreeWalletMove extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const KINDS = ['opening', 'receipt', 'refund', 'withdraw', 'transfer', 'fee', 'bought', 'correction'];

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['on_day' => 'date:Y-m-d', 'minor' => 'integer', 'paisa' => 'integer', 'undone_at' => 'datetime'];
    }

    public function wallet(): BelongsTo
    {
        return $this->belongsTo(FreeWallet::class, 'wallet_id')->withoutGlobalScope('business');
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class)->withoutGlobalScope('business');
    }

    /** The operation of the project. */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Operation::class, 'project_id')->withoutGlobalScope('business');
    }

    public function scopeStanding(Builder $query): Builder
    {
        return $query->whereNull($this->qualifyColumn('undone_at'));
    }

    public function kindLabel(?string $locale = null): string
    {
        return (string) __('free_money.moves.'.$this->kind, [], $locale);
    }
}
