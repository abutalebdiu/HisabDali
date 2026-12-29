<?php

namespace App\Modules\BakeOrders\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** M67.03 One press of "handed over", "money" or "called off" and the paper it made. Added by hand (batch 40). */
class BakeOrderMove extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const HAND = 'hand';

    public const MONEY = 'money';

    public const OFF = 'off';

    protected $table = 'bake_order_moves';

    protected $guarded = ['*'];
}
