<?php

namespace App\Modules\Coupons\Models;

use App\Modules\SellerOrders\Models\SellerOrder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M21.01 One seller's order that used a coupon; written only by CouponUses. Added by hand (batch 18). */
class CouponUse extends Model
{
    use HasUuids;

    /** The order is under way. */
    public const KEPT = 'kept';

    /** The buyer has the goods. */
    public const GIVEN = 'given';

    /** The order was called off or came back: the use is free again. */
    public const BACK = 'back';

    public const SELLER = 'seller';

    public const PLATFORM = 'platform';

    protected $table = 'coupon_uses';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['off_paisa' => 'integer', 'given_paisa' => 'integer', 'back_paisa' => 'integer'];
    }

    public function coupon(): BelongsTo
    {
        return $this->belongsTo(Coupon::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(SellerOrder::class, 'seller_order_id')->withoutGlobalScope('business');
    }
}
