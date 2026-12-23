<?php

namespace App\Modules\TravelReminders\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\User;
use App\Modules\Parties\Models\Party;
use App\Modules\TravelBookings\Models\TravelBooking;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M44.06 One customer told one thing about one booking, by SMS or by a person, or "no need". The words and the number of an SMS are in sms_messages. Written only by Told and TellSms. Added by hand (batch 28). */
class TravelMessage extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    /** The group leaves in a few days. */
    public const DEPARTURE = 'departure';

    /** Papers are still to be brought. */
    public const PAPERS = 'papers';

    /** An instalment is due in a few days. */
    public const DUE = 'due';

    public const KINDS = [self::DEPARTURE, self::PAPERS, self::DUE];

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
        return ['about' => 'date:Y-m-d', 'day' => 'date:Y-m-d'];
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(TravelBooking::class, 'booking_id')->withoutGlobalScope('business');
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class)->withoutGlobalScope('business');
    }

    public function by(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
