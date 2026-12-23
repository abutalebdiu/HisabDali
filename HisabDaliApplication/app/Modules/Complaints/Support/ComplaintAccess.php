<?php

namespace App\Modules\Complaints\Support;

use App\Modules\Complaints\Models\Complaint;
use App\Modules\ShopOrders\Support\OrderAccess;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\Fields\CustomFields;
use Illuminate\Database\Eloquent\Builder;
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
        $complaint = Complaint::query()->where('number', $number)->with(['order.shopOrder', 'business', 'booking'])->first();
        abort_if($complaint === null || ! self::may($complaint), 404);

        return $complaint;
    }

    /** What a panel page of complaints is about => [module, may read, may answer] (batch 23). */
    public const PANEL = [
        'order' => ['M15', 'commerce.seller.order.view', 'commerce.seller.order.update'],
        'service' => ['M81', 'commerce.service.booking.view', 'commerce.service.booking.answer'],
    ];

    /** Which complaints of the open business this member may read, or answer: about orders, about services, or both. @return list<string> */
    public static function panel(bool $answer = false): array
    {
        $business = CurrentBusiness::get();
        $on = $business === null ? [] : CustomFields::modulesOn($business);

        return array_keys(array_filter(self::PANEL, fn (array $way) => in_array($way[0], $on, true) && Access::allows($way[$answer ? 2 : 1])));
    }

    /** The complaints of the open business that this member may read (or answer). @return Builder<Complaint> */
    public static function ofPanel(bool $answer = false): Builder
    {
        $ways = self::panel($answer);
        $query = Complaint::query()->ofSeller(CurrentBusiness::get());

        return match (count($ways)) {
            0 => $query->whereRaw('1 = 0'),
            1 => $query->about($ways[0]),
            default => $query,
        };
    }
}
