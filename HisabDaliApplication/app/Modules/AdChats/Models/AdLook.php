<?php

namespace App\Modules\AdChats\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** M80.05 Who asked for the number of an ad, and when. The poster hears only how many. Written only by AdContacts. Added by hand (batch 20). */
class AdLook extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    public const NUMBER = 'number';

    public const WHATSAPP = 'whatsapp';

    protected $table = 'ad_looks';

    protected $guarded = ['*'];
}
