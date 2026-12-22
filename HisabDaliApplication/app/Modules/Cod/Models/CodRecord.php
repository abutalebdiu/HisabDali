<?php

namespace App\Modules\Cod\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Modules\SellerOrders\Models\SellerOrder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** M18.01 Where the money of one order is; written only by CodRecords. Added by hand (batch 14). */
class CodRecord extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    /** The buyer still has it: the goods are on the way. */
    public const WAITING = 'waiting';

    /** The one who carried the goods has it. */
    public const CARRIED = 'carried';

    /** The buyer has the goods and pays later. */
    public const OWED = 'owed';

    public const RECEIVED = 'received';

    /** The goods came back: there is no money. */
    public const NOTHING = 'nothing';

    /** Not with the seller yet. */
    public const OUT = [self::CARRIED, self::OWED, self::WAITING];

    protected $table = 'cod_records';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['amount_paisa' => 'integer', 'received_paisa' => 'integer', 'since' => 'datetime'];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(SellerOrder::class, 'seller_order_id')->withoutGlobalScope('business');
    }

    public function moves(): HasMany
    {
        return $this->hasMany(CodMove::class)->orderBy('created_at')->orderBy('id');
    }

    /** "সুন্দরবন কুরিয়ার", or the kind of carrier when no name was written. */
    public function holderText(): string
    {
        return $this->holder_name ?: (string) __('seller_order.carriers.'.($this->carrier_kind ?? 'other'));
    }
}
