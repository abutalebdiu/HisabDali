# Online stock for the cart, orders and deliveries (M09.05)

Written by hand in batch 11. The marketplace is not built yet; this is what its modules (listings M15.04,
cart and orders M17, delivery M19) call. Nothing else may write `online_allotments`, `stock_reservations`,
`stock_on_way` or move goods in the transit store.

Quantities are whole numbers in **thousandths of the item's base unit** (2.5 kg = `2500`), as in
`StockService`. "Source" is the order: `['type' => 'order', 'id' => $order->id, 'label' => $order->number]`.

## How a store's stock is split

On hand = open for the shop + given to online (no order yet) + reserved. Goods on the way are in their own
store. The owner picks per item and store: `off`, `fixed` (a quantity set apart) or `shared` (all open stock
less what stays for the shop).

| Ask | Call |
|---|---|
| May still be ordered (listing page, cart) | `OnlineStock::free($business, $itemId, $storeId)` |
| Every figure of many items | `OnlineStock::numbers($business, $itemIds, $storeId)`: `on_hand, reserved, online, open, short, mode, given, safety, on_way` by `"item\|store"` |
| Give items to online (one-click and bulk listing) | `Allotments::save($business, $rows, $userId)`; `OnlineStockException::TOO_MUCH` with `->rowKey` = the row's key |

## An order, step by step

| Step | Call | What happens |
|---|---|---|
| Checkout starts | `Reservations::hold($business, $lines, $source, $key, $minutes = null, $userId)` | All lines or none; refused with `NOT_ENOUGH` (`->rowKey` = index). Kept 30 minutes unless paid. The same `$key` gives the same rows back, also when they were let go since: check `status` |
| Paid, or COD accepted | `Reservations::confirm($business, $key, $until = null)` | No time limit any more, or until `$until`. `CLOSED` = the time was up: hold again with a **new** key or cancel the order |
| Real weight at packing | `Reservations::resize($business, $reservation, $qty)` | More only when the store has it |
| Cancelled, refused | `Reservations::release($business, $source, $reason, $userId)` | Goods can be sold again |
| Handed to the courier or the seller's own delivery | `OnTheWay::send($business, $source, $userId)` | Goods move to the transit store at cost; no sale yet |
| Buyer has them | `OnTheWay::deliver($business, $source, $sell, $took = [], $userId)` | `$sell($rows, $transitStore)` posts the sale; what the buyer did not take (`$took[row id]`) goes back to its store |
| Delivery failed | `OnTheWay::bringBack($business, $source, $reason, $damaged = [], $userId)` | Back to the store it left, same lots and cost; spoiled goods get a damage paper |
| Buyer picks up at the shop | `Reservations::handOver($business, $source, $sell, $userId)` | `$sell($reservations)` posts the sale out of their own stores |

`$sell` runs inside the same transaction and must take exactly the given goods out of the given store
(for example `SalesService::createSale` with `stock_location_id` = the store and the base unit, channel
online); anything else throws `LogicException` and undoes the step. Call these steps outside any lock on
order rows that a second request could hold the other way round: they lock stock first, then their own rows.

## What the order module must look at

- **Released by hand.** The panel lets a manager let goods go. `send()` and `handOver()` then answer
  `CLOSED` only when nothing is left; compare the open rows with the order's lines before packing.
- **Short.** `stock_reservations.short_qty > 0`: a bill made offline or a count took goods that were kept.
  The newest orders are marked first. The seller is told (`online_stock.reserved_short`); the order should
  show it (Plan/02: "order flag হবে").
- **Returns after delivery** (M17.04): enter a sale return into a normal store. Reversing the sale voucher is
  refused, because it would put goods back "on the way".

## The shop side

`StockService` refuses an entry made now (sale, POS bill, transfer, own use …) that would take goods beyond
the owner's rule (`online_stock_shop_rule`: `refuse`, `free`, `allow`). Offline bills, damage and counts
always go through; then the given quantity shrinks and the owner is told (`online_stock.cut`).
