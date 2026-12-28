# Selling without internet (M14.06)

Written by hand in batch 10. How the counter in the browser and the phone app keep selling when the
internet is down, and what the server does with those bills. The push itself is the Sync module's
(`app/Modules/Sync/API.md`); this file only adds the entity `pos_bill`.

## Before: the catalogue

`GET /panel/pos/{outlet}/catalogue` (`panel.pos.catalogue`, permission `commerce.pos.sale.create`, JSON)

| Key | What |
|---|---|
| `server_time`, `date` | The server's clock and day (Asia/Dhaka) |
| `business_id`, `user_id`, `outlet` | Whose catalogue it is; `outlet.kind` is the usual price kind |
| `items` | item id → `name`, `name_en`, `code`, `units` (unit id → `label`, `factor` in millionths of the base unit), `unit`, `sell` (paisa per base unit), `stocked`, `on_hand`, `vat` (hundredths of a percent); a book may have `isbn` (batch 39), found when it is scanned |
| `prices.parties` | customer id → price list ids, first match wins |
| `prices.order` | price kind → price list ids, first match wins |
| `prices.lists` | list id → `name`, `rates` (item id → unit id → paisa) |
| `parties`, `accounts` | Pickers: id → label |
| `vat_inclusive` | Prices already hold the VAT |
| `discount_limit` | Percent of the bill this person may give; null = no limit |
| `keys` | Batch 39: quick keys of small goods in their order: `item_id`, `unit_id`, `label`, `unit`, `colour`, `group`, `loose` (a line whose sum is typed); empty for other shops |
| `offline`, `shift` | Settings and the open shift |

Price of a line: the customer's lists, then the lists of the kind, then the item's own price. In a list
the exact unit first, else the base unit's rate × factor. All products and divisions round half up to whole
paisa; the bill discount is spread over the lines and VAT is taken per line after it
(`views/pos/partials/core.blade.php`, the same as `SaleBuilder`).

## The bill

`POST /panel/api/sync/push`, entity `pos_bill`, op `create`. `client_uuid` is the bill's own id, made on
the device; the same id is never saved twice, not even when the counter also sent the bill the normal way.

```json
{ "changes": [ { "entity": "pos_bill", "op": "create", "client_uuid": "0192…", "client_time": "2026-12-22T04:10:00Z",
  "data": { "outlet_id": "…", "device_time": "2026-12-22T04:10:00Z", "device_total": "220.00", "slip_no": "OFF-1222-AB12",
    "kind": "retail", "party_id": null, "notes": null,
    "items": [ { "item_id": "…", "unit_id": "…", "qty": "2", "rate": "110.00", "list_rate": "110.00", "discount_type": "amount", "discount_value": null } ],
    "bill_discount_type": "amount", "bill_discount_value": null,
    "payments": [ { "account_id": "…", "amount": "500" } ], "auto_pay": false } } ] }
```

`device_time` needs a time zone (ISO 8601 with `Z` or an offset). Money is in taka. `payments` is the money
handed over; the server works out the change. `auto_pay` = the one money line is the whole bill.

## What the server does

The bill already happened, so it posts, and what does not fit is marked in `vouchers.flags`
(details in `meta.pos`):

| Flag | When |
|---|---|
| `pos_stock_short` | The store had less than the bill took; one row per item in `pos_stock_conflicts` |
| `pos_price_differs` | The price list says another rate for that day than the device had; the bill keeps its rate |
| `pos_total_differs` | The server's total is not `device_total` |
| `over_credit_limit` | The customer's due went over the limit |
| `pos_shift_closed` | The shift open at `device_time` is closed since |
| `pos_no_shift` | The owner asks for a shift and none was open |
| `pos_outlet_closed` | The outlet was closed meanwhile |
| `pos_clock_wrong` | `device_time` is in the future or older than `pos.offline.max_age_days`: dated today |
| `posted_late` | The month was closed; the ledger posted it late |

Answered `rejected` / `VALIDATION_FAILED` (nothing is saved, a person has to look): someone who may not sell
at the outlet, a discount above the role's limit, an item, unit, customer or account that is not there any
more, a walk-in bill that is not paid in full. A refusal is final for its id: send the corrected bill with a
new `client_uuid` and the old one in `resolves_client_uuid`. `SERVER_ERROR`, `MODULE_DISABLED`,
`BUSINESS_SUSPENDED` and `RATE_LIMITED` are not final: keep the bill and send it again.

## Stock conflicts and online orders (M09.05)

`StockConflicts::fromBill()` writes the rows. `StockConflicts::heldForOnline($business, $itemId, $storeId)`
is the one place where the online allocation of M09.05 comes in: it returns what is kept for online orders in
thousandths of the base unit (0 until then), and an offline bill that takes those goods makes a row of kind
`online`.

## In the browser

`views/pos/partials/core.blade.php` holds the figures, the price rule and the queue (`localStorage`, one key
per bill: business, outlet, person, id). `views/pos/sw.blade.php` is the service worker: it opens the counter
page last used, its catalogue and the built CSS and JavaScript when no answer comes from the server, for at
most `pos.offline.cache_hours`. It needs HTTPS (or localhost).
