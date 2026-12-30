<?php

namespace App\Modules\OnlinePayments\Models;

use App\Modules\SellerOrders\Models\SellerOrder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Lang;

/** M18.04 Money of an online payment that goes back to the buyer: due until an admin wrote down that the provider sent it. Written only by Refunds. Added by hand (batch 15). */
class PaymentRefund extends Model
{
    use HasUuids;

    public const DUE = 'due';

    /** Asked for at the gateway's server, not answered yet (M18.06, batch 16). */
    public const SENT = 'sent';

    public const DONE = 'done';

    /** The buyer does not have it yet. */
    public const OPEN = [self::DUE, self::SENT];

    public const REASONS = ['called_off', 'came_back', 'less', 'returned', 'late', 'double', 'refused', 'dispute'];

    protected $table = 'payment_refunds';

    protected $guarded = ['*'];

    protected $attributes = ['state' => self::DUE];

    protected function casts(): array
    {
        return ['amount_paisa' => 'integer', 'due_by' => 'datetime', 'done_at' => 'datetime', 'sent_on' => 'date:Y-m-d', 'asked_at' => 'datetime', 'checked_at' => 'datetime', 'tries' => 'integer'];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(SellerOrder::class, 'seller_order_id')->withoutGlobalScope('business');
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(OnlinePayment::class, 'online_payment_id');
    }

    /** Why, in words; a bill of a service is no order (M81.09). */
    public function reasonText(): string
    {
        // Nor is a safe deal between two people (M80.18).
        $own = ($this->payment?->purpose === 'safe_deal' ? 'safe_deals.back_reasons.' : 'service_online.reasons.').$this->reason;

        return (string) __(in_array($this->payment?->purpose, ['service_bill', 'safe_deal'], true) && Lang::has($own) ? $own : 'online_payment.reasons.'.$this->reason);
    }

    public function isLate(): bool
    {
        return $this->state !== self::DONE && $this->due_by->isPast();
    }

    public function auditType(): string
    {
        return 'payment_refund';
    }

    public function auditLabel(): string
    {
        return (string) ($this->order?->number ?? $this->payment?->number);
    }
}
