<?php

namespace App\Modules\BuyerAdvances\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\Voucher;
use App\Modules\LivestockBooks\Models\LivestockTrade;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M59.04 Money of a booking: taken, given back or kept (its voucher), or used by a sale (its trade). A voucher or sale that was taken back does not count. Written only by Support\Advances. Added by hand (batch 36). */
class BuyerAdvanceMove extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'buyer_advance_moves';

    protected $guarded = ['*'];

    protected $hidden = ['form_key'];

    protected function casts(): array
    {
        return ['used_paisa' => 'integer'];
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class)->withoutGlobalScope('business');
    }

    public function trade(): BelongsTo
    {
        return $this->belongsTo(LivestockTrade::class, 'livestock_trade_id')->withoutGlobalScope('business');
    }

    public function advance(): BelongsTo
    {
        return $this->belongsTo(BuyerAdvance::class, 'buyer_advance_id')->withoutGlobalScope('business');
    }

    public function stands(): bool
    {
        return $this->kind === 'used' ? $this->trade !== null && ! $this->trade->isUndone() : $this->voucher?->status === Voucher::POSTED;
    }

    public function paisa(): int
    {
        return $this->kind === 'used' ? (int) $this->used_paisa : (int) $this->voucher?->total_paisa;
    }
}
