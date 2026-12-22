<?php

namespace App\Modules\Complaints\Support;

use App\Modules\Complaints\Models\Complaint;
use App\Modules\ShopOrders\Support\OrderAccess;
use Illuminate\Support\Facades\Auth;

/** M20.01 Whose complaint it is: the account that made it, or for a visitor the browser the order was placed in. Added by hand (batch 15). */
final class ComplaintAccess
{
    public static function may(Complaint $complaint): bool
    {
        if ($complaint->user_id !== null) {
            return (string) Auth::guard('web')->id() === (string) $complaint->user_id;
        }

        $order = $complaint->order?->shopOrder;

        return $order !== null && OrderAccess::may($order);
    }

    /** The visitor's own complaint, or 404: a stranger's and one that is not there look the same. */
    public static function find(string $number): Complaint
    {
        $complaint = Complaint::query()->where('number', $number)->with(['order.shopOrder', 'business'])->first();
        abort_if($complaint === null || ! self::may($complaint), 404);

        return $complaint;
    }
}
