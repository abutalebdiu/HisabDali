# Software Requirements Specification

## HisabDali (হিসাবডালি) — Release 1 (SME Core, Agriculture, AI entry beta)

### Part 6a of 6 — §6 Reports and outputs · §7 Notifications · §8 Integrations

| Item | Value |
|---|---|
| Document | SRS-R1, Part 6a of 6 |
| Version | 0.3, draft for review (corrections folded in v0.2, fold-review fixes in v0.3; see the version history in Part 1) |
| Date | 12 December 2026 (v0.1: 10 December 2026) |
| Builds on | [Part 1](SRS_R1_Part1.md) to [Part 5b](SRS_R1_Part5b.md): all 115 R1 sub-modules (OI-01 to OI-154, NTF-01 to NTF-37, RPT-01 to RPT-19) |
| Status | Draft. Nothing here is approved until the product owner signs it off (OI-02). |
| New open issues in this part | OI-155 to OI-161 |
| Next part | [Part 6b](SRS_R1_Part6b.md): §9 Security, §10 NFR, §11 Testing |

Part 6 holds the sections that cut across all features. It uses the names, keys, IDs and sample data of Parts 1 to 5b without change; where it found a mistake in an earlier part, the fix was listed under "Corrections made to earlier parts" at the end of this part and is folded into that part since v0.2 (history: Appendix B of Part 6c). Part 6 is split into three files at section boundaries: 6a (§6–§8), 6b (§9–§11) and 6c (§12–§14 and the checklist).

---

## 6. Reports and outputs

This section collects every R1 report, dashboard card and printed document in one place, so that a developer and a tester can build and check them from one text. The features that own the figures stay the source of every formula (M13.02, M13.04, M13.06, M10.02, M33.02, M08.04, M06.04, M12.04, M23.01 to M23.04, M23.06). This section restates those formulas, adds the layouts, sort orders, export details and printed documents that Part 1, M12.04 and the M23.06 registry promised to Part 6, and cites the source rule for each figure. Additions are tagged [PROPOSED] and get IDs that continue the series of the feature that owns them (listed in §6.17).

### 6.1 Scope, sources and how to read this section

#### 6.1.1 What the prompt asks for, and where it is

| Prompt item | Report or output | Registry ID | Owning feature | Section |
|---|---|---|---|---|
| Report contract, export, offline, permissions, reconciliation for all reports | Rules common to every report | — | M23.06 | §6.3 |
| Profit and loss by business, crop cycle, plot, machine, store | লাভ-ক্ষতি | RPT-01 | M13.06 | §6.4.1 |
| Profit by asset | সম্পদ অনুযায়ী লাভ-ক্ষতি | RPT-02 | M33.02 | §6.4.2 |
| Cashbook | ক্যাশবুক | RPT-03 | M13.02 | §6.4.3 |
| Trial balance | রেওয়ামিল | RPT-06 | M13.01, M23.02 | §6.4.4 |
| Account statement | খাতের খতিয়ান | RPT-07 | M13.01, M23.02 | §6.4.5 |
| Expenses | খরচের রিপোর্ট | RPT-09 | M23.02 | §6.4.6 |
| Sales | বিক্রির রিপোর্ট | RPT-08 | M23.02 | §6.5.1 |
| Stock | মজুদের রিপোর্ট | RPT-10 | M23.02 | §6.5.2 |
| Receivables and payables, with ageing | পাওনা-দেনা | RPT-04 | M13.04 | §6.6.1 |
| Party ledger | বাকি খাতা | RPT-05 | M10.02 | §6.6.2 (report), §6.13 (statement layout) |
| Crop-cycle cost and yield | ফসলের খরচ ও ফলন | RPT-11 | M08.04, M23.01 | §6.7.1 |
| Planned vs actual | পরিকল্পনা বনাম কাজ | RPT-13 | M06.04 | §6.7.2 |
| Location-wise report (M23.04) | এলাকা অনুযায়ী বিক্রি ও পাওনা; এলাকাভিত্তিক প্ল্যাটফর্ম রিপোর্ট | RPT-14, RPT-15 | M23.04 | §6.8 |
| Combined summary | সব ব্যবসা মিলিয়ে | RPT-16 | M01.04, M13.06, M23.03 | §6.9.1 |
| Dashboard cards (M23.03) | হোমের কার্ড | cards of BR-M23.06-07 | M23.03 | §6.9.2 |
| Rules common to every printed document | Renderer, page, header, footer, language, sharing | — | M12.04 | §6.10 |
| Sale memo, money receipt, return receipt | বিক্রির মেমো, টাকা পাওয়ার রসিদ, ফেরতের রসিদ | RPT-17 | M12.04 | §6.11 |
| Purchase memo | কেনার মেমো, টাকা দেওয়ার রসিদ, কেনা-ফেরতের রসিদ | RPT-18 | M11.01 to M11.03 (figures), this section (layout and endpoint) | §6.12 |
| Party statement | হিসাবের কাগজ | part of RPT-05 | M10.02 | §6.13 |
| Wage slip (M07.02) | মজুরির কাগজ | RPT-19 | M07.02, M07.03 (figures), this section (layout and endpoint) | §6.14 |
| Crop-cycle summary | ফসলের চক্রের সারাংশ | RPT-12 | M23.01 | §6.15 |
| Thermal printer as an open issue | Narrow receipt layout; direct printing | — | M12.04 | §6.16 (OI-21) |

"Report" in this section means a registry entry of kind `report`, read on a screen and exported as a file. "Document" means an entry of kind `document`, made from one record and handed to another person: a memo, a receipt, a statement, a wage slip or a summary sheet (BR-M23.06-01, FR-M23.06-14).

#### 6.1.2 Sample data

All examples use the sample farm and the December 2026 storyline of Part 4a: business "রহিম খামার" (`…f001`), owner রহিম, manager সেলিম, phones K7Q2 and M3XR, web SRV0, fiscal year 2026–27, lock date 30/11/2026. Unless a row says otherwise, a report is read on 21/12/2026 at 08:00 for the period 01/12/2026–21/12/2026 (`this_month`), when no line is yet dated 21/12/2026 (BR-M23.03-03). An example marked "what-if" is not part of the storyline balances and is taken from the feature named. The business address is the Part 2a sample: "উত্তর পাড়া", `<sample village>`, `<pilot upazila>`. A party's village is shown as `{গ্রাম}` and the last 4 digits of a party's number as `{শেষ ৪ অঙ্ক}`, because the storyline does not give them. The product name is HisabDali (হিসাবডালি). The document previews use the name in the document's language.

#### 6.1.3 Reading the report specifications

Each report in §6.4 to §6.9 follows the same order:

1. A fact table: purpose, owning feature, screens, API, export, permission keys and roles, formats, offline mode, reconciliation rule.
2. Filters with their defaults.
3. Sorting and grouping.
4. Columns: Bangla and English label, API field, formula, and whether the column needs the money permission.
5. Totals.
6. A worked storyline example with its arithmetic, and the reconciliation check worked through.

Each document in §6.11 to §6.15 gives its endpoint, its permission, its field list (block, field, source, format) and a Bangla mock-up with storyline data. Mock-ups are monospace sketches: the widths are indicative, because Bangla letters have no fixed width. The field tables, not the sketch spacing, are binding.

### 6.2 Report and document catalogue

The registry of M23.06 (BR-M23.06-01) is the master list.

BR-M23.06-11. Roles per report. This table adds the roles that the Part 1 §2.3 role templates give through the keys, so that a tester can check every role without opening each feature. It adds no key and changes no role; it is derived from the permission tables of the owning features. "✓" means the role holds the view key (and, for documents, the share key) in the default template; custom roles follow their keys.

| ID | Key | Name (BN / EN) | Kind | View key · money key · export key | O | M | D | V | Formats | Offline |
|---|---|---|---|---|---|---|---|---|---|---|
| RPT-01 | `core.ledger.profit_loss` | লাভ-ক্ষতি / Profit and loss | report | `core.ledger.profit.view` · — · `core.ledger.profit.export` | ✓ | ✓ | — | ✓ | pdf, xlsx | Local |
| RPT-02 | `core.asset.profit_by_asset` | সম্পদ অনুযায়ী লাভ-ক্ষতি / Profit by plot, machine and store | report | `core.ledger.profit.view` and the asset type's view key · — · `core.ledger.profit.export` (through RPT-01 with the split) | ✓ | ✓ | — | ✓ | pdf, xlsx | Local |
| RPT-03 | `core.ledger.cashbook` | ক্যাশবুক / Cashbook | report | `core.ledger.ledger.view` · — · `core.ledger.cashbook.export` | ✓ | ✓ | — | ✓ | pdf, xlsx | Local (day view); range view web only |
| RPT-04 | `core.ledger.dues` | পাওনা-দেনা / Receivables and payables | report | `core.ledger.dues.view` · — · `core.ledger.dues.export` | ✓ | ✓ | — | ✓ | csv, pdf | Local |
| RPT-05 | `core.party.ledger` | বাকি খাতা ও হিসাবের কাগজ / Party ledger and statement | report | `core.party.ledger.view` · — · `core.party.ledger.export` | ✓ | ✓ | ✓ (view only) | ✓ | pdf, text | Local |
| RPT-06 | `core.ledger.trial_balance` | রেওয়ামিল / Trial balance | report | `core.ledger.ledger.view` · — · `core.ledger.ledger.export` | ✓ | ✓ | — | ✓ | pdf, xlsx | Local |
| RPT-07 | `core.ledger.account_statement` | খাতের খতিয়ান / Account statement | report | `core.ledger.ledger.view` · — · `core.ledger.ledger.export` | ✓ | ✓ | — | ✓ | pdf, xlsx | Local |
| RPT-08 | `core.report.sales` | বিক্রির রিপোর্ট / Sales report | report | `core.report.sales.view` · `core.ledger.ledger.view` · `core.report.sales.export` | ✓ | ✓ | — | ✓ | pdf, xlsx, csv | Local |
| RPT-09 | `core.report.expense` | খরচের রিপোর্ট / Expense report | report | `core.report.expense.view` · — · `core.report.expense.export` | ✓ | ✓ | — | ✓ | pdf, xlsx, csv | Local |
| RPT-10 | `core.report.stock` | মজুদের রিপোর্ট / Stock report | report | `core.report.stock.view` · `core.ledger.ledger.view` · `core.report.stock.export` | ✓ | ✓ | — | ✓ | pdf, xlsx, csv | Local (as of today) |
| RPT-11 | `agri.harvest.crop_results` | ফসলের খরচ ও ফলন / Crop cost and yield | report | `agri.crop_cycle.cycle.view` · `core.ledger.ledger.view` · `agri.crop_cycle.cycle.export` | ✓ | ✓ | ✓ (quantities only, no export) | ✓ | pdf, xlsx | Local |
| RPT-12 | `agri.harvest.cycle_summary` | ফসলের চক্রের সারাংশ / Crop cycle summary sheet | document | `agri.crop_cycle.cycle.view` · `core.ledger.ledger.view` · `agri.crop_cycle.cycle.export` | ✓ | ✓ | — | ✓ | pdf, png | Local (made on the phone) |
| RPT-13 | `agri.crop_cycle.plan_vs_actual` | পরিকল্পনা বনাম কাজ / Planned vs actual | report | `agri.crop_cycle.schedule.view` · — · `agri.crop_cycle.schedule.export` | ✓ | ✓ | ✓ (view only) | ✓ | pdf, xlsx | Local |
| RPT-14 | `core.report.sales_by_area` | এলাকা অনুযায়ী বিক্রি ও পাওনা / Sales and receivables by area [PROPOSED, OI-13] | report | `core.report.area.view` · — · `core.report.area.export` | ✓ | ✓ | — | ✓ | pdf, xlsx, csv | None (online only) |
| RPT-15 | `core.report.platform_by_location` | এলাকাভিত্তিক প্ল্যাটফর্ম রিপোর্ট / Location-wise platform report | report (platform) | `admin.location_report.view` · — · `admin.location_report.export` | Admin roles of §2.4 (Super, Operations, Rollout, Finance view; export narrower) | | | | xlsx, csv | Admin web |
| RPT-16 | `core.report.combined_summary` | সব ব্যবসা মিলিয়ে / Combined summary | report (user) | `core.report.summary.view` in each business · — · none | ✓ | ✓ | — | ✓ | — | Last copy |
| RPT-17 | `core.sales.memo` | বিক্রির মেমো, টাকা পাওয়ার রসিদ, ফেরতের রসিদ / Sale memo, money receipt, return receipt | document | `core.sales.memo.share` and the voucher type's view key · — · `core.sales.memo.share` | ✓ | ✓ | ✓ | — | pdf, png | Local (made on the phone) |
| RPT-18 | `core.purchase.memo` | কেনার মেমো / Purchase memo (with payment note and purchase-return note) | document | `core.purchase.purchase.view` · — · `core.purchase.memo.share` [PROPOSED] | ✓ | ✓ | ✓ | — | pdf, png | Local (made on the phone) |
| RPT-19 | `agri.labor.wage_slip` | মজুরির কাগজ / Wage slip | document | `agri.labor.attendance.view` · `agri.labor.wage.view` (see §6.14; folded into the earlier parts in v0.2) · `agri.labor.wage_slip.share` [PROPOSED] | ✓ | ✓ | — | — | pdf, png | Local (made on the phone) |

Notes on the table:

- RPT-05 for Data entry: the key `core.party.ledger.view` is held by all four roles, so Data entry may open PG-A38 and sees the lines of the accounts its keys allow (FR-M10.02-05); sharing the statement needs `core.party.ledger.export`, which Data entry does not hold.
- RPT-11 for Data entry: quantities only (FR-M08.04-17, BR-M23.06-06); Data entry holds no export key.
- RPT-18 view key: Part 4a defines `core.purchase.purchase.view` only; supplier payments and purchase returns have no view key of their own, so the same key opens all three documents (§6.12).
- RPT-19 view: every role holds `agri.labor.attendance.view`, but only Owner and Manager hold `agri.labor.wage_slip.share`; Data entry and Viewer may see the worker's figures on PG-A25 to PG-A27 without making the slip.

Dashboard cards are listed in §6.9.2.

### 6.3 Rules common to every report

#### 6.3.1 The report contract

Every `report` entry follows BR-M23.06-04. In short, with the place each rule is applied in this section:

| # | Rule (BR-M23.06-04) | What a developer does |
|---|---|---|
| 1 | Period presets in Asia/Dhaka (FR-M13.06-09); custom span ≤ `report.profit_max_years`; `to` ≤ today; `to` ≥ `from` | Resolve presets on the server for the request date; the phone resolves them the same way offline |
| 2 | A line counts on its `entry_date`; late lines count on their posting date; `late_entries` in the response | Show MSG-M13.06-17 when `late_entries` > 0 |
| 3 | One read-only snapshot per response; `as_of` returned | `REPEATABLE READ` read-only transaction for the whole response, including totals and every page asked with the same cursor |
| 4 | Money and quantities as strings; sums unbounded `numeric` | Never sum in floating point, never store a sum in `numeric(14,2)` |
| 5 | Totals over the whole filter; pages by `limit` (25, max 100) and `cursor` | Compute totals in the same snapshot as the first page |
| 6 | Reversals visible as own rows unless `hide_reversed` | A reversed pair inside the period nets to zero |
| 7 | Phone: synced data only, "শেষ sync {time}", unsent entries counted and never added (MSG-M13.06-04); outside the window MSG-M13.06-05 | See §6.3.7 |
| 8 | Money columns left out without `money_permission` (FR-M23.06-07) | Omit the keys from the JSON and the columns from the file; show MSG-M23.06-08 once |
| 9 | Labels from message keys; Bangla digits in Bangla | See §6.3.3 |
| 10 | Export through FR-M23.06-09; audit `<report key>.exported` without amounts | See §6.3.6 |
| 11 | Reading writes no audit event | — |
| 12 | 200,000 ledger lines a year → first page in 2 s at p95 [PROPOSED] | Use the `ledger_lines` indexes of Part 1 |

#### 6.3.2 Periods on the storyline day

Resolved on Monday 21/12/2026 (FR-M13.06-09; 09/12/2026 is a Wednesday, BR-M13.06-05, so 21/12/2026 is a Monday):

| Preset | Label | From | To |
|---|---|---|---|
| `today` | আজ | 21/12/2026 | 21/12/2026 |
| `this_week` | এই সপ্তাহ | 19/12/2026 (the latest Saturday) | 21/12/2026 |
| `this_month` | এই মাস | 01/12/2026 | 21/12/2026 |
| `this_season` | এই মৌসুম | The first day of the season window of `crop_cycle.season_windows` that contains 21/12/2026 (BR-M06.01-02) | 21/12/2026 |
| `this_fy` | এই অর্থবছর | 01/07/2026 | 21/12/2026 |
| `custom` | নিজে বাছুন | As chosen | As chosen, not after 21/12/2026 |
| `life` (crop cycle only, FR-M13.06-03) | পুরো চক্র | The cycle's first line | 21/12/2026 |

#### 6.3.3 Numbers, dates and text in reports and documents

BR-M23.06-12. Display formats. These rules apply §3.0.7, §3.0.8 and §3.0.13 to every screen, file and document of this section; the rules marked "new" are additions [PROPOSED].

| What | Stored or sent as | Shown in Bangla | Shown in English | Rule |
|---|---|---|---|---|
| Money | `"6000.00"` (2 decimals) | ৳৬,০০০.০০ | ৳6,000.00 on screens and reports; Tk 6,000.00 on English documents (FR-M12.04-04) | §3.0.7; Indian grouping BR-NUM-04 (৳১২,৩৪,৫৬৭.৮৯); always 2 decimals, also on dashboard cards (AC-M23.03-01) |
| Negative money | `"-6523.00"` | −৳৬,৫২৩.০০ in red; profit below zero is labelled "ক্ষতি ৳৬,৫২৩.০০" | −৳6,523.00 / "Loss ৳6,523.00" | BR-M13.01-01, MSG-M13.06-02 |
| Quantity | `"200.000"` (3 decimals) | ২০০ (trailing zeros hidden); ১.৫ | 200; 1.5 | §3.0.7 |
| Quantity in a sale or purchase unit | Unit typed and base quantity | ৫ মণ (২০০ কেজি) | 5 মণ (200 kg) | FR-M12.04-04 |
| Crop quantity in the display unit | kg | ২,৫০০ কেজি (৬২ মণ ২০ কেজি) | 2,500 kg (62 maund 20 kg) | 1 মণ = 40 kg (M08.04) |
| Rate | `"1200.0000"` (4 decimals) | ৳১,২০০.০০; new: shown with 2 decimals unless the third or fourth decimal is not zero, then with up to 4 (৳১৫.২৪, ৳২০.৪৮৫৮) [PROPOSED] | Same with ASCII digits | FR-M12.04-19 |
| Average cost per kg | 4 decimals | ১৫.২৪০০ in reports (cost columns keep 4 decimals) | 15.2400 | FR-M08.04-04, BR-M23.02-07 |
| Percent | Integer | ১০৪%, ৩৫% | 104%, 35% | round half up to a whole percent (FR-M08.04-05); new: a share column that does not add to 100 because of rounding is shown as rounded, without a balancing figure [PROPOSED] |
| Area | `area_dec` (4 decimals, শতাংশ) | ৩৩ শতাংশ; ১.২১ বিঘা | 33 decimals; 1.21 bigha | 1 বিঘা = 33 শতাংশ is the `<pilot upazila>` factor of BR-M04.03-01; files state the factor (FR-M23.01-07) |
| Date | ISO `2026-12-09` | ০৯/১২/২০২৬ | 09/12/2026 | §3.0.8; an optional Bangla calendar second line only after OI-19 is decided, e.g. "২৪ অগ্রহায়ণ ১৪৩৩" for 09/12/2026 under the revised Bangladesh calendar that OI-19 recommends |
| Time | ISO with +06:00 | সন্ধ্যা ৬:৪০, সকাল ৮:০০ | 6:40 pm, 8:00 am | §3.0.8 |
| Document number | `SL-26-K7Q2-0042` | Always ASCII, never translated | Same | §3.0.10 |
| Account code | `1010` | ASCII in reports and files | Same | new: codes are identifiers, like document numbers [PROPOSED] |
| Names | As entered | As entered | As entered (never transliterated) | FR-UI-14, BR-M12.04-05 |
| Mobile numbers | — | Never printed on a memo; statements show the last 4 digits only (••••৪৫২১) | ••••4521 | FR-M12.04-01, FR-M10.02-11 |
| CSV | — | ASCII digits, plain numbers (`6000.00`), dates ISO | Same | FR-M23.06-10 |
| XLSX | — | Numeric cells (2 or 3 decimals, 4 for rates and averages), date cells; Bangla labels | Same with English labels | FR-M23.06-10 |

Rounding: every line amount is round₂(qty × rate) half up (BR-NUM-01); a total is the sum of the rounded lines, never re-rounded from a product; a ratio is computed from sums, never averaged from ratios (FR-M23.01-01).

#### 6.3.4 Sorting

FR-M23.06-16. Every report list shall accept `sort` in the syntax of §3.0.4 (comma-separated keys, minus for descending) with the keys allowed for that report in BR-M23.06-09, and shall refuse any other key with `VALIDATION_FAILED` (rule `sort`). RPT-04 keeps its named values `amount_desc`, `oldest_first` and `name` (FR-M13.04-06). Every order shall end with a unique key (the row's `id`, or the voucher number and line number), so that cursor paging never repeats or skips a row. Rows that carry no value of the grouping ("চক্র ছাড়া", "পক্ষ ছাড়া", "জমি বা যন্ত্র ছাড়া", "নগদ ক্রেতা", "এলাকা জানা নেই", the "no key" row of a split) shall always come last, whatever the sort [PROPOSED].

BR-M23.06-09. Default and allowed orders [PROPOSED]. The examples printed in the owning features list rows in the order they were discussed; the examples of this section follow these defaults.

| Report and view | Default order | Other allowed keys | Fixed (no `sort` parameter) |
|---|---|---|---|
| RPT-01 accounts view | Sections in the order of FR-M13.06-05; accounts by code inside a section | — | Yes |
| RPT-01 simple view | The five largest accounts of "চাষ ও চালানোর খরচ" by amount, ties by code | — | Yes |
| RPT-01 split rows | `code` of the key (CC-, PL-, MC- or store code), then name | `-profit`, `profit`, `-income`, `-expense`, `name` | — |
| RPT-02 plot cycle rows | `started_on`, then cycle code; "জমির নিজের আয়-খরচ" last | `-profit` | — |
| RPT-03 day and range views | `entry_date`, `posted_at`, `line_no` (FR-M13.02-06) | — | Yes |
| RPT-04 | `amount_desc` | `oldest_first`, `name` | — |
| RPT-05 | `entry_date`, `posted_at`, `line_no` (FR-M10.02-01), newest at the bottom | — | Yes |
| RPT-06 | Account code | — | Yes |
| RPT-07 | `entry_date`, `posted_at`, `line_no` (FR-M13.01-04) | — | Yes |
| RPT-08 `group_by=voucher` | `entry_date`, then number (oldest first, as on paper) | `-entry_date`, `-net`, `-due_now` | — |
| RPT-08 `group_by=item`, `party`, `operation` | `-net`, then name | `name`, `-margin` (money permission) | — |
| RPT-08 `group_by=day`, `month` | Date ascending | `-date` | — |
| RPT-09 `group_by=account` | Account code | `-amount` | — |
| RPT-09 `group_by=operation`, `asset`, `party` | `-amount`, then name | `name` | — |
| RPT-09 `group_by=month`, `voucher` | Date ascending, then number | `-date`, `-amount` | — |
| RPT-10 `view=balance` | Stock account blocks by code (1200, 1210, 1220); items by name in each block | `-value` (money permission), `low_first` | — |
| RPT-10 `view=movement` | Date, `posted_at`, line | — | Yes |
| RPT-11 `group_by=cycle` | Plot code, then cycle code | `-profit`, `cost_per_unit`, `-yield_per_area` (`-profit` and `cost_per_unit` need the money permission) | — |
| RPT-11 other groupings | Plot code; season in the order খরিফ-২, রবি, খরিফ-১; crop year descending | — | — |
| RPT-13 | Due date, then task title; unplanned activities after, by date | — | Yes |
| RPT-14 | `-net_sales`, then area name | `name`, `-receivable` | — |
| RPT-15 | Location tree order (division, district, upazila, union by code) | `-businesses_total` | — |
| RPT-16 | Owned businesses first, then by business name | — | Yes |

Names sort by the database's Bangla collation (ICU, `bn`) of the normalized name of §3.0.9 [PROPOSED].

#### 6.3.5 Grouping and totals

- A grouped view adds up the rows under it, never re-computes them from rates (FR-M23.02-02, FR-M23.01-01).
- The total row covers the whole filter, not the page (BR-M23.06-04 rule 5). On the screen it stands above the list (FR-M23.02 workflow item 2); in a PDF or XLSX it is the last row of the table, in bold, labelled "মোট" (MSG-M23.06-18) [PROPOSED].
- A grouped PDF prints a sub-total under each group. Group sub-totals add up to the total row to the paisa; a difference is a defect caught by the nightly check (FR-M23.06-13).
- Ratios on a total or group row are computed from the row's sums (cost per মণ = round₂(Σ C × 40 ÷ Σ H)), never as an average of ratios (FR-M08.04-15).

#### 6.3.6 Export

Export follows FR-M23.06-09 and FR-M23.06-10. The limits are the `platform_settings` keys of Part 5a: `report.export_max_rows` (5,000), `report.export_url_minutes` (15), `report.export_retention_hours` (24), `report.export_per_user_hour` (30). The added rules:

FR-M23.06-17. Export file names shall be ASCII, made of the report slug, the period or the date, and the extension: `{slug}-{from}-{to}.{ext}` for a period and `{slug}-{as_of}.{ext}` for a date, with ISO dates [PROPOSED]. Slugs: `profit-loss`, `cashbook`, `dues`, `party-{party code or id8}`, `trial-balance`, `{account code}` (the existing account statement name, BR-M23.02-09), `sales`, `expenses`, `stock`, `crop-results`, `plan-vs-actual-{cycle code}`, `sales-by-area`, `location-report`. Example: `sales-2026-12-01-2026-12-21.xlsx`. Business names are not put in file names, because they may hold any characters; they are in the file header.

FR-M23.06-18. A PDF export shall use the page frame of BR-M23.06-10 on every page; an XLSX export shall put the same header lines in the first rows of each sheet, then one empty row, then the table with a header row frozen; a CSV export shall hold only the table, with one header row of English column keys (the API field names), so that it can be read by other software [PROPOSED].

BR-M23.06-10. Report PDF frame (A4 portrait; landscape when the table has more than 7 columns, FR-M23.06-10) [PROPOSED]. Example: the sales report of §6.5.1 exported in Bangla.

```
┌────────────────────────────────────────────────────────────────────────┐
│ রহিম                                                       পৃষ্ঠা ১ / ১ │
│ বিক্রির রিপোর্ট                                                          │
│ সময়: ০১/১২/২০২৬ থেকে ২১/১২/২০২৬ · একসাথে দেখুন: ভাউচার · ফেরত সহ     │
│ হিসাব ২১/১২/২০২৬ সকাল ৮:০০ পর্যন্ত · তৈরি করেছেন রহিম, ২১/১২/২০২৬ সকাল ৮:০৫ │
├────────────────────────────────────────────────────────────────────────┤
│ (table: header row repeated on every page; total row "মোট" at the end) │
├────────────────────────────────────────────────────────────────────────┤
│ হিসাবডালি দিয়ে তৈরি                                                         │
└────────────────────────────────────────────────────────────────────────┘
```

| Frame element | Content | Message |
|---|---|---|
| Line 1 left | Business name (`businesses.name`) | — |
| Line 1 right | Page number | MSG-M23.06-14 "পৃষ্ঠা {n} / {m}" |
| Line 2 | Report title (the registry name in the export language) | Registry `name_bn` / `name_en` |
| Line 3 | Period, then each filter that is not at its default, in words | MSG-M23.06-15, MSG-M23.06-16 |
| Line 4 | `as_of` and who made the file and when | MSG-M23.03-01, MSG-M23.06-17 |
| Under the title, when it applies | MSG-M23.06-08 (amounts hidden), MSG-M13.06-17 (late entries), MSG-M23.02-05 (expense scope) | — |
| Footer | "হিসাবডালি দিয়ে তৈরি" | MSG-M12.04-07 |

New messages:

| ID | Key | Bangla | English |
|---|---|---|---|
| MSG-M23.06-14 | `core.report.file.page_of` | পৃষ্ঠা {n} / {m} | Page {n} of {m} |
| MSG-M23.06-15 | `core.report.file.period` | সময়: {from} থেকে {to} | Period: {from} to {to} |
| MSG-M23.06-16 | `core.report.file.filters` | বাছাই: {filters} | Filters: {filters} |
| MSG-M23.06-17 | `core.report.file.made_by` | তৈরি করেছেন {user}, {time} | Made by {user}, {time} |
| MSG-M23.06-18 | `core.report.file.total` | মোট | Total |

Formats per report are those of §6.2. A format not listed is refused with MSG-M23.06-11; more than 5,000 rows with MSG-M23.06-04; an expired link shows MSG-M23.06-07.

#### 6.3.7 Offline availability

| Mode (registry `offline`) | Meaning | Reports |
|---|---|---|
| Local | Computed on the phone from synced data, for periods inside the phone's data (400 days of `ledger_entry` for holders of `core.ledger.ledger.view`, FR-M25.05-07); "শেষ sync {time}"; unsent entries counted (MSG-M13.06-04), never added; outside the window MSG-M13.06-05 or MSG-M25.05-04 | RPT-01 to RPT-13 (RPT-10 for today only, RPT-03 day view only), RPT-17 to RPT-19 documents |
| Last copy | The phone shows the last server answer with MSG-M23.06-03 | RPT-16 |
| None | Online only; offline shows MSG-M23.06-02 | RPT-14 |
| Admin web | No phone | RPT-15 |

Exports and server-made files are online only in every mode (FR-M23.02-13). Documents (RPT-12, RPT-17 to RPT-19, the RPT-05 statement) are made on the phone offline; on the web they are made by the server.

#### 6.3.8 Reconciliation

Every money report equals the ledger to the paisa for any period (BR-M23.06-05). The table restates the rule and shows it on the storyline of 21/12/2026; each worked check is repeated under its report.

| Report | Must equal (BR-M23.06-05) | Storyline check, 01/12–21/12/2026 |
|---|---|---|
| RPT-01 | Income = Σ (credit − debit) on income accounts; expense = Σ (debit − credit) on expense accounts | Income ৳20,100.00; expense ৳26,623.00; profit −৳6,523.00 (§6.4.1) |
| RPT-02 | The asset's row in the RPT-01 split | MC-001 −৳400.00 = its machine-split row (§6.4.2) |
| RPT-03 | Closing = the account's balance on that day | Cash 1010 closing 20/12 ৳27,766.00 = RPT-06 1010 (§6.4.3) |
| RPT-04 | Group totals = balances of 1100, 2010, 2020 with 1110, 1120, 2100, 2110 | পাবো ৳16,400.00 = 7,400.00 + 1,000.00 + 8,000.00; দেবো ৳36,800.00 = 5,950.00 + 850.00 + 30,000.00 (§6.6.1) |
| RPT-05 | Closing = Σ `party_balances.balance` of the party's accounts | করিম মিয়া পাবো ৳500.00 = his 1100 balance (§6.6.2) |
| RPT-06 | Σ debit balances = Σ credit balances | "মিলেছে" (§6.4.4) |
| RPT-07 | Closing = the account's balance on the end date | বিকাশ 1030 ৳63.00 (§6.4.5) |
| RPT-08 | Net sales = 4010 + 4020 credits less 4900; cost = 5010 of sale entries | ৳17,900.00; ৳9,144.00 (§6.5.1) |
| RPT-09 | Total (scope `all`) = the expense of RPT-01 | ৳26,623.00 (§6.4.6) |
| RPT-10 | Value per stock account = balances of 1200, 1210, 1220 | ৳7,743.60; ৳43,735.20; ৳0.00 (§6.5.2) |
| RPT-11 | A cycle's profit = RPT-01 for that `operation_id` over its life | CC-26-K7Q2-0003 ৳14,760.00 (§6.7.1) |
| RPT-14 | Sales total = RPT-08 net sales; receivable total = 1100 on the end date | ৳17,900.00; ৳7,400.00 (§6.8.1) |
| Cards, RPT-16 | Totals = RPT-01; cash and bank = Σ payment accounts in RPT-06; dues = RPT-04 totals | ৳52,829.00 and the figures above (§6.9) |

The automated test of FR-M23.06-13 runs these checks on the §11 test data; the nightly job runs them on live data and raises NTF-10 (scope of Part 5a) and `core.report.reconcile.failed` on a difference (OI-138).

#### 6.3.9 Acceptance criteria for the common rules

AC-M23.06-10. Given the storyline sales of 01/12–21/12/2026, when `GET …/reports/sales?group_by=voucher&limit=2` is read and then its `next_cursor`, then the two pages hold SL-26-K7Q2-0042, SL-26-K7Q2-0043 and SL-26-K7Q2-0044 in that order with no row repeated, and both pages carry the same `totals.net` "17900.00".

AC-M23.06-11 (negative). Given any report, when it is called with `sort=party_mobile`, then `VALIDATION_FAILED` with rule `sort` is returned and nothing else is read.

AC-M23.06-12. Given the sales report of 01/12–21/12/2026 exported as PDF in Bangla by রহিম, when the file is opened, then every page shows "রহিম খামার", "বিক্রির রিপোর্ট", "সময়: ০১/১২/২০২৬ থেকে ২১/১২/২০২৬" and "পৃষ্ঠা ১ / ১", the total row reads "মোট" with ৳১৭,৯০০.০০ under net sales, and the footer reads "হিসাবডালি দিয়ে তৈরি".

AC-M23.06-13. Given the same report exported as CSV, when the file is read, then it begins with a UTF-8 byte-order mark, the header row holds the API field names, the SL-26-K7Q2-0042 row holds `6000.00` and `2026-12-09`, and no Bangla digit appears in a number.

AC-M23.06-14. Given the storyline up to 21/12/2026 08:00, when the reconciliation test of FR-M23.06-13 runs, then every row of the table in §6.3.8 holds to the paisa.

### 6.4 Money reports

#### 6.4.1 RPT-01 লাভ-ক্ষতি / Profit and loss

| Item | Value |
|---|---|
| Purpose | Income, expense and profit of the business, or of one crop cycle, plot, machine or store, for a period, with a split by cycle, plot, machine or store whose rows add up to the business totals |
| Owning feature | M13.06 (FR-M13.06-01 to -18, BR-M13.06-01 to -09) |
| Screens | PG-A55 (P-REPORT), PG-W19 tab "লাভ-ক্ষতি"; the cards "বিক্রি" and "লাভ এ পর্যন্ত" on PG-A22; hub group "টাকার হিসাব" (BR-M23.06-03) |
| API | `GET /businesses/{b}/reports/profit-loss?period=&from=&to=&group_by=&operation_id=&asset_id=&view=`; one cycle: `GET /businesses/{b}/operations/{id}/profit-loss?view=accounts` (period `life`); lines of one account: `GET /businesses/{b}/reports/profit-loss/lines?filter[date_from]=&filter[date_to]=&filter[account_code]=` |
| Export | `POST /businesses/{b}/reports/profit-loss/export` with the filters, `format` (`pdf`, `xlsx`) and `language`; audit `core.ledger.profit.exported` |
| Permissions | View `core.ledger.profit.view` (O M V); export `core.ledger.profit.export` (O M V); drill-down to lines also `core.ledger.ledger.view` (FR-M13.06-07); Data entry has neither (FR-M13.06-11) |
| Formats | PDF, XLSX |
| Offline | Local (FR-M13.06-10) |
| Reconciliation | Income = Σ (credit − debit) on accounts of type `income`; expense = Σ (debit − credit) on accounts of type `expense`; the split rows, with the "no key" row, add up to the totals (FR-M13.06-04) |

Filters (M13.06 item 2): `period` (presets of §6.3.2, `life` for one cycle; default `this_fy`, `life` for a cycle); `from`, `to` (custom; MSG-M13.06-11, MSG-M13.06-12); `group_by` (`none`, `operation`, `plot`, `machine`, `store`; `branch` hidden in R1, FR-M13.06-15); `operation_id`; `asset_id`; `view` (`simple` on the phone, `accounts` on the web).

Sorting and grouping: BR-M23.06-09 (sections fixed; accounts by code; split rows by key code, "no key" row last).

Columns, accounts view:

| # | Column BN / EN | API field | Formula | Money key |
|---|---|---|---|---|
| 1 | অংশ / Section | `sections[].key` | The five sections of FR-M13.06-05 in order: আয় (`income`), বিক্রি করা মালের খরচ (`cogs`), চাষ ও চালানোর খরচ (`running`), মজুদে যাওয়া খরচ (`moved_to_stock`), ভাগ, ক্ষতি ও মেলানো (`share_loss_count`) | — |
| 2 | খাত / Account | `lines[].code` + account name | Accounts with a non-zero net in the period; zero-net accounts are left out | — |
| 3 | টাকা / Amount | `lines[].amount` | Income section: Σ (credit − debit); 4900 shows as a minus line. Expense sections: Σ (debit − credit); 5900 is normally a credit, so it shows as a minus amount | — |
| 4 | অংশের মোট / Section total | `sections[].total` | Σ of the section's lines | — |
| 5 | আয় / Income | `totals.income` | Total of the income section | — |
| 6 | খরচ / Expense | `totals.expense` | Σ of the four expense section totals | — |
| 7 | লাভ বা ক্ষতি / Profit or loss | `totals.profit` | Income − expense; below zero labelled "ক্ষতি" (MSG-M13.06-02) | — |

Columns, simple view: the three cards আয়, খরচ, লাভ (or ক্ষতি) and the five largest accounts of "চাষ ও চালানোর খরচ", ties by code (BR-M23.06-09).

Columns, split view (`group_by` ≠ `none`):

| # | Column BN / EN | API field | Formula |
|---|---|---|---|
| 1 | চক্র / জমি / যন্ত্র / গুদাম — Cycle / Plot / Machine / Store | `items[].code`, `items[].name` | The key of FR-M13.06-04 (operation of type `crop_cycle`; plot, machine or store key of BR-M33.02-01); last row "কোনো ফসলের চক্রের নয়", "কোনো জমির নয়" or "কোনো যন্ত্রের নয়" (MSG-M13.06-06 to -08) |
| 2 | আয় / Income | `items[].income` | FR-M13.06-01 over the row's lines |
| 3 | খরচ / Expense | `items[].expense` | FR-M13.06-01 over the row's lines |
| 4 | লাভ / Profit | `items[].profit` | Income − expense |
| 5 | মজুদে আছে / Still in stock (cycle and plot rows) | `items[].stock_on_hand[]` | Per item: Σ quantity of the lots whose `operation_id` is the cycle × the item's current average; by-products ৳0.00 (FR-M13.06-06). Information only; never added to income or profit |

Totals: income, expense and profit of the whole filter, in the same snapshot as the rows (FR-M13.06-16).

Worked example (storyline, 01/12–21/12/2026, `view=accounts`, business, owner; figures of BR-M23.03-03):

| Section | Account | Amount ৳ |
|---|---|---|
| আয় | 4010 ফসল বিক্রি: SL-26-K7Q2-0042 6,000.00 + SL-26-K7Q2-0043 1,900.00 + SL-26-K7Q2-0044 10,000.00 | 17,900.00 |
| | 4030 যন্ত্র ভাড়া আয়: IN-26-K7Q2-0001 | 1,500.00 |
| | 4090 অন্যান্য আয়: IN-26-K7Q2-0002 300.00 + IN-26-K7Q2-0003 400.00 | 700.00 |
| | **আয়ের মোট** | **20,100.00** |
| বিক্রি করা মালের খরচ | 5010 বিক্রিত পণ্যের খরচ: 3,048.00 + 6,096.00 (খড় at 0.00) | 9,144.00 |
| চাষ ও চালানোর খরচ | 5100 বীজ ও চারা | 300.00 |
| | 5110 সার | 550.00 |
| | 5130 সেচ (EX-26-K7Q2-0003 and its reversal net 0.00) | 1,800.00 |
| | 5140 মজুরি: 250.00 + 1,200.00 + 600.00 + 300.00 | 2,350.00 |
| | 5180 জ্বালানি | 550.00 |
| | 5190 মেরামত | 1,200.00 |
| | 5200 পরিবহন: 150.00 + 150.00 | 300.00 |
| | 5210 ঋণের খরচ ও সুদ | 300.00 |
| | 5220 ব্যাংক ও মোবাইল চার্জ | 37.00 |
| | **অংশের মোট** | **7,387.00** |
| মজুদে যাওয়া খরচ | 5900 ফসলের খরচ মজুদে গেল (true-up of CC-26-K7Q2-0003, 05/12) | −408.00 |
| ভাগ, ক্ষতি ও মেলানো | 5175 জমির মালিকের ভাগ 7,800.00 + 5230 নষ্ট ও ক্ষতি 2,400.00 + 5910 মজুদ মেলানো 300.00 | 10,500.00 |
| | **খরচের মোট** = 9,144.00 + 7,387.00 − 408.00 + 10,500.00 | **26,623.00** |
| | **লাভ** = 20,100.00 − 26,623.00, shown "ক্ষতি ৳৬,৫২৩.০০" in red | **−6,523.00** |

The same period in the simple view: আয় ৳২০,১০০.০০ · খরচ ৳২৬,৬২৩.০০ · ক্ষতি ৳৬,৫২৩.০০; the five largest running costs: মজুরি ৳২,৩৫০.০০, সেচ ৳১,৮০০.০০, মেরামত ৳১,২০০.০০, সার ৳৫৫০.০০, জ্বালানি ৳৫৫০.০০ (সার before জ্বালানি by code 5110 < 5180).

Split example: the crop-cycle split of BR-M13.06-04 and its API sample (what-if lines, 01/07–09/12/2026): CC-26-K7Q2-0003 ৳30,000.00 / ৳15,240.00 / ৳14,760.00; CC-26-K7Q2-0007 ৳0.00 / ৳6,500.00 / −৳6,500.00; "কোনো ফসলের চক্রের নয়" ৳1,500.00 / ৳0.00 / ৳1,500.00; totals 30,000.00 + 0.00 + 1,500.00 = ৳31,500.00 income, 15,240.00 + 6,500.00 + 0.00 = ৳21,740.00 expense, ৳9,760.00 profit. The machine split of the storyline month is in §6.4.2.

Reconciliation worked: income ৳20,100.00 = credit − debit of 4010, 4030 and 4090 dated 01/12–21/12 (no 4020 or 4900 line); expense ৳26,623.00 = debit − credit of the expense accounts, with 5900 a credit of ৳408.00 counting −408.00. The figures equal the dashboard card (§6.9.2) and RPT-09 with `scope=all` (§6.4.6). Seen on 31/12/2026 the month reads ৳20,300.00 / ৳27,823.00 / −৳7,523.00 (BR-M23.03-04).

#### 6.4.2 RPT-02 সম্পদ অনুযায়ী লাভ-ক্ষতি / Profit by plot, machine and store

| Item | Value |
|---|---|
| Purpose | The profit of one plot (with a row per crop cycle), one machine (with hours) or one store, on its detail page, equal to its row in the RPT-01 split |
| Owning feature | M33.02 (FR-M33.02-02 to -13, BR-M33.02-01 to -04) |
| Screens | PG-A19 plot detail, PG-A28 machine detail, PG-W04, PG-W09 (column "লাভ (এই অর্থবছর)"); the hub opens PG-A55 split by plot |
| API | `GET /businesses/{b}/assets/{id}/profit-loss?period=&from=&to=` |
| Export | Through RPT-01: `POST /businesses/{b}/reports/profit-loss/export` with `group_by=plot`, `machine` or `store` and `asset_id` |
| Permissions | `core.ledger.profit.view` and the asset type's view key (`agri.farm.plot.view`, `agri.labor.machine.view` or `core.inventory.stock.view`); rent check also `agri.farm.lease.view`; export `core.ledger.profit.export` |
| Formats | PDF, XLSX (through RPT-01) |
| Offline | Local (FR-M33.02-12) |
| Reconciliation | The asset's figure = its row in the RPT-01 split of the same period (FR-M33.02-13) |

Filters: `period`, `from`, `to` (default `this_fy`, FR-M33.02-02).

Columns:

| Asset type | Column BN / EN | Formula |
|---|---|---|
| Plot | চক্র / Cycle; আয়; খরচ; লাভ | One row per cycle on the plot and one row "জমির নিজের আয়-খরচ" for lines with the plot key and no cycle (FR-M33.02-03) |
| Plot | প্রতি শতাংশে লাভ / Profit per শতাংশ | round₂(profit ÷ `area_dec`); also per the plot's own unit when it has a stored factor; hidden with no area (FR-M33.02-04, OI-05) |
| Plot (lease) | খাজনার হিসাব / Rent check | Agreed rent of each rent period whose payment date is in the report period − Σ 5170 lines with the plot in that rent period; a shortfall shows MSG-M33.02-02 and never changes profit (FR-M33.02-05, OI-129) |
| Plot (borga) | জমির মালিকের ভাগ / Landlord share | 5175 lines of each cycle (MSG-M33.02-06); share still due (MSG-M33.02-07) (FR-M33.02-06) |
| Machine | খাত / Account; টাকা | Lines with the machine key, by account |
| Machine | ঘণ্টা / Hours | Own use, hired out, hired in, from M07.04, same period |
| Machine | ভাড়ায় প্রতি ঘণ্টার আয় / Income per hour hired out | round₂(4030 income ÷ hours hired out); hidden when the divisor is 0 |
| Machine | চালানোর প্রতি ঘণ্টার খরচ / Cost per running hour | round₂(expense ÷ total hours); hidden when the divisor is 0 |
| Store | খাত / Account; টাকা; linked stock locations | FR-M33.02-08 |

Purchase cost, depreciation and internal hire are never in the figures (MSG-M33.02-04, FR-M33.02-09).

Worked example 1 (storyline, MC-001 power tiller, 01/12–21/12/2026). The lines with the machine key (BR-M33.02-01):

| Date | Voucher | Account | Amount ৳ | Why MC-001 |
|---|---|---|---|---|
| 05/12 | IN-26-K7Q2-0001 (hire to মতিন) | 4030 income | 1,500.00 | No operation, `asset_id` MC-001 |
| 12/12 | EX-26-K7Q2-0004 (diesel, also CC-26-K7Q2-0010, so plot PL-001) | 5180 | 550.00 | `asset_id` MC-001 with a cycle: plot key PL-001, machine key MC-001 |
| 18/12 | EX-26-K7Q2-0005 (mechanic) | 5190 | 1,200.00 | Header asset MC-001, no crop |
| 18/12 | EX-26-K7Q2-0005 (van to the workshop) | 5200 | 150.00 | Same voucher |

Income ৳1,500.00; expense 550.00 + 1,200.00 + 150.00 = ৳1,900.00; profit 1,500.00 − 1,900.00 = −৳400.00, shown "ক্ষতি ৳৪০০.০০". The storyline does not give all December hours of MC-001 (the hire of 05/12 and the own use of 12/12), so the per-hour figures are not worked here; their method is the M33.02 sample (BR-M33.02-04: round₂(1,500.00 ÷ 3.000) = ৳500.00 per hour hired out; round₂(300.00 ÷ 5.500) = ৳54.55 per running hour).

Reconciliation worked: in RPT-01 for 01/12–21/12/2026 with `group_by=machine`, the row MC-001 is ৳1,500.00 / ৳1,900.00 / −৳400.00, and the row "কোনো যন্ত্রের নয়" holds the rest of the business: 20,100.00 − 1,500.00 = ৳18,600.00 income and 26,623.00 − 1,900.00 = ৳24,723.00 expense, profit −৳6,123.00, so that −400.00 + (−6,123.00) = −৳6,523.00, the business profit (this assumes, as the storyline shows, no other December line with a machine or store key).

Worked example 2 (M33.02 sample, what-if lines of BR-M13.06-04): PL-001, 01/07–09/12/2026: one row CC-26-K7Q2-0003 ৳30,000.00 / ৳15,240.00 / ৳14,760.00; profit per শতাংশ round₂(14,760.00 ÷ 33.0000) = ৳447.27 (BR-M33.02-02).

#### 6.4.3 RPT-03 ক্যাশবুক / Cashbook

| Item | Value |
|---|---|
| Purpose | Money in and out of one payment account, or of all of them ("সব টাকা"), by day, with opening and closing balances, so that the farmer can count the cash box against the books |
| Owning feature | M13.02 (FR-M13.02-05 to -09, -14, -15; BR-M13.02-03, -04) |
| Screens | PG-A48 (accounts list → an account → day view), PG-W17 (day view and range view) |
| API | Day: `GET /businesses/{b}/cashbook?account_id=…&date=…`; range (web): `GET /businesses/{b}/cashbook?filter[account_id]=…|all&filter[date_from]=…&filter[date_to]=…&limit=100&cursor=` |
| Export | `POST /businesses/{b}/cashbook/export` (the existing path, FR-M23.06-09, FR-M13.02-09) with the filters of the day view (`account_id`, `date`) or of the range view (`filter` with `account_id`, `date_from`, `date_to`), `format` (`pdf`, `xlsx`) and `language`; audit `core.ledger.cashbook.exported` |
| Permissions | View `core.ledger.ledger.view` (O M V); export `core.ledger.cashbook.export` (O M V); Data entry never sees balances or the cashbook (FR-M13.02-15) |
| Formats | PDF, XLSX |
| Offline | Day view Local (400 days, FR-M13.02-08); range view online only (web) |
| Reconciliation | Closing balance of an account on a day = its balance on that day in RPT-06 (FR-M13.02-06) |

Filters: `account_id` (a payment account or `all`; default the account tapped); `date` (day view; default today); `date_from`, `date_to` (range view, web; at most 92 days; default this week).

Sorting: fixed (`entry_date`, `posted_at`, `line_no`). Grouping: by day in the range view; in "সব টাকা" the two lines of a transfer between the business's own payment accounts in one entry are one line "নিজের অ্যাকাউন্টে" with no effect, and its charge is money out (FR-M13.02-07).

Columns, day view:

| # | Column BN / EN | API field | Formula |
|---|---|---|---|
| 1 | সময় / Time posted | `lines[].posted_at` | Time of posting in Asia/Dhaka |
| 2 | নম্বর / Document | `lines[].voucher_number` | ASCII document number; "দেরিতে এসেছে: {date}" with `voucher_date` when `posted_late` |
| 3 | ধরন / Type | `lines[].voucher_type` | Voucher type label (message key of the type) |
| 4 | পক্ষ / Party | `lines[].party.name` | Party of the voucher, or empty |
| 5 | বিবরণ / Description | `lines[].description` | From the voucher, as FR-M10.02-04: type label, first item and quantity or the account heading |
| 6 | টাকা এলো / In | `lines[].money_in` | The line's debit on the payment account |
| 7 | টাকা গেল / Out | `lines[].money_out` | The line's credit on the payment account |
| 8 | ব্যালান্স / Balance | `lines[].running_balance` | Previous balance + in − out, starting from the opening |
| — | শুরুর ব্যালান্স / Opening | `opening_balance` | Σ (debit − credit) of the account's lines dated before the day |
| — | মোট এলো, মোট গেল, শেষের ব্যালান্স / Totals and closing | `total_in`, `total_out`, `closing_balance` | Σ in; Σ out; opening + Σ in − Σ out |

For a user who is not the owner, owner-money and inter-business lines show only the date, the amount and "মালিকের লেনদেন" (MSG-M13.09-05). The phone lists its own unsent entries below the day under "পাঠানো হয়নি" with an estimated closing (MSG-M13.02-05); they are never in the figures.

Columns, range view (web): তারিখ / Date; শুরুর ব্যালান্স / Opening; টাকা এলো / In; টাকা গেল / Out; শেষের ব্যালান্স / Closing; a day expands to its lines. Days with no line are not listed; each listed day's opening equals the previous listed day's closing [PROPOSED].

Worked example 1 (day view, BR-M13.02-03, cash 1010 on 09/12/2026 as seen from 10/12/2026):

| Time | Document | Description | In ৳ | Out ৳ | Balance ৳ |
|---|---|---|---|---|---|
| | শুরুর ব্যালান্স | | | | 11,000.00 |
| 11:20 | SL-26-K7Q2-0042 | বিক্রি: ব্রি ধান ৪৯ ৫ মণ (করিম মিয়া) | 4,000.00 | | 15,000.00 |
| 16:40 | EX-26-K7Q2-0003 | খরচ: সেচের পানি (মজিদ) | | 500.00 | 14,500.00 |
| 10/12 | EX-26-K7Q2-0003 (reversal entry, dated 09/12) | বাতিল: EX-26-K7Q2-0003 | 500.00 | | 15,000.00 |
| 10/12 | EX-26-SRV0-0003 (dated 09/12) | খরচ: সেচের পানি (মজিদ) | | 500.00 | 14,500.00 |
| | **মোট ও শেষের ব্যালান্স** | | **4,500.00** | **1,000.00** | **14,500.00** |

Opening 11,000.00 = 10,000.00 (end 30/11) + 1,000.00 (IN-26-K7Q2-0001, 05/12). Closing 11,000.00 + 4,500.00 − 1,000.00 = ৳14,500.00. The two lines posted on 10/12 (the storyline gives the day, not the time, so the column shows the posting date) carry `entry_date` 09/12 because the correction of M13.03 dates them on the original day (after the lock date, BR-POST-04); they are placed on 09/12 and sorted by `posted_at`. The description of SL-26-K7Q2-0042 names the item, ব্রি ধান ৪৯, not "আমন ধান" (folded into Part 2b in v0.2).

Worked example 2 (range view, cash 1010, 01/12–21/12/2026, from the Part 4a cash table):

| Date | Opening ৳ | In ৳ | Out ৳ | Closing ৳ | Lines |
|---|---|---|---|---|---|
| 05/12 | 10,000.00 | 1,000.00 | 0.00 | 11,000.00 | IN-26-K7Q2-0001 |
| 09/12 | 11,000.00 | 4,500.00 | 1,000.00 | 14,500.00 | SL-0042 +4,000; EX-0003 −500; its reversal +500; EX-SRV0-0003 −500 |
| 10/12 | 14,500.00 | 32,000.00 | 2,000.00 | 44,500.00 | TR-0001 +2,000; PU-0001 −2,000; IN-0002 +300; LR-0001 +29,700 |
| 11/12 | 44,500.00 | 5,000.00 | 0.00 | 49,500.00 | OC-0001 (owner money) |
| 12/12 | 49,500.00 | 1,900.00 | 700.00 | 50,700.00 | SL-0043 +1,900, van −150; EX-0004 −550 |
| 13/12 | 50,700.00 | 0.00 | 8,000.00 | 42,700.00 | LG-0001 |
| 14/12 | 42,700.00 | 0.00 | 4,434.00 | 38,266.00 | PU-0002 −1,434 (1,350 + van 84); OD-0001 −3,000 (owner money) |
| 15/12 | 38,266.00 | 500.00 | 0.00 | 38,766.00 | CL-0016 |
| 19/12 | 38,766.00 | 0.00 | 1,000.00 | 37,766.00 | WA-0001 |
| 20/12 | 37,766.00 | 0.00 | 10,000.00 | 27,766.00 | IB-0001 (inter-business) |
| **01/12–21/12** | **10,000.00** | **44,900.00** | **27,134.00** | **27,766.00** | |

In: 1,000.00 + 4,500.00 + 32,000.00 + 5,000.00 + 1,900.00 + 500.00 = ৳44,900.00. Out: 1,000.00 + 2,000.00 + 700.00 + 8,000.00 + 4,434.00 + 1,000.00 + 10,000.00 = ৳27,134.00. Closing: 10,000.00 + 44,900.00 − 27,134.00 = ৳27,766.00. For সেলিম (Manager) the lines of OC-26-K7Q2-0001, OD-26-K7Q2-0001 and IB-26-K7Q2-0001 read "মালিকের লেনদেন" with their amounts; the totals are the same.

Worked example 3 ("সব টাকা", BR-M13.02-04, 10/12/2026): start 14,500.00 + 5,000.00 + 25,000.00 = ৳44,500.00; the transfer TR-26-K7Q2-0001 is one line "নিজের অ্যাকাউন্টে: বিকাশ থেকে নগদ ৳২,০০০.০০" with no effect; the other lines −37.00 (charge), −2,000.00, +300.00, +29,700.00; end 44,500.00 − 37.00 − 2,000.00 + 300.00 + 29,700.00 = ৳72,463.00 = cash 44,500.00 + বিকাশ 2,963.00 + bank 25,000.00.

Reconciliation worked: the cash closing ৳27,766.00 on 21/12 is the 1010 row of RPT-06 and of the dashboard card (§6.9.2).

#### 6.4.4 RPT-06 রেওয়ামিল / Trial balance

| Item | Value |
|---|---|
| Purpose | Every account with a non-zero balance on a date, with the debit and credit totals and "মিলেছে" or "মেলেনি", so the accountant can see that the books balance |
| Owning feature | M13.01 (view, FR-M13.01-05); M23.02 (export, FR-M23.02-11) |
| Screens | M13.01 accounts screen (PG-A48 "রেওয়ামিল", PG-W17) |
| API | `GET /businesses/{b}/ledger/trial-balance?as_of=` |
| Export | `POST /businesses/{b}/ledger/trial-balance/export` `{ "as_of", "format", "language" }`; audit `core.ledger.trial_balance.exported` |
| Permissions | View `core.ledger.ledger.view` (O M V); export `core.ledger.ledger.export` (O M V) |
| Formats | PDF, XLSX |
| Offline | Local (pulled `ledger_entry`; Part 2b M13.01) |
| Reconciliation | Σ debit balances = Σ credit balances; when not, "মেলেনি" with MSG-M13.01-07 and NTF-10 to admins (FR-M13.01-05) |

Filters: `as_of` (default today). Sorting: by account code. Grouping: none on the trial balance; the account list of PG-A71 groups by the farmer groups of BR-M13.01-02.

Columns:

| # | Column BN / EN | API field | Formula |
|---|---|---|---|
| 1 | কোড / Code | `rows[].code` | Account code (ASCII) |
| 2 | খাত / Account | `rows[].name_bn` / `name_en` | Account name |
| 3 | ডেবিট ব্যালান্স / Debit balance | `rows[].debit` | b = Σ debit − Σ credit of the account's lines with `entry_date` ≤ `as_of`; shown here when b > 0 |
| 4 | ক্রেডিট ব্যালান্স / Credit balance | `rows[].credit` | −b when b < 0 |
| — | মোট / Totals | `total_debit`, `total_credit` | Σ column 3; Σ column 4 |
| — | ফল / Result | `balanced` | MSG-M13.01-06 "হিসাব মিলেছে: ডেবিট ও ক্রেডিট দুটোই {amount}" or MSG-M13.01-07 |

There are no year-end closing entries (FR-M13.01-10): income and expense accounts carry their balance since the business started.

Worked example 1 (M13.01 sample, BR-M13.01-05, 09/12/2026 with only the opening entry and one sale): 1010 14,000.00 Dr; 1100 2,000.00 Dr; 1210 4,750.00 Dr; 3030 19,500.00 Cr; 4010 6,000.00 Cr; 5010 4,750.00 Dr; totals 14,000.00 + 2,000.00 + 4,750.00 + 4,750.00 = ৳25,500.00 debit and 19,500.00 + 6,000.00 = ৳25,500.00 credit; "হিসাব মিলেছে: ডেবিট ও ক্রেডিট দুটোই ৳২৫,৫০০.০০".

Worked example 2 (storyline, 21/12/2026, the payment, party and stock rows that the storyline fixes):

| Code | Account | Debit ৳ | Credit ৳ | Source |
|---|---|---|---|---|
| 1010 | নগদ টাকা | 27,766.00 | | §6.4.3 |
| 1021 | ব্যাংক হিসাব (সঞ্চয়) | 25,000.00 | | No December movement |
| 1030 | বিকাশ | 63.00 | | §6.4.5 |
| 1100 | পাওনা (ক্রেতার কাছে) | 7,400.00 | | BR-M13.04-04 |
| 1110 | শ্রমিকের অগ্রিম | 1,000.00 | | কালাম |
| 1120 | দেওয়া ঋণ ও দাদন | 8,000.00 | | মতিন |
| 1200 | উপকরণ মজুদ | 7,743.60 | | BR-M23.02-07 |
| 1210 | ফসল মজুদ | 43,735.20 | | BR-M23.02-07 |
| 2010 | দেনা (বিক্রেতার কাছে) | | 5,950.00 | BR-M13.04-04 |
| 2020 | বাকি মজুরি | | 850.00 | জলিল 600.00 + আমেনা 250.00 |
| 2100 | নেওয়া ঋণ | | 30,000.00 | গ্রাম সমিতি |

1031, 1220 and 2110 are ৳0.00 and are not listed. The equity rows (3010 to 3040) and the income and expense balances since the business started come from entries before December that the storyline does not restate, so the full totals of this day are not worked here; the test data of §11 holds them. The cash and bank rows add up to 27,766.00 + 25,000.00 + 63.00 = ৳52,829.00, the dashboard figure.

#### 6.4.5 RPT-07 খাতের খতিয়ান / Account statement

| Item | Value |
|---|---|
| Purpose | Every line of one account in a period, with opening, running and closing balances |
| Owning feature | M13.01 (view, FR-M13.01-04, BR-M13.01-09); M23.02 (export, FR-M23.02-11, BR-M23.02-09) |
| Screens | M13.01 accounts screen (PG-A71 → an account; PG-W21 → হিসাবের খাতা); RPT-01 and RPT-09 rows open it |
| API | `GET /businesses/{b}/accounts/{id}/statement?date_from=&date_to=&limit=100&cursor=` |
| Export | `POST /businesses/{b}/accounts/{id}/statement/export` `{ "date_from", "date_to", "format", "language" }`; audit `core.ledger.account_statement.exported` |
| Permissions | View `core.ledger.ledger.view` (O M V); export `core.ledger.ledger.export` (O M V) |
| Formats | PDF, XLSX |
| Offline | Local |
| Reconciliation | Closing = the account's balance on the end date (M13.01) |

Filters: `account_id` (required), `date_from`, `date_to`, and `filter[party_id]`, `filter[asset_id]`, `filter[operation_id]` (M13.01 item 2). Sorting: fixed (FR-M13.01-04).

Columns:

| # | Column BN / EN | API field | Formula |
|---|---|---|---|
| 1 | তারিখ / Date | `lines[].entry_date` | Entry date |
| 2 | নম্বর / Voucher | `lines[].voucher_number` | With the late mark of M13.01 when `posted_late` |
| 3 | বিবরণ / Description | `lines[].description` | From the voucher (FR-M10.02-04) |
| 4 | পক্ষ / Party | `lines[].party` | The line's party |
| 5 | ডেবিট / Debit | `lines[].debit` | The line's debit |
| 6 | ক্রেডিট / Credit | `lines[].credit` | The line's credit |
| 7 | ব্যালান্স / Balance | `lines[].running_balance` | Opening + debit − credit for a debit-normal account; opening + credit − debit for a credit-normal account (BR-M13.01-01) |
| — | শুরুর ব্যালান্স / Opening | `opening_balance` | Balance of the lines dated before `date_from` (BR-M13.01-09) |
| — | শেষের ব্যালান্স / Closing | `closing_balance` | Opening + Σ debit − Σ credit (debit-normal) |

Worked example (storyline, BR-M23.02-09, 1030 বিকাশ, 01/12–21/12/2026):

| Date | Voucher | Description | Debit ৳ | Credit ৳ | Balance ৳ |
|---|---|---|---|---|---|
| | | শুরুর ব্যালান্স | | | 5,000.00 |
| 10/12 | TR-26-K7Q2-0001 | নগদে পাঠানো ৳২,০০০.০০, খরচ ৳৩৭.০০ | | 2,037.00 | 2,963.00 |
| 14/12 | CL-26-K7Q2-0015 | করিম মিয়া থেকে পাওয়া | 1,500.00 | | 4,463.00 |
| 18/12 | EX-26-K7Q2-0005 | মেরামত ও পরিবহন, MC-001 | | 1,350.00 | 3,113.00 |
| 18/12 | WP-26-K7Q2-0004 | জলিলকে মজুরি | | 1,500.00 | 1,613.00 |
| 20/12 | SP-26-K7Q2-0001 | জামালকে দেওয়া | | 1,550.00 | 63.00 |
| | | **মোট ও শেষের ব্যালান্স** | **1,500.00** | **6,437.00** | **63.00** |

Check: 5,000.00 + 1,500.00 − 6,437.00 = ৳63.00 = the 1030 row of the dashboard. Credits: 2,037.00 + 1,350.00 + 1,500.00 + 1,550.00 = ৳6,437.00. The transfer is one line because lines of the same account and dimensions in one entry are summed (FR-M13.11-05). File name: `1030-2026-12-01-2026-12-21.xlsx`.

#### 6.4.6 RPT-09 খরচের রিপোর্ট / Expense report

| Item | Value |
|---|---|
| Purpose | What the farm spent in a period, by heading, crop cycle, plot or machine, party, month or voucher; either running costs only (the farmer's "খরচ") or every expense of the profit and loss |
| Owning feature | M23.02 (FR-M23.02-06, -07, BR-M23.02-03, -06) |
| Screens | PG-A57 tab "খরচ", PG-W19 |
| API | `GET /businesses/{b}/reports/expenses?period=&from=&to=&scope=&group_by=&filter[account_ids]=&filter[operation_id]=&filter[asset_id]=&filter[party_id]=&limit=&cursor=` |
| Export | `POST /businesses/{b}/reports/expenses/export`; audit `core.report.expense.exported` |
| Permissions | View `core.report.expense.view` (O M V); export `core.report.expense.export` (O M V); no separate money key (the report is money) |
| Formats | PDF, XLSX, CSV |
| Offline | Local for holders of `core.ledger.ledger.view` (pulled ledger entries); otherwise MSG-M13.06-05 offline (Part 5a M23.02 edge cases) |
| Reconciliation | Scope `all`: total = the expense of RPT-01; scope `running`: total = the "চাষ ও চালানোর খরচ" section of RPT-01 (BR-M23.02-03) |

Filters (M23.02 item 2): `scope` (`running` default, `all`); `group_by` (`account` default, `operation`, `asset`, `party`, `month`, `voucher`); `filter[account_ids]`; `filter[operation_id]` (or `none`); `filter[asset_id]` (or `none`); `filter[party_id]` (or `none`). The heading names the scope (MSG-M23.02-05 under `running`).

Sorting: BR-M23.06-09. Rows without the grouping's value ("চক্র ছাড়া" MSG-M23.02-09, "জমি বা যন্ত্র ছাড়া" MSG-M23.02-10, "পক্ষ ছাড়া" MSG-M23.02-11) come last.

Columns:

| Grouping | Columns BN / EN | Formula |
|---|---|---|
| `account` | খাত / Heading (code and name); টাকা / Amount | Σ (debit − credit) of the expense lines of the heading in the period; under `all`, five blocks as RPT-01 sections |
| `operation` | ফসলের চক্র / Crop cycle; টাকা | Σ of lines whose `operation_id` is the cycle (crop cycles only); rest "চক্র ছাড়া" |
| `asset` | জমি, যন্ত্র বা গুদাম / Plot, machine or store; টাকা | Σ of lines by the asset key of BR-M33.02-01; rest "জমি বা যন্ত্র ছাড়া" |
| `party` | পক্ষ / Party; টাকা | Σ by the line's `party_id`, else the voucher's party (FR-M23.02-07); rest "পক্ষ ছাড়া" |
| `month` | মাস / Month; টাকা | Σ by month of `entry_date` |
| `voucher` | তারিখ, নম্বর, পক্ষ, খাত, টাকা / Date, number, party, headings, amount | One row per voucher; several headings joined (FR-M23.02-07) |

Totals: Σ of the rows over the whole filter = the reconciliation figure above.

Worked example (storyline, 01/12–21/12/2026, `scope=running`, `group_by=account`, BR-M23.02-06):

| Heading | Amount ৳ | Lines |
|---|---|---|
| 5100 বীজ ও চারা | 300.00 | Seedbed of CC-26-K7Q2-0012, 20/12 |
| 5110 সার | 550.00 | IU-26-K7Q2-0001, 15/12 |
| 5130 সেচ | 1,800.00 | EX-26-SRV0-0003, 09/12; EX-26-K7Q2-0003 ৳1,500.00 and its reversal shown as two rows that cancel |
| 5140 মজুরি | 2,350.00 | 250.00 (12/12) + 1,200.00 (15/12) + 600.00 (16/12) + 300.00 (17/12) |
| 5180 জ্বালানি | 550.00 | EX-26-K7Q2-0004, 12/12 |
| 5190 মেরামত | 1,200.00 | EX-26-K7Q2-0005, 18/12 |
| 5200 পরিবহন | 300.00 | Van of SL-26-K7Q2-0043 150.00 + EX-26-K7Q2-0005 150.00 |
| 5210 ঋণের খরচ ও সুদ | 300.00 | Fee of LR-26-K7Q2-0001, 10/12 |
| 5220 ব্যাংক ও মোবাইল চার্জ | 37.00 | Charge of TR-26-K7Q2-0001, 10/12 |
| **মোট** | **7,387.00** | 300 + 550 + 1,800 + 2,350 + 550 + 1,200 + 300 + 300 + 37 |

With `scope=all`: + বিক্রি করা মালের খরচ ৳9,144.00 − মজুদে যাওয়া খরচ ৳408.00 + ভাগ, ক্ষতি ও মেলানো ৳10,500.00 → 7,387.00 + 9,144.00 − 408.00 + 10,500.00 = ৳26,623.00. With `group_by=month` the single row "ডিসেম্বর ২০২৬" holds ৳7,387.00. Filtered to CC-26-K7Q2-0012 or PL-004: one line, 5100 ৳300.00.

Reconciliation worked: `all` ৳26,623.00 = the RPT-01 expense of §6.4.1; `running` ৳7,387.00 = its "চাষ ও চালানোর খরচ" section.

### 6.5 Trade reports

#### 6.5.1 RPT-08 বিক্রির রিপোর্ট / Sales report

| Item | Value |
|---|---|
| Purpose | Every sale (and sale return) of a period with price, discount, how it was paid, what is still due and, for those allowed, cost and margin; grouped by voucher, item, buyer, crop cycle, day or month |
| Owning feature | M23.02 (FR-M23.02-01 to -05, BR-M23.02-01, -02, -05) |
| Screens | PG-A57 tab "বিক্রি", PG-W19 |
| API | `GET /businesses/{b}/reports/sales?period=&from=&to=&group_by=&filter[party_id]=&filter[item_id]=&filter[item_type]=&filter[operation_id]=&filter[settlement]=&include_returns=&hide_reversed=&limit=&cursor=` |
| Export | `POST /businesses/{b}/reports/sales/export`; audit `core.report.sales.exported` |
| Permissions | View `core.report.sales.view` (O M V); cost, margin and margin after charges `core.ledger.ledger.view` (O M V); export `core.report.sales.export` (O M V) |
| Formats | PDF, XLSX, CSV |
| Offline | Local (synced vouchers and ledger entries, FR-M23.02-13) |
| Reconciliation | Net sales = Σ (credit − debit) on 4010 and 4020 from `sale` entries − Σ (debit − credit) on 4900 from `sale_return` entries; cost = Σ (debit − credit) on 5010 from the same entries; received now + set off + due at sale = net sales (BR-M23.02-02); lines on these accounts from other sources are listed as "অন্য এন্ট্রি" (MSG-M23.02-04) |

Filters (M23.02 item 2): `group_by` (`voucher` default, `item`, `party`, `operation`, `day`, `month`); `filter[party_id]` (or `none` = নগদ ক্রেতা); `filter[item_id]`; `filter[item_type]`; `filter[operation_id]`; `filter[settlement]` (`all` default, `paid`, `due`, `set_off`); `include_returns` (on); `hide_reversed` (off).

Sorting: BR-M23.06-09 (vouchers oldest first; groups by net, highest first; "নগদ ক্রেতা" and "কোনো চক্র নয়" last).

Columns (per voucher row; a sale return row has the same columns with negative amounts; BR-M23.02-01):

| # | Column BN / EN | API field | Formula | Money key |
|---|---|---|---|---|
| 1 | তারিখ / Date | `entry_date` | Ledger `entry_date` of the posting entry | — |
| 2 | নম্বর / Number | `number` | Voucher number | — |
| 3 | ক্রেতা / Buyer | `party.name` | Party, or "নগদ ক্রেতা" (MSG-M12.01-13) | — |
| 4 | কী বিক্রি / Goods | `goods` | Item names and quantities, e.g. "ব্রি ধান ৪৯ ২০০ কেজি (৫ মণ)" | — |
| 5 | দাম / Gross | `gross` | `subtotal` = Σ round₂(qty × rate) | — |
| 6 | ছাড় / Discount | `discount` | `discount_total` | — |
| 7 | বিক্রি (ছাড়ের পরে) / Net sales | `net` | `total` = gross − discount = the credit on 4010 and 4020 of the entry | — |
| 8 | নগদে বা ব্যাংকে পেলাম / Received now | `received` | Σ payment lines on payment accounts | — |
| 9 | দাদন থেকে কাটা / Set off | `set_off` | Σ set-off lines on 2110 (M13.05) | — |
| 10 | বাকি রইল / Due at sale | `due_at_sale` | net − received − set off | — |
| 11 | এখনো বাকি / Still due today | `due_now` | The open amount of this voucher's item in M13.04 today (BR-M13.04-02); "—" for a sale with nothing left open | — |
| 12 | বিক্রি করা মালের খরচ / Cost of goods sold | `cogs` | Σ (debit − credit) on 5010 of the entry | ✓ |
| 13 | লাভ (খরচ বাদে) / Margin | `margin` | net − cost | ✓ |
| 14 | বিক্রির খরচ / Selling charges | `charges` | Σ charge lines (FR-M12.01-11), outside net sales; they are expenses in RPT-09 | — |
| 15 | বিক্রির খরচ বাদে লাভ / Margin after charges | `margin_after_charges` (totals) | margin − selling charges | ✓ |

Grouped rows (FR-M23.02-03): `item` and `operation` add the item lines (quantity in the base unit, the sale unit in brackets when all lines used one unit); `party`, `day` and `month` add the voucher rows.

Totals: count and the sum of every amount column over the whole filter, plus `other_entries`.

Worked example (storyline, 01/12–21/12/2026, `group_by=voucher`, owner; BR-M23.02-05):

| Date | Number | Buyer | Goods | Gross | Disc. | Net | Received | Set off | Due at sale | Still due 21/12 | Cost | Margin | Charges |
|---|---|---|---|---|---|---|---|---|---|---|---|---|---|
| 09/12 | SL-26-K7Q2-0042 | করিম মিয়া | ব্রি ধান ৪৯ ২০০ কেজি (৫ মণ × ৳১,২০০.০০) | 6,000.00 | 0.00 | 6,000.00 | 4,000.00 | 0.00 | 2,000.00 | 500.00 | 3,048.00 | 2,952.00 | 0.00 |
| 12/12 | SL-26-K7Q2-0043 | মতিন | খড় ৫০০ কেজি × ৳৪.০০ | 2,000.00 | 100.00 | 1,900.00 | 1,900.00 | 0.00 | 0.00 | — | 0.00 | 1,900.00 | 150.00 |
| 16/12 | SL-26-K7Q2-0044 | বশির | ব্রি ধান ৪৯ ৪০০ কেজি (১০ মণ × ৳১,০০০.০০) | 10,000.00 | 0.00 | 10,000.00 | 0.00 | 10,000.00 | 0.00 | — | 6,096.00 | 3,904.00 | 0.00 |
| **মোট (৩)** | | | | **18,000.00** | **100.00** | **17,900.00** | **5,900.00** | **10,000.00** | **2,000.00** | **500.00** | **9,144.00** | **8,756.00** | **150.00** |

Arithmetic:

- Gross: 5 × 1,200.00 = 6,000.00; 500 × 4.00 = 2,000.00; 10 × 1,000.00 = 10,000.00; Σ 18,000.00. Net: 18,000.00 − 100.00 = ৳17,900.00.
- Cost: round₂(200 × 15.2400) = 3,048.00; round₂(400 × 15.2400) = 6,096.00; খড় at ৳0.00 (LT-26-K7Q2-0005); Σ ৳9,144.00. Margin: 17,900.00 − 9,144.00 = ৳8,756.00; after charges 8,756.00 − 150.00 = ৳8,606.00.
- Received + set off + due at sale = 5,900.00 + 10,000.00 + 2,000.00 = ৳17,900.00 = net.
- Still due: CL-26-K7Q2-0015 (14/12, ৳1,500.00) left ৳500.00 of SL-26-K7Q2-0042 open.

For a Viewer without `core.ledger.ledger.view` (custom role), columns 12, 13 and 15 are left out of the screen, the JSON and the file, with MSG-M23.06-08.

By item (default order `-net`): ব্রি ধান ৪৯ ৬০০ কেজি (১৫ মণ) net ৳16,000.00, cost ৳9,144.00, margin ৳6,856.00; খড় ৫০০ কেজি net ৳1,900.00, cost ৳0.00, margin ৳1,900.00; total ৳17,900.00 / ৳9,144.00 / ৳8,756.00. By crop cycle: one row CC-26-K7Q2-0003 ৳17,900.00 / ৳9,144.00 / ৳8,756.00 (all lines came from its lots).

Reconciliation worked: Cr 4010 = 6,000.00 + 1,900.00 + 10,000.00 = ৳17,900.00 = net sales; no 4020 or 4900 line and no "অন্য এন্ট্রি". Dr 5010 = 3,048.00 + 6,096.00 = ৳9,144.00, the 5010 line of RPT-01 (§6.4.1).

#### 6.5.2 RPT-10 মজুদের রিপোর্ট / Stock report

| Item | Value |
|---|---|
| Purpose | What is in stock on a date and what it is worth (`balance`), and how an item came and went in a period (`movement`) |
| Owning feature | M23.02 (FR-M23.02-08 to -10, BR-M23.02-04, -07, -08) |
| Screens | PG-A57 tab "মজুদ", PG-W19; the dashboard card "মজুদ কম" opens PG-A31 |
| API | `GET /businesses/{b}/reports/stock?view=balance&as_of=&group_by=&filter[store_id]=&filter[item_type]=&filter[item_id]=&filter[low]=&include_zero=`; `GET …/reports/stock?view=movement&from=&to=&filter[item_id]=` |
| Export | `POST /businesses/{b}/reports/stock/export`; audit `core.report.stock.exported` |
| Permissions | View `core.report.stock.view` (O M V); average and value `core.ledger.ledger.view`; export `core.report.stock.export` (O M V) |
| Formats | PDF, XLSX, CSV |
| Offline | Local for `balance` as of today (`stock_balance`, `item_costs`); an earlier date needs internet (MSG-M23.02-07) |
| Reconciliation | Value of the `input` items = 1200; of `crop` and `crop_variety` = 1210; of `goods` = 1220, on any date (BR-M23.02-04); a difference shows MSG-M23.02-08 |

Filters (M23.02 item 2): `view` (`balance` default, `movement`); `as_of` (today); `group_by` (`item` default, `store`, `lot`, `category`); `filter[store_id]`; `filter[item_type]`; `filter[item_id]` (required for `movement` when more than 50 items moved, MSG-M23.02-13); `filter[low]`; `include_zero`.

Sorting: BR-M23.06-09 (stock-account blocks by code, items by name).

Columns, `balance` view:

| # | Column BN / EN | API field | Formula | Money key |
|---|---|---|---|---|
| 1 | পণ্য / Item | `name` | Item name; expired-lot stock on its own row "মেয়াদ শেষ" (MSG-M23.02-12) | — |
| 2 | ধরন / Type | `item_type` | Label of the type | — |
| 3 | পরিমাণ / Quantity | `qty_base`, `unit` | Σ `qty_base` of the item's movements up to the end of `as_of` | — |
| 4 | গড় খরচ / Average cost | `avg_cost` | From `item_costs` history on that date (M13.07), 4 decimals | ✓ |
| 5 | মূল্য / Value | `value` | Σ `total_cost` of the movements + Σ `cost_adjustments.amount` up to that date | ✓ |
| 6 | কম মজুদ / Low | `low` | The M09.04 mark for today | — |
| — | খাতের মোট / Stock-account total | `accounts[].value`, `ledger_balance`, `matched` | Σ value of the block; compared with the account's balance | ✓ |
| — | Store or lot row | — | round₂(qty × item average); the item adds "পয়সার হিসাবের পার্থক্য" (MSG-M23.02-06) for a rounding difference (FR-M23.02-09) | ✓ |

Columns, `movement` view: opening quantity and value; one line per movement type, or with `filter[item_id]` every movement with date, voucher and lot; closing quantity and value (FR-M23.02-10).

Worked example (storyline, as of 21/12/2026, `view=balance`, `group_by=item`, owner; BR-M23.02-07, in the default order):

| Item | Type | Quantity | Average ৳ | Value ৳ | Note |
|---|---|---|---|---|---|
| ইউরিয়া | input | ১৮০ কেজি | 27.5000 | 4,950.00 | Level 100 kg, not low |
| এমওপি | input | ৫০ কেজি | 20.4858 | 1,024.29 | The `item_costs` value of PU-26-K7Q2-0002 with its van share (BR-M11.01-04) |
| জিপসাম | input | ২০ কেজি | 20.4855 | 409.71 | Same |
| ব্রি ধান ৪৯ (বীজ) | input | ৪০ কেজি | 15.2400 | 609.60 | Seed kept, OU-26-K7Q2-0002 |
| ম্যালাথিয়ন | input | ১.৫ লিটার | 500.0000 | 750.00 | Lot MX-2611, expiry 30/11/2027 |
| **1200 উপকরণ মজুদ** | | | | **7,743.60** | 4,950.00 + 1,024.29 + 409.71 + 609.60 + 750.00 |
| খড় | crop | ১,৯০০ কেজি | 0.0000 | 0.00 | LT-0005 1,000 kg; LT-0003 900 kg |
| বিনা ধান ৭ | crop_variety | ৬০০ কেজি | 13.0000 | 7,800.00 | LT-0002 |
| ব্রি ধান ২৮ | crop_variety | ৭০০ কেজি | 30.0000 | 21,000.00 | "লট ছাড়া" |
| ব্রি ধান ৪৯ | crop_variety | ৯৮০ কেজি | 15.2400 | 14,935.20 | LT-0001 200 kg; LT-SRV0-0001 120 kg; LT-0004 660 kg |
| **1210 ফসল মজুদ** | | | | **43,735.20** | 0.00 + 7,800.00 + 21,000.00 + 14,935.20 |
| **মোট মজুদ** | | | | **51,478.80** | 7,743.60 + 43,735.20; 1220 ৳0.00 |

ব্রি ধান ৪৯ by lot (`group_by=lot`): round₂(200 × 15.2400) = 3,048.00; round₂(120 × 15.2400) = 1,828.80; round₂(660 × 15.2400) = 10,058.40; Σ ৳14,935.20, so no rounding line.

Movement example (ব্রি ধান ৪৯, 01/12–21/12/2026, BR-M23.02-08): opening 1,700 kg ৳25,500.00; 05/12 true-up +৳408.00 → ৳25,908.00; 09/12 SL-26-K7Q2-0042 −200 kg −৳3,048.00 → 1,500 kg ৳22,860.00; 10/12 seed kept OU-26-K7Q2-0002 −40 kg −৳609.60 → 1,460 kg ৳22,250.40; 12/12 lot split 0; 14/12 own use OU-26-K7Q2-0003 −80 kg −৳1,219.20 → 1,380 kg ৳21,031.20; 16/12 SL-26-K7Q2-0044 −400 kg −৳6,096.00 → 980 kg ৳14,935.20. Check: 25,500.00 + 408.00 − (3,048.00 + 609.60 + 1,219.20 + 6,096.00) = 25,908.00 − 10,972.80 = ৳14,935.20.

Reconciliation worked (BR-M23.02-07): 1210 debits 24,000.00 + 37,908.00 + 15,600.00 = ৳77,508.00; credits 12,000.00 + 3,048.00 + 7,800.00 + 2,400.00 + 300.00 + 609.60 + 1,219.20 + 6,096.00 + 300.00 = ৳33,772.80; balance 77,508.00 − 33,772.80 = ৳43,735.20 = the 1210 block. 1200: 2,700.00 + 3,800.00 − 250.00 + 609.60 + 1,434.00 − 550.00 = ৳7,743.60 = the 1200 block.

### 6.6 Party reports

#### 6.6.1 RPT-04 পাওনা-দেনা / Receivables and payables, with ageing

| Item | Value |
|---|---|
| Purpose | Who owes the farm and whom the farm owes on a date, by group (buyers, suppliers, workers, loans and দাদন), with the age of the oldest open amount |
| Owning feature | M13.04 (FR-M13.04-01 to -14, BR-M13.04-01 to -05); the dues tab of PG-A57 is the same report (FR-M23.02-12) |
| Screens | PG-A53, PG-A57 tab "বাকি", PG-W17; dashboard card "পাবো ও দেবো" |
| API | `GET /businesses/{b}/dues?as_of=&filter[group]=&filter[side]=&filter[bucket]=&q=&sort=&limit=50&cursor=`; open items of one party `GET /businesses/{b}/dues/{party_id}/items?as_of=` |
| Export | `POST /businesses/{b}/dues/export` (the existing path, FR-M23.06-09, FR-M13.04-11; web, online) with `as_of`, the filters (`filter` with `group`, `side`, `bucket`; `q`; `sort`), `format` (`csv`, `pdf`) and `language`; audit `core.ledger.dues.exported` |
| Permissions | View `core.ledger.dues.view` (O M V); export `core.ledger.dues.export` (O M V) |
| Formats | CSV, PDF |
| Offline | Local (synced `party_balance` rows and ledger lines, aged with the phone's date, FR-M13.04-10) |
| Reconciliation | Group totals = the balances of 1100 (buyers), 2010 (suppliers), 2020 with 1110 netted per worker (workers), 1120, 2100 and 2110 (loans) on the date |

Filters: `as_of` (today); `filter[group]` (`all`, `customer`, `supplier`, `wages`, `loans`); `filter[side]` (পাবো, দেবো); `filter[bucket]` (0–30, 31–90, 91+); `q` (name); `sort` (`amount_desc` default, `oldest_first`, `name`).

Columns:

| # | Column BN / EN | API field | Formula |
|---|---|---|---|
| 1 | দল / Group | `group` | BR-M13.04-01 |
| 2 | নাম / Party | `party.name` | — |
| 3 | দিক / Side | `side` | পাবো when the net (Σ debit − Σ credit on the group's accounts) is above zero, দেবো when below (FR-M13.04-03) |
| 4 | টাকা / Amount | `amount` | |net| |
| 5 | সবচেয়ে পুরোনো / Oldest open date | `oldest_date` | Date of the oldest open item after first-in-first-out settling (BR-M13.04-02) |
| 6 | কত দিন / Age | `age_days` | `as_of` − item date in whole days |
| 7 | ৩০ দিনের মধ্যে / 0–30 days | `buckets.d0_30` | Σ open items aged ≤ 30 |
| 8 | ৩১–৯০ দিন / 31–90 days | `buckets.d31_90` | Σ open items aged 31–90 |
| 9 | ৯০ দিনের বেশি / Over 90 days | `buckets.d91` | Σ open items aged ≥ 91 (edges from `dues.ageing_days`) |
| — | মোট / Totals per side | `totals.receive`, `totals.pay` | Σ amount; rows; distinct parties; Σ per bucket |

Worked example (storyline, 21/12/2026, all groups, default sort; BR-M13.04-04):

| Side | Group | Party | Amount ৳ | Oldest | Age | 0–30 | 31–90 | 91+ |
|---|---|---|---|---|---|---|---|---|
| পাবো | ঋণ ও দাদন | মতিন (1120) | 8,000.00 | 13/12/2026 LG-26-K7Q2-0001 | 8 | 8,000.00 | | |
| পাবো | ক্রেতা | নাসির | 3,500.00 | 10/12/2026 OB-26-K7Q2-0006 | 11 | 3,500.00 | | |
| পাবো | ক্রেতা | সোহেল | 3,000.00 | 30/11/2026 OB-26-SRV0-0002 | 21 | 3,000.00 | | |
| পাবো | শ্রমিক | কালাম | 1,000.00 | 19/12/2026 WA-26-K7Q2-0001 | 2 | 1,000.00 | | |
| পাবো | ক্রেতা | করিম মিয়া | 500.00 | 09/12/2026 SL-26-K7Q2-0042 | 12 | 500.00 | | |
| পাবো | ক্রেতা | মতিন | 400.00 | 14/12/2026 IN-26-K7Q2-0003 | 7 | 400.00 | | |
| **পাবো মোট** | 6 rows | 5 parties | **16,400.00** | | | **16,400.00** | **0.00** | **0.00** |
| দেবো | ঋণ ও দাদন | গ্রাম সমিতি (2100) | 30,000.00 | 10/12/2026 LR-26-K7Q2-0001 | 11 | 30,000.00 | | |
| দেবো | বিক্রেতা | বাবুল | 2,200.00 | 20/11/2026 EX-26-K7Q2-0002 | 31 | | 2,200.00 | |
| দেবো | বিক্রেতা | মজিদ | 1,300.00 | 09/12/2026 EX-26-SRV0-0003 | 12 | 1,300.00 | | |
| দেবো | বিক্রেতা | বাদল | 1,250.00 | 10/12/2026 OB-26-K7Q2-0007 | 11 | 1,250.00 | | |
| দেবো | বিক্রেতা | হারুন | 1,200.00 | 30/11/2026 OB-26-SRV0-0002 | 21 | 1,200.00 | | |
| দেবো | শ্রমিক | জলিল | 600.00 | 16/12/2026 wage bill (৳300.00 open) and 17/12/2026 (৳300.00) | 5 | 600.00 | | |
| দেবো | শ্রমিক | আমেনা | 250.00 | 12/12/2026 wage bill | 9 | 250.00 | | |
| **দেবো মোট** | 7 rows | 7 parties | **36,800.00** | | | **34,600.00** | **2,200.00** | **0.00** |

নাসির's row holds two open items: 3,000.00 (10/12, 11 days) and 500.00 (13/12, the merge of "নাসির পাইকার", 8 days). মতিন has two rows in two groups and counts once among the 5 parties.

Arithmetic: পাবো 8,000.00 + 3,500.00 + 3,000.00 + 1,000.00 + 500.00 + 400.00 = ৳16,400.00; দেবো 30,000.00 + 2,200.00 + 1,300.00 + 1,250.00 + 1,200.00 + 600.00 + 250.00 = ৳36,800.00; 0–30 of দেবো 36,800.00 − 2,200.00 = ৳34,600.00.

Reconciliation worked: ক্রেতা পাবো 3,500.00 + 3,000.00 + 500.00 + 400.00 = ৳7,400.00 = 1100; বিক্রেতা দেবো 2,200.00 + 1,300.00 + 1,250.00 + 1,200.00 = ৳5,950.00 = 2010; শ্রমিক পাবো ৳1,000.00 = 1110 and দেবো 600.00 + 250.00 = ৳850.00 = 2020; ঋণ ও দাদন পাবো ৳8,000.00 = 1120 and দেবো ৳30,000.00 = 2100 (2110 ৳0.00). So পাবো = 7,400.00 + 1,000.00 + 8,000.00 and দেবো = 5,950.00 + 850.00 + 30,000.00, the dashboard figures.

#### 6.6.2 RPT-05 বাকি খাতা / Party ledger (screen and data)

| Item | Value |
|---|---|
| Purpose | Every entry with one party, like the paper খাতা, with the running balance in "পাবো" or "দেবো"; the source of the statement document (§6.13) |
| Owning feature | M10.02 (FR-M10.02-01 to -12, BR-M10.02-01 to -06); the statement is drawn by the M12.04 renderer (FR-M12.04-14) |
| Screens | PG-A38, PG-W12 (A4 print and Excel export); the hub opens the party list |
| API | `GET /businesses/{b}/parties/{id}/ledger?from=&to=&account_code=&hide_reversed=&limit=50&cursor=`; web statement `POST /businesses/{b}/parties/{id}/statements` → `{ url, expires_at }` |
| Permissions | View `core.party.ledger.view` (all four roles); lines on 2020 and 1110 also to holders of `agri.labor.wage.view`; lines on 1120, 2100, 2110 only with `core.ledger.loan.view` (MSG-M10.02-10) (FR-M10.02-05); share and export `core.party.ledger.export` (O M V) |
| Formats | PDF (statement), text (share message); the web also prints A4 and exports Excel (PG-W12) |
| Offline | Local (400 days); unsent vouchers listed under "পাঠানো হয়নি" (MSG-M10.02-05) |
| Reconciliation | Closing on today with all accounts and no filter = Σ `party_balances.balance` of the party's accounts (FR-M10.02-02) |

Filters (M10.02 item 2): `from` (01/07 of the current fiscal year), `to` (today), `account_code`, `hide_reversed`, `share_format` (`pdf`, `text`), `language` (`document_language`).

Columns:

| # | Column BN / EN | API field | Formula |
|---|---|---|---|
| 1 | তারিখ / Date | `lines[].entry_date` | Entry date; a late line shows MSG-M10.02-06 with the voucher date |
| 2 | কী হলো / What | `lines[].voucher_number`, `description` | Type label, number, first item and quantity or heading, and for a partly paid voucher its total and the part paid (FR-M10.02-04); "বাতিল: {number}" for a reversal |
| 3 | দিলাম / Gave | `lines[].debit` | Debit on a party account (BR-M10.02-01) |
| 4 | পেলাম / Received | `lines[].credit` | Credit on a party account |
| 5 | বাকি / Balance | `lines[].balance`, `side` | Opening + Σ debit − Σ credit so far; above zero "পাবো", below "দেবো", zero "হিসাব শূন্য" |
| — | শুরুর বাকি / Opening | `opening` | Σ (debit − credit) of the listed lines dated before `from` |
| — | শেষের বাকি / Closing | `closing` | Opening + Σ debit − Σ credit |

Worked example (storyline, করিম মিয়া, 01/12–21/12/2026):

| Date | What | দিলাম ৳ | পেলাম ৳ | বাকি |
|---|---|---|---|---|
| | শুরুর বাকি | | | হিসাব শূন্য |
| 09/12/2026 | বিক্রি SL-26-K7Q2-0042 · ব্রি ধান ৪৯ ৫ মণ · দাম ৳৬,০০০.০০, নগদ পেলাম ৳৪,০০০.০০ | 2,000.00 | | পাবো ৳২,০০০.০০ |
| 14/12/2026 | টাকা পেলাম CL-26-K7Q2-0015 · বিকাশে | | 1,500.00 | পাবো ৳৫০০.০০ |
| | শেষের বাকি | **2,000.00** | **1,500.00** | **পাবো ৳৫০০.০০** |

Arithmetic: 0.00 + 2,000.00 − 1,500.00 = ৳500.00. The cash part of SL-26-K7Q2-0042 (৳4,000.00) went to 1010, not 1100, so it is in the description and not a line (BR-M10.02-02).

Reconciliation worked: closing পাবো ৳500.00 = করিম মিয়া's 1100 balance on 21/12/2026 (Part 4a party balances). The second worked example, জলিল over 2020 (BR-M10.02-04), closes "দেবো ৳৬০০.০০" on 18/12/2026; his December wage slip is §6.14.

### 6.7 Farm reports

#### 6.7.1 RPT-11 ফসলের খরচ ও ফলন / Crop cost and yield

| Item | Value |
|---|---|
| Purpose | For each crop cycle (or plot, season, crop, crop year): area, harvest, yield per area, cost, cost per মণ and per বিঘা, sales and profit so far, so that plots and seasons can be compared |
| Owning feature | M08.04 (CropResultService, FR-M08.04-03 to -17, BR-M08.04-01 to -04); groupings, export and hub entry M23.01 (FR-M23.01-01 to -07, -12; BR-M23.01-01 to -03, -06). Declared by `agri.harvest` under the layer rule |
| Screens | PG-A56, PG-W19 tab "ফসলের খরচ ও ফলন"; rows open PG-A22 |
| API | `GET /businesses/{b}/crop-results?crop_year=&season=&item_id=&asset_id=&status=&group_by=` |
| Export | `POST /businesses/{b}/crop-results/export`; XLSX sheets "সারাংশ", "খরচের খাত", "হিসাবের নিয়ম"; audit `agri.harvest.crop_results.exported` |
| Permissions | View `agri.crop_cycle.cycle.view` (all four roles; Data entry quantities only, FR-M08.04-17); money `core.ledger.ledger.view`; export `agri.crop_cycle.cycle.export` (O M V) |
| Formats | PDF, XLSX |
| Offline | Local (FR-M23.01-12) |
| Reconciliation | A cycle's profit = RPT-01 for its `operation_id` with `period=life` (FR-M08.04-10) |

Filters: those of M08.04 (`crop_year`, `season`, `item_id`, `asset_id`, `status`) and `group_by` (`cycle` default, `crop`, `plot`, `season`, `crop_year`).

Sorting and grouping: BR-M23.06-09 and BR-M23.01-01 (money adds up across crops; quantities never; ratios from the sums).

Columns (H = main crop harvested, kg; C = production cost to date; A = area in শতাংশ; f = শতাংশ per display unit, 33 for বিঘা in `<pilot upazila>`; M = cost moved to stock):

| # | Column BN / EN | API field | Formula | Money key |
|---|---|---|---|---|
| 1 | জমি / Plot; চক্র / Cycle | `plot`, `cycle` | — | — |
| 2 | জমির মাপ / Area | `area_dec` | A, shown in শতাংশ and the display unit | — |
| 3 | ফসল / Crop | `crop` | Crop and variety | — |
| 4 | ফলন / Harvest | `harvest_qty` | H; shown in কেজি and মণ (40 kg) | — |
| 5 | শতাংশে ফলন / Yield per শতাংশ | `yield_per_dec` | round₃(H ÷ A) (FR-M08.04-03) | — |
| 6 | বিঘায় ফলন / Yield per বিঘা | `yield_per_unit` | round₃(H × f ÷ A) | — |
| 7 | পরিকল্পনার / Against plan | `plan_pct` | round(H ÷ planned × 100) % | — |
| 8 | খরচ / Cost | `cost` | C (FR-M13.07-05) | ✓ |
| 9 | কেজিতে খরচ / Cost per kg | `cost_per_kg` | round₄(C ÷ H) | ✓ |
| 10 | মণে খরচ / Cost per মণ | `cost_per_maund` | round₂(C × 40 ÷ H) | ✓ |
| 11 | বিঘায় খরচ / Cost per বিঘা | `cost_per_unit_area` | round₂(C × f ÷ A) | ✓ |
| 12 | বিক্রি / Sales | `sales`, `sold_qty` | FR-M08.04-08: Σ (credit − debit) on 4010 and 4020 less Σ (debit − credit) on 4900 for the cycle's `operation_id`; quantity sold net of returns (−Σ `qty_base` of `sale_out` and `sale_return_in` from the cycle's lots) | ✓ (amount) |
| 13 | এখন পর্যন্ত লাভ / Profit so far | `profit` | RPT-01 of the cycle, `life` | ✓ |
| 14 | ঘরে আছে / In stock | `stock_on_hand` | Lots of the cycle (FR-M13.06-06), at cost | ✓ (value) |
| 15 | অবস্থা / Mark | `result_mark` | "চলমান" or "চূড়ান্ত" (FR-M08.04-14) | — |

Totals: Σ A, Σ H (one crop only), Σ C, Σ sales, Σ profit; ratios from the sums; "কোনো ফসলে ধরা হয়নি এমন খামারের খরচ" under the table (FR-M08.04-16).

Worked example (storyline state of 09/12/2026, crop year 2026, খরিফ-২, `group_by=plot`; BR-M23.01-02):

| Plot | Cycle | Area | Crop | H | Yield per বিঘা | C ৳ | Cost per মণ ৳ | Profit so far ৳ | Mark |
|---|---|---|---|---|---|---|---|---|---|
| PL-001 উত্তরের জমি | CC-26-K7Q2-0003 | ৩৩ শতাংশ | ধান (ব্রি ধান ৪৯) | ২,৫০০ কেজি | ২,৫০০ কেজি | 38,100.00 | 609.60 | 14,760.00 | চলমান |
| PL-003 নদীর ধারের জমি | CC-26-K7Q2-0005 | ৪০ শতাংশ | ধান (বিনা ধান ৭) | ১,২০০ কেজি | ৯৯০ কেজি | 15,600.00 | 520.00 | −7,800.00 | চলমান |
| **মোট** | 2 | **৭৩ শতাংশ** | ধান | **৩,৭০০ কেজি** | **১,৬৭২.৬০৩ কেজি** | **53,700.00** | **580.54** | **6,960.00** | চলমান |

Arithmetic:

- CC-0003: yield per বিঘা = round₃(2,500 × 33 ÷ 33) = 2,500.000 kg; cost per মণ = round₂(38,100.00 × 40 ÷ 2,500) = ৳609.60; per শতাংশ round₃(2,500 ÷ 33) = 75.758 kg; against plan round(2,500 ÷ 2,400 × 100) = 104%; cost per kg round₄(38,100.00 ÷ 2,500) = 15.2400.
- CC-0005: yield per বিঘা = round₃(1,200 × 33 ÷ 40) = 990.000 kg; cost per মণ = round₂(15,600.00 × 40 ÷ 1,200) = ৳520.00; cost per বিঘা round₂(15,600.00 × 33 ÷ 40) = ৳12,870.00.
- Total: round₃(3,700 × 33 ÷ 73) = 1,672.603 kg; round₂(53,700.00 × 40 ÷ 3,700) = ৳580.54 (not the average of 609.60 and 520.00); profit 14,760.00 − 7,800.00 = ৳6,960.00.

Reconciliation worked: CC-0003 4010 ৳30,000.00 − 5010 ৳15,048.00 − (C − M) ৳192.00 = ৳14,760.00; CC-0005 5900 credit ৳15,600.00 − C ৳15,600.00 − 5175 ৳7,800.00 = −৳7,800.00. Each equals RPT-01 with `operation_id` and `period=life` on 09/12/2026.

Return check of column 12 (what-if SR-26-K7Q2-0001, Part 4b BR-M12.03-02: on 11/12/2026 করিম মিয়া returns 1 মণ of SL-26-K7Q2-0042, Dr 4900 ৳1,200.00 with CC-26-K7Q2-0003). From the state above, ignoring the storyline's later movements, CC-0003 shows sales 30,000.00 − 1,200.00 = ৳28,800.00 for 1,000 − 40 = 960.000 kg (24 মণ), and profit so far 14,760.00 − (1,200.00 − 609.60) = ৳14,169.60. A sum of 4010 lines alone would wrongly stay at ৳30,000.00.

#### 6.7.2 RPT-13 পরিকল্পনা বনাম কাজ / Crop calendar: planned vs actual

| Item | Value |
|---|---|
| Purpose | How many planned tasks of a crop cycle were done on time, early or late, missed or skipped, and which work was done without a plan |
| Owning feature | M06.04 (FR-M06.04-12, -13, BR-M06.04-06, -07) |
| Screens | PG-A22 (summary line), PG-A24, PG-W07 |
| API | `GET /businesses/{b}/operations/{id}/plan-vs-actual?as_of=` |
| Export | `POST /businesses/{b}/operations/{id}/plan-vs-actual/export` (FR-M06.04-17, new); audit `agri.crop_cycle.plan_vs_actual.exported`. The existing `GET …/calendar/export` stays the export of the calendar list, not of this report |
| Permissions | View `agri.crop_cycle.schedule.view` (all four roles); export `agri.crop_cycle.schedule.export` (O M V) |
| Formats | PDF, XLSX |
| Offline | Local |
| Reconciliation | Not a money report. Counts: counted = on time + early + late + missed; skipped, due and unplanned are not counted (BR-M06.04-06) |

FR-M06.04-17. RPT-13 shall be exportable through `POST /businesses/{b}/operations/{id}/plan-vs-actual/export` with `as_of`, `format` (`pdf`, `xlsx`) and `language`, under FR-M23.06-09 and FR-M23.06-10, with the key `agri.crop_cycle.schedule.export` [PROPOSED]. The file holds the summary line and one row per occurrence and unplanned activity.

Filters: `as_of` (today). Sorting: fixed (BR-M23.06-09).

Columns:

| # | Column BN / EN | API field | Formula |
|---|---|---|---|
| 1 | কাজ / Task | `rows[].title` | Schedule title, or the activity for an unplanned row |
| 2 | নির্ধারিত দিন / Due | `rows[].due_on` | Occurrence date D |
| 3 | করা হয়েছে / Done | `rows[].done_on` | Date of the linked activity, or status |
| 4 | আগে/পরে (দিন) / Days off | `rows[].diff_days` | done − D |
| 5 | ফল / Class | `rows[].class` | সময়মতো if |done − D| ≤ T; আগে if done < D − T; দেরিতে if done > D + T; হয়নি (`missed`); বাদ (`skipped`); বাকি (pending, not yet missed); পরিকল্পনা ছাড়া (unplanned); T = `calendar.on_time_days` |
| — | সারাংশ / Summary | `on_time`, `early`, `late`, `missed`, `skipped`, `due`, `unplanned`, `counted` | MSG-M06.04-08; score = round(on time ÷ counted × 100) % |

Worked example (M06.04 sample, CC-26-K7Q2-0007, as of 31/12/2026, T = 2; BR-M06.04-07):

| Task | Due | Done | Days off | Class |
|---|---|---|---|---|
| সেচ দিন | ৩০/১১/২০২৬ | ৩০/১১/২০২৬ | ০ | সময়মতো |
| বালাইনাশক দেখুন | ০৫/১২/২০২৬ | ০৫/১২/২০২৬ | ০ | সময়মতো |
| সেচ দিন | ১০/১২/২০২৬ | ১৫/১২/২০২৬ | +৫ | দেরিতে |
| বালাইনাশক দেখুন | ১২/১২/২০২৬ | বাদ ("বৃষ্টি, মাঠে যাওয়া হয়নি") | — | বাদ |
| ইউরিয়া দিন ও মাটি তুলুন | ১৫/১২/২০২৬ | ১৫/১২/২০২৬ | ০ | সময়মতো |
| বালাইনাশক দেখুন | ১৯/১২/২০২৬ | ১৯/১২/২০২৬ | ০ | সময়মতো |
| সেচ দিন | ২০/১২/২০২৬ | ২১/১২/২০২৬ | +১ | সময়মতো |
| আগাছা পরিষ্কার করুন | ২৫/১২/২০২৬ | ২৩/১২/২০২৬ | −২ | সময়মতো |
| বালাইনাশক দেখুন | ২৬/১২/২০২৬ | হয়নি | — | হয়নি |
| সেচ দিন | ৩০/১২/২০২৬ | — | — | বাকি |
| জমির আইল মেরামত | — | ০৮/১২/২০২৬ | — | পরিকল্পনা ছাড়া |

Counted = 6 on time + 1 off time (late) + 1 missed = 8; score round(6 ÷ 8 × 100) = 75%; summary "৬/৮টি কাজ সময়মতো · ১টি আগে বা পরে · ১টি হয়নি · ১টি পরিকল্পনার বাইরে". The attendance of 15/12/2026 is not plannable and is not listed.

### 6.8 Area reports (M23.04)

#### 6.8.1 RPT-14 এলাকা অনুযায়ী বিক্রি ও পাওনা / Sales and receivables by area [PROPOSED, OI-13]

| Item | Value |
|---|---|
| Purpose | A business's own sales and buyers' dues grouped by the area its buyers live in |
| Owning feature | M23.04 (FR-M23.04-11 to -13, BR-M23.04-01, -06) |
| Screens | PG-A57 tab "এলাকা", PG-W19 |
| API | `GET /businesses/{b}/reports/by-area?period=&from=&to=&level=&filter[group]=` |
| Export | `POST /businesses/{b}/reports/by-area/export`; audit `core.report.sales_by_area.exported` |
| Permissions | View `core.report.area.view` (O M V); export `core.report.area.export` (O M V) |
| Formats | PDF, XLSX, CSV |
| Offline | None (online only, FR-M23.04-13); offline shows MSG-M23.06-02 |
| Reconciliation | Net sales total = RPT-08 net sales; money owed total = the 1100 balance on the end date (FR-M23.04-12) |

Filters: period; `level` (`village`, `union`, `upazila`, `district`); `filter[group]` (`all` default, `customer`).

Columns: এলাকা / Area (at the level; then "এলাকা জানা নেই" and "নগদ ক্রেতা"); বিক্রি করা ক্রেতা / Buyers with a sale (distinct parties with a sale in the period); বিক্রি (ছাড়ের পরে) / Net sales (Σ RPT-08 voucher rows by the party's location now); ক্রেতার বাকি / Money owed (the party's 1100 balance at the period's end). Sorting `-net_sales` (BR-M23.06-09).

Worked example (storyline amounts with the what-if party locations of BR-M23.04-06, 01/12–21/12/2026, `level=union`), in the default order:

| Area | Buyers | Net sales ৳ | Money owed on 21/12 ৳ |
|---|---|---|---|
| `<pilot upazila>` পৌরসভা | 1 (বশির) | 10,000.00 | 0.00 |
| ইউনিয়ন A | 2 (করিম মিয়া 6,000.00, মতিন 1,900.00) | 7,900.00 | 900.00 (500.00 + 400.00) |
| এলাকা জানা নেই | 0 | 0.00 | 6,500.00 (নাসির 3,500.00 + সোহেল 3,000.00) |
| নগদ ক্রেতা | 0 | 0.00 | — |
| **মোট** | **3** | **17,900.00** | **7,400.00** |

Reconciliation worked: 10,000.00 + 7,900.00 = ৳17,900.00 = RPT-08 net sales; 900.00 + 6,500.00 = ৳7,400.00 = 1100 on 21/12/2026.

#### 6.8.2 RPT-15 এলাকাভিত্তিক প্ল্যাটফর্ম রিপোর্ট / Location-wise platform report

| Item | Value |
|---|---|
| Purpose | Counts of businesses, members, plots, area under crop and harvested quantity by location, for platform staff, with small cells suppressed and no money in R1 |
| Owning feature | M23.04 (FR-M23.04-01 to -10, -14; BR-M23.04-02 to -05) |
| Screens | PG-D22 (admin panel) |
| API | `GET /admin/reports/location?period_kind=&period_key=&parent_id=&level=&business_type=&metrics=&dimension=` (reads only `report_location_stats`) |
| Export | `POST /admin/reports/location/export`; XLSX, CSV |
| Permissions | View `admin.location_report.view`; export `admin.location_report.export` (§2.4 admin roles, FR-M23.04-09) |
| Offline | Not applicable (admin web) |
| Reconciliation | Not a money report. A parent's figure is the sum of its children before suppression; a suppressed cell shows "<৫" (`report.location_min_businesses` = 5) and is never derivable by subtraction (secondary suppression, BR-M23.04-04) |

Columns: এলাকা / Location; one column per metric of BR-M23.04-02 (`businesses_total`, `businesses_active`, `members`, `agri.farm.plots`, `agri.farm.plot_area`, `agri.crop_cycle.cycles`, `agri.crop_cycle.cycle_area`, `agri.harvest.harvest_qty`), with the crop and season dimensions as sub-rows; the rebuild time of the nightly job. Levels from division down to union or ward, never villages (BR-M23.04-03). Money totals wait for OI-137.

Worked example (what-if, BR-M23.04-04): upazila `<pilot upazila>`, `businesses_active`: union A ৭, union B <৫ (secondary), union C <৫ (3), union D ৯, upazila ২৫. Crop rows (BR-M23.04-05): union A, ধান, খরিফ-২: 11 cycles from 7 businesses, 382.0000 শতাংশ, 9,840.000 kg.

### 6.9 Summary and home screen

#### 6.9.1 RPT-16 সব ব্যবসা মিলিয়ে / Combined summary

| Item | Value |
|---|---|
| Purpose | One row per business of the user with its money, dues and profit, and a total of the businesses the user owns |
| Owning feature | M01.04, M13.06 (FR-M13.06-13, -14); card figures M23.03 (FR-M23.03-12) |
| Screens | PG-A14 (business switcher, "সব ব্যবসা মিলিয়ে"), PG-W02 |
| API | `GET /me/businesses/summary?period=` |
| Export | None |
| Permissions | `core.report.summary.view` in each business (O M V); money fields null where the user lacks `core.ledger.ledger.view` or `core.ledger.dues.view` |
| Offline | Last copy (MSG-M23.06-03) |
| Reconciliation | Each row = that business's own dashboard (BR-M23.03-02); the total row adds only businesses with `owner_user_id` = the user (FR-M13.06-13, OI-127) |

Columns: ব্যবসা / Business; ভূমিকা / Role; নগদ ও ব্যাংক / Cash and bank (`cash_bank`); পাবো (`receivable`); দেবো (`payable`); লাভ বা ক্ষতি / Profit (`profit`, for the period); the line "নিজের ব্যবসার মধ্যে লেনদেন" with "মিলেছে" or MSG-M13.06-15 (FR-M13.06-14).

Worked example (storyline, 21/12/2026 08:00, `this_month`, owner রহিম; BR-M23.03-07): row "রহিম খামার" ৳৫২,৮২৯.০০ · পাবো ৳১৬,৪০০.০০ · দেবো ৳৩৬,৮০০.০০ · ক্ষতি ৳৬,৫২৩.০০. "রহিম নার্সারি" gets its row from its own ledger; its December figures other than the inter-business transfers are outside the storyline and are not shown. IB-26-K7Q2-0001 moves ৳10,000.00 between the two and changes neither profit (M13.09).

#### 6.9.2 Dashboard cards (M23.03)

The home tab (PG-A13, web PG-W03) shows the cards that M23.06 resolves for the user, in registry order (FR-M23.03-01). `GET /businesses/{b}/dashboard?period=&cards=` returns them; each card's provider runs on its own and a failed card shows MSG-M23.03-02 (FR-M23.03-03). Reading writes no audit event (FR-M23.03-14).

| Order | Card key | Label BN / EN | Figure and formula | Source (must match to the paisa) | Permission | Period-aware | Opens | Rows | Empty | Offline |
|---|---|---|---|---|---|---|---|---|---|---|
| 10 | `core.ledger.period_totals` | আয়, খরচ, লাভ / Income, expense, profit | Income, expense, profit of FR-M13.06-01 for the period; profit below zero "ক্ষতি" in red; MSG-M13.06-17 when `late_entries` > 0 | RPT-01 totals | `core.ledger.profit.view` | Yes | PG-A55 for the same period | 3 figures | ৳০.০০ shown | Local |
| 20 | `core.ledger.cash_bank` | নগদ ও ব্যাংক / Cash and bank | Σ balances of payment accounts; one row per account (cash, bank, wallet, then code) with last 4 digits; "পাঠানো হয়নি: {amount}" on the phone | RPT-06 payment rows; PG-A48 "মোট টাকা" | `core.ledger.ledger.view` | No (now) | PG-A48 | All payment accounts | ৳০.০০ shown | Local |
| 30 | `core.ledger.dues` | পাবো ও দেবো / To receive, to pay | `totals.receive` and `totals.pay` with party counts (MSG-M23.03-10); MSG-M23.03-11 when the 91+ bucket of পাবো > 0 | RPT-04 totals | `core.ledger.dues.view` | No (today) | PG-A53 | 2 | ৳০.০০ shown | Local |
| 40 | `core.operation.today_tasks` | আজকের কাজ / Today's work | Pending occurrences dated today or earlier, oldest first; MSG-M23.03-05 for overdue; MSG-M23.03-03 and MSG-M23.03-04 when none | M41.03 | None; filtered by the schedule types' view keys | No | PG-A24 | `dashboard.tasks_max` (5), then MSG-M23.03-06 | Message | Local |
| 50 | `agri.crop_cycle.running_cycles` | চলমান ফসল / Crops growing now | Cycles `active` or `harvesting`, newest activity first; days since `started_on` (MSG-M23.03-08); C to date for holders of `core.ledger.ledger.view` | M06.01, FR-M13.07-05 (same as PG-A22) | `agri.crop_cycle.cycle.view`; money `core.ledger.ledger.view` | No | PG-A22 (row), PG-A20 (সব দেখুন) | `dashboard.cycles_max` (3), then "সব দেখুন ({n})" | MSG-M23.03-07 | Local |
| 60 | `core.inventory.low_stock` | মজুদ কম / Low stock | Items at or below `low_stock_qty`, lowest share of the level first, MSG-M23.03-09 | M09.04 | `core.inventory.stock.view` | No | PG-A31 with "শুধু কম মজুদ" | `dashboard.low_stock_max` (3) and the count of the rest | Hidden | Local |

Who sees which card (BR-M23.03-08): Owner and Manager all six with cost; Data entry today's work, crops without cost and low stock; Viewer the money cards, today's work without the tick box, crops with cost and low stock, and no "+".

Mock-up (storyline, 21/12/2026 08:00, owner রহিম, "এই মাস"). It is the same mock-up as Part 5a BR-M23.03 (story of PG-A13), so that the cards match AC-M23.03-01:

```
┌─────────────────────────────────────────────────┐
│ রহিম ▾                                 ⟳ ০   🔔 │
│ এই মাস ▾            হিসাব ২১/১২ সকাল ৮:০০ পর্যন্ত │
│ ┌────────────┐ ┌────────────┐ ┌────────────┐    │
│ │ আয়         │ │ খরচ        │ │ ক্ষতি       │    │
│ │ ৳২০,১০০.০০ │ │ ৳২৬,৬২৩.০০ │ │ ৳৬,৫২৩.০০  │    │
│ └────────────┘ └────────────┘ └────────────┘    │
│ নগদ ও ব্যাংক                    ৳৫২,৮২৯.০০  >   │
│   নগদ টাকা ৳২৭,৭৬৬.০০ · ব্যাংক ••••৪৫২১ ৳২৫,০০০.০০ │
│   বিকাশ ৳৬৩.০০ · নগদ (Nagad) ওয়ালেট ৳০.০০          │
│ পাবো (৫ জন)                     ৳১৬,৪০০.০০  >   │
│ দেবো (৭ জন)                     ৳৩৬,৮০০.০০  >   │
│ ── আজকের কাজ ───────────────────────────────     │
│ ☐ সেচ দিন · আলু, পুকুর পাড়ের জমি · ১ দিন পার      │
│ ── চলমান ফসল ───────────────────────────────    │
│ বোরো ২০২৭ – বাড়ির পেছনের জমি · ১ দিন · ৳৩০০.০০   │
│ আলু · পুকুর পাড়ের জমি · ৩১ দিন · ৳{C}             │
├─────────────────────────────────────────────────┤
│  হোম   লেনদেন   খামার   রিপোর্ট   আরও        (+) │
└─────────────────────────────────────────────────┘
```

On a narrow phone a card amount that does not fit wraps under its label; it is never shortened to whole taka [PROPOSED]. `{C}` is the cost to date of CC-26-K7Q2-0007, which the storyline does not give in full (BR-M23.03-05). The "মজুদ কম" card is hidden: ইউরিয়া has 180 kg against a level of 100 kg.

Card arithmetic and reconciliation (BR-M23.03-03): income 17,900.00 + 1,500.00 + 700.00 = ৳20,100.00; expense 9,144.00 + 7,387.00 − 408.00 + 10,500.00 = ৳26,623.00; profit −৳6,523.00 = RPT-01. Cash and bank 27,766.00 + 25,000.00 + 63.00 + 0.00 = ৳52,829.00 = RPT-06 payment rows. পাবো ৳16,400.00 (5 parties) and দেবো ৳36,800.00 (7 parties) = RPT-04 totals. On 31/12/2026: ৳20,300.00, ৳27,823.00, −৳7,523.00 (BR-M23.03-04). The web trend chart's months add up to the `this_fy` totals of RPT-01 (FR-M23.03-13).

AC-M23.03-11. Given the storyline up to 21/12/2026 08:00 and a phone 360 dp wide, when রহিম opens PG-A13 in Bangla, then each of the three totals shows two decimals ("৳২০,১০০.০০", "৳২৬,৬২৩.০০", "৳৬,৫২৩.০০"), an amount that does not fit wraps to the next line, and no card shows a rounded whole-taka figure.

### 6.10 Rules common to every printed document

The R1 documents are the sale memo, money receipt and return receipt (RPT-17), the purchase memo, payment note and purchase-return note (RPT-18), the party statement (RPT-05), the wage slip (RPT-19) and the crop cycle summary sheet (RPT-12). All are drawn by the renderer of M12.04: on the phone the layout is drawn on screen and captured as an image, so the phone's text engine shapes Bangla, and the PDF holds that image (FR-M12.04-02); on the web the server renders an HTML template to PDF or PNG with a headless browser and an open-licence Bangla font (FR-M12.04-03). Both are [PROPOSED, OI-113] until the rendering spike before MS3 has passed on five low-end phones and on real printers (Plan §7 rule 11, AUD C-06, FR-UI-16).

#### 6.10.1 Templates and who declares them

FR-M12.04-15. The renderer shall be a Core service that knows no document by name. Each module shall supply the templates of its own `document` registry entries (BR-M23.06-01) through the same provider mechanism as its report providers, so that Core never names a vertical (Plan §1 rule 2). The R1 templates are [PROPOSED]:

| Template | Document (BN / EN) | Registry | Declared by | Made from | Page | Formats | Phone share audited? | Web download audit event |
|---|---|---|---|---|---|---|---|---|
| `sale_memo` | বিক্রির মেমো / Sales memo | RPT-17 | `core.sales` | voucher `sale` | A5 portrait; narrow (§6.16) | png, pdf | No | `core.sales.memo.downloaded` |
| `collection_receipt` | টাকা পাওয়ার রসিদ / Money receipt | RPT-17 | `core.sales` | voucher `collection` | A5; narrow | png, pdf | No | `core.sales.memo.downloaded` |
| `sale_return_receipt` | ফেরতের রসিদ / Return receipt | RPT-17 | `core.sales` | voucher `sale_return` | A5; narrow | png, pdf | No | `core.sales.memo.downloaded` |
| `purchase_memo` | কেনার মেমো / Purchase memo | RPT-18 | `core.purchase` | voucher `purchase` | A5; narrow | png, pdf | No | `core.purchase.memo.downloaded` |
| `supplier_payment_note` | টাকা দেওয়ার রসিদ / Payment note | RPT-18 | `core.purchase` | voucher `supplier_payment` | A5; narrow | png, pdf | No | `core.purchase.memo.downloaded` |
| `purchase_return_note` | কেনা মাল ফেরতের রসিদ / Purchase return note | RPT-18 | `core.purchase` | voucher `purchase_return` | A5; narrow | png, pdf | No | `core.purchase.memo.downloaded` |
| `party_statement` | হিসাবের কাগজ / Statement | RPT-05 | `core.party` | party and period | A4 portrait | pdf (and the text message) | Yes, `core.party.ledger.shared` (M10.02) | `core.party.ledger.exported` |
| `wage_slip` | মজুরির কাগজ / Wage slip | RPT-19 | `agri.labor` | worker and period | A5 portrait; narrow | png, pdf | No | `agri.labor.wage_slip.downloaded` |
| `crop_cycle_summary` | ফসলের সারাংশ / Crop summary | RPT-12 | `agri.harvest` | crop cycle | A4 or A5 portrait | png, pdf | No | `agri.harvest.cycle_summary.downloaded` |

Every audit event carries the record's ID, the template, the format and the language, and no amounts (BR-M23.06-04 rule 10).

#### 6.10.2 One memo endpoint for all voucher documents

FR-M12.04-16. `GET /businesses/{b}/vouchers/{id}/memo?format=png|pdf&lang=bn|en&layout=a5|narrow` shall serve every voucher document of §6.10.1 [PROPOSED]:

| Voucher type | Template | Module that must be on | Keys needed |
|---|---|---|---|
| `sale`, `collection`, `sale_return` | `sale_memo`, `collection_receipt`, `sale_return_receipt` | `core.sales` | The type's view key (`core.sales.sale.view` for `sale` and `sale_return`, `core.sales.collection.view` for `collection`) and `core.sales.memo.share` |
| `purchase`, `supplier_payment`, `purchase_return` | `purchase_memo`, `supplier_payment_note`, `purchase_return_note` | `core.purchase` | `core.purchase.purchase.view` (the only view key of the purchase module, Part 4a) and `core.purchase.memo.share` [PROPOSED] |
| Any other type (`expense`, `income`, `wage_bill`, `wage_payment`, `wage_advance`, `transfer`, `cash_count`, …) | — | — | `NOT_FOUND` with `core.sales.memo.no_memo` |

The server checks the module of the voucher type (`MODULE_DISABLED` when it is off), then the keys (`FORBIDDEN`), then makes the file. `layout` defaults to `a5`; `lang` defaults to the business's `document_language` (FR-M23.06-11). The limit `memo.web_rate_per_minute` (30 per user per minute, then `RATE_LIMITED`) counts all voucher documents together. A wage payment has no memo of its own: the worker gets the wage slip (§6.14). This extends FR-M12.04-01, which named only the sale types (folded into Part 4b in v0.2).

#### 6.10.3 Page frame, numbers and language

FR-M12.04-17. Every document shall use this frame [PROPOSED]:

| Element | Rule |
|---|---|
| Page | A5 portrait (148 × 210 mm) for memos, receipts, notes and the wage slip; A4 portrait for the statement (Part 1 §4.6); A4 or A5 for the crop summary (FR-M23.01-08). Margins 8 mm. Phone images at most `memo.image_max_width_px` (1080) pixels wide (FR-M12.04-09) |
| Type | One embedded open-licence Bangla font (FR-UI-16); the business name about 1.6 times the body size; amounts right-aligned in one column so the decimal points line up |
| Header (every page) | Business name; address (`businesses.address_line`, then the village and upazila of `businesses.location_id`); `memo_phone` if set, with Bangla digits on a Bangla document; the title; the number and date |
| Body | The document's own blocks (§6.11 to §6.15) |
| Footer (every page) | For sale documents `memo_footer` (default MSG-M12.04-06); for every document "হিসাবডালি দিয়ে তৈরি" (MSG-M12.04-07) in small type |
| Several pages | When the lines do not fit (more than `memo.max_lines_per_page`, 25, item lines for a voucher document), the document becomes several images or PDF pages; each repeats the header and carries "পাতা {page} / {pages}" (MSG-M12.04-13); totals and balances are on the last page only (FR-M12.04-09) |
| Reversed voucher | The stamp "বাতিল করা মেমো" (MSG-M12.04-02) across every page, for every voucher document (FR-M12.04-06) |
| Corrected voucher | "{old}-এর বদলে" (MSG-M12.04-03) under the number |
| Language | `bn`: Bangla labels and Bangla digits; `en`: English labels, ASCII digits, money as "Tk 6,000.00" (FR-M12.04-04); names of parties, items and units stay as entered (BR-M12.04-05) |
| Numbers | §6.3.3: money with ৳ and 2 decimals; quantities in the unit typed with the base quantity in brackets when the unit differs ("৫ মণ (২০০ কেজি)"); dates DD/MM/YYYY; document numbers in ASCII |
| Never printed | A party's mobile number (a statement shows the last 4 digits only); internal notes; cost of goods, margin, stock cost, store, crop cycle of a lot; selling or buying charges paid to others; flags such as `above_max_price` or `possible_duplicate` (FR-M12.04-07) |
| Made offline | Figures from the phone's data; a total-due line only under FR-M12.04-05; never a guessed balance |

FR-M12.04-18. A voucher document and the wage slip may be made in the narrow layout of §6.16 (`layout=narrow`) [PROPOSED, OI-21].

FR-M12.04-19. A rate on a document or report shall be shown with 2 decimals, or with up to 4 decimals when its third or fourth decimal is not zero, trailing zeros beyond the second removed (৳১,২০০.০০; ৳২০.৪৮৫৮; ৳১৫.২৪) [PROPOSED]. A line amount is always the stored `amount`, never re-computed from the shown rate.

FR-M12.04-20. The account-kind words of a payment line shall be [PROPOSED]:

| Payment account | Bangla (received / paid) | English (received / paid) |
|---|---|---|
| Kind `cash` (1010, 1011–1019) | নগদ পেলাম / নগদ দিলাম | Received in cash / Paid in cash |
| Kind `bank` (1021–1029) | ব্যাংকে পেলাম / ব্যাংক থেকে দিলাম | Received by bank / Paid by bank |
| 1030 বিকাশ | বিকাশে পেলাম / বিকাশে দিলাম | Received by bKash / Paid by bKash |
| 1031 নগদ (Nagad) ওয়ালেট | নগদ ওয়ালেটে পেলাম / নগদ ওয়ালেট থেকে দিলাম | Received by Nagad / Paid by Nagad |
| Other wallets (1032–1039) | মোবাইল ওয়ালেটে পেলাম ({name}) / মোবাইল ওয়ালেট থেকে দিলাম ({name}) | Received by mobile wallet ({name}) / Paid by mobile wallet ({name}) |

The bank's account number is never printed; a business that wants the buyer to pay into it writes it in `memo_footer`.

### 6.11 RPT-17 Sale memo, money receipt and return receipt

Endpoint, keys and frame: §6.10. Content: BR-M12.04-01. Screens: after "সংরক্ষণ ও মেমো" on PG-A39, PG-A40, PG-A41, or ⋮ "মেমো" on PG-A47, the preview opens on PG-A42; the web (PG-W13) downloads and prints. The phone makes the memo offline from local data (FR-M12.04-02).

#### 6.11.1 Sales memo fields

BR-M12.04-06. Sales memo fields [PROPOSED]:

| Block | Field | Source | Format and rule | Label (MSG) |
|---|---|---|---|---|
| Header | Business name | `businesses.name` | Large, centred | — |
| Header | Address | `businesses.address_line`; village and upazila of `businesses.location_id` | One line, wraps to two | — |
| Header | Phone | `settings.memo_phone` | Only when set | MSG-M12.04-14 "ফোন: {phone}" |
| Title | — | — | Centred | MSG-M12.04-09 |
| Number and date | Number | `vouchers.number` | ASCII, left | MSG-M12.04-15 "নং: {number}" |
| Number and date | Date | `vouchers.voucher_date` | DD/MM/YYYY, right | MSG-M12.04-16 "তারিখ: {date}" |
| Number and date | Correction | `vouchers.ref_voucher_id` → the old number (M13.12) | Only on a voucher made with "ঠিক করুন" | MSG-M12.04-03 |
| Buyer | Name and village | `parties.name` and the village of `parties.location_id`, or "নগদ ক্রেতা" | Name as stored (FR-M12.04-13); mobile never | MSG-M12.04-17 "ক্রেতা: {name}" |
| Lines | ক্র. / No | Print order of `voucher_lines.line_no` | 1, 2, 3 … | MSG-M12.04-18 |
| Lines | পণ্য / Item | `items.name_bn` (Bangla) or `name_en` (English), falling back to the other | Second line "লট {lot} · মেয়াদ {date}" only for items with expiry (FR-M12.04-07) | MSG-M12.04-19, MSG-M12.04-20 |
| Lines | পরিমাণ / Quantity | `qty` in `unit_id`; `qty_base` in the base unit | "৫ মণ" with "(২০০ কেজি)" under it when the units differ | MSG-M12.04-21 |
| Lines | দর / Rate | `rate` per `unit_id` | "প্রতি {unit} ৳{rate}" (FR-M12.04-19) | MSG-M12.04-22 |
| Lines | টাকা / Amount | `voucher_lines.amount` = round₂(qty × rate) | Right-aligned | MSG-M12.04-23 |
| Totals | মোট দাম / Subtotal | `subtotal` | Only when there is a discount | MSG-M12.04-24 |
| Totals | ছাড় / Discount | `discount_total` | Only when above ৳0.00 | MSG-M12.04-25 |
| Totals | মোট / Total | `total` = subtotal − discount | Always | MSG-M12.04-26 |
| Totals | Received | One line per payment line | Words of FR-M12.04-20 | — |
| Totals | দাদন থেকে কাটা / Set off from দাদন | Σ set-off lines on 2110 | Only when above ৳0.00 | MSG-M12.04-27 |
| Totals | এই মেমোতে বাকি / Due on this memo | `due_total` = total − received − set off | Always, ৳০.০০ included | MSG-M12.04-28 |
| Balance | আপনার মোট বাকি / Your total due | The party's 1100 balance after this voucher: on the phone, the synced balance plus this voucher's own effect when it is not yet synced; on the web, the server's balance | Only under FR-M12.04-05; a balance below zero reads "আপনার অগ্রিম জমা {amount}" | MSG-M12.04-04, MSG-M12.04-29 |
| Balance | দাদনের বাকি / দাদন still owed | The party's 2110 balance after this voucher | Only when the memo has a set-off line [PROPOSED] | MSG-M12.04-30 |
| Footer | `memo_footer`; "হিসাবডালি দিয়ে তৈরি" | Settings | Centred | MSG-M12.04-06, -07 |

Never on a sales memo: selling charges (the van of SL-26-K7Q2-0043), cost of goods, margin, the lot's crop cycle, notes (FR-M12.04-07).

#### 6.11.2 Sales memo of SL-26-K7Q2-0042

BR-M12.04-07. Mock-up (storyline, A5, Bangla; the content of BR-M12.04-02):

```
┌──────────────────────────────────────────────────────┐
│                         রহিম                          │
│        উত্তর পাড়া, <sample village>, <pilot upazila>        │
│                   ফোন: ০১৭১১০০০০০০                    │
│                                                      │
│                      বিক্রির মেমো                       │
│ নং: SL-26-K7Q2-0042                তারিখ: ০৯/১২/২০২৬ │
│ ক্রেতা: করিম মিয়া, {গ্রাম}                               │
│ ──────────────────────────────────────────────────── │
│ ক্র.  পণ্য           পরিমাণ        দর                টাকা │
│ ১   ব্রি ধান ৪৯     ৫ মণ        প্রতি মণ        ৳৬,০০০.০০ │
│                  (২০০ কেজি)   ৳১,২০০.০০                │
│ ──────────────────────────────────────────────────── │
│                                মোট       ৳৬,০০০.০০ │
│                           নগদ পেলাম       ৳৪,০০০.০০ │
│                      এই মেমোতে বাকি       ৳২,০০০.০০ │
│ ──────────────────────────────────────────────────── │
│                      আপনার মোট বাকি       ৳২,০০০.০০ │
│                                                      │
│                   কেনার জন্য ধন্যবাদ                    │
│                    হিসাবডালি দিয়ে তৈরি                     │
└──────────────────────────────────────────────────────┘
```

Arithmetic: 5 মণ × ৳1,200.00 = ৳6,000.00 (200 kg at 40 kg per মণ); no discount, so "মোট দাম" and "ছাড়" are not printed; due 6,000.00 − 4,000.00 − 0.00 = ৳2,000.00; করিম মিয়া owed ৳0.00 before, so his total due is 0.00 + 2,000.00 = ৳2,000.00. The cost of ৳3,048.00 and the lot's cycle CC-26-K7Q2-0003 are not printed.

#### 6.11.3 Discount and দাদন set-off

BR-M12.04-08. Two more storyline memos:

SL-26-K7Q2-0043 (12/12/2026, মতিন, discount, cash in full):

```
                         রহিম
        উত্তর পাড়া, <sample village>, <pilot upazila>
                   ফোন: ০১৭১১০০০০০০
                      বিক্রির মেমো
 নং: SL-26-K7Q2-0043                তারিখ: ১২/১২/২০২৬
 ক্রেতা: মতিন, {গ্রাম}
 ────────────────────────────────────────────────────
 ক্র.  পণ্য      পরিমাণ        দর                  টাকা
 ১   খড়        ৫০০ কেজি     প্রতি কেজি ৳৪.০০     ৳২,০০০.০০
 ────────────────────────────────────────────────────
                            মোট দাম       ৳২,০০০.০০
                                ছাড়         ৳১০০.০০
                                মোট       ৳১,৯০০.০০
                           নগদ পেলাম       ৳১,৯০০.০০
                      এই মেমোতে বাকি           ৳০.০০
 ────────────────────────────────────────────────────
                      আপনার মোট বাকি         ৳৫০০.০০
                   কেনার জন্য ধন্যবাদ
                    হিসাবডালি দিয়ে তৈরি
```

Arithmetic: 500 × ৳4.00 = ৳2,000.00; 2,000.00 − 100.00 = ৳1,900.00; due 1,900.00 − 1,900.00 = ৳0.00. মতিন's 1100 balance after the memo is the ৳500.00 still open from IN-26-K7Q2-0001 of 05/12/2026 (BR-M13.04-05), so "আপনার মোট বাকি ৳৫০০.০০". The van charge of ৳150.00 is a selling cost of the farm and is not printed. The quantity is in kg, the base unit, so no bracket line.

SL-26-K7Q2-0044 (16/12/2026, বশির, set off against his দাদন):

```
                      বিক্রির মেমো
 নং: SL-26-K7Q2-0044                তারিখ: ১৬/১২/২০২৬
 ক্রেতা: বশির, {গ্রাম}
 ────────────────────────────────────────────────────
 ১   ব্রি ধান ৪৯   ১০ মণ        প্রতি মণ        ৳১০,০০০.০০
                (৪০০ কেজি)   ৳১,০০০.০০
 ────────────────────────────────────────────────────
                                মোট      ৳১০,০০০.০০
                      দাদন থেকে কাটা      ৳১০,০০০.০০
                      এই মেমোতে বাকি           ৳০.০০
 ────────────────────────────────────────────────────
                      আপনার মোট বাকি           ৳০.০০
                         দাদনের বাকি           ৳০.০০
```

(Header and footer as above.) Arithmetic: 10 মণ × ৳1,000.00 = ৳10,000.00; due 10,000.00 − 0.00 − 10,000.00 = ৳0.00; বশির's দাদন (2110) was ৳10,000.00 before and is ৳0.00 after (settled 16/12, Part 4a); his 1100 balance is ৳0.00.

#### 6.11.4 Money receipt of CL-26-K7Q2-0015

BR-M12.04-09. Collection receipt fields: the header, title MSG-M12.04-10, number and date of §6.11.1; "যাঁর কাছ থেকে পেলাম: {name}, {village}" (MSG-M12.04-31); one line per payment line with the words of FR-M12.04-20; "আগের বাকি" = the total due after the receipt + the amount received [PROPOSED] (MSG-M12.04-32) and "আপনার মোট বাকি" (MSG-M12.04-04), both only under FR-M12.04-05; the footer. Mock-up (storyline, BR-M12.04-03):

```
                         রহিম
        উত্তর পাড়া, <sample village>, <pilot upazila>
                   ফোন: ০১৭১১০০০০০০
                    টাকা পাওয়ার রসিদ
 নং: CL-26-K7Q2-0015                তারিখ: ১৪/১২/২০২৬
 যাঁর কাছ থেকে পেলাম: করিম মিয়া, {গ্রাম}
 ────────────────────────────────────────────────────
                           আগের বাকি       ৳২,০০০.০০
                         বিকাশে পেলাম       ৳১,৫০০.০০
 ────────────────────────────────────────────────────
                      আপনার মোট বাকি         ৳৫০০.০০
                   কেনার জন্য ধন্যবাদ
                    হিসাবডালি দিয়ে তৈরি
```

Arithmetic: 2,000.00 − 1,500.00 = ৳500.00. If the phone held another unsent entry of করিম মিয়া, both balance lines would be left out and the preview would show MSG-M12.04-05 (BR-M12.04-04).

#### 6.11.5 Return receipt

BR-M12.04-10. Return receipt fields: the header and title MSG-M12.04-11; number and date; "বিক্রি {number}-এর ফেরত" (MSG-M12.04-33) with the original sale's number; the buyer; lines: item, quantity returned (unit typed and base), amount (the return line's `amount`, round₂(original line net × returned ÷ sold), BR-M12.03-02); totals: "মোট ফেরত" (`total`, MSG-M12.04-34), the refund lines with the words "টাকা ফেরত দিলাম" (MSG-M12.04-35) and the payment account, "বাকি থেকে কাটা" (`credited`, MSG-M12.04-36); "আপনার মোট বাকি" under FR-M12.04-05. Mock-up (what-if SR-26-K7Q2-0001 of M12.03, not part of the storyline balances):

```
                         রহিম
        উত্তর পাড়া, <sample village>, <pilot upazila>
                       ফেরতের রসিদ
 নং: SR-26-K7Q2-0001                তারিখ: ১১/১২/২০২৬
 বিক্রি SL-26-K7Q2-0042-এর ফেরত
 ক্রেতা: করিম মিয়া, {গ্রাম}
 ────────────────────────────────────────────────────
 ক্র.  পণ্য            ফেরত                         টাকা
 ১   ব্রি ধান ৪৯      ১ মণ (৪০ কেজি)             ৳১,২০০.০০
 ────────────────────────────────────────────────────
                            মোট ফেরত       ৳১,২০০.০০
                        বাকি থেকে কাটা       ৳১,২০০.০০
 ────────────────────────────────────────────────────
                      আপনার মোট বাকি         ৳৮০০.০০
                    হিসাবডালি দিয়ে তৈরি
```

Arithmetic: round₂(6,000.00 × 40 ÷ 200) = ৳1,200.00; refunded ৳0.00, so no refund line; 2,000.00 − 1,200.00 = ৳800.00 (AC-M12.03-01). The goods' cost of ৳609.60 is not printed.

#### 6.11.6 English memo, reversed memo, several pages

BR-M12.04-11. Variants [PROPOSED]:

English (`document_language` = `en`), SL-26-K7Q2-0042 (BR-M12.04-05):

```
                         রহিম
        উত্তর পাড়া, <sample village>, <pilot upazila>
                   Phone: 01711000000
                       Sales memo
 No SL-26-K7Q2-0042                      Date 09/12/2026
 Buyer: করিম মিয়া, {village}
 ────────────────────────────────────────────────────
 No  Item           Quantity     Rate               Amount
 1   ব্রি ধান ৪৯      5 মণ        per মণ          Tk 6,000.00
                  (200 kg)     Tk 1,200.00
 ────────────────────────────────────────────────────
                               Total         Tk 6,000.00
                    Received in cash         Tk 4,000.00
                    Due on this memo         Tk 2,000.00
                      Your total due         Tk 2,000.00
                        {memo_footer}
                      Made with HisabDali
```

Names of the business, buyer, item and unit stay as entered; the footer prints `memo_footer` as stored.

Reversed (what-if: SL-26-K7Q2-0043 reversed): the same memo with "বাতিল করা মেমো" in large grey letters across the body of every page; the figures are those of the original voucher; the total-due line follows FR-M12.04-05 and shows the balance after the reversal.

Several pages (what-if, a sale of 30 item lines): page 1 holds lines 1–25 with the header and "পাতা ১ / ২"; page 2 holds the header again, lines 26–30, the totals, the balance lines, the footer and "পাতা ২ / ২".

#### 6.11.7 Labels and messages added for voucher documents

| ID | Key | Bangla | English |
|---|---|---|---|
| MSG-M12.04-14 | `core.sales.memo.label.phone` | ফোন: {phone} | Phone: {phone} |
| MSG-M12.04-15 | `core.sales.memo.label.number` | নং: {number} | No {number} |
| MSG-M12.04-16 | `core.sales.memo.label.date` | তারিখ: {date} | Date {date} |
| MSG-M12.04-17 | `core.sales.memo.label.buyer` | ক্রেতা: {name} | Buyer: {name} |
| MSG-M12.04-18 | `core.sales.memo.col.no` | ক্র. | No |
| MSG-M12.04-19 | `core.sales.memo.col.item` | পণ্য | Item |
| MSG-M12.04-20 | `core.sales.memo.lot_expiry` | লট {lot} · মেয়াদ {date} | Lot {lot} · Expiry {date} |
| MSG-M12.04-21 | `core.sales.memo.col.qty` | পরিমাণ | Quantity |
| MSG-M12.04-22 | `core.sales.memo.col.rate` | দর | Rate |
| MSG-M12.04-23 | `core.sales.memo.col.amount` | টাকা | Amount |
| MSG-M12.04-24 | `core.sales.memo.subtotal` | মোট দাম | Subtotal |
| MSG-M12.04-25 | `core.sales.memo.discount` | ছাড় | Discount |
| MSG-M12.04-26 | `core.sales.memo.total` | মোট | Total |
| MSG-M12.04-27 | `core.sales.memo.set_off` | দাদন থেকে কাটা | Set off against দাদন |
| MSG-M12.04-28 | `core.sales.memo.due_this` | এই মেমোতে বাকি | Due on this memo |
| MSG-M12.04-29 | `core.sales.memo.advance_line` | আপনার অগ্রিম জমা: {amount} | Your advance with us: {amount} |
| MSG-M12.04-30 | `core.sales.memo.dadon_left` | দাদনের বাকি: {amount} | দাদন still owed: {amount} |
| MSG-M12.04-31 | `core.sales.memo.label.received_from` | যাঁর কাছ থেকে পেলাম: {name} | Received from: {name} |
| MSG-M12.04-32 | `core.sales.memo.due_before` | আগের বাকি | Due before |
| MSG-M12.04-33 | `core.sales.memo.return_of` | বিক্রি {number}-এর ফেরত | Return of sale {number} |
| MSG-M12.04-34 | `core.sales.memo.return_total` | মোট ফেরত | Total returned |
| MSG-M12.04-35 | `core.sales.memo.refund` | টাকা ফেরত দিলাম ({account}) | Money refunded ({account}) |
| MSG-M12.04-36 | `core.sales.memo.credited` | বাকি থেকে কাটা | Taken off the due |
| MSG-M12.04-37 | `core.sales.memo.no_memo` | এই লেনদেনের কোনো মেমো হয় না | This entry has no memo |
| MSG-M12.04-38 | `core.sales.memo.page_narrow_hint` | সরু কাগজের প্রিন্টারের জন্য | For narrow receipt printers |

The words of FR-M12.04-20 are keys `core.sales.memo.paid_by.{kind}` and `core.sales.memo.received_by.{kind}` with the Bangla and English of that table.

#### 6.11.8 Acceptance criteria

AC-M12.04-06. Given SL-26-K7Q2-0042 posted and synced and করিম মিয়া with no other entry, when রহিম opens its memo in Bangla on PG-A42, then the memo shows "নং: SL-26-K7Q2-0042", "তারিখ: ০৯/১২/২০২৬", the line "ব্রি ধান ৪৯ · ৫ মণ (২০০ কেজি) · প্রতি মণ ৳১,২০০.০০ · ৳৬,০০০.০০", "মোট ৳৬,০০০.০০", "নগদ পেলাম ৳৪,০০০.০০", "এই মেমোতে বাকি ৳২,০০০.০০" and "আপনার মোট বাকি ৳২,০০০.০০", and neither "মোট দাম", "ছাড়", ৳৩,০৪৮.০০ nor CC-26-K7Q2-0003 appears.

AC-M12.04-07. Given SL-26-K7Q2-0043, when its memo is made, then it shows "মোট দাম ৳২,০০০.০০", "ছাড় ৳১০০.০০", "মোট ৳১,৯০০.০০", "এই মেমোতে বাকি ৳০.০০" and "আপনার মোট বাকি ৳৫০০.০০", and the van charge of ৳150.00 is not printed.

AC-M12.04-08 (negative). Given the expense EX-26-K7Q2-0004, when `GET /businesses/{b}/vouchers/{id}/memo` is called for it, then `NOT_FOUND` is returned with `core.sales.memo.no_memo` and no file is made.

AC-M12.04-09. Given PU-26-K7Q2-0001 and a Data entry member who holds `core.purchase.purchase.view` and `core.purchase.memo.share`, when the member calls the memo endpoint for it with `format=pdf`, then the purchase memo of §6.12 is returned; when `core.purchase` is switched off, the same call returns `MODULE_DISABLED`.

AC-M12.04-10 (offline). Given রহিম's phone offline with CL-26-K7Q2-0015 unsent and no other unsent entry of করিম মিয়া, when he makes the receipt, then it shows "আগের বাকি ৳২,০০০.০০", "বিকাশে পেলাম ৳১,৫০০.০০" and "আপনার মোট বাকি ৳৫০০.০০" from the synced balance ৳2,000.00 plus the receipt's own effect.

### 6.12 RPT-18 Purchase memo, payment note and purchase-return note

#### 6.12.1 Purpose, endpoint and permissions

A shop gives the farmer its own paper memo (stored as `supplier_memo_no`, M11.01). RPT-18 is the farmer's own record of the same purchase, made from his voucher, so that he can send it to the shop to agree what is owed, keep it with the goods, or show a family member what was bought. It is addressed to the supplier: "আপনার মোট পাওনা" is what the farm owes the supplier after the document.

FR-M11.01-19. The system shall make, with the M12.04 renderer and the frame of FR-M12.04-17, a document for each posted or reversed voucher of type `purchase` ("কেনার মেমো"), `supplier_payment` ("টাকা দেওয়ার রসিদ") and `purchase_return` ("কেনা মাল ফেরতের রসিদ"), from the saved voucher, its lines and the business profile, through `GET /businesses/{b}/vouchers/{id}/memo` (FR-M12.04-16), on the phone offline and on the web [PROPOSED].

FR-M11.01-20. Making, sharing, downloading or printing these documents shall need `core.purchase.purchase.view` and `core.purchase.memo.share` (Owner, Manager, Data entry; not Viewer) [PROPOSED]. A web download or print is audited as `core.purchase.memo.downloaded` (record ID, template, format, language; no amounts); a share from the phone is not audited, as FR-M12.04-11.

FR-M11.01-21. The document shall show the supplier's total payable after the voucher ("আপনার মোট পাওনা") only when the voucher has a supplier and the phone holds no unsent entry of that supplier other than this voucher; otherwise the line is left out and the preview shows MSG-M11.01-21 [PROPOSED]. The figure is the supplier's 2010 balance after the voucher, read as credit − debit; a debit balance (the farm paid in advance) reads "আপনাকে অগ্রিম দেওয়া আছে {amount}" (MSG-M11.01-20). It never includes দাদন, loans or wages.

FR-M11.01-22. A purchase document shall never show: charges paid to others and added to cost (a van fare), stock cost or cost per unit, the store, the `above_max_price` flag, voucher notes, or a fixed-asset line's asset account; it shows the lot and expiry of lot-tracked items (FR-M12.04-07). A purchase without a supplier prints "বিক্রেতা: নাম দেওয়া নেই" (MSG-M11.01-22) and no balance line [PROPOSED].

Screens: after "সংরক্ষণ ও মেমো" on PG-A43 (purchase), PG-A44 (supplier payment) and PG-A45 (purchase return), or ⋮ "মেমো" on PG-A47; preview and share on PG-A42; web PG-W14 "ডাউনলোড" and "প্রিন্ট".

#### 6.12.2 Fields

BR-M11.01-10. Purchase memo fields [PROPOSED]:

| Block | Field | Source | Format and rule | Label (MSG) |
|---|---|---|---|---|
| Header | Business name, address, phone | As FR-M12.04-17 | The business is the buyer here | — |
| Title | কেনার মেমো | — | Centred | MSG-M11.01-16 |
| Number and date | Number; date | `vouchers.number`; `voucher_date` | As the sales memo | MSG-M12.04-15, -16 |
| Number and date | দোকানের মেমো নং / Supplier memo no. | `vouchers.meta.supplier_memo_no` | Only when given; digits as typed, shown in the document language | MSG-M11.01-17 |
| Supplier | বিক্রেতা / Supplier | `parties.name` and village; mobile never | MSG-M11.01-22 when there is no supplier | MSG-M11.01-18 |
| Lines | ক্র., পণ্য, পরিমাণ, দর, টাকা | `voucher_lines`: item, `qty` in `unit_id` with `qty_base`, `rate`, `amount` | As BR-M12.04-06; lot and expiry under the item for lot-tracked items | MSG-M12.04-18 to -23 |
| Totals | মোট দাম, ছাড়, মোট | `subtotal`, `discount_total`, `total` | "মোট দাম" and "ছাড়" only when there is a discount | MSG-M12.04-24 to -26 |
| Totals | Paid now | One line per payment line | Words of FR-M12.04-20 ("নগদ দিলাম", "বিকাশে দিলাম" …) | — |
| Totals | পাওনা থেকে কাটা / Set off against what you owe us | Set-off lines on 1100 (a supplier payment, M11.02) | Only when above ৳0.00 | MSG-M11.01-19 |
| Totals | এই মেমোতে বাকি / Due on this memo | `due_total` | Always | MSG-M12.04-28 |
| Balance | আপনার মোট পাওনা / Your total payable | FR-M11.01-21 | Conditional | MSG-M11.01-23 |
| Footer | "হিসাবডালি দিয়ে তৈরি" | — | `memo_footer` is not printed, because its default thanks a buyer | MSG-M12.04-07 |

The payment note has the header, title MSG-M11.01-24, number and date, "যাঁকে দিলাম: {name}" (MSG-M11.01-25), the payment lines and set-off line, "আগের পাওনা" (MSG-M11.01-26) and "আপনার মোট পাওনা". The purchase-return note has title MSG-M11.01-27, "কেনা {number}-এর ফেরত" (MSG-M11.01-28), the supplier, lines (item, quantity returned with lot, amount = the return line's `amount`, BR-M11.03-02), "মোট ফেরত" (MSG-M12.04-34), "টাকা ফেরত পেলাম" with the account (MSG-M11.01-29), "বাকি থেকে কাটা" (MSG-M12.04-36) and "আপনার মোট পাওনা".

#### 6.12.3 Purchase memo of PU-26-K7Q2-0001

BR-M11.01-11. Mock-up (storyline, BR-M11.01-02, A5, Bangla):

```
┌──────────────────────────────────────────────────────┐
│                         রহিম                          │
│        উত্তর পাড়া, <sample village>, <pilot upazila>        │
│                   ফোন: ০১৭১১০০০০০০                    │
│                       কেনার মেমো                        │
│ নং: PU-26-K7Q2-0001                তারিখ: ১০/১২/২০২৬ │
│ দোকানের মেমো নং: ৪৭১                                    │
│ বিক্রেতা: জামাল, {গ্রাম}                                  │
│ ──────────────────────────────────────────────────── │
│ ক্র.  পণ্য          পরিমাণ        দর                 টাকা │
│ ১   ইউরিয়া        ২ বস্তা       প্রতি বস্তা      ৳২,৮০০.০০ │
│                  (১০০ কেজি)   ৳১,৪০০.০০                 │
│ ২   ম্যালাথিয়ন     ২ লিটার      প্রতি লিটার      ৳১,০০০.০০ │
│     লট MX-2611 · মেয়াদ ৩০/১১/২০২৭  ৳৫০০.০০              │
│ ──────────────────────────────────────────────────── │
│                                মোট       ৳৩,৮০০.০০ │
│                           নগদ দিলাম       ৳২,০০০.০০ │
│                      এই মেমোতে বাকি       ৳১,৮০০.০০ │
│ ──────────────────────────────────────────────────── │
│                    আপনার মোট পাওনা       ৳১,৮০০.০০ │
│                    হিসাবডালি দিয়ে তৈরি                     │
└──────────────────────────────────────────────────────┘
```

Arithmetic: 2 বস্তা × ৳1,400.00 = ৳2,800.00 (100 kg at 50 kg per বস্তা); 2 লিটার × ৳500.00 = ৳1,000.00; total 2,800.00 + 1,000.00 = ৳3,800.00; due 3,800.00 − 2,000.00 = ৳1,800.00; জামাল was owed ৳0.00 before, so 0.00 + 1,800.00 = ৳1,800.00 (BR-M11.01-02). ম্যালাথিয়ন's base unit is the litre, so no bracket line. Not printed: the store "বাড়ি", the stock value and the new average of ইউরিয়া (27.5000).

#### 6.12.4 Discount and a charge added to cost: PU-26-K7Q2-0002

BR-M11.01-12. Mock-up body (storyline, BR-M11.01-04; header and footer as above):

```
                       কেনার মেমো
 নং: PU-26-K7Q2-0002                তারিখ: ১৪/১২/২০২৬
 বিক্রেতা: জামাল, {গ্রাম}
 ────────────────────────────────────────────────────
 ১   এমওপি       ১ বস্তা        প্রতি বস্তা       ৳১,০০০.০০
                (৫০ কেজি)     ৳১,০০০.০০
 ২   জিপসাম      ২০ কেজি       প্রতি কেজি ৳২০.০০    ৳৪০০.০০
 ────────────────────────────────────────────────────
                            মোট দাম       ৳১,৪০০.০০
                                ছাড়          ৳৫০.০০
                                মোট       ৳১,৩৫০.০০
                           নগদ দিলাম       ৳১,৩৫০.০০
                      এই মেমোতে বাকি           ৳০.০০
 ────────────────────────────────────────────────────
                    আপনার মোট পাওনা       ৳১,৫৫০.০০
```

Arithmetic: 1,000.00 + 400.00 = ৳1,400.00; 1,400.00 − 50.00 = ৳1,350.00; due ৳0.00. জামাল's balance before was 1,800.00 − 250.00 (PR-26-K7Q2-0001 of 12/12) = ৳1,550.00, unchanged by a purchase paid in full. Not printed: the van fare ৳84.00 paid to the van driver, the discount shares (৳35.71, ৳14.29) and the stock costs ৳1,024.29 and ৳409.71. The supplier memo number was not given for this purchase, so its line is left out.

#### 6.12.5 Purchase-return note PR-26-K7Q2-0001 and payment note SP-26-K7Q2-0001

BR-M11.01-13. Mock-up bodies (storyline, BR-M11.03-02 and BR-M11.02-02):

```
                  কেনা মাল ফেরতের রসিদ
 নং: PR-26-K7Q2-0001                তারিখ: ১২/১২/২০২৬
 কেনা PU-26-K7Q2-0001-এর ফেরত
 বিক্রেতা: জামাল, {গ্রাম}
 ────────────────────────────────────────────────────
 ক্র.  পণ্য             ফেরত                        টাকা
 ১   ম্যালাথিয়ন        ০.৫ লিটার                    ৳২৫০.০০
     লট MX-2611 · মেয়াদ ৩০/১১/২০২৭
 ────────────────────────────────────────────────────
                            মোট ফেরত         ৳২৫০.০০
                        বাকি থেকে কাটা         ৳২৫০.০০
 ────────────────────────────────────────────────────
                    আপনার মোট পাওনা       ৳১,৫৫০.০০
```

Arithmetic: round₂(1,000.00 × 0.500 ÷ 2.000) = ৳250.00; no money back, so no refund line; 1,800.00 − 250.00 = ৳1,550.00.

```
                    টাকা দেওয়ার রসিদ
 নং: SP-26-K7Q2-0001                তারিখ: ২০/১২/২০২৬
 যাঁকে দিলাম: জামাল, {গ্রাম}
 ────────────────────────────────────────────────────
                           আগের পাওনা       ৳১,৫৫০.০০
                         বিকাশে দিলাম       ৳১,৫৫০.০০
 ────────────────────────────────────────────────────
                    আপনার মোট পাওনা           ৳০.০০
```

Arithmetic: 1,550.00 − 1,550.00 = ৳0.00 ("এখন বাকি নেই", MSG-M11.02-01 on the form). In the what-if set-off of BR-M11.02-04 the note would show "পাওনা থেকে কাটা ৳১,২০০.০০" and "বিকাশে দিলাম ৳৩৫০.০০".

#### 6.12.6 Messages

| ID | Key | Bangla | English |
|---|---|---|---|
| MSG-M11.01-16 | `core.purchase.memo.title_purchase` | কেনার মেমো | Purchase memo |
| MSG-M11.01-17 | `core.purchase.memo.supplier_memo_no` | দোকানের মেমো নং: {memo_no} | Supplier memo no: {memo_no} |
| MSG-M11.01-18 | `core.purchase.memo.label.supplier` | বিক্রেতা: {name} | Supplier: {name} |
| MSG-M11.01-19 | `core.purchase.memo.set_off` | পাওনা থেকে কাটা | Set off against what you owe us |
| MSG-M11.01-20 | `core.purchase.memo.advance_line` | আপনাকে অগ্রিম দেওয়া আছে: {amount} | Advance paid to you: {amount} |
| MSG-M11.01-21 | `core.purchase.memo.due_left_out` | এই বিক্রেতার কিছু এন্ট্রি এখনো পাঠানো হয়নি, তাই মোট পাওনা দেখানো হলো না | Some entries for this supplier are not sent yet, so the total payable is not shown |
| MSG-M11.01-22 | `core.purchase.memo.no_supplier` | বিক্রেতা: নাম দেওয়া নেই | Supplier: not given |
| MSG-M11.01-23 | `core.purchase.memo.total_payable` | আপনার মোট পাওনা: {amount} | Your total payable: {amount} |
| MSG-M11.01-24 | `core.purchase.memo.title_payment` | টাকা দেওয়ার রসিদ | Payment note |
| MSG-M11.01-25 | `core.purchase.memo.label.paid_to` | যাঁকে দিলাম: {name} | Paid to: {name} |
| MSG-M11.01-26 | `core.purchase.memo.payable_before` | আগের পাওনা | Payable before |
| MSG-M11.01-27 | `core.purchase.memo.title_return` | কেনা মাল ফেরতের রসিদ | Purchase return note |
| MSG-M11.01-28 | `core.purchase.memo.return_of` | কেনা {number}-এর ফেরত | Return of purchase {number} |
| MSG-M11.01-29 | `core.purchase.memo.refund_received` | টাকা ফেরত পেলাম ({account}) | Money received back ({account}) |

#### 6.12.7 Acceptance criteria

AC-M11.01-10. Given PU-26-K7Q2-0001 posted and synced, when রহিম makes its purchase memo in Bangla, then it shows "দোকানের মেমো নং: ৪৭১", "বিক্রেতা: জামাল", ইউরিয়া "২ বস্তা (১০০ কেজি) · প্রতি বস্তা ৳১,৪০০.০০ · ৳২,৮০০.০০", ম্যালাথিয়ন "২ লিটার · লট MX-2611 · মেয়াদ ৩০/১১/২০২৭ · ৳১,০০০.০০", "মোট ৳৩,৮০০.০০", "নগদ দিলাম ৳২,০০০.০০", "এই মেমোতে বাকি ৳১,৮০০.০০" and "আপনার মোট পাওনা ৳১,৮০০.০০", and neither the store nor an average cost.

AC-M11.01-11. Given PU-26-K7Q2-0002, when its memo is made, then it shows "মোট দাম ৳১,৪০০.০০", "ছাড় ৳৫০.০০", "মোট ৳১,৩৫০.০০" and "আপনার মোট পাওনা ৳১,৫৫০.০০", and ৳৮৪.০০ appears nowhere.

AC-M11.01-12 (negative). Given a Viewer who holds `core.purchase.purchase.view` but not `core.purchase.memo.share`, when the Viewer calls the memo endpoint for SP-26-K7Q2-0001, then `FORBIDDEN` is returned and PG-A47 shows no "মেমো" item for the Viewer.

AC-M11.01-13 (offline). Given the phone offline holding PR-26-K7Q2-0001 unsent and another unsent purchase from জামাল, when রহিম makes the return note, then the note leaves out "আপনার মোট পাওনা" and the preview shows MSG-M11.01-21.

### 6.13 Party statement (part of RPT-05)

#### 6.13.1 What it is

The statement is the PDF that M10.02 shares from PG-A38 ("স্টেটমেন্ট শেয়ার") and prints from PG-W12, drawn by the renderer of M12.04 with the template `party_statement` (FR-M12.04-14). Its content is FR-M10.02-11; its figures are the party ledger of §6.6.2. The short text message is the alternative (`share_format` = `text`).

| Item | Value |
|---|---|
| Phone | Made offline from the synced ledger (FR-M10.02-06); shared through the Android share sheet; audit `core.party.ledger.shared` |
| Web | `POST /businesses/{b}/parties/{id}/statements` `{ from, to, account_code, language }` → `{ url, expires_at }`; A4 print and Excel on PG-W12; audit `core.party.ledger.exported` |
| Keys | `core.party.ledger.export` (O M V), plus the account rules of FR-M10.02-05; accounts the user may not see are left out of the PDF and the text |
| Size | At most `party.statement_pdf_max_lines` (2,000) lines; a longer period is refused with a request to shorten it |
| Pages | A4 portrait; the header repeats on each page with "পাতা {page} / {pages}"; the closing block on the last page |

#### 6.13.2 Fields

BR-M10.02-07. Statement fields [PROPOSED; content FR-M10.02-11]:

| Block | Field | Source | Rule | Label (MSG) |
|---|---|---|---|---|
| Header | Business name and location | `businesses.name`, `address_line`, village and upazila | — | — |
| Header | Title | — | — | MSG-M10.02-12 "হিসাবের কাগজ" |
| Header | Party | `parties.name`; mobile last 4 digits | "করিম মিয়া · মোবাইল ••••{শেষ ৪ অঙ্ক}"; no number when none | MSG-M10.02-13 |
| Header | Period | `from`, `to` | "সময়: {from} থেকে {to}" | MSG-M23.06-15 |
| Header | Accounts | The party's accounts in the statement | One label per account ("বিক্রির বাকি", "মজুরি", "কেনার বাকি") when more than one; MSG-M10.02-10 when loan lines are hidden | MSG-M10.02-14 |
| Header | Key to the columns | — | One small line | MSG-M10.02-15 |
| Lines | তারিখ, কী হলো, দিলাম, পেলাম, বাকি | §6.6.2 columns | Notes never shown (FR-M10.02-04); reversals as "বাতিল: {number}"; late lines with MSG-M10.02-06 | — |
| Opening | শুরুর বাকি | `opening` | Words of BR-M10.02-01 | MSG-M10.02-16 |
| Closing | শেষের বাকি | `closing` | Words of BR-M10.02-01, followed by the meaning for the reader: "(আপনার কাছে পাওনা)" for পাবো, "(আপনাকে দেওয়া বাকি)" for দেবো | MSG-M10.02-17, -18, -19 |
| Footer | Time made; "হিসাবডালি দিয়ে তৈরি" | — | — | MSG-M23.06-17, MSG-M12.04-07 |

#### 6.13.3 Statement of করিম মিয়া

BR-M10.02-08. Mock-up (storyline, 01/12–21/12/2026, A4, Bangla, made by রহিম on 21/12/2026 at 08:10, a sample time):

```
┌────────────────────────────────────────────────────────────────────────┐
│ রহিম                                                         পাতা ১ / ১ │
│ উত্তর পাড়া, <sample village>, <pilot upazila>                                │
│                              হিসাবের কাগজ                               │
│ করিম মিয়া · মোবাইল ••••{শেষ ৪ অঙ্ক}                                          │
│ সময়: ০১/১২/২০২৬ থেকে ২১/১২/২০২৬                                         │
│ দিলাম = আমরা আপনাকে মাল, কাজ বা টাকা দিয়েছি · পেলাম = আমরা আপনার কাছ থেকে টাকা, মাল বা কাজ পেয়েছি │
├────────────┬──────────────────────────────────┬──────────┬──────────┬──────────────┤
│ তারিখ       │ কী হলো                           │ দিলাম     │ পেলাম     │ বাকি          │
├────────────┼──────────────────────────────────┼──────────┼──────────┼──────────────┤
│            │ শুরুর বাকি                         │          │          │ হিসাব শূন্য     │
│ ০৯/১২/২০২৬ │ বিক্রি SL-26-K7Q2-0042            │ ৳২,০০০.০০ │          │ পাবো ৳২,০০০.০০ │
│            │ ব্রি ধান ৪৯ ৫ মণ · দাম ৳৬,০০০.০০,   │          │          │              │
│            │ নগদ পেলাম ৳৪,০০০.০০                 │          │          │              │
│ ১৪/১২/২০২৬ │ টাকা পেলাম CL-26-K7Q2-0015 · বিকাশে │          │ ৳১,৫০০.০০ │ পাবো ৳৫০০.০০  │
├────────────┼──────────────────────────────────┼──────────┼──────────┼──────────────┤
│            │ মোট                               │ ৳২,০০০.০০ │ ৳১,৫০০.০০ │              │
└────────────┴──────────────────────────────────┴──────────┴──────────┴──────────────┘
  শেষের বাকি: পাবো ৳৫০০.০০ (আপনার কাছে পাওনা)
  তৈরি করেছেন রহিম, ২১/১২/২০২৬ সকাল ৮:১০ · হিসাবডালি দিয়ে তৈরি
```

Arithmetic: opening ৳0.00; 0.00 + 2,000.00 = ৳2,000.00; 2,000.00 − 1,500.00 = ৳500.00; closing ৳500.00 = করিম মিয়া's 1100 balance (FR-M10.02-02). The cash ৳4,000.00 is in the description only. The statement does not include his lease of PL-002, because the rent was paid before the business used HisabDali and no line carries his party on 2010 (BR-M33.02-03).

The text message for the same statement (MSG-M10.02-08): "রহিম: ২১/১২/২০২৬ পর্যন্ত আপনার কাছে পাওনা ৳৫০০.০০। হিসাব সাথে দেওয়া হলো।"

A worker's statement (BR-M10.02-04, জলিল, 15/12–18/12/2026): the wage bills are under "পেলাম" (the farm received work: ৳১,২০০.০০, ৳৬০০.০০, ৳৩০০.০০) and the payment under "দিলাম" (৳১,৫০০.০০); the closing reads "শেষের বাকি: দেবো ৳৬০০.০০ (আপনাকে দেওয়া বাকি)". For a worker the wage slip (§6.14) is usually the better paper, because it shows days and rates.

#### 6.13.4 Messages

| ID | Key | Bangla | English |
|---|---|---|---|
| MSG-M10.02-12 | `core.party.statement.title` | হিসাবের কাগজ | Statement of account |
| MSG-M10.02-13 | `core.party.statement.party_line` | {name} · মোবাইল ••••{last4} | {name} · Mobile ••••{last4} |
| MSG-M10.02-14 | `core.party.statement.accounts_line` | হিসাব: {accounts} | Accounts: {accounts} |
| MSG-M10.02-15 | `core.party.statement.key` | দিলাম = আমরা আপনাকে মাল, কাজ বা টাকা দিয়েছি · পেলাম = আমরা আপনার কাছ থেকে টাকা, মাল বা কাজ পেয়েছি | Gave = we gave you goods, work or money · Received = we received money, goods or work from you |
| MSG-M10.02-16 | `core.party.statement.opening` | শুরুর বাকি | Opening balance |
| MSG-M10.02-17 | `core.party.statement.closing` | শেষের বাকি: {balance} | Closing balance: {balance} |
| MSG-M10.02-18 | `core.party.statement.owed_by_reader` | (আপনার কাছে পাওনা) | (you owe us) |
| MSG-M10.02-19 | `core.party.statement.owed_to_reader` | (আপনাকে দেওয়া বাকি) | (we owe you) |

#### 6.13.5 Acceptance criteria

AC-M10.02-07. Given the storyline up to 21/12/2026, when রহিম shares the PDF statement of করিম মিয়া for 01/12–21/12/2026 in Bangla, then the PDF shows "হিসাবের কাগজ", the party line with only the last 4 digits of the number, two lines (দিলাম ৳২,০০০.০০ on ০৯/১২/২০২৬, পেলাম ৳১,৫০০.০০ on ১৪/১২/২০২৬), totals ৳২,০০০.০০ and ৳১,৫০০.০০ and "শেষের বাকি: পাবো ৳৫০০.০০ (আপনার কাছে পাওনা)", and no voucher note.

AC-M10.02-08 (negative). Given a member of a custom role that holds `core.party.ledger.export` but not `core.ledger.loan.view`, and মতিন with lines on 1100 and 1120, when the member makes মতিন's statement for 01/12–21/12/2026, then the PDF holds only the 1100 lines, shows MSG-M10.02-10, and its closing equals মতিন's 1100 balance (৳৪০০.০০ on 21/12/2026).

### 6.14 RPT-19 Wage slip

#### 6.14.1 Purpose, endpoint and permissions

A day labourer is paid in cash, often weekly, and has no record of his own. The wage slip ("মজুরির কাগজ") lists, for one worker and one period, the days worked and their wages, what was paid and how, the advances given and cut, and where the two stand at the end. The owner hands it over on pay day as an image on the worker's or a family member's phone, or prints it. Its figures are those of M07.02 (attendance and wage bills) and M07.03 (payments, advances, set-off and the net position).

FR-M07.03-16. The system shall make the wage slip of one worker for a period with the M12.04 renderer (template `wage_slip`, frame of FR-M12.04-17), on the phone from local data, online or offline, and on the web through `GET /businesses/{b}/workers/{party_id}/wage-slip?from=&to=&format=json|png|pdf&lang=bn|en&layout=a5|narrow` [PROPOSED]. `format=json` returns the data for the screen; `png` and `pdf` return the file.

FR-M07.03-17. Seeing the slip shall need `agri.labor.attendance.view` and `agri.labor.wage.view`; making, sharing, downloading or printing it shall also need `agri.labor.wage_slip.share` (Owner, Manager) [PROPOSED]. A user without `agri.labor.wage.view` is not offered the slip and the API returns `FORBIDDEN`, because a slip without amounts has no use. A web download or print is audited as `agri.labor.wage_slip.downloaded` (worker ID, period, format, language; no amounts); a share from the phone is not audited (as FR-M12.04-11). The web endpoint counts against `memo.web_rate_per_minute`.

FR-M07.03-18. The period shall satisfy `from` ≤ `to` ≤ today and `to` − `from` < `labor.wage_slip_max_days` (366) days [PROPOSED] (MSG-M07.03-17); a long period simply runs over more pages (`memo.max_lines_per_page`); the default is the current month up to today. Offline, a period that starts before the phone's 400-day window needs internet (MSG-M25.05-04).

FR-M07.03-19. The slip shall hold the blocks and formulas of BR-M07.03-09 and BR-M07.03-10. A wage bill, payment or advance and its reversal that both fall in the period are left out; a reversal of an entry dated before `from` is shown as its own row with a minus amount and "বাতিল: {number}" [PROPOSED].

FR-M07.03-20. On the phone, the slip shall include this phone's unsent attendance rows, payments and advances of the worker, each marked "*" with the footnote MSG-M07.03-18, so that a payment made a moment ago offline is on the slip; it shall show "শেষ sync {time}" in the footer. Entries of other phones not yet synced cannot be known and are not guessed [PROPOSED].

FR-M07.03-21. The slip shall never print the worker's mobile number, voucher notes, the free text of an advance (for example "ছেলের চিকিৎসার জন্য"), the wages of other workers, or any figure of a crop cycle other than its name and plot [PROPOSED].

Screens: PG-A27, row ⋮ "মজুরির কাগজ" and the success sheet after "টাকা দিন"; PG-A26, ⋮ on a worker's row after the sheet is saved; preview and share on PG-A42 (which shows every document of the M12.04 renderer); web PG-W08 "ডাউনলোড" and "প্রিন্ট".

#### 6.14.2 Formulas

BR-M07.03-09. Wage slip figures for worker w and the period [`from`, `to`] [PROPOSED]:

| Symbol | Label (BN) | Formula | Ledger source |
|---|---|---|---|
| O₀ | আগের বাকি মজুরি | Σ (credit − debit) of w's 2020 lines dated before `from` | 2020 Wages payable |
| A₀ | আগের অগ্রিম | Σ (debit − credit) of w's 1110 lines dated before `from` | 1110 Advance to workers |
| d | দিন-হাজিরা of a row | `qty` = headcount × portion (1 full day, 0.5 half day) for pay basis `day`; the typed worker-days, or none, for `contract` (FR-M07.02-01, -05) | Activity `labour_attendance` |
| a | মজুরি of a row | The row's wage bill `amount` = round₂(`qty` × `rate`) for `day`; the typed amount for `contract`; ৳0.00 for a row without a bill (FR-M07.02-03, -04) | 5140 Dr / 2020 Cr |
| W | এই সময়ের মজুরি | Σ a over the rows dated in the period | 2020 credits from `wage_bill` |
| P | টাকায় দেওয়া | Σ payment-account credits of w's `wage_payment` vouchers in the period | `wage_payment` money lines |
| S | অগ্রিম থেকে কাটা | Σ 1110 credits of w's `wage_payment` vouchers in the period (set-off) | `wage_payment` set-off lines |
| G | অগ্রিম দেওয়া | Σ w's `wage_advance` vouchers in the period | 1110 debits |
| R | অগ্রিম ফেরত | Σ w's `advance_return` vouchers in the period | 1110 credits |
| O₁ | শেষে বাকি মজুরি | O₀ + W − P − S | = Σ (credit − debit) of w's 2020 lines up to `to` |
| A₁ | শেষে অগ্রিম | A₀ + G − S − R | = Σ (debit − credit) of w's 1110 lines up to `to` |
| N | শেষ হিসাব | owed = max(O₁, 0); advance = A₁ + max(−O₁, 0); N = owed − advance (BR-M07.03-07): N > 0 "বাকি মজুরি ৳N", N < 0 "অগ্রিম ৳|N|", N = 0 "হিসাব শূন্য" | PG-A27 net |
| H | এই সময়ে হাতে পেয়েছেন | P + G − R | Money that reached the worker in the period |

Reconciliation: O₁ and A₁ equal w's 2020 and 1110 balances on `to`; for `to` = today, N equals the worker's figure on PG-A25 and PG-A27 (FR-M07.03-14) and on RPT-04 (wages group).

#### 6.14.3 Fields

BR-M07.03-10. Wage slip fields [PROPOSED]:

| Block | Field | Source | Rule | Label (MSG) |
|---|---|---|---|---|
| Header | Business name, address, phone | FR-M12.04-17 | — | — |
| Header | Title | — | — | MSG-M07.03-19 "মজুরির কাগজ" |
| Header | Worker | `parties.name` and village | Mobile never | MSG-M07.03-20 "শ্রমিক: {name}" |
| Header | Period | `from`, `to` | — | MSG-M23.06-15 |
| কাজের হিসাব | তারিখ / Date | Activity date | One row per attendance row, by date then cycle | MSG-M07.03-21 (block title) |
| কাজের হিসাব | কাজ / Work | Work text (≤ 80 characters) or "—" | — | — |
| কাজের হিসাব | কোথায় / Where | "{crop}, {plot}" of the row's cycle; "খামারের সাধারণ কাজ" without a cycle (OI-83) | — | MSG-M07.03-22 |
| কাজের হিসাব | হাজিরা / Attendance | "{portion} × {n} জন = {d} দিন"; "চুক্তি" for a contract row | Portion words MSG-M07.03-23 to -25 | MSG-M07.03-26 |
| কাজের হিসাব | দর / Rate | `rate` per day | Empty for a contract row | MSG-M12.04-22 |
| কাজের হিসাব | মজুরি / Wage | a | — | — |
| কাজের হিসাব | মোট / Total | Σ d; W | — | MSG-M23.06-18 |
| অগ্রিম | Rows | Date, number, words of FR-M12.04-20 ("নগদ দিলাম"), G; returns "অগ্রিম ফেরত দিয়েছেন" with R | Block left out when empty | MSG-M07.03-27, -28 |
| মজুরি দেওয়া | Rows | Date, number, each money line with the words of FR-M12.04-20, the set-off line "অগ্রিম থেকে কাটা" | Block left out when empty | MSG-M07.03-29, -30 |
| হিসাব | Wages | O₀, + W, − P, − S, = O₁ | Always | MSG-M07.03-31 to -34 |
| হিসাব | Advance | A₀, + G, − S, − R, = A₁ | Only when A₀, G, S, R or A₁ is not ৳0.00 | MSG-M07.03-35 to -38 |
| Result | শেষ হিসাব | N in words | — | MSG-M07.03-39, -40, MSG-M10.02-04 |
| Result | এই সময়ে হাতে পেয়েছেন | H | — | MSG-M07.03-41 |
| Optional | সই বা টিপসই line | — | Not printed in R1 and no setting is added until OI-155 is decided; the key is reserved | MSG-M07.03-42 |
| Footer | Made by and when; "শেষ sync {time}" on the phone; "হিসাবডালি দিয়ে তৈরি" | — | — | MSG-M23.06-17, MSG-M12.04-07 |

#### 6.14.4 Wage slip of কালাম, December 2026

BR-M07.03-11. Mock-up (storyline, 01/12–31/12/2026, A5, Bangla; the made-by date 31/12/2026 is a sample). কালাম's earlier wages were paid (BR-M07.02-08), so O₀ = A₀ = ৳0.00. The storyline gives no work text for his two days.

```
┌──────────────────────────────────────────────────────┐
│                         রহিম                          │
│        উত্তর পাড়া, <sample village>, <pilot upazila>        │
│                   ফোন: ০১৭১১০০০০০০                    │
│                      মজুরির কাগজ                        │
│ শ্রমিক: কালাম, {গ্রাম}                                   │
│ সময়: ০১/১২/২০২৬ থেকে ৩১/১২/২০২৬                         │
│ ──────────────────────────────────────────────────── │
│ কাজের হিসাব                                            │
│ তারিখ   কাজ · কোথায়              হাজিরা          দর     মজুরি │
│ ২২/১২  — · আলু, পুকুর পাড়ের জমি  পুরো দিন × ১ জন  ৳৬০০.০০  ৳৬০০.০০ │
│                                 = ১ দিন                    │
│ ২৩/১২  — · আলু, পুকুর পাড়ের জমি  পুরো দিন × ১ জন  ৳৬০০.০০  ৳৬০০.০০ │
│                                 = ১ দিন                    │
│ মোট                              ২ দিন                ৳১,২০০.০০ │
│ ──────────────────────────────────────────────────── │
│ অগ্রিম                                                  │
│ ১৯/১২  WA-26-K7Q2-0001  নগদ দিলাম               ৳১,০০০.০০ │
│ ──────────────────────────────────────────────────── │
│ মজুরি দেওয়া                                            │
│ ২৫/১২  WP-26-K7Q2-0006  অগ্রিম থেকে কাটা          ৳১,০০০.০০ │
│                         নগদ দিলাম                 ৳২০০.০০ │
│ ──────────────────────────────────────────────────── │
│ হিসাব                                                  │
│   আগের বাকি মজুরি                                     ৳০.০০ │
│ + এই সময়ের মজুরি                                 ৳১,২০০.০০ │
│ − টাকায় দেওয়া                                      ৳২০০.০০ │
│ − অগ্রিম থেকে কাটা                               ৳১,০০০.০০ │
│ = শেষে বাকি মজুরি                                     ৳০.০০ │
│   আগের অগ্রিম                                         ৳০.০০ │
│ + অগ্রিম দেওয়া                                   ৳১,০০০.০০ │
│ − মজুরি থেকে কাটা                                ৳১,০০০.০০ │
│ − অগ্রিম ফেরত                                       ৳০.০০ │
│ = শেষে অগ্রিম                                         ৳০.০০ │
│ ──────────────────────────────────────────────────── │
│ শেষ হিসাব: হিসাব শূন্য                                    │
│ এই সময়ে হাতে পেয়েছেন: ৳১,২০০.০০                          │
│ তৈরি করেছেন রহিম, ৩১/১২/২০২৬ · হিসাবডালি দিয়ে তৈরি             │
└──────────────────────────────────────────────────────┘
```

Arithmetic: d = 1 × 1 = 1.000 day each; a = round₂(1.000 × 600.00) = ৳600.00 each (WB-26-K7Q2-0020, -0021); W = ৳1,200.00. G = ৳1,000.00 (19/12). WP-26-K7Q2-0006: S = ৳1,000.00, P = ৳200.00. O₁ = 0.00 + 1,200.00 − 200.00 − 1,000.00 = ৳0.00; A₁ = 0.00 + 1,000.00 − 1,000.00 − 0.00 = ৳0.00; N = 0 → "হিসাব শূন্য"; H = 200.00 + 1,000.00 − 0.00 = ৳1,200.00, equal to his wages. The ledger agrees: 2020 credit 1,200.00 − debit 1,200.00 = 0.00; 1110 debit 1,000.00 − credit 1,000.00 = 0.00 (BR-M07.03-03).

#### 6.14.5 Wage slip of জলিল, December 2026

BR-M07.03-12. Mock-up body (storyline, 01/12–31/12/2026; header and footer as above). His November wage of ৳300.00 was paid in November, so O₀ = A₀ = ৳0.00 (BR-M07.02-06).

```
                      মজুরির কাগজ
 শ্রমিক: জলিল, {গ্রাম}
 সময়: ০১/১২/২০২৬ থেকে ৩১/১২/২০২৬
 ────────────────────────────────────────────────────
 কাজের হিসাব
 ১৫/১২  মাটি তোলা · আলু, পুকুর পাড়ের জমি
        পুরো দিন × ২ জন = ২ দিন        ৳৬০০.০০    ৳১,২০০.০০
 ১৬/১২  — · †
        পুরো দিন × ১ জন = ১ দিন        ৳৬০০.০০      ৳৬০০.০০
 ১৭/১২  সেচের নালা · আলু, পুকুর পাড়ের জমি
        আধা দিন × ১ জন = ০.৫ দিন      ৳৬০০.০০      ৳৩০০.০০
 মোট    ৩.৫ দিন                               ৳২,১০০.০০
 ────────────────────────────────────────────────────
 অগ্রিম
 ২৪/১২  WA-26-K7Q2-0002  নগদ দিলাম              ৳৪০০.০০
 ────────────────────────────────────────────────────
 মজুরি দেওয়া
 ১৮/১২  WP-26-K7Q2-0004  বিকাশে দিলাম          ৳১,৫০০.০০
 ২৪/১২  WP-26-K7Q2-0005  নগদ দিলাম              ৳৬০০.০০
 ────────────────────────────────────────────────────
 হিসাব
   আগের বাকি মজুরি                                ৳০.০০
 + এই সময়ের মজুরি                            ৳২,১০০.০০
 − টাকায় দেওয়া                               ৳২,১০০.০০
 − অগ্রিম থেকে কাটা                               ৳০.০০
 = শেষে বাকি মজুরি                                ৳০.০০
   আগের অগ্রিম                                    ৳০.০০
 + অগ্রিম দেওয়া                                  ৳৪০০.০০
 − মজুরি থেকে কাটা                                ৳০.০০
 − অগ্রিম ফেরত                                    ৳০.০০
 = শেষে অগ্রিম                                  ৳৪০০.০০
 ────────────────────────────────────────────────────
 শেষ হিসাব: অগ্রিম ৳৪০০.০০ (আপনার কাছে পাওনা)
 এই সময়ে হাতে পেয়েছেন: ৳২,৫০০.০০
 † কাজের নাম ও জায়গা লেখা হয়নি
```

Arithmetic: 15/12 d = 2 × 1 = 2.000, a = round₂(2.000 × 600.00) = ৳1,200.00 (WB-26-K7Q2-0012; জলিল came with one more person and the whole wage is owed to him, BR-M07.02-02); 16/12 d = 1.000, a = ৳600.00; 17/12 d = 1 × 0.5 = 0.500, a = round₂(0.500 × 600.00) = ৳300.00; Σ d = 3.5 days; W = ৳2,100.00. P = 1,500.00 + 600.00 = ৳2,100.00; S = ৳0.00; G = ৳400.00 (BR-M07.03-04). O₁ = 0.00 + 2,100.00 − 2,100.00 − 0.00 = ৳0.00; A₁ = 0.00 + 400.00 = ৳400.00; N = 0.00 − 400.00 = −৳400.00 → "অগ্রিম ৳৪০০.০০"; H = 2,100.00 + 400.00 − 0.00 = ৳2,500.00 (৳1,500.00 by bKash and ৳1,000.00 in cash). The ledger agrees: 2020 credit 2,100.00 − debit 2,100.00 = 0.00; 1110 debit ৳400.00. The storyline does not give the work text or the cycle of the 16/12 row, hence "—" and "†"; a row without a cycle prints "খামারের সাধারণ কাজ". The what-if return AR-26-K7Q2-0001 of 28/12 is not part of the storyline and is not on the slip.

JSON of the same slip (`format=json`, shortened):

```
GET /businesses/{b}/workers/…p11/wage-slip?from=2026-12-01&to=2026-12-31&format=json
                                   agri.labor.attendance.view + agri.labor.wage.view
← 200 { "worker": { "id": "…p11", "name": "জলিল" }, "period": { "from": "2026-12-01", "to": "2026-12-31" },
        "as_of": "2026-12-31T19:00:00+06:00",
        "work": [ { "date": "2026-12-15", "work": "মাটি তোলা", "operation": { "code": "CC-26-K7Q2-0007", "crop": "আলু" },
                    "plot": { "code": "PL-002", "name": "পুকুর পাড়ের জমি" }, "pay_basis": "day", "portion": "1.0",
                    "headcount": 2, "days": "2.000", "rate": "600.0000", "amount": "1200.00", "unsent": false }, "…" ],
        "payments": [ { "date": "2026-12-18", "number": "WP-26-K7Q2-0004", "lines": [ { "kind": "mobile_wallet", "account_code": "1030", "amount": "1500.00" } ], "set_off": "0.00" },
                      { "date": "2026-12-24", "number": "WP-26-K7Q2-0005", "lines": [ { "kind": "cash", "account_code": "1010", "amount": "600.00" } ], "set_off": "0.00" } ],
        "advances": [ { "date": "2026-12-24", "number": "WA-26-K7Q2-0002", "kind": "given", "account_code": "1010", "amount": "400.00" } ],
        "summary": { "owed_start": "0.00", "wages": "2100.00", "paid": "2100.00", "set_off": "0.00", "owed_end": "0.00",
                     "advance_start": "0.00", "advance_given": "400.00", "advance_returned": "0.00", "advance_end": "400.00",
                     "net": "-400.00", "net_side": "advance", "received_in_hand": "2500.00", "days": "3.500" } }
Errors: VALIDATION_FAILED (dates, span `wage_slip_span`), FORBIDDEN, MODULE_DISABLED, NOT_FOUND (not a worker of this business), RATE_LIMITED
```

The `as_of` time (19:00 on 31/12/2026) is a sample. Amounts are strings with 2 decimals, quantities with 3 and rates with 4, as in every API of this SRS.

#### 6.14.6 Messages

| ID | Key | Bangla | English |
|---|---|---|---|
| MSG-M07.03-17 | `agri.labor.wage_slip.span_too_long` | একবারে সর্বোচ্চ {days} দিনের মজুরির কাগজ বানানো যায় | A wage slip can cover at most {days} days |
| MSG-M07.03-18 | `agri.labor.wage_slip.unsent_note` | * চিহ্নিত এন্ট্রি এখনো পাঠানো হয়নি | * Entries marked so are not sent yet |
| MSG-M07.03-19 | `agri.labor.wage_slip.title` | মজুরির কাগজ | Wage slip |
| MSG-M07.03-20 | `agri.labor.wage_slip.worker` | শ্রমিক: {name} | Worker: {name} |
| MSG-M07.03-21 | `agri.labor.wage_slip.block_work` | কাজের হিসাব | Work done |
| MSG-M07.03-22 | `agri.labor.wage_slip.farm_work` | খামারের সাধারণ কাজ | General farm work |
| MSG-M07.03-23 | `agri.labor.wage_slip.full_day` | পুরো দিন | Full day |
| MSG-M07.03-24 | `agri.labor.wage_slip.half_day` | আধা দিন | Half day |
| MSG-M07.03-25 | `agri.labor.wage_slip.contract` | চুক্তি | Contract |
| MSG-M07.03-26 | `agri.labor.wage_slip.attendance` | {portion} × {n} জন = {days} দিন | {portion} × {n} = {days} days |
| MSG-M07.03-27 | `agri.labor.wage_slip.block_advance` | অগ্রিম | Advances |
| MSG-M07.03-28 | `agri.labor.wage_slip.advance_returned_row` | অগ্রিম ফেরত দিয়েছেন | Advance returned |
| MSG-M07.03-29 | `agri.labor.wage_slip.block_paid` | মজুরি দেওয়া | Wages paid |
| MSG-M07.03-30 | `agri.labor.wage_slip.set_off_row` | অগ্রিম থেকে কাটা | Cut from the advance |
| MSG-M07.03-31 | `agri.labor.wage_slip.owed_start` | আগের বাকি মজুরি | Wages owed at the start |
| MSG-M07.03-32 | `agri.labor.wage_slip.wages` | এই সময়ের মজুরি | Wages for this period |
| MSG-M07.03-33 | `agri.labor.wage_slip.paid` | টাকায় দেওয়া | Paid in money |
| MSG-M07.03-34 | `agri.labor.wage_slip.owed_end` | শেষে বাকি মজুরি | Wages owed at the end |
| MSG-M07.03-35 | `agri.labor.wage_slip.advance_start` | আগের অগ্রিম | Advance at the start |
| MSG-M07.03-36 | `agri.labor.wage_slip.advance_given` | অগ্রিম দেওয়া | Advance given |
| MSG-M07.03-37 | `agri.labor.wage_slip.advance_cut` | মজুরি থেকে কাটা | Cut from wages |
| MSG-M07.03-38 | `agri.labor.wage_slip.advance_end` | শেষে অগ্রিম | Advance at the end |
| MSG-M07.03-39 | `agri.labor.wage_slip.net_owed` | শেষ হিসাব: বাকি মজুরি {amount} (আপনাকে দেওয়া বাকি) | Result: wages owed {amount} (we owe you) |
| MSG-M07.03-40 | `agri.labor.wage_slip.net_advance` | শেষ হিসাব: অগ্রিম {amount} (আপনার কাছে পাওনা) | Result: advance {amount} (you owe us) |
| MSG-M07.03-41 | `agri.labor.wage_slip.in_hand` | এই সময়ে হাতে পেয়েছেন: {amount} | Received in this period: {amount} |
| MSG-M07.03-42 | `agri.labor.wage_slip.signature` | শ্রমিকের সই বা টিপসই | Worker's signature or thumbprint |
| MSG-M07.03-43 | `agri.labor.wage_slip.no_detail` | কাজের নাম ও জায়গা লেখা হয়নি | Work and place not recorded |

#### 6.14.7 Acceptance criteria

AC-M07.03-10. Given the storyline up to 31/12/2026, when রহিম makes কালাম's wage slip for 01/12–31/12/2026, then it shows two rows of "পুরো দিন × ১ জন = ১ দিন" at ৳৬০০.০০, "মোট ২ দিন ৳১,২০০.০০", the advance WA-26-K7Q2-0001 ৳১,০০০.০০, the payment WP-26-K7Q2-0006 with "অগ্রিম থেকে কাটা ৳১,০০০.০০" and "নগদ দিলাম ৳২০০.০০", "শেষে বাকি মজুরি ৳০.০০", "শেষে অগ্রিম ৳০.০০", "শেষ হিসাব: হিসাব শূন্য" and "এই সময়ে হাতে পেয়েছেন: ৳১,২০০.০০", and not the advance's note.

AC-M07.03-11. Given the same state, when জলিল's slip for December is made, then the summary reads O₁ ৳০.০০, A₁ ৳৪০০.০০ and "শেষ হিসাব: অগ্রিম ৳৪০০.০০ (আপনার কাছে পাওনা)", the days total ৩.৫, and the figure equals জলিল's net on PG-A27 on 31/12/2026.

AC-M07.03-12 (negative). Given a Data entry member (who holds `agri.labor.attendance.view` and `agri.labor.wage.view` but not `agri.labor.wage_slip.share`), when the member calls the wage-slip endpoint with `format=pdf`, then `FORBIDDEN` is returned; with `format=json` the data is returned, and PG-A26 shows no "মজুরির কাগজ" item.

AC-M07.03-13 (offline). Given রহিম's phone offline on 25/12/2026 with WP-26-K7Q2-0006 unsent, when he makes কালাম's slip for December, then the payment rows carry "*", the footnote MSG-M07.03-18 is printed, and the summary already counts the payment (শেষে বাকি মজুরি ৳০.০০).

AC-M07.03-14 (negative). Given `from` = 01/12/2025 and `to` = 31/12/2026 (396 days), when the slip is asked for, then `VALIDATION_FAILED` with rule `wage_slip_span` and MSG-M07.03-17 is returned.

### 6.15 RPT-12 Crop cycle summary sheet

#### 6.15.1 Purpose and rules

The one-page sheet for one crop cycle (M23.01, FR-M23.01-08 to -11) that a farmer shares with a family member, a lender or an extension officer. Made on the phone from PG-A22 ⋮ "সারাংশ শেয়ার" (preview PG-A73), offline; on the web by `POST /businesses/{b}/operations/{id}/summary-sheet`. Keys: `agri.crop_cycle.cycle.view` and `agri.crop_cycle.cycle.export`; the money block also `core.ledger.ledger.view`. Options: `format` (`png` default, `pdf`), `language` (the user's UI language), `show_money` (on; only for `core.ledger.ledger.view`), `show_cost_lines` (on; only with `show_money`). Audit: `agri.harvest.cycle_summary.downloaded` on the web only. The figures are those of PG-A22 and RPT-11 (CropResultService); the sheet adds no formula.

BR-M23.01-07. Sheet layout [PROPOSED; content FR-M23.01-08]. Page: A5 portrait by default; A4 when the user picks it or when cost headings do not fit on A5. Lines in this order:

| # | Line | Shown when | Source |
|---|---|---|---|
| 1 | "{business} · ফসলের সারাংশ" (MSG-M23.01-06) | Always | — |
| 2 | Cycle name and code · variety · season and crop year | Always | `operations` |
| 3 | Plot, area in the display unit and শতাংশ · borga or lease and landlord (borga only) · status with its date | Always | M05, M06.01 |
| 4 | "শুরু: {started_on} · ফসল তোলা: {harvest dates}" (MSG-M23.01-10) | Always; "এখনো ফসল তোলা হয়নি" (MSG-M23.01-07) without a harvest | M06.01, M08.01 |
| 5 | ফলন: H in কেজি (মণ) · per display unit · per শতাংশ · against plan | H > 0; "against plan" only with a planned quantity | FR-M08.04-03, -05 |
| 6 | By-products (খড়) | When harvested | M08.01 |
| 7 | খরচ: C · per মণ · per display unit | `show_money` | FR-M08.04-06, -07 |
| 8 | Cost headings with share % | `show_cost_lines` | BR-M08.04-02 |
| 9 | বিক্রি: quantity and amount; MSG-M13.06-16 when nothing sold | `show_money` (quantity only otherwise) | M13.06 |
| 10 | এখন পর্যন্ত লাভ with its parts | `show_money` | FR-M13.06-03, BR-M13.06-02 |
| 11 | ঘরে আছে: quantity, value "খরচ দামে" | Quantity always; value with `show_money` | FR-M13.06-06 |
| 12 | "যদি বাকিটা শেষ দামে বিক্রি হয়" | When M08.04 shows it | M08.04 |
| 13 | Borga block | Borga plots | BR-M23.01-05 |
| 14 | Footer: "চলমান হিসাব" or "চূড়ান্ত হিসাব" · "হিসাব {time} পর্যন্ত" · "তৈরি করেছেন {user}" · "হিসাবডালি দিয়ে তৈরি"; on the phone with unsent entries "পাঠানো হয়নি এমন এন্ট্রি বাদে" (MSG-M23.01-05) | Always | FR-M23.01-08, -09 |

No party name other than a borga landlord and no phone number is printed.

#### 6.15.2 Sheet of CC-26-K7Q2-0003

BR-M23.01-08. Mock-up (storyline state of 09/12/2026, owner, Bangla, A5, `show_money` and `show_cost_lines` on). It is the sheet of BR-M23.01-04 with line 4, the yield per শতাংশ and the "HisabDali" footer added:

```
┌──────────────────────────────────────────────────────────────┐
│ রহিম · ফসলের সারাংশ                                             │
│ আমন ২০২৬ – উত্তরের জমি (CC-26-K7Q2-0003) · ব্রি ধান ৪৯ · খরিফ-২ ২০২৬ │
│ জমি: উত্তরের জমি, ১ বিঘা (৩৩ শতাংশ) · অবস্থা: শেষ হয়েছে ০৫/১২/২০২৬     │
│ শুরু: ০৫/০৭/২০২৬ · ফসল তোলা: ২০/১১/২০২৬, ২৮/১১/২০২৬                 │
│ ফলন: ২,৫০০ কেজি (৬২ মণ ২০ কেজি) · বিঘায় ৬২ মণ ২০ কেজি ·             │
│      শতাংশে ৭৫.৭৫৮ কেজি · পরিকল্পনার ১০৪%                           │
│ খড়: ১,৫০০ কেজি                                                  │
│ খরচ: ৳৩৮,১০০.০০ · প্রতি মণ ৳৬০৯.৬০ · প্রতি বিঘা ৳৩৮,১০০.০০          │
│   মজুরি ৳১৩,২০০.০০ (৩৫%) · সার ৳৬,৮০০.০০ (১৮%) ·                   │
│   যন্ত্র ভাড়া ৳৫,১০০.০০ (১৩%) · সেচ ৳৪,৫০০.০০ (১২%) ·                 │
│   জমি চাষ ৳৩,৬০০.০০ (৯%) · বীজ ও চারা ৳২,৪০০.০০ (৬%) ·               │
│   বালাইনাশক ৳১,৯০০.০০ (৫%) · পরিবহন ৳৬০০.০০ (২%)                    │
│ বিক্রি: ১,০০০ কেজি (২৫ মণ), ৳৩০,০০০.০০                              │
│ এখন পর্যন্ত লাভ: ৳১৪,৭৬০.০০ (বিক্রি ৳৩০,০০০.০০ − বিক্রি করা ধানের খরচ   │
│   ৳১৫,০৪৮.০০ − চক্রে থাকা খরচ ৳১৯২.০০)                              │
│ ঘরে আছে: ১,৫০০ কেজি (৩৭ মণ ২০ কেজি), খরচ দামে ৳২২,৮৬০.০০             │
│ যদি বাকিটা শেষ দামে (মণ ৳১,২০০) বিক্রি হয়: লাভ প্রায় ৳৩৬,৯০০.০০        │
│ ──────────────────────────────────────────────────────────── │
│ চলমান হিসাব · হিসাব ০৯/১২/২০২৬ সন্ধ্যা ৬:৪০ পর্যন্ত · তৈরি করেছেন রহিম │
│ হিসাবডালি দিয়ে তৈরি                                                  │
└──────────────────────────────────────────────────────────────┘
```

Arithmetic (BR-M08.04-04, BR-M13.06-01, -02): per বিঘা round₃(2,500 × 33 ÷ 33) = 2,500.000 kg = 62 মণ 20 কেজি (62 × 40 = 2,480; 2,500 − 2,480 = 20); per শতাংশ round₃(2,500 ÷ 33) = 75.758 kg; plan round(2,500 ÷ 2,400 × 100) = 104%; per মণ round₂(38,100.00 × 40 ÷ 2,500) = ৳609.60; per বিঘা round₂(38,100.00 × 33 ÷ 33) = ৳38,100.00; headings 13,200 + 6,800 + 5,100 + 4,500 + 3,600 + 2,400 + 1,900 + 600 = ৳38,100.00 and their shares round(13,200 ÷ 38,100 × 100) = 35%, 18%, 13%, 12%, 9%, 6%, 5%, 2% (sum 100%); profit 30,000.00 − 15,048.00 − 192.00 = ৳14,760.00; in stock 1,500 × 15.2400 = ৳22,860.00; the "যদি" line is the M08.04 figure of BR-M23.01-04 (৳৩৬,৯০০.০০). The start date is `operations.started_on`. Earlier parts do not state it for CC-26-K7Q2-0003; the mock-up assumes the seedbed of 05/07/2026 (BR-M06.02-02) was the cycle's first activity, so `started_on` = 05/07/2026 (FR-M06.01-12). The harvests are HV-26-K7Q2-0001 (20/11) and HV-26-K7Q2-0003, corrected by HV-26-SRV0-0001 (28/11, BR-M08.01-07) (Part 3b storyline).

With `show_money` off, or for a user without `core.ledger.ledger.view`, the sheet stops after "খড়", adds "বিক্রি: ১,০০০ কেজি (২৫ মণ) · ঘরে আছে: ১,৫০০ কেজি" (BR-M23.01-04) and keeps lines 4, 14 and the footer. Data entry does not hold `agri.crop_cycle.cycle.export` and cannot make the sheet (FR-M23.01-10).

#### 6.15.3 Borga sheet of CC-26-K7Q2-0005

BR-M23.01-09. Mock-up body (storyline state of 09/12/2026, `show_cost_lines` off because the storyline does not give this cycle's cost headings):

```
 রহিম · ফসলের সারাংশ
 আমন ২০২৬ – নদীর ধারের জমি (CC-26-K7Q2-0005) · বিনা ধান ৭ · খরিফ-২ ২০২৬
 জমি: নদীর ধারের জমি, ১.২১ বিঘা (৪০ শতাংশ) · বর্গা: হাসান আলী, ৫০%
 শুরু: {started_on} · ফসল তোলা: ২৫/১১/২০২৬
 ফলন: ১,২০০ কেজি (৩০ মণ) · বিঘায় ২৪ মণ ৩০ কেজি · শতাংশে ৩০ কেজি
 খড়: ৯০০ কেজি
 খরচ: ৳১৫,৬০০.০০ · প্রতি মণ ৳৫২০.০০ · প্রতি বিঘা ৳১২,৮৭০.০০
 বিক্রি: এই চক্রের ফসল এখনো বিক্রি হয়নি; এখন শুধু খরচ দেখা যাচ্ছে
 জমির মালিকের ভাগ (হাসান আলী, ৫০%): পাওনা ৬০০ কেজি, দেওয়া ৬০০ কেজি, বাকি ০ কেজি
 আপনার ভাগ: ৬০০ কেজি (১৫ মণ); আপনার ভাগের খরচ প্রতি মণ ৳১,০৪০.০০
 এখন পর্যন্ত লাভ: −৳৭,৮০০.০০
 ঘরে আছে: ৬০০ কেজি (১৫ মণ), খরচ দামে ৳৭,৮০০.০০ · খড় ৯০০ কেজি
 চলমান হিসাব · হিসাব ০৯/১২/২০২৬ সন্ধ্যা ৬:৪০ পর্যন্ত · তৈরি করেছেন রহিম
 হিসাবডালি দিয়ে তৈরি
```

Arithmetic (BR-M08.04-03, -04): 40 ÷ 33 = 1.21 বিঘা (round₂); per বিঘা round₃(1,200 × 33 ÷ 40) = 990.000 kg = 24 মণ 30 কেজি (24 × 40 = 960; 990 − 960 = 30); per শতাংশ round₃(1,200 ÷ 40) = 30.000 kg; per মণ round₂(15,600.00 × 40 ÷ 1,200) = ৳520.00; per বিঘা round₂(15,600.00 × 33 ÷ 40) = ৳12,870.00; own share 1,200 × 50% = 600 kg, its cost per মণ round₂(15,600.00 × 40 ÷ 600) = ৳1,040.00; profit 15,600.00 (5900) − 15,600.00 (C) − 7,800.00 (5175) = −৳7,800.00, and the "আপনার ভাগ" line is the own-share figure of MSG-M08.04-06 that explains the minus (BR-M23.01-05, FR-M08.04-13: round₄(15,600.00 ÷ 600.000) = ৳26.0000 per kg × 40 = ৳1,040.00 per মণ); in stock LT-26-K7Q2-0002 600 kg at 13.0000 = ৳7,800.00, খড় LT-26-K7Q2-0003 900 kg at ৳0.00. The storyline does not give this cycle's start date or planned quantity, so line 4 shows the placeholder and line 5 has no "against plan"; its status on 09/12/2026 is not fixed by the storyline (it was `harvesting` on 08/12/2026, BR-M08.01-10), so the status is left off this mock-up.

#### 6.15.4 Messages and acceptance criteria

| ID | Key | Bangla | English |
|---|---|---|---|
| MSG-M23.01-10 | `agri.harvest.summary.dates_line` | শুরু: {start} · ফসল তোলা: {dates} | Started: {start} · Harvested: {dates} |

AC-M23.01-08. Given the storyline state of 09/12/2026, when রহিম makes the summary sheet of CC-26-K7Q2-0003 in Bangla with amounts, then the sheet shows "শুরু: ০৫/০৭/২০২৬ · ফসল তোলা: ২০/১১/২০২৬, ২৮/১১/২০২৬", "শতাংশে ৭৫.৭৫৮ কেজি", the eight cost headings adding up to ৳৩৮,১০০.০০, "এখন পর্যন্ত লাভ: ৳১৪,৭৬০.০০" and the footer "হিসাবডালি দিয়ে তৈরি", and no party name or phone number.

AC-M23.01-09. Given CC-26-K7Q2-0005 on 09/12/2026, when its sheet is made, then it shows the borga block with "বাকি ০ কেজি", "আপনার ভাগের খরচ প্রতি মণ ৳১,০৪০.০০", "এখন পর্যন্ত লাভ: −৳৭,৮০০.০০", and the landlord হাসান আলী as the only party name.

### 6.16 Narrow receipt layout and thermal printers (OI-21)

Part 1 §4.6 promises the memo "in A5 and in a narrow receipt width (OI-21 for thermal printers)". OI-21 ("Are thermal receipt printers needed in R1?", product owner, needed before MS3) already holds the printer question, and OI-113 holds Bangla rendering and the legal wording of memos. No new open issue is raised here. Part 4b applied OI-21's recommendation to M12.04 (image and PDF share in R1, no direct thermal printing) and left the OI open for R2 POS. This section adds only the layout that Part 1 promised, so that a farmer can send a memo image to a printer app of his own choice; it does not answer OI-21. The tail asks the lead to widen OI-21's scope to every document of the renderer.

FR-M12.04-21. With `layout=narrow`, the sale documents (RPT-17), the purchase documents (RPT-18) and the wage slip (RPT-19) shall be drawn as a single-column image 576 pixels wide, the printable width of an 80 mm receipt printer at 203 dpi; a 58 mm printer (384 pixels) receives the same image scaled by its printing app [PROPOSED, OI-21]. Rules:

| Element | Narrow rule |
|---|---|
| Format | PNG only; PDF stays A5 |
| Columns | None: each item takes two lines, the name, then "{qty} × {rate} = {amount}" |
| Type | Body at least 22 px high, so that Bangla vowel signs and conjuncts stay readable after scaling to 384 px [PROPOSED; to be confirmed by the OI-113 spike] |
| Rules | Dashed lines between blocks; no boxes |
| Length | One image of any length (no page split); the receipt printer cuts it |
| Content | Exactly the fields of the A5 layout |
| Sharing | The Android share sheet, so the user can choose a printer app; HisabDali itself drives no printer, pairs no Bluetooth device and sends no printer commands in R1 |

The preview (PG-A42) offers the layout with the hint MSG-M12.04-38. Whether HisabDali should print directly to thermal printers, and from which release, stays OI-21. Plan §7 rule 11 ("বাংলা PDF আর receipt আসল device ও printer-এ test করা হবে") applies to the narrow image as well: the OI-113 spike prints it on real 58 mm and 80 mm printers before MS3.

Mock-up (SL-26-K7Q2-0042, narrow):

```
        রহিম
 উত্তর পাড়া, <sample village>,
     <pilot upazila>
   ফোন: ০১৭১১০০০০০০
- - - - - - - - - - - - -
      বিক্রির মেমো
 নং: SL-26-K7Q2-0042
 তারিখ: ০৯/১২/২০২৬
 ক্রেতা: করিম মিয়া, {গ্রাম}
- - - - - - - - - - - - -
 ব্রি ধান ৪৯
 ৫ মণ (২০০ কেজি)
 × ৳১,২০০.০০ = ৳৬,০০০.০০
- - - - - - - - - - - - -
 মোট          ৳৬,০০০.০০
 নগদ পেলাম      ৳৪,০০০.০০
 এই মেমোতে বাকি ৳২,০০০.০০
- - - - - - - - - - - - -
 আপনার মোট বাকি ৳২,০০০.০০
   কেনার জন্য ধন্যবাদ
    হিসাবডালি দিয়ে তৈরি
```

AC-M12.04-11. Given SL-26-K7Q2-0042, when রহিম picks the narrow layout on PG-A42 and shares, then a single PNG 576 pixels wide is handed to the share sheet with the same figures as the A5 memo (৳৬,০০০.০০, ৳৪,০০০.০০, ৳২,০০০.০০), and the PDF option is not offered for this layout.

### 6.17 IDs added in this section

All are [PROPOSED] until approved in the §12 Approval register (Part 6c).

| Series | IDs | What |
|---|---|---|
| FR-M23.06 | -16 to -18 | Sort parameter; export file names; report file frame |
| BR-M23.06 | -09 to -12 | Sort orders; report PDF frame; roles per report; display formats |
| AC-M23.06 | -10 to -14 | Paging, sort refusal, PDF, CSV, storyline reconciliation |
| MSG-M23.06 | -14 to -18 | Report file frame labels |
| AC-M23.03 | -11 | Two-decimal card amounts |
| FR-M06.04 | -17 | RPT-13 export endpoint |
| FR-M12.04 | -15 to -21 | Templates, one memo endpoint, frame, narrow layout switch, rate display, payment words, narrow layout rules |
| BR-M12.04 | -06 to -11 | Sales memo fields and mock-ups, receipt, return receipt, variants |
| AC-M12.04 | -06 to -11 | Sale memo, discount, no-memo type, purchase memo through the endpoint, offline receipt, narrow layout |
| MSG-M12.04 | -14 to -38 | Voucher document labels |
| FR-M11.01 | -19 to -22 | Purchase documents, keys, payable line, what is never printed |
| BR-M11.01 | -10 to -13 | Purchase document fields and mock-ups |
| AC-M11.01 | -10 to -13 | Purchase memo, discount, Viewer refused, offline |
| MSG-M11.01 | -16 to -29 | Purchase document labels |
| BR-M10.02 | -07, -08 | Statement fields and mock-up |
| AC-M10.02 | -07, -08 | Statement content, hidden loan lines |
| MSG-M10.02 | -12 to -19 | Statement labels |
| FR-M07.03 | -16 to -21 | Wage slip endpoint, keys, period, content, offline, never printed |
| BR-M07.03 | -09 to -12 | Wage slip formulas, fields, two mock-ups |
| AC-M07.03 | -10 to -14 | Wage slips of কালাম and জলিল, refusal, offline, span |
| MSG-M07.03 | -17 to -43 | Wage slip labels |
| BR-M23.01 | -07 to -09 | Summary sheet layout and two mock-ups |
| AC-M23.01 | -08, -09 | Summary sheets |
| MSG-M23.01 | -10 | Dates line |

---

## 7. Notifications

This section is the complete R1 notification catalogue. For every notification ID reserved in Parts 2a to 5b (NTF-01 to NTF-37, including every "NTF-xx (scope)" row of the parts' "Notification IDs reserved" tables) and for the one new placeholder NTF-38, it fixes the event, channel, recipients, timing, the final Bangla and English templates with their variables, the SMS length, the cost owner, the opt-out group, retry and dedupe. These texts are version 1 of the `notification_templates` seed; they replace the seed samples of BR-M22.03-04 and the sample texts quoted in earlier parts. Content admins may publish later versions on PG-D14 within the checks of M22.03.

The engine is specified in M22.01 (SMS and OTP gateway, Part 2b), M22.02 (push and in-app, Part 3a) and M22.03 (templates and preferences, Part 3a). This section does not repeat their APIs, tables or screens; it adds the rules that apply across all notifications (§7.2) and the catalogue (§7.4 to §7.7).

### 7.1 How to read this section

| Term | Meaning |
|---|---|
| `{app}` | The approved product name. Render `app.name_bn` (হিসাবডালি) for Bangla and `app.name_en` (HisabDali) for English. Each default has 9 characters. Settings allow at most 10 [PROPOSED], which the worst-case SMS table uses. |
| Channel | `sms` (M22.01), `push` (M22.02, FCM data message, lock-screen text only), `in_app` (M22.02 inbox row, full text). "Device-raised" means the phone itself creates the inbox item and an Android notification, because only the phone knows the event (FR-NTF-20). There is no e-mail in R1; e-mail arrives with M34.02 (R2). |
| Admin in-app | An `in_app` row for a platform admin, shown in the admin panel. The admin panel has no inbox page yet (OI-157); until it is decided, PG-D24 [PROPOSED, OI-157] is assumed. |
| Audience by permission | Active members of the business whose role holds the key, resolved when the notification is sent (FR-M22.02-03). |
| Lock-safe | A variable that a `push` template may use (BR-M22.02-06): counts, percentages and `{app}` only. Never an amount, quantity, person's name, mobile number or business name (FR-M22.02-04). |
| T1, T2 | Truncatable SMS variables in list order: T1 is shortened first (BR-M22.01-03). |
| Urgent | Bypasses push quiet hours and the daily push limit (BR-M22.02-04, -05). |
| Group | The opt-out group of M22.03. `security` cannot be switched off; `in_app` can never be switched off. |
| Dedupe subject | The middle part of `dedupe_key` = `{ntf}:{dedupe_subject}:{user_id}:{channel}` (BR-M22.02-03). Subjects not fixed by an earlier part are [PROPOSED]. |
| Cost owner | Who pays for the message. In R1 the platform pays for every SMS and push (BR-M22.01-07); nothing is posted to any business ledger. |
| Template text | `·` in a seed sample separated title and body; below, the title and body are given in separate columns. Numbers in Bangla texts use Bangla digits; the OTP code stays ASCII (BR-M22.01-04). |

### 7.2 Rules that apply to every notification

FR-NTF-01. Every notification shall carry exactly one NTF ID from §7.4. A unit test shall fail the build when a catalogue entry has no active Bangla template for each of its channels, or when an active template key belongs to no catalogue entry.

FR-NTF-02. The system shall send SMS only for NTF-01, NTF-02, NTF-03, NTF-07, NTF-13, NTF-30, NTF-31, NTF-33 and NTF-34. `SmsSender::send()` shall refuse any other template key with a logged error and NTF-09 (kind `template_refused`) [PROPOSED]. This replaces the wording of FR-M22.03-09 ("only security messages and invites"), which left out the admin SMS of NTF-30, NTF-31 and NTF-34 (see the corrections).

FR-NTF-03. NTF-01 shall use traffic class `otp`; every other SMS shall use `transactional` (M22.01).

FR-NTF-04. The locale of a notification shall be the recipient user's `locale`. For an SMS with no user account behind the number, it shall be the `Accept-Language` of the request that caused it (every OTP, including the guardian code requested from the minor's app; §3.0 required app headers), and otherwise `bn` (staff invite to a new number, guardian breach notice).

FR-NTF-05. The renderer shall format variables by locale as in BR-M22.03-01: Bangla digits in Bangla texts, ASCII digits in English texts, dates DD/MM/YYYY, date and time "DD/MM/YYYY HH:MM" (24-hour, Asia/Dhaka), amounts with digit grouping and two decimals but without ৳ ("১২,৫০০.৫০"); the template writes "৳" before `{amount}` or `{total}`, so the sign is never doubled. The OTP code, the SMS auto-read hash, links and incident references stay ASCII in both locales.

FR-NTF-06. Before rendering an SMS, the system shall clean every variable that holds text typed by a user (`inviter`, `business`, `minor`) [PROPOSED]:
- remove any run of 5 or more digits (Bangla or ASCII), after removing spaces and hyphens between digits;
- remove any token that contains `://`, starts with `www.`, or has a letter, a dot and 2 or more letters with no space between them (a web address);
- collapse spaces and trim.
If a cleaned value is shorter than 2 characters, the SMS shall use the fallback text of that variable from §7.5. Reason: these values reach strangers under the platform's sender ID, so a business name such as "বিকাশ হেল্পলাইন ০১৭১১০০০০০১" must not turn the invite into a phishing message.

FR-NTF-07. A `push` template shall use only lock-safe variables. PG-D14 shall refuse to publish a push template that uses any other variable (MSG-M22.03-03), and a unit test shall render every seeded push template with the longest allowed values and fail if the text exceeds 120 characters.

FR-NTF-08. An in-app body shall not exceed 500 characters after rendering. Variables marked truncatable in §7.6 shall be cut with "…" when the limit would be passed, in list order, keeping at least 10 characters each.

FR-NTF-09. The audience shall be resolved when the job runs, not when the event happened (FR-M22.02-03). The only exceptions are NTF-05 (removed from a business), which goes to the named removed user, and NTF-07 completion, which goes to the number held in the encrypted job.

FR-NTF-10. A notification of a module that is switched off for the business at send time shall not be sent; nothing is sent later when the module is switched on again (as FR-M41.03-11).

FR-NTF-11. Platform admin notifications (NTF-08, NTF-09, NTF-10, NTF-29, NTF-30, NTF-31, NTF-34, NTF-37) shall be written with `business_id` NULL and shall never be shown in the mobile app or the web business panel. Their bodies shall carry IDs, counts, percentages and names of jobs, rules, providers or modules only, never a person's name, mobile number or a business's amount. This includes NTF-10 kind `report_reconcile`, whose figures stay in the audit event (FR-NTF-19).

FR-NTF-12. Every notification shall be written as a `notifications` row before it is sent. An SMS row stores the rendered body with any OTP code replaced by "••••••", the recipient hash and last 4 digits (M22.01). Rows are kept 1 year [PROPOSED, Part 1].

FR-NTF-13. Sending shall be idempotent: a second attempt to create a row with an existing `dedupe_key` shall create nothing and send nothing (FR-M22.02-06).

FR-NTF-14. In environments other than production, SMS shall follow `sms.mode = log` and pushes shall go only to the devices of `notifications.test_recipients` [PROPOSED]; in-app rows are written as in production.

FR-NTF-15. A template edit on PG-D14 shall not change the NTF ID, channel, group, urgency, audience or timing of a notification; those live in the catalogue and change only by a release.

**Retry and failure, per channel** (from M22.01 and M22.02; nothing new except where marked)

| Channel | First try | Retries | Gives up | On final failure |
|---|---|---|---|---|
| SMS, class `otp` | At once, queue `sms-otp`, provider timeout 8 s | One resend through `sms.secondary_provider` after `sms.otp_failover_after_seconds` (10 s) without a `sent` result | 30 s after the request; a later code supersedes it | Row `failed`; the user can request a new code after 60 s (BR-M01.01-02); circuit breaker and NTF-09 (BR-M22.01-05) |
| SMS, class `transactional` | At once, queue `sms` | After 1, 5 and 15 minutes (`sms.retry_minutes`); none for an invalid number | After the third retry | Row `failed`; shown on PG-D19; for NTF-33 the subject becomes `failed` (M26.08); for NTF-30/31/34 the in-app row still exists |
| Push | At once, or `scheduled_for` the end of quiet hours | After 1, 5 and 15 minutes; a token reported `UNREGISTERED` or `INVALID_ARGUMENT` is cleared, not retried | After the third retry; FCM keeps the message 24 hours (TTL) | Row `failed`; the in-app row is unaffected; the phone sees it at the next inbox fetch |
| In-app | Written by the `notify` job | The job is retried 3 times after 10 s, 60 s and 300 s [PROPOSED]; the dedupe key makes a retry safe | After the third retry | The failed job is logged and counted in `jobs.failed` (NTF-10, M26.03) |

**Daily SMS cap and cost.** Every SMS counts its segments against `sms.daily_cap_segments` (2,000 per Dhaka day [ASSUMPTION — OI-27]); OTPs also count against `otp.daily_sms_cap` (1,000). At 80% and 100% NTF-09 (all SMS) or NTF-08 (OTP) is raised. At 100% an OTP request returns `RATE_LIMITED` and a transactional SMS is stored as `failed` with reason `daily_cap` until 00:00 Asia/Dhaka (BR-M22.01-06). A breach notice wave that does not fit follows MSG-M26.08-15 (M26.08).

BR-NTF-01. Exception to the cap [PROPOSED]: the SMS of NTF-30 and NTF-31 (critical and resolved) and of NTF-34 shall be counted against `sms.daily_cap_segments` but never refused by it. They are already limited by `monitor.sms_max_per_hour` (6 per person per hour) and by the 1 to 4 people of `monitor.oncall_admin_ids` plus the Super admins, so the worst case is bounded. Reason: a cap reached by an OTP flood must not also silence the night-time alert about that flood or about an outage.

BR-NTF-02. Cost: the SMS cost of each row is segments × `sms.cost_per_segment_bdt` at sending time (FR-M22.01-14); the price is empty until the contract exists (OI-27), and no price is assumed anywhere in this SRS. Push and in-app have no per-message charge to the platform in R1 [UNVERIFIED for push: confirm with the push provider's terms, INT-02]. Business-paid SMS and SMS credit arrive in R2 (M22.06, M32.07, gate G6). **Changed by Part 7 (v0.4):** business-paid SMS (M22.06, M22.07) and SMS packs (M24.12, M32.08) move to R1; only SMS credit on account (M32.07) stays R2.

**Delivery before M22.02 exists (MS1).** Push, the in-app inbox (PG-A65) and `Notifier` arrive with M22.02 in MS2, while NTF-03 (push part), NTF-04 to NTF-08 and NTF-10 to NTF-12 are raised by MS1 features. How MS1 delivers them is open (OI-156). The catalogue below states the final behaviour; the MS1 behaviour follows the OI-156 decision.

### 7.3 Groups, urgency and opt-out

| Group | NTF IDs | Can the user switch push off? | Quiet hours and daily push limit | Notes |
|---|---|---|---|---|
| `security` | NTF-01, NTF-02 [PROPOSED], NTF-03, NTF-07, NTF-13, NTF-33 | No | Not applied (urgent) | SMS in this group always goes; NTF-02 is placed here because it is an SMS to a person who has no account and no preferences yet |
| `reminders` | NTF-14, NTF-18, NTF-19, NTF-20, NTF-25, NTF-26 | Yes, per business or for all businesses | Applied | The 07:00 reminder time equals the end of quiet hours (OI-68) |
| `stock` | NTF-15, NTF-21, NTF-22 | Yes | Applied | — |
| `team` | NTF-04, NTF-05, NTF-24 [PROPOSED] | Yes | Applied | NTF-24 had no group (correction) |
| `system` | NTF-06, NTF-11, NTF-12, NTF-16, NTF-17, NTF-23 [PROPOSED], NTF-27, NTF-28, NTF-32, NTF-35, NTF-36, NTF-38 | Yes | Applied, except to the urgent IDs of BR-NTF-03 | NTF-23 used group `account`, which is not in the group CHECK (correction) |
| (admin) | NTF-08, NTF-09, NTF-10, NTF-29, NTF-30, NTF-31, NTF-34, NTF-37 | Not applicable: admin panel only, plus SMS for NTF-13, NTF-30, NTF-31 and NTF-34 | Not applicable | Admins cannot switch these off; the audience is set by permission (FR-NTF-11) |

BR-NTF-03. Urgent IDs [PROPOSED where not already in BR-M22.02-04]: NTF-03, NTF-05 (removed), NTF-07, NTF-11, NTF-12 (when agreement is needed), NTF-33 and NTF-35. Every other push is non-urgent.

BR-NTF-04. Preference resolution is that of M22.03: the user's row for (business, group, channel), else the user's all-business row, else on. A preference never stops an `in_app` row, and never stops a `security` notification on any channel.

FR-NTF-16. When an SMS text would otherwise be GSM-7, the renderer shall replace characters outside the GSM 03.38 tables with plain equivalents before counting: "—" and "–" become "-", curly quotes become straight quotes, and the truncation mark "…" becomes "...". A Bangla SMS is UCS-2 anyway and keeps "…". Reason: one such character turns a 160-character message into a 70-character one (BR-M22.01-01); MSG-M26.03-02 (English) and the title MSG-M26.03-18 (English) contain "—".

FR-NTF-17. An SMS template that carries the auto-read hash (NTF-01 except the guardian text) shall fit one segment with a 10-character product name, so that Android's SMS Retriever, which reads one message of at most 140 bytes ending with the app hash [UNVERIFIED, OI-46], can read it. PG-D14 shall refuse a new version of such a template that needs 2 segments (MSG-M22.01-05).

### 7.4 Catalogue summary

Milestone = the milestone of the sub-module that raises it (Plan §11). "Admin" = admin panel in-app (FR-NTF-11).

| ID | Event | Raised by | MS | Channels | Recipient | Timing | Group | Urgent | Cost owner |
|---|---|---|---|---|---|---|---|---|---|
| NTF-01 | OTP code; guardian consent code | M01.01, M01.02, M01.05, M01.06, M26.04, M26.07 | MS1 (export code MS4) | SMS | The number being proved; the guardian's number | At once | security | Yes | Platform |
| NTF-02 | Staff invite and its resend | M02.02 | MS1 | SMS (OI-45) | The invited number | At once | security [PROPOSED] | — | Platform |
| NTF-03 | Security alert: password changed or reset; account unlocked by recovery; dormant account opened; mobile change requested, done or cancelled; account review approved or rejected (scope) | M01.02, M01.06 | MS1 | SMS, push, in-app | The account holder (both numbers for a change); the claimant for a review | At once | security | Yes | Platform |
| NTF-04 | Invite accepted or declined; member left | M02.02, M02.03 | MS1 | In-app | Owner | At once | team | No | — |
| NTF-05 | Removed from a business; role changed | M02.03 | MS1 | In-app, push | The member | At once | team | Removed: yes | Platform (push) |
| NTF-06 | Village proposal approved, merged or rejected | M03.07 | MS1 | In-app | The proposer | At once | system | No | — |
| NTF-07 | Account deletion requested, cancelled (scope [PROPOSED]) and completed | M01.05 | MS1 | SMS; in-app to members | The account holder (SMS); active members of the user's own businesses (in-app) | Request and cancel at once; completion when the 03:00 deletion job finishes | security | Yes | Platform |
| NTF-08 | OTP daily cap at 80% and 100%; device-code space at 50% | M01.01 | MS1 | Admin | Holders of `admin.sms.view` (cap); Super and Operations (code space) | At once | (admin) | — | — |
| NTF-09 | SMS daily cap at 80% and 100%; provider down or failover; no fallback; template too long; template refused (FR-NTF-02) | M22.01 | MS1 | Admin | Holders of `admin.sms.view` | At once | (admin) | — | — |
| NTF-10 | Integrity, posting, job and configuration problems (kinds in §7.6) | M04.06 (scope), M07.01, M13.01, M13.07, M13.11, M23.04, M23.06, M24.04, M24.10, M25.07, M26.01, M26.04, M26.06, M26.07, M41.03 | MS1 onward | Admin | Super and Operations unless the kind says otherwise | At once, or when the nightly job finishes | (admin) | — | — |
| NTF-11 | Business suspended or restored | M24.02 | MS1 | In-app, push | Owner and active members | At once | system | Yes | Platform (push) |
| NTF-12 | New policy version needs agreement; non-blocking policy notice (scope) | M26.04, M24.04 | MS1 (notice MS4) | In-app; push only when agreement is needed | Every affected user (BR-M24.04-07) | At publish, in batches of `policy.notify_batch_size` | system | When agreement is needed | Platform (push) |
| NTF-13 | Platform access granted or removed; authenticator reset; fewer than 2 super admins | M24.01 | MS1 | SMS | The admin concerned; the remaining super admin | At once | security | Yes | Platform |
| NTF-14 | Task or personal reminder due; task missed | M41.03, M22.02 | MS2 | In-app per occurrence; push per business and day | `reminder_audience` of the schedule type | 07:00 (`push.reminder_time`) | reminders | No | Platform (push) |
| NTF-15 | Stock went short after sync; a count was recomputed | M09.02 | MS2 | In-app, push | Holders of `core.inventory.movement.create` | When the op is applied | stock | No | Platform (push) |
| NTF-16 | Entries stuck on a server error, or rejected; changes waiting to be matched (scope) | M25.02, M25.04 | MS2 (conflicts MS3) | Device-raised in-app and phone notification (FR-NTF-20) | The user of the phone that made them | When stuck or rejected; conflicts after 72 hours, then every 72 hours | system | No | — |
| NTF-17 | Photo or file not uploaded after 7 days; business storage at 80% and 100% | M25.02, M34.01 | MS2 | Upload: device-raised (FR-NTF-20); storage: in-app and push | The maker; the Owner for storage | Upload: 7 days after the first try; storage: at the crossing | system | No | Platform (storage push) |
| NTF-18 | Payment due: lease rent; loan or দাদন instalment to pay (scope) | M41.03, M05.03, M13.05 | MS2 (loans MS3) | In-app with amount; push count only | Holders of `agri.farm.lease.view` (lease); of `core.ledger.loan.create` (loans) | 07:00 from `remind_before_days` to the due date | reminders | No | Platform (push) |
| NTF-19 | Lease ending, and lease ended without renewal or return | M05.03 | MS2 | In-app, push | Holders of `agri.farm.lease.view` | 07:00 | reminders | No | Platform (push) |
| NTF-20 | Pay day: wages still owed | M07.02 (MS3 total from M07.03) | MS2 | In-app with total; push without amount | Holders of `agri.labor.wage.pay` | 07:00 on the pay weekday | reminders | No | Platform (push) |
| NTF-21 | Lot expiring or expired with stock left | M09.03 | MS3 | In-app, push | Holders of `core.inventory.movement.create` | Daily stock check 07:00 | stock | No | Platform (push) |
| NTF-22 | Item fell to or below its low-stock level | M09.04 | MS3 | In-app, push | Holders of `core.inventory.movement.create` | When the movement is applied, or the 07:00 check | stock | No | Platform (push) |
| NTF-23 | Party link request; link accepted | M10.03 | MS3 | In-app and push to the user; in-app to the requester | The user whose verified number matches; the requester | At once | system [PROPOSED] | No | Platform (push) |
| NTF-24 | Reversal approval asked; approved or rejected | M13.12 | MS3 | In-app, push | Owner (asked); the requester (answer) | At once | team [PROPOSED] | No | Platform (push) |
| NTF-25 | Weekly dues summary | M13.04 | MS3 | In-app with totals; push without amounts | Holders of `core.ledger.dues.view` | `dues_summary_weekday` at `dues.summary_hour` (08:00) | reminders | No | Platform (push) |
| NTF-26 | Loan instalment to collect is due | M13.05, M41.03 | MS3 | In-app with party and amount; push count only | Holders of `core.ledger.loan.create` | 07:00 from `remind_before_days` to the due date | reminders | No | Platform (push) |
| NTF-27 | Pilot module offered; pilot module ended | M24.10 | MS4 | In-app, push | Owner | At once | system | No | Platform (push) |
| NTF-28 | Feedback answered | M01.07 | MS4 | In-app, push | The sender | At once | system | No | Platform (push) |
| NTF-29 | Policy version sent for approval | M24.04 | MS4 | Admin | Every Super admin except the submitter | At once | (admin) | — | — |
| NTF-30 | System alert raised, critical, repeated or resolved | M26.03 | MS4 | Admin; SMS to on-call for critical and its recovery | Holders of `admin.monitoring.view` (Finance and Super for `ai.cost_daily`); `monitor.oncall_admin_ids` | Within 2 minutes; repeat every `monitor.critical_repeat_minutes` | (admin) | — | Platform (SMS) |
| NTF-31 | Backup problem | M26.02 | MS4 | Admin; SMS to on-call when critical | Holders of `admin.backup.view`; on-call | At the `backup.check` run or test result | (admin) | — | Platform (SMS) |
| NTF-32 | Data export ready or failed (also the audit-log export, scope) | M26.07, M02.05 | MS4 | In-app, push | The requester | When the job ends | system | No | Platform (push) |
| NTF-33 | Breach notice | M26.08 | MS4 | In-app pinned, push, SMS | Affected users; Owners about their parties; guardians of minors | In waves after Super approval | security | Yes | Platform |
| NTF-34 | Incident opened, raised, deadline reminders, reopened | M26.08 | MS4 | Admin; SMS when opened and when high or critical | Holders of `admin.breach.view`; SMS to every Super admin and the on-call admins | At once; reminders at 50%, 75%, 90% of the deadline | (admin) | — | Platform (SMS) |
| NTF-35 | After a production restore, server-side changes may be missing | M26.02 | MS4 | In-app, push | Owners of affected businesses | After service is back | system | Yes [PROPOSED] | Platform (push) |
| NTF-36 | Monthly AI limit at 80% and 100% | M36.07 | MS4 | In-app, push | Holders of `ai.assistant.usage.view_members` | At the crossing, once per business-month | system | No | Platform (push) |
| NTF-37 | AI provider, masking, price, budget and quality alerts | M36.01, M36.07, M36.08 | MS4 | Admin | Super and Rollout (provider, masking, quality, review); Super and Finance (price, cost, budget) | At once, or after the nightly quality job | (admin) | — | — |
| NTF-38 | Offline entry posted after the lock date (posted late) | M13.11 (BR-POST-08) | MS1 (MS3 with lock date use) | In-app | Owner | When the op is applied | system | No | — |

### 7.5 SMS templates and their length

The table gives every R1 SMS template, final. "Fixed" counts the characters without variables. "Worst case" fills every variable with its longest value and then truncates as M22.01 does (T1 first, at least 10 characters plus "…"). Encoding and segment rules are those of BR-M22.01-01 and -02: GSM-7 160, or 153 per part; UCS-2 70, or 67 per part (2 segments = 134 characters, 3 = 201). Assumed longest values: `{app}` 10; `{code}` 6; `{minutes}` and `{days}` 2; `{hash}` 11; `{date}` 10; `{when}` 16 ("১২/১২/২০২৬ ১০:০০"); `{link}` 25; `{inviter}` 30 and `{business}` 30 (each first cut to 30, BR-M02.02-03); `{minor}` 100; `{roles}` 80; `{title}` 60; `{duration}` 18 ("১০০ ঘণ্টা ৫৯ মিনিট"); `{support_phone}` 11; `{ref}` 12; `{severity}` 8. In the notes, "cut to N" is the variable's length after truncation including the mark: N − 1 characters plus "…" (BR-M22.01-03 uses the same rule).

An English template is GSM-7 only while every variable is Latin. A Bangla name in an English SMS makes it UCS-2; the column "Bangla names" gives that case.

| Template key | NTF | Locale | Text | Variables (max, T order) | Fixed | Worst case | Bangla names | Max segments |
|---|---|---|---|---|---|---|---|---|
| `otp.code` | NTF-01 | bn | {app} কোড: {code}। {minutes} মিনিট বৈধ। কাউকে বলবেন না। {hash} | app, code, minutes, hash | 36 | 65, UCS-2, 1 | — | 1 |
| `otp.code` | NTF-01 | en | {app} code: {code}. Valid {minutes} min. Do not share it. {hash} | same | 38 | 67, GSM-7, 1 | — | 1 |
| `otp.code_change_mobile` | NTF-01 | bn | {app}: নম্বর বদলের কোড {code}। কাউকে বলবেন না। {hash} | app, code, hash | 36 | 63, UCS-2, 1 | — | 1 |
| `otp.code_change_mobile` | NTF-01 | en | {app}: code to change your number {code}. Do not share it. {hash} | same | 48 | 75, GSM-7, 1 | — | 1 |
| `otp.code_delete` | NTF-01 | bn | {app}: অ্যাকাউন্ট মোছার কোড {code}। কাউকে বলবেন না। {hash} | app, code, hash | 41 | 68, UCS-2, 1 | — | 1 |
| `otp.code_delete` | NTF-01 | en | {app}: code to DELETE your account {code}. Do not share it. {hash} | same | 49 | 76, GSM-7, 1 | — | 1 |
| `otp.code_export` | NTF-01 | bn | {app}: সব তথ্য নামানোর কোড {code}। কাউকে বলবেন না। {hash} | app, code, hash | 40 | 67, UCS-2, 1 | — | 1 |
| `otp.code_export` | NTF-01 | en | {app}: code to download all your data {code}. Do not share it. {hash} | same | 52 | 79, GSM-7, 1 | — | 1 |
| `otp.guardian` | NTF-01 | bn | {app}: {minor} আপনার অনুমতি নিয়ে অ্যাকাউন্ট খুলতে চায়। রাজি থাকলে {minutes} মিনিটের মধ্যে কোডটি তাকে দিন: {code} | app, minor (T1), minutes, code | 87 | 134, UCS-2, 2 (minor cut to 29) | — | 2 |
| `otp.guardian` | NTF-01 | en | {app}: {minor} wants to open an account with your permission. If you agree, give them this code within {minutes} min: {code} | same | 97 | 215, GSM-7, 2 | 134, UCS-2, 2 (minor cut to 19) | 2 |
| `business.invite` | NTF-02 | bn | {inviter} আপনাকে "{business}"-এ যোগ দিতে বলেছেন। অ্যাপ নামিয়ে এই নম্বরে লগইন করুন: {link} | business (T1), inviter (T2), link | 65 | 134, UCS-2, 2 (business cut to 14) | — | 2 |
| `business.invite` | NTF-02 | en | {inviter} invited you to join "{business}". Install the app and log in with this number: {link} | same | 70 | 155, GSM-7, 1 | 134, UCS-2, 2 (business 11, inviter 28) | 2 |
| `business.invite_nolink` | NTF-02 | bn | {inviter} আপনাকে "{business}"-এ যোগ দিতে বলেছেন। Play Store-এ {app} খুঁজে নামিয়ে এই নম্বরে লগইন করুন। | business (T1), inviter (T2), app | 78 | 134, UCS-2, 2 (business cut to 16) | — | 2 |
| `business.invite_nolink` | NTF-02 | en | {inviter} invited you to join "{business}". Find {app} on Play Store, install it and log in with this number. | same | 85 | 155, GSM-7, 1 | 134, UCS-2, 2 (business 11, inviter 28) | 2 |
| `security.password_changed` | NTF-03 | bn | {app}: আপনার পাসওয়ার্ড বদলানো হয়েছে। আপনি না করে থাকলে এখনই অ্যাপে "পাসওয়ার্ড ভুলে গেছি" দিয়ে নতুন পাসওয়ার্ড দিন। | app | 113 | 123, UCS-2, 2 | — | 2 |
| `security.password_changed` | NTF-03 | en | {app}: your password was changed. If this was not you, use "Forgot password" in the app now to set a new one. | app | 104 | 114, GSM-7, 1 | — | 2 |
| `security.mobile_change_pending` | NTF-03 | bn | {app}: আপনার অ্যাকাউন্টের মোবাইল নম্বর {when}-এ বদলে যাবে। আপনি না চাইলে এর আগে অ্যাপ খুলে বাতিল করুন। | app, when | 91 | 117, UCS-2, 2 | — | 2 |
| `security.mobile_change_pending` | NTF-03 | en | {app}: the mobile number of your account will change on {when}. If this was not you, open the app and cancel it before then. | app, when | 113 | 139, GSM-7, 1 | — | 2 |
| `security.mobile_changed` | NTF-03 | bn | {app}: আপনার অ্যাকাউন্টের মোবাইল নম্বর বদলানো হয়েছে। আপনি না করে থাকলে অ্যাপের লগইন পাতায় "সাহায্য চাই" চাপুন। | app | 107 | 117, UCS-2, 2 | — | 2 |
| `security.mobile_changed` | NTF-03 | en | {app}: the mobile number of your account was changed. If this was not you, tap "Get help" on the login page of the app. | app | 114 | 124, GSM-7, 1 | — | 2 |
| `security.mobile_change_cancelled` | NTF-03 | bn | {app}: মোবাইল নম্বর বদলের অনুরোধ বাতিল হয়েছে। অ্যাকাউন্ট আগের নম্বরেই আছে। | app | 70 | 80, UCS-2, 2 | — | 2 |
| `security.mobile_change_cancelled` | NTF-03 | en | {app}: the request to change your mobile number was cancelled. The account stays on this number. | app | 91 | 101, GSM-7, 1 | — | 2 |
| `security.dormant_reopened` | NTF-03 | bn | {app}: অনেকদিন পর আপনার অ্যাকাউন্টে লগইন হয়েছে। আপনি না করে থাকলে এখনই পাসওয়ার্ড বদলান। | app | 84 | 94, UCS-2, 2 | — | 2 |
| `security.dormant_reopened` | NTF-03 | en | {app}: your account was signed in to after a long time. If this was not you, change your password now. | app | 97 | 107, GSM-7, 1 | — | 2 |
| `security.recovery_approved` | NTF-03 | bn | {app}: আপনার অনুরোধ অনুমোদিত হয়েছে। {days} দিনের মধ্যে অ্যাপে নতুন পাসওয়ার্ড দিন। | app, days | 72 | 84, UCS-2, 2 | — | 2 |
| `security.recovery_approved` | NTF-03 | en | {app}: your request was approved. Set a new password in the app within {days} days. | app, days | 72 | 84, GSM-7, 1 | — | 2 |
| `security.release_approved` | NTF-03 | bn | {app}: এই নম্বর আগের অ্যাকাউন্ট থেকে ছাড়ানো হয়েছে। এখন এই নম্বরে নতুন অ্যাকাউন্ট খুলতে পারবেন। | app | 91 | 101, UCS-2, 2 | — | 2 |
| `security.release_approved` | NTF-03 | en | {app}: this number has been released from the old account. You can now open a new account with it. | app | 93 | 103, GSM-7, 1 | — | 2 |
| `security.request_rejected` | NTF-03 | bn | {app}: আপনার অনুরোধ যাচাইয়ে মেলেনি, তাই গ্রহণ করা যায়নি। | app | 53 | 63, UCS-2, 1 | — | 2 |
| `security.request_rejected` | NTF-03 | en | {app}: your request could not be verified, so it was not accepted. | app | 61 | 71, GSM-7, 1 | — | 2 |
| `account.deletion_requested` | NTF-07 | bn | {app}: আপনার অ্যাকাউন্ট {date}-এ মুছে যাবে। আপনি না চাইলে এর আগে অ্যাপে "বাতিল করুন" চাপুন। | app, date | 80 | 100, UCS-2, 2 | — | 2 |
| `account.deletion_requested` | NTF-07 | en | {app}: your account will be deleted on {date}. If you did not ask for this, tap "Cancel" in the app before then. | app, date | 101 | 121, GSM-7, 1 | — | 2 |
| `account.deletion_completed` | NTF-07 | bn | {app}: আপনার অ্যাকাউন্ট মুছে ফেলা হয়েছে। আইনে রাখতে হয় এমন হিসাব নাম ও নম্বর ছাড়া রাখা হয়েছে। | app | 92 | 102, UCS-2, 2 | — | 2 |
| `account.deletion_completed` | NTF-07 | en | {app}: your account has been deleted. Records the law requires are kept without your name or number. | app | 95 | 105, GSM-7, 1 | — | 2 |
| `admin.access_granted` | NTF-13 | bn | {app}: আপনাকে অ্যাডমিন প্যানেলের দায়িত্ব দেওয়া হয়েছে ({roles})। আপনি না জানলে এখনই সুপার অ্যাডমিনকে জানান। | app, roles (T1) | 97 | 134, UCS-2, 2 (roles cut to 27) | — | 2 |
| `admin.access_granted` | NTF-13 | en | {app}: you have been given admin panel roles ({roles}). If you did not expect this, tell a super admin now. | same | 95 | 185, GSM-7, 2 | — | 2 |
| `admin.access_removed` | NTF-13 | bn | {app}: অ্যাডমিন প্যানেলে আপনার প্রবেশাধিকার তুলে নেওয়া হয়েছে। | app | 58 | 68, UCS-2, 1 | — | 2 |
| `admin.access_removed` | NTF-13 | en | {app}: your access to the admin panel has been removed. | app | 50 | 60, GSM-7, 1 | — | 2 |
| `admin.mfa_reset` | NTF-13 | bn | {app}: আপনার অ্যাডমিন যাচাই অ্যাপ নতুন করে যুক্ত করতে হবে। আপনি না চাইলে এখনই সুপার অ্যাডমিনকে জানান। | app | 96 | 106, UCS-2, 2 | — | 2 |
| `admin.mfa_reset` | NTF-13 | en | {app}: your admin authenticator was reset and must be set up again. If you did not ask for this, tell a super admin now. | app | 115 | 125, GSM-7, 1 | — | 2 |
| `admin.last_super` | NTF-13 | bn | {app}: এখন মাত্র ১ জন সুপার অ্যাডমিন আছেন। আজই আরেকজন যোগ করুন। | app | 58 | 68, UCS-2, 1 | — | 2 |
| `admin.last_super` | NTF-13 | en | {app}: only 1 super admin is left. Add another one today. | app | 52 | 62, GSM-7, 1 | — | 2 |
| `security.alert_critical` (MSG-M26.03-01) | NTF-30, NTF-31 | bn | {app} সতর্কতা (জরুরি): {title}, {duration} ধরে | app, title (T1), duration | 24 | 112, UCS-2, 2 | — | 2 |
| `security.alert_critical` | NTF-30, NTF-31 | en | {app} alert (critical): {title}, for {duration} | same | 25 | 113, GSM-7, 1 | — | 2 |
| `security.alert_resolved` (MSG-M26.03-02) | NTF-30, NTF-31 | bn | {app}: ঠিক হয়েছে — {title} | app, title (T1) | 15 | 85, UCS-2, 2 | — | 2 |
| `security.alert_resolved` | NTF-30, NTF-31 | en | {app}: resolved - {title} | same | 13 | 83, GSM-7, 1 | — | 2 |
| `security.breach_notice` (MSG-M26.08-10) | NTF-33 | bn | {app}: আপনার তথ্য নিয়ে একটি নিরাপত্তা ঘটনা ঘটেছে। অ্যাপ খুলে বিস্তারিত দেখুন বা {support_phone}-এ ফোন করুন। কেউ কোড চাইলে দেবেন না। | app, support_phone | 112 | 133, UCS-2, 2 | — | 2 |
| `security.breach_notice` | NTF-33 | en | {app}: a security incident affected your data. Open the app for details or call {support_phone}. Never share a code with anyone. | same | 108 | 129, GSM-7, 1 | — | 2 |
| `security.breach_notice_guardian` | NTF-33 | bn | {app}: আপনার পরিবারের {minor}-এর অ্যাকাউন্টের তথ্য নিয়ে একটি নিরাপত্তা ঘটনা ঘটেছে। জানতে {support_phone}-এ ফোন করুন। | app, minor (T1), support_phone | 90 | 134, UCS-2, 2 (minor cut to 23) | — | 2 |
| `security.breach_notice_guardian` | NTF-33 | en | {app}: a security incident affected the account data of {minor} in your family. Call {support_phone} to know more. | same | 87 | 208, GSM-7, 2 | 134, UCS-2, 2 (minor cut to 26) | 2 |
| `security.breach_admin` (MSG-M26.08-02) | NTF-34 | bn | {app} জরুরি: ডেটা লঙ্ঘন {ref}, মাত্রা {severity}। অ্যাডমিন প্যানেল দেখুন। | app, ref, severity | 53 | 83, UCS-2, 2 | — | 2 |
| `security.breach_admin` | NTF-34 | en | {app} urgent: data breach {ref}, severity {severity}. Check the admin panel. | same | 56 | 86, GSM-7, 1 | — | 2 |

Worked examples with the approved names (হিসাবডালি and HisabDali, 9 characters each) and sample data from Part 4a:

| Template | Rendered (sample) | Characters | Encoding | Segments |
|---|---|---|---|---|
| `otp.code` bn | হিসাবডালি কোড: 482915। ৫ মিনিট বৈধ। কাউকে বলবেন না। FA+9qCX9VSu | 63 | UCS-2 | 1 (matches AC-M22.01-01) |
| `otp.code` en | HisabDali code: 482915. Valid 5 min. Do not share it. FA+9qCX9VSu | 65 | GSM-7 | 1 |
| `otp.guardian` bn | হিসাবডালি: তানভীর আপনার অনুমতি নিয়ে অ্যাকাউন্ট খুলতে চায়। রাজি থাকলে ৫ মিনিটের মধ্যে কোডটি তাকে দিন: 482915 | 109 | UCS-2 | 2 |
| `business.invite` bn | রহিম উদ্দিন আপনাকে "রহিম খামার"-এ যোগ দিতে বলেছেন। অ্যাপ নামিয়ে এই নম্বরে লগইন করুন: {a 25-character link} | 111 | UCS-2 | 2 |
| `business.invite_nolink` bn | রহিম উদ্দিন আপনাকে "রহিম খামার"-এ যোগ দিতে বলেছেন। Play Store-এ হিসাবডালি খুঁজে নামিয়ে এই নম্বরে লগইন করুন। | 108 | UCS-2 | 2 |
| `business.invite` en, Latin names | Rahim Uddin invited you to join "Rahim Khamar". Install the app and log in with this number: {link} | 118 | GSM-7 | 1 |
| `business.invite` en, Bangla names | রহিম উদ্দিন invited you to join "রহিম খামার". Install the app and log in with this number: {link} | 116 | UCS-2 | 2 |
| `security.mobile_change_pending` bn | হিসাবডালি: আপনার অ্যাকাউন্টের মোবাইল নম্বর ১২/১২/২০২৬ ১০:০০-এ বদলে যাবে। আপনি না চাইলে এর আগে অ্যাপ খুলে বাতিল করুন। | 116 | UCS-2 | 2 (request of 09/12/2026 10:00, BR-M01.06-02) |
| `admin.access_granted` bn | হিসাবডালি: আপনাকে অ্যাডমিন প্যানেলের দায়িত্ব দেওয়া হয়েছে (অপারেশন, সাপোর্ট)। আপনি না জানলে এখনই সুপার অ্যাডমিনকে জানান। | 122 | UCS-2 | 2 |
| `security.alert_critical` bn | হিসাবডালি সতর্কতা (জরুরি): API সাড়া দিচ্ছে না, ৩ মিনিট ধরে | 59 | UCS-2 | 1 (the example of M26.03 story, with "ধরে") |
| `security.breach_notice` bn | হিসাবডালি: আপনার তথ্য নিয়ে একটি নিরাপত্তা ঘটনা ঘটেছে। অ্যাপ খুলে বিস্তারিত দেখুন বা ০১৭১১০০০০০৯-এ ফোন করুন। কেউ কোড চাইলে দেবেন না। | 132 | UCS-2 | 2 |

BR-NTF-05. Variable rules for SMS [PROPOSED where new]:

| Variable | Source | Max | Truncatable | Fallback when empty after cleaning (FR-NTF-06) |
|---|---|---|---|---|
| `app` | `app.name_bn` (হিসাবডালি) / `app.name_en` (HisabDali) | 10 | No | — (a setting longer than 10 characters is refused on PG-D03) |
| `code` | The OTP (`otp.length`, 6) | 6 | No | — |
| `minutes` | `otp.ttl_seconds` ÷ 60 (5) | 2 | No | — |
| `hash` | New setting `otp.sms_hash`: the 11-character SMS Retriever hash computed from the package name and the release signing key (OI-46) [PROPOSED] | 11 | No | Omitted with its leading space while the setting is empty |
| `minor` | `users.name` of the minor (M26.04) | 100 | T1 | "আপনার সন্তান" / "your child" |
| `inviter` | `users.name` of the inviter | 30 (first cut) | T2 | "একজন ব্যবসার মালিক" / "A business owner" |
| `business` | `businesses.name` | 30 (first cut, BR-M02.02-03) | T1 | "একটি ব্যবসা" / "a business" |
| `link` | New setting `sms.app_link` (OI-158) | 25 | No | Template `business.invite_nolink` is used when the setting is empty |
| `when` | `account_security_requests.effective_at`, Dhaka time | 16 | No | — |
| `date` | `deletion_requests.effective_at`, Dhaka date | 10 | No | — |
| `days` | `BR-M01.06-03` validity (7) | 2 | No | — |
| `roles` | Labels of the granted platform roles in the recipient's locale, joined by ", " | 80 | T1 | — |
| `title` | The alert title (MSG-M26.03-09 to -20, -23, -24; MSG-M26.02-01, -02, -03, -05, -06, -13) in the recipient's locale | 60 | T1 | — |
| `duration` | Time since the alert was raised: "{n} মিনিট" or "{h} ঘণ্টা {m} মিনিট" / "{n} min" or "{h} h {m} min" | 18 | No | — |
| `support_phone` | `support.phone` (OI-132), rendered as local digits without spaces or "+880" | 11 | No | An NTF-33 SMS wave cannot be approved while `support.phone` is empty or longer than 11 digits [PROPOSED] |
| `ref` | `breach_incidents.reference_no` | 12 | No | — |
| `severity` | Severity label in the recipient's locale | 8 | No | — |

BR-NTF-06. Choice of the OTP template by purpose:

| `otp_requests.purpose` | Template |
|---|---|
| `register`, `recover`, `dormant_unlock`, `invite` | `otp.code` |
| `change_mobile_old`, `change_mobile_new`, `number_release` | `otp.code_change_mobile` |
| `delete_account` | `otp.code_delete` |
| `data_export` | `otp.code_export` |
| `guardian_consent` | `otp.guardian` (no hash: the code is meant to be read out to the minor, not read by the app on the guardian's phone) |

Reason for separate texts: a person tricked into reading out a code is warned by the text itself that the code deletes the account, moves the number or downloads all data.

### 7.6 Notification specifications

Each block gives the trigger, recipients, timing, delivery rules and the push and in-app templates. SMS templates and their lengths are in §7.5 and are not repeated. Every in-app template has a title (2 to 40 characters) and a body (at most 500 characters); every push template is a single line of at most 120 characters with lock-safe variables only. The route is the page the tap opens (§4.3 page IDs); the server sends it as `route` (M22.02).

#### NTF-01 · OTP code

| Item | Specification |
|---|---|
| Raised by | `POST /auth/otp` (M01.01) for every purpose in BR-NTF-06: registration and recovery (M01.01, M01.02), dormant sign-in and number change or release (M01.06), account deletion (M01.05), guardian consent (M26.04, scope of Part 2b), business data export (M26.07, scope added here) |
| Trigger | A request that passes the limits of BR-M01.01-04 and the OTP cap (BR-M01.01-05); a resend after `otp.resend_after_seconds` creates a new `otp_requests` row and supersedes the earlier code |
| Channel | SMS, class `otp`, queue `sms-otp`. No push or in-app: the person may not be signed in, and a code must never appear in an inbox |
| Recipient | The number in the request; for `guardian_consent` the guardian's number |
| Locale | `Accept-Language` of the request (FR-NTF-04); for the guardian code, the language of the minor's app |
| Timing | At once; handed to the provider within 5 seconds at p95 (FR-M22.01-07) |
| Group, opt-out | `security`; cannot be switched off |
| Cost owner | Platform; 1 segment (2 for `otp.guardian`); counts against `otp.daily_sms_cap` and `sms.daily_cap_segments` |
| Retry | Class `otp` (§7.2): one failover resend after 10 s, gives up after 30 s; the job cancels itself if a newer code exists or the code has expired (M22.01 step 7) |
| Dedupe subject | `{otp_request_id}`. For a number with no user, the user part of the key is `m` + the first 16 hex characters of the mobile hash [PROPOSED] |
| Stored body | Code replaced by "••••••" (FR-M22.01-08) |
| Templates | §7.5: `otp.code`, `otp.code_change_mobile`, `otp.code_delete`, `otp.code_export`, `otp.guardian` |

FR-NTF-18. The OTP SMS shall contain no other person's name, except `otp.guardian`, which names the minor so that the guardian knows who asks; this extends BR-M22.01-09 (correction).

#### NTF-02 · Staff invite

| Item | Specification |
|---|---|
| Raised by | Invite created or resent (M02.02, `POST …/invites`, `POST …/invites/{id}/resend`) |
| Trigger | A new invite that passes BR-M02.02-01 (10 per business per day, 3 resends; [PROPOSED, OI-45]). Whether invites go by SMS at all is OI-45; if OI-45 decides "only show them at sign-in", NTF-02 is removed from the catalogue and the invite waits on PG-A70 |
| Channel | SMS, class `transactional` |
| Recipient | The invited number (`to_mobile`) |
| Locale | The locale of the user who holds that number, if any; otherwise `bn` |
| Template | `business.invite` when `sms.app_link` is set; `business.invite_nolink` when it is empty (OI-158) |
| Timing | At once |
| Group, opt-out | `security` [PROPOSED]; SMS is not a user choice in R1 |
| Cost owner | Platform; 2 segments in Bangla |
| Retry | Class `transactional` (§7.2) |
| Dedupe subject | `{invite_id}:{resend_count}` |
| Content rule | Only the inviter's name and the business name, cleaned by FR-NTF-06; no role, no amount (BR-M22.01-09) |

#### NTF-03 · Security alert

| Sub-event | Source | SMS to | Push to | In-app | SMS template |
|---|---|---|---|---|---|
| `password_reset` (OTP recovery, including `locked` → `active`) | M01.02 | The account's number | Every device of the user with a push token except the one that acted | Yes | `security.password_changed` |
| `password_changed` (`PUT /me/password`) | M01.02 | The account's number | As above | Yes | `security.password_changed` |
| `dormant_reopened` (`dormant` → `active`) | M01.02, M01.06 | The account's number | As above | Yes | `security.dormant_reopened` |
| `mobile_change_pending` (path B, 72-hour hold) | M01.06 | The old number | Every signed-in device of the user | Yes, with the "বাতিল করুন" action | `security.mobile_change_pending` |
| `mobile_changed` (path A at once; path B when applied) | M01.06 | Both the old and the new number | Every device except the one that acted | Yes | `security.mobile_changed` |
| `mobile_change_cancelled` | M01.06 | The old number | Every signed-in device | Yes | `security.mobile_change_cancelled` |
| `recovery_approved` (dormant recovery approved, scope) | M01.06 | The number that made the request | — (the claimant is not signed in) | No | `security.recovery_approved` |
| `release_approved` (number release approved, scope) | M01.06 | The number that made the request | — | No | `security.release_approved` |
| `request_rejected` (either review rejected, scope) | M01.06 | The number that made the request | — | No | `security.request_rejected` |

| Item | Specification |
|---|---|
| Timing | At once, after the change commits |
| Group, opt-out | `security`; cannot be switched off; urgent |
| Cost owner | Platform; 1 or 2 segments per SMS (§7.5); `mobile_changed` sends 2 SMS |
| Retry | SMS class `transactional`; push as §7.2 |
| Dedupe subject | `{sub_event}:{audit_event_id}` (the audit event written by the change); for the two SMS of `mobile_changed` the channel part is `sms_old` and `sms_new` [PROPOSED] |
| Route | PG-A60 (security), the cancel action for `mobile_change_pending` |

Push and in-app templates (key `security.account_changed`; the in-app body depends on the sub-event):

| Channel | Locale | Title | Body | Variables |
|---|---|---|---|---|
| push | bn | — | {app}: আপনার অ্যাকাউন্টে নিরাপত্তার একটি পরিবর্তন হয়েছে। অ্যাপ খুলে দেখুন। | app |
| push | en | — | {app}: a security change was made to your account. Open the app to check. | app |
| in_app `password_reset`, `password_changed` | bn | পাসওয়ার্ড বদলানো হয়েছে | {time}-এ আপনার পাসওয়ার্ড বদলানো হয়েছে, আর অন্য সব ফোন থেকে লগআউট করা হয়েছে। আপনি না করে থাকলে এখনই "পাসওয়ার্ড ভুলে গেছি" দিয়ে নতুন পাসওয়ার্ড দিন। | time |
| in_app `password_reset`, `password_changed` | en | Password changed | Your password was changed at {time}, and every other phone was signed out. If this was not you, use "Forgot password" now to set a new one. | time |
| in_app `dormant_reopened` | bn | অনেকদিন পর লগইন | {time}-এ "{device}" থেকে আপনার অ্যাকাউন্টে লগইন হয়েছে। আপনি না করে থাকলে এখনই পাসওয়ার্ড বদলান। | time, device (T1) |
| in_app `dormant_reopened` | en | Sign-in after a long time | Your account was signed in to from "{device}" at {time}. If this was not you, change your password now. | same |
| in_app `mobile_change_pending` | bn | মোবাইল নম্বর বদলের অনুরোধ | {when}-এ অ্যাকাউন্টের নম্বর •••••••{last4} নম্বরে বদলে যাবে। আপনি না চাইলে "বাতিল করুন" চাপুন। | when, last4 |
| in_app `mobile_change_pending` | en | Request to change your number | On {when} the account's number will change to •••••••{last4}. If this was not you, tap "Cancel". | same |
| in_app `mobile_changed` | bn | মোবাইল নম্বর বদলেছে | অ্যাকাউন্টের নম্বর এখন •••••••{last4}। অন্য সব ফোন থেকে লগআউট করা হয়েছে। | last4 |
| in_app `mobile_changed` | en | Mobile number changed | The account's number is now •••••••{last4}. Every other phone was signed out. | last4 |
| in_app `mobile_change_cancelled` | bn | নম্বর বদল বাতিল | মোবাইল নম্বর বদলের অনুরোধ বাতিল হয়েছে। অ্যাকাউন্ট আগের নম্বরেই আছে। | — |
| in_app `mobile_change_cancelled` | en | Number change cancelled | The request to change the mobile number was cancelled. The account stays on the old number. | — |

`{time}` is "DD/MM/YYYY HH:MM" Dhaka time; `{device}` is the device's model name as reported by the app (M01.05), at most 40 characters; `{last4}` is the last 4 digits of the new number.

Conditional sub-event from §9: if OI-165 decides that a sign-in on a new phone is told to the user's other devices, the sub-event `new_device_signin` joins NTF-03 with push (`security.account_changed`) and this in-app text, and no SMS:

| Channel | Locale | Title | Body | Variables |
|---|---|---|---|---|
| in_app `new_device_signin` | bn | নতুন ফোনে লগইন | {time}-এ "{device}" থেকে আপনার অ্যাকাউন্টে লগইন হয়েছে। আপনি না করে থাকলে এখনই পাসওয়ার্ড বদলান এবং নিরাপত্তা পাতা থেকে ফোনটি বের করে দিন। | time, device (T1) |
| in_app `new_device_signin` | en | Sign-in on a new phone | Your account was signed in to from "{device}" at {time}. If this was not you, change your password now and sign that phone out on the Security page. | same |

#### NTF-04 · Invite answered or member left

| Item | Specification |
|---|---|
| Raised by | Invite accepted or declined (M02.02); a member left (M02.03, `active` → `removed` by the member) |
| Channel | In-app only (Part 2a) |
| Recipient | The Owner of the business |
| Timing | At once |
| Group, opt-out | `team`; in-app cannot be switched off |
| Dedupe subject | `{invite_id}:{status}`; `{membership_id}:left:{audit_event_id}` |
| Route | PG-A62 (staff and roles) |

| Key | Locale | Title | Body | Variables |
|---|---|---|---|---|
| `team.invite_accepted` | bn | আমন্ত্রণ গ্রহণ | {name} আমন্ত্রণ গ্রহণ করেছেন। তিনি এখন {business}-এর {role}। | name (T1), business (T2), role |
| `team.invite_accepted` | en | Invite accepted | {name} accepted the invite and is now {role} in {business}. | same |
| `team.invite_declined` | bn | আমন্ত্রণ নেননি | {name} {business}-এর আমন্ত্রণ গ্রহণ করেননি। | name, business |
| `team.invite_declined` | en | Invite declined | {name} declined the invite to {business}. | same |
| `team.member_left` | bn | কর্মী চলে গেছেন | {name} {business} ছেড়ে দিয়েছেন। | name, business |
| `team.member_left` | en | Member left | {name} has left {business}. | same |

#### NTF-05 · Removed from a business, or role changed

| Item | Specification |
|---|---|
| Raised by | The Owner removes a member or changes the member's role (M02.03) |
| Channel | In-app and push |
| Recipient | The member concerned, named directly (FR-NTF-09) |
| Storage | The in-app row of a removal is written with `business_id` NULL, so the removed person still sees it after the business is wiped from the phone (M25.06) [PROPOSED] |
| Timing | At once; removal is urgent, role change is not |
| Group, opt-out | `team` |
| Dedupe subject | `{membership_id}:{event}:{audit_event_id}` |
| Route | Removal: PG-A14 (business switcher); role change: PG-A13 of that business |

| Key | Channel | Locale | Title | Body | Variables |
|---|---|---|---|---|---|
| `team.membership_changed` | push | bn | — | {app}: একটি ব্যবসায় আপনার সদস্যপদ বদলেছে | app |
| `team.membership_changed` | push | en | — | {app}: your membership of a business has changed | app |
| `team.member_removed` | in_app | bn | ব্যবসা থেকে বাদ | {business} থেকে আপনাকে বাদ দেওয়া হয়েছে। এই ব্যবসার তথ্য আপনার ফোন থেকে সরানো হয়েছে। প্রশ্ন থাকলে মালিকের সাথে কথা বলুন। | business |
| `team.member_removed` | in_app | en | Removed from a business | You were removed from {business}. Its data has been removed from your phone. Talk to the owner if you have questions. | business |
| `team.role_changed` | in_app | bn | ভূমিকা বদলেছে | {business}-এ আপনার ভূমিকা এখন {role}। | business, role |
| `team.role_changed` | in_app | en | Role changed | Your role in {business} is now {role}. | same |

#### NTF-06 · Village proposal decided

| Item | Specification |
|---|---|
| Raised by | An admin approves, merges or rejects a proposed village (M03.07, PG-D07) |
| Channel | In-app only |
| Recipient | The user who proposed it |
| Timing | At once |
| Group, opt-out | `system` |
| Dedupe subject | `{location_id}:{status}` |
| Route | The form that used the proposed location when the `subject` is known; otherwise PG-A65 |

| Key | Locale | Title | Body | Variables |
|---|---|---|---|---|
| `location.proposal_approved` | bn | এলাকা অনুমোদিত | আপনার প্রস্তাবিত "{name}" অনুমোদিত হয়েছে (MSG-M03.07-03) | name |
| `location.proposal_approved` | en | Area approved | Your proposed "{name}" has been approved | name |
| `location.proposal_merged` | bn | এলাকা মিলিয়ে দেওয়া হয়েছে | "{name}" এখন "{target}" নামে দেখানো হবে (MSG-M03.07-04) | name, target |
| `location.proposal_merged` | en | Area merged | "{name}" will now be shown as "{target}" | same |
| `location.proposal_rejected` | bn | এলাকা গ্রহণ হয়নি | "{name}" গ্রহণ করা যায়নি: {note}। এলাকাটি আবার বেছে নিন। (MSG-M03.07-05) | name, note (T1) |
| `location.proposal_rejected` | en | Area not accepted | "{name}" was not accepted: {note}. Please choose the area again. | same |

#### NTF-07 · Account deletion

| Sub-event | Source | Channel and recipient | Template |
|---|---|---|---|
| `requested` | M01.05 step 3 | SMS to the account's number; in-app to active members of every business the user owns | SMS `account.deletion_requested`; in-app `account.owner_deletion_requested` |
| `cancelled` (scope [PROPOSED]) | M01.05 cancel | In-app to the same members | `account.owner_deletion_cancelled` |
| `completed` | M01.05 step 7 (03:00 job) | SMS to the number held in the encrypted job, sent before the number is erased | `account.deletion_completed` |

| Item | Specification |
|---|---|
| Timing | At once; completion when the 03:00 deletion job finishes (Part 2a) |
| Group, opt-out | `security`; urgent |
| Cost owner | Platform; 2 SMS per deletion (2 segments each in Bangla) |
| Retry | SMS class `transactional`. For `completed`, the encrypted job is the only place the number still exists; after the last retry the job is deleted with the number |
| Dedupe subject | `{deletion_request_id}:{sub_event}` |
| Route | Members: PG-A62 |

| Key | Locale | Title | Body | Variables |
|---|---|---|---|---|
| `account.owner_deletion_requested` | bn | মালিকের অ্যাকাউন্ট মুছে যাবে | {owner} তাঁর অ্যাকাউন্ট মুছে ফেলতে বলেছেন। {date}-এ মুছে গেলে {business}-এ আর কেউ ঢুকতে পারবেন না। দরকারি তথ্য থাকলে মালিকের সাথে কথা বলুন। | owner (T2), date, business (T1) |
| `account.owner_deletion_requested` | en | The owner's account will be deleted | {owner} asked to delete their account. Once it is deleted on {date}, nobody can use {business}. Talk to the owner about anything you need. | same |
| `account.owner_deletion_cancelled` | bn | মালিকের অ্যাকাউন্ট মোছা বাতিল | {owner} অ্যাকাউন্ট মুছে ফেলার অনুরোধ বাতিল করেছেন। {business} আগের মতো চলবে। | owner, business |
| `account.owner_deletion_cancelled` | en | Owner's account deletion cancelled | {owner} cancelled the request to delete their account. {business} continues as before. | same |

#### NTF-08 · OTP cap and device-code space (admin)

| Item | Specification |
|---|---|
| Raised by | M01.01: OTP segments of the day reach 80% and 100% of `otp.daily_sms_cap` (BR-M01.01-05); half of the 4-character device codes are used (BR-M01.01-03) |
| Channel | Admin in-app |
| Recipient | Cap: holders of `admin.sms.view` (Super, Operations, Finance); code space: Super and Operations |
| Timing | At the crossing |
| Dedupe subject | `otp_cap:{percent}:{dhaka_date}`; `device_code_space:50` (once) |
| Route | PG-D19 (cap); PG-D04 (code space) |

| Key | Locale | Title | Body | Variables |
|---|---|---|---|---|
| `admin.otp_cap_warning` | bn | OTP সীমার {percent}% | আজ {used}/{cap}টি OTP SMS গেছে। ১০০% হলে রাত ১২টা পর্যন্ত কোনো কোড যাবে না। | percent, used, cap |
| `admin.otp_cap_warning` | en | {percent}% of the OTP limit | {used}/{cap} OTP SMS sent today. At 100% no codes go out until midnight. | same |
| `admin.otp_cap_reached` | bn | OTP সীমা শেষ | আজকের OTP সীমা ({cap}) শেষ। রাত ১২টা পর্যন্ত নিবন্ধন ও লগইনের কোড যাবে না। দরকার হলে PG-D03-এ সীমা বাড়ান। | cap |
| `admin.otp_cap_reached` | en | OTP limit reached | Today's OTP limit ({cap}) is used up. No sign-up or login codes go out until midnight. Raise the limit on PG-D03 if needed. | cap |
| `admin.device_code_space` | bn | ডিভাইস কোড অর্ধেক শেষ | ৪ অক্ষরের ডিভাইস কোডের {percent}% ব্যবহার হয়েছে। নতুন ফোন এখন থেকে ৫ অক্ষরের কোড পাবে। | percent |
| `admin.device_code_space` | en | Half of the device codes used | {percent}% of the 4-character device codes are used. New phones now get 5-character codes. | percent |

#### NTF-09 · SMS gateway alerts (admin)

| Item | Specification |
|---|---|
| Raised by | M22.01: daily cap 80% and 100% (BR-M22.01-06); provider marked down and failover, or no fallback (BR-M22.01-05); template too long after truncation (FR-M22.01-05); template refused by FR-NTF-02 (new kind) |
| Channel | Admin in-app |
| Recipient | Holders of `admin.sms.view` (Super, Operations, Finance) |
| Timing | At once |
| Dedupe subject | `sms_cap:{percent}:{dhaka_date}`; `provider_down:{provider}:{down_since}`; `no_fallback:{down_since}`; `too_long:{template}:{version}:{dhaka_date}`; `refused:{template}:{dhaka_date}` |
| Route | PG-D19 |

| Key | Body bn | Body en | Variables |
|---|---|---|---|
| `admin.sms_cap_warning` | MSG-M22.01-01 | MSG-M22.01-01 | percent, used, cap |
| `admin.sms_cap_reached` | MSG-M22.01-02 | MSG-M22.01-02 | — |
| `admin.sms_provider_down` | MSG-M22.01-03 | MSG-M22.01-03 | provider, fallback |
| `admin.sms_no_fallback` | MSG-M22.01-04 | MSG-M22.01-04 | provider |
| `admin.sms_template_too_long` | MSG-M22.01-05 | MSG-M22.01-05 | template, segments |
| `admin.sms_template_refused` | SMS পাঠানো হয়নি: "{template}" SMS-এর অনুমোদিত তালিকায় নেই | SMS not sent: "{template}" is not an allowed SMS template | template |

Titles: "SMS সীমা" / "SMS limit" for the cap kinds, "SMS সেবায় সমস্যা" / "SMS service problem" for the others.

#### NTF-10 · Integrity, job and configuration alerts (admin)

One ID with kinds. Bodies carry IDs, names of jobs, checks, modules or types, dates and counts only (FR-NTF-11). Title for every kind: "সিস্টেমের সমস্যা: {kind_label}" / "System problem: {kind_label}". Route: PG-D23, except where stated.

| Kind | Source | Recipient | Body bn | Body en | Dedupe subject |
|---|---|---|---|---|---|
| `ledger_integrity` | Nightly integrity check 02:30 (M13.11, FR-M13.11-16) | Super, Operations | হিসাবের মিল-পরীক্ষায় সমস্যা: ব্যবসা {business_id}, এন্ট্রি {entry_ids} | Ledger check failed: business {business_id}, entries {entry_ids} | `{job_run_id}:{business_id}` |
| `trial_balance` | Trial balance totals differ (FR-M13.01-05) | Super, Operations | ট্রায়াল ব্যালান্স মেলেনি: ব্যবসা {business_id}, তারিখ {date} | Trial balance does not balance: business {business_id}, date {date} | `{business_id}:{date}` |
| `posting_error` | `PostingConflict`, `PostingAccountMissing`, `UnbalancedEntry`, `ForeignReference` (M13.11) | Super, Operations | পোস্টিং ত্রুটি {error}: ব্যবসা {business_id}, {source_type} {source_id}, ট্রেস {trace} | Posting error {error}: business {business_id}, {source_type} {source_id}, trace {trace} | `{error}:{source_type}:{source_id}:{dhaka_date}` [PROPOSED] |
| `party_balance_rebuilt` | `party_balances` differed from `ledger_lines` and was rebuilt (M07.01) | Super, Operations | পক্ষের ব্যালান্স লেজারের সাথে মেলেনি, নতুন করে গোনা হয়েছে: ব্যবসা {business_id}, {n}টি পক্ষ | Party balances differed from the ledger and were rebuilt: business {business_id}, {n} parties | `{job_run_id}:{business_id}` |
| `stock_value_mismatch` | Nightly stock value check (M13.07, FR-M13.07-12) | Super, Operations | মজুদের মূল্য খাত {account_code}-এর সাথে মেলেনি: ব্যবসা {business_id} (পার্থক্য job_runs-এ) | Stock value differs from account {account_code}: business {business_id} (difference in job_runs) | `{job_run_id}:{business_id}:{account_code}` |
| `report_reconcile` | Nightly report check (M23.06) | Super, Operations | রিপোর্ট {report} লেজারের সাথে মেলেনি: ব্যবসা {business_id}, সময় {period} (দুটি অঙ্ক অডিট লগে) | Report {report} does not match the ledger: business {business_id}, period {period} (both figures in the audit log) | `{report}:{business_id}:{period}` |
| `job_failed` | Any `job_runs` row `failed`: retention (M26.06), key rotation (M26.01), schedule generation and reminders (M41.03), location statistics (M23.04), and every other job (`jobs.failed`, M26.03) | Super, Operations | নির্ধারিত কাজ ব্যর্থ: {job} (রান {job_run_id}), {time} | Scheduled job failed: {job} (run {job_run_id}), {time} | `{job_run_id}` |
| `job_late` | Location statistics not finished by 06:00 (FR-M23.04-10) | Super, Operations | {job} সকাল ৬টার মধ্যে শেষ হয়নি; আগের ফল দেখানো হচ্ছে | {job} did not finish by 06:00; the previous result is shown | `{job}:{dhaka_date}` |
| `app_version_missing` | No `app_versions` row for a platform (M25.07) | Super, Operations | app_versions-এ {platform}-এর সারি নেই; সব বিল্ড চালু ধরা হচ্ছে | No app_versions row for {platform}; every build is treated as current | `{platform}:{dhaka_date}` |
| `policy_missing` | A policy type has no published version in production (M26.04, FR-M24.04-13) | Super | {type}-এর কোনো প্রকাশিত সংস্করণ নেই; নিবন্ধন বন্ধ আছে | {type} has no published version; registration is blocked | `{type}:{dhaka_date}`; route PG-D15 |
| `policy_publish_failed` | Scheduled publish failed for 30 minutes (M24.04) | Super | {type} {version} সময়মতো প্রকাশ করা যায়নি; আগের সংস্করণ চালু আছে | {type} {version} could not be published on time; the previous version stays live | `{policy_document_id}`; route PG-D15 |
| `ai_notice_missing` | `ai.assistant` at `pilot` or later with targets but no published `ai_notice` (FR-M24.04-13, FR-M24.10-15) | Super, Rollout | ai.assistant-এর পাইলট ব্যবসা আছে, কিন্তু প্রকাশিত AI নোটিশ নেই | ai.assistant has pilot businesses but no published AI notice | `{dhaka_date}`; route PG-D15 |
| `pilot_no_target` | A module at `pilot` with no target for 7 days (FR-M24.10-15) | Super, Rollout | {module} ৭ দিন ধরে পাইলটে আছে, কোনো ব্যবসা যুক্ত নেই | {module} has been at pilot for 7 days with no business | `{module_key}:{stage_since}`; route PG-D12 |
| `export_failures` | More than 3 export failures in an hour (M26.07) | Super, Operations | এক ঘণ্টায় {n}টি এক্সপোর্ট ব্যর্থ হয়েছে | {n} exports failed in one hour | `{dhaka_hour}`; route PG-D21 |
| `export_check_mismatch` | A business export integrity check did not match (FR-M26.07-10) | Super, Operations | ব্যবসা {business_id}-এর এক্সপোর্টে "{check}" মেলেনি | The export of business {business_id} failed check "{check}" | `{export_id}:{check}`; route PG-D21 |
| `template_missing` (scope added here) | Business creation refused because the type has no `accounts` template (M04.06 edge case) | Super, Rollout | ব্যবসার ধরন {type}-এর হিসাবের তালিকা নেই; এই ধরনে নতুন ব্যবসা খোলা যাচ্ছে না | Business type {type} has no chart-of-accounts template; new businesses of this type cannot be created | `{type}:{dhaka_date}`; route PG-D11 |

FR-NTF-19. The `report_reconcile` kind shall not carry the two figures in the notification; they stay in the audit event `core.report.reconcile.failed`, which Part 5a already writes with both figures. This keeps FR-NTF-11 and FR-M26.03-15 (no business amounts on monitoring screens) and replaces "with … both figures" in the NTF-10 scope row of Part 5a (correction).

#### NTF-11 · Business suspended or restored

| Item | Specification |
|---|---|
| Raised by | Operations or Super admin suspends or restores a business (M24.02, FR-M24.02-06, -07) |
| Channel | In-app and push |
| Recipient | The Owner and every active member of the business |
| Timing | At once; urgent |
| Group, opt-out | `system` |
| Dedupe subject | `{business_id}:{status}:{audit_event_id}` |
| Route | PG-A13 of that business (shows the suspension banner) |

| Key | Channel | Locale | Title | Body | Variables |
|---|---|---|---|---|---|
| `business.status_changed` | push | bn | — | {app}: আপনার একটি ব্যবসার অবস্থা বদলেছে। অ্যাপ খুলে দেখুন। | app |
| `business.status_changed` | push | en | — | {app}: the status of one of your businesses has changed. Open the app to check. | app |
| `business.suspended` | in_app | bn | ব্যবসা স্থগিত | {business} স্থগিত করা হয়েছে। হিসাব দেখা ও ফাইল নামানো যাবে; নতুন এন্ট্রি ফোনে জমা থাকবে। কারণ জানতে সাপোর্টে যোগাযোগ করুন। | business |
| `business.suspended` | in_app | en | Business suspended | {business} has been suspended. You can still view records and download files; new entries are kept on the phone. Contact support to know why. | business |
| `business.restored` | in_app | bn | ব্যবসা আবার চালু | {business} আবার চালু হয়েছে। ফোনে জমা থাকা এন্ট্রি এখন পাঠানো হবে। | business |
| `business.restored` | in_app | en | Business active again | {business} is active again. Entries kept on the phone will now be sent. | business |

The admin's reason is not shown to the business: it may hold internal notes. A reason for the business is a suggestion (§7.8).

#### NTF-12 · Policy change

| Item | Specification |
|---|---|
| Raised by | Publishing a policy version (M24.04 step 9; M26.04) |
| Sub-events | `reconsent_required` (`requires_reconsent = true`): in-app and push; `updated_notice` (`requires_reconsent = false`, scope of Part 5a): in-app only |
| Recipient | Every affected user (BR-M24.04-01, BR-M24.04-07) |
| Timing | At publish, queued in batches of `policy.notify_batch_size` (500) |
| Group, opt-out | `system`; the push of `reconsent_required` is urgent |
| Dedupe subject | `{policy_document_id}` (FR-M24.04-09) |
| Storage | `business_id` NULL |
| Route | PG-A05 in re-consent mode (`reconsent_required`); PG-A69 (`updated_notice`) |

| Key | Channel | Locale | Title | Body | Variables |
|---|---|---|---|---|---|
| `policy.reconsent_required` | push | bn | — | {app}: নীতিমালা বদলেছে। চালিয়ে যেতে অ্যাপ খুলে দেখুন। | app |
| `policy.reconsent_required` | push | en | — | {app}: our policies have changed. Open the app to continue. | app |
| `policy.reconsent_required` | in_app | bn | নীতিমালা বদলেছে | {document} ({version}) চালু হয়েছে। চালিয়ে যেতে পড়ে সম্মতি দিন। কী বদলেছে: {summary} | document, version, summary (T1) |
| `policy.reconsent_required` | in_app | en | Policies changed | {document} ({version}) is now in force. Read it and agree to continue. What changed: {summary} | same |
| `policy.updated_notice` | in_app | bn | নীতিমালা হালনাগাদ | নীতিমালা হালনাগাদ হয়েছে। দেখতে এখানে চাপুন। কী বদলেছে: {summary} (MSG-M26.04-09, MSG-M24.04-19) | summary (T1) |
| `policy.updated_notice` | in_app | en | Policies updated | Our policies have been updated. Tap here to read them. What changed: {summary} | summary |

#### NTF-13 · Platform admin access (SMS)

| Sub-event | Source | Recipient | Template |
|---|---|---|---|
| `granted` (a new grant, a re-grant, or roles added to an admin [PROPOSED]) | M24.01, FR-M24.01-09 | The admin concerned | `admin.access_granted` |
| `removed` (last role removed) | M24.01 | The admin concerned | `admin.access_removed` |
| `mfa_reset` | M24.01 | The admin concerned | `admin.mfa_reset` |
| `last_super` (fewer than 2 active Super admins, BR-M24.01-03) | M24.01, M01.05 | Every remaining Super admin | `admin.last_super` |

| Item | Specification |
|---|---|
| Channel | SMS only, class `transactional` |
| Timing | At once |
| Group, opt-out | `security`; urgent |
| Cost owner | Platform |
| Dedupe subject | `{sub_event}:{audit_event_id}`; `last_super:{drop_audit_event_id}` |

#### NTF-14 · Task and personal reminders

| Item | Specification |
|---|---|
| Raised by | The reminder job at `push.reminder_time` (07:00, M41.03): pending occurrences of `crop_task` and `reminder` schedules with `due_on − remind_before_days ≤ today ≤ due_on`. Missed: occurrences that the 01:30 job marked `missed` since the previous reminder run (M41.03, MSG-M41.03-05) |
| Recipient | `entity_types.rules.reminder_audience`: `crop_task` → holders of `agri.crop_cycle.activity.create`; `reminder` → its creator |
| Channel | In-app: one item per occurrence (due), one per occurrence (missed). Push: one per user, business and day, with the count of due occurrences; missed items get no push [PROPOSED] |
| Timing | 07:00 Dhaka, the end of quiet hours (OI-68) |
| Group, opt-out | `reminders`; non-urgent |
| Phone alarms | The app also sets local alarms from pulled occurrences (BR-M22.02-08) with the same push text and the count computed on the phone; the server push for that business and day cancels the local alarm |
| Dedupe subject | In-app `{occurrence_id}` (due) and `{occurrence_id}:missed`; push `{business_id}-{YYYY-MM-DD}` (BR-M22.02-03) |
| Route | Push: PG-A24 (calendar, today). In-app `crop_task`: PG-A23 opened from the occurrence (`schedule_occurrence` prefilled); `reminder`: PG-A24 |

| Key | Channel | Locale | Title | Body | Variables |
|---|---|---|---|---|---|
| `reminder.task_push` | push | bn | — | {app}: আজ {n}টি কাজ দেখার আছে | app, n |
| `reminder.task_push` | push | en | — | {app}: {n} tasks to check today | app, n |
| `reminder.task_due` | in_app | bn | কাজের দিন: {due_label} | {plot}: {task}, {cycle} | due_label, plot (T3), task (T1), cycle (T2) |
| `reminder.task_due` | in_app | en | Task due: {due_label} | {plot}: {task}, {cycle} | same |
| `reminder.reminder_due` | in_app | bn | মনে করিয়ে দিচ্ছি: {due_label} | {title} | due_label, title (T1) |
| `reminder.reminder_due` | in_app | en | Reminder: {due_label} | {title} | same |
| `reminder.task_missed` | in_app | bn | কাজটি করা হয়নি | "{title}" ({date}) করা হয়নি। করে থাকলে কাজটি লিখে রাখুন। | title (T1), date |
| `reminder.task_missed` | in_app | en | Task not done | "{title}" ({date}) was not done. If it was done, record the work. | same |

`{due_label}`: "আজ" / "today" when `due_on` is today, "কাল" / "tomorrow" when it is tomorrow, otherwise the date. `{title}` is the schedule title; for a crop task it is "{plot}: {task}".

The push key replaces the seed sample "`reminder.task_due` push: {app}: আজ {n}টি কাজ আছে" (BR-M22.03-04). The count includes occurrences that are reminded ahead of their date, so "n tasks today" would be wrong; the template is also split from the in-app key because one push covers many occurrences (correction).

#### NTF-15 · Stock short after sync, or count recomputed

| Item | Specification |
|---|---|
| Raised by | M09.02: an op applied after sync leaves an item's stock below zero in a store (MSG-M09.02-05); a stock count op recomputed because the stock changed before it arrived (MSG-M09.02-07) |
| Recipient | Holders of `core.inventory.movement.create` |
| Channel | In-app per item and op; push `stock.news` |
| Timing | After the op's transaction commits |
| Group, opt-out | `stock`; non-urgent |
| Push grouping | One `stock.news` push per user and business per 10-minute window, shared by NTF-15, NTF-21 and NTF-22, with `{n}` = the in-app stock items created in that window [PROPOSED; NTF-22 already groups within 10 minutes] |
| Dedupe subject | `{op_id}:{item_id}:shortage`; `{op_id}:recomputed`; push `stock:{business_id}:{window_start}` |
| Route | PG-A31 at the item |

| Key | Channel | Locale | Title | Body | Variables |
|---|---|---|---|---|---|
| `stock.news` | push | bn | — | {app}: মজুদ নিয়ে {n}টি খবর আছে | app, n |
| `stock.news` | push | en | — | {app}: {n} stock updates | app, n |
| `stock.shortage` | in_app | bn | মজুদ কম পড়েছে | "{item}" হিসাবের চেয়ে {qty} কম। গুনে মিলিয়ে নিন। | item (T1), qty |
| `stock.shortage` | in_app | en | Stock short | "{item}" is {qty} short of the records. Please count it. | same |
| `stock.count_recomputed` | in_app | bn | গণনা মেলানো হয়েছে | "{item}": পাঠানোর সময় মজুদ বদলে গিয়েছিল; {qty} {direction} ধরে মেলানো হয়েছে | item, qty, direction |
| `stock.count_recomputed` | in_app | en | Count corrected | "{item}": the stock changed before this was sent; it was corrected by {qty} {direction} | same |

`{qty}` includes the unit ("৫০ কেজি"); `{direction}` is "বেশি" / "more" or "কম" / "less".

#### NTF-16 · Entries not sent, rejected, or waiting to be matched

These events exist only on the phone that holds the entries (the M25.02 sender and the M25.04 conflict table are phone-side), and the phone may be offline. NTF-16 is therefore **device-raised** [PROPOSED; Part 3a did not say where it is raised]:

FR-NTF-20. The app shall raise NTF-16 itself: it shall add the in-app item to the business's local inbox cache with `origin = device` (never sent to the server) and show an Android notification with the push text, applying the user's preferences for group `system` (pulled with the config) and quiet hours on the phone's clock. No `notifications` row, SMS or FCM message is created.

| Sub-event | Trigger (phone) | Template |
|---|---|---|
| `stuck` | An op becomes `stuck` after the fifth `SERVER_ERROR` (FR-M25.02-05); once per op | `sync.stuck` |
| `rejected` | The server rejects ops of a batch (`VALIDATION_FAILED`, `FORBIDDEN` and the other rejections of M25.02); one item per batch. The held codes of BR-M25.01-06 (`MODULE_DISABLED`, `BUSINESS_SUSPENDED`, `TOKEN_EXPIRED`, `APP_VERSION_UNSUPPORTED`) never raise NTF-16: those ops are `held`, not shown as errors | `sync.rejected` |
| `conflict_waiting` (scope of Part 4a) | Conflicts have waited `sync.conflict_remind_hours` (72), then every 72 hours while they wait (`sync_conflicts.reminded_at`) | `sync.conflict_waiting` |

| Item | Specification |
|---|---|
| Recipient | The signed-in user of that phone (the maker of the ops) |
| Group, opt-out | `system` |
| Dedupe (on the phone) | `{op_id}:stuck`; `{batch_id}:rejected`; `conflict:{business_id}:{reminded_at}` |
| Route | PG-A66 (sync status, "পাঠানো যায়নি" or "মেলাতে হবে") |

| Key | Channel | Locale | Title | Body | Variables |
|---|---|---|---|---|---|
| `sync.problem_push` | push (local) | bn | — | {app}: {n}টি এন্ট্রি পাঠানো যায়নি। অ্যাপ খুলে দেখুন। | app, n |
| `sync.problem_push` | push (local) | en | — | {app}: {n} entries could not be sent. Open the app to check. | app, n |
| `sync.stuck` | in_app | bn | পাঠানো যায়নি | {n}টি এন্ট্রি সার্ভারের সমস্যায় আটকে আছে। আপনার কিছু করতে হবে না; আমরা দেখছি। সাপোর্ট কোড: {code} (MSG-M25.02-03) | n, code |
| `sync.stuck` | in_app | en | Not sent | {n} entries are stuck because of a server problem. You do not need to do anything; we are looking into it. Support code: {code} | same |
| `sync.rejected` | in_app | bn | এন্ট্রি গ্রহণ হয়নি | {n}টি এন্ট্রি গ্রহণ করা যায়নি। "পাঠানো যায়নি" তালিকা খুলে কারণ দেখুন। | n |
| `sync.rejected` | in_app | en | Entries not accepted | {n} entries were not accepted. Open the "Not sent" list to see why. | n |
| `sync.conflict_waiting` | in_app | bn | মেলাতে হবে | {days} দিন ধরে {n}টি বদল মেলানো বাকি। সিঙ্ক অবস্থা খুলে দেখুন। (MSG-M25.04-16) | days, n |
| `sync.conflict_waiting` | in_app | en | Changes to match | {n} changes have waited {days} days to be matched. Open sync status. | same |

For `conflict_waiting` the local push text is "{app}: {n}টি বদল মেলানো বাকি" / "{app}: {n} changes to match".

#### NTF-17 · File not uploaded; storage nearly full

| Sub-event | Raised by | Recipient | Channel |
|---|---|---|---|
| `upload_failed` | The phone's uploader: an attachment still not uploaded 7 days after `first_tried_at` (M25.02, BR-M25.02-01) | The user of that phone | Device-raised as FR-NTF-20 |
| `storage_80` | Server, when an upload completes and the business's stored size crosses 80% of the quota (M34.01, OI-65) | Owner | In-app and push |
| `storage_full` | Server, the first upload refused at 100% (MSG-M34.01-05) | Owner | In-app and push |

| Item | Specification |
|---|---|
| Group, opt-out | `system`; non-urgent |
| Dedupe subject | `{attachment_id}:upload_failed` (phone); `storage:{business_id}:{80 or 100}:{YYYY-MM}` (server; once per month at most per threshold) [PROPOSED] |
| Route | `upload_failed`: the record with "ছবি যায়নি"; storage: PG-A64 |

| Key | Channel | Locale | Title | Body | Variables |
|---|---|---|---|---|---|
| `document.upload_push` | push (local) | bn | — | {app}: {n}টি ছবি বা ফাইল পাঠানো যায়নি | app, n |
| `document.upload_push` | push (local) | en | — | {app}: {n} photos or files could not be sent | app, n |
| `document.upload_failed` | in_app | bn | ছবি যায়নি | "{document}"-এর ছবি ৭ দিনেও পাঠানো যায়নি। আবার চেষ্টা করুন, না হলে ছবি আবার তুলুন। | document (T1) |
| `document.upload_failed` | in_app | en | Photo not sent | The photo of "{document}" could not be sent in 7 days. Try again, or take the photo again. | same |
| `document.storage_push` | push | bn | — | {app}: ব্যবসার স্টোরেজ {percent}% ভরেছে | app, percent |
| `document.storage_push` | push | en | — | {app}: business storage is {percent}% full | app, percent |
| `document.storage_warning` | in_app | bn | স্টোরেজ প্রায় ভরা | {business}-এর স্টোরেজ {percent}% ভরেছে। দরকার নেই এমন ছবি মুছলে জায়গা হবে। (extends MSG-M34.01-04) | business, percent |
| `document.storage_warning` | in_app | en | Storage nearly full | {business} has used {percent}% of its storage. Removing photos you do not need frees space. | same |
| `document.storage_full` | in_app | bn | স্টোরেজ ভরে গেছে | {business}-এর স্টোরেজ ভরে গেছে। নতুন ছবি রাখা যাবে না; এন্ট্রি ছবি ছাড়া সংরক্ষিত হবে। | business |
| `document.storage_full` | in_app | en | Storage full | {business} has no storage left. New photos cannot be kept; entries are saved without them. | business |

`document` is the document title, or the entry's number when the photo belongs to an entry.

#### NTF-18 · Payment due (lease rent, loan or দাদন instalment to pay)

| Item | Specification |
|---|---|
| Raised by | The 07:00 reminder job (M41.03): pending occurrences of `lease_due` (M05.03) and of `loan_due` for `borrowing` and `dadan_taken` loans (M13.05, scope of Part 4b), from `remind_before_days` to the due date |
| Recipient | `lease_due`: holders of `agri.farm.lease.view`; `loan_due`: holders of `core.ledger.loan.create` |
| Channel | In-app per occurrence with the amount; push per user, business and day with a count only |
| Group, opt-out | `reminders`; non-urgent |
| Dedupe subject | In-app `{occurrence_id}`; push `{business_id}-{YYYY-MM-DD}` |
| Route | PG-A46 prefilled from the occurrence ("টাকা দিন", lease); the loan's payment form from PG-A72 (loans) |

| Key | Channel | Locale | Title | Body | Variables |
|---|---|---|---|---|---|
| `reminder.payment_push` | push | bn | — | {app}: টাকা দেওয়ার {n}টি দিন আছে | app, n |
| `reminder.payment_push` | push | en | — | {app}: {n} payments due | app, n |
| `reminder.payment_due` | in_app | bn | টাকা দেওয়ার দিন | {party}-কে ৳{amount} ({title}), শেষ দিন {date} | party (T2), amount, title (T1), date |
| `reminder.payment_due` | in_app | en | Payment due | ৳{amount} to {party} ({title}), due {date} | same |

Example (BR-M41.03-03): lock screen "হিসাবডালি: টাকা দেওয়ার ১টি দিন আছে"; inside the app "টাকা দেওয়ার দিন" / "করিম মিয়া-কে ৳১২,০০০.০০ (পুকুর পাড়ের জমির লিজ), শেষ দিন ০১/০৭/২০২৭".

#### NTF-19 · Lease ending

| Item | Specification |
|---|---|
| Raised by | The 07:00 job (FR-M05.03-05): `lease.ending_notice_days` (30) before `lease_to`, and the day after `lease_to` if the plot is still held on lease, active and neither renewed nor returned |
| Recipient | Holders of `agri.farm.lease.view` |
| Channel | In-app and push (count only) |
| Group, opt-out | `reminders`; non-urgent |
| Dedupe subject | `{plot_id}:{lease_to}:{ending or ended}` [PROPOSED]; push `lease:{business_id}-{YYYY-MM-DD}` |
| Route | PG-A19 (plot detail) with the actions "নবায়ন" and "জমি ফেরত দিয়েছি" |

| Key | Channel | Locale | Title | Body | Variables |
|---|---|---|---|---|---|
| `reminder.lease_push` | push | bn | — | {app}: লিজ নিয়ে {n}টি খবর আছে | app, n |
| `reminder.lease_push` | push | en | — | {app}: {n} lease updates | app, n |
| `reminder.lease_ending` | in_app | bn | লিজ শেষ হচ্ছে | {plot}: {date} | plot (T1), date |
| `reminder.lease_ending` | in_app | en | Lease ending | {plot}: {date} | same |
| `reminder.lease_ended` | in_app | bn | লিজের মেয়াদ শেষ | {plot}-এর লিজের মেয়াদ {date}-এ শেষ হয়েছে; নবায়ন করুন বা জমি ফেরত দিন (MSG-M05.03-05) | plot, date |
| `reminder.lease_ended` | in_app | en | Lease ended | The lease of {plot} ended on {date}; renew it or return the land | same |

#### NTF-20 · Pay day

| Item | Specification |
|---|---|
| Raised by | 07:00 on the business's `wage_pay_weekday` when any worker is owed more than ৳0.00 (FR-M07.02-14); from MS3 the total is Σ max(owed − advance, 0) per worker (FR-M07.03-14, scope of Part 4a) |
| Recipient | Holders of `agri.labor.wage.pay` |
| Channel | In-app with the total; push without amounts |
| Group, opt-out | `reminders`; non-urgent |
| Dedupe subject | `{business_id}:{YYYY-MM-DD}` |
| Route | PG-A27 (wage dues) |

| Key | Channel | Locale | Title | Body | Variables |
|---|---|---|---|---|---|
| `reminder.payday_push` | push | bn | — | {app}: আজ মজুরি দেওয়ার দিন | app |
| `reminder.payday_push` | push | en | — | {app}: today is pay day | app |
| `reminder.payday` | in_app | bn | মজুরি দেওয়ার দিন | আজ মজুরি দেওয়ার দিন: {n} জনের মোট ৳{total} বাকি | n, total |
| `reminder.payday` | in_app | en | Pay day | Today is pay day: ৳{total} owed to {n} workers | same |

Example (BR-M07.02-08): "আজ মজুরি দেওয়ার দিন: ২ জনের মোট ৳২,৩৫০.০০ বাকি".

#### NTF-21 · Lot expiry

| Item | Specification |
|---|---|
| Raised by | The daily stock check at 07:00 (FR-M09.03-16), for businesses with `expiry_alert_days` above 0: a lot with stock entering the warning window, and a lot with stock past its expiry date |
| Recipient | Holders of `core.inventory.movement.create` |
| Channel | In-app per lot and kind; push `stock.news` (count only), with the template and the grouping of NTF-15: one push per user and business per 10-minute window, shared with NTF-15 and NTF-22 |
| Group, opt-out | `stock`; non-urgent |
| Dedupe subject | `{lot_id}:{expiry_date}:{kind}` (FR-M09.03-16) |
| Route | PG-A34 at the lot |

| Key | Channel | Locale | Title | Body | Variables |
|---|---|---|---|---|---|
| `stock.lot_expiring` | in_app | bn | {days} দিন পর মেয়াদ শেষ | {item}, লট {lot}: {qty} আছে ({stores}) | days, item (T2), lot, qty, stores (T1) |
| `stock.lot_expiring` | in_app | en | Expires in {days} days | {item}, lot {lot}: {qty} in stock ({stores}) | same |
| `stock.lot_expired` | in_app | bn | মেয়াদ পেরিয়েছে | {item}, লট {lot}: মেয়াদ {date}-এ শেষ, এখনো {qty} আছে ({stores}) | item, lot, date, qty, stores |
| `stock.lot_expired` | in_app | en | Expired | {item}, lot {lot}: expired on {date}, {qty} still in stock ({stores}) | same |

`{stores}` lists "গুদামের নাম: পরিমাণ" for each store holding the lot, joined by ", ". Example (AC-M09.03-08): title "২৮ দিন পর মেয়াদ শেষ".

#### NTF-22 · Low stock

| Item | Specification |
|---|---|
| Raised by | An item's usable quantity falls to or below its level through a movement or the 07:00 check, with `low_stock_alert` on, at most once per item per `inventory.low_stock_repeat_hours` (FR-M09.04-04) |
| Recipient | Holders of `core.inventory.movement.create` (FR-M09.04-05) |
| Channel | In-app per item (`stock.low`); push `stock.news` (count only), with the template and the grouping of NTF-15: one push per user and business per 10-minute window, shared with NTF-15 and NTF-21 |
| Group, opt-out | `stock`; non-urgent |
| Dedupe subject | `{item_id}:{low_since}` (FR-M09.04-04); push `stock:{business_id}:{window_start}` (NTF-15) |
| Route | PG-A31 filtered to low stock, with "এখন কিনুন" |

| Key | Channel | Locale | Title | Body | Variables |
|---|---|---|---|---|---|
| `stock.low` | in_app | bn | মজুদ কম | {item} আছে {qty}, সীমা {limit} | item (T1), qty, limit |
| `stock.low` | in_app | en | Low stock | {item}: {qty} on hand, level {limit} | same |

Example (AC-M09.04-01): "ইউরিয়া আছে ১০০ কেজি, সীমা ১০০ কেজি".

#### NTF-23 · Party link

| Sub-event | Recipient | Channel | Template |
|---|---|---|---|
| `request` (FR-M10.03-01) | The user whose verified number matches the party's number, if an account exists | In-app and push | `party.link_request` |
| `accepted` (FR-M10.03-04) | The member who sent the request | In-app only | `party.link_accepted` |
| Refused | Nobody (FR-M10.03-04) | — | — |

| Item | Specification |
|---|---|
| Group, opt-out | `system` [PROPOSED]; Part 4a's group `account` does not exist in the group list (correction) |
| Storage | The request row for the user has `business_id` NULL, because the user is not a member of the requesting business [PROPOSED] |
| Push content | Lock-safe only: no business name and no district on the lock screen (FR-M22.02-04); Part 4a's "push … business name and district" is corrected to the in-app text only |
| Dedupe subject | `{link_request_id}:{sub_event}` |
| Route | User: PG-A59 (profile, link requests); requester: PG-A37 of the party |

| Key | Channel | Locale | Title | Body | Variables |
|---|---|---|---|---|---|
| `party.link_push` | push | bn | — | {app}: একটি ব্যবসা আপনাকে তাদের খাতায় যুক্ত করতে চায় | app |
| `party.link_push` | push | en | — | {app}: a business wants to link you to its records | app |
| `party.link_request` | in_app | bn | খাতায় যুক্ত হওয়ার অনুরোধ | "{business}" ({district}) আপনাকে তাদের খাতায় "{party_name}" নামে যুক্ত করতে চায় (MSG-M10.03-03) | business, district, party_name |
| `party.link_request` | in_app | en | Link request | "{business}" ({district}) wants to link you to their record "{party_name}" | same |
| `party.link_accepted` | in_app | bn | যুক্ত হতে রাজি | {user_name} রাজি হয়েছেন। ইনি কি আপনার "{party_name}"? (MSG-M10.03-05) | user_name, party_name |
| `party.link_accepted` | in_app | en | Link accepted | {user_name} has agreed. Is this your "{party_name}"? | same |

#### NTF-24 · Reversal approval

| Sub-event | Recipient | Template |
|---|---|---|
| `asked`: a member asks to reverse or correct a voucher while "বাতিলে মালিকের অনুমোদন" is on (M13.12) | Owner | `voucher.approval_asked` (MSG-M13.12-19) |
| `approved` | The member who asked | `voucher.approval_approved` (MSG-M13.12-20) |
| `rejected` | The member who asked | `voucher.approval_rejected` (MSG-M13.12-21) |

| Item | Specification |
|---|---|
| Channel | In-app with number, amount and reason; push without amounts |
| Group, opt-out | `team` [PROPOSED]; Part 4b gave none (correction) |
| Dedupe subject | `{approval_request_id}:{sub_event}` |
| Route | PG-A47 (voucher detail with the approval panel) |

| Key | Channel | Locale | Title | Body | Variables |
|---|---|---|---|---|---|
| `voucher.approval_push_owner` | push | bn | — | {app}: একটি বাতিলের অনুরোধ আপনার অনুমোদনের অপেক্ষায় | app |
| `voucher.approval_push_owner` | push | en | — | {app}: a reversal request is waiting for your approval | app |
| `voucher.approval_push_member` | push | bn | — | {app}: আপনার বাতিলের অনুরোধের উত্তর এসেছে | app |
| `voucher.approval_push_member` | push | en | — | {app}: your reversal request has been answered | app |
| `voucher.approval_asked` | in_app | bn | বাতিলের অনুমোদন চাই | {user} {number} (৳{total}) বাতিল করতে চান: "{reason}" | user, number, total, reason (T1) |
| `voucher.approval_asked` | in_app | en | Approval needed | {user} wants to reverse {number} (৳{total}): "{reason}" | same |
| `voucher.approval_approved` | in_app | bn | অনুরোধ মঞ্জুর | {number} বাতিলের অনুরোধ মালিক মঞ্জুর করেছেন | number |
| `voucher.approval_approved` | in_app | en | Request approved | The owner approved the reversal of {number} | number |
| `voucher.approval_rejected` | in_app | bn | অনুরোধ নাকচ | {number} বাতিলের অনুরোধ মালিক নাকচ করেছেন: {note} | number, note (T1) |
| `voucher.approval_rejected` | in_app | en | Request rejected | The owner rejected the reversal of {number}: {note} | same |

#### NTF-25 · Weekly dues summary

| Item | Specification |
|---|---|
| Raised by | M13.04: on the business's `dues_summary_weekday` at `dues.summary_hour` (08:00); not sent when both totals are ৳0.00 |
| Recipient | Holders of `core.ledger.dues.view` |
| Channel | In-app with totals; push without amounts |
| Group, opt-out | `reminders`; non-urgent |
| Dedupe subject | `{business_id}:{YYYY-MM-DD}` |
| Route | PG-A53 |

| Key | Channel | Locale | Title | Body | Variables |
|---|---|---|---|---|---|
| `dues.weekly_push` | push | bn | — | {app}: এই সপ্তাহের পাওনা-দেনা দেখুন (MSG-M13.04-11) | app |
| `dues.weekly_push` | push | en | — | {app}: see this week's dues | app |
| `dues.weekly_summary` | in_app | bn | পাওনা-দেনা | পাবো ৳{receive} ({n} জন), দেবো ৳{pay} ({m} জন); ৯০ দিনের বেশি পুরনো পাওনা ৳{old} (MSG-M13.04-10) | receive, n, pay, m, old |
| `dues.weekly_summary` | in_app | en | Dues | To receive ৳{receive} ({n} parties), to pay ৳{pay} ({m} parties); ৳{old} owed to you for more than 90 days | same |

#### NTF-26 · Loan instalment to collect

| Item | Specification |
|---|---|
| Raised by | The 07:00 reminder job: `loan_due` occurrences of `lending` loans, from `remind_before_days` to the due date (M13.05, M41.03) |
| Recipient | Holders of `core.ledger.loan.create` |
| Channel | In-app with party and amount; push with a count only |
| Group, opt-out | `reminders`; non-urgent |
| Dedupe subject | In-app `{occurrence_id}`; push `{business_id}-{YYYY-MM-DD}` |
| Route | The collection form prefilled from the occurrence (PG-A72 → PG-A40) |

| Key | Channel | Locale | Title | Body | Variables |
|---|---|---|---|---|---|
| `reminder.collect_push` | push | bn | — | {app}: টাকা পাওয়ার {n}টি দিন আছে | app, n |
| `reminder.collect_push` | push | en | — | {app}: {n} collections due | app, n |
| `reminder.collect_due` | in_app | bn | টাকা পাওয়ার দিন | {party}-এর কাছ থেকে ৳{amount} ({title}), শেষ দিন {date} | party (T2), amount, title (T1), date |
| `reminder.collect_due` | in_app | en | Collection due | ৳{amount} from {party} ({title}), due {date} | same |

#### NTF-27 · Pilot module offered or ended

| Item | Specification |
|---|---|
| Raised by | M24.10: a business becomes a target of a `pilot` module (added, or the module moves from `internal` to `pilot`); the platform switches a module off for the business (target removed, rollback, `pilot` → `internal`, retirement) |
| Recipient | Owner |
| Channel | In-app with module and business names; push without the business name |
| Group, opt-out | `system`; non-urgent |
| Dedupe subject | `{module_key}:{business_id}:{kind}:{config_version}` (Part 5a) |
| Route | PG-A63 |

| Key | Channel | Locale | Title | Body | Variables |
|---|---|---|---|---|---|
| `rollout.offered_push` | push | bn | — | {app}: নতুন সুবিধা পরীক্ষার জন্য তৈরি | app |
| `rollout.offered_push` | push | en | — | {app}: a new feature is ready to try | app |
| `rollout.ended_push` | push | bn | — | {app}: একটি সুবিধা বন্ধ হয়েছে | app |
| `rollout.ended_push` | push | en | — | {app}: a feature has been switched off | app |
| `rollout.offered` | in_app | bn | নতুন সুবিধা | "{module}" পরীক্ষামূলকভাবে আপনার ব্যবসা "{business}"-এ চালু করা যাবে। আরও → মডিউল থেকে চালু করুন। (MSG-M24.10-16) | module, business |
| `rollout.offered` | in_app | en | New feature | "{module}" can now be switched on for your business "{business}" as a pilot. Go to More → Modules to switch it on. | same |
| `rollout.ended` | in_app | bn | সুবিধা বন্ধ | "{module}" এখন আর "{business}"-এ চালু নেই। আগের সব তথ্য রাখা আছে। (MSG-M24.10-17) | module, business |
| `rollout.ended` | in_app | en | Feature switched off | "{module}" is no longer available in "{business}". All earlier records are kept. | same |

#### NTF-28 · Feedback answered

| Item | Specification |
|---|---|
| Raised by | A support admin replies to feedback (M01.07) |
| Recipient | The user who sent the feedback |
| Channel | In-app with the reply; push without it |
| Group, opt-out | `system`; non-urgent |
| Dedupe subject | `{feedback_id}:{replied_at}` (Part 5a) |
| Storage | `business_id` NULL |
| Route | PG-A67 (feedback tab, the thread) |

| Key | Channel | Locale | Title | Body | Variables |
|---|---|---|---|---|---|
| `feedback.replied_push` | push | bn | — | {app}: আপনার মতামতের উত্তর এসেছে | app |
| `feedback.replied_push` | push | en | — | {app}: you have a reply to your message | app |
| `feedback.replied` | in_app | bn | আপনার মতামতের উত্তর এসেছে (MSG-M01.07-09) | {reply} | reply (T1) |
| `feedback.replied` | in_app | en | You have a reply to your message | {reply} | same |

#### NTF-29 · Policy version sent for approval (admin)

| Item | Specification |
|---|---|
| Raised by | A content or super admin submits a policy version for approval (M24.04) |
| Recipient | Every Super admin except the submitter |
| Channel | Admin in-app |
| Dedupe subject | `{policy_document_id}:submitted:{submitted_at}` |
| Route | PG-D15 at the version |

| Key | Locale | Title | Body | Variables |
|---|---|---|---|---|
| `admin.policy_submitted` | bn | নীতিমালা অনুমোদনের অপেক্ষায় | {type} {version} অনুমোদনের জন্য পাঠানো হয়েছে (MSG-M24.04-02) | type, version |
| `admin.policy_submitted` | en | Policy waiting for approval | {type} {version} has been sent for approval | same |

#### NTF-30 · System alert (admin; SMS to on-call)

| Item | Specification |
|---|---|
| Raised by | The M26.03 evaluator for the rules of BR-M26.03-02 that had no earlier NTF (titles MSG-M26.03-09 to -20, -23, -24); routing by BR-M26.03-03 |
| Events | `raised` (warning or critical), `escalated` (warning → critical), `repeated` (critical, not acknowledged after `monitor.critical_repeat_minutes`), `resolved` (by an admin, or after `monitor.auto_resolve_minutes` clear), `oncall_empty` (the on-call list became empty, Part 5b edge case) |
| Admin in-app | One row per `raised`, `escalated` and `resolved` event; `repeated` adds no in-app row. Recipient: holders of `admin.monitoring.view` for the rule's group; for `ai.cost_daily` only Finance and Super; `oncall_empty` to Super admins |
| SMS | `escalated` or `raised` as critical, and every `repeated`: `security.alert_critical` to each admin in `monitor.oncall_admin_ids`, within 2 minutes of the breach, at most `monitor.sms_max_per_hour` (6) per person. `resolved`: one `security.alert_resolved` to each admin who received a critical SMS for that alert |
| Timing | At once; SMS has no quiet hours |
| Cost owner | Platform; counts against the SMS cap but is never refused by it (BR-NTF-01) |
| Retry | SMS class `transactional`; a repeat that falls due while an earlier SMS is still retrying is skipped |
| Dedupe subject | In-app `{system_alert_id}:{event}`; SMS `{system_alert_id}:critical:{repeat_no}` and `{system_alert_id}:resolved` |
| Route | PG-D23 at the alert |

| Key | Channel | Locale | Title | Body | Variables |
|---|---|---|---|---|---|
| `admin.alert_raised` | in_app | bn | {severity_label}: {title} | শুরু {time}। মান {value}, সীমা {threshold}। দেখে "দেখছি" চাপুন। | severity_label, title (T1), time, value, threshold |
| `admin.alert_raised` | in_app | en | {severity_label}: {title} | Started {time}. Value {value}, threshold {threshold}. Check it and press "Acknowledge". | same |
| `admin.alert_resolved` | in_app | bn | ঠিক হয়েছে: {title} | {time}-এ ঠিক হয়েছে; মোট {duration}। | title, time, duration |
| `admin.alert_resolved` | in_app | en | Resolved: {title} | Resolved at {time}; lasted {duration}. | same |
| `admin.oncall_empty` | in_app | bn | অন-কল তালিকা খালি | অন-কল তালিকায় কেউ নেই, তাই জরুরি সতর্কতার SMS কেউ পাবেন না। PG-D03-এ অন্তত একজন যোগ করুন। | — |
| `admin.oncall_empty` | in_app | en | On-call list empty | Nobody is on the on-call list, so no one will get critical alert SMS. Add at least one person on PG-D03. | — |
| `security.alert_critical` | sms | bn, en | — | §7.5 (MSG-M26.03-01) | app, title, duration |
| `security.alert_resolved` | sms | bn, en | — | §7.5 (MSG-M26.03-02; English with "-") | app, title |

`{severity_label}`: "সতর্কতা" / "Warning" or "জরুরি" / "Critical". The title in an SMS is truncated as T1 (§7.5); the English titles are made GSM-7 safe by FR-NTF-16.

#### NTF-31 · Backup problem (admin; SMS to on-call when critical)

| Kind | Source | Severity | Title text |
|---|---|---|---|
| `wal_late` | `backup.check` (FR-M26.02-06): WAL age over `backup.wal_warn_minutes` (10) or `backup.wal_critical_minutes` (15) | Warning, then critical | MSG-M26.02-01 |
| `base_missing` | Last base backup older than `backup.base_max_age_hours` (26) | Critical | MSG-M26.02-02 |
| `restore_failed` | Monthly restore test failed (FR-M26.02-07) | Critical | MSG-M26.02-03 |
| `test_overdue` | No passed restore test younger than 35 days (FR-M26.02-08) | Warning | MSG-M26.02-05 |
| `drill_overdue` | No passed DR drill younger than 100 days (FR-M26.02-08) | Warning | MSG-M26.02-06 |
| `restore_slow` | A restore step over `backup.restore_slow_minutes` in two tests in a row | Warning | MSG-M26.02-13 |

| Item | Specification |
|---|---|
| Delivery | Raised as an M26.03 system alert of group `backup`, so the events, SMS, repeat, dedupe and templates are exactly those of NTF-30, with the MSG-M26.02 text as `{title}` |
| Admin in-app recipient | Holders of `admin.backup.view` (Super, Operations) |
| SMS recipient | `monitor.oncall_admin_ids` for critical kinds |
| Route | PG-D23, backup tab |

#### NTF-32 · Data export ready or failed

| Item | Specification |
|---|---|
| Raised by | The export job of M26.07 ends: `ready` (MSG-M26.07-02) or `failed` (MSG-M26.07-04). Scope added here: the Owner's audit-log export (M02.05, scope `audit_log` of M26.07, Part 5b correction), which Part 2a described as "an in-app notice links to the file" without an ID |
| Recipient | The user who requested the export |
| Channel | In-app and push (push without details) |
| Group, opt-out | `system`; non-urgent |
| Dedupe subject | `{export_id}:{status}` |
| Storage | `business_id` = the exported business for scope `business` and `audit_log`; NULL for a personal export |
| Route | PG-A68 (app), PG-W24 (personal, web), PG-W21 audit log (audit export) |

| Key | Channel | Locale | Title | Body | Variables |
|---|---|---|---|---|---|
| `export.ready_push` | push | bn | — | {app}: আপনার চাওয়া ফাইল তৈরি হয়েছে | app |
| `export.ready_push` | push | en | — | {app}: the file you asked for is ready | app |
| `export.failed_push` | push | bn | — | {app}: আপনার চাওয়া ফাইল তৈরি করা যায়নি | app |
| `export.failed_push` | push | en | — | {app}: the file you asked for could not be made | app |
| `export.ready` | in_app | bn | ফাইল তৈরি | আপনার তথ্যের ফাইল তৈরি। {date} পর্যন্ত নামানো যাবে। (MSG-M26.07-02) | date |
| `export.ready` | in_app | en | File ready | Your data file is ready. You can download it until {date}. | date |
| `export.failed` | in_app | bn | ফাইল তৈরি হয়নি | ফাইল তৈরি করা যায়নি। একটু পরে আবার চেষ্টা করুন। (কোড: {trace}) (MSG-M26.07-04) | trace |
| `export.failed` | in_app | en | File not made | The file could not be made. Please try again later. (Code: {trace}) | trace |

#### NTF-33 · Breach notice

| Sub-event | Recipient | Channels (`channels_sent`) | Templates |
|---|---|---|---|
| `user` | An affected user | `in_app` (pinned), `push`, `sms` | In-app MSG-M26.08-07 (title) and MSG-M26.08-08 (body); push MSG-M26.08-09; SMS `security.breach_notice` (MSG-M26.08-10) |
| `owner_parties` | The Owner of a business whose parties are affected (FR-M26.08-10) | `owner_in_app` (pinned) | MSG-M26.08-11 |
| `guardian` | The guardian of an affected minor, on the guardian number on record (FR-M26.08-12) [PROPOSED, OI-146] | `guardian_sms` | `security.breach_notice_guardian` |

| Item | Specification |
|---|---|
| Raised by | A Super admin approves the notice with step-up after the lawyer review is recorded (M26.08 step 7) |
| Timing | In waves of `breach.notice_batch_per_minute` (1,000) per minute (FR-M26.08-11); SMS that do not fit the day's cap wait for the next day (MSG-M26.08-15) |
| Group, opt-out | `security`; cannot be switched off; urgent |
| Cost owner | Platform; 2 segments per SMS in Bangla (§7.5) |
| Pinned | The in-app item stays on top of the inbox until read (`pinned`, Part 5b) |
| Dedupe subject | `{incident_id}:{subject_id}:{sub_event}` |
| Preconditions | `support.phone` is set and at most 11 digits (BR-NTF-05) [PROPOSED]; the preview on PG-D21 shows both SMS texts with their segment counts |
| Route | The pinned item itself (full text) |

| Key | Channel | Locale | Title | Body | Variables |
|---|---|---|---|---|---|
| `security.breach_notice` | push | bn | — | {app}: আপনার তথ্য নিয়ে একটি নিরাপত্তা নোটিশ আছে। অ্যাপ খুলে দেখুন। (MSG-M26.08-09) | app |
| `security.breach_notice` | push | en | — | {app}: there is a security notice about your data. Open the app to read it. | app |
| `security.breach_notice` | in_app | bn | আপনার তথ্য নিয়ে জরুরি নিরাপত্তা নোটিশ (MSG-M26.08-07) | MSG-M26.08-08 | what_happened, what_data, what_we_did, what_you_can_do, support_phone |
| `security.breach_notice` | in_app | en | Urgent security notice about your data | MSG-M26.08-08 (English) | same |
| `security.breach_owner_parties` | in_app | bn | পক্ষের তথ্য নিয়ে নিরাপত্তা নোটিশ | MSG-M26.08-11 | n, what_data, names (T1), what_happened |
| `security.breach_owner_parties` | in_app | en | Security notice about your parties | MSG-M26.08-11 (English) | same |

The in-app body may exceed 500 characters only for `security.breach_notice` and `security.breach_owner_parties`, up to 2,000 characters [PROPOSED]: each of its four parts is already limited to 400 characters per language (M26.08), which with the labels and `{names}` can pass 500. This is an exception to FR-NTF-08 and to the 500-character body limit of M22.03 (correction).

#### NTF-34 · Breach incident (admin; SMS to Super and on-call)

| Event | Admin in-app | SMS | Template |
|---|---|---|---|
| `opened` | Yes | Yes, to every Super admin and every on-call admin | In-app MSG-M26.08-01; SMS `security.breach_admin` (MSG-M26.08-02) with `{severity}` "অজানা" / "unset" before triage |
| `severity_raised` to high or critical | Yes | Yes, same recipients | In-app `admin.breach_severity`; SMS `security.breach_admin` |
| `deadline_reminder` at 50%, 75% and 90% of `breach.report_deadline_hours` | Yes | No | MSG-M26.08-03. While `breach.report_deadline_hours` is empty (OI-146) no reminder is sent |
| `reopened` | Yes | No | MSG-M26.08-16 |

| Item | Specification |
|---|---|
| Admin in-app recipient | Holders of `admin.breach.view` (Super, Operations) |
| Cost owner | Platform; counts against the SMS cap but is never refused by it (BR-NTF-01) |
| Dedupe subject | `{incident_id}:{event}:{severity or percent or reopen_no}` |
| Route | PG-D21, breach log, at the incident |

| Key | Channel | Locale | Title | Body | Variables |
|---|---|---|---|---|---|
| `admin.breach_opened` | in_app | bn | সম্ভাব্য ডেটা লঙ্ঘন | নতুন সম্ভাব্য ডেটা লঙ্ঘন: {ref} — {summary} (MSG-M26.08-01) | ref, summary (T1) |
| `admin.breach_opened` | in_app | en | Possible data breach | New possible data breach: {ref} — {summary} | same |
| `admin.breach_severity` | in_app | bn | লঙ্ঘনের মাত্রা বেড়েছে | {ref}-এর মাত্রা এখন {severity} | ref, severity |
| `admin.breach_severity` | in_app | en | Breach severity raised | {ref} severity is now {severity} | same |
| `admin.breach_deadline` | in_app | bn | জানানোর সময় কমছে | {ref}: কর্তৃপক্ষকে জানানোর সময় বাকি {hours} ঘণ্টা (MSG-M26.08-03) | ref, hours |
| `admin.breach_deadline` | in_app | en | Reporting time running out | {ref}: {hours} hours left to report to the authority | same |
| `admin.breach_reopened` | in_app | bn | লঙ্ঘন আবার খোলা | {ref} আবার খোলা হয়েছে: {reason} (MSG-M26.08-16) | ref, reason (T1) |
| `admin.breach_reopened` | in_app | en | Incident reopened | {ref} has been reopened: {reason} | same |

#### NTF-35 · After a production restore

| Item | Specification |
|---|---|
| Raised by | M26.02 after a production restore (FR-M26.02-16): businesses with server-side changes (web entries, settings, lock date, staff changes) in the lost window, found from the application logs |
| Recipient | The Owner of each affected business |
| Channel | In-app and push |
| Timing | After service is back, when the Operations admin confirms the list (Part 5b recovery step 8); urgent [PROPOSED] |
| Group, opt-out | `system` |
| Dedupe subject | `{restore_id}:{business_id}` |
| Route | PG-A47 filtered to the window |

| Key | Channel | Locale | Title | Body | Variables |
|---|---|---|---|---|---|
| `system.restore_push` | push | bn | — | {app}: সার্ভার মেরামতের পর একটি জরুরি খবর আছে। অ্যাপ খুলে দেখুন। | app |
| `system.restore_push` | push | en | — | {app}: important news after a server repair. Open the app to check. | app |
| `system.post_restore` | in_app | bn | সার্ভার মেরামতের পর দেখে নিন | {from} থেকে {to}-এর মধ্যে ওয়েবে বা সেটিংসে করা কিছু কাজ সার্ভারে নেই। মিলিয়ে দেখে আবার দিন। ফোনের এন্ট্রি নিজে থেকেই আবার পাঠানো হয়েছে। (MSG-M26.02-10) | from, to |
| `system.post_restore` | in_app | en | Check after the server repair | MSG-M26.02-10 (English) | same |

#### NTF-36 · Business AI limit

| Item | Specification |
|---|---|
| Raised by | M36.07: the business's monthly AI requests reach ⌈limit × `ai.warn_percent` ÷ 100⌉ and the limit, each once per business-month (`warned_80_at`, `warned_100_at`) |
| Recipient | Holders of `ai.assistant.usage.view_members` |
| Channel | In-app and push (percent and counts only) |
| Group, opt-out | `system`; non-urgent |
| Dedupe subject | `{business_id}:{YYYY-MM}:{80 or 100}` |
| Route | PG-A63, card `ai.assistant` |

| Key | Channel | Locale | Title | Body | Variables |
|---|---|---|---|---|---|
| `ai.limit_push` | push | bn | — | {app}: এই মাসের AI এন্ট্রির {percent}% ব্যবহার হয়েছে | app, percent |
| `ai.limit_push` | push | en | — | {app}: {percent}% of this month's AI entries are used | app, percent |
| `ai.limit_warning` | in_app | bn | AI এন্ট্রির সীমা | এই মাসের AI এন্ট্রির {percent}% ব্যবহার হয়েছে ({used}/{limit})। {date} থেকে আবার শুরু হবে। (MSG-M36.07-04) | percent, used, limit, date |
| `ai.limit_warning` | in_app | en | AI entry limit | {percent}% of this month's AI entries are used ({used}/{limit}). It starts again on {date}. | same |

#### NTF-37 · AI admin alerts

| Kind | Source | Recipient | Body (bn / en) | Dedupe subject |
|---|---|---|---|---|
| `provider_failover` | M36.01 circuit breaker, fallback in use | Super, Rollout | MSG-M36.01-13 | `{provider}:{down_since}` |
| `provider_down_no_fallback` | M36.01, no usable fallback | Super, Rollout | MSG-M36.01-14 | `{provider}:{down_since}` |
| `masking_anomaly` | Output scan masked something (FR-M36.01-16) | Super, Rollout | MSG-M36.01-15, plus "অনুরোধ {request_id}" / "request {request_id}" | `{request_id}` |
| `masking_gap` | Reviewer verdict (FR-M36.08-08) | Super, Rollout | MSG-M36.08-05, plus the request ID | `{request_id}:gap` |
| `price_missing` | No price for the model (FR-M36.01-19) | Super, Finance | MSG-M36.01-16 | `{model}:{dhaka_date}` |
| `budget_warning` | Platform budget at `ai.budget_warn_percent` (FR-M36.07-10) | Super, Finance | MSG-M36.07-07 | `budget:{YYYY-MM}:warn` |
| `budget_reached` | Platform budget used up | Super, Finance | MSG-M36.07-08 | `budget:{YYYY-MM}:reached` |
| `quality_below_target` | Nightly job, BR-M36.08-03 | Super, Rollout | MSG-M36.08-01 | `quality:{feature}:{dhaka_date}` |
| `failure_rate_high` | Nightly job, BR-M36.08-03 | Super, Rollout | MSG-M36.08-02 | `failure:{feature}:{dhaka_date}` |
| `canary_worse` | Nightly job, BR-M36.08-03 (no MSG existed) | Super, Rollout | ক্যানারি সংস্করণ {version}-এর বদল-ছাড়া হার {canary_rate}%, চালু সংস্করণের {active_rate}%-এর চেয়ে {gap} পয়েন্ট কম / Canary version {version} has an unchanged rate of {canary_rate}%, {gap} points below the active version's {active_rate}% | `canary:{version}:{dhaka_date}` |
| `latency_high` | Nightly job, BR-M36.08-03 (no MSG existed) | Super, Rollout | গত দিনে ৯০% AI অনুরোধে {value} ms পর্যন্ত লেগেছে (লক্ষ্য {target} ms) / Over the last day 90% of AI requests took up to {value} ms (target {target} ms) | `latency:{dhaka_date}` |
| `review_queue_ready` | Weekly sampler | Super, Rollout | MSG-M36.08-03 | `review:{week}` |

Channel: admin in-app only. Title: "AI: {kind_label}" / "AI: {kind_label}". Route: PG-D18. Bodies carry no business or user names (FR-NTF-11).

#### NTF-38 · Entry posted after the lock date (new)

The posting rule BR-POST-08 (Part 1), FR-M13.11 and AC-M13.11-05 promise that "the owner receives an in-app notification" (MSG-M13.11-01) when an offline entry dated on or before the lock date is posted on the day after it. No NTF ID was reserved for it.

| Item | Specification |
|---|---|
| Raised by | The posting service (M13.11) commits an entry with `posted_late = true` |
| Recipient | The Owner of the business |
| Channel | In-app only [PROPOSED]; no push, because it needs no action that day |
| Batching | One item per voucher; when one sync batch posts more than 5 vouchers late, one summary item replaces them [PROPOSED] |
| Group, opt-out | `system`; non-urgent |
| Dedupe subject | `{voucher_id}`; summary `{batch_id}:late` |
| Route | PG-A47 at the voucher; summary: PG-A47 filtered to `posted_late` |

| Key | Locale | Title | Body | Variables |
|---|---|---|---|---|
| `ledger.posted_late` | bn | বন্ধ হিসাবের পরে উঠেছে | {number}: {date}-এর হিসাব বন্ধ ছিল, তাই এই এন্ট্রি {posted_date} তারিখে হিসাবে উঠেছে (MSG-M13.11-01) | number, date, posted_date |
| `ledger.posted_late` | en | Posted after the lock date | {number}: accounts for {date} were closed, so this entry was posted on {posted_date} | same |
| `ledger.posted_late_many` | bn | বন্ধ হিসাবের পরে উঠেছে | {n}টি এন্ট্রির তারিখের হিসাব বন্ধ ছিল, তাই সেগুলো {posted_date} তারিখে হিসাবে উঠেছে | n, posted_date |
| `ledger.posted_late_many` | en | Posted after the lock date | {n} entries were dated in closed accounts, so they were posted on {posted_date} | same |

Example (AC-M13.11-05): lock date 30/11/2026; a sale made offline on 28/11/2026 arrives on 09/12/2026; the owner gets "SL-26-M3XR-0001: ২৮/১১/২০২৬-এর হিসাব বন্ধ ছিল, তাই এই এন্ট্রি ০১/১২/২০২৬ তারিখে হিসাবে উঠেছে" (what-if number from সেলিম's phone M3XR; not a storyline sale, since SL-26-K7Q2-0042 is the storyline sale of 09/12).

### 7.7 Scope extensions consolidated

Every "NTF-xx (scope)" row of Parts 2b to 5b, and those added here, with where it is specified:

| ID | Scope added | Part | Specified in |
|---|---|---|---|
| NTF-01 | Guardian consent OTP | 2b | NTF-01, `otp.guardian` |
| NTF-01 | Business data export OTP (`data_export`); account deletion and number release purposes named | 6 (here) | BR-NTF-06 |
| NTF-03 | Review approved or rejected (dormant recovery, number release; "Claimant notified by SMS", M01.06) | 6 (here) | NTF-03 sub-events |
| NTF-07 | Deletion cancelled: in-app to members | 6 (here) | NTF-07 |
| NTF-10 | Stock value mismatch; schedule job failed | 3a | NTF-10 kinds |
| NTF-10 | Party balances rebuilt | 3b | NTF-10 kinds |
| NTF-10 | Policy publish failed; `ai_notice` missing; pilot module with no target | 5a | NTF-10 kinds |
| NTF-10 | Report did not reconcile; location statistics failed or late | 5a | NTF-10 kinds (figures moved to the audit event, FR-NTF-19) |
| NTF-10 | Export failures; export check mismatch | 5b | NTF-10 kinds |
| NTF-10 | Business type without chart-of-accounts template (M04.06) | 6 (here) | NTF-10 kind `template_missing` |
| NTF-12 | Non-blocking policy notice | 5a | NTF-12 `policy.updated_notice` |
| NTF-16 | Changes waiting to be matched | 4a | NTF-16 `conflict_waiting` |
| NTF-18 | Loan and দাদন instalments to pay | 4b | NTF-18 |
| NTF-20 | Pay-day total net of advances from MS3 | 4a | NTF-20 |
| NTF-32 | Audit-log export (M02.05) | 6 (here) | NTF-32 |

### 7.8 Ideas not specified for R1

These are not R1 notifications, because no R1 sub-module raises them. They are recorded as suggestions in OI-160 and are not to be built without a decision:

| Idea | Why it might help | Related |
|---|---|---|
| Push and in-app (instead of SMS) for a staff invite when the invited number already has an account | Saves SMS cost; reaches the person in the app | OI-45 |
| Reminder for a missed lease or loan payment (`lease_due`, `loan_due` occurrences that become `missed`) | NTF-14 covers missed tasks only; a missed payment matters more | M41.03, NTF-18, NTF-26 |
| Notice to verification admins when a new village is proposed | Proposals may wait unseen on PG-D07 | M03.07 |
| A reason for the business in NTF-11 (suspension), separate from the admin's internal reason | Owners will ask why | M24.02 |
| Completion SMS of NTF-07 at 07:00 instead of 03:00 | Avoids a night-time SMS; but keeps the number in the encrypted job 4 more hours | M01.05 |
| Per-user reminder time | Fixed 07:00 may not suit everyone | OI-68 |
| Dues reminders to parties by SMS | Already OI-122 | OI-122, M22.06 (R2) |
| Weather and crop-calendar alerts by SMS or push | R4 (M28.01, M28.02) | Plan |

## 8. Integrations

This section lists every external service R1 depends on (INT-01 to INT-11), what the platform sends to it, what the client must obtain before it can be used, how the platform behaves when it fails, and what drives its cost. No vendor is chosen in this SRS. Each block gives options and the open issue or legal task that decides; the decision is recorded in the processor register (BR-M26.06-05) and the §12 Approval register (Part 6c). Services that only R2 or later need are listed in §8.4.

### 8.1 Rules for every integration

FR-INT-01. Each external service shall be called only through a platform interface (adapter): `SmsSender` and its provider adapters (INT-01), `Notifier` and the push adapter (INT-02), the framework's S3-compatible filesystem disk (INT-03), `AiProvider` (INT-04), `SpeechToText` (INT-05). An architecture test shall fail the build when application code outside the adapter uses a vendor SDK or calls a vendor endpoint (as FR-M22.01-01 and FR-M22.02-01 already require for SMS and push).

FR-INT-02. Settings shall name an adapter by a neutral key (`provider_a`, `provider_b`, `self_hosted`, as in M36.01), never by a vendor name used as logic. Changing vendor shall need a deployed adapter and a settings change, and no data migration.

FR-INT-03. Credentials (API keys, secrets, service-account keys, webhook secrets, access keys) shall be kept only in the secret store (INT-11, FR-M26.01-04). They shall never be written to `platform_settings`, the database, the repository, a log, an error report or an admin screen. Each environment shall have its own credentials, and production credentials shall never be used outside production.

FR-INT-04. Every credential shall be replaceable without downtime: the adapter reads it from the secret store when a worker starts, and a rotation is a new secret plus a rolling restart. Credentials shall be rotated at least once a year, and at once when a person with access leaves or a leak is suspected [PROPOSED].

FR-INT-05. An integration that receives personal data shall not be switched on in production until its row in the processor register (BR-M26.06-05) records the data sent, the location, the retention, the contract or data processing terms and the approver. Where the service is outside Bangladesh, the row also needs the G2 answer (OI-03) [BLOCKED-G2].

FR-INT-06. Every outbound call shall have an explicit timeout. Retries shall be made only for calls that are idempotent or carry a dedupe reference, with the delays given in the block. A circuit breaker shall stop calls to a failing service for a set time, so a slow vendor cannot exhaust the queue workers.

FR-INT-07. Every inbound callback (webhook) shall be verified (provider signature, or shared secret plus IP allow-list), shall be idempotent, shall answer 200 within 2 seconds and process the content in a queued job, and shall ignore unknown references (as FR-M22.01-10).

FR-INT-08. Payloads shall carry only the fields listed under "Data sent" in the block. Logs of requests and answers shall pass through the M26.01 masker; full mobile numbers, OTP codes and credentials shall never be logged.

FR-INT-09. Each adapter shall have a fake for automated tests. Continuous integration shall never call a real vendor. Non-production environments shall use the vendor's sandbox when one exists, and otherwise the fake or a log-only mode (as `sms.mode = log`).

FR-INT-10. Each integration shall report its call count, error rate and latency to the M26.03 metrics, so its failures appear on PG-D23 and raise the alert named in its block.

FR-INT-11. Each integration shall allow leaving the vendor without loss: data held by the vendor (files, backups, logs) can be exported in a standard format, as the hosting checklist requires (BR-M26.06-06).

### 8.2 Integration register

| ID | Service | Used by | Release, milestone | Personal data sent | Location | Decided by |
|---|---|---|---|---|---|---|
| INT-01 | SMS gateway (primary and optional secondary) | M22.01; NTF-01, -02, -03, -07, -13, -30, -31, -33, -34 | R1, MS1 | Yes: mobile numbers; names in invite, guardian and admin texts | Recorded in the processor register | OI-27, OI-53, LEG-05 |
| INT-02 | Push transport (FCM proposed) | M22.02; every push of §7 | R1, MS2 | Pseudonymous: device token, notification and business IDs, lock-safe text | Outside Bangladesh [BLOCKED-G2] | Plan tech stack (proposal), OI-03, OI-161 |
| INT-03 | S3-compatible object storage | M34.01, M25.02, M05.04, M26.07, M26.08, M13.06 and M23 exports, M22.01 usage export, M26.02 file copy | R1, MS2 (attachments); MS1 if MS1 exports need it | Yes: photos and documents, export files | [BLOCKED-G2] | OI-03, OI-161, OI-65 |
| INT-04 | AI model provider | M36.01, M36.02 | R1, MS4 beta (pilot only) | Yes, masked text (OI-150) | [BLOCKED-G2] | OI-147, OI-150, LEG-14, G2, G7 |
| INT-05 | Bangla speech-to-text | M36.01, M36.02 | R1, MS4 beta | Yes: voice audio, unmasked (OI-150) | [BLOCKED-G2] | OI-147, OI-150, LEG-14, G2, G7 |
| INT-06 | Backup storage and backup tooling | M26.02 | R1, MS1 (set up with hosting); tests from MS4 | Yes: complete database and file copies, encrypted | Two failure zones [BLOCKED-G2] | OI-139, OI-140, OI-03 |
| INT-07 | Log store and metrics | M26.03 | R1, MS1 (logs) [PROPOSED]; MS4 (alert rules) | Pseudonymous: IDs, IP addresses, masked errors | [BLOCKED-G2] | OI-140 |
| INT-08 | Error and crash reporting | M26.03 (FR-M26.03-06), M25.07 | R1, MS1 [PROPOSED] | Pseudonymous: device and user IDs, stack traces (scrubbed) | [BLOCKED-G2] | OI-140 |
| INT-09 | External uptime check | M26.03, M26.02 (RTO clock) | R1, MS4 | No | Any | OI-140, OI-141, OI-142 |
| INT-10 | Google Play (distribution, in-app updates, Play services on the phone) | M25.07, M01.01 (SMS auto-read), M01.05 (deletion link), INT-02 | R1, MS1 (internal track), MS4 (public) | None from the server; Google's own processing on the phone [UNVERIFIED] | Google | LEG-10, AUD A-10, OI-10, OI-46 |
| INT-11 | Secret manager | FR-M26.01-04, FR-M26.02-05, every INT | R1, MS1 | No (keys only) | With the hosting [BLOCKED-G2] | OI-03, OI-161 |

### 8.3 Integration specifications

#### INT-01 · SMS gateway

| Item | Specification |
|---|---|
| Purpose | Send every platform SMS: OTP codes and the transactional SMS of §7 (FR-NTF-02) |
| Release | R1, MS1: registration cannot work without it |
| Interface | `SmsSender` (M22.01) → provider adapter `send(to_e164, text, encoding, sender_id, client_ref)` returning the provider reference; delivery reports at `POST /webhooks/sms/{provider}` (FR-M22.01-10); a balance or usage query if the provider offers one |
| Data sent | Recipient number in E.164 form (only inside the encrypted job); rendered text; sender ID; the `notifications.id` as client reference. Texts never contain amounts (BR-M22.01-09) |
| Personal data | Yes: mobile numbers; in some texts a person's name (inviter, minor) or a business name |
| Location | The provider's; recorded in the processor register (BR-M26.06-05) |
| The client must provide | (1) An SMS gateway account with API access (LEG-05, MS1). (2) An approved sender ID; a masking sender ID needs a registered company and trade licence (AUD A-09 [UNVERIFIED], LEG-05 depends on LEG-01). (3) API credentials per environment. (4) The webhook secret or signing key, and the provider's source IP list for the allow-list. (5) The price per segment from the contract, for `sms.cost_per_segment_bdt` (OI-27). (6) The daily volume commitment, if the contract has one. (7) A second provider account if OI-53 decides so. (8) The QA numbers for `sms.test_allowlist` |
| Sandbox | Depends on the vendor. Without one: `sms.mode = log` everywhere except production, real sends only to `sms.test_allowlist` (FR-M22.01-12), and the adapter fake in CI |
| Failure handling | Timeout 8 s. OTP: one failover resend through the secondary after 10 s, give up after 30 s. Transactional: retries after 1, 5 and 15 minutes; none for an invalid number. Circuit breaker: 5 failures in 2 minutes mark the provider down for 5 minutes and raise NTF-09; with no fallback, MSG-M22.01-04. No report after 24 hours → "unknown" on PG-D19 (BR-M22.01-05, -08) |
| Monitoring | PG-D19 (messages, segments, delivered %, failures by reason, cost); NTF-08, NTF-09; the delivery-rate alert threshold is OI-53 |
| Cost driver | Segments per day: OTP volume (sign-ups, new devices, recoveries), invites (OI-45), security notices, admin on-call SMS, breach waves. Bangla text is UCS-2, so most transactional SMS cost 2 segments (§7.5). Caps: `sms.daily_cap_segments`, `otp.daily_sms_cap` (OI-27). No price is assumed |
| Settings | `sms.mode`, `sms.primary_provider`, `sms.secondary_provider`, `sms.sender_id`, `sms.daily_cap_segments`, `sms.cost_per_segment_bdt`, `sms.otp_failover_after_seconds`, `sms.retry_minutes`, `sms.max_segments_default`, `sms.test_allowlist`; new: `sms.app_link`, `otp.sms_hash`, `app.name_bn`, `app.name_en` |
| Options (not chosen) | (a) A Bangladeshi A2P SMS aggregator with an API, Unicode Bangla, delivery reports and an OTP route. (b) A mobile operator's own bulk SMS API. (c) Both, one as OTP failover (OI-53). Selection criteria: approved masking sender ID, Bangla delivery on every operator, delivery reports, OTP latency, uptime, price per segment, contract terms on data |
| Open issues | OI-27, OI-53, OI-46, OI-45, OI-158, OI-159; LEG-05, LEG-01 |

Acceptance checks:
- AC-INT-01-01. Given `sms.mode = live` and a Bangla OTP for a number on each mobile operator present in the pilot area, when codes are requested, then each arrives within 10 seconds at p95 with the approved sender ID and a 1-segment UCS-2 body [PROPOSED target, DISC-09].
- AC-INT-01-02. Given the primary provider does not answer an OTP request within its 8-second timeout, when the failover runs 10 seconds after the first try (BR-M22.01-05), then the code is sent once through the secondary, and the row shows both attempts.
- AC-INT-01-03. Given a forged delivery report without a valid signature or from an address not in the allow-list, when it is posted to the webhook, then it is refused and no row changes.

#### INT-02 · Push transport

| Item | Specification |
|---|---|
| Purpose | Wake the Android app with a data message so it shows a lock-safe notification and fetches the in-app item (M22.02) |
| Release | R1, MS2 (M22.02); earlier per OI-156 |
| Interface | Server → the transport's HTTP API with an OAuth2 service account (FCM HTTP v1 for `push.provider = fcm`); the app obtains a token from the transport's SDK and sends it with `PUT /me/devices/current/push-token`; tokens reported invalid are cleared (FR-M22.02-08) |
| Data sent | Device push token; the payload `{nid, b, route, text}` (FR-M22.02-04): notification ID, business ID, route key and the lock-safe text; TTL 24 hours; priority high for urgent IDs (BR-NTF-03), normal otherwise [PROPOSED] |
| Personal data | Pseudonymous: the token identifies a device; IDs are UUIDs; the text has no names, amounts or numbers |
| Location | FCM runs outside Bangladesh [BLOCKED-G2]; it is listed in the processor register (BR-M26.06-05) |
| The client must provide | (1) A Firebase project (or the chosen transport's account) owned by the organisation's account, one for staging and one for production [PROPOSED]. (2) A service account allowed only to send messages; its key goes to the secret store. (3) The app configuration file of each project for the build. (4) Agreement to the transport's terms, checked against G2 |
| Sandbox | No separate sandbox; the staging project and test devices; `notifications.test_recipients` outside production (FR-NTF-14) |
| Failure handling | Retries after 1, 5 and 15 minutes; `UNREGISTERED` or `INVALID_ARGUMENT` clears the token; quota and server errors are retried; the in-app row always exists, and reminders also have local alarms on the phone (BR-M22.02-08). A push backlog shows in the queue age rule (`queue.oldest_age`, NTF-30) |
| Cost driver | No per-message fee to the platform is expected [UNVERIFIED, confirm in the terms]; the cost is server work, bounded by `push.max_per_user_per_day` |
| Settings | `push.provider`, `push.quiet_hours`, `push.reminder_time`, `push.max_per_user_per_day`, `notifications.inbox_cache`, `notifications.test_recipients` |
| Options (not chosen) | (a) FCM, named in the Plan tech stack and as the default of `push.provider` (proposal); it is the push channel of Android phones with Google Play services. (b) No remote push: in-app inbox fetched when the app opens, plus local alarms for reminders; security and suspension notices would then rely on SMS and the next app open. (c) A self-hosted push channel; Android background limits make it unreliable [UNVERIFIED]. If G2 does not allow (a), (b) is the fallback |
| Open issues | OI-03 (G2), OI-161, OI-68, OI-156 |

Acceptance checks:
- AC-INT-02-01. Given a stock shortage for রহিম, when the push is sent, then the transport receives exactly the keys `nid`, `b`, `route` and `text`, and `text` contains no item name or quantity.
- AC-INT-02-02. Given the transport answers `UNREGISTERED` for a device, when the push job handles it, then that device's `push_token` is NULL and the push is not retried.

#### INT-03 · Object storage

| Item | Specification |
|---|---|
| Purpose | Keep photos and files outside the database: attachments and documents (M34.01, M05.04), uploads from phones (M25.02), export files (M26.07, report exports of M13.06 and M23, SMS usage export of M22.01), breach report PDFs (M26.08), and the second copy of files (M26.02, `backup.storage_copy`) |
| Release | R1, MS2 (M34.01, M25.02); export files MS4 |
| Interface | S3-compatible API through the framework's filesystem disk. Phones upload with a pre-signed PUT URL valid 10 minutes, then call `…/complete` with SHA-256 and size (§3.0.16, M34.01); downloads use signed GET URLs issued after a permission check and valid 10 minutes (§3.0.16), except report export links (FR-M23.06-09) and the party list export link (FR-M10.01-14), which are valid `report.export_url_minutes` (default 15; Part 5a). The server never proxies file bytes, except to resize or scan when M34.01 says so |
| Data sent | File bytes (JPEG, PNG, WebP, PDF up to 10 MB; images resized to 1,600 px, quality 80); export files; object keys built from IDs only, never names or numbers [PROPOSED]; content type and checksum |
| Personal data | Yes: land deeds, receipts, ID-like documents, export files with names and numbers |
| Security | Private buckets only; no public URLs; encryption at rest by the service [PROPOSED]; separate buckets or prefixes per environment; the backup copy in a bucket the application cannot delete from (M26.02, object lock for `backup.immutable_days`) |
| Location | [BLOCKED-G2]; with the hosting (OI-03) |
| The client must provide | (1) The storage account in the allowed location. (2) Access keys per environment with least privilege: the application key (put, get, delete on its bucket); the replication or backup key (write to the backup bucket only, not held by the application servers, M26.02). (3) The bucket names and region. (4) The cost terms for stored GB, requests and download traffic |
| Sandbox | A staging bucket; an S3-compatible emulator in CI |
| Failure handling | Phone uploads retry by BR-M25.02-01 (30 s, 1 min 30 s, 3 min 30 s, 8 min 30 s, 23 min 30 s, then every 15 minutes) and raise NTF-17 after 7 days; server calls time out after 10 s and are retried twice [PROPOSED]; failed calls feed the `storage.errors` rule (1% warning, 10% critical, NTF-30); `/health/ready` checks storage (FR-M26.03-07). An entry is always saved without its photo when storage refuses (MSG-M34.01-05) |
| Cost driver | Stored GB (quota 1 GB per business [ASSUMPTION — OI-65]), number of requests, download traffic (exports with photos), the second copy |
| Settings | Quota (OI-65); `backup.storage_copy`; the bucket names in the infrastructure configuration |
| Options (not chosen) | (a) The hosting provider's object storage in the allowed location. (b) Self-hosted S3-compatible storage on the team's servers in the allowed location. (c) A large cloud provider's object storage, only if G2 allows data outside Bangladesh |
| Open issues | OI-03, OI-161, OI-65, OI-139 |

Acceptance checks:
- AC-INT-03-01. Given a signed download URL of a photo or file (§3.0.16) issued at 10:00, when it is used at 10:11, then the storage refuses it.
- AC-INT-03-02. Given the application's storage key, when it tries to delete an object in the backup bucket, then the call is refused.

#### INT-04 · AI model provider

| Item | Specification |
|---|---|
| Purpose | Turn a farmer's typed or transcribed sentence into an entry draft (M36.02) through `AiProvider::complete(AiPrompt)` (M36.01); later AI features of R2 reuse it (§8.4) |
| Release | R1, MS4 beta, pilot businesses only, after `ai_processing` consent; only if G2 (LEG-14) allows and the DISC-11 proof of concept (G7) passes |
| Interface | HTTPS API of the provider, behind the M36.01 gateway (checks, masking, limits, cost) |
| Data sent | Masked text: names that match a party, member or the user are replaced by placeholders; other names, places, crops, items and amounts are sent as typed (OI-150); the prompt version, the tool list and candidate references. Never a mobile number, ID number, business name or user ID |
| Personal data | Yes (unmatched names and free text may identify people) |
| Location | The provider's [BLOCKED-G2]; LEG-14 |
| The client must provide | (1) The provider account owned by the organisation, with billing. (2) API keys per environment, in the secret store (FR-M36.01-23). (3) Written terms: no training on the platform's data, retention not beyond 30 days, data location, sub-processors (OI-147 option a). (4) The price list for `ai.price.*` (no default prices exist). (5) The approval of the provider by a Super admin with step-up (`ai.approved_providers`, FR-M36.01-11) |
| Sandbox | The provider's test keys or a low-limit project in staging; the M36.08 evaluation set runs against staging; CI uses the fake adapter with recorded answers |
| Failure handling | Model timeout 6 s, whole call 12 s (`ai.llm_timeout_seconds`, `ai.timeout_seconds`); one retry; circuit breaker 5 failures in 120 s → down 300 s; fallback `ai.provider.fallback` if approved and it has an active prompt; otherwise `AI_UNAVAILABLE`. The user can always enter the record by hand (AI never blocks saving). Alerts NTF-37 |
| Cost driver | Tokens in and out × the prices (BR-M36.01-09); bounded by the business and user limits and the platform budget (OI-148); credit sales are R2 (G6) |
| Settings | `ai.provider.primary`, `ai.provider.fallback`, `ai.model.entry_draft` (OI-147), `ai.price.*`, `ai.usd_to_bdt`, `ai.llm_timeout_seconds`, `ai.timeout_seconds`, `ai.approved_providers` |
| Options (not chosen) | OI-147: (a) a commercial model API with written no-training and short-retention terms; (b) an open-weight model hosted by the team in an allowed location. Choose from the DISC-11 measures (Bangla accuracy, 5-second drafts, cost per draft) |
| Open issues | OI-147, OI-148, OI-149, OI-150; LEG-14; G2, G7 |

#### INT-05 · Bangla speech-to-text

| Item | Specification |
|---|---|
| Purpose | Turn a voice note into Bangla text for the AI entry (`SpeechToText::transcribe(AudioClip, 'bn-BD')`, M36.01, M36.02) |
| Release | R1, MS4 beta with INT-04 |
| Data sent | The audio clip as recorded (limits of M36.02) and the language code. The platform never stores the audio (FR-M36.01-04) |
| Personal data | Yes: a voice is personal data and the words may contain names; it is sent unmasked (OI-150) |
| Location | The provider's [BLOCKED-G2] |
| The client must provide | As INT-04, for the speech service: account, keys in the secret store, written terms on retention and training, price per audio minute for `ai.price.*` |
| Sandbox | Provider test keys; recorded clips of the DISC-11 PoC for regression tests; CI fake |
| Failure handling | Timeout 5 s (`ai.stt_timeout_seconds`); one retry; the same circuit breaker as INT-04; no second speech provider unless one is set; on failure the app asks the user to type (M36.02) |
| Cost driver | Audio seconds ÷ 60 × the price per minute (BR-M36.01-09) |
| Options (not chosen) | OI-147: (a) a commercial Bangla speech API; (b) a self-hosted open speech model in an allowed location; (c) Android's on-phone recogniser, which sends audio to the phone's own speech service, outside the platform's control |
| Open issues | OI-147, OI-150; LEG-14; G2, G7 |

#### INT-06 · Backup storage and backup tooling

| Item | Specification |
|---|---|
| Purpose | Make recovery within RPO 15 minutes and RTO 4 hours possible (M26.02): continuous WAL archiving (gap at most `backup.wal_archive_timeout_s`, 300 s), a daily base backup at 02:00, point-in-time recovery for 14 days, daily backups for 35 days, monthly backups for 6 months, a 14-day write-once lock, and a second copy of files (`backup.storage_copy`) |
| Release | R1, MS1 with the hosting; restore tests and drills from MS4 (pilot gate, FR-M26.02-18) |
| Interface | The database's archiving to backup storage, or the managed database's point-in-time recovery; the `backup.check` job reads the tool's status every 5 minutes (FR-M26.02-06); restore tests run into an isolated environment |
| Data sent | Complete database copies and file copies, encrypted with the backup key, which is separate from the data keys (M26.02) |
| Personal data | Yes, all of it |
| Location | Two different failure zones, both allowed by G2 (`backup.location_primary`, `backup.location_secondary`) [BLOCKED-G2] |
| The client must provide | (1) The backup storage in two failure zones with object lock. (2) Backup credentials held only by the backup system, never by the application servers. (3) The backup encryption key, kept in key escrow: the secret store plus an offline sealed copy held by two Super admins (FR-M26.02-05). (4) The isolated restore-test environment. (5) Named people for the monthly restore test and the quarterly DR drill (OI-141) |
| Sandbox | The monthly restore test is the test; staging has its own backup set |
| Failure handling | `backup.check` raises NTF-31: WAL age over 10 minutes (warning) and 15 minutes (critical), no base backup in 26 hours (critical), restore test failed (critical), tests or drills overdue (warning). The pilot cannot start without a first base backup (FR-M26.02-18) |
| Cost driver | Stored GB × the retention periods (OI-139), the second zone, download traffic during a restore, hours of the restore-test environment |
| Options (not chosen) | OI-140: (a) a managed database service with point-in-time recovery and the hosting provider's backup storage; (b) WAL archiving and backups run by the team with open-source tools, to object storage in the allowed location. A hot standby only if restore tests take more than 2 hours (OI-140) |
| Open issues | OI-139, OI-140, OI-141, OI-03 |

#### INT-07 · Log store and metrics

| Item | Specification |
|---|---|
| Purpose | Keep structured, masked logs off the database server (30 days; 90 days for request and access logs, BR-M26.03-04) and the metrics the alert rules of BR-M26.03-02 read |
| Release | R1, MS1 for logs [PROPOSED]; MS4 for the alert rules and PG-D23 (M26.03) |
| Data sent | Log lines with request ID, user and device IDs, route, status, duration, IP address and masked error text; metrics as numbers with labels (queue, rule, build) |
| Personal data | Pseudonymous IDs and IP addresses; masked by the M26.01 masker; never OTP codes, full numbers or amounts |
| Location | [BLOCKED-G2] (class `log` in the data register) |
| The client must provide | The log store and metrics service (hosted or run by the team), its ingestion credentials per environment, and read access for the admins who hold `admin.monitoring.view` |
| Sandbox | No vendor sandbox is needed: staging ships to its own store or index with its own credentials and a shorter retention; CI writes logs to local files and ships nothing [PROPOSED] |
| Failure handling | Logging never blocks a request. When the store is unreachable, the shipper buffers on the server's disk and sends later; the disk rule (`capacity`, 80% and 90%) warns before the buffer fills the disk |
| Cost driver | Log volume per day × retention; number of metric series |
| Options (not chosen) | OI-140: (a) the hosting provider's managed logging and metrics; (b) open-source log and metrics tools run by the team in the allowed location |
| Open issues | OI-140, OI-03 |

#### INT-08 · Error and crash reporting

| Item | Specification |
|---|---|
| Purpose | Collect server exceptions and app crashes; feed the `app.crash_free` rule and the error-tracking summary of M26.03 |
| Release | R1, MS1, from the first internal build [PROPOSED]; the `app.crash_free` rule from MS4 (M26.03) |
| Data sent | Stack traces, app build, Android version, device model, device UUID, user UUID, release; scrubbed before sending: no request bodies, names, mobile numbers or amounts (FR-M26.03-06) |
| Personal data | Pseudonymous |
| Location | [BLOCKED-G2] |
| The client must provide | The service account and one ingest key per app and environment; the key built into the app can only send events, not read them |
| Sandbox | A separate project or environment tag for staging and internal builds; in CI and automated tests the SDK is switched off and sends nothing [PROPOSED] |
| Failure handling | The SDK drops or queues events when offline or over its limit; it never blocks the app or a request |
| Cost driver | Events per month; retention |
| Options (not chosen) | OI-140: (a) a hosted error-tracking service; (b) a self-hosted open-source one in the allowed location; (c) for crash rates only, the store's own Android statistics (INT-10) [UNVERIFIED that they suffice for the `app.crash_free` rule] |
| Open issues | OI-140, OI-03 |

#### INT-09 · External uptime check

| Item | Specification |
|---|---|
| Purpose | Call `GET /health/ready` every 60 seconds from two places outside the hosting (M26.03 step 2); the `uptime.down` rule and the monthly uptime figure (OI-142) use its results |
| Release | R1, MS4 |
| Data sent | None: an HTTP GET of the public health endpoint, whose public answer is only `ok` or `unavailable` (FR-M26.03-07) |
| Personal data | No |
| The client must provide | The account with the check service; the list of on-call contacts for its own alerts (OI-141) |
| Sandbox | None needed: a check on the staging health endpoint, at a lower frequency, tests the set-up and the independent alert path; the `uptime.down` rule is tested in CI with recorded check results [PROPOSED] |
| Independent alert path | FR-INT-12. The uptime service shall alert the on-call admins through its own channel (its own SMS, voice call or e-mail) when the check fails from both places 3 times in a row, without depending on the platform [PROPOSED]. Reason: NTF-30 `uptime.down` is raised by the platform's own evaluator and sent through the platform's queue and SMS gateway, which are down in the outages that matter most (correction to M26.03) |
| Failure handling | If the check service itself fails, the platform sees no results; the rule `uptime.down` must not fire on missing data, and PG-D23 shows MSG-M26.03-21 |
| Cost driver | Number of checks and locations; the service's alert messages |
| Options (not chosen) | OI-140: (a) a hosted uptime service with two probe locations and its own SMS or call alerts; (b) two small probes run by the team at two places outside the hosting, with their own SMS account |
| Open issues | OI-140, OI-141, OI-142 |

#### INT-10 · Google Play

| Item | Specification |
|---|---|
| Purpose | Distribute the Android app (internal, closed and production tracks); in-app updates (FR-M25.07-04, store link as fallback); on the phone, Google Play services provide the push token (INT-02) and the SMS Retriever for OTP auto-read (OI-46) |
| Release | R1: internal track from MS1, public release with the pilot (MS4) |
| Data sent | The app bundle, store listing, the data safety form, the privacy policy link (PG-W23) and the account deletion link (PG-W22, AUD A-10). The server sends no user data to the store |
| Personal data | None from the platform; Google's processing of store and device data is under its own terms [UNVERIFIED] |
| The client must provide | (1) An organisation developer account (LEG-10, MS4); a D-U-N-S number, which takes time to obtain, and developer verification (AUD A-10 [UNVERIFIED]). (2) Play App Signing set up, with the upload key kept in the secret store, not in the repository. (3) A service account for publishing from CI [PROPOSED]. (4) The privacy policy and account deletion URLs (LEG-06, PG-W22, PG-W23). (5) The content rating and data safety answers. (6) Test accounts for the store review. (7) The registration fee [UNVERIFIED amount, not stated in the sources] |
| Sandbox | Internal and closed testing tracks; a new personal account has closed-test conditions (AUD A-10) |
| Failure handling | In-app update fails → the store link (FR-M25.07-04). A phone without Google Play services gets no push and no auto-read; the user types the OTP and sees notices in the inbox |
| Cost driver | The one-time registration fee; no per-install fee in R1 (no paid app or in-app purchase) |
| Options | R1 is Android only; iOS is OI-10 |
| Open issues | LEG-10, OI-10, OI-46 |

#### INT-11 · Secret manager

| Item | Specification |
|---|---|
| Purpose | Hold every key and credential: `DATA_ENC_KEY` and HMAC keys (M26.01), the backup key escrow (FR-M26.02-05), and the credentials of INT-01 to INT-10 |
| Release | R1, MS1 |
| Data held | Secrets only; no personal data |
| Location | With the hosting [BLOCKED-G2] |
| The client must provide | The hosting provider's secret manager, or an encrypted environment file readable only by the application (FR-M26.01-04); the names of the people allowed to read and change secrets; the offline sealed copy of the escrowed keys held by two Super admins |
| Access rules | Application servers read only their own secrets; backup credentials are not on application servers (M26.02); every read and change is logged by the secret store where it can; CI runs a secret scan that fails the build on a committed key (FR-M26.01-04) |
| Sandbox | No vendor sandbox: staging has its own store or file holding staging-only secrets (FR-INT-03); CI uses dummy values [PROPOSED] |
| Failure handling | If the store is unreachable when a process starts, the process does not start (fail closed) [PROPOSED]; running processes keep the secrets they loaded |
| Cost driver | Number of secrets and reads, usually small |
| Options (not chosen) | FR-M26.01-04: (a) the hosting provider's secret manager; (b) an encrypted environment file |
| Open issues | OI-03, OI-161 |

### 8.4 Integrations of later releases (not built in R1)

These are listed so that the R1 adapters do not block them. None is specified for R1.

| Integration | Release, milestone | Sub-modules | Purpose | Gate or legal task | Notes |
|---|---|---|---|---|---|
| Payment gateway and mobile wallets (bKash, Nagad, cards) | R2, MS7 | M18.03, M18.04 (escrow), M18.08 (settlement), M32.05 (subscription auto-payment) | Online payment for orders and subscriptions | G1; LEG-03, LEG-07 (merchant account before MS7) | Vendor not chosen; whether the platform may hold money is decided by the written legal answer (M18.08) |
| Manual payment check | R1, MS3 for SMS packs (Part 7 §7.11); fees R2, MS5 | M32.04 | Admin checks a bKash or bank reference | — | No API; admin work |
| Courier services | R2, MS8 | M19.04 (parcel, tracking, area mapping, COD remit), M18.07 (COD reconciliation), M24.09 (delivery agents) | Ship orders, track parcels, collect cash on delivery | LEG-08 (merchant account, API, written terms for farm goods) | One adapter per courier; weight limits and excluded goods per courier |
| E-mail sending | R2, MS5 | M34.02 (expiry reminders by SMS, push and e-mail); invoices of M32.03 if sent by e-mail | Reminders and documents by e-mail | Processor register; data location (G2) | No e-mail in R1 |
| Business-paid SMS and SMS credit | M22.06 R1, MS3 (Part 7 §7.7); M32.07 R2, MS5 | M22.06, M32.07 | Businesses send their own SMS and pay with credit | G6; LEG-13; LEG-05 for non-transactional SMS (AUD A-09 [UNVERIFIED]) | Reuses INT-01; the cost owner changes from the platform to the business |
| Order and payment notifications | R2, MS6 | M22.04 | Marketplace order and payment notices | — | Reuses INT-01 and INT-02 |
| Area messages | R2, MS9 | M22.05 | Messages to an area's users | LEG-05 (content and language rules, AUD A-09 [UNVERIFIED]) | Reuses INT-01 and INT-02 |
| AI on receipt photos, questions on the accounts, dues message drafts | R2, MS5 to MS7 | M36.03, M36.04, M36.05 | Image and text AI features | G2, LEG-14 | Extends INT-04 (an image-capable model for M36.03) |
| Weather forecast and crop-calendar alerts | R4 | M28.01, M28.02 | Forecasts and SMS or push alerts | Processor register | A weather data provider |
| GPS partner | R4 | M40.01 | Live location and past routes of vehicles | LEG-15 (contract with the partner) | Listed in the processor register as not used in R1 |
| Maps | Not planned | M03.08 stores GPS points without a map (OI-43) | A map view of plots or deliveries would need a map tile provider | G2 if tiles reveal locations to a third party | Suggestion only (OI-160) |
| iOS App Store | Open | — | iPhone app | OI-10 | Not in R1 |

---

## Data dictionary additions and changes in this part

### Changed columns and constraints

None for §6. Every report and document of §6 reads existing tables (`vouchers`, `voucher_lines`, `ledger_entries`, `party_balances`, `activities`, `operations`, `stock_movements`, `lots`, `businesses.settings`). The wage slip, the purchase documents and the narrow layout add no column. §7 changes the following:

| # | Table or key | Change | Source |
|---|---|---|---|
| 1 | `platform_settings` key `support.phone` (Part 5a) | Validation adds: at most 11 digits after removing spaces and "+880"; an NTF-33 SMS wave cannot be approved while it is empty or longer [PROPOSED] | BR-NTF-05, NTF-33 |
| 2 | Phone local inbox cache (M22.02, FR-M22.02-11) | Adds `origin` (`server`, `device`). Device-raised items are never sent to the server and are wiped with the business (M25.06) [PROPOSED] | FR-NTF-20 (NTF-16, NTF-17) |
| 3 | `notification_templates` (publish checks of M22.03) | A push template must stay within 120 characters when rendered with the longest allowed values; an in-app body within 500 characters, except `security.breach_notice` and `security.breach_owner_parties` (2,000); an OTP template with `{hash}` must fit 1 segment | FR-NTF-07, FR-NTF-08, FR-NTF-17, NTF-33 |
| 4 | `notifications.dedupe_key` | For an SMS to a number without a user, the user part of the key is `m` + the first 16 hex characters of `recipient_hash` [PROPOSED] | NTF-01, NTF-02 |
| 5 | `notifications.group_key` | No new value. NTF-23 rows use `system` (not `account`); NTF-24 rows use `team`; NTF-02 rows use `security` | §7.3 |

### New tables

None.

### New `platform_settings` keys

| Key | Default | Validation | Used by |
|---|---|---|---|
| `labor.wage_slip_max_days` | 366 [PROPOSED] | Whole number 31 to 400 (the phone's sync window) | FR-M07.03-18, MSG-M07.03-17 (RPT-19 wage slip period) |
| `app.name_bn` | হিসাবডালি | 1 to 10 characters; required before production sends any SMS or push | `{app}` in every template (§7) |
| `app.name_en` | HisabDali | 1 to 10 characters, all GSM-7 | `{app}` in English templates |
| `sms.app_link` | Empty (OI-158) | Empty, or an `https` URL of at most 25 characters on a domain the platform controls; empty selects `business.invite_nolink` | NTF-02 |
| `otp.sms_hash` | Empty (OI-46) | Empty, or exactly 11 characters from `A–Z a–z 0–9 + /`; empty omits the hash | NTF-01 (`otp.code*`) |

All five are [PROPOSED]; they are changed on PG-D03 with `admin.setting.update` and audited like every setting (M24.01).

### Additions to the conventions in §3.0

| Section | Addition | Source |
|---|---|---|
| §3.0 (numbers) | Rate display on documents and reports: 2 decimals, or up to 4 when the third or fourth decimal is not zero, trailing zeros beyond the second removed (৳১,২০০.০০; ৳২০.৪৮৫৮; ৳১৫.২৪). A line amount is always the stored `amount`, never re-computed from the shown rate [PROPOSED] | FR-M12.04-19 |
| §3.0 (numbers, Bangla text) | Display formats of every report and document: account codes and document numbers stay ASCII in Bangla files; percentages are whole numbers with "%" unless the feature says otherwise; the Bangla calendar date is shown only after OI-19 is decided [PROPOSED] | BR-M23.06-12 |
| §3.0 (API) | Report sort parameter `sort=<field>` or `sort=-<field>` (descending), one field from the report's allowed list, ties broken by the report's default order; names are sorted with the ICU `bn` collation; rows without a value sort last [PROPOSED] | FR-M23.06-16, BR-M23.06-09 |
| §3.0 (API) | Export file names are ASCII: `{slug}-{from}-{to}.{ext}` for a period and `{slug}-{as_of}.{ext}` for a date, with ISO dates and the slugs listed in FR-M23.06-17 [PROPOSED] | FR-M23.06-17 |
| §3.0 (API) | Report file frame: title, business, period, filters, made by and when, page "{n} / {m}", total row last and labelled "মোট" / "Total" (MSG-M23.06-14 to -18) [PROPOSED] | FR-M23.06-18, BR-M23.06-10 |
| §3.0 (layering) | Document templates are supplied by the module that owns the document type through the provider mechanism of M23.06; the Core renderer names no document and no vertical [PROPOSED] | FR-M12.04-15 |
| §3.0 (audit) | New audit events: `core.purchase.memo.downloaded` (RPT-18, web only), `agri.labor.wage_slip.downloaded` (RPT-19, web only), `agri.crop_cycle.plan_vs_actual.exported` (RPT-13). Each carries IDs, format and language, never amounts | FR-M11.01-20, FR-M07.03-17, FR-M06.04-17 |
| §3.0 (documents) | `layout=narrow`: a single-column PNG 576 pixels wide for receipt printers, no PDF, no page split; R1 hands it to the share sheet and drives no printer [PROPOSED, OI-21] | FR-M12.04-18, FR-M12.04-21 |

| Section | Addition |
|---|---|
| §3.0.13 (message keys) | Notification templates follow the rendering rules of §7.2: FR-NTF-05 (formatting by locale; OTP code, hash, links and references stay ASCII), FR-NTF-06 (user-typed text in SMS is cleaned of digit runs and web addresses), FR-NTF-16 (English SMS made GSM-7 safe; truncation mark "..." in GSM-7, "…" in UCS-2) |
| §3.0.13 | Template keys use `<area>.<event>` (for example `reminder.task_push`, `security.breach_notice`); one key per channel family where the texts differ |
| §3.0 (sync) | Device-raised notifications (FR-NTF-20): the phone creates the inbox item and the Android notification itself when only the phone knows the event; nothing is sent to the server |

### Additions to the M25.05 sync entity list

None. The phone makes every document and the local reports from entities it already pulls (`voucher`, `ledger_entry`, `party_balance`, `activity`, `operation`, `lot`, `stock_movement`); nothing made in §6 is pushed. Server notifications are fetched through `/me/notifications` (M22.02), and device-raised items stay on the phone.

### Permission keys introduced

None. §6 uses the keys of the M23.06 registry. `core.purchase.memo.share` and `agri.labor.wage_slip.share` were introduced in Part 5a; §6 adds `agri.labor.wage.view` as a second view key of RPT-19 (see Corrections).

### Platform (admin) permission keys introduced

None. PG-D24 shows each admin only their own rows, so it needs no key.

### Page list additions and changes (§4.3)

| Page | Change | Source |
|---|---|---|
| PG-A42 | Previews and shares every voucher document of the renderer, not only sale documents: purchase memo, supplier payment note and purchase-return note (RPT-18), and the wage slip (RPT-19). Sub-modules add M11.01 and M07.03. Adds the layout choice "A5 / সরু কাগজ" (narrow, PNG only, hint MSG-M12.04-38) | §6.10, §6.12, §6.14, §6.16 |
| PG-A43, PG-A44, PG-A45 | Save button "সংরক্ষণ ও মেমো" opens PG-A42 with the purchase document | FR-M11.01-19 |
| PG-A47 | Detail ⋮ "মেমো" for the types `sale`, `collection`, `sale_return`, `purchase`, `supplier_payment`, `purchase_return`; none for other types | FR-M12.04-16 |
| PG-A26 | ⋮ on a worker's row after the sheet is saved: "মজুরির কাগজ" | FR-M07.03-16 |
| PG-A27 | Row ⋮ "মজুরির কাগজ", and the same item on the success sheet after "টাকা দিন" | FR-M07.03-16 |
| PG-W08 | Wage slip "ডাউনলোড" and "প্রিন্ট" per worker | FR-M07.03-16 |
| PG-W14 | Purchase documents "ডাউনলোড" and "প্রিন্ট" | FR-M11.01-19 |
| PG-W03 | Dashboard card amounts with paisa, as on PG-A13 | §6.9.2, AC-M23.03-11 |

| Page | Change |
|---|---|
| PG-D24 (new) | সতর্কবার্তা / Admin notifications · roles: every platform admin (own rows only) · M22.02 · header bell with the unread count on every admin page; list newest first with filters by NTF ID and read state; a tap opens the item's route (PG-D19, PG-D21, PG-D23, PG-D15, PG-D18, PG-D12, PG-D11, PG-D04) · Offline: no [PROPOSED, OI-157] |
| PG-A65 | Also lists device-raised items (FR-NTF-20) with the cached server items, marked by `origin`; pinned breach notices stay on top (Part 5b) |
| PG-D03 | New settings `app.name_bn`, `app.name_en`, `sms.app_link`, `otp.sms_hash`; the `support.phone` length check |
| PG-D14 | Refuses a push template longer than 120 characters at worst case, and a 2-segment version of an OTP template with `{hash}` (FR-NTF-07, FR-NTF-17) |
| PG-D21 | The breach notice preview shows the user and guardian SMS with their segment counts; approval is refused while `support.phone` is empty or longer than 11 digits |

### Notification IDs reserved (specified in §7 of Part 6a)

| ID | Event | Channel | Sub-modules |
|---|---|---|---|
| NTF-38 | An offline entry dated on or before the lock date was posted on the day after it (`posted_late`); one item per voucher, a summary when more than 5 in one batch | In-app to the Owner; group `system` | M13.11 (BR-POST-08) |
| NTF-01 (scope) | Purpose-specific OTP texts: `otp.code_change_mobile`, `otp.code_delete`, `otp.code_export` (purpose `data_export`, M26.07) | SMS | M01.05, M01.06, M26.07 |
| NTF-03 (scope) | Account review approved (dormant recovery, number release) or rejected: SMS to the number that made the request | SMS | M01.06 |
| NTF-07 (scope) | Deletion cancelled: in-app to the members who were told of the request | In-app | M01.05 |
| NTF-09 (scope) | SMS refused because its template is not in the SMS list (FR-NTF-02) | Admin in-app | M22.01 |
| NTF-10 (scope) | Business type without a chart-of-accounts template (business creation refused) | Admin in-app | M04.06 |
| NTF-30 (scope) | The on-call list became empty | Admin in-app to Super admins | M26.03 |
| NTF-32 (scope) | The Owner's audit-log export is ready or failed | In-app and push | M02.05, M26.07 |

### Corrections made to earlier parts

Folded into the earlier parts in v0.2; see the correction history (Part 6c, Appendix B, which keeps every row with its fold status).

## New open issues in this part

| OI | Question | Why it matters | Blocks | Options and recommendation | Decision owner | Needed before | Source |
|---|---|---|---|---|---|---|---|
| OI-155 | Does a wage slip given to a farm day labourer need any legal content (a set format, fields, the worker's signature or thumbprint as proof of payment), and does Bangladesh labour law apply to day labourers on small farms at all? [UNVERIFIED legal] | A slip that looks official but lacks required content could mislead the worker or the owner; a signed receipt line could serve as proof of payment in a dispute. No LEG task in Plan §12 covers labour law | RPT-19 (BR-M07.03-10 optional line, MSG-M07.03-42) | (a) R1 slip titled "মজুরির কাগজ" as an informal record, with no claim to be a statutory pay slip and no signature line; (b) add an optional "শ্রমিকের সই বা টিপসই" line, off by default; (c) a statutory format after legal advice. Recommend (a) for R1, add a legal-check task for the lead to assign, and decide (b) or (c) from its answer | Product owner, legal adviser | MS3 (RPT-19 build) | §6.14, Plan §12 |
| OI-156 | How are notifications delivered in MS1, before M22.02 (`Notifier`, push, inbox PG-A65) arrives in MS2? | MS1 features raise NTF-03 (push part), NTF-04 to NTF-07 (in-app), NTF-08 to NTF-12; without delivery, security changes, removals and suspensions go unseen in the MS1 builds | M01.02, M01.05, M01.06, M02.02, M02.03, M03.07, M24.01, M24.02, M26.04, MS1 exit | (a) Move the core of M22.02 to MS1: `Notifier`, in-app rows, push and a plain inbox, without preferences and the template editor. (b) MS1 writes in-app rows only; the inbox and push from MS2 show them; security relies on SMS in MS1. (c) MS1 sends SMS only; other events before MS2 are lost. Recommend (b), with PG-D24 for admins from MS1 (OI-157) | Product owner, tech lead | MS1 planning | New; §7.2 |
| OI-157 | Where do platform admins read their in-app notifications (NTF-08, -09, -10, -29, -30, -31, -34, -37), and should the web business panel show the user inbox? | No admin page lists them: PG-D23 shows system alerts only, and NTF-08, -09, -10, -29 and -37 have no page at all; the web panel (PG-W) has no inbox | M22.02, M24.01, M26.03, M26.08, M36.07, M36.08 | (a) New PG-D24 with a header bell (as in the page list above). (b) Each kind only on its own page (PG-D19, PG-D23, PG-D21, PG-D18), no common list. (c) Also e-mail to admins (no e-mail in R1). Recommend (a) for admins; the web business panel inbox after the pilot | Product owner | MS1 | New; §7.1 |
| OI-158 | Which download link goes into the staff invite SMS, on which domain, and may it be a short link? | Part 2a's text has `{link}` with no source; a link costs up to 25 of the 134 characters; a link from an unknown sender looks like phishing | NTF-02, M02.02 | (a) A short path on the platform's own domain (at most 25 characters) that redirects to the store listing, set in `sms.app_link`. (b) No link: "Play Store-এ {app} খুঁজে নামান" (`business.invite_nolink`). (c) A third-party link shortener: not recommended, the third party sees every click and such links are often filtered as spam. Recommend (a) once the domain exists, (b) until then | Product owner | MS1 | New; BR-M02.02-03 |
| OI-159 | What do the Bangladesh rules require of the platform's SMS: may non-OTP SMS be sent in English to users who chose English; are staff invites, security notices, admin alerts and breach notices "transactional"; does an OTP need a masking sender ID? | AUD A-09 mentions a rule that SMS other than OTP and transactional ones must be in Bangla [UNVERIFIED]; the English SMS of §7.5 and the invite (sent to people who have not agreed to anything) may be affected | INT-01, §7.5 English SMS, NTF-02 | (a) As specified: English SMS for users who chose English. (b) Bangla only for every SMS except OTP; the renderer forces `bn` per template. Recommend: ask with the sender ID application (LEG-05); keep both texts so that (b) is a configuration change | Lawyer, product owner | MS1 | AUD A-09 [UNVERIFIED], LEG-05 |
| OI-160 | Which notification and integration ideas outside R1 should be planned (§7.8 list, and a map view of plots)? | They came up while writing §7 and §8, but no R1 sub-module raises them, so they are not specified | None in R1 | Plan each in the R2 backlog, or drop it. Recommend: review at MS4 with the pilot's feedback | Product owner | R2 planning | New; §7.8, §8.4 |
| OI-161 | Which object storage service, which secret manager and which push transport will R1 use, and does the G2 answer allow FCM, which processes device tokens and lock-screen texts outside Bangladesh? | OI-140 covers backups, logs, monitoring, error tracking and uptime, but not these three; none is chosen; without them M34.01, M22.02 and key storage cannot be built | INT-02, INT-03, INT-11; M34.01, M25.02, M22.02, M26.01; MS1 hosting setup | Storage: (a) the hosting provider's, (b) self-hosted S3-compatible, (c) a large cloud provider's if G2 allows. Secrets: (a) the hosting provider's secret manager, (b) an encrypted environment file (FR-M26.01-04). Push: (a) FCM, (b) no remote push (inbox, local alarms, SMS for security). Recommend: decide with hosting (OI-03) and OI-140; FCM if G2 allows pseudonymous IDs abroad, otherwise push option (b) | Product owner, tech lead; lawyer for G2 | MS1 (storage, secrets); MS2 (push) | New; Plan tech stack (proposal), FR-M26.01-04, BR-M26.06-05 |

---

End of Part 6a. [Part 6b](SRS_R1_Part6b.md), delivered with this part, continues with §9 Security, §10 Non-functional requirements and §11 Testing and acceptance.
