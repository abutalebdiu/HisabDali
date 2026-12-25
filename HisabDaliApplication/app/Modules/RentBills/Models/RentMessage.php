<?php

namespace App\Modules\RentBills\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** M55.03 A receipt or a reminder sent to a tenant by SMS. No sum and no word stands here. Written by Support\RentSms only. Added by hand (batch 34). */
class RentMessage extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const RECEIPT = 'receipt';

    public const REMINDER = 'reminder';

    public const SENDING = 'sending';

    public const SENT = 'sent';

    public const FAILED = 'failed';

    protected $table = 'rent_messages';

    protected $guarded = ['*'];
}
