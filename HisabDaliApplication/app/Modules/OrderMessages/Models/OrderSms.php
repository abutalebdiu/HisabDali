<?php

namespace App\Modules\OrderMessages\Models;

use App\Models\Business;
use App\Modules\OrderMessages\Support\OrderEvents;
use App\Modules\SellerOrders\Models\SellerOrder;
use App\Modules\Sms\Models\SmsMessage;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M22.04 One SMS to a buyer about an order; made and moved only by OrderSmsSender. Added by hand (batch 15). */
class OrderSms extends Model
{
    use HasUuids;

    public const QUEUED = 'queued';

    public const SENDING = 'sending';

    public const SENT = 'sent';

    public const FAILED = 'failed';

    /** Not sent on purpose; reason says why. */
    public const SKIPPED = 'skipped';

    /** HisabDali pays. */
    public const PLATFORM = 'platform';

    /** The seller pays, from their own bought SMS. */
    public const SELLER = 'seller';

    protected $table = 'order_sms';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['segments' => 'integer', 'scheduled_for' => 'datetime', 'sent_at' => 'datetime'];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(SellerOrder::class, 'seller_order_id')->withoutGlobalScope('business');
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function message(): BelongsTo
    {
        return $this->belongsTo(SmsMessage::class, 'sms_message_id')->withoutGlobalScope('business');
    }

    public function eventLabel(): string
    {
        return OrderEvents::label(OrderEvents::BUYER, $this->event);
    }

    /** "পাঠানো হয়নি: SMS ব্যালেন্স নেই". */
    public function statusText(): string
    {
        $text = (string) __('order_messages.status.'.$this->status);
        $why = $this->reason === null ? null : 'order_messages.reasons.'.$this->reason;

        return $why === null ? $text : $text.': '.(__($why) === $why ? __('order_messages.reasons.other') : __($why));
    }
}
