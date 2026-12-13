# Software Requirements Specification

## HisabDali (হিসাবডালি) — Release 1 (SME Core, Agriculture, AI entry beta)

### Part 3a of 6 — §3 Features for MS2: shared core (Inventory, Costing, Notification, Sync, Forms, Assets, Documents, Operations)

| Item | Value |
|---|---|
| Document | SRS-R1, Part 3a of 6 |
| Version | 0.3, draft for review (corrections folded in v0.2, fold-review fixes in v0.3; see the version history in Part 1) |
| Date | 12 December 2026 (v0.1: 9 December 2026) |
| Builds on | [Part 1](SRS_R1_Part1.md) (conventions §3.0, roles §2, pages §4, data dictionary §5, OI-01 to OI-31), [Part 2a](SRS_R1_Part2a.md) (M01–M04, OI-32 to OI-48) and [Part 2b](SRS_R1_Part2b.md) (M13.01, M13.11, M22.01, M24.01–03, M25.01, M25.07, M26, M31.01–06, OI-49 to OI-61) |
| Next part | Part 3b: §3 features for MS2 — agriculture (M05, M06, M07, M08) |
| Status | Draft. Nothing here is approved until the product owner signs it off (OI-02). |

---

## Coverage of this part

MS2 has 27 sub-modules. Part 3 is split at a module boundary because it is too long for one part (output plan rule): this part covers the 15 sub-modules of the shared core that the farm screens stand on, and Part 3b covers the 12 agriculture sub-modules.

| Module | Sub-modules in this part | Count |
|---|---|---|
| M09 Inventory | M09.01, M09.02 | 2 |
| M13 Accounting & Finance | M13.07 | 1 |
| M22 Notification | M22.02, M22.03 | 2 |
| M25 Offline Sync | M25.02, M25.03, M25.05, M25.06 | 4 |
| M31 Module Registry | M31.07 | 1 |
| M33 Asset Register | M33.01 | 1 |
| M34 Documents & Expiry | M34.01 | 1 |
| M41 Operation, Activity & Schedule | M41.01, M41.02, M41.03 | 3 |
| **Total** | | **15** |

Part 3b: M05.01–M05.04, M06.01, M06.02, M06.04, M07.01, M07.02, M07.04, M08.01, M08.03 (12). Together: 27.

## How to read a feature

Same as Parts 2a and 2b. Every feature starts with one header line: **ID · name · milestone · layer · owning module (key) · depends on · tables and entity types used**, followed by the 13 items in this order:

1. Description and user story · 2. Input fields · 3. Workflow and functional requirements · 4. Business rules · 5. Ledger and stock effect · 6. Status flow · 7. Permissions · 8. Messages · 9. Edge cases · 10. API · 11. Audit events · 12. AI · 13. Acceptance criteria

| Item | Meaning |
|---|---|
| API paths | Relative to `/api/v1`. Responses use the §3.0.2 envelope; samples show only `data`. `→` is the request body, `←` the response status and body. IDs are shortened with `…`. |
| Offline | "Offline: Y" means the field can be created or edited on the phone without internet and is sent by sync (§3.0.6, M25.05). |
| Internal services | M09.02 (`StockService`), M13.07 (`CostingService`), M22.02 (`Notifier`), M25.03 and M41.03 (`ScheduleEngine`) have parts without a screen. Their "API" item gives the service contract other modules call. |
| Sample data | Names, numbers and amounts are samples. The pilot upazila is open (OI-26) and written `<pilot upazila>`. The product name is HisabDali (হিসাবডালি). Template variable `{app}` uses the message locale (§7.1). |
| Posting examples | Every money example balances and shows the debit and credit totals. Account codes are from the farm chart in Part 1 §5.6, which is [PROPOSED-G4]. Every posting rule in this part waits for the accountant's approval (OI-04, gate G4). |
| Vouchers in MS2 | The `vouchers` and `voucher_lines` tables and the shared voucher service `VoucherService` (number, post, reverse), with the type rules of BR-M13.12-01, are built with the first voucher types that need them: `opening_balance` (stock lines only) and `stock_adjustment` in M09, and the agriculture types in Part 3b. The general voucher screens (PG-A47) and the general voucher rules are specified in M13.12 (MS3) [PROPOSED, OI-08]. |
| NTF IDs | Notification IDs reserved here (NTF-14 to NTF-18) are specified fully in Part 6 §7 under the same IDs. |

Settings marked [PROPOSED] are stored in `platform_settings` so an admin can change them without a release (M24.01). Every change is audited.

---

## 3.11 M09 · Inventory (`core.inventory`) — MS2 part

| Item | Value |
|---|---|
| Release and milestone | R1 · MS2 (M09.01, M09.02). M09.03 (lots and expiry) and M09.04 (low-stock alert) are MS3 (Part 4). M09.05 is R2. |
| Actors | Owner, Manager, Data entry (view only for adjustments), Viewer; System (other modules move stock through the stock service) |
| Depends on | M04.02 (items), M04.03 (units), M13.11 (posting), M13.07 (costing), M33.01 (store buildings as assets) |
| Tables | `stock_locations`, `items` (stock fields), `stock_movements`, `stock_balances`, `item_costs`, `vouchers` and `voucher_lines` (types `opening_balance` and `stock_adjustment`) |
| Switch off | Allowed only while no switched-on module depends on it (M31.03); `agri.harvest` does |

Module rules that apply to every feature here (MOD M09): the server never lets a direct entry make stock negative; a transaction that really happened offline is never cancelled for lack of stock, it is accepted and flagged `shortage` (AUD B-01); stock totals are never edited by hand, every change is a movement row.

### M09.01 · Store, item and opening stock

**M09.01 · Store, item and opening stock · MS2 · Core · M09 (`core.inventory`) · depends on M04.02, M04.03, M13.07, M13.11, M33.01 · tables `stock_locations`, `items`, `vouchers`, `voucher_lines`, `stock_movements`, `stock_balances`, `item_costs` · entity types `voucher/opening_balance`, `asset/store`**

**1. Description and user story**

A store (গুদাম) is any place where the business keeps goods: the house, an own store building, a rented store at the bazar, or the field. Every business gets the store "বাড়ি" when it is created. The stock list (PG-A31) shows what is on hand per item, in the unit the farmer thinks in, with its value. When a business starts using the app, the owner enters what is already in stock once, with a price per unit, so later sales show a true profit.

As a farmer, I want to record that I already have 20 মণ of paddy and 2 bags of urea at home so that the app starts from the real stock. Example (sample): on 01/12/2026 রহিম উদ্দিন enters শুরুর মজুদ: ব্রি ধান ২৮ 20 মণ at ৳1,200.00 per মণ and ইউরিয়া 2 বস্তা at ৳1,350.00 per বস্তা.

As a manager, I want to add the rented store at the bazar so that I can see how much paddy is kept there.

**2. Input fields**

Store (PG-A35):

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `name` | গুদামের নাম / Store name | string | Y | 2–80 characters (BR-TXT-01) | — | Business, among active stores (case-insensitive) | `stock_locations.name` | Y |
| `kind` | ধরন / Kind | select | Y | `home` (বাড়ি), `own_store` (নিজের গুদাম), `rented_store` (ভাড়া গুদাম), `field` (মাঠে) | `home` | — | `stock_locations.kind` | Y |
| `asset_id` | গুদাম ঘর / Store building | picker | N | An active asset of type `store` of this business; only when kind = `own_store` | — | One store per asset | `stock_locations.asset_id` | Y |
| `location_id` | এলাকা / Location | location picker | N | Union level or below (M03.06) | Business location | — | `stock_locations.location_id` | Y |
| `is_default` | মূল গুদাম / Main store | bool | Y | Exactly one per business | false (true for "বাড়ি") | One per business | `stock_locations.is_default` | N |

Item stock settings (PG-A32, added to the M04.02 item form):

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `track_stock` | মজুদের হিসাব রাখুন / Keep stock | bool | Y | Can change only while the item has no stock movement | true (false for `service`) | — | `items.track_stock` | Y |
| `low_stock_qty` | কম হলে জানাও / Alert at or below | quantity + unit | N | ≥ 0; converted to the base unit (BR-NUM-02) | — | — | `items.low_stock_qty` (used by M09.04, MS3) | Y |

Opening stock (PG-A50 → tab "মজুদ"; one `opening_balance` voucher with item lines):

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `voucher_date` | কোন তারিখের মজুদ / Stock as of | date | Y | Not in the future (BR-DATE-01); after the lock date | Today | — | `vouchers.voucher_date` | N |
| `lines[].item_id` | পণ্য / Item | picker | Y | Active item with `track_stock = true` | — | — | `voucher_lines.item_id` | N |
| `lines[].stock_location_id` | গুদাম / Store | picker | Y | Active store | Main store | — | `voucher_lines.stock_location_id` | N |
| `lines[].qty` | পরিমাণ / Quantity | quantity | Y | 0.001–99,999,999,999.999 (BR-NUM-03) | — | — | `voucher_lines.qty` | N |
| `lines[].unit_id` | একক / Unit | unit picker | Y | A unit of the item's dimension with a known factor (BR-UNIT-01) | Item display unit | — | `voucher_lines.unit_id`, `factor`, `qty_base` | N |
| `lines[].rate` | প্রতি এককের দাম / Price per unit | rate | Y | 0.0000–9,999,999,999.9999, 4 decimals (BR-NUM-03); 0 allowed after the warning MSG-M09.01-07 | — | — | `voucher_lines.rate` (per entered unit), `amount` | N |
| `notes` | নোট / Note | string | N | ≤ 500 characters | — | — | `vouchers.notes` | N |

Line amount = round₂(qty × rate); base quantity = round₃(qty × factor) (BR-NUM-01, BR-NUM-02).

From MS3, an opening line of an item with `track_lots` carries a lot block (lot number, expiry and manufacture dates), and the `opening` movement makes that lot in the same transaction (FR-M09.03-03, M09.03).

**3. Workflow and functional requirements**

Stores:

1. When a business is created, the server creates the store "বাড়ি" (kind `home`, main store) [PROPOSED].
2. PG-A35 lists stores with the main-store mark and the number of items in each. "নতুন গুদাম" opens the form; saving works offline.
3. Archive is allowed only for a store that is not the main store and holds no stock (BR-M09.01-02).

Stock list (PG-A31):

1. One row per stocked item: name, quantity on hand in the display unit, value, and the store split on tap. Filters: store, item type (ফসল, উপকরণ, অন্যান্য), search.
2. Offline, the list reads the pulled balances plus the movements the phone has made and not yet sent, marked "আনুমানিক" until they are sent.

Opening stock (PG-A50, owner or manager, online):

1. The owner or manager adds lines (item, store, quantity, unit, price per unit). The screen shows each line amount and the total.
2. If an opening line already exists for the same item and store, MSG-M09.01-06 is shown before saving.
3. On save, the server creates one `opening_balance` voucher (prefix OB, §3.0.10), its stock movements (`opening`) and its ledger entry in one transaction (BR-POST-01), and updates `stock_balances` and `item_costs` (M13.07).

FR-M09.01-01. The system shall create the main store "বাড়ি" with every new business.

FR-M09.01-02. A business shall have exactly one main store; making another store the main store shall clear the mark on the old one in the same transaction.

FR-M09.01-03. A store shall be archived only when it is not the main store and every item balance in it is zero.

FR-M09.01-04. A store of kind `own_store` may link one asset of type `store` (M33.01); an asset may be linked to one store only.

FR-M09.01-05. `items.track_stock` shall be changeable only while the item has no stock movement.

FR-M09.01-06. The stock list shall show for each item the quantity on hand (Σ `stock_balances.qty_base` over the selected stores), converted to the display unit (BR-M09.01-04), and the value from `item_costs` (M13.07).

FR-M09.01-07. Opening stock shall be entered online by users with `core.inventory.opening.create` and shall create one `opening_balance` voucher with item lines only; money lines of opening balances (cash, parties) are M13.08 in MS3.

FR-M09.01-08. Every opening line shall post at its own amount under posting rule `opening_balance.v1` (BR-M13.08-03): debit the item's stock account (BR-M13.07-03), credit 3030 Opening balance equity.

FR-M09.01-09. An opening line with price 0 shall be allowed only after the user confirms MSG-M09.01-07; its movement has unit cost 0.

FR-M09.01-10. The system shall warn, not refuse, when an item already has an opening line for the same store (MSG-M09.01-06).

FR-M09.01-11. An opening voucher shall be corrected only by reversing it (M09.02, BR-POST-03) and entering a new one.

FR-M09.01-12. Stores and the stock list shall work offline from pulled data (sync entities `stock_location`, `stock_balance`, `item_cost`); the opening-stock screen needs internet; offline, its menu entry is disabled and a tap shows `core.common.internet_required` (FR-M31.05-03).

**4. Business rules**

BR-M09.01-01. Store kinds: `home` বাড়ি, `own_store` নিজের গুদাম, `rented_store` ভাড়া গুদাম, `field` মাঠে (for example paddy left to dry). Kinds only label the store; every kind behaves the same in stock and posting.

BR-M09.01-02. Archive example: "হাটের গুদাম" holds 400 kg of paddy. Archiving is refused with MSG-M09.01-02 until the paddy is moved (transfer, M09.02) or sold.

BR-M09.01-03. Opening stock example (sample, 01/12/2026, voucher OB-26-K7Q2-0001):

| Line | Item | Qty entered | Factor | Base qty | Rate | Amount | Unit cost per base unit |
|---|---|---|---|---|---|---|---|
| 1 | ব্রি ধান ২৮ (crop_variety) | 20 মণ | 40.000000 | 800.000 kg | ৳1,200.00 / মণ | ৳24,000.00 | ৳30.0000 / kg |
| 2 | ইউরিয়া (input) | 2 বস্তা | 50.000000 (item conversion) | 100.000 kg | ৳1,350.00 / বস্তা | ৳2,700.00 | ৳27.0000 / kg |
| | | | | | **Total** | **৳26,700.00** | |

BR-M09.01-04. Display unit: produce (`crop`, `crop_variety`) is shown in the business setting `crop_display_unit` (default মণ, Part 2a); other items in their base unit. Example: 800.000 kg of paddy is shown as "২০ মণ"; 1,234.500 kg is shown as "৩০ মণ ৩৪.৫ কেজি" [PROPOSED].

BR-M09.01-05. Stock value per item = `item_costs.value_on_hand` (M13.07). The stock list total is the sum of item values; it equals the balances of accounts 1200, 1210 and 1220 (checked nightly, BR-M13.07-11).

**5. Ledger and stock effect**

Opening voucher of BR-M09.01-03 (rule key `opening_balance.v1`, BR-M13.08-03):

| Account | Debit | Credit | Dimensions |
|---|---|---|---|
| 1210 ফসল মজুদ / Produce stock | 24,000.00 | | — |
| 1200 উপকরণ মজুদ / Input stock | 2,700.00 | | — |
| 3030 শুরুর হিসাবের সমন্বয় / Opening balance equity | | 26,700.00 | — |
| **Total** | **26,700.00** | **26,700.00** | |

Stock movements:

| Item | Store | movement_type | qty_base | unit_cost | total_cost |
|---|---|---|---|---|---|
| ব্রি ধান ২৮ | বাড়ি | `opening` | +800.000 | 30.0000 | 24,000.00 |
| ইউরিয়া | বাড়ি | `opening` | +100.000 | 27.0000 | 2,700.00 |

Stores and item settings post nothing.

**6. Status flow**

| Record | From | To | Who | Condition | Side effects |
|---|---|---|---|---|---|
| Store | (new) | `active` | O, M | Valid form | — |
| Store | `active` | `archived` | O, M | Not main store; zero balance | Hidden from pickers |
| Store | `archived` | `active` | O, M | — | — |
| Opening voucher | (new) | `posted` | O, M | Online; date after lock date | Entry, movements, balances, costs |
| Opening voucher | `posted` | `reversed` | `core.inventory.opening.reverse` | Reason; stock not made negative online (BR-POST-06) | Reversal entry and movements |

**7. Permissions**

| Key | Label (BN / EN) | Owner | Manager | Data entry | Viewer |
|---|---|---|---|---|---|
| `core.inventory.stock.view` | মজুদ দেখা / View stock | ✓ | ✓ | ✓ | ✓ |
| `core.inventory.store.create` | গুদাম যোগ / Add stores | ✓ | ✓ | — | — |
| `core.inventory.store.update` | গুদাম বদল ও বন্ধ / Edit and archive stores | ✓ | ✓ | — | — |
| `core.inventory.opening.create` | শুরুর মজুদ দেওয়া / Enter opening stock | ✓ | ✓ | — | — |
| `core.inventory.opening.reverse` | শুরুর মজুদ বাতিল / Reverse opening stock | ✓ | ✓ | — | — |

The manager has the opening keys by default, following the §2.3 row "opening balances" (V C X R). Part 1's page list showed PG-A50 for the owner only; it is corrected to O M (see "Corrections"). Item create and edit keep the M04.02 keys (`core.master.item.*`).

**8. Messages**

| ID | Key | Bangla | English |
|---|---|---|---|
| MSG-M09.01-01 | `core.inventory.store.saved` | "{name}" গুদাম সংরক্ষিত হয়েছে | Store "{name}" has been saved |
| MSG-M09.01-02 | `core.inventory.store.has_stock` | "{name}"-এ এখনো {n}টি পণ্যের মজুদ আছে। আগে অন্য গুদামে সরান বা বিক্রি করুন। | "{name}" still holds {n} items. Move or sell them first. |
| MSG-M09.01-03 | `core.inventory.store.default_locked` | মূল গুদাম বন্ধ করা যাবে না। আগে অন্য একটিকে মূল গুদাম করুন। | The main store cannot be archived. Make another store the main one first. |
| MSG-M09.01-04 | `core.inventory.store.name_exists` | "{name}" নামে গুদাম আগেই আছে | A store called "{name}" already exists |
| MSG-M09.01-05 | `core.inventory.opening.saved` | শুরুর মজুদ সংরক্ষিত: {n}টি পণ্য, মোট ৳{amount} | Opening stock saved: {n} items, total ৳{amount} |
| MSG-M09.01-06 | `core.inventory.opening.exists_warning` | "{item}"-এর শুরুর মজুদ {date}-এ "{store}"-এ আগেই দেওয়া আছে। আবার দিলে মজুদ বেড়ে যাবে। তবুও দেবেন? | Opening stock of "{item}" in "{store}" was already entered on {date}. Entering it again adds to the stock. Continue? |
| MSG-M09.01-07 | `core.inventory.opening.zero_price` | দাম শূন্য দিলে পরে বিক্রিতে লাভ বেশি দেখাবে। আনুমানিক বাজারদর দেওয়া ভালো। শূন্যই রাখবেন? | With a zero price, later sales will show too much profit. An approximate market price is better. Keep zero? |
| MSG-M09.01-08 | `core.inventory.item.track_locked` | এই পণ্যের মজুদের লেনদেন আছে, তাই "মজুদের হিসাব রাখুন" আর বদলানো যাবে না | This item already has stock entries, so "Keep stock" can no longer change |
| MSG-M09.01-09 | `core.inventory.stock.estimated` | না-পাঠানো এন্ট্রিসহ আনুমানিক মজুদ | Estimated stock, including entries not yet sent |

**9. Edge cases**

| Category | Case | Expected behaviour |
|---|---|---|
| Empty data | A new business opens PG-A31 | "মজুদে কিছু নেই" with buttons "শুরুর মজুদ দিন" (owner) and "নতুন পণ্য" |
| Duplicates | Two stores named "হাটের গুদাম" and "হাটের গুদাম " | Normalized names match (BR-TXT-01); online the second is refused with MSG-M09.01-04. Through sync a store with a taken name is accepted and flagged `duplicate_name`, as items (BR-M04.02-04) and assets (data dictionary row 16) are (FR-M25.04-11) |
| Duplicates | Opening stock for ব্রি ধান ২৮ in "বাড়ি" entered twice | MSG-M09.01-06 asks first; if confirmed, both lines post (the owner chose to add) |
| Deleting a referenced record | Archive "বাড়ি" (main store) | Refused with MSG-M09.01-03 |
| Cancellation | The owner leaves PG-A50 with 3 unsaved lines | The app keeps a local draft for 7 days [PROPOSED]; nothing is sent |
| Concurrency | Two managers make different stores the main store at the same time | The partial unique index lets one commit; the other gets `VERSION_CONFLICT` and reloads |
| 7 days offline | A store created offline on day 1, used in transfers on days 2–7 | Store op first, transfers depend on it (`depends_on`, BR-M25.01-02); all apply in order |
| Module disabled | `core.inventory` switched off | Refused while `agri.harvest` is on (M31.03); if allowed, PG-A31 to A35 disappear and balances stay |
| Permission removed | The owner removes `core.inventory.opening.create` from the manager role while a manager has 3 lines open on PG-A50 | Save returns `FORBIDDEN`; the lines stay in the local draft; the tab disappears at the next config pull |
| Closed period | Opening dated 30/11/2026 with lock date 30/11/2026 | `PERIOD_LOCKED` with `core.ledger.period_locked`; the owner picks 01/12/2026 or later |
| Mixed digits | Quantity "২০.৫" মণ, rate "1,২০০" | Normalized to 20.5 and 1200.00 (BR-TXT-03): 820.000 kg, ৳24,600.00 |
| Very large values | 500 opening lines | Accepted (the voucher holds at most 500 lines, `ledger.max_lines_per_entry`); a 501st line is refused with `core.validation.max` |

**10. API**

```
GET  /businesses/{b}/stock-locations                         core.inventory.stock.view
POST /businesses/{b}/stock-locations                         core.inventory.store.create
→ { "id": "0193f2…s02", "name": "হাটের গুদাম", "kind": "rented_store", "location_id": "…u17" }
← 201 { "id": "0193f2…s02", "name": "হাটের গুদাম", "kind": "rented_store", "is_default": false, "status": "active", "version": 1 }
PATCH /businesses/{b}/stock-locations/{id}                   core.inventory.store.update   (name, kind, asset_id, location_id, is_default, version)
POST  /businesses/{b}/stock-locations/{id}/archive           core.inventory.store.update
Errors: VALIDATION_FAILED (MSG-M09.01-02, -03, -04), VERSION_CONFLICT, FORBIDDEN

GET /businesses/{b}/stock?store_id=&item_type=crop_variety&q=ধান     core.inventory.stock.view
← 200 [ { "item_id": "…i28", "name": "ব্রি ধান ২৮", "qty_base": "800.000", "base_unit": "kg",
          "display": { "qty": "20.000", "unit": "maund" }, "value": "24000.00", "avg_unit_cost": "30.0000",
          "stores": [ { "stock_location_id": "…s01", "name": "বাড়ি", "qty_base": "800.000" } ] } ]

POST /businesses/{b}/stock/opening                            core.inventory.opening.create (online)
→ { "id": "0193f2…v01", "voucher_date": "2026-12-01",
    "lines": [ { "item_id": "…i28", "stock_location_id": "…s01", "qty": "20", "unit_id": "…maund", "rate": "1200.00" },
               { "item_id": "…urea", "stock_location_id": "…s01", "qty": "2", "unit_id": "…bag", "rate": "1350.00" } ] }
← 201 { "id": "0193f2…v01", "number": "OB-26-SRV0-0001", "voucher_type": "opening_balance", "total": "26700.00",
        "status": "posted", "ledger_entry_id": "…e01" }
Errors: PERIOD_LOCKED, VALIDATION_FAILED, FORBIDDEN, MODULE_DISABLED
```

The web panel numbers with device code `SRV0` (§3.0.10). Reversal uses `POST /businesses/{b}/vouchers/{id}/reverse` (M09.02).

**11. Audit events:** `core.inventory.store.created`, `core.inventory.store.updated`, `core.inventory.store.archived`, `core.inventory.opening.posted` (voucher ID, lines, total), `core.inventory.opening.reversed`.

**12. AI:** No in MS2. The AI entry beta (M36, Part 5) does not draft opening stock.

**13. Acceptance criteria**

AC-M09.01-01. Given a new business, when it is created, then exactly one store "বাড়ি" exists with `is_default = true`.

AC-M09.01-02. Given the lines of BR-M09.01-03, when the owner saves the opening stock on 01/12/2026, then one voucher OB-… with total ৳26,700.00, two `opening` movements (800.000 kg and 100.000 kg), and one entry with Dr 1210 ৳24,000.00, Dr 1200 ৳2,700.00, Cr 3030 ৳26,700.00 exist, and PG-A31 shows ব্রি ধান ২৮ "২০ মণ" worth ৳24,000.00.

AC-M09.01-03 (negative). Given "হাটের গুদাম" holds 400 kg of paddy, when a manager archives it, then MSG-M09.01-02 is returned and the store stays active.

AC-M09.01-04 (negative). Given lock date 30/11/2026, when the owner saves opening stock dated 30/11/2026, then `PERIOD_LOCKED` is returned and nothing is saved.

AC-M09.01-05 (offline). Given the phone is offline, when a manager adds the store "হাটের গুদাম" and moves 400 kg of paddy into it, then both appear at once on the phone, and after sync the server holds the store and the transfer with the same IDs.

---

### M09.02 · Stock movement: in, out, transfer, adjust, damage

**M09.02 · Stock movement: in, out, transfer, adjust, damage · MS2 · Core · M09 (`core.inventory`) · depends on M09.01, M13.07, M13.11 · tables `vouchers`, `voucher_lines` (type `stock_adjustment`), `stock_movements`, `stock_balances`, `item_costs` · entity type `voucher/stock_adjustment`**

**1. Description and user story**

Every change of stock is a movement row. Purchases, sales, harvests and input use (later features) move stock through one stock service defined here. This feature also gives the owner and manager four manual movements on PG-A33: move between stores (transfer), found more than recorded (adjust in), found less (adjust out), and damaged or lost (damage), plus a counting helper that turns a physical count into the right adjustment. It also adds the shared reversal of MS2 vouchers.

As a farmer, I want to record that 2 মণ of paddy got wet and rotted so that my stock and my loss are both right. Example (sample): on 05/12/2026 রহিম records damage of 2 মণ ব্রি ধান ২৮ in "বাড়ি", reason "বৃষ্টিতে ভিজে পচে গেছে".

As a manager, I want to count the paddy and let the app fix the difference so that I do not have to work out whether it is more or less.

**2. Input fields** (PG-A33; one `stock_adjustment` voucher, prefix SA)

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `kind` | কী হয়েছে / What happened | select | Y | `transfer` (অন্য গুদামে সরানো), `adjust_in` (বেশি পাওয়া গেছে), `adjust_out` (কম পাওয়া গেছে), `damage` (নষ্ট বা হারানো), `count` (গুনে মেলানো) | — | — | `voucher_lines.adjust_kind` (new column) | Y |
| `voucher_date` | তারিখ / Date | date | Y | Not in the future; online: after the lock date | Today | — | `vouchers.voucher_date` | Y |
| `item_id` | পণ্য / Item | picker | Y | Active item with `track_stock = true` | — | — | `voucher_lines.item_id` | Y |
| `stock_location_id` | গুদাম / Store (from) | picker | Y | Active store | Main store | — | `voucher_lines.stock_location_id` | Y |
| `to_stock_location_id` | কোন গুদামে / To store | picker | Y if `transfer` | Active store, different from the from-store | — | — | `voucher_lines.to_stock_location_id` (new column) | Y |
| `qty`, `unit_id` | পরিমাণ / Quantity | quantity + unit | Y unless `count` | 0.001–99,999,999,999.999; unit with a known factor | — | — | `voucher_lines.qty`, `unit_id`, `factor`, `qty_base` | Y |
| `counted_qty`, `unit_id` | গুনে পাওয়া পরিমাণ / Counted quantity | quantity + unit | Y if `count` | 0–99,999,999,999.999 | — | — | `voucher_lines.counted_qty_base` (new column); the server also stores the balance it counted against in `voucher_lines.book_qty_base` | Y |
| `unit_cost` | প্রতি এককের দাম / Cost per unit | rate | Y only for `adjust_in` when the item has no average cost yet | 0.0000–9,999,999,999.9999, 4 decimals (BR-NUM-03) | — | — | `voucher_lines.rate` | Y |
| `reason` | কারণ / Reason | string | Y for `adjust_in`, `adjust_out`, `damage`, `count` | 5–200 characters | — | — | `vouchers.notes` | Y |
| `operation_id` | কোন চক্রের / Crop cycle | picker | N | Active operation; only for `damage` of produce from that cycle | — | — | `vouchers.operation_id` | Y |

From MS3, the item line of an item with `track_lots` carries a lot picker (and, for `adjust_in`, a lot block for a new lot) (FR-M09.03-03); the online negative check is made per lot and store (FR-M09.03-07); a transfer moves one lot, and a count is entered per lot held in the store (FR-M09.03-17) (M09.03).

**3. Workflow and functional requirements**

Manual movement (PG-A33):

1. The user picks what happened, the item and the store; the screen shows the current balance in that store (local value offline, marked "আনুমানিক").
2. For `count`, the user enters the counted quantity; the screen shows the difference ("হিসাবে ২০ মণ, গুনে ১৯ মণ ৩০ কেজি: ১০ কেজি কম") and the adjustment it will make.
3. Save: offline, the voucher and its local movements are written with the outbox op (M25.01); online, the server posts in one transaction.

Server processing (`StockService`, used by every module that moves stock):

1. Lock the `stock_balances` rows of the item and stores (`FOR UPDATE`) and the `item_costs` row.
2. Online: if an out movement would make the store balance negative (from MS3, for an item with `track_lots`, the lot's balance in that store, FR-M09.03-07), refuse with `INSUFFICIENT_STOCK` (BR-POST-06 style). Through sync: accept, set `shortage = true` on the movement, flag the voucher `shortage` and the op result `flagged` (AUD B-01).
3. Cost each movement through `CostingService` (M13.07) and write the movement rows.
4. Build the posting lines (BR-M09.02-03) and call `PostingService` (M13.11). A transfer has no ledger lines, so no entry is written (Part 2b correction to BR-POST-03).

Reversal (shared by all MS2 vouchers): ⋮ → "বাতিল করুন" with a reason opens MSG-M09.02-09; the server creates the reversal entry and opposite movements at the original unit costs (BR-M13.07-10).

FR-M09.02-01. Every stock change shall be a `stock_movements` row; no endpoint shall set a stock balance or an average cost directly.

FR-M09.02-02. `StockService` shall update `stock_balances` and `item_costs` in the same transaction as the movement rows, under row locks.

FR-M09.02-03. An online out movement that would make a store balance negative shall be refused with `INSUFFICIENT_STOCK` listing item, store, balance and requested quantity. From MS3, for an item with `track_lots`, the check is made on the lot's balance in that store and the refusal names the lot (FR-M09.03-07).

FR-M09.02-04. An out movement arriving through sync shall never be refused for lack of stock; it shall be stored with `shortage = true`, and its voucher flagged `shortage`.

FR-M09.02-05. A transfer shall write two movements (`transfer_out`, `transfer_in`) with the same `transfer_group_id`, equal base quantities and the same unit cost, and no ledger entry.

FR-M09.02-06. `adjust_in` shall be valued at the item's current average cost; if the item has never had a cost, the user shall enter the cost per unit.

FR-M09.02-07. `adjust_out` and `damage` shall be valued at the current average cost (M13.07).

FR-M09.02-08. `count` shall be converted into `adjust_in` or `adjust_out` of the difference between the counted quantity and the store balance at server processing time; the line keeps `counted_qty_base`, `book_qty_base` (the balance used) and the difference as its quantity. If that difference differs from the one shown on the phone, the voucher is flagged `count_recomputed` (MSG-M09.02-07). When the phone already sees no difference, nothing is saved and MSG-M09.02-06 is shown; when only the server sees no difference, the line is stored with quantity 0 and no movement or entry.

FR-M09.02-09. Reason shall be required for every kind except `transfer`.

FR-M09.02-10. A voucher of type `stock_adjustment` or `opening_balance` shall be reversed only as a whole, with a reason of 10–250 characters, dated by BR-POST-04; an online reversal that would make stock negative is refused (BR-POST-06).

FR-M09.02-11. The item detail shall show the movement history of an item, newest first, with type, voucher number, store, quantity in and out, and running balance.

FR-M09.02-12. Every movement shall carry `occurred_on` = voucher date, `device_time` and `server_time` (§3.0.8).

FR-M09.02-13. Other modules shall move stock only through `StockService` (architecture test); the movement types they may use are listed in BR-M09.02-02.

**4. Business rules**

BR-M09.02-01. Manual kinds and their movements:

| Kind | Movement rows | Posting (BR-M09.02-03) |
|---|---|---|
| `transfer` | `transfer_out` −q in from-store, `transfer_in` +q in to-store | None |
| `adjust_in` | `adjust_in` +q | Dr stock account / Cr 5910 |
| `adjust_out` | `adjust_out` −q | Dr 5910 / Cr stock account |
| `damage` | `damage_out` −q | Dr 5230 / Cr stock account |
| `count` | becomes `adjust_in` or `adjust_out` of the difference | as above |

BR-M09.02-02. Movement types used by other modules through `StockService`: `purchase_in`, `purchase_return_out` (M11), `sale_out`, `sale_return_in` (M12), `harvest_in` (M08), `consume_out` (M06.03), `own_use_out`, `seed_keep_out`, `seed_keep_in`, `landlord_share_out`, `donation_out`, `damage_out` (spoilage) (M08.05), `opening` (M09.01, M13.08), `reversal` (any). Each caller supplies its own posting lines; `StockService` returns the cost of each out movement for them.

BR-M09.02-03. The stock account is chosen by item type (BR-M13.07-03): produce 1210, inputs 1200, other goods 1220.

BR-M09.02-04. Count example (sample): after the damage in section 5, ব্রি ধান ২৮ in "বাড়ি" is 720.000 kg on the server. The manager counts 710 kg ("১৭ মণ ৩০ কেজি"). The server makes `adjust_out` 10.000 kg at ৳30.0000 = ৳300.00 (Dr 5910 / Cr 1210).

BR-M09.02-05. Shortage example: two phones offline each record damage of 500 kg from 720 kg. The first arrives: 220 kg left. The second arrives: accepted, balance −280 kg, `shortage = true`, voucher flagged; the owner sees MSG-M09.02-05 and is asked to count. The next in-movement revalues the shortage (BR-M13.07-09).

BR-M09.02-06. The display of a negative balance is "−৭ মণ" in red with the word "ঘাটতি" (colour is not the only signal, FR-UI-09).

**5. Ledger and stock effect**

Damage of 2 মণ (80.000 kg) ব্রি ধান ২৮ at the average ৳30.0000, 05/12/2026, voucher SA-26-K7Q2-0001:

| Account | Debit | Credit | Dimensions |
|---|---|---|---|
| 5230 নষ্ট ও ক্ষতি / Spoilage and loss | 2,400.00 | | `operation_id` if given |
| 1210 ফসল মজুদ / Produce stock | | 2,400.00 | — |
| **Total** | **2,400.00** | **2,400.00** | |

| Item | Store | movement_type | qty_base | unit_cost | total_cost |
|---|---|---|---|---|---|
| ব্রি ধান ২৮ | বাড়ি | `damage_out` | −80.000 | 30.0000 | −2,400.00 |

Count difference of BR-M09.02-04: Dr 5910 মজুদ মেলানো ৳300.00 / Cr 1210 ৳300.00; totals ৳300.00 each; movement `adjust_out` −10.000 kg at 30.0000, −300.00.

Adjust in of 1 বস্তা (50.000 kg) ইউরিয়া found at the average ৳27.0000: Dr 1200 ৳1,350.00 / Cr 5910 ৳1,350.00; totals ৳1,350.00 each; movement `adjust_in` +50.000 kg at 27.0000, +1,350.00.

Transfer of 400.000 kg ব্রি ধান ২৮ from "বাড়ি" to "হাটের গুদাম": no ledger entry; movements `transfer_out` −400.000 and `transfer_in` +400.000, both at 30.0000 (∓12,000.00), same `transfer_group_id`. The item value stays ৳21,300.00 after the damage and count.

**6. Status flow** (`vouchers.status` for `stock_adjustment`)

| From | To | Who | Condition | Side effects |
|---|---|---|---|---|
| (new) | `posted` | O, M | Valid; online: stock enough and date after lock date | Movements, balances, costs, entry |
| `posted` | `reversed` | `core.inventory.movement.reverse` | Reason; online: not making stock negative | Reversal entry; opposite movements at original cost |

**7. Permissions**

| Key | Label (BN / EN) | Owner | Manager | Data entry | Viewer |
|---|---|---|---|---|---|
| `core.inventory.movement.create` | মজুদ সরানো ও সমন্বয় / Transfer and adjust stock | ✓ | ✓ | — | — |
| `core.inventory.movement.reverse` | মজুদ সমন্বয় বাতিল / Reverse stock adjustments | ✓ | ✓ | — | — |

The movement history uses `core.inventory.stock.view`. Data entry has no adjustment right (§2.3, "no adjust").

**8. Messages**

| ID | Key | Bangla | English |
|---|---|---|---|
| MSG-M09.02-01 | `core.inventory.movement.saved` | {kind} সংরক্ষিত: {item} {qty} | {kind} saved: {item} {qty} |
| MSG-M09.02-02 | `core.inventory.movement.reason_required` | কেন হলো, সংক্ষেপে লিখুন (৫–২০০ অক্ষর) | Write briefly why (5–200 characters) |
| MSG-M09.02-03 | `core.inventory.movement.same_store` | একই গুদাম থেকে একই গুদামে সরানো যায় না | You cannot move stock to the same store |
| MSG-M09.02-04 | `core.inventory.movement.cost_required` | এই পণ্যের আগের দাম জানা নেই; প্রতি এককের দাম দিন | This item has no cost yet; enter the cost per unit |
| MSG-M09.02-05 | `core.inventory.movement.shortage` | "{item}"-এর মজুদ হিসাবের চেয়ে {qty} কম পড়েছে। গুনে মিলিয়ে নিন। | "{item}" is {qty} short of the records. Please count and correct it. |
| MSG-M09.02-06 | `core.inventory.count.no_difference` | গুনে পাওয়া পরিমাণ আর হিসাবের পরিমাণ একই; কিছু বদলাতে হবে না | The count matches the records; nothing to change |
| MSG-M09.02-07 | `core.inventory.count.recomputed` | পাঠানোর সময় মজুদ বদলে গিয়েছিল; {qty} {direction} ধরে মেলানো হয়েছে | The stock changed before this was sent; it was corrected by {qty} {direction} |
| MSG-M09.02-08 | `core.inventory.voucher.reversed` | {number} বাতিল হয়েছে; মজুদ ও হিসাব আগের মতো হয়েছে | {number} has been reversed; stock and accounts are back as before |
| MSG-M09.02-09 | `core.inventory.voucher.reverse_confirm` | {number} বাতিল করবেন? মজুদ ও হিসাব আগের অবস্থায় ফিরবে। কারণ লিখুন। | Reverse {number}? Stock and accounts return to their earlier state. Give a reason. |
| MSG-M09.02-10 | `core.inventory.movement.count_preview` | হিসাবে {book}, গুনে {counted}: {difference} | Records {book}, counted {counted}: {difference} |

**9. Edge cases**

| Category | Case | Expected behaviour |
|---|---|---|
| Empty data | Adjust in for an item never in stock and with no cost | The cost field becomes required (MSG-M09.02-04) |
| Duplicates | The same damage op is sent twice | Replayed by `op_id` (FR-ID-03); one voucher, one set of movements |
| Duplicates | Two identical damage entries saved a minute apart on purpose | Both stand; M25.03 may flag `possible_duplicate` for review (BR-M25.03-04) |
| Deleting a referenced record | The from-store is archived on the web while a phone offline transfers out of it | The transfer applies (posted records are never refused for an archived store); the store shows a balance again and may need another transfer |
| Cancellation | The user closes PG-A33 after entering the count | Nothing saved; no draft for movements [PROPOSED] |
| Concurrency | Two managers online damage 500 kg each from 720 kg at the same moment | Row locks serialize: the first succeeds; the second returns `INSUFFICIENT_STOCK` (220 kg left) |
| 7 days offline | A phone offline 7 days makes 30 movements while sales from another phone emptied the store | All 30 accepted; out movements beyond the balance carry `shortage`; the owner gets MSG-M09.02-05 once per item |
| Module disabled | `core.inventory` switched off while held ops exist | Ops held (BR-M25.01-06); allowed only if no switched-on module depends on it |
| Permission removed | A data-entry user tries an adjustment through the API | `FORBIDDEN` |
| Closed period | A damage dated before the lock date arrives through sync | Applied; entry posted on the day after the lock date, `posted_late` (BR-POST-08) |
| Closed period | Reversal of an opening voucher dated before the lock date | Reversal dated the day after the lock date (BR-POST-04) |
| Mixed digits | Counted quantity "১৭ মণ ৩০ কেজি" typed as two fields | Converted to 710.000 kg |
| Very large values | Quantity 99,999,999,999.999 kg damage online | `INSUFFICIENT_STOCK` (validation passes, stock check fails) |

**10. API**

```
POST /businesses/{b}/stock/adjustments                       core.inventory.movement.create
→ { "id": "0193f3…v07", "kind": "damage", "voucher_date": "2026-12-05", "item_id": "…i28",
    "stock_location_id": "…s01", "qty": "2", "unit_id": "…maund", "reason": "বৃষ্টিতে ভিজে পচে গেছে" }
← 201 { "id": "0193f3…v07", "number": "SA-26-K7Q2-0001", "voucher_type": "stock_adjustment", "total": "2400.00",
        "movements": [ { "movement_type": "damage_out", "qty_base": "-80.000", "unit_cost": "30.0000", "total_cost": "-2400.00" } ],
        "flags": [], "ledger_entry_id": "…e07" }
Errors: INSUFFICIENT_STOCK (online), PERIOD_LOCKED, VALIDATION_FAILED, FORBIDDEN, MODULE_DISABLED

POST /businesses/{b}/vouchers/{id}/reverse                   key of the voucher type: core.inventory.movement.reverse, core.inventory.opening.reverse, agri.harvest.harvest.reverse (type harvest, M08.01); Part 3b gives the other agriculture types
→ { "reason": "ভুল পণ্য বাছাই করা হয়েছিল" }
← 200 { "id": "0193f3…v07", "status": "reversed", "reversal_entry_id": "…e08", "reversal_date": "2026-12-05" }
← 202 (owner approval on and the caller is not the owner, FR-M13.12-15) { "id": "0193f3…v07", "status": "posted", "reversal_request": { "id": "…q01", "kind": "reverse", "status": "pending" } }
Errors: INVALID_TRANSITION (already reversed), INSUFFICIENT_STOCK, VALIDATION_FAILED (reason), FORBIDDEN

GET /businesses/{b}/stock/{item_id}/movements?from=2026-12-01&to=2026-12-31   core.inventory.stock.view
← 200 [ { "occurred_on": "2026-12-05", "movement_type": "damage_out", "number": "SA-26-K7Q2-0001",
          "store": "বাড়ি", "qty_base": "-80.000", "balance_after": "720.000", "shortage": false } ]
```

Sync: entity `voucher` (actions `create`, `reverse`) for types `stock_adjustment` and `opening_balance` (reverse only, since opening is online). Movements and balances come back in the pull (M25.05).

Internal contract:

```php
interface StockService
{
    /** @param StockLine[] $lines  item, store, signed qty_base, movement type, unit cost for in-lines (null = average) */
    public function move(StockRequest $request, array $lines): StockResult;   // returns costed movements and shortage flags
    public function reverse(string $voucherId, string $reason): StockResult;   // opposite rows at original unit cost
}
```

**11. Audit events:** `core.inventory.adjustment.posted` (kind, item, store, qty, value, reason), `core.inventory.adjustment.reversed`, `core.inventory.shortage.flagged` (item, store, balance after).

**12. AI:** No in MS2.

**13. Acceptance criteria**

AC-M09.02-01. Given 800.000 kg ব্রি ধান ২৮ at ৳30.0000 in "বাড়ি", when রহিম records damage of 2 মণ, then a movement −80.000 kg at 30.0000 exists, the balance is 720.000 kg, and the entry is Dr 5230 ৳2,400.00 / Cr 1210 ৳2,400.00.

AC-M09.02-02 (negative). Given 720.000 kg online, when a manager saves damage of 800 kg online, then `INSUFFICIENT_STOCK` is returned with balance 720.000 and nothing is saved.

AC-M09.02-03 (offline). Given two phones offline each recording damage of 500 kg from 720 kg, when both sync, then both are applied, the second movement has `shortage = true`, the balance is −280.000 kg, and the owner receives MSG-M09.02-05.

AC-M09.02-04. Given 720.000 kg on the server and a count of 710 kg, when the manager saves the count, then one `adjust_out` of 10.000 kg at ৳300.00 is posted (Dr 5910 / Cr 1210).

AC-M09.02-05. Given 720.000 kg ব্রি ধান ২৮ in "বাড়ি" and none in "হাটের গুদাম", when a transfer of 400.000 kg between them is saved, then two movements share one `transfer_group_id`, the store balances are 320.000 and 400.000 kg, no ledger entry exists, and the item value is unchanged.

AC-M09.02-06 (negative). Given SA-26-K7Q2-0001 is already reversed, when it is reversed again, then `INVALID_TRANSITION` is returned.

---

## 3.12 M13 · Accounting & Finance (`core.ledger`) — MS2 part

| Item | Value |
|---|---|
| Release and milestone | R1 · MS2 (M13.07). M13.02–M13.06, M13.08, M13.09 and M13.12 are MS3 (Part 4). |
| Actors | System (every stock movement and harvest is costed here); Owner and accountant read the results |
| Depends on | M13.11 (posting), M09.02 (stock service), M41.01 (operations) |
| Tables | `item_costs` (with `value_on_hand`, addition), `stock_movements`, `cost_adjustments` (new), `ledger_entries`, `ledger_lines` |

### M13.07 · Stock valuation and crop costing rules

**M13.07 · Stock valuation and crop costing rules · MS2 · Core · M13 (`core.ledger`) · depends on M13.11, M09.02, M41.01 · tables `item_costs`, `stock_movements`, `cost_adjustments` (new), `ledger_entries`, `ledger_lines`, `operations` · no entity type**

**1. Description and user story**

One costing engine values every stock movement and every harvest, for every vertical. Stock is valued at a moving weighted average per item and business. Inputs bought are stock, not expense; when used on a crop cycle their cost goes to that cycle once. A harvest moves the cycle's cost into produce stock: an estimate at each harvest, made final when the cycle is completed. Shortages from offline entries are corrected when stock comes in. A nightly check proves that stock values equal the stock accounts. All of it is [PROPOSED-G4]: the accountant approves it at gate G4 (OI-04, OI-62).

As a farmer, I want to know what each মণ of my paddy really cost me so that I know whether selling at ৳1,250.00 per মণ is a profit.

As the accountant, I want the stock accounts in the ledger to equal the value of the stock so that the balance sheet is right.

**2. Input fields:** none on a screen. The engine's inputs come from the stock service and the posting requests:

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `item_id` | — | uuid | Y | Stocked item of the business | — | — | `item_costs.item_id` | N (server only) |
| `qty_base` | — | quantity | Y | Signed, ≠ 0 | — | — | `stock_movements.qty_base` | N |
| `in_unit_cost` | — | rate | Y for in-movements with a known cost (purchase, opening, adjust in with entered cost) | ≥ 0, 4 decimals | — | — | `stock_movements.unit_cost` | N |
| `operation_id` | — | uuid | Y for harvest and cost true-up | Operation of the business | — | — | `cost_adjustments.operation_id`, ledger lines | N |

**3. Workflow and functional requirements**

1. Every in-movement adds its quantity and value to `item_costs`; every out-movement is costed at the current average and removes that value (BR-M13.07-01, -02).
2. The movement's `total_cost` is the amount used in the posting lines of the calling voucher, so the stock accounts move by exactly the movement values.
3. At each harvest, the harvest voucher (M08.01, Part 3b) asks the engine for the estimated cost of the harvested quantity (BR-M13.07-07).
4. When a crop cycle becomes `completed`, the engine computes the true-up (BR-M13.07-08), writes a `cost_adjustments` row and posts it through M13.11 with source type `cost_allocation`.
5. When an in-movement arrives while the balance is negative, the engine revalues the shortage (BR-M13.07-09) with another `cost_adjustments` row.
6. Nightly at 02:30 Asia/Dhaka, with the ledger integrity check (M13.11), the engine compares item values with the stock accounts (BR-M13.07-11).

FR-M13.07-01. The system shall value stock by moving weighted average per (business, item), across all stores and lots, in server processing order [PROPOSED-G4, OI-04].

FR-M13.07-02. `item_costs` shall hold `qty_on_hand`, `value_on_hand` and `avg_unit_cost`; the average shall always be `value_on_hand ÷ qty_on_hand` rounded to 4 decimals when the quantity is positive.

FR-M13.07-03. An out-movement shall cost round₂(|qty| × average); if it takes the quantity on hand to exactly zero, it shall take the whole remaining value (BR-M13.07-02).

FR-M13.07-04. The stock account of a movement shall follow the item type (BR-M13.07-03); the expense account of input use shall follow the item category (BR-M13.07-04).

FR-M13.07-05. A crop cycle's production cost shall be the sum, over ledger lines with its `operation_id`, of debit minus credit on the production-cost accounts of BR-M13.07-06.

FR-M13.07-06. A harvest of the cycle's own crop shall move an estimated cost into produce stock: Dr the stock account, Cr 5900 Crop cost moved to stock, both with the cycle's `operation_id` (BR-M13.07-07).

FR-M13.07-07. On cycle completion the system shall post a true-up of the cost not yet moved, limited to the share still in stock (BR-M13.07-08), at most once per completion.

FR-M13.07-08. If a completed cycle is reopened, its true-up shall be reversed in the same transaction, and computed again at the next completion.

FR-M13.07-09. A harvest of an item that is not the cycle's crop (for example straw) shall be valued at zero cost [PROPOSED, OI-63].

FR-M13.07-10. An in-movement arriving while the quantity on hand is zero or negative shall revalue the shortage (BR-M13.07-09); the new average equals the in unit cost (Part 1 BR-STK-01).

FR-M13.07-11. A reversal movement shall use the unit cost of the movement it reverses, not the current average (BR-M13.07-10).

FR-M13.07-12. The nightly check shall compare Σ `value_on_hand` per stock account with the ledger balance of 1200, 1210 and 1220, record the result in `job_runs`, and raise NTF-10 for any difference.

FR-M13.07-13. Every cost adjustment shall be stored in `cost_adjustments` with its calculation inputs, so a reviewer can redo the arithmetic.

FR-M13.07-14. Costing shall run only on the server; the phone shows values from the last pull and marks unsent effects "আনুমানিক" (Plan offline and AI rules).

**4. Business rules**

BR-M13.07-01. Moving average with explicit value [PROPOSED-G4]. Worked example (sample, ইউরিয়া):

| Step | Movement | Qty after | Value after | Average after |
|---|---|---|---|---|
| 1 | Opening +100 kg at 27.0000 | 100.000 | 2,700.00 | 27.0000 |
| 2 | Purchase +50 kg at 30.0000 (৳1,500.00) | 150.000 | 4,200.00 | 28.0000 |
| 3 | Input use −60 kg: round₂(60 × 28.0000) = 1,680.00 | 90.000 | 2,520.00 | 28.0000 |

BR-M13.07-02. Zero-out rule: the movement that empties the item takes the whole remaining value. Example (sample): 3,000.000 kg of an item worth ৳1,000.00 (average round₄(1,000.00 ÷ 3,000) = 0.3333). Taking out all 3,000 kg at the average would cost round₂(3,000 × 0.3333) = ৳999.90 and leave ৳0.10 with no stock. Because this movement empties the item, it costs ৳1,000.00 and the item value becomes exactly ৳0.00.

BR-M13.07-03. Stock account by item type:

| item_type | Stock account |
|---|---|
| `crop`, `crop_variety` | 1210 ফসল মজুদ |
| `input` | 1200 উপকরণ মজুদ |
| `goods` | 1220 অন্যান্য মজুদ |
| `service` | Not stocked |

BR-M13.07-04. Expense account for input use (M06.03, Part 4) by product category: `seed` 5100, `fertilizer` 5110, `pesticide` 5120, `fuel` 5180, `spare` 5190, `packaging` 5290, `other` 5290; a crop item used as seed 5100.

BR-M13.07-05. Accounts for other movements: own use 3020 Owner drawings; seed kept Dr 1200 (seed item) / Cr 1210; landlord share 5175; donation 5240; damage 5230; adjust in and out 5910; opening 3030; sale cost 5010 (Part 1 §5.6).

BR-M13.07-06. Production-cost accounts of a crop cycle: every account of type `expense` and subtype `expense`, including custom headings 5300–5899, except 5175 Landlord share, 5230 Spoilage, 5240 Donation, 5910 Stock count difference and 5920 Cash count difference. Accounts of subtype `cogs` (5010) and `contra_expense` (5900) are never production cost. Reason: 5175, 5230, 5240 and 5910 happen to the harvest after it exists, so counting them would move cost in a circle; 5920 records a difference found when cash is counted, which is no cost of growing a crop, and it never carries an `operation_id` (BR-M13.02-06, OI-117).

BR-M13.07-07. Harvest estimate. For a harvest of quantity h of the cycle's crop:

estimate = round₂((C − M) × h ÷ max(P − H, h))

where C = production cost to date, M = cost already moved to stock for this cycle, P = the cycle's `planned_qty` (base unit), H = quantity harvested before this harvest. If `planned_qty` is empty, the denominator is h (all cost to date is moved). When C − M ≤ 0 the estimate is ৳0.00, because a voucher line amount cannot be negative; the true-up at completion handles a negative R (BR-M13.07-08, M08.01) [PROPOSED-G4]. Worked example (sample, cycle CC-26-K7Q2-0003 "আমন ২০২৬ – উত্তরের জমি", planned 2,400.000 kg = 60 মণ):

| Harvest | Date | C | M | H | h | Denominator | Estimate | Unit cost |
|---|---|---|---|---|---|---|---|---|
| 1 | 20/11/2026 | 36,000.00 | 0.00 | 0.000 | 1,600.000 kg | max(2,400 − 0, 1,600) = 2,400 | 36,000.00 × 1,600 ÷ 2,400 = ৳24,000.00 | 15.0000 / kg |
| 2 | 28/11/2026 | 37,500.00 (৳1,500.00 more wages) | 24,000.00 | 1,600.000 | 900.000 kg | max(2,400 − 1,600, 900) = 900 | 13,500.00 × 900 ÷ 900 = ৳13,500.00 | 15.0000 / kg |

BR-M13.07-08. True-up at completion. R = C − M at completion. The part moved to stock = round₂(R × min(1, Q ÷ H_total)), where Q = the item's quantity on hand at completion and H_total = the cycle's total harvested quantity. From MS3, Q is the balance of the cycle's own lots of the item; it stays the item's quantity on hand only when the cycle's harvests of the item have no lots (FR-M08.02-14) [PROPOSED-G4]. The rest of R stays as cycle expense, which is already in the cycle's profit. When H_total = 0 (a cycle completed with no harvest) the part moved to stock is ৳0.00 and no entry is made; the whole remaining cost stays as cycle expense (M06.01) [PROPOSED-G4]. Worked example: on 05/12/2026 the cycle above is completed after ৳600.00 transport (5200) was posted on 02/12/2026. C = 38,100.00, M = 37,500.00, R = 600.00. Q = 1,700.000 kg (800 kg were sold), H_total = 2,500.000 kg. Moved = round₂(600.00 × 1,700 ÷ 2,500) = ৳408.00. The remaining ৳192.00 stays on the cycle as transport expense. A negative R (for example an expense of the cycle reversed after harvest) is handled the same way with the signs swapped.

BR-M13.07-09. Shortage revaluation. When quantity on hand is −q with value −V and an in-movement of Q at unit cost c arrives: the shortage is refilled at c, the difference D = round₂(q × c) − V is posted Dr 5910 / Cr stock account (or the reverse when negative), and the item ends with Q − q at average c. Worked example (sample, ইউরিয়া): on hand 10 kg worth ৳270.00 (27.0000). An offline input use of 15 kg arrives: cost round₂(15 × 27.0000) = ৳405.00 → −5 kg, −৳135.00. A purchase of 50 kg at 28.0000 (৳1,400.00) then arrives: D = 5 × 28.0000 − 135.00 = ৳5.00 → Dr 5910 ৳5.00 / Cr 1200 ৳5.00. After: 45 kg, value −135.00 + 1,400.00 − 5.00 = ৳1,260.00, average 28.0000.

BR-M13.07-10. Reversal costing: a reversal movement uses the original movement's unit cost, so the reversal entry is the exact mirror of the original. Example: reversing the damage of M09.02 returns +80.000 kg at 30.0000 = ৳2,400.00 even if the average has since become 31.0000; the new average is recomputed from value and quantity.

BR-M13.07-11. Reconciliation: for each business and each of 1200, 1210, 1220: Σ `value_on_hand` of items mapped to that account = ledger balance (debit − credit) of that account up to now. Any difference ≠ ৳0.00 is a defect, reported to admins (NTF-10), never auto-corrected.

**5. Ledger and stock effect**

Harvest 1 of BR-M13.07-07 (posted by the harvest voucher, Part 3b):

| Account | Debit | Credit | Dimensions |
|---|---|---|---|
| 1210 ফসল মজুদ / Produce stock | 24,000.00 | | `operation_id` CC-26-K7Q2-0003 |
| 5900 ফসলের খরচ মজুদে গেল / Crop cost moved to stock | | 24,000.00 | `operation_id` CC-26-K7Q2-0003 |
| **Total** | **24,000.00** | **24,000.00** | |

Stock movement: `harvest_in` +1,600.000 kg ব্রি ধান ৪৯ (the cycle's variety) at 15.0000, +24,000.00.

True-up of BR-M13.07-08 (source type `cost_allocation`, source = `cost_adjustments` row, kind `harvest_true_up`, dated 05/12/2026):

| Account | Debit | Credit | Dimensions |
|---|---|---|---|
| 1210 ফসল মজুদ / Produce stock | 408.00 | | `operation_id` CC-26-K7Q2-0003 |
| 5900 ফসলের খরচ মজুদে গেল / Crop cost moved to stock | | 408.00 | `operation_id` CC-26-K7Q2-0003 |
| **Total** | **408.00** | **408.00** | |

No movement row: the quantity does not change; `item_costs.value_on_hand` rises by ৳408.00.

Shortage revaluation of BR-M13.07-09 (kind `shortage_revaluation`): Dr 5910 ৳5.00 / Cr 1200 ৳5.00; totals ৳5.00 each; no movement row.

**6. Status flow** (`cost_adjustments`)

| From | To | Who | Condition | Side effects |
|---|---|---|---|---|
| (new) | `posted` | System | Cycle completed, or shortage refilled | Entry through M13.11 |
| `posted` | `reversed` | System | The cycle is reopened (true-up only) | Reversal entry; value removed from `item_costs` |

**7. Permissions:** None new. Cost figures are shown with `core.ledger.ledger.view` (Part 2b); stock values with `core.inventory.stock.view`.

**8. Messages**

| ID | Key | Bangla | English |
|---|---|---|---|
| MSG-M13.07-01 | `core.ledger.costing.estimate_note` | ফসল তোলার সময়ের খরচ আনুমানিক; চক্র শেষ হলে চূড়ান্ত হবে | The cost at harvest is an estimate; it becomes final when the cycle is completed |
| MSG-M13.07-02 | `core.ledger.costing.true_up_posted` | "{cycle}"-এর বাকি খরচ ৳{amount} মজুদের দামে যোগ হয়েছে | The remaining cost of "{cycle}", ৳{amount}, has been added to the stock value |
| MSG-M13.07-03 | `core.ledger.costing.shortage_revalued` | "{item}"-এর ঘাটতি মেলাতে ৳{amount} মজুদ মেলানো খাতে গেছে | ৳{amount} went to stock count difference to settle the shortage of "{item}" |
| MSG-M13.07-04 | `core.ledger.costing.reconcile_mismatch` | {business}: মজুদের দাম ৳{stock}, খাতায় ৳{ledger}; পার্থক্য ৳{difference} | {business}: stock value ৳{stock}, ledger ৳{ledger}; difference ৳{difference} |
| MSG-M13.07-05 | `core.ledger.costing.byproduct_zero` | "{item}" এই চক্রের মূল ফসল নয়; এর খরচ শূন্য ধরা হয়েছে | "{item}" is not the main crop of this cycle; its cost is taken as zero |
| MSG-M13.07-06 | `core.ledger.costing.true_up_reversed` | "{cycle}" আবার চালু হওয়ায় শেষের খরচ-সমন্বয় বাতিল হয়েছে | "{cycle}" was reopened, so its final cost adjustment was reversed |

**9. Edge cases**

| Category | Case | Expected behaviour |
|---|---|---|
| Empty data | A cycle completed with no harvest (abandoned or failed crop) | No cost moved; the whole cost stays as cycle expense; no true-up row |
| Duplicates | The completion request is sent twice | One true-up: `cost_adjustments` is UNIQUE (operation_id, kind, completion_seq) |
| Deleting a referenced record | A purchase that filled a shortage is reversed | The reversal uses the purchase's own costs; the shortage revaluation stays (it was a separate posted event) and the next count corrects any difference |
| Cancellation | The owner cancels "চক্র শেষ" on the confirmation dialog | No status change, no true-up |
| Concurrency | Two harvests of the same cycle are processed at the same moment | The operation row is locked `FOR UPDATE` while C, M and H are read, so the second sees the first |
| 7 days offline | A harvest made offline on day 1 arrives after wages made on day 3 were already posted | The estimate uses C at processing time (including day-3 wages); the result differs from what the phone showed; the voucher shows MSG-M13.07-01 |
| Module disabled | `agri.harvest` switched off after harvests were posted | Moved cost and stock stay; completion true-up still runs from `agri.crop_cycle` |
| Permission removed | — | N/A: the engine runs as the system inside postings the user was allowed to make |
| Closed period | Completion on 05/12/2026 with the lock date 30/11/2026 | True-up dated 05/12/2026; if the completion date were in the locked period, the true-up would be dated the day after the lock date (BR-POST-04 rule applied to system postings, Part 2b BR-M13.11-04) |
| Mixed digits | — | N/A: no user input |
| Very large values | 100,000 movements of one item in one day | Each locks the `item_costs` row briefly; the average never loses precision because value is kept to 2 decimals and quantity to 3 |

**10. API** (internal contract; no HTTP endpoint)

```php
interface CostingService
{
    public function costOut(string $businessId, string $itemId, string $qtyBase): CostedMovement;   // average or zero-out
    public function addIn(string $businessId, string $itemId, string $qtyBase, string $unitCost): CostedMovement; // may return a shortage revaluation
    public function harvestEstimate(string $operationId, string $itemId, string $qtyBase): string;  // BR-M13.07-07, money
    public function completeCycle(string $operationId, string $completedOn): ?CostAdjustment;       // BR-M13.07-08
    public function reopenCycle(string $operationId): void;                                          // reverses the true-up
}
```

Cost figures appear in existing reads: `GET /businesses/{b}/stock` (value, average) and the crop-cycle detail (Part 3b).

**11. Audit events:** `core.ledger.costing.true_up_posted`, `core.ledger.costing.true_up_reversed`, `core.ledger.costing.shortage_revalued` (actor `system`; inputs and result).

**12. AI:** No.

**13. Acceptance criteria**

AC-M13.07-01. Given ইউরিয়া 100 kg at 27.0000, when 50 kg are bought at 30.0000 and 60 kg are used, then the use costs ৳1,680.00 and `item_costs` shows 90.000 kg, ৳2,520.00, 28.0000.

AC-M13.07-02. Given cycle CC-26-K7Q2-0003 with cost ৳36,000.00 and planned 2,400 kg, when 1,600 kg are harvested, then the harvest entry is Dr 1210 ৳24,000.00 / Cr 5900 ৳24,000.00 with the cycle's `operation_id`.

AC-M13.07-03. Given the state of BR-M13.07-08, when the cycle is completed on 05/12/2026, then one `cost_adjustments` row of ৳408.00 exists and its entry is Dr 1210 / Cr 5900 ৳408.00 with the cycle's `operation_id`.

AC-M13.07-04 (negative). Given the completion of AC-M13.07-03 was already processed, when the same completion request is replayed, then no second true-up is posted.

AC-M13.07-05 (offline). Given ইউরিয়া at 10 kg (৳270.00) and an offline use of 15 kg, when the use and then a purchase of 50 kg at 28.0000 are processed, then Dr 5910 / Cr 1200 ৳5.00 is posted and the item shows 45.000 kg, ৳1,260.00, 28.0000.

AC-M13.07-06 (negative). Given the item values and the 1210 balance differ by ৳0.01 because of a defect, when the nightly check runs, then `job_runs` records the difference and NTF-10 is raised; no correcting entry is posted.

---

## 3.13 M22 · Notification (`core.notification`) — MS2 part

| Item | Value |
|---|---|
| Release and milestone | R1 · MS2 (M22.02, M22.03). M22.01 (SMS and OTP) is MS1 (Part 2b). M22.04–M22.06 are R2. |
| Actors | Every app user (inbox, preferences); System (sends); Super and Content admins (templates, §2.4) |
| Depends on | M22.01 (templates table, SMS sender), M02.03 (membership), M31.04 (module check), M26.06 (lock-screen rule FR-M26.06-10) |
| Tables | System: `notifications` (channels `push`, `in_app`), `notification_templates`, `notification_preferences`, `user_devices.push_token` |
| Connectivity | Server sends; the phone shows the inbox from its cached copy offline and shows task reminders from pulled data (M41.03) |
| Switch off | Never (always on, §2.2) |

**Settings used by M22.02 and M22.03** (all [PROPOSED])

| `platform_settings` key | Value | Note |
|---|---|---|
| `push.provider` | `fcm` | Firebase Cloud Messaging HTTP v1 |
| `push.quiet_hours` | `22:00`–`07:00` Asia/Dhaka | Non-urgent pushes wait until the end (BR-M22.02-04) |
| `push.reminder_time` | `07:00` | Time of the daily task reminder (M41.03) |
| `push.max_per_user_per_day` | 10 | Non-urgent pushes per user per Dhaka day; the rest stay in the inbox (BR-M22.02-05) |
| `notifications.inbox_cache` | 200 | Latest in-app items kept on the phone per business |
| `notifications.test_recipients` | App user IDs and mobile hashes for template test sends | M22.03 |

### M22.02 · Push and in-app notification

**M22.02 · Push and in-app notification · MS2 · Core · M22 (`core.notification`) · depends on M22.01, M02.03, M31.04, M26.06 · tables `notifications`, `notification_templates`, `notification_preferences`, `user_devices` · no entity type**

**1. Description and user story**

One service, `Notifier`, sends every in-app and push notification of the platform. A feature raises an event (an NTF ID, a business, an audience and variables). The service finds who should get it, applies each person's preferences, quiet hours and daily limit, writes one in-app row per person, and sends one push per person to every active device through FCM. The phone's lock screen shows only a short text without amounts, names or numbers; the full text is fetched after the app is opened and unlocked. The inbox (PG-A65, bell icon in the app header) lists the notifications of every business the user belongs to, marks them read, and opens the record they are about.

As a farmer, I want my phone to remind me in the morning that the urea top dressing is due so that I do not miss it. Example (sample): at 07:00 on 15/12/2026 রহিম's lock screen shows "হিসাবডালি: আজ ২টি কাজ দেখার আছে"; after opening the app he sees "পুকুর পাড়ের জমি: ইউরিয়া দিন ও মাটি তুলুন, আলু রবি ২০২৬" and taps it to open the activity form, prefilled.

As an owner, I want to be told when stock went short after a staff phone synced so that I count it before selling more.

**2. Input fields**

`NotificationEvent` (built by the calling feature; never by a phone):

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `ntf_id` | — | string | Y | A catalogued ID (NTF-01 to NTF-38, Part 6 §7) | — | — | `notifications.ntf_id` (addition) | N (server only) |
| `template_key` | — | string | Y | Active templates exist for channel `in_app` (and `push` if pushed) in `bn` | — | — | `notifications.template_key` | N |
| `business_id` | — | uuid | N | Business exists; NULL for platform events (NTF-12) and for NTF-05 to a removed member (FR-NTF-09) | — | — | `notifications.business_id` | N |
| `module_key` | — | string | Y | A module key; must be on for the business, except `core.*` always-on modules | — | — | Used for the filter only | N |
| `audience` | — | object | Y | One of `{ "user_ids": [...] }`, `{ "permission": "<key>" }`, `{ "role": "owner" }` | — | — | Resolved to users at send time | N |
| `group_key` | — | enum | Y | `reminders`, `stock`, `team`, `system`, `security` | From the NTF catalogue | — | `notifications.group_key` (addition) | N |
| `urgent` | — | bool | N | Only NTF IDs marked urgent in the catalogue (security, suspension) | false | — | Bypasses quiet hours and the daily limit | N |
| `variables` | — | object | Y | Every variable the templates declare | — | — | `notifications.payload` | N |
| `subject` | — | object | N | `{ "type": "operation", "id": "…" }` with a screen key from M31.05 | — | — | `notifications.subject_type`, `subject_id`, `route` (additions) | N |
| `dedupe_subject` | — | string | N | ≤ 80 characters, for example the occurrence ID | — | — | Part of `dedupe_key` (BR-M22.02-03) | N |

Inbox filters (PG-A65, tab "নোটিফিকেশন"):

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `business_id` | ব্যবসা / Business | select | N | A business of the user, or all | All | — | Query only | Y (cached items) |
| `unread` | শুধু না-পড়া / Unread only | bool | N | `true` or `false` only (`1` or `0` in the query string); anything else is refused with `VALIDATION_FAILED` naming the field [PROPOSED] | false | — | Query only | Y |

**3. Workflow and functional requirements**

Sending:

1. A feature calls `Notifier::notify(event)` after its transaction commits (never inside it).
2. A queued job (`notify` queue) resolves the audience: active members of the business whose role holds the permission, or the named users; members removed from the business, and users who cannot see the module, are left out. The one exception is NTF-05 (removed from a business), which goes to the named removed user and is stored with `business_id` NULL (FR-NTF-09).
3. For each user it writes the `in_app` row (status `sent`) and, unless the user switched push off for the group (M22.03), a `push` row: `queued`, or `scheduled_for` the end of quiet hours, or skipped by the daily limit (BR-M22.02-04, -05).
4. The push job sends a data-only FCM message to each device of the user with a push token and not wiped. The message carries the notification ID, business ID, route and the lock-screen text (the rendered `push` template), nothing else.
5. Every push is sent with a time-to-live of 24 hours [PROPOSED]. FCM accepts → `sent` with `provider_ref`. `UNREGISTERED` or `INVALID_ARGUMENT` for a token → that device's `push_token` is cleared. Other errors are retried after 1, 5 and 15 minutes, then `failed`.

On the phone:

1. The app receives the data message, even in the background, and shows an Android notification with visibility `private`: the lock-screen (public) version is the push text; the private version is "নতুন নোটিফিকেশন" until the full text is fetched.
2. When the phone is unlocked and online, the app fetches the in-app item (`GET /me/notifications/{id}`), replaces the private text and reports `delivered`.
3. Tapping it opens the app; if the app PIN is on, the PIN screen comes first (M25.06); then the route opens. If the item belongs to another business, MSG-M22.02-08 asks to switch.
4. The inbox loads `GET /me/notifications` when online and keeps the latest 200 per business in that business's local database; offline it shows the cached items with MSG-M22.02-07.

FR-M22.02-01. Every push and in-app notification shall be sent through `Notifier`; an architecture test shall fail the build if any other class calls FCM.

FR-M22.02-02. `Notifier` shall run after the business transaction commits, in a queued job, so a rolled-back entry never notifies anyone.

FR-M22.02-03. The audience shall be resolved at send time from current memberships, roles, module switches and preferences. NTF-05 (removed from a business) shall go to the named user who was just removed, stored with `business_id` NULL (FR-NTF-09).

FR-M22.02-04. The push payload shall carry only the notification ID, business ID, route and the rendered `push` template text; it shall never carry an amount, a quantity, a person's name, a mobile number or a business name (FR-M26.06-10) [PROPOSED].

FR-M22.02-05. The app shall show pushes with Android visibility `private` and a public version, so the secure lock screen shows only the push text.

FR-M22.02-06. The system shall write exactly one in-app row and at most one push row per (user, event), enforced by `dedupe_key` (BR-M22.02-03).

FR-M22.02-07. The system shall delay non-urgent pushes during quiet hours and shall limit non-urgent pushes per user per day (BR-M22.02-04, -05); in-app rows are never delayed or limited.

FR-M22.02-08. The system shall clear a device's `push_token` when FCM reports it invalid, and the app shall send a new token whenever FCM gives one (`PUT /me/devices/current/push-token`).

FR-M22.02-09. The inbox shall show, newest first, the title, text, business name chip, time and read state, with "সব পড়া হয়েছে ধরুন" and a filter by business; the header bell shows the unread count across businesses.

FR-M22.02-10. Opening an item shall mark it read; the deep link shall pass the normal permission and module checks, and show MSG-M22.02-03 if they fail.

FR-M22.02-11. The phone shall keep the latest 200 in-app items per business in that business's local database, so a wipe of the business removes them (M25.06).

FR-M22.02-12. The app shall ask for Android's notification permission (Android 13 and later) once, after the first business is opened, with MSG-M22.02-05 first; if refused, PG-A65 shows MSG-M22.02-06.

FR-M22.02-13. Notifications shall be kept 1 year (`retention.notifications_days`, M26.06).

**4. Business rules**

BR-M22.02-01. NTF catalogue fields used here: ID, group, audience, urgent, template key, module. The MS2 entries are NTF-14 to NTF-18 (listed at the end of this part); earlier IDs keep their channels from Parts 2a and 2b.

BR-M22.02-02. Groups (as in Part 6 §7.3): `reminders` (NTF-14, NTF-18, NTF-19, NTF-20, NTF-25, NTF-26), `stock` (NTF-15, NTF-21, NTF-22), `team` (NTF-04, NTF-05, NTF-24 [PROPOSED]), `system` (NTF-06, NTF-11, NTF-12, NTF-16, NTF-17, NTF-23 [PROPOSED], NTF-27, NTF-28, NTF-32, NTF-35, NTF-36, NTF-38), `security` (NTF-01, NTF-02 [PROPOSED], NTF-03, NTF-07, NTF-13, NTF-33). Admin alerts (NTF-08, NTF-09, NTF-10, NTF-29, NTF-30, NTF-31, NTF-34, NTF-37) go to the admin panel only; the SMS of NTF-30, NTF-31 and NTF-34 to admins go through M22.01, like NTF-13.

BR-M22.02-03. `dedupe_key` = `{ntf}:{dedupe_subject}:{user_id}:{channel}`. Example: task reminders give one in-app item per occurrence and one push per user, business and day (M41.03): the in-app item of occurrence `…oc31` for রহিম is `NTF-14:…oc31:…u01:in_app`, and his push for "রহিম খামার" on 15/12/2026 is `NTF-14:…f001-2026-12-15:…u01:push`. If the reminder job runs twice, the second insert hits the unique key and nothing is sent again. This extends the Part 1 example `occ:{occurrence_id}:push`, which did not include the user and would allow only one recipient.

BR-M22.02-04. Quiet hours [PROPOSED, OI-68]: a non-urgent push raised between 22:00 and 07:00 Dhaka time gets `scheduled_for` = 07:00 that morning. Example: a shortage found at 23:10 on 14/12/2026 is pushed at 07:00 on 15/12/2026; its in-app row exists from 23:10. An urgent push (security alert, business suspended) goes at once.

BR-M22.02-05. Daily limit: after 10 non-urgent pushes to a user in one Dhaka day, further events are written in-app only. The first withheld event schedules one summary push 30 minutes later, "আজ আরও {n}টি নোটিফিকেশন app-এ আছে" (MSG-M22.02-09), where {n} is the number withheld when it is sent. At most one summary is sent per user per day.

BR-M22.02-06. Lock-screen text: the `push` template may use only variables marked `lock_safe` (M22.03). Example: lock-screen "হিসাবডালি: আজ ২টি কাজ দেখার আছে" (count only, push key `reminder.task_push`); full text after unlock "পুকুর পাড়ের জমি: ইউরিয়া দিন ও মাটি তুলুন, আলু রবি ২০২৬".

BR-M22.02-07. A user in several businesses receives each business's notifications; the chip shows the business name, never on the lock screen.

BR-M22.02-08. Offline reminders: for task reminders the app also sets local alarms from pulled schedule occurrences (M41.03). When the server push for the same business and day arrives, the app cancels its local alarm for that day, so the user sees one reminder.

**5. Ledger and stock effect:** None.

**6. Status flow** (`notifications.status` for `push`; `in_app` rows start at `sent`)

| From | To | Who | Condition | Side effects |
|---|---|---|---|---|
| (new) | `queued` | System | Push allowed now, or `scheduled_for` set | — |
| `queued` | `sent` | Push job | FCM accepted for at least one device | `sent_at`, `provider_ref` |
| `queued` | `failed` | Push job | No device with a token, or 4 attempts failed | `failure_reason` |
| `queued` | `cancelled` | System | The user left the business or the module was switched off before sending | — |
| `sent` | `delivered` | App | The app fetched the full text | — |
| `sent`, `delivered` | `read` | User | Opened the item or "সব পড়া" | `read_at` |

**7. Permissions:** No business key. Every user sees only their own notifications. The deep link checks the permission of the record it opens.

**8. Messages**

| ID | Key | Bangla | English |
|---|---|---|---|
| MSG-M22.02-01 | `core.notification.inbox.empty` | এখনো কোনো নোটিফিকেশন নেই | No notifications yet |
| MSG-M22.02-02 | `core.notification.inbox.mark_all_read` | সব পড়া হয়েছে ধরুন | Mark all as read |
| MSG-M22.02-03 | `core.notification.inbox.no_access` | এটি দেখার অনুমতি এখন আপনার নেই, বা জিনিসটি আর নেই | You no longer have access to this, or it no longer exists |
| MSG-M22.02-04 | `core.notification.push.private_placeholder` | নতুন নোটিফিকেশন | New notification |
| MSG-M22.02-05 | `core.notification.push.permission_prompt` | কাজের দিন আর মজুদের খবর সময়মতো পেতে নোটিফিকেশন চালু রাখুন | Keep notifications on to get task days and stock news on time |
| MSG-M22.02-06 | `core.notification.push.permission_denied` | ফোনে এই app-এর নোটিফিকেশন বন্ধ আছে। ফোনের Settings থেকে চালু করতে পারেন। | Notifications for this app are off on the phone. You can turn them on in the phone's settings. |
| MSG-M22.02-07 | `core.notification.inbox.offline_cached` | internet নেই; আগে নামানো নোটিফিকেশন দেখানো হচ্ছে | No internet; showing notifications downloaded earlier |
| MSG-M22.02-08 | `core.notification.inbox.switch_business` | এটি "{business}"-এর। সেই ব্যবসায় যাবেন? | This belongs to "{business}". Switch to it? |
| MSG-M22.02-09 | `core.notification.push.more_today` | আজ আরও {n}টি নোটিফিকেশন app-এ আছে | {n} more notifications today are in the app |

**9. Edge cases**

| Category | Case | Expected behaviour |
|---|---|---|
| Empty data | A new user opens PG-A65 | MSG-M22.02-01 |
| Empty data | The audience resolves to nobody (no member has the permission) | No rows; the job ends normally |
| Duplicates | The 07:00 reminder job runs twice after a restart | The second insert hits `dedupe_key`; one push per user |
| Duplicates | Two devices of the same user | One push row; FCM message to both devices; reading on one marks it read on both at the next fetch |
| Deleting a referenced record | A notification about crop cycle CC-26-K7Q2-0003, which is later deleted (never used) | The item stays; opening it shows MSG-M22.02-03 |
| Cancellation | The user removed from the business while a push is queued | Status `cancelled`; nothing is sent; the in-app row is hidden because the business is no longer theirs |
| Concurrency | The user marks all read while a new item arrives | "Mark all read" applies to items created before the request time; the new one stays unread |
| 7 days offline | The phone is offline for 7 days; 14 reminders were pushed | Pushes are sent with a time-to-live of 24 hours [PROPOSED], so old ones are dropped instead of arriving late; the local alarms (BR-M22.02-08) already showed the reminders; the inbox fills on the next fetch |
| Module disabled | `agri.crop_cycle` switched off; reminders exist | No new task reminders; queued ones become `cancelled` |
| Permission removed | A data-entry user loses `core.inventory.stock.view` | No more stock notifications; old ones open MSG-M22.02-03 |
| Closed period | — | N/A: notifications have no accounting date |
| Mixed digits | Variable `{n}` = 2 in a Bangla template | Rendered "২" (§3.0.13); English "2" |
| Very large values | A business with 50 members gets a shortage event | 50 in-app rows and up to 50 push rows in one job; fan-out in chunks of 100 users |

**10. API**

```
PUT /me/devices/current/push-token                      token
→ { "push_token": "fcm…" }
← 204

GET /me/notifications?business_id=&unread=1&cursor=&limit=30      token
← 200 { "items": [ { "id": "0193f5…n01", "ntf_id": "NTF-14", "business_id": "…f001", "business_name": "রহিম খামার",
                     "title": "আজকের কাজ", "body": "পুকুর পাড়ের জমি: ইউরিয়া দিন ও মাটি তুলুন, আলু রবি ২০২৬",
                     "route": { "screen": "activity.form", "params": { "occurrence_id": "…oc31" } },
                     "created_at": "2026-12-15T07:00:02+06:00", "read_at": null } ],
        "next_cursor": "…", "unread_count": 3 }

GET  /me/notifications/{id}                              token (also marks `delivered`)
POST /me/notifications/{id}/read                         token  ← 204
POST /me/notifications/read-all                          token
→ { "business_id": null, "before": "2026-12-15T07:05:00+06:00" }
← 200 { "marked": 3 }
Errors: NOT_FOUND (not the user's notification)
```

FCM data message (the whole payload):

```json
{ "nid": "0193f5…n01", "b": "…f001", "route": "calendar.day?date=2026-12-15", "text": "হিসাবডালি: আজ ২টি কাজ দেখার আছে" }
```

Internal contract:

```php
interface Notifier
{
    public function notify(NotificationEvent $event): void;   // queued; safe to call twice (dedupe_key)
}
```

**11. Audit events:** `core.notification.push_token.updated` (device, no token value). Single notifications are recorded in `notifications`, not in the audit log.

**12. AI:** No.

**13. Acceptance criteria**

AC-M22.02-01. Given রহিম has push on for reminders and two occurrences of "রহিম খামার" are due on 15/12/2026, when the reminder job runs at 07:00, then two `in_app` rows exist (keys `NTF-14:…oc31:…u01:in_app` and `NTF-14:…oc32:…u01:in_app`) and one `push` row with key `NTF-14:…f001-2026-12-15:…u01:push`, and the FCM payload contains only `nid`, `b`, `route` and `text` ("হিসাবডালি: আজ ২টি কাজ দেখার আছে").

AC-M22.02-02 (negative). Given the payload builder receives a push template containing a variable not marked `lock_safe`, when it renders, then rendering is refused and no push is sent (the template could not have been published, M22.03).

AC-M22.02-03 (negative). Given a manager was removed from the business at 06:59, when the 07:00 reminders run, then the manager gets no row for that business.

AC-M22.02-04. Given a shortage event at 23:10 for the owner, when it is processed, then the in-app row exists at 23:10 and the push has `scheduled_for` 07:00 next morning; a security alert at 23:10 is pushed at once.

AC-M22.02-05 (offline). Given the phone pulled an occurrence due 15/12/2026 and has been offline since 12/12/2026, when 07:00 on 15/12/2026 comes, then the app shows a local reminder; when the server push for that day arrives later, no second alert appears.

AC-M22.02-06. Given 10 non-urgent pushes were sent to a user today, when 3 more events arrive within 30 minutes, then 3 in-app rows exist and exactly one summary push says "আজ আরও ৩টি নোটিফিকেশন app-এ আছে".

---

### M22.03 · Bangla templates and notification preferences

**M22.03 · Bangla templates and notification preferences · MS2 · Core · M22 (`core.notification`) · depends on M22.01, M22.02, M24.01 · tables `notification_templates`, `notification_preferences` · no entity type**

**1. Description and user story**

Every text the platform sends (SMS, push, in-app) comes from a template with a Bangla and an English version. The keys are declared by modules in code and seeded with their first text; Super and Content admins edit the text on PG-D14, preview it with sample values, send a test, and publish a new version without a release. Every version is kept so a change can be rolled back. Users choose on PG-A65 which groups may push to their phone, for all businesses or for one; security messages cannot be switched off.

As a content admin, I want to change the reminder text from "কাজ বাকি" to "আজকের কাজ" so that farmers understand it, without waiting for an app update.

As a farmer in two businesses, I want reminders from my own farm but not from my brother's farm where I only help so that my phone stays quiet.

**2. Input fields**

Template version (PG-D14):

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `key` | টেমপ্লেট / Template key | read-only | Y | Declared by a module manifest; admins cannot create or delete keys | — | — | `notification_templates.key` | N |
| `channel` | মাধ্যম / Channel | read-only | Y | `sms`, `push`, `in_app` as declared | — | — | `channel` | N |
| `locale` | ভাষা / Language | select | Y | `bn`, `en` | `bn` | — | `locale` | N |
| `title` | শিরোনাম / Title | string | Y for `in_app` | 2–40 characters; variables allowed | — | — | `title` (addition) | N |
| `body` | লেখা / Text | text | Y | `sms`: fits `max_segments` (BR-M22.01-02, -03); `push`: ≤ 120 characters after rendering; `in_app`: ≤ 500 characters, except ≤ 2,000 characters for `security.breach_notice` and `security.breach_owner_parties` | Current version | — | `body` | N |
| `max_segments` | সর্বোচ্চ segment / Max segments | integer | Y for `sms` | 1–4 | 2 | — | `max_segments` | N |
| `variables` | — (declared by code) | read-only list | Y | Name, `max_length`, `truncatable`, `lock_safe` | — | — | `variables` JSONB (Part 2b; `lock_safe` added) | N |
| `reason` | কারণ / Reason | string | Y on publish | 10–250 characters | — | — | Audit only | N |

Preferences (PG-A65, tab "সেটিংস"):

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `business_id` | কোন ব্যবসা / For which business | select | N | A business of the user; empty = all businesses | All | — | `notification_preferences.business_id` | N |
| `groups.<group>.push` | {group} – ফোনে জানাও / {group} – push | bool | Y | Groups `reminders`, `stock`, `team`, `system`; `security` shown on and locked | true | (user, business, group, channel) | `notification_preferences.enabled` | N |

**3. Workflow and functional requirements**

Templates (PG-D14):

1. The list shows each key with its channels, the active version per language, who changed it and when. Filter by module and channel.
2. "বদলান" opens the editor with the active text. The preview renders it with sample values at each variable's `max_length`: SMS shows the encoding, characters and segments (BR-M22.01-01, -02); push shows the lock-screen look; in-app shows the inbox card.
3. "পরীক্ষা পাঠান" renders the draft and sends it to the test recipients (`notifications.test_recipients`) only.
4. "চালু করুন" with a reason validates (BR-M22.03-02) and, in one transaction, inserts the new version as active and the previous one as inactive. Running jobs that already rendered keep their text.
5. "আগের সংস্করণ" lists versions; "এটি চালু করুন" reactivates one with a reason.

Preferences (PG-A65, online):

1. The tab shows the groups with a push switch each; security is on and locked with MSG-M22.03-08.
2. A business picker at the top sets the scope: "সব ব্যবসা" or one business. A business setting overrides the all-business setting.
3. Saving sends `PUT /me/notification-preferences`; the new choice applies to events raised after it.

FR-M22.03-01. Template keys, channels and variables shall be declared in module manifests and seeded by migration; PG-D14 shall edit only text, title and `max_segments`.

FR-M22.03-02. Each (key, channel, locale) shall have at most one active version; publishing shall be atomic.

FR-M22.03-03. A template shall not be published without a Bangla version; a missing English version falls back to Bangla when rendering [PROPOSED].

FR-M22.03-04. Publishing shall fail if the text uses an undeclared variable (MSG-M22.03-02), if a push template uses a variable not marked `lock_safe` (MSG-M22.03-03), or if an SMS template exceeds `max_segments` with every variable at its `max_length` after truncation.

FR-M22.03-05. Test sends shall go only to `notifications.test_recipients` and shall be marked as tests in `notifications` (`ntf_id` = `TEST`).

FR-M22.03-06. Every version shall be kept; reactivating an old version shall create no copy, only switch the active flag, and shall be audited with the reason.

FR-M22.03-07. Preference resolution for (user, business, group, push): the business row if it exists, else the all-business row, else on.

FR-M22.03-08. The `security` group and the `in_app` channel shall not be switchable; the API shall refuse such a change with MSG-M22.03-08.

FR-M22.03-09. SMS is not a user choice in R1: SMS is sent only for the IDs of FR-NTF-02, namely NTF-01, NTF-02, NTF-03, NTF-07, NTF-13, NTF-30, NTF-31, NTF-33 and NTF-34 (M22.01); none of them is a user choice.

FR-M22.03-10. The English and Bangla texts of NTF-14 to NTF-18 shall be seeded with the samples in BR-M22.03-04; the final texts are fixed in Part 6 §7.

**4. Business rules**

BR-M22.03-01. Variable syntax: `{name}` in title and body. Numbers and dates are formatted by locale when rendering (§3.0.13, BR-NUM-04): `{amount}` 12500.5 → "১২,৫০০.৫০" in Bangla, "12,500.50" in English; `{date}` → DD/MM/YYYY.

BR-M22.03-02. Publish checks with an example: the push template `reminder.task_push` "{app}: আজ {n}টি কাজ দেখার আছে" uses `n` (`lock_safe: true`). An editor who changes it to "{app}: আজ {plot}-এ {task}" is refused with MSG-M22.03-03 for `plot` and `task`, because plot and task names may contain personal names.

BR-M22.03-03. Version example: `stock.shortage` in-app bn has version 1 (seed). A content admin publishes version 2 at 10:00 on 16/12/2026 with the reason "সহজ ভাষা"; a shortage event at 10:01 uses version 2; on 17/12/2026 the super admin reactivates version 1; both changes are in the audit log.

BR-M22.03-04. Seed samples for MS2 (final texts in Part 6 §7):

| NTF | Template key | Channel | Bangla (sample) | English (sample) |
|---|---|---|---|---|
| NTF-14 | `reminder.task_push` | push | {app}: আজ {n}টি কাজ দেখার আছে | {app}: {n} tasks to check today |
| NTF-14 | `reminder.task_due` | in_app | আজকের কাজ · {plot}: {task}, {cycle} | Today's task · {plot}: {task}, {cycle} |
| NTF-15 | `stock.shortage` | in_app | মজুদ কম পড়েছে · "{item}" হিসাবের চেয়ে {qty} কম। গুনে মিলিয়ে নিন। | Stock short · "{item}" is {qty} short of the records. Please count it. |
| NTF-16 | `sync.stuck` | in_app (device-raised) | পাঠানো যায়নি · {n}টি এন্ট্রি সার্ভারের সমস্যায় আটকে আছে। আপনার কিছু করতে হবে না; আমরা দেখছি। সাপোর্ট কোড: {code} | Not sent · {n} entries are stuck because of a server problem. You do not need to do anything; we are looking into it. Support code: {code} |
| NTF-16 | `sync.rejected` | in_app (device-raised) | এন্ট্রি গ্রহণ হয়নি · {n}টি এন্ট্রি গ্রহণ করা যায়নি। "পাঠানো যায়নি" তালিকা খুলে কারণ দেখুন। | Entries not accepted · {n} entries were not accepted. Open the "Not sent" list to see why. |
| NTF-16 (MS3, M25.04) | `sync.conflict_waiting` | in_app (device-raised) | মেলাতে হবে · {days} দিন ধরে {n}টি বদল মেলানো বাকি। সিঙ্ক অবস্থা খুলে দেখুন। | Changes to match · {n} changes have waited {days} days to be matched. Open sync status. |
| NTF-17 | `document.upload_failed` | in_app (device-raised) | ছবি যায়নি · "{document}"-এর ছবি আপলোড হয়নি | Photo not sent · The photo of "{document}" was not uploaded |
| NTF-18 | `reminder.payment_due` | in_app | টাকা দেওয়ার দিন · {party}-কে ৳{amount} ({title}) | Payment due · ৳{amount} to {party} ({title}) |

The push texts of NTF-15 to NTF-18 use counts only, for example "হিসাবডালি: মজুদ নিয়ে ১টি খবর আছে". NTF-16 and the upload part of NTF-17 are raised by the app on the phone that holds the entries or files (device-raised, FR-NTF-20), because the stuck state, conflicts and upload failures exist only there; they create no `notifications` row and no FCM message.

BR-M22.03-05. Preference example: রহিম is owner of "রহিম খামার" and data entry in "করিম খামার". He switches reminders off for "করিম খামার" only. A reminder in "করিম খামার" writes his in-app row but no push; a reminder in "রহিম খামার" is pushed.

**5. Ledger and stock effect:** None.

**6. Status flow** (template version)

| From | To | Who | Condition | Side effects |
|---|---|---|---|---|
| (seed or new) | `active` | Migration, or Super or Content admin | Checks of FR-M22.03-04 pass; reason given | The previous version of the same key, channel and locale becomes inactive |
| `active` | `inactive` | System | Another version activated | — |
| `inactive` | `active` | Super or Content admin | Reason given | Current active version becomes inactive |

**7. Permissions**

| Key | Label (BN / EN) | Super | Operations | Support | Content | Rollout | Finance | Verification |
|---|---|---|---|---|---|---|---|---|
| `admin.notification_template.view` | নোটিফিকেশন টেমপ্লেট দেখা / View notification templates | ✓ | — | — | ✓ | — | — | — |
| `admin.notification_template.update` | নোটিফিকেশন টেমপ্লেট বদল, পরীক্ষা ও চালু / Edit, test and publish notification templates | ✓ | — | — | ✓ | — | — | — |

Preferences need no key: each user manages their own.

**8. Messages**

| ID | Key | Bangla | English |
|---|---|---|---|
| MSG-M22.03-01 | `core.notification.template.published` | {key} ({channel}, {locale}) সংস্করণ {version} চালু হয়েছে | {key} ({channel}, {locale}) version {version} is now active |
| MSG-M22.03-02 | `core.notification.template.unknown_variable` | "{variable}" এই টেমপ্লেটের তালিকায় নেই | "{variable}" is not declared for this template |
| MSG-M22.03-03 | `core.notification.template.not_lock_safe` | "{variable}" লক স্ক্রিনে দেখানো যায় না, তাই ফোনের নোটিফিকেশনে ব্যবহার করা যাবে না | "{variable}" may not appear on the lock screen, so it cannot be used in a push |
| MSG-M22.03-04 | `core.notification.template.test_sent` | পরীক্ষার বার্তা {n} জনকে পাঠানো হয়েছে | The test message was sent to {n} recipients |
| MSG-M22.03-05 | `core.notification.template.too_many_segments` | সব তথ্য বড় হলে এই SMS {segments} segment হবে; সীমা {max} | With the longest values this SMS takes {segments} segments; the limit is {max} |
| MSG-M22.03-06 | `core.notification.template.bn_required` | বাংলা সংস্করণ ছাড়া চালু করা যাবে না | A Bangla version is required before publishing |
| MSG-M22.03-07 | `core.notification.preference.saved` | নোটিফিকেশনের পছন্দ সংরক্ষিত হয়েছে | Notification choices saved |
| MSG-M22.03-08 | `core.notification.preference.security_locked` | নিরাপত্তার বার্তা সবসময় চালু থাকে | Security messages are always on |
| MSG-M22.03-09 | `core.notification.template.no_test_recipient` | পরীক্ষার প্রাপক ঠিক করা নেই (Settings → notifications.test_recipients) | No test recipients are set (Settings → notifications.test_recipients) |

**9. Edge cases**

| Category | Case | Expected behaviour |
|---|---|---|
| Empty data | A key declared by a new module has no seed text | The migration fails in CI (seed check); a key without an active Bangla version cannot reach production |
| Empty data | A user has no preference rows | Every group is on (FR-M22.03-07) |
| Duplicates | Two content admins publish the same key, channel and locale at once | One commits; the other gets `VERSION_CONFLICT` and sees the new active text |
| Deleting a referenced record | An admin tries to delete a template | No delete action exists; versions are kept for audit |
| Cancellation | The editor is closed with an unsaved draft | Draft discarded; nothing published |
| Concurrency | A template is published while the 07:00 reminder job is rendering | Pushes rendered before the commit use the old text; later ones the new; no mix within one notification |
| 7 days offline | A user offline for 7 days wants to change preferences | Not possible offline (`core.common.internet_required`); pushes cannot reach the phone anyway |
| Module disabled | A module is switched off for a business | Its groups still appear; no events come from that module |
| Permission removed | A content admin loses `admin.notification_template.update` while editing | Publish refused with 403; audited |
| Closed period | — | N/A |
| Mixed digits | A template body with "{n}টি" rendered in Bangla for n = 12 | "১২টি"; in English "12" |
| Very large values | A body of 600 characters for `in_app` | Refused with `core.validation.max_length` (max 500; max 2,000 for `security.breach_notice` and `security.breach_owner_parties`) |

**10. API**

```
Admin (session, PG-D14)
GET  /admin/notification-templates?module=agri.crop_cycle&channel=push          admin.notification_template.view
GET  /admin/notification-templates/{key}/{channel}/{locale}/versions              admin.notification_template.view
POST /admin/notification-templates/{key}/{channel}/{locale}/preview               admin.notification_template.view
→ { "title": null, "body": "{app}: আজ {n}টি কাজ দেখার আছে", "max_segments": null }
← 200 { "rendered": "হিসাবডালি: আজ ৯৯টি কাজ দেখার আছে", "characters": 32, "lock_screen_ok": true }
POST /admin/notification-templates/{key}/{channel}/{locale}/test                  admin.notification_template.update
POST /admin/notification-templates/{key}/{channel}/{locale}/versions              admin.notification_template.update
→ { "body": "…", "title": "…", "max_segments": 2, "reason": "সহজ ভাষা", "base_version": 1 }
← 201 { "version": 2, "active": true }
POST /admin/notification-templates/{key}/{channel}/{locale}/versions/{v}/activate admin.notification_template.update
Errors: VALIDATION_FAILED (MSG-M22.03-02, -03, -05, -06), VERSION_CONFLICT, FORBIDDEN

App
GET /me/notification-preferences                         token
← 200 { "all": { "reminders": true, "stock": true, "team": true, "system": true, "security": true },
        "businesses": { "…f002": { "reminders": false } } }
PUT /me/notification-preferences                         token
→ { "business_id": "…f002", "groups": { "reminders": false } }
← 200 (same shape as GET)
Errors: VALIDATION_FAILED (security or in_app change, MSG-M22.03-08)
```

**11. Audit events:** `admin.notification_template.published` (key, channel, locale, version, reason, old and new text), `admin.notification_template.activated`, `admin.notification_template.test_sent`, `core.notification.preference.updated` (user, business, groups changed).

**12. AI:** No.

**13. Acceptance criteria**

AC-M22.03-01. Given `reminder.task_push` push bn version 1, when a content admin publishes "{app}: আজ {n}টি কাজ আপনার অপেক্ষায়" with a reason, then version 2 is active, version 1 inactive, and the next reminder uses version 2.

AC-M22.03-02 (negative). Given the push template editor, when an admin publishes a text containing `{plot}`, then MSG-M22.03-03 is returned and the active version is unchanged.

AC-M22.03-03 (negative). Given a user on PG-A65, when the API is called to switch off `security`, then MSG-M22.03-08 is returned and nothing changes.

AC-M22.03-04. Given রহিম switched reminders off for "করিম খামার" only, when reminders run in both businesses, then he gets a push for "রহিম খামার" and only an in-app row for "করিম খামার".

AC-M22.03-05 (offline). Given the phone is offline, when রহিম opens the preferences tab, then the switches are shown read-only with `core.common.internet_required`, and the cached inbox remains available.

---

## 3.14 M25 · Offline Sync (`core.sync`) — MS2 part

| Item | Value |
|---|---|
| Release and milestone | R1 · MS2 (M25.02, M25.03, M25.05, M25.06). M25.01 and M25.07 are MS1 (Part 2b). M25.04 (conflict handling) is MS3 (Part 4). |
| Actors | Every app user; Owner (staff sync times); System |
| Depends on | M25.01 (local database, outbox, minimal push and pull), M25.07 (app version), M31.04 (scope), M01.02 and M01.05 (PIN, devices), M02.03 (member removal and wipe) |
| Tables | Server: `sync_batches`, `sync_op_results`, `sync_changes`, `idempotency_keys`, `user_devices`, `attachments`. Phone: outbox (M25.01), upload queue and remap table (this part). |
| Connectivity | This module is what lets the app work without internet |
| Switch off | Never (always on, §2.2) |

**Settings used by M25.02–M25.06** (all [PROPOSED])

| Key | Value | Where | Note |
|---|---|---|---|
| `sync.retry_seconds` | 30, 60, 120, 300, 900, then 900 | `platform_settings`, sent in pull `config` | §3.0.6 retry |
| `sync.background_minutes` | 15 | same | Android periodic work cannot run more often |
| `sync.after_save_seconds` | 10 | same | Debounce after a save |
| `sync.request_timeout_seconds` | 30 (push and pull), 120 (one upload) | same | |
| `sync.stuck_after` | 5 `SERVER_ERROR` results for one op | same | BR-M25.02-03 |
| `sync.stuck_retry_hours` | 6 | same | |
| `sync.not_sent_warning_hours` | 72 | same | BR-M25.02-05 |
| `sync.pull_pages_per_run` | 10 pages of 500 changes | same | Background runs stay short |
| `sync.history_days` | 400 | same | BR-M25.05-03 |
| `sync.duplicate_window_minutes` | 10 | same | BR-M25.03-04 |
| `sync.max_accounts_per_phone` | 2 | same | M25.06 |
| `sync.push_rate_per_minute` | 30 batches per device | server only | `RATE_LIMITED` above it |

### M25.02 · Sync queue, background sending and retry

**M25.02 · Sync queue, background sending and retry · MS2 · Core · M25 (`core.sync`) · depends on M25.01, M25.07, M34.01 · phone outbox and upload queue; server tables `sync_batches`, `sync_op_results`, `user_devices`, `attachments` · no entity type**

**1. Description and user story**

This feature turns the MS1 minimal sender into a dependable queue. Entries go in the background, through Android WorkManager, whenever the phone has a network; the user does not have to remember to sync. Retries follow the §3.0.6 timing. Photos and files travel in their own upload queue, so a slow photo never holds up money entries. A fault on the server is kept apart from the user's own mistakes: an op the server keeps failing on becomes "আটকে আছে" (stuck) with a support code instead of retrying forever. PG-A66 shows all of it, and the owner can see when each staff phone last sent data.

As a farmer who gets network only at the bazar, I want my entries to go by themselves when the phone catches a signal so that I do not have to open the app. Example (sample): রহিম makes 23 entries from Monday to Wednesday at the char. At 16:40 on Wednesday his phone gets a 2G signal at the bazar; the background sender sends them in one batch by 16:55, and when he opens the app in the evening the header says "সব এন্ট্রি পাঠানো হয়েছে".

As an owner, I want to see when each staff phone last sent data so that I know whose entries are missing before I close the month.

**2. Input fields**

User setting (PG-A66):

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `upload_wifi_only` | ছবি শুধু Wi-Fi-তে পাঠান / Send photos on Wi-Fi only | bool | N | `true` or `false` only [PROPOSED] | false | Per phone | Phone preferences | Y |

Fields added to each local outbox op (no form):

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `attempts` | — | integer | Y | ≥ 0 | 0 | — | Outbox | Y |
| `next_try_at` | — | timestamp | N | Set only by the sender from the retry list (BR-M25.02-01); never typed by a user and never accepted from a request [PROPOSED] | Now | — | Outbox | Y |
| `server_error_count` | — | integer | Y | ≥ 0 | 0 | — | Outbox | Y |
| `last_error_code` | — | string | N | An error code of §3.0.3 | — | — | Outbox | Y |
| `trace_id` | — | string | N | Last server `meta.trace_id` | — | — | Outbox | Y |

Local upload queue (one row per file waiting):

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `attachment_id` | — | uuid | Y | The attachment record made with the entry | — | One row per attachment | Upload queue | Y |
| `file_path` | — | string | Y | Inside the app's private storage | — | — | Upload queue | Y |
| `sha256` | — | string | Y | 64 hex characters, computed after resizing (§3.0.16) | — | — | Upload queue and `attachments.sha256` | Y |
| `bytes` | — | integer | Y | ≤ 10 MB | — | — | Upload queue | Y |
| `status` | — | enum | Y | `waiting`, `uploading`, `uploaded`, `failed` | `waiting` | — | Upload queue | Y |
| `attempts`, `next_try_at`, `first_tried_at` | — | — | Y | `attempts`: a whole number from 0; `next_try_at` and `first_tried_at`: set only by the uploader (retry list, BR-M25.02-01), never typed by a user and never accepted from a request [PROPOSED] | — | — | Upload queue | Y |

**3. Workflow and functional requirements**

When the sender runs:

1. App start; 10 seconds after a save (one run for several quick saves); when a network becomes available; every 15 minutes in the background while a network is available; and on "এখন পাঠান" (PG-A66 and the header badge).
2. Only one run at a time per phone. The open business goes first, then the others by their oldest unsent op.

One run, per business database:

1. Take up to 100 ops and 1 MB in `local_seq` order whose state is `pending`, whose `next_try_at` has passed, and whose `depends_on` ops are all done.
2. Push them (`POST /sync/push`, gzip). Apply each result as in M25.01 section 6, with the additions below.
3. Repeat until nothing is sendable, then pull (M25.05) up to 10 pages; the rest of the pull continues in the next run.
4. Start the uploads whose attachment record is already applied on the server.

Failures:

| Event | What the app does |
|---|---|
| No network, timeout (30 s), HTTP 502, 503 or 504 | Ops back to `pending`; `attempts + 1`; `next_try_at` from the retry list (BR-M25.02-01). The list starts again after any successful push. |
| Whole request `RATE_LIMITED` | Wait the `Retry-After` seconds |
| Whole request `TOKEN_EXPIRED` | Ops `held`; banner MSG-M25.02-08; sent again after sign-in |
| Whole request `DEVICE_REVOKED` | Wipe (M25.01, M25.06) |
| Whole request `APP_VERSION_UNSUPPORTED` | Ops `held`; update screen (M25.07) |
| Op result `rejected` with `SERVER_ERROR` | Op back to `pending` with `server_error_count + 1`; at 5 it becomes `stuck` (BR-M25.02-03) |
| Op result `held` codes (BR-M25.01-06) | As in M25.01 |

Uploads:

1. Saving an entry with a photo writes, in the same local transaction, the attachment record (`upload_status` `pending`) and an upload-queue row.
2. When the attachment record is applied on the server, the uploader asks for an upload URL (`POST /businesses/{b}/attachments/{id}/upload-url`, valid 10 minutes), sends the file with HTTP PUT, then calls `.../complete` with the SHA-256 and size. The server checks the stored object's size and hash and sets `upload_status` `uploaded`.
3. Uploads go one at a time, after the ops of the run, on any network unless "ছবি শুধু Wi-Fi-তে পাঠান" is on.
4. Upload failures follow the same retry list. After 7 days without success the row becomes `failed`, the record shows "ছবি যায়নি", and the app raises NTF-17 for the user on the phone (device-raised, FR-NTF-20); "আবার চেষ্টা" restarts it.

Owner view: the staff list (PG-A62) shows each member's last successful push (`user_devices.last_push_at`, latest of their phones) as "শেষ পাঠিয়েছেন {days} দিন আগে", amber above 3 days.

FR-M25.02-01. The app shall send unsent ops in the background through Android WorkManager with the constraint "network connected", every 15 minutes at most often, and also on the triggers in workflow step 1.

FR-M25.02-02. Only one sender run shall run at a time on a phone; a trigger during a run shall start one more run after it.

FR-M25.02-03. Retries after a network failure shall follow `sync.retry_seconds` (BR-M25.02-01) and start again from the first value after any successful push.

FR-M25.02-04. An op that gets `SERVER_ERROR` 5 times shall become `stuck`: it is retried automatically every 6 hours and on "আবার চেষ্টা"; ops that depend on it wait; all other ops keep going.

FR-M25.02-05. A `stuck` op shall show a support code made of the first 8 characters of its `op_id` and the last `trace_id`, and the app shall raise NTF-16 for its user once, on the phone (device-raised, FR-NTF-20).

FR-M25.02-06. Files shall be uploaded through a separate upload queue, never inside ops (§3.0.16), and an upload failure shall never block or reject the entry it belongs to.

FR-M25.02-07. The server shall mark an attachment `uploaded` only when the stored object's size and SHA-256 equal the values the phone sent; otherwise it answers `VALIDATION_FAILED` and the phone uploads again.

FR-M25.02-08. PG-A66 shall show: last successful push time; counts of waiting, sending, held, stuck and not-sent ops by entity; the next try time; photos waiting or failed; "এখন পাঠান" and "আবার চেষ্টা" buttons; and the Wi-Fi-only switch.

FR-M25.02-09. When unsent ops exist and the last successful push is older than 72 hours, the home screen shall show MSG-M25.02-05 until the next successful push.

FR-M25.02-10. The staff list (PG-A62) shall show each member's last successful push time; the member list API returns `last_sync_at`.

FR-M25.02-11. The server shall limit pushes to 30 batches per minute per device and answer `RATE_LIMITED` with `Retry-After` above it.

FR-M25.02-12. Push and pull bodies shall be compressed with gzip in both directions when larger than 1 KB.

FR-M25.02-13. Background runs shall not show a notification while they work; a run started by the user shows progress (MSG-M25.02-01).

**4. Business rules**

BR-M25.02-01. Retry timing example: a push fails at 10:00:00. Tries follow at 10:00:30, 10:01:30, 10:03:30, 10:08:30 and 10:23:30, then every 15 minutes (10:38:30, 10:53:30, …). A success at 10:40 starts the list again for the next failure. In the background Android may run the work later than asked (battery saving); the times are exact only while the app is open [UNVERIFIED for phones that stop background work aggressively].

BR-M25.02-02. Order: inside a business, `local_seq`; between businesses, the open business first. Example: রহিম has 12 unsent ops in "রহিম খামার" (open) and 3 in "করিম খামার"; the 12 go first.

BR-M25.02-03. Stuck example: a harvest op gets `SERVER_ERROR` at 09:00, 09:00:30, 09:01:30, 09:03:30 and 09:08:30 (a posting bug, which also raised NTF-10 kind `posting_error` for admins once per error, source and Dhaka day). After the fifth it becomes `stuck` with code "0193F7A2-01JEXAMPLE7Q5". The sale op that depends on the harvest waits; 8 unrelated ops are sent. After the fix is deployed, the 6-hour retry at 15:08:30 succeeds and the sale follows.

BR-M25.02-04. Upload size: a photo after resizing to 1,600 px and quality 80 (§3.0.16) is usually 150–400 KB [ASSUMPTION]. Over 2G at about 40 kbit/s [ASSUMPTION], a 300 KB photo takes about 60 seconds, which is why uploads never block ops.

BR-M25.02-05. Warning example: রহিম's last successful push was 12/12/2026 08:00 and he has 23 unsent ops. From 15/12/2026 08:00 the home screen shows "৩ দিন ধরে এন্ট্রি পাঠানো হয়নি…".

**5. Ledger and stock effect:** None on the phone. Ops are posted by the server when they arrive.

**6. Status flow**

Outbox op (states of M25.01 plus `stuck`):

| From | To | Who | Condition | Side effects |
|---|---|---|---|---|
| `sending` | `pending` | Sender | Network failure, or `SERVER_ERROR` below 5 | `attempts` or `server_error_count` + 1; `next_try_at` set |
| `sending` | `stuck` | Sender | Fifth `SERVER_ERROR` | NTF-16 once; support code shown |
| `stuck` | `sending` | Sender or user | 6 hours passed, or "আবার চেষ্টা" | — |
| `stuck` | `discarded` | User who made it, or the Owner | Confirmed with MSG-M25.01-09 | As in M25.01 |

Upload queue row:

| From | To | Who | Condition | Side effects |
|---|---|---|---|---|
| (new) | `waiting` | App | Entry with a file saved | — |
| `waiting` | `uploading` | Uploader | Attachment record applied on the server; network allowed by the Wi-Fi setting | — |
| `uploading` | `uploaded` | Server answer | Size and hash match | Local file kept as the cached copy |
| `uploading` | `waiting` | Uploader | Failure | `next_try_at` from the retry list |
| `waiting` | `failed` | Uploader | 7 days since `first_tried_at` | NTF-17; "ছবি যায়নি" on the record |
| `failed` | `waiting` | User | "আবার চেষ্টা" | `first_tried_at` reset |

**7. Permissions:** No new key. Seeing staff sync times on PG-A62 uses the staff list permission of M02.03 (Owner).

**8. Messages**

| ID | Key | Bangla | English |
|---|---|---|---|
| MSG-M25.02-01 | `core.sync.sending_progress` | পাঠানো হচ্ছে: {done}/{total} | Sending: {done}/{total} |
| MSG-M25.02-02 | `core.sync.next_try` | পরের চেষ্টা {time}-এ | Next try at {time} |
| MSG-M25.02-03 | `core.sync.stuck` | {n}টি এন্ট্রি সার্ভারের সমস্যায় আটকে আছে। আপনার কিছু করতে হবে না; আমরা দেখছি। সাপোর্ট কোড: {code} | {n} entries are stuck because of a server problem. You do not need to do anything; we are looking into it. Support code: {code} |
| MSG-M25.02-04 | `core.sync.last_sent` | শেষ পাঠানো: {time} | Last sent: {time} |
| MSG-M25.02-05 | `core.sync.not_sent_long` | {days} দিন ধরে এন্ট্রি পাঠানো হয়নি। internet আছে এমন জায়গায় app একবার খুলুন। | Entries have not been sent for {days} days. Open the app once where there is internet. |
| MSG-M25.02-06 | `core.sync.photos_waiting` | {n}টি ছবি পাঠানোর অপেক্ষায় | {n} photos waiting to be sent |
| MSG-M25.02-07 | `core.sync.photo_failed` | {n}টি ছবি ৭ দিনেও পাঠানো যায়নি। আবার চেষ্টা করুন, না হলে ছবি আবার তুলুন। | {n} photos could not be sent in 7 days. Try again, or take the photos again. |
| MSG-M25.02-08 | `core.sync.sign_in_needed` | আবার লগইন করলে {n}টি এন্ট্রি পাঠানো যাবে। এন্ট্রিগুলো ফোনে নিরাপদ আছে। | Sign in again to send {n} entries. They are safe on the phone. |
| MSG-M25.02-09 | `core.sync.staff_last_sync` | শেষ পাঠিয়েছেন {days} দিন আগে | Last sent {days} days ago |
| MSG-M25.02-10 | `core.sync.retry_button` | আবার চেষ্টা | Try again |

**9. Edge cases**

| Category | Case | Expected behaviour |
|---|---|---|
| Empty data | The sender runs with no unsent ops | It only pulls; PG-A66 shows `core.sync.all_sent` (MSG-M25.01-02) |
| Duplicates | A background run and "এখন পাঠান" start together | The second waits for the run lock and then runs once (FR-M25.02-02) |
| Duplicates | A push succeeds but the phone loses the response | The next run resends the batch. The server returns the stored results (M25.03); one record each. `replayed` appears only when the op's stored result has expired and the record check of FR-ID-03 finds the record |
| Deleting a referenced record | The user discards a stuck harvest op that a sale op depends on | MSG-M25.01-13 first; the sale must be discarded or changed too |
| Cancellation | The user closes the app during an upload | The upload stops; the row goes back to `waiting`; the next run sends the whole file again (no partial resume in R1) |
| Concurrency | Two phones of the same user send at the same time | Each has its own batches and device code; the server processes both; no shared state on the phones |
| 7 days offline | 1,400 ops and 60 photos after 7 days | 14 pushes of 100 ops, then 60 uploads one by one; the money entries are on the server long before the photos |
| Module disabled | `agri.harvest` switched off while 4 harvest ops are queued | Results `MODULE_DISABLED` → `held` (BR-M25.01-06); not counted as stuck |
| Permission removed | The user's role loses a create key while ops are queued | Results `FORBIDDEN` → Not sent (M25.01); not retried automatically |
| Closed period | Ops dated before a new lock date | Applied with `posted_late` (BR-M13.11-04); shown under "Sent with warning" |
| Mixed digits | — | N/A: the queue carries already normalized payloads |
| Very large values | A 10 MB PDF on 2G | One PUT with a 120-second timeout; it fails and retries; after 7 days `failed` with MSG-M25.02-07 |

**10. API**

```
POST /sync/push                                      token; gzip; header X-App-Build (as M25.01)
← 429 RATE_LIMITED with header Retry-After: 20      (above 30 batches per minute per device)

POST /businesses/{b}/attachments/{id}/upload-url    permission of the record the attachment belongs to
← 200 { "url": "https://storage…/b/…f001/att/0193f8…a01?X-Amz-Signature=…", "method": "PUT",
        "headers": { "Content-Type": "image/webp" }, "expires_at": "2026-12-16T16:50:00+06:00" }

POST /businesses/{b}/attachments/{id}/complete
→ { "sha256": "9f2c…e1", "bytes": 245760 }
← 200 { "id": "0193f8…a01", "upload_status": "uploaded" }
Errors: VALIDATION_FAILED (size or hash differ; object missing), NOT_FOUND, FORBIDDEN

GET /businesses/{b}/members                         (M02.03; adds "last_sync_at": "2026-12-12T08:00:00+06:00" per member)
```

**11. Audit events:** `core.sync.batch.received` (M25.01) now also counts `server_error` results. `core.document.attachment.uploaded` is written by M34.01. Stuck ops need no audit event: the server already logged each `SERVER_ERROR` with its trace ID. Not every `SERVER_ERROR` raises NTF-10: only the posting errors that NTF-10 lists (`PostingConflict`, `PostingAccountMissing`, `UnbalancedEntry`, `ForeignReference`, M13.11) raise NTF-10 kind `posting_error` for admins, once per error, source and Dhaka day (Part 6a §7.6, BR-M25.02-03).

**12. AI:** No.

**13. Acceptance criteria**

AC-M25.02-01. Given a push fails at 10:00:00 and every retry fails, when the app stays open, then pushes are tried at 10:00:30, 10:01:30, 10:03:30, 10:08:30, 10:23:30 and 10:38:30.

AC-M25.02-02 (offline). Given 23 ops were saved while offline and the app is closed, when the phone gets a network, then the ops are sent within 15 minutes without the app being opened (tested on the reference phone, FR-UI-10, with battery optimisation at its default).

AC-M25.02-03 (negative). Given a harvest op that gets `SERVER_ERROR` 5 times and a sale op depending on it, when the sender runs, then the harvest op is `stuck` with a support code, NTF-16 is sent once, the sale op waits, and 8 other ops are applied.

AC-M25.02-04. Given an activity with a photo is saved offline, when the phone syncs on a slow network and the upload fails, then the activity is applied on the server with `upload_status` `pending`, and the upload is retried separately.

AC-M25.02-05 (negative). Given the token expired while 12 ops are unsent, when the sender runs, then the ops become `held`, MSG-M25.02-08 is shown, and after the user signs in they are sent without further action.

AC-M25.02-06. Given a member last pushed 8 days ago, when the owner opens PG-A62, then the member shows "শেষ পাঠিয়েছেন ৮ দিন আগে" in amber.

---

### M25.03 · Duplicate prevention (offline and online)

**M25.03 · Duplicate prevention (offline and online) · MS2 · Core · M25 (`core.sync`) · depends on M25.01, M25.02 · tables `sync_batches`, `sync_op_results`, `idempotency_keys`, `vouchers`, `activities`, `attachments` · no entity type**

**1. Description and user story**

An entry must reach the books exactly once, however often it is sent. This feature closes every technical path to a double entry: a batch sent again after a lost response, the same op inside two batches, a web form submitted twice, a double tap on Save, the same photo attached twice. It also adds a soft check for the human duplicate, such as the same wage payment typed by the owner and by the manager: such an entry is saved but flagged "একই রকম এন্ট্রি" for review. Nothing is ever merged or deleted automatically.

As a farmer on a weak network, I want to press Save without worrying that a retry will record my sale twice so that my dues and stock stay right.

As an owner, I want to be warned when my manager and I both record the same payment so that the worker is not paid twice in the books.

**2. Input fields:** none new on a form. The checks use fields that already exist:

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `id` | — | uuid | Y | Created when the form opens (not when Save is pressed) | — | Per entity, platform-wide | Record primary key | Y |
| `op_id` | — | uuid | Y | One per op | — | Platform | `sync_op_results.op_id` | Y |
| `batch_id` | — | uuid | Y | One per push | — | Platform | `sync_batches.id` | Y |
| `Idempotency-Key` | — | header uuid | Y for web creates of money or stock records (FR-ID-04) | A valid UUID; required where the Req column says so; a missing or malformed key is refused with `VALIDATION_FAILED` naming the field [PROPOSED] | — | Per user | `idempotency_keys.key` | N |
| `sha256` | — | string | Y for attachments | 64 lowercase hex characters, equal to the hash the server computes for the stored file; otherwise refused with `VALIDATION_FAILED` naming the field [PROPOSED] | — | Per (owner record, sha256) | `attachments.sha256` | Y |

**3. Workflow and functional requirements**

Layers, from the outside in:

1. **Batch**: a `batch_id` already in `sync_batches` returns the stored results of every op without processing them again.
2. **Op**: an `op_id` already in `sync_op_results` returns the stored result (status, record, flags), even inside a new batch.
3. **Record**: a create whose `id` exists returns `replayed` if the normalized payload hash is equal, `ID_CONFLICT` if not (FR-ID-03).
4. **Web request**: a repeated `Idempotency-Key` with the same body returns the stored response; with a different body it returns `ID_CONFLICT` (FR-ID-04).
5. **Save button**: the record ID exists from the moment the form opens; Save is disabled from the first tap until the result; a second local insert with the same ID is impossible (primary key).
6. **Document number**: UNIQUE (business, number) with the device code in the number (§3.0.10).
7. **Attachment**: the same file (same SHA-256) cannot be attached twice to the same record; the phone refuses with MSG-M25.03-03.
8. **Look-alike entries**: after a voucher or activity is saved, the server looks for a look-alike (BR-M25.03-04). If one exists, the new one is saved and flagged `possible_duplicate`; the op result is `flagged`; the owner and the maker see it under "Sent with warning" on PG-A66 and on the record, with "দুটোই ঠিক আছে" or "এটি বাতিল করুন" (reversal or cancel through the record's own feature).

On the phone, before saving, the same look-alike check runs on local data and shows MSG-M25.03-01; the user can still save.

FR-M25.03-01. The server shall return the stored results for a repeated `batch_id` and for a repeated `op_id`, without running any op twice.

FR-M25.03-02. `sync_op_results` shall be kept 30 days (Part 1); a phone that resends an op older than that gets the record-level check of FR-ID-03, which still prevents a double record.

FR-M25.03-03. Every create form in the app shall generate the record ID when it opens and keep it across Save retries, app restarts and edits before saving.

FR-M25.03-04. Save and confirm buttons shall be disabled from the first tap until the save completes or fails, on app and web.

FR-M25.03-05. The web panel shall send an `Idempotency-Key` with every create of a money or stock record; the key is created when the form opens.

FR-M25.03-06. A repeated `Idempotency-Key` with a different request body shall be refused with `ID_CONFLICT`.

FR-M25.03-07. The same file shall not be attached twice to one record (same SHA-256); the phone checks before saving and the server enforces UNIQUE (owner type, owner ID, sha256) WHERE not deleted.

FR-M25.03-08. The server shall flag `possible_duplicate` on a voucher or activity that matches BR-M25.03-04, and on a party that arrives through sync with a number already used by another active party (M07.01), and shall never refuse, merge or reverse it automatically.

FR-M25.03-09. The flag shall be cleared by "দুটোই ঠিক আছে" (users with the record's create permission), which is audited, for parties as for entries; reversal or cancel goes through the record's own feature.

FR-M25.03-10. The phone shall run the look-alike check on local data before saving and show MSG-M25.03-01 with "তবুও সংরক্ষণ" and "ফিরে যান".

FR-M25.03-11. Only final op results shall be replayed: `applied`, `flagged`, and `rejected` with a field or rule error. Results with a held code (BR-M25.01-06), `SERVER_ERROR` or `RATE_LIMITED` are recorded for support but not replayed, so the same `op_id` is processed when it comes again.

FR-M25.03-12. The phone shall reuse a `batch_id` only to resend exactly the same ops after a push whose outcome is unknown (no response). A corrected rejected op gets a new `op_id`; its record keeps its ID.

**4. Business rules**

BR-M25.03-01. Lost response example: the phone sends batch `…b021` with 40 ops at 16:41; the server applies them; the network drops before the response. At 16:42 the phone sends `…b021` again: the server returns the stored 40 results (`replayed` is not used here, because the batch itself is replayed; each result is exactly as first returned).

BR-M25.03-02. Op in a new batch: if the phone rebuilt the batch (for example after an app restart) as `…b022` with the same 40 ops plus 5 new ones, the 40 return their stored results and the 5 are processed.

BR-M25.03-03. Payload hash: SHA-256 of the canonical JSON of the payload (keys sorted, numbers as strings in API format, digits normalized). `device_time` and `payload_schema` are not part of it.

BR-M25.03-04. Look-alike rule [PROPOSED, OI-67]: same business, same entity type (voucher type, or activity type and operation), same party (not empty) or same operation, same total amount or quantity, same date, and either made by different users or made within 10 minutes of each other by the same user. For voucher types without a party (for example `transfer` and owner-money vouchers), the same payment accounts replace the same party. Example: the owner records a wage payment of ৳1,500.00 to করিম on 16/12/2026 at 18:00; the manager records the same at 19:30. The second is saved, flagged `possible_duplicate`, and both see it.

BR-M25.03-05. Not look-alikes: two sales to different parties; two sales without a party (cash sales to unnamed buyers are common); two activities on different plots.

BR-M25.03-06. The `possible_duplicate` flag is stored in `vouchers.flags`, in `activities.flags` (addition) and in `parties.flags` (Part 3b, M07.01); clearing it removes the flag and writes an audit event.

**5. Ledger and stock effect:** None of its own. A replayed op posts nothing new. A flagged look-alike is posted normally; if the user decides it was a mistake, its reversal is posted by its own feature.

**6. Status flow** (`possible_duplicate` flag on a voucher or activity)

| From | To | Who | Condition | Side effects |
|---|---|---|---|---|
| (none) | flagged | Server | BR-M25.03-04 matches at save | Op result `flagged`; shown on PG-A66 and on the record |
| flagged | cleared | User with the record's create permission | "দুটোই ঠিক আছে" | Audit event |
| flagged | (record reversed or cancelled) | Per the record's feature | "এটি বাতিল করুন" | Reversal by its own feature |

**7. Permissions:** No new key. Clearing the flag uses the create permission of the record's type; reversing uses its reverse permission.

**8. Messages**

| ID | Key | Bangla | English |
|---|---|---|---|
| MSG-M25.03-01 | `core.sync.duplicate.lookalike_before_save` | একই রকম এন্ট্রি আগেই আছে: {summary}। তবুও সংরক্ষণ করবেন? | A similar entry already exists: {summary}. Save anyway? |
| MSG-M25.03-02 | `core.sync.duplicate.flagged` | এটি {user}-এর {time}-এর এন্ট্রির মতো দেখতে। দুটোই কি ঠিক? | This looks like the entry {user} made at {time}. Are both correct? |
| MSG-M25.03-03 | `core.sync.duplicate.same_file` | এই ছবি এই এন্ট্রিতে আগেই যোগ করা আছে | This photo is already attached to this entry |
| MSG-M25.03-04 | `core.sync.duplicate.both_ok` | দুটোই ঠিক আছে | Both are correct |
| MSG-M25.03-05 | `core.sync.duplicate.cleared` | চিহ্ন সরানো হয়েছে; দুটো এন্ট্রিই থাকছে | The mark was removed; both entries stay |
| MSG-M25.03-06 | `core.sync.duplicate.saving` | সংরক্ষণ হচ্ছে… | Saving… |

**9. Edge cases**

| Category | Case | Expected behaviour |
|---|---|---|
| Empty data | A batch with 0 ops | `VALIDATION_FAILED` for the batch; nothing stored |
| Duplicates | The same batch is sent 3 times | One processing; three identical responses |
| Duplicates | The same op inside two different batches | One processing; the second batch returns the stored result for that op |
| Duplicates | The web form is submitted twice by a double click | Second request returns the stored response (same `Idempotency-Key`); one voucher |
| Deleting a referenced record | The owner reverses the first of two look-alike payments | Reversal entries are not checked for look-alikes; the second payment keeps its flag until cleared, and its look-alike link shows "বাতিল হয়েছে" |
| Cancellation | The user taps Save, then Back before the result | The save continues; on return the form shows the saved record, not a new empty form with a new ID |
| Concurrency | Two phones send the same new record ID (a cloned phone image) | The first wins; the second gets `ID_CONFLICT` if the payload differs, `replayed` if equal |
| 7 days offline | A phone resends an op 40 days old (after a restore) | `sync_op_results` has expired; the record check (FR-ID-03) returns `replayed`; no double record |
| Module disabled | An op held for `MODULE_DISABLED` is sent again with the same `op_id` after the module is switched on | The first attempt stored no result that counts as applied, so the op is processed once now; the record check still guards against a double record |
| Permission removed | The user who should clear the flag lost the create permission | The button is hidden; the owner can clear it |
| Closed period | A look-alike dated before the lock date | Still flagged; its reversal (if chosen) is dated by BR-POST-04 |
| Mixed digits | The same amount typed "১৫০০" and "1500" | Both normalize to "1500.00"; the hash and the look-alike check see them as equal |
| Very large values | 10,000 vouchers on the same date in one business | The look-alike query uses INDEX (business_id, voucher_type, voucher_date) and compares at most the same-date rows |

**10. API** (behaviour of existing endpoints; no new endpoint except clearing the flag)

```
POST /sync/push (same batch_id again)
← 200 { "results": [ …exactly the stored results… ], "batch_replayed": true }

POST /businesses/{b}/vouchers                       header Idempotency-Key: 0193f9…k01 (web)
← 201 first time; the same response with HTTP 200 and meta.replayed = true for a repeat
Errors: ID_CONFLICT (same key, different body)

POST /businesses/{b}/flags/possible-duplicate/clear      create permission of the record type
→ { "subject_type": "voucher", "subject_id": "0193f9…v31" }
← 200 { "subject_id": "0193f9…v31", "flags": [] }
Errors: NOT_FOUND, FORBIDDEN, INVALID_TRANSITION (not flagged)
```

Push result for a look-alike:

```json
{ "op_id": "0193f9…o77", "status": "flagged", "flags": ["possible_duplicate"],
  "record": { "id": "0193f9…v31", "number": "WP-26-T9KD-0004", "lookalike_of": "0193f9…v12" } }
```

**11. Audit events:** `core.sync.duplicate.flagged` (subject, look-alike ID), `core.sync.duplicate.cleared` (subject, user). Replays are counted in `sync_batches.replayed`, not audited one by one.

**12. AI:** No. (An AI draft confirmed twice is stopped by the same record-ID rule, because the confirm screen creates the ID once.)

**13. Acceptance criteria**

AC-M25.03-01. Given batch `…b021` with 40 ops was applied and its response lost, when the phone sends `…b021` again, then the server returns the same 40 results and no new record, movement or ledger entry exists.

AC-M25.03-02 (negative). Given op `…o12` was applied in batch `…b021`, when it arrives again inside batch `…b022` with a changed payload, then its stored result is returned and the change is not applied.

AC-M25.03-03 (negative). Given a web sale form, when Save is clicked twice within 300 ms, then exactly one voucher exists and the second response carries `meta.replayed = true`.

AC-M25.03-04 (offline). Given the owner recorded a wage payment of ৳1,500.00 to করিম on 16/12/2026 and the manager records the same offline, when the manager's phone syncs, then the second payment is saved with flag `possible_duplicate` and op result `flagged`, and both users see it on PG-A66.

AC-M25.03-05. Given a flagged look-alike, when the owner taps "দুটোই ঠিক আছে", then the flag is removed, both payments stay, and `core.sync.duplicate.cleared` is audited.

---

### M25.05 · Pull and push contract (API definition)

**M25.05 · Pull and push contract (API definition) · MS2 · Core · M25 (`core.sync`) · depends on M25.01, M31.01, M31.04, M02.03 · tables `sync_changes` (with `txid`, addition), `sync_batches`, `sync_op_results`, `user_devices` · every synced entity**

**1. Description and user story**

This feature completes the §3.0.6 contract that M25.01 started. It lists every entity that travels in MS2, which actions a phone may push for each, how the server builds the change feed so that no change is ever skipped, what each user receives (only switched-on modules and only what the role may view), how much history a phone keeps, and what happens when a role or a module changes. Module manifests declare their entities; adding a module adds its entities without changing the sync code.

As a manager, I want the activities that the owner entered on the web to appear on my phone the next time it syncs so that we never do the same work twice.

As a viewer whose role lost the ledger view, I want the ledger data to disappear from my phone so that I do not keep what I may no longer see. (Owner's view: removing a right also removes the data from the phone.)

**2. Input fields** (contract fields; no user form)

Push op (additions to §3.0.6 and M25.01):

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `entity` | — | string | Y | An entity in BR-M25.05-01 whose module is on | — | — | `sync_op_results.entity` | Y |
| `action` | — | enum | Y | `create`, `update`, `archive`, `reverse` (§3.0.6) and, new, `transition` and `delete`; only those BR-M25.05-01 allows for the entity | — | — | Outbox | Y |
| `payload.to` | — | string | Y for `transition` | A status reachable from the current one (entity type rules) | — | — | Outbox | Y |
| `payload.reason` | — | string | Y for `reverse`, and for `transition` where the type asks | 10–250 characters | — | — | Outbox | Y |

Pull request and response:

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `business_id` | — | uuid | Y | Active membership | — | — | Query | N |
| `cursor` | — | opaque string | N | As returned by the server; empty = first download | Empty | Per (device, business) | Phone | Y |
| `limit` | — | integer | N | 50–500 | 500 | — | Query | N |
| `entities` | — | list | N | Only for a re-download of listed entities (`resync_entities`) | All | — | Query | N |
| `config.purge_entities` | — | list | — (response) | Entities the user may no longer view | — | — | Phone deletes them | Y |

**3. Workflow and functional requirements**

Writing the change feed (server):

1. Every create, update, archive, reverse, transition or delete of a synced entity writes one `sync_changes` row in the same transaction, with the business, module key, entity, record ID, action (`upsert` or `delete`), and the transaction ID (`txid`, `pg_current_xact_id()`).
2. A posted voucher writes changes for the voucher, its stock movements, the affected `stock_balances` and `item_costs` rows, and its ledger entry.

Reading the feed (pull):

1. The server takes the visibility horizon `h = pg_snapshot_xmin(pg_current_snapshot())`: every transaction with an ID below `h` has finished.
2. It returns rows with `txid < h` and (`txid`, `seq`) after the cursor, ordered by (`txid`, `seq`), up to `limit`. The new cursor is the last (`txid`, `seq`) returned, encoded as an opaque string (BR-M25.05-02).
3. For each row it checks the module switch and the user's view permission for that entity (and, for vouchers, the voucher type's view key). Rows the user may not see are skipped but still move the cursor.
4. It loads the current record for each `upsert` (several changes to one record in the page become one), and sends `delete` as a tombstone with the ID only.
5. It adds the `config` block (M25.01, M26.06), now with `purge_entities` and `history_from`.

On the phone, one page is applied in one local transaction. A record with an unsent local change is not overwritten: the pulled copy is kept as its server copy and the local change stays visible until its op is answered (conflicts are M25.04, MS3).

Role or module change:

1. When a role gains view of an entity, the next pull lists it in `resync_entities`; the phone downloads that entity from scratch (`entities=…`, empty cursor) without stopping the normal feed.
2. When a role loses view of an entity, the next pull lists it in `purge_entities`; the phone deletes those local rows (and their unsent ops, after showing MSG-M25.05-03).
3. When a module is switched off, its menu disappears and its ops are held (M31.04); its local data is hidden, not deleted. Switched on again, its entities come in `resync_entities`.

FR-M25.05-01. Each module manifest shall declare its sync entities with: entity key, table, module key, view permission, pushable actions, and payload schema version. The sync code shall not list entities itself.

FR-M25.05-02. Push and online create, update and transition shall run the same application service and validation; a phone payload is the online request body (§3.0.6).

FR-M25.05-03. Every change of a synced entity shall write a `sync_changes` row in the same transaction, with `txid` (addition).

FR-M25.05-04. Pull shall return only rows from finished transactions, ordered by (`txid`, `seq`), with an opaque cursor, so that a change committed late is never skipped (BR-M25.05-02).

FR-M25.05-05. Pull shall filter by module switch and view permission; voucher rows also by the view key of their voucher type.

FR-M25.05-06. Pull shall send tombstones for deleted records and shall send each record's current state once per page.

FR-M25.05-07. Transaction history (vouchers, movements, ledger entries, activities) shall be pulled for the last 400 days (`sync.history_days`, `config.history_from`); masters, balances and open operations are pulled in full. Older history is read online (MSG-M25.05-04) [PROPOSED, OI-71].

FR-M25.05-08. The pull `config` shall carry `resync_entities` and `purge_entities` after role or module changes, and `resync_entities: ["*"]` when the cursor is older than the `sync_changes` horizon (BR-M26.06-02). After production is restored from a backup (Part 5b M26.02), a phone may hold ops and pulled records newer than the restore point. Its cursor was issued before the restore, so the pull answers `resync_entities: ["*"]` too (Part 5b FR-M26.02-14). Before that download the phone pushes its unsent ops and sends again, in their original order, its kept `done` ops received on or after `resend_since` (FR-M26.02-12). The server answers each like any op: an op the restore kept gets its stored result, and an op the restore lost is applied again with its original ID and number and the flag `resent_after_restore` (FR-M26.02-13). A download for `resync_entities: ["*"]` then replaces the phone's copy of the business: a local record that the download does not bring is removed from the phone, unless an op still on the phone (unsent, held or not sent) carries it (FR-M25.05-10) [PROPOSED]. Changes made only on the server in the lost window (web entries, settings) are sent again by no phone, so the download removes them from phones too; the owner gets NTF-35 to check and enter them again (FR-M26.02-16).

FR-M25.05-09. The phone shall apply each pulled page in one local transaction and store the new cursor in the same transaction.

FR-M25.05-10. The phone shall never overwrite a record that has an unsent op with pulled data; it keeps the pulled copy aside for M25.04.

FR-M25.05-11. A `transition` op shall be refused with `INVALID_TRANSITION` if the target status is not allowed from the current one; a `delete` op shall be refused with `INVALID_TRANSITION` if the record is referenced (M41.01).

FR-M25.05-12. The server shall keep the payload schema of every build at or above `min_push_build` readable (M25.07).

**4. Business rules**

BR-M25.05-01. MS2 entities (the module's manifest declares each; Part 3b adds the agriculture entities):

| Entity | Module | Push actions | View permission | Pulled |
|---|---|---|---|---|
| `business_config`, `field_definition`, `entity_type`, `member` | `core.registry`, `core.business` | — | Any member | Full |
| `account`, `ledger_entry` | `core.ledger` | — | `core.ledger.account.view`, `core.ledger.ledger.view` | Accounts full; entries 400 days |
| `item`, `unit_conversion` | `core.master` | create, update, archive | Any member | Full |
| `location_proposal` | `core.location` | create | Its proposer | Full |
| `stock_location` | `core.inventory` | create, update, archive | `core.inventory.stock.view` | Full |
| `stock_balance`, `item_cost` | `core.inventory` | — | `core.inventory.stock.view` | Full |
| `stock_movement` | `core.inventory` | — | `core.inventory.stock.view` | 400 days |
| `voucher` (types `stock_adjustment`, `opening_balance`) | `core.inventory` | create (`stock_adjustment`), reverse | The type's view key | 400 days |
| `asset` | `core.asset` (keys from the type's module) | create, update, archive, delete (land only, M33.01) | The type's view key (M33.01) | Full |
| `operation` | `core.operation` | create, update, transition, delete | The type's view key (M41.01) | Full while not completed or abandoned; closed ones 400 days |
| `activity` | `core.operation` | create, update, transition (cancel) | The type's view key | 400 days |
| `schedule`, `schedule_occurrence` | `core.operation` | create, update, transition | The type's view key | Active ones full; others 400 days |
| `document`, `attachment` | `core.document` | create, update, archive (`document`); create, update (caption, M05.04), delete (`attachment`) | `core.document.document.view` | Full (metadata only; files are fetched when opened) |
| `party` (workers, landlords; full M10 in MS3) | `core.party` | create, update, archive | `core.party.party.view` | Full |

BR-M25.05-02. Why the cursor is (`txid`, `seq`). Sequence numbers are taken when a row is inserted, not when its transaction commits. Example: transaction A (txid 9001) inserts `seq` 50 and is still running; transaction B (txid 9002) inserts `seq` 51 and commits. A pull that returned `seq` 51 and moved the cursor to 51 would never see 50. With the rule, the horizon is 9001 while A runs, so neither 50 nor 51 is returned (both have `txid` ≥ 9001). When A commits, both are returned in the order (9001, 50), (9002, 51).

BR-M25.05-03. History window example: on 16/12/2026 `history_from` is 11/11/2025 (400 days earlier). A viewer opening the ledger of October 2025 offline sees MSG-M25.05-04; online, the page reads it from the normal API.

BR-M25.05-04. Size example (sample farm, one year): 400 vouchers, 600 movements, 900 ledger lines, 1,200 activities, 150 masters ≈ 3,250 records of about 1 KB each ≈ 3.3 MB before compression; the first download is 7 pages of 500 changes.

BR-M25.05-05. Purge example: the owner changes Selim's role from Manager to Data entry, which has no `core.ledger.ledger.view`. Selim's next pull lists `ledger_entry` in `purge_entities`; the phone deletes the local ledger entries and shows MSG-M25.05-03.

**5. Ledger and stock effect:** None. The contract carries what the posting service already wrote.

**6. Status flow** (pull state per business on the phone)

| From | To | Who | Condition | Side effects |
|---|---|---|---|---|
| (none) | `first_download` | App | Business opened the first time, or `resync_entities: ["*"]` | MSG-M25.01-08 progress |
| `first_download` | `current` | App | `has_more = false` | Business usable in full |
| `current` | `partial_resync` | App | `resync_entities` lists some entities | Those entities download in the background; the rest works |
| `partial_resync` | `current` | App | Done | — |

**7. Permissions:** No new key. The view key of each entity decides what is pulled; the action key decides what may be pushed (FR-M02.03-02).

**8. Messages**

| ID | Key | Bangla | English |
|---|---|---|---|
| MSG-M25.05-01 | `core.sync.resync_running` | কিছু তথ্য নতুন করে নামানো হচ্ছে; কাজ চালিয়ে যেতে পারেন | Some data is being downloaded again; you can keep working |
| MSG-M25.05-02 | `core.sync.full_resync` | অনেকদিন পর সিঙ্ক হচ্ছে, তাই পুরো ব্যবসার তথ্য আবার নামানো হচ্ছে | It has been a long time since the last sync, so the whole business is being downloaded again |
| MSG-M25.05-03 | `core.sync.purged_no_access` | আপনার ভূমিকা বদলেছে, তাই কিছু তথ্য এই ফোন থেকে সরানো হয়েছে | Your role changed, so some data was removed from this phone |
| MSG-M25.05-04 | `core.sync.history_online` | {date}-এর আগের তথ্য দেখতে internet লাগবে | Data before {date} needs internet |
| MSG-M25.05-05 | `core.sync.local_change_pending` | আপনার বদল এখনো পাঠানো হয়নি; পাঠানো হলে সার্ভারের সাথে মেলানো হবে | Your change has not been sent yet; it will be matched with the server when it is sent |

**9. Edge cases**

| Category | Case | Expected behaviour |
|---|---|---|
| Empty data | A new business pulls with an empty cursor | Config, definitions, masters and accounts arrive; the feed is empty; `has_more = false` |
| Duplicates | The same record changed 5 times in one page | Sent once, in its current state |
| Duplicates | A pulled page is applied twice after a crash before the cursor was saved | Upserts are idempotent by ID; the cursor is saved in the same transaction (FR-M25.05-09) |
| Deleting a referenced record | A crop cycle created by mistake is deleted on the web | A tombstone removes it from phones; if a phone holds an unsent activity for it, that op is rejected with `NOT_FOUND` and shown in Not sent |
| Cancellation | The pull is interrupted by the network in the middle of page 4 | Page 4 is not applied; the cursor stays at the end of page 3 |
| Concurrency | A long posting transaction runs while phones pull | Its changes and every later change wait until it commits (BR-M25.05-02); nothing is skipped |
| 7 days offline | A phone pulls after 7 days with 2,000 changes | 4 pages; up to 10 pages per background run (M25.02) |
| Module disabled | `agri.labor` switched off | Its rows are skipped in the feed; local data hidden; switched on again → `resync_entities` for its entities |
| Permission removed | A viewer loses `core.ledger.ledger.view` | `purge_entities: ["ledger_entry"]`; local rows deleted (BR-M25.05-05) |
| Closed period | Entries posted late on another phone | Arrive like any change; the record carries `posted_late` |
| Mixed digits | — | N/A: the API uses ASCII digits; the app formats for display |
| Very large values | A business with 50,000 ledger lines in the window | 100 pages; the app opens after config, definitions, masters and accounts; the rest continues with progress (BR-M25.01-07) |

**10. API**

```
POST /sync/push                                       token (§3.0.6; actions now include transition and delete)
→ { "batch_id": "0193fa…b031", "device_id": "…0777", "app_build": 132,
    "ops": [ { "op_id": "0193fa…o01", "business_id": "…f001", "entity": "operation", "action": "transition",
               "id": "…cc03", "base_version": 4, "device_time": "2026-12-16T17:20:00+06:00", "payload_schema": 4,
               "depends_on": [], "payload": { "to": "harvesting" } } ] }
← 200 { "results": [ { "op_id": "0193fa…o01", "status": "applied", "record": { "id": "…cc03", "status": "harvesting", "version": 5 } } ] }

GET /sync/pull?business_id=…f001&cursor=eyJ4IjoiOTAwMSIsInMiOjUwfQ&limit=500     token
← 200 { "changes": [
          { "entity": "stock_balance", "action": "upsert", "record": { "item_id": "…i28", "stock_location_id": "…s01", "qty_base": "720.000" } },
          { "entity": "operation", "action": "delete", "id": "…cc09" } ],
        "next_cursor": "eyJ4IjoiOTAwMiIsInMiOjUxfQ", "has_more": false,
        "config": { "menu_version": 9, "field_definitions_version": 14, "master_version": 42, "locations_version": 5,
                    "enabled_modules": ["…"], "consent_required": [], "resync_entities": [], "purge_entities": [],
                    "history_from": "2025-11-11", "server_time": "2026-12-16T17:21:00+06:00" } }

GET /sync/pull?business_id=…f001&entities=ledger_entry&cursor=&limit=500     token (re-download of listed entities)
Errors: NOT_FOUND (not a member), TOKEN_EXPIRED, VALIDATION_FAILED (a cursor that cannot be decoded → the phone pushes its unsent ops, then starts a full re-download). A well-formed cursor issued before a production restore is not an error: HTTP 200 with `resync_entities: ["*"]` (Part 5b FR-M26.02-14).
```

The cursor is opaque: phones store and return it and never read it.

**11. Audit events:** None new. Push batches are audited by M25.01 (`core.sync.batch.received`); each applied op by its own feature.

**12. AI:** No.

**13. Acceptance criteria**

AC-M25.05-01 (concurrency). Given transaction A writes a change with `seq` 50 and stays open while transaction B writes `seq` 51 and commits, when a phone pulls, then neither change is returned; after A commits, the next pull returns both in the order 50, 51.

AC-M25.05-02 (negative). Given a role without `core.ledger.ledger.view`, when the user pulls, then no `ledger_entry` change is returned and the cursor still advances past them.

AC-M25.05-03. Given the owner changes Selim from Manager to Data entry, when Selim's phone pulls, then `purge_entities` includes `ledger_entry`, the local ledger rows are deleted, and MSG-M25.05-03 is shown.

AC-M25.05-04 (offline). Given a manager edited plot "উত্তরের জমি" offline (unsent) and the owner renamed it on the web, when the manager's phone pulls, then the local edit stays visible with MSG-M25.05-05 and the server copy is stored aside.

AC-M25.05-05. Given a phone with a cursor older than 90 days, when it pulls, then `resync_entities` is `["*"]`, its unsent ops are pushed first, and the business is downloaded again with MSG-M25.05-02.

AC-M25.05-06 (negative). Given a crop cycle in status `completed`, when a phone pushes a `transition` to `harvesting`, then the result is `rejected` with `INVALID_TRANSITION`.

---

### M25.06 · Device protection, lock and wipe

**M25.06 · Device protection, lock and wipe · MS2 · Core · M25 (`core.sync`) · depends on M01.02 (PIN), M01.05 (devices), M02.03 (member removal), M25.01 · tables `user_devices`; phone secure storage and databases · no entity type**

**1. Description and user story**

A farmer's phone is often shared with family and sometimes lost. This feature fixes how the app protects the data on it: the PIN lock at start and after 5 minutes in the background (rules from M01.02), an optional fingerprint unlock, no screenshots of the PIN and password screens and no data in the recent-apps preview, photos kept inside the app rather than in the gallery, a second account on the same phone with its own PIN, and the wipe that runs when a phone is signed out or its user is removed from a business. It also states plainly what it cannot do: data entered on a lost phone and never sent cannot be recovered.

As a farmer whose son also uses the phone, I want my farm accounts to open only with my PIN so that my son cannot see or change them.

As an owner whose manager lost his phone, I want to cut that phone off from my business at once so that nobody can see my accounts on it.

**2. Input fields**

Security settings (PG-A60, section "এই ফোন"):

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `biometric_unlock` | আঙুলের ছাপ দিয়ে খুলুন / Unlock with fingerprint | bool | N | Only if the phone has a fingerprint sensor with at least one fingerprint enrolled | false | Per user per phone | Secure storage | Y |
| `lock_after_minutes` | কতক্ষণ পরে লক হবে / Lock after | select | Y | 1, 5, 15 minutes in the background [PROPOSED] | 5 (`auth.app_lock_after_minutes`) | Per user per phone | Secure storage | Y |
| `second_account` | আরেকটি অ্যাকাউন্ট যোগ করুন / Add another account | action | — | At most 2 accounts per phone (`sync.max_accounts_per_phone`) | — | — | Common storage | N (sign-in needs internet) |

**3. Workflow and functional requirements**

Lock:

1. The app shows the PIN screen (PG-A08) at start and after the chosen minutes in the background. PIN rules and wrong-PIN waits are those of M01.02 (BR-M01.02-05).
2. If fingerprint unlock is on, the fingerprint prompt appears first; "PIN দিন" is always available. After 3 failed fingerprints, only the PIN is accepted until the next correct PIN [PROPOSED].
3. The PIN, password and OTP screens set Android `FLAG_SECURE` (no screenshot, no screen recording). The app hides its content in the recent-apps preview.

Photos and files:

1. The in-app camera saves straight into the app's private storage, never into the phone's gallery. Picking an existing photo from the gallery copies it in; the original stays where it was.
2. Cached copies of downloaded files live in the app's private cache and are deleted with the business data.

Second account on one phone:

1. "আরেকটি অ্যাকাউন্ট যোগ করুন" (PG-A60) asks for the other person's mobile number and password (M01.02) and a PIN for that account on this phone.
2. Each account has its own folder `u_<user_id>`, its own keys and its own PIN (FR-M25.01-02). PG-A08 shows the two names; choosing one asks for that account's PIN.
3. Pushes for the account not in use show only their lock-screen text; tapping one asks for that account's PIN.

Wipe:

| Trigger | What the phone does | What the server records |
|---|---|---|
| `DEVICE_REVOKED` on any request (signed out from another device, account deleted, admin lock) | Deletes every database, key, cached file and the PIN of that user; clears the push token; shows the sign-in screen | `revoked_at` set when the action was taken; the response time is logged |
| `wipe_business_ids` contains a business (member removed, member left, business closed) | Pushes that business's unsent ops first (72-hour rule, M02.03), then deletes that business's database file, key and cached files; shows MSG-M25.01-11 | `POST /me/devices/current/wipe-done` → audit `core.sync.device.wiped`; the ID leaves `wipe_business_ids` |
| Log out | As FR-M01.02-08 | Token deleted |

Lost phone:

1. From any other signed-in phone or the web, PG-A60 → "ফোন" lists the user's phones with the last sync time; "এই ফোন বন্ধ করুন" signs it out (M01.05). The owner may also remove the member (M02.03).
2. The lost phone wipes at its next contact. If it never connects again, its data stays encrypted behind the PIN (SQLCipher, FR-M25.01-01).
3. Entries on the lost phone that were never sent cannot be recovered; PG-A60 shows MSG-M25.06-05 with the phone's last sync time so the owner knows from when entries may be missing.

FR-M25.06-01. The app shall lock at start and after `lock_after_minutes` in the background, and unlock only with the user's PIN or, if switched on, the user's fingerprint through Android BiometricPrompt (class 3 "strong" biometrics only) [PROPOSED, OI-69].

FR-M25.06-02. Fingerprint unlock shall be a convenience on top of the PIN: switching it on needs the PIN, and the PIN shall always remain available.

FR-M25.06-03. The PIN, password, OTP and PIN-change screens shall prevent screenshots and screen recording; the app shall hide its content in the recent-apps preview.

FR-M25.06-04. Photos taken in the app shall be stored only in the app's private storage and never written to the phone's shared gallery.

FR-M25.06-05. A phone shall hold at most 2 accounts [PROPOSED, OI-69]; each with its own folder, keys and PIN. One account shall never open another's data without that account's PIN.

FR-M25.06-06. On `DEVICE_REVOKED` the app shall delete all local data of that user before showing any other screen, also when it receives the code in the background.

FR-M25.06-07. On a business wipe the app shall push that business's unsent ops first, then delete its database file, key and cached files, then report `wipe-done`.

FR-M25.06-08. If the push before a business wipe fails (no network), the wipe shall wait at most 72 hours from the time the phone learned of the removal, then delete anyway and show the count of entries not sent (MSG-M02.03-05).

FR-M25.06-09. PG-A60 shall list the user's phones with model, device code, last sync time and "এই ফোন বন্ধ করুন" (M01.05), and shall show MSG-M25.06-05 for a phone that has not synced for more than 1 day.

FR-M25.06-10. The app shall check device integrity at sign-in (rooted phone or emulator) and show MSG-M25.06-06 as a warning; it shall not block use [PROPOSED].

FR-M25.06-11. The app shall exclude its files from Android backup and shall not store business data on removable storage (FR-M25.01-11).

**4. Business rules**

BR-M25.06-01. Lock timing example: রহিম leaves the app at 10:00 to take a call; with `lock_after_minutes` = 5, returning at 10:04 opens without PIN, returning at 10:06 asks for the PIN.

BR-M25.06-02. Second account example: রহিম (owner of "রহিম খামার") and his son সুমন (data entry in "রহিম খামার" and owner of "সুমন ট্রেডার্স") share one phone. Both sign in once. PG-A08 shows "রহিম উদ্দিন" and "সুমন"; each opens with his own PIN. The phone holds `u_<রহিম>/b_<রহিম খামার>.db`, `u_<সুমন>/b_<রহিম খামার>.db` and `u_<সুমন>/b_<সুমন ট্রেডার্স>.db`, each with its own key. সুমন's copy of "রহিম খামার" shows only what a data-entry role may see.

BR-M25.06-03. Limits of protection: both accounts live inside one app, so the separation relies on the PIN and on separate keys, not on Android user profiles. A rooted phone can defeat it. This is stated in the privacy notice (M26.04).

BR-M25.06-04. Wipe order example: the owner removes manager সেলিম at 11:00 on 16/12/2026. সেলিম's phone, offline, comes online at 09:00 on 18/12/2026 with 6 unsent ops made before 11:00 on 16/12/2026 and 2 made after. The 6 are applied (within 72 hours), the 2 are rejected; the phone deletes the business and shows "…২টি এন্ট্রি গ্রহণ করা যায়নি" (MSG-M02.03-05).

**5. Ledger and stock effect:** None. Wiped unsent entries were never posted, so the books are not changed by a wipe.

**6. Status flow** (app lock state on the phone)

| From | To | Who | Condition | Side effects |
|---|---|---|---|---|
| `locked` | `unlocked` | User | Correct PIN or fingerprint | Wrong-PIN count reset |
| `unlocked` | `locked` | App | Start, or `lock_after_minutes` in the background, or "লক করুন" | Screens hidden |
| `locked` | `password_required` | App | 10 wrong PINs (BR-M01.02-05) | Needs internet |
| any | `wiped` | App | `DEVICE_REVOKED` | All data of the user deleted |

**7. Permissions:** No new key. Signing out one's own phones needs no permission; removing a member is M02.03 (Owner).

**8. Messages**

| ID | Key | Bangla | English |
|---|---|---|---|
| MSG-M25.06-01 | `core.sync.lock.biometric_offer` | পরের বার থেকে আঙুলের ছাপ দিয়ে খুলবেন? PIN-ও কাজ করবে। | Unlock with your fingerprint from next time? The PIN will still work. |
| MSG-M25.06-02 | `core.sync.lock.biometric_failed` | আঙুলের ছাপ মেলেনি। PIN দিয়ে খুলুন। | Fingerprint not recognised. Open with your PIN. |
| MSG-M25.06-03 | `core.sync.device.second_account` | এই ফোনে আরেকটি অ্যাকাউন্ট যোগ করবেন? প্রত্যেকের ডাটা আলাদা থাকবে, নিজের PIN দিয়ে খুলতে হবে। | Add another account to this phone? Each person's data stays separate and opens with their own PIN. |
| MSG-M25.06-04 | `core.sync.device.account_limit` | এক ফোনে সর্বোচ্চ {max}টি অ্যাকাউন্ট রাখা যায় | At most {max} accounts can be kept on one phone |
| MSG-M25.06-05 | `core.sync.device.lost_phone` | এই ফোন শেষ পাঠিয়েছে {time}-এ। এর পরের না-পাঠানো এন্ট্রি ফেরত পাওয়া যাবে না। | This phone last sent data at {time}. Entries made after that and never sent cannot be recovered. |
| MSG-M25.06-06 | `core.sync.device.integrity_warning` | এই ফোনের নিরাপত্তা দুর্বল (root করা বা নকল ফোন)। হিসাবের ডাটা ঝুঁকিতে থাকতে পারে। | This phone's security is weak (rooted or emulated). Your accounts data may be at risk. |
| MSG-M25.06-07 | `core.sync.lock.lock_now` | এখনই লক করুন | Lock now |
| MSG-M25.06-08 | `core.sync.device.choose_account` | কোন অ্যাকাউন্ট খুলবেন? | Which account do you want to open? |

**9. Edge cases**

| Category | Case | Expected behaviour |
|---|---|---|
| Empty data | The phone has no fingerprint enrolled | The switch is hidden |
| Duplicates | The same person tries to add their own account a second time | Refused: the account is already on this phone; PG-A08 opens it |
| Deleting a referenced record | The user deletes the only fingerprint in Android settings | Android invalidates the key; the app turns fingerprint unlock off and asks for the PIN |
| Cancellation | The user cancels the fingerprint prompt | The PIN pad shows |
| Concurrency | `DEVICE_REVOKED` arrives during a save | The save's local transaction finishes or rolls back; the wipe runs right after; nothing is half deleted |
| 7 days offline | The phone was signed out from the web while offline for 7 days | Unlock with PIN works offline (the phone does not know yet); at its first contact it gets `DEVICE_REVOKED` and wipes; its unsent entries are lost (the sign-out warning said so, M01.05) |
| Module disabled | — | N/A: device protection does not depend on business modules |
| Permission removed | A member is removed while the phone is offline | Business wipe at the next contact after pushing allowed ops (BR-M25.06-04) |
| Closed period | — | N/A |
| Mixed digits | PIN typed with Bangla digits "২৫৮০" | Converted before checking (BR-M01.01-09) |
| Very large values | A business database of 300 MB is wiped | File deletion and key deletion take seconds; the key is deleted first, so the file is unreadable even if the deletion is interrupted |

**10. API**

```
GET  /me/devices                                         token
← 200 [ { "id": "…0777", "device_code": "K7Q2", "model": "Samsung A05", "last_push_at": "2026-12-12T08:00:00+06:00",
          "last_pull_at": "2026-12-12T08:01:00+06:00", "current": false } ]
DELETE /me/devices/{id}                                  token (M01.05)

POST /me/devices/current/wipe-done                       token
→ { "business_ids": ["…f003"], "unsent_rejected": 2 }
← 204
```

The integrity check uses the platform's attestation service through the app; its verdict is logged with the sign-in and never blocks it [PROPOSED].

**11. Audit events:** `core.sync.device.wiped` (device, businesses, count of entries not accepted), `core.account.device.revoked` (M01.05), `core.sync.device.integrity_warning` (device, verdict).

**12. AI:** No.

**13. Acceptance criteria**

AC-M25.06-01 (offline). Given রহিম's phone is offline and the app was in the background for 6 minutes, when he returns, then PG-A08 asks for the PIN, and the correct PIN opens the app without contacting the server.

AC-M25.06-02 (negative). Given the PIN screen is open, when the user takes a screenshot, then Android blocks it, and the recent-apps preview of the app is blank.

AC-M25.06-03. Given a photo taken in the activity form, when the phone's gallery is opened, then the photo is not there, and it is in the app's private storage.

AC-M25.06-04. Given সেলিম was removed at 11:00 on 16/12/2026 and his phone holds 6 ops made before and 2 after, when the phone reconnects on 18/12/2026, then 6 are applied, 2 rejected, the business database file and key are deleted, and `core.sync.device.wiped` is recorded with 2 not accepted.

AC-M25.06-05 (negative). Given রহিম and সুমন share one phone, when সুমন enters his own PIN at রহিম's name on PG-A08, then the app does not open and counts a wrong PIN for রহিম.

AC-M25.06-06. Given a phone receives `DEVICE_REVOKED` in a background sync, when the user opens the app, then no business data exists on the phone and the sign-in screen is shown.

---

## 3.15 M31 · Module Registry, Business Type & Field Definition (`core.registry`) — MS2 part

| Item | Value |
|---|---|
| Release and milestone | R1 · MS2 (M31.07). M31.01–M31.06 are MS1 (Part 2b). |
| Actors | Every app and web user (fills forms); Super and Rollout admins (preview on PG-D13) |
| Depends on | M31.06 (definitions and server validation), M31.05 (screens), M25.05 (definitions reach the phone) |
| Tables | Read only: `entity_types`, `field_definitions`; phone copy of both |
| Switch off | Never (always on, §2.2) |

### M31.07 · Form generated from field definitions (app and web)

**M31.07 · Form generated from field definitions (app and web) · MS2 · Core · M31 (`core.registry`) · depends on M31.06, M31.05, M25.05 · tables `entity_types`, `field_definitions` (read); phone copy · every entity type with type fields (asset, operation, activity, document, item, party, voucher, business)**

**1. Description and user story**

Every form has fixed core fields, coded per entity, followed by type fields built from field definitions (Part 1 §4.5). This feature is the form builder in Flutter and on the web. It maps each data type to a widget, orders the fields, applies the same rules as the server while the user types, shows and hides fields live by `visible_if`, shows computed fields read-only, keeps drafts safe when definitions change, and shows the same fields on record details. A field an admin adds on PG-D13 appears in the app at the next pull, without an app update. Part 1 FR-M31.07-R01 to R05 stay in force; this feature adds to them.

As a farmer, I want the plot form to ask only what fits my plot so that it stays short. Example (sample): রহিম adds "নদীর ধারের জমি" and picks ownership "বর্গা"; the field "মালিকের ভাগ (%)" appears and is required; the lease dates stay hidden.

As a rollout admin, I want a field I add today to appear on every phone after its next sync so that we can collect it in the pilot without a release.

**2. Input fields** (the render contract the builder reads from each definition; the user's inputs are the fields themselves)

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `field_key` | — | string | Y | From the definition | — | Per (entity, type) | JSONB key in `attributes`, `meta` or `data` | Y |
| `label`, `help` | লেবেল, সাহায্য / Label, help | string | Y, N | In the user's language, else the other (FR-M31.07-R05) | — | — | Definition | Y |
| `data_type` | — | enum | Y | Part 1 §4.5 list | — | — | Definition | Y |
| `rules` | — | object | N | M31.06 keys plus `default`, `min_field`, `max_field` (additions, BR-M31.07-04) | — | — | Definition | Y |
| `sort` | — | integer | Y | 0–999 | 100 | — | Definition | Y |
| `retired_at` | — | timestamp | N | Set by the server when the field is retired (M31.06); never accepted from a client [PROPOSED] | — | — | Definition | Y |
| `fields_version` | — | integer | Y | The `field_definitions_version` the form was built with | Current | — | Local draft | Y |

**3. Workflow and functional requirements**

Building a form:

1. The app reads the synced definitions for (entity, type) whose module is on, leaves out retired fields, and orders them by `sort`, then `field_key`.
2. Core fields come first, in their coded order. Type fields follow. Required type fields and the first 4 optional ones are shown; the remaining optional ones sit under "আরও তথ্য (ঐচ্ছিক)", closed by default [PROPOSED].
3. Each field gets the widget of Part 1 §4.5; `rules.system` fields are read-only.
4. A type module may prefill values through a form hook in code (for example the crop cycle's cultivated area from the plot's area, Part 3b). Static defaults come from `rules.default`.

While typing:

1. `visible_if` is evaluated after every change of the field it names, including core columns such as `ownership`. A field that becomes hidden keeps its value only until save; hidden fields are not validated and not sent (FR-M31.07-R02).
2. Each field is validated when it loses focus and all fields on save, with the server's rule set (BR-M31.07-02) and the global messages of §3.0.13. Errors show under the field in words, and the form scrolls to the first one.
3. Computed (`system`) fields show a value the app works out for display, marked "আনুমানিক" until the server's value arrives (FR-M25.01-15).

Drafts:

1. An unsaved create form is kept as a local draft for 7 days with its `fields_version` [PROPOSED].
2. When a draft is reopened after the definitions changed, the form is rebuilt with the new definitions; values of fields that still exist are kept; values of removed or retired fields are dropped with MSG-M31.07-05; everything is validated again.

Details and old values:

1. Record details list each non-empty type field as label and formatted value in `sort` order.
2. Retired fields with a value appear read-only under "পুরনো তথ্য" (FR-M31.07-R03). A retired option shows its label with "(বাদ দেওয়া বিকল্প)".
3. A value whose data type this build does not know is shown as plain text with MSG-M31.07-03; the form cannot be saved if that field is required.

Web: the business panel builds the same forms from the same definitions with the web widgets of §4.5; PG-D13 uses the same builder for its preview.

FR-M31.07-01. The app and the web shall build type fields only from the definitions of enabled modules and active fields; no type field shall be hard-coded in a screen.

FR-M31.07-02. Fields shall be ordered by `sort`, then `field_key`; core fields always come before type fields.

FR-M31.07-03. Optional type fields after the fourth shall be grouped under "আরও তথ্য (ঐচ্ছিক)"; required fields are never grouped away [PROPOSED].

FR-M31.07-04. The client shall apply the same rules as `FieldValidator` (M31.06), including `visible_if`, `min_field` and `max_field`; the server validates again and decides.

FR-M31.07-05. `visible_if` shall be re-evaluated live; a hidden field shall not be validated or sent, and a `required` rule applies only while the field is visible.

FR-M31.07-06. `system` fields shall be read-only; a value computed on the phone is for display only and is replaced by the server's.

FR-M31.07-07. A `unit` field shall offer only units of its `dimension` and store `{ "value", "unit" }` with the unit key (BR-M31.06-06).

FR-M31.07-08. A `select` with 5 or fewer active options shall show chips, more than 5 a searchable bottom sheet; retired options are not offered for new input.

FR-M31.07-09. A draft shall carry its `fields_version`; reopening it after a change shall rebuild the form as in workflow "Drafts" step 2.

FR-M31.07-10. When the server rejects an op for a type field (`UNKNOWN_FIELD` or `VALIDATION_FAILED`), the app shall reopen the record with the field errors (FR-M31.07-R04).

FR-M31.07-11. Numbers shall be typed with either digit set, stored as JSON numbers rounded to `decimals`, and shown in the user's digits (BR-TXT-03, FR-M31.06-07).

FR-M31.07-12. Every generated field shall have a visible label (not a placeholder only), a touch target of at least 48 dp, and error text in words (FR-UI-09).

FR-M31.07-13. Record details shall show type fields from the same definitions, with retired values under "পুরনো তথ্য".

FR-M31.07-14. A form shall render within 300 ms for 30 type fields on the reference phone (FR-UI-10) [PROPOSED].

**4. Business rules**

BR-M31.07-01. Plot form example (Part 1 seed, entity `asset`, type `land`): core fields name, ownership, landlord (when not own), location; type fields in `sort` order: area value (10), area unit (20), area in decimals (30, computed, read-only), landlord share (40, visible if ownership = borga, required when visible), lease from (50) and lease to (60) (visible if ownership = lease), land level (70); soil type, irrigation source, mouza, dag no. and khatian no. are optional fields after the fourth and sit under "আরও তথ্য (ঐচ্ছিক)".

BR-M31.07-02. Rule set used on both sides: `required`, `min`, `max`, `decimals`, `max_length`, `min_length`, `pattern`, `options`, `max_items`, `dimension`, `visible_if`, `min_date`, `max_date` (`"today"` allowed), `min_field`, `max_field`, `default`. The messages are the global keys `core.validation.required`, `.min`, `.max`, `.decimals`, `.max_length`, `.min_length`, `.pattern`, `.date_future`, `.exists` (for an option), and the new `core.validation.not_before_field` and `core.validation.not_after_field` (MSG-M31.07-08, -09).

BR-M31.07-03. Draft example: on 16/12/2026 a manager starts a plot with `flood_risk` = "sometimes" (`fields_version` 14), but does not save. On 17/12/2026 the field is retired (version 15). Reopening the draft on 18/12/2026 rebuilds the form without `flood_risk`, drops its value and shows "ফর্ম বদলেছে: বন্যার ঝুঁকি আর নেই, তাই বাদ দেওয়া হয়েছে".

BR-M31.07-04. New rule keys (additions to M31.06, used by the Part 1 seed): `default` (a static value of the field's type for new records; for example `document_language` default `bn`, `low_stock_alert` default true), `min_field` and `max_field` (the key of another `date`, `number` or `integer` field of the same type that this value may not be before or after; for example `lease_to` has `min_field: "lease_from"`). The server's `FieldValidator` enforces `min_field` and `max_field` too.

BR-M31.07-05. Computed display example: area value 33 in unit বিঘা (business conversion 33 শতাংশ per বিঘা, BR-UNIT-01) shows "১০৮৯ শতাংশ (আনুমানিক)" until the server returns `area_dec` = 1089.0000.

**5. Ledger and stock effect:** None.

**6. Status flow** (local draft of a create form)

| From | To | Who | Condition | Side effects |
|---|---|---|---|---|
| (new) | `draft` | App | The user typed in a new form and left it | Kept 7 days |
| `draft` | (saved record) | User | Save | Draft removed |
| `draft` | (removed) | User or app | "মুছে ফেলুন" (MSG-M31.07-06), or 7 days passed | — |

**7. Permissions:** No new key. A form opens only if the user has the create or update key of its entity type; read-only details need the view key.

**8. Messages**

| ID | Key | Bangla | English |
|---|---|---|---|
| MSG-M31.07-01 | `core.registry.form.more_info` | আরও তথ্য (ঐচ্ছিক) | More details (optional) |
| MSG-M31.07-02 | `core.registry.form.old_values` | পুরনো তথ্য | Older details |
| MSG-M31.07-03 | `core.registry.form.update_app` | এই তথ্য দেখাতে app-এর নতুন সংস্করণ লাগবে | A newer app version is needed to show this |
| MSG-M31.07-04 | `core.registry.form.draft_restored` | {date}-এর অসমাপ্ত এন্ট্রি খোলা হয়েছে | The unfinished entry from {date} has been opened |
| MSG-M31.07-05 | `core.registry.form.draft_fields_changed` | ফর্ম বদলেছে: {fields} আর নেই, তাই বাদ দেওয়া হয়েছে | The form has changed: {fields} no longer exist and were removed |
| MSG-M31.07-06 | `core.registry.form.discard_draft` | অসমাপ্ত এন্ট্রিটি মুছে ফেলবেন? | Delete the unfinished entry? |
| MSG-M31.07-07 | `core.registry.form.option_retired` | (বাদ দেওয়া বিকল্প) | (retired option) |
| MSG-M31.07-08 | `core.validation.not_before_field` | {field}-এর আগের হতে পারবে না | Cannot be before {field} |
| MSG-M31.07-09 | `core.validation.not_after_field` | {field}-এর পরের হতে পারবে না | Cannot be after {field} |
| MSG-M31.07-10 | `core.registry.form.estimated` | আনুমানিক | Estimated |

**9. Edge cases**

| Category | Case | Expected behaviour |
|---|---|---|
| Empty data | A type with no type fields (activity `weeding`) | Only core fields; no "আরও তথ্য" section |
| Duplicates | Two definitions with the same `sort` | Ordered by `field_key` (FR-M31.07-02) |
| Deleting a referenced record | An option held by a record is retired | The record shows its label with "(বাদ দেওয়া বিকল্প)"; editing keeps it unless the user changes it; it is not offered for new input |
| Cancellation | The user backs out of a half-filled plot form | Draft kept (MSG-M31.07-04 on return); "মুছে ফেলুন" removes it |
| Concurrency | Definitions change while a form is open | The open form keeps its version; the server validates on save; a rejection reopens it with field errors (FR-M31.07-10) |
| 7 days offline | The phone has `fields_version` 14 for 7 days while the server is at 16 | Forms use 14; ops are validated by the server against 16 with the stricter-rule allowance of FR-M31.06-05; a rejected op reopens the record |
| Module disabled | `agri.harvest` off | Its fields on other entities (voucher `harvest`) are not built; existing values stay hidden |
| Permission removed | The user loses update rights while a form is open | Save returns `FORBIDDEN` (or the op is rejected); the draft is kept |
| Closed period | — | N/A: forms do not post |
| Mixed digits | Area typed "৩৩.৫" | Stored as 33.5; shown "৩৩.৫" in Bangla |
| Very large values | A type with 60 fields | Required and the first 4 optional fields shown; the rest under "আরও তথ্য"; the form still renders within the FR-M31.07-14 budget on the web, and within 600 ms on the phone [PROPOSED] |

**10. API** (no new endpoint; the builder reads `GET /registry/field-definitions` and the sync entity `field_definition`, M31.06)

Definition as the builder receives it:

```json
{ "entity": "asset", "type_key": "land", "fields_version": 14,
  "fields": [
    { "key": "share_pct", "label_bn": "মালিকের ভাগ (%)", "label_en": "Landlord share (%)", "data_type": "number",
      "rules": { "required": true, "min": 0, "max": 100, "decimals": 2, "visible_if": { "field": "ownership", "in": ["borga"] } }, "sort": 40 },
    { "key": "lease_to", "label_bn": "লিজ শেষ", "label_en": "Lease to", "data_type": "date",
      "rules": { "min_field": "lease_from", "visible_if": { "field": "ownership", "in": ["lease"] } }, "sort": 60 } ] }
```

Save payload part built by the form (core fields plus the JSONB object):

```json
{ "name": "নদীর ধারের জমি", "ownership": "borga", "counterparty_party_id": "…p45",
  "attributes": { "area_value": 40, "area_unit": "decimal", "share_pct": 50 } }
```

**11. Audit events:** None. Forms produce records whose own features audit them.

**12. AI:** No in this feature. The AI entry beta (M36, Part 5) fills the same generated forms; the user confirms them as usual.

**13. Acceptance criteria**

AC-M31.07-01. Given the plot form with ownership "own", when the user changes ownership to "borga", then "মালিকের ভাগ (%)" appears as required and the lease dates stay hidden; changing back to "own" hides it and it is not sent.

AC-M31.07-02 (negative). Given ownership "lease" with lease from 01/07/2026, when the user enters lease to 01/06/2026, then MSG-M31.07-08 shows under "লিজ শেষ" and the form cannot be saved.

AC-M31.07-03 (offline). Given a rollout admin adds an optional field to `land` and the phone pulls the new definitions, when the user opens the plot form offline, then the field appears in its `sort` place without an app update.

AC-M31.07-04. Given a draft built with `fields_version` 14 containing `flood_risk`, when it is reopened after the field was retired, then the value is dropped and MSG-M31.07-05 names the field.

AC-M31.07-05 (negative). Given a server copy with a stricter rule that the phone does not know yet, when the op is rejected with `VALIDATION_FAILED` for `share_pct`, then the record reopens with the error under that field.

---

## 3.16 M33 · Asset Register (`core.asset`) — MS2 part

| Item | Value |
|---|---|
| Release and milestone | R1 · MS2 (M33.01). M33.02 (profit and loss by asset) is MS3. M33.03 and M33.04 are R3; M33.05 is R4. |
| Actors | Owner, Manager, Data entry, Viewer (rights from the module that owns each asset type) |
| Depends on | M31.06 and M31.07 (type fields), M04.03 (units), M03.06 (location), parties (landlords; full M10 in MS3) |
| Tables | `assets`, `parties`, `party_roles` |
| Switch off | No while `agri.farm` is on [ASSUMPTION — OI-06] |

### M33.01 · Asset register: code, type, ownership and counterparty

**M33.01 · Asset register: code, type, ownership and counterparty · MS2 · Core · M33 (`core.asset`) · depends on M31.06, M31.07, M04.03, M03.06 · tables `assets`, `parties`, `party_roles` · entity types `asset/land`, `asset/machine`, `asset/store`**

**1. Description and user story**

One register holds everything the business uses to produce: in R1 land plots, machines and store buildings. Each asset has a code, a name, a type, how it is held (own, lease, borga, rented in) and from whom, an optional location, purchase date and cost, and its type fields. The plot screens (M05, Part 3b), the machine screens (M07.04, Part 3b) and stores (M09.01) are built on it. This feature fixes the rules they share: codes, ownership, cost as information only, archive and delete, and rights that come from the module owning each type. Costs and income can later be tagged with an asset, so profit by plot or machine works (M33.02, MS3).

As a farmer, I want to record that I farm three plots held in three ways so that rent and shares are right later. Example (sample): PL-001 "উত্তরের জমি", own, 33 শতাংশ; PL-002 "পুকুর পাড়ের জমি", lease from করিম মিয়া from 01/07/2026 to 30/06/2027; PL-003 "নদীর ধারের জমি", borga from হাসান আলী, landlord's share 50%.

As an owner, I want my power tiller registered once so that its fuel and repair costs and its hire income can be seen together.

**2. Input fields** (core fields; type fields come from definitions through M31.07)

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `asset_type` | ধরন / Type | fixed by the screen | Y | `land`, `machine`, `store`, whose module is on | — | — | `assets.asset_type` | Y |
| `code` | কোড / Code | read-only | Y | Assigned by the server (BR-M33.01-01) | Provisional on the phone | Business | `assets.code` | Y (provisional) |
| `name` | নাম / Name | string | Y | 2–100 characters (BR-TXT-01) | — | Business and type, among active assets (case-insensitive) [PROPOSED] | `assets.name` | Y |
| `ownership` | কীভাবে আছে / Held as | select | Y | Allowed values of the type (BR-M33.01-02) | `own` | — | `assets.ownership` | Y |
| `counterparty_party_id` | কার কাছ থেকে / From whom | party picker with quick add | Y unless `own` | An active party of the business | — | — | `assets.counterparty_party_id` | Y |
| `acquired_on` | কবে থেকে / Since | date | N | Not in the future (BR-DATE-01) | — | — | `assets.acquired_on` | Y |
| `cost` | কেনার দাম / Purchase cost | money | N | Only when `own`; 0.00–999,999,999,999.99 | — | — | `assets.cost` (information only, BR-M33.01-04) | Y |
| `location_id` | কোথায় / Location | location picker | N | Union level or below (M03.06) | Business location | — | `assets.location_id` | Y |
| `attributes` | (type fields) | object | — | `FieldValidator` (M31.06) | Defaults of the definitions | — | `assets.attributes` | Y |
| `version` | — | integer | Y for update | FR-ID-05 | — | — | `assets.version` | Y |

**3. Workflow and functional requirements**

Create (plot list PG-A17, machines PG-A28, stores PG-A35):

1. The user fills the core fields and the type fields (M31.07). Quick add of a party creates it with the role the type needs (`landlord` for land held on lease or borga; `supplier` for a rented-in machine or store) [PROPOSED].
2. Save works offline: the asset gets a provisional code "নতুন" with the sync mark; after sync it shows the server's code.
3. The server checks the type's module and rights, validates, assigns the code and writes the asset.

Edit: any field except `asset_type` and `code`. Changing `ownership` keeps history only in the audit log in R1 [PROPOSED, OI-66].

Archive: hidden from pickers; past records keep it. Refused while it is in use (BR-M33.01-05). Restore is allowed at any time.

Delete: only an asset that nothing refers to (no operation, activity, voucher or ledger line, document, stock location or schedule); otherwise MSG-M33.01-06 suggests archiving. Delete is a hard delete with a tombstone for phones (M25.05) and an audit event.

FR-M33.01-01. The system shall keep land, machines and store buildings in one `assets` table; each type's screens, rights and type fields come from the module that owns the type (Part 1 §5.6).

FR-M33.01-02. The server shall assign codes per business and type as `<prefix>-<3-digit sequence>`: `PL` land, `MC` machine, `ST` store (BR-M33.01-01).

FR-M33.01-03. The phone shall show a provisional code until the server's code arrives; references always use the asset ID, never the code.

FR-M33.01-04. `counterparty_party_id` shall be required when `ownership` is not `own`, and empty when it is `own`.

FR-M33.01-05. `cost` shall be accepted only for owned assets and shall never create a ledger entry (BR-M33.01-04).

FR-M33.01-06. Archive shall be refused while the asset is used by an active operation, an active schedule, or a store location holding stock (BR-M33.01-05).

FR-M33.01-07. Delete shall be allowed only when no record refers to the asset; it writes a tombstone to the change feed.

FR-M33.01-08. Asset lists shall show code, name, type summary (for land the area in the business's area unit; for machines the machine type), ownership and counterparty, with filters by ownership and status and a search by name or code.

FR-M33.01-09. An asset shall be selectable as a dimension (`asset_id`) on activities, vouchers and ledger lines of the same business only while active.

FR-M33.01-10. Changing ownership away from `own` shall clear `cost` after the confirmation MSG-M33.01-08.

**4. Business rules**

BR-M33.01-01. Codes: the server takes the next number of the business and type under a row lock. Example: the business has PL-001 to PL-003. Two phones offline each add a plot showing "নতুন". The first op to arrive gets PL-004, the second PL-005; each phone shows its code after the result. Codes of deleted assets are not reused.

BR-M33.01-02. Ownership values allowed per type [PROPOSED]: land `own`, `lease`, `borga`; machine `own`, `rented_in`; store `own`, `rented_in`. They are kept in `entity_types.rules.ownerships` of each type.

BR-M33.01-03. Ownership meaning:

| Value | BN | Meaning | Counterparty role |
|---|---|---|---|
| `own` | নিজের | Owned | — |
| `lease` | লিজ নেওয়া | Rent paid for a period, usually in advance | `landlord` |
| `borga` | বর্গা নেওয়া | Landlord takes a share of the crop (`share_pct`) | `landlord` |
| `rented_in` | ভাড়া নেওয়া | Hired for a period | `supplier` |

Lease rent is a `lease_due` schedule with an amount (M41.03); the borga share is settled at harvest (M08, Part 3b, and M08.05, MS3).

BR-M33.01-04. Cost is information only [PROPOSED, OI-64]. Reason: a purchase needs a payment side (cash, bank, due) that this form does not have, so posting it here would put an unbalanced or invented entry in the books. Example: রহিম records the power tiller MC-001 with cost ৳1,85,000.00; the detail shows "কেনার দাম: ৳১,৮৫,০০০.০০ (শুধু তথ্য)"; nothing is posted. To put it in the books he uses the opening balance (M13.08) for an asset owned before he started, or a purchase (M11.01) for a new one, both in MS3, with account 1400 or 1410 and the asset as `asset_id`.

BR-M33.01-05. Archive refusal example: PL-001 has crop cycle CC-26-K7Q2-0003 in status `harvesting` and an active `crop_task` schedule. Archiving returns MSG-M33.01-05 naming both. After the cycle is completed and the schedule completed, archive is allowed.

BR-M33.01-06. Area of a plot is the type field `area_value` with `area_unit`; the server stores `area_dec` (generated column) for sums and per-area figures (D-6). Example: 1 বিঘা at the business conversion of 33 শতাংশ is stored as `area_dec` 33.0000.

**5. Ledger and stock effect:** None. The asset register posts nothing (BR-M33.01-04). Other features tag their ledger lines with `asset_id`.

**6. Status flow** (`assets.status`, all types: active ⇄ archived, Part 1 §5.6)

| From | To | Who | Condition | Side effects |
|---|---|---|---|---|
| (new) | `active` | Create key of the type | Valid | Code assigned |
| `active` | `archived` | Update key of the type | Not in use (BR-M33.01-05) | Hidden from pickers |
| `archived` | `active` | Update key of the type | — | — |
| `active` or `archived` | (deleted) | Delete key of the type (land only in R1) | Nothing refers to it | Tombstone; audit |

**7. Permissions** (keys come from the module that owns the type; this feature adds none of its own)

| Type | Keys (module) | Owner | Manager | Data entry | Viewer |
|---|---|---|---|---|---|
| `land` | `agri.farm.plot.view`, `.create`, `.update`, `.delete`, `.export` (Part 3b, M05) | V C E D X | V C E X | V C | V X |
| `machine` | `agri.labor.machine.view`, `.create`, `.update`, `.export` (Part 3b, M07.04) | V C E X | V C E X | V C | V X |
| `store` | `core.inventory.stock.view`, `core.inventory.store.create`, `core.inventory.store.update` (M09.01) | V C E | V C E | V | V |

Archive and restore use the update key. The rows follow §2.3; machines have no delete in §2.3, so a machine is archived, not deleted.

**8. Messages**

| ID | Key | Bangla | English |
|---|---|---|---|
| MSG-M33.01-01 | `core.asset.asset.saved` | {code} "{name}" সংরক্ষিত হয়েছে | {code} "{name}" has been saved |
| MSG-M33.01-02 | `core.asset.asset.name_exists` | "{name}" নামে আরেকটি {type} আগেই আছে | Another {type} called "{name}" already exists |
| MSG-M33.01-03 | `core.asset.asset.counterparty_required` | কার কাছ থেকে নেওয়া, তা বেছে নিন | Choose whom it is held from |
| MSG-M33.01-04 | `core.asset.asset.cost_info_only` | দামটি শুধু তথ্যের জন্য রাখা হলো; হিসাবে তুলতে "কেনা" বা "শুরুর হিসাব" ব্যবহার করুন | The cost is kept for information only; use "Purchase" or "Opening balances" to put it in the books |
| MSG-M33.01-05 | `core.asset.asset.in_use` | "{name}" এখনো ব্যবহার হচ্ছে: {uses}। এগুলো শেষ হলে বন্ধ করা যাবে। | "{name}" is still in use: {uses}. It can be archived when these are finished. |
| MSG-M33.01-06 | `core.asset.asset.delete_blocked` | এর সাথে আগের হিসাব আছে, তাই মোছা যাবে না। বন্ধ (archive) করুন। | It has past records, so it cannot be deleted. Archive it instead. |
| MSG-M33.01-07 | `core.asset.asset.code_pending` | নতুন (কোড সিঙ্কের পর) | New (code after sync) |
| MSG-M33.01-08 | `core.asset.asset.cost_cleared` | নিজের না হলে কেনার দাম রাখা হয় না; দামটি মুছে যাবে। ঠিক আছে? | The purchase cost is kept only for owned assets; it will be cleared. OK? |
| MSG-M33.01-09 | `core.asset.asset.archived` | "{name}" বন্ধ করা হয়েছে; আগের হিসাব থাকছে | "{name}" has been archived; its past records stay |

**9. Edge cases**

| Category | Case | Expected behaviour |
|---|---|---|
| Empty data | A new farm opens the plot list | Empty state with "জমি যোগ করুন" (Part 3b) |
| Duplicates | "উত্তরের জমি" added twice offline on two phones | Both saved with different codes; the second op result is `flagged` with `duplicate_name` and the owner may rename or archive one (names are unique among active assets on the server; a sync op is flagged, not refused, BR-M04.02-03 pattern) |
| Deleting a referenced record | Delete PL-001 that has a crop cycle | MSG-M33.01-06 |
| Deleting a referenced record | The landlord party of PL-003 is archived | Allowed only when the party's balance is zero (M10, MS3); PL-003 keeps the link and shows the archived name |
| Cancellation | The user cancels the "cost will be cleared" confirmation | Ownership stays `own`; nothing changes |
| Concurrency | Two managers edit PL-002 at once | The second gets `VERSION_CONFLICT` with the current record (FR-ID-05) |
| 7 days offline | A plot created on day 1 and a crop cycle on it on day 2, both offline | The cycle op depends on the plot op (BR-M25.01-02); after sync both exist and the plot has its server code |
| Module disabled | `agri.labor` switched off | Machines disappear from menus and pickers; machine assets stay; switching on shows them again |
| Permission removed | A data-entry user tries to archive a plot | `FORBIDDEN` (no update key) |
| Closed period | — | N/A: the register posts nothing |
| Mixed digits | Cost "১,৮৫,০০০" | Stored 185000.00 |
| Very large values | A business with 500 plots | List paginated by 50 on the web; the phone list is virtualized; search by name or code |

**10. API**

```
GET  /businesses/{b}/assets?type=land&status=active&q=জমি                key of the type (view)
POST /businesses/{b}/assets                                              key of the type (create)
→ { "id": "0193fb…a03", "asset_type": "land", "name": "নদীর ধারের জমি", "ownership": "borga",
    "counterparty_party_id": "…p45", "location_id": "…u17",
    "attributes": { "area_value": 40, "area_unit": "decimal", "share_pct": 50 } }
← 201 { "id": "0193fb…a03", "code": "PL-003", "status": "active", "area_dec": "40.0000", "share_pct": "50.00", "version": 1 }
PATCH /businesses/{b}/assets/{id}                                        key of the type (update); includes "version"
POST  /businesses/{b}/assets/{id}/archive · /restore                     key of the type (update)
DELETE /businesses/{b}/assets/{id}                                       key of the type (delete; land only)
Errors: VALIDATION_FAILED, UNKNOWN_FIELD, VERSION_CONFLICT, INVALID_TRANSITION (in use, MSG-M33.01-05), FORBIDDEN, MODULE_DISABLED
```

**11. Audit events:** `core.asset.asset.created`, `core.asset.asset.updated` (old and new values, including ownership and counterparty), `core.asset.asset.archived`, `core.asset.asset.restored`, `core.asset.asset.deleted`.

**12. AI:** No.

**13. Acceptance criteria**

AC-M33.01-01. Given a business with PL-001 and PL-002, when a manager saves "নদীর ধারের জমি" as borga from হাসান আলী with share 50 and area 40 শতাংশ, then it is stored as PL-003 with `area_dec` 40.0000 and `share_pct` 50.00.

AC-M33.01-02 (negative). Given ownership `lease`, when the plot is saved without a counterparty, then MSG-M33.01-03 is returned and nothing is saved.

AC-M33.01-03 (negative). Given PL-001 has a crop cycle in status `harvesting`, when the owner archives it, then MSG-M33.01-05 names the cycle and the plot stays active.

AC-M33.01-04 (offline). Given two phones each add a plot offline while the last code is PL-003, when both sync, then the plots get PL-004 and PL-005 in arrival order and each phone shows its code.

AC-M33.01-05. Given the power tiller MC-001 saved as own with cost ৳1,85,000.00, when it is saved, then no ledger entry exists and the detail shows the cost with "শুধু তথ্য".

---

## 3.17 M34 · Documents & Expiry (`core.document`) — MS2 part

| Item | Value |
|---|---|
| Release and milestone | R1 · MS2 (M34.01). M34.02–M34.04 (expiry reminders and more) are R2. |
| Actors | Owner, Manager, Data entry, Viewer |
| Depends on | M25.02 (upload queue), M26.01 (encryption of sensitive numbers), M31.07 (type fields), M26.06 (retention) |
| Tables | `documents`, `attachments` |
| Switch off | Yes [ASSUMPTION — OI-06]; switching off hides the documents page, keeps the files, and does not affect photos attached to entries |

### M34.01 · Document and photo store

**M34.01 · Document and photo store · MS2 · Core · M34 (`core.document`) · depends on M25.02, M26.01, M31.07, M26.06 · tables `documents`, `attachments` · entity types `document/land_deed`, `khatian`, `porcha`, `mutation`, `land_tax_receipt`, `lease_agreement`, `borga_agreement`, `trade_license`, `other`**

**1. Description and user story**

A farmer keeps land papers in a tin box that floods. This feature keeps a photo or PDF of each paper with its type, number and dates, linked to the business, a plot, a party or a crop cycle, so it can be found and shown from the phone. It also gives every other record (activity, voucher, party, asset) a common way to attach photos. Photos are taken offline, sent later through the upload queue (M25.02), shown through short-lived links, and cached for offline viewing. Expiry dates are stored now; expiry reminders come in R2 (M34.02).

As a farmer, I want a photo of my land deed and khatian on my phone so that I can show them at the land office or to a buyer without carrying the originals. Example (sample): রহিম photographs the deed of PL-001, three pages, type "দলিল", number "৪৫৬৭/২০১৯", date 12/03/2019.

As a manager, I want to attach a photo of the fertilizer shop's memo to the purchase so that the owner can check it.

**2. Input fields** (PG-A64 and the "কাগজপত্র" section of plot, party and crop cycle details)

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `doc_type` | কাগজের ধরন / Document type | select | Y | Active document type (Part 1 §5.6) | `other` | — | `documents.doc_type` | Y |
| `owner_type`, `owner_id` | কার কাগজ / Belongs to | context or picker | Y | `business`, `asset`, `party`, `operation` of this business | From the screen it was opened on | — | `documents.owner_type`, `owner_id` | Y |
| `title` | নাম / Title | string | N | 2–100 characters | The type's label, for example "দলিল" | — | `documents.title` (addition) | Y |
| `number` | নম্বর / Number | string | N | ≤ 60 characters; for a type with `rules.sensitive` it is encrypted (none in R1) | — | — | `documents.number` or `number_enc` | Y |
| `issued_on` | তারিখ / Date issued | date | N | Not in the future | — | — | `documents.issued_on` | Y |
| `expires_on` | মেয়াদ শেষ / Expires on | date | N | ≥ `issued_on` | — | — | `documents.expires_on` (reminders in R2) | Y |
| `data` | (type fields) | object | — | `FieldValidator` | — | — | `documents.data` | Y |
| `files[]` | ছবি বা PDF / Photos or PDF | camera, gallery or file | Y (at least 1) | 1–10 files; JPEG, PNG, WebP, PDF; ≤ 10 MB each after resizing (§3.0.16) | — | No same file twice in one document (M25.03) | `attachments` with `owner_type` `document` | Y |

Photos on other records (activity, voucher, party, asset): `files[]` only, 0–5 per record [PROPOSED], same rules, `attachments.owner_type` = the record's type.

**3. Workflow and functional requirements**

Add a document:

1. From PG-A64 ("নতুন কাগজ") or a record's "কাগজপত্র" section, the user picks the type, takes photos (one per page) or picks files, and fills number and dates.
2. Images are resized to at most 1,600 px on the long side, quality 80, WebP (§3.0.16); the hash is computed after resizing.
3. Save (offline allowed): the document, its attachment records (`upload_status` `pending`) and the upload-queue rows are written in one local transaction; the op goes through sync and the files through the upload queue (M25.02).

View:

1. Lists show a thumbnail (generated on the phone for its own files, from the server's 320 px thumbnail for others), type, title, number, date and owner.
2. Opening a file: a locally cached copy opens at once; otherwise the app asks for a link valid 10 minutes (`GET …/attachments/{id}/url`) and downloads it into the private cache (at most 200 MB per phone, oldest removed first) [PROPOSED].
3. Offline, files not in the cache show `core.common.internet_required`.
4. "শেয়ার করুন" shares the file through Android's share sheet, after the confirmation MSG-M34.01-08.

Remove:

1. "মুছুন" archives the document (hidden from lists, shown under "মুছে ফেলা" for 30 days with "ফেরত আনুন"). A removed photo of a record sets `attachments.deleted_at`.
2. Files of documents archived for 30 days and of deleted attachments are removed from storage by the retention job (M26.06) [PROPOSED].

Storage per business: total size of non-deleted attachments; at 80% of the quota the owner gets NTF-17; at 100% new files are refused (entries are still saved without them) [ASSUMPTION — OI-65].

FR-M34.01-01. A document shall belong to exactly one of: the business, an asset, a party or an operation of the same business; the service checks that the owner record exists in the business.

FR-M34.01-02. A document shall have 1–10 files; other records 0–5 [PROPOSED].

FR-M34.01-03. Files shall be accepted only as JPEG, PNG, WebP or PDF, at most 10 MB each; images are resized on the phone before hashing and upload (§3.0.16).

FR-M34.01-04. Documents and photos shall be creatable offline; the record syncs as an op and the file through the upload queue; the record is valid on the server before its file arrives.

FR-M34.01-05. The server shall serve files only through signed links valid 10 minutes, after checking the user's view right on the owner record; links are never stored or pushed.

FR-M34.01-06. The server shall create a 320 px thumbnail for each uploaded image; PDFs show a PDF icon.

FR-M34.01-07. Removing a document shall archive it for 30 days with restore; files are purged after that by the retention job.

FR-M34.01-08. Document numbers of types marked `sensitive` shall be stored only in `number_enc` (M26.01) and shown masked "••••1234" until tapped by a user with the update key [PROPOSED]; no R1 type is sensitive.

FR-M34.01-09. The system shall track storage used per business and apply the quota (workflow "Storage"); quota refusal shall never block saving the entry itself.

FR-M34.01-10. Photos shall be taken into private app storage only (FR-M25.06-04).

FR-M34.01-11. PG-A64 shall filter by type, owner and archived state and search by title or number.

FR-M34.01-12. Downloaded files shall be cached in the app's private cache up to 200 MB per phone and deleted with the business data on wipe or log out.

**4. Business rules**

BR-M34.01-01. Example (sample): document "দলিল" of PL-001, number "৪৫৬৭/২০১৯" (stored "4567/2019"), issued 12/03/2019, 3 photos of 310 KB, 295 KB and 330 KB after resizing; storage used rises by 935 KB.

BR-M34.01-02. Owner record archived: a document of an archived plot stays visible from the plot detail and PG-A64; a document cannot be added to an archived owner.

BR-M34.01-03. Quota example: quota 1 GB [ASSUMPTION — OI-65]; at 819.2 MB the owner gets NTF-17 "স্টোরেজ ৮০% ভরেছে"; at 1 GB a new photo is refused with MSG-M34.01-05 and the activity is saved without it.

BR-M34.01-04. A document's type may change while it is `active`; its type fields are validated against the new type and values without a field in the new type are dropped after MSG-M31.07-05.

BR-M34.01-05. Staff papers: the module list names business, asset, party and staff documents. Part 1 has no staff owner type, so in R1 a staff member's or worker's papers are kept on that person's party record (`owner_type` `party`). No document type is marked sensitive in R1, so national ID numbers are not typed into the number field; only a photo is kept, and the privacy notice says so (M26.04) [PROPOSED].

**5. Ledger and stock effect:** None.

**6. Status flow** (`documents.status`, active ⇄ archived, Part 1 §5.6; files follow `attachments.upload_status` of M25.02)

| From | To | Who | Condition | Side effects |
|---|---|---|---|---|
| (new) | `active` | `core.document.document.create` | At least one file | Upload queue rows |
| `active` | `archived` | `core.document.document.delete` | — | Hidden; restorable 30 days |
| `archived` | `active` | `core.document.document.delete` | Within 30 days | — |
| `archived` | (files purged) | Retention job | 30 days passed | Files deleted from storage; metadata kept |

**7. Permissions**

| Key | Label (BN / EN) | Owner | Manager | Data entry | Viewer |
|---|---|---|---|---|---|
| `core.document.document.view` | কাগজপত্র দেখা / View documents | ✓ | ✓ | ✓ | ✓ |
| `core.document.document.create` | কাগজপত্র যোগ / Add documents | ✓ | ✓ | ✓ | — |
| `core.document.document.update` | কাগজপত্র বদল / Edit documents | ✓ | ✓ | — | — |
| `core.document.document.delete` | কাগজপত্র মোছা ও ফেরত / Remove and restore documents | ✓ | ✓ | — | — |
| `core.document.document.export` | কাগজপত্র শেয়ার ও ডাউনলোড / Share and download documents | ✓ | ✓ | — | ✓ |

Photos attached to other records use that record's create or update key. Farm photos (owner type `business`, M05.01) and plot photos are the exception: they follow the §2.3 row "Documents and photos (M34.01, M05.04)" and use `core.document.document.*`, so Data entry may add them (M05.04). The update key is new to the §2.3 row (correction, because Part 1 FR-ID-05 makes documents editable).

**8. Messages**

| ID | Key | Bangla | English |
|---|---|---|---|
| MSG-M34.01-01 | `core.document.document.saved` | "{title}" সংরক্ষিত হয়েছে; ছবি পাঠানো হচ্ছে | "{title}" has been saved; the photos are being sent |
| MSG-M34.01-02 | `core.document.file.too_large` | ফাইলটি {mb} MB; সর্বোচ্চ ১০ MB দেওয়া যায় | The file is {mb} MB; at most 10 MB is allowed |
| MSG-M34.01-03 | `core.document.file.type_not_allowed` | শুধু ছবি (JPEG, PNG, WebP) বা PDF দেওয়া যায় | Only photos (JPEG, PNG, WebP) or PDF files are allowed |
| MSG-M34.01-04 | `core.document.storage.warning` | এই ব্যবসার স্টোরেজ {percent}% ভরেছে | This business has used {percent}% of its storage |
| MSG-M34.01-05 | `core.document.storage.full` | স্টোরেজ ভরে গেছে, তাই ছবি রাখা গেল না। এন্ট্রিটি ছবি ছাড়া সংরক্ষিত হয়েছে। | Storage is full, so the photo could not be kept. The entry was saved without it. |
| MSG-M34.01-06 | `core.document.file.max_files` | একটিতে সর্বোচ্চ {max}টি ছবি বা ফাইল দেওয়া যায় | At most {max} photos or files can be added to one |
| MSG-M34.01-07 | `core.document.document.archived` | "{title}" মুছে ফেলা তালিকায় গেছে; ৩০ দিনের মধ্যে ফেরত আনা যাবে | "{title}" moved to Removed; it can be restored within 30 days |
| MSG-M34.01-08 | `core.document.file.share_confirm` | এই কাগজ অন্য app-এ পাঠাবেন? যাকে পাঠাবেন সে সব তথ্য দেখতে পাবে। | Send this document to another app? Whoever receives it can see everything on it. |
| MSG-M34.01-09 | `core.document.file.upload_pending` | ছবি এখনো পাঠানো হয়নি | Photo not sent yet |
| MSG-M34.01-10 | `core.document.owner_archived` | বন্ধ করা {owner}-এ নতুন কাগজ যোগ করা যায় না | Documents cannot be added to an archived {owner} |

**9. Edge cases**

| Category | Case | Expected behaviour |
|---|---|---|
| Empty data | Save a document with no file | Refused: `core.validation.required` on files |
| Duplicates | The same photo picked twice for one document | MSG-M25.03-03; one attachment |
| Deleting a referenced record | The crop cycle a document belongs to is deleted (never used) | Delete of the cycle is refused while a document belongs to it (M41.01 counts documents as references) |
| Cancellation | The user leaves the form after taking 2 photos | Draft kept 7 days with the photos in private storage (M31.07); discarded drafts delete their photos |
| Concurrency | Owner archives a document while a manager edits its number | The edit gets `VERSION_CONFLICT` or `INVALID_TRANSITION`; the manager sees the archived state |
| 7 days offline | 20 document photos taken over 7 days offline | Records sync first; the 20 uploads follow one by one (M25.02) |
| Module disabled | `core.document` switched off | PG-A64 and "কাগজপত্র" sections disappear; photos attached to activities and vouchers still work (they are part of those records) |
| Permission removed | A viewer loses `core.document.document.export` | "শেয়ার" and download hidden; viewing still allowed |
| Closed period | — | N/A: documents post nothing |
| Mixed digits | Number "৪৫৬৭/২০১৯" | Stored "4567/2019" (BR-TXT-03); shown in Bangla digits in Bangla |
| Very large values | A 12 MB PDF | Refused with MSG-M34.01-02 before saving |

**10. API**

```
GET  /businesses/{b}/documents?owner_type=asset&owner_id=…a01&type=land_deed&archived=0     core.document.document.view
POST /businesses/{b}/documents                                                              core.document.document.create
→ { "id": "0193fc…d01", "doc_type": "land_deed", "owner_type": "asset", "owner_id": "…a01", "title": "উত্তরের জমির দলিল",
    "number": "4567/2019", "issued_on": "2019-03-12",
    "attachments": [ { "id": "0193fc…f01", "mime": "image/webp", "size_bytes": 317440, "sha256": "…", "width": 1600, "height": 1200 },
                     { "id": "0193fc…f02", "mime": "image/webp", "size_bytes": 302080, "sha256": "…" },
                     { "id": "0193fc…f03", "mime": "image/webp", "size_bytes": 337920, "sha256": "…" } ] }
← 201 { "id": "0193fc…d01", "status": "active", "version": 1,
        "attachments": [ { "id": "0193fc…f01", "upload_status": "pending" }, "…" ] }
PATCH /businesses/{b}/documents/{id}                       core.document.document.update (with "version")
POST  /businesses/{b}/documents/{id}/archive · /restore    core.document.document.delete
GET   /businesses/{b}/attachments/{id}/url                 view right on the owner record
← 200 { "url": "https://storage…?X-Amz-Expires=600…", "expires_at": "2026-12-16T18:10:00+06:00", "thumbnail_url": "…" }
Errors: VALIDATION_FAILED (MSG-M34.01-02, -03, -06), NOT_FOUND, FORBIDDEN, MODULE_DISABLED
```

Upload and completion use M25.02's `upload-url` and `complete`. Sync entities `document` and `attachment` (M25.05).

**11. Audit events:** `core.document.document.created`, `core.document.document.updated`, `core.document.document.archived`, `core.document.document.restored`, `core.document.attachment.uploaded`, `core.document.attachment.deleted`, `core.document.file.shared` (document, user; recorded when the share sheet is confirmed).

**12. AI:** No in R1. Reading text from a document photo is not planned for R1.

**13. Acceptance criteria**

AC-M34.01-01 (offline). Given the phone is offline, when রহিম saves the deed of PL-001 with 3 photos, then the document shows at once with "ছবি এখনো পাঠানো হয়নি"; after sync the document exists on the server and the 3 attachments become `uploaded`.

AC-M34.01-02 (negative). Given a 12 MB PDF, when the user adds it, then MSG-M34.01-02 is shown and nothing is saved.

AC-M34.01-03 (negative). Given a viewer of the business, when the viewer requests a file link of a document, then a link valid 10 minutes is returned; when a user of another business requests it, `NOT_FOUND` is returned.

AC-M34.01-04. Given a document archived on 01/12/2026, when the owner restores it on 20/12/2026, then it is active again; on 01/01/2027 an archived document's files are purged and it can no longer be restored.

AC-M34.01-05. Given storage at 100% of the quota, when a manager saves an activity with a photo, then the activity is saved, the photo is refused with MSG-M34.01-05, and no upload starts.

---

## 3.18 M41 · Operation, Activity & Schedule (`core.operation`) — MS2 part

| Item | Value |
|---|---|
| Release and milestone | R1 · MS2 (M41.01, M41.02, M41.03). Later operation types (trip, job) come with R3. |
| Actors | Owner, Manager, Data entry, Viewer (rights from the module that owns each type); System (schedule jobs) |
| Depends on | M31.06 and M31.07 (types and fields), M33.01 (assets), M13.07 and M13.11 (cost hooks and postings of linked vouchers), M22.02 (reminders), M25.03 and M25.05 (sync) |
| Tables | `operations`, `activities`, `schedules`, `schedule_occurrences`; `vouchers.activity_id` (addition) |
| Switch off | No while `agri.crop_cycle` is on [ASSUMPTION — OI-06] |

Module rules that apply to every feature here (MOD M41): statuses live in the `status` column and follow `entity_types.rules`, never JSONB; a schedule never posts anything; every scheduled job is idempotent; each type's screens, rights, numbering and side effects come from the module that owns the type, so this engine has no crop-specific code.

**Settings used by M41.01–M41.03** (all [PROPOSED])

| `platform_settings` key | Value | Note |
|---|---|---|
| `schedule.horizon_days` | 60 | Occurrences generated this far ahead |
| `schedule.generate_time` | 01:30 Asia/Dhaka | Nightly generation and missed check |
| `schedule.missed_after_days` | 3 | A pending occurrence becomes missed 3 days after its date |
| `schedule.match_window_days` | 7 | The app suggests linking an activity to an occurrence within ± 7 days |
| `push.reminder_time` | 07:00 | M22.02 |

### M41.01 · Operation (generic): code, status, dates and links

**M41.01 · Operation (generic): code, status, dates and links · MS2 · Core · M41 (`core.operation`) · depends on M31.06, M31.07, M33.01, M13.07 · tables `operations`, `entity_types` · entity types `operation/crop_cycle` (R1); `operation/borrowing`, `dadan_taken`, `lending` (R1, M13.05)**

**1. Description and user story**

An operation is a piece of work with a beginning and an end that collects costs and income: in R1 a crop cycle and a loan (M13.05); in R3 a trip or a job. Loan types have no hooks other than the settle rule of FR-M13.05-09. This engine gives every operation type a number, a status flow taken from `entity_types.rules`, links to an asset, a party and an item, planned and actual dates, a planned quantity and a budget, type fields in `meta`, and the dimension `operation_id` that activities, vouchers, stock movements and ledger lines carry. Status changes run the owning module's hooks in the same transaction (for a crop cycle: cost true-up at completion, M13.07). The crop-cycle screens and their crop rules are M06.01 in Part 3b.

As a farmer, I want each season's crop on each plot as its own record so that I can see what that crop cost and earned. Example (sample): রহিম creates the potato cycle CC-26-K7Q2-0007 on PL-002 "পুকুর পাড়ের জমি", variety ডায়মন্ড, planned 20/11/2026 to 28/02/2027, expected yield 3,600 kg, budget ৳60,000.00.

As an owner, I want a cycle that was created by mistake to be deleted, but a cycle with entries to be kept, so that the books never lose history.

**2. Input fields** (core fields; type fields in `meta` through M31.07)

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `operation_type` | ধরন / Type | fixed by the screen | Y | A type whose module is on | — | — | `operations.operation_type` | Y |
| `code` | নম্বর / Number | read-only | Y | §3.0.10 with the type's `number_prefix` (`CC` for crop cycle) | Next local number | Business | `operations.code` | Y |
| `name` | নাম / Name | string | Y | 2–120 characters | The type's name template (crop cycle: "{crop} {season} {year} – {plot}") | — | `operations.name` | Y |
| `asset_id` | কোথায় / Asset | picker | Per type rules (crop cycle: Y, an active `land` asset) | Active asset of the business | — | — | `operations.asset_id` | Y |
| `party_id` | কার সাথে / Party | picker | N | Active party | The asset's counterparty when the type says so (borga landlord) | — | `operations.party_id` | Y |
| `item_id` | কী / Item | picker | Per type rules (crop cycle: Y, a `crop` or `crop_variety` item) | Active item | — | — | `operations.item_id` | Y |
| `planned_start_on`, `planned_end_on` | পরিকল্পিত শুরু ও শেষ / Planned start and end | date | N; crop cycle: `planned_start_on` Y, through `entity_types.rules.required_core` (M06.01) | end ≥ start | — | — | Columns | Y |
| `started_on`, `ended_on` | শুরু ও শেষ / Started and ended | date | Set by transitions; editable with the update key | Not in the future; end ≥ start | Transition date | — | Columns | Y |
| `planned_qty`, `unit_id` | আশা করা পরিমাণ / Expected quantity | quantity + unit | N | 0–99,999,999,999.999; a unit of the item's dimension | Item display unit | — | `operations.planned_qty` (base unit, BR-NUM-02) | Y |
| `planned_amount` | বাজেট / Budget | money | N | 0.00–999,999,999,999.99 | — | — | `operations.planned_amount` | Y |
| `meta` | (type fields) | object | — | `FieldValidator` | — | — | `operations.meta` | Y |
| `version` | — | integer | Y for update | FR-ID-05 | — | — | `operations.version` | Y |

**3. Workflow and functional requirements**

1. Create: the phone gives the number from its local sequence (§3.0.10) and the type's first status (crop cycle: `planned`, or `active` if the start date is today or earlier) [PROPOSED].
2. Edit: any core or type field except type and number, by the update key (or `update_own` on the same Dhaka date for the creator).
3. Transition: the user chooses an action ("শুরু", "ফসল তোলা শুরু", "শেষ", "বাদ", "আবার চালু"); the server checks `entity_types.rules.transitions` and the permission each names, sets `started_on` or `ended_on` where the transition says, and runs the owning module's hook in the same transaction. A type may mark one transition as automatic on its first activity (`rules.auto_start`), for example `planned` → `active` [PROPOSED].
4. Closed operations: in a final status (`completed`, `abandoned`), new activities and tagged vouchers are refused online with MSG-M41.01-05 (reopen first); through sync they are accepted and flagged `closed_operation`, and their cost is not moved by any true-up. Sales, sales returns and their selling-cost charges whose cycle comes from a stock lot, and other uses of a crop, are accepted without the flag (FR-M41.01-06).
5. Delete: allowed only when nothing refers to the operation (BR-M41.01-04); sets `deleted_at` and writes a tombstone.

FR-M41.01-01. The engine shall take statuses, transitions, permissions per transition, number prefix, name template and hooks from the operation type (`entity_types.rules`, BR-M31.06-05), with no type-specific code in M41.

FR-M41.01-02. The number shall be assigned at creation on the phone or the server (`SRV0`) by §3.0.10 and never change.

FR-M41.01-03. A transition shall be refused with `INVALID_TRANSITION` unless it is in the type's rules and the user holds the key the rule names.

FR-M41.01-04. A transition and its hooks (for example the cost true-up, M13.07) shall commit in one transaction or not at all.

FR-M41.01-05. A transition through sync shall be applied in arrival order against the server's current status; if it is no longer allowed, the op is rejected with `INVALID_TRANSITION` and shown in Not sent.

FR-M41.01-06. In a final status, online creation of activities and of vouchers tagged with the operation shall be refused (MSG-M41.01-05); records arriving through sync shall be accepted and flagged `closed_operation` [PROPOSED, OI-72]. Except, online and through sync and without the `closed_operation` flag: (a) sales and sales returns whose cycle comes from a stock lot, and their selling-cost charges (M12.01, M12.03, FR-M12.01-09); (b) other uses of a crop, `crop_other_use` (M08.05, FR-M08.05-13), including the landlord's share handed over after completion (Dr 5175 with the cycle). Activities and vouchers where the user picks the cycle are still refused.

FR-M41.01-07. Delete shall be allowed only with no referring activity, schedule, voucher or voucher line, stock movement, ledger line, lot, document or attachment; otherwise MSG-M41.01-04. A schedule made from a task list none of whose occurrences is done, skipped or missed does not count as a reference; deleting the operation cancels it (M06.04).

FR-M41.01-08. `planned_qty` shall be stored in the item's base unit; the form shows it in the display unit.

FR-M41.01-09. The operation detail shall show status with its dates, links, planned versus actual figures supplied by the type module (crop cycle: cost to date and harvested quantity, Part 3b), activities, schedules and documents.

FR-M41.01-10. Lists shall filter by type, status, asset, item and season (generated column `season_key`) and search by name or number.

FR-M41.01-11. `operation_id` shall be accepted on activities, vouchers, voucher lines, stock movements and ledger lines only for an operation of the same business that is not deleted.

**4. Business rules**

BR-M41.01-01. Crop cycle rules from Part 1 §5.6: `planned` → `active` → `harvesting` → `completed`; `planned`, `active` or `harvesting` → `abandoned`; `completed` → `active` (reopen, owner only). Hooks (Part 3b and M13.07): to `completed` → `CostingService::completeCycle` and the cycle's open schedules become `completed`; to `abandoned` → no cost moves and open schedules become `cancelled`; reopen → `CostingService::reopenCycle`.

BR-M41.01-02. Number example: the phone with device code K7Q2 has made 6 crop cycles in fiscal year 2026–27, so the next is `CC-26-K7Q2-0007`. A cycle created on the web gets `CC-26-SRV0-0001`.

BR-M41.01-03. Name example: the template gives "আলু রবি ২০২৬ – পুকুর পাড়ের জমি"; the user may change it.

BR-M41.01-04. Delete example: CC-26-K7Q2-0009 was created by mistake and has no entries: deleted. CC-26-K7Q2-0007 has 4 activities: delete refused with MSG-M41.01-04; it can be marked `abandoned` instead. A schedule made from a task list none of whose occurrences is done, skipped or missed does not count as a reference, and deleting the cycle cancels it; otherwise every cycle created with a list could never be deleted (M06.04).

BR-M41.01-05. Closed operation example: CC-26-K7Q2-0003 was completed on 05/12/2026. On 06/12/2026 a phone that was offline sends a wage entry for it dated 03/12/2026: accepted, flagged `closed_operation`, shown to the owner; the true-up of 05/12/2026 is not recomputed. The owner may reopen and complete again to include it (M13.07 FR-M13.07-08).

**5. Ledger and stock effect:** None from the operation itself. Its hooks post through M13.11 (the true-up, M13.07); every cost and income line may carry `operation_id`, which is how cycle profit is read (Part 1 §5.6).

**6. Status flow** (generic; R1 values are those of `crop_cycle`, BR-M41.01-01)

| From | To | Who | Condition | Side effects |
|---|---|---|---|---|
| (new) | first status of the type | Create key | Valid | Number assigned |
| any non-final | next status in the rules | Key named in the rule | Allowed transition | Dates set; hooks run |
| non-final | `abandoned` | Update key | Reason 10–250 characters | Open schedules cancelled |
| `completed` | `active` | Owner only (key marked owner only) | Reason | Hook reverses the true-up |
| any without references | (deleted) | Delete key | BR-M41.01-04 | Tombstone |

**7. Permissions** (declared by the module that owns the type; for `crop_cycle` by `agri.crop_cycle`, used again in Part 3b)

| Key | Label (BN / EN) | Owner | Manager | Data entry | Viewer |
|---|---|---|---|---|---|
| `agri.crop_cycle.cycle.view` | চক্র দেখা / View crop cycles | ✓ | ✓ | ✓ | ✓ |
| `agri.crop_cycle.cycle.create` | চক্র যোগ / Add crop cycles | ✓ | ✓ | ✓ | — |
| `agri.crop_cycle.cycle.update` | চক্র বদল ও অবস্থা বদল / Edit cycles and change status | ✓ | ✓ | — | — |
| `agri.crop_cycle.cycle.update_own` | নিজের চক্র বদল (একই দিনে) / Edit own cycles (same day) | ✓ | ✓ | ✓ | — |
| `agri.crop_cycle.cycle.delete` | ভুল চক্র মোছা / Delete unused cycles | ✓ | ✓ | — | — |
| `agri.crop_cycle.cycle.reverse`* | শেষ হওয়া চক্র আবার চালু / Reopen completed cycles | ✓ | — | — | — |
| `agri.crop_cycle.cycle.export` | চক্রের তথ্য প্রিন্ট ও export / Print and export cycles | ✓ | ✓ | — | ✓ |

\* owner only (BR-M02.03-01), because reopening changes posted costs.

**8. Messages**

| ID | Key | Bangla | English |
|---|---|---|---|
| MSG-M41.01-01 | `core.operation.operation.saved` | "{name}" ({code}) সংরক্ষিত হয়েছে | "{name}" ({code}) has been saved |
| MSG-M41.01-02 | `core.operation.operation.status_changed` | "{name}" এখন {status} | "{name}" is now {status} |
| MSG-M41.01-03 | `core.operation.operation.transition_not_allowed` | "{from}" থেকে "{to}" করা যায় না | It cannot go from "{from}" to "{to}" |
| MSG-M41.01-04 | `core.operation.operation.delete_blocked` | এর সাথে {n}টি এন্ট্রি আছে, তাই মোছা যাবে না। দরকার হলে "বাদ" করুন। | It has {n} entries, so it cannot be deleted. Mark it abandoned if needed. |
| MSG-M41.01-05 | `core.operation.operation.closed` | "{name}" শেষ বা বাদ হয়েছে; নতুন এন্ট্রি দিতে আগে আবার চালু করুন | "{name}" is completed or abandoned; reopen it before adding entries |
| MSG-M41.01-06 | `core.operation.operation.closed_flag` | শেষ হওয়া "{name}"-এর পরে আসা এন্ট্রি; খরচ চক্রের খরচেই থাকবে | Entry received after "{name}" was completed; its cost stays as cycle cost |
| MSG-M41.01-07 | `core.operation.operation.reopen_confirm` | "{name}" আবার চালু করলে শেষের খরচ-সমন্বয় বাতিল হবে। কারণ লিখুন। | Reopening "{name}" reverses its final cost adjustment. Give a reason. |
| MSG-M41.01-08 | `core.operation.operation.abandon_confirm` | "{name}" বাদ দিলে এর খরচ ক্ষতি হিসেবে থাকবে আর বাকি কাজের তালিকা বন্ধ হবে। কারণ লিখুন। | Abandoning "{name}" keeps its cost as a loss and closes its open tasks. Give a reason. |

**9. Edge cases**

| Category | Case | Expected behaviour |
|---|---|---|
| Empty data | A new farm opens the cycle list | Empty state with "নতুন চক্র" (Part 3b) |
| Duplicates | Two cycles for the same plot, crop and season | Allowed (two plantings are real); the form shows the other cycle as a hint (Part 3b) |
| Deleting a referenced record | Delete a cycle with one document attached | Refused with MSG-M41.01-04 (documents count as references) |
| Cancellation | The user cancels the abandon dialog | No change |
| Concurrency | The owner completes a cycle on the web while a manager offline marks it `harvesting` | The completion commits first; the manager's transition arrives later and is rejected with `INVALID_TRANSITION` (FR-M41.01-05) |
| 7 days offline | A cycle created and moved to `active` offline, then 20 activities | The create and transition ops go first; activities depend on the create op; all apply in order |
| Module disabled | `agri.crop_cycle` switched off | Cycles hidden; ops held; tagged ledger lines keep `operation_id` |
| Permission removed | A data-entry user edits a cycle created yesterday | `FORBIDDEN` (`update_own` is same Dhaka date only) |
| Closed period | Reopen a cycle completed before the lock date | The true-up reversal is dated the day after the lock date (BR-M13.11-04) |
| Mixed digits | Expected yield "৩৬০০" kg | 3600.000 |
| Very large values | Budget ৳999,999,999,999.99 | Accepted; larger refused with `core.validation.max` |

**10. API**

```
GET  /businesses/{b}/operations?type=crop_cycle&status=active&asset_id=…&season=rabi     type's view key
POST /businesses/{b}/operations                                                          type's create key
→ { "id": "0193fd…c07", "operation_type": "crop_cycle", "code": "CC-26-K7Q2-0007", "name": "আলু রবি ২০২৬ – পুকুর পাড়ের জমি",
    "asset_id": "…a02", "item_id": "…diamond", "planned_start_on": "2026-11-20", "planned_end_on": "2027-02-28",
    "planned_qty": "90", "unit_id": "…maund", "planned_amount": "60000.00",
    "meta": { "season": "rabi", "area_used_value": 40, "area_used_unit": "decimal" } }
← 201 { "id": "0193fd…c07", "code": "CC-26-K7Q2-0007", "status": "active", "started_on": "2026-11-20", "planned_qty": "3600.000", "version": 1 }
PATCH  /businesses/{b}/operations/{id}                                                   update or update_own (with "version")
POST   /businesses/{b}/operations/{id}/transition                                        key named by the rule
→ { "to": "completed", "on": "2027-03-02" }
← 200 { "id": "0193fd…c07", "status": "completed", "ended_on": "2027-03-02", "cost_adjustment_id": "…ca11" }
DELETE /businesses/{b}/operations/{id}                                                   type's delete key
Errors: INVALID_TRANSITION (MSG-M41.01-03, -04, -05), VERSION_CONFLICT, VALIDATION_FAILED, UNKNOWN_FIELD, FORBIDDEN, MODULE_DISABLED, PERIOD_LOCKED (hook posting online)
```

Sync entity `operation`: actions `create`, `update`, `transition`, `delete` (M25.05).

**11. Audit events:** `core.operation.operation.created`, `.updated`, `.status_changed` (from, to, reason, hook results), `.deleted`, `.closed_entry_flagged`.

**12. AI:** No.

**13. Acceptance criteria**

AC-M41.01-01. Given phone K7Q2 has made 6 crop cycles this fiscal year, when রহিম creates the potato cycle, then it is numbered `CC-26-K7Q2-0007`, `planned_qty` is stored as 3600.000 kg, and its status is `active` because the start date has passed.

AC-M41.01-02 (negative). Given a cycle in `completed`, when a manager sends a transition to `harvesting`, then `INVALID_TRANSITION` is returned and nothing changes.

AC-M41.01-03 (negative). Given a cycle with 4 activities, when the owner deletes it, then MSG-M41.01-04 is returned and the cycle stays.

AC-M41.01-04. Given cycle CC-26-K7Q2-0003 in `harvesting`, when the owner completes it, then the status, `ended_on` and the true-up of M13.07 commit together, and its open schedules become `completed`.

AC-M41.01-05 (offline). Given CC-26-K7Q2-0003 was completed on 05/12/2026, when a phone that was offline sends an activity for it dated 03/12/2026, then the activity is accepted with flag `closed_operation` and the owner sees MSG-M41.01-06.

---

### M41.02 · Activity log (generic)

**M41.02 · Activity log (generic) · MS2 · Core · M41 (`core.operation`) · depends on M41.01, M41.03, M31.07, M34.01, M25.03, M13.11 · tables `activities`, `vouchers.activity_id` (addition), `schedule_occurrences`, `attachments` · entity types `activity/*` (Part 1 §5.6)**

**1. Description and user story**

An activity records work done on a date: on an operation, on an asset, by a person, with an optional quantity (hours, days, area), type fields, a note and photos. Activity types decide their fields and whether they create a linked voucher (input use, M06.03 in MS3; wage bill from attendance, M07.02 in Part 3b). This engine gives every type the same create, edit, cancel and offline rules, links an activity to the schedule occurrence it fulfils, and keeps a linked voucher in step: editing an amount replaces the voucher, cancelling the activity reverses it, both in one transaction.

As a farmer, I want to note on the phone what work I did on which plot today so that at the end of the season I know what the crop took. Example (sample): on 15/12/2026 রহিম records "সার দেওয়া" on CC-26-K7Q2-0007, method "গোড়ায়", with a photo, from the reminder of that morning; the reminder is marked done.

As a data-entry worker, I want to fix a mistake in the activity I entered this morning without asking the owner so that the record is right the same day.

**2. Input fields** (PG-A23; type fields in `data` through M31.07)

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `activity_type` | কী কাজ / Work | select | Y | An activity type whose module is on and for which the user has the create key | From the occurrence, if opened from one | — | `activities.activity_type` | Y |
| `operation_id` | কোন চক্র / Crop cycle | picker | Per type rules (crop activities: Y) | A non-deleted operation; online: not in a final status (FR-M41.01-06) | The open cycle, if opened from it | — | `activities.operation_id` | Y |
| `asset_id` | কোন জমি বা যন্ত্র / Plot or machine | picker | N | Active asset | The operation's asset | — | `activities.asset_id` | Y |
| `party_id` | কে করেছে / Done by | picker | Per type (attendance: Y) | Active party | — | — | `activities.party_id` | Y |
| `occurred_on` | তারিখ / Date | date | Y | Not in the future (BR-DATE-01) | Today | — | `activities.occurred_on` | Y |
| `qty`, `unit_id` | পরিমাণ / Quantity | quantity + unit | Per type | > 0; unit of the type's default dimension | Type default unit | — | `activities.qty`, `unit_id` | Y |
| `schedule_occurrence` | কোন পরিকল্পিত কাজ / Planned task | picker or context | N | `{ "schedule_id", "due_on" }` of a pending or missed occurrence of the same operation (BR-M41.02-03) | From the reminder | One activity per occurrence | `activities.schedule_occurrence_id` | Y |
| `data` | (type fields) | object | — | `FieldValidator` | — | — | `activities.data` | Y |
| `notes` | নোট / Note | string | N | ≤ 500 characters | — | — | `activities.notes` | Y |
| `files[]` | ছবি / Photos | camera or gallery | N | 0–5 photos (M34.01) | — | — | `attachments` (`owner_type` `activity`) | Y |
| `reason` | বাতিলের কারণ / Reason to cancel | string | Y on cancel | 10–250 characters | — | — | `activities.cancel_reason` (addition) | Y |

**3. Workflow and functional requirements**

Create:

1. The user opens PG-A23 from the cycle, the calendar, a reminder or the "+" button; type, cycle, plot and date are prefilled from the context.
2. The type's fields appear (M31.07). Types with a linked voucher show their own section (Part 3b and Part 4).
3. Before saving, the phone runs the look-alike check (M25.03): same type, operation and date, with the same quantity.
4. Save (offline allowed) writes the activity, its linked voucher if any, its attachments and one op. The server applies them in one transaction: activity, linked voucher with `activity_id`, postings (M13.11), the occurrence set to `done`, and the operation's automatic first transition (`rules.auto_start`).

Edit:

1. Fields that do not post (note, type fields, photos, plot) are edited in place (`version` checked).
2. A change to a field the linked voucher depends on (quantity, worker, rate, items) replaces the voucher: the old one is reversed (BR-POST-03 and -04) and a new one is posted, in one transaction, with MSG-M41.02-04 before saving [PROPOSED, OI-70].
3. Data entry may edit only own activities on the same Dhaka date while no voucher is linked (`update_own`, BR-M02.03-02).

Cancel: "বাতিল" with a reason sets status `cancelled`, reverses every linked voucher in the same transaction, and returns the linked occurrence to `pending` (or `missed` if its date plus 3 days has passed). A cancelled activity stays visible, struck through; it cannot be restored (enter it again instead).

FR-M41.02-01. An activity shall belong to one business and, where its type requires, to one operation; its asset defaults to the operation's asset.

FR-M41.02-02. The activity, its linked voucher, its postings and its occurrence update shall commit in one transaction (BR-POST-01).

FR-M41.02-03. A linked voucher shall carry `activity_id` (addition); an activity may have at most one active linked voucher per voucher type.

FR-M41.02-04. Editing a posting field of an activity with a linked voucher shall reverse the old voucher and post a new one in one transaction; editing other fields shall not touch the voucher.

FR-M41.02-05. Cancelling an activity shall need a reason, set `cancelled`, reverse its linked vouchers and reopen its occurrence, in one transaction; an online reversal that would make stock negative is refused (BR-POST-06).

FR-M41.02-06. `update_own` shall allow the creator to edit on the same Dhaka date while no voucher is linked; cancelling needs the reverse key.

FR-M41.02-07. An activity shall fulfil at most one occurrence, and an occurrence at most one activity (UNIQUE `schedule_occurrence_id` WHERE status = 'done').

FR-M41.02-08. Through sync, an activity may name its occurrence by (`schedule_id`, `due_on`); the server finds or creates that occurrence (BR-M41.02-03).

FR-M41.02-09. The app shall suggest linking a new activity to a pending occurrence of the same operation and expected activity type within ± 7 days ("এটি কি '{task}'-এর কাজ?"); the user decides; the server never links by itself.

FR-M41.02-10. The look-alike rule of M25.03 shall apply to activities: same type, operation, date and quantity.

FR-M41.02-11. The cycle's activity list shall show date, type, quantity, who, photos and linked amounts, newest first, with filters by type and date.

FR-M41.02-12. An activity dated before its operation's `started_on` shall be saved with the warning MSG-M41.02-06 (land preparation often comes before the recorded start).

**4. Business rules**

BR-M41.02-01. Cancel example (with a linked voucher, Part 3b): an attendance activity of 15/12/2026 created wage bill WB-26-K7Q2-0012 for ৳1,200.00 (Dr 5140 / Cr 2020, `operation_id` CC-26-K7Q2-0007). Cancelling it on 16/12/2026 posts the reversal, dated 15/12/2026 (the original date, BR-POST-04), Dr 2020 ৳1,200.00 / Cr 5140 ৳1,200.00 with the same `operation_id`; totals ৳1,200.00 each; the cycle's wage cost drops by ৳1,200.00.

BR-M41.02-02. Replace example: the same attendance, one group row led by one worker, changed its headcount from 2 workers to 3 at ৳600.00 each: WB-26-K7Q2-0012 (৳1,200.00) is reversed and WB-26-K7Q2-0013 (৳1,800.00) posted: Dr 5140 ৳1,800.00 / Cr 2020 ৳1,800.00; net change ৳600.00.

BR-M41.02-03. Occurrence by date: a phone offline computed the occurrence of schedule `…s15` for 15/12/2026 but has no server row yet. It sends `schedule_occurrence: { "schedule_id": "…s15", "due_on": "2026-12-15" }`; the server finds the row by UNIQUE (`schedule_id`, `due_on`) or creates it, and links it.

BR-M41.02-04. Linked voucher types in R1: `wage_bill` from `labour_attendance`, and also `wage_payment` when the wage is paid at once ("এখনই দিলাম", FR-M07.02-07) (M07.02, Part 3b); `input_use` from `seedbed`, `sowing` and `transplanting` (seed and seedlings, 5100), `irrigation` (fuel from stock, 5180), `fertilizer` and `pesticide` (M06.03, MS3; FR-M06.03-01, OI-92) [PROPOSED]; machine hire `expense` or `income` from `machine_use` (M07.04, Part 3b). Other types have none.

**5. Ledger and stock effect**

The activity posts nothing itself. Its linked voucher posts by its own rule (Part 3b, Part 4); cancel and replace post reversals (BR-M41.02-01 and -02, both balanced with their totals shown). Linked input use moves stock (`consume_out`, MS3).

**6. Status flow** (`activities.status`: done ⇄ cancelled per Part 1, used one way)

| From | To | Who | Condition | Side effects |
|---|---|---|---|---|
| (new) | `done` | Create key of the type | Valid; operation not closed (online) | Linked voucher posted; occurrence `done`; `auto_start` transition |
| `done` | `done` (edited) | Update key, or `update_own` | `version` matches | Voucher replaced if a posting field changed |
| `done` | `cancelled` | Reverse key of the type | Reason | Linked vouchers reversed; occurrence reopened |

Part 1 allows `cancelled` → `done`; this part does not use it: a cancelled activity is entered again (correction listed at the end).

**7. Permissions** (declared by the module owning the activity type; crop types by `agri.crop_cycle`; `labour_attendance` and `machine_use` by `agri.labor` in Part 3b)

| Key | Label (BN / EN) | Owner | Manager | Data entry | Viewer |
|---|---|---|---|---|---|
| `agri.crop_cycle.activity.view` | কাজ দেখা / View activities | ✓ | ✓ | ✓ | ✓ |
| `agri.crop_cycle.activity.create` | কাজ লেখা / Record activities | ✓ | ✓ | ✓ | — |
| `agri.crop_cycle.activity.update` | কাজ বদল / Edit activities | ✓ | ✓ | — | — |
| `agri.crop_cycle.activity.update_own` | নিজের কাজ বদল (একই দিনে) / Edit own activities (same day) | ✓ | ✓ | ✓ | — |
| `agri.crop_cycle.activity.reverse` | কাজ বাতিল / Cancel activities | ✓ | ✓ | — | — |
| `agri.crop_cycle.activity.export` | কাজের তালিকা প্রিন্ট ও export / Print and export activities | ✓ | ✓ | — | ✓ |

**8. Messages**

| ID | Key | Bangla | English |
|---|---|---|---|
| MSG-M41.02-01 | `core.operation.activity.saved` | "{type}" লেখা হয়েছে ({date}) | "{type}" recorded ({date}) |
| MSG-M41.02-02 | `core.operation.activity.cancel_confirm` | এই কাজ বাতিল করবেন? এর সাথের হিসাব ({amount}) ফিরিয়ে নেওয়া হবে। কারণ লিখুন। | Cancel this activity? Its linked entry ({amount}) will be reversed. Give a reason. |
| MSG-M41.02-03 | `core.operation.activity.cancelled` | কাজটি বাতিল হয়েছে; এর হিসাবও ফিরিয়ে নেওয়া হয়েছে | The activity was cancelled; its entry was reversed too |
| MSG-M41.02-04 | `core.operation.activity.replace_voucher` | পরিমাণ বদলালে আগের হিসাব ({old}) বাতিল হয়ে নতুন হিসাব ({new}) হবে। ঠিক আছে? | Changing this reverses the earlier entry ({old}) and posts a new one ({new}). OK? |
| MSG-M41.02-05 | `core.operation.activity.link_suggest` | এটি কি "{task}"-এর কাজ? | Is this the work for "{task}"? |
| MSG-M41.02-06 | `core.operation.activity.before_start` | তারিখটি চক্র শুরুর ({date}) আগের। ঠিক আছে? | This date is before the cycle started ({date}). OK? |
| MSG-M41.02-07 | `core.operation.activity.occurrence_done` | "{task}" করা হয়েছে হিসেবে চিহ্নিত হলো | "{task}" is marked as done |
| MSG-M41.02-08 | `core.operation.activity.own_edit_expired` | শুধু আজকের নিজের এন্ট্রি বদলানো যায়। বদলাতে ম্যানেজার বা মালিককে বলুন। | You can only change your own entries from today. Ask the manager or owner to change it. |

**9. Edge cases**

| Category | Case | Expected behaviour |
|---|---|---|
| Empty data | Activity type "অন্যান্য কাজ" saved without its required title | `core.validation.required` under the field |
| Duplicates | The same fertilizer activity entered by owner and manager | Second saved and flagged `possible_duplicate` (M25.03) |
| Duplicates | Two activities linked to the same occurrence | The second is saved without the link and its op is `flagged` with `occurrence_taken` |
| Deleting a referenced record | The plot of an activity is archived | The activity keeps the link; new activities cannot pick the archived plot |
| Cancellation | Cancel an attendance whose wage bill was already paid by a wage payment (M07.02, MS2) | The wage bill reversal is posted; the payment stays; the worker's balance shows an advance, which the owner settles |
| Concurrency | The owner cancels an activity on the web while the creator edits it on the phone | One wins by `version`; the other gets `VERSION_CONFLICT` or `INVALID_TRANSITION` |
| 7 days offline | 40 activities over 7 days on a cycle completed meanwhile on the web | All accepted, flagged `closed_operation` (FR-M41.01-06) |
| Module disabled | `agri.labor` off: attendance type disappears | Existing attendance activities stay visible read-only in the cycle; new ones cannot be made |
| Permission removed | A data-entry user tries to edit yesterday's own activity | MSG-M41.02-08 (`FORBIDDEN`) |
| Closed period | Cancel an activity whose wage bill is dated before the lock date | Reversal dated the day after the lock date (BR-POST-04) |
| Mixed digits | Quantity "২.৫" ঘণ্টা | 2.500 |
| Very large values | 500 activities on one cycle | Paginated list; the detail summary counts them by type |

**10. API**

```
GET  /businesses/{b}/activities?operation_id=…c07&type=fertilizer&from=2026-12-01&to=2026-12-31      type's view key
POST /businesses/{b}/activities                                                                    type's create key
→ { "id": "0193fe…t21", "activity_type": "fertilizer", "operation_id": "…c07", "occurred_on": "2026-12-15",
    "schedule_occurrence": { "schedule_id": "…s15", "due_on": "2026-12-15" },
    "data": { "method": "side_dress" }, "notes": "আলুর গোড়ায় মাটি তোলা হলো", "attachments": [ { "id": "0193fe…f40", "sha256": "…", "size_bytes": 284000, "mime": "image/webp" } ] }
← 201 { "id": "0193fe…t21", "status": "done", "schedule_occurrence_id": "…oc31", "flags": [], "version": 1 }
PATCH /businesses/{b}/activities/{id}                                     update or update_own (with "version")
POST  /businesses/{b}/activities/{id}/transition                          type's reverse key
→ { "to": "cancelled", "reason": "ভুল চক্রে লেখা হয়েছিল" }
← 200 { "id": "0193fe…t21", "status": "cancelled", "reversed_voucher_ids": [] }
Errors: VALIDATION_FAILED, UNKNOWN_FIELD, VERSION_CONFLICT, INVALID_TRANSITION (closed operation, already cancelled), INSUFFICIENT_STOCK (online cancel or replace), PERIOD_LOCKED, FORBIDDEN, MODULE_DISABLED
```

Sync entity `activity`: actions `create`, `update`, `transition` (cancel).

**11. Audit events:** `core.operation.activity.created`, `.updated` (with the replaced voucher IDs), `.cancelled` (reason, reversed vouchers).

**12. AI:** Hooks only. In the R1 beta M36.02 drafts only the types of BR-M36.02-01. Words describing an activity are answered `failed` with `unsupported_type` and a button to the manual form (FR-M36.02-25). Activities are candidates for a later release in OI-151.

**13. Acceptance criteria**

AC-M41.02-01. Given the occurrence "ইউরিয়া দিন ও মাটি তুলুন" of CC-26-K7Q2-0007 due 15/12/2026, when রহিম records a fertilizer activity from the reminder, then the activity is `done`, the occurrence is `done` with `done_activity_id` set, and in MS2 no voucher is created. From MS3 the same fertilizer activity with 20 কেজি ইউরিয়া creates IU-26-K7Q2-0001 (AC-M06.03-01); without inputs it still creates none.

AC-M41.02-02 (negative). Given a data-entry user created an activity on 15/12/2026, when the user edits it on 16/12/2026, then MSG-M41.02-08 is returned.

AC-M41.02-03. Given an attendance with wage bill WB-26-K7Q2-0012 of ৳1,200.00, when the manager cancels it, then a reversal Dr 2020 / Cr 5140 ৳1,200.00 with the cycle's `operation_id` is posted in the same transaction as the status change.

AC-M41.02-04 (offline). Given a phone offline that computed occurrence (`…s15`, 15/12/2026) locally, when it syncs an activity naming that occurrence, then the server links the activity to the occurrence row with that schedule and date, creating it if missing.

AC-M41.02-05 (negative). Given CC-26-K7Q2-0003 is completed, when a manager records an activity for it online, then MSG-M41.01-05 is returned and nothing is saved.

---

### M41.03 · Schedule and reminder engine

**M41.03 · Schedule and reminder engine · MS2 · Core · M41 (`core.operation`) · depends on M41.01, M41.02, M22.02 · tables `schedules`, `schedule_occurrences`, `job_runs` · entity types `schedule/crop_task`, `schedule/reminder`, `schedule/lease_due`, `schedule/loan_due` (M13.05)**

**1. Description and user story**

Schedules plan work and payments ahead: a crop task ("ইউরিয়া দিন ও মাটি তুলুন" 25 days after planting), a personal reminder, or a lease payment due. A nightly job turns each active schedule's rule into dated occurrences 60 days ahead. A morning job sends reminders (NTF-14 for tasks and reminders, NTF-18 for payments). An occurrence becomes `done` when an activity fulfils it, `skipped` when the user skips it, and `missed` 3 days after its date. A schedule never posts: a payment reminder opens a prefilled expense form once M13.03 exists (MS3); until then it can be marked paid by hand. The phone keeps upcoming occurrences, so the calendar (M06.04, Part 3b) and local reminders work offline.

As a farmer, I want the app to remind me when each task of my potato crop is due so that I do the top dressing and irrigation on time. Example (sample): for CC-26-K7Q2-0007, started 20/11/2026, the task "ইউরিয়া দিন ও মাটি তুলুন" 25 days after start falls on 15/12/2026; with "১ দিন আগে জানাও" রহিম gets reminders at 07:00 on 14/12 and 15/12.

As an owner who leases land, I want a reminder before the yearly rent is due so that I pay করিম মিয়া on time.

**2. Input fields** (schedule form, from the cycle, the calendar or PG-A17 for leases; `loan_due` only through the loan form of M13.05)

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `schedule_type` | ধরন / Kind | fixed by the screen | Y | `crop_task`, `reminder`, `lease_due`, `loan_due` (M13.05) whose module is on | — | — | `schedules.schedule_type` | Y |
| `title` | কী করতে হবে / What | string | Y | 2–120 characters | From the task list of M06.04 (Part 3b) or empty | — | `schedules.title` | Y |
| `operation_id` | কোন চক্র / Crop cycle | picker | Y for `crop_task` and `loan_due` (Part 1 §5.3) | Non-final operation. `loan_due`: the loan whose plan made the schedule, an operation of type `borrowing`, `dadan_taken` or `lending` (FR-M13.05-11); it cannot be changed later [PROPOSED] | Context; `loan_due`: the loan | — | `schedules.operation_id` | Y |
| `asset_id` | কোন জমি / Asset | picker | Y for `lease_due` | Active asset held on `lease` | Context | — | `schedules.asset_id` | Y |
| `party_id` | কাকে / To whom | picker | Y for `lease_due` and `loan_due` (Part 1 §5.3) | Active party. `loan_due`: the loan's party (`operations.party_id`), the lender or the borrower (FR-M13.05-11); a different party is refused [PROPOSED] | The asset's counterparty; `loan_due`: the loan's party | — | `schedules.party_id` | Y |
| `activity_type` | কোন কাজ / Expected work | select | N (`crop_task`) | An activity type | — | — | `schedules.activity_type` | Y |
| `rule.freq` | কতবার / How often | select | Y | `once`, `daily`, `weekly`, `monthly`, `yearly`, `after_start`. `loan_due`: `once`, `weekly` or `monthly` only (Part 4b M13.05 `plan.freq`) | `once` | — | `schedules.rule` | Y |
| `rule.interval` | প্রতি কত / Every | integer | N | 1–365 | 1 | — | `schedules.rule` | Y |
| `rule.offset_days` | শুরুর কত দিন পর / Days after start | integer | Y for `after_start` | 0–400 | — | — | `schedules.rule` | Y |
| `rule.by_weekday` | কোন বারে / On weekdays | multi select | N (`weekly`) | `sat` … `fri` | Day of `starts_on` | — | `schedules.rule` | Y |
| `rule.count`, `rule.until` | কতবার পর্যন্ত, কবে পর্যন্ত / Times, until | integer, date | N; `loan_due`: count Y unless `once` | count 1–100 (`loan_due`: 1 to `loan.max_instalments`, 520, Part 4b M13.05 `plan.count`); until ≥ `starts_on` | — | — | `schedules.rule` | Y |
| `starts_on` | কবে থেকে / Starts on | date | Y | May be in the future (a plan date, not a business date; BR-DATE-01). `loan_due`: the first instalment, on or after the loan's `started_on` (Part 4b M13.05 `plan.first_due_on`) | Today; for `after_start` the operation's start; `loan_due`: the loan's `started_on` + 1 month (Part 4b) | — | `schedules.starts_on` | Y |
| `ends_on` | কবে শেষ / Ends on | date | N | ≥ `starts_on`; may be in the future (a plan date, not a business date; BR-DATE-01) | — | — | `schedules.ends_on` | Y |
| `remind_before_days` | কত দিন আগে জানাবে / Remind days before | integer | Y | 0–30 | 0 (`lease_due`: 7; `loan_due`: `loan.default_remind_before_days`, 3, Part 4b) | — | `schedules.remind_before_days` | Y |
| `amount` | টাকার পরিমাণ / Amount | money | Y for `lease_due` and `loan_due` (Part 1 §5.3) | 0.01–999,999,999,999.99. `loan_due`: one instalment (`plan.instalment_amount`, FR-M13.05-11) | — | — | `schedules.amount` | Y |

Tasks made from a task list (M06.04) use `once` or `daily` rules with an absolute `starts_on`, not `after_start`.

A `loan_due` schedule is not made on the schedule form. The loan form (M13.05, Part 4b) creates one for each instalment plan, with `operation_id` = the loan, `party_id`, `amount` = the instalment and the plan's rule, and changes it only through the loan (FR-M13.05-11, FR-M13.05-14). The schedule holds no account. The voucher saved from an occurrence posts to the loan's account, which comes from the loan's type (2100, 2110 or 1120, BR-M13.05-01), and to the payment account the user picks on that voucher (Part 4b M13.05).

**3. Workflow and functional requirements**

Generation:

1. On create or rule change, the server generates occurrences up to 60 days ahead in the same transaction, so they reach phones with the schedule.
2. Nightly at 01:30 Dhaka time the job extends every active schedule to today + 60 days with `INSERT … ON CONFLICT (schedule_id, due_on) DO NOTHING`, updates `next_due_on`, and marks pending occurrences older than 3 days as `missed`. It records its run in `job_runs`.
3. For `after_start`, the due date is the operation's `started_on` (or `planned_start_on` until it starts) plus `offset_days`. When the start date changes, pending occurrences move; done, skipped and missed ones stay.
4. A rule change regenerates pending future occurrences; past ones stay.
5. Pause removes pending future occurrences; resume regenerates them. Complete or cancel removes pending future occurrences. The operation's completion completes its `crop_task` schedules; abandonment cancels them (BR-M41.01-01).

Reminders:

1. At 07:00 the reminder job takes pending occurrences with `due_on − remind_before_days ≤ today ≤ due_on`.
2. Audience by type (`entity_types.rules.reminder_audience`): `crop_task` → users with `agri.crop_cycle.activity.create`; `reminder` → its creator; `lease_due` → users with `agri.farm.lease.view` (Part 3b) [PROPOSED]; `loan_due` → users with `core.ledger.loan.create` (M13.05).
3. For each user: one in-app item per occurrence and one push per business and day with the count (M22.02, BR-M22.02-03). `lease_due` uses NTF-18 with the amount in the in-app text only; `loan_due` uses NTF-18 for an instalment to pay and NTF-26 for one to collect.
4. `notified_at` is set; the dedupe keys stop a second send if the job runs again.

Completing an occurrence:

1. By an activity that names it (M41.02).
2. "বাদ দিন" with an optional reason → `skipped`.
3. For `reminder` and `lease_due`: "হয়ে গেছে" → `done` without an activity [PROPOSED]. From MS3, "টাকা দিন" on a `lease_due` occurrence opens the expense form (M13.03) prefilled with account 5170, the party, the amount and the plot; saving that expense marks the occurrence done.
4. A `loan_due` occurrence is done by the voucher saved from it (`done_voucher_id`) (M13.05).

On the phone: the app keeps pulled occurrences; for schedules made offline it computes the occurrences with the same algorithm for display and local alarms until the server's rows arrive (shared test vectors keep both sides equal).

FR-M41.03-01. The system shall generate occurrences from `schedules.rule` up to 60 days ahead; generation shall be idempotent through UNIQUE (`schedule_id`, `due_on`).

FR-M41.03-02. The rule semantics shall be those of BR-M41.03-02; the server and the app shall pass the same set of test vectors.

FR-M41.03-03. `after_start` occurrences shall follow the operation's start date; changing it shall move pending occurrences only.

FR-M41.03-04. A pending occurrence shall become `missed` when its date plus 3 days has passed; a missed occurrence may still become `done` by an activity.

FR-M41.03-05. The reminder job shall run at 07:00 Asia/Dhaka and send through `Notifier` (M22.02) with dedupe keys, so running it twice sends nothing twice.

FR-M41.03-06. A schedule shall never create a voucher or a ledger entry (MOD M41); payment reminders only open a prefilled form (MS3).

FR-M41.03-07. Pausing, completing or cancelling a schedule shall remove its pending future occurrences; past occurrences are never removed.

FR-M41.03-08. The app shall compute occurrences locally for schedules not yet synced, with the same algorithm, and replace them with the server's rows after sync.

FR-M41.03-09. Occurrences shall be readable by date range for the calendar (M06.04) and per operation.

FR-M41.03-10. The jobs shall record their runs in `job_runs`; a failure raises NTF-10.

FR-M41.03-11. A schedule of a module that is switched off shall not generate occurrences or reminders; when switched on, generation resumes from today (missed occurrences in the gap are not created).

**4. Business rules**

BR-M41.03-01. Potato cycle example (sample, CC-26-K7Q2-0007 started 20/11/2026):

| Schedule | Rule | Occurrences (first ones) | Remind before |
|---|---|---|---|
| "ইউরিয়া দিন ও মাটি তুলুন" | `after_start`, `offset_days` 25 | 15/12/2026 | 1 day |
| "সেচ দিন" | `daily`, `interval` 10, from 30/11/2026, until 28/02/2027 | 30/11, 10/12, 20/12, 30/12/2026, … | 0 |
| "বালাইনাশক দেখুন" | `weekly`, `by_weekday` [`sat`], from 05/12/2026, count 8 | 05/12, 12/12, 19/12, 26/12/2026, … (8 in all) | 0 |

BR-M41.03-02. Rule semantics: `once` → `starts_on` + `offset_days`; `daily` → every `interval` days from `starts_on`; `weekly` → the `by_weekday` days of every `interval`-th week from the week of `starts_on`; `monthly` → the day of month of `starts_on` every `interval` months, the last day when the month is shorter (31/01 → 28/02 or 29/02); `yearly` → the same date every `interval` years (29/02 → 28/02 in other years); `after_start` → operation start + `offset_days`, once. Generation stops at `count`, `until` or `ends_on`, whichever comes first.

BR-M41.03-03. Lease example (sample): PL-002 is leased from করিম মিয়া, ৳12,000.00 a year in advance, next due 01/07/2027: `lease_due`, `yearly`, `starts_on` 01/07/2027, `remind_before_days` 7. The occurrence appears on 02/05/2027 (60 days ahead). Reminders (NTF-18) go from 24/06/2027 to 01/07/2027 to every holder of `agri.farm.lease.view` (Owner, Manager, Viewer): lock screen "হিসাবডালি: টাকা দেওয়ার ১টি দিন আছে"; inside the app "টাকা দেওয়ার দিন · করিম মিয়া-কে ৳১২,০০০.০০ (পুকুর পাড়ের জমির লিজ)". The occurrence of 01/07/2027, the day after `lease_to` 30/06/2027, is the next term's rent: for rent paid in advance the schedule's `ends_on` is `lease_to` + 1 day (M05.03).

BR-M41.03-04. Missed example: "সেচ দিন" of 10/12/2026 is still pending on 14/12/2026 → `missed` at the 01:30 run of 14/12/2026. An irrigation activity of 15/12/2026 linked to it makes it `done` (done late).

BR-M41.03-05. Start date moved: CC-26-K7Q2-0007's start is corrected from 20/11/2026 to 22/11/2026 before 15/12/2026. The pending top-dressing occurrence moves from 15/12/2026 to 17/12/2026. The occurrence row's `due_on` is updated in place (the UNIQUE key allows it because no other row has that date).

**5. Ledger and stock effect:** None. Schedules and occurrences never post (FR-M41.03-06). A `lease_due` amount is shown, not posted; the expense saved from it (MS3) posts Dr 5170 Lease / Cr cash, with `asset_id` and `operation_id` if chosen, by M13.03.

**6. Status flow**

Schedule (`schedules.status`; Part 1 §5.6):

| From | To | Who | Condition | Side effects |
|---|---|---|---|---|
| (new) | `active` | Create key of the type | Valid rule | Occurrences generated |
| `active` | `paused` | Update key | — | Pending future occurrences removed |
| `paused` | `active` | Update key | — | Regenerated from today |
| `active` | `completed` | Update key, or the operation's completion hook | — | Pending future removed |
| `active` or `paused` | `cancelled` | Update key, or the operation's abandonment hook | — | Pending future removed |

Occurrence (`schedule_occurrences.status`):

| From | To | Who | Condition | Side effects |
|---|---|---|---|---|
| (generated) | `pending` | System | — | — |
| `pending` or `missed` | `done` | Activity that names it; or "হয়ে গেছে" (`reminder`, `lease_due`); or the voucher saved from it (`loan_due`; `lease_due` from MS3) (FR-M13.03-10, FR-M13.05-12) | — | `done_activity_id` set when by activity; `done_voucher_id` set when by voucher |
| `pending` | `skipped` | Update key of the schedule, or activity create key | Optional reason | — |
| `pending` | `missed` | System | Date + 3 days passed | — |
| `done` | `pending` or `missed` | System | The fulfilling activity was cancelled, or the fulfilling voucher was reversed (FR-M13.03-11, FR-M13.05-12) | `done_voucher_id` cleared when by voucher |

**7. Permissions** (declared by the module owning each schedule type)

| Key | Label (BN / EN) | Owner | Manager | Data entry | Viewer |
|---|---|---|---|---|---|
| `agri.crop_cycle.schedule.view` | কাজের পরিকল্পনা দেখা / View crop tasks | ✓ | ✓ | ✓ | ✓ |
| `agri.crop_cycle.schedule.create` | কাজের পরিকল্পনা যোগ / Add crop tasks | ✓ | ✓ | ✓ | — |
| `agri.crop_cycle.schedule.update` | পরিকল্পনা বদল, থামানো ও বাদ / Edit, pause and skip crop tasks | ✓ | ✓ | — | — |
| `agri.crop_cycle.schedule.update_own` | নিজের পরিকল্পনা বদল (একই দিনে) / Edit own crop tasks (same day) | ✓ | ✓ | ✓ | — |
| `core.operation.reminder.view` | রিমাইন্ডার দেখা / View reminders | ✓ | ✓ | ✓ | ✓ |
| `core.operation.reminder.create` | রিমাইন্ডার যোগ / Add reminders | ✓ | ✓ | ✓ | — |
| `core.operation.reminder.update` | রিমাইন্ডার বদল / Edit reminders | ✓ | ✓ | — | — |
| `core.operation.reminder.update_own` | নিজের রিমাইন্ডার বদল (একই দিনে) / Edit own reminders (same day) | ✓ | ✓ | ✓ | — |

`lease_due` keys are declared by `agri.farm` (Part 3b, M05). Skipping an occurrence needs the schedule's update key or the activity create key of its expected type.

**8. Messages**

| ID | Key | Bangla | English |
|---|---|---|---|
| MSG-M41.03-01 | `core.operation.schedule.saved` | "{title}" পরিকল্পনায় রাখা হলো; প্রথম দিন {date} | "{title}" is scheduled; first date {date} |
| MSG-M41.03-02 | `core.operation.schedule.preview` | সামনের দিনগুলো: {dates} | Coming dates: {dates} |
| MSG-M41.03-03 | `core.operation.schedule.paused` | "{title}" থামানো হয়েছে; আবার চালু না করা পর্যন্ত মনে করানো হবে না | "{title}" is paused; no reminders until it is resumed |
| MSG-M41.03-04 | `core.operation.occurrence.skipped` | "{title}" ({date}) বাদ দেওয়া হলো | "{title}" ({date}) was skipped |
| MSG-M41.03-05 | `core.operation.occurrence.missed` | "{title}" ({date}) করা হয়নি | "{title}" ({date}) was not done |
| MSG-M41.03-06 | `core.operation.occurrence.mark_done` | হয়ে গেছে | Done |
| MSG-M41.03-07 | `core.operation.schedule.no_dates` | এই নিয়মে কোনো দিন পড়ে না; তারিখ বা নিয়ম দেখুন | This rule gives no dates; check the dates or the rule |
| MSG-M41.03-08 | `core.operation.schedule.start_moved` | চক্রের শুরুর তারিখ বদলানোয় {n}টি কাজের দিন সরানো হলো | The cycle's start date changed, so {n} task dates moved |

**9. Edge cases**

| Category | Case | Expected behaviour |
|---|---|---|
| Empty data | `until` before the first occurrence | MSG-M41.03-07; not saved |
| Duplicates | The nightly job runs twice | `ON CONFLICT DO NOTHING`; no duplicate occurrence; reminders deduplicated (M22.02) |
| Deleting a referenced record | The lease plot is archived while a `lease_due` schedule is active | Archive refused (BR-M33.01-05) until the schedule is completed or cancelled |
| Cancellation | A schedule is cancelled after 3 occurrences were done | Those 3 stay `done`; future pending ones are removed |
| Concurrency | An activity marks an occurrence done while the nightly job marks it missed | Row lock on the occurrence; `done` wins if the activity commits; if the job commits first, the activity changes `missed` to `done` |
| 7 days offline | A phone offline for 7 days with schedules pulled earlier | Local alarms fire on the phone (BR-M22.02-08); missed statuses update after sync |
| Module disabled | `agri.crop_cycle` switched off for 20 days and back on | No occurrences generated or reminders in the gap; generation resumes from the day it is switched on |
| Permission removed | A data-entry user tries to pause a crop task | `FORBIDDEN` |
| Closed period | — | N/A: schedules do not post |
| Mixed digits | `offset_days` typed "২৫" | 25 |
| Very large values | `daily`, interval 1, no end | Only 60 days are generated at any time; the job extends it night by night |

**10. API**

```
GET  /businesses/{b}/schedules?operation_id=…c07&status=active                        type's view key
POST /businesses/{b}/schedules                                                       type's create key
→ { "id": "0193ff…s15", "schedule_type": "crop_task", "title": "ইউরিয়া দিন ও মাটি তুলুন", "operation_id": "…c07",
    "activity_type": "fertilizer", "rule": { "freq": "after_start", "offset_days": 25 }, "starts_on": "2026-11-20",
    "remind_before_days": 1 }
← 201 { "id": "0193ff…s15", "status": "active", "next_due_on": "2026-12-15",
        "occurrences": [ { "id": "…oc31", "due_on": "2026-12-15", "status": "pending" } ], "version": 1 }
PATCH /businesses/{b}/schedules/{id}                                                 update or update_own
POST  /businesses/{b}/schedules/{id}/transition        → { "to": "paused" }          update key
GET   /businesses/{b}/schedule-occurrences?from=2026-12-01&to=2026-12-31&operation_id=…   view key
POST  /businesses/{b}/schedule-occurrences/{id}/skip   → { "reason": "বৃষ্টি হয়েছে, সেচ লাগবে না" }
POST  /businesses/{b}/schedule-occurrences/{id}/done   (reminder and lease_due only)
Errors: VALIDATION_FAILED (MSG-M41.03-07), INVALID_TRANSITION, VERSION_CONFLICT, FORBIDDEN, MODULE_DISABLED
```

Internal contract:

```php
interface ScheduleEngine
{
    public function generate(string $scheduleId, CarbonImmutable $until): int;   // idempotent; returns rows inserted
    public function moveAfterStart(string $operationId): int;                    // after a start-date change
    public function markMissed(CarbonImmutable $today): int;
}
```

Sync entities `schedule` (create, update, transition) and `schedule_occurrence` (transition: skip, done).

**11. Audit events:** `core.operation.schedule.created`, `.updated`, `.status_changed`; `core.operation.occurrence.skipped`, `.done_manual`. Generation and missed marking are recorded in `job_runs`, not per row.

**12. AI:** No in R1. Crop task lists (M06.04, Part 3b) are fixed lists, not AI advice (R4).

**13. Acceptance criteria**

AC-M41.03-01. Given CC-26-K7Q2-0007 started 20/11/2026, when the schedule "ইউরিয়া দিন ও মাটি তুলুন" with `after_start` 25 and remind 1 day is saved, then one occurrence for 15/12/2026 exists, and reminders are sent at 07:00 on 14/12 and 15/12/2026.

AC-M41.03-02. Given "সেচ দিন" every 10 days from 30/11/2026, when the nightly job runs twice on 01/12/2026, then occurrences exist for 30/11, 10/12, 20/12 and 30/12/2026 and 09/01, 19/01 and 29/01/2027, each exactly once.

AC-M41.03-03 (negative). Given a schedule whose `until` is before its first date, when it is saved, then MSG-M41.03-07 is returned and nothing is saved.

AC-M41.03-04. Given the cycle's start date changes from 20/11/2026 to 22/11/2026, when it is saved, then the pending top-dressing occurrence moves to 17/12/2026 and a done occurrence stays as it was.

AC-M41.03-05 (offline). Given a phone offline creates a schedule and records an activity for its first date, when both sync, then the server generates the occurrence and links the activity to it (BR-M41.02-03).

AC-M41.03-06 (negative). Given a `lease_due` occurrence, when its reminder is sent, then no voucher and no ledger entry exist.

---

## Data dictionary additions and changes in this part

These extend Part 1 §5 and the additions of Parts 2a and 2b. Later parts use them as if they were in Part 1.

### Changed columns and constraints

| # | Table | Change | Reason |
|---|---|---|---|
| 1 | `item_costs` | New `value_on_hand numeric(14,2) NOT NULL DEFAULT 0`. `avg_unit_cost` = round₄(`value_on_hand` ÷ `qty_on_hand`) while the quantity is positive; when the quantity reaches exactly 0 the value is 0 | Value-based moving average and zero-out rule (BR-M13.07-01, -02) |
| 2 | `stock_movements` | The note "`total_cost` = round₂(abs(qty_base) × unit_cost)" no longer holds for the movement that empties an item (it takes the remaining value) or for a reversal (original cost); no CHECK may enforce the product | BR-M13.07-02, -10 |
| 3 | `voucher_lines` | New `adjust_kind varchar(12) NULL` CHECK in ('transfer','adjust_in','adjust_out','damage','count','lot_split'), required on lines of `stock_adjustment` vouchers; `lot_split` (MS3) is allowed only on `stock_adjustment` lines whose `lot_id` is a lot with `source_type` = `harvest`, and only through `agri.harvest.lot.split` (M08.02); new `to_stock_location_id uuid NULL` FK `stock_locations` (required for `transfer`, ≠ `stock_location_id`; NULL for `lot_split`); new `to_lot_id uuid NULL` FK `lots` (MS3), required when `adjust_kind` = `lot_split` and NULL otherwise, ≠ `lot_id`, same item as `lot_id`; new `counted_qty_base numeric(14,3) NULL` and `book_qty_base numeric(14,3) NULL` (both required for `count`); `qty` CHECK becomes (`qty > 0` OR (`adjust_kind = 'count'` AND `qty = 0`)) | Manual stock movements without quantities or references in JSONB (M09.02, Plan rule 19, D-6); splitting part of a harvest lot into a new lot (FR-M08.02-10, -12) |
| 4 | `vouchers` | New `activity_id uuid NULL` FK `activities`, INDEX (`business_id`, `activity_id`) WHERE NOT NULL. `flags` values add `count_recomputed`, `possible_duplicate`, `closed_operation` | Linked vouchers of activities (M41.02); M09.02, M25.03, M41.01 |
| 5 | `activities` | New `flags text[] NOT NULL DEFAULT '{}'` (`possible_duplicate`, `closed_operation`, `occurrence_taken`); new `cancel_reason varchar(250) NULL` with CHECK (`status <> 'cancelled' OR cancel_reason IS NOT NULL`); new UNIQUE (`schedule_occurrence_id`) WHERE `status = 'done'` | M25.03, M41.01, M41.02 |
| 6 | `operations` | New `completion_count smallint NOT NULL DEFAULT 0`, + 1 at each completion | One true-up per completion (`cost_adjustments` key) (M13.07) |
| 7 | `sync_changes` | New `txid xid8 NOT NULL DEFAULT pg_current_xact_id()`; new INDEX (`business_id`, `txid`, `seq`). The pull cursor is opaque and encodes (`txid`, `seq`) | No change skipped by late commits (BR-M25.05-02) |
| 8 | `sync_op_results` | New `flags text[] NOT NULL DEFAULT '{}'`, `response jsonb NULL` (the result object as first returned), `is_final boolean NOT NULL` | Exact replay of final results only (FR-M25.03-01, -11) |
| 9 | `sync_batches` | New `server_errors integer NOT NULL DEFAULT 0` | M25.02 |
| 10 | `user_devices` | New `integrity_verdict varchar(20) NULL`, `integrity_checked_at timestamptz NULL` | Warning only (FR-M25.06-10) |
| 11 | `notifications` | New `ntf_id varchar(10) NOT NULL` (`TEST` for template tests), `group_key varchar(10) NULL` CHECK in ('reminders','stock','team','system','security'), `subject_type varchar(20) NULL`, `subject_id uuid NULL`, `route varchar(200) NULL`. `dedupe_key` format `{ntf}:{dedupe_subject}:{user_id}:{channel}` | M22.02 |
| 12 | `notification_templates` | New `title varchar(80) NULL`, required for channel `in_app`; each entry of `variables` adds `"lock_safe": bool` (default false) | M22.03 |
| 13 | `documents` | New `title varchar(100) NULL` | Several papers of one type (M34.01) |
| 14 | `attachments` | New UNIQUE (`owner_type`, `owner_id`, `sha256`) WHERE `deleted_at IS NULL`; new `thumbnail_key varchar(255) NULL` | Same file once per record (M25.03); thumbnails (M34.01) |
| 15 | `businesses` | New `storage_used_bytes bigint NOT NULL DEFAULT 0`, updated when an upload completes or a file is purged | Storage quota (M34.01) |
| 16 | `assets` | Codes `ST-001` for type `store`; codes are assigned by the server (a provisional label on the phone). Name uniqueness among active assets of a type is checked by the service (online refused, sync flagged `duplicate_name`), not by an index | M33.01 |
| 17 | `field_definitions.rules` | New keys `default`, `min_field`, `max_field` | Part 1 seed uses them ("default bn", "≥ lease_from") (BR-M31.07-04) |
| 18 | `entity_types.rules` | New keys: `ownerships` (asset types), `name_template` and `auto_start` (operation types), `reminder_audience` (schedule types) | M33.01, M41.01, M41.03 |

### New tables

**cost_adjustments** (source of `cost_allocation` postings; M13.07)

| Column | Type | Null | Default | Key / check | Notes |
|---|---|---|---|---|---|
| id | uuid | N | uuidv7() | PK | Source ID of the ledger entry |
| business_id | uuid | N | | FK businesses | |
| kind | varchar(25) | N | | CHECK in ('harvest_true_up','shortage_revaluation') | |
| item_id | uuid | N | | FK items | |
| operation_id | uuid | Y | | FK operations | Required for `harvest_true_up` |
| completion_seq | smallint | Y | | UNIQUE (`operation_id`, `kind`, `completion_seq`) WHERE `kind = 'harvest_true_up'` | `operations.completion_count` at completion |
| amount | numeric(14,2) | N | | CHECK `amount <> 0` | Positive: value added to stock |
| cost_to_date | numeric(14,2) | Y | | | C (true-up) |
| moved_before | numeric(14,2) | Y | | | M (true-up) |
| qty_on_hand | numeric(14,3) | Y | | | Q (true-up) |
| qty_harvested | numeric(14,3) | Y | | | H_total (true-up) |
| shortage_qty | numeric(14,3) | Y | | | q (revaluation) |
| shortage_value | numeric(14,2) | Y | | | V (revaluation) |
| in_unit_cost | numeric(14,4) | Y | | | c (revaluation) |
| trigger_movement_id | uuid | Y | | FK stock_movements | The in-movement that refilled the shortage |
| entry_date | date | N | | | |
| status | varchar(10) | N | 'posted' | CHECK in ('posted','reversed') | |
| ledger_entry_id | uuid | N | | FK ledger_entries | |
| reversed_at | timestamptz | Y | | | Reopen |
| created_at | timestamptz | N | now() | | |

Phone-only tables (Drift, per business database): `upload_queue` (M25.02, fields in its section 2), `form_drafts` (`id`, `entity`, `type_key`, `fields_version`, `payload`, `created_at`; M31.07), `pull_state` (`cursor`, `state`, `history_from`; M25.05), and the outbox columns `attempts`, `next_try_at`, `server_error_count`, `last_error_code`, `trace_id` (M25.02).

### New `platform_settings` keys

All keys in the settings tables of M22 (`push.*`, `notifications.*`), M25 (`sync.*`) and M41 (`schedule.*`) in this part, plus:

| Key | Value [PROPOSED] | Used by |
|---|---|---|
| `form.draft_days` | 7 | M09.01, M31.07, M34.01 |
| `document.storage_quota_mb` | 1,024 [ASSUMPTION — OI-65] | M34.01 |
| `document.archive_days` | 30 | M34.01 |
| `document.max_files` / `attachment.max_per_record` | 10 / 5 | M34.01 |
| `app.file_cache_mb` | 200 | M34.01 |
| `costing.reconcile_time` | 02:30 Asia/Dhaka (with the ledger integrity check) | M13.07 |

### Additions to the conventions in §3.0

| Item | Addition |
|---|---|
| Sync push actions (§3.0.6) | Add `transition` (`payload.to`, optional `payload.reason`) and `delete`. Allowed actions per entity are declared in the module manifest (BR-M25.05-01). |
| Sync op flags (§3.0.6) | New: `possible_duplicate` (M25.03), `count_recomputed` (M09.02), `closed_operation` (M41.01), `occurrence_taken` (M41.02). A replayed batch answers with `batch_replayed: true`. |
| Sync pull (§3.0.6) | The cursor is opaque. `config` adds `purge_entities` and `history_from`. Request and response bodies over 1 KB are gzip-compressed. Re-download of listed entities with `entities=`. |
| Sync entities (§3.0.6) | MS2 list in BR-M25.05-01. |
| Local op states (app only) | Add `stuck` (M25.02). |
| Idempotency (§3.0.5) | A repeated `Idempotency-Key` with a different body returns `ID_CONFLICT` (FR-M25.03-06). Only final op results are replayed (FR-M25.03-11). |
| Permission actions (§3.0.12) | `reverse` is also used for cancelling an activity and, owner only, for reopening a completed crop cycle. |
| Message keys (§3.0.13) | New global keys `core.validation.not_before_field` and `core.validation.not_after_field` (M31.07). All keys in the Messages tables of this part. Online-only screens of this part (opening stock, notification choices) use `core.common.internet_required` (Part 2a). |
| Internal contracts | `StockService` (M09.02), `CostingService` (M13.07), `Notifier` (M22.02), `ScheduleEngine` (M41.03). |
| Notification dedupe key | `{ntf}:{dedupe_subject}:{user_id}:{channel}` (BR-M22.02-03). |

### Permission keys introduced

| Module | Keys |
|---|---|
| `core.inventory` | `stock.view`, `store.create`, `store.update`, `opening.create`, `opening.reverse`, `movement.create`, `movement.reverse` |
| `core.document` | `document.view`, `document.create`, `document.update`, `document.delete`, `document.export` |
| `core.operation` | `reminder.view`, `reminder.create`, `reminder.update`, `reminder.update_own` |
| `agri.crop_cycle` (declared here because M41 needs them; Part 3b uses them) | `cycle.view`, `cycle.create`, `cycle.update`, `cycle.update_own`, `cycle.delete`, `cycle.reverse`*, `cycle.export`; `activity.view`, `activity.create`, `activity.update`, `activity.update_own`, `activity.reverse`, `activity.export`; `schedule.view`, `schedule.create`, `schedule.update`, `schedule.update_own` |
| Platform | `admin.notification_template.view`, `admin.notification_template.update` |
| Referenced, defined in Part 3b | `agri.farm.plot.*`, `agri.farm.lease.*`, `agri.labor.machine.*` and the attendance keys of `agri.labor`; the MS2 subset of `core.party.party.*` |

\* owner only (BR-M02.03-01).

### Page list additions and changes (§4.3)

| Page | Change |
|---|---|
| App header | Bell with the unread count across businesses (M22.02) |
| PG-A08 | Account chooser when two accounts share the phone; fingerprint prompt (M25.06) |
| PG-A17, PG-A28, PG-A35 | Built on the asset register: provisional codes, ownership and counterparty, archive rules (M33.01) |
| PG-A23 | Generic activity form: link to a planned task, photos, cancel with reason, voucher replacement notice (M41.02) |
| PG-A24 | Occurrences from the schedule engine, local computation offline (M41.03; the calendar itself is M06.04, Part 3b) |
| PG-A31 | Value per item, store split, "আনুমানিক" mark, movement history (M09.01, M09.02) |
| PG-A33 | Kinds transfer, more found, less found, damaged, count; reversal (M09.02) |
| PG-A35 | Main store mark, archive only at zero stock, link to a store building (M09.01) |
| PG-A50 | Roles O → O M (Part 1 §2.3 row "opening balances"); tab "মজুদ" for opening stock in MS2; money tabs come with M13.08 in MS3 |
| PG-A60 | Section "এই ফোন": fingerprint, lock time, second account; phones list with last sync (M25.06) |
| PG-A62 | Each member's last sync time (M25.02) |
| PG-A64 | Documents with type and owner filters, "মুছে ফেলা" list with restore, share (M34.01) |
| PG-A65 | Tabs "নোটিফিকেশন" (inbox) and "সেটিংস" (choices by group and business) (M22.02, M22.03) |
| PG-A66 | Adds stuck entries with support code, photos waiting and failed, Wi-Fi-only switch, next try time; "Sent with warning" adds `possible_duplicate`, `closed_operation`, `count_recomputed` (M25.02, M25.03). From MS3 (M25.04, Part 4a): new section "মেলাতে হবে" with the compare screen, counted apart in the header badge; "Sent with warning" adds `lot_repicked`, `expired_lot`, `ref_reversed` and merge notes (M25.04, M09.03); it also lists ops applied to the survivor of a merge (MSG-M10.01-10) and offline party openings whose posted difference differs from the one the phone showed (MSG-M10.01-02) or that posted nothing (MSG-M13.08-04) (M10.01) |
| PG-W06, PG-W11, PG-W20 | Web versions of activities, stock and documents use the same generated forms (M31.07) |
| PG-D13 | Form preview uses the M31.07 builder |
| PG-D14 | Template editor with preview, lock-screen check, test send and versions (M22.03) |

### Notification IDs reserved (full specification in Part 6 §7)

| ID | Event | Channel | Sub-modules |
|---|---|---|---|
| NTF-14 | Task or reminder due (from `remind_before_days` to the due date); task missed | In-app per occurrence; push grouped per business and day (users per `reminder_audience`) | M41.03, M22.02 |
| NTF-15 | Stock went short after sync; a count was recomputed | In-app and push (holders of `core.inventory.movement.create`) | M09.02 |
| NTF-16 | Entries stuck on a server error, or rejected; from MS3 also changes waiting in "মেলাতে হবে" for `sync.conflict_remind_hours` (72), then every 72 hours while they wait | Device-raised (FR-NTF-20): in-app item and phone notification on the phone that holds the entries, for the user who made them; templates `sync.stuck`, `sync.rejected`, `sync.conflict_waiting` | M25.02, M25.04 |
| NTF-17 | Photo or file not uploaded after 7 days; business storage at 80% and 100% | Upload: device-raised (FR-NTF-20), in-app item and phone notification for the maker, template `document.upload_failed`; storage: in-app and push to the owner | M25.02, M34.01 |
| NTF-18 | Payment due (lease rent, loan or দাদন instalment to pay): pending `lease_due` occurrences, and from MS3 `loan_due` occurrences of `borrowing` and `dadan_taken` loans (scope added by Part 4b) | In-app (with amount) and push (count only); `lease_due` to holders of `agri.farm.lease.view`, `loan_due` to holders of `core.ledger.loan.create` | M41.03, M05.03, M13.05 |
| NTF-26 | Loan instalment to collect (MS3): pending `loan_due` occurrences of `lending` loans, from `remind_before_days` to the due date; ID reserved in Part 4b | In-app (with party and amount) and push (count only) to holders of `core.ledger.loan.create` | M41.03, M13.05 |
| NTF-10 (scope) | Now also: stock value differs from the stock accounts (M13.07); a schedule job failed (M41.03) | Admin in-app | M13.07, M41.03 |

### Corrections made to Part 1, Part 2a and Part 2b

Folded into the earlier parts in v0.2; see the correction history (Part 6c, Appendix B, which keeps every row with its fold status).

## New open issues in this part

| OI | Question | Why it matters | Blocks | Options and recommendation | Decision owner | Needed before | Source |
|---|---|---|---|---|---|---|---|
| OI-62 | Approve the costing engine: value-based moving average per item, zero-out rule, harvest estimate by expected yield, true-up at completion limited to the share still in stock, shortage revaluation through 5910, nightly reconciliation | Every profit figure and the stock accounts depend on it | M13.07, M08 (Part 3b), M09.02 | Approve as written; review with pilot data after the first season | Accountant (G4) | Build of M13.07 in MS2 | OI-04 |
| OI-63 | How are by-products (straw, potato haulm) costed? | Giving them cost lowers the main crop's cost; zero overstates by-product profit | M13.07, M08.01 | Recommend: zero cost in R1; split by relative sales value later if farmers sell by-products often | Accountant, product owner | MS3 | New |
| OI-64 | Should the asset form post its purchase cost? | Posting without a payment side would invent or unbalance entries | M33.01, M13.08, M11.01 | Recommend: information only; post through opening balance or purchase (MS3); depreciation in R4 | Accountant | MS3 | New |
| OI-65 | What file storage quota per business, and how long are removed documents kept? | Object storage costs money; farmers must not lose deeds by accident | M34.01, M26.06 | Recommend: 1 GB per business, 30 days in "মুছে ফেলা"; revisit with real usage | Product owner, finance | Pilot | New |
| OI-66 | Must an asset's ownership history (lease, then bought) be kept with dates for reports? | Profit by plot over years may need it | M33.01, M33.02 | Recommend: audit log only in R1; dated history if the pilot needs it | Product owner | MS3 | New |
| OI-67 | Approve the look-alike rule for possible duplicates (same type, party or operation (payment accounts for types without a party), amount or quantity, date; different users or within 10 minutes) | Too strict flags real entries; too loose misses double payments | M25.03 | Recommend as written; measure flags and clears in the pilot | Product owner | MS2 | New |
| OI-68 | Approve the notification limits: quiet hours 22:00–07:00, 10 non-urgent pushes per user per day, reminders at 07:00 for everyone | Too many pushes make farmers turn them off; fixed times may not suit everyone | M22.02, M22.03, M41.03 | Recommend as written; per-user reminder time after the pilot | Product owner | MS2 | New |
| OI-69 | Approve fingerprint unlock and two accounts per phone | Shared phones are common; both features weaken separation if done badly | M25.06 | Recommend: allow both, strong biometrics only, PIN always available, separate keys per account; security review before release | Security lead, product owner | MS2 | New |
| OI-70 | When an activity with a linked voucher changes its amount, replace the voucher automatically, or require cancel and re-entry? | Replacement is easier for farmers; cancel and re-entry is plainer for the accountant | M41.02, M07.02, M06.03 | Recommend: automatic replacement in one transaction, with both entries visible | Accountant (G4) | MS2 | New |
| OI-71 | Keep 400 days of transaction history on the phone and read older history online? | Phone storage and first-download time vs offline access to old records | M25.05 | Recommend as written | Product owner, tech lead | MS2 | New |
| OI-72 | After a crop cycle is completed, refuse new entries online but accept and flag those that come through sync? | Late costs either change a closed cycle or are lost from it | M41.01, M13.07 | Recommend as written; the owner may reopen and complete again | Accountant | MS2 | New |

---

End of Part 3a. Reply "continue" for Part 3b: §3 features for MS2 — agriculture (M05 Farm & Land, M06 Crop Cycle, M07 Labour & Machinery, M08 Harvest).
