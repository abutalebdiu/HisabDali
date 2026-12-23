<?php

namespace App\Modules\SalonReminders\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\User;
use App\Modules\Appointments\Models\Appointment;
use App\Modules\Parties\Models\Party;
use App\Modules\Sms\Models\SmsMessage;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M42.06 One customer told about one thing, by SMS or by a person, or "no need". The words and the number of an SMS are in sms_messages. Written only by Reminders and ReminderSms. Added by hand (batch 26). */
class SalonReminder extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    /** By a person: called, or a message from the own phone. */
    public const TOLD = 'told';

    /** A person says it is not needed. */
    public const LEFT = 'left';

    public const SENDING = 'sending';

    public const SENT = 'sent';

    /** No SMS went out: the customer stays in the list for a call. */
    public const FAILED = 'failed';

    /** The visit got another time after the customer was told the old one. */
    public const MOVED = 'moved';

    /** About a visit that is agreed: not counted in "one message in so many days". */
    public const BOOKING_KINDS = [SalonReminderRule::DAY_BEFORE, SalonReminderRule::HOURS_BEFORE, self::MOVED];

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['day' => 'date:Y-m-d', 'about_at' => 'immutable_datetime'];
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class)->withoutGlobalScope('business');
    }

    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class)->withoutGlobalScope('business');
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
