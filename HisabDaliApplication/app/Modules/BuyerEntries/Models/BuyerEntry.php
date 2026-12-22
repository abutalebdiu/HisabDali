<?php

namespace App\Modules\BuyerEntries\Models;

use App\Models\Business;
use App\Models\User;
use App\Models\Voucher;
use App\Modules\SellerOrders\Models\SellerOrder;
use App\Support\Casts\JsonObject;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M17.06 Where a buyer's part of an order is written in their own books. Written only by App\Modules\BuyerEntries\Support\BuyerEntries. Added by hand (batch 13). */
class BuyerEntry extends Model
{
    use HasUuids;

    public const PURCHASE = 'purchase';

    public const EXPENSE = 'expense';

    public const KINDS = [self::PURCHASE, self::EXPENSE];

    public const WANTED = 'wanted';

    public const WRITTEN = 'written';

    public const FAILED = 'failed';

    /** Everything went back, or came back before it was written. */
    public const REVERSED = 'reversed';

    protected $table = 'buyer_entries';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['line_map' => JsonObject::class, 'written_at' => 'datetime'];
    }

    public function part(): BelongsTo
    {
        return $this->belongsTo(SellerOrder::class, 'seller_order_id')->withoutGlobalScope('business');
    }

    public function buyerBusiness(): BelongsTo
    {
        return $this->belongsTo(Business::class, 'buyer_business_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class)->withoutGlobalScope('business');
    }

    /** The voucher in the panel of the buyer's business. */
    public function voucherUrl(): ?string
    {
        return $this->voucher_id === null ? null : ($this->kind === self::PURCHASE
            ? route('panel.purchases.show', ['purchase' => $this->voucher_id, 'business' => $this->buyer_business_id])
            : route('panel.expenses.show', ['voucher' => $this->voucher_id, 'business' => $this->buyer_business_id]));
    }
}
