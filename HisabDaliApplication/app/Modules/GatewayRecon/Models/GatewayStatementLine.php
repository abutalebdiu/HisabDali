<?php

namespace App\Modules\GatewayRecon\Models;

use App\Modules\OnlinePayments\Models\OnlinePayment;
use App\Modules\OnlinePayments\Models\PaymentRefund;
use App\Modules\SafeDeals\Models\SafeDealPayout;
use App\Modules\SellerPayouts\Models\SellerPayout;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M18.06 One line of a payment company's statement. Added by hand (batch 16). */
class GatewayStatementLine extends Model
{
    use HasUuids;

    public const OK = 'ok';

    /** Those that need a person. */
    public const PROBLEMS = ['amount', 'state', 'twice', 'unknown'];

    protected $table = 'gateway_statement_lines';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['happened_on' => 'date:Y-m-d', 'amount_paisa' => 'integer', 'fee_paisa' => 'integer', 'ours_paisa' => 'integer', 'row_no' => 'integer'];
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(OnlinePayment::class, 'online_payment_id');
    }

    public function refund(): BelongsTo
    {
        return $this->belongsTo(PaymentRefund::class, 'payment_refund_id');
    }

    public function payout(): BelongsTo
    {
        return $this->belongsTo(SellerPayout::class, 'seller_payout_id');
    }

    /** M80.18 (batch 48). */
    public function dealPayout(): BelongsTo
    {
        return $this->belongsTo(SafeDealPayout::class, 'safe_deal_payout_id');
    }

    /** Ours and right, or somebody looked at it and wrote why. */
    public function isSettled(): bool
    {
        return $this->result === self::OK || filled($this->note);
    }
}
