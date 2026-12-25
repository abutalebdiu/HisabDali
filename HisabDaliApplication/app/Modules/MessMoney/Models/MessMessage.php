<?php

namespace App\Modules\MessMoney\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** M54.06 The account of one month sent to one member by SMS, once. Written by Support\AccountSms only. Added by hand (batch 33). */
class MessMessage extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const SENDING = 'sending';

    public const SENT = 'sent';

    public const FAILED = 'failed';

    protected $table = 'mess_messages';

    protected $guarded = ['*'];
}
