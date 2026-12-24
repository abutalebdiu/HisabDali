<?php

namespace App\Modules\FlatNotices\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** M50.05 One SMS to one person of a building: a notice, a word about dues, or the account of a month. Written by Support\BuildingSms only. Added by hand (batch 31). */
class FlatMessage extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const NOTICE = 'notice';

    public const DUES = 'dues';

    public const ACCOUNT = 'account';

    public const SENDING = 'sending';

    public const SENT = 'sent';

    public const FAILED = 'failed';

    protected $table = 'flat_messages';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['day' => 'date:Y-m-d', 'monthly' => 'boolean'];
    }
}
