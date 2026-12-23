<?php

namespace App\Modules\OnlinePayments\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Modules\SellerOrders\Models\SellerOrder;
use App\Modules\SellerPayouts\Models\SellerPayout;
use App\Modules\ServiceBills\Models\ServiceBill;
use App\Modules\ServiceBills\Purposes\ServiceBillPurpose;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M18.04 The money of one seller's part at the payment provider, or of one bill of a service (M81.09, batch 23): exactly one of the two; written only by Holds. Added by hand (batch 15). */
class PaymentHold extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const HELD = 'held';

    public const RELEASED = 'released';

    /** Nothing is left for the seller: all of it goes back to the buyer. */
    public const CLOSED = 'closed';

    protected $table = 'payment_holds';

    protected $guarded = ['*'];

    protected $attributes = ['state' => self::HELD, 'refund_paisa' => 0, 'fee_paisa' => 0, 'withheld_paisa' => 0, 'offset_paisa' => 0, 'released_paisa' => 0];

    protected function casts(): array
    {
        return [
            'amount_paisa' => 'integer', 'refund_paisa' => 'integer', 'fee_paisa' => 'integer', 'withheld_paisa' => 'integer', 'offset_paisa' => 'integer', 'released_paisa' => 'integer',
            'release_from' => 'datetime', 'released_at' => 'datetime', 'sent_on' => 'date:Y-m-d',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(SellerOrder::class, 'seller_order_id')->withoutGlobalScope('business');
    }

    /** The bill of a service (M81.09); none for an order. */
    public function bill(): BelongsTo
    {
        return $this->belongsTo(ServiceBill::class, 'service_bill_id');
    }

    /** The number of the order, or of the bill. */
    public function number(): string
    {
        return (string) ($this->order?->number ?? $this->bill?->number);
    }

    /** Where an admin sees what was paid, or null. */
    public function adminUrl(): ?string
    {
        return $this->order !== null ? route('admin.shop_orders.show', $this->order->number) : ServiceBillPurpose::bookingUrl($this->bill?->booking?->number);
    }

    /** The seller's own page of it, or null. */
    public function panelUrl(): ?string
    {
        return match (true) {
            $this->order !== null => route('panel.seller_orders.show', $this->seller_order_id),
            $this->bill?->booking !== null => route('panel.service_bookings.show', $this->bill->booking->number),
            default => null,
        };
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(OnlinePayment::class, 'online_payment_id');
    }

    /** What is still there for the seller, before commission. */
    public function left(): int
    {
        return $this->amount_paisa - $this->refund_paisa;
    }

    /** What the seller did not get of it once it was sent: commission, the gateway's fee, other dues. */
    public function kept(): int
    {
        return $this->withheld_paisa + $this->fee_paisa + $this->offset_paisa;
    }

    public function payout(): BelongsTo
    {
        return $this->belongsTo(SellerPayout::class, 'payout_id');
    }

    public function auditType(): string
    {
        return 'payment_hold';
    }

    public function auditLabel(): string
    {
        return $this->number();
    }
}
