<?php

namespace App\Modules\Disputes\Support;

use App\Modules\Disputes\Models\Dispute;
use App\Modules\ShopOrders\Support\OrderAccess;
use Illuminate\Support\Facades\Auth;

/** M20.02 Whose dispute it is on the buyer's side: the account of the order, or for a visitor the browser it was placed in. Added by hand (batch 16). */
final class DisputeAccess
{
    public static function may(Dispute $dispute): bool
    {
        if ($dispute->user_id !== null) {
            return (string) Auth::guard('web')->id() === (string) $dispute->user_id;
        }

        $order = $dispute->order?->shopOrder;

        return $order !== null && OrderAccess::may($order);
    }

    /** The visitor's own dispute, or 404: a stranger's and one that is not there look the same. */
    public static function find(string $number): Dispute
    {
        $dispute = Dispute::query()->where('number', $number)->with(['order.shopOrder', 'order.lines.unit', 'business', 'orderReturn.lines.line'])->first();
        abort_if($dispute === null || ! self::may($dispute), 404);

        return $dispute;
    }
}
