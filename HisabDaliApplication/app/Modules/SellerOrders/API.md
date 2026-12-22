# Seller's orders and delivery, for the cart, payment and delivery (M15.06, M15.08)

Written by hand in batch 12; the checkout (M17, `App\Modules\ShopOrders`) calls it since batch 13. Payment
(M18) and delivery (M19) are later batches; this is what they call. Nothing else may write `seller_orders`, `seller_order_lines`, `seller_order_steps` or
`seller_delivery_rules`. One order is one seller's part of a checkout: a bag with goods of three sellers makes
three orders.

Money is whole paisa. A wanted quantity is thousandths of the listing row's **selling unit** (5 bags = `5000`).
No business needs to be open: every call takes the seller's `Business`.

## Where goods can go (M15.06)

| Ask | Call |
|---|---|
| Ways to get these goods for this buyer, with the charge | `DeliveryOptions::for($business, $listingOrListings, $district, $upazila, $subtotalPaisa)`: `delivery` and `pickup`, only what works. One listing per line, because the admin may count the charge per product. With no district yet, `delivery` has `needs_place` and no charge |
| Why no delivery | `DeliveryOptions::whyNoDelivery($business, $listings, $district)`: `off, no_place, listing, area, not_served`; words in lang `seller_order.no_delivery.*` |
| The seller's own rules | `DeliveryRules::for($business)` |

The charge is the lower of the admin's (`ShopRules`) and the seller's. `free_by` says who gives a free delivery
(`shop` or `seller`); `full_paisa` is what it would have cost. M19 needs both to settle with the seller.

## Placing (M17)

    $quote = SellerOrders::quote($business, [['variant_id' => $id, 'qty' => 5000]], ['district' => 'dhaka', 'upazila' => 'সাভার']);
    $quote['items_paisa'], $quote['vat_paisa'], $quote['methods']['delivery']['total_paisa'];

    $order = SellerOrders::place($business, [
        'client_key' => $checkoutKey.'-'.$business->id,      // 8 to 80 characters; the same key gives the same order
        'method' => 'delivery',                              // or pickup
        'lines' => [['variant_id' => $id, 'qty' => 5000]],
        'buyer' => ['name' => …, 'mobile' => …, 'district' => …, 'upazila' => …, 'address' => …, 'note' => …, 'user_id' => …],
        'expected_total_paisa' => $shown,                    // refused with total_changed when it is another total now
    ]);

`place()` works everything out again (on sale, price, wholesale step, area, charge), keeps the goods with no time
limit and tells the seller (`order.new`). It throws only `SellerOrderException`: `->reason`, `->field`
(`lines.0`, `method`, `district` …) and `->userMessage()`. `vat_paisa` is above zero only for a seller whose
prices are without VAT; show it before the buyer orders.

- **Several sellers in one checkout:** wrap the calls in one `DB::transaction` when all orders must stand or
  fall together; notices wait for the commit.
- **Prepaid (M18):** add the method to `hisabdali.seller_orders.payment_methods`. Goods of an unpaid order
  should not be kept for ever: that step needs `Reservations::hold` without `confirm` until the money is there.
- **Time limits (M17.07):** `OrderDeadlines::run()` every half hour (routes/console.php, `shop-order-deadlines`).
  The limits are the admin's (`ShopRules`): `answer_hours` marks late and tells the seller, `cancel_hours` calls an
  unanswered order off, `near_days` / `far_days` / `pickup_days` set `deliver_by`. `answer_by` and `deliver_by` are
  written on the order, so a changed rule never touches an order already placed.
- **The buyer calls it off:** the same with `'buyer'`; possible until the goods leave. The seller is told.
- **Real weight at packing (M17.08) is not built.** It changes what the buyer pays, so it needs their yes; then
  `Reservations::resize()` and new figures on the line and the order.

## Steps

    new ─accept─▶ accepted ─pack─▶ packed ─handOver─▶ handed_over      (delivery)
     └─refuse─▶ refused   └─cancel─┴─▶ cancelled   └─pickedUp─▶ picked_up  (pickup, sale written)

    handed_over ─delivered─▶ delivered  (sale, delivery charge and, with an account, the money written)
                └─cameBack─▶ came_back  (goods back in their store, the spoiled part written off)

The money is apart from the state: `payment_state` is `due` or `paid`. `delivered($business, $order, null, …)` writes
the sale on the buyer's name; `paid()` collects it later; `leftToPay()` is what is still due after returns.
`buyerGot()` is the buyer saying it arrived; it changes no state. Returns are `App\Modules\OrderReturns` (M17.04).

Every step locks the order row, then the stock, and refuses with `state` when somebody was quicker. Goods let
go by hand on the stock page stop the order (`let_go`) until `keepAgain()`.

## For the delivery module (M19.02, not built)

It calls `delivered()` or `cameBack()` after its own proof at the door (OTP), and `paid()` when the courier hands
the money over. Part of the goods taken needs `$took` of `OnTheWay::deliver` and new figures on the order (M17.08).

## The buyer's page

`/shop/order-status` (`shop.order_status`, `?number=` fills the number in) uses `SellerOrders::track($number, $mobile)`:
one seller's order by its `SO-` number, or every part of the whole order by its `HD-` number. M22 may send the
buyer that address; put no mobile in it. The buyer's own page is `/shop/orders/{number}` (`shop.order`), only for the
account or the browser that placed it.
