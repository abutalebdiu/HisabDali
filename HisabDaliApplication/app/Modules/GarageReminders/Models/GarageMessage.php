<?php

namespace App\Modules\GarageReminders\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\User;
use App\Modules\Sms\Models\SmsMessage;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M84.05 A customer told that his vehicle is ready or that a service comes, by SMS or by a person. The words and the number of an SMS are in sms_messages. Written only by Support\GarageSms. Added by hand (batch 47). */
class GarageMessage extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const READY = 'ready';

    public const SERVICE = 'service';

    /** By a person: called, or a message from the own phone. */
    public const TOLD = 'told';

    public const SENDING = 'sending';

    public const SENT = 'sent';

    public const FAILED = 'failed';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['day' => 'date:Y-m-d'];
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
