<?php

namespace App\Modules\BuyerEntries\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** M17.06 The buyer's own product a seller's product became. Read and written by App\Modules\BuyerEntries\Support\BuyerItems only. Added by hand (batch 13). */
class BuyerItemLink extends Model
{
    use HasUuids;

    protected $table = 'buyer_item_links';

    protected $guarded = ['*'];
}
