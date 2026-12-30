<?php

namespace App\Modules\FishSales\Support;

use App\Modules\LivestockBooks\Models\LivestockTrade;

/** M85.04 The sale of one cycle is taken back from another page (its voucher, the sales of animals and fish): the whole slip goes with it (LivestockBooksSettings 'followers'). Added by hand (batch 47). */
final class SaleFollower
{
    public static function released(LivestockTrade $trade, string $reason, ?string $userId): void
    {
        Slips::follow($trade, $reason, $userId);
    }
}
