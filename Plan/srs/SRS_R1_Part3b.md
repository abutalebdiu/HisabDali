# Software Requirements Specification

## HisabDali (হিসাবডালি) — Release 1 (SME Core, Agriculture, AI entry beta)

### Part 3b of 6 — §3 Features for MS2: agriculture (Farm & Land, Crop Cycle, Labour & Machinery, Harvest)

| Item | Value |
|---|---|
| Document | SRS-R1, Part 3b of 6 |
| Version | 0.3, draft for review (corrections folded in v0.2, fold-review fixes in v0.3; see the version history in Part 1) |
| Date | 12 December 2026 (v0.1: 9 December 2026) |
| Builds on | [Part 1](SRS_R1_Part1.md) (conventions §3.0, roles §2, pages §4, data dictionary §5, OI-01 to OI-31), [Part 2a](SRS_R1_Part2a.md) (M01–M04, OI-32 to OI-48), [Part 2b](SRS_R1_Part2b.md) (MS1 core, OI-49 to OI-61) and [Part 3a](SRS_R1_Part3a.md) (MS2 shared core: M09.01–02, M13.07, M22.02–03, M25.02–06, M31.07, M33.01, M34.01, M41.01–03, OI-62 to OI-72) |
| Next part | Part 4: §3 features for MS3 |
| Status | Draft. Nothing here is approved until the product owner signs it off (OI-02). |

---

## Coverage of this part

MS2 has 27 sub-modules. Part 3a covered the 15 shared-core sub-modules. This part covers the 12 agriculture sub-modules, which are mostly screens and rules on top of the shared core.

| Module | Sub-modules in this part | Count | Left for MS3 (Part 4) |
|---|---|---|---|
| M05 Farm & Land | M05.01, M05.02, M05.03, M05.04 | 4 | — |
| M06 Crop Cycle & Activity | M06.01, M06.02, M06.04 | 3 | M06.03 input use |
| M07 Labor & Machinery | M07.01, M07.02, M07.04 | 3 | M07.03 advances and dues |
| M08 Harvest | M08.01, M08.03 | 2 | M08.02 lots, M08.04 yield and crop-wise cost, M08.05 other use |
| **Total** | | **12** | |

Together with Part 3a: 27 of 27 MS2 sub-modules.

## How to read a feature

Same as Parts 2a, 2b and 3a. Every feature starts with one header line: **ID · name · milestone · layer · owning module (key) · depends on · tables and entity types used**, followed by the 13 items in this order:

1. Description and user story · 2. Input fields · 3. Workflow and functional requirements · 4. Business rules · 5. Ledger and stock effect · 6. Status flow · 7. Permissions · 8. Messages · 9. Edge cases · 10. API · 11. Audit events · 12. AI · 13. Acceptance criteria

| Item | Meaning |
|---|---|
| API paths | Relative to `/api/v1`. Responses use the §3.0.2 envelope; samples show only `data`. `→` is the request body, `←` the response status and body. IDs are shortened with `…`. |
| Offline | "Offline: Y" means the field can be created or edited on the phone without internet and is sent by sync (§3.0.6, M25.05). |
| List responses | Samples of list endpoints show `items`, `totals` and `next_cursor` in one object for easy reading. On the wire `items` is the `data` array, and `totals` and `next_cursor` are in `meta` (§3.0.2); paging uses `limit` and `cursor`. |
| Typed routes | Farm screens use typed routes (`/farm-profile`, `/leases`, `/attendance`, `/wage-payments`, `/harvests`, `/calendar`, `/crop-task-templates`) that create or read the shared records (assets, schedules, activities, vouchers) with the type's rules and keys. Lists and details of the shared records use the generic roots of Part 3a (`/assets`, `/operations`, `/activities`, `/vouchers`), and every voucher is reversed through `/vouchers/{id}/reverse` (M13.11). |
| Generic engines | The farm features reuse the engines of Part 3a and do not repeat them: assets (M33.01), documents (M34.01), operations, activities and schedules (M41.01–03), stock (M09.01–02), costing (M13.07), forms (M31.07), duplicate checks (M25.03) and notifications (M22.02). A feature here states only what is farm-specific and names the engine rule it relies on. |
| Sample data | Names, numbers and amounts are samples, chosen for easy arithmetic; quantities per area are not meant as real yields. The pilot upazila is open (OI-26) and written `<pilot upazila>`. The product name is HisabDali (হিসাবডালি). Template variable `{app}` uses the message locale (§7.1). Agronomy timings and local land-unit sizes are marked [UNVERIFIED] until an expert or a field check confirms them. |
| Posting examples | Every money example balances and shows the debit and credit totals. Account codes are from the farm chart in Part 1 §5.6, which is [PROPOSED-G4]. Every posting rule in this part waits for the accountant's approval (OI-04, gate G4). |
| NTF IDs | Notification IDs reserved here are specified fully in Part 6 §7 under the same IDs. |

Settings marked [PROPOSED] are stored in `platform_settings` so an admin can change them without a release (M24.01). Every change is audited.

### Sample farm used in the examples

| Item | Sample |
|---|---|
| Business and people | Business "রহিম খামার" (owner রহিম, manager সেলিম); phone device code K7Q2; fiscal year 2026–27 (`26` in numbers) |
| Plots | PL-001 "উত্তরের জমি", own, 33 শতাংশ · PL-002 "পুকুর পাড়ের জমি", 40 শতাংশ, lease from করিম মিয়া 01/07/2026–30/06/2027, ৳12,000.00 a year in advance · PL-003 "নদীর ধারের জমি", borga from হাসান আলী, landlord's share 50%, 40 শতাংশ · PL-004 "বাড়ির পেছনের জমি", own, ২ বিঘা (added offline on 30/11/2026) · PL-005 "বিলের জমি", lease from আবুল কাশেম |
| Crop cycles | CC-26-K7Q2-0003 "আমন ২০২৬ – উত্তরের জমি" (ব্রি ধান ৪৯, planned 2,400 kg; harvested 20/11/2026 and 28/11/2026; completed 05/12/2026) · CC-26-K7Q2-0005 "আমন ২০২৬ – নদীর ধারের জমি" (borga on PL-003, বিনা ধান ৭; harvested 25/11/2026) · CC-26-K7Q2-0007 potato on PL-002 (ডায়মন্ড, 20/11/2026 to 28/02/2027, 40 শতাংশ, expected 3,600 kg, budget ৳60,000.00) · CC-26-K7Q2-0010 সরিষা and CC-26-K7Q2-0011 মসুর ডাল (planned on PL-001 from 12/12/2026) |
| People, machine and stores | Workers জলিল, কালাম, আমেনা; tractor owner বাবুল (hired in); neighbour মতিন (hires MC-001) · MC-001 power tiller, own · stores "বাড়ি" (main), "হাটের গুদাম" (rented) and "মাঠ" (field) |
| Lock date | 30/11/2026 where an example needs one (as in Parts 2b and 3a) |

### Postings introduced in this part

All [PROPOSED-G4]; the posting service of the Ledger module writes them (BR-POST-09).

| Rule key | Voucher | Debit | Credit | Dimensions | Feature |
|---|---|---|---|---|---|
| `wage_bill.v1` | `wage_bill` WB, linked to a `labour_attendance` activity | 5140 Wages | 2020 Wages payable (worker party) | `operation_id` of the cycle; none for farm-wide work (OI-83) | M07.02 |
| `wage_payment.v1` | `wage_payment` WP | 2020 Wages payable (worker party) | A payment account (1010, 1020, 1030 or another cash, bank or mobile-wallet account) | — | M07.02 (from MS3 payments post by `wage_payment.v2`, BR-M07.03-01) |
| `expense.v1` | `expense` EX, linked to a `machine_use` hired in | 5160, 5130, 5200 or 5150 by kind of work (OI-86) | Paid part: a payment account (1010, 1020, 1030 or another cash, bank or mobile-wallet account); unpaid part: 2010 Payable (machine owner) | `operation_id` of the cycle | M07.04 |
| `income.v1` | `income` IN, linked to a `machine_use` hired out | Received part: a payment account (as for `expense.v1`); unpaid part: 1100 Receivable (hirer) | 4030 Machine hire income | `asset_id` of the machine | M07.04 |
| `harvest.v1` | `harvest` HV | 1210 Produce stock | 5900 Crop cost moved to stock | `operation_id` and plot `asset_id`; amount from `CostingService::harvestEstimate`, by-products ৳0.00 (OI-63) | M08.01 |

Nothing in M05, M06.01, M06.02, M06.04 or M08.03 posts. Land held on lease or borga never enters the books (MOD M05), rent is paid through M13.03 in MS3, and the landlord's share is handed over through M08.05 in MS3.

---

## 3.19 M05 · Farm & Land (`agri.farm`) — MS2 part

| Item | Value |
|---|---|
| Release and milestone | R1 · MS2 (M05.01, M05.02, M05.03, M05.04: the whole module) |
| Actors | Owner, Manager, Data entry, Viewer (farmer and staff) |
| Depends on | M02.01 (business and its settings), M03.06 and M03.08 (location and GPS), M04.03 (area units), M31.06 and M31.07 (type fields), M33.01 (a plot is an asset of type `land`), M34.01 (documents and photos), M41.03 (lease due dates), parties (landlords; the MS2 party subset in M07.01) |
| Tables | `assets` (type `land`), `businesses.settings` (farm profile keys), `attachments`, `documents`, `schedules` (`lease_due`), `parties`, `party_roles`; `operations` read for land in use |
| Switch off | Yes (owner), but refused while `agri.crop_cycle` is on, because M06 depends on M05 (FR-M31.03-R02). Plots and papers stay and come back when it is switched on; `core.asset` cannot be switched off while M05 is on (§2.2) |

Module rules that apply to every feature here (MOD M05): a plot is an asset of type `land`, so codes, ownership, counterparty, archive and delete follow M33.01 and are not repeated; land held on lease or borga is in the register for convenience only and is never an asset in the books (no 1410 entry), and even owned land reaches the books only through the opening balance or a purchase (BR-M33.01-04); area is entered in the farmer's unit and always kept in শতাংশ (`area_dec`) for sums and per-area figures; nothing in this module posts to the ledger or moves stock.

### M05.01 · Farm profile

**M05.01 · Farm profile · MS2 · Agri · M05 (`agri.farm`) · depends on M02.01, M04.03, M31.06, M31.07, M33.01, M34.01, M41.01 · tables `businesses` (`settings` keys of `agri.farm`), `attachments` (owner `business`), `assets` and `operations` (read for totals) · entity type `business/farm`**

**1. Description and user story**

The farm profile (PG-A16) is the front page of the farm: its name and area (from the business, M02.01), up to five photos, four farm facts, and totals worked out from the plots: land by how it is held, land under crop now, land planned, land lying free, and the main crops of the last twelve months. The business name, location and settings stay in M02.01; this feature adds only what is particular to a farm. Totals are never typed or stored; they come from the plots (M05.02) and crop cycles (M06.01), so they cannot drift from them.

As a farmer, I want to see at a glance how much land I farm and how much of it is my own so that I can answer a lender or an agriculture officer without counting on my fingers. Example (sample): on 25/11/2026 রহিম opens "খামারের তথ্য" for "রহিম খামার" and sees: নিজের ১.০০ বিঘা, লিজ নেওয়া ১.২১ বিঘা, বর্গা নেওয়া ১.২১ বিঘা, মোট ৩.৪২ বিঘা (১১৩ শতাংশ); চাষ চলছে ১১৩ শতাংশ; প্রধান ফসল ধান, আলু.

As a manager, I want to record that four family members work on the farm so that the owner remembers the unpaid family labour when judging the wage cost, which shows only paid workers.

**2. Input fields** (PG-A16 "বদলান"; the facts are type fields of entity `business`, type `farm`, rendered by M31.07)

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `name`, `location_id`, `address_line` | খামারের নাম, এলাকা, ঠিকানা / Farm name, area, address | read-only here | — | Edited in PG-A61 by the owner (M02.01) | From the business | — | `businesses` columns | Shown from cache |
| `settings.farming_since` | কত সাল থেকে চাষ করছেন / Farming since | integer | N | 1940 to the current year in Asia/Dhaka (BR-M05.01-02) | — | — | `businesses.settings` (ladder step 2) | N (online) |
| `settings.family_workers` | পরিবারের কয়জন খামারে কাজ করেন / Family members working on the farm | integer | N | 0–50 | — | — | `businesses.settings` | N (online) |
| `settings.usual_market` | সাধারণত কোন হাটে বিক্রি করেন / Usual market | text | N | ≤ 80 characters after BR-TXT-01 | — | — | `businesses.settings` | N (online) |
| `settings.farm_note` | খামার সম্পর্কে / About the farm | long text | N | ≤ 500 characters | — | — | `businesses.settings` | N (online) |
| `photos[]` | খামারের ছবি / Farm photos | camera or gallery | N | 0–5 files, M34.01 rules; the first is the cover | — | Same file once (M25.03) | `attachments` with `owner_type` `business` | Y (upload queue, M25.02) |
| `version` | — | integer | Y for update | FR-ID-05; the business's version | — | — | `businesses.version` | — |

Computed on read (never stored): plot count; `area_dec` totals of active plots by ownership; under crop now; planned; free; main crops (FR-M05.01-05 to -07).

Where the data lives, and why. The four facts are descriptive: nothing joins, filters, sums or posts on them, so by the column ladder (D-2) they are JSONB step 2. They go into the existing `businesses.settings` as `field_definitions` rows of entity `business`, type `farm`, module `agri.farm`, so no column is added, the form is generated (M31.07), and phones receive them with `business_config` (M25.05). Which facts to keep is open [PROPOSED, OI-73]. Main crops are computed from crop cycles instead of being picked, because a crop picker would be a reference stored in JSONB, which field definitions do not allow (FR-M31.07-R01) [PROPOSED].

**3. Workflow and functional requirements**

View (PG-A16, every member with `agri.farm.farm.view`; works offline from cached data):

1. Header card: cover photo, farm name, village and upazila, "কত সাল থেকে" and "পরিবারের সদস্য" when filled.
2. Land card: one line per ownership held (নিজের, লিজ নেওয়া, বর্গা নেওয়া) and the total, in the business's land display unit with শতাংশ in brackets; then "চাষ চলছে", "পরিকল্পনায়" and "ফাঁকা"; a tap opens the plot list (PG-A17) filtered by that ownership.
3. Crops card: up to three main crops with their area; a tap opens the crop cycle list (PG-A20) filtered by crop.
4. Facts card: usual market and the note.

Edit (Owner or Manager, online): "বদলান" opens the generated form of the four facts → `PATCH /businesses/{b}/farm-profile` with `version`. Offline the button shows `core.common.internet_required`. The farm name and area show "বদলান" only to the owner, which opens PG-A61 (M02.01); others see MSG-M05.01-03.

Photos: "ছবি যোগ" and "মুছুন" follow M34.01 and work offline; the first photo is the cover, and "কভার করুন" on another photo moves it first.

Web: PG-W04 shows the same land and crops cards in a side panel above the plot table; the facts are edited there in a panel with the same rules.

FR-M05.01-01. PG-A16 shall show the business name and location from M02.01, the farm facts, the cover photo and the computed totals; viewing shall work offline from cached data.

FR-M05.01-02. The farm facts shall be `field_definitions` of entity `business`, type `farm`, module `agri.farm`, stored in `businesses.settings` and validated by `FieldValidator` (M31.06).

FR-M05.01-03. The facts shall be written only through `PATCH /businesses/{b}/farm-profile`, with `agri.farm.farm.update`; `POST /businesses` and `PATCH /businesses/{b}` (M02.01) shall refuse `agri.farm` keys in `settings` with `VALIDATION_FAILED` and MSG-M05.01-07 (FR-M02.01-04) [PROPOSED].

FR-M05.01-04. Editing the facts shall be online only and shall check the business `version` (FR-ID-05); a stale version returns `VERSION_CONFLICT` with the current record and MSG-M02.01-07.

FR-M05.01-05. Land totals shall be computed at read time from active assets of type `land`: Σ `area_dec` per `ownership` and in total; archived and deleted plots are left out. Land the farmer owns but gives out on lease or borga counts as `own` in R1 (OI-91).

FR-M05.01-06. Land in use shall be computed from crop cycles that are not deleted: under crop now = Σ `operations.area_dec` of cycles in `active` or `harvesting`; planned = Σ of cycles in `planned`; free = max(0, total − under crop now).

FR-M05.01-07. Main crops shall be up to `farm.main_crops_max` crops (a variety counts under its crop, `items.parent_id`), ranked by Σ `operations.area_dec` of crop cycles started (`started_on`, else `planned_start_on`) within the last `farm.main_crops_days` days, then by name; abandoned cycles count, because the crop was grown [PROPOSED].

FR-M05.01-08. Totals shall be shown in the business setting `area_display_unit` (M02.01), as round₂(total ÷ factor in force today), with the শতাংশ figure beside it; when that unit has no factor, totals are shown in শতাংশ with MSG-M05.01-06. Each displayed line is converted from its own শতাংশ total; displayed lines are never added up.

FR-M05.01-09. On the phone, totals shall be computed from local data and shall include plots and cycles not yet sent, with MSG-M05.01-05 shown while any are included; after sync they equal the server's.

FR-M05.01-10. Farm photos shall be 0–5 attachments with `owner_type` `business`, following M34.01; adding needs `core.document.document.create` and removing needs `core.document.document.delete`, as for plot photos (§2.3 row "Documents and photos", M05.04).

FR-M05.01-11. The usual market shall be the default of the sale's market field (voucher type `sale`, `market_name`) when sales arrive in MS3 (M12) [PROPOSED].

**4. Business rules**

BR-M05.01-01. Totals example (sample) on 25/11/2026. Plots: PL-001 own 33.0000 শতাংশ; PL-002 lease 40.0000; PL-003 borga 40.0000. Cycles: CC-26-K7Q2-0003 on PL-001 is `harvesting` (first harvest 20/11/2026), area 33.0000; CC-26-K7Q2-0007 on PL-002 is `active` (started 20/11/2026), area 40.0000 (the cycle's area defaults to the plot's area, M06.01); CC-26-K7Q2-0005 on PL-003 is `harvesting` (harvested 25/11/2026), area 40.0000. Display unit বিঘা at 33 শতাংশ (`<pilot upazila>` value, BR-M04.03-01).

| Line | শতাংশ | Shown in বিঘা = round₂(শতাংশ ÷ 33) |
|---|---|---|
| নিজের | 33.0000 | 1.00 |
| লিজ নেওয়া | 40.0000 | 1.21 (1.2121…) |
| বর্গা নেওয়া | 40.0000 | 1.21 (1.2121…) |
| মোট | 113.0000 | 3.42 (3.4242…) |
| চাষ চলছে | 33.0000 + 40.0000 + 40.0000 = 113.0000 | 3.42 (3.4242…) |
| পরিকল্পনায় | 0.0000 | 0.00 |
| ফাঁকা | max(0, 113.0000 − 113.0000) = 0.0000 | 0.00 |

Main crops: ধান 73.0000 (ব্রি ধান ৪৯ and বিনা ধান ৭ → ধান), আলু 40.0000 (ডায়মন্ড → আলু).

BR-M05.01-02. Year check: the year may not be after the current year in Asia/Dhaka. On 09/12/2026, "২০২৭" is refused with MSG-M05.01-02 and "২০০৮" is stored as 2008. The definition carries `min` 1940 and `max` 2100; the service adds the current-year check, so the definition never needs a yearly change.

BR-M05.01-03. Unsent example (sample): on 30/11/2026 a data-entry user adds "বাড়ির পেছনের জমি", own, ২ বিঘা, offline. That phone shows মোট 179.0000 শতাংশ (113 + 66, the new plot's শতাংশ estimated with the cached factor and marked "আনুমানিক", BR-M31.07-05) with MSG-M05.01-05; the web shows 113.0000 until the plot arrives and becomes PL-004.

BR-M05.01-04. Family members are information only: no cost is posted for family labour and the cycle's profit (M13.07) does not include it. This is why the fact is shown next to the wage figures where those appear.

**5. Ledger and stock effect:** None.

**6. Status flow:** No status of its own; the business status is M02.01's.

**7. Permissions**

| Key | Label (BN / EN) | Owner | Manager | Data entry | Viewer |
|---|---|---|---|---|---|
| `agri.farm.farm.view` | খামারের তথ্য দেখা / View farm profile | ✓ | ✓ | ✓ | ✓ |
| `agri.farm.farm.update` | খামারের তথ্য বদলানো / Edit farm facts | ✓ | ✓ | — | — |

The rows follow the §2.3 row "Farm, plots, ownership". The farm name, area and address keep `core.business.profile.update` (owner only, M02.01).

**8. Messages**

| ID | Key | Bangla | English |
|---|---|---|---|
| MSG-M05.01-01 | `agri.farm.farm.saved` | খামারের তথ্য সংরক্ষিত হয়েছে | Farm details saved |
| MSG-M05.01-02 | `agri.farm.farm.year_invalid` | চাষ শুরুর সাল ১৯৪০ থেকে এ বছরের মধ্যে হতে হবে | The year must be between 1940 and this year |
| MSG-M05.01-03 | `agri.farm.farm.owner_edits_name` | খামারের নাম ও এলাকা শুধু মালিক বদলাতে পারেন | Only the owner can change the farm's name and area |
| MSG-M05.01-04 | `agri.farm.farm.no_plots` | জমি যোগ করলে এখানে মোট জমির হিসাব দেখা যাবে | Add plots to see your land totals here |
| MSG-M05.01-05 | `agri.farm.farm.includes_unsent` | না-পাঠানো জমি ও চক্রসহ হিসাব | Totals include plots and cycles not yet sent |
| MSG-M05.01-06 | `agri.farm.farm.display_unit_missing` | জমি দেখানোর এককের মাপ ঠিক করা নেই, তাই শতাংশে দেখানো হলো | The land display unit has no value set, so land is shown in decimals |
| MSG-M05.01-07 | `agri.farm.farm.use_farm_page` | এই তথ্য "খামারের তথ্য" পাতা থেকে বদলাতে হবে | This must be changed on the farm profile page |

**9. Edge cases**

| Category | Case | Expected behaviour |
|---|---|---|
| Empty data | A new farm with no plots and no facts | Land card shows ০ with MSG-M05.01-04 and "নতুন জমি"; facts show "—"; crops card hidden |
| Duplicates | The facts save is retried after a timeout | Same `Idempotency-Key` → the first result is replayed (FR-ID-04); one change, one audit event |
| Duplicates | The same photo is added twice | Kept once (UNIQUE `owner_type`, `owner_id`, `sha256`, M25.03) |
| Deleting a referenced record | The cover photo is removed | The next photo becomes the cover; with none left, the header shows the farm's initial letter |
| Deleting a referenced record | PL-003 is archived or deleted | It leaves the totals at once; its past cycles still count for main crops |
| Cancellation | The manager leaves the facts form without saving | Nothing changes (no draft: the form edits an existing record, M31.07) |
| Concurrency | The owner renames the farm in PG-A61 while the manager saves the facts with the same `version` | The second save gets `VERSION_CONFLICT` with MSG-M02.01-07 and the current record; the manager saves again |
| 7 days offline | A manager is offline for a week | PG-A16 opens from cache with local totals (MSG-M05.01-05 if unsent plots exist); "বদলান" shows `core.common.internet_required`; photos can be added and wait in the upload queue |
| Module disabled | The owner switches `agri.farm` off (allowed only after `agri.crop_cycle` is off) | PG-A16 leaves the menu; the API returns `MODULE_DISABLED`; the facts stay in `settings` and show again when it is switched on |
| Permission removed | A manager's role loses `agri.farm.farm.update` | "বদলান" is hidden after the next configuration refresh (photo buttons follow the `core.document` keys); a direct PATCH returns `FORBIDDEN` |
| Closed period | — | N/A: nothing here is dated or posted |
| Mixed digits | "২০০৮", "4", "১২" typed in the facts | Stored 2008, 4 and 12; shown in the user's digits (BR-TXT-03) |
| Very large values | 500 active plots, some of 100,000 একর | Totals are SQL sums over `assets.area_dec` (up to 10,000,000.0000 শতাংশ per plot, within `numeric(14,4)` for the sum of 500); `family_workers` 51 is refused with `core.validation.max` |

**10. API**

```
GET /businesses/{b}/farm-profile                                        agri.farm.farm.view
← 200 { "business": { "id": "…f001", "name": "রহিম খামার", "location": { "id": "…v001", "label_bn": "…" }, "version": 7 },
        "profile": { "farming_since": 2008, "family_workers": 4, "usual_market": "<sample হাট>", "farm_note": null },
        "photos": [ { "attachment_id": "…t31", "upload_status": "uploaded" } ],
        "totals": { "plots": 3,
                    "area_dec": { "own": "33.0000", "lease": "40.0000", "borga": "40.0000", "total": "113.0000" },
                    "under_crop_dec": "113.0000", "planned_dec": "0.0000", "free_dec": "0.0000",
                    "display_unit": "bigha", "display_factor": "33.000000",
                    "main_crops": [ { "item_id": "…c01", "name_bn": "ধান", "area_dec": "73.0000" },
                                    { "item_id": "…c21", "name_bn": "আলু", "area_dec": "40.0000" } ] } }

PATCH /businesses/{b}/farm-profile                                      agri.farm.farm.update
→ { "version": 7, "profile": { "family_workers": 4, "usual_market": "<sample হাট>" } }
← 200 { …as GET, "business": { …, "version": 8 } }
Errors: VALIDATION_FAILED (MSG-M05.01-02), UNKNOWN_FIELD, VERSION_CONFLICT, FORBIDDEN, MODULE_DISABLED, BUSINESS_SUSPENDED

PATCH /businesses/{b}  with "settings": { "family_workers": 4 }          (M02.01)
← 422 VALIDATION_FAILED, field "settings.family_workers", MSG-M05.01-07
```

Photos use the M34.01 attachment calls with `owner_type` `business`.

**11. Audit events:** `agri.farm.farm.updated` (old and new values of the changed facts), `core.document.attachment.created` and `.deleted` for photos (M34.01).

**12. AI:** No.

**13. Acceptance criteria**

AC-M05.01-01. Given the plots and cycles of BR-M05.01-01 and the display unit বিঘা at 33 শতাংশ, when রহিম opens PG-A16 on 25/11/2026, then the land card shows নিজের ১.০০, লিজ নেওয়া ১.২১, বর্গা নেওয়া ১.২১ and মোট ৩.৪২ বিঘা (১১৩ শতাংশ), চাষ চলছে ১১৩ শতাংশ, ফাঁকা ০ শতাংশ, and main crops ধান then আলু.

AC-M05.01-02 (negative). Given today is 09/12/2026, when a manager saves "কত সাল থেকে" = ২০২৭, then the server returns `VALIDATION_FAILED` with MSG-M05.01-02 and the business `version` does not change.

AC-M05.01-03 (negative). Given a data-entry user, when that user calls `PATCH /businesses/{b}/farm-profile`, then the server returns `FORBIDDEN` and nothing changes; when the owner sends `family_workers` through `PATCH /businesses/{b}`, then MSG-M05.01-07 is returned.

AC-M05.01-04 (offline). Given a data-entry user adds "বাড়ির পেছনের জমি" (২ বিঘা) offline on 30/11/2026, when PG-A16 is opened on that phone before sync, then মোট is 179.0000 শতাংশ with MSG-M05.01-05, while the web shows 113.0000 until the plot is synced.

AC-M05.01-05 (concurrency). Given the business is at version 7, when the owner renames the farm (version 8) and the manager then saves the facts with version 7, then the manager gets `VERSION_CONFLICT` with MSG-M02.01-07 and the version 8 record.

---

### M05.02 · Plot: area, unit and location

**M05.02 · Plot: area, unit and location · MS2 · Agri · M05 (`agri.farm`) · depends on M33.01, M04.03, M03.06, M03.08, M31.07, M41.01, M34.01 · tables `assets` (type `land`), `unit_conversions` (read), `operations` (read) · entity type `asset/land`**

**1. Description and user story**

A plot (জমি) is a piece of land the farm works, whoever owns it. M33.01 gives every asset its code, ownership, counterparty, archive and delete; M05.03 adds the lease and borga terms; M05.04 the papers. This feature adds what makes a plot a plot: its area entered in the farmer's own unit (শতাংশ, বিঘা, কাঠা, একর and others) and kept in শতাংশ, its place (village, optional GPS point), its land details (level, soil, irrigation, mouza, dag, khatian), and how much of it is under crop now. It also gives the plot list (PG-A17), form (PG-A18), detail (PG-A19) and the web table (PG-W04).

How big a বিঘা or কাঠা is differs from area to area; the value used comes from M04.03 (business, then location, then platform) and is [UNVERIFIED] until the pilot area's values are confirmed (OI-05).

As a farmer, I want to enter my land the way I say it, "২ বিঘা", so that I do not have to convert it, while the app still adds all my land correctly. Example (sample): রহিম's manager adds "বাড়ির পেছনের জমি", own, ২ বিঘা, mouza "চরপাড়া", dag "৩১২"; with বিঘা = 33 শতাংশ in `<pilot upazila>` it is stored as 66.0000 শতাংশ.

As an owner, I want each plot to show what is growing on it and how much of it is free so that I can plan the next season.

**2. Input fields** (PG-A18; core fields are M33.01's, ownership terms M05.03's; type fields from the Part 1 seed, rendered by M31.07 in `sort` order, BR-M31.07-01)

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `name` | জমির নাম / Plot name | string | Y | M33.01 (2–100 characters) | — | Active plots of the business (M33.01) | `assets.name` | Y |
| `area_value` | জমির পরিমাণ / Area | number | Y | > 0 to 100,000, 4 decimals (seed) | — | — | `assets.attributes.area_value` | Y |
| `area_unit` | একক / Unit | unit | Y | An `area` unit with a factor in force for the business on the save date (BR-UNIT-01); others disabled with MSG-M04.03-03; one unit per plot (OI-74) | The business's `area_display_unit` if it has a factor, else `decimal` | — | `assets.attributes.area_unit` | Y |
| `area_dec` | শতাংশে / In decimals | number, system | — | round₄(`area_value` × factor), by the server (FR-M04.03-06) | — | — | `assets.attributes.area_dec` → generated `assets.area_dec` | Estimate on the phone |
| `area_factor` | — (system) | number, system | — | The factor used, 6 decimals (FR-M04.03-03) | — | — | `assets.attributes.area_factor` (seed addition) | Set by the server |
| `ownership`, `counterparty_party_id`, `share_pct`, `lease_from`, `lease_to` | কীভাবে আছে … / Held as … | — | — | M33.01 and M05.03 | `own` | — | `assets` | Y |
| `location_id` | কোথায় / Location | location picker (PG-A12) | N | Union level or below (M03.06) | The business's location | — | `assets.location_id` | Y |
| `lat`, `lng` | জমির অবস্থান (GPS) / Plot GPS point | GPS button | N | M03.08 bounds; both or neither | — | — | `assets.lat`, `assets.lng` | Y |
| `land_class` | জমির ধরন / Land level | select | N | Seed options (উঁচু … নিচু) | — | — | `assets.attributes` | Y |
| `soil_type` | মাটির ধরন / Soil | select | N | Seed options | — | — | `assets.attributes` | Y |
| `irrigation_source` | সেচের উৎস / Irrigation source | select | N | Seed options | — | — | `assets.attributes` | Y |
| `mouza` | মৌজা / Mouza | text | N | ≤ 80 characters | — | — | `assets.attributes` | Y |
| `dag_no` | দাগ নম্বর / Plot (dag) no. | text | N | ≤ 40 characters; digits stored as ASCII (BR-M05.02-06) | — | Warning only (BR-M05.02-06) | `assets.attributes` → generated `assets.dag_no` (addition) | Y |
| `khatian_no` | খতিয়ান নম্বর / Khatian no. | text | N | ≤ 40 characters; digits stored as ASCII | — | — | `assets.attributes` | Y |
| `acquired_on`, `cost` | কবে থেকে, কেনার দাম / Since, purchase cost | — | N | M33.01 (cost for own land only, information only) | — | — | `assets` | Y |
| `version` | — | integer | Y for update | FR-ID-05 | — | — | `assets.version` | Y |

**3. Workflow and functional requirements**

Create and edit (PG-A18, offline allowed):

1. From PG-A17 "নতুন জমি", or from the plot picker of the crop cycle form (M06.01) "নতুন জমি", which returns to the cycle with the new plot chosen.
2. Section "জমি": name, area and unit. Below the area the phone shows "= {dec} শতাংশ" with "আনুমানিক" (MSG-M31.07-10), worked out with the cached factor (BR-M31.07-05), until the server's value arrives.
3. Section "কীভাবে আছে": ownership, landlord, share or lease dates (M33.01, M05.03).
4. Section "কোথায়": location picker (default the business's area) and "এখানকার অবস্থান নিন" (M03.08, with MSG-M03.08-01 the first time).
5. Section "আরও তথ্য (ঐচ্ছিক)" (MSG-M31.07-01), closed by default: land level, soil, irrigation, mouza, dag, khatian.
6. Save: checks of BR-M05.02-04 (area below land in use) and BR-M05.02-06 (same dag) ask first; then the plot is written locally with a provisional code and one op (M33.01).
7. Server: M33.01 checks, then the area conversion (FR-M05.02-03), then the code.

List (PG-A17): summary strip with the land totals by ownership (as M05.01); one card per plot with name, code, area in the display unit with শতাংশ, ownership chip with the landlord's name, current crop, the "পুরনো মাপে" mark and the not-sent dot; filter chips নিজের, লিজ, বর্গা, বন্ধ করা, পুরনো মাপে; search by name, code, mouza or dag; sort by name, code or area.

Detail (PG-A19): header with code, name, area, ownership and landlord, village, "ম্যাপে দেখুন" when a GPS point exists; line MSG-M05.02-08 with land under crop, planned and free; sections "এখনকার চাষ" (cycles in `planned`, `active`, `harvesting`, with crop, area and status), "আগের চাষ" (completed and abandoned cycles by season), "কাগজপত্র" (M05.04), "তথ্য" (type fields, M31.07). Actions: বদল, "নতুন চক্র" (M06.01 with this plot), বন্ধ করুন and মুছুন (M33.01). Profit by cycle on this screen comes with M33.02 in MS3.

Recompute after a factor change: one plot through "নতুন মাপে হিসাব" on its detail (an ordinary edit that sends the area again; offline allowed), or all marked plots at once from the list's ⋮ menu (online, MSG-M05.02-03).

Web (PG-W04): a table with code, name, area in the display unit, শতাংশ, ownership, from whom, mouza, dag, current crop and status; a totals row per ownership and in total; the same filters and search; the farm summary panel of M05.01; "Export" (CSV).

FR-M05.02-01. The plot form shall be the M33.01 asset form for type `land` with the sections and order of the workflow above; type fields come from the definitions (M31.07).

FR-M05.02-02. The unit picker shall list area units in the business's picker order (M04.06 `units.pickers.area`), enabling only those with a factor in force for the business (BR-UNIT-01); a disabled unit shows MSG-M04.03-03, and the server refuses it with `VALIDATION_FAILED`.

FR-M05.02-03. Every save that carries `area_value` or `area_unit` shall make the server compute `area_dec` = round₄(`area_value` × factor) and store `area_factor`, using the factor in force on the save date: the Asia/Dhaka date of `device_time` for an op from a phone, the server date for a web save (FR-M04.03-01). A save without those two fields keeps the stored area.

FR-M05.02-04. A later change of a factor shall never change a stored plot (FR-M04.03-03). A plot whose `area_factor` differs from the factor now in force for its unit shall show MSG-M05.02-02 in the list and detail and be found by the "পুরনো মাপে" filter.

FR-M05.02-05. A user with `agri.farm.plot.update` shall be able to recompute one plot (sending its area again) or all marked plots in one request; each recomputed plot gets a new `version` and the audit event `agri.farm.plot.area_recomputed`; a plot whose unit no longer has a factor is skipped with MSG-M05.02-09. Crop cycles keep their own area (`operations.area_dec`).

FR-M05.02-06. For each plot, land under crop shall be Σ `operations.area_dec` of its crop cycles in `active` or `harvesting`, planned the Σ of those in `planned`, and free = max(0, `area_dec` − under crop).

FR-M05.02-07. When land under crop is more than the plot's area, the detail shall show MSG-M05.02-06 [PROPOSED]; nothing is refused, because two crops can share land at once and the per-area figures of a cycle use the cycle's own area.

FR-M05.02-08. Saving a plot with an area below its land under crop shall first show MSG-M05.02-05 (phone and web); once confirmed the server accepts it and changes no cycle.

FR-M05.02-09. When the same mouza and dag number exist on another active plot of the business, the form shall show MSG-M05.02-07 before saving and the server shall return the warning `same_dag` with the other plot's ID; neither refuses (BR-M05.02-06).

FR-M05.02-10. Digits in `dag_no` and `khatian_no` shall be stored as ASCII and shown in the user's digits; search on the list matches either digit set [PROPOSED].

FR-M05.02-11. GPS shall follow M03.08: optional, asked only when the user taps the button, never changing `location_id`; "ম্যাপে দেখুন" passes the point to the phone's map app; the point is never exported or shown outside the business (BR-M03.08-02, OI-43).

FR-M05.02-12. The list, detail and web table shall show areas in the business's `area_display_unit` as round₂(`area_dec` ÷ factor in force today) with the শতাংশ figure beside it, falling back to শতাংশ when the display unit has no factor (MSG-M05.01-06).

FR-M05.02-13. The web export shall give a CSV (UTF-8 with BOM, as M24.03) of the filtered table, without GPS, to holders of `agri.farm.plot.export`, and write the audit event `agri.farm.plot.exported`.

**4. Business rules**

BR-M05.02-01. Conversion examples (sample, factors of BR-M04.03-01; 1 একর = 100 শতাংশ from the platform):

| Plot | Entered | Factor in force (source) | `area_dec` |
|---|---|---|---|
| PL-001 "উত্তরের জমি" | 33 শতাংশ | 1 (base unit) | 33.0000 |
| PL-002 "পুকুর পাড়ের জমি" | 40 শতাংশ | 1 (base unit) | 40.0000 |
| PL-003 "নদীর ধারের জমি" | 40 শতাংশ | 1 (base unit) | 40.0000 |
| PL-004 "বাড়ির পেছনের জমি" | ২ বিঘা | 33.000000 (`<pilot upazila>`) | round₄(2 × 33) = 66.0000 |
| (any) | ০.২৫ একর | 100.000000 (platform) | round₄(0.25 × 100) = 25.0000 |
| (any) | ৩ কাঠা | none | Refused: কাঠা disabled with MSG-M04.03-03 |

BR-M05.02-02. Factor change example (separate sample; the other examples of this part keep 1 বিঘা = 33 শতাংশ). PL-004 was saved offline on 30/11/2026 as ২ বিঘা. On 05/12/2026 the owner sets the business value of বিঘা to 30 শতাংশ from 05/12/2026 (M04.03; MSG-M04.03-04 says earlier entries keep the old value). The phone's op reaches the server on 06/12/2026: the save date is 30/11/2026, so the factor is 33 and `area_dec` = 66.0000, and PL-004 is marked at once with MSG-M05.02-02 ("১ বিঘা = ৩৩ শতাংশ ধরে হিসাব; এখন ১ বিঘা = ৩০ শতাংশ"). On 09/12/2026 the owner taps "নতুন মাপে হিসাব": `area_dec` = round₄(2 × 30) = 60.0000, `area_factor` 30.000000, the version rises by one, and the audit event holds 66.0000 → 60.0000. A crop cycle on PL-004, if any, keeps its own area until it is edited in M06.01.

BR-M05.02-03. Land in use example on 25/11/2026 (cycles of BR-M05.01-01):

| Plot | Area | Under crop | Planned | Free |
|---|---|---|---|---|
| PL-001 | 33.0000 | 33.0000 (CC-26-K7Q2-0003, `harvesting`) | 0.0000 | 0.0000 |
| PL-002 | 40.0000 | 40.0000 (CC-26-K7Q2-0007, `active`) | 0.0000 | 0.0000 |
| PL-003 | 40.0000 | 40.0000 (CC-26-K7Q2-0005, `harvesting`) | 0.0000 | 0.0000 |

If a second cycle of 10 শতাংশ were started on PL-002 (for example onions between the potato rows), under crop would be 50.0000 and the detail would show MSG-M05.02-06 with "১০"; nothing would be refused.

BR-M05.02-04. Area below land in use example: on 09/12/2026 the owner corrects PL-002 from 40 to 35 শতাংশ after measuring, while CC-26-K7Q2-0007 (`active`, 40.0000) is running. The form shows MSG-M05.02-05 ("৪০ … ৩৫"); after "সংরক্ষণ" PL-002 is 35.0000 and the cycle stays 40.0000, so the detail shows MSG-M05.02-06 with "৫" until the cycle's area is corrected (M06.01). "বাতিল" changes nothing.

BR-M05.02-05. Display example: PL-002 at 40.0000 with display unit বিঘা at 33 → "১.২১ বিঘা (৪০ শতাংশ)"; with display unit শতাংশ → "৪০ শতাংশ".

BR-M05.02-06. Same dag example: PL-001 has mouza "চরপাড়া", dag "৩১২" (stored "312"). Adding PL-004 with mouza "চরপাড়া" and dag "312" shows MSG-M05.02-07 naming "উত্তরের জমি"; the user saves anyway, because one dag is often split among owners or plots. Mouza names are compared after BR-TXT-01 normalization and without case; only active plots are compared.

**5. Ledger and stock effect:** None (module rule). A plot's purchase cost is information only (BR-M33.01-04).

**6. Status flow:** No status of its own; plots use the asset status flow of M33.01 (`active` ⇄ `archived`, delete only when nothing refers to the plot).

**7. Permissions** (declared by `agri.farm` for asset type `land`; M33.01 maps the type to these keys)

| Key | Label (BN / EN) | Owner | Manager | Data entry | Viewer |
|---|---|---|---|---|---|
| `agri.farm.plot.view` | জমি দেখা / View plots | ✓ | ✓ | ✓ | ✓ |
| `agri.farm.plot.create` | জমি যোগ / Add plots | ✓ | ✓ | ✓ | — |
| `agri.farm.plot.update` | জমির তথ্য বদল, বন্ধ ও নতুন মাপে হিসাব / Edit, archive and recompute plots | ✓ | ✓ | — | — |
| `agri.farm.plot.delete` | ভুল জমি মোছা / Delete unused plots | ✓ | — | — | — |
| `agri.farm.plot.export` | জমির তালিকা প্রিন্ট ও export / Print and export plots | ✓ | ✓ | — | ✓ |

The rows follow the §2.3 row "Farm, plots, ownership" (Owner V C E D X, Manager V C E X, Data entry V C, Viewer V X). Data entry has no edit right here, not even for own plots, because §2.3 gives none.

**8. Messages**

| ID | Key | Bangla | English |
|---|---|---|---|
| MSG-M05.02-01 | `agri.farm.plot.empty` | এখনো কোনো জমি নেই। "নতুন জমি" চেপে প্রথম জমিটি যোগ করুন। | No plots yet. Tap "New plot" to add the first one. |
| MSG-M05.02-02 | `agri.farm.plot.old_factor` | পুরনো মাপে: ১ {unit} = {old} শতাংশ ধরে হিসাব; এখন ১ {unit} = {new} শতাংশ | Old value: worked out at 1 {unit} = {old} decimals; now 1 {unit} = {new} decimals |
| MSG-M05.02-03 | `agri.farm.plot.recompute_confirm` | {n}টি জমির শতাংশ নতুন মাপে হিসাব হবে। চলমান চক্রের চাষের জমি বদলাবে না। ঠিক আছে? | {n} plots will be worked out again with the new value. Running crop cycles keep their area. OK? |
| MSG-M05.02-04 | `agri.farm.plot.recomputed` | {n}টি জমির মাপ নতুন করে হিসাব হয়েছে | {n} plots have been worked out again |
| MSG-M05.02-05 | `agri.farm.plot.area_below_use` | এই জমির {used} শতাংশে এখন চাষ চলছে। জমি {new} শতাংশ করলে চক্রের জমি বদলাবে না; পরে চক্রে ঠিক করে নিন। সংরক্ষণ করবেন? | {used} decimals of this plot are under crop now. Saving {new} decimals does not change the cycles; correct them afterwards. Save? |
| MSG-M05.02-06 | `agri.farm.plot.over_used` | চাষের জমি এই জমির চেয়ে {extra} শতাংশ বেশি। একসাথে দুই ফসল না হলে জমি বা চক্রের মাপ দেখুন। | Land under crop is {extra} decimals more than this plot. Unless two crops share it, check the plot or cycle area. |
| MSG-M05.02-07 | `agri.farm.plot.same_dag` | মৌজা {mouza}-এর দাগ {dag} "{name}" জমিতেও আছে। একই দাগের আলাদা অংশ হলে সংরক্ষণ করুন। | Mouza {mouza}, dag {dag} is also on "{name}". Save if this is a different part of the same dag. |
| MSG-M05.02-08 | `agri.farm.plot.land_in_use` | চাষ চলছে {used} · পরিকল্পনায় {planned} · ফাঁকা {free} শতাংশ | Under crop {used} · planned {planned} · free {free} decimals |
| MSG-M05.02-09 | `agri.farm.plot.recompute_skipped` | "{name}"-এর এককের মাপ এখন ঠিক করা নেই, তাই আগের হিসাবই থাকল | "{name}": its unit has no value now, so the earlier figure stays |

**9. Edge cases**

| Category | Case | Expected behaviour |
|---|---|---|
| Empty data | A new farm opens PG-A17 | MSG-M05.02-01 with "নতুন জমি"; the summary strip shows ০ |
| Empty data | No বিঘা or কাঠা value resolves for the business | Those units are disabled with MSG-M04.03-03; শতাংশ, একর and হেক্টর still work |
| Duplicates | "উত্তরের জমি" added again | M33.01: refused online with MSG-M33.01-02; a sync op is saved and flagged `duplicate_name` |
| Duplicates | Same mouza and dag as another plot | MSG-M05.02-07 and the `same_dag` warning; saved (BR-M05.02-06) |
| Deleting a referenced record | Delete PL-002, which has CC-26-K7Q2-0007 | Refused with MSG-M33.01-06; archive is also refused while the cycle runs (MSG-M33.01-05) |
| Deleting a referenced record | The plot's village is merged into another (M03.09) | The plot keeps its `location_id`; the name shown follows `replaced_by_id` |
| Cancellation | "বাতিল" on MSG-M05.02-05 or on MSG-M05.02-03 | Nothing is saved or recomputed |
| Concurrency | The owner recomputes all marked plots on the web while a manager's offline edit of PL-004's soil (old `version`) is waiting | MS2: the manager's op is rejected with `VERSION_CONFLICT` and the current record; the soil is entered again on the current version (master records use `version`, M25.05). From MS3 the two edits are merged (M25.04): the recompute changed only the area group and the manager only the soil, so the soil is saved and the recomputed area group stays intact (BR-M25.04-03) |
| 7 days offline | PL-004 saved offline on 30/11/2026, the বিঘা value changed on 05/12/2026, the op sent on 06/12/2026 | Converted with the factor of 30/11/2026 (33): 66.0000, then marked "পুরনো মাপে" (BR-M05.02-02) |
| Module disabled | `agri.farm` switched off (only after `agri.crop_cycle` is off) | PG-A17 to PG-A19 and PG-W04 leave the menus; the API returns `MODULE_DISABLED`; plots stay in `assets` and their papers stay in PG-A64 |
| Permission removed | A plot created offline by a data-entry user whose create right was removed before sync | The op is rejected with `FORBIDDEN` and shown in PG-A66; a data-entry user never sees "বদল" (no edit right) |
| Closed period | — | N/A: plots are not dated money records and post nothing |
| Mixed digits | Area "১.৫", dag "৩১২/ক", search "312" | Area 1.5; dag stored "312/ক"; the search finds it (FR-M05.02-10) |
| Very large values | Area 100,000 একর; area 100,001 | 10,000,000.0000 শতাংশ fits `numeric(14,4)`; 100,001 is refused with `core.validation.max` (seed max 100,000) |

**10. API**

```
GET  /businesses/{b}/assets?type=land&ownership=lease&status=active&old_factor=false&q=৩১২&sort=area      agri.farm.plot.view
← 200 { "items": [ { "id": "…a02", "code": "PL-002", "name": "পুকুর পাড়ের জমি", "ownership": "lease",
          "counterparty": { "id": "…p12", "name": "করিম মিয়া" },
          "area_value": "40.0000", "area_unit": "decimal", "area_dec": "40.0000", "area_factor": "1.000000",
          "factor_now": "1.000000", "under_crop_dec": "40.0000", "planned_dec": "0.0000", "free_dec": "0.0000",
          "current_crops": [ { "operation_id": "…cc07", "code": "CC-26-K7Q2-0007", "crop_bn": "আলু" } ],
          "status": "active", "version": 3 } ],
        "totals": { "own": "33.0000", "lease": "40.0000", "borga": "40.0000", "total": "113.0000" }, "next_cursor": null }
GET  /businesses/{b}/assets/{id}                                      agri.farm.plot.view (detail with cycles and paper count)

POST /businesses/{b}/assets        (M33.01, "asset_type": "land")      agri.farm.plot.create
→ { "id": "0193fc…a04", "asset_type": "land", "name": "বাড়ির পেছনের জমি", "ownership": "own", "location_id": "…v001",
    "lat": 24.861234, "lng": 89.381234,
    "attributes": { "area_value": 2, "area_unit": "bigha", "mouza": "চরপাড়া", "dag_no": "৩১২" } }
← 201 { "id": "0193fc…a04", "code": "PL-004", "status": "active", "area_dec": "66.0000",
        "attributes": { "area_value": 2, "area_unit": "bigha", "area_dec": 66.0, "area_factor": 33.0, "mouza": "চরপাড়া", "dag_no": "312" },
        "warnings": [ { "code": "same_dag", "asset_id": "…a01" } ], "version": 1 }

POST /businesses/{b}/assets/recompute-area                            agri.farm.plot.update (online)
→ { "plot_ids": [] }                                                  (empty = every marked plot)
← 200 { "recomputed": [ { "id": "…a04", "area_dec_old": "66.0000", "area_dec": "60.0000", "area_factor": "30.000000", "version": 3 } ],
        "skipped": [] }

GET  /businesses/{b}/assets/export?type=land&format=csv&ownership=&status=active  agri.farm.plot.export (web)
← 200 text/csv; charset=utf-8 (with BOM)
Errors: VALIDATION_FAILED (unit without factor, MSG-M04.03-03), UNKNOWN_FIELD, VERSION_CONFLICT, FORBIDDEN, MODULE_DISABLED
```

Phones send creates and edits as `asset` ops through sync (M25.05); a single-plot recompute is an `update` op that carries `area_value` and `area_unit`.

**11. Audit events:** `core.asset.asset.created` and `.updated` (M33.01) for every plot save; this feature adds `agri.farm.plot.area_recomputed` (per plot: old and new `area_dec` and `area_factor`, one request ID for a bulk run) and `agri.farm.plot.exported` (filters and row count).

**12. AI:** No.

**13. Acceptance criteria**

AC-M05.02-01. Given বিঘা = 33 শতাংশ resolves for "রহিম খামার", when a manager saves "বাড়ির পেছনের জমি" as ২ বিঘা, then `area_value` 2, `area_unit` bigha, `area_dec` 66.0000 and `area_factor` 33.000000 are stored, and PG-A17 shows its area in the display unit with "(৬৬ শতাংশ)".

AC-M05.02-02 (negative). Given no কাঠা value resolves, when the plot form opens, then কাঠা is disabled with MSG-M04.03-03; and when a client sends `area_unit` katha, then the server returns `VALIDATION_FAILED` with MSG-M04.03-03 and nothing is saved.

AC-M05.02-03. Given the factor change of BR-M05.02-02, when the owner opens PG-A17 on 09/12/2026, then PL-004 shows 66.0000 with MSG-M05.02-02; when the owner recomputes it, then `area_dec` is 60.0000, `area_factor` 30.000000, and `agri.farm.plot.area_recomputed` records 66.0000 → 60.0000.

AC-M05.02-04 (offline). Given PL-004 was saved offline on 30/11/2026 and its op reaches the server on 06/12/2026, after the বিঘা value changed on 05/12/2026, when the server applies it, then `area_dec` is 66.0000 (the factor of 30/11/2026) and the plot is marked "পুরনো মাপে".

AC-M05.02-05. Given CC-26-K7Q2-0007 is `active` on PL-002 with 40.0000 শতাংশ, when the owner saves PL-002 as 35 শতাংশ, then MSG-M05.02-05 is asked first; "বাতিল" changes nothing; "সংরক্ষণ" stores 35.0000, the cycle keeps 40.0000, and the detail shows MSG-M05.02-06 with ৫.

AC-M05.02-06 (concurrency). Given a manager's offline edit of PL-004's soil carries `version` 2, when the owner's bulk recompute has already made it version 3, then in MS2 the manager's op is rejected with `VERSION_CONFLICT` and the version 3 record, and the recomputed area stays; from MS3 the op is merged because the two edits touch different fields (M25.04): the soil is saved as version 4 and the recomputed area group stays intact.

AC-M05.02-07 (negative). Given a data-entry user, when that user calls `PATCH /businesses/{b}/assets/{id}` for PL-001, then the server returns `FORBIDDEN` and the plot does not change.

---
### M05.03 · Own, lease and borga terms with share accounting

**M05.03 · Own, lease and borga terms with share accounting · MS2 · Agri · M05 (`agri.farm`) · depends on M33.01, M41.01, M41.03, M31.07, M22.02, M07.01 (MS2 party subset) · tables `assets`, `schedules`, `schedule_occurrences`, `operations` · entity types `asset/land`, `schedule/lease_due`, `operation/crop_cycle`**

**1. Description and user story**

Many farmers grow on land that is not theirs. On a lease (লিজ) they pay a fixed amount of money for a period, usually in advance. On borga (বর্গা) the landlord takes a share of the crop instead of money. M33.01 already records how a plot is held and from whom. This feature adds the terms that matter afterwards:

- for a lease: the period, the rent, when it is paid, a reminder before each payment (a `lease_due` schedule, M41.03), a warning before the lease ends, renewal and return of the land;
- for borga: the landlord's share in percent, whether it covers by-products such as straw, what costs the landlord bears (information only), the copy of these terms into every crop cycle on the plot, and the landlord's share due, worked out from each harvest.

Rule from the module list: leased or borga land is not an asset in the books. It is in the register only so that the farmer can plan and see costs by plot. This feature posts nothing. Rent paid is an expense posted by M13.03 (MS3). The share handed to the landlord is a stock-out posted by M08.05 (MS3). R1 is released with MS1 to MS4 together, so farmers get the share entry and the rent payment with this feature.

As a farmer who leases land, I want to enter the rent and its date once so that the app reminds me before every payment. Example (sample): PL-002 "পুকুর পাড়ের জমি" is leased from করিম মিয়া from 01/07/2026 to 30/06/2027 for ৳12,000.00 a year, paid in advance. The rent for 2026–27 was paid before রহিম started using the app, so the next payment is on 01/07/2027.

As a borga farmer, I want the app to show হাসান আলী's share after each harvest so that there is no argument at the threshing floor. Example (sample): PL-003 "নদীর ধারের জমি", 50% share of the main crop. The harvest of 25/11/2026 of cycle CC-26-K7Q2-0005 gives 1,200 kg of paddy, so 600 kg is the landlord's.

As an owner who buys the plot he leased, I want to change it to own without losing what the old lease was.

**2. Input fields**

Lease terms (PG-A18 section "খাজনা" when `ownership` = `lease`; PG-A19 card "লিজের শর্ত"):

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `lease_from` | লিজ শুরু / Lease from | date | Y for rent terms | May be in the future: a lease may start next season (a plan date, not a business date; BR-DATE-01) | — | — | `assets.attributes.lease_from` (seed field) | Y |
| `lease_to` | লিজ শেষ / Lease to | date | N | ≥ `lease_from` (seed rule); empty means no fixed end | — | — | `assets.attributes.lease_to` (seed field) | Y |
| `rent_amount` | খাজনার টাকা / Rent per payment | money | Y for rent terms | 0.01–999,999,999,999.99 | — | — | `schedules.amount` | Y |
| `rent_freq` | কতবার দিতে হয় / How often | select | Y | `whole_term` একবারে পুরো মেয়াদের, `yearly` বছরে একবার, `half_yearly` ছয় মাসে একবার, `monthly` মাসে একবার; `whole_term` needs `lease_to` (MSG-M05.03-18) | `yearly` | — | `schedules.rule` (BR-M05.03-01) | Y |
| `rent_timing` | কখন দিতে হয় / Paid | select | Y | `advance` মেয়াদের শুরুতে, `in_arrears` মেয়াদের শেষে | `advance` | — | `assets.attributes.rent_timing` (new type field) | Y |
| `next_due_on` | পরের খাজনা কবে / Next payment on | date | Y | One of the period dates of BR-M05.03-02 (MSG-M05.03-03); may be in the future (a plan date, not a business date; BR-DATE-01); a past date only for rent not yet paid | The first period date not before today; empty when all have passed | — | `schedules.starts_on` | Y |
| `remind_before_days` | কত দিন আগে জানাবে / Remind days before | integer | Y | 0–30 | 7 | — | `schedules.remind_before_days` | Y |
| `pay_to` | কাকে দিতে হয় / Paid to | read-only | Y | The plot's counterparty (M33.01) | — | — | `schedules.party_id` | Y |
| `terms_note` | অন্য শর্ত / Other terms | text | N | ≤ 250 characters (BR-TXT-01) | — | — | `assets.attributes.terms_note` (new type field) | Y |

Borga terms (PG-A18 when `ownership` = `borga`):

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `share_pct` | মালিকের ভাগ (%) / Landlord share (%) | number | Y | 0–100, 2 decimals (seed rule); 0 asks MSG-M05.03-13 | — | — | `assets.attributes.share_pct` → `assets.share_pct` (generated) | Y |
| `share_applies_to` | কিসের ভাগ / Share of | select | Y | `main_only` শুধু মূল ফসল, `main_and_by_products` মূল ফসল ও খড়সহ অন্যান্য | `main_only` | — | `assets.attributes.share_applies_to` (new type field) | Y |
| `landlord_pays` | মালিক যে খরচ দেন / Costs the landlord bears | multi select | N | `seed` বীজ, `fertilizer` সার, `pesticide` বালাইনাশক, `irrigation` সেচ, `tilling` চাষ, `other` অন্যান্য | — | — | `assets.attributes.landlord_pays` (new type field; information only, OI-75) | Y |
| `terms_note` | অন্য শর্ত / Other terms | text | N | ≤ 250 characters | — | — | `assets.attributes.terms_note` | Y |

Terms copied into a crop cycle on a borga plot (shown on the cycle form PG-A21 and the cycle detail; the form itself is M06.01):

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `party_id` | জমির মালিক / Landlord | read-only | Y when the plot is borga | The plot's counterparty | Copied | — | `operations.party_id` | Y |
| `share_pct` | এই চক্রে মালিকের ভাগ (%) / Landlord share in this cycle | number | Y when the cycle has a landlord | 0–100, 2 decimals | The plot's `share_pct` | — | `operations.meta.share_pct` → `operations.share_pct` (generated, addition) | Y |
| `share_applies_to` | কিসের ভাগ / Share of | select | Y when the cycle has a landlord | As on the plot | The plot's value | — | `operations.meta.share_applies_to` | Y |

**3. Workflow and functional requirements**

Lease:

1. On PG-A18, choosing `lease` shows the landlord (M33.01), the lease dates and the section "খাজনা". Users without `agri.farm.lease.create` do not see the section; the plot is saved without rent terms and PG-A19 shows MSG-M05.03-02 to the owner and manager.
2. Saving with rent terms writes the plot and its `lease_due` schedule in one transaction. Offline, the terms travel inside the plot's `create` or `update` op as `lease_terms` with the schedule's client ID, so both are applied together (BR-M05.03-01).
3. The server turns the terms into the schedule's rule and dates (BR-M05.03-01, -02) and generates occurrences 60 days ahead (M41.03). Reminders go out by NTF-18 to holders of `agri.farm.lease.view`.
4. Changing the lease dates, the amount or the frequency updates the same schedule; pending future occurrences are regenerated and past ones stay (M41.03).
5. Lease end: at `lease.ending_notice_days` (30) before `lease_to`, and again on the day after `lease_to` if the lease was neither renewed nor ended, NTF-19 goes to holders of `agri.farm.lease.view`. PG-A17 and PG-A19 show the chip "শেষ হচ্ছে" or "মেয়াদ শেষ", computed on the phone, so it also shows offline.
6. "নবায়ন" (renew): the user enters the new period and rent; defaults are the day after the old `lease_to` and the same rent and timing. In one transaction the server updates the lease dates on the plot, completes the old schedule, moves its pending occurrences dated on or after the new `lease_from` to a new schedule (same occurrence IDs), and creates the new schedule's rule and occurrences (BR-M05.03-03).
7. "জমি ফেরত দিয়েছি" (land returned): the user enters the return date. The schedule is completed (pending future occurrences removed), the plot stays `lease` with its dates for history, and the app offers to archive the plot, which M33.01 refuses while an active cycle or schedule uses it.
8. Ownership changed from `lease` to `own` or `borga` (for example the plot is bought): after MSG-M05.03-08 the schedule is completed, and the lease dates, timing and note are dropped from the plot because their fields are no longer visible (FR-M31.07-R02). The completed schedule, with its dates, amount, landlord and done or missed occurrences, is the history shown on PG-A19 under "আগের শর্ত"; field-level history is in the audit log [PROPOSED, OI-66].

Borga:

1. On PG-A18, choosing `borga` shows the landlord, `share_pct` (required), `share_applies_to`, `landlord_pays` and the note.
2. When a crop cycle is created on a borga plot (M06.01), the server copies the plot's counterparty to `operations.party_id` and the share terms to the cycle in the same transaction. On a plot held `own` or `lease` these stay empty [PROPOSED]. An offline cycle carries the values the user saw; the server keeps them (BR-M05.03-06).
3. Changing the plot's share asks MSG-M05.03-14: the new terms can be applied to the plot's cycles that are `planned` or `active` and have no harvest yet. Other cycles keep their terms.
4. A cycle's own share can be changed with `agri.crop_cycle.cycle.update` until the cycle is `completed` or `abandoned`. After a harvest exists, MSG-M05.03-16 shows the old and new share due first.
5. The landlord's share due is worked out on reading (BR-M05.03-05) and shown on the harvest entry and harvest detail (M08.01) and on the cycle detail (M06.01), each with its own message, and per cycle on PG-A19 with MSG-M05.03-12. In R1 the screen also shows what was given, from M08.05 (MS3).

FR-M05.03-01. The plot form shall show lease terms only for `lease` and borga terms only for `borga` (FR-M31.07-R02); the counterparty rules of M33.01 apply unchanged.

FR-M05.03-02. Saving rent terms shall create or update exactly one active or paused `lease_due` schedule per plot, in the same transaction as the plot, with the amount, party, rule and dates of BR-M05.03-01.

FR-M05.03-03. `next_due_on` shall be one of the period dates of BR-M05.03-02; any other date is refused with MSG-M05.03-03.

FR-M05.03-04. Changing the lease dates or rent shall update the schedule; pending future occurrences are regenerated, past occurrences are never changed.

FR-M05.03-05. The 07:00 reminder job (M41.03) shall send NTF-19 for a plot still held on `lease`, active and not renewed: once at `lease.ending_notice_days` before `lease_to` and once on the day after `lease_to`, each at most once per user (dedupe key, M22.02).

FR-M05.03-06. Renewal shall, in one transaction, update the plot's lease dates, complete the old schedule, move its pending occurrences dated on or after the new `lease_from` to the new schedule, and then generate the new schedule's occurrences (BR-M05.03-03).

FR-M05.03-07. "Land returned" shall need a return date between `lease_from` and today, complete the schedule and offer archiving under the M33.01 rules.

FR-M05.03-08. Changing ownership away from `lease` shall complete the active `lease_due` schedule after confirmation MSG-M05.03-08; changing ownership away from `borga` shall not change the terms already copied into cycles.

FR-M05.03-09. Creating a crop cycle on a borga plot shall copy the landlord, `share_pct` and `share_applies_to` into the cycle in the same transaction; values sent by the phone in the op are kept.

FR-M05.03-10. Changing a plot's share shall offer to apply it to the plot's cycles in `planned` or `active` with no harvest; the result is shown with MSG-M05.03-15.

FR-M05.03-11. A cycle's share shall be editable with `agri.crop_cycle.cycle.update` until the cycle is `completed` or `abandoned`; the change is audited with old and new values.

FR-M05.03-12. The landlord's share due shall be computed by BR-M05.03-05 on reading, from harvests that are not reversed, and shall never be stored or posted by this feature.

FR-M05.03-13. No ledger entry shall be created for a leased or borga plot or its terms. From MS3, the posting service shall refuse a line on 1410 Land whose `asset_id` is a plot not held `own`, with MSG-M05.03-11 [PROPOSED-G4].

FR-M05.03-14. PG-A19 shall show the current terms, the next rent and its amount (holders of `agri.farm.lease.view` only), the lease end chip, actions "নবায়ন" and "জমি ফেরত দিয়েছি", the share due per cycle for a borga plot (MSG-M05.03-12), and "আগের শর্ত" (completed and cancelled `lease_due` schedules of the plot, and the terms copied into its past cycles).

FR-M05.03-15. Creating a cycle on a leased plot whose planned end is after `lease_to` shall show MSG-M05.03-10 on the cycle form (M06.01); it does not block.

FR-M05.03-16. The web plot page (PG-W04) shall have a tab "লিজ ও বর্গা" listing leased and borga plots with landlord, area, period, rent and frequency, next payment, lease end, share, and the current cycle's share due, exportable with `agri.farm.lease.export`.

**4. Business rules**

BR-M05.03-01. Rent terms to schedule [PROPOSED]:

| Terms | `schedules` value |
|---|---|
| `schedule_type`, `asset_id`, `party_id` | `lease_due`, the plot, the plot's counterparty |
| `title` | "লিজের টাকা – {plot}" (≤ 120 characters) |
| `rent_freq` `whole_term` | `rule` {`freq`: `once`} |
| `rent_freq` `yearly` | `rule` {`freq`: `yearly`, `interval`: 1} |
| `rent_freq` `half_yearly` | `rule` {`freq`: `monthly`, `interval`: 6} |
| `rent_freq` `monthly` | `rule` {`freq`: `monthly`, `interval`: 1} |
| `next_due_on` | `starts_on` |
| End | `ends_on` = `lease_to` + 1 day for `advance` (the last date is the next term's rent, shown as "নবায়ন হলে"); `lease_to` for `in_arrears`; empty when there is no `lease_to` |
| `rent_amount`, `remind_before_days` | `amount`, `remind_before_days` |

A plot has at most one `lease_due` schedule in `active` or `paused` (partial unique index, data dictionary).

BR-M05.03-02. Period dates. Periods start at `lease_from` and last 1 year, 6 months or 1 month (`whole_term`: the whole lease). `advance` pays on each period start up to `lease_to` + 1 day; `in_arrears` pays on each period end (the day before the next start) up to `lease_to`. Examples (sample):

| Plot | Terms | Period dates | Schedule |
|---|---|---|---|
| PL-002 "পুকুর পাড়ের জমি" | 01/07/2026–30/06/2027, ৳12,000.00, `yearly`, `advance`; the first payment was made before the app | 01/07/2026, 01/07/2027; default next 01/07/2027 (today 09/12/2026) | `yearly` from 01/07/2027, `ends_on` 01/07/2027, remind 7: one occurrence 01/07/2027, created on 02/05/2027 (60 days ahead) and reminded from 24/06/2027 (BR-M41.03-03 unchanged) |
| PL-005 "বিলের জমি" (from আবুল কাশেম) | 01/12/2026–30/11/2028, ৳6,000.00, `half_yearly`, `in_arrears` | 31/05/2027, 30/11/2027, 31/05/2028, 30/11/2028 | `monthly`, `interval` 6, from 31/05/2027 (day 31 falls back to the last day of November, BR-M41.03-02), `ends_on` 30/11/2028; four payments, ৳24,000.00 in all |
| Any | `whole_term`, `advance` | `lease_from` only | `once` on `lease_from` |

BR-M05.03-03. Renewal example (sample): on 20/06/2027 রহিম renews PL-002 for 01/07/2027–30/06/2028 at ৳13,000.00 a year in advance. The old schedule (৳12,000.00) becomes `completed`; its pending occurrence of 01/07/2027 moves to the new schedule with the same ID, so a reminder already on a phone and an offline "হয়ে গেছে" still work; the new schedule is `yearly` from 01/07/2027 with `ends_on` 01/07/2028, so 01/07/2027 now shows ৳13,000.00. If the 01/07/2027 occurrence had already been marked done (rent paid) before the renewal, it stays with the old schedule and the new schedule starts on 01/07/2028.

BR-M05.03-04. Lease end example: PL-002, `lease_to` 30/06/2027, notice 30 days. NTF-19 at 07:00 on 31/05/2027: lock screen "হিসাবডালি: লিজ নিয়ে ১টি খবর আছে"; in the app "লিজ শেষ হচ্ছে · পুকুর পাড়ের জমি: ৩০/০৬/২০২৭" with the actions "নবায়ন" and "জমি ফেরত দিয়েছি". If nothing is done, NTF-19 again on 01/07/2027 with MSG-M05.03-05. Both renewal and return stop further notices.

BR-M05.03-05. Landlord's share due, per item of the cycle [PROPOSED, OI-77]:

due = round₃(H × s ÷ 100)

where s = the cycle's `share_pct` and H = the total quantity in base unit of the item harvested in the cycle (M08.01), not reversed, all grades together; the main crop always counts, by-products only when `share_applies_to` = `main_and_by_products`. The total is rounded once; the line shown on one harvest is round₃(h × s ÷ 100) for information, and the cycle figure is not the sum of those lines. Examples (sample):

| Cycle | Share | Harvests | Due |
|---|---|---|---|
| CC-26-K7Q2-0005 "আমন ২০২৬ – নদীর ধারের জমি" (PL-003, বিনা ধান ৭) | 50%, `main_only` | 25/11/2026: paddy 1,200.000 kg, straw (খড়) 900.000 kg | Paddy round₃(1,200.000 × 50 ÷ 100) = 600.000 kg (১৫ মণ); straw none |
| A cycle at 33.33% (rounding) | 33.33%, `main_only` | 412.500 kg and 380.400 kg | Per harvest 137.486 and 126.787 (sum 264.273); cycle due round₃(792.900 × 33.33 ÷ 100) = 264.274 kg |

BR-M05.03-06. Copy and change of borga terms. Example (sample): হাসান আলী agrees to 40% from the next season. On 10/12/2026 রহিম changes PL-003 from 50% to 40% and applies it to current cycles: a `planned` Boro cycle on PL-003 with no harvest gets 40%; CC-26-K7Q2-0005 (`harvesting`, with a harvest) keeps 50% and its due stays 600.000 kg. A cycle created offline on 09/12/2026, when the phone still showed 50%, arrives on 11/12/2026 with 50%: the server keeps 50%, and PG-A19 shows MSG-M05.03-17 on that cycle so the owner can correct it.

BR-M05.03-07. Leased and borga land is never an asset in the books. The plot has no cost (FR-M33.01-05) and no 1410 balance (FR-M05.03-13). Rent becomes an expense only when paid (5170, M13.03), with `asset_id` = the plot and `operation_id` optional [PROPOSED-G4, OI-76]. Costs the landlord bears are information only: the farmer enters only what he pays himself [PROPOSED, OI-75].

BR-M05.03-08. Ownership change example (sample): on 15/01/2027 রহিম buys PL-002 from করিম মিয়া. He changes the plot to `own`; after MSG-M05.03-08 the ৳12,000.00 schedule is completed and its pending 01/07/2027 occurrence is removed; the counterparty is cleared (FR-M33.01-04); "আগের শর্ত" shows "লিজ · করিম মিয়া · ৳১২,০০০.০০ বছরে · শেষ ১৫/০১/২০২৭". CC-26-K7Q2-0007 (potato, `active`) continues unchanged. The purchase itself is put in the books through a purchase (M11.01, MS3) on 1410 with the plot as `asset_id` (BR-M33.01-04).

BR-M05.03-09. Lease plot states shown on PG-A17 and PG-A19 (computed, not stored): "চলছে" (today < `lease_to` − notice days, or no `lease_to`); "শেষ হচ্ছে" (within the notice days); "মেয়াদ শেষ" (after `lease_to`, not renewed or returned); "ফেরত" (returned). Example: PL-002 on 09/12/2026 is "চলছে"; on 31/05/2027 it becomes "শেষ হচ্ছে".

**5. Ledger and stock effect:** None. This feature only records terms and works out the share due. For reference, the later entries that use these terms (posted by their own features, all [PROPOSED-G4]):

| Event | Feature | Debit | Credit | Example (sample) |
|---|---|---|---|---|
| Rent paid for PL-002 | M13.03 (MS3), from the "টাকা দিন" action of the occurrence | 5170 Lease ৳12,000.00, `asset_id` PL-002 | 1010 Cash ৳12,000.00 | Debit total ৳12,000.00 = credit total ৳12,000.00 (a sample of the posting shape; the worked payment is BR-M13.03-08: EX-27-K7Q2-0001 of 01/07/2027, ৳13,000.00 after the renewal of BR-M05.03-03) |
| Landlord's share handed over for CC-26-K7Q2-0005 | M08.05 (MS3), stock-out `landlord_share_out` | 5175 Landlord share ৳7,800.00, `operation_id` CC-26-K7Q2-0005 | 1210 Produce stock ৳7,800.00 | 600.000 kg at an item average of 13.0000 (M13.07); debit total ৳7,800.00 = credit total ৳7,800.00 |

**6. Status flow**

The `lease_due` schedule (statuses from M41.03) as driven by this feature:

| From | To | Who | Condition | Side effects |
|---|---|---|---|---|
| (new) | `active` | `agri.farm.lease.create` | Valid terms; no other active or paused schedule for the plot | Occurrences generated (60 days) |
| `active` | `active` (changed) | `agri.farm.lease.update` | `version` matches | Pending future occurrences regenerated |
| `active` | `paused` | `agri.farm.lease.update` | — | No reminders until resumed (M41.03) |
| `paused` | `active` | `agri.farm.lease.update` | — | Regenerated from today |
| `active` or `paused` | `completed` | `agri.farm.lease.update` | Renewal, land returned, or ownership changed | Pending future occurrences removed, or moved to the new schedule on renewal |
| `active` or `paused` | `cancelled` | `agri.farm.lease.update` | Terms entered by mistake | Pending future occurrences removed |

Borga terms have no status. The lease state of the plot is computed (BR-M05.03-09).

**7. Permissions**

| Key | Label (BN / EN) | Owner | Manager | Data entry | Viewer |
|---|---|---|---|---|---|
| `agri.farm.lease.view` | লিজের খাজনা ও শর্ত দেখা / View lease rent and terms | ✓ | ✓ | — | ✓ |
| `agri.farm.lease.create` | খাজনার শর্ত যোগ / Add lease rent terms | ✓ | ✓ | — | — |
| `agri.farm.lease.update` | শর্ত বদল, নবায়ন ও জমি ফেরত / Change, renew or end a lease | ✓ | ✓ | — | — |
| `agri.farm.lease.export` | লিজ ও বর্গার তালিকা নামানো / Export the lease and borga list | ✓ | ✓ | — | ✓ |

These keys are also the keys of the schedule type `lease_due` (view, create, update; M41.03), and `agri.farm.lease.view` is the audience of NTF-18 and NTF-19. Data entry keeps V C on plots and ownership (`agri.farm.plot.view`, `.create`, M05.02), including the borga share on a new plot, but not the rent money terms or payment reminders [PROPOSED]; this narrows the §2.3 row for rent terms only (see the corrections). The plot's borga share is changed with `agri.farm.plot.update`; a cycle's share with `agri.crop_cycle.cycle.update`. The share due is visible to anyone who can view the cycle or the harvest.

**8. Messages**

| ID | Key | Bangla | English |
|---|---|---|---|
| MSG-M05.03-01 | `agri.farm.lease.terms_saved` | লিজের শর্ত রাখা হলো; পরের খাজনা {date}, ৳{amount} | Lease terms saved; next rent {date}, ৳{amount} |
| MSG-M05.03-02 | `agri.farm.lease.no_terms` | এই জমির খাজনার শর্ত এখনো দেওয়া হয়নি | Rent terms for this plot have not been added yet |
| MSG-M05.03-03 | `agri.farm.lease.due_not_period` | পরের খাজনার তারিখ লিজের হিসাবে মেলে না; এগুলোর একটি বেছে নিন: {dates} | The next rent date does not fit the lease periods; choose one of: {dates} |
| MSG-M05.03-04 | `agri.farm.lease.ending_soon` | লিজ শেষ হচ্ছে · {plot}: {date} | Lease ending · {plot}: {date} |
| MSG-M05.03-05 | `agri.farm.lease.ended` | {plot}-এর লিজের মেয়াদ {date}-এ শেষ হয়েছে; নবায়ন করুন বা জমি ফেরত দিন | The lease of {plot} ended on {date}; renew it or return the land |
| MSG-M05.03-06 | `agri.farm.lease.renewed` | লিজ নবায়ন হলো: {from} থেকে {to}, ৳{amount} | Lease renewed: {from} to {to}, ৳{amount} |
| MSG-M05.03-07 | `agri.farm.lease.return_confirm` | জমি ফেরত দিয়েছেন? খাজনার মনে করানো বন্ধ হবে; চাইলে জমিটি বন্ধ (archive) করতে পারবেন। | Land returned? Rent reminders will stop; you may archive the plot. |
| MSG-M05.03-08 | `agri.farm.lease.ownership_change_confirm` | "{plot}" আর লিজে নেই? খাজনার মনে করানো বন্ধ হবে; আগের শর্ত "আগের শর্ত"-এ থাকবে। | "{plot}" is no longer leased? Rent reminders will stop; the old terms stay under "Previous terms". |
| MSG-M05.03-09 | `agri.farm.lease.one_active` | এই জমির খাজনার একটি শর্ত আগে থেকেই চালু আছে; নতুন না দিয়ে সেটিই বদলান | This plot already has active rent terms; change those instead of adding new ones |
| MSG-M05.03-10 | `agri.farm.lease.cycle_after_end` | এই জমির লিজ {date}-এ শেষ, কিন্তু চক্রটি তার পরেও চলবে। ঠিক আছে? | The lease of this plot ends on {date}, but the cycle runs past it. OK? |
| MSG-M05.03-11 | `agri.farm.lease.not_in_books` | লিজ বা বর্গার জমি নিজের সম্পদ নয়, তাই এর দাম হিসাবে ওঠে না | Leased or borga land is not your asset, so its value is not in the books |
| MSG-M05.03-12 | `agri.farm.borga.share_due` | জমির মালিকের ভাগ: {qty} ({party}, {pct}%) | Landlord's share: {qty} ({party}, {pct}%) |
| MSG-M05.03-13 | `agri.farm.borga.zero_share` | ভাগ ০% দিলে জমির মালিক ফসলের কোনো ভাগ পাবেন না। ঠিক আছে? | With a 0% share the landlord gets no part of the crop. OK? |
| MSG-M05.03-14 | `agri.farm.borga.apply_to_cycles` | নতুন ভাগ ({pct}%) এই জমির চলতি {n}টি চক্রেও বসাবেন? যেসব চক্রে ফসল তোলা হয়েছে সেগুলো বদলাবে না। | Apply the new share ({pct}%) to the {n} current cycles of this plot too? Cycles with a harvest will not change. |
| MSG-M05.03-15 | `agri.farm.borga.applied` | {n}টি চক্রে নতুন ভাগ বসানো হলো | The new share was applied to {n} cycles |
| MSG-M05.03-16 | `agri.farm.borga.change_after_harvest` | এই চক্রে ফসল তোলা হয়ে গেছে; ভাগ বদলালে মালিকের পাওনা {old} থেকে {new} হবে। ঠিক আছে? | This cycle already has a harvest; changing the share moves the landlord's due from {old} to {new}. OK? |
| MSG-M05.03-17 | `agri.farm.borga.share_differs` | এই চক্রের ভাগ ({cycle_pct}%) জমির শর্তের ({plot_pct}%) সাথে মেলে না | This cycle's share ({cycle_pct}%) differs from the plot's terms ({plot_pct}%) |
| MSG-M05.03-18 | `agri.farm.lease.whole_term_needs_end` | পুরো মেয়াদের খাজনা একবারে দিলে লিজ শেষের তারিখ দিতে হবে | For one payment for the whole term, give the lease end date |
| MSG-M05.03-19 | `agri.farm.lease.returned` | জমি ফেরত দেওয়া হলো ({date}); খাজনার মনে করানো বন্ধ | Land returned ({date}); rent reminders stopped |

**9. Edge cases**

| Category | Case | Expected behaviour |
|---|---|---|
| Empty data | A leased plot saved by data entry without rent terms | Saved; no schedule and no reminders; PG-A19 shows MSG-M05.03-02 with "শর্ত দিন" to the owner and manager |
| Empty data | Borga plot saved without a share | Refused: `share_pct` is required when visible (seed rule), `core.validation.required` |
| Duplicates | Owner and manager each add rent terms to PL-002 offline | The first op creates the schedule; the second is `rejected` with `VALIDATION_FAILED` and MSG-M05.03-09 and shows the existing terms (partial unique index); terms are not a money transaction, so nothing real is lost |
| Deleting a referenced record | Delete PL-002, which has a `lease_due` schedule | MSG-M33.01-06 (a schedule refers to it); end the lease or archive instead |
| Deleting a referenced record | Archive the landlord করিম মিয়া while PL-002's schedule is active | Refused while an active schedule names the party (MS2 party subset, M07.01) |
| Cancellation | The user opens "নবায়ন" and leaves without saving | Nothing changes; the lease end notices continue |
| Cancellation | The user cancels MSG-M05.03-08 | Ownership stays `lease`; the schedule stays active |
| Concurrency | The owner renews PL-002 on the web while the manager, offline, marks the 01/07/2027 payment "হয়ে গেছে" | The renewal moved that occurrence to the new schedule with the same ID; the manager's op finds it and marks it `done` (BR-M05.03-03) |
| Concurrency | The owner changes PL-003's share while a phone offline creates a cycle on it | The cycle keeps the share the phone sent; PG-A19 shows MSG-M05.03-17 (BR-M05.03-06) |
| 7 days offline | A leased plot with rent terms and a cycle on it, all made offline | The plot op carries the terms; the cycle op depends on it (M25.05); after sync one schedule exists and the phone's locally computed due dates are replaced by the server's |
| Module disabled | Owner tries to switch off `agri.farm` | Refused while `agri.crop_cycle` is on (M31.03); in a business where it is allowed, lease reminders and NTF-19 stop and the terms stay |
| Permission removed | A data-entry user sends a change to the rent | `FORBIDDEN`; the rent section is not shown to data entry |
| Closed period | — | N/A: terms post nothing; the rent payment and the share stock-out (MS3) follow BR-POST-07 and -08 |
| Mixed digits | Rent "১২,০০০", share "৫০" | Stored 12000.00 and 50.00 (BR-TXT-03) |
| Very large values | Share 100%; a 30-year lease with monthly rent | 100% allowed: the whole crop is the landlord's due; only 60 days of rent occurrences exist at any time (M41.03) |

**10. API**

```
PATCH /businesses/{b}/assets/{id}                                   agri.farm.plot.update; lease_terms need agri.farm.lease.create or .update
→ { "version": 3, "lease_terms": { "mode": "set", "schedule_id": "0194a1…s40",
      "lease_from": "2026-07-01", "lease_to": "2027-06-30", "rent_amount": "12000.00",
      "rent_freq": "yearly", "rent_timing": "advance", "next_due_on": "2027-07-01", "remind_before_days": 7 } }
← 200 { "id": "…a02", "version": 4,
        "lease_schedule": { "id": "0194a1…s40", "schedule_type": "lease_due", "rule": { "freq": "yearly", "interval": 1 },
                            "starts_on": "2027-07-01", "ends_on": "2027-07-01", "amount": "12000.00",
                            "status": "active", "next_due_on": "2027-07-01", "version": 1 } }
PATCH /businesses/{b}/assets/{id}                                   agri.farm.lease.update (renew)
→ { "version": 4, "lease_terms": { "mode": "renew", "schedule_id": "0194c7…s52", "lease_from": "2027-07-01",
      "lease_to": "2028-06-30", "rent_amount": "13000.00", "rent_freq": "yearly", "rent_timing": "advance" } }
← 200 { "id": "…a02", "version": 5, "old_schedule": { "id": "0194a1…s40", "status": "completed" },
        "lease_schedule": { "id": "0194c7…s52", "status": "active" }, "moved_occurrence_ids": [ "…oc77" ] }
PATCH /businesses/{b}/assets/{id}                                   agri.farm.lease.update (return)
→ { "version": 5, "lease_terms": { "mode": "return", "returned_on": "2028-06-30" } }
GET   /businesses/{b}/operations/{id}/landlord-share                the cycle's view key
← 200 { "party": { "id": "…p45", "name": "হাসান আলী" }, "share_pct": "50.00", "share_applies_to": "main_only",
        "items": [ { "item_id": "…i07", "harvested_qty_base": "1200.000", "due_qty_base": "600.000", "unit": "kg" } ] }
GET   /businesses/{b}/leases?state=ending&format=xlsx                agri.farm.lease.view (list), .export (file)
Errors: VALIDATION_FAILED (MSG-M05.03-03, -09, -18), VERSION_CONFLICT, FORBIDDEN, MODULE_DISABLED
```

Offline, `lease_terms` travels inside the plot's `create` or `update` op (no new sync action); the server applies the plot and the schedule in one transaction. The share terms of a cycle travel in the cycle's op (`meta.share_pct`, `meta.share_applies_to`).

**11. Audit events:** `agri.farm.lease.terms_set` (plot, schedule, old and new terms), `agri.farm.lease.renewed` (old and new schedule, moved occurrences), `agri.farm.lease.returned` (date), `agri.farm.borga.share_changed` (plot, old and new terms, cycles it was applied to), `agri.farm.borga.cycle_share_changed` (cycle, old and new). The plot and schedule also write their own `core.asset.*` and `core.operation.schedule.*` events.

**12. AI:** No.

**13. Acceptance criteria**

AC-M05.03-01. Given PL-002 leased from করিম মিয়া from 01/07/2026 to 30/06/2027, when the owner saves rent ৳12,000.00 `yearly` `advance` on 09/12/2026, then the default next payment is 01/07/2027, one active `lease_due` schedule exists with `starts_on` and `ends_on` 01/07/2027 and amount 12000.00, no occurrence exists yet, and the nightly job of 02/05/2027 creates the occurrence of 01/07/2027.

AC-M05.03-02 (negative). Given PL-002 already has an active `lease_due` schedule, when a manager saves new rent terms as a second schedule, then MSG-M05.03-09 is returned and nothing is saved.

AC-M05.03-03 (negative). Given a data-entry user, when the user sends `lease_terms` for PL-002, then `FORBIDDEN` is returned and the plot and schedule are unchanged.

AC-M05.03-04. Given CC-26-K7Q2-0005 on PL-003 with share 50% `main_only` and a harvest of 1,200.000 kg paddy and 900.000 kg straw, when the cycle detail is opened, then the landlord's share due is 600.000 kg of paddy and none of straw, and no ledger entry or stock movement exists for the share.

AC-M05.03-05 (concurrency). Given the owner renews PL-002 on 20/06/2027 at ৳13,000.00 while a manager's phone, offline, marks the 01/07/2027 occurrence done, when the phone syncs, then that occurrence is `done` under the new schedule, the old schedule is `completed`, and no second occurrence for 01/07/2027 exists.

AC-M05.03-06 (offline). Given a phone offline creates a cycle on PL-003 showing 50% after the owner changed the plot to 40% online, when it syncs, then the cycle is stored with 50% and PG-A19 shows MSG-M05.03-17 for it.

AC-M05.03-07. Given PL-002 with an active schedule and a pending occurrence of 01/07/2027, when the owner changes the plot to `own` on 15/01/2027 and confirms MSG-M05.03-08, then the schedule is `completed`, the pending occurrence is removed, the counterparty is cleared, and "আগের শর্ত" lists the lease with করিম মিয়া and ৳12,000.00.

---

### M05.04 · Plot photos and land papers

**M05.04 · Plot photos and land papers · MS2 · Agri · M05 (`agri.farm`) · depends on M34.01, M33.01, M05.03, M25.02, M31.07 · tables `documents`, `attachments` (owner `asset`), `assets` (`attributes.papers_absent`) · entity types `asset/land`, `document/land_deed`, `khatian`, `porcha`, `mutation`, `land_tax_receipt`, `lease_agreement`, `borga_agreement`, `other`**

**1. Description and user story**

M34.01 stores documents and photos. This feature puts them on the plot and adds the rules (v4 "নিয়ম যোগ") for land papers:

- the plot detail tab "কাগজ ও ছবি" with the plot's photos and its papers;
- a checklist of the papers usually kept for how the plot is held, so the farmer sees what is still missing; the checklist only informs and never blocks anything;
- a way to say "I don't have this paper", for example a borga agreement that was only spoken;
- quick add with the type and the plot already filled, with dates taken from the lease terms (M05.03);
- what happens to papers when the plot changes hands, is archived or is deleted.

M05.04 has no tables or files of its own: every land paper is a `documents` row with `owner_type` `asset`, and every plot photo is an `attachments` row on the plot.

As a farmer, I want to see which papers of each plot I have photographed and which are missing so that I can collect them before a land dispute or a loan application. Example (sample): PL-001 "উত্তরের জমি" (own) has দলিল, খতিয়ান and খাজনার রসিদ; নামজারি is missing, so its card shows "১টি কাগজ বাকি".

As a borga farmer, I want to mark that the borga agreement is only spoken so that the app stops asking for it.

As a manager, I want a photo of the plot's boundary ridge (আইল) with a short caption so that a boundary question can be checked later.

**2. Input fields**

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| Paper | (M34.01 form opened from a checklist row) | M34.01 fields | — | M34.01 rules | `doc_type` and owner (this plot) filled; title "{type} – {plot}"; for `lease_agreement`: `issued_on` = `lease_from` when it is not in the future, `expires_on` = `lease_to` (M05.03) | M34.01 | `documents` | Y |
| `papers_absent` | কাগজ নেই / Paper not available | toggle per checklist row | N | Only types expected for the plot's ownership (BR-M05.04-01) | — | — | `assets.attributes.papers_absent` (new system field, multi select of document types) | Y |
| `files[]` | জমির ছবি / Plot photos | camera or gallery | N | 0–5 per plot (M34.01); JPEG, PNG, WebP; resized, EXIF removed (BR-M05.04-06) | — | No same file twice on the plot (M25.03) | `attachments` with `owner_type` `asset` | Y |
| `caption` | ছবির নাম / Caption | text | N | ≤ 80 characters (BR-TXT-01) | — | — | `attachments.caption` (addition) | Y |

**3. Workflow and functional requirements**

1. PG-A19 has the tab "কাগজ ও ছবি" with two sections: "জমির ছবি" (up to 5, the first is the plot's main photo on PG-A17 and in the PG-A19 header) and "কাগজপত্র".
2. "কাগজপত্র" shows the checklist for the plot's current ownership. Each row is one of: present (count and latest date), "নেই" (marked not available), or missing with "যোগ করুন". Below it, "অন্য কাগজ" lists the plot's other documents, for example a lease agreement kept after the plot was bought.
3. "যোগ করুন" opens the M34.01 form with the type and the plot filled. Saving works offline; photos go through the upload queue (M25.02).
4. "নেই" on a missing row stores the type in `papers_absent` (a plot `update` op). For `lease_agreement` and `borga_agreement` the button reads "মুখে মুখে চুক্তি, কাগজ নেই". Undo removes it. Adding a document of that type later removes the mark automatically.
5. Plot photos are added from the camera; a caption is optional. Removing a photo sets `attachments.deleted_at` (M34.01).
6. PG-A17 (and the plot table PG-W04) show "{n}টি কাগজ বাকি" when a plot has missing papers; nothing is shown when none are missing.
7. When the plot's ownership changes (M05.03), the checklist switches to the new ownership; the plot's documents stay; `papers_absent` entries that the new ownership does not expect are dropped.
8. An archived plot shows the tab read-only; nothing can be added (MSG-M34.01-10). Deleting a plot (allowed only when nothing refers to it, M33.01) deletes its photos with it, after MSG-M05.04-12; documents of the plot block the delete.

FR-M05.04-01. Plot detail shall have the tab "কাগজ ও ছবি" showing the plot's photos and the paper checklist for its current ownership (BR-M05.04-01).

FR-M05.04-02. A checklist row shall be present when at least one active document of its types belongs to the plot; `khatian` and `porcha` together make one row.

FR-M05.04-03. "যোগ করুন" shall open the M34.01 form with `doc_type`, owner and title filled; for a lease agreement the dates come from the plot's lease terms (BR-M05.04-04).

FR-M05.04-04. "নেই" shall add the type to `papers_absent`; the row then counts as neither present nor missing; adding a document of that type shall remove the type from `papers_absent` in the same transaction.

FR-M05.04-05. The checklist shall be information only; it shall never block saving a plot, a cycle, a harvest or any other entry.

FR-M05.04-06. A plot shall have 0–5 photos (M34.01) with an optional caption; the oldest photo not deleted is the plot's main photo.

FR-M05.04-07. When a file added to the plot has the same `sha256` as a file on another record of the business, the app shall show MSG-M05.04-06 naming that record and keep both [PROPOSED].

FR-M05.04-08. PG-A17 and PG-W04 shall show the number of missing papers per plot (expected rows − present − marked "নেই"), only when it is above zero.

FR-M05.04-09. On an ownership change the checklist shall follow the new ownership; documents shall stay on the plot; `papers_absent` entries not expected any more are dropped.

FR-M05.04-10. Plot photos and papers shall be addable offline and viewable offline from the cache (FR-M34.01-04, -12).

FR-M05.04-11. Before hashing and upload, the app shall remove EXIF data (including GPS position and phone model) from every image after applying its orientation [PROPOSED]; a plot's location is kept only by M05.02 with consent (OI-43).

FR-M05.04-12. Deleting a plot shall delete its photos (`attachments.deleted_at`) in the same transaction; a plot that has documents cannot be deleted (FR-M33.01-07).

FR-M05.04-13. PG-A19 shall show the date of the latest land tax receipt (MSG-M05.04-08) when the plot has one; no due date or rule is derived from it in R1 (expiry reminders are R2, M34.02).

**4. Business rules**

BR-M05.04-01. Expected papers by ownership, kept in `entity_types.rules.expected_papers` of `asset/land` so that an admin can change them [PROPOSED] [UNVERIFIED — which papers a holder keeps depends on how the land was acquired, for example inherited land may have no deed in the holder's name; to be checked with pilot farmers and a land-office source]:

| Ownership | Checklist rows |
|---|---|
| `own` | দলিল (`land_deed`); খতিয়ান বা পর্চা (`khatian` or `porcha`); নামজারি (`mutation`); খাজনার রসিদ (`land_tax_receipt`) |
| `lease` | লিজ চুক্তি (`lease_agreement`) |
| `borga` | বর্গা চুক্তি (`borga_agreement`) |

BR-M05.04-02. Example PL-001 (own): documents দলিল "৪৫৬৭/২০১৯" (BR-M34.01-01), খতিয়ান, খাজনার রসিদ issued 15/07/2026. Checklist: দলিল ✓, খতিয়ান বা পর্চা ✓, নামজারি missing, খাজনার রসিদ ✓ (latest 15/07/2026). PG-A17 shows "১টি কাগজ বাকি".

BR-M05.04-03. Example PL-003 (borga, verbal): রহিম taps "মুখে মুখে চুক্তি, কাগজ নেই" on বর্গা চুক্তি. The row shows "নেই", PG-A17 shows no badge. If হাসান আলী later signs a paper and রহিম adds it, the mark is removed and the row shows ✓.

BR-M05.04-04. Lease agreement dates: for PL-002 the form opens with `issued_on` 01/07/2026 and `expires_on` 30/06/2027. If the user enters an `expires_on` other than `lease_to`, MSG-M05.04-05 is shown; it does not block, because the paper may say something different from what was agreed later.

BR-M05.04-05. Ownership change: on 15/01/2027 PL-002 is bought (BR-M05.03-08). The checklist becomes the `own` list (all four rows missing until added); the lease agreement stays on the plot under "অন্য কাগজ"; the new deed is added with "যোগ করুন".

BR-M05.04-06. Photo and caption example: সেলিম photographs the north ridge of PL-001 with the caption "উত্তর দিকের আইল". The app resizes it to 1,600 px, applies the orientation and removes EXIF data, then hashes and queues it (§3.0.16, M25.02). The server copy has no GPS position.

BR-M05.04-07. A paper that covers two plots (one deed for the dags of PL-001 and PL-004) is added to each plot; the second add shows MSG-M05.04-06 and both are kept. Each counts towards the storage quota (M34.01) [PROPOSED].

**5. Ledger and stock effect:** None.

**6. Status flow**

Documents follow M34.01 (active ⇄ archived) and photos follow `attachments.upload_status` (M25.02). A checklist row has a computed state:

| From | To | Who | Condition | Side effects |
|---|---|---|---|---|
| missing | present | `core.document.document.create` | A document of the row's type is added to the plot | The type is removed from `papers_absent` if it was there |
| missing | not available ("নেই") | `agri.farm.plot.update` | — | Type added to `papers_absent` |
| not available | missing | `agri.farm.plot.update` | Undo | Type removed from `papers_absent` |
| present | missing | `core.document.document.delete` | The last document of the row is archived | — |

**7. Permissions** (this feature adds no keys; it uses those of M34.01 and M05.02)

| Action | Key | Owner | Manager | Data entry | Viewer |
|---|---|---|---|---|---|
| Open the tab, see papers and photos | `agri.farm.plot.view` and `core.document.document.view` | ✓ | ✓ | ✓ | ✓ |
| Add a paper or a plot photo | `core.document.document.create` | ✓ | ✓ | ✓ | — |
| Edit a paper or a photo caption | `core.document.document.update` | ✓ | ✓ | — | — |
| Remove a paper or photo, restore a paper | `core.document.document.delete` | ✓ | ✓ | — | — |
| Share or download | `core.document.document.export` | ✓ | ✓ | — | ✓ |
| Mark or unmark "নেই" | `agri.farm.plot.update` | ✓ | ✓ | — | — |

Plot photos use the document keys, not the plot's update key, because the §2.3 row "Documents and photos (M34.01, M05.04)" gives data entry V C for them (see the corrections).

**8. Messages**

| ID | Key | Bangla | English |
|---|---|---|---|
| MSG-M05.04-01 | `agri.farm.document.missing_count` | {n}টি কাগজ বাকি | {n} papers missing |
| MSG-M05.04-02 | `agri.farm.document.mark_absent` | এই কাগজ আমার নেই | I don't have this paper |
| MSG-M05.04-03 | `agri.farm.document.absent_verbal` | মুখে মুখে চুক্তি, কাগজ নেই | Verbal agreement, no paper |
| MSG-M05.04-04 | `agri.farm.document.marked_absent` | "{type}" নেই বলে রাখা হলো; পরে পেলে যোগ করতে পারবেন | "{type}" marked as not available; you can add it if you get it later |
| MSG-M05.04-05 | `agri.farm.document.dates_differ` | চুক্তির মেয়াদ ({expires}) আর লিজ শেষের তারিখ ({lease_to}) আলাদা | The agreement's end ({expires}) differs from the lease end ({lease_to}) |
| MSG-M05.04-06 | `agri.farm.document.same_file_elsewhere` | এই ছবিটি "{record}"-এও আছে; এখানেও রাখা হলো | This photo is also on "{record}"; it has been kept here too |
| MSG-M05.04-07 | `agri.farm.document.caption_hint` | যেমন: উত্তর দিকের আইল | For example: the north ridge |
| MSG-M05.04-08 | `agri.farm.document.latest_tax_receipt` | সর্বশেষ খাজনার রসিদ: {date} | Latest land tax receipt: {date} |
| MSG-M05.04-09 | `agri.farm.document.other_papers` | এই জমির অন্য কাগজ | Other papers of this plot |
| MSG-M05.04-10 | `agri.farm.document.no_photos` | জমির কোনো ছবি নেই; সীমানা বা আইলের একটি ছবি তুলে রাখুন | No photos of this plot; take a photo of its boundary or ridge |
| MSG-M05.04-11 | `agri.farm.document.max_photos` | একটি জমিতে সর্বোচ্চ ৫টি ছবি রাখা যায়; নতুন দিতে একটি সরান | A plot can have at most 5 photos; remove one to add another |
| MSG-M05.04-12 | `agri.farm.document.delete_with_photos` | জমিটি মুছলে এর {n}টি ছবিও মুছে যাবে। ঠিক আছে? | Deleting the plot also deletes its {n} photos. OK? |

**9. Edge cases**

| Category | Case | Expected behaviour |
|---|---|---|
| Empty data | A new plot with no papers and no photos | Checklist shows every row missing; photos section shows MSG-M05.04-10; PG-A17 shows the missing count |
| Duplicates | The same deed photo added to PL-001 and PL-004 | Both kept; the second add shows MSG-M05.04-06 (BR-M05.04-07) |
| Duplicates | The same photo picked twice for PL-001's photos | One attachment (M25.03, unique per owner and hash) |
| Deleting a referenced record | Delete PL-003 that has a borga agreement | Refused with MSG-M33.01-06 (a document refers to it) |
| Deleting a referenced record | Delete a plot entered by mistake with 2 photos and nothing else | Allowed after MSG-M05.04-12; the 2 photos are deleted with it and purged by the retention job |
| Cancellation | The user leaves the paper form after 2 photos | Draft kept 7 days (M31.07); a discarded draft deletes its photos (M34.01) |
| Concurrency | The owner archives PL-002's lease agreement while a manager, offline, marks `lease_agreement` "নেই" | Both apply; the row shows "নেই" (the archived paper no longer counts); the owner can undo the mark |
| 7 days offline | Data entry photographs papers of three plots over 7 days offline | Documents sync with the plot ops they depend on; uploads follow one by one (M25.02); the checklists update on the phone at once |
| Module disabled | `core.document` switched off | The papers section and the checklist disappear; plot photos stay visible because they are part of the plot record (M34.01) |
| Permission removed | A viewer tries to add a plot photo | `FORBIDDEN` (no `core.document.document.create`) |
| Closed period | — | N/A: papers and photos post nothing |
| Mixed digits | Deed number "৪৫৬৭/২০১৯" entered from the checklist | Stored "4567/2019" (BR-TXT-03) |
| Very large values | A plot with 40 papers of type `other` | The checklist is unaffected; "এই জমির অন্য কাগজ" lists 40, paged by 20 |
| Very large values | A sixth plot photo | Refused with MSG-M05.04-11 |

**10. API**

```
GET  /businesses/{b}/assets/{id}/papers                         agri.farm.plot.view and core.document.document.view
← 200 { "ownership": "own", "missing": 1,
        "rows": [ { "types": ["land_deed"], "state": "present", "count": 1, "latest_issued_on": "2019-03-12" },
                  { "types": ["khatian", "porcha"], "state": "present", "count": 1 },
                  { "types": ["mutation"], "state": "missing" },
                  { "types": ["land_tax_receipt"], "state": "present", "count": 1, "latest_issued_on": "2026-07-15" } ],
        "other_documents": 0,
        "photos": [ { "id": "0194b2…f81", "caption": "উত্তর দিকের আইল", "upload_status": "uploaded" } ] }
PATCH /businesses/{b}/assets/{id}                               agri.farm.plot.update
→ { "version": 6, "attributes": { "papers_absent": ["borga_agreement"] } }
POST  /businesses/{b}/attachments                               core.document.document.create (owner_type asset, M25.02)
PATCH /businesses/{b}/attachments/{id}                          core.document.document.update
→ { "caption": "উত্তর দিকের আইল" }
Errors: VALIDATION_FAILED (MSG-M05.04-11), FORBIDDEN, NOT_FOUND, MODULE_DISABLED
```

Documents use the M34.01 endpoints with `owner_type` `asset`. The list of plots (M05.02) returns `papers_missing` per plot.

**11. Audit events:** `agri.farm.document.marked_absent`, `agri.farm.document.absent_cleared` (plot, type, user); `core.document.attachment.caption_changed`; the document and attachment events of M34.01.

**12. AI:** No in R1.

**13. Acceptance criteria**

AC-M05.04-01. Given PL-001 held `own` with an active দলিল, খতিয়ান and খাজনার রসিদ, when the plot list is opened, then PL-001 shows "১টি কাগজ বাকি" and its checklist shows নামজারি missing.

AC-M05.04-02 (negative). Given a data-entry user, when the user removes a photo of PL-001, then `FORBIDDEN` is returned and the photo stays.

AC-M05.04-03 (offline). Given a data-entry user offline, when the user adds a photo of PL-003 with the caption "উত্তর দিকের আইল", then it shows at once with "ছবি এখনো পাঠানো হয়নি", and after sync the attachment is `uploaded` with the caption and the stored file has no EXIF location.

AC-M05.04-04. Given PL-003 held on borga with no borga agreement, when the owner marks it "মুখে মুখে চুক্তি, কাগজ নেই", then PG-A17 shows no missing papers for PL-003; when a borga agreement is added later, the mark is removed and the row shows present.

AC-M05.04-05 (negative). Given PL-003 is archived, when a manager adds a paper to it, then MSG-M34.01-10 is returned and nothing is saved.

AC-M05.04-06. Given PL-002 with a lease agreement, when it is changed to `own`, then its checklist shows the four `own` rows and the lease agreement is listed under "এই জমির অন্য কাগজ".

---
## 3.20 M06 · Crop Cycle & Activity (`agri.crop_cycle`) — MS2 part

| Item | Value |
|---|---|
| Release and milestone | R1 · MS2 (M06.01, M06.02, M06.04). M06.03 (input use from stock, automatic stock-out and cost) is MS3 (Part 4). |
| Actors | Owner, Manager, Data entry, Viewer; System (automatic status changes from the first activity and the first harvest) |
| Depends on | M41.01–M41.03 (operation, activity and schedule engines), M33.01 and M05.02–M05.03 (plots and their terms), M04.01 and M04.03 (crops, varieties, units), M13.07 (cost to date and true-up), M31.07 (generated fields), M34.01 (photos) |
| Tables | `operations` (type `crop_cycle`), `activities` (crop activity types), `schedules` and `schedule_occurrences` (type `crop_task`); `ledger_lines`, `stock_movements` and `vouchers` read by `operation_id` |
| Switch off | Allowed only while no switched-on module depends on it (M31.03); `agri.labor` and `agri.harvest` do (their manifests in Part 2b M31.01 and M31.03) |

Module rules that apply to every feature here (MOD M06): a crop cycle is an M41 operation of type `crop_cycle`, so its cost and profit come only from ledger lines that carry its `operation_id`, never from a separate total kept by this module; one cycle is one crop on one plot for one season (OI-31), and two crops grown together on one plot are two cycles; the generic rules of M41.01 and M41.02 (numbering, transitions, closed operations, linked vouchers, cancel, `update_own`) apply unchanged and are not repeated here.

**Settings used by M06.01 and M06.02** (all [PROPOSED])

| `platform_settings` key | Value | Note |
|---|---|---|
| `crop_cycle.season_windows` | `{"kharif2": "07-16", "rabi": "10-16", "kharif1": "03-16"}` | First day of each season window; each window ends the day before the next one starts. The crop year starts with `kharif2` [UNVERIFIED, OI-79] |
| `crop_cycle.budget_warn_pct` | 90 | Budget chip turns amber at this share of the budget, red at 100% |
| `crop_cycle.irrigation_hours_warn` | 24 | One irrigation entry above this many hours asks for confirmation (M06.02) |

The app reads these values from the business configuration it pulls (`business_config` sync entity, M25.05).

### M06.01 · Season plan, crop cycle and status workflow

**M06.01 · Season plan, crop cycle and status workflow · MS2 · Agri · M06 (`agri.crop_cycle`) · depends on M41.01, M41.02, M41.03, M33.01, M05.02, M05.03, M13.07, M31.07 · tables `operations` (type `crop_cycle`), `ledger_lines`, `stock_movements`, `activities` (read) · entity type `operation/crop_cycle`**

**1. Description and user story**

This feature is the farmer's view of the operation engine: the crop cycle form with its crop rules, the season plan (plots down the side, the three seasons of a crop year across the top), the cycle list and detail with cost so far, harvested quantity, budget used and the landlord's share on borga land, and the status workflow with its automatic and manual steps. The generic engine (number, transitions, closed operation, delete) is M41.01; this feature adds what is specific to crops: season and crop year, area checks against the plot, borga terms copied from the plot, the summary figures, and the completion, abandon and reopen rules with their cost effects (M13.07).

As a farmer, I want to plan before the season which crop goes on which plot so that I can arrange seed, money and labour in time. Example (sample): on 09/12/2026 রহিম opens the season plan for crop year ২০২৬–২৭ and taps the empty রবি cell of PL-001 "উত্তরের জমি" (33 শতাংশ, own). He chooses সরিষা, planned start 12/12/2026, planned end 15/03/2027, expected yield 6 মণ and budget ৳9,000.00. The cycle CC-26-K7Q2-0010 "সরিষা রবি ২০২৬ – উত্তরের জমি" is saved as `planned`.

As a farmer, I want to see at any time what a crop has cost so far against its budget so that I can stop overspending before harvest.

As an owner, I want the crop's cost to be final only when I close the cycle so that the cost of each মণ in the store is right.

**2. Input fields** (PG-A21; core fields of M41.01 with the crop rules; type fields through M31.07)

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `item_id` | ফসল ও জাত / Crop and variety | picker (crops with their varieties under them, recently used first) | Y (`required_core`) | Active item of type `crop` or `crop_variety` | Last used | — | `operations.item_id` | Y |
| `asset_id` | জমি / Plot | picker (active plots with area and ownership chip) | Y (`required_core`) | Active `land` asset; archived plots are not offered | The plot the form was opened from | — | `operations.asset_id` | Y |
| `planned_start_on` | কবে শুরু / Planned start | date | Y (`required_core`) | Any date; a future date is allowed because this is a plan | Today, or the first day of the season cell it was opened from | — | `operations.planned_start_on` | Y |
| `planned_end_on` | কবে শেষ / Planned end | date | N | ≥ planned start | — | — | `operations.planned_end_on` | Y |
| `season` | মৌসুম / Season | select: রবি, খরিফ-১, খরিফ-২ | Y | Part 1 §5.6 options | The season window that contains the planned start (BR-M06.01-02), with MSG-M06.01-05 | — | `operations.meta.season` → `season_key` | Y |
| `crop_year` | ফসল বছর / Crop year | read-only (system) | Y | BR-M06.01-02 | Computed from season and planned start | — | `operations.meta.crop_year` → `crop_year` (generated, new) | Y |
| `name` | নাম / Name | string | Y | 2–120 characters | `rules.name_template` "{crop} {season} {year} – {plot}"; `{year}` is the year of the planned start | — | `operations.name` | Y |
| `area_used_value`, `area_used_unit` | চাষের জমি / Area cultivated | number + area unit | Y | > 0, 4 decimals; BR-M06.01-03 | The plot's area and unit | — | `operations.meta`; `area_used_dec` computed by the area conversion of M05.02 → `operations.area_dec` | Y |
| `sowing_method` | বপনের ধরন / Planting method | select: সরাসরি বপন, চারা রোপণ | N | Part 1 options | — | — | `operations.meta.sowing_method` | Y |
| `seed_source` | বীজের উৎস / Seed source | select: নিজের, কেনা, সরকারি | N | Part 1 options | — | — | `operations.meta.seed_source` | Y |
| `planned_qty`, `unit_id` | আশা করা ফলন / Expected yield | quantity + mass unit | N | 0–99,999,999,999.999 | Unit মণ (display unit of the crop) | — | `operations.planned_qty` in kg (FR-M41.01-08) | Y |
| `planned_amount` | বাজেট / Budget | money | N | 0.00–999,999,999,999.99 | — | — | `operations.planned_amount` | Y |
| `party_id` | জমির মালিক / Landlord | read-only | Y when the plot is borga | The plot's counterparty (M33.01) | Copied from the plot | — | `operations.party_id` | Y |
| `share_pct` | মালিকের ভাগ (%) / Landlord's share (%) | number | Y while the cycle has a landlord (`party_id` set); hidden otherwise | 0–100, 2 decimals; 0 asks MSG-M05.03-13; `visible_if` `party_id` filled (core column, new rule path) | The plot's `share_pct` (M05.03) | — | `operations.meta.share_pct` → `share_pct` (generated, new) | Y |
| `version` | — | integer | Y for update | FR-ID-05 | — | — | `operations.version` | Y |

**3. Workflow and functional requirements**

Plan and create:

1. The user opens PG-A21 from "নতুন চক্র" on PG-A20, from an empty cell of the season plan, or from a plot (PG-A19). Plot, season and planned start are prefilled from the context.
2. Choosing the planned start suggests the season (MSG-M06.01-05) and computes the crop year; choosing the plot fills the area and, for a borga plot, the landlord and share (MSG-M06.01-06).
3. The form checks the area against the plot and against other open cycles on it (BR-M06.01-03): above the plot's area it refuses; overlapping cycles only warn.
4. Save (offline allowed) creates the operation through M41.01. The crop calendar (M06.04) then offers the crop's task list for the new cycle.

Season plan: PG-A20 has two views, "তালিকা" (cards) and "মৌসুমের ছক" (grid). The grid shows one crop year; each cell lists the cycles of that plot and season as chips (crop, status colour); an empty cell offers "+". The web (PG-W05) shows the same grid with season totals and a "দুটি চক্র পাশাপাশি" comparison.

Copy a plan: "আগের বছরের মতো" lists the cycles of an earlier crop year with a tick each; the user unticks what not to repeat and confirms (MSG-M06.01-13). Each ticked cycle becomes a new `planned` cycle through the ordinary create, so it works offline (BR-M06.01-10).

Status: automatic steps happen inside the entry that causes them (first activity, first harvest); manual steps are the ⋮ menu actions "শুরু", "ফসল তোলা শুরু", "শেষ", "বাদ", "আবার চালু" (M41.01).

FR-M06.01-01. A crop cycle shall require a plot, a crop or variety, a season and a planned start (`entity_types.rules.required_core`, new key); the other fields are optional.

FR-M06.01-02. The form shall suggest the season whose window contains the planned start and shall compute the crop year by BR-M06.01-02 on the phone and again on the server; the server's value is stored. Changing the season or the planned start recomputes the crop year.

FR-M06.01-03. The area cultivated shall not be more than the plot's area; a save above it is refused with MSG-M06.01-02 (`VALIDATION_FAILED`, field `area_used_value`) online, and the phone refuses it before saving offline [PROPOSED, OI-78].

FR-M06.01-04. When other cycles in `planned`, `active` or `harvesting` on the same plot overlap the new cycle's dates and the areas together exceed the plot (BR-M06.01-03), the form shall warn with MSG-M06.01-03 and save after confirmation; the server never refuses for this, and writes the audit event `area_overlap_saved` when its own check finds the overlap.

FR-M06.01-05. When a cycle with the same plot, crop, season and crop year already exists (not deleted), the form shall show MSG-M06.01-04 as a hint and allow the save.

FR-M06.01-06. For a plot held on borga, the cycle shall copy the plot's counterparty into `party_id` and its share terms into `meta.share_pct` and `meta.share_applies_to` at creation and when the plot is changed; the share may then be changed for this cycle by the update key (each change audited); the landlord is changed only on the plot (M05.03).

FR-M06.01-07. The season plan shall show, for the chosen crop year, one row per active plot (and per archived plot that has a cycle in that year, under "পুরোনো জমি"), three columns in the order খরিফ-২, রবি, খরিফ-১, and per column the number of cycles and the total budget; it opens on the crop year that contains today.

FR-M06.01-08. Copying a plan shall create one `planned` cycle per ticked source cycle with the rules of BR-M06.01-10, using new client IDs and ordinary create ops; nothing is copied for a plot that is archived, and nothing for a cell that already has the same crop on the same plot in the target year.

FR-M06.01-09. The cycle list (PG-A20) shall filter by crop year, season, status, plot and crop, search by name or number, and show on each card the crop and variety, plot, status, day count and area; the cost so far is shown only to holders of `core.ledger.ledger.view`.

FR-M06.01-10. The cycle detail (PG-A22) shall show: status with its dates; area cultivated against area sown (from M06.02); harvested quantity against expected yield; activity counts by type; for a borga cycle the landlord's share due (BR-M06.01-04); and, only for holders of `core.ledger.ledger.view`, production cost to date (FR-M13.07-05), cost moved to stock, cost left on the cycle, cost by account and budget used (BR-M06.01-05, -06).

FR-M06.01-11. The server shall return the same figures from one summary call, omitting every money field for a user without `core.ledger.ledger.view`; the phone shall compute them from its synced ledger lines, stock movements and activities by the same rules, add its unsent entries and mark the result "আনুমানিক" (MSG-M31.07-10, FR-M13.07-14).

FR-M06.01-12. The first activity of any type saved on a `planned` cycle shall move it to `active` in the same transaction (`rules.auto_start`), with `started_on` = that activity's date.

FR-M06.01-13. The first harvest saved on a `planned` or `active` cycle (M08.01) shall move it to `harvesting` in the same transaction (`rules.system_transitions`, new key); from `planned` it passes through `active`, with `started_on` = the planned start if that is not after the harvest date, else the harvest date. An automatic step that is no longer needed (the cycle is already at or past the target) is skipped, not rejected.

FR-M06.01-14. Completion ("শেষ") shall be allowed only from `harvesting`, by the update key, with an end date that is not in the future, not before `started_on` and not before the cycle's last harvest (MSG-M06.01-12); the dialog shows harvested quantity and cost (MSG-M06.01-09); the hooks of BR-M41.01-01 run in the same transaction.

FR-M06.01-15. If the cycle has no harvest, completion shall warn with MSG-M06.01-10 and, after confirmation, move no cost (BR-M06.01-08).

FR-M06.01-16. Before a completion made on a phone, the app shall count this phone's unsent entries tagged with the cycle and, if any, warn with MSG-M06.01-11 and offer "এখন পাঠান" (M25.02) before going on.

FR-M06.01-17. Abandon ("বাদ") shall need a reason (MSG-M41.01-08); harvests already recorded stay in stock with their estimated value; no true-up is posted; open tasks are cancelled (BR-M41.01-01).

FR-M06.01-18. Reopen ("আবার চালু") shall be owner only (`agri.crop_cycle.cycle.reverse`), need a reason, reverse the true-up through `CostingService::reopenCycle` and clear `ended_on`; tasks completed at the completion stay completed, and new ones may be added in the calendar (M06.04).

**4. Business rules**

BR-M06.01-01. Name example: the template gives "সরিষা রবি ২০২৬ – উত্তরের জমি" for CC-26-K7Q2-0010. The Aman cycle on the same plot was renamed by the user to "আমন ২০২৬ – উত্তরের জমি" (CC-26-K7Q2-0003); the template only fills the name once and never overwrites a name the user typed.

BR-M06.01-02. Season windows and crop year [PROPOSED, UNVERIFIED, OI-79]. Crop year Y (shown "Y–(Y+1)", for example ২০২৬–২৭) has the windows খরিফ-২ 16/07/Y–15/10/Y, রবি 16/10/Y–15/03/(Y+1) and খরিফ-১ 16/03/(Y+1)–15/07/(Y+1). A cycle belongs to the crop year whose window for the cycle's own season is nearest to its planned start (distance 0 when inside; a tie goes to the earlier year). The season suggestion and the crop year can differ, because a farmer may start a season's crop early. Examples:

| Cycle (sample) | Season | Planned start | Nearest window of that season | Crop year |
|---|---|---|---|---|
| Aman seedbed planned early | খরিফ-২ | 05/07/2026 | 16/07/2026–15/10/2026, 11 days ahead (the 2025 window ended 263 days before) | ২০২৬–২৭ |
| CC-26-K7Q2-0007 potato | রবি | 20/11/2026 | 16/10/2026–15/03/2027, inside | ২০২৬–২৭ |
| Boro (ব্রি ধান ২৮) | রবি | 10/01/2027 | 16/10/2026–15/03/2027, inside | ২০২৬–২৭ |
| Late Aman | খরিফ-২ | 20/10/2026 | 16/07/2026–15/10/2026, 5 days behind (the 2027 window starts 269 days later) | ২০২৬–২৭ |

For 05/07/2026 the suggested season is খরিফ-১ (the window that contains the date); the farmer changes it to খরিফ-২, and the crop year changes from ২০২৫–২৬ to ২০২৬–২৭.

BR-M06.01-03. Area checks, in শতাংশ through the area conversion of M05.02 [PROPOSED, OI-78]:

1. One cycle may not use more than its plot: PL-001 has 33 শতাংশ, so 35 শতাংশ is refused with MSG-M06.01-02.
2. Overlap: another cycle on the plot in `planned`, `active` or `harvesting` occupies it from its `started_on` (or planned start) to its planned end; if the planned end has passed while the cycle is still open, to today; with no planned end, without limit. The new cycle occupies it from its planned start to its planned end (or without limit). If the areas of the overlapping cycles and the new one together exceed the plot, the form warns (MSG-M06.01-03).
3. If the plot's or the cycle's area has no শতাংশ value (a regional unit without a factor, OI-05), the checks run only when both use the same unit; otherwise they are skipped.

Example: CC-26-K7Q2-0010 সরিষা uses all 33 শতাংশ of PL-001 from 12/12/2026 to 15/03/2027. রহিম then plans মসুর ডাল mixed into the same field, 33 শতাংশ, from 12/12/2026, budget ৳4,500.00: together 66 of 33 শতাংশ, so MSG-M06.01-03 names সরিষা; he confirms because the two crops are grown together, and CC-26-K7Q2-0011 is saved. The completed Aman cycle CC-26-K7Q2-0003 is not counted (it is in a final status).

BR-M06.01-04. Borga share [PROPOSED]. The landlord's share due = round₃(harvested quantity of the cycle's main crop × `share_pct` ÷ 100), shown on the detail and on the harvest (M08.01) as information. By-products count only if the cycle's `share_applies_to` says so (M05.03). Examples (sample): CC-26-K7Q2-0005 "আমন ২০২৬ – নদীর ধারের জমি" on PL-003 (borga from হাসান আলী, 50%) has harvested 1,200.000 kg of বিনা ধান ৭: share = round₃(1,200 × 50 ÷ 100) = 600.000 kg, shown as ১৫ মণ. With a share of 33.33%: round₃(1,200 × 33.33 ÷ 100) = 399.960 kg. Nothing is posted in MS2; giving the share out of stock (5175 Landlord share) is M08.05 in MS3.

BR-M06.01-05. Cost figures. Production cost to date C is FR-M13.07-05 (debit minus credit of the production-cost accounts on lines with the cycle's `operation_id`); cost moved to stock M is the credit on 5900 with that `operation_id`; left on the cycle = C − M. Example (sample) CC-26-K7Q2-0003 after its completion on 05/12/2026 (seed, fertilizer, pesticide and irrigation lines come from MS3 entries):

| Account | Amount |
|---|---|
| 5100 Seed | ৳2,400.00 |
| 5110 Fertilizer | ৳6,800.00 |
| 5120 Pesticide | ৳1,900.00 |
| 5130 Irrigation | ৳4,500.00 |
| 5140 Wages | ৳13,200.00 |
| 5150 Machine hire | ৳5,100.00 |
| 5160 Tilling | ৳3,600.00 |
| 5200 Transport | ৳600.00 |
| **Production cost C** | **৳38,100.00** |
| Moved to stock M (harvests ৳24,000.00 + ৳13,500.00, true-up ৳408.00) | ৳37,908.00 |
| Left on the cycle as expense (C − M) | ৳192.00 |

The rows add up to ৳38,100.00, which equals C (BR-M13.07-07, -08).

BR-M06.01-06. Budget used = C ÷ `planned_amount` × 100, rounded half up to a whole number; amber at `crop_cycle.budget_warn_pct` (90), red at 100 or more; no budget, no chip. Example: CC-26-K7Q2-0007 has cost ৳21,450.00 by 15/12/2026 against ৳60,000.00: 35.75 → ৩৬% (MSG-M06.01-08), no colour.

BR-M06.01-07. Automatic steps [PROPOSED]. (a) CC-26-K7Q2-0010 is `planned` from 12/12/2026; on 10/12/2026 রহিম records land preparation on it: the cycle becomes `active` with `started_on` 10/12/2026 (M06.02). (b) A planned cycle with planned start 01/08/2026 and no activities gets its first harvest dated 20/11/2026 from an offline phone: in the harvest's transaction it goes `planned` → `active` (`started_on` 01/08/2026) → `harvesting`, and MSG-M06.01-16 is shown. (c) If the cycle is already `harvesting`, a later harvest changes no status.

BR-M06.01-08. Completion examples. (a) CC-26-K7Q2-0003 is completed on 05/12/2026: the true-up of BR-M13.07-08 posts Dr 1210 Produce stock ৳408.00 / Cr 5900 Crop cost moved to stock ৳408.00, both with the cycle's `operation_id`; debit total ৳408.00, credit total ৳408.00; `completion_count` becomes 1. (b) Zero harvest: the মসুর ডাল cycle CC-26-K7Q2-0011 is moved to `harvesting` and completed on 20/03/2027 with no harvest; MSG-M06.01-10 is confirmed; H_total = 0, so the part moved to stock is ৳0.00 and no ledger entry is made (all lines would be zero, BR-POST-03 as corrected in Part 2b); its whole cost stays as expense of the cycle.

BR-M06.01-09. Reopen example: on 09/12/2026 the owner reopens CC-26-K7Q2-0003 to add a late wage entry. The true-up is reversed on its original date 05/12/2026 (BR-POST-04; the lock date is earlier): Dr 5900 ৳408.00 / Cr 1210 ৳408.00; debit total ৳408.00, credit total ৳408.00 (MSG-M13.07-06). The cycle is `active`, `ended_on` is empty, and the next completion computes the true-up again.

BR-M06.01-10. Copy example [PROPOSED]: on 10/07/2027 রহিম copies crop year ২০২৬–২৭ into ২০২৭–২৮. Ticked: CC-26-K7Q2-0003 আমন and CC-26-K7Q2-0005 আমন (খরিফ-২), CC-26-K7Q2-0010 সরিষা and CC-26-K7Q2-0011 মসুর ডাল (রবি). CC-26-K7Q2-0007 আলু is shown with "লিজ শেষ ৩০/০৬/২০২৭" (MSG-M06.01-17, from M05.03) and he unticks it. Four `planned` cycles are created, CC-27-K7Q2-0001 to CC-27-K7Q2-0004 (new fiscal year). Each copies plot, item, season, area, planting method, seed source, expected yield and budget; planned dates move one year (29 February becomes 28 February); a borga cycle takes the plot's current share; the name keeps the user's wording with the year replaced ("আমন ২০২৬ – উত্তরের জমি" → "আমন ২০২৭ – উত্তরের জমি"), or uses the template if the old name has no year. Tasks are not copied; the calendar offers them (M06.04).

**5. Ledger and stock effect**

The cycle posts nothing itself. Its effects are the hooks of M13.07: the completion true-up (BR-M06.01-08 (a): Dr 1210 ৳408.00 / Cr 5900 ৳408.00, totals ৳408.00 each) and its reversal at reopen (BR-M06.01-09: Dr 5900 ৳408.00 / Cr 1210 ৳408.00, totals ৳408.00 each). A completion with no harvest, an abandon and the borga share shown in MS2 post nothing. Every posting comes from M13.11 (BR-POST-09) [PROPOSED-G4, OI-04].

**6. Status flow** (crop cycle; the generic engine is M41.01)

| From | To | Who | Condition | Side effects |
|---|---|---|---|---|
| (new) | `planned` | `cycle.create` | Planned start after today | Number assigned; tasks offered (M06.04) |
| (new) | `active` | `cycle.create` | Planned start today or earlier | `started_on` = planned start |
| `planned` | `active` | System on the first activity (`auto_start`), or `cycle.update` ("শুরু") | — | `started_on` = activity date or the date chosen |
| `planned`, `active` | `harvesting` | System on the first harvest (`system_transitions`, M08.01), or `cycle.update` from `active` ("ফসল তোলা শুরু") | From `planned` only by the system, through `active` | `started_on` set if empty (FR-M06.01-13) |
| `harvesting` | `completed` | `cycle.update` ("শেষ") | End date rules (FR-M06.01-14); confirmation; zero-harvest warning | `completeCycle` true-up; open tasks completed; `completion_count` + 1 |
| `planned`, `active`, `harvesting` | `abandoned` | `cycle.update` ("বাদ") | Reason 10–250 characters | No cost moves; open tasks cancelled; `ended_on` = date given |
| `completed` | `active` | `cycle.reverse` (owner only) | Reason | `reopenCycle` reverses the true-up; `ended_on` cleared |
| any, nothing refers to it | (deleted) | `cycle.delete` | BR-M41.01-04 | Tombstone |

**7. Permissions** (keys declared by `agri.crop_cycle` in Part 3a M41.01; no new key)

| Action | Key | Owner | Manager | Data entry | Viewer |
|---|---|---|---|---|---|
| See cycles, season plan, quantities, activity counts, budget | `agri.crop_cycle.cycle.view` | ✓ | ✓ | ✓ | ✓ |
| See cost to date, cost by account, budget used | `agri.crop_cycle.cycle.view` and `core.ledger.ledger.view` (Part 2b) | ✓ | ✓ | — | ✓ |
| Create cycles, copy a plan | `agri.crop_cycle.cycle.create` | ✓ | ✓ | ✓ | — |
| Edit, change the share, change status by hand, complete, abandon | `agri.crop_cycle.cycle.update` | ✓ | ✓ | — | — |
| Edit own cycle on the same day | `agri.crop_cycle.cycle.update_own` | ✓ | ✓ | ✓ | — |
| Delete an unused cycle | `agri.crop_cycle.cycle.delete` | ✓ | ✓ | — | — |
| Reopen a completed cycle | `agri.crop_cycle.cycle.reverse`* | ✓ | — | — | — |
| Print and export | `agri.crop_cycle.cycle.export` | ✓ | ✓ | — | ✓ |

\* owner only (BR-M02.03-01). Automatic steps need no key of the user: the user's right to save the activity or harvest is enough. Cost figures follow the §2.3 row "Profit and loss, all reports" (data entry: dashboard only) [PROPOSED, OI-80].

**8. Messages**

| ID | Key | Bangla | English |
|---|---|---|---|
| MSG-M06.01-01 | `agri.crop_cycle.cycle.no_plot` | চক্র শুরু করতে আগে একটি জমি যোগ করুন | Add a plot before starting a crop cycle |
| MSG-M06.01-02 | `agri.crop_cycle.cycle.area_over_plot` | চাষের জমি ({area}) জমির মাপের ({plot_area}) চেয়ে বেশি হতে পারে না | The area cultivated ({area}) cannot be more than the plot ({plot_area}) |
| MSG-M06.01-03 | `agri.crop_cycle.cycle.area_overlap` | এই সময়ে এই জমিতে {names}-ও আছে; মোট চাষের জমি {total}, জমির মাপ {plot_area}। দুই ফসল একসাথে বা পরপর হলে রাখুন। | {names} is also on this plot at this time; together {total} of {plot_area}. Keep it if the crops are grown together or one after the other. |
| MSG-M06.01-04 | `agri.crop_cycle.cycle.same_season` | এই জমিতে এই মৌসুমে আগে থেকেই "{name}" আছে | "{name}" is already on this plot for this season |
| MSG-M06.01-05 | `agri.crop_cycle.cycle.season_suggested` | শুরুর তারিখ দেখে মৌসুম "{season}" ধরা হলো; দরকার হলে বদলান | Season set to "{season}" from the start date; change it if needed |
| MSG-M06.01-06 | `agri.crop_cycle.cycle.borga_terms` | বর্গা: জমির মালিক {landlord}, ভাগ {pct}%। এই চক্রের জন্য ভাগ বদলাতে পারেন। | Borga: landlord {landlord}, share {pct}%. You may change the share for this cycle. |
| MSG-M06.01-07 | `agri.crop_cycle.cycle.landlord_share_due` | জমির মালিক {landlord}-এর ভাগ ({pct}%): {qty} | Landlord {landlord}'s share ({pct}%): {qty} |
| MSG-M06.01-08 | `agri.crop_cycle.cycle.budget_used` | বাজেটের {pct}% খরচ হয়েছে ({cost} / {budget}) | {pct}% of the budget spent ({cost} of {budget}) |
| MSG-M06.01-09 | `agri.crop_cycle.cycle.complete_confirm` | "{name}" শেষ করবেন? তোলা ফসল {qty}, খরচ {cost}। শেষের পরে নতুন এন্ট্রি দিতে আবার চালু করতে হবে। | Complete "{name}"? Harvested {qty}, cost {cost}. After this it must be reopened to add entries. |
| MSG-M06.01-10 | `agri.crop_cycle.cycle.complete_no_harvest` | এই চক্রে কোনো ফসল তোলা লেখা হয়নি। শেষ করলে পুরো খরচ ক্ষতি হিসেবে থাকবে। ফসল নষ্ট হয়ে থাকলে "বাদ" দিন। | No harvest is recorded for this cycle. If you complete it, all its cost stays as a loss. If the crop was lost, mark it abandoned. |
| MSG-M06.01-11 | `agri.crop_cycle.cycle.unsent_before_close` | এই চক্রের {n}টি এন্ট্রি এই ফোন থেকে এখনো যায়নি। আগে পাঠান, নইলে শেষের হিসাবে ধরা হবে না। | {n} entries of this cycle have not been sent from this phone. Send them first, or they will not count in the final cost. |
| MSG-M06.01-12 | `agri.crop_cycle.cycle.end_before_harvest` | শেষের তারিখ শেষবার ফসল তোলার তারিখের ({date}) আগে হতে পারে না | The end date cannot be before the last harvest ({date}) |
| MSG-M06.01-13 | `agri.crop_cycle.cycle.copy_plan_confirm` | {from}-এর {n}টি চক্র {to}-এর পরিকল্পনায় নেওয়া হবে; {skipped}টি বাদ যাবে। ঠিক আছে? | {n} cycles of {from} will be copied into the {to} plan; {skipped} will be skipped. OK? |
| MSG-M06.01-14 | `agri.crop_cycle.cycle.copy_plan_done` | {n}টি পরিকল্পিত চক্র তৈরি হয়েছে | {n} planned cycles created |
| MSG-M06.01-15 | `agri.crop_cycle.cycle.season_cell_empty` | এই মৌসুমে এখনো কোনো ফসল নেই | No crop in this season yet |
| MSG-M06.01-16 | `agri.crop_cycle.cycle.auto_harvesting` | প্রথম ফসল তোলা লেখায় "{name}" এখন ফসল তোলার পর্যায়ে | "{name}" moved to harvesting with its first harvest |
| MSG-M06.01-17 | `agri.crop_cycle.cycle.copy_lease_ends` | লিজ শেষ {date} | Lease ends {date} |

Reused: MSG-M41.01-01 to -08 (saved, status changed, not allowed, delete blocked, closed, closed flag, reopen, abandon), MSG-M13.07-02 and -06 (true-up posted and reversed), MSG-M31.07-10 ("আনুমানিক"), `core.validation.required`, `core.validation.max`.

**9. Edge cases**

| Category | Case | Expected behaviour |
|---|---|---|
| Empty data | "নতুন চক্র" when the business has no plot | MSG-M06.01-01 with a button to the plot form (M05.02); nothing is saved |
| Empty data | Season plan of a crop year with no cycle | Every cell shows "+" and MSG-M06.01-15 |
| Duplicates | Same plot, crop, season and crop year | Saved; hint MSG-M06.01-04 (a second planting or re-sowing is real) |
| Duplicates | The same plan copied twice into one crop year | The second copy skips cells that already have the same crop on the same plot (FR-M06.01-08) |
| Deleting a referenced record | The variety বিনা ধান ৭ is archived while CC-26-K7Q2-0005 uses it | The cycle keeps it, shown "(আর্কাইভ)"; new cycles cannot pick it |
| Deleting a referenced record | Archive PL-001 while CC-26-K7Q2-0010 is `planned` | Refused by M33.01 (BR-M33.01-05) until the cycle is completed, abandoned or deleted |
| Cancellation | The owner closes the completion dialog | No change; no true-up |
| Concurrency | A manager edits the area on the web while the creator edits it on the phone | The second save gets `VERSION_CONFLICT` (FR-ID-05) and shows both values |
| Concurrency | Two offline phones send the first activity and the first harvest of a planned cycle | Applied in arrival order; whichever comes first runs its automatic step; the other's step is skipped if no longer needed (FR-M06.01-13), never rejected |
| 7 days offline | A cycle created, 12 activities and one harvest entered offline | Create op first, the others depend on it; `auto_start` on the first activity, `harvesting` with the harvest; the phone's summary shows "আনুমানিক" until sync |
| Module disabled | `agri.harvest` switched off | The ফসল tab and harvested figures are hidden; "ফসল তোলা শুরু" by hand still works |
| Module disabled | Owner tries to switch `agri.crop_cycle` off while `agri.labor` is on | Refused, naming `agri.labor` (FR-M31.03-R02); when allowed, cycles are hidden and ledger lines keep `operation_id` |
| Permission removed | A Viewer loses `core.ledger.ledger.view` | After the menu refresh the cost cards are hidden, the summary call omits money fields and cached cost figures are cleared |
| Closed period | Completion dated on or before the lock date with a non-zero true-up | Online: `PERIOD_LOCKED`; choose a later date. Offline: the true-up is dated the day after the lock date and flagged `posted_late` (BR-POST-08) |
| Mixed digits | Area "৩৩.৫" শতাংশ; expected yield "৬০" মণ | 33.5000 শতাংশ; 2400.000 kg |
| Very large values | 300 plots in the season plan | Rows load 50 at a time with a plot search; the season totals are computed by the server over all rows |

**10. API**

```
GET  /businesses/{b}/operations?type=crop_cycle&crop_year=2026&season=rabi&status=planned      agri.crop_cycle.cycle.view
GET  /businesses/{b}/operations/season-plan?type=crop_cycle&crop_year=2026                                    agri.crop_cycle.cycle.view
← 200 { "crop_year": 2026, "label": "২০২৬–২৭",
        "seasons": [ { "key": "kharif2", "from": "2026-07-16", "to": "2026-10-15" },
                     { "key": "rabi", "from": "2026-10-16", "to": "2027-03-15" },
                     { "key": "kharif1", "from": "2027-03-16", "to": "2027-07-15" } ],
        "rows": [ { "asset_id": "…a01", "code": "PL-001", "name": "উত্তরের জমি", "area_dec": "33.0000", "ownership": "own",
                    "cells": { "kharif2": [ { "id": "…c03", "code": "CC-26-K7Q2-0003", "item": "ব্রি ধান ৪৯", "status": "completed" } ],
                               "rabi": [ { "id": "…c10", "code": "CC-26-K7Q2-0010", "item": "সরিষা", "status": "planned" },
                                         { "id": "…c11", "code": "CC-26-K7Q2-0011", "item": "মসুর ডাল", "status": "planned" } ],
                               "kharif1": [] } } ],
        "totals": { "rabi": { "cycles": 3, "planned_amount": "73500.00" } },
        "next_cursor": null }
POST /businesses/{b}/operations                                                                agri.crop_cycle.cycle.create
→ { "id": "0193ff…c10", "operation_type": "crop_cycle", "code": "CC-26-K7Q2-0010", "name": "সরিষা রবি ২০২৬ – উত্তরের জমি",
    "asset_id": "…a01", "item_id": "…mustard", "planned_start_on": "2026-12-12", "planned_end_on": "2027-03-15",
    "planned_qty": "6", "unit_id": "…maund", "planned_amount": "9000.00",
    "meta": { "season": "rabi", "crop_year": 2026, "area_used_value": 33, "area_used_unit": "decimal", "area_used_dec": 33 } }
← 201 { "id": "0193ff…c10", "status": "planned", "planned_qty": "240.000", "version": 1 }
GET  /businesses/{b}/operations/{id}/summary                                                    agri.crop_cycle.cycle.view (money: + core.ledger.ledger.view)
← 200 { "operation_id": "…c03", "as_of": "2026-12-05T18:20:11+06:00", "status": "completed",
        "area": { "used_dec": "33.0000", "sown_dec": "33.0000" },
        "harvest": { "count": 2, "qty_base": "2500.000", "planned_qty_base": "2400.000" },
        "activities_by_type": [ { "type": "irrigation", "count": 6, "qty": "36.000", "unit": "hour" } ],
        "borga": null,
        "cost": { "production_cost": "38100.00", "moved_to_stock": "37908.00", "left_on_cycle": "192.00",
                  "by_account": [ { "code": "5100", "amount": "2400.00" }, { "code": "5140", "amount": "13200.00" }, "…" ],
                  "budget": null, "budget_used_pct": null } }
POST /businesses/{b}/operations/{id}/transition                                                 agri.crop_cycle.cycle.update
→ { "to": "completed", "on": "2026-12-05", "confirm_no_harvest": false }
← 200 { "id": "…c03", "status": "completed", "ended_on": "2026-12-05", "cost_adjustment_id": "…ca07" }
Errors: VALIDATION_FAILED (area above the plot MSG-M06.01-02; end date MSG-M06.01-12; missing required core field),
        INVALID_TRANSITION, VERSION_CONFLICT, PERIOD_LOCKED, FORBIDDEN, MODULE_DISABLED
```

For a user without `core.ledger.ledger.view` the summary has no `cost` key. A completion of a cycle with no harvest needs `"confirm_no_harvest": true`, otherwise `VALIDATION_FAILED` with MSG-M06.01-10. The overlap check runs in the app or web page before saving (FR-M06.01-04); the server recomputes it only to write the audit event and never refuses for it. Sync entity `operation` (M25.05) carries the same fields; a copied plan is ordinary create ops.

**11. Audit events:** those of M41.01 (`.status_changed` also records `by` = `user` or `system` and the entry that caused an automatic step), plus `agri.crop_cycle.cycle.area_overlap_saved` (written when the server's own overlap check exceeds the plot: areas and the cycles named), `agri.crop_cycle.cycle.share_changed` (old and new share), `agri.crop_cycle.cycle.plan_copied` (from and to crop year, created and skipped cycle IDs).

**12. AI:** No. The AI entry beta (M36, Part 5) does not create cycles.

**13. Acceptance criteria**

AC-M06.01-01. Given today is 09/12/2026, PL-001 has 33 শতাংশ and no open cycle, when রহিম creates সরিষা with planned start 12/12/2026, then CC-26-K7Q2-0010 is saved as `planned` with name "সরিষা রবি ২০২৬ – উত্তরের জমি", season `rabi`, crop year 2026 and area 33.0000 শতাংশ.

AC-M06.01-02 (negative). Given PL-001 has 33 শতাংশ, when a user saves a cycle on it with 35 শতাংশ, then MSG-M06.01-02 is shown and nothing is saved, both online (`VALIDATION_FAILED`) and offline (refused on the phone).

AC-M06.01-03. Given CC-26-K7Q2-0010 uses all of PL-001 from 12/12/2026 to 15/03/2027, when রহিম saves মসুর ডাল on PL-001 with 33 শতাংশ from 12/12/2026 and confirms MSG-M06.01-03, then CC-26-K7Q2-0011 is saved and the audit log has `agri.crop_cycle.cycle.area_overlap_saved`.

AC-M06.01-04. Given CC-26-K7Q2-0005 on borga plot PL-003 (হাসান আলী, 50%) has harvested 1,200.000 kg, when the owner opens its detail, then MSG-M06.01-07 shows 600.000 kg (১৫ মণ) and no ledger line exists for the share.

AC-M06.01-05 (negative). Given a data-entry member without `core.ledger.ledger.view`, when the member opens CC-26-K7Q2-0007, then activity counts and harvested quantity are shown, no cost or budget-used card is shown, and the summary response has no `cost` key.

AC-M06.01-06 (offline). Given a `planned` cycle with planned start 01/08/2026 and no activities, when an offline phone later syncs its first harvest dated 20/11/2026, then in the harvest's transaction the cycle goes to `active` with `started_on` 01/08/2026 and then to `harvesting`.

AC-M06.01-07 (negative). Given the last harvest of CC-26-K7Q2-0003 is dated 28/11/2026, when the owner completes it with end date 27/11/2026, then MSG-M06.01-12 is returned and the status stays `harvesting`.

AC-M06.01-08. Given CC-26-K7Q2-0011 is `harvesting` with no harvest, when the owner completes it and confirms MSG-M06.01-10, then it is `completed`, `completion_count` is 1 and no ledger entry is created.

---

### M06.02 · Field work: land preparation, sowing, irrigation, fertilizer, pesticide and other crop activities

**M06.02 · Field work: land preparation, sowing, irrigation, fertilizer, pesticide and other crop activities · MS2 · Agri · M06 (`agri.crop_cycle`) · depends on M41.02, M41.03, M06.01, M31.07, M34.01, M25.03 · tables `activities`, `schedule_occurrences`, `attachments` · entity types `activity/land_preparation`, `activity/seedbed`, `activity/sowing`, `activity/transplanting`, `activity/irrigation`, `activity/fertilizer`, `activity/pesticide`, `activity/weeding`, `activity/other`**

**1. Description and user story**

This feature is the crop work diary: the nine crop activity types of Part 1 §5.5 on the activity form PG-A23, each with its own fields and quantity, on a crop cycle and its plot, with photos, linked to the planned task it fulfils. The engine (save, edit, cancel, offline, link to a task, look-alike check) is M41.02. This feature adds the crop rules: which types are offered for the cycle's planting method, which plot each type may name, the area and hour checks, the automatic start of a planned cycle, the per-type summary on the cycle detail, and the hand-off to attendance (M07.02) and machine hire (M07.04). In MS2 these types post nothing: the cost of inputs comes with input use (M06.03, MS3) and cash costs such as bought water with the expense entry (M13.03, MS3), both tagged with the cycle. `labour_attendance` and `machine_use` are M07.02 and M07.04.

As a farmer, I want to note each day's work on the crop in a few taps so that at the end of the season I can see when I sowed, how often I irrigated and what I sprayed. Example (sample): on 21/11/2026 রহিম records "বপন" of 20 শতাংশ of potato on CC-26-K7Q2-0007, with a photo.

As a manager, I want the work entered by others to be counted per type so that I can see at a glance that the potato field had 3 irrigations of 12 hours in all.

**2. Input fields** (PG-A23; common fields are those of M41.02; per-type rules below)

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `activity_type` | কী কাজ / Work | chips | Y | One of the nine crop types; order and "আরও" by BR-M06.02-01 | From the task, if opened from one | — | `activities.activity_type` | Y |
| `operation_id` | কোন চক্র / Crop cycle | picker | Y | A cycle not deleted; online not in a final status (FR-M41.01-06) | The cycle it was opened from | — | `activities.operation_id` | Y |
| `asset_id` | কোন জমি / Plot | picker (only for `seedbed`) | Y | The cycle's plot; for `seedbed` any active land plot (BR-M06.02-02) | The cycle's plot | — | `activities.asset_id` | Y |
| `occurred_on` | তারিখ / Date | date | Y | Not in the future (BR-DATE-01) | Today | — | `activities.occurred_on` | Y |
| `qty`, `unit_id` | পরিমাণ / Quantity | quantity + unit | N; shown only for `seedbed`, `sowing`, `transplanting` (area) and `irrigation` (hour) | > 0; an area unit or hour | `sowing`, `transplanting`: area of the cycle not yet covered; others empty | — | `activities.qty`, `unit_id` | Y |
| `method` | কীভাবে / Method (`land_preparation`: টিলার, ট্রাক্টর, লাঙল, মই) | select | N | Part 1 options | — | — | `activities.data.method` | Y |
| `passes` | কয়বার / Passes (`land_preparation`) | integer | N | 1–10 | — | — | `activities.data.passes` | Y |
| `method` | সেচের পদ্ধতি / Method (`irrigation`: নিজের পাম্প, পানি কেনা, খাল, বৃষ্টি) | select | N | Part 1 options | Last used on this cycle | — | `activities.data.method` | Y |
| `method` | প্রয়োগ / Method (`fertilizer`: ছিটিয়ে, গোড়ায়, স্প্রে) | select | N | Part 1 options | — | — | `activities.data.method` | Y |
| `target_problem` | কোন সমস্যার জন্য / Target pest or disease (`pesticide`) | text | N | ≤ 80 characters | — | — | `activities.data.target_problem` | Y |
| `title` | কাজের নাম / Work name (`other`) | text | Y for `other` | ≤ 80 characters | — | — | `activities.data.title` | Y |
| `party_id` | কে করেছে / Done by | picker (MS2 party subset, M07.01) | N | Active party | — | — | `activities.party_id` | Y |
| `schedule_occurrence`, `notes`, `files[]`, `reason` | As M41.02 | — | — | M41.02 | — | — | M41.02 | Y |

**3. Workflow and functional requirements**

1. PG-A23 opens from the cycle detail, the calendar (M06.04), a reminder or the "+" button; the cycle and plot are prefilled. The chips show the crop types first (BR-M06.02-01), then "শ্রমিকের হাজিরা" and "যন্ত্র ব্যবহার" when `agri.labor` is on (M07.02, M07.04).
2. The chosen type shows its fields; quantity defaults follow BR-M06.02-03.
3. Before saving, the app runs the area and hour checks (BR-M06.02-03, -04) and the look-alike check of M25.03.
4. Save (offline allowed) follows M41.02. If the cycle was `planned`, it becomes `active` in the same transaction (FR-M06.01-12) and MSG-M06.02-05 is shown.
5. After a save, the app may offer one follow-up (BR-M06.02-05): record the machine hire, or record the named person's attendance. A follow-up opens the other form prefilled; nothing is saved without the user.

FR-M06.02-01. The form shall offer the nine crop activity types of Part 1 §5.5 for a crop cycle, ordered and grouped by the cycle's planting method (BR-M06.02-01); a type hidden under "আরও" stays selectable.

FR-M06.02-02. An activity of any crop type except `seedbed` shall be on the cycle's plot; `asset_id` is set from the cycle and cannot be changed (MSG-M06.02-02). A `seedbed` may name any active land plot of the business.

FR-M06.02-03. Quantity shall be shown only for `seedbed`, `sowing` and `transplanting` (area, units of M04.03) and `irrigation` (hours); for other crop types `qty` and `unit_id` stay empty.

FR-M06.02-04. For `sowing` and for `transplanting`, if the area of this activity plus the area of the cycle's other non-cancelled activities of the same type exceeds the cycle's area cultivated, the app shall warn with MSG-M06.02-03 and save after confirmation; the server accepts it.

FR-M06.02-05. An `irrigation` entry above `crop_cycle.irrigation_hours_warn` hours shall warn with MSG-M06.02-04 and save after confirmation.

FR-M06.02-06. Naming a person in "কে করেছে" shall post nothing; the form shows MSG-M06.02-06 under the field.

FR-M06.02-07. The cycle detail's কাজ tab shall show the activities newest first (FR-M41.02-11) and, above them, one line per type with the count and, for types with a quantity, the total (MSG-M06.02-09); cancelled activities are not counted.

FR-M06.02-08. The sown area of the cycle shall be the total of its non-cancelled `sowing` activities, or of `transplanting` activities when the planting method is চারা রোপণ, converted to শতাংশ; it is shown against the area cultivated on the detail header (M06.01).

FR-M06.02-09. In MS2 the crop activity types shall have no linked voucher; `fertilizer`, `pesticide`, `seedbed`, `sowing`, `transplanting` and `irrigation` get an input section in MS3 (M06.03) [PROPOSED].

FR-M06.02-10. After a `land_preparation` saved with method টিলার or ট্রাক্টর, and after any crop activity with a person in "কে করেছে", the app shall offer the follow-up of BR-M06.02-05 if `agri.labor` is on and the user holds that form's create key; the offer is shown once per save and can be dismissed.

FR-M06.02-11. Activities of a crop type shall be accepted whatever their date relative to the lock date, because they post nothing (§3.0.11 applies to postings); a linked voucher, when one exists in MS3, follows BR-POST-07 and -08.

FR-M06.02-12. The web activities page (PG-W06) shall list activities of all cycles by date, with filters by cycle, plot, type and date range, and export with `agri.crop_cycle.activity.export`.

**4. Business rules**

BR-M06.02-01. Chip order [PROPOSED]: জমি তৈরি, বীজতলা, বপন, রোপণ, সেচ, সার দেওয়া, বালাইনাশক দেওয়া, নিড়ানি, অন্যান্য কাজ. Planting method সরাসরি বপন moves বীজতলা and রোপণ under "আরও"; চারা রোপণ moves বপন under "আরও"; no planting method shows all.

BR-M06.02-02. Plot rule example: on 05/07/2026 the Aman seedbed of CC-26-K7Q2-0003 (PL-001) was made on PL-003 "নদীর ধারের জমি": a `seedbed` with `asset_id` PL-003 was accepted, and it does not count in the sown area of the cycle. A `land_preparation` for CC-26-K7Q2-0007 (PL-002) that names PL-003 is refused with MSG-M06.02-02 (`VALIDATION_FAILED`, field `asset_id`).

BR-M06.02-03. Sowing area example (sample): CC-26-K7Q2-0007 uses 40 শতাংশ. On 20/11/2026 রহিম records sowing of 25 শতাংশ; on 21/11/2026 the form proposes the remaining 15 শতাংশ, he types 20: 25 + 20 = 45 of 40, so MSG-M06.02-03 is shown; he confirms and the header shows বোনা ৪৫ / ৪০ শতাংশ in amber.

BR-M06.02-04. Hours example: an irrigation entry of 30 hours is above 24, so MSG-M06.02-04 asks for confirmation (a farmer may enter a week's pumping at once).

BR-M06.02-05. Follow-ups [PROPOSED]. (a) On 10/12/2026 রহিম records জমি তৈরি on CC-26-K7Q2-0010 with method টিলার, 2 passes: MSG-M06.02-07 offers the machine-use form (M07.04) prefilled with the date, cycle, plot and work "জমি তৈরি". (b) On 15/12/2026 a সার দেওয়া on CC-26-K7Q2-0007 (the task "ইউরিয়া দিন ও মাটি তুলুন") names জলিল in "কে করেছে": MSG-M06.02-08 offers the attendance form (M07.02) prefilled with জলিল, the date, the cycle and work "মাটি তোলা". The crop activity itself never creates a wage or hire entry, so the cost is never counted twice.

BR-M06.02-06. Summary example (sample): CC-26-K7Q2-0007 by 21/12/2026 has irrigation entries on 30/11/2026 (4 hours), 15/12/2026 (4 hours) and 21/12/2026 (4 hours): the কাজ tab shows "সেচ: ৩ বার, মোট ১২ ঘণ্টা". If the 15/12/2026 entry is cancelled, the line becomes "সেচ: ২ বার, মোট ৮ ঘণ্টা".

**5. Ledger and stock effect:** None in MS2. Crop activity types have no linked voucher (FR-M06.02-09). From MS3 their costs reach the cycle through input use (M06.03, `consume_out`, Dr the expense account by item category / Cr 1200 Input stock, with `operation_id`) and through expenses tagged with the cycle (M13.03); both are specified in Part 4 with balanced examples.

**6. Status flow** (`activities.status`, as M41.02)

| From | To | Who | Condition | Side effects |
|---|---|---|---|---|
| (new) | `done` | `agri.crop_cycle.activity.create` | Valid; cycle not closed (online) | Task occurrence `done` if linked; a `planned` cycle becomes `active` (FR-M06.01-12) |
| `done` | `done` (edited) | `agri.crop_cycle.activity.update`, or `agri.crop_cycle.activity.update_own` (creator, same Dhaka date) | `version` matches | Sown area and summary recomputed |
| `done` | `cancelled` | `agri.crop_cycle.activity.reverse` | Reason 10–250 characters | Task occurrence reopened; sown area and summary recomputed; the cycle's status does not go back |

**7. Permissions** (keys declared by `agri.crop_cycle` in Part 3a M41.02; no new key)

| Key | Owner | Manager | Data entry | Viewer |
|---|---|---|---|---|
| `agri.crop_cycle.activity.view` | ✓ | ✓ | ✓ | ✓ |
| `agri.crop_cycle.activity.create` | ✓ | ✓ | ✓ | — |
| `agri.crop_cycle.activity.update` | ✓ | ✓ | — | — |
| `agri.crop_cycle.activity.update_own` | ✓ | ✓ | ✓ | — |
| `agri.crop_cycle.activity.reverse` | ✓ | ✓ | — | — |
| `agri.crop_cycle.activity.export` | ✓ | ✓ | — | ✓ |

The follow-up offers also need the create key of the other form (M07.02, M07.04).

**8. Messages**

| ID | Key | Bangla | English |
|---|---|---|---|
| MSG-M06.02-01 | `agri.crop_cycle.activity.empty` | এই চক্রে এখনো কোনো কাজ লেখা হয়নি | No work recorded for this cycle yet |
| MSG-M06.02-02 | `agri.crop_cycle.activity.plot_must_match` | এই কাজ চক্রের জমিতেই লেখা যায়; শুধু বীজতলা অন্য জমিতে হতে পারে | This work is recorded on the cycle's plot; only a seedbed may be on another plot |
| MSG-M06.02-03 | `agri.crop_cycle.activity.area_total_over` | {type} মোট {total} হচ্ছে, কিন্তু চাষের জমি {area}। ঠিক আছে? | {type} would total {total}, but the area cultivated is {area}. OK? |
| MSG-M06.02-04 | `agri.crop_cycle.activity.hours_high` | একটি এন্ট্রিতে {hours} ঘণ্টা সেচ লেখা হচ্ছে। ঠিক আছে? | {hours} hours of irrigation in one entry. OK? |
| MSG-M06.02-05 | `agri.crop_cycle.activity.auto_started` | প্রথম কাজ লেখায় "{name}" চালু হলো ({date} থেকে) | "{name}" started with its first work ({date}) |
| MSG-M06.02-06 | `agri.crop_cycle.activity.worker_no_wage` | এখানে নাম দিলে মজুরি হিসাব হয় না; মজুরি হাজিরায় লিখুন | Naming someone here does not record wages; record wages as attendance |
| MSG-M06.02-07 | `agri.crop_cycle.activity.offer_machine_hire` | যন্ত্র ভাড়া করে চাষ হলে ভাড়াটাও লিখবেন? | If the machine was hired, record the hire too? |
| MSG-M06.02-08 | `agri.crop_cycle.activity.offer_attendance` | {worker}-এর {date}-এর হাজিরা লিখবেন? | Record {worker}'s attendance for {date}? |
| MSG-M06.02-09 | `agri.crop_cycle.activity.type_summary` | {type}: {count} বার, মোট {qty} | {type}: {count} times, total {qty} |

Reused: MSG-M41.02-01 to -08, `core.validation.required`, `core.validation.max`.

**9. Edge cases**

| Category | Case | Expected behaviour |
|---|---|---|
| Empty data | A cycle with no activity | MSG-M06.02-01 above the type chips |
| Empty data | Sowing saved with the quantity cleared | Saved without quantity; the sown area counts nothing for it and the header shows "—" if no sowing has an area |
| Duplicates | Owner and manager both record the same irrigation of the same day and hours | The second is saved and flagged `possible_duplicate` (M25.03); the summary counts both until one is cancelled |
| Deleting a referenced record | PL-003, the plot of a seedbed, is archived later | The seedbed keeps its plot (M41.02); new seedbeds cannot pick PL-003 |
| Cancellation | A sowing linked to the task "আলু বপন" is cancelled | Status `cancelled` with reason; the task occurrence returns to `pending` or `missed`; sown area drops by its area |
| Concurrency | Two offline phones each record the remaining 15 শতাংশ of sowing | Both are accepted (BR-M06.02-03 is a warning); after sync the header shows 55 / 40 শতাংশ in amber |
| 7 days offline | 15 activities on CC-26-K7Q2-0007 over 7 days, one with a photo | Each is one op; counts and totals are computed on the phone and marked "আনুমানিক" until sent; the photo uploads after the record (M25.02) |
| Module disabled | `agri.labor` switched off | No follow-up offers and no attendance or machine chips; "কে করেছে" still lists parties |
| Permission removed | A data-entry user's create key is removed while 3 entries wait | The ops are rejected `FORBIDDEN` and listed in Not sent (M25.02) |
| Closed period | A weeding dated before the lock date | Accepted; crop activities post nothing (FR-M06.02-11) |
| Mixed digits | Sowing "১২.৫" শতাংশ; irrigation "৪" ঘণ্টা | 12.500; 4.000 |
| Very large values | One irrigation entry of 30 hours; a quantity above 99,999,999,999.999 | 30: MSG-M06.02-04, saved after confirmation; above the number type: `core.validation.max` |

**10. API** (the activity endpoints of M41.02 with crop types)

```
GET  /businesses/{b}/activities?operation_id=…c07&type=sowing,transplanting&from=2026-11-01         agri.crop_cycle.activity.view
POST /businesses/{b}/activities                                                                  agri.crop_cycle.activity.create
→ { "id": "0193fb…t05", "activity_type": "sowing", "operation_id": "…c07", "asset_id": "…a02",
    "occurred_on": "2026-11-21", "qty": "20", "unit_id": "…decimal", "data": {},
    "attachments": [ { "id": "0193fb…f05", "sha256": "…", "size_bytes": 231000, "mime": "image/webp" } ] }
← 201 { "id": "0193fb…t05", "status": "done", "flags": [], "version": 1 }
POST /businesses/{b}/activities                                       (seedbed on another plot)
→ { "id": "0193fb…t06", "activity_type": "seedbed", "operation_id": "…c03", "asset_id": "…a03", "occurred_on": "2026-07-05", "qty": "3", "unit_id": "…decimal" }
← 201 { "id": "0193fb…t06", "status": "done", "version": 1 }
Errors: VALIDATION_FAILED (plot not the cycle's MSG-M06.02-02; quantity on a type without one; title missing for "other"),
        UNKNOWN_FIELD, VERSION_CONFLICT, INVALID_TRANSITION (closed cycle, already cancelled), FORBIDDEN, MODULE_DISABLED
```

The per-type counts and the sown area come with the cycle summary of M06.01 (`activities_by_type`, `area.sown_dec`). Sync entity `activity` (M25.05). The area and hour checks run in the app or web page before saving; the server accepts the values and never rejects an op for them.

**11. Audit events:** those of M41.02 (`core.operation.activity.created`, `.updated`, `.cancelled`); this feature adds none.

**12. AI:** No in this feature. AI entry (M36.02, Part 5) has only a hook here: the R1 beta drafts only the types of BR-M36.02-01, so words describing a crop activity, for example "আজ আলুর জমিতে ৪ ঘণ্টা সেচ দিলাম", are answered `failed` with `unsupported_type` and a button to the manual form (FR-M36.02-25). Crop activity drafts are candidates for a later release (OI-151).

**13. Acceptance criteria**

AC-M06.02-01. Given CC-26-K7Q2-0007 uses 40 শতাংশ and has a sowing of 25 শতাংশ on 20/11/2026, when রহিম records a sowing of 20 শতাংশ on 21/11/2026 and confirms MSG-M06.02-03, then the activity is saved and the cycle's sown area is 45.000 of 40 শতাংশ shown in amber.

AC-M06.02-02 (negative). Given CC-26-K7Q2-0007 is on PL-002, when a land preparation for it is sent with `asset_id` PL-003, then `VALIDATION_FAILED` with MSG-M06.02-02 is returned and nothing is saved.

AC-M06.02-03. Given CC-26-K7Q2-0010 is `planned` with planned start 12/12/2026, when রহিম records জমি তৈরি on it dated 10/12/2026, then the cycle becomes `active` with `started_on` 10/12/2026 in the same transaction and MSG-M06.02-05 is shown.

AC-M06.02-04 (offline). Given a phone without internet, when three irrigation entries of 4 hours each are saved on CC-26-K7Q2-0007, then the কাজ tab shows "সেচ: ৩ বার, মোট ১২ ঘণ্টা" marked "আনুমানিক", and after sync the same line is shown without the mark.

AC-M06.02-05 (negative). Given a data-entry user created a weeding today, when the user tries to cancel it, then `FORBIDDEN` is returned because cancelling needs `agri.crop_cycle.activity.reverse` (FR-M41.02-06).

AC-M06.02-06. Given an active cycle on PL-001 with planting method চারা রোপণ, when a seedbed of 3 শতাংশ is recorded for it on PL-003, then it is accepted with `asset_id` PL-003 and does not count in the sown area.

AC-M06.02-07. Given `agri.labor` is on and the user holds the attendance create key, when a weeding naming জলিল is saved, then no voucher exists for it, MSG-M06.02-06 was shown under the field, and MSG-M06.02-08 offers the attendance form prefilled with জলিল and the date.

---
### M06.04 · Crop calendar, reminders and planned vs actual

**M06.04 · Crop calendar, reminders and planned vs actual · MS2 · Agri · M06 (`agri.crop_cycle`) · depends on M41.03, M41.02, M41.01, M04.01, M22.02, M25.05, M06.01 · tables `crop_task_templates` (new), `crop_task_template_lines` (new), `schedules` (`template_line_id` addition), `schedule_occurrences`, `activities` (read) · entity types `schedule/crop_task`, `activity/*` (new rules key `plannable`)**

**1. Description and user story**

The schedule engine (M41.03) already turns a task's rule into dated occurrences, reminds at 07:00 (NTF-14) and marks a task missed 3 days after its date; an activity marks it done (M41.02). This feature adds what makes it a crop calendar for a farmer:

1. **Task lists** (কাজের তালিকা): a list of tasks per crop or variety and season, each with an expected activity type and a day counted from the cycle's start, from sowing or from transplanting. Platform lists are written by a content admin from a published crop guide and approved only after an agronomist has checked them. The days in them are agronomy, so every sample list in this SRS is [UNVERIFIED] (OI-81).
2. **Applying a list** to a cycle when the cycle is created (M06.01) or later. The list's tasks become ordinary `crop_task` schedules of that cycle, so the farmer can change, skip or remove any of them without touching the list or other farms.
3. **Keeping dates in step**: when the cycle's start date changes, or when the actual sowing or transplanting date is recorded, the pending dates of the list's tasks move; dates already done stay.
4. **Calendar views**: an agenda on the phone (PG-A24) and a month grid on the web (PG-W07), filtered by plot, cycle, kind and work type, with expected dates beyond the 60-day horizon shown as "সম্ভাব্য".
5. **Planned vs actual**: for each cycle, which tasks were done on time, early, late, not done or skipped, and which work was done without a plan. The cycle detail (M06.01, PG-A22 tab "ক্যালেন্ডার") shows the summary.

Who maintains task lists, and why [PROPOSED]: the platform keeps the lists as master data because crop timings must be checked once, centrally, by someone qualified, and must not drift from farm to farm. Each cycle gets its own copy (schedules), so a farmer's change never alters the platform list, and a new list version never changes a running cycle. A business may also keep its own list, made only by saving the tasks of one of its cycles ("তালিকা হিসেবে রাখুন"), because many farmers grow the same crop the same way every year. Business lists are never shared with other businesses.

As a farmer, I want the potato tasks to appear by themselves when I start a potato crop so that I do not forget the top dressing or an irrigation. Example (sample): রহিম creates CC-26-K7Q2-0007 (potato, ডায়মন্ড, rabi) on 20/11/2026; the app suggests the list "আলু – রবি" with 5 tasks and he keeps it ticked; "ইউরিয়া দিন ও মাটি তুলুন" lands on 15/12/2026.

As a farmer, I want to see at the end of the season which tasks I did late or missed so that I plan better next year.

As a content admin, I want to draft a task list and have a second admin approve it after an agronomist checks it so that farmers never get unchecked advice.

**2. Input fields**

Task list choice (on the cycle form PG-A21 of M06.01, and on "তালিকা থেকে কাজ যোগ" in the cycle's calendar tab):

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `task_template_id` | কাজের তালিকা / Task list | picker | N | An `approved` list of the platform or of this business for the cycle's crop or its variety; season empty or equal to the cycle's season | The list chosen by BR-M06.04-01; "কোনো তালিকা নয়" when none matches | — | Not stored on the cycle; each created schedule keeps `template_line_id` | Y (lists pulled, M25.05) |
| `line_ids[]` | কোন কাজগুলো লাগবে / Tasks to add | checklist | N | Lines of the chosen list | All lines ticked | One active schedule per cycle and line | `schedules.template_line_id` | Y |

Save as list (cycle calendar tab, "তালিকা হিসেবে রাখুন"):

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `name` | তালিকার নাম / List name | string | Y | 2–120 characters after BR-TXT-01 | "{crop} – {season} ({year})" | Active lists of the business, normalized name (MSG-M06.04-16) | `crop_task_templates.name` | Y |
| `from_operation_id` | কোন চক্র থেকে / From cycle | context | Y | A cycle of the business with at least one active or completed `crop_task` schedule | The open cycle | — | Copied into lines; not stored | Y |

Calendar filters (PG-A24, PG-W07):

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `from`, `to` | কবে থেকে, কবে পর্যন্ত / From, to | date | Y | `to` ≥ `from`; at most 92 days apart | App: today to today + 60; web: the month shown | — | Query only | Y |
| `asset_id` | জমি / Plot | picker | N | Plot of the business | All | — | Query only | Y |
| `operation_id` | চক্র / Crop cycle | picker | N | Cycle of the business | All open cycles | — | Query only | Y |
| `schedule_type` | ধরন / Kind | multi select | N | `crop_task`, `reminder`, `lease_due` for which the user has the view key and whose module is on | All allowed | — | Query only | Y |
| `activity_type` | কী কাজ / Work | multi select | N | Plannable activity types | All | — | Query only | Y |
| `status` | অবস্থা / Status | multi select | N | `pending`, `done`, `skipped`, `missed`, `projected` | Pending, missed, projected | — | Query only | Y |

Task list (admin, PG-D08 tab "কাজের তালিকা"; header):

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `crop_item_id` | ফসল বা জাত / Crop or variety | picker | Y | Catalogue item of type `crop` or `crop_variety` (M04.01) | — | — | `crop_task_templates.crop_item_id` | N |
| `season_key` | মৌসুম / Season | select | N | `rabi`, `kharif1`, `kharif2` (M04.01) | Empty = any season | — | `crop_task_templates.season_key` | N |
| `name` | তালিকার নাম / List name | string | Y | 2–120 characters | "{crop} – {season}" | Platform, per crop and season, among non-archived families | `crop_task_templates.name` | N |
| `sowing_estimate_days` | শুরু থেকে বপন (দিন) / Start to sowing (days) | integer | Y | 0–120 | 0 | — | `crop_task_templates.sowing_estimate_days` | N |
| `transplant_estimate_days` | শুরু থেকে রোপণ (দিন) / Start to transplanting (days) | integer | N | 0–150; required when a line uses `transplanting` | — | — | `crop_task_templates.transplant_estimate_days` | N |
| `source_note` | কোথা থেকে নেওয়া ও কে যাচাই করেছেন / Source and reviewer | string | Y to approve | 10–250 characters | — | — | `crop_task_templates.source_note` | N |

Task list lines (admin; up to `crop_template.max_lines` lines):

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `line_no` | ক্রম / No. | integer | Y | 1–100 | Next number | Per list version | `crop_task_template_lines.line_no` | N |
| `title` | কী করতে হবে / What | string | Y | 2–120 characters | — | — | `crop_task_template_lines.title` | N |
| `activity_type` | কোন কাজ / Expected work | select | N | A plannable activity type (`entity_types.rules.plannable`) | — | — | `crop_task_template_lines.activity_type` | N |
| `anchor` | কোন দিন থেকে গুনবে / Count from | select | Y | `start` (চক্র শুরু), `sowing` (বপন), `transplanting` (রোপণ) | `sowing` | — | `crop_task_template_lines.anchor` | N |
| `offset_days` | কত দিন পর / Days after | integer | Y | 0–400 | — | — | `crop_task_template_lines.offset_days` | N |
| `repeat_every_days` | কত দিন পরপর / Repeat every (days) | integer | N | 1–60; set together with `repeat_count` | — | — | `crop_task_template_lines.repeat_every_days` | N |
| `repeat_count` | মোট কতবার / Times in all | integer | N | 2–100 | — | — | `crop_task_template_lines.repeat_count` | N |
| `remind_before_days` | কত দিন আগে জানাবে / Remind days before | integer | Y | 0–30 | 0 | — | `crop_task_template_lines.remind_before_days` | N |
| `note` | নোট / Note | string | N | ≤ 250 characters | — | — | `crop_task_template_lines.note` | N |

**3. Workflow and functional requirements**

Admin (PG-D08, tab "কাজের তালিকা"):

1. A content admin creates a list (status `draft`) or a new draft version of an approved list. Approved lines are never edited; a change is a new version.
2. A second admin with the approve key checks the `source_note` (the guide used and the agronomist who checked it) and approves. The new version becomes the current one; the earlier approved version of the same family becomes `archived`. Running cycles keep the tasks they already have.
3. Archiving a list hides it from new cycles; schedules already made from it are unchanged.

Applying a list:

1. On the cycle form (M06.01), after crop, variety, season and planned start are filled, the app picks a list by BR-M06.04-01 and shows MSG-M06.04-01 with the task checklist and MSG-M06.04-05. The user may untick tasks, pick another list or choose "কোনো তালিকা নয়".
2. Save creates, with the cycle and in the same local transaction, one `crop_task` schedule per ticked line (BR-M06.04-02). On the phone the schedules are separate ops that depend on the cycle's op (M25.05); on the web the server creates them in the cycle's transaction.
3. Dates before the day of applying are not created; a repeating task starts at its first date on or after that day (BR-M06.04-04). MSG-M06.04-02 (and MSG-M06.04-03 when dates were left out) confirms.
4. Later, "তালিকা থেকে কাজ যোগ" on an open cycle applies a list the same way; lines that already have an active or paused schedule in the cycle are not added again.
5. "তালিকা বদলান" asks MSG-M06.04-13, cancels the schedules made from the old list (M41.03: pending future dates removed, done ones stay), and applies the new list.
6. Adding one task by hand, editing, pausing, skipping and removing (cancelling) a task are M41.03's schedule form and actions; tasks made from a list behave the same.
7. "তালিকা হিসেবে রাখুন" copies the cycle's active and completed `crop_task` schedules into a new business list (status `approved`), keeping each task's anchor and days (BR-M06.04-09).

Keeping dates in step (BR-M06.04-03, -05):

1. Triggers: the cycle's `planned_start_on` or `started_on` changes (M06.01); a `sowing` or `transplanting` activity of the cycle is saved, its date edited, or it is cancelled (M41.02).
2. The server recomputes the anchor dates and moves every list-made schedule of the cycle whose dates changed, in the trigger's transaction, and shows MSG-M06.04-04 for a sowing or transplanting change, or MSG-M41.03-08 (hand-made and list-made tasks together) for a start-date change.
3. The phone moves its local copies for display and local alarms only; it sends no schedule change of its own. The server's rows replace the local ones at the next pull.

Calendar (PG-A24 app, PG-W07 web):

1. App agenda grouped by day: "আজ", then the coming days, then "করা হয়নি" (missed in the last 30 days). Each row shows the task, the cycle and plot, the status chip and a bell when a reminder is set. Tapping a crop task opens the activity form prefilled (M41.02); "বাদ দিন" skips it (M41.03). Empty: MSG-M06.04-07.
2. Web month grid: one cell per day with up to 4 chips coloured by status, then MSG-M06.04-17; clicking a chip opens a side panel with the task, its cycle, linked activity and actions. Previous and next month; filters as on the phone; export of the shown range (CSV, PDF) with the export key.
3. Beyond the stored horizon (60 days, M41.03) the views compute expected dates with the same rule, up to the cycle's `planned_end_on` or `calendar.projection_days`, and show them dashed with MSG-M06.04-06. They have no actions and no reminders.
4. Lease and personal reminders (M41.03) appear in the same views when their module is on and the user holds their view key.

Planned vs actual (BR-M06.04-06, -07):

1. For a cycle and an "as of" date (today; for a completed cycle its `ended_on`), every occurrence of its `crop_task` schedules due on or before that date is classed: on time, early, late, missed, skipped, or still due.
2. Done activities of the cycle with no linked occurrence and of a plannable type are "পরিকল্পনা ছাড়া" (unplanned).
3. The cycle detail (M06.01) shows MSG-M06.04-08 and a list per task: due date, done date, difference in days, class. The web adds an export.

FR-M06.04-01. The system shall keep platform task lists per crop or variety and season, with versions; only an `approved` version shall be offered to businesses, and an approved version's lines shall never change.

FR-M06.04-02. Approving a platform list shall need `admin.crop_task_template.approve`, a `source_note`, and an approver other than the admin who drafted that version (MSG-M06.04-18, MSG-M06.04-20).

FR-M06.04-03. The cycle form shall suggest the list chosen by BR-M06.04-01 and shall let the user untick tasks, pick another allowed list or choose none.

FR-M06.04-04. Applying a list shall create one `crop_task` schedule per chosen line, with `template_line_id`, title, expected activity type, reminder days and a rule computed by BR-M06.04-02, in the same transaction as the cycle when applied on the cycle form.

FR-M06.04-05. A cycle shall have at most one active or paused schedule per list line (partial UNIQUE); applying a list again shall add only the missing lines, and a duplicate arriving by sync shall be refused with MSG-M06.04-14.

FR-M06.04-06. Applying a list shall not create dates before the day of applying; a repeating line shall start at its first date on or after that day, with its count reduced (BR-M06.04-04).

FR-M06.04-07. The anchor dates of a cycle shall be: start = `started_on`, else `planned_start_on`; sowing = the earliest `occurred_on` of a done `sowing` activity of the cycle, else start + the list's `sowing_estimate_days`; transplanting = the earliest done `transplanting` activity, else start + `transplant_estimate_days`.

FR-M06.04-08. When an anchor date changes, the server shall move the list-made schedules of the cycle by BR-M06.04-05 in the transaction that changed it: pending occurrences move by the same number of days; done, skipped and missed occurrences stay; a repeating series is re-based so no date already covered is created again.

FR-M06.04-09. The app shall show the moved dates at once for display and local alarms, and shall not push schedule changes for a move; the server's result shall replace them after sync.

FR-M06.04-10. PG-A24 and PG-W07 shall list occurrences by date range with the filters of item 2, show each schedule type only to holders of its view key and only while its module is on, and page the results (100 per page).

FR-M06.04-11. The views shall show expected dates beyond the stored horizon, computed with the M41.03 rule, up to the cycle's `planned_end_on` or `calendar.projection_days`, marked as expected and without actions or reminders.

FR-M06.04-12. The system shall class each due occurrence of a cycle's `crop_task` schedules by BR-M06.04-06 and count done unlinked activities of plannable types as unplanned; the classes are computed when read, never stored.

FR-M06.04-13. The cycle detail (M06.01) shall show the planned-vs-actual summary (MSG-M06.04-08) and the per-task list; when the cycle has no planned task it shall show MSG-M06.04-21 and the activities only.

FR-M06.04-14. "তালিকা হিসেবে রাখুন" shall create a business list from the cycle's active and completed `crop_task` schedules, converting each to a line by BR-M06.04-09; business lists shall be visible only to that business.

FR-M06.04-15. Deleting a cycle shall not be blocked by list-made schedules none of whose occurrences is done, skipped or missed; the delete cancels them (correction to FR-M41.01-07).

FR-M06.04-16. The phone shall pull the approved platform lists for the crops of the business's catalogue and its own lists, so that applying works offline; the server and the app shall use the same expansion and move algorithm and pass the same test vectors as M41.03.

**4. Business rules**

BR-M06.04-01. Which list is suggested [PROPOSED]. Among non-archived lists for the cycle's crop, the first match in this order wins: (1) the business's own list for the variety and season; (2) its own list for the crop and season; (3) the platform list for the variety and season; (4) the platform list for the crop and season; (5) the platform list for the crop with no season. Within one level the most recently approved or saved wins. A business list made from a cycle of variety ডায়মন্ড is tied to that variety.

BR-M06.04-02. From line to schedule. Anchor date A (FR-M06.04-07), first date F = A + `offset_days`. A single task: `rule` = `{ "freq": "once", "anchor": …, "anchor_offset_days": offset_days, "anchor_estimate_days": … }`, `starts_on` = F. A repeating task: `rule` = `{ "freq": "daily", "interval": repeat_every_days, "count": repeat_count, "anchor": …, "anchor_offset_days": offset_days, "anchor_estimate_days": … }`, `starts_on` = F. `remind_before_days` and `activity_type` are copied. List-made tasks do not use M41.03's `after_start`, because their anchor may be sowing or transplanting rather than the cycle start; this feature keeps them in step instead (BR-M06.04-05). M41.03 generates and reminds as for any schedule.

Sample list "আলু – রবি" (platform, crop আলু, season `rabi`, `sowing_estimate_days` 0) [UNVERIFIED, OI-81]. The days are placeholders chosen to match the M41.03 examples, not agronomy advice:

| Line | Task | Expected work | Count from | Day | Repeat | Remind |
|---|---|---|---|---|---|---|
| 1 | "সেচ দিন" | `irrigation` | sowing | 10 | every 10 days, 10 times | 0 |
| 2 | "বালাইনাশক দেখুন" | `pesticide` | sowing | 15 | every 7 days, 8 times | 0 |
| 3 | "ইউরিয়া দিন ও মাটি তুলুন" | `fertilizer` | sowing | 25 | — | 1 day |
| 4 | "আগাছা পরিষ্কার করুন" | `weeding` | sowing | 35 | — | 0 |
| 5 | "তোলার আগে গাছ কেটে দিন" | `other` | sowing | 85 | — | 2 days |

Applied to CC-26-K7Q2-0007 on 20/11/2026, sown on 20/11/2026 (A = 20/11/2026): first dates 30/11/2026, 05/12/2026, 15/12/2026, 25/12/2026 and 13/02/2027. The horizon on 20/11/2026 ends on 19/01/2027, so line 5 has no occurrence row yet; the calendar shows 13/02/2027 as expected (FR-M06.04-11). Irrigation then falls on 30/11, 10/12, 20/12, 30/12/2026, 09/01, 19/01, 29/01, 08/02, 18/02 and 28/02/2027, the same dates as BR-M41.03-01.

BR-M06.04-03. A rice list counted from transplanting (sample, [UNVERIFIED, OI-81]): a list for ব্রি ধান ৪৯ in `kharif2` with `transplant_estimate_days` 25 and a line "প্রথম কিস্তি ইউরিয়া দিন", `transplanting`, day 15. A cycle with planned start (seedbed) 10/07/2026 first gets 10/07 + 25 + 15 = 19/08/2026. When the transplanting activity is recorded on 07/08/2026, the date becomes 22/08/2026.

BR-M06.04-04. Applying late (sample): the same potato list is added on 09/12/2026 to a cycle sown on 20/11/2026. Irrigation's 30/11/2026 and the pest check's 05/12/2026 are before the day of applying and are left out (MSG-M06.04-03, n = 2). Irrigation starts 10/12/2026 with count 9 and `anchor_offset_days` 20; the pest check starts 12/12/2026 with count 7 and `anchor_offset_days` 22; urea 15/12/2026, weeding 25/12/2026 and the last task 13/02/2027 are created as usual.

BR-M06.04-05. Moving dates. For each list-made schedule of the cycle in status `active` or `paused`: new F = new A + `anchor_offset_days`; d = new F − `starts_on`. If d = 0 nothing changes. Otherwise: (1) every pending occurrence moves by d days, updated in place; (2) a moved date on or before the schedule's latest done, skipped or missed date is removed, because that work is already covered; (3) a single task gets `starts_on` = new F; a repeating task is re-based at its first remaining pending date: `starts_on` = that date, `count` = the slots left, `anchor_offset_days` = old offset + skipped slots × interval; (4) M41.03 then generates to the horizon as usual. Worked example (sample variant): on 01/12/2026 রহিম corrects the potato sowing date from 20/11/2026 to 23/11/2026 (d = +3). Irrigation of 30/11/2026 is already done.

| Task | Before | After | Note |
|---|---|---|---|
| "সেচ দিন" | done 30/11; pending 10/12, 20/12, 30/12/2026, 09/01, 19/01, 29/01/2027 | done 30/11 stays; pending 13/12, 23/12/2026, 02/01, 12/01, 22/01, 01/02/2027 | Re-based: `starts_on` 13/12/2026, count 9, `anchor_offset_days` 20; later dates 11/02, 21/02, 03/03/2027 |
| "বালাইনাশক দেখুন" | 05/12/2026 … (8 times) | 08/12/2026, 15/12/2026 … (8 times) | Nothing done yet, all move |
| "ইউরিয়া দিন ও মাটি তুলুন" | 15/12/2026 | 18/12/2026 | |
| "আগাছা পরিষ্কার করুন" | 25/12/2026 | 28/12/2026 | |
| "তোলার আগে গাছ কেটে দিন" | expected 13/02/2027 | expected 16/02/2027 | Not generated yet; only `starts_on` changes |

The user sees MSG-M06.04-04: "বপন-এর তারিখ ২৩/১১/২০২৬ ধরে ৫টি কাজের দিন সরানো হলো". Hand-made tasks are untouched by this rule; an `after_start` hand-made task moves by M41.03 when the start date changes.

BR-M06.04-06. Classes [PROPOSED, OI-82]. T = `calendar.on_time_days`. For an occurrence due on D:

| Class | Rule | Counted in the score |
|---|---|---|
| সময়মতো (on time) | Done by an activity dated within D − T to D + T | Yes, as on time |
| আগে (early) | Done by an activity dated before D − T | Yes, as off time |
| দেরিতে (late) | Done by an activity dated after D + T (also after it was missed) | Yes, as off time |
| হয়নি (missed) | Status `missed` | Yes, as not done |
| বাদ (skipped) | Status `skipped` | No |
| বাকি (due) | Pending, D ≤ as-of date, not yet missed | No |
| পরিকল্পনা ছাড়া (unplanned) | A done activity of the cycle with no occurrence and a plannable type | No (shown as a count) |

A task done with "হয়ে গেছে" is not possible for `crop_task` (M41.03), so every done crop task has an activity date. Occurrences of a cancelled task count only if they were done. `labour_attendance` and `machine_use` are not plannable, so they never count as unplanned.

BR-M06.04-07. Summary example (sample): CC-26-K7Q2-0007 as of 31/12/2026 with T = 2. Ten occurrences are due by then:

| Task | Due | Done | Class |
|---|---|---|---|
| সেচ দিন | 30/11/2026 | 30/11/2026 | on time |
| সেচ দিন | 10/12/2026 | 15/12/2026 (after it was missed on 14/12, BR-M41.03-04) | late, 5 days |
| সেচ দিন | 20/12/2026 | 21/12/2026 | on time |
| সেচ দিন | 30/12/2026 | — | due |
| বালাইনাশক দেখুন | 05/12/2026 | 05/12/2026 | on time |
| বালাইনাশক দেখুন | 12/12/2026 | skipped ("বৃষ্টি, মাঠে যাওয়া হয়নি") | skipped |
| বালাইনাশক দেখুন | 19/12/2026 | 19/12/2026 | on time |
| বালাইনাশক দেখুন | 26/12/2026 | — (missed at the run of 30/12/2026) | missed |
| ইউরিয়া দিন ও মাটি তুলুন | 15/12/2026 | 15/12/2026 (AC-M41.02-01) | on time |
| আগাছা পরিষ্কার করুন | 25/12/2026 | 23/12/2026 | on time (2 days early, within T) |

One more activity, "জমির আইল মেরামত" (`other`) on 08/12/2026, has no planned task: unplanned. Counted = 6 on time + 1 off time + 1 missed = 8. The summary reads "৬/৮টি কাজ সময়মতো · ১টি আগে বা পরে · ১টি হয়নি · ১টি পরিকল্পনার বাইরে" (75%). The attendance of 15/12/2026 (WB-26-K7Q2-0012) is not plannable and is not counted.

BR-M06.04-08. Removing and switching. Removing a task cancels its schedule (M41.03); its done dates stay in the history and in the score. Switching from list X to list Y cancels every active or paused schedule of the cycle made from X, then applies Y with the day of switching as the day of applying (BR-M06.04-04). Re-adding a removed list task ("তালিকা থেকে কাজ যোগ") creates a new schedule for that line, because the cancelled one no longer counts for the partial UNIQUE.

BR-M06.04-09. Saving a business list from a cycle. Each active or completed `crop_task` schedule becomes a line: a list-made task keeps its `anchor` and `anchor_offset_days`; a hand-made `after_start` task becomes `anchor` `start` with its `offset_days`; any other hand-made task becomes `anchor` `start` with `offset_days` = its `starts_on` − the cycle's start date (refused for that task if negative, and named in MSG-M06.04-19). A repeating task keeps its interval and count; a weekly rule becomes every 7 days. The list's `sowing_estimate_days` and `transplant_estimate_days` are the cycle's actual gaps (anchor activity date − start), or 0 and empty when not recorded.

BR-M06.04-10. A list never posts, never moves stock and never sends a reminder by itself; only the schedules made from it do, through M41.03.

Settings used here (all [PROPOSED]):

| `platform_settings` key | Value | Note |
|---|---|---|
| `calendar.on_time_days` | 2 | T in BR-M06.04-06; range 0–3, so it never exceeds `schedule.missed_after_days` |
| `calendar.projection_days` | 365 | Expected dates are shown at most this far ahead |
| `crop_template.max_lines` | 100 | Lines per list |

**5. Ledger and stock effect:** None. Lists, schedules and the planned-vs-actual view never post and never move stock (BR-M06.04-10). Costs of the work come from the activities' linked vouchers (M07.02, M07.04) and from M06.03 and M13.03 in MS3.

**6. Status flow**

Task list (`crop_task_templates.status`):

| From | To | Who | Condition | Side effects |
|---|---|---|---|---|
| (new) | `draft` | `admin.crop_task_template.update` | Valid header and lines | — |
| `draft` | `approved` | `admin.crop_task_template.approve` | `source_note` set; approver is not the drafter (FR-M06.04-02) | The family's earlier approved version becomes `archived`; offered to businesses |
| `draft` | (deleted) | `admin.crop_task_template.update` | Never approved | Removed with its lines |
| `approved` | `archived` | `admin.crop_task_template.update` (platform); `agri.crop_cycle.schedule.update` (business list) | — | No longer offered; schedules made from it unchanged |
| (new, business) | `approved` | `agri.crop_cycle.schedule.create` | Saved from a cycle (FR-M06.04-14) | Offered to this business only |

Schedules and occurrences keep the M41.03 status flows. The planned-vs-actual classes of BR-M06.04-06 are computed, not stored.

**7. Permissions** (keys of `agri.crop_cycle` from Part 3a M41.03, plus one new key; platform keys for the admin lists)

| Key | Label (BN / EN) | Owner | Manager | Data entry | Viewer |
|---|---|---|---|---|---|
| `agri.crop_cycle.schedule.view` | (M41.03) Here also: calendar, task lists, planned vs actual | ✓ | ✓ | ✓ | ✓ |
| `agri.crop_cycle.schedule.create` | (M41.03) Here also: apply a list, add list tasks, save a business list | ✓ | ✓ | ✓ | — |
| `agri.crop_cycle.schedule.update` | (M41.03) Here also: switch list, remove list tasks, archive a business list | ✓ | ✓ | — | — |
| `agri.crop_cycle.schedule.update_own` | (M41.03) Unchanged | ✓ | ✓ | ✓ | — |
| `agri.crop_cycle.schedule.export` (new) | ক্যালেন্ডার ও পরিকল্পনা বনাম কাজ export / Export calendar and planned vs actual | ✓ | ✓ | — | ✓ |

Moving dates (BR-M06.04-05) needs no key of its own: it runs as part of the cycle change or the activity that caused it, under that action's key.

Platform keys (Part 1 §2.4; new row "Crop task lists (M06.04)"):

| Key | Label (BN / EN) | Super | Operations | Support | Content | Rollout | Finance | Verification |
|---|---|---|---|---|---|---|---|---|
| `admin.crop_task_template.view` | কাজের তালিকা দেখা / View crop task lists | ✓ | ✓ | ✓ | ✓ | — | — | — |
| `admin.crop_task_template.update` | কাজের তালিকা লেখা ও বন্ধ / Draft and archive crop task lists | ✓ | — | — | ✓ | — | — | — |
| `admin.crop_task_template.approve` | কাজের তালিকা অনুমোদন / Approve crop task lists | ✓ | — | — | ✓ | — | — | — |

**8. Messages**

| ID | Key | Bangla | English |
|---|---|---|---|
| MSG-M06.04-01 | `agri.crop_cycle.calendar.template_suggest` | এই ফসলের কাজের তালিকা আছে: {name}, {n}টি কাজ। যোগ করবেন? | There is a task list for this crop: {name}, {n} tasks. Add it? |
| MSG-M06.04-02 | `agri.crop_cycle.calendar.template_applied` | {n}টি কাজ ক্যালেন্ডারে যোগ হলো; প্রথম কাজ {date} | {n} tasks were added to the calendar; the first is on {date} |
| MSG-M06.04-03 | `agri.crop_cycle.calendar.past_dates_left` | আজকের আগের {n}টি তারিখ যোগ করা হয়নি | {n} dates before today were not added |
| MSG-M06.04-04 | `agri.crop_cycle.calendar.reanchored` | {anchor}-এর তারিখ {date} ধরে {n}টি কাজের দিন সরানো হলো | {n} tasks moved to follow the {anchor} date {date} |
| MSG-M06.04-05 | `agri.crop_cycle.calendar.general_advice` | এই তালিকা সাধারণ পরামর্শ। আপনার জমি, জাত ও আবহাওয়া দেখে দিন বদলে নিন। | This list is general advice. Change the dates to suit your land, variety and weather. |
| MSG-M06.04-06 | `agri.crop_cycle.calendar.projected` | সম্ভাব্য দিন; কাছে এলে নিশ্চিত হবে | Expected date; it is confirmed as it comes closer |
| MSG-M06.04-07 | `agri.crop_cycle.calendar.empty` | সামনে কোনো কাজ নেই | No tasks ahead |
| MSG-M06.04-08 | `agri.crop_cycle.calendar.summary` | {on_time}/{counted}টি কাজ সময়মতো · {off_time}টি আগে বা পরে · {missed}টি হয়নি · {unplanned}টি পরিকল্পনার বাইরে | {on_time} of {counted} tasks on time · {off_time} early or late · {missed} not done · {unplanned} outside the plan |
| MSG-M06.04-09 | `agri.crop_cycle.calendar.on_time` | সময়মতো হয়েছে | Done on time |
| MSG-M06.04-10 | `agri.crop_cycle.calendar.late` | {n} দিন দেরিতে হয়েছে | Done {n} days late |
| MSG-M06.04-11 | `agri.crop_cycle.calendar.early` | {n} দিন আগে হয়েছে | Done {n} days early |
| MSG-M06.04-12 | `agri.crop_cycle.calendar.unplanned` | পরিকল্পনা ছাড়া করা কাজ | Work done without a plan |
| MSG-M06.04-13 | `agri.crop_cycle.calendar.switch_confirm` | তালিকা বদলালে আগের তালিকার {n}টি কাজ বন্ধ হবে; যেগুলো করা হয়ে গেছে সেগুলো থাকবে। বদলাবেন? | Switching lists stops {n} tasks of the old list; work already done stays. Switch? |
| MSG-M06.04-14 | `agri.crop_cycle.calendar.already_applied` | এই চক্রে এই তালিকার কাজগুলো আগেই যোগ করা আছে | This list's tasks are already in this cycle |
| MSG-M06.04-15 | `agri.crop_cycle.calendar.list_saved` | কাজের তালিকা "{name}" রাখা হলো; পরের চক্রে বেছে নিতে পারবেন | Task list "{name}" is saved; you can choose it for a later cycle |
| MSG-M06.04-16 | `agri.crop_cycle.calendar.list_name_taken` | এই নামে আপনার একটি কাজের তালিকা আছে; অন্য নাম দিন | You already have a task list with this name; choose another name |
| MSG-M06.04-17 | `agri.crop_cycle.calendar.more_on_day` | আরও {n}টি কাজ | {n} more tasks |
| MSG-M06.04-18 | `agri.crop_cycle.calendar.approve_own_refused` | নিজের লেখা তালিকা নিজে অনুমোদন করা যায় না; অন্য একজন admin অনুমোদন করবেন | You cannot approve a list you drafted; another admin must approve it |
| MSG-M06.04-19 | `agri.crop_cycle.calendar.line_invalid` | {line} নম্বর কাজে সমস্যা: {reason} | Task {line} has a problem: {reason} |
| MSG-M06.04-20 | `agri.crop_cycle.calendar.source_required` | অনুমোদনের আগে লিখুন কোন নির্দেশিকা থেকে নেওয়া আর কে যাচাই করেছেন | Before approval, write which guide it is from and who checked it |
| MSG-M06.04-21 | `agri.crop_cycle.calendar.no_plan` | এই চক্রে কোনো পরিকল্পিত কাজ নেই | This cycle has no planned tasks |

Missed tasks use MSG-M41.03-05; a task added to a completed or abandoned cycle gets MSG-M41.01-05; a start-date change reports MSG-M41.03-08 with the total of hand-made and list-made tasks moved. Export of the web views is online only and uses `core.common.internet_required` when offline.

**9. Edge cases**

| Category | Case | Expected behaviour |
|---|---|---|
| Empty data | A crop with no approved list (for example a business variety under a crop without lists) | No suggestion; the cycle is saved without tasks; the calendar works with hand-made tasks; PG-A24 shows MSG-M06.04-07 and the cycle detail MSG-M06.04-21 |
| Empty data | An admin approves a list whose line counts from transplanting while `transplant_estimate_days` is empty | Refused with MSG-M06.04-19 naming the line |
| Duplicates | The same list is added twice to one cycle by two phones offline | The first schedules to arrive win; the second phone's schedule ops are refused with MSG-M06.04-14 (partial UNIQUE). That phone drops its copies without asking the user, takes the server's schedules at the next pull, and re-points any held activity that named one of its dropped occurrences to the server's schedule of the same line and date; if no such date exists, the activity is sent without the link and shows as unplanned until the user links it |
| Duplicates | Two business lists with the same name | MSG-M06.04-16 |
| Deleting a referenced record | An admin archives "আলু – রবি" version 2 while 40 cycles use its tasks | Allowed; those cycles keep their schedules and `template_line_id`; new cycles get the current approved version or no list |
| Deleting a referenced record | A cycle created by mistake with list-made tasks only and no entries is deleted | Allowed (FR-M06.04-15); its schedules are cancelled and their pending occurrences removed; MSG-M41.01-04 still applies if any task has a done, skipped or missed date |
| Cancellation | The sowing activity of 23/11/2026 that moved the tasks is cancelled | The sowing anchor falls back to the next earliest sowing activity, else the estimate (start + 0 = 20/11/2026); pending dates move back by BR-M06.04-05 and MSG-M06.04-04 is shown |
| Concurrency | The owner changes the planned start on the web while a data-entry user records the sowing offline | Each commit moves the dates; because a recorded sowing date always wins over the estimate, the final dates are the same in either order |
| 7 days offline | A phone offline for 7 days creates a cycle with a list, records sowing 2 days after the planned start, and does 5 tasks | The phone shows moved dates and fires local alarms (FR-M06.04-09); on sync the server creates the schedules, moves them on the sowing activity and links the 5 activities by (`schedule_id`, `due_on`) (BR-M41.02-03); the summary may change once the server's missed statuses arrive |
| Module disabled | `agri.crop_cycle` is switched off while `agri.farm` stays on | PG-A24 and PG-W07 show only `lease_due` and personal reminders; crop tasks, lists and the summary are hidden and no crop reminders are sent (FR-M41.03-11) |
| Permission removed | A data-entry user tries to switch the list of a cycle | `FORBIDDEN` (needs `agri.crop_cycle.schedule.update`); applying at cycle creation still works with the create key |
| Permission removed | A content admin loses `admin.crop_task_template.approve` with an approval screen open | The approve call returns `FORBIDDEN` and the list stays `draft` |
| Closed period | — | N/A: lists and schedules do not post. A completed cycle's calendar is read only; adding a task gets MSG-M41.01-05 |
| Mixed digits | An admin types day "২৫" and repeat "১০"; a filter date "১৫/১২/২০২৬" | Stored as 25 and 10; the filter reads 15/12/2026 (BR-TXT-03) |
| Very large values | A list with 101 lines | Refused with MSG-M06.04-19 (`crop_template.max_lines`) |
| Very large values | A day cell on the web grid with 12 tasks | 4 chips and MSG-M06.04-17 for the other 8; the side panel lists all |
| Very large values | A daily task with no end on a cycle with no planned end | Stored rows stop at the 60-day horizon (M41.03); expected dates stop at `calendar.projection_days` |

**10. API**

```
GET  /businesses/{b}/crop-task-templates?crop_item_id=…potato&season=rabi                      agri.crop_cycle.schedule.view
← 200 [ { "id": "0193f0…tp2", "family_id": "0193e1…tp1", "version": 2, "owner": "platform", "name": "আলু – রবি",
          "season_key": "rabi", "sowing_estimate_days": 0, "transplant_estimate_days": null,
          "lines": [ { "id": "…tl3", "line_no": 3, "title": "ইউরিয়া দিন ও মাটি তুলুন", "activity_type": "fertilizer",
                       "anchor": "sowing", "offset_days": 25, "repeat_every_days": null, "repeat_count": null,
                       "remind_before_days": 1 } ] } ]
POST /businesses/{b}/operations                       (M41.01; the web cycle form adds the list)   agri.crop_cycle.cycle.create + schedule.create
→ { …cycle fields…, "task_template": { "template_id": "0193f0…tp2", "line_ids": ["…tl1", "…tl2", "…tl3", "…tl4", "…tl5"] } }
← 201 { "id": "0193fd…c07", "code": "CC-26-K7Q2-0007", …, "schedules_created": 5, "dates_left_out": 0 }
POST /businesses/{b}/operations/{id}/calendar/apply-template                                   agri.crop_cycle.schedule.create
→ { "template_id": "0193f0…tp2", "line_ids": ["…tl1", "…tl2"] }
← 201 { "schedules": [ { "id": "0193ff…s16", "template_line_id": "…tl1", "starts_on": "2026-12-10",
          "rule": { "freq": "daily", "interval": 10, "count": 9, "anchor": "sowing", "anchor_offset_days": 20, "anchor_estimate_days": 0 } } ],
        "lines_already_present": [], "dates_left_out": 2 }
POST /businesses/{b}/operations/{id}/calendar/switch-template                                  agri.crop_cycle.schedule.update
→ { "template_id": "…", "line_ids": [ … ] }
GET  /businesses/{b}/calendar?from=2026-12-01&to=2026-12-31&operation_id=…c07&status=pending,missed,projected   view keys per type
← 200 { "items": [ { "occurrence_id": "…oc31", "schedule_id": "…s15", "schedule_type": "crop_task", "title": "ইউরিয়া দিন ও মাটি তুলুন",
          "operation": { "id": "…c07", "code": "CC-26-K7Q2-0007" }, "asset": { "code": "PL-002" }, "due_on": "2026-12-15",
          "status": "pending", "remind_before_days": 1 },
        { "occurrence_id": null, "schedule_id": "…s19", "title": "তোলার আগে গাছ কেটে দিন", "due_on": "2027-02-13", "status": "projected" } ],
        "next_cursor": null }
GET  /businesses/{b}/operations/{id}/plan-vs-actual?as_of=2026-12-31                           agri.crop_cycle.schedule.view
← 200 { "as_of": "2026-12-31", "on_time_days": 2, "counted": 8, "on_time": 6, "early": 0, "late": 1, "missed": 1,
        "skipped": 1, "due": 1, "unplanned": 1, "rows": [ { "schedule_id": "…s16", "due_on": "2026-12-10",
        "done_on": "2026-12-15", "diff_days": 5, "class": "late" } ] }
GET  /businesses/{b}/calendar/export?from=…&to=…&format=csv|pdf                                  agri.crop_cycle.schedule.export
POST /businesses/{b}/crop-task-templates          → { "from_operation_id": "…c07", "name": "আলু – রবি (২০২৬)" }   schedule.create
PATCH /businesses/{b}/crop-task-templates/{id}    → { "name": "…" } or { "status": "archived", "version": 3 }          schedule.update
Admin:
GET   /admin/crop-task-templates?crop_item_id=…&status=draft                                     admin.crop_task_template.view
POST  /admin/crop-task-templates                  (new list or new draft version of a family)    admin.crop_task_template.update
PATCH /admin/crop-task-templates/{id}             (draft only)                                    admin.crop_task_template.update
POST  /admin/crop-task-templates/{id}/approve     → { "version": 1 }                              admin.crop_task_template.approve
Errors: VALIDATION_FAILED (MSG-M06.04-14, -16, -18, -19, -20), FORBIDDEN, VERSION_CONFLICT, INVALID_TRANSITION, MODULE_DISABLED
```

Internal contract (used by M06.01 and by the activity hooks of M41.02):

```php
interface CropCalendarService
{
    /** @return ScheduleDraft[] one per line, dates before $applyOn left out (BR-M06.04-02, -04) */
    public function expand(string $templateId, array $lineIds, string $operationId, CarbonImmutable $applyOn): array;
    public function reanchor(string $operationId): int;                                  // BR-M06.04-05; returns tasks moved
    public function planVsActual(string $operationId, CarbonImmutable $asOf): PlanVsActual; // BR-M06.04-06
    /** @return CarbonImmutable[] expected dates beyond the stored horizon, not stored */
    public function project(string $scheduleId, CarbonImmutable $until): array;
}
```

Sync: entity `crop_task_template` with its lines (push actions `create`, `update` for business lists only; pulled: approved platform lists for the crops of the business, and its own lists). `schedule` carries `template_line_id`. A move is a server effect of the cycle or activity op; it is never pushed as a schedule update.

**11. Audit events:** `agri.crop_cycle.calendar.template_applied` (cycle, list, version, lines, dates left out), `agri.crop_cycle.calendar.template_switched` (from, to, schedules cancelled), `agri.crop_cycle.calendar.reanchored` (anchor, old and new date, schedules moved), `agri.crop_cycle.task_template.saved`, `agri.crop_cycle.task_template.archived`; platform: `admin.crop_task_template.drafted`, `admin.crop_task_template.approved` (approver, `source_note`), `admin.crop_task_template.archived`.

**12. AI:** No. Task lists are fixed, checked lists, not AI advice; crop advice by AI is M27 (R4). AI entry (M36.02, Part 5) has only a hook here: the R1 beta drafts only the types of BR-M36.02-01, so words describing an activity are answered `failed` with `unsupported_type` and a button to the manual form (FR-M36.02-25). Activity drafts, and their link to an occurrence when the user confirms one on the activity form, are candidates for a later release (OI-151).

**13. Acceptance criteria**

AC-M06.04-01. Given the approved list "আলু – রবি" of BR-M06.04-02 and a new potato cycle CC-26-K7Q2-0007 with planned start 20/11/2026 saved on 20/11/2026 with all 5 tasks ticked, when it syncs, then 5 `crop_task` schedules with `template_line_id` exist, the urea task has one occurrence on 15/12/2026 with a reminder 1 day before, and the calendar shows 13/02/2027 for the last task as an expected date without an occurrence row.

AC-M06.04-02. Given irrigation of 30/11/2026 is done, when the sowing date is corrected from 20/11/2026 to 23/11/2026 on 01/12/2026, then the urea task moves to 18/12/2026, the irrigation series is re-based to start 13/12/2026 with count 9, the 30/11/2026 occurrence stays `done`, no occurrence is created for 03/12/2026, and MSG-M06.04-04 reports 5 tasks.

AC-M06.04-03 (negative). Given a content admin drafted version 2 of "আলু – রবি", when the same admin approves it, then MSG-M06.04-18 is returned and the version stays `draft`.

AC-M06.04-04 (negative). Given the list's 5 tasks are already in CC-26-K7Q2-0007, when a second phone's offline schedule op for line 3 arrives, then it is refused with MSG-M06.04-14 and the cycle still has one urea task.

AC-M06.04-05 (offline). Given a phone without internet, when রহিম creates the cycle with the list and records sowing on 22/11/2026, then the phone shows the urea task on 17/12/2026 and sets a local alarm; after sync the server's urea occurrence is on 17/12/2026 too.

AC-M06.04-06. Given the history of BR-M06.04-07, when the cycle detail is opened on 31/12/2026, then the summary shows 6 of 8 on time, 1 early or late, 1 not done and 1 outside the plan, and the 10/12/2026 irrigation row shows "৫ দিন দেরিতে হয়েছে".

AC-M06.04-07. Given the list is added on 09/12/2026 to a cycle sown on 20/11/2026, when it is applied, then no occurrence before 09/12/2026 is created, irrigation starts on 10/12/2026 with count 9, and MSG-M06.04-03 reports 2 dates.

AC-M06.04-08 (negative). Given a viewer, when the viewer opens PG-W07 and exports December 2026, then the export succeeds; given a data-entry user, the export button is hidden and the export call returns `FORBIDDEN`.

---
## 3.21 M07 · Labor & Machinery (`agri.labor`) — MS2 part

| Item | Value |
|---|---|
| Release and milestone | R1 · MS2 (M07.01, M07.02, M07.04). M07.03 (wage advances and the dues list) is MS3 (Part 4). |
| Actors | Owner, Manager, Data entry, Viewer; System (posting, the pay-day reminder). Workers, group leaders, machine owners and hirers are parties, not app users, in R1 (a party linked to a user is M10.03, MS3) |
| Depends on | M41.01 and M41.02 (cycles and activities), M33.01 (machines), M13.11 (posting), M13.01 (chart), M13.07 (cycle cost), M25.03 and M25.05 (duplicates, sync), M31.07 (type fields), M22.02 (Notifier); the MS2 party subset defined in M07.01 (OI-08) |
| Tables | `parties` and `party_roles` (additions), `party_balances` (new), `activities` (types `labour_attendance`, `machine_use`), `vouchers` and `voucher_lines` (types `wage_bill`, `wage_payment`, and `expense` or `income` linked to `machine_use`), `assets` (type `machine`) |
| Switch off | Owner, at any time (M31.03); no R1 module depends on `agri.labor`. When off, the worker, attendance, wage and machinery screens and the activity types `labour_attendance` and `machine_use` are hidden; posted wages and hire stay in the books and in reports (FR-M31.04-07); parties stay (`core.party`) |

Module rules that apply to every feature here: every taka in this module is posted by the posting service (M13.11) from a voucher, never on the phone; a wage or hire charge for a crop cycle carries the cycle's `operation_id`, so it is part of that crop's cost (BR-M13.07-06), and work for the farm as a whole carries none; who owes whom is read from the ledger by party (`party_balances`), never typed in; quantities, rates and amounts that post are columns, not JSONB (Plan rule 19).

### M07.01 · Worker list (party with role worker)

**M07.01 · Worker list (party with role worker) · MS2 · Agri · M07 (`agri.labor`) · depends on M03.06, M13.11, M25.03, M25.05, M31.07 · tables `parties` (addition), `party_roles` (additions), `party_balances` (new) · entity types `party/*` (seed type fields `trade_name`, `market_name`)**

**1. Description and user story**

A worker is a person the farm pays for work: a day labourer (দিনমজুর, কামলা), a regular hand, or the leader of a group who brings others (সর্দার). Each worker is a row in `parties` with the role `worker`. The full party module (M10, parties and dues) is MS3, but MS2 already needs parties: workers here, landlords for leased and borga plots (M05.03), machine owners and hirers (M07.04). This feature therefore also defines the MS2 party subset (OI-08): one small party form, the duplicate rules, the keys and the sync entity. M10 later adds delete, merge, statements for every account and opening dues on the same tables, without changing what is defined here.

The worker list shows who works for the farm, each worker's usual daily wage, the days worked this month and what the farm owes them. The balance comes from the ledger by party (`party_balances`, a read model kept by the posting service), so it is never typed in and always agrees with the books.

As a farmer, I want my regular workers listed with their usual daily wage so that the attendance sheet fills itself and I only tick who came. Example (sample): জলিল ৳600.00 a day, who often brings one or two more people; কালাম ৳600.00; আমেনা ৳500.00.

As an owner, I want to see at a glance how much I owe each worker so that I pay the right amount on pay day. Example: after the wages and the payment of BR-M07.01-05, the list shows "জলিল · বাকি ৳৬০০.০০".

As a manager, I want to add a new worker in the field without internet so that today's attendance can be written at once.

**2. Input fields** (one party form for the whole of MS2: PG-A25 and the quick add used by other screens)

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `name` | নাম / Name | string | Y | 2–100 characters after BR-TXT-01 | — | None; similar names only warn (BR-M07.01-03) | `parties.name` | Y |
| `mobile` | মোবাইল / Mobile | phone | N | BR-TXT-04 | — | Business, among active parties (BR-M07.01-02) | `parties.mobile_enc`, `mobile_hash`, `mobile_last4` (BR-TXT-05) | Y |
| `roles` | কী হিসেবে / Role | multi-select | Y | At least one; MS2 offers `worker`, `landlord`, `supplier`, `customer` (FR-M07.01-02) | `worker` on PG-A25; the role the calling screen needs in quick add | One row per role | `party_roles.role_key` | Y |
| `default_rate` | দৈনিক মজুরি / Daily wage | money | N | Only with role `worker`; 0.00 to `labor.max_daily_rate` | — | — | `party_roles.default_rate` (addition) | Y |
| `location_id` | গ্রাম / Village | location picker | N | Union level or below (M03.06) | The business location | — | `parties.location_id` | Y |
| `address_line` | ঠিকানা / Address | string | N | ≤ 250 characters | — | — | `parties.address_line` | Y |
| `notes` | নোট / Note | string | N | ≤ 500 characters | — | — | `parties.notes` | Y |
| `meta` | (type fields `trade_name`, `market_name`) | object | N | `FieldValidator` (M31.06); shown for `supplier` and `customer` | — | — | `parties.meta` | Y |
| `version` | — | integer | Y for update | FR-ID-05 | — | — | `parties.version` | Y |

Changes to a party's roles (adding one, the daily wage, archiving the worker role) are part of the party record: they raise `parties.version` and travel with the sync entity `party`.

**3. Workflow and functional requirements**

Worker list (PG-A25):

1. Active workers (role `worker` not archived), sorted by name, each with the daily wage, the worker-days of this month and the balance: "বাকি ৳…" (the farm owes the worker) or "অগ্রিম ৳…" (the worker owes the farm). The top shows two totals that are never netted against each other: what the farm owes, the sum of the "বাকি" figures, which is the sum NTF-20 uses (FR-M07.02-14, FR-M07.03-14); and, apart from it, what workers owe the farm, the sum of the "অগ্রিম" figures [PROPOSED]. Example (BR-M07.03-07, 24/12/2026): the farm owes ৳450.00 (কালাম ৳200.00 + আমেনা ৳250.00) and জলিল owes the farm ৳400.00; the top does not show a net ৳50.00. Filters: সবাই · বাকি আছে · ছেড়ে দিয়েছে. Search by name or the last 4 digits of the number.
2. A tap opens the worker's detail: call button, daily wage, this month's attendance by day, wage bills and payments newest first with the running balance (M07.02), and the buttons "হাজিরা লিখুন" and "মজুরি দিন".
3. "শ্রমিক যোগ করুন" opens the party form with role `worker`.

Create (PG-A25, or quick add from any party picker in MS2: the attendance sheet, the plot's landlord in M05.03, a machine's owner or hirer in M07.04):

1. While the name is typed, up to 3 parties of the business with a similar name are shown ("এদের কেউ কি?"). Picking one adds the needed role to that party instead of creating a new one (BR-M07.01-03).
2. If the number already belongs to an active party, online save is refused with MSG-M07.01-02 and two choices: "ওই নামেই যোগ করুন" (adds the role to the existing party) or "নম্বর ছাড়া যোগ করুন" (several family members often share one phone). Offline, the phone checks its own copy of the parties the same way.
3. Save works offline. The server writes the party and its roles in one transaction.

Edit: any field; `version` is checked. Changing the daily wage affects only new attendance (BR-M07.01-07).

"ছেড়ে দিয়েছে" (archive the worker role): the worker leaves the list and the pickers; the history stays. Refused while the worker's wage balance (2020) or advance balance (1110, from MS3) is not ৳0.00 (BR-M07.01-06). "আবার কাজে নিন" restores the role.

Archive the whole party (from the party detail): allowed only when the party has no balance in any account and is not in use (FR-M07.01-08). Delete and merge are not in MS2 (M10, MS3; OI-84).

FR-M07.01-01. The system shall keep each worker as a `parties` row with a `party_roles` row `worker`; a person with several roles (for example worker and landlord) is one party.

FR-M07.01-02. In MS2 the party form shall offer the roles `worker`, `landlord` [PROPOSED, OI-22], `supplier` and `customer`; `lender` and `borrower` appear with M13.05 (MS3); `driver` and `guarantor` stay hidden until R3 (Part 1 §5.3).

FR-M07.01-03. The server shall refuse a new or restored active party whose normalized mobile number has the same hash as another active party of the business (UNIQUE (`business_id`, `mobile_hash`) WHERE active), and shall return the other party's ID and name so that the client can offer to add the role there (BR-M07.01-02).

FR-M07.01-04. A party arriving through sync whose number belongs to another active party shall be saved with `mobile_hash` NULL (the number is kept encrypted and its last 4 digits shown), flagged `possible_duplicate`, and listed under "Sent with warning" on PG-A66 with a link to the other party [PROPOSED, OI-84]. If the two are the same person, they are joined from MS3 by the M10.01 merge (FR-M10.01-10, BR-M10.01-06 to -08).

FR-M07.01-05. While a name is typed, the app shall show up to 3 parties of the business whose names are similar (BR-M07.01-03); neither the app nor the server shall refuse or flag a party for its name alone.

FR-M07.01-06. The worker list shall show each active worker's daily wage, worker-days in the current month (Asia/Dhaka) and balance from `party_balances`, and two totals that are not netted: the total owed to workers (the sum of the "বাকি" figures, as NTF-20 sums them, FR-M07.02-14 and FR-M07.03-14) and, separately, the total workers owe the farm (the sum of the "অগ্রিম" figures) [PROPOSED]. In MS2 the balance is read from 2020 Wages payable (BR-M07.01-05); from MS3 it is the net position of 2020 and 1110 Advance to workers (FR-M07.03-14, BR-M07.03-07).

FR-M07.01-07. Archiving the worker role shall set `party_roles.archived_at` and shall be refused while the worker's balance on 2020 Wages payable is not ৳0.00, or while the worker's balance on 1110 Advance to workers is not ৳0.00 (advances exist from MS3; FR-M07.03-14, OI-94); restoring shall clear it at any time.

FR-M07.01-08. Archiving a party shall be refused while any of its `party_balances` rows is not 0.00, or while it is the counterparty of an active asset, the party of an active or paused schedule, or the party of an operation that is not completed or abandoned; MSG-M07.01-07 names what is in the way.

FR-M07.01-09. The full mobile number and the call button shall be available only to users who may create or edit parties (`core.party.party.create` or `.update`, or `agri.labor.worker.create` or `.update`); other users see the last 4 digits only (BR-TXT-05).

FR-M07.01-10. The posting service (M13.11) shall update `party_balances` in the same transaction as every ledger entry with a line that carries `party_id`, one row per party and account; the table shall be rebuildable from `ledger_lines`, and the nightly integrity check shall compare the two and raise NTF-10 for a difference (BR-M07.01-05).

FR-M07.01-11. A party may be created with a role by a user who holds the create key of the screen that needs that role, without `core.party.party.create` (BR-M07.01-04); the server checks the key that matches the role being added.

FR-M07.01-12. A party's type fields shall be validated and saved through the generated form (M31.07). While `agri.labor` is switched off, the worker list and the daily wage are hidden and the role `worker` is kept.

**4. Business rules**

BR-M07.01-01. The MS2 party subset [PROPOSED, OI-08]: the tables `parties` and `party_roles` of Part 1 §5.3 with the additions of this part; the form in section 2; the keys `core.party.party.view`, `.create` and `.update`; the sync entity `party` (M25.05). M10 (MS3) adds delete, merge, statements for all accounts, opening dues and `linked_user_id` (M10.03) on the same tables. Nothing defined here changes then.

BR-M07.01-02. Same number. Example (sample): কালাম is saved with 01711-000123. The manager, online, adds "কালাম মিয়া" with 01711000123 → MSG-M07.01-02 names কালাম, with "ওই নামেই যোগ করুন" or "নম্বর ছাড়া যোগ করুন". Offline on two phones: the owner adds "আমেনা" with 01811-000456 and the manager adds "আমেনা খাতুন" with 01811000456. The op that arrives first is saved normally; the second is saved with `mobile_hash` NULL and flag `possible_duplicate`, shows "•••••••0456" and a link to the first. Both can already carry attendance. "দুটোই ঠিক আছে" (two people sharing a phone) clears the flag and the second keeps no lookup hash. If they are the same person, they are joined into one party from MS3 by the M10.01 merge (FR-M10.01-10, BR-M10.01-06 to -08), which follows the OI-84 recommendation without rewriting ledger lines: one `party_merge` entry moves each balance.

BR-M07.01-03. Similar names [PROPOSED]: names are normalized (BR-TXT-01), lower-cased and compared by trigram similarity (BR-TXT-02); a similarity of at least `party.similar_name_threshold` (0.6) is "similar". The phone computes the same measure over its local copy, so the hint works offline. Example: typing "জলিল মিয়া" shows "জলিল". Names repeat in villages (two different people called আব্দুল), so this is a hint only; the look-alike rule of M25.03 (OI-67) applies to entries, not to parties.

BR-M07.01-04. Who may create a party with which role [PROPOSED]:

| Role added | From | Key needed |
|---|---|---|
| `worker` | PG-A25; quick add on the attendance sheet (M07.02) | `agri.labor.worker.create` |
| `landlord` | The plot and lease or borga screens (M05.02, M05.03) | The create or update key of that plot screen |
| `supplier`, `customer` | Machine screens and machine use (M07.04) | The create key of that machine screen |
| Any | The party form itself | `core.party.party.create` |

Adding a role to an existing party needs the same key. Editing name, number, village or note needs `core.party.party.update`, or `agri.labor.worker.update` for a party with the role `worker`.

BR-M07.01-05. Balance. `party_balances.balance` = Σ debit − Σ credit of the party's ledger lines on one account. In MS2 a worker's figure on the list is the amount owed on 2020 Wages payable, Σ credit − Σ debit: positive is "বাকি", negative is "অগ্রিম". From MS3 the advance on 1110 is netted into the same figure (M07.03). Worked example (sample, wages of M07.02): জলিল's wage bills of 15/12/2026 ৳1,200.00, 16/12/2026 ৳600.00 and 17/12/2026 ৳300.00 credit 2020 with ৳2,100.00 in total; the payment of 18/12/2026 debits 2020 with ৳1,500.00. His `party_balances` row for 2020 holds debit ৳1,800.00, credit ৳2,400.00 (both include his ৳300.00 wage of 25/11/2026, BR-M07.02-09, paid in November), balance −৳600.00, and the list shows "বাকি ৳৬০০.০০".

BR-M07.01-06. Archive example: কালাম stops coming at the end of December 2026 with balance ৳0.00 → "ছেড়ে দিয়েছে" is accepted. জলিল, owed ৳600.00, is refused with MSG-M07.01-05 naming ৳600.00; after he is paid, the same action is accepted. A worker who shows an advance stays on the list until the advance is used up by later wages or settled through M07.03 (MS3). From MS3 the action is also refused while the worker's balance on 1110 Advance to workers is not ৳0.00, and a worker who leaves owing an advance stays listed until it is recovered (FR-M07.03-14, OI-94).

BR-M07.01-07. The daily wage is a default only: the attendance sheet copies it into each row, where it can be changed. A change never alters earlier attendance or wage bills. Example: আমেনা's daily wage changes from ৳500.00 to ৳550.00 on 01/01/2027; her December wage bills stay at ৳500.00 a day.

**5. Ledger and stock effect**

None. A party record posts nothing. `party_balances` is a read model that the posting service keeps in step with `ledger_lines` (FR-M07.01-10); no feature writes to it directly, and it is not part of the ledger. The worked balance in BR-M07.01-05 comes from the balanced entries of M07.02 (each shown there with its debit and credit totals).

**6. Status flow** (`parties.status`: active ⇄ archived, Part 1; the worker role: active ⇄ archived through `party_roles.archived_at`, addition)

| From | To | Who | Condition | Side effects |
|---|---|---|---|---|
| (new) | party `active` | The key of BR-M07.01-04 | Valid; number free (online) | Roles written |
| party `active` | `archived` | `core.party.party.update` | FR-M07.01-08 | Hidden from every picker |
| party `archived` | `active` | `core.party.party.update` | Number not taken by another active party (else MSG-M07.01-02) | — |
| worker role active | archived ("ছেড়ে দিয়েছে") | `agri.labor.worker.update` | Wage balance (2020) ৳0.00 and, from MS3, advance balance (1110) ৳0.00 (FR-M07.01-07) | Off the worker list and the attendance sheet |
| worker role archived | active ("আবার কাজে নিন") | `agri.labor.worker.update` | — | Back on the list |

**7. Permissions** (the MS2 subset of `core.party` follows the §2.3 row "Parties and dues (M10)"; the worker keys follow the row "Workers, attendance, wages")

| Key | Label (BN / EN) | Owner | Manager | Data entry | Viewer |
|---|---|---|---|---|---|
| `core.party.party.view` | লোকজনের তালিকা দেখা / View parties | ✓ | ✓ | ✓ | ✓ |
| `core.party.party.create` | নতুন লোক যোগ / Add parties | ✓ | ✓ | ✓ | — |
| `core.party.party.update` | লোকের তথ্য বদল ও বন্ধ / Edit and archive parties | ✓ | ✓ | — | — |
| `agri.labor.worker.view` | শ্রমিকের তালিকা দেখা / View workers | ✓ | ✓ | ✓ | ✓ |
| `agri.labor.worker.create` | শ্রমিক যোগ / Add workers | ✓ | ✓ | ✓ | — |
| `agri.labor.worker.update` | শ্রমিকের তথ্য ও দৈনিক মজুরি বদল / Edit workers and daily wage | ✓ | ✓ | — | — |
| `agri.labor.worker.export` | শ্রমিকের তালিকা প্রিন্ট ও export / Print and export workers | ✓ | ✓ | — | ✓ |

Delete and export of parties in general come with M10 (MS3), as in the §2.3 row.

**8. Messages**

| ID | Key | Bangla | English |
|---|---|---|---|
| MSG-M07.01-01 | `core.party.party.saved` | "{name}" যোগ করা হলো | "{name}" has been added |
| MSG-M07.01-02 | `core.party.party.mobile_taken` | এই নম্বর আগে থেকেই "{name}"-এর নামে আছে। তার সাথেই যোগ করবেন, নাকি নম্বর ছাড়া? | This number already belongs to "{name}". Add to that person, or add without the number? |
| MSG-M07.01-03 | `core.party.party.similar_names` | কাছাকাছি নামের লোক আছে: {names}। এদের কেউ কি? | People with similar names exist: {names}. Is it one of them? |
| MSG-M07.01-04 | `core.party.party.role_added` | "{name}"-কে {role} হিসেবেও যোগ করা হলো | "{name}" has also been added as {role} |
| MSG-M07.01-05 | `agri.labor.worker.archive_has_balance` | {name}-এর হিসাবে এখনো {balance} আছে। আগে মিটিয়ে নিন, তারপর তালিকা থেকে সরান। | {name}'s account still shows {balance}. Settle it first, then remove the worker from the list. |
| MSG-M07.01-06 | `agri.labor.worker.archived` | {name}-কে শ্রমিকের তালিকা থেকে সরানো হলো; আগের হাজিরা ও মজুরি থাকছে | {name} has been taken off the worker list; past attendance and wages stay |
| MSG-M07.01-07 | `core.party.party.archive_blocked` | "{name}"-কে এখন বন্ধ করা যাবে না: {uses} | "{name}" cannot be archived now: {uses} |
| MSG-M07.01-08 | `core.party.party.duplicate_flagged` | "{name}" যোগ হলো, কিন্তু নম্বরটি "{other}"-এর সাথে মেলে। একই মানুষ হলে পরে এক করা যাবে। | "{name}" was added, but the number matches "{other}". If they are the same person, they can be joined later. |
| MSG-M07.01-09 | `agri.labor.worker.restored` | {name} আবার শ্রমিকের তালিকায় ফিরেছে | {name} is back on the worker list |
| MSG-M07.01-10 | `agri.labor.worker.list_empty` | এখনো কোনো শ্রমিক নেই। নিচের "শ্রমিক যোগ করুন" চাপুন। | No workers yet. Tap "Add worker" below. |

Online-only actions of this feature: none.

**9. Edge cases**

| Category | Case | Expected behaviour |
|---|---|---|
| Empty data | A business with no workers opens PG-A25 | MSG-M07.01-10 with the add button; the attendance sheet offers quick add |
| Empty data | Name left empty | `core.validation.required` under the field |
| Duplicates | The same number typed for a new party online | MSG-M07.01-02; nothing created until the user chooses |
| Duplicates | Two phones offline add the same number | First saved; second saved without lookup hash and flagged (BR-M07.01-02) |
| Duplicates | "জলিল" and "জলিল মিয়া" | Suggestion only (MSG-M07.01-03); both may exist |
| Deleting a referenced record | The owner archives হাসান আলী, landlord of the borga plot PL-003 | MSG-M07.01-07 names PL-003; he stays active |
| Cancellation | A worker is marked "ছেড়ে দিয়েছে" by mistake | "আবার কাজে নিন" restores the role (MSG-M07.01-09); nothing else changed |
| Concurrency | The owner changes জলিল's daily wage on the web while the manager changes his number on the phone, both from version 4 | MS2: the first save gets version 5; the second gets `VERSION_CONFLICT`, reloads and is saved again by the user. From MS3 the two changes, on different fields, are merged into version 6 (BR-M25.04-04); a change of the same field to different values gets `VERSION_CONFLICT` and the compare screen (BR-M25.04-05) |
| Concurrency | Two users add the role `worker` to the same party at the same time | The role row has the key (party, role); the second add is a no-op and returns the party |
| 7 days offline | The manager adds 2 workers and 7 days of attendance for them offline | The party ops are sent before the attendance ops that depend on them (§3.0.6 `depends_on`); all are applied |
| Module disabled | `agri.labor` is switched off | PG-A25 and the daily wage disappear; the parties stay and remain usable as landlords or suppliers |
| Permission removed | A data-entry user tries to change জলিল's daily wage | Field read-only in the app; the API returns `FORBIDDEN` |
| Closed period | The owner archives a worker after the lock date has passed all his wages | Allowed if the balance is ৳0.00; party records are not dated entries and the lock date does not apply |
| Mixed digits | Number "০১৭১১-০০০১২৩", daily wage "৬০০" | Stored as +8801711000123 and 600.00 (BR-TXT-03, BR-TXT-04) |
| Very large values | 300 workers in harvest season | The list loads 50 at a time with search; totals are summed on the server |
| Very large values | Daily wage ৳1,00,000.00 | Refused with `core.validation.max` (`labor.max_daily_rate` ৳99,999.99) |

**10. API**

```
GET   /businesses/{b}/parties?role=worker&status=active&q=জলিল&limit=25     core.party.party.view (the worker list also checks agri.labor.worker.view)
← 200 [ { "id": "0193f1…p11", "name": "জলিল", "mobile_last4": "0789", "location_id": "…v07",
          "roles": [ { "role_key": "worker", "default_rate": "600.00", "archived_at": null } ],
          "net": "600.00", "days_this_month": "3.500", "flags": [], "version": 4 } ]
POST  /businesses/{b}/parties                                         key of BR-M07.01-04 for the roles sent
→ { "id": "0193f1…p14", "name": "আমেনা", "mobile": "01811000456", "location_id": "…v07",
    "roles": [ { "role_key": "worker", "default_rate": "500.00" } ] }
← 201 { "id": "0193f1…p14", "status": "active", "flags": [], "version": 1 }
← 422 { "error": { "code": "VALIDATION_FAILED", "message_key": "core.validation.failed",
        "fields": { "mobile": [ { "rule": "unique", "message_key": "core.party.party.mobile_taken",
        "params": { "party_id": "0193f1…p15", "name": "আমেনা খাতুন" } } ] }, "trace_id": "…" } }
PATCH /businesses/{b}/parties/{id}                                    core.party.party.update, or agri.labor.worker.update for a worker ("version" required)
POST  /businesses/{b}/parties/{id}/roles                               key of BR-M07.01-04
→ { "role_key": "worker", "default_rate": "600.00" }
POST  /businesses/{b}/parties/{id}/roles/worker/transition             agri.labor.worker.update
→ { "to": "archived" }        (or { "to": "active" })
POST  /businesses/{b}/parties/{id}/transition                          core.party.party.update
→ { "to": "archived" }
GET   /businesses/{b}/parties/{id}/statement?account=2020&from=2026-12-01&to=2026-12-31     agri.labor.wage.view
      (from MS3 kept as a short form of GET /businesses/{b}/parties/{id}/ledger limited to 2020 and 1110, M10.02)
← 200 { "opening": "0.00", "lines": [ { "date": "2026-12-15", "voucher": "WB-26-K7Q2-0012", "credit": "1200.00", "balance_owed": "1200.00" }, … ], "closing_owed": "600.00" }
Errors: VALIDATION_FAILED, UNKNOWN_FIELD, VERSION_CONFLICT, INVALID_TRANSITION (role already archived), FORBIDDEN, MODULE_DISABLED (worker fields while agri.labor is off)
```

In the worker list, `net` is the worker's net position (FR-M07.03-14, BR-M07.03-07), with the same name and sign as `net` in the dues list of M07.03 (Part 4a): above 0 the farm owes the worker ("বাকি"), below 0 the worker owes the farm ("অগ্রিম"). In MS2 it is read from 2020 alone (BR-M07.01-05).

Sync entity `party` (M25.05): actions `create`, `update`, `archive`; the payload carries `roles[]` with `default_rate` and `archived_at`, and `flags`. New read-only entity `party_balance` (addition, end of this part). The statement is read online, or offline from the wage vouchers on the phone (400 days, M25.05) on top of the synced balance.

**11. Audit events:** `core.party.party.created`, `.updated` (changed fields; the number as last 4 digits only), `.role_added`, `.archived`, `.restored`; `agri.labor.worker.archived`, `.restored`, `.rate_changed` (old and new daily wage).

**12. AI:** No in this feature. AI entry (M36.02, Part 5) has only a hook here: the R1 beta drafts only the types of BR-M36.02-01, so words describing a worker payment, such as "জলিলকে ৬০০ দিলাম", are answered `failed` with `unsupported_type` and a button to the manual form (FR-M36.02-25). Worker payment drafts are candidates for a later release (OI-151).

**13. Acceptance criteria**

AC-M07.01-01. Given no party with 01711000123, when the manager adds worker কালাম with that number and a daily wage of ৳600.00, then a party with role `worker` and `default_rate` 600.00 exists and কালাম appears on PG-A25 with "বাকি ৳০.০০".

AC-M07.01-02 (negative). Given কালাম is active with 01711000123, when the owner online adds "কালাম মিয়া" with 01711-000123, then MSG-M07.01-02 is returned with কালাম's ID and no party is created.

AC-M07.01-03 (offline). Given two phones offline each add a party with 01811000456, when both sync, then the first is saved normally and the second is saved with `mobile_hash` NULL, flag `possible_duplicate`, and appears under "Sent with warning" with a link to the first.

AC-M07.01-04 (negative). Given জলিল is owed ৳600.00, when the owner marks him "ছেড়ে দিয়েছে", then MSG-M07.01-05 names ৳600.00 and he stays on the list.

AC-M07.01-05. Given জলিল's wage bills of ৳1,200.00, ৳600.00 and ৳300.00 and a payment of ৳1,500.00, when PG-A25 opens, then his row shows "বাকি ৳৬০০.০০", equal to Σ credit − Σ debit of his lines on 2020.

AC-M07.01-06 (concurrency). Given the owner and the manager both edit জলিল from version 4, when both save, then in MS2 one gets version 5 and the other `VERSION_CONFLICT`. From MS3, when they changed different fields (the daily wage and the number), both changes are saved as version 6 (BR-M25.04-04); when they changed the same field to different values, the second gets `VERSION_CONFLICT` and the compare screen (BR-M25.04-05).

AC-M07.01-07 (negative). Given a Viewer opens জলিল's detail, then only "•••••••0789" is shown and there is no call button.

---

### M07.02 · Attendance and wages

**M07.02 · Attendance and wages · MS2 · Agri · M07 (`agri.labor`) · depends on M07.01, M41.01, M41.02, M13.11, M13.07, M25.03, M22.02 · tables `activities`, `vouchers`, `voucher_lines`, `party_balances`, `businesses.settings` · entity types `activity/labour_attendance` (type fields added), voucher types `wage_bill`, `wage_payment`**

**1. Description and user story**

The attendance sheet records who worked on which day, on which crop cycle (or for the farm in general), and for what wage. Each row of the sheet is one `labour_attendance` activity (M41.02) for one worker; a worker who leads a group records the number of people he brought on the same row. A row with a wage carries a linked wage bill that puts the wage into the cycle's cost and into what the farm owes that worker. A payment to a worker reduces what is owed, either at once on the sheet ("এখনই দিলাম") or later from the worker's page. Advances paid before work and the dues list across workers are M07.03 (MS3).

As a farmer, I want to tick who came today, full or half day, so that the wages are worked out and charged to the potato crop. Example (sample): on 15/12/2026 জলিল came with one more person for "মাটি তোলা" on CC-26-K7Q2-0007 at ৳600.00 a day each, ৳1,200.00 in all; this is wage bill WB-26-K7Q2-0012 of BR-M41.02-01.

As an owner, I want to pay a worker and see what is still due so that no one is paid twice or forgotten. Example: on 18/12/2026 রহিম pays জলিল ৳1,500.00 by bKash; ৳600.00 stays due.

As a manager on the web, I want a week's attendance on one grid so that I can check it before pay day.

**2. Input fields**

Sheet header (PG-A26; applies to every row):

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `occurred_on` | তারিখ / Date | date | Y | Not in the future (BR-DATE-01) | Today | — | `activities.occurred_on`; `vouchers.voucher_date` | Y |
| `operation_id` | কোন ফসলের কাজ / Crop cycle | picker | N | A cycle of the business; online, not `completed` or `abandoned` (FR-M41.01-06). Empty = farm work (BR-M07.02-04) | The cycle the sheet was opened from, else the last one used | — | `activities.operation_id`; `vouchers.operation_id` | Y |
| `asset_id` | কোন জমি / Plot | picker | N | Active plot | The cycle's plot | — | `activities.asset_id`; `vouchers.asset_id` | Y |
| `work` | কী কাজ / Work | text with suggestions | N | ≤ 80 characters (seed field `work`) | The last work on this cycle | — | `activities.data.work` | Y |
| `paid_now_account_id` | এখনই দিলে কোথা থেকে / Paid from | select | When any row is "paid now" | An active payment account (`is_payment_account`) | 1010 Cash | — | Payment line of each linked `wage_payment` | Y |

Rows (one per worker who came; absent workers are not saved):

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `party_id` | শ্রমিক / Worker | picker or quick add | Y | A party with the role `worker`; online, party and role must be active (through sync an archived one is accepted) | All active workers listed as "আসেনি" | One row per worker per sheet | `activities.party_id`; `vouchers.party_id`; `voucher_lines.party_id` | Y |
| `pay_basis` | মজুরির ধরন / Pay basis | select | Y | `day` (দিন হিসাবে) or `contract` (চুক্তিতে) [PROPOSED] | `day` | — | Type field `pay_basis` (`activities.data`) | Y |
| `day_portion` | পুরো বা অর্ধেক দিন / Full or half day | toggle | Y for `day` | `full` = 1, `half` = 0.5 [PROPOSED] | `full` on the first tap | — | Type field `day_portion` | Y |
| `headcount` | কয়জন / People | integer | Y | 1 to `labor.max_headcount` (50); more than 1 only for a group led by this worker (BR-M07.02-02) | 1 | — | Type field `headcount` | Y |
| `qty` | মোট দিন / Worker-days | quantity, unit day | Y for `day`; optional for `contract` | `day`: headcount × portion, computed; `contract`: > 0 if given | — | — | `activities.qty`, `unit_id`; `voucher_lines.qty` | Y |
| `rate` | দৈনিক মজুরি / Daily wage | money | Y for `day` | 0.00 to `labor.max_daily_rate`; 0.00 = unpaid, for example family labour (FR-M07.02-03) | The worker's `default_rate` | — | `voucher_lines.rate` | Y |
| `amount` | মজুরি / Wage | money | Y | `day`: round₂(qty × rate), read-only; `contract`: typed, 0.01–9,999,999.99 | — | — | `voucher_lines.amount`; `vouchers.total` | Y |
| `paid_now` | এখনই দিলাম / Paid now | switch | N | Needs `agri.labor.wage.pay`; amount > 0 | Off (a header switch sets every row) | — | Linked `wage_payment` voucher (FR-M07.02-07) | Y |
| `notes`, photos | নোট, ছবি / Note, photos | as M41.02 | N | As M41.02 | — | — | `activities.notes`, `attachments` | Y |

The type fields `pay_basis`, `day_portion` and `headcount` are added to the seed of `labour_attendance` (end of this part). They only explain how `qty` was formed; what posts is the column `activities.qty` and the wage bill's line (Plan rule 19).

Wage payment (worker detail on PG-A25 "মজুরি দিন", and PG-W08):

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `party_id` | কাকে / To whom | picker | Y | A party with the role `worker` | The worker whose page is open | — | `vouchers.party_id` | Y |
| `voucher_date` | তারিখ / Date | date | Y | Not in the future | Today | — | `vouchers.voucher_date` | Y |
| `amount` | কত টাকা / Amount | money | Y | 0.01 up to the balance owed (online, BR-M07.02-07); from MS3 an excess is offered as a wage advance (FR-M07.03-06) | The balance owed ("পুরো বাকি") | — | Payment line `amount`; `vouchers.total`, `paid_total` | Y |
| `account_id` | কীভাবে দিলেন / Paid from | select | Y | An active payment account | 1010 Cash | — | `voucher_lines.account_id` (line kind `payment`) | Y |
| `notes` | নোট / Note | string | N | ≤ 500 characters | — | — | `vouchers.notes` | Y |
| `reason` | বাতিলের কারণ / Reason to reverse | string | Y on reverse | 10–250 characters | — | — | `vouchers.reversal_reason` | Y |

From MS3 a wage payment also deducts the worker's outstanding advance: "অগ্রিম থেকে কাটুন" is prefilled with min(advance, owed), the rest is paid in money, and the payment is posted by `wage_payment.v2` with a set-off line on 1110 (Part 4a M07.03, FR-M07.03-03, BR-M07.03-03).

**3. Workflow and functional requirements**

Attendance sheet (PG-A26; menu route `/attendance/new`, Part 1 §4.2):

1. The user picks the date, the cycle (or "খামারের সাধারণ কাজ") and the work. All active workers are listed as "আসেনি". One tap marks a worker "পুরো দিন", a second "অর্ধেক দিন", a third "আসেনি" again. "কয়জন" opens for a group row. Each row shows its wage.
2. A worker not on the list is added with quick add (M07.01).
3. The bottom bar shows the total worker-days and the total wage, and the switch "সবাইকে এখনই দিলাম" with the account.
4. Before saving, the app checks its local data: the same worker already recorded on that date (MSG-M07.02-03), or one person's day portions on that date adding up to more than 1 (MSG-M07.02-04). The user may still save (BR-M07.02-05).
5. Save. Online, all rows go in one request and are applied in one transaction: all or none (FR-M07.02-16). Offline, each row becomes one op of the sync entity `activity`, carrying its wage block and the client IDs and numbers of its vouchers; each op is applied by itself when it arrives, and a refused row shows on PG-A66 while the others stand.
6. For each row the server writes the activity and, if the amount is above 0.00, the linked wage bill and, if paid now, the linked wage payment, with their postings (M13.11), in one transaction (FR-M41.02-02). The cycle's automatic first transition applies (`rules.auto_start`, M06.01).

Edit and cancel follow M41.02. Changing the worker, pay basis, portion, headcount, worker-days, rate, amount, cycle, plot or date replaces the wage bill, and the linked payment if its amount changes, with MSG-M41.02-04 first [PROPOSED, OI-70]. Changing the work text, note or photos touches no voucher. Cancel needs a reason and reverses every linked voucher (BR-M41.02-01); if the row was paid now, MSG-M07.02-14 warns that the payment is reversed too.

Wage payment (PG-A25 worker detail, PG-W08):

1. "মজুরি দিন" opens with the balance owed filled in: the synced balance (`party_balance`) plus the user's unsent wage entries, marked "আনুমানিক" while some are unsent (MSG-M07.02-12).
2. Save works offline; the server posts the payment (BR-M07.02-01).
3. A payment made from the worker's page is reversed from that page by the owner or manager with a reason. A payment made with a sheet row is changed only through that row (MSG-M07.02-09).

Week grid (PG-W08, web): rows are active workers, columns the 7 days from Saturday to Friday [PROPOSED]. A cell shows the portion or the group size and the wage; a click opens a small form (cycle, work, portion, headcount, rate) that creates, edits or cancels that worker's row for that day under the same rules. The footer shows the totals per day; the last columns show each worker's week total and current balance, with "মজুরি দিন".

Pay day: the owner may choose a weekday as pay day ("মজুরি দেওয়ার দিন", PG-A25 menu; online only, `core.common.internet_required`). On that day the system reminds about wages still owed (NTF-20, BR-M07.02-08).

FR-M07.02-01. Each present row of an attendance sheet shall be saved as one `labour_attendance` activity with `party_id` = the worker, the sheet's date, cycle, plot and work, and, for pay basis `day`, `qty` = headcount × portion in the unit day.

FR-M07.02-02. A row whose amount is above 0.00 shall carry one linked `wage_bill` voucher (FR-M41.02-03) with header `party_id` = the worker and one `account` line on 5140 Wages with the worker's `party_id`, `qty`, `rate`, `amount` and the cycle's `operation_id` (none for farm work), posted by rule `wage_bill.v1` (BR-M07.02-01).

FR-M07.02-03. A row with amount 0.00 shall be saved as an activity without a voucher (no entry is written for all-zero lines, FR-M13.11-05); its days still count in the worker-days of the worker and the cycle.

FR-M07.02-04. For pay basis `day` the server shall compute the amount as round₂(`qty` × `rate`) and post that figure; an amount sent by the client for such a row is ignored.

FR-M07.02-05. For pay basis `contract` the amount shall be typed, `rate` shall be empty, and `qty` (worker-days) shall be optional; the wage bill's line carries `qty` only if given.

FR-M07.02-06. A row without a cycle shall post 5140 without `operation_id`; the wage is a farm cost shown under "খামারের সাধারণ খরচ" and in no cycle's cost [PROPOSED, OI-83]. When the plot chosen has exactly one open cycle, the app shall suggest it (MSG-M07.02-11).

FR-M07.02-07. "Paid now" shall add to the same activity a linked `wage_payment` voucher for the same worker, date and amount, posted by `wage_payment.v1` (from MS3 `wage_payment.v2`, BR-M07.03-01) in the same transaction; edit and cancel shall treat it as a linked voucher (FR-M41.02-04, -05).

FR-M07.02-08. A payment made outside a sheet shall be a `wage_payment` voucher with `party_id` = the worker, one `payment` line and no `activity_id`.

FR-M07.02-09. Online, a payment above the worker's balance owed at that moment, read under a row lock on the worker's `party_balances` row, shall be refused with MSG-M07.02-05 [PROPOSED, OI-85]. From MS3 the excess is offered as a wage advance in the same save (FR-M07.03-06, OI-85), and MSG-M07.02-05 stays for a declined offer. A payment arriving through sync shall be accepted; if it leaves the worker overpaid it is flagged `overpaid` and the worker shows "অগ্রিম" (BR-M07.02-07).

FR-M07.02-10. Online attendance on a cycle in a final status shall be refused with MSG-M41.01-05; attendance arriving through sync shall be accepted and flagged `closed_operation` (FR-M41.01-06). Payments carry no cycle and are not affected.

FR-M07.02-11. Before saving, the app shall warn when a worker already has attendance on the same date, or when one person's (headcount 1) day portions on a date exceed 1; the server applies the look-alike rule of M25.03 (same type, worker, date and worker-days).

FR-M07.02-12. The web grid shall show one week from Saturday to Friday per worker with day totals, week totals and balances, and shall create, edit and cancel rows under the rules of this feature.

FR-M07.02-13. The worker's detail shall list wage bills, payments and their reversals in date order with the balance owed after each.

FR-M07.02-14. When the owner has set a pay day, the system shall at 07:00 Asia/Dhaka on that weekday send NTF-20 to holders of `agri.labor.wage.pay` if any worker is owed more than ৳0.00; the job is skipped while `agri.labor` is off (BR-M31.04-02). From MS3 the amount owed and the total are net of advances per worker, max(owed − advance, 0) (FR-M07.03-14).

FR-M07.02-15. Reversing a payment shall need `agri.labor.wage.reverse` and a reason and shall be dated by BR-POST-04; a payment linked to an attendance row shall be reversed only by editing or cancelling that row.

FR-M07.02-16. An online sheet shall be applied in one transaction; if any row fails, nothing is saved and the failing rows are returned with their errors. A sheet holds at most `labor.sheet_max_rows` (300) rows.

FR-M07.02-17. Worker-days and wages of a cycle (Σ `qty` of its attendance and Σ of its wage bills) shall be shown on the cycle detail (M06.01) and per worker on PG-A25.

**4. Business rules**

BR-M07.02-01. Posting rules [PROPOSED-G4]:

| Voucher | Rule key | Debit | Credit | Dimensions |
|---|---|---|---|---|
| `wage_bill` | `wage_bill.v1` | 5140 Wages, amount | 2020 Wages payable, amount | Both lines `party_id` = the worker; the 5140 line also `operation_id` = the cycle and `asset_id` = the plot, if any |
| `wage_payment` | `wage_payment.v1` | 2020 Wages payable, amount (`party_id` = the worker) | The payment account (1010, 1020, 1030 or another), amount | — |

Both accounts 2020 and 1110 require a party (Part 1 §5.6); 5140 carries the party too, so wages by worker can be read from the ledger.

From MS3 wage payments post by `wage_payment.v2` (BR-M07.03-01), which is `wage_payment.v1` plus an optional set-off line on 1110 Advance to workers; payments posted before MS3 keep `wage_payment.v1`.

BR-M07.02-02. Group row and the ৳1,200.00 of BR-M41.02-01 [PROPOSED]. On 15/12/2026 জলিল came with one more person ("জলিল ও তার সাথে ১ জন") for "মাটি তোলা" on CC-26-K7Q2-0007 (PL-002). Row: জলিল, pay basis `day`, full day, headcount 2 → `qty` = 2 × 1 = 2.000 days; rate ৳600.00 → amount round₂(2.000 × 600.00) = ৳1,200.00. Wage bill WB-26-K7Q2-0012: Dr 5140 Wages ৳1,200.00 (party জলিল, operation CC-26-K7Q2-0007, asset PL-002) / Cr 2020 Wages payable ৳1,200.00 (party জলিল). Debit total ৳1,200.00 = credit total ৳1,200.00. The whole wage is owed to জলিল, who pays his companion; when each person should be owed separately, each is entered as their own row. The change "from 2 workers to 3" in BR-M41.02-02 is this row's headcount going from 2 to 3 (৳1,800.00).

BR-M07.02-03. Half day and contract (samples):

| Date | Row | Worker-days | Wage | Entry | Debit total | Credit total |
|---|---|---|---|---|---|---|
| 17/12/2026 | জলিল alone, half day, "সেচের নালা", CC-26-K7Q2-0007 | 1 × 0.5 = 0.500 | round₂(0.500 × 600.00) = ৳300.00 | Dr 5140 ৳300.00 / Cr 2020 ৳300.00 (party জলিল) | ৳300.00 | ৳300.00 |
| 21/11/2026 | কালাম's group, contract "আলু লাগানো" on PL-002 for an agreed ৳3,000.00, headcount 4, days not given | — | ৳3,000.00 (typed) | Dr 5140 ৳3,000.00 / Cr 2020 ৳3,000.00 (party কালাম, operation CC-26-K7Q2-0007) | ৳3,000.00 | ৳3,000.00 |

BR-M07.02-04. Farm work without a cycle [PROPOSED, OI-83]. Work for the whole farm (cleaning the store, mending a fence) has no cycle. Its wage posts to 5140 without `operation_id`: it lowers the farm's profit but no crop's profit. Example: on 12/12/2026 আমেনা cleans the store "বাড়ি", half day at ৳500.00 → round₂(0.500 × 500.00) = ৳250.00: Dr 5140 ৳250.00 (party আমেনা, no operation) / Cr 2020 ৳250.00 (party আমেনা); debit total ৳250.00 = credit total ৳250.00. Whether such costs should later be spread over the cycles is open (OI-83).

BR-M07.02-05. One person, one day [PROPOSED]. A single worker may work half a day on each of two cycles. The app warns when one worker's portions on a date add up to more than 1 day, or when the same worker is entered twice for the same cycle and date (MSG-M07.02-03, MSG-M07.02-04); it does not refuse, because owners sometimes pay extra for evening work. Group rows (headcount above 1) are not added up against each other.

BR-M07.02-06. Payment and balance. জলিল's wage bills: 15/12/2026 ৳1,200.00 (BR-M07.02-02), 16/12/2026 ৳600.00 (alone, full day), 17/12/2026 ৳300.00 (BR-M07.02-03); owed ৳2,100.00 (his ৳300.00 of 25/11/2026 was paid in November). On 18/12/2026 রহিম pays ৳1,500.00 by bKash: WP-26-K7Q2-0004: Dr 2020 Wages payable ৳1,500.00 (party জলিল) / Cr 1030 bKash ৳1,500.00; debit total ৳1,500.00 = credit total ৳1,500.00. Owed after: ৳2,100.00 − ৳1,500.00 = ৳600.00 (M07.01 shows "বাকি ৳৬০০.০০").

BR-M07.02-07. Paying more than is owed in MS2 [PROPOSED, OI-85]. With ৳600.00 owed, an online payment of ৳1,000.00 to জলিল is refused with MSG-M07.02-05. From MS3 the same payment is not refused at once: the excess of ৳400.00 is offered as a wage advance in the same save (FR-M07.03-06, BR-M07.03-04, OI-85), and MSG-M07.02-05 stays for a declined offer. If the owner and the manager, both offline, each pay him ৳600.00 on 19/12/2026, both arrive and both are posted (each a real handover of cash): the first leaves ৳0.00; the second is flagged `overpaid` and, by the look-alike rule, `possible_duplicate` (M25.03), and জলিল shows "অগ্রিম ৳৬০০.০০" (MSG-M07.02-07) until later wages use it up or the owner reverses one payment.

BR-M07.02-08. Pay-day reminder [PROPOSED]: business setting `wage_pay_weekday` in `businesses.settings` (0 = Saturday … 6 = Friday; empty = off; default off). Example: the owner sets Friday. On Friday 18/12/2026 at 07:00, before that day's payment, জলিল is owed ৳2,100.00 (BR-M07.02-06) and আমেনা ৳250.00 (BR-M07.02-04); কালাম's earlier wages were paid. Every holder of `agri.labor.wage.pay` (owner, manager, data entry) gets NTF-20: in the app "আজ মজুরি দেওয়ার দিন: ২ জনের মোট ৳২,৩৫০.০০ বাকি"; on the lock screen "হিসাবডালি: আজ মজুরি দেওয়ার দিন" without the amount (M22.03 lock-safe rule). Dedupe key `NTF-20:{business}:{date}:{user_id}:{channel}` (BR-M22.02-03). From MS3 the total is net of advances per worker, Σ max(owed − advance, 0) (FR-M07.03-14): on Friday 25/12/2026 it reads "২ জনের মোট ৳৪৫০.০০ বাকি" = ৳200.00 (কালাম) + ৳250.00 (আমেনা) (BR-M07.03-07).

BR-M07.02-09. Wages and crop cost. Wage bills with a cycle's `operation_id` are production cost (5140, BR-M13.07-06) and enter the harvest estimate and the true-up (BR-M13.07-07, -08). Example: the ৳1,500.00 of more wages before harvest 2 of CC-26-K7Q2-0003 in BR-M13.07-07 is two rows of 25/11/2026: কালাম with one more person, full day, ৳1,200.00, and জলিল alone, half day, ৳300.00 (each Dr 5140 / Cr 2020 with the cycle's `operation_id`; totals ৳1,200.00 and ৳300.00).

BR-M07.02-10. Paid now and its change (sample numbers). On 16/12/2026 কালাম works a full day at ৳600.00, marked "এখনই দিলাম" from cash: wage bill WB-26-K7Q2-0016 Dr 5140 ৳600.00 / Cr 2020 ৳600.00 and payment WP-26-K7Q2-0003 Dr 2020 ৳600.00 / Cr 1010 ৳600.00 (each entry: debit total ৳600.00 = credit total ৳600.00). The two together leave 2020 unchanged for কালাম and move ৳600.00 from cash into wages. The manager then corrects the row to half day: both vouchers are reversed (dated 16/12/2026, BR-POST-04) and a new bill and payment of round₂(0.500 × 600.00) = ৳300.00 are posted, all in one transaction; কালাম's balance stays ৳0.00.

**5. Ledger and stock effect**

| Event | Debit | Credit | Example (totals) |
|---|---|---|---|
| Wage bill | 5140 Wages (with the cycle) | 2020 Wages payable (worker) | BR-M07.02-02: ৳1,200.00 = ৳1,200.00 |
| Wage payment | 2020 Wages payable (worker) | 1010, 1020, 1030 or another payment account | BR-M07.02-06: ৳1,500.00 = ৳1,500.00 |
| Paid now | Both of the above | Both of the above | BR-M07.02-10: ৳600.00 = ৳600.00 each |
| Edit of a posting field | Reversal of the old vouchers, then the new ones | | BR-M07.02-10 |
| Cancel | Reversal of every linked voucher (BR-M41.02-01) | | ৳1,200.00 = ৳1,200.00 |

Reversals are dated by BR-POST-04. Rows reaching the server offline with a date on or before the lock date are posted on the day after it with `posted_late` (BR-POST-08). No stock effect.

**6. Status flow** (attendance: activity `done` → `cancelled` as M41.02; vouchers: `posted` → `reversed`, Part 1)

| From | To | Who | Condition | Side effects |
|---|---|---|---|---|
| (new) | activity `done`; wage bill `posted`; payment `posted` if paid now | `agri.labor.attendance.create` (+ `agri.labor.wage.pay` for paid now) | Valid; cycle open (online) | Postings; occurrence `done` if linked (M41.02); cycle `auto_start` |
| `done` | `done` (edited) | `agri.labor.attendance.update`, or `.update_own` while the row has no voucher | `version` matches | Linked vouchers replaced if a posting field changed |
| `done` | `cancelled` | `agri.labor.attendance.reverse` | Reason | Linked wage bill and payment reversed |
| payment `posted` (not linked) | `reversed` | `agri.labor.wage.reverse` | Reason; not linked to a row | Reversal posted; balance owed rises again |

**7. Permissions** (§2.3 row "Workers, attendance, wages": Owner and Manager V C E X R, Data entry V C, Viewer V X)

| Key | Label (BN / EN) | Owner | Manager | Data entry | Viewer |
|---|---|---|---|---|---|
| `agri.labor.attendance.view` | হাজিরা দেখা / View attendance | ✓ | ✓ | ✓ | ✓ |
| `agri.labor.attendance.create` | হাজিরা লেখা / Record attendance | ✓ | ✓ | ✓ | — |
| `agri.labor.attendance.update` | হাজিরা বদল / Edit attendance | ✓ | ✓ | — | — |
| `agri.labor.attendance.update_own` | নিজের মজুরিহীন হাজিরা বদল (একই দিনে) / Edit own unpaid attendance (same day) | ✓ | ✓ | — | — |
| `agri.labor.attendance.reverse` | হাজিরা বাতিল / Cancel attendance | ✓ | ✓ | — | — |
| `agri.labor.attendance.export` | হাজিরা প্রিন্ট ও export / Print and export attendance | ✓ | ✓ | — | ✓ |
| `agri.labor.wage.view` | মজুরির হিসাব দেখা / View wages | ✓ | ✓ | ✓ | ✓ |
| `agri.labor.wage.pay` | মজুরি দেওয়া / Pay wages | ✓ | ✓ | ✓ | — |
| `agri.labor.wage.reverse` | মজুরি দেওয়া বাতিল / Reverse a wage payment | ✓ | ✓ | — | — |
| `agri.labor.wage.export` | মজুরির হিসাব প্রিন্ট ও export / Print and export wages | ✓ | ✓ | — | ✓ |

`update_own` is declared so that the generic activity rules (M41.02) work for this type; the seeded Data entry role does not get it, because §2.3 gives Data entry no E on this row, and it can only ever apply to rows without a wage. An owner may grant it in a custom role (M02.03). Paying wages is part of C on this row, so Data entry may pay [PROPOSED]. `agri.labor.wage.pay` is already the example key of Part 2b (M31.01).

**8. Messages**

| ID | Key | Bangla | English |
|---|---|---|---|
| MSG-M07.02-01 | `agri.labor.attendance.saved` | {date}-এর হাজিরা লেখা হলো: {count} জন, মোট মজুরি {amount} | Attendance for {date} saved: {count} people, wages {amount} in all |
| MSG-M07.02-02 | `agri.labor.attendance.none_present` | সবাই "আসেনি" দেখাচ্ছে। অন্তত একজনকে পুরো বা অর্ধেক দিন দিন। | Everyone shows as absent. Mark at least one person for a full or half day. |
| MSG-M07.02-03 | `agri.labor.attendance.already_recorded` | {date}-এ {name}-এর হাজিরা আগেই লেখা আছে ({where})। আবার লিখবেন? | {name} already has attendance on {date} ({where}). Record it again? |
| MSG-M07.02-04 | `agri.labor.attendance.more_than_a_day` | {date}-এ {name}-এর হাজিরা মিলিয়ে {days} দিন হচ্ছে, এক দিনের বেশি। ঠিক আছে? | {name}'s attendance on {date} adds up to {days} days, more than one day. OK? |
| MSG-M07.02-05 | `agri.labor.wage.more_than_owed` | {name}-এর বাকি {owed}। এর বেশি টাকা মজুরি হিসেবে দেওয়া যাবে না। | {name} is owed {owed}. You cannot pay more than that as wages. |
| MSG-M07.02-06 | `agri.labor.wage.paid` | {name}-কে {amount} দেওয়া হলো; বাকি রইল {owed} | {amount} paid to {name}; {owed} still owed |
| MSG-M07.02-07 | `agri.labor.wage.overpaid` | {name}-কে বাকির চেয়ে {extra} বেশি দেওয়া হয়েছে; এটা অগ্রিম হিসেবে দেখানো হচ্ছে | {name} has been paid {extra} more than owed; it is shown as an advance |
| MSG-M07.02-08 | `agri.labor.wage.reverse_confirm` | {name}-কে দেওয়া {amount} বাতিল করবেন? টাকাটা আবার বাকি হিসেবে দেখাবে। কারণ লিখুন। | Reverse the payment of {amount} to {name}? It will show as owed again. Give a reason. |
| MSG-M07.02-09 | `agri.labor.wage.linked_to_attendance` | এই টাকা হাজিরার সাথে দেওয়া হয়েছিল; বদলাতে সেই হাজিরাটি খুলুন | This payment was made with an attendance entry; open that entry to change it |
| MSG-M07.02-10 | `agri.labor.attendance.farm_work` | কোনো ফসলের নয়: এই মজুরি খামারের সাধারণ খরচে যাবে | Not for a crop: this wage goes to general farm costs |
| MSG-M07.02-11 | `agri.labor.attendance.suggest_cycle` | "{plot}"-এ এখন "{cycle}" চলছে। এই কাজ কি ওই ফসলের? | "{cycle}" is running on "{plot}". Is this work for that crop? |
| MSG-M07.02-12 | `agri.labor.wage.owed_estimate` | আনুমানিক বাকি: {count}টি এন্ট্রি এখনো পাঠানো হয়নি | Estimated amount owed: {count} entries are not sent yet |
| MSG-M07.02-13 | `agri.labor.wage.pay_day_set` | প্রতি {weekday} সকালে বাকি মজুরির কথা মনে করিয়ে দেওয়া হবে | You will be reminded of unpaid wages every {weekday} morning |
| MSG-M07.02-14 | `agri.labor.attendance.cancel_with_payment` | এই হাজিরার মজুরি ({bill}) আর সাথে দেওয়া টাকা ({paid}) দুটোই ফিরিয়ে নেওয়া হবে। টাকা সত্যিই দিয়ে থাকলে পরে "মজুরি দিন" থেকে আবার লিখুন। | Both the wage ({bill}) and the payment made with it ({paid}) will be reversed. If the money was really paid, record it again with "Pay wages". |
| MSG-M07.02-15 | `agri.labor.attendance.unpaid_row` | মজুরি ০: শুধু দিন গোনা হবে, টাকার হিসাবে কিছু যাবে না | Wage 0: only the days are counted; nothing goes into the books |
| MSG-M07.02-16 | `agri.labor.attendance.row_errors` | {count}টি সারিতে সমস্যা আছে; কোনো হাজিরা সংরক্ষণ হয়নি। লাল সারিগুলো দেখুন। | {count} rows have problems; no attendance was saved. Check the rows in red. |

Also used: MSG-M41.02-04 (replace the voucher), MSG-M41.02-02 (cancel), MSG-M41.01-05 (closed cycle), MSG-M25.03-01 (look-alike), `core.common.internet_required` (pay-day setting).

**9. Edge cases**

| Category | Case | Expected behaviour |
|---|---|---|
| Empty data | Every worker left as "আসেনি" | MSG-M07.02-02; nothing saved |
| Empty data | Contract row without an amount | `core.validation.required` on the amount |
| Duplicates | Owner and manager, offline, both enter জলিল for 15/12/2026 on CC-26-K7Q2-0007 with 2.000 days | Both saved; the second flagged `possible_duplicate` (M25.03); "এটি বাতিল করুন" cancels it and reverses its wage bill |
| Duplicates | A double tap on "সংরক্ষণ" | One op ID; the replay returns the stored result and no second wage bill (M25.03) |
| Deleting a referenced record | An offline row for কালাম arrives after his worker role was archived | Accepted (the work happened); he shows under "ছেড়ে দিয়েছে" with the amount owed until restored or paid |
| Cancellation | Cancel a row that was paid now | MSG-M07.02-14; the bill and the payment are both reversed |
| Cancellation | Cancel a row whose wage was paid separately | The bill is reversed, the payment stays, and the worker shows an advance (M41.02 edge case) |
| Concurrency | Owner and manager pay জলিল ৳600.00 online at the same moment with ৳600.00 owed | The balance is read under a row lock; the first is posted; the second sees ৳0.00 owed and gets MSG-M07.02-05 (from MS3 it is first offered as a wage advance, FR-M07.03-06, and gets MSG-M07.02-05 if the offer is declined) |
| Concurrency | The manager edits a row on the phone while the owner cancels it on the web | One wins by `version`; the other gets `VERSION_CONFLICT` or `INVALID_TRANSITION` |
| 7 days offline | 7 sheets (35 rows) and 3 payments made offline; one payment was made before the wages it covers | All applied in the order made; the early payment is flagged `overpaid` when it arrives and the later bills bring the balance back; the worker's final figure is right |
| Module disabled | `agri.labor` is switched off while a sheet is open | Online save returns `MODULE_DISABLED`; offline ops are held and sent after it is switched on (BR-M31.04-02); the pay-day job is skipped |
| Permission removed | A manager loses `agri.labor.wage.pay` while offline with an unsent payment | The op is rejected with `FORBIDDEN` and shown under Not sent on PG-A66; the owner may enter it |
| Closed period | Lock date 30/11/2026; an online row dated 28/11/2026 | `PERIOD_LOCKED` (BR-POST-07); the same row arriving from an offline phone is posted on 01/12/2026 with `posted_late`, and the activity keeps 28/11/2026 (BR-POST-08) |
| Mixed digits | Rate "৬০০", headcount "২", contract amount "৩,০০০" | 600.00, 2 and 3000.00 (BR-TXT-03) |
| Very large values | A group of 50 at ৳99,999.99 | ৳49,99,999.50 posts within the money type; headcount 51 is refused with `core.validation.max` |
| Very large values | A sheet with 300 rows | Applied in one transaction online (about 600 ledger lines); a 301st row is refused (FR-M07.02-16) |

**10. API**

```
POST /businesses/{b}/attendance                                   agri.labor.attendance.create (+ agri.labor.wage.pay for rows paid now)
→ { "occurred_on": "2026-12-15", "operation_id": "…c07", "asset_id": "…a02", "work": "মাটি তোলা",
    "paid_now_account_id": null,
    "rows": [ { "id": "0193ff…t31", "party_id": "…p11", "pay_basis": "day", "day_portion": "full", "headcount": 2,
                "rate": "600.00", "paid_now": false,
                "wage_bill": { "id": "0193ff…v31", "number": "WB-26-K7Q2-0012" } } ] }
← 201 { "rows": [ { "id": "0193ff…t31", "status": "done", "qty": "2.000", "amount": "1200.00",
                    "wage_bill_id": "0193ff…v31", "wage_payment_id": null, "flags": [], "version": 1 } ] }
← 422 VALIDATION_FAILED with "fields": { "rows.1.party_id": [ … ] } and nothing saved (FR-M07.02-16)
GET  /businesses/{b}/attendance?from=2026-12-12&to=2026-12-18&operation_id=…c07     agri.labor.attendance.view  (grid: rows by worker and day, with balances when agri.labor.wage.view is held)
PATCH /businesses/{b}/activities/{id}                             agri.labor.attendance.update or .update_own (M41.02; wage fields replace the vouchers)
POST  /businesses/{b}/activities/{id}/transition                  agri.labor.attendance.reverse
→ { "to": "cancelled", "reason": "ভুল দিনে লেখা হয়েছিল" }
← 200 { "id": "0193ff…t31", "status": "cancelled", "reversed_voucher_ids": [ "0193ff…v31" ] }
POST  /businesses/{b}/wage-payments                               agri.labor.wage.pay
→ { "id": "0193ff…v40", "number": "WP-26-K7Q2-0004", "party_id": "…p11", "voucher_date": "2026-12-18",
    "amount": "1500.00", "account_id": "…a1030", "notes": "বিকাশে" }
← 201 { "id": "0193ff…v40", "status": "posted", "owed_after": "600.00", "flags": [], "version": 1 }
POST  /businesses/{b}/vouchers/{id}/reverse                       agri.labor.wage.reverse (payments not linked to a row)
→ { "reason": "ভুল লোকের নামে লেখা হয়েছিল" }
← 202 { "id": "0193ff…v40", "status": "posted", "reversal_request": { "id": "…q01", "kind": "reverse", "status": "pending" } }
      (from MS3, when owner approval of reversals is on and the caller is not the owner: nothing is posted, FR-M13.12-15)
PATCH /businesses/{b}  { "settings": { "wage_pay_weekday": 6 } }   core.business.settings.update (owner; online only)
Errors: VALIDATION_FAILED, UNKNOWN_FIELD, VERSION_CONFLICT, INVALID_TRANSITION (closed cycle, already cancelled or reversed, payment linked to a row), PERIOD_LOCKED, FORBIDDEN, MODULE_DISABLED
```

Sync: entity `activity` (type `labour_attendance`; actions `create`, `update`, `transition`) carries the wage block and the client IDs and numbers of its vouchers; entity `voucher` adds the types `wage_bill` (made only inside an attendance op; pulled) and `wage_payment` (`create`, `reverse`); entity `party_balance` is pulled read-only (additions at the end of this part). Numbers are made on the phone as `WB-26-K7Q2-0012` (§3.0.10); the web uses `SRV0`.

**11. Audit events:** `agri.labor.attendance.created` (rows, total), `.updated` (replaced voucher IDs), `.cancelled` (reason, reversed vouchers); `agri.labor.wage.paid`, `.reversed` (reason), `.pay_day_changed`. Postings are audited by the Ledger (M13.11).

**12. AI:** No in this feature. AI entry (M36.02, Part 5) has only a hook here: the R1 beta drafts only the types of BR-M36.02-01, so words describing attendance or a wage payment, such as "জলিল আর কালাম আজ সারা দিন, ৬০০ করে", are answered `failed` with `unsupported_type` and a button to the manual form (FR-M36.02-25). Attendance sheet and wage payment drafts are candidates for a later release (OI-151).

**13. Acceptance criteria**

AC-M07.02-01. Given CC-26-K7Q2-0007 is active and জলিল's daily wage is ৳600.00, when রহিম saves a sheet for 15/12/2026 with জলিল full day and headcount 2, then one activity with `qty` 2.000 days and wage bill WB-26-K7Q2-0012 of ৳1,200.00 exist, posting Dr 5140 ৳1,200.00 with the cycle's `operation_id` / Cr 2020 ৳1,200.00 with party জলিল.

AC-M07.02-02 (negative). Given জলিল is owed ৳600.00, when the manager online records a payment of ৳1,000.00 to him, then MSG-M07.02-05 is returned and nothing is posted. From MS3 the excess of ৳400.00 is first offered as a wage advance (FR-M07.03-06), and this result applies when the offer is declined.

AC-M07.02-03. Given জলিল's wage bills of ৳1,200.00, ৳600.00 and ৳300.00, when ৳1,500.00 is paid by bKash on 18/12/2026, then the payment posts Dr 2020 ৳1,500.00 / Cr 1030 ৳1,500.00 and his balance owed becomes ৳600.00.

AC-M07.02-04 (offline). Given ৳600.00 is owed to জলিল and two phones offline each pay him ৳600.00 on 19/12/2026, when both sync, then both are posted, the second is flagged `overpaid` and `possible_duplicate`, and জলিল shows "অগ্রিম ৳৬০০.০০".

AC-M07.02-05. Given কালাম's row of 16/12/2026 for ৳600.00 paid now from cash, when the manager changes it to half day, then in one transaction the ৳600.00 bill and payment are reversed and a ৳300.00 bill and payment are posted, and কালাম's balance stays ৳0.00.

AC-M07.02-06 (negative). Given an online sheet of 3 rows in which row 2 names a worker whose party was archived, when it is saved, then MSG-M07.02-16 is shown, row 2 is marked, and none of the 3 rows is saved.

AC-M07.02-07. Given a sheet without a cycle for আমেনা, half day at ৳500.00 on 12/12/2026, when it is saved, then Dr 5140 ৳250.00 / Cr 2020 ৳250.00 is posted without `operation_id` and the wage appears under "খামারের সাধারণ খরচ" and in no cycle.

AC-M07.02-08 (negative). Given CC-26-K7Q2-0003 is completed, when a manager online saves attendance for it, then MSG-M41.01-05 is returned and nothing is saved.

AC-M07.02-09. Given the pay day is Friday and জলিল (৳2,100.00) and আমেনা (৳250.00) are owed, when 07:00 on Friday 18/12/2026 comes, then every holder of `agri.labor.wage.pay` (owner, manager, data entry) gets NTF-20 with "২ জনের মোট ৳২,৩৫০.০০" in the app and no amount on the lock screen.

---
### M07.04 · Machinery hire and cost; own machine as an asset

**M07.04 · Machinery hire and cost; own machine as an M33 asset · MS2 · Agri · M07 (`agri.labor`) · depends on M33.01, M41.02, M13.11, M04.03, M25.03, M31.07, M34.01, the MS2 party subset (M07.01), M06.01 · tables `assets` (type `machine`), `activities` (type `machine_use`), `vouchers` and `voucher_lines` (types `expense` and `income`, linked through `vouchers.activity_id`), `parties`, `party_roles` · entity types `asset/machine`, `activity/machine_use`, `voucher/expense`, `voucher/income`**

**1. Description and user story**

Farmers hire machines far more often than they own them: a tractor or power tiller for tilling, a pump for irrigation, a thresher at harvest. A farmer who owns a machine often hires it out to neighbours. This feature records both sides and the farmer's own use:

- **Own use** (নিজের কাজে): a machine in the register worked on the farm. Only the hours are logged; no money moves in MS2.
- **Hired in** (ভাড়া করা যন্ত্র): someone else's machine worked for the farm. The hire becomes a cost of the crop cycle through a linked `expense` voucher, paid now or owed to the machine's owner.
- **Hired out** (অন্যকে ভাড়া): the farmer's own machine worked for someone else. The hire becomes machine income through a linked `income` voucher, received now or due from the hirer.

Own machines and machines rented for a season are assets of type `machine` in the register (M33.01): code `MC-…`, kind, brand, model, horsepower, `rents_out`, ownership `own` or `rented_in`, purchase cost as information only (OI-64). This feature does not repeat those rules. It adds the machine list and detail (PG-A28, PG-W09), the use log, and the money side of hiring, on the activity engine of M41.02. Editing a posting field replaces the linked voucher (OI-70). Cancelling reverses it.

As a farmer, I want to note that বাবুল's tractor tilled my potato plot for 3 hours and that I still owe him part of the hire, so that the potato crop carries its tilling cost and I know what I owe. Example (sample): on 20/11/2026 রহিম records a hired tractor on CC-26-K7Q2-0007, 3 hours at ৳800.0000, ৳1,000.00 paid in cash. The cycle gets ৳2,400.00 of tilling cost and বাবুল is owed ৳1,400.00.

As a farmer who owns a power tiller, I want to record what I earn from hiring it out and how many hours it worked, so that I can see whether the machine pays for itself. Example (sample): on 05/12/2026 রহিম's tiller MC-001 tills 50 শতাংশ of মতিন's land at ৳30.0000 per শতাংশ. মতিন pays ৳1,000.00 and owes ৳500.00.

**2. Input fields** (PG-A23 machine section; PG-A28 and PG-W09 open it with the type `machine_use` filled in. The common activity fields `occurred_on`, `notes`, `files[]` and `reason` are as in M41.02. Machine assets use the M33.01 form.)

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `use_kind` | কীভাবে ব্যবহার / How used | segmented | Y | `own_use`, `hire_in`, `hire_out` (BR-M07.04-01); `hire_out` only for an own machine with `rents_out` (online); cannot be changed after saving (MSG-M07.04-10) | `own_use` when opened from an own machine; otherwise `hire_in` | — | `activities.data.use_kind` (type field) | Y |
| `asset_id` | কোন যন্ত্র / Machine | picker | `own_use`, `hire_out`: Y; `hire_in`: N | An active asset of type `machine`. `own_use`: `own` or `rented_in`. `hire_out`: `own`. `hire_in`: `rented_in` only (MSG-M07.04-14 for a rented-in machine on hire out; MSG-M07.04-05 for an own machine with `rents_out` off) | The machine the form was opened from | — | `activities.asset_id`; for `hire_out` also `vouchers.asset_id` and the income line's `asset_id` | Y |
| `party_id` | যন্ত্রের মালিক বা ভাড়াটে / Machine owner or hirer | party picker with quick add (MS2 party subset, M07.01) | `hire_in`, `hire_out`: Y (MSG-M07.04-04); `own_use`: N (the operator) | An active party of the business; the role is added on save (FR-M07.04-12) | `hire_in` with a rented-in machine: that machine's counterparty | — | `activities.party_id`; `vouchers.party_id` | Y |
| `operation_id` | কোন চক্র / Crop cycle | picker | `own_use`, `hire_in`: N (`hire_in` warns when empty, MSG-M07.04-06); `hire_out`: must be empty (MSG-M07.04-07) | A crop cycle not in a final status (online, FR-M41.01-06) | The cycle the form was opened from | — | `activities.operation_id`; `vouchers.operation_id` and the charge line's `operation_id` | Y |
| `work_kind` | কাজের ধরন / Kind of work | chips | Y | `tilling` চাষ, `irrigation` সেচ, `threshing` মাড়াই, `harvesting` ফসল কাটা, `spraying` স্প্রে, `carrying` মাল বহন, `other` অন্যান্য | From `machine_kind`: power tiller and tractor → `tilling`; pump → `irrigation`; thresher → `threshing`; harvester → `harvesting`; sprayer → `spraying`; other → `other` | — | `activities.data.work_kind` (type field); for hire it chooses the charge line's account (BR-M07.04-03) | Y |
| `work` | কী কাজ / Work done | text | N | ≤ 80 characters (Part 1 seed) | — | — | `activities.data.work` | Y |
| `qty` | কত ঘণ্টা / Hours | number, unit `hour` | Y when `own_use` or when `charge_basis` = `hour`; otherwise N | 0.001–24.000 per entry (MSG-M07.04-11) | — | — | `activities.qty`, `activities.unit_id` (`hour`) | Y |
| `charge_basis` | ভাড়া কীভাবে / Charged by | segmented | Y for `hire_in` and `hire_out` | `hour` ঘণ্টা হিসাবে, `area` জমি হিসাবে, `fixed` চুক্তিতে | `hour` | — | Unit of the charge line: `hour`, an area unit, or none (`fixed`) | Y |
| `charge_qty`, `charge_unit` | কত জমি / Area charged | number + area unit | Y when `charge_basis` = `area` | 0.001–99,999,999,999.999 (BR-NUM-03); an area unit with a factor for the business (M04.03; MSG-M04.03-03 when none) | Unit `settings.area_display_unit` | — | Charge line `qty`, `unit_id`, `factor`, `qty_base` (শতাংশ) | Y |
| `rate` | দর / Rate | rate | Y when `charge_basis` is `hour` or `area` | 0.0001–9,999,999,999.9999 (rate 14,4) per hour or per entered area unit | The last rate used with this party, basis and unit [PROPOSED] | — | Charge line `rate` | Y |
| `amount` | মোট ভাড়া / Total hire | money | Y for hire | `hour`, `area`: read only, round₂(quantity × rate) (BR-NUM-01). `fixed`: typed, 0.01–999,999,999,999.99 (BR-NUM-03). The total must be at least ৳0.01 | — | — | Charge line `amount`; `vouchers.subtotal`, `vouchers.total` | Y |
| `paid_amount` | এখন দেওয়া বা পাওয়া / Paid or received now | money | Y for hire | 0.00 ≤ paid ≤ total (MSG-M07.04-03) | The total (paid in full) [PROPOSED] | — | Payment line `amount`; `vouchers.paid_total` | Y |
| `payment_account_id` | কোথা থেকে বা কোথায় / From or into | account picker | Y when paid > 0 | An active account of subtype `cash`, `bank` or `mobile_wallet` (M13.01 chart; adding accounts is M13.02, MS3) | 1010 নগদ টাকা | — | Payment line `account_id` | Y |
| `voucher_id`, `number` | — | system | Y for hire | Client UUID (FR-ID-01); number `EX-` or `IN-` + FY + device + sequence (§3.0.10); web uses `SRV0` | Generated when the form opens | Business | `vouchers.id`, `vouchers.number` | Y |

**3. Workflow and functional requirements**

Record use (PG-A23, type `machine_use`). The form opens from PG-A28 "ব্যবহার লিখুন", from a machine's detail, from a crop cycle or from "+".

1. The user picks how the machine was used. The form shows only the fields of that kind:
   - own use: machine, cycle, work, hours;
   - hired in: owner, cycle, kind of work, charge;
   - hired out: own machine, hirer, kind of work, charge.
2. For hire, the charge section works out the total as the user types (BR-M07.04-02). It shows the account heading the amount goes to (MSG-M07.04-09) and the part still due.
3. Before saving, the phone runs the look-alike check of M25.03 (FR-M07.04-15).
4. Save (offline allowed) writes the activity and, for hire, its linked voucher with its lines, in one op. The server does all of the following in one transaction (FR-M41.02-02):
   - writes the activity;
   - writes the voucher with `activity_id`;
   - posts it (M13.11);
   - adds the party's role;
   - runs the cycle's `auto_start` transition.

Edit and cancel follow M41.02:

- A change to a posting field (hours when charged by hour, charged area, unit, rate, fixed amount, paid amount, payment account, party, kind of work, cycle, date) replaces the voucher after MSG-M41.02-04.
- The kind of use cannot change (MSG-M07.04-10).
- Cancel needs a reason and reverses the voucher.
- Data entry may change only own entries on the same Dhaka date that have no voucher, which means own-use logs only (`update_own`).

Machines (PG-A28, two tabs):

- **যন্ত্র** (machines): own and rented-in machines, with hours this month.
- **ব্যবহার** (use): the use log, newest first, with filters for machine, kind of use, cycle and dates.

A machine's detail shows its M33.01 fields, hours by month split by kind of use, hire income, the amount still due from hirers, its recent uses and its papers (M34.01). Buttons: "নতুন যন্ত্র" (M33.01 form, type `machine`) and "ব্যবহার লিখুন". The web page PG-W09 shows the same as tables with totals and export.

FR-M07.04-01. Machines shall be assets of type `machine` (M33.01) with ownership `own` or `rented_in`. This feature adds no table: a use is a `machine_use` activity, and a hire is that activity's linked voucher (BR-M41.02-04).

FR-M07.04-02. A `machine_use` activity shall have exactly one kind of use, `own_use`, `hire_in` or `hire_out`, with the field rules of BR-M07.04-01. The kind shall not change after saving (MSG-M07.04-10).

FR-M07.04-03. For hire charged by hour or by area, the total shall be round₂(quantity × rate) in the entered unit (BR-NUM-01). For hire charged by hour, the charged quantity shall be the activity's hours. For a fixed charge, the total shall be the amount typed. A total below ৳0.01 shall be refused with `VALIDATION_FAILED`.

FR-M07.04-04. An area unit without a factor for the business shall be disabled in the charge unit picker with MSG-M04.03-03. The factor shall change only the stored `qty_base` (শতাংশ), never the money (BR-M07.04-02).

FR-M07.04-05. A `hire_in` use shall create one linked `expense` voucher and post it with rule `expense.v1` [PROPOSED-G4]. The voucher shall have one `account` line (the charge) and, when something is paid, one `payment` line (BR-M07.04-04).

FR-M07.04-06. A `hire_out` use shall create one linked `income` voucher and post it with rule `income.v1` [PROPOSED-G4]. The voucher shall have one `account` line (the charge, with the machine as `asset_id`) and, when something is received, one `payment` line (BR-M07.04-05).

FR-M07.04-07. An `own_use` entry shall create no voucher and post nothing in MS2 (BR-M07.04-08).

FR-M07.04-08. The paid or received amount shall be from 0.00 to the total (MSG-M07.04-03). A payment account of subtype `cash`, `bank` or `mobile_wallet` shall be required when the amount is above 0.00. The unpaid part shall post to 2010 Payable (`hire_in`) or 1100 Receivable (`hire_out`) with the party. Paying or collecting it later is M11.02 "টাকা দিলাম" or M12.02 "টাকা পেলাম", both MS3.

FR-M07.04-09. The account of the charge line shall come from the kind of work (BR-M07.04-03). It shall be stored in `voucher_lines.account_id` and shown before saving (MSG-M07.04-09). The user does not choose it.

FR-M07.04-10. Online, an edit of a posting field shall be refused with `PERIOD_LOCKED` (`core.ledger.period_locked`) when the activity's date or the new date is on or before the lock date (BR-POST-07). A cancel is allowed, and its reversal is dated by BR-POST-04. An edit that arrives through sync is posted the day after the lock date and marked `posted_late` (BR-POST-08).

FR-M07.04-11. Online, `hire_out` shall be refused (MSG-M07.04-05) unless the machine is an active own machine with `rents_out` on. Through sync a `hire_out` on such a machine shall be accepted, because the hire really happened; the machine's `rents_out` is left unchanged.

FR-M07.04-12. On saving a hire, the party shall get the role `supplier` (`hire_in`) or `customer` (`hire_out`) if it does not have it yet. This happens in the same transaction [PROPOSED].

FR-M07.04-13. A machine's detail shall show, for a chosen period:
- hours by kind of use: the sum of `activities.qty` of its `done` `machine_use` activities;
- hire income: credits minus debits on 4030 lines with its `asset_id`;
- the amount still due from hirers: the sum of `due_total` of its `income` vouchers that are not reversed (BR-M07.04-09).

Profit by machine is M33.02 (MS3).

FR-M07.04-14. The use log shall list date, machine, kind of use, cycle, party, hours, charge and amount due, newest first, with filters and totals. PG-W09 shall export it as CSV or PDF for holders of `agri.labor.machine_use.export`. Export works online only (`core.common.internet_required`).

FR-M07.04-15. The look-alike rule of M25.03 (BR-M25.03-04) shall apply. For use with a cycle: same type, cycle, date and hours or charge total. For hire out: same type, party, date and total. A match is saved and flagged `possible_duplicate`, never refused.

FR-M07.04-16. One entry shall have at most 24.000 hours (`machine_use.max_hours_per_entry`, MSG-M07.04-11) [PROPOSED].

FR-M07.04-17. An entry dated before its cycle's `started_on` shall be saved with the warning MSG-M41.02-06. Tilling usually comes before the recorded start.

**4. Business rules**

BR-M07.04-01. Kinds of use [PROPOSED]:

| Kind | BN | Machine | Party (role added) | Crop cycle | Linked voucher | Posting rule |
|---|---|---|---|---|---|---|
| `own_use` | নিজের কাজে | Required: an own or rented-in machine in the register | Optional: who ran it | Optional | None in MS2 | — |
| `hire_in` | ভাড়া করা যন্ত্র | Optional: a rented-in machine in the register | Required: the machine's owner (`supplier`) | Optional; warning when empty | `expense` (EX) | `expense.v1` |
| `hire_out` | অন্যকে ভাড়া | Required: an own machine with `rents_out` on | Required: the hirer (`customer`) | Must be empty: the work is on someone else's land | `income` (IN) | `income.v1` |

Hiring out a machine that is itself rented in is not supported in R1 (MSG-M07.04-14). A machine rented for a whole season is entered once as `hire_in` with a fixed charge. Its daily work is then logged as `own_use` with hours only.

BR-M07.04-02. Charge examples (sample):

| Basis | Case | Charge line | Total |
|---|---|---|---|
| `hour` | বাবুল's tractor, 3 hours at ৳800.0000 | qty 3.000 `hour`, rate 800.0000 | round₂(3 × 800.0000) = ৳2,400.00 |
| `hour` | A pump, 2.75 hours at ৳333.3333 | qty 2.750 `hour`, rate 333.3333 | 2.75 × 333.3333 = 916.666575 → ৳916.67 |
| `area` | MC-001 for মতিন, 50 শতাংশ at ৳30.0000 | qty 50.000 `decimal`, factor 1.000000, `qty_base` 50.000 | round₂(50 × 30.0000) = ৳1,500.00 |
| `area` | 1.5 বিঘা at ৳1,000.0000, business factor 1 বিঘা = 33 শতাংশ (OI-05) | qty 1.500 `bigha`, factor 33.000000, `qty_base` 49.500 | round₂(1.5 × 1,000.0000) = ৳1,500.00 |
| `fixed` | A sprayer for the whole job | no qty, unit or rate | ৳350.00 as typed |

Several passes are charged as the total area: 2 passes over 40 শতাংশ is 80 শতাংশ, with "দুই চাষ" in `work`.

BR-M07.04-03. Account of the charge line [PROPOSED-G4, OI-86]:

| Kind of work | BN | Hire in: debit | Hire out: credit |
|---|---|---|---|
| `tilling` | চাষ | 5160 জমি চাষ | 4030 যন্ত্র ভাড়া আয় |
| `irrigation` | সেচ | 5130 সেচ | 4030 |
| `carrying` | মাল বহন | 5200 পরিবহন | 4030 |
| `threshing`, `harvesting`, `spraying`, `other` | মাড়াই, ফসল কাটা, স্প্রে, অন্যান্য | 5150 যন্ত্র ভাড়া | 4030 |

Reasons:
- Farmers count tilling, irrigation and transport as costs in their own right, and the crop cost report (M08.04, MS3) shows them that way. Everything else hired with a machine is machine hire.
- All the debit accounts above are production-cost accounts (BR-M13.07-06), so a hire on a cycle adds to its cost before harvest.

The account chosen is stored on the line, so a later change to this table never changes old entries (FR-M13.11-15).

BR-M07.04-04. Hire-in example (sample). On 20/11/2026 রহিম records বাবুল's tractor tilling PL-002 for CC-26-K7Q2-0007: 3 hours at ৳800.0000, ৳1,000.00 paid from 1010. This creates voucher EX-26-K7Q2-0001 (total ৳2,400.00, paid ৳1,000.00, due ৳1,400.00):

| Line | Account | Debit | Credit | Dimensions |
|---|---|---|---|---|
| 1 | 5160 জমি চাষ | 2,400.00 | | `operation_id` CC-26-K7Q2-0007; `asset_id` PL-002 (filled from the cycle, FR-M13.11-10) |
| 2 | 1010 নগদ টাকা | | 1,000.00 | — |
| 3 | 2010 দেনা | | 1,400.00 | `party_id` বাবুল |
| Total | | 2,400.00 | 2,400.00 | |

বাবুল gets the role `supplier`. The cycle's production cost rises by ৳2,400.00.

BR-M07.04-05. Hire-out example (sample). On 05/12/2026 রহিম records MC-001 tilling 50 শতাংশ of মতিন's land at ৳30.0000. মতিন pays ৳1,000.00 in cash. This creates voucher IN-26-K7Q2-0001 (total ৳1,500.00, received ৳1,000.00, due ৳500.00), with `asset_id` MC-001 and no cycle:

| Line | Account | Debit | Credit | Dimensions |
|---|---|---|---|---|
| 1 | 1010 নগদ টাকা | 1,000.00 | | — |
| 2 | 1100 পাওনা | 500.00 | | `party_id` মতিন |
| 3 | 4030 যন্ত্র ভাড়া আয় | | 1,500.00 | `asset_id` MC-001 |
| Total | | 1,500.00 | 1,500.00 | |

মতিন gets the role `customer`. The activity also logs 3.000 hours on MC-001.

BR-M07.04-06. Replace example. On 22/11/2026 রহিম corrects the hours of the hire in BR-M07.04-04 from 3 to 4; no lock date is set. Both entries below are posted in one transaction, after MSG-M41.02-04 ("৳২,৪০০.০০" → "৳৩,২০০.০০").

Reversal of EX-26-K7Q2-0001, dated 20/11/2026 (BR-POST-04):

| Account | Debit | Credit |
|---|---|---|
| 1010 নগদ টাকা | 1,000.00 | |
| 2010 দেনা (বাবুল) | 1,400.00 | |
| 5160 জমি চাষ (CC-26-K7Q2-0007) | | 2,400.00 |
| Total | 2,400.00 | 2,400.00 |

New voucher EX-26-K7Q2-0002, dated 20/11/2026 (4 hours × ৳800.0000 = ৳3,200.00, paid ৳1,000.00, due ৳2,200.00):

| Account | Debit | Credit |
|---|---|---|
| 5160 জমি চাষ (CC-26-K7Q2-0007) | 3,200.00 | |
| 1010 নগদ টাকা | | 1,000.00 |
| 2010 দেনা (বাবুল) | | 2,200.00 |
| Total | 3,200.00 | 3,200.00 |

Net effect: tilling cost +৳800.00 and owed to বাবুল +৳800.00. Cash is unchanged.

BR-M07.04-07. Cancel and lock-date examples (sample).

(a) Cancel. Suppose the hire-out of BR-M07.04-05 had been entered by mistake. The manager cancels it on 06/12/2026 with the reason "ভুল যন্ত্র বাছা হয়েছিল", with no lock date set. The reversal is dated 05/12/2026 (the original date, BR-POST-04):

| Account | Debit | Credit |
|---|---|---|
| 4030 যন্ত্র ভাড়া আয় (MC-001) | 1,500.00 | |
| 1010 নগদ টাকা | | 1,000.00 |
| 1100 পাওনা (মতিন) | | 500.00 |
| Total | 1,500.00 | 1,500.00 |

(b) Lock date. On 07/12/2026 the owner sets the lock date to 30/11/2026. On 09/12/2026:
- A manager's online attempt to change the hours of EX-26-K7Q2-0002 (dated 20/11/2026) returns `PERIOD_LOCKED`.
- If the manager instead cancels it, the reversal is dated 01/12/2026, the day after the lock date (BR-POST-04).

| Account | Debit | Credit |
|---|---|---|
| 1010 নগদ টাকা | 1,000.00 | |
| 2010 দেনা (বাবুল) | 2,200.00 | |
| 5160 জমি চাষ (CC-26-K7Q2-0007) | | 3,200.00 |
| Total | 3,200.00 | 3,200.00 |

BR-M07.04-08. Own use posts nothing in MS2 [PROPOSED, OI-87]. Reasons:
- Using one's own machine moves no money.
- An internal hire charge would create income the farm never earned.

Example (sample): on 22/11/2026 রহিম logs MC-001 "নালা কাটা" on CC-26-K7Q2-0007, 2.5 hours. The result is an activity with `qty` 2.500 `hour` and no voucher, with MSG-M07.04-08.

The machine's running costs come with M13.03 "খরচ" in MS3:
- Fuel (5180) and repairs (5190) are entered there.
- When they are for one cycle, they carry both the cycle (`operation_id`) and the machine (`asset_id`, which then overrides the fill from the cycle, FR-M13.11-10). The cost counts for the crop, and the machine's profit (M33.02) shows hire income against its own costs.

BR-M07.04-09. Machine summary example (sample). On 09/12/2026 the detail of MC-001 for 01/11/2026–09/12/2026 shows:

| Figure | Source | Value |
|---|---|---|
| Hours, own use | 22/11/2026, 2.500 h (BR-M07.04-08) | 2.500 h |
| Hours, hired out | 05/12/2026, 3.000 h (BR-M07.04-05) | 3.000 h |
| Hours, total | 2.500 + 3.000 | 5.500 h |
| Hire income | 4030 lines with `asset_id` MC-001 | ৳1,500.00 |
| Still due from hirers | `due_total` of IN-26-K7Q2-0001 | ৳500.00 (মতিন) |

The line reads "১ নভেম্বর – ৯ ডিসেম্বর: ৫.৫ ঘণ্টা চলেছে · ভাড়া আয় ৳১,৫০০.০০ · পাওনা ৳৫০০.০০" (MSG-M07.04-13).

BR-M07.04-10. Dimensions:
- A hire-in charge line carries the cycle. Its asset is filled with the cycle's plot (FR-M13.11-10), so plot profit (M33.02) includes it.
- A hire-in with no cycle but with a rented-in machine carries that machine as `asset_id`.
- A hire-out income line carries the own machine as `asset_id` and no cycle.
- Payment, payable and receivable lines carry no asset.

**5. Ledger and stock effect**

- **Hire in:** `expense.v1`. Dr the charge account of BR-M07.04-03 with the cycle; Cr the payment account for the amount paid; Cr 2010 Payable with the owner for the rest (BR-M07.04-04).
- **Hire out:** `income.v1`. Dr the payment account for the amount received; Dr 1100 Receivable with the hirer for the rest; Cr 4030 with the machine (BR-M07.04-05).
- **Own use:** nothing.
- **Edit and cancel:** these post reversals and replacements (BR-M07.04-06 and BR-M07.04-07). All examples above balance with their totals shown.

The `expense.v1` and `income.v1` rules are built in MS2 by `core.ledger` for these linked vouchers, and M13.03 reuses them in MS3 [PROPOSED-G4]. No stock moves. All posting rules wait for gate G4 (OI-04).

**6. Status flow**

Activity (`activities.status`, M41.02):

| From | To | Who | Condition | Side effects |
|---|---|---|---|---|
| (new) | `done` | `agri.labor.machine_use.create` | Valid. Online: the cycle is not closed, and the date is after the lock date if a voucher is created | Hire: voucher posted, party role added. Own use: hours logged. Cycle `auto_start` |
| `done` | `done` (edited) | `agri.labor.machine_use.update`, or `update_own` (own entry, same Dhaka date, no voucher) | `version` matches; kind of use unchanged | Voucher replaced if a posting field changed (BR-M07.04-06) |
| `done` | `cancelled` | `agri.labor.machine_use.reverse` | Reason of 10–250 characters | Linked voucher reversed (BR-M07.04-07) |

Linked voucher (`vouchers.status`): `posted` → `reversed`, only through the activity's edit or cancel. A linked voucher is never reversed on its own (PG-A47 in MS3 sends the user to the activity).

**7. Permissions** (module `agri.labor`; Part 1 §2.3 row "Machinery", with E own for data entry: correction at the end of this part)

| Key | Label (BN / EN) | Owner | Manager | Data entry | Viewer |
|---|---|---|---|---|---|
| `agri.labor.machine.view` | যন্ত্রের তালিকা দেখা / View machines | ✓ | ✓ | ✓ | ✓ |
| `agri.labor.machine.create` | নতুন যন্ত্র যোগ / Add machines | ✓ | ✓ | ✓ | — |
| `agri.labor.machine.update` | যন্ত্রের তথ্য বদল ও বন্ধ / Edit and archive machines | ✓ | ✓ | — | — |
| `agri.labor.machine.export` | যন্ত্রের তালিকা প্রিন্ট ও export / Print and export machines | ✓ | ✓ | — | ✓ |
| `agri.labor.machine_use.view` | যন্ত্রের ব্যবহার ও ভাড়া দেখা / View machine use and hire | ✓ | ✓ | ✓ | ✓ |
| `agri.labor.machine_use.create` | যন্ত্রের ব্যবহার ও ভাড়া লেখা / Record machine use and hire | ✓ | ✓ | ✓ | — |
| `agri.labor.machine_use.update` | যন্ত্রের ব্যবহার বদল / Edit machine use | ✓ | ✓ | — | — |
| `agri.labor.machine_use.update_own` | নিজের যন্ত্র-এন্ট্রি বদল (একই দিনে, টাকার হিসাব ছাড়া) / Edit own machine entries (same day, no money entry) | ✓ | ✓ | ✓ | — |
| `agri.labor.machine_use.reverse` | যন্ত্রের ব্যবহার বাতিল / Cancel machine use | ✓ | ✓ | — | — |
| `agri.labor.machine_use.export` | যন্ত্রের ব্যবহার প্রিন্ট ও export / Print and export machine use | ✓ | ✓ | — | ✓ |

Further rules:
- A linked voucher is covered by the activity's keys; the user needs no `core.ledger` key [PROPOSED].
- Quick add of a party needs only this screen's create key (BR-M07.01-04, the MS2 party subset in M07.01).
- Machines have no delete in §2.3: they are archived (M33.01).

**8. Messages**

| ID | Key | Bangla | English |
|---|---|---|---|
| MSG-M07.04-01 | `agri.labor.machine_use.hire_in_saved` | ভাড়া করা যন্ত্রের খরচ ৳{amount} লেখা হয়েছে; {party}-এর পাওনা বাকি ৳{due} | Hired machine cost ৳{amount} recorded; ৳{due} still owed to {party} |
| MSG-M07.04-02 | `agri.labor.machine_use.hire_out_saved` | যন্ত্র ভাড়ার আয় ৳{amount} লেখা হয়েছে; {party}-এর কাছে পাওনা ৳{due} | Machine hire income ৳{amount} recorded; ৳{due} still to receive from {party} |
| MSG-M07.04-03 | `agri.labor.machine_use.paid_over_total` | এখন দেওয়া বা পাওয়া টাকা ({paid}) মোট ভাড়ার ({total}) চেয়ে বেশি হতে পারে না | The amount paid or received now ({paid}) cannot be more than the total hire ({total}) |
| MSG-M07.04-04 | `agri.labor.machine_use.party_required` | কার যন্ত্র ভাড়া নিলেন বা কাকে ভাড়া দিলেন, তা বেছে নিন | Choose whose machine you hired or who hired yours |
| MSG-M07.04-05 | `agri.labor.machine_use.rents_out_off` | "{machine}" অন্যকে ভাড়া দেওয়া হয় না বলে লেখা আছে। যন্ত্রের তথ্যে "ভাড়া দেওয়া হয়" চালু করুন। | "{machine}" is marked as not rented out. Turn on "Rented out to others" in the machine details. |
| MSG-M07.04-06 | `agri.labor.machine_use.no_cycle` | কোনো ফসলের চক্র বাছা হয়নি, তাই এই খরচ কোনো ফসলের খরচে যোগ হবে না। ঠিক আছে? | No crop cycle chosen, so this cost will not be added to any crop. OK? |
| MSG-M07.04-07 | `agri.labor.machine_use.hire_out_no_cycle` | অন্যের জমিতে করা কাজ নিজের ফসলের চক্রে রাখা যায় না | Work done on someone else's land cannot be put on your own crop cycle |
| MSG-M07.04-08 | `agri.labor.machine_use.own_use_saved` | "{machine}" {hours} ঘণ্টা চলেছে বলে লেখা হলো; টাকার কোনো হিসাব হয়নি | "{machine}" logged for {hours} hours; no money entry was made |
| MSG-M07.04-09 | `agri.labor.machine_use.heading_preview` | টাকাটি "{account}" খাতে যাবে | The amount goes to "{account}" |
| MSG-M07.04-10 | `agri.labor.machine_use.use_kind_locked` | ব্যবহারের ধরন বদলানো যায় না। এই এন্ট্রি বাতিল করে নতুন করে লিখুন। | The kind of use cannot be changed. Cancel this entry and enter it again. |
| MSG-M07.04-11 | `agri.labor.machine_use.hours_over_limit` | এক এন্ট্রিতে {max} ঘণ্টার বেশি লেখা যায় না | One entry cannot have more than {max} hours |
| MSG-M07.04-12 | `agri.labor.machine.empty_list` | এখনো কোনো যন্ত্র নেই। নিজের যন্ত্র যোগ করুন; ভাড়া করা যন্ত্রের খরচ সরাসরি "ব্যবহার লিখুন" থেকে দিন। | No machines yet. Add your own machine; record a hired machine's cost directly from "Record use". |
| MSG-M07.04-13 | `agri.labor.machine.summary` | {period}: {hours} ঘণ্টা চলেছে · ভাড়া আয় ৳{income} · পাওনা ৳{due} | {period}: {hours} hours of use · hire income ৳{income} · ৳{due} to receive |
| MSG-M07.04-14 | `agri.labor.machine_use.sublet_refused` | ভাড়া করা যন্ত্র অন্যকে ভাড়া দেওয়ার হিসাব এখন রাখা যায় না | Hiring out a machine you have hired in is not supported yet |

Reused: MSG-M41.02-04 (replace voucher), MSG-M41.02-06 (before the cycle start), MSG-M41.02-08 (own edit expired), MSG-M41.01-05 (closed cycle), MSG-M41.01-06 (entry after completion), MSG-M04.03-03 (unit without a factor), the M33.01 messages (machine asset form), `core.ledger.period_locked`, `core.validation.required`, `core.common.internet_required`.

**9. Edge cases**

| Category | Case | Expected behaviour |
|---|---|---|
| Empty data | A business with no machines opens PG-A28 | MSG-M07.04-12. "ব্যবহার লিখুন" still works for a hired machine, because `hire_in` needs no registered machine |
| Empty data | Rate left empty with charge by hour | `core.validation.required` under "দর"; nothing saved |
| Duplicates | Owner and manager both record বাবুল's 3-hour tilling on CC-26-K7Q2-0007 on 20/11/2026 | The second is saved and flagged `possible_duplicate` (FR-M07.04-15); both see it; the owner cancels one, which reverses its voucher |
| Deleting a referenced record | Owner tries to remove MC-001, which has a use log | No delete for machines; archive is allowed (no active operation or schedule uses it, M33.01). The log keeps the machine; new entries cannot pick it online |
| Deleting a referenced record | The party বাবুল is archived while ৳2,200.00 is owed to him | Archiving follows the MS2 party subset (M07.01) and M10 (MS3); the machine entries keep the link and show the archived name; new entries cannot pick him online |
| Cancellation | A hire-in is cancelled after বাবুল was paid the due through M11.02 (MS3) | The reversal is posted; 2010 for বাবুল then shows a debit balance (he owes it back); the owner settles it in M11 or M13 |
| Cancellation | The user closes the form before saving | Nothing saved; the draft is kept as in M31.07 (`form_drafts`) |
| Concurrency | The owner cancels EX-26-K7Q2-0002's activity on the web while the manager changes its hours on the phone | One wins by `version`; the other gets `VERSION_CONFLICT` or `INVALID_TRANSITION`, held for the user (M25.02) |
| 7 days offline | সেলিম, offline 01/12–08/12/2026, records on 03/12/2026 a hired thresher for CC-26-K7Q2-0003 (4 h × ৳500.0000 = ৳2,000.00, unpaid). The cycle was completed on 05/12/2026 | Accepted and flagged `closed_operation` (FR-M41.01-06, MSG-M41.01-06). EX posted: Dr 5150 ৳2,000.00 (CC-26-K7Q2-0003) / Cr 2010 ৳2,000.00 (বাবুল); totals ৳2,000.00 each. The cost stays as cycle expense and is not moved by any true-up (OI-72) |
| 7 days offline | A phone offline makes EX-26-K7Q2-0003 to -0008 on six days | Numbers come from the phone's own series (§3.0.10); no clash with other phones; every op posts on sync in order |
| Module disabled | `agri.labor` switched off | Machines, PG-A28 and the type `machine_use` disappear (M33.01 edge case). Posted vouchers stay in the ledger and its reports. Edit and cancel return `MODULE_DISABLED` until it is on again |
| Permission removed | A data-entry user tries to change a hire-in entered today | Refused with MSG-M41.02-08: `update_own` excludes entries with a voucher |
| Permission removed | A data-entry user's offline hire arrives after the user lost `agri.labor.machine_use.create` | Op rejected with `FORBIDDEN`; listed on PG-A66 for the maker (M25.02); nothing posted |
| Closed period | Lock date 30/11/2026: hours of the 20/11/2026 hire changed online | `PERIOD_LOCKED` (`core.ledger.period_locked`); cancel is allowed and its reversal is dated 01/12/2026 (BR-M07.04-07) |
| Closed period | A hire dated 28/11/2026 made offline arrives after the lock date 30/11/2026 was set | Posted on 01/12/2026, `posted_late` (BR-POST-08); the activity keeps 28/11/2026 |
| Mixed digits | Hours "৩.৫", rate "৮০০", paid "১,০০০" | 3.500 h, 800.0000, ৳1,000.00; total ৳2,800.00 |
| Very large values | Rate ৳9,999,999,999.9999 × 200.000 শতাংশ (charged by area) | round₂ = ৳1,999,999,999,999.98, above ৳999,999,999,999.99: `VALIDATION_FAILED` (BR-NUM-03). An hourly charge cannot pass the limit, because 24 hours is the cap per entry |
| Very large values | 25 hours typed in one entry | MSG-M07.04-11; split into two entries |
| Very large values | 5,000 use entries in a year | Use log paginated (50 a page on the web, virtualized on the phone); machine summaries use indexed sums |

**10. API**

```
GET  /businesses/{b}/assets?type=machine&status=active                                   agri.labor.machine.view
POST /businesses/{b}/assets   (asset_type "machine"; M33.01)                             agri.labor.machine.create
GET  /businesses/{b}/assets/{asset_id}/machine-summary?from=2026-11-01&to=2026-12-09           agri.labor.machine.view
← 200 { "asset_id": "0193fb…m01", "code": "MC-001",
        "hours": { "own_use": "2.500", "hire_out": "3.000", "hire_in": "0.000", "total": "5.500" },
        "hire_income": "1500.00", "due_from_hirers": "500.00", "entries": 2 }
GET  /businesses/{b}/activities?type=machine_use&asset_id=…m01&use_kind=hire_out&from=…&to=…   agri.labor.machine_use.view
POST /businesses/{b}/activities                                                          agri.labor.machine_use.create
→ { "id": "0193fc…u11", "activity_type": "machine_use", "operation_id": "…c07", "asset_id": null,
    "party_id": "…p61", "occurred_on": "2026-11-20", "qty": "3.000", "unit_id": "…hour",
    "data": { "use_kind": "hire_in", "work_kind": "tilling", "work": "দুই চাষ" },
    "charge": { "voucher_id": "0193fc…v31", "number": "EX-26-K7Q2-0001", "charge_basis": "hour",
                "rate": "800.0000", "paid_amount": "1000.00", "payment_account_id": "…a1010" } }
← 201 { "id": "0193fc…u11", "status": "done", "flags": [], "version": 1,
        "linked_voucher": { "id": "0193fc…v31", "type": "expense", "number": "EX-26-K7Q2-0001",
                            "total": "2400.00", "paid_total": "1000.00", "due_total": "1400.00",
                            "account": "5160", "ledger_entry_id": "0193fc…e77" } }
PATCH /businesses/{b}/activities/{id}      update or update_own (with "version"); a posting field replaces the voucher;
                                           the reply names the reversed and the new voucher. The "charge" of a
                                           replacement carries a new "voucher_id" and "number"
POST  /businesses/{b}/activities/{id}/transition                                         agri.labor.machine_use.reverse
→ { "to": "cancelled", "reason": "ভুল যন্ত্র বাছা হয়েছিল" }
← 200 { "id": "0193fd…u14", "status": "cancelled", "reversed_voucher_ids": [ "0193fd…v35" ] }
GET  /businesses/{b}/activities/export?type=machine_use&from=…&to=…&format=csv|pdf        agri.labor.machine_use.export (online)
Errors: VALIDATION_FAILED (MSG-M07.04-03, -04, -05, -07, -10, -11, -14; unit without factor), UNKNOWN_FIELD,
        VERSION_CONFLICT, INVALID_TRANSITION (closed cycle, already cancelled), PERIOD_LOCKED, FORBIDDEN, MODULE_DISABLED
```

Sync: the `activity` entity carries the `charge` object in its `create` and `update` ops. The linked voucher is never pushed on its own. It is pulled as the entity `voucher` (types `expense` and `income` linked to `machine_use`) for holders of `agri.labor.machine_use.view` (addition to the M25.05 list at the end of this part).

**11. Audit events:**
- The activity events of M41.02 (`core.operation.activity.created`, `.updated`, `.cancelled`) carry `use_kind` and the linked voucher IDs.
- The linked voucher writes `agri.labor.machine_hire.posted` and `agri.labor.machine_hire.reversed` (voucher ID, type, total, paid, due, `ledger_entry_id`, reason).
- Machines use `core.asset.asset.*` (M33.01).
- Exports write `agri.labor.machine_use.exported` (filters and row count, no amounts).

**12. AI:** No in this feature. AI entry (M36.02, Part 5) has only a hook here: the R1 beta drafts only the types of BR-M36.02-01, so words describing a machine use, such as "বাবুলের ট্রাক্টরে ৩ ঘণ্টা চাষ, ১০০০ দিলাম", are answered `failed` with `unsupported_type` and a button to the manual form (FR-M36.02-25). Machine use drafts are candidates for a later release (OI-151).

**13. Acceptance criteria**

AC-M07.04-01. Given CC-26-K7Q2-0007 is active and বাবুল has no role yet, when রহিম saves a `hire_in` of 3 hours tilling at ৳800.0000 on 20/11/2026 with ৳1,000.00 paid from 1010, then all of the following commit in one transaction:
- EX-26-K7Q2-0001 is posted with total ৳2,400.00 and `activity_id` set;
- its ledger entry is Dr 5160 ৳2,400.00 (`operation_id` CC-26-K7Q2-0007, `asset_id` PL-002) / Cr 1010 ৳1,000.00, Cr 2010 ৳1,400.00 (বাবুল);
- বাবুল has the role `supplier`.

AC-M07.04-02. Given MC-001 is own with `rents_out` on, when রহিম saves a `hire_out` to মতিন of 50 শতাংশ at ৳30.0000 on 05/12/2026 with ৳1,000.00 received, then:
- IN-26-K7Q2-0001 posts Dr 1010 ৳1,000.00, Dr 1100 ৳500.00 (মতিন) / Cr 4030 ৳1,500.00 (`asset_id` MC-001);
- MC-001's summary shows hire income ৳1,500.00 and ৳500.00 due.

AC-M07.04-03 (negative). Given MC-001 has `rents_out` off, when a manager saves a `hire_out` on it online, then MSG-M07.04-05 is returned and nothing is saved.

AC-M07.04-04 (negative). Given a `hire_in` with total ৳2,400.00, when ৳2,500.00 is entered as paid, then MSG-M07.04-03 is shown and the form cannot be saved.

AC-M07.04-05. Given MC-001, when রহিম logs `own_use` of 2.5 hours on CC-26-K7Q2-0007 on 22/11/2026, then:
- the activity has `qty` 2.500 `hour`;
- no voucher or ledger entry exists for it;
- MC-001's own-use hours for November 2026 rise by 2.500.

AC-M07.04-06. Given EX-26-K7Q2-0001 from AC-M07.04-01, when the hours are changed to 4 on 22/11/2026 with no lock date, then:
- the reversal (dated 20/11/2026) and EX-26-K7Q2-0002 (৳3,200.00, due ৳2,200.00) are posted in one transaction;
- the cycle's tilling cost is ৳3,200.00.

AC-M07.04-07 (negative). Given lock date 30/11/2026, when a manager changes the hours of the 20/11/2026 hire online, then `PERIOD_LOCKED` is returned and nothing changes. When the manager cancels it instead, its reversal is dated 01/12/2026.

AC-M07.04-08 (offline). Given CC-26-K7Q2-0003 was completed on 05/12/2026, when a phone that was offline syncs a `hire_in` dated 03/12/2026 for that cycle, then:
- the activity and its voucher are accepted and flagged `closed_operation`;
- Dr 5150 ৳2,000.00 / Cr 2010 ৳2,000.00 is posted with the cycle's `operation_id`;
- no true-up moves that cost.

AC-M07.04-09 (concurrency). Given the owner and the manager each record বাবুল's 3-hour tilling on CC-26-K7Q2-0007 for 20/11/2026 on two phones, when both sync, then both are saved, and the second activity and its voucher are flagged `possible_duplicate` and shown to both users.

---
## 3.22 M08 · Harvest (`agri.harvest`) — MS2 part

| Item | Value |
|---|---|
| Release and milestone | R1 · MS2 (M08.01, M08.03). M08.02 (lots), M08.04 (yield and crop-wise cost) and M08.05 (other use of crop: own use, seed kept, landlord's share, donation, spoilage) are MS3 (Part 4). |
| Actors | Owner, Manager, Data entry (records harvests), Viewer; System (`CostingService`, `StockService`, the operation engine) |
| Depends on | M06.01 (crop cycles and their status), M41.01 (operation engine, closed-operation rule), M05.03 (borga share terms), M09.01 and M09.02 (stores, `StockService`), M13.07 (`CostingService`), M13.11 (posting), M04.02 and M04.03 (items, units), M25.03 (look-alike check), M34.01 (photos) |
| Tables | `vouchers` and `voucher_lines` (type `harvest`), `stock_movements`, `stock_balances`, `item_costs`, `stock_locations` (read), `operations` (read and automatic transition), `attachments` |
| Switch off | The owner may switch `agri.harvest` off (M31.03; default on). It needs `agri.crop_cycle` and `core.inventory` on. When it is off, PG-A29 and the harvest tab disappear; posted harvests, their stock and the cost already moved stay; cycles can still be completed from `agri.crop_cycle` (M13.07 edge cases). |

Module rules that apply to every feature here (MOD M08): one crop cycle can have several harvests; every harvest raises stock through `StockService` (`harvest_in`) and moves an estimated share of the cycle's cost into produce stock (M13.07), which becomes final when the cycle is completed; a harvest is never edited, it is corrected by a reversal and a new entry; when produce goes down for any reason other than a sale, a stock-out entry with a reason is needed: in MS2 that is a M09.02 damage or adjust-out (weight lost while paddy dries is an adjust-out with the reason "শুকানোর ঘাটতি" [PROPOSED, OI-89]), and own use, seed kept, landlord's share and donation get their own entries with M08.05 in MS3. In MS2 harvests raise stock without lots; lots attach to harvest lines with M08.02 in MS3 [PROPOSED, OI-09] (correction listed at the end of this part).

### M08.01 · Harvest entry, grade and quality

**M08.01 · Harvest entry, grade and quality · MS2 · Agri · M08 (`agri.harvest`) · depends on M06.01, M41.01, M05.03, M09.02, M13.07, M13.11, M25.03, M34.01 · tables `vouchers`, `voucher_lines`, `stock_movements`, `stock_balances`, `item_costs`, `operations`, `attachments` · entity type `voucher/harvest`**

**1. Description and user story**

A harvest entry records crop taken from one crop cycle on one date: the main crop and any by-products (for example খড়), how much of each, which store each went to (M08.03), and the grade and moisture of the crop. Saving it raises stock (`harvest_in`), moves an estimated share of the cycle's cost into produce stock (BR-M13.07-07) and, the first time, moves the cycle to `harvesting`. A cycle can have many harvests: paddy cut in two goes, potatoes dug over several days. The value at harvest is an estimate that becomes final when the cycle is completed (BR-M13.07-08). On a borga plot the screen shows how much of the main crop is the landlord's share; giving it is recorded with M08.05 in MS3.

As a farmer, I want to write down at the threshing floor how many মণ of paddy I got and where I kept it so that my stock and my cost per মণ are right. Example (sample): on 20/11/2026 রহিম records 40 মণ ব্রি ধান ৪৯ from CC-26-K7Q2-0003 "আমন ২০২৬ – উত্তরের জমি", grade "ভালো", moisture 14.0%, kept at "বাড়ি".

As a manager, I want to see every harvest of a cycle with its quantity and value so that I know what we have and what each মণ cost.

As a data-entry worker, I want to enter the harvest on the phone in the field without internet so that nothing is forgotten by evening.

**2. Input fields** (PG-A29; header type fields `grade` and `moisture_pct` from Part 1 §5.6 through M31.07)

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `operation_id` | কোন চক্রের ফসল / Crop cycle | picker | Y | A crop cycle of the business, not deleted; online: status `planned`, `active` or `harvesting` (FR-M08.01-07) | The cycle the form was opened from; else the user's last cycle in `harvesting` | — | `vouchers.operation_id` | Y |
| `voucher_date` | কবে তোলা / Harvest date | date | Y | Not in the future (BR-DATE-01); before the cycle's `started_on` only after MSG-M41.02-06 | Today | — | `vouchers.voucher_date` | Y |
| `asset_id` | জমি / Plot | read-only | — | Copied by the server from the cycle | The cycle's plot | — | `vouchers.asset_id` | Y |
| `grade` | মান / Grade | select | N | `a` ভালো, `b` মাঝারি, `c` নিম্ন (Part 1 §5.6) | — | — | `vouchers.meta.grade` | Y |
| `moisture_pct` | আর্দ্রতা (%) / Moisture (%) | number | N | 0.0–100.0, one decimal | — | — | `vouchers.meta.moisture_pct` | Y |
| `lines[].item_id` | কী ফসল / Crop | picker | Y | Main crop: the cycle's item, or one of its varieties when the cycle's item is a `crop`; by-product: another active stocked item of type `crop` or `crop_variety` that is not the cycle's crop, its parent or a variety of the same crop (BR-M08.01-03) | Line 1: the cycle's item | One line per item and store (MSG-M08.01-04) | `voucher_lines.item_id`; `voucher_lines.line_role` (new, set by the server) | Y |
| `lines[].qty`, `lines[].unit_id` | পরিমাণ / Quantity | quantity + unit | Y | 0.001–99,999,999,999.999 (BR-NUM-03); a unit of the item's dimension with a known factor (BR-UNIT-01) | The business's `crop_display_unit` (মণ) | — | `voucher_lines.qty`, `unit_id`, `factor`, `qty_base` (BR-NUM-02) | Y |
| `lines[].stock_location_id` | কোথায় রাখলেন / Kept at | picker | Y | Active store of the business (M08.03) | Default store rule (M08.03) | — | `voucher_lines.stock_location_id` | Y |
| `notes` | নোট / Note | string | N | ≤ 500 characters | — | — | `vouchers.notes` | Y |
| `files[]` | ছবি / Photos | camera or gallery | N | 0–5 photos (M34.01) | — | — | `attachments` (`owner_type` `voucher`) | Y |
| `reason` | বাতিলের কারণ / Reason | string | Y on reverse and correct | 10–250 characters | — | — | `vouchers.reversal_reason` | Y |

The request carries no amount and no rate. The server sets `voucher_lines.amount`, `voucher_lines.rate` (per entered unit, round₄(amount ÷ qty)) and `vouchers.total` (FR-M08.01-08).

**3. Workflow and functional requirements**

Create:

1. The user opens PG-A29 from the cycle detail (PG-A22, button "ফসল তোলা"), the app menu or the stock list. Cycle, date and the default store are prefilled; the cycle picker lists `harvesting` and `active` cycles first, then `planned`.
2. Line 1 is the cycle's crop in the display unit. "আরও যোগ" adds a line: the same crop into another store, or a by-product.
3. On a cycle whose plot is held on borga, a note under the main crop shows the landlord's share of the quantity entered (MSG-M08.01-02, BR-M08.01-06).
4. Users whose phone holds the cycle's ledger lines see the estimated value of the main crop, marked "আনুমানিক", with MSG-M13.07-01 (FR-M08.01-09). Others see quantities only until the server answers.
5. Before saving, the phone runs the look-alike check of M25.03 (same type, same cycle, same date, same total quantity; MSG-M25.03-01) and the over-plan check (MSG-M08.01-03, BR-M08.01-08).
6. Save (offline allowed) writes the voucher, its lines, its photos and one sync op. The server applies, in one transaction: lock the cycle row (`FOR UPDATE`); validate; the automatic transition to `harvesting` (FR-M08.01-06); the estimate (`CostingService::harvestEstimate`); line amounts; stock movements (`StockService::move`, `harvest_in`); the entry (M13.11, posting rule `harvest.v1`). The response carries the number (HV, §3.0.10), the amounts and the cycle's new status.

Reverse ("বাতিল", Owner and Manager): a reason is required; the reversal is dated by BR-POST-04; stock leaves at the original unit cost (BR-M13.07-10); online, a reversal that would make a store balance negative is refused (BR-POST-06). The cycle's status does not change.

Correct ("ঠিক করুন", Owner and Manager): opens PG-A29 filled with the old entry; on save the old harvest is reversed and the new one is posted in one transaction (web: one call; phone: a reverse op and a create op that depends on it). The new voucher keeps `ref_voucher_id` = the old one.

FR-M08.01-01. A harvest shall be a voucher of type `harvest` tagged with one crop cycle (`vouchers.operation_id`) and the cycle's plot (`vouchers.asset_id`, copied by the server), with 1 to `ledger.max_lines_per_entry` item lines.

FR-M08.01-02. The server shall mark each line `main` or `by_product` in `voucher_lines.line_role` by BR-M08.01-03, at posting time, and never change it afterwards.

FR-M08.01-03. The main-crop lines together shall be valued at `CostingService::harvestEstimate` for the sum of their base quantities (BR-M13.07-07), split over the lines in proportion to quantity, the last main-crop line taking the rounding remainder (BR-M08.01-02); by-product lines shall be valued at ৳0.00 (FR-M13.07-09, OI-63).

FR-M08.01-04. If the cost not yet moved (C − M of BR-M13.07-07) is zero or negative, the estimate shall be ৳0.00 (BR-M08.01-05) [PROPOSED-G4].

FR-M08.01-05. Each line shall move stock in through `StockService` with movement type `harvest_in`, into its store, with `total_cost` equal to the line amount; the voucher, movements, entry and the cycle's transition shall commit in one transaction (BR-POST-01).

FR-M08.01-06. The first harvest of a cycle in `planned` or `active` shall move it to `harvesting` in the same transaction (a `planned` cycle passes through `active`, with `started_on` set as M06.01 states); these automatic transitions need no transition key beyond `agri.harvest.harvest.create` [PROPOSED].

FR-M08.01-07. Online, a harvest for a cycle in `completed` or `abandoned` shall be refused with MSG-M41.01-05. Through sync it shall be accepted and flagged `closed_operation` (FR-M41.01-06); its main-crop lines shall be valued at ৳0.00 and the owner shown MSG-M08.01-10 [PROPOSED, OI-88].

FR-M08.01-08. Amounts shall be computed only by the server (FR-M13.07-14); a harvest request containing `amount`, `rate` or `total` shall be refused with `VALIDATION_FAILED` (rule `server_computed`).

FR-M08.01-09. The phone shall compute the same estimate locally only when it holds the cycle's ledger lines (users with `core.ledger.ledger.view`): C from the production-cost lines (FR-M13.07-05), M = credit − debit on 5900 with the cycle's `operation_id`, H from the main-crop harvest lines it holds. The server's value replaces it when the op result arrives.

FR-M08.01-10. A harvest shall not be edited. It shall be corrected by a reversal, or by "ঠিক করুন" (reversal and new harvest in one transaction, the new one carrying `ref_voucher_id`); both need `agri.harvest.harvest.reverse`, and "ঠিক করুন" also `agri.harvest.harvest.create`.

FR-M08.01-11. An online correction shall check stock on the net change per item and store of the reversal and the new harvest together, so a correction that does not reduce a store's quantity is never refused for lack of stock (BR-M08.01-07). From MS3, when stock is held per lot, the check is on the net change per lot and store, and the correction keeps the lots (FR-M08.02-07).

FR-M08.01-12. Online, reversing or correcting a harvest of a cycle in `completed` or `abandoned` shall be refused with MSG-M08.01-11 (reopen first, M06.01); through sync it shall be accepted and flagged `closed_operation`.

FR-M08.01-13. While a cycle has a harvest that is not reversed, the server shall refuse a change of the cycle's crop (`operations.item_id`) with MSG-M08.01-12, because main-crop lines are decided by it.

FR-M08.01-14. On a borga cycle, the harvest form, the harvest detail and the cycle's harvest tab shall show the landlord's share due by BR-M05.03-05, using the share terms the cycle holds (`share_pct`, `share_applies_to`; M05.03); the harvest form shows round₃(h × s ÷ 100) for this harvest only. It shall post nothing (BR-M08.01-06).

FR-M08.01-15. When the cycle has `planned_qty` and the main-crop quantity harvested including this harvest would exceed `planned_qty` × `harvest.over_plan_warning_pct` ÷ 100, the app shall show MSG-M08.01-03 before saving; the server does not refuse.

FR-M08.01-16. The cycle's harvest tab (PG-A22) and PG-W10 shall list harvests newest first: date, number, item, quantity in the display unit, store, grade, moisture, value and status; reversed harvests struck through; totals per item of non-reversed lines. The cycle summary's "harvested quantity" shall be Σ `qty_base` of non-reversed `main` lines.

FR-M08.01-17. Grade and moisture shall be descriptive only (no effect on quantity or value; drying loss is a later stock-out, OI-89) and shall describe the whole harvest; when a farmer sorts crop into grades, each grade is entered as its own harvest [PROPOSED, OI-90]. From MS3 one lot is made per item of the harvest, and lines of the same item into several stores share it (FR-M08.02-01); the lot copies them (M08.02).

**4. Business rules**

BR-M08.01-01. Harvest 1 (sample, matches BR-M13.07-07): HV-26-K7Q2-0001, 20/11/2026, cycle CC-26-K7Q2-0003 (planned 2,400.000 kg; cost to date C = ৳36,000.00; M = 0.00; H = 0.000), status `active`.

| Line | Item | Role | Entered | Factor | Base qty | Store | Amount | Rate (per entered unit) |
|---|---|---|---|---|---|---|---|---|
| 1 | ব্রি ধান ৪৯ | main | 40 মণ | 40.000000 | 1,600.000 kg | বাড়ি | round₂(36,000.00 × 1,600 ÷ max(2,400 − 0, 1,600)) = ৳24,000.00 | ৳600.0000 / মণ (15.0000 / kg) |
| | | | | | | | **Total ৳24,000.00** | |

Header: grade `a`, moisture 14.0. The cycle becomes `harvesting` in the same transaction.

BR-M08.01-02. Harvest 2 with a split and a by-product (sample): HV-26-K7Q2-0003, 28/11/2026, same cycle; C = ৳37,500.00, M = ৳24,000.00, H = 1,600.000 kg. Main-crop base quantity h = 600 + 300 = 900.000 kg; estimate = round₂(13,500.00 × 900 ÷ max(2,400 − 1,600, 900)) = ৳13,500.00 (BR-M13.07-07).

| Line | Item | Role | Entered | Base qty | Store | Amount |
|---|---|---|---|---|---|---|
| 1 | ব্রি ধান ৪৯ | main | 15 মণ | 600.000 kg | বাড়ি | round₂(13,500.00 × 600 ÷ 900) = ৳9,000.00 |
| 2 | ব্রি ধান ৪৯ | main | 7.5 মণ | 300.000 kg | হাটের গুদাম | remainder 13,500.00 − 9,000.00 = ৳4,500.00 |
| 3 | খড় (item of type `crop` created by the owner, base unit kg) | by_product | 1,500 কেজি | 1,500.000 kg | বাড়ি | ৳0.00 (MSG-M13.07-05) |
| | | | | | **Total** | **৳13,500.00** |

Rounding remainder (generic sample): an estimate of ৳10,000.00 over three main-crop lines of 100 kg each gives ৳3,333.33, ৳3,333.33 and ৳3,333.34.

BR-M08.01-03. Line roles [PROPOSED]. With the cycle's item X: an item equal to X, or (when X is a `crop`) a variety whose `parent_id` is X, is `main`. Any other active stocked item of type `crop` or `crop_variety` is `by_product`, except a sibling variety of X (same parent) or X's parent crop, which is refused with MSG-M08.01-05: a different variety is a wrong cycle setting, not a by-product. Example: the cycle's item is ব্রি ধান ৪৯; a line of ব্রি ধান ২৮ is refused; a line of খড় is `by_product`.

BR-M08.01-04. Value shown before sending (sample): if ৳1,500.00 of wages had been posted on the web for CC-26-K7Q2-0003 before harvest 1 reached the server, the server would value it at round₂(37,500.00 × 1,600 ÷ 2,400) = ৳25,000.00, and the phone's ৳24,000.00 "আনুমানিক" would be replaced by ৳25,000.00. The server's value always wins.

BR-M08.01-05. Nothing to move (sample): a cycle with no cost recorded yet (in MS2 only wages and machine hire post costs) has C − M = 0.00. Its harvest is valued at ৳0.00, all its lines are zero, so no ledger entry is written (FR-M13.11-05) and stock comes in at unit cost 0.0000; the phone shows MSG-M08.01-09. Costs recorded later stay on the cycle until completion, when the true-up moves the share still in stock (BR-M13.07-08). The same applies when C − M is negative, for example after a cost of the cycle was reversed.

BR-M08.01-06. Landlord's share (sample): cycle CC-26-K7Q2-0005 "আমন ২০২৬ – নদীর ধারের জমি", বিনা ধান ৭, on PL-003 held on borga from হাসান আলী with a 50% share. Harvest HV-26-K7Q2-0002 of 25/11/2026: 30 মণ (1,200.000 kg) of paddy and 900.000 kg of খড় (by-product, zero cost). Share due = round₃(1,200.000 × 50 ÷ 100) = 600.000 kg, shown as "জমির মালিক হাসান আলী-র ভাগ ৫০%: ১৫ মণ". All 1,200.000 kg of paddy come into stock and are valued by the estimate; with `share_applies_to` = `main_only` the share is computed on main-crop lines only; giving it (stock-out `landlord_share_out`, Dr 5175) is recorded with M08.05 in MS3 [PROPOSED].

BR-M08.01-07. Correction (sample): HV-26-K7Q2-0003 was saved with moisture 41.0 instead of 14.0. On 29/11/2026, with no lock date yet, সেলিম uses "ঠিক করুন" on the web: the reversal is dated 28/11/2026 (the original date, BR-POST-04) and the new harvest HV-26-SRV0-0001 is dated 28/11/2026 with `ref_voucher_id` = HV-26-K7Q2-0003. After the reversal M = ৳24,000.00 and H = 1,600.000 kg again, so the new estimate is again ৳13,500.00 (split ৳9,000.00 and ৳4,500.00). The net stock change per item and store is zero, so the correction is allowed even if some of that paddy has been moved since (FR-M08.01-11).

BR-M08.01-08. Over-plan warning (sample): for CC-26-K7Q2-0003 (planned 2,400.000 kg), a user types 1,600 with unit মণ instead of কেজি: 64,000.000 kg, 2,666.67% of the plan, above `harvest.over_plan_warning_pct` 150. MSG-M08.01-03 shows "৬৪,০০০ কেজি (১,৬০০ মণ)" against "২,৪০০ কেজি (৬০ মণ)"; the user fixes the unit or confirms.

BR-M08.01-09. Harvest after completion (sample): CC-26-K7Q2-0003 was completed on 05/12/2026 with the true-up of ৳408.00 (BR-M13.07-08). On 06/12/2026 রহিম's phone, offline since 03/12/2026, sends harvest HV-26-K7Q2-0004 dated 04/12/2026: 2 মণ (80.000 kg) ব্রি ধান ৪৯ into "বাড়ি". It is accepted, flagged `closed_operation`, valued at ৳0.00 (no ledger entry; movement at unit cost 0.0000) and the owner sees MSG-M08.01-10. If the owner reopens the cycle (the true-up of ৳408.00 is reversed, FR-M13.07-08) and completes it again with no other change, the new true-up is R = 38,100.00 − 37,500.00 = ৳600.00, Q = 1,780.000 kg, H_total = 2,580.000 kg: round₂(600.00 × 1,780 ÷ 2,580) = ৳413.95, and ৳186.05 stays on the cycle as expense [PROPOSED, OI-88].

BR-M08.01-10. Reversal date (sample): the lock date is set to 30/11/2026. On 08/12/2026 the manager moves the 1,200.000 kg বিনা ধান ৭ back from "বাড়ি" to "মাঠ" (M09.02), then reverses HV-26-K7Q2-0002 (25/11/2026; CC-26-K7Q2-0005 still `harvesting`): the reversal is dated 01/12/2026, the day after the lock date (BR-POST-04). Without the move back it is refused with `INSUFFICIENT_STOCK` (0.000 < 1,200.000 kg in "মাঠ").

**5. Ledger and stock effect**

Harvest 1 (BR-M08.01-01), posting rule `harvest.v1` [PROPOSED-G4]; lines of the same account and dimensions are summed:

| Account | Debit | Credit | Dimensions |
|---|---|---|---|
| 1210 ফসল মজুদ / Produce stock | 24,000.00 | | `operation_id` CC-26-K7Q2-0003, `asset_id` PL-001 |
| 5900 ফসলের খরচ মজুদে গেল / Crop cost moved to stock | | 24,000.00 | `operation_id` CC-26-K7Q2-0003, `asset_id` PL-001 |
| **Total** | **24,000.00** | **24,000.00** | |

Harvest 2 (BR-M08.01-02):

| Account | Debit | Credit | Dimensions |
|---|---|---|---|
| 1210 ফসল মজুদ / Produce stock | 13,500.00 | | `operation_id` CC-26-K7Q2-0003, `asset_id` PL-001 |
| 5900 ফসলের খরচ মজুদে গেল / Crop cost moved to stock | | 13,500.00 | `operation_id` CC-26-K7Q2-0003, `asset_id` PL-001 |
| **Total** | **13,500.00** | **13,500.00** | |

Stock movements of harvest 2:

| Item | Store | movement_type | qty_base | unit_cost | total_cost |
|---|---|---|---|---|---|
| ব্রি ধান ৪৯ | বাড়ি | `harvest_in` | +600.000 | 15.0000 | 9,000.00 |
| ব্রি ধান ৪৯ | হাটের গুদাম | `harvest_in` | +300.000 | 15.0000 | 4,500.00 |
| খড় | বাড়ি | `harvest_in` | +1,500.000 | 0.0000 | 0.00 |

Correction of BR-M08.01-07: the reversal of HV-26-K7Q2-0003 (dated 28/11/2026) is Dr 5900 ৳13,500.00 / Cr 1210 ৳13,500.00, totals ৳13,500.00 each, with movements −600.000, −300.000 and −1,500.000 kg at the original unit costs; the new HV-26-SRV0-0001 posts Dr 1210 ৳13,500.00 / Cr 5900 ৳13,500.00, totals ৳13,500.00 each, with the same three `harvest_in` movements. Net effect on the ledger and on stock: zero.

Re-completion true-up of BR-M08.01-09 (posted by M13.07, source type `cost_allocation`): Dr 1210 ৳413.95 / Cr 5900 ৳413.95, both with `operation_id` CC-26-K7Q2-0003; totals ৳413.95 each.

A harvest of by-products only, or one valued at ৳0.00 (BR-M08.01-05, -09), writes movements and no entry.

**6. Status flow**

Harvest voucher (`vouchers.status`):

| From | To | Who | Condition | Side effects |
|---|---|---|---|---|
| (new) | `posted` | `agri.harvest.harvest.create` | Valid; online: cycle not closed, date after the lock date | Movements, entry, cycle transition (FR-M08.01-06) |
| `posted` | `reversed` | `agri.harvest.harvest.reverse` | Reason; online: cycle not closed and stock not made negative | Reversal entry and movements; cycle status unchanged |
| `posted` | `reversed` + new `posted` | `.reverse` and `.create` | As above, stock checked on the net change | One transaction; new voucher has `ref_voucher_id` |

Crop cycle (owned by M06.01; caused here): `planned` → `active` → `harvesting` or `active` → `harvesting` on the first harvest. Reversing the only harvest leaves the cycle in `harvesting` [PROPOSED].

**7. Permissions** (§2.3 row "Harvest, lots, other use": Owner V C X R, Manager V C X R, Data entry V C, Viewer V X; no E)

| Key | Label (BN / EN) | Owner | Manager | Data entry | Viewer |
|---|---|---|---|---|---|
| `agri.harvest.harvest.view` | ফসল তোলার হিসাব দেখা / View harvests | ✓ | ✓ | ✓ | ✓ |
| `agri.harvest.harvest.create` | ফসল তোলা লেখা / Record harvests | ✓ | ✓ | ✓ | — |
| `agri.harvest.harvest.reverse` | ফসল তোলার এন্ট্রি বাতিল ও ঠিক করা / Reverse and correct harvests | ✓ | ✓ | — | — |
| `agri.harvest.harvest.export` | ফসল তোলার তালিকা প্রিন্ট ও export / Print and export harvests | ✓ | ✓ | — | ✓ |

Why there is no update key: every field of a harvest is either posted (quantity, item, store, cycle, date) or is the record that the MS3 lot copies (grade, moisture). A silent edit would leave the stock, the cost moved and the lot out of step; "ঠিক করুন" keeps both entries visible and takes one step. A data-entry user who made a mistake asks the owner or manager (MSG-M08.01-08). Values are shown to every holder of the view key, as stock values are (M09.01).

**8. Messages**

| ID | Key | Bangla | English |
|---|---|---|---|
| MSG-M08.01-01 | `agri.harvest.harvest.saved` | {item} {qty} তোলা হয়েছে, লেখা হলো ({number}) | {qty} of {item} harvested and recorded ({number}) |
| MSG-M08.01-02 | `agri.harvest.harvest.landlord_share` | জমির মালিক {party}-এর ভাগ {share}%: {qty}। ভাগ দিলে "ফসলের অন্য ব্যবহার"-এ লিখুন। | Landlord {party}'s share {share}%: {qty}. When you give it, record it under "Other use of crop". |
| MSG-M08.01-03 | `agri.harvest.harvest.over_plan` | মোট তোলা হবে {total}, যা আশা করা ফলনের ({planned}) {pct}%। একক (মণ না কেজি) ঠিক আছে তো? | Total harvested would be {total}, {pct}% of the expected yield ({planned}). Is the unit (maund or kg) right? |
| MSG-M08.01-04 | `agri.harvest.harvest.duplicate_line` | একই ফসল একই গুদামে দুই লাইনে দেওয়া যায় না; পরিমাণ এক লাইনে যোগ করুন | The same crop cannot be on two lines for the same store; add the quantities on one line |
| MSG-M08.01-05 | `agri.harvest.harvest.other_variety` | "{item}" এই চক্রের জাত নয় (চক্রে আছে "{crop}")। জাত ভুল হলে আগে চক্রের জাত ঠিক করুন। | "{item}" is not this cycle's variety (the cycle has "{crop}"). If the variety is wrong, correct the cycle first. |
| MSG-M08.01-06 | `agri.harvest.harvest.reverse_confirm` | {number} বাতিল করবেন? মজুদ থেকে {qty} কমবে আর এর হিসাব (৳{amount}) ফিরিয়ে নেওয়া হবে। কারণ লিখুন। | Reverse {number}? {qty} will leave stock and its entry (৳{amount}) will be reversed. Give a reason. |
| MSG-M08.01-07 | `agri.harvest.harvest.reversed` | ফসল তোলার এন্ট্রি {number} বাতিল হয়েছে; মজুদ ও হিসাব আগের মতো হয়েছে | Harvest {number} was reversed; stock and entries are as they were before |
| MSG-M08.01-08 | `agri.harvest.harvest.no_edit` | ফসল তোলার এন্ট্রি বদলানো যায় না। ভুল হলে মালিক বা ম্যানেজার "ঠিক করুন" দিয়ে নতুন করে লিখবেন। | A harvest entry cannot be edited. If it is wrong, the owner or manager enters it again with "Correct". |
| MSG-M08.01-09 | `agri.harvest.harvest.no_cost_yet` | এই চক্রে মজুদে নেওয়ার মতো খরচ এখনো নেই, তাই ফসলের দাম শূন্য ধরা হলো। পরের খরচ চক্র শেষ করার সময় যোগ হবে। | This cycle has no cost left to move yet, so the harvest is valued at zero. Later costs are added when the cycle is completed. |
| MSG-M08.01-10 | `agri.harvest.harvest.after_completion` | "{cycle}" শেষ হওয়ার পরে এই ফসল এসেছে; এর দাম শূন্য ধরা হলো। দাম যোগ করতে চক্রটি আবার চালু করে আবার শেষ করুন। | This harvest arrived after "{cycle}" was completed and is valued at zero. To include its cost, reopen the cycle and complete it again. |
| MSG-M08.01-11 | `agri.harvest.harvest.cycle_closed_reverse` | "{cycle}" শেষ বা বাদ হয়েছে; এর ফসলের এন্ট্রি বাতিল বা ঠিক করতে আগে চক্রটি আবার চালু করুন | "{cycle}" is completed or abandoned; reopen it before reversing or correcting its harvests |
| MSG-M08.01-12 | `agri.harvest.harvest.crop_locked` | এই চক্রে ফসল তোলা লেখা আছে, তাই চক্রের ফসল বা জাত আর বদলানো যাবে না | This cycle has harvests, so its crop or variety can no longer change |
| MSG-M08.01-13 | `agri.harvest.harvest.value_after_send` | দাম পাঠানোর পরে জানা যাবে | The value will be known after sending |

**9. Edge cases**

| Category | Case | Expected behaviour |
|---|---|---|
| Empty data | Save with no line, or a line without quantity | `core.validation.required` under the field; nothing is saved |
| Empty data | The cycle has no cost yet (BR-M08.01-05) | Valued at ৳0.00, no entry, stock in at 0.0000, MSG-M08.01-09 |
| Duplicates | The same harvest entered by রহিম and by সেলিম on two phones | Both saved; the second is flagged `possible_duplicate` (BR-M25.03-04) and shown with MSG-M25.03-02; the owner reverses one |
| Duplicates | The same op is sent twice after a lost response | Replayed by `op_id` (FR-ID-03); one voucher, one set of movements |
| Deleting a referenced record | The owner tries to delete a cycle that has harvests | Refused with MSG-M41.01-04 (FR-M41.01-07); a reversed harvest still counts as a reference |
| Deleting a referenced record | The by-product item খড় is archived after harvests used it | Old harvests keep it; new lines cannot pick it (M04.02) |
| Cancellation | The manager opens "বাতিল" and closes the dialog | Nothing changes |
| Cancellation | Reverse HV-26-K7Q2-0001 online when only 400.000 kg of ব্রি ধান ৪৯ are left in "বাড়ি" (the rest was moved to "হাটের গুদাম") | `INSUFFICIENT_STOCK` (400.000 < 1,600.000 kg); nothing changes; the owner moves the paddy back first |
| Concurrency | Two harvests of the same cycle reach the server at the same moment | The cycle row is locked while C, M and H are read (M13.07), so the second estimate includes the first |
| Concurrency | The owner completes the cycle on the web while a phone offline sends a harvest | Whichever commits first wins; a harvest arriving after completion is flagged `closed_operation` and valued ৳0.00 (FR-M08.01-07) |
| 7 days offline | Harvest made offline on day 1; wages posted on day 3 reach the server first | The server's estimate includes the day-3 wages; the phone's "আনুমানিক" value is replaced (BR-M08.01-04) |
| 7 days offline | A cycle created, then harvested, all offline | The create op goes first; the harvest op depends on it and moves the cycle `planned` → `active` → `harvesting` |
| Module disabled | `agri.harvest` switched off while a phone holds unsent harvests | The ops get `MODULE_DISABLED` and are held, not failed (BR-M25.01-06), until the module is on again; posted harvests, stock and moved cost stay |
| Permission removed | A data-entry user's create key is removed while 3 harvests wait offline | The 3 ops are rejected with `FORBIDDEN` and shown in Not sent; the owner may enter them |
| Permission removed | A data-entry user calls the reverse API | `FORBIDDEN`; the app hides "বাতিল" and "ঠিক করুন" for this user and shows MSG-M08.01-08 on the harvest detail |
| Closed period | Lock date 30/11/2026; online harvest dated 29/11/2026 | `PERIOD_LOCKED` with `core.ledger.period_locked` (BR-POST-07) |
| Closed period | Same harvest made offline | Accepted; entry dated 01/12/2026, `posted_late` (BR-POST-08); the movement keeps `occurred_on` 29/11/2026 |
| Closed period | Reverse a harvest dated before the lock date | Reversal dated 01/12/2026 (BR-M08.01-10) |
| Mixed digits | Quantity "৪০" মণ, moisture "১৪.৫" | 40 মণ = 1,600.000 kg; 14.5 (BR-TXT-03) |
| Very large values | A typing slip of 1,600 মণ on a 33-শতাংশ plot | MSG-M08.01-03 before saving (BR-M08.01-08); quantities up to 99,999,999,999.999 are accepted if confirmed |
| Very large values | 501 lines in one harvest | Refused with `core.validation.max` (`ledger.max_lines_per_entry` 500) |

**10. API**

```
GET  /businesses/{b}/harvests?operation_id=…c03&from=2026-11-01&to=2026-11-30&status=posted     agri.harvest.harvest.view
GET  /businesses/{b}/harvests/{id}                                                              agri.harvest.harvest.view
POST /businesses/{b}/harvests                                                                   agri.harvest.harvest.create
→ { "id": "0193f0…h01", "operation_id": "…c03", "voucher_date": "2026-11-20",
    "meta": { "grade": "a", "moisture_pct": "14.0" }, "notes": "উত্তরের জমির প্রথম কাটা",
    "lines": [ { "item_id": "…i49", "qty": "40", "unit_id": "…maund", "stock_location_id": "…s01" } ],
    "attachments": [ { "id": "0193f0…f11", "sha256": "…", "size_bytes": 312000, "mime": "image/webp" } ] }
← 201 { "id": "0193f0…h01", "number": "HV-26-K7Q2-0001", "voucher_type": "harvest", "status": "posted", "total": "24000.00",
        "lines": [ { "line_no": 1, "item_id": "…i49", "line_role": "main", "qty_base": "1600.000", "rate": "600.0000", "amount": "24000.00" } ],
        "operation": { "id": "…c03", "status": "harvesting", "version": 5 },
        "landlord_share": null, "flags": [], "ledger_entry_id": "…e41" }
POST /businesses/{b}/vouchers/{id}/reverse                                                      agri.harvest.harvest.reverse
→ { "reason": "ভুল চক্রে লেখা হয়েছিল" }
← 200 { "id": "…h02", "status": "reversed", "reversal_date": "2026-12-01", "reversal_entry_id": "…e57" }
← 202 { "id": "…h02", "status": "posted", "reversal_request": { "id": "…q01", "kind": "reverse", "status": "pending" } }
      (from MS3, when owner approval of reversals is on and the caller is not the owner: nothing is posted, FR-M13.12-15)
POST /businesses/{b}/harvests/{id}/correct                                                      agri.harvest.harvest.reverse and .create
→ { "new_id": "0193f1…h07", "reason": "আর্দ্রতা ভুল লেখা হয়েছিল", "voucher_date": "2026-11-28",
    "meta": { "grade": "a", "moisture_pct": "14.0" }, "lines": [ … ] }
← 201 { "reversed": { "id": "…h03", "status": "reversed" },
        "created": { "id": "0193f1…h07", "number": "HV-26-SRV0-0001", "ref_voucher_id": "…h03", "total": "13500.00" } }
← 202 { "id": "…h03", "status": "posted", "reversal_request": { "id": "…q02", "kind": "correct", "status": "pending" } }
      (from MS3, as for reverse: the new harvest's body is kept with the request and nothing is posted, FR-M13.12-15)
Errors: VALIDATION_FAILED (MSG-M08.01-04, -05), VALIDATION_FAILED (rule `server_computed`: amount, rate or total sent), INVALID_TRANSITION (closed cycle: MSG-M41.01-05, MSG-M08.01-11; already reversed), INSUFFICIENT_STOCK, PERIOD_LOCKED, FORBIDDEN, MODULE_DISABLED
```

A borga cycle's response carries `"landlord_share": { "party": { "id": "…p45", "name": "হাসান আলী" }, "share_pct": "50.00", "share_applies_to": "main_only", "items": [ { "item_id": "…i07", "due_qty_base": "600.000" } ] }` (the shape of M05.03). Sync entity `voucher` (type `harvest`): actions `create`, `reverse`; the phone sends "ঠিক করুন" as a reverse op and a create op that depends on it (BR-M25.01-02). `vouchers` have no `version`: a second reversal gets `INVALID_TRANSITION`. From MS3, when owner approval of reversals is on and the user is not the owner, a reverse op is answered `flagged` with the flag `reversal_pending` and `record.reversal_request_id`, and nothing is posted; the create op of "ঠিক করুন" that depends on it is not posted either: its body is kept with the request and it gets the same flag (FR-M13.12-16, Part 4b).

**11. Audit events:** `agri.harvest.harvest.posted` (number, cycle, lines, total, flags), `agri.harvest.harvest.reversed` (reason, reversal date), `agri.harvest.harvest.corrected` (old and new IDs); the cycle's automatic transition is audited by M41.01.

**12. AI:** No in MS2. AI entry (M36.02, Part 5) has only a hook here: the R1 beta drafts only the types of BR-M36.02-01, so words describing a harvest, such as "আজ উত্তরের জমির ৪০ মণ ধান তুললাম", are answered `failed` with `unsupported_type` and a button to the manual form (FR-M36.02-25). Harvest drafts are candidates for a later release (OI-151).

**13. Acceptance criteria**

AC-M08.01-01. Given CC-26-K7Q2-0003 in `active` with cost ৳36,000.00 and planned 2,400.000 kg, when রহিম saves 40 মণ ব্রি ধান ৪৯ into "বাড়ি" on 20/11/2026, then HV-26-K7Q2-0001 has total ৳24,000.00, one `harvest_in` movement of +1,600.000 kg at 15.0000, one entry Dr 1210 ৳24,000.00 / Cr 5900 ৳24,000.00 with the cycle's `operation_id`, and the cycle is `harvesting`, all in one transaction.

AC-M08.01-02. Given the state of BR-M08.01-02, when the harvest of 15 মণ into "বাড়ি", 7.5 মণ into "হাটের গুদাম" and 1,500 কেজি খড় is saved, then the line amounts are ৳9,000.00, ৳4,500.00 and ৳0.00, the line roles are `main`, `main`, `by_product`, and the entry is Dr 1210 / Cr 5900 ৳13,500.00.

AC-M08.01-03 (negative). Given CC-26-K7Q2-0003 is `completed`, when a manager saves a harvest for it online, then MSG-M41.01-05 is returned and nothing is saved.

AC-M08.01-04 (offline). Given the state of BR-M08.01-09, when the phone sends HV-26-K7Q2-0004 for the completed cycle, then it is accepted with flag `closed_operation`, its line amount is ৳0.00, no ledger entry exists, the movement is +80.000 kg at 0.0000, and the owner sees MSG-M08.01-10.

AC-M08.01-05 (negative). Given 1,200 of the 1,600.000 kg of HV-26-K7Q2-0001 were moved to "হাটের গুদাম", when the owner reverses HV-26-K7Q2-0001 online, then `INSUFFICIENT_STOCK` is returned and nothing changes.

AC-M08.01-06. Given the borga cycle of BR-M08.01-06, when 30 মণ are harvested, then the form and the cycle's harvest tab show a landlord's share of 600.000 kg (১৫ মণ), stock rises by 1,200.000 kg, and no line on account 5175 exists.

AC-M08.01-07 (negative). Given a data-entry user, when the user sends a harvest with `"amount": "30000.00"` on a line, then `VALIDATION_FAILED` with rule `server_computed` is returned; and when the user calls the reverse API, then `FORBIDDEN` is returned.

AC-M08.01-08 (concurrency). Given CC-26-K7Q2-0003 after harvest 1, when the correction of BR-M08.01-07 is saved, then HV-26-K7Q2-0003 is `reversed`, HV-26-SRV0-0001 is `posted` with `ref_voucher_id` = HV-26-K7Q2-0003 and total ৳13,500.00, both in one transaction, and a second reversal of HV-26-K7Q2-0003 returns `INVALID_TRANSITION`.

---

### M08.03 · Storage location

**M08.03 · Storage location · MS2 · Agri · M08 (`agri.harvest`) · depends on M08.01, M09.01, M09.02 · tables `stock_locations` (read; create through M09.01), `voucher_lines.stock_location_id`, `stock_balances`, `stock_movements` · no new entity type**

**1. Description and user story**

Every harvest line says where the crop was put. This feature decides which store the harvest form suggests, adds a one-tap choice for crop left in the field, and shows where each cycle's crop was put and what each store holds now. Stores, their kinds and their archive rules are M09.01; moving crop later is a M09.02 transfer; this feature adds no movement type and no permission key. Store capacity is not tracked in R1 [PROPOSED]: no store is ever refused as "full". Without lots (M08.02, MS3), stock is kept per item and store, not per cycle, so after paddy of two cycles of the same variety meet in one store, the store shows only the total.

As a farmer, I want the harvest form to suggest the store I used last time for this plot so that I do not choose it every time. Example (sample): harvest 2 of CC-26-K7Q2-0003 on 28/11/2026 opens with "বাড়ি", because harvest 1 of PL-001 went there; রহিম adds a line for 7.5 মণ into "হাটের গুদাম".

As a farmer, I want to record paddy left in the field to dry and later moved home so that the stock shows where it really is. Example (sample): the borga harvest of 25/11/2026 goes to the store "মাঠ"; on 27/11/2026 সেলিম moves it to "বাড়ি".

As a manager, I want to see how much of each crop each store holds so that I know where to load the truck from.

**2. Input fields** (on PG-A29 lines; the views on PG-A22, PG-A35 and PG-A31 have filters only)

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `lines[].stock_location_id` | কোথায় রাখলেন / Kept at | picker | Y | Active store of the business (M09.01); online: not archived (MSG-M08.03-06) | BR-M08.03-01 | One line per item and store (MSG-M08.01-04) | `voucher_lines.stock_location_id` | Y |
| `in_field` | মাঠে রেখেছি / Left in the field | button on the line | N | Picks the business's store of kind `field` (the most recently used if several); if none: creates "মাঠ" (kind `field`) for holders of `core.inventory.store.create`, else MSG-M08.03-03 | — | Store name unique per business (M09.01) | A new `stock_locations` row, created through M09.01 | Y |
| `store_id` (filter) | গুদাম / Store | select | N | Active or archived store | All | — | — | Y |
| `item_id` (filter) | ফসল / Crop | picker | N | Item of type `crop` or `crop_variety` | All | — | — | Y |

**3. Workflow and functional requirements**

1. When PG-A29 opens, each main-crop line gets the default store of BR-M08.03-01 and shows MSG-M08.03-01 under the picker when the default came from an earlier harvest.
2. The picker lists active stores, the default first, then the main store, then the rest by last use; each row shows the store's kind and its current quantity of the line's item (from local balances; "আনুমানিক" while unsent entries exist, MSG-M09.01-09).
3. "মাঠে রেখেছি" picks or creates the field store (FR-M08.03-03); the store op goes before the harvest op (`depends_on`).
4. After saving, the cycle's harvest tab (PG-A22) shows "কোথায় রাখা হয়েছিল": per store, the quantity put there by this cycle's harvests, with MSG-M08.03-05 as the note.
5. The store detail (PG-A35 → a store) shows the current quantity of each item, the latest harvests into the store, and "অন্য গুদামে সরান", which opens the M09.02 transfer prefilled with this store and item (Owner and Manager).
6. The stock list (PG-A31) shows a chip "মাঠে আছে {days} দিন" on an item that has a balance in a `field` store (FR-M08.03-08).

FR-M08.03-01. Every harvest line shall name one active store of the business. Online, an archived store or a store of another business shall be refused (MSG-M08.03-06, `VALIDATION_FAILED`); through sync, a store archived after the phone chose it shall be accepted, as for any movement (M09.02 edge cases).

FR-M08.03-02. The default store of a new harvest line shall follow BR-M08.03-01, computed on the phone from the harvests it holds; no column stores it.

FR-M08.03-03. "মাঠে রেখেছি" shall pick the business's `field` store used most recently, or, if there is none, create the store "মাঠ" of kind `field` through M09.01 for a user holding `core.inventory.store.create` (MSG-M08.03-02); a user without that key gets MSG-M08.03-03 and picks another store.

FR-M08.03-04. The store picker shall show, for each store, the current quantity of the line's item in the display unit.

FR-M08.03-05. The cycle's "কোথায় রাখা হয়েছিল" summary shall be Σ `qty_base` of non-reversed harvest lines of the cycle, per item and store. It describes where the crop was put at harvest, not current stock. From MS3 the cycle detail also shows the current stock of each lot per store (FR-M08.02-13); this summary stays as written.

FR-M08.03-06. The store detail shall show the store's current balances (M09.01) and its harvest lines, newest first, with cycle, date, item and quantity.

FR-M08.03-07. Moving harvested crop between stores shall use the M09.02 transfer; this feature shall add no movement type, voucher type or permission key.

FR-M08.03-08. For each item with a positive balance in a `field` store, the stock list shall show the days since the latest `harvest_in` or `transfer_in` of that item into that store, as MSG-M08.03-04 [PROPOSED]. It sends no notification.

FR-M08.03-09. Store capacity shall not be stored or checked in R1; a harvest into a rented store posts no rent (store rent is an expense entered with M13.03 in MS3).

**4. Business rules**

BR-M08.03-01. Default store [PROPOSED]: for a `main` line, the store of the `main` line with the largest quantity on the latest non-reversed harvest of any cycle on the same plot (`vouchers.asset_id`); for a `by_product` line, the store used for that item on the latest non-reversed harvest of the business; otherwise the main store (M09.01). Example: PL-001's latest harvest HV-26-K7Q2-0001 put 1,600.000 kg in "বাড়ি", so harvest 2 opens with "বাড়ি". PL-003 has no earlier harvest, so its first harvest opens with the main store "বাড়ি".

BR-M08.03-02. Split by store (sample, BR-M08.01-02): HV-26-K7Q2-0003 puts 600.000 kg in "বাড়ি" (৳9,000.00) and 300.000 kg in "হাটের গুদাম" (৳4,500.00). PG-A22 shows "কোথায় রাখা হয়েছিল: বাড়ি ৫৫ মণ (১,৬০০ + ৬০০ কেজি), হাটের গুদাম ৭.৫ মণ"; the stock list shows ব্রি ধান ৪৯ by store from `stock_balances`.

BR-M08.03-03. Field store (sample): on 25/11/2026 the store "মাঠ" does not exist; রহিম taps "মাঠে রেখেছি" on the borga harvest HV-26-K7Q2-0002, the app creates "মাঠ" (kind `field`) and puts 30 মণ (1,200.000 kg) বিনা ধান ৭ there. On 27/11/2026 PG-A31 shows "মাঠে আছে ২ দিন"; সেলিম moves 1,200.000 kg from "মাঠ" to "বাড়ি" with a M09.02 transfer: two movements at the same unit cost, no ledger entry, item value unchanged (FR-M09.02-05). The chip disappears; the cycle's summary still says the crop was put in "মাঠ" at harvest (FR-M08.03-05).

BR-M08.03-04. Mixed varieties in one store: ব্রি ধান ৪৯ from CC-26-K7Q2-0003 and বিনা ধান ৭ from the borga cycle are different items, so "বাড়ি" shows them on separate rows. Two cycles of the same variety in one store show one row; telling them apart needs lots (M08.02, MS3).

**5. Ledger and stock effect**

None of its own. Each harvest line's store is the store of its `harvest_in` movement (M08.01; the money example of the split is there, Dr 1210 / Cr 5900 ৳13,500.00, balanced). The field store is created through M09.01 and posts nothing. A later move is a M09.02 transfer with no ledger entry.

**6. Status flow:** None of its own. Stores follow M09.01 (`active` ⇄ `archived`; archive only at zero stock and not the main store).

**7. Permissions:** No new key. The default and the summaries use `agri.harvest.harvest.view` and `core.inventory.stock.view`; choosing a store on a harvest needs only `agri.harvest.harvest.create`; "মাঠে রেখেছি" creates a store only with `core.inventory.store.create` (Owner, Manager); "অন্য গুদামে সরান" needs `core.inventory.movement.create` (Owner, Manager).

**8. Messages**

| ID | Key | Bangla | English |
|---|---|---|---|
| MSG-M08.03-01 | `agri.harvest.storage.default_from_last` | আগের বার এই জমির ফসল "{store}"-এ রাখা হয়েছিল | Last time the crop of this plot was kept at "{store}" |
| MSG-M08.03-02 | `agri.harvest.storage.field_store_created` | "মাঠ" নামে গুদাম তৈরি হলো। ফসল বাড়িতে আনলে "অন্য গুদামে সরান" দিন। | A store called "মাঠ" was created. When you bring the crop home, use "Move to another store". |
| MSG-M08.03-03 | `agri.harvest.storage.no_field_store` | মাঠের জন্য কোনো গুদাম নেই। মালিক বা ম্যানেজার যোগ করলে এটি বাছা যাবে; এখন অন্য গুদাম বাছুন। | There is no field store. It can be chosen once the owner or manager adds one; choose another store for now. |
| MSG-M08.03-04 | `agri.harvest.storage.in_field_days` | মাঠে আছে {days} দিন | In the field for {days} days |
| MSG-M08.03-05 | `agri.harvest.storage.put_at_harvest_note` | ফসল তোলার সময় যেখানে রাখা হয়েছিল; এখন কোথায় কত আছে তা গুদামের পাতায় দেখুন | Where the crop was put at harvest; see the store page for what is there now |
| MSG-M08.03-06 | `agri.harvest.storage.store_archived` | "{store}" গুদামটি বন্ধ করা হয়েছে; অন্য গুদাম বাছুন | The store "{store}" is archived; choose another store |

**9. Edge cases**

| Category | Case | Expected behaviour |
|---|---|---|
| Empty data | A business that has only "বাড়ি" opens PG-A29 | Every line defaults to "বাড়ি"; the picker shows "বাড়ি" and the "মাঠে রেখেছি" button |
| Duplicates | Two lines of ব্রি ধান ৪৯ into "বাড়ি" on one harvest | Refused with MSG-M08.01-04 |
| Duplicates | Two managers offline each create "মাঠ" with "মাঠে রেখেছি" | The second store op is refused by the name rule (MSG-M09.01-04); its harvest, which depends on it, gets `DEPENDENCY_REJECTED` and appears in Not sent, where "ঠিক করুন" lets the user pick the existing "মাঠ" |
| Deleting a referenced record | The owner archives "হাটের গুদাম" after moving its paddy out | Allowed at zero stock (M09.01); old harvest lines keep the link and show the archived name; new lines cannot pick it online |
| Cancellation | The user taps "মাঠে রেখেছি" and then leaves the form without saving | The store op is kept only with the draft; nothing is sent (form drafts, `form.draft_days`) |
| Concurrency | The owner archives the empty "হাটের গুদাম" on the web while a phone offline harvests 300 kg into it | The harvest applies (M09.02 edge cases); the archived store shows a balance again and the owner sees it in the stock list until it is moved |
| 7 days offline | Another phone's newer harvest of the same plot used "হাটের গুদাম", but this phone has not pulled it | The default uses local data ("বাড়ি"); harmless, the user's choice is what is saved |
| Module disabled | `agri.harvest` switched off | The default rule, the summary and the field chip disappear; stores and balances stay under `core.inventory` |
| Permission removed | The manager loses `core.inventory.store.create` | "মাঠে রেখেছি" still picks an existing field store; if none exists, MSG-M08.03-03 |
| Closed period | A transfer out of "মাঠ" dated on or before the lock date, made online | Refused by M09.02 (its date must be after the lock date online); the user dates it today |
| Mixed digits | "৭.৫" মণ into "হাটের গুদাম" | 300.000 kg (BR-TXT-03) |
| Very large values | A business with 100 stores | The picker searches by name and shows the default and the 5 most recently used first |

**10. API**

```
GET /businesses/{b}/harvests/defaults?operation_id=…c03                        agri.harvest.harvest.create
← 200 { "main_store_id": "…s01", "by_item": [ { "item_id": "…straw", "stock_location_id": "…s01" } ], "source_voucher_id": "…h01" }
GET /businesses/{b}/operations/{id}/harvest-storage                            agri.harvest.harvest.view
← 200 [ { "item_id": "…i49", "stock_location_id": "…s01", "name": "বাড়ি", "qty_base": "2200.000" },
        { "item_id": "…i49", "stock_location_id": "…s02", "name": "হাটের গুদাম", "qty_base": "300.000" } ]
GET /businesses/{b}/stock-locations/{id}/harvests?from=2026-11-01                agri.harvest.harvest.view
Errors: NOT_FOUND, FORBIDDEN, MODULE_DISABLED
```

The phone computes the same results from its local data; the endpoints serve the web (PG-W10, PG-W11). Creating the field store uses `POST /businesses/{b}/stock-locations` (M09.01). Sync: no new entity.

**11. Audit events:** None of its own; the store creation is `core.inventory.store.created` (M09.01) and the harvest is `agri.harvest.harvest.posted` (M08.01).

**12. AI:** No.

**13. Acceptance criteria**

AC-M08.03-01. Given HV-26-K7Q2-0001 put ব্রি ধান ৪৯ in "বাড়ি", when a user opens a new harvest for CC-26-K7Q2-0003, then line 1 defaults to "বাড়ি" with MSG-M08.03-01.

AC-M08.03-02 (negative). Given "হাটের গুদাম" is archived, when a manager saves a harvest line into it online, then `VALIDATION_FAILED` with MSG-M08.03-06 is returned and nothing is saved.

AC-M08.03-03 (offline). Given no `field` store exists and রহিম is offline, when he taps "মাঠে রেখেছি" and saves the borga harvest, then after sync the store "মাঠ" (kind `field`) exists and the harvest's movement of +1,200.000 kg is in it, both with the phone's IDs.

AC-M08.03-04 (negative). Given a data-entry user and no `field` store, when the user taps "মাঠে রেখেছি", then MSG-M08.03-03 is shown and no store is created.

AC-M08.03-05. Given the state of BR-M08.03-03, when সেলিম moves 1,200.000 kg from "মাঠ" to "বাড়ি" on 27/11/2026, then the field chip disappears, "মাঠ" shows zero, the item value is unchanged, and the cycle's summary still shows "মাঠ" with 1,200.000 kg.

---

## Data dictionary additions and changes in this part

These extend Part 1 §5 and the additions of Parts 2a, 2b and 3a. Later parts use them as if they were in Part 1.

### Changed columns and constraints

| # | Table | Change | Reason |
|---|---|---|---|
| 1 | `assets` | New `dag_no varchar(40) GENERATED ALWAYS AS (attributes->>'dag_no') STORED`; new INDEX (`business_id`, `dag_no`) WHERE `asset_type = 'land' AND dag_no IS NOT NULL`. Digits in `attributes.dag_no` and `attributes.khatian_no` are stored as ASCII | Same-dag warning and search on a JSONB key (D-2 step 3) (FR-M05.02-09, -10) |
| 2 | `field_definitions` (seed, Part 1 §5.5) | New row: entity `asset`, type `land`, `area_factor`, label "মাপের হার" / "Factor used", `number`, rules `system`, `decimals` 6, module `agri.farm`, sort 35 | FR-M04.03-03 requires the factor used to be stored with the converted quantity (FR-M05.02-03) |
| 3 | `field_definitions` (seed) | New rows: entity `business`, type `farm`, module `agri.farm`: `farming_since` (integer; min 1940; max 2100; the service adds "not after the current year"; sort 100), `family_workers` (integer; min 0; max 50; sort 110), `usual_market` (text; max_length 80; sort 120), `farm_note` (long_text; max_length 500; sort 130) | Farm facts (M05.01) |
| 4 | `businesses.settings` | Also holds the four `agri.farm` keys of row 3; they are written only through `PATCH /businesses/{b}/farm-profile` | FR-M05.01-03 |
| 5 | `schedules` | New partial UNIQUE (`asset_id`) WHERE `schedule_type = 'lease_due'` AND `status` IN ('active','paused') | At most one rent schedule per plot (FR-M05.03-02) |
| 6 | `operations` | `meta` keys `share_pct` and `share_applies_to` set on cycles of borga plots (generated column `share_pct` in row 10); `party_id` (landlord) set only on those cycles | The share due formula uses it (D-6); terms copied per cycle (M05.03) |
| 7 | `attachments` | New `caption varchar(80) NULL` | Plot photo captions (M05.04) |
| 8 | Part 1 §5.6 field definitions (seed, module `agri.farm`) | `asset/land` adds: `rent_timing` (select `advance`, `in_arrears`; visible_if ownership = lease; sort 65), `terms_note` (text, max_length 250; visible_if ownership in lease, borga; sort 66), `share_applies_to` (select `main_only`, `main_and_by_products`; visible_if ownership = borga; req when visible; default `main_only`; sort 45), `landlord_pays` (multi_select `seed`, `fertilizer`, `pesticide`, `irrigation`, `tilling`, `other`; visible_if ownership = borga; sort 46), `papers_absent` (multi_select of document types; system; sort 200). `operation/crop_cycle` adds `share_applies_to` (same options; shown with the cycle's `share_pct`, row 11) | M05.03, M05.04 |
| 9 | `entity_types.rules` | New key `expected_papers` for `asset/land`: rows of document types per ownership (BR-M05.04-01) | Paper checklist (M05.04) |
| 10 | `operations` | New `crop_year smallint` GENERATED ALWAYS AS ((meta->>'crop_year')::smallint) STORED; new `share_pct numeric(5,2)` GENERATED ALWAYS AS ((meta->>'share_pct')::numeric) STORED; new INDEX (`business_id`, `operation_type`, `crop_year`, `season_key`) WHERE `deleted_at IS NULL` | Season plan and list filters (FR-M06.01-02, -07); landlord's share due on a borga cycle, kept per cycle so a later change on the plot does not rewrite past seasons (BR-M06.01-04) |
| 11 | `field_definitions` seed, operation `crop_cycle` (Part 1 §5.6) | New fields `crop_year` (ফসল বছর / Crop year, number, system, order 70) and `share_pct` (মালিকের ভাগ (%) / Landlord's share (%), number, min 0, max 100, decimals 2, required while visible, `visible_if` {`field`: `party_id`, `filled`: true}, default from the plot's `share_pct`, order 80) | M06.01 |
| 12 | `field_definitions.rules.visible_if` | `field` may also name a core column of the record being saved, with the test `filled` (R1: a crop cycle's `party_id`) | The cycle's borga share stays visible, and is kept on save, while the cycle has a landlord, even if the plot later stops being borga (M06.01, M05.03) |
| 13 | `entity_types.rules` | New keys `required_core` (core columns the type makes required; `crop_cycle`: `asset_id`, `item_id`, `planned_start_on`) and `system_transitions` (list of `{from, to, module}` that another module's service may run inside its own transaction without the user's transition key; `crop_cycle`: `planned → active` and `active → harvesting`, module `agri.harvest`). For `crop_cycle`, `auto_start` sets `started_on` to the date of the activity that triggered it | FR-M06.01-01, -12, -13 |
| 14 | `schedules` | New `template_line_id uuid NULL` FK `crop_task_template_lines`; new partial UNIQUE (`operation_id`, `template_line_id`) WHERE `template_line_id IS NOT NULL AND status IN ('active','paused')` | One active task per cycle and list line; trace to the list (FR-M06.04-04, -05) |
| 15 | `schedules.rule` | New keys for list-made tasks only: `anchor` (`start`, `sowing`, `transplanting`), `anchor_offset_days` (integer 0–400), `anchor_estimate_days` (integer 0–150, the list's estimate for that anchor; 0 for `start`) | Dates follow the sowing or transplanting date (BR-M06.04-02, -05) |
| 16 | `entity_types.rules` (activity types) | New key `plannable` (boolean). Seed: true for `land_preparation`, `seedbed`, `sowing`, `transplanting`, `irrigation`, `fertilizer`, `pesticide`, `weeding`, `other`; false for `labour_attendance`, `machine_use` | Which activities count as unplanned and can be expected by a task (BR-M06.04-06) |
| 17 | `party_roles` | New `default_rate numeric(14,2) NULL` with CHECK (`default_rate` ≥ 0) and CHECK (`role_key` = 'worker' OR `default_rate` IS NULL); new `archived_at timestamptz NULL` (role archived; applies to every role: MS2 sets it for the worker role, "ছেড়ে দিয়েছে" (M07.01), and from MS3 any role can be closed (M10.04)). A change to a party's roles raises `parties.version` and writes the party's `sync_changes` row | Daily wage as a column (Plan rule 19); archive of a role without deleting it: the worker role in MS2 (M07.01), every role from MS3 (M10.04) |
| 18 | `parties` | New `flags text[] NOT NULL DEFAULT '{}'` (`possible_duplicate`). The UNIQUE (`business_id`, `mobile_hash`) WHERE active stays; a party arriving through sync with a number already used gets `mobile_hash` NULL (FR-M07.01-04) | M07.01, M25.03 |
| 19 | `vouchers` | `flags` values add `overpaid` (a wage payment that left the worker overpaid) | M07.02 |
| 20 | `businesses.settings` | New key `wage_pay_weekday` (0 = Saturday … 6 = Friday; absent = off) | Pay-day reminder (BR-M07.02-08) |
| 21 | `field_definitions` (seed, Part 1 §5.6) | Activity `labour_attendance`, module `agri.labor`: `pay_basis` মজুরির ধরন / Pay basis, select, req, options day দিন হিসাবে, contract চুক্তিতে, default day, order 20; `day_portion` পুরো বা অর্ধেক দিন / Full or half day, select, options full পুরো দিন, half অর্ধেক দিন, `visible_if` pay_basis = day, order 30; `headcount` কয়জন / People, integer, min 1, max 50, default 1, order 40 | M07.02 |
| 22 | `activities` | For type `labour_attendance` with pay basis `day`, the service checks `qty` = `headcount` × portion (1 or 0.5); `qty` stays the figure that posts and reports read | Plan rule 19 (BR-M07.02-02) |
| 23 | `activities` | New INDEX (`business_id`, `asset_id`, `occurred_on`) WHERE `asset_id IS NOT NULL` | Machine use log and machine summaries read activities by machine and date (FR-M07.04-13, -14). Plot activity lists use it too |
| 24 | `vouchers` (types `expense`, `income` with `activity_id` set) | The service requires `party_id` and allows at most one `account` line and at most one `payment` line. `asset_id` is required for `income` linked to `machine_use`. These are service rules, not table CHECKs, because M13.03 (MS3) uses the same types more freely | M07.04 (BR-M07.04-01, FR-M07.04-05, -06) |
| 25 | `voucher_lines` | New `line_role varchar(12) NULL` CHECK in ('main','by_product'); set by the server on every line of a `harvest` voucher (required there), NULL on other types; never changed after posting | Main crop vs by-product decides valuation, yield (M08.04) and the landlord's share; it must not depend on the cycle's crop at read time (FR-M08.01-02, Plan rule 19) |
| 26 | `vouchers` | Note of `ref_voucher_id` extended: also the harvest that a correction ("ঠিক করুন") replaces. `flags` value `closed_operation` is also used on harvests (FR-M08.01-07) | M08.01 correction |
| 27 | `vouchers.meta` (type `harvest`) | Holds the type fields `grade` and `moisture_pct` (Part 1 §5.6) at harvest level, one value per harvest; descriptive only | FR-M08.01-17, OI-90 |
| 28 | `operations` | Application rule (no schema change): `item_id` cannot change while a non-reversed harvest exists | FR-M08.01-13 |

### New tables

**crop_task_templates** (task lists; platform rows have `business_id` NULL; M06.04)

| Column | Type | Null | Default | Key / check | Notes |
|---|---|---|---|---|---|
| id | uuid | N | uuidv7() | PK | Client UUID for business lists saved offline |
| business_id | uuid | Y | | FK businesses | NULL = platform list |
| family_id | uuid | N | | UNIQUE (`family_id`, `version`); UNIQUE (`family_id`) WHERE `status = 'approved'` | Same for every version of one list; = `id` of version 1 |
| version | integer | N | 1 | CHECK ≥ 1 | |
| crop_item_id | uuid | N | | FK items (type `crop` or `crop_variety`) | INDEX (`crop_item_id`, `season_key`) WHERE `status = 'approved'` |
| season_key | varchar(10) | Y | | CHECK in ('rabi','kharif1','kharif2') | NULL = any season |
| name | varchar(120) | N | | Uniqueness among non-archived lists checked by the service (platform: per crop and season; business: per business) | |
| sowing_estimate_days | smallint | N | 0 | CHECK 0–120 | Cycle start to sowing, until sowing is recorded |
| transplant_estimate_days | smallint | Y | | CHECK 0–150 | Cycle start to transplanting; NULL when not transplanted |
| status | varchar(10) | N | 'draft' | CHECK in ('draft','approved','archived'); business rows never `draft` | |
| source_note | varchar(250) | Y | | CHECK (`business_id IS NOT NULL OR status = 'draft' OR source_note IS NOT NULL`) | Guide used and the agronomist who checked it |
| from_operation_id | uuid | Y | | FK operations | Business lists: the cycle it was saved from |
| approved_by | uuid | Y | | FK admin users; CHECK `approved_by` ≠ `created_by` | Platform rows (FR-M06.04-02) |
| approved_at | timestamptz | Y | | | |
| [V], [S] | | | | | |

**crop_task_template_lines** (immutable once the list is approved)

| Column | Type | Null | Default | Key / check | Notes |
|---|---|---|---|---|---|
| id | uuid | N | uuidv7() | PK | Referenced by `schedules.template_line_id` |
| template_id | uuid | N | | FK crop_task_templates; UNIQUE (`template_id`, `line_no`) | |
| line_no | smallint | N | | CHECK 1–100 | |
| title | varchar(120) | N | | | |
| activity_type | varchar(30) | Y | | Plannable type in `entity_types` (service check) | |
| anchor | varchar(15) | N | 'sowing' | CHECK in ('start','sowing','transplanting') | |
| offset_days | smallint | N | | CHECK 0–400 | |
| repeat_every_days | smallint | Y | | CHECK 1–60 | |
| repeat_count | smallint | Y | | CHECK 2–100; CHECK (`repeat_every_days` IS NULL) = (`repeat_count` IS NULL) | |
| remind_before_days | smallint | N | 0 | CHECK 0–30 | |
| note | varchar(250) | Y | | | |
| created_at | timestamptz | N | now() | | No update columns: lines never change |

**party_balances** (read model of the ledger by party; written only by the posting service of the Ledger module; M07.01)

| Column | Type | Null | Default | Key / check | Notes |
|---|---|---|---|---|---|
| business_id | uuid | N | | FK businesses; PK part | |
| party_id | uuid | N | | FK parties; PK part | |
| account_id | uuid | N | | FK accounts; PK part | PK (`business_id`, `party_id`, `account_id`) |
| debit_total | numeric(14,2) | N | 0 | CHECK ≥ 0 | Σ debit of the party's lines on the account |
| credit_total | numeric(14,2) | N | 0 | CHECK ≥ 0 | Σ credit |
| balance | numeric(14,2) | — | | GENERATED ALWAYS AS (`debit_total` − `credit_total`) STORED | Negative on 2020 = owed to the worker |
| last_entry_date | date | Y | | | Latest `entry_date` counted |
| updated_at | timestamptz | N | now() | | |

INDEX (`business_id`, `account_id`) WHERE `balance` <> 0. Updated in the posting transaction for every original and reversal line that carries `party_id`; rebuildable from `ledger_lines`; compared nightly by the integrity check (NTF-10 and rebuild on a difference). The architecture test of FR-M13.11-01 also covers this table. Synced read-only as entity `party_balance`.

### New `platform_settings` keys

| Key | Value [PROPOSED] | Used by |
|---|---|---|
| `farm.main_crops_days` | 365 | M05.01 |
| `farm.main_crops_max` | 3 | M05.01 |
| `lease.ending_notice_days` | 30 | M05.03 (NTF-19) |
| `crop_cycle.season_windows` | `{"kharif2": "07-16", "rabi": "10-16", "kharif1": "03-16"}` [UNVERIFIED, OI-79] | M06.01 (season suggestion, crop year, season plan); M06.04 may use the same windows |
| `crop_cycle.budget_warn_pct` | 90 | M06.01 |
| `crop_cycle.irrigation_hours_warn` | 24 | M06.02 |
| `calendar.on_time_days` | 2 (range 0–3) [OI-82] | M06.04 |
| `calendar.projection_days` | 365 | M06.04 |
| `crop_template.max_lines` | 100 | M06.04 |
| `party.similar_name_threshold` | 0.6 (trigram similarity) | M07.01 |
| `labor.max_daily_rate` | ৳99,999.99 | M07.01, M07.02 |
| `labor.max_headcount` | 50 | M07.02 |
| `labor.sheet_max_rows` | 300 | M07.02 |
| `machine_use.max_hours_per_entry` | 24.000 | M07.04 (FR-M07.04-16) |
| `harvest.over_plan_warning_pct` | 150 | M08.01 (FR-M08.01-15) |

### Additions to the conventions in §3.0

| Item | Addition |
|---|---|
| Write right of a `businesses.settings` key | Follows the module that owns the key's field definition: `core.business.settings.update` for keys of core modules (M02.01); the module's own update key otherwise (in R1 `agri.farm.farm.update`, through the farm profile endpoint). Keys without a field definition (R1: `wage_pay_weekday`, M07.02) use `core.business.settings.update` through `PATCH /businesses/{b}` |
| Area shown to users | round₂(`area_dec` ÷ factor in force today) in the business's `area_display_unit`, with the শতাংশ figure beside it; each line converted from its own শতাংশ figure, never by adding rounded lines (FR-M05.01-08, FR-M05.02-12) |
| Files and photos (§3.0.16) | After resizing, the app applies the image orientation and removes EXIF data (GPS position, phone model) before hashing and upload (FR-M05.04-11). |
| Sync payloads (§3.0.6) | A plot's `create` or `update` op may carry `lease_terms` (`mode` `set`, `renew` or `return`, with the client ID of the new schedule); the server applies the plot and the schedule in one transaction. No new push action. |
| Money on operational screens | Cost figures read from the ledger (cycle cost to date, cost by account, budget used) are shown, and returned by the API, only to holders of `core.ledger.ledger.view`; other users get the same screen and response without them (FR-M06.01-10, -11) [PROPOSED, OI-80]. |
| Automatic status steps | A status step caused by another entry (first activity, first harvest) runs in that entry's transaction, needs no transition key of the user, is recorded with `by: system`, and is skipped, never rejected, when no longer needed (FR-M06.01-12, -13). |
| Non-blocking checks | Checks that only warn (area overlap, sown area above the area cultivated, irrigation hours) run in the app or web page before saving; the server accepts the values and never rejects an op for them. |
| Server-side effects in sync (§3.0.6) | A date move of list-made tasks is a server effect of the cycle or activity op; the phone previews it locally but never pushes it as a schedule update (FR-M06.04-09). |
| Sync op flags (§3.0.6) | New: `overpaid` (M07.02). `possible_duplicate` is also set on parties (M07.01). |
| Posting rule keys | `wage_bill.v1`, `wage_payment.v1` (M07.02). |
| Internal contracts | `CropCalendarService` (M06.04): `expand`, `reanchor`, `planVsActual`, `project`. The posting service keeps `party_balances` (M07.01). A feature that must check a party's balance before posting (wage payment) reads it with a row lock through the Ledger module, not by summing `ledger_lines`. |
| Activity rows with several people | A `labour_attendance` row has one `party_id`; a group is the leader's row with `headcount` (BR-M07.02-02). |
| Posting rules (§3.0.11, M13.11) | `expense.v1` and `income.v1` belong to `core.ledger`. They are built in MS2 for the linked vouchers of `machine_use` (M07.04); M13.03 generalises them in MS3 to every expense and income voucher under the same rule keys (BR-M13.03-03), and the M07.04 entries are unchanged [PROPOSED-G4]. `expense.v1`: Dr each `account` line with its dimensions; Cr each `payment` line; Cr 2010 Payable with the voucher's party for `due_total`. `income.v1`: Dr each `payment` line; Dr 1100 Receivable with the party for `due_total`; Cr each `account` line with its dimensions. Zero lines are dropped (FR-M13.11-05). |
| Linked vouchers (M41.02) | A voucher linked to an activity is created, replaced and reversed only through the activity, and the activity's keys cover it. The user needs no key of the voucher type's module. |
| Posting rules | `harvest.v1`: Dr 1210 / Cr 5900, both with the cycle's `operation_id` and plot `asset_id`; lines of the same account and dimensions summed; all-zero → no entry (FR-M13.11-05) [PROPOSED-G4] |
| Server-computed amounts | Harvest requests carry no `amount`, `rate` or `total`; sending them is `VALIDATION_FAILED` with rule `server_computed` (FR-M08.01-08) |
| Corrections of non-editable vouchers | "ঠিক করুন" = reversal + new voucher in one transaction (web: one call; phone: reverse op + dependent create op), new voucher's `ref_voucher_id` = old; online stock check on the net change per item and store, for harvests from MS3 per lot and store (FR-M08.01-10, -11, FR-M08.02-07) |

### Additions to the M25.05 sync entity list

| Entity | Module | Push actions | View permission | Pulled |
|---|---|---|---|---|
| `asset` (type `land`) | `core.asset` (keys from `agri.farm`) | create, update (may carry `lease_terms`), archive, delete | `agri.farm.plot.view` | Full |
| `schedule`, `schedule_occurrence` (type `lease_due`) | `core.operation` (keys from `agri.farm`) | Schedule: created and changed through the plot op; transition (pause, resume). Occurrence: transition (skip, done) | `agri.farm.lease.view` | Active ones full; others 400 days |
| `crop_task_template` (with its lines) | `agri.crop_cycle` | create, update (business lists only: save, rename, archive) | `agri.crop_cycle.schedule.view` | Full: approved platform lists for the crops of the business's catalogue, and the business's own lists |
| `party` (changed row) | `core.party` | create, update, archive; payload adds `roles[].default_rate`, `roles[].archived_at`, `flags` | `core.party.party.view` | Full |
| `activity` (type `labour_attendance`) | `agri.labor` (type), through `core.operation` | create, update, transition (cancel); the op carries the wage block and the client IDs and numbers of its linked vouchers | `agri.labor.attendance.view` | 400 days |
| `voucher` (types `wage_bill`, `wage_payment`) | `agri.labor` | create and reverse (`wage_payment`); `wage_bill` only inside its attendance op | `agri.labor.wage.view` | 400 days |
| `party_balance` (new) | `core.ledger` | — (read only) | By account. Rows on 2020 and 1110: `agri.labor.wage.view`, from MS3 also `core.party.ledger.view`. Rows on other party accounts (1100, 2010): `core.ledger.ledger.view` in MS2, `core.party.ledger.view` from MS3 (M10.02). Rows on loan accounts (1120, 2100, 2110; MS3): `core.ledger.loan.view` (M13.05). From MS3 rows on 1100 and 2110 are also pulled for holders of `core.sales.sale.view` or `core.sales.collection.view` (M12.01, M12.02) | Full (current balances) |
| `activity` (type `machine_use`) | `agri.labor` (type), through `core.operation` | create, update, transition (cancel); the op carries the `charge` block and the client IDs and numbers of its linked voucher | `agri.labor.machine_use.view` | 400 days |
| `voucher` (types `expense` and `income` linked to `machine_use`) | `agri.labor` (through the `activity` op) | — (created, replaced and reversed only by `create`, `update` and `transition` ops of the `activity`, whose payload carries `charge`) | `agri.labor.machine_use.view` | 400 days |
| `voucher` (type `harvest`) | `agri.harvest` | create, reverse | `agri.harvest.harvest.view` | 400 days |
| `attachment` (changed row) | `core.document` | adds update (caption, M05.04) | `core.document.document.view` | Unchanged |

### Permission keys introduced

| Module | Keys |
|---|---|
| `agri.farm` | `farm.view`, `farm.update`, `plot.view`, `plot.create`, `plot.update`, `plot.delete`, `plot.export` (M05.01, M05.02); `lease.view`, `lease.create`, `lease.update`, `lease.export` (M05.03; also the keys of the schedule type `lease_due`) |
| `agri.crop_cycle` | `schedule.export` (M06.04). The `cycle.*`, `activity.*` and other `schedule.*` keys were declared in Part 3a and are used here |
| `agri.labor` | `worker.view`, `worker.create`, `worker.update`, `worker.export`; `attendance.view`, `attendance.create`, `attendance.update`, `attendance.update_own`, `attendance.reverse`, `attendance.export`; `wage.view`, `wage.pay`, `wage.reverse`, `wage.export` (M07.01, M07.02); `machine.view`, `machine.create`, `machine.update`, `machine.export`; `machine_use.view`, `machine_use.create`, `machine_use.update`, `machine_use.update_own`, `machine_use.reverse`, `machine_use.export` (M07.04) |
| `agri.harvest` | `harvest.view`, `harvest.create`, `harvest.reverse`, `harvest.export` (M08.01; no update key: a harvest is corrected by "ঠিক করুন") |
| `core.party` (MS2 subset, M07.01; M10 adds the rest in MS3) | `party.view`, `party.create`, `party.update` |
| Platform | `admin.crop_task_template.view`, `admin.crop_task_template.update`, `admin.crop_task_template.approve` (M06.04) |

Role mapping of the business keys (✓ = granted by the system role):

| Key | Owner | Manager | Data entry | Viewer |
|---|---|---|---|---|
| `agri.farm.farm.view` | ✓ | ✓ | ✓ | ✓ |
| `agri.farm.farm.update` | ✓ | ✓ | — | — |
| `agri.farm.plot.view` | ✓ | ✓ | ✓ | ✓ |
| `agri.farm.plot.create` | ✓ | ✓ | ✓ | — |
| `agri.farm.plot.update` | ✓ | ✓ | — | — |
| `agri.farm.plot.delete` | ✓ | — | — | — |
| `agri.farm.plot.export` | ✓ | ✓ | — | ✓ |
| `agri.farm.lease.view` | ✓ | ✓ | — | ✓ |
| `agri.farm.lease.create`, `.update` | ✓ | ✓ | — | — |
| `agri.farm.lease.export` | ✓ | ✓ | — | ✓ |
| `agri.crop_cycle.schedule.export` | ✓ | ✓ | — | ✓ |
| `core.party.party.view` | ✓ | ✓ | ✓ | ✓ |
| `core.party.party.create` | ✓ | ✓ | ✓ | — |
| `core.party.party.update` | ✓ | ✓ | — | — |
| `agri.labor.worker.view` | ✓ | ✓ | ✓ | ✓ |
| `agri.labor.worker.create` | ✓ | ✓ | ✓ | — |
| `agri.labor.worker.update` | ✓ | ✓ | — | — |
| `agri.labor.worker.export` | ✓ | ✓ | — | ✓ |
| `agri.labor.attendance.view` | ✓ | ✓ | ✓ | ✓ |
| `agri.labor.attendance.create` | ✓ | ✓ | ✓ | — |
| `agri.labor.attendance.update`, `.update_own`, `.reverse` | ✓ | ✓ | — | — |
| `agri.labor.attendance.export` | ✓ | ✓ | — | ✓ |
| `agri.labor.wage.view` | ✓ | ✓ | ✓ | ✓ |
| `agri.labor.wage.pay` | ✓ | ✓ | ✓ | — |
| `agri.labor.wage.reverse` | ✓ | ✓ | — | — |
| `agri.labor.wage.export` | ✓ | ✓ | — | ✓ |
| `agri.labor.machine.view` | ✓ | ✓ | ✓ | ✓ |
| `agri.labor.machine.create` | ✓ | ✓ | ✓ | — |
| `agri.labor.machine.update` | ✓ | ✓ | — | — |
| `agri.labor.machine.export` | ✓ | ✓ | — | ✓ |
| `agri.labor.machine_use.view` | ✓ | ✓ | ✓ | ✓ |
| `agri.labor.machine_use.create` | ✓ | ✓ | ✓ | — |
| `agri.labor.machine_use.update`, `.reverse` | ✓ | ✓ | — | — |
| `agri.labor.machine_use.update_own` | ✓ | ✓ | ✓ | — |
| `agri.labor.machine_use.export` | ✓ | ✓ | — | ✓ |
| `agri.harvest.harvest.view` | ✓ | ✓ | ✓ | ✓ |
| `agri.harvest.harvest.create` | ✓ | ✓ | ✓ | — |
| `agri.harvest.harvest.reverse` | ✓ | ✓ | — | — |
| `agri.harvest.harvest.export` | ✓ | ✓ | — | ✓ |

Why Data entry has `update_own` on machine use but not on attendance: `update_own` applies only while no voucher is linked (FR-M41.02-06). A machine used on the farm's own crops posts nothing, so the right is useful there; on attendance it would cover only zero-wage rows, and §2.3 gives Data entry no E on that row.

Platform keys (Part 1 §2.4 roles):

| Key | Super | Operations | Support | Content | Rollout | Finance | Verification |
|---|---|---|---|---|---|---|---|
| `admin.crop_task_template.view` | ✓ | ✓ | ✓ | ✓ | — | — | — |
| `admin.crop_task_template.update` | ✓ | — | — | ✓ | — | — | — |
| `admin.crop_task_template.approve` | ✓ | — | — | ✓ | — | — | — |

### Page list additions and changes (§4.3)

| Page | Change |
|---|---|
| PG-A16 | Roles O M → O M D V (D and V read only). Header with cover photo; land card by ownership with under crop, planned and free; main crops card; facts card; "বদলান" online only (M05.01) |
| PG-A17 | Summary strip of land by ownership; filter "পুরনো মাপে"; search by mouza and dag; current crop on each card; "নতুন মাপে হিসাব" in the ⋮ menu (M05.02). Lease state chip ("শেষ হচ্ছে", "মেয়াদ শেষ"), "{n}টি কাগজ বাকি" badge and the plot's main photo (M05.03, M05.04) |
| PG-A18 | Sections জমি, কীভাবে আছে, কোথায়, আরও তথ্য; live শতাংশ estimate; confirmation when the area falls below land under crop; same-dag warning; reachable from the cycle form's plot picker (M05.02). Section "খাজনা" for leased plots (with `agri.farm.lease.create`) and the borga terms: share, share of, costs the landlord bears, other terms (M05.03) |
| PG-A19 | Line "চাষ চলছে · পরিকল্পনায় · ফাঁকা"; sections এখনকার চাষ, আগের চাষ, কাগজপত্র, তথ্য; "ম্যাপে দেখুন"; "নতুন চক্র" (M05.02). Terms card with the next rent (holders of `agri.farm.lease.view`), "নবায়ন", "জমি ফেরত দিয়েছি", "আগের শর্ত", the landlord's share due per cycle (M05.03); tab "কাগজ ও ছবি" with the paper checklist and up to 5 captioned photos (M05.04). Profit by plot comes with M33.02 in MS3 |
| PG-A20 | Views "তালিকা" and "মৌসুমের ছক" (plots × খরিফ-২, রবি, খরিফ-১ of a crop year); crop year chooser; "আগের বছরের মতো" plan copy; filters crop year, season, status, plot, crop; cost on the card only with `core.ledger.ledger.view` (M06.01) |
| PG-A21 | Season suggested from the planned start; crop year shown; area check against the plot and overlapping cycles; planned start required; borga landlord and share section; warning when the cycle runs past the lease end (M06.01, M05.03). Task list suggestion with its checklist, "অন্য তালিকা", "কোনো তালিকা নয়" (M06.04) |
| PG-A22 | Cards: cost to date and budget used (with `core.ledger.ledger.view`), harvested against expected, area sown against area cultivated, landlord's share due on borga; per-type summary lines on the কাজ tab; ⋮ actions শুরু, ফসল তোলা শুরু, শেষ, বাদ, আবার চালু (M06.01, M06.02). Tab "ক্যালেন্ডার" with the planned-vs-actual summary and tasks; "তালিকা থেকে কাজ যোগ", "তালিকা বদলান", "তালিকা হিসেবে রাখুন" (M06.04). Tab ফসল: harvests with totals per item, landlord's share due, store per harvest (M08.01, M08.03). Worker-days and wages of the cycle (M07.02). Sales and profit cards come with M08.04 and M12 in MS3 |
| PG-A23 | Crop type chips ordered by planting method with "আরও"; plot fixed to the cycle's plot except for a seedbed; quantity only for seedbed, sowing, transplanting (area) and irrigation (hours); follow-up offers to attendance and machine hire (M06.02). Machine section for type `machine_use`: kind of use, machine, owner or hirer with quick add, cycle, kind of work, hours, charge by hour, area or fixed, rate, total, paid or received now, account (M07.04). Inputs used from stock are MS3 (M06.03) |
| PG-A24 | Agenda grouped by day (আজ, coming days, করা হয়নি); filters plot, cycle, kind, work, status; expected dates beyond the horizon shown dashed; tap opens the activity form prefilled (M06.04) |
| PG-A25 | Workers with daily wage, worker-days this month and balance (বাকি or অগ্রিম; in MS2 from 2020, from MS3 the net of 2020 and 1110, FR-M07.03-14); filters সবাই · বাকি আছে · ছেড়ে দিয়েছে; worker detail with call button (last 4 digits only for Viewer), running statement, "হাজিরা লিখুন", "মজুরি দিন", "ছেড়ে দিয়েছে" and "আবার কাজে নিন"; menu "মজুরি দেওয়ার দিন" (owner, online) (M07.01, M07.02) |
| PG-A26 | Header adds plot, work and "খামারের সাধারণ কাজ" (no cycle); rows add headcount, pay basis (day or contract) and "এখনই দিলাম" with the account; totals; an online save is one transaction (M07.02) |
| PG-A27 | Unchanged (MS3, M07.03). In MS2 wages are paid from PG-A25 |
| PG-A28 | Tabs "যন্ত্র" (own and rented-in machines with hours this month) and "ব্যবহার" (use log with filters). Machine detail: M33.01 fields, hours by kind of use, hire income, amount due from hirers, recent uses, papers (M34.01); "নতুন যন্ত্র" and "ব্যবহার লিখুন" (M07.04) |
| PG-A29 | Lines for the main crop and by-products, store per line (default rule, "মাঠে রেখেছি"), landlord's share note on borga cycles, value "আনুমানিক" when the phone can compute it, over-plan warning; "বাতিল" and "ঠিক করুন" (Owner, Manager) on a saved harvest; no edit. Lot number only from MS3 (M08.01, M08.03) |
| PG-A31 | Chip "মাঠে আছে {days} দিন" for items with a balance in a `field` store (M08.03) |
| PG-A35 | Store detail: current balances, harvests into the store, "অন্য গুদামে সরান" (M08.03) |
| PG-W04 | Table with a totals row per ownership; farm summary panel and facts editing; CSV export without GPS (M05.01, M05.02). Tab "লিজ ও বর্গা" (register, export with `agri.farm.lease.export`) and column "কাগজ বাকি" (M05.03, M05.04) |
| PG-W05 | Season plan grid with season totals (cycles, budget); comparison of two cycles by cost per account (cost only with `core.ledger.ledger.view`) (M06.01) |
| PG-W06 | Activities of all cycles by date; filters cycle, plot, type, dates; export with `agri.crop_cycle.activity.export` (M06.02) |
| PG-W07 | Month grid with up to 4 chips per day and "আরও {n}টি কাজ"; side panel; filters as PG-A24; CSV and PDF export (M06.04) |
| PG-W08 | Week from Saturday to Friday; cell form; day and week totals; balances and "মজুরি দিন" (M07.02) |
| PG-W09 | Machines table with hours and hire income for a period; use log with filters for machine, kind of use, cycle, party and dates, with totals; CSV and PDF export, online only (M07.04) |
| PG-W10 | Web harvest list and form with the same rules; lots from MS3 (M08.01, M08.03) |
| PG-W11 | Store detail adds harvests into the store and "অন্য গুদামে সরান" (M08.03) |
| PG-D08 | New tab "কাজের তালিকা": lists by crop and season, versions, draft, approval by a second admin, archive (M06.04) |
| Party quick add | One shared bottom sheet (name, number, village, role) with the similar-name and same-number checks, used by the plot form (landlord), PG-A26 (worker) and PG-A28 (machine owner or hirer); no page ID (M07.01) |

### Notification IDs reserved (full specification in Part 6 §7)

| ID | Event | Channel | Sub-modules |
|---|---|---|---|
| NTF-19 | Lease ending: `lease.ending_notice_days` before `lease_to`, and the day after `lease_to` if the lease was neither renewed nor returned | In-app (plot and date) and push (count only), group `reminders`, holders of `agri.farm.lease.view`; template `reminder.lease_ending` | M05.03 |
| NTF-20 | Pay day: wages still owed (07:00 on the business's pay day) | In-app with the total (from MS3 net of advances per worker, FR-M07.03-14) and push without amounts, holders of `agri.labor.wage.pay`; group `reminders` | M07.02, M22.02 |
| NTF-10 (scope) | Now also: `party_balances` differed from `ledger_lines` and was rebuilt | Admin in-app | M07.01 |

Crop task reminders use NTF-14 and lease rent reminders NTF-18 (Part 3a).

### Corrections made to Part 1, Part 2a, Part 2b and Part 3a

Folded into the earlier parts in v0.2; see the correction history (Part 6c, Appendix B, which keeps every row with its fold status).

## New open issues in this part

| OI | Question | Why it matters | Blocks | Options and recommendation | Decision owner | Needed before | Source |
|---|---|---|---|---|---|---|---|
| OI-73 | Which farm facts belong in the farm profile? Proposed: farming since, family members working, usual market, a note. Should the government farmer card number, a farm size class by land area, or the homestead area be added? | Lenders and agriculture officers may ask for them; an ID number is personal data under the 2026 Act [UNVERIFIED]; size-class limits are census definitions that need a source | M05.01 | Recommend: the four proposed facts in R1; ask in pilot interviews what officers and lenders ask for; add an ID number only after the lawyer confirms consent and storage; add a size class only with a cited source for its limits | Product owner (lawyer for ID numbers) | Build of M05.01 in MS2 | New |
| OI-74 | Should a plot's area be enterable in two units at once ("২ বিঘা ৫ কাঠা")? | Farmers often say land this way; one unit forces a mental conversion and invites errors | M05.02, M04.03 | (a) One unit per plot in R1, as specified (recommended), measured in the pilot; (b) up to two parts, both converted to শতাংশ and summed, stored as two value-unit pairs. Both need the regional factors of OI-05 | Product owner | Pilot | New |
| OI-75 | Which land arrangements beyond cash rent and a percentage borga share must R1 record, and how: a lump sum that is returned when the land is given back (local names vary) [UNVERIFIED], rent paid as a fixed quantity of crop, and borga where the landlord bears part of the costs? | A returned lump sum is money lent, not rent (an asset, not 5170); rent in crop is a stock-out, not cash; cost sharing changes the cycle's cost | M05.03, M13.03, M08.05 | (a) R1: cash rent and percentage share only, other arrangements kept as notes; (b) add a refundable-deposit kind and a fixed-crop rent in R1. Recommend (a), collect real cases in the pilot, add (b) in R2 if common; costs the landlord bears stay information only | Accountant (G4), product owner | MS3 | New |
| OI-76 | How is lease rent assigned to crop cycles, and is rent paid a year in advance an expense when paid or a prepaid amount used up over the year? | Cycle profit includes or leaves out rent; one yearly payment may cover two or three cycles | M05.03, M13.03, M13.07, M33.02 | (a) expense when paid with `asset_id` only, so rent shows in plot profit (M33.02) but not cycle profit; (b) the payer picks a cycle, with split lines allowed; (c) prepaid, released to cycles by days or area-days. Recommend (b) with the plot's active cycle suggested, falling back to (a); (c) in R2 | Accountant (G4) | MS3 | New |
| OI-77 | Landlord's share: which quantity (as weighed at the threshing floor, all grades), whether by-products count, rounding, and at what value the handed-over share is posted (item average or the borga cycle's own harvest cost)? | Disputes with the landlord; valuing the share at an average blended from several cycles distorts the borga cycle's profit | M05.03, M08.01, M08.05, M13.07 | Recommend: the recorded harvest quantity, all grades; by-products per `share_applies_to`; round₃ on the cycle total (BR-M05.03-05); value at the item's moving average, as M08.05 does (BR-M08.05-02), because lots carry no cost of their own (M09.03) and so cannot give the cycle's own harvest cost; OI-77 stays open for G4 on this valuation | Accountant (G4), product owner | MS3 | New |
| OI-78 | Should a crop cycle whose area, together with other open cycles on the same plot and dates, exceeds the plot be refused or only warned? | Mixed crops (সরিষা with মসুর) and relay crops are real and use the same land twice; a hard block stops them, no check lets typing mistakes through | M06.01 | (a) refuse any total above the plot; (b) refuse only one cycle above the plot, warn on overlaps; (c) no check. Recommend (b) | Product owner | MS2 | New |
| OI-79 | Are the season windows (খরিফ-২ from 16 July, রবি from 16 October, খরিফ-১ from 16 March) and a crop year starting 16 July right for the pilot area, and should they be per region? | Season suggestion, crop year of each cycle and the season plan depend on them | M06.01, M06.04 | (a) one national setting, editable by the admin; (b) per upazila. Recommend (a) for R1, checked with DAE extension staff in `<pilot upazila>` [UNVERIFIED] | Product owner, agronomy adviser | MS2 | New |
| OI-80 | May Data entry members see a cycle's cost to date and budget used? | Part 1 PG-A20 shows cost on the cycle card to all roles, while §2.3 gives Data entry no reports; if cost is hidden, harvest values (M08.01) and stock values (M09.01), which Data entry sees, still show much of it, so decide them together | M06.01, PG-A20, PG-A22 | (a) hide cost from Data entry (gate on `core.ledger.ledger.view`); (b) show it to all; (c) a new view key for cycle cost in `agri.crop_cycle`. Recommend (a) | Product owner, pilot farmers | MS2 | New |
| OI-81 | Who writes and who checks the crop task lists (days, repeats, expected work) for the pilot crops, from which published guides? | Wrong timings harm crops and trust; the SRS samples are placeholders | M06.04 (platform lists), PG-D08 | Recommend: lists only for the pilot crops (Aman and Boro rice, potato) at first, drafted by the content admin from the national research institutes' and DAE's published guides, checked by a named agronomist before approval; until then no platform list is offered and farmers use hand-made tasks | Product owner, agronomy adviser | MS2 pilot | New |
| OI-82 | Approve the on-time window (± 2 days) and whether farmers see a score ("৬/৮", 75%) or only counts | A strict window or a visible score may discourage farmers; too loose makes the comparison meaningless | M06.04, M06.01 | Recommend: ± 2 days, counts and the fraction shown, the percentage only on the web; review after one pilot season | Product owner | MS2 | New |
| OI-83 | Should wages for work on the whole farm, with no crop cycle, be spread over the cycles? | Unspread, they lower the farm's profit but no crop's profit; spread, each crop's cost is fuller but depends on a key (area, days) the farmer may not accept | M07.02, M13.07, M08.04 | (a) Keep them as farm overhead in R1 (recommended); (b) spread by cultivated area at cycle completion; (c) let the user move a row to a cycle later by editing it (already possible; replaces the wage bill) | Accountant (G4), product owner | MS3 (M08.04 crop-wise cost) | New |
| OI-84 | Keep one mobile number per active party, and how should a person entered twice be joined? | Families often share one phone; offline duplicates carry wages on both records; ledger lines are insert-only, so joining needs a design | M07.01, M10 (MS3), M25.03 | Recommend: keep the number unique per active party, with "নম্বর ছাড়া যোগ করুন" for shared phones; the M10.01 merge (FR-M10.01-10, MS3) sets the duplicate's `merged_into_id` to the survivor and posts one `party_merge` entry that moves each of its balances to the survivor, without rewriting earlier ledger lines (BR-M10.01-08); reports then show the survivor | Product owner, accountant | M10 build (MS3) | OI-08 |
| OI-85 | What should a wage payment above the amount owed do, before and after advances (M07.03) exist? | Farmers often pay before the work is done; refusing in MS2 may push them to wrong entries; accepting mixes advances into 2020 | M07.02, M07.03 | Recommend: MS2 refuses online and flags offline (as written); from MS3 the excess is offered as a wage advance (WA, Dr 1110) in the same save | Accountant (G4), product owner | MS3 | New |
| OI-86 | Approve the account headings for hired machine work: tilling → 5160, irrigation → 5130, carrying → 5200, all other work → 5150; hire out → 4030 | The crop cost report by heading (M08.04) and how the accountant reads farm costs depend on it | M07.04 | Recommend as written. The kind of work chooses the heading, not the user; review after the first pilot season | Accountant (G4) | MS2 | New |
| OI-87 | When a farmer uses an own machine on own crops, should the crop be charged an internal hire (Dr 5150 on the cycle / Cr 4030 on the machine), or should the machine's running costs be tagged to the crop when they are entered? | Without either, a crop worked by an own machine looks cheaper than one that hired a machine. An internal charge invents income the farm never earned | M07.04, M13.03, M33.02 | Recommend: no internal charge in R1. Fuel and repair entries (M13.03, MS3) carry the cycle as `operation_id` and the machine as `asset_id`. Add an hour-based share of machine costs later if pilot farmers ask | Accountant (G4), product owner | MS3 | New |
| OI-88 | How is a harvest valued when it arrives through sync after its crop cycle was completed or abandoned? | The completion true-up has already run; valuing the late harvest by the formula would move cost the true-up left on the cycle, and the average cost of the crop changes either way | M08.01, M13.07, M41.01 | (a) zero value, flagged, owner may reopen and complete again so the true-up spreads the remaining cost; (b) the formula at processing time; (c) the cycle's average harvest unit cost. Recommend (a) | Accountant (G4) | MS2 | New |
| OI-89 | How is weight lost while paddy dries after harvest recorded? | The harvest is weighed wet or dry; the stock and the cost per মণ are wrong until the loss is entered, and the account decides whether the loss is production cost | M08.01, M09.02, M08.05 | (a) weigh after drying, no loss entry; (b) M09.02 `adjust_out` with reason "শুকানোর ঘাটতি" (5910, not production cost); (c) a dedicated movement kind posted as production cost of the cycle. Recommend (b) in MS2; revisited with M08.05 in MS3: drying loss stays an M09.02 `adjust_out` with the reason "শুকানোর ঘাটতি", and M08.05 has no drying-loss use (M08.05 item 1) | Accountant, product owner | MS3 | New |
| OI-90 | Are grade and moisture recorded once per harvest or per harvest line? | Farmers who sort crop into grades on the same day must enter several harvests; lots (MS3) carry one grade each | M08.01, M08.02 | (a) per harvest (Part 1 field definitions, entity `voucher`); (b) per line, which needs field definitions on voucher lines. Recommend (a) in R1, review with pilot use | Product owner | MS3 | New |
| OI-91 | Should R1 record land the farmer owns but gives to someone else on lease or borga (rent or a crop share received)? | The R1 ownership values describe only land the farmer holds; land given out counts as "নিজের" and looks free in the land totals (M05.01), and rent or a share received has no place | M05.01, M05.03, M13.03 | (a) R1: keep it as an own plot with a note, no cycle; rent received is income through M13.03 (MS3); (b) add a "given out" state with the tenant as counterparty and its own totals line. Recommend (a), and (b) in R2 if pilot farmers give land out often; ask together with OI-23 | Product owner, accountant | MS3 | New |

---

End of Part 3b. Reply "continue" for Part 4: §3 features for MS3 (M10 Party, M11 Purchase, M12 Sales, the rest of M13 Accounting, M06.03 input use, M07.03 wage advances, M08.02, M08.04 and M08.05 lots, yield and other use of crop, M09.03, M09.04, M25.04, M33.02).
