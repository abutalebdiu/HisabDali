<?php

namespace App\Modules\Meetings\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** M49.06 The call to a meeting by SMS; one to a person for a day and hour. Written by Support\CallSms only. Added by hand (batch 31). */
class MeetingMessage extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const SENDING = 'sending';

    public const SENT = 'sent';

    public const FAILED = 'failed';

    protected $table = 'meeting_messages';

    protected $fillable = [];
}
