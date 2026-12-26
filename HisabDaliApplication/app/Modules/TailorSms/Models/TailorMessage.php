<?php

namespace App\Modules\TailorSms\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\User;
use App\Modules\Parties\Models\Party;
use App\Modules\Sms\Models\SmsMessage;
use App\Modules\TailorOrders\Models\TailorOrder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M62.03 One customer told about one order, by SMS or by a person, or "no need". The words and the number of an SMS are in sms_messages. Written only by Told and ReadySms. Added by hand (batch 37). */
class TailorMessage extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    /** The clothes are ready. */
    public const READY = 'ready';

    /** Clothes that came back for a fitting are ready again. */
    public const FITTING = 'fitting';

    /** By a person: called, or a message from the own phone. */
    public const TOLD = 'told';

    public const LEFT = 'left';

    public const SENDING = 'sending';

    public const SENT = 'sent';

    /** No SMS went out: the customer stays in the list for a call. */
    public const FAILED = 'failed';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['day' => 'date:Y-m-d'];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(TailorOrder::class, 'order_id')->withoutGlobalScope('business');
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class)->withoutGlobalScope('business');
    }

    public function smsMessage(): BelongsTo
    {
        return $this->belongsTo(SmsMessage::class)->withoutGlobalScope('business');
    }

    public function by(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
