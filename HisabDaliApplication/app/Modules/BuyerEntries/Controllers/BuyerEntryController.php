<?php

namespace App\Modules\BuyerEntries\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\BuyerEntries\Models\BuyerEntry;
use App\Modules\BuyerEntries\Requests\BuyerEntryRequest;
use App\Modules\BuyerEntries\Support\BuyerEntries;
use App\Modules\SellerOrders\Models\SellerOrder;
use App\Modules\ShopOrders\Support\OrderAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

/**
 * M17.06 From the buyer's own order page: write a part that arrived in their
 * books, or try again what failed. Only the signed-in buyer of the order.
 * Added by hand (batch 13).
 */
class BuyerEntryController extends Controller
{
    public function store(BuyerEntryRequest $request, string $number, string $part): RedirectResponse
    {
        $order = $this->mine($request, $number, $part);
        abort_unless($order->isSold(), 404);
        [$business, $kind] = $request->book();

        try {
            $entry = BuyerEntries::writeNow($order, $business, $kind, (string) $request->user()->getKey());
        } catch (InvalidArgumentException) {
            return back()->withErrors(['book' => __('buyer_entries.pick_place')]);
        }

        return $this->told($entry);
    }

    public function retry(Request $request, string $number, string $part): RedirectResponse
    {
        $order = $this->mine($request, $number, $part);
        abort_unless($order->isSold() && BuyerEntries::of($order) !== null, 404);
        BuyerEntries::arrived($order);

        return $this->told(BuyerEntries::of($order));
    }

    private function mine(Request $request, string $number, string $part): SellerOrder
    {
        $order = OrderAccess::part($number, $part);
        abort_unless((string) $order->buyer_user_id === (string) $request->user()->getKey(), 404);

        return $order;
    }

    /** The order page itself shows what went wrong. */
    private function told(?BuyerEntry $entry): RedirectResponse
    {
        return $entry?->state === BuyerEntry::FAILED ? back() : back()->with('status', __('buyer_entries.done'));
    }
}
