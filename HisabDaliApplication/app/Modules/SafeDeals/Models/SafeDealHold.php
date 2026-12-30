<?php

namespace App\Modules\SafeDeals\Models;

use App\Modules\OnlinePayments\Models\OnlinePayment;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * M80.18 The buyer's money of one safe deal, kept by the licensed payment
 * company: held until it was sent to the seller (released) or all of it went
 * back (closed). The sister of payment_holds, which need a business. Written
 * only by Support\SafeDealMoney. Added by hand (batch 48).
 */
class SafeDealHold extends Model
{
    use HasUuids;

    public const HELD = 'held';

    public const RELEASED = 'released';

    public const CLOSED = 'closed';

    protected $table = 'safe_deal_holds';

    protected $guarded = ['*'];

    protected $attributes = ['state' => self::HELD, 'refund_paisa' => 0, 'fee_paisa' => 0, 'released_paisa' => 0];

    protected function casts(): array
    {
        return ['amount_paisa' => 'integer', 'refund_paisa' => 'integer', 'fee_paisa' => 'integer', 'released_paisa' => 'integer', 'release_from' => 'datetime', 'released_at' => 'datetime', 'sent_on' => 'date:Y-m-d'];
    }

    public function deal(): BelongsTo
    {
        return $this->belongsTo(SafeDeal::class, 'safe_deal_id');
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(OnlinePayment::class, 'online_payment_id');
    }
}
