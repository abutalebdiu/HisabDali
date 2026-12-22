<?php

namespace App\Modules\OrderMessages\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** M22.04 A message a buyer does not want; written only by BuyerChoices. Added by hand (batch 15). */
class OrderMessageStop extends Model
{
    use HasUuids;

    /** Every SMS that is not a must, for a visitor's one order. */
    public const ALL = 'all';

    protected $table = 'order_message_stops';

    protected $guarded = ['*'];
}
