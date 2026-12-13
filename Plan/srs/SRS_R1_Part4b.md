# Software Requirements Specification

## HisabDali (হিসাবডালি) — Release 1 (SME Core, Agriculture, AI entry beta)

### Part 4b of 6 — §3 Features for MS3: sales, accounting (vouchers, cash, income and expense, dues, loans, profit), sync conflicts and profit by asset

| Item | Value |
|---|---|
| Document | SRS-R1, Part 4b of 6 |
| Version | 0.3, draft for review (corrections folded in v0.2, fold-review fixes in v0.3; see the version history in Part 1) |
| Date | 12 December 2026 (v0.1: 9 December 2026) |
| Builds on | [Part 1](SRS_R1_Part1.md) (OI-01 to OI-31), [Part 2a](SRS_R1_Part2a.md) (OI-32 to OI-48), [Part 2b](SRS_R1_Part2b.md) (OI-49 to OI-61), [Part 3a](SRS_R1_Part3a.md) (OI-62 to OI-72), [Part 3b](SRS_R1_Part3b.md) (OI-73 to OI-91) and [Part 4a](SRS_R1_Part4a.md) (M06.03, M07.03, M08.02/04/05, M09.03/04, M10, M11; OI-92 to OI-110) |
| Next part | Part 5: §3 features for MS4 |
| Status | Draft. Nothing here is approved until the product owner signs it off (OI-02). |

---

## Coverage of this part

| Module | Sub-modules in this part | Count |
|---|---|---|
| M12 Sales | M12.01 sale, M12.02 collection, M12.03 sales return, M12.04 memo and PDF share | 4 |
| M13 Accounting & Finance | M13.02 payment accounts and cashbook, M13.03 income and expense, M13.04 receivables and payables, M13.05 loans and দাদন, M13.06 profit and loss, M13.08 opening balances and transfers, M13.09 owner money and inter-business, M13.12 universal voucher | 8 |
| M25 Offline Sync | M25.04 conflict rule | 1 |
| M33 Asset Register | M33.02 income, expense and profit by asset | 1 |
| **Total** | | **14** |

Together with Part 4a (15): 29 of 29 MS3 sub-modules. After this part every R1 sub-module of MS1 to MS3 is specified; MS4 follows in Part 5.

## How to read a feature

Same as Part 4a: the 13 items, the API, offline, list and money-document conventions, the generic engines, sample data, the storyline-and-what-if rule, posting examples and NTF IDs are as described there. The universal voucher engine those conventions name is M13.12 in this part.

The sample farm, the harvest lots and the **December 2026 storyline** (cash 1010, বিকাশ, stock and party balances) are listed in Part 4a under "Sample farm used in the examples" and "December 2026 storyline"; every storyline figure in this part follows them.

### Postings introduced in this part

All [PROPOSED-G4]; the posting service of the Ledger module writes them (BR-POST-09). The line conventions every rule follows (discount share, set-off lines, charge lines with `paid_from_account_id`, due to the party account) are in BR-M13.12-02. M12.04, M13.04, M13.06, M25.04 and M33.02 post nothing.

| Rule key | Voucher | Debit | Credit | Dimensions | Feature |
|---|---|---|---|---|---|
| `sale.v1` | `sale` SL | Payment accounts (received); 2110 নেওয়া দাদন (set-off); 1100 পাওনা (due); 5010 COGS (cost of each stocked line at the moving average); for each charge, its expense heading | 4010 Crop sales (`crop`, `crop_variety`) or 4020 Other sales (`input`, `goods`, `service`), net of `discount_share` (M13.12); the stock account of the item type (1210, 1200, 1220) for the cost; for each charge, its `paid_from_account_id` | Buyer `party_id` on 2110, 1100 and income; the দাদন's `operation_id` on the 2110 line (M13.05); `operation_id` and `asset_id` of the line's lot on income and cost lines; a charge takes the cycle when all item lines share one | M12.01 |
| `collection.v1` | `collection` CL | Payment accounts | 1100 পাওনা | Buyer `party_id` on 1100 | M12.02 |
| `sale_return.v1` | `sale_return` SR | 4900 Sales returns (value returned); the stock account of the item type (at the original movement's unit cost) | Payment accounts (refund); 1100 পাওনা (the rest, buyer); 5010 COGS | `operation_id` and `asset_id` of each original sale line; buyer `party_id` on 4900 and 1100 | M12.03 |
| `transfer.v1` | `transfer` TR | The receiving payment account (account line); 5220 for a charge | The sending payment account (payment line); `paid_from_account_id` for a charge | None | M13.08 |
| `opening_balance.v1` | `opening_balance` OB | Account lines with `side` debit; item lines on their stock account (BR-M13.07-03); 3030 when the lines net to a credit | Account lines with `side` credit; 3030 when the lines net to a debit | `party_id` per line | M13.08 (also the stock-only openings of M09.01) |
| `cash_count.v1` | `cash_count` CA | 5920 when short; the payment account when over | The payment account when short; 5920 when over | None | M13.02 |
| `expense.v1` (generalised; same key as Part 3b) | `expense` EX | Each category line (any `is_category` expense account) | Each payment line; 2010 Payable (voucher's party) for `due_total` | Category lines: own or header `operation_id` and `asset_id`; asset filled from the cycle's plot when empty (FR-M13.11-10); a machine overrides the fill. Other lines: none | M13.03 |
| `income.v1` (generalised; same key as Part 3b) | `income` IN | Each payment line; 1100 Receivable (voucher's party) for `due_total` | Each category line (any `is_category` income account) | Same | M13.03 |
| `loan_received.v1` | `loan_received` LR | Payment account(s): money received; 5210: fee kept by the lender | 2100 (loan) or 2110 (দাদন): principal | Lender `party_id` on the loan-account line; loan `operation_id` on the loan-account and 5210 lines | M13.05 |
| `loan_repayment.v1` | `loan_repayment` LP | 2100 or 2110: principal; 5210: interest or charge | Payment account(s) | Same | M13.05 |
| `loan_given.v1` | `loan_given` LG | 1120: principal | Payment account(s) | Borrower `party_id` and loan `operation_id` on the 1120 line | M13.05 |
| `loan_recovery.v1` | `loan_recovery` LC | Payment account(s); 5220: cost paid to receive it | 1120: principal; payment account: that cost | Same | M13.05 |
| `income.v1` (M13.03), linked to a recovery | `income` IN, `ref_voucher_id` = the LC | Payment account | 4090 Other income: interest received | Borrower `party_id`, loan `operation_id` | M13.05 |
| `sale.v1` set-off line (M12.01) | `sale` SL | 2110: amount taken off the দাদন | — (the sale's own credits) | Lender `party_id`, দাদন `operation_id` on the 2110 line | M13.05 |
| `owner_contribution.v1` | `owner_contribution` OC | Payment account(s) | 3010 Owner capital | — | M13.09 |
| `owner_drawing.v1` | `owner_drawing` OD | 3020 Owner drawings | Payment account(s) | — | M13.09 |
| `inter_business.v1` | `inter_business` IB, one in each business | Giving business: 3040; receiving business: payment account | Giving business: payment account; receiving business: 3040 | `counterpart_business_id`, `pair_id` on the vouchers | M13.09 |

---

## 3.29 M12 · Sales (`core.sales`)

| Item | Value |
|---|---|
| Release and milestone | R1 · MS3 (M12.01, M12.02, M12.03, M12.04). The whole module is MS3. |
| Actors | Owner, Manager, Data entry, Viewer; System (voucher engine, stock, costing, posting, memo rendering on the web). Buyers are parties, not app users, in R1 (a party linked to a platform account is M10.03) |
| Depends on | M13.12 (universal voucher engine: numbers, discount, payment, set-off and charge lines, reversal and "ঠিক করুন"), M13.11 (posting), M13.07 (moving average, reversal costs), M09.01 and M09.02 (stores, `StockService`), M09.03 (lots and the default lot pick), M10.01 and M10.02 (parties, party ledger), M13.02 (payment accounts), M13.04 (dues ageing), M13.05 (দাদন set-off rule), M25.02, M25.03 and M25.05 (sync, duplicates), M31.07 (forms), M04.03 (units) |
| Tables | `vouchers` and `voucher_lines` (types `sale`, `collection`, `sale_return`; column `ref_line_id` of M11.03), `stock_movements` (`sale_out`, `sale_return_in`), `stock_balances`, `item_costs`, `lots`, `ledger_entries`, `ledger_lines`, `party_balances`, `businesses.settings` (memo keys) |
| Switch off | Owner, at any time (M31.03; `core.sales` is switchable, OI-06). When off, PG-A39 to PG-A42, the quick-entry buttons "বিক্রি" and "টাকা পেলাম" and the memo are hidden; posted sales, collections and returns stay in the books, the party ledger and reports (FR-M31.04-07). Buyers' dues stay on PG-A53 (M13.04) but cannot be collected in the app while the module is off, so M31.03 shows MSG-M12.02-09 first when buyers still owe money |

Module rules that apply to every feature here: every sale, collection and return is a voucher of the universal voucher engine (M13.12) and is posted by the posting service (M13.11), never on the phone; every amount is computed on the server from quantities, rates and payment lines (a client that sends a computed amount gets `VALIDATION_FAILED` with rule `server_computed`); goods leave and come back only through `StockService` at the moving average of M13.07; income and cost of goods sold of a line that takes stock from a harvest lot carry that lot's crop cycle (`operation_id`) and the cycle's plot (`asset_id`), so crop and plot profit need no second query (Part 1 §5.6, BR-M13.11-06); who owes whom is read from the ledger by party (`party_balances`), never typed in; quantities, rates, amounts and the accounts that post are columns, not JSONB (Plan rule 19).

### M12.01 · Crop and goods sale (cash, credit or partial)

**M12.01 · Crop and goods sale: cash, credit or partial · MS3 · Core · M12 (`core.sales`) · depends on M13.12, M13.11, M13.07, M09.02, M09.03, M10.01, M13.05, M25.03, M25.05 · tables `vouchers`, `voucher_lines`, `stock_movements`, `stock_balances`, `item_costs`, `lots`, `ledger_entries`, `ledger_lines`, `party_balances` · voucher type `sale` (SL)**

**1. Description and user story**

A sale records produce or goods handed to a buyer and the money received for them now, if any. The buyer may pay in full (cash sale), pay nothing now (credit sale, বাকি) or pay part (partial). The sale takes the goods out of a store and, for produce, out of a harvest lot, so the income and the cost of what was sold land on the crop cycle that grew it. What is left unpaid is owed by the buyer and appears in the party ledger (M10.02) and the dues list (M13.04). A buyer who has given দাদন may settle part or all of the sale against it ("দাদন থেকে কাটা", the set-off rule of M13.05).

As a farmer, I want to write down 5 মণ of Aman paddy sold to করিম মিয়া for ৳6,000.00, of which he paid ৳4,000.00 in cash, so that my cash, his due and the crop's profit are right at once. Example (sample): SL-26-K7Q2-0042 on 09/12/2026, the worked example of BR-M12.01-02.

As an owner, I want to see what each মণ cost me while I type the price so that I do not sell at a loss by mistake. Example: the form shows "খরচ প্রতি মণ ৳৬০৯.৬০" for ব্রি ধান ৪৯ (average ৳15.2400 per kg).

As a data entry member at the হাট, I want to record a sale on my phone without internet and share the memo at once so that the buyer leaves with a paper (M12.04).

**2. Input fields**

Header (PG-A39, PG-W13):

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `voucher_date` | তারিখ / Date | date | Y | Not in the future (BR-DATE-01); online, after the lock date (BR-POST-07) | Today | — | `vouchers.voucher_date` | Y |
| `party_id` | ক্রেতা / Buyer | picker or quick add (M07.01 shared sheet, role `customer`) | Y when anything is due or a set-off line is used | An active party of the business (through sync an archived one is accepted) | Empty, shown as "নগদ ক্রেতা" | — | `vouchers.party_id` | Y |
| `discount_total` | ছাড় / Discount | money | N | 0.00 up to the subtotal (CHECK in Part 1) | 0.00 | — | `vouchers.discount_total` | Y |
| `notes` | নোট / Note | string | N | ≤ 500 characters | — | — | `vouchers.notes` | Y |
| `reason` | বাতিলের কারণ / Reason to reverse | string | Y on reverse | 10–250 characters | — | — | `vouchers.reversal_reason` | Y |

Item lines (at most `sales.max_item_lines`, 100):

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `lines[].item_id` | পণ্য / Item | picker | Y | An active item of the business of type `crop`, `crop_variety`, `input`, `goods` or `service` (through sync an archived one is accepted) | The item sold last | — | `voucher_lines.item_id` | Y |
| `lines[].stock_location_id` | কোন গুদাম থেকে / From store | select | Y for stocked items (`track_stock`) | An active store; the picker shows the balance of the item in each store | The store of the default lot (M09.03), else the main store | — | `voucher_lines.stock_location_id` | Y |
| `lines[].lot_id` | লট / Lot | select | Y for items with `track_lots` | A lot of the item that has a balance in that store; expired lots are never picked by default (M09.03) | The default pick of M09.03 (produce: oldest `lot_date` first) | One lot per line (BR-M12.01-09) | `voucher_lines.lot_id` | Y |
| `lines[].qty` | পরিমাণ / Quantity | quantity | Y | > 0.000 and ≤ 99,999,999,999.999 (BR-NUM-03) | — | — | `voucher_lines.qty`; `qty_base` = round₃(qty × factor) | Y |
| `lines[].unit_id` | একক / Unit | select | Y | A unit that converts to the item's base unit (M04.03) | `crop_display_unit` (মণ) for produce, else the base unit | — | `voucher_lines.unit_id`, `factor` (copied) | Y |
| `lines[].kg_per_maund` | প্রতি মণে কেজি / kg per মণ | quantity | N; shown only when the unit is মণ | 40.000 to 45.000 [ASSUMPTION — OI-114] | 40.000 (the unit conversion) | — | `voucher_lines.factor` | Y |
| `lines[].rate` | দর (প্রতি একক) / Rate per unit | rate | Y | ≥ 0.0000, 4 decimals, within the rate type (§3.0.7) | The last rate to this buyer for this item, else the item's last sale rate | — | `voucher_lines.rate` | Y |
| `lines[].amount` | দাম / Amount | money | — | Read-only: round₂(qty × rate); never sent by the client | — | — | `voucher_lines.amount` | Y (shown) |

Money lines:

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `payments[].account_id` | কীভাবে পেলেন / Received in | select | Y per payment line | An active payment account (`is_payment_account`), or 2110 নেওয়া দাদন of the same buyer as a set-off line carrying the দাদন's `operation_id`, for holders of `core.ledger.loan.create` (BR-M12.01-07) | 1010 Cash | One line per account | `voucher_lines.account_id` (kind `payment`) | Y |
| `payments[].amount` | কত পেলেন / Amount received | money | Y per line | > 0.00; Σ ≤ total (CHECK `paid_total ≤ total`); a set-off line ≤ the buyer's দাদন balance (online) | The switch "পুরো টাকা পেয়েছি" fills the total in one cash line | — | `voucher_lines.amount`; Σ = `vouchers.paid_total` | Y |
| `charges[].account_id` | কী খরচ / Selling cost | select | Y per charge line | An active expense heading (`is_category`, type `expense`): 5200 Transport, 5290 Other expenses or a custom heading | 5200 | — | `voucher_lines.account_id` (kind `charge`) | Y |
| `charges[].paid_from_account_id` | কোথা থেকে দিলেন / Paid from | select | Y per charge line | An active payment account | 1010 Cash | — | `voucher_lines.paid_from_account_id` (M13.12) | Y |
| `charges[].amount` | টাকা / Amount | money | Y per charge line | > 0.00 | — | — | `voucher_lines.amount` | Y |
| `charges[].description` | বিবরণ / Description | string | N | ≤ 200 characters | — | — | `voucher_lines.description` | Y |

**3. Workflow and functional requirements**

Sale form (PG-A39; quick entry "বিক্রি", route `/vouchers/new/sale`, Part 1 §4.2):

1. The user picks the date and the buyer, or leaves the buyer empty for a cash sale. With a buyer, the form shows what the buyer owes now (`party_balance` on 1100 plus the user's unsent entries, "আনুমানিক" while some are unsent), an advance if the balance is a credit (MSG-M12.01-15), and the দাদন the buyer has given, if any (MSG-M12.01-07).
2. For each line the user picks the item; the app proposes the store and the lot (M09.03) and shows "ফসলের চক্র: … (লট … থেকে)" read-only (MSG-M12.01-12). The user types the quantity in মণ or কেজি and the rate per unit; the line amount appears. Holders of `core.ledger.ledger.view` also see the cost per unit and the margin; a rate below cost shows MSG-M12.01-05.
3. If the quantity is more than the lot holds in that store, the app takes the rest from the next lot of the default pick in a new line (MSG-M12.01-06); with no further lot it shows the shortfall (MSG-M12.01-04).
4. Optional: discount; selling costs the farm paid itself (transport to the হাট, market toll, labour), each with "কোথা থেকে দিলেন".
5. The money part shows the total, "এখন পেলাম" with the account (several accounts allowed), "দাদন থেকে কাটা" when the buyer has given দাদন and the user holds `core.ledger.loan.create` (FR-M12.01-10), and "বাকি থাকল". A due above ৳0.00 without a buyer shows MSG-M12.01-02.
6. "সংরক্ষণ ও মেমো" saves and opens the memo (M12.04); "সংরক্ষণ" saves only. Offline, the voucher, its local movements and the estimated cost are written with the outbox op (M25.01); online, the server posts in one transaction.

The web form (PG-W13) has the same fields and rules, with a table of lines and keyboard entry.

Reverse and correct (sale detail on PG-A47, PG-W13): ⋮ → "বাতিল করুন" with a reason (MSG-M12.01-09), or "ঠিক করুন", which reverses the sale and saves a corrected one in one transaction (M13.12). A sale with posted returns cannot be reversed until its returns are reversed (MSG-M12.01-11).

FR-M12.01-01. A sale shall be saved as one voucher of type `sale` through the voucher engine of M13.12, which allocates the number `SL-<FY>-<DEVICE>-<SEQ>` (made on the phone offline, `SRV0` on the web), writes the voucher, its stock movements and its ledger entry in one transaction (BR-POST-01).

FR-M12.01-02. The server shall compute `qty_base` = round₃(qty × factor), each line amount = round₂(qty × rate), `subtotal`, each line's `discount_share` (the discount rule of M13.12), `total` = subtotal − discount_total, `paid_total` = Σ payment lines and `due_total` = total − paid_total. A request that carries `amount`, `qty_base`, `subtotal`, `total`, `paid_total` or `due_total` for a sale shall be refused with `VALIDATION_FAILED` and rule `server_computed`; payment and charge line amounts are typed and accepted.

FR-M12.01-03. A sale whose `due_total` is above 0.00, or that has a set-off line, shall have a `party_id`; otherwise it shall be refused with MSG-M12.01-02. A sale without a party is a cash sale shown as "নগদ ক্রেতা" (MSG-M12.01-13).

FR-M12.01-04. When the party of a sale does not hold the role `customer`, the server shall add it in the same transaction and the app shall show MSG-M07.01-04 [PROPOSED].

FR-M12.01-05. Each item line of a stocked item shall move stock once through `StockService` with movement type `sale_out`, from its store and lot, costed at the item's moving average (FR-M13.07-03, including the zero-out rule BR-M13.07-02). Lines of `service` items move no stock and have no cost.

FR-M12.01-06. Online, a line whose quantity is more than the balance of its (item, lot, store) shall be refused with `INSUFFICIENT_STOCK` and MSG-M12.01-04, and nothing is saved. A sale arriving through sync shall be accepted; a movement that takes a balance below zero is marked `shortage` and the voucher flagged `shortage` (FR-M09.02-03, AUD B-01).

FR-M12.01-07. The sale shall be posted by rule `sale.v1` (BR-M12.01-01). Lines of the same account and the same dimensions shall be summed; a debit and a credit on the same account are never netted against each other; all-zero lines are dropped (FR-M13.11-05).

FR-M12.01-08. The income line and the cost-of-sale line of an item line shall carry the `operation_id` of the line's lot and the cycle's plot as `asset_id` (BR-M13.11-06). A line from a lot without a crop cycle, or of an item without lots, carries no `operation_id`. The user cannot choose or change the cycle of a line.

FR-M12.01-09. A sale from a lot of a cycle that is `completed` or `abandoned` shall be accepted online and through sync; the closed-cycle rule FR-M41.01-06 does not apply to sales, which only carry the lot's dimension.

FR-M12.01-10. Payment lines shall use active payment accounts. A set-off line on 2110 shall carry the sale's `party_id` and the `operation_id` of the buyer's দাদন (M13.05), and is allowed only for the type `sale` (the set-off rule of M13.12 and the দাদন rule of M13.05). It is offered only to holders of `core.ledger.loan.create`; the server refuses a set-off line from any other user with `FORBIDDEN`. The form caps the line at the দাদন's balance with MSG-M12.01-08. Online, a set-off line above that balance, read with the দাদন's row locked, shall be refused with `VALIDATION_FAILED` (rule `set_off_above_balance`) and MSG-M13.12-08; through sync it shall be accepted and the voucher flagged `set_off_over` (FR-M13.12-09) [PROPOSED].

FR-M12.01-11. A charge line shall be posted Dr its expense heading / Cr its `paid_from_account_id`, outside `subtotal`, `total`, `paid_total` and `due_total` (M13.12). It carries the `operation_id` and `asset_id` of the item lines when all of them carry the same cycle, otherwise none [PROPOSED-G4]. Charges are not printed on the buyer's memo (M12.04).

FR-M12.01-12. For holders of `core.ledger.ledger.view` the form and the API shall show the item's average cost per entered unit and the margin of each line; when the rate is below that cost the app shall warn with MSG-M12.01-05 and save if the user confirms. Other users see neither cost nor margin (Part 3b convention "Money on operational screens", OI-80).

FR-M12.01-13. The app shall propose the lot of each line by the default pick of M09.03 and, when the quantity is more than that lot holds in the store, split the line into two lines from the next lots (MSG-M12.01-06). The server never splits a line.

FR-M12.01-14. Reversing a sale shall need `core.sales.sale.reverse` and a reason, be dated by BR-POST-04, return the goods to their stores and lots at the unit costs of the original movements (FR-M13.07-11) and reverse the ledger entry. When the business setting `reversal_needs_owner_approval` is on, a reversal by a manager becomes a request the owner approves (FR-M02.03-R09, M13.12). A sale with at least one posted `sale_return` shall be refused with `INVALID_TRANSITION` and MSG-M12.01-11.

FR-M12.01-15. "ঠিক করুন" shall reverse the sale and post the corrected sale in one transaction with `ref_voucher_id` = the old sale (M13.12); the online stock check applies to the net change per item, lot and store (Part 3b convention "Corrections of non-editable vouchers"). It needs both `core.sales.sale.reverse` and `core.sales.sale.create`.

FR-M12.01-16. Offline, the form shall work from local data: stores, lots and balances, the buyer's balance, the last rates and, for holders of `core.ledger.ledger.view`, the last pulled average cost, marked "আনুমানিক" (MSG-M12.01-14). The cost posted is the server's, computed in processing order (FR-M13.07-01, -14).

FR-M12.01-17. When the buyer's balance on 1100 is a credit (an advance from an earlier collection), the form shall show how much of it this sale uses (MSG-M12.01-15). No line is needed: the debit to 1100 for the due reduces the credit balance.

FR-M12.01-18. A sale shall have 1 to `sales.max_item_lines` (100) item lines; more are refused with `core.validation.max`.

FR-M12.01-19. The server shall apply the look-alike rule of M25.03 to sales: same type, party, date and total.

**4. Business rules**

BR-M12.01-01. Posting rule `sale.v1` [PROPOSED-G4]:

| Part of the sale | Debit | Credit | Dimensions |
|---|---|---|---|
| Money received | Each payment account, its payment line amount | — | — |
| দাদন set off (M13.05) | 2110 নেওয়া দাদন, the set-off amount | — | `party_id` = the buyer; `operation_id` = the দাদন (M13.05) |
| Due | 1100 পাওনা, `due_total` | — | `party_id` = the buyer |
| Income | — | 4010 Crop sales for items of type `crop` and `crop_variety`; 4020 Other sales for `input`, `goods` and `service` (BR-M12.01-04); each line's amount less its `discount_share` (M13.12) | `party_id` = the buyer if any; `operation_id` and `asset_id` from the line's lot (FR-M12.01-08) |
| Cost of goods sold | 5010 COGS, the `total_cost` of the line's `sale_out` movement | The stock account of the item type (BR-M13.07-03): 1210, 1200 or 1220 | `operation_id` and `asset_id` from the lot, on both lines |
| Selling cost (charge) | The charge's expense heading | The charge's `paid_from_account_id` | As FR-M12.01-11 |

Σ debit = Σ income + Σ cost + Σ charges = Σ credit, because payments + set-off + due = total = Σ income.

BR-M12.01-02. Worked example (sample; this is the final form of the Part 2b sample of M13.11). On 09/12/2026 রহিম sells to করিম মিয়া 5 মণ (200.000 kg) of ব্রি ধান ৪৯ from lot LT-26-K7Q2-0001 (HV-26-K7Q2-0001, cycle CC-26-K7Q2-0003 on PL-001) in "বাড়ি" at ৳1,200.0000 per মণ: amount round₂(5.000 × 1,200.0000) = ৳6,000.00. He receives ৳4,000.00 in cash; ৳2,000.00 stays due. Before the sale, ব্রি ধান ৪৯ is 1,700.000 kg worth ৳25,908.00 (average ৳15.2400 per kg, after the true-up of BR-M13.07-08) and the lot holds 800.000 kg. Cost of sale = round₂(200.000 × 15.2400) = ৳3,048.00. Voucher SL-26-K7Q2-0042: subtotal ৳6,000.00, total ৳6,000.00, paid ৳4,000.00, due ৳2,000.00.

| Line | Account | Debit | Credit | party_id | operation_id | asset_id |
|---|---|---|---|---|---|---|
| 1 | 1010 নগদ টাকা / Cash | 4,000.00 | | — | — | — |
| 2 | 1100 পাওনা / Receivable | 2,000.00 | | করিম মিয়া | — | — |
| 3 | 4010 ফসল বিক্রি / Crop sales | | 6,000.00 | করিম মিয়া | CC-26-K7Q2-0003 | PL-001 |
| 4 | 5010 বিক্রিত পণ্যের খরচ / COGS | 3,048.00 | | — | CC-26-K7Q2-0003 | PL-001 |
| 5 | 1210 ফসল মজুদ / Produce stock | | 3,048.00 | — | CC-26-K7Q2-0003 | PL-001 |
| | **Total** | **9,048.00** | **9,048.00** | | | |

Stock: one `sale_out` movement −200.000 kg at 15.2400, −3,048.00, lot LT-26-K7Q2-0001, store "বাড়ি". After: ব্রি ধান ৪৯ 1,500.000 kg worth ৳22,860.00 (average 15.2400); the lot holds 600.000 kg. করিম মিয়া owes ৳2,000.00 (assuming he owed nothing before). The margin is ৳6,000.00 − ৳3,048.00 = ৳2,952.00, and the cycle's profit rises by that amount.

BR-M12.01-03. Amounts and discount [PROPOSED]:

| Step | Rule | Example |
|---|---|---|
| Base quantity | round₃(qty × factor) | 5 মণ × 40 = 200.000 kg |
| Line amount | round₂(qty × rate) | 5.000 × 1,200.0000 = ৳6,000.00 |
| Discount share | The header discount is spread over the item lines by the discount rule of M13.12 (in proportion to line amount) | Lines ৳6,000.00 (paddy) and ৳1,500.00 (ইউরিয়া left over), discount ৳100.00 → ৳80.00 and ৳20.00 |
| Income per line | Line amount − its `discount_share` | Cr 4010 ৳5,920.00 and Cr 4020 ৳1,480.00; total ৳7,400.00 |
| Due | total − paid_total | ৳7,400.00 − ৳7,400.00 = ৳0.00 if paid in full |

kg per মণ [ASSUMPTION — OI-114]: where buyers take more than 40 kg for a মণ, the user may set "প্রতি মণে কেজি" on a মণ line; it is stored as the line's `factor`. Example: 5 মণ at 42 kg → `qty_base` 210.000 kg leaves stock and costs round₂(210.000 × 15.2400) = ৳3,200.40, while the amount stays 5 × ৳1,200.0000 = ৳6,000.00 (MSG-M12.01-18).

BR-M12.01-04. Income account by item type [PROPOSED-G4]: `crop` and `crop_variety` → 4010 ফসল বিক্রি; `input`, `goods` and `service` → 4020 অন্যান্য বিক্রি. A by-product such as খড় is an item of type `crop` (Part 3b BR-M08.01-03) and goes to 4010. A deduction the buyer keeps from the price (আড়তদারি, market toll) is entered as discount until OI-111 is decided.

BR-M12.01-05. Dimensions from the lot. The lot fixes the cycle: LT-26-K7Q2-0001 belongs to CC-26-K7Q2-0003, so lines 3 to 5 of BR-M12.01-02 carry it, and BR-M13.11-06 fills PL-001. Opening stock (for example ব্রি ধান ২৮ entered on 01/12/2026, M09.01) has no crop cycle; its income and cost go to the farm, not to a crop. Selling from a completed cycle's lot is normal (FR-M12.01-09); after completion the true-up does not run again, and the sale's income and cost simply add to that cycle's profit (Part 1 §5.6).

BR-M12.01-06. Buyer [PROPOSED]:

| Case | Rule |
|---|---|
| Paid in full, no buyer chosen | Allowed: cash sale ("নগদ ক্রেতা"), no `party_id` |
| Anything due, or a set-off line | Buyer required (FR-M12.01-03) |
| Party without the role `customer` | Role added on save (FR-M12.01-04); e.g. করিম মিয়া is already `landlord` of PL-002 and becomes `customer` too (M10.04) |
| Buyer with an advance (credit balance on 1100) | The due of the sale uses the advance; e.g. advance ৳300.00, sale due ৳2,000.00 → balance after ৳1,700.00 owed |

BR-M12.01-07. দাদন set-off (storyline sample; the দাদন rule is owned by M13.05). বশির (`…p30`) gave রহিম ৳10,000.00 of দাদন on 15/09/2026 against 10 মণ of Aman paddy at ৳1,000.00 per মণ. It was entered as DN-26-K7Q2-0001 with the opening voucher OB-26-K7Q2-0031 (M13.05), so on 16/12/2026 the দাদন has ৳10,000.00 left on 2110 (credit). That day রহিম delivers 10 মণ (400.000 kg) of ব্রি ধান ৪৯ from LT-26-K7Q2-0001 (CC-26-K7Q2-0003, PL-001) in "বাড়ি" at ৳1,000.0000 per মণ = ৳10,000.00 and sets the whole amount off against the দাদন. Cost = round₂(400.000 × 15.2400) = ৳6,096.00. Voucher SL-26-K7Q2-0044: total ৳10,000.00, paid ৳10,000.00 (one set-off line on 2110 with `operation_id` = DN-26-K7Q2-0001), due ৳0.00, no money received.

| Account | Debit | Credit | Dimensions |
|---|---|---|---|
| 2110 নেওয়া দাদন | 10,000.00 | | বশির; DN-26-K7Q2-0001 |
| 4010 ফসল বিক্রি | | 10,000.00 | বশির; CC-26-K7Q2-0003, PL-001 |
| 5010 বিক্রিত পণ্যের খরচ | 6,096.00 | | CC-26-K7Q2-0003, PL-001 |
| 1210 ফসল মজুদ | | 6,096.00 | CC-26-K7Q2-0003, PL-001 |
| **Total** | **16,096.00** | **16,096.00** | |

The 2110 line carries the দাদন's `operation_id` (a line-level `operation_id`, M13.05); the income and cost lines carry the lot's cycle (FR-M12.01-08). After: DN-26-K7Q2-0001's balance is ৳10,000.00 − ৳10,000.00 = ৳0.00 and it is `settled` in the same transaction (M13.05); ব্রি ধান ৪৯ falls from 1,380.000 kg (৳21,031.20) to 980.000 kg (৳14,935.20) at 15.2400; LT-26-K7Q2-0001 falls from 600.000 kg to 200.000 kg. Had he delivered 12 মণ (৳12,000.00), an online set-off of ৳12,000.00 would be refused (MSG-M13.12-08): the form caps it at ৳10,000.00 (MSG-M12.01-08), and the other ৳2,000.00 is received in money or left due.

BR-M12.01-08. Selling costs and a by-product at zero cost (sample). On 12/12/2026 রহিম sells মতিন 500.000 kg of খড় from LT-26-K7Q2-0005 (the খড় of HV-26-K7Q2-0003, kept by HV-26-SRV0-0001; CC-26-K7Q2-0003, "বাড়ি", valued at ৳0.00, OI-63) at ৳4.0000 per kg = ৳2,000.00, gives a discount of ৳100.00 and receives ৳1,900.00 in cash; he also pays ৳150.00 in cash for the van to মতিন's house. Voucher SL-26-K7Q2-0043: subtotal ৳2,000.00, discount ৳100.00, total ৳1,900.00, paid ৳1,900.00, due ৳0.00; charge ৳150.00 outside the totals.

| Account | Debit | Credit | Dimensions |
|---|---|---|---|
| 1010 নগদ টাকা (received) | 1,900.00 | | — |
| 4010 ফসল বিক্রি | | 1,900.00 | মতিন; CC-26-K7Q2-0003, PL-001 |
| 5200 পরিবহন (charge) | 150.00 | | CC-26-K7Q2-0003, PL-001 (FR-M12.01-11) |
| 1010 নগদ টাকা (charge paid) | | 150.00 | — |
| **Total** | **2,050.00** | **2,050.00** | |

The cost of sale is round₂(500.000 × 0.0000) = ৳0.00, so lines 5010 and 1210 are dropped (FR-M13.11-05); the `sale_out` movement −500.000 kg at 0.0000 is still written, and LT-26-K7Q2-0005 falls from 1,500.000 kg to 1,000.000 kg. মতিন's earlier due of ৳500.00 from IN-26-K7Q2-0001 (M07.04) is not touched.

BR-M12.01-09. Lots and shortage [PROPOSED]. One line takes from one lot (M09.03). Example (what-if, not part of the storyline balances): on 09/12/2026, before SL-26-K7Q2-0042, a buyer wants 25 মণ (1,000.000 kg) of ব্রি ধান ৪৯ from "বাড়ি", where LT-26-K7Q2-0001 holds 800.000 kg; the app makes line 1 = 20 মণ from LT-26-K7Q2-0001 and line 2 = 5 মণ from the next lot of the default pick in "বাড়ি" (LT-26-K7Q2-0004), at the same rate. Offline, two phones each sell 400.000 kg from LT-26-K7Q2-0001 when it holds 600.000 kg: both are posted; the second movement takes the lot in "বাড়ি" to −200.000 kg, is marked `shortage`, the voucher is flagged and the owner sees MSG-M09.02-05; the next in-movement revalues the shortage (BR-M13.07-09).

BR-M12.01-10. Reversal and correction (what-if samples, not part of the storyline balances; lock date 30/11/2026):

| Case | Result | Debit total | Credit total |
|---|---|---|---|
| SL-26-K7Q2-0042 reversed on 10/12/2026, reason "ভুল ক্রেতার নামে লেখা হয়েছিল" | Reversal entry dated 09/12/2026 (after the lock date, BR-POST-04): Dr 4010 ৳6,000.00, Dr 1210 ৳3,048.00 / Cr 1010 ৳4,000.00, Cr 1100 ৳2,000.00 (করিম মিয়া), Cr 5010 ৳3,048.00; movement +200.000 kg at 15.2400 back into LT-26-K7Q2-0001 (600.000 → 800.000 kg) | ৳9,048.00 | ৳9,048.00 |
| Instead, সেলিম on the web uses "ঠিক করুন" on 10/12/2026 because the rate was ৳1,250.0000 per মণ | In one transaction: the reversal above, then SL-26-SRV0-0001 dated 09/12/2026 with `ref_voucher_id` = SL-26-K7Q2-0042: amount ৳6,250.00, paid ৳4,000.00, due ৳2,250.00, cost 200.000 × 15.2400 = ৳3,048.00 (the net stock change is zero, so no stock check fails). New entry: Dr 1010 ৳4,000.00, Dr 1100 ৳2,250.00, Dr 5010 ৳3,048.00 / Cr 4010 ৳6,250.00, Cr 1210 ৳3,048.00 | ৳9,298.00 | ৳9,298.00 |
| An offline sale dated 28/11/2026 reaches the server on 09/12/2026 | Accepted; entry dated 01/12/2026 with `posted_late`; the voucher keeps 28/11/2026 (BR-M13.11-04); MSG-M13.11-01 | — | — |
| The same sale made online on 09/12/2026 with date 28/11/2026 | `PERIOD_LOCKED` (BR-POST-07) | — | — |

If করিম মিয়া had paid ৳1,500.00 after the sale (M12.02) and the sale were then reversed, his balance would become an advance of ৳1,500.00; the app warns with MSG-M12.01-10 before the reversal.

BR-M12.01-11. Cost shown offline. The phone estimates the cost of a line as qty_base × the last pulled average and marks it "আনুমানিক" (MSG-M12.01-14); it never posts. Example: a phone that pulled the average ৳15.2400 on 08/12/2026 shows ৳3,048.00 for SL-26-K7Q2-0042; if another sale had been processed first at a different average, the server's figure replaces the estimate at the next pull.

**5. Ledger and stock effect**

| Event | Ledger (rule `sale.v1`) | Stock | Example (totals) |
|---|---|---|---|
| Sale, partly paid | Dr payment accounts and 1100 (buyer), Dr 5010 / Cr 4010 or 4020, Cr stock account | `sale_out` at the average, per line and lot | BR-M12.01-02: ৳9,048.00 = ৳9,048.00 |
| Sale set off against দাদন | Dr 2110 (buyer) instead of cash | As above | BR-M12.01-07: ৳16,096.00 = ৳16,096.00 |
| Sale with discount and a selling cost | Income net of discount; Dr 5200 / Cr 1010 for the charge | As above | BR-M12.01-08: ৳2,050.00 = ৳2,050.00 |
| Reversal | Every line swapped, dated by BR-POST-04 | Opposite movements at the original unit costs | BR-M12.01-10: ৳9,048.00 = ৳9,048.00 |
| "ঠিক করুন" | Reversal + new sale | Reversal + new movements | BR-M12.01-10: ৳9,048.00 and ৳9,298.00 |

Sales made offline with a date on or before the lock date are posted on the day after it with `posted_late` (BR-POST-08).

**6. Status flow** (voucher `posted` → `reversed`, Part 1)

| From | To | Who | Condition | Side effects |
|---|---|---|---|---|
| (new) | `posted` | `core.sales.sale.create` | Valid; online: stock available, date after the lock date | Movements, entry, `party_balances`; buyer role added if missing |
| `posted` | `reversed` | `core.sales.sale.reverse` (owner approval if the setting is on) | Reason; no posted return of this sale | Reversal entry and opposite movements |
| `posted` | `reversed` + new `posted` | `core.sales.sale.reverse` and `.create` | As above | "ঠিক করুন" in one transaction |

**7. Permissions** (§2.3 row "Sales (M12)": Owner and Manager V C X R AI, Data entry V C X AI, Viewer V X)

| Key | Label (BN / EN) | Owner | Manager | Data entry | Viewer |
|---|---|---|---|---|---|
| `core.sales.sale.view` | বিক্রি দেখা / View sales | ✓ | ✓ | ✓ | ✓ |
| `core.sales.sale.create` | বিক্রি লেখা / Record sales | ✓ | ✓ | ✓ | — |
| `core.sales.sale.reverse` | বিক্রি বাতিল / Reverse sales | ✓ | ✓ | — | — |
| `core.sales.sale.export` | বিক্রির তালিকা প্রিন্ট ও export / Print and export sales | ✓ | ✓ | ✓ | ✓ |

`core.sales.sale.create` and `.reverse` are existing keys, already used in Parts 1, 2a and 2b. Cost and margin on the form need `core.ledger.ledger.view` in addition (FR-M12.01-12); the দাদন set-off needs `core.ledger.loan.create` (M13.05) in addition (FR-M12.01-10).

**8. Messages**

| ID | Key | Bangla | English |
|---|---|---|---|
| MSG-M12.01-01 | `core.sales.sale.saved` | বিক্রি লেখা হলো ({number}): মোট {total}, পেলাম {paid}, বাকি {due} | Sale recorded ({number}): total {total}, received {paid}, due {due} |
| MSG-M12.01-02 | `core.sales.sale.buyer_needed` | টাকা বাকি থাকলে বা দাদন থেকে কাটলে ক্রেতার নাম দিতে হবে | A buyer is needed when money is left due or set off against দাদন |
| MSG-M12.01-03 | `core.sales.sale.paid_over_total` | পাওয়া টাকা ({paid}) মোট দামের ({total}) চেয়ে বেশি হতে পারে না। বাড়তি টাকা "টাকা পেলাম"-এ আলাদা লিখুন। | Money received ({paid}) cannot be more than the total ({total}). Record extra money separately with "Money received". |
| MSG-M12.01-04 | `core.sales.sale.stock_short` | "{store}"-এ {item} আছে {balance}, বিক্রি লিখেছেন {qty}। পরিমাণ কমান বা অন্য গুদাম বা লট বেছে নিন। | "{store}" holds {balance} of {item}; you entered {qty}. Lower the quantity or choose another store or lot. |
| MSG-M12.01-05 | `core.sales.sale.below_cost` | এই দামে প্রতি {unit}-এ {loss} লোকসান হবে (খরচ {cost})। দাম ঠিক আছে তো? | At this price you lose {loss} per {unit} (cost {cost}). Is the price right? |
| MSG-M12.01-06 | `core.sales.sale.lot_split` | লট {lot}-এ আছে {available}; বাকি {rest} পরের লট {next} থেকে নেওয়া হলো | Lot {lot} holds {available}; the remaining {rest} was taken from the next lot {next} |
| MSG-M12.01-07 | `core.sales.sale.dadan_available` | {name}-এর দেওয়া দাদন বাকি আছে {balance}। এই বিক্রির কত টাকা দাদনে কাটবেন? | {name} has {balance} of দাদন outstanding. How much of this sale goes against it? |
| MSG-M12.01-08 | `core.sales.sale.set_off_over_balance` | দাদনে কাটা যাবে সর্বোচ্চ {balance} | At most {balance} can be set off against the দাদন |
| MSG-M12.01-09 | `core.sales.sale.reverse_confirm` | {number} বিক্রি বাতিল করবেন? মাল মজুদে ফিরবে, আর টাকা ও বাকির হিসাব আগের মতো হবে। কারণ লিখুন। | Reverse sale {number}? The goods return to stock and money and dues go back as before. Give a reason. |
| MSG-M12.01-10 | `core.sales.sale.reverse_leaves_advance` | এর মধ্যে {name} টাকা দিয়েছেন; বিক্রিটি বাতিল করলে তার হিসাবে {advance} অগ্রিম দেখাবে | {name} has paid since; reversing this sale leaves {advance} as an advance on their account |
| MSG-M12.01-11 | `core.sales.sale.has_returns` | এই বিক্রির ফেরত আছে ({returns})। আগে ফেরতগুলো বাতিল করুন, তারপর বিক্রি বাতিল করুন। | This sale has returns ({returns}). Reverse the returns first, then the sale. |
| MSG-M12.01-12 | `core.sales.sale.cycle_from_lot` | ফসলের চক্র: {cycle} (লট {lot} থেকে) | Crop cycle: {cycle} (from lot {lot}) |
| MSG-M12.01-13 | `core.sales.sale.cash_buyer` | নগদ ক্রেতা | Cash buyer |
| MSG-M12.01-14 | `core.sales.sale.cost_estimated` | খরচ আনুমানিক; পাঠানোর পর ঠিক হিসাব আসবে | Cost is an estimate; the exact figure comes after sending |
| MSG-M12.01-15 | `core.sales.sale.advance_used` | {name}-এর অগ্রিম {advance} থেকে {used} এই বিক্রিতে কাটা যাবে | {used} of {name}'s advance of {advance} will be used for this sale |
| MSG-M12.01-16 | `core.sales.sale.charge_not_on_memo` | এই খরচ আপনার নিজের; ক্রেতার মেমোতে দেখানো হবে না | This cost is your own; it is not shown on the buyer's memo |
| MSG-M12.01-17 | `core.sales.sale.corrected` | {old} বাতিল করে নতুন বিক্রি {new} লেখা হলো | {old} was reversed and sale {new} was recorded |
| MSG-M12.01-18 | `core.sales.sale.kg_per_maund` | প্রতি মণে {kg} কেজি ধরা হয়েছে; মজুদ থেকে যাবে {total_kg} | {kg} kg per মণ used; {total_kg} leaves stock |

Also used: MSG-M07.01-04 (role added), MSG-M09.02-05 (shortage), MSG-M13.11-01 (posted late), MSG-M25.03-01 and -02 (look-alike), `core.validation.required`, `core.validation.max`.

**9. Edge cases**

| Category | Case | Expected behaviour |
|---|---|---|
| Empty data | Save with no item line, or a line with quantity 0 | `core.validation.required` on the lines; nothing saved |
| Empty data | Item with no stock in any store, online | The picker shows "মজুদ নেই"; save returns `INSUFFICIENT_STOCK` with MSG-M12.01-04 |
| Duplicates | A double tap on "সংরক্ষণ" | One op ID; the replay returns the stored sale and no second voucher (M25.03) |
| Duplicates | Owner and data entry, both offline, record the same 5 মণ to করিম মিয়া on 09/12/2026 for ৳6,000.00 | Both posted; the second flagged `possible_duplicate` (FR-M12.01-19); "এটি বাতিল করুন" reverses it with a reason |
| Deleting a referenced record | An offline sale arrives after the buyer was archived, or after the lot was depleted by another sale | Accepted (the sale happened); the buyer shows on the archived list with the due; the depleted lot goes below zero and is flagged `shortage` (BR-M12.01-09) |
| Deleting a referenced record | Someone tries to delete an item or party that has sales | Not possible: items and parties with vouchers can only be archived (M09.01, M10.01) |
| Cancellation | The user leaves the form with lines typed | The app asks before discarding; nothing is saved |
| Cancellation | A posted sale is reversed | BR-M12.01-10; goods back at the original cost; a sale with returns is refused with MSG-M12.01-11 |
| Concurrency | The owner on the web and the manager on a phone, both online, sell the last 600.000 kg of LT-26-K7Q2-0001 at the same moment | The lot's `stock_balances` row is locked; the first is posted; the second gets `INSUFFICIENT_STOCK` with the new balance 0.000 |
| Concurrency | The manager reverses SL-26-K7Q2-0042 while the owner saves a return of it | One wins under the lock on the sale row; the other gets `INVALID_TRANSITION` (MSG-M12.01-11 or MSG-M12.03-03) |
| 7 days offline | 20 sales recorded on one phone in a week, two of them dated before the lock date | All applied in order of creation; costs computed in server processing order; the two old ones posted late; estimates on the phone replaced at the next pull |
| Module disabled | `core.sales` is switched off while the form is open | Online save returns `MODULE_DISABLED`; offline ops are held and sent after it is switched on (BR-M25.01-06) |
| Permission removed | Data entry loses `core.sales.sale.create` while offline with 3 unsent sales | The ops are rejected with `FORBIDDEN` and listed under Not sent on PG-A66; the owner may enter them again |
| Closed period | Lock date 30/11/2026; a sale dated 28/11/2026 | Online `PERIOD_LOCKED`; from an offline phone posted on 01/12/2026 with `posted_late` (BR-M12.01-10) |
| Mixed digits | Quantity "৫", rate "১,২০০", paid "৪০০০" | 5.000 মণ, 1200.0000 and 4000.00 (BR-TXT-03) |
| Very large values | 25,000 মণ at ৳1,200.0000 | ৳3,00,00,000.00 posts within the money type; a line amount above ৳999,999,999,999.99 is refused with `core.validation.max` (BR-M13.11-10) |
| Very large values | 101 item lines | Refused with `core.validation.max` (FR-M12.01-18); 100 lines post as at most about 300 summed ledger lines, under the 500-line limit of M13.11 |

**10. API**

```
POST /businesses/{b}/vouchers                                          core.sales.sale.create
→ { "id": "0193f2…v42", "voucher_type": "sale", "number": "SL-26-K7Q2-0042", "voucher_date": "2026-12-09",
    "party_id": "…p12", "discount_total": "0.00", "notes": null,
    "lines": [ { "line_kind": "item", "item_id": "…i49", "lot_id": "…l01", "stock_location_id": "…s01",
                 "qty": "5.000", "unit_id": "…maund", "rate": "1200.0000" },
               { "line_kind": "payment", "account_id": "…a1010", "amount": "4000.00" } ] }
← 201 { "id": "0193f2…v42", "number": "SL-26-K7Q2-0042", "status": "posted",
        "subtotal": "6000.00", "discount_total": "0.00", "total": "6000.00", "paid_total": "4000.00", "due_total": "2000.00",
        "lines": [ { "line_no": 1, "qty_base": "200.000", "amount": "6000.00", "operation_id": "…c03", "asset_id": "…a01",
                     "cost_of_sale": "3048.00" } ],
        "party_balance_after": "2000.00", "flags": [], "version": 1 }
        ("cost_of_sale" only for holders of core.ledger.ledger.view)
← 422 VALIDATION_FAILED { "fields": { "lines.0.amount": [ { "rule": "server_computed" } ] } }
← 409 INSUFFICIENT_STOCK { "items": [ { "item_id": "…i49", "lot_id": "…l01", "stock_location_id": "…s01",
                                         "balance": "600.000", "requested": "700.000" } ] }
GET  /businesses/{b}/items/{id}/sale-info?party_id=…p12                 core.sales.sale.create
← 200 { "lots": [ { "lot_id": "…l01", "lot_no": "LT-26-K7Q2-0001", "stock_location_id": "…s01", "balance": "800.000",
                    "operation_id": "…c03", "default": true } ],
        "last_rate_to_party": "1150.0000", "last_rate": "1200.0000", "rate_unit_id": "…maund",
        "avg_unit_cost": "15.2400", "party": { "receivable": "0.00", "dadan_given_to_us": "0.00" } }
        ("avg_unit_cost" only with core.ledger.ledger.view)
GET  /businesses/{b}/vouchers?filter[voucher_type]=sale&filter[party_id]=…p12&filter[date_from]=2026-12-01&filter[date_to]=2026-12-31&limit=25&cursor=…   core.sales.sale.view
← 200 { "items": [ { "id": "…v42", "number": "SL-26-K7Q2-0042", "voucher_date": "2026-12-09", "party": "করিম মিয়া",
                     "total": "6000.00", "paid_total": "4000.00", "due_total": "2000.00", "status": "posted" } ],
        "totals": { "total": "6000.00", "paid_total": "4000.00", "due_total": "2000.00" }, "next_cursor": null }
POST /businesses/{b}/vouchers/{id}/reverse                              core.sales.sale.reverse
→ { "reason": "ভুল ক্রেতার নামে লেখা হয়েছিল" }
← 200 { "id": "…v42", "status": "reversed", "reversal_entry_date": "2026-12-09" }
POST /businesses/{b}/vouchers/{id}/correct                              core.sales.sale.reverse + core.sales.sale.create (M13.12)
→ { "reason": "দর ১,২৫০ টাকা ছিল", "voucher": { "id": "0193f5…v77", "number": "SL-26-SRV0-0001", "…": "same body as POST" } }
← 201 { "reversed_id": "…v42", "created": { "id": "0193f5…v77", "number": "SL-26-SRV0-0001", "ref_voucher_id": "…v42",
                                            "total": "6250.00", "due_total": "2250.00" } }
Errors: VALIDATION_FAILED, UNKNOWN_FIELD (meta key not in field_definitions), INSUFFICIENT_STOCK, PERIOD_LOCKED,
        INVALID_TRANSITION (already reversed, has returns), ID_CONFLICT, FORBIDDEN, MODULE_DISABLED, NOT_FOUND
```

Sync: entity `voucher` type `sale` (actions `create`, `reverse`; "ঠিক করুন" is a reverse op followed by a dependent create op, Part 3b convention); numbers are made on the phone as `SL-26-K7Q2-0042` (§3.0.10). Movements, balances, lots and `party_balance` come back in the pull.

**11. Audit events:** `core.sales.sale.created` (number, total, paid, due, origin), `core.sales.sale.reversed` (reason), `core.sales.sale.corrected` (old and new numbers), `core.sales.sale.below_cost_confirmed` (line, rate, cost). Postings are audited by the Ledger (M13.11) and movements by Inventory (M09.02).

**12. AI:** Hook only. The AI entry beta (M36.02, Part 5) may turn "করিম মিয়ার কাছে ৫ মণ ধান বেচলাম ১২০০ করে, ৪ হাজার পেলাম" into a draft sale on PG-A58 with `origin = 'ai'` and `ai_request_id`; the user confirms it, and the same validation, stock check and posting apply (FR-M13.11-18).

**13. Acceptance criteria**

AC-M12.01-01. Given ব্রি ধান ৪৯ 1,700.000 kg worth ৳25,908.00 and LT-26-K7Q2-0001 holding 800.000 kg in "বাড়ি", when রহিম saves SL-26-K7Q2-0042 (5 মণ at ৳1,200.0000, ৳4,000.00 cash, buyer করিম মিয়া) on 09/12/2026, then one entry posts Dr 1010 ৳4,000.00, Dr 1100 ৳2,000.00, Dr 5010 ৳3,048.00 / Cr 4010 ৳6,000.00, Cr 1210 ৳3,048.00 with totals ৳9,048.00, lines 4010, 5010 and 1210 carry CC-26-K7Q2-0003 and PL-001, the item is 1,500.000 kg worth ৳22,860.00 and the lot holds 600.000 kg.

AC-M12.01-02 (negative). Given a sale of ৳6,000.00 with ৳4,000.00 received and no buyer, when it is saved, then MSG-M12.01-02 is returned with `VALIDATION_FAILED` and nothing is saved.

AC-M12.01-03 (negative). Given a request whose item line carries `"amount": "6000.00"`, when it is sent, then `VALIDATION_FAILED` with rule `server_computed` is returned and nothing is saved.

AC-M12.01-04 (negative). Given LT-26-K7Q2-0001 holds 600.000 kg in "বাড়ি", when a manager online saves a line of 700.000 kg from it, then `INSUFFICIENT_STOCK` with balance 600.000 is returned and nothing is saved.

AC-M12.01-05 (offline). Given LT-26-K7Q2-0001 holds 600.000 kg and two phones offline each sell 400.000 kg from it, when both sync, then both are posted, the second movement has `shortage = true`, the lot's balance in "বাড়ি" is −200.000 kg, and the owner receives MSG-M09.02-05.

AC-M12.01-06. Given DN-26-K7Q2-0001 of বশির has ৳10,000.00 left and LT-26-K7Q2-0001 holds 600.000 kg, when SL-26-K7Q2-0044 (10 মণ ব্রি ধান ৪৯ from LT-26-K7Q2-0001 at ৳1,000.0000 per মণ, all set off) is saved on 16/12/2026, then the entry posts Dr 2110 ৳10,000.00 (বশির, DN-26-K7Q2-0001), Dr 5010 ৳6,096.00 / Cr 4010 ৳10,000.00, Cr 1210 ৳6,096.00 with totals ৳16,096.00, the 4010, 5010 and 1210 lines carry CC-26-K7Q2-0003 and PL-001, DN-26-K7Q2-0001's balance becomes ৳0.00, and the lot holds 200.000 kg.

AC-M12.01-07 (negative). Given DN-26-K7Q2-0001 has ৳10,000.00 left, when a sale of 12 মণ (৳12,000.00) to বশির with a set-off line of ৳12,000.00 is saved online, then `VALIDATION_FAILED` with rule `set_off_above_balance` and MSG-M13.12-08 is returned and nothing is saved; and when a Data entry member sends a sale with a set-off line on 2110, then `FORBIDDEN` is returned.

AC-M12.01-08. Given SL-26-K7Q2-0043 (500.000 kg খড় at ৳4.0000, discount ৳100.00, ৳1,900.00 cash, van ৳150.00 from cash), when it is saved, then the entry has exactly four lines, Dr 1010 ৳1,900.00, Dr 5200 ৳150.00 / Cr 4010 ৳1,900.00, Cr 1010 ৳150.00, totals ৳2,050.00, and no 5010 or 1210 line exists.

AC-M12.01-09. Given SL-26-K7Q2-0042 is posted and the lock date is 30/11/2026, when the owner reverses it on 10/12/2026 with a reason, then the reversal entry is dated 09/12/2026 with totals ৳9,048.00 and LT-26-K7Q2-0001 holds 800.000 kg again at 15.2400.

AC-M12.01-10 (concurrency). Given LT-26-K7Q2-0001 holds 600.000 kg, when the owner and the manager online each save a sale of 600.000 kg from it at the same moment, then exactly one is posted and the other receives `INSUFFICIENT_STOCK` with balance 0.000.

AC-M12.01-11 (negative). Given SL-26-K7Q2-0042 has a posted sales return, when the owner tries to reverse the sale, then `INVALID_TRANSITION` with MSG-M12.01-11 is returned.

AC-M12.01-12. Given a Data entry member without `core.ledger.ledger.view`, when they open PG-A39 for ব্রি ধান ৪৯, then no cost, margin or below-cost warning is shown and `sale-info` returns no `avg_unit_cost`.

---

### M12.02 · Collection

**M12.02 · Collection: money received from a buyer · MS3 · Core · M12 (`core.sales`) · depends on M12.01, M13.12, M13.11, M13.02, M10.02, M13.04, M25.03, M25.05 · tables `vouchers`, `voucher_lines`, `ledger_entries`, `ledger_lines`, `party_balances` · voucher type `collection` (CL)**

**1. Description and user story**

A collection ("টাকা পেলাম") records money a buyer pays later against what they owe. It reduces the buyer's balance on 1100 পাওনা, whatever created it: a credit sale (M12.01), machine hire income (M07.04) or other income on credit (M13.03). A collection is not matched to a particular sale in R1; the dues list ages each buyer's balance first-in first-out (M13.04). Money received beyond what is owed stays with the buyer as an advance ("অগ্রিম") and is used by the next sale.

As a farmer, I want to write down that করিম মিয়া paid ৳1,500.00 by bKash for the paddy so that I know he still owes ৳500.00. Example (sample): CL-26-K7Q2-0015 on 14/12/2026 (BR-M12.02-02).

As a manager, I want the list of buyers who owe money with the amount so that I can collect at the হাট.

**2. Input fields** (PG-A40, PG-W13 tab "টাকা পেলাম")

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `party_id` | কার কাছ থেকে / From whom | picker | Y | An active party of the business (through sync an archived one is accepted); buyers who owe come first, with the amount | The party whose page it was opened from | — | `vouchers.party_id` | Y |
| `voucher_date` | তারিখ / Date | date | Y | Not in the future (BR-DATE-01); online, after the lock date | Today | — | `vouchers.voucher_date` | Y |
| `payments[].account_id` | কীভাবে পেলেন / Received in | select | Y | An active payment account (`is_payment_account`) | 1010 Cash | One line per account | `voucher_lines.account_id` (kind `payment`) | Y |
| `payments[].amount` | কত টাকা / Amount | money | Y | > 0.00; ≤ ৳999,999,999,999.99 | With one line: the amount owed ("পুরো বাকি") | — | `voucher_lines.amount`; Σ = `vouchers.total` = `paid_total` | Y |
| `notes` | নোট / Note | string | N | ≤ 500 characters | — | — | `vouchers.notes` | Y |
| `reason` | বাতিলের কারণ / Reason to reverse | string | Y on reverse | 10–250 characters | — | — | `vouchers.reversal_reason` | Y |

**3. Workflow and functional requirements**

1. The user opens "টাকা পেলাম" from quick entry (route `/vouchers/new/collection`), from a buyer's ledger (PG-A38, M10.02) or from the dues list (PG-A53, M13.04).
2. The form shows what the buyer owes (`party_balance` on 1100 plus the user's unsent entries, "আনুমানিক" while some are unsent, MSG-M12.02-05) and fills it as the amount.
3. The user changes the amount if needed, picks the account and may split it ("আরেকভাবে পেলাম": cash and bKash).
4. If the amount is more than owed, or the buyer owes nothing, the app asks first (MSG-M12.02-02, MSG-M12.02-03).
5. Save; the receipt can be shared (M12.04). Offline, the voucher is written with the outbox op; the server posts it.

FR-M12.02-01. A collection shall be saved as one voucher of type `collection` through the voucher engine of M13.12, with a required `party_id`, one or more `payment` lines and no item, account or charge lines. Its `total` and `paid_total` equal Σ payment lines and its `due_total` is 0.00 (the payment-only rule of M13.12, as for `wage_payment` in M07.02).

FR-M12.02-02. The collection shall be posted by rule `collection.v1`: Dr each payment account with its amount / Cr 1100 পাওনা with the buyer's `party_id` for the total (BR-M12.02-01).

FR-M12.02-03. The amount owed shown shall be the buyer's `party_balances` row for 1100 plus the effect of the user's unsent sales, returns and collections for that buyer, marked "আনুমানিক" while any is unsent.

FR-M12.02-04. A collection above the amount owed, or from a party who owes nothing, shall be accepted online and through sync after the user confirms MSG-M12.02-02 or MSG-M12.02-03 in the app; the buyer's balance on 1100 then shows as a credit, "অগ্রিম", on PG-A38 and PG-A53, and the next sale uses it (FR-M12.01-17) [PROPOSED].

FR-M12.02-05. A collection shall reduce the buyer's balance on 1100 whatever created it (sales, `income` vouchers of M13.03 and M07.04); it is not matched to a voucher. Ageing of dues is M13.04.

FR-M12.02-06. Reversing a collection shall need `core.sales.collection.reverse` and a reason and be dated by BR-POST-04. A change of amount, buyer, account or date is made with "ঠিক করুন" (reverse and new, M13.12).

FR-M12.02-07. The server shall apply the look-alike rule of M25.03 to collections: same type, party, date and total.

FR-M12.02-08. A part of a due that the farm forgives ("ছাড়") is not a collection; until OI-112 is decided, the collection form offers no ছাড় and a remaining small due stays on the buyer (MSG-M12.02-07).

FR-M12.02-09. When the owner switches off `core.sales` while buyers owe money on 1100, M31.03 shall show MSG-M12.02-09 with the total owed before confirming.

FR-M12.02-10. The web tab "টাকা পেলাম" (PG-W13) shall list the buyers who owe money, largest first, with "টাকা পেলাম" on each row, under the same rules.

**4. Business rules**

BR-M12.02-01. Posting rule `collection.v1` [PROPOSED-G4]:

| Voucher | Rule key | Debit | Credit | Dimensions |
|---|---|---|---|---|
| `collection` | `collection.v1` | Each payment account, its line amount | 1100 পাওনা, the total | 1100 line `party_id` = the buyer |

BR-M12.02-02. Worked example (sample). After SL-26-K7Q2-0042 করিম মিয়া owes ৳2,000.00. On 14/12/2026 he pays ৳1,500.00 by bKash. Voucher CL-26-K7Q2-0015: total ৳1,500.00, paid ৳1,500.00. Entry: Dr 1030 বিকাশ ৳1,500.00 / Cr 1100 পাওনা ৳1,500.00 (party করিম মিয়া); debit total ৳1,500.00 = credit total ৳1,500.00. He owes ৳2,000.00 − ৳1,500.00 = ৳500.00 after (MSG-M12.02-01).

BR-M12.02-03. Dues from income (storyline sample). On 15/12/2026 মতিন owes ৳900.00: ৳500.00 from the hire of MC-001 (IN-26-K7Q2-0001 of 05/12/2026, M07.04) and ৳400.00 for the grass of PL-004 (IN-26-K7Q2-0003 of 14/12/2026, M13.03). He pays ৳500.00 in cash for the hire: CL-26-K7Q2-0016, Dr 1010 ৳500.00 / Cr 1100 ৳500.00 (party মতিন); totals ৳500.00 each. The hire is paid; ৳400.00 of IN-26-K7Q2-0003 is still due, so মতিন owes ৳400.00. The sale of খড় to him on 12/12/2026 (SL-26-K7Q2-0043) was paid in full and is not involved.

BR-M12.02-04. More than owed (what-if, not part of the storyline balances) [PROPOSED]. Had মতিন paid ৳1,000.00 on 15/12/2026 while owing ৳900.00 (BR-M12.02-03), the app would show MSG-M12.02-02 ("বাড়তি ৳১০০.০০"); after confirming, the entry is Dr 1010 ৳1,000.00 / Cr 1100 ৳1,000.00 (totals ৳1,000.00 each), his balance is a credit of ৳100.00 shown as "অগ্রিম ৳১০০.০০" (MSG-M12.02-08), and his next sale or hire on credit uses it first.

BR-M12.02-05. Split collection (what-if, not part of the storyline balances). A buyer owing ৳1,000.00 pays ৳600.00 in cash and ৳400.00 by bKash: one voucher with two payment lines; entry Dr 1010 ৳600.00, Dr 1030 ৳400.00 / Cr 1100 ৳1,000.00; totals ৳1,000.00 each.

BR-M12.02-06. Reversal (what-if, not part of the storyline balances; lock date 30/11/2026). CL-26-K7Q2-0015 is reversed on 16/12/2026 because the bKash payment had failed: the reversal is dated 14/12/2026 (BR-POST-04): Dr 1100 ৳1,500.00 (করিম মিয়া) / Cr 1030 ৳1,500.00; totals ৳1,500.00 each; করিম মিয়া owes ৳2,000.00 again.

BR-M12.02-07. The receipt (M12.04) shows the amount, how it was paid and the buyer's balance after, under the rule for the total-due line of M12.04.

**5. Ledger and stock effect**

| Event | Debit | Credit | Example (totals) |
|---|---|---|---|
| Collection | Payment accounts | 1100 (buyer) | BR-M12.02-02: ৳1,500.00 = ৳1,500.00 |
| Collection above the due | Payment accounts | 1100 (buyer), leaving a credit balance | BR-M12.02-04: ৳600.00 = ৳600.00 |
| Reversal | 1100 (buyer) | Payment accounts | BR-M12.02-06: ৳1,500.00 = ৳1,500.00 |

No stock effect. Collections made offline with a date on or before the lock date are posted on the day after it with `posted_late` (BR-POST-08).

**6. Status flow** (voucher `posted` → `reversed`)

| From | To | Who | Condition | Side effects |
|---|---|---|---|---|
| (new) | `posted` | `core.sales.collection.create` | Valid; online: date after the lock date | Entry; `party_balances` on 1100 |
| `posted` | `reversed` | `core.sales.collection.reverse` (owner approval if `reversal_needs_owner_approval` is on) | Reason | Reversal entry |

**7. Permissions** (§2.3 row "Sales (M12)")

| Key | Label (BN / EN) | Owner | Manager | Data entry | Viewer |
|---|---|---|---|---|---|
| `core.sales.collection.view` | টাকা পাওয়ার হিসাব দেখা / View collections | ✓ | ✓ | ✓ | ✓ |
| `core.sales.collection.create` | টাকা পাওয়া লেখা / Record collections | ✓ | ✓ | ✓ | — |
| `core.sales.collection.reverse` | টাকা পাওয়া বাতিল / Reverse collections | ✓ | ✓ | — | — |
| `core.sales.collection.export` | টাকা পাওয়ার তালিকা প্রিন্ট ও export / Print and export collections | ✓ | ✓ | ✓ | ✓ |

`core.sales.collection.create` is the key already used in Parts 1 and 2a (quick entry "টাকা পেলাম").

**8. Messages**

| ID | Key | Bangla | English |
|---|---|---|---|
| MSG-M12.02-01 | `core.sales.collection.saved` | {name}-এর কাছ থেকে {amount} পাওয়া গেল ({number}); বাকি রইল {due} | {amount} received from {name} ({number}); {due} still due |
| MSG-M12.02-02 | `core.sales.collection.more_than_due` | {name}-এর বাকি {due}, আপনি লিখেছেন {amount}। বাড়তি {extra} তার অগ্রিম হিসেবে থাকবে। ঠিক আছে? | {name} owes {due}; you entered {amount}. The extra {extra} stays as their advance. OK? |
| MSG-M12.02-03 | `core.sales.collection.nothing_due` | {name}-এর কাছে এখন কোনো বাকি নেই। পুরো {amount} অগ্রিম হিসেবে থাকবে। ঠিক আছে? | {name} owes nothing now. The whole {amount} stays as an advance. OK? |
| MSG-M12.02-04 | `core.sales.collection.reverse_confirm` | {number}-এর {amount} বাতিল করবেন? {name}-এর বাকি আবার {amount} বাড়বে। কারণ লিখুন। | Reverse {amount} of {number}? {name}'s due will rise by {amount} again. Give a reason. |
| MSG-M12.02-05 | `core.sales.collection.due_estimated` | আনুমানিক বাকি: {name}-এর {count}টি এন্ট্রি এখনো পাঠানো হয়নি | Estimated due: {count} of {name}'s entries are not sent yet |
| MSG-M12.02-06 | `core.sales.collection.none_due` | এখন কোনো ক্রেতার কাছে টাকা বাকি নেই | No buyer owes money now |
| MSG-M12.02-07 | `core.sales.collection.small_due_left` | {name}-এর {due} বাকি থাকল। ছাড় দেওয়ার ব্যবস্থা এখনো নেই। | {due} is still due from {name}. Forgiving a due is not available yet. |
| MSG-M12.02-08 | `core.sales.collection.advance_held` | {name}-এর {amount} অগ্রিম জমা আছে | {name} has {amount} paid in advance |
| MSG-M12.02-09 | `core.sales.collection.module_off_warning` | ক্রেতাদের কাছে এখনো মোট {amount} বাকি। বিক্রি বন্ধ করলে এই টাকা পাওয়ার হিসাব অ্যাপে লেখা যাবে না। তবুও বন্ধ করবেন? | Buyers still owe {amount} in all. If you switch off Sales, money received from them cannot be recorded in the app. Switch off anyway? |

Also used: MSG-M25.03-01 and -02 (look-alike), MSG-M13.11-01 (posted late), `core.validation.required`, `core.validation.max`.

**9. Edge cases**

| Category | Case | Expected behaviour |
|---|---|---|
| Empty data | No buyer owes money | PG-A40's list shows MSG-M12.02-06; the user may still pick any party (MSG-M12.02-03) |
| Empty data | Amount 0 or empty | `core.validation.required`; nothing saved |
| Duplicates | The owner and the manager, both offline, record করিম মিয়া's ৳1,500.00 of 14/12/2026 | Both posted; the second flagged `possible_duplicate` (FR-M12.02-07); করিম মিয়া shows an advance of ৳1,000.00 until one is reversed |
| Deleting a referenced record | A collection arrives through sync after the buyer was archived | Accepted; the buyer appears on the archived list with the balance |
| Deleting a referenced record | The payment account was archived after an offline collection was made | Posted and flagged `account_archived` (BR-M13.11-11) |
| Cancellation | A collection entered for the wrong buyer | "ঠিক করুন" reverses it and records it for the right buyer in one transaction |
| Concurrency | The manager reverses CL-26-K7Q2-0015 on the web while the owner reverses it on a phone | The first is applied; the second gets `INVALID_TRANSITION` (MSG-M13.11-02) |
| 7 days offline | A phone records 15 collections in a week; one buyer's collection was made before the sale it pays | All posted in order of creation; the buyer shows an advance until the sale arrives, then the right balance |
| Module disabled | `core.sales` switched off with ৳500.00 owed by করিম মিয়া | MSG-M12.02-09 before switching off; afterwards PG-A40 is hidden and the due stays visible on PG-A53 |
| Permission removed | Data entry loses `core.sales.collection.create` while offline with 2 unsent collections | Rejected with `FORBIDDEN` on push; listed under Not sent (PG-A66) |
| Closed period | Lock date 30/11/2026; a collection dated 29/11/2026 | Online `PERIOD_LOCKED`; from an offline phone posted on 01/12/2026 with `posted_late` (MSG-M13.11-01) |
| Mixed digits | Amount "১৫০০" or "1,৫০০" | 1500.00 (BR-TXT-03) |
| Very large values | ৳99,99,99,999.99 received from a trader | Posts within the money type; a value above ৳999,999,999,999.99 is refused with `core.validation.max` |

**10. API**

```
POST /businesses/{b}/vouchers                                          core.sales.collection.create
→ { "id": "0193f7…v15", "voucher_type": "collection", "number": "CL-26-K7Q2-0015", "voucher_date": "2026-12-14",
    "party_id": "…p12", "lines": [ { "line_kind": "payment", "account_id": "…a1030", "amount": "1500.00" } ],
    "notes": "বিকাশে দিলেন" }
← 201 { "id": "0193f7…v15", "status": "posted", "total": "1500.00", "paid_total": "1500.00", "due_total": "0.00",
        "party_balance_after": "500.00", "flags": [], "version": 1 }
← 422 VALIDATION_FAILED { "fields": { "party_id": [ { "rule": "required" } ] } }
GET  /businesses/{b}/vouchers?filter[voucher_type]=collection&filter[party_id]=…p12&limit=25&cursor=…   core.sales.collection.view
POST /businesses/{b}/vouchers/{id}/reverse                             core.sales.collection.reverse
→ { "reason": "বিকাশের টাকা আসেনি, ভুল এন্ট্রি" }
← 200 { "id": "0193f7…v15", "status": "reversed", "reversal_entry_date": "2026-12-14" }
Errors: VALIDATION_FAILED, PERIOD_LOCKED, INVALID_TRANSITION, ID_CONFLICT, FORBIDDEN, MODULE_DISABLED, NOT_FOUND
```

The amount owed is read from the synced `party_balance` entity on the phone and from the party ledger of M10.02 on the web. Sync: entity `voucher` type `collection` (actions `create`, `reverse`).

**11. Audit events:** `core.sales.collection.created` (number, party, amount, accounts), `core.sales.collection.reversed` (reason), `core.sales.collection.over_due_confirmed` (extra amount). Postings are audited by the Ledger.

**12. AI:** Hook only. The AI entry beta (M36.02, Part 5) may turn "করিম মিয়া বিকাশে দেড় হাজার দিল" into a draft collection; the user confirms it on PG-A58 and the same rules apply.

**13. Acceptance criteria**

AC-M12.02-01. Given করিম মিয়া owes ৳2,000.00, when CL-26-K7Q2-0015 of ৳1,500.00 by bKash is saved on 14/12/2026, then the entry posts Dr 1030 ৳1,500.00 / Cr 1100 ৳1,500.00 with party করিম মিয়া and his balance on 1100 is ৳500.00.

AC-M12.02-02 (negative). Given a collection without a party, when it is saved, then `VALIDATION_FAILED` with `party_id` required is returned and nothing is saved.

AC-M12.02-03. Given মতিন owes ৳900.00 (IN-26-K7Q2-0001 and IN-26-K7Q2-0003), when he pays ৳1,000.00 in cash and the user confirms MSG-M12.02-02, then the entry is Dr 1010 ৳1,000.00 / Cr 1100 ৳1,000.00 and মতিন shows "অগ্রিম ৳১০০.০০".

AC-M12.02-04 (offline). Given two phones offline each record ৳1,500.00 from করিম মিয়া on 14/12/2026, when both sync, then both are posted and the second is flagged `possible_duplicate`.

AC-M12.02-05. Given CL-26-K7Q2-0015 is posted and the lock date is 30/11/2026, when it is reversed on 16/12/2026, then the reversal is dated 14/12/2026 and করিম মিয়া owes ৳2,000.00 again.

AC-M12.02-06 (negative). Given the lock date is 30/11/2026, when a collection dated 29/11/2026 is saved online, then `PERIOD_LOCKED` is returned and nothing is saved.

---

### M12.03 · Sales return

**M12.03 · Sales return · MS3 · Core · M12 (`core.sales`) · depends on M12.01, M13.12, M13.11, M13.07, M09.02, M09.03, M25.05 · tables `vouchers`, `voucher_lines` (column `ref_line_id`, M11.03), `stock_movements`, `stock_balances`, `item_costs`, `lots`, `ledger_entries`, `ledger_lines`, `party_balances` · voucher type `sale_return` (SR)**

**1. Description and user story**

A sales return records goods a buyer brings back from an earlier sale: wet paddy refused at the mill, a wrong variety, a short-weighed bag. The return always names the sale it belongs to, takes back at most what was sold, puts the goods back into a store and the same lot at the cost they left with, and gives the buyer either money back or less to pay. The original sale is never changed; the return is its own voucher, and the crop's income and cost fall by the returned part.

As a farmer, I want to write down that করিম মিয়া returned 1 মণ of the paddy because it was wet, so that his due falls by ৳1,200.00 and the paddy is back in my stock. Example (what-if sample, outside the main storyline): SR-26-K7Q2-0001 on 11/12/2026 against SL-26-K7Q2-0042 (BR-M12.03-02).

As an owner, I want a return to be impossible for more than was sold so that no one can take money out through returns.

**2. Input fields** (PG-A41, PG-W13 "ফেরত")

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `ref_voucher_id` | কোন বিক্রির ফেরত / Original sale | picker (number, buyer, date) | Y | A `posted` sale of the business that is on the phone (offline) or on the server | The sale whose detail it was opened from | — | `vouchers.ref_voucher_id` | Y |
| `voucher_date` | তারিখ / Date | date | Y | Not before the sale's date (`core.validation.not_before_field`), not in the future; online, after the lock date | Today | — | `vouchers.voucher_date` | Y |
| `party_id` | ক্রেতা / Buyer | read-only | — | The sale's party (Part 1: "As original") | From the sale | — | `vouchers.party_id` | Y |
| `lines[].ref_line_id` | (the sale line) | uuid | Y | An item line of the original sale | — | One return line per sale line in one return | `voucher_lines.ref_line_id` (M11.03) | Y |
| `lines[].qty` | ফেরতের পরিমাণ / Quantity returned | quantity | Y for each line returned | > 0 and ≤ the returnable quantity (BR-M12.03-03), in the sale line's unit | 0 (lines left at 0 are not saved) | — | `voucher_lines.qty`, `unit_id`, `factor` (copied from the sale line), `qty_base` | Y |
| `lines[].stock_location_id` | কোন গুদামে ফিরল / Back into store | select | Y for stocked items | An active store | The sale line's store | — | `voucher_lines.stock_location_id` | Y |
| `refunds[].account_id` | টাকা ফেরত দিলাম কোথা থেকে / Refunded from | select | N | An active payment account | 1010 Cash | — | `voucher_lines.account_id` (kind `payment`) | Y |
| `refunds[].amount` | কত টাকা ফেরত / Refund | money | N | > 0.00; Σ ≤ the return total; = the return total when the sale had no buyer (BR-M12.03-05) | 0.00 with a buyer; the return total without one | — | `voucher_lines.amount`; Σ = `vouchers.paid_total` | Y |
| `return_reason` | ফেরতের কারণ / Reason for return | string | Y | 5–200 characters | — | — | `vouchers.meta.return_reason` (descriptive) | Y |
| `reason` | বাতিলের কারণ / Reason to reverse | string | Y on reverse | 10–250 characters | — | — | `vouchers.reversal_reason` | Y |

The lot is not a field: a return line goes back into the lot of its sale line.

**3. Workflow and functional requirements**

1. The user opens a sale (PG-A47) and taps "ফেরত নিন", or opens PG-A41 and finds the sale. The form lists the sale's item lines with sold, already returned and returnable quantities.
2. The user types the quantity returned for each line, the store it goes back to, the reason, and any money given back now. The screen shows the value of the return and what happens to the buyer's due (MSG-M12.03-07).
3. Save. Offline, the voucher and its local movements are written with the outbox op; the server posts in one transaction.

FR-M12.03-01. A return shall be saved as one voucher of type `sale_return` through M13.12, with `ref_voucher_id` = a `posted` sale of the business and `party_id` = that sale's party (or none for a cash sale).

FR-M12.03-02. Each return line shall carry `ref_line_id` = an item line of that sale, and copy its `item_id`, `lot_id`, `unit_id`, `factor` and `rate`; `qty_base` = round₃(qty × factor).

FR-M12.03-03. The server shall lock the original sale row (`FOR UPDATE`) and refuse, online and through sync, a line whose quantity is more than the returnable quantity: the sale line's `qty` − Σ `qty` of its lines in `posted` returns. The error is `VALIDATION_FAILED` with rule `returnable_qty` and MSG-M12.03-02; through sync the op is listed under Not sent (PG-A66) [PROPOSED].

FR-M12.03-04. The amount of a return line shall be round₂(N × q ÷ Q), where N is the sale line's net amount (its amount less its `discount_share`, M13.12), Q the sale line's quantity and q the quantity returned; the return that brings the returned quantity to Q takes N − Σ earlier return amounts of that line, so returns never exceed the sale (BR-M12.03-03). The client never sends amounts (`server_computed`).

FR-M12.03-05. Each return line of a stocked item shall move stock once through `StockService` with movement type `sale_return_in`, into the chosen store and the sale line's lot, at the `unit_cost` of the sale line's `sale_out` movement (the reversal costing of FR-M13.07-11); an in-movement into a negative balance revalues the shortage (BR-M13.07-09). A depleted lot becomes open again (M09.03).

FR-M12.03-06. The return shall be posted by rule `sale_return.v1` (BR-M12.03-01); the 4900 line and the cost lines carry the `operation_id` and `asset_id` of the sale line.

FR-M12.03-07. Refund lines shall use payment accounts and be at most the return total; the rest of the return total is credited to the buyer on 1100. A return of a sale without a party shall be refunded in full, else refused with MSG-M12.03-05.

FR-M12.03-08. A return against a `reversed` sale shall be refused with `INVALID_TRANSITION` and MSG-M12.03-03, online and through sync. While a sale has a `posted` return, the sale cannot be reversed (FR-M12.01-14).

FR-M12.03-09. Reversing a return shall need `core.sales.sale_return.reverse` and a reason, be dated by BR-POST-04, and take the goods out again at the return's unit costs; online, if that would make a balance negative it is refused with `INSUFFICIENT_STOCK` (BR-POST-06). After the reversal the quantity is returnable again.

FR-M12.03-10. Returned goods are always put back into stock; goods that came back spoiled are then written off with a damage entry of M09.02 (Dr 5230) [PROPOSED].

FR-M12.03-11. A sale that is no longer on the phone (older than the 400-day sync window) can be returned only online (`core.common.internet_required`).

**4. Business rules**

BR-M12.03-01. Posting rule `sale_return.v1` [PROPOSED-G4]:

| Part of the return | Debit | Credit | Dimensions |
|---|---|---|---|
| Value returned | 4900 বিক্রি ফেরত, Σ return line amounts | — | `party_id` = the buyer; `operation_id`, `asset_id` of each sale line |
| Money given back | — | Each refund payment account | — |
| Credited to the buyer | — | 1100 পাওনা, return total − refunds | `party_id` = the buyer |
| Goods back | The stock account of the item type (BR-M13.07-03) | 5010 COGS | `operation_id`, `asset_id` of each sale line |

The original sale stays `posted` and unchanged; 4900 is a contra-income account, so a crop's profit (Part 1 §5.6) falls by the returned income less the returned cost.

BR-M12.03-02. Worked example (what-if sample, outside the main storyline). On 11/12/2026 করিম মিয়া returns 1 মণ (40.000 kg) of the ব্রি ধান ৪৯ of SL-26-K7Q2-0042 because it was wet; nothing is refunded, the value comes off his due. Amount = round₂(6,000.00 × 40 ÷ 200) = ৳1,200.00. The sale's `sale_out` cost was 15.2400, so the goods come back at round₂(40.000 × 15.2400) = ৳609.60 into LT-26-K7Q2-0001 in "বাড়ি". Voucher SR-26-K7Q2-0001: total ৳1,200.00, refunded ৳0.00, credited ৳1,200.00.

| Account | Debit | Credit | Dimensions |
|---|---|---|---|
| 4900 বিক্রি ফেরত | 1,200.00 | | করিম মিয়া; CC-26-K7Q2-0003, PL-001 |
| 1100 পাওনা | | 1,200.00 | করিম মিয়া |
| 1210 ফসল মজুদ | 609.60 | | CC-26-K7Q2-0003, PL-001 |
| 5010 বিক্রিত পণ্যের খরচ | | 609.60 | CC-26-K7Q2-0003, PL-001 |
| **Total** | **1,809.60** | **1,809.60** | |

After (starting from 1,500.000 kg worth ৳22,860.00 just after SL-26-K7Q2-0042 and ignoring the storyline's later movements): করিম মিয়া owes ৳2,000.00 − ৳1,200.00 = ৳800.00; ব্রি ধান ৪৯ is 1,540.000 kg worth ৳23,469.60 (average still 15.2400); the cycle's profit falls by ৳1,200.00 − ৳609.60 = ৳590.40.

BR-M12.03-03. Returnable quantity and the last return [PROPOSED]. A sale line of 3 মণ for a net ৳1,000.00 returned one মণ at a time: return 1 = round₂(1,000.00 × 1 ÷ 3) = ৳333.33; return 2 = ৳333.33; return 3 brings the returned quantity to 3 মণ and takes ৳1,000.00 − ৳666.66 = ৳333.34. A fourth return of any quantity is refused with MSG-M12.03-02 ("আর ফেরত নেওয়া যাবে সর্বোচ্চ ০").

BR-M12.03-04. Refund with discount and zero cost (what-if sample). On 13/12/2026 মতিন returns 100.000 kg of the খড় of SL-26-K7Q2-0043 and gets cash back. The line's net amount is ৳2,000.00 − ৳100.00 = ৳1,900.00 for 500.000 kg, so the return is round₂(1,900.00 × 100 ÷ 500) = ৳380.00. Entry: Dr 4900 ৳380.00 (মতিন; CC-26-K7Q2-0003, PL-001) / Cr 1010 ৳380.00; totals ৳380.00 each. The goods come back at 0.0000, so the 1210 and 5010 lines are ৳0.00 and dropped (FR-M13.11-05); the `sale_return_in` movement +100.000 kg is still written. The van charge of the sale (৳150.00) is not returned; a refund of a selling cost is out of scope.

BR-M12.03-05. Cash sale without a buyer [PROPOSED]. There is no one to credit, so the return total must be refunded at once: a return of ৳500.00 with a refund of ৳300.00 and no party is refused with MSG-M12.03-05.

BR-M12.03-06. Reversal of a return (what-if samples, not part of the storyline balances; lock date 30/11/2026). SR-26-K7Q2-0001 reversed on 12/12/2026 is dated 11/12/2026 (BR-POST-04): Dr 1100 ৳1,200.00, Dr 5010 ৳609.60 / Cr 4900 ৳1,200.00, Cr 1210 ৳609.60; totals ৳1,809.60 each; movement −40.000 kg at 15.2400. If those 40.000 kg were sold again in the meantime and the lot in "বাড়ি" holds less than 40.000 kg, an online reversal is refused with `INSUFFICIENT_STOCK`.

**5. Ledger and stock effect**

| Event | Debit | Credit | Stock | Example (totals) |
|---|---|---|---|---|
| Return credited to the buyer | 4900; stock account | 1100 (buyer); 5010 | `sale_return_in` at the sale's unit cost | BR-M12.03-02: ৳1,809.60 = ৳1,809.60 |
| Return refunded | 4900 | Payment account | As above (zero-cost lines dropped) | BR-M12.03-04: ৳380.00 = ৳380.00 |
| Reversal of a return | Lines swapped | | Opposite movement | BR-M12.03-06: ৳1,809.60 = ৳1,809.60 |

Returns made offline with a date on or before the lock date are posted on the day after it with `posted_late` (BR-POST-08).

**6. Status flow** (voucher `posted` → `reversed`)

| From | To | Who | Condition | Side effects |
|---|---|---|---|---|
| (new) | `posted` | `core.sales.sale_return.create` | Sale `posted`; quantities returnable; online: date after the lock date | Movements, entry, `party_balances`; the sale becomes non-reversible |
| `posted` | `reversed` | `core.sales.sale_return.reverse` | Reason; online: stock still there | Reversal; quantities returnable again |

**7. Permissions** (§2.3 row "Sales (M12)"; PG-A41 is O M in Part 1 §4.3)

| Key | Label (BN / EN) | Owner | Manager | Data entry | Viewer |
|---|---|---|---|---|---|
| `core.sales.sale_return.create` | বিক্রি ফেরত লেখা / Record sales returns | ✓ | ✓ | — | — |
| `core.sales.sale_return.reverse` | বিক্রি ফেরত বাতিল / Reverse sales returns | ✓ | ✓ | — | — |

Returns are viewed and exported with `core.sales.sale.view` and `core.sales.sale.export`. A return undoes part of a sale, so it follows R on the §2.3 row, not C: Data entry does not get it [PROPOSED].

**8. Messages**

| ID | Key | Bangla | English |
|---|---|---|---|
| MSG-M12.03-01 | `core.sales.sale_return.saved` | ফেরত লেখা হলো ({number}): {items}, মোট {total} | Return recorded ({number}): {items}, total {total} |
| MSG-M12.03-02 | `core.sales.sale_return.over_returnable` | "{item}" আর ফেরত নেওয়া যাবে সর্বোচ্চ {qty} (বিক্রি {sold}, আগে ফেরত {returned}) | At most {qty} of "{item}" can still be returned (sold {sold}, returned before {returned}) |
| MSG-M12.03-03 | `core.sales.sale_return.sale_reversed` | বিক্রি {number} বাতিল হয়ে গেছে; এর ফেরত লেখা যাবে না | Sale {number} has been reversed; no return can be recorded against it |
| MSG-M12.03-04 | `core.sales.sale_return.refund_over_total` | ফেরত দেওয়া টাকা ({refund}) ফেরত মালের দামের ({total}) চেয়ে বেশি হতে পারে না | The refund ({refund}) cannot be more than the value returned ({total}) |
| MSG-M12.03-05 | `core.sales.sale_return.cash_sale_full_refund` | এই বিক্রিতে ক্রেতার নাম ছিল না, তাই ফেরত মালের পুরো দাম এখনই টাকায় ফেরত দিতে হবে | This sale had no buyer named, so the full value returned must be paid back now |
| MSG-M12.03-06 | `core.sales.sale_return.reverse_confirm` | {number} ফেরত বাতিল করবেন? মাল আবার মজুদ থেকে বেরিয়ে যাবে আর টাকার হিসাব আগের মতো হবে। কারণ লিখুন। | Reverse return {number}? The goods leave stock again and the money goes back as before. Give a reason. |
| MSG-M12.03-07 | `core.sales.sale_return.credit_preview` | {amount} {name}-এর বাকি থেকে কমবে; বাকি দাঁড়াবে {due} | {amount} comes off {name}'s due; the due becomes {due} |
| MSG-M12.03-08 | `core.sales.sale_return.nothing_entered` | ফেরতের জন্য অন্তত একটি পণ্যের পরিমাণ দিন | Enter a quantity for at least one item to return |
| MSG-M12.03-09 | `core.sales.sale_return.spoiled_hint` | ফেরত মাল নষ্ট হলে মজুদে নেওয়ার পর "নষ্ট" হিসেবে লিখুন | If the returned goods are spoiled, record them as damaged after taking them into stock |

Also used: MSG-M09.02-05 (shortage), MSG-M13.11-01 (posted late), MSG-M13.11-02 (already reversed), `core.common.internet_required`, `core.validation.not_before_field`.

**9. Edge cases**

| Category | Case | Expected behaviour |
|---|---|---|
| Empty data | Every line left at 0 | MSG-M12.03-08; nothing saved |
| Empty data | The sale has only service lines | The return has no stock lines: Dr 4900 / Cr refund or 1100 only |
| Duplicates | The owner and the manager, both offline, record the same return of 40.000 kg of a 200.000 kg line | Both are within the returnable quantity, so both are posted; the second is flagged `possible_duplicate` (M25.03: same type, original sale, date, total); "এটি বাতিল করুন" reverses it |
| Duplicates | Two offline returns of 120.000 kg each against a 200.000 kg line | The first is posted; the second exceeds the returnable 80.000 kg and is refused with `VALIDATION_FAILED` `returnable_qty`, listed under Not sent (FR-M12.03-03) |
| Deleting a referenced record | The sale is reversed on the web while a phone holds an unsent return of it | The return is refused at sync with `INVALID_TRANSITION` and MSG-M12.03-03 |
| Deleting a referenced record | The lot of the sale line was depleted by later sales | The return reopens the lot and adds to it (FR-M12.03-05) |
| Cancellation | A return entered by mistake | Reversed with a reason (FR-M12.03-09); the quantity becomes returnable again |
| Concurrency | The owner saves a return while the manager reverses the same sale | The sale row lock orders them; whichever comes second gets `INVALID_TRANSITION` (MSG-M12.03-03 or MSG-M12.01-11) |
| 7 days offline | A return is made offline against a sale that was itself made offline and not yet sent | Sent after the sale (order safety, §3.0.6); if the sale is refused, the return is `DEPENDENCY_REJECTED` |
| Module disabled | `core.sales` switched off | PG-A41 hidden; online `MODULE_DISABLED`; offline ops held (BR-M25.01-06) |
| Permission removed | A manager loses `core.sales.sale_return.create` with an unsent return | Rejected with `FORBIDDEN` on push; listed under Not sent |
| Closed period | Lock date 30/11/2026; a return dated 29/11/2026 against a sale of 25/11/2026 | Online `PERIOD_LOCKED`; offline posted on 01/12/2026 with `posted_late`; the cost is still the sale's unit cost |
| Mixed digits | Quantity "১" মণ, refund "৩৮০" | 1.000 মণ (40.000 kg), 380.00 |
| Very large values | A return of all 100 lines of a sale | One voucher of 100 lines; summed ledger lines stay under the 500-line limit of M13.11 |

**10. API**

```
POST /businesses/{b}/vouchers                                          core.sales.sale_return.create
→ { "id": "0193f8…v91", "voucher_type": "sale_return", "number": "SR-26-K7Q2-0001", "voucher_date": "2026-12-11",
    "ref_voucher_id": "…v42", "meta": { "return_reason": "ধান ভেজা ছিল" },
    "lines": [ { "line_kind": "item", "ref_line_id": "…vl1", "qty": "1.000", "stock_location_id": "…s01" } ] }
← 201 { "id": "0193f8…v91", "status": "posted", "party_id": "…p12", "total": "1200.00", "paid_total": "0.00",
        "due_total": "1200.00",
        "lines": [ { "line_no": 1, "item_id": "…i49", "lot_id": "…l01", "qty_base": "40.000", "amount": "1200.00",
                     "unit_cost": "15.2400" } ],
        "party_balance_after": "800.00", "flags": [], "version": 1 }
        (for a return, `due_total` is the part credited to the buyer on 1100)
← 422 VALIDATION_FAILED { "fields": { "lines.0.qty": [ { "rule": "returnable_qty", "max": "0.000" } ] } }
← 409 INVALID_TRANSITION { "ref_voucher_id": "…v42", "status": "reversed" }
GET  /businesses/{b}/vouchers/{id}/returnable                          core.sales.sale_return.create
← 200 { "voucher_id": "…v42", "lines": [ { "line_id": "…vl1", "item_id": "…i49", "unit_id": "…maund",
                                           "sold": "5.000", "returned": "0.000", "returnable": "5.000",
                                           "net_amount": "6000.00" } ] }
POST /businesses/{b}/vouchers/{id}/reverse                             core.sales.sale_return.reverse
→ { "reason": "ফেরত ভুল লেখা হয়েছিল, মাল ফেরত আসেনি" }
Errors: VALIDATION_FAILED, INVALID_TRANSITION, INSUFFICIENT_STOCK (reversal), PERIOD_LOCKED, FORBIDDEN, MODULE_DISABLED, NOT_FOUND
```

Sync: entity `voucher` type `sale_return` (actions `create`, `reverse`); a return op depends on its sale's op when both are unsent.

**11. Audit events:** `core.sales.sale_return.created` (number, sale, lines, total, refund), `core.sales.sale_return.reversed` (reason). Postings and movements are audited by Ledger and Inventory.

**12. AI:** Hook only. Not drafted in R1: a return needs the original voucher, which the user must pick. Words such as "করিম মিয়া এক মণ ধান ফেরত দিল" are answered by the AI entry beta (M36.02, Part 5) `failed` with `unsupported_type` and kind `return` (FR-M36.02-25). Returns are a candidate for a later release in OI-151.

**13. Acceptance criteria**

AC-M12.03-01. Given SL-26-K7Q2-0042 is posted and করিম মিয়া owes ৳2,000.00, when SR-26-K7Q2-0001 returns 1 মণ on 11/12/2026 without refund, then the entry posts Dr 4900 ৳1,200.00, Dr 1210 ৳609.60 / Cr 1100 ৳1,200.00, Cr 5010 ৳609.60 with totals ৳1,809.60, a `sale_return_in` of +40.000 kg at 15.2400 goes into LT-26-K7Q2-0001, and করিম মিয়া owes ৳800.00.

AC-M12.03-02 (negative). Given 5 মণ were sold and 5 মণ already returned on that line, when another return of 1 মণ is saved, then `VALIDATION_FAILED` with rule `returnable_qty` and MSG-M12.03-02 is returned and nothing is saved.

AC-M12.03-03 (negative). Given SL-26-K7Q2-0042 is `reversed`, when a return against it is saved online or arrives through sync, then `INVALID_TRANSITION` with MSG-M12.03-03 is returned.

AC-M12.03-04. Given a sale line of 3 মণ with net ৳1,000.00, when it is returned in three returns of 1 মণ, then the return amounts are ৳333.33, ৳333.33 and ৳333.34.

AC-M12.03-05 (offline). Given a 200.000 kg sale line and two phones offline each returning 120.000 kg of it, when both sync, then the first is posted and the second is refused with `returnable_qty` and listed under Not sent on PG-A66.

AC-M12.03-06 (negative). Given SR-26-K7Q2-0001 is posted and LT-26-K7Q2-0001 in "বাড়ি" now holds 30.000 kg, when the owner reverses the return online, then `INSUFFICIENT_STOCK` is returned and nothing changes.

---

### M12.04 · Memo and PDF share

**M12.04 · Memo and PDF share · MS3 · Core · M12 (`core.sales`) · depends on M12.01, M12.02, M12.03, M13.12, M02.01, M25.05, M26.06 · tables `vouchers`, `voucher_lines`, `parties`, `party_balances`, `businesses` (`name`, `address_line`, `settings`) · voucher types `sale`, `collection`, `sale_return`**

**1. Description and user story**

The memo is the paper a buyer takes away: a sales memo ("বিক্রির মেমো") for a sale, a money receipt ("টাকা পাওয়ার রসিদ") for a collection and a return receipt ("ফেরতের রসিদ") for a sales return. It is made from the voucher as saved, carries the voucher's number (final even offline, §3.0.10), and is shared from the phone as an image or a PDF through the phone's own share menu (WhatsApp, Messenger, Bluetooth, a printer app), or downloaded and printed from the web. The phone makes the memo itself, so a farmer at the হাট with no internet can still hand one over. R1 has no direct thermal printing (OI-21) and no public memo link.

As a farmer, I want to send the buyer a memo on WhatsApp right after the sale so that we both have the same figures. Example (sample): the memo of SL-26-K7Q2-0042 shows 5 মণ ব্রি ধান ৪৯ at ৳১,২০০.০০, total ৳৬,০০০.০০, received ৳৪,০০০.০০, due ৳২,০০০.০০.

As an owner, I want my farm's name and a short note at the bottom of every memo so that buyers know whose memo it is.

**2. Input fields**

Memo settings (PG-A61 business settings, section "মেমো"; online only, `core.common.internet_required`):

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `memo_phone` | মেমোতে ফোন নম্বর / Phone on the memo | mobile | N | A valid Bangladesh mobile number (`core.validation.mobile_invalid`) | Empty (no number printed) | — | `businesses.settings.memo_phone` | N |
| `memo_footer` | মেমোর নিচের লেখা / Memo footer | string | N | ≤ 120 characters | "কেনার জন্য ধন্যবাদ" (MSG-M12.04-06) | — | `businesses.settings.memo_footer` | N |
| `memo_show_total_due` | মোট বাকি দেখান / Show total due | bool | N | JSON `true` or `false` only [PROPOSED] | true | — | `businesses.settings.memo_show_total_due` | N |

Each share (PG-A42):

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `format` | কীভাবে পাঠাবেন / Format | select | Y | `image` (PNG) or `pdf` | `image` on the phone, `pdf` on the web | — | Not stored | Y |
| `language` | মেমোর ভাষা / Memo language | select | Y | `bn` or `en` | The business's `document_language` | — | Not stored | Y |

**3. Workflow and functional requirements**

1. After "সংরক্ষণ ও মেমো" on PG-A39, PG-A40 or PG-A41, or from ⋮ → "মেমো" on a voucher's detail (PG-A47), PG-A42 opens with a preview.
2. The user picks image or PDF (and the language if needed) and taps "শেয়ার"; the phone's share menu opens. On the web, "ডাউনলোড" saves the PDF and "প্রিন্ট" opens the browser's print dialog.
3. Nothing is sent by the app itself: no SMS, no message, no link.

FR-M12.04-01. The system shall make a memo for vouchers of type `sale`, `collection` and `sale_return` from the saved voucher, its lines and the business profile, with the content of BR-M12.04-01. The same renderer makes the documents of other modules from templates that each module supplies (FR-M12.04-15, Part 6 §6.10.1): the purchase documents of `purchase`, `supplier_payment` and `purchase_return` (FR-M11.01-19), the party statement (M10.02), the wage slip (FR-M07.03-16) and the crop cycle summary sheet. One memo endpoint serves the documents of the six voucher types `sale`, `collection`, `sale_return`, `purchase`, `supplier_payment` and `purchase_return` (FR-M12.04-16). Other voucher types have no memo in R1; a wage payment has none, and the worker gets the wage slip.

FR-M12.04-02. The app shall make the memo on the phone from local data, online or offline, by drawing the memo as a screen layout and capturing it as an image, so that Bangla text is shaped by the phone's text engine; the PDF holds that image on A5 pages [PROPOSED, OI-113].

FR-M12.04-03. The web shall make the same memo on the server from an HTML template rendered to PDF or PNG by a headless browser with an open-licence Bangla font (for example Noto Sans Bengali, SIL OFL) [PROPOSED, OI-113]; the layout is the one specified in Part 6.

FR-M12.04-04. Numbers on a Bangla memo shall use Bangla digits and the money format of §3.0.7 (৳৬,০০০.০০); on an English memo, ASCII digits (Tk 6,000.00). Quantities are shown in the unit typed (৫ মণ) with the base quantity under it (= ২০০ কেজি).

FR-M12.04-05. The memo shall show the buyer's total due after the voucher ("আপনার মোট বাকি") only when `memo_show_total_due` is true, the voucher has a party, and the phone has no unsent entry of that party other than this voucher; otherwise the line is left out and the preview shows MSG-M12.04-05. On the web the server's balance is used.

FR-M12.04-06. The memo of a `reversed` voucher shall carry the stamp "বাতিল করা মেমো" (MSG-M12.04-02) on every page. The memo of a voucher made with "ঠিক করুন" shall show "{old}-এর বদলে" (MSG-M12.04-03).

FR-M12.04-07. Selling costs (charge lines), cost of sale, margin, lots' crop cycles and internal notes shall never appear on a memo. The memo shows the lot number only for items with expiry (batch on the label), from M09.03.

FR-M12.04-08. Sharing shall use the operating system's share menu (Android share sheet; the browser's download and print on the web). The app shall not send SMS or messages and shall not create public links to memos [PROPOSED].

FR-M12.04-09. A memo image shall be at most 1080 pixels wide; a memo with more than `memo.max_lines_per_page` (25) item lines shall become several images or PDF pages, each with the header, the page number and, on the last, the totals.

FR-M12.04-10. On a phone of the reference class (Part 6 §10), the preview of a memo of up to 25 lines shall appear within 2 seconds [PROPOSED].

FR-M12.04-11. A web download or print shall be audited (`core.sales.memo.downloaded`); a share from the phone is not audited, because it moves no data the user cannot already see [PROPOSED]. The web endpoint is limited to `memo.web_rate_per_minute` (30) memos per user per minute (`RATE_LIMITED`).

FR-M12.04-12. The memo settings shall be written only with `core.business.settings.update` (owner), following the Part 3b convention on the write right of `businesses.settings` keys.

FR-M12.04-13. A memo of a voucher whose party was erased (Part 2b, party erasure) shall show the erased name as stored; a memo of a cash sale shows "নগদ ক্রেতা" (MSG-M12.01-13).

FR-M12.04-14. The renderer of this feature (image on the phone, headless browser on the server) shall also make the party statement of M10.02 (template `party_statement`) under the same rules for Bangla shaping, pages, language and sharing (FR-M12.04-02, -03, -08); the statement's content is specified in M10.02.

**4. Business rules**

BR-M12.04-01. Content [PROPOSED; layout in Part 6]:

| Block | Sales memo | Money receipt | Return receipt |
|---|---|---|---|
| Title | "বিক্রির মেমো" (MSG-M12.04-09) | "টাকা পাওয়ার রসিদ" (MSG-M12.04-10) | "ফেরতের রসিদ" (MSG-M12.04-11) |
| Seller | Business name, address (M02.01), `memo_phone` if set | Same | Same |
| Number and date | Voucher number and `voucher_date` | Same | Same, and "বিক্রি {number}-এর ফেরত" |
| Buyer | Party name and village (M03), or "নগদ ক্রেতা"; mobile never printed | Party name and village | Party name and village |
| Lines | Item, quantity in the unit typed and in kg, rate, amount | — | Item, quantity returned, amount |
| Totals | Subtotal, discount (if any), total, received (by account kind: নগদ, বিকাশ, ব্যাংক; "দাদন থেকে কাটা" for a set-off), due on this memo | Amount received and how | Total, refunded, credited to the due |
| Balance | "আপনার মোট বাকি" under FR-M12.04-05 | Same | Same |
| Footer | `memo_footer`; "হিসাবডালি দিয়ে তৈরি" (MSG-M12.04-07) in small type | Same | Same |

BR-M12.04-02. Sample, the memo of SL-26-K7Q2-0042 in Bangla: "বিক্রির মেমো · রহিম · নং SL-26-K7Q2-0042 · তারিখ ০৯/১২/২০২৬ · ক্রেতা: করিম মিয়া · ব্রি ধান ৪৯ — ৫ মণ (২০০ কেজি) × ৳১,২০০.০০ = ৳৬,০০০.০০ · মোট ৳৬,০০০.০০ · নগদ পেলাম ৳৪,০০০.০০ · এই মেমোতে বাকি ৳২,০০০.০০ · আপনার মোট বাকি ৳২,০০০.০০". The cost (৳3,048.00) and the lot's crop cycle do not appear.

BR-M12.04-03. Sample, the receipt of CL-26-K7Q2-0015: "টাকা পাওয়ার রসিদ · নং CL-26-K7Q2-0015 · ১৪/১২/২০২৬ · করিম মিয়া · বিকাশে পেলাম ৳১,৫০০.০০ · আপনার মোট বাকি ৳৫০০.০০".

BR-M12.04-04. Total due made offline (what-if, not part of the storyline balances) [PROPOSED]. On 14/12/2026 the data entry phone holds an unsent sale to করিম মিয়া from that morning and then records CL-26-K7Q2-0015. Because another unsent entry of the same buyer exists, the receipt leaves out "আপনার মোট বাকি" and the preview shows MSG-M12.04-05; the receipt never shows a guessed figure.

BR-M12.04-05. Language. With `document_language` = `en`, the same sale prints "Sales memo · No SL-26-K7Q2-0042 · Date 09/12/2026 · Buyer: করিম মিয়া · ব্রি ধান ৪৯ — 5 মণ (200 kg) × Tk 1,200.00 = Tk 6,000.00"; names of parties and items stay as entered.

**5. Ledger and stock effect:** None. A memo reads the voucher; it never changes it.

**6. Status flow:** None of its own. The memo follows its voucher: `posted` → normal memo; `reversed` → memo with the stamp (FR-M12.04-06).

**7. Permissions** (PG-A42 is O M D in Part 1 §4.3)

| Key | Label (BN / EN) | Owner | Manager | Data entry | Viewer |
|---|---|---|---|---|---|
| `core.sales.memo.share` | মেমো শেয়ার, ডাউনলোড ও প্রিন্ট / Share, download and print memos | ✓ | ✓ | ✓ | — |

The user also needs the view key of the voucher type (`core.sales.sale.view` or `core.sales.collection.view`). Viewer may see a voucher but not send memos to buyers, because a memo is a message to a buyer in the business's name, not an export [PROPOSED]. Memo settings use `core.business.settings.update` (owner).

**8. Messages**

| ID | Key | Bangla | English |
|---|---|---|---|
| MSG-M12.04-01 | `core.sales.memo.ready` | মেমো তৈরি: {number} | Memo ready: {number} |
| MSG-M12.04-02 | `core.sales.memo.reversed_stamp` | বাতিল করা মেমো | Reversed memo |
| MSG-M12.04-03 | `core.sales.memo.replaces` | {old}-এর বদলে | Replaces {old} |
| MSG-M12.04-04 | `core.sales.memo.total_due_line` | আপনার মোট বাকি: {due} | Your total due: {due} |
| MSG-M12.04-05 | `core.sales.memo.due_left_out` | এই ক্রেতার কিছু এন্ট্রি এখনো পাঠানো হয়নি, তাই মেমোতে মোট বাকি দেখানো হচ্ছে না | Some of this buyer's entries are not sent yet, so the total due is left off the memo |
| MSG-M12.04-06 | `core.sales.memo.footer_default` | কেনার জন্য ধন্যবাদ | Thank you for buying |
| MSG-M12.04-07 | `core.sales.memo.made_with` | {app} দিয়ে তৈরি | Made with {app} |
| MSG-M12.04-08 | `core.sales.memo.render_failed` | মেমো তৈরি করা গেল না। আবার চেষ্টা করুন। | The memo could not be made. Try again. |
| MSG-M12.04-09 | `core.sales.memo.title_sale` | বিক্রির মেমো | Sales memo |
| MSG-M12.04-10 | `core.sales.memo.title_collection` | টাকা পাওয়ার রসিদ | Money receipt |
| MSG-M12.04-11 | `core.sales.memo.title_return` | ফেরতের রসিদ | Return receipt |
| MSG-M12.04-12 | `core.sales.memo.settings_saved` | মেমোর তথ্য সংরক্ষিত হয়েছে | Memo details saved |
| MSG-M12.04-13 | `core.sales.memo.page_of` | পাতা {page} / {pages} | Page {page} of {pages} |

Also used: MSG-M12.01-13 (cash buyer), `core.common.internet_required` (settings), `core.validation.mobile_invalid`, `core.validation.max_length`.

**9. Edge cases**

| Category | Case | Expected behaviour |
|---|---|---|
| Empty data | A cash sale with no buyer, no footer and no phone set | Memo with "নগদ ক্রেতা", the default footer and no phone line |
| Duplicates | The same memo shared twice, or once from the phone and once from the web | The same number and content each time; nothing is stored |
| Deleting a referenced record | The buyer was archived or erased after the sale | Archived: name shown as stored. Erased: the erased name of Part 2b (FR-M12.04-13) |
| Cancellation | The user closes the share menu without choosing an app | Nothing happens; the preview stays |
| Concurrency | The sale is reversed on the web while a phone shows its memo | The phone shows the normal memo until the next pull, then the stamp "বাতিল করা মেমো" |
| 7 days offline | A data entry member shares 30 memos during a week offline | All are made on the phone; receipts for buyers with other unsent entries leave out the total due (BR-M12.04-04) |
| Module disabled | `core.sales` switched off | PG-A42 and the ⋮ → "মেমো" action are hidden; the web endpoint returns `MODULE_DISABLED` |
| Permission removed | Viewer, or a member whose `core.sales.memo.share` was removed | No "শেয়ার" button; the web endpoint returns `FORBIDDEN` |
| Closed period | A memo of a sale posted late (made offline on 28/11/2026, posted 01/12/2026) | The memo shows the voucher's own date 28/11/2026 |
| Mixed digits | `document_language` = `bn` and a party name typed with English digits ("Shop 2") | Amounts and dates in Bangla digits; names exactly as typed |
| Very large values | A sale of 100 lines and a total of ৳3,00,00,000.00 | 4 pages of at most 25 lines (FR-M12.04-09); the total fits the layout in Bangla digits (৳৩,০০,০০,০০০.০০) |
| Very large values | 31 web downloads in one minute by one user | The 31st returns `RATE_LIMITED` |

**10. API**

```
GET /businesses/{b}/vouchers/{id}/memo?format=pdf&lang=bn                core.sales.memo.share + the type's view key (purchase types: core.purchase.memo.share, FR-M12.04-16)
← 200 Content-Type: application/pdf; Content-Disposition: attachment; filename="SL-26-K7Q2-0042.pdf"
GET /businesses/{b}/vouchers/{id}/memo?format=png&lang=en
← 200 Content-Type: image/png
← 404 NOT_FOUND for a voucher type without a memo
← 429 RATE_LIMITED
PATCH /businesses/{b}  { "settings": { "memo_phone": "01711000000", "memo_footer": "কেনার জন্য ধন্যবাদ",
                                       "memo_show_total_due": true } }          core.business.settings.update (owner; online only)
Errors: FORBIDDEN, MODULE_DISABLED, NOT_FOUND, RATE_LIMITED, VALIDATION_FAILED (settings)
```

The phone needs no API: it makes memos from local data. The memo settings reach the phone with the `business_config` entity (M25.05).

**11. Audit events:** `core.sales.memo.downloaded` (voucher, format, language; web only), `core.business.settings.updated` (memo keys, by M02.01).

**12. AI:** No.

**13. Acceptance criteria**

AC-M12.04-01. Given SL-26-K7Q2-0042 is posted and করিম মিয়া has no other unsent entry, when রহিম opens its memo in Bangla, then it shows ৫ মণ (২০০ কেজি) × ৳১,২০০.০০ = ৳৬,০০০.০০, নগদ পেলাম ৳৪,০০০.০০, এই মেমোতে বাকি ৳২,০০০.০০ and আপনার মোট বাকি ৳২,০০০.০০, and shows neither ৳3,048.00 nor the crop cycle.

AC-M12.04-02 (offline). Given the phone is offline and holds another unsent sale to করিম মিয়া, when CL-26-K7Q2-0015 is saved and its receipt opened, then the receipt is made on the phone, has the number CL-26-K7Q2-0015 and leaves out "আপনার মোট বাকি", and the preview shows MSG-M12.04-05.

AC-M12.04-03 (negative). Given a Viewer, when they open a sale's detail, then no "শেয়ার" action exists, and `GET …/memo` returns `FORBIDDEN`.

AC-M12.04-04. Given SL-26-K7Q2-0042 is reversed, when its memo is made on the web, then every page carries "বাতিল করা মেমো".

AC-M12.04-05. Given a sale of 30 item lines, when its memo is shared as PDF, then it has 2 pages, both with the header, "পাতা ১ / ২" and "পাতা ২ / ২", and the totals only on page 2.

---

## 3.30 M13 · Accounting & Finance (`core.ledger`) — MS3 part

| Item | Value |
|---|---|
| Release and milestone | R1 · MS3 (M13.02, M13.03, M13.04, M13.05, M13.06, M13.08, M13.09, M13.12). M13.01 and M13.11 are MS1 (Part 2b); M13.07 is MS2 (Part 3a); M13.10 is R3. |
| Actors | Owner, Manager, Data entry, Viewer; System (posting, party balances, the nightly check, reminders). An accountant who helps a farmer works as a Viewer. Farmers see টাকা, পাবো and দেবো, not debit and credit, unless they open the ledger views of M13.01. |
| Depends on | M13.01 (chart, statements, lock date), M13.11 (posting service, `party_balances`), M13.07 (costing), M09.01–M09.02 (`StockService`, stores), M09.03 (lots, MS3), M10 (parties, MS3), M02.03 (keys, owner-only keys), M31.03–M31.07 (modules, voucher types, field definitions, forms), M25.02–M25.05 (sync), M41.02 (vouchers linked to activities), M22.02 (Notifier), M34.01 (photos of bills) |
| Tables | Shared: `vouchers`, `voucher_lines` (new columns `paid_from_account_id`, `side`, `discount_share`), `accounts`, `ledger_entries`, `ledger_lines`, `party_balances`, `businesses` (`lock_date`, `settings`), `entity_types` (voucher type rules). New: `voucher_reversal_requests` and `document_sequences` (M13.12), `cash_counts` (M13.02). Each feature names the further tables it adds. |
| Connectivity | Money vouchers are made offline and posted on the server when they arrive (§3.0.6). Balances on the phone are as of the last sync; unsent entries are shown beside them, never merged into them. Opening balances, payment-account setup, cash counts, owner approval of reversals and the combined view of several businesses need internet. |
| Switch off | Never (`core.ledger` is always on, §2.2). When a module that owns voucher types is off (for example `core.sales`), its types disappear from forms and quick entry; its posted vouchers stay in the voucher list, statements and reports (FR-M31.04-07). |

Module rules that apply to every feature here: every money document is a voucher of the one voucher table (M13.12) and no module builds its own document table (MOD M13 rule); the server computes every amount, total, due, cost and number check, and a client that sends a computed amount gets `VALIDATION_FAILED` with rule `server_computed`; only the posting service writes the ledger (BR-POST-09), always in the same transaction as the voucher and its stock movements (BR-POST-01); a posted voucher is never edited: it is reversed, or corrected by "ঠিক করুন" (reversal and a new voucher in one transaction); who owes whom is read from `party_balances` and the ledger, never typed in; quantities, money and the accounts, parties, assets and operations a posting uses are columns, never JSONB (Plan rule 19); every posting rule in this section waits for the accountant's approval [PROPOSED-G4, OI-04].

The eight MS3 features of this module:

| Feature | What it adds |
|---|---|
| M13.02 | Payment accounts (cash boxes, banks, mobile wallets), balances, the daily cashbook and the cash count |
| M13.03 | Expense and income for any heading, linked to a crop cycle, a plot, a machine or nothing; lease rent, own-machine running costs |
| M13.04 | Receivables and payables: totals, list by party, ageing, reminders |
| M13.05 | Loans and দাদন taken and given, repayments, charges and interest |
| M13.06 | Profit and loss by business, plot or machine, crop cycle, and the owner's combined view of several businesses |
| M13.08 | Opening balances (money, parties, loans) and transfers between the business's own payment accounts, with charges |
| M13.09 | Owner's money in and out, and dealings between two businesses of the same owner |
| M13.12 | The universal voucher: one engine for numbering, computing, validating, posting, reversing and correcting every voucher type, the voucher list and detail, and owner approval of reversals |

---

### M13.02 · Cash, bank, bKash and Nagad accounts and daily cashbook

**M13.02 · Cash, bank, bKash and Nagad accounts and daily cashbook · MS3 · Core · M13 (`core.ledger`) · depends on M13.01, M13.11, M13.12, M13.08, M26.01, M25.05, M24.01 · tables `accounts` (payment accounts), `ledger_lines`, `vouchers`, `voucher_lines`, `cash_counts` (new) · voucher type `cash_count` (new, prefix CA)**

**1. Description and user story**

A payment account is a place where the business keeps money: a cash box, a bank account or a mobile wallet. The farm template already has 1010 নগদ টাকা, 1020 ব্যাংক, 1030 বিকাশ and 1031 নগদ (Nagad) ওয়ালেট (Part 1 §5.6). This feature lets the owner add more of them in the code ranges of BR-M13.01-03, keep the account number safely, rename or archive them, and see what each one holds. Tapping an account opens the daily cashbook: the money at the start of the day, each amount in and out with its document, and the money at the end. A cash count ("ক্যাশ মেলানো") compares the money counted in hand, or the balance shown by the bank or wallet, with the books, and records any difference.

Every figure here is read from the ledger (M13.01, M13.11). Money moves between payment accounts only through vouchers: payments of other features, transfers (M13.08), owner money (M13.09) and the cash count's difference.

As a farmer, I want to see at a glance how much cash I have, how much is in the bank and how much is in bKash, so that I know what I can spend. Example (sample): at the end of 10/12/2026 PG-A48 shows নগদ ৳৪৪,৫০০.০০, ব্যাংক হিসাব (সঞ্চয়) ৳২৫,০০০.০০ and বিকাশ ৳২,৯৬৩.০০ (BR-M13.02-04).

As an owner, I want to count my cash in the evening and see whether it matches the books, so that a missing entry is found the same day. Example: on 09/12/2026 রহিম counts ৳১৪,৫০০.০০; the books also show ৳১৪,৫০০.০০, and the app shows "গুনে মিলেছে".

As a manager on the web, I want one week's cashbook of all accounts as a table so that I can check it with the owner.

**2. Input fields**

Payment account (PG-A48 → "নতুন অ্যাকাউন্ট"; PG-W17; online only):

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `kind` | কী ধরনের / Kind | select | Y | `cash` (ক্যাশ বাক্স), `bank` (ব্যাংক), `mobile_wallet` (মোবাইল ওয়ালেট) | `cash` | — | `accounts.subtype`; parent and code range by BR-M13.02-01 | N |
| `name_bn` | নাম / Name | string | Y | 2–80 characters after BR-TXT-01 | "ক্যাশ বাক্স ২", "ব্যাংক হিসাব", "মোবাইল ওয়ালেট" by kind | Active accounts of the business (case-insensitive, BR-TXT-02 normalization) | `accounts.name_bn` | N |
| `name_en` | ইংরেজি নাম / English name | string | N | ≤ 80 characters | Same as `name_bn` | — | `accounts.name_en` | N |
| `number` | অ্যাকাউন্ট বা ওয়ালেট নম্বর / Account or wallet number | string | N | `bank`: 6–20 digits; `mobile_wallet`: a mobile number by BR-TXT-04; not for `cash`; Bangla digits accepted (BR-TXT-03) | — | — | `accounts.account_ref_enc` (encrypted, M26.01) and `account_ref_last4` | N |
| `opening_amount` | এখন কত আছে / Money in it now | money | N | 0.00–999,999,999,999.99; needs `core.ledger.opening.create` | — | — | A line of an `opening_balance` voucher (M13.08) | N |
| `version` | — | integer | Y on update | Equals `accounts.version` (FR-ID-05) | — | — | `accounts.version` | N |

Daily cashbook (PG-A48 → an account; PG-W17):

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `account_id` | অ্যাকাউন্ট / Account | select | Y | A payment account of the business, or `all` (সব টাকা) | The account tapped | — | Query only | Y (synced data) |
| `date` | তারিখ / Date | date | Y (day view) | Not after today | Today | — | Query only | Y |
| `date_from`, `date_to` | থেকে / পর্যন্ত — From / To | date | Y (range view, web) | `date_from` ≤ `date_to` ≤ today; at most 92 days | This week (Saturday to today) | — | Query only | N |
| `format` | ফাইলের ধরন / File type | select | Y for export | `pdf` or `xlsx` (the RPT-03 formats, BR-M23.06-01); another value gets `VALIDATION_FAILED` with rule `format_not_allowed` and MSG-M23.06-11 (FR-M23.06-09) | — (the button pressed) | — | Request only | N |
| `language` | ভাষা / Language | select | N | `bn` or `en` (FR-M23.06-11) | The user's UI language | — | Request only | N |

Cash count (PG-A48 → account ⋮ "ক্যাশ মেলান" or "ব্যালান্স মেলান"; online only):

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `account_id` | কোন অ্যাকাউন্ট / Account | select | Y | An active payment account | The account open | — | `cash_counts.account_id` | N |
| `breakdown` | নোট গুনে নিন / Notes counted | list of (note, count) | N | Notes from `cash_count.denominations`; counts 0–9,999 | — | — | `cash_counts.breakdown` (descriptive only) | N |
| `counted_amount` | গুনে পাওয়া টাকা / Amount counted | money | Y | 0.00–999,999,999,999.99; equals Σ note × count when a breakdown is given | Σ of the breakdown | — | `cash_counts.counted_amount` | N |
| `book_balance_seen` | হিসাবে আছে / In the books | money | Y | The figure the preview showed; compared at save (FR-M13.02-11) | From the preview | — | Check only | N |
| `post_difference` | পার্থক্য হিসাবে তুলুন / Post the difference | switch | Y when the difference is not 0.00 | JSON `true` or `false` only [PROPOSED] | On | — | Decides whether a `cash_count` voucher is made | N |
| `reason` | কারণ / Reason | string | Y when posting a difference | 10–250 characters | — | — | `cash_counts.reason`; the voucher's `notes` | N |

**3. Workflow and functional requirements**

Accounts list (PG-A48):

1. The page lists the payment accounts in the order cash, bank, mobile wallet, then code. Each card shows the name, the last 4 digits of the number ("•••• ৪৫২১"), the balance and, below it, "পাঠানো হয়নি: {amount}" when this phone holds unsent entries for the account. A strip at the top shows "মোট টাকা" (Σ balances).
2. "নতুন অ্যাকাউন্ট" opens the form (online). On save the server gives the next free code of the kind's range, creates the account, and, if "এখন কত আছে" was filled, creates an opening line for it through M13.08 in the same transaction.
3. The owner may rename an account, change its number, archive it (balance 0.00, BR-M13.01-04) or restore it.

Daily cashbook:

1. The day view shows the opening balance, the lines of the day (time order of posting), the totals in and out and the closing balance, with arrows for the day before and after.
2. Each line shows the document number, type, party, description and amount in or out; a line posted late shows "দেরিতে এসেছে: {date}" with the document's own date. Tapping a line opens the voucher (PG-A47, M13.12).
3. "সব টাকা" shows all payment accounts together. A transfer between two of the business's own accounts shows as one line "নিজের অ্যাকাউন্টে" with its charge only, because the money stayed in the business.
4. On the phone, entries saved here and not yet sent are listed under "পাঠানো হয়নি" below the day, with an estimate of the closing balance including them (MSG-M13.02-05). They never change the ledger figures.
5. The web range view (PG-W17) shows a table of days with opening, in, out and closing per day, and lines on expand; "PDF" and "Excel" export it.

Cash count (online):

1. "ক্যাশ মেলান" calls the preview: the book balance of the account as of now and the members' phones that have not sent entries for more than 24 hours (BR-M13.01-07). If this phone has unsent entries, MSG-M13.02-13 asks to send them first.
2. The user counts notes (optional helper) or types the amount. The app shows the difference: "মিলেছে", "কম" or "বেশি" (MSG-M13.02-08, -09, -10).
3. Save. With a difference of 0.00 the count is stored as `matched`. With a difference, the user either posts it (reason required) or only records it to look for the missing entry.

FR-M13.02-01. The system shall let holders of `core.ledger.payment_account.create` add payment accounts of kind `cash`, `bank` or `mobile_wallet`, online only, each with the next free code of its range and its parent (BR-M13.02-01), `is_payment_account = true` and `requires_party = false`.

FR-M13.02-02. The server shall refuse a new payment account when the kind's range is full (MSG-M13.02-02) or when an active payment account of the business already has the same normalized name (MSG-M13.02-03).

FR-M13.02-03. The account number shall be stored encrypted in `account_ref_enc` with its last 4 digits in `account_ref_last4` (M26.01). Lists and pulls carry only the last 4 digits; the full number is returned once, on the account detail, to holders of `core.ledger.payment_account.update`, and the read is audited.

FR-M13.02-04. Rename, number change, archive and restore of a payment account shall need `core.ledger.payment_account.update` (owner) and the current `version`; archive follows BR-M13.01-04 (not a system account, balance 0.00 today). 1010 নগদ টাকা can never be archived.

FR-M13.02-05. The accounts list shall show each payment account's balance as of the last sync, the total of all payment accounts, and, on the phone, the sum of this phone's unsent entries per account as a separate figure.

FR-M13.02-06. The day view of the cashbook shall show: opening balance = Σ of the account's lines dated before the day; the day's lines in the order (`entry_date`, `posted_at`, `line_no`), each with money in (debit) or money out (credit) and the running balance; total in, total out and closing balance. Lines are placed by `entry_date`, so a late-posted entry appears on its posting date with the chip "দেরিতে এসেছে" and its voucher date (BR-POST-08). For a user who is not the owner, lines of owner money and inter-business vouchers (M13.09) show only the date, the amount and the label "মালিকের লেনদেন" (MSG-M13.09-05), without number, note or counterpart business.

FR-M13.02-07. The view "সব টাকা" shall add the lines of all payment accounts; the two lines of a transfer between payment accounts of the same entry shall be shown as one line "নিজের অ্যাকাউন্টে" with no effect on the totals, and its charge as money out.

FR-M13.02-08. On the phone the cashbook shall read pulled ledger entries (`ledger_entry`, 400 days, OI-71) and list this phone's unsent vouchers that touch the account in a separate section with an estimated closing (MSG-M13.02-05); older days are read online (MSG-M25.05-04 when offline).

FR-M13.02-09. Holders of `core.ledger.cashbook.export` shall be able to print or export the day view and the range view as PDF or Excel, online only; each export is audited (FR-AUD-01). The export is `POST …/cashbook/export`, the export call of FR-M23.06-09 (Part 5a) for RPT-03; it keeps its path and its audit event `core.ledger.cashbook.exported`. The body carries the filters of the view's `GET` (day view: `account_id`, `date`; range view: `filter` with `account_id`, `date_from`, `date_to`) plus `format` (`pdf`, `xlsx`) and `language` (FR-M23.06-11). As for every registry report, the caller also needs the RPT-03 view key `core.ledger.ledger.view` (FR-M23.06-03, FR-M23.06-06). The answer is a download link valid for `report.export_url_minutes` minutes (default 15) with the row count; the limits, refusals and file rules of FR-M23.06-09 and FR-M23.06-10 apply.

FR-M13.02-10. A cash count shall be online only and shall compute the book balance as the account's balance over all its lines dated on or before today, read while holding a row lock on the account (`SELECT … FOR UPDATE` on `accounts`), so that two counts of the same account are taken one after the other.

FR-M13.02-11. If the book balance at save differs from `book_balance_seen`, the server shall save nothing and return `VALIDATION_FAILED` (rule `book_changed`) with the new figure and MSG-M13.02-15.

FR-M13.02-12. A count with difference 0.00 shall be stored with status `matched` and no voucher. A count with a difference and `post_difference` on shall create, in the same transaction, a `cash_count` voucher dated today, numbered by the server (`CA-26-SRV0-…`), posted by `cash_count.v1` (BR-M13.02-05), and status `posted`. A count with a difference and `post_difference` off shall be stored with status `recorded` and no voucher.

FR-M13.02-13. A posted count's voucher shall be reversed only through M13.12 with `core.ledger.cashbook.reverse` and a reason; the count then shows `reversed`, and its difference is back in the books' figure.

FR-M13.02-14. Balances below zero shall be shown with a minus sign in red (BR-M13.01-01) and never hidden; the warning before a payment that takes an account below zero is given by the voucher forms (M13.12).

FR-M13.02-15. Data entry members shall pick payment accounts in forms through `core.ledger.account.view` (names only) and shall not see balances, the cashbook or cash counts.

FR-M13.02-16. The note helper of the cash count shall offer the values of the platform setting `cash_count.denominations` and shall compute the counted amount as Σ note × count; the user may type the amount instead.

**4. Business rules**

BR-M13.02-01. Kinds, parents and codes [PROPOSED] (from BR-M13.01-03):

| Kind | Template account | New accounts | Parent | Subtype | Most new accounts |
|---|---|---|---|---|---|
| `cash` | 1010 নগদ টাকা (system) | 1011–1019 | 1010 | `cash` | 9 |
| `bank` | 1020 ব্যাংক | 1021–1029 | 1020 | `bank` | 9 |
| `mobile_wallet` | 1030 বিকাশ, 1031 নগদ (Nagad) ওয়ালেট | 1032–1039 | 1030 | `mobile_wallet` | 8 |

Each account, parent or child, has its own balance; a parent's card shows its own balance and its children are listed under it with a group total. Example: on 02/12/2026 রহিম adds "ব্যাংক হিসাব (সঞ্চয়)", number ending 4521 → code 1021, parent 1020, subtype `bank`. A code is never reused, so after 1021 is archived the next bank account is 1022.

BR-M13.02-02. A bank account may show a credit balance (overdraft) and a cash box or wallet may show a negative balance when payments were entered but money received was not. The books never refuse such a balance; it is shown in red and is a reason to count (BR-M13.02-05) [PROPOSED, OI-118].

BR-M13.02-03. Day view example (storyline sample). Cash 1010 on 09/12/2026, as seen that evening. Opening ৳11,000.00 = ৳10,000.00 at the end of 30/11/2026 (the opening of M13.08, BR-M13.08-02) + ৳1,000.00 received from মতিন with IN-26-K7Q2-0001 on 05/12/2026 (M07.04).

| Time posted | Document | Description | In | Out | Balance |
|---|---|---|---|---|---|
| | Opening | | | | 11,000.00 |
| 11:20 | SL-26-K7Q2-0042 | বিক্রি: আমন ধান ৫ মণ (করিম মিয়া) | 4,000.00 | | 15,000.00 |
| 16:40 | EX-26-K7Q2-0003 | খরচ: সেচের পানি (মজিদ) | | 500.00 | 14,500.00 |
| | **Total and closing** | | **4,000.00** | **500.00** | **14,500.00** |

From 10/12/2026 the same day also shows the reversal of EX-26-K7Q2-0003 (in ৳500.00) and EX-26-SRV0-0003 (out ৳500.00), both made on 10/12/2026 and dated 09/12/2026 by the correction of M13.03; the day's totals become in ৳4,500.00 and out ৳1,000.00, and the closing stays ৳14,500.00.

BR-M13.02-04. "সব টাকা" example (storyline sample). On 10/12/2026 the payment-account entries are TR-26-K7Q2-0001 (৳2,000.00 from বিকাশ to নগদ, charge ৳37.00 from বিকাশ, M13.08), PU-26-K7Q2-0001 (purchase from জামাল, ৳2,000.00 paid in cash, M11.01), IN-26-K7Q2-0002 (old sacks, ৳300.00 in cash, M13.03) and LR-26-K7Q2-0001 (the loan of ৳30,000.00 from গ্রাম সমিতি less a fee of ৳300.00, ৳29,700.00 into cash, M13.05). The single-account views show বিকাশ out ৳2,037.00 (5,000.00 → 2,963.00), নগদ in ৳32,000.00 and out ৳2,000.00 (14,500.00 → 44,500.00), and the bank unchanged at 25,000.00. "সব টাকা" shows the transfer as one line "নিজের অ্যাকাউন্টে: বিকাশ থেকে নগদ ৳২,০০০.০০" with no effect, and the other lines with their effect: charge −37.00, purchase −2,000.00, income +300.00, loan +29,700.00. All money: 14,500.00 + 5,000.00 + 25,000.00 = 44,500.00 at the start of the day → 44,500.00 − 37.00 − 2,000.00 + 300.00 + 29,700.00 = 72,463.00 at the end (cash 44,500.00 + বিকাশ 2,963.00 + bank 25,000.00).

BR-M13.02-05. Cash count and posting rule `cash_count.v1` [PROPOSED-G4, OI-117]. Difference D = counted − book. D < 0 (short): Dr 5920 টাকা মেলানোর পার্থক্য / Cr the payment account, amount |D|. D > 0 (over): Dr the payment account / Cr 5920, amount D. Examples on cash 1010, book ৳14,500.00 at 20:10 on 09/12/2026 (BR-M13.02-03):

| Counted | D | Result | Entry | Debit total | Credit total |
|---|---|---|---|---|---|
| ৳14,500.00 (12 × ১০০০, 5 × ৫০০) | 0.00 | `matched`, no voucher | — | — | — |
| ৳14,450.00 (what-if) | −50.00 | `posted`, CA-26-SRV0-0001, reason "চা-নাস্তার খরচ লেখা হয়নি" | Dr 5920 ৳50.00 / Cr 1010 ৳50.00 | ৳50.00 | ৳50.00 |
| ৳14,520.00 (what-if) | +20.00 | `posted` | Dr 1010 ৳20.00 / Cr 5920 ৳20.00 | ৳20.00 | ৳20.00 |

The `cash_count` voucher has one `payment` line (the account, |D|) and one `account` line (5920, |D|, `side` = `debit` when short, `credit` when over, M13.12).

BR-M13.02-06. Account 5920 টাকা মেলানোর পার্থক্য / Cash count difference (type `expense`, subtype `expense`, system) is added to the farm chart [PROPOSED-G4, OI-117]. It never carries `operation_id`, so it is never production cost; it is also added to the exclusions of BR-M13.07-06 beside 5910.

BR-M13.02-07. Unsent estimate (what-if, not part of the storyline balances). On 09/12/2026 at 21:00 সেলিম's phone holds an unsent collection of ৳500.00 into 1010. His cashbook shows the ledger closing ৳14,500.00 (as of the last sync), the unsent line under "পাঠানো হয়নি", and "পাঠানো হয়নি এমন ১টি এন্ট্রি ধরলে আনুমানিক ৳১৫,০০০.০০".

BR-M13.02-08. A cash count is about "now": it is dated today and counts every line dated on or before today. An entry dated today that reaches the server after the count changes the book again; the next count shows it. A count is never made for a past day [PROPOSED].

**5. Ledger and stock effect**

Adding, renaming or archiving an account and viewing the cashbook post nothing. Only a posted cash count posts:

| Event | Debit | Credit | Example (totals) |
|---|---|---|---|
| Count short | 5920 Cash count difference | The payment account | BR-M13.02-05: ৳50.00 = ৳50.00 |
| Count over | The payment account | 5920 Cash count difference | BR-M13.02-05: ৳20.00 = ৳20.00 |
| Reversal of a posted count | Lines swapped, dated by BR-POST-04 | | ৳50.00 = ৳50.00 |

No stock effect.

**6. Status flow**

Payment accounts use `accounts.status` (Part 2b M13.01): `active` → `archived` (owner, balance 0.00) → `active` (owner restores).

Cash counts (`cash_counts.status`):

| From | To | Who | Condition | Side effects |
|---|---|---|---|---|
| (new) | `matched` | `core.ledger.cashbook.create` | D = 0.00 | None |
| (new) | `posted` | `core.ledger.cashbook.create` | D ≠ 0.00, post on, reason | `cash_count` voucher and its entry |
| (new) | `recorded` | `core.ledger.cashbook.create` | D ≠ 0.00, post off | None |
| `posted` | `reversed` | `core.ledger.cashbook.reverse` | Reason; through M13.12 | Reversal entry |

**7. Permissions** (§2.3 row "Money accounts, transfers, opening balances (M13.02, M13.08)": Owner V C E X R, Manager V C X R, Data entry —, Viewer V X)

| Key | Label (BN / EN) | Owner | Manager | Data entry | Viewer |
|---|---|---|---|---|---|
| `core.ledger.payment_account.create` | টাকার অ্যাকাউন্ট যোগ / Add payment accounts | ✓ | ✓ | — | — |
| `core.ledger.payment_account.update` | টাকার অ্যাকাউন্ট বদল ও বন্ধ / Edit and archive payment accounts | ✓ | — | — | — |
| `core.ledger.cashbook.create` | ক্যাশ মেলানো / Record a cash count | ✓ | ✓ | — | — |
| `core.ledger.cashbook.reverse` | ক্যাশ মেলানো বাতিল / Reverse a cash count | ✓ | ✓ | — | — |
| `core.ledger.cashbook.export` | ক্যাশবুক প্রিন্ট ও export / Print and export the cashbook | ✓ | ✓ | — | ✓ |

Balances, the cashbook and cash counts are read with `core.ledger.ledger.view` (Part 2b; Owner, Manager, Viewer). The account names in pickers need only `core.ledger.account.view` (all members).

**8. Messages**

| ID | Key | Bangla | English |
|---|---|---|---|
| MSG-M13.02-01 | `core.ledger.payment_account.created` | "{name}" যোগ হয়েছে (কোড {code})। এখন থেকে টাকা দেওয়া-নেওয়ায় এটি বাছা যাবে। | "{name}" was added (code {code}). It can now be picked for money in and out. |
| MSG-M13.02-02 | `core.ledger.payment_account.limit_reached` | এই ধরনের আর অ্যাকাউন্ট যোগ করা যাবে না (সর্বোচ্চ {max}টি)। বন্ধ করা অ্যাকাউন্টের কোডও আবার ব্যবহার হয় না। | No more accounts of this kind can be added (at most {max}). Codes of archived accounts are not reused. |
| MSG-M13.02-03 | `core.ledger.payment_account.name_taken` | "{name}" নামে একটি টাকার অ্যাকাউন্ট আগেই আছে। অন্য নাম দিন। | A payment account named "{name}" already exists. Choose another name. |
| MSG-M13.02-04 | `core.ledger.payment_account.archived` | "{name}" বন্ধ করা হয়েছে। এর পুরনো লেনদেন হিসাবে থেকে যাবে। | "{name}" was archived. Its past transactions stay in the books. |
| MSG-M13.02-05 | `core.ledger.cashbook.unsent_estimate` | পাঠানো হয়নি এমন {n}টি এন্ট্রি ধরলে আনুমানিক {amount} | Including {n} entries not yet sent: about {amount} |
| MSG-M13.02-06 | `core.ledger.cashbook.day_empty` | {date}-এ "{account}"-এ কোনো টাকা আসা-যাওয়া হয়নি | No money came in or went out of "{account}" on {date} |
| MSG-M13.02-07 | `core.ledger.cashbook.own_transfer` | নিজের অ্যাকাউন্টে: {from} থেকে {to} {amount} | Between own accounts: {amount} from {from} to {to} |
| MSG-M13.02-08 | `core.ledger.cashbook.count_matched` | গুনে মিলেছে: "{account}"-এ {amount} | The count matches: {amount} in "{account}" |
| MSG-M13.02-09 | `core.ledger.cashbook.count_short` | গুনে {difference} কম পাওয়া গেছে। আগে দেখুন কোনো খরচ বা দেওয়া টাকা লেখা বাকি আছে কিনা। | {difference} short. First check whether a payment or an expense is still to be entered. |
| MSG-M13.02-10 | `core.ledger.cashbook.count_over` | গুনে {difference} বেশি পাওয়া গেছে। কোনো পাওয়া টাকা লেখা বাকি আছে কিনা দেখুন। | {difference} over. Check whether money received is still to be entered. |
| MSG-M13.02-11 | `core.ledger.cashbook.count_posted` | পার্থক্য {difference} হিসাবে তোলা হলো ({number}) | The difference of {difference} was posted ({number}) |
| MSG-M13.02-12 | `core.ledger.cashbook.count_recorded` | গোনা লিখে রাখা হলো; পার্থক্য হিসাবে তোলা হয়নি | The count was recorded; the difference was not posted |
| MSG-M13.02-13 | `core.ledger.cashbook.count_send_first` | এই ফোনে {n}টি এন্ট্রি এখনো পাঠানো হয়নি। আগে পাঠান, না হলে পার্থক্য ভুল দেখাবে। | This phone has {n} entries not yet sent. Send them first, or the difference will be wrong. |
| MSG-M13.02-14 | `core.ledger.cashbook.count_reason_needed` | পার্থক্য হিসাবে তুলতে কারণ লিখুন (১০–২৫০ অক্ষর) | Give a reason (10–250 characters) to post the difference |
| MSG-M13.02-15 | `core.ledger.cashbook.count_book_changed` | গোনার মধ্যে নতুন এন্ট্রি এসেছে; হিসাবে এখন {book}। আবার মিলিয়ে দেখুন। | New entries arrived while you counted; the books now show {book}. Check again. |

Also used: MSG-M13.01-09 (archive with a balance), MSG-M13.01-10 (system account), MSG-M13.01-04 (phones that have not sent), MSG-M25.05-04 (older than the phone's history), MSG-M23.06-04 and MSG-M23.06-11 (export refused: too many rows, format not offered; FR-M23.06-09), `core.common.internet_required` (account form, cash count, export).

**9. Edge cases**

| Category | Case | Expected behaviour |
|---|---|---|
| Empty data | A new farm business | PG-A48 shows নগদ টাকা, ব্যাংক, বিকাশ and নগদ (Nagad) ওয়ালেট at ৳০.০০ and "মোট টাকা ৳০.০০"; a day without lines shows MSG-M13.02-06 |
| Empty data | Cash count saved with no amount and no notes | `core.validation.required` on the amount |
| Duplicates | The owner adds "বিকাশ (দোকান)" twice | The second gets MSG-M13.02-03; no second account |
| Duplicates | A double tap on "সংরক্ষণ" of a cash count on the web | One count (Idempotency-Key, FR-ID-04); the replay returns the stored count |
| Deleting a referenced record | The owner archives বিকাশ holding ৳2,963.00 | Refused with MSG-M13.01-09; an account with lines is never deleted |
| Cancellation | The user closes the cash count before saving | Nothing is saved; the preview changed nothing |
| Concurrency | Owner and manager count cash 1010 at the same moment | The account row lock serializes them; if the first posts a difference, the second sees a new book figure and gets MSG-M13.02-15 |
| Concurrency | The owner renames an account while a phone offline uses it in a payment | Vouchers refer to the account ID; the payment posts and shows the new name after the next pull |
| 7 days offline | A manager opens the cashbook after 7 days without internet | Figures as of the last sync with MSG-M13.01-11, unsent entries listed apart with MSG-M13.02-05; "ক্যাশ মেলান" shows `core.common.internet_required` |
| Module disabled | `core.sales` is switched off | Posted sales stay in the cashbook with their numbers and labels; the account list is unchanged (`core.ledger` is always on) |
| Permission removed | A Viewer loses `core.ledger.ledger.view` | After the config pull PG-A48 leaves the menu; API calls return `FORBIDDEN`; the phone clears the cached cashbook |
| Closed period | The cashbook of 28/11/2026 with lock date 30/11/2026 | Readable; a cash count is dated today, never in a locked period; the reversal of a count follows BR-POST-04 |
| Mixed digits | Amount counted "১৪,৫০০", notes "১২" × ১০০০ | 14500.00 and 12 (BR-TXT-03) |
| Very large values | 10 payment accounts and 5,000 lines in one month | The day and range views page 100 lines; "সব টাকা" for a month answers within 2 s at p95 using INDEX (`business_id`, `account_id`, `entry_date`) [PROPOSED, DISC-09] |
| Very large values | Counted ৳1,000,000,000,000.00 | Refused with `core.validation.max` (BR-NUM-03) |

**10. API**

```
GET   /businesses/{b}/accounts?filter[group]=payment&include=balance      core.ledger.account.view; balances need core.ledger.ledger.view (Part 2b)
POST  /businesses/{b}/payment-accounts                                     core.ledger.payment_account.create (online)
→ { "kind": "bank", "name_bn": "ব্যাংক হিসাব (সঞ্চয়)", "name_en": "Savings account", "number": "0012345678904521" }
← 201 { "id": "0193f3…a1021", "code": "1021", "parent_code": "1020", "subtype": "bank", "is_payment_account": true,
        "number_last4": "4521", "status": "active", "version": 1 }
PATCH /businesses/{b}/payment-accounts/{id}                                core.ledger.payment_account.update (owner)
→ { "name_bn": "ব্যাংক হিসাব (সঞ্চয়)", "status": "archived", "version": 1 }
← 422 VALIDATION_FAILED (rule `has_balance`) with MSG-M13.01-09 when the balance is not 0.00
GET   /businesses/{b}/cashbook?account_id=…a1010&date=2026-12-09           core.ledger.ledger.view
← 200 { "account": { "id": "…a1010", "code": "1010", "name_bn": "নগদ টাকা" }, "date": "2026-12-09",
        "opening_balance": "11000.00",
        "lines": [ { "entry_id": "…e42", "posted_at": "2026-12-09T11:20:00+06:00", "voucher_id": "…v42",
                     "voucher_number": "SL-26-K7Q2-0042", "voucher_type": "sale", "voucher_date": "2026-12-09",
                     "party": { "id": "…p12", "name": "করিম মিয়া" }, "description": "বিক্রি: আমন ধান ৫ মণ",
                     "money_in": "4000.00", "money_out": "0.00", "running_balance": "15000.00",
                     "posted_late": false, "own_transfer": false },
                   { "entry_id": "…e63", "posted_at": "2026-12-09T16:40:00+06:00", "voucher_id": "…v63",
                     "voucher_number": "EX-26-K7Q2-0003", "voucher_type": "expense", "voucher_date": "2026-12-09",
                     "party": { "id": "…p81", "name": "মজিদ" }, "description": "খরচ: সেচের পানি",
                     "money_in": "0.00", "money_out": "500.00", "running_balance": "14500.00",
                     "posted_late": false, "own_transfer": false } ],
        "total_in": "4000.00", "total_out": "500.00", "closing_balance": "14500.00",
        "counts": [ { "id": "…k01", "counted_amount": "14500.00", "difference": "0.00", "status": "matched" } ] }
GET   /businesses/{b}/cashbook?filter[account_id]=all&filter[date_from]=2026-12-10&filter[date_to]=2026-12-16&limit=100&cursor=   core.ledger.ledger.view
POST  /businesses/{b}/cashbook/export          core.ledger.cashbook.export + core.ledger.ledger.view (online; the export call of FR-M23.06-09)
→ { "account_id": "…a1010", "date": "2026-12-09", "format": "pdf", "language": "bn" }          (day view, sent at 20:00 on 09/12/2026)
← 200 { "url": "https://…/exports/…/cashbook-2026-12-09.pdf", "expires_at": "2026-12-09T20:15:00+06:00", "rows": 2,
        "file_name": "cashbook-2026-12-09.pdf" }
→ { "filter": { "account_id": "all", "date_from": "2026-12-10", "date_to": "2026-12-16" }, "format": "xlsx", "language": "bn" }   (range view)
← 200 the same keys, with "file_name": "cashbook-2026-12-10-2026-12-16.xlsx"
GET   /businesses/{b}/cash-counts/preview?account_id=…a1010                 core.ledger.cashbook.create
← 200 { "account_id": "…a1010", "book_balance": "14500.00", "as_of": "2026-12-09T20:10:00+06:00",
        "unsynced_devices": [ { "device_code": "M3XR", "member_name": "সেলিম", "last_push_at": "2026-12-08T18:00:00+06:00" } ] }
POST  /businesses/{b}/cash-counts                                          core.ledger.cashbook.create (online)
→ { "id": "0193f9…k01", "account_id": "…a1010", "counted_amount": "14500.00", "book_balance_seen": "14500.00",
    "breakdown": [ { "note": 1000, "count": 12 }, { "note": 500, "count": 5 } ],
    "post_difference": false, "reason": null }
← 201 { "id": "0193f9…k01", "book_balance": "14500.00", "difference": "0.00", "status": "matched", "voucher": null }
← 422 VALIDATION_FAILED (rule `book_changed`) with { "book_balance": "14520.00" } and MSG-M13.02-15
GET   /businesses/{b}/cash-counts?filter[account_id]=…a1010&limit=25&cursor=        core.ledger.ledger.view
POST  /businesses/{b}/vouchers/{id}/reverse                                 core.ledger.cashbook.reverse (type `cash_count`, M13.12)
Errors: VALIDATION_FAILED (export also: rules `too_many_rows`, `format_not_allowed`), VERSION_CONFLICT, FORBIDDEN, INVALID_TRANSITION (count already reversed), BUSINESS_SUSPENDED, RATE_LIMITED (export)
```

Sync: `account` stays pull-only (Part 3a M25.05; payment accounts are made online); new pull-only entity `cash_count` (end of this part); `voucher` type `cash_count` is pull-only.

**11. Audit events:** `core.ledger.payment_account.created`, `.updated` (name, number changed: masked), `.archived`, `.restored`, `.number_viewed`; `core.ledger.cash_count.saved` (account, book, counted, difference, status, voucher ID), `core.ledger.cash_count.reversed` (reason); `core.ledger.cashbook.exported` (account, day or range, format, row count; no amounts, BR-M23.06-04 rule 10).

**12. AI:** No. AI entry (M36.02, Part 5) never creates payment accounts or cash counts.

**13. Acceptance criteria**

AC-M13.02-01. Given business "রহিম খামার" on 02/12/2026, when the owner adds the bank account "ব্যাংক হিসাব (সঞ্চয়)" with a number ending 4521, then account 1021 with parent 1020, subtype `bank` and `is_payment_account = true` exists, the number is stored encrypted, PG-A48 shows "•••• ৪৫২১", and phones receive the account in their next pull.

AC-M13.02-02 (negative). Given বিকাশ (1030) holds ৳2,963.00, when the owner archives it, then `VALIDATION_FAILED` with rule `has_balance` and MSG-M13.01-09 is returned and the account stays `active`.

AC-M13.02-03. Given cash 1010 opens 09/12/2026 at ৳11,000.00, SL-26-K7Q2-0042 received ৳4,000.00 in cash and EX-26-K7Q2-0003 paid ৳500.00 in cash, when রহিম opens the cashbook of 1010 for 09/12/2026 that evening, then the opening is ৳11,000.00, one line in ৳4,000.00 and one line out ৳500.00 are shown, and the closing is ৳14,500.00.

AC-M13.02-04 (offline). Given সেলিম's phone is offline with an unsent collection of ৳500.00 into 1010, when he opens the cashbook of 09/12/2026, then the closing ৳14,500.00 as of the last sync, the unsent line under "পাঠানো হয়নি" and "আনুমানিক ৳১৫,০০০.০০" are shown, and "ক্যাশ মেলান" shows `core.common.internet_required`.

AC-M13.02-05. Given the book balance of 1010 is ৳14,500.00, when রহিম saves a count of ৳14,500.00, then a `matched` count with no voucher exists; and given instead a count of ৳14,450.00 with the reason "চা-নাস্তার খরচ লেখা হয়নি" and "পার্থক্য হিসাবে তুলুন" on, then CA-26-SRV0-0001 posts Dr 5920 ৳50.00 / Cr 1010 ৳50.00 and the cashbook closes at ৳14,450.00.

AC-M13.02-06 (concurrency). Given owner and manager both previewed 1010 at ৳14,500.00, when the owner posts a count of ৳14,520.00 and then the manager saves a count of ৳14,500.00 with `book_balance_seen` ৳14,500.00, then the manager gets `VALIDATION_FAILED` with rule `book_changed` and MSG-M13.02-15 showing ৳14,520.00, and only the owner's count exists.

AC-M13.02-07 (negative). Given a member with the Data entry role, when the member calls `GET /businesses/{b}/cashbook`, then `FORBIDDEN` is returned; PG-A48 is not in the member's menu, and the sale form still lists নগদ টাকা and বিকাশ by name.

---

### M13.03 · Income and expense, linked to a crop cycle, an asset or another source

**M13.03 · Income and expense, linked to a crop cycle, an asset or another source · MS3 · Core · M13 (`core.ledger`) · depends on M13.12, M13.11, M13.01, M04.04, M41.01, M41.03, M33.01, M34.01, M25.03, M05.03, the party form of M10.01 · tables `vouchers`, `voucher_lines` (types `expense` and `income`), `accounts` (categories, `is_category`), `schedule_occurrences` (`done_voucher_id`, new), `attachments`, `party_balances` · entity types `voucher/expense`, `voucher/income`**

**1. Description and user story**

Much of a farm's money is neither a sale, a purchase nor a wage: diesel for the tiller, a repair, irrigation water bought from a pump owner, a van to carry paddy home, lease rent, a bank or bKash charge, old sacks sold, grass sold to a neighbour. This feature records such money as an expense (খরচ, `EX`) or an income (আয়, `IN`) voucher with one or more categories (খাত, M04.04), the money paid or received now, the part left unpaid with a party, and two optional tags:

- **Crop cycle** (`operation_id`): the amount counts in that crop's cost or income (BR-M13.07-06), so crop-wise cost (M08.04) and crop profit (M13.06) include it.
- **Asset** (`asset_id`): a plot, a machine or a store, so the asset's profit (M33.02) includes it. With a cycle and no asset, the cycle's plot is filled in by the posting service (FR-M13.11-10).

Without tags the amount is a cost or income of the whole farm.

The feature generalises the `expense.v1` and `income.v1` rules that Part 3b built for hired machines (M07.04): the same rules now take any category lines chosen by the user. It runs on the universal voucher engine (M13.12) and the posting service (M13.11). It does not replace the purpose-built forms: inputs kept in stock are bought with M11.01, wages of recorded workers come from attendance (M07.02), crop from the store is sold with M12.01, and loans, owner money and transfers have their own types (M13.05, M13.09, M13.08). The form shows a hint, never a block, when a category suggests one of those forms (BR-M13.03-02).

As a farmer, I want to note that I bought irrigation water for my potato plot and still owe part of it, so that the potato carries the cost and I know what I owe. Example (sample): on 09/12/2026 রহিম records ৳1,500.00 of irrigation water from মজিদ (pump owner, sample party `…p81`) for CC-26-K7Q2-0007, pays ৳500.00 in cash and owes ৳1,000.00.

As a farmer who owns a power tiller, I want its diesel and repairs entered against the machine, and against the crop when the diesel was for one crop, so that I see both what the crop cost and whether the machine pays (OI-87). Example (sample): on 12/12/2026 রহিম buys diesel for ৳550.00 to till PL-001 with MC-001 for the সরিষা cycle CC-26-K7Q2-0010.

As a farmer who rents land, I want to pay the yearly rent straight from its reminder, so that the plot's profit includes the rent and the reminder stops. Example (sample): on 01/07/2027 রহিম pays ৳13,000.00 for PL-002 from the reminder of its `lease_due` schedule (BR-M05.03-03).

**2. Input fields** (PG-A46 and PG-W15. The voucher-wide rules — client UUID, number, date, lock date, payment lines, reverse and "ঠিক করুন" — are those of M13.12; this table lists what the expense and income form shows.)

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `voucher_type` | খরচ না আয় / Expense or income | segmented | Y | `expense`, `income`; cannot change after saving | `expense` from the "খরচ" quick entry; `income` from "+ আয়" | — | `vouchers.voucher_type` | Y |
| `voucher_date` | তারিখ / Date | date | Y | Not after today (BR-DATE-01); lock date by channel (BR-M13.11-04) | Today (Asia/Dhaka) | — | `vouchers.voucher_date` | Y |
| `lines[].account_id` | খাত / Category | category picker with "নতুন খাত" (M04.04) | Y (1–20 lines, `voucher.expense_max_lines`) | An active account with `is_category` of the business, of type `expense` for an expense and `income` for an income (MSG-M13.03-05); archived ones not offered (BR-M13.03-01) | The category last used by this user for this type [PROPOSED]; 5170 from a lease reminder | — | `voucher_lines.account_id` (`line_kind` `account`) | Y |
| `lines[].amount` | টাকা / Amount | money | Y | 0.01–999,999,999,999.99 (BR-NUM-03); the total of all lines too | — | — | `voucher_lines.amount`; Σ = `vouchers.subtotal` = `total` | Y |
| `lines[].description` | কী বাবদ / For what | text | N | ≤ 200 characters | — | — | `voucher_lines.description` | Y |
| `operation_id` | কোন ফসলের চক্র / Crop cycle | picker | N | An operation of the business; online not `completed` or `abandoned` (FR-M41.01-06, MSG-M41.01-05); shown only when `agri.crop_cycle` is on | The cycle the form was opened from | — | `vouchers.operation_id`; per line `voucher_lines.operation_id` when "প্রতি খাতে আলাদা" is on | Y |
| `asset_id` | কোন জমি, যন্ত্র বা গুদাম / Plot, machine or store | picker | N | An active asset of the business (M33.01). With a cycle chosen, only a machine may be picked; the plot comes from the cycle (MSG-M13.03-16); shown only when `core.asset` is on | The asset the form was opened from; the plot from a lease reminder | — | `vouchers.asset_id`; per line `voucher_lines.asset_id` | Y |
| `party_id` | কাকে দিলেন বা কার কাছ থেকে / Paid to or received from | party picker with quick add (M10.01) | Y when anything is left unpaid (MSG-M13.03-03); otherwise N | An active party of the business | From a lease reminder: the schedule's party | — | `vouchers.party_id`; the due line's `party_id` | Y |
| `payments[].account_id` | কোথা থেকে বা কোথায় / From or into | payment-account picker | Y when the amount paid or received is above 0.00 | An active account with `is_payment_account` (cash, bank, mobile wallet; M13.02); 0–3 payment lines; no set-off lines on these types (BR-M13.03-01) | 1010 নগদ টাকা | — | `voucher_lines.account_id` (`line_kind` `payment`) | Y |
| `payments[].amount` | এখন দেওয়া বা পাওয়া / Paid or received now | money | Y per payment line | Σ payment lines from 0.00 to the total (MSG-M13.03-04) | The total (paid in full) [PROPOSED] | — | `voucher_lines.amount`; Σ = `vouchers.paid_total` | Y |
| `due_total` | বাকি / Left unpaid | money, read only | — | Server computed: total − paid; a client value is `VALIDATION_FAILED` with rule `server_computed` | — | — | `vouchers.due_total` (generated) | Y |
| `schedule_occurrence_id` | — (from "টাকা দিন") | system | N | A `pending` or `missed` occurrence of a `lease_due` schedule of the business (BR-M13.03-09) | Set when the form is opened from the occurrence | One voucher per occurrence | `schedule_occurrences.done_voucher_id` (new) | Y |
| `meta.receipt_no` | রসিদ নম্বর / Receipt no. | text | N | ≤ 40 characters (new field definition) | — | — | `vouchers.meta.receipt_no` | Y |
| `notes` | মন্তব্য / Note | text | N | ≤ 500 characters | — | — | `vouchers.notes` | Y |
| `files[]` | ছবি / Photos | photo | N | 0–5 per voucher (M34.01) | — | — | `attachments` (`owner_type` `voucher`) | Y |
| `voucher_id`, `number` | — | system | Y | Client UUID (FR-ID-01); `EX-` or `IN-` + FY + device + sequence (§3.0.10); web `SRV0` | Generated when the form opens | Business | `vouchers.id`, `vouchers.number` | Y |

**3. Workflow and functional requirements**

Record (PG-A46). The form opens from the quick entry "খরচ", from "লেনদেন" → "+ আয়", from "খরচ লিখুন" or "আয় লিখুন" on a cycle (PG-A22), plot (PG-A19) or machine (PG-A28) detail, and from "টাকা দিন" on a lease reminder (NTF-18) or its occurrence.

1. The user picks খরচ or আয়, then the category, the amount and, if wanted, a note.
2. "আরও খাত" adds a line (for example a repair and the van that carried the machine). "প্রতি খাতে আলাদা" lets each line carry its own cycle or asset.
3. The user tags a cycle and/or an asset. The form shows where the amount goes: MSG-M13.03-09 with a cycle; MSG-M13.03-10 with no tag.
4. "কত দিলেন" (or "কত পেলেন") defaults to the total from 1010. The user may lower it or split it over a second account. If anything is left unpaid, the party becomes required and the due is shown.
5. Hints appear for categories that have a purpose-built form (BR-M13.03-02).
6. Before saving, the phone runs the look-alike check of M25.03 (FR-M13.03-12).
7. Save (offline allowed) sends one op. The server, in one transaction: writes the voucher and lines through M13.12, posts it (M13.11), adds the party's role when a due is posted (FR-M13.03-04), and marks a lease occurrence `done` (FR-M13.03-10).

List and detail. The app lists expenses and incomes on PG-A47 filtered to these two types (M13.12), with totals by category. The web page PG-W15 shows the same as a table with filters (dates, type, category, cycle, asset, party, payment account), totals by category and export. A voucher detail offers "ঠিক করুন" and "বাতিল" (M13.12) to holders of the reverse key; a voucher linked to an activity sends the user to the activity instead (MSG-M13.12-14).

FR-M13.03-01. Expense and income shall be vouchers of type `expense` (`EX`) and `income` (`IN`) created through the universal voucher service (M13.12): 1–20 `account` lines and 0–3 `payment` lines; no item, charge or set-off lines; `discount_total` = 0.00 (no discount on these types) [PROPOSED].

FR-M13.03-02. The category picker shall offer the active `is_category` accounts of the voucher's type, in template order and then by name, including the business's own categories (codes 5300–5899 and 4100–4899, M04.04). System accounts that are not categories (for example 5175, 5230, 5240, 5910, 4900, 5010, 5900) shall never be offered (BR-M13.03-01).

FR-M13.03-03. The server shall compute every amount: `subtotal` = `total` = Σ `account` lines; `paid_total` = Σ `payment` lines, from 0.00 to `total`; `due_total` = `total` − `paid_total`. A request that sends `subtotal`, `total`, `paid_total` or `due_total` shall be refused with `VALIDATION_FAILED`, rule `server_computed`. A total above ৳999,999,999,999.99 shall be refused (BR-NUM-03).

FR-M13.03-04. When `due_total` > 0.00 the voucher shall have a party (MSG-M13.03-03). The due shall post to 2010 Payable (expense) or 1100 Receivable (income) with that party. In the same transaction the party shall get the role `supplier` (expense) or `customer` (income) if it lacks it [PROPOSED]. A voucher paid in full adds no role. Paying the due later is "টাকা দিলাম" (M11.02); collecting it is "টাকা পেলাম" (M12.02).

FR-M13.03-05. A cycle tag shall be an operation of the business. Online, a cycle in `completed` or `abandoned` shall be refused with MSG-M41.01-05; through sync the voucher shall be accepted and flagged `closed_operation` (FR-M41.01-06, OI-72) with MSG-M41.01-06. A `planned` cycle shall accept the voucher; the voucher shall not change the cycle's status, because automatic start runs only on activities (M41.01).

FR-M13.03-06. An asset tag shall be an asset of the business. Online it shall be active; through sync an archived asset shall be accepted. With a cycle on the same line, the asset may only be a machine (rule `asset_conflicts_cycle`, MSG-M13.03-16): the plot comes from the cycle (FR-M13.11-10). A machine on a line with a cycle is stored as the line's `asset_id` instead of the fill; the line counts for the crop's cost and the machine's costs, and for the cycle's plot through the plot key of M33.02, which is read from the cycle (BR-M33.02-01).

FR-M13.03-07. With "প্রতি খাতে আলাদা" on, each `account` line shall carry its own `operation_id` and `asset_id`, which override the header values (Part 1 `voucher_lines`). Payment, payable and receivable lines shall carry no cycle and no asset (BR-M07.04-10).

FR-M13.03-08. The voucher shall post with `expense.v1` or `income.v1` [PROPOSED-G4] as generalised in BR-M13.03-03. The rule versions stay `v1`: a voucher with one category line and at most one payment line, as M07.04 makes, gives exactly the lines of BR-M07.04-04 and BR-M07.04-05.

FR-M13.03-09. The form shall show a non-blocking hint for categories that have a purpose-built form (BR-M13.03-02). The server shall never refuse a voucher because of such a category.

FR-M13.03-10. A voucher created from a `lease_due` occurrence shall carry `schedule_occurrence_id`. Online, the occurrence shall be `pending` or `missed`, and saving shall set it `done` with `done_voucher_id` in the same transaction. Through sync, an occurrence already `done` shall not block the voucher: the money was paid. The voucher shall be saved, flagged `occurrence_taken`, and the owner shown MSG-M13.03-12 (BR-M13.03-09).

FR-M13.03-11. Reversing a voucher that fulfilled an occurrence shall clear `done_voucher_id` and set the occurrence back to `pending`, or to `missed` when its date plus 3 days has passed (FR-M41.03-04), in the reversal's transaction. "ঠিক করুন" moves the occurrence to the new voucher.

FR-M13.03-12. The look-alike rule of M25.03 (BR-M25.03-04) shall apply: same type, same party or same cycle, same total and same date. A match is saved and flagged `possible_duplicate`, never refused. Vouchers without both party and cycle are not compared (BR-M25.03-05).

FR-M13.03-13. Reverse and "ঠিক করুন" shall follow M13.12 with the keys `core.ledger.expense.reverse` or `core.ledger.income.reverse` and a reason of 10–250 characters (MSG-M13.11-04). Reversal dates follow BR-POST-04. A voucher with `activity_id` set (for example the hired machine of M07.04) shall be refused here with `INVALID_TRANSITION` and MSG-M13.12-14; it changes only through its activity (M41.02).

FR-M13.03-14. An online entry dated on or before the lock date shall be refused with `PERIOD_LOCKED` (`core.ledger.period_locked`). An entry made offline shall be posted the day after the lock date, flagged `posted_late`, and the voucher shall keep its own date (BR-POST-08, MSG-M13.11-01).

FR-M13.03-15. The list shall show date, number, type, categories, cycle, asset, party, total, paid and due, newest first, with totals by category for the filter. Export as CSV or PDF shall be offered on PG-W15 to holders of `core.ledger.expense.export` or `core.ledger.income.export`, for the types the user may export; export is online only (`core.common.internet_required`).

FR-M13.03-16. Cost figures in the cycle preview (MSG-M13.03-09) shall show only the category and cycle, never the cycle's cost to date, to users without `core.ledger.ledger.view` (OI-80 convention of Part 3b).

FR-M13.03-17. Photos shall follow M34.01 (`files[]`, 0–5, uploaded later through the queue). A voucher shall be saved and posted without waiting for its photos.

**4. Business rules**

BR-M13.03-01. What the two types may hold [PROPOSED]:

| Item | Expense (`EX`) | Income (`IN`) |
|---|---|---|
| Category lines | `is_category` accounts of type `expense` (5100–5290 categories and 5300–5899) | `is_category` accounts of type `income` (4010, 4020, 4030, 4090 and 4100–4899) |
| Never offered | 5175, 5230, 5240, 5910 (their own features: M08.05, M09.02), 5010, 5900 | 4900 Sales returns (M12.03) |
| Payment lines | 0–3, payment accounts only | 0–3, payment accounts only |
| Due | Cr 2010 with the party | Dr 1100 with the party |
| Not allowed | Item, charge and set-off lines; discount | Same |

A bank or bKash fee paid with an expense is entered as its own category line (5220 ব্যাংক ও মোবাইল চার্জ), not as a charge line, because Part 1 gives these types only `account` and `payment` lines.

BR-M13.03-02. Which form for what [PROPOSED]:

| What happened | Use | Hint on PG-A46 when the category is chosen |
|---|---|---|
| Seed, fertilizer, pesticide or fuel kept in stock | Purchase (M11.01), then input use (M06.03) | 5100, 5110, 5120, 5180: MSG-M13.03-06 |
| Bought and used at once on one crop (a ৳300.00 spray bought at the field) | This form, with the cycle | Same hint; saving is allowed |
| Wages of workers whose dues are kept | Attendance (M07.02) | 5140: MSG-M13.03-07 |
| Crop sold from the store | Sale (M12.01) | 4010: MSG-M13.03-08 |
| Crop sold standing in the field before harvest | This form: income 4010 with the cycle | Same hint; saving is allowed |
| Hired machine or machine hired out | Machine use (M07.04) | — (the voucher is linked to the activity) |
| Loan, দাদন, owner money, transfer | M13.05, M13.09, M13.08 | — (not categories) |

BR-M13.03-03. Posting rules, generalised [PROPOSED-G4]:

| Rule | Debit | Credit | Dimensions |
|---|---|---|---|
| `expense.v1` | Each `account` line: its category, its amount | Each `payment` line: its account, its amount; 2010 Payable with the voucher's party for `due_total` | Category lines: the line's `operation_id` and `asset_id` (header values when the line has none; asset filled from the cycle when empty, FR-M13.11-10). Other lines: none |
| `income.v1` | Each `payment` line: its account, its amount; 1100 Receivable with the voucher's party for `due_total` | Each `account` line: its category, its amount | Same |

Lines of the same account and the same dimensions are summed; a line of ৳0.00 is never written (FR-M13.11-05). Debit total = credit total = `total` of the voucher.

BR-M13.03-04. Expense on a crop with part left unpaid (sample). On 09/12/2026 রহিম records irrigation water for CC-26-K7Q2-0007 bought from মজিদ: ৳1,500.00, ৳500.00 paid from 1010, receipt "12". Voucher EX-26-K7Q2-0003 (total ৳1,500.00, paid ৳500.00, due ৳1,000.00). মজিদ gets the role `supplier`.

| Line | Account | Debit | Credit | Dimensions |
|---|---|---|---|---|
| 1 | 5130 সেচ | 1,500.00 | | `operation_id` CC-26-K7Q2-0007; `asset_id` PL-002 (filled from the cycle) |
| 2 | 1010 নগদ টাকা | | 500.00 | — |
| 3 | 2010 দেনা | | 1,000.00 | `party_id` মজিদ |
| Total | | 1,500.00 | 1,500.00 | |

The potato's production cost rises by ৳1,500.00 (BR-M13.07-06). PG-A46 showed "'আলু ২০২৬'-এর খরচে যোগ হবে · খাত 'সেচ'" (MSG-M13.03-09).

BR-M13.03-05. Correction with "ঠিক করুন" (sample). On 10/12/2026 সেলিম sees মজিদ's bill: the water cost ৳1,800.00, not ৳1,500.00. On the web he uses "ঠিক করুন" on EX-26-K7Q2-0003 with the reason "বিলে ১,৮০০ টাকা লেখা আছে". The lock date is 30/11/2026, so the reversal is dated 09/12/2026, the original date (BR-POST-04). The new voucher EX-26-SRV0-0003 is dated 09/12/2026 with `ref_voucher_id` = EX-26-K7Q2-0003. Both entries are posted in one transaction (M13.12).

Reversal of EX-26-K7Q2-0003:

| Account | Debit | Credit |
|---|---|---|
| 1010 নগদ টাকা | 500.00 | |
| 2010 দেনা (মজিদ) | 1,000.00 | |
| 5130 সেচ (CC-26-K7Q2-0007, PL-002) | | 1,500.00 |
| Total | 1,500.00 | 1,500.00 |

New EX-26-SRV0-0003 (total ৳1,800.00, paid ৳500.00, due ৳1,300.00):

| Account | Debit | Credit |
|---|---|---|
| 5130 সেচ (CC-26-K7Q2-0007, PL-002) | 1,800.00 | |
| 1010 নগদ টাকা | | 500.00 |
| 2010 দেনা (মজিদ) | | 1,300.00 |
| Total | 1,800.00 | 1,800.00 |

Net effect: irrigation cost +৳300.00 and owed to মজিদ +৳300.00; cash unchanged. মজিদ's `party_balances` row for 2010: debit ৳1,000.00, credit ৳2,300.00, balance −৳1,300.00 (owed by the farm).

BR-M13.03-06. Own machine on a crop (sample) [PROPOSED-G4, OI-87]. On 12/12/2026 রহিম buys diesel for ৳550.00 in cash for MC-001, which tills PL-001 for CC-26-K7Q2-0010. He tags the cycle and the machine. Voucher EX-26-K7Q2-0004:

| Line | Account | Debit | Credit | Dimensions |
|---|---|---|---|---|
| 1 | 5180 জ্বালানি | 550.00 | | `operation_id` CC-26-K7Q2-0010; `asset_id` MC-001 (overrides the fill from the cycle) |
| 2 | 1010 নগদ টাকা | | 550.00 | — |
| Total | | 550.00 | 550.00 | |

The সরিষা cycle's cost rises by ৳550.00 and MC-001's costs (M33.02) by ৳550.00. PL-001's profit also includes the line, through the cycle (BR-M33.02-01); the plot view and the machine view overlap and are never added together (M33.02). The cycle stays in its status (FR-M13.03-05). Whether a crop should instead be charged an internal hire for own machines stays open (OI-87).

BR-M13.03-07. Several categories on one asset, no crop (sample). On 18/12/2026 MC-001 is repaired: ৳1,200.00 for the mechanic and ৳150.00 for the van that carried the tiller to the workshop, both paid from 1030 bKash. Voucher EX-26-K7Q2-0005 with header asset MC-001:

| Line | Account | Debit | Credit | Dimensions |
|---|---|---|---|---|
| 1 | 5190 মেরামত | 1,200.00 | | `asset_id` MC-001 |
| 2 | 5200 পরিবহন | 150.00 | | `asset_id` MC-001 |
| 3 | 1030 বিকাশ | | 1,350.00 | — |
| Total | | 1,350.00 | 1,350.00 | |

No party: the voucher is paid in full and the mechanic was not entered.

BR-M13.03-08. Lease rent from the reminder (what-if after the December 2026 storyline; it changes none of its balances) [PROPOSED-G4, OI-76]. PL-002 was renewed on 20/06/2027 at ৳13,000.00 a year in advance (BR-M05.03-03), so its `lease_due` occurrence of 01/07/2027 shows ৳13,000.00 for করিম মিয়া. On 01/07/2027 রহিম taps "টাকা দিন" on NTF-18. The form opens with 5170 জমির লিজ, ৳13,000.00, party করিম মিয়া and asset PL-002. He pays ৳10,000.00 in cash and ৳3,000.00 by bKash. Voucher EX-27-K7Q2-0001 (the first expense of FY 2027–28 on this phone, §3.0.10):

| Line | Account | Debit | Credit | Dimensions |
|---|---|---|---|---|
| 1 | 5170 জমির লিজ | 13,000.00 | | `asset_id` PL-002; no `operation_id` |
| 2 | 1010 নগদ টাকা | | 10,000.00 | — |
| 3 | 1030 বিকাশ | | 3,000.00 | — |
| Total | | 13,000.00 | 13,000.00 | |

In the same transaction the occurrence becomes `done` with `done_voucher_id` = EX-27-K7Q2-0001, and reminders for it stop. The rent is in PL-002's profit (M33.02) but in no crop's cost, because no cycle was tagged. Whether yearly rent paid in advance should be spread over the crops of the year, or held as prepaid, stays open (OI-76). The user may tag one cycle, and then the whole rent counts for that crop. করিম মিয়া gets no new role: nothing is owed.

BR-M13.03-09. Occurrence rules. One voucher fulfils at most one occurrence and an occurrence at most one voucher (UNIQUE `done_voucher_id`; CHECK that `done_activity_id` and `done_voucher_id` are not both set). The occurrence's amount is a default: paying less leaves the occurrence `done` [PROPOSED]; the user records the rest as a second expense, or leaves a due with the party. An offline payment of an occurrence that another member already marked "হয়ে গেছে" is saved and flagged `occurrence_taken` (FR-M13.03-10), because a real payment is never refused.

BR-M13.03-10. Income (samples).

(a) Small farm income, no tags. On 10/12/2026 রহিম sells old sacks for ৳300.00 in cash. Voucher IN-26-K7Q2-0002:

| Account | Debit | Credit |
|---|---|---|
| 1010 নগদ টাকা | 300.00 | |
| 4090 অন্যান্য আয় | | 300.00 |
| Total | 300.00 | 300.00 |

(b) Income from a plot, on credit. On 14/12/2026 মতিন cuts grass on PL-004 for his cattle for ৳400.00, to be paid later. Voucher IN-26-K7Q2-0003 (total ৳400.00, received ৳0.00, due ৳400.00):

| Account | Debit | Credit | Dimensions |
|---|---|---|---|
| 1100 পাওনা (মতিন) | 400.00 | | `party_id` মতিন |
| 4090 অন্যান্য আয় | | 400.00 | `asset_id` PL-004 |
| Total | 400.00 | 400.00 | |

মতিন already has the role `customer` (M07.04). His `party_balances` row for 1100 becomes ৳900.00: ৳500.00 from IN-26-K7Q2-0001 of 05/12/2026 and ৳400.00 from this voucher.

BR-M13.03-11. Lock date (samples; lock date 30/11/2026, set on 07/12/2026).

(a) Online. On 09/12/2026 a manager enters an expense dated 28/11/2026 on the web: `PERIOD_LOCKED`. The first year's rent of PL-002, paid on 01/07/2026 before the app was used (BR-M05.03-02), cannot be entered online either; how rent paid before the books started should reach the plot is part of OI-76.

(b) Offline (what-if, not part of the storyline balances: the real cash at the end of 30/11/2026 is the opening figure of M13.08, ৳10,000.00, which would already include a fare paid in November). On 06/12/2026, with no internet, সেলিম records on his phone (M3XR) the van fare of ৳200.00 he paid on 27/11/2026 to carry the borga paddy from "মাঠ" to "বাড়ি" (M08.03), tagged CC-26-K7Q2-0005. The phone last sent its entries on 05/12/2026 (BR-M13.01-07) and next sends them on 09/12/2026, after the lock date was set. EX-26-M3XR-0001 keeps the date 27/11/2026; its entry is dated 01/12/2026 with `posted_late` and MSG-M13.11-01:

| Account | Debit | Credit | Dimensions |
|---|---|---|---|
| 5200 পরিবহন | 200.00 | | `operation_id` CC-26-K7Q2-0005; `asset_id` PL-003 (filled) |
| 1010 নগদ টাকা | | 200.00 | — |
| Total | 200.00 | 200.00 | |

BR-M13.03-12. Refund of an earlier expense [PROPOSED, OI-120]. If the original is dated after the lock date, the user uses "ঠিক করুন" with the lower amount. If it is dated on or before the lock date, the refund is entered as an income on 4090 অন্যান্য আয় with the same tags and the note "খরচ ফেরত"; the closed period is never changed. Whether R1 should instead allow a negative line on the original expense category stays open.

**5. Ledger and stock effect**

- **Expense:** `expense.v1`. Dr each category line with its cycle and asset; Cr the payment accounts for the amount paid; Cr 2010 Payable with the party for the rest (BR-M13.03-04, -06, -07, -08).
- **Income:** `income.v1`. Dr the payment accounts for the amount received; Dr 1100 Receivable with the party for the rest; Cr each category line with its tags (BR-M13.03-10).
- **Correction and cancel:** a reversal with every line swapped, dated by BR-POST-04, and for "ঠিক করুন" a new voucher in the same transaction (BR-M13.03-05).
- **Stock:** none. An expense for an input never moves stock (BR-M13.03-02).

All examples above balance with their totals shown. Both rules wait for gate G4 (OI-04).

**6. Status flow**

Voucher (`vouchers.status`, M13.12):

| From | To | Who | Condition | Side effects |
|---|---|---|---|---|
| (new) | `posted` | `core.ledger.expense.create` or `core.ledger.income.create` | Valid; online: after the lock date and the cycle not final | Entry posted; party role added when a due is posted; occurrence `done` if linked |
| `posted` | `reversed` | `core.ledger.expense.reverse` or `core.ledger.income.reverse` | Reason 10–250 characters; no `activity_id` | Reversal posted; occurrence back to `pending` or `missed` (FR-M13.03-11) |
| `posted` | `reversed` + new `posted` ("ঠিক করুন") | Same reverse key | Same | Reversal and new voucher in one transaction; occurrence moves to the new voucher |

`lease_due` occurrence (`schedule_occurrences.status`, M41.03): `pending` or `missed` → `done` (voucher saved) → `pending` or `missed` (voucher reversed).

**7. Permissions** (module `core.ledger`; Part 1 §2.3 row "Expense and income (M13.03)")

| Key | Label (BN / EN) | Owner | Manager | Data entry | Viewer |
|---|---|---|---|---|---|
| `core.ledger.expense.view` | খরচের তালিকা দেখা / View expenses | ✓ | ✓ | ✓ | ✓ |
| `core.ledger.expense.create` | খরচ লেখা / Record expenses | ✓ | ✓ | ✓ | — |
| `core.ledger.expense.reverse` | খরচ বাতিল ও ঠিক করা / Cancel and correct expenses | ✓ | ✓ | — | — |
| `core.ledger.expense.export` | খরচের তালিকা প্রিন্ট ও export / Print and export expenses | ✓ | ✓ | — | ✓ |
| `core.ledger.income.view` | আয়ের তালিকা দেখা / View income | ✓ | ✓ | ✓ | ✓ |
| `core.ledger.income.create` | আয় লেখা / Record income | ✓ | ✓ | ✓ | — |
| `core.ledger.income.reverse` | আয় বাতিল ও ঠিক করা / Cancel and correct income | ✓ | ✓ | — | — |
| `core.ledger.income.export` | আয়ের তালিকা প্রিন্ট ও export / Print and export income | ✓ | ✓ | — | ✓ |

Further rules:
- Quick add of a party from this form needs only the form's create key, and the server adds the role that matches the due (FR-M07.01-11 pattern) [PROPOSED].
- "নতুন খাত" from the picker needs `core.ledger.category.create` (M04.04, online).
- "টাকা দিন" on a lease occurrence is shown only to users who hold both `agri.farm.lease.view` and `core.ledger.expense.create`.
- Data entry sees the list of vouchers but, under the OI-80 convention, no cycle cost to date.
- Confirming an AI draft of these types comes with M36.02 (MS4).

**8. Messages**

| ID | Key | Bangla | English |
|---|---|---|---|
| MSG-M13.03-01 | `core.ledger.expense.saved` | খরচ ৳{amount} লেখা হয়েছে ({number}) | Expense ৳{amount} recorded ({number}) |
| MSG-M13.03-02 | `core.ledger.income.saved` | আয় ৳{amount} লেখা হয়েছে ({number}) | Income ৳{amount} recorded ({number}) |
| MSG-M13.03-03 | `core.ledger.expense.due_needs_party` | টাকা বাকি থাকলে কাকে দিতে হবে বা কার কাছে পাবেন, তা বেছে নিন | When money is left unpaid, choose who is to be paid or who is to pay |
| MSG-M13.03-04 | `core.ledger.expense.paid_over_total` | মোট টাকার ({total}) চেয়ে বেশি দেওয়া বা পাওয়া লেখা যায় না | You cannot enter more paid or received than the total ({total}) |
| MSG-M13.03-05 | `core.ledger.expense.category_wrong_type` | "{account}" এই ধরনের এন্ট্রির খাত নয়; অন্য খাত বাছুন | "{account}" is not a category for this kind of entry; choose another |
| MSG-M13.03-06 | `core.ledger.expense.stock_hint` | এই জিনিস মজুদে রাখলে "কেনা" দিয়ে লিখুন; এখানে লিখলে মজুদে উঠবে না | If you keep this in stock, record it with "Purchase"; entered here it does not go into stock |
| MSG-M13.03-07 | `core.ledger.expense.wage_hint` | শ্রমিকের বাকির হিসাব রাখলে মজুরি "হাজিরা" থেকে দিন; এখানে লিখলে শ্রমিকের খাতায় উঠবে না | If you keep workers' dues, enter wages from "Attendance"; entered here they do not reach the worker's account |
| MSG-M13.03-08 | `core.ledger.income.sale_hint` | গোলা বা গুদামের ফসল বিক্রি হলে "বিক্রি" দিয়ে লিখুন; এখানে জমিতে থাকা ফসল বিক্রির মতো আয় লিখুন | Crop sold from the store is recorded with "Sale"; record here income such as crop sold standing in the field |
| MSG-M13.03-09 | `core.ledger.expense.cycle_preview` | "{cycle}"-এর খরচে যোগ হবে · খাত "{account}" | Will be added to the cost of "{cycle}" · category "{account}" |
| MSG-M13.03-10 | `core.ledger.expense.farm_wide` | কোনো চক্র বা সম্পদ বাছা হয়নি; এটি পুরো খামারের হিসাবে থাকবে | No cycle or asset chosen; this stays in the accounts of the whole farm |
| MSG-M13.03-11 | `core.ledger.expense.rent_paid` | "{plot}"-এর লিজের টাকা ৳{amount} দেওয়া হলো; পরের কিস্তি {next_date} | Lease rent ৳{amount} paid for "{plot}"; next payment {next_date} |
| MSG-M13.03-12 | `core.ledger.expense.occurrence_taken` | এই কিস্তি আগেই "দেওয়া হয়েছে" ছিল; দুবার দেওয়া হলো কিনা দেখে নিন | This payment was already marked as made; check that it was not paid twice |
| MSG-M13.03-13 | `core.ledger.expense.reversed` | "{number}" বাতিল হয়েছে; হিসাব {date} তারিখে উল্টানো হলো | "{number}" was cancelled; the accounts were reversed on {date} |
| MSG-M13.03-14 | `core.ledger.expense.corrected` | "{old}" বাতিল করে "{new}" লেখা হলো | "{old}" was cancelled and "{new}" was recorded |
| MSG-M13.03-15 | `core.ledger.expense.lines_max` | এক এন্ট্রিতে {max}টির বেশি খাত রাখা যায় না | One entry cannot have more than {max} categories |
| MSG-M13.03-16 | `core.ledger.expense.asset_from_cycle` | চক্র বাছলে জমি চক্র থেকেই আসে; এখানে শুধু যন্ত্র বাছা যায় | With a cycle chosen, the plot comes from the cycle; only a machine can be chosen here |
| MSG-M13.03-17 | `core.ledger.expense.empty_list` | এই সময়ে কোনো খরচ বা আয় লেখা হয়নি | No expense or income recorded in this period |

Reused: MSG-M13.12-14 (voucher linked to an activity), MSG-M41.01-05 (closed cycle), MSG-M41.01-06 (entry after completion), MSG-M13.11-01 (posted late), MSG-M13.11-02 (already reversed), MSG-M13.11-03 (reversal of a reversal), MSG-M13.11-04 (reason), MSG-M13.11-06 (archived account), MSG-M25.03-01 and MSG-M25.03-02 (look-alike), MSG-M04.04-01 (category added from the picker), `core.ledger.period_locked`, `core.validation.required`, `core.common.internet_required`.

**9. Edge cases**

| Category | Case | Expected behaviour |
|---|---|---|
| Empty data | A new business with only template categories opens PG-A46 | The picker shows the template's categories; "নতুন খাত" adds one online (M04.04) |
| Empty data | The list for a month with no entries | MSG-M13.03-17 |
| Duplicates | Owner and manager both record the ৳550.00 diesel for CC-26-K7Q2-0010 on 12/12/2026 | The second is saved and flagged `possible_duplicate` (FR-M13.03-12, MSG-M25.03-02); the owner cancels one, which reverses it |
| Duplicates | Two cash incomes of ৳300.00 with no party and no cycle on the same day | Not compared (BR-M25.03-05); both stay unflagged |
| Deleting a referenced record | The owner archives the custom category "পাহারাদার খরচ" (5300), which has posted lines | Allowed (FR-M04.04-04); old lines stay in reports; an offline op made before the archive is posted and flagged `account_archived` (MSG-M13.11-06) |
| Deleting a referenced record | Archive মজিদ while ৳1,300.00 is owed to him | Refused (FR-M07.01-08) until the balance is ৳0.00 |
| Cancellation | The rent voucher EX-27-K7Q2-0001 (what-if, BR-M13.03-08) is cancelled on 02/07/2027 | Reversal dated 01/07/2027; the occurrence of 01/07/2027 is `pending` again (its date plus 3 days has not passed) and reminders resume |
| Cancellation | The user leaves the form before saving | Nothing saved; the draft is kept as in M31.07 |
| Concurrency | The owner and the manager cancel EX-26-K7Q2-0004 at the same time | One reversal is written; the other gets `INVALID_TRANSITION` with MSG-M13.11-02 |
| Concurrency | The lease occurrence of 01/07/2027 is paid on two phones offline | Both vouchers are saved; the second is flagged `occurrence_taken` with MSG-M13.03-12 to the owner (BR-M13.03-09) |
| 7 days offline | সেলিম's phone, offline from 06/12/2026, holds EX-26-M3XR-0001 dated 27/11/2026 (what-if, BR-M13.03-11) | Sent on 09/12/2026: entry dated 01/12/2026, `posted_late` (BR-M13.03-11) |
| 7 days offline | An offline expense tagged CC-26-K7Q2-0003, which was completed on 05/12/2026 | Accepted and flagged `closed_operation` (MSG-M41.01-06); the cost stays on the cycle and is not moved by any true-up (OI-72) |
| Module disabled | `agri.crop_cycle` is off | The cycle picker is hidden; old lines keep their cycle in reports. An offline expense tagged with a cycle that arrives while the module is off is still posted with its tag: the expense belongs to `core.ledger`, the tag is a ledger dimension, and the module's data stays (§2.5) |
| Module disabled | `core.asset` is off | The asset picker is hidden; posted lines keep their asset |
| Permission removed | A data-entry user tries "ঠিক করুন" | The action is hidden; the API returns `FORBIDDEN` (no `core.ledger.expense.reverse`) |
| Permission removed | A data-entry user's offline expense arrives after `core.ledger.expense.create` was removed | Rejected with `FORBIDDEN`; listed on PG-A66 for the maker (M25.02); nothing posted |
| Closed period | Online expense dated 28/11/2026 with lock date 30/11/2026 | `PERIOD_LOCKED` (BR-M13.03-11) |
| Closed period | Cancel on 09/12/2026 of an expense dated 25/11/2026 | Reversal dated 01/12/2026 (BR-POST-04) |
| Mixed digits | Amount "১,৫০০", paid "৫০০", receipt "১২" | ৳1,500.00, ৳500.00; receipt stored as "12" (M04.05) |
| Very large values | One line of ৳999,999,999,999.99 and a second of ৳0.01 | Total ৳1,000,000,000,000.00 is above the limit: `VALIDATION_FAILED` (BR-NUM-03) |
| Very large values | 21 category lines | MSG-M13.03-15 |
| Very large values | 50,000 expense vouchers in a year | The list pages by cursor (`limit` 50); totals by category come from indexed sums on `ledger_lines` |

**10. API**

```
GET  /businesses/{b}/categories?filter[account_type]=expense                       core.ledger.category.view (M04.04)
POST /businesses/{b}/vouchers                                                       core.ledger.expense.create
→ { "id": "0194b2…v63", "voucher_type": "expense", "number": "EX-26-K7Q2-0003", "voucher_date": "2026-12-09",
    "party_id": "…p81", "operation_id": "…c07", "asset_id": null,
    "lines": [ { "line_kind": "account", "account_id": "…a5130", "amount": "1500.00", "description": "সেচের পানি" },
               { "line_kind": "payment", "account_id": "…a1010", "amount": "500.00" } ],
    "meta": { "receipt_no": "12" }, "files": [] }
← 201 { "id": "0194b2…v63", "number": "EX-26-K7Q2-0003", "status": "posted", "total": "1500.00",
        "paid_total": "500.00", "due_total": "1000.00", "flags": [], "posting_rule": "expense.v1",
        "ledger_entry_id": "0194b2…e90", "version": 1 }

POST /businesses/{b}/vouchers   (from a lease reminder)                              core.ledger.expense.create
→ { "id": "0195c0…v01", "voucher_type": "expense", "number": "EX-27-K7Q2-0001", "voucher_date": "2027-07-01",
    "party_id": "…p12", "asset_id": "…l02", "schedule_occurrence_id": "…oc77",
    "lines": [ { "line_kind": "account", "account_id": "…a5170", "amount": "13000.00" },
               { "line_kind": "payment", "account_id": "…a1010", "amount": "10000.00" },
               { "line_kind": "payment", "account_id": "…a1030", "amount": "3000.00" } ] }
← 201 { "id": "0195c0…v01", "status": "posted", "total": "13000.00", "paid_total": "13000.00", "due_total": "0.00",
        "occurrence": { "id": "…oc77", "status": "done" } }

GET  /businesses/{b}/vouchers?filter[voucher_type]=expense,income&filter[date_from]=2026-12-01&filter[date_to]=2026-12-31&filter[operation_id]=…c07&limit=50&cursor=…
                                                                                    core.ledger.expense.view and/or core.ledger.income.view
← 200 { "items": [ { "id": "…v63", "number": "EX-26-K7Q2-0003", "status": "reversed", "total": "1500.00" },
                   { "id": "…v71", "number": "EX-26-SRV0-0003", "status": "posted", "total": "1800.00", "due_total": "1300.00" } ],
        "totals": { "by_account": [ { "code": "5130", "amount": "1800.00" } ] }, "next_cursor": null }

POST /businesses/{b}/vouchers/{id}/reverse                                           core.ledger.expense.reverse
→ { "reason": "ভুল যন্ত্রের নামে লেখা হয়েছিল" }
POST /businesses/{b}/vouchers/{id}/correct   (M13.12; reversal + new voucher)        core.ledger.expense.reverse
→ { "reason": "বিলে ১,৮০০ টাকা লেখা আছে", "voucher": { "id": "0194b3…v71", "number": "EX-26-SRV0-0003", "…": "…" } }
GET  /businesses/{b}/vouchers/export?filter[voucher_type]=expense&filter[date_from]=…&filter[date_to]=…&format=csv|pdf         core.ledger.expense.export (online)

Errors: VALIDATION_FAILED (MSG-M13.03-03, -04, -05, -15, -16; rule server_computed; BR-NUM-03), UNKNOWN_FIELD (a meta key
        not in field_definitions), PERIOD_LOCKED, INVALID_TRANSITION (already reversed; linked to an activity, MSG-M13.12-14;
        cycle closed online, MSG-M41.01-05), ID_CONFLICT, FORBIDDEN, MODULE_DISABLED
```

Sync: the `voucher` entity (types `expense` and `income` not linked to an activity) is pushed with `create` (which may carry `schedule_occurrence_id`) and `reverse`; "ঠিক করুন" from the phone is a `reverse` op and a dependent `create` op with `ref_voucher_id` (Part 3b convention). It is pulled for 400 days by holders of the type's view key (addition to the M25.05 list).

**11. Audit events:**
- `core.ledger.expense.posted`, `.reversed`, `.corrected` and `core.ledger.income.posted`, `.reversed`, `.corrected` (voucher ID, number, total, paid, due, categories, tags, `ledger_entry_id`, reason, `posted_late`).
- `core.operation.occurrence.done_by_voucher` and `.reopened_by_reversal` (occurrence ID, voucher ID).
- Exports write `core.ledger.expense.exported` and `core.ledger.income.exported` (filters and row count, no amounts).

**12. AI:** Hook only. The AI entry beta (M36.02, MS4) may fill this form as a draft from words such as "পাম্পের ডিজেল ৫৫০ টাকা, সরিষার জন্য", with `origin = 'ai'` and `ai_request_id`. The user confirms it here; the same validation and posting apply.

**13. Acceptance criteria**

AC-M13.03-01. Given CC-26-K7Q2-0007 is active and মজিদ has no role, when রহিম saves on 09/12/2026 an expense of ৳1,500.00 on 5130 with that cycle and ৳500.00 paid from 1010, then in one transaction:
- EX-26-K7Q2-0003 is posted with total ৳1,500.00, paid ৳500.00 and due ৳1,000.00;
- its entry is Dr 5130 ৳1,500.00 (`operation_id` CC-26-K7Q2-0007, `asset_id` PL-002) / Cr 1010 ৳500.00, Cr 2010 ৳1,000.00 (মজিদ);
- মজিদ has the role `supplier`.

AC-M13.03-02. Given MC-001 and CC-26-K7Q2-0010 on PL-001, when রহিম saves ৳550.00 on 5180 tagged with both on 12/12/2026, then the 5180 line carries `operation_id` CC-26-K7Q2-0010 and `asset_id` MC-001, MC-001's costs and PL-001's profit (through the cycle, BR-M33.02-01) both include it, and the cycle's status is unchanged.

AC-M13.03-03 (negative). Given an expense of ৳1,500.00 with ৳500.00 paid and no party, when it is saved, then MSG-M13.03-03 is shown and nothing is saved.

AC-M13.03-04 (negative). Given a request that sends `"total": "1500.00"`, when it reaches the server, then `VALIDATION_FAILED` with rule `server_computed` is returned and nothing is saved.

AC-M13.03-05 (negative). Given lock date 30/11/2026, when a manager saves online on 09/12/2026 an expense dated 28/11/2026, then `PERIOD_LOCKED` is returned and nothing is saved.

AC-M13.03-06 (offline). Given (what-if, BR-M13.03-11) সেলিম's phone made EX-26-M3XR-0001 (৳200.00 on 5200, CC-26-K7Q2-0005, dated 27/11/2026) offline on 06/12/2026, when it syncs on 09/12/2026 with lock date 30/11/2026, then the voucher keeps 27/11/2026, its entry is dated 01/12/2026 with `posted_late` = true, and the owner sees MSG-M13.11-01.

AC-M13.03-07. Given (what-if, BR-M13.03-08) the renewed PL-002 schedule has a pending occurrence of 01/07/2027 for ৳13,000.00, when রহিম saves "টাকা দিন" on 01/07/2027 with ৳10,000.00 from 1010 and ৳3,000.00 from 1030, then EX-27-K7Q2-0001 posts Dr 5170 ৳13,000.00 (`asset_id` PL-002, no `operation_id`) / Cr 1010 ৳10,000.00, Cr 1030 ৳3,000.00, and the occurrence is `done` with `done_voucher_id` = EX-27-K7Q2-0001.

AC-M13.03-08 (concurrency). Given that occurrence was paid on one phone, when a second phone that was offline syncs another payment for the same occurrence, then the second voucher is posted, flagged `occurrence_taken`, the occurrence keeps the first voucher, and the owner sees MSG-M13.03-12.

AC-M13.03-09. Given EX-26-K7Q2-0003 and lock date 30/11/2026, when সেলিম uses "ঠিক করুন" on 10/12/2026 with ৳1,800.00, then the reversal dated 09/12/2026 and EX-26-SRV0-0003 (৳1,800.00, due ৳1,300.00, `ref_voucher_id` = EX-26-K7Q2-0003) are posted in one transaction, and মজিদ's 2010 balance is ৳1,300.00 owed.

AC-M13.03-10 (negative). Given EX-26-K7Q2-0002 is linked to a `machine_use` activity, when a manager calls `POST /businesses/{b}/vouchers/{id}/reverse` on it, then `INVALID_TRANSITION` with MSG-M13.12-14 is returned and nothing changes.

AC-M13.03-11 (negative). Given CC-26-K7Q2-0003 was completed on 05/12/2026, when a manager saves online an expense tagged with it, then MSG-M41.01-05 is returned and nothing is saved.

AC-M13.03-12. Given মতিন owes ৳500.00 from IN-26-K7Q2-0001, when রহিম saves IN-26-K7Q2-0003 on 14/12/2026 (৳400.00 on 4090, asset PL-004, nothing received), then the entry is Dr 1100 ৳400.00 (মতিন) / Cr 4090 ৳400.00 (PL-004), and মতিন's 1100 balance is ৳900.00.

---

### M13.04 · Receivables and payables

**M13.04 · Receivables and payables: who owes the farm and whom the farm owes, with ageing · MS3 · Core · M13 (`core.ledger`) · depends on M13.11, M13.01, M07.01 (`party_balances`), M10.02, M22.02, M22.03, M25.05 · tables `party_balances`, `ledger_lines`, `ledger_entries`, `parties`, `party_roles` (all read); `businesses.settings` (`dues_summary_weekday`) · no entity types of its own**

**1. Description and user story**

Before a হাট day a farmer wants one answer: who owes me, and whom do I owe? This feature is the "পাওনা-দেনা" page (PG-A53, web PG-W17). It shows the total to receive (পাবো) and the total to pay (দেবো), the list of parties in each, and how old each amount is (0–30 days, 31–90 days, more than 90 days). Tapping a party opens its ledger (PG-A38, M10.02); buttons take the user to the matching form: "টাকা পেলাম" (M12.02), "টাকা দিলাম" (M11.02), "মজুরি দিন" (M07.02), or the loan screens (M13.05). "তাগাদা পাঠান" makes a polite reminder text for the phone's own share sheet. An optional weekly summary (NTF-25) tells the owner the totals.

Nothing here is typed in or posted. Balances come from the ledger by party (`party_balances`, kept by the posting service, M07.01), and ages come from the dated ledger lines. The figures therefore always agree with the books.

As a farmer, I want to see who still owes me money and since when, so that I ask the right people first. Example (sample): on 21/12/2026 রহিম sees "পাবো ৳১৬,৪০০.০০ · দেবো ৳৩৬,৮০০.০০", with বাবুল's ৳2,200.00 now in "৩১–৯০ দিন" (BR-M13.04-04).

As a manager, I want the list of what the farm owes, oldest first, so that no supplier or worker waits too long.

**2. Input fields** (filters of PG-A53 and the business setting of the weekly summary)

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `as_of` | কোন তারিখ পর্যন্ত / As of | date | Y | Not after today; on the phone not before the earliest synced entry | Today | — | Query only | Y |
| `group` | কার সাথে / With whom | tabs | N | `all`, `customer`, `supplier`, `wages`, `loans` (BR-M13.04-01); `wages` shown only when `agri.labor` is on | `all` | — | Query only | Y |
| `side` | পাবো না দেবো / To receive or to pay | segmented | N | `receive`, `pay`, both | Both | — | Query only | Y |
| `bucket` | কত পুরনো / How old | chips | N | `0_30`, `31_90`, `91_plus` (BR-M13.04-03) | All | — | Query only | Y |
| `q` | নাম খুঁজুন / Search name | text | N | 1–50 characters; Bangla and English digits treated alike | — | — | Query only | Y |
| `sort` | সাজানো / Sort | select | N | `amount_desc`, `oldest_first`, `name` | `amount_desc` | — | Query only | Y |
| `limit`, `cursor` | — | paging | N | `limit` 1–100 | 50 | — | Query only | N |
| `format` | ফাইলের ধরন / File type | select | Y for export (web) | `csv` or `pdf` (the RPT-04 formats, BR-M23.06-01); another value gets `VALIDATION_FAILED` with rule `format_not_allowed` and MSG-M23.06-11 (FR-M23.06-09) | — (the button pressed) | — | Request only | N |
| `language` | ভাষা / Language | select | N | `bn` or `en` (FR-M23.06-11) | The user's UI language | — | Request only | N |
| `dues_summary_weekday` | সাপ্তাহিক পাওনা-দেনার খবর / Weekly dues summary | select | N | Empty (off) or 0 = Saturday … 6 = Friday (as `wage_pay_weekday`, BR-M07.02-08) | Off [PROPOSED] | Business | `businesses.settings.dues_summary_weekday` | N |

**3. Workflow and functional requirements**

PG-A53:

1. The top shows two figures, পাবো and দেবো (MSG-M13.04-01), each with a bar split by age.
2. Below are tabs (সব, ক্রেতা, বিক্রেতা, শ্রমিক, ঋণ ও দাদন) and a list. Each row shows party, group, amount, the age split and the oldest date. An archived party carries the tag of MSG-M13.04-12.
3. Tapping a row opens the party's ledger (PG-A38). Its open items (date, document, amount still open, age) come from `GET …/dues/{party_id}/items`.
4. Row actions, each needing its own key:
   - "টাকা পেলাম" (M12.02) on a customer row;
   - "টাকা দিলাম" (M11.02) on a supplier row;
   - "মজুরি দিন" (M07.02, `agri.labor.wage.pay`) on a wages row;
   - the M13.05 screens on a loans row;
   - "তাগাদা পাঠান" (FR-M13.04-08) on a পাবো row of a customer or a loan given.
5. Offline the page reads the synced balances and lines (FR-M13.04-10). The web page adds export.

The weekly summary is set on the same page (owner): "প্রতি সপ্তাহে জানাও" with a weekday.

FR-M13.04-01. The page shall show, for the business and the `as_of` date, every party with a non-zero balance on 1100, 2010, 2020, 1110, 1120, 2100 or 2110, grouped as in BR-M13.04-01, with the totals পাবো and দেবো. Only posted entries shall count. Entries made on the phone but not yet sent shall be listed apart (MSG-M13.01-11) and never added in.

FR-M13.04-02. For `as_of` = today the balances shall come from `party_balances`; for an earlier date they shall be summed from `ledger_lines` with `entry_date` ≤ `as_of`. Both shall give the same figure for today; the nightly check of M07.01 compares them (FR-M07.01-10).

FR-M13.04-03. A row's side shall follow the sign of its net balance in the group, not the account (BR-M13.04-01). Examples: a customer who paid more than owed appears under দেবো as "অগ্রিম নিয়েছেন"; a supplier paid in advance appears under পাবো as "অগ্রিম দিয়েছেন".

FR-M13.04-04. Ages shall be worked out by BR-M13.04-02 and grouped by BR-M13.04-03 relative to `as_of`, in Asia/Dhaka dates.

FR-M13.04-05. The wages group shall net a worker's 2020 Wages payable and 1110 Advance into one row, as the worker list does (BR-M07.01-05, M07.03); the netting is for display only and posts nothing (BR-M13.04-07). Other groups shall never be netted against each other: a party who is both customer and supplier has two rows, and its overall position is shown on PG-A38 (M10.02). Settling one against the other needs a voucher; whether R1 offers one is open [PROPOSED, OI-121].

FR-M13.04-06. The list shall be filterable by group, side, bucket and name, and sortable by amount, oldest date or name; it shall page by cursor (`limit` default 50). Totals shall always be for the whole filter, not the page.

FR-M13.04-07. `GET …/dues/{party_id}/items` shall return the open items of one party for the `as_of` date: group, account, date, document number, original amount, amount still open and age in days.

FR-M13.04-08. "তাগাদা পাঠান" shall build the text of MSG-M13.04-08 on the device (party name, business name, amount and date) and hand it to the phone's or browser's share sheet. The platform shall send no SMS for it in R1 and the server shall receive nothing [PROPOSED, OI-122]. The party's mobile shall be filled in only for users who may see the full number (FR-M07.01-09).

FR-M13.04-09. When `dues_summary_weekday` is set, the business's holders of `core.ledger.dues.view` shall get NTF-25 at `dues.summary_hour` on that weekday: in the app with the totals (MSG-M13.04-10), and as a push without amounts (MSG-M13.04-11), in the preference group `reminders` (M22.03). No summary is sent when both totals are ৳0.00.

FR-M13.04-10. Offline, the phone shall compute the page from the synced `party_balance` rows and `ledger_entry` lines (M25.05), shall age them with the phone's date, and shall show "শেষ sync" with MSG-M13.01-11. Export and the open-items call for dates beyond the synced lines need internet (`core.common.internet_required`).

FR-M13.04-11. Export of the page as CSV or PDF (filters, rows, age split, totals, the `as_of` date and the time made) shall be offered on the web to holders of `core.ledger.dues.export`, online only. The export is `POST …/dues/export`, the export call of FR-M23.06-09 (Part 5a) for RPT-04; it keeps its path and its audit event `core.ledger.dues.exported`. The body carries `as_of` and the page's filters (`filter` with `group`, `side`, `bucket`; `q`; `sort`) plus `format` (`csv`, `pdf`) and `language` (FR-M23.06-11). As for every registry report, the caller also needs the RPT-04 view key `core.ledger.dues.view` (FR-M23.06-03, FR-M23.06-06). The answer is a download link valid for `report.export_url_minutes` minutes (default 15) with the row count; the limits, refusals and file rules of FR-M23.06-09 and FR-M23.06-10 apply.

FR-M13.04-12. While `agri.labor` is off, the wages group shall stay in the totals and the list, because the money is still owed, but without the "মজুরি দিন" action; the tab is labelled "শ্রমিকের মজুরি" (§2.5: posted lines stay in reports).

FR-M13.04-13. A balance as of a date on or before the lock date shall never change, because entries arriving late are dated after the lock date (BR-M13.11-04). The page shall say so for such dates (MSG-M13.04-13).

FR-M13.04-14. For a business with 2,000 parties with balances, the first page and the totals shall load in at most 2 s at p95 on the server [PROPOSED].

**4. Business rules**

BR-M13.04-01. Groups and sides [PROPOSED]:

| Group | BN | Accounts | Positive net (debit balance) | Negative net (credit balance) | Row action |
|---|---|---|---|---|---|
| `customer` | ক্রেতা | 1100 Receivable | পাবো: owes the farm | দেবো: "অগ্রিম নিয়েছেন" (paid in advance) | টাকা পেলাম (M12.02) |
| `supplier` | বিক্রেতা | 2010 Payable | পাবো: "অগ্রিম দিয়েছেন" (paid in advance or overpaid) | দেবো: the farm owes | টাকা দিলাম (M11.02) |
| `wages` | শ্রমিক | 2020 Wages payable and 1110 Advance, netted per worker | পাবো: advance larger than wages owed | দেবো: wages owed | মজুরি দিন (M07.02) |
| `loans` | ঋণ ও দাদন | 1120 Loans and দাদন given; 2100 Loans taken; 2110 দাদন received (one row per account) | পাবো (normally 1120) | দেবো (normally 2100, 2110) | M13.05 screens |

Net balance = Σ debit − Σ credit of the party's lines on the group's accounts up to `as_of`. Accounts outside this table (for example a 4010 line that carries a party) are never part of dues.

BR-M13.04-02. Ageing method [PROPOSED]. For each party and account (wages: each party over 2020 and 1110 together):
1. Lines that move the balance away from zero in the account's normal direction are open items, each with its `entry_date` and amount. For 1100, 1110 and 1120 these are debit lines; for 2010, 2020, 2100 and 2110, credit lines.
2. A reversed line and the line of its reversal entry (linked through `reverses_entry_id`, same account and party) are both left out: a reversal never settles another item, and the other lines are matched as if the reversed line had never been posted.
3. Every other line in the opposite direction (a payment, a return) settles open items from the oldest, by `entry_date`, then `posted_at`, then `line_no`.
4. What a settling line cannot use (more paid than owed) becomes an open item on the other side, dated with that line's `entry_date`.
5. Age = `as_of` − item date, in whole days.

BR-M13.04-03. Buckets [PROPOSED]: "৩০ দিনের মধ্যে" when age ≤ 30; "৩১–৯০ দিন" when 31 ≤ age ≤ 90; "৯০ দিনের বেশি" when age ≥ 91. The edges come from `dues.ageing_days` (30, 90). Example: an item of 20/11/2026 is 30 days old on 20/12/2026 (0–30) and 31 days old on 21/12/2026 (31–90); it is 90 days old on 18/02/2027 (31–90) and 91 days old on 19/02/2027 (more than 90).

BR-M13.04-04. Sample state on 21/12/2026, from every storyline entry up to that day: sales and collections (M12), purchases and supplier payments (M11), expenses and incomes (M13.03), wages and advances (M07), loans and দাদন (M13.05), party opening balances (M10.01, M13.08) and the party merge of 13/12/2026 (M10.01).

| Group | Party | Side | Open item (date, document) | Open amount | Age | 0–30 | 31–90 | More than 90 |
|---|---|---|---|---|---|---|---|---|
| ক্রেতা | করিম মিয়া | পাবো | 09/12/2026, SL-26-K7Q2-0042 (৳500.00 of ৳2,000.00 still open) | 500.00 | 12 | 500.00 | | |
| ক্রেতা | মতিন | পাবো | 14/12/2026, IN-26-K7Q2-0003 | 400.00 | 7 | 400.00 | | |
| ক্রেতা | নাসির | পাবো | 10/12/2026, OB-26-K7Q2-0006 (opening, MSG-M13.04-09) | 3,000.00 | 11 | 3,000.00 | | |
| ক্রেতা | নাসির | পাবো | 13/12/2026, merge of "নাসির পাইকার" (BR-M13.04-08) | 500.00 | 8 | 500.00 | | |
| ক্রেতা | সোহেল | পাবো | 30/11/2026, OB-26-SRV0-0002 (opening, MSG-M13.04-09) | 3,000.00 | 21 | 3,000.00 | | |
| বিক্রেতা | বাবুল | দেবো | 20/11/2026, EX-26-K7Q2-0002 | 2,200.00 | 31 | | 2,200.00 | |
| বিক্রেতা | মজিদ | দেবো | 09/12/2026, EX-26-SRV0-0003 | 1,300.00 | 12 | 1,300.00 | | |
| বিক্রেতা | বাদল | দেবো | 10/12/2026, OB-26-K7Q2-0007 (opening, MSG-M13.04-09) | 1,250.00 | 11 | 1,250.00 | | |
| বিক্রেতা | হারুন | দেবো | 30/11/2026, OB-26-SRV0-0002 (opening, MSG-M13.04-09) | 1,200.00 | 21 | 1,200.00 | | |
| শ্রমিক | কালাম | পাবো | 19/12/2026, WA-26-K7Q2-0001 (advance; no wages owed yet) | 1,000.00 | 2 | 1,000.00 | | |
| শ্রমিক | জলিল | দেবো | 16/12/2026, wage bill (৳300.00 of ৳600.00 still open) | 300.00 | 5 | 300.00 | | |
| শ্রমিক | জলিল | দেবো | 17/12/2026, wage bill | 300.00 | 4 | 300.00 | | |
| শ্রমিক | আমেনা | দেবো | 12/12/2026, wage bill (BR-M07.02-04) | 250.00 | 9 | 250.00 | | |
| ঋণ ও দাদন | মতিন (1120) | পাবো | 13/12/2026, LG-26-K7Q2-0001 | 8,000.00 | 8 | 8,000.00 | | |
| ঋণ ও দাদন | গ্রাম সমিতি (2100) | দেবো | 10/12/2026, LR-26-K7Q2-0001 | 30,000.00 | 11 | 30,000.00 | | |

Notes on the rows:
- করিম মিয়া: CL-26-K7Q2-0015 of 14/12/2026 (৳1,500.00) settles ৳1,500.00 of the 09/12/2026 item (step 3).
- মতিন: CL-26-K7Q2-0016 of 15/12/2026 settles the 05/12/2026 item of IN-26-K7Q2-0001 (BR-M13.04-05); SL-26-K7Q2-0043 of 12/12/2026 was paid in cash and left nothing open. His loan is a second row in another group (FR-M13.04-05).
- বাবুল: EX-26-K7Q2-0001 and its reversal are both left out (BR-M13.04-02 step 2), so only EX-26-K7Q2-0002 is open.
- মজিদ: EX-26-K7Q2-0003 and its reversal are left out the same way; EX-26-SRV0-0003 is open.
- জামাল: the ৳1,800.00 left owed on PU-26-K7Q2-0001 of 10/12/2026 is settled by the return PR-26-K7Q2-0001 (৳250.00) and the payment SP-26-K7Q2-0001 of 20/12/2026 (৳1,550.00); no row.
- বশির: the দাদন of OB-26-K7Q2-0031 (2110) is settled by the set-off of SL-26-K7Q2-0044 on 16/12/2026 (M13.05); no row.
- জলিল: the payment WP-26-K7Q2-0004 of 18/12/2026 (৳1,500.00) settles the oldest items: the 15/12/2026 bill (৳1,200.00) and ৳300.00 of the 16/12/2026 bill (BR-M07.02-06).
- কালাম: the advance is larger than the wages owed (none until 22/12/2026), so the netted row is পাবো (BR-M13.04-01).

Totals (a party with rows in two groups is counted once):

| Side | Rows | Parties | Total | 0–30 | 31–90 | More than 90 |
|---|---|---|---|---|---|---|
| পাবো | 6 | 5 | 16,400.00 | 16,400.00 | 0.00 | 0.00 |
| দেবো | 7 | 7 | 36,800.00 | 34,600.00 | 2,200.00 | 0.00 |

By group: ক্রেতা পাবো ৳7,400.00 and বিক্রেতা দেবো ৳5,950.00, the balances of 1100 and 2010 in the books on that day; শ্রমিক পাবো ৳1,000.00 and দেবো ৳850.00; ঋণ ও দাদন পাবো ৳8,000.00 and দেবো ৳30,000.00.

What-if: if none of these items were settled and nothing else were posted, on 20/02/2027 বাবুল's item would be 92 days old and move to "more than 90" (৳2,200.00); every other item would be 63–82 days old, in 31–90.

BR-M13.04-05. Part payment (sample). On 15/12/2026 মতিন pays ৳500.00 in cash (CL-26-K7Q2-0016, M12.02) while he owes ৳900.00: ৳500.00 from IN-26-K7Q2-0001 of 05/12/2026 and ৳400.00 from IN-26-K7Q2-0003 of 14/12/2026. Step 3 settles the oldest item, the 05/12/2026 one, in full. His row becomes ৳400.00, oldest date 14/12/2026, 7 days old on 21/12/2026.

BR-M13.04-06. Paid in advance (what-if, not part of the storyline balances). Start: করিম মিয়া owes ৳500.00 (BR-M13.04-04). On 23/12/2026 he pays ৳1,000.00 (a collection, M12.02). ৳500.00 settles the rest of SL-26-K7Q2-0042. The other ৳500.00 becomes an item on the other side dated 23/12/2026 (step 4). His row moves to দেবো as "অগ্রিম নিয়েছেন ৳৫০০.০০" (MSG-M13.04-06), and his 1100 balance is −৳500.00.

BR-M13.04-07. Wages netting (sample). কালাম received an advance of ৳1,000.00 on 19/12/2026 (WA-26-K7Q2-0001, debit 1110, M07.03) and has wages of ৳600.00 owed from 22/12/2026 and ৳600.00 from 23/12/2026 (WB-26-K7Q2-0020, -0021, credit 2020). On 24/12/2026 the advance settles the oldest wages owed for display: all of 22/12/2026 and ৳400.00 of 23/12/2026, so his wages row shows দেবো ৳200.00, dated 23/12/2026. The ledger keeps the lines as they are; the advance is used up in the books only when a wage payment carries a set-off line (M07.03, M13.12): on 25/12/2026 WP-26-K7Q2-0006 sets off ৳1,000.00 and pays ৳200.00 in cash, and his row disappears.

BR-M13.04-08. Opening balances and merges. A party's opening balance (M10.01, posted as an `opening_balance` voucher, M13.08) is aged from the opening voucher's date, because the date each old amount arose is not recorded; the row carries the tag of MSG-M13.04-09 (in BR-M13.04-04: নাসির, সোহেল, বাদল and হারুন). Whether opening lines should carry the date the amount first fell due is open (OI-119). A balance moved by a party merge (rule `party_merge.v1`, M10.01) is a new line of the kept party dated the day of the merge, so it is aged from the merge date: নাসির's ৳500.00 from 13/12/2026 [PROPOSED].

BR-M13.04-09. Weekly summary (sample). The owner sets `dues_summary_weekday` = 0 (Saturday). On Saturday 26/12/2026 at 08:00 the state is that of BR-M13.04-04 changed by the storyline entries of 22/12 to 25/12/2026: কালাম's wages and WP-26-K7Q2-0006 close his row (BR-M13.04-07), and on 24/12/2026 জলিল is paid ৳600.00 (WP-26-K7Q2-0005) and given an advance of ৳400.00 (WA-26-K7Q2-0002), so his row becomes পাবো "অগ্রিম দিয়েছেন ৳৪০০.০০". পাবো = 500.00 + 400.00 + 3,500.00 + 3,000.00 + 400.00 + 8,000.00 = ৳15,800.00 (করিম মিয়া, মতিন, নাসির, সোহেল, জলিল: 5 parties); দেবো = 2,200.00 + 1,300.00 + 1,250.00 + 1,200.00 + 250.00 + 30,000.00 = ৳36,200.00 (6 parties). The holders of `core.ledger.dues.view` (রহিম, সেলিম and any viewer) get NTF-25. In the app: "পাওনা-দেনা · পাবো ৳১৫,৮০০.০০ (৫ জন), দেবো ৳৩৬,২০০.০০ (৬ জন); ৯০ দিনের বেশি পুরনো পাওনা ৳০.০০". On the lock screen: "হিসাবডালি: এই সপ্তাহের পাওনা-দেনা দেখুন", with no amounts. বাবুল's item (36 days) is in 31–90.

BR-M13.04-10. Reminder text (sample). For করিম মিয়া on 21/12/2026: "করিম মিয়া, রহিম-এর হিসাবে ২১/১২/২০২৬ পর্যন্ত আপনার কাছে ৳৫০০.০০ পাওনা। সুবিধামতো পরিশোধ করবেন।" The text is made on the phone and shared through the app the user picks. No figure leaves the platform through the server.

BR-M13.04-11. Flagged entries count. An entry flagged `possible_duplicate`, `posted_late` or `closed_operation` is posted, so it counts in the dues; its row shows the flag so the owner can check it.

**5. Ledger and stock effect:** None. The page reads the ledger; every amount on it was posted by another feature (sale, collection, expense, income, wages, loans). Its own BR examples restate entries posted elsewhere; they post nothing new.

**6. Status flow:** None. The page has no records of its own. The weekly summary follows NTF-25 (in-app item `unread` → `read`, M22.02).

**7. Permissions** (module `core.ledger`; Part 1 §4.3 PG-A53 "O M V"; correction to the §2.3 row "Parties and dues" at the end of this part)

| Key | Label (BN / EN) | Owner | Manager | Data entry | Viewer |
|---|---|---|---|---|---|
| `core.ledger.dues.view` | পাওনা-দেনার তালিকা দেখা / View receivables and payables | ✓ | ✓ | — | ✓ |
| `core.ledger.dues.export` | পাওনা-দেনা প্রিন্ট ও export / Print and export receivables and payables | ✓ | ✓ | — | ✓ |

Further rules:
- Row actions need their own keys (`core.sales.collection.create`, `core.purchase.supplier_payment.create`, `agri.labor.wage.pay`, the M13.05 keys); an action the user lacks is hidden.
- Setting `dues_summary_weekday` follows the §3.0 convention for settings keys of core modules (`core.business.settings.update`, owner).
- Data entry sees a single party's balance on PG-A38 (M10.02), not the whole list [PROPOSED; this follows PG-A53, see the corrections].

**8. Messages**

| ID | Key | Bangla | English |
|---|---|---|---|
| MSG-M13.04-01 | `core.ledger.dues.totals` | পাবো ৳{receive} · দেবো ৳{pay} | To receive ৳{receive} · To pay ৳{pay} |
| MSG-M13.04-02 | `core.ledger.dues.empty` | কারও কাছে কিছু পাওনা নেই, কাউকে কিছু দেওয়ারও নেই | Nobody owes you anything and you owe nobody |
| MSG-M13.04-03 | `core.ledger.dues.bucket_0_30` | ৩০ দিনের মধ্যে | Within 30 days |
| MSG-M13.04-04 | `core.ledger.dues.bucket_31_90` | ৩১–৯০ দিন | 31–90 days |
| MSG-M13.04-05 | `core.ledger.dues.bucket_91_plus` | ৯০ দিনের বেশি | More than 90 days |
| MSG-M13.04-06 | `core.ledger.dues.advance_received` | অগ্রিম নিয়েছেন ৳{amount} | Advance received ৳{amount} |
| MSG-M13.04-07 | `core.ledger.dues.advance_given` | অগ্রিম দিয়েছেন ৳{amount} | Advance paid ৳{amount} |
| MSG-M13.04-08 | `core.ledger.dues.reminder_text` | {party}, {business}-এর হিসাবে {date} পর্যন্ত আপনার কাছে ৳{amount} পাওনা। সুবিধামতো পরিশোধ করবেন। | {party}, as per the accounts of {business}, you owe ৳{amount} as of {date}. Please pay when convenient. |
| MSG-M13.04-09 | `core.ledger.dues.opening_age` | শুরুর হিসাবের বাকি; কবেকার তা জানা নেই | From the opening balance; how old it is is not known |
| MSG-M13.04-10 | `core.ledger.dues.weekly_summary` | পাওনা-দেনা · পাবো ৳{receive} ({n} জন), দেবো ৳{pay} ({m} জন); ৯০ দিনের বেশি পুরনো পাওনা ৳{old} | Dues · to receive ৳{receive} ({n} parties), to pay ৳{pay} ({m} parties); ৳{old} owed to you for more than 90 days |
| MSG-M13.04-11 | `core.ledger.dues.weekly_push` | {app}: এই সপ্তাহের পাওনা-দেনা দেখুন | {app}: see this week's dues |
| MSG-M13.04-12 | `core.ledger.dues.archived_party` | আর্কাইভ করা পক্ষ | Archived party |
| MSG-M13.04-13 | `core.ledger.dues.locked_date` | এই তারিখের হিসাব বন্ধ; এই অঙ্ক আর বদলাবে না | The accounts for this date are closed; these figures will not change |

Reused: MSG-M13.01-11 (offline as of last sync), `core.common.internet_required`, `core.auth.forbidden`, MSG-M23.06-04 and MSG-M23.06-11 (export refused: too many rows, format not offered; FR-M23.06-09).

**9. Edge cases**

| Category | Case | Expected behaviour |
|---|---|---|
| Empty data | A new business with no dues | MSG-M13.04-02; the totals show ৳0.00; no weekly summary is sent (FR-M13.04-09) |
| Duplicates | The same buyer was entered twice ("মতিন" and "মতিন মিয়া"), each with dues | Two rows; joining them is the party merge of M10 (OI-84); the totals are right either way |
| Deleting a referenced record | A party was archived with ৳0.00, and a late offline sale then gives it a due | The row is shown with MSG-M13.04-12; the owner restores or collects (M10) |
| Cancellation | What-if: SL-26-K7Q2-0042 is reversed on 22/12/2026 (reversal dated 09/12/2026) | The sale line and its reversal line are left out (BR-M13.04-02 step 2); CL-26-K7Q2-0015's ৳1,500.00 then has nothing to settle and becomes an item on the other side dated 14/12/2026 (step 4): করিম মিয়া's row moves to দেবো as "অগ্রিম নিয়েছেন ৳১,৫০০.০০"; মতিন's items are not touched |
| Concurrency | A collection posts while PG-A53 is being read on the web | The query reads one snapshot (REPEATABLE READ); the next load shows the collection; `party_balances` rows are locked only by postings |
| 7 days offline | The phone was offline from 14/12/2026 to 21/12/2026 | Balances as of the last sync with MSG-M13.01-11; ages use the phone's date, so বাবুল's item shows 31 days on 21/12/2026; the 3 entries made offline are listed apart |
| Module disabled | `agri.labor` is switched off | Wages stay in totals and list as "শ্রমিকের মজুরি" without "মজুরি দিন" (FR-M13.04-12) |
| Permission removed | A viewer loses `core.ledger.dues.view` | `FORBIDDEN` on the next call; the page disappears after the menu refresh; NTF-25 stops for that user |
| Closed period | `as_of` = 30/11/2026 with lock date 30/11/2026 | Shown with MSG-M13.04-13; figures for that date never change |
| Mixed digits | Search "করিম ২" or "Karim 2" | Digits are normalised before matching (M04.05) |
| Very large values | A party owes ৳999,999,999,999.99 on 1100 and the business has 2,000 parties with dues | Totals are summed as numeric without overflow and shown in full; the list pages by cursor (FR-M13.04-14) |

**10. API**

```
GET /businesses/{b}/dues?as_of=2026-12-21&filter[group]=all&sort=amount_desc&limit=50&cursor=…   core.ledger.dues.view
← 200 { "items": [
          { "party_id": "…p31", "name": "গ্রাম সমিতি", "group": "loans", "account": "2100", "side": "pay", "amount": "30000.00",
            "buckets": { "0_30": "30000.00", "31_90": "0.00", "91_plus": "0.00" }, "oldest_on": "2026-12-10", "flags": [] },
          { "party_id": "…p61", "name": "বাবুল", "group": "supplier", "account": "2010", "side": "pay", "amount": "2200.00",
            "buckets": { "0_30": "0.00", "31_90": "2200.00", "91_plus": "0.00" }, "oldest_on": "2026-11-20", "flags": [] },
          { "party_id": "…p12", "name": "করিম মিয়া", "group": "customer", "account": "1100", "side": "receive", "amount": "500.00",
            "buckets": { "0_30": "500.00", "31_90": "0.00", "91_plus": "0.00" }, "oldest_on": "2026-12-09", "flags": [] } ],
        "totals": { "receive": { "amount": "16400.00", "rows": 6, "parties": 5, "0_30": "16400.00", "31_90": "0.00", "91_plus": "0.00" },
                    "pay": { "amount": "36800.00", "rows": 7, "parties": 7, "0_30": "34600.00", "31_90": "2200.00", "91_plus": "0.00" } },
        "next_cursor": "…" }
GET /businesses/{b}/dues/{party_id}/items?as_of=2026-12-21        (মতিন, …p33)              core.ledger.dues.view
← 200 { "items": [ { "group": "customer", "account": "1100", "date": "2026-12-14", "number": "IN-26-K7Q2-0003",
                     "original": "400.00", "open": "400.00", "age_days": 7 },
                   { "group": "loans", "account": "1120", "date": "2026-12-13", "number": "LG-26-K7Q2-0001",
                     "original": "8000.00", "open": "8000.00", "age_days": 8 } ], "next_cursor": null }
POST /businesses/{b}/dues/export          core.ledger.dues.export + core.ledger.dues.view (online; the export call of FR-M23.06-09)
→ { "as_of": "2026-12-21", "filter": { "group": "all" }, "sort": "amount_desc", "format": "csv", "language": "bn" }   (sent at 10:00 on 21/12/2026)
← 200 { "url": "https://…/exports/…/dues-2026-12-21.csv", "expires_at": "2026-12-21T10:15:00+06:00", "rows": 13,
        "file_name": "dues-2026-12-21.csv" }      (the 13 rows of BR-M13.04-04: 6 to receive, 7 to pay)
PATCH /businesses/{b}/settings   → { "version": 12, "dues_summary_weekday": 0 }              core.business.settings.update
Errors: VALIDATION_FAILED (as_of after today; unknown group or bucket; export: rules `too_many_rows`, `format_not_allowed`), FORBIDDEN, BUSINESS_SUSPENDED (writes only; reading
        continues), RATE_LIMITED (export)
```

Sync: no new entity. The phone uses the pulled `party_balance` rows (Part 3b) and `ledger_entry` lines (Part 2b). `dues_summary_weekday` travels with the business record.

**11. Audit events:** `core.ledger.dues.exported` (filters, `as_of`, format, row count, no amounts; BR-M23.06-04 rule 10); the settings change is recorded by M02.01 (`core.business.settings.updated` with old and new value). Viewing the page and sharing a reminder are not audited: the reminder never reaches the server.

**12. AI:** None in R1. A later AI summary ("কার কাছে সবচেয়ে বেশি দিন পাওনা?") would read the same API with the user's permissions.

**13. Acceptance criteria**

AC-M13.04-01. Given the entries of BR-M13.04-04, when the owner opens PG-A53 on 21/12/2026, then:
- the totals are পাবো ৳16,400.00 (5 parties, all in 0–30) and দেবো ৳36,800.00 (7 parties);
- দেবো is split ৳34,600.00 in 0–30 and ৳2,200.00 in 31–90;
- মজিদ's row is ৳1,300.00 dated 09/12/2026, and EX-26-K7Q2-0003 and its reversal do not appear as open items;
- the rows of নাসির (10/12/2026), সোহেল, বাদল and হারুন carry MSG-M13.04-09.

AC-M13.04-02. Given বাবুল's open item of 20/11/2026, when the page is opened with `as_of` 20/12/2026 and then 21/12/2026, then the item is in 0–30 on 20/12/2026 (30 days) and in 31–90 on 21/12/2026 (31 days).

AC-M13.04-03. Given মতিন owes ৳900.00 on 1100 (items of 05/12/2026 ৳500.00 and 14/12/2026 ৳400.00), when CL-26-K7Q2-0016 of ৳500.00 posts on 15/12/2026, then the 05/12/2026 item is closed and on 21/12/2026 his customer row shows ৳400.00 with oldest date 14/12/2026 (7 days).

AC-M13.04-04. Given (what-if, BR-M13.04-06) করিম মিয়া owes ৳500.00, when he pays ৳1,000.00 on 23/12/2026, then his customer row moves to দেবো with "অগ্রিম নিয়েছেন ৳৫০০.০০", dated 23/12/2026.

AC-M13.04-05 (negative). Given a data-entry user, when that user calls `GET /businesses/{b}/dues`, then `FORBIDDEN` is returned, and PG-A53 is not in that user's menu.

AC-M13.04-06 (offline). Given a phone offline since 14/12/2026 with 3 entries not yet sent, when রহিম opens PG-A53 on 21/12/2026, then the figures are those of the last sync with MSG-M13.01-11, the 3 entries are listed apart and not counted, and the ages are worked out from 21/12/2026.

AC-M13.04-07. Given `dues_summary_weekday` = 0 and the state of BR-M13.04-09, when 08:00 on Saturday 26/12/2026 comes, then রহিম, সেলিম and the viewer get NTF-25 with "পাবো ৳১৫,৮০০.০০ (৫ জন), দেবো ৳৩৬,২০০.০০ (৬ জন)" in the app, and the push shows no amount.

AC-M13.04-08 (concurrency). Given a collection from মতিন commits while the web page is loading, when the page finishes, then its totals are either all before or all after the collection, never a mix, and a reload shows the collection.

AC-M13.04-09. Given কালাম has a ৳1,000.00 advance of 19/12/2026 (WA-26-K7Q2-0001) and wages of ৳600.00 owed from each of 22/12/2026 and 23/12/2026, when PG-A53 is opened on 24/12/2026, then the wages tab shows one row for কালাম: দেবো ৳200.00 dated 23/12/2026, and no ledger entry is written.

AC-M13.04-10 (negative). Given `as_of` = 22/12/2026 sent on 21/12/2026, when the request reaches the server, then `VALIDATION_FAILED` is returned.

---

### M13.05 · Loans and দাদন

**M13.05 · Loans and দাদন · MS3 · Core · M13 (`core.ledger`) · depends on M13.11, M13.12, M13.08, M41.01, M41.03, M10.01, M12.01, M22.02, M25.03, M25.05 · tables `operations` (new types), `vouchers`, `voucher_lines`, `schedules`, `schedule_occurrences` (`done_voucher_id`, defined in M13.03), `party_balances`, `ledger_lines` · entity types `operation/borrowing`, `operation/dadan_taken`, `operation/lending`, `schedule/loan_due` (new), voucher types `loan_received`, `loan_repayment`, `loan_given`, `loan_recovery`**

**1. Description and user story**

Farmers borrow from a সমিতি, an NGO, a bank or a relative, take দাদন from a trader against the coming crop, and sometimes lend money to a neighbour. This feature keeps each such loan as one record with a number, the other person, the date, the terms, an optional instalment plan, and a balance that is read from the ledger, never typed. Money taken, repaid, lent and recovered is recorded with the four loan vouchers of Part 1 (LR, LP, LG, LC). A দাদন can be settled by handing over crop: the sale to the trader (M12.01) takes the amount off the দাদন. Instalments due are reminded in the morning, and a loan whose balance reaches zero is marked settled by itself.

Each loan is an operation of the generic engine (M41.01) of one of three new types, so it gets a number, a status, dates, a party, and the dimension `operation_id` that its vouchers and ledger lines carry [PROPOSED]. The loan's balance is the sum of the ledger lines on its loan account that carry its `operation_id`.

As a farmer, I want to note a loan the day I take it and see what is left after each instalment, so that I never pay twice or forget a due date. Example (sample): on 10/12/2026 রহিম takes ৳30,000.00 from "গ্রাম সমিতি"; the সমিতি keeps ৳300.00 as a form fee, so ৳29,700.00 comes into cash. He repays in 6 monthly instalments of ৳5,500.00 (৳5,000.00 principal and ৳500.00 service charge) from 10/01/2027.

As a farmer who took দাদন, I want to settle it with paddy and see that nothing is left, so that the trader and I agree. Example (sample): বশির gave ৳10,000.00 দাদন in September against 10 মণ of Aman paddy at ৳1,000.00 per মণ; on 16/12/2026 রহিম delivers 10 মণ and the দাদন is settled.

As an owner who lent money, I want to see who still owes me and how much, so that I can ask at the right time. Example: মতিন borrowed ৳8,000.00 on 13/12/2026 and returned ৳3,000.00 with ৳200.00 extra on 28/12/2026; ৳5,000.00 is left.

**2. Input fields**

New loan (PG-A51 "নতুন", PG-W18):

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `operation_type` | কী ধরনের / Kind | select: ঋণ নিলাম (`borrowing`), দাদন নিলাম (`dadan_taken`), ঋণ বা দাদন দিলাম (`lending`) | Y | A loan type (BR-M13.05-01) | The open tab of PG-A51 | — | `operations.operation_type` | Y |
| `code` | নম্বর / Number | read-only | Y | §3.0.10 with the type's prefix LN, DN or LD | Next local number | Business | `operations.code` | Y |
| `party_id` | কার কাছ থেকে / কাকে · From whom / To whom | picker or quick add (M10.01) | Y | Active party. The role `lender` (`borrowing`, `dadan_taken`) or `borrower` (`lending`) is added on save if missing [PROPOSED, OI-22] | — | — | `operations.party_id`; `vouchers.party_id` | Y |
| `name` | নাম / Name | string | Y | 2–120 characters | "{party} – {kind} {date}", e.g. "গ্রাম সমিতি – ঋণ ১০/১২/২০২৬" | — | `operations.name` | Y |
| `started_on` | কবে / Date | date | Y | Not in the future (BR-DATE-01) | Today | — | `operations.planned_start_on`, `started_on`; the voucher's `voucher_date` (an opening loan: `opening_date`) | Y |
| `amount` | কত টাকা / Amount | money | Y | 0.01–999,999,999,999.99. For an opening loan: the balance on the opening date | — | — | Principal; becomes the voucher lines (FR-M13.05-02, -03, -04) | Y |
| `account_id` | টাকা কোথায় এল / কোথা থেকে দিলেন · Received into / Paid from | select | Y unless opening | An active payment account (`is_payment_account`) | 1010 Cash | — | `voucher_lines.account_id` (line kind `payment`) | Y |
| `fee_deducted` | ঋণদাতা কেটে রাখলেন / Fee kept by the lender | money | N (`borrowing`, `dadan_taken` only) | 0.00 to amount − 0.01 (MSG-M13.05-09) | 0.00 | — | `charge` line on 5210 of the LR voucher (BR-M13.05-02) | Y |
| `is_opening` | আগে থেকে চলছে / Taken before using HisabDali | switch | N | Needs `core.ledger.opening.create`. When on, `account_id` and `fee_deducted` are hidden and `opening_date` is asked | Off | — | An `opening_balance` voucher instead of LR or LG (FR-M13.05-04) | N (online only, FR-M13.08-01) |
| `opening_date` | কোন তারিখের হিসাব / Balance as of | date | Y when `is_opening` | After the lock date and not after today (FR-M13.08-03) | The day after the lock date | — | `voucher_date` of the opening voucher | N |
| `due_on` | শোধের শেষ তারিখ / Final due date | date | N | ≥ `started_on` | The last instalment date if a plan is given | — | `operations.planned_end_on` | Y |
| `interest_terms` | সুদ বা চার্জের শর্ত / Interest or charge terms | text | N | ≤ 200 characters; information only (BR-M13.05-10) | — | — | `operations.meta.interest_terms` | Y |
| `item_id` | কোন ফসল দিয়ে শোধ / Crop to deliver | picker | N (`dadan_taken` only) | Active item of type `crop` or `crop_variety` | — | — | `operations.item_id` | Y |
| `planned_qty`, `unit_id` | কতটুকু ফসল / Crop promised | quantity + mass unit | N (`dadan_taken` only) | > 0; stored in the item's base unit (FR-M41.01-08) | Unit মণ | — | `operations.planned_qty` | Y |
| `agreed_rate` | ঠিক করা দাম / Agreed price | rate per unit | N (`dadan_taken` only) | 0.0001–9,999,999,999.9999, 4 decimals (BR-NUM-03); per the unit chosen | — | — | `operations.meta.agreed_rate`, `meta.agreed_rate_unit_id` (a default for the settling sale only; the sale line's own rate is what posts) | Y |
| `plan.freq` | কিস্তি কীভাবে / Instalments | select: একবারে, প্রতি সপ্তাহে, প্রতি মাসে | N | `once`, `weekly`, `monthly` | — | — | `schedules.rule.freq` of a `loan_due` schedule | Y |
| `plan.instalment_amount` | প্রতি কিস্তি / Each instalment | money | Y with a plan | 0.01–999,999,999,999.99 | — | — | `schedules.amount` | Y |
| `plan.first_due_on` | প্রথম কিস্তি / First instalment | date | Y with a plan | ≥ `started_on` | `started_on` + 1 month | — | `schedules.starts_on` | Y |
| `plan.count` | কয়টি কিস্তি / Number of instalments | integer | Y with a plan other than `once` | 1 to `loan.max_instalments` (520) | — | — | `schedules.rule.count` | Y |
| `plan.remind_before_days` | কত দিন আগে জানাবে / Remind days before | integer | N | 0–30 | `loan.default_remind_before_days` (3) | — | `schedules.remind_before_days` | Y |
| `notes` | নোট / Note | string | N | ≤ 500 characters | — | — | `vouchers.notes` of the first voucher | Y |
| `version` | — | integer | Y for update | FR-ID-05 | — | — | `operations.version` | Y |

Money on a loan (PG-A72 "কিস্তি দিলাম" or "ফেরত পেলাম", "আরও নিলাম" or "আরও দিলাম"):

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `operation_id` | কোন ঋণ / Which loan | picker or context | Y | A loan of the business; online, `active` for a further draw (FR-M13.05-10) | The loan open on PG-A72 | — | `vouchers.operation_id` | Y |
| `voucher_type` | কী হলো / What happened | fixed by the button | Y | `loan_repayment` or `loan_received` (borrowing, দাদন); `loan_recovery` or `loan_given` (lending) | — | — | `vouchers.voucher_type` | Y |
| `voucher_date` | তারিখ / Date | date | Y | Not in the future | Today | — | `vouchers.voucher_date` | Y |
| `principal` | আসল / Principal | money | N | 0.00 to the loan's balance online (FR-M13.05-08); principal + interest > 0.00 (MSG-M13.05-19) | The instalment amount when opened from a reminder | — | `payment` line `amount` | Y |
| `interest` | সুদ বা চার্জ / Interest or charge | money | N | 0.00–999,999,999,999.99 | The interest of this loan's previous repayment, else 0.00 | — | LP: `charge` line on 5210; LC: linked `income` voucher on 4090 (FR-M13.05-07) | Y |
| `account_id` | কীভাবে / Paid or received by | select | Y | An active payment account | 1010 Cash | — | `payment` line `account_id`; `paid_from_account_id` of the charge line | Y |
| `occurrence` | কোন কিস্তি / Which instalment | context | N | A `pending` or `missed` occurrence of this loan's `loan_due` schedule | From the reminder | One voucher per occurrence | `schedule_occurrences.done_voucher_id` (M13.03) | Y |
| `notes` | নোট / Note | string | N | ≤ 500 characters | — | — | `vouchers.notes` | Y |
| `reason` | বাতিলের কারণ / Reason to reverse | string | Y on reverse | 10–250 characters | — | — | `vouchers.reversal_reason` | Y |

The loan account (2100, 2110 or 1120) is never chosen by the user: it comes from the loan's type (BR-M13.05-01). `interest_terms` and `agreed_rate` are descriptive; what posts is always a voucher line (Plan rule 19).

**3. Workflow and functional requirements**

1. PG-A51 shows three tabs: "নেওয়া ঋণ", "দাদন" and "দেওয়া ঋণ". Each row shows the number, party, balance, next instalment and a red "তারিখ পার" chip when an instalment is missed or the final due date has passed with money left. Each tab shows its total. Offline, the list reads the synced balances plus unsent local entries, marked "আনুমানিক" (MSG-M13.05-05).
2. "নতুন" opens the form. Saving writes, in one transaction: the loan (status `active`), its first voucher (LR or LG, or an opening-balance voucher for a loan taken earlier), the party role if missing, and the `loan_due` schedule if a plan was given. Offline, one op carries all of them with their client IDs and numbers; a loan taken earlier needs internet, because opening balances are online only (FR-M13.08-01).
3. PG-A72 (loan detail) shows the terms, the statement (each voucher with principal in, principal out, interest and the balance after it), the instalments with their status, and the actions: "কিস্তি দিলাম" or "ফেরত পেলাম", "আরও নিলাম" or "আরও দিলাম", "ফসল দিয়ে শোধ" (দাদন only, opens the sale form of M12.01), "শর্ত বদলান", and reversal of a line.
4. At 07:00 the reminder job of M41.03 sends NTF-18 for instalments to pay and NTF-26 for instalments to collect. Tapping opens the money form prefilled from the occurrence; saving it marks the occurrence `done`.
5. When the balance reaches ৳0.00, the loan becomes `settled` in the same transaction, its open schedule is completed, and MSG-M13.05-03 is shown.

FR-M13.05-01. A loan shall be an operation (M41.01) of type `borrowing`, `dadan_taken` or `lending`, with a party, a code made by §3.0.10 with the type's prefix, and the status flow of BR-M13.05-01.

FR-M13.05-02. Saving a new loan that is not an opening loan shall, in one transaction, save the operation and one voucher with header `party_id` = the loan's party and `operation_id` = the loan: `loan_received` (LR) for `borrowing` and `dadan_taken`, `loan_given` (LG) for `lending`, with one or more `payment` lines, posted by the rules of BR-M13.05-02.

FR-M13.05-03. A fee kept by the lender shall be a `charge` line of the LR voucher on 5210 with `paid_from_account_id` = the loan's account and the loan's `operation_id`; the server shall set the payment line to amount − fee. This is the only voucher type whose charge may be paid from a non-payment account [PROPOSED-G4].

FR-M13.05-04. For an opening loan the service shall create online, through the opening-balance service of M13.08 (FR-M13.08-01) and instead of LR or LG, an `opening_balance` voucher dated the `opening_date` the user enters, after the lock date and not after today (FR-M13.08-03), with one `account` line on the loan's account, side `credit` (`borrowing`, `dadan_taken`) or `debit` (`lending`), carrying the party and the loan's `operation_id`, against 3030; the user needs both `core.ledger.loan.create` and `core.ledger.opening.create`.

FR-M13.05-05. A loan's balance shall be computed, never stored: Σ (credit − debit) for `borrowing` and `dadan_taken`, Σ (debit − credit) for `lending`, over `ledger_lines` on the loan's account with `operation_id` = the loan (index `business_id, operation_id`). Interest and charge lines never change the balance.

FR-M13.05-06. A repayment (LP) shall carry `payment` lines for the principal and, if interest is entered, one `charge` line on 5210 with `paid_from_account_id` = the payment account and the loan's `operation_id`; at least one of the two shall be above ৳0.00.

FR-M13.05-07. A recovery (LC) shall carry `payment` lines for the principal. Interest received shall be saved in the same transaction as a linked `income` voucher (M13.03) on 4090 with the borrower's `party_id`, the loan's `operation_id` and `ref_voucher_id` = the LC voucher; a cost paid by the business to receive the money (for example a cash-out fee) is a `charge` line of the LC on 5220.

FR-M13.05-08. Online, a principal above the loan's balance shall be refused with MSG-M13.05-02; the balance is read after locking the loan's `operations` row `FOR UPDATE`. Through sync such an entry shall be accepted, flagged `overpaid`, and the loan shows a negative balance with MSG-M13.05-06.

FR-M13.05-09. After every posting or reversal that carries a loan's `operation_id` on its loan account, the service shall, in the same transaction, set the loan to `settled` with `ended_on` = the voucher date when the balance is exactly ৳0.00, and back to `active` with `ended_on` cleared when a settled loan's balance is no longer ৳0.00 (MSG-M13.05-04). There are no manual transitions [PROPOSED].

FR-M13.05-10. A further LR or LG on an `active` loan shall be allowed. Online, any new voucher on a `settled` loan shall be refused with MSG-M13.05-16; through sync it shall be accepted and flagged `closed_operation` (FR-M41.01-06), and FR-M13.05-09 reopens the loan.

FR-M13.05-11. An instalment plan shall create one `loan_due` schedule (M41.03) with `operation_id` = the loan, `party_id`, `amount` = the instalment and the rule of the plan; its occurrences, missed rule and reminders follow M41.03 with the audience of BR-M13.05-04.

FR-M13.05-12. A voucher saved from an occurrence shall set that occurrence to `done` with `done_voucher_id`; reversing the voucher shall set the occurrence back to `pending`, or `missed` if its date plus 3 days has passed (FR-M41.03-04).

FR-M13.05-13. A sale (M12.01) shall accept one set-off `payment` line on 2110 when its customer is the party of an `active` `dadan_taken` loan; the line carries `party_id` = the customer and `operation_id` = that loan; its amount shall not exceed the sale's total (MSG-M13.05-12) nor, online, the loan's balance (MSG-M13.05-11); it is offered only to holders of `core.ledger.loan.create`, and the server refuses a set-off line from any other user with `FORBIDDEN` (BR-M13.05-06, BR-M13.05-13).

FR-M13.05-14. Changing a loan's name, final due date, interest terms, crop terms or instalment plan shall need `core.ledger.loan.update`, post nothing, and regenerate the schedule's pending future occurrences (FR-M41.03-07).

FR-M13.05-15. Any loan voucher shall be reversed by `core.ledger.loan.reverse` with a reason, dated by BR-POST-04. Online, reversing the first LR or LG of a loan shall be refused with MSG-M13.05-07 while later repayments, recoveries or set-offs on the loan are not reversed. Reversing an LC reverses its linked interest voucher in the same transaction.

FR-M13.05-16. A loan may be deleted only under FR-M41.01-07 (no voucher, schedule or ledger line refers to it); a loan whose vouchers were all reversed stays as `settled` history.

FR-M13.05-17. Loans shall appear in the party ledger (M10.02) and in receivables and payables (M13.04) through `party_balances` on 2100, 2110 and 1120; the totals of PG-A51 per tab shall equal the sum of those balances.

FR-M13.05-18. Interest and charges (5210) and interest received (4090) shall carry the loan's `operation_id`, never a crop cycle's, so they are farm finance costs and income and no crop's production cost [PROPOSED, OI-125].

FR-M13.05-19. PG-W18 shall show the same lists and detail as PG-A51 and PG-A72, with print and Excel export of a loan's statement for holders of `core.ledger.loan.export`.

**4. Business rules**

BR-M13.05-01. Loan types (additions to Part 1 §5.6) [PROPOSED]:

| type_key | BN | EN | Prefix | Loan account | Party role | Money vouchers | Statuses |
|---|---|---|---|---|---|---|---|
| `borrowing` | নেওয়া ঋণ | Loan taken | LN | 2100 নেওয়া ঋণ | `lender` | LR in, LP out | active ⇄ settled (system) |
| `dadan_taken` | নেওয়া দাদন | দাদন taken | DN | 2110 নেওয়া দাদন | `lender` | LR in, LP out, sale set-off | same |
| `lending` | দেওয়া ঋণ বা দাদন | Loan or দাদন given | LD | 1120 দেওয়া ঋণ ও দাদন | `borrower` | LG out, LC in | same |

The loan account comes from the type's `entity_types.rules.loan_account_code`, so the posting rule never reads JSONB. Name template "{party} – {kind} {date}". The module of all three types is `core.ledger`.

BR-M13.05-02. Posting rules [PROPOSED-G4]:

| Rule key | Voucher | Debit | Credit | Dimensions |
|---|---|---|---|---|
| `loan_received.v1` | `loan_received` LR | Payment account(s): money received; 5210: fee kept by the lender | 2100 (`borrowing`) or 2110 (`dadan_taken`): principal = received + fee | `party_id` = lender on the loan-account line; `operation_id` = the loan on the loan-account and 5210 lines |
| `loan_repayment.v1` | `loan_repayment` LP | 2100 or 2110: principal; 5210: interest or charge | Payment account(s): principal + interest | Same |
| `loan_given.v1` | `loan_given` LG | 1120: principal | Payment account(s) | `party_id` = borrower and `operation_id` = the loan on the 1120 line |
| `loan_recovery.v1` | `loan_recovery` LC | Payment account(s): principal; 5220: cost paid to receive it, if any | 1120: principal; the payment account: that cost | Same |
| `income.v1` (M13.03), linked | `income` IN with `ref_voucher_id` = the LC | Payment account: interest received | 4090 Other income | `party_id` = borrower, `operation_id` = the loan |
| `sale.v1` set-off (M12.01) | `sale` SL | 2110: the set-off amount | The sale's own credits | `party_id` = lender, `operation_id` = the দাদন, on the 2110 line |
| `opening_balance.v1` (M13.08) | `opening_balance` OB | 3030 (taken) or 1120 (given) | 2100 or 2110 (taken) or 3030 (given) | Party and loan on the loan-account line |

All accounts 2100, 2110 and 1120 require a party (Part 1 §5.6); the loan's party is always used.

BR-M13.05-03. Loan taken (sample). On 10/12/2026 রহিম saves LN-26-K7Q2-0001 "গ্রাম সমিতি – ঋণ ১০/১২/২০২৬", party "গ্রাম সমিতি" (`…p31`), amount ৳30,000.00, fee kept ৳300.00, received into 1010 Cash, interest terms "প্রতি কিস্তিতে ৫০০ টাকা সার্ভিস চার্জ" [sample terms, OI-124]. The server sets the payment line to 30,000.00 − 300.00 = ৳29,700.00. LR-26-K7Q2-0001:

| Account | Debit | Credit | party_id | operation_id |
|---|---|---|---|---|
| 1010 নগদ টাকা / Cash | 29,700.00 | | — | — |
| 5210 ঋণের খরচ ও সুদ / Loan charges and interest | 300.00 | | — | LN-26-K7Q2-0001 |
| 2100 নেওয়া ঋণ / Loans taken | | 30,000.00 | গ্রাম সমিতি | LN-26-K7Q2-0001 |
| **Total** | **30,000.00** | **30,000.00** | | |

Balance after: ৳30,000.00. The party "গ্রাম সমিতি" gets the role `lender`.

BR-M13.05-04. Instalment plan and reminders (sample; the plan is storyline, its reminders fall after December 2026). The plan of BR-M13.05-03 is monthly, 6 instalments of ৳5,500.00 from 10/01/2027, reminded 3 days before. The server creates schedule `loan_due` "সমিতির কিস্তি" with `starts_on` 10/01/2027, rule `{freq: monthly, interval: 1, count: 6}`, `amount` 5,500.00 and `operation_id` = LN-26-K7Q2-0001, and `due_on` of the loan = 10/06/2027. Occurrences: 10/01, 10/02, 10/03, 10/04, 10/05 and 10/06/2027; with the 60-day horizon, the first exists at once (10/12/2026 + 60 days = 08/02/2027) and the second appears at the nightly run of 12/12/2026. Reminder audience (`entity_types.rules.reminder_audience` of `loan_due`): holders of `core.ledger.loan.create` (owner and manager). From 07/01/2027 to 10/01/2027 at 07:00 they get NTF-18 in the app: "টাকা দেওয়ার দিন · গ্রাম সমিতি-কে ৳৫,৫০০.০০ (সমিতির কিস্তি)"; the push shows only a count. For a `lending` loan the same job sends NTF-26: "টাকা পাওয়ার দিন · {party}-এর কাছ থেকে ৳{amount} ({title})".

BR-M13.05-05. Repayment (what-if after the December 2026 storyline; it changes none of its balances). On 10/01/2027 রহিম taps the reminder and saves LP-26-K7Q2-0001: principal ৳5,000.00 and interest ৳500.00, both from 1010 Cash.

| Account | Debit | Credit | party_id | operation_id |
|---|---|---|---|---|
| 2100 নেওয়া ঋণ / Loans taken | 5,000.00 | | গ্রাম সমিতি | LN-26-K7Q2-0001 |
| 5210 ঋণের খরচ ও সুদ / Loan charges and interest | 500.00 | | — | LN-26-K7Q2-0001 |
| 1010 নগদ টাকা / Cash | | 5,500.00 | — | — |
| **Total** | **5,500.00** | **5,500.00** | | |

The voucher's `total` and `paid_total` are ৳5,000.00 (the principal); the ৳500.00 charge is outside them (M13.12). Balance after: 30,000.00 − 5,000.00 = ৳25,000.00. The occurrence of 10/01/2027 becomes `done` with `done_voucher_id` = LP-26-K7Q2-0001. If all 6 instalments are paid this way, the loan costs ৳300.00 + 6 × ৳500.00 = ৳3,300.00 in 5210, and the sixth repayment settles it.

BR-M13.05-06. দাদন settled with crop (sample) [UNVERIFIED practice, OI-123]. বশির (`…p30`), a trader, gave রহিম ৳10,000.00 on 15/09/2026, before রহিম used HisabDali, against 10 মণ (400.000 kg) of Aman paddy at an agreed ৳1,000.00 per মণ. On 09/12/2026 রহিম saves DN-26-K7Q2-0001 as an opening loan: `started_on` 15/09/2026, item ব্রি ধান ৪৯, `planned_qty` 400.000 kg, agreed rate ৳1,000.00 per মণ. He enters 01/12/2026, the first day after the lock date, as the opening date (FR-M13.08-03), and the service posts opening voucher OB-26-K7Q2-0031 dated 01/12/2026: Dr 3030 Opening balance equity ৳10,000.00 / Cr 2110 নেওয়া দাদন ৳10,000.00 (party বশির, operation DN-26-K7Q2-0001); debit total ৳10,000.00 = credit total ৳10,000.00.

On 16/12/2026 রহিম taps "ফসল দিয়ে শোধ": the sale form opens with customer বশির, ব্রি ধান ৪৯, 10 মণ and rate ৳1,000.00 per মণ. He saves sale SL-26-K7Q2-0044 from lot LT-26-K7Q2-0001 (CC-26-K7Q2-0003, PL-001): 10 × ৳1,000.00 = ৳10,000.00, set-off ৳10,000.00 from DN-26-K7Q2-0001, nothing in cash, nothing due. COGS at the average of the storyline, 400.000 × 15.2400 = ৳6,096.00:

| Account | Debit | Credit | party_id | operation_id | asset_id |
|---|---|---|---|---|---|
| 2110 নেওয়া দাদন / দাদন received | 10,000.00 | | বশির | DN-26-K7Q2-0001 | — |
| 4010 ফসল বিক্রি / Crop sales | | 10,000.00 | বশির | CC-26-K7Q2-0003 | PL-001 |
| 5010 বিক্রিত পণ্যের খরচ / COGS | 6,096.00 | | — | CC-26-K7Q2-0003 | PL-001 |
| 1210 ফসল মজুদ / Produce stock | | 6,096.00 | — | — | — |
| **Total** | **16,096.00** | **16,096.00** | | | |

DN-26-K7Q2-0001's balance becomes ৳0.00 and it is `settled` on 16/12/2026 in the same transaction. Stock of ব্রি ধান ৪৯ falls by 400.000 kg and ৳6,096.00, from 1,380.000 kg worth ৳21,031.20 to 980.000 kg worth ৳14,935.20 at the unchanged average 15.2400; LT-26-K7Q2-0001 falls from 600.000 kg to 200.000 kg. What-if: had he delivered 12 মণ (৳12,000.00), the set-off would still be ৳10,000.00 and ৳2,000.00 would be paid in cash or stay due; if 8 মণ (৳8,000.00), ৳2,000.00 of দাদন would remain.

BR-M13.05-07. Loan given (sample). On 13/12/2026 রহিম lends মতিন (`…p33`) ৳8,000.00 from cash: LD-26-K7Q2-0001 and LG-26-K7Q2-0001, Dr 1120 দেওয়া ঋণ ও দাদন ৳8,000.00 (party মতিন, operation LD-26-K7Q2-0001) / Cr 1010 Cash ৳8,000.00; debit total ৳8,000.00 = credit total ৳8,000.00. On 28/12/2026 মতিন returns ৳3,000.00 and gives ৳200.00 extra, all in cash. The server saves in one transaction:

| Voucher | Account | Debit | Credit | party_id | operation_id |
|---|---|---|---|---|---|
| LC-26-K7Q2-0001 | 1010 নগদ টাকা / Cash | 3,000.00 | | — | — |
| LC-26-K7Q2-0001 | 1120 দেওয়া ঋণ ও দাদন / Loans and দাদন given | | 3,000.00 | মতিন | LD-26-K7Q2-0001 |
| IN-26-K7Q2-0004 (`ref_voucher_id` = LC-26-K7Q2-0001) | 1010 নগদ টাকা / Cash | 200.00 | | — | — |
| IN-26-K7Q2-0004 | 4090 অন্যান্য আয় / Other income | | 200.00 | মতিন | LD-26-K7Q2-0001 |
| | **Total** | **3,200.00** | **3,200.00** | | |

Each entry balances by itself (৳3,000.00 and ৳200.00). Balance after: 8,000.00 − 3,000.00 = ৳5,000.00.

BR-M13.05-08. Paying more than is left (what-if after December 2026) [PROPOSED]. With LN-26-K7Q2-0001 at ৳5,000.00 before the sixth instalment, an online principal of ৳6,000.00 is refused with MSG-M13.05-02. If রহিম and সেলিম, both offline, each record the sixth instalment of ৳5,000.00 on 10/06/2027, both arrive and both post: the first settles the loan, the second is flagged `overpaid`, `closed_operation` and `possible_duplicate` (M25.03), the balance becomes −৳5,000.00, the loan is `active` again and PG-A72 shows MSG-M13.05-06 until one of them is reversed, which settles the loan again.

BR-M13.05-09. Reversal dates and order (what-if, continuing BR-M13.05-05). With lock date 30/11/2026, reversing LP-26-K7Q2-0001 (10/01/2027) on 12/01/2027 is dated 10/01/2027 (after the lock date, BR-POST-04): Dr 1010 ৳5,500.00 / Cr 2100 ৳5,000.00, Cr 5210 ৳500.00; totals ৳5,500.00 each; the balance returns to ৳30,000.00 and the occurrence of 10/01/2027 becomes `pending` again, because 10/01/2027 + 3 days = 13/01/2027 has not yet passed (FR-M41.03-04); from 14/01/2027 it is `missed`. Reversing LR-26-K7Q2-0001 while LP-26-K7Q2-0001 still stands is refused online (MSG-M13.05-07), because it would leave the loan at −৳5,000.00.

BR-M13.05-10. Interest is recorded when it is paid or received [PROPOSED, OI-124]. R1 does not compute interest due, accrue unpaid interest or split an instalment by a formula. The form fills the interest part from the loan's previous repayment, and the user corrects it. Savings that an NGO requires with each instalment are not a repayment: they are money moved to a savings account of the business (a payment account set up in M13.02, moved with a transfer, M13.08) [UNVERIFIED, OI-124].

BR-M13.05-11. Finance cost is not crop cost [PROPOSED, OI-125]. A 5210 line carries the loan's `operation_id`, so it is in the farm's profit (M13.06) but in no crop cycle's cost and in no harvest estimate (BR-M13.07-06 counts lines by the cycle's `operation_id`). A loan given that will never come back stays on 1120 in R1; there is no write-off voucher (OI-125).

BR-M13.05-12. What is not a loan. Money given to a worker against wages is an advance (M07.03, 1110). A credit sale is a receivable (1100, M12.01) and a credit purchase a payable (2010, M11.01). Crop received as rent or a share is not a loan (M05.03). A loan is money lent or borrowed as money, or দাদন against crop.

BR-M13.05-13. দাদন set-off on a sale [PROPOSED]. One set-off line per sale; the customer must be the party of the দাদন; if the customer has several active দাদন loans, the oldest by `started_on` is proposed and the user may choose another. The set-off amount defaults to the smaller of the sale total and the loan's balance. Online the balance is read with the loan's row locked; through sync a set-off above the balance is accepted, the sale is flagged `set_off_over` (M13.12) and the loan `overpaid` (FR-M13.05-08). Only a `dadan_taken` loan (2110) can be set off by a sale; a `borrowing` loan is repaid with money. Reversing the sale (M12.01) reverses the set-off and FR-M13.05-09 reopens the loan.

**5. Ledger and stock effect**

| Event | Debit | Credit | Example (totals) |
|---|---|---|---|
| Loan taken (LR) | Payment account; 5210 for a fee kept | 2100 or 2110 (lender, loan) | BR-M13.05-03: ৳30,000.00 = ৳30,000.00 |
| Instalment paid (LP) | 2100 or 2110; 5210 interest | Payment account | BR-M13.05-05: ৳5,500.00 = ৳5,500.00 |
| দাদন settled with crop (SL set-off) | 2110; 5010 | 4010; 1210 | BR-M13.05-06: ৳16,096.00 = ৳16,096.00 |
| Opening loan (OB) | 3030 or 1120 | 2100, 2110 or 3030 | BR-M13.05-06: ৳10,000.00 = ৳10,000.00 |
| Loan given (LG) | 1120 (borrower, loan) | Payment account | BR-M13.05-07: ৳8,000.00 = ৳8,000.00 |
| Recovered with interest (LC + IN) | Payment account | 1120; 4090 | BR-M13.05-07: ৳3,200.00 = ৳3,200.00 |
| Reversal | The original lines swapped | | BR-M13.05-09: ৳5,500.00 = ৳5,500.00 |

Reversals are dated by BR-POST-04. Entries reaching the server offline dated on or before the lock date are posted the day after it with `posted_late` (BR-POST-08). Stock moves only on a set-off sale, through M12.01 (`sale_out`).

**6. Status flow** (loan: operation statuses from BR-M13.05-01; vouchers: `posted` → `reversed`, Part 1; occurrences: M41.03)

| From | To | Who | Condition | Side effects |
|---|---|---|---|---|
| (new) | loan `active`; first voucher `posted` | `core.ledger.loan.create` (+ `core.ledger.opening.create` for an opening loan) | Valid | Posting; role added; `loan_due` schedule created |
| `active` | `settled` | System (FR-M13.05-09) | Balance exactly ৳0.00 after a posting or reversal | `ended_on` set; open `loan_due` schedule `completed`; MSG-M13.05-03 |
| `settled` | `active` | System (FR-M13.05-09) | Balance not ৳0.00 after a reversal or a synced entry | `ended_on` cleared; MSG-M13.05-04; a completed schedule is not reopened (the user adds a new plan) |
| voucher `posted` | `reversed` | `core.ledger.loan.reverse` (a set-off sale: `core.sales.sale.reverse`) | Reason; FR-M13.05-15 order | Reversal posted; occurrence back to `pending` or `missed` |
| occurrence `pending` or `missed` | `done` | The voucher saved from it | — | `done_voucher_id` set |

**7. Permissions** (§2.3 row "Loans and দাদন": Owner and Manager V C X R, Data entry —, Viewer V X)

| Key | Label (BN / EN) | Owner | Manager | Data entry | Viewer |
|---|---|---|---|---|---|
| `core.ledger.loan.view` | ঋণ ও দাদন দেখা / View loans and দাদন | ✓ | ✓ | — | ✓ |
| `core.ledger.loan.create` | ঋণ ও দাদন লেখা, কিস্তি ও ফেরত লেখা / Record loans, instalments and recoveries | ✓ | ✓ | — | — |
| `core.ledger.loan.update` | ঋণের শর্ত বদল / Change loan terms | ✓ | ✓ | — | — |
| `core.ledger.loan.reverse` | ঋণের এন্ট্রি বাতিল / Reverse a loan entry | ✓ | ✓ | — | — |
| `core.ledger.loan.export` | ঋণের হিসাব প্রিন্ট ও export / Print and export loans | ✓ | ✓ | — | ✓ |

`core.ledger.loan.update` changes only terms and plans, never money; §2.3 gives this row no E, so the key is proposed as a correction of that row (end of this part). The keys are also the keys of the operation types `borrowing`, `dadan_taken`, `lending` and the schedule type `loan_due` (FR-M41.01-01). Data entry does not see the দাদন set-off on the sale form (FR-M13.05-13).

**8. Messages**

| ID | Key | Bangla | English |
|---|---|---|---|
| MSG-M13.05-01 | `core.ledger.loan.saved` | {party}-এর সাথে {kind} {code} লেখা হলো: {amount} | {kind} {code} with {party} saved: {amount} |
| MSG-M13.05-02 | `core.ledger.loan.more_than_balance` | {code}-এ আসল বাকি আছে {balance}; এর বেশি আসল লেখা যাবে না | {code} has {balance} of principal left; you cannot enter more principal than that |
| MSG-M13.05-03 | `core.ledger.loan.settled` | {code} পুরো শোধ হয়ে গেছে | {code} is fully settled |
| MSG-M13.05-04 | `core.ledger.loan.reopened` | {code} আবার খোলা হলো: বাকি {balance} | {code} is open again: {balance} left |
| MSG-M13.05-05 | `core.ledger.loan.balance_estimate` | ঋণের বাকি আনুমানিক; {count}টি এন্ট্রি এখনো পাঠানো বাকি | Loan balance is an estimate; {count} entries are not sent yet |
| MSG-M13.05-06 | `core.ledger.loan.overpaid` | {code}-এর হিসাবে বাকির চেয়ে {extra} বেশি লেখা হয়েছে। একই কিস্তি দুবার লেখা হয়েছে কি না দেখুন। | {extra} more than the balance has been entered on {code}. Check whether one instalment was entered twice. |
| MSG-M13.05-07 | `core.ledger.loan.reverse_later_first` | এই ঋণে পরে কিস্তি বা ফেরত লেখা আছে। আগে সেগুলো বাতিল করুন। | This loan has later instalments or recoveries. Reverse those first. |
| MSG-M13.05-08 | `core.ledger.loan.reverse_confirm` | {code}-এর {amount}-এর এন্ট্রি বাতিল করবেন? ঋণের বাকি বদলে যাবে। কারণ লিখুন। | Reverse the entry of {amount} on {code}? The loan balance will change. Give a reason. |
| MSG-M13.05-09 | `core.ledger.loan.fee_too_high` | কেটে রাখা ফি ঋণের টাকার চেয়ে কম হতে হবে | The fee kept must be less than the loan amount |
| MSG-M13.05-10 | `core.ledger.loan.dadan_offer` | {party}-এর দাদন বাকি {balance} ({code})। এই বিক্রি থেকে কাটবেন? | {party} has {balance} of দাদন outstanding ({code}). Take it off this sale? |
| MSG-M13.05-11 | `core.ledger.loan.setoff_above_balance` | দাদনের বাকি {balance}; এর বেশি কাটা যাবে না | The দাদন balance is {balance}; you cannot take off more than that |
| MSG-M13.05-12 | `core.ledger.loan.setoff_above_sale` | বিক্রির মোট {total}-এর বেশি দাদন থেকে কাটা যাবে না | You cannot take more than the sale total {total} off the দাদন |
| MSG-M13.05-13 | `core.ledger.loan.opening_hint` | আগে নেওয়া বা দেওয়া ঋণ: শুরুর তারিখে যত বাকি ছিল তা লিখুন। নগদ বা ব্যাংকে কিছু ঢুকবে না। | A loan from before: enter what was left on the opening date. Nothing goes into cash or bank. |
| MSG-M13.05-14 | `core.ledger.loan.plan_saved` | {count}টি কিস্তি, প্রতিটি {amount}; প্রথমটি {date} | {count} instalments of {amount} each; the first on {date} |
| MSG-M13.05-15 | `core.ledger.loan.overdue` | {code}: {count}টি কিস্তির তারিখ পার হয়ে গেছে | {code}: {count} instalments are past their date |
| MSG-M13.05-16 | `core.ledger.loan.settled_new_loan` | {code} শোধ হয়ে গেছে; আবার টাকা নিলে বা দিলে নতুন ঋণ খুলুন | {code} is settled; open a new loan for new money |
| MSG-M13.05-17 | `core.ledger.loan.interest_is_expense` | সুদ বা চার্জ খরচ হিসেবে যাবে; এতে ঋণের বাকি কমবে না | Interest or charges are an expense; they do not reduce the loan |
| MSG-M13.05-18 | `core.ledger.loan.terms_changed` | শর্ত বদলানো হলো; সামনের কিস্তির তারিখ নতুন করে বানানো হলো | Terms changed; future instalment dates were made again |
| MSG-M13.05-19 | `core.ledger.loan.amount_needed` | আসল বা সুদ, অন্তত একটিতে টাকা লিখুন | Enter an amount for the principal or the interest |
| MSG-M13.05-20 | `core.ledger.loan.not_for_wages` | শ্রমিককে মজুরির আগাম দিলে "মজুরির অগ্রিম" ব্যবহার করুন, ঋণ নয় | For money paid to a worker ahead of wages, use "wage advance", not a loan |

Also used: MSG-M41.01-04 (delete refused), MSG-M25.03-01 and MSG-M25.03-02 (look-alike), MSG-M13.11-01 (posted late), MSG-M13.11-02 (already reversed), MSG-M13.11-04 (reason), `core.validation.required`, `core.validation.max`.

**9. Edge cases**

| Category | Case | Expected behaviour |
|---|---|---|
| Empty data | No loan yet | PG-A51 shows "কোনো ঋণ নেই" and "নতুন" (Part 1 §4.3) |
| Empty data | Repayment with principal 0.00 and interest 0.00 | MSG-M13.05-19; nothing saved |
| Duplicates | Two phones offline record the same instalment for LN-26-K7Q2-0001 on the same date | Both posted; the second flagged `possible_duplicate` by the look-alike rule (type, party, loan, date, amount; M25.03) and `overpaid` if the balance went below ৳0.00; "এটি বাতিল করুন" reverses it |
| Duplicates | The same দাদন is entered as a new loan on two phones | Two loans; the second flagged `possible_duplicate` (same type, party, start date and amount); the owner reverses its voucher and the empty loan can be deleted |
| Deleting a referenced record | The owner archives বশির while DN-26-K7Q2-0001 has a balance | Refused by the party archive rule of M10.01 (balance not zero) |
| Deleting a referenced record | Delete LN-26-K7Q2-0001, which has vouchers | MSG-M41.01-04 (FR-M41.01-07) |
| Cancellation | The user leaves the loan form | Nothing saved; no number used on the server (the phone's sequence may skip one, §3.0.10) |
| Cancellation | Reverse LC-26-K7Q2-0001 | LC and its linked IN-26-K7Q2-0004 are both reversed; the balance returns to ৳8,000.00 |
| Concurrency | Owner and manager online pay the last ৳5,000.00 of LN-26-K7Q2-0001 at the same moment | The loan row is locked; the first settles the loan; the second sees ৳0.00 left and gets MSG-M13.05-16 |
| Concurrency | The manager changes the plan on the web while the owner pays an instalment on the phone | The plan update checks `version`; the payment does not change the loan row's version; both succeed; the paid occurrence stays `done` |
| 7 days offline | Instalments come due while the phone is offline | The app computes occurrences and reminders from the synced schedule (FR-M41.03-08); payments queue; PG-A51 shows MSG-M13.05-05 until sent |
| Module disabled | `core.sales` is switched off [OI-06] | The দাদন can only be repaid with money (LP); "ফসল দিয়ে শোধ" is hidden. `core.ledger` itself cannot be switched off (Part 1 §2.2) |
| Permission removed | The manager loses `core.ledger.loan.create` with an unsent repayment | Rejected at sync with `FORBIDDEN` and shown under Not sent (PG-A66); the owner may enter it |
| Closed period | Lock date 30/11/2026; an online repayment dated 28/11/2026 | `PERIOD_LOCKED` (BR-POST-07); the same from an offline phone posts on 01/12/2026 with `posted_late` and MSG-M13.11-01 |
| Mixed digits | Amount "৩০,০০০", fee "৩০০", crop "১০ মণ" | 30000.00, 300.00 and 400.000 kg (BR-TXT-03) |
| Very large values | A loan of ৳999,999,999,999.99 with a fee of ৳0.01 | Fits the money type; payment line ৳999,999,999,999.98 |
| Very large values | A weekly plan of 521 instalments | Refused with `core.validation.max` (`loan.max_instalments` 520) |

**10. API**

```
POST /businesses/{b}/loans                                       core.ledger.loan.create (+ core.ledger.opening.create when "is_opening")
→ { "id": "0193f2…l01", "code": "LN-26-K7Q2-0001", "operation_type": "borrowing", "party_id": "…p31",
    "name": "গ্রাম সমিতি – ঋণ ১০/১২/২০২৬", "started_on": "2026-12-10", "amount": "30000.00", "fee_deducted": "300.00",
    "account_id": "…a1010", "interest_terms": "প্রতি কিস্তিতে ৫০০ টাকা সার্ভিস চার্জ",
    "plan": { "freq": "monthly", "instalment_amount": "5500.00", "first_due_on": "2027-01-10", "count": 6, "remind_before_days": 3 },
    "voucher": { "id": "0193f2…v51", "number": "LR-26-K7Q2-0001" }, "schedule": { "id": "0193f2…s51" } }
← 201 { "id": "0193f2…l01", "status": "active", "balance": "30000.00", "received": "29700.00", "due_on": "2027-06-10",
        "voucher_id": "0193f2…v51", "schedule_id": "0193f2…s51", "next_due_on": "2027-01-10", "flags": [], "version": 1 }
← 422 VALIDATION_FAILED with "rule": "server_computed" when the body carries the payment line amount or "balance"

POST /businesses/{b}/vouchers                                    core.ledger.loan.create
→ { "id": "0193f3…v52", "voucher_type": "loan_repayment", "number": "LP-26-K7Q2-0001", "voucher_date": "2027-01-10",
    "party_id": "…p31", "operation_id": "0193f2…l01", "occurrence_id": "0193f3…oc61",
    "lines": [ { "line_kind": "payment", "account_id": "…a1010", "amount": "5000.00" },
               { "line_kind": "charge", "account_id": "…a5210", "paid_from_account_id": "…a1010", "amount": "500.00" } ] }
← 201 { "id": "0193f3…v52", "status": "posted", "total": "5000.00",
        "loan": { "id": "0193f2…l01", "balance": "25000.00", "status": "active" }, "flags": [], "version": 1 }
← 422 VALIDATION_FAILED (MSG-M13.05-02) when the principal is above the balance online

POST /businesses/{b}/vouchers                                    core.ledger.loan.create
→ { "id": "0193f4…v53", "voucher_type": "loan_recovery", "number": "LC-26-K7Q2-0001", "voucher_date": "2026-12-28",
    "party_id": "…p33", "operation_id": "0193f4…g01",
    "lines": [ { "line_kind": "payment", "account_id": "…a1010", "amount": "3000.00" } ],
    "interest": { "id": "0193f4…v54", "number": "IN-26-K7Q2-0004", "amount": "200.00", "account_id": "…a1010" } }
← 201 { "id": "0193f4…v53", "status": "posted", "interest_voucher_id": "0193f4…v54",
        "loan": { "id": "0193f4…g01", "balance": "5000.00", "status": "active" } }

GET  /businesses/{b}/loans?filter[operation_type]=borrowing&filter[status]=active&limit=25   core.ledger.loan.view
← 200 { "items": [ { "id": "0193f2…l01", "code": "LN-26-K7Q2-0001", "party": "গ্রাম সমিতি", "balance": "25000.00",
                     "next_due_on": "2027-02-10", "next_amount": "5500.00", "overdue_count": 0, "status": "active" } ],
        "totals": { "balance": "25000.00" }, "next_cursor": null }
GET  /businesses/{b}/loans/{id}                                   core.ledger.loan.view  (terms, statement with balance after each line, occurrences)
PATCH /businesses/{b}/loans/{id}                                  core.ledger.loan.update
→ { "version": 1, "due_on": "2027-07-10", "interest_terms": "কিস্তি প্রতি ৫০০ টাকা" }
POST /businesses/{b}/vouchers/{id}/reverse                        core.ledger.loan.reverse
→ { "reason": "ভুল তারিখে কিস্তি লেখা হয়েছিল" }
← 200 { "id": "0193f3…v52", "status": "reversed", "reversal_date": "2027-01-10",
        "loan": { "balance": "30000.00", "status": "active" } }
Errors: VALIDATION_FAILED, UNKNOWN_FIELD, VERSION_CONFLICT, INVALID_TRANSITION (already reversed; first LR or LG with later entries, MSG-M13.05-07; new voucher on a settled loan, MSG-M13.05-16), PERIOD_LOCKED, FORBIDDEN, NOT_FOUND
```

A set-off on a sale is one more `payment` line of the sale (M12.01): `{ "line_kind": "payment", "account_id": "…a2110", "party_id": "…p30", "operation_id": "0193f2…d01", "amount": "10000.00" }`.

Sync: entity `operation` (types `borrowing`, `dadan_taken`, `lending`; actions `create`, `update`) carries the first voucher and the plan with their client IDs and numbers (an opening loan is online only, FR-M13.08-01), like an attendance op; entity `voucher` adds the types `loan_received`, `loan_repayment`, `loan_given`, `loan_recovery` (`create`, `reverse`) and the linked `income`; `schedule` and `schedule_occurrence` add the type `loan_due` (additions at the end of this part).

**11. Audit events:** `core.ledger.loan.created` (type, party, amount, opening or not), `.updated` (changed terms, plan), `.settled`, `.reopened`; voucher creation and reversal are audited by M13.12 and postings by the Ledger (M13.11).

**12. AI:** No. §2.3 gives no AI entry on loans in R1, so AI entry (M36.02, MS4) does not prefill these forms.

**13. Acceptance criteria**

AC-M13.05-01. Given no loan exists, when রহিম saves a `borrowing` from গ্রাম সমিতি on 10/12/2026 of ৳30,000.00 with ৳300.00 kept as a fee into 1010 and a monthly plan of 6 × ৳5,500.00 from 10/01/2027, then LN-26-K7Q2-0001 is `active` with balance ৳30,000.00, LR-26-K7Q2-0001 posts Dr 1010 ৳29,700.00, Dr 5210 ৳300.00 / Cr 2100 ৳30,000.00 with the party and the loan's `operation_id`, গ্রাম সমিতি has the role `lender`, and a `loan_due` schedule with an occurrence on 10/01/2027 exists.

AC-M13.05-02 (negative). Given LN-26-K7Q2-0001 has ৳5,000.00 left, when the manager online enters a repayment with principal ৳6,000.00, then MSG-M13.05-02 is returned with `VALIDATION_FAILED` and nothing is posted.

AC-M13.05-03. Given the occurrence of 10/01/2027, when রহিম saves from it a repayment of ৳5,000.00 principal and ৳500.00 interest from cash, then LP-26-K7Q2-0001 posts Dr 2100 ৳5,000.00, Dr 5210 ৳500.00 / Cr 1010 ৳5,500.00, the balance is ৳25,000.00, and the occurrence is `done` with `done_voucher_id` = LP-26-K7Q2-0001.

AC-M13.05-04 (offline). Given LN-26-K7Q2-0001 has ৳5,000.00 left, when two phones offline each record a principal of ৳5,000.00 on 10/06/2027 and both sync, then both are posted, the loan is `active` with balance −৳5,000.00, the second is flagged `overpaid`, `closed_operation` and `possible_duplicate`, and reversing it settles the loan.

AC-M13.05-05. Given DN-26-K7Q2-0001 with ৳10,000.00 left from opening voucher OB-26-K7Q2-0031, when sale SL-26-K7Q2-0044 of 10 মণ ব্রি ধান ৪৯ from LT-26-K7Q2-0001 at ৳1,000.00 per মণ to বশির is saved on 16/12/2026 with a set-off of ৳10,000.00, then the entry is Dr 2110 ৳10,000.00 (বশির, DN-26-K7Q2-0001), Dr 5010 ৳6,096.00 (CC-26-K7Q2-0003, PL-001) / Cr 4010 ৳10,000.00 (CC-26-K7Q2-0003, PL-001), Cr 1210 ৳6,096.00 (totals ৳16,096.00 each), and DN-26-K7Q2-0001 is `settled` on 16/12/2026.

AC-M13.05-06 (negative). Given a Data entry member records a sale to বশির, when the sale form opens, then no দাদন set-off is offered, and a request that carries a payment line on 2110 is refused with `FORBIDDEN`.

AC-M13.05-07. Given LD-26-K7Q2-0001 with ৳8,000.00 lent to মতিন, when ৳3,000.00 principal and ৳200.00 interest are received in cash on 28/12/2026, then LC-26-K7Q2-0001 (Dr 1010 / Cr 1120 ৳3,000.00) and IN-26-K7Q2-0004 (Dr 1010 / Cr 4090 ৳200.00, `ref_voucher_id` = LC-26-K7Q2-0001) are posted in one transaction and the balance is ৳5,000.00.

AC-M13.05-08 (negative). Given LP-26-K7Q2-0001 stands, when the owner online reverses LR-26-K7Q2-0001, then MSG-M13.05-07 is returned with `INVALID_TRANSITION` and nothing is reversed.

AC-M13.05-09 (concurrency). Given LN-26-K7Q2-0001 has ৳5,000.00 left, when the owner and the manager online save a principal of ৳5,000.00 at the same moment, then exactly one is posted and the loan is `settled`, and the other gets MSG-M13.05-16.

AC-M13.05-10. Given DN-26-K7Q2-0001 was settled by SL-26-K7Q2-0044, when that sale is reversed, then the set-off is reversed in the same transaction, DN-26-K7Q2-0001 is `active` with ৳10,000.00 left, and MSG-M13.05-04 is shown.

AC-M13.05-11 (negative). Given lock date 30/11/2026, when the manager online saves a repayment dated 28/11/2026, then `PERIOD_LOCKED` is returned and nothing is posted.

---

### M13.06 · Profit and loss by business, crop cycle, asset and shop; personal combined view

**M13.06 · Profit and loss by business, crop cycle, asset and shop; personal combined view · MS3 · Core · M13 (`core.ledger`) · depends on M13.01, M13.11, M13.07, M41.01, M33.01, M33.02, M01.04, M25.05 · tables `ledger_lines`, `ledger_entries`, `accounts`, `operations`, `assets`, `branches`, `stock_balances`, `lots`, `item_costs`, `businesses`, `memberships` (all read only) · no entity type**

**1. Description and user story**

Profit and loss (লাভ-ক্ষতি) is read from the ledger and never typed in. One service, `ProfitService`, computes income, expense and profit for a period from the ledger lines of the business, for the whole business or for one crop cycle, plot, machine or store, and can split the result by crop cycle, plot, machine, store or (from R2) branch. The same figures appear on the profit and loss page (PG-A55), the crop cycle detail (PG-A22), the plot and machine details (M33.02) and, across all of the user's businesses, on the business switcher (PG-A14). Because a harvest moves the growing cost into stock and a sale brings it back as the cost of what was sold (M13.07), the profit of a crop counts only what has been sold; crop still in stock is shown beside the profit at its cost, never inside it.

As a farmer, I want to see what the Aman on উত্তরের জমি has earned me so far so that I know whether it paid. Example (sample): on 09/12/2026, after sale SL-26-K7Q2-0042, CC-26-K7Q2-0003 shows আয় ৳30,000.00, খরচ ৳15,240.00, লাভ ৳14,760.00, and "মজুদে আছে ৩৭ মণ ২০ কেজি, খরচ দামে ৳২২,৮৬০.০০".

As an owner, I want this year's profit of the farm, and which crop or plot made or lost money, so that I plan the next season.

As an owner of two businesses, I want both shown together on one screen, each with its own figures, so that I see what I earn in all, while each business keeps its own books.

As a manager on the web, I want the profit and loss by crop cycle as an Excel file so that I can discuss it with the owner.

**2. Input fields** (report filters; nothing is stored)

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `period` | সময় / Period | select | Y | `today`, `this_week`, `this_month`, `this_season`, `this_fy`, `custom`; for one crop cycle also `life` (BR-M13.06-05) | `this_fy`; `life` for a crop cycle | — | Request only | Y (within the downloaded entries, FR-M13.06-10) |
| `from`, `to` | থেকে, পর্যন্ত / From, to | date | Y for `custom` | `to` ≥ `from` (MSG-M13.06-11); `to` not after today (BR-DATE-01); span at most `report.profit_max_years` years (MSG-M13.06-12) | — | — | Request only | Y |
| `group_by` | ভাগ করে দেখুন / Split by | select | N | `none`, `operation`, `plot`, `machine`, `store`; `branch` only when the business has more than one active branch (FR-M13.06-15) | `none` | — | Request only | Y |
| `operation_id` | ফসলের চক্র / Crop cycle | picker | N | A crop cycle of the business (`operation_type` = `crop_cycle`, any status); loans (M13.05) are not offered | — | — | Request only | Y |
| `asset_id` | সম্পদ / Asset | picker | N | An asset of the business, active or archived (M33.02) | — | — | Request only | Y |
| `view` | দেখার ধরন / View | toggle | N | `simple` (আয়, খরচ, লাভ) or `accounts` (খাত অনুযায়ী) | `simple` on the phone, `accounts` on the web | — | Device setting | Y |
| `format` | ফাইলের ধরন / File type | select | Y for export | `pdf` or `xlsx` (web); `pdf` (app share) | `pdf` | — | Request only | N |

**3. Workflow and functional requirements**

Profit and loss page (PG-A55, P-REPORT; web PG-W19 tab "লাভ-ক্ষতি"):

1. The filter bar shows the presets আজ, এই সপ্তাহ, এই মাস, এই মৌসুম, এই অর্থবছর, নিজে বাছুন (Part 1 §4.4); "এই অর্থবছর" is selected first.
2. Three summary cards: আয়, খরচ, লাভ (a negative profit shows as "ক্ষতি" in red, MSG-M13.06-02).
3. Chips "পুরো ব্যবসা · ফসলের চক্র অনুযায়ী · জমি অনুযায়ী · যন্ত্র অনুযায়ী · গুদাম অনুযায়ী" choose `group_by`; each row shows income, expense and profit, the row for lines with no key comes last (MSG-M13.06-06, -07, -08), and the rows add up to the totals (FR-M13.06-04).
4. The toggle "সহজ / খাত অনুযায়ী" switches between the three cards with the five largest cost headings, and the full account view with sections (BR-M13.06-01).
5. A crop cycle row, or the cycle detail, shows the stock still held from that cycle (MSG-M13.06-03).
6. With `core.ledger.ledger.view`, tapping an account opens its lines for the period (date, voucher number, description, party, amount); tapping a line opens the voucher (PG-A47, M13.12).
7. "প্রিন্ট / শেয়ার" (app) and "Excel / PDF" (web) export the page as shown, online only (`core.common.internet_required`).

Crop cycle detail (PG-A22): the cards "বিক্রি" and "লাভ এ পর্যন্ত" show the cycle's income and profit over its whole life from this service, with the stock note; a cycle with no income yet shows MSG-M13.06-16.

Combined view (PG-A14 "সব ব্যবসা মিলিয়ে", extending M01.04): a period chooser (এই মাস, এই মৌসুম, এই অর্থবছর, নিজে বাছুন) and one row per business with income, expense and profit beside the M01.04 figures; the total row "নিজের ব্যবসা মিলিয়ে" adds only the businesses the user owns (MSG-M13.06-13, -14); the line "নিজের ব্যবসার মধ্যে লেনদেন" shows whether the inter-business accounts match (BR-M13.06-07). Tapping a row switches to that business's PG-A55 (M01.04 step 3). It stays read only (FR-M01.04-04).

FR-M13.06-01. For a period, the system shall compute income = Σ (credit − debit) over ledger lines on accounts of type `income` (subtypes `income` and `contra_income`), expense = Σ (debit − credit) over ledger lines on accounts of type `expense` (subtypes `expense`, `cogs` and `contra_expense`), and profit = income − expense, from `ledger_lines` only (FR-M13.01-02) [PROPOSED-G4].

FR-M13.06-02. A line shall count in a period when its `entry_date` is on or after `from` and on or before `to`. Original and reversal lines shall both count on their own `entry_date`; a line posted late counts on the date it was posted (BR-POST-08). No year-end closing entry exists (FR-M13.01-10, OI-51).

FR-M13.06-03. The profit and loss of one crop cycle shall use only lines with that `operation_id`, and only operations of type `crop_cycle` are crop cycles here: loans and দাদন (M13.05) are operations too but never appear as a cycle; its default period shall be `life`, from the cycle's first line to today (BR-M13.06-05).

FR-M13.06-04. A split shall give each ledger line at most one key: `operation` = the line's `operation_id` when that operation's type is `crop_cycle` (lines of a loan, M13.05, such as interest on 5210 and 4090, have no `operation` key); `plot`, `machine` and `store` = the asset key of M33.02; `branch` = the line's `branch_id`. Lines with no key shall form one last row, so that the rows of any split add up exactly to the business totals of the same period.

FR-M13.06-05. The `accounts` view shall group lines by account in five sections in this order: আয় (income accounts, with 4900 Sales returns as a minus line), বিক্রি করা মালের খরচ (5010), চাষ ও চালানোর খরচ (every `expense` account of subtype `expense` except those of the fifth section), মজুদে যাওয়া খরচ (5900, shown as a minus amount), ভাগ, ক্ষতি ও মেলানো (5175, 5230, 5240, 5910); each section shows its total and accounts with a zero net are left out. The `simple` view shall show the three totals and the five largest accounts of the third section.

FR-M13.06-06. For a crop cycle, a plot and a `group_by` = `operation` row, the system shall show beside the profit the stock still held from that cycle: per item, the quantity on hand of the lots whose `operation_id` is the cycle (M09.03) and its value at the item's current average cost (M13.07), by-products at ৳0.00 (OI-63). This figure shall never be added to income or profit.

FR-M13.06-07. Drilling down to ledger lines and opening their vouchers shall also need `core.ledger.ledger.view`; without it the account names and totals are shown and the rows do not open.

FR-M13.06-08. The crop cycle detail (PG-A22) shall show the cycle's income ("বিক্রি") and profit ("লাভ এ পর্যন্ত") from FR-M13.06-03 and the stock note of FR-M13.06-06, only to holders of `core.ledger.profit.view`; other users get the same screen without these cards.

FR-M13.06-09. The presets shall resolve in Asia/Dhaka on the request date: `today`; `this_week` from the latest Saturday on or before today; `this_month` from the 1st; `this_season` from the first day of the season window that contains today (`crop_cycle.season_windows`, BR-M06.01-02); `this_fy` from 1 July (FR-M13.01-09); each up to today (BR-M13.06-05).

FR-M13.06-10. Offline, the app shall compute the same figures from the ledger entries on the phone (pull entity `ledger_entry`, which needs `core.ledger.ledger.view` and covers 400 days), show the time of the last sync and the number of unsent entries, which are not included (MSG-M13.06-04), and show MSG-M13.06-05 for a period that starts before the downloaded window or to a user without `core.ledger.ledger.view`. Online, the server's figures replace the phone's.

FR-M13.06-11. PG-A55, the profit cards of PG-A22, the asset profit of M33.02 and `GET …/profit-loss` shall need `core.ledger.profit.view`; export shall need `core.ledger.profit.export`. Data entry has neither ("Dashboard only", §2.3, OI-80).

FR-M13.06-12. Export shall produce the page as filtered (business name, period, split, view, `as_of` time and the name of the user) as PDF or XLSX of at most `report.export_max_rows` rows, return a download link valid for `report.export_url_minutes` minutes (default 15) [PROPOSED], and write an audit event. `POST …/reports/profit-loss/export` is the export call of FR-M23.06-09 (Part 5a) and keeps its path and its audit event `core.ledger.profit.exported`.

FR-M13.06-13. The combined view shall list every business where the user has an active membership; it shall show income, expense and profit for a business only where the user holds `core.report.summary.view` in it (FR-M01.04-05), and its total row shall add only the businesses whose `owner_user_id` is the user [PROPOSED, OI-127].

FR-M13.06-14. The combined view shall show, for the user's own businesses and up to the end of the chosen period, the sum of (debit − credit) of their 3040 Inter-business lines, netted pair by pair through `vouchers.pair_id` (M13.09); when a pair does not net to ৳0.00, for example because its two sides or their reversals are dated on different days (BR-M13.09-06), it shall show MSG-M13.06-15 with the difference and list the pair. Inter-business amounts are equity and never enter profit (M13.09).

FR-M13.06-15. The split `branch` (the "shop" view) shall be offered only when the business has more than one active branch; R1 creates one branch per business, so in R1 it is hidden. In R2 the profit of a `shop` business is its business profit and of each of its shops its branch row [PROPOSED, OI-130].

FR-M13.06-16. Every read shall run in one database snapshot, so that the rows of a split always add up to the totals shown, and shall return `as_of`.

FR-M13.06-17. The profit and loss of one business for one fiscal year with up to 200,000 ledger lines shall return within 2 s at p95, and with a split within 3 s, using the indexes of Part 1 (`ledger_lines` by account and date, by operation and by asset); any cache added later shall be rebuildable from `ledger_lines` (FR-M13.01-02) [PROPOSED].

FR-M13.06-18. Sums shall be computed as unbounded `numeric` and returned as strings with 2 decimals; they are never stored in a `numeric(14,2)` column.

**4. Business rules**

BR-M13.06-01. Formula and sections [PROPOSED-G4]. Sample: crop cycle CC-26-K7Q2-0003 "আমন ২০২৬ – উত্তরের জমি", whole life, read on 09/12/2026 after SL-26-K7Q2-0042. The cost lines are those of BR-M06.01-05; the 800 kg sold before completion are assumed here to have been sold on 26/11/2026 at ৳1,200.00 per মণ (20 মণ = ৳24,000.00) at the then average 15.0000, cost ৳12,000.00.

| Section | Account | Debit | Credit | Net in the section |
|---|---|---|---|---|
| আয় | 4010 ফসল বিক্রি (৳24,000.00 on 26/11, ৳6,000.00 on 09/12) | | 30,000.00 | ৳30,000.00 |
| বিক্রি করা মালের খরচ | 5010 (৳12,000.00 on 26/11, ৳3,048.00 on 09/12) | 15,048.00 | | ৳15,048.00 |
| চাষ ও চালানোর খরচ | 5100 ৳2,400.00 · 5110 ৳6,800.00 · 5120 ৳1,900.00 · 5130 ৳4,500.00 · 5140 ৳13,200.00 · 5150 ৳5,100.00 · 5160 ৳3,600.00 · 5200 ৳600.00 | 38,100.00 | | ৳38,100.00 |
| মজুদে যাওয়া খরচ | 5900 (৳24,000.00 on 20/11, ৳13,500.00 on 28/11, ৳408.00 on 05/12) | | 37,908.00 | −৳37,908.00 |
| ভাগ, ক্ষতি ও মেলানো | — | | | ৳0.00 |

Income = ৳30,000.00. Expense = 15,048.00 + 38,100.00 − 37,908.00 = ৳15,240.00. Profit = 30,000.00 − 15,240.00 = ৳14,760.00. The figure is a read of lines that each come from balanced entries; it posts nothing.

BR-M13.06-02. Why crop in stock is not profit. The ৳15,240.00 of expense is the cost of the 1,000 kg sold (৳15,048.00) plus the ৳192.00 the true-up left on the cycle (BR-M13.07-08): 15,048.00 + 192.00 = ৳15,240.00. The 1,500.000 kg still in stock (1,700.000 kg on 05/12 less the 200.000 kg of SL-26-K7Q2-0042) carry 1,500 × 15.2400 = ৳22,860.00 of the growing cost in 1210 Produce stock; it reaches the profit as 5010 only when sold, given away or used (M12.01, M08.05). Hence the stock note "মজুদে আছে ৩৭ মণ ২০ কেজি, খরচ দামে ৳২২,৮৬০.০০" (MSG-M13.06-03) and, for by-products, the খড় lot LT-26-K7Q2-0005 (1,500.000 kg on 09/12/2026; SL-26-K7Q2-0043 sells 500.000 kg of it on 12/12/2026) at ৳0.00.

BR-M13.06-03. Periods add up. The same cycle split by date (all its lines are assumed to be dated on or after 01/07/2026, and every production-cost line of BR-M06.01-05, including the ৳600.00 of transport, on or before 30/11/2026; the transport, for carrying the harvest of 28/11/2026, is dated 28/11/2026 and was entered (`posted_at`) on 02/12/2026, before the opening of BR-M13.08-02 was saved and before the lock date was set, which is how Part 3a BR-M13.07-08 "posted on 02/12/2026" is read here):

| Period | Income | Expense | Profit |
|---|---|---|---|
| 01/07/2026–30/11/2026 | 4010 ৳24,000.00 | production cost ৳38,100.00 + 5010 ৳12,000.00 − 5900 ৳37,500.00 = ৳12,600.00 | ৳11,400.00 |
| 01/12/2026–09/12/2026 | 4010 ৳6,000.00 | 5010 ৳3,048.00 − 5900 ৳408.00 = ৳2,640.00 | ৳3,360.00 |
| **01/07/2026–09/12/2026** | **৳30,000.00** | **৳15,240.00** | **৳14,760.00** |

11,400.00 + 3,360.00 = ৳14,760.00, the whole-life figure of BR-M13.06-01.

BR-M13.06-04. Splits add up (what-if, not part of the storyline balances). This example counts only the lines below, and the diesel line of 22/11/2026 is assumed; the real business also has the borga cycle CC-26-K7Q2-0005, the irrigation of CC-26-K7Q2-0007 of 09/12/2026 (M13.03) and other lines, so its real totals differ.

| Lines | Date | Account | Amount | Dimensions |
|---|---|---|---|---|
| CC-26-K7Q2-0003, all lines of BR-M13.06-01 | 01/07/2026–09/12/2026 | 4010, 5010, 5100–5200, 5900 | income ৳30,000.00, expense ৳15,240.00 | `operation_id` CC-26-K7Q2-0003, `asset_id` PL-001 |
| EX-26-K7Q2-0001, its reversal, EX-26-K7Q2-0002 (BR-M07.04-06) | 20/11/2026 | 5160 | Dr 2,400.00, Cr 2,400.00, Dr 3,200.00 → ৳3,200.00 | CC-26-K7Q2-0007, PL-002 (filled, FR-M13.11-10) |
| কালাম's contract wage (BR-M07.02-03) | 21/11/2026 | 5140 | Dr ৳3,000.00 | CC-26-K7Q2-0007, PL-002 |
| Diesel for MC-001 on the potato plot (assumed here, entered through M13.03, OI-87) | 22/11/2026 | 5180 | Dr ৳300.00 | CC-26-K7Q2-0007, `asset_id` MC-001 |
| IN-26-K7Q2-0001 (BR-M07.04-05) | 05/12/2026 | 4030 | Cr ৳1,500.00 | `asset_id` MC-001, no cycle |

Business, 01/07/2026–09/12/2026: income 30,000.00 + 1,500.00 = ৳31,500.00; expense 15,240.00 + 3,200.00 + 3,000.00 + 300.00 = ৳21,740.00; profit ৳9,760.00.

| Split | Rows | Sum |
|---|---|---|
| Crop cycle | CC-26-K7Q2-0003 ৳14,760.00 · CC-26-K7Q2-0007 −৳6,500.00 · কোনো ফসলের চক্রের নয় ৳1,500.00 | ৳9,760.00 |
| Plot (asset key of M33.02) | PL-001 ৳14,760.00 · PL-002 −৳6,500.00 (the diesel line counts here through its cycle) · কোনো জমির নয় ৳1,500.00 | ৳9,760.00 |
| Machine | MC-001 1,500.00 − 300.00 = ৳1,200.00 · কোনো যন্ত্রের নয় ৳8,560.00 | ৳9,760.00 |

The diesel line is in PL-002's row and in MC-001's row, but in each split only once, so each split adds up; the splits must never be added to each other (M33.02).

BR-M13.06-05. Presets on Wednesday 09/12/2026 (FR-M13.06-09):

| Preset | From | To |
|---|---|---|
| আজ (`today`) | 09/12/2026 | 09/12/2026 |
| এই সপ্তাহ (`this_week`) | 05/12/2026 (Saturday) | 09/12/2026 |
| এই মাস (`this_month`) | 01/12/2026 | 09/12/2026 |
| এই মৌসুম (`this_season`) | 16/10/2026 (রবি window, BR-M06.01-02) | 09/12/2026 |
| এই অর্থবছর (`this_fy`) | 01/07/2026 | 09/12/2026 |
| চক্রের শুরু থেকে (`life`, one cycle only) | the cycle's first line | 09/12/2026 |

BR-M13.06-06. Combined view (what-if, এই অর্থবছর, read on 09/12/2026). রহিম owns "রহিম খামার" (only the lines of BR-M13.06-04) and "রহিম নার্সারি" (figures assumed here), and is Data entry in "করিম এগ্রো" (M01.04).

| Business | Role | Income | Expense | Profit | In "নিজের ব্যবসা মিলিয়ে" |
|---|---|---|---|---|---|
| রহিম খামার | Owner | ৳31,500.00 | ৳21,740.00 | ৳9,760.00 | Yes |
| রহিম নার্সারি | Owner | ৳18,000.00 | ৳11,500.00 | ৳6,500.00 | Yes |
| করিম এগ্রো | Data entry | — | — | — | No |
| **নিজের ব্যবসা মিলিয়ে** | | **৳49,500.00** | **৳33,240.00** | **৳16,260.00** | |

If রহিম were Manager of "করিম এগ্রো" with `core.report.summary.view`, its row would show its figures with MSG-M13.06-14 and still stay out of the total [PROPOSED, OI-127]. A sale or purchase between two of the owner's own businesses stays in both businesses' figures; the combined view does not remove it [PROPOSED, OI-128].

BR-M13.06-07. Inter-business check (sample). On 20/12/2026 IB-26-K7Q2-0001 moves ৳10,000.00 from "রহিম খামার" to "রহিম নার্সারি", and on 28/12/2026 IB-26-K7Q2-0002 moves ৳4,000.00 back (BR-M13.09-04, -05). Read up to 31/12/2026, pair by pair: the first pair nets 10,000.00 − 10,000.00 = ৳0.00 and the second −4,000.00 + 4,000.00 = ৳0.00; "রহিম খামার" has 3040 with a debit balance of ৳6,000.00 and "রহিম নার্সারি" with a credit balance of ৳6,000.00, so the sum is ৳0.00 and the line reads "মিলেছে". In the what-if reversal of BR-M13.09-06 (the farm's reversal dated 21/12/2026, the nursery's 20/12/2026), a read up to 20/12/2026 finds the first pair at 10,000.00 − 10,000.00 + 10,000.00 = ৳10,000.00 and shows MSG-M13.06-15 with "৳১০,০০০.০০"; a read up to 21/12/2026 or later finds ৳0.00. The check posts nothing; M13.09 owns the fix.

BR-M13.06-08. Late entries (what-if, not part of the storyline balances). Lock date 30/11/2026. A transport cost of ৳400.00 for CC-26-K7Q2-0007 dated 28/11/2026 reaches the server from an offline phone on 10/12/2026 and is posted on 01/12/2026 with `posted_late` (BR-POST-08). A report of 01/07/2026–30/11/2026 is unchanged by it; a report including 01/12/2026 counts it there and shows MSG-M13.06-17 with the count. Figures for dates on or before the lock date therefore never change once the lock is set.

BR-M13.06-09. Phone figures (what-if). On 12/12/2026 at 08:00 a manager's phone last synced at 07:30 and holds 2 unsent entries (a ৳600.00 wage bill and a ৳250.00 expense). PG-A55 shows the figures from the downloaded entries with MSG-M13.06-04 ("২টি এন্ট্রি ধরা হয়নি"); after sync the server's figures replace them and include both.

**5. Ledger and stock effect:** None. This feature reads `ledger_lines`, `stock_balances` and `item_costs` and writes nothing. Every figure comes from entries that were balanced when posted (BR-LED-01), so the business totals of income and expense for any period equal the account balances of the trial balance for the same lines (M13.01).

**6. Status flow:** None (read only). Lines of reversed vouchers and of archived accounts, cycles and assets keep counting on their dates.

**7. Permissions** (§2.3 row "Profit and loss, all reports, dashboard": Owner V X, Manager V X, Data entry dashboard only, Viewer V X)

| Key | Label (BN / EN) | Owner | Manager | Data entry | Viewer |
|---|---|---|---|---|---|
| `core.ledger.profit.view` | লাভ-ক্ষতি দেখা / View profit and loss | ✓ | ✓ | — | ✓ |
| `core.ledger.profit.export` | লাভ-ক্ষতি প্রিন্ট ও export / Print and export profit and loss | ✓ | ✓ | — | ✓ |
| `core.report.summary.view` (M01.04, existing) | সব ব্যবসার সারাংশ দেখা / View combined summary | ✓ | ✓ | — | ✓ |
| `core.ledger.ledger.view` (Part 2b, existing; drill-down and offline figures) | ব্যালান্স, খতিয়ান ও রেওয়ামিল দেখা | ✓ | ✓ | — | ✓ |

Cost figures on operational screens keep needing `core.ledger.ledger.view` (Part 3b convention); profit figures need `core.ledger.profit.view` [PROPOSED].

**8. Messages**

| ID | Key | Bangla | English |
|---|---|---|---|
| MSG-M13.06-01 | `core.ledger.profit.no_lines` | এই সময়ে লাভ-ক্ষতির কোনো লেনদেন নেই | No income or expense in this period |
| MSG-M13.06-02 | `core.ledger.profit.loss` | এই সময়ে ক্ষতি {amount} | A loss of {amount} in this period |
| MSG-M13.06-03 | `core.ledger.profit.stock_note` | মজুদে আছে {qty}, খরচ দামে {value}; বিক্রি হলে তবেই লাভে আসবে | {qty} still in stock, {value} at cost; it counts in profit only when sold |
| MSG-M13.06-04 | `core.ledger.profit.offline_basis` | ফোনে থাকা হিসাব থেকে, শেষ sync {time}; পাঠানো হয়নি এমন {count}টি এন্ট্রি ধরা হয়নি | From the books on this phone, last sync {time}; {count} unsent entries are not included |
| MSG-M13.06-05 | `core.ledger.profit.not_on_phone` | এই সময়ের পুরো হিসাব ফোনে নেই; Internet চালু করে দেখুন | The books for this period are not all on this phone; turn on internet to see them |
| MSG-M13.06-06 | `core.ledger.profit.row_no_cycle` | কোনো ফসলের চক্রের নয় | Not for any crop cycle |
| MSG-M13.06-07 | `core.ledger.profit.row_no_plot` | কোনো জমির নয় | Not for any plot |
| MSG-M13.06-08 | `core.ledger.profit.row_no_machine` | কোনো যন্ত্রের নয় | Not for any machine |
| MSG-M13.06-09 | `core.ledger.profit.cost_moved_help` | ফসল তোলার সময় চাষের খরচ মজুদে যায়; ফসল বিক্রি হলে "বিক্রি করা মালের খরচ" হয়ে আবার খরচে আসে | At harvest the growing cost moves into stock; when the crop is sold it comes back as "cost of goods sold" |
| MSG-M13.06-10 | `core.ledger.profit.export_ready` | লাভ-ক্ষতির ফাইল তৈরি: {file} | The profit and loss file is ready: {file} |
| MSG-M13.06-11 | `core.ledger.profit.to_before_from` | শেষের তারিখ শুরুর তারিখের আগে দেওয়া যাবে না | The end date cannot be before the start date |
| MSG-M13.06-12 | `core.ledger.profit.span_too_long` | একবারে সর্বোচ্চ {years} বছরের লাভ-ক্ষতি দেখা যায় | Profit and loss can be shown for at most {years} years at a time |
| MSG-M13.06-13 | `core.ledger.combined.own_total` | নিজের {count}টি ব্যবসা মিলিয়ে লাভ {amount} | Profit of your {count} own businesses together: {amount} |
| MSG-M13.06-14 | `core.ledger.combined.not_owner` | আপনি এই ব্যবসার মালিক নন, তাই মোটে যোগ হয়নি | You do not own this business, so it is not added to the total |
| MSG-M13.06-15 | `core.ledger.combined.inter_business_mismatch` | নিজের ব্যবসাগুলোর মধ্যে লেনদেন মেলেনি: পার্থক্য {amount} | Dealings between your own businesses do not match: difference {amount} |
| MSG-M13.06-16 | `core.ledger.profit.no_sales_yet` | এই চক্রের ফসল এখনো বিক্রি হয়নি; এখন শুধু খরচ দেখা যাচ্ছে | No crop of this cycle has been sold yet; only costs show for now |
| MSG-M13.06-17 | `core.ledger.profit.late_entries` | হিসাব বন্ধ থাকা সময়ের {count}টি দেরিতে আসা এন্ট্রি {date} তারিখে ধরা হয়েছে | {count} late entries for the locked period are counted on {date} |

Also used: `core.common.internet_required` (export; offline outside the downloaded window when the user prefers to wait), MSG-M01.04-02 (read only), MSG-M01.04-03 (last updated).

**9. Edge cases**

| Category | Case | Expected behaviour |
|---|---|---|
| Empty data | A new business with no posted voucher opens PG-A55 | Cards ৳0.00 with MSG-M13.06-01; splits show no rows |
| Empty data | Potato cycle CC-26-K7Q2-0007 has costs but no sale | Income ৳0.00, profit negative, MSG-M13.06-16 on PG-A22 |
| Duplicates | A sale flagged `possible_duplicate` (M25.03) is still posted | It counts until it is reversed; the flag is handled on PG-A66, not by the report |
| Deleting a referenced record | An account, cycle or plot with lines is archived | Its lines still count; rows show the archived name with "(পুরনো)"; a cycle or asset with ledger lines cannot be deleted (Part 1 `operations.deleted_at`, M33.01) |
| Cancellation | What-if: SL-26-K7Q2-0042 is reversed on 10/12/2026 (reversal dated 09/12/2026, BR-POST-04) | The original and the reversal both fall on 09/12/2026 and cancel out: CC-26-K7Q2-0003 goes back to ৳14,760.00 − 6,000.00 + 3,048.00 = ৳11,808.00 |
| Cancellation | A voucher of 20/11/2026 is reversed after the lock date 30/11/2026, so the reversal is dated 01/12/2026 | November keeps the original; December shows the minus; the period that covers both nets to zero |
| Concurrency | A sale commits while the manager reads PG-A55 grouped by cycle | One snapshot (FR-M13.06-16): rows and totals are both from before or both from after the sale |
| 7 days offline | A phone offline for 7 days with 40 unsent entries | Figures from downloaded lines, MSG-M13.06-04 with "৪০টি"; nothing is guessed for unsent entries |
| Module disabled | `agri.crop_cycle` or `agri.farm` is switched off | The splits by cycle and by plot are hidden and PG-A22 is gone; the lines still count in the business totals (FR-M31.04-07); `core.ledger` cannot be switched off |
| Permission removed | The owner removes `core.ledger.profit.view` from Viewer | PG-A55 leaves the menu at the next refresh; the API returns `FORBIDDEN`; PG-A22 loses the profit cards |
| Closed period | Lock date 30/11/2026; a report of 01/07/2026–30/11/2026 run on 09/12 and again on 20/12 | Same figures both times; late entries count from 01/12/2026 (BR-M13.06-08) |
| Mixed digits | Custom dates typed "০১/০৭/২০২৬" and "09/12/২০২৬" | Read as 01/07/2026 and 09/12/2026 (BR-TXT-03) |
| Very large values | A business with 200,000 lines in the year, one of ৳999,999,999,999.99 | Within FR-M13.06-17; sums use unbounded `numeric` and are returned as strings (FR-M13.06-18) |
| Very large values | A custom range of 7 years with `report.profit_max_years` = 5 | MSG-M13.06-12; nothing computed |

**10. API**

```
GET /businesses/{b}/reports/profit-loss?period=custom&from=2026-07-01&to=2026-12-09&group_by=operation&limit=25
                                                                     core.ledger.profit.view
← 200 { "period": { "preset": "custom", "from": "2026-07-01", "to": "2026-12-09" },
        "items": [
          { "key": "…c03", "code": "CC-26-K7Q2-0003", "name": "আমন ২০২৬ – উত্তরের জমি", "status": "completed",
            "income": "30000.00", "expense": "15240.00", "profit": "14760.00",
            "stock_on_hand": [ { "item_id": "…i49", "name": "ব্রি ধান ৪৯", "qty_base": "1500.000", "value": "22860.00" },
                               { "item_id": "…i92", "name": "খড়", "qty_base": "1500.000", "value": "0.00" } ] },
          { "key": "…c07", "code": "CC-26-K7Q2-0007", "name": "আলু রবি ২০২৬ – পুকুর পাড়ের জমি", "status": "active",
            "income": "0.00", "expense": "6500.00", "profit": "-6500.00", "stock_on_hand": [] },
          { "key": null, "label_key": "core.ledger.profit.row_no_cycle",
            "income": "1500.00", "expense": "0.00", "profit": "1500.00" } ],
        "totals": { "income": "31500.00", "expense": "21740.00", "profit": "9760.00" },
        "next_cursor": null, "as_of": "2026-12-09T18:00:00+06:00", "late_entries": 0 }
GET /businesses/{b}/operations/{id}/profit-loss?view=accounts        core.ledger.profit.view   (period defaults to life)
← 200 { "operation_id": "…c03", "period": { "preset": "life", "from": "2026-07-01", "to": "2026-12-09" },
        "sections": [
          { "key": "income", "lines": [ { "code": "4010", "amount": "30000.00" } ], "total": "30000.00" },
          { "key": "cogs", "lines": [ { "code": "5010", "amount": "15048.00" } ], "total": "15048.00" },
          { "key": "running", "lines": [ { "code": "5100", "amount": "2400.00" }, { "code": "5110", "amount": "6800.00" },
                                         { "code": "5120", "amount": "1900.00" }, { "code": "5130", "amount": "4500.00" },
                                         { "code": "5140", "amount": "13200.00" }, { "code": "5150", "amount": "5100.00" },
                                         { "code": "5160", "amount": "3600.00" }, { "code": "5200", "amount": "600.00" } ],
            "total": "38100.00" },
          { "key": "moved_to_stock", "lines": [ { "code": "5900", "amount": "-37908.00" } ], "total": "-37908.00" },
          { "key": "share_loss_count", "lines": [], "total": "0.00" } ],
        "totals": { "income": "30000.00", "expense": "15240.00", "profit": "14760.00" } }
GET /businesses/{b}/reports/profit-loss/lines?filter[date_from]=2026-12-01&filter[date_to]=2026-12-09&filter[account_code]=4010&limit=50
                                                                     core.ledger.profit.view + core.ledger.ledger.view
← 200 { "items": [ { "entry_date": "2026-12-09", "voucher_id": "…v42", "number": "SL-26-K7Q2-0042",
                     "description": "বিক্রি: আমন ধান ৫ মণ", "party": "করিম মিয়া", "debit": "0.00", "credit": "6000.00" } ],
        "totals": { "debit": "0.00", "credit": "6000.00" }, "next_cursor": null }
POST /businesses/{b}/reports/profit-loss/export                      core.ledger.profit.export   (online only)
→ { "period": "this_fy", "group_by": "operation", "view": "accounts", "format": "xlsx", "language": "bn" }
← 200 { "url": "https://…/exports/…/profit-loss-2026-07-01-2026-12-09.xlsx", "expires_at": "2026-12-09T18:15:00+06:00", "rows": 14,
        "file_name": "profit-loss-2026-07-01-2026-12-09.xlsx" }
GET /me/businesses/summary?period=this_fy                            token; figures per business need core.report.summary.view
← 200 { "period": { "from": "2026-07-01", "to": "2026-12-09" },
        "businesses": [
          { "id": "…f001", "name": "রহিম খামার", "role_key": "owner", "in_owner_total": true,
            "income": "31500.00", "expense": "21740.00", "profit": "9760.00" },
          { "id": "…f004", "name": "রহিম নার্সারি", "role_key": "owner", "in_owner_total": true,
            "income": "18000.00", "expense": "11500.00", "profit": "6500.00" },
          { "id": "…f002", "name": "করিম এগ্রো", "role_key": "data_entry", "in_owner_total": false,
            "income": null, "expense": null, "profit": null } ],
        "owner_total": { "businesses": 2, "income": "49500.00", "expense": "33240.00", "profit": "16260.00" },
        "inter_business": { "difference": "0.00", "matched": true },
        "as_of": "2026-12-09T18:00:00+06:00" }
Errors: VALIDATION_FAILED (dates, span, group_by not available), FORBIDDEN, NOT_FOUND, RATE_LIMITED (export)
```

The M01.04 fields (`cash_bank`, `receivable`, `payable`) stay in the summary response and are left out above. Section labels and row labels come from message keys, so the web and the app show the same words.

Sync: no new entity. The app computes offline figures from the pulled entities `ledger_entry`, `account`, `operation`, `asset` and the stock balances by lot (FR-M13.06-10).

**11. Audit events:** `core.ledger.profit.exported` (user, filters, format, rows). Reading reports writes no audit event (as M01.04).

**12. AI:** No. The AI entry beta (M36.02, MS4) creates drafts of documents and does not read this report.

**13. Acceptance criteria**

AC-M13.06-01. Given the lines of BR-M13.06-01, when the owner opens CC-26-K7Q2-0003's profit and loss on 09/12/2026, then income is ৳30,000.00, expense ৳15,240.00 and profit ৳14,760.00, and the stock note shows 1,500.000 kg of ব্রি ধান ৪৯ at ৳22,860.00, which is not part of the profit.

AC-M13.06-02. Given the lines of BR-M13.06-04, when the manager opens PG-A55 for 01/07/2026–09/12/2026 split by crop cycle, by plot and by machine, then the rows are as in BR-M13.06-04 and each split adds up to ৳9,760.00.

AC-M13.06-03. Given the same cycle, when the profit is read for 01/07/2026–30/11/2026 and for 01/12/2026–09/12/2026, then the profits are ৳11,400.00 and ৳3,360.00 and add up to the whole-life ৳14,760.00.

AC-M13.06-04 (negative). Given a Data entry member, when the member calls `GET /businesses/{b}/reports/profit-loss`, then `FORBIDDEN` is returned and PG-A55 and the profit cards of PG-A22 are not shown.

AC-M13.06-05 (negative). Given a custom period from 09/12/2026 to 01/12/2026, when it is requested, then `VALIDATION_FAILED` with MSG-M13.06-11 is returned and nothing is computed.

AC-M13.06-06 (offline). Given a manager's phone offline with 2 unsent entries and entries downloaded up to 07:30, when PG-A55 is opened, then the figures come from the downloaded entries and MSG-M13.06-04 shows 2 entries not included; after sync the figures include both.

AC-M13.06-07 (concurrency). Given the manager reads the split by crop cycle while SL-26-K7Q2-0042 commits, when the response arrives, then the sum of the rows equals the totals and both include or both exclude the sale.

AC-M13.06-08. Given রহিম owns "রহিম খামার" and "রহিম নার্সারি" and is Data entry in "করিম এগ্রো", when he opens "সব ব্যবসা মিলিয়ে" for this fiscal year, then the rows are as in BR-M13.06-06, "করিম এগ্রো" shows "—", and "নিজের ব্যবসা মিলিয়ে" shows profit ৳16,260.00.

AC-M13.06-09 (negative). Given রহিম is Manager of a business he does not own and holds `core.report.summary.view` there, when the combined view is read, then that business's figures are shown with MSG-M13.06-14 and are not added to `owner_total`.

AC-M13.06-10. Given the what-if reversal of BR-M13.09-06 (the farm's reversal dated 21/12/2026, the nursery's 20/12/2026), when the combined view is read up to 20/12/2026, then `inter_business.matched` is false and MSG-M13.06-15 shows ৳১০,০০০.০০; read up to 21/12/2026, `matched` is true.

AC-M13.06-11 (offline). Given the lock date 30/11/2026 and an offline transport cost of ৳400.00 dated 28/11/2026 posted on 01/12/2026 with `posted_late`, when profit is read for 01/07/2026–30/11/2026 and for 01/12/2026–09/12/2026, then the first is unchanged and the second includes ৳400.00 with MSG-M13.06-17.

---

### M13.08 · Opening balance and account transfer with charges

**M13.08 · Opening balance and account transfer with charges · MS3 · Core · M13 (`core.ledger`) · depends on M13.01, M13.02, M13.11, M13.12, M09.01, M10.01, M13.05, M25.05 · tables `vouchers`, `voucher_lines` (`side`, `paid_from_account_id`), `ledger_entries`, `ledger_lines`, `party_balances` · voucher types `opening_balance` (money and party lines; item lines stay with M09.01), `transfer`**

**1. Description and user story**

This feature covers two money events that belong to no other module.

Opening balances record what the business had and owed on the day it starts keeping its books in হিসাবডালি: the money in each payment account, what customers owe, what it owes suppliers and workers, advances paid to workers, and loans and দাদন taken or given. Stock on hand is the "মজুদ" step of the same wizard and is saved by M09.01 (Part 3a). The money and party lines are saved as one `opening_balance` voucher, balanced against 3030 শুরুর হিসাবের সমন্বয় (opening balance equity); loans and দাদন that were running before হিসাবডালি are entered through the loan form of M13.05 ("আগে থেকে চলছে"), which writes its own `opening_balance` voucher carrying the loan's `operation_id` (FR-M13.05-04). When হিসাবডালি already holds entries dated on or before the opening date, the wizard shows what the books already say and asks for the real figure; only the part the books do not yet explain is posted [PROPOSED, OI-116]. The same service writes the opening due of a new party (M10.01) and the money already in a new payment account (M13.02).

A transfer moves money between two of the business's own payment accounts: cash into the bank, cash out of bKash at an agent, cash into a second cash box. Any charge taken by the bank, wallet or agent is entered with it and goes to 5220 ব্যাংক ও মোবাইল চার্জ. Money sent to the owner's other business is not a transfer (M13.09).

As a farmer starting to keep money records in HisabDali, I want to write down the cash, the bKash and bank money and the dues I had on one day, so that my balances start right. Example (sample): on 02/12/2026 রহিম enters, as of 30/11/2026, cash ৳১০,০০০.০০, bKash ৳৫,০০০.০০, the bank ৳২৫,০০০.০০, সোহেল owes him ৳৩,০০০.০০ and he owes হারুন ৳১,২০০.০০.

As an owner, I want to record that I took ৳2,000 out of bKash as cash and the agent's charge, so that both balances stay right. Example (sample): TR-26-K7Q2-0001 on 10/12/2026, ৳২,০০০.০০ from বিকাশ to নগদ, charge ৳৩৭.০০.

As a manager on the web, I want to record that I deposited the shop cash in the bank so that the cashbook and the bank balance agree.

**2. Input fields**

Opening balances (PG-A50 wizard; PG-W21 → শুরুর হিসাব; online only):

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `voucher_date` | কোন দিনের শেষের হিসাব / Balances at the end of | date | Y | After the lock date (online: `PERIOD_LOCKED`, BR-POST-07); not after today | The last day of the previous month (BR-M13.08-05) | — | `vouchers.voucher_date` | N |
| `rows[].account_id` | কোন খাত / Account | select | Y | An active account allowed by BR-M13.08-01 | By the step: payment accounts; 1100 for customers; 2010 for suppliers; 2020 or 1110 for workers (loans: FR-M13.08-02) | One row per (account, party) | `voucher_lines.account_id` | N |
| `rows[].party_id` | কার কাছে / Party | picker or quick add (M10.01) | Y for accounts with `requires_party` | An active party of the business | — | One row per (account, party) | `voucher_lines.party_id` | N |
| `rows[].actual_side` | পাবো না দেবো / Owed to us or by us | select | Y | `debit` ("আছে" or "পাবো") or `credit` ("দেবো"); payment accounts allow `credit` only for `bank` (overdraft) | The account's normal balance side | — | Input only (decides the line's `side`) | N |
| `rows[].actual_amount` | আসলে কত / Real amount | money | Y | 0.00–999,999,999,999.99 | — | — | `voucher_lines.meta.actual_amount` (descriptive) | N |
| `rows[].book_amount_seen` | হিসাবডালিতে আছে / In the books | money (signed) | Y | The figure from the preview; checked at save (FR-M13.08-04) | From the preview | — | `voucher_lines.meta.book_amount` (descriptive) | N |
| `rows[].note` | নোট / Note | string | N | ≤ 200 characters | — | — | `voucher_lines.description` | N |
| `notes` | নোট / Note | string | N | ≤ 500 characters | — | — | `vouchers.notes` | N |

The amount and side of each line are computed by the server (FR-M13.08-05); a request that sends `amount`, `side` or `total` gets `VALIDATION_FAILED` with rule `server_computed`.

Transfer (PG-A49; PG-W17):

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `id`, `number` | — | system | Y | Client UUID (FR-ID-02); `TR-` + FY + device + sequence (§3.0.10); web `SRV0` | Made when the form opens | Business | `vouchers.id`, `vouchers.number` | Y |
| `voucher_date` | তারিখ / Date | date | Y | Not in the future (BR-DATE-01) | Today | — | `vouchers.voucher_date` | Y |
| `from_account_id` | কোথা থেকে / From | select | Y | An active payment account | 1010 নগদ টাকা | — | `payment` line `account_id` | Y |
| `to_account_id` | কোথায় / To | select | Y | An active payment account other than `from_account_id` | — | — | `account` line `account_id` | Y |
| `amount` | কত টাকা / Amount | money | Y | 0.01–999,999,999,999.99 | — | — | Both lines' `amount`; `vouchers.total`, `paid_total` | Y |
| `charge_amount` | চার্জ / Charge | money | N | 0.01–999,999,999,999.99 | — | — | `charge` line `amount` | Y |
| `charge_paid_from_account_id` | চার্জ কোথা থেকে কাটা হলো / Charge paid from | select | Y when a charge is given | An active payment account | `from_account_id` | — | `voucher_lines.paid_from_account_id` | Y |
| `notes` | নোট / Note | string | N | ≤ 500 characters | — | — | `vouchers.notes` | Y |
| `files[]` | রসিদের ছবি / Receipt photo | camera or gallery | N | 0–3 photos (M34.01, owner type `voucher`) | — | — | `attachments` | Y |

**3. Workflow and functional requirements**

Opening balances (PG-A50, Owner and Manager, online):

1. Step "তারিখ": the user picks the day whose closing figures are entered. The app calls the preview, which returns, for that date, the book balance of every payment account and of every (account, party) pair that is not 0.00, earlier opening vouchers, and member phones that have not sent entries for more than 24 hours (BR-M13.01-07).
2. Step "টাকা": a row for each active payment account with "হিসাবডালিতে আছে" and "আসলে কত"; "নতুন অ্যাকাউন্ট" adds one (M13.02).
3. Step "পক্ষ": rows "কে পাবে, কে দেবে": party (quick add with role), kind (বিক্রির পাওনা 1100, কেনার দেনা 2010, মজুরি বাকি 2020, শ্রমিকের অগ্রিম 1110), side and amount. Pairs with a book balance are listed already.
4. Step "মজুদ": lists the opening stock already entered and opens M09.01 to add more (keys `core.inventory.opening.*`); it is saved there as its own voucher.
5. Step "ঋণ": lists the loans and দাদন already entered and opens the loan form of M13.05 (PG-A51 "নতুন", "আগে থেকে চলছে") to add one: lender or borrower, kind (নেওয়া ঋণ 2100, নেওয়া দাদন 2110, দেওয়া ঋণ বা দাদন 1120), amount and terms. Each is saved there as its own `opening_balance` voucher carrying the loan's `operation_id` (FR-M13.05-04), as the stock step does with M09.01.
6. Step "মিলিয়ে দেখুন": each row with real amount, book amount and "হিসাবে যাবে" (the difference and its side), the debit and credit totals, and the balancing line on 3030 with MSG-M13.08-05. "শেষ করুন" saves.
7. The server recomputes every book figure, builds the lines, posts, and returns the voucher; PG-A48, PG-A38 and PG-A51 show the new balances after the next pull.

Transfer (PG-A49, offline allowed):

1. The user picks from, to, amount, and, if there was one, the charge and where it was taken from.
2. Before saving, the app shows the generic warning of M13.12 if an account would go below zero.
3. Save writes the voucher and one op; the server builds the lines (FR-M13.08-13) and posts them.
4. A wrong transfer is reversed, or corrected with "ঠিক করুন", from its detail (M13.12).

FR-M13.08-01. Opening balances shall be created only by holders of `core.ledger.opening.create`, through `POST /businesses/{b}/opening-balances`, which the wizard, the party form (M10.01), the payment-account form (M13.02) and the loan form of M13.05 ("আগে থেকে চলছে") all use; the generic voucher create of M13.12 shall refuse the type `opening_balance` (rule `typed_route`). Money-account and loan rows are created only online. One exception [PROPOSED, OI-116]: a party row on 1100 or 2010, or on 2020 or 1110 for a worker, made on the party form (M10.01) may be saved offline; it is sent as a sync op and, when it arrives, the server posts it by `opening_balance.v1` with d = real − book computed at that moment, without the `book_changed` check of FR-M13.08-04 (the phone could not see the book); a date on or before the lock date is handled by BR-POST-08.

FR-M13.08-02. The server shall accept on a row only the accounts of BR-M13.08-01 and shall refuse others with MSG-M13.08-06; a row on an account with `requires_party` needs a party (MSG-M13.08-07); two rows on the same (account, party) are refused (MSG-M13.08-10). Rows on 1120, 2100 and 2110 are accepted only from the loan form of M13.05, with the loan's `operation_id` on the line; the wizard and the party form do not offer them, and a request that sends one from elsewhere gets `VALIDATION_FAILED` (rule `loan_via_m13_05`).

FR-M13.08-03. The opening date shall be after the lock date and not after today; a date on or before the lock date returns `PERIOD_LOCKED` (BR-POST-07).

FR-M13.08-04. The server shall compute each row's book figure as Σ (debit − credit) of the lines on that account, and for party accounts that party, dated on or before the opening date, while holding a transaction-level lock for opening balances of the business; if any figure differs from `book_amount_seen`, it shall save nothing and return `VALIDATION_FAILED` (rule `book_changed`) with the new figures and MSG-M13.08-09.

FR-M13.08-05. For each row the server shall compute d = actual − book, with actual and book signed (debit positive, credit negative); a row with d = 0.00 makes no line (MSG-M13.08-03); otherwise it makes one `account` line with `amount` = |d|, `side` = `debit` when d > 0 and `credit` when d < 0, and `meta` holding the real and book figures.

FR-M13.08-06. The voucher shall be posted by `opening_balance.v1` (BR-M13.08-03); if no row makes a line, nothing is saved and MSG-M13.08-04 is returned.

FR-M13.08-07. The voucher's `subtotal` and `total` shall be Σ of its debit-side lines (item lines of M09.01 count as debit); the review and the detail show the entry's debit and credit totals, including the 3030 line.

FR-M13.08-08. When an account or (account, party) pair already has an opening line in an earlier voucher, the wizard shall show MSG-M13.08-08; the new row is accepted, and because the book figure includes the earlier opening, only the change is posted. The party form of M10.01 keeps its stricter rule for a party's own row: a second non-reversed opening row for the same party and account is refused online (FR-M10.01-06).

FR-M13.08-09. An opening voucher shall be corrected only by reversing it as a whole (M13.12, `core.ledger.opening.reverse`, reason) and entering it again; reversal dates follow BR-POST-04.

FR-M13.08-10. The wizard shall list the member phones that have not sent entries for more than 24 hours (MSG-M13.01-04), because their entries dated on or before the opening date would change the book figures after the opening is saved.

FR-M13.08-11. The party form and the payment-account form shall send their rows to the same service and show the result the same way; the party form's date defaults to today (BR-M10.01-02), the payment-account form's to the default of BR-M13.08-05; both follow FR-M13.08-03.

FR-M13.08-12. A transfer shall move money between two different payment accounts of the same business; online, both must be active; through sync an account archived in the meantime is accepted and the result is flagged `account_archived` (BR-M13.11-11).

FR-M13.08-13. A `transfer` voucher shall have exactly one `account` line on the receiving payment account, one `payment` line on the sending payment account, both of the transfer amount, and at most one `charge` line on 5220 with `paid_from_account_id`; it has no party, no item lines and no due (`total` = `paid_total` = amount).

FR-M13.08-14. The transfer shall be posted by `transfer.v1` (BR-M13.08-06) and shall work offline: the phone gives the number, and the server applies the lock date by channel (BR-M13.11-04).

FR-M13.08-15. The charge is typed by the user; R1 never computes a bank, wallet or agent fee [PROPOSED].

FR-M13.08-16. The transfer form shall not offer the owner's other businesses; it shows MSG-M13.08-14 with a link to PG-A52 (M13.09) for holders of `core.ledger.owner_money.create`.

FR-M13.08-17. A transfer shall be reversed through M13.12 with `core.ledger.transfer.reverse` and a reason; the reversal swaps every line, including the charge, and is dated by BR-POST-04.

**4. Business rules**

BR-M13.08-01. Accounts allowed on opening rows [PROPOSED-G4]:

| Account | Party | Usual side | Other side allowed | Meaning of the other side |
|---|---|---|---|---|
| Payment accounts (1010–1019 cash, 1020–1029 bank, 1030–1039 wallets) | — | debit (money held) | credit, bank only | Overdraft |
| 1100 পাওনা (ক্রেতার কাছে) | Customer | debit | credit | The customer paid in advance |
| 1110 শ্রমিকের অগ্রিম | Worker | debit | — | — |
| 1120 দেওয়া ঋণ ও দাদন | Borrower; only through the loan form of M13.05, with the loan's `operation_id` | debit | — | — |
| 2010 দেনা (বিক্রেতার কাছে) | Supplier | credit | debit | We paid the supplier in advance |
| 2020 বাকি মজুরি | Worker | credit | — | — |
| 2100 নেওয়া ঋণ | Lender; only through the loan form of M13.05, with the loan's `operation_id` | credit | — | — |
| 2110 নেওয়া দাদন | Lender; only through the loan form of M13.05, with the loan's `operation_id` | credit | — | — |

Not allowed here: stock accounts 1200, 1210, 1220 (opening stock is M09.01, by item and store); 1400 and 1410 (the cost of land and machines is information only in R1, OI-64); equity accounts 3010–3040 (3030 is the balancing account; owner money is M13.09); income and expense accounts (they start at zero every period).

BR-M13.08-02. Worked example (sample). On 02/12/2026, before the lock date was set (07/12/2026), রহিম enters on the web the balances at the end of 30/11/2026. Suppose the November entries already in HisabDali (cash paid for hire and wages, nothing received in cash) leave 1010 at −৳1,300.00 on that date, and বাবুল is owed ৳2,200.00 by EX-26-K7Q2-0002 (M07.04). Voucher OB-26-SRV0-0002 (OB-26-SRV0-0001 is the opening stock of 01/12/2026, Part 3a):

| Row | Real amount | হিসাবডালিতে আছে | d = real − book | Line |
|---|---|---|---|---|
| 1010 নগদ টাকা | ৳10,000.00 | −৳1,300.00 | +11,300.00 | Dr 1010 ৳11,300.00 |
| 1030 বিকাশ | ৳5,000.00 | ৳0.00 | +5,000.00 | Dr 1030 ৳5,000.00 |
| 1021 ব্যাংক হিসাব (সঞ্চয়), added in this step | ৳25,000.00 | ৳0.00 | +25,000.00 | Dr 1021 ৳25,000.00 |
| 1100, সোহেল owes us | ৳3,000.00 পাবো | ৳0.00 | +3,000.00 | Dr 1100 ৳3,000.00 (সোহেল) |
| 2010, we owe হারুন | ৳1,200.00 দেবো | ৳0.00 | −1,200.00 | Cr 2010 ৳1,200.00 (হারুন) |
| 2010, we owe বাবুল | ৳2,200.00 দেবো | ৳2,200.00 দেবো | 0.00 | No line (MSG-M13.08-03) |

Entry (rule `opening_balance.v1`, dated 30/11/2026):

| Account | Debit | Credit | party_id |
|---|---|---|---|
| 1010 নগদ টাকা | 11,300.00 | | — |
| 1030 বিকাশ | 5,000.00 | | — |
| 1021 ব্যাংক হিসাব (সঞ্চয়) | 25,000.00 | | — |
| 1100 পাওনা | 3,000.00 | | সোহেল |
| 2010 দেনা | | 1,200.00 | হারুন |
| 3030 শুরুর হিসাবের সমন্বয় | | 43,100.00 | — |
| **Total** | **44,300.00** | **44,300.00** | |

Voucher total = Σ debit-side lines = ৳44,300.00. After it: cash ৳10,000.00, বিকাশ ৳5,000.00 and the bank ৳25,000.00 at the end of 30/11/2026; সোহেল owes ৳3,000.00; হারুন is owed ৳1,200.00; বাবুল still ৳2,200.00.

BR-M13.08-03. Posting rule `opening_balance.v1` [PROPOSED-G4]: each `account` line posts on its `side` to its account with its `party_id`; each item line (M09.01) posts Dr the item's stock account (BR-M13.07-03); the net Σ debit − Σ credit of these lines posts to 3030, as a credit when positive and a debit when negative; zero lines are dropped (FR-M13.11-05). The same rule covers the stock-only opening vouchers of M09.01 (Dr stock / Cr 3030), which Part 3a posted without naming a rule key.

BR-M13.08-04. Why real minus book [PROPOSED, OI-116]. The opening is the balance at the end of a day. If HisabDali already holds entries dated on or before that day, posting the real figure as well would count those entries twice. Posting d = real − book makes the account's balance at the end of the opening date equal the real figure, whatever was entered before. For a business with no earlier entries every book figure is 0.00 and the line equals the real figure.

BR-M13.08-05. Default date and the lock date. The default is the last day of the month before today. On 02/12/2026 it is 30/11/2026 and is accepted (no lock date yet). On 09/12/2026, with the lock date 30/11/2026, the default 30/11/2026 returns `PERIOD_LOCKED`; the owner either uses 01/12/2026 or later, or moves the lock date back with a reason (BR-M13.01-08).

BR-M13.08-06. Posting rule `transfer.v1` [PROPOSED-G4]: Dr the receiving account (the `account` line) / Cr the sending account (the `payment` line), the amount; and for a charge, Dr 5220 ব্যাংক ও মোবাইল চার্জ / Cr `paid_from_account_id`, the charge. Example (sample): TR-26-K7Q2-0001, 10/12/2026, made on রহিম's phone, ৳2,000.00 from 1030 বিকাশ to 1010 নগদ, charge ৳37.00 taken from বিকাশ (sample figure, not a published fee):

| Account | Debit | Credit |
|---|---|---|
| 1010 নগদ টাকা | 2,000.00 | |
| 1030 বিকাশ | | 2,000.00 |
| 5220 ব্যাংক ও মোবাইল চার্জ | 37.00 | |
| 1030 বিকাশ | | 37.00 |
| **Total** | **2,037.00** | **2,037.00** |

বিকাশ goes from ৳5,000.00 to ৳2,963.00; cash from ৳14,500.00 to ৳16,500.00, before the day's other entries (M13.02, BR-M13.02-04). Voucher: total ৳2,000.00, paid ৳2,000.00, due ৳0.00; the charge is outside the totals (M13.12).

BR-M13.08-07. Other transfers (what-if samples, not part of the storyline balances; each entry balances):

| Case | Lines | Entry | Debit total | Credit total |
|---|---|---|---|---|
| Cash deposited in the bank, ৳5,000.00, no charge | account 1021, payment 1010 | Dr 1021 ৳5,000.00 / Cr 1010 ৳5,000.00 | ৳5,000.00 | ৳5,000.00 |
| Cash taken from the bank, ৳3,000.00, bank charge ৳10.00 from the bank | account 1010, payment 1021, charge 5220 from 1021 | Dr 1010 ৳3,000.00, Dr 5220 ৳10.00 / Cr 1021 ৳3,010.00 | ৳3,010.00 | ৳3,010.00 |
| Cash put into bKash at an agent, ৳1,000.00, agent's charge ৳10.00 paid in cash | account 1030, payment 1010, charge 5220 from 1010 | Dr 1030 ৳1,000.00, Dr 5220 ৳10.00 / Cr 1010 ৳1,010.00 | ৳1,010.00 | ৳1,010.00 |

BR-M13.08-08. Going below zero (what-if, not part of the storyline balances). With বিকাশ at ৳2,963.00 (after TR-26-K7Q2-0001), a transfer of ৳3,500.00 from বিকাশ shows the below-zero warning of M13.12 with "−৳৫৩৭.০০"; if the user confirms, it is saved and বিকাশ shows −৳537.00 in red until a missing receipt is entered or the money is counted (M13.02) [PROPOSED, OI-118].

**5. Ledger and stock effect**

| Event | Debit | Credit | Example (totals) |
|---|---|---|---|
| Opening: money and dues held | Payment accounts, 1100, 1110, 1120 | 3030 (balancing) | BR-M13.08-02: ৳44,300.00 = ৳44,300.00 |
| Opening: dues owed, loans taken | 3030 (balancing, when owing exceeds holding) | 2010, 2020, 2100, 2110 | BR-M13.08-02 (হারুন ৳1,200.00 inside the same entry) |
| Transfer | Receiving account | Sending account | BR-M13.08-06: ৳2,037.00 = ৳2,037.00 with the charge |
| Transfer charge | 5220 | The account the charge came from | ৳37.00 |
| Reversal | Lines swapped, dated by BR-POST-04 | | Same totals |

Opening stock (item lines) moves stock through M09.01 (`opening`); this feature moves no stock.

**6. Status flow** (vouchers: `posted` → `reversed`, Part 1)

| From | To | Who | Condition | Side effects |
|---|---|---|---|---|
| (new) | opening `posted` | `core.ledger.opening.create` | Online, date after the lock date; party-form rows also through sync (FR-M13.08-01, BR-POST-08); at least one line | Entry; `party_balances` updated for party lines |
| opening `posted` | `reversed` | `core.ledger.opening.reverse` | Reason; whole voucher (M13.12) | Reversal entry |
| (new) | transfer `posted` | `core.ledger.transfer.create` | Valid; online date after the lock date | Entry |
| transfer `posted` | `reversed` | `core.ledger.transfer.reverse` | Reason; through M13.12, or owner approval when required | Reversal entry |

**7. Permissions** (§2.3 row "Money accounts, transfers, opening balances (M13.02, M13.08)": Owner V C E X R, Manager V C X R, Data entry —, Viewer V X)

| Key | Label (BN / EN) | Owner | Manager | Data entry | Viewer |
|---|---|---|---|---|---|
| `core.ledger.opening.view` | শুরুর হিসাব দেখা / View opening balances | ✓ | ✓ | — | ✓ |
| `core.ledger.opening.create` | শুরুর হিসাব দেওয়া / Enter opening balances | ✓ | ✓ | — | — |
| `core.ledger.opening.reverse` | শুরুর হিসাব বাতিল / Reverse opening balances | ✓ | ✓ | — | — |
| `core.ledger.transfer.view` | টাকা স্থানান্তর দেখা / View transfers | ✓ | ✓ | — | ✓ |
| `core.ledger.transfer.create` | টাকা স্থানান্তর লেখা / Record transfers | ✓ | ✓ | — | — |
| `core.ledger.transfer.reverse` | টাকা স্থানান্তর বাতিল / Reverse transfers | ✓ | ✓ | — | — |

Data entry may create a party (M10.01) but not its opening due, which needs `core.ledger.opening.create`. Opening stock keeps `core.inventory.opening.*` (Part 3a). The "E" of the owner on this row covers the payment-account changes of M13.02; posted openings and transfers are never edited.

**8. Messages**

| ID | Key | Bangla | English |
|---|---|---|---|
| MSG-M13.08-01 | `core.ledger.opening.saved` | শুরুর হিসাব সংরক্ষিত ({number}): {n}টি সারি, সমন্বয় {equity} | Opening balances saved ({number}): {n} rows, balancing amount {equity} |
| MSG-M13.08-02 | `core.ledger.opening.explain_book` | {date} পর্যন্ত {app}-এ এখানে আগেই {book} আছে। সেদিন শেষে আসলে কত ছিল লিখুন; শুধু পার্থক্যটুকু হিসাবে যাবে। | Up to {date} the books already show {book} here. Enter the real amount at the end of that day; only the difference is posted. |
| MSG-M13.08-03 | `core.ledger.opening.matches_book` | বইয়ের সাথে মিলে গেছে; এই সারির জন্য কিছু হিসাবে যাবে না | Matches the books; nothing is posted for this row |
| MSG-M13.08-04 | `core.ledger.opening.nothing_to_post` | সব সারি বইয়ের সাথে মিলে গেছে; নতুন করে কিছু সংরক্ষণের দরকার নেই | Every row matches the books; there is nothing new to save |
| MSG-M13.08-05 | `core.ledger.opening.equity_line` | হিসাব মেলাতে {amount} যাবে "শুরুর হিসাবের সমন্বয়"-এ; এটা মালিকের শুরুর পুঁজি হিসেবে দেখায় | To balance, {amount} goes to "Opening balance equity"; it shows as the owner's starting capital |
| MSG-M13.08-06 | `core.ledger.opening.account_not_allowed` | এই খাতের শুরুর হিসাব এখানে দেওয়া যায় না। মজুদ দিন "মজুদ" ধাপে; জমি ও যন্ত্রের দাম শুধু তথ্য হিসেবে থাকে। | Opening balances for this account cannot be entered here. Enter stock in the "Stock" step; the cost of land and machines is kept as information only. |
| MSG-M13.08-07 | `core.ledger.opening.party_needed` | এই সারিতে কার কাছে পাওনা বা দেনা, তা বেছে নিন | Choose who owes or is owed on this row |
| MSG-M13.08-08 | `core.ledger.opening.already_has_opening` | "{account}" ({party})-এর শুরুর হিসাব আগেই {date}-এ দেওয়া আছে ({number})। নতুন সংখ্যা দিলে শুধু পার্থক্য যাবে। | Opening balances for "{account}" ({party}) were already entered on {date} ({number}). A new figure posts only the difference. |
| MSG-M13.08-09 | `core.ledger.opening.book_changed` | এর মধ্যে নতুন এন্ট্রি এসেছে; {n}টি সারিতে বইয়ের হিসাব বদলেছে। দেখে আবার সংরক্ষণ করুন। | New entries arrived meanwhile; the book figure changed on {n} rows. Check them and save again. |
| MSG-M13.08-10 | `core.ledger.opening.duplicate_row` | একই খাত ও একই পক্ষের দুটি সারি আছে; একটি রাখুন | Two rows have the same account and party; keep one |
| MSG-M13.08-11 | `core.ledger.transfer.saved` | "{from}" থেকে "{to}"-এ {amount} নেওয়া হলো; চার্জ {charge} | {amount} moved from "{from}" to "{to}"; charge {charge} |
| MSG-M13.08-12 | `core.ledger.transfer.same_account` | যেখান থেকে আর যেখানে, দুটো একই অ্যাকাউন্ট হতে পারবে না | The two accounts must be different |
| MSG-M13.08-13 | `core.ledger.transfer.charge_hint` | চার্জ খরচ হিসেবে "ব্যাংক ও মোবাইল চার্জ" খাতে যাবে | The charge goes to the expense heading "Bank and mobile charges" |
| MSG-M13.08-14 | `core.ledger.transfer.to_other_business` | নিজের অন্য ব্যবসায় টাকা পাঠাতে "মালিকের টাকা ও নিজের ব্যবসার লেনদেন" খুলুন | To send money to your other business, open "Owner money and inter-business" |
| MSG-M13.08-15 | `core.ledger.transfer.reverse_confirm` | {number} বাতিল করবেন? "{from}" ও "{to}"-এর টাকা আগের মতো হবে, চার্জসহ। কারণ লিখুন। | Reverse {number}? "{from}" and "{to}" return to their earlier amounts, charge included. Give a reason. |

Also used: MSG-M13.01-04 (phones that have not sent), MSG-M13.01-10 (system account), MSG-M13.11-01 (posted late), `core.ledger.period_locked`, `core.common.internet_required` (opening wizard offline); the M13.12 messages for reversal, correction and the below-zero warning.

**9. Edge cases**

| Category | Case | Expected behaviour |
|---|---|---|
| Empty data | The wizard is finished with every amount 0.00 on a new business | MSG-M13.08-04; nothing saved |
| Empty data | A transfer without an amount | `core.validation.required` |
| Duplicates | The same opening is saved twice by a double tap on the web | Idempotency-Key replays the first result (FR-ID-04); one voucher |
| Duplicates | The owner enters cash ৳10,000.00 again for 30/11/2026 in a second wizard run | MSG-M13.08-08; the book now shows ৳10,000.00, d = 0.00, no line, MSG-M13.08-04 |
| Duplicates | Owner and manager, offline, both record the same bKash cash-out | Both posted; the second flagged `possible_duplicate` (M25.03, with the payment accounts in place of the party, M13.12); "এটি বাতিল করুন" reverses it |
| Deleting a referenced record | A party with an opening due is archived | Archive is refused while its balance is not 0.00 (M10.01); the lines keep the party |
| Cancellation | The user leaves the wizard at step 3 | Nothing is saved; on the web the steps are kept as a draft in the browser only [PROPOSED] |
| Concurrency | A sync batch posts a November cash payment while the wizard is open for 30/11/2026 | At save the cash book figure differs from the one seen: `VALIDATION_FAILED` (rule `book_changed`) and MSG-M13.08-09; nothing saved |
| Concurrency | Owner and manager save openings for the same date at the same moment | The opening lock serializes them; the second recomputes its book figures, which now include the first, and gets `book_changed` if any row differs |
| 7 days offline | A manager offline adds a new party with an opening row "পাবো ৳800.00" on 1100 | The party and its row are saved offline (M10.01) and sent as ops; at sync the row is posted by `opening_balance.v1` with d = real − book at that moment (FR-M13.08-01); a loan row is not offered offline (`core.common.internet_required`, M13.05) |
| 7 days offline | 5 transfers made offline over 7 days | All posted in order on arrival; those dated on or before a lock date set meanwhile are posted late (BR-M13.11-04) |
| Module disabled | `core.sales` is off | The customer step still works (1100 belongs to `core.ledger`); quick add gives the role `customer` |
| Permission removed | A manager loses `core.ledger.transfer.create` while an offline transfer is unsent | The op is rejected with `FORBIDDEN` and shown in Not sent (PG-A66); the owner may enter it |
| Closed period | Opening for 30/11/2026 entered online on 09/12/2026 with lock date 30/11/2026 | `PERIOD_LOCKED`; use 01/12/2026 or later (BR-M13.08-05) |
| Closed period | A transfer made offline on 28/11/2026 arrives on 09/12/2026 | Posted on 01/12/2026 with `posted_late`; the voucher keeps 28/11/2026 (BR-POST-08) |
| Mixed digits | Real amount "২৫,০০০", charge "৩৭" | 25000.00 and 37.00 (BR-TXT-03) |
| Very large values | A wizard with 500 party rows | Accepted in one voucher (`ledger.max_lines_per_entry` 500 counts the 3030 line, so at most 499 rows); the 500th row is refused with `core.validation.max` and the user saves the rest as a second voucher |
| Very large values | A transfer of ৳1,000,000,000,000.00 | Refused with `core.validation.max` (BR-NUM-03) |

**10. API**

```
GET  /businesses/{b}/opening-balances/preview?date=2026-11-30              core.ledger.opening.create
← 200 { "date": "2026-11-30",
        "rows": [ { "account_id": "…a1010", "code": "1010", "party_id": null, "book_amount": "-1300.00" },
                  { "account_id": "…a2010", "code": "2010", "party_id": "…p61", "party_name": "বাবুল", "book_amount": "-2200.00" } ],
        "earlier_openings": [ { "id": "…v01", "number": "OB-26-SRV0-0001", "voucher_date": "2026-12-01", "kind": "stock" } ],
        "unsynced_devices": [] }
POST /businesses/{b}/opening-balances                                       core.ledger.opening.create (online)
→ { "id": "0193f4…v02", "voucher_date": "2026-11-30", "notes": "নভেম্বরের শেষের হিসাব",
    "rows": [ { "account_id": "…a1010", "actual_side": "debit", "actual_amount": "10000.00", "book_amount_seen": "-1300.00" },
              { "account_id": "…a1030", "actual_side": "debit", "actual_amount": "5000.00", "book_amount_seen": "0.00" },
              { "account_id": "…a1021", "actual_side": "debit", "actual_amount": "25000.00", "book_amount_seen": "0.00" },
              { "account_id": "…a1100", "party_id": "…p25", "actual_side": "debit", "actual_amount": "3000.00", "book_amount_seen": "0.00" },
              { "account_id": "…a2010", "party_id": "…p26", "actual_side": "credit", "actual_amount": "1200.00", "book_amount_seen": "0.00" },
              { "account_id": "…a2010", "party_id": "…p61", "actual_side": "credit", "actual_amount": "2200.00", "book_amount_seen": "-2200.00" } ] }
← 201 { "id": "0193f4…v02", "number": "OB-26-SRV0-0002", "voucher_type": "opening_balance", "voucher_date": "2026-11-30",
        "total": "44300.00", "lines_made": 5, "rows_unchanged": 1,
        "entry": { "id": "…e02", "debit_total": "44300.00", "credit_total": "44300.00",
                   "equity_line": { "account_code": "3030", "side": "credit", "amount": "43100.00" } } }
← 422 VALIDATION_FAILED (rule `book_changed`) with "fields": { "rows.0.book_amount_seen": [ { "params": { "book_amount": "-2300.00" } } ] }
← 422 VALIDATION_FAILED (rule `nothing_to_post`) with MSG-M13.08-04
← 409 PERIOD_LOCKED
POST /businesses/{b}/vouchers                                                core.ledger.transfer.create (M13.12)
→ { "id": "0193f5…v51", "number": "TR-26-K7Q2-0001", "voucher_type": "transfer", "voucher_date": "2026-12-10",
    "notes": "এজেন্টের কাছে ক্যাশ আউট",
    "lines": [ { "line_kind": "account", "account_id": "…a1010", "amount": "2000.00" },
               { "line_kind": "payment", "account_id": "…a1030", "amount": "2000.00" },
               { "line_kind": "charge", "account_id": "…a5220", "amount": "37.00", "paid_from_account_id": "…a1030" } ] }
← 201 { "id": "0193f5…v51", "number": "TR-26-K7Q2-0001", "status": "posted", "total": "2000.00", "paid_total": "2000.00",
        "due_total": "0.00", "charges_total": "37.00", "flags": [], "entry_id": "…e51" }
POST /businesses/{b}/vouchers/{id}/reverse                                   core.ledger.opening.reverse or core.ledger.transfer.reverse (M13.12)
Errors: VALIDATION_FAILED (rules `server_computed`, `book_changed`, `nothing_to_post`, `same_account`, `not_allowed`, `loan_via_m13_05`), PERIOD_LOCKED, FORBIDDEN, INVALID_TRANSITION (already reversed), BUSINESS_SUSPENDED
```

The transfer form sends the shape above; the server checks it (FR-M13.08-13). Sync: entity `voucher` type `transfer` (create, reverse) and type `opening_balance` (reverse; create only for the party-form rows of FR-M13.08-01), both pulled 400 days (end of this part).

**11. Audit events:** `core.ledger.opening.posted` (voucher, rows with real and book figures, balancing amount), `core.ledger.opening.reversed` (reason), `core.ledger.transfer.created`, `core.ledger.transfer.reversed` (reason). The entries are audited through these events (M13.11 item 11).

**12. AI:** No. §2.3 gives no AI entry on this row; AI never drafts opening balances or transfers in R1.

**13. Acceptance criteria**

AC-M13.08-01. Given the November entries leave 1010 at −৳1,300.00 and বাবুল is owed ৳2,200.00 on 30/11/2026, and no lock date is set, when রহিম saves the opening of BR-M13.08-02 on 02/12/2026, then OB-26-SRV0-0002 is posted with five lines, no line for বাবুল, and Cr 3030 ৳43,100.00; the entry's debit and credit totals are both ৳44,300.00; and 1010 shows ৳10,000.00 at the end of 30/11/2026.

AC-M13.08-02 (negative). Given the lock date is 30/11/2026, when the owner saves an opening dated 30/11/2026 on 09/12/2026, then `PERIOD_LOCKED` is returned and nothing is saved.

AC-M13.08-03. Given বিকাশ holds ৳5,000.00 and cash ৳14,500.00, when রহিম records TR-26-K7Q2-0001 on 10/12/2026 for ৳2,000.00 from বিকাশ to নগদ with a charge of ৳37.00 from বিকাশ, then the entry is Dr 1010 ৳2,000.00, Dr 5220 ৳37.00 / Cr 1030 ৳2,037.00 in total, বিকাশ shows ৳2,963.00 and cash ৳16,500.00.

AC-M13.08-04 (offline). Given the lock date is 30/11/2026, when a transfer made offline on 28/11/2026 arrives on 09/12/2026, then its entry is dated 01/12/2026 with `posted_late = true`, the voucher keeps 28/11/2026, and the owner receives MSG-M13.11-01.

AC-M13.08-05 (concurrency). Given the wizard for 30/11/2026 showed cash at −৳1,300.00, when a November cash payment of ৳1,000.00 is posted by sync before the owner saves, then the save returns `VALIDATION_FAILED` with rule `book_changed`, MSG-M13.08-09 and the new figure −৳2,300.00, and no voucher is written.

AC-M13.08-06 (negative). Given a transfer with the same account as from and to, when it is saved online, then `VALIDATION_FAILED` with rule `same_account` and MSG-M13.08-12 is returned; and given a member with the Data entry role, when the member calls `POST /businesses/{b}/opening-balances`, then `FORBIDDEN` is returned.

AC-M13.08-07. Given OB-26-SRV0-0002 is posted and the lock date is 30/11/2026, when the owner reverses it on 09/12/2026 with a reason, then the reversal is dated 01/12/2026 (BR-POST-04), every line including the 3030 line is swapped, and সোহেল's balance on 1100 returns to ৳0.00.

AC-M13.08-08 (offline). Given a manager's phone is offline and its party form adds a new supplier with the row "দেবো ৳1,250.00" on 2010 dated today, when the ops sync, then the party is created and the row is posted by `opening_balance.v1` with d = −1,250.00 − 0.00: Cr 2010 ৳1,250.00 (the supplier) / Dr 3030 ৳1,250.00, ৳1,250.00 on each side; and the phone never offers a loan row offline.

---

### M13.09 · Owner money and dealings between the owner's two businesses

**M13.09 · Owner money and dealings between the owner's two businesses · MS3 · Core · M13 (`core.ledger`) · depends on M02.01, M02.04, M13.11, M13.12, M13.02, M25.03, M25.05 · tables `vouchers` (new columns `counterpart_business_id`, `pair_id`), `voucher_lines`, `ledger_entries`, `ledger_lines`, `memberships` · voucher types `owner_contribution`, `owner_drawing`, `inter_business`**

**1. Description and user story**

An owner often mixes family money and farm money. This feature records the two plain cases. "মালিক টাকা দিলেন" (owner contribution, OC) is the owner's own money put into the business; "মালিক টাকা নিলেন" (owner drawing, OD) is money taken out for the family. Neither is income or expense, so neither changes profit. When the same person owns two businesses on HisabDali, "অন্য ব্যবসায় পাঠানো" (inter-business, IB) moves money from one to the other: each business gets its own voucher, its own books stay balanced, and the owner's combined view (M13.06) nets the two. Only the owner sees and uses this feature (§2.3).

As an owner, I want to put my savings into the farm's cash and later take money for the family, so that the farm's cash is right and its profit is not distorted. Example (sample): on 11/12/2026 রহিম puts ৳5,000.00 of his savings into the farm's cash; on 14/12/2026 he takes ৳3,000.00 from it for a family need.

As an owner of a farm and a seedling nursery, I want to send money from the farm to the nursery in one step, so that both books show it the same day. Example: on 20/12/2026 রহিম sends ৳10,000.00 from "রহিম খামার" (cash) to "রহিম নার্সারি" (cash); on 28/12/2026 the nursery sends ৳4,000.00 back.

**2. Input fields** (PG-A52, PG-W18)

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `voucher_type` | কী হলো / What happened | select: মালিক টাকা দিলেন, মালিক টাকা নিলেন, অন্য ব্যবসায় পাঠানো | Y | `owner_contribution`, `owner_drawing`, `inter_business` | মালিক টাকা নিলেন | — | `vouchers.voucher_type` | Y; `inter_business` N (FR-M13.09-06) |
| `number` | নম্বর / Number | read-only | Y | §3.0.10 with OC, OD or IB | Next local number | Business | `vouchers.number` | Y |
| `voucher_date` | তারিখ / Date | date | Y | Not in the future; after the lock date of this business, and for IB also of the other business (FR-M13.09-08) | Today | — | `vouchers.voucher_date` | Y |
| `amount` | কত টাকা / Amount | money | Y | 0.01–999,999,999,999.99 | — | — | `payment` line `amount`; `vouchers.total`, `paid_total` | Y |
| `account_id` | কোন হিসাবে / কোন হিসাব থেকে · Into / From account | select | Y | An active payment account of this business | 1010 Cash | — | `voucher_lines.account_id` (line kind `payment`) | Y |
| `counterpart_business_id` | কোন ব্যবসায় / To which business | select | Y for IB | An active business of which the user is the owner, not this one (FR-M13.09-05) | The only one, if one | — | `vouchers.counterpart_business_id` (new column) | N |
| `counterpart_account_id` | সেখানে কোন হিসাবে / Into which account there | select | Y for IB | An active payment account of the other business | Its 1010 Cash | — | The other business's voucher's `payment` line | N |
| `notes` | নোট / Note | string | N | ≤ 500 characters | — | — | `vouchers.notes` (both vouchers for IB) | Y |
| `reason` | বাতিলের কারণ / Reason to reverse | string | Y on reverse | 10–250 characters | — | — | `vouchers.reversal_reason` | Y (IB: N) |

No party is used (Part 1 §5.6 voucher types). `pair_id` is set by the server for IB.

**3. Workflow and functional requirements**

1. The owner opens PG-A52 from "আরও" → "মালিকের হিসাব", chooses what happened, the amount and the account, and saves. OC and OD save offline like any voucher.
2. For OD, the form shows the chosen account's current balance from local data; if the amount is larger, MSG-M13.09-04 asks for confirmation.
3. For IB, the form lists the user's other businesses where the user is owner, then that business's payment accounts (from the local data of that business, or online). Saving needs internet; the server writes both vouchers in one transaction and both businesses show the money at once.
4. The list on PG-A52 shows OC, OD and IB vouchers with a running "মালিক মোট দিয়েছেন / নিয়েছেন" for the fiscal year and, for each other business, the net amount sent (the balance of 3040 by counterpart).

FR-M13.09-01. An owner contribution shall be an `owner_contribution` voucher with one or more `payment` lines and no party, posted by `owner_contribution.v1`: Dr the payment account / Cr 3010 Owner capital.

FR-M13.09-02. An owner drawing shall be an `owner_drawing` voucher with one or more `payment` lines and no party, posted by `owner_drawing.v1`: Dr 3020 Owner drawings / Cr the payment account. An amount above the account's balance shall be warned (MSG-M13.09-04) but not refused.

FR-M13.09-03. The keys of this feature shall be `owner_only` (M02.03): they cannot be granted to another role. Lists and details of these vouchers (PG-A52, PG-A47) shall be shown only to holders of `core.ledger.owner_money.view` or `core.ledger.inter_business.view`.

FR-M13.09-04. In the cashbook (M13.02), account statements (M13.01) and the party-free day totals seen by a non-owner, a line from these voucher types shall show the amount, the date and the label "মালিকের লেনদেন" (MSG-M13.09-05), without the number, notes or counterpart business [PROPOSED].

FR-M13.09-05. An inter-business transfer shall be allowed only when the user is the owner (an active `owner` membership) of both businesses, both businesses are `active`, and the counterpart is not this business (MSG-M13.09-09, -10, -12, -14).

FR-M13.09-06. An inter-business transfer shall be made online only (`core.common.internet_required`); the app does not queue it [PROPOSED].

FR-M13.09-07. The server shall write, in one database transaction, one `inter_business` voucher in each business, with the same `pair_id`, `counterpart_business_id` = the other business, and one `payment` line each: the giving business posts `inter_business.v1` Dr 3040 / Cr its payment account; the receiving business posts Dr its payment account / Cr 3040. Each business's context is set before its own writes; neither step reads the other business's books (BR-M02.04-02) [PROPOSED, OI-126].

FR-M13.09-08. The lock date of each business shall apply to its own voucher: online, a date on or before either business's lock date shall be refused with `PERIOD_LOCKED` and MSG-M13.09-11 naming that business; nothing is written in either business.

FR-M13.09-09. Each voucher of a pair shall be numbered in its own business's sequence (§3.0.10): from a phone both carry the phone's device code; from the web both use `SRV0`.

FR-M13.09-10. Reversing either voucher of a pair shall reverse both in one transaction with the same reason, each dated by its own business's lock date (BR-POST-04); it needs `core.ledger.inter_business.reverse` and is online only.

FR-M13.09-11. Only money moves through `inter_business`. Goods moving between the two businesses shall be recorded as a sale in one and a purchase in the other (M12.01, M11.01) [PROPOSED].

FR-M13.09-12. The statement of 3040 in each business shall show the counterpart business per line (from `vouchers.counterpart_business_id`), and the combined view (M13.06) shall net 3040 across the owner's businesses by `pair_id`.

FR-M13.09-13. Owner contributions, drawings and inter-business transfers shall never appear in profit and loss (M13.06); the owner's view of profit shows drawings of the period below the profit as "মালিক নিয়েছেন" for information.

FR-M13.09-14. OC and OD shall be reversed by `core.ledger.owner_money.reverse` with a reason, dated by BR-POST-04.

**4. Business rules**

BR-M13.09-01. Posting rules [PROPOSED-G4]:

| Rule key | Voucher | Debit | Credit | Dimensions |
|---|---|---|---|---|
| `owner_contribution.v1` | `owner_contribution` OC | Payment account(s) | 3010 Owner capital | — |
| `owner_drawing.v1` | `owner_drawing` OD | 3020 Owner drawings | Payment account(s) | — |
| `inter_business.v1` (giving business) | `inter_business` IB | 3040 Inter-business account | Payment account | `counterpart_business_id`, `pair_id` on the voucher |
| `inter_business.v1` (receiving business) | `inter_business` IB | Payment account | 3040 Inter-business account | Same |

BR-M13.09-02. Owner contribution (sample). On 11/12/2026 রহিম saves OC-26-K7Q2-0001, ৳5,000.00 into 1010 Cash, note "নিজের সঞ্চয় থেকে সার কেনার জন্য": Dr 1010 নগদ টাকা ৳5,000.00 / Cr 3010 মালিকের মূলধন ৳5,000.00; debit total ৳5,000.00 = credit total ৳5,000.00. Profit does not change.

BR-M13.09-03. Owner drawing (sample). On 14/12/2026 রহিম saves OD-26-K7Q2-0001, ৳3,000.00 from 1010 Cash, note "পরিবারের খরচ": Dr 3020 মালিকের উত্তোলন ৳3,000.00 / Cr 1010 নগদ টাকা ৳3,000.00; debit total ৳3,000.00 = credit total ৳3,000.00. Profit does not change; family spending paid from the farm's money is a drawing, never an expense of the farm. Crop eaten at home is also a drawing, recorded as other use of crop (M08.05, Dr 3020).

BR-M13.09-04. Inter-business transfer (sample). রহিম owns "রহিম খামার" (`…f001`) and "রহিম নার্সারি" (`…f004`, business type `farm`, no lock date). On 20/12/2026 he sends ৳10,000.00 from the farm's cash to the nursery's cash, from his phone K7Q2. The server writes, in one transaction, with `pair_id` `…x71`:

| Business | Voucher | Account | Debit | Credit | Counterpart |
|---|---|---|---|---|---|
| রহিম খামার | IB-26-K7Q2-0001 | 3040 নিজের অন্য ব্যবসার হিসাব / Inter-business account | 10,000.00 | | রহিম নার্সারি |
| রহিম খামার | IB-26-K7Q2-0001 | 1010 নগদ টাকা / Cash | | 10,000.00 | |
| | | **Total (রহিম খামার)** | **10,000.00** | **10,000.00** | |
| রহিম নার্সারি | IB-26-K7Q2-0001 | 1010 নগদ টাকা / Cash | 10,000.00 | | |
| রহিম নার্সারি | IB-26-K7Q2-0001 | 3040 নিজের অন্য ব্যবসার হিসাব / Inter-business account | | 10,000.00 | রহিম খামার |
| | | **Total (রহিম নার্সারি)** | **10,000.00** | **10,000.00** | |

Both numbers are IB-26-K7Q2-0001 because each business has its own sequence; numbers are unique per business (§3.0.10).

BR-M13.09-05. Money sent back (sample). On 28/12/2026, in "রহিম নার্সারি", রহিম sends ৳4,000.00 back to the farm: the nursery's IB-26-K7Q2-0002 posts Dr 3040 ৳4,000.00 / Cr 1010 ৳4,000.00, and the farm's IB-26-K7Q2-0002 posts Dr 1010 ৳4,000.00 / Cr 3040 ৳4,000.00 (each total ৳4,000.00). The farm's 3040 then shows a debit balance of 10,000.00 − 4,000.00 = ৳6,000.00 ("রহিম নার্সারিতে গেছে ৳৬,০০০.০০"); the nursery's shows a credit balance of ৳6,000.00. In the combined view (M13.06) the two cancel: +6,000.00 − 6,000.00 = ৳0.00, and the owner's total cash is unchanged by the two transfers.

BR-M13.09-06. Reversal with two lock dates (what-if, not part of the storyline balances). On 05/01/2027 the farm's lock date is moved to 20/12/2026; the nursery has none. On 06/01/2027 রহিম reverses the pair of BR-M13.09-04 with the reason "ভুল ব্যবসায় পাঠানো হয়েছিল". The farm's reversal is dated 21/12/2026 (the day after its lock date) and the nursery's 20/12/2026 (the original date), both in one transaction; each reversal entry is ৳10,000.00 = ৳10,000.00. For 20/12/2026 alone the combined view shows the pair as unmatched by ৳10,000.00 and marks it, because the two sides are dated one day apart (M13.06).

BR-M13.09-07. What non-owners see [PROPOSED]. সেলিম (manager) opens the farm's cashbook for 14/12/2026 and sees "মালিকের লেনদেন · −৳৩,০০০.০০" with no number or note; he cannot open the voucher. The day's closing cash is the same for him and for the owner.

BR-M13.09-08. Owner paying a farm cost from his pocket [PROPOSED]. When রহিম pays a farm cost from his own pocket, two entries record it: an owner contribution into cash, then the expense paid from cash (M13.03). Example (what-if, not part of the storyline balances): ৳500.00 of transport paid from his pocket on 15/12/2026 → OC Dr 1010 ৳500.00 / Cr 3010 ৳500.00, then the expense Dr 5200 ৳500.00 / Cr 1010 ৳500.00 (each total ৳500.00); cash is unchanged and the farm's cost is right.

**5. Ledger and stock effect**

| Event | Debit | Credit | Example (totals) |
|---|---|---|---|
| Owner puts money in | Payment account | 3010 | BR-M13.09-02: ৳5,000.00 = ৳5,000.00 |
| Owner takes money out | 3020 | Payment account | BR-M13.09-03: ৳3,000.00 = ৳3,000.00 |
| Inter-business, giving business | 3040 | Payment account | BR-M13.09-04: ৳10,000.00 = ৳10,000.00 |
| Inter-business, receiving business | Payment account | 3040 | BR-M13.09-04: ৳10,000.00 = ৳10,000.00 |
| Reversal | The original lines swapped, in each business | | BR-M13.09-06 |

Accounts 3010, 3020 and 3040 are equity (Part 1 §5.6) and are never in profit and loss. No stock effect. OC and OD reaching the server offline dated on or before the lock date are posted the day after it with `posted_late` (BR-POST-08).

**6. Status flow** (vouchers: `posted` → `reversed`, Part 1)

| From | To | Who | Condition | Side effects |
|---|---|---|---|---|
| (new) | `posted` (OC, OD) | `core.ledger.owner_money.create` | Valid; date after the lock date online | Posting |
| (new) | `posted` (IB pair) | `core.ledger.inter_business.create`, owner of both businesses | Online; FR-M13.09-05, -08 | Two postings in one transaction |
| `posted` | `reversed` (OC, OD) | `core.ledger.owner_money.reverse` | Reason | Reversal posted (BR-POST-04) |
| `posted` | `reversed` (IB pair) | `core.ledger.inter_business.reverse` | Reason; online | Both vouchers reversed, each dated by its own lock date |

**7. Permissions** (§2.3 row "Owner money and inter-business": Owner V C X R; Manager, Data entry and Viewer —)

| Key | Label (BN / EN) | Owner | Manager | Data entry | Viewer |
|---|---|---|---|---|---|
| `core.ledger.owner_money.view` | মালিকের টাকার হিসাব দেখা / View owner money | ✓ (owner only) | — | — | — |
| `core.ledger.owner_money.create` | মালিকের টাকা দেওয়া-নেওয়া লেখা / Record owner money | ✓ (owner only) | — | — | — |
| `core.ledger.owner_money.reverse` | মালিকের টাকার এন্ট্রি বাতিল / Reverse owner money | ✓ (owner only) | — | — | — |
| `core.ledger.owner_money.export` | মালিকের টাকার হিসাব প্রিন্ট ও export / Print and export owner money | ✓ (owner only) | — | — | — |
| `core.ledger.inter_business.view` | নিজের ব্যবসাগুলোর লেনদেন দেখা / View inter-business transfers | ✓ (owner only) | — | — | — |
| `core.ledger.inter_business.create` | নিজের অন্য ব্যবসায় টাকা পাঠানো / Send money to another own business | ✓ (owner only; owner of both) | — | — | — |
| `core.ledger.inter_business.reverse` | নিজের ব্যবসাগুলোর লেনদেন বাতিল / Reverse an inter-business transfer | ✓ (owner only) | — | — | — |
| `core.ledger.inter_business.export` | নিজের ব্যবসাগুলোর লেনদেন প্রিন্ট ও export / Print and export inter-business transfers | ✓ (owner only) | — | — | — |

`core.ledger.owner_money.create` is the key Part 2a lists as "defined later". All eight keys are `owner_only` in the `core.ledger` manifest, so a custom role cannot hold them (M02.03).

**8. Messages**

| ID | Key | Bangla | English |
|---|---|---|---|
| MSG-M13.09-01 | `core.ledger.owner_money.contribution_saved` | মালিকের দেওয়া {amount} "{account}"-এ জমা হলো | {amount} from the owner was added to "{account}" |
| MSG-M13.09-02 | `core.ledger.owner_money.drawing_saved` | মালিক "{account}" থেকে {amount} নিলেন | The owner took {amount} from "{account}" |
| MSG-M13.09-03 | `core.ledger.owner_money.not_in_profit` | মালিকের টাকা দেওয়া বা নেওয়া লাভ-ক্ষতিতে ধরা হয় না | Money the owner puts in or takes out is not counted in profit or loss |
| MSG-M13.09-04 | `core.ledger.owner_money.more_than_balance` | "{account}"-এ এখন {balance} আছে। এর বেশি নিলে হিসাবে টাকা মাইনাস দেখাবে। তবুও লিখবেন? | "{account}" has {balance} now. Taking more will show a negative balance. Save anyway? |
| MSG-M13.09-05 | `core.ledger.owner_money.masked_line` | মালিকের লেনদেন | Owner's transaction |
| MSG-M13.09-06 | `core.ledger.owner_money.reverse_confirm` | মালিকের {amount}-এর এন্ট্রি বাতিল করবেন? কারণ লিখুন। | Reverse the owner entry of {amount}? Give a reason. |
| MSG-M13.09-07 | `core.ledger.owner_money.family_is_drawing` | পরিবারের খরচ খামারের খরচ নয়; এটা "মালিক টাকা নিলেন" হিসেবে লিখুন | Family spending is not a farm cost; record it as "Owner took money" |
| MSG-M13.09-08 | `core.ledger.inter_business.saved` | "{from}" থেকে "{to}"-তে {amount} পাঠানো হলো; দুই ব্যবসাতেই লেখা হয়েছে | {amount} sent from "{from}" to "{to}"; recorded in both businesses |
| MSG-M13.09-09 | `core.ledger.inter_business.not_owner_of_both` | দুটো ব্যবসারই মালিক হলে তবেই এক ব্যবসা থেকে আরেক ব্যবসায় টাকা পাঠানো যায় | You can send money between businesses only if you own both |
| MSG-M13.09-10 | `core.ledger.inter_business.no_other_business` | আপনার মালিকানায় আর কোনো চালু ব্যবসা নেই | You own no other active business |
| MSG-M13.09-11 | `core.ledger.inter_business.period_locked` | "{business}"-এর হিসাব {date} পর্যন্ত বন্ধ; এই তারিখে পাঠানো যাবে না | Accounts of "{business}" are closed up to {date}; you cannot send on this date |
| MSG-M13.09-12 | `core.ledger.inter_business.counterpart_suspended` | "{business}" এখন স্থগিত আছে; সেখানে টাকা পাঠানো যাবে না | "{business}" is suspended; you cannot send money there |
| MSG-M13.09-13 | `core.ledger.inter_business.reverse_both` | এটা বাতিল করলে "{other}"-এর এন্ট্রিটাও বাতিল হবে। কারণ লিখুন। | Reversing this also reverses the entry in "{other}". Give a reason. |
| MSG-M13.09-14 | `core.ledger.inter_business.same_business` | একই ব্যবসার এক হিসাব থেকে আরেক হিসাবে সরাতে "টাকা স্থানান্তর" ব্যবহার করুন | To move money between accounts of the same business, use "Transfer" |
| MSG-M13.09-15 | `core.ledger.inter_business.goods_hint` | মাল পাঠাতে এক ব্যবসায় বিক্রি আর অন্যটিতে কেনা লিখুন | To move goods, record a sale in one business and a purchase in the other |

Also used: `core.common.internet_required` (inter-business), MSG-M13.11-01 (posted late), MSG-M13.11-02 (already reversed), MSG-M13.11-04 (reason), MSG-M25.03-01 (look-alike), `core.ledger.period_locked` (Part 2b BR-M13.01-06).

**9. Edge cases**

| Category | Case | Expected behaviour |
|---|---|---|
| Empty data | Amount left empty | `core.validation.required`; nothing saved |
| Empty data | The owner has only one business and chooses "অন্য ব্যবসায় পাঠানো" | MSG-M13.09-10; the option is shown disabled |
| Duplicates | A double tap on "সংরক্ষণ" for OD-26-K7Q2-0001 | One op ID; the replay returns the stored result (M25.03) |
| Duplicates | The owner's two phones, offline, each record a drawing of ৳3,000.00 from cash on 14/12/2026 | Both posted; the second flagged `possible_duplicate` (M25.03); the owner reverses one if needed |
| Deleting a referenced record | The owner archives the nursery's cash account that a pair used | Allowed only at a zero balance (BR-M13.01-04); the posted pair is unaffected |
| Deleting a referenced record | "রহিম নার্সারি" is closed (M02.01) while its 3040 balance with "রহিম খামার" is ৳6,000.00 | The farm keeps its 3040 balance and its statement shows the counterpart as "বন্ধ ব্যবসা"; new transfers to it are refused (MSG-M13.09-10) [PROPOSED] |
| Cancellation | The owner reverses the farm's IB-26-K7Q2-0001 | MSG-M13.09-13; both vouchers of the pair are reversed in one transaction |
| Concurrency | The owner reverses the same pair on the web and on the phone at the same moment | The first reverses both; the second gets `INVALID_TRANSITION` with MSG-M13.11-02 |
| Concurrency | The receiving business's lock date is moved to 20/12/2026 while an IB dated 20/12/2026 is being saved | The posting waits on the business row (BR-M13.11-05) and then gets `PERIOD_LOCKED` with MSG-M13.09-11; nothing is written in either business |
| 7 days offline | Drawings and contributions made offline for a week | Queued and posted in order; IB was not possible offline (`core.common.internet_required`) |
| Module disabled | Any module is switched off in either business | `core.ledger` cannot be switched off (Part 1 §2.2), so the feature stays available to the owner; a suspended counterpart business gets MSG-M13.09-12 |
| Permission removed | The owner edits the Manager role to add `core.ledger.owner_money.view` | Refused: the key is `owner_only` (M02.03) |
| Permission removed | রহিম hands over the nursery and is no longer its owner | New transfers to it are refused (MSG-M13.09-09); posted pairs stay in both books |
| Closed period | Lock date 30/11/2026; an online drawing dated 28/11/2026 | `PERIOD_LOCKED` (BR-POST-07); from an offline phone it posts on 01/12/2026 with `posted_late` |
| Closed period | An IB dated on or before the nursery's lock date | `PERIOD_LOCKED` with MSG-M13.09-11 naming "রহিম নার্সারি"; nothing written in either business |
| Mixed digits | Amount "৫,০০০" | 5000.00 (BR-TXT-03) |
| Very large values | A contribution of ৳999,999,999,999.99 | Fits the money type; posted |

**10. API**

```
POST /businesses/{b}/vouchers                                    core.ledger.owner_money.create (owner only)
→ { "id": "0193f5…v61", "voucher_type": "owner_drawing", "number": "OD-26-K7Q2-0001", "voucher_date": "2026-12-14",
    "lines": [ { "line_kind": "payment", "account_id": "…a1010", "amount": "3000.00" } ], "notes": "পরিবারের খরচ" }
← 201 { "id": "0193f5…v61", "status": "posted", "total": "3000.00", "flags": [], "version": 1 }

POST /businesses/{b}/inter-business                              core.ledger.inter_business.create in both businesses (owner of both; online only)
→ { "counterpart_business_id": "…f004", "voucher_date": "2026-12-20", "amount": "10000.00",
    "from_account_id": "…a1010", "to_account_id": "…n1010", "notes": "চারা তৈরির খরচের জন্য",
    "vouchers": [ { "business_id": "…f001", "id": "0193f6…v71", "number": "IB-26-K7Q2-0001" },
                  { "business_id": "…f004", "id": "0193f6…v72", "number": "IB-26-K7Q2-0001" } ] }
← 201 { "pair_id": "0193f6…x71",
        "vouchers": [ { "business_id": "…f001", "id": "0193f6…v71", "status": "posted" },
                      { "business_id": "…f004", "id": "0193f6…v72", "status": "posted" } ] }
← 422 VALIDATION_FAILED on "counterpart_business_id" (MSG-M13.09-09, -10, -12, -14)
← 409 PERIOD_LOCKED with "details": { "business_id": "…f004", "lock_date": "2026-12-20" }

GET  /businesses/{b}/inter-business?filter[counterpart_business_id]=…f004&limit=25   core.ledger.inter_business.view   (read on 31/12/2026)
← 200 { "items": [ { "pair_id": "0193f6…x71", "voucher_id": "0193f6…v71", "number": "IB-26-K7Q2-0001",
                     "date": "2026-12-20", "direction": "sent", "amount": "10000.00", "status": "posted" },
                   { "pair_id": "0193f6…x72", "voucher_id": "0193f6…v73", "number": "IB-26-K7Q2-0002",
                     "date": "2026-12-28", "direction": "received", "amount": "4000.00", "status": "posted" } ],
        "totals": { "net_sent": "6000.00" }, "next_cursor": null }
POST /businesses/{b}/vouchers/{id}/reverse                        core.ledger.owner_money.reverse or core.ledger.inter_business.reverse   (what-if of BR-M13.09-06)
→ { "reason": "ভুল ব্যবসায় পাঠানো হয়েছিল" }
← 200 { "reversed": [ { "business_id": "…f001", "id": "0193f6…v71", "reversal_date": "2026-12-21" },
                      { "business_id": "…f004", "id": "0193f6…v72", "reversal_date": "2026-12-20" } ] }
Errors: VALIDATION_FAILED, UNKNOWN_FIELD, PERIOD_LOCKED, INVALID_TRANSITION, FORBIDDEN, NOT_FOUND
```

`counterpart_business_id` is the only body field that names another business. It is checked against the caller's own memberships, not against the path business's data; an ID the caller does not own returns `VALIDATION_FAILED` with MSG-M13.09-09, never `NOT_FOUND`, so the existence of other businesses is not revealed (addition to FR-M02.04-03, OI-126).

Sync: entity `voucher` adds the types `owner_contribution` and `owner_drawing` (`create`, `reverse`), pulled only to devices of users holding `core.ledger.owner_money.view`; `inter_business` vouchers are pulled (never pushed) to the owner's devices in each business. Other members pull the ledger lines of these types with the masked description of FR-M13.09-04.

**11. Audit events:** `core.ledger.owner_money.created`, `.reversed` (reason); `core.ledger.inter_business.created` (pair, both businesses), `.reversed` (reason). The inter-business events are written in both businesses' audit logs. Postings are audited by the Ledger (M13.11).

**12. AI:** No. §2.3 gives no AI entry on owner money in R1.

**13. Acceptance criteria**

AC-M13.09-01. Given the owner রহিম, when he saves an owner contribution of ৳5,000.00 into 1010 on 11/12/2026, then OC-26-K7Q2-0001 posts Dr 1010 ৳5,000.00 / Cr 3010 ৳5,000.00 and the period's profit is unchanged.

AC-M13.09-02. Given the owner রহিম, when he saves a drawing of ৳3,000.00 from 1010 on 14/12/2026, then OD-26-K7Q2-0001 posts Dr 3020 ৳3,000.00 / Cr 1010 ৳3,000.00, and সেলিম's cashbook shows the line as "মালিকের লেনদেন" with the amount and no number or note.

AC-M13.09-03. Given রহিম owns "রহিম খামার" and "রহিম নার্সারি", when he sends ৳10,000.00 online on 20/12/2026 from the farm's 1010 to the nursery's 1010, then two vouchers IB-26-K7Q2-0001 with the same `pair_id` exist, one in each business, posting Dr 3040 / Cr 1010 ৳10,000.00 in the farm and Dr 1010 / Cr 3040 ৳10,000.00 in the nursery.

AC-M13.09-04 (negative). Given সেলিম is manager of "রহিম খামার", when he calls `POST /businesses/…f001/vouchers` with `voucher_type` `owner_drawing`, then `FORBIDDEN` is returned and nothing is posted.

AC-M13.09-05 (negative). Given রহিম is data entry, not owner, of "করিম এগ্রো" (`…f002`), when he sends an inter-business transfer from "রহিম খামার" to `…f002`, then `VALIDATION_FAILED` with MSG-M13.09-09 is returned and nothing is written in either business.

AC-M13.09-06 (negative). Given the nursery's lock date is 20/12/2026, when রহিম sends an inter-business transfer dated 20/12/2026, then `PERIOD_LOCKED` with MSG-M13.09-11 naming "রহিম নার্সারি" is returned and neither business has a new voucher.

AC-M13.09-07 (offline). Given রহিম's phone is offline, when he records a drawing of ৳3,000.00 and opens "অন্য ব্যবসায় পাঠানো", then the drawing is queued and posted after sync, and the inter-business option shows `core.common.internet_required` and cannot be saved.

AC-M13.09-08 (concurrency). Given the pair of 20/12/2026, when রহিম reverses it from the web and from the phone at the same moment, then both vouchers are reversed exactly once and the second request gets `INVALID_TRANSITION`.

AC-M13.09-09. Given (what-if, BR-M13.09-06) the farm's lock date 20/12/2026 and none in the nursery, when রহিম reverses the pair of 20/12/2026 on 06/01/2027, then the farm's reversal is dated 21/12/2026 and the nursery's 20/12/2026, both in one transaction.

AC-M13.09-10 (negative). Given the posting of the nursery's voucher fails, when an inter-business transfer is saved, then the farm's voucher is rolled back too and MSG-M13.11-05 is shown.

---

### M13.12 · Universal voucher: one table for every money document, type-based data in JSONB

**M13.12 · Universal voucher: one table for every money document, type-based data in JSONB · MS3 · Core · M13 (`core.ledger`) · depends on M13.11, M13.07, M09.02, M09.03, M31.06, M31.07, M25.02, M25.03, M25.05, M41.02, M02.03, M34.01, M22.02 · tables `vouchers`, `voucher_lines` (new columns `paid_from_account_id`, `side`, `discount_share`), `voucher_reversal_requests` (new), `document_sequences` (new), `entity_types`, `field_definitions`, `party_balances`, `attachments` · entity types `voucher/*` (Part 1 §5.6)**

**1. Description and user story**

Every money document of HisabDali is a row of `vouchers` with its lines in `voucher_lines`: sales, purchases, expenses, wages, harvests, transfers, opening balances, loans. This feature is the engine behind them. `VoucherService` creates, reverses and corrects vouchers for every type. For each request it reads the type's rules from `entity_types.rules`, checks the lines, computes every amount, gives or checks the number, and calls `StockService` (M09.02) and `PostingService` (M13.11). All of this runs in one database transaction (BR-POST-01). Fields that only one type needs are kept in the voucher's JSONB `meta`, validated by `field_definitions` (M31.06). Quantities, money, accounts, parties, operations and assets stay in columns (Plan rule 19).

The feature also gives the screens that work across types:
- The voucher list and detail (PG-A47; web PG-W16 "All vouchers"), with filters and export.
- "বাতিল" (reverse) and "ঠিক করুন" (correct: reverse and enter again in one step).
- Owner approval of reversals when the business turns it on (FR-M02.03-R09).

Each type's own feature specifies its form, posting rule and examples (M11, M12, M13.03, M13.05, M13.08, M13.09, Part 3b). Those features rely on the rules here for:
- amounts and discount;
- the party needed for a due;
- payment, set-off and charge lines;
- numbering;
- reversal, correction and approval.

As a farmer, I want one list of all my entries, so that I can find any sale, payment or expense by date, party or number and see what it did to my money. Example: রহিম filters December 2026 by "টাকা স্থানান্তর" and finds TR-26-K7Q2-0001 (M13.08).

As an owner, I want my manager's reversals to wait for my approval, so that no entry disappears from the books without my knowing. Example (what-if): সেলিম asks to reverse TR-26-M3XR-0001; রহিম approves it the next day (BR-M13.12-08).

As a farmer who typed ৳200 instead of ৳2,000, I want to correct the entry in one step, so that I do not have to reverse it and type it again separately.

**2. Input fields**

Generic create (`POST /businesses/{b}/vouchers`, and the same body in a sync op). The type screens of each feature fill these fields.

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `id` | — | uuid | Y | UUIDv7 made by the client (FR-ID-02); the web may leave it out | Made when the form opens | Business | `vouchers.id` | Y |
| `number` | নম্বর / Number | system | Y on a phone; not sent from the web | BR-M13.12-06 | Next number of the device's series | Business (UNIQUE) | `vouchers.number` | Y |
| `voucher_type` | ধরন / Type | select | Y | A `voucher` type in `entity_types` whose module is enabled and whose rule `generic_create` is true (BR-M13.12-01) | From the screen | — | `vouchers.voucher_type` | Y |
| `voucher_date` | তারিখ / Date | date | Y | Not after today (BR-DATE-01); online after the lock date (BR-POST-07) | Today | — | `vouchers.voucher_date` | Y |
| `party_id` | কার সাথে / Party | picker or quick add (M10.01) | By the type's `party_rule`; always when `due_total` > 0 (FR-M13.12-07) | An active party of the business | — | — | `vouchers.party_id` | Y |
| `operation_id`, `asset_id` | কোন ফসল, জমি বা যন্ত্র / Crop cycle, plot or machine | picker | N | Of the business; the cycle's plot fills `asset_id` (FR-M13.11-10) | — | — | `vouchers.operation_id`, `vouchers.asset_id`, default for every line | Y |
| `discount_total` | ছাড় / Discount | money | N | Only for types with `allow_discount`; 0.00 ≤ discount ≤ subtotal | 0.00 | — | `vouchers.discount_total` | Y |
| `ref_voucher_id` | আগের এন্ট্রি / Original entry | uuid | Y for return types | A posted voucher of a type in the rule `ref_types` (M11.03, M12.03); set by the server for corrections | — | — | `vouchers.ref_voucher_id` | Y |
| `notes` | নোট / Note | string | N | ≤ 500 characters | — | — | `vouchers.notes` | Y |
| `meta.<key>` | From `field_definitions` | By the definition | By the definition | M31.06. A key not defined for (`voucher`, type) gets `UNKNOWN_FIELD`. Values are descriptive only (Plan rule 19) | `rules.default` | — | `vouchers.meta` | Y |
| `files[]` | ছবি / Photos | camera or gallery | N | M34.01, owner type `voucher` | — | — | `attachments` | Y |
| `origin`, `ai_request_id` | — | system | Y / N | `app`, `web`, `ai`; `ai` needs `ai_request_id` (M36.02, MS4). The link is checked by the origin hook inside the create transaction (FR-M13.12-26): an invalid link, or `ai` with no active hook (module off), saves the voucher with `origin` = `app`, `ai_request_id` = NULL and the flag `ai_link_dropped` and never rejects it (FR-M36.02-19, FR-M36.02-31) | From the client | — | `vouchers.origin`, `vouchers.ai_request_id` | Y |
| `lines[].line_kind` | — | enum | Y | `item`, `account`, `payment`, `charge`, as allowed by the rule `line_kinds` | — | — | `voucher_lines.line_kind` | Y |
| `lines[].item_id`, `qty`, `unit_id`, `rate` | পণ্য, পরিমাণ, একক, দর / Item, quantity, unit, rate | picker, number, select, rate | Y on item lines | Active item; qty > 0, 3 decimals; a unit of the item's dimension; rate 0.0000–9,999,999,999.9999, 4 decimals (BR-NUM-03) | The item's default unit; the last rate used | — | `voucher_lines` columns; `factor` and `qty_base` copied by the server | Y |
| `lines[].stock_location_id`, `lot_id` | গুদাম, লট / Store, lot | select | Y for stocked items; the lot as M09.03 requires | Active store; a lot of the item | Default store; the lot picked by M09.03 | — | `voucher_lines` columns | Y |
| `lines[].account_id` | খাত বা অ্যাকাউন্ট / Account | select | Y on account, payment and charge lines | Allowed for the line kind by the type (FR-M13.12-04) | Payment lines: 1010 নগদ টাকা | — | `voucher_lines.account_id` | Y |
| `lines[].amount` | টাকা / Amount | money | Y on account, payment and charge lines | 0.01–999,999,999,999.99; on item lines it is computed and must not be sent | — | — | `voucher_lines.amount` | Y |
| `lines[].paid_from_account_id` | কোথা থেকে দেওয়া / Paid from | select | Y on charge lines only | An active payment account | The voucher's first payment account, else 1010 | — | `voucher_lines.paid_from_account_id` | Y |
| `lines[].party_id` | কার / Party | picker | By the type (per-line parties, set-off lines) | Active party; on a set-off line it is the voucher's party (filled by the server) | The voucher's party | — | `voucher_lines.party_id` | Y |
| `lines[].operation_id`, `asset_id` | — | picker | N | As the header | The header's values | — | `voucher_lines` columns | Y |
| `lines[].description` | বিবরণ / Description | string | N | ≤ 200 characters | — | — | `voucher_lines.description` | Y |

The server sets `subtotal`, `total`, `paid_total`, `due_total`, item-line `amount`, `discount_share`, `side`, `factor`, `qty_base`, `posted_late`, `flags` and line `meta`. A request that sends any of them gets `VALIDATION_FAILED` with rule `server_computed` (FR-M13.12-03).

Other inputs:

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `reason` (reverse, correct) | বাতিলের কারণ / Reason | string | Y | 10–250 characters (BR-POST-03) | — | — | `vouchers.reversal_reason`; `voucher_reversal_requests.reason` | Y |
| `voucher` (correct) | নতুন এন্ট্রি / New entry | object | Y | The generic create body of the same type, with a new `id` | Copied from the old voucher | — | A new voucher | Y |
| `note` (approve, reject) | মালিকের মন্তব্য / Owner's note | string | Y to reject, N to approve | ≤ 250 characters | — | — | `voucher_reversal_requests.decision_note` | N |
| List filters | ধরন, তারিখ, অবস্থা, পক্ষ, অ্যাকাউন্ট, ফসল, জমি বা যন্ত্র, সতর্কতা, কে লিখেছেন, খুঁজুন / Type, dates, status, party, account, cycle, plot or machine, flags, made by, search | chips, date range, pickers, text | N | Search ≥ 2 characters; dates at most 400 days apart on the phone | This month, status "চালু" | — | Not stored | Y for the last 400 days |

**3. Workflow and functional requirements**

Create (every type, through its own screen or route):

1. The screen fills the fields above. Before saving, the app shows the totals and, for a payment that takes a payment account below zero, the warning MSG-M13.12-07 (FR-M13.12-18).
2. Online, the web sends the body with an `Idempotency-Key`. Offline, the phone gives the number and queues one op.
3. The server checks membership, the module of the type, and the type's create key (FR-M02.03-02). It validates the body by the type's rules and computes every amount. It checks or gives the number. Then it calls `StockService` for item lines and `PostingService` with the type's `posting_rule`, writes `sync_changes`, and commits.
4. The response returns the voucher with its number, amounts, flags and entry ID. The type screen shows its own "saved" message or MSG-M13.12-01.

Voucher list and detail (PG-A47; PG-W16):

1. Type chips show the types whose view key the user holds. The list shows the number, date, type, party, total, paid and due, status, flag icons, and a dot for entries not yet sent.
2. Filters and search narrow the list. When one type is chosen, a totals strip shows the count, Σ total, Σ paid and Σ due.
3. The detail shows:
   - the header and the lines by kind (items, headings, payments and set-offs, charges);
   - subtotal, discount, total, paid, due and charges;
   - the ledger entry (debit, credit and totals) to holders of `core.ledger.ledger.view`, and the stock movements to holders of `core.inventory.stock.view`;
   - links: activity, original, the correction that replaced it or that it replaced, returns, reversal, request;
   - photos, who made it, on which device, and from where (app, web, AI).
4. Actions in ⋮, each shown only when allowed:
   - "বাতিল";
   - "ঠিক করুন";
   - the type's own actions, for example the sale memo of M12.04;
   - "দুটোই ঠিক আছে" for a `possible_duplicate` flag (M25.03).

Reverse: "বাতিল" → MSG-M13.12-11 with the reason → the voucher is reversed (FR-M13.12-12). If the business needs owner approval, a request is made instead (FR-M13.12-15).

Correct: "ঠিক করুন" opens the type's form filled from the old voucher with a new ID → the user changes it → MSG-M13.12-15 → the old voucher is reversed and the new one posted in one step (FR-M13.12-14).

Approval (owner): NTF-24 → PG-A47 filter "অনুমোদন বাকি" → the request with the voucher, the reason and who asked → "মঞ্জুর" or "নাকচ" with a note.

FR-M13.12-01. Vouchers and voucher lines shall be written only by `VoucherService`. Every route that creates, reverses or corrects a voucher shall call it, including the typed routes (Part 3a, Part 3b, M13.02, M13.08) and the activity engine (M41.02). An architecture test shall fail the build if any other class inserts or updates these tables.

FR-M13.12-02. Create shall run these steps in one transaction:
- (a) check the type and its module;
- (b) check the lines against the type's rules (FR-M13.12-04);
- (c) validate `meta` against the field definitions;
- (d) compute the amounts (FR-M13.12-05);
- (e) check or give the number (FR-M13.12-06);
- (f) save the voucher and its lines;
- (g) move stock through `StockService` for item lines;
- (h) post through `PostingService` with the type's `posting_rule`;
- (i) write `sync_changes`.

Any failure rolls back everything (BR-POST-01).

FR-M13.12-03. Amounts shall be computed only by the server. A request that sends any of the following gets `VALIDATION_FAILED` with rule `server_computed` and nothing is saved:
- `subtotal`, `total`, `paid_total` or `due_total`;
- the `amount` of an item line;
- `discount_share`, `side`, `factor`, `qty_base` or line `meta`.

FR-M13.12-04. The server shall check each line against the type's rules (BR-M13.12-01):
- the line kind is allowed, and the count of each kind is within the rule;
- an `account` line uses an account the type allows (for example an expense heading on `expense`);
- a `payment` line uses an account with `is_payment_account` or a set-off account of the type (FR-M13.12-09);
- a `charge` line uses an account in `charge_accounts`.

A broken rule returns `VALIDATION_FAILED` with rule `line_kind_not_allowed` or `account_not_allowed`.

FR-M13.12-05. The server shall compute:
- each item line's `amount` = round₂(`qty` × `rate`) and `qty_base` (BR-NUM-01, BR-NUM-02);
- `subtotal` by the rule `subtotal_mode`: Σ item and account lines, or for `debit_side` Σ item lines and debit-side account lines;
- `discount_share` per line (BR-M13.12-03);
- `total` = subtotal − `discount_total`;
- `paid_total` = Σ payment lines, set-off lines included;
- `due_total` = total − paid_total (generated column).

Charge lines are left out of all of these.

FR-M13.12-06. Numbers shall follow §3.0.10 with these checks [PROPOSED, OI-15]:
- The prefix is the type's `number_prefix`.
- FY is the fiscal year of `voucher_date`, not of the day the voucher was made.
- The device code is the code of the device that sent the op, or `SRV0` for the web and for vouchers made only on the server.
- The sequence has at least 4 digits.

Further rules:
- A phone's number that breaks these rules gets `VALIDATION_FAILED` with rule `number_format`.
- A number already used by another ID gets `VALIDATION_FAILED` with rule `number_taken` and MSG-M13.12-28.
- `SRV0` numbers come from `document_sequences`, read and raised with a row lock in the create transaction.
- A number never changes after it is given, even when BR-DATE-01 corrects the date.

FR-M13.12-07. For a type with a `due_account`, a voucher whose `due_total` is above 0.00 shall need a party. Without one, the server returns `VALIDATION_FAILED` (rule `party_required`) with MSG-M13.12-03. The due posts to the type's `due_account` with that party. For a type without a `due_account`, `due_total` has no meaning and is never shown, summed or read as a due (BR-M13.12-09). Payment lines above the total are refused by the CHECK on `paid_total`; the server returns `VALIDATION_FAILED` (rule `paid_above_total`) with MSG-M13.12-02.

FR-M13.12-08. A header discount shall be allowed only for types with `allow_discount`. Otherwise the server returns `VALIDATION_FAILED` (rule `discount_not_allowed`). A discount above the subtotal gets `VALIDATION_FAILED` (rule `discount_above_subtotal`) with MSG-M13.12-04. The discount is shared over item and account lines by BR-M13.12-03 and stored in `discount_share`; the form shows MSG-M13.12-05. Income, expense and stock values post the net line amount (`amount` − `discount_share`); stock bought enters at the net amount (M13.07).

FR-M13.12-09. Set-off lines [PROPOSED]:
- A `payment` line may use an account listed in the type's `set_off_accounts` instead of money. It always carries the voucher's party. R1 has exactly three such types:
  - `wage_payment` ← 1110 শ্রমিকের অগ্রিম of the same worker (M07.03);
  - `sale` ← 2110 নেওয়া দাদন of the same party, with the দাদন's `operation_id` on the line, offered only to holders of `core.ledger.loan.create`; a set-off line from any other user gets `FORBIDDEN` (M12.01, M13.05);
  - `supplier_payment` ← 1100 পাওনা of the same party (M11.02).
- `expense` and `income` have no set-off lines (M13.03).
- A set-off line counts in `paid_total` and posts on the same side as a money payment of that type.
- Online, the server reads the balance under a row lock, in the account's normal direction: the party's `party_balances` row on that account, or, for an account kept per operation (2110 দাদন, M13.05), that operation's balance with the loan's row locked. A set-off above that balance gets `VALIDATION_FAILED` (rule `set_off_above_balance`) with MSG-M13.12-08; the type's form may show its own message first (MSG-M07.03-03, MSG-M11.02-06, MSG-M12.01-08, MSG-M13.05-11).
- Through sync, the voucher is accepted and flagged `set_off_over` (a wage payment is flagged `advance_overused` by M07.03), and the maker and the owner see MSG-M13.12-09.

FR-M13.12-10. Charge lines [PROPOSED]:
- A `charge` line records a cost the business paid on top of the money moved. Its `account_id` is the charge account and its `paid_from_account_id` is the payment account the charge came from.
- It is outside subtotal, total, paid and due, and posts Dr `account_id` / Cr `paid_from_account_id`, with the line's or the header's `operation_id` and `asset_id`.
- The voucher's response and list show `charges_total` = Σ charge lines, computed when read.
- A charge the other party adds to its bill is an item or account line of that bill, not a charge.

FR-M13.12-11. `side` shall be filled only on `account` lines of types with `side_lines` (M13.08 opening balances, M13.02 cash counts), by the service of that type; it is NULL on all other lines.

FR-M13.12-12. Reversal through `POST /businesses/{b}/vouchers/{id}/reverse` shall need the type's reverse key and a reason of 10–250 characters (MSG-M13.11-04). In one transaction it shall:
1. lock the voucher row;
2. check that the status is `posted`;
3. reverse the stock movements through `StockService` (online: `INSUFFICIENT_STOCK` if any balance would fall below zero, BR-POST-06);
4. reverse the entry through `PostingService`, dated by BR-POST-04;
5. set `status` = `reversed`, `reversal_reason`, `reversed_at` and `reversed_by`, and answer with MSG-M13.12-12.

A voucher already reversed gets `INVALID_TRANSITION` with MSG-M13.11-02.

FR-M13.12-13. Reversal through this route shall be refused with `INVALID_TRANSITION` in two cases:
- the voucher has `activity_id`: it is reversed or replaced only through its activity (M41.02); MSG-M13.12-14;
- a posted return points to it: the return is reversed first; MSG-M13.12-13.

FR-M13.12-14. "ঠিক করুন" shall be offered for types with `correctable` to holders of both the reverse key and the create key. On the web it is one call, `POST /businesses/{b}/vouchers/{id}/correct`, that reverses the old voucher and creates the new one in one transaction. The new voucher has `ref_voucher_id` = the old one, the old one shows "বদলে লেখা হয়েছে: {number}", and the user sees MSG-M13.12-16.

From a phone it is a reverse op and a create op that depends on it. The create carries `ref_voucher_id` (§3.0.6), and each op runs in its own transaction.

Online, the stock check covers the net change per item and store of the two vouchers together, as FR-M08.01-11 does. From MS3, for an item with `track_lots` (M09.03), the check is on the net change per item, lot and store, the `stock_balances` row that the online negative check locks (Part 4a, data dictionary row 19): the reversal uses the lot of each movement it reverses (FR-M09.03-03), and the new voucher takes the lot named in each line's `voucher_lines.lot_id`, or the store's stock without a lot when `lot_id` is NULL (FR-M09.03-06, -07, -19). So a correction that takes no lot of a store below zero is never refused for lack of stock (FR-M08.01-11). Return types are not correctable, because their `ref_voucher_id` already names the original (MSG-M13.12-17). Types with their own correct route keep it (harvest, Part 3b).

FR-M13.12-15. When `businesses.settings.reversal_needs_owner_approval` is true, a reversal or correction by a member who is not the owner shall not post anything. Instead:
1. The same checks as FR-M13.12-12 and -13 run.
2. A `voucher_reversal_requests` row is written with status `pending`, kind `reverse` or `correct`; a correction stores the new voucher's body in `replacement`.
3. The server returns 202 with MSG-M13.12-18, and NTF-24 goes to the owner with MSG-M13.12-19.

The voucher stays `posted` and shows MSG-M13.12-24. The owner's own reversals post at once [PROPOSED, OI-115].

FR-M13.12-16. Through sync, a reverse op that needs approval shall get op status `flagged` with flag `reversal_pending` and `record.reversal_request_id`. A dependent create op with `ref_voucher_id` naming that voucher (a correction) shall not be posted: its body is stored in the request's `replacement`, the kind becomes `correct`, and the op gets the same flag. Its number stays reserved for it.

FR-M13.12-17. Only the owner shall decide requests (`core.ledger.voucher.approve`, owner only, online):
- "মঞ্জুর" runs the reversal, and for `correct` the creation of the replacement, in one transaction with the checks of FR-M13.12-12 to -14. If a check fails, the request stays `pending` and the owner sees the error.
- "নাকচ" needs a note. The replacement is dropped, its number is never used, and the requester sees MSG-M13.12-21.
- The requester may withdraw a pending request.
- When the voucher is reversed by another path, a pending request becomes `cancelled`.

Approve, reject and withdraw lock the request row: the first one wins, and a later one gets `INVALID_TRANSITION`. Each decision sends NTF-24 to the requester. A voucher has at most one pending request (MSG-M13.12-22).

FR-M13.12-18. Before saving a voucher that takes money out of a payment account (a payment line of an outgoing type, the sending side of a transfer, or a charge), the app shall estimate that account's balance and warn with MSG-M13.12-07 if it would fall below zero. The estimate is the last synced balance plus this phone's unsent entries, minus this payment. Saving is allowed after confirmation; the server never refuses a voucher for it (BR-M13.12-10) [PROPOSED, OI-118].

FR-M13.12-19. `GET /businesses/{b}/vouchers` shall return the vouchers of the types whose view key the user holds, newest first (`voucher_date`, then number).
- Filters: `filter[voucher_type]` (one or more), `filter[status]`, `filter[date_from]`, `filter[date_to]`, `filter[party_id]`, `filter[account_id]` (any line on that account), `filter[operation_id]`, `filter[asset_id]`, `filter[flag]`, `filter[reversal_pending]`, `filter[created_by]`, `filter[origin]` (`app`, `web`, `ai`, `system`; FR-M36.02-32).
- `q` searches the number (Bangla digits normalized, BR-TXT-03), the party name and the notes.
- `totals` are given when exactly one type is filtered, and leave out reversed vouchers unless the status filter asks for them.

FR-M13.12-20. The phone shall show the list from the vouchers pulled for the last 400 days (M25.05) and its own unsent vouchers on top with a dot and MSG-M13.12-25. Older dates need internet (MSG-M25.05-04). Balances on the list and detail are as of the last sync.

FR-M13.12-21. `GET /businesses/{b}/vouchers/{id}` shall return the voucher, its lines and links. It adds the ledger entry only for holders of `core.ledger.ledger.view` (cost of goods sold is part of it), and the stock movements only for holders of `core.inventory.stock.view`.

FR-M13.12-22. Export (`GET /businesses/{b}/vouchers/export`, `core.ledger.voucher.export`, online) shall produce Excel or CSV of the filtered list with one row per voucher, only for types the user can view. It is limited to `voucher.list_export_max_rows` rows (MSG-M13.12-27).

FR-M13.12-23. Creates for a type with `generic_create` false shall be refused on `POST /businesses/{b}/vouchers` with `VALIDATION_FAILED` (rule `typed_route`) and MSG-M13.12-10, which names the screen to use. A body that sends `activity_id` gets the same answer, because only M41.02 links vouchers to activities.

FR-M13.12-24. When the module of a type is switched off, its create, reverse and correct return `MODULE_DISABLED` (FR-M13.11-12). Its posted vouchers stay in the list, the detail and the ledger (FR-M31.04-07).

FR-M13.12-25. Each voucher type's rules shall be declared in its module's manifest (M31.01) and seeded into `entity_types`. A CI check shall fail when:
- a type has no `number_prefix` or its prefix is used by another type;
- its `posting_rule` is not registered;
- a key it names does not exist.

FR-M13.12-26. Origin hook (extension point). For a voucher whose `origin` is not `app`, `web` or `system`, `VoucherService` shall call the hook that a module registered for that origin through its manifest (M31.01), inside the create transaction. A hook may refuse nothing and change no amount or line; it may only set `origin` to `app`, add the flag `ai_link_dropped` and write its own module's rows. Core never names the module. R1 has one hook, `ai`, registered by M36.02: it checks the link to `ai_request_id`, and an invalid link saves the voucher with `origin` = `app`, `ai_request_id` = NULL and the flag `ai_link_dropped` and does not reject it (FR-M36.02-19). When no hook is active for the origin (its module is off, M31.04), `VoucherService` itself does the same (FR-M36.02-31).

FR-M13.12-27. `VoucherService::preview(body)` shall run FR-M13.12-02 steps (a) to (d), the checks of (e) that need no number, the default store and lot (M09.03), the lock-date check, the stock check as a warning and the look-alike check (M25.03), and shall return the computed fields, flags and warnings. It writes nothing, gives no number, moves no stock and posts nothing. M36.02 uses it for its drafts; any form may use it to show server totals before saving.

**4. Business rules**

BR-M13.12-01. Voucher type rules (new keys in `entity_types.rules` for entity `voucher`; `number_prefix` and `posting_rule` exist) [PROPOSED]. Values for the three types of this part of M13 are below. Other features set their own types' values, for example `sale`: `due_account` 1100, `money_direction` `in`, `set_off_accounts` [2110], `allow_discount` true (M12.01).

| Key | Meaning | `transfer` | `opening_balance` | `cash_count` |
|---|---|---|---|---|
| `number_prefix` | Prefix in the number | TR | OB | CA |
| `posting_rule` | Rule key (M13.11) | `transfer.v1` | `opening_balance.v1` | `cash_count.v1` |
| `line_kinds` | Allowed kinds with their counts | account 1, payment 1, charge 0–1 | account 1–499 (M13.08) or item 1–500 (M09.01), never both in one voucher | account 1, payment 1 |
| `party_rule` | `none`, `optional`, `required`, `per_line` | `none` | `per_line` | `none` |
| `due_account` | Template code that takes `due_total` with the party; empty = no due | — | — | — |
| `money_direction` | Side of payment lines: `in` (debit), `out` (credit), `against_side` (opposite of the account line's `side`) | `out` | — (no payment lines) | `against_side` |
| `set_off_accounts` | Party accounts a payment line may use instead of money | — | — | — |
| `charge_accounts` | Accounts a charge line may use | 5220 | — | — |
| `allow_discount` | Header discount allowed | false | false | false |
| `side_lines` | Account lines carry `side` | false | true | true |
| `subtotal_mode` | `all_lines` or `debit_side` | `all_lines` | `debit_side` | `all_lines` |
| `ref_types` | Types `ref_voucher_id` may name (returns) | — | — | — |
| `generic_create` | Created through `POST /businesses/{b}/vouchers` | true | false (`/opening-balances`, `/stock/opening`) | false (`/cash-counts`) |
| `correctable` | "ঠিক করুন" offered | true | false | false |
| `keys` | View, create and reverse keys | `core.ledger.transfer.view`, `.create`, `.reverse` | Account lines: `core.ledger.opening.view`, `.create`, `.reverse`; item lines: `core.inventory.stock.view`, `core.inventory.opening.create`, `.reverse` | `core.ledger.ledger.view`, `core.ledger.cashbook.create`, `.reverse` |

Voucher types added or changed by the MS3 features of this part (each owning feature sets its own rule values): `cash_count` CA (M13.02, new, above); `advance_return` AR (M07.03, new); `wage_payment` WP (set-off on 1110, M07.03); `sale` SL, `collection` CL, `sale_return` SR (M12); `purchase` PU, `supplier_payment` SP (set-off on 1100), `purchase_return` PR (M11); `crop_other_use` OU (M08.05); `expense` EX and `income` IN (M13.03; no set-off, charge or discount lines); `loan_received` LR, `loan_repayment` LP, `loan_given` LG, `loan_recovery` LC (M13.05); `owner_contribution` OC, `owner_drawing` OD, `inter_business` IB (M13.09). Loans themselves are operations of the types `borrowing` LN, `dadan_taken` DN and `lending` LD (M13.05), not vouchers. New system account: 5920 টাকা মেলানোর পার্থক্য (M13.02, BR-M13.02-06).

BR-M13.12-02. How lines post. Every posting rule follows these line conventions [PROPOSED-G4]:

| Line kind | Posts | Amount |
|---|---|---|
| `item` | Stock moves through `StockService` (movement type from the rule); the type's rule gives the accounts (income or stock, and COGS) | Net amount for income and stock bought; COGS at cost (M13.07) |
| `account` | The account, on the side the rule gives (expense debit, income credit, transfer debit) or on the line's `side` | Net amount |
| `payment` | The account on the `money_direction` side; a set-off line the same, with `party_id` | `amount` |
| `charge` | Dr `account_id` / Cr `paid_from_account_id` | `amount` |
| Due | `due_account` with the party, on the side opposite the payment lines (in → Dr 1100; out → Cr 2010) | `due_total` |

BR-M13.12-03. Discount allocation [PROPOSED-G4]. The discount D is shared over the item and account lines in proportion to their amounts:
- Each line except the one with the largest amount gets round₂(D × line ÷ subtotal), rounded half-up.
- The largest line gets D minus the others' shares, so the shares always add up to D. On a tie for the largest amount, the later line takes the rest, as in BR-M13.11-03.

Example (what-if, not part of the storyline balances): a sale of three item lines: ৳2,000.00 of paddy (4010), and ৳500.00 and ৳500.00 of other items (4020); discount ৳100.00; ৳2,000.00 received in cash from a customer.

| Line | Amount | D × line ÷ subtotal | `discount_share` | Net |
|---|---|---|---|---|
| 1 (largest) | 2,000.00 | 66.666… | 100.00 − 16.67 − 16.67 = 66.66 | 1,933.34 |
| 2 | 500.00 | 16.666… | 16.67 | 483.33 |
| 3 | 500.00 | 16.666… | 16.67 | 483.33 |
| **Total** | **3,000.00** | | **100.00** | **2,900.00** |

Subtotal ৳3,000.00, total ৳2,900.00, paid ৳2,000.00, due ৳900.00 (customer required). Money and income lines of the entry: Dr 1010 ৳2,000.00, Dr 1100 ৳900.00 / Cr 4010 ৳1,933.34, Cr 4020 ৳966.66; each side ৳2,900.00. The COGS lines follow M12.01 and do not change with the discount.

BR-M13.12-04. Typing the amount instead of the rate (item lines). The user may type the line amount. The app then sends `rate` = round₄(amount ÷ qty) and shows the amount the server will compute with MSG-M13.12-06. Example (what-if): 300 kg for ৳1,000.00 gives the rate 3.3333, and 300 × 3.3333 = ৳999.99; the line shows ৳999.99 and the user may change the rate. The server never takes a typed amount for an item line.

BR-M13.12-05. Set-off and charge (samples; each entry balances).

| Case | Lines | Entry | Debit total | Credit total |
|---|---|---|---|---|
| SL-26-K7Q2-0044 (storyline, M12.01): sale of ৳10,000.00 to বশির, whose দাদন DN-26-K7Q2-0001 has ৳10,000.00 left; all set off | payment 2110 ৳10,000.00 (বশির, `operation_id` DN-26-K7Q2-0001) | Dr 2110 ৳10,000.00 / Cr 4010 ৳10,000.00 (COGS lines apart) | ৳10,000.00 | ৳10,000.00 |
| What-if: a sale of 12 মণ (৳12,000.00) to বশির before SL-26-K7Q2-0044, online, with a set-off of ৳12,000.00 | — | Refused: above the দাদন's balance of ৳10,000.00 (MSG-M13.12-08); a set-off of ৳10,000.00 with ৳2,000.00 in money or due is accepted | — | — |
| SL-26-K7Q2-0043 (storyline, M12.01): van to the buyer's house, ৳150.00 paid in cash by the business | charge 5200 ৳150.00, paid from 1010 | Dr 5200 ৳150.00 / Cr 1010 ৳150.00; the sale's total, paid and due do not change | ৳150.00 | ৳150.00 |

After SL-26-K7Q2-0044 the দাদন's balance is ৳0.00 and DN-26-K7Q2-0001 is `settled` (M13.05). The দাদন rule itself belongs to M13.05 and its use on the sale form to M12.01.

BR-M13.12-06. Number and fiscal year (FY July–June):

| Voucher date | Made | Device | Number |
|---|---|---|---|
| 10/12/2026 | 10/12/2026 on রহিম's phone | K7Q2 | TR-26-K7Q2-0001 |
| 30/06/2027 | 02/07/2027 on the web | SRV0 | Next number of the series TR-26-SRV0 (FY of the date) |
| 01/07/2027 | 02/07/2027 on রহিম's phone | K7Q2 | TR-27-K7Q2-0001 |
| 30/06/2027 | 02/07/2027 on রহিম's phone, sent as TR-27-K7Q2-0002 | K7Q2 | Refused: `number_format` (FY 27 does not match the date) |

BR-M13.12-07. Correction (what-if). Suppose TR-26-K7Q2-0001 had been saved on 10/12/2026 with ৳200.00 instead of ৳2,000.00, with the charge of ৳37.00 from বিকাশ. The same day রহিম uses "ঠিক করুন" on his phone and sends a reverse op and a create op for TR-26-K7Q2-0002 with ৳2,000.00, charge ৳37.00 and `ref_voucher_id` = TR-26-K7Q2-0001.

| Step | Entry (dated 10/12/2026) | Debit total | Credit total |
|---|---|---|---|
| Wrong voucher (posted earlier) | Dr 1010 ৳200.00, Dr 5220 ৳37.00 / Cr 1030 ৳237.00 | ৳237.00 | ৳237.00 |
| Its reversal (original date, after the lock date: BR-POST-04) | Dr 1030 ৳237.00 / Cr 1010 ৳200.00, Cr 5220 ৳37.00 | ৳237.00 | ৳237.00 |
| New voucher TR-26-K7Q2-0002 | Dr 1010 ৳2,000.00, Dr 5220 ৳37.00 / Cr 1030 ৳2,037.00 | ৳2,037.00 | ৳2,037.00 |

From ৳5,000.00 in বিকাশ and ৳14,500.00 in cash, the books end at ৳2,963.00 and ৳16,500.00, as after TR-26-K7Q2-0001 in M13.08.

BR-M13.12-08. Owner approval (what-if) [PROPOSED, OI-115]. Suppose রহিম turned on "বাতিলে মালিকের অনুমোদন" on 10/12/2026. On 11/12/2026 সেলিম records on his phone (M3XR) TR-26-M3XR-0001: ৳1,000.00 from 1010 to 1021, cash put in the bank, no charge. Entry: Dr 1021 ৳1,000.00 / Cr 1010 ৳1,000.00.

On 12/12/2026, offline, he reverses it with the reason "ব্যাংকে জমা হয়নি, টাকা হাতে আছে". At 18:00 the op arrives: status `flagged` with `reversal_pending`, a `pending` request, NTF-24 to রহিম, and TR-26-M3XR-0001 still `posted`.

On 13/12/2026 রহিম approves on the web. The reversal is dated 11/12/2026, the original date, after the lock date 30/11/2026: Dr 1010 ৳1,000.00 / Cr 1021 ৳1,000.00, ৳1,000.00 each side. সেলিম gets NTF-24 with MSG-M13.12-20.

BR-M13.12-09. Meaning of `due_total`. It is money owed only for types with a `due_account` (sale and income → 1100, purchase and expense → 2010, as their features set). In `transfer` and `cash_count` the payment line equals the total, so it is 0.00. Types without payment lines (`opening_balance`, `harvest`, `stock_adjustment`, `input_use`) get `due_total` = `total` from the generated column; there it is never shown, summed or read as a due.

BR-M13.12-10. Going below zero is a warning only [PROPOSED, OI-118]. Example (what-if, not part of the storyline balances): বিকাশ shows ৳2,963.00 after TR-26-K7Q2-0001. A payment of ৳3,500.00 from বিকাশ shows MSG-M13.12-07 with "−৳৫৩৭.০০". If the user saves, the voucher posts and বিকাশ shows −৳537.00 in red (M13.02). Offline estimates can be wrong both ways, so the server never refuses a voucher for a negative payment account.

**5. Ledger and stock effect**

The engine posts nothing by itself: each voucher posts by its type's rule (BR-M13.12-02) and moves stock through `StockService`.

| Event | Debit | Credit | Example (totals) |
|---|---|---|---|
| Discount | — (income and stock post net) | — | BR-M13.12-03: ৳2,900.00 = ৳2,900.00 |
| Set-off line (incoming type: `sale`) | The set-off account with the party | — (replaces money received) | BR-M13.12-05: ৳10,000.00 = ৳10,000.00 (৳16,096.00 with the cost lines, M12.01) |
| Set-off line (outgoing types: `wage_payment`, `supplier_payment`) | — (replaces money paid) | The set-off account with the party | BR-M11.02-04: ৳1,550.00 = ৳1,550.00 |
| Charge line | `account_id` | `paid_from_account_id` | BR-M13.12-05: ৳150.00 = ৳150.00 |
| Reversal | Every line swapped, same dimensions, dated by BR-POST-04 | | BR-M13.12-07: ৳237.00 = ৳237.00 |
| Correction | Reversal of the old voucher + the new voucher's entry | | BR-M13.12-07 |
| Approved request | As a reversal (and the replacement's entry for `correct`) | | BR-M13.12-08: ৳1,000.00 = ৳1,000.00 |

A request that is pending, rejected, withdrawn or cancelled posts nothing.

**6. Status flow**

Vouchers (`vouchers.status`, Part 1) and reversal requests (`voucher_reversal_requests.status`, new):

| From | To | Who | Condition | Side effects |
|---|---|---|---|---|
| (new) | voucher `posted` | The type's create key | Valid; online date after the lock date | Entry, stock movements, `sync_changes` |
| voucher `posted` | `reversed` | The type's reverse key; non-owners only when approval is off | Reason; not linked to an activity; no posted return; stock (online) | Reversal entry and stock reversal; reason, time and user stored |
| voucher `posted` | `posted` + request `pending` | A non-owner with the reverse key, approval on | Same checks | Request row; NTF-24 to the owner |
| request `pending` | `approved` | Owner (`core.ledger.voucher.approve`), online | The checks pass again | Voucher `reversed`; replacement posted for `correct`; NTF-24 |
| request `pending` | `rejected` | Owner | Note given | Replacement dropped; NTF-24 |
| request `pending` | `withdrawn` | The requester | — | The owner's notice is cleared |
| request `pending` | `cancelled` | System | The voucher was reversed by another path | — |

There is no transition back from `reversed`; a reversal is never reversed (BR-POST-05).

**7. Permissions** (create, view and reverse use each type's keys, listed with its feature and in BR-M13.12-01)

| Key | Label (BN / EN) | Owner | Manager | Data entry | Viewer |
|---|---|---|---|---|---|
| `core.ledger.voucher.export` | লেনদেনের তালিকা নামানো / Export the voucher list | ✓ | ✓ | — | ✓ |
| `core.ledger.voucher.approve` | বাতিলের অনুরোধ মঞ্জুর / Approve reversal requests | ✓ (owner only) | — | — | — |

The list has no key of its own: each member sees the types whose view key the member holds. Following FR-M02.03-R09, `core.ledger.voucher.approve` is marked `owner_only` in the manifest (BR-M02.03-01). "ঠিক করুন" needs the type's reverse key and create key.

**8. Messages**

| ID | Key | Bangla | English |
|---|---|---|---|
| MSG-M13.12-01 | `core.ledger.voucher.saved` | {type} {number} সংরক্ষিত: মোট {total}, পরিশোধ {paid}, বাকি {due} | {type} {number} saved: total {total}, paid {paid}, due {due} |
| MSG-M13.12-02 | `core.ledger.voucher.paid_above_total` | টাকার লাইনের যোগফল {paid}, মোট {total}-এর বেশি হতে পারবে না। বাড়তি টাকা আলাদা এন্ট্রিতে লিখুন। | The payment lines add up to {paid}, more than the total {total}. Record the extra money as a separate entry. |
| MSG-M13.12-03 | `core.ledger.voucher.party_needed` | {due} বাকি থাকছে; কার কাছে বাকি, সেই পক্ষ বেছে নিন | {due} remains due; choose the party it is due from or to |
| MSG-M13.12-04 | `core.ledger.voucher.discount_too_big` | ছাড় {discount}, মোট দাম {subtotal}-এর বেশি হতে পারবে না | The discount {discount} cannot be more than the amount {subtotal} |
| MSG-M13.12-05 | `core.ledger.voucher.discount_shared` | ছাড় {discount} প্রতিটি লাইনে দামের অনুপাতে ভাগ হবে | The discount {discount} is shared over the lines in proportion to their amounts |
| MSG-M13.12-06 | `core.ledger.voucher.amount_mode` | দর {rate} ধরে দাম হবে {amount} | At a rate of {rate} the amount is {amount} |
| MSG-M13.12-07 | `core.ledger.voucher.below_zero` | এরপর "{account}"-এ থাকবে {balance}, শূন্যের নিচে। কোনো টাকা আসা লেখা বাকি থাকলে আগে সেটা লিখুন। তবুও সংরক্ষণ করবেন? | After this, "{account}" will hold {balance}, below zero. If money received is still to be entered, enter it first. Save anyway? |
| MSG-M13.12-08 | `core.ledger.voucher.set_off_above_balance` | {party}-এর "{account}"-এ আছে {balance}; এর বেশি কেটে নেওয়া যাবে না | {party} has {balance} on "{account}"; you cannot set off more than that |
| MSG-M13.12-09 | `core.ledger.voucher.set_off_over` | {number}-এ {party}-এর "{account}" থেকে {extra} বেশি কাটা হয়েছে; দেখে নিন | {number} set off {extra} more than {party} had on "{account}"; please check |
| MSG-M13.12-10 | `core.ledger.voucher.typed_route` | এই ধরনের লেনদেন এখান থেকে লেখা যায় না; "{screen}" থেকে লিখুন | This kind of entry cannot be made here; use "{screen}" |
| MSG-M13.12-11 | `core.ledger.voucher.reverse_confirm` | {number} ({type}, {total}) বাতিল করবেন? উল্টো এন্ট্রি দিয়ে এর প্রভাব ফিরিয়ে নেওয়া হবে; আগের এন্ট্রি তালিকায় থেকে যাবে। কারণ লিখুন। | Reverse {number} ({type}, {total})? A reversing entry undoes its effect; the original stays in the list. Give a reason. |
| MSG-M13.12-12 | `core.ledger.voucher.reversed` | {number} বাতিল হয়েছে; উল্টো এন্ট্রির তারিখ {date} | {number} was reversed; the reversing entry is dated {date} |
| MSG-M13.12-13 | `core.ledger.voucher.has_return` | {number}-এর ফেরত {return_number} চালু আছে। আগে ফেরতটি বাতিল করুন। | {number} has a posted return, {return_number}. Reverse the return first. |
| MSG-M13.12-14 | `core.ledger.voucher.linked_activity` | এই হিসাব একটি কাজের ({activity}) সাথে লেখা; বাতিল বা বদল সেই কাজ থেকে করুন | This entry belongs to an activity ({activity}); cancel or change it from that activity |
| MSG-M13.12-15 | `core.ledger.voucher.correct_confirm` | {number} বাতিল হয়ে তার জায়গায় {new_number} লেখা হবে, একসাথে। ঠিক আছে? | {number} will be reversed and replaced by {new_number} in one step. OK? |
| MSG-M13.12-16 | `core.ledger.voucher.corrected` | {number} ঠিক করা হলো; নতুন এন্ট্রি {new_number} | {number} was corrected; the new entry is {new_number} |
| MSG-M13.12-17 | `core.ledger.voucher.not_correctable` | এই ধরনের লেনদেন "ঠিক করুন" দিয়ে বদলানো যায় না; বাতিল করে নতুন করে লিখুন | This kind of entry cannot be corrected; reverse it and enter it again |
| MSG-M13.12-18 | `core.ledger.voucher.approval_requested` | বাতিলের অনুরোধ মালিকের কাছে গেছে; মঞ্জুর না হওয়া পর্যন্ত {number} যেমন আছে তেমন থাকবে | The reversal request went to the owner; {number} stays as it is until approved |
| MSG-M13.12-19 | `core.ledger.voucher.approval_ask` | {user} {number} (৳{total}) বাতিল করতে চান: "{reason}" | {user} wants to reverse {number} (৳{total}): "{reason}" |
| MSG-M13.12-20 | `core.ledger.voucher.approval_approved` | {number} বাতিলের অনুরোধ মালিক মঞ্জুর করেছেন | The owner approved the reversal of {number} |
| MSG-M13.12-21 | `core.ledger.voucher.approval_rejected` | {number} বাতিলের অনুরোধ মালিক নাকচ করেছেন: {note} | The owner rejected the reversal of {number}: {note} |
| MSG-M13.12-22 | `core.ledger.voucher.request_exists` | {number}-এর একটি বাতিলের অনুরোধ আগে থেকেই অপেক্ষায় আছে | A reversal request for {number} is already waiting |
| MSG-M13.12-23 | `core.ledger.voucher.request_withdrawn` | বাতিলের অনুরোধ ফিরিয়ে নেওয়া হলো | The reversal request was withdrawn |
| MSG-M13.12-24 | `core.ledger.voucher.pending_badge` | বাতিলের অনুমোদন বাকি | Reversal awaiting approval |
| MSG-M13.12-25 | `core.ledger.voucher.unsent` | পাঠানো হয়নি; সার্ভারে পৌঁছালে হিসাবে উঠবে | Not sent yet; it is posted when it reaches the server |
| MSG-M13.12-26 | `core.ledger.voucher.list_empty` | এই বাছাইয়ে কোনো লেনদেন নেই | No entries match these filters |
| MSG-M13.12-27 | `core.ledger.voucher.export_too_many` | {count}টি লেনদেন মিলেছে; একবারে সর্বোচ্চ {max}টি নামানো যায়। তারিখের সীমা ছোট করুন। | {count} entries match; at most {max} can be exported at once. Narrow the dates. |
| MSG-M13.12-28 | `core.ledger.voucher.number_taken` | নম্বর {number} আগেই অন্য একটি লেনদেনে আছে | Number {number} is already used by another entry |

Also used: MSG-M13.11-01 (posted late), MSG-M13.11-02 (already reversed), MSG-M13.11-04 (reason), MSG-M41.02-04 (replace a linked voucher), MSG-M25.03-01 and MSG-M25.03-02 (look-alike), MSG-M25.05-04 (older than the phone's history), `core.ledger.period_locked`, `core.common.internet_required` (approval, export).

**9. Edge cases**

| Category | Case | Expected behaviour |
|---|---|---|
| Empty data | A voucher with no lines | `core.validation.required` on `lines` |
| Empty data | Every item line of a purchase computes to ৳0.00 (seed received free) | Saved with its stock movements and no entry (FR-M13.11-05); the list shows ৳০.০০ |
| Empty data | Filters match nothing | MSG-M13.12-26; with no vouchers at all, the empty state of PG-A47 (Part 1 §4.4) |
| Duplicates | The same create replayed by sync, or a double tap on the web | FR-ID-03 / FR-ID-04 replay; one voucher |
| Duplicates | A number already used by another ID | `VALIDATION_FAILED` (rule `number_taken`), MSG-M13.12-28; the app renumbers with its next sequence only after the user confirms, as for `ID_CONFLICT` |
| Duplicates | A second reversal request for the same voucher | MSG-M13.12-22; one pending request (UNIQUE) |
| Duplicates | Two look-alike transfers (no party) made offline by two members | Flagged `possible_duplicate`; for types without a party the look-alike rule compares the payment accounts instead of the party (BR-M25.03-04, as changed in this part) |
| Deleting a referenced record | A party, account, item or store used on posted vouchers | Only archive; FK `RESTRICT`; the voucher keeps them |
| Deleting a referenced record | Reverse a purchase that has a posted return | `INVALID_TRANSITION`, MSG-M13.12-13 |
| Cancellation | The user closes "ঠিক করুন" before saving | Nothing changes |
| Cancellation | The requester withdraws a pending request | `withdrawn`; nothing posted; MSG-M13.12-23 |
| Concurrency | Two members reverse the same voucher at the same moment | One reversal; the other gets `INVALID_TRANSITION`, MSG-M13.11-02 |
| Concurrency | The owner approves while the requester withdraws | The request row lock lets the first win; the other gets `INVALID_TRANSITION` |
| Concurrency | Two web corrections of the same voucher | The first commits; the second fails at the reversal step, so its new voucher is not saved either |
| 7 days offline | 120 vouchers of six types and two corrections made over 7 days | Ops in order, each in its own transaction; for a correction whose create op is then rejected, the old voucher is reversed and the new one waits in Not sent (PG-A66) to be fixed |
| 7 days offline | Approval on; a manager's reversal and correction arrive after 7 days | Both `flagged` `reversal_pending`; NTF-24 to the owner; nothing posted until approval |
| Module disabled | `core.sales` is off | Sale chips are hidden from create; posted sales stay in the list and detail; reverse returns `MODULE_DISABLED` |
| Permission removed | A manager loses `core.sales.sale.reverse` with a reverse op still unsent | The op is rejected with `FORBIDDEN` and shown in Not sent; a request already pending stays for the owner, who decides it with the owner's own keys |
| Closed period | A voucher dated 28/11/2026 is reversed on 09/12/2026 (lock date 30/11/2026) | Reversal dated 01/12/2026 (BR-POST-04); the voucher keeps 28/11/2026 |
| Closed period | An online correction of a voucher dated 25/11/2026 keeps the date 25/11/2026 | `PERIOD_LOCKED` for the new voucher; nothing is saved; the user dates it 01/12/2026 or later, or the owner moves the lock date (BR-M13.01-08) |
| Closed period | The lock date moves past a pending online correction's date before approval | The approval fails with `PERIOD_LOCKED` and the request stays `pending`; the owner rejects it and the entry is made again |
| Mixed digits | Search "০০৪২"; discount "১০০" | Finds SL-26-K7Q2-0042; 100.00 (BR-TXT-03) |
| Very large values | A voucher whose entry would need more than 500 lines | Refused with `core.validation.max` (`ledger.max_lines_per_entry`); split into two vouchers |
| Very large values | An export of 25,000 vouchers | MSG-M13.12-27 (`voucher.list_export_max_rows` 10,000) |

**10. API**

```
POST /businesses/{b}/vouchers                                              create key of the type
→ { "id": "0193f5…v51", "number": "TR-26-K7Q2-0001", "voucher_type": "transfer", "voucher_date": "2026-12-10",
    "lines": [ { "line_kind": "account", "account_id": "…a1010", "amount": "2000.00" },
               { "line_kind": "payment", "account_id": "…a1030", "amount": "2000.00" },
               { "line_kind": "charge", "account_id": "…a5220", "amount": "37.00", "paid_from_account_id": "…a1030" } ] }
← 201 { "id": "0193f5…v51", "number": "TR-26-K7Q2-0001", "status": "posted", "subtotal": "2000.00", "discount_total": "0.00",
        "total": "2000.00", "paid_total": "2000.00", "due_total": "0.00", "charges_total": "37.00",
        "flags": [], "posted_late": false, "entry_id": "…e51" }
← 422 VALIDATION_FAILED with "fields": { "total": [ { "rule": "server_computed" } ] }
← 422 VALIDATION_FAILED (rules `typed_route`, `party_required`, `paid_above_total`, `discount_not_allowed`,
      `discount_above_subtotal`, `line_kind_not_allowed`, `account_not_allowed`, `set_off_above_balance`,
      `number_format`, `number_taken`)

GET /businesses/{b}/vouchers?filter[voucher_type]=transfer&filter[date_from]=2026-12-01&filter[date_to]=2026-12-31&limit=50
← 200 { "items": [ { "id": "0193f5…v51", "number": "TR-26-K7Q2-0001", "voucher_type": "transfer", "voucher_date": "2026-12-10",
                     "party": null, "total": "2000.00", "paid_total": "2000.00", "due_total": "0.00", "charges_total": "37.00",
                     "status": "posted", "flags": [], "posted_late": false, "reversal_request": null } ],
        "totals": { "count": 1, "total": "2000.00", "paid_total": "2000.00", "due_total": "0.00", "charges_total": "37.00" },
        "next_cursor": null }

GET /businesses/{b}/vouchers/{id}
← 200 { "id": "0193f5…v51", …header…, "lines": [ … ],
        "ledger": { "entry_id": "…e51", "entry_date": "2026-12-10", "debit_total": "2037.00", "credit_total": "2037.00",
                    "lines": [ { "account_code": "1010", "debit": "2000.00", "credit": "0.00" }, … ] },
        "stock_movements": [],
        "links": { "activity_id": null, "ref_voucher_id": null, "replaced_by": null, "returns": [], "reversal_request": null },
        "attachments": [], "created_by": "…u01", "device_code": "K7Q2", "origin": "app" }
        ("ledger" only with core.ledger.ledger.view; "stock_movements" only with core.inventory.stock.view)

POST /businesses/{b}/vouchers/{id}/reverse                                 reverse key of the type
→ { "reason": "ব্যাংকে জমা হয়নি, টাকা হাতে আছে" }
← 200 { "id": "…", "status": "reversed", "reversal_entry_id": "…", "reversal_date": "2026-12-11" }
← 202 { "id": "…", "status": "posted", "reversal_request": { "id": "…q01", "kind": "reverse", "status": "pending" } }
Errors: INVALID_TRANSITION (already reversed, linked to an activity, has a return, a request is pending),
        INSUFFICIENT_STOCK, VALIDATION_FAILED (reason), FORBIDDEN, MODULE_DISABLED

POST /businesses/{b}/vouchers/{id}/correct                                 reverse key and create key of the type
Header Idempotency-Key (web)
→ { "reason": "অঙ্ক ভুল লেখা হয়েছিল", "voucher": { "id": "0193f5…v52", …generic create body… } }
← 201 { "reversed": { "id": "0193f5…v51", "reversal_entry_id": "…", "reversal_date": "2026-12-10" },
        "voucher": { "id": "0193f5…v52", "number": "TR-26-SRV0-0001", "ref_voucher_id": "0193f5…v51", … } }
← 202 (approval needed) { "reversal_request": { "id": "…q02", "kind": "correct", "status": "pending" } }
Errors: as reverse and create; VALIDATION_FAILED (rule `not_correctable`) with MSG-M13.12-17

GET  /businesses/{b}/reversal-requests?filter[status]=pending              owner: all; others: their own
POST /businesses/{b}/reversal-requests/{id}/approve                        core.ledger.voucher.approve (online)
→ { "note": "ঠিক আছে" }
← 200 { "id": "…q01", "status": "approved", "voucher": { "id": "…", "status": "reversed", "reversal_date": "2026-12-11" } }
POST /businesses/{b}/reversal-requests/{id}/reject                         core.ledger.voucher.approve
→ { "note": "জমার রসিদ আছে, বাতিল করবেন না" }
POST /businesses/{b}/reversal-requests/{id}/withdraw                       the requester
Errors: INVALID_TRANSITION (not pending), PERIOD_LOCKED, INSUFFICIENT_STOCK, FORBIDDEN

GET /businesses/{b}/vouchers/export?format=xlsx&filter[…]                  core.ledger.voucher.export (online)
← 200 file; 422 VALIDATION_FAILED (rule `too_many_rows`) with MSG-M13.12-27
```

Sync (§3.0.6, M25.05):
- Entity `voucher`, every type: `reverse` may return `flagged` with `reversal_pending` and `record.reversal_request_id`.
- "ঠিক করুন" is a reverse op and a dependent create op carrying `ref_voucher_id`.
- New pull-only entity `voucher_reversal_request`: the owner gets all requests; other members get their own.

The rows are listed at the end of this part.

**11. Audit events:**
- Each type's own feature names its create and reverse events, for example `core.ledger.transfer.created` (M13.08). A type whose feature names none uses `<module>.<type>.created` and `<module>.<type>.reversed`. These events record the `ledger_entry_id` (M13.11 item 11).
- The engine adds:
  - `core.ledger.voucher.corrected` (old and new IDs, reason);
  - `core.ledger.voucher.reversal_requested` (voucher, kind, reason, channel);
  - `core.ledger.voucher.reversal_approved` and `core.ledger.voucher.reversal_rejected` (note);
  - `core.ledger.voucher.reversal_withdrawn` and `core.ledger.voucher.reversal_cancelled`;
  - `core.ledger.voucher.exported` (filters, row count).

**12. AI:** Hook only. AI entry (M36.02, MS4) may prefill a type's form as a draft with `origin = 'ai'` and `ai_request_id`. The user confirms, and the same validation, numbering and posting apply. M13.12 gives only the origin hook (FR-M13.12-26) and `preview()` (FR-M13.12-27); the AI behaviour is specified in M36.02.

**13. Acceptance criteria**

AC-M13.12-01. Given a sale of three item lines (৳2,000.00 on 4010, and ৳500.00 and ৳500.00 on 4020) with a discount of ৳100.00, ৳2,000.00 in cash and a customer, when it is saved, then:
- the shares are ৳66.66, ৳16.67 and ৳16.67;
- subtotal is ৳3,000.00, total ৳2,900.00, paid ৳2,000.00 and due ৳900.00;
- the money and income lines are Dr 1010 ৳2,000.00, Dr 1100 ৳900.00 / Cr 4010 ৳1,933.34, Cr 4020 ৳966.66, ৳2,900.00 on each side.

AC-M13.12-02 (negative). Given a create body that sends `"total": "2900.00"`, or an `amount` on an item line, when it is posted, then `VALIDATION_FAILED` with rule `server_computed` is returned and nothing is saved. And given `voucher_type` `harvest`, when it is posted to `POST /businesses/{b}/vouchers`, then `VALIDATION_FAILED` with rule `typed_route` and MSG-M13.12-10 is returned.

AC-M13.12-03 (negative). Given WB-26-K7Q2-0012 is linked to the attendance of 15/12/2026, when the owner calls `POST /businesses/{b}/vouchers/{id}/reverse` for it on 16/12/2026, then `INVALID_TRANSITION` with MSG-M13.12-14 is returned and the voucher stays `posted`.

AC-M13.12-04. Given the what-if of BR-M13.12-07, when রহিম corrects TR-26-K7Q2-0001 to ৳2,000.00 on 10/12/2026, then:
- the old voucher is `reversed` with a reversal entry dated 10/12/2026 (৳237.00 on each side);
- TR-26-K7Q2-0002 is posted with `ref_voucher_id` = TR-26-K7Q2-0001 (৳2,037.00 on each side);
- বিকাশ shows ৳2,963.00 and cash ৳16,500.00 (from ৳14,500.00).

AC-M13.12-05 (offline). Given owner approval is on, when সেলিম's offline reversal of TR-26-M3XR-0001 arrives on 12/12/2026, then:
- the op status is `flagged` with `reversal_pending`;
- a `pending` request exists, the voucher is still `posted`, and রহিম receives NTF-24;
- when রহিম approves on 13/12/2026, the reversal entry is dated 11/12/2026 with Dr 1010 ৳1,000.00 / Cr 1021 ৳1,000.00.

AC-M13.12-06 (concurrency). Given a pending request, when the owner approves and the requester withdraws at the same moment, then exactly one of them succeeds, and the other gets `INVALID_TRANSITION`. Either the voucher is `reversed` and the request `approved`, or the voucher is `posted` and the request `withdrawn`, never both.

AC-M13.12-07 (negative). Given a transfer dated 30/06/2027, when রহিম's phone sends it on 02/07/2027 numbered TR-27-K7Q2-0002, then `VALIDATION_FAILED` with rule `number_format` is returned. When it is sent with the next number of the series TR-26-K7Q2, it is accepted.

AC-M13.12-08 (negative). Given DN-26-K7Q2-0001 of বশির has ৳10,000.00 left, when a sale of ৳12,000.00 to বশির with a set-off line of ৳12,000.00 is saved online, then `VALIDATION_FAILED` with rule `set_off_above_balance` and MSG-M13.12-08 is returned and nothing is saved. When the same sale arrives through sync, then it is posted, flagged `set_off_over`, and DN-26-K7Q2-0001 shows a debit balance of ৳2,000.00 on 2110.

AC-M13.12-09. Given a Data entry member who holds the view keys of sales, purchases and expenses but not `core.ledger.transfer.view`, when the member opens PG-A47 for December 2026, then TR-26-K7Q2-0001 is not listed and no "টাকা স্থানান্তর" chip is shown.

---

## 3.31 M25 · Offline Sync (`core.sync`) — MS3 part

| Item | Value |
|---|---|
| Release and milestone | R1 · MS3 (M25.04). M25.01 and M25.07 are MS1 (Part 2b); M25.02, M25.03, M25.05 and M25.06 are MS2 (Part 3a). |
| Actors | Every app and web user who changes records; Owner (sees which staff phones have changes waiting to be matched); System (the merge inside each feature's application service) |
| Depends on | M25.01 (outbox, op states, ID remap), M25.02 (queue, PG-A66), M25.03 (idempotency by `op_id`), M25.05 (contract; pulled copy kept aside, FR-M25.05-10), M02.05 (audit log: who changed a field and when), M31.01 and M31.06 (manifests, entity type rules), M22.02 (NTF-16) |
| Tables | Server: `sync_op_results` (additions), `user_devices` (addition); the sync entity declarations of the module manifests (new keys, FR-M25.05-01). Phone: outbox (new state `conflict`) and the local table `sync_conflicts` |
| Connectivity | Clashes are found by the server, for online saves and for sync ops alike; they are settled on the phone or web page where the change was made |
| Switch off | Never (always on, §2.2) |

**Settings used by M25.04** (all [PROPOSED])

| Key | Value | Where | Note |
|---|---|---|---|
| `sync.auto_merge` | true | `platform_settings` | false makes every version difference a conflict, as in MS2 (OI-101) |
| `sync.conflict_remind_hours` | 72 | `platform_settings`, sent in pull `config` | NTF-16 to the maker when a conflict waits this long, then again every 72 hours |

Module rules that apply here (MOD M25 and the Plan v4 offline rule): posted money and stock entries are only added, never changed, so they never clash; the same entry synced twice stays one record (M25.03); nothing a user entered is thrown away without that user's choice; the order in which the server processes changes, never a phone's clock, decides what came first (BR-M25.01-01).

### M25.04 · Conflict rule

**M25.04 · Conflict rule · MS3 · Core · M25 (`core.sync`) · depends on M25.01, M25.02, M25.03, M25.05, M02.05, M31.01, M31.06, M22.02 · tables `sync_op_results` (additions), `user_devices` (addition), phone outbox and `sync_conflicts`; manifest keys `conflict_class`, `merge_groups`, `merge_sets` · every synced entity**

**1. Description and user story**

Two people often change the same thing: the owner on the web, the manager on a phone that was offline at the char for three days. This feature says, for every kind of record, what happens when two changes meet. Posted entries (vouchers, stock movements, ledger entries) never clash, because they are only added or reversed; their real-life clashes (stock already gone, a period closed, a voucher already reversed) are accepted and flagged, as Parts 2b, 3a and 3b already say. Records that are edited (parties, items, plots, crop cycles, activities, stores, lots and others) carry a `version`; from MS3, when two people changed different fields of the same record, the server keeps both changes, and only when they changed the same field to different values does it ask the person whose change came second. Records deleted or closed meanwhile, and a correction someone else already made, each get a clear choice instead of an error; two new records with the same name are both kept and flagged, as before.

As a manager working offline, I want my change to a worker's mobile number to go through even though the owner changed the worker's daily wage meanwhile, so that I do not have to type it again. Example (sample): on 16/12/2026 রহিম raises জলিল's daily wage from ৳600.00 to ৳650.00 on the web; সেলিম's phone, offline since the day before, had changed জলিল's number. When the phone syncs at 17:00, জলিল has both the new wage and the new number.

As an owner, I want to be asked when my manager and I changed the same thing to different values, so that the app never quietly throws one of them away.

As a farmer, if I cancel an entry that my manager has already cancelled, I want the app simply to tell me so, not to show an error.

**2. Input fields**

Additions to update requests (sync op and online `PATCH`, §3.0.6 and FR-ID-05):

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `base_version` | — | integer | Y for `update` | The version the user started from (FR-ID-05); online `PATCH` sends it as `version` | — | — | Outbox; request | Y |
| `base_values` | — | object | Y for `update` from MS3 builds | One key for each field in the payload, holding the value the user saw before the change; keys are field keys of the entity (JSONB keys as in `field_definitions`) | — | — | Outbox; `sync_op_results.conflict` when a conflict is returned | Y |
| `resolves_op_id` | — | uuid | N | The op whose conflict this update settles | — | — | Outbox; audit event | Y |

Choices on the compare screen (PG-A66 → "মেলাতে হবে"; the web edit form shows the same panel):

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `choice.<field>` | আমারটা রাখুন / এখনকারটা রাখুন · Keep mine / Keep current | select per conflicting field | Y | `mine` or `theirs`; MSG-M25.04-11 and -12 set all fields at once | None chosen | — | Phone `sync_conflicts.choices` | Y |
| `outcome` | — | select | Y for deleted, closed and already-corrected cases | `recreate` or `discard` (MSG-M25.04-18, -19); `keep` or `discard` (MSG-M25.04-10, -19) | — | — | Phone `sync_conflicts.choices` | Y |

**3. Workflow and functional requirements**

On the server, for every update (online or through sync):

1. Lock the record (`FOR UPDATE`) and compare `base_version` with the current `version`.
2. Equal: apply as before.
3. Different, and the entity's class is `merge_fields`: compare each changed field, or each merge group, by BR-M25.04-02. If every field is clean, apply the clean values as one new version, validate the result as a normal save, and answer `applied` with `merged_fields` (the fields the other side had changed and that were kept) and the record. If any field conflicts, or the merged record breaks a rule (reason `merged_invalid`), apply nothing and answer `VERSION_CONFLICT` with the current record, the conflicting fields (base, mine, theirs, who changed it and when, from the audit log) and the clean fields.
4. Different, and the class is `no_merge`: answer `VERSION_CONFLICT` as in MS1 and MS2.

Other meetings (BR-M25.04-01): a reverse of a voucher already reversed returns `INVALID_TRANSITION` with who reversed it; a transition to the status the record already has returns `applied` with `noop`; an update, archive or transition of a record deleted meanwhile returns `NOT_FOUND`; an update of a record now in a final status returns `INVALID_TRANSITION`. A create through sync with a name already used keeps the rule of its own feature (accepted and flagged, FR-M25.04-11).

On the phone:

1. Results move ops as in section 6. A merge or a no-op closes the op with an information line (MSG-M25.04-05, -06 or -13); nothing else is asked.
2. Ops that need a choice go to "মেলাতে হবে" on PG-A66, counted apart from "পাঠানো যায়নি" in the header badge (MSG-M25.04-01). Ops that depend on them wait (MSG-M25.04-15).
3. The compare screen shows the record, when the user made the change, and for each conflicting field "আপনি দিয়েছিলেন … · এখন আছে … (who, when)" (MSG-M25.04-02) with "আমারটা রাখুন" and "এখনকারটা রাখুন"; fields that merge cleanly are listed as going through.
4. Keeping any of the user's own values sends a new update op (`base_version` = the current version, `base_values` = the current values, `resolves_op_id`); the conflicted op closes as `resolved`. Keeping only the current values closes the op as `resolved`, replaces the local record with the server copy and sends nothing.

On the web: an online save that merges cleanly shows MSG-M25.04-05; a conflict shows the compare panel in place of the form, with the same choices.

FR-M25.04-01. The sync entity declaration of each module manifest (FR-M25.05-01) shall add each pushable entity's conflict class (`conflict_class`: `posted`, `merge_fields` or `no_merge`; BR-M25.04-01) and its `merge_groups` and `merge_sets` (BR-M25.04-03), so that sync code does not list entities or fields itself. Records updated only online (business profile and settings, module settings, admin records) are `no_merge` unless their feature says otherwise; pull-only entities need no class. `transition` and `archive` actions of any class follow FR-M25.04-10.

FR-M25.04-02. An update, through sync or online, shall carry `base_version` and, from MS3 builds, `base_values` for every field it changes; the client shall send only the fields the user changed. `base_values` and `resolves_op_id` sit beside `payload` in the op and, like `device_time`, are not part of the payload hash (BR-M25.03-03).

FR-M25.04-03. When `base_version` differs from the current version and the entity's class is `merge_fields`, the server shall compare each changed field or merge group as in BR-M25.04-02 and, if none conflicts, apply the changed fields as one new version and answer `applied` with `merged_fields` and the record; the merged record shall pass every validation of a normal save, or the op is treated as a conflict (BR-M25.04-11).

FR-M25.04-04. If any field conflicts, the merged record breaks a rule, or the class is `no_merge`, the server shall change nothing and answer `VERSION_CONFLICT` with `error.current` (the record), `error.conflicts` (per field: `field`, `base`, `mine`, `theirs`, `changed_by`, `changed_at` from the latest M02.05 audit event that changed it), `error.clean_fields`, and `error.reason` `merged_invalid` with the broken rule when the fields were clean but the result was not valid (the fields of that rule are then listed as conflicts).

FR-M25.04-05. An update without `base_values` (a build before MS3) shall be compared as if its base were unknown: a sent field whose value equals the current value is clean, every other sent field conflicts (BR-M25.04-10).

FR-M25.04-06. The phone shall put into the local state `conflict`, not `rejected`, an op answered with: `VERSION_CONFLICT`; `NOT_FOUND` for an update, archive or transition of a record it knew; `INVALID_TRANSITION` for an update of a record now in a final status; and `DEPENDENCY_REJECTED` for the new voucher of a correction whose reversal was superseded (BR-M25.04-07).

FR-M25.04-07. The choices shall be: per field `mine` or `theirs`; for a deleted or closed record `recreate` (a new record with a new ID and the user's values) or `discard`; for an already corrected voucher `keep` (the new voucher is sent again as a new op without the dependency, keeps its number and is flagged `ref_reversed`) or `discard`. A choice that keeps any of the user's values sends a new op with `resolves_op_id`; the conflicted op closes as `resolved`.

FR-M25.04-08. Posted vouchers, stock movements and ledger entries shall never be merged or overwritten (FR-ID-06). A `reverse` of a voucher already reversed shall be answered `INVALID_TRANSITION` with `error.current.reversed_by`, `reversed_at` and `reversal_entry_id`; the phone shall close that op as superseded with MSG-M25.04-06 and ask nothing.

FR-M25.04-09. A create arriving through sync whose `ref_voucher_id` points to a voucher reversed meanwhile, and that does not depend on its own reversal, shall be applied and flagged `ref_reversed` for review; the owning feature (for example M12.03) may add its own rule.

FR-M25.04-10. A `transition` shall be checked against the current status only (FR-M25.05-11): already at the target → `applied` with `noop: true` and nothing written (MSG-M25.04-13); not allowed → `INVALID_TRANSITION`, shown on PG-A66 with the current status.

FR-M25.04-11. Two creates of different records with the same name never make a conflict: a create through sync whose name is already used shall keep the rule of its own feature, that is accepted and flagged `duplicate_name` for items (BR-M04.02-04), assets and stores (M33.01, Part 3a data dictionary row 16; stores as in "Corrections"), and flagged `possible_duplicate` for parties (FR-M07.01-04). Ops that depend on it are applied to the record it made. Combining the two records is left to the merge tools of OI-48 and OI-84.

FR-M25.04-12. The phone shall fold consecutive unsent updates of one record into one op while that op is still `pending`, keeping the first `base_version` and `base_values` and the latest values; an update of a record whose create is still `pending` shall be folded into the create [PROPOSED].

FR-M25.04-13. When a pulled copy is newer than the `base_version` of an unsent op on the same record (FR-M25.05-10), the phone shall mark the record with MSG-M25.04-20; the server still decides when the op is sent.

FR-M25.04-14. No rule shall use a device time to decide which change wins; the server's processing order decides (BR-M25.01-01).

FR-M25.04-15. A conflict shall never be settled by dropping a user's change without that user's choice. When a conflict has waited `sync.conflict_remind_hours`, the maker shall get NTF-16 (MSG-M25.04-16), and again every 72 hours while it waits.

FR-M25.04-16. Each push batch shall report the phone's count of open conflicts; the server shall store it in `user_devices.open_conflicts`, and the staff list (PG-A62) shall show MSG-M25.04-17 for members with open conflicts on any phone.

FR-M25.04-17. Read models (`stock_balance`, `item_cost`, `party_balance`, `stock_movement`, `ledger_entry`) shall never be pushed; a pulled copy always replaces the local one, and local estimates are recomputed from it plus unsent ops.

FR-M25.04-18. A merge set (R1: a party's `roles`) shall merge by element key: elements added or removed on either side are all applied; an element changed on both sides is compared field by field like a record.

FR-M25.04-19. The server shall write `sync_op_results.merged_fields` for a merged op and `sync_op_results.conflict` for a conflicted one, and the audit events of section 11.

**4. Business rules**

BR-M25.04-01. Conflict classes [PROPOSED]:

| Class | Entities (R1) | How a change travels | When two changes meet |
|---|---|---|---|
| Posted entries (`posted`) | `voucher` (every type), `stock_movement`, `ledger_entry` | Create once; reverse; "ঠিক করুন" = reverse + new | Never merged. Same op twice → replayed (FR-ID-03). Reverse of a reversed voucher → superseded (FR-M25.04-08). New voucher of a superseded correction → user keeps or discards. Real-life clashes are accepted and flagged: `shortage` (M09.02), `posted_late` (BR-POST-08), `closed_operation` (FR-M41.01-06), `lot_repicked` (M09.03), `ref_reversed` (FR-M25.04-09), `account_archived` (BR-M13.11-11) |
| Edited records, merge by field (`merge_fields`) | `party`, `item`, `unit_conversion`, `stock_location`, `lot`, `asset`, `operation`, `activity`, `schedule`, `document`, `attachment` (caption), `crop_task_template` | Update with `base_version` and `base_values`; archive; delete where the entity allows | Field merge (BR-M25.04-02); the same field changed to different values → the second maker chooses |
| Edited records, no merge (`no_merge`) | `business` (profile, settings, lock date), module settings (`config_version`), admin records | Online update with `version` | `VERSION_CONFLICT` whenever the versions differ, as in MS1 and MS2: these settings change rarely and act together |
| Status changes (any class) | `transition` of `operation`, `activity` (cancel), `schedule` and `schedule_occurrence`; `archive` | Transition with `to` | Checked against the current status only: already there → no-op; not allowed → `INVALID_TRANSITION` |
| Read models | `stock_balance`, `item_cost`, `party_balance`, `stock_movement`, `ledger_entry` (as read data) | Pull only | The server copy replaces the local one |
| Configuration | `business_config`, `field_definition`, `entity_type`, `member`, `account` | Pull only | The server copy wins; ops made under older definitions follow BR-M31.06-03 |

An entity that a later feature makes pushable (for example payment accounts, M13.02) states its class in its own manifest.

BR-M25.04-02. Field comparison [PROPOSED, OI-101]. For each changed field, "theirs" is its current value on the server, "base" the value the user saw, "mine" the value the user sent:

| theirs compared with base | theirs compared with mine | Result |
|---|---|---|
| Same | — | Clean: mine is applied |
| Different | Same | Both made the same change: nothing to apply |
| Different | Different | Conflict |

Values are compared after the input normalization of §3.0.9 (digits, spaces) and at their stored scale ("600" = "600.00"); mobile numbers by their hash; a JSONB field per key of `field_definitions`. A merge group is clean only if every field in it is clean.

BR-M25.04-03. Merge groups and sets (declared in the module manifests) [PROPOSED]:

| Entity | Group or set | Fields | Why |
|---|---|---|---|
| `asset` (type `land`) | group `area` | `area_value`, `area_unit_id`, `area_dec`, `area_factor` | One measurement; half of it from each side is wrong (M05.02) |
| `asset` (type `land`) | group `lease_terms` | The `lease_terms` block of the plot op (Part 3b) | Terms and their schedule change together (M05.03) |
| Any record with a place | group `location` | `location_id`, `address_line`, GPS point | One address |
| `activity` (`labour_attendance`) | group `wage` | `party_id`, `qty`, `headcount`, `day_portion`, `pay_basis`, rate | They make one linked wage bill (M07.02) |
| `activity` (`machine_use`) | group `charge` | The `charge` block (Part 3b) | They make one linked voucher (M07.04) |
| `operation` | group `plan_dates` | `planned_start_on`, `planned_end_on` | Checked together (end ≥ start) |
| `party` | set `roles` | Element key `role_key`; element fields `default_rate`, `archived_at` | Several roles per person (M10.04) |

BR-M25.04-04. Merge example (what-if sample, not part of the storyline: জলিল's wage stays ৳600.00 there). জলিল (`…p11`) is at version 4: daily wage ৳600.00, number ending 0789. At 10:00 on 16/12/2026 রহিম changes the wage to ৳650.00 on the web (version 5). সেলিম's phone (M3XR), offline since 15/12/2026, had changed জলিল's mobile number at 09:30 (base_version 4, base value the old number). The op arrives at 17:00: versions differ; the only changed field, `mobile`, still has its base value on the server, so it is clean. The server saves version 6 with wage ৳650.00 and the new number, answers `applied` with `merged_fields: ["roles.worker.default_rate"]`, and সেলিম sees MSG-M25.04-05 "রহিম-এর করা বদলও রাখা হয়েছে: দৈনিক মজুরি". From MS3 this replaces the MS2 outcome of the same case in M07.01 (see "Corrections").

BR-M25.04-05. Conflict example (what-if sample). As BR-M25.04-04, but সেলিম had changed the wage to ৳700.00 (base ৳600.00). theirs ৳650.00 differs from base and from mine, so nothing is saved and the answer is `VERSION_CONFLICT` with the conflict {field `roles.worker.default_rate`, base 600.00, mine 700.00, theirs 650.00, রহিম, 16/12/2026 10:00}. সেলিম's phone shows "আপনি দিয়েছিলেন: ৳৭০০.০০ · এখন আছে: ৳৬৫০.০০ (রহিম, ১৬/১২ ১০:০০)". "এখনকারটা রাখুন" closes the op as `resolved` and sends nothing; "আমারটা রাখুন" sends a new op with `base_version` 5, `base_values` {default_rate 650.00}, the value ৳700.00 and `resolves_op_id`, which the server saves as version 6.

BR-M25.04-06. Superseded reversal (sample, what-if with Part 3a's damage voucher SA-26-K7Q2-0001 of 05/12/2026). At 11:00 on 16/12/2026 রহিম reverses it on the web; সেলিম's phone, offline, had reversed it at 10:40. সেলিম's op reaches the server at 17:00, after রহিম's: `INVALID_TRANSITION` with `reversed_by` রহিম. The phone closes the op with MSG-M25.04-06; the earlier phone time does not matter (FR-M25.04-14). One reversal entry exists, dated 05/12/2026 because that date is after the lock date 30/11/2026 (BR-POST-04).

BR-M25.04-07. Correction made twice (sample, what-if): both রহিম on the web and সেলিম offline use "ঠিক করুন" on SA-26-K7Q2-0001 to make it 1 মণ. রহিম's reversal and new SA-26-SRV0-0001 arrive first. সেলিম's reversal is superseded; the new SA-26-M3XR-0001 from সেলিম's phone, which depends on it, is answered `DEPENDENCY_REJECTED` and goes to "মেলাতে হবে" with MSG-M25.04-07. সেলিম chooses `discard`, because রহিম already entered the same correction; the number SA-26-M3XR-0001 becomes a gap (FR-M25.01-05). Had সেলিম chosen `keep`, it would be sent as a normal new voucher flagged `ref_reversed`.

BR-M25.04-08. Deleted meanwhile (sample, what-if): a plot "পরীক্ষার জমি" added by mistake on the web on 14/12/2026 is deleted on 15/12/2026 (no references, M33.01). সেলিম's phone had pulled it and, offline, changed its area on 15/12/2026. At sync the update gets `NOT_FOUND`; the phone shows MSG-M25.04-08. `recreate` sends a create with a new ID, a new plot code and সেলিম's values; `discard` removes the local copy.

BR-M25.04-09. Same name, two records (sample, what-if): on 16/12/2026 রহিম's phone and সেলিম's phone, both offline, each add a store "ধানের গোলা", and সেলিম moves 10 মণ (400.000 kg) ব্রি ধান ২৮ from "বাড়ি" into the new store. রহিম's store arrives first and is created. সেলিম's store is also created, its result `flagged` with `duplicate_name`, and the transfer, which depends on it, is applied into সেলিম's own store; nothing goes to "মেলাতে হবে". Both appear under "Sent with warning" on PG-A66; the owner may move the 400.000 kg to রহিম's store with a transfer and archive the empty one.

BR-M25.04-10. Build before MS3 (what-if sample): an older phone sends জলিল's update with `base_version` 4 and every form field (name, number, village, roles) but no `base_values`, while the server is at version 5 (wage ৳650.00). Name and village equal the current values (clean); the number and the wage ৳600.00 differ, so both conflict and the op gets `VERSION_CONFLICT`. The old build shows it in Not sent, as in MS2.

BR-M25.04-11. Merge that breaks a rule (sample, what-if): ডিএপি has `track_lots` on and only "লট ছাড়া" stock (BR-M09.03-09), version 2. On 11/12/2026 রহিম switches "লট ধরে হিসাব" off on the web (allowed: no lot holds stock), making version 3. সেলিম, offline since the day before, had ticked "মেয়াদ রাখুন" on ডিএপি (base_version 2). Each change alone is valid and they touch different fields, but together they give `track_expiry` on with `track_lots` off, which M09.03 forbids. Nothing is saved; the answer is `VERSION_CONFLICT` with reason `merged_invalid`, both fields listed as conflicts, and সেলিম sees MSG-M25.04-14 with the rule. Fields that are always checked together can instead be declared as one group (for example `plan_dates`), so that the clash shows as one conflict.

BR-M25.04-12. Status already reached (sample, what-if): on 12/12/2026 রহিম's phone and সেলিম's phone, both offline, tap "শুরু" on CC-26-K7Q2-0011 (মসুর ডাল, `planned`). The first transition to be processed sets it `active`; the second gets `applied` with `noop: true`, changes nothing (not even `started_on`), and সেলিম sees MSG-M25.04-13.

**5. Ledger and stock effect:** None. Posted entries are never merged, so a clash never changes an amount. In BR-M25.04-06 exactly one reversal entry exists: Dr 1210 ফসল মজুদ ৳2,400.00 / Cr 5230 নষ্ট ও ক্ষতি ৳2,400.00, debit total ৳2,400.00, credit total ৳2,400.00, with the movement +80.000 kg at 30.0000 (BR-M13.07-10); the superseded op writes nothing.

**6. Status flow** (local outbox op; additions to Part 2b M25.01 section 6)

| From | To | Who | Condition | Side effects |
|---|---|---|---|---|
| `sending` | `done` | Server result `applied` with `merged_fields` | Clean merge | Local record replaced by the merged copy; MSG-M25.04-05 |
| `sending` | `done` (superseded) | Server result | `INVALID_TRANSITION` on a reverse of a reversed voucher, or `applied` with `noop` | MSG-M25.04-06 or -13; nothing asked |
| `sending` | `conflict` | Server result | The results of FR-M25.04-06 | Listed under "মেলাতে হবে"; dependent ops wait; `open_conflicts` + 1 |
| `conflict` | `resolved` | User who made it | Keeps only the current values | Local record replaced by the server copy; dependents continue |
| `conflict` | `pending` | User who made it | Keeps some own values, `recreate` or `keep` | A new or changed op is queued with `resolves_op_id`; the old op closes as `resolved` |
| `conflict` | `discarded` | User who made it, or the Owner on that phone | Confirmed with MSG-M25.01-09 | Local record removed or replaced by the server copy; dependents asked (MSG-M25.01-13) |

**7. Permissions:** No new key. A settling op is checked with the key of its own action (FR-M02.03-02): keeping own values needs the update key, `recreate` the create key. The staff conflict count on PG-A62 follows that page's rights (Owner).

**8. Messages**

| ID | Key | Bangla | English |
|---|---|---|---|
| MSG-M25.04-01 | `core.sync.conflict.count` | {n}টি বদল মেলাতে হবে | {n} changes need to be matched |
| MSG-M25.04-02 | `core.sync.conflict.compare_line` | আপনি দিয়েছিলেন: {mine} · এখন আছে: {theirs} ({by}, {time}) | You entered: {mine} · Now: {theirs} ({by}, {time}) |
| MSG-M25.04-03 | `core.sync.conflict.keep_mine` | আমারটা রাখুন | Keep mine |
| MSG-M25.04-04 | `core.sync.conflict.keep_theirs` | এখনকারটা রাখুন | Keep current |
| MSG-M25.04-05 | `core.sync.conflict.merged` | {by}-এর করা বদলও রাখা হয়েছে: {fields} | {by}'s changes were kept too: {fields} |
| MSG-M25.04-06 | `core.sync.conflict.already_reversed` | {number} আগেই {by} বাতিল করেছেন। আপনার বাতিল আর লাগবে না। | {by} had already reversed {number}. Your reversal is not needed. |
| MSG-M25.04-07 | `core.sync.conflict.already_corrected` | {number} আগেই ঠিক করা হয়েছে ({new_number})। আপনার নতুন এন্ট্রি {mine}-ও রাখবেন? | {number} was already corrected ({new_number}). Keep your new entry {mine} as well? |
| MSG-M25.04-08 | `core.sync.conflict.deleted` | আপনি যেটা বদলেছিলেন সেটা অন্য কেউ মুছে ফেলেছেন। আপনার তথ্য দিয়ে নতুন করে তৈরি করবেন? | Someone deleted what you changed. Create it again with your details? |
| MSG-M25.04-09 | `core.sync.conflict.closed` | এটি এর মধ্যে "{status}" হয়ে গেছে, তাই আর বদলানো যায় না। আপনার তথ্য দিয়ে নতুন এন্ট্রি করবেন? | This became "{status}" meanwhile and can no longer change. Make a new entry with your details? |
| MSG-M25.04-10 | `core.sync.conflict.keep_entry` | আমার এন্ট্রিও রাখুন | Keep my entry too |
| MSG-M25.04-11 | `core.sync.conflict.all_mine` | সবগুলোতে আমারটা | Mine for all |
| MSG-M25.04-12 | `core.sync.conflict.all_theirs` | সবগুলোতে এখনকারটা | Current for all |
| MSG-M25.04-13 | `core.sync.conflict.status_reached` | {record} আগেই "{status}" করা হয়েছে; আপনার বদল আর লাগবে না | {record} was already set to "{status}"; your change is not needed |
| MSG-M25.04-14 | `core.sync.conflict.merge_breaks_rule` | দুজনের বদল একসাথে রাখলে নিয়ম ভাঙে: {rule}। কোনটা রাখবেন বেছে নিন। | Keeping both changes breaks a rule: {rule}. Choose which to keep. |
| MSG-M25.04-15 | `core.sync.conflict.waiting` | এটি মেলানো না হওয়া পর্যন্ত আরও {n}টি এন্ট্রি অপেক্ষায় থাকবে | {n} more entries wait until this is matched |
| MSG-M25.04-16 | `core.sync.conflict.reminder` | {days} দিন ধরে {n}টি বদল মেলানো বাকি। সিঙ্ক অবস্থা খুলে দেখুন। | {n} changes have waited {days} days to be matched. Open sync status. |
| MSG-M25.04-17 | `core.sync.conflict.staff_open` | মেলানো বাকি: {n}টি | Waiting to be matched: {n} |
| MSG-M25.04-18 | `core.sync.conflict.recreate` | নতুন করে তৈরি করুন | Create it again |
| MSG-M25.04-19 | `core.sync.conflict.discard_mine` | আমার বদল বাদ দিন | Drop my change |
| MSG-M25.04-20 | `core.sync.conflict.changed_elsewhere` | অন্য কেউ এটি বদলেছেন; আপনার বদল পাঠানোর সময় মেলানো হবে | Someone else changed this; your change will be matched when it is sent |

**9. Edge cases**

| Category | Case | Expected behaviour |
|---|---|---|
| Empty data | A phone with no conflicts opens PG-A66 | The "মেলাতে হবে" section is hidden |
| Empty data | An update op whose payload is empty after folding (the user changed a field and changed it back) | Not sent; the op is removed before sending |
| Duplicates | The settling op is sent twice after a lost response | Replayed by `op_id` (FR-ID-03); one new version |
| Duplicates | Two phones make the same change to the same field | Clean ("both made the same change"); the second is `applied` with nothing new to write |
| Deleting a referenced record | A party merged into another by M10 while a phone holds an update of the merged-away party | The server answers with the surviving party's ID (ID remap, BR-M25.01-04) and compares fields against it [ASSUMPTION — OI-84] |
| Deleting a referenced record | A plot deleted on the web while a phone updates it (BR-M25.04-08) | `NOT_FOUND` → conflict; `recreate` or `discard` |
| Cancellation | The user leaves the compare screen without choosing | Nothing changes; the conflict stays open; dependents keep waiting |
| Concurrency | The record changes again on the server while the user is choosing | The settling op meets a new version and is compared again; a new conflict is shown if a chosen field changed again |
| Concurrency | An online web edit and a sync op on different fields of one activity arrive in the same second | Row lock orders them; the second merges (BR-M25.04-02) |
| 7 days offline | A phone returns after 7 days with 40 updates, 3 of them on records changed meanwhile | 37 applied or merged; 3 go to "মেলাতে হবে"; ops that depend on those 3 wait; all others continue |
| Module disabled | A conflict is open for an activity of `agri.labor` and the owner switches the module off | The settling op is `held` with `MODULE_DISABLED` (BR-M25.01-06) and goes when the module is on again |
| Permission removed | The manager loses `agri.labor.worker.update` while a conflict on জলিল is open | "আমারটা রাখুন" sends an op that gets `FORBIDDEN` (Not sent); "এখনকারটা রাখুন" still closes the conflict |
| Closed period | A conflict on an activity whose linked voucher date is now in a locked period | Keeping own values replaces the linked voucher by the M41.02 rules; the reversal and the new entry follow BR-POST-04 and BR-POST-08 |
| Closed period | The crop cycle was completed while the phone edited one of its activities | `INVALID_TRANSITION` for a closed operation → MSG-M25.04-09; `recreate` makes a new activity flagged `closed_operation` (FR-M41.01-06) |
| Mixed digits | Base "৬০০" on the phone and "600.00" on the server | Same value after normalization (BR-M25.04-02) |
| Very large values | A record with 200 changed fields in one op, or a set with 500 elements | Compared in the same transaction; the conflict list on the phone shows conflicting fields first, clean ones folded under "আরও {n}টি ঠিক আছে" |

**10. API**

```
POST /sync/push                                   token (§3.0.6); an update op now carries base_values
→ { "batch_id": "0193fb…b101", "device_id": "…0888", "app_build": 140, "open_conflicts": 0,
    "ops": [ { "op_id": "0193fb…o11", "business_id": "…f001", "entity": "party", "action": "update",
               "id": "…p11", "base_version": 4, "device_time": "2026-12-16T09:30:00+06:00", "payload_schema": 5,
               "base_values": { "mobile": "01711000789" },
               "payload": { "mobile": "01911000789" } } ] }
← 200 { "results": [ { "op_id": "0193fb…o11", "status": "applied",
                       "merged_fields": ["roles.worker.default_rate"],
                       "record": { "id": "…p11", "mobile_last4": "0789", "roles": [ { "role_key": "worker", "default_rate": "650.00" } ], "version": 6 } } ] }

Same op with a wage change instead (BR-M25.04-05):
← 200 { "results": [ { "op_id": "0193fb…o12", "status": "rejected", "error_code": "VERSION_CONFLICT",
        "error": { "current": { "id": "…p11", "version": 5, "…": "…" },
                   "conflicts": [ { "field": "roles.worker.default_rate", "base": "600.00", "mine": "700.00", "theirs": "650.00",
                                    "changed_by": { "id": "…u01", "name": "রহিম" }, "changed_at": "2026-12-16T10:00:00+06:00" } ],
                   "clean_fields": [] } } ] }

Settling op:
→ { "op_id": "0193fb…o13", "entity": "party", "action": "update", "id": "…p11", "base_version": 5,
    "base_values": { "roles.worker.default_rate": "650.00" }, "payload": { "roles": [ { "role_key": "worker", "default_rate": "700.00" } ] },
    "resolves_op_id": "0193fb…o12" }

Reverse already reversed (BR-M25.04-06):
← { "op_id": "…o21", "status": "rejected", "error_code": "INVALID_TRANSITION",
    "error": { "current": { "id": "…v07", "number": "SA-26-K7Q2-0001", "status": "reversed",
               "reversed_by": { "name": "রহিম" }, "reversed_at": "2026-12-16T11:00:00+06:00", "reversal_entry_id": "…e08" } } }

Same name (BR-M25.04-09), unchanged from the owning feature:
← { "op_id": "…o31", "status": "flagged", "flags": ["duplicate_name"], "record": { "id": "…s10", "name": "ধানের গোলা" } }

Transition already reached (BR-M25.04-12):
← { "op_id": "…o41", "status": "applied", "noop": true, "record": { "id": "…c11", "status": "active", "version": 3 } }

PATCH /businesses/{b}/parties/{id}                core.party.party.update, or agri.labor.worker.update for a worker (online; same merge)
→ { "version": 4, "base_values": { "mobile": "01711000789" }, "mobile": "01911000789" }
← 200 { "id": "…p11", "version": 6, "merged_fields": ["roles.worker.default_rate"] }
← 409 VERSION_CONFLICT with error.current, error.conflicts, error.clean_fields
```

The `mobile` values are shown in full here only for the example; responses carry `mobile_last4` (M26.01), and the conflict entry for a mobile number shows only its last 4 digits.

**11. Audit events:** `core.sync.conflict.merged` (entity, record, op, fields from the op, fields kept from the other side), `core.sync.conflict.detected` (entity, record, op, conflicting fields, class), `core.sync.conflict.resolved` (op, `resolves_op_id`, choice per field or outcome). The settled change itself is audited by its feature's own `updated` event.

**12. AI:** No.

**13. Acceptance criteria**

AC-M25.04-01 (concurrency). Given জলিল at version 4 and রহিম's web change of the daily wage to ৳650.00 (version 5), when সেলিম's offline update of জলিল's mobile number with `base_version` 4 and its base value arrives, then the server saves version 6 with wage ৳650.00 and the new number, answers `applied` with `merged_fields` ["roles.worker.default_rate"], and সেলিম sees MSG-M25.04-05.

AC-M25.04-02 (negative). Given the same start, when সেলিম's offline change of the wage to ৳700.00 (base ৳600.00) arrives, then nothing is saved, the answer is `VERSION_CONFLICT` with one conflict {base 600.00, mine 700.00, theirs 650.00, রহিম}, and the op is in the phone's `conflict` state; when সেলিম taps "এখনকারটা রাখুন", then no op is sent and the local wage is ৳650.00.

AC-M25.04-03 (offline). Given রহিম reversed SA-26-K7Q2-0001 on the web at 11:00 on 16/12/2026, when সেলিম's offline reversal of it (made at 10:40) arrives at 17:00, then it gets `INVALID_TRANSITION` with `reversed_by` রহিম, the phone closes it as superseded with MSG-M25.04-06, and exactly one reversal entry (Dr 1210 ৳2,400.00 / Cr 5230 ৳2,400.00) exists.

AC-M25.04-04 (offline). Given রহিম's store "ধানের গোলা" was created first, when সেলিম's offline create of a store with the same name and the transfer of 400.000 kg ব্রি ধান ২৮ into it arrive, then two stores named "ধানের গোলা" exist, সেলিম's store op is `flagged` with `duplicate_name`, the transfer is applied into সেলিম's store, and no op from সেলিম's phone is in `conflict`.

AC-M25.04-05 (negative). Given ডিএপি at version 2 with `track_lots` on, and রহিম's web change switching `track_lots` off (version 3), when সেলিম's offline change switching `track_expiry` on with `base_version` 2 arrives, then nothing is saved, the answer is `VERSION_CONFLICT` with reason `merged_invalid` listing `track_lots` and `track_expiry`, and the phone shows MSG-M25.04-14.

AC-M25.04-06 (negative). Given the business record at version 9, when a save of `document_language` arrives with version 8 after another tab changed only the lock date, then `VERSION_CONFLICT` is returned and nothing changes, because the business record is `no_merge`.

AC-M25.04-07 (offline). Given a plot deleted on the web on 15/12/2026, when a phone's update of it arrives and the user chooses `recreate`, then a new plot with a new ID and the next plot code exists with the user's values, and the old ID stays deleted.

AC-M25.04-08 (negative). Given an update op from a build before MS3 without `base_values` for জলিল at `base_version` 4 while the server is at version 5 with wage ৳650.00, when it arrives carrying wage ৳600.00, then it gets `VERSION_CONFLICT` listing the wage as conflicting.

---

## 3.32 M33 · Asset Register (`core.asset`) — MS3 part

| Item | Value |
|---|---|
| Release and milestone | R1 · MS3 (M33.02). M33.01 is MS2 (Part 3a). M33.03 and M33.04 are R3; M33.05 (depreciation) is R4. |
| Actors | Owner, Manager, Viewer (with the profit right of M13.06); Data entry sees the asset screens without profit figures |
| Depends on | M33.01 (assets), M13.06 (profit and loss service), M13.11 (dimensions; asset filled from the operation, FR-M13.11-10), M41.01 (crop cycles and their plot), M05.03 (lease terms and borga share), M07.04 (machine hours), M08.05 (landlord's share handed over) |
| Tables | Read only: `ledger_lines`, `accounts`, `assets`, `operations`, `activities`, `schedules`, `stock_movements` |
| Switch off | No while `agri.farm` is on [ASSUMPTION — OI-06], as M33.01. The profit figures follow `core.ledger`, which cannot be switched off |

Module rules that apply to every feature here: an asset's income and costs are read from the ledger by dimension and never typed in; this sub-module posts nothing; each ledger line belongs to at most one plot and at most one machine or store (BR-M33.02-01), so the plot view and the machine view each add up to the business total, but the two views overlap and must never be added to each other; an asset's purchase cost stays information only (BR-M33.01-04, OI-64) and no depreciation is charged in R1 (M33.05).

### M33.02 · Income, expense and profit by asset (ledger dimension)

**M33.02 · Income, expense and profit by asset (ledger dimension) · MS3 · Core · M33 (`core.asset`) · depends on M33.01, M13.06, M13.11, M41.01, M05.03, M07.04, M08.05 · tables `ledger_lines`, `accounts`, `assets`, `operations`, `activities`, `schedules`, `stock_movements` (all read only) · entity types `asset/land`, `asset/machine`, `asset/store`**

**1. Description and user story**

Every asset shows what it earned and what it cost: a plot the profit of the crops grown on it and its own costs such as rent, a machine its hire income against its fuel and repairs, a store its rent and upkeep. The figures come from the ledger dimensions (`operation_id`, `asset_id`) through the profit and loss service of M13.06 and its formula; this feature fixes which lines belong to which asset, what the plot and machine details show, and what is deliberately left out. A leased plot whose rent was paid before the business started using HisabDali is flagged, so its profit is not mistaken for a profit after rent.

As a farmer, I want to see which plot earns most so that I know where to put my best crop. Example (sample): PL-001 "উত্তরের জমি" has earned ৳14,760.00 this fiscal year, ৳447.27 per শতাংশ, all from the Aman cycle CC-26-K7Q2-0003.

As an owner, I want to know whether my power tiller pays for itself so that I decide whether to hire it out more. Example (on the what-if lines of BR-M13.06-04): MC-001 earned ৳1,500.00 hire and used ৳300.00 of diesel up to 09/12/2026: ৳1,200.00, ৳500.00 per hour hired out.

As an owner who leases land, I want the plot's profit to show that the year's rent is not in the books so that I do not think the leased plot is better than it is.

**2. Input fields** (filters; nothing is stored)

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `asset_id` | সম্পদ / Asset | fixed by the page | Y | An asset of the business, active or archived | The asset whose detail is open | — | Request only | Y |
| `period` | সময় / Period | select | Y | As M13.06 (`this_month`, `this_season`, `this_fy`, `custom`) plus `all` (from the asset's first line) | `this_fy` | — | Request only | Y (within the downloaded entries) |
| crop year | ফসল-বছর / Crop year | select (plots only) | N | A crop year of BR-M06.01-02; sent as `custom` from 16/07/Y to 15/07/(Y+1) or today | — | — | Request only | Y |
| `from`, `to` | থেকে, পর্যন্ত / From, to | date | Y for `custom` | As M13.06 (MSG-M13.06-11, -12) | — | — | Request only | Y |

**3. Workflow and functional requirements**

Plot detail (PG-A19, section "লাভ-ক্ষতি"; web PG-W04 drawer):

1. The section shows the period chips এই অর্থবছর, ফসল-বছর, সব সময়, নিজে বাছুন, and the cards আয়, খরচ, লাভ with "শতাংশ প্রতি" (MSG-M33.02-03).
2. One row per crop cycle that has lines on the plot in the period (code, crop, status, income, cost, profit, landlord's share if any), then the row "জমির নিজের আয়-খরচ" for the plot's lines without a cycle (rent, land tax, a repair of the plot's well). Tapping a cycle opens PG-A22.
3. A leased plot shows the rent check (MSG-M33.02-02) to holders of `agri.farm.lease.view`; a borga plot shows the landlord's share counted and the share still due (MSG-M33.02-06, -07).

Machine detail (PG-A28, section "আয়-খরচ"; web PG-W09): cards আয়, খরচ, লাভ; costs by account (fuel, repairs, others); hours from the machine summary of M07.04; "ঘণ্টায় ভাড়া আয়" and "চলার ঘণ্টায় খরচ" (BR-M33.02-04); the note MSG-M33.02-04.

Store detail (PG-A35, section "খরচ"): costs by account for lines that carry the store asset, such as the rent of a rented store (M13.03).

Lists: the plot table (PG-W04) and the machine table (PG-W09) get the sortable column "লাভ (এই অর্থবছর)"; PG-A55 split by plot, machine or store (M13.06) uses the same rule, so the row of an asset there equals the figure on its detail for the same period.

FR-M33.02-01. The system shall give each ledger line an asset key by BR-M33.02-01: a plot key (the plot of the line's crop cycle; else the line's `asset_id` when it is a `land` asset) and a machine or store key (the line's `asset_id` when it is a `machine` or `store` asset).

FR-M33.02-02. An asset's income, expense and profit for a period shall be computed by the formula of M13.06 over the lines whose plot key, or machine or store key, is that asset; the default period shall be the current fiscal year.

FR-M33.02-03. A plot's figures shall be split into one row per crop cycle and one row "জমির নিজের আয়-খরচ" for lines without a cycle; the rows shall add up to the plot's totals.

FR-M33.02-04. A plot shall show profit per শতাংশ = round₂(profit ÷ `assets.area_dec`) and, when the plot was entered in another unit with a stored factor (M05.02), per that unit; with no area in শতাংশ (OI-05) the figure is hidden.

FR-M33.02-05. For a leased plot with rent terms (M05.03), the system shall compare, for each rent period of the lease (BR-M05.03-02) whose payment date falls in the report period, the agreed rent (`rent_amount` of the terms in force for that period, kept as the `lease_due` schedule's `amount`) with the 5170 lines carrying the plot dated within that rent period; a shortfall shall be shown with MSG-M33.02-02 to holders of `agri.farm.lease.view`, and shall never change the profit or post anything [PROPOSED, OI-129].

FR-M33.02-06. For a plot held on borga, each cycle row shall show the part of its expense that is the landlord's share (5175 lines of the cycle) with MSG-M33.02-06, and, while the share due (BR-M05.03-05) exceeds the quantity handed over (`landlord_share_out` movements of the cycle, M08.05), the quantity still due with MSG-M33.02-07.

FR-M33.02-07. A machine shall show its figures by account, the hours of M07.04 (own use, hired out, hired in) for the same period, income per hour hired out = round₂(4030 income ÷ hours hired out) and cost per running hour = round₂(expense ÷ total hours); a figure whose divisor is zero is not shown.

FR-M33.02-08. A store shall show its expense by account and the stock locations linked to it (`stock_locations.asset_id`).

FR-M33.02-09. The figures shall not include an asset's purchase cost (information only, BR-M33.01-04, OI-64), depreciation (M33.05, R4) or an internal hire charge for own use (OI-87); a machine's section shall say so with MSG-M33.02-04.

FR-M33.02-10. Archived assets shall keep their figures; the plot and machine lists shall offer "পুরনোগুলোও দেখান" to include archived assets that have lines in the period (MSG-M33.02-08).

FR-M33.02-11. The figures shall need `core.ledger.profit.view` and the view key of the asset's type (`agri.farm.plot.view`, `agri.labor.machine.view` or `core.inventory.stock.view`, M33.01); users without the profit right see the same detail pages without the section.

FR-M33.02-12. Offline, the app shall compute the figures as M13.06 does (FR-M13.06-10), from the downloaded ledger entries, activities and schedules, with the same notes.

FR-M33.02-13. For the same period, the figure of an asset on its detail shall equal its row in the M13.06 split by plot, machine or store.

**4. Business rules**

BR-M33.02-01. Asset key of a line [PROPOSED, OI-52]:

| The line carries | Plot key | Machine or store key | Example (sample) |
|---|---|---|---|
| `operation_id` of a crop cycle on plot P (whatever its `asset_id`) | P | Its `asset_id`, if a machine or store | EX-26-K7Q2-0004, diesel for MC-001 on CC-26-K7Q2-0010 (12/12/2026, ৳550.00, M13.03): plot PL-001, machine MC-001 |
| No operation, `asset_id` = a land plot L | L | — | Rent for PL-002 paid through M13.03 (5170): plot PL-002 |
| No operation, `asset_id` = a machine or store A | — | A | IN-26-K7Q2-0001 (4030, ৳1,500.00): machine MC-001, no plot |
| Neither | — | — | A wage for farm work without a cycle (OI-83), or the interest of a loan (5210 with the loan's `operation_id`, M13.05; a loan is not a crop cycle): row "কোনো জমির নয়" of M13.06 |

The cycle's plot wins over a land `asset_id` on the same line, because the cost belongs to the crop. Example: a seedbed for CC-26-K7Q2-0003 made on PL-004 (M06.02 allows another plot for a seedbed) counts for PL-001, where the crop grows; PL-004's figures do not include it.

BR-M33.02-02. Own plot (sample on the what-if lines of BR-M13.06-04). PL-001 "উত্তরের জমি", 33 শতাংশ, own, period 01/07/2026–09/12/2026 with the lines of BR-M13.06-04: one cycle row CC-26-K7Q2-0003 with income ৳30,000.00, expense ৳15,240.00 and profit ৳14,760.00, and no line without a cycle. Plot profit ৳14,760.00; per শতাংশ round₂(14,760.00 ÷ 33.0000) = ৳447.27. The 1,500.000 kg still in stock from the cycle is shown with MSG-M13.06-03 and not counted.

BR-M33.02-03. Leased plot and rent check (sample on the what-if lines of BR-M13.06-04). PL-002 "পুকুর পাড়ের জমি", 40 শতাংশ, lease from করিম মিয়া 01/07/2026–30/06/2027, ৳12,000.00 yearly in advance; the 2026–27 rent was paid before রহিম started using HisabDali (M05.03), so no 5170 line carries PL-002. Period 01/07/2026–09/12/2026 with the lines of BR-M13.06-04:

| Row | Income | Expense | Profit |
|---|---|---|---|
| CC-26-K7Q2-0007 (5160 ৳3,200.00 net of EX-26-K7Q2-0001 and its reversal; 5140 ৳3,000.00; 5180 ৳300.00) | ৳0.00 | ৳6,500.00 | −৳6,500.00 |
| জমির নিজের আয়-খরচ | ৳0.00 | ৳0.00 | ৳0.00 |
| **PL-002** | **৳0.00** | **৳6,500.00** | **−৳6,500.00** |

Per শতাংশ round₂(−6,500.00 ÷ 40.0000) = −৳162.50. Rent check: the rent period 01/07/2026–30/06/2027 has its payment date 01/07/2026 inside the report period; agreed ৳12,000.00, recorded ৳0.00, missing ৳12,000.00 → MSG-M33.02-02 "চুক্তির খাজনা ৳১২,০০০.০০ (০১/০৭/২০২৬–৩০/০৬/২০২৭) খাতায় লেখা নেই; এই লাভে ধরা হয়নি". The potato is not harvested yet, so PG-A22 also shows MSG-M13.06-16. How a yearly rent should be shared between the cycles of the year stays open (OI-76).

BR-M33.02-04. Machine (sample on the what-if lines of BR-M13.06-04). MC-001 power tiller, own, period 01/07/2026–09/12/2026 with the lines of BR-M13.06-04 and the hours of BR-M07.04-09:

| Figure | Source | Value |
|---|---|---|
| Hire income | 4030, IN-26-K7Q2-0001 (05/12/2026) | ৳1,500.00 |
| Fuel | 5180, 22/11/2026, on CC-26-K7Q2-0007 | ৳300.00 |
| Profit | 1,500.00 − 300.00 | ৳1,200.00 |
| Hours | own use 2.500 + hired out 3.000 + hired in 0.000 | 5.500 h |
| Income per hour hired out | round₂(1,500.00 ÷ 3.000) | ৳500.00 |
| Cost per running hour | round₂(300.00 ÷ 5.500) = round₂(54.5454…) | ৳54.55 |

The 2.5 hours on রহিম's own potato plot earn the machine nothing, while their diesel is the machine's cost and also the potato's cost (BR-M33.02-01); whether an internal hire should be charged stays open (OI-87). The machine's purchase cost ৳1,85,000.00 is information only and is not in these figures (MSG-M33.02-04). In the storyline, EX-26-K7Q2-0004 (12/12/2026, ৳550.00) and EX-26-K7Q2-0005 (18/12/2026, ৳1,350.00) later add to MC-001's costs (M13.03).

BR-M33.02-05. Borga plot (sample). PL-003 "নদীর ধারের জমি" is held on borga from হাসান আলী at 50%. Until 09/12/2026 the row of CC-26-K7Q2-0005 shows MSG-M33.02-07 with "১৫ মণ", and the profit of the cycle does not yet carry the share's cost. On 09/12/2026 OU-26-K7Q2-0001 (M08.05) hands over the landlord's share, 600.000 kg (১৫ মণ) বিনা ধান ৭ at 13.0000 = ৳7,800.00: its 5175 line carries the cycle and therefore PL-003 (BR-M33.02-01), the cycle row shows "এর মধ্যে জমির মালিকের ভাগ ৳৭,৮০০.০০" (MSG-M33.02-06), and the cycle's profit so far is −৳7,800.00, as on PG-A22 (M08.04).

BR-M33.02-06. Plot and machine views overlap. In BR-M13.06-04 the ৳300.00 of diesel is in PL-002's figures and in MC-001's figures. Plot rows (PL-001 ৳14,760.00, PL-002 −৳6,500.00, no plot ৳1,500.00) add up to ৳9,760.00, and machine rows (MC-001 ৳1,200.00, no machine ৳8,560.00) add up to ৳9,760.00, but PL-001 + PL-002 + MC-001 = ৳9,460.00 means nothing and is never shown.

**5. Ledger and stock effect:** None. The feature reads lines that were balanced when posted (BR-LED-01) and posts nothing; the rent check only compares and never adds a line.

**6. Status flow:** None. Archiving an asset (M33.01) does not change its figures; a deleted asset has no lines by definition (M33.01 delete rule).

**7. Permissions** (no key of its own; §2.3 row "Profit and loss, all reports, dashboard")

| Figures | Keys | Owner | Manager | Data entry | Viewer |
|---|---|---|---|---|---|
| Plot profit (PG-A19) | `core.ledger.profit.view` and `agri.farm.plot.view` | ✓ | ✓ | — | ✓ |
| Rent check on a leased plot | also `agri.farm.lease.view` | ✓ | ✓ | — | ✓ |
| Machine income and costs (PG-A28) | `core.ledger.profit.view` and `agri.labor.machine.view` | ✓ | ✓ | — | ✓ |
| Store costs (PG-A35) | `core.ledger.profit.view` and `core.inventory.stock.view` | ✓ | ✓ | — | ✓ |
| Export of the asset split | `core.ledger.profit.export` (M13.06) | ✓ | ✓ | — | ✓ |

**8. Messages**

| ID | Key | Bangla | English |
|---|---|---|---|
| MSG-M33.02-01 | `core.asset.profit.summary` | {asset}: আয় {income}, খরচ {expense}, লাভ {profit} | {asset}: income {income}, cost {expense}, profit {profit} |
| MSG-M33.02-02 | `core.asset.profit.rent_not_recorded` | চুক্তির খাজনা {amount} ({from}–{to}) খাতায় লেখা নেই; এই লাভে ধরা হয়নি | The agreed rent {amount} ({from}–{to}) is not in the books; this profit does not include it |
| MSG-M33.02-03 | `core.asset.profit.per_area` | শতাংশ প্রতি লাভ {amount} | Profit per শতাংশ: {amount} |
| MSG-M33.02-04 | `core.asset.profit.machine_scope` | যন্ত্রের কেনা দাম, ক্ষয় আর নিজের ফসলে চালানোর ভাড়া এই হিসাবে ধরা হয়নি | The machine's purchase price, wear and a hire charge for use on your own crops are not counted here |
| MSG-M33.02-05 | `core.asset.profit.cycle_plot_wins` | এই খরচ "{cycle}"-এর, তাই "{plot}"-এর হিসাবে ধরা হয়েছে | This cost belongs to "{cycle}", so it is counted for "{plot}" |
| MSG-M33.02-06 | `core.asset.profit.landlord_share_counted` | এর মধ্যে জমির মালিকের ভাগ {amount} | Of this, the landlord's share is {amount} |
| MSG-M33.02-07 | `core.asset.profit.landlord_share_pending` | জমির মালিকের ভাগ {qty} এখনো দেওয়া হয়নি; দিলে খরচে আসবে | The landlord's share of {qty} has not been handed over yet; it becomes a cost when it is |
| MSG-M33.02-08 | `core.asset.profit.archived_shown` | আর ব্যবহার না হওয়া সম্পদও দেখানো হচ্ছে | Assets no longer in use are also shown |
| MSG-M33.02-09 | `core.asset.profit.no_area` | জমির মাপ শতাংশে নেই, তাই শতাংশ প্রতি হিসাব দেখানো যাচ্ছে না | The plot's area is not in শতাংশ, so the figure per শতাংশ cannot be shown |

Also used: MSG-M13.06-01 (no lines in the period), MSG-M13.06-03 (crop still in stock), MSG-M13.06-04 and -05 (phone figures), MSG-M13.06-16 (no sale yet), `core.common.internet_required` (export).

**9. Edge cases**

| Category | Case | Expected behaviour |
|---|---|---|
| Empty data | PL-004 "বাড়ির পেছনের জমি" has no line this fiscal year | Cards ৳0.00 with MSG-M13.06-01; no cycle rows |
| Empty data | A plot entered in a local unit without a factor (OI-05) | Figures shown; per-area hidden with MSG-M33.02-09 |
| Duplicates | Two cycles on PL-001 at the same time (CC-26-K7Q2-0010 সরিষা and CC-26-K7Q2-0011 মসুর ডাল, M06.01) | Each line goes to its own cycle row; the plot total counts each line once |
| Deleting a referenced record | MC-001 is archived after its last hire | Its figures stay; it appears in lists with "পুরনোগুলোও দেখান" (MSG-M33.02-08); it cannot be deleted while lines carry it (M33.01) |
| Cancellation | IN-26-K7Q2-0001 is cancelled on 06/12/2026 with the reversal dated 05/12/2026 (BR-M07.04-07) | MC-001's hire income for the period becomes ৳0.00 and its profit −৳300.00; ৳500.00 per hour is no longer shown because no hours remain hired out |
| Concurrency | The owner moves a cycle to another plot (FR-M06.01-06) while the manager reads PG-A19 | The read is one snapshot (FR-M13.06-16); afterwards all the cycle's lines follow its new plot, because the plot key is read from the cycle at read time, whatever `asset_id` was filled at posting (BR-M33.02-01) |
| 7 days offline | A manager offline for 7 days opens PG-A28 | Figures from downloaded entries and activities with MSG-M13.06-04; unsent fuel entries are not included |
| Module disabled | `agri.labor` is switched off | The machine pages are hidden; the machine's lines still count in the business totals and in the PG-A55 split by machine (FR-M31.04-07) |
| Permission removed | A Viewer loses `agri.farm.lease.view` | The plot's profit is still shown; the rent check is hidden |
| Closed period | Lock date 30/11/2026; the rent for PL-002 is entered online on 10/12/2026 dated 01/07/2026 | `PERIOD_LOCKED` (BR-POST-07) in M13.03; the rent check keeps showing MSG-M33.02-02 until the rent is recorded within the rent period (OI-129) |
| Mixed digits | Custom period typed "১৬/০৭/২০২৬" to "০৯/১২/২০২৬" | Read as 16/07/2026 to 09/12/2026 (BR-TXT-03) |
| Very large values | A plot with 30 cycles over 10 years, period `all` | Rows paged with `limit` and `cursor`; the span rule of M13.06 does not apply to `all` on one asset; within FR-M13.06-17 |
| Very large values | A plot of 0.5000 শতাংশ with a profit of ৳1,00,000.00 | Per শতাংশ ৳2,00,000.00; no rounding error because the division is done once on the total |

**10. API**

```
GET /businesses/{b}/assets/{asset_id}/profit-loss?period=custom&from=2026-07-01&to=2026-12-09&limit=25
                                                       core.ledger.profit.view + the view key of the asset's type
← 200 { "asset": { "id": "…a02", "code": "PL-002", "asset_type": "land", "name": "পুকুর পাড়ের জমি",
                   "ownership": "lease", "area_dec": "40.0000", "status": "active" },
        "period": { "preset": "custom", "from": "2026-07-01", "to": "2026-12-09" },
        "items": [ { "kind": "operation", "operation_id": "…c07", "code": "CC-26-K7Q2-0007", "status": "active",
                     "income": "0.00", "expense": "6500.00", "profit": "-6500.00", "landlord_share": "0.00" },
                   { "kind": "asset_only", "income": "0.00", "expense": "0.00", "profit": "0.00" } ],
        "totals": { "income": "0.00", "expense": "6500.00", "profit": "-6500.00" },
        "per_area": [ { "unit": "decimal", "profit": "-162.50" } ],
        "lease_check": { "periods": [ { "from": "2026-07-01", "to": "2027-06-30", "due_on": "2026-07-01",
                                        "agreed": "12000.00", "recorded": "0.00", "missing": "12000.00" } ] },
        "next_cursor": null, "as_of": "2026-12-09T18:00:00+06:00" }
GET /businesses/{b}/assets/{asset_id}/profit-loss?period=this_fy          (machine MC-001)
← 200 { "asset": { "id": "…m01", "code": "MC-001", "asset_type": "machine", "ownership": "own", "status": "active" },
        "period": { "preset": "this_fy", "from": "2026-07-01", "to": "2026-12-09" },
        "items": [ { "kind": "account", "code": "4030", "amount": "1500.00" },
                   { "kind": "account", "code": "5180", "amount": "300.00" } ],
        "totals": { "income": "1500.00", "expense": "300.00", "profit": "1200.00" },
        "machine": { "hours": { "own_use": "2.500", "hire_out": "3.000", "hire_in": "0.000", "total": "5.500" },
                     "income_per_hire_out_hour": "500.00", "cost_per_running_hour": "54.55" },
        "next_cursor": null, "as_of": "2026-12-09T18:00:00+06:00" }
GET /businesses/{b}/reports/profit-loss?group_by=plot&period=this_fy        (M13.06; rows use the same asset key)
Errors: VALIDATION_FAILED (dates), FORBIDDEN, NOT_FOUND (asset of another business, FR-M02.04-03)
```

A lease check is `null` for plots that are not leased, and for users without `agri.farm.lease.view`. Sync: no new entity (FR-M33.02-12).

**11. Audit events:** None for reading. Export through M13.06 writes `core.ledger.profit.exported`.

**12. AI:** No.

**13. Acceptance criteria**

AC-M33.02-01. Given the lines of BR-M13.06-04, when the owner opens PL-001's profit for 01/07/2026–09/12/2026, then one row CC-26-K7Q2-0003 shows profit ৳14,760.00, the plot's profit is ৳14,760.00 and "শতাংশ প্রতি লাভ" is ৳447.27.

AC-M33.02-02. Given the diesel line of 22/11/2026 with `operation_id` CC-26-K7Q2-0007 and `asset_id` MC-001, when PL-002, MC-001 and the M13.06 business totals are read for the same period, then the ৳300.00 is in PL-002's expense and in MC-001's expense, and the business expense counts it once.

AC-M33.02-03. Given PL-002 leased at ৳12,000.00 yearly in advance from 01/07/2026 and no 5170 line carrying it, when a Viewer opens PG-A19 for this fiscal year, then the profit is −৳6,500.00 and MSG-M33.02-02 shows ৳12,000.00 missing; the profit is not reduced by it.

AC-M33.02-04 (negative). Given a Data entry member, when the member opens PG-A19 or calls `GET /businesses/{b}/assets/{id}/profit-loss`, then the page shows no "লাভ-ক্ষতি" section and the API returns `FORBIDDEN`.

AC-M33.02-05. Given the lines and hours of BR-M33.02-04, when the owner opens MC-001 for this fiscal year, then income ৳1,500.00, expense ৳300.00, profit ৳1,200.00, 5.500 hours, ৳500.00 per hour hired out and ৳54.55 per running hour are shown with MSG-M33.02-04.

AC-M33.02-06 (offline). Given a manager's phone offline with an unsent fuel entry of ৳200.00 for MC-001, when PG-A28 is opened, then the figures are those of AC-M33.02-05 with MSG-M13.06-04 counting 1 entry not included; after sync the expense is ৳500.00 and the profit ৳1,000.00.

AC-M33.02-07 (negative). Given a seedbed cost of CC-26-K7Q2-0003 whose line carries `asset_id` PL-004, when PL-004's figures are read, then the cost is not in them and is counted in PL-001's row for CC-26-K7Q2-0003.

AC-M33.02-08 (concurrency). Given a new wage line of ৳600.00 for CC-26-K7Q2-0007 commits while the manager reads PL-002's detail, when the response arrives, then the cycle row and the plot totals either both include the ৳600.00 or both exclude it, because the read is one snapshot.

---

## Data dictionary additions and changes in this part

These extend Part 1 §5 and the additions of Parts 2a, 2b, 3a and 3b and Part 4a. Later parts use them as if they were in Part 1. The data dictionary changes of M25.04 (`sync_op_results`, `user_devices.open_conflicts`, the phone table `sync_conflicts`, the `sync.*` settings, the conflict conventions and its corrections) are listed in Part 4a together with those of M09.03, because one pass wrote and checked both.

### Changed columns and constraints

| # | Table | Change | Reason |
|---|---|---|---|
| 1 | `voucher_lines.ref_line_id` | Defined in M11.03. M12.03 uses it on the item lines of `sale_return` in the same way | FR-M12.03-02 to -05 |
| 2 | `voucher_lines.factor` | On an item line of a `sale` whose unit is মণ, the factor may be set by the user from 40.000 to `sales.kg_per_maund_max` ("প্রতি মণে কেজি") instead of being copied from the unit conversion; on every other line and type it is still copied (M04.03) [ASSUMPTION — OI-114] | Buyers who take more than 40 kg for a মণ (BR-M12.01-03) |
| 3 | `field_definitions` (seed, Part 1 §5.5) | New rows: entity `business`, type `farm`, module `core.sales`: `memo_phone` (mobile; sort 140), `memo_footer` (text; max_length 120; default MSG-M12.04-06; sort 150), `memo_show_total_due` (bool; default true; sort 160) | Memo settings (M12.04) |
| 4 | `businesses.settings` | Holds the three memo keys of row 3, written only with `core.business.settings.update` (owner) | FR-M12.04-12 |
| 5 | `entity_types` (voucher types `sale`, `collection`, `sale_return`; rule key names as M13.12 defines them) | `sale`: posting rule `sale.v1`, set-off account 2110 (same party, with the দাদন's `operation_id`; only for holders of `core.ledger.loan.create`), memo `sale`, look-alike fields (party, date, total); `collection`: posting rule `collection.v1`, payment-only, memo `collection`, look-alike fields (party, date, total); `sale_return`: posting rule `sale_return.v1`, original voucher required (type `sale`, status `posted`), memo `sale_return`, look-alike fields (original sale, date, total) | M12.01 to M12.04 |
| 6 | `voucher_lines` | New `paid_from_account_id uuid NULL` FK `accounts`; CHECK ((`line_kind` = 'charge') = (`paid_from_account_id` IS NOT NULL)); the service requires a payment account | Charge lines post Dr `account_id` / Cr the account the charge was paid from (FR-M13.12-10) |
| 7 | `voucher_lines` | New `side varchar(6) NULL` CHECK (`side` IN ('debit','credit')); CHECK (`side` IS NULL OR `line_kind` = 'account'); set only by the server, on types with `side_lines` | Account lines whose direction varies: opening balances (M13.08), cash counts (M13.02) (FR-M13.12-11) |
| 8 | `voucher_lines` | New `discount_share numeric(14,2) NOT NULL DEFAULT 0` CHECK (0 ≤ `discount_share` ≤ `amount`) and CHECK (`discount_share` = 0 OR `line_kind` IN ('item','account')); Σ over a voucher = `vouchers.discount_total` (service check) | The discount share is used by postings, stock cost and reports, so it is a column (Plan rule 19; BR-M13.12-03) |
| 9 | `voucher_lines` | New INDEX (`business_id`, `account_id`) | `filter[account_id]` of the voucher list (FR-M13.12-19) |
| 10 | `vouchers` | `flags` value `set_off_over` (also on a `sale` whose দাদন set-off was above the দাদন's balance when it arrived through sync, FR-M12.01-10); `flags` value `ai_link_dropped` (an AI-origin voucher whose draft link the origin hook refused, or that arrived while no hook was active; it is saved with `origin` = `app` and `ai_request_id` = NULL, FR-M13.12-26; the value is defined in Part 5b, data dictionary row 16, M36.02); new INDEX (`business_id`, `party_id`, `voucher_date`) WHERE `party_id` IS NOT NULL; note of `ref_voucher_id` extended: also the voucher a correction of any correctable type replaces | FR-M13.12-09, FR-M13.12-14, FR-M13.12-19, FR-M13.12-26 |
| 11 | `entity_types.rules` (entity `voucher`) | New keys `line_kinds`, `party_rule`, `due_account`, `money_direction`, `set_off_accounts`, `charge_accounts`, `allow_discount`, `side_lines`, `subtotal_mode`, `ref_types`, `generic_create`, `correctable`, `keys`; checked in CI (FR-M13.12-25) | BR-M13.12-01 |
| 12 | `entity_types` (seed, Part 1 §5.6 voucher types) | `transfer` line kinds become account (to, 1), payment (from, 1), charge (0–1); new type `cash_count` · ক্যাশ মেলানো · Cash count · prefix CA · `core.ledger` · M13.02 · party — · line kinds account, payment. The registry of BR-M13.12-01 also lists `advance_return` AR (added by M07.03) and every other type changed in this part | FR-M13.08-13, BR-M13.02-05, BR-M13.12-01 |
| 13 | `accounts` (farm template, Part 1 §5.6) | New system account 5920 টাকা মেলানোর পার্থক্য / Cash count difference, type `expense`, subtype `expense`, `Sys`; added to the required list of BR-M04.06-02 (26 accounts) | BR-M13.02-06, OI-117 |
| 14 | `schedule_occurrences` | New `done_voucher_id uuid NULL` FK `vouchers`; UNIQUE (`done_voucher_id`) WHERE NOT NULL; CHECK (`done_activity_id` IS NULL OR `done_voucher_id` IS NULL) | A `lease_due` occurrence is fulfilled by the expense that pays it, and a `loan_due` occurrence by the loan voucher that pays it (FR-M13.05-12); reversing the voucher reopens it (FR-M13.03-10, -11; Part 3a M41.03 workflow step 3). M13.05 uses this column and does not add it again |
| 15 | `vouchers` | `flags` values add `occurrence_taken` (an offline payment of an occurrence that was already `done`) | FR-M13.03-10, BR-M13.03-09 |
| 16 | `field_definitions` (seed, Part 1 §5.5) | New rows: entity `voucher`, types `expense` and `income`, `receipt_no`, label "রসিদ নম্বর" / "Receipt no.", `text`, rules `max_length 40`, module `core.ledger`, sort 10 | Descriptive receipt number on PG-A46 (JSONB, not used by postings) |
| 17 | `field_definitions` (seed) | New row: entity `business`, type `farm`, `dues_summary_weekday`, label "সাপ্তাহিক পাওনা-দেনার খবর" / "Weekly dues summary", `select`, options 0 = Saturday … 6 = Friday, empty = off, default off, module `core.ledger`, sort 40 | NTF-25 (FR-M13.04-09) |
| 18 | `businesses.settings` | Holds `dues_summary_weekday`; written through `PATCH /businesses/{b}/settings` with `core.business.settings.update` (core-module key, §3.0 convention of Part 3b) | M13.04 |
| 19 | `ledger_lines` | New INDEX (`business_id`, `party_id`, `account_id`, `entry_date`, `entry_id`) WHERE `party_id` IS NOT NULL | Ageing reads one party's lines on one account in date order (BR-M13.04-02) and balances as of a past date (FR-M13.04-02) |
| 20 | `operations` | `operation_type` R1 values add `borrowing` (prefix LN), `dadan_taken` (DN) and `lending` (LD), module `core.ledger`. For these types `party_id` is required, `item_id` and `planned_qty` hold the crop promised for a দাদন, `planned_start_on` and `started_on` the date taken or given, `planned_end_on` the final due date, `ended_on` the settled date; `asset_id` and `planned_amount` stay empty. `meta` keys (descriptive only): `interest_terms` (≤ 200 characters), `agreed_rate`, `agreed_rate_unit_id` | A loan is an operation so that its vouchers and ledger lines carry `operation_id` and its balance is read from the ledger (FR-M13.05-01, -05) |
| 21 | `vouchers` | New `counterpart_business_id uuid NULL` FK `businesses`; CHECK (`counterpart_business_id` <> `business_id`); CHECK (`counterpart_business_id` IS NOT NULL) = (`voucher_type` = 'inter_business') | The other business of an inter-business voucher is used by reports and the combined view, so it is a column (Plan rule 19); replaces "counterpart business in meta" (FR-M13.09-07, -12) |
| 22 | `vouchers` | New `pair_id uuid NULL`; INDEX (`pair_id`) WHERE `pair_id` IS NOT NULL; CHECK (`pair_id` IS NOT NULL) = (`voucher_type` = 'inter_business'). Same value in the two vouchers of a pair; not a foreign key, because the other voucher belongs to another business | Reversing both vouchers together and netting 3040 in the combined view (FR-M13.09-10, -12) |
| 23 | `schedules` | `schedule_type` R1 values add `loan_due` (module `core.ledger`); for it `operation_id`, `party_id` and `amount` are required | Instalment plans (FR-M13.05-11) |
| 24 | `voucher_lines` | On `loan_received` vouchers only, a `charge` line's `paid_from_account_id` may be the loan's account (2100 or 2110) instead of a payment account | A fee the lender keeps out of the loan (FR-M13.05-03); exception to the generic charge rule of M13.12 |

M13.06 and M33.02 add no column, index or constraint: they read `ledger_lines` with the indexes of Part 1 (by account and date, by operation, by asset) and the lot balances of M09.03; balances come from the lines (FR-M13.01-02), and a cache may be added later only if rebuildable (FR-M13.06-17).

### New tables

Memos (M12.04) are made on demand and not stored (FR-M12.04-02, -03); loans (M13.05) use `operations`, `schedules` and the voucher tables. The new tables are:

**voucher_reversal_requests** (owner approval of reversals and corrections; M13.12)

| Column | Type | Null | Default | Key / check | Notes |
|---|---|---|---|---|---|
| id | uuid | N | uuidv7() | PK | |
| business_id | uuid | N | | FK businesses | INDEX (`business_id`, `status`) |
| voucher_id | uuid | N | | FK vouchers; UNIQUE (`voucher_id`) WHERE `status` = 'pending' | One pending request per voucher |
| kind | varchar(8) | N | | CHECK in ('reverse','correct') | |
| reason | varchar(250) | N | | CHECK length 10–250 | |
| replacement | jsonb | Y | | CHECK ((`kind` = 'correct') = (`replacement` IS NOT NULL)) | The new voucher's create body (client ID and, from a phone, its number); read only by the approval, never by postings or reports |
| channel | varchar(6) | N | | CHECK in ('online','sync') | Lock-date handling of the replacement at approval |
| status | varchar(10) | N | 'pending' | CHECK in ('pending','approved','rejected','withdrawn','cancelled') | |
| requested_by | uuid | N | | FK users | |
| device_id | uuid | Y | | FK user_devices | Requests made offline |
| requested_at | timestamptz | N | now() | | |
| decided_by | uuid | Y | | FK users | The owner; NULL for `withdrawn` and `cancelled` |
| decided_at | timestamptz | Y | | | |
| decision_note | varchar(250) | Y | | CHECK (`status` <> 'rejected' OR `decision_note` IS NOT NULL) | |
| [S] | | | | | |

Rows are never deleted. Synced read-only as entity `voucher_reversal_request`. A replacement made online is numbered (`SRV0`) when it is approved.

**document_sequences** (server numbering for device code `SRV0`; M13.12)

| Column | Type | Null | Default | Key / check | Notes |
|---|---|---|---|---|---|
| business_id | uuid | N | | FK businesses; PK part | PK (`business_id`, `prefix`, `fy`) |
| prefix | char(2) | N | | PK part | The type's `number_prefix` |
| fy | smallint | N | | PK part; CHECK 0–99 | Last two digits of the fiscal-year start of `voucher_date` |
| last_seq | integer | N | 0 | CHECK ≥ 0 | Raised under `SELECT … FOR UPDATE` in the create transaction; a rollback leaves no gap |
| updated_at | timestamptz | N | now() | | |

**cash_counts** (cash and balance counts of payment accounts; M13.02)

| Column | Type | Null | Default | Key / check | Notes |
|---|---|---|---|---|---|
| id | uuid | N | uuidv7() | PK | Client UUID from the form |
| business_id | uuid | N | | FK businesses | INDEX (`business_id`, `account_id`, `counted_at`) |
| account_id | uuid | N | | FK accounts (a payment account) | |
| count_date | date | N | | | Today in Asia/Dhaka (BR-M13.02-08) |
| counted_at | timestamptz | N | now() | | Server time of the save |
| book_balance | numeric(14,2) | N | | | Computed by the server under the account row lock (FR-M13.02-10); may be negative |
| counted_amount | numeric(14,2) | N | | CHECK 0–999,999,999,999.99 | |
| difference | numeric(14,2) | — | | GENERATED ALWAYS AS (`counted_amount` − `book_balance`) STORED | |
| breakdown | jsonb | Y | | CHECK array | Notes and their counts; descriptive only |
| status | varchar(10) | N | | CHECK in ('matched','posted','recorded','reversed'); CHECK (`status` <> 'matched' OR `difference` = 0) | |
| reason | varchar(250) | Y | | CHECK (`status` NOT IN ('posted','reversed') OR `reason` IS NOT NULL) | |
| voucher_id | uuid | Y | | FK vouchers; CHECK ((`status` IN ('posted','reversed')) = (`voucher_id` IS NOT NULL)) | The `cash_count` voucher |
| counted_by | uuid | N | | FK users | |
| [S] | | | | | |

Synced read-only as entity `cash_count`.

### New `platform_settings` keys

| Key | Value [PROPOSED] | Used by |
|---|---|---|
| `sales.max_item_lines` | 100 | M12.01, M12.03 |
| `sales.kg_per_maund_max` | 45.000 [ASSUMPTION — OI-114] | M12.01 |
| `memo.max_lines_per_page` | 25 | M12.04 |
| `memo.image_max_width_px` | 1080 | M12.04 |
| `memo.web_rate_per_minute` | 30 | M12.04 |
| `cash_count.denominations` | [1000, 500, 200, 100, 50, 20, 10, 5, 2, 1] [UNVERIFIED — the notes and coins in use are checked before release] | M13.02 (note helper of the cash count) |
| `voucher.list_export_max_rows` | 10000 | M13.12 (FR-M13.12-22) |
| `voucher.expense_max_lines` | 20 | M13.03 (FR-M13.03-01, MSG-M13.03-15) |
| `dues.ageing_days` | 30, 90 (bucket edges) | M13.04 (BR-M13.04-03) |
| `dues.summary_hour` | 08:00 Asia/Dhaka | M13.04 (NTF-25) |
| `loan.max_instalments` | 520 | M13.05 (instalment plan count) |
| `loan.default_remind_before_days` | 3 | M13.05 (`loan_due` schedules) |
| `report.profit_max_years` | 5 | M13.06 (longest custom period, MSG-M13.06-12); not applied to one crop cycle (`life`) or one asset (`all`) |
| `report.export_max_rows` | 5,000 | M13.06 export (FR-M13.06-12); M23 (MS4) may reuse it |

### Additions to the conventions in §3.0

| Item | Addition |
|---|---|
| Posting rule keys | `sale.v1` (M12.01), `collection.v1` (M12.02), `sale_return.v1` (M12.03), all [PROPOSED-G4] |
| Closed crop cycles and stock lots | Sales and sales returns whose crop cycle comes from a stock lot (FR-M12.01-09) and other uses of a crop (`crop_other_use`, FR-M08.05-13) are accepted for a cycle that is `completed` or `abandoned`; the closed-cycle refusal of FR-M41.01-06 applies to activities and to vouchers where the user picks the cycle |
| Returns | A return line names its original line (`ref_line_id`), comes back at the unit cost of the original movement, and is limited to the returnable quantity, checked under a lock on the original voucher both online and through sync (FR-M12.03-03, -05) |
| Memos | Made on the phone from local data as an image (Bangla shaped by the phone's text engine) or on the server by a headless browser; never stored, never sent by SMS, never shared as a public link (FR-M12.04-02, -03, -08) |
| Server-computed amounts | Sale, collection and return requests carry quantities, rates and payment and charge amounts only; any computed amount is `VALIDATION_FAILED` with rule `server_computed` (FR-M12.01-02, FR-M12.03-04). Income posts each line's amount less its `discount_share` (column defined in M13.12) |
| Document numbers (§3.0.10) | FY is the fiscal year of `voucher_date`, not of the day the voucher was made. The device code is that of the device that sent the op. The web, and vouchers made only on the server (for example cash counts), use `SRV0`; a phone's request carries the phone's number, online or through sync, numbered from `document_sequences`. A number never changes, even when BR-DATE-01 corrects the date (FR-M13.12-06) |
| Voucher amounts | `subtotal`, `total`, `paid_total`, `due_total`, item-line `amount`, `discount_share` and `side` are computed by the server (`server_computed`). `due_total` is money owed only for types with a `due_account`; for those, a party is required when it is above 0.00 (FR-M13.12-07, BR-M13.12-09) |
| Discount, set-off, charge | Discount shares: BR-M13.12-03, stored in `voucher_lines.discount_share`; postings use the net line amount. Set-off: a `payment` line on a party account of the voucher's own party, listed in the type's `set_off_accounts`, counted in `paid_total`; R1 has exactly three: `wage_payment` ← 1110 (same worker), `sale` ← 2110 (same party, with the দাদন's `operation_id`, only for holders of `core.ledger.loan.create`), `supplier_payment` ← 1100 (same party); `expense` and `income` have none; through sync an excess is flagged `set_off_over` (FR-M13.12-09). Charge: outside all totals, Dr `account_id` / Cr `paid_from_account_id` (FR-M13.12-10) |
| Creating and listing vouchers | `POST /businesses/{b}/vouchers` for types with `generic_create`; other types use their typed routes (rule `typed_route`). The list filter is `filter[voucher_type]`. Reversal is `POST /businesses/{b}/vouchers/{id}/reverse`; correction is `POST /businesses/{b}/vouchers/{id}/correct` or the type's own correct route |
| Reversal approval | When `reversal_needs_owner_approval` is on, every route that reverses or corrects a voucher, the typed routes of Parts 3a and 3b included, returns 202 with a pending request for members who are not the owner (FR-M13.12-15) |
| Sync op flags (§3.0.6) | New: `reversal_pending` (a reverse op, or a dependent correction create op, held for the owner's approval) (FR-M13.12-16) |
| Negative payment balances | A warning in the app only; the server never refuses a voucher for it (FR-M13.12-18, OI-118) |
| Typing an item line's amount | The app sends `rate` = round₄(amount ÷ qty) and shows the amount the server will compute (BR-M13.12-04) |
| Look-alike entries (M25.03) | For voucher types without a party, the same payment accounts take the place of the same party |
| Opening balances | Created through `POST /businesses/{b}/opening-balances` only (rule `typed_route` on the generic create). Money-account rows need internet; loan rows (1120, 2100, 2110) come only from the loan form of M13.05 with the loan's `operation_id` (rule `loan_via_m13_05`); party rows made on the party form (M10.01) may be made offline and are posted at sync with d = real − book at that moment (FR-M13.08-01, -02) |
| Posting rules (§3.0.11, M13.11) | `expense.v1` and `income.v1` are generalised by M13.03 (BR-M13.03-03): 1–20 category lines, each with its own or the header's `operation_id` and `asset_id`, and 0–3 payment lines; the due goes to 2010 or 1100 with the voucher's party; category lines carry no party. The version stays `v1`, because the one-line vouchers of M07.04 are a special case and give the same lines [PROPOSED-G4]. |
| Schedule occurrences (M41.03) | An occurrence is fulfilled by an activity (`done_activity_id`) or by a voucher (`done_voucher_id`), never both. Reversing the voucher sets it back to `pending`, or `missed` after its date plus 3 days. |
| Dues and ageing | One method for every age shown in R1 (PG-A53, PG-A38, NTF-25): FIFO settlement; a reversed line and its reversal line are both left out (BR-M13.04-02). The Ledger module exposes it as `DuesService::openItems(partyId, accountIds, asOf)`; no other module computes ages. |
| Dues sides | Whether an amount is "পাবো" or "দেবো" follows the sign of the party's net balance in its group, not the account (FR-M13.04-03). |
| Operations that are not crop cycles | An operation's `operation_id` on ledger lines no longer always means a crop cycle: reports of crop cost and profit filter `operations.operation_type = 'crop_cycle'`; a loan operation collects only its loan-account lines, its interest and charges (5210) and interest received (4090) (FR-M13.05-18) |
| Business context in one transaction (§3.0, M02.04) | `InterBusinessService` is the only code allowed to set `app.business_id` twice in one database transaction: first the giving business, then the receiving business; it reads from each business only its status, lock date and the chosen payment account [PROPOSED, OI-126] |

| Topic | Addition |
|---|---|
| Profit figures on any screen | Profit and loss figures (business, crop cycle, plot, machine, store, combined view) are shown, and returned by the API, only to holders of `core.ledger.profit.view`; drilling down to ledger lines also needs `core.ledger.ledger.view`. Cost figures on operational screens keep the Part 3b rule (`core.ledger.ledger.view`) [PROPOSED, OI-80] |
| Report dimension keys | A ledger line has at most one key per split: crop cycle = `operation_id` when that operation is of type `crop_cycle` (loans of M13.05 are operations but never crop cycles); plot = the plot of its crop cycle, else its `asset_id` when a land asset; machine or store = its `asset_id` when a machine or store asset; branch = `branch_id`. Lines without a key form one last row, so every split adds up to the business totals; different splits overlap and are never added to each other (M13.06, M33.02) |
| Profit formula | income = Σ (credit − debit) on income accounts (incl. 4900); expense = Σ (debit − credit) on expense accounts (incl. 5010 and 5900); profit = income − expense; lines counted on `entry_date`; crop still in stock is shown beside profit at cost, never inside it (M13.06) [PROPOSED-G4] |
| Report reads | One database snapshot per read; the response carries `as_of`; reads are not audited, exports are |

### Additions to the M25.05 sync entity list

| Entity | Module | Push actions | View permission | Pulled |
|---|---|---|---|---|
| `voucher` (types `sale`, `sale_return`) | `core.sales` | create, reverse ("ঠিক করুন" = reverse op + dependent create op) | `core.sales.sale.view` | 400 days |
| `voucher` (type `collection`) | `core.sales` | create, reverse | `core.sales.collection.view` | 400 days |
| `party_balance` (changed row) | `core.ledger` | — (read only) | Adds: rows on 1100 and 2110 also for holders of `core.sales.sale.view` or `core.sales.collection.view`, so the sale and collection forms show a buyer's due and দাদন offline | Full (current balances) |
| `business_config` (changed row) | `core.registry`, `core.business` | — | Any member | Also carries the memo settings `memo_phone`, `memo_footer`, `memo_show_total_due` |
| `voucher` (type `transfer`) | `core.ledger` | create, reverse | `core.ledger.transfer.view` | 400 days |
| `voucher` (type `opening_balance`, money and party lines) | `core.ledger` | create (only the party rows of the party form, FR-M13.08-01; other rows are made online), reverse | `core.ledger.opening.view` | 400 days |
| `voucher` (type `cash_count`) | `core.ledger` | — (made and reversed online) | `core.ledger.ledger.view` | 400 days |
| `cash_count` (new) | `core.ledger` | — (read only) | `core.ledger.ledger.view` | 400 days |
| `voucher_reversal_request` (new) | `core.ledger` | — (made by the `reverse` action of `voucher` and by the online API) | The owner: all; other members: their own requests | Pending ones full; others 400 days |
| `voucher` (every type, changed row) | Owning module | `reverse` may return `flagged` with `reversal_pending`; a create op with `ref_voucher_id` that corrects a voucher with a pending request returns the same | The type's view key | Unchanged |
| `voucher` (types `expense` and `income` not linked to an activity) | `core.ledger` | create (may carry `schedule_occurrence_id`), reverse; "ঠিক করুন" is a reverse op plus a dependent create op with `ref_voucher_id` | `core.ledger.expense.view` or `core.ledger.income.view`, per type | 400 days |
| `schedule_occurrence` (changed row) | `core.operation` | Unchanged | Unchanged | Pulled data adds `done_voucher_id` |
| `operation` (types `borrowing`, `dadan_taken`, `lending`) | `core.ledger` (types), through `core.operation` | create, update (terms and plan); the create op carries the first voucher and the plan with their client IDs and numbers; an opening loan is online only (FR-M13.08-01) | `core.ledger.loan.view` | Active loans full; settled ones 400 days |
| `voucher` (types `loan_received`, `loan_repayment`, `loan_given`, `loan_recovery`, and the `income` linked to a recovery) | `core.ledger` | create, reverse (a recovery's linked `income` only inside the recovery op) | `core.ledger.loan.view` | 400 days |
| `schedule`, `schedule_occurrence` (type `loan_due`) | `core.operation` (keys from `core.ledger`) | Schedule: created and changed through the loan op. Occurrence: transition (skip); `done` only through a voucher | `core.ledger.loan.view` | Active ones full; others 400 days |
| `voucher` (types `owner_contribution`, `owner_drawing`) | `core.ledger` | create, reverse | `core.ledger.owner_money.view` (owner only) | 400 days |
| `voucher` (type `inter_business`) | `core.ledger` | — (online only) | `core.ledger.inter_business.view` (owner only) | 400 days, in each business |
| `ledger_entry` (changed row) | `core.ledger` | — | Unchanged | Entries of the types `owner_contribution`, `owner_drawing`, `inter_business` reach non-owners with the description "মালিকের লেনদেন" and no voucher number (FR-M13.09-04) |

M13.06 and M33.02 add no entity: the app computes offline profit figures from entities already pulled: `ledger_entry` and `account` (Part 2b; 400 days, `core.ledger.ledger.view`), `operation`, `asset`, `activity`, `schedule` and the stock balances by lot (M09.03).

### Permission keys introduced

| Module | Keys |
|---|---|
| `core.sales` | `sale.view`, `sale.export` (M12.01; `sale.create` and `sale.reverse` exist and are listed below with the note "existing"); `collection.view`, `collection.reverse`, `collection.export` (M12.02; `collection.create` exists); `sale_return.create`, `sale_return.reverse` (M12.03); `memo.share` (M12.04) |
| `core.ledger` | `payment_account.create`, `payment_account.update`, `cashbook.create`, `cashbook.reverse`, `cashbook.export` (M13.02); `opening.view`, `opening.create`, `opening.reverse`, `transfer.view`, `transfer.create`, `transfer.reverse` (M13.08); `voucher.export`, `voucher.approve` (owner only) (M13.12) |
| `core.ledger` | `expense.view`, `expense.create`, `expense.reverse`, `expense.export`, `income.view`, `income.create`, `income.reverse`, `income.export` (M13.03; `expense.create` was referenced in Part 1 and Part 2a); `dues.view`, `dues.export` (M13.04) |
| `core.ledger` | `loan.view`, `loan.create`, `loan.update`, `loan.reverse`, `loan.export` (M13.05; also the keys of the operation types `borrowing`, `dadan_taken`, `lending` and the schedule type `loan_due`); `owner_money.view`, `owner_money.create`, `owner_money.reverse`, `owner_money.export`, `inter_business.view`, `inter_business.create`, `inter_business.reverse`, `inter_business.export` (M13.09; all `owner_only`) |
| `core.ledger` | `profit.view`, `profit.export` (M13.06; also used by M33.02, which declares no key) |

| Key | Owner | Manager | Data entry | Viewer |
|---|---|---|---|---|
| `core.sales.sale.view` | ✓ | ✓ | ✓ | ✓ |
| `core.sales.sale.create` (existing) | ✓ | ✓ | ✓ | — |
| `core.sales.sale.reverse` (existing) | ✓ | ✓ | — | — |
| `core.sales.sale.export` | ✓ | ✓ | ✓ | ✓ |
| `core.sales.collection.view` | ✓ | ✓ | ✓ | ✓ |
| `core.sales.collection.create` (existing) | ✓ | ✓ | ✓ | — |
| `core.sales.collection.reverse` | ✓ | ✓ | — | — |
| `core.sales.collection.export` | ✓ | ✓ | ✓ | ✓ |
| `core.sales.sale_return.create` | ✓ | ✓ | — | — |
| `core.sales.sale_return.reverse` | ✓ | ✓ | — | — |
| `core.sales.memo.share` | ✓ | ✓ | ✓ | — |
| `core.ledger.payment_account.create` | ✓ | ✓ | — | — |
| `core.ledger.payment_account.update` | ✓ | — | — | — |
| `core.ledger.cashbook.create` | ✓ | ✓ | — | — |
| `core.ledger.cashbook.reverse` | ✓ | ✓ | — | — |
| `core.ledger.cashbook.export` | ✓ | ✓ | — | ✓ |
| `core.ledger.opening.view` | ✓ | ✓ | — | ✓ |
| `core.ledger.opening.create` | ✓ | ✓ | — | — |
| `core.ledger.opening.reverse` | ✓ | ✓ | — | — |
| `core.ledger.transfer.view` | ✓ | ✓ | — | ✓ |
| `core.ledger.transfer.create` | ✓ | ✓ | — | — |
| `core.ledger.transfer.reverse` | ✓ | ✓ | — | — |
| `core.ledger.voucher.export` | ✓ | ✓ | — | ✓ |
| `core.ledger.voucher.approve` | ✓ (owner only) | — | — | — |
| `core.ledger.expense.view` | ✓ | ✓ | ✓ | ✓ |
| `core.ledger.expense.create` (existing: Part 1, Part 2a) | ✓ | ✓ | ✓ | — |
| `core.ledger.expense.reverse` | ✓ | ✓ | — | — |
| `core.ledger.expense.export` | ✓ | ✓ | — | ✓ |
| `core.ledger.income.view` | ✓ | ✓ | ✓ | ✓ |
| `core.ledger.income.create` | ✓ | ✓ | ✓ | — |
| `core.ledger.income.reverse` | ✓ | ✓ | — | — |
| `core.ledger.income.export` | ✓ | ✓ | — | ✓ |
| `core.ledger.dues.view` | ✓ | ✓ | — | ✓ |
| `core.ledger.dues.export` | ✓ | ✓ | — | ✓ |
| `core.ledger.loan.view` | ✓ | ✓ | — | ✓ |
| `core.ledger.loan.create` | ✓ | ✓ | — | — |
| `core.ledger.loan.update` | ✓ | ✓ | — | — |
| `core.ledger.loan.reverse` | ✓ | ✓ | — | — |
| `core.ledger.loan.export` | ✓ | ✓ | — | ✓ |
| `core.ledger.owner_money.view`, `.create` (existing: Part 2a), `.reverse`, `.export` | ✓ (owner only) | — | — | — |
| `core.ledger.inter_business.view`, `.create`, `.reverse`, `.export` | ✓ (owner only) | — | — | — |
| `core.ledger.profit.view` | ✓ | ✓ | — | ✓ |
| `core.ledger.profit.export` | ✓ | ✓ | — | ✓ |

- Data entry has X on the §2.3 Sales row, so it gets the export keys; returns follow R (Owner, Manager), as PG-A41 already shows; Viewer does not send memos to buyers (M12.04 item 7). Cost and margin on the sale form also need `core.ledger.ledger.view`; the দাদন set-off also needs `core.ledger.loan.create` (M13.05).

- Balances, the cashbook and cash counts are read with the existing `core.ledger.ledger.view`. Pickers use `core.ledger.account.view` (Part 2b).

- Existing keys used: `core.report.summary.view` (M01.04, combined view), `core.ledger.ledger.view` (Part 2b, drill-down and offline figures), `agri.farm.plot.view`, `agri.farm.lease.view`, `agri.labor.machine.view`, `core.inventory.stock.view` (asset types, M33.01, Part 3b).

### Page list additions and changes (§4.3)

| Page | Change |
|---|---|
| PG-A39 | Buyer with due, advance and দাদন shown; per line store, lot (default pick, automatic split) and the crop cycle read-only from the lot; "প্রতি মণে কেজি" on মণ lines [OI-114]; cost and margin only with `core.ledger.ledger.view`; discount; collapsed section "আমার খরচ (ক্রেতা দেখবে না)" for selling costs; money part with several accounts and "দাদন থেকে কাটা"; "সংরক্ষণ ও মেমো" (M12.01) Also: The sale form shows "দাদন থেকে কাটা" with MSG-M13.05-10 when the customer has an active দাদন and the user holds `core.ledger.loan.create` (rule in M13.05, form in M12.01) |
| PG-A40 | Due filled in from `party_balance` (marked "আনুমানিক" with unsent entries); split across accounts; confirmation above the due; opened from PG-A38 and PG-A53 (M12.02) |
| PG-A41 | Original sale picker; lines with sold, returned and returnable quantities; store; reason; refund or credit with the due preview (M12.03) |
| PG-A42 | Preview; image or PDF; language; "শেয়ার" through the phone's share menu; stamp on reversed vouchers; pages of 25 lines (M12.04) |
| PG-A47 | Detail of a sale adds "ফেরত নিন" (O M), "মেমো" (O M D) and "ঠিক করুন" (O M); detail of a collection and of a return adds "মেমো" (M12.01 to M12.04) Also: Type chips only for types the user can view; filters for dates, status, party, account, cycle, plot or machine, flags, "অনুমোদন বাকি" and made by; search; totals strip for one type; unsent entries on top with a dot. Detail adds discount, set-off and charge lines, links (activity, original, correction, returns, request), and the ledger effect for holders of `core.ledger.ledger.view` (O M V). ⋮ বাতিল, ঠিক করুন; the owner's approve and reject (M13.12) Also: Filter "খরচ ও আয়" with totals by category; a voucher linked to an activity opens the activity instead of "ঠিক করুন" (M13.03, with M13.12) |
| PG-A61 | New section "মেমো": phone on the memo, footer, show total due (owner, online) (M12.04) |
| PG-W13 | Tabs বিক্রি (list and form), টাকা পেলাম (buyers who owe, largest first), ফেরত; memo download and print (M12.01 to M12.04) |
| PG-A48 | Accounts by kind with balances and the amounts not yet sent; "মোট টাকা"; "নতুন অ্যাকাউন্ট" (online); day cashbook per account and "সব টাকা"; "ক্যাশ মেলান" (online) (M13.02) Also: Lines of owner money and inter-business show "মালিকের লেনদেন" without number or note to non-owners (FR-M13.09-04) |
| PG-A49 | From, to, amount, charge and "চার্জ কোথা থেকে কাটা হলো", date, note, receipt photo; below-zero warning; a link to owner money for the owner's other business (M13.08) |
| PG-A50 | Roles O → O M. Steps তারিখ → টাকা → পক্ষ → মজুদ → ঋণ → মিলিয়ে দেখুন, with "হিসাবডালিতে আছে" and "আসলে কত" on each row; "মজুদ" opens M09.01 and "ঋণ" opens the loan form of M13.05 ("আগে থেকে চলছে") (M13.08) |
| PG-W16 | The PG-A47 filters and detail as a table; Excel and CSV export with `core.ledger.voucher.export`; the owner's approval queue (M13.12) |
| PG-W17 | Range cashbook with PDF and Excel export; transfer form; cash count (M13.02, M13.08) Also: Adds the PG-A53 table with the open items of a party and CSV or PDF export (M13.04) |
| PG-W21 | "শুরুর হিসাব" opens the PG-A50 wizard (M13.08) |
| PG-A46 | Also opened from "লেনদেন" → "+ আয়", from "খরচ লিখুন" and "আয় লিখুন" on PG-A19, PG-A22 and PG-A28, and from "টাকা দিন" on a lease occurrence or NTF-18; several category lines ("আরও খাত"); per-line cycle and asset ("প্রতি খাতে আলাদা"); split payment over two accounts; hints for categories that have their own form (M13.03) |
| PG-A53 | Totals পাবো and দেবো with an age bar; tabs সব, ক্রেতা, বিক্রেতা, শ্রমিক, ঋণ ও দাদন; as-of date; age chips; row actions; "তাগাদা পাঠান"; weekly summary setting for the owner (M13.04) |
| PG-W15 | Table of expenses and incomes with filters, totals by category and CSV or PDF export (M13.03) |
| PG-A51 | Tabs "নেওয়া ঋণ", "দাদন", "দেওয়া ঋণ" with a total each; row chips for the next instalment and "তারিখ পার"; "নতুন" opens the loan form with the instalment plan and "আগে থেকে চলছে" (M13.05). Roles O M → O M V (V read only), because §2.3 gives Viewer V X on loans |
| PG-A72 | New: ঋণের বিস্তারিত ও কিস্তি / Loan detail and instalments · roles O M V · M13.05 · offline Yes. Terms, statement with the balance after each line, instalments, actions "কিস্তি দিলাম" or "ফেরত পেলাম", "আরও নিলাম" or "আরও দিলাম", "ফসল দিয়ে শোধ" (দাদন), "শর্ত বদলান", reverse a line |
| PG-A52 | Type "অন্য ব্যবসায় পাঠানো" is online only and lists only businesses the user owns; the list shows the year's owner totals and the net sent to each other business (M13.09) |
| PG-W18 | Adds the loan detail of PG-A72 with print and Excel export of a loan's statement, and the inter-business list |
| PG-A14 | "সব ব্যবসা মিলিয়ে" adds a period chooser (এই মাস, এই মৌসুম, এই অর্থবছর, নিজে বাছুন), income, expense and profit per business, the total row "নিজের ব্যবসা মিলিয়ে" over owned businesses only, and the inter-business check line (M13.06) |
| PG-A19 | Section "লাভ-ক্ষতি" (with `core.ledger.profit.view`): period chips, cards, one row per crop cycle plus "জমির নিজের আয়-খরচ", per শতাংশ, rent check on leased plots, landlord's share on borga plots (M33.02) |
| PG-A22 | Cards "বিক্রি" and "লাভ এ পর্যন্ত" with the stock note, from the M13.06 service (with `core.ledger.profit.view`) |
| PG-A28 | Machine detail section "আয়-খরচ": income, costs by account, profit, hours, per-hour figures (M33.02) |
| PG-A35 | Store detail section "খরচ" for lines carrying the store asset (M33.02) |
| PG-A55 | Splits পুরো ব্যবসা · ফসলের চক্র · জমি · যন্ত্র · গুদাম (branch only with more than one branch); views "সহজ" and "খাত অনুযায়ী"; drill-down to lines with `core.ledger.ledger.view`; offline only for users with `core.ledger.ledger.view` and within the downloaded 400 days (M13.06) |
| PG-W02 | Business picker shows the same combined figures as PG-A14 |
| PG-W04, PG-W09 | Sortable column "লাভ (এই অর্থবছর)" on the plot and machine tables (M33.02) |
| PG-W19 | Tab "লাভ-ক্ষতি" with the PG-A55 splits and views, Excel and PDF export (M13.06) |

### Notification IDs reserved (full specification in Part 6 §7)

| ID | Event | Channel | Sub-modules |
|---|---|---|---|
| — | None in M12. Shortages use MSG-M09.02-05 and late postings MSG-M13.11-01 with the owner notice of BR-POST-08 | — | — |
| NTF-24 | Reversal approval: a member asked to reverse or correct a voucher (to the owner, MSG-M13.12-19); the owner approved or rejected it (to the requester, MSG-M13.12-20, MSG-M13.12-21) | In-app with number, amount and reason; push without amounts; group `team` | M13.12, M22.02 |
| NTF-25 | Weekly dues summary on the business's `dues_summary_weekday` at `dues.summary_hour`; not sent when both totals are ৳0.00 | In-app with the totals and push without amounts, holders of `core.ledger.dues.view`; group `reminders` | M13.04, M22.02 |
| NTF-26 | Loan instalment to collect is due (a `loan_due` occurrence of a `lending` loan, from `remind_before_days` to the due date) | In-app with party and amount; push with a count only; group `reminders`; holders of `core.ledger.loan.create` | M13.05, M41.03, M22.02 |
| NTF-18 (scope) | Now also: loan or দাদন instalment to pay (`loan_due` of `borrowing` and `dadan_taken`), audience holders of `core.ledger.loan.create` | Unchanged | M13.05 |

### Corrections made to Parts 1, 2a, 2b, 3a and 3b

Folded into the earlier parts in v0.2; see the correction history (Part 6c, Appendix B, which keeps every row with its fold status).

## New open issues in this part

| OI | Question | Why it matters | Blocks | Options and recommendation | Decision owner | Needed before | Source |
|---|---|---|---|---|---|---|---|
| OI-111 | How is a deduction the buyer keeps from the price recorded: আড়তদারি commission, market toll (খাজনা), labour at the আড়ত? | Recorded as discount it lowers crop sales; recorded as a selling cost it keeps sales at the market price and shows the cost; the crop's profit is the same, but the sales figure, the comparison with market prices and any later tax view differ | M12.01 (BR-M12.01-04), M13.06 | (a) discount (R1 now); (b) a charge "কেটে রাখল" posted Dr 5290 / Cr 1100 against the buyer, which needs a charge line paid from the buyer's due instead of a payment account (M13.12); (c) typed as a lower rate. Recommend (a) in R1 and ask the accountant whether (b) is needed for R2 traders [UNVERIFIED local practice] | Accountant, product owner | MS3 build | M12.01 |
| OI-112 | How is a part of a due that the farm forgives ("ছাড়") recorded? | Small remainders (৳৫০ of ৳২,০০০) stay on buyers forever and spoil the dues list; a free-form write-off could hide theft | M12.02 (FR-M12.02-08), M13.04 | (a) a collection may carry a "ছাড়" `account` line on 4900, Owner and Manager only (changes the line kinds of `collection` in Part 1 §5.6); (b) a write-off document in M13.04 used for every due; (c) not in R1. Recommend (b) if M13.04 adds a write-off for all dues, else (a) with an amount limit | Accountant, product owner | MS3 build | M12.02 |
| OI-113 | How are Bangla memos rendered reliably, and does a memo need any legal wording or tax fields? | Some PDF libraries break Bangla joined letters (যুক্তাক্ষর); a wrong memo is a trust problem. Farmers selling their own produce may not need any tax document, but traders in R2 might [UNVERIFIED legal] | M12.04 (FR-M12.04-02, -03) | Rendering: image-based memo on the phone, headless browser on the server, with a spike before MS3 on 5 low-end phones. Content: R1 memo titled "বিক্রির মেমো" with no tax fields and no claim to be a tax invoice. Recommend both, and a legal check before R2 shops | Product owner, tech lead, legal adviser | MS3 build | M12.04 |
| OI-114 | Do buyers in the pilot area take more than 40 kg for a মণ of paddy (ঢলতা), and how much? | The stock leaving and the cost of sale depend on the real weight, while the price is agreed per মণ; without a way to record it, stock drifts and the cost per মণ looks wrong | M12.01 (BR-M12.01-03, `kg_per_maund`), M09.02 | (a) a per-line "প্রতি মণে কেজি" from 40 to `sales.kg_per_maund_max` (stored in `factor`); (b) enter kg sold and a rate per 40-kg মণ; (c) nothing, and the user corrects stock by counts. Recommend (a) after a field check in `<pilot upazila>` [UNVERIFIED local practice] | Product owner, field team | MS3 build | M12.01 |
| OI-115 | When "বাতিলে মালিকের অনুমোদন" is on, which reversals need the owner's approval? | A manager could cancel an activity, which reverses its linked voucher, without approval; approving every cancel could slow farm work | M13.12, M41.02, M07.02, M08.01 | (a) every reversal and correction by a non-owner, activity cancels and linked-voucher replacements included; (b) voucher reversals and corrections only (M13.12 and the typed reverse and correct routes), activity cancels and edits keep the M41.02 keys; (c) only above an amount the owner sets. Recommend (b) for R1 | Product owner, pilot farmers | MS3 | New |
| OI-116 | How are opening balances entered when the books already hold entries on or before the opening date? | Posting the real figure would count those entries twice; refusing would block a farmer who started with wages and harvests | M13.08, M10.01, M13.02 | (a) post real − book and show both figures; (b) refuse an opening date before the first entry; (c) post the real figure and leave the difference to the owner. Recommend (a) | Accountant (G4), product owner | MS3 | New |
| OI-117 | How is the difference found by a cash count recorded? | Without a posting the cash figure stays wrong; posting to a stock or income account would mix it with other things | M13.02 | (a) new system account 5920 and voucher type `cash_count` (CA), posted only with a reason, the user may only record it; (b) reuse 5910 Stock count difference; (c) 5290 Other expenses when short, 4090 Other income when over; (d) record only, never post. Recommend (a) | Accountant (G4) | MS3 | New |
| OI-118 | May a payment account go below zero? | Offline phones cannot know the true balance; refusing would block real payments from money not yet entered, allowing it hides missing receipts | M13.02, M13.08, M13.12 | (a) warn in the app, never refuse, show it in red; (b) refuse online, accept through sync; (c) refuse cash and wallets, allow a bank overdraft. Recommend (a) | Product owner, accountant | MS3 | New |
| OI-119 | Should a party's opening balance carry the date each old amount first fell due, so that its age is true? | Old dues (বাকি) from before the app are common; aged from the opening date they look new and never reach "৯০ দিনের বেশি", which hides the riskiest dues | M13.04, M10.01, M13.08 | (a) Age from the opening date with the tag MSG-M13.04-09 (R1 now). (b) A column `voucher_lines.due_since date NULL` on opening party lines (≤ the voucher date), used by ageing. (c) One opening line per old bill with its own date. Recommend (b): one optional date per party line, easy to enter | Product owner with the accountant | MS3 build of M10.01 and M13.08 | M13.04 (BR-M13.04-08) |
| OI-120 | How is a refund of an earlier expense recorded when the original is in a locked period? | Entering it as income (4090) keeps the closed period but shows the farm "earning" money and leaves the category's cost too high | M13.03 | (a) Income 4090 with the same tags and the note "খরচ ফেরত" (R1 now). (b) A negative line on the original category in a new expense. (c) A `refund` voucher type that credits the category. Recommend (a) for R1 and (c) if pilots show frequent refunds | Accountant (gate G4) | G4 sign-off of the posting rules | M13.03 (BR-M13.03-12) |
| OI-121 | Should R1 let the farmer settle what a party owes against what the farm owes the same party (for example a buyer who also sold fertilizer)? | Farmers net such amounts in practice; without a voucher both dues stay open and PG-A53 shows both | M13.04, M13.12, M10.02 | (a) No netting in R1; the farmer records a collection and a payment of the same amount (R1 now). (b) A set-off voucher between two groups of the same party (Dr 2010 / Cr 1100). Recommend (b) in R2 after the M13.12 set-off line is proven | Product owner with the accountant | R2 planning | M13.04 (FR-M13.04-05) |
| OI-122 | Should R1 record a promised payment date on credit sales and purchases, and may the platform send dues reminders to parties by SMS? | Many buyers promise "হাটের দিন দেব"; a reminder on that date is useful, but platform SMS costs money, needs the party's consent and can be misused for harassment [UNVERIFIED legal position] | M13.04, M12.01, M11.01, M22.01 | (a) No promised date; reminders only through the phone's share sheet (R1 now). (b) An optional promised date on the voucher with an in-app reminder to the farmer. (c) Platform SMS to the party. Recommend (a) for R1, (b) in R2; (c) only with legal advice and a consent design | Product owner; legal advice for (c) | R2 planning | M13.04 (FR-M13.04-08) |
| OI-123 | How is দাদন really given and settled in the pilot area: a fixed price per মণ agreed in advance, the market price at delivery minus a cut, a fixed quantity of crop, or cash with an extra amount? May it be settled partly in cash, and should the app show the hidden cost (market price minus agreed price) when the crop is delivered? [UNVERIFIED] | The set-off sale posts at the agreed price, so income and crop profit are lower than at market price; showing the gap helps the farmer compare দাদন with a loan, but the market price must come from somewhere | M13.05, M12.01 | (a) R1 as specified: agreed price as the default sale rate, set-off with a sale, the rest in cash or still owed; no market comparison; (b) add an optional "আজকের বাজারদর" on the settling sale and show the gap on the loan detail, information only. Recommend (a) for the build and (b) after field interviews confirm the practice | Product owner; field check in the pilot | Build of M13.05 in MS3 | New |
| OI-124 | How are NGO and সমিতি instalments (কিস্তি) made up in the pilot area: principal plus a flat service charge, a declining-balance charge, compulsory savings, insurance or form fees? Should R1 compute interest due or only record what is paid? [UNVERIFIED] | Splitting an instalment wrongly moves money between principal (balance) and 5210 (cost); compulsory savings are an asset of the farmer, not a repayment | M13.05 | (a) R1: interest recorded when paid, split typed by the user with the previous split as default, savings recorded as a transfer to a savings account; (b) add a flat or declining-balance calculator per loan. Recommend (a), collect real loan cards in the pilot, add (b) in R2 if the splits are regular | Accountant (G4), product owner | MS3 | New |
| OI-125 | Should interest on a loan taken for one crop be part of that crop's cost, and how is a loan given that will never be repaid written off? | With the loan's own `operation_id`, interest lowers the farm's profit but no crop's; without a write-off voucher, a lost loan stays on 1120 as an asset | M13.05, M13.06, M13.07 | (a) R1: interest is a farm finance cost only, no write-off (as specified); (b) let the user tag interest to one cycle on the repayment line (production cost by BR-M13.07-06); (c) add a `loan_write_off` voucher (Dr 5290 or a new bad-debt heading / Cr 1120, owner only). Recommend (a) in R1, (b) and (c) after the accountant decides | Accountant (G4) | MS3 | New |
| OI-126 | How is an inter-business transfer made atomic when each transaction is meant to carry one business context (FR-M02.04-05)? | Two businesses must change together; if one side fails the owner's books disagree, and the combined view shows money that left one business but never arrived | M13.09, M02.04 | (a) one database transaction that sets the context to each business in turn, inside one service only (recommended; simple and atomic; needs an architecture test that no other code does it); (b) two transactions with a pending pair and an automatic reversal of the first side if the second fails; (c) a database function with a security-definer role. Keep the transfer online only in R1 | Tech lead, security reviewer | Build of M13.09 in MS3 | New |
| OI-127 | Should the combined view's total add only the businesses the user owns, or every business whose figures the user may see? | A manager of a relative's farm would otherwise see that farm's profit added to their own | M13.06, M01.04 (PG-A14) | (a) Owned businesses only, others shown in their own rows (recommended); (b) all shown businesses, as Part 2a wrote | Product owner | MS3 | M13.06 "personal combined view" |
| OI-128 | Should sales and purchases between two businesses of the same owner be removed from the combined view? | Seedlings sold by "রহিম নার্সারি" to "রহিম খামার" count as nursery income and later as farm cost; the combined profit then includes an internal margin | M13.06, M13.09 | (a) No removal in R1; money between own businesses goes through M13.09 (equity), and a note explains goods sold between them (recommended); (b) mark parties that are the owner's other business and remove those lines (needs M10.03 and accountant rules) | Accountant, product owner | MS3 | New |
| OI-129 | How should a leased plot's profit treat rent paid before the business started using HisabDali, or rent paid in one year for a lease that spans two fiscal years? | Without the rent, a leased plot looks better than an own plot; posting it back in a locked period is not allowed | M33.02, M13.03, M13.08, OI-76 | (a) Show the rent check only, never change profit (recommended for R1); (b) let the owner enter such rent as an opening prepaid amount (needs a prepaid account and an accountant rule); (c) spread the agreed rent over the lease days in reports only | Accountant, product owner | MS3 | M05.03 sample (rent paid before the app) |
| OI-130 | What is the "shop" view of M13.06 in R1 and R2: a separate business of type `shop`, or a branch (shop) of one business? | R1 has one branch per business; the module list names "shop" beside business, asset and crop cycle | M13.06, M23 (R2), M31.02 | (a) R1: none; R2: a `shop` business shows its business profit, and a business with several shops splits by branch (recommended); (b) a shop as an asset of type `store` | Product owner | Before R2 | Module list M13.06 |

---

End of Part 4. Reply "continue" for Part 5: §3 features for MS4 (M01.07, M23.01, M23.02, M23.03, M23.04, M23.06, M24.04, M24.10, M26.02, M26.03, M26.07, M26.08, M36.01, M36.02, M36.07, M36.08).
