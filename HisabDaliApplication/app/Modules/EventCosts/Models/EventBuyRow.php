<?php

namespace App\Modules\EventCosts\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** M68.04 One thing to buy before an event, in words, without a sum. Written only by Support\BuyList. Added by hand (batch 40). */
class EventBuyRow extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['bought_at' => 'datetime'];
    }
}
