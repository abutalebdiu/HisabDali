<?php

namespace App\Modules\LaundryClaims\Support;

use App\Modules\LaundryClaims\Models\LaundryClaim;

/** M43.05 The charge for washing that is let off before the bill is made: Bills takes it off the line. Reads only. Added by hand (batch 27). */
final class LetOffs
{
    /** @param list<string> $orderIds @return array<string, int> paisa by line of the order */
    public static function beforeBill(array $orderIds): array
    {
        return LaundryClaim::query()->withoutGlobalScope('business')->whereIn('order_id', $orderIds)->where('letoff_how', LaundryClaim::BEFORE_BILL)->whereIn('state', [LaundryClaim::AGREED, LaundryClaim::SETTLED])
            ->groupBy('line_id')->selectRaw('line_id, sum(letoff_paisa) as paisa')->toBase()->pluck('paisa', 'line_id')->map(fn ($p) => (int) $p)->all();
    }
}
