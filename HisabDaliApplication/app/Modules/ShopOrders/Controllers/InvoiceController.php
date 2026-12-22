<?php

namespace App\Modules\ShopOrders\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\SellerOrders\Models\SellerOrder;
use App\Modules\ShopOrders\Support\OrderAccess;
use App\Modules\ShopOrders\Support\OrderInvoice;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * M17.05 The invoice of one seller's part of an order, to print or save as
 * PDF: for the buyer from their order page (only their own order), for the
 * seller from the panel. ?paper=a4|a5|thermal80 picks another paper size.
 * Added by hand (batch 13).
 */
class InvoiceController extends Controller
{
    public function buyer(Request $request, string $number, string $part): View
    {
        return $this->paper($request, OrderAccess::part($number, $part));
    }

    /** The order is looked up in the open business only (BelongsToBusiness). */
    public function seller(Request $request, SellerOrder $sellerOrder): View
    {
        return $this->paper($request, $sellerOrder);
    }

    private function paper(Request $request, SellerOrder $part): View
    {
        abort_unless(OrderInvoice::exists($part), 404);

        return view('shop_orders::invoice', OrderInvoice::for($part, is_string($request->query('paper')) ? $request->query('paper') : null));
    }
}
