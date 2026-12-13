# Software Requirements Specification

## HisabDali (হিসাবডালি) — Release 1 (SME Core, Agriculture, AI entry beta)

### Part 1 of 6 — Summary · Introduction · Roles · Common conventions · UI/UX · Data

| Item | Value |
|---|---|
| Document | SRS-R1, Part 1 of 6 |
| Version | 0.3, draft for review (corrections folded in v0.2, fold-review fixes in v0.3; see the version history in Part 1) |
| Date | 12 December 2026 (v0.1: 9 December 2026) |
| Sources | [Project Plan v4](../02_Project_Plan_v4.md) (9 Dec 2026) · [Module list v4](../01_Modules_SubModules.md) (9 Dec 2026) · [Audit report](../00_Audit_Report.md) (28 Nov 2026) · [Architecture page](../architecture/index.html) |
| Decision-maker | Product owner / lead (name and contact: OI-01) |
| Status | Draft. Nothing in this document is approved until the product owner signs it off. |

### Version history

| Version | Date | Parts changed | CRs | Packages and corrections included | Issued by |
|---|---|---|---|---|---|
| 0.1 | 9–10 December 2026 | All parts, first draft | — | — | SRS editor (draft for review) |
| 0.2 | 12 December 2026 | Parts 1 to 5a: the 252 rows of the corrections tables folded into the text they correct (§13.10), 2 new FRs (FR-M13.12-26, -27); Parts 2a, 2b, 3a, 4a, 4b, 5a and 5b: the 43 empty Validation cells filled (Appendix B row 250); Parts 2a to 6c: each corrections table replaced by one line; Part 6b: the TC table updated for M13.12 and the §11.2.2 sentence; Part 6c: §14 rows OI-08, OI-09, OI-21, OI-22, OI-67, OI-77 and OI-89 aligned with their folded source rows, Appendix B kept as the correction history with a "Folded in v0.2" column, the register (Appendix A) and the Developer Readiness Checklist updated. No OI answered, no package signed, no tag removed | — | None signed; Appendix B rows 1 to 252 | SRS editor (draft for the product owner's review) |
| 0.3 | 12 December 2026 | Part 1: §5 made the consolidated data model (the "Data dictionary additions and changes" sections of Parts 2a to 6c folded into §5.2 to §5.5, 30 relationship rows, the ER diagram updated), BR-DATE-01 given an explicit scope, a rule for boolean query parameters (§3.0.4); Parts 2a to 6b: the mismatches found in the fold review fixed (export routes and link lives, file versus link of 24-hour exports, notification rows NTF-16, NTF-18, NTF-21, NTF-22, NTF-26, `loan_due` field rules, the restore case of the sync contract, the worker-list totals and the field `net`, the OI-84 recommendation, and others), 1 new FR (FR-M02.05-07); every part: the sample business named "রহিম খামার" (the owner stays রহিম); Part 6c: §14 rows OI-02 and OI-84 aligned, Appendix B rows 253 to 347, register rows AR-1300 to AR-1313, the checklist counts redone. No OI answered, no package signed, no tag removed | — | None signed; Appendix B rows 253 to 347 | SRS editor (draft for the product owner's review) |
| 0.4 | 13 December 2026 | New Part 7: fields, validation rules, business rules, messages, edge cases and acceptance criteria for the 14 sub-modules that module plan v4.2 and v4.3 added to or moved into R1 (M10.05, M10.06, M12.05, M13.13, M13.14, M13.17, M22.06, M22.07, M24.12, M26.10, M32.04, M32.08, M32.09, M32.10); Parts 1, 3a, 4a, 4b: rate and unit cost limits and two validation message keys (`core.validation.min_length`, `core.validation.pattern`); OI-176 to OI-183 opened, and six of them decided by the product owner the same day (Part 7 §7.15) | — | None signed | SRS editor (draft for the product owner's review) |
| 0.5 | 13 December 2026 | Part 1: MS1a UI prototype added in three parts in this order: the full website, then two separate dashboard layouts (business panel and admin), then CRUD modules one by one with save, update and delete switched on per approved module (§1.8 row 9); public web pages PG-P01 to PG-P10, web account pages PG-W22 to PG-W26 and admin pages PG-D23, PG-D24 added to §4.3; layout patterns W-PUBLIC, W-AUTH, W-PANEL, W-ADMIN and W-STORE added to §4.4; FR-UI-11 to FR-UI-15 added; `users.ui_theme` and `users.ui_color` proposed in §5.3. No OI answered, no package signed | — | None signed | SRS editor (draft for the product owner's review) |
| 0.6 | 13 December 2026 | New Part 8 (SRS_R2R3_Part8_Ads_and_Services.md): website pages PG-P24 to PG-P35 for personal ads (M80, R2) and service booking (M81, R3) and the one search, added to §4.3; field rules for the post-an-ad and booking forms; OI-184 to OI-186 opened. No R2 or R3 rule moves into R1 | — | None signed | SRS editor (draft for the product owner's review) |

### How to read the tags

| Tag | Meaning | What the developer does |
|---|---|---|
| no tag | Restates a rule written in the sources. The product owner approves these as one package when signing off this SRS (OI-02). | Build it. |
| [PROPOSED] | Marked "প্রস্তাব" in the sources, or added by this SRS to close a gap | Build it as written only after it is approved: rules and packages in Part 6 §12.12 and §12.13; the item-by-item list in the §12 Approval register (Part 6c). Keep the design easy to change. |
| [PROPOSED-G4] | An accounting rule that waits for the accountant (DISC-10, gate G4) | Build behind a posting-rule key, so the rule can change without changing callers. |
| [BLOCKED-Gx] | Depends on an unanswered gate | Build the safe default described; do not go live until the gate is answered. |
| [UNVERIFIED] | A legal or regulatory statement taken from a secondary source | Do not treat it as law. The linked OI must be answered by the lawyer. |
| [ASSUMPTION — OI-nn] | This SRS had to assume something | Build it; the linked OI confirms or changes it. |

---

## Reading check

| Milestone | R1 sub-modules found | Expected | Modules involved |
|---|---|---|---|
| MS1 Foundation | 43 | 43 | M01, M02, M03, M04, M13, M22, M24, M25, M26, M31 |
| MS2 Farm workflow | 27 | 27 | M05, M06, M07, M08, M09, M13, M22, M25, M31, M33, M34, M41 |
| MS3 Stock & accounts | 29 | 29 | M06, M07, M08, M09, M10, M11, M12, M13, M25, M33 |
| MS4 R1 pilot | 16 | 16 | M01, M23, M24, M26, M36 |
| **Total** | **115** | **115** | Counts match. No sub-module is missing. |

---

## One-page summary

**Goal.** Most small businesses in Bangladesh keep accounts on paper or not at all. They do not know their real cost, profit or dues. HisabDali is one mobile-first, Bangla-first SaaS where any small business keeps its accounts, dues (বাকি খাতা), stock, buying and selling, assets and documents in one account. Release 1 serves farmers: a farmer records work, inputs, labour, harvest and sales on an Android phone, even without internet, and sees cost and profit per plot and per crop cycle. A farmer can also type or speak an entry in Bangla, and AI prepares a draft that the farmer confirms.

**Users in R1.** Farm owner (business owner), farm staff, and platform admins (operations, support, content, rollout, finance, verification).

**What R1 delivers**

| Area | Modules | Milestone |
|---|---|---|
| Sign-up, login, consent, profile, devices | M01, M26.04 | MS1 |
| Business, staff, roles, data isolation, audit log | M02 | MS1 |
| Module registry, business types, field definitions, server-driven menu and forms | M31, M24.10 | MS1, MS2, MS4 |
| Location (division to village), master data, Bangla input | M03, M04 | MS1 |
| Ledger and posting service | M13.01, M13.11 | MS1 |
| Farm, plots (assets), crop cycles, activities, calendar | M05, M33.01, M06, M41 | MS2 |
| Labour, machinery, harvest, stock, lots | M07, M08, M09 | MS2, MS3 |
| Parties and dues, purchase, sales, memo | M10, M11, M12 | MS3 |
| Cashbook, expenses, loans and dadon, transfers, owner money, profit and loss by plot and crop cycle | M13, M33.02 | MS3 |
| Offline sync | M25 | MS1–MS3 |
| Reports, dashboard, AI entry beta, backup, export, monitoring, policies | M23, M36, M26, M24.04 | MS4 |

**Not in R1:** POS, marketplace, payments, delivery, subscription billing, transport, QR, AI receipt scan and Q&A, weather, market prices, livestock and fish. The data model must not block them.

**Design decisions that shape everything**

1. Every money event goes through one posting service into one double-entry ledger, with party, asset, operation and branch dimensions. Posted entries are never edited; they are reversed.
2. Twelve shared tables hold every business. Type-specific fields live in JSONB, controlled by `field_definitions`, which also generate the app's forms.
3. The Android app works offline for at least 7 days and syncs without duplicates.
4. AI only drafts. The user confirms, and the server does all arithmetic.
5. Modules are switched on or off per business, and the server enforces it on every request.

**Top risks:** scope growth; accounting rules not yet approved (G4); offline sync errors; Bangla search and printing; AI accuracy, cost and data transfer abroad (G2, G7).

**Decisions that block building** (full list at the end of this part and in Part 6)

| OI | Decision | Blocks |
|---|---|---|
| OI-02 | Approve the Plan v4 package and this SRS's proposals | Everything |
| OI-03 | Where data may be hosted (G2) | Hosting, MS1 setup |
| OI-04 | Costing and harvest allocation rules (G4) | MS2–MS3 posting rules |
| OI-05 | Land-unit conversions (বিঘা, কাঠা) per region | Plot area, yield per area |
| OI-08 | Approve the MS2 party subset (M07.01) and the MS2 voucher service with the first voucher types (Parts 3a, 3b) | MS2 plan |
| OI-12 | Login method: password, PIN or both | M01.02 |
| OI-15 | Voucher number format for offline devices | M13.12, M12.04 |
| OI-26 | Pilot upazila (Plan Q7) | Location import, UAT |
| OI-27 | SMS provider and sender ID (LEG-05) | OTP, MS1 |

**Readiness:** Part 1 is complete except for the open issues listed. Parts 2–6 follow.

---

## 1. Introduction

### 1.1 Purpose

This SRS states what Release 1 must do, in testable statements, so that the backend (Laravel), mobile (Flutter), web (Laravel Blade) and QA engineers can build and test it without further questions. The product owner uses it for sign-off. The accountant and the lawyer use it to approve the items tagged for them.

### 1.2 Decision status

| Status | Items |
|---|---|
| Confirmed by the product owner | Brand: HisabDali (হিসাবডালি), confirmed 11 December 2026 (Plan Q20). Laravel + PostgreSQL; web and mobile; a single Flutter app; location hierarchy down to village; phased build with a pilot before each wider release; one platform for all SMEs, with agriculture first. For R2: online payment and COD from the start of e-commerce, and four delivery methods. |
| Proposal package (approved with this SRS, OI-02) | All other rules in Plan v4 and Module list v4 that are not marked "প্রস্তাব" |
| Individual proposals | Everything tagged [PROPOSED], [PROPOSED-G4] or [BLOCKED-Gx] |

### 1.3 Scope

R1 is the first release of HisabDali, a multi-business platform. It contains the SME Core that every later business type reuses, the agriculture vertical, and AI entry as a beta. It runs as an Android app (offline-capable), a web business panel and a web admin panel. After account creation, a user starting their own business chooses one business type and reviews which modules will start automatically and which eligible optional ones to add (PG-A10–A11 and PG-W02). A user joining an existing business accepts its invitation. Each business has its own type and module settings. The user can create more businesses from the picker.

### 1.4 In scope (115 sub-modules, plus 14 in Part 7)

Part 7 adds 14 sub-modules that module plan v4.2 and v4.3 put in R1: M10.05, M10.06, M12.05, M13.13, M13.14, M13.17, M22.06, M22.07, M24.12, M26.10, M32.04, M32.08, M32.09, M32.10. With them R1 had 129 sub-modules. On 13 December 2026 the owner added M03.10 (location taken once and reused, Part 2a), so R1 now has 130. The table below lists the first 115.

| Area | Sub-modules (milestone) | Count |
|---|---|---|
| Account and access | M01.01–M01.06 (MS1), M01.07 (MS4) | 7 |
| Business and permission | M02.01–M02.05 (MS1) | 5 |
| Module registry and field definitions | M31.01–M31.06 (MS1), M31.07 (MS2), M24.10 (MS4) | 8 |
| Location | M03.01–M03.09 (MS1) | 9 |
| Master data | M04.01–M04.06 (MS1) | 6 |
| Farm and land | M05.01–M05.04, M33.01 (MS2) | 5 |
| Crop cycle, activity, schedule | M06.01/02/04, M41.01–M41.03 (MS2), M06.03 (MS3) | 7 |
| Labour and machinery | M07.01/02/04 (MS2), M07.03 (MS3) | 4 |
| Harvest | M08.01/03 (MS2), M08.02/04/05 (MS3) | 5 |
| Inventory | M09.01/02 (MS2), M09.03/04 (MS3) | 4 |
| Parties and dues | M10.01–M10.04 (MS3) | 4 |
| Purchase | M11.01–M11.04 (MS3) | 4 |
| Sales | M12.01–M12.04 (MS3) | 4 |
| Finance | M13.01, M13.11 (MS1); M13.07 (MS2); M13.02–M13.06, M13.08, M13.09, M13.12, M33.02 (MS3) | 12 |
| Documents | M34.01 (MS2) | 1 |
| AI entry (beta) | M36.01, M36.02, M36.07, M36.08 (MS4) | 4 |
| Reports | M23.01–M23.04, M23.06 (MS4) | 5 |
| Notification | M22.01 (MS1), M22.02, M22.03 (MS2) | 3 |
| Admin | M24.01–M24.03 (MS1), M24.04 (MS4) | 4 |
| Offline sync | M25.01, M25.07 (MS1); M25.02, M25.03, M25.05, M25.06 (MS2); M25.04 (MS3) | 7 |
| Security and compliance | M26.01, M26.04, M26.06 (MS1); M26.02, M26.03, M26.07, M26.08 (MS4) | 7 |
| **Total** | | **115** |

AI entry (M36.02) stays in R1 only if the AI proof of concept passes (gate G7). If it fails, M36.01/02/07/08 move to R2 and the rest of R1 is unaffected.

M23.01 (crop reports) keeps its ID and its place among the report sub-modules (§3.34), but `agri.harvest` declares and builds its reports RPT-11 and RPT-12 through the report registry, because `core.report` is Core and may not name a vertical (Plan §1 rule 2).

### 1.5 Out of scope

The data model in §5 must allow each of these to be added later without changing existing tables, except by adding columns or rows.

| Release | Out of scope for R1 | Modules |
|---|---|---|
| R2 | Shop POS, seller centre, storefront, cart and orders, payment and settlement, delivery, reviews and disputes, promotions, subscription billing, document expiry reminders, receipt-photo AI, AI Q&A, dues-reminder AI, QR | M14–M21, M32, M34.02–04, M36.03–05, M35.01–03, M09.05, M22.04–06, M23.05, M24.05–09, M24.11, M26.05, M26.09 |
| R3 | Transport: vehicles, drivers, daily collection, rent and trips, instalment schedules, budget alerts, anomaly alerts, QR messages | M37–M39, M13.10, M23.07, M33.03, M33.04, M35.04, M36.06 |
| R4 | AI farm advice, weather, market prices, livestock and fish, depreciation, fleet add-on | M27–M30, M33.05, M40 |
| Not planned | iOS app (not in sources; OI-10), multi-currency, payroll beyond farm wages, government Farmer Card integration (audit: avoid collecting it) | — |

### 1.6 Glossary

| Term | Bangla | Meaning in this system |
|---|---|---|
| Business | ব্যবসা | One set of books owned by one user. A user can own several (for example a farm and a shop). |
| Business type | ব্যবসার ধরন | One type per business. Its server-managed preset selects the default modules and templates. In R1, Agriculture / Farm (`farm`) is active. Shop and Supplier (R2) and Fleet / Transport (`transport`, R3) appear as coming soon until their release makes them eligible. |
| Module | মডিউল | A switchable feature set with a key, such as `agri.crop_cycle`. |
| Module manifest | — | The module's declaration of its key, layer, dependencies, permissions, menu, reports and settings. |
| Party | পক্ষ | Any person or firm the business deals with: customer, supplier, worker, landlord, lender. |
| বাকি / বাকি খাতা | বাকি | Amount still owed. The party ledger shows it. |
| দাদন | দাদন | An advance from a trader against a future crop sale, or given to a worker or farmer |
| বর্গা | বর্গা | Sharecropping. The landowner gets a share of the crop instead of cash rent. |
| লিজ | লিজ | Land taken for cash rent for a period |
| মণ | মণ | Traditional weight unit; default 40 kg, changeable |
| শতাংশ | শতাংশ | Decimal; area unit, 1/100 acre |
| আড়তদার | আড়তদার | Wholesale commission agent who buys crops, often gives দাদন |
| Asset | সম্পদ | Land plot, machine, store or other long-lived item, in the shared `assets` table |
| Operation | কাজের চক্র | A bounded piece of work with its own profit, such as a crop cycle. Shared `operations` table. |
| Crop cycle | ফসলের চক্র | Operation of type `crop_cycle`: one crop on one plot for one season |
| Activity | কাজ | A recorded piece of work (irrigation, fertilizer, attendance). Shared `activities` table. |
| Schedule | সময়সূচি | A rule that creates due tasks or reminders. Shared `schedules` table. |
| Voucher | ভাউচার | A transaction document (sale, purchase, expense …). Shared `vouchers` table. |
| Posting | পোস্টিং | Turning a voucher into balanced ledger lines through M13.11 |
| Reversal | রিভার্সাল | A new entry that cancels a posted one. The only way to undo money or stock. |
| Dimension | ডাইমেনশন | `party_id`, `asset_id`, `operation_id`, `branch_id` on a ledger line, used to group profit |
| Lock date | হিসাব বন্ধের তারিখ | Entries dated on or before it cannot be posted, reversed or changed |
| Lot | লট | A batch of stock with its own source, date, grade and expiry |
| Field definition | ফিল্ড সংজ্ঞা | A row describing one JSONB field: label, data type, rules. Drives validation and forms. |
| Entity type | এন্টিটির ধরন | A type within a shared table, such as asset type `land`, with its status list and rules |
| Client UUID | — | ID created on the phone for a new record; becomes the record's permanent ID |
| Limited mode | সীমিত mode | R2 billing state (view and export only). Not used in R1, but the check exists from MS1. |
| Pilot | পাইলট | First real use in one upazila before wider release |

### 1.7 References

| Ref | Document or task | Used for |
|---|---|---|
| PLAN | Project Plan v4 | Rules, flows, NFR, milestones, legal tasks |
| MOD | Module list v4 | Scope, IDs, dependencies, module rules |
| AUD | Audit report, 28 Nov 2026 | Legal findings A-01 to A-11, business findings B-01 to B-13, technology findings C-01 to C-10 |
| ARCH | Architecture page | Diagram, flowchart, proposed DDL |
| Gates | G2 data location and AI transfer · G4 costing rules · G7 AI PoC · G1, G3, G5, G6, G8: no R1 feature; see Part 6 §12.9 | Blocked items |
| Tasks | DISC-06 pilot upazila · DISC-09 NFR · DISC-10 costing · DISC-11 AI PoC · DISC-13 pricing · LEG-01 company registration · LEG-02 agricultural inputs (G3) · LEG-03 seller money (G1) · LEG-04/12 data protection · LEG-05 SMS · LEG-06 policies · LEG-10 app store · LEG-13 subscription VAT and invoices (starts in MS4) · LEG-14 AI provider | Open issues |

### 1.8 Conflicts and gaps found in the sources

| # | Finding | Effect | OI |
|---|---|---|---|
| 1 | M07.01 worker list (MS2) needs `parties` with role "worker", but M10.01 and M10.04 are MS3. | Without a fix MS2 cannot record workers. Resolved for MS2 without moving M10: the MS2 party subset is in M07.01. | OI-08 |
| 2 | MS2 has money events (M07.02 wages, M07.04 machine rent) but the universal voucher (M13.12) and cash accounts (M13.02) are MS3. | Without a fix MS2 wages cannot be posted. Resolved for MS2 without moving M13.12: the MS2 money events post as vouchers linked to activities (wage bill, wage payment, machine hire `expense` and `income`), with the payment account picked from the cash, bank and mobile-wallet accounts of the chart (M13.01; M07.02, M07.04). | OI-08 |
| 3 | M08.01 harvest entry is MS2 but lot and stock-in (M08.02) is MS3. | Resolved for stock: M08.01 raises stock in MS2 through `StockService` (`harvest_in`) without lots, as M09.02 (BR-M09.02-02) and M13.07 assume. Only lots wait for M08.02 in MS3 (M08.01). | OI-09 |
| 4 | Module list "always on" list omits Core modules M09, M33, M34, M41, while the M31 rule says Core modules cannot be disabled. | Unclear which modules an owner may switch off. | OI-06 |
| 5 | Plan rule 19 says quantities never go in JSONB; the architecture page derives plot area from JSONB. | Unclear where plot area lives. | OI-07 (this SRS: §5.1 rule D-6) |
| 6 | M01.04 lists roles from all releases (shop, driver, buyer, agent). | Unclear what "role switch" means in R1. | OI-11 |
| 7 | M23.04 "location-wise report" has no stated audience. | Unclear whether it is for businesses or admins. | OI-13 |
| 8 | The plan has no staff role templates, no login method detail, no voucher numbering and no quantity precision. | Gaps. | OI-12, OI-14, OI-15, OI-16 |
| 9 | The product owner decided (13 December 2026) to build the screens before the logic (MS1a UI prototype), in three parts and in this order: (1) every page of the public website, including sign-in, sign-up, forgot password and the storefront pages with sample products; (2) the layouts of two separate dashboards, the business panel and the admin panel, each with its menu, top bar, notification list, profile, settings, password change and theme switch; (3) the CRUD modules one by one, where a module's list, detail, add-form and edit-form pages are reviewed first and its save, update and delete are switched on together once approved. Seeded sample data; dynamic loading and downloads stay off until MS1. The source page list had no public web pages and no theme setting. | MS1a shows R2 storefront pages for viewing only, and adds public pages PG-P01 to PG-P10, account pages PG-W22 to PG-W26, admin pages PG-D23 and PG-D24, and FR-UI-13 to FR-UI-15. No R2 rule moves into R1. | — |

---

## 2. User roles

### 2.1 Role list

| Level | Role | Bangla label | Who | How assigned |
|---|---|---|---|---|
| Business | Owner | মালিক | The user who created the business | Automatic; exactly one per business |
| Business | Manager [PROPOSED] | ম্যানেজার | Trusted family member or farm manager | Owner invites |
| Business | Data entry [PROPOSED] | ডাটা এন্ট্রি | Staff who record daily work and sales | Owner invites |
| Business | Viewer [PROPOSED] | দর্শক | Family member, partner or accountant who only looks | Owner invites |
| Business | Custom role | — | Any role the owner builds from manifest permissions (M02.03) | Owner creates |
| Platform | Super admin [PROPOSED] | সুপার অ্যাডমিন | Product owner | Seeded at deployment; at least 2 people (OI-01) |
| Platform | Operations admin | অপারেশন | Manages users, businesses, locations | Super admin assigns |
| Platform | Support admin | সাপোর্ট | Answers users, reads feedback | Super admin assigns |
| Platform | Content admin | কনটেন্ট | Master data, help articles, policy pages, templates | Super admin assigns |
| Platform | Rollout admin | রোলআউট | Modules, business types, field definitions, rollout | Super admin assigns |
| Platform | Finance admin | ফাইন্যান্স | R1: AI and SMS usage and cost only | Super admin assigns |
| Platform | Verification admin | যাচাই | R1: village proposals | Super admin assigns |
| System | System | — | Scheduler, queue jobs, sync engine | Not a login |
| System | AI | — | Creates drafts only; never posts | Not a login |

FR-M02.03-R01. The system shall let one user hold one role in each of several businesses, and shall apply only the role of the business currently selected.

FR-M02.03-R02. The system shall not allow a business to have zero or more than one Owner.

FR-M02.03-R03. The system shall let a platform admin hold several platform roles; the effective permission is the union.

FR-M02.03-R04. The system shall require second-step login (TOTP) for every platform role (M24.01).

FR-M02.03-R05. The system shall not let a platform admin view a business's ledger, vouchers or parties unless the admin has the `admin.business.view_books` permission, and shall write an audit event each time it is used. [PROPOSED] Default: no role has it (OI-17).

### 2.2 Module keys and on/off rules

| Module | Key | Layer | Owner can switch off | Default for "farm" |
|---|---|---|---|---|
| M01 Account | `core.account` | Core | No | On |
| M02 Business & Permission | `core.business` | Core | No | On |
| M03 Location | `core.location` | Core | No | On |
| M04 Master Data | `core.master` | Core | No | On |
| M09 Inventory | `core.inventory` | Core | Yes [ASSUMPTION — OI-06] | On |
| M10 Party | `core.party` | Core | No | On |
| M11 Purchase | `core.purchase` | Core | Yes [ASSUMPTION — OI-06] | On |
| M12 Sales | `core.sales` | Core | Yes [ASSUMPTION — OI-06] | On |
| M13 Accounting | `core.ledger` | Core | No | On |
| M22 Notification | `core.notification` | Core | No | On |
| M23 Reports | `core.report` | Core | No | On |
| M24 Admin | `core.admin` | Core | n/a (platform) | — |
| M25 Offline Sync | `core.sync` | Core | No | On |
| M26 Security | `core.security` | Core | No | On |
| M31 Registry | `core.registry` | Core | No | On |
| M33 Asset | `core.asset` | Core | No while M05 is on [ASSUMPTION — OI-06] | On |
| M34 Documents | `core.document` | Core | Yes [ASSUMPTION — OI-06] | Optional |
| M41 Operation | `core.operation` | Core | No while M06 is on [ASSUMPTION — OI-06] | On |
| M36 AI Assistant | `ai.assistant` | AI | Yes | Off; on only for pilot businesses chosen in M24.10 |
| M05 Farm & Land | `agri.farm` | Agri | Yes | On |
| M06 Crop Cycle | `agri.crop_cycle` | Agri | Yes | On |
| M07 Labour & Machinery | `agri.labor` | Agri | Yes | On |
| M08 Harvest | `agri.harvest` | Agri | Yes | On |

FR-M31.03-R01. When an owner switches a module on, the system shall also switch on every module it depends on (MOD summary table), and shall show the list before confirming.

FR-M31.03-R02. When an owner tries to switch a module off while another switched-on module depends on it, the system shall refuse and name the dependent modules.

### 2.3 Business permission matrix

Codes: **V** view · **C** create · **E** edit · **D** delete · **A** approve · **X** export or print · **R** reverse a posted entry · **AI** confirm an AI draft. "—" means not allowed. "own" means only records the user created.

Posted money and stock records (vouchers, stock movements, ledger entries) can never be edited or deleted by anyone. They can only be reversed. Master records (party, plot, item) can be archived but not deleted once any posted record refers to them.

| Area (sub-modules) | Owner | Manager [P] | Data entry [P] | Viewer [P] |
|---|---|---|---|---|
| Business profile, settings, lock date (M02.01, M13.01) | V E A | V | V | V |
| Staff and roles (M02.02, M02.03) | V C E D | V | — | — |
| Modules on/off (M31.03) | V E | V | — | — |
| Audit log (M02.05) | V X | V | — | — |
| Farm, plots, ownership, borga share (M05, M33.01) | V C E D X | V C E X | V C | V X |
| Lease rent terms and payment reminders (M05.03) [P] | V C E X | V C E X | — | V X |
| Crop cycles, activities, calendar (M06, M41) | V C E D X | V C E D X | V C, E own | V X |
| Workers, attendance, wages (M07.01–03) | V C E X R | V C E X R | V C | V X |
| Machinery (M07.04) | V C E X R | V C E X R | V C, E own | V X |
| Harvest, lots, other use (M08, M09.03) | V C E X R | V C E X R | V C | V X |
| Items, stock, adjustments (M09.01, M09.02, M09.04) | V C E X R | V C E X R | V C (no adjust) | V X |
| Parties and dues (M10) | V C E D X | V C E X | V C | V X |
| Purchase, supplier payment, return (M11) | V C X R AI | V C X R AI | V C AI | V X |
| Sales, collection, return, memo (M12) | V C X R AI | V C X R AI | V C X AI | V X |
| Expense and income (M13.03) | V C X R AI | V C X R AI | V C AI | V X |
| Cash, bank and MFS accounts, transfers, opening balances (M13.02, M13.08) | V C E X R | V C X R | — | V X |
| Loans and দাদন (M13.05) | V C E X R | V C E X R | — | V X |
| Owner money and inter-business (M13.09) | V C X R | — | — | — |
| Profit and loss, all reports, dashboard (M13.06, M23) | V X | V X | Dashboard; RPT-05, RPT-11 (no amounts), RPT-13 | V X |
| Documents and photos (M34.01, M05.04) | V C E D X | V C E D X | V C | V X |
| AI entry (M36.02) | V C AI | V C AI | V C AI | — |
| Data export of the business (M26.07) | X | — | — | — |

Notes on rows:

- Farm, plots, ownership, borga share: Data entry's V C covers plots, ownership and the borga share (`agri.farm.plot.*`).
- Lease rent terms and payment reminders: the keys `agri.farm.lease.*` go to Owner, Manager and Viewer, not to Data entry, because rent amounts are money terms [PROPOSED]. NTF-18 and NTF-19 go to every holder of `agri.farm.lease.view` (M05.03).
- Machinery: Data entry's "E own" is `agri.labor.machine_use.update_own` (own entries, same Dhaka date, no linked voucher), as on the crop activities row, because machine use runs on the same M41.02 engine (M07.04).
- Harvest, lots, other use: E for Owner and Manager is limited to a lot's expiry date, made-on date and note (`core.inventory.lot.update`) [PROPOSED].
- Parties and dues: Data entry's V covers party records and one party's balance on PG-A38; the whole dues list (PG-A53, `core.ledger.dues.view`) is for Owner, Manager and Viewer.
- Purchase, supplier payment, return: Data entry's C covers purchases and supplier payments; returns need `core.purchase.return.create` (Owner, Manager), as a return undoes part of a posted purchase (M11.03).
- AI on the purchase and sales rows: in R1 the AI right covers sale, collection and purchase (and supplier payment if OI-151 approves it); returns and memos have no AI drafting. The keys are in §7 of M36.02.
- Loans and দাদন: E is `core.ledger.loan.update`, for loan terms and instalment plans only, never money [PROPOSED].
- Profit and loss, all reports, dashboard: Data entry sees no money report. It may open the dashboard and the reports that other rows already grant it (RPT-05, RPT-11 without amounts, RPT-13).
- Documents and photos: E is `core.document.document.update`.

Rules:

FR-M02.03-R06. The system shall check every API call against the user's permission for the selected business, and shall return HTTP 403 with error code `FORBIDDEN` when the permission is missing.

FR-M02.03-R07. The app and web shall hide or disable actions the user lacks permission for; hiding is a convenience, never the protection.

FR-M02.03-R08. "E own" for Data entry means the user may edit an unposted record they created on the same day, until the next sync after midnight Asia/Dhaka. [PROPOSED]

FR-M02.03-R09. Approve (A) for Owner covers: changing the lock date, accepting staff into the business, and approving a reversal requested by others. [PROPOSED] Reversal approval by the owner is optional per business setting `reversal_needs_owner_approval` (default off). Approving a reversal uses the key `core.ledger.voucher.approve`, which is on the owner-only list; the flow is FR-M13.12-15 to -17 [PROPOSED, OI-115].

### 2.4 Platform permission matrix

| Admin area (sub-modules) | Super | Operations | Support | Content | Rollout | Finance | Verification |
|---|---|---|---|---|---|---|---|
| Admin users and roles, 2FA reset (M24.01) | V C E D | — | — | — | — | — | — |
| Platform settings: OTP limits, file size, AI limits (M24.01) | V E | V | — | — | V | V | — |
| Users: view, lock, unlock, force logout (M24.02) | V E | V E | V | — | — | — | — |
| Businesses: view profile, suspend, restore (M24.02) | V E | V E | V | — | — | — | — |
| Business books (`view_books`) | — by default | — | — | — | — | — | — |
| Locations import and edit (M24.03, M03.05, M03.09) | V C E | V C E | V | — | — | — | — |
| Village proposals approve or merge (M03.07) | V A | V A | V | — | — | — | V A |
| Master data: items, crops, units, conversions, categories (M24.03, M04) | V C E | V | V | V C E | — | — | — |
| Crop task lists (M06.04); approval (A) by a second admin | V C E A | V | V | V C E A | — | — | — |
| Business types, presets, templates (M31.02, M04.06) | V C E | — | — | V | V C E | — | — |
| Modules and rollout (M31.01, M24.10) | V E | — | — | — | V E | — | — |
| Entity types and field definitions (M31.06) | V C E | — | — | V | V C E | — | — |
| Notification templates (M22.03) | V C E | — | — | V C E | — | — | — |
| Policy pages (M24.04) | V C E A | — | — | V C E | — | — | — |
| Help articles and feedback (M01.07) | V C E | — | V E | V C E | — | — | — |
| App versions and force update (M25.07) | V E | — | — | — | V E | — | — |
| AI usage, cost, quality review (M36.07, M36.08); keys in Part 5b, "Platform (admin) permission keys introduced" | V X, limits, prompts, review, cost settings | — | — | — | V, prompts, review [PROPOSED] | V X, cost settings [PROPOSED] | — |
| SMS usage and cost (M22.01) | V X | V | — | — | — | V X | — |
| Audit log (M02.05) | V X | V | — | — | — | — | — |
| Data exports, deletion requests, breach log (M26.07, M01.05, M26.08) | V E | V E | V for exports and deletion requests; breach log: open an incident and see the status of the ones it opened (FR-M26.08-16) [PROPOSED] | — | — | — | — |
| Location-wise platform report (M23.04, OI-13) | V X | V X | — | — | V | V X | — |

### 2.5 Behaviour when access changes

| Event | Server behaviour | App behaviour | Message key |
|---|---|---|---|
| A module is switched off | Every route and job of that module returns `MODULE_DISABLED` (HTTP 403). The sync pull does not return `MODULE_DISABLED`; it leaves out the module's changes (FR-M31.04-06). Data stays. Ledger lines already posted stay in reports. | Menu item disappears after the next menu refresh. Unsent local entries of that module are not errors: the phone holds them and sends them by itself when the module is switched on again (BR-M25.01-06). | `core.registry.module.disabled` |
| A module is switched back on | Next pull sends that module's data again. | Menu item returns; data downloads. | `core.registry.module.enabled` |
| A permission is removed | Next call needing it returns `FORBIDDEN`. Unsent queued entries needing it are rejected. | Action buttons disappear after menu refresh. | `core.auth.forbidden` |
| A staff member is removed | Membership status becomes `removed`; tokens for that business stop working; device gets a wipe instruction on next contact (M25.06). | On next contact the app first pushes unsent entries; the server accepts those made before the removal if they arrive within 72 hours (OI-29); then the app deletes that business's local data (M25.06). Unsent entries are deleted (with their count shown) only when the push has not succeeded within 72 hours. [PROPOSED] | `core.business.member.removed` |
| A business is suspended by an admin | All writes return `BUSINESS_SUSPENDED`; reads and export continue. | Banner on every screen. | `core.business.suspended` |

---

## 3.0 Common conventions

Every feature in Parts 2–5 follows these conventions. A feature states only where it differs.

### 3.0.1 API basics

| Item | Rule |
|---|---|
| Base URL | `https://<api-host>/api/v1` (host depends on hosting, OI-03) |
| Format | JSON, UTF-8 |
| App authentication | `Authorization: Bearer <token>`; a Sanctum token bound to one device |
| Web authentication | Sanctum cookie session for the web business panel [PROPOSED]; the admin panel uses its own guard with TOTP |
| Business context | Path segment: `/api/v1/businesses/{business_id}/…`. User-level and platform endpoints (`/auth`, `/me`, `/locations`, `/master`) have no business segment. |
| Required app headers | `X-Device-Id` (device UUID), `X-App-Build` (integer build number), `Accept-Language: bn` or `en` |
| Trace | Every response carries `meta.trace_id`; the same ID is in server logs |

FR-API-01. The system shall reject any request whose `X-App-Build` is below `app_versions.min_supported_build` with HTTP 426 and code `APP_VERSION_UNSUPPORTED` (M25.07).

FR-API-02. The system shall resolve `business_id` from the path, check that the user has an active membership in it, and use only that business for every query in the request (M02.04).

FR-API-03. The system shall return all money and quantity values as strings, never as JSON numbers.

### 3.0.2 Response envelope

Single record:

```json
{
  "data": { "id": "0193f1c2-7a10-7c3e-9b21-5d0e8f7a1b22", "type": "voucher", "number": "SL-26-K7Q2-0042", "total": "6000.00" },
  "meta": { "trace_id": "01JEXAMPLE7Q2" }
}
```

List:

```json
{
  "data": [ { "id": "…" }, { "id": "…" } ],
  "meta": { "limit": 25, "next_cursor": "eyJzIjoiMjAyNi0xMi0wOSJ9", "trace_id": "01JEXAMPLE7Q3" }
}
```

Error:

```json
{
  "error": {
    "code": "VALIDATION_FAILED",
    "message_key": "core.validation.failed",
    "message": "কিছু তথ্য ঠিক নেই। লাল চিহ্নিত ঘর দেখুন।",
    "fields": {
      "lines.0.qty": [
        { "rule": "min", "message_key": "core.validation.min", "message": "পরিমাণ ০.০০১-এর কম হতে পারবে না", "params": { "min": "0.001" } }
      ]
    },
    "trace_id": "01JEXAMPLE7Q4"
  }
}
```

### 3.0.3 Global error codes

| Code | HTTP | When | App behaviour |
|---|---|---|---|
| `UNAUTHENTICATED` | 401 | No or invalid token | Go to login |
| `TOKEN_EXPIRED` | 401 | Token past expiry | Ask PIN or password again |
| `DEVICE_REVOKED` | 401 | Device signed out from another device or by admin | Wipe local data of all businesses, go to login |
| `FORBIDDEN` | 403 | Permission missing | Show message, hide action after menu refresh |
| `MODULE_DISABLED` | 403 | Module off for the business | Show message; a sync op is held, not shown as an error, and sent again when the module is switched on (BR-M25.01-06) |
| `BUSINESS_SUSPENDED` | 403 | Admin suspended the business | Read-only banner |
| `NOT_FOUND` | 404 | Record not in this business | Show "পাওয়া যায়নি" |
| `ID_CONFLICT` | 409 | Client UUID already used with a different payload | Report as sync error; generate a new ID only after user confirms |
| `VERSION_CONFLICT` | 409 | Edit based on an old version that the server cannot merge: the server first merges changes to different fields; this code is returned only for fields changed on both sides or a merge that breaks a rule (M25.04) | Show both versions of those fields, let user choose |
| `INVALID_TRANSITION` | 409 | Status change not allowed | Show message |
| `PERIOD_LOCKED` | 409 | Online posting dated on or before lock date | Ask for a later date |
| `INSUFFICIENT_STOCK` | 409 | Online stock-out beyond available stock | Show available quantity |
| `DEPENDENCY_REJECTED` | 409 | Sync op refers to a record rejected in the same batch | Keep both in Not sent |
| `VALIDATION_FAILED` | 422 | Field rules failed | Inline errors |
| `UNKNOWN_FIELD` | 422 | JSONB key not in `field_definitions` | Refresh definitions, show error |
| `APP_VERSION_UNSUPPORTED` | 426 | App too old | Force-update screen; unsent entries are kept |
| `RATE_LIMITED` | 429 | Too many requests or OTPs | Show wait time from `Retry-After` |
| `AI_LIMIT_REACHED` | 429 | Monthly AI limit used up | Suggest manual entry |
| `AI_UNAVAILABLE` | 503 | AI provider down or offline | Suggest manual entry |
| `SERVER_ERROR` | 500 | Unexpected | Retry later; show trace ID |

### 3.0.4 Lists: pagination, filter, sort, search

- Cursor pagination: `?limit=25&cursor=…`. Default 25, maximum 100.
- Filters: `filter[status]=posted&filter[date_from]=2026-07-01&filter[date_to]=2026-12-31`.
- Sort: `sort=-voucher_date,number` (minus means descending). Each list states its allowed sort keys; others return `VALIDATION_FAILED`.
- Search: `q=` matches names and numbers after the text normalization in §3.0.9. Minimum 1 character for Bangla, 2 for Latin.
- Booleans: a boolean query parameter (for example `hide_reversed`, `include_zero`, `low_only`) is written `true` or `false`; `1` and `0` are also accepted; any other value returns `VALIDATION_FAILED`. Where a field table's validation cell says "JSON `true` or `false`" for a query parameter, this rule applies. [PROPOSED]

### 3.0.5 IDs, idempotency and concurrency

FR-ID-01. Every primary key shall be a UUIDv7.

FR-ID-02. For records created on a device, the app shall generate the UUIDv7 and send it as `id`. The server shall keep it as the permanent ID.

FR-ID-03. If a create arrives with an `id` that already exists in the same business and entity, the server shall compare a SHA-256 hash of the normalized payload. If equal, it shall return the stored record with HTTP 200 and `meta.replayed = true`. If different, it shall return `ID_CONFLICT`.

FR-ID-04. Online creates of money or stock records from the web panel shall carry an `Idempotency-Key` header (UUID). The server shall store the key and response for 24 hours and replay the response for a repeated key.

FR-ID-05. Editable records shall carry an integer `version`; they are the records of the `merge_fields` and `no_merge` classes of BR-M25.04-01 (for example party, plot, item, crop cycle, activity, schedule, document). An update shall send the `version` it is based on and `base_values` (the value the user saw for each field it changes). If the version differs from the current one, the server shall merge as in M25.04: changes to different fields are applied; for fields changed on both sides, or a merge that breaks a rule, it shall return `VERSION_CONFLICT` with the current record in `error.current`.

FR-ID-06. Posted vouchers, stock movements and ledger entries shall never be updated; they have no `version`.

### 3.0.6 Sync contract (M25)

A minimal push and pull is built in MS1 with M25.01; MS2 completes M25.02, M25.03, M25.05 and M25.06 [PROPOSED, OI-49].

Push from device:

```json
POST /api/v1/sync/push
{
  "batch_id": "0193f1c2-8b00-7aaa-8c11-000000000001",
  "device_id": "0193f0aa-1111-7bbb-9ccc-000000000777",
  "app_build": 120,
  "ops": [
    {
      "op_id": "0193f1c2-8b00-7aaa-8c11-000000000002",
      "business_id": "0193e000-0000-7000-8000-00000000f001",
      "entity": "voucher",
      "action": "create",
      "id": "0193f1c2-7a10-7c3e-9b21-5d0e8f7a1b22",
      "base_version": null,
      "device_time": "2026-12-09T08:15:00+06:00",
      "payload": { "voucher_type": "sale", "voucher_date": "2026-12-09", "…": "same body as the online create API" }
    }
  ]
}
```

Response:

```json
{
  "data": {
    "results": [
      { "op_id": "0193f1c2-8b00-7aaa-8c11-000000000002", "status": "flagged", "flags": ["shortage"], "record": { "id": "…", "number": "SL-26-K7Q2-0042" } }
    ]
  },
  "meta": { "trace_id": "01JEXAMPLE7Q5" }
}
```

| Rule | Value |
|---|---|
| Actions | `create`, `update`, `transition`, `reverse`, `archive`, `delete` |
| Batch limit | 100 ops and 1 MB per batch [PROPOSED] |
| Processing | In array order. Each op in its own database transaction. One failed op does not stop the others, except ops that refer to it (`DEPENDENCY_REJECTED`). |
| Op status | `applied` (may carry `merged_fields`, the fields kept from another user's change, or `noop`, the transition already reached) · `replayed` (already had it) · `flagged` (applied with a warning: `shortage`, `posted_late`) · `rejected` (with `error_code` and `fields`) |
| Pull | `GET /api/v1/sync/pull?business_id=…&cursor=…&limit=500` returns changes (`upsert` or `delete` with the record) and a `config` block with `menu_version`, `field_definitions_version`, enabled modules. The cursor is opaque: it encodes (`txid`, `seq`) of `sync_changes`, not the bare `seq` (BR-M25.05-02). An empty cursor starts the first full download, page by page. |
| Scope | Only enabled modules, and only records the user's role can view |
| Retry | On network failure: 30 s, 1 min, 2 min, 5 min, 15 min, then every 15 min; plus a "Sync now" button and a retry when the network returns [PROPOSED] |
| Order safety | The app keeps ops in creation order and never sends an op before the ops it depends on |

Conflict rules are specified with M25.04 in Part 4. In short: posted records never conflict; master records use `version` and merge changes to different fields; the same field changed on both sides is settled by the user (M25.04); stock shortage is accepted and flagged (AUD B-01); entries dated in a locked period are posted late (§3.0.11).

### 3.0.7 Numbers, money and rounding

| Kind | Database | API | Display (bn) | Rounding |
|---|---|---|---|---|
| Money | `NUMERIC(14,2)` | `"6000.00"` | ৳৬,০০০.০০ | Half-up to 2 decimals, per line |
| Quantity | `NUMERIC(14,3)` [PROPOSED, OI-16] | `"200.000"` | ২০০ (trailing zeros hidden) | Half-up to 3 decimals |
| Rate, unit cost | `NUMERIC(14,4)` [PROPOSED] | `"30.0000"` | ৳৩০.০০ | Half-up to 4 decimals |
| Unit conversion factor | `NUMERIC(18,6)` | `"40.000000"` | — | — |
| Percentage | `NUMERIC(5,2)` | `"50.00"` | ৫০% | Half-up to 2 decimals |

BR-NUM-01. Line amount = round₂(quantity × rate). Voucher total = Σ line amounts − discount. Totals are never split back into lines.

BR-NUM-02. Base quantity = round₃(entered quantity × conversion factor to the item's base unit).

Example: 5 মণ of rice at ৳1,200.00 per মণ, with 1 মণ = 40 kg.

| Step | Calculation | Result |
|---|---|---|
| Line amount | 5 × 1,200.00 | ৳6,000.00 |
| Base quantity | 5 × 40.000000 | 200.000 kg |
| Rate per base unit | 6,000.00 ÷ 200.000 | ৳30.0000 per kg |

BR-NUM-03. Money fields that must be positive accept 0.01 to 999,999,999,999.99. Quantity fields accept 0.001 to 99,999,999,999.999. Rate and unit cost fields accept 0.0000 to 9,999,999,999.9999, the most `NUMERIC(14,4)` holds; a larger value is refused with `core.validation.max`, never left to the database.

BR-NUM-04. Display uses Indian digit grouping (১২,৩৪,৫৬৭.৮৯) with Bangla digits in Bangla and ASCII digits in English. [PROPOSED]

### 3.0.8 Dates and time

| Item | Rule |
|---|---|
| Business dates (`voucher_date`, `occurred_on`) | PostgreSQL `date`, meaning the calendar day in Asia/Dhaka. API format `YYYY-MM-DD`. |
| Timestamps | `timestamptz`, stored in UTC; API ISO 8601 with offset |
| Device time | Every offline-created record stores `device_time` as sent and `server_time` at receipt (PLAN offline rule) |
| UI format | DD/MM/YYYY; Bangla digits in Bangla (০৯/১২/২০২৬) |
| Bangla calendar | Detail screens and memos may show the Bangla date as a second line, using the revised Bangladesh calendar where ১ বৈশাখ = 14 April. Example: 9 December 2026 = ২৪ অগ্রহায়ণ ১৪৩৩. [PROPOSED, OI-19] |
| Fiscal year | July to June. FY label = start year, e.g. FY 2026 = 1 July 2026 to 30 June 2027. |

BR-DATE-01. A business date shall not be later than today in Asia/Dhaka by the server clock. Business dates are the dates of things that have happened: voucher, stock movement and activity dates, opening dates, and other past facts such as an asset's `acquired_on`. The admin effective dates of the location tree follow the same rule: `locations.valid_from` on the admin location form (Part 2a §3.3.0) and the `effective_date` of an M03.09 change. So a gazette change is entered on or after the day it takes effect. Plan dates are not business dates and may be in the future: schedule `starts_on` and `ends_on` (M41.03), the start and end of an agreement such as a lease's `lease_from` and `lease_to` (M05.03), due dates and planned starts. Online, a later business date returns `VALIDATION_FAILED`. Offline, the app blocks it; if the device clock is wrong and the server receives a future date, the server sets the date to the server's today and flags the record `date_corrected`. [PROPOSED]

BR-DATE-02. Back-dated entries are allowed when the date is after the lock date.

### 3.0.9 Bangla text, digits and mobile numbers (M04.05)

BR-TXT-01. All text input shall be normalized to Unicode NFC, trimmed, with runs of spaces collapsed to one, and zero-width spaces (U+200B, U+FEFF) removed. ZWJ and ZWNJ (U+200D, U+200C) are kept. The legacy khanda-ta sequence (ত + ্ + ZWJ) is converted to ৎ (U+09CE). [PROPOSED]

BR-TXT-02. Search shall apply the same normalization to the query and compare against normalized, lower-cased text with trigram similarity (`pg_trgm`). The MS1 spike must prove that Bangla letters are treated as word characters in the database locale (AUD C-05); if not, use an ICU collation.

BR-TXT-03. Numeric fields shall accept Bangla digits (০–৯), ASCII digits (0–9) or a mix, plus one decimal point and optional thousands commas. The app and server convert them to ASCII before validation. Example: input "১২,৫০০.৫" is stored as 12500.50.

BR-TXT-04. Mobile numbers shall be accepted as `01XXXXXXXXX`, `+8801XXXXXXXXX` or `8801XXXXXXXXX`, with spaces, hyphens or Bangla digits. After normalization the value must match `^\+8801[3-9]\d{8}$`; otherwise error `core.validation.mobile_invalid`.

BR-TXT-05. Mobile numbers shall be stored encrypted, with an HMAC-SHA256 hash (server-side key) for lookup and uniqueness, and the last 4 digits for display (`•••••••4567`). Plan rule 22. [PROPOSED]

BR-TXT-06. Person and party names: 2–100 characters after normalization; Bangla or Latin letters, spaces, `.`, `-`, `'`.

### 3.0.10 Document numbering [PROPOSED, OI-15]

Numbers must be final at creation, because a farmer may share a memo while offline.

Format: `<PREFIX>-<FY>-<DEVICE>-<SEQ>`

| Part | Meaning | Example |
|---|---|---|
| PREFIX | Two letters per voucher or record type (list in §5.6) | SL = sale |
| FY | Last two digits of the start year of the fiscal year in which the `voucher_date` falls | 26 |
| DEVICE | 4-character code given to each device at registration, unique across the platform; the web panel uses `SRV0` and a server sequence kept in `document_sequences` (FR-M13.12-06) | K7Q2 |
| SEQ | Running number per business, prefix, FY and device, at least 4 digits | 0042 |

Example: `SL-26-K7Q2-0042`. After reinstalling the app, a device gets a new code, so numbers never repeat. Numbers are unique per business (database constraint).

### 3.0.11 Posting, reversal and lock date (M13.01, M13.11)

BR-POST-01. Saving a voucher and posting its ledger entry and stock movements shall happen in one database transaction. If any part fails, nothing is saved.

BR-POST-02. Every ledger entry shall balance: Σ debit = Σ credit, checked by the posting service and again by a deferred database constraint at commit. Each line has exactly one non-zero side, and both sides are ≥ 0.

BR-POST-03. A posted voucher has one original ledger entry, unless every line of the posting is zero; then no entry is written and the calling feature decides whether the document may exist without one (FR-M13.11-05). A reversal creates one reversal entry with debit and credit swapped, reverses its stock movements with opposite sign, sets the voucher to `reversed`, and records the reason (10–250 characters).

BR-POST-04. A reversal is dated on the original voucher date if that date is after the lock date, otherwise on the day after the lock date. [PROPOSED]

BR-POST-05. A reversal cannot itself be reversed. To redo, the user creates a new voucher.

BR-POST-06. An online reversal that would make any stock balance negative shall be rejected with `INSUFFICIENT_STOCK` listing the items. [PROPOSED]

BR-POST-07. Each business has a `lock_date`. Online postings and reversals dated on or before it are rejected with `PERIOD_LOCKED`.

BR-POST-08. An offline-created record that reaches the server with a date on or before the lock date shall be accepted. Its ledger entry is dated the day after the lock date, `posted_late = true`, the voucher keeps its original `voucher_date`, and the owner receives an in-app notification (NTF-38). [PROPOSED, OI-18]

BR-POST-09. No module writes to `ledger_entries` or `ledger_lines` directly. An architecture test fails the build if any class outside the Ledger module does.

### 3.0.12 Permission keys

Format: `<module_key>.<resource>.<action>`. Actions: `view`, `create`, `update`, `delete`, `approve`, `export`, `reverse`, `confirm_ai`.

Examples: `core.sales.sale.create`, `core.ledger.lock_date.approve`, `agri.crop_cycle.activity.create`, `core.party.party.export`.

The module manifest lists every key with Bangla and English labels. Roles store keys. A new module's keys appear in the role editor automatically and are granted to nobody except the Owner (MOD M02 rule).

### 3.0.13 Message keys and global validation messages

Format: `<module_key>.<feature>.<event>`, for example `core.sales.sale.created`. Every key has Bangla and English text. Parameters use `{name}`. Numbers inside Bangla messages are shown with Bangla digits.

| Key | Bangla | English |
|---|---|---|
| `core.validation.failed` | কিছু তথ্য ঠিক নেই। লাল চিহ্নিত ঘর দেখুন। | Some information is not right. Check the fields marked in red. |
| `core.validation.required` | {field} দিতে হবে | {field} is required |
| `core.validation.min` | {field} {min}-এর কম হতে পারবে না | {field} cannot be less than {min} |
| `core.validation.max` | {field} {max}-এর বেশি হতে পারবে না | {field} cannot be more than {max} |
| `core.validation.max_length` | {field} সর্বোচ্চ {max} অক্ষর | {field} can have at most {max} characters |
| `core.validation.min_length` | {field} কমপক্ষে {min} অক্ষর হতে হবে | {field} must have at least {min} characters |
| `core.validation.pattern` | {field}-এর লেখার ধরন ঠিক নেই | {field} is not in the right format |
| `core.validation.decimals` | {field}-এ দশমিকের পরে সর্বোচ্চ {n} ঘর | {field} can have at most {n} decimal places |
| `core.validation.date_future` | ভবিষ্যতের তারিখ দেওয়া যাবে না | A future date is not allowed |
| `core.validation.mobile_invalid` | সঠিক মোবাইল নম্বর দিন (যেমন ০১৭১২৩৪৫৬৭৮) | Enter a valid mobile number (e.g. 01712345678) |
| `core.validation.unique` | এই {field} আগেই আছে | This {field} already exists |
| `core.validation.exists` | বাছাই করা {field} পাওয়া যায়নি | The selected {field} was not found |
| `core.validation.unknown_field` | ফর্মটি পুরনো। আবার খুলে চেষ্টা করুন। | This form is out of date. Open it again and retry. |
| `core.auth.forbidden` | এই কাজের অনুমতি আপনার নেই | You do not have permission for this |
| `core.registry.module.disabled` | এই অংশটি এই ব্যবসায় বন্ধ আছে | This feature is turned off for this business |
| `core.ledger.period_locked` | {date} পর্যন্ত হিসাব বন্ধ। পরের তারিখ দিন। | Accounts are closed up to {date}. Use a later date. |
| `core.inventory.insufficient_stock` | {item}-এর মজুদ আছে {qty}। এর বেশি দেওয়া যাবে না। | Only {qty} of {item} in stock. You cannot use more. |
| `core.sync.saved_offline` | সংরক্ষিত হয়েছে। Internet পেলে পাঠানো হবে। | Saved. It will be sent when internet is available. |
| `core.common.server_error` | সমস্যা হয়েছে। একটু পরে আবার চেষ্টা করুন। (কোড: {trace}) | Something went wrong. Please try again later. (Code: {trace}) |

### 3.0.14 Audit log events (M02.05)

| Field | Content |
|---|---|
| `event` | `<module_key>.<resource>.<verb>`, e.g. `core.sales.sale.reversed` |
| `actor_type` | `user`, `admin`, `system`, `ai` |
| `actor_user_id`, `device_id`, `ip` | Who and from where |
| `business_id` | Null for user-level and platform events |
| `subject_type`, `subject_id` | The record affected |
| `changes` | `{ "field": [old, new] }`; sensitive values masked |
| `request_id`, `created_at` | Trace and time |

FR-AUD-01. The system shall write an audit event for: every create, update, archive and reversal of business data; login, logout, failed login, OTP sent and failed; membership, role and permission changes; module on and off; lock-date changes; exports; every admin action; AI draft confirmed or discarded; account deletion steps.

FR-AUD-02. The application database role shall have INSERT but not UPDATE or DELETE rights on `audit_logs`.

FR-AUD-03. Audit records shall be kept 6 years [ASSUMPTION — OI-20; BLOCKED-G2 for the final period].

### 3.0.15 Status naming

Statuses are stored as lower-case English (`posted`, `reversed`, `planned`). Labels come from keys `status.<entity>.<status>`. Allowed transitions for typed entities live in `entity_types.rules.transitions`. The server rejects any other transition with `INVALID_TRANSITION`.

### 3.0.16 Files and photos

| Rule | Value |
|---|---|
| Upload | `POST /api/v1/businesses/{id}/attachments` returns a pre-signed upload URL for S3-compatible storage |
| Types | JPEG, PNG, WebP, PDF |
| Maximum size | Platform setting `attachment.max_file_mb`, default 10 MB per file [PROPOSED] |
| Images | The app resizes to at most 1600 px on the long side, JPEG quality 80, then applies the image orientation and removes EXIF data (GPS position, phone model) before hashing and upload [PROPOSED] |
| Offline | The attachment row is created with `upload_status = pending`; the file uploads when online |
| Access | Download through short-lived signed URLs (10 minutes) after a permission check [PROPOSED] |

---

## 4. UI/UX

### 4.1 Design rules for field users

FR-UI-01. The app shall open in Bangla by default. The user can switch to English on the first screen and in Settings. Use হিসাবডালি in Bangla and HisabDali in English for the product name on app and web sign-in, web panel headers, store listings and document footers. The brand applies across business types and to the R2 storefront (Plan Q20).

FR-UI-02. Every touch target shall be at least 48 × 48 dp. Primary buttons are full width, 56 dp high, at the bottom of the screen.

FR-UI-03. Body text shall be at least 16 sp; amounts in forms at least 20 sp. Layouts shall not clip at 130% system font scale. [PROPOSED]

FR-UI-04. Amount and quantity fields shall open a numeric keypad with a decimal key.

FR-UI-05. Pickers with more than 7 options (party, item, location, plot) shall have search, and show the 5 most recently used options first.

FR-UI-06. Every create form shall save to the device first. Until synced, the record shows a "পাঠানো বাকি" (not sent) badge.

FR-UI-07. The app bar shall show the connection state: online, offline, or syncing with the count of unsent entries.

FR-UI-08. Reversal, archive, staff removal and switching a module off shall need a confirmation dialog that states the effect in one sentence.

FR-UI-09. Colour shall never be the only signal; text contrast shall be at least 4.5:1.

FR-UI-10. The app shall run on a 5-inch, 720 × 1280, Android 8 phone with 2 GB RAM. [PROPOSED; DISC-09]

FR-UI-11. Every web page shall show the same text in Bangla and English. The language switch is in the top bar of every web layout (public, sign-in, panel, admin, storefront) and keeps the user on the same page. Bangla pages show numbers and dates in Bangla digits.

FR-UI-12. During MS1a (UI prototype) every CRUD module shall have its list, detail, add form and edit form pages. Each form shows every user-entered field of its table (§5.3; system columns such as ids, hashes and timestamps excluded) with the input type of §3.0.7–3.0.9, and next to each field its rule: a red * when required, the maximum length, the number range and the help text. The edit form is filled from the seeded record, and fields that cannot change after creation are shown disabled. The save button looks like a normal button but sends nothing (a development rule; no "শীঘ্রই চালু হবে" / "Coming soon" text is shown anywhere); there is no delete button. No record is saved, changed or deleted, and no file is downloaded. Once the product owner approves a module's four pages, that module's save, update and delete are switched on together, with their server validation, database rules and feature tests; other modules keep their forms disabled until they are approved. Website pages and dashboard layouts (MS1a parts 1 and 2) come before any CRUD module. The public website (W-PUBLIC, W-STORE) shows every service and every business type as available and carries no "coming soon", "proposed", "draft" or release label, because it goes live only after every service is built (owner decision, 13 December 2026).

FR-UI-13. The business panel and the admin panel shall each let the user switch the theme: light or dark mode, and one main colour from a fixed list of at least six colours that keep the contrast of FR-UI-09. The choice applies at once without a reload, is kept per user (`users.ui_theme`, `users.ui_color`) and follows the user to every device. Before sign-in, the website follows the device's light or dark setting. [PROPOSED]

FR-UI-14. Both dashboards shall have a notification bell in the top bar with the count of unread notifications. It opens a short list of the latest ten, each with its time and a link to its record, and "সব দেখুন" / "See all" leads to the full list (PG-W26 for the business panel, the same list for admins). Opening a notification marks it read. [PROPOSED]

FR-UI-15. The admin panel shall use its own layout (W-ADMIN), separate from the business panel (W-PANEL): its own sidebar groups (§4.2), a header label "হিসাবডালি Admin" and a different default colour, so a staff member signed in to both can always tell them apart. Admin routes and business-panel routes never share a page.

### 4.2 Navigation

#### App

```
┌───────────────────────────────────────────┐
│ ☰ রহিম খামার ▾        ⟳ ২      🔔         │  business switcher · sync state · notifications
├───────────────────────────────────────────┤
│                 (screen)                  │
│                                       ( + )│  quick entry
├───────────────────────────────────────────┤
│  হোম   লেনদেন   খামার   রিপোর্ট   আরও      │  bottom navigation
└───────────────────────────────────────────┘
```

The server builds the menu from enabled modules and the user's permissions (M31.05). Sample for business type "farm":

```json
{
  "menu_version": 7,
  "business_type": "farm",
  "tabs": [
    { "key": "home", "label_bn": "হোম", "label_en": "Home", "route": "/home" },
    { "key": "transactions", "label_bn": "লেনদেন", "label_en": "Transactions", "route": "/vouchers" },
    { "key": "farm", "label_bn": "খামার", "label_en": "Farm", "route": "/farm", "module": "agri.farm" },
    { "key": "reports", "label_bn": "রিপোর্ট", "label_en": "Reports", "route": "/reports" },
    { "key": "more", "label_bn": "আরও", "label_en": "More", "route": "/more" }
  ],
  "quick_entry": [
    { "key": "sale", "label_bn": "বিক্রি", "label_en": "Sale", "route": "/vouchers/new/sale", "permission": "core.sales.sale.create" },
    { "key": "purchase", "label_bn": "কেনা", "label_en": "Purchase", "route": "/vouchers/new/purchase", "permission": "core.purchase.purchase.create" },
    { "key": "expense", "label_bn": "খরচ", "label_en": "Expense", "route": "/vouchers/new/expense", "permission": "core.ledger.expense.create" },
    { "key": "collection", "label_bn": "টাকা পেলাম", "label_en": "Money received", "route": "/vouchers/new/collection", "permission": "core.sales.collection.create" },
    { "key": "supplier_payment", "label_bn": "টাকা দিলাম", "label_en": "Money paid", "route": "/vouchers/new/supplier_payment", "permission": "core.purchase.supplier_payment.create" },
    { "key": "activity", "label_bn": "কাজের হিসাব", "label_en": "Field work", "route": "/activities/new", "permission": "agri.crop_cycle.activity.create" },
    { "key": "attendance", "label_bn": "হাজিরা", "label_en": "Attendance", "route": "/attendance/new", "permission": "agri.labor.attendance.create" },
    { "key": "harvest", "label_bn": "ফসল তোলা", "label_en": "Harvest", "route": "/harvests/new", "permission": "agri.harvest.harvest.create" },
    { "key": "ai", "label_bn": "বলে এন্ট্রি", "label_en": "Speak an entry", "route": "/ai/entry", "module": "ai.assistant", "online_only": true }
  ]
}
```

| Tab | Contents |
|---|---|
| হোম | Dashboard (PG-A13) |
| লেনদেন | Three sub-tabs: সব লেনদেন (all vouchers), বাকি খাতা (parties), ক্যাশবুক (accounts) |
| খামার | Plots · Crop cycles · Calendar · Workers · Machinery · Harvest and lots · Stock |
| রিপোর্ট | Report list from the report registry (M23.06) |
| আরও | Business settings · Staff and roles · Modules · Loans and দাদন · Owner money · Opening balances · Documents · Items and units · Sync status · Notifications · Profile · Language · Security (PIN, devices) · Help and feedback · Data export · Policies · Log out · Delete account |

#### Web business panel

Left sidebar: Dashboard · Farm (Plots, Crop cycles, Activities, Calendar, Workers and wages, Machinery, Harvest and lots) · Stock (Items, Movements, Lots, Stores) · Parties and dues · Sales · Purchases · Expenses and income · Accounts and cashbook · Loans and দাদন · Reports · Documents · Settings (Business, Staff and roles, Modules, Lock date, Opening balances, Audit log, Export). Top bar: business switcher, language, user menu.

#### Admin panel

Groups: Users and businesses · Location · Master data · Platform config (business types, modules and rollout, entity types and fields, account templates) · Content (notification templates, policy pages, help, app versions) · Monitoring (AI usage and review, SMS usage, audit log, location report) · Compliance (exports, deletion requests, breach log) · Admin users.

### 4.3 Page list

Roles: O Owner · M Manager · D Data entry · V Viewer · All = any signed-in user · Pub = not signed in.

#### App pages

| ID | Page (BN / EN) | Roles | Sub-modules | Offline |
|---|---|---|---|---|
| PG-A01 | শুরু / Splash and version check | Pub | M25.07 | Yes |
| PG-A02 | ভাষা বাছাই / Language | Pub | M04.05 | Yes |
| PG-A03 | মোবাইল নম্বর / Mobile number | Pub | M01.01 | No |
| PG-A04 | OTP যাচাই / Verify OTP | Pub | M01.01, M01.06 | No |
| PG-A05 | সম্মতি / Consent | Pub | M26.04, M24.04 | No |
| PG-A06 | পাসওয়ার্ড ও PIN / Password and PIN | All | M01.02, M25.06 | No |
| PG-A07 | লগইন / Login | Pub | M01.02 | No |
| PG-A08 | PIN দিয়ে খুলুন / Unlock with PIN | All | M25.06 | Yes |
| PG-A09 | অ্যাকাউন্ট উদ্ধার / Account recovery | Pub | M01.02, M01.06 | No |
| PG-A10 | ব্যবসার ধরন / Business type · pick an active type after sign-up or from New business. Planned types show “শীঘ্রই” (BR-M31.02-03). | All | M31.02 | No |
| PG-A11 | ব্যবসার তথ্য ও মডিউল / Business setup · name, area, optional address, automatic modules and eligible optional module switches. On confirmation the server applies the preset and opens the new business dashboard. | O | M02.01, M31.02 | No |
| PG-A12 | এলাকা বাছাই / Location picker (component) | All | M03.06, M03.07, M03.08 | Yes (cached) |
| PG-A13 | হোম / Dashboard | O M D V | M23.03 | Yes |
| PG-A14 | ব্যবসা বদল ও সার্বিক / Business switcher and combined view | All | M01.04, M02.01, M13.06 | Yes |
| PG-A15 | নতুন এন্ট্রি / Quick entry sheet | O M D | M31.05 | Yes |
| PG-A16 | খামারের তথ্য / Farm profile | O M D V (edit O M) | M05.01 | Yes |
| PG-A17 | জমির তালিকা / Plot list | O M D V | M05.02, M33.01 | Yes |
| PG-A18 | জমি যোগ/বদল / Plot form | O M D | M05.02, M05.03, M31.07 | Yes |
| PG-A19 | জমির বিস্তারিত / Plot detail | O M D V | M05, M33.02, M34.01 | Yes |
| PG-A20 | ফসলের চক্র / Crop cycle list | O M D V | M06.01 | Yes |
| PG-A21 | চক্র যোগ/বদল / Crop cycle form | O M D | M06.01, M41.01 | Yes |
| PG-A22 | চক্রের বিস্তারিত / Crop cycle detail | O M D V | M06, M08.04, M41 | Yes |
| PG-A23 | কাজের এন্ট্রি / Activity form | O M D | M06.02, M06.03, M41.02 | Yes |
| PG-A24 | কাজের ক্যালেন্ডার / Crop calendar | O M D V | M06.04, M41.03 | Yes |
| PG-A25 | শ্রমিক / Workers | O M D V | M07.01 | Yes |
| PG-A26 | হাজিরা ও মজুরি / Attendance and wages | O M D | M07.02 | Yes |
| PG-A27 | অগ্রিম ও বাকি মজুরি / Wage advance and dues | O M D V (V read only) | M07.03 | Yes |
| PG-A28 | যন্ত্র / Machinery | O M D V | M07.04, M33.01 | Yes |
| PG-A29 | ফসল তোলা / Harvest entry | O M D | M08.01, M08.02, M08.03 | Yes |
| PG-A30 | ফসলের অন্য ব্যবহার / Other use of crop | O M D (reversal O M) | M08.05 | Yes |
| PG-A31 | মজুদ / Stock list | O M D V | M09.01, M09.04 | Yes |
| PG-A32 | পণ্য যোগ/বদল / Item form | O M | M09.01, M04.02 | Yes |
| PG-A33 | মজুদ সমন্বয় / Stock movement form | O M | M09.02 | Yes |
| PG-A34 | লট / Lots | O M D V | M09.03 | Yes |
| PG-A35 | গুদাম / Stores | O M | M09.01, M08.03 | Yes |
| PG-A36 | পক্ষের তালিকা / Parties | O M D V | M10.01, M10.04 | Yes |
| PG-A37 | পক্ষ যোগ/বদল / Party form | O M D | M10.01, M10.03, M10.04 | Yes |
| PG-A38 | বাকি খাতা / Party ledger | O M D V | M10.02, M13.04 | Yes |
| PG-A39 | বিক্রি / Sale form | O M D | M12.01 | Yes |
| PG-A40 | টাকা পেলাম / Collection form | O M D | M12.02 | Yes |
| PG-A41 | বিক্রি ফেরত / Sales return | O M | M12.03 | Yes |
| PG-A42 | মেমো / Memo preview and share | O M D | M12.04, M11.01, M07.03 | Yes |
| PG-A43 | কেনা / Purchase form | O M D | M11.01, M11.04 | Yes |
| PG-A44 | টাকা দিলাম / Supplier payment | O M D | M11.02 | Yes |
| PG-A45 | কেনা ফেরত / Purchase return | O M | M11.03 | Yes |
| PG-A46 | খরচ ও আয় / Expense and income form | O M D | M13.03 | Yes |
| PG-A47 | লেনদেনের তালিকা ও বিস্তারিত / Voucher list and detail | O M D V | M13.12 | Yes |
| PG-A48 | ক্যাশবুক / Accounts and cashbook | O M V | M13.02 | Yes |
| PG-A49 | টাকা স্থানান্তর / Transfer | O M | M13.08 | Yes |
| PG-A50 | শুরুর হিসাব / Opening balances | O M | M13.08, M10.01, M09.01 | No |
| PG-A51 | ঋণ ও দাদন / Loans and দাদন | O M V (V read only) | M13.05 | Yes |
| PG-A52 | মালিকের টাকা ও নিজের ব্যবসার লেনদেন / Owner money and inter-business | O | M13.09 | Yes for owner contribution and drawing; the inter-business type needs internet (FR-M13.09-06) |
| PG-A53 | পাওনা-দেনা / Receivables and payables | O M V | M13.04 | Yes |
| PG-A54 | রিপোর্টের তালিকা / Reports hub | All | M23.06 | Yes |
| PG-A55 | লাভ-ক্ষতি / Profit and loss | O M V | M13.06, M33.02 | Yes for holders of `core.ledger.ledger.view` and periods inside the downloaded window; otherwise MSG-M13.06-05 (FR-M13.06-10) |
| PG-A56 | ফসলের খরচ ও ফলন / Crop cost and yield | All (Data entry: quantities only) | M23.01, M08.04 | Yes |
| PG-A57 | মজুদ, বিক্রি, খরচ, বাকি রিপোর্ট / Stock, sales, expense, dues reports | O M V | M23.02 | Yes |
| PG-A58 | বলে এন্ট্রি / AI entry and confirm | O M D | M36.02 | No |
| PG-A59 | প্রোফাইল / Profile and address | All | M01.03 | No |
| PG-A60 | নিরাপত্তা / Security: PIN, devices, change mobile | All | M01.05, M01.06, M25.06 | No |
| PG-A61 | ব্যবসার সেটিংস / Business settings and lock date | O | M02.01, M13.01, M04.06 | No |
| PG-A62 | কর্মী ও ভূমিকা / Staff and roles | O | M02.02, M02.03 | No |
| PG-A63 | মডিউল / Modules | O | M31.03 | No |
| PG-A64 | কাগজপত্র / Documents and photos | O M D V | M34.01, M05.04 | Yes |
| PG-A65 | নোটিফিকেশন / Notifications and preferences | All | M22.02, M22.03 | Yes |
| PG-A66 | সিঙ্ক অবস্থা / Sync status and Not sent | All | M25.01, M25.02, M25.03, M25.04 | Yes |
| PG-A67 | সাহায্য ও মতামত / Help, tutorial, feedback | All; Pub for the articles of public pages, reached from PG-A03, PG-A04, PG-A07 and PG-A09 and served without a token (FR-M01.07-01) | M01.07 | Partly |
| PG-A68 | ডাটা ও অ্যাকাউন্ট / Data export and delete account | O, All | M26.07, M01.05, M26.04 | No |
| PG-A69 | নীতিমালা / Terms and privacy | Pub | M24.04 | Yes (cached) |
| PG-A70 | আমন্ত্রণ গ্রহণ / Accept staff invite | All | M02.02 | No |

#### Web business panel pages

The web panel has the same features as the app, laid out for a larger screen. It needs internet; it has no offline mode.

| ID | Page | Same content as | Web-only additions |
|---|---|---|---|
| PG-W01 | Login and OTP | PG-A03, A04, A07 | "Remember this browser" for 30 days [PROPOSED] |
| PG-W02 | Business picker and new-business setup | PG-A14, A10–A11 | First setup follows sign-up. “নতুন ব্যবসা” reuses the type picker, business details and automatic-module preview. The picker switches between businesses after setup. |
| PG-W03 | Dashboard | PG-A13 | Larger charts |
| PG-W04 | Plots | PG-A17–A19 | Table with area totals |
| PG-W05 | Crop cycles | PG-A20–A22 | Side-by-side comparison of two cycles [PROPOSED] |
| PG-W06 | Activities | PG-A23 | Bulk view by date |
| PG-W07 | Calendar | PG-A24 | Month grid |
| PG-W08 | Workers and wages | PG-A25–A27 | Weekly attendance grid (workers × days) |
| PG-W09 | Machinery | PG-A28 | — |
| PG-W10 | Harvest and lots | PG-A29, A30, A34 | — |
| PG-W11 | Items, stock, movements, stores | PG-A31–A33, A35 | — |
| PG-W12 | Parties and dues | PG-A36–A38 | Statement print |
| PG-W13 | Sales | PG-A39–A42 | — |
| PG-W14 | Purchases | PG-A43–A45 | — |
| PG-W15 | Expenses and income | PG-A46 | — |
| PG-W16 | All vouchers | PG-A47 | Excel export |
| PG-W17 | Accounts, cashbook, transfers | PG-A48, A49, A53 | — |
| PG-W18 | Loans, দাদন, owner money | PG-A51, A52 | — |
| PG-W19 | Reports | PG-A54–A57 | PDF and Excel export |
| PG-W20 | Documents | PG-A64 | Drag-and-drop upload |
| PG-W21 | Settings: business, lock date, staff, roles, modules, opening balances, audit log, export | PG-A50, A61–A63, A68 | Role editor with permission checklist; audit log viewer |

#### Admin pages

| ID | Page | Sub-modules |
|---|---|---|
| PG-D01 | Admin login and TOTP | M24.01 |
| PG-D02 | Admin users and platform roles | M24.01 |
| PG-D03 | Platform settings | M24.01 |
| PG-D04 | Users | M24.02 |
| PG-D05 | Businesses | M24.02 |
| PG-D06 | Locations | M24.03, M03.05, M03.09 |
| PG-D07 | Village proposals | M03.07 |
| PG-D08 | Items, crops and varieties; tab "কাজের তালিকা" (crop task lists) | M24.03, M04.01, M04.02, M06.04 |
| PG-D09 | Units and conversions | M04.03 |
| PG-D10 | Categories | M04.02, M04.04 |
| PG-D11 | Business types, presets and templates | M31.02, M04.06 |
| PG-D12 | Modules and rollout | M31.01, M24.10 |
| PG-D13 | Entity types and field definitions | M31.06 |
| PG-D14 | Notification templates | M22.03 |
| PG-D15 | Policy pages | M24.04 |
| PG-D16 | Help articles and feedback | M01.07 |
| PG-D17 | App versions | M25.07 |
| PG-D18 | AI usage, limits and quality review | M36.07, M36.08 |
| PG-D19 | SMS usage | M22.01 |
| PG-D20 | Audit log | M02.05 |
| PG-D21 | Data exports, deletion requests, breach log | M26.07, M01.05, M26.08 |
| PG-D22 | Location-wise report | M23.04 |

#### Public web pages

Served without a sign-in. They use layout W-PUBLIC (W-STORE for PG-P06 to PG-P08). Sign-in, sign-up and forgot password (PG-W01, PG-W24) also belong to the website part of MS1a and use W-PUBLIC too, so they keep the home page's top menu and footer; the form sits in one rounded card: on a large screen a green side panel with three short points and the free-month note sits on the left; on a phone only the form shows. Fields are large (48 px tall, 16 px text so a phone does not zoom) with an icon, passwords have a show / hide button, and sign-up and forgot password show a three-step bar (sign-up: verify mobile, your details, get started) (owner decision, 13 December 2026).

| ID | Page | Sub-modules | Release |
|---|---|---|---|
| PG-P01 | হোম / Home: what HisabDali does, all services, all business types, how to start, app download link, sign-in and sign-up buttons | M24.04 | R1 (MS1a) |
| PG-P02 | সুবিধা ও ব্যবসার ধরন / Features and business types (every service and every business type, all shown as available) | M31.02 | R1 (MS1a) |
| PG-P03 | দাম / Pricing (tiers from M32; prices set by admin, no "প্রস্তাবিত" label on the site) | M32.01 | R1 (MS1a), live in R2 |
| PG-P04 | সাহায্য / Help articles (public part of PG-A67) | M01.07 | R1 |
| PG-P05 | নীতিমালা / Policy pages (terms, privacy) | M24.04 | R1 |
| PG-P06 | দোকান / Storefront home | M16.01 | R2 (MS1a view only) |
| PG-P07 | পণ্যের তালিকা / Product list by category and search | M16.01, M16.02 | R2 (MS1a view only) |
| PG-P08 | পণ্যের বিস্তারিত / Product details | M16.02 | R2 (MS1a view only) |
| PG-P09 | আমাদের সম্পর্কে / About us | M24.04 | R1 (MS1a) |
| PG-P10 | যোগাযোগ / Contact (address, phone, a message form; its button sends nothing in MS1a) | M01.07 | R1 (MS1a) |
| PG-P11 | ব্যবসার ধরন / All business types: search box, group filter, a card per type that opens PG-P12 | M31.02 | R1 (MS1a) |
| PG-P12 | একটি ব্যবসার ধরন / One business type: what it is for, a sample of its panel menu, its menus, a day's work in four steps, the always-on modules, the modules switched on at sign-up, optional add-ons, other types in the same group | M31.02, M24.04 | R1 (MS1a) |
| PG-P13 | বিক্রেতার দোকান / Seller's page (name, area, verified mark, their products) | M16.01 | R2 (MS1a view only) |
| PG-P14 | ব্যাগ / Bag (change quantity, remove, coupon box, order summary) | M17.01 | R2 (MS1a sample, session only) |
| PG-P15 | অর্ডার দিন / Checkout (name, mobile, district from the 64-district list, thana, address, note, payment: cash on delivery, bKash, Nagad, card; delivery charge per seller from seller's district to buyer's: own district ৳50, same division ৳100, rest of the country ৳150, set by admin) | M17.01, M17.02, M19.08 | R2 (MS1a sample; no payment is taken) |
| PG-P16 | অর্ডার নিশ্চিত / Order placed (order number, where it goes, payment, items, total) | M17.01, M17.05 | R2 (MS1a sample) |
| PG-P17 | অর্ডার কোথায় আছে / Order tracking (order number, four steps: taken, packed, on the way, delivered) | M17.03, M19.04 | R2 (MS1a sample steps) |
| PG-P18 | যানবাহন / Vehicle listing (picture, year, km, fuel, condition, masked registration, price with negotiable tag; no bag: call, message or book a viewing; pickup only, BRTA transfer by the two parties) | M15.14 | R2 (MS1a sample) |
| PG-P19 | হিসাবডালিতে বিক্রি করুন / Sell on HisabDali (four steps, what can be sold incl. vehicles and licensed goods, sale area and charge tiers, seller rules) | M15.09, M15.13 | R2 (MS1a sample) |
| PG-P20 | আমার অ্যাকাউন্ট / My account (after log-in: my businesses with a panel link each and trial days left, new business, recent orders, saved addresses, quick links, log out) | M01.02, M17.05 | R1 (MS1a sample) |
| PG-P21 | আমার অর্ডার / My orders (status filter: taken, packed, on the way, delivered, cancelled; track a live order, buy again a finished one) | M17.05, M17.03 | R2 (MS1a sample) |
| PG-P22 | বিক্রেতার সাথে যোগাযোগ / Contact a vehicle seller (call: number shown only to signed-in buyers; book a viewing with day and time slot; or send a question; safety note: no advance payment before seeing) | M15.14 | R2 (MS1a sample; nothing is sent) |
| PG-P23 | পছন্দের তালিকা / Wishlist (save or remove from the product card or product page; heart with count in the shop top bar) | M16.04 | R2 (MS1a sample, session only) |
| PG-P24 | বিজ্ঞাপন / Personal ads home (categories, TOP and newest ads, safety tips) | M80.04 | R2 (MS1a sample; Part 8 §8.1) |
| PG-P25 | বিজ্ঞাপনের category / Ads in a category (district, condition and price filters, sort) | M80.04 | R2 (MS1a sample) |
| PG-P26 | একটা বিজ্ঞাপন / One ad (photos, details, seller card, number for signed-in buyers, chat, offer, report) | M80.05 | R2 (MS1a sample) |
| PG-P27 | বিজ্ঞাপন দিন / Post an ad (account only, no business; five steps; field rules Part 8 §8.3) | M80.02, M80.03, M80.07 | R2 (MS1a sample; checked, not saved) |
| PG-P28 | আমার বিজ্ঞাপন / My ads (live, being checked, sold, expired; edit, mark sold, renew) | M80.09, M80.10 | R2 (MS1a sample) |
| PG-P29 | সেবা / Services home (kinds of service, popular services, how it works) | M81.01, M81.05 | R3 (MS1a sample) |
| PG-P30 | সেবার category / Services in one kind | M81.01 | R3 (MS1a sample) |
| PG-P31 | সেবা ও সেবাদাতা / One service and its providers (own prices, rating, jobs, verified, police clearance; buyer picks) | M81.01, M81.03, M81.05 | R3 (MS1a sample) |
| PG-P32 | সেবাদাতার প্রোফাইল / Provider profile | M81.10, M81.12 | R3 (MS1a sample) |
| PG-P33 | বুকিং / Book a service (field rules Part 8 §8.4) | M81.04, M81.05 | R3 (MS1a sample; nothing is sent) |
| PG-P34 | বুকিংয়ের অবস্থা / Booking status (five steps, locked price, change provider, cancel) | M81.06, M81.08 | R3 (MS1a sample) |
| PG-P35 | খোঁজ / One search for shop, ads and services, in three tabs | M04.02, M80.04, M81.01 | R2 (shop, ads), R3 (services) |

Sections of each website page (approved 13 December 2026; content [PROPOSED]):

| Page | Sections, top to bottom |
|---|---|
| PG-P01 Home | Hero (what HisabDali does, "শুরু করুন" / "Get started" button, trial line) · all services by group · all business types · how to start in 3 steps · main features · pricing teaser · app download · footer |
| PG-P02 Features | All services grouped by module group · every business type, all shown as available |
| PG-P03 Pricing | Free, ৳199, ৳399 and ৳799 tiers · 1-month trial and grace · add-ons · SMS packs · questions and answers |
| PG-P04 Help | Search box · articles by topic · questions and answers |
| PG-P05 Policies | Terms and privacy, two pages (wording final in LEG-06) |
| PG-P06–P08 Shop | Store home (categories with counts, perks, deals, popular products, sellers) · product list (category, price range and area filters, sort, search) · product details (pictures, price and old price, rating, quantity, add to bag, buy now, delivery, seller, reviews, related); sample products only in MS1a |
| PG-P09 About | Who we are · mission · how we work |
| PG-P10 Contact | Address, phone and email (set by admin) · message form |
| PG-P11, P12 Business types | Search and group filter · card per type · one type: hero with a sample panel, menus, a day's work, always-on / at sign-up / optional modules, other types, sign-up box |
| PG-P13–P17 Shop flow | Seller page · bag · checkout in three steps (bag, address and payment, done) · order placed · tracking; demo data, nothing is charged or sent in MS1a |
| PG-P20–P23 Buyer account | My account · my orders with status filter · vehicle seller contact (call, viewing, question) · wishlist. A wrong number on tracking shows a not-found message |
| PG-P24–P28 Ads | Ads home · category with filters · one ad · post an ad (sign-in first) · my ads; layout W-MARKET with shop / ads / services tabs and one search (Part 8) |
| PG-P29–P35 Services and search | Services home · kind · service with providers · provider · booking form · booking status · one search with three tabs (Part 8) |
| PG-W01, PG-W24 | Sign-in · sign-up with OTP · forgot password: one form each. Sign-up step 3 is PG-W02 first setup: start my own business (type, name, module preview), only buy from the shop, or join a business with an invitation code. A type or plan chosen on PG-P12 or the pricing page is carried into sign-up |

#### Web account pages

| ID | Page | Same content as | Sub-modules |
|---|---|---|---|
| PG-W22 | Profile | PG-A59 | M01.03 |
| PG-W23 | Password and security | PG-A06, PG-A60 | M01.02, M01.05, M01.06 |
| PG-W24 | Forgot password (account recovery) | PG-A09 | M01.02, M01.06 |
| PG-W25 | Settings: language and theme (light/dark mode, main colour) | App: "আরও" → Language | M01.03 (FR-UI-13) |
| PG-W26 | Notifications (full list) | PG-A65 | M22.02 (FR-UI-14) |

#### Admin account pages

| ID | Page | Sub-modules |
|---|---|---|
| PG-D23 | Admin profile, password change and theme | M24.01 (FR-UI-13) |
| PG-D24 | Admin dashboard home: counts of users, businesses, active modules, AI and SMS use today [PROPOSED] | M24.02, M23.04 |
| PG-D25 | দোকানের নিয়ম / Shop rules (admin: charge per area incl. optional same-upazila rate, once per seller or per product, free delivery from an amount, widest sale area per category, seller may narrow, vehicle listing fee and days; wider area never cheaper; reset to starting values) [R2; MS1a: saved in the settings table, the shop reads it at once] | M19.09, M15.13, M15.14 |

### 4.4 Page layouts

#### Layout patterns

| Pattern | Top to bottom |
|---|---|
| P-LIST (app) | App bar with title, search and filter icons · filter chips · optional summary strip (e.g. total বাকি) · list of cards (title, subtitle, amount on the right, status chip, "not sent" dot) · pull to refresh · primary button or FAB "নতুন …" |
| P-FORM (app) | App bar with back and title · fields stacked full width, grouped in sections · inline error under each field · sticky bottom bar with total (for vouchers) and primary button "সংরক্ষণ" · on failed save, scroll to the first error |
| P-DETAIL (app) | Header card (title, status, key numbers) · sections or tabs · ⋮ menu (Edit, Reverse, Archive, Share, Print) · timeline of related records |
| P-REPORT (app) | Filter bar (presets: আজ, এই সপ্তাহ, এই মাস, এই মৌসুম, এই অর্থবছর, নিজে বাছুন) · summary cards · table or list · export button |
| W-LIST (web) | Page header with "New" button · filter bar · sortable data table (25/50/100 rows) · row click opens a side drawer with detail · export button |
| W-FORM (web) | Side drawer for short forms; full page for vouchers with many lines; same fields and rules as the app |
| D-RESOURCE (admin) | Standard admin resource: searchable, filterable table; create and edit form; view page; row actions; every change audited |
| W-PUBLIC (web) | Top bar with logo, menu (হোম, সুবিধা, দাম, সাহায্য), language switch, sign-in and sign-up buttons · page content · footer with policy links and app download |
| W-AUTH (web) | Not used: sign-in, sign-up and forgot password use W-PUBLIC with the form card of §4.3 (x-auth.shell), so a phone user sees the same menu as on the home page (owner decision, 13 December 2026) |
| W-PANEL (web) | Business panel. Top bar with sidebar toggle, business switcher, search, language switch, notification bell (FR-UI-14) and user menu (profile, settings and theme, password, log out) · left sidebar built from enabled modules and permissions (§4.2), collapsible, hidden behind a menu button on phones · page header with title and actions · content |
| W-ADMIN (web) | Admin panel (FR-UI-15). Same parts as W-PANEL but no business switcher, the label "হিসাবডালি Admin", its own default colour and the admin sidebar groups (§4.2) |
| W-STORE (web) | Top bar with logo, search, categories, language switch and cart icon · content · footer (R2; MS1a shows the pages only) |

Common states for every page:

| State | Behaviour |
|---|---|
| Loading | Skeleton rows; never a blank screen for more than 300 ms |
| Empty | Simple illustration, one sentence saying what goes here, and the create button if the user may create |
| Offline (online-only page) | "Internet লাগবে" message and a retry button; nothing is lost |
| Error | Message from §3.0.3, trace code, retry button |
| No permission | The page is not in the menu. A deep link shows `core.auth.forbidden`. |
| Module off | The page is not in the menu. A deep link shows `core.registry.module.disabled`. |
| Update required | Full-screen force-update page with the store link; unsent entries are kept (PLAN offline rule) |

#### Key app pages

**PG-A13 Dashboard**

```
┌───────────────────────────────────────────┐
│ রহিম খামার ▾                   ⟳ ২   🔔   │
├───────────────────────────────────────────┤
│ এই মাস ▾                                  │
│ ┌──────────┐ ┌──────────┐ ┌──────────┐    │
│ │ আয়       │ │ খরচ      │ │ লাভ      │    │
│ │ ৳৪২,০০০  │ │ ৳১৮,৪০০  │ │ ৳২৩,৬০০  │    │
│ └──────────┘ └──────────┘ └──────────┘    │
│ নগদ ও ব্যাংক         ৳৩৫,২০০    >        │
│ পাবো (৫ জন)          ৳১২,০০০    >        │
│ দেবো (২ জন)          ৳৪,৫০০     >        │
│ ── আজকের কাজ ────────────────────────     │
│ ☐ উত্তরের জমি: ২য় সেচ                    │
│ ☐ দক্ষিণের জমি: ইউরিয়া দ্বিতীয় কিস্তি      │
│ ── চলমান ফসল ─────────────────────────    │
│ আমন ধান · উত্তরের জমি · ৬৫ দিন · খরচ ৳১৮,৪০০│
│ ── মজুদ কম ──────────────────────────     │
│ ইউরিয়া সার: ৮ কেজি বাকি                    │
├───────────────────────────────────────────┤
│  হোম   লেনদেন   খামার   রিপোর্ট   আরও  (+) │
└───────────────────────────────────────────┘
```

Cards come from the report registry (M23.06). The period selector applies to the three totals. The first card is all income: sales, machine hire and other income (FR-M23.03-04). A negative profit card reads "ক্ষতি" in red (MSG-M13.06-02). Each row opens its report or list. Viewer sees the same page without the + button. Data entry sees the cards its keys allow: today's tasks, running crops without cost, and low stock (BR-M23.03-08) [PROPOSED, matrix §2.3]. These show nothing that PG-A20 and PG-A31 do not already show to Data entry.

**PG-A39 Sale form**

```
┌───────────────────────────────────────────┐
│ ←  বিক্রি                         SL-26-…  │
├───────────────────────────────────────────┤
│ তারিখ        [ ০৯/১২/২০২৬ ]                │
│ ক্রেতা        [ করিম মিয়া (আড়তদার)   ▾ ] │
│ ── পণ্য ──────────────────────────────    │
│ আমন ধান · লট LT-26-K7Q2-0001               │
│ [ ৫ ] [ মণ ▾ ] × ৳[ ১,২০০ ]   = ৳৬,০০০   │
│ (= ২০০ কেজি)                                │
│ ফসলের চক্র: আমন ২০২৬ – উত্তরের জমি (লট থেকে) │
│ + আরেকটি পণ্য                              │
│ ▸ আমার খরচ                                 │
│ ── টাকা ──────────────────────────────    │
│ মোট                         ৳৬,০০০.০০     │
│ এখন পেলাম  [ ৪,০০০ ]  নগদ ▾                │
│ দাদন থেকে কাটা  [ ০ ]                      │
│ বাকি থাকল                    ৳২,০০০.০০     │
│ নোট [                                 ]   │
├───────────────────────────────────────────┤
│ [          সংরক্ষণ ও মেমো           ]      │
└───────────────────────────────────────────┘
```

The crop cycle of a line is read-only and comes from the line's lot (FR-M12.01-08). The row "দাদন থেকে কাটা" is shown only when the buyer has given দাদন. "আমার খরচ" is a collapsed section (M12.01).

**PG-A22 Crop cycle detail**

Header: crop and variety, plot, season, status chip, day count, planned vs actual area. Summary cards: total cost, harvested quantity, sales, profit so far. Total cost is shown only to holders of `core.ledger.ledger.view`, so not to Data entry [PROPOSED, OI-80] (M06.01). Profit so far is shown only with `core.ledger.profit.view`; it is computed over the cycle's whole life, with the crop still in stock shown beside it (FR-M13.06-08). Tabs: কাজ (activity timeline, newest first) · খরচ (cost by category with totals) · ফসল (harvests and lots) · ক্যালেন্ডার (upcoming and missed tasks) · কাগজ (photos). ⋮ menu: edit, change status, close cycle.

**PG-A58 AI entry and confirm**

Top: large mic button "চেপে ধরে বলুন" and a text box "অথবা লিখুন". After processing: a draft card in the same layout as the matching form (for example the sale form), with fields the AI filled highlighted, a line "AI-এর খসড়া, দেখে নিশ্চিত করুন", and buttons "ঠিক আছে, সংরক্ষণ" and "বদলান". Totals are computed by the server, not taken from the AI. Nothing is saved until the user presses "ঠিক আছে". Offline: the page shows "AI-এর জন্য internet লাগবে" with a link to the manual form. M36.02 extends this layout with a transcript line, field states and questions, the buttons "বাতিল" and "আবার বলুন", the history of drafts and the consent sheet; nothing in the layout above is removed.

**PG-A66 Sync status**

The page exists from MS1 (M25.01). Top: last successful sync time and a "এখন পাঠান" button. Sections: Waiting (count by type) · Not sent (rejected ops with the reason and buttons "ঠিক করুন" or "মুছে ফেলুন") · Sent with warning (shortage, posted late). Deleting a not-sent op needs confirmation and is audited.

#### All other pages

| Page | Pattern | Content, top to bottom | Primary action | Empty state |
|---|---|---|---|---|
| PG-A01 | — | Logo, version check, progress | — | — |
| PG-A02 | — | Two large buttons: বাংলা, English | Select | — |
| PG-A03 | P-FORM | Mobile field with +880 prefix, consent note link | পরের ধাপ (send OTP) | — |
| PG-A04 | P-FORM | 6 OTP boxes, countdown, resend link, change number | যাচাই | — |
| PG-A05 | P-FORM | Policy summaries, links to full text, age question, guardian fields if under age, AI consent switch (only if AI enabled for pilot) | সম্মতি দিচ্ছি | — |
| PG-A06 | P-FORM | Password twice, PIN twice, strength hint | সংরক্ষণ | — |
| PG-A07 | P-FORM | Mobile, password, "ভুলে গেছি" | লগইন | — |
| PG-A08 | — | Business name, PIN pad, "পাসওয়ার্ড দিয়ে" link | Unlock | — |
| PG-A09 | P-FORM | Mobile, OTP, extra check for dormant accounts (§9, Part 6), new password | উদ্ধার | — |
| PG-A10 | P-LIST | Business type cards; only "কৃষক / খামার" active in R1, others show "শীঘ্রই" | বাছাই | — |
| PG-A11 | P-FORM | Business name, location picker, address, then the default module list to confirm | ব্যবসা তৈরি | — |
| PG-A12 | Sheet | Search box; drill-down list division → … → village; "আমার গ্রাম নেই" → propose village; optional GPS button | বাছাই | "কিছু পাওয়া যায়নি" + propose |
| PG-A14 | Sheet | List of user's businesses with role; "সব ব্যবসা মিলিয়ে" read-only summary; "নতুন ব্যবসা" | Switch | — |
| PG-A15 | Sheet | Grid of quick-entry items from the menu | Item tap | — |
| PG-A16 | P-FORM | Farm name and location (from M02.01), up to five photos with a cover, four facts, land by ownership, under crop, planned, free, and main crops | সংরক্ষণ | — |
| PG-A17 | P-LIST | Card per plot: name, area, ownership chip, current crop | নতুন জমি | "এখনো কোনো জমি নেই" |
| PG-A18 | P-FORM | Name, area and unit, ownership; landlord and share (if lease or borga); generated fields (soil, irrigation, mouza, দাগ, খতিয়ান) | সংরক্ষণ | — |
| PG-A19 | P-DETAIL | Plot header, current and past cycles, profit by cycle, documents | Edit | — |
| PG-A20 | P-LIST | Filter by season and status; card: crop, plot, status, cost so far (only for holders of `core.ledger.ledger.view`, so not Data entry [PROPOSED, OI-80]) | নতুন চক্র | "এখনো কোনো চক্র নেই" |
| PG-A21 | P-FORM | Crop and variety, plot, season, planned dates, planned yield and budget, generated fields | সংরক্ষণ | — |
| PG-A23 | P-FORM | Activity type (chips), cycle, plot, date; type fields; inputs used from stock (item, lot, quantity); photo; after saving, follow-ups to record workers (activity type `labour_attendance`, M07.02) and machines (`machine_use`, M07.04) | সংরক্ষণ | — |
| PG-A24 | P-LIST | Grouped by day: due, done, missed; tap to mark done (opens activity form prefilled) | নতুন কাজ | "সামনে কোনো কাজ নেই" |
| PG-A25 | P-LIST | Workers with balance owed or advanced | নতুন শ্রমিক | "শ্রমিক যোগ করুন" |
| PG-A26 | P-FORM | Date, cycle (or no cycle), plot, work, list of workers with pay basis, full/half/absent toggle, headcount and daily rate, total, "এখনই দিলাম" | সংরক্ষণ | — |
| PG-A27 | P-LIST | Per worker: earned, paid, advance, balance, net, oldest unpaid date, advance age; buttons to pay or give advance, "অগ্রিম মিলিয়ে নিন" and "অগ্রিম ফেরত পেলাম" | টাকা দিন | — |
| PG-A28 | P-LIST | Own machines and rented-in machines; use log | নতুন যন্ত্র | "যন্ত্র নেই" |
| PG-A29 | P-FORM | Cycle, date, item, quantity and unit, grade, moisture, store; lot number shown from MS3 (M08.02) | সংরক্ষণ | — |
| PG-A30 | P-FORM | Use "কী করলেন" (নিজে খাওয়া, বীজ রাখা, জমির মালিকের ভাগ, দান, নষ্ট), date, crop cycle and landlord (for the landlord's share), crop, lot, store, quantity and unit, seed item (for seed kept), note; a written reason only for spoilage (M08.05) | সংরক্ষণ | — |
| PG-A31 | P-LIST | Item, quantity on hand in display unit, value, low-stock chip | নতুন পণ্য | "মজুদে কিছু নেই" |
| PG-A32 | P-FORM | Pick from catalog or create; name BN and EN, category, base unit, low-stock level, generated fields | সংরক্ষণ | — |
| PG-A33 | P-FORM | Type (transfer, adjust in, adjust out, damage), item, lot, store(s), quantity, reason | সংরক্ষণ | — |
| PG-A34 | P-LIST | Lot number, item, store split, balance, lot date, expiry chip, source, crop cycle; filters and sorting of FR-M09.03-13 | — | "এখনো কোনো লট হয়নি। ফসল তোলা বা মেয়াদওয়ালা পণ্য কেনার সময় লট তৈরি হয়।" (MSG-M09.03-12) |
| PG-A35 | P-LIST | Stores with default flag | নতুন গুদাম | Default store created automatically |
| PG-A36 | P-LIST | Filter by role; card: name, roles, balance (পাবো/দেবো) | নতুন পক্ষ | "কাউকে যোগ করুন" |
| PG-A37 | P-FORM | Name, mobile, roles (multi), location, address; earlier balance, entered on create or later from the party detail, also offline, with `core.ledger.opening.create`, and posted as an `opening_balance` voucher by the real-minus-book rule of M13.08; loans and দাদন are entered on the loan form of M13.05 (M10.01) | সংরক্ষণ | — |
| PG-A38 | P-DETAIL | Party header with balance; running ledger by date; buttons "টাকা পেলাম", "টাকা দিলাম" (each opens the document that settles the account: collection or loan recovery for পাবো; supplier payment, wage payment or loan repayment for দেবো), "স্টেটমেন্ট শেয়ার" | Collect or pay | "কোনো লেনদেন নেই" |
| PG-A40, A44 | P-FORM | Date, party (balance shown), amount, account, note | সংরক্ষণ | — |
| PG-A41, A45 | P-FORM | Original voucher, lines with returnable quantity, reason, refund or adjust balance | সংরক্ষণ | — |
| PG-A42 | P-DETAIL | Memo preview (layout in Part 6), share as PDF or image, print | শেয়ার | — |
| PG-A43 | P-FORM | Same layout as sale; supplier; store; lot and expiry for inputs; discount; "আরও খরচ" with "মালের দামে যোগ করুন"; the fixed-asset line; the paid-now choices; the maximum-price warning (M11.01) | সংরক্ষণ | — |
| PG-A46 | P-FORM | Expense or income switch, category, amount, account, cycle, plot or machine, party (optional), photo | সংরক্ষণ | — |
| PG-A47 | P-LIST + P-DETAIL | Filter chips by type; detail shows lines, payment, ledger effect (for holders of `core.ledger.ledger.view`: O M V), status; ⋮ Reverse | — | "কোনো লেনদেন নেই" |
| PG-A48 | P-LIST | Accounts (নগদ, ব্যাংক, বিকাশ, নগদ wallet) with balances; tap for daily cashbook | নতুন অ্যাকাউন্ট | Cash account always exists |
| PG-A49 | P-FORM | From, to, amount, charge, date | সংরক্ষণ | — |
| PG-A50 | Wizard | Steps of M13.08: date → money → parties → stock → loans (opens the loan form of M13.05) → check; each step with real and book figures | শেষ করুন | — |
| PG-A51 | P-LIST | Loans taken, loans given, দাদন; each with balance and repayment | নতুন | "কোনো ঋণ নেই" |
| PG-A52 | P-FORM | Type (মালিক টাকা দিলেন, মালিক টাকা নিলেন, অন্য ব্যবসায় পাঠানো), business (for inter-business), amount, account | সংরক্ষণ | — |
| PG-A53 | P-REPORT | Totals পাবো and দেবো, list by party, ageing (0–30, 31–90, 90+ days) | — | — |
| PG-A54 | P-LIST | Report cards from registry, grouped; only entries whose keys the member holds | Open | — |
| PG-A55 | P-REPORT | Split by: whole business, crop cycle, plot, machine, store (branch from R2); income, cost, profit. The comparison across businesses is on PG-A14 (M13.06) | Export | "এই সময়ে কোনো লেনদেন নেই" |
| PG-A56 | P-REPORT | Per cycle, grouped by crop: cost by category, yield, cost per unit, cost per area, sales, profit, running or final mark; cost outside any crop (M08.04). Money only with `core.ledger.ledger.view` (OI-80); Data entry sees quantities only | Export | — |
| PG-A57 | P-REPORT | Tabs: stock, sales, expense, dues | Export | — |
| PG-A59 | P-FORM | Name, photo, address, location | সংরক্ষণ | — |
| PG-A60 | P-LIST | Change PIN, change password, devices with "সাইন আউট", change mobile | — | — |
| PG-A61 | P-FORM | Business name, location, document language, lock date (with warning), reversal approval switch | সংরক্ষণ | — |
| PG-A62 | P-LIST | Members with role; pending invites; roles list; invite button | আমন্ত্রণ | "এখনো কেউ নেই" |
| PG-A63 | P-LIST | Module cards with on/off switch, dependency note, "beta" label | Toggle | — |
| PG-A64 | P-LIST | Documents grouped by owner (business, plot, party); photo grid | যোগ করুন | "কোনো কাগজ নেই" |
| PG-A65 | P-LIST | Inbox; preferences per group and channel | — | "কোনো নোটিফিকেশন নেই" |
| PG-A67 | P-LIST | Help articles by screen; short videos; feedback form | মতামত পাঠান | — |
| PG-A68 | P-LIST | Export my data (personal), export business data (owner), delete account with steps and 30-day notice | Request | — |
| PG-A69 | P-DETAIL | Policy text with version and date | — | — |
| PG-A70 | P-DETAIL | Business name, inviter, role; accept or decline | গ্রহণ | — |

Admin pages all use D-RESOURCE. Their columns, filters and actions are specified with each feature in Parts 2–5.

### 4.5 Forms generated from field definitions (M31.07)

Every form has fixed **core fields** (real columns, defined in code per entity) followed by **type fields** (JSONB keys, from `field_definitions`).

| `data_type` | App widget | Web widget | Rules read from `rules` |
|---|---|---|---|
| `text` | Single-line field | Input | `required`, `min_length`, `max_length`, `pattern` |
| `long_text` | 3-line field | Textarea | `required`, `max_length` |
| `number` | Numeric keypad with decimal | Number input | `required`, `min`, `max`, `decimals`, `min_field`, `max_field` |
| `integer` | Numeric keypad | Number input | `required`, `min`, `max`, `min_field`, `max_field` |
| `date` | Date picker DD/MM/YYYY | Date picker | `required`, `min_date`, `max_date` (`"today"` allowed), `min_field`, `max_field` |
| `select` | Chips if ≤ 5 options, else bottom sheet | Select | `required`, `options: [{value, label_bn, label_en}]` |
| `multi_select` | Checkbox list | Multi-select | `required`, `options`, `max_items` |
| `bool` | Switch | Checkbox | — |
| `unit` | Unit picker filtered by dimension; stores the unit **key**, never an ID | Select | `dimension` |

Every data type may also carry `default`, a static value of the field's type for new records (for example `document_language` default `bn`). `min_field` and `max_field` name another `date`, `number` or `integer` field of the same type that this value may not be before or after (for example `lease_to` has `min_field: "lease_from"`); the server's validator enforces them too (M31.07, BR-M31.07-04).

FR-M31.07-R01. Field definitions shall not use any data type that stores a reference ID. References to other records are always core columns (Plan rule 19).

FR-M31.07-R02. A field with `rules.visible_if` (for example `{"field": "ownership", "in": ["lease", "borga"]}`) shall be shown, validated and saved only when the condition holds. [PROPOSED]

FR-M31.07-R03. Retired fields (`retired_at` set) shall not appear in new forms. On existing records they appear read-only under "পুরনো তথ্য". [PROPOSED]

FR-M31.07-R04. The app shall render forms from its synced copy of field definitions, so forms work offline. The server validates again on sync; if a definition changed and the record fails, the op is rejected with field errors and the app reopens the record for correction.

FR-M31.07-R05. Labels follow the user's language; if the label in that language is empty, the other language is shown.

### 4.6 Responsive behaviour

| Surface | Rule |
|---|---|
| App | Phones 4.7" to 6.9", portrait only [PROPOSED]. Tablets show the phone layout centred, max width 600 dp [PROPOSED]. |
| Web business panel | ≥ 1280 px: sidebar expanded · 768–1279 px: sidebar as icons · < 768 px: hamburger menu, tables become card lists |
| Admin panel | Desktop first, ≥ 1280 px; usable from 1024 px |
| Printouts and PDF | A4 for reports and statements; memos and the other documents of the memo renderer (RPT-17, RPT-18, RPT-19) in A5 and in a narrow receipt width shared as an image (FR-M12.04-21) [PROPOSED, OI-21]; no direct thermal printing in R1 |

### 4.7 Label language

FR-UI-11. Every UI string shall come from a translation key (Flutter ARB files; Laravel language JSON). No string is hard-coded.

FR-UI-12. If a Bangla key is missing, the English text is shown and the missing key is logged as a defect.

FR-UI-13. Master data has `name_bn` and `name_en`. The UI shows the user's language and falls back to the other.

FR-UI-14. User-entered text (names, notes) is shown exactly as entered.

FR-UI-15. Memo and PDF language follow the business setting `document_language` (default `bn`). [PROPOSED]

FR-UI-16. The app and PDFs shall embed one Bangla font with an open licence (proposed: Noto Sans Bengali) and pass a conjunct-rendering test on real devices and printers (AUD C-06). [PROPOSED]

---

## 5. Data requirements

### 5.1 Data rules

These rules apply to every table. Plan §7 rules 1–23 also apply in full.

| ID | Rule |
|---|---|
| D-1 | Twelve shared tables hold every business type (Plan §7). Any other table needs a ladder step-4 reason, written in §5.2. |
| D-2 | Column or JSONB follows the 4-step ladder: (1) plain column for anything joined, filtered, sorted, unique, money, quantity, date, status or reference; (2) JSONB for type-specific descriptive fields; (3) a stored generated column plus index for a JSONB key that is searched, sorted, unique or used in formulas; (4) a separate table for its own status, 1:N rows, being referenced by a foreign key, or legal audit. |
| D-3 | Every business row has `business_id`. Every query is scoped by it in the service layer, and isolation is tested. PostgreSQL row-level security is added as a second layer. [PROPOSED] |
| D-4 | Primary keys are `uuid DEFAULT uuidv7()`. Foreign keys use `ON DELETE RESTRICT`; business data never cascades. |
| D-5 | Posted vouchers, ledger entries and stock movements are never updated or deleted. Master records are archived (`status = archived`), and hard-deleted only if nothing refers to them. |
| D-6 | Descriptive measurements of one type (plot area, machine horsepower, borga share) live in JSONB as type fields. When a formula uses one, it gets a stored generated numeric column. Transaction quantities (stock, voucher lines, activities) are always real columns. [PROPOSED, OI-07] |
| D-7 | Mobile numbers, document numbers of sensitive types, bank account numbers and guardian details are encrypted in the application (Laravel encrypted casts with key rotation). A keyed HMAC column supports lookup where needed. Never in JSONB. |
| D-8 | Every JSONB column has `CHECK (jsonb_typeof(col) = 'object')`. Keys are validated against `field_definitions`; unknown keys are rejected. A GIN `jsonb_path_ops` index is added only where the JSONB is queried. |
| D-9 | Money `NUMERIC(14,2)`; quantity `NUMERIC(14,3)`; rate `NUMERIC(14,4)`; factor `NUMERIC(18,6)`; percentage `NUMERIC(5,2)` (§3.0.7). |
| D-10 | Log tables (`ai_requests.draft`, `audit_logs.changes`, `notifications.payload`) may contain amounts inside JSONB. They are records of what happened, never used for posting or reports. [PROPOSED] |
| D-11 | Standard columns, shown as [S] below: `created_at timestamptz NOT NULL DEFAULT now()`, `updated_at timestamptz NOT NULL DEFAULT now()`, `created_by uuid NULL REFERENCES users(id)` (null for system). [V] means `version integer NOT NULL DEFAULT 1`. |

### 5.2 Table catalogue

| Group | Table | Purpose | Owner module | Why it exists |
|---|---|---|---|---|
| Shared (12) | `businesses` | One set of books | M02 | Shared table 1 |
| Shared | `parties`, `party_roles` | People and firms dealt with | M10 | Shared table 2 |
| Shared | `assets` | Land, machines, stores | M33 | Shared table 3 |
| Shared | `items`, `stock_movements` | Products and every stock change | M04, M09 | Shared table 4 |
| Shared | `operations` | Crop cycles (later trips, jobs) | M41 | Shared table 5 |
| Shared | `vouchers`, `voucher_lines` | Every transaction document | M13.12 | Shared table 6 |
| Shared | `ledger_entries`, `ledger_lines` | Double-entry books | M13 | Shared table 7 |
| Shared | `activities` | Field work log | M41 | Shared table 8 |
| Shared | `documents` | Land papers, licences | M34 | Shared table 9 |
| Shared | `schedules` | Calendar rules, reminders | M41 | Shared table 10 |
| Shared | `attachments` | Photos and files | M34 | Shared table 11 |
| Shared | `entity_types`, `field_definitions` | Types and their JSONB fields | M31 | Shared table 12 |
| Step 4 | `branches` | Target of `branch_id` dimension | M02 | Referenced by FK from ledger lines and vouchers |
| Step 4 | `accounts` | Chart of accounts | M13 | Referenced by FK from ledger lines |
| Step 4 | `stock_locations` | Stores and godowns | M09 | Referenced by FK from stock movements |
| Step 4 | `lots` | Batches with expiry | M09 | Referenced by FK; 1:N from items |
| Step 4 | `stock_balances`, `item_costs` | Current quantity and average cost | M09, M13.07 | Row lock target that prevents negative stock; derived and rebuildable from movements |
| Step 4 | `schedule_occurrences` | Each due date of a schedule | M41 | 1:N; unique key makes jobs idempotent |
| Step 4 | `units`, `unit_conversions`, `product_categories` | Master data | M04 | Referenced by FK |
| Step 4 | `crop_task_templates`, `crop_task_template_lines` | Crop task lists (platform and business) and their lines | M06.04 | A list has its own status and versions and 1:N lines; a line is referenced by FK from `schedules.template_line_id` (Part 3b, M06.04) [PROPOSED] |
| Step 4 | `cost_adjustments` | Harvest cost true-ups and shortage revaluations | M13.07 | Source of the `cost_allocation` ledger entries, with its own status (Part 3a, M13.07) |
| Step 4 | `party_balances` | Current balance of each party on each party account | M13 (M07.01) | Read model of the ledger by party: written only by the posting service, rebuildable from `ledger_lines`, read with a row lock before a wage payment (Part 3b, M07.01) |
| Step 4 | `party_merges` | One row per party merge | M10.01 | Source of the `party_merge` ledger entry and the record of what a merge moved; a party is merged at most once [PROPOSED] |
| Step 4 | `party_links` | Link requests and links between a party and a platform user | M10.03 | Own status (BR-M10.03-01) and audit of who may read a party's statement [PROPOSED] |
| Step 4 | `voucher_reversal_requests` | Owner approval of reversals and corrections | M13.12 | Own status (pending, approved, rejected, withdrawn, cancelled) and audit; at most one pending request per voucher [PROPOSED] |
| Step 4 | `document_sequences` | Server number sequences for device code `SRV0` | M13.12 | Row lock target that gives gap-free server numbers per business, prefix and fiscal year (§3.0.10) [PROPOSED] |
| Step 4 | `cash_counts` | Cash and balance counts of payment accounts | M13.02 | Own status; a count that matches is kept without a voucher [PROPOSED] |
| System | `users`, `user_devices`, `personal_access_tokens`, `otp_requests`, `consents`, `policy_documents` | Identity and consent | M01, M26, M24 | Platform level, not business data |
| System | `account_security_requests` | Mobile change, dormant recovery and number release requests | M01.06 | Step 4: own status and security audit (Part 2a, M01.06) |
| System | `roles`, `role_permissions`, `memberships`, `business_invites`, `admin_role_assignments`, `admin_mfa` | Access control | M02, M24 | Security; own status and audit |
| System | `modules`, `module_dependencies`, `business_types`, `business_type_modules`, `business_type_templates`, `business_modules`, `module_rollout_targets` | Registry | M31, M24.10 | Platform configuration |
| System | `locations`, `location_links`, `location_proposals` | Location tree | M03 | Platform master |
| System | `location_imports` | Location list imports | M03.05 | Step 4: own status and audit (Part 2a, M03.05) |
| System | `ai_requests`, `ai_usage_monthly` | AI log and limits | M36 | Log; cost control |
| System | `ai_prompt_versions`, `ai_limit_overrides`, `ai_review_items` | Prompt versions, per-business AI limits, quality review | M36.01, M36.07, M36.08 | Step 4: each has its own status and audit; prompt versions are referenced by FK from `ai_requests`; limit overrides are set only by platform admins, so they cannot live in `business_modules.settings`, which the owner edits (Part 5b) |
| System | `notification_templates`, `notifications`, `notification_preferences` | Messages | M22 | Log and preferences |
| System | `sync_batches`, `sync_op_results`, `sync_changes`, `idempotency_keys`, `app_versions`, `platform_settings` | Sync and platform operation | M25, M24 | Technical |
| System | `job_runs` | Log of scheduled jobs | M13.11, M26.01, M26.06 | System log (Part 2b) |
| System | `system_alerts` | Monitoring alerts | M26.03 | Step 4: own status; the dedupe needs one open row per rule and scope (Part 5b, M26.03) |
| System | `restore_tests` | Backup restore tests and DR drills | M26.02 | Step 4: own status, sign-off and evidence for the MS4 exit and later audits (Part 5b, M26.02) |
| System | `report_location_stats` | Platform figures by area for the admin report | M23.04 | Ladder step 4: many rows per location, period and metric, rebuilt nightly; no business owns it and it has no `business_id` (Part 5a, M23.04) |
| System | `audit_logs`, `data_exports`, `deletion_requests`, `breach_incidents`, `feedback`, `help_articles` | Compliance and support | M02, M26, M01 | Legal audit and support |
| System | `retention_holds` | Legal holds that stop retention purges | M26.06 | Step 4: own status and audit (Part 2b, M26.06) |
| System | `breach_incident_events`, `breach_incident_subjects` | Incident timeline and affected people or businesses | M26.08 | Step 4: 1:N and legal audit; events are append-only, subjects carry their own notice status (Part 5b, M26.08) |

Phone-only tables (the app's local database) are listed at the end of §5.3 J; they are not server tables.

### 5.3 Data dictionary

From v0.3 this section is the consolidated data dictionary: it includes the "Data dictionary additions and changes" sections of Parts 2a to 6c. Those sections stay as the record of which part added what; where one differs from this section, this section is the current state.

#### A. Identity and access

**users**

| Column | Type | Null | Default | Key / check | Notes |
|---|---|---|---|---|---|
| id | uuid | N | uuidv7() | PK | |
| mobile_enc | text | Y | | CHECK (status = 'deleted' OR mobile_enc IS NOT NULL) | Encrypted E.164 number; NULL only after anonymization (Part 2a, M01.05) |
| mobile_hash | char(64) | Y | | UNIQUE (mobile_hash) WHERE mobile_hash IS NOT NULL | HMAC-SHA256 hex; set to NULL when the number is released or the account is deleted, which frees the number (Part 2a, M01.05, M01.06) |
| mobile_last4 | char(4) | N | | | Display only |
| mobile_released_at | timestamptz | Y | | | Number release (Part 2a, M01.06) |
| photo_attachment_id | uuid | Y | | FK attachments | Profile photo (Part 2a, M01.03) |
| name | varchar(100) | N | | | Normalized text |
| password_hash | varchar(255) | Y | | | Argon2id or bcrypt; null until set |
| locale | char(2) | N | 'bn' | CHECK in ('bn','en') | |
| ui_theme | varchar(10) | N | 'system' | CHECK in ('system','light','dark') | FR-UI-13 [PROPOSED] |
| ui_color | varchar(20) | N | 'green' | CHECK in the colour list of FR-UI-13 | FR-UI-13 [PROPOSED] |
| location_id | uuid | Y | | FK locations | Profile address (M01.03) |
| address_line | varchar(250) | Y | | | |
| is_minor | boolean | N | false | | Self-declared at consent (OI-28) |
| status | varchar(20) | N | 'active' | CHECK in ('active','locked','dormant','deleted') | |
| failed_login_count | smallint | N | 0 | | |
| locked_until | timestamptz | Y | | | |
| mobile_verified_at | timestamptz | Y | | | |
| password_changed_at | timestamptz | Y | | | |
| last_active_at | timestamptz | Y | | | Drives dormant rule (M01.06) |
| is_platform_admin | boolean | N | false | | Can sign in to admin panel |
| deleted_at, anonymized_at | timestamptz | Y | | | Account deletion (M01.05) |
| [S] | | | | | |

**user_devices**

| Column | Type | Null | Default | Key / check | Notes |
|---|---|---|---|---|---|
| id | uuid | N | uuidv7() | PK | |
| user_id | uuid | N | | FK users | |
| device_uuid | uuid | N | | UNIQUE (user_id, device_uuid) | Generated by the app on install |
| device_code | char(4) | N | | UNIQUE | Base32; used in document numbers (§3.0.10) |
| platform | varchar(10) | N | | CHECK in ('android','web') | |
| model, os_version | varchar(60) | Y | | | |
| app_build | integer | Y | | | |
| push_token | text | Y | | | FCM token |
| last_seen_at | timestamptz | Y | | | |
| revoked_at | timestamptz | Y | | | Signed out remotely |
| wipe_business_ids | uuid[] | N | '{}' | | Businesses whose local data must be wiped at next contact (M25.06) |
| last_push_at, last_pull_at | timestamptz | Y | | | Part 2b, M25.01 |
| local_schema_version | smallint | Y | | | Part 2b, M25.07 |
| integrity_verdict | varchar(20) | Y | | | Warning only (Part 3a, FR-M25.06-10) |
| integrity_checked_at | timestamptz | Y | | | Part 3a, FR-M25.06-10 |
| open_conflicts | smallint | N | 0 | | Ops waiting in `conflict` on the phone, reported with each push (Part 4a, FR-M25.04-16) |
| pending_ops | integer | Y | | CHECK ≥ 0 | From the `X-Outbox` header (Part 5b, FR-M26.03-16) |
| oldest_pending_at, outbox_reported_at | timestamptz | Y | | | From the `X-Outbox` header (Part 5b, FR-M26.03-16) |
| restore_epoch_seen | integer | N | 0 | | Part 5b, FR-M26.02-12 |
| [S] | | | | | |

**personal_access_tokens**: Laravel Sanctum's standard table plus `device_id uuid NOT NULL REFERENCES user_devices(id)` and `expires_at`. Token lifetime is in §9 (Part 6).

**otp_requests**

| Column | Type | Null | Default | Key / check | Notes |
|---|---|---|---|---|---|
| id | uuid | N | uuidv7() | PK | |
| mobile_hash | char(64) | N | | INDEX (mobile_hash, created_at) | |
| purpose | varchar(30) | N | | CHECK in ('register','recover','change_mobile_old','change_mobile_new','dormant_unlock','invite','delete_account','number_release','guardian_consent','data_export') | `delete_account`, `number_release` (Part 2a, M01.05, M01.06); `guardian_consent` (Part 2b, M26.04); `data_export` (Part 5b, FR-M26.07-02) |
| code_hash | varchar(255) | N | | | Never stored in plain text |
| expires_at | timestamptz | N | | | |
| attempt_count | smallint | N | 0 | | |
| consumed_at | timestamptz | Y | | | |
| provider, provider_message_id | varchar(60) | Y | | | |
| ip | inet | Y | | | |
| device_uuid | uuid | Y | | | |
| created_at | timestamptz | N | now() | | Kept 30 days [PROPOSED] |

**consents** (append-only)

| Column | Type | Null | Default | Key / check | Notes |
|---|---|---|---|---|---|
| id | uuid | N | uuidv7() | PK | |
| user_id | uuid | N | | FK users | |
| consent_type | varchar(30) | N | | CHECK in ('terms','privacy','ai_processing') | |
| policy_document_id | uuid | N | | FK policy_documents | Version agreed to |
| granted | boolean | N | | | false = withdrawn |
| by_guardian | boolean | N | false | | |
| guardian_name | varchar(100) | Y | | | |
| guardian_mobile_enc | text | Y | | | Encrypted |
| guardian_mobile_hash | char(64) | Y | | | Part 2b, M26.04 |
| guardian_mobile_last4 | char(4) | Y | | | Part 2b, M26.04 |
| guardian_verified_at | timestamptz | Y | | | Part 2b, M26.04 |
| guardian_relation | varchar(30) | Y | | CHECK in ('father','mother','brother','sister','other_relative','legal_guardian') | Part 2b, M26.04 |
| channel | varchar(10) | N | | CHECK in ('app','web') | |
| device_id | uuid | Y | | FK user_devices | |
| ip | inet | Y | | | |
| created_at | timestamptz | N | now() | | |

CHECK (by_guardian = false OR all guardian columns NOT NULL) (Part 2b, M26.04, M26.01).

**policy_documents**: `id`, `doc_type` CHECK in ('terms','privacy','ai_notice'), `version varchar(20)` (the policy version), `title_bn`, `title_en`, `body_bn text`, `body_en text`, `published_at timestamptz NULL` (holds the scheduled time while `scheduled`), `requires_reconsent boolean`, [S]. Added by Part 2b (M26.04): `summary_bn jsonb NOT NULL DEFAULT '{}'` and `summary_en jsonb NOT NULL DEFAULT '{}'`, each CHECK object `{ "points": [5–7 strings] }`, the short summary on PG-A05. Added by Part 5a (M24.04): `status varchar(12) NOT NULL DEFAULT 'draft'` CHECK in ('draft','in_review','scheduled','published','superseded'); `edit_version integer NOT NULL DEFAULT 1` (optimistic lock, because `version` holds the policy version); `change_summary_bn varchar(500) NULL`, `change_summary_en varchar(500) NULL`; `legal_approval_ref varchar(120) NULL`, `legal_approved_on date NULL`; `register_checked_by uuid NULL` FK users, `register_checked_at timestamptz NULL`; `submitted_by uuid NULL`, `submitted_at timestamptz NULL`, `approved_by uuid NULL`, `approved_at timestamptz NULL` (FK users); `review_note varchar(500) NULL`; `superseded_at timestamptz NULL`. UNIQUE (doc_type, version); UNIQUE (doc_type) WHERE status = 'published'; UNIQUE (doc_type) WHERE status IN ('draft','in_review','scheduled'); CHECK (status NOT IN ('scheduled','published','superseded') OR (published_at IS NOT NULL AND approved_by IS NOT NULL)). A trigger refuses any change of `version`, titles, bodies, summaries, change summaries or `requires_reconsent` when the old `status` is not `draft`, and any DELETE of a row whose `submitted_at` is set (Part 5a, FR-M24.04-02, -03, -04).

**roles**

| Column | Type | Null | Default | Key / check | Notes |
|---|---|---|---|---|---|
| id | uuid | N | uuidv7() | PK | |
| business_id | uuid | Y | | FK businesses | NULL for platform roles and templates |
| scope | varchar(10) | N | | CHECK in ('business','platform') | |
| key | varchar(40) | N | | UNIQUE NULLS NOT DISTINCT (business_id, scope, key) | owner, manager, data_entry, viewer, custom keys |
| name_bn, name_en | varchar(60) | N | | | |
| is_system | boolean | N | false | | Owner role cannot be edited |
| is_template | boolean | N | false | | Copied into each new business |
| [V], [S] | | | | | [V] for optimistic edits (Part 2a, M02.03) |

**role_permissions**: `role_id uuid FK roles`, `permission_key varchar(120)`; PK (role_id, permission_key).

**memberships**

| Column | Type | Null | Default | Key / check | Notes |
|---|---|---|---|---|---|
| id | uuid | N | uuidv7() | PK | |
| business_id | uuid | N | | FK businesses | |
| user_id | uuid | N | | FK users | UNIQUE (business_id, user_id) WHERE status = 'active' |
| role_id | uuid | N | | FK roles | Must belong to the same business |
| status | varchar(10) | N | 'active' | CHECK in ('active','removed') | |
| joined_at | timestamptz | N | now() | | |
| removed_at | timestamptz | Y | | | |
| removed_by | uuid | Y | | FK users | |

**business_invites**: `id`, `business_id`, `mobile_enc`, `mobile_hash`, `name varchar(100)`, `role_id`, `invited_by`, `token_hash` (may be NULL), `status` (pending, accepted, declined, revoked, expired), `resend_count smallint NOT NULL DEFAULT 0` CHECK 0–3, `expires_at` (7 days [PROPOSED]), `accepted_at`, `accepted_user_id`, [S]. UNIQUE (business_id, mobile_hash) WHERE status = 'pending'. `declined`, `resend_count` and the NULL `token_hash` are from Part 2a (M02.02).

**admin_role_assignments**: `user_id`, `role_id` (platform role); PK both; `assigned_by`, `assigned_at`.

**admin_mfa**: `user_id` PK, `totp_secret_enc text`, `recovery_codes_hash text[]`, `enabled_at`, `last_used_at`, `last_used_step bigint NULL` (a TOTP code is used once; Part 2b, FR-M24.01-02).

**account_security_requests** (Part 2a, M01.06)

| Column | Type | Null | Default | Key / check | Notes |
|---|---|---|---|---|---|
| id | uuid | N | uuidv7() | PK | |
| user_id | uuid | N | | FK users | The account concerned |
| request_type | varchar(20) | N | | CHECK in ('mobile_change','dormant_recovery','number_release') | |
| status | varchar(10) | N | 'pending' | CHECK in ('pending','approved','rejected','cancelled','completed','expired') | Transitions in M01.06 |
| new_mobile_enc | text | Y | | | Encrypted (D-7) |
| new_mobile_hash | char(64) | Y | | UNIQUE WHERE status = 'pending' | One open request per number (FR-M01.06-04) |
| claimant_device_uuid | uuid | Y | | | |
| claim_note | varchar(500) | Y | | | |
| effective_at | timestamptz | Y | | | Hold end (path B) |
| approval_expires_at | timestamptz | Y | | | Approved + 7 days |
| reviewed_by | uuid | Y | | FK users | Platform admin |
| reviewed_at | timestamptz | Y | | | |
| review_note | varchar(500) | Y | | | Checks passed (BR-M01.06-04) |
| [S] | | | | | |

#### B. Registry and types

**modules**

| Column | Type | Null | Default | Key / check | Notes |
|---|---|---|---|---|---|
| key | varchar(60) | N | | PK | e.g. `agri.crop_cycle` |
| layer | varchar(12) | N | | CHECK in ('core','commerce','ai','agri','transport') | |
| name_bn, name_en | varchar(80) | N | | | |
| is_always_on | boolean | N | false | | Owner cannot switch off (§2.2) |
| release | varchar(4) | N | | | R1 … R4 |
| manifest | jsonb | N | '{}' | CHECK object | Cached copy of the code manifest (permissions, menu, reports, settings schema). `reports[]` carries the fields of M23.06 item 2 (`doc_id`, `kind`, `scope`, `group`, `money_permission`, `export_permission`, `formats`, `requires_modules`, `business_types`, `route_app`, `route_web`, `api`, `offline`, `min_app_build`, `sort`); further keys `cards[]` (M23.06) and `location_metrics[]` (M23.04); `modules:validate` applies BR-M23.06-02 to all three (Part 5a) |
| manifest_version | varchar(20) | N | | | |
| rollout_stage | varchar(10) | N | 'internal' | CHECK in ('internal','pilot','beta','general','retired') | M24.10. `retired` [PROPOSED] (Part 2b, FR-M31.01-06). The R1 seed sets the stage as in BR-M24.10-01 (Part 5a) |
| stage_changed_at | timestamptz | Y | | | Part 5a, M24.10 |
| stage_changed_by | uuid | Y | | FK users | Part 5a, M24.10 |
| stage_reason | varchar(250) | Y | | | Part 5a, M24.10 |
| updated_at | timestamptz | N | now() | | |

**module_dependencies**: `module_key`, `depends_on_key` (both FK modules); PK both; CHECK they differ.

**business_types**: `key varchar(40)` PK, `name_bn`, `name_en`, `status` (active, coming_soon), `release`, `icon varchar(30)`, `sort smallint`.

**business_type_modules**: `business_type_key`, `module_key`, `mode` (default, optional); PK (business_type_key, module_key).

**business_type_templates**: `id`, `business_type_key`, `kind` (accounts, units, categories, roles), `version integer`, `payload jsonb` (configuration lists, no amounts), `active boolean`, [S]. UNIQUE (business_type_key, kind, version).

**business_modules**

| Column | Type | Null | Default | Key / check | Notes |
|---|---|---|---|---|---|
| business_id | uuid | N | | PK part, FK businesses | |
| module_key | varchar(60) | N | | PK part, FK modules | |
| enabled | boolean | N | | | |
| settings | jsonb | N | '{}' | CHECK object | Keys from `field_definitions` with entity `module_settings` |
| enabled_at, disabled_at | timestamptz | Y | | | |
| enabled_by, disabled_by | uuid | Y | | FK users | |
| disabled_reason | varchar(20) | Y | | CHECK in ('rollout_removed','rollback','pilot_ended','retired') | Platform switch-offs; NULL when the owner switched the module off (Part 5a, FR-M24.10-07) |

**module_rollout_targets**: `module_key`, `business_id`; PK both; `added_by`, `added_at`, `source varchar(10) NOT NULL DEFAULT 'manual'` CHECK in ('manual','location','rollback'), `note varchar(250) NULL`; INDEX (business_id). A module at stage `pilot` is visible only to businesses listed here. `source`, `note` and the index are from Part 5a (M24.10).

**entity_types**

| Column | Type | Null | Default | Key / check | Notes |
|---|---|---|---|---|---|
| id | uuid | N | uuidv7() | PK | |
| business_id | uuid | Y | | FK businesses | NULL = platform type |
| entity | varchar(20) | N | | CHECK in ('business','asset','party','item','operation','activity','schedule','voucher','document','module_settings') | |
| type_key | varchar(40) | N | | UNIQUE NULLS NOT DISTINCT (business_id, entity, type_key) | e.g. `land`, `crop_cycle`, `sale` |
| name_bn, name_en | varchar(80) | N | | | |
| module_key | varchar(60) | N | | FK modules | Type is hidden when the module is off |
| rules | jsonb | N | '{}' | CHECK object | `statuses`, `transitions`, `number_prefix`, `posting_rule`, `icon`, and the keys per entity in the table below |
| sort | smallint | N | 0 | | |
| retired_at | timestamptz | Y | | | |
| [S] | | | | | |

Further `entity_types.rules` keys by entity:

| Entity | Keys | Source |
|---|---|---|
| asset | `ownerships` (allowed ownership types); `expected_papers` for `land`: document types expected per ownership (BR-M05.04-01) | Part 3a, M33.01; Part 3b, M05.04 |
| operation | `name_template`, `auto_start`; `required_core` (core columns the type makes required; `crop_cycle`: `asset_id`, `item_id`, `planned_start_on`); `system_transitions` (list of `{from, to, module}` that another module's service may run inside its own transaction without the user's transition key; `crop_cycle`: `planned → active` and `active → harvesting`, module `agri.harvest`). For `crop_cycle`, `auto_start` sets `started_on` to the date of the activity that triggered it | Part 3a, M41.01; Part 3b, FR-M06.01-01, -12, -13 |
| schedule | `reminder_audience` | Part 3a, M41.03 |
| activity | `plannable` (boolean; whether the type counts as unplanned and can be expected by a task; seed in §5.5); `inputs`: `{ "allowed": true, "suggest_categories": [...], "allow_crop_items": bool }`, absent = no input section; seed: `seedbed`, `sowing`, `transplanting` → `["seed"]`, crop items allowed; `fertilizer` → `["fertilizer"]`; `pesticide` → `["pesticide"]`; `irrigation` → `["fuel"]`; crop items not allowed on the last three [PROPOSED, OI-92] | Part 3b, BR-M06.04-06; Part 4a, FR-M06.03-01, -05, -06 |
| voucher | `line_kinds`, `party_rule`, `due_account`, `money_direction`, `set_off_accounts`, `charge_accounts`, `allow_discount`, `side_lines`, `subtotal_mode`, `ref_types`, `generic_create`, `correctable`, `keys`, checked in CI (FR-M13.12-25); the values per type are the registry of BR-M13.12-01. `ai_draftable` (bool, default false): true for `sale`, `purchase`, `expense`, `collection`, `income`, `supplier_payment`; a CI check fails when `ai.entry.draft_types` names a type without it | Part 4b, BR-M13.12-01; Part 5b, FR-M36.02-03 |

**field_definitions**

| Column | Type | Null | Default | Key / check | Notes |
|---|---|---|---|---|---|
| id | uuid | N | uuidv7() | PK | |
| business_id | uuid | Y | | FK businesses | NULL = all businesses; business-specific fields wait on OI (Plan Q21) |
| entity | varchar(20) | N | | | As in `entity_types` |
| type_key | varchar(40) | N | | | `*` = all types of the entity |
| field_key | varchar(40) | N | | UNIQUE NULLS NOT DISTINCT (business_id, entity, type_key, field_key); CHECK `^[a-z][a-z0-9_]*$` | Never renamed |
| label_bn, label_en | varchar(80) | N | | | |
| help_bn, help_en | varchar(200) | Y | | | |
| data_type | varchar(15) | N | | CHECK in ('text','long_text','number','integer','date','select','multi_select','bool','unit') | No reference types (FR-M31.07-R01) |
| rules | jsonb | N | '{}' | CHECK object | `required`, `min`, `max`, `decimals`, `max_length`, `pattern`, `options`, `dimension`, `visible_if`, `system` (computed, read-only), `default`, `min_field`, `max_field` (§4.5; Part 3a, BR-M31.07-04), `ai_fillable` (bool, default false; Part 5b, BR-M36.02-14). The `field` of `visible_if` may also name a core column of the record being saved, with the test `filled` (R1: a crop cycle's `party_id`; Part 3b, M06.01) |
| module_key | varchar(60) | N | | FK modules | |
| sort | smallint | N | 0 | | |
| retired_at | timestamptz | Y | | | |
| [S] | | | | | |

#### C. Location

**locations** (Plan §5)

| Column | Type | Null | Default | Key / check | Notes |
|---|---|---|---|---|---|
| id | uuid | N | uuidv7() | PK | |
| parent_id | uuid | Y | | FK locations | NULL only for divisions |
| type | varchar(20) | N | | CHECK in ('division','district','upazila','metro_thana','city_corporation','pourashava','union','ward','village','mahalla') | |
| name_bn | varchar(100) | N | | GIN trigram index | |
| name_en | varchar(100) | Y | | GIN trigram index | |
| geo_code | varchar(20) | Y | | UNIQUE (type, geo_code) WHERE geo_code IS NOT NULL | BBS code |
| path | ltree | N | | GIST index | Ancestor path |
| lat, lng | numeric(9,6) | Y | | | M03.08 |
| status | varchar(10) | N | 'active' | CHECK in ('active','proposed','merged','retired') | |
| valid_from, valid_to | date | Y | | | M03.09. `valid_from` is not later than today (BR-DATE-01) |
| replaced_by_id | uuid | Y | | FK locations | For merged or renamed areas |
| source | varchar(20) | N | | CHECK in ('bbs','gazette','admin','user_proposal') | |
| change_seq | bigint | N | nextval('locations_change_seq') | INDEX (change_seq) | A trigger sets a new value on every update; feeds the changes list (Part 2a, M03.06) |
| [S] | | | | | |

**location_links**: `metro_thana_id`, `ward_id` (both FK locations); PK both (Plan §5 many-to-many).

**location_proposals**: `id`, `proposed_by` (FK users), `location_id` (the `proposed` row), `parent_location_id`, `name_bn`, `name_en`, `lat`, `lng`, `status` (pending, approved, merged, rejected), `merged_into_id`, `reviewed_by`, `reviewed_at`, `review_note varchar(250)`, [S].

**location_imports** (Part 2a, M03.05)

| Column | Type | Null | Default | Key / check | Notes |
|---|---|---|---|---|---|
| id | uuid | N | uuidv7() | PK | |
| level_type | varchar(20) | N | | Location type | |
| scope_location_id | uuid | Y | | FK locations | |
| source | varchar(10) | N | | CHECK in ('bbs','gazette','admin') | |
| source_note | varchar(250) | N | | | |
| file_key | varchar(255) | N | | | Object storage |
| file_sha256 | char(64) | N | | UNIQUE (level_type, scope_location_id, file_sha256) NULLS NOT DISTINCT | Same file twice refused |
| status | varchar(12) | N | 'uploaded' | CHECK in ('uploaded','validating','ready','invalid','applying','applied','failed','cancelled') | |
| rows_total, rows_new, rows_renamed, rows_moved, rows_unchanged, rows_missing, rows_error | integer | Y | | CHECK ≥ 0 | Counts, set by validation |
| diff_file_key, error_file_key | varchar(255) | Y | | | |
| error_message | varchar(500) | Y | | | |
| uploaded_by, applied_by | uuid | Y | | FK users | |
| applied_at | timestamptz | Y | | | |
| [S] | | | | | |

#### D. Master data

**product_categories**: `id`, `parent_id`, `business_id` (NULL = platform), `vertical_key` (core, agri), `key varchar(40)`, `name_bn`, `name_en`, `is_restricted boolean` (pesticides; blocks R2 online sale), `requires_registration boolean`, `sort`, `status`, [S]. UNIQUE NULLS NOT DISTINCT (business_id, key).

**units**

| Column | Type | Null | Default | Key / check | Notes |
|---|---|---|---|---|---|
| id | uuid | N | uuidv7() | PK | |
| key | varchar(20) | N | | UNIQUE | Stable code, never renamed (`kg`, `maund`, `decimal`) |
| name_bn, name_en | varchar(30) | N | | | |
| symbol_bn, symbol_en | varchar(10) | N | | | |
| dimension | varchar(10) | N | | CHECK in ('mass','area','count','volume','time','labour','package') | |
| is_base | boolean | N | false | | One base unit per dimension except `package` |
| sort | smallint | N | 0 | | |

**unit_conversions**

| Column | Type | Null | Default | Key / check | Notes |
|---|---|---|---|---|---|
| id | uuid | N | uuidv7() | PK | |
| from_unit_id | uuid | N | | FK units | |
| to_unit_id | uuid | N | | FK units | Base unit of the target dimension |
| factor | numeric(18,6) | N | | CHECK > 0 | 1 from_unit = factor × to_unit |
| scope | varchar(10) | N | | CHECK in ('platform','location','business','item') | |
| location_id | uuid | Y | | FK locations | Required when scope = location |
| business_id | uuid | Y | | FK businesses | Required when scope = business or item |
| item_id | uuid | Y | | FK items | Required when scope = item (e.g. 1 বস্তা of rice = 50 kg) |
| valid_from | date | N | '2000-01-01' | | |
| [S] | | | | UNIQUE NULLS NOT DISTINCT (from_unit_id, scope, location_id, business_id, item_id, valid_from) | |

BR-UNIT-01. The factor used is the first found in this order: item, business, nearest location (walking up the tree from the business's location), platform. If none exists, the unit cannot be used for that item or plot, and the picker shows it disabled with "এই এককের মাপ ঠিক করা নেই". The factor in force is copied into each stock movement and plot record, so later changes never alter history.

**items**

| Column | Type | Null | Default | Key / check | Notes |
|---|---|---|---|---|---|
| id | uuid | N | uuidv7() | PK | |
| business_id | uuid | Y | | FK businesses | NULL = platform catalog |
| catalog_key | varchar(40) | Y | | UNIQUE WHERE business_id IS NULL | Stable catalogue identity for seeders (§5.8) and rules such as FR-M04.01-04 (Part 2a) |
| catalog_item_id | uuid | Y | | FK items; UNIQUE (business_id, catalog_item_id) WHERE catalog_item_id IS NOT NULL | Business item created from a catalog item; one business copy per catalogue item (Part 2a, BR-M04.02-03) |
| parent_id | uuid | Y | | FK items | Variety → crop |
| seed_of_item_id | uuid | Y | | FK items; INDEX (business_id, seed_of_item_id) | The crop (an item of type `crop` or `crop_variety` of the same business) that this seed item is kept from; allowed only on items of type `input` and category `seed`; set by a seed item created by M08.05 (FR-M08.05-08) |
| item_type | varchar(15) | N | | CHECK in ('crop','crop_variety','input','goods','service') | Crops and varieties are stockable produce (M04.01) |
| category_id | uuid | Y | | FK product_categories | |
| name_bn | varchar(120) | N | | Catalogue: UNIQUE (item_type, lower(name_bn)) WHERE business_id IS NULL AND status = 'active'. Business rows: INDEX (business_id, item_type, lower(name_bn)) | For business rows uniqueness is the service rule BR-M04.02-04: an online duplicate is refused, one arriving through sync is accepted and flagged `duplicate_name` (Part 2a, OI-48) |
| name_en | varchar(120) | Y | | | |
| base_unit_id | uuid | N | | FK units | |
| track_stock | boolean | N | true | | false for services |
| track_lots | boolean | N | | CHECK (NOT track_lots OR track_stock) | Stock kept in lots (M09.03). Migration: true for items of type `crop` and `crop_variety` with `track_stock`, false for others; on create the server sets the same default when the request leaves it out (FR-M09.03-01) |
| track_expiry | boolean | N | false | CHECK (NOT track_expiry OR track_lots) | Lots carry an expiry date (FR-M09.03-02) |
| is_restricted | boolean | N | false | | Copied from category (M04 rule) |
| registration_no | varchar(60) | Y | | | Pesticide, seed, fertilizer registration |
| max_price | numeric(14,2) | Y | | | Government maximum price, per `max_price_unit_id` |
| max_price_unit_id | uuid | Y | | FK units | |
| low_stock_qty | numeric(14,3) | Y | | CHECK ≥ 0 | In base unit (M09.04) |
| attributes | jsonb | N | '{}' | CHECK object | |
| status | varchar(10) | N | 'active' | CHECK in ('active','archived') | |
| [V], [S] | | | | | |

**crop_task_templates** (task lists; platform rows have `business_id` NULL; Part 3b, M06.04)

| Column | Type | Null | Default | Key / check | Notes |
|---|---|---|---|---|---|
| id | uuid | N | uuidv7() | PK | Client UUID for business lists saved offline |
| business_id | uuid | Y | | FK businesses | NULL = platform list |
| family_id | uuid | N | | UNIQUE (family_id, version); UNIQUE (family_id) WHERE status = 'approved' | Same for every version of one list; = `id` of version 1 |
| version | integer | N | 1 | CHECK ≥ 1 | |
| crop_item_id | uuid | N | | FK items (type `crop` or `crop_variety`) | INDEX (crop_item_id, season_key) WHERE status = 'approved' |
| season_key | varchar(10) | Y | | CHECK in ('rabi','kharif1','kharif2') | NULL = any season |
| name | varchar(120) | N | | Uniqueness among non-archived lists checked by the service (platform: per crop and season; business: per business) | |
| sowing_estimate_days | smallint | N | 0 | CHECK 0–120 | Cycle start to sowing, until sowing is recorded |
| transplant_estimate_days | smallint | Y | | CHECK 0–150 | Cycle start to transplanting; NULL when not transplanted |
| status | varchar(10) | N | 'draft' | CHECK in ('draft','approved','archived'); business rows never `draft` | |
| source_note | varchar(250) | Y | | CHECK (business_id IS NOT NULL OR status = 'draft' OR source_note IS NOT NULL) | Guide used and the agronomist who checked it |
| from_operation_id | uuid | Y | | FK operations | Business lists: the cycle it was saved from |
| approved_by | uuid | Y | | FK users (admin); CHECK approved_by ≠ created_by | Platform rows (FR-M06.04-02) |
| approved_at | timestamptz | Y | | | |
| [V], [S] | | | | | |

**crop_task_template_lines** (immutable once the list is approved; Part 3b, M06.04)

| Column | Type | Null | Default | Key / check | Notes |
|---|---|---|---|---|---|
| id | uuid | N | uuidv7() | PK | Referenced by `schedules.template_line_id` |
| template_id | uuid | N | | FK crop_task_templates; UNIQUE (template_id, line_no) | |
| line_no | smallint | N | | CHECK 1–100 | |
| title | varchar(120) | N | | | |
| activity_type | varchar(30) | Y | | Plannable type in `entity_types` (service check) | |
| anchor | varchar(15) | N | 'sowing' | CHECK in ('start','sowing','transplanting') | |
| offset_days | smallint | N | | CHECK 0–400 | |
| repeat_every_days | smallint | Y | | CHECK 1–60 | |
| repeat_count | smallint | Y | | CHECK 2–100; CHECK ((repeat_every_days IS NULL) = (repeat_count IS NULL)) | |
| remind_before_days | smallint | N | 0 | CHECK 0–30 | |
| note | varchar(250) | Y | | | |
| created_at | timestamptz | N | now() | | No update columns: lines never change |

#### E. Shared business tables

**businesses**

| Column | Type | Null | Default | Key / check | Notes |
|---|---|---|---|---|---|
| id | uuid | N | uuidv7() | PK | |
| owner_user_id | uuid | N | | FK users | |
| business_type_key | varchar(40) | N | | FK business_types | |
| name | varchar(120) | N | | UNIQUE (owner_user_id, lower(name)) WHERE status <> 'closed' | |
| location_id | uuid | N | | FK locations | |
| address_line | varchar(250) | Y | | | |
| lat, lng | numeric(9,6) | Y | | CHECK both NULL or both set, inside 20.5–26.7 / 88.0–92.7 | Part 2a, M03.08 |
| currency | char(3) | N | 'BDT' | CHECK = 'BDT' | |
| fiscal_year_start_month | smallint | N | 7 | CHECK 1–12 | |
| lock_date | date | Y | | | §3.0.11 |
| settings | jsonb | N | '{}' | CHECK object | Keys with a field definition (§5.5): `document_language`, `reversal_needs_owner_approval`, `low_stock_alert`, `crop_display_unit`, `area_display_unit` (Part 2a); the four farm facts `farming_since`, `family_workers`, `usual_market`, `farm_note`, written only through `PATCH /businesses/{b}/farm-profile` (Part 3b, FR-M05.01-03); `expiry_alert_days` (Part 4a, FR-M09.03-16); `memo_phone`, `memo_footer`, `memo_show_total_due`, written only with `core.business.settings.update` (Part 4b, FR-M12.04-12); `dues_summary_weekday` (Part 4b, M13.04). Key without a field definition: `wage_pay_weekday` (0 = Saturday … 6 = Friday; absent = off; Part 3b, BR-M07.02-08) |
| config_version | integer | N | 1 | | Returned as `menu_version` (Part 2a, M02.03) |
| storage_used_bytes | bigint | N | 0 | | Updated when an upload completes or a file is purged; storage quota (Part 3a, M34.01) |
| exclude_from_stats | boolean | N | false | | Test and demo businesses left out of the platform report; set only through the admin API with `admin.business.update`; a column, not a `settings` key, because the nightly job filters on it (Part 5a, FR-M23.04-08) |
| status | varchar(10) | N | 'active' | CHECK in ('active','suspended','closed') | |
| closed_at | timestamptz | Y | | | |
| [V], [S] | | | | | |

**branches**: `id`, `business_id`, `name varchar(80)`, `location_id`, `is_default boolean`, `status`, [S]. UNIQUE (business_id) WHERE is_default. R1 creates one default branch per business; there is no branch screen in R1.

**parties**

| Column | Type | Null | Default | Key / check | Notes |
|---|---|---|---|---|---|
| id | uuid | N | uuidv7() | PK | Client UUID when created offline |
| business_id | uuid | N | | FK businesses | |
| name | varchar(100) | N | | GIN trigram on normalized name | |
| mobile_enc | text | Y | | | |
| mobile_hash | char(64) | Y | | UNIQUE (business_id, mobile_hash) WHERE status = 'active' AND mobile_hash IS NOT NULL [PROPOSED] | A party arriving through sync with a number already used gets `mobile_hash` NULL (Part 3b, FR-M07.01-04). On merge the source's `mobile_hash` is set to NULL; the encrypted number and last 4 digits stay (Part 4a, M10.01) |
| mobile_last4 | char(4) | Y | | | |
| location_id | uuid | Y | | FK locations | |
| address_line | varchar(250) | Y | | | |
| linked_user_id | uuid | Y | | FK users | M10.03. Equals `party_links.user_id` of the party's `linked` row and is NULL otherwise; both change in one transaction (Part 4a) |
| notes | varchar(500) | Y | | | |
| meta | jsonb | N | '{}' | CHECK object | |
| flags | text[] | N | '{}' | | `possible_duplicate` (Part 3b, M07.01, M25.03) |
| status | varchar(10) | N | 'active' | CHECK in ('active','archived','merged') | A merged party is final: never restored or edited (M10.01) |
| merged_into_id | uuid | Y | | FK parties; CHECK (merged_into_id <> id); CHECK ((status = 'merged') = (merged_into_id IS NOT NULL)); INDEX (merged_into_id) WHERE NOT NULL | Survivor of a merge; late sync ops are re-mapped through it (FR-M10.01-11) |
| erased_at | timestamptz | Y | | CHECK (erased_at IS NULL OR status = 'archived') | Party erasure [PROPOSED, OI-60]: when set, `name` is the erased label and `mobile_*`, address, notes and `meta` are NULL or empty; edits, restores and merges are refused (FR-M10.01-13) |
| [V], [S] | | | | | |

**party_roles**: `party_id` FK parties, `business_id`, `role_key varchar(20)` CHECK in ('customer','supplier','worker','landlord','lender','borrower','driver','guarantor'); PK (party_id, role_key). `driver` and `guarantor` are hidden until R3. `landlord`, `lender`, `borrower` are [PROPOSED, OI-22]. Added by Part 3b (M07.01): `default_rate numeric(14,2) NULL` with CHECK (default_rate ≥ 0) and CHECK (role_key = 'worker' OR default_rate IS NULL), the worker's daily wage; `archived_at timestamptz NULL`, a role closed without deleting it: the worker role from MS2 ("ছেড়ে দিয়েছে", M07.01) and every role from MS3, with the checks of BR-M10.04-03 and FR-M10.04-04 (Part 4a, M10.04). A change to a party's roles raises `parties.version` and writes the party's `sync_changes` row.

**party_merges** (one row per merge; Part 4a, M10.01)

| Column | Type | Null | Default | Key / check | Notes |
|---|---|---|---|---|---|
| id | uuid | N | uuidv7() | PK | `source_id` of the merge ledger entry |
| business_id | uuid | N | | FK businesses | |
| source_party_id | uuid | N | | FK parties; UNIQUE (source_party_id) | A party is merged at most once |
| target_party_id | uuid | N | | FK parties; CHECK ≠ source_party_id | |
| moved | jsonb | N | '[]' | CHECK array | Per account: `account_id`, `amount`, `side`; descriptive copy of the entry lines, which are the record |
| repointed | jsonb | N | '{}' | CHECK object | Counts and IDs of assets, schedules, operations, documents moved (BR-M10.01-08) |
| roles_added | text[] | N | '{}' | | Roles copied to the target |
| entry_id | uuid | Y | | FK ledger_entries | NULL when no balance moved |
| merged_by | uuid | N | | FK users | Owner |
| merged_at | timestamptz | N | now() | | |

**party_links** (link requests and links between a party and a platform user; Part 4a, M10.03)

| Column | Type | Null | Default | Key / check | Notes |
|---|---|---|---|---|---|
| id | uuid | N | uuidv7() | PK | |
| business_id | uuid | N | | FK businesses | |
| party_id | uuid | N | | FK parties; UNIQUE (party_id) WHERE status IN ('pending','accepted','linked') | One open request or link per party |
| mobile_hash | char(64) | N | | INDEX (mobile_hash) WHERE status = 'pending' | Copied from the party at request time; matched with `users.mobile_hash` |
| user_id | uuid | Y | | FK users; UNIQUE (business_id, user_id) WHERE status = 'linked' | Set when the user agrees |
| status | varchar(10) | N | 'pending' | CHECK in ('pending','accepted','refused','expired','cancelled','linked','ended') | BR-M10.03-01 |
| allow_statement | boolean | N | true | | The linked user may see the party's statement (FR-M10.03-08) [OI-103] |
| requested_by | uuid | N | | FK users | |
| requested_at | timestamptz | N | now() | | |
| expires_at | timestamptz | N | | CHECK > requested_at | `requested_at` + `party.link_request_days` |
| decided_at | timestamptz | Y | | | User's answer |
| confirmed_by | uuid | Y | | FK users | Business user who confirmed |
| ended_at | timestamptz | Y | | | |
| end_reason | varchar(20) | Y | | CHECK in ('business_ended','user_ended','number_changed','party_merged','party_erased','account_deleted') | |
| [V], [S] | | | | | |

**assets**

| Column | Type | Null | Default | Key / check | Notes |
|---|---|---|---|---|---|
| id | uuid | N | uuidv7() | PK | |
| business_id | uuid | N | | FK businesses | INDEX (business_id, asset_type) WHERE status = 'active' |
| asset_type | varchar(20) | N | | Must exist in `entity_types` | R1: `land`, `machine`, `store` |
| code | varchar(20) | N | | UNIQUE (business_id, code) | Assigned by the server (the phone shows a provisional label): `PL-001`, `MC-001`, `ST-001` (BR-M33.01-01) |
| name | varchar(100) | N | | | e.g. "উত্তরের জমি". Uniqueness among active assets of a type is checked by the service, not by an index: online refused, through sync flagged `duplicate_name` (Part 3a, M33.01) |
| ownership | varchar(12) | N | 'own' | CHECK in ('own','lease','borga','rented_in') | |
| counterparty_party_id | uuid | Y | | FK parties | Landlord or owner when not `own` |
| acquired_on | date | Y | | | Not later than today (BR-DATE-01) |
| cost | numeric(14,2) | Y | | CHECK ≥ 0 | Only for owned assets |
| location_id | uuid | Y | | FK locations | |
| lat, lng | numeric(9,6) | Y | | CHECK both NULL or both set, inside 20.5–26.7 / 88.0–92.7 | Part 2a, M03.08 (used by M05.02) |
| status | varchar(10) | N | 'active' | CHECK in ('active','archived') | |
| attributes | jsonb | N | '{}' | CHECK object; GIN jsonb_path_ops | |
| area_dec | numeric(14,4) | — | | GENERATED ALWAYS AS ((attributes->>'area_dec')::numeric) STORED | Plot area in শতাংশ (D-6) |
| share_pct | numeric(5,2) | — | | GENERATED ALWAYS AS ((attributes->>'share_pct')::numeric) STORED | Landlord's borga share |
| dag_no | varchar(40) | — | | GENERATED ALWAYS AS (attributes->>'dag_no') STORED; INDEX (business_id, dag_no) WHERE asset_type = 'land' AND dag_no IS NOT NULL | Same-dag warning and search (FR-M05.02-09, -10). Digits in `attributes.dag_no` and `attributes.khatian_no` are stored as ASCII |
| [V], [S] | | | | | R3 adds `reg_no` generated column with a partial unique index (ARCH DDL) |

**operations**

| Column | Type | Null | Default | Key / check | Notes |
|---|---|---|---|---|---|
| id | uuid | N | uuidv7() | PK | |
| business_id | uuid | N | | FK businesses | |
| branch_id | uuid | N | | FK branches | Default branch |
| operation_type | varchar(20) | N | | In `entity_types` | R1: `crop_cycle`; loans `borrowing`, `dadan_taken`, `lending` (M13.05). For loan types `party_id` is required, `item_id` and `planned_qty` hold the crop promised for a দাদন, `planned_start_on` and `started_on` the date taken or given, `planned_end_on` the final due date, `ended_on` the settled date; `asset_id` and `planned_amount` stay empty; `meta` keys (descriptive only): `interest_terms` (≤ 200 characters), `agreed_rate`, `agreed_rate_unit_id` |
| code | varchar(30) | N | | UNIQUE (business_id, code) | `CC-26-K7Q2-0003` |
| name | varchar(120) | N | | | Default "{crop} {season} {year} – {plot}" |
| status | varchar(15) | N | | Allowed by `entity_types.rules.statuses` | |
| asset_id | uuid | Y | | FK assets | Plot (one plot per cycle, OI-31) |
| party_id | uuid | Y | | FK parties | Crop cycle: the landlord, set only on cycles of borga plots and copied with the share terms when the cycle is created (M05.03, M06.01). Loan: the lender or borrower |
| item_id | uuid | Y | | FK items | Crop or variety. Cannot change while a non-reversed harvest of the cycle exists (application rule; Part 3b, FR-M08.01-13) |
| planned_start_on, started_on, planned_end_on, ended_on | date | Y | | CHECK end ≥ start | |
| planned_qty | numeric(14,3) | Y | | CHECK ≥ 0 | Expected yield, base unit of item |
| planned_amount | numeric(14,2) | Y | | CHECK ≥ 0 | Budget |
| meta | jsonb | N | '{}' | CHECK object | On cycles of borga plots also `share_pct` and `share_applies_to` (Part 3b, M05.03) |
| season_key | varchar(10) | — | | GENERATED ALWAYS AS (meta->>'season') STORED; INDEX | |
| area_dec | numeric(14,4) | — | | GENERATED ALWAYS AS ((meta->>'area_used_dec')::numeric) STORED | |
| crop_year | smallint | — | | GENERATED ALWAYS AS ((meta->>'crop_year')::smallint) STORED; INDEX (business_id, operation_type, crop_year, season_key) WHERE deleted_at IS NULL | Season plan and list filters (Part 3b, FR-M06.01-02, -07) |
| share_pct | numeric(5,2) | — | | GENERATED ALWAYS AS ((meta->>'share_pct')::numeric) STORED | Landlord's share due on a borga cycle, kept per cycle so that a later change on the plot does not rewrite past seasons (Part 3b, BR-M06.01-04) |
| completion_count | smallint | N | 0 | | + 1 at each completion; one true-up per completion (`cost_adjustments` key) (Part 3a, M13.07) |
| deleted_at | timestamptz | Y | | | Allowed only with no activities, movements or ledger lines |
| [V], [S] | | | | | |

**activities**

| Column | Type | Null | Default | Key / check | Notes |
|---|---|---|---|---|---|
| id | uuid | N | uuidv7() | PK | |
| business_id | uuid | N | | FK businesses | |
| activity_type | varchar(30) | N | | In `entity_types` | |
| operation_id | uuid | Y | | FK operations | INDEX (business_id, operation_id, occurred_on) |
| asset_id | uuid | Y | | FK assets; INDEX (business_id, asset_id, occurred_on) WHERE asset_id IS NOT NULL | Plot or machine. The index serves the machine use log and summaries and the plot activity lists (Part 3b, FR-M07.04-13, -14) |
| party_id | uuid | Y | | FK parties | Worker for attendance. A group is the leader's row with `headcount` (BR-M07.02-02) |
| schedule_occurrence_id | uuid | Y | | FK schedule_occurrences; UNIQUE (schedule_occurrence_id) WHERE status = 'done' | Marks a planned task done (Part 3a, M41.02) |
| occurred_on | date | N | | Not in the future (BR-DATE-01) | |
| qty | numeric(14,3) | Y | | CHECK > 0 | Hours, days, area. For `labour_attendance` with pay basis `day` the service checks `qty` = `headcount` × portion (1 or 0.5); `qty` stays the figure that posts and reports read (Part 3b, BR-M07.02-02) |
| unit_id | uuid | Y | | FK units | Required when qty is set |
| status | varchar(10) | N | 'done' | CHECK in ('done','cancelled') | |
| cancel_reason | varchar(250) | Y | | CHECK (status <> 'cancelled' OR cancel_reason IS NOT NULL) | Part 3a, M41.02 |
| flags | text[] | N | '{}' | | `possible_duplicate` (M25.03), `closed_operation` (M41.01), `occurrence_taken` (M41.02) (Part 3a) |
| data | jsonb | N | '{}' | CHECK object | |
| notes | varchar(500) | Y | | | |
| device_time | timestamptz | Y | | | |
| [V], [S] | | | | | |

**schedules**

| Column | Type | Null | Default | Key / check | Notes |
|---|---|---|---|---|---|
| id | uuid | N | uuidv7() | PK | |
| business_id | uuid | N | | FK businesses | |
| schedule_type | varchar(20) | N | | In `entity_types` | R1: `crop_task`, `reminder`, `lease_due`, `loan_due` (M13.05; for it `operation_id`, `party_id` and `amount` are required) |
| title | varchar(120) | N | | | |
| operation_id, asset_id, party_id | uuid | Y | | FKs; partial UNIQUE (asset_id) WHERE schedule_type = 'lease_due' AND status IN ('active','paused') | At most one rent schedule per plot (Part 3b, FR-M05.03-02) |
| template_line_id | uuid | Y | | FK crop_task_template_lines; partial UNIQUE (operation_id, template_line_id) WHERE template_line_id IS NOT NULL AND status IN ('active','paused') | One active task per cycle and list line; trace to the list (Part 3b, FR-M06.04-04, -05) |
| activity_type | varchar(30) | Y | | | Expected activity for planned-vs-actual |
| rule | jsonb | N | | CHECK object | `{freq: once|daily|weekly|monthly|yearly|after_start, interval, offset_days, by_weekday, count, until}`. List-made tasks only: `anchor` (`start`, `sowing`, `transplanting`), `anchor_offset_days` (integer 0–400), `anchor_estimate_days` (integer 0–150, the list's estimate for that anchor; 0 for `start`) (Part 3b, BR-M06.04-02, -05) |
| starts_on | date | N | | | A plan date: may be in the future (BR-DATE-01) |
| ends_on | date | Y | | | |
| remind_before_days | smallint | N | 0 | CHECK 0–30 | |
| amount | numeric(14,2) | Y | | CHECK ≥ 0 | Money due, e.g. lease rent |
| status | varchar(10) | N | 'active' | CHECK in ('active','paused','completed','cancelled') | |
| next_due_on | date | Y | | INDEX (status, next_due_on) | |
| [V], [S] | | | | | |

**schedule_occurrences**: `id`, `schedule_id` FK, `business_id`, `due_on date`, `status` (pending, done, skipped, missed), `done_activity_id` FK activities NULL, `done_voucher_id` FK vouchers NULL (the voucher that paid a `lease_due` or `loan_due` occurrence; reversing it reopens the occurrence: back to `pending`, or `missed` after its date plus 3 days), `notified_at`, `created_at`. UNIQUE (schedule_id, due_on); UNIQUE (done_voucher_id) WHERE NOT NULL; CHECK (done_activity_id IS NULL OR done_voucher_id IS NULL). `done_voucher_id` and its constraints are from Part 4b (FR-M13.03-10, -11, FR-M13.05-12).

**documents**

| Column | Type | Null | Default | Key / check | Notes |
|---|---|---|---|---|---|
| id | uuid | N | uuidv7() | PK | |
| business_id | uuid | N | | FK businesses | |
| owner_type | varchar(15) | N | | CHECK in ('business','asset','party','operation') | |
| owner_id | uuid | N | | INDEX (owner_type, owner_id) | Ownership checked by the service |
| doc_type | varchar(30) | N | | In `entity_types` | |
| number | varchar(60) | Y | | | For non-sensitive types |
| number_enc | text | Y | | | For sensitive types (`rules.sensitive = true`) |
| issued_on, expires_on | date | Y | | | Expiry reminders are R2 |
| title | varchar(100) | Y | | | Several papers of one type (Part 3a, M34.01) |
| data | jsonb | N | '{}' | CHECK object | |
| status | varchar(10) | N | 'active' | CHECK in ('active','archived') | |
| [V], [S] | | | | | |

**attachments**

| Column | Type | Null | Default | Key / check | Notes |
|---|---|---|---|---|---|
| id | uuid | N | uuidv7() | PK | |
| business_id | uuid | Y | | FK businesses | NULL for profile photo |
| owner_type | varchar(15) | N | | CHECK in ('user','business','asset','party','operation','activity','voucher','document','feedback') | |
| owner_id | uuid | N | | INDEX (owner_type, owner_id) | |
| file_key | varchar(255) | N | | UNIQUE | Object-storage key |
| thumbnail_key | varchar(255) | Y | | | Thumbnail (Part 3a, M34.01) |
| mime | varchar(60) | N | | CHECK in allowed list (§3.0.16) | |
| size_bytes | integer | N | | CHECK (size_bytes > 0) | The upper limit is the platform setting `attachment.max_file_mb` (§3.0.16), checked by the application, because a CHECK cannot read a setting |
| sha256 | char(64) | N | | UNIQUE (owner_type, owner_id, sha256) WHERE deleted_at IS NULL | Same file once per record (Part 3a, M25.03) |
| width, height | integer | Y | | | |
| caption | varchar(80) | Y | | | Plot photo captions (Part 3b, M05.04) |
| upload_status | varchar(10) | N | 'pending' | CHECK in ('pending','uploaded','failed') | |
| deleted_at | timestamptz | Y | | | |
| [S] | | | | | |

#### F. Stock

**stock_locations**: `id`, `business_id`, `name varchar(80)`, `kind` (own_store, home, rented_store, field), `asset_id` FK assets NULL, `location_id`, `is_default boolean`, `status`, [V], [S]. UNIQUE (business_id) WHERE is_default. A default store "বাড়ি" is created with each business. [PROPOSED]

**lots**

| Column | Type | Null | Default | Key / check | Notes |
|---|---|---|---|---|---|
| id | uuid | N | uuidv7() | PK | |
| business_id | uuid | N | | FK businesses | |
| item_id | uuid | N | | FK items | INDEX (business_id, item_id, status) |
| lot_no | varchar(30) | N | | UNIQUE (business_id, lot_no) | `LT-26-K7Q2-0003` or supplier batch; a void lot keeps its number |
| source_type | varchar(12) | N | | CHECK in ('harvest','purchase','opening','adjustment') | |
| source_id | uuid | Y | | | Voucher ID |
| source_line_id | uuid | Y | | FK voucher_lines | The in-line that made the lot |
| party_id | uuid | Y | | FK parties | Supplier of a purchase lot |
| operation_id | uuid | Y | | FK operations | Crop cycle for harvest lots |
| lot_date | date | N | | | Harvest or receipt date |
| mfg_date | date | Y | | CHECK ≤ lot_date | Made-on date |
| expiry_date | date | Y | | CHECK ≥ lot_date; INDEX (business_id, expiry_date) WHERE status = 'open' AND expiry_date IS NOT NULL | The service also checks ≤ lot_date + 10 years |
| attributes | jsonb | N | '{}' | CHECK object | Grade, moisture |
| notes | varchar(250) | Y | | | |
| status | varchar(10) | N | 'open' | CHECK in ('open','depleted','void') | `void`: the lot's source was reversed |
| [V], [S] | | | | | |

Harvest lots (`source_type` = `harvest`): `source_id`, `lot_date`, `attributes.grade` and `attributes.moisture_pct` are changed by the system when "ঠিক করুন" of the harvest keeps the lot (FR-M08.02-07); `attributes.grade` and `attributes.moisture_pct` may also be changed by holders of `agri.harvest.lot.update` with the `version` check of M09.03 (FR-M08.02-09). No other column of a harvest lot changes after creation (Part 4a).

**stock_movements** (insert-only)

| Column | Type | Null | Default | Key / check | Notes |
|---|---|---|---|---|---|
| id | uuid | N | uuidv7() | PK | |
| business_id | uuid | N | | FK businesses | INDEX (business_id, item_id, occurred_on) |
| branch_id | uuid | N | | FK branches | |
| item_id | uuid | N | | FK items | |
| lot_id | uuid | Y | | FK lots | The lot actually used. For an item with `track_lots`, NULL only for stock without a lot (service rule; Part 4a, FR-M09.03-06, -19) |
| stock_location_id | uuid | N | | FK stock_locations | |
| movement_type | varchar(20) | N | | CHECK in list below | |
| qty_base | numeric(14,3) | N | | CHECK <> 0 | + in, − out |
| qty_entered | numeric(14,3) | N | | CHECK > 0 | As typed |
| unit_id | uuid | N | | FK units | Entered unit |
| factor | numeric(18,6) | N | | CHECK > 0 | Copied at entry |
| unit_cost | numeric(14,4) | N | | CHECK ≥ 0 | Per base unit, at posting |
| total_cost | numeric(14,2) | N | | | Signed like qty. Usually round₂(abs(qty_base) × unit_cost), but not always, so no CHECK enforces the product: the movement that empties an item takes the remaining value, a reversal takes the original cost (BR-M13.07-02, -10), and for `purchase_in` (the line's stock cost) and `purchase_return_out` (the return value) the value is given by the document and `unit_cost` = round₄(`total_cost` ÷ abs(`qty_base`)) |
| voucher_id | uuid | Y | | FK vouchers | |
| voucher_line_id | uuid | Y | | FK voucher_lines | Several movements may share one line: a sync re-pick spreads one line over lots, each movement naming its lot (Part 4a, FR-M09.03-08) |
| activity_id | uuid | Y | | FK activities | Input use (M06.03) |
| operation_id | uuid | Y | | FK operations | |
| transfer_group_id | uuid | Y | | | Pairs transfer out and in |
| reverses_movement_id | uuid | Y | | FK stock_movements | |
| occurred_on | date | N | | | |
| device_time | timestamptz | Y | | | |
| server_time | timestamptz | N | now() | | |
| shortage | boolean | N | false | | Balance went below zero through offline sync (AUD B-01) |
| created_by | uuid | Y | | FK users | |

Movement types: `opening`, `purchase_in`, `purchase_return_out`, `sale_out`, `sale_return_in`, `harvest_in`, `consume_out` (input use), `transfer_out`, `transfer_in`, `adjust_in`, `adjust_out`, `damage_out`, `own_use_out`, `seed_keep_out`, `seed_keep_in`, `landlord_share_out`, `donation_out`, `reversal`.

**stock_balances**: `business_id`, `item_id`, `lot_id` NULL, `stock_location_id`, `qty_base numeric(14,3)`, `updated_at`. UNIQUE NULLS NOT DISTINCT (business_id, item_id, lot_id, stock_location_id). Updated in the same transaction as each movement, under row lock. For an item with `track_lots`, the row with `lot_id` NULL is its stock without a lot in that store; the online negative check (row lock) applies per (item, lot, store) row as well as per store (Part 4a, FR-M09.03-07, -19).

**item_costs**: `business_id`, `item_id`, `qty_on_hand numeric(14,3)`, `value_on_hand numeric(14,2) NOT NULL DEFAULT 0`, `avg_unit_cost numeric(14,4)`, `updated_at`; PK (business_id, item_id). Moving weighted average (M13.07) [PROPOSED-G4]. Added by Part 4a (FR-M09.04-01 to -04), written only by the server: `usable_qty_base numeric(14,3) NOT NULL DEFAULT 0` (`qty_on_hand` minus positive balances in expired lots of items with `track_expiry`; written by `StockService` and the daily stock check), `low_since timestamptz NULL`, `low_notified_at timestamptz NULL`; INDEX (business_id) WHERE low_since IS NOT NULL.

BR-STK-01. The average is kept as value ÷ quantity: an in-movement adds its quantity to `qty_on_hand` and its value to `value_on_hand`, and `avg_unit_cost` = round₄(`value_on_hand` ÷ `qty_on_hand`) while the quantity is positive; when the quantity reaches exactly 0 the value is 0. Out movements use the current average; the movement that empties an item takes the remaining value (BR-M13.07-02). Example: 100 kg at ৳30.0000 on hand (value ৳3,000.00); buy 50 kg at ৳33.0000 (value ৳1,650.00) → (3,000.00 + 1,650.00) ÷ 150 = ৳31.0000. Averages follow server processing order, not voucher date [PROPOSED-G4, OI-04]. If on-hand quantity is zero or negative before an in-movement, the new average is the in unit cost; the shortage revaluation (BR-M13.07-09) completes this rule.

#### G. Money

**accounts**

| Column | Type | Null | Default | Key / check | Notes |
|---|---|---|---|---|---|
| id | uuid | N | uuidv7() | PK | |
| business_id | uuid | N | | FK businesses | |
| code | varchar(10) | N | | UNIQUE (business_id, code) | |
| name_bn, name_en | varchar(80) | N | | | |
| account_type | varchar(10) | N | | CHECK in ('asset','liability','equity','income','expense') | |
| subtype | varchar(20) | N | | CHECK in list in §5.6 | |
| parent_id | uuid | Y | | FK accounts | |
| normal_balance | varchar(6) | N | | CHECK in ('debit','credit') | |
| is_payment_account | boolean | N | false | | Cash, bank, MFS: selectable as "how paid" |
| is_category | boolean | N | false | | Shown as খাত in expense and income pickers |
| is_system | boolean | N | false | | Cannot be archived or renamed |
| requires_party | boolean | N | false | | Lines must carry `party_id` |
| account_ref_enc | text | Y | | | Bank or wallet number, encrypted |
| account_ref_last4 | char(4) | Y | | | |
| status | varchar(10) | N | 'active' | CHECK in ('active','archived') | |
| template_code | varchar(10) | Y | | | Code in the template it came from |
| [V], [S] | | | | | |

**vouchers**

| Column | Type | Null | Default | Key / check | Notes |
|---|---|---|---|---|---|
| id | uuid | N | uuidv7() | PK | Client UUID when created offline |
| business_id | uuid | N | | FK businesses | INDEX (business_id, voucher_type, voucher_date) |
| branch_id | uuid | N | | FK branches | |
| voucher_type | varchar(25) | N | | In `entity_types` (§5.6) | |
| number | varchar(30) | N | | UNIQUE (business_id, number) | §3.0.10 |
| voucher_date | date | N | | | |
| party_id | uuid | Y | | FK parties; INDEX (business_id, party_id, voucher_date) WHERE party_id IS NOT NULL | Required by some types |
| operation_id | uuid | Y | | FK operations | |
| asset_id | uuid | Y | | FK assets | |
| activity_id | uuid | Y | | FK activities; INDEX (business_id, activity_id) WHERE activity_id IS NOT NULL | The activity a linked voucher belongs to; a linked voucher is created, replaced and reversed only through its activity (Part 3a, M41.02) |
| status | varchar(10) | N | 'posted' | CHECK in ('posted','reversed') | |
| subtotal | numeric(14,2) | N | 0 | CHECK ≥ 0 | Σ item and account lines |
| discount_total | numeric(14,2) | N | 0 | CHECK ≥ 0 and ≤ subtotal | |
| total | numeric(14,2) | N | | CHECK = subtotal − discount_total | |
| paid_total | numeric(14,2) | N | 0 | CHECK 0 ≤ paid_total ≤ total | Σ payment lines |
| due_total | numeric(14,2) | — | | GENERATED ALWAYS AS (total − paid_total) STORED | |
| ref_voucher_id | uuid | Y | | FK vouchers | Original voucher, for returns (sale_return, purchase_return); the voucher that a correction of any correctable type replaces, for example the harvest that a harvest correction replaces (M08.01, M13.12); the recovery that an interest `income` voucher belongs to (M13.05) |
| counterpart_business_id | uuid | Y | | FK businesses; CHECK (counterpart_business_id <> business_id); CHECK ((counterpart_business_id IS NOT NULL) = (voucher_type = 'inter_business')) | The other business of an inter-business voucher (FR-M13.09-07, -12) |
| pair_id | uuid | Y | | INDEX (pair_id) WHERE pair_id IS NOT NULL; CHECK ((pair_id IS NOT NULL) = (voucher_type = 'inter_business')) | Same value in the two vouchers of an inter-business pair; not a foreign key, because the other voucher belongs to another business (FR-M13.09-10, -12) |
| reversal_reason | varchar(250) | Y | | | |
| reversed_at | timestamptz | Y | | | |
| reversed_by | uuid | Y | | FK users | |
| origin | varchar(10) | N | | CHECK in ('app','web','ai','system'); CHECK ((origin = 'ai') = (ai_request_id IS NOT NULL)) | The second CHECK turns the M13.12 field rule "`ai` needs `ai_request_id`" into a constraint (Part 5b, FR-M36.02-19) |
| ai_request_id | uuid | Y | | FK ai_requests; partial UNIQUE (business_id, ai_request_id) WHERE ai_request_id IS NOT NULL | One voucher per draft; a second confirm drops its link (Part 5b, FR-M36.02-19) |
| device_id | uuid | Y | | FK user_devices | |
| device_time | timestamptz | Y | | | |
| posted_late | boolean | N | false | | §3.0.11 |
| flags | text[] | N | '{}' | | `shortage` (AUD B-01, §3.0.6); `date_corrected` (BR-DATE-01); `above_max_price` (purchase, FR-M11.01-09); `over_returned` (purchase return, FR-M11.03-03); `set_off_over` (FR-M13.12-09, FR-M12.01-10); `occurrence_taken` (FR-M13.03-10, BR-M13.03-09); `count_recomputed` (M09.02), `possible_duplicate` (M25.03), `closed_operation` (M41.01; also on harvests, FR-M08.01-07) (Part 3a, Part 3b); `overpaid` (a wage payment that left the worker overpaid; Part 3b, M07.02); `advance_overused` (a deduction, return or reversal through sync took a worker's 1110 balance below ৳0.00; Part 4a, FR-M07.03-04, -07, -11); `lot_repicked`, `expired_lot` (Part 4a, FR-M09.03-08, -12); `ref_reversed` (Part 4a, FR-M25.04-09); `party_merged` (an op for a merged party was applied to the survivor; Part 4a, FR-M10.01-11); `ai_link_dropped` (an AI-origin voucher whose draft link was refused, saved with `origin` = `app`; Part 5b, FR-M36.02-19, -23, -31) |
| meta | jsonb | N | '{}' | CHECK object | |
| notes | varchar(500) | Y | | | |
| [S] | | | | | |

Service rules per voucher type (no table CHECK, because other types use the same columns more freely):

| Type | Rule | Source |
|---|---|---|
| `expense`, `income` linked to an activity (`activity_id` set) | `party_id` required; at most one `account` line and one `payment` line; `asset_id` required for `income` linked to `machine_use` | Part 3b, M07.04 (BR-M07.04-01, FR-M07.04-05, -06) |
| `input_use` | `activity_id` and `operation_id` required; `asset_id` = the cycle's plot; no `party_id`; only `item` lines; `paid_total` = 0.00; `lot_id` required on lines whose item tracks lots; at most `input_use.max_lines` lines. Line `amount` = the cost of the line's `consume_out` movement and `rate` = round₄(`amount` ÷ `qty`), both set by the server | Part 4a, FR-M06.03-02, -03, -09, -11 |
| `wage_payment` | At most one money `payment` line and at most one set-off `payment` line on 1110 with `party_id` = the voucher's worker | Part 4a, FR-M07.03-03 |
| `crop_other_use` | One use kind per voucher; only `item` lines of type `crop` or `crop_variety`; `landlord_share`: `operation_id` required (a cycle with `operations.party_id`), `party_id` = that landlord, `asset_id` = the cycle's plot; `donation`: `party_id` optional; others: no party and no `operation_id`; `paid_total` = `due_total` = 0.00. Line `amount` and `rate` set by the server (`server_computed`) | Part 4a, FR-M08.05-01, -02, -03, -06 |
| `opening_balance`, party rows of M10.01 | Online they pass the `book_amount_seen` check of FR-M13.08-04; through sync the server takes the book figure at posting time and posts d = real − book without that check; a row with d = 0.00 makes no line, and a save with no line writes no voucher | Part 4a, FR-M10.01-06 |

**voucher_lines**

| Column | Type | Null | Default | Key / check | Notes |
|---|---|---|---|---|---|
| id | uuid | N | uuidv7() | PK | |
| voucher_id | uuid | N | | FK vouchers | |
| business_id | uuid | N | | | Denormalized for isolation |
| line_no | smallint | N | | UNIQUE (voucher_id, line_no) | |
| line_kind | varchar(10) | N | | CHECK in ('item','account','payment','charge') | |
| item_id | uuid | Y | | FK items | Required for `item` |
| lot_id | uuid | Y | | FK lots | The lot the user named; the movements hold the lots actually used (Part 4a, FR-M09.03-08, -10) |
| stock_location_id | uuid | Y | | FK stock_locations | Required for stocked items |
| account_id | uuid | Y | | FK accounts; INDEX (business_id, account_id) | Required for `account`, `payment`, `charge`. The index serves `filter[account_id]` of the voucher list (Part 4b, FR-M13.12-19) |
| party_id | uuid | Y | | FK parties | Per-line party (e.g. each worker on a wage bill) |
| description | varchar(200) | Y | | | |
| qty | numeric(14,3) | Y | | CHECK (qty > 0 OR (adjust_kind = 'count' AND qty = 0)) | Required for `item`. The `count` exception is from Part 3a (M09.02) |
| unit_id | uuid | Y | | FK units | |
| factor | numeric(18,6) | Y | | | Copied from the unit conversion; on an item line of a `sale` whose unit is মণ, the user may set it from 40.000 to `sales.kg_per_maund_max` ("প্রতি মণে কেজি") instead [ASSUMPTION — OI-114] |
| qty_base | numeric(14,3) | Y | | | |
| rate | numeric(14,4) | Y | | CHECK ≥ 0 | Per entered unit |
| amount | numeric(14,2) | N | | CHECK ≥ 0 | |
| operation_id | uuid | Y | | FK operations | Overrides the header value |
| asset_id | uuid | Y | | FK assets | Overrides the header value |
| line_role | varchar(12) | Y | | CHECK in ('main','by_product') | Set by the server on every line of a `harvest` voucher (required there), NULL on other types; never changed after posting (FR-M08.01-02) |
| use_kind | varchar(16) | Y | | CHECK in ('own_use','seed_kept','landlord_share','donation','spoilage') | Required on every line of a `crop_other_use` voucher and the same on all its lines, NULL on other types; never changed after posting (FR-M08.05-01, -04) |
| seed_item_id | uuid | Y | | FK items | Required when `use_kind` = `seed_kept`, NULL otherwise; an item of type `input`, category `seed`, with `seed_of_item_id` = the line's `item_id` (FR-M08.05-08) |
| ref_line_id | uuid | Y | | FK voucher_lines; INDEX (ref_line_id) WHERE ref_line_id IS NOT NULL | Set only on item lines of return vouchers (`purchase_return`, M11.03; `sale_return`, M12.03), pointing to a line of the voucher in `vouchers.ref_voucher_id` |
| paid_from_account_id | uuid | Y | | FK accounts; CHECK ((line_kind = 'charge') = (paid_from_account_id IS NOT NULL)) | The account a charge was paid from: a payment account, or on `loan_received` the loan's account (2100 or 2110); the charge posts Dr `account_id` / Cr this account (FR-M13.12-10, FR-M13.05-03) |
| side | varchar(6) | Y | | CHECK (side IN ('debit','credit')); CHECK (side IS NULL OR line_kind = 'account') | Set only by the server, on types whose account lines vary in direction: opening balances (M13.08), cash counts (M13.02) (FR-M13.12-11) |
| discount_share | numeric(14,2) | N | 0 | CHECK (0 ≤ discount_share ≤ amount); CHECK (discount_share = 0 OR line_kind IN ('item','account')) | The line's share of the voucher discount; Σ over a voucher = `vouchers.discount_total` (service check; BR-M13.12-03) |
| add_to_cost | boolean | N | false | CHECK (add_to_cost = false OR line_kind = 'charge') | A purchase charge added to the stock cost of the item lines; it changes the posting, so it is a column (Part 4a, FR-M11.01-08) |
| adjust_kind | varchar(12) | Y | | CHECK in ('transfer','adjust_in','adjust_out','damage','count','lot_split') | Required on lines of `stock_adjustment` vouchers (Part 3a, M09.02). `lot_split` (MS3) only on `stock_adjustment` lines whose `lot_id` is a lot with `source_type` = `harvest`, and only through `agri.harvest.lot.split` (Part 4a, FR-M08.02-10) |
| to_stock_location_id | uuid | Y | | FK stock_locations | Required for `transfer`, ≠ `stock_location_id`; NULL for `lot_split` (the split is inside one store) (Part 3a, M09.02; Part 4a) |
| to_lot_id | uuid | Y | | FK lots | Required when `adjust_kind` = `lot_split`, NULL otherwise; ≠ `lot_id`; same item as `lot_id`. The new lot of a split, read by the stock report and the reversal (Part 4a, FR-M08.02-10, -12) |
| counted_qty_base, book_qty_base | numeric(14,3) | Y | | | Both required for `count` (Part 3a, M09.02) |
| meta | jsonb | N | '{}' | CHECK object | |

**ledger_entries**

| Column | Type | Null | Default | Key / check | Notes |
|---|---|---|---|---|---|
| id | uuid | N | uuidv7() | PK | |
| business_id | uuid | N | | FK businesses | |
| entry_date | date | N | | | > lock date at posting |
| entry_kind | varchar(10) | N | | CHECK in ('original','reversal','adjustment') | |
| source_type | varchar(30) | N | | CHECK in ('voucher','cost_allocation','party_merge') [PROPOSED-G4] | `voucher`; `cost_allocation` (source = `cost_adjustments.id`, M13.07); `party_merge` (source = `party_merges.id`, entry kind `original`, FR-M10.01-10) (Part 2b, BR-M13.11-08; Part 4a) |
| source_id | uuid | N | | UNIQUE (business_id, source_type, source_id) WHERE entry_kind = 'original' | No double posting |
| voucher_id | uuid | Y | | FK vouchers | |
| reverses_entry_id | uuid | Y | | FK ledger_entries; UNIQUE (reverses_entry_id) WHERE reverses_entry_id IS NOT NULL | One reversal per entry (Part 2b, FR-M13.11-13) |
| reason | varchar(250) | Y | | CHECK (entry_kind <> 'reversal' OR reason IS NOT NULL) | Part 2b, FR-M13.11-13 |
| total | numeric(14,2) | N | | CHECK (total > 0) | Equal to Σ debit = Σ credit of its lines, checked by the deferred trigger of BR-LED-01 (Part 2b, M13.11) |
| posting_rule | varchar(40) | N | | | e.g. `sale.v1`, for audit of rule versions; never changes (Part 6c, FR-M13.11-15) |
| description | varchar(250) | Y | | | |
| posted_late | boolean | N | false | | |
| posted_at | timestamptz | N | now() | | |
| posted_by | uuid | Y | | FK users | |

**ledger_lines** (insert-only)

| Column | Type | Null | Default | Key / check | Notes |
|---|---|---|---|---|---|
| id | uuid | N | uuidv7() | PK | |
| entry_id | uuid | N | | FK ledger_entries | |
| business_id | uuid | N | | | Denormalized |
| entry_date | date | N | | | Denormalized for date-range reports |
| line_no | smallint | N | | | |
| account_id | uuid | N | | FK accounts | INDEX (business_id, account_id, entry_date) |
| debit | numeric(14,2) | N | 0 | CHECK ≥ 0 | |
| credit | numeric(14,2) | N | 0 | CHECK ≥ 0; CHECK ((debit = 0) <> (credit = 0)) | |
| party_id | uuid | Y | | FK parties | INDEX (business_id, party_id) WHERE NOT NULL; INDEX (business_id, party_id, account_id, entry_date, entry_id) WHERE party_id IS NOT NULL, for ageing and balances as of a past date (Part 4b, BR-M13.04-02, FR-M13.04-02) |
| asset_id | uuid | Y | | FK assets | INDEX (business_id, asset_id) WHERE NOT NULL |
| operation_id | uuid | Y | | FK operations | INDEX (business_id, operation_id) WHERE NOT NULL |
| branch_id | uuid | N | | FK branches | |
| description | varchar(200) | Y | | | |

BR-LED-01. A deferred constraint trigger shall reject a commit in which any `ledger_entries` row has Σ debit ≠ Σ credit across its lines, or fewer than two lines.

BR-LED-02. A line on an account with `requires_party = true` shall carry `party_id`.

**party_balances** (read model of the ledger by party; written only by the posting service of the Ledger module; Part 3b, M07.01)

| Column | Type | Null | Default | Key / check | Notes |
|---|---|---|---|---|---|
| business_id | uuid | N | | FK businesses; PK part | |
| party_id | uuid | N | | FK parties; PK part | |
| account_id | uuid | N | | FK accounts; PK part | PK (business_id, party_id, account_id) |
| debit_total | numeric(14,2) | N | 0 | CHECK ≥ 0 | Σ debit of the party's lines on the account |
| credit_total | numeric(14,2) | N | 0 | CHECK ≥ 0 | Σ credit |
| balance | numeric(14,2) | — | | GENERATED ALWAYS AS (debit_total − credit_total) STORED | Negative on 2020 = owed to the worker |
| last_entry_date | date | Y | | | Latest `entry_date` counted |
| updated_at | timestamptz | N | now() | | |

INDEX (business_id, account_id) WHERE balance <> 0. Updated in the posting transaction for every original and reversal line that carries `party_id`; rebuildable from `ledger_lines`; compared nightly by the integrity check (NTF-10 and rebuild on a difference). The architecture test of FR-M13.11-01 also covers this table. Synced read-only as entity `party_balance`.

**cost_adjustments** (source of `cost_allocation` postings; Part 3a, M13.07)

| Column | Type | Null | Default | Key / check | Notes |
|---|---|---|---|---|---|
| id | uuid | N | uuidv7() | PK | Source ID of the ledger entry |
| business_id | uuid | N | | FK businesses | |
| kind | varchar(25) | N | | CHECK in ('harvest_true_up','shortage_revaluation') | |
| item_id | uuid | N | | FK items | |
| operation_id | uuid | Y | | FK operations | Required for `harvest_true_up` |
| completion_seq | smallint | Y | | UNIQUE (operation_id, kind, completion_seq) WHERE kind = 'harvest_true_up' | `operations.completion_count` at completion |
| amount | numeric(14,2) | N | | CHECK amount <> 0 | Positive: value added to stock |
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

**voucher_reversal_requests** (owner approval of reversals and corrections; Part 4b, M13.12)

| Column | Type | Null | Default | Key / check | Notes |
|---|---|---|---|---|---|
| id | uuid | N | uuidv7() | PK | |
| business_id | uuid | N | | FK businesses | INDEX (business_id, status) |
| voucher_id | uuid | N | | FK vouchers; UNIQUE (voucher_id) WHERE status = 'pending' | One pending request per voucher |
| kind | varchar(8) | N | | CHECK in ('reverse','correct') | |
| reason | varchar(250) | N | | CHECK length 10–250 | |
| replacement | jsonb | Y | | CHECK ((kind = 'correct') = (replacement IS NOT NULL)) | The new voucher's create body (client ID and, from a phone, its number); read only by the approval, never by postings or reports |
| channel | varchar(6) | N | | CHECK in ('online','sync') | Lock-date handling of the replacement at approval |
| status | varchar(10) | N | 'pending' | CHECK in ('pending','approved','rejected','withdrawn','cancelled') | |
| requested_by | uuid | N | | FK users | |
| device_id | uuid | Y | | FK user_devices | Requests made offline |
| requested_at | timestamptz | N | now() | | |
| decided_by | uuid | Y | | FK users | The owner; NULL for `withdrawn` and `cancelled` |
| decided_at | timestamptz | Y | | | |
| decision_note | varchar(250) | Y | | CHECK (status <> 'rejected' OR decision_note IS NOT NULL) | |
| [S] | | | | | |

Rows are never deleted. Synced read-only as entity `voucher_reversal_request`. A replacement made online is numbered (`SRV0`) when it is approved.

**document_sequences** (server numbering for device code `SRV0`; Part 4b, M13.12)

| Column | Type | Null | Default | Key / check | Notes |
|---|---|---|---|---|---|
| business_id | uuid | N | | FK businesses; PK part | PK (business_id, prefix, fy) |
| prefix | char(2) | N | | PK part | The type's `number_prefix` |
| fy | smallint | N | | PK part; CHECK 0–99 | Last two digits of the fiscal-year start of `voucher_date` |
| last_seq | integer | N | 0 | CHECK ≥ 0 | Raised under `SELECT … FOR UPDATE` in the create transaction; a rollback leaves no gap |
| updated_at | timestamptz | N | now() | | |

**cash_counts** (cash and balance counts of payment accounts; Part 4b, M13.02)

| Column | Type | Null | Default | Key / check | Notes |
|---|---|---|---|---|---|
| id | uuid | N | uuidv7() | PK | Client UUID from the form |
| business_id | uuid | N | | FK businesses | INDEX (business_id, account_id, counted_at) |
| account_id | uuid | N | | FK accounts (a payment account) | |
| count_date | date | N | | | Today in Asia/Dhaka (BR-M13.02-08) |
| counted_at | timestamptz | N | now() | | Server time of the save |
| book_balance | numeric(14,2) | N | | | Computed by the server under the account row lock (FR-M13.02-10); may be negative |
| counted_amount | numeric(14,2) | N | | CHECK 0–999,999,999,999.99 | |
| difference | numeric(14,2) | — | | GENERATED ALWAYS AS (counted_amount − book_balance) STORED | |
| breakdown | jsonb | Y | | CHECK array | Notes and their counts; descriptive only |
| status | varchar(10) | N | | CHECK in ('matched','posted','recorded','reversed'); CHECK (status <> 'matched' OR difference = 0) | |
| reason | varchar(250) | Y | | CHECK (status NOT IN ('posted','reversed') OR reason IS NOT NULL) | |
| voucher_id | uuid | Y | | FK vouchers; CHECK ((status IN ('posted','reversed')) = (voucher_id IS NOT NULL)) | The `cash_count` voucher |
| counted_by | uuid | N | | FK users | |
| [S] | | | | | |

Synced read-only as entity `cash_count`.

#### H. AI

**ai_requests**

| Column | Type | Null | Default | Key / check | Notes |
|---|---|---|---|---|---|
| id | uuid | N | uuidv7() | PK | |
| business_id | uuid | N | | FK businesses | |
| user_id | uuid | N | | FK users | |
| client_request_id | uuid | N | | UNIQUE (user_id, client_request_id) | Double taps and retries make one call (Part 5b, FR-M36.01-03) |
| feature | varchar(20) | N | 'entry_draft' | | M36.02 |
| input_mode | varchar(6) | N | | CHECK in ('text','voice') | A voice recording is at most `ai.max_audio_seconds` (30 s) and 1 MB, the same limit for M36.01 and M36.02 (check 5 of BR-M36.01-01) [PROPOSED, OI-153] |
| input_text_masked | text | Y | | | After masking (M36.01) |
| transcript_masked | text | Y | | | Voice audio itself is not stored [PROPOSED] |
| provider, model, prompt_version | varchar(60) | Y | | | NULL when a call refused by a limit reaches no provider |
| prompt_version_id | uuid | Y | | FK ai_prompt_versions | Part 5b, BR-M36.01-06 |
| canary | boolean | N | false | | Part 5b, BR-M36.01-06 |
| stt_provider | varchar(60) | Y | | | Part 5b, BR-M36.01-12 |
| stt_latency_ms | integer | Y | | | Part 5b, BR-M36.01-12 |
| draft | jsonb | Y | | | AI proposal (D-10) |
| draft_kind | varchar(30) | Y | | CHECK in ('sale','purchase','expense','collection','income','supplier_payment') | The R1 draft types of M36.02; `income` and `supplier_payment` are used only if OI-151 approves them (Part 5b) |
| draft_fields | varchar(40)[] | Y | | | Paths of the fields the draft filled from the words (state `ok` or `matched`, BR-M36.02-03), written when M36.02 stores the resolved draft |
| edited_fields | varchar(40)[] | N | '{}' | CHECK (result_status <> 'confirmed_unchanged' OR cardinality(edited_fields) = 0); CHECK (result_status <> 'confirmed_edited' OR cardinality(edited_fields) > 0) | |
| resolved_fields | varchar(40)[] | N | '{}' | | The draft's open questions the user answered, and the `check`s accepted unchanged (BR-M36.02-10). Field paths are stored without line numbers (`lines.qty`, `payments.amount`, `party_id`) |
| result_status | varchar(20) | N | | CHECK in ('drafted','confirmed_unchanged','confirmed_edited','discarded','failed','blocked_limit') | M36.08 metric |
| discard_reason | varchar(20) | Y | | CHECK in ('wrong_kind','wrong_amount','wrong_quantity','wrong_party','wrong_item','wrong_date','not_understood','changed_mind','other','superseded','timeout','consent_withdrawn','module_off'); CHECK (discard_reason IS NULL OR result_status = 'discarded') | The first nine are the user's optional one-tap reason; the last four are set by M36.02 when it closes a draft itself; `timeout` is cleared when a late voucher reopens the link (FR-M36.02-23) |
| discarded_at | timestamptz | Y | | CHECK ((result_status = 'discarded') = (discarded_at IS NOT NULL)) | |
| parent_request_id | uuid | Y | | FK ai_requests | A request re-sent from an edited transcript ("এই লেখা থেকে আবার", M36.02) |
| voucher_id | uuid | Y | | FK vouchers | Set on confirm |
| tokens_in, tokens_out | integer | Y | | | |
| audio_seconds | numeric(8,2) | Y | | | |
| cost_usd | numeric(12,6) | Y | | | Provider cost |
| latency_ms | integer | Y | | | |
| masked_counts | jsonb | N | '{}' | CHECK object | Counts only, e.g. `{"input": {"person": 2, "mobile": 1}, "output": {}, "dropped_keys": 0}` (Part 5b, BR-M36.01-02) |
| refunded | boolean | N | false | | Refunds of M36.07 (Part 5b) |
| error_code | varchar(40) | Y | | CHECK in ('provider_down','timeout','provider_error','invalid_output','stt_empty','stt_failed','masking_failed','not_understood','unsupported_type','business_limit','user_day_limit','platform_budget'); CHECK (result_status NOT IN ('failed','blocked_limit') OR error_code IS NOT NULL) | `not_understood` and `unsupported_type` are the model's answers for words that describe no entry or a kind M36.02 does not draft (Part 5b, BR-M36.01-12, FR-M36.02-25) |
| created_at, confirmed_at | timestamptz | | | | Kept 90 days [PROPOSED; BLOCKED-G2] |

INDEX (business_id, created_at), (user_id, created_at), (feature, created_at, result_status); partial INDEX (created_at) WHERE result_status = 'drafted': the per-user day count fallback (M36.07), a user's draft history (M36.02), quality measures (M36.08) and the hourly job that closes old drafts (FR-M36.02-22) (Part 5b). R1 has no activity drafts (OI-151), so the table has no link to activities. Retention: the `ai_logs` policy of BR-M26.06-02 also clears `ai_review_items.note` and `eval_suggestion` and sets `pending` review items of the cleared requests to `expired`; the rows themselves stay as long as the business's records, because `vouchers.ai_request_id` refers to them (Part 5b, FR-M36.08-08).

**ai_usage_monthly**: `business_id`, `month date` (first of month) CHECK (month = date_trunc('month', month)), `requests integer NOT NULL DEFAULT 0`, `requests_failed integer NOT NULL DEFAULT 0`, `requests_blocked integer NOT NULL DEFAULT 0`, `tokens_in bigint NOT NULL DEFAULT 0`, `tokens_out bigint NOT NULL DEFAULT 0`, `audio_seconds numeric(12,2) NOT NULL DEFAULT 0`, `cost_usd numeric(14,6) NOT NULL DEFAULT 0` (the sum of per-call costs at 6 decimals without rounding), `limit_requests integer NOT NULL DEFAULT 0`, `warned_80_at timestamptz NULL`, `warned_100_at timestamptz NULL`, `updated_at timestamptz NOT NULL DEFAULT now()`; CHECK every count ≥ 0; PK (business_id, month). Incremented atomically before each AI call. The counters `requests_failed` to `audio_seconds`, the two warning times, `updated_at`, the NOT NULL defaults and the CHECKs are from Part 5b (M36.07).

**ai_prompt_versions** (Part 5b, M36.01)

| Column | Type | Null | Default | Key / check | Notes |
|---|---|---|---|---|---|
| id | uuid | N | uuidv7() | PK | |
| feature_key | varchar(20) | N | | | `entry_draft` in R1 |
| version | integer | N | | CHECK > 0; UNIQUE (feature_key, version) | From the template file name |
| label | varchar(40) | N | | | e.g. `entry_draft@3` |
| provider_key | varchar(40) | N | | | Adapter key (BR-M36.01-07) |
| model | varchar(60) | N | | | Model name of the adapter |
| template_path | varchar(200) | N | | | Path in the repository, e.g. `prompts/entry_draft/v3.md` |
| template_hash | char(64) | N | | | SHA-256 of the file at deploy |
| output_schema | jsonb | N | '{}' | CHECK object | Defined per draft kind by M36.02 |
| tools | varchar(40)[] | N | '{}' | Each in the tool catalogue (BR-M36.01-08) | |
| params | jsonb | N | '{}' | CHECK object | Temperature, maximum output tokens; never secrets |
| status | varchar(10) | N | 'draft' | CHECK in ('draft','active','canary','retired') | Status flow in M36.01 item 6 |
| canary_percent | smallint | N | 0 | CHECK 0–50; CHECK ((status = 'canary') = (canary_percent > 0)) | |
| eval_score | numeric(5,2) | Y | | CHECK 0–100 | M36.08 |
| eval_passed, eval_total | integer | Y | | CHECK 0 ≤ eval_passed ≤ eval_total | |
| eval_file_hash | char(64) | Y | | | Hash of the evaluation file used |
| eval_run_at | timestamptz | Y | | | |
| activated_by | uuid | Y | | FK users | Platform admin |
| activated_at, retired_at | timestamptz | Y | | | |
| created_at, updated_at | timestamptz | N | now() | | [S] without `created_by` (deploy) |

UNIQUE (feature_key, provider_key) WHERE status = 'active'; UNIQUE (feature_key, provider_key) WHERE status = 'canary'. Rows are never deleted.

**ai_limit_overrides** (set only by platform admins; Part 5b, M36.07)

| Column | Type | Null | Default | Key / check | Notes |
|---|---|---|---|---|---|
| id | uuid | N | uuidv7() | PK | |
| business_id | uuid | N | | FK businesses | |
| monthly_requests | integer | N | | CHECK 0–100000 | 0 blocks AI for the business |
| valid_from | date | N | | CHECK first day of a month | |
| valid_until | date | Y | | CHECK last day of a month and ≥ valid_from | NULL = open-ended |
| reason | varchar(250) | N | | | |
| set_by | uuid | N | | FK users | Super admin |
| set_at | timestamptz | N | now() | | |
| revoked_at | timestamptz | Y | | | |
| revoked_by | uuid | Y | | FK users | |
| revoke_reason | varchar(250) | Y | | CHECK ((revoked_at IS NULL) = (revoke_reason IS NULL)) | |

UNIQUE (business_id) WHERE revoked_at IS NULL. INDEX (business_id, valid_from). Never deleted, except with a closed business's purge.

**ai_review_items** (Part 5b, M36.08)

| Column | Type | Null | Default | Key / check | Notes |
|---|---|---|---|---|---|
| id | uuid | N | uuidv7() | PK | |
| ai_request_id | uuid | N | | FK ai_requests; UNIQUE | |
| business_id | uuid | N | | FK businesses | For purge with the business; never shown by name |
| sample_week | date | N | | CHECK a Monday | |
| sample_reason | varchar(10) | N | | CHECK in ('discarded','edited','unchanged','failed') | Stratum (BR-M36.08-04) |
| status | varchar(10) | N | 'pending' | CHECK in ('pending','reviewed','skipped','expired') | |
| verdict | varchar(25) | Y | | CHECK in ('correct','model_error','transcription_error','number_parse_error','name_match_error','masking_gap','unclear_input','user_changed_mind'); CHECK (status <> 'reviewed' OR verdict IS NOT NULL) | |
| error_fields | varchar(40)[] | Y | | | |
| note | varchar(500) | Y | | | Masked on save; cleared at 90 days |
| eval_suggestion | varchar(1000) | Y | | | Masked on save; cleared at 90 days |
| reviewed_by | uuid | Y | | FK users | |
| reviewed_at | timestamptz | Y | | | |
| created_at, updated_at | timestamptz | N | now() | | |

INDEX (status, sample_week).

#### I. Notification

**notification_templates**: `id`, `key varchar(80)`, `channel` (sms, push, in_app), `locale` (bn, en), `version integer`, `title varchar(80) NULL` (required for channel `in_app`; Part 3a, M22.03), `body text`, `max_segments smallint` (SMS), `variables jsonb NOT NULL DEFAULT '{}'` CHECK object (keys are variable names, each value `{ "max_length": n, "truncatable": bool, "order": n, "lock_safe": bool }`, `lock_safe` default false; Part 2b, BR-M22.01-03; Part 3a, M22.03), `active boolean`, [S]. UNIQUE (key, channel, locale, version). Publish checks (M22.03): a push template stays within 120 characters when rendered with the longest allowed values; an in-app body within 500 characters, except `security.breach_notice` and `security.breach_owner_parties` (2,000); an OTP template with `{hash}` fits 1 segment (Part 6a, FR-NTF-07, -08, -17).

**notifications**

| Column | Type | Null | Default | Key / check | Notes |
|---|---|---|---|---|---|
| id | uuid | N | uuidv7() | PK | |
| user_id | uuid | Y | | FK users; CHECK (user_id IS NOT NULL OR recipient_hash IS NOT NULL) | INDEX (user_id, status, created_at). NULL for an SMS to a number without an account (invite, guardian OTP; M22.01) |
| recipient_hash | char(64) | Y | | | The recipient number's hash, for an SMS without a user (Part 2b, M22.01) |
| recipient_last4 | char(4) | Y | | | Part 2b, M22.01 |
| business_id | uuid | Y | | FK businesses | |
| ntf_id | varchar(10) | N | | | NTF ID; `TEST` for template tests (Part 3a, M22.02) |
| group_key | varchar(10) | Y | | CHECK in ('reminders','stock','team','system','security') | Part 3a, M22.02 |
| subject_type | varchar(20) | Y | | | Part 3a, M22.02 |
| subject_id | uuid | Y | | | Part 3a, M22.02 |
| route | varchar(200) | Y | | | Screen opened by a tap (Part 3a, M22.02) |
| channel | varchar(6) | N | | CHECK in ('sms','push','in_app'); CHECK (channel <> 'sms' OR (encoding IS NOT NULL AND traffic_class IS NOT NULL)) | |
| template_key | varchar(80) | N | | | |
| locale | char(2) | N | | | |
| payload | jsonb | N | '{}' | CHECK object | Template variables |
| body_rendered | text | Y | | | |
| status | varchar(10) | N | 'queued' | CHECK in ('queued','sent','delivered','failed','read','cancelled') | `cancelled`: an OTP superseded before sending (Part 2b, M22.01) |
| provider | varchar(20) | Y | | | Part 2b, M22.01 |
| provider_ref | varchar(80) | Y | | | |
| encoding | varchar(5) | Y | | CHECK in ('gsm7','ucs2') | Part 2b, M22.01 |
| traffic_class | varchar(15) | Y | | CHECK in ('otp','transactional') | Part 2b, M22.01 |
| segments | smallint | Y | | | SMS cost basis |
| cost_bdt | numeric(10,4) | Y | | | SMS cost (Part 2b, M22.01) |
| failure_reason | varchar(40) | Y | | | Part 2b, M22.01 |
| attempt_count | smallint | N | 0 | | |
| dedupe_key | varchar(120) | Y | | UNIQUE | Format `{ntf}:{dedupe_subject}:{user_id}:{channel}`, so that each recipient is reminded (BR-M22.02-03; Part 3a). For an SMS to a number without a user, the user part is `m` + the first 16 hex characters of `recipient_hash` [PROPOSED] (Part 6a, NTF-01, NTF-02) |
| pinned | boolean | N | false | | A pinned in-app notification stays on top of PG-A65 and as a banner on PG-A13 until `read_at` is set (Part 5b, FR-M26.08-09) |
| scheduled_for, sent_at, read_at | timestamptz | Y | | | |
| created_at | timestamptz | N | now() | | Kept 1 year [PROPOSED] |

**notification_preferences**: `user_id`, `business_id` NULL, `group_key` (reminders, stock, team, system), `channel`, `enabled boolean`; UNIQUE NULLS NOT DISTINCT (user_id, business_id, group_key, channel). Group `security` (OTP, login alerts) cannot be switched off.

#### J. Sync and platform operation

**sync_batches**: `id` (= client `batch_id`) PK, `device_id`, `user_id`, `received_at`, `ops_total`, `applied`, `replayed`, `flagged`, `rejected`, `server_errors integer NOT NULL DEFAULT 0` (Part 3a, M25.02), `app_build`.

**sync_op_results**: `op_id` PK, `batch_id` FK, `business_id`, `entity`, `record_id`, `status`, `error_code`, `flags text[] NOT NULL DEFAULT '{}'`, `response jsonb NULL` (the result object as first returned), `is_final boolean NOT NULL` (only final results are replayed exactly; Part 3a, FR-M25.03-01, -11), `merged_fields text[] NULL`, `conflict jsonb NULL` (the conflicts and clean fields returned with `VERSION_CONFLICT`; mobile numbers by their last 4 digits only), `noop boolean NOT NULL DEFAULT false` (Part 4a, FR-M25.04-10, -19), `created_at`. Kept 30 days. [PROPOSED]

**sync_changes**: `seq bigint GENERATED ALWAYS AS IDENTITY` PK, `business_id`, `module_key`, `entity varchar(30)`, `record_id uuid`, `action` (upsert, delete), `changed_at`, `txid xid8 NOT NULL DEFAULT pg_current_xact_id()`. INDEX (business_id, seq); INDEX (business_id, txid, seq). Written in the same transaction as the change; the pull cursor is opaque and encodes (`txid`, `seq`), so no change is skipped by late commits (BR-M25.05-02).

**idempotency_keys**: `key uuid` PK, `user_id`, `business_id`, `request_hash char(64)`, `response jsonb`, `status_code smallint`, `expires_at` (24 hours).

**app_versions**: `platform` PK, `min_supported_build`, `min_push_build integer NOT NULL` (ops are accepted from builds ≥ this; Part 2b, M25.07), `latest_build`, `message_bn`, `message_en`, `store_url`, `updated_by`, `updated_at`. CHECK (min_push_build <= min_supported_build AND min_supported_build <= latest_build) (Part 2b, M25.07).

**platform_settings**: `key varchar(80)` PK, `value jsonb`, `updated_by`, `updated_at`. Holds limits such as OTP per hour, file size and default AI limit; every change is audited. The consolidated register of every key of Parts 2a to 6 is Part 6b §10.17.

**job_runs** (system log of scheduled jobs; Part 2b, M13.11, M26.01, M26.06)

| Column | Type | Null | Default | Key / check | Notes |
|---|---|---|---|---|---|
| id | uuid | N | uuidv7() | PK | |
| job_key | varchar(60) | N | | | e.g. `ledger_integrity`, `retention.otp`, `key_rotation` |
| business_id | uuid | Y | | FK businesses | NULL for platform-wide runs |
| started_at | timestamptz | N | now() | | |
| finished_at | timestamptz | Y | | | |
| status | varchar(10) | N | 'running' | CHECK in ('running','succeeded','partial','failed','skipped') | |
| rows_checked | bigint | Y | | CHECK ≥ 0 | |
| rows_affected | bigint | Y | | CHECK ≥ 0 | |
| problems | jsonb | N | '{}' | CHECK object | e.g. `{"unbalanced_entries": ["…e17"]}` |
| error | varchar(500) | Y | | | No personal data |

INDEX (job_key, started_at DESC). Kept 2 years (BR-M26.06-02).

**system_alerts** (Part 5b, M26.03)

| Column | Type | Null | Default | Key / check | Notes |
|---|---|---|---|---|---|
| id | uuid | N | uuidv7() | PK | |
| rule_key | varchar(60) | N | | | BR-M26.03-02, e.g. `queue.oldest_age` |
| scope_key | varchar(120) | N | 'platform' | | e.g. `queue:default`, `user:…a5`, `build:120`; never a name |
| severity | varchar(10) | N | | CHECK in ('warning','critical') | |
| status | varchar(14) | N | 'firing' | CHECK in ('firing','acknowledged','resolved') | |
| value | numeric(18,4) | N | | | Last measured value |
| threshold | numeric(18,4) | N | | | |
| unit | varchar(10) | N | | CHECK in ('pct','ms','s','count','days','usd') | |
| context | jsonb | N | '{}' | CHECK object | Labels only (queue, route, build); no amounts, no personal data |
| first_seen_at, last_seen_at | timestamptz | N | now() | | |
| occurrences | integer | N | 1 | CHECK ≥ 1 | |
| last_notified_at | timestamptz | Y | | | |
| notify_count | smallint | N | 0 | | |
| acknowledged_by | uuid | Y | | FK users | |
| acknowledged_at | timestamptz | Y | | | |
| ack_note | varchar(500) | Y | | | |
| silenced_until | timestamptz | Y | | | |
| silenced_by | uuid | Y | | FK users | |
| silence_reason | varchar(500) | Y | | | |
| resolved_at | timestamptz | Y | | | |
| resolved_by | uuid | Y | | FK users | NULL = resolved automatically |
| resolution_note | varchar(500) | Y | | | |
| version | integer | N | 1 | | FR-ID-05 |
| created_at, updated_at | timestamptz | N | now() | | |

UNIQUE (rule_key, scope_key) WHERE status <> 'resolved'. INDEX (status, severity, last_seen_at DESC). Kept 1 year (`retention.system_alerts_days`). The link to an incident is `breach_incidents.system_alert_id` (UNIQUE).

**restore_tests** (Part 5b, M26.02)

| Column | Type | Null | Default | Key / check | Notes |
|---|---|---|---|---|---|
| id | uuid | N | uuidv7() | PK | |
| kind | varchar(20) | N | | CHECK in ('monthly_auto','dr_drill','incident_restore','file_restore') | |
| environment | varchar(12) | N | | CHECK in ('isolated','staging','production') | |
| backup_label | varchar(100) | N | | | As the backup tool reports it |
| restore_point | timestamptz | N | | | |
| started_at | timestamptz | N | now() | | |
| data_ready_at | timestamptz | Y | | CHECK ≥ started_at | |
| service_ready_at | timestamptz | Y | | CHECK ≥ data_ready_at | RTO = `service_ready_at − started_at` |
| finished_at | timestamptz | Y | | | |
| status | varchar(10) | N | 'running' | CHECK in ('running','passed','failed') | |
| wal_age_at_point_s | integer | Y | | CHECK ≥ 0 | RPO measured |
| checks | jsonb | N | '{}' | CHECK object | Keys = the checks of BR-M26.02-06; each `{ "result": "pass" \| "fail" \| "not_run", "note": "…" }`; no amount fields |
| notes | varchar(2000) | Y | | | |
| breach_incident_id | uuid | Y | | FK breach_incidents | For `incident_restore` |
| system_alert_id | uuid | Y | | FK system_alerts | |
| recorded_by | uuid | Y | | FK users | NULL for the monthly job |
| signed_off_by | uuid | Y | | FK users | Super admin |
| signed_off_at | timestamptz | Y | | CHECK (signed_off_at IS NULL OR status = 'passed') | |
| destroyed_at | timestamptz | Y | | | Isolated environment destroyed (FR-M26.02-10) |
| [S] | | | | | |

INDEX (kind, started_at DESC). Kept 6 years [ASSUMPTION — OI-20].

**report_location_stats** (platform figures by area for the admin report; Part 5a, M23.04)

| Column | Type | Null | Default | Key / check | Notes |
|---|---|---|---|---|---|
| id | bigint | N | identity | PK | |
| period_kind | varchar(10) | N | | CHECK in ('month','season','crop_year') | |
| period_key | varchar(16) | N | | | `2026-12`, `2026-kharif2`, `2026` |
| location_id | uuid | N | | FK locations | The current location after `replaced_by_id` (FR-M23.04-05) |
| location_type | varchar(20) | N | | CHECK as `locations.type` | Copied for filtering |
| business_type_key | varchar(40) | N | | FK business_types | |
| metric | varchar(60) | N | | | Core metric or a module's `location_metrics[]` key (BR-M23.04-02) |
| dimension | varchar(80) | N | '' | | `crop:<catalog item id>`, `crop:<id>\|season:<key>`, or empty |
| value | numeric(18,4) | N | | CHECK ≥ 0 | Count, area in শতাংশ, or kg |
| business_count | integer | N | | CHECK ≥ 0 | Distinct contributing businesses; drives suppression (FR-M23.04-06) |
| computed_at | timestamptz | N | | | Time of the rebuild |

UNIQUE (period_kind, period_key, location_id, business_type_key, metric, dimension); INDEX (period_kind, period_key, location_type, metric). Only the job `report:location-stats` writes it; only the admin API reads it.

**Phone-only tables** (the app's local database per business; never synced as tables): `upload_queue` (M25.02), `form_drafts` (`id`, `entity`, `type_key`, `fields_version`, `payload`, `created_at`; M31.07), `pull_state` (`cursor`, `state`, `history_from`; M25.05), and the outbox columns `attempts`, `next_try_at`, `server_error_count`, `last_error_code`, `trace_id` (M25.02) (Part 3a). The outbox `state` adds `conflict` and `resolved`, and ops add `base_values` and `resolves_op_id` (Part 4a, FR-M25.04-02, -06, -07). `sync_conflicts` holds one row per op in state `conflict`: `op_id` (PK; FK outbox), `business_id` (wiped with the business, M25.06), `entity`, `record_id`, `kind` CHECK in ('fields','deleted','closed','already_corrected') (FR-M25.04-07), `server_record`, `conflicts`, `reason` (`merged_invalid` when set), `choices` (per field `mine` or `theirs`, or the outcome), `created_at` (starts the reminder clock), `reminded_at` (last NTF-16) (Part 4a, M25.04). The local inbox cache (M22.02, FR-M22.02-11) adds `origin` (`server`, `device`); device-raised items are never sent to the server and are wiped with the business [PROPOSED] (Part 6a, FR-NTF-20).

**Database roles and session settings**

| Role | Rights | Source |
|---|---|---|
| `app` | SELECT and INSERT only (no UPDATE, DELETE or TRUNCATE) on `ledger_entries`, `ledger_lines`, `stock_movements` [PROPOSED], `consents`, `audit_logs` and `breach_incident_events` | Part 2b; Part 5b change 6; Part 6b row 1 (FR-M13.11-02, FR-M26.04-02, FR-AUD-02, SEC-68) |
| `maintenance` | DELETE on business tables, used only by the closed-business purge after confirmation | Part 2b (FR-M26.06-05) |
| `migrator` | DDL; deploy migrations only | Part 2b |
| `reporting` | SELECT only on platform aggregate views; RLS bypassed only for those views; never used by request code [PROPOSED name and rights] | Part 2b; Part 5b; Part 6b row 2 (FR-M02.04-05, Part 6 §9.9) |
| `backup` | Replication and backup rights only; credentials not on the application servers [PROPOSED] | Part 2b; Part 5b; Part 6b row 3 (FR-M26.02-03, Part 6 §9.9) |

Every authenticated transaction sets `app.user_id` as well as `app.business_id` (Part 6b row 5; SEC-58, SEC-59). `memberships`, `business_invites` and `party_links` have one extra row-level security policy each, keyed on `app.user_id` (and, for `business_invites` and `party_links`, the user's verified `mobile_hash`), read through views with only the columns the user-level endpoints need [PROPOSED] (Part 6b row 4; SEC-59, SEC-161).

#### K. Compliance and support

**audit_logs**: `id bigint GENERATED ALWAYS AS IDENTITY`, `created_at timestamptz`, `business_id` NULL, `actor_type`, `actor_user_id`, `device_id`, `ip inet`, `event varchar(80)`, `subject_type`, `subject_id`, `changes jsonb`, `request_id`. Partitioned by month [PROPOSED]. INSERT-only (FR-AUD-02).

**data_exports**: `id`, `user_id`, `business_id` NULL, `scope` (personal, business, audit_log; `audit_log` is M02.05's own route, Part 2a), `status` (queued, running, ready, expired, failed, cancelled), `format varchar(5) NOT NULL DEFAULT 'full'` CHECK in ('xlsx','full','csv') (`csv` is the M02.05 audit export), `include_attachments boolean NOT NULL DEFAULT false`, `language char(2) NOT NULL DEFAULT 'bn'` CHECK in ('bn','en'), `channel varchar(4) NULL` CHECK in ('app','web'), `requested_device_id uuid NULL` FK user_devices, `file_key`, `requested_at`, `started_at timestamptz NULL`, `as_of timestamptz NULL`, `ready_at`, `expires_at` (7 days [PROPOSED]), `download_count`, `file_size_bytes bigint NULL` CHECK ≥ 0, `file_parts smallint NOT NULL DEFAULT 1` CHECK 1–100, `sha256 char(64) NULL`, `modules_excluded text[] NOT NULL DEFAULT '{}'`, `checks jsonb NOT NULL DEFAULT '{}'` CHECK object (check key → `ok` or `mismatch`; no amounts), `error_code varchar(40) NULL`, `cancelled_at timestamptz NULL`, `expired_reason varchar(20) NULL` CHECK in ('time','downloads_used','user_cancelled','account_deleted','owner_lost','breach_response','admin'). CHECK (include_attachments = false OR (format = 'full' AND scope = 'business')). UNIQUE NULLS NOT DISTINCT (user_id, scope, business_id) WHERE status IN ('queued','running'). (M26.07, M02.05)

**deletion_requests**: `id`, `user_id`, `channel` (app, web), `status` (requested, cancelled, completed), `reason varchar(20) NULL` CHECK in ('not_useful','privacy','other_app','other') (Part 2a, M01.05), `requested_at`, `effective_at` (requested + 30 days [PROPOSED]), `completed_at`, `cancelled_at`.

**retention_holds** (Part 2b, M26.06)

| Column | Type | Null | Default | Key / check | Notes |
|---|---|---|---|---|---|
| id | uuid | N | uuidv7() | PK | |
| subject_type | varchar(10) | N | | CHECK in ('user','business') | |
| subject_id | uuid | N | | | User or business ID |
| status | varchar(10) | N | 'active' | CHECK in ('active','released') | |
| reason | varchar(500) | N | | | |
| review_on | date | N | | | |
| placed_by | uuid | N | | FK users | Platform admin |
| placed_at | timestamptz | N | now() | | |
| released_by | uuid | Y | | FK users | |
| released_at | timestamptz | Y | | | |
| release_reason | varchar(500) | Y | | | |

UNIQUE (subject_type, subject_id) WHERE status = 'active'.

**breach_incidents**: `id`, `reference_no varchar(12) NOT NULL UNIQUE` (BR-26-… format, BR-M26.08-03), `detected_at`, `detection_source varchar(12) NOT NULL` CHECK in ('alert','support','devops','user_report','processor','other'), `system_alert_id uuid NULL UNIQUE` FK system_alerts, `started_at timestamptz NULL` CHECK (started_at ≤ detected_at), `summary text`, `affected_scope text`, `severity` (low, medium, high, critical; NULL until triage), `exposure varchar(10) NULL` CHECK in ('possible','confirmed'), `data_categories text[] NOT NULL DEFAULT '{}'` CHECK (data_categories <@ ARRAY['secrets','sensitive_personal','personal','business_confidential']), `systems text[] NOT NULL DEFAULT '{}'` CHECK (⊆ 'database','object_storage','logs','backups','admin_panel','api','app','processor'), `estimated_subjects integer NULL` CHECK ≥ 0, `report_needed boolean NULL`, `notify_needed boolean NULL`, `decision_reason varchar(2000) NULL`, `lawyer_reviewed_at timestamptz NULL`, `lawyer_reference varchar(200) NULL`, `status` (open, contained, reported, closed), `report_due_at timestamptz NULL`, `reported_to_authority_at`, `authority_ref varchar(100) NULL`, `report_file_key varchar(200) NULL`, `notice_vars jsonb NOT NULL DEFAULT '{}'` CHECK object (the eight notice texts of M26.08 item 2; text only), `notice_channels text[] NOT NULL DEFAULT '{}'`, `notice_approved_by uuid NULL` FK users, `notice_approved_at timestamptz NULL`, `users_notified_at`, `handled_by`, `root_cause text NULL`, `actions_taken text NULL`, `lessons text NULL`, `outcome varchar(20) NULL` CHECK in ('breach','not_a_breach','no_report_needed'), `closed_at timestamptz NULL`, `closed_by uuid NULL` FK users, `log_hold_from timestamptz NULL`, `log_hold_until timestamptz NULL`, `version integer NOT NULL DEFAULT 1`, [S]. CHECKs: (status <> 'closed' OR all of outcome, root_cause, actions_taken, lessons NOT NULL); (status <> 'reported' OR reported_to_authority_at NOT NULL); (outcome IS DISTINCT FROM 'no_report_needed' OR lawyer_reviewed_at NOT NULL); (lawyer_reviewed_at IS NULL OR lawyer_reference IS NOT NULL). Admin only (M26.08).

**breach_incident_events** (append-only; Part 5b, M26.08)

| Column | Type | Null | Default | Key / check | Notes |
|---|---|---|---|---|---|
| id | bigint | N | GENERATED ALWAYS AS IDENTITY | PK | |
| breach_incident_id | uuid | N | | FK breach_incidents | INDEX (breach_incident_id, id) |
| event_type | varchar(30) | N | | CHECK in ('opened','updated','severity_set','hold_placed','action_taken','subjects_added','decision_recorded','notice_approved','notice_sent','report_generated','reported','closed','reopened','note') | |
| body | varchar(4000) | N | | | Masked by the `Masker` |
| actor_type | varchar(10) | N | | CHECK in ('admin','system') | |
| actor_user_id | uuid | Y | | FK users | |
| created_at | timestamptz | N | now() | | |

INSERT and SELECT only for the `app` role (§5.3 J, database roles). Kept with its incident.

**breach_incident_subjects** (Part 5b, M26.08)

| Column | Type | Null | Default | Key / check | Notes |
|---|---|---|---|---|---|
| id | uuid | N | uuidv7() | PK | |
| breach_incident_id | uuid | N | | FK breach_incidents | |
| subject_type | varchar(10) | N | | CHECK in ('user','business','party') | |
| subject_id | uuid | N | | | User, business or party ID |
| business_id | uuid | Y | | FK businesses | Required for `party` (whose Owner is told) |
| data_categories | text[] | N | '{}' | CHECK ⊆ the four categories | |
| notice_status | varchar(16) | N | 'pending' | CHECK in ('pending','sent','failed','not_contactable','not_required') | |
| channels_sent | text[] | N | '{}' | | `in_app`, `push`, `sms`, `guardian_sms`, `owner_in_app` |
| attempt_count | smallint | N | 0 | | |
| notified_at | timestamptz | Y | | | |
| created_at | timestamptz | N | now() | | |

UNIQUE (breach_incident_id, subject_type, subject_id). CHECK (subject_type <> 'party' OR business_id IS NOT NULL). Kept with its incident.

**feedback**: `id`, `user_id` (NULL after account deletion, BR-M01.07-08), `business_id`, `screen_key varchar(60)`, `module_key varchar(60) NULL`, `category` CHECK in ('bug','idea','question','article_vote'), `message varchar(1000)` (NULL only for votes), `rating smallint` CHECK 1–5 NULL, `help_article_id uuid NULL` FK help_articles, `helpful boolean NULL`, `status` CHECK in ('new','seen','answered','closed') (NULL for article votes), `callback_requested boolean NOT NULL DEFAULT false`, `diagnostics jsonb NOT NULL DEFAULT '{}'` CHECK object (keys of BR-M01.07-05 only; a log, D-10), `device_time timestamptz NULL`, `reply_text varchar(1000) NULL`, `replied_by uuid NULL` FK users, `replied_at timestamptz NULL`, `internal_note varchar(1000) NULL`, `assigned_to uuid NULL` FK users, `app_build`, [V], [S]. CHECK ((category = 'article_vote') = (help_article_id IS NOT NULL AND helpful IS NOT NULL)); CHECK ((category = 'article_vote') = (message IS NULL)); CHECK ((category = 'article_vote') = (status IS NULL)); CHECK (status <> 'answered' OR reply_text IS NOT NULL). UNIQUE (user_id, help_article_id) WHERE category = 'article_vote'. INDEX (status, created_at), INDEX (user_id, created_at), INDEX (module_key, created_at). Article votes are one row per user and article (FR-M01.07-12). The columns and constraints beyond `id`, `user_id`, `business_id`, `screen_key`, `message`, `rating`, `app_build` and [S] are from Part 5a (M01.07).

**help_articles**: `id`, `key` UNIQUE (locked once `first_published_at` is set), `kind varchar(10) NOT NULL DEFAULT 'article'` CHECK in ('article','tour_step'), `module_key varchar(60) NULL` FK modules, `screen_key`, `tour_key varchar(40) NULL`, `anchor_key varchar(60) NULL`, `title_bn`, `title_en`, `body_bn`, `body_en`, `video_url`, `video_seconds smallint NULL` CHECK 5–600, `min_app_build integer NULL` CHECK ≥ 1, `sort`, `published boolean`, `first_published_at timestamptz NULL`, [V], [S]. CHECK (kind <> 'tour_step' OR (tour_key IS NOT NULL AND anchor_key IS NOT NULL)); CHECK (video_url IS NULL OR (kind = 'article' AND video_seconds IS NOT NULL)); UNIQUE (tour_key, anchor_key) WHERE kind = 'tour_step'; INDEX (screen_key) WHERE published. Pages, modules, tours and videos (Part 5a, M01.07).

### 5.4 Relationships

| From | To | Cardinality | Rule |
|---|---|---|---|
| users | memberships | 1 : N | A user can belong to many businesses |
| businesses | memberships | 1 : N | Exactly one active membership has the Owner role |
| roles | role_permissions | 1 : N | |
| businesses | business_modules | 1 : N | One row per module |
| modules | module_dependencies | 1 : N | |
| business_types | business_type_modules | 1 : N | |
| entity_types | field_definitions | 1 : N | Matched by (entity, type_key) |
| locations | locations | 1 : N | Tree by `parent_id` |
| businesses | parties, assets, items, operations, activities, schedules, vouchers, documents, accounts, stock_locations, lots | 1 : N | Every row carries `business_id` |
| parties | party_roles | 1 : N | |
| assets | operations | 1 : N | A plot has many crop cycles |
| operations | activities | 1 : N | |
| schedules | schedule_occurrences | 1 : N | |
| schedule_occurrences | activities | 1 : 0..1 | The activity that completed it |
| items | items | 1 : N | Crop → varieties |
| items | lots | 1 : N | |
| vouchers | voucher_lines | 1 : N | At least one line |
| vouchers | ledger_entries | 1 : 1..2 | Original, plus reversal if reversed |
| ledger_entries | ledger_lines | 1 : N | At least two lines, balanced |
| voucher_lines | stock_movements | 1 : 0..N | Stock lines create movements |
| activities | stock_movements | 1 : 0..N | Input use |
| accounts, parties, assets, operations, branches | ledger_lines | 1 : N | Dimensions |
| any owner | attachments, documents | 1 : N | Polymorphic, checked by service |
| ai_requests | vouchers | 0..1 : 0..1 | Confirmed draft |
| ai_prompt_versions | ai_requests | 1 : N | Prompt version used by a call (M36.01) |
| ai_requests | ai_review_items | 1 : 0..1 | Quality review of a call (M36.08) |
| businesses | ai_limit_overrides | 1 : N | Monthly AI limit of a business (M36.07) |
| ai_requests | ai_requests | 0..1 : N | Request re-sent from an edited transcript (`parent_request_id`, M36.02) |
| vouchers | schedule_occurrences | 0..1 : 0..1 | The voucher that paid a `lease_due` or `loan_due` occurrence (`done_voucher_id`, UNIQUE); reversing it reopens the occurrence (Part 4b, FR-M13.03-10, FR-M13.05-12) |
| parties | parties | 0..1 : N | A merged party points to its survivor (`merged_into_id`); late sync ops are re-mapped through it (Part 4a, FR-M10.01-11) |
| voucher_lines | lots | 0..1 : 0..N | The in-line that made a lot (`lots.source_line_id`) (Part 4a, M09.03) |
| businesses | vouchers | 1 : N | The other business of an `inter_business` voucher (`counterpart_business_id`); the two vouchers of a pair share `pair_id`, which is not a foreign key (Part 4b, FR-M13.09-07, -10, -12) |
| vouchers | vouchers | 0..1 : N | Original voucher of a return, a correction or an interest `income` (`ref_voucher_id`) |
| voucher_lines | voucher_lines | 0..1 : N | Original line of a return line (`ref_line_id`) (Part 4a, FR-M11.03-01; Part 4b, M12.03) |
| activities | vouchers | 1 : 0..N | Linked vouchers of an activity (`vouchers.activity_id`) (Part 3a, M41.02) |
| lots, stock_locations | voucher_lines | 1 : N | Target lot of a lot split (`to_lot_id`) and target store of a transfer (`to_stock_location_id`) (Part 3a, M09.02; Part 4a, FR-M08.02-10) |
| items | voucher_lines | 1 : N | The seed item that receives kept seed (`seed_item_id`, FR-M08.05-08) |
| items | items | 0..1 : N | The crop a seed item is kept from (`seed_of_item_id`, FR-M08.05-08) |
| accounts | voucher_lines | 1 : N | The account a charge was paid from (`paid_from_account_id`, FR-M13.12-10) |
| ledger_entries | ledger_entries | 0..1 : 0..1 | Reversal entry of an original (`reverses_entry_id`, UNIQUE) (Part 2b, FR-M13.11-13) |
| parties, accounts | party_balances | 1 : N | One row per party and party account (Part 3b, M07.01) |
| parties | party_merges | 1 : 0..1 (source), 1 : N (target) | `source_party_id` is UNIQUE; `entry_id` is the merge ledger entry (Part 4a, M10.01) |
| parties, users | party_links | 1 : N | Link requests and links of a party to a platform user (Part 4a, M10.03) |
| vouchers | voucher_reversal_requests | 1 : N | At most one `pending` request per voucher (Part 4b, M13.12) |
| accounts | cash_counts | 1 : N | Counts of a payment account; a posted count has its `cash_count` voucher (`voucher_id`) (Part 4b, M13.02) |
| businesses | document_sequences | 1 : N | One row per prefix and fiscal year (Part 4b, M13.12) |
| operations, items, stock_movements, ledger_entries | cost_adjustments | 1 : N | Cycle, item, refilling movement and ledger entry of a true-up or revaluation (Part 3a, M13.07) |
| crop_task_templates | crop_task_template_lines | 1 : N | Lines of a task list (Part 3b, M06.04) |
| crop_task_template_lines | schedules | 0..1 : N | The list line a task was made from (`template_line_id`) (Part 3b, FR-M06.04-04) |
| operations | crop_task_templates | 0..1 : N | The cycle a business list was saved from (`from_operation_id`) |
| users | account_security_requests | 1 : N | Part 2a, M01.06 |
| attachments | users | 0..1 : 0..1 | Profile photo (`photo_attachment_id`, Part 2a, M01.03) |
| locations | location_imports | 0..1 : N | Scope of an import (`scope_location_id`, Part 2a, M03.05) |
| breach_incidents | breach_incident_events, breach_incident_subjects | 1 : N | Part 5b, M26.08 |
| system_alerts | breach_incidents | 0..1 : 0..1 | The alert an incident was opened from (`system_alert_id`, UNIQUE) (Part 5b, M26.08) |
| breach_incidents, system_alerts | restore_tests | 0..1 : N | Part 5b, M26.02 |
| help_articles | feedback | 0..1 : N | Article votes (`help_article_id`) (Part 5a, FR-M01.07-12) |
| locations, business_types | report_location_stats | 1 : N | Part 5a, M23.04 |

```mermaid
erDiagram
    USERS ||--o{ MEMBERSHIPS : "joins"
    BUSINESSES ||--o{ MEMBERSHIPS : "has"
    ROLES ||--o{ MEMBERSHIPS : "grants"
    ROLES ||--o{ ROLE_PERMISSIONS : "lists"
    BUSINESSES ||--o{ BUSINESS_MODULES : "enables"
    MODULES ||--o{ BUSINESS_MODULES : "used by"
    BUSINESS_TYPES ||--o{ BUSINESSES : "types"
    LOCATIONS ||--o{ BUSINESSES : "locates"
    BUSINESSES ||--o{ BRANCHES : "has"
    BUSINESSES ||--o{ PARTIES : "deals with"
    PARTIES ||--o{ PARTY_ROLES : "plays"
    BUSINESSES ||--o{ ASSETS : "owns"
    ASSETS ||--o{ OPERATIONS : "hosts"
    ITEMS ||--o{ OPERATIONS : "grown in"
    OPERATIONS ||--o{ ACTIVITIES : "logs"
    SCHEDULES ||--o{ SCHEDULE_OCCURRENCES : "creates"
    SCHEDULE_OCCURRENCES |o--o| ACTIVITIES : "done by"
    ITEMS ||--o{ LOTS : "batched as"
    BUSINESSES ||--o{ VOUCHERS : "records"
    VOUCHERS ||--|{ VOUCHER_LINES : "contains"
    VOUCHERS ||--|{ LEDGER_ENTRIES : "posts"
    LEDGER_ENTRIES ||--|{ LEDGER_LINES : "contains"
    ACCOUNTS ||--o{ LEDGER_LINES : "account"
    PARTIES ||--o{ LEDGER_LINES : "party dim"
    ASSETS ||--o{ LEDGER_LINES : "asset dim"
    OPERATIONS ||--o{ LEDGER_LINES : "operation dim"
    BRANCHES ||--o{ LEDGER_LINES : "branch dim"
    VOUCHER_LINES ||--o{ STOCK_MOVEMENTS : "moves"
    ACTIVITIES ||--o{ STOCK_MOVEMENTS : "consumes"
    ITEMS ||--o{ STOCK_MOVEMENTS : "item"
    LOTS ||--o{ STOCK_MOVEMENTS : "lot"
    STOCK_LOCATIONS ||--o{ STOCK_MOVEMENTS : "store"
    ENTITY_TYPES ||--o{ FIELD_DEFINITIONS : "defines"
    AI_REQUESTS |o--o| VOUCHERS : "confirmed as"
    VOUCHERS |o--o| SCHEDULE_OCCURRENCES : "pays"
    ACTIVITIES |o--o{ VOUCHERS : "links"
    VOUCHERS |o--o{ VOUCHERS : "corrects or returns"
    BUSINESSES |o--o{ VOUCHERS : "counterpart of"
    VOUCHER_LINES |o--o{ LOTS : "creates"
    PARTIES |o--o{ PARTIES : "merged into"
    PARTIES ||--o| PARTY_MERGES : "merged by"
    PARTIES ||--o{ PARTY_LINKS : "linked by"
    PARTIES ||--o{ PARTY_BALANCES : "balance of"
    ACCOUNTS ||--o{ PARTY_BALANCES : "balance on"
    VOUCHERS ||--o{ VOUCHER_REVERSAL_REQUESTS : "reversal asked"
    ACCOUNTS ||--o{ CASH_COUNTS : "counted"
    OPERATIONS ||--o{ COST_ADJUSTMENTS : "trued up"
    CROP_TASK_TEMPLATES ||--|{ CROP_TASK_TEMPLATE_LINES : "lists"
    CROP_TASK_TEMPLATE_LINES |o--o{ SCHEDULES : "makes"
    AI_PROMPT_VERSIONS |o--o{ AI_REQUESTS : "used by"
    AI_REQUESTS ||--o| AI_REVIEW_ITEMS : "reviewed in"
    BUSINESSES ||--o{ AI_LIMIT_OVERRIDES : "AI limit"
```

The diagram shows the business-significant tables and relations only; the table above lists more. The complete list of foreign keys is the "FK" marks in §5.3, which include simple references the table above leaves out (for example `items.base_unit_id`, `consents.policy_document_id`).

### 5.5 Entity types (seed)

#### Asset, operation, schedule and document types

| Entity | type_key | BN | EN | Module | Statuses and transitions |
|---|---|---|---|---|---|
| asset | `land` | জমি | Land plot | `agri.farm` | active ⇄ archived |
| asset | `machine` | যন্ত্র | Machine | `agri.labor` | active ⇄ archived |
| asset | `store` | গুদাম ঘর | Store building | `core.inventory` | active ⇄ archived |
| operation | `crop_cycle` | ফসলের চক্র | Crop cycle | `agri.crop_cycle` | planned → active → harvesting → completed; planned, active or harvesting → abandoned; completed → active (Owner only, reopen) [PROPOSED] |
| operation | `borrowing` | নেওয়া ঋণ | Loan taken (prefix LN) | `core.ledger` | active ⇄ settled (system only) [PROPOSED] |
| operation | `dadan_taken` | নেওয়া দাদন | দাদন taken (prefix DN) | `core.ledger` | active ⇄ settled (system only) [PROPOSED] |
| operation | `lending` | দেওয়া ঋণ বা দাদন | Loan or দাদন given (prefix LD) | `core.ledger` | active ⇄ settled (system only) [PROPOSED] |
| schedule | `crop_task` | ফসলের কাজ | Crop task | `agri.crop_cycle` | active → paused → active; active → completed or cancelled |
| schedule | `reminder` | রিমাইন্ডার | Reminder | `core.operation` | same |
| schedule | `lease_due` | লিজের টাকা | Lease payment due | `agri.farm` | same |
| schedule | `loan_due` | ঋণের কিস্তি | Loan instalment due | `core.ledger` | same [PROPOSED] |
| document | `land_deed` | দলিল | Land deed | `core.document` | active ⇄ archived |
| document | `khatian` | খতিয়ান | Record of rights | `core.document` | same |
| document | `porcha` | পর্চা | Porcha | `core.document` | same |
| document | `mutation` | নামজারি | Mutation | `core.document` | same |
| document | `land_tax_receipt` | খাজনার রসিদ (দাখিলা) | Land tax receipt | `core.document` | same |
| document | `lease_agreement` | লিজ চুক্তি | Lease agreement | `core.document` | same |
| document | `borga_agreement` | বর্গা চুক্তি | Sharecropping agreement | `core.document` | same |
| document | `trade_license` | ট্রেড লাইসেন্স | Trade licence | `core.document` | same |
| document | `other` | অন্যান্য | Other | `core.document` | same |

Document types are [PROPOSED]; none is marked sensitive in R1.

#### Activity types

| type_key | BN | EN | Default unit for `qty` |
|---|---|---|---|
| `land_preparation` | জমি তৈরি (চাষ, মই) | Land preparation | — |
| `seedbed` | বীজতলা | Seedbed | area |
| `sowing` | বপন | Sowing | area |
| `transplanting` | রোপণ | Transplanting | area |
| `irrigation` | সেচ | Irrigation | hour |
| `fertilizer` | সার দেওয়া | Fertilizer application | — (inputs via stock) |
| `pesticide` | বালাইনাশক দেওয়া | Pesticide application | — (inputs via stock) |
| `weeding` | নিড়ানি | Weeding | — |
| `labour_attendance` | শ্রমিকের হাজিরা | Labour attendance | day |
| `machine_use` | যন্ত্র ব্যবহার | Machine use | hour |
| `other` | অন্যান্য কাজ | Other work | — |

All activity types: statuses done → cancelled; a cancelled activity is not restored but entered again (M41.02). Cancelling an activity that consumed stock reverses its input-use voucher in the same transaction. [PROPOSED]

Each activity type has the rules key `plannable` (boolean; whether the type counts as unplanned and can be expected by a task, M06.04): true for `land_preparation`, `seedbed`, `sowing`, `transplanting`, `irrigation`, `fertilizer`, `pesticide`, `weeding`, `other`; false for `labour_attendance`, `machine_use`. The `inputs` key of each type (the input section of the activity form) is in the list "Further `entity_types.rules` keys by entity" under `entity_types` in §5.3 B (Part 4a, M06.03; OI-92).

#### Voucher types

| type_key | BN | EN | Prefix | Module | Sub-module | Party | Line kinds |
|---|---|---|---|---|---|---|---|
| `sale` | বিক্রি | Sale | SL | `core.sales` | M12.01 | Required if anything is due | item, charge, payment |
| `collection` | টাকা পেলাম | Money received | CL | `core.sales` | M12.02 | Required | payment |
| `sale_return` | বিক্রি ফেরত | Sales return | SR | `core.sales` | M12.03 | As original; `ref_voucher_id` required (a `posted` sale) | item (each with `ref_line_id`), payment |
| `purchase` | কেনা | Purchase | PU | `core.purchase` | M11.01 | Required if anything is due | item, account, charge, payment; `account` lines only for a fixed asset (subtype `fixed_asset`, with `asset_id`) (FR-M11.01-07) |
| `supplier_payment` | টাকা দিলাম | Money paid | SP | `core.purchase` | M11.02 | Required | payment; may include a set-off line on 1100 of the same party (M13.12; FR-M11.02-06) |
| `purchase_return` | কেনা ফেরত | Purchase return | PR | `core.purchase` | M11.03 | As original | item, payment |
| `expense` | খরচ | Expense | EX | `core.ledger` | M13.03; in MS2 only as vouchers linked to `machine_use` (M07.04) | Optional | account, payment |
| `income` | আয় | Income | IN | `core.ledger` | M13.03; in MS2 only as vouchers linked to `machine_use` (M07.04) | Optional | account, payment |
| `transfer` | টাকা স্থানান্তর | Transfer | TR | `core.ledger` | M13.08 | — | account (to, 1), payment (from, 1), charge (0–1) (FR-M13.08-13) |
| `cash_count` | ক্যাশ মেলানো | Cash count | CA | `core.ledger` | M13.02 | — | account, payment (OI-117) |
| `opening_balance` | শুরুর হিসাব | Opening balance | OB | `core.ledger` | M13.08 (money lines, MS3), M10.01, M09.01 (item lines) | Per line | account, item |
| `loan_received` | ঋণ বা দাদন নিলাম | Loan or দাদন received | LR | `core.ledger` | M13.05 | Required (lender) | payment, charge (the charge is paid from the loan's account, FR-M13.05-03) [PROPOSED-G4] |
| `loan_repayment` | ঋণ শোধ | Loan repayment | LP | `core.ledger` | M13.05 | Required | payment, charge |
| `loan_given` | ঋণ বা দাদন দিলাম | Loan or দাদন given | LG | `core.ledger` | M13.05 | Required (borrower) | payment |
| `loan_recovery` | ঋণ ফেরত পেলাম | Loan recovered | LC | `core.ledger` | M13.05 | Required | payment, charge (a cost the business pays to receive the money, 5220) |
| `owner_contribution` | মালিক টাকা দিলেন | Owner put in money | OC | `core.ledger` | M13.09 | — | payment |
| `owner_drawing` | মালিক টাকা নিলেন | Owner took money | OD | `core.ledger` | M13.09 | — | payment |
| `inter_business` | নিজের অন্য ব্যবসার সাথে লেনদেন | Inter-business transfer | IB | `core.ledger` | M13.09 | — (counterpart business in `vouchers.counterpart_business_id`, pair in `vouchers.pair_id`) | payment |
| `wage_bill` | মজুরির হিসাব | Wage bill | WB | `agri.labor` | M07.02 | Per line (worker) | account |
| `wage_payment` | মজুরি দিলাম | Wage payment | WP | `agri.labor` | M07.02, M07.03 | Required (worker) | payment; may add one set-off `payment` line on 1110 with the worker's party (M13.12) |
| `wage_advance` | মজুরির অগ্রিম | Wage advance | WA | `agri.labor` | M07.03 | Required (worker) | payment |
| `advance_return` | অগ্রিম ফেরত | Advance returned | AR | `agri.labor` | M07.03 | Required (worker) | payment |
| `stock_adjustment` | মজুদ সমন্বয় | Stock adjustment | SA | `core.inventory` | M09.02 | — | item |
| `input_use` | উপকরণ ব্যবহার | Input use | IU | `agri.crop_cycle` | M06.03 | — | item (created from an activity) |
| `harvest` | ফসল তোলা | Harvest | HV | `agri.harvest` | M08.01, M08.02 | — | item |
| `crop_other_use` | ফসলের অন্য ব্যবহার | Other use of crop | OU | `agri.harvest` | M08.05 | Landlord if share | item |

The posting rule for each type (debit and credit accounts with examples) is specified with its feature in Parts 3 and 4; each part from 3b to 5b lists the rules it adds under "Postings introduced in this part" (for example `sale.v1`, `collection.v1` and `sale_return.v1` in Part 4b, M12.01 to M12.03). The other `entity_types.rules` keys of each type (line kinds, party rule, set-off accounts, `ai_draftable` and the rest) are the registry of BR-M13.12-01 (Part 4b); see §5.3 B. Machine hire paid or earned uses `expense` or `income` with the machine as `asset_id` (M07.04); their posting rules `expense.v1` and `income.v1` are built in MS2 and reused by M13.03. `wage_payment` posts by rule `wage_payment.v2`, which adds the set-off line on 1110 (M07.03). `opening_balance` belongs to `core.ledger`; its item lines are entered through M09.01 with `core.inventory` keys, its money lines through M13.08 (MS3) with `core.ledger` keys. Interest received on a loan is a linked `income` voucher on 4090 with `ref_voucher_id` = the `loan_recovery` (FR-M13.05-07).

#### Field definitions (seed)

`req` = required. All rows have `business_id = NULL`.

| Entity | type_key | field_key | Label BN | Label EN | data_type | rules | Module | Sort |
|---|---|---|---|---|---|---|---|---|
| asset | land | `area_value` | জমির পরিমাণ | Area | number | req; min 0.0001; max 100000; decimals 4 | agri.farm | 10 |
| asset | land | `area_unit` | একক | Unit | unit | req; dimension area | agri.farm | 20 |
| asset | land | `area_dec` | শতাংশে | In decimals | number | system (server computes from value × factor) | agri.farm | 30 |
| asset | land | `area_factor` | মাপের হার | Factor used | number | system; decimals 6 (the factor used for `area_dec`, FR-M04.03-03) | agri.farm | 35 |
| asset | land | `share_pct` | মালিকের ভাগ (%) | Landlord share (%) | number | min 0; max 100; decimals 2; visible_if ownership = borga; req when visible | agri.farm | 40 |
| asset | land | `share_applies_to` | কিসের ভাগ | Share of | select | options: main_only শুধু মূল ফসল, main_and_by_products মূল ফসল ও খড়সহ অন্যান্য; visible_if ownership = borga; req when visible; default main_only | agri.farm | 45 |
| asset | land | `landlord_pays` | মালিক যে খরচ দেন | Costs the landlord bears | multi_select | options: seed বীজ, fertilizer সার, pesticide বালাইনাশক, irrigation সেচ, tilling চাষ, other অন্যান্য; visible_if ownership = borga | agri.farm | 46 |
| asset | land | `lease_from` | লিজ শুরু | Lease from | date | visible_if ownership = lease | agri.farm | 50 |
| asset | land | `lease_to` | লিজ শেষ | Lease to | date | visible_if ownership = lease; ≥ lease_from | agri.farm | 60 |
| asset | land | `rent_timing` | কখন দিতে হয় | Paid | select | options: advance মেয়াদের শুরুতে, in_arrears মেয়াদের শেষে; visible_if ownership = lease; req when visible; default advance (Part 3b, M05.03) | agri.farm | 65 |
| asset | land | `terms_note` | অন্য শর্ত | Other terms | text | max_length 250; visible_if ownership in lease, borga | agri.farm | 66 |
| asset | land | `land_class` | জমির ধরন | Land level | select | options: high উঁচু, medium_high মাঝারি উঁচু, medium_low মাঝারি নিচু, low নিচু | agri.farm | 70 |
| asset | land | `soil_type` | মাটির ধরন | Soil | select | options: loam দোআঁশ, clay এঁটেল, sandy বেলে, clay_loam এঁটেল দোআঁশ, sandy_loam বেলে দোআঁশ, silt পলি | agri.farm | 80 |
| asset | land | `irrigation_source` | সেচের উৎস | Irrigation source | select | options: dtw গভীর নলকূপ, stw অগভীর নলকূপ, surface নদী বা খাল, pond পুকুর, rain বৃষ্টিনির্ভর, other অন্যান্য | agri.farm | 90 |
| asset | land | `mouza` | মৌজা | Mouza | text | max_length 80 | agri.farm | 100 |
| asset | land | `dag_no` | দাগ নম্বর | Plot (dag) no. | text | max_length 40 | agri.farm | 110 |
| asset | land | `khatian_no` | খতিয়ান নম্বর | Khatian no. | text | max_length 40 | agri.farm | 120 |
| asset | land | `papers_absent` | কাগজ নেই | Paper not available | multi_select | options: document types; system (M05.04) | agri.farm | 200 |
| asset | machine | `machine_kind` | যন্ত্রের ধরন | Machine type | select | req; options: power_tiller পাওয়ার টিলার, tractor ট্রাক্টর, pump সেচ পাম্প, sprayer স্প্রে মেশিন, thresher মাড়াই যন্ত্র, harvester কম্বাইন হারভেস্টার, other অন্যান্য | agri.labor | 10 |
| asset | machine | `brand` | ব্র্যান্ড | Brand | text | max_length 60 | agri.labor | 20 |
| asset | machine | `model` | মডেল | Model | text | max_length 60 | agri.labor | 30 |
| asset | machine | `horsepower` | হর্সপাওয়ার | Horsepower | number | min 0; max 1000; decimals 1 | agri.labor | 40 |
| asset | machine | `rents_out` | ভাড়া দেওয়া হয় | Rented out to others | bool | — | agri.labor | 50 |
| operation | crop_cycle | `season` | মৌসুম | Season | select | req; options from §5.6 seasons | agri.crop_cycle | 10 |
| operation | crop_cycle | `sowing_method` | বপনের ধরন | Planting method | select | options: direct সরাসরি বপন, transplant চারা রোপণ | agri.crop_cycle | 20 |
| operation | crop_cycle | `seed_source` | বীজের উৎস | Seed source | select | options: own নিজের, bought কেনা, govt সরকারি | agri.crop_cycle | 30 |
| operation | crop_cycle | `area_used_value` | চাষের জমি | Area cultivated | number | min 0.0001; decimals 4; default = plot area | agri.crop_cycle | 40 |
| operation | crop_cycle | `area_used_unit` | একক | Unit | unit | dimension area | agri.crop_cycle | 50 |
| operation | crop_cycle | `area_used_dec` | শতাংশে | In decimals | number | system | agri.crop_cycle | 60 |
| operation | crop_cycle | `crop_year` | ফসল বছর | Crop year | number | system | agri.crop_cycle | 70 |
| operation | crop_cycle | `share_pct` | মালিকের ভাগ (%) | Landlord's share (%) | number | min 0; max 100; decimals 2; visible_if party_id filled; req when visible; default = the plot's `share_pct` | agri.crop_cycle | 80 |
| operation | crop_cycle | `share_applies_to` | কিসের ভাগ | Share of | select | options as on the plot; shown with the cycle's `share_pct`; default = the plot's value (M05.03) | agri.farm | 90 |
| activity | land_preparation | `method` | কীভাবে | Method | select | options: tiller টিলার, tractor ট্রাক্টর, plough লাঙল, ladder মই | agri.crop_cycle | 10 |
| activity | land_preparation | `passes` | কয়বার | Passes | integer | min 1; max 10 | agri.crop_cycle | 20 |
| activity | irrigation | `method` | সেচের পদ্ধতি | Method | select | options: own_pump নিজের পাম্প, bought_water পানি কেনা, canal খাল, rain বৃষ্টি | agri.crop_cycle | 10 |
| activity | fertilizer | `method` | প্রয়োগ | Method | select | options: broadcast ছিটিয়ে, side_dress গোড়ায়, spray স্প্রে | agri.crop_cycle | 10 |
| activity | pesticide | `target_problem` | কোন সমস্যার জন্য | Target pest or disease | text | max_length 80 | agri.crop_cycle | 10 |
| activity | labour_attendance | `work` | কী কাজ | Work done | text | max_length 80 | agri.labor | 10 |
| activity | labour_attendance | `pay_basis` | মজুরির ধরন | Pay basis | select | req; options: day দিন হিসাবে, contract চুক্তিতে; default day | agri.labor | 20 |
| activity | labour_attendance | `day_portion` | পুরো বা অর্ধেক দিন | Full or half day | select | options: full পুরো দিন, half অর্ধেক দিন; visible_if pay_basis = day | agri.labor | 30 |
| activity | labour_attendance | `headcount` | কয়জন | People | integer | min 1; max 50; default 1 | agri.labor | 40 |
| activity | machine_use | `use_kind` | কীভাবে ব্যবহার | How used | select | req; options: own_use নিজের কাজে, hire_in ভাড়া করা যন্ত্র, hire_out অন্যকে ভাড়া | agri.labor | 2 |
| activity | machine_use | `work_kind` | কাজের ধরন | Kind of work | select | req; options: tilling চাষ, irrigation সেচ, threshing মাড়াই, harvesting ফসল কাটা, spraying স্প্রে, carrying মাল বহন, other অন্যান্য | agri.labor | 5 |
| activity | machine_use | `work` | কী কাজ | Work done | text | max_length 80 | agri.labor | 10 |
| activity | other | `title` | কাজের নাম | Work name | text | req; max_length 80 | agri.crop_cycle | 10 |
| item | * (input) | `brand` | ব্র্যান্ড | Brand | text | max_length 60 | core.master | 10 |
| item | * (input) | `pack_size` | প্যাকেটের মাপ | Pack size | text | max_length 30 | core.master | 20 |
| item | crop | `seasons` | কোন মৌসুমে হয় | Seasons grown | multi_select | options `rabi`, `kharif1`, `kharif2` (Part 2a, M04.01) | core.master | 10 |
| item | crop_variety | `seasons` | কোন মৌসুমে হয় | Seasons grown | multi_select | options `rabi`, `kharif1`, `kharif2` (Part 2a, M04.01) | core.master | 10 |
| item | crop_variety | `duration_days` | জীবনকাল (দিন) | Days to harvest | integer | min 20; max 400 (Part 2a, M04.01) | core.master | 20 |
| party | * | `trade_name` | প্রতিষ্ঠানের নাম | Trade name | text | max_length 100 | core.party | 10 |
| party | * | `market_name` | হাট বা বাজার | Market | text | max_length 80 | core.party | 20 |
| voucher | sale | `market_name` | কোন হাটে | Market | text | max_length 80 | core.sales | 10 |
| voucher | purchase | `supplier_memo_no` | দোকানের মেমো নম্বর | Supplier memo no. | text | max_length 40; ai_fillable (Part 5b, BR-M36.02-14) | core.purchase | 10 |
| voucher | harvest | `grade` | মান | Grade | select | options: a ভালো, b মাঝারি, c নিম্ন; one value per harvest, in `vouchers.meta` (M08.01, OI-90) | agri.harvest | 10 |
| voucher | harvest | `moisture_pct` | আর্দ্রতা (%) | Moisture (%) | number | min 0; max 100; decimals 1; one value per harvest, in `vouchers.meta` (M08.01, OI-90) | agri.harvest | 20 |
| voucher | expense | `receipt_no` | রসিদ নম্বর | Receipt no. | text | max_length 40; ai_fillable (Part 4b, M13.03; Part 5b, BR-M36.02-14) | core.ledger | 10 |
| voucher | income | `receipt_no` | রসিদ নম্বর | Receipt no. | text | max_length 40; ai_fillable (Part 4b, M13.03; Part 5b, BR-M36.02-14) | core.ledger | 10 |
| business | farm | `document_language` | মেমোর ভাষা | Document language | select | req; options bn, en; default bn | core.business | 10 |
| business | farm | `reversal_needs_owner_approval` | বাতিলে মালিকের অনুমোদন | Reversal needs owner approval | bool | default false | core.business | 20 |
| business | farm | `low_stock_alert` | মজুদ কমলে জানাও | Low-stock alert | bool | default true | core.inventory | 30 |
| business | farm | `expiry_alert_days` | মেয়াদ শেষের কত দিন আগে জানাবে | Warn days before expiry | integer | min 0; max 180; default 30 (Part 4a, FR-M09.03-16) | core.inventory | 35 |
| business | farm | `crop_display_unit` | ফসল দেখানোর একক | Unit to show crops in | unit | dimension mass; default maund (Part 2a) | core.business | 40 |
| business | farm | `dues_summary_weekday` | সাপ্তাহিক পাওনা-দেনার খবর | Weekly dues summary | select | options 0 = Saturday … 6 = Friday; empty = off; default off (Part 4b, FR-M13.04-09) | core.ledger | 40 |
| business | farm | `area_display_unit` | জমি দেখানোর একক | Unit to show land in | unit | dimension area; default decimal (Part 2a) | core.business | 50 |
| business | farm | `farming_since` | কত সাল থেকে চাষ করছেন | Farming since | integer | min 1940; max 2100 (the service adds "not after the current year") | agri.farm | 100 |
| business | farm | `family_workers` | পরিবারের কয়জন খামারে কাজ করেন | Family members working on the farm | integer | min 0; max 50 | agri.farm | 110 |
| business | farm | `usual_market` | সাধারণত কোন হাটে বিক্রি করেন | Usual market | text | max_length 80 | agri.farm | 120 |
| business | farm | `farm_note` | খামার সম্পর্কে | About the farm | long_text | max_length 500 | agri.farm | 130 |
| business | farm | `memo_phone` | মেমোতে ফোন নম্বর | Phone on the memo | text [PROPOSED] | a valid Bangladesh mobile number (BR-TXT-04, `core.validation.mobile_invalid`); empty = no number printed (Part 4b, M12.04, which names the type "mobile") | core.sales | 140 |
| business | farm | `memo_footer` | মেমোর নিচের লেখা | Memo footer | text | max_length 120; default "কেনার জন্য ধন্যবাদ" (MSG-M12.04-06) (Part 4b, M12.04) | core.sales | 150 |
| business | farm | `memo_show_total_due` | মোট বাকি দেখান | Show total due | bool | default true (Part 4b, M12.04) | core.sales | 160 |

The monthly AI limit of a business is `ai_limit_overrides.monthly_requests` while an override is active, otherwise `ai.default_monthly_requests` (BR-M36.07-02); only a Super admin sets it (M36.07).

### 5.6 Master data and dropdown values

#### Business types

| key | BN | EN | Status | Default modules | Optional modules |
|---|---|---|---|---|---|
| `farm` | কৃষক / খামার | Farmer / Farm | active (R1) | agri.farm, agri.crop_cycle, agri.labor, agri.harvest, core.inventory, core.purchase, core.sales, core.asset, core.operation + all always-on modules | core.document, ai.assistant (pilot only) |
| `shop` | দোকান | Shop | coming_soon (R2) | — | — |
| `supplier` | সরবরাহকারী / পাইকার | Supplier / Wholesaler | coming_soon (R2) | — | — |
| `transport` | পরিবহন | Transport | coming_soon (R3) | — | — |

#### Units and conversions

| key | BN | EN | Dimension | Base | Platform conversion |
|---|---|---|---|---|---|
| `kg` | কেজি | kg | mass | yes | — |
| `gram` | গ্রাম | gram | mass | | 0.001 kg |
| `maund` | মণ | maund | mass | | 40 kg (business can change, M04 rule) |
| `quintal` | কুইন্টাল | quintal | mass | | 100 kg [PROPOSED] |
| `ton` | টন | tonne | mass | | 1,000 kg [PROPOSED] |
| `decimal` | শতাংশ | decimal | area | yes | — |
| `acre` | একর | acre | area | | 100 decimal |
| `hectare` | হেক্টর | hectare | area | | 247.105381 decimal [PROPOSED] |
| `sqft` | বর্গফুট | sq ft | area | | 0.002296 decimal (1 decimal = 435.6 sq ft) [PROPOSED] |
| `katha` | কাঠা | katha | area | | **none** — regional (OI-05) |
| `bigha` | বিঘা | bigha | area | | **none** — regional (OI-05) |
| `piece` | পিস | piece | count | yes | — |
| `hali` | হালি | hali | count | | 4 piece |
| `dozen` | ডজন | dozen | count | | 12 piece [PROPOSED] |
| `litre` | লিটার | litre | volume | yes | — |
| `ml` | মিলি | ml | volume | | 0.001 litre [PROPOSED] |
| `hour` | ঘণ্টা | hour | time | yes | — |
| `day` | দিন | day | labour | yes | — |
| `half_day` | আধা দিন | half day | labour | | 0.5 day [PROPOSED] |
| `bag` | বস্তা | bag | package | | **none** — per item (e.g. 50 kg for one item, 25 kg for another) |
| `packet` | প্যাকেট | packet | package | | **none** — per item [PROPOSED] |

Units marked [PROPOSED] are additions to the M04.03 list.

#### Seasons [PROPOSED]

| key | BN | EN | Usual months |
|---|---|---|---|
| `rabi` | রবি | Rabi | mid-October to mid-March |
| `kharif1` | খরিফ-১ | Kharif-1 | mid-March to mid-July |
| `kharif2` | খরিফ-২ | Kharif-2 | mid-July to mid-October |

#### Bangla months (revised calendar) [PROPOSED, OI-19]

| # | Month | Starts | Days |
|---|---|---|---|
| 1 | বৈশাখ | 14 April | 31 |
| 2 | জ্যৈষ্ঠ | 15 May | 31 |
| 3 | আষাঢ় | 15 June | 31 |
| 4 | শ্রাবণ | 16 July | 31 |
| 5 | ভাদ্র | 16 August | 31 |
| 6 | আশ্বিন | 16 September | 31 |
| 7 | কার্তিক | 17 October | 30 |
| 8 | অগ্রহায়ণ | 16 November | 30 |
| 9 | পৌষ | 16 December | 30 |
| 10 | মাঘ | 15 January | 30 |
| 11 | ফাল্গুন | 14 February | 29 (30 in a Gregorian leap year) |
| 12 | চৈত্র | 15 March (every year; a leap day falls inside ফাল্গুন) | 30 |

#### Crops and varieties (sample; full list OI-24)

| Crop (item_type `crop`) | Sample varieties (`crop_variety`) |
|---|---|
| ধান / Rice | ব্রি ধান ২৮, ব্রি ধান ২৯, ব্রি ধান ৪৯, বিনা ধান ৭, হাইব্রিড (অন্যান্য) |
| গম / Wheat | — |
| ভুট্টা / Maize | — |
| পাট / Jute | — |
| আলু / Potato | ডায়মন্ড, কার্ডিনাল, গ্রানোলা |
| সরিষা / Mustard | — |
| মসুর ডাল / Lentil | — |
| পেঁয়াজ / Onion | — |
| রসুন / Garlic | — |
| মরিচ / Chilli | — |
| টমেটো / Tomato | — |
| বেগুন / Brinjal | — |

Base unit for all crops: kg. Display unit default: মণ.

#### Product categories

| key | BN | EN | Restricted | Needs registration |
|---|---|---|---|---|
| `crop` | ফসল | Crops | no | no |
| `seed` | বীজ ও চারা | Seed and seedlings | no | yes (OI-25) |
| `fertilizer` | সার | Fertilizer | no (subsidised fertilizer flagged, AUD A-06) | yes |
| `pesticide` | বালাইনাশক | Pesticide | yes | yes |
| `fuel` | জ্বালানি | Fuel | no | no |
| `spare` | যন্ত্রাংশ | Spare parts | no | no |
| `packaging` | বস্তা ও প্যাকেট | Packaging | no | no |
| `other` | অন্যান্য | Other | no | no |

Sample input items: ইউরিয়া, টিএসপি, এমওপি (পটাশ), ডিএপি, জিপসাম, জিংক সালফেট, বোরন, ডিজেল. Registration numbers and maximum prices are left empty until a source is chosen (OI-25).

#### Party roles

| key | BN | EN | R1 |
|---|---|---|---|
| `customer` | ক্রেতা | Customer | yes |
| `supplier` | বিক্রেতা | Supplier | yes |
| `worker` | শ্রমিক | Worker | yes |
| `landlord` | জমির মালিক | Landlord | yes [PROPOSED, OI-22] |
| `lender` | ঋণদাতা / দাদনদাতা | Lender | yes [PROPOSED, OI-22] |
| `borrower` | ঋণগ্রহীতা | Borrower | yes [PROPOSED, OI-22] |
| `driver` | চালক | Driver | hidden until R3 |
| `guarantor` | জামিনদার | Guarantor | hidden until R3 |

#### Ownership types

| key | BN | EN | Applies to |
|---|---|---|---|
| `own` | নিজস্ব | Own | land, machine, store |
| `lease` | লিজ | Lease (cash rent) | land |
| `borga` | বর্গা | Sharecropping | land |
| `rented_in` | ভাড়ায় নেওয়া | Rented in | machine, store |

#### Chart of accounts template for "farm" [PROPOSED-G4]

`P` = payment account · `Cat` = shown as খাত · `Sys` = system · `Pty` = party required.

| Code | BN | EN | Type | Subtype | Flags |
|---|---|---|---|---|---|
| 1010 | নগদ টাকা | Cash | asset | cash | P, Sys |
| 1020 | ব্যাংক | Bank | asset | bank | P (owner adds each bank as a child, 1021…) |
| 1030 | বিকাশ | bKash | asset | mobile_wallet | P |
| 1031 | নগদ (Nagad) ওয়ালেট | Nagad wallet | asset | mobile_wallet | P |
| 1100 | পাওনা (ক্রেতার কাছে) | Receivable | asset | receivable | Sys, Pty |
| 1110 | শ্রমিকের অগ্রিম | Advance to workers | asset | advance | Sys, Pty |
| 1120 | দেওয়া ঋণ ও দাদন | Loans and দাদন given | asset | loan_given | Sys, Pty |
| 1200 | উপকরণ মজুদ | Input stock | asset | inventory | Sys |
| 1210 | ফসল মজুদ | Produce stock | asset | inventory | Sys |
| 1220 | অন্যান্য মজুদ | Other stock | asset | inventory | Sys |
| 1400 | যন্ত্রপাতি | Machinery | asset | fixed_asset | |
| 1410 | জমি (নিজস্ব) | Land (own) | asset | fixed_asset | Optional |
| 2010 | দেনা (বিক্রেতার কাছে) | Payable | liability | payable | Sys, Pty |
| 2020 | বাকি মজুরি | Wages payable | liability | payable | Sys, Pty |
| 2100 | নেওয়া ঋণ | Loans taken | liability | loan | Sys, Pty |
| 2110 | নেওয়া দাদন | দাদন received | liability | loan | Sys, Pty |
| 3010 | মালিকের মূলধন | Owner capital | equity | equity | Sys |
| 3020 | মালিকের উত্তোলন | Owner drawings | equity | drawings | Sys |
| 3030 | শুরুর হিসাবের সমন্বয় | Opening balance equity | equity | opening_equity | Sys |
| 3040 | নিজের অন্য ব্যবসার হিসাব | Inter-business account | equity | inter_business | Sys |
| 4010 | ফসল বিক্রি | Crop sales | income | income | Cat, Sys |
| 4020 | অন্যান্য বিক্রি | Other sales | income | income | Cat |
| 4030 | যন্ত্র ভাড়া আয় | Machine hire income | income | income | Cat |
| 4090 | অন্যান্য আয় | Other income | income | income | Cat |
| 4900 | বিক্রি ফেরত | Sales returns | income | contra_income | Sys |
| 5010 | বিক্রিত পণ্যের খরচ | Cost of goods sold | expense | cogs | Sys |
| 5100 | বীজ ও চারা | Seed and seedlings | expense | expense | Cat |
| 5110 | সার | Fertilizer | expense | expense | Cat |
| 5120 | বালাইনাশক | Pesticide | expense | expense | Cat |
| 5130 | সেচ | Irrigation | expense | expense | Cat |
| 5140 | মজুরি | Wages | expense | expense | Cat, Sys |
| 5150 | যন্ত্র ভাড়া | Machine hire | expense | expense | Cat |
| 5160 | জমি চাষ | Land tilling | expense | expense | Cat |
| 5170 | জমির লিজ | Land lease | expense | expense | Cat |
| 5175 | জমির মালিকের ভাগ | Landlord share | expense | expense | Sys |
| 5180 | জ্বালানি | Fuel | expense | expense | Cat |
| 5190 | মেরামত | Repairs | expense | expense | Cat |
| 5200 | পরিবহন | Transport | expense | expense | Cat |
| 5210 | ঋণের খরচ ও সুদ | Loan charges and interest | expense | expense | Cat |
| 5220 | ব্যাংক ও মোবাইল চার্জ | Bank and mobile charges | expense | expense | Cat, Sys |
| 5230 | নষ্ট ও ক্ষতি | Spoilage and loss | expense | expense | Sys |
| 5240 | দান | Donation | expense | expense | Sys |
| 5290 | অন্যান্য খরচ | Other expenses | expense | expense | Cat |
| 5900 | ফসলের খরচ মজুদে গেল | Crop cost moved to stock | expense | contra_expense | Sys |
| 5910 | মজুদ মেলানো | Stock count difference | expense | expense | Sys |
| 5920 | টাকা মেলানোর পার্থক্য | Cash count difference | expense | expense | Sys |

Account subtypes allowed: `cash`, `bank`, `mobile_wallet`, `receivable`, `advance`, `loan_given`, `inventory`, `fixed_asset`, `payable`, `loan`, `equity`, `drawings`, `opening_equity`, `inter_business`, `income`, `contra_income`, `cogs`, `expense`, `contra_expense`.

How the template supports the Plan §6 costing table (detailed posting in Parts 3–4, all [PROPOSED-G4]):

| Event | Debit | Credit |
|---|---|---|
| Buy inputs into stock | 1200 Input stock | 1010 Cash or 2010 Payable |
| Use inputs on a crop cycle | 5110 Fertilizer (or 5100, 5120), `operation_id` | 1200 Input stock |
| Wages for a crop cycle | 5140 Wages, `operation_id` | 2020 Wages payable |
| Harvest | 1210 Produce stock | 5900 Crop cost moved to stock, `operation_id` |
| Sell produce | 1010 Cash or 1100 Receivable; 2110 দাদন received (with the দাদন's `operation_id`) when the sale is set off against দাদন; 5010 COGS for each stocked line | 4010 Crop sales (4020 Other sales for `input`, `goods` and `service` items); the stock account of the item type: 1210 Produce stock for `crop` and `crop_variety`, 1200 Input stock for `input`, 1220 Other stock for `goods`. A `service` line has no stock and no COGS line (BR-M13.07-03; Part 4b, BR-M12.01-01, FR-M12.01-05) |
| Eat at home | 3020 Owner drawings | 1210 Produce stock |
| Keep as seed | 1200 Input stock (seed item) | 1210 Produce stock |
| Landlord's borga share | 5175 Landlord share, `operation_id` | 1210 Produce stock |
| Spoiled | 5230 Spoilage | 1210 Produce stock |

When a sale line takes stock from a harvest lot, its income and COGS lines carry that lot's `operation_id` and plot (M12.01). Crop-cycle profit = Σ (credit − debit) on all income and expense accounts (including 5010 and 5900) for lines with that `operation_id`. Example in Part 4 (M13.06).

### 5.7 Location data (M03)

| Step | Rule |
|---|---|
| Hierarchy | Division → District → (Upazila → Union → Ward → Village) or (Upazila → Pourashava → Ward → Mahalla) or (City Corporation → Ward → Mahalla). Metro thana ⇄ ward is many-to-many (`location_links`). |
| Source | Latest gazette and BBS lists, matched by geo code. BBS metro thana codes are mapped too (Plan §5). |
| Import | Admin uploads a CSV per level (columns: type, geo_code, parent_geo_code, name_bn, name_en, lat, lng, valid_from). The import shows a diff (new, renamed, moved, missing) before applying. Every applied change is audited. |
| Village list | Not yet sourced (Plan §5). The pilot upazila's villages are loaded first and checked by hand (OI-26). |
| User proposals | A user who cannot find a village creates a `proposed` location under a union or ward. It is usable at once, only in that user's businesses. An admin approves it (becomes `active`) or merges it into an existing village; merged references are re-pointed and the old row gets `status = merged`, `replaced_by_id` set. (M03.07) |
| Changes | New, renamed, moved and merged areas keep the old rows with `valid_to` and `replaced_by_id`, so old addresses and reports still resolve (M03.09). |
| Storage of addresses | Records keep the lowest known `location_id`; higher levels come from `path`. |

### 5.8 Data migration

| Item | Plan |
|---|---|
| Legacy system | None known. |
| Platform seed data | Locations, business types, modules, entity types, field definitions, units, categories, crop catalog, account template, role templates, notification templates, policy pages: loaded by versioned seeders. Re-running a seeder never duplicates rows. |
| A farmer's existing records | Entered through the opening-balance wizard (PG-A50, M13.08): cash and bank balances, party balances (পাবো, দেবো), stock on hand, loans and দাদন, all dated the day before the start date and posted against 3030 Opening balance equity. |
| Paper or Excel records of pilot users | Not supported in R1. Whether a bulk import is needed is OI-30. |
| MS2 data before MS3 features exist | Dev and test data only; no production data exists before the MS4 pilot. |

### 5.9 Data classification and retention

| Class | Examples | Storage rule | Retention |
|---|---|---|---|
| Public | Locations, crop catalog, units, policy pages | Plain | Indefinite |
| Business confidential | Vouchers, ledger, stock, activities, plots, reports | Plain; access by membership | At least 6 years after the transaction [ASSUMPTION — OI-20] |
| Personal | Names, addresses, profile photo, location, party details, feedback (a message may contain personal details) | Plain; minimum needed | While the account or business exists; anonymized on deletion except where kept by law; feedback `retention.feedback_days` (730 days [PROPOSED]) |
| Sensitive personal | Mobile numbers, guardian details, bank and wallet numbers, sensitive document numbers | Encrypted (D-7); masked in logs | As personal |
| Secrets | Password hashes, OTP hashes, tokens, TOTP secrets, encryption keys | Hashed or encrypted; keys in a secret manager | OTP 30 days; tokens until expiry |
| AI logs | Masked input and transcript, draft, cost | Masked before storage | 90 days [PROPOSED] |
| Operational logs | Audit log, sync results, notifications; application and job logs, request and access logs, error reports | As above; application, request and error logs are kept outside the database server [PROPOSED; location BLOCKED-G2] | Audit 6 years; sync results 30 days; notifications 1 year [PROPOSED]; application and job logs 30 days, request and access logs 90 days, error reports 90 days [PROPOSED] (BR-M26.03-04) |

Where data is hosted, and whether any of it may leave the country (object storage, push, SMS, error tracking, AI provider), is [BLOCKED-G2] (OI-03, M26.06).

---

## New open issues in this part

| OI | Question | Why it matters | Blocks | Options and recommendation | Decision owner | Needed before | Source |
|---|---|---|---|---|---|---|---|
| OI-01 | Who is the product owner, and who is the second super admin? | Single decision-maker; admin access must not depend on one person | §13, PG-D02 | Name two people | Product owner | MS0 | New |
| OI-02 | Approve the Plan v4 proposal package and this SRS's [PROPOSED] items | Most rules are proposals until approved | All | Approve as a package, then the approval register (Part 6c, Appendix A) item by item | Product owner | MS0 | Decision status |
| OI-03 | Where may data be hosted, and may any of it leave Bangladesh? | Hosting and every external service depend on it | Hosting, M26.06, M36 | Wait for LEG-04, LEG-12, LEG-14 | Lawyer, product owner | MS1 | G2 |
| OI-04 | Approve the costing rules: moving average in processing order, harvest cost moved to stock, own use as drawings, landlord share as expense, the farm chart of accounts | Every posting rule depends on it | M13.07, M06.03, M08, M12 | Use §5.6 as the draft for DISC-10 | Accountant | MS2 | G4, Plan Q10 |
| OI-05 | What are বিঘা and কাঠা in শতাংশ in the pilot area, and who maintains regional values? | Plot area and yield per area | M04.03, M05.02 | Admin sets per upazila; a business may override | Product owner | MS1 | New |
| OI-06 | Which Core modules may an owner switch off (M09, M11, M12, M33, M34, M41)? | Conflict between two module rules | M31.03 | Recommend: M33 and M41 locked while dependants are on; M09, M11, M12, M34 switchable | Product owner | MS1 | Conflict 4 |
| OI-07 | May descriptive measures (plot area, borga share, horsepower) live in JSONB with a generated column? | Plan rule 19 vs ARCH DDL | §5.3 assets | Recommend yes (D-6) | Product owner | MS1 | Conflict 5 |
| OI-08 | Approve the MS2 party subset (M07.01) and the MS2 voucher service with the first voucher types (Parts 3a, 3b) | MS2 wages and workers cannot work otherwise | MS2 plan | Recommend approve: nothing moves to MS1; `vouchers`, `voucher_lines` and the voucher service are built in MS2 with the first voucher types; M10 and the general voucher screens of M13.12 stay in MS3; no scope change | Product owner | MS1 | Conflicts 1, 2 |
| OI-09 | Build harvest lots (M08.02) in MS2? | MS2 harvests raise stock without lots (M08.01); only lots wait for M08.02 in MS3 | MS2 plan | Recommend: keep lots in MS3 (M08.01) | Product owner | MS2 | Conflict 3 |
| OI-10 | Is an iOS app needed, and when? | Not in sources | Platform | Recommend not in R1 | Product owner | MS0 | New |
| OI-11 | What does "multi-role and role switch" (M01.04) mean in R1? | Roles from all releases are listed | M01.04 | Recommend: R1 roles come from memberships; switching role = switching business; buyer and agent roles arrive with R2 | Product owner | MS1 | Conflict 6 |
| OI-12 | Login: password, PIN, or both? | M01.02 says "password/PIN" | M01.02, M25.06 | Recommend password for sign-in on a new device or web; 4–6 digit PIN to unlock the app on a known device | Product owner | MS1 | New |
| OI-13 | Who uses M23.04 location-wise report? | Audience missing | M23.04 | Recommend: platform admins (aggregated, no names) and businesses (their own sales by area) | Product owner | MS4 | Conflict 7 |
| OI-14 | Approve staff role templates Manager, Data entry, Viewer and the matrix in §2.3 | Not in sources | M02.03 | Approve or edit | Product owner | MS1 | New |
| OI-15 | Approve document number format `SL-26-K7Q2-0042` | Offline numbers must be final | M13.12, M12.04 | Approve | Product owner, accountant | MS1 | New |
| OI-16 | Approve quantity precision 3 decimals and rate precision 4 decimals | Not in sources | §5 | Approve | Accountant | MS1 | New |
| OI-17 | May any admin see a business's books (support cases)? | Privacy vs support | FR-M02.03-R05 | Recommend: no by default; only with the user's in-app permission for 24 hours | Product owner, lawyer | MS1 | New |
| OI-18 | Approve posting offline entries from a locked period on the day after the lock date | Plan says closed periods never change; offline entries must not be lost | BR-POST-08 | Approve | Accountant | MS3 | New |
| OI-19 | Show Bangla calendar dates, and which calendar? | Farmers often think in Bangla months | §3.0.8 | Recommend: revised Bangladesh calendar, second line only | Product owner | MS1 | M04.05 |
| OI-20 | How long must transactions, audit logs and personal data be kept? | Deletion and storage cost | §5.9, M26.06 | Design for 6 years until the lawyer confirms | Lawyer | MS1 | M26 rule, AUD A-02 [UNVERIFIED] |
| OI-21 | Are thermal receipt printers needed, and from which release? Scope: every document of the memo renderer (RPT-17, RPT-18, RPT-19) and the narrow layout of FR-M12.04-21 [PROPOSED] | Bangla on thermal printers may need image printing (AUD C-06); Plan §7 rule 11 and the OI-113 spike cover the narrow image on real 58 mm and 80 mm printers | M12.04 | Recommend: PDF and image share in R1, as M12.04 applies it; no direct printer driving in R1; thermal printing with R2 POS | Product owner | MS3 | New |
| OI-22 | Add party roles landlord, lender and borrower? | Lease, borga, loans and দাদন need a counterparty | M10.04 | Recommend add all three in R1 (M10.04, BR-M10.04-01) | Product owner | MS2 | New |
| OI-23 | Add mortgaged-in land (বন্ধকি, খায়খালাসি) as an ownership type? | Common in villages; not in sources | M05.03 | Suggestion only; ask in pilot interviews | Product owner | MS2 | New (suggestion) |
| OI-24 | Source of the full crop and variety list, and may users add their own varieties? | Master data | M04.01 | Recommend: DAE and BRRI lists; users may add business-level varieties | Product owner | MS1 | New |
| OI-25 | Source for input registration numbers and government maximum prices | M04 rule requires them | M04.02 | Leave empty in R1 unless a reliable list is found | Product owner | MS1 | M04 rule |
| OI-26 | Which upazila is the pilot? | Location import and UAT | M03, MS4 | — | Product owner | MS0 | Plan Q7 |
| OI-27 | SMS provider, sender ID and daily OTP cost cap | OTP is needed from MS1 | M22.01 | Choose after LEG-05; sender ID needs the company trade licence (AUD A-09 [UNVERIFIED]) | Product owner | MS1 | LEG-05 |
| OI-28 | Below what age is guardian consent needed, and how is age checked? | M26.04 | M26.04 | Self-declaration plus guardian details until the lawyer answers | Lawyer | MS1 | AUD A-04 [UNVERIFIED] |
| OI-29 | When staff are removed, should their unsent entries be discarded or accepted for a short time? | Data loss vs access control | §2.5 | Recommend: accept ops created before removal for 72 hours, then discard with notice | Product owner | MS2 | New |
| OI-30 | Do pilot users need bulk import of paper or Excel records? | Onboarding effort | §5.8 | Recommend: no; use the opening-balance wizard | Product owner | MS3 | New |
| OI-31 | Can one crop cycle cover more than one plot? | Data model | operations | Recommend: one plot per cycle; intercropping = two cycles | Product owner | MS2 | AUD B-11 |

---

End of Part 1. Reply "continue" for Part 2a: §3 features for MS1 — M01 Account, M02 Business and permission, M03 Location, M04 Master data.
