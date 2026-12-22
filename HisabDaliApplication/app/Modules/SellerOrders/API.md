# Seller's orders and delivery, for the cart, payment and delivery (M15.06, M15.08)

Written by hand in batch 12; the checkout (M17, `App\Modules\ShopOrders`) calls it since batch 13. Commission,
the buyer's code and who has the money (M18, M19) came with batch 14, online payment and the charge for heavy goods with batch 15; couriers (Couriers, Parcels::follow) and delivery agents (Agents) with batch 17. Nothing else may write `seller_orders`, `seller_order_lines`, `seller_order_steps` or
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
- **Paid online (M18.03, M18.04, batch 15):** with a method the admin has switched on (`Gateways::forOrder()`) the
  order starts as `unpaid`: the goods are kept, the seller neither sees nor hears of it (`SellerOrder::query()->forSeller()`),
  and `OnlinePayments::run()` calls it off after `unpaid_minutes`. Only `OnlinePayments` may call `paidOnline()`; then it
  is `new` and paid. The money stays at the provider (`Holds`): every step here tells it (`backToBuyer()`, `delivered()`,
  `returned()`), and `delivered()` and `pickedUp()` need no account. A change may not cost more than was paid (`online_more`).
- **Heavy goods (M19.08, batch 15):** `DeliveryOptions::for(..., $milliKg)` adds the admin's extra per started kg over
  `heavy_from_kg` and gives it as `heavy_paisa` (inside `charge_paisa`); the weight comes from `ParcelWeight`.
- **Time limits (M17.07):** `OrderDeadlines::run()` every half hour (routes/console.php, `shop-order-deadlines`).
  The limits are the admin's (`ShopRules`): `answer_hours` marks late and tells the seller, `cancel_hours` calls an
  unanswered order off, `near_days` / `far_days` / `pickup_days` set `deliver_by`. `answer_by` and `deliver_by` are
  written on the order, so a changed rule never touches an order already placed.
- **The buyer calls it off:** the same with `'buyer'`; possible until the goods leave. The seller is told.
- **Real weight before it leaves (M17.08):** `OrderChanges::write()` (batch 14). A little less or cheaper is written at
  once, anything else waits for `OrderChanges::answer()`; `pack()`, `handOver()` and `pickedUp()` refuse with
  `change_waits` until then. `change()` and `figuresFor()` are the only places that work out new figures. A line the
  buyer does not get stays with quantity 0, so use `$order->takenLines()` for sales, invoices and returns;
  `ordered_qty` and `ordered_rate_paisa` are what was ordered.

## Steps

    unpaid ─paidOnline─▶ new        (paid online; not paid in time or called off ─▶ cancelled)

    new ─accept─▶ accepted ─pack─▶ packed ─handOver─▶ handed_over      (delivery)
     └─refuse─▶ refused   └─cancel─┴─▶ cancelled   └─pickedUp─▶ picked_up  (pickup, sale written)

    handed_over ─delivered─▶ delivered  (sale, delivery charge and, with an account, the money written)
                └─cameBack─▶ came_back  (goods back in their store, the spoiled part written off)

The money is apart from the state: `payment_state` is `due` or `paid`. `delivered($business, $order, null, …)` writes
the sale on the buyer's name; `paid()` collects it later; `leftToPay()` is what is still due after returns.
`buyerGot()` is the buyer saying it arrived; it changes no state. Returns are `App\Modules\OrderReturns` (M17.04).

Every step locks the order row, then the stock, and refuses with `state` when somebody was quicker. Goods let
go by hand on the stock page stop the order (`let_go`) until `keepAgain()`.

## At the door and at the counter (batch 14)

    SellerOrders::delivered($business, $order, $accountIdOrNull, $userId, [
        'took' => [$lineId => 3000], 'rates' => [$lineId => 10000], 'spoiled' => [$lineId => 500],   // thousandths, paisa; left out = as ordered
        'holder' => 'carrier',                       // who has the money when no account is given: carrier or buyer
        'proof' => DoorCodes::proofFrom($input),     // the buyer's code, or a reason without it
    ]);
    SellerOrders::cameBack($business, $order, $reason, $spoiled, $userId, 'away');                     // buyer, away or seller

What was not taken goes back to its store. `App\Modules\Delivery` (M19.01 to M19.03) says which ways are possible, checks
the code and keeps the tries; `App\Modules\Cod\Support\CodRecords` follows the money (M18.01); `CodRisk::check` is asked
by the checkout (M18.10); `App\Modules\Commission\Support\SellerLedger` writes the commission of a sale and of a return
(M18.05). They are called from inside the step's own transaction.

## The buyer's page

`/shop/order-status` (`shop.order_status`, `?number=` fills the number in) uses `SellerOrders::track($number, $mobile)`:
one seller's order by its `SO-` number, or every part of the whole order by its `HD-` number. M22 may send the
buyer that address; put no mobile in it. The buyer's own page is `/shop/orders/{number}` (`shop.order`), only for the
account or the browser that placed it.
