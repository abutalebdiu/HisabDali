# Software Requirements Specification

## HisabDali (হিসাবডালি) — Release 1 (SME Core, Agriculture, AI entry beta)

### Part 4a of 6 — §3 Features for MS3: input use, wage advances, lots and other use of crop, stock lots and alerts, parties and purchase

| Item | Value |
|---|---|
| Document | SRS-R1, Part 4a of 6 |
| Version | 0.3, draft for review (corrections folded in v0.2, fold-review fixes in v0.3; see the version history in Part 1) |
| Date | 12 December 2026 (v0.1: 9 December 2026) |
| Builds on | [Part 1](SRS_R1_Part1.md) (conventions §3.0, roles §2, pages §4, data dictionary §5, OI-01 to OI-31), [Part 2a](SRS_R1_Part2a.md) (M01–M04, OI-32 to OI-48), [Part 2b](SRS_R1_Part2b.md) (MS1 core, OI-49 to OI-61), [Part 3a](SRS_R1_Part3a.md) (MS2 shared core, OI-62 to OI-72) and [Part 3b](SRS_R1_Part3b.md) (MS2 agriculture, OI-73 to OI-91) |
| Next part | [Part 4b](SRS_R1_Part4b.md): the rest of MS3 (M12 Sales, the MS3 part of M13 Accounting, M25.04, M33.02) |
| Status | Draft. Nothing here is approved until the product owner signs it off (OI-02). |

---

## Coverage of this part

MS3 has 29 sub-modules. They are split at module boundaries: this part covers 15 and Part 4b the other 14. Both parts were written and checked together; Part 4b uses the data dictionary additions of this part.

| Module | Sub-modules in this part | Count | Left for Part 4b |
|---|---|---|---|
| M06 Crop Cycle & Activity | M06.03 input use from stock | 1 | — |
| M07 Labor & Machinery | M07.03 advances and unpaid wages | 1 | — |
| M08 Harvest | M08.02 lots, M08.04 yield and crop-wise cost, M08.05 other use of crop | 3 | — |
| M09 Inventory | M09.03 batch/lot and expiry, M09.04 low-stock alert | 2 | — |
| M10 Party | M10.01, M10.02, M10.03, M10.04 | 4 | — |
| M11 Purchase | M11.01, M11.02, M11.03, M11.04 | 4 | — |
| **Total** | | **15** | M12 (4), M13 (8), M25.04 (1), M33.02 (1) = 14 |

Together with Part 4b: 29 of 29 MS3 sub-modules.

## How to read a feature

Same as Parts 2a to 3b. Every feature starts with one header line: **ID · name · milestone · layer · owning module (key) · depends on · tables and entity types used**, followed by the 13 items in this order:

1. Description and user story · 2. Input fields · 3. Workflow and functional requirements · 4. Business rules · 5. Ledger and stock effect · 6. Status flow · 7. Permissions · 8. Messages · 9. Edge cases · 10. API · 11. Audit events · 12. AI · 13. Acceptance criteria

| Item | Meaning |
|---|---|
| API paths | Relative to `/api/v1`, under `/businesses/{b}/…`. Responses use the §3.0.2 envelope; samples show only `data`. `→` is the request body, `←` the response status and body. IDs are shortened with `…`. |
| Offline | "Offline: Y" means the field can be created or edited on the phone without internet and is sent by sync (§3.0.6, M25.05). |
| List responses | Samples of list endpoints show `items`, `totals` and `next_cursor` in one object for easy reading. On the wire `items` is the `data` array, and `totals` and `next_cursor` are in `meta` (§3.0.2); paging uses `limit` and `cursor`; filters use the §3.0 form `filter[name]=value`. |
| Money documents | Every money document is a voucher of the universal voucher engine (M13.12, Part 4b): one table, typed by `voucher_type`, amounts computed on the server, created through `POST /businesses/{b}/vouchers` or the typed route the type names, reversed through `POST /businesses/{b}/vouchers/{id}/reverse` and corrected ("ঠিক করুন" = reversal + new voucher) through `POST /businesses/{b}/vouchers/{id}/correct` or the type's own correct route. A client that sends a computed amount gets `VALIDATION_FAILED` with rule `server_computed`. |
| Generic engines | Features here reuse the engines of Parts 3a, 3b and 4b and do not repeat them: stock and costing (M09.01–02, M13.07), vouchers and posting (M13.12, M13.11), operations and activities (M41), forms (M31.07), duplicate checks (M25.03), conflicts (M25.04) and notifications (M22.02). A feature states only what is its own and names the engine rule it relies on. |
| Sample data | Names, numbers and amounts are samples, chosen for easy arithmetic; prices are not market prices and quantities per area are not real yields. The pilot upazila is open (OI-26) and written `<pilot upazila>`. The product name is HisabDali (হিসাবডালি). Template variable `{app}` uses the message locale (§7.1). Local practice (দাদন, NGO instalments, market charges) and legal points are marked [UNVERIFIED] until checked. |
| Storyline and what-if | Samples that belong to the December 2026 storyline below follow its balances exactly. Every other sample is marked "what-if": it states its own starting balances and nothing in the storyline depends on it. |
| Posting examples | Every money example balances and shows the debit and credit totals. Account codes are from the farm chart in Part 1 §5.6, which is [PROPOSED-G4]. Every posting rule waits for the accountant's approval (OI-04, gate G4). |
| NTF IDs | Notification IDs reserved here are specified fully in Part 6 §7 under the same IDs. |

Settings marked [PROPOSED] are stored in `platform_settings` so an admin can change them without a release (M24.01). Every change is audited.

### Sample farm used in the examples

| Item | Sample |
|---|---|
| Business and people | Business "রহিম খামার" (`…f001`; owner রহিম, manager সেলিম); রহিম's phone K7Q2, সেলিম's phone M3XR, web SRV0; fiscal year 2026–27 (`26` in numbers); lock date 30/11/2026, set on 07/12/2026. Second business of the same owner: "রহিম নার্সারি" (`…f004`, type `farm`) |
| Plots | As in Part 3b: PL-001 "উত্তরের জমি" own 33 শতাংশ · PL-002 "পুকুর পাড়ের জমি" 40 শতাংশ, lease from করিম মিয়া · PL-003 "নদীর ধারের জমি" borga from হাসান আলী, 50% · PL-004 "বাড়ির পেছনের জমি" own 66 শতাংশ · PL-005 "বিলের জমি" lease from আবুল কাশেম |
| Crop cycles | CC-26-K7Q2-0003 Aman on PL-001 (ব্রি ধান ৪৯; completed 05/12/2026) · CC-26-K7Q2-0005 borga Aman on PL-003 (বিনা ধান ৭) · CC-26-K7Q2-0007 potato on PL-002 · CC-26-K7Q2-0010 সরিষা and CC-26-K7Q2-0011 মসুর ডাল on PL-001 · CC-26-K7Q2-0012 "বোরো ২০২৭ – বাড়ির পেছনের জমি" (PL-004, ব্রি ধান ২৮, seedbed 20/12/2026) |
| Parties | Workers জলিল (`…p11`), কালাম (`…p13`), আমেনা (`…p15`) · করিম মিয়া (`…p12`, landlord of PL-002 and customer) · হাসান আলী (`…p45`, borga landlord) · মতিন (`…p33`, hires MC-001, buys খড়, borrows) · বাবুল (`…p61`, tractor hired in) · জামাল (`…p20`, fertilizer and seed shop) · বশির (`…p30`, trader who gave দাদন) · গ্রাম সমিতি (`…p31`, lender) · মজিদ (`…p81`, pump owner) · নাসির (`…p51`) and সোহেল (`…p25`, customers with opening dues) · বাদল (`…p53`) and হারুন (`…p26`, suppliers with opening dues) |
| Machine and stores | MC-001 power tiller, own · stores "বাড়ি" (`…s01`, main), "হাটের গুদাম" (`…s02`, rented), "মাঠ" (field) |
| Harvest lots | LT-26-K7Q2-0001 ব্রি ধান ৪৯ of HV-26-K7Q2-0001 (1,600 kg, "বাড়ি") · LT-26-K7Q2-0002 বিনা ধান ৭ and LT-26-K7Q2-0003 খড় of HV-26-K7Q2-0002 · LT-26-K7Q2-0004 ব্রি ধান ৪৯ and LT-26-K7Q2-0005 খড় of HV-26-K7Q2-0003, kept by its correction HV-26-SRV0-0001 · LT-26-SRV0-0001 split off LT-26-K7Q2-0004 on 12/12/2026 |

### December 2026 storyline

These are the only storyline money and stock events of December 2026 used across Parts 4a and 4b. Day views, cash counts, dues lists, statements and profit figures are computed from them, plus the events of Parts 2b to 3b before 01/12/2026.

Cash 1010 (real balance at the end of 30/11/2026: ৳10,000.00, M13.08):

| Date | Event | Effect | Balance |
|---|---|---|---|
| end 30/11 | Opening (M13.08, real figure) | +10,000.00 | 10,000.00 |
| 05/12 | IN-26-K7Q2-0001, মতিন hires MC-001 (Part 3b) | +1,000.00 | 11,000.00 |
| 09/12 | SL-26-K7Q2-0042, cash part (M12.01) | +4,000.00 | 15,000.00 |
| 09/12 | EX-26-K7Q2-0003, মজিদ's water, paid part (M13.03) | −500.00 | 14,500.00 |
| 09/12 | Reversal of EX-26-K7Q2-0003 and EX-26-SRV0-0003 (made 10/12, dated 09/12) | +500.00 −500.00 | 14,500.00 |
| 10/12 | TR-26-K7Q2-0001 from বিকাশ (M13.08) | +2,000.00 | 16,500.00 |
| 10/12 | PU-26-K7Q2-0001 paid (M11.01) | −2,000.00 | 14,500.00 |
| 10/12 | IN-26-K7Q2-0002, old sacks (M13.03) | +300.00 | 14,800.00 |
| 10/12 | LR-26-K7Q2-0001, loan from গ্রাম সমিতি ৳30,000.00 less ৳300.00 fee (M13.05) | +29,700.00 | 44,500.00 |
| 11/12 | OC-26-K7Q2-0001 (M13.09) | +5,000.00 | 49,500.00 |
| 12/12 | SL-26-K7Q2-0043, খড় to মতিন, and its van charge (M12.01) | +1,900.00 −150.00 | 51,250.00 |
| 12/12 | EX-26-K7Q2-0004, diesel for MC-001 (M13.03) | −550.00 | 50,700.00 |
| 13/12 | LG-26-K7Q2-0001, loan to মতিন (M13.05) | −8,000.00 | 42,700.00 |
| 14/12 | PU-26-K7Q2-0002, ৳1,350.00 + van ৳84.00 (M11.01) | −1,434.00 | 41,266.00 |
| 14/12 | OD-26-K7Q2-0001 (M13.09) | −3,000.00 | 38,266.00 |
| 15/12 | CL-26-K7Q2-0016 from মতিন (M12.02) | +500.00 | 38,766.00 |
| 19/12 | WA-26-K7Q2-0001 to কালাম (M07.03) | −1,000.00 | 37,766.00 |
| 20/12 | IB-26-K7Q2-0001 to "রহিম নার্সারি" (M13.09) | −10,000.00 | 27,766.00 |
| 24/12 | WP-26-K7Q2-0005 and WA-26-K7Q2-0002 to জলিল (M07.03) | −1,000.00 | 26,766.00 |
| 25/12 | WP-26-K7Q2-0006 to কালাম, cash part (M07.03) | −200.00 | 26,566.00 |
| 28/12 | LC-26-K7Q2-0001 and IN-26-K7Q2-0004 from মতিন (M13.05) | +3,200.00 | 29,766.00 |
| 28/12 | IB-26-K7Q2-0002 from "রহিম নার্সারি" (M13.09) | +4,000.00 | 33,766.00 |

বিকাশ 1030: ৳5,000.00 at the end of 30/11 → 10/12 TR-26-K7Q2-0001 −৳2,037.00 (৳2,000.00 + charge ৳37.00) → ৳2,963.00 → 14/12 CL-26-K7Q2-0015 +৳1,500.00 → ৳4,463.00 → 18/12 EX-26-K7Q2-0005 −৳1,350.00 and WP-26-K7Q2-0004 −৳1,500.00 → ৳1,613.00 → 20/12 SP-26-K7Q2-0001 −৳1,550.00 → ৳63.00. Bank 1021: ৳25,000.00 (opening), no December movement.

Stock (moving average, M13.07):

| Item | Movements | After |
|---|---|---|
| ব্রি ধান ৪৯ (average ৳15.2400) | 1,700.000 kg ৳25,908.00 on 09/12 → SL-26-K7Q2-0042 −200 kg (LT-0001) → OU-26-K7Q2-0002 seed kept −40 kg (LT-0004, 10/12) → split (12/12, no change) → OU-26-K7Q2-0003 own use −80 kg (LT-SRV0-0001, 14/12) → SL-26-K7Q2-0044 −400 kg (LT-0001, 16/12) | 980.000 kg, ৳14,935.20; LT-26-K7Q2-0001 holds 200 kg |
| খড় of CC-26-K7Q2-0003 (LT-26-K7Q2-0005, ৳0.00) | 1,500 kg → SL-26-K7Q2-0043 −500 kg (12/12) | 1,000 kg |
| বিনা ধান ৭ (LT-26-K7Q2-0002) | 1,200 kg → OU-26-K7Q2-0001 landlord's share −600 kg at ৳13.0000 (09/12) | 600 kg, ৳7,800.00 |
| ইউরিয়া (no lots) | 100 kg ৳2,700.00 → PU-26-K7Q2-0001 +100 kg at ৳28.0000 (10/12) → IU-26-K7Q2-0001 −20 kg (15/12) | 180 kg, ৳4,950.00 (৳27.5000) |
| ম্যালাথিয়ন (lot MX-2611) | +2.000 litre ৳1,000.00 (10/12) → PR-26-K7Q2-0001 −0.500 litre (12/12) | 1.500 litre, ৳750.00 |
| ব্রি ধান ৪৯ (বীজ) | OU-26-K7Q2-0002 +40 kg (10/12) | 40 kg, ৳609.60 |
| ব্রি ধান ২৮ ("লট ছাড়া") | balance after Part 3a's damage and count → seedbed of CC-26-K7Q2-0012 −10 kg at ৳30.0000 (20/12) | not sold in the storyline |

Party balances on 21/12/2026 (+ they owe রহিম, − রহিম owes them): করিম মিয়া 1100 +৳500.00 · মতিন 1100 +৳400.00 and 1120 +৳8,000.00 (+৳5,000.00 after 28/12) · নাসির 1100 +৳3,500.00 · সোহেল 1100 +৳3,000.00 · বাবুল 2010 −৳2,200.00 · মজিদ 2010 −৳1,300.00 · জামাল 2010 ৳0.00 · বাদল 2010 −৳1,250.00 · হারুন 2010 −৳1,200.00 · বশির 2110 ৳0.00 (settled 16/12) · গ্রাম সমিতি 2100 −৳30,000.00 · জলিল 2020 −৳600.00 · কালাম 1110 +৳1,000.00 · আমেনা 2020 −৳250.00.

### Postings introduced in this part

All [PROPOSED-G4]; the posting service of the Ledger module writes them (BR-POST-09). M09.03, M09.04, M10.02 to M10.04 and M08.02 (a lot split) post nothing; a harvest's lots are made by the harvest's own posting (`harvest.v1`, Part 3b).

| Rule key | Voucher | Debit | Credit | Dimensions | Feature |
|---|---|---|---|---|---|
| `input_use.v1` | `input_use` IU, linked to a seedbed, sowing, transplanting, irrigation, fertilizer or pesticide activity | 5100, 5110, 5120, 5180, 5190 or 5290 by item category (BR-M13.07-04); 5100 for own crop as seed | 1200, 1210 or 1220 by item type (BR-M13.07-03), at the moving average | Debit: `operation_id` of the cycle and the cycle's plot `asset_id`; credit: none | M06.03 |
| `wage_advance.v1` | `wage_advance` WA | 1110 Advance to workers (worker) | A payment account | 1110 line `party_id` | M07.03 |
| `wage_payment.v2` | `wage_payment` WP | 2020 Wages payable (worker), `total` | The money line's payment account; 1110 (worker) for the set-off | 2020 and 1110 lines `party_id` | M07.03 |
| `advance_return.v1` | `advance_return` AR (new) | A payment account | 1110 Advance to workers (worker) | 1110 line `party_id` | M07.03 |
| `crop_other_use.v1` (`own_use`) | `crop_other_use` OU, movement `own_use_out` | 3020 Owner drawings | 1210 Produce stock, at the moving average | None | M08.05 |
| `crop_other_use.v1` (`seed_kept`) | OU, movements `seed_keep_out` (crop item) and `seed_keep_in` (seed item, same total cost) | 1200 Input stock | 1210 Produce stock | None | M08.05 |
| `crop_other_use.v1` (`landlord_share`) | OU, movement `landlord_share_out` | 5175 Landlord share | 1210 Produce stock | Debit: the voucher's `operation_id` and the cycle's plot `asset_id`; `party_id` on the voucher only | M08.05 |
| `crop_other_use.v1` (`donation`) | OU, movement `donation_out` | 5240 Donation | 1210 Produce stock | Debit: `operation_id` of each movement's lot and that cycle's plot | M08.05 |
| `crop_other_use.v1` (`spoilage`) | OU, movement `damage_out` | 5230 Spoilage | 1210 Produce stock | Debit: as donation | M08.05 |
| `party_merge.v1` | None: source type `party_merge` (`party_merges` row), entry kind `original` | For a debit balance of the source on account A: A with the target's `party_id`. For a credit balance: A with the source's `party_id` | For a debit balance: A with the source's `party_id`. For a credit balance: A with the target's `party_id` | `party_id` only; one pair of lines per party account with a non-zero source balance; dated the merge day | M10.01 |
| (uses) `opening_balance.v1` of M13.08 | `opening_balance` OB, party lines | A line with d > 0 (`side` debit): the party account with `party_id`; 3030 when the net of the lines is negative | A line with d < 0 (`side` credit): the party account with `party_id`; 3030 when the net is positive | `party_id` | M10.01 (rule owned by M13.08; d = real − book, BR-M13.08-04) |
| `purchase.v1` | `purchase` PU | Stocked lines: stock account by item type (1200, 1210, 1220), net amount (`amount − discount_share`, M13.12) + added charge share; non-stock lines: expense account of the item's category (5290 if none), net amount; fixed-asset lines: the `fixed_asset` account (1400…), net amount; charges not added to cost: their `account_id` | Payment lines: their payment accounts; due: 2010 Payable (supplier); charges: `paid_from_account_id` | 2010 `party_id`; non-stock lines `operation_id`, `asset_id` if given; fixed-asset lines `asset_id` | M11.01, M11.04 |
| `supplier_payment.v1` | `supplier_payment` SP | 2010 Payable (supplier), `total` | Payment accounts; 1100 Receivable (same party) for a set-off line | `party_id` on 2010 and 1100 | M11.02 |
| `purchase_return.v1` | `purchase_return` PR | 2010 Payable (supplier) for `due_total`; payment accounts for refunds; 5910 for a positive residual value | Stock account by item type, return value; 5910 for a negative residual value | `party_id` on 2010 | M11.03 |

---

## 3.23 M06 · Crop Cycle & Activity (`agri.crop_cycle`) — MS3 part

| Item | Value |
|---|---|
| Release and milestone | R1 · MS3 (M06.03). M06.01, M06.02 and M06.04 are MS2 (Part 3b). |
| Actors | Owner, Manager, Data entry; Viewer (read only); System (costing, shortage flags, automatic first transition) |
| Depends on | M06.01 and M06.02 (cycles and crop activity types), M41.02 (linked vouchers), M09.01–M09.03 (stores, stock service, lots), M13.07 (average cost, zero-out, shortage revaluation), M13.11 (posting), M13.12 (voucher engine), M25.03 and M25.05 (look-alike check, sync) |
| Tables | `activities`, `vouchers` and `voucher_lines` (type `input_use`), `stock_movements` (`consume_out`), `stock_balances`, `item_costs`, `lots` (read); `ledger_entries` and `ledger_lines` through M13.11 |
| Switch off | As Part 3b §3.20. When `core.inventory` is off (OI-06), the input section is hidden and online saves with inputs return `MODULE_DISABLED`; input use already posted stays in the books, in stock history and in the cycle's cost (FR-M31.04-07) |

Module rules that apply to every feature here: the MS2 rules of Part 3b §3.20 apply unchanged; inputs bought are stock (an asset) and become a crop's cost only when they are used on it, once, at the item's moving average (M13.07); an activity has at most one input-use voucher (FR-M41.02-03), and that voucher is created, replaced and reversed only through its activity, under the activity's keys (Part 3b §3.0 addition "Linked vouchers"); quantities, stores, lots and amounts that post are columns, never JSONB (Plan rule 19); costs are computed only on the server, and the phone shows them as "আনুমানিক" (FR-M13.07-14).

### M06.03 · Input use from stock, automatic stock-out and cost

**M06.03 · Input use from stock, automatic stock-out and cost · MS3 · Agri · M06 (`agri.crop_cycle`) · depends on M06.01, M06.02, M41.02, M09.02, M09.03, M13.07, M13.11, M13.12, M25.03, M25.05 · tables `activities`, `vouchers` and `voucher_lines` (type `input_use`), `stock_movements` (`consume_out`), `stock_balances`, `item_costs`, `lots` (read) · entity types `activity/seedbed`, `activity/sowing`, `activity/transplanting`, `activity/irrigation`, `activity/fertilizer`, `activity/pesticide`, voucher type `input_use`**

**1. Description and user story**

This feature adds the section "মজুদ থেকে যা দিলেন" to the activity form PG-A23 for six crop activity types: seedbed, sowing, transplanting, irrigation, fertilizer and pesticide [PROPOSED, OI-92]. The user names the items taken from stock and how much; the activity's save then also creates one linked `input_use` voucher (IU) that takes the quantity out of the store (`consume_out`) at the item's moving average and charges that cost to the crop cycle, under the expense heading of the item's category. Nothing is typed twice: the fertilizer leaves the stock list and appears in the potato crop's cost in the same transaction. Editing the inputs replaces the voucher; cancelling the activity returns the stock at the cost it left with. Offline use is never refused: if the stock on the server is not enough, the use is kept and shown as a shortage (ঘাটতি) to be counted.

As a farmer, I want to note that I gave 20 kg of ইউরিয়া to the potato field from the sack at home, so that the stock at home goes down and the potato crop carries the cost. Example (sample): on 15/12/2026 রহিম records the fertilizer activity "ইউরিয়া দিন ও মাটি তুলুন" on CC-26-K7Q2-0007 with 20 kg ইউরিয়া from "বাড়ি"; IU-26-K7Q2-0001 takes 20.000 kg at 27.5000 = ৳550.00 into the cycle's fertilizer cost (BR-M06.03-02).

As a manager, I want inputs used in the field without internet to be accepted later even if the purchase was not entered yet, so that the work diary is complete and the shortage is shown for me to fix.

As an owner, I want to see what each crop took from the store, by item and by heading, so that I can compare this season's fertilizer with last season's.

**2. Input fields** (PG-A23, section "মজুদ থেকে যা দিলেন"; the activity's own fields are those of M06.02 and M41.02)

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `inputs[].line_id` | — | uuid | Y per line | Client UUID (FR-ID-01) | Made by the app | Voucher | `voucher_lines.id` | Y |
| `inputs[].item_id` | উপকরণ / Input | picker with the stock balance per store | Y per line | Active item with `track_stock = true`; item type `input`, or `crop` / `crop_variety` only on seedbed, sowing and transplanting (FR-M06.03-05); never a `service` item | Picker opens on the categories of BR-M06.03-03 | — | `voucher_lines.item_id` | Y |
| `inputs[].qty`, `inputs[].unit_id` | কতটুকু / Quantity | quantity + unit | Y per line | 0.001–99,999,999,999.999; a unit of the item with a known factor (base unit, platform conversion, or the item's own বস্তা or প্যাকেট factor, M04.03) | The item's base unit | — | `voucher_lines.qty`, `unit_id`, `factor`, `qty_base` | Y |
| `inputs[].stock_location_id` | কোন গুদাম থেকে / From store | picker | Y per line | Active store of the business | BR-M06.03-04 | — | `voucher_lines.stock_location_id` | Y |
| `inputs[].lot_id` | লট / Lot | picker | Y when the item tracks lots (`items.track_lots`, M09.03) | An open lot of the item with stock in that store; an expired lot only by hand (FR-M06.03-09) | The default lot rule of M09.03 | — | `voucher_lines.lot_id` | Y |
| `input_use` | — | object `{ "id", "number" }` | Y when at least one line exists | Client UUID and number `IU-FY-DEVICE-SEQ` (§3.0.10) | Made by the app | Business | `vouchers.id`, `vouchers.number` | Y |
| (shown) | আনুমানিক খরচ / Estimated cost | read-only money | — | Shown only with `core.ledger.ledger.view` | round₂(qty_base × local average) | — | Not stored by the app; the server writes `voucher_lines.amount` | Y (estimate) |
| (shown) | শতাংশ প্রতি / Per শতাংশ | read-only quantity | — | Shown when the cycle has an area used | qty_base ÷ the cycle's `area_used_dec` (BR-M06.03-10) | — | Not stored | Y |

`amount`, `rate`, `subtotal` and `total` of the voucher are never sent by the client (FR-M06.03-03).

**3. Workflow and functional requirements**

1. The user opens PG-A23 for one of the six types (from the cycle, a task reminder, the calendar or "+"). Under the type's fields the section "মজুদ থেকে যা দিলেন" shows "+ উপকরণ যোগ করুন" and MSG-M06.03-11 as a hint.
2. "+ উপকরণ যোগ করুন" opens the item picker filtered to the categories suggested for the type (BR-M06.03-03), each item with its balance per store from the last pull plus unsent local movements ("আনুমানিক" while some are unsent). "সব উপকরণ" removes the filter.
3. For each line the user picks the item, types the quantity with a unit, and confirms the store and, for lot-tracked items, the lot proposed by the default rule (M09.03). Holders of `core.ledger.ledger.view` see the estimated cost; everyone sees the quantity per শতাংশ.
4. Before saving, the app checks its local data: not enough stock in the store or lot (MSG-M06.03-03), a crop item on a type that cannot take it (MSG-M06.03-05), an item outside the suggested categories (MSG-M06.03-06), the same item twice from one store and lot (MSG-M06.03-12), an expired lot picked by hand (MSG-M06.03-04). Only the crop-item rule blocks; the others warn.
5. Save. Online, the server applies the activity, the `input_use` voucher, the `consume_out` movements (M09.02 `StockService`), the costing (M13.07) and the posting (M13.11) in one transaction (FR-M41.02-02); if any line fails, nothing is saved. Offline, the activity op carries the `inputs` block and the voucher's client ID and number; the server applies it when it arrives.
6. After the save, the cycle detail (PG-A22) shows the inputs under "উপকরণ" and, for holders of `core.ledger.ledger.view`, the cost under its heading.

Edit and cancel follow M41.02. Changing any line's item, quantity, unit, store or lot, or the activity's cycle or date, replaces the voucher with MSG-M41.02-04 first [PROPOSED, OI-70]; removing every line reverses the voucher and keeps the activity. Changing the note, method or photos touches no voucher. Cancel needs a reason and reverses the voucher, so the stock comes back (BR-M06.03-07).

FR-M06.03-01. The input section shall be offered on the activity types `seedbed`, `sowing`, `transplanting`, `irrigation`, `fertilizer` and `pesticide` only (entity type rule `inputs`, data dictionary additions of this part) [PROPOSED, OI-92]; other activity types shall have no input section, and an `inputs` block sent for them shall be refused with `VALIDATION_FAILED` (rule `inputs_not_allowed`).

FR-M06.03-02. An activity saved with at least one input line shall carry one linked `input_use` voucher (FR-M41.02-03) with `activity_id` = the activity, `operation_id` = the activity's cycle, `asset_id` = the cycle's plot, no party, one `item` line per input line, `paid_total` 0.00, posted by rule `input_use.v1` (BR-M06.03-01) in the same transaction as the activity and its `consume_out` movements.

FR-M06.03-03. Each line's `amount` shall be the cost of its movement as returned by `CostingService::costOut` (average, or the whole remaining value when the movement empties the item, BR-M13.07-02); `rate` = round₄(`amount` ÷ `qty`) per entered unit; `subtotal` = `total` = Σ `amount`. A request that carries `amount`, `rate`, `subtotal` or `total` for an input line or the voucher shall be refused with `VALIDATION_FAILED` (rule `server_computed`).

FR-M06.03-04. The debit account of each line shall follow the item's product category (BR-M13.07-04): `seed` 5100, `fertilizer` 5110, `pesticide` 5120, `fuel` 5180, `spare` 5190, `packaging` and `other` 5290, a `crop` or `crop_variety` item 5100, an item without a category 5290; a business category follows its platform root category. The credit account shall follow the item type (BR-M13.07-03): `input` 1200, `crop` and `crop_variety` 1210, `goods` 1220.

FR-M06.03-05. A `crop` or `crop_variety` item shall be accepted only on `seedbed`, `sowing` and `transplanting` (own crop used as seed); on other types it shall be refused with `VALIDATION_FAILED` and MSG-M06.03-05. An item with `track_stock = false` shall be refused with MSG-M06.03-09.

FR-M06.03-06. The picker shall suggest the categories of BR-M06.03-03 for the activity type; an item of another category shall be accepted after the warning MSG-M06.03-06; the heading follows the item's category, never the activity type.

FR-M06.03-07. Online, an input line that would make the balance of its item, store and lot negative shall be refused with `INSUFFICIENT_STOCK` (FR-M09.02-03) listing item, store, lot, balance and requested quantity; the app shows MSG-M06.03-02 with "আগে কেনা লিখুন", which opens the purchase form (M11.01) prefilled with the item, and nothing of the activity is saved.

FR-M06.03-08. An input line arriving through sync shall never be refused for lack of stock (FR-M09.02-04): the movement is stored with `shortage = true`, the voucher is flagged `shortage`, the owner sees MSG-M09.02-05, and the next in-movement of the item revalues the shortage (BR-M13.07-09). For a lot-tracked item, a line whose named lot no longer covers it is first re-picked from the other lots of the item in that store (FR-M09.03-08, flag `lot_repicked`); only what the whole store cannot cover is a shortage on the named lot. Before saving offline the app shows MSG-M06.03-03 when the local balance is not enough and lets the user save.

FR-M06.03-09. For an item that tracks lots, each line shall name one lot. The lot proposed is the one the default rule of M09.03 picks; when the quantity exceeds the balance of that lot in the store, the app shall split the line into two lines, the second on the next lot by the same rule, and show MSG-M06.03-08. An expired lot shall never be proposed; picking one by hand needs the confirmation MSG-M06.03-04.

FR-M06.03-10. The same item from the same store and lot on two lines shall be warned with MSG-M06.03-12, which offers to combine them; the server accepts both lines.

FR-M06.03-11. One activity shall hold at most `input_use.max_lines` (20) input lines; a 21st line shall be refused with MSG-M06.03-13.

FR-M06.03-12. A change to an input line, or to the activity's cycle or date, shall reverse the voucher and post a new one with a new number in one transaction (FR-M41.02-04); online, the stock check of FR-M06.03-07 runs on the net change per item, store and lot, so a decrease never fails. Data entry cannot make this change after the save, because `update_own` stops once a voucher is linked (FR-M41.02-06); MSG-M41.02-08 applies.

FR-M06.03-13. Cancelling the activity shall reverse its voucher in the same transaction (FR-M41.02-05): the movements come back at their original unit costs (BR-M13.07-10), and the reversal entry is dated by BR-POST-04.

FR-M06.03-14. The voucher shall be dated on the activity's date. Online, an activity with input lines dated on or before the lock date shall be refused with `PERIOD_LOCKED` (BR-POST-07), even though the same activity without inputs is accepted (FR-M06.02-11). Through sync it shall be posted on the day after the lock date with `posted_late` (BR-POST-08); the activity, the voucher date and the movements keep the activity's date.

FR-M06.03-15. Online, input use on a cycle in a final status shall be refused with MSG-M41.01-05. Through sync it shall be accepted and flagged `closed_operation` (FR-M41.01-06, OI-72); its cost stays on the cycle as expense, and the owner sees MSG-M06.03-10. Reopening and completing the cycle again recomputes the true-up (FR-M13.07-08).

FR-M06.03-16. Cost figures (line amounts, totals, cost by heading) shall be shown and returned only to holders of `core.ledger.ledger.view` (Part 3b §3.0 addition "Money on operational screens", OI-80); quantities, stores and lots are shown to every user who can see the activity.

FR-M06.03-17. The cycle detail (PG-A22) shall show, on its "উপকরণ" card, each item used with its total quantity over non-cancelled activities, and, with `core.ledger.ledger.view`, the cost by heading; the cycle summary returns them as `inputs_by_item` (addition to the M06.01 summary). The web activities page (PG-W06) shall show the input lines and allow export with `agri.crop_cycle.activity.export`.

FR-M06.03-18. The look-alike check of M25.03 for crop activities shall also compare the input lines (item and quantity in the base unit): two activities of the same type, cycle and date with the same input lines are flagged `possible_duplicate` [PROPOSED].

**4. Business rules**

BR-M06.03-01. Posting rule `input_use.v1` [PROPOSED-G4]:

| Voucher | Rule key | Debit | Credit | Dimensions |
|---|---|---|---|---|
| `input_use` | `input_use.v1` | Expense account of each line by item category (FR-M06.03-04), line amount | Stock account by item type (1200, 1210 or 1220), line amount | Debit lines: `operation_id` = the cycle, `asset_id` = the cycle's plot. Credit lines: none. Lines with the same account and dimensions are summed; all-zero lines write no entry (FR-M13.11-05) |

The debit accounts are production-cost accounts of the cycle (BR-M13.07-06), so input use enters the harvest estimate and the true-up (BR-M13.07-07, -08). The `asset_id` is the cycle's plot even when a seedbed is on another plot (BR-M06.02-02), because profit by plot (M33.02) follows the crop.

BR-M06.03-02. Main example (sample). ইউরিয়া on 15/12/2026 before the use: opening 100.000 kg at 27.0000 = ৳2,700.00 (01/12/2026, M09.01) and PU-26-K7Q2-0001 100.000 kg at 28.0000 = ৳2,800.00 (10/12/2026, M11.01), all in "বাড়ি": 200.000 kg worth ৳5,500.00, average round₄(5,500.00 ÷ 200) = 27.5000. On 15/12/2026 রহিম records the fertilizer activity "ইউরিয়া দিন ও মাটি তুলুন" (method গোড়ায়) on CC-26-K7Q2-0007 (PL-002), fulfilling the task of that day, with one input line: ইউরিয়া 20 কেজি from "বাড়ি". IU-26-K7Q2-0001: cost round₂(20.000 × 27.5000) = ৳550.00.

| Account | Debit | Credit | Dimensions |
|---|---|---|---|
| 5110 সার / Fertilizer | 550.00 | | `operation_id` CC-26-K7Q2-0007, `asset_id` PL-002 |
| 1200 উপকরণ মজুদ / Input stock | | 550.00 | — |
| **Total** | **550.00** | **550.00** | |

| Item | Store | movement_type | qty_base | unit_cost | total_cost | activity_id | operation_id |
|---|---|---|---|---|---|---|---|
| ইউরিয়া | বাড়ি | `consume_out` | −20.000 | 27.5000 | −550.00 | the fertilizer activity | CC-26-K7Q2-0007 |

After: 180.000 kg worth ৳5,500.00 − ৳550.00 = ৳4,950.00, average 27.5000. The potato cycle's fertilizer cost rises by ৳550.00, and its budget used (M06.01) with it.

BR-M06.03-03. Suggested categories by activity type [PROPOSED]:

| Activity type | Categories offered first | Crop items allowed |
|---|---|---|
| `seedbed`, `sowing`, `transplanting` | `seed` | Yes (own crop as seed) |
| `fertilizer` | `fertilizer` | No |
| `pesticide` | `pesticide` | No |
| `irrigation` | `fuel` | No |

"সব উপকরণ" shows every stocked `input` item; for example, diesel for a power sprayer on a `pesticide` activity is accepted after MSG-M06.03-06 and charged to 5180 Fuel.

BR-M06.03-04. Default store [PROPOSED]: the main store if its balance of the item covers the quantity, else the store with the largest balance of the item, else the main store; the same rule picks the lot store for lot-tracked items. Offline the app uses its local balances. The user may change the store.

BR-M06.03-05. Own crop as seed (sample). CC-26-K7Q2-0012 "বোরো ২০২৭ – বাড়ির পেছনের জমি" (PL-004, ব্রি ধান ২৮) is `planned`. On 20/12/2026 রহিম records its seedbed on PL-004 with 10 কেজি ব্রি ধান ২৮ (`crop_variety`, average 30.0000 from the opening stock of Part 3a M09.01) from "বাড়ি", taken from its "লট ছাড়া" stock, because that opening stock was entered before the item kept lots (FR-M09.03-19). Cost round₂(10.000 × 30.0000) = ৳300.00: Dr 5100 বীজ ও চারা ৳300.00 (`operation_id` CC-26-K7Q2-0012, `asset_id` PL-004) / Cr 1210 ফসল মজুদ ৳300.00; debit total ৳300.00 = credit total ৳300.00. The seedbed is the cycle's first activity, so the cycle becomes `active` with `started_on` 20/12/2026 in the same transaction (FR-M06.01-12). The same line on a `fertilizer` activity is refused with MSG-M06.03-05.

BR-M06.03-06. Diesel for irrigation (what-if sample, not part of the storyline balances). Assume ডিজেল (`input`, category `fuel`) at 20.000 লিটার worth ৳2,000.00 (100.0000) in "বাড়ি". The irrigation of 21/12/2026 on CC-26-K7Q2-0007 (4 hours, BR-M06.02-06) records 3 লিটার from "বাড়ি": round₂(3.000 × 100.0000) = ৳300.00, Dr 5180 জ্বালানি ৳300.00 (CC-26-K7Q2-0007, PL-002) / Cr 1200 ৳300.00; totals ৳300.00 each. After: 17.000 লিটার, ৳1,700.00.

BR-M06.03-07. Replace and cancel (what-if on BR-M06.03-02; the storyline keeps IU-26-K7Q2-0001). (a) On 16/12/2026 রহিম changes the quantity to 25 কেজি on his phone: after MSG-M41.02-04, IU-26-K7Q2-0001 is reversed, dated 15/12/2026 (after the lock date 30/11/2026, so the original date, BR-POST-04): Dr 1200 ৳550.00 / Cr 5110 ৳550.00 (CC-26-K7Q2-0007, PL-002), movement +20.000 kg at 27.5000 (BR-M13.07-10). The new IU-26-K7Q2-0002 posts round₂(25.000 × 27.5000) = ৳687.50: Dr 5110 ৳687.50 / Cr 1200 ৳687.50. Each entry balances (৳550.00 and ৳687.50 each side). After: 175.000 kg, ৳4,950.00 + ৳550.00 − ৳687.50 = ৳4,812.50, average 27.5000; the cycle's fertilizer cost rises by ৳137.50 net. (b) If instead the activity is cancelled on 16/12/2026, only the reversal is posted: 200.000 kg and ৳5,500.00 again, and the task occurrence returns to `pending` (M41.02).

BR-M06.03-08. Offline shortage (what-if sample, টিএসপি, not part of the storyline balances). Assume "বাড়ি" holds 10.000 kg টিএসপি worth ৳300.00 (30.0000). On 20/12/2026 সেলিম, offline, records 15 কেজি on a fertilizer activity of CC-26-K7Q2-0007. On arrival the server costs round₂(15.000 × 30.0000) = ৳450.00: Dr 5110 ৳450.00 / Cr 1200 ৳450.00 (totals ৳450.00 each); the balance becomes −5.000 kg worth −৳150.00; the movement has `shortage = true`, the voucher is flagged `shortage`, and the owner sees MSG-M09.02-05. A later purchase (M11.01) of 50.000 kg at 32.0000 (৳1,600.00) revalues the shortage: D = round₂(5.000 × 32.0000) − 150.00 = ৳10.00 → Dr 5910 ৳10.00 / Cr 1200 ৳10.00 (BR-M13.07-09); after: 45.000 kg worth −150.00 + 1,600.00 − 10.00 = ৳1,440.00, average 32.0000. The ৳10.00 is not charged to the potato crop; whether it should be is open (OI-93). If the item had never been in stock, the use would cost ৳0.00 (no average), write no entry (FR-M13.11-05), and the whole value would reach 5910 at the purchase.

BR-M06.03-09. Late use on a completed cycle (what-if). CC-26-K7Q2-0003 was completed on 05/12/2026. A pesticide use of 18/11/2026 for it arrives from an offline phone on 07/12/2026, after the lock date 30/11/2026 was set: it is accepted, flagged `closed_operation` and `posted_late`, and posted on 01/12/2026; its cost is expense of the cycle, not moved to the rice in stock, until the owner reopens and completes the cycle again (MSG-M06.03-10).

BR-M06.03-10. Quantity per area (information only, no advice). The line of BR-M06.03-02 on CC-26-K7Q2-0007 (area used 40 শতাংশ) shows "শতাংশ প্রতি ০.৫ কেজি" = 20.000 ÷ 40. The app gives no recommended dose; dose advice needs a cited source and an agronomist (OI-81).

**5. Ledger and stock effect**

| Event | Debit | Credit | Stock | Example (totals) |
|---|---|---|---|---|
| Input use saved | 5100, 5110, 5120, 5180, 5190 or 5290 with the cycle and plot | 1200 (or 1210 for own crop as seed) | `consume_out` −q at the average | BR-M06.03-02: ৳550.00 = ৳550.00 |
| Own crop as seed | 5100 with the cycle and plot | 1210 | `consume_out` | BR-M06.03-05: ৳300.00 = ৳300.00 |
| Inputs changed | Reversal of the old voucher, then the new voucher | | Opposite rows at the original unit cost, then new rows | BR-M06.03-07: ৳550.00 = ৳550.00; ৳687.50 = ৳687.50 |
| Activity cancelled | Stock account | Expense account (same dimensions) | +q at the original unit cost | BR-M06.03-07 (b) |
| Shortage later refilled | 5910 (or the stock account when negative) | Stock account (or 5910) | None (revaluation only) | BR-M06.03-08: ৳10.00 = ৳10.00 |

Reversals are dated by BR-POST-04; offline entries dated on or before the lock date post on the day after it with `posted_late` (BR-POST-08). The movements carry `activity_id` and `operation_id` (Part 1 §5.3 `stock_movements`).

**6. Status flow** (activity as M41.02; voucher `posted` → `reversed`)

| From | To | Who | Condition | Side effects |
|---|---|---|---|---|
| (new) | activity `done`; IU `posted` | `agri.crop_cycle.activity.create` | Valid; cycle open (online); stock enough (online); date after the lock date (online) | `consume_out` movements; posting; occurrence `done`; `auto_start` |
| `done` | `done` (edited, IU replaced) | `agri.crop_cycle.activity.update` | `version` matches; online stock check on the net change | Old IU `reversed`, new IU `posted` |
| `done` | `done` (all inputs removed) | `agri.crop_cycle.activity.update` | `version` matches | IU `reversed`; the activity stays |
| `done` | `cancelled` | `agri.crop_cycle.activity.reverse` | Reason 10–250 characters | IU `reversed`; stock back; occurrence reopened |

**7. Permissions:** None new. The input section uses the activity keys of Part 3a M41.02 (`agri.crop_cycle.activity.create`, `.update`, `.reverse`, `.view`, `.export`), because a linked voucher is covered by its activity's keys. Stock balances in the picker need `core.inventory.stock.view` (all four roles); cost figures need `core.ledger.ledger.view` (FR-M06.03-16). `update_own` does not apply once a voucher is linked (FR-M41.02-06), so Data entry records inputs but asks the owner or manager to change them.

**8. Messages**

| ID | Key | Bangla | English |
|---|---|---|---|
| MSG-M06.03-01 | `agri.crop_cycle.input_use.saved` | {count}টি উপকরণ মজুদ থেকে বাদ গেল; খরচ "{cycle}"-এ যোগ হলো | {count} inputs were taken from stock; the cost was added to "{cycle}" |
| MSG-M06.03-02 | `agri.crop_cycle.input_use.not_enough_stock` | {store}-এ {item} আছে {balance}, লিখেছেন {qty}। আগে কেনা লিখবেন? | {store} has {balance} of {item}; you entered {qty}. Record the purchase first? |
| MSG-M06.03-03 | `agri.crop_cycle.input_use.offline_low_stock` | এই ফোনের হিসাবে {item} আছে {balance}। তবুও লিখবেন? পাঠানোর পর ঘাটতি হিসেবে দেখাবে। | By this phone's records there is {balance} of {item}. Save anyway? It will show as a shortage after sending. |
| MSG-M06.03-04 | `agri.crop_cycle.input_use.expired_lot` | লট {lot}-এর মেয়াদ {date}-এ শেষ হয়েছে। এই লটই কি ব্যবহার করেছেন? | Lot {lot} expired on {date}. Is this the lot you used? |
| MSG-M06.03-05 | `agri.crop_cycle.input_use.crop_as_seed_only` | নিজের ফসল শুধু বীজতলা, বপন বা রোপণে বীজ হিসেবে লেখা যায় | Your own crop can be recorded only as seed, for a seedbed, sowing or transplanting |
| MSG-M06.03-06 | `agri.crop_cycle.input_use.unusual_category` | {item} সাধারণত {type}-এ লাগে না। ঠিক আছে? | {item} is not usually used for {type}. OK? |
| MSG-M06.03-07 | `agri.crop_cycle.input_use.cost_estimate` | আনুমানিক খরচ {amount}; পাঠানোর পর চূড়ান্ত হবে | Estimated cost {amount}; final after sending |
| MSG-M06.03-08 | `agri.crop_cycle.input_use.line_split` | লট {lot}-এ আছে {qty}; বাকি {rest} লট {next_lot} থেকে নেওয়া হলো | Lot {lot} holds {qty}; the remaining {rest} was taken from lot {next_lot} |
| MSG-M06.03-09 | `agri.crop_cycle.input_use.not_stocked` | {item} মজুদে রাখা হয় না; এর খরচ "খরচ" ফর্মে লিখুন | {item} is not kept in stock; record its cost on the expense form |
| MSG-M06.03-10 | `agri.crop_cycle.input_use.after_completion` | শেষ হয়ে যাওয়া "{cycle}"-এ পরে উপকরণের খরচ {amount} এসেছে। চক্র আবার চালু করে শেষ করলে মজুদের দাম ঠিক হবে। | An input cost of {amount} arrived after "{cycle}" was completed. Reopen and complete the cycle to update the stock value. |
| MSG-M06.03-11 | `agri.crop_cycle.input_use.hint` | মজুদ থেকে সার, বীজ, ওষুধ বা তেল দিলে এখানে যোগ করুন | If you used fertilizer, seed, pesticide or fuel from stock, add it here |
| MSG-M06.03-12 | `agri.crop_cycle.input_use.same_item_twice` | {item} একই গুদাম ও লট থেকে দুইবার লেখা হয়েছে। একসাথে করবেন? | {item} is entered twice from the same store and lot. Combine the lines? |
| MSG-M06.03-13 | `agri.crop_cycle.input_use.too_many_lines` | একটি কাজে সর্বোচ্চ {max}টি উপকরণ লেখা যায় | At most {max} inputs can be recorded on one activity |

Also used: MSG-M41.02-04 (replace the voucher), MSG-M41.02-02 (cancel), MSG-M41.02-08 (own edit), MSG-M41.01-05 (closed cycle), MSG-M09.02-05 (shortage), MSG-M25.03-01 (look-alike), `core.ledger.period_locked`, `core.validation.max`.

**9. Edge cases**

| Category | Case | Expected behaviour |
|---|---|---|
| Empty data | A fertilizer activity saved with the input section empty | Saved as in MS2 (M06.02); no voucher; the hint MSG-M06.03-11 was shown |
| Empty data | Offline use of an item that has never been in stock | Accepted on arrival with `shortage = true`; cost ৳0.00, no entry (FR-M13.11-05); the purchase later sends the whole value to 5910 (BR-M06.03-08, OI-93) |
| Duplicates | Owner and manager both record the same fertilizer with 20 কেজি ইউরিয়া on 15/12/2026 | The second is saved and flagged `possible_duplicate` (FR-M06.03-18); its stock-out stands until "এটি বাতিল করুন" cancels it and returns the stock |
| Duplicates | A double tap on "সংরক্ষণ" | One op ID; the replay returns the stored result and no second IU (M25.03) |
| Deleting a referenced record | ইউরিয়া is archived on the web while a phone offline records its use | Accepted (the use happened; posted records are never refused for an archived item or store, M09.02); the item stays archived |
| Deleting a referenced record | The lot named on the line is `depleted` when the op arrives | Accepted: re-picked from the other lots of the item in that store (FR-M09.03-08, flag `lot_repicked`); only if the whole store is short does the rest stay on that lot with `shortage = true` (FR-M06.03-08), which the count of M09.02 corrects |
| Cancellation | Cancel the activity of IU-26-K7Q2-0001 on 16/12/2026 | Reversal dated 15/12/2026; +20.000 kg at 27.5000; task occurrence back to `pending` (BR-M06.03-07) |
| Concurrency | Two managers online each use the last 20 কেজি of ইউরিয়া in "বাড়ি" at the same moment | Row locks serialize them (FR-M09.02-02): the first is saved; the second gets `INSUFFICIENT_STOCK` with balance 0.000 and MSG-M06.03-02 |
| Concurrency | The manager edits the inputs on the web while the creator cancels the activity on the phone | One wins by `version`; the other gets `VERSION_CONFLICT` or `INVALID_TRANSITION` |
| 7 days offline | 12 activities with 20 input lines over 7 days while another phone sold the same pesticide | All accepted in creation order; lines beyond the balance carry `shortage`; the owner gets MSG-M09.02-05 once per item; costs on the phone were "আনুমানিক" until sent |
| Module disabled | `core.inventory` switched off (OI-06) | The input section is hidden; an online save with inputs returns `MODULE_DISABLED`; held offline ops wait (BR-M25.01-06); posted IU stay |
| Permission removed | A data-entry user loses `agri.crop_cycle.activity.create` with 2 activities with inputs unsent | Both ops are rejected with `FORBIDDEN` and shown under Not sent on PG-A66; no stock moves |
| Closed period | Lock date 30/11/2026; an online fertilizer with inputs dated 28/11/2026 | `PERIOD_LOCKED` (`core.ledger.period_locked`); offline, the same is posted on 01/12/2026 with `posted_late` and keeps 28/11/2026 as its date (FR-M06.03-14) |
| Mixed digits | "২০" কেজি; "১ বস্তা" ইউরিয়া whose বস্তা is 50 kg; "৫০০" মিলি of a pesticide kept in লিটার | 20.000 kg; 50.000 kg (factor 50); 0.500 litre (factor 0.001) |
| Very large values | A 21st input line; 99,999,999,999.999 kg online | MSG-M06.03-13; `INSUFFICIENT_STOCK` (validation passes, the stock check fails) |

**10. API** (the activity endpoints of M41.02 with an `inputs` block)

```
POST /businesses/{b}/activities                                    agri.crop_cycle.activity.create
→ { "id": "0193fe…t21", "activity_type": "fertilizer", "operation_id": "…c07", "occurred_on": "2026-12-15",
    "schedule_occurrence": { "schedule_id": "…s15", "due_on": "2026-12-15" }, "data": { "method": "side_dress" },
    "input_use": { "id": "0193fe…v61", "number": "IU-26-K7Q2-0001" },
    "inputs": [ { "line_id": "0193fe…l61", "item_id": "…urea", "qty": "20", "unit_id": "…kg",
                  "stock_location_id": "…s01", "lot_id": null } ] }
← 201 { "id": "0193fe…t21", "status": "done", "schedule_occurrence_id": "…oc31", "flags": [], "version": 1,
        "input_use": { "id": "0193fe…v61", "number": "IU-26-K7Q2-0001", "status": "posted", "total": "550.00",
                       "lines": [ { "line_id": "0193fe…l61", "qty_base": "20.000", "amount": "550.00", "account_code": "5110" } ],
                       "movements": [ { "movement_type": "consume_out", "stock_location_id": "…s01", "qty_base": "-20.000",
                                        "unit_cost": "27.5000", "total_cost": "-550.00", "shortage": false } ] } }
← 409 INSUFFICIENT_STOCK { "lines": [ { "line_id": "0193fe…l61", "item_id": "…urea", "stock_location_id": "…s01",
                                         "lot_id": null, "balance": "0.000", "requested": "20.000" } ] }
PATCH /businesses/{b}/activities/{id}                              agri.crop_cycle.activity.update
→ { "version": 1, "input_use": { "id": "0193ff…v62", "number": "IU-26-K7Q2-0002" },
    "inputs": [ { "line_id": "0193ff…l62", "item_id": "…urea", "qty": "25", "unit_id": "…kg", "stock_location_id": "…s01" } ] }
← 200 { "id": "0193fe…t21", "version": 2, "replaced_voucher_ids": [ "0193fe…v61" ], "input_use": { "number": "IU-26-K7Q2-0002", "total": "687.50" } }
POST  /businesses/{b}/activities/{id}/transition                   agri.crop_cycle.activity.reverse
→ { "to": "cancelled", "reason": "ভুল চক্রে লেখা হয়েছিল" }
← 200 { "id": "0193fe…t21", "status": "cancelled", "reversed_voucher_ids": [ "0193fe…v61" ] }
GET   /businesses/{b}/operations/{id}/summary                      agri.crop_cycle.cycle.view (money: + core.ledger.ledger.view)
← 200 { …, "inputs_by_item": [ { "item_id": "…urea", "name": "ইউরিয়া", "qty_base": "20.000", "base_unit": "kg",
                                 "per_decimal": "0.500", "cost": "550.00", "account_code": "5110" } ] }
Errors: VALIDATION_FAILED (crop item on a non-seed type MSG-M06.03-05; not stocked MSG-M06.03-09; inputs on another type,
        rule inputs_not_allowed; amount, rate or total sent, rule server_computed; 21st line MSG-M06.03-13),
        INSUFFICIENT_STOCK (online), PERIOD_LOCKED (online), INVALID_TRANSITION (closed cycle MSG-M41.01-05; already cancelled),
        VERSION_CONFLICT, FORBIDDEN, MODULE_DISABLED
```

For a user without `core.ledger.ledger.view` the responses carry no `total`, `amount`, `unit_cost`, `total_cost` or `cost`. Sync: the `activity` op carries the `inputs` block and the client ID and number of its `input_use` voucher; the voucher type `input_use` is created, replaced and reversed only through `activity` ops and pulled with the activity (additions at the end of this part). Numbers are made on the phone as `IU-26-K7Q2-0001` (§3.0.10); the web uses `SRV0`.

**11. Audit events:** those of M41.02 (`core.operation.activity.created`, `.updated` with the replaced voucher IDs, `.cancelled` with the reversed voucher IDs); `core.inventory.shortage.flagged` when a synced use leaves a shortage (M09.02). The posting is audited by the Ledger (M13.11).

**12. AI:** Hook only. In the R1 beta the AI entry (M36.02, MS4) drafts only the types of BR-M36.02-01; an activity with input use is not one of them. Words such as "আলুর জমিতে আজ ২০ কেজি ইউরিয়া দিলাম" are answered `failed` with `unsupported_type` and a button to the manual form, PG-A23 (FR-M36.02-25). Input use is a candidate for a later release in OI-151.

**13. Acceptance criteria**

AC-M06.03-01. Given ইউরিয়া 200.000 kg worth ৳5,500.00 in "বাড়ি" and CC-26-K7Q2-0007 active, when রহিম saves the fertilizer activity of 15/12/2026 with 20 কেজি ইউরিয়া from "বাড়ি", then in one transaction the activity is `done`, IU-26-K7Q2-0001 is `posted` with total ৳550.00, one `consume_out` movement of −20.000 kg at 27.5000 carries the activity's ID and CC-26-K7Q2-0007, the entry is Dr 5110 ৳550.00 (CC-26-K7Q2-0007, PL-002) / Cr 1200 ৳550.00, and ইউরিয়া shows 180.000 kg worth ৳4,950.00.

AC-M06.03-02 (negative). Given "বাড়ি" holds 10.000 kg টিএসপি, when a manager online saves a fertilizer activity with 15 কেজি টিএসপি from "বাড়ি", then `INSUFFICIENT_STOCK` with balance 10.000 and requested 15.000 is returned, MSG-M06.03-02 is shown, and neither the activity nor a voucher nor a movement exists.

AC-M06.03-03 (offline). Given "বাড়ি" holds 10.000 kg টিএসপি worth ৳300.00 on the server, when an offline phone syncs a use of 15 কেজি, then the use is posted at ৳450.00, the balance is −5.000 kg, the movement has `shortage = true`, the voucher is flagged `shortage`, and the owner receives MSG-M09.02-05; when a purchase of 50 kg at 32.0000 is then posted, Dr 5910 ৳10.00 / Cr 1200 ৳10.00 is posted and the item shows 45.000 kg worth ৳1,440.00.

AC-M06.03-04. Given IU-26-K7Q2-0001 posted on 15/12/2026 and the lock date 30/11/2026, when the activity is cancelled on 16/12/2026 with a reason, then the reversal is dated 15/12/2026, a movement of +20.000 kg at 27.5000 exists, and ইউরিয়া shows 200.000 kg worth ৳5,500.00.

AC-M06.03-05 (negative). Given a fertilizer activity request whose input line carries `"amount": "550.00"`, when it is sent, then `VALIDATION_FAILED` with rule `server_computed` is returned and nothing is saved.

AC-M06.03-06 (negative). Given ব্রি ধান ২৮ in stock, when a fertilizer activity names it as an input, then `VALIDATION_FAILED` with MSG-M06.03-05 is returned; and when the seedbed of CC-26-K7Q2-0012 names 10 কেজি of it on 20/12/2026, then Dr 5100 ৳300.00 (CC-26-K7Q2-0012, PL-004) / Cr 1210 ৳300.00 is posted and the cycle becomes `active` with `started_on` 20/12/2026.

AC-M06.03-07 (concurrency). Given exactly 20.000 kg ইউরিয়া left in "বাড়ি", when two managers online each save a use of 20 কেজি at the same moment, then one is posted and the other receives `INSUFFICIENT_STOCK` with balance 0.000, and the balance is 0.000, never negative.

AC-M06.03-08 (negative). Given the lock date 30/11/2026, when a fertilizer activity with inputs dated 28/11/2026 is saved online, then `PERIOD_LOCKED` is returned; and when the same activity arrives from an offline phone, then it is posted on 01/12/2026 with `posted_late` while the activity and the movement keep 28/11/2026.

AC-M06.03-09. Given IU-26-K7Q2-0001 of ৳550.00, when রহিম changes the quantity to 25 কেজি on 16/12/2026, then in one transaction IU-26-K7Q2-0001 is `reversed` (dated 15/12/2026), IU-26-K7Q2-0002 is `posted` with ৳687.50, and ইউরিয়া shows 175.000 kg worth ৳4,812.50.

---

## 3.24 M07 · Labor & Machinery (`agri.labor`) — MS3 part

| Item | Value |
|---|---|
| Release and milestone | R1 · MS3 (M07.03). M07.01, M07.02 and M07.04 are MS2 (Part 3b). |
| Actors | Owner, Manager, Data entry, Viewer; System (posting, flags, the pay-day reminder) |
| Depends on | M07.01 and M07.02 (workers, wages, payments), M13.11 (posting), M13.12 (set-off payment lines), M25.03 and M25.05 (duplicates, sync), M22.02 (Notifier). M13.04 (receivables and payables) reads the same balances |
| Tables | `vouchers` and `voucher_lines` (types `wage_advance`, `advance_return` (new type), `wage_payment`), `party_balances` (accounts 2020 and 1110), `ledger_lines` (read) |
| Switch off | As Part 3b §3.21. Advances and their returns stay in the books and in M13.04 while `agri.labor` is off |

Module rules that apply to every feature here: the MS2 rules of Part 3b §3.21 apply unchanged; an advance is money given before the work it pays for, so it is an amount the worker owes the farm (1110 Advance to workers, with the worker's `party_id`), never a cost of a crop cycle; the cost arises only when the work is billed (wage bill, M07.02) and the advance is then settled against the wages by a deduction; what a worker is owed or holds as an advance is read from 2020 and 1110 by party (`party_balances`), never typed in.

---

### M07.03 · Wage advances and unpaid wages

**M07.03 · Wage advances and unpaid wages · MS3 · Agri · M07 (`agri.labor`) · depends on M07.01, M07.02, M13.11, M13.12, M25.03, M25.05, M22.02 · tables `vouchers`, `voucher_lines`, `party_balances`, `ledger_lines` (read) · voucher types `wage_advance`, `advance_return` (new), `wage_payment` (deduction added)**

**1. Description and user story**

Day labourers often ask for money before the work: for a family need, before a festival, or before a season's contract. This feature records such an advance (অগ্রিম), deducts it from the wages when they are paid, takes back an advance returned in cash, and gives the owner one list of who is owed wages and who holds an advance (PG-A27, "অগ্রিম ও বাকি মজুরি"). It also replaces the MS2 refusal of a payment above the wages owed: the extra can now be given as an advance in the same save (OI-85).

As a farmer, I want to give কালাম ৳1,000.00 today against his next days of work and cut it from his wages on pay day, so that I neither forget the advance nor cut it twice. Example (sample): on 19/12/2026 রহিম gives কালাম ৳1,000.00 in cash (WA-26-K7Q2-0001); on 25/12/2026, with ৳1,200.00 of wages owed, he deducts the ৳1,000.00 and pays ৳200.00 in cash (WP-26-K7Q2-0006).

As an owner, I want to see on one page who is owed how much and who holds an advance, with the oldest unpaid date, so that I pay the right people first on pay day.

As a manager, I want to pay a worker more than he is owed when he asks for it, so that the extra is kept as his advance and not lost in the books.

**2. Input fields**

Advance (PG-A27 "অগ্রিম দিন", worker detail on PG-A25, PG-W08):

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `party_id` | কাকে / To whom | picker | Y | A party with the role `worker`; online, party and role active | The worker whose page is open | — | `vouchers.party_id`; the payment line's party for the 1110 debit | Y |
| `voucher_date` | তারিখ / Date | date | Y | Not in the future (BR-DATE-01) | Today | — | `vouchers.voucher_date` | Y |
| `amount` | কত টাকা / Amount | money | Y | 0.01–999,999,999,999.99 (BR-NUM-03); above `labor.advance_warn_days` days of the worker's daily wage asks for confirmation (MSG-M07.03-15) | — | — | Payment line `amount`; `vouchers.total`, `paid_total` | Y |
| `account_id` | কীভাবে দিলেন / Paid from | select | Y | An active payment account (`is_payment_account`) | 1010 Cash | — | `voucher_lines.account_id` (line kind `payment`) | Y |
| `notes` | কেন / Note | string | N | ≤ 500 characters | — | — | `vouchers.notes` | Y |
| `reason` | বাতিলের কারণ / Reason to reverse | string | Y on reverse | 10–250 characters | — | — | `vouchers.reversal_reason` | Y |

Wage payment additions (the form of M07.02; new fields only):

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `deduct_advance` | অগ্রিম থেকে কাটুন / Deduct from advance | money | N; shown when the worker's advance balance is above ৳0.00 | 0.00 up to the advance balance and up to the wages owed (online, FR-M07.03-04) | min(advance, owed) | — | Set-off `payment` line on 1110 with the worker's `party_id` (M13.12) | Y |
| `amount` | নগদ বা অন্যভাবে দিলেন / Paid in money | money | Y unless `deduct_advance` covers the payment | 0.00–999,999,999,999.99; cash plus deduction ≤ wages owed online, else MSG-M07.03-04 | Owed − deduction | — | `payment` line `amount` (none when 0.00) | Y |
| `excess_advance` | বাড়তিটা অগ্রিম / Extra as an advance | object `{ "id", "number", "amount" }` | Only after the user accepts MSG-M07.03-04 | `amount` > 0.00; same account and date as the payment | — | — | A separate `wage_advance` voucher | Y |

Advance returned in cash (PG-A27 "অগ্রিম ফেরত পেলাম"):

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `party_id` | কে ফেরত দিলেন / From whom | picker | Y | A worker with an advance balance above ৳0.00 (online) | The worker whose page is open | — | `vouchers.party_id` | Y |
| `voucher_date` | তারিখ / Date | date | Y | Not in the future | Today | — | `vouchers.voucher_date` | Y |
| `amount` | কত টাকা / Amount | money | Y | 0.01 up to the advance balance (online, MSG-M07.03-07) | The advance balance | — | Payment line `amount`; `vouchers.total` | Y |
| `account_id` | কোথায় রাখলেন / Received into | select | Y | An active payment account | 1010 Cash | — | `voucher_lines.account_id` | Y |

Dues list filters (PG-A27): period (default this month; this fiscal year; custom), filter (সবাই · বাকি আছে · অগ্রিম আছে · ছেড়ে দিয়েছে), search by name. Not stored.

**3. Workflow and functional requirements**

Advance:

1. "অগ্রিম দিন" opens from PG-A27 or the worker's page. If the worker is owed wages, MSG-M07.03-16 suggests paying them first; the user may still give the advance.
2. Save works offline; the server posts `wage_advance.v1` (BR-M07.03-01). The worker's line shows "অগ্রিম ৳…".

Paying wages with a deduction (worker page or PG-A27 "টাকা দিন"):

1. If the worker holds an advance, the payment form shows MSG-M07.03-02 and "অগ্রিম থেকে কাটুন" prefilled with min(advance, owed); the money part is prefilled with what is left. The user may change either.
2. Save posts one `wage_payment` with up to one money line and one set-off line (BR-M07.03-01).
3. "অগ্রিম মিলিয়ে নিন" on PG-A27, shown when a worker is both owed wages and holds an advance, makes the same payment with no money line after MSG-M07.03-05.

Paying more than is owed:

1. When the money typed plus the deduction is above the wages owed (online: the balance read by the server; offline: the phone's estimate, MSG-M07.02-12), MSG-M07.03-04 offers to give the extra as an advance.
2. "হ্যাঁ" saves a payment of the owed amount and an advance of the extra, from the same account and on the same date, in one transaction (one op offline). "না" returns to the form; the payment must then be at most the owed amount (MSG-M07.02-05).

Advance returned: "অগ্রিম ফেরত পেলাম" posts `advance_return.v1`; online the amount cannot exceed the advance (MSG-M07.03-07).

Dues list (PG-A27; web tab "বাকি ও অগ্রিম" on PG-W08): one row per worker with a balance or with entries in the period; header totals; tap opens the worker's statement (FR-M07.02-13); row actions "টাকা দিন", "অগ্রিম দিন", "অগ্রিম মিলিয়ে নিন", "অগ্রিম ফেরত পেলাম".

FR-M07.03-01. An advance shall be a `wage_advance` voucher (WA) with `party_id` = the worker, one `payment` line from a payment account, no `operation_id`, posted by `wage_advance.v1` (Dr 1110 with the worker's `party_id` / Cr the payment account).

FR-M07.03-02. Before an advance is saved for a worker who is owed wages, the app shall show MSG-M07.03-16 with the owed amount; the advance is accepted either way. An advance above `labor.advance_warn_days` (30) times the worker's daily wage (`party_roles.default_rate`) shall need the confirmation MSG-M07.03-15; with no daily wage there is no such check.

FR-M07.03-03. A wage payment may carry one set-off `payment` line on 1110 Advance to workers with `party_id` = the voucher's worker (the set-off line of M13.12), alongside at most one money line; `total` = `paid_total` = money line + set-off line, computed by the server; it shall be posted by `wage_payment.v2` (BR-M07.03-01). A set-off line on any other account, or with another party, shall be refused with `VALIDATION_FAILED`.

FR-M07.03-04. Online, under a row lock on the worker's `party_balances` rows, the set-off shall not exceed the worker's 1110 balance and the payment's `total` shall not exceed the wages owed (credit balance on 2020); otherwise `VALIDATION_FAILED` with MSG-M07.03-03 or the offer of FR-M07.03-06. Through sync the payment shall be accepted as made: if the 1110 balance falls below ৳0.00 the voucher is flagged `advance_overused`; if the 2020 balance rises above ৳0.00 it is flagged `overpaid` (FR-M07.02-09).

FR-M07.03-05. "অগ্রিম মিলিয়ে নিন" shall create a `wage_payment` with only the set-off line, of min(advance, owed) at the moment of the request (online only, `core.common.internet_required`), after MSG-M07.03-05.

FR-M07.03-06. From MS3 a payment whose `total` exceeds the wages owed shall not be refused at once: the app shall offer MSG-M07.03-04; accepting creates a `wage_payment` of the owed amount and a `wage_advance` of the excess, same account and date, applied in one transaction (online) or as one `wage_payment` op carrying `excess_advance` (offline); declining keeps the MS2 limit with MSG-M07.02-05 (correction to FR-M07.02-09, OI-85). A payment with a set-off line cannot carry an excess (the deduction is lowered first).

FR-M07.03-07. Money an advanced worker gives back shall be an `advance_return` voucher (AR, new type) with `party_id` = the worker and one `payment` line into a payment account, posted by `advance_return.v1` (Dr the payment account / Cr 1110 with the worker's `party_id`). Online the amount shall not exceed the worker's 1110 balance (MSG-M07.03-07); through sync it is accepted and flagged `advance_overused` if the balance falls below ৳0.00.

FR-M07.03-08. The dues list shall show, for each worker with a non-zero balance on 2020 or 1110 or with entries on them in the period: wages billed in the period, paid in the period (money and deductions), advances given and recovered in the period, wages owed now, advance held now, the net position (BR-M07.03-07), the date of the oldest unpaid wage (BR-M07.03-06) and the age of the advance; totals of wages owed and of advances; sort by net amount owed, largest first.

FR-M07.03-09. Current figures shall come from `party_balances` (accounts 2020 and 1110), period figures from `ledger_lines` by party and account; offline, the synced balances plus the user's unsent entries, marked "আনুমানিক" while some are unsent (MSG-M07.02-12).

FR-M07.03-10. A wage owed for longer than `labor.dues_old_days` (14) and an advance held for longer than `labor.advance_old_days` (60) shall be marked on the list with the days (MSG-M07.03-10 for advances); colour is not the only signal (FR-UI-09).

FR-M07.03-11. Reversing a `wage_advance` or `advance_return` shall need `agri.labor.advance.reverse` and a reason of 10–250 characters and shall be dated by BR-POST-04. Online, reversing an advance that would leave the worker's 1110 balance below ৳0.00, because it has already been deducted or returned, shall be refused with MSG-M07.03-08; through sync the reversal is accepted and flagged `advance_overused`.

FR-M07.03-12. Reversing a wage payment that has a set-off line shall reverse both lines (`agri.labor.wage.reverse`, FR-M07.02-15): the wages become owed again and the advance is held again.

FR-M07.03-13. An advance shall never carry an `operation_id`; the wages it is set against carry the cycle on their wage bills (M07.02), so a crop's cost counts each wage once (BR-M07.03-08).

FR-M07.03-14. From MS3 the worker list (M07.01) and the pay-day reminder NTF-20 shall use the net position: a worker shows "বাকি" for max(owed − advance, 0) and "অগ্রিম" for max(advance − owed, 0), and NTF-20 totals max(owed − advance, 0) per worker (correction to FR-M07.01-06 and BR-M07.02-08). Archiving the worker role shall also be refused while the 1110 balance is not ৳0.00 (correction to FR-M07.01-07); a worker who leaves owing an advance stays listed until it is recovered (OI-94). The dues list of this sub-module shows each worker's gross wages owed and advance (MSG-M07.03-12), so its totals differ on purpose from the two totals of the worker list, which add the net figures (FR-M07.01-06).

FR-M07.03-15. The dues list shall be printed and exported (CSV, PDF) on the web with `agri.labor.wage.export`, online only; the export contains names and amounts, never full mobile numbers.

**4. Business rules**

BR-M07.03-01. Posting rules [PROPOSED-G4]:

| Voucher | Rule key | Debit | Credit | Dimensions |
|---|---|---|---|---|
| `wage_advance` WA | `wage_advance.v1` | 1110 Advance to workers, amount | The payment account, amount | 1110 line `party_id` = the worker |
| `wage_payment` WP | `wage_payment.v2` | 2020 Wages payable, `total` | The money line's payment account (if any); 1110 Advance to workers, the set-off amount (if any) | 2020 and 1110 lines `party_id` = the worker |
| `advance_return` AR | `advance_return.v1` | The payment account, amount | 1110 Advance to workers, amount | 1110 line `party_id` = the worker |

`wage_payment.v2` is `wage_payment.v1` (M07.02) plus the set-off line; payments posted before MS3 keep `wage_payment.v1` in `ledger_entries.posting_rule`, and their reversals mirror them.

BR-M07.03-02. Advance (sample). On 19/12/2026 কালাম, owed ৳0.00 (his earlier wages were paid, BR-M07.02-08), takes ৳1,000.00 in cash. WA-26-K7Q2-0001: Dr 1110 শ্রমিকের অগ্রিম ৳1,000.00 (party কালাম) / Cr 1010 নগদ টাকা ৳1,000.00; debit total ৳1,000.00 = credit total ৳1,000.00. কালাম shows "অগ্রিম ৳১,০০০.০০".

BR-M07.03-03. Deduction on pay day (sample). কালাম works full days on CC-26-K7Q2-0007 on 22/12/2026 and 23/12/2026 at ৳600.00: WB-26-K7Q2-0020 and WB-26-K7Q2-0021, each Dr 5140 ৳600.00 (CC-26-K7Q2-0007, PL-002) / Cr 2020 ৳600.00 (party কালাম); totals ৳600.00 each. On Friday 25/12/2026 he is owed ৳1,200.00 and holds ৳1,000.00. রহিম accepts the proposed deduction of min(1,000.00, 1,200.00) = ৳1,000.00 and pays ৳200.00 in cash. WP-26-K7Q2-0006 (`wage_payment.v2`, total ৳1,200.00):

| Account | Debit | Credit | party_id |
|---|---|---|---|
| 2020 বাকি মজুরি / Wages payable | 1,200.00 | | কালাম |
| 1110 শ্রমিকের অগ্রিম / Advance to workers | | 1,000.00 | কালাম |
| 1010 নগদ টাকা / Cash | | 200.00 | — |
| **Total** | **1,200.00** | **1,200.00** | |

After: কালাম owed ৳0.00, advance ৳0.00, so "ছেড়ে দিয়েছে" at the end of December is accepted (BR-M07.01-06).

BR-M07.03-04. Paying more than is owed (sample, OI-85). On 24/12/2026 জলিল is owed ৳600.00 (after WP-26-K7Q2-0004 of BR-M07.02-06, with no later wages or payments assumed). রহিম, online, types ৳1,000.00 in cash. MSG-M07.03-04 offers "বাড়তি ৳৪০০.০০ অগ্রিম"; he accepts. One transaction posts WP-26-K7Q2-0005: Dr 2020 ৳600.00 (party জলিল) / Cr 1010 ৳600.00, and WA-26-K7Q2-0002: Dr 1110 ৳400.00 (party জলিল) / Cr 1010 ৳400.00; each entry balances (৳600.00 = ৳600.00 and ৳400.00 = ৳400.00); cash goes down by ৳1,000.00. জলিল shows "অগ্রিম ৳৪০০.০০".

BR-M07.03-05. Advance returned in cash (what-if after BR-M07.03-04). On 28/12/2026 জলিল brings back ৳400.00. AR-26-K7Q2-0001: Dr 1010 ৳400.00 / Cr 1110 ৳400.00 (party জলিল); totals ৳400.00 each; his advance becomes ৳0.00. A return of ৳500.00 online is refused with MSG-M07.03-07 naming ৳400.00.

BR-M07.03-06. Oldest unpaid wage [PROPOSED]: payments and deductions settle the oldest wage bills first (first in, first out, by voucher date, then number); the date shown is that of the oldest bill not fully settled. Example: জলিল's bills of 15/12/2026 ৳1,200.00, 16/12/2026 ৳600.00 and 17/12/2026 ৳300.00 and the payment of 18/12/2026 ৳1,500.00 (BR-M07.02-06): the payment settles the bill of 15/12/2026 and ৳300.00 of the bill of 16/12/2026; on 21/12/2026 the list shows "সবচেয়ে পুরোনো বাকি ১৬/১২/২০২৬ (৫ দিন)" for ৳600.00. Reversed bills and payments are left out of the matching.

BR-M07.03-07. Signs and net position: in `party_balances` (`balance` = debit − credit), wages owed = max(−balance on 2020, 0); advance held = balance on 1110 + max(balance on 2020, 0) (an overpayment on 2020 counts as an advance); net = owed − advance held: above 0 "বাকি" (the farm owes), below 0 "অগ্রিম" (the worker owes the farm). Dues list on 24/12/2026 after BR-M07.03-04 (no other entries assumed):

| Worker | Wages owed | Advance held | Net | Oldest unpaid |
|---|---|---|---|---|
| কালাম | ৳1,200.00 | ৳1,000.00 | বাকি ৳200.00 | 22/12/2026 (2 days) |
| আমেনা | ৳250.00 | ৳0.00 | বাকি ৳250.00 | 12/12/2026 (12 days) |
| জলিল | ৳0.00 | ৳400.00 | অগ্রিম ৳400.00 | — |
| **Totals** | **৳1,450.00** | **৳1,400.00** | | |

On Friday 25/12/2026 at 07:00, before WP-26-K7Q2-0006, NTF-20 reads "আজ মজুরি দেওয়ার দিন: ২ জনের মোট ৳৪৫০.০০ বাকি" = ৳200.00 (কালাম) + ৳250.00 (আমেনা) (FR-M07.03-14).

BR-M07.03-08. Advances and crop cost: the advance of BR-M07.03-02 adds nothing to CC-26-K7Q2-0007; the two wage bills of BR-M07.03-03 add ৳1,200.00 of wages to it; the deduction moves nothing between cycles. A crop's wage cost is therefore the same whether the worker was paid before or after the work.

**5. Ledger and stock effect**

| Event | Debit | Credit | Example (totals) |
|---|---|---|---|
| Advance given | 1110 (worker) | Payment account | BR-M07.03-02: ৳1,000.00 = ৳1,000.00 |
| Wages paid with a deduction | 2020 (worker) | Payment account; 1110 (worker) | BR-M07.03-03: ৳1,200.00 = ৳1,200.00 |
| Payment above the owed amount, accepted as advance | 2020 (worker); 1110 (worker) | Payment account (twice) | BR-M07.03-04: ৳600.00 = ৳600.00 and ৳400.00 = ৳400.00 |
| Advance returned | Payment account | 1110 (worker) | BR-M07.03-05: ৳400.00 = ৳400.00 |
| Reversal of any of these | The mirror entry | | Dated by BR-POST-04 |

Offline entries dated on or before the lock date are posted on the day after it with `posted_late` (BR-POST-08). No stock effect.

**6. Status flow** (`vouchers.status`, Part 1)

| From | To | Who | Condition | Side effects |
|---|---|---|---|---|
| (new) | WA `posted` | `agri.labor.advance.create` | Valid; worker active (online) | Posting; worker shows the advance |
| (new) | WP `posted` (with set-off or with an excess WA) | `agri.labor.wage.pay` (+ `agri.labor.advance.create` for an excess WA) | Online limits of FR-M07.03-04 | Posting; flags through sync |
| (new) | AR `posted` | `agri.labor.advance.create` | Online: amount ≤ advance | Posting |
| WA or AR `posted` | `reversed` | `agri.labor.advance.reverse` | Reason; online: advance not below ৳0.00 after it | Reversal entry |
| WP `posted` | `reversed` | `agri.labor.wage.reverse` | Reason; not linked to an attendance row | Both lines reversed |

**7. Permissions** (§2.3 row "Workers, attendance, wages (M07.01–03)": Owner and Manager V C E X R, Data entry V C, Viewer V X)

| Key | Label (BN / EN) | Owner | Manager | Data entry | Viewer |
|---|---|---|---|---|---|
| `agri.labor.advance.create` | অগ্রিম দেওয়া ও ফেরত নেওয়া / Give advances and record returns | ✓ | ✓ | ✓ | — |
| `agri.labor.advance.reverse` | অগ্রিম বাতিল / Reverse advances and returns | ✓ | ✓ | — | — |

The dues list uses `agri.labor.wage.view` (all four roles) and its export `agri.labor.wage.export`; paying with a deduction and "অগ্রিম মিলিয়ে নিন" use `agri.labor.wage.pay`; reversing a payment uses `agri.labor.wage.reverse` (Part 3b M07.02). Giving an advance is C on this row, so Data entry may give one [PROPOSED], as it may pay wages; the owner can remove it in a custom role (M02.03). Part 1 lists PG-A27 for O M only; this part opens it to D and V as well (correction at the end of this part).

**8. Messages**

| ID | Key | Bangla | English |
|---|---|---|---|
| MSG-M07.03-01 | `agri.labor.advance.saved` | {name}-কে {amount} অগ্রিম দেওয়া হলো; মোট অগ্রিম {total} | {amount} given to {name} as an advance; total advance {total} |
| MSG-M07.03-02 | `agri.labor.advance.deduct_offer` | {name}-এর কাছে অগ্রিম {advance} আছে। এবারের মজুরি থেকে কত কাটবেন? | {name} holds an advance of {advance}. How much should be deducted from these wages? |
| MSG-M07.03-03 | `agri.labor.advance.deduct_too_much` | কাটার পরিমাণ অগ্রিম ({advance}) বা বাকি মজুরির ({owed}) চেয়ে বেশি হতে পারে না | The deduction cannot be more than the advance ({advance}) or the wages owed ({owed}) |
| MSG-M07.03-04 | `agri.labor.advance.excess_offer` | {name}-এর বাকি মজুরি {owed}। বাড়তি {extra} অগ্রিম হিসেবে দেবেন? | {name} is owed {owed} in wages. Give the extra {extra} as an advance? |
| MSG-M07.03-05 | `agri.labor.advance.settle_confirm` | {name}-এর অগ্রিম {advance} আর বাকি মজুরি {owed} মিলিয়ে নেবেন? {amount} কাটা যাবে; কোনো টাকা হাতবদল হবে না। | Settle {name}'s advance of {advance} against wages owed of {owed}? {amount} will be deducted; no money changes hands. |
| MSG-M07.03-06 | `agri.labor.advance.returned` | {name} অগ্রিমের {amount} ফেরত দিলেন; অগ্রিম রইল {left} | {name} returned {amount} of the advance; {left} advance left |
| MSG-M07.03-07 | `agri.labor.advance.return_too_much` | {name}-এর অগ্রিম {advance}; এর বেশি ফেরত লেখা যাবে না | {name}'s advance is {advance}; you cannot record a larger return |
| MSG-M07.03-08 | `agri.labor.advance.reverse_used` | এই অগ্রিম থেকে মজুরি কাটা বা ফেরত লেখা হয়ে গেছে। আগে সেই এন্ট্রি বাতিল করুন। | Wages have been deducted from this advance or a return was recorded. Reverse that entry first. |
| MSG-M07.03-09 | `agri.labor.advance.reverse_confirm` | {name}-কে দেওয়া অগ্রিম {amount} বাতিল করবেন? কারণ লিখুন। | Reverse the advance of {amount} given to {name}? Give a reason. |
| MSG-M07.03-10 | `agri.labor.advance.old` | {name}-এর অগ্রিম {days} দিন ধরে শোধ হয়নি | {name}'s advance has been outstanding for {days} days |
| MSG-M07.03-11 | `agri.labor.dues.empty` | কারও মজুরি বাকি নেই, কারও কাছে অগ্রিমও নেই | No wages are owed and no one holds an advance |
| MSG-M07.03-12 | `agri.labor.dues.totals` | মোট বাকি মজুরি {owed} · মোট অগ্রিম {advance} | Total wages owed {owed} · total advances {advance} |
| MSG-M07.03-13 | `agri.labor.dues.oldest_unpaid` | সবচেয়ে পুরোনো বাকি {date} ({days} দিন) | Oldest unpaid {date} ({days} days) |
| MSG-M07.03-14 | `agri.labor.advance.overused` | {name}-এর অগ্রিমের চেয়ে {extra} বেশি কাটা বা ফেরত লেখা হয়েছে। এন্ট্রিগুলো মিলিয়ে দেখুন। | {extra} more than {name}'s advance was deducted or recorded as returned. Please check the entries. |
| MSG-M07.03-15 | `agri.labor.advance.large` | এটি {name}-এর প্রায় {days} দিনের মজুরির সমান। ঠিক আছে? | This equals about {days} days of {name}'s wages. OK? |
| MSG-M07.03-16 | `agri.labor.advance.owed_first` | {name}-এর {owed} মজুরি বাকি আছে। অগ্রিমের আগে বাকি মজুরি দেবেন? | {name} is owed {owed} in wages. Pay the wages owed before giving an advance? |

Also used: MSG-M07.02-05 (payment limited to the owed amount), MSG-M07.02-07 (overpaid), MSG-M07.02-12 (estimate), MSG-M07.01-05 (archive with a balance), MSG-M25.03-01 (look-alike), `core.common.internet_required` (settle), `core.ledger.period_locked`, `core.validation.max`.

**9. Edge cases**

| Category | Case | Expected behaviour |
|---|---|---|
| Empty data | No worker has wages owed or an advance | MSG-M07.03-11 on PG-A27 with "অগ্রিম দিন" |
| Empty data | Payment form with deduction ৳1,200.00 covering everything and money ৳0.00 | Saved with only the set-off line; no money line |
| Duplicates | Owner and manager, offline, both give কালাম ৳1,000.00 on 19/12/2026 | Both posted (each may be a real handover); the second flagged `possible_duplicate` by the look-alike rule (same type, party, date, amount, M25.03); "এটি বাতিল করুন" reverses it |
| Duplicates | Two phones offline both deduct কালাম's ৳1,000.00 advance on 25/12/2026 | Both posted; the second takes 1110 to −৳1,000.00 and 2020 to +৳1,200.00 and is flagged `advance_overused` and `overpaid` with MSG-M07.03-14; the owner reverses one |
| Deleting a referenced record | An advance op for কালাম arrives after his worker role was archived | Accepted (the money was given); he shows under "ছেড়ে দিয়েছে" with the advance until recovered |
| Cancellation | Reverse WA-26-K7Q2-0001 after WP-26-K7Q2-0006 deducted it | Online refused with MSG-M07.03-08; the payment is reversed first, then the advance |
| Cancellation | Reverse WP-26-K7Q2-0006 | Both lines reversed (dated 25/12/2026): কালাম owed ৳1,200.00 and advance ৳1,000.00 again |
| Concurrency | The owner deducts কালাম's advance on the web while the manager reverses the same advance on the phone, both online | Row lock on the worker's balances: whichever is applied second sees the other's effect; the deduction then fails MSG-M07.03-03, or the reversal fails MSG-M07.03-08 |
| 7 days offline | A phone gives 3 advances and makes 4 payments with deductions over 7 days while the web recorded wages | All applied in creation order; any deduction above the advance at processing time is flagged `advance_overused`; the list shows "আনুমানিক" until sent |
| Module disabled | `agri.labor` is switched off | PG-A27 and the forms are hidden; online saves return `MODULE_DISABLED`; balances on 2020 and 1110 stay and show in M13.04 |
| Permission removed | A data-entry user loses `agri.labor.advance.create` with an advance unsent | The op is rejected with `FORBIDDEN` and listed under Not sent on PG-A66 |
| Closed period | Lock date 30/11/2026 (set 07/12/2026); reversal on 09/12/2026 of an advance dated 25/11/2026 | Reversal dated 01/12/2026 (BR-POST-04); an online advance dated 28/11/2026 gets `PERIOD_LOCKED` (`core.ledger.period_locked`) |
| Mixed digits | Advance "১,০০০", deduction "১০০০.০০" | 1000.00 each (BR-TXT-03) |
| Very large values | An advance of ৳60,000.00 to a worker paid ৳600.00 a day | 100 days of wages: MSG-M07.03-15 asks to confirm; an amount above 999,999,999,999.99 is refused with `core.validation.max` |

**10. API**

```
POST /businesses/{b}/wage-advances                                  agri.labor.advance.create
→ { "id": "0194a1…v51", "number": "WA-26-K7Q2-0001", "party_id": "…p13", "voucher_date": "2026-12-19",
    "amount": "1000.00", "account_id": "…a1010", "notes": "ছেলের চিকিৎসার জন্য" }
← 201 { "id": "0194a1…v51", "status": "posted", "owed_after": "0.00", "advance_after": "1000.00", "flags": [], "version": 1 }
POST /businesses/{b}/wage-payments                                  agri.labor.wage.pay
→ { "id": "0194a3…v56", "number": "WP-26-K7Q2-0006", "party_id": "…p13", "voucher_date": "2026-12-25",
    "amount": "200.00", "account_id": "…a1010", "deduct_advance": "1000.00" }
← 201 { "id": "0194a3…v56", "status": "posted", "total": "1200.00", "owed_after": "0.00", "advance_after": "0.00", "flags": [] }
POST /businesses/{b}/wage-payments                                  agri.labor.wage.pay + agri.labor.advance.create
→ { "id": "0194a2…v55", "number": "WP-26-K7Q2-0005", "party_id": "…p11", "voucher_date": "2026-12-24",
    "amount": "600.00", "account_id": "…a1010",
    "excess_advance": { "id": "0194a2…v52", "number": "WA-26-K7Q2-0002", "amount": "400.00" } }
← 201 { "id": "0194a2…v55", "status": "posted", "total": "600.00", "wage_advance_id": "0194a2…v52",
        "owed_after": "0.00", "advance_after": "400.00", "flags": [] }
POST /businesses/{b}/advance-returns                                agri.labor.advance.create
→ { "id": "0194a4…v58", "number": "AR-26-K7Q2-0001", "party_id": "…p11", "voucher_date": "2026-12-28",
    "amount": "400.00", "account_id": "…a1010" }
← 201 { "id": "0194a4…v58", "status": "posted", "advance_after": "0.00", "flags": [] }
GET  /businesses/{b}/wage-dues?as_of=2026-12-24&filter[date_from]=2026-12-01&filter[state]=all&limit=50   agri.labor.wage.view
← 200 { "items": [ { "party_id": "…p13", "name": "কালাম", "owed": "1200.00", "advance": "1000.00", "net": "200.00",
                     "oldest_unpaid_on": "2026-12-22", "advance_since": "2026-12-19",
                     "period": { "billed": "1200.00", "paid": "0.00", "advanced": "1000.00", "recovered": "0.00" } } ],
        "totals": { "owed": "1450.00", "advance": "1400.00" }, "next_cursor": "…" }
POST /businesses/{b}/vouchers/{id}/reverse                          agri.labor.advance.reverse (WA, AR); agri.labor.wage.reverse (WP)
→ { "reason": "ভুল লোকের নামে লেখা হয়েছিল" }
Errors: VALIDATION_FAILED (MSG-M07.03-03, MSG-M07.03-07, MSG-M07.03-08, MSG-M07.02-05; total or due sent, rule server_computed;
        set-off on another account or party), INVALID_TRANSITION (already reversed; payment linked to an attendance row),
        PERIOD_LOCKED, FORBIDDEN, MODULE_DISABLED, VERSION_CONFLICT
```

In `/wage-payments`, `amount` is the money part and `deduct_advance` the set-off part, both typed by the user; `total` is computed by the server. Sync: entity `voucher` adds the types `wage_advance` and `advance_return` (`create`, `reverse`); the `wage_payment` create op adds `deduct_advance` and `excess_advance` (the advance is created by the same op, in the same transaction); `party_balance` rows on 1110 are pulled as in Part 3b. Numbers are made on the phone (`WA-26-K7Q2-0001`, `AR-26-K7Q2-0001`); the web uses `SRV0`.

**11. Audit events:** `agri.labor.advance.given` (worker, amount, account), `.returned`, `.reversed` (reason), `.overused` (flag set through sync); `agri.labor.wage.paid` adds the deduction and the linked excess advance. Postings are audited by the Ledger (M13.11).

**12. AI:** Hook only. In the R1 beta the AI entry (M36.02, MS4) drafts only the types of BR-M36.02-01; wage advances, advance returns and wage payments are not among them. Words such as "কালামকে এক হাজার টাকা অগ্রিম দিলাম" are answered `failed` with `unsupported_type` and a button to the manual form (FR-M36.02-25). Wage advances are a candidate for a later release in OI-151.

**13. Acceptance criteria**

AC-M07.03-01. Given কালাম is owed ৳0.00, when রহিম gives him ৳1,000.00 in cash on 19/12/2026, then WA-26-K7Q2-0001 posts Dr 1110 ৳1,000.00 (party কালাম) / Cr 1010 ৳1,000.00, no line carries an `operation_id`, and PG-A27 shows কালাম with "অগ্রিম ৳১,০০০.০০".

AC-M07.03-02. Given কালাম is owed ৳1,200.00 and holds ৳1,000.00, when রহিম pays on 25/12/2026 with the proposed deduction of ৳1,000.00 and ৳200.00 in cash, then WP-26-K7Q2-0006 of total ৳1,200.00 posts Dr 2020 ৳1,200.00 / Cr 1110 ৳1,000.00 / Cr 1010 ৳200.00 with rule `wage_payment.v2`, and both his balances are ৳0.00.

AC-M07.03-03 (negative). Given কালাম holds ৳1,000.00, when a manager online saves a payment with a deduction of ৳1,500.00, then `VALIDATION_FAILED` with MSG-M07.03-03 is returned and nothing is posted.

AC-M07.03-04. Given জলিল is owed ৳600.00, when রহিম online pays ৳1,000.00 in cash and accepts MSG-M07.03-04, then WP-26-K7Q2-0005 (৳600.00, Dr 2020 / Cr 1010) and WA-26-K7Q2-0002 (৳400.00, Dr 1110 / Cr 1010) are posted in one transaction and জলিল shows "অগ্রিম ৳৪০০.০০".

AC-M07.03-05 (offline). Given কালাম holds ৳1,000.00 and is owed ৳1,200.00 on the server, when two offline phones each sync a payment deducting ৳1,000.00, then both are posted, the second is flagged `advance_overused` and `overpaid`, কালাম's 1110 balance is −৳1,000.00, and the owner sees MSG-M07.03-14.

AC-M07.03-06 (negative). Given WA-26-K7Q2-0001 was fully deducted by WP-26-K7Q2-0006, when the owner reverses WA-26-K7Q2-0001 online, then MSG-M07.03-08 is returned and nothing is posted.

AC-M07.03-07. Given the state of BR-M07.03-07, when the owner opens PG-A27 on 24/12/2026, then the rows are কালাম (বাকি ৳২০০.০০), আমেনা (বাকি ৳২৫০.০০, oldest unpaid 12/12/2026) and জলিল (অগ্রিম ৳৪০০.০০), and the totals are ৳1,450.00 owed and ৳1,400.00 advanced.

AC-M07.03-08. Given the pay day is Friday and the state of BR-M07.03-07, when 07:00 on 25/12/2026 comes, then NTF-20 shows "২ জনের মোট ৳৪৫০.০০" (net of advances).

AC-M07.03-09 (negative). Given জলিল holds ৳400.00, when a return of ৳500.00 is saved online, then MSG-M07.03-07 is returned; and when কালাম holds an advance of ৳1,000.00, archiving his worker role is refused with MSG-M07.01-05.

---

## 3.25 M08 · Harvest (`agri.harvest`) — MS3 part

| Item | Value |
|---|---|
| Release and milestone | R1 · MS3 (M08.02, M08.04, M08.05). M08.01 (harvest entry) and M08.03 (storage location) are MS2 (Part 3b). |
| Actors | Owner, Manager (other use of crop and its reversal, lot details and lot split), Data entry (harvests and the lots they create, other uses; yield without money), Viewer; System (`StockService`, `CostingService`, `CropResultService` (new, M08.04), the posting service) |
| Depends on | M08.01 and M08.03 (harvest, stores), M06.01 (cycle summary and status), M05.03 (borga share terms), M09.02 (`StockService`, `stock_adjustment`), M09.03 (generic lot rules, `items.track_lots`, `items.track_expiry`, lot picker, lot list PG-A34), M13.07 (costing, true-up), M13.11 (posting), M04.02 and M04.03 (items, units), M12.01 (sales take stock from lots), M06.03 (kept seed used on a cycle), M25.02 and M25.05 (sync) |
| Tables | `lots` (harvest lots), `vouchers` and `voucher_lines` (types `harvest`, `crop_other_use`, and `stock_adjustment` with kind `lot_split`), `stock_movements`, `stock_balances`, `item_costs`, `items` (seed items), `operations`, `ledger_lines` (read) |
| Switch off | The owner may switch `agri.harvest` off (M31.03; default on). When it is off, PG-A29, PG-A30, the lot actions and the yield and result cards disappear; lots, other-use entries, their stock and their postings stay; sales and stock movements still pick the lots under `core.inventory` (M09.03), and a screen that refers to a harvest lot shows its number with MSG-M31.04-03 instead of a link (Part 2b). Cost cards of M06.01 stay under `agri.crop_cycle`. |

Module rules that apply to every feature here (MOD M08, MS3 part): from MS3 every harvest creates its lots in its own transaction, so a sack of paddy can be traced to the plot and crop cycle it came from; a harvest lot carries no cost of its own, its stock is valued at the item's moving average (M13.07); income and cost lines of crop that is sold (M12) or given to another use (M08.05) carry the `operation_id` of the lot it came from, so each crop cycle gets its own sales and profit (Part 1 §5.6), while crop used as seed or input on a cycle (M06.03) is a cost of the consuming cycle; produce leaves stock only by sale (M12), other use (M08.05), use as seed or input on a cycle (M06.03) or a stock movement of M09.02, never silently; nothing here is edited after posting: a mistake is corrected by a reversal and a new entry; quantities, amounts and the references that postings and reports read are columns, not JSONB (Plan rule 19).

### M08.02 · Lot creation and automatic stock-in

**M08.02 · Lot creation and automatic stock-in · MS3 · Agri · M08 (`agri.harvest`) · depends on M08.01, M08.03, M09.02, M09.03, M13.07, M25.02, M25.05 · tables `lots`, `voucher_lines` (`lot_id`, `to_lot_id`), `stock_movements` (`lot_id`), `stock_balances` (`lot_id`), `vouchers` (type `stock_adjustment`, kind `lot_split`) · entity types `voucher/harvest`, `voucher/stock_adjustment`**

**1. Description and user story**

In MS2 a harvest raised stock without lots (M08.01). From MS3 the same harvest also creates lots: one lot for each item of the harvest, numbered `LT-…`, carrying the crop cycle, the harvest date, grade and moisture. Stock-in stays automatic: the harvest's own `harvest_in` movements now carry the lot, so no separate stock entry is ever made. When the crop is later sold or used, the lot tells the books which crop cycle earned the money (Part 1 §5.6). A correction of a harvest keeps its lot numbers, so sacks already marked and sales already made stay right. The owner or manager can record a lot's moisture after drying and can split part of a lot into a new lot, for example after sorting the paddy by grade. The generic lot rules (which items keep lots, expiry, lot status, "লট ছাড়া" stock, the lot list PG-A34, the pick order on sales and uses) are M09.03; this feature covers lots that come from harvests.

As a farmer, I want every harvest's crop to get its own lot number so that when I sell, I know which plot and season it came from and each crop's profit is right. Example (sample): HV-26-K7Q2-0001 of 20/11/2026 creates LT-26-K7Q2-0001: 40 মণ ব্রি ধান ৪৯ from "আমন ২০২৬ – উত্তরের জমি", kept at "বাড়ি".

As a data-entry worker, I want the lot number to appear on the phone the moment I save the harvest, even without internet, so that I can write it on the sacks at the threshing floor.

As a manager, I want to write the moisture of a lot after the paddy has dried, and to separate the poorer part of a lot into its own lot, so that buyers see the right grade.

**2. Input fields**

Lots of a harvest are created by the harvest (PG-A29) with the lot block of M09.03 on its lines; the phone or web page fills the lot's ID and number, and the user types only the lot's expiry date, when the item has `track_expiry` (M09.03). PG-A29 offers no typed lot number: harvest lots always get an `LT` number [PROPOSED]. Grade, moisture and split are on the lot detail (PG-A34 → a harvest lot, actions "মান বদলান" and "ভাগ করুন", Owner and Manager); expiry, made-on date and note are edited there by M09.03.

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `grade` (lot detail) | মান / Grade | select | N | `a` ভালো, `b` মাঝারি, `c` নিম্ন (Part 1 §5.6) | The lot's current value | — | `lots.attributes.grade` | Y |
| `moisture_pct` (lot detail) | আর্দ্রতা (%) / Moisture (%) | number | N | 0.0–100.0, one decimal | The lot's current value | — | `lots.attributes.moisture_pct` | Y |
| `version` (lot detail) | — | integer | Y on update | Current `lots.version` (M09.03, FR-ID-05) | — | — | `lots.version` | Y |
| `stock_location_id` (split) | কোন গুদামে / Store | picker | Y | A store where the lot has a positive balance | The lot's store with the largest balance | — | `voucher_lines.stock_location_id` | Y |
| `qty`, `unit_id` (split) | কতটা আলাদা করবেন / Quantity to split off | quantity + unit | Y | 0.001 up to less than the lot's balance in that store (MSG-M08.02-04); a unit with a known factor (BR-UNIT-01) | The business's `crop_display_unit` | — | `voucher_lines.qty`, `unit_id`, `factor`, `qty_base` | Y |
| `new_grade`, `new_moisture_pct` (split) | নতুন লটের মান ও আর্দ্রতা / Grade and moisture of the new lot | select, number | N | As above | The old lot's values | — | `lots.attributes` of the new lot | Y |
| `notes` (split) | কেন আলাদা করলেন / Why | string | N | ≤ 500 characters | — | — | `vouchers.notes` | Y |
| `reason` (split reversal) | বাতিলের কারণ / Reason | string | Y on reverse | 10–250 characters | — | — | `vouchers.reversal_reason` | Y |

On the harvest, the first line of each item carries the new lot (`lines[].lot`: `id`, `lot_no`, and `expiry_date` when needed) and later lines of the same item carry its `lot_id` (FR-M08.02-16). The split line carries the old lot as `lot_id` and the new lot as `to_lot` (`id`, `lot_no`, `attributes`). No request carries an amount or a unit cost.

**3. Workflow and functional requirements**

Harvest with lots:

1. On PG-A29, as soon as an item line is added, the phone allocates that item's lot: a client UUID and the next number `LT-<FY>-<DEVICE>-<SEQ>` (§3.0.10). Two lines of the same item into two stores show the same lot number.
2. Save (offline allowed) writes the voucher, its lines with their lots, and one op. The server, in the harvest's transaction (M08.01 step 6), passes each `harvest_in` movement with its lot to `StockService`, which creates the new lot with the first movement (M09.03) and sets `voucher_lines.lot_id`.
3. The saved harvest shows MSG-M08.02-01 with the lot numbers; the cycle detail (PG-A22, tab ফসল) lists the cycle's lots with their current balances.

Grade and moisture (Owner, Manager): PG-A34 → harvest lot → "মান বদলান": grade, moisture; saved with `version`; nothing is posted.

Lot split (Owner, Manager): PG-A34 → harvest lot → "ভাগ করুন": store, quantity, the new lot's grade and moisture; save creates one `stock_adjustment` voucher of kind `lot_split` and a new lot; the screen shows MSG-M08.02-05.

FR-M08.02-01. Every harvest saved from MS3 on shall create one lot for each item of the harvest (each main-crop item and each by-product) whose item has `items.track_lots` = true (M09.03); lines of the same item into different stores shall share that lot.

FR-M08.02-02. A harvest lot shall be created by `StockService` (M09.03) in the harvest's transaction with `id` = the UUID made by the phone or web page, `lot_no` = `LT-<FY>-<DEVICE>-<SEQ>` from the device that created the harvest (web: `SRV0`; FY of the harvest date), `source_type` = `harvest`, `source_id` = the harvest voucher, `operation_id` = the harvest's crop cycle, `lot_date` = the harvest date, `attributes.grade` and `attributes.moisture_pct` copied from the harvest (M08.01), `expiry_date` by FR-M08.02-03, and `status` = `open`.

FR-M08.02-03. When a harvested item has `items.track_expiry` = true, its lot block shall carry the expiry date by the rules of M09.03; harvest lots of other items have no expiry date.

FR-M08.02-04. Each harvest line and each of its `harvest_in` movements shall carry the lot of its item; `stock_balances` shall hold the quantity per item, lot and store (Part 1 §5.3).

FR-M08.02-05. The harvest form shall show the lot number under each item line as soon as it is allocated, and the saved harvest shall show MSG-M08.02-01.

FR-M08.02-06. A reversal of a harvest (not a correction) shall take the same lots out at the original unit costs (BR-M13.07-10). A lot from which nothing was ever taken then becomes `void` by the status rules of M09.03 and its detail shows MSG-M08.02-03; a lot that already gave stock out does not become `void` (FR-M09.03-11); a lot is never deleted and its number is never reused.

FR-M08.02-07. "ঠিক করুন" (FR-M08.01-10) shall keep the lot of every item that is in both the old and the new harvest: the reversal and the new `harvest_in` movements carry the same `lot_id`, `lots.source_id` moves to the new harvest, and `lot_date`, grade and moisture are taken from the new harvest (MSG-M08.02-02). An item only in the old harvest keeps its lot with the reversal only; an item only in the new harvest gets a new lot. The online stock check of FR-M08.01-11 shall be made on the net change per lot and store.

FR-M08.02-08. Harvest lots shall follow the lot statuses of M09.03 (`open`, `depleted`, `void`). A lot kept by a correction (FR-M08.02-07) never becomes `void`, because the harvest that made it is replaced, not only reversed.

FR-M08.02-09. A holder of `agri.harvest.lot.update` may change the grade and moisture of a harvest lot through the lot update of M09.03, sending its `version` (FR-ID-05); the harvest voucher keeps the values recorded at harvest; nothing is posted. A request that changes grade or moisture needs this key; expiry, made-on date and note need the key of M09.03; a request with both needs both. Grade and moisture of lots whose `source_type` is not `harvest` are refused with MSG-M08.02-07.

FR-M08.02-10. A holder of `agri.harvest.lot.split` may split part of a harvest lot's balance in one store into a new lot. The split shall be one `stock_adjustment` voucher (SA) with one line of `adjust_kind` = `lot_split` (new value), `lot_id` = the old lot, `to_lot_id` (new column) = the new lot and the same store; it writes `transfer_out` from the old lot and `transfer_in` into the new lot with one `transfer_group_id`, equal base quantities and the same unit cost (FR-M09.02-05), and no ledger entry. This is the only transfer whose two movements carry different lots. The new lot is carried on the line as `to_lot` (the lot block of M09.03), copies `source_type`, `source_id`, `operation_id`, `lot_date` and `expiry_date` of the old lot, and gets its own number from the splitting device and the grade and moisture entered.

FR-M08.02-11. A split shall leave part of the old lot in that store: a quantity equal to or above the store balance of the lot is refused with MSG-M08.02-04 online. Through sync it is accepted and never re-picked onto another lot (the re-pick of M09.03 does not apply to `lot_split`); if the old lot's balance in that store has meanwhile become smaller, the `transfer_out` stays on the old lot with `shortage` (FR-M09.02-04).

FR-M08.02-12. A lot split shall be reversed only as a whole, with `agri.harvest.lot.split` and a reason, dated by BR-POST-04; online it is refused with `INSUFFICIENT_STOCK` when the new lot no longer holds the split quantity in that store (BR-POST-06).

FR-M08.02-13. The cycle detail (PG-A22, tab ফসল) and PG-W10 shall list the cycle's lots, newest first: number, item, date, grade, moisture, current balance per store, quantity sold (M12) and used (M08.05). Every lot picker shall label a harvest lot by BR-M08.02-03.

FR-M08.02-14. From MS3, the quantity Q of the completion true-up (BR-M13.07-08) shall be max(0, Σ balance of the cycle's lots of the item in every store) at completion, instead of the item's whole quantity on hand; when the cycle's harvests of that item have no lots, Q stays the item's quantity on hand [PROPOSED-G4].

FR-M08.02-15. Stock from harvests posted before M08.02 is deployed has no lot: it is the "লট ছাড়া" stock of M09.03, shown and picked by its rules. No migration job assigns lots to it, so its sales and uses carry no crop cycle [ASSUMPTION — OI-95].

FR-M08.02-16. Lot IDs and numbers allocated on a phone shall travel inside the harvest op, on its lines (the lot block of M09.03), so that a sale or other use made on the same phone before sync can refer to the lot; that op depends on the harvest op (M25.02), and if the harvest op is rejected the dependent op gets `DEPENDENCY_REJECTED`.

**4. Business rules**

BR-M08.02-01. Lots of the sample harvests (lots exist as if MS3 was live when the harvests were saved; by-product straw is the item খড়, type `crop`, which keeps lots by default):

| Harvest | Date | Item | Lot | Quantity | Stores at harvest | Crop cycle | Grade, moisture |
|---|---|---|---|---|---|---|---|
| HV-26-K7Q2-0001 | 20/11/2026 | ব্রি ধান ৪৯ | LT-26-K7Q2-0001 | 1,600.000 kg (40 মণ) | বাড়ি 1,600.000 | CC-26-K7Q2-0003 | `a`, 14.0 |
| HV-26-K7Q2-0002 | 25/11/2026 | বিনা ধান ৭ | LT-26-K7Q2-0002 | 1,200.000 kg (30 মণ) | মাঠ 1,200.000 (moved to বাড়ি on 27/11/2026, M08.03) | CC-26-K7Q2-0005 | — |
| HV-26-K7Q2-0002 | 25/11/2026 | খড় | LT-26-K7Q2-0003 | 900.000 kg | বাড়ি 900.000 (default store of a by-product, BR-M08.03-01) | CC-26-K7Q2-0005 | — |
| HV-26-K7Q2-0003, corrected by HV-26-SRV0-0001 | 28/11/2026 | ব্রি ধান ৪৯ | LT-26-K7Q2-0004 | 900.000 kg (22.5 মণ) | বাড়ি 600.000, হাটের গুদাম 300.000 | CC-26-K7Q2-0003 | `a`, 41.0, then 14.0 after the correction |
| HV-26-K7Q2-0003, corrected by HV-26-SRV0-0001 | 28/11/2026 | খড় | LT-26-K7Q2-0005 | 1,500.000 kg | বাড়ি 1,500.000 | CC-26-K7Q2-0003 | `a`, 41.0, then 14.0 |

BR-M08.02-02. Balances of ব্রি ধান ৪৯ on 09/12/2026 (sample). The 800.000 kg sold on 26/11/2026 came from LT-26-K7Q2-0001. Before SL-26-K7Q2-0042: LT-26-K7Q2-0001 800.000 kg in "বাড়ি"; LT-26-K7Q2-0004 600.000 kg in "বাড়ি" and 300.000 kg in "হাটের গুদাম"; item total 1,700.000 kg worth ৳25,908.00 (average 15.2400, BR-M13.07-08). SL-26-K7Q2-0042 (M12.01) takes 200.000 kg (5 মণ) from LT-26-K7Q2-0001: after it, LT-26-K7Q2-0001 holds 600.000 kg and the item 1,500.000 kg worth ৳22,860.00. The lot carries no cost: the 200.000 kg leave at the item average, round₂(200 × 15.2400) = ৳3,048.00.

BR-M08.02-03. Lot label [PROPOSED]. A harvest lot is shown as "{lot_no} · {item} · {cycle name} · {lot date} · {grade} · {balance in the chosen store}", for example "LT-26-K7Q2-0001 · ব্রি ধান ৪৯ · আমন ২০২৬ – উত্তরের জমি · ২০/১১/২০২৬ · ভালো · ১৫ মণ" on 09/12/2026 after SL-26-K7Q2-0042. The pick order is that of M09.03: for produce the oldest lot date first, so in "বাড়ি" LT-26-K7Q2-0001 (20/11/2026) comes before LT-26-K7Q2-0004 (28/11/2026).

BR-M08.02-04. Correction keeps lots (sample, BR-M08.01-07). On 29/11/2026 HV-26-K7Q2-0003 is corrected by HV-26-SRV0-0001 (moisture 41.0 → 14.0). Both harvests have ব্রি ধান ৪৯ and খড়, so LT-26-K7Q2-0004 and LT-26-K7Q2-0005 are kept: their `source_id` becomes HV-26-SRV0-0001 and their moisture 14.0. No `LT-26-SRV0-…` number is used. Net change per lot and store is zero.

BR-M08.02-05. Why lots are kept (what-if sample): had 200.000 kg of LT-26-K7Q2-0004 been sold from "বাড়ি" before the correction, a new lot for the new harvest would leave LT-26-K7Q2-0004 at 400 − 600 = −200.000 kg in "বাড়ি" and the new lot at +600.000 kg, and the sale would point to a lot that no longer exists in stock. With the lot kept, the net change in "বাড়ি" is 0 and LT-26-K7Q2-0004 still holds 400.000 kg there.

BR-M08.02-06. Lot split (sample). On 12/12/2026 সেলিম sorts the paddy of LT-26-K7Q2-0004 in "বাড়ি" (560.000 kg after 40.000 kg were kept as seed on 10/12/2026, M08.05) and finds 5 মণ with many empty grains. On the web he splits 200.000 kg into a new lot, grade `c`, moisture 14.0. Voucher SA-26-SRV0-0003 (kind `lot_split`) creates LT-26-SRV0-0001; LT-26-K7Q2-0004 keeps 360.000 kg in "বাড়ি" and 300.000 kg in "হাটের গুদাম". The new lot has the same cycle CC-26-K7Q2-0003, `source_id` HV-26-SRV0-0001 and `lot_date` 28/11/2026. The quantity and value of ব্রি ধান ৪৯ do not change (1,460.000 kg, ৳22,250.40). A split is also how a farmer who sorts one harvest into grades gives each grade its own lot, while the harvest keeps one grade (OI-90).

BR-M08.02-07. True-up quantity from lots (what-if sample, FR-M08.02-14). Suppose that on 05/12/2026, besides the 1,700.000 kg of CC-26-K7Q2-0003, 300.000 kg of ব্রি ধান ৪৯ from a purchase lot were also in stock. With the item's quantity on hand, Q = 2,000.000 kg and the true-up would move round₂(600.00 × min(1, 2,000 ÷ 2,500)) = ৳480.00, part of it onto crop the cycle never grew. With the cycle's lots, Q = 800 + 900 = 1,700.000 kg and the true-up moves round₂(600.00 × 1,700 ÷ 2,500) = ৳408.00, as in BR-M13.07-08. In the running sample no other ব্রি ধান ৪৯ is in stock, so both give ৳408.00.

**5. Ledger and stock effect**

The harvest posts as in M08.01 (`harvest.v1`; Dr 1210 / Cr 5900, balanced, unchanged). This feature only adds the lot to its movements. Movements of HV-26-SRV0-0001 (the corrected harvest 2):

| Item | Lot | Store | movement_type | qty_base | unit_cost | total_cost |
|---|---|---|---|---|---|---|
| ব্রি ধান ৪৯ | LT-26-K7Q2-0004 | বাড়ি | `harvest_in` | +600.000 | 15.0000 | 9,000.00 |
| ব্রি ধান ৪৯ | LT-26-K7Q2-0004 | হাটের গুদাম | `harvest_in` | +300.000 | 15.0000 | 4,500.00 |
| খড় | LT-26-K7Q2-0005 | বাড়ি | `harvest_in` | +1,500.000 | 0.0000 | 0.00 |

Its entry is Dr 1210 ৳13,500.00 / Cr 5900 ৳13,500.00, debit total ৳13,500.00 = credit total ৳13,500.00 (M08.01).

Lot split SA-26-SRV0-0003 of BR-M08.02-06 (no ledger entry; Σ total_cost = 0.00):

| Item | Lot | Store | movement_type | qty_base | unit_cost | total_cost |
|---|---|---|---|---|---|---|
| ব্রি ধান ৪৯ | LT-26-K7Q2-0004 | বাড়ি | `transfer_out` | −200.000 | 15.2400 | −3,048.00 |
| ব্রি ধান ৪৯ | LT-26-SRV0-0001 | বাড়ি | `transfer_in` | +200.000 | 15.2400 | +3,048.00 |

**6. Status flow**

Harvest lot (`lots.status`; `depleted` and back to `open` follow M09.03):

| From | To | Who | Condition | Side effects |
|---|---|---|---|---|
| (new) | `open` | The harvest (`agri.harvest.harvest.create`) or a split (`agri.harvest.lot.split`) | Valid harvest or split | `harvest_in` or `transfer_in` movements |
| `open`, `depleted` | same | "ঠিক করুন" of the harvest (`agri.harvest.harvest.reverse`) | The item is in both the old and the new harvest | `source_id`, `lot_date`, grade and moisture taken from the new harvest (FR-M08.02-07) |
| `open`, `depleted` | `void` | System (M09.03) | The harvest that made the lot is reversed, not corrected, and the lot never had an out-movement (FR-M09.03-11) | MSG-M08.02-03 on the lot detail |

Split voucher (`vouchers.status`, type `stock_adjustment`, kind `lot_split`):

| From | To | Who | Condition | Side effects |
|---|---|---|---|---|
| (new) | `posted` | `agri.harvest.lot.split` | Harvest lot; quantity below the store balance (online); online date after the lock date | Two movements, new lot |
| `posted` | `reversed` | `agri.harvest.lot.split` | Reason; online: the new lot still holds the quantity | Opposite movements at the same unit cost; the new lot becomes `void`, or `depleted` if stock was ever taken from it (FR-M09.03-11) |

**7. Permissions** (§2.3 row "Harvest, lots, other use"; lot details and split are kept with Owner and Manager, like stock adjustments, which §2.3 keeps from Data entry)

| Key | Label (BN / EN) | Owner | Manager | Data entry | Viewer |
|---|---|---|---|---|---|
| `agri.harvest.lot.update` | ফসলের লটের মান ও আর্দ্রতা বদলানো / Change grade and moisture of harvest lots | ✓ | ✓ | — | — |
| `agri.harvest.lot.split` | ফসলের লট ভাগ করা ও ভাগ বাতিল / Split harvest lots and reverse splits | ✓ | ✓ | — | — |

Lots are created with the harvest by `agri.harvest.harvest.create`. Harvest lots are shown on the harvest and cycle screens with `agri.harvest.harvest.view`; the lot list PG-A34 uses the view key of M09.03. For businesses that already have `agri.harvest` on when MS3 is released, the two new keys go to the Owner role only until the owner ticks them for Manager (Part 2b M31.01 step 5, AC-M31.01-04); new businesses get them for Owner and Manager (`default_roles`).

**8. Messages**

| ID | Key | Bangla | English |
|---|---|---|---|
| MSG-M08.02-01 | `agri.harvest.lot.created` | লট নম্বর {lots}; বস্তায় বা গাদায় নম্বরটি লিখে রাখুন | Lot number {lots}; write it on the sacks or the stack |
| MSG-M08.02-02 | `agri.harvest.lot.kept_on_correct` | ঠিক করার পরেও লট নম্বর আগের মতোই থাকল: {lots} | The lot numbers stay the same after the correction: {lots} |
| MSG-M08.02-03 | `agri.harvest.lot.source_reversed` | এই লটের ফসল তোলার এন্ট্রি ({number}) বাতিল হয়েছে, তাই লটে এখন কিছু নেই | The harvest of this lot ({number}) was reversed, so the lot is now empty |
| MSG-M08.02-04 | `agri.harvest.lot.split_whole` | পুরো লট আলাদা করা যায় না; কিছু অংশ রেখে ভাগ করুন, শুধু মান বা আর্দ্রতা বদলাতে "মান বদলান" দিন | A whole lot cannot be split off; keep part of it, or use "Change grade" to change only grade or moisture |
| MSG-M08.02-05 | `agri.harvest.lot.split_done` | {qty} আলাদা করে নতুন লট {lot_no} হলো | {qty} was split off into the new lot {lot_no} |
| MSG-M08.02-06 | `agri.harvest.lot.updated` | লট {lot_no}-এর মান ও আর্দ্রতা বদলানো হলো | The grade and moisture of lot {lot_no} were changed |
| MSG-M08.02-07 | `agri.harvest.lot.not_harvest_lot` | এটি ফসল তোলার লট নয়; এর মান বা আর্দ্রতা বদলানো বা ভাগ করা যাবে না | This is not a harvest lot; its grade or moisture cannot be changed and it cannot be split |

**9. Edge cases**

| Category | Case | Expected behaviour |
|---|---|---|
| Empty data | The owner has switched lots off for খড় (`items.track_lots` = false, M09.03) | The straw line gets no lot (`lot_id` NULL); the paddy line still gets its lot |
| Empty data | "মান বদলান" saved with no field changed | Nothing is sent; no new `version` |
| Duplicates | রহিম's and সেলিম's phones both create harvests offline | Their lot numbers carry different device codes (K7Q2, M3XR), so they never clash; the harvests themselves may be flagged `possible_duplicate` (M08.01) |
| Duplicates | The same harvest op is sent twice after a lost response | Replayed by `op_id` (FR-ID-03); one set of lots |
| Duplicates | A client sends a lot `id` that already belongs to another record | `ID_CONFLICT` (FR-ID-02); the harvest is not saved |
| Deleting a referenced record | The owner tries to delete CC-26-K7Q2-0003, which has lots | Refused with MSG-M41.01-04 (FR-M41.01-07 counts lots) |
| Deleting a referenced record | The variety ব্রি ধান ৪৯ is archived while LT-26-K7Q2-0001 has stock | The lot stays pickable for sales and uses until it is empty; new harvests cannot pick the item |
| Cancellation | The manager opens "ভাগ করুন" and closes it | Nothing changes |
| Cancellation | A harvest is reversed (not corrected) before anything was taken from its lots | Its lots are emptied and become `void` (M09.03), with MSG-M08.02-03 on their detail |
| Concurrency | On 12/12/2026 the manager splits 200.000 kg of LT-26-K7Q2-0004 in "বাড়ি" (560.000 kg) online, while a phone offline sells 500.000 kg naming the same lot and store | The split is applied first and leaves 360.000 kg; when the sale arrives through sync it takes 360.000 kg from LT-26-K7Q2-0004 and the other 140.000 kg from LT-26-K7Q2-0001, the first other lot of the store by the re-pick of M09.03 (flag `lot_repicked`); no shortage, because "বাড়ি" holds 1,160.000 kg of ব্রি ধান ৪৯ |
| Concurrency | The same split made offline reaches the server after that sale | The split is never re-picked: its `transfer_out` stays on LT-26-K7Q2-0004 with `shortage` (FR-M08.02-11); the owner counts the lot |
| Concurrency | Owner and manager change the same lot's moisture at once | The second online save gets `VERSION_CONFLICT`; through sync the M25.04 conflict rules apply |
| 7 days offline | A phone records a harvest and then a sale from its new lot, all offline | The sale op depends on the harvest op; both apply in order; if the harvest op is rejected, the sale gets `DEPENDENCY_REJECTED` (FR-M08.02-16) |
| Module disabled | `agri.harvest` switched off | Lots and their balances stay; "মান বদলান" and "ভাগ করুন" disappear; sales still pick the lots (M09.03) |
| Permission removed | The manager loses `agri.harvest.lot.split` while a split waits offline | The op is rejected with `FORBIDDEN` and shown in Not sent; no lot is created |
| Closed period | Lock date 30/11/2026; an online split dated 28/11/2026 | `PERIOD_LOCKED` (as M09.02 for transfers); the user dates it today |
| Closed period | The same split made offline | Accepted and flagged `posted_late`; the movements keep the date 28/11/2026 |
| Mixed digits | Split quantity "৫" মণ, moisture "১৩.৫" | 200.000 kg; 13.5 (BR-TXT-03) |
| Very large values | A harvest of 500 lines over 250 items | 250 lots in one transaction (within `ledger.max_lines_per_entry`); a device's lot sequence past 9999 continues with 5 digits (§3.0.10) |

**10. API**

```
POST /businesses/{b}/harvests                                                       agri.harvest.harvest.create
→ { "id": "0193f0…h01", "operation_id": "…c03", "voucher_date": "2026-11-20", "meta": { "grade": "a", "moisture_pct": "14.0" },
    "lines": [ { "item_id": "…i49", "qty": "40", "unit_id": "…maund", "stock_location_id": "…s01",
                 "lot": { "id": "0193f0…l01", "lot_no": "LT-26-K7Q2-0001" } } ] }
← 201 { "id": "0193f0…h01", "number": "HV-26-K7Q2-0001", "total": "24000.00",
        "lines": [ { "line_no": 1, "item_id": "…i49", "lot_id": "0193f0…l01", "lot_no": "LT-26-K7Q2-0001", "line_role": "main",
                     "qty_base": "1600.000", "amount": "24000.00" } ] }
Two lines of one item (HV-26-K7Q2-0003): line 1 { …, "stock_location_id": "…s01", "lot": { "id": "0193f0…l04", "lot_no": "LT-26-K7Q2-0004" } },
                                         line 2 { …, "stock_location_id": "…s02", "lot_id": "0193f0…l04" }
GET   /businesses/{b}/operations/{id}/lots?filter[status]=open                       agri.harvest.harvest.view
← 200 { "items": [ { "id": "…l04", "lot_no": "LT-26-K7Q2-0004", "item_id": "…i49", "lot_date": "2026-11-28",
                     "attributes": { "grade": "a", "moisture_pct": "14.0" }, "status": "open",
                     "balances": [ { "stock_location_id": "…s01", "qty_base": "600.000" }, { "stock_location_id": "…s02", "qty_base": "300.000" } ],
                     "sold_qty_base": "0.000", "used_qty_base": "0.000" } ], "next_cursor": null }
PATCH /businesses/{b}/lots/{id}                         agri.harvest.lot.update (grade, moisture; other fields M09.03)
→ { "version": 1, "attributes": { "grade": "a", "moisture_pct": "13.5" }, "base_values": { "attributes": { "moisture_pct": "14.0" } } }
← 200 { "id": "…l04", "lot_no": "LT-26-K7Q2-0004", "attributes": { "grade": "a", "moisture_pct": "13.5" }, "version": 2 }
POST  /businesses/{b}/lots/{id}/split                                                agri.harvest.lot.split
→ { "voucher_id": "0193f4…v03", "voucher_date": "2026-12-12", "stock_location_id": "…s01", "qty": "5", "unit_id": "…maund",
    "to_lot": { "id": "0193f4…l21", "attributes": { "grade": "c", "moisture_pct": "14.0" } }, "notes": "চিটা বেশি" }
← 201 { "voucher": { "id": "0193f4…v03", "number": "SA-26-SRV0-0003", "status": "posted" },
        "to_lot": { "id": "0193f4…l21", "lot_no": "LT-26-SRV0-0001", "status": "open" }, "unit_cost": "15.2400" }
POST  /businesses/{b}/vouchers/{id}/reverse                                           agri.harvest.lot.split (kind lot_split)
Errors: VALIDATION_FAILED (MSG-M08.02-04, -07; expiry missing, M09.03), VALIDATION_FAILED (rule `server_computed`: unit cost sent),
        VERSION_CONFLICT, ID_CONFLICT, INSUFFICIENT_STOCK, PERIOD_LOCKED, FORBIDDEN, MODULE_DISABLED
```

On the web `lot_no` is left out and the server allocates `LT-26-SRV0-…`. Sync: the harvest op (entity `voucher`, type `harvest`) carries its new lots on its lines (M09.03); a grade or moisture change is a push `update` of the entity `lot` (M09.03), checked against `agri.harvest.lot.update`; a split is a push `create` of the entity `voucher` (type `stock_adjustment`, kind `lot_split`) whose line carries the new lot as `to_lot`, and its reversal a push `reverse`. "ঠিক করুন" sends no new lot for kept items (FR-M08.02-07).

**11. Audit events:** `agri.harvest.lot.updated` (old and new grade and moisture), `agri.harvest.lot.split` (old and new lot, store, quantity, voucher), `agri.harvest.lot.split_reversed` (reason). Lot creation is part of `agri.harvest.harvest.posted` (the payload adds the lot IDs and numbers); the kept lots of a correction are listed in `agri.harvest.harvest.corrected`.

**12. AI:** Hook only. In the R1 beta the AI entry (M36.02, MS4) drafts only the types of BR-M36.02-01; a harvest and its lots are not among them. Words describing a harvest are answered `failed` with `unsupported_type` and a button to the manual form, PG-A29 (FR-M36.02-25), where lots are made as in this feature. Harvests are a candidate for a later release in OI-151.

**13. Acceptance criteria**

AC-M08.02-01 (offline). Given রহিম's phone is offline, when he saves 40 মণ ব্রি ধান ৪৯ for CC-26-K7Q2-0003 into "বাড়ি" on 20/11/2026, then the phone shows LT-26-K7Q2-0001 at once, and after sync the lot exists with `source_type` `harvest`, `source_id` HV-26-K7Q2-0001, `operation_id` CC-26-K7Q2-0003, `lot_date` 20/11/2026, grade `a`, moisture 14.0, and a balance of 1,600.000 kg in "বাড়ি", and the voucher line and the `harvest_in` movement carry its `lot_id`.

AC-M08.02-02. Given the harvest of BR-M08.01-02, when it is saved, then exactly two lots exist for it: one for ব্রি ধান ৪৯ with balances 600.000 kg in "বাড়ি" and 300.000 kg in "হাটের গুদাম", and one for খড় with 1,500.000 kg in "বাড়ি".

AC-M08.02-03 (concurrency). Given 200.000 kg of LT-26-K7Q2-0004 were sold from "বাড়ি", when HV-26-K7Q2-0003 is corrected by HV-26-SRV0-0001 with the same lines, then the correction is accepted, LT-26-K7Q2-0004 and LT-26-K7Q2-0005 keep their numbers with `source_id` HV-26-SRV0-0001, no new lot exists, and LT-26-K7Q2-0004 holds 400.000 kg in "বাড়ি".

AC-M08.02-04 (negative). Given LT-26-K7Q2-0004 holds 560.000 kg in "বাড়ি", when the manager splits 560.000 kg there online, then `VALIDATION_FAILED` with MSG-M08.02-04 is returned and nothing changes; and when a data-entry user calls the split API, then `FORBIDDEN` is returned.

AC-M08.02-05. Given the state of BR-M08.02-06, when সেলিম splits 200.000 kg with grade `c` on 12/12/2026, then SA-26-SRV0-0003 posts `transfer_out` −200.000 kg from LT-26-K7Q2-0004 and `transfer_in` +200.000 kg into LT-26-SRV0-0001, both at 15.2400 with one `transfer_group_id`, no ledger entry exists, and ব্রি ধান ৪৯ stays at 1,460.000 kg worth ৳22,250.40.

AC-M08.02-06 (negative). Given 150.000 kg of LT-26-SRV0-0001 have been used, when the owner reverses SA-26-SRV0-0003 online, then `INSUFFICIENT_STOCK` is returned and nothing changes.

AC-M08.02-07. Given the what-if of BR-M08.02-07 (300.000 kg of ব্রি ধান ৪৯ from a purchase lot also in stock), when CC-26-K7Q2-0003 is completed on 05/12/2026, then the true-up uses Q = 1,700.000 kg and posts Dr 1210 / Cr 5900 ৳408.00, not ৳480.00.

AC-M08.02-08 (negative). Given LT-26-K7Q2-0004 at `version` 2 after the owner changed its moisture from 14.0 to 13.5, when a manager sends a moisture change to 13.0 with `version` 1 and base value 14.0, then `VERSION_CONFLICT` is returned (the same field changed on both sides, M25.04); and when the same user sends a grade for a purchase lot, then `VALIDATION_FAILED` with MSG-M08.02-07 is returned.

---

### M08.04 · Yield and crop-wise cost

**M08.04 · Yield and crop-wise cost · MS3 · Agri · M08 (`agri.harvest`) · depends on M06.01, M08.01, M08.02, M08.05, M12.01, M13.07, M13.11, M04.03 · tables `operations`, `vouchers`, `voucher_lines`, `lots`, `stock_balances`, `stock_movements`, `item_costs`, `ledger_lines` (all read) · no entity type**

**1. Description and user story**

This feature answers the farmer's two questions about each crop: how much did I get from the land, and what did each মণ cost me and earn me. For every crop cycle it works out the yield (total and per area unit, against the plan), the cost per মণ and per বিঘা, each cost heading per মণ, the crop sold and used, the profit so far, and the crop still in stock with its value. On borga land it also shows the landlord's share given and what the farmer's own share really cost. Across cycles it compares crops and seasons, adding up varieties under their crop. It posts nothing: every figure is read from harvests, lots, stock and the ledger lines that carry the cycle's `operation_id` (Part 1 §5.6). M06.01 already shows the cycle's cost to date and cost by heading; this feature adds yield, per-unit figures, sales and profit to the same summary, and fills PG-A56. Report export and the report hub entry come with M23.01 in MS4.

As a farmer, I want to see that my Aman paddy cost ৳৬০৯.৬০ a মণ and that I have made ৳১৪,৭৬০ so far so that I know whether to keep the rest or sell. Example (sample): CC-26-K7Q2-0003 on 09/12/2026, after SL-26-K7Q2-0042.

As a borga farmer, I want to see what my own half of the paddy cost me after giving হাসান আলী his share so that I compare borga land with leased land fairly.

As a manager, I want to compare all Aman cycles of this crop year side by side so that I decide which plot and variety to grow next year.

**2. Input fields** (filters only; nothing is stored)

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `crop_year` | ফসল বছর / Crop year | select | N | A crop year that has cycles (`operations.crop_year`) | The crop year that contains today | — | — | Y |
| `season` | মৌসুম / Season | select | N | `kharif2`, `rabi`, `kharif1` or all | All | — | — | Y |
| `item_id` | ফসল / Crop | picker | N | A `crop` (its varieties included) or one `crop_variety` | All | — | — | Y |
| `asset_id` | জমি / Plot | picker | N | A plot of the business | All | — | — | Y |
| `status` | অবস্থা / Status | multi-select | N | Cycle statuses | `active`, `harvesting`, `completed` | — | — | Y |
| `group_by` | একসাথে দেখুন / Group by | select | N | `cycle` (চক্র অনুযায়ী) or `crop` (ফসল অনুযায়ী) | `cycle` | — | — | Y |

**3. Workflow and functional requirements**

1. The cycle detail (PG-A22) shows a "ফলন" card to every holder of `agri.crop_cycle.cycle.view` (harvested, yield per area, against the plan, by-products, crop left in stock by lot) and a "লাভ-ক্ষতি" card only to holders of `core.ledger.ledger.view` (cost per মণ and per বিঘা, sales, cost of crop sold, landlord's share and losses, cost left on the cycle, profit so far, value of crop left). The খরচ tab adds per-মণ and per-বিঘা columns to the cost by heading of M06.01.
2. PG-A56 lists cycles with the filters above, one row per cycle or per crop, with a totals row; tapping a row opens PG-A22. PG-W05 shows the same table on the web.
3. On the phone the figures are computed from synced data by the same rules and marked "আনুমানিক" while this phone has unsent entries of the cycle (FR-M06.01-11).

FR-M08.04-01. `CropResultService::summary(operation_id)` shall return the yield, use, cost-per-unit and result blocks below, and the cycle summary of M06.01 (`GET …/operations/{id}/summary`) shall include them; money fields are left out for a user without `core.ledger.ledger.view` [PROPOSED, OI-80].

FR-M08.04-02. Harvested quantity H shall be Σ `qty_base` of non-reversed `main` lines of the cycle's harvests (FR-M08.01-16); by-products shall be shown per item and never added to H.

FR-M08.04-03. Yield per area shall be round₃(H ÷ `operations.area_dec`) kg per শতাংশ, and round₃(H × factor ÷ `operations.area_dec`) per the business's `area_display_unit`, with the factor in force today (BR-M04.03-01), shown in the crop display unit (মণ and কেজি, BR-M09.01-04). With no area or a zero area, yield per area is not shown and MSG-M08.04-01 explains why; when the display unit has no factor, yield is shown per শতাংশ with MSG-M05.01-06.

FR-M08.04-04. Yield against plan shall be round(H ÷ `planned_qty` × 100) as a whole percent; with no `planned_qty` it is not shown.

FR-M08.04-05. Cost per unit shall be round₄(C ÷ H) per base unit, where C is the production cost of FR-M13.07-05, and round₂(C × crop display factor ÷ H) per display unit (per মণ); with H = 0 it is not shown and MSG-M08.04-02 is shown.

FR-M08.04-06. Cost per area shall be round₂(C × factor ÷ `operations.area_dec`) per display unit of area and round₂(C ÷ `operations.area_dec`) per শতাংশ.

FR-M08.04-07. The cost by heading of M06.01 (BR-M06.01-05) shall add for each production-cost account: per মণ (round₂(amount × crop display factor ÷ H)), per area unit (as FR-M08.04-06) and its share of C as a whole percent, each rounded on its own (so shares may not add to exactly 100).

FR-M08.04-08. Sales of the cycle shall be read from ledger lines with the cycle's `operation_id`: sales = credit − debit on income accounts of subtype `income` (4010, 4020), less debit − credit on 4900 Sales returns; cost of crop sold = debit − credit on 5010; quantity sold = −Σ `qty_base` of `sale_out` and `sale_return_in` movements from the cycle's lots (M12.01, M12.03).

FR-M08.04-09. Uses of crop shall be shown per use kind of M08.05 (quantity and value at cost), with the landlord's share due, given and still to give on borga cycles (FR-M08.05-07).

FR-M08.04-10. Profit so far shall be the crop-cycle profit of M13.06 over the cycle's whole life, Σ (credit − debit) over all income and expense accounts on ledger lines with the cycle's `operation_id` (Part 1 §5.6), so that PG-A22, PG-A56 and the profit and loss of M13.06 show the same figure; it is shown with its parts: sales; cost of crop sold (5010); landlord's share (5175); spoilage and donation (5230, 5240); cost left on the cycle (C − M, BR-M06.01-05); other income and expense of the cycle. The parts shall add up to the profit.

FR-M08.04-11. Crop left in stock shall be max(0, Σ balance) of the cycle's lots per item (FR-M08.02-13), valued at the item's current average cost (round₂(quantity × `item_costs.avg_unit_cost`)) and labelled "খরচ দামে" (MSG-M08.04-07); by-products at zero cost show their quantity only.

FR-M08.04-12. When the cycle has crop left in stock and at least one sale of that item from the cycle's lots, the card shall also show the estimated profit if the rest were sold at the last sale price of that item from the cycle: profit so far + Σ (quantity left × last unit price − value left), marked "আনুমানিক" with MSG-M08.04-04 [PROPOSED, OI-98]. It is controlled by the setting `crop_result.show_if_sold_estimate`.

FR-M08.04-13. On a borga cycle the card shall show the farmer's own share of the main crop, H − share due (BR-M05.03-05), and the cost per unit of that share, round₄(C ÷ (H − due)), with MSG-M08.04-06 [PROPOSED, OI-77].

FR-M08.04-14. A result shall be marked final ("চূড়ান্ত") only when the cycle is `completed` and its lots hold no stock; otherwise it is marked running with MSG-M08.04-03, because later sales, uses and the completion true-up still change it.

FR-M08.04-15. PG-A56 shall list cycles matching the filters with: crop and variety, plot, season, status, area, H, yield per area, C, cost per unit, sales, profit so far, final or running; `group_by` = `crop` shall add up varieties under their crop (`items.parent_id`) and compute every ratio from the sums (Σ H ÷ Σ area, Σ C ÷ Σ H), never as an average of the cycles' ratios; a totals row closes the table; paging uses `limit` and `cursor`.

FR-M08.04-16. PG-A56 shall show, under the table, the production cost of the same crop year that carries no crop cycle (farm-wide wages and other costs, OI-83; lease rent posted with only the plot, OI-76) with MSG-M08.04-05, so that the sum of crop profits is not read as the farm's profit [PROPOSED].

FR-M08.04-17. Quantities (harvest, yield, sold, used, left) shall be shown to every holder of `agri.crop_cycle.cycle.view`; every money figure, cost per unit, sales and profit only to holders of `core.ledger.ledger.view` (OI-80); PG-A56 is for all roles (Part 1 §4.3); Data entry sees quantities only.

FR-M08.04-18. All figures shall be read in one database snapshot (one read-only transaction), so that the parts of FR-M08.04-10 add up even while entries are being posted.

**4. Business rules**

BR-M08.04-01. Cycle results of CC-26-K7Q2-0003 "আমন ২০২৬ – উত্তরের জমি" on 09/12/2026 after SL-26-K7Q2-0042 (sample). Area 33.0000 শতাংশ = 1 বিঘা (BR-M04.03-01, `<pilot upazila>` value 33; the sample business shows land in বিঘা, as in the farm-profile sample of M05.01). Harvests: 1,600.000 + 900.000 = 2,500.000 kg ব্রি ধান ৪৯ (62.5 মণ) against a plan of 2,400.000 kg, and 1,500.000 kg খড়. Earlier sales (sample, as in M13.06): the 800.000 kg sold on 26/11/2026 brought ৳24,000.00 at ৳1,200.00 per মণ and cost ৳12,000.00 at 15.0000 per kg.

| Figure | Calculation | Result |
|---|---|---|
| Yield per শতাংশ | round₃(2,500 ÷ 33) | 75.758 kg |
| Yield per বিঘা | round₃(2,500 × 33 ÷ 33) | 2,500.000 kg = "৬২ মণ ২০ কেজি" |
| Against plan | round(2,500 ÷ 2,400 × 100) | 104% |
| Production cost C | BR-M06.01-05 | ৳38,100.00 |
| Cost per kg | round₄(38,100.00 ÷ 2,500) | 15.2400 |
| Cost per মণ | round₂(38,100.00 × 40 ÷ 2,500) | ৳609.60 |
| Cost per বিঘা | round₂(38,100.00 × 33 ÷ 33) | ৳38,100.00 |
| Cost per শতাংশ | round₂(38,100.00 ÷ 33) | ৳1,154.55 |
| Sales (4010) | 24,000.00 + 6,000.00 | ৳30,000.00 for 1,000.000 kg (25 মণ) |
| Cost of crop sold (5010) | 12,000.00 + 3,048.00 | ৳15,048.00 |
| Cost left on the cycle | C − M = 38,100.00 − 37,908.00 | ৳192.00 |
| Profit so far | 30,000.00 − 15,048.00 − 192.00 | ৳14,760.00 |
| Crop left (lots) | LT-26-K7Q2-0001 600.000 + LT-26-K7Q2-0004 900.000 | 1,500.000 kg (37.5 মণ) |
| Value of crop left | round₂(1,500 × 15.2400) | ৳22,860.00 |
| If the rest sold at the last price | 14,760.00 + 1,500 × 30.0000 − 22,860.00 | ৳36,900.00 "আনুমানিক" |

Check by the ledger (FR-M08.04-10): credits 4010 ৳30,000.00 + 5900 ৳37,908.00 = ৳67,908.00; debits on production-cost accounts ৳38,100.00 + 5010 ৳15,048.00 = ৳53,148.00; profit = 67,908.00 − 53,148.00 = ৳14,760.00. The estimate also equals all crop at ৳1,200.00 per মণ less all cost: 2,500 × 30.0000 − 38,100.00 = ৳36,900.00. The result is running, not final: the cycle is `completed`, but its lots still hold 1,500.000 kg (FR-M08.04-14).

BR-M08.04-02. Cost by heading of the same cycle (FR-M08.04-07):

| Heading | Amount | Per মণ | Per বিঘা | Share |
|---|---|---|---|---|
| 5100 বীজ ও চারা | ৳2,400.00 | ৳38.40 | ৳2,400.00 | 6% |
| 5110 সার | ৳6,800.00 | ৳108.80 | ৳6,800.00 | 18% |
| 5120 বালাইনাশক | ৳1,900.00 | ৳30.40 | ৳1,900.00 | 5% |
| 5130 সেচ | ৳4,500.00 | ৳72.00 | ৳4,500.00 | 12% |
| 5140 মজুরি | ৳13,200.00 | ৳211.20 | ৳13,200.00 | 35% |
| 5150 যন্ত্র ভাড়া | ৳5,100.00 | ৳81.60 | ৳5,100.00 | 13% |
| 5160 জমি চাষ | ৳3,600.00 | ৳57.60 | ৳3,600.00 | 9% |
| 5200 পরিবহন | ৳600.00 | ৳9.60 | ৳600.00 | 2% |
| **Total C** | **৳38,100.00** | **৳609.60** | **৳38,100.00** | **100%** |

BR-M08.04-03. Borga cycle CC-26-K7Q2-0005 "আমন ২০২৬ – নদীর ধারের জমি" on 09/12/2026 after the landlord's share was handed over (M08.05). Sample costs: C = ৳15,600.00, all moved to stock by HV-26-K7Q2-0002 (planned 1,200.000 kg, so the estimate was round₂(15,600.00 × 1,200 ÷ max(1,200 − 0, 1,200)) = ৳15,600.00, 13.0000 per kg, BR-M13.07-07). Area 40.0000 শতাংশ = 1.21 বিঘা.

| Figure | Calculation | Result |
|---|---|---|
| H | HV-26-K7Q2-0002 | 1,200.000 kg (30 মণ), and 900.000 kg খড় |
| Yield per বিঘা | round₃(1,200 × 33 ÷ 40) | 990.000 kg = "২৪ মণ ৩০ কেজি" |
| Landlord's share due, given, to give | BR-M05.03-05; OU-26-K7Q2-0001 | 600.000 kg, 600.000 kg, 0.000 kg |
| Farmer's own share | 1,200 − 600 | 600.000 kg (15 মণ) |
| Cost per মণ of all the crop | round₂(15,600.00 × 40 ÷ 1,200) | ৳520.00 |
| Cost per মণ of the farmer's share | round₂(15,600.00 × 40 ÷ 600) | ৳1,040.00 (26.0000 per kg) |
| Cost per বিঘা | round₂(15,600.00 × 33 ÷ 40) | ৳12,870.00 |
| Profit so far | 5900 credit 15,600.00 − C 15,600.00 − 5175 7,800.00 | −৳7,800.00 (no sale yet) |
| Crop left | LT-26-K7Q2-0002 600.000 kg at 13.0000 | ৳7,800.00; খড় LT-26-K7Q2-0003 900.000 kg at zero cost |

The minus is not a loss of the season: it is the landlord's half, given before any sale. Selling the farmer's 15 মণ above ৳1,040.00 per মণ makes the cycle profitable.

BR-M08.04-04. Crop-wise view (sample, PG-A56, crop year 2026, season খরিফ-২, `group_by` = `crop`): the varieties ব্রি ধান ৪৯ and বিনা ধান ৭ add up under ধান.

| Row | Area | H | Yield per বিঘা | C | Cost per মণ | Profit so far |
|---|---|---|---|---|---|---|
| CC-26-K7Q2-0003 | 33.0000 শতাংশ | 2,500.000 kg | 2,500.000 kg | ৳38,100.00 | ৳609.60 | ৳14,760.00 |
| CC-26-K7Q2-0005 | 40.0000 শতাংশ | 1,200.000 kg | 990.000 kg | ৳15,600.00 | ৳520.00 | −৳7,800.00 |
| **ধান (total)** | **73.0000 শতাংশ (2.21 বিঘা)** | **3,700.000 kg** | **round₃(3,700 × 33 ÷ 73) = 1,672.603 kg** | **৳53,700.00** | **round₂(53,700.00 × 40 ÷ 3,700) = ৳580.54** | **৳6,960.00** |

The totals row is computed from the sums. The average of the two cycles' cost per মণ, (609.60 + 520.00) ÷ 2 = ৳564.80, would be wrong (FR-M08.04-15).

BR-M08.04-05. Not counted in any crop [PROPOSED]: costs posted without a crop cycle, such as farm-wide wages (OI-83) or lease rent paid with only the plot as `asset_id` (OI-76), stay out of every cycle's results. PG-A56 shows their total for the crop year under the table, for example (what-if; in the storyline the 2026–27 rent of PL-002 was paid before the books started and is not in them) "কোনো ফসলে ধরা হয়নি এমন খামারের খরচ: ৳১২,০০০.০০" had the yearly rent of PL-002 been paid through M13.03 with only the plot. The plot's own profit, which includes such rent, is M33.02.

BR-M08.04-06. The figures change when: a harvest is added or reversed (H, C − M); a cost of the cycle is posted or reversed (C); the cycle is completed or reopened (the true-up changes M and the value of crop left); a sale, a sales return or an other use is posted or reversed; the business's area factor changes (per-area figures only, never H or C).

**5. Ledger and stock effect**

None. Everything is read. The ledger example of BR-M08.04-01 balances by construction: the profit is Σ credit − Σ debit of the cycle's income and expense lines, ৳67,908.00 − ৳53,148.00 = ৳14,760.00.

**6. Status flow:** None of its own. The result is "চলমান" (running) or "চূড়ান্ত" (final) by FR-M08.04-14.

**7. Permissions:** No new key. The summary and PG-A56 use `agri.crop_cycle.cycle.view`; every money figure also needs `core.ledger.ledger.view` (Owner, Manager, Viewer; not Data entry, OI-80). Export of PG-A56 comes with M23.01 (MS4).

**8. Messages**

| ID | Key | Bangla | English |
|---|---|---|---|
| MSG-M08.04-01 | `agri.harvest.yield.no_area` | এই চক্রের চাষের জমির পরিমাণ লেখা নেই, তাই জমির হিসাবে ফলন দেখানো যাচ্ছে না | This cycle has no area cultivated, so yield per area cannot be shown |
| MSG-M08.04-02 | `agri.harvest.yield.no_harvest` | এখনো ফসল তোলা হয়নি; প্রতি মণের খরচ ফসল তোলার পরে দেখা যাবে | Nothing harvested yet; the cost per maund appears after the harvest |
| MSG-M08.04-03 | `agri.harvest.yield.running` | হিসাব চলছে: বিক্রি, অন্য ব্যবহার আর চক্র শেষ করার সময় লাভ-ক্ষতি বদলাতে পারে | Running result: sales, other uses and completing the cycle can still change it |
| MSG-M08.04-04 | `agri.harvest.yield.if_sold` | বাকি ফসল শেষ বিক্রির দামে (৳{price} প্রতি {unit}) বিক্রি হলে আনুমানিক লাভ | Estimated profit if the rest is sold at the last price (৳{price} per {unit}) |
| MSG-M08.04-05 | `agri.harvest.yield.farm_wide` | কোনো ফসলে ধরা হয়নি এমন খামারের খরচ: ৳{amount} | Farm costs not counted in any crop: ৳{amount} |
| MSG-M08.04-06 | `agri.harvest.yield.own_share_cost` | জমির মালিকের ভাগ বাদে আপনার ভাগ {qty}; আপনার ভাগের প্রতি {unit} খরচ ৳{cost} | After the landlord's share your share is {qty}; your cost per {unit} is ৳{cost} |
| MSG-M08.04-07 | `agri.harvest.yield.stock_at_cost` | মজুদে আছে {qty}, খরচ দামে ৳{value} | In stock {qty}, ৳{value} at cost |

**9. Edge cases**

| Category | Case | Expected behaviour |
|---|---|---|
| Empty data | A `planned` cycle with no cost and no harvest | The ফলন card shows "০"; no per-unit figure; MSG-M08.04-02 |
| Empty data | A cycle with harvests but no area | Yield per area hidden with MSG-M08.04-01; cost per মণ still shown |
| Duplicates | Two cycles of ব্রি ধান ৪৯ on the same plot in the same season | Both rows are listed; `group_by` = `crop` adds them up as one crop |
| Deleting a referenced record | The variety বিনা ধান ৭ is archived | Its cycles keep their rows, the name marked "(আর্কাইভ)" |
| Cancellation | The only harvest of a cycle is reversed | H becomes 0: per-unit figures disappear and MSG-M08.04-02 is shown; cost stays with the cycle |
| Cancellation | SL-26-K7Q2-0042 is reversed | Sales fall by ৳6,000.00, cost of crop sold by ৳3,048.00 and profit by ৳2,952.00; crop left rises by 200.000 kg |
| Concurrency | PG-A56 is read while a sale of the cycle is being posted | One snapshot (FR-M08.04-18): the row shows either the state before or after the sale, never half of it |
| 7 days offline | A phone with three unsent harvest and sale entries opens PG-A22 | Figures include them from local data, marked "আনুমানিক" (MSG-M31.07-10) until sync; the server's figures then replace them |
| Module disabled | `core.sales` switched off | Sales and cost of crop sold come only from earlier entries; profit still adds up; nothing is hidden that was posted |
| Module disabled | `agri.harvest` switched off | The ফলন and লাভ-ক্ষতি cards disappear; the cost cards of M06.01 stay |
| Permission removed | A Viewer loses `core.ledger.ledger.view` | After the menu refresh only quantities are shown; the summary has no money keys and cached money figures are cleared |
| Closed period | An offline sale of the cycle dated 28/11/2026 arrives after the lock date 30/11/2026 | Posted on 01/12/2026 (`posted_late`); it still carries the lot's `operation_id`, so it counts in the cycle's sales |
| Mixed digits | Crop year typed "২০২৬" in the web filter | Read as 2026 (BR-TXT-03) |
| Very large values | 500 cycles in one crop year | Paged with `limit` and `cursor`; sums use `numeric`, so totals do not lose precision; the totals row is computed on the server over all pages |

**10. API**

```
GET /businesses/{b}/operations/{id}/summary                       agri.crop_cycle.cycle.view (money: + core.ledger.ledger.view)
← 200 { "operation_id": "…c03", "as_of": "2026-12-09T18:40:00+06:00", "status": "completed",
        "area": { "used_dec": "33.0000", "sown_dec": "33.0000" },
        "harvest": { "count": 2, "qty_base": "2500.000", "planned_qty_base": "2400.000",
                     "by_products": [ { "item_id": "…straw", "qty_base": "1500.000" } ] },
        "yield": { "per_dec_base": "75.758", "per_area_unit_base": "2500.000", "area_unit": "bigha", "area_factor": "33.000000",
                   "vs_plan_pct": 104 },
        "crop_left": [ { "item_id": "…i49", "qty_base": "1500.000",
                         "lots": [ { "lot_no": "LT-26-K7Q2-0001", "qty_base": "600.000" }, { "lot_no": "LT-26-K7Q2-0004", "qty_base": "900.000" } ] } ],
        "uses": [], "borga": null,
        "cost": { "production_cost": "38100.00", "moved_to_stock": "37908.00", "left_on_cycle": "192.00",
                  "per_unit_base": "15.2400", "per_crop_unit": "609.60", "per_area_unit": "38100.00",
                  "by_account": [ { "code": "5100", "amount": "2400.00", "per_crop_unit": "38.40", "per_area_unit": "2400.00", "share_pct": 6 }, "…" ] },
        "result": { "sales": "30000.00", "sold_qty_base": "1000.000", "cost_of_sales": "15048.00", "landlord_share": "0.00",
                    "losses": "0.00", "left_on_cycle": "192.00", "other": "0.00", "profit": "14760.00",
                    "crop_left_value": "22860.00", "if_sold": { "unit_price_base": "30.0000", "profit": "36900.00" }, "final": false } }
GET /businesses/{b}/crop-results?filter[crop_year]=2026&filter[season]=kharif2&group_by=crop&limit=25     agri.crop_cycle.cycle.view (money: + core.ledger.ledger.view)
← 200 { "items": [ { "crop_item_id": "…c01", "name": "ধান", "cycles": 2, "area_dec": "73.0000", "qty_base": "3700.000",
                     "yield_per_area_unit_base": "1672.603", "production_cost": "53700.00", "per_crop_unit": "580.54", "profit": "6960.00" } ],
        "totals": { "area_dec": "73.0000", "qty_base": "3700.000", "production_cost": "53700.00", "profit": "6960.00",
                    "not_in_any_cycle": "0.00" }, "next_cursor": null }
Errors: VALIDATION_FAILED (unknown crop year or season), NOT_FOUND, FORBIDDEN, MODULE_DISABLED
```

For a user without `core.ledger.ledger.view`, the responses have no `cost`, `result`, `production_cost`, `per_crop_unit`, `profit` or `not_in_any_cycle` keys. The phone computes the same blocks from its synced harvests, lots, balances and (for ledger viewers) ledger lines; there is no sync entity of its own.

**11. Audit events:** None (read only). Exports are audited with M23.01 in MS4.

**12. AI:** No. Insights on yield come with later releases.

**13. Acceptance criteria**

AC-M08.04-01. Given the state of BR-M08.04-01, when the owner opens CC-26-K7Q2-0003 on 09/12/2026, then the summary shows H 2,500.000 kg, yield per বিঘা 2,500.000 kg ("৬২ মণ ২০ কেজি"), 104% of plan, cost per মণ ৳609.60, sales ৳30,000.00 for 1,000.000 kg, cost of crop sold ৳15,048.00, cost left ৳192.00, profit ৳14,760.00, crop left 1,500.000 kg worth ৳22,860.00, and `final` false.

AC-M08.04-02. Given the borga cycle of BR-M08.04-03 after OU-26-K7Q2-0001, when the manager opens CC-26-K7Q2-0005, then the landlord's share shows due 600.000 kg, given 600.000 kg, to give 0.000 kg, the farmer's share 600.000 kg at ৳1,040.00 per মণ (MSG-M08.04-06), and profit so far −৳7,800.00.

AC-M08.04-03 (negative). Given a data-entry member without `core.ledger.ledger.view`, when the member opens CC-26-K7Q2-0003, then the ফলন card shows H and yield, no লাভ-ক্ষতি card is shown, and the summary response has no `cost` or `result` key.

AC-M08.04-04. Given the cycles of BR-M08.04-04, when PG-A56 is opened with crop year 2026, season খরিফ-২ and `group_by` = `crop`, then one row ধান shows 73.0000 শতাংশ, 3,700.000 kg, cost per মণ ৳580.54 and profit ৳6,960.00.

AC-M08.04-05 (offline). Given a phone holding the cycle's ledger lines records an offline sale of 2 মণ from LT-26-K7Q2-0004, when PG-A22 is opened before sync, then sales, cost of crop sold and crop left include the sale and are marked "আনুমানিক"; after sync they equal the server's figures.

AC-M08.04-06 (negative). Given CC-26-K7Q2-0007 has cost but no harvest, when the owner opens its summary, then no cost per মণ, no yield per area and no estimate are returned, and MSG-M08.04-02 is shown.

---

### M08.05 · Other use of crop: own use, seed kept, landlord's share, donation, spoilage

**M08.05 · Other use of crop: own use, seed kept, landlord's share, donation, spoilage · MS3 · Agri · M08 (`agri.harvest`) · depends on M08.02, M05.03, M06.01, M09.02, M09.03, M13.07, M13.11, M04.02, M25.02, M25.05 · tables `vouchers`, `voucher_lines` (type `crop_other_use`), `stock_movements`, `stock_balances`, `item_costs`, `lots`, `items` (seed items), `ledger_entries`, `ledger_lines` · entity type `voucher/crop_other_use`**

**1. Description and user story**

Much of a farmer's crop never reaches a buyer. The family eats some, some paddy is kept as seed for next season, the landlord of borga land takes his share, some is given away, and some rots. Each of these takes crop out of stock and has a different meaning in the books. This feature records them on one screen (PG-A30) as an "other use of crop" voucher (OU): the crop, the lot, the store, the quantity and what was done with it. The stock leaves at the item's average cost and the posting depends on the use: own use is the owner's drawing, kept seed moves into input stock as a seed item, the landlord's share and losses are costs of the crop cycle. On borga land the cycle shows how much of the landlord's share has been given. Weight lost while paddy dries is not an other use; it stays a M09.02 adjust-out with the reason "শুকানোর ঘাটতি" (OI-89), and the lot's moisture after drying is recorded with M08.02.

As a borga farmer, I want to record that I gave হাসান আলী his 15 মণ so that the share shows as given and nobody argues later. Example (sample): on 09/12/2026 রহিম hands over 15 মণ বিনা ধান ৭ from LT-26-K7Q2-0002.

As a farmer, I want to keep 1 মণ of my best Aman paddy as seed so that next season's seed cost is the cost of this crop, not zero.

As an owner, I want the paddy my family eats to be written as my own use so that the farm's stock is right and I see what the household took.

**2. Input fields** (PG-A30; one voucher of type `crop_other_use`, prefix OU; one use per voucher)

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `use_kind` | কী করলেন / What was done | select | Y | `own_use` নিজে খাওয়া, `seed_kept` বীজ রাখা, `landlord_share` জমির মালিকের ভাগ, `donation` দান, `spoilage` নষ্ট | From the button that opened the form | — | `voucher_lines.use_kind` (new) on every line | Y |
| `voucher_date` | তারিখ / Date | date | Y | Not in the future (BR-DATE-01); online: after the lock date | Today | — | `vouchers.voucher_date` | Y |
| `operation_id` | কোন চক্রের ভাগ / For which crop cycle | picker | Y if `landlord_share` | A crop cycle with a landlord (`operations.party_id` set, M05.03) | The cycle the form was opened from | — | `vouchers.operation_id` | Y |
| `party_id` | কাকে দিলেন / Given to | picker or read-only | Y if `landlord_share` (read-only: the cycle's landlord); N for `donation` | Landlord: `operations.party_id` of the cycle; donation: any active party | Landlord of the cycle | — | `vouchers.party_id` | Y |
| `lines[].item_id` | ফসল / Crop | picker | Y | Active stocked item of type `crop` or `crop_variety` (MSG-M08.05-05); for `landlord_share`, the cycle's crop, or its by-products when the cycle's `share_applies_to` = `main_and_by_products` | `landlord_share`: the cycle's crop | — | `voucher_lines.item_id` | Y |
| `lines[].lot_id` | লট / Lot | picker | Y when the item keeps lots | An `open` lot of the item with stock in the chosen store (M09.03) | BR-M08.05-08 | — | `voucher_lines.lot_id` | Y |
| `lines[].stock_location_id` | কোন গুদাম থেকে / From store | picker | Y | Active store where the item (lot) has stock | The lot's store with the largest balance | — | `voucher_lines.stock_location_id` | Y |
| `lines[].qty`, `lines[].unit_id` | পরিমাণ / Quantity | quantity + unit | Y | 0.001–99,999,999,999.999 (BR-NUM-03); a unit with a known factor (BR-UNIT-01) | `landlord_share`: the share still to give (FR-M08.05-07); else empty, unit মণ | — | `voucher_lines.qty`, `unit_id`, `factor`, `qty_base` | Y |
| `lines[].seed_item_id` | বীজ হিসেবে কোন পণ্যে রাখবেন / Keep as seed item | picker | Y if `seed_kept` | An active `input` item of category `seed` whose `seed_of_item_id` is the line's item, or "নতুন: {item} (বীজ)" (FR-M08.05-08) | The linked seed item, else the new one | — | `voucher_lines.seed_item_id` (new) | Y |
| `notes` | কারণ বা নোট / Reason or note | string | Y for `spoilage` (5–200 characters); else N (≤ 500) | ≤ 500 characters after trimming; 5–200 characters for `spoilage` [PROPOSED] | — | — | `vouchers.notes` | Y |
| `reason` | বাতিলের কারণ / Reason | string | Y on reverse and correct | 10–250 characters | — | — | `vouchers.reversal_reason` | Y |

The request carries no amount, rate or total: the server costs each line (FR-M08.05-03); sending them is `VALIDATION_FAILED` with rule `server_computed`.

**3. Workflow and functional requirements**

1. PG-A30 opens from: the cycle detail of a borga cycle ("মালিকের ভাগ দিন", prefilled with the share still to give), a lot (PG-A34 → "অন্য ব্যবহার"), the stock list (an item's ⋮ menu), or the farm menu. The use is chosen first; the fields follow it.
2. The user picks crop, lot, store and quantity; the screen shows the lot's balance in that store and, on a borga cycle, due, given and still to give (FR-M08.05-07).
3. For `seed_kept`, the screen shows which seed item receives the seed, creating "{item} (বীজ)" when none exists (MSG-M08.05-04).
4. Save (offline allowed) writes the voucher and one op (with a new seed item inside it when needed). The server, in one transaction: validates; costs each line at the item's average (`CostingService::costOut`); writes the movements through `StockService`; posts the entry (M13.11, `crop_other_use.v1`); the response carries the number (OU, §3.0.10) and the amounts.
5. Reverse ("বাতিল", Owner and Manager): reason, MSG-M08.05-06, dated by BR-POST-04; the crop returns to its lot at the original unit costs (BR-M13.07-10). "ঠিক করুন" = reversal and new voucher in one transaction, as for harvests (FR-M08.01-10).

FR-M08.05-01. An other use of crop shall be one voucher of type `crop_other_use` with one use kind for all its lines and 1 to `ledger.max_lines_per_entry` item lines; each line is one item, one lot (when the item keeps lots) and one store.

FR-M08.05-02. Lines shall be items of type `crop` or `crop_variety` only (MSG-M08.05-05); inputs and goods leave stock through M06.03 or M09.02.

FR-M08.05-03. Each line shall be costed by `CostingService::costOut` at the item's moving average (with the zero-out rule, BR-M13.07-02); the line amount is that cost, the line rate is round₄(amount ÷ entered quantity), and the voucher total is Σ line amounts; `paid_total` and `due_total` are 0.

FR-M08.05-04. Each line shall write the movement and post the lines of BR-M08.05-01 (rule `crop_other_use.v1`) [PROPOSED-G4]; lines of the same account and dimensions are summed and an all-zero entry is not written (FR-M13.11-05).

FR-M08.05-05. Dimensions: a `landlord_share` debit line carries the voucher's crop cycle as `operation_id` and its plot as `asset_id`; a `donation` or `spoilage` debit line carries the `operation_id` of the line's lot and that cycle's plot (none for "লট ছাড়া" stock), split by movement when M09.03 re-picked the line over several lots; `own_use` and `seed_kept` lines carry no dimension in the ledger; every movement carries its lot, and through it the crop cycle, for tracing.

FR-M08.05-06. `landlord_share` shall need a crop cycle whose `operations.party_id` is set (a borga cycle, M05.03); otherwise it is refused with MSG-M08.05-02. The voucher's party is that landlord and cannot be changed here. A line from a lot of another cycle is allowed after MSG-M08.05-11.

FR-M08.05-07. For each borga cycle and item, share given = Σ `qty_base` of non-reversed `landlord_share` lines with that cycle, and still to give = max(0, due − given), where due is BR-M05.03-05. The cycle detail (PG-A22), the plot detail (PG-A19, terms card) and the harvest tab show MSG-M08.05-09. A save that makes given exceed due shows MSG-M08.05-03 and asks for confirmation; the server does not refuse it.

FR-M08.05-08. `seed_kept` shall move the crop out of its item (`seed_keep_out`, Cr 1210) and into a seed item (`seed_keep_in`, Dr 1200) in the same store [PROPOSED, OI-97]. The seed item is the active `input` item of category `seed` whose `seed_of_item_id` (new column) is the crop item; if none exists, the op carries a new one (client UUID, name "{item} (বীজ)", base unit of the crop, `track_stock` true), which the server creates in the same transaction (MSG-M08.05-04). The `seed_keep_in` movement takes `total_cost` = the `seed_keep_out` cost exactly and `unit_cost` = round₄(total ÷ quantity) [PROPOSED-G4]. A seed item created here has `track_lots` = false and `track_expiry` = false; when the owner has switched lots on for the seed item, the `seed_keep_in` line carries a new lot (the lot block of M09.03, source type `adjustment`, lot date = the voucher date). The kept seed later reaches a crop cycle through input use (M06.03, 5100), so this harvest's cost becomes part of the next crop's cost.

FR-M08.05-09. `spoilage` shall use the movement type `damage_out` and post like a M09.02 damage (Dr 5230 / Cr 1210), with the dimensions of FR-M08.05-05 and a reason; loss reports read `damage_out` movements from both features.

FR-M08.05-10. `donation` shall use `donation_out` and post Dr 5240 / Cr 1210; the receiver is an optional party or a note.

FR-M08.05-11. `own_use` shall use `own_use_out` and post Dr 3020 Owner drawings / Cr 1210, with no party; it appears among the owner's drawings (M13.09).

FR-M08.05-12. Online, a line larger than its lot's balance in that store shall be refused with `INSUFFICIENT_STOCK` (M09.03); through sync it shall never be refused: the rest is re-picked from the other lots of the item in that store and the voucher flagged `lot_repicked` (M09.03), and only what the whole store cannot cover is stored as `shortage` (FR-M09.02-04).

FR-M08.05-13. The closed-operation rule (FR-M41.01-06) shall not apply to `crop_other_use`: crop already harvested may be eaten, kept, shared, given or lost after its cycle is completed or abandoned, online or offline, with no `closed_operation` flag [PROPOSED]. The completion true-up already used the quantity in stock at completion; a later other use does not change it.

FR-M08.05-14. An other use shall not be edited (MSG-M08.05-08). It is reversed as a whole with `agri.harvest.other_use.reverse` and a reason, dated by BR-POST-04; online a reversal of `seed_kept` that would make the seed item negative is refused with MSG-M08.05-07 (`INSUFFICIENT_STOCK`); "ঠিক করুন" reverses and posts the new voucher in one transaction, the new one carrying `ref_voucher_id`.

FR-M08.05-15. The cycle detail (PG-A22) and the lot detail shall list the other uses of the cycle's crop by kind, with quantity and value at cost (values to holders of `agri.harvest.other_use.view`, as stock values, M09.01); PG-W10 lists other uses with filters for kind, cycle, crop and dates.

**4. Business rules**

BR-M08.05-01. Use kinds, movements and posting (`crop_other_use.v1`) [PROPOSED-G4]:

| `use_kind` | Movement | Debit | Credit | Dimensions on the debit line |
|---|---|---|---|---|
| `own_use` নিজে খাওয়া | `own_use_out` | 3020 মালিকের উত্তোলন / Owner drawings | 1210 ফসল মজুদ | — |
| `seed_kept` বীজ রাখা | `seed_keep_out` (crop item) and `seed_keep_in` (seed item) | 1200 উপকরণ মজুদ / Input stock | 1210 ফসল মজুদ | — |
| `landlord_share` জমির মালিকের ভাগ | `landlord_share_out` | 5175 জমির মালিকের ভাগ / Landlord share | 1210 ফসল মজুদ | `operation_id` = the voucher's cycle, `asset_id` = its plot |
| `donation` দান | `donation_out` | 5240 দান / Donation | 1210 ফসল মজুদ | The lot's cycle and plot |
| `spoilage` নষ্ট | `damage_out` | 5230 নষ্ট ও ক্ষতি / Spoilage and loss | 1210 ফসল মজুদ | The lot's cycle and plot |

None of these accounts is production cost (BR-M13.07-06), so no use changes a cycle's cost or its harvest estimate; 5175, 5230 and 5240 lower the cycle's profit (M08.04), while 3020 and 1200 do not.

BR-M08.05-02. Landlord's share (sample, matches Part 3b M05.03 item 5). On 09/12/2026 রহিম gives হাসান আলী 15 মণ (600.000 kg) বিনা ধান ৭ of CC-26-K7Q2-0005 from LT-26-K7Q2-0002 in "বাড়ি". Before: বিনা ধান ৭ 1,200.000 kg worth ৳15,600.00 (average 13.0000). OU-26-K7Q2-0001: line amount round₂(600 × 13.0000) = ৳7,800.00, rate ৳520.0000 per মণ; after: 600.000 kg worth ৳7,800.00, average 13.0000. Due 600.000 kg, given 600.000 kg, still to give 0.000 kg. The share is valued at the item's moving average, not at the borga cycle's own harvest cost that OI-77 recommends, because lots carry no cost of their own (M09.03) [PROPOSED, OI-77]; here both are 13.0000 because all বিনা ধান ৭ in stock comes from CC-26-K7Q2-0005.

BR-M08.05-03. Seed kept (sample). On 10/12/2026 রহিম keeps 1 মণ (40.000 kg) of the grade `a` paddy of LT-26-K7Q2-0004 in "বাড়ি" as seed for next Aman. No seed item exists yet, so "ব্রি ধান ৪৯ (বীজ)" (`input`, category `seed`, base unit kg, `seed_of_item_id` = ব্রি ধান ৪৯) is created in the same transaction. OU-26-K7Q2-0002: cost round₂(40 × 15.2400) = ৳609.60. After: ব্রি ধান ৪৯ 1,460.000 kg worth ৳22,250.40 (average 15.2400); ব্রি ধান ৪৯ (বীজ) 40.000 kg worth ৳609.60 (average 15.2400). Kept seed needs no seed registration number, which applies to seed sold by dealers (OI-25) [UNVERIFIED].

BR-M08.05-04. Own use (sample). On 14/12/2026 রহিম's family takes 2 মণ (80.000 kg) from LT-26-SRV0-0001 (the lower-grade lot split off on 12/12/2026, M08.02) in "বাড়ি". OU-26-K7Q2-0003: cost round₂(80 × 15.2400) = ৳1,219.20. After: ব্রি ধান ৪৯ 1,380.000 kg worth ৳21,031.20 (average 15.2400); LT-26-SRV0-0001 holds 120.000 kg.

Running stock of ব্রি ধান ৪৯ in these samples:

| Date | Entry | Lot | Store | Change | Item quantity after | Item value after |
|---|---|---|---|---|---|---|
| 09/12/2026 | SL-26-K7Q2-0042 (M12.01) | LT-26-K7Q2-0001 | বাড়ি | −200.000 | 1,500.000 | ৳22,860.00 |
| 10/12/2026 | OU-26-K7Q2-0002 seed kept | LT-26-K7Q2-0004 | বাড়ি | −40.000 | 1,460.000 | ৳22,250.40 |
| 12/12/2026 | SA-26-SRV0-0003 lot split (M08.02) | LT-26-K7Q2-0004 → LT-26-SRV0-0001 | বাড়ি | 0 (−200.000, +200.000) | 1,460.000 | ৳22,250.40 |
| 14/12/2026 | OU-26-K7Q2-0003 own use | LT-26-SRV0-0001 | বাড়ি | −80.000 | 1,380.000 | ৳21,031.20 |
| 16/12/2026 | SL-26-K7Q2-0044 to বশির against his দাদন (M12.01, M13.05) | LT-26-K7Q2-0001 | বাড়ি | −400.000 | 980.000 | ৳14,935.20 |

Lots after 14/12/2026: LT-26-K7Q2-0001 600.000 kg ("বাড়ি"); LT-26-K7Q2-0004 360.000 kg ("বাড়ি") and 300.000 kg ("হাটের গুদাম"); LT-26-SRV0-0001 120.000 kg ("বাড়ি"); 600 + 360 + 300 + 120 = 1,380.000 kg. After 16/12/2026 LT-26-K7Q2-0001 holds 200.000 kg and the item 980.000 kg (average 15.2400).

BR-M08.05-05. Donation and spoilage (what-if samples, not part of the running sample above). Donation: 20.000 kg ব্রি ধান ৪৯ from LT-26-K7Q2-0001 to the village mosque at 15.2400 = ৳304.80, Dr 5240 / Cr 1210 with CC-26-K7Q2-0003 and PL-001 on the debit line. Spoilage: 1 মণ (40.000 kg) বিনা ধান ৭ from LT-26-K7Q2-0002 rotted in the rain, reason "বৃষ্টিতে ভিজে পচে গেছে", at 13.0000 = ৳520.00, Dr 5230 / Cr 1210 with CC-26-K7Q2-0005 and PL-003.

BR-M08.05-06. Giving more than the share (sample). If on 09/12/2026 রহিম had typed 16 মণ for হাসান আলী, the screen would show MSG-M08.05-03 ("পাওনা ১৫ মণ, আগে দেওয়া ০; এখন ১৬ মণ দিলে ১ মণ বেশি দেওয়া হবে"). If he confirms, 640.000 kg are posted at ৳8,320.00 and the card shows "১ মণ বেশি দেওয়া হয়েছে". A gift on top of the share is still the landlord's share in the books [PROPOSED].

BR-M08.05-07. Reversal date (sample). With the lock date 30/11/2026, OU-26-K7Q2-0001 (09/12/2026) reversed on 20/12/2026 gets a reversal dated 09/12/2026, the original date (BR-POST-04). Had the lock date been moved to 15/12/2026 first, the reversal would be dated 16/12/2026.

BR-M08.05-08. Default lot [PROPOSED]. For `landlord_share`, the cycle's own lots of the item, oldest first, until the share still to give is covered (the app adds a line per lot); for the other uses, the lot that the form was opened from, else BR-M08.02-03.

BR-M08.05-09. Landlord's share paid in money instead of crop, or rent paid in crop on leased land, is not recorded here in R1 [PROPOSED, OI-96].

**5. Ledger and stock effect**

OU-26-K7Q2-0001, landlord's share (BR-M08.05-02):

| Account | Debit | Credit | Dimensions |
|---|---|---|---|
| 5175 জমির মালিকের ভাগ / Landlord share | 7,800.00 | | `operation_id` CC-26-K7Q2-0005, `asset_id` PL-003 |
| 1210 ফসল মজুদ / Produce stock | | 7,800.00 | — |
| **Total** | **7,800.00** | **7,800.00** | |

| Item | Lot | Store | movement_type | qty_base | unit_cost | total_cost |
|---|---|---|---|---|---|---|
| বিনা ধান ৭ | LT-26-K7Q2-0002 | বাড়ি | `landlord_share_out` | −600.000 | 13.0000 | −7,800.00 |

OU-26-K7Q2-0002, seed kept (BR-M08.05-03):

| Account | Debit | Credit | Dimensions |
|---|---|---|---|
| 1200 উপকরণ মজুদ / Input stock | 609.60 | | — |
| 1210 ফসল মজুদ / Produce stock | | 609.60 | — |
| **Total** | **609.60** | **609.60** | |

| Item | Lot | Store | movement_type | qty_base | unit_cost | total_cost |
|---|---|---|---|---|---|---|
| ব্রি ধান ৪৯ | LT-26-K7Q2-0004 | বাড়ি | `seed_keep_out` | −40.000 | 15.2400 | −609.60 |
| ব্রি ধান ৪৯ (বীজ) | — | বাড়ি | `seed_keep_in` | +40.000 | 15.2400 | +609.60 |

OU-26-K7Q2-0003, own use (BR-M08.05-04): Dr 3020 মালিকের উত্তোলন ৳1,219.20 / Cr 1210 ফসল মজুদ ৳1,219.20; debit total ৳1,219.20 = credit total ৳1,219.20; movement `own_use_out` −80.000 kg from LT-26-SRV0-0001 at 15.2400, −1,219.20.

What-if donation and spoilage (BR-M08.05-05): Dr 5240 ৳304.80 / Cr 1210 ৳304.80 (totals ৳304.80 each); Dr 5230 ৳520.00 / Cr 1210 ৳520.00 (totals ৳520.00 each).

The reversal of each is the mirror entry with the same amounts and the opposite movements at the original unit costs (BR-M13.07-10).

**6. Status flow** (`vouchers.status` for `crop_other_use`)

| From | To | Who | Condition | Side effects |
|---|---|---|---|---|
| (new) | `posted` | `agri.harvest.other_use.create` | Valid; online: stock enough and date after the lock date | Movements, entry, seed item if new |
| `posted` | `reversed` | `agri.harvest.other_use.reverse` | Reason; online: the reversal makes no balance negative | Reversal entry; opposite movements at the original unit costs |
| `posted` | `reversed` + new `posted` | `.reverse` and `.create` | As above, stock checked on the net change per lot and store | One transaction; the new voucher has `ref_voucher_id` |

**7. Permissions** (§2.3 row "Harvest, lots, other use": Owner and Manager V C X R, Data entry V C, Viewer V X; Part 1 PG-A30 shows only O M and is corrected to O M D)

| Key | Label (BN / EN) | Owner | Manager | Data entry | Viewer |
|---|---|---|---|---|---|
| `agri.harvest.other_use.view` | ফসলের অন্য ব্যবহার দেখা / View other uses of crop | ✓ | ✓ | ✓ | ✓ |
| `agri.harvest.other_use.create` | ফসলের অন্য ব্যবহার লেখা / Record other uses of crop | ✓ | ✓ | ✓ | — |
| `agri.harvest.other_use.reverse` | ফসলের অন্য ব্যবহার বাতিল ও ঠিক করা / Reverse and correct other uses of crop | ✓ | ✓ | — | — |
| `agri.harvest.other_use.export` | ফসলের অন্য ব্যবহারের তালিকা নামানো / Export other uses of crop | ✓ | ✓ | — | ✓ |

Creating a new seed item inside `seed_kept` needs no item key: the item is created by the other-use transaction for holders of `.create`. For businesses that already have `agri.harvest` on when MS3 is released, the four keys go to the Owner role only until the owner ticks them for other roles (Part 2b M31.01 step 5); new businesses get the mapping above (`default_roles`).

**8. Messages**

| ID | Key | Bangla | English |
|---|---|---|---|
| MSG-M08.05-01 | `agri.harvest.other_use.saved` | {item} {qty} "{use}" হিসেবে লেখা হলো ({number}) | {qty} of {item} recorded as "{use}" ({number}) |
| MSG-M08.05-02 | `agri.harvest.other_use.no_landlord` | এই চক্রে জমির মালিক নেই (বর্গা জমি নয়), তাই মালিকের ভাগ লেখা যাবে না | This cycle has no landlord (not borga land), so a landlord's share cannot be recorded |
| MSG-M08.05-03 | `agri.harvest.other_use.share_over_due` | পাওনা {due}, আগে দেওয়া {given}; এখন {qty} দিলে {extra} বেশি দেওয়া হবে। ঠিক আছে? | Due {due}, given before {given}; giving {qty} now gives {extra} more. Continue? |
| MSG-M08.05-04 | `agri.harvest.other_use.seed_item_created` | "{seed_item}" নামে বীজের পণ্য তৈরি হবে; পরের মৌসুমে বীজ হিসেবে ব্যবহার করা যাবে | A seed item "{seed_item}" will be created; it can be used as seed next season |
| MSG-M08.05-05 | `agri.harvest.other_use.not_crop` | এখানে শুধু ফসল লেখা যায়; সার, ওষুধ বা অন্য পণ্য কমাতে মজুদ সমন্বয় দিন | Only crops can be recorded here; use a stock adjustment for fertilizer, chemicals or other items |
| MSG-M08.05-06 | `agri.harvest.other_use.reverse_confirm` | {number} বাতিল করবেন? {qty} আবার মজুদে ফিরবে। কারণ লিখুন। | Reverse {number}? {qty} goes back into stock. Give a reason. |
| MSG-M08.05-07 | `agri.harvest.other_use.seed_already_used` | রাখা বীজের কিছু অংশ ব্যবহার হয়ে গেছে, তাই এই এন্ট্রি বাতিল করা যাবে না | Some of the kept seed has already been used, so this entry cannot be reversed |
| MSG-M08.05-08 | `agri.harvest.other_use.no_edit` | ফসলের অন্য ব্যবহারের এন্ট্রি বদলানো যায় না; ভুল হলে "ঠিক করুন" দিয়ে নতুন করে লিখুন | An other-use entry cannot be edited; if it is wrong, enter it again with "Correct" |
| MSG-M08.05-09 | `agri.harvest.other_use.share_status` | জমির মালিক {party}: পাওনা {due}, দেওয়া হয়েছে {given}, বাকি {remaining} | Landlord {party}: due {due}, given {given}, still to give {remaining} |
| MSG-M08.05-10 | `agri.harvest.other_use.spoilage_reason` | কীভাবে নষ্ট হলো, লিখুন (যেমন: বৃষ্টিতে ভিজে পচে গেছে) | Write how it was lost (for example: got wet in the rain and rotted) |
| MSG-M08.05-11 | `agri.harvest.other_use.lot_other_cycle` | এই লট অন্য চক্রের ({cycle}); মালিকের ভাগ সাধারণত এই চক্রের ফসল থেকে দেওয়া হয়। তবুও দেবেন? | This lot belongs to another cycle ({cycle}); the landlord's share is usually given from this cycle's crop. Give it anyway? |

**9. Edge cases**

| Category | Case | Expected behaviour |
|---|---|---|
| Empty data | Save with no line, or `spoilage` without a reason | `core.validation.required`; the reason field shows MSG-M08.05-10; nothing is saved |
| Empty data | The lot picked has no stock left in the chosen store | Not listed online; if picked offline from stale data, the server re-picks other lots of the store (FR-M08.05-12) |
| Duplicates | রহিম and সেলিম both record হাসান আলী's share offline | Both are accepted; the second is flagged `possible_duplicate` (M25.03) and the card shows "বেশি দেওয়া হয়েছে"; the owner reverses one |
| Duplicates | The same op is sent twice | Replayed by `op_id`; one voucher, one seed item |
| Deleting a referenced record | The seed item "ব্রি ধান ৪৯ (বীজ)" is archived | Old vouchers keep it; a new `seed_kept` creates or picks another active seed item |
| Deleting a referenced record | হাসান আলী is archived as a party after the share was given | The voucher keeps him; a new share for a cycle that still names him is allowed, his name marked "(আর্কাইভ)" |
| Cancellation | The owner opens "বাতিল" and closes the dialog | Nothing changes |
| Cancellation | Reverse OU-26-K7Q2-0002 after 10.000 kg of the kept seed were used on a seedbed (M06.03) | Online: `INSUFFICIENT_STOCK` with MSG-M08.05-07; the owner corrects the seed use first |
| Concurrency | A sale and an own use take the last 120.000 kg of LT-26-SRV0-0001 at the same moment online | Balances are locked (M09.02): the first succeeds, the second gets `INSUFFICIENT_STOCK` |
| Concurrency | The owner completes CC-26-K7Q2-0005 while a phone offline sends the landlord's share | Either order is accepted (FR-M08.05-13); if the share arrives after completion, the true-up already counted 1,200.000 kg as on hand, which is why the share is not production cost |
| 7 days offline | After seven days offline a phone sends 3 মণ of own use from a lot that another phone emptied by a sale meanwhile | Accepted; taken from the other lots of the store and flagged `lot_repicked`; if the store holds less than 120.000 kg in all, the rest is a `shortage` and the owner is asked to count |
| Module disabled | `agri.harvest` switched off while an other use waits offline | The op gets `MODULE_DISABLED` and is held (BR-M25.01-06); posted other uses stay |
| Permission removed | The manager loses `agri.harvest.other_use.create` | Ops made before the change and sent after it are rejected with `FORBIDDEN` and shown in Not sent |
| Closed period | Lock date 30/11/2026; an online own use dated 28/11/2026 | `PERIOD_LOCKED` (BR-POST-07) |
| Closed period | The same own use made offline | Accepted; entry dated 01/12/2026, `posted_late` (BR-POST-08); the movement keeps 28/11/2026 |
| Mixed digits | Quantity "১৫" মণ, note with "১০/১২" | 600.000 kg (BR-TXT-03); the note is kept as typed |
| Very large values | A landlord's share spread over 30 lots | 30 lines in one voucher (within `ledger.max_lines_per_entry` 500); one entry with one 5175 line, because lines of the same account and dimensions are summed |

**10. API**

```
GET  /businesses/{b}/crop-uses?filter[operation_id]=…c05&filter[use_kind]=landlord_share&limit=25   agri.harvest.other_use.view
POST /businesses/{b}/crop-uses                                                              agri.harvest.other_use.create
→ { "id": "0193f3…u01", "voucher_date": "2026-12-09", "use_kind": "landlord_share", "operation_id": "…c05",
    "lines": [ { "item_id": "…i07", "lot_id": "…l02", "stock_location_id": "…s01", "qty": "15", "unit_id": "…maund" } ] }
← 201 { "id": "0193f3…u01", "number": "OU-26-K7Q2-0001", "voucher_type": "crop_other_use", "status": "posted",
        "party_id": "…p45", "total": "7800.00", "flags": [],
        "lines": [ { "line_no": 1, "use_kind": "landlord_share", "lot_id": "…l02", "qty_base": "600.000", "rate": "520.0000", "amount": "7800.00" } ],
        "landlord_share": { "item_id": "…i07", "due_qty_base": "600.000", "given_qty_base": "600.000", "remaining_qty_base": "0.000" } }
POST /businesses/{b}/crop-uses                                                              agri.harvest.other_use.create
→ { "id": "0193f3…u02", "voucher_date": "2026-12-10", "use_kind": "seed_kept",
    "seed_item": { "id": "0193f3…i91", "name_bn": "ব্রি ধান ৪৯ (বীজ)" },
    "lines": [ { "item_id": "…i49", "lot_id": "…l04", "stock_location_id": "…s01", "qty": "1", "unit_id": "…maund", "seed_item_id": "0193f3…i91" } ] }
← 201 { "id": "0193f3…u02", "number": "OU-26-K7Q2-0002", "total": "609.60", "seed_item_created": true }
POST /businesses/{b}/vouchers/{id}/reverse                                                   agri.harvest.other_use.reverse
→ { "reason": "ভাগের পরিমাণ ভুল লেখা হয়েছিল" }
POST /businesses/{b}/crop-uses/{id}/correct                                                  agri.harvest.other_use.reverse and .create
Errors: VALIDATION_FAILED (MSG-M08.05-02, -05, -10; seed item not of category seed), VALIDATION_FAILED (rule `server_computed`),
        INSUFFICIENT_STOCK (MSG-M08.05-07 for kept seed), INVALID_TRANSITION (already reversed), PERIOD_LOCKED, FORBIDDEN, MODULE_DISABLED
```

Sync: entity `voucher` (type `crop_other_use`), actions `create` and `reverse`; "ঠিক করুন" is a reverse op and a create op that depends on it. A `seed_kept` op may carry `seed_item`, created by the server in the same transaction. The op depends on the harvest op when its lot was created on the same phone and not yet sent (FR-M08.02-16).

**11. Audit events:** `agri.harvest.other_use.posted` (number, use, cycle, party, lines, total, flags), `agri.harvest.other_use.reversed` (reason, reversal date), `agri.harvest.other_use.corrected` (old and new IDs); a seed item created here is audited as an item creation of M04.02 with the voucher as its cause.

**12. AI:** Hook only. In the R1 beta the AI entry (M36.02, MS4) drafts only the types of BR-M36.02-01; other use of crop is not one of them. Words such as "হাসান আলীকে ১৫ মণ ধান দিলাম" are answered `failed` with `unsupported_type` and a button to the manual form (FR-M36.02-25). Other use of crop is a candidate for a later release in OI-151.

**13. Acceptance criteria**

AC-M08.05-01. Given বিনা ধান ৭ 1,200.000 kg worth ৳15,600.00 in LT-26-K7Q2-0002 in "বাড়ি", when রহিম gives হাসান আলী 15 মণ for CC-26-K7Q2-0005 on 09/12/2026, then OU-26-K7Q2-0001 has total ৳7,800.00, one `landlord_share_out` movement of −600.000 kg at 13.0000, one entry Dr 5175 ৳7,800.00 (CC-26-K7Q2-0005, PL-003) / Cr 1210 ৳7,800.00, and the cycle shows due 600.000 kg, given 600.000 kg, still to give 0.000 kg.

AC-M08.05-02. Given no seed item for ব্রি ধান ৪৯, when রহিম keeps 1 মণ of LT-26-K7Q2-0004 as seed on 10/12/2026, then the item "ব্রি ধান ৪৯ (বীজ)" (`input`, category `seed`) exists with 40.000 kg worth ৳609.60, the entry is Dr 1200 ৳609.60 / Cr 1210 ৳609.60, and ব্রি ধান ৪৯ shows 1,460.000 kg worth ৳22,250.40, all in one transaction.

AC-M08.05-03 (negative). Given CC-26-K7Q2-0003 on own land PL-001, when the manager records a `landlord_share` for it, then `VALIDATION_FAILED` with MSG-M08.05-02 is returned and nothing is saved.

AC-M08.05-04 (offline). Given LT-26-SRV0-0001 holds 120.000 kg in "বাড়ি" and LT-26-K7Q2-0001 600.000 kg, and a phone offline records own use of 3 মণ (120.000 kg) from LT-26-SRV0-0001 while another phone's sale of 40.000 kg from the same lot reaches the server first, when the own use arrives, then it is accepted with 80.000 kg from LT-26-SRV0-0001 (now `depleted`) and 40.000 kg from LT-26-K7Q2-0001, the voucher is flagged `lot_repicked`, no movement has `shortage`, and the entry is Dr 3020 ৳1,828.80 / Cr 1210 ৳1,828.80 at 15.2400.

AC-M08.05-05 (negative). Given a data-entry member, when the member reverses OU-26-K7Q2-0003, then `FORBIDDEN` is returned; and given the owner sends `"amount": "1219.20"` on a line of a new own use, then `VALIDATION_FAILED` with rule `server_computed` is returned.

AC-M08.05-06 (negative). Given 10.000 kg of "ব্রি ধান ৪৯ (বীজ)" were used on a seedbed, when the owner reverses OU-26-K7Q2-0002 online, then `INSUFFICIENT_STOCK` with MSG-M08.05-07 is returned and nothing changes.

AC-M08.05-07. Given CC-26-K7Q2-0005 was completed, when the owner records the landlord's share for it online, then it is posted with the cycle's `operation_id`, no `closed_operation` flag is set, and no true-up changes.

AC-M08.05-08 (negative). Given the item ইউরিয়া (type `input`), when a manager picks it on PG-A30 and saves, then `VALIDATION_FAILED` with MSG-M08.05-05 is returned.

---

## 3.26 M09 · Inventory (`core.inventory`) — MS3 part

| Item | Value |
|---|---|
| Release and milestone | R1 · MS3 (M09.03, M09.04). M09.01 and M09.02 are MS2 (Part 3a). M09.05 (online allocation, reservation and stock in transit) is R2. |
| Actors | Owner, Manager, Data entry (picks lots while entering; views lots and low stock), Viewer; System (`StockService`, the daily stock check at 07:00) |
| Depends on | M09.01 and M09.02 (stores, items, `StockService`), M13.07 (costing), M04.02 (item form), M22.02 and M22.03 (notifications and preferences), M25.05 (sync), M31.06 (field definitions for the business settings) |
| Tables | `items` (lot and expiry flags), `lots` (additions), `stock_movements`, `stock_balances` (per lot), `item_costs` (low-stock state), `voucher_lines` (`lot_id`), `businesses.settings` (`low_stock_alert`, `expiry_alert_days`) |
| Switch off | As in MS2 (M09.01): allowed only while no switched-on module depends on it (M31.03); `agri.harvest` does. Lot and low-stock rules have no switch of their own: lots follow the item flags, alerts follow the business setting |

Module rules that apply to every feature here (MOD M09, as in Part 3a): a direct entry on the server never makes stock negative, and now never makes a lot negative either; a transaction that really happened offline is never cancelled for lack of stock or for the lot it named, it is accepted and flagged (AUD B-01); every change is a movement row. Lots add traceability, not cost: every movement is still costed at the item's moving average across all stores and lots (FR-M13.07-01), so choosing a lot never changes a profit figure except through the crop cycle the lot belongs to.

### M09.03 · Batch/lot and expiry

**M09.03 · Batch/lot and expiry · MS3 · Core · M09 (`core.inventory`) · depends on M09.01, M09.02, M13.07, M13.11, M04.02, M22.02, M25.05 · tables `items` (additions), `lots` (additions), `stock_movements`, `stock_balances`, `voucher_lines` · entity types none of its own (lots ride on the vouchers that move stock)**

**1. Description and user story**

A lot (লট) is one batch of one item that the business wants to tell apart from other batches of the same item: the paddy of one item of one harvest of one crop cycle, or one supplier batch of seed or pesticide with its own expiry date. Lots answer three questions farmers and their buyers ask: which crop did this paddy come from (so that a sale's income and cost go to the right crop cycle, Part 1 §5.6), which packet is the oldest or expires first, and where did a batch go. Lots are switched on per item: produce keeps lots by default, inputs only when the owner asks for lots or expiry. A lot has no price of its own; its value on screens is its quantity times the item's average cost (M13.07).

This feature defines the lot record and the item flags, how in-movements of other features create lots, how out-movements choose a lot (the pick order and the line split), what the server does when a lot named offline is already empty, expiry warnings and alerts, and the lot list and detail (PG-A34). Harvest lots are made by M08.02, purchase lots by M11.04, opening lots by M09.01; sales (M12.01), input use (M06.03), other use of crop (M08.05) and the manual movements of M09.02 pick lots by the rules here.

As a farmer, I want the paddy I sell from the house to count against the Aman crop of my north plot so that I can see what that crop earned. Example (sample): on 09/12/2026 রহিম sells 5 মণ ব্রি ধান ৪৯ to করিম মিয়া (SL-26-K7Q2-0042); the form picks lot LT-26-K7Q2-0001 from harvest HV-26-K7Q2-0001 of CC-26-K7Q2-0003, so the sale's income and cost carry that cycle and plot PL-001.

As a farmer who buys pesticide, I want the app to use the packet that expires first and to tell me before a packet expires so that I neither waste money nor spray expired chemicals. Example (sample): two lots of কার্বেন্ডাজিম, one expiring on 31/12/2026 and one on 30/11/2027; the input-use form takes the first one first, and the owner is told on 03/12/2026 that it expires in ২৮ দিন.

As a manager, I want to see where one batch went (sold to whom, used on which crop) so that I can answer a buyer who complains about it.

**2. Input fields**

Item lot settings (PG-A32, added to the M04.02 item form; edited with `core.master.item.update`):

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `track_lots` | লট ধরে হিসাব / Keep lots | bool | Y | Only when `track_stock` = true; switching off needs every lot of the item at zero (FR-M09.03-02) | true for `crop` and `crop_variety`, false otherwise (set by the server when the request leaves it out) | — | `items.track_lots` (new) | Y |
| `track_expiry` | মেয়াদ রাখুন / Track expiry | bool | Y | Only when `track_lots` = true | false; the form ticks it in advance for categories `seed` and `pesticide` | — | `items.track_expiry` (new) | Y |

Business setting (business settings PG-A61, M02.01; changed with `core.business.settings.update`, Owner):

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `settings.expiry_alert_days` | মেয়াদ শেষের কত দিন আগে জানাবে / Warn days before expiry | integer | Y | 0–180; 0 = no NTF-21 and no "expires in" chip; the "মেয়াদ পেরিয়েছে" chip still shows | 30 | — | `businesses.settings` (new field definition, see "Changed columns and constraints") | N |

Lot block on an in-line that makes a new lot (harvest M08.02, purchase M11.04, opening stock M09.01, "নতুন লট" on an adjust in of M09.02), shown only for items with `track_lots`:

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `lines[].lot.id` | — | uuid | Y | UUIDv7 made by the phone or the web page (FR-ID-02) | — | Platform | `lots.id` | Y |
| `lines[].lot.lot_no` | লট বা ব্যাচ নম্বর / Lot or batch no. | string | N | 1–30 characters: letters, digits, "-" and "/"; Bangla digits stored as ASCII (BR-TXT-03) | The next `LT-FY-DEVICE-SEQ` (BR-M09.03-05) | Business (Part 1 UNIQUE); on a clash the server adds "-2", "-3" (FR-M09.03-04) | `lots.lot_no` | Y |
| `lines[].lot.expiry_date` | মেয়াদ শেষ / Expiry date | date | Y when the item has `track_expiry` | ≥ the lot date (Part 1 CHECK) and ≤ the lot date + 10 years | — | — | `lots.expiry_date` | Y |
| `lines[].lot.mfg_date` | তৈরির তারিখ / Made on | date | N | ≤ the lot date | — | — | `lots.mfg_date` (new) | Y |

The lot date is the voucher date, the item comes from the line, the crop cycle (harvest lots) and the supplier (purchase lots) come from the voucher, and grade and moisture are copied by M08.02; none of these is typed again.

Lot choice on a line that takes stock out (sale, input use, other use of crop, purchase return, damage, adjust out, transfer) and on an adjust in into an existing lot:

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `lines[].lot_id` | লট / Lot | picker | Y for items with `track_lots` when the store holds lots | A lot of the same item, not `void`, holding stock in the chosen store (adjust in: any open or depleted lot of the item) | First lot by the pick order (BR-M09.03-01) | — | `voucher_lines.lot_id`; movements carry the lot actually used | Y |
| `lines[].no_lot` | লট ছাড়া / No lot | bool | N | true only when the store holds stock of the item without a lot (FR-M09.03-19) | Preselected when that stock exists (first in the pick order) | — | `voucher_lines.lot_id` NULL | Y |
| `lines[].confirm_expired` | — | bool | Y when the chosen lot has expired | Must be true (MSG-M09.03-01) | false | — | Not stored; the voucher gets flag `expired_lot` | Y |

Lot edit (PG-A34 detail; Owner and Manager):

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `expiry_date` | মেয়াদ শেষ / Expiry date | date | Y when the item has `track_expiry` | As above | Current | — | `lots.expiry_date` | Y |
| `mfg_date` | তৈরির তারিখ / Made on | date | N | ≤ the lot date | Current | — | `lots.mfg_date` | Y |
| `notes` | নোট / Note | string | N | ≤ 250 characters | — | — | `lots.notes` (new) | Y |
| `version` | — | integer | Y | FR-ID-05; concurrent edits follow M25.04 | — | — | `lots.version` (new) | Y |

**3. Workflow and functional requirements**

Making lots:

1. When a feature saves an in-line for an item with `track_lots`, the line carries either a new lot block or an existing lot. The phone or web page gives a new lot its UUIDv7 and, when no batch number is typed, the next number from the device's own `LT` sequence (FR-M25.01-05).
2. `StockService` creates the lot row in the same transaction as the movement: item, lot number, lot date, source type, voucher and voucher line, crop cycle (harvest lots), supplier (purchase lots), expiry and made-on dates, and the attributes the caller copies (grade, moisture).
3. A lot made on the phone travels inside its voucher op; it is never pushed alone.

Choosing a lot (app and web forms):

1. After the item and the store are chosen, the lot picker lists the lots with stock in that store in the pick order (BR-M09.03-01): "লট ছাড়া" stock first when it exists, then lots by expiry or by date. Each row shows lot number, date, balance in the display unit, expiry chip, and the crop cycle for harvest lots. The first row is preselected.
2. If the quantity is more than the chosen lot holds, the form keeps that lot's balance on the line and adds a new line with the rest from the next lot (MSG-M09.03-02), until the quantity is covered or no lot is left. If the store is short in total, the last line keeps the rest: online it will be refused, offline it becomes a shortage (M09.02).
3. Expired lots are listed last with the chip "মেয়াদ পেরিয়েছে" and are never preselected. Choosing one shows MSG-M09.03-01; on confirmation the voucher gets the flag `expired_lot`.

Server processing (`StockService`):

1. Online: an out-movement that would take a lot below zero in that store is refused with `INSUFFICIENT_STOCK` naming the lot (MSG-M09.03-13). A line of a lot-tracked item sent without a lot gets one from the server only if one lot (or the "লট ছাড়া" stock) covers it; otherwise `VALIDATION_FAILED` with rule `lot_split_required` and the suggested lines (MSG-M09.03-14).
2. Through sync: the line keeps its lot for what that lot holds in the store, and the rest is taken from the other lots of the same item and store in the pick order, one movement row per lot on the same voucher line. The voucher is flagged `lot_repicked` and the maker sees MSG-M09.03-05. If the whole store is short, the part nothing could cover stays on the named lot as a shortage (`shortage = true`, FR-M09.02-04).
3. After every movement the lot's status is updated (section 6).

Lots list (PG-A34) and detail:

1. The list shows lot number, item, store split, balance, lot date, expiry chip, source (harvest, purchase, opening, adjustment) and crop cycle. Filters: item, store, status, "শীঘ্রই মেয়াদ শেষ" (within `expiry_alert_days`), expired, crop cycle. Sort: expiry first for items with expiry, otherwise lot date, newest first.
2. The detail shows the balance per store and its display value, the source document, the movements (newest first, with document number, party and crop cycle) and "কোথায় গেল": quantities sold per buyer, used per crop cycle, given as other use, damaged or adjusted.
3. Owner and Manager can change the expiry date, made-on date and note; nothing else of a lot changes.

Expiry check: the daily stock check at 07:00 Asia/Dhaka sends NTF-21 for lots entering the warning window and for lots that expired with stock left (FR-M09.03-16).

FR-M09.03-01. Items shall carry `track_lots` and `track_expiry` (new columns). When a create request leaves them out, the server shall set `track_lots` = true for `crop` and `crop_variety` and false otherwise, and `track_expiry` = false. `track_expiry` shall require `track_lots`, and `track_lots` shall require `track_stock`.

FR-M09.03-02. `track_lots` may be switched on at any time; stock already held stays as "লট ছাড়া" stock (MSG-M09.03-16). It may be switched off only while every lot of the item has a zero balance in every store; otherwise the change is refused with MSG-M09.03-07. `track_expiry` may be switched on or off at any time; it applies to lots made afterwards, and when it is off, existing expiry dates stay but raise no alert and no warning.

FR-M09.03-03. Every in-movement of an item with `track_lots` shall have a lot: a new lot made in the same transaction for `harvest_in` (M08.02), `purchase_in` (M11.04; or the existing lot it joins, FR-M11.04-05), `opening` (M09.01) and an `adjust_in` marked "নতুন লট"; an existing lot for an `adjust_in` into a lot, a `transfer_in` (the lot of its `transfer_out`; for a lot split, the new lot made by the split, M08.02), a `sale_return_in` (the lot the sale took, M12.03) and a `reversal` (the lot of the movement it reverses). `seed_keep_in` follows M08.05.

FR-M09.03-04. A new lot shall get the number typed on the line, or else the device's next `LT-FY-DEVICE-SEQ` number. If the number is already used by another lot of the business, the server shall store it with the first free suffix "-2", "-3", … and return the stored number (MSG-M09.03-09); the phone replaces its local number with it. The one exception is a purchase line of the same item with the same number and expiry date, which joins that lot instead (FR-M11.04-05).

FR-M09.03-05. A lot of an item with `track_expiry` shall have an expiry date; a line without it is refused with `VALIDATION_FAILED` (MSG-M09.03-03), online and through sync, because the date cannot be guessed.

FR-M09.03-06. Every out-movement of an item with `track_lots` shall name one lot or the store's "লট ছাড়া" stock. The app and the web forms shall preselect by the pick order (BR-M09.03-01) and split a line that one lot does not cover (BR-M09.03-02).

FR-M09.03-07. Online, `StockService` shall refuse an out-movement that would take the named lot below zero in that store with `INSUFFICIENT_STOCK` (lot, store, balance, requested), and shall assign a lot to a line sent without one only when a single lot or the "লট ছাড়া" stock covers it; otherwise it shall answer `VALIDATION_FAILED` with rule `lot_split_required` and the suggested lines.

FR-M09.03-08. Through sync, an out-movement shall never be refused because of its lot. The server shall re-pick as in workflow step 2 (BR-M09.03-04), flag the voucher `lot_repicked`, and record a store shortage on the named lot only when the store as a whole is short. The `transfer_out` of a lot split (M08.02) is never re-picked: it stays on its lot, with `shortage` if that lot is short.

FR-M09.03-09. Lots shall carry no cost. Every movement is costed at the item's moving average (FR-M13.07-01, -03); a lot's value on screens is its balance × the item's current average, rounded to 2 decimals, for display only.

FR-M09.03-10. `StockService` shall return, for each movement, the lot used and that lot's `operation_id`. A sale (M12.01, M12.03) or other use of crop (M08.05) shall put the lot's `operation_id` and the crop cycle's plot `asset_id` on the income and cost lines of that movement; an input use (M06.03) shall not: its cost lines carry the consuming cycle and its plot, whatever lot the input came from [PROPOSED-G4]; when one voucher line was spread over several lots by a re-pick, the caller shall split the line's amount over its movements in proportion to quantity, round₂, with the rounding remainder on the first movement [PROPOSED-G4].

FR-M09.03-11. A lot's status shall be `open` while its balance in any store is not zero, `depleted` when it is zero in every store, `open` again when stock comes back (sale return, reversal of an out-movement, adjust in), and `void` when the voucher that made it is reversed without a replacement and the lot never had an out-movement (its balance is then zero in every store, and no return can later come back into it). A lot kept by a harvest correction ("ঠিক করুন", M08.02) moves to the new harvest and never becomes `void`. A void lot takes no new movement, and its number is not given to another lot.

FR-M09.03-12. A lot has expired when its expiry date is before today (Asia/Dhaka). An expired lot shall never be preselected by a form nor chosen by a server re-pick; a user may choose it after confirming MSG-M09.03-01, and the voucher is flagged `expired_lot` [ASSUMPTION — OI-99]. Online, a line naming an expired lot without the confirmation is refused with `VALIDATION_FAILED` (rule `expired_not_confirmed`); through sync it is never refused, and the server flags `expired_lot` whenever the lot's expiry date is before the voucher date.

FR-M09.03-13. PG-A34 shall list lots with the columns, filters and sorting of the workflow, by store or for all stores, with the total balance of the lots listed. Depleted and void lots are hidden unless the status filter asks for them.

FR-M09.03-14. The lot detail shall show the balance and display value per store, the source document, the movements newest first and the "কোথায় গেল" summary (sold per buyer, used per crop cycle, other use, damage and adjustments, transfers), each line opening its document.

FR-M09.03-15. Holders of `core.inventory.lot.update` may change a lot's expiry date, made-on date and note, with a `version` check (FR-ID-05); concurrent edits follow M25.04. The item, lot number, lot date, source, crop cycle and supplier are never changed by a user; only a harvest correction moves a kept lot's `source_id`, lot date, grade and moisture to the new harvest (M08.02). A changed expiry date takes effect at once for the pick order and the warnings.

FR-M09.03-16. The daily stock check at 07:00 Asia/Dhaka shall, for each business whose `expiry_alert_days` is above 0, send NTF-21 once for each lot with a positive balance whose expiry date is from today to today + `expiry_alert_days`, and once for each lot with a positive balance whose expiry date has passed. The `dedupe_subject` is `{lot_id}:{expiry_date}:{kind}`, so a changed expiry date can warn again and a rerun of the job sends nothing twice (BR-M22.02-03). NTF-21 goes to the holders of `core.inventory.movement.create` (as NTF-15), group `stock`, with the M22.03 preferences; the in-app item names the lot, item, store split and days left or expiry date, and the push carries only a count (FR-M22.02-04), one push per business per run.

FR-M09.03-17. A transfer of an item with `track_lots` shall move a quantity of one lot (or of "লট ছাড়া" stock), and both of its movements shall carry the same lot, except a lot split (M08.02), whose `transfer_in` carries the new lot. A count (M09.02) of such an item shall be entered per lot: the form lists the lots held in the store with their book quantities, and each difference becomes an adjustment of that lot.

FR-M09.03-18. Offline, the phone shall keep the pulled lots (entity `lot`) and per-lot balances (`stock_balance` rows with `lot_id`), make new lots inside the voucher op with its own numbers, and compute lot balances from the pulled balances plus unsent movements, marked "আনুমানিক" (FR-M09.01-12).

FR-M09.03-19. "লট ছাড়া" stock is stock of a lot-tracked item with `lot_id` NULL, held from before the item kept lots. It shall show as one row "লট ছাড়া (আগের মজুদ)" (MSG-M09.03-06) per store, come first in the pick order, and receive no new stock except the reversal of its own out-movements.

**4. Business rules**

BR-M09.03-01. Pick order [PROPOSED, OI-100]. Only stock in the chosen store counts. (1) "লট ছাড়া" stock first, because it is older than any lot. (2) For an item with `track_expiry`: lots by expiry date, then lot date, then lot number; expired lots are left out of the order. (3) For other items: lots by lot date, then lot number. Example (sample): on 09/12/2026, before SL-26-K7Q2-0042, "বাড়ি" holds ব্রি ধান ৪৯ in two lots, both of CC-26-K7Q2-0003: LT-26-K7Q2-0001 (lot date 20/11/2026, 800.000 kg) and LT-26-K7Q2-0004 (lot date 28/11/2026, 600.000 kg here and 300.000 kg in "হাটের গুদাম"; the lot of HV-26-K7Q2-0003, kept by its correction HV-26-SRV0-0001, M08.02). The sale form preselects LT-26-K7Q2-0001 and SL-26-K7Q2-0042 takes 200.000 kg from it, leaving 600.000 kg.

BR-M09.03-02. Line split (what-if sample, not part of the storyline balances; state right after SL-26-K7Q2-0042: LT-26-K7Q2-0001 600.000 kg and LT-26-K7Q2-0004 600.000 kg in "বাড়ি"): a sale of ২৫ মণ (1,000.000 kg) from "বাড়ি" becomes line 1, 600.000 kg from LT-26-K7Q2-0001 (all it holds), and line 2, 400.000 kg from LT-26-K7Q2-0004; MSG-M09.03-02 is shown. Each line names one lot, so each line's income and cost carry that lot's cycle.

BR-M09.03-03. Expiry order (what-if sample, not part of the storyline balances): কার্বেন্ডাজিম (category `pesticide`, `track_expiry` on, base unit kg) is held in "বাড়ি" in lot "CB-2508", expiry 31/12/2026, 0.500 kg, and lot "CB-2611", expiry 30/11/2027, 1.000 kg, both entered as opening stock on 02/12/2026. An input use of 0.600 kg on CC-26-K7Q2-0007 on 20/12/2026 (M06.03) becomes line 1, 0.500 kg from CB-2508, and line 2, 0.100 kg from CB-2611. Had CB-2508 still held 0.200 kg on 05/01/2027, it would be listed last as "মেয়াদ পেরিয়েছে" and the picker would start at CB-2611.

BR-M09.03-04. Re-pick through sync (what-if sample, not part of the storyline balances; state right after SL-26-K7Q2-0042): "বাড়ি" holds LT-26-K7Q2-0001 600.000 kg and LT-26-K7Q2-0004 600.000 kg. On 12/12/2026, offline, রহিম's phone (K7Q2) sells 400.000 kg naming LT-26-K7Q2-0001 and সেলিম's phone (M3XR) sells 300.000 kg also naming LT-26-K7Q2-0001. রহিম's op arrives first: LT-26-K7Q2-0001 falls to 200.000 kg. সেলিম's op arrives next: 200.000 kg from LT-26-K7Q2-0001 (now `depleted`) and 100.000 kg from LT-26-K7Q2-0004 (now 500.000 kg), two movements on the same line, voucher flagged `lot_repicked`, MSG-M09.03-05 to সেলিম. The item total is 1,500 − 700 = 800.000 kg ("বাড়ি" 500.000 kg, "হাটের গুদাম" 300.000 kg); there is no shortage. Both lots belong to CC-26-K7Q2-0003, so the posting dimensions do not change; section 5 shows the split when they belong to different cycles.

BR-M09.03-05. Lot numbers: the phone's `LT` sequence is per business, device and fiscal year (§3.0.10): LT-26-K7Q2-0001, LT-26-K7Q2-0002, …; the web uses SRV0. A typed supplier batch is kept as typed: "CB-2611". If a second lot of the same business is typed "CB-2611" (another item, or the same item with another expiry date), it is stored as "CB-2611-2" with MSG-M09.03-09; a purchase of the same item with the same batch and expiry joins "CB-2611" (FR-M11.04-05).

BR-M09.03-06. Status examples: after the what-if re-pick of BR-M09.03-04, LT-26-K7Q2-0001 is `depleted`; if a buyer later returns 40.000 kg of that sale into it (M12.03), it is `open` again with 40.000 kg. The lots made by HV-26-K7Q2-0003 (LT-26-K7Q2-0004 and LT-26-K7Q2-0005) were kept by its correction HV-26-SRV0-0001 on 29/11/2026 (M08.02) and never became `void`. Had HV-26-K7Q2-0003 been reversed without a replacement on 29/11/2026, before anything was taken from its lots, they would have become `void`, and their numbers would never be reused.

BR-M09.03-07. Display value (sample, after SL-26-K7Q2-0042, average ৳15.2400 per kg): LT-26-K7Q2-0001 600.000 kg = ৳9,144.00; LT-26-K7Q2-0004 "বাড়ি" 600.000 kg = ৳9,144.00 and "হাটের গুদাম" 300.000 kg = ৳4,572.00; total 1,500.000 kg = ৳22,860.00, which equals the item's value in `item_costs`.

BR-M09.03-08. Expiry warning timing (what-if sample, the কার্বেন্ডাজিম lots of BR-M09.03-03, `expiry_alert_days` = 30): CB-2508 (expiry 31/12/2026) enters the window on 01/12/2026, but it was entered on 02/12/2026, so the first daily check after that, at 07:00 on 03/12/2026, sends NTF-21 "২৮ দিন পর মেয়াদ শেষ" (31/12/2026 − 03/12/2026 = 28 days). If any of it is left on 01/01/2027, NTF-21 "মেয়াদ পেরিয়েছে" follows at 07:00 that day. If the owner corrects the expiry to 31/01/2027 on 05/12/2026, the next warning comes on 01/01/2027 (31/01/2027 − 30 days).

BR-M09.03-09. "লট ছাড়া" example (what-if sample): ডিএপি had 25.000 kg in "বাড়ি" when রহিম switched on "লট ধরে হিসাব" for it. Those 25 kg show as "লট ছাড়া (আগের মজুদ)"; the next purchase makes a lot; the next use takes the 25 kg first.

**5. Ledger and stock effect**

Lots post nothing of their own. They decide which lot each movement names, and through the lot, which crop cycle and plot the income and cost lines of a sale or other use of crop carry (FR-M09.03-10); an input use carries its consuming cycle instead. SL-26-K7Q2-0042 (posted by M12.01) takes 200.000 kg from LT-26-K7Q2-0001 at ৳15.2400:

| Account | Debit | Credit | Dimensions |
|---|---|---|---|
| 1010 নগদ টাকা / Cash | 4,000.00 | | — |
| 1100 পাওনা / Receivable | 2,000.00 | | `party_id` করিম মিয়া |
| 4010 ফসল বিক্রি / Crop sales | | 6,000.00 | `operation_id` CC-26-K7Q2-0003, `asset_id` PL-001 (from LT-26-K7Q2-0001) |
| 5010 বিক্রিত পণ্যের খরচ / COGS | 3,048.00 | | `operation_id` CC-26-K7Q2-0003, `asset_id` PL-001 |
| 1210 ফসল মজুদ / Produce stock | | 3,048.00 | — |
| **Total** | **9,048.00** | **9,048.00** | |

| Item | Store | Lot | movement_type | qty_base | unit_cost | total_cost |
|---|---|---|---|---|---|---|
| ব্রি ধান ৪৯ | বাড়ি | LT-26-K7Q2-0001 | `sale_out` | −200.000 | 15.2400 | −3,048.00 |

Split of a re-picked line over lots of two cycles (sample, rule of FR-M09.03-10 only; the sale posting itself is M12.01): a cash sale line of 300.000 kg (৭.৫ মণ at ৳1,200.00 = ৳9,000.00) re-picked as 200.000 kg from a lot of cycle A and 100.000 kg from a lot of cycle B, average ৳15.2400:

| Account | Debit | Credit | Dimensions |
|---|---|---|---|
| 1010 নগদ টাকা / Cash | 9,000.00 | | — |
| 4010 ফসল বিক্রি / Crop sales | | 6,000.00 | cycle A: round₂(9,000.00 × 200 ÷ 300) |
| 4010 ফসল বিক্রি / Crop sales | | 3,000.00 | cycle B: the rest |
| 5010 বিক্রিত পণ্যের খরচ / COGS | 3,048.00 | | cycle A: 200 × 15.2400 |
| 5010 বিক্রিত পণ্যের খরচ / COGS | 1,524.00 | | cycle B: 100 × 15.2400 |
| 1210 ফসল মজুদ / Produce stock | | 4,572.00 | — |
| **Total** | **13,572.00** | **13,572.00** | |

A transfer of a lot between stores writes `transfer_out` and `transfer_in` with the same lot and no entry (FR-M09.02-05); a lot split (M08.02) is the one transfer whose `transfer_in` carries another (new) lot.

**6. Status flow** (`lots.status`)

| From | To | Who | Condition | Side effects |
|---|---|---|---|---|
| (new) | `open` | System | An in-movement makes the lot (FR-M09.03-03) | `core.inventory.lot.created` |
| `open` | `depleted` | System | Balance zero in every store after a movement | Hidden from pickers and the default list |
| `depleted` | `open` | System | Stock comes back (sale return, reversal of an out-movement, adjust in) | Back in pickers |
| `open`, `depleted` | `void` | System | The voucher that made the lot is reversed without a replacement (not a harvest correction, M08.02) and the lot never had an out-movement | `core.inventory.lot.voided`; number never reused |
| `open`, `depleted` | same | `core.inventory.lot.update` | Expiry date, made-on date or note changed; `version` check | `core.inventory.lot.updated`; warnings recomputed |

A negative balance (a shortage through sync) keeps the lot `open` until a count or an adjustment brings it back to zero.

**7. Permissions** (§2.3 row "Harvest, lots, other use (M08, M09.03)")

| Key | Label (BN / EN) | Owner | Manager | Data entry | Viewer |
|---|---|---|---|---|---|
| `core.inventory.lot.view` | লট দেখা / View lots | ✓ | ✓ | ✓ | ✓ |
| `core.inventory.lot.update` | লটের মেয়াদ ও নোট বদল / Edit lot expiry and note | ✓ | ✓ | — | — |
| `core.inventory.lot.export` | লটের তালিকা নামানো / Export lots | ✓ | ✓ | — | ✓ |

A lot is made and chosen under the key of the voucher being saved (for example `core.sales.sale.create`), so no create key exists. The item flags use `core.master.item.update` (M04.02). The §2.3 row has no E; the update key adds E for the expiry date and note only, so that a mistyped date need not be corrected by reversing a purchase [PROPOSED] (see "Corrections").

**8. Messages**

| ID | Key | Bangla | English |
|---|---|---|---|
| MSG-M09.03-01 | `core.inventory.lot.expired_confirm` | {lot}-এর মেয়াদ {date}-এ শেষ হয়েছে। মেয়াদ পেরোনো জিনিসে ক্ষতি হতে পারে। তবুও এই লট থেকে দেবেন? | {lot} expired on {date}. Expired goods can do harm. Take from this lot anyway? |
| MSG-M09.03-02 | `core.inventory.lot.line_split` | {lot}-এ আছে {qty}; বাকি {rest} পরের লট {next} থেকে নতুন লাইনে নেওয়া হলো | {lot} holds {qty}; the remaining {rest} is taken from the next lot {next} on a new line |
| MSG-M09.03-03 | `core.inventory.lot.expiry_required` | এই পণ্যের প্রতিটি লটে মেয়াদ শেষের তারিখ দিতে হবে | Every lot of this item needs an expiry date |
| MSG-M09.03-04 | `core.inventory.lot.expiry_too_far` | মেয়াদ শেষের তারিখ লটের তারিখ থেকে ১০ বছরের মধ্যে হতে হবে | The expiry date must be within 10 years of the lot date |
| MSG-M09.03-05 | `core.inventory.lot.repicked` | {number}: {lot}-এ যথেষ্ট ছিল না, তাই {qty} একই গুদামের অন্য লট থেকে নেওয়া হয়েছে | {number}: {lot} did not hold enough, so {qty} was taken from another lot in the same store |
| MSG-M09.03-06 | `core.inventory.lot.no_lot_stock` | লট ছাড়া (আগের মজুদ) | No lot (earlier stock) |
| MSG-M09.03-07 | `core.inventory.lot.track_off_blocked` | এই পণ্যের {n}টি লটে এখনো মজুদ আছে, তাই লট ধরে হিসাব বন্ধ করা যাবে না | {n} lots of this item still hold stock, so lots cannot be switched off |
| MSG-M09.03-08 | `core.inventory.lot.saved` | লট {lot} সংরক্ষিত হয়েছে | Lot {lot} has been saved |
| MSG-M09.03-09 | `core.inventory.lot.number_suffixed` | {batch} নম্বর এই ব্যবসায় আগেই আছে, তাই লট নম্বর রাখা হলো {lot} | The number {batch} is already used in this business, so the lot was numbered {lot} |
| MSG-M09.03-10 | `core.inventory.lot.expired_chip` | মেয়াদ পেরিয়েছে | Expired |
| MSG-M09.03-11 | `core.inventory.lot.expiring_chip` | {days} দিন পর মেয়াদ শেষ | Expires in {days} days |
| MSG-M09.03-12 | `core.inventory.lot.none_yet` | এখনো কোনো লট হয়নি। ফসল তোলা বা মেয়াদওয়ালা পণ্য কেনার সময় লট তৈরি হয়। | No lots yet. Lots are made when you harvest or buy goods with an expiry date. |
| MSG-M09.03-13 | `core.inventory.lot.short` | "{store}"-এ {lot}-এ আছে {balance}; {qty} নেওয়া যাবে না | {lot} holds {balance} in "{store}"; {qty} cannot be taken |
| MSG-M09.03-14 | `core.inventory.lot.split_required` | একটি লটে এত পরিমাণ নেই। লাইনটি লট অনুযায়ী ভাগ করুন। | No single lot holds this much. Split the line by lot. |
| MSG-M09.03-15 | `core.inventory.lot.void_chip` | বাতিল হওয়া লট | Voided lot |
| MSG-M09.03-16 | `core.inventory.lot.tracking_started` | এখনকার মজুদ "লট ছাড়া" হিসেবে থাকবে; নতুন মজুদ থেকে লট শুরু হবে | Current stock stays as "no lot"; lots start with new stock |

**9. Edge cases**

| Category | Case | Expected behaviour |
|---|---|---|
| Empty data | A business with no lot-tracked stock opens PG-A34 | MSG-M09.03-12; no list |
| Empty data | A sale of ব্রি ধান ৪৯ from a store that holds none of it | The picker is empty; online save → `INSUFFICIENT_STOCK`; offline → shortage on "লট ছাড়া" of that store (M09.02) |
| Duplicates | Two purchase lines typed with the same batch "CB-2611" for two items | The second lot is stored as "CB-2611-2" (MSG-M09.03-09) |
| Duplicates | The same purchase op (with its new lot) is sent twice | Replayed by `op_id` (FR-ID-03); one lot |
| Deleting a referenced record | The harvest that made a lot is reversed after part of the lot was sold | Online: refused with `INSUFFICIENT_STOCK` (the lot cannot give back what was sold, BR-POST-06); through sync: applied, the lot goes negative with `shortage` and stays `open` |
| Deleting a referenced record | An item whose lots still hold stock is archived (M04.02) | Archive refused as for any item with stock; lots unchanged |
| Cancellation | The user closes the sale form after the app split a line in two | Nothing saved; the split is only on screen |
| Concurrency | Two managers online take 400 kg each from a lot holding 600 kg at the same moment | Row locks on `stock_balances` serialize them; the second gets `INSUFFICIENT_STOCK` naming the lot with 200.000 kg left |
| Concurrency | Owner edits a lot's expiry on the web while the manager edits its note on the phone | Different fields: merged (M25.04) |
| 7 days offline | A phone offline for 7 days sells from lots that another phone emptied | Each op is re-picked to other lots in the same store (BR-M09.03-04); only a store-wide shortage is flagged `shortage` |
| 7 days offline | A lot expires while the phone is offline | The phone uses its own date for the chip and the warning; the server never refuses a sync op for expiry, it flags `expired_lot` when the expiry date is before the voucher date |
| Module disabled | `agri.harvest` switched off | Harvest lots stay and can still be sold, moved and counted; new harvest lots stop |
| Permission removed | A manager loses `core.inventory.lot.update` while editing an expiry offline | The op gets `FORBIDDEN` and goes to Not sent; the lot keeps its old date |
| Closed period | A lot made by an opening stock dated in a locked period | The opening is refused online (`PERIOD_LOCKED`); lots never decide a posting date |
| Closed period | An expiry date is changed after the lock date passed the lot date | Allowed: the expiry date is descriptive and posts nothing |
| Mixed digits | Batch "সিবি-২৬১১" typed with Bangla digits and letters | Digits stored as ASCII; Bangla letters are refused by the pattern with `core.validation.failed`; the user types "CB-2611" |
| Mixed digits | Expiry typed as "৩১/১২/২০২৬" | Stored as 2026-12-31 |
| Very large values | One item with 5,000 open lots (a trader) | The picker shows the first 50 in pick order with search by lot number; the list pages with `limit` and `cursor` |
| Very large values | Expiry 01/01/2040 for a lot dated 02/12/2026 | Refused with MSG-M09.03-04 |

**10. API**

```
GET   /businesses/{b}/lots?filter[item_id]=…i49&filter[stock_location_id]=…s01&filter[status]=open&limit=25&cursor=   core.inventory.lot.view
← 200 { "items": [
          { "id": "0193f1…l01", "lot_no": "LT-26-K7Q2-0001", "item_id": "…i49", "item_name": "ব্রি ধান ৪৯",
            "source_type": "harvest", "source_number": "HV-26-K7Q2-0001", "operation_id": "…c03", "operation_code": "CC-26-K7Q2-0003",
            "lot_date": "2026-11-20", "expiry_date": null, "attributes": { "grade": "a", "moisture_pct": "14.0" },
            "stores": [ { "stock_location_id": "…s01", "qty_base": "600.000" } ],
            "qty_base": "600.000", "display_value": "9144.00", "status": "open", "version": 1 } ],
        "totals": { "qty_base": "1200.000" }, "next_cursor": null }
      Other filters: filter[expiring_days]=30, filter[expired]=true, filter[operation_id]=…, filter[status]=depleted|void

GET   /businesses/{b}/lots/{id}                         core.inventory.lot.view   (adds movements and the "where it went" summary)
GET   /businesses/{b}/lots/pick?item_id=…i49&stock_location_id=…s01&qty=1000&unit_id=…kg&date=2026-12-12   core.inventory.stock.view
← 200 { "lines": [ { "lot_id": "…l01", "lot_no": "LT-26-K7Q2-0001", "qty_base": "600.000" },
                   { "lot_id": "…l07", "lot_no": "LT-26-K7Q2-0004", "qty_base": "400.000" } ], "short_by": "0.000" }

PATCH /businesses/{b}/lots/{id}                         core.inventory.lot.update
→ { "expiry_date": "2027-01-31", "version": 1, "base_values": { "expiry_date": "2026-12-31" } }
← 200 { "id": "0193f2…l31", "lot_no": "CB-2508", "expiry_date": "2027-01-31", "version": 2 }
Errors: VALIDATION_FAILED (MSG-M09.03-03, -04), VERSION_CONFLICT (M25.04), FORBIDDEN, NOT_FOUND

PATCH /businesses/{b}/items/{id}                        core.master.item.update   (M04.02)
→ { "track_lots": true, "track_expiry": true, "version": 3 }
Errors: VALIDATION_FAILED (MSG-M09.03-07; track_expiry without track_lots), VERSION_CONFLICT
```

Line shapes that other features use inside their voucher bodies (online and in sync ops):

```
in-line, new lot:       { "item_id": "…i88", "stock_location_id": "…s01", "qty": "1", "unit_id": "…kg",
                          "lot": { "id": "0193f2…l32", "lot_no": "CB-2611", "expiry_date": "2027-11-30", "mfg_date": "2025-11-15" } }
in-line, existing lot:  { "item_id": "…i49", "stock_location_id": "…s01", "qty": "40", "unit_id": "…kg", "lot_id": "…l01" }
out-line:               { "item_id": "…i49", "stock_location_id": "…s01", "qty": "5", "unit_id": "…maund", "lot_id": "…l01" }
out-line, no-lot stock: { "item_id": "…i90", "stock_location_id": "…s01", "qty": "10", "unit_id": "…kg", "no_lot": true }
expired lot chosen:     { …, "lot_id": "…l31", "confirm_expired": true }
Errors on these lines: INSUFFICIENT_STOCK (online; fields lot_id, store, balance, requested),
VALIDATION_FAILED (rules lot_split_required, expiry_required, lot_void, lot_other_item, expired_not_confirmed)
```

The voucher response lists the movements with `lot_id` and `lot_no`, and `flags` may include `lot_repicked` and `expired_lot`. Sync: entity `lot` (push `update`; lots are created only inside voucher ops) and `stock_balance` rows with `lot_id` (see "Additions to the M25.05 sync entity list").

Internal contract (additions to `StockService`, M09.02):

```php
final class StockLine {           // one requested movement
    public string $itemId; public string $storeId; public string $qtyBase; public string $movementType;
    public ?string $unitCost;     // in-lines only; null = item average
    public ?string $lotId;        // existing lot; null with $noLot = "লট ছাড়া" stock
    public ?NewLot $newLot;       // id, lotNo, lotDate, expiryDate, mfgDate, operationId, partyId, attributes, sourceType
    public bool $noLot = false;
    public bool $viaSync = false; // true: re-pick allowed (FR-M09.03-08)
}
interface LotService {
    /** @return LotPick[] lots in pick order covering $qtyBase in one store (BR-M09.03-01) */
    public function pick(string $itemId, string $storeId, string $qtyBase, \DateTimeImmutable $onDate): array;
}
// StockResult->movements[i]: movementId, lineRef, lotId, lotOperationId, lotAssetId, qtyBase, unitCost, totalCost, shortage, repicked
```

**11. Audit events:** `core.inventory.lot.created` (lot, item, source, quantity), `core.inventory.lot.updated` (changed fields), `core.inventory.lot.voided`, `core.inventory.lot.repicked` (voucher, named lot, lots used, quantities), `core.inventory.lot.expired_used` (voucher, lot, expiry date).

**12. AI:** Hook only. AI entry (M36.02, MS4) may draft lines without a lot; the form preselects lots by the pick order before the user confirms, and the same validation applies (`origin = 'ai'`).

**13. Acceptance criteria**

AC-M09.03-01. Given "বাড়ি" holds ব্রি ধান ৪৯ in LT-26-K7Q2-0001 (800.000 kg, 20/11/2026) and LT-26-K7Q2-0004 (600.000 kg, 28/11/2026), when রহিম enters 5 মণ on the sale form on 09/12/2026, then LT-26-K7Q2-0001 is preselected, and after SL-26-K7Q2-0042 is saved one `sale_out` movement of −200.000 kg with that lot exists, the lot holds 600.000 kg, and the 4010 and 5010 lines carry CC-26-K7Q2-0003 and PL-001.

AC-M09.03-02 (negative). Given LT-26-K7Q2-0001 holds 600.000 kg in "বাড়ি", when a manager saves online a sale line of 700.000 kg naming it, then `INSUFFICIENT_STOCK` naming LT-26-K7Q2-0001 with balance 600.000 is returned and nothing is saved.

AC-M09.03-03 (offline). Given the state of BR-M09.03-04, when রহিম's op (400.000 kg) and then সেলিম's op (300.000 kg), both naming LT-26-K7Q2-0001, arrive through sync, then both are applied, সেলিম's line has two movements (−200.000 kg from LT-26-K7Q2-0001 and −100.000 kg from LT-26-K7Q2-0004), that voucher has flag `lot_repicked`, LT-26-K7Q2-0001 is `depleted`, and no movement has `shortage = true`.

AC-M09.03-04. Given কার্বেন্ডাজিম lots CB-2508 (0.500 kg, expiry 31/12/2026) and CB-2611 (1.000 kg, expiry 30/11/2027), when an input use of 0.600 kg is entered on 20/12/2026, then the form makes two lines, 0.500 kg from CB-2508 and 0.100 kg from CB-2611, and after saving CB-2508 is `depleted`.

AC-M09.03-05 (negative). Given a lot whose expiry date 31/12/2026 has passed, when a user saves on 05/01/2027 an online line naming it without `confirm_expired`, then `VALIDATION_FAILED` with rule `expired_not_confirmed` is returned; with `confirm_expired` = true it is saved and the voucher has flag `expired_lot`.

AC-M09.03-06 (negative). Given an item with one lot holding 0.900 kg, when the owner switches off `track_lots`, then MSG-M09.03-07 is returned with n = 1 and the item is unchanged.

AC-M09.03-07. Given a lot "CB-2611" of কার্বেন্ডাজিম exists, when a purchase line of another item makes a new lot typed "CB-2611", then the new lot is stored as "CB-2611-2" and the response returns that number with MSG-M09.03-09.

AC-M09.03-08. Given `expiry_alert_days` = 30 and CB-2508 (expiry 31/12/2026, 0.500 kg) entered on 02/12/2026, when the daily check runs at 07:00 on 03/12/2026 and again after a restart, then exactly one NTF-21 in-app item "২৮ দিন পর মেয়াদ শেষ" per audience user exists.

---

### M09.04 · Low-stock alert

**M09.04 · Low-stock alert · MS3 · Core · M09 (`core.inventory`) · depends on M09.01, M09.02, M09.03, M04.02, M22.02, M22.03 · tables `items` (`low_stock_qty`), `item_costs` (additions), `stock_balances`, `lots`, `businesses.settings` (`low_stock_alert`) · no entity type**

**1. Description and user story**

Each item can have a low-stock level (`low_stock_qty`, set on the item form since MS2). When the usable stock of the item, in all stores together, falls to or below that level, the stock list marks the item "মজুদ কম", and the owner and the manager get one notification (NTF-22). The list can be filtered to the low items and shared as a buying list, and "এখন কিনুন" opens the purchase form with the item filled in. Stock in expired lots does not count as usable. Levels are per item for the whole business in R1; levels per store come with M09.05 in R2 [OI-102].

As a farmer, I want to know before the urea runs out in the top-dressing season so that I can buy it at the next হাট. Example (sample): রহিম sets ইউরিয়া's level at ২ বস্তা (100.000 kg) on 11/12/2026 while 200.000 kg are at home. If on 20/12/2026 another 80 kg is used after the 20 kg of 15/12/2026, stock falls to 100.000 kg and রহিম gets "মজুদ কম · ইউরিয়া আছে ১০০ কেজি, সীমা ১০০ কেজি".

As a manager going to the হাট, I want a short list of what is low so that I buy everything in one trip.

**2. Input fields**

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `low_stock_qty` (item form PG-A32, M09.01) | কম হলে জানাও / Alert at or below | quantity + unit | N | ≥ 0; converted to the base unit (BR-NUM-02); empty = no level | — | — | `items.low_stock_qty` | Y |
| `settings.low_stock_alert` (business settings PG-A61, M02.01) | মজুদ কমলে জানাও / Low-stock alert | bool | Y | JSON `true` or `false` only [PROPOSED] | true | — | `businesses.settings` (field definition of Part 1 §5.6) | N |
| `low_only` (stock list PG-A31) | শুধু কম মজুদ / Low stock only | bool | N | JSON `true` or `false` only [PROPOSED] | false | — | Screen filter, not stored | Y |

**3. Workflow and functional requirements**

1. The owner or manager types a level on the item form in any unit of the item ("২ বস্তা"); the app converts it to the base unit. If stock is already at or below the new level, MSG-M09.04-05 says so; no notification is sent for that.
2. Every `StockService` transaction recomputes the low state of the items it moved, after the movements and costs are written. The daily stock check at 07:00 recomputes items with expiring lots, because stock can stop being usable without a movement.
3. When an item turns low, the server stores the time and, after the transaction commits, sends NTF-22 through `Notifier`, unless the business has `low_stock_alert` off or the item had NTF-22 in the last `inventory.low_stock_repeat_hours`.
4. When an item is no longer low, the stored time is cleared, so the next fall notifies again.
5. The stock list shows the chip "মজুদ কম" with "হাতে আছে … , সীমা …", a header count, the filter "শুধু কম মজুদ" (sorted by on hand ÷ level, lowest first), "কেনার তালিকা পাঠান" (shares a plain text list through Android's share sheet) and, per item, "এখন কিনুন".

FR-M09.04-01. An item shall be low when `low_stock_qty` is not empty and its usable quantity is at or below it. Usable quantity = `item_costs.qty_on_hand` (all stores) minus the positive balances held in expired lots of items with `track_expiry` (FR-M09.03-12). A negative quantity (a shortage) is low when a level is set.

FR-M09.04-02. The low state shall be recomputed in the `StockService` transaction for each item moved, after a change of `low_stock_qty` or of `track_expiry`, and by the daily stock check at 07:00 Asia/Dhaka for items with lots that expired since the last check.

FR-M09.04-03. When an item becomes low, `item_costs.low_since` shall be set to the time of the change; when it stops being low, `low_since` shall be cleared. These columns are written only by the server.

FR-M09.04-04. NTF-22 shall be sent only when an item becomes low through a movement or the daily check, not through a change of its level; only if the business's `low_stock_alert` is on; and at most once per item per `inventory.low_stock_repeat_hours` (default 24), using `item_costs.low_notified_at`. A fall suppressed by this limit sends nothing later. The `dedupe_subject` is `{item_id}:{low_since}`, so a rerun of the daily check sends nothing twice (BR-M22.02-03).

FR-M09.04-05. NTF-22 shall go to the holders of `core.inventory.movement.create` (Owner and Manager by default), group `stock`, with the M22.03 preferences. The in-app item names the item, usable quantity and level; the push carries only a count (FR-M22.02-04). The push is the shared `stock.news` of NTF-15: one push per user and business per 10-minute window, counting the NTF-15, NTF-21 and NTF-22 items of that window, so items of one business that turn low within the window share one push (Part 6 §7.6, NTF-15).

FR-M09.04-06. PG-A31 shall show the chip "মজুদ কম" with MSG-M09.04-02, the header count MSG-M09.04-07, and the filter MSG-M09.04-03 sorted by usable ÷ level ascending. The chip is shown whether `low_stock_alert` is on or off; when it is off the list shows MSG-M09.04-06 once.

FR-M09.04-07. "এখন কিনুন" shall appear only when `core.purchase` is on and the user holds `core.purchase.purchase.create`; it opens the purchase form (M11.01) with the item filled in and the quantity empty [PROPOSED].

FR-M09.04-08. "কেনার তালিকা পাঠান" shall build, on the phone, a text list of the low items with usable quantity and level in the display unit, without prices, and hand it to the Android share sheet; nothing is sent by the server.

FR-M09.04-09. Offline, the phone shall compute the chip and the filter from its local balances, including unsent movements, marked "আনুমানিক"; notifications come only from the server.

FR-M09.04-10. The web stock page (PG-W11) shall offer the same filter and chip; the dashboard of M23.03 (MS4) shows the low count.

FR-M09.04-11. Shortage notices stay with NTF-15 (M09.02); an item that is short and has a level gets both chips but only one NTF-22 per fall.

**4. Business rules**

BR-M09.04-01. Level test [PROPOSED]: low when usable ≤ level, so that level 0 means "tell me when it runs out". Example (sample, ইউরিয়া, level ২ বস্তা = 100.000 kg set on 11/12/2026): 200.000 kg after PU-26-K7Q2-0001 (10/12/2026) → not low; 180.000 kg after IU-26-K7Q2-0001 (15/12/2026) → not low. What-if: another 80.000 kg out on 20/12/2026 at the average ৳27.5000 (৳2,200.00) leaves 100.000 kg worth ৳2,750.00 → low; `low_since` is set and NTF-22 is sent.

BR-M09.04-02. Boundary: with level 100.000 kg, 100.000 kg is low and 100.001 kg is not.

BR-M09.04-03. Repeat limit (sample, what-if on 20/12/2026): ইউরিয়া turns low at 10:00 → NTF-22. At 15:00 an in-movement of 50.000 kg brings 150.000 kg → not low, `low_since` cleared. At 18:00 a use of 60.000 kg brings 90.000 kg → low again, chip shown, but no NTF-22, because the last one was at 10:00 the same day (within 24 hours). The next NTF-22 for ইউরিয়া is possible from 10:00 on 21/12/2026, on the next fall.

BR-M09.04-04. Expired stock (what-if sample, not part of the storyline balances): an item with level 1.000 kg holds 1.400 kg: 0.600 kg in a lot expiring 31/12/2026 and 0.800 kg in a later lot. At 07:00 on 01/01/2027 the daily check finds usable 0.800 kg ≤ 1.000 kg → low, NTF-22, together with NTF-21 for the expired lot (M09.03). PG-A31 shows MSG-M09.04-09 under the chip.

BR-M09.04-05. Whole-business level (what-if sample; in the storyline all ব্রি ধান ২৮ is in "বাড়ি"): ব্রি ধান ২৮ with level 200.000 kg, 150.000 kg in "বাড়ি" and 300.000 kg in "হাটের গুদাম" is not low (450.000 kg), even though "বাড়ি" alone is below 200 kg.

**5. Ledger and stock effect:** None. The feature reads balances and writes only the low-state columns of `item_costs`.

**6. Status flow** (low state per item, `item_costs.low_since`)

| From | To | Who | Condition | Side effects |
|---|---|---|---|---|
| not low | low | System | Usable ≤ level after a movement or the daily check | `low_since` set; NTF-22 if allowed (FR-M09.04-04); `core.inventory.low_stock.raised` |
| not low | low | System | The level was raised to or above usable | `low_since` set; no NTF; MSG-M09.04-05 to the user who saved |
| low | not low | System | Usable > level, or the level emptied | `low_since` cleared; `core.inventory.low_stock.cleared` |

**7. Permissions:** No new key. The level is set with `core.master.item.update` (M04.02; Owner and Manager); the list uses `core.inventory.stock.view`; the business switch is `core.business.settings.update` (Owner, M02.01); NTF-22 goes to holders of `core.inventory.movement.create`; "এখন কিনুন" needs `core.purchase.purchase.create`.

**8. Messages**

| ID | Key | Bangla | English |
|---|---|---|---|
| MSG-M09.04-01 | `core.inventory.low_stock.chip` | মজুদ কম | Low stock |
| MSG-M09.04-02 | `core.inventory.low_stock.detail` | হাতে আছে {qty}, সীমা {limit} | {qty} on hand, level {limit} |
| MSG-M09.04-03 | `core.inventory.low_stock.filter` | শুধু কম মজুদ | Low stock only |
| MSG-M09.04-04 | `core.inventory.low_stock.buy_now` | এখন কিনুন | Buy now |
| MSG-M09.04-05 | `core.inventory.low_stock.already_low` | মজুদ এখনই এই সীমায় বা তার নিচে আছে। আবার কমলে তখন জানানো হবে। | Stock is already at or below this level. You will be told when it falls again. |
| MSG-M09.04-06 | `core.inventory.low_stock.alerts_off` | ব্যবসার সেটিংসে "মজুদ কমলে জানাও" বন্ধ, তাই শুধু এই তালিকায় দেখা যাবে | "Low-stock alert" is off in business settings, so low stock shows only in this list |
| MSG-M09.04-07 | `core.inventory.low_stock.count` | {n}টি পণ্যের মজুদ সীমায় বা তার নিচে | {n} items are at or below their level |
| MSG-M09.04-08 | `core.inventory.low_stock.share_list` | কেনার তালিকা পাঠান | Share buying list |
| MSG-M09.04-09 | `core.inventory.low_stock.expired_excluded` | মেয়াদ পেরোনো {qty} বাদ দিয়ে হিসাব | Counted without {qty} that has expired |

**9. Edge cases**

| Category | Case | Expected behaviour |
|---|---|---|
| Empty data | No item has a level | No chip, no count; the filter shows "মজুদে কিছু নেই"-style empty list (M09.01 empty state) |
| Empty data | A level is set on an item never stocked (0 on hand) | MSG-M09.04-05 at save; chip shown; no NTF until stock comes in and falls again |
| Duplicates | The daily check runs twice after a restart | `dedupe_key` stops a second NTF-22 (BR-M22.02-03); `low_since` unchanged |
| Duplicates | One sync batch moves the same item 30 times, crossing the level once | One NTF-22 (the crossing), not 30 |
| Deleting a referenced record | A low item is archived (M04.02) | Archived items are left out of the chip, the count and the check |
| Cancellation | The user empties the level on the item form | Item no longer low; `low_since` cleared; no notification |
| Concurrency | Two phones' sales of ইউরিয়া arrive in one batch, the first leaves 120 kg, the second 90 kg | The crossing happens in the second op's transaction; one NTF-22 after it commits |
| 7 days offline | A phone offline for 7 days uses urea below the level | The phone shows the chip at once ("আনুমানিক"); NTF-22 is sent when the ops reach the server, if the server's usable quantity is still at or below the level |
| Module disabled | `core.purchase` switched off | "এখন কিনুন" hidden; chip and NTF-22 unchanged |
| Permission removed | The manager loses `core.inventory.movement.create` | The manager stops receiving NTF-22 from the next send (audience resolved at send time, FR-M22.02-03) |
| Closed period | A movement dated in a locked period arrives late (posted late) and makes the item low | The low state follows the current balance whatever the posting date; NTF-22 sent as usual |
| Mixed digits | Level typed "২ বস্তা" or "১০০" | Converted to 100.000 kg |
| Very large values | Level 99,999,999,999.999 kg | Accepted (BR-NUM-03); the item is always low; the chip shows it |
| Very large values | 2,000 items turn low in one opening-stock import | One push for the business ("{n}টি"), 2,000 in-app items limited by FR-M22.02-11 to the latest 200 on the phone |

**10. API**

```
GET   /businesses/{b}/stock?filter[low]=true&limit=25&cursor=        core.inventory.stock.view
← 200 { "items": [ { "item_id": "…urea", "name": "ইউরিয়া", "qty_base": "100.000", "usable_qty_base": "100.000",
                     "low_stock_qty": "100.000", "is_low": true, "low_since": "2026-12-20T10:00:00+06:00",
                     "display": { "qty": "2.000", "unit": "bag" }, "value": "2750.00" } ],
        "totals": { "low_count": 1 }, "next_cursor": null }

PATCH /businesses/{b}/items/{id}                                      core.master.item.update   (M04.02)
→ { "low_stock_qty": "100.000", "version": 3 }
← 200 { "id": "…urea", "low_stock_qty": "100.000", "is_low": false, "version": 4 }
Errors: VALIDATION_FAILED (core.validation.min), VERSION_CONFLICT (M25.04), FORBIDDEN
```

The phone receives `is_low`, `usable_qty_base` and `low_since` with the `item_cost` rows it already pulls (M25.05).

**11. Audit events:** `core.inventory.low_stock.raised` (item, usable quantity, level, notified yes or no), `core.inventory.low_stock.cleared`. Level changes are `core.master.item.updated` (M04.02).

**12. AI:** No. AI entry does not set levels.

**13. Acceptance criteria**

AC-M09.04-01. Given ইউরিয়া with level 100.000 kg and 180.000 kg on hand, when 80.000 kg is taken out on 20/12/2026, then `low_since` is set, one NTF-22 in-app item "ইউরিয়া আছে ১০০ কেজি, সীমা ১০০ কেজি" reaches the owner and the manager, and PG-A31 shows the chip.

AC-M09.04-02 (negative). Given the same item with 100.001 kg on hand, when the check runs, then the item is not low and no NTF-22 is sent.

AC-M09.04-03 (negative). Given ইউরিয়া had NTF-22 at 10:00 on 20/12/2026, when it turns low again at 18:00 the same day, then the chip is shown and no second NTF-22 is sent.

AC-M09.04-04 (offline). Given a phone offline with 180.000 kg of ইউরিয়া locally, when the user saves a use of 80.000 kg, then the chip "মজুদ কম" appears at once marked "আনুমানিক", and NTF-22 is sent only after the op is applied on the server.

AC-M09.04-05. Given an item with level 1.000 kg holding 0.600 kg in a lot that expired on 31/12/2026 and 0.800 kg in a later lot, when the daily check runs at 07:00 on 01/01/2027, then its usable quantity is 0.800 kg, it is low, and one NTF-22 and one NTF-21 are sent.

AC-M09.04-06. Given `low_stock_alert` is off, when an item turns low, then `low_since` is set, the chip is shown, and no NTF-22 exists.

---

## 3.27 M10 · Party (`core.party`)

| Item | Value |
|---|---|
| Release and milestone | R1 · MS3 (M10.01, M10.02, M10.03, M10.04). The MS2 party subset (one party form, the same-number and similar-name checks, the keys `core.party.party.view`, `.create` and `.update`, the sync entity `party` and the read model `party_balances`) was built with M07.01 (Part 3b, OI-08). This module extends it on the same tables and changes nothing defined there |
| Actors | Owner, Manager, Data entry, Viewer; a platform user who agrees to be linked to a party (M10.03); System (the posting service keeps `party_balances`; a daily job ends link requests that were not answered in time) |
| Depends on | M07.01 (MS2 party subset), M13.11 (posting service, `party_balances`), M13.12 (universal voucher, type `opening_balance`), M13.08 (opening balances, PG-A50), M13.01 (accounts with `requires_party`), M01.03 and M01.06 (user profile, mobile number change), M02.04 (data isolation), M25.03 and M25.05 (duplicates, sync), M26.04 (party erasure rule, OI-60), M31.07 (type fields), M22.02 (Notifier), M12.04 (document renderer used for statements) |
| Tables | `parties` and `party_roles` (additions), `party_balances` (read), `party_merges` (new), `party_links` (new), `vouchers` and `voucher_lines` (type `opening_balance`), `ledger_entries` and `ledger_lines` (read; the merge entry is written by the posting service), `assets`, `operations`, `schedules`, `documents` (party references moved by a merge) |
| Switch off | Not switchable: `core.party` is always on (Part 1 §2.2). A role follows the module that uses it: `worker` is offered while `agri.labor` is on and `landlord` while `agri.farm` is on; `customer`, `supplier`, `lender` and `borrower` are always offered (M10.04). A role whose module is off is kept and shown grey |

Module rules that apply to every feature here: a party is one person or firm per business, with as many roles as needed (M10.04); what a party owes or is owed is never typed into the party record, it comes from vouchers through the posting service (M13.11) and is read from `party_balances`; dues from before the books start enter only as an `opening_balance` voucher (M10.01, M13.08), and earlier loans and দাদন only through the loan form of M13.05; ledger lines are insert-only, so archiving, merging and erasing keep every past entry; the full mobile number and the call button are shown only to users who may create or edit parties (FR-M07.01-09); a party belongs to one business and is linked to a platform user only when that user agrees and the business confirms (M10.03). Party accounts are the accounts with `requires_party = true`; in the farm chart 1100 Receivable, 1110 Advance to workers, 1120 Loans and দাদন given, 2010 Payable, 2020 Wages payable, 2100 Loans taken and 2110 দাদন received. On every screen of this module the balance is shown from the business's side: "পাবো" when the party owes the business (Σ debit − Σ credit over the party's rows on party accounts is above zero) and "দেবো" when the business owes the party (below zero) [PROPOSED].

### M10.01 · Contact and opening balance

**M10.01 · Contact and opening balance · MS3 · Core · M10 (`core.party`) · depends on M07.01, M13.08, M13.11, M13.12, M25.03, M25.05, M26.04, M31.07 · tables `parties` (additions), `party_roles`, `party_merges` (new), `vouchers` and `voucher_lines` (type `opening_balance`), `party_balances` (read), `assets`, `operations`, `schedules`, `documents` · entity types `party/*` (type fields `trade_name`, `market_name`)**

**1. Description and user story**

This feature turns the MS2 party subset into the full contact register of the business: the party list with balances (PG-A36), the full party form (PG-A37), dues from before the books start ("আগের হিসাব"), archive and restore, delete of a party made by mistake, joining two records of the same person, erasing personal details (OI-60) and export. A party's roles are M10.04, its ledger M10.02 and its app link M10.03.

As a farmer who starts using HisabDali in the middle of the season, I want to write what each person owed me or I owed them in my old খাতা, so that the dues are right from the first day. Example (sample): on 10/12/2026 রহিম adds নাসির, a paddy trader who still owes ৳3,000.00 from last season, and বাদল, a seed seller to whom রহিম still owes ৳1,250.00.

As an owner, I want to join "নাসির" and "নাসির পাইকার", which my manager made on his phone without internet, so that one person has one balance. Example: after the join নাসির shows "পাবো ৳৩,৫০০.০০" (BR-M10.01-06).

As an owner, I want to delete a party typed by mistake, archive people I no longer deal with, and erase the personal details of someone who asks me to, while my books stay correct.

As a manager, I want to export the list of customers who owe money, so that I can plan collection visits.

**2. Input fields** (the party form of M07.01, section 2, stays as it is; this table lists the fields added or changed here)

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `roles` | কী হিসেবে / Role | multi-select | Y | At least one active role; all six R1 roles offered by M10.04 | The role the calling screen needs | One row per role | `party_roles.role_key` | Y |
| `opening[]` | আগের হিসাব / Earlier balance | list of rows | N | At most 4 rows, one per account of BR-M10.01-03; shown only with `core.ledger.opening.create` | — | One row per (account, party) in a save (FR-M13.08-02, MSG-M13.08-10) | Rows handed to the opening-balances service of M13.08; one `opening_balance` voucher per save | Y |
| `opening[].account_id` | কিসের হিসাব / Kind | select | Y in a row | An active party account allowed for the party's roles (BR-M10.01-03) | 1100 for a customer, 2010 for a supplier or landlord | — | `voucher_lines.account_id` | Y |
| `opening[].actual_side` | পাবো না দেবো / Owed to or by you | select | Y in a row | `debit` "পাবো" (the party owes the business) or `credit` "দেবো" (the business owes the party), as BR-M13.08-01 allows for the account | The account's normal side | — | Input only; with the book figure it decides the line's `side` (FR-M13.08-05) | Y |
| `opening[].actual_amount` | আসলে কত / Real amount | money | Y in a row | 0.00–999,999,999,999.99 (BR-NUM-03) | — | — | `voucher_lines.meta.actual_amount` | Y |
| `opening[].book_amount_seen` | হিসাবডালিতে আছে / In the books | money (signed) | Y in a row | The party's balance on that account at the end of `opening_date` as the device shows it (0.00 for a new party); checked online (FR-M13.08-04), not through sync (FR-M10.01-06) | Filled by the app | — | `voucher_lines.meta.book_amount` | Y |
| `opening[].note` | নোট / Note | string | N | ≤ 200 characters | "পুরনো খাতা থেকে" | — | `voucher_lines.description` | Y |
| `opening_date` | কোন দিনের শেষের হিসাব / Balance at the end of | date | Y with rows | Not after today (BR-DATE-01); online, after the lock date (FR-M13.08-03) | Today (BR-M10.01-02) | — | `vouchers.voucher_date` | Y |
| `into_party_id` | কার সাথে এক করবেন / Join into | party picker | Y for a merge | Another active party of the business (BR-M10.01-07) | The party named by a `possible_duplicate` flag | — | `party_merges.target_party_id`; `parties.merged_into_id` | N (online only) |
| `confirm_text` | নিশ্চিত করতে লিখুন / Type to confirm | string | Y for erase | Equals "মুছে ফেলুন" (Part 2b M26.04) | — | — | Not stored | N |

The opening rows are entered in the party form when the party is created, or later from the party detail (⋮ → "আগের বাকি যোগ"). Both hand the rows to the opening-balances service of M13.08 (FR-M13.08-11): the user enters what the party really owed or was owed at the end of the opening date, and the server posts only the difference from what HisabDali already shows for that date (d = real − book, BR-M13.08-04). The bulk screen PG-A50 (M13.08) lists the same party rows with the money accounts and loans. Earlier loans and দাদন (1120, 2100, 2110) are entered on the loan form of M13.05 with "আগে থেকে চলছে" (FR-M13.05-04), so that each loan keeps its terms (MSG-M10.01-03).

**3. Workflow and functional requirements**

Party list (PG-A36):

1. Active parties sorted by name, each card with name, role chips (M10.04), the net balance "পাবো ৳…" or "দেবো ৳…" (holders of `core.party.ledger.view`, M10.02), the date of the last entry and flags ("একই নম্বর", "অ্যাপে যুক্ত"). At the top: মোট পাবো and মোট দেবো.
2. Filters: role chips (সবাই · ক্রেতা · বিক্রেতা · শ্রমিক · জমির মালিক · ঋণদাতা · ঋণগ্রহীতা), "পাবো আছে", "দেবো আছে", "বন্ধ করা". Sort: নাম · বাকি বেশি · শেষ লেনদেন. Search by name or the last 4 digits of the number.
3. "নতুন পক্ষ" opens PG-A37. A tap on a card opens the party ledger PG-A38 (M10.02).

Create and edit (PG-A37): sections তথ্য (name, number, village, address, note), ভূমিকা (role chips and role fields, M10.04), আগের হিসাব (opening rows; hidden without `core.ledger.opening.create`), অ্যাপে যুক্ত (M10.03; edit only). The same-number and similar-name checks of M07.01 apply. Save works offline; the party and its opening rows are one op and one server transaction; rows that arrive through sync are posted with the difference computed when the op is applied (FR-M10.01-06).

Earlier balance after creation: party detail ⋮ → "আগের বাকি যোগ" opens the opening rows alone, with "হিসাবডালিতে আছে" for the chosen date and, when this party already has an opening on the account, MSG-M13.08-08. It also works offline (`party` op `opening`, FR-M10.01-06). A wrong opening row is never edited: the user reverses its voucher from the voucher detail (M13.12) or from the line in the party ledger, and enters it again.

Archive and restore: as M07.01 (FR-M07.01-08 checks, MSG-M07.01-07). A merged or erased party is never restored.

Delete (Owner): ⋮ → "মুছে ফেলুন" on a party that nothing refers to (FR-M10.01-09). Otherwise the app explains why and offers "বন্ধ করুন".

Join two records (Owner, online): on the party that should disappear (the source), ⋮ → "একই মানুষ — এক করুন" → choose the party that stays (the target; a party named by a `possible_duplicate` flag and parties with similar names are suggested first) → the preview shows the roles that will be added, the balance per account that will move, the plots, schedules, cycles and papers that will point to the target, and what happens to app links → "এক করুন" with MSG-M10.01-06 → done (MSG-M10.01-07).

Erase personal details (Owner): on an archived party whose balances are all ৳0.00, ⋮ → "ব্যক্তিগত তথ্য মুছুন" → MSG-M26.04-10 → typing "মুছে ফেলুন" → the rule of Part 2b M26.04 runs.

Export: the list as filtered, as CSV or PDF, online only (PG-A36 share, PG-W12 download).

FR-M10.01-01. The party form shall be the MS2 form of M07.01 (FR-M07.01-01 to -12 stay in force) with all R1 roles (M10.04), the opening rows and the link section (M10.03).

FR-M10.01-02. Opening rows shall be handed to the opening-balances service of M13.08 (FR-M13.08-11): online through the `opening` block of the party create, or `POST /businesses/{b}/opening-balances` for "আগের বাকি যোগ"; offline through the `party` op (FR-M10.01-06). The service makes one `opening_balance` voucher per save with one `account` line per row whose difference d = real − book is not 0.00, carrying `party_id`, `account_id`, the computed `side` and `amount` (FR-M13.08-05) and `description`, and posts it by `opening_balance.v1` against 3030 Opening balance equity (BR-M13.08-03). When the rows are given on create, the party, its roles and the voucher shall be written in one transaction (BR-POST-01).

FR-M10.01-03. Opening rows shall require `core.ledger.opening.create` (M13.08). Without it the section is hidden, and the server shall refuse the whole request with `FORBIDDEN`; it shall never save the party without the rows it was sent with.

FR-M10.01-04. On the party form the server shall accept only the accounts that BR-M10.01-03 allows for the party's roles, only active accounts with `requires_party = true`, and only the sides that BR-M13.08-01 allows for the account; otherwise `VALIDATION_FAILED` (rule `account_not_allowed`). A row on 1120, 2100 or 2110 is refused the same way, with MSG-M10.01-03 pointing to the loan form of M13.05.

FR-M10.01-05. The opening date shall not be after today (BR-DATE-01). Online, a date on or before the lock date shall be refused with `PERIOD_LOCKED` (FR-M13.08-03); an op made offline with such a date is posted on the day after the lock date with `posted_late` (BR-POST-08), the voucher keeps its own date, and the book figure is taken at that date.

FR-M10.01-06. Party opening rows shall follow the real-minus-book rule of M13.08 [PROPOSED]. Online, the server checks `book_amount_seen` (FR-M13.08-04, MSG-M13.08-09) and posts d = real − book (FR-M13.08-05), so a second row for the same party and account posts only the change and a repeated figure posts nothing (MSG-M13.08-08 before saving; `VALIDATION_FAILED` with rule `nothing_to_post` and MSG-M13.08-04 when no row makes a line). Through sync, rows made offline on the party form (`party` op `create` with an `opening` block, or `opening`) shall be accepted without the `book_amount_seen` check: the server takes the book figure at posting time and posts d by the same rule `opening_balance.v1`, as an exception to the online-only rule of FR-M13.08-01. When that d differs from the difference the phone showed, PG-A66 lists the op under "Sent with warning" with MSG-M10.01-02; when every row gives d = 0.00, no voucher is written, the phone's voucher number stays unused, and PG-A66 shows MSG-M13.08-04 under "Sent with warning".

FR-M10.01-07. An opening voucher shall never be edited. It is corrected by its reversal (M13.12, key `core.ledger.opening.reverse`) and a new voucher.

FR-M10.01-08. The list shall read balances from `party_balances`. Rows on 1120, 2100 and 2110 shall be counted only for holders of `core.ledger.loan.view` (M13.05); for other users the balance leaves them out and the card shows MSG-M10.02-10. Users without `core.party.ledger.view` see no balance and no totals.

FR-M10.01-09. Delete shall be allowed only to the Owner (`core.party.party.delete`) and only when the party has no voucher, voucher line, ledger line, activity, stock movement, opening line, asset counterparty, operation, schedule, document, attachment, link or merge that refers to it; the row is then removed and sync sends a tombstone (FR-M25.05-06). Otherwise the server returns `VALIDATION_FAILED` (rule `in_use`) with MSG-M10.01-05.

FR-M10.01-10. A merge shall be allowed only to the Owner (`core.party.party.merge`) and only online, and shall run in one transaction: (a) write a `party_merges` row; (b) add to the target every role of the source it lacks (the target's daily wage stays; the source's is used if the target has none); (c) for every party account on which the source's balance is not 0.00, post one entry through the posting service (source type `party_merge`, rule `party_merge.v1`) that moves the balance to the target (BR-M10.01-06); (d) point the references of BR-M10.01-08 to the target; (e) set the source to status `merged` with `merged_into_id` = the target and `mobile_hash` NULL; (f) clear `possible_duplicate` flags that name the other party; (g) write `sync_changes` rows for both parties and the entry.

FR-M10.01-11. An op that arrives through sync after a merge and refers to the source party in a voucher, activity, schedule or opening line shall be applied to the target, flagged `party_merged`, and listed under "Sent with warning" on PG-A66 with MSG-M10.01-10. An `update`, `archive` or role op on the source shall be refused with `INVALID_TRANSITION` and MSG-M10.01-11.

FR-M10.01-12. The target's ledger (M10.02) shall include the source's earlier lines, marked MSG-M10.02-07, and shall leave out the lines of the merge entry, so that its closing balance still equals the target's `party_balances` (BR-M10.02-03).

FR-M10.01-13. Erase shall follow Part 2b (FR and rule of M26.04, OI-60), with key `core.party.party.erase` (Owner): only an archived party whose `party_balances` rows are all 0.00 (else MSG-M26.04-11). It shall also set `erased_at`, end any app link (M10.03) and refuse later edits, restores and merges with MSG-M10.01-12.

FR-M10.01-14. Export (`core.party.party.export`) shall produce the filtered list with the columns of BR-M10.01-09, online, as CSV (UTF-8 with a byte-order mark for spreadsheet programs) or PDF, behind a presigned link valid for `report.export_url_minutes` minutes (default 15, Part 5a). The party list is a list, not a registry report (BR-M23.06-01), so it keeps its background job and the routes of section 10; only the link life is shared with the report exports. Full numbers are included only for holders of `core.party.party.create` or `.update`; balances only for holders of `core.party.ledger.view`.

FR-M10.01-15. Restore of an archived party shall follow M07.01 (number not taken by another active party). A party with status `merged` or with `erased_at` set shall never be restored or edited.

**4. Business rules**

BR-M10.01-01. Opening example (sample). On 10/12/2026 রহিম, on his phone, adds নাসির (customer) with one opening row "1100 পাওনা (ক্রেতার কাছে), পাবো, আসলে ৳3,000.00", and বাদল (supplier) with one row "2010 দেনা (বিক্রেতার কাছে), দেবো, আসলে ৳1,250.00". Both parties are new, so "হিসাবডালিতে আছে" is ৳0.00 and each whole figure is posted (FR-M13.08-05). The app makes OB-26-K7Q2-0006 for নাসির and OB-26-K7Q2-0007 for বাদল, both dated 10/12/2026, after the lock date 30/11/2026. The entries are in section 5. নাসির's list card shows "পাবো ৳৩,০০০.০০" and বাদল's "দেবো ৳১,২৫০.০০".

BR-M10.01-02. Opening date [PROPOSED, OI-104]: the date the user picks, default today, so that an old due is brought in on the day the party is added and never needs a locked period. The business-wide wizard PG-A50 (M13.08) defaults to the last day of the previous month (BR-M13.08-05); party rows added later use their own date. The real amount is the balance at the end of that date, so entries of the same day already in HisabDali are part of the book figure.

BR-M10.01-03. Accounts offered for an opening row on the party form [PROPOSED-G4]:

| Account | Offered | Usual side | Other side allowed (BR-M13.08-01) |
|---|---|---|---|
| 1100 পাওনা (ক্রেতার কাছে) / Receivable | Always; default for a customer | `debit` "পাবো": the party owes the business | `credit` "দেবো": the customer paid in advance |
| 2010 দেনা (বিক্রেতার কাছে) / Payable | Always; default for a supplier or landlord | `credit` "দেবো": the business owes the party | `debit` "পাবো": the business paid in advance |
| 1110 শ্রমিকের অগ্রিম / Advance to workers | Role `worker` | `debit` | — |
| 2020 বাকি মজুরি / Wages payable | Role `worker` | `credit` | — |

Rows on 1110 and 2020 also need `agri.labor.wage.view`, or they are not offered. Loans and দাদন (1120, 2100, 2110) are not offered: their opening is made by the loan form of M13.05 ("আগে থেকে চলছে", FR-M13.05-04), which keeps the loan's terms and its `operation_id`; the party form shows MSG-M10.01-03 with a button to it.

BR-M10.01-04. Opening again for the same party and account [PROPOSED]. Example: নাসির's row on 1100 is in OB-26-K7Q2-0006. On 12/12/2026 রহিম, online, opens "আগের বাকি যোগ" for নাসির: the form shows MSG-M13.08-08 naming OB-26-K7Q2-0006 and "হিসাবডালিতে আছে ৳3,000.00" at the end of 12/12/2026. Entering "পাবো ৳3,000.00" again posts nothing: `VALIDATION_FAILED` with rule `nothing_to_post` and MSG-M13.08-04. (What-if, not part of the storyline balances: entering ৳3,200.00 would post Dr 1100 ৳200.00 (নাসির) / Cr 3030 ৳200.00; totals ৳200.00 each.) A loan to নাসির would be entered on the loan form of M13.05, not here.

BR-M10.01-05. Delete or archive or erase or join:

| Action | When to use | Who | Allowed when | Effect on books |
|---|---|---|---|---|
| মুছে ফেলুন (delete) | Typed by mistake, never used | Owner | Nothing refers to the party (FR-M10.01-09) | None: there is nothing to keep |
| বন্ধ করুন (archive) | No more dealings | Owner, Manager | All balances ৳0.00 and no open use (FR-M07.01-08) | None; history stays; can be restored |
| ব্যক্তিগত তথ্য মুছুন (erase) | The person asks for their details to be removed | Owner | Archived, all balances ৳0.00 (OI-60) | None; name becomes "মুছে ফেলা পক্ষ #…"; final |
| এক করুন (merge) | The same person was entered twice | Owner, online | BR-M10.01-07 | One entry per account that moves the source's balance to the target; final [OI-106] |

BR-M10.01-06. Merge example (sample, OI-84). On 11/12/2026 সেলিম, offline on his phone M3XR, adds "নাসির পাইকার" with নাসির's number and an opening row "পাবো ৳500.00" on 1100 (OB-26-M3XR-0001, dated 11/12/2026). The phone syncs on 12/12/2026: the party is saved without lookup hash and flagged `possible_duplicate` (FR-M07.01-04), and the voucher is posted (the new party's book figure at posting time is ৳0.00, so d = ৳500.00, FR-M10.01-06). On 13/12/2026 রহিম joins "নাসির পাইকার" into নাসির. The preview shows: roles to add none (both are customers); balance to move 1100 ৳500.00; nothing else to repoint. The merge entry dated 13/12/2026 is in section 5. After it, নাসির's `party_balances` row on 1100 holds debit ৳3,500.00, credit ৳0.00, balance ৳3,500.00 ("পাবো ৳৩,৫০০.০০"), and "নাসির পাইকার" holds debit ৳500.00, credit ৳500.00, balance ৳0.00 with status `merged`.

BR-M10.01-07. A merge is refused when:

| Condition | Result |
|---|---|
| Source and target are the same party | `VALIDATION_FAILED` (rule `same_party`), MSG-M10.01-09 |
| Target is archived, merged or erased | `VALIDATION_FAILED` (rule `target_not_active`), MSG-M10.01-09 |
| Source is merged or erased | `INVALID_TRANSITION`, MSG-M10.01-11 or MSG-M10.01-12 |
| Both are linked to different app accounts (M10.03) | `VALIDATION_FAILED` (rule `both_linked`), MSG-M10.01-08 |
| Either side changed since the preview | `VERSION_CONFLICT`; the preview is shown again |
| No internet | Not offered (`core.common.internet_required`) |

An archived source may be merged; its balances are then all ৳0.00 and only references move.

BR-M10.01-08. What a merge moves [PROPOSED, OI-84]:

| Record | After the merge |
|---|---|
| Vouchers, voucher lines, ledger lines, activities, stock movements of the source | Unchanged (history; ledger lines are insert-only). The source's balances move by the merge entry |
| `party_balances` | Source rows end at 0.00; target rows include the moved amounts |
| Active assets with `counterparty_party_id` = source (a leased or borga plot, a hired machine) | Point to the target |
| Active or paused schedules, and operations not completed or abandoned, with `party_id` = source | Point to the target |
| Active documents and attachments owned by the source (`owner_type` = `party`) | Point to the target |
| Roles | Union (FR-M10.01-10 b) |
| App link (M10.03) | Moves to the target if the target has none; a pending request of the source is cancelled |
| Number | The source keeps its encrypted number for history with `mobile_hash` NULL; the target keeps its own |

BR-M10.01-09. Export columns: name; roles; village; last 4 digits or the full number (FR-M10.01-14); balance per party account and net (পাবো or দেবো); date of the last entry; status; flags. The CSV uses English digits and the column names of `document_language` (Part 1 §5.3 `businesses.settings`).

**5. Ledger and stock effect**

Opening entries of BR-M10.01-01 (rule `opening_balance.v1` of M13.08, BR-M13.08-03 [PROPOSED-G4]; the book figure was ৳0.00, so each party line equals the real figure):

OB-26-K7Q2-0006, 10/12/2026, নাসির:

| Line | Account | Debit | Credit | party_id |
|---|---|---|---|---|
| 1 | 1100 পাওনা (ক্রেতার কাছে) / Receivable | 3,000.00 | | নাসির |
| 2 | 3030 শুরুর হিসাবের সমন্বয় / Opening balance equity | | 3,000.00 | — |
| | **Total** | **3,000.00** | **3,000.00** | |

OB-26-K7Q2-0007, 10/12/2026, বাদল:

| Line | Account | Debit | Credit | party_id |
|---|---|---|---|---|
| 1 | 3030 Opening balance equity | 1,250.00 | | — |
| 2 | 2010 দেনা (বিক্রেতার কাছে) / Payable | | 1,250.00 | বাদল |
| | **Total** | **1,250.00** | **1,250.00** | |

OB-26-M3XR-0001, 11/12/2026, "নাসির পাইকার": Dr 1100 ৳500.00 ("নাসির পাইকার") / Cr 3030 ৳500.00; debit total ৳500.00, credit total ৳500.00.

Merge entry of BR-M10.01-06, 13/12/2026, rule `party_merge.v1` [PROPOSED-G4], source type `party_merge` (the `party_merges` row), entry kind `original`:

| Line | Account | Debit | Credit | party_id |
|---|---|---|---|---|
| 1 | 1100 Receivable | 500.00 | | নাসির (target) |
| 2 | 1100 Receivable | | 500.00 | নাসির পাইকার (source) |
| | **Total** | **500.00** | **500.00** | |

The merge entry changes no account balance; it only moves the party dimension. A source balance on the credit side (for example ৳800.00 owed on 2010) is moved the other way: Dr 2010 ৳800.00 (source) / Cr 2010 ৳800.00 (target). The entry is dated the day of the merge, which is always after the lock date because the lock date can be yesterday at the latest (M13.01, MSG-M13.01-02). Reversal of an opening voucher swaps its lines (BR-POST-04). A merge entry is never reversed (OI-106). No stock effect.

**6. Status flow** (`parties.status`: `active`, `archived`, `merged` (addition); `erased_at` marks an erased archived party)

| From | To | Who | Condition | Side effects |
|---|---|---|---|---|
| (new) | `active` | The key of BR-M07.01-04 | Valid; number free online; opening rows need `core.ledger.opening.create` | Roles and opening voucher written in the same transaction |
| `active` | `archived` | `core.party.party.update` | FR-M07.01-08 | Hidden from pickers |
| `archived` | `active` | `core.party.party.update` | Not erased; number free | — |
| `active` or `archived` | `merged` | `core.party.party.merge` (Owner, online) | BR-M10.01-07 | FR-M10.01-10; final |
| `archived` | `archived`, `erased_at` set | `core.party.party.erase` (Owner) | All balances ৳0.00 | Personal details removed (M26.04); link ended; final |
| `active`, nothing refers to it | (deleted) | `core.party.party.delete` (Owner) | FR-M10.01-09 | Row removed; tombstone in sync |

**7. Permissions** (§2.3 row "Parties and dues (M10)": Owner V C E D X, Manager V C E X, Data entry V C, Viewer V X)

| Key | Label (BN / EN) | Owner | Manager | Data entry | Viewer |
|---|---|---|---|---|---|
| `core.party.party.view` | লোকজনের তালিকা দেখা / View parties | ✓ | ✓ | ✓ | ✓ |
| `core.party.party.create` | নতুন লোক যোগ / Add parties | ✓ | ✓ | ✓ | — |
| `core.party.party.update` | লোকের তথ্য বদল ও বন্ধ / Edit and archive parties | ✓ | ✓ | — | — |
| `core.party.party.delete` | ভুল করে যোগ করা পক্ষ মোছা / Delete unused parties | ✓ | — | — | — |
| `core.party.party.merge` | একই মানুষের দুই হিসাব এক করা / Join duplicate parties | ✓ | — | — | — |
| `core.party.party.export` | পক্ষের তালিকা export / Export parties | ✓ | ✓ | — | ✓ |
| `core.party.party.erase` | পক্ষের ব্যক্তিগত তথ্য মোছা / Erase a party's personal details (Part 2b) | ✓ | — | — | — |

Opening rows also need `core.ledger.opening.create` and their reversal `core.ledger.opening.reverse` (M13.08: Owner and Manager). Data entry may add a party but not its earlier balance.

**8. Messages**

| ID | Key | Bangla | English |
|---|---|---|---|
| MSG-M10.01-01 | `core.party.opening.saved` | {name}-এর আগের হিসাব লেখা হলো: {direction} {amount} | Earlier balance recorded for {name}: {direction} {amount} |
| MSG-M10.01-02 | `core.party.opening.posted_difference` | {name}-এর আগের হিসাব: {date} শেষে আসলে {real} ধরা হলো। এর মধ্যে {app}-এ অন্য এন্ট্রি আসায় হিসাবে গেল {posted}। | {name}'s earlier balance: {real} at the end of {date} was kept. Other entries for that date arrived meanwhile, so {posted} was posted. |
| MSG-M10.01-03 | `core.party.opening.use_loan_form` | ঋণ বা দাদনের আগের হিসাব "ঋণ ও দাদন"-এ "আগে থেকে চলছে" দিয়ে লিখুন | Enter an earlier loan or দাদন under "Loans and দাদন" with "Taken before using {app}" |
| MSG-M10.01-04 | `core.party.party.deleted` | "{name}" তালিকা থেকে পুরোপুরি মুছে ফেলা হলো | "{name}" has been deleted |
| MSG-M10.01-05 | `core.party.party.delete_in_use` | "{name}"-এর নামে লেনদেন বা অন্য তথ্য আছে, তাই মোছা যাবে না। দরকার না থাকলে বন্ধ করে রাখুন। | "{name}" has entries or other records, so it cannot be deleted. Archive it instead. |
| MSG-M10.01-06 | `core.party.merge.confirm` | "{source}"-কে "{target}"-এর সাথে এক করবেন? {roles} যোগ হবে, {amount} "{target}"-এর হিসাবে যাবে। পরে আলাদা করা যাবে না। | Join "{source}" into "{target}"? {roles} will be added and {amount} will move to "{target}". This cannot be undone. |
| MSG-M10.01-07 | `core.party.merge.done` | "{source}" আর "{target}" এখন একজন। পুরনো লেনদেন "{target}"-এর খাতায় দেখা যাবে। | "{source}" and "{target}" are now one party. Earlier entries show in "{target}"'s ledger. |
| MSG-M10.01-08 | `core.party.merge.both_linked` | দুজনেই আলাদা অ্যাপ অ্যাকাউন্টের সাথে যুক্ত। আগে একজনের যোগ বাদ দিন, তারপর এক করুন। | Both are linked to different app accounts. End one link first, then join them. |
| MSG-M10.01-09 | `core.party.merge.not_allowed` | "{target}"-এর সাথে এক করা যাবে না: {reason} | Cannot join into "{target}": {reason} |
| MSG-M10.01-10 | `core.party.merge.entry_redirected` | "{source}"-এর নামে আসা এন্ট্রি "{target}"-এর হিসাবে লেখা হলো, কারণ দুজনকে এক করা হয়েছে | An entry sent for "{source}" was recorded for "{target}", because the two were joined |
| MSG-M10.01-11 | `core.party.party.merged_read_only` | "{source}" এখন "{target}"-এর অংশ। কিছু বদলাতে "{target}" খুলুন। | "{source}" is now part of "{target}". Open "{target}" to make changes. |
| MSG-M10.01-12 | `core.party.party.erased_read_only` | এই পক্ষের ব্যক্তিগত তথ্য মুছে ফেলা হয়েছে; শুধু পুরনো হিসাব দেখা যাবে | This party's personal details were erased; only past entries can be viewed |
| MSG-M10.01-13 | `core.party.export.ready` | তালিকা তৈরি হয়েছে: {count}টি পক্ষ | The list is ready: {count} parties |
| MSG-M10.01-14 | `core.party.party.list_empty` | এখানে এখনো কেউ নেই। "নতুন পক্ষ" চেপে প্রথম জনকে লিখুন। | Nobody here yet. Tap "New party" to add the first one. |

Online-only actions: merge, export (`core.common.internet_required`). Erase is online only as in Part 2b. The same-number, similar-name and archive messages of M07.01 (MSG-M07.01-01 to -08) and the erase messages of Part 2b (MSG-M26.04-10, -11) are reused, and so are the opening messages of M13.08 (MSG-M13.08-04, -08, -09, -10).

**9. Edge cases**

| Category | Case | Expected behaviour |
|---|---|---|
| Empty data | A new business opens PG-A36 | MSG-M10.01-14 with "নতুন পক্ষ"; totals hidden |
| Empty data | An opening row with no amount | `core.validation.required` on the row; the party is not saved until the row is filled or removed |
| Duplicates | The same earlier balance typed twice online | MSG-M13.08-08 before saving; the second save posts nothing (`nothing_to_post`, MSG-M13.08-04) (BR-M10.01-04) |
| Duplicates | Two phones offline enter the same person with the same number and an opening each | Second party flagged `possible_duplicate` (FR-M07.01-04); both vouchers posted (each new party's book figure is ৳0.00); the owner joins them (BR-M10.01-06) and, if the old due was entered twice, reverses one opening voucher |
| Deleting a referenced record | The owner tries to delete বাদল, who has OB-26-K7Q2-0007 | MSG-M10.01-05; "বন্ধ করুন" offered, which is refused while ৳1,250.00 is owed (MSG-M07.01-07) |
| Deleting a referenced record | The owner merges a party that is the landlord of leased plot PL-005 | The plot's `counterparty_party_id`, its `lease_due` schedule and open cycles point to the target (BR-M10.01-08) |
| Cancellation | The owner closes the merge preview | Nothing changes; the flag stays |
| Cancellation | A wrong opening amount | Reverse the OB voucher (FR-M10.01-07) and enter the right amount; the party ledger shows both lines and the reversal |
| Concurrency | The owner merges "নাসির পাইকার" while সেলিম's phone, offline, records a collection from "নাসির পাইকার" | The collection arrives after the merge and is applied to নাসির with flag `party_merged` and MSG-M10.01-10 (FR-M10.01-11) |
| Concurrency | Two owners' devices merge the same source into two different targets | The first commits; the second gets `VERSION_CONFLICT` (source version changed) and the source now shows MSG-M10.01-11 |
| 7 days offline | সেলিম adds 6 customers with earlier balances during 7 days offline | Each party op carries its opening rows; all are applied in order, each row posted as real − book at that moment (FR-M10.01-06); any opening dated on or before the lock date is posted late on the day after it (FR-M10.01-05) |
| Module disabled | `agri.labor` is off | Opening rows on 1110 and 2020 are not offered; existing rows stay in balances and the ledger |
| Permission removed | Data entry opens PG-A37 | The আগের হিসাব section is not shown; an API request with `opening` returns `FORBIDDEN` and nothing is saved |
| Closed period | Online opening dated 25/11/2026 with lock date 30/11/2026 | `PERIOD_LOCKED` with `core.ledger.period_locked`; the user picks a later date |
| Closed period | The owner merges on 13/12/2026 a source whose entries all lie before the lock date 30/11/2026 | Allowed; the old entries stay; the merge entry is dated 13/12/2026 (section 5) |
| Mixed digits | Opening "৩,০০০" | Stored as 3000.00 (BR-TXT-03) |
| Very large values | An opening of ৳1,00,00,00,00,000.00 (one trillion taka) | Refused with `core.validation.max` (BR-NUM-03) |
| Very large values | 5,000 parties and an export of all | The list loads 50 at a time; the export runs as a background job and the link arrives with MSG-M10.01-13 |

**10. API**

```
GET   /businesses/{b}/parties?filter[role]=customer&filter[balance]=receivable&sort=-balance&q=নাসির&limit=25     core.party.party.view
← 200 { "items": [ { "id": "0193f2…p51", "name": "নাসির", "mobile_last4": "0551", "roles": [ { "role_key": "customer" } ],
          "balance": { "net": "3500.00", "side": "receivable", "by_account": [ { "account_code": "1100", "balance": "3500.00" } ] },
          "last_entry_on": "2026-12-13", "flags": [], "link_status": "none", "status": "active", "version": 4 } ],
        "totals": { "receivable": "3500.00", "payable": "0.00" }, "next_cursor": null }
        (balance and totals only with core.party.ledger.view; rows on 1120, 2100, 2110 only with core.ledger.loan.view)

POST  /businesses/{b}/parties                       key of BR-M07.01-04; core.ledger.opening.create when "opening" is sent
→ { "id": "0193f2…p51", "name": "নাসির", "mobile": "01712000551", "location_id": "…v07",
    "roles": [ { "role_key": "customer" } ],
    "opening": { "id": "0193f2…v61", "number": "OB-26-K7Q2-0006", "voucher_date": "2026-12-10",
                 "rows": [ { "account_id": "…a1100", "actual_side": "debit", "actual_amount": "3000.00",
                             "book_amount_seen": "0.00", "note": "পুরনো খাতা থেকে" } ] } }
← 201 { "id": "…p51", "status": "active", "version": 1,
        "opening": { "id": "…v61", "number": "OB-26-K7Q2-0006", "status": "posted", "total": "3000.00", "lines_made": 1,
                     "lines": [ { "account_code": "1100", "side": "debit", "amount": "3000.00" } ] } }
← 422 { "error": { "code": "VALIDATION_FAILED", "message_key": "core.validation.failed",
        "fields": { "opening.rows.0.account_id": [ { "rule": "account_not_allowed",
        "message_key": "core.party.opening.use_loan_form" } ] }, "trace_id": "…" } }   (a row on 2110 sent from the party form)

POST  /businesses/{b}/opening-balances              core.ledger.opening.create   ("আগের বাকি যোগ" after creation; M13.08)
→ { "id": "0193f2…v63", "number": "OB-26-K7Q2-0008", "voucher_date": "2026-12-12",
    "rows": [ { "account_id": "…a1100", "party_id": "…p51", "actual_side": "debit", "actual_amount": "3000.00",
                "book_amount_seen": "3000.00" } ] }
← 422 { "error": { "code": "VALIDATION_FAILED", "message_key": "core.ledger.opening.nothing_to_post",
        "fields": { "rows.0": [ { "rule": "nothing_to_post", "params": { "earlier": "OB-26-K7Q2-0006" } } ] }, "trace_id": "…" } }
        (BR-M10.01-04; nothing saved, the number OB-26-K7Q2-0008 stays unused)

GET   /businesses/{b}/parties/{id}/merge-preview?into=…p51                 core.party.party.merge (online)
POST  /businesses/{b}/parties/{id}/merge                                    core.party.party.merge (online)
→ { "into_party_id": "…p51", "version": 2, "into_version": 3 }
← 200 { "merge_id": "0193f3…m01", "source": { "id": "…p52", "status": "merged", "merged_into_id": "…p51" },
        "target": { "id": "…p51", "version": 4, "roles_added": [] },
        "moved": [ { "account_code": "1100", "amount": "500.00" } ], "entry_id": "…e91",
        "repointed": { "assets": 0, "schedules": 0, "operations": 0, "documents": 0 } }

DELETE /businesses/{b}/parties/{id}                                         core.party.party.delete
← 204    ← 422 { "error": { "code": "VALIDATION_FAILED", "fields": { "id": [ { "rule": "in_use",
        "message_key": "core.party.party.delete_in_use", "params": { "uses": ["voucher"] } } ] }, "trace_id": "…" } }

POST  /businesses/{b}/parties/{id}/erase                                    core.party.party.erase (Part 2b M26.04)
POST  /businesses/{b}/parties/export                                        core.party.party.export (online)
→ { "format": "csv", "filters": { "role": "customer", "balance": "receivable" } }
← 202 { "job_id": "…j12" }
GET   /businesses/{b}/parties/export/{job_id}                              core.party.party.export
← 200 { "status": "done", "url": "https://…", "expires_at": "2026-12-13T10:15:00+06:00", "rows": 37 }   (the app shows MSG-M10.01-13)
Errors: VALIDATION_FAILED, UNKNOWN_FIELD (a `meta` key not in field_definitions), FORBIDDEN, VERSION_CONFLICT, INVALID_TRANSITION, PERIOD_LOCKED, NOT_FOUND
```

Sync entity `party` (M25.05, changed row): push actions `create` (may carry the `opening` block with the client ID and number of its voucher), `update`, `archive`, `delete`, and `opening` ("আগের বাকি যোগ" made offline; the same block, after the party's earlier ops); the payload adds `status` `merged`, `merged_into_id`, `erased_at` and the read-only `link_status`. The server posts the rows of both by FR-M10.01-06; a later opening is not a `voucher` op, because the generic voucher create refuses the type `opening_balance` (FR-M13.08-01). Merge and export are online only.

**11. Audit events:** `core.party.party.deleted`, `core.party.party.merged` (source, target, amounts moved per account, references moved), `core.party.party.exported` (filters and row count, never the rows), `core.party.opening.created` and `core.party.opening.reversed` (party, account, amount), `core.security.party.erased` (Part 2b, party ID only).

**12. AI:** Hook only. AI entry (M36.02, MS4) may match a party named in a spoken entry to the list and may offer "নতুন পক্ষ" prefilled with the name, saved only after the user confirms on this form with the same validation; it never enters earlier balances, merges or deletes.

**13. Acceptance criteria**

AC-M10.01-01. Given no party নাসির and lock date 30/11/2026, when রহিম saves নাসির as a customer with an opening row "পাবো ৳3,000.00" on 1100 dated 10/12/2026 ("হিসাবডালিতে আছে" ৳0.00), then the party, its role and OB-26-K7Q2-0006 exist in one transaction, the entry is Dr 1100 ৳3,000.00 (নাসির) / Cr 3030 ৳3,000.00, and PG-A36 shows "পাবো ৳৩,০০০.০০".

AC-M10.01-02 (negative). Given a Data entry member, when the party form is saved with an `opening` block, then `FORBIDDEN` is returned and neither the party nor a voucher is created.

AC-M10.01-03 (negative). Given OB-26-K7Q2-0006 is posted, when an online opening row for নাসির on 1100 dated 12/12/2026 is saved with `book_amount_seen` ৳0.00, then `VALIDATION_FAILED` with rule `book_changed`, the book figure ৳3,000.00 and MSG-M13.08-09 is returned and nothing is saved; when it is saved again with `book_amount_seen` ৳3,000.00 and real ৳3,000.00, then rule `nothing_to_post` with MSG-M13.08-04 is returned and no voucher is written.

AC-M10.01-04. Given নাসির (1100 balance ৳3,000.00) and "নাসির পাইকার" (1100 balance ৳500.00, flag `possible_duplicate`), when the owner joins "নাসির পাইকার" into নাসির on 13/12/2026, then one entry Dr 1100 ৳500.00 (নাসির) / Cr 1100 ৳500.00 (নাসির পাইকার) exists with source type `party_merge`, নাসির's balance is ৳3,500.00, the source has status `merged` and balance ৳0.00, and both flags are cleared.

AC-M10.01-05 (offline). Given the merge of AC-M10.01-04, when সেলিম's phone later pushes a `collection` with `party_id` = "নাসির পাইকার", then it is posted with `party_id` = নাসির, flagged `party_merged`, and shown under "Sent with warning" with MSG-M10.01-10.

AC-M10.01-06 (negative). Given বাদল has OB-26-K7Q2-0007, when the owner deletes বাদল, then `VALIDATION_FAILED` with rule `in_use` and MSG-M10.01-05 is returned and বাদল stays.

AC-M10.01-07 (concurrency). Given two devices of the owner open the merge preview of the same source, when both confirm with source version 2, then the first succeeds and the second gets `VERSION_CONFLICT`.

AC-M10.01-08. Given lock date 30/11/2026 and an offline opening dated 25/11/2026, when it syncs on 12/12/2026, then the voucher keeps 25/11/2026, the entry is dated 01/12/2026 with `posted_late = true`.

AC-M10.01-09 (offline). Given a customer with no entries on the phone (what-if, not part of the storyline balances) and an offline "আগের বাকি যোগ" of real ৳1,000.00 "পাবো" on 1100 dated 20/12/2026 with "হিসাবডালিতে আছে" ৳0.00, when a sale on credit of ৳400.00 to that customer dated 19/12/2026 from another phone is posted before the op arrives, then the opening posts Dr 1100 ৳600.00 / Cr 3030 ৳600.00, the customer's balance at the end of 20/12/2026 is ৳1,000.00, and PG-A66 lists the op under "Sent with warning" with MSG-M10.01-02.

---

### M10.02 · Party ledger

**M10.02 · Party ledger (বাকি খাতা) and statement share · MS3 · Core · M10 (`core.party`) · depends on M10.01, M13.01, M13.11, M13.12, M25.05, M12.04, M11.02, M12.02, M07.02, M13.05 · tables `party_balances`, `ledger_entries`, `ledger_lines`, `vouchers`, `voucher_lines`, `parties` (read only) · entity types —**

**1. Description and user story**

The party ledger (বাকি খাতা, PG-A38) shows everything the business and one party owe each other: a header with the balance per account and the net, then every entry by date with a running balance, and the actions that settle it ("টাকা পেলাম", "টাকা দিলাম"). It reads the ledger; it never stores its own figures. The statement can be shared with the party as a PDF or a short text. Lists across all parties (who owes most, how old the dues are) are M13.04 on PG-A53.

As a farmer, I want to open করিম মিয়া's খাতা and see that he still owes me for the paddy of 09/12/2026, so that I ask for the right amount. Example (sample): his ledger shows "পাবো ৳২,০০০.০০" from SL-26-K7Q2-0042 (BR-M10.02-02).

As an owner, I want to send নাসির his statement on WhatsApp, so that we agree on the figure before I visit him.

As a manager, I want to see a worker's wages and payments in the same খাতা as everyone else, so that I learn one screen. Example: জলিল's খাতা shows "দেবো ৳৬০০.০০" (BR-M07.01-05).

**2. Input fields** (filters and share options; the ledger has no editable data)

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `from` | থেকে / From | date | Y | ≤ `to` | First day of the current fiscal year (01/07) | — | Not stored | Y (within the 400-day history, FR-M25.05-07) |
| `to` | পর্যন্ত / To | date | Y | ≤ today | Today | — | Not stored | Y |
| `account_code` | কোন হিসাব / Account | select | N | One of the party's accounts the user may see (FR-M10.02-05) | All | — | Not stored | Y |
| `hide_reversed` | বাতিলগুলো লুকান / Hide reversed | bool | N | JSON `true` or `false` only [PROPOSED] | false | — | Not stored | Y |
| `share_format` | কীভাবে পাঠাবেন / Share as | select | Y when sharing | `pdf` বিস্তারিত হিসাব, `text` ছোট বার্তা | `pdf` | — | Not stored | Y |
| `language` | ভাষা / Language | select | N | `bn`, `en` | The business's `document_language` | — | Not stored | Y |

**3. Workflow and functional requirements**

1. PG-A38 opens from a party card, a party picker's "খাতা দেখুন", a voucher's party name or a search.
2. Header: name, role chips, call button (FR-M07.01-09), the "অ্যাপে যুক্ত" badge (M10.03), the balance per account in plain words (for example "বিক্রির বাকি · পাবো ৳২,০০০.০০", "মজুরি · দেবো ৳৬০০.০০") and the net, with MSG-M10.02-11 when the party has both পাবো and দেবো.
3. Lines, newest at the bottom like a paper খাতা, grouped by month: date, document number and what it was, "দিলাম" (debit), "পেলাম" (credit), running balance with পাবো or দেবো. A tap opens the voucher (M13.12).
4. Actions under the header, each opening its own form prefilled with the party and the amount due on that account: "টাকা পেলাম" (collection M12.02 on 1100; loan recovery M13.05 on 1120), "টাকা দিলাম" (supplier payment M11.02 on 2010; wage payment M07.02 on 2020; loan repayment M13.05 on 2100 and 2110), "আগের বাকি যোগ" (M10.01). A button is hidden when its module is off or the user lacks its key.
5. "স্টেটমেন্ট শেয়ার": choose the period and PDF or text; the phone builds the PDF offline with the document renderer of M12.04 (template `party_statement`) and opens the share sheet (WhatsApp, SMS app, Bluetooth). HisabDali sends nothing itself in R1 [PROPOSED].
6. Web (PG-W12): the same ledger with A4 print and Excel export.

FR-M10.02-01. The ledger shall list the ledger lines that carry the party's `party_id` on party accounts (`requires_party = true`), ordered by `entry_date`, then `posted_at`, then `line_no`. Lines on income and expense accounts that carry the party (for example 4010 on a sale, Part 2b) are not ledger lines of the party; they are shown only as the description of the voucher.

FR-M10.02-02. The opening balance at `from` shall be Σ (debit − credit) of the listed lines dated before `from`; each line adds its debit and subtracts its credit; the closing balance on today with all accounts and no filter shall equal Σ `party_balances.balance` over the same accounts. The phone shows "শেষ sync: {time}".

FR-M10.02-03. A debit shall be shown under "দিলাম" and a credit under "পেলাম"; a running balance above zero as "পাবো" and below zero as "দেবো" (BR-M10.02-01).

FR-M10.02-04. Each line's description shall come from its voucher: type label, number, the first item and quantity or the account heading, and for a voucher that was partly paid at once, its total and the part paid (BR-M10.02-02). Voucher notes are not shown to the party in a shared statement.

FR-M10.02-05. Access by account: lines on 2020 and 1110 shall be shown to holders of `agri.labor.wage.view` or `core.party.ledger.view`; lines on 1120, 2100 and 2110 only to holders of `core.ledger.loan.view` (M13.05; others see MSG-M10.02-10); lines on the other party accounts to holders of `core.party.ledger.view`.

FR-M10.02-06. Offline, the ledger shall read the ledger entries pulled by sync (400 days, FR-M25.05-07) and the synced `party_balance` rows. Vouchers saved on the phone and not yet sent shall be listed below the lines as "পাঠানো হয়নি" with MSG-M10.02-05 and shall not change the balance, as in Part 2b M13.01 (only the server posts).

FR-M10.02-07. A period starting before the phone's history window shall be read online; offline the app shows MSG-M25.05-04.

FR-M10.02-08. A reversal shall appear as its own line on its own date with "বাতিল: {number}" and the swapped amounts; with `hide_reversed` the original and its reversal are both hidden and the running balance is unchanged.

FR-M10.02-09. A line posted late (`posted_late`) shall appear on its entry date with MSG-M10.02-06 naming the voucher's own date.

FR-M10.02-10. For a party that other parties were merged into, the ledger shall include their lines dated before the merge, marked MSG-M10.02-07, and shall leave out the lines of the merge entries (FR-M10.01-12).

FR-M10.02-11. Statement share (`core.party.ledger.export`): the PDF shall carry the business name and location, the party name and the last 4 digits of the number, the period, opening balance, lines, closing balance in words of BR-M10.02-01, the time it was made and "হিসাবডালি দিয়ে তৈরি"; the text message shall use MSG-M10.02-08 or MSG-M10.02-09 by the sign of the closing balance. Accounts the user may not see are left out of both. On the web the file is returned behind a download link valid for `report.export_url_minutes` minutes (default 15); `POST …/parties/{id}/statements` is the export call of FR-M23.06-09 (Part 5a) for RPT-05 and keeps its path and its audit event `core.party.ledger.exported`.

FR-M10.02-12. The API shall page lines with `limit` (the app asks for 50; at most 100, Part 1 §3.0.4) and `cursor`, and shall return the opening balance of the requested period on every page.

**4. Business rules**

BR-M10.02-01. Words and signs [PROPOSED]:

| Ledger side on a party account | Column | Example | Effect on the running balance |
|---|---|---|---|
| Debit | দিলাম (we gave goods, work done for them, money or credit) | Sale on credit (Dr 1100), supplier payment (Dr 2010), wage payment (Dr 2020), loan given (Dr 1120) | Up: towards "পাবো" |
| Credit | পেলাম (we received money, goods, work or a loan) | Collection (Cr 1100), purchase on credit (Cr 2010), wage bill (Cr 2020), loan received (Cr 2100) | Down: towards "দেবো" |

Closing above ৳0.00 is "পাবো ৳…", below is "দেবো ৳…", exactly ৳0.00 is "হিসাব শূন্য".

BR-M10.02-02. Example (sample, Part 2b M13.11 and M12.01): করিম মিয়া, period 01/12/2026–09/12/2026. Opening ৳0.00 (no earlier entry carries his party). Line 09/12/2026, SL-26-K7Q2-0042, "বিক্রি: আমন ধান ৫ মণ · দাম ৳৬,০০০.০০, নগদ পেলাম ৳৪,০০০.০০", দিলাম ৳2,000.00 (the Dr 1100 line), balance পাবো ৳2,000.00. The cash part was posted to 1010, not to 1100, so it is part of the description and not a line. Closing "পাবো ৳২,০০০.০০" equals his `party_balances` row on 1100 (debit ৳2,000.00, credit ৳0.00).

BR-M10.02-03. Example after a merge (sample, BR-M10.01-06): নাসির, period 01/12/2026–13/12/2026. Lines: 10/12/2026 OB-26-K7Q2-0006 "আগের বাকি", দিলাম ৳3,000.00, পাবো ৳3,000.00; 11/12/2026 OB-26-M3XR-0001 "আগের বাকি · আগে "নাসির পাইকার"-এর নামে", দিলাম ৳500.00, পাবো ৳3,500.00. The merge entry of 13/12/2026 is not listed. Closing পাবো ৳3,500.00 = নাসির's `party_balances` row on 1100.

BR-M10.02-04. Several accounts. A party with lines on more than one account gets one running balance over all accounts the user may see, and the header shows each account. Example (sample, M07.02): জলিল, 15/12/2026–18/12/2026, opening ৳0.00 on 2020 (his November wage was paid in November); wage bills on 15/12 পেলাম ৳1,200.00 (দেবো ৳1,200.00), 16/12 পেলাম ৳600.00 (দেবো ৳1,800.00), 17/12 পেলাম ৳300.00 (দেবো ৳2,100.00); payment WP-26-K7Q2-0004 on 18/12 দিলাম ৳1,500.00 (দেবো ৳600.00). Closing "দেবো ৳৬০০.০০", equal to BR-M07.01-05.

BR-M10.02-05. The net is information only. When a party both owes and is owed (for example a customer who is also the landlord), the header shows both and the net with MSG-M10.02-11. Offsetting one against the other needs a document with a set-off line (M13.12): a supplier payment may set off what the same party owes on 1100 (M11.02), a sale a দাদন on 2110 (M13.05), and a wage payment a worker's advance on 1110 (M07.03). Other pairs have no document in R1 (OI-105).

BR-M10.02-06. Late posting example (what-if, not part of the storyline balances): an offline sale dated 28/11/2026 reaches the server on 09/12/2026 with lock date 30/11/2026; its Dr 1100 line is dated 01/12/2026 (BR-M13.11-04) and the ledger shows it on 01/12/2026 with "২৮/১১/২০২৬ তারিখের এন্ট্রি, দেরিতে এসেছে".

**5. Ledger and stock effect**

None. The ledger is read only. Actions open the forms of other features, which post their own balanced entries (each shown with its totals in its own feature). The figures in BR-M10.02-02 to -04 come from balanced entries: SL-26-K7Q2-0042 (debit and credit totals ৳9,048.00 each, M12.01), OB-26-K7Q2-0006 and OB-26-M3XR-0001 (M10.01, section 5), the wage bills and WP-26-K7Q2-0004 (M07.02).

**6. Status flow**

None: the ledger and its statements have no status. A shared PDF is not stored on the server; the audit event records that it was made.

**7. Permissions** (§2.3 row "Parties and dues (M10)": V for all four roles, X for Owner, Manager and Viewer)

| Key | Label (BN / EN) | Owner | Manager | Data entry | Viewer |
|---|---|---|---|---|---|
| `core.party.ledger.view` | বাকি খাতা দেখা / View party ledgers and balances | ✓ | ✓ | ✓ | ✓ |
| `core.party.ledger.export` | হিসাব শেয়ার, প্রিন্ট ও export / Share, print and export statements | ✓ | ✓ | — | ✓ |

Lines on worker accounts also open with `agri.labor.wage.view`, and lines on loan accounts need `core.ledger.loan.view` (M13.05, FR-M10.02-05). The action buttons check the keys of the features they open.

**8. Messages**

| ID | Key | Bangla | English |
|---|---|---|---|
| MSG-M10.02-01 | `core.party.ledger.empty` | এই সময়ে {name}-এর সাথে কোনো লেনদেন নেই | No entries with {name} in this period |
| MSG-M10.02-02 | `core.party.ledger.balance_receivable` | পাবো {amount} | Receivable {amount} |
| MSG-M10.02-03 | `core.party.ledger.balance_payable` | দেবো {amount} | Payable {amount} |
| MSG-M10.02-04 | `core.party.ledger.balance_zero` | হিসাব শূন্য | Nothing owed either way |
| MSG-M10.02-05 | `core.party.ledger.unsent_note` | এই ফোনে {count}টি এন্ট্রি এখনো পাঠানো হয়নি; সেগুলো বাকির হিসাবে ধরা হয়নি | {count} entries on this phone are not sent yet; they are not in the balance |
| MSG-M10.02-06 | `core.party.ledger.late_posted` | {date} তারিখের এন্ট্রি, দেরিতে এসেছে | Entry dated {date}, arrived late |
| MSG-M10.02-07 | `core.party.ledger.from_merged` | আগে "{source}"-এর নামে | Earlier under "{source}" |
| MSG-M10.02-08 | `core.party.ledger.share_text_owed_to_us` | {business}: {date} পর্যন্ত আপনার কাছে পাওনা {amount}। হিসাব সাথে দেওয়া হলো। | {business}: as of {date} you owe {amount}. The statement is attached. |
| MSG-M10.02-09 | `core.party.ledger.share_text_owed_by_us` | {business}: {date} পর্যন্ত আপনাকে দেওয়া বাকি {amount}। হিসাব সাথে দেওয়া হলো। | {business}: as of {date} we owe you {amount}. The statement is attached. |
| MSG-M10.02-10 | `core.party.ledger.loans_hidden` | ঋণ ও দাদনের হিসাব এখানে দেখানো হয়নি | Loan and দাদন balances are not shown here |
| MSG-M10.02-11 | `core.party.ledger.net_note` | মোট হিসাব শুধু দেখার জন্য; পাওনা আর দেনা কাটাকাটি করতে আলাদা এন্ট্রি লাগবে | The net figure is for information; offsetting what is owed both ways needs its own entry |

**9. Edge cases**

| Category | Case | Expected behaviour |
|---|---|---|
| Empty data | A party with no entries | Header "হিসাব শূন্য" (MSG-M10.02-04), MSG-M10.02-01, actions still shown |
| Empty data | A period with no lines but an opening balance | Opening and closing both shown, MSG-M10.02-01 between them |
| Duplicates | The same sale pushed twice by a phone | One voucher (M25.03); the ledger shows one line |
| Deleting a referenced record | The party was erased | Ledger still opens; name "মুছে ফেলা পক্ষ #…"; share and actions hidden (MSG-M10.01-12) |
| Cancellation | The user closes the share sheet | Nothing sent; no audit event |
| Cancellation | A sale is reversed | Original and reversal both listed; running balance back to where it was (FR-M10.02-08) |
| Concurrency | A collection is posted on the web while the phone shows the ledger | The phone shows the new line after its next pull; the balance always equals `party_balances` of that pull |
| 7 days offline | The phone was offline 7 days with 3 unsent sales to করিম | The 3 sales appear under "পাঠানো হয়নি" with MSG-M10.02-05; the balance shows the last synced figure |
| Module disabled | `core.sales` is off | "টাকা পেলাম" for collections is hidden; past sale lines stay in the ledger |
| Permission removed | A Viewer without `core.ledger.loan.view` opens a lender's ledger | Loan lines left out and MSG-M10.02-10 shown |
| Closed period | A period that lies entirely before the lock date | Shown as usual; no action can post into it |
| Mixed digits | `from` typed as "০১/১২/২০২৬" | Read as 01/12/2026 (BR-TXT-03) |
| Very large values | A trader with 4,000 lines in a year | Paged 50 lines at a time (FR-M10.02-12); a PDF of more than `party.statement_pdf_max_lines` lines is refused on the phone with the advice to use the web export |
| Very large values | Balance ৳99,99,99,999.99 | Shown in full with Bangla grouping; no rounding |

**10. API**

```
GET  /businesses/{b}/parties/{id}/ledger?filter[date_from]=2026-12-01&filter[date_to]=2026-12-09&limit=50       core.party.ledger.view (accounts filtered by FR-M10.02-05)
← 200 { "party": { "id": "…p12", "name": "করিম মিয়া", "roles": ["landlord", "customer"] },
        "balances": [ { "account_code": "1100", "balance": "2000.00" } ], "net": "2000.00", "net_side": "receivable",
        "opening": "0.00",
        "items": [ { "entry_date": "2026-12-09", "voucher_id": "…v42", "number": "SL-26-K7Q2-0042", "voucher_type": "sale",
                     "description": "বিক্রি: আমন ধান ৫ মণ", "voucher_total": "6000.00", "voucher_paid": "4000.00",
                     "account_code": "1100", "debit": "2000.00", "credit": "0.00", "running": "2000.00",
                     "posted_late": false, "is_reversal": false, "from_party": null } ],
        "closing": "2000.00", "next_cursor": null }
POST /businesses/{b}/parties/{id}/statements                                             core.party.ledger.export (web; online)
→ { "from": "2026-12-01", "to": "2026-12-13", "format": "pdf", "language": "bn" }
← 200 { "url": "https://…/statement.pdf", "expires_at": "2026-12-13T10:30:00+06:00" }
GET  /businesses/{b}/parties/{id}/statement?account=2020&…       (Part 3b M07.01; kept as a short form of /ledger limited to 2020 and 1110)
Errors: FORBIDDEN, NOT_FOUND, VALIDATION_FAILED (from after to; to after today)
```

The phone builds the same data from pulled `ledger_entry` rows and `party_balance` rows; no new sync entity.

**11. Audit events:** `core.party.ledger.shared` (party, period, format; never the content), `core.party.ledger.exported` (web print or Excel).

**12. AI:** Hook only. An AI question such as "করিমের কাছে কত পাবো?" is M36.04, in R2, and may be answered from the same endpoint; nothing is specified here.

**13. Acceptance criteria**

AC-M10.02-01. Given SL-26-K7Q2-0042 posted with Dr 1100 ৳2,000.00 for করিম মিয়া, when PG-A38 opens for him, then one line on 09/12/2026 shows দিলাম ৳2,000.00 with "দাম ৳৬,০০০.০০, নগদ পেলাম ৳৪,০০০.০০" and the closing is "পাবো ৳২,০০০.০০", equal to his `party_balances` row on 1100.

AC-M10.02-02. Given the merge of BR-M10.01-06, when নাসির's ledger for 01/12/2026–13/12/2026 is read, then it lists OB-26-K7Q2-0006 and OB-26-M3XR-0001 (marked MSG-M10.02-07), no merge lines, and closes at ৳3,500.00.

AC-M10.02-03 (negative). Given a Data entry member, when the statement share is requested, then the button is hidden and the API returns `FORBIDDEN`.

AC-M10.02-04 (offline). Given the phone has pulled up to 09/12/2026 and holds 2 unsent sales to করিম মিয়া (what-if), when PG-A38 opens offline, then the balance is ৳2,000.00, the 2 sales are listed under "পাঠানো হয়নি" with MSG-M10.02-05, and a PDF can be shared.

AC-M10.02-05 (negative). Given a Viewer without `core.ledger.loan.view`, when the ledger of a lender with a balance on 2110 is opened, then no 2110 line or balance is returned and MSG-M10.02-10 is shown.

AC-M10.02-06. Given SL-26-K7Q2-0042 is reversed on 10/12/2026 (what-if, not part of the storyline balances), when করিম's ledger is read with `hide_reversed` = false, then two lines appear (09/12 দিলাম ৳2,000.00 and 09/12 "বাতিল: SL-26-K7Q2-0042" পেলাম ৳2,000.00, the reversal dated on the original date by BR-POST-04) and the closing is "হিসাব শূন্য"; with `hide_reversed` = true neither line appears.

---

### M10.03 · Link to a platform account

**M10.03 · Link a party to a platform account · MS3 · Core · M10 (`core.party`) · depends on M10.01, M10.02, M01.03, M01.05, M01.06, M02.04, M22.02, M26.04 · tables `party_links` (new), `parties` (`linked_user_id`), `users` (read: `mobile_hash`, `name`) · entity types —**

**1. Description and user story**

Many people a farmer deals with (a trader, a neighbour, a landlord) may also use HisabDali. Linking ties the business's party record to that person's own account, only when the person agrees in the app and the business then confirms that the account is the right person. In R1 a link gives two things [PROPOSED, OI-103]: a "যাচাই করা" (verified) badge on the party, and, if the business allows it, a read-only view for the linked person of their own balance and statement with that business, on the profile page (PG-A59). Later releases use the link for orders and payments (marketplace); nothing of that is specified here.

The business never learns whether a number has an account until the person agrees: a request is shown as waiting whether or not an account exists, a refusal looks the same as no answer, and both end as "সাড়া পাওয়া যায়নি" when the request expires.

As a farmer, I want my customer করিম মিয়া to see in his own app what he owes me, so that we do not argue about the figure. Example (sample): on 10/12/2026 রহিম sends a link request to করিম মিয়া's number; করিম agrees the same day; রহিম confirms; করিম sees "রহিম · আপনার দেনা ৳২,০০০.০০" on his profile page.

As a person who uses HisabDali, I want to decide who may link me, and to end a link at any time.

**2. Input fields**

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `allow_statement` | হিসাব দেখতে দিন / Let them see their account | bool | N | JSON `true` or `false` only [PROPOSED] | true [PROPOSED, OI-103] | — | `party_links.allow_statement` | N |
| (party number) | — | — | Y | The party has a mobile number with a lookup hash (MSG-M10.03-02) | — | — | `party_links.mobile_hash` (copied) | N |
| `decision` (user side) | রাজি / রাজি নই / Agree, refuse | action | Y | Only on a request for the user's own verified number | — | — | `party_links.status` | N |
| `confirm` (business side) | হ্যাঁ, ইনিই / Yes, this is the person | action | Y | Only on a request in status `accepted` | — | — | `party_links.status` | N |

All link actions are online only.

**3. Workflow and functional requirements**

Business side (PG-A37 section "অ্যাপে যুক্ত"; key `core.party.party.link`):

1. "অ্যাপে যুক্ত করুন" on a party with a number → the switch "হিসাব দেখতে দিন" → "অনুরোধ পাঠান" → MSG-M10.03-01. The section shows "অপেক্ষায় · {date} পর্যন্ত".
2. When the person agrees, the requester gets NTF-23 and the section shows MSG-M10.03-05 with the account's name; "হ্যাঁ, ইনিই" links (MSG-M10.03-06), "না" cancels.
3. Linked: badge "যাচাই করা" on PG-A36, PG-A37, PG-A38; the switch "হিসাব দেখতে দিন" can be changed at any time; "যোগ বাদ দিন" ends the link (MSG-M10.03-08).
4. No answer by `expires_at`: the section shows MSG-M10.03-07 and "আবার পাঠান".

User side (PG-A59 profile, section "যেসব ব্যবসা আমাকে যুক্ত করতে চায়"):

1. The in-app item of NTF-23 and the section show MSG-M10.03-03 with the business name, its district and the name the business uses for the person, and MSG-M10.03-04; the push of NTF-23 names neither the business nor the district.
2. "রাজি" → status `accepted` (waiting for the business); "রাজি নই" → status `refused` (the business is not told, FR-M10.03-04).
3. Section "যুক্ত ব্যবসা": each link with "হিসাব দেখুন" (when allowed; online; the M10.02 lines of this party, read only) and "যোগ বাদ দিন".

FR-M10.03-01. A link request shall need `core.party.party.link`, a party with a number whose lookup hash is set, no other pending, accepted or linked request for the party, and fewer than `party.link_requests_per_day` requests from the business that day (MSG-M10.03-10).

FR-M10.03-02. The server shall store the request with the party's `mobile_hash` and `expires_at` = request time + `party.link_request_days`, and shall return the same answer whether or not a user with that hash exists.

FR-M10.03-03. A user shall see pending, unexpired requests whose `mobile_hash` equals the hash of the user's verified number (`users.mobile_hash`, `mobile_verified_at` set), including requests made before the user registered.

FR-M10.03-04. "রাজি" shall set status `accepted`, `user_id` and `decided_at` and raise NTF-23 to the requester; "রাজি নই" shall set `refused` and `decided_at` and shall raise nothing; the business sees a refused request as pending until `expires_at`, and after it as "সাড়া পাওয়া যায়নি" (MSG-M10.03-07), like an expired one.

FR-M10.03-05. "হ্যাঁ, ইনিই" shall set status `linked` and `parties.linked_user_id` in one transaction; it shall be refused with MSG-M10.03-11 when the user is already linked to another active party of the same business (UNIQUE (`business_id`, `user_id`) WHERE `status` = 'linked').

FR-M10.03-06. A daily job (01:00 Asia/Dhaka) shall set `expired` on pending and accepted requests past `expires_at`.

FR-M10.03-07. A link shall end (status `ended`, `ended_at`, `end_reason`, `parties.linked_user_id` NULL) when: the business ends it; the user ends it; the business changes the party's number (after MSG-M10.03-09); the party is merged into a party that is already linked or is erased (M10.01); the user's account is deleted (Part 2a M01.05).

FR-M10.03-08. The linked user's view (`GET /me/party-links/{id}/statement`) shall run in the context of the link's business and shall return only the party's lines on party accounts that the M10.02 rules would show to a holder of `core.party.ledger.view` (no loan accounts unless shown to that holder, no worker accounts), without voucher notes, only while the link is `linked`, `allow_statement` is true and the business is active (MSG-M10.03-12 otherwise). It is read only and online only [PROPOSED].

FR-M10.03-09. The user's number change (M01.06) shall not end a link (it is tied to the user ID); the party's number in the business is not changed by it.

FR-M10.03-10. A link gives the business no access to the user's profile, other businesses or other data; the business sees only the account's name at confirmation and the badge afterwards.

**4. Business rules**

BR-M10.03-01. Link states [PROPOSED]:

| State | Meaning | Business sees | User sees |
|---|---|---|---|
| `pending` | Sent, waiting for the user | "অপেক্ষায়" | The request (if an account exists) |
| `accepted` | The user agreed; the business must confirm | The account's name and "হ্যাঁ, ইনিই" | "ব্যবসার উত্তরের অপেক্ষায়" |
| `refused` | The user refused | "অপেক্ষায়" until `expires_at`, then "সাড়া পাওয়া যায়নি" | Nothing more |
| `expired` | No answer, or no confirmation, in time | "সাড়া পাওয়া যায়নি" | Nothing |
| `cancelled` | The business withdrew, or answered "না" | Nothing | Nothing |
| `linked` | Both agreed | Badge "যাচাই করা" | The business under "যুক্ত ব্যবসা" |
| `ended` | Link ended (FR-M10.03-07) | No badge | Nothing |

BR-M10.03-02. Example (sample): on 10/12/2026 at 10:00 রহিম sends a request for করিম মিয়া (…p12) with "হিসাব দেখতে দিন" on; `expires_at` = 09/01/2027 10:00 (30 days). করিম মিয়া already uses HisabDali; at 18:00 he agrees. রহিম gets NTF-23, sees "করিম মিয়া রাজি হয়েছেন। ইনি কি আপনার "করিম মিয়া"?", and confirms. করিম's PG-A59 shows "রহিম · আপনার দেনা ৳২,০০০.০০" and the line of SL-26-K7Q2-0042 (BR-M10.02-02): the business's "পাবো" is shown to the linked person as "আপনার দেনা" and its "দেবো" as "আপনার পাওনা".

BR-M10.03-03. Two-step agreement protects against a recycled number (M01.06): a person who now owns a number that once belonged to someone else sees only the name the business uses, and the business sees the account's name before it confirms. A name that does not match is answered "না".

BR-M10.03-04. A party already linked keeps its link when it is the target of a merge; a source's link moves to the target only if the target has none (BR-M10.01-08); if both are linked to different accounts, the merge is refused (MSG-M10.01-08).

**5. Ledger and stock effect**

None. Linking posts nothing; the linked user's view reads the entries of M10.02.

**6. Status flow** (`party_links.status`)

| From | To | Who | Condition | Side effects |
|---|---|---|---|---|
| (new) | `pending` | `core.party.party.link` | FR-M10.03-01 | `expires_at` set; NTF-23 to the user if an account exists |
| `pending` | `accepted` | The user | Own verified number; not expired | NTF-23 to the requester |
| `pending` | `refused` | The user | — | None (FR-M10.03-04) |
| `pending`, `accepted` | `cancelled` | `core.party.party.link` | — | — |
| `pending`, `accepted` | `expired` | System job | `expires_at` passed | — |
| `accepted` | `linked` | `core.party.party.link` | FR-M10.03-05 | `parties.linked_user_id` set |
| `linked` | `ended` | Business, user or system | FR-M10.03-07 | `linked_user_id` NULL |

**7. Permissions**

| Key | Label (BN / EN) | Owner | Manager | Data entry | Viewer |
|---|---|---|---|---|---|
| `core.party.party.link` | পক্ষকে অ্যাপে যুক্ত করা ও বাদ দেওয়া / Link parties to app accounts | ✓ | ✓ | — | — |

The user side needs no business permission: it acts only on requests for the user's own verified number.

**8. Messages**

| ID | Key | Bangla | English |
|---|---|---|---|
| MSG-M10.03-01 | `core.party.link.request_sent` | অনুরোধ পাঠানো হয়েছে। {name} অ্যাপে রাজি হলে জানানো হবে। | Request sent. You will be told when {name} agrees in the app. |
| MSG-M10.03-02 | `core.party.link.needs_mobile` | অ্যাপে যুক্ত করতে আগে {name}-এর মোবাইল নম্বর দিন | Add {name}'s mobile number before linking |
| MSG-M10.03-03 | `core.party.link.request_received` | "{business}" ({district}) আপনাকে তাদের খাতায় "{party_name}" নামে যুক্ত করতে চায় | "{business}" ({district}) wants to link you to their record "{party_name}" |
| MSG-M10.03-04 | `core.party.link.accept_notice` | রাজি হলে "{business}" আপনার অ্যাপের নাম দেখবে। তারা অনুমতি দিলে আপনি তাদের সাথে আপনার লেনদেনের হিসাব দেখতে পারবেন, আর আপনি কখন হিসাব দেখলেন তা "{business}" জানতে পারবে। যেকোনো সময় বাদ দিতে পারবেন। | If you agree, "{business}" will see your app name. If they allow it, you can see your account of dealings with them, and "{business}" can see when you viewed it. You can end this at any time. |
| MSG-M10.03-05 | `core.party.link.confirm_user` | {user_name} রাজি হয়েছেন। ইনি কি আপনার "{party_name}"? | {user_name} has agreed. Is this your "{party_name}"? |
| MSG-M10.03-06 | `core.party.link.linked` | "{party_name}" এখন অ্যাপে যুক্ত | "{party_name}" is now linked in the app |
| MSG-M10.03-07 | `core.party.link.no_answer` | {party_name}-এর কাছ থেকে সাড়া পাওয়া যায়নি। চাইলে আবার পাঠাতে পারেন। | No answer from {party_name}. You can send the request again. |
| MSG-M10.03-08 | `core.party.link.ended` | "{party_name}"-এর সাথে অ্যাপের যোগ বাদ দেওয়া হলো | The app link with "{party_name}" has ended |
| MSG-M10.03-09 | `core.party.link.number_change_warning` | নম্বর বদলালে অ্যাপের যোগ বাদ যাবে। বদলাবেন? | Changing the number will end the app link. Change it? |
| MSG-M10.03-10 | `core.party.link.daily_limit` | আজ আর অনুরোধ পাঠানো যাবে না; কাল আবার চেষ্টা করুন | No more link requests can be sent today; try again tomorrow |
| MSG-M10.03-11 | `core.party.link.user_already_linked` | এই অ্যাকাউন্ট আপনার ব্যবসায় আগেই "{other}" নামে যুক্ত। দুজন একই মানুষ হলে এক করে নিন। | This account is already linked in your business as "{other}". If they are the same person, join them. |
| MSG-M10.03-12 | `core.party.link.statement_off` | "{business}" এখন হিসাব দেখানো বন্ধ রেখেছে | "{business}" has turned off the account view for now |

MSG-M10.03-04 is the accept notice of SEC-167 (Part 6b) [PROPOSED; the lawyer confirms the text with OI-103].

Online-only screens: every link action and the user's view (`core.common.internet_required`).

**9. Edge cases**

| Category | Case | Expected behaviour |
|---|---|---|
| Empty data | Party without a number | "অ্যাপে যুক্ত করুন" disabled with MSG-M10.03-02 |
| Empty data | A party saved with `mobile_hash` NULL (shared phone, FR-M07.01-04) | Same as no number: link not offered |
| Duplicates | A second request for the same party while one is pending | `VALIDATION_FAILED` (rule `link_pending`); the pending one is shown |
| Duplicates | Two parties of the business would link to the same account | The second confirmation is refused with MSG-M10.03-11 (FR-M10.03-05) |
| Deleting a referenced record | The user deletes the account (M01.05) | Link `ended` with `account_deleted`; `linked_user_id` NULL (Part 2a); party and ledger stay |
| Deleting a referenced record | The party is erased | Link `ended` with `party_erased` (FR-M10.01-13) |
| Cancellation | The business cancels after the user agreed | Status `cancelled`; the user's section no longer shows it |
| Concurrency | The user agrees at the moment the request expires | The job and the answer lock the row; whichever commits first wins; a late answer gets `INVALID_TRANSITION` |
| 7 days offline | The owner's phone is offline | The link section shows `core.common.internet_required`; the badge from the last pull stays |
| Module disabled | — | `core.party` cannot be switched off; if the business is suspended the user's view shows MSG-M10.03-12 |
| Permission removed | The manager loses `core.party.party.link` | Buttons hidden; existing links stay |
| Closed period | The user's view of a period before the lock date | Shown read only like every other period |
| Mixed digits | — | No numeric input in this feature |
| Very large values | A business sends 25 requests in one day | Requests 21 to 25 refused with MSG-M10.03-10 (`party.link_requests_per_day` = 20) |
| Very large values | One user linked by 300 businesses | The user's list pages 50 at a time |

**10. API**

```
POST   /businesses/{b}/parties/{id}/link                    core.party.party.link
→ { "allow_statement": true }
← 202 { "link_id": "0193f2…k01", "status": "pending", "expires_at": "2027-01-09T10:00:00+06:00" }
POST   /businesses/{b}/parties/{id}/link/confirm             core.party.party.link
→ { "link_id": "…k01", "confirm": true }
← 200 { "status": "linked", "linked_user_name": "করিম মিয়া" }
PATCH  /businesses/{b}/parties/{id}/link                     core.party.party.link   → { "allow_statement": false }
DELETE /businesses/{b}/parties/{id}/link                     core.party.party.link   (cancel a request or end the link)
GET    /me/party-links?filter[status]=pending&limit=25              (own account)
← 200 { "items": [ { "id": "…k01", "business_name": "রহিম খামার", "district": "…", "party_name": "করিম মিয়া",
          "status": "pending", "expires_at": "2027-01-09T10:00:00+06:00" } ], "next_cursor": null }
POST   /me/party-links/{id}/accept    POST /me/party-links/{id}/refuse    POST /me/party-links/{id}/end
GET    /me/party-links/{id}/statement?filter[date_from]=2026-12-01&filter[date_to]=2026-12-10&limit=50
← 200 { "business_name": "রহিম খামার", "net": "2000.00", "net_side": "you_owe", "opening": "0.00",
        "items": [ { "entry_date": "2026-12-09", "number": "SL-26-K7Q2-0042", "description": "বিক্রি: আমন ধান ৫ মণ",
                     "debit": "2000.00", "credit": "0.00", "running": "2000.00" } ], "next_cursor": null }
Errors: VALIDATION_FAILED (no number, link_pending, user_already_linked), RATE_LIMITED (daily limit), FORBIDDEN,
        INVALID_TRANSITION (expired, already answered), NOT_FOUND, BUSINESS_SUSPENDED (business side)
```

No sync entity: the `party` row carries the read-only `link_status` (none, pending, linked) for the business; the user side is online.

**11. Audit events:** `core.party.link.requested`, `.accepted` (actor: the user), `.refused` (business audit not shown to the business), `.confirmed`, `.cancelled`, `.expired` (system), `.ended` (with reason), `.statement_viewed` (link ID and period, written in the business's audit log).

**12. AI:** No.

**13. Acceptance criteria**

AC-M10.03-01. Given করিম মিয়া has a number and an account, when রহিম sends a request on 10/12/2026 and করিম agrees and রহিম confirms, then `party_links.status` = `linked`, `parties.linked_user_id` = করিম's user ID and PG-A36 shows "যাচাই করা".

AC-M10.03-02 (negative). Given a number with no account, when the business sends a request, then the response is the same `202 pending` as for a number with an account, and after 30 days the business sees MSG-M10.03-07.

AC-M10.03-03 (negative). Given the user refused, when the business looks before `expires_at`, then the request still shows "অপেক্ষায়" and no notification was sent to the business.

AC-M10.03-04. Given the link of AC-M10.03-01 with `allow_statement` = true, when করিম opens "হিসাব দেখুন" on 10/12/2026, then he sees "আপনার দেনা ৳২,০০০.০০" and one line SL-26-K7Q2-0042; after রহিম turns the switch off, the same call returns MSG-M10.03-12.

AC-M10.03-05 (concurrency). Given a request whose `expires_at` is now, when the user's "রাজি" and the expiry job run together, then exactly one of `accepted` and `expired` is stored and the other gets `INVALID_TRANSITION` or skips.

AC-M10.03-06 (negative). Given a business has sent 20 requests today, when it sends one more, then `RATE_LIMITED` with MSG-M10.03-10 is returned.

---

### M10.04 · Party roles, several per person

**M10.04 · Party roles: customer, supplier, worker, landlord, lender, borrower; several per person · MS3 · Core · M10 (`core.party`) · depends on M07.01, M10.01, M10.02, M05.03, M33.01, M41.01, M41.03, M13.05, M31.03 · tables `party_roles` (additions), `parties`, `party_balances` (read), `assets`, `operations`, `schedules` (read) · entity types `party/*`**

**1. Description and user story**

A person often plays several parts for the same farm: the landlord of one plot also buys paddy, a worker also lends a little money, a trader both sells seed and buys crop. Each party therefore has a list of roles (`party_roles`), and every screen that needs a party asks for one with a role: the sale form a customer, the purchase form a supplier, the attendance sheet a worker, the lease a landlord, the loan form a lender or borrower. A role decides which pickers show the party, which role fields apply and which balances must be ৳0.00 before the role is closed. It never decides how money posts: posting follows the voucher type (M13.12).

As a farmer, I want করিম মিয়া to be one person who is both my landlord and my customer, so that I see everything with him in one খাতা. Example (sample): করিম মিয়া became "জমির মালিক" when the lease of PL-002 was entered (M05.03) and "ক্রেতা" when he bought paddy on 09/12/2026 (SL-26-K7Q2-0042); PG-A38 shows both chips and "পাবো ৳২,০০০.০০".

As an owner, I want to stop listing someone as a supplier when I no longer buy from him, without losing his history.

**2. Input fields**

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `role_key` | ভূমিকা / Role | select | Y | One of the roles of BR-M10.04-01 offered now (module on; `driver`, `guarantor` hidden until R3) | The role the calling screen needs | (party, role) | `party_roles.role_key` | Y |
| `default_rate` | দৈনিক মজুরি / Daily wage | money | N | Role `worker` only (Part 3b changed column 17) | — | — | `party_roles.default_rate` | Y |
| `archived_at` | ভূমিকা বন্ধ / Role closed | action | — | BR-M10.04-03 | NULL | — | `party_roles.archived_at` (now for every role) | Y |
| `meta.trade_name`, `meta.market_name` | প্রতিষ্ঠানের নাম, হাট বা বাজার | text | N | Part 1 §5.6 field definitions (`party/*`) | — | — | `parties.meta` | Y |

**3. Workflow and functional requirements**

1. PG-A37 section ভূমিকা: chips of the offered roles; tapping adds or closes a role; role fields appear under their chip (daily wage under শ্রমিক; trade name and market under ক্রেতা and বিক্রেতা).
2. Party pickers (sale, purchase, attendance, lease, loan, machine hire): parties with the needed role first, then "অন্যরা" with the other active parties of the business. Picking one from "অন্যরা" shows MSG-M10.04-05 and adds the role when the document is saved, in the same transaction.
3. Closing a role: chip ⋮ → "এই ভূমিকা বন্ধ" → checks of BR-M10.04-03 → MSG-M10.04-01. "আবার চালু" restores it (MSG-M10.04-02). For the worker role the screens and messages of M07.01 stay ("ছেড়ে দিয়েছে", MSG-M07.01-05, -06, -09).
4. PG-A36 filters by role (M10.01).

FR-M10.04-01. A party shall hold any number of the R1 roles, one `party_roles` row per role, and at least one role that is not closed (MSG-M10.04-07); the role catalogue shall be BR-M10.04-01.

FR-M10.04-02. A role shall be offered for new use only while the module of BR-M10.04-01 is enabled; a role whose module is off stays on the party, is shown grey with MSG-M10.04-06, and its pickers are hidden (FR-M31.04-07).

FR-M10.04-03. A document whose party lacks the role its picker needs shall add that role in the same transaction; the document's create key is enough (BR-M07.01-04 extended to every document of MS3). The role is never removed by a reversal.

FR-M10.04-04. Closing a role shall set `party_roles.archived_at` and shall be refused while the party's balance on any account of that role (BR-M10.04-01) is not ৳0.00 (MSG-M10.04-03), or while the use of BR-M10.04-03 is open (MSG-M10.04-04). Restoring shall clear `archived_at` at any time.

FR-M10.04-05. A closed role shall hide the party from that role's pickers and filters; entries already made stay in the ledger and in reports; an offline document that arrives later for a closed role is accepted and reopens the role (`archived_at` NULL) with an audit event.

FR-M10.04-06. A change to a party's roles shall raise `parties.version` and travel with the sync entity `party` (Part 3b changed column 17).

FR-M10.04-07. Posting shall never depend on a role: the account of a line comes from the voucher type and its rule (M13.12); the role only guides pickers, the opening rows of M10.01 (BR-M10.01-03) and the checks of FR-M10.04-04.

**4. Business rules**

BR-M10.04-01. Role catalogue in R1 [PROPOSED; closes OI-22 with all three proposed roles]:

| role_key | BN / EN | Offered while | Accounts checked before closing | Pickers |
|---|---|---|---|---|
| `customer` | ক্রেতা / Customer | Always | 1100 | Sale, collection, sales return (M12); machine hired out (M07.04) |
| `supplier` | বিক্রেতা / Supplier | Always | 2010 | Purchase, supplier payment, purchase return (M11); expense on credit (M13.03); machine hired in (M07.04) |
| `worker` | শ্রমিক / Worker | `agri.labor` on | 2020, 1110 | Attendance, wages, advances (M07.02, M07.03) |
| `landlord` | জমির মালিক / Landlord | `agri.farm` on | 2010 | Lease and borga terms (M05.03), plot counterparty (M33.01) |
| `lender` | ঋণদাতা / দাদনদাতা / Lender | Always | 2100, 2110 | Loan or দাদন received (M13.05) |
| `borrower` | ঋণগ্রহীতা / Borrower | Always | 1120 | Loan or দাদন given (M13.05) |
| `driver`, `guarantor` | চালক, জামিনদার | Hidden until R3 | — | — |

2010 is shared by `supplier` and `landlord`: closing either is refused while 2010 is not ৳0.00, because the ledger does not tell rent owed from goods owed.

BR-M10.04-02. Example (sample): করিম মিয়া (…p12) has `landlord` from the PL-002 lease (M05.03) and `customer` added by SL-26-K7Q2-0042 on 09/12/2026 through the sale form's "অন্যরা" list (MSG-M10.04-05). On 13/12/2026 the owner tries to close "জমির মালিক": refused with MSG-M10.04-04 naming PL-002, whose lease runs to 30/06/2027. He tries to close "ক্রেতা": refused with MSG-M10.04-03 naming ৳2,000.00 on 1100. On 14/12/2026 করিম pays ৳1,500.00 by bKash (CL-26-K7Q2-0015, M12.02); ৳500.00 is still owed, so closing "ক্রেতা" is still refused, now naming ৳500.00. Only when the last ৳500.00 is paid (what-if, not part of the storyline balances) would closing "ক্রেতা" be accepted; he would then leave the customer picker and stay the landlord.

BR-M10.04-03. Open uses that block closing a role, besides balances:

| Role | Open use |
|---|---|
| `landlord` | Counterparty of an active plot held on lease or borga (M33.01, M05.03), or `party_id` of a crop cycle that is not completed or abandoned (M06.01) |
| `worker` | Rules of M07.01 (FR-M07.01-07) |
| `lender`, `borrower` | A loan of M13.05 that is not closed |
| `customer`, `supplier` | An active or paused schedule with the party (M41.03) |

BR-M10.04-04. Roles and the opening rows of M10.01: a row on 1110 or 2020 needs the role `worker` (BR-M10.01-03), and adding it is offered in the same form. Earlier loans and দাদন (1120, 2100, 2110) are entered on the loan form of M13.05 ("আগে থেকে চলছে"), whose save adds `borrower` or `lender` (FR-M10.04-03).

**5. Ledger and stock effect**

None. A role posts nothing and changes no balance; the check of FR-M10.04-04 reads `party_balances`. In the example of BR-M10.04-02 the only entry is SL-26-K7Q2-0042 of M12.01 (debit total ৳9,048.00, credit total ৳9,048.00).

**6. Status flow** (per role: open ⇄ closed through `party_roles.archived_at`)

| From | To | Who | Condition | Side effects |
|---|---|---|---|---|
| (none) | open | `core.party.party.create` or `.update`, or the create key of the document whose picker adds it (FR-M10.04-03) | Role offered (FR-M10.04-02) | `parties.version` + 1 |
| open | closed | `core.party.party.update` (worker: `agri.labor.worker.update`) | FR-M10.04-04; not the last open role | Hidden from the role's pickers |
| closed | open | Same key; or a late offline document (FR-M10.04-05) | — | Back in pickers |

**7. Permissions** (no new keys)

| Key | Label (BN / EN) | Owner | Manager | Data entry | Viewer |
|---|---|---|---|---|---|
| `core.party.party.create` | নতুন লোক যোগ / Add parties (with their first roles) | ✓ | ✓ | ✓ | — |
| `core.party.party.update` | লোকের তথ্য বদল ও বন্ধ / Edit and archive parties (add, close and reopen roles) | ✓ | ✓ | — | — |

A document's create key adds the role its picker needs (FR-M10.04-03); the worker role keeps the `agri.labor.worker.*` keys of M07.01.

**8. Messages**

| ID | Key | Bangla | English |
|---|---|---|---|
| MSG-M10.04-01 | `core.party.role.archived` | "{name}"-এর {role} ভূমিকা বন্ধ করা হলো; আগের হিসাব থাকছে | "{name}" is no longer listed as {role}; past entries stay |
| MSG-M10.04-02 | `core.party.role.restored` | "{name}" আবার {role} হিসেবে তালিকায় | "{name}" is listed as {role} again |
| MSG-M10.04-03 | `core.party.role.archive_has_balance` | {role} হিসেবে {name}-এর সাথে এখনো {amount} বাকি। আগে মিটিয়ে নিন। | {amount} is still outstanding with {name} as {role}. Settle it first. |
| MSG-M10.04-04 | `core.party.role.archive_in_use` | {name} এখনো {uses}-এর {role}; আগে সেটি শেষ করুন | {name} is still {role} of {uses}; end that first |
| MSG-M10.04-05 | `core.party.role.added_by_document` | "{name}"-কে এই এন্ট্রির জন্য {role} হিসেবেও যোগ করা হবে | "{name}" will also be added as {role} for this entry |
| MSG-M10.04-06 | `core.party.role.module_off` | {role} ভূমিকার অংশটি এখন বন্ধ; তথ্য রাখা আছে | The part of the app for {role} is turned off; the details are kept |
| MSG-M10.04-07 | `core.party.role.last_role` | অন্তত একটি ভূমিকা রাখতে হবে। আর কাজ না থাকলে পুরো পক্ষ বন্ধ করুন। | At least one role must stay. If there is no more business with them, archive the party. |

The worker role keeps MSG-M07.01-04, -05, -06 and -09.

**9. Edge cases**

| Category | Case | Expected behaviour |
|---|---|---|
| Empty data | Saving a party with no role | `core.validation.required` on ভূমিকা |
| Duplicates | Adding `customer` to a party that already has it | No-op; the party is returned (role row key (party, role)) |
| Deleting a referenced record | Closing `landlord` of হাসান আলী while PL-003 is held on borga | MSG-M10.04-04 naming PL-003 |
| Cancellation | A sale that added `customer` is reversed | The role stays (FR-M10.04-03); the owner may close it once the balance is ৳0.00 |
| Concurrency | Phone A closes "বিক্রেতা" while phone B adds a purchase on credit for the same party, both offline | Both arrive: the purchase reopens the role (FR-M10.04-05) and the audit log shows both events |
| 7 days offline | Several documents add roles to the same party during 7 days offline | Each op adds its role; `version` rises once per op; no conflict because role adds are idempotent |
| Module disabled | `agri.farm` is switched off | `landlord` chips grey with MSG-M10.04-06; lease screens hidden; the party stays a customer |
| Permission removed | Data entry tries to close a role | Chip menu hidden; API `FORBIDDEN` |
| Closed period | Closing a role after the lock date | Allowed by balance and use only; the lock date does not apply to roles |
| Mixed digits | Daily wage "৫৫০" on the worker role | 550.00 (BR-TXT-03) |
| Very large values | A party with all six roles | Allowed; six chips; the ledger header shows each account with a balance |

**10. API**

```
GET  /businesses/{b}/party-roles                                      core.party.party.view
← 200 [ { "role_key": "customer", "label_bn": "ক্রেতা", "offered": true, "accounts": ["1100"] },
        { "role_key": "landlord", "label_bn": "জমির মালিক", "offered": true, "module": "agri.farm", "accounts": ["2010"] }, … ]
POST /businesses/{b}/parties/{id}/roles                                core.party.party.update, or the key of BR-M07.01-04
→ { "role_key": "lender", "version": 4 }
← 200 { "id": "…p12", "version": 5, "roles": [ { "role_key": "landlord" }, { "role_key": "customer" }, { "role_key": "lender" } ] }
POST /businesses/{b}/parties/{id}/roles/{role_key}/transition          core.party.party.update (worker: agri.labor.worker.update)
→ { "to": "archived", "version": 5 }
← 422 { "error": { "code": "VALIDATION_FAILED", "fields": { "role_key": [ { "rule": "has_balance",
        "message_key": "core.party.role.archive_has_balance", "params": { "amount": "2000.00", "account_code": "1100" } } ] }, "trace_id": "…" } }
Errors: VALIDATION_FAILED (has_balance, in_use, last_role, role_not_offered), VERSION_CONFLICT, INVALID_TRANSITION (already closed), FORBIDDEN, MODULE_DISABLED (adding a role whose module is off)
```

Documents add roles through their own create request (no separate call). Sync: the `party` op carries `roles[]` with `archived_at` (Part 3b).

**11. Audit events:** `core.party.party.role_added` (role, and the document that added it, if any), `core.party.party.role_archived`, `core.party.party.role_restored` (with `by: sync_document` when FR-M10.04-05 reopened it).

**12. AI:** Hook only. AI entry (M36.02, MS4) proposes the party; the role is added by the document's save as in FR-M10.04-03.

**13. Acceptance criteria**

AC-M10.04-01. Given করিম মিয়া with role `landlord` only, when SL-26-K7Q2-0042 is saved with him as customer by a user with `core.sales.sale.create`, then in the same transaction he gets role `customer`, his `version` rises by one, and PG-A38 shows the chips জমির মালিক and ক্রেতা.

AC-M10.04-02 (negative). Given করিম মিয়া owes ৳2,000.00 on 1100 on 13/12/2026, when the owner closes his role "ক্রেতা", then `VALIDATION_FAILED` with rule `has_balance` and MSG-M10.04-03 is returned and the role stays open.

AC-M10.04-03 (negative). Given PL-002's lease with করিম মিয়া runs to 30/06/2027, when the owner closes his role "জমির মালিক", then MSG-M10.04-04 names PL-002 and the role stays.

AC-M10.04-04 (offline). Given a supplier role closed on the server, when a purchase on credit for that party made offline earlier arrives through sync, then the purchase is posted, the role is reopened and the audit log has `core.party.party.role_restored` with `by: sync_document`.

AC-M10.04-05. Given `agri.farm` is switched off, when PG-A37 opens for করিম মিয়া, then the জমির মালিক chip is grey with MSG-M10.04-06 and the lease screens are not offered.

AC-M10.04-06 (negative). Given a party whose only open role is `supplier`, when the owner closes it, then MSG-M10.04-07 is returned.

---

## 3.28 M11 · Purchase (`core.purchase`)

| Item | Value |
|---|---|
| Release and milestone | R1 · MS3 (M11.01, M11.02, M11.03, M11.04). The whole module is MS3. |
| Actors | Owner, Manager, Data entry (purchases and supplier payments), Viewer; System (voucher engine, stock service, costing, posting). Suppliers are parties (M10), not app users, in R1 |
| Depends on | M13.12 (voucher engine: amounts, discount, payment, set-off and charge lines, numbering, reversal and correction), M13.11 (posting), M13.07 (costing), M09.01 and M09.02 (stores, `StockService`), M09.03 (lots and expiry), M10 (parties, roles, `party_balances`), M04.02 and M04.03 (items, units, maximum price), M13.02 (payment accounts), M33.01 (machines and other fixed assets bought), M25.02, M25.03 and M25.05 (sync, duplicates) |
| Tables | `vouchers` and `voucher_lines` (types `purchase`, `supplier_payment`, `purchase_return`), `stock_movements`, `stock_balances`, `item_costs`, `lots`, `party_balances`, `items` (`max_price`, `track_stock`, and `track_lots`, `track_expiry` of M09.03) |
| Switch off | Owner, at any time (M31.03) [ASSUMPTION — OI-06]; no R1 module depends on `core.purchase`. When off, PG-A43–A45, the quick entries "কেনা" and "টাকা দিলাম" and the voucher types `purchase`, `supplier_payment` and `purchase_return` are hidden; posted purchases stay in the books, stock and reports (FR-M31.04-07); what is owed to suppliers stays on 2010 and in the party ledger (M10.02), and the switch-off screen names the suppliers still owed (FR-M11.02-11) |

Module rules that apply to every feature here: inputs bought are stock (an asset), not expense; their cost reaches a crop cycle only when they are used (M06.03) [PROPOSED-G4]. Every taka is posted by the posting service (M13.11) from a voucher built by the voucher engine (M13.12), never on the phone; every quantity enters or leaves stock only through `StockService` (M09.02). What the business owes a supplier is read from the ledger by party (`party_balances` on 2010), never typed in. Line amounts, discount shares, totals, paid and due amounts and stock costs are computed on the server; a client that sends them gets `VALIDATION_FAILED` with rule `server_computed`. Quantities, rates, amounts, stores, lots and accounts are columns, not JSONB (Plan rule 19); the supplier's memo number is a descriptive type field.

### M11.01 · Purchase (cash, credit or partial)

**M11.01 · Purchase (cash, credit or partial) · MS3 · Core · M11 (`core.purchase`) · depends on M13.12, M13.11, M13.07, M09.02, M09.03, M10.01, M10.04, M04.02, M04.03, M13.02, M25.03, M33.01 · tables `vouchers`, `voucher_lines`, `stock_movements`, `item_costs`, `lots`, `party_balances` · entity types voucher type `purchase` (type field `supplier_memo_no`)**

**1. Description and user story**

A purchase records goods bought from a shop or a supplier: fertilizer, seed, pesticide, fuel, spare parts, sacks, or produce bought to keep or sell. One purchase is one memo from one supplier: one or more item lines, an optional discount, optional costs paid on top (van fare, labour to carry), and what was paid now from which account. Whatever is not paid now is owed to the supplier. The goods go into stock at their cost (M11.04); the money side posts to cash, bank or bKash and to the supplier's account. A purchase is never edited: a mistake is fixed by reversing it, or by "ঠিক করুন", which reverses it and saves the right purchase in one step.

As a farmer, I want to write down the fertilizer I bought at the bazar, what I paid and what I still owe, so that my stock, my cash and my debt to the shop are all right. Example (sample): on 10/12/2026 রহিম buys from জামাল ২ বস্তা ইউরিয়া at ৳১,৪০০.০০ a বস্তা and ২ লিটার ম্যালাথিয়ন (sample) at ৳৫০০.০০ a লিটার, ৳৩,৮০০.০০ in all; he pays ৳২,০০০.০০ in cash and owes ৳১,৮০০.০০. This is PU-26-K7Q2-0001 (BR-M11.01-02).

As a manager, I want the shop's discount and the van fare to be part of what the fertilizer cost, so that the crop that uses it carries the real cost.

As an owner, I want a warning when a shop charges more than the government maximum price for fertilizer, so that I can question the shop.

**2. Input fields** (PG-A43; quick entry "কেনা", route `/vouchers/new/purchase`; web PG-W14)

Header:

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `voucher_date` | তারিখ / Date | date | Y | Not in the future (BR-DATE-01); online: after the lock date (BR-POST-07) | Today | — | `vouchers.voucher_date` | Y |
| `party_id` | কার কাছ থেকে / Supplier | picker or quick add | When `due_total` > 0 (BR-M11.01-06) | An active party of the business; online, active; a party without the role `supplier` gets it on save (FR-M11.01-15) | The last supplier used | — | `vouchers.party_id` | Y |
| `stock_location_id` | কোথায় রাখলেন / Store | picker | Y if any line is a stocked item | Active store (M09.01) | Main store "বাড়ি" | — | Copied to each stocked line's `voucher_lines.stock_location_id` unless the line overrides it (M11.04) | Y |
| `supplier_memo_no` | দোকানের মেমো নম্বর / Supplier memo no. | text | N | ≤ 40 characters (seed field, Part 1 §5.5); digits normalized (BR-TXT-03) | — | Warned, not refused, per supplier (FR-M11.01-12) | `vouchers.meta.supplier_memo_no` | Y |
| `discount_total` | ছাড় / Discount | money | N | 0.00 to the subtotal | 0.00 | — | `vouchers.discount_total` | Y |
| `notes` | নোট / Note | string | N | ≤ 500 characters | — | — | `vouchers.notes` | Y |
| photo | মেমোর ছবি / Photo of the memo | image | N | M34.01 rules; only when `core.document` is on | — | — | `attachments` (M34.01) | Y |

Item lines (one per item, store and lot; at most `purchase.max_lines` lines of all kinds):

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `item_id` | পণ্য / Item | picker or quick add (M04.02) | Y | Active business item or catalogue item (a catalogue item gets a business copy, BR-M04.02-03); not of type `service` unless `track_stock` = false | — | — | `voucher_lines.item_id` | Y |
| `qty` | পরিমাণ / Quantity | quantity | Y | 0.001–99,999,999,999.999 (BR-NUM-03) | — | — | `voucher_lines.qty` | Y |
| `unit_id` | একক / Unit | unit picker | Y | A unit of the item's dimension with a known factor for this item (BR-UNIT-01; বস্তা and প্যাকেট need an item conversion, M04.03) | The unit used last time for this item, else the base unit | — | `voucher_lines.unit_id`, `factor`, `qty_base` | Y |
| `rate` | প্রতি এককের দাম / Price per unit | rate | Y | 0.0000–9,999,999,999.9999 (BR-NUM-03); 0 only after the warning of FR-M11.01-10 | The rate of the last purchase of the item | — | `voucher_lines.rate` (per entered unit) | Y |
| `amount` | দাম / Amount | money | — | round₂(qty × rate), read-only (FR-M11.01-02) | — | — | `voucher_lines.amount` | Y |
| `stock_location_id` | গুদাম / Store | picker | Y for stocked items | Active store | The header store | — | `voucher_lines.stock_location_id` | Y |
| `lot` | ব্যাচ নম্বর ও মেয়াদ / Batch and expiry | block | Y for items with `track_lots` | See M11.04 | — | — | `lots` row and `voucher_lines.lot_id` (M11.04) | Y |
| `operation_id`, `asset_id` | কোন চক্র বা জমির জন্য / For which cycle or plot | picker | N | Only on a non-stock line (FR-M11.01-06); an operation or asset of the business | — | — | `voucher_lines.operation_id`, `asset_id` | Y |

Fixed-asset line ("যন্ত্র বা সম্পদ কেনা", in "আরও"; Owner and Manager only) [PROPOSED-G4, OI-64]:

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `asset_id` | কোন যন্ত্র বা সম্পদ / Asset | picker or quick add (M33.01) | Y | An asset of the business of type `machine` or `store`, ownership `own` | — | — | `voucher_lines.asset_id` | Y |
| `account_id` | হিসাবের খাত / Account | select | Y | An active account of subtype `fixed_asset` (1400 or a child) | 1400 যন্ত্রপাতি | — | `voucher_lines.account_id` (line kind `account`) | Y |
| `amount` | দাম / Amount | money | Y | 0.01–999,999,999,999.99 | — | — | `voucher_lines.amount` | Y |

Charge lines ("আরও খরচ", for example van fare paid to the van driver):

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `description` | কিসের খরচ / What for | text with suggestions | Y | 2–80 characters | "ভ্যান ভাড়া" | — | `voucher_lines.description` | Y |
| `amount` | টাকা / Amount | money | Y | 0.01–9,999,999.99 | — | — | `voucher_lines.amount` | Y |
| `paid_from_account_id` | কোথা থেকে দিলেন / Paid from | select | Y | An active payment account (M13.12) | 1010 নগদ টাকা | — | `voucher_lines.paid_from_account_id` (M13.12) | Y |
| `add_to_cost` | মালের দামে যোগ করুন / Add to the cost of the goods | switch | Y | Only when at least one stocked item line exists | `purchase.charge_add_to_cost_default` (on) [OI-107] | — | `voucher_lines.add_to_cost` (new column) | Y |
| `account_id` | খরচের খাত / Expense account | select | When `add_to_cost` is off | An active expense account (`is_category`) | 5200 পরিবহন | — | `voucher_lines.account_id` | Y |

Payment (what was paid now; line kind `payment`):

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `pay_mode` | কত দিলেন / Paid now | select | Y | `full` (পুরো টাকা দিলাম), `none` (সব বাকি), `part` (কিছু দিলাম) | `full` | — | Not stored; it fills the payment lines | Y |
| `payments[].account_id` | কীভাবে দিলেন / Paid from | select | Y for each payment line | An active payment account (`is_payment_account`) | 1010 নগদ টাকা | — | `voucher_lines.account_id` | Y |
| `payments[].amount` | টাকা / Amount | money | Y for each payment line | 0.01 up to the total less the other payment lines; Σ ≤ `total` (Part 1 CHECK) | For `full`: the total | — | `voucher_lines.amount`; Σ = `vouchers.paid_total` | Y |
| `reason` | কারণ / Reason | string | Y on reverse and on "ঠিক করুন" | 10–250 characters | — | — | `vouchers.reversal_reason` | Y |

**3. Workflow and functional requirements**

1. The user opens "কেনা" and picks the supplier (or leaves it empty for a cash purchase) and the store. The supplier's current balance shows under the name: "বাকি ৳…" (owed to the supplier) or "অগ্রিম দেওয়া ৳…" (advance), from the synced `party_balance` plus unsent entries, marked "আনুমানিক" while some are unsent.
2. The user adds items: item, quantity and unit, price per unit. Each line shows its amount. Items that track lots ask for the batch number and expiry (M11.04). If a price per base unit is above the item's government maximum price, MSG-M11.01-05 appears under the line (FR-M11.01-09).
3. Optional: discount, charges (with "মালের দামে যোগ করুন"), a fixed-asset line, a note and a photo of the memo.
4. The bottom bar shows subtotal, discount, total, paid now and due ("বাকি থাকবে ৳…"), and the cost per unit of each stocked line after discount and added charges ("আনুমানিক", the server decides).
5. "পুরো টাকা দিলাম" fills one cash payment for the total; "সব বাকি" leaves no payment; "কিছু দিলাম" asks for amount and account, with "আরেকভাবে দিলাম" for a second account (for example part cash, part bKash).
6. Save. Offline: the voucher, its lines, its lot blocks and its local stock effect are written with one outbox op (M25.01); the number is made on the phone (`PU-26-K7Q2-0001`, §3.0.10). Online or at sync, the server builds the voucher through M13.12, moves stock through `StockService` (M11.04) and posts through M13.11 by rule `purchase.v1`, in one transaction (BR-POST-01).
7. MSG-M11.01-01 confirms; "মেমো দেখুন" opens the voucher detail (PG-A47). Inputs bought and applied the same day are two entries in R1, the purchase and the input use (M06.03); a shortcut is open (OI-109).

Reverse (Owner and Manager, ⋮ on the purchase detail): MSG-M11.01-07 asks for a reason; the server reverses the voucher, its movements and its entry (FR-M11.01-11).

Correct ("ঠিক করুন", Owner and Manager, online only): the form opens filled with the old purchase; on save the server reverses the old purchase and posts the new one in one transaction, the new one carrying `ref_voucher_id` = the old one (FR-M11.01-13).

FR-M11.01-01. A purchase shall be a `purchase` voucher (prefix PU) with line kinds `item`, `account` (fixed asset only), `charge` and `payment`, built by the voucher engine (M13.12) and posted by rule `purchase.v1` (BR-M11.01-01).

FR-M11.01-02. The server shall compute each item line's `amount` = round₂(`qty` × `rate`), `qty_base` = round₃(`qty` × `factor`) (BR-NUM-01, BR-NUM-02), `subtotal`, the discount share of each item and account line (`voucher_lines.discount_share`, BR-M13.12-03), `total`, `paid_total` and `due_total`. A client that sends any of these gets `VALIDATION_FAILED` with rule `server_computed`.

FR-M11.01-03. `discount_total` shall be at most `subtotal`; it shall be split over the item and account lines by BR-M13.12-03 into `voucher_lines.discount_share`, and every posting and stock cost shall use the net line amount `amount − discount_share`.

FR-M11.01-04. A purchase whose `due_total` is above 0.00 shall have a supplier; a purchase without a supplier shall be fully paid now ("নগদ কেনা") (BR-M11.01-06).

FR-M11.01-05. Payment lines shall use active payment accounts; Σ payment lines shall not exceed `total` (Part 1 CHECK); an extra amount shall be refused with MSG-M11.01-04 and recorded as a supplier payment (M11.02).

FR-M11.01-06. An item line whose item has `track_stock` = false shall post its net amount to the expense account of its product category (BR-M13.07-04; `other` and no category → 5290) and may carry `operation_id` and `asset_id`; it moves no stock (MSG-M11.01-12).

FR-M11.01-07. An `account` line shall be allowed only for a fixed asset: account subtype `fixed_asset`, `asset_id` of an own machine or store building, Owner or Manager only; it posts Dr the account with `asset_id` (BR-M11.01-05) [PROPOSED-G4, OI-64].

FR-M11.01-08. A `charge` line shall be outside `subtotal`, `total`, `paid_total` and `due_total` (M13.12). With `add_to_cost` on, its amount shall be split over the stocked item lines in proportion to their net amounts (BR-M13.12-03 applied to the charge) and added to their stock cost; with it off, it shall post Dr its `account_id` / Cr `paid_from_account_id`.

FR-M11.01-09. The app and the server shall compare each line's net price per base unit (net amount ÷ `qty_base`, before added charges) with the item's `max_price` converted to the base unit, or, when the item has none and came from the catalogue, the catalogue item's (BR-M04.02-05) [PROPOSED]. Above it, the app shows MSG-M11.01-05 and the user may still save; the server sets the voucher flag `above_max_price` and never refuses.

FR-M11.01-10. A line with rate 0 (a free sample, a bonus bag) shall be saved only after the user confirms MSG-M11.01-13; its stock cost comes only from added charges, if any.

FR-M11.01-11. A purchase shall be reversed only as a whole, by holders of `core.purchase.purchase.reverse`, with a reason, dated by BR-POST-04, through `POST /businesses/{b}/vouchers/{id}/reverse` (M13.12). Its stock movements are reversed at their original unit costs (BR-M13.07-10). Online, the reversal shall be refused with `INSUFFICIENT_STOCK` and MSG-M11.01-09 if any store or lot would go below zero (BR-POST-06), and with `INVALID_TRANSITION` and MSG-M11.01-08 while a return of it is not reversed. Through sync, a reversal made offline is accepted and any shortage is flagged (FR-M09.02-04).

FR-M11.01-12. Before saving, the app shall warn with MSG-M11.01-06 when the same supplier already has a purchase with the same `supplier_memo_no` in the last 365 days, and with MSG-M25.03-01 on the look-alike rule of M25.03 (same type, supplier, total and date) [PROPOSED, OI-67]. Neither refuses.

FR-M11.01-13. "ঠিক করুন" shall need `core.purchase.purchase.reverse` and `core.purchase.purchase.create` and internet. In one transaction the server shall apply the new purchase's stock movements first and the old purchase's reversal movements second, then check the stores and lots for negative balances, so that a purchase whose goods are partly used can still be corrected when the quantity stays the same (BR-M11.01-08) [PROPOSED, OI-108]. The reversal is dated by BR-POST-04; the new purchase keeps the date entered and `ref_voucher_id` = the old purchase.

FR-M11.01-14. Online, a purchase dated on or before the lock date shall be refused with `PERIOD_LOCKED`; a purchase made offline with such a date shall be posted on the day after the lock date with `posted_late`, while the voucher and its stock movements keep their own date (BR-POST-08, FR-M09.02-12).

FR-M11.01-15. Saving a purchase with a party that lacks the role `supplier` shall add the role in the same transaction (M10.04); the quick add from PG-A43 creates the party with that role (MS2 party subset, M07.01).

FR-M11.01-16. A purchase shall hold at most `purchase.max_lines` lines of all kinds (100); a larger memo is split into two purchases.

FR-M11.01-17. When the supplier has an advance (a debit balance on 2010), the due of a new purchase shall reduce it without any extra step, and the form shall say so before saving (MSG-M11.01-14).

FR-M11.01-18. Purchases shall be listed on PG-A47 (type filter "কেনা", M13.12) and PG-W14 (web: list with supplier, date, total, paid, due and status; filters supplier, item, date range, flag; CSV export with `core.purchase.purchase.export`).

**4. Business rules**

BR-M11.01-01. Posting rule `purchase.v1` [PROPOSED-G4]:

| Line of the purchase | Debit | Credit | Dimensions |
|---|---|---|---|
| Stocked item line | Stock account by item type (BR-M13.07-03): 1200 inputs, 1210 produce, 1220 other goods; amount = net amount + added charge share | — | — |
| Non-stock item line | Expense account of the item's category (BR-M13.07-04; 5290 if none), net amount | — | `operation_id`, `asset_id` if given |
| Fixed-asset line | The chosen `fixed_asset` account (1400 or a child), net amount | — | `asset_id` |
| Payment line | — | The payment account, its amount | — |
| Due (`due_total` > 0) | — | 2010 Payable, `due_total` | `party_id` = the supplier |
| Charge added to cost | (inside the stock debits above) | `paid_from_account_id`, the charge amount | — |
| Charge not added to cost | Its `account_id` (for example 5200), the charge amount | `paid_from_account_id`, the charge amount | — |

One ledger line per voucher line, so each line's description ("কেনা: ইউরিয়া ২ বস্তা") stays visible in the account statement (BR-M13.11-09). Σ debit = Σ credit = net total + Σ charges, because Σ net amounts = `total` = `paid_total` + `due_total`.

BR-M11.01-02. Credit with part paid (sample; PU-26-K7Q2-0001, 10/12/2026, made on রহিম's phone K7Q2). Supplier জামাল (`…p20`), memo "৪৭১". The item ইউরিয়া (`…i40`) has the item conversion 1 বস্তা = 50 kg (BR-M04.02-02).

| Line | Item | Qty entered | Factor | qty_base | Rate | Amount | Store | Lot |
|---|---|---|---|---|---|---|---|---|
| 1 | ইউরিয়া | 2 বস্তা | 50.000000 | 100.000 kg | 1,400.0000 per বস্তা | ৳2,800.00 | বাড়ি | — (does not track lots) |
| 2 | ম্যালাথিয়ন (sample, base unit litre) | 2 লিটার | 1.000000 | 2.000 litre | 500.0000 per লিটার | ৳1,000.00 | বাড়ি | MX-2611, expiry 30/11/2027 (M11.04) |

Subtotal ৳3,800.00, discount ৳0.00, total ৳3,800.00; paid now ৳2,000.00 from 1010; due ৳1,800.00.

| # | Account | Debit | Credit | party_id |
|---|---|---|---|---|
| 1 | 1200 উপকরণ মজুদ / Input stock (ইউরিয়া ২ বস্তা) | 2,800.00 | | — |
| 2 | 1200 উপকরণ মজুদ / Input stock (ম্যালাথিয়ন ২ লিটার) | 1,000.00 | | — |
| 3 | 1010 নগদ টাকা / Cash | | 2,000.00 | — |
| 4 | 2010 দেনা / Payable | | 1,800.00 | জামাল |
| | **Total** | **3,800.00** | **3,800.00** | |

জামাল's balance on 2010 becomes ৳1,800.00 owed. The stock effect (ইউরিয়া 200.000 kg worth ৳5,500.00, average 27.5000) is BR-M11.04-02.

BR-M11.01-03. Payment patterns (sample amounts for a total of ৳3,800.00):

| Pattern | Payment lines | `paid_total` | `due_total` | Credit side of the entry |
|---|---|---|---|---|
| Cash ("পুরো টাকা দিলাম") | 1010 ৳3,800.00 | ৳3,800.00 | ৳0.00 | Cr 1010 ৳3,800.00; supplier optional |
| Credit ("সব বাকি") | none | ৳0.00 | ৳3,800.00 | Cr 2010 ৳3,800.00 with the supplier |
| Part, two accounts ("কিছু দিলাম", "আরেকভাবে দিলাম") | 1010 ৳1,000.00, 1030 ৳1,000.00 | ৳2,000.00 | ৳1,800.00 | Cr 1010 ৳1,000.00, Cr 1030 ৳1,000.00, Cr 2010 ৳1,800.00 |

Each row balances against Dr 1200 ৳3,800.00 (debit total ৳3,800.00 = credit total ৳3,800.00).

BR-M11.01-04. Discount and a charge added to cost (sample; PU-26-K7Q2-0002, 14/12/2026, জামাল, paid in full in cash). Lines: এমওপি (পটাশ) 1 বস্তা (item conversion 50 kg) at ৳1,000.00 = ৳1,000.00; জিপসাম 20 kg at ৳20.0000 = ৳400.00; subtotal ৳1,400.00. The shop takes ৳50.00 less (discount), and রহিম pays a van ৳84.00 in cash to bring the goods home, "মালের দামে যোগ করুন" on.

| Step | এমওপি | জিপসাম | Check |
|---|---|---|---|
| Line amount | 1,000.00 | 400.00 | 1,400.00 |
| Discount share of ৳50.00 by amount (M13.12) | 35.71 | 14.29 | 50.00 |
| Net amount | 964.29 | 385.71 | total ৳1,350.00 |
| Van fare share of ৳84.00 by net amount | 60.00 | 24.00 | 84.00 |
| Stock cost | 1,024.29 | 409.71 | 1,434.00 |
| Cost per kg (round₄) | 1,024.29 ÷ 50 = 20.4858 | 409.71 ÷ 20 = 20.4855 | — |

Payment: 1010 ৳1,350.00; due ৳0.00. Entry: Dr 1200 ৳1,024.29 (এমওপি) and Dr 1200 ৳409.71 (জিপসাম) / Cr 1010 ৳1,350.00 (payment) and Cr 1010 ৳84.00 (van fare, `paid_from_account_id`); debit total ৳1,434.00 = credit total ৳1,434.00. With "মালের দামে যোগ করুন" off, the stock lines would be ৳964.29 and ৳385.71 and the van fare would post Dr 5200 ৳84.00 / Cr 1010 ৳84.00; the totals stay ৳1,434.00 each.

BR-M11.01-05. Non-stock and fixed-asset lines (what-if, not part of the storyline balances; no earlier balance with the supplier assumed) [PROPOSED-G4, OI-64]. (a) A soil test (item "মাটি পরীক্ষা", type `service`, `track_stock` false, category `other`) bought for ৳300.00 on credit for CC-26-K7Q2-0007: Dr 5290 ৳300.00 (operation CC-26-K7Q2-0007, plot PL-002 filled by FR-M13.11-10) / Cr 2010 ৳300.00 (supplier); totals ৳300.00 each. (b) A used sprayer, asset MC-002 (type `machine`, own, created by quick add in M33.01), bought for ৳3,500.00 on credit: Dr 1400 ৳3,500.00 (`asset_id` MC-002) / Cr 2010 ৳3,500.00 (supplier); totals ৳3,500.00 each. The asset's cost field in M33.01 stays information only (OI-64); depreciation is R4.

BR-M11.01-06. Supplier and due. A purchase without a supplier must be fully paid now; with `due_total` > 0 and no supplier, saving is refused with MSG-M11.01-03 (online and on the phone, which validates the same rule before the op is made). A supplier on a fully paid purchase is optional but recommended, so the supplier's purchases can be listed.

BR-M11.01-07. Maximum price check [PROPOSED] (FR-M11.01-09). The item's `max_price` and `max_price_unit_id` are converted to the base unit: max per base unit = `max_price` ÷ factor of `max_price_unit_id`. Example with a sample figure only (not a real price; who supplies real figures is OI-25): if the catalogue held ৳27.00 per kg for ইউরিয়া, line 1 of PU-26-K7Q2-0001 has net price 2,800.00 ÷ 100.000 = ৳28.0000 per kg > ৳27.0000, so MSG-M11.01-05 shows "প্রতি কেজি ৳২৭.০০; এখানে দাম ৳২৮.০০" and the saved voucher carries the flag `above_max_price`. Added charges (van fare) are not part of the shop's price and are left out of the comparison.

BR-M11.01-08. Correction after part of the goods was used (what-if, not part of the storyline balances) [PROPOSED-G4, OI-108]. ডিএপি (no other stock) is bought as 1 বস্তা (50 kg) at ৳1,100.00 instead of the real ৳1,050.00, so 22.0000 per kg; 20 kg are used on a crop (৳440.00 to the crop, M06.03); 30 kg worth ৳660.00 remain. Reversing the purchase alone is refused online (`INSUFFICIENT_STOCK`: 50 kg needed, 30 kg in stock). "ঠিক করুন" on the web posts in one transaction: first the new purchase PU-26-SRV0-0001 (+50 kg at 21.0000 = ৳1,050.00 → 80 kg, ৳1,710.00), then the reversal (−50 kg at the original 22.0000 = −৳1,100.00 → 30 kg, ৳610.00, average 20.3333). The 20 kg already used keep their cost of ৳440.00; the ৳20.00 difference stays in the remaining stock, so the 50 kg together still cost ৳440.00 + ৳610.00 = ৳1,050.00. Entries: reversal Dr 2010 (or the payment account) ৳1,100.00 / Cr 1200 ৳1,100.00; new purchase Dr 1200 ৳1,050.00 / Cr 2010 ৳1,050.00 (or the payment account); each entry balances (৳1,100.00 = ৳1,100.00; ৳1,050.00 = ৳1,050.00). Whether the ৳20.00 should go back to the crop that used the fertilizer is OI-108.

BR-M11.01-09. Reversal (what-if, not part of the storyline balances). If PU-26-K7Q2-0001 were reversed on 11/12/2026 (lock date 30/11/2026, so the reversal is dated 10/12/2026, BR-POST-04): Dr 1010 ৳2,000.00, Dr 2010 ৳1,800.00 (জামাল) / Cr 1200 ৳2,800.00, Cr 1200 ৳1,000.00; debit total ৳3,800.00 = credit total ৳3,800.00. Stock: ইউরিয়া −100.000 kg at 28.0000 (−৳2,800.00) → 100.000 kg, ৳2,700.00, average 27.0000; lot MX-2611 −2.000 litre at 500.0000 → 0, status `void`, because nothing had been taken from it (FR-M09.03-11). After PR-26-K7Q2-0001 exists (M11.03), the same request returns `INVALID_TRANSITION` with MSG-M11.01-08 until the return is reversed.

**5. Ledger and stock effect**

| Event | Debit | Credit | Example (totals) |
|---|---|---|---|
| Purchase, part paid | 1200 (each stocked line) | 1010 (paid), 2010 (due, supplier) | BR-M11.01-02: ৳3,800.00 = ৳3,800.00 |
| Purchase with discount and van fare added to cost | 1200 (net + charge share) | 1010 (payment), 1010 (charge) | BR-M11.01-04: ৳1,434.00 = ৳1,434.00 |
| Non-stock line | Expense by category, with cycle if given | Payment or 2010 | BR-M11.01-05 (a): ৳300.00 = ৳300.00 |
| Fixed asset | 1400 with `asset_id` | Payment or 2010 | BR-M11.01-05 (b): ৳3,500.00 = ৳3,500.00 |
| Reversal | The original lines swapped (FR-M13.11-15) | | BR-M11.01-09: ৳3,800.00 = ৳3,800.00 |
| "ঠিক করুন" | Reversal + new purchase, one transaction | | BR-M11.01-08 |

Stock: one `purchase_in` movement per stocked item line (M11.04); reversals write opposite movements at the original unit costs (BR-M13.07-10).

**6. Status flow** (voucher statuses of Part 1)

| From | To | Who | Condition | Side effects |
|---|---|---|---|---|
| (new) | `posted` | `core.purchase.purchase.create` | Valid; online: after the lock date | Stock in (M11.04), lots, entry; supplier balance changes |
| `posted` | `reversed` | `core.purchase.purchase.reverse` | Reason; no unreversed return; online: stock still there | Reversal entry and movements; lots of the purchase become `void` if nothing was taken from them, else `depleted` when empty (FR-M09.03-11) |
| `posted` | `reversed` + new `posted` | `core.purchase.purchase.reverse` and `.create` ("ঠিক করুন") | Online; reason; stock check on the result | Both in one transaction; new `ref_voucher_id` = old |
| `reversed` | — | — | Final (BR-POST-05) | — |

When the business setting `reversal_needs_owner_approval` is on, a manager's reversal waits for the owner's approval as M13.12 specifies (FR-M02.03-R09).

**7. Permissions** (§2.3 row "Purchase, supplier payment, return (M11)": Owner and Manager V C X R AI, Data entry V C AI, Viewer V X)

| Key | Label (BN / EN) | Owner | Manager | Data entry | Viewer |
|---|---|---|---|---|---|
| `core.purchase.purchase.view` | কেনা দেখা / View purchases | ✓ | ✓ | ✓ | ✓ |
| `core.purchase.purchase.create` | কেনা লেখা / Record purchases | ✓ | ✓ | ✓ | — |
| `core.purchase.purchase.reverse` | কেনা বাতিল ও ঠিক করা / Reverse and correct purchases | ✓ | ✓ | — | — |
| `core.purchase.purchase.export` | কেনার তালিকা প্রিন্ট ও export / Print and export purchases | ✓ | ✓ | — | ✓ |

The fixed-asset line (FR-M11.01-07) also needs the update key of the asset's type (M33.01; `agri.labor.machine.update` for a machine), so Data entry, who has no E on assets, cannot add one [PROPOSED]. `core.purchase.purchase.create` is the existing key of Part 1 §4.2 and Part 2a.

**8. Messages**

| ID | Key | Bangla | English |
|---|---|---|---|
| MSG-M11.01-01 | `core.purchase.purchase.saved` | কেনা লেখা হলো: {number}, মোট {total}, দেওয়া {paid}, বাকি {due} | Purchase saved: {number}, total {total}, paid {paid}, due {due} |
| MSG-M11.01-02 | `core.purchase.purchase.no_lines` | কেনায় অন্তত একটি পণ্য বা সম্পদের সারি লাগবে | A purchase needs at least one item or asset line |
| MSG-M11.01-03 | `core.purchase.purchase.supplier_needed` | টাকা বাকি থাকলে কার কাছে বাকি, সেই বিক্রেতাকে বেছে নিন | If money is left unpaid, choose the supplier it is owed to |
| MSG-M11.01-04 | `core.purchase.purchase.paid_more_than_total` | দেওয়া টাকা ({paid}) মোট দামের ({total}) চেয়ে বেশি। বাড়তি টাকা "টাকা দিলাম" দিয়ে অগ্রিম হিসেবে লিখুন। | The amount paid ({paid}) is more than the total ({total}). Record the extra as an advance with "Money paid". |
| MSG-M11.01-05 | `core.purchase.purchase.above_max_price` | "{item}"-এর সরকারি সর্বোচ্চ দাম প্রতি {unit} {max}; এখানে দাম {rate}। তবুও সংরক্ষণ করবেন? | The government maximum price of "{item}" is {max} per {unit}; this purchase pays {rate}. Save anyway? |
| MSG-M11.01-06 | `core.purchase.purchase.memo_no_exists` | {supplier}-এর মেমো নম্বর {memo_no} দিয়ে {date}-এ আগেই একটি কেনা লেখা আছে ({number})। আবার লিখবেন? | A purchase with {supplier}'s memo number {memo_no} was already recorded on {date} ({number}). Record it again? |
| MSG-M11.01-07 | `core.purchase.purchase.reverse_confirm` | {number} বাতিল করবেন? মাল মজুদ থেকে কমবে, আর {supplier}-এর বাকি ও দেওয়া টাকা আগের মতো হবে। কারণ লিখুন। | Reverse {number}? The goods leave stock, and what was owed to and paid to {supplier} goes back as before. Give a reason. |
| MSG-M11.01-08 | `core.purchase.purchase.has_return` | এই কেনার ফেরত {return_number} লেখা আছে। আগে ফেরতটি বাতিল করুন। | Return {return_number} exists for this purchase. Reverse the return first. |
| MSG-M11.01-09 | `core.purchase.purchase.stock_used` | "{item}"-এর {qty} এর মধ্যে মজুদে আছে মাত্র {left}, তাই কেনাটি বাতিল করা যাবে না। দাম বা পরিমাণ ভুল হলে "ঠিক করুন" দিন। | Only {left} of the {qty} of "{item}" is still in stock, so the purchase cannot be reversed. If the price or quantity is wrong, use "Correct". |
| MSG-M11.01-10 | `core.purchase.purchase.corrected` | {old} বাতিল করে ঠিক করা কেনা {new} লেখা হলো | {old} was reversed and the corrected purchase {new} was recorded |
| MSG-M11.01-11 | `core.purchase.purchase.charge_to_cost` | এই খরচ মালের দামে যোগ হবে; প্রতি {unit} খরচ দাঁড়াবে আনুমানিক {cost} | This charge is added to the cost of the goods; the cost per {unit} will be about {cost} |
| MSG-M11.01-12 | `core.purchase.purchase.non_stock_line` | "{item}"-এর মজুদ রাখা হয় না; এর দাম সরাসরি খরচে ({account}) যাবে | Stock is not kept for "{item}"; its price goes straight to expenses ({account}) |
| MSG-M11.01-13 | `core.purchase.purchase.zero_rate` | "{item}"-এর দাম শূন্য। বিনা দামে পেয়ে থাকলে ঠিক আছে; না হলে দাম লিখুন। | The price of "{item}" is zero. That is fine if you got it free; otherwise enter the price. |
| MSG-M11.01-14 | `core.purchase.purchase.supplier_advance_used` | {supplier}-কে আগে {advance} অগ্রিম দেওয়া আছে; এই কেনার বাকি থেকে তা কেটে যাবে | {advance} was paid to {supplier} in advance; it will be set against what this purchase leaves unpaid |
| MSG-M11.01-15 | `core.purchase.purchase.fixed_asset_line` | যন্ত্র বা স্থায়ী সম্পদ কিনলে তা মজুদে ওঠে না; "{asset}"-এর হিসাবে ({account}) উঠবে | A machine or other fixed asset does not go into stock; it goes to "{asset}" ({account}) |

Also used: MSG-M25.03-01 (look-alike), MSG-M13.11-01 (posted late), MSG-M09.02-05 (shortage), MSG-M13.11-03 (no reversal of a reversal), `core.validation.required`, `core.validation.max`, `core.common.internet_required` ("ঠিক করুন" offline).

**9. Edge cases**

| Category | Case | Expected behaviour |
|---|---|---|
| Empty data | Save with no line | MSG-M11.01-02; nothing saved |
| Empty data | Due above ৳0.00 and no supplier | MSG-M11.01-03 |
| Duplicates | Double tap on "সংরক্ষণ" | One op ID; the replay returns the stored result; one voucher, one stock-in (M25.03) |
| Duplicates | রহিম and সেলিম, both offline, each enter জামাল's memo "৪৭১" of 10/12/2026 for ৳3,800.00 | Both arrive and post (each could be real); the second is flagged `possible_duplicate` (M25.03, OI-67); the owner reverses one, or clears the flag; MSG-M11.01-06 warns whoever enters it second while online |
| Deleting a referenced record | An offline purchase arrives naming an item or a supplier archived in the meantime | Accepted (the purchase happened); the item's stock and the supplier's balance show with "বন্ধ" until restored (M04.02, M10.01) |
| Cancellation | The user leaves PG-A43 with lines filled | "বাদ দেবেন?" confirmation; nothing is saved; the record ID is kept if the user comes back (FR-M25.03-03) |
| Cancellation | Reverse a purchase whose supplier was already paid in full (SP made) | Allowed; the reversal debits 2010 by the due part, so জামাল shows "অগ্রিম দেওয়া" for the amount paid against it until a refund or a new purchase |
| Concurrency | Owner reverses PU-26-K7Q2-0001 on the web while the manager's phone, online, uses 20 kg of its ইউরিয়া | Row locks on the stock rows (FR-M09.02-02) serialize them; whichever runs second sees the other's result; no negative stock online |
| Concurrency | Two "ঠিক করুন" of the same purchase from two browsers | The first reverses it; the second gets `INVALID_TRANSITION` (already reversed) |
| 7 days offline | 5 purchases and 12 input uses made offline over 7 days; on one phone a use of ইউরিয়া was entered before the purchase that brought it | Applied in the order made per device; the use creates a shortage, the purchase then fills it (BR-M13.07-09, MSG-M11.04-08); the final stock and average are the same as if entered in order, except the ৳ difference posted to 5910 by that rule |
| Module disabled | `core.purchase` switched off while a purchase form is open | Online save returns `MODULE_DISABLED`; offline ops are held and sent after it is switched on again (BR-M25.01-06) |
| Permission removed | Data entry loses `core.purchase.purchase.create` while holding an unsent purchase | The op is rejected with `FORBIDDEN` and shown under Not sent on PG-A66; the owner may enter it again |
| Closed period | Lock date 30/11/2026; an online purchase dated 28/11/2026 | `PERIOD_LOCKED`; made offline, it posts on 01/12/2026 with `posted_late` and MSG-M13.11-01; stock movements keep 28/11/2026 |
| Mixed digits | Quantity "২", rate "১৪০০", memo "৪৭১" | 2.000, 1400.0000, memo stored as "471" (BR-TXT-03) |
| Very large values | 100 lines; or a line amount above ৳999,999,999,999.99 | 100 lines are accepted (about 103 ledger lines); a 101st is refused (FR-M11.01-16); the amount is refused with `core.validation.max` |

**10. API**

```
POST /businesses/{b}/vouchers                                     core.purchase.purchase.create
→ { "id": "0193f8…u01", "voucher_type": "purchase", "number": "PU-26-K7Q2-0001", "voucher_date": "2026-12-10",
    "party_id": "…p20", "discount_total": "0.00", "meta": { "supplier_memo_no": "471" },
    "lines": [
      { "line_kind": "item", "item_id": "…i40", "qty": "2.000", "unit_id": "…bag", "rate": "1400.0000", "stock_location_id": "…s01" },
      { "line_kind": "item", "item_id": "…i61", "qty": "2.000", "unit_id": "…litre", "rate": "500.0000", "stock_location_id": "…s01",
        "lot": { "id": "0193f8…l01", "lot_no": "MX-2611", "expiry_date": "2027-11-30" } },
      { "line_kind": "payment", "account_id": "…a1010", "amount": "2000.00" } ] }
← 201 { "id": "0193f8…u01", "status": "posted", "subtotal": "3800.00", "discount_total": "0.00", "total": "3800.00",
        "paid_total": "2000.00", "due_total": "1800.00", "flags": [], "supplier_balance": { "owed": "1800.00" },
        "lines": [ { "line_no": 1, "amount": "2800.00", "qty_base": "100.000", "unit_cost": "28.0000", "lot_id": null },
                   { "line_no": 2, "amount": "1000.00", "qty_base": "2.000", "unit_cost": "500.0000", "lot_id": "0193f8…l01", "lot_no": "MX-2611" },
                   { "line_no": 3, "amount": "2000.00" } ],
        "entry_id": "…e51", "version": 1 }
← 422 VALIDATION_FAILED { "fields": { "lines.0.amount": [ { "rule": "server_computed" } ] } }   when the client sends amounts
GET  /businesses/{b}/vouchers?filter[voucher_type]=purchase&filter[party_id]=…p20&filter[date_from]=2026-12-01&filter[date_to]=2026-12-31&limit=25&cursor=…
                                                                  core.purchase.purchase.view
← 200 { "items": [ { "id": "0193f8…u01", "number": "PU-26-K7Q2-0001", "voucher_date": "2026-12-10", "party": "জামাল",
                     "total": "3800.00", "paid_total": "2000.00", "due_total": "1800.00", "status": "posted", "flags": [] },
                   { "id": "0193f9…u02", "number": "PU-26-K7Q2-0002", "voucher_date": "2026-12-14", "party": "জামাল",
                     "total": "1350.00", "paid_total": "1350.00", "due_total": "0.00", "status": "posted", "flags": [] } ],
        "totals": { "total": "5150.00", "paid_total": "3350.00", "due_total": "1800.00" }, "next_cursor": null }
POST /businesses/{b}/vouchers/{id}/reverse                        core.purchase.purchase.reverse
→ { "reason": "ভুল দোকানের নামে লেখা হয়েছিল" }
← 409 INVALID_TRANSITION { "message_key": "core.purchase.purchase.has_return", "return_number": "PR-26-K7Q2-0001" }
← 409 INSUFFICIENT_STOCK { "item_id": "…i45", "stock_location_id": "…s01", "balance": "30.000", "requested": "50.000" }
POST /businesses/{b}/vouchers/{id}/correct                        core.purchase.purchase.reverse + core.purchase.purchase.create (online only)
→ { "reason": "ডিএপির দাম ভুল লেখা হয়েছিল", "new": { "id": "0193f9…u07", "voucher_date": "2026-12-16", "party_id": "…p20",
    "lines": [ { "line_kind": "item", "item_id": "…i45", "qty": "1.000", "unit_id": "…bag", "rate": "1050.0000", "stock_location_id": "…s01" } ] } }
← 201 { "reversed_id": "0193f9…u05", "created": { "id": "0193f9…u07", "number": "PU-26-SRV0-0001", "ref_voucher_id": "0193f9…u05", "total": "1050.00" } }
Errors: VALIDATION_FAILED (incl. rule `server_computed`), UNKNOWN_FIELD (a `meta` key not in field_definitions), VERSION_CONFLICT,
        INVALID_TRANSITION, INSUFFICIENT_STOCK, PERIOD_LOCKED, FORBIDDEN, MODULE_DISABLED, NOT_FOUND, ID_CONFLICT
```

Sync: entity `voucher`, types `purchase`, `supplier_payment`, `purchase_return`, actions `create` and `reverse`; a purchase op carries its lot blocks; "ঠিক করুন" is not a sync action (additions at the end of this part).

**11. Audit events:** `core.purchase.purchase.created` (number, supplier, total, due, flags), `core.purchase.purchase.reversed` (reason), `core.purchase.purchase.corrected` (old and new IDs, reason), `core.purchase.purchase.above_max_price` (item, rate, max). Postings are audited by the Ledger (M13.11) and movements by M09.02.

**12. AI:** Hook only. The AI entry (M36.02, MS4) may turn "জামালের দোকান থেকে ২ বস্তা ইউরিয়া ২৮০০ টাকা, ২০০০ দিলাম" into a draft of this form with `origin = 'ai'` and `ai_request_id`; the user checks the supplier, lines and payment and saves; the same validation and posting apply (FR-M13.11-18).

**13. Acceptance criteria**

AC-M11.01-01. Given ইউরিয়া 100.000 kg worth ৳2,700.00 and an item conversion 1 বস্তা = 50 kg, when রহিম saves PU-26-K7Q2-0001 on 10/12/2026 (2 বস্তা at ৳1,400.00, 2 litre ম্যালাথিয়ন at ৳500.00, ৳2,000.00 cash), then the voucher has total ৳3,800.00, paid ৳2,000.00 and due ৳1,800.00, the entry is Dr 1200 ৳2,800.00 and ৳1,000.00 / Cr 1010 ৳2,000.00 and Cr 2010 ৳1,800.00 with party জামাল, and জামাল's balance owed is ৳1,800.00.

AC-M11.01-02 (negative). Given a purchase with total ৳3,800.00, paid ৳2,000.00 and no supplier, when it is saved online, then MSG-M11.01-03 is returned and nothing is saved.

AC-M11.01-03. Given PU-26-K7Q2-0002 with lines ৳1,000.00 and ৳400.00, discount ৳50.00 and a van fare of ৳84.00 added to cost, when it is saved, then the stock lines post ৳1,024.29 and ৳409.71, the cost per kg is 20.4858 and 20.4855, and the entry totals ৳1,434.00 on each side.

AC-M11.01-04 (negative). Given 30 kg of a 50 kg ডিএপি purchase are still in stock, when the owner reverses that purchase online, then `INSUFFICIENT_STOCK` with MSG-M11.01-09 is returned and nothing changes; when the owner instead uses "ঠিক করুন" with the right rate, then the new purchase and the reversal post in one transaction and 30 kg worth ৳610.00 remain.

AC-M11.01-05 (offline). Given রহিম's phone is offline and the lock date is 30/11/2026, when a purchase dated 28/11/2026 syncs on 09/12/2026, then it posts on 01/12/2026 with `posted_late`, its stock movements are dated 28/11/2026, and the owner sees MSG-M13.11-01.

AC-M11.01-06. Given a catalogue maximum price of ৳27.00 per kg for ইউরিয়া (sample), when a purchase line pays ৳1,400.00 for 1 বস্তা (৳28.0000 per kg), then MSG-M11.01-05 is shown, the user can save, and the voucher carries the flag `above_max_price`.

AC-M11.01-07 (concurrency). Given the same memo "৪৭১" of জামাল for ৳3,800.00 on 10/12/2026 entered offline on two phones, when both sync, then both are posted and the second is flagged `possible_duplicate`.

AC-M11.01-08 (negative). Given PR-26-K7Q2-0001 exists for PU-26-K7Q2-0001 and is not reversed, when the owner reverses PU-26-K7Q2-0001, then `INVALID_TRANSITION` with MSG-M11.01-08 is returned.

AC-M11.01-09. Given a Data entry member, when the purchase form opens, then "যন্ত্র বা সম্পদ কেনা" is not offered, and an API call with an `account` line from that member returns `FORBIDDEN`.

---

### M11.02 · Supplier payment

**M11.02 · Supplier payment · MS3 · Core · M11 (`core.purchase`) · depends on M13.12, M13.11, M10.02, M13.02, M25.03 · tables `vouchers`, `voucher_lines`, `party_balances` · entity types voucher type `supplier_payment`**

**1. Description and user story**

A supplier payment records money paid to a supplier for goods bought earlier, or paid in advance for goods to come. It lowers what the business owes the supplier, or builds an advance. The quick entry "টাকা দিলাম" opens it. Because farmers pay many kinds of people, the form looks at the chosen person's balances: if the person is owed wages or is a lender, it offers the right entry instead (wage payment, M07.02; loan repayment, M13.05). When the supplier also owes the business money (for example he bought paddy on credit), part of the payment may be set off against that instead of paid in cash.

As a farmer, I want to pay the fertilizer shop what I owe and see that nothing is left, so that I do not pay twice. Example (sample): on 20/12/2026 রহিম pays জামাল ৳১,৫৫০.০০ by bKash; জামাল's balance becomes ৳০.০০ (BR-M11.02-02).

As a farmer, I want to pay the seed dealer in advance for potato seed so that the dealer keeps seed for me, and see the advance until the seed comes.

**2. Input fields** (PG-A44; quick entry "টাকা দিলাম", route `/vouchers/new/supplier_payment`; also "টাকা দিলাম" on the party ledger PG-A38; web PG-W14)

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `party_id` | কাকে দিলেন / Paid to | picker | Y | An active party of the business; a party without the role `supplier` gets it on save (FR-M11.02-09) | The party whose ledger is open | — | `vouchers.party_id` | Y |
| `voucher_date` | তারিখ / Date | date | Y | Not in the future; online: after the lock date | Today | — | `vouchers.voucher_date` | Y |
| `payments[].account_id` | কীভাবে দিলেন / Paid from | select | Y | An active payment account | 1010 নগদ টাকা | — | `voucher_lines.account_id` (line kind `payment`) | Y |
| `payments[].amount` | টাকা / Amount | money | Y | 0.01–999,999,999,999.99 | The balance owed ("পুরো বাকি"), if any | — | `voucher_lines.amount`; Σ = `vouchers.total` and `paid_total` | Y |
| `setoff_amount` | ওর কাছে পাওনা থেকে কাটা / Set off against what they owe | money | N | Shown only when the party has a receivable balance on 1100; 0.01 up to that balance (online) | — | — | A `payment` line on 1100 with `party_id` = the supplier (set-off line, M13.12) | Y |
| `notes` | নোট / Note | string | N | ≤ 500 characters | — | — | `vouchers.notes` | Y |
| `reason` | বাতিলের কারণ / Reason to reverse | string | Y on reverse | 10–250 characters | — | — | `vouchers.reversal_reason` | Y |

**3. Workflow and functional requirements**

1. The user picks the person. The form shows the balance on 2010 ("বাকি ৳…" or "অগ্রিম দেওয়া ৳…") and the last five purchases from this supplier with their dates and dues.
2. If the person has no balance on 2010 but is owed wages (2020) or has lent money (2100, 2110), the form shows MSG-M11.02-04 or MSG-M11.02-05 with a button to the right entry; the user may still continue as a supplier payment (an advance) [PROPOSED].
3. The amount defaults to the full balance owed. "আরেকভাবে দিলাম" adds a second account. If the party also owes the business (1100), "ওর কাছে পাওনা থেকে কাটা" appears.
4. If the amount is above the balance owed, MSG-M11.02-02 asks to confirm that the extra is an advance.
5. Save (offline allowed). The server builds the voucher (M13.12) and posts `supplier_payment.v1`.

FR-M11.02-01. A supplier payment shall be a `supplier_payment` voucher (prefix SP) with `party_id` required and `payment` lines only; `total` = `paid_total` = Σ payment lines, including set-off lines; `due_total` = 0.

FR-M11.02-02. It shall post `supplier_payment.v1`: Dr 2010 Payable with the supplier's `party_id`, `total` / Cr each payment line's account (BR-M11.02-01).

FR-M11.02-03. The form shall show the supplier's balance on 2010 from `party_balances` (synced `party_balance`), plus unsent entries of the phone, marked "আনুমানিক" while some are unsent.

FR-M11.02-04. A payment above the balance owed shall be allowed after MSG-M11.02-02 (online) and accepted through sync; the excess leaves a debit balance on 2010, shown as "অগ্রিম দেওয়া" on the supplier, the party list (M10.01) and the dues list (M13.04) [PROPOSED].

FR-M11.02-05. A later purchase on credit from the same supplier shall use up the advance through the balance on 2010, without a separate step (FR-M11.01-17).

FR-M11.02-06. A set-off line shall be allowed only for a party that has the role `customer` and a debit balance on 1100; online, its amount shall not exceed that balance (`VALIDATION_FAILED`, rule `set_off_above_balance` of M13.12, with MSG-M11.02-06); through sync it is accepted and flagged `set_off_over` (M13.12), and any credit balance it leaves on 1100 shows as "অগ্রিম পেয়েছি" (M12.02). It posts Cr 1100 with the same `party_id` (M13.12 set-off line) [PROPOSED].

FR-M11.02-07. When the chosen party has no balance on 2010 and is owed wages on 2020 or holds a loan on 2100 or 2110, the app shall offer the wage payment (M07.02) or the loan repayment (M13.05) with MSG-M11.02-04 or MSG-M11.02-05 before saving.

FR-M11.02-08. A supplier payment shall be reversed only by holders of `core.purchase.supplier_payment.reverse`, with a reason, dated by BR-POST-04 (M13.12); reversal works offline as a sync `reverse` op.

FR-M11.02-09. Saving a supplier payment to a party without the role `supplier` shall add the role (M10.04).

FR-M11.02-10. The supplier's history (party ledger, M10.02) shall list purchases, returns and payments in date order with the balance after each; PG-A44 links to it. Payments are not matched to particular purchases; they lower the running balance on 2010 (OI-110).

FR-M11.02-11. When the owner switches `core.purchase` off while suppliers are owed money, the confirmation of M31.03 shall list them with the amounts; the balances stay in the party ledger and can still be paid after the module is switched on again (OI-06) [PROPOSED].

FR-M11.02-12. Online, a payment dated on or before the lock date shall be refused with `PERIOD_LOCKED`; offline, it posts on the day after with `posted_late` (BR-POST-07, BR-POST-08).

**4. Business rules**

BR-M11.02-01. Posting rule `supplier_payment.v1` [PROPOSED-G4]:

| Line | Debit | Credit | Dimensions |
|---|---|---|---|
| The payment | 2010 Payable, `total` | — | `party_id` = the supplier |
| Each money payment line | — | Its payment account (1010, 1020…, 1030, 1031 or another), its amount | — |
| Set-off line | — | 1100 Receivable, its amount | `party_id` = the same party |

BR-M11.02-02. Paying what is owed (sample; SP-26-K7Q2-0001, 20/12/2026). জামাল's balance: PU-26-K7Q2-0001 left ৳1,800.00 (BR-M11.01-02); return PR-26-K7Q2-0001 of 12/12/2026 took ৳250.00 off (BR-M11.03-02); PU-26-K7Q2-0002 of 14/12/2026 was paid in full. Owed: ৳1,800.00 − ৳250.00 = ৳1,550.00. রহিম pays ৳1,550.00 from 1030 bKash: Dr 2010 ৳1,550.00 (জামাল) / Cr 1030 ৳1,550.00; debit total ৳1,550.00 = credit total ৳1,550.00. Balance after: ৳0.00 (MSG-M11.02-01 "এখন বাকি নেই").

BR-M11.02-03. Advance (what-if, not part of the storyline balances). With ৳0.00 owed, রহিম pays জামাল ৳500.00 in cash on 22/12/2026 for potato seed to be delivered later, confirming MSG-M11.02-02: Dr 2010 ৳500.00 (জামাল) / Cr 1010 ৳500.00; totals ৳500.00 each. জামাল shows "অগ্রিম দেওয়া ৳৫০০.০০". A purchase of seed for ৳1,200.00 on credit on 28/12/2026 then posts Cr 2010 ৳1,200.00, and জামাল shows "বাকি ৳৭০০.০০" (MSG-M11.01-14 told রহিম before saving).

BR-M11.02-04. Set-off (what-if, not part of the storyline balances). If জামাল had also bought 1 মণ paddy from রহিম on credit and owed ৳1,200.00 on 1100, রহিম could pay the ৳1,550.00 as ৳1,200.00 set off and ৳350.00 by bKash: Dr 2010 ৳1,550.00 (জামাল) / Cr 1100 ৳1,200.00 (জামাল) and Cr 1030 ৳350.00; debit total ৳1,550.00 = credit total ৳1,550.00. Both balances become ৳0.00. A set-off moves no money, so the cashbook (M13.02) shows only the ৳350.00.

BR-M11.02-05. Who is being paid [PROPOSED]. The quick entry "টাকা দিলাম" is a supplier payment. It is not used for wages (2020, M07.02), loan repayment (2100 or 2110, M13.05), expenses without a supplier bill (M13.03) or the owner's own drawing (M13.09); the routing hints of FR-M11.02-07 lead the user there. Example: picking জলিল, who is owed ৳600.00 wages and has no balance on 2010, shows MSG-M11.02-04 with "মজুরি দিন".

BR-M11.02-06. Charges of the payment channel (for example a bKash send-money fee) are not part of a supplier payment; they are recorded as an expense (M13.03) [PROPOSED].

**5. Ledger and stock effect**

| Event | Debit | Credit | Example (totals) |
|---|---|---|---|
| Payment of what is owed | 2010 (supplier) | Payment account | BR-M11.02-02: ৳1,550.00 = ৳1,550.00 |
| Advance | 2010 (supplier), leaving a debit balance | Payment account | BR-M11.02-03: ৳500.00 = ৳500.00 |
| Payment with set-off | 2010 (supplier) | 1100 (same party), payment account | BR-M11.02-04: ৳1,550.00 = ৳1,550.00 |
| Reversal | The original lines swapped | | ৳1,550.00 = ৳1,550.00 |

No stock effect.

**6. Status flow**

| From | To | Who | Condition | Side effects |
|---|---|---|---|---|
| (new) | `posted` | `core.purchase.supplier_payment.create` | Valid; online: after the lock date | Entry; supplier balance falls or an advance appears |
| `posted` | `reversed` | `core.purchase.supplier_payment.reverse` | Reason | Reversal entry; the balance owed rises again |

**7. Permissions** (§2.3 row "Purchase, supplier payment, return (M11)")

| Key | Label (BN / EN) | Owner | Manager | Data entry | Viewer |
|---|---|---|---|---|---|
| `core.purchase.supplier_payment.create` | বিক্রেতাকে টাকা দেওয়া / Pay suppliers | ✓ | ✓ | ✓ | — |
| `core.purchase.supplier_payment.reverse` | বিক্রেতাকে দেওয়া টাকা বাতিল / Reverse a supplier payment | ✓ | ✓ | — | — |

Viewing payments uses `core.purchase.purchase.view`; exporting uses `core.purchase.purchase.export`. `core.purchase.supplier_payment.create` is the existing key of Part 1 §4.2.

**8. Messages**

| ID | Key | Bangla | English |
|---|---|---|---|
| MSG-M11.02-01 | `core.purchase.supplier_payment.saved` | {supplier}-কে {amount} দেওয়া হলো; এখন {balance_text} | {amount} paid to {supplier}; now {balance_text} |
| MSG-M11.02-02 | `core.purchase.supplier_payment.more_than_owed` | {supplier}-এর বাকি {owed}। {extra} বেশি দিলে তা অগ্রিম হিসেবে থাকবে। দেবেন? | {owed} is owed to {supplier}. Paying {extra} more leaves it as an advance. Pay? |
| MSG-M11.02-03 | `core.purchase.supplier_payment.advance_balance` | {supplier}-কে অগ্রিম দেওয়া আছে {advance} | Advance paid to {supplier}: {advance} |
| MSG-M11.02-04 | `core.purchase.supplier_payment.worker_owed` | {name}-এর মজুরি বাকি আছে {owed}। মজুরি দিলে "মজুরি দিন" ব্যবহার করুন। | {name} is owed {owed} in wages. To pay wages, use "Pay wages". |
| MSG-M11.02-05 | `core.purchase.supplier_payment.lender_owed` | {name}-এর কাছ থেকে ঋণ বা দাদন নেওয়া আছে {owed}। শোধ করলে "ঋণ শোধ" ব্যবহার করুন। | You hold a loan or দাদন of {owed} from {name}. To repay it, use "Loan repayment". |
| MSG-M11.02-06 | `core.purchase.supplier_payment.setoff_too_much` | {name}-এর কাছে আপনার পাওনা {receivable}; এর বেশি কাটা যাবে না | {name} owes you {receivable}; you cannot set off more than that |
| MSG-M11.02-07 | `core.purchase.supplier_payment.reverse_confirm` | {number}: {supplier}-কে দেওয়া {amount} বাতিল করবেন? টাকাটা আবার দেনা হিসেবে উঠবে। কারণ লিখুন। | {number}: reverse the {amount} paid to {supplier}? It will show as owed again. Give a reason. |
| MSG-M11.02-08 | `core.purchase.supplier_payment.nothing_owed` | {supplier}-এর কাছে এখন কোনো বাকি নেই। দিলে পুরোটা অগ্রিম হবে। | Nothing is owed to {supplier} now. The whole amount will be an advance. |

Also used: MSG-M25.03-01, MSG-M13.11-01, `core.validation.required`, `core.validation.max`.

**9. Edge cases**

| Category | Case | Expected behaviour |
|---|---|---|
| Empty data | No party chosen | `core.validation.required` on the party |
| Empty data | Party with no balance at all | MSG-M11.02-08; the payment is an advance if saved |
| Duplicates | রহিম and সেলিম each pay জামাল ৳1,550.00 on 20/12/2026, both offline | Both posted (each may be a real handover); the second is flagged `possible_duplicate` (M25.03) and জামাল shows "অগ্রিম দেওয়া ৳১,৫৫০.০০" until one is reversed |
| Deleting a referenced record | A payment arrives through sync for a supplier archived meanwhile | Accepted; the supplier stays archived and shows the advance or the reduced balance |
| Cancellation | Reverse SP-26-K7Q2-0001 | MSG-M11.02-07; জামাল is owed ৳1,550.00 again |
| Concurrency | Owner and manager pay জামাল ৳1,550.00 online at the same moment with ৳1,550.00 owed | The balance is read under a row lock on the supplier's `party_balances` row; the second sees ৳0.00 owed and gets MSG-M11.02-02; saving it makes an advance only if confirmed |
| 7 days offline | 3 payments and 4 purchases for one supplier made offline in a week, one payment before the purchase it pays | All posted in order made; the early payment shows as an advance until the purchase arrives; the final balance is right |
| Module disabled | `core.purchase` off | Online `MODULE_DISABLED`; offline ops held (BR-M25.01-06); balances stay in the party ledger (FR-M11.02-11) |
| Permission removed | Data entry loses `core.purchase.supplier_payment.create` with an unsent payment | Rejected with `FORBIDDEN` at sync, shown under Not sent on PG-A66 |
| Closed period | Lock date 30/11/2026; offline payment dated 29/11/2026 arrives on 09/12/2026 | Posted on 01/12/2026 with `posted_late`; online with that date: `PERIOD_LOCKED` |
| Mixed digits | Amount "১,৫৫০" | 1550.00 |
| Very large values | Amount ৳999,999,999,999.99 | Accepted within the money type; one cent more is refused with `core.validation.max` |

**10. API**

```
POST /businesses/{b}/vouchers                                     core.purchase.supplier_payment.create
→ { "id": "0193fa…s01", "voucher_type": "supplier_payment", "number": "SP-26-K7Q2-0001", "voucher_date": "2026-12-20",
    "party_id": "…p20", "notes": "বিকাশে",
    "lines": [ { "line_kind": "payment", "account_id": "…a1030", "amount": "1550.00" } ] }
← 201 { "id": "0193fa…s01", "status": "posted", "total": "1550.00", "paid_total": "1550.00",
        "supplier_balance": { "owed": "0.00", "advance": "0.00" }, "flags": [], "version": 1 }
Set-off (BR-M11.02-04): "lines": [ { "line_kind": "payment", "account_id": "…a1100", "party_id": "…p20", "amount": "1200.00" },
                                   { "line_kind": "payment", "account_id": "…a1030", "amount": "350.00" } ]
GET  /businesses/{b}/parties/{id}/ledger?limit=25&cursor=…         core.party.ledger.view (M10.02)
POST /businesses/{b}/vouchers/{id}/reverse                        core.purchase.supplier_payment.reverse
→ { "reason": "একই টাকা দুবার লেখা হয়েছিল" }
Errors: VALIDATION_FAILED, VERSION_CONFLICT, INVALID_TRANSITION (already reversed), PERIOD_LOCKED, FORBIDDEN, MODULE_DISABLED, NOT_FOUND
```

**11. Audit events:** `core.purchase.supplier_payment.created` (supplier, amount, set-off amount, advance created), `core.purchase.supplier_payment.reversed` (reason).

**12. AI:** Hook only. "জামালকে বিকাশে ১৫৫০ দিলাম" may become a draft of this form (M36.02, MS4); the user confirms. Supplier payment is a draft type [PROPOSED] pending OI-151, and a draft never carries the 1100 set-off line (BR-M36.02-14).

**13. Acceptance criteria**

AC-M11.02-01. Given জামাল is owed ৳1,550.00, when রহিম pays ৳1,550.00 by bKash on 20/12/2026, then SP-26-K7Q2-0001 posts Dr 2010 ৳1,550.00 (জামাল) / Cr 1030 ৳1,550.00 and জামাল's balance is ৳0.00.

AC-M11.02-02. Given জামাল is owed ৳0.00, when রহিম pays ৳500.00 cash and confirms MSG-M11.02-02, then Dr 2010 ৳500.00 / Cr 1010 ৳500.00 is posted and জামাল shows "অগ্রিম দেওয়া ৳৫০০.০০"; a later credit purchase of ৳1,200.00 leaves ৳700.00 owed.

AC-M11.02-03 (negative). Given জামাল owes the business ৳1,200.00 on 1100, when a set-off of ৳1,500.00 is entered online, then MSG-M11.02-06 is returned and nothing is saved.

AC-M11.02-04 (concurrency). Given ৳1,550.00 is owed to জামাল, when owner and manager pay ৳1,550.00 online at the same moment, then one posts, the other sees ৳0.00 owed and gets MSG-M11.02-02, and no advance arises unless that user confirms.

AC-M11.02-05. Given জলিল is owed ৳600.00 wages and has no balance on 2010, when he is picked on "টাকা দিলাম", then MSG-M11.02-04 with "মজুরি দিন" is shown before saving.

AC-M11.02-06 (offline). Given two phones offline each pay জামাল ৳1,550.00 on 20/12/2026, when both sync, then both are posted, the second is flagged `possible_duplicate`, and জামাল shows an advance of ৳1,550.00.

---

### M11.03 · Purchase return

**M11.03 · Purchase return · MS3 · Core · M11 (`core.purchase`) · depends on M11.01, M11.04, M13.12, M13.11, M13.07, M09.02, M09.03 · tables `vouchers` (`ref_voucher_id`), `voucher_lines`, `stock_movements`, `item_costs`, `lots`, `party_balances` · entity types voucher type `purchase_return`**

**1. Description and user story**

A purchase return sends goods back to the supplier: a leaking bottle, a torn bag, the wrong product. It is always made against the original purchase, so the app knows the price paid and how much can still be returned. The supplier either takes the value off what is owed, or gives money back, or both. The goods leave stock at the price that was paid for them.

As a farmer, I want to return a leaking bottle of pesticide to the shop and have it taken off what I owe, so that I do not pay for it. Example (sample): on 12/12/2026 রহিম returns one 500 ml bottle of ম্যালাথিয়ন from PU-26-K7Q2-0001; ৳২৫০.০০ comes off what he owes জামাল (BR-M11.03-02).

**2. Input fields** (PG-A45, opened from the purchase detail "ফেরত দিন"; web PG-W14)

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `ref_voucher_id` | কোন কেনার মাল / Original purchase | picker | Y | A `posted` purchase of the business with at least one returnable stocked line | The purchase it was opened from | — | `vouchers.ref_voucher_id` | Y |
| `voucher_date` | তারিখ / Date | date | Y | On or after the original date; not in the future; online: after the lock date | Today | — | `vouchers.voucher_date` | Y |
| `lines[].ref_line_id` | কোন সারি / Original line | fixed | Y | A stocked item line of the original | — | — | `voucher_lines.ref_line_id` (new column), with the original line's `item_id`, `unit_id`, `factor` and `lot_id` copied | Y |
| `lines[].qty` | কত ফেরত / Quantity returned | quantity | Y | 0.001 up to the returnable quantity (BR-M11.03-01) | — | — | `voucher_lines.qty` (same unit as the original line), `qty_base` | Y |
| `lines[].stock_location_id` | কোন গুদাম থেকে / From store | picker | Y | Active store; holds the item (and lot) online | The original line's store | — | `voucher_lines.stock_location_id` | Y |
| `settle_due` | বাকি থেকে কাটুন / Take off what I owe | money | N | 0.00 to the return value; needs a supplier | min(return value, balance owed) | — | Part of the return value not refunded: `vouchers.due_total` | Y |
| `refunds[].account_id`, `refunds[].amount` | টাকা ফেরত পেলাম / Money back | payment lines | N | Active payment account; Σ = return value − `settle_due` | — | — | `voucher_lines` (kind `payment`); Σ = `paid_total` | Y |
| `reason` | কেন ফেরত / Why returned | string | Y | 5–200 characters | — | — | `vouchers.notes` | Y |

The party is the original's party (Part 1 "As original"); it is not chosen.

**3. Workflow and functional requirements**

1. On the purchase detail, "ফেরত দিন" lists the stocked lines with "কেনা", "আগে ফেরত" and "ফেরত দেওয়া যাবে".
2. The user enters quantities; the screen shows each line's return value and the total.
3. The user chooses how the supplier settles: "বাকি থেকে কাটুন" (default up to the balance owed) and/or "টাকা ফেরত পেলাম" with an account.
4. Save (offline allowed). The server checks the returnable quantity again, builds the voucher (M13.12), moves the stock out (`purchase_return_out`) and posts `purchase_return.v1`.

FR-M11.03-01. A purchase return shall be a `purchase_return` voucher (prefix PR) with `ref_voucher_id` = a posted purchase of the same business, `party_id` = that purchase's party, `item` lines that each point to a stocked item line of the original through `voucher_lines.ref_line_id`, and optional `payment` lines (refund).

FR-M11.03-02. The return value of a line shall be round₂(N₀ × q ÷ Q₀), where N₀ is the original line's net amount (`amount − discount_share`, before added charges), Q₀ its `qty_base` and q the returned `qty_base`; `subtotal` = `total` = Σ return values; `paid_total` = Σ refund lines; `due_total` = `total` − `paid_total` = the part taken off the balance owed (BR-M11.03-02).

FR-M11.03-03. Online, the returned quantity of a line plus the quantities of earlier unreversed returns of that line shall not exceed Q₀ (MSG-M11.03-02). Through sync, an excess shall be accepted (the goods may really have gone back) and the voucher flagged `over_returned` with MSG-M11.03-03 to the owner [PROPOSED].

FR-M11.03-04. A purchase without a supplier shall be settled only by refund lines (MSG-M11.03-06); with a supplier, `due_total` may exceed the balance owed, and the excess leaves "অগ্রিম দেওয়া" on 2010 until it is refunded or used by a purchase.

FR-M11.03-05. Each line shall move stock out as `purchase_return_out` from the chosen store and the original line's lot, valued at its return value (unit cost round₄(value ÷ q)) [PROPOSED-G4]. Online, a store or lot that would go below zero refuses the return with `INSUFFICIENT_STOCK`; through sync it is accepted and flagged `shortage` (FR-M09.02-04).

FR-M11.03-06. After the movement, if the item's quantity on hand is zero and its value is not, or its value is below zero while quantity remains, the remaining value shall be cleared to 5910 in the same entry (BR-M11.03-03) [PROPOSED-G4].

FR-M11.03-07. Only stocked item lines shall be returnable; non-stock, fixed-asset and charge lines are corrected by reversing the purchase (MSG-M11.03-09). Charges added to cost stay with the stock that remains.

FR-M11.03-08. A return shall not be made against a reversed purchase (MSG-M11.03-05). A purchase with an unreversed return cannot be reversed (FR-M11.01-11).

FR-M11.03-09. A return shall be reversed only as a whole, by holders of `core.purchase.return.reverse`, with a reason, dated by BR-POST-04 (M13.12); its movements bring the goods back into the same store and lot at their original unit costs (BR-M13.07-10), so the reversal never fails for lack of stock; a second reversal returns `INVALID_TRANSITION`.

FR-M11.03-10. Online, a return dated on or before the lock date shall be refused with `PERIOD_LOCKED`; made offline, it posts on the day after with `posted_late`.

**4. Business rules**

BR-M11.03-01. Returnable quantity of an original line = Q₀ − Σ `qty_base` of the unreversed return lines that point to it. The return uses the original line's unit, so "২ লিটার কেনা, ০.৫ লিটার আগে ফেরত, ১.৫ লিটার দেওয়া যাবে".

BR-M11.03-02. Return against the balance owed (sample; PR-26-K7Q2-0001, 12/12/2026, made on K7Q2). Original PU-26-K7Q2-0001 line 2: ম্যালাথিয়ন 2.000 litre, net ৳1,000.00, lot MX-2611. Returned 0.500 litre (one leaking 500 ml bottle). Value = round₂(1,000.00 × 0.500 ÷ 2.000) = ৳250.00. Settled: "বাকি থেকে কাটুন" ৳250.00, no refund; `total` ৳250.00, `paid_total` ৳0.00, `due_total` ৳250.00.

| # | Account | Debit | Credit | party_id |
|---|---|---|---|---|
| 1 | 2010 দেনা / Payable | 250.00 | | জামাল |
| 2 | 1200 উপকরণ মজুদ / Input stock (ম্যালাথিয়ন ০.৫ লিটার ফেরত) | | 250.00 | — |
| | **Total** | **250.00** | **250.00** | |

Stock: `purchase_return_out` −0.500 litre from "বাড়ি", lot MX-2611, unit cost 500.0000, −৳250.00 → ম্যালাথিয়ন 1.500 litre worth ৳750.00 (average 500.0000). জামাল's balance owed: ৳1,800.00 − ৳250.00 = ৳1,550.00.

BR-M11.03-03. Residual value cleared (what-if, not part of the storyline balances) [PROPOSED-G4]. টিএসপি (does not track lots): PU-A 10 kg at 30.0000 (৳300.00), PU-B 10 kg at 36.0000 (৳360.00) → 20 kg, ৳660.00, average 33.0000. 10 kg are used at 33.0000 = ৳330.00 → 10 kg, ৳330.00. All 10 kg of PU-A are returned at their value ৳300.00 (refund in cash): the quantity becomes 0 with ৳30.00 left, which is cleared: Dr 1010 ৳300.00 / Cr 1200 ৳300.00, and Dr 5910 ৳30.00 / Cr 1200 ৳30.00, in one entry; debit total ৳330.00 = credit total ৳330.00. The item ends with 0 kg and ৳0.00. MSG-M11.03-07 tells the user.

BR-M11.03-04. Return of a discounted line (what-if, not part of the storyline balances; জিপসাম 20 kg worth ৳409.71, all from PU-26-K7Q2-0002, BR-M11.01-04): 5 kg of জিপসাম returned for refund. Value = round₂(385.71 × 5 ÷ 20) = ৳96.43 (the discount is shared; the van fare is not refunded by the shop). Entry Dr 1010 ৳96.43 / Cr 1200 ৳96.43; totals ৳96.43 each. Stock: 15 kg worth ৳409.71 − ৳96.43 = ৳313.28 (average 20.8853); the van fare share of the returned 5 kg stays with the 15 kg [OI-107].

BR-M11.03-05. Mixed settlement (what-if, not part of the storyline balances): a return worth ৳800.00 against a supplier owed ৳500.00, with ৳300.00 given back in cash: `due_total` ৳500.00, `paid_total` ৳300.00: Dr 2010 ৳500.00, Dr 1010 ৳300.00 / Cr 1200 ৳800.00; totals ৳800.00 each.

**5. Ledger and stock effect**

| Event | Debit | Credit | Example (totals) |
|---|---|---|---|
| Return taken off the balance owed | 2010 (supplier) | Stock account by item type | BR-M11.03-02: ৳250.00 = ৳250.00 |
| Return with refund | Payment account | Stock account | BR-M11.03-04: ৳96.43 = ৳96.43 |
| Residual cleared | 5910 (or Cr 5910 when negative) | Stock account (or Dr) | BR-M11.03-03: ৳330.00 = ৳330.00 |
| Reversal of a return | The original lines swapped; movements back at the original unit costs | | ৳250.00 = ৳250.00 |

**6. Status flow**

| From | To | Who | Condition | Side effects |
|---|---|---|---|---|
| (new) | `posted` | `core.purchase.return.create` | Original `posted`; quantities within returnable (online) | Stock out, entry; the original cannot be reversed while this stands |
| `posted` | `reversed` | `core.purchase.return.reverse` | Reason | Stock back at original unit costs; returnable quantity restored |

**7. Permissions**

| Key | Label (BN / EN) | Owner | Manager | Data entry | Viewer |
|---|---|---|---|---|---|
| `core.purchase.return.create` | কেনা মাল ফেরত দেওয়া / Return goods to a supplier | ✓ | ✓ | — | — |
| `core.purchase.return.reverse` | কেনা-ফেরত বাতিল / Reverse a purchase return | ✓ | ✓ | — | — |

Part 1 §4.3 gives PG-A45 to Owner and Manager only. A return undoes part of a posted purchase, as a reversal does, so it follows R on the §2.3 row rather than C [PROPOSED]; Data entry asks the owner or manager.

**8. Messages**

| ID | Key | Bangla | English |
|---|---|---|---|
| MSG-M11.03-01 | `core.purchase.return.saved` | ফেরত {number} লেখা হলো: {amount}; {settle_text} | Return {number} saved: {amount}; {settle_text} |
| MSG-M11.03-02 | `core.purchase.return.more_than_returnable` | "{item}" সর্বোচ্চ {qty} ফেরত দেওয়া যায় (কেনা {bought}, আগে ফেরত {returned}) | At most {qty} of "{item}" can be returned (bought {bought}, already returned {returned}) |
| MSG-M11.03-03 | `core.purchase.return.over_returned` | {number}-এ কেনার চেয়ে বেশি মাল ফেরত লেখা হয়েছে। একই ফেরত দুটি ফোনে লেখা হয়েছে কিনা দেখুন। | {number} returns more than was bought. Check whether the same return was entered on two phones. |
| MSG-M11.03-04 | `core.purchase.return.refund_too_much` | ফেরত টাকা ({refund}) ফেরত মালের দামের ({amount}) চেয়ে বেশি হতে পারে না | The money back ({refund}) cannot be more than the value of the goods returned ({amount}) |
| MSG-M11.03-05 | `core.purchase.return.original_reversed` | মূল কেনা {number} বাতিল হয়ে গেছে, তাই এর মাল ফেরত লেখা যাবে না | The original purchase {number} has been reversed, so no return can be recorded against it |
| MSG-M11.03-06 | `core.purchase.return.refund_only` | এই কেনায় বিক্রেতার নাম নেই, তাই শুধু টাকা ফেরত নেওয়া যায় | This purchase has no supplier, so only money back is possible |
| MSG-M11.03-07 | `core.purchase.return.residual_cleared` | "{item}" মজুদে আর নেই; এর হিসাবে থাকা {amount} মজুদ মেলানো খাতে গেল | "{item}" is no longer in stock; the {amount} left in its value went to stock count difference |
| MSG-M11.03-08 | `core.purchase.return.reverse_confirm` | ফেরত {number} বাতিল করবেন? মাল আবার মজুদে আসবে, আর {supplier}-এর হিসাব আগের মতো হবে। কারণ লিখুন। | Reverse return {number}? The goods come back into stock and {supplier}'s account goes back as before. Give a reason. |
| MSG-M11.03-09 | `core.purchase.return.only_stocked` | শুধু মজুদের পণ্য ফেরত দেওয়া যায়; অন্য সারি ভুল হলে পুরো কেনাটি বাতিল করুন | Only stocked items can be returned; if another line is wrong, reverse the whole purchase |

**9. Edge cases**

| Category | Case | Expected behaviour |
|---|---|---|
| Empty data | All quantities left at 0 | `core.validation.required` on at least one quantity; nothing saved |
| Duplicates | The same leaking bottle returned on two phones offline | Both arrive; the second exceeds nothing (0.5 + 0.5 ≤ 2.0) and is flagged `possible_duplicate` (M25.03); if it had exceeded, `over_returned` (FR-M11.03-03) |
| Deleting a referenced record | The original purchase is reversed while a return made offline is unsent | The return arrives against a reversed purchase: accepted (the goods went back), flagged `over_returned` and shown to the owner, who reverses it or enters a purchase again |
| Cancellation | Reverse PR-26-K7Q2-0001 | MSG-M11.03-08; ম্যালাথিয়ন 2.000 litre in stock again at 500.0000; জামাল owed ৳1,800.00 again (if not yet paid) |
| Concurrency | Owner returns 1.5 litre on the web while the manager online returns 1.0 litre of the same 2.0-litre line | The original line is locked while the returnable quantity is read; the second gets MSG-M11.03-02 (0.5 left) |
| 7 days offline | A return made offline before the goods it returns were synced as bought | The phone orders ops; the purchase op goes first (order safety, §3.0.6); the return then succeeds |
| Module disabled | `core.purchase` off | Online `MODULE_DISABLED`; offline op held |
| Permission removed | Manager loses `core.purchase.return.create` with an unsent return | `FORBIDDEN` at sync; shown under Not sent |
| Closed period | Original dated 25/11/2026, lock date 30/11/2026, return on 05/12/2026 | Allowed (the return's own date is after the lock date); the original stays untouched |
| Mixed digits | Quantity "০.৫" | 0.500 |
| Very large values | Returnable 99,999,999,999.999 base units | Accepted within the quantity type; the value is computed by FR-M11.03-02 and stays within money limits because it cannot exceed N₀ |

**10. API**

```
GET  /businesses/{b}/vouchers/{id}/returnable                     core.purchase.return.create
← 200 { "voucher_id": "0193f8…u01", "number": "PU-26-K7Q2-0001", "party": { "id": "…p20", "name": "জামাল" }, "balance_owed": "1800.00",
        "lines": [ { "line_id": "0193f8…ul2", "line_no": 2, "item_id": "…i61", "unit": "লিটার", "qty_bought": "2.000", "qty_returned": "0.000",
                     "qty_returnable": "2.000", "net_amount": "1000.00", "lot_no": "MX-2611" } ] }
POST /businesses/{b}/vouchers                                     core.purchase.return.create
→ { "id": "0193f8…r01", "voucher_type": "purchase_return", "number": "PR-26-K7Q2-0001", "voucher_date": "2026-12-12",
    "ref_voucher_id": "0193f8…u01", "notes": "বোতল ফুটো",
    "lines": [ { "line_kind": "item", "ref_line_id": "0193f8…ul2", "qty": "0.500", "stock_location_id": "…s01" } ] }
← 201 { "id": "0193f8…r01", "status": "posted", "total": "250.00", "paid_total": "0.00", "due_total": "250.00",
        "supplier_balance": { "owed": "1550.00" }, "flags": [], "version": 1 }
POST /businesses/{b}/vouchers/{id}/reverse                        core.purchase.return.reverse
Errors: VALIDATION_FAILED (rule `return_exceeds`, `server_computed`), INVALID_TRANSITION (original reversed), INSUFFICIENT_STOCK, PERIOD_LOCKED, FORBIDDEN, MODULE_DISABLED, NOT_FOUND
```

**11. Audit events:** `core.purchase.return.created` (original, lines, value, settlement), `core.purchase.return.reversed` (reason), `core.purchase.return.over_returned` (flag raised at sync).

**12. AI:** Hook only. Not drafted in R1: a return needs the original voucher, which the user must pick. A spoken "জামালকে আধা লিটার ওষুধ ফেরত দিলাম" is answered `failed` with `unsupported_type` and kind `return` (M36.02, MS4; FR-M36.02-25). Returns are a candidate for a later release in OI-151.

**13. Acceptance criteria**

AC-M11.03-01. Given PU-26-K7Q2-0001 line 2 (2.000 litre, net ৳1,000.00, lot MX-2611) and জামাল owed ৳1,800.00, when 0.500 litre is returned on 12/12/2026 against the balance, then PR-26-K7Q2-0001 posts Dr 2010 ৳250.00 (জামাল) / Cr 1200 ৳250.00, lot MX-2611 holds 1.500 litre, and জামাল is owed ৳1,550.00.

AC-M11.03-02 (negative). Given 0.500 litre of that line was already returned, when 1.600 litre more is returned online, then MSG-M11.03-02 ("সর্বোচ্চ ১.৫") is returned and nothing is saved.

AC-M11.03-03. Given টিএসপি with 10 kg worth ৳330.00 left and PU-A's 10 kg at ৳300.00, when they are returned for cash, then the entry is Dr 1010 ৳300.00, Dr 5910 ৳30.00 / Cr 1200 ৳330.00, and the item ends with 0 kg and ৳0.00.

AC-M11.03-04 (offline). Given two phones offline each return 1.200 litre of the same 2.000-litre line, when both sync, then both are posted, the second is flagged `over_returned`, and the owner sees MSG-M11.03-03.

AC-M11.03-05 (negative). Given a cash purchase with no supplier, when the user chooses "বাকি থেকে কাটুন", then MSG-M11.03-06 is shown and only a refund can be saved.

---

### M11.04 · Automatic stock-in

**M11.04 · Automatic stock-in · MS3 · Core · M11 (`core.purchase`) · depends on M11.01, M09.01, M09.02, M09.03, M13.07, M04.03, M25.05 · tables `stock_movements`, `stock_balances`, `item_costs`, `lots`, `voucher_lines` · entity types voucher type `purchase` (lines), sync entity `lot` (M09.03)**

**1. Description and user story**

When a purchase is saved, its goods enter stock without a second entry: each stocked line becomes a `purchase_in` movement into the chosen store, at what the goods really cost after the discount and the added charges. Items that keep lots (produce, and inputs with an expiry date such as pesticide and seed) get a lot: the supplier's batch number when the bag or bottle has one, otherwise a number from the app. The average cost of the item is updated at once (M13.07), so the next use on a crop or the next sale is costed right.

As a farmer, I want the fertilizer I bought to show in my stock at home straight away, at what it cost me, so that I can use it on the potato field the same week. Example (sample): after PU-26-K7Q2-0001, ইউরিয়া at "বাড়ি" shows "২০০ কেজি, গড় দাম ৳২৭.৫০" (BR-M11.04-02).

As a farmer, I want the batch and expiry of a pesticide bottle kept, so that I use the oldest bottle first and know when one goes out of date.

**2. Input fields** (part of PG-A43; per stocked line)

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `stock_location_id` | গুদাম / Store | picker | Y | Active store of the business (M09.01); through sync an archived store is accepted (FR-M11.04-09) | The header store, else the main store "বাড়ি" | — | `voucher_lines.stock_location_id`; `stock_movements.stock_location_id` | Y |
| `lot.id` | — | uuid | Y for lot items | Client UUID made when the line is added (FR-M25.03-03) | — | — | `lots.id` | Y |
| `lot.lot_no` | ব্যাচ নম্বর / Batch no. | text | N | ≤ 30 characters; letters, digits, "-" and "/"; Bangla digits converted (BR-TXT-03); upper case | — | Business (FR-M11.04-05) | `lots.lot_no` | Y |
| `lot.expiry_date` | মেয়াদ শেষ / Expiry date | date | Y for items with `track_expiry` | On or after the purchase date (Part 1 CHECK on `lots`) | — | — | `lots.expiry_date` | Y |

**3. Workflow and functional requirements**

1. The user picks the store for the purchase (header) or for one line.
2. For an item that tracks lots, the line shows "ব্যাচ নম্বর" (optional) and, for an item with expiry, "মেয়াদ শেষ" (required). An expiry within `purchase.expiry_warn_days` of the purchase date shows MSG-M11.04-04.
3. On the phone, saving writes the local stock effect (balances marked "আনুমানিক", MSG-M09.01-09) and the lot rows with client IDs.
4. On the server, in the purchase transaction: lots are created or joined (FR-M11.04-05), `StockService` writes one `purchase_in` movement per stocked line, updates `stock_balances` and `item_costs` under row locks, and revalues any shortage (BR-M13.07-09).

FR-M11.04-01. Every stocked item line (`items.track_stock` = true) of a posted purchase shall produce exactly one `purchase_in` movement with `qty_base` = the line's `qty_base`, the line's store and lot, `voucher_id`, `voucher_line_id` and `occurred_on` = the voucher date; lines of non-stock items produce none.

FR-M11.04-02. The movement's `total_cost` shall be the line's stock cost (net amount + added charge share, BR-M11.01-01) exactly, and its `unit_cost` = round₄(`total_cost` ÷ `qty_base`); `item_costs.value_on_hand` rises by `total_cost` [PROPOSED-G4].

FR-M11.04-03. The moving average shall be recomputed after each movement in server processing order (FR-M13.07-01, FR-M13.07-02); an in-movement arriving while the item is at or below zero shall revalue the shortage (BR-M13.07-09) and show MSG-M11.04-08.

FR-M11.04-04. For an item with `track_lots`, each line shall carry one lot; two batches of the same item are two lines. A line of an item without `track_lots` shall carry no lot.

FR-M11.04-05. Lot number [PROPOSED]: with a batch number, `lot_no` = the normalized batch number; if a lot of the same item with that `lot_no` and the same `expiry_date` already exists, the line joins it (MSG-M11.04-05); if the number is used by any other lot of the business, the server appends "-2" (then "-3", …) and the pull returns the final number (MSG-M11.04-06). Without a batch number, `lot_no` = the next number of the device's LT series (`LT-26-K7Q2-0031`, §3.0.10; the web uses SRV0).

FR-M11.04-06. A new lot shall have `source_type` = `purchase`, `source_id` = the voucher, `lot_date` = the voucher date, `expiry_date` as entered, `operation_id` empty and `status` `open` (M09.03).

FR-M11.04-07. An item with `track_expiry` shall need an expiry date on every purchase line; a date before the purchase date shall be refused (MSG-M11.04-03), on the phone and the server.

FR-M11.04-08. Reversing a purchase shall write `reversal` movements at the original unit costs (BR-M13.07-10); a lot from which nothing was taken becomes `void`, and any other lot left at zero `depleted` (FR-M09.03-11).

FR-M11.04-09. A purchase made offline into a store archived in the meantime shall be accepted; the store shows on the stock list with its balance and MSG-M11.04-07 until the stock is moved and the store archived again [PROPOSED].

FR-M11.04-10. After the stock-in, the low-stock state of each item shall be re-checked (M09.04), so an item that was below its level stops showing as low.

FR-M11.04-11. A crop item bought (for example paddy bought to keep or to sell) shall enter 1210 at its cost with a purchase lot that has no `operation_id`; selling it later gives trading profit for the business, not crop profit for any cycle.

FR-M11.04-12. The stock list and item detail (PG-A31, M09.02 history) shall show the purchase movement with the voucher number and supplier.

**4. Business rules**

BR-M11.04-01. Stock cost of a line = round₂(qty × rate) − `discount_share` + added charge share. Examples: PU-26-K7Q2-0001 line 1: ৳2,800.00 − ৳0.00 + ৳0.00 = ৳2,800.00, 100.000 kg, unit cost 28.0000; PU-26-K7Q2-0002 এমওপি: ৳1,000.00 − ৳35.71 + ৳60.00 = ৳1,024.29, 50.000 kg, unit cost 20.4858 (BR-M11.01-04).

BR-M11.04-02. Average after PU-26-K7Q2-0001 (sample): ইউরিয়া before: 100.000 kg worth ৳2,700.00 (opening of 01/12/2026, M09.01) at 27.0000. In: +100.000 kg at 28.0000 = ৳2,800.00. After: 200.000 kg worth ৳5,500.00, average round₄(5,500.00 ÷ 200.000) = 27.5000. The input use of 15/12/2026 (M06.03) is costed at this average.

| Item | Store | movement_type | qty_base | unit_cost | total_cost | lot |
|---|---|---|---|---|---|---|
| ইউরিয়া | বাড়ি | `purchase_in` | +100.000 | 28.0000 | +2,800.00 | — |
| ম্যালাথিয়ন (sample) | বাড়ি | `purchase_in` | +2.000 | 500.0000 | +1,000.00 | MX-2611 |

BR-M11.04-03. Purchase lot (sample): ম্যালাথিয়ন has `track_lots` and `track_expiry` on (M09.03). Line 2 of PU-26-K7Q2-0001 creates lot MX-2611: item ম্যালাথিয়ন, `source_type` `purchase`, `lot_date` 10/12/2026, `expiry_date` 30/11/2027, status `open`, balance 2.000 litre in "বাড়ি". PG-A34 shows "MX-2611 · ম্যালাথিয়ন · কেনা ১০/১২/২০২৬ · মেয়াদ ৩০/১১/২০২৭ · ২ লিটার".

BR-M11.04-04. Same batch again (what-if, not part of the storyline balances). A later purchase of ম্যালাথিয়ন with batch "mx-2611" and expiry 30/11/2027 joins lot MX-2611 (same item, number and expiry). With expiry 31/12/2027 it becomes lot MX-2611-2. A bag of potato seed with batch "MX-2611" (another item) also becomes MX-2611-2 (or -3 if -2 is taken).

BR-M11.04-05. Lot without a batch number (what-if, not part of the storyline balances): 10 মণ (400.000 kg) of ব্রি ধান ২৮ bought from a neighbour on 18/12/2026 at ৳1,150.00 per মণ = ৳11,500.00 goes to 1210 at 28.7500 per kg with lot LT-26-K7Q2-0031 (sample number from the phone's series), no crop cycle (FR-M11.04-11).

BR-M11.04-06. Shortage filled (what-if, not part of the storyline balances; BR-M13.07-09 applied): if ইউরিয়া had stood at −5.000 kg worth −৳135.00 (27.0000) after an offline use, a purchase of 100.000 kg at 28.0000 (৳2,800.00) would refill the 5 kg at 28.0000: D = round₂(5 × 28.0000) − 135.00 = ৳5.00 → Dr 5910 ৳5.00 / Cr 1200 ৳5.00 (totals ৳5.00 each). The item ends with 95.000 kg worth −৳135.00 + ৳2,800.00 − ৳5.00 = ৳2,660.00, average 28.0000 (MSG-M11.04-08).

BR-M11.04-07. Units: the movement's `qty_entered`, `unit_id` and `factor` are the line's; `factor` is copied at entry, so a later change of the item's বস্তা size does not change past movements (BR-UNIT-01).

**5. Ledger and stock effect**

The ledger side of a stock-in is the purchase's own entry (BR-M11.01-01): the stock account by item type is debited with each line's stock cost, which equals the movement's `total_cost`; the nightly reconciliation (BR-M13.07-11) therefore stays at ৳0.00 difference. Example PU-26-K7Q2-0001: Dr 1200 ৳3,800.00 in two lines = Σ movement `total_cost` ৳3,800.00; the credit side (1010 ৳2,000.00, 2010 ৳1,800.00) totals ৳3,800.00. A shortage refill adds its 5910 lines (BR-M11.04-06).

**6. Status flow:** none of its own. Movements are insert-only; lots follow M09.03 (`open` → `depleted` when the balance reaches zero, back to `open` if stock returns through a reversal; `void` when the purchase is reversed before anything was taken from the lot).

**7. Permissions:** none of its own; it runs inside the purchase save (`core.purchase.purchase.create`) and its reversal (`core.purchase.purchase.reverse`). Seeing stock values needs `core.inventory.stock.view` (M09.01).

**8. Messages**

| ID | Key | Bangla | English |
|---|---|---|---|
| MSG-M11.04-01 | `core.purchase.stock_in.added` | মজুদে উঠল: {lines} | Added to stock: {lines} |
| MSG-M11.04-02 | `core.purchase.stock_in.expiry_required` | "{item}"-এর মেয়াদ শেষের তারিখ দিন | Enter the expiry date of "{item}" |
| MSG-M11.04-03 | `core.purchase.stock_in.expiry_before_purchase` | মেয়াদ শেষের তারিখ কেনার তারিখের আগে হতে পারে না | The expiry date cannot be before the purchase date |
| MSG-M11.04-04 | `core.purchase.stock_in.expiry_soon` | "{item}"-এর মেয়াদ {days} দিনের মধ্যে শেষ হবে ({date})। তবুও কিনবেন? | "{item}" expires within {days} days ({date}). Buy anyway? |
| MSG-M11.04-05 | `core.purchase.stock_in.joined_lot` | ব্যাচ {batch} আগের লটের সাথে যোগ হলো | Batch {batch} was added to the existing lot |
| MSG-M11.04-06 | `core.purchase.stock_in.lot_renamed` | ব্যাচ নম্বর {batch} অন্য একটি লটে আছে, তাই এই লটের নম্বর হলো {lot_no} | Batch number {batch} belongs to another lot, so this lot is numbered {lot_no} |
| MSG-M11.04-07 | `core.purchase.stock_in.archived_store` | "{store}" গুদামটি বন্ধ করা ছিল, কিন্তু এই কেনার মাল সেখানে উঠেছে। মাল সরিয়ে আবার বন্ধ করুন। | Store "{store}" was archived, but this purchase put goods there. Move the goods and archive it again. |
| MSG-M11.04-08 | `core.purchase.stock_in.shortage_filled` | "{item}"-এর {qty} ঘাটতি এই কেনায় পূরণ হলো | This purchase filled the {qty} shortage of "{item}" |

Also used: MSG-M09.01-09 (estimated stock), MSG-M09.02-05 (shortage), `core.validation.required`.

**9. Edge cases**

| Category | Case | Expected behaviour |
|---|---|---|
| Empty data | Item with expiry and no date | MSG-M11.04-02; the line cannot be saved |
| Empty data | No store exists except the main store | The main store "বাড়ি" is the default; it always exists (FR-M09.01-01) |
| Duplicates | Two phones offline each create lot "MX-2611" for the same item and expiry | The first creates it; the second joins it (FR-M11.04-05); balances add up |
| Duplicates | Two phones offline, same batch number, different expiry | The second becomes MX-2611-2; the phone's lot is renamed on the next pull (MSG-M11.04-06) |
| Deleting a referenced record | Store archived while an offline purchase into it is unsent | Accepted; MSG-M11.04-07 (FR-M11.04-09) |
| Cancellation | Purchase reversed | Movements reversed at original costs; its lot becomes `void` if nothing was taken from it, else `depleted` when empty |
| Concurrency | Two purchases of ইউরিয়া arrive at the same moment | `item_costs` row lock serializes them; the average follows server order (FR-M13.07-01) |
| 7 days offline | A use of ইউরিয়া synced before the purchase that brought it (two different phones) | Shortage, then refill and revaluation (BR-M11.04-06) |
| Module disabled | `core.inventory` cannot be switched off while `core.purchase` is on (M31.03); `core.purchase` off | No stock-in, because no purchase can be saved; stock already in stays |
| Permission removed | The user lacks `core.inventory.stock.view` | The purchase still saves and moves stock; the user sees quantities but no values on the stock list |
| Closed period | Purchase made offline dated 28/11/2026 arrives after lock 30/11/2026 | Entry on 01/12/2026 (`posted_late`); movement keeps 28/11/2026; costing uses server processing order |
| Mixed digits | Batch "MX-২৬১১"; or "এমএক্স-২৬১১" in Bangla letters | Bangla digits are converted ("MX-2611"); Bangla letters are refused with `VALIDATION_FAILED` on `lot.lot_no`, because batch numbers on bottles and bags are printed in Latin letters [PROPOSED] |
| Very large values | 99,999,999,999.999 kg in one line | Accepted within the quantity type; `item_costs.value_on_hand` stays within numeric(14,2) or the save is refused with `core.validation.max` |

**10. API:** none of its own. The purchase request (M11.01) carries per line `stock_location_id` and, for lot items, `"lot": { "id", "lot_no", "expiry_date" }` (the lot block of M09.03; `lot_no` holds the batch number); the response returns `qty_base`, `unit_cost`, `lot_id` and the final `lot_no`. Stock, lots and movements are read with M09.01–M09.03 (`GET /businesses/{b}/stock`, `GET /businesses/{b}/lots?filter[item_id]=…`).

**11. Audit events:** movements are audited by M09.02; `core.inventory.lot.created` with source `purchase` (M09.03); `core.purchase.stock_in.lot_renamed` (old and new number).

**12. AI:** None. A draft purchase made by AI entry (MS4) stocks in only when the user saves it.

**13. Acceptance criteria**

AC-M11.04-01. Given ইউরিয়া 100.000 kg worth ৳2,700.00, when PU-26-K7Q2-0001 is posted, then one `purchase_in` movement of +100.000 kg at 28.0000 (৳2,800.00) exists in "বাড়ি", and `item_costs` shows 200.000 kg, ৳5,500.00, average 27.5000.

AC-M11.04-02. Given PU-26-K7Q2-0002 with discount and van fare, when it is posted, then the movements' `total_cost` are ৳1,024.29 and ৳409.71, and Σ `total_cost` equals the stock debits of the entry (৳1,434.00).

AC-M11.04-03 (negative). Given ম্যালাথিয়ন has `track_expiry`, when a line is saved with expiry 01/12/2026 on a purchase dated 10/12/2026, then MSG-M11.04-03 is shown and nothing is saved.

AC-M11.04-04 (offline). Given two phones offline create lots "MX-2611" for ম্যালাথিয়ন with expiry 30/11/2027 and 31/12/2027, when both sync, then lots MX-2611 and MX-2611-2 exist and the second phone shows the new number after its next pull.

AC-M11.04-05. Given ইউরিয়া at −5.000 kg worth −৳135.00, when a purchase of 100.000 kg at 28.0000 is posted, then Dr 5910 ৳5.00 / Cr 1200 ৳5.00 is posted and the item ends with 95.000 kg at 28.0000.

---

## Data dictionary additions and changes in this part

These extend Part 1 §5 and the additions of Parts 2a, 2b, 3a and 3b. Later parts use them as if they were in Part 1.

### Changed columns and constraints

| # | Table | Change | Reason |
|---|---|---|---|
| 1 | `entity_types.rules` (activity types) | New key `inputs`: `{ "allowed": true, "suggest_categories": [...], "allow_crop_items": bool }`; absent = no input section. Seed: `seedbed`, `sowing`, `transplanting` → `["seed"]`, crop items allowed; `fertilizer` → `["fertilizer"]`; `pesticide` → `["pesticide"]`; `irrigation` → `["fuel"]`; crop items not allowed on the last three [PROPOSED, OI-92] | Which activity types take inputs and which categories the picker offers first (FR-M06.03-01, -05, -06) |
| 2 | `vouchers` (type `input_use`) | Service rules: `activity_id` and `operation_id` required; `asset_id` = the cycle's plot; no `party_id`; only `item` lines; `paid_total` = 0.00; `lot_id` required on lines whose item tracks lots (M09.03); at most `input_use.max_lines` lines | M06.03 (FR-M06.03-02, -09, -11) |
| 3 | `voucher_lines` (type `input_use`) | `amount` = the cost of the line's `consume_out` movement, set by the server; `rate` = round₄(`amount` ÷ `qty`); clients never send either | FR-M06.03-03 |
| 4 | `vouchers.flags` | New value `advance_overused` (a deduction, return or reversal through sync took a worker's 1110 balance below ৳0.00) | FR-M07.03-04, -07, -11 |
| 5 | `entity_types` (voucher types seed, Part 1 §5.6) | New type `advance_return`: BN অগ্রিম ফেরত, EN Advance returned, prefix AR, module `agri.labor`, sub-module M07.03, party required (worker), line kinds `payment` | Money an advanced worker gives back (FR-M07.03-07) |
| 6 | `vouchers` (type `wage_payment`) | Service rule: at most one money `payment` line and at most one set-off `payment` line on 1110 with `party_id` = the voucher's worker (the set-off line of M13.12) | FR-M07.03-03 |
| 7 | `voucher_lines` | New `use_kind varchar(16) NULL` CHECK in ('own_use','seed_kept','landlord_share','donation','spoilage'); required on every line of a `crop_other_use` voucher and the same on all its lines, NULL on other types; never changed after posting | The use decides the movement type and the posting account, so postings and reports read it from a column, not JSONB (Plan rule 19) (FR-M08.05-01, -04) |
| 8 | `voucher_lines` | New `seed_item_id uuid NULL` FK `items`; required when `use_kind` = `seed_kept`, NULL otherwise; the item must be of type `input`, category `seed`, with `seed_of_item_id` = the line's `item_id` | The item that receives kept seed (`seed_keep_in`, Dr 1200) (FR-M08.05-08) |
| 9 | `items` | New `seed_of_item_id uuid NULL` FK `items` (an item of type `crop` or `crop_variety` of the same business); allowed only on items of type `input` and category `seed`; INDEX (business_id, seed_of_item_id) | Finds the seed item of a crop when seed is kept; a seed item created by M08.05 sets it (FR-M08.05-08) |
| 10 | `voucher_lines.adjust_kind` (Part 3a, data dictionary row 3) | CHECK adds `lot_split`; allowed only on `stock_adjustment` lines whose `lot_id` is a lot with `source_type` = `harvest`, and only through `agri.harvest.lot.split` | Splitting part of a harvest lot into a new lot (FR-M08.02-10) |
| 11 | `voucher_lines` | New `to_lot_id uuid NULL` FK `lots`; required when `adjust_kind` = `lot_split`, NULL otherwise; ≠ `lot_id`; same item as `lot_id`; `to_stock_location_id` stays NULL (the split is inside one store) | The new lot of a split, read by the stock report and the reversal (FR-M08.02-10, -12) |
| 12 | `lots` (rows with `source_type` = `harvest`) | `source_id`, `lot_date`, `attributes.grade` and `attributes.moisture_pct` are changed by the system when "ঠিক করুন" of the harvest keeps the lot (FR-M08.02-07); `attributes.grade` and `attributes.moisture_pct` may also be changed by holders of `agri.harvest.lot.update` with the `version` check of M09.03 (FR-M08.02-09). No other column of a harvest lot changes after creation | Lots kept on correction; grade and moisture after drying or sorting |
| 13 | `vouchers` (type `crop_other_use`) | Service rules: one use kind per voucher; only `item` lines of type `crop` or `crop_variety`; `landlord_share`: `operation_id` required (a cycle with `operations.party_id`), `party_id` = that landlord, `asset_id` = the cycle's plot; `donation`: `party_id` optional; others: no party and no `operation_id`; `paid_total` = `due_total` = 0.00 | FR-M08.05-01, -02, -06 |
| 14 | `voucher_lines` (type `crop_other_use`) | `amount` = the cost of the line's movements, set by the server; `rate` = round₄(`amount` ÷ `qty`); clients never send either (`server_computed`) | FR-M08.05-03 |
| 15 | `items` | New `track_lots boolean NOT NULL` (migration: true for rows of type `crop` and `crop_variety` with `track_stock`, false for others; on create the server sets the same default when the request leaves it out) and `track_expiry boolean NOT NULL DEFAULT false`. New CHECK (NOT `track_expiry` OR `track_lots`) and CHECK (NOT `track_lots` OR `track_stock`) | Lots and expiry are switched on per item (FR-M09.03-01, -02) |
| 16 | `lots` | `status` CHECK becomes in ('open','depleted','void'). New `party_id uuid NULL` FK parties (supplier of a purchase lot), `source_line_id uuid NULL` FK voucher_lines (the in-line that made the lot), `mfg_date date NULL` CHECK (`mfg_date` ≤ `lot_date`), `notes varchar(250) NULL`, [V] `version`. New INDEX (`business_id`, `item_id`, `status`) and INDEX (`business_id`, `expiry_date`) WHERE `status` = 'open' AND `expiry_date` IS NOT NULL. The service also checks `expiry_date` ≤ `lot_date` + 10 years. A void lot keeps its number (UNIQUE (`business_id`, `lot_no`) unchanged) | FR-M09.03-03, -11, -15, -16 |
| 17 | `stock_movements` | No new column. Several movements may now share one `voucher_line_id` (a sync re-pick spreads one line over lots, FR-M09.03-08); each names the lot it used in `lot_id`. For an item with `track_lots`, `lot_id` is NULL only for "লট ছাড়া" stock (service rule) | FR-M09.03-06, -08, -19 |
| 18 | `voucher_lines` | `lot_id` (Part 1) holds the lot the user named; the movements hold the lots actually used | FR-M09.03-08, -10 |
| 19 | `stock_balances` | No structural change. For an item with `track_lots`, the row with `lot_id` NULL is its "লট ছাড়া" stock in that store; the online negative check (row lock) now applies per (item, lot, store) row as well as per store | FR-M09.03-07, -19 |
| 20 | `item_costs` | New `usable_qty_base numeric(14,3) NOT NULL DEFAULT 0` (`qty_on_hand` minus positive balances in expired lots of items with `track_expiry`; written by `StockService` and the daily stock check), `low_since timestamptz NULL`, `low_notified_at timestamptz NULL`; INDEX (`business_id`) WHERE `low_since` IS NOT NULL. Written only by the server | FR-M09.04-01 to -04 |
| 21 | `businesses.settings` and `field_definitions` (seed, Part 1 §5.6) | New key `expiry_alert_days`; new seed row: entity `business`, type `farm`, `expiry_alert_days`, label "মেয়াদ শেষের কত দিন আগে জানাবে" / "Warn days before expiry", `integer`, rules min 0, max 180, default 30, module `core.inventory`, sort 35 | FR-M09.03-16 |
| 22 | `sync_op_results` | New `merged_fields text[] NULL`, `conflict jsonb NULL` (the conflicts and clean fields returned with `VERSION_CONFLICT`; mobile numbers by their last 4 digits only), `noop boolean NOT NULL DEFAULT false`. Kept 30 days like the row | FR-M25.04-10, -19 |
| 23 | `user_devices` | New `open_conflicts smallint NOT NULL DEFAULT 0` (reported with each push) | FR-M25.04-16 |
| 24 | Phone outbox (M25.01, local) | `state` adds `conflict` and `resolved`; new `base_values` (JSON) and `resolves_op_id` on ops | FR-M25.04-02, -06, -07 |
| 25 | `vouchers.flags` | New values `lot_repicked`, `expired_lot` (M09.03) and `ref_reversed` (M25.04) | FR-M09.03-08, -12; FR-M25.04-09 |
| 26 | `parties` | `status` CHECK becomes in ('active','archived','merged') | A merged party is final and must never be restored or edited (M10.01, FR-M10.01-10, -15) |
| 27 | `parties` | New `merged_into_id uuid NULL` FK `parties`; CHECK (`merged_into_id` <> `id`); CHECK ((`status` = 'merged') = (`merged_into_id` IS NOT NULL)); INDEX (`merged_into_id`) WHERE NOT NULL | Survivor of a merge; late sync ops are re-mapped through it (FR-M10.01-11) |
| 28 | `parties` | New `erased_at timestamptz NULL`; CHECK (`erased_at` IS NULL OR `status` = 'archived') | Marks the erasure of Part 2b M26.04 so edits, restores and merges are refused (FR-M10.01-13) |
| 29 | `parties` | On merge the source's `mobile_hash` is set to NULL (the encrypted number and last 4 digits stay); application rule, no schema change | Frees the number for the target under UNIQUE (`business_id`, `mobile_hash`) WHERE active (M10.01) |
| 30 | `party_roles` | `archived_at` (Part 3b changed column 17) now applies to every role, not only `worker`; closing needs the checks of BR-M10.04-03 and FR-M10.04-04 | Close a role without deleting it (M10.04) |
| 31 | `ledger_entries` | `source_type` adds the value `party_merge` (source = `party_merges.id`), entry kind `original` | Merge entry (FR-M10.01-10); BR-M13.11-08 lists the R1 source types |
| 32 | `vouchers` (type `opening_balance`) | Service rule for party rows of M10.01 (no schema change): online they pass the `book_amount_seen` check of FR-M13.08-04; through sync (`party` op `create` with `opening`, or `opening`) the server takes the book figure at posting time and posts d = real − book without that check; a row with d = 0.00 makes no line, and a save with no line writes no voucher | Party openings work offline and a repeated figure posts nothing (FR-M10.01-06); replaces a "one opening per party and account" check, which the real-minus-book rule of M13.08 makes unnecessary |
| 33 | `vouchers.flags`, sync op flags | New value `party_merged` (an op for a merged party was applied to the survivor) | FR-M10.01-11 |
| 34 | `voucher_lines` | New `add_to_cost boolean NOT NULL DEFAULT false`; CHECK (`add_to_cost` = false OR `line_kind` = 'charge') | A purchase charge added to the stock cost of the item lines (FR-M11.01-08); it changes the posting, so it is a column (Plan rule 19) |
| 35 | `voucher_lines` | New `ref_line_id uuid NULL` FK `voucher_lines`; INDEX (`ref_line_id`) WHERE `ref_line_id IS NOT NULL`; set only on item lines of return vouchers and pointing to a line of the voucher named in `vouchers.ref_voucher_id` | Returnable quantity and return value (FR-M11.03-01 to -03); the sales return (M12.03) can use the same column |
| 36 | `vouchers.flags` | New values `above_max_price` (purchase, FR-M11.01-09) and `over_returned` (purchase return, FR-M11.03-03) | Owner review of a price above the government maximum and of returns larger than the purchase |
| 37 | `stock_movements` (Part 1 note on `total_cost`: "= round₂(abs(qty_base) × unit_cost)") | For movements whose value is given by the document (`purchase_in`: the line's stock cost; `purchase_return_out`: the return value), `total_cost` is that value exactly and `unit_cost` = round₄(`total_cost` ÷ abs(`qty_base`)) | The stock debit of the entry must equal Σ `total_cost`; recomputing from a 4-decimal unit cost would leave paisa gaps that the nightly reconciliation (BR-M13.07-11) reports |

### New tables

Two new server tables, `party_merges` and `party_links`, follow the phone table. One new phone table (local database of M25.01, never synced):

**sync_conflicts** (phone, one row per op in state `conflict`)

| Column | Type | Null | Default | Key / check | Notes |
|---|---|---|---|---|---|
| op_id | uuid | N | | PK; FK outbox | The conflicted op |
| business_id | uuid | N | | | Wiped with the business (M25.06) |
| entity | varchar(30) | N | | | As in the sync entity list |
| record_id | uuid | N | | | |
| kind | varchar(20) | N | | CHECK in ('fields','deleted','closed','already_corrected') | Decides the choices (FR-M25.04-07) |
| server_record | json | Y | | | `error.current` from the answer |
| conflicts | json | Y | | | `error.conflicts` and `error.clean_fields` |
| reason | varchar(30) | Y | | | `merged_invalid` when set |
| choices | json | N | '{}' | | Per field `mine` or `theirs`; or the outcome |
| created_at | datetime | N | | | When the conflict arrived; starts the reminder clock |
| reminded_at | datetime | Y | | | Last NTF-16 for it |

**party_merges** (one row per merge; M10.01)

| Column | Type | Null | Default | Key / check | Notes |
|---|---|---|---|---|---|
| id | uuid | N | uuidv7() | PK | `source_id` of the merge ledger entry |
| business_id | uuid | N | | FK businesses | |
| source_party_id | uuid | N | | FK parties; UNIQUE (`source_party_id`) | A party is merged at most once |
| target_party_id | uuid | N | | FK parties; CHECK ≠ `source_party_id` | |
| moved | jsonb | N | '[]' | CHECK array | Per account: `account_id`, `amount`, `side`; descriptive copy of the entry lines, which are the record |
| repointed | jsonb | N | '{}' | CHECK object | Counts and IDs of assets, schedules, operations, documents moved (BR-M10.01-08) |
| roles_added | text[] | N | '{}' | | Roles copied to the target |
| entry_id | uuid | Y | | FK ledger_entries | NULL when no balance moved |
| merged_by | uuid | N | | FK users | Owner |
| merged_at | timestamptz | N | now() | | |

**party_links** (link requests and links between a party and a platform user; M10.03)

| Column | Type | Null | Default | Key / check | Notes |
|---|---|---|---|---|---|
| id | uuid | N | uuidv7() | PK | |
| business_id | uuid | N | | FK businesses | |
| party_id | uuid | N | | FK parties; UNIQUE (`party_id`) WHERE `status` IN ('pending','accepted','linked') | One open request or link per party |
| mobile_hash | char(64) | N | | INDEX (`mobile_hash`) WHERE `status` = 'pending' | Copied from the party at request time; matched with `users.mobile_hash` |
| user_id | uuid | Y | | FK users; UNIQUE (`business_id`, `user_id`) WHERE `status` = 'linked' | Set when the user agrees |
| status | varchar(10) | N | 'pending' | CHECK in ('pending','accepted','refused','expired','cancelled','linked','ended') | BR-M10.03-01 |
| allow_statement | boolean | N | true | | The linked user may see the party's statement (FR-M10.03-08) [OI-103] |
| requested_by | uuid | N | | FK users | |
| requested_at | timestamptz | N | now() | | |
| expires_at | timestamptz | N | | CHECK > `requested_at` | `requested_at` + `party.link_request_days` |
| decided_at | timestamptz | Y | | | User's answer |
| confirmed_by | uuid | Y | | FK users | Business user who confirmed |
| ended_at | timestamptz | Y | | | |
| end_reason | varchar(20) | Y | | CHECK in ('business_ended','user_ended','number_changed','party_merged','party_erased','account_deleted') | |
| [V], [S] | | | | | |

`parties.linked_user_id` (Part 1) equals `party_links.user_id` of the party's `linked` row and is NULL otherwise; both change in one transaction.

### New `platform_settings` keys

| Key | Value [PROPOSED] | Used by |
|---|---|---|
| `input_use.max_lines` | 20 | M06.03 (FR-M06.03-11) |
| `labor.dues_old_days` | 14 | M07.03 (FR-M07.03-10) |
| `labor.advance_old_days` | 60 | M07.03 (FR-M07.03-10) |
| `labor.advance_warn_days` | 30 (days of the worker's daily wage) | M07.03 (FR-M07.03-02) |
| `crop_result.show_if_sold_estimate` | true | M08.04 (FR-M08.04-12): show the estimated profit if the crop left were sold at the last sale price [OI-98] |
| `inventory.daily_check_time` | "07:00" (Asia/Dhaka) | M09.03 (NTF-21), M09.04 (expired stock) |
| `inventory.low_stock_repeat_hours` | 24 | M09.04 (NTF-22 at most once per item in this time) |
| `inventory.low_stock_push_group_minutes` | 10 | M09.04 (items turning low within this time share one push) |
| `inventory.lot_picker_max` | 50 | M09.03 (lots shown in a picker before search) |
| `sync.auto_merge` | true | M25.04 (false: every version difference is a conflict, as in MS2) [OI-101] |
| `sync.conflict_remind_hours` | 72 | M25.04 (NTF-16 for conflicts waiting; sent in the pull `config`) |
| `party.link_request_days` | 30 | M10.03 (FR-M10.03-02) |
| `party.link_requests_per_day` | 20 per business | M10.03 (FR-M10.03-01) |
| `party.statement_pdf_max_lines` | 2,000 | M10.02 (phone PDF; above it the web export) |
| `party.export_max_rows` | 50,000 | M10.01 (export job) |
| `purchase.max_lines` | 100 (lines of all kinds per purchase) | M11.01 (FR-M11.01-16) |
| `purchase.charge_add_to_cost_default` | true [OI-107] | M11.01 (default of "মালের দামে যোগ করুন") |
| `purchase.memo_no_lookback_days` | 365 | M11.01 (FR-M11.01-12, same supplier memo number warning) |
| `purchase.expiry_warn_days` | 30 | M11.04 (MSG-M11.04-04) |

### Additions to the conventions in §3.0

| Item | Addition |
|---|---|
| Posting rule keys | `input_use.v1` (M06.03); `wage_advance.v1`, `wage_payment.v2`, `advance_return.v1` (M07.03); `crop_other_use.v1` (M08.05); `party_merge.v1` (M10.01); `purchase.v1`, `supplier_payment.v1`, `purchase_return.v1` (M11). `wage_payment.v2` = `wage_payment.v1` plus the set-off line on 1110; entries posted before MS3 keep `v1`. A lot split (`stock_adjustment`, kind `lot_split`) posts nothing |
| Dimensions of input use | Cost lines of an `input_use` carry the consuming cycle's `operation_id` and that cycle's plot `asset_id`, also for a seedbed on another plot. When the stock comes from a harvest lot (own crop as seed), the lot's `operation_id` is not copied to the cost line; the lot only records where the stock came from (FR-M06.03-04, BR-M06.03-01) |
| Linked vouchers with stock | An `activity` op that carries `inputs` is applied with its voucher, movements and posting in one transaction; when the inputs are replaced, the online stock check runs on the net change per item, store and lot (FR-M06.03-12) |
| Sync op flags (§3.0.6) | New: `advance_overused` (M07.03) |
| Worker balances | From MS3 a worker's position is net of 2020 and 1110: owed = max(−balance on 2020, 0); advance held = balance on 1110 + max(balance on 2020, 0); net = owed − advance held (BR-M07.03-07) |
| Harvest lot numbers | A harvest lot and the new lot of a split always take the next `LT-<FY>-<DEVICE>-<SEQ>` number of the device that made the harvest or split (web `SRV0`), from the same `LT` sequence as other lots (M09.03); PG-A29 offers no typed lot number (M08.02) |
| Lots kept on correction | "ঠিক করুন" of a harvest keeps the lot of every item present in both the old and the new harvest; the reversal and the new `harvest_in` movements carry the same `lot_id`, and the stock check runs on the net change per lot and store (FR-M08.02-07). Such a lot never becomes `void` |
| Re-pick exception | A `lot_split` line is never re-picked onto another lot through sync; a short split stays on its lot with `shortage` (FR-M08.02-11) |
| Closed crop cycles | `crop_other_use` vouchers are accepted for `completed` and `abandoned` cycles, online and offline, without the `closed_operation` flag (FR-M08.05-13); one rule with the exception for sales and sales returns of M12.01 |
| Crop results | M08.04 reads every figure of a cycle in one snapshot; profit so far is the crop-cycle profit of M13.06; money figures follow the Part 3b rule "Money on operational screens" (`core.ledger.ledger.view`, OI-80) |
| Update ops and online `PATCH` (§3.0.6, FR-ID-05) | From MS3 builds an update carries `base_values` (the value the user saw for each field it changes) beside `base_version` or `version`; an op may carry `resolves_op_id`. Both sit beside `payload` and are not part of the payload hash (BR-M25.03-03) |
| Op results (§3.0.6) | `applied` may carry `merged_fields` (fields kept from another user's change) and `noop: true` (transition already reached). `VERSION_CONFLICT` carries `error.current`, `error.conflicts` (field, base, mine, theirs, changed_by, changed_at), `error.clean_fields` and, when a clean merge broke a rule, `error.reason` `merged_invalid` |
| Push batch (§3.0.6) | Carries `open_conflicts`, the phone's count of ops waiting in `conflict` |
| Conflict classes (§3.0.6 "Conflict rules") | Each pushable entity declares `conflict_class` (`posted`, `merge_fields`, `no_merge`) with `merge_groups` and `merge_sets` in its module manifest (FR-M25.04-01, BR-M25.04-01 to -03) |
| Item lines in voucher bodies | Lot fields `lot` (new lot block: `id`, `lot_no`, `expiry_date`, `mfg_date`), `lot_id`, `no_lot`, `confirm_expired` (M09.03 section 10). New `VALIDATION_FAILED` rules: `lot_split_required`, `expiry_required`, `lot_void`, `lot_other_item`, `expired_not_confirmed`. `INSUFFICIENT_STOCK` names the lot when a lot is short |
| Lot numbers (§3.0.10) | Prefix `LT`, sequence per business, device and fiscal year; a typed supplier batch is kept as typed and suffixed "-2", "-3" on a clash (FR-M09.03-04); a purchase line of the same item, number and expiry joins the existing lot (FR-M11.04-05) |
| Party balance words | From the business's side: Σ (debit − credit) over the party's rows on accounts with `requires_party` above zero is "পাবো", below zero "দেবো", zero "হিসাব শূন্য". Ledger columns: debit "দিলাম", credit "পেলাম". A linked person sees the same figure as "আপনার দেনা" or "আপনার পাওনা" (M10.02, M10.03) |
| Party accounts | Accounts with `requires_party = true` (farm chart: 1100, 1110, 1120, 2010, 2020, 2100, 2110). Party ledgers and party balances read only these; income and expense lines that carry a party are not part of a party's balance (FR-M10.02-01) |
| Merged parties in sync (§3.0.6) | An op that refers to a party with status `merged` is applied to `merged_into_id` and flagged `party_merged`; an op that edits the merged party itself is refused with `INVALID_TRANSITION` (FR-M10.01-11) |
| Roles added by documents | A document's create key adds the role its party picker needs, in the document's transaction (FR-M10.04-03); a late offline document reopens a closed role (FR-M10.04-05) |
| Access across businesses | The only R1 path by which a person who is not a member reads a business's data is the linked user's statement (FR-M10.03-08): it runs in the link's business context, returns only that party's lines on party accounts, and is audited (`core.party.link.statement_viewed`). It is an explicit exception to M02.04 and needs the security review of Part 6 §9 |

### Additions to the M25.05 sync entity list

| Entity | Module | Push actions | View permission | Pulled |
|---|---|---|---|---|
| `activity` (types `seedbed`, `sowing`, `transplanting`, `irrigation`, `fertilizer`, `pesticide`; changed row) | `agri.crop_cycle` (types), through `core.operation` | create, update, transition (cancel); the op may carry `inputs` and the client ID and number of its `input_use` voucher | `agri.crop_cycle.activity.view` | 400 days |
| `voucher` (type `input_use`) | `agri.crop_cycle` (through the `activity` op) | — (created, replaced and reversed only by `create`, `update` and `transition` ops of the `activity`) | `agri.crop_cycle.activity.view` | 400 days |
| `voucher` (types `wage_advance`, `advance_return`) | `agri.labor` | create, reverse | `agri.labor.wage.view` | 400 days |
| `voucher` (type `wage_payment`, changed row) | `agri.labor` | create (payload adds `deduct_advance` and `excess_advance`; the excess advance is created by the same op), reverse | `agri.labor.wage.view` | 400 days |
| `voucher` (type `harvest`, changed row) | `agri.harvest` | create (lines carry their new lots as the lot block of M09.03, or the `lot_id` of a lot made on an earlier line of the same op), reverse; "ঠিক করুন" reuses the kept lots and sends no new lot for them | `agri.harvest.harvest.view` | 400 days |
| `voucher` (type `crop_other_use`) | `agri.harvest` | create (a `seed_kept` op may carry `seed_item`, created by the server in the same transaction), reverse; "ঠিক করুন" = reverse op and a create op that depends on it | `agri.harvest.other_use.view` | 400 days |
| `voucher` (type `stock_adjustment`, kind `lot_split`; changed row) | `agri.harvest` (key), `core.inventory` (type) | create (the line carries the new lot as `to_lot`), reverse; checked against `agri.harvest.lot.split` instead of the adjustment key | The type's view key | 400 days |
| `lot` | `core.inventory` | update (expiry date, made-on date, note; grade and moisture of harvest lots, checked against `agri.harvest.lot.update`, M08.02); a lot is created only inside the voucher op that makes it | `core.inventory.lot.view` | Open lots full; depleted and void lots 400 days |
| `stock_balance` (change) | `core.inventory` | — | `core.inventory.stock.view` | Full; one row per item, lot and store (`lot_id` NULL = "লট ছাড়া" stock) |
| `item_cost` (change) | `core.inventory` | — | `core.inventory.stock.view` | Full; rows add `usable_qty_base`, `low_since` and `is_low` |
| `item` (change) | `core.master` | create, update, archive (as before); a seed item may also be created inside a `crop_other_use` op (M08.05), never pushed alone in that case | Any member | Full; rows add `track_lots`, `track_expiry` and `seed_of_item_id` |
| Every pushable entity (change) | — | `update` carries `base_values`; any op may carry `resolves_op_id`; each declares its `conflict_class` (M25.04) | — | — |
| `party` (changed row) | `core.party` | create (may carry `opening` with the client ID and number of its `opening_balance` voucher), update, archive, delete, opening ("আগের বাকি যোগ" made offline, FR-M10.01-06); payload adds `status` `merged`, `merged_into_id`, `erased_at` and the read-only `link_status` | `core.party.party.view` | Full |
| `party_balance` (changed row, Part 3b) | `core.ledger` | — (read only) | Rows on 2020 and 1110: `agri.labor.wage.view` or `core.party.ledger.view`; rows on 1120, 2100, 2110: `core.ledger.loan.view`; rows on other party accounts (1100, 2010): `core.party.ledger.view`, which Data entry holds, so PG-A43, PG-A44 and the sale form show the party's balance | Full (current balances) |
| `voucher` (types `purchase`, `supplier_payment`, `purchase_return`) | `core.purchase` | create, reverse; a `purchase` op carries its lot blocks (`lot.id`, `lot.lot_no` typed as the batch number, `lot.expiry_date`), which create or join `lot` rows (M09.03); "ঠিক করুন" is online only and is not a sync action | `core.purchase.purchase.view` | 400 days |

- A later opening made offline is the `party` action `opening`, not a `voucher` op, because the generic voucher create refuses the type `opening_balance` (FR-M13.08-01); the server posts it by FR-M10.01-06 (an exception to the online-only rule of M13.08 for party rows on 1100, 2010, 1110 and 2020). Merge, export and link actions are online only and have no push action.

### Permission keys introduced

| Module | Keys |
|---|---|
| `agri.labor` | `advance.create`, `advance.reverse` (M07.03) |
| `agri.harvest` | `lot.update` (M08.02); `other_use.view`, `other_use.create`, `other_use.reverse`, `other_use.export` (M08.05). `lot.split` was declared in Part 2b (AC-M31.01-04); its role mapping is set here (M08.02) |
| `core.inventory` | `lot.view`, `lot.update`, `lot.export` (M09.03). M09.04 uses existing keys |
| `core.sync` | None (M25.04: a settling op is checked with the key of its own action) |
| `core.party` | `party.delete`, `party.merge`, `party.export`, `party.link`; `ledger.view`, `ledger.export`. `party.erase` comes from Part 2b M26.04 and `party.view`, `party.create`, `party.update` from Part 3b M07.01; they are repeated below only to show the full role mapping |
| `core.purchase` | `purchase.view`, `purchase.create` (existing, Part 1 §4.2), `purchase.reverse` (also "ঠিক করুন"), `purchase.export`; `supplier_payment.create` (existing, Part 1 §4.2), `supplier_payment.reverse`; `return.create`, `return.reverse` (M11.01–M11.03) |

| Key | Owner | Manager | Data entry | Viewer |
|---|---|---|---|---|
| `agri.labor.advance.create` | ✓ | ✓ | ✓ | — |
| `agri.labor.advance.reverse` | ✓ | ✓ | — | — |
| `agri.harvest.lot.update` | ✓ | ✓ | — | — |
| `agri.harvest.lot.split` | ✓ | ✓ | — | — |
| `agri.harvest.other_use.view` | ✓ | ✓ | ✓ | ✓ |
| `agri.harvest.other_use.create` | ✓ | ✓ | ✓ | — |
| `agri.harvest.other_use.reverse` | ✓ | ✓ | — | — |
| `agri.harvest.other_use.export` | ✓ | ✓ | — | ✓ |
| `core.inventory.lot.view` | ✓ | ✓ | ✓ | ✓ |
| `core.inventory.lot.update` | ✓ | ✓ | — | — |
| `core.inventory.lot.export` | ✓ | ✓ | — | ✓ |
| `core.party.party.view` (existing, Part 3b) | ✓ | ✓ | ✓ | ✓ |
| `core.party.party.create` (existing, Part 3b) | ✓ | ✓ | ✓ | — |
| `core.party.party.update` (existing, Part 3b) | ✓ | ✓ | — | — |
| `core.party.party.delete` | ✓ | — | — | — |
| `core.party.party.merge` | ✓ | — | — | — |
| `core.party.party.export` | ✓ | ✓ | — | ✓ |
| `core.party.party.erase` (existing, Part 2b) | ✓ | — | — | — |
| `core.party.party.link` | ✓ | ✓ | — | — |
| `core.party.ledger.view` | ✓ | ✓ | ✓ | ✓ |
| `core.party.ledger.export` | ✓ | ✓ | — | ✓ |
| `core.purchase.purchase.view` | ✓ | ✓ | ✓ | ✓ |
| `core.purchase.purchase.create` (existing, Part 1 §4.2) | ✓ | ✓ | ✓ | — |
| `core.purchase.purchase.reverse` | ✓ | ✓ | — | — |
| `core.purchase.purchase.export` | ✓ | ✓ | — | ✓ |
| `core.purchase.supplier_payment.create` (existing, Part 1 §4.2) | ✓ | ✓ | ✓ | — |
| `core.purchase.supplier_payment.reverse` | ✓ | ✓ | — | — |
| `core.purchase.return.create` | ✓ | ✓ | — | — |
| `core.purchase.return.reverse` | ✓ | ✓ | — | — |

- M06.03 adds no key: the input section uses the activity keys of Part 3a M41.02.

- M08.04 adds no key: it uses `agri.crop_cycle.cycle.view`, and `core.ledger.ledger.view` for money.

- The other-use keys follow §2.3 "Harvest, lots, other use" (V C X R / V C X R / V C / V X). The lot keys stay with Owner and Manager, like the stock adjustments that §2.3 keeps from Data entry. For businesses that have `agri.harvest` on when MS3 is deployed, all six keys go to the Owner role only (Part 2b M31.01 step 5).

- Delete, merge and erase are the D of the §2.3 row "Parties and dues (M10)" (Owner only). Opening rows use `core.ledger.opening.create` and `core.ledger.opening.reverse` of M13.08.

- The AI right on the §2.3 row is MS4 (M36.02) and needs no key here.

### Page list additions and changes (§4.3)

| Page | Change |
|---|---|
| PG-A22 | Card "উপকরণ": items used with total quantity over non-cancelled activities; cost by heading with `core.ledger.ledger.view` (M06.03). Card "ফলন" (all holders of `agri.crop_cycle.cycle.view`): harvested, yield per area, against plan, by-products, crop left by lot; card "লাভ-ক্ষতি" (with `core.ledger.ledger.view`): cost per মণ and per area unit, sales, cost of crop sold, landlord's share and losses, cost left on the cycle, profit so far, value of crop left, "আনুমানিক" estimate, চলমান or চূড়ান্ত; খরচ tab adds per-মণ, per-area and share columns; ফসল tab lists the cycle's lots and other uses; borga cycles show due, given and to give with "মালিকের ভাগ দিন" (M08.02, M08.04, M08.05) |
| PG-A23 | Section "মজুদ থেকে যা দিলেন" on seedbed, sowing, transplanting, irrigation, fertilizer and pesticide: item picker with balances per store, quantity and unit, store, lot (lot-tracked items), quantity per শতাংশ, estimated cost (with `core.ledger.ledger.view`), "আগে কেনা লিখুন" after a stock refusal (M06.03) |
| PG-A25 | Worker list and detail show the net position (বাকি or অগ্রিম); detail adds "অগ্রিম দিন" and "অগ্রিম ফেরত পেলাম"; "মজুরি দিন" adds "অগ্রিম থেকে কাটুন" and the extra-as-advance offer (M07.03) |
| PG-A27 | Roles O M → O M D V (Viewer read only). Per worker: wages owed, advance held, net, oldest unpaid date, advance age, and period figures (billed, paid, advanced, recovered); filters সবাই · বাকি আছে · অগ্রিম আছে · ছেড়ে দিয়েছে; totals; actions "টাকা দিন", "অগ্রিম দিন", "অগ্রিম মিলিয়ে নিন" (online), "অগ্রিম ফেরত পেলাম" (M07.03) |
| PG-W06 | Input lines per activity; export with `agri.crop_cycle.activity.export` (M06.03) |
| PG-W08 | Tab "বাকি ও অগ্রিম" with the dues list; CSV and PDF export with `agri.labor.wage.export`, online only (M07.03) |
| PG-A29 | The lot number shows under each item line as soon as it is allocated; expiry date asked only for items with `track_expiry`; MSG-M08.02-01 after saving (M08.02) |
| PG-A30 | Roles O M → O M D. Fields: use first (নিজে খাওয়া, বীজ রাখা, জমির মালিকের ভাগ, দান, নষ্ট), date, crop cycle and landlord (share only), crop, lot with its balance, store, quantity and unit, seed item (seed only), reason (required for spoilage) or note; due, given and to give for the share. Opened from the cycle, a lot, the stock list or the farm menu (M08.05) |
| PG-A19 | Terms card of a borga plot: share given and still to give per cycle (MSG-M08.05-09) (M08.05) |
| PG-A56 | Filters crop year, season, crop, plot, status and "একসাথে দেখুন" (চক্র অনুযায়ী, ফসল অনুযায়ী); columns crop and variety, plot, season, status, area, harvested, yield per area, cost, cost per মণ, sales, profit so far, চলমান or চূড়ান্ত; totals row from sums; line "কোনো ফসলে ধরা হয়নি এমন খামারের খরচ"; money only with `core.ledger.ledger.view`; export with M23.01 in MS4 (M08.04) |
| PG-W05 | The crop results table of PG-A56 (M08.04) |
| PG-W10 | Lots per cycle with balance per store, sold and used; list of other uses with filters for use, cycle, crop and dates; lot detail with grade change and split (M08.02, M08.05); its lots view follows PG-A34 (M09.03), and the page stays with M08 |
| PG-A31 | Chip "মজুদ কম" with on hand and level, header count, filter "শুধু কম মজুদ", "কেনার তালিকা পাঠান", "এখন কিনুন" per item; lot-tracked items show their lot count (M09.04, M09.03) |
| PG-A32 | "লট ধরে হিসাব" and "মেয়াদ রাখুন"; the low-stock level labelled "কম হলে জানাও / Alert at or below" (M09.03, M09.04) |
| PG-A33 | Lot picker with pick order, automatic line split, expired-lot confirmation, "নতুন লট" on an adjust in, count per lot (M09.03) |
| PG-A34 | List columns: lot number, item, store split, balance, lot date, expiry chip, source, crop cycle; filters and sorting of FR-M09.03-13; detail with movements and "কোথায় গেল"; expiry and note edit (Owner, Manager); export. Empty state MSG-M09.03-12 replaces "কোনো লট নেই" (M09.03). Harvest lot detail: actions "মান বদলান" and "ভাগ করুন" (Owner, Manager) and "অন্য ব্যবহার" (M08.02, M08.05). Purchase lots show batch number, purchase date and expiry (M11.04; the page is M09.03) |
| PG-A61 | Adds "মেয়াদ শেষের কত দিন আগে জানাবে" (M09.03) |
| PG-A62 | A member whose phones hold open conflicts shows MSG-M25.04-17 (M25.04) |
| PG-A66 | New section "মেলাতে হবে" with the compare screen, counted apart in the header badge; "Sent with warning" adds `lot_repicked`, `expired_lot`, `ref_reversed` and merge notes (M25.04, M09.03); it also lists ops applied to the survivor of a merge (MSG-M10.01-10) and offline party openings whose posted difference differs from the one the phone showed (MSG-M10.01-02) or that posted nothing (MSG-M13.08-04) (M10.01) |
| PG-W11 | Low-stock chip, filter and count; lot picker on the web movement forms (M09.03, M09.04) |
| Every app and web form with item lines (purchase, sale, returns, input use, other use of crop, opening stock, movements) | Lot block on in-lines and lot picker on out-lines by FR-M09.03-03 and -06; owned by each form's feature |
| Every web edit form of a `merge_fields` or `no_merge` record | On `VERSION_CONFLICT` the compare panel replaces the form (M25.04) |
| PG-A36 | Cards with role chips, net "পাবো" or "দেবো" (with `core.party.ledger.view`), last entry date, flags "একই নম্বর" and "যাচাই করা"; totals মোট পাবো, মোট দেবো; filters by role, "পাবো আছে", "দেবো আছে", "বন্ধ করা"; sort by name, balance, last entry; export (M10.01) |
| PG-A37 | Sections তথ্য, ভূমিকা (chips with role fields, close and reopen, M10.04), আগের হিসাব (opening rows on 1100, 2010, 1110, 2020 with real and book figures, with `core.ledger.opening.create`, on create and later; works offline; loans and দাদন go to M13.05), অ্যাপে যুক্ত (M10.03, online). ⋮: আগের বাকি যোগ, এক করুন, মুছে ফেলুন, ব্যক্তিগত তথ্য মুছুন (M10.01) |
| PG-A38 | Header with balance per account and net, MSG-M10.02-11 when both sides; lines with দিলাম, পেলাম and running balance; "পাঠানো হয়নি" block offline; filters period, account, hide reversed; actions by account (টাকা পেলাম, টাকা দিলাম, আগের বাকি যোগ); statement share as PDF or text (M10.02) |
| PG-A59 | New sections "যেসব ব্যবসা আমাকে যুক্ত করতে চায়" (agree or refuse) and "যুক্ত ব্যবসা" with "হিসাব দেখুন" (when allowed) and "যোগ বাদ দিন"; online only (M10.03) |
| PG-A50 | Shows the party opening lines made from PG-A37 together with the business-wide opening lines (page owned by M13.08) |
| PG-W12 | Party table with roles, balances and filters; merge with a side-by-side preview; ledger with A4 print and Excel export; link status column (M10.01–M10.04) |
| PG-A43 | Supplier with balance (বাকি or অগ্রিম দেওয়া); store for the purchase and per line; lines with unit, price per unit, amount, batch and expiry for lot items; discount; "আরও খরচ" with "মালের দামে যোগ করুন"; "যন্ত্র বা সম্পদ কেনা" (Owner, Manager); paid now (পুরো টাকা দিলাম, সব বাকি, কিছু দিলাম, second account); maximum-price warning; cost per unit preview; photo of the memo (M11.01, M11.04) |
| PG-A44 | Party with balances; routing hints to wage payment and loan repayment; last five purchases with their dues; second account; set-off against what the party owes (M11.02) |
| PG-A45 | Roles O M kept; opened from the purchase detail; returnable quantity per line; settle against the balance owed and/or money back (M11.03) |
| PG-A47 | Purchase detail adds "ফেরত দিন" (O M), "ঠিক করুন" (O M, online) and the flags `above_max_price` and `over_returned` (M11.01, M11.03; the list itself is M13.12) |
| PG-W14 | Purchases list with supplier, total, paid, due and flags; filters supplier, item, dates, flag; CSV export with `core.purchase.purchase.export`; the same forms as the app, with "ঠিক করুন" (M11.01–M11.03) |

### Notification IDs reserved (full specification in Part 6 §7)

| ID | Event | Channel | Sub-modules |
|---|---|---|---|
| NTF-20 (scope) | From MS3 the pay-day total is per worker max(owed − advance, 0) (FR-M07.03-14) | Unchanged | M07.02, M07.03 |
| — | None | — | M08.02, M08.04, M08.05 |
| NTF-21 | Lot expiry: a lot with stock is within `expiry_alert_days` of its expiry date, and a lot with stock has expired (daily stock check, 07:00); dedupe subject `{lot_id}:{expiry_date}:{kind}`; templates `stock.lot_expiring` and `stock.lot_expired` | In-app (lot, item, store split, days or date) and push (count only, the shared `stock.news` of NTF-15), group `stock`, holders of `core.inventory.movement.create` | M09.03, M22.02 |
| NTF-22 | Low stock: an item's usable quantity falls to or below its level through a movement or the daily check; at most once per item per `inventory.low_stock_repeat_hours`; dedupe subject `{item_id}:{low_since}`; template `stock.low` | In-app (item, quantity, level) and push (count only, the shared `stock.news` of NTF-15: one push per user and business per 10-minute window for NTF-15, NTF-21 and NTF-22, Part 6 §7.6), group `stock`, holders of `core.inventory.movement.create`; only when `low_stock_alert` is on | M09.04, M22.02 |
| NTF-16 (scope) | Now also: changes waiting in "মেলাতে হবে" for `sync.conflict_remind_hours` (72), then every 72 hours while they wait; template `sync.conflict_waiting` | Device-raised by the app on the phone that holds the conflicts (FR-NTF-20, Part 6 §7.6): an item in the phone's local inbox and an Android notification for the user who made them. The server sends no push and writes no `notifications` row. The stuck and rejected events of NTF-16 are raised the same way (Part 3a FR-M25.02-05; FR-NTF-20) | M25.04 |
| NTF-23 | Party link: a business asks to link a user (to the user whose verified number matches), and the user agreed (to the requester); never sent for a refusal | In-app to the user (business name and district, in the in-app text only) and push `party.link_push` to the user, with no names; in-app to the requester; group `system`; templates `party.link_request`, `party.link_push` and `party.link_accepted` | M10.03, M22.02 |

### Corrections made to Parts 1, 2a, 2b, 3a and 3b

Folded into the earlier parts in v0.2; see the correction history (Part 6c, Appendix B, which keeps every row with its fold status).

## New open issues in this part

| OI | Question | Why it matters | Blocks | Options and recommendation | Decision owner | Needed before | Source |
|---|---|---|---|---|---|---|---|
| OI-92 | Which activity types may take inputs from stock? R1 as written: seedbed, sowing, transplanting, irrigation, fertilizer, pesticide. Should land preparation, weeding, other work and an own machine's `machine_use` also take them (diesel for an own tiller, herbicide recorded as weeding, lime under other work)? | Without a path, farmers will record such use as a stock adjustment (5910) and the crop's cost is understated; an own machine's fuel is the case OI-87 recommends tagging to the crop | M06.03, M07.04, M33.02 | (a) the six types only; (b) all crop types plus `machine_use` with `use_kind` own_use limited to the `fuel` and `spare` categories, posting with the cycle's `operation_id` and the machine's `asset_id`; (c) any activity type. Recommend (b) | Product owner, accountant (G4) | MS3 build of M06.03 | New |
| OI-93 | When inputs are used before their purchase is entered (offline, or the purchase typed days later), should the shortage revaluation difference go to the crop that used them instead of 5910? | BR-M13.07-09 sends the difference to 5910 Stock count difference, which is not production cost (BR-M13.07-06); if the item had no stock and no average, the whole value of the use lands in 5910 and the crop looks cheaper (BR-M06.03-08) | M06.03, M13.07, M08.04 | (a) keep BR-M13.07-09; (b) post the difference to the expense account and `operation_id` of the shortage lines, in proportion to their quantities; (c) (a) plus a "কিনে সাথে সাথে দিলাম" shortcut on PG-A23 that records the purchase (M11.01) before the use. Recommend (b) with (c) | Accountant (G4) | MS3 | New |
| OI-94 | How is an advance closed that will not be recovered (the worker left, or the owner forgives it)? | 1110 keeps the amount for ever; the worker role cannot be archived (FR-M07.03-14); the farm's real loss never reaches profit | M07.03, M07.01, M13.04 | (a) R1 as written: no write-off, the advance stays until recovered; (b) owner-only "মাফ করুন" with a reason, a new voucher type posting Dr 5140 Wages without a cycle / Cr 1110 (a forgiven advance is in effect a wage); (c) as (b) but Dr 5290 Other expenses. Recommend (b) | Accountant (G4), product owner | MS3 | New |
| OI-95 | Should crop put in stock by harvests saved before M08.02 is deployed get lots by a one-time job, or stay as "লট ছাড়া" stock? | "লট ছাড়া" stock has no crop cycle, so its sales carry no `operation_id`: the cycle keeps its cost but misses the income, and its profit looks too low (M08.04, M13.06) | M08.02, M09.03, M08.04, M13.06 | (a) as written: it stays "লট ছাড়া" and is sold first; (b) a one-time job at deployment makes one lot per item of each non-reversed harvest and spreads each store's current balance over them, newest harvest first, with no value change; the owner confirms on a review screen; (c) the owner tags "লট ছাড়া" stock to a cycle by hand. Recommend (b) if any pilot business has MS2 harvests in stock, else (a) | Product owner, accountant | MS3 deployment | New |
| OI-96 | How are a borga landlord's share paid in money instead of crop, and rent paid in crop on leased land, recorded? [UNVERIFIED] | M08.05 records only crop handed over; a share paid in money would be an expense of M13.03 that the share card does not count as given, and rent in crop has no use kind | M08.05, M05.03, M13.03 | (a) as written for R1: the share only in crop through M08.05; money for the share through M13.03 on 5175 with the cycle, shown on the card but not counted as given; (b) add a use `rent_in_crop` (Dr 5170 with the plot) and count 5175 money expenses of the cycle as given at the cycle's harvest unit cost. Recommend (a) for R1, (b) after the pilot; decide with OI-75 | Product owner, accountant (G4) | MS3 | New |
| OI-97 | Should kept seed move into a separate seed item of type `input`, or stay in the crop item marked for seed? | A separate item keeps seed out of produce stock and sales and puts its value in 1200, but the farmer sees two items; M06.03 also lets own crop be used as seed straight from produce stock, so there are two ways; own kept seed is assumed to need no registration number (OI-25) [UNVERIFIED] | M08.05, M06.03, M04.02 | (a) as written: "{variety} (বীজ)" input item, with direct use of crop from produce stock still allowed; (b) no seed item: "বীজ রাখা" only marks part of a lot as reserved, and seed is used from the crop item; (c) (a) and M06.03 refuses crop items. Recommend (a) | Product owner, accountant (G4) | MS3 | New |
| OI-98 | Should the cycle result show an estimated profit if the crop left were sold at the last sale price? | It answers the farmer's question "keep or sell", but an estimate can be read as real profit, and prices move | M08.04 | (a) as written: shown with "আনুমানিক" when at least one sale of that crop exists, controlled by `crop_result.show_if_sold_estimate` (default on); (b) off by default; (c) the user types a market price. Recommend (a), review with pilot farmers | Product owner, pilot farmers | MS3 | New |
| OI-99 | May a user sell or use stock from an expired lot (seed, pesticide, fertilizer), and does any law restrict selling or using expired pesticide or seed? [UNVERIFIED] | Blocking loses real transactions entered offline (AUD B-01); allowing may break a rule we have not checked and may harm crops | M09.03, M12.01, M06.03 | (a) Warn, confirm and flag `expired_lot` (as specified); (b) block online sales of expired restricted items (pesticide), warn for own use; (c) block all. Recommend (a) for R1 and (b) if the lawyer confirms a restriction; sync never refuses either way | Product owner, lawyer | Build of M09.03 (MS3) | New |
| OI-100 | Which lot should a sale or use take by default, and may the server re-pick when the lot named offline is empty? | For produce the lot decides which crop cycle gets the income and cost, so it changes crop profit; a wrong pick misleads the farmer | M09.03, M12.01, M06.03, M08.05, M13.06 | (a) As specified: "লট ছাড়া" stock first, earliest expiry for items with expiry, oldest lot date for produce; server re-picks in the same store and flags `lot_repicked`; (b) no default for produce, the user must choose; (c) no re-pick: the named lot goes negative. Recommend (a), check in the pilot whether farmers want to choose the crop when selling | Product owner, accountant (G4) | Build of M09.03 (MS3) | New |
| OI-101 | When two people change the same record, should changes to different fields merge automatically, and which fields must be kept together? | Asking every time (MS2) annoys users and invites careless choices; merging without care can combine values that do not fit together | M25.04, M07.01, M05.02 and every pushable entity | (a) Merge different fields; the user chooses only for the same field and for broken rules (as specified, `sync.auto_merge` true); (b) always ask (`sync.auto_merge` false); (c) last change wins (rejected: loses data and relies on order of arrival). Recommend (a), with the groups of BR-M25.04-03 reviewed by each module owner | Product owner, tech lead | Build of M25.04 (MS3) | New |
| OI-102 | Is the low-stock level per business or per store, and does stock in expired lots count? | A farm with a rented store may run out at home while the store is full; expired seed is not usable stock | M09.04 | (a) One level per item for the whole business, expired lots left out (as specified); (b) levels per store (a new table, with M09.05 in R2). Recommend (a) for R1, ask in the pilot whether stores need their own levels | Product owner | Pilot | New |
| OI-103 | What may a person linked to a party see in R1: only the "যাচাই করা" badge, or also their own balance and statement with that business? | Seeing the figure avoids disputes and builds trust, but it is a read path across businesses (FR-M10.03-08), it shows the business's descriptions to an outsider, and the privacy notice must say so [UNVERIFIED] | M10.03, PG-A59, M26.04 | (a) badge only; (b) badge and statement when the business allows it, default on; (c) the same, default off. Recommend (b), with the lawyer checking the notice text and the security review of Part 6 §9 | Product owner, lawyer | MS3 build of M10.03 | New |
| OI-104 | Which date should an earlier balance of a party carry: the day it is entered, or the business's opening date of M13.08? | A fixed opening date gets locked once the lock date passes it, so parties found later could never get their old dues; the day entered keeps them out of locked periods but shows the due from that day only | M10.01, M13.08, PG-A50 | (a) the day entered, default today, changeable back to the day after the lock date; (b) always the business's opening date; (c) (b) while it is after the lock date, else (a). Recommend (a) | Accountant (G4) | MS3 | New |
| OI-105 | How should what a party owes the business be offset against what the business owes the same party (a customer who is also the landlord, a supplier who also buys crop)? | Without a document, farmers record a fake collection and a fake payment, which pass through the cashbook; R1 has set-off lines only on three types (M13.12), so other pairs (a customer who is owed wages, a borrower who also sells crop) cannot be offset | M10.02, M13.12, M13.04 | (a) R1 as written: set-off lines only on supplier payments (1100, M11.02), sales (2110, M13.05) and wage payments (1110, M07.03), other pairs shown as information; (b) add a voucher type `party_setoff` (Dr the payable / Cr the receivable, same party, no money) in MS3; (c) widen the M13.12 set-off list, for example collections against 2010. Recommend (b) in MS3 if the accountant agrees, else (a) | Accountant (G4), product owner | MS3 | New |
| OI-106 | Can a merge of two parties be undone? | A wrong merge mixes two people's dues; undoing it needs to know which later entries belong to whom | M10.01 | (a) final in R1, owner only, with a preview (as written); a wrong merge is fixed by reversing and re-entering the affected vouchers under a new party; (b) undo while no new entry carries the target since the merge, by reversing the merge entry and restoring the source. Recommend (a) in R1, (b) in R2 if pilots need it | Product owner, accountant | MS3 | OI-84 |
| OI-107 | Should transport and other costs paid on a purchase be added to the cost of the goods by default? | Added, the crop that uses the fertilizer carries the van fare and the stock value is the real cost; not added, transport shows as 5200 but crops look cheaper. A returned item leaves its share of the charge with the stock that remains | M11.01, M11.03, M11.04, M13.07 | (a) add to cost by default, with a switch per charge (recommended); (b) never add, always an expense; (c) an owner setting per business | Accountant | MS3 | New |
| OI-108 | When a purchase price is corrected after part of the goods was used, where does the difference go? | The used part was charged to crops at the wrong cost; R1 leaves the difference in the stock that remains, so the crop's cost is off by that amount while the total is right | M11.01, M13.07, M06.03 | (a) leave it in the remaining stock, as specified (simplest); (b) post the used share to the cycles that used it, which needs tracing each use; (c) post it to 5910. Recommend (a) in R1 and review with pilot data | Accountant | MS3 | New |
| OI-109 | Should one entry record inputs bought and applied on the same day ("কিনে সরাসরি জমিতে দিলাম")? | Farmers often buy at the bazar and apply at once; two entries (purchase, then input use) are more work and one is often forgotten | M11.01, M06.03 | (a) two entries, with an "এখনই ব্যবহার করলাম" follow-up after saving a purchase that opens the input-use form prefilled (recommended); (b) one combined document, which mixes two vouchers and their reversals; (c) post straight to the crop's expense, which breaks the rule that inputs are stock | Product owner, accountant | MS3 | New |
| OI-110 | Should supplier payments be matched to particular purchases (bill by bill), or only reduce the running balance? | Shops give a memo per purchase and sometimes ask which memo was paid; matching helps disputes and the age of dues (M13.04) but adds a step for farmers | M11.02, M13.04 | (a) running balance only, the oldest purchase treated as paid first for the age of dues (recommended for R1); (b) an optional choice of the purchases paid, stored as columns | Product owner | MS3 | New |

---

End of Part 4a. [Part 4b](SRS_R1_Part4b.md), delivered with this part, continues MS3 with M12 Sales, the MS3 part of M13 Accounting, M25.04 and M33.02.
