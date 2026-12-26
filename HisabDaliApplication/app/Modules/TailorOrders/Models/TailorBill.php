<?php

namespace App\Modules\TailorOrders\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\Voucher;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** M62.03 Pieces handed over and billed at once, or the charge for work on an order that was called off. The money is the sale (voucher). Written by App\Modules\TailorOrders\Support\OrderMoney. Added by hand (batch 37). */
class TailorBill extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const DELIVERY = 'delivery';

    public const WORK = 'work';

    public const OPEN = 'open';

    public const REVERSED = 'reversed';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['billed_on' => 'date:Y-m-d', 'pieces' => 'integer', 'sewing_paisa' => 'integer', 'urgent_paisa' => 'integer', 'discount_paisa' => 'integer', 'reversed_at' => 'immutable_datetime'];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(TailorOrder::class, 'order_id')->withoutGlobalScope('business');
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class)->withoutGlobalScope('business');
    }

    public function given(): HasMany
    {
        return $this->hasMany(TailorPiece::class, 'bill_id')->withoutGlobalScope('business')->orderBy('no');
    }

    public function stands(): bool
    {
        return $this->state === self::OPEN;
    }
}
