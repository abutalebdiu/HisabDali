<?php

namespace App\Modules\MilkBills\Support;

use App\Modules\LivestockBooks\Models\LivestockTrade;

/** M58.05 The sale of a bill is taken back, from whatever page: its milk is on no bill again (LivestockBooksSettings 'followers'). Added by hand (batch 36). */
final class BillFollower
{
    public static function released(LivestockTrade $trade, string $reason, ?string $userId): void
    {
        MilkBills::free($trade, $reason, $userId);
    }
}
