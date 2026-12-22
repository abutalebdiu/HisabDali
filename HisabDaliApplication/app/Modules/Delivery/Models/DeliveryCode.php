<?php

namespace App\Modules\Delivery\Models;

use App\Models\Business;
use App\Models\Concerns\BelongsToBusiness;
use App\Models\User;
use App\Modules\SellerOrders\Models\SellerOrder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M19.02, M19.03 The code only the buyer sees, and how the order was finished. Written by DoorCodes alone. Added by hand (batch 14). */
class DeliveryCode extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const CODE = 'code';

    public const WHY = 'why';

    public const NONE = 'none';

    protected $table = 'delivery_codes';

    protected $guarded = ['*'];

    protected $hidden = ['code'];

    protected function casts(): array
    {
        return ['code' => 'encrypted', 'wrong_tries' => 'integer', 'made_at' => 'datetime', 'proved_at' => 'datetime'];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(SellerOrder::class, 'seller_order_id')->withoutGlobalScope('business');
    }

    public function shop(): BelongsTo
    {
        return $this->belongsTo(Business::class, 'business_id');
    }

    public function prover(): BelongsTo
    {
        return $this->belongsTo(User::class, 'proved_by');
    }
}
