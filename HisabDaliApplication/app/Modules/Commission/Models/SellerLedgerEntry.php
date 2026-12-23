<?php

namespace App\Modules\Commission\Models;

use App\Models\User;
use App\Modules\OrderReturns\Models\OrderReturn;
use App\Modules\SellerOrders\Models\SellerOrder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * M18.05 One line of a seller's account with HisabDali: plus = owes more,
 * minus = owes less. Added only by SellerLedger, never changed or deleted
 * (the database refuses it as well). Added by hand (batch 14).
 */
class SellerLedgerEntry extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    public const COMMISSION = 'commission';

    public const VAT = 'vat';

    public const TAX = 'tax';

    public const COMMISSION_BACK = 'commission_back';

    public const VAT_BACK = 'vat_back';

    public const TAX_BACK = 'tax_back';

    public const PAYMENT = 'payment';

    public const ADJUSTMENT = 'adjustment';

    /** Kept out of money the buyer paid online (M18.04, batch 15); like a payment. */
    public const WITHHELD = 'withheld';

    /** Other dues kept out of a payout (M18.11, batch 16); like a payment. */
    public const OFFSET = 'offset';

    /** What HisabDali's own coupon took off an order (M21.01, batch 18): HisabDali owes it to the seller; back when the goods come back. */
    public const COUPON = 'coupon';

    public const COUPON_BACK = 'coupon_back';

    /** M81.09, M81.14 (batch 23), of a provider of services: the buyer's fee the provider took for HisabDali, the fee for each job, and the fee of a month. */
    public const SERVICE_FEE = 'service_fee';

    public const JOB_FEE = 'job_fee';

    public const MONTHLY_FEE = 'monthly_fee';

    /** Fees of services: a part of the monthly invoice, on a line of their own. */
    public const FEES = [self::SERVICE_FEE, self::JOB_FEE, self::MONTHLY_FEE];

    /** Money that came to HisabDali, and coupons it pays: never a part of a commission invoice. */
    public const PAYMENTS = [self::PAYMENT, self::WITHHELD, self::OFFSET, self::COUPON, self::COUPON_BACK];

    protected $table = 'seller_ledger_entries';

    protected $guarded = ['*'];

    protected static function booted(): void
    {
        $no = fn () => throw new \LogicException('A seller ledger entry is final; add an adjustment instead.');
        static::updating($no);
        static::deleting($no);
    }

    protected function casts(): array
    {
        return ['entry_no' => 'integer', 'entry_on' => 'date:Y-m-d', 'amount_paisa' => 'integer', 'balance_after_paisa' => 'integer', 'base_paisa' => 'integer', 'rate_bp' => 'integer'];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(SellerOrder::class, 'seller_order_id')->withoutGlobalScope('business');
    }

    public function orderReturn(): BelongsTo
    {
        return $this->belongsTo(OrderReturn::class, 'order_return_id')->withoutGlobalScope('business');
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(SellerPayment::class, 'seller_payment_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function kindLabel(): string
    {
        return (string) __('seller_dues.kinds.'.$this->kind);
    }

    /** What it is about: the order, the return, the transaction or the admin's reason. */
    public function about(): string
    {
        return implode(' · ', array_filter([$this->order?->number, $this->orderReturn?->number, $this->payment?->txn_id, $this->note]));
    }
}
