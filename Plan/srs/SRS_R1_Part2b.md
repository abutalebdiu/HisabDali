# Software Requirements Specification

## HisabDali (হিসাবডালি) — Release 1 (SME Core, Agriculture, AI entry beta)

### Part 2b of 6 — §3 Features for MS1: Ledger and posting, SMS, Admin, Sync foundation, Security and compliance, Module registry

| Item | Value |
|---|---|
| Document | SRS-R1, Part 2b of 6 |
| Version | 0.3, draft for review (corrections folded in v0.2, fold-review fixes in v0.3; see the version history in Part 1) |
| Date | 12 December 2026 (v0.1: 9 December 2026) |
| Builds on | [Part 1](SRS_R1_Part1.md) (conventions §3.0, roles §2, pages §4, data dictionary §5, OI-01 to OI-31) and [Part 2a](SRS_R1_Part2a.md) (M01–M04, additions to §5, OI-32 to OI-48) |
| Next part | Part 3: §3 features for MS2 (27 sub-modules) |
| Status | Draft. Nothing here is approved until the product owner signs it off (OI-02). |

---

## Coverage of this part

This part completes MS1. Part 2a covered 26 sub-modules (M01–M04); this part covers the other 17. Together they make the 43 MS1 sub-modules of the reading check.

| Module | Sub-modules in this part | Count |
|---|---|---|
| M13 Accounting & Finance | M13.01, M13.11 | 2 |
| M22 Notification | M22.01 | 1 |
| M24 Admin Panel | M24.01, M24.02, M24.03 | 3 |
| M25 Offline Sync | M25.01, M25.07 | 2 |
| M26 Security & Compliance | M26.01, M26.04, M26.06 | 3 |
| M31 Module Registry, Business Type & Field Definition | M31.01, M31.02, M31.03, M31.04, M31.05, M31.06 | 6 |
| **Total** | | **17** |

The other sub-modules of these modules are written in later parts: M13.07, M22.02, M22.03, M25.02, M25.03, M25.05, M25.06 and M31.07 in Part 3 (MS2); M13.02–M13.06, M13.08, M13.09, M13.12 and M25.04 in Part 4 (MS3); M24.04, M24.10, M26.02, M26.03, M26.07 and M26.08 in Part 5 (MS4).

## How to read a feature

Same as Part 2a. Every feature starts with one header line: **ID · name · milestone · layer · owning module (key) · depends on · tables and entity types used**, followed by the 13 items in this order:

1. Description and user story · 2. Input fields · 3. Workflow and functional requirements · 4. Business rules · 5. Ledger and stock effect · 6. Status flow · 7. Permissions · 8. Messages · 9. Edge cases · 10. API · 11. Audit events · 12. AI · 13. Acceptance criteria

| Item | Meaning |
|---|---|
| API paths | Relative to `/api/v1`. Responses use the §3.0.2 envelope; samples show only `data`. `→` is the request body, `←` the response status and body. IDs are shortened with `…`. |
| Admin actions | The admin panel is server-rendered (Laravel + Blade, decided 13 December 2026). It calls the same service classes and has no public JSON API. Admin features are written as actions with a permission key `admin.<resource>.<action>`, the page ID and the audit event. |
| Internal services | Some features here (M13.11, M26.01, M31.04) have no screen. Their "API" item gives the PHP service contract that other modules call. These contracts are binding in the same way as HTTP endpoints. |
| Offline | "Offline: Y" means the field can be created or edited on the phone without internet and is sent by sync (§3.0.6). |
| Sample data | Names, numbers and amounts are samples. The pilot upazila is open (OI-26) and is written `<pilot upazila>`. The product name is HisabDali (হিসাবডালি). Template variable `{app}` uses the message locale (§7.1). Mobile numbers in samples use the 01711-00000x range and are not real. |
| Posting examples | Every money example balances and shows the debit and credit totals. Account codes are from the farm chart in Part 1 §5.6, which is [PROPOSED-G4]. |
| NTF IDs | Notification IDs reserved here (NTF-09 to NTF-13) are specified fully in Part 6 §7 under the same IDs. |

Settings marked [PROPOSED] are stored in `platform_settings` so an admin can change them without a release (M24.01). Every change is audited.

---

## 3.5 M13 · Accounting & Finance (`core.ledger`) — MS1 part

| Item | Value |
|---|---|
| Release and milestone | R1 · MS1 (M13.01, M13.11). M13.07 is MS2 (Part 3). M13.02–M13.06, M13.08, M13.09 and M13.12 are MS3 (Part 4). M13.10 is R3. |
| Actors | Owner, Manager and Viewer (read), System (posting, integrity check). Farmers never see debit and credit words unless they open the trial balance. |
| Depends on | M02.01 (business, branch), M02.04 (isolation), M04.06 (chart template), M31.04 (module check) |
| Tables | Step 4: `accounts`. Shared: `ledger_entries`, `ledger_lines`. Reads `businesses.lock_date`, `branches`, `parties`, `assets`, `operations`. The `operations` table is created in MS1 together with M13.11 (structure only; screens come with M41 in MS2), so that ledger lines carry `operation_id` from the start (MOD M41 rule). |
| Connectivity | Reading balances works offline from synced data. Changing the lock date needs internet. Posting happens only on the server. |
| Switch off | Never (always on, §2.2) |

**How the MS1 ledger is tested.** No user screen posts money in MS1. MS1 delivers the chart, the read views, the lock date and the posting service, and proves them with a test posting rule and the sample sale below. Parts 3a and 3b build the voucher service in MS2 with the first voucher types (OI-08); the general voucher screens stay with M13.12 in MS3.

### M13.01 · Double-entry ledger (runs in the background, simple UI)

**M13.01 · Double-entry ledger · MS1 · Core · M13 (`core.ledger`) · depends on M02.01, M04.06, M13.11 · tables `accounts`, `ledger_entries`, `ledger_lines`, `businesses` (`lock_date`, `fiscal_year_start_month`), `branches` · no entity type**

**1. Description and user story**

Every money event of a business is kept as a balanced double entry, but the user sees cash, dues, stock and profit, not debits and credits. M13.01 owns the chart of accounts of each business, the read views (account list with balances, account statement, entry detail, trial balance) and the lock date. Writing to the ledger is M13.11.

As a farm owner, I want to close my accounts up to the end of last month so that nobody changes those figures by mistake. Example (sample): রহিম উদ্দিন sets the lock date of "রহিম খামার" to ৩০/১১/২০২৬ on PG-A61.

As an accountant who helps a farmer (Viewer role), I want a trial balance so that I can check that the books balance. Example: the trial balance of the two-entry example of BR-M13.01-05 on ০৯/১২/২০২৬ shows debit ৳২৫,৫০০.০০ and credit ৳২৫,৫০০.০০.

**2. Input fields**

Lock date (PG-A61 → "হিসাব বন্ধ", Owner):

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `lock_date` | হিসাব বন্ধের তারিখ / Lock date | date | Y | On or before yesterday in Asia/Dhaka [PROPOSED, OI-50]; not before 2000-01-01; Bangla digits accepted | Empty (nothing locked) | — | `businesses.lock_date` | N |
| `reason` | কারণ / Reason | string | Y when the date moves earlier; optional otherwise | 10–250 characters after BR-TXT-01 | — | — | Audit `changes` | N |
| `version` | — | integer | Y | Equals `businesses.version` (FR-ID-05) | — | — | `businesses.version` | N |

Ledger views (PG-A71, new in this part; web PG-W21 → "হিসাবের খাতা"):

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `as_of` | তারিখ পর্যন্ত / As of | date | N | Not after today | Today | — | Query only | Y (synced data) |
| `date_from`, `date_to` | থেকে / পর্যন্ত — From / To | date | N | `date_from` ≤ `date_to` ≤ today; range at most 6 years | Start of the current fiscal year → today | — | Query only | Y |
| `account_id` | খাত / Account | uuid | Y (statement) | An account of this business (FR-M02.04-03) | — | — | Query only | Y |
| `filter[group]` | খাতের দল / Account group | select | N | Keys in BR-M13.01-02 | All | — | Query only | Y |
| `filter[party_id]`, `filter[asset_id]`, `filter[operation_id]` | পক্ষ / জমি বা সম্পদ / চক্র — Party / Asset / Operation | uuid | N | Records of this business | — | — | Query only | Y |

Accounts themselves are created by the template (M04.06), by custom categories (M04.04) and by payment-account setup (M13.02, Part 4). Their columns are in Part 1 §5.3; this feature adds the code ranges in BR-M13.01-03 and the archive rule in BR-M13.01-04.

**3. Workflow and functional requirements**

Chart and balances (PG-A71):

1. Business creation seeds the accounts from the active `accounts` template of the type (FR-M02.01-03; 46 accounts for `farm`).
2. PG-A71 lists accounts in farmer groups (BR-M13.01-02). Each row shows the name and, for users with `core.ledger.ledger.view`, the balance as of `as_of`.
3. Tapping an account opens its statement: date, document number, description, party, money in, money out, running balance. Tapping a line opens the source document (M13.12 in Part 4) or, until then, the entry detail.
4. "রেওয়ামিল মিলিয়ে দেখুন" opens the trial balance as of a date: code, name, debit balance, credit balance, totals and a marker "মিলেছে" or "মেলেনি".

Lock date (PG-A61, Owner, online):

1. The section shows the current lock date and its last 5 changes (date, by whom, reason).
2. The owner picks a date. The app calls `GET /businesses/{b}/lock-date/preview` and shows how many entries will be locked and which member phones have not pushed recently (BR-M13.01-07).
3. If the new date is earlier than the current one, the app asks for a reason.
4. The app calls `PUT /businesses/{b}/lock-date`. The server serializes the change with postings (FR-M13.01-08), saves, increases `businesses.version`, writes the audit event and a `sync_changes` row for the business record.

Offline: the account list, statements and trial balance read the ledger entries downloaded by sync (pull entity `ledger_entry`, see additions). The screen shows "শেষ sync: {time}". Entries saved on the phone but not yet sent are listed separately under "পাঠানো হয়নি" and are not merged into ledger balances, because only the server posts. The cashbook (M13.02, Part 4) also lists unsent entries apart, with an estimate of the balance that includes them, and never merges them into balances (BR-M13.02-07).

Web (PG-W21 → হিসাবের খাতা): same views, with the statement as a table of up to 100 rows per page.

FR-M13.01-01. The system shall keep one chart of accounts per business, seeded at creation from the active template of its business type, and shall never let two businesses share an account.

FR-M13.01-02. The system shall compute every balance from `ledger_lines`; R1 stores no balance column. A summary table may be added later only as a cache that can be rebuilt from the lines [PROPOSED].

FR-M13.01-03. The system shall return the account list to any member with `core.ledger.account.view`, and shall include balances only for users with `core.ledger.ledger.view`.

FR-M13.01-04. The system shall order an account statement by `entry_date`, then `posted_at`, then `line_no`, and shall show the running balance in the account's normal direction (BR-M13.01-01).

FR-M13.01-05. The trial balance shall list every account with a non-zero balance on the date and show the debit and credit totals. If the totals differ, the system shall still show the result, mark it "মেলেনি", and raise NTF-10 to platform admins.

FR-M13.01-06. The system shall let only the Owner change the lock date (`core.ledger.lock_date.approve`, owner only), shall require a reason when the date moves earlier, and shall write an audit event with the old date, new date and reason.

FR-M13.01-07. The system shall refuse a lock date after yesterday in Asia/Dhaka.

FR-M13.01-08. The system shall serialize a lock-date change with every posting of the same business (BR-M13.11-05), so that no entry dated on or before the new lock date commits after the change.

FR-M13.01-09. The fiscal year shall run from July to June (`fiscal_year_start_month` = 7) and shall not be changeable in R1 [PROPOSED].

FR-M13.01-10. The system shall create no year-end closing entries in R1. Profit for any period is computed from the income and expense lines in that date range [PROPOSED, OI-51].

FR-M13.01-11. The system shall offer no manual journal-entry screen in R1; every entry comes from a document through M13.11 [PROPOSED, OI-51].

**4. Business rules**

BR-M13.01-01. Balance direction. For a debit-normal account, balance = Σ debit − Σ credit; for a credit-normal account, balance = Σ credit − Σ debit (BR-M04.06-03). A negative balance is shown with a minus sign in red and is never hidden. Example: Cash has Σ debit ৳14,000.00 and Σ credit ৳0.00 → balance ৳14,000.00.

BR-M13.01-02. Farmer groups on PG-A71 (labels only; the ledger keeps the real types):

| Group key | Label (BN / EN) | Subtypes |
|---|---|---|
| `payment` | টাকা কোথায় আছে / Where the money is | `cash`, `bank`, `mobile_wallet` |
| `receivable` | পাবো / To receive | `receivable`, `advance`, `loan_given` |
| `stock` | মজুদ / Stock | `inventory` |
| `fixed` | জমি ও যন্ত্র / Land and machines | `fixed_asset` |
| `payable` | দেবো / To pay | `payable`, `loan` |
| `owner` | মালিকের হিসাব / Owner's account | `equity`, `drawings`, `opening_equity`, `inter_business` |
| `income` | আয়ের খাত / Income headings | `income`, `contra_income` |
| `expense` | খরচের খাত / Expense headings | `cogs`, `expense`, `contra_expense` |

BR-M13.01-03. Account code ranges [PROPOSED]:

| Range | Used for | Created by |
|---|---|---|
| Codes in the active template | Standard accounts | M04.06 |
| 1011–1019 (parent 1010) | Extra cash boxes, e.g. "দোকানের ক্যাশ" | M13.02 (Part 4) |
| 1021–1029 (parent 1020) | Each bank account | M13.02 |
| 1032–1039 | Extra mobile wallets | M13.02 |
| 4100–4899 | Custom income headings | M04.04 |
| 5300–5899 | Custom expense headings | M04.04 |

A code is never reused in the same business, even after the account is archived. Templates may not use these ranges (addition to BR-M04.06-01, listed at the end of this part).

BR-M13.01-04. An account can be archived only if it is not a system account and its balance today is zero. Archiving hides it from pickers; its lines stay in statements and reports, and an account with lines can never be deleted (FK `ON DELETE RESTRICT`). A sync op made offline before the archive that refers to the account is still posted and flagged `account_archived` (BR-M13.11-11). The owner can restore an archived account.

BR-M13.01-05. Trial balance worked example (sample). Entry E1 dated 30/11/2026 records the opening balances: cash ৳10,000.00 and 10 মণ of paddy worth ৳9,500.00. Entry E2 dated 09/12/2026 is a sale of 5 মণ for ৳6,000.00 out of E1's 10 মণ (৳4,000.00 in cash, ৳2,000.00 due), cost ৳4,750.00 at this example's own average of ৳23.7500 per kg. The figures and totals stand as a self-contained sample; they are not the sample farm's sale SL-26-K7Q2-0042 of M13.11.

| Code | Account | Debit lines | Credit lines | Debit balance | Credit balance |
|---|---|---|---|---|---|
| 1010 | নগদ টাকা / Cash | 10,000.00 + 4,000.00 | — | 14,000.00 | |
| 1100 | পাওনা / Receivable | 2,000.00 | — | 2,000.00 | |
| 1210 | ফসল মজুদ / Produce stock | 9,500.00 | 4,750.00 | 4,750.00 | |
| 3030 | শুরুর হিসাবের সমন্বয় / Opening balance equity | — | 19,500.00 | | 19,500.00 |
| 4010 | ফসল বিক্রি / Crop sales | — | 6,000.00 | | 6,000.00 |
| 5010 | বিক্রিত পণ্যের খরচ / Cost of goods sold | 4,750.00 | — | 4,750.00 | |
| | **Total** | | | **25,500.00** | **25,500.00** |

Profit in this period = income 6,000.00 − expense 4,750.00 = ৳1,250.00.

BR-M13.01-06. What the lock date blocks. Example with lock date 30/11/2026:

| Action | Dated | Result |
|---|---|---|
| Online expense | 28/11/2026 | `PERIOD_LOCKED` with `core.ledger.period_locked` |
| Online expense | 01/12/2026 | Posted on 01/12/2026 |
| Reversal of a sale dated 28/11/2026 | — | Reversal dated 01/12/2026 (BR-POST-04) |
| Sale made offline on 28/11/2026 and synced on 09/12/2026 | 28/11/2026 | Accepted; entry dated 01/12/2026, `posted_late = true`; the voucher keeps 28/11/2026; the owner is told in-app (NTF-38, BR-POST-08) |
| Edit a party's name, add an account | — | Allowed: nothing is posted |

BR-M13.01-07. Before saving, the preview lists the devices of active members whose last successful push (`user_devices.last_push_at`) is more than 24 hours old. They may hold unsent entries dated on or before the new lock date; those will be posted late. This is a warning, not a block. Example: "সেলিমের ফোন (M3XR) শেষবার পাঠিয়েছে ০৫/১২/২০২৬".

BR-M13.01-08. Moving the lock date earlier reopens days for new postings and reversals. It never changes posted entries [PROPOSED, OI-50]. Example: lock date 30/11/2026 moved to 31/10/2026 with reason "নভেম্বরের একটি খরচ বাদ পড়েছিল"; an online expense dated 15/11/2026 is now accepted.

BR-M13.01-09. Statement opening balance = balance of all lines dated before `date_from`. Example: Cash statement from 01/12/2026 to 09/12/2026, read from 10/12/2026 → opening ৳10,000.00; lines 05/12 IN-26-K7Q2-0001 in ৳1,000.00 (balance ৳11,000.00); 09/12 sale SL-26-K7Q2-0042 in ৳4,000.00 (৳15,000.00); 09/12 EX-26-K7Q2-0003 out ৳500.00 (৳14,500.00); 09/12 its reversal in ৳500.00 (৳15,000.00) and EX-26-SRV0-0003 out ৳500.00 (৳14,500.00), the correction made on 10/12/2026 with both entries dated 09/12/2026 (M13.03); closing ৳14,500.00.

**5. Ledger and stock effect:** None. M13.01 only reads the ledger; setting the lock date and archiving an account post nothing. The balanced example is in BR-M13.01-05 and in M13.11.

**6. Status flow** (`accounts.status`)

| From | To | Who | Condition | Side effects |
|---|---|---|---|---|
| (new) | `active` | System or Owner through M04.06, M04.04, M13.02 | Code in its range (BR-M13.01-03) | `sync_changes` |
| `active` | `archived` | Owner, through the owning feature (M04.04 for headings, M13.02 for payment accounts) | BR-M13.01-04 | Hidden from pickers |
| `archived` | `active` | Owner | — | Shown in pickers again |

System accounts never leave `active`. Ledger entries have no status: they are append-only and their kind is `original`, `reversal` or `adjustment` (M13.11). The lock date is a value, not a status.

**7. Permissions**

| Key | Label (BN / EN) | Owner | Manager | Data entry | Viewer |
|---|---|---|---|---|---|
| `core.ledger.account.view` | খাতের তালিকা দেখা / View the list of accounts | ✓ | ✓ | ✓ | ✓ |
| `core.ledger.ledger.view` | ব্যালান্স, খতিয়ান ও রেওয়ামিল দেখা / View balances, statements and trial balance | ✓ | ✓ | — | ✓ |
| `core.ledger.lock_date.approve` | হিসাব বন্ধের তারিখ বদলানো / Change the lock date | ✓ (owner only) | — | — | — |

Data entry needs the account list to pick "how paid" and expense headings, but sees no balances (§2.3). The current lock date is shown to every member with `core.business.profile.view`. Export of statements and the trial balance comes with the reports in M23.02 (Part 5).

**8. Messages**

| ID | Key | Bangla | English |
|---|---|---|---|
| MSG-M13.01-01 | `core.ledger.lock_date.saved` | {date} পর্যন্ত হিসাব বন্ধ করা হয়েছে | Accounts are closed up to {date} |
| MSG-M13.01-02 | `core.ledger.lock_date.too_late` | আজ বা পরের কোনো দিন বন্ধ করা যাবে না। গতকাল বা তার আগের তারিখ দিন। | You cannot close today or a later day. Choose yesterday or earlier. |
| MSG-M13.01-03 | `core.ledger.lock_date.reason_needed` | আগের দিনগুলো আবার খুলতে কারণ লিখুন (১০–২৫০ অক্ষর) | Give a reason (10–250 characters) to reopen earlier days |
| MSG-M13.01-04 | `core.ledger.lock_date.unsynced_devices` | {n}টি ফোন ২৪ ঘণ্টার বেশি সময় ধরে এন্ট্রি পাঠায়নি। ঐ ফোনের পুরনো এন্ট্রি পরে এলে পরের তারিখে হিসাবে উঠবে। | {n} phones have not sent entries for more than 24 hours. Their older entries will be posted on a later date when they arrive. |
| MSG-M13.01-05 | `core.ledger.lock_date.reopened` | হিসাব বন্ধের তারিখ {old} থেকে পিছিয়ে {new} করা হয়েছে | The lock date was moved back from {old} to {new} |
| MSG-M13.01-06 | `core.ledger.trial_balance.balanced` | হিসাব মিলেছে: ডেবিট ও ক্রেডিট দুটোই {amount} | Balanced: debit and credit are both {amount} |
| MSG-M13.01-07 | `core.ledger.trial_balance.unbalanced` | হিসাব মেলেনি। আমাদের জানানো হয়েছে; আপনাকে কিছু করতে হবে না। | The books do not balance. We have been alerted; you do not need to do anything. |
| MSG-M13.01-08 | `core.ledger.statement.empty` | এই সময়ে এই খাতে কোনো লেনদেন নেই | No transactions in this account for this period |
| MSG-M13.01-09 | `core.ledger.account.archive_has_balance` | এই খাতে এখনো {amount} আছে। শূন্য না হলে বন্ধ করা যাবে না। | This account still holds {amount}. It can be archived only when the balance is zero. |
| MSG-M13.01-10 | `core.ledger.account.system_locked` | এই খাতটি হিসাবের জন্য দরকারি; বন্ধ বা নাম বদল করা যাবে না | The system needs this account; it cannot be archived or renamed |
| MSG-M13.01-11 | `core.ledger.offline.as_of` | শেষ sync {time} পর্যন্ত হিসাব। পাঠানো হয়নি এমন {n}টি এন্ট্রি আলাদা দেখানো হলো। | Balances as of the last sync at {time}. {n} unsent entries are shown separately. |

**9. Edge cases**

| Category | Case | Expected behaviour |
|---|---|---|
| Empty data | New business, no entries | Account list shows 46 accounts at ৳০.০০; trial balance totals ৳০.০০ = ৳০.০০ with "কোনো লেনদেন নেই"; a statement shows MSG-M13.01-08 |
| Duplicates | Owner double-taps save with the same lock date | The first call saves; the second carries the old `version` but the same date, so the server returns 200 with the saved value and writes no second audit event |
| Deleting a referenced record | Owner tries to archive account 1030 bKash holding ৳1,500.00 | Refused with MSG-M13.01-09; an account with lines is never deleted |
| Cancellation | Owner opens the lock-date dialog and closes it | Nothing is saved; the preview call changes nothing |
| Concurrency | Owner sets lock date 30/11 while Selim's online expense dated 29/11 is being saved | Serialized on the business row: if the expense commits first, it is posted on 29/11 and then locked; if the lock commits first, the expense gets `PERIOD_LOCKED` |
| Concurrency | Owner changes the lock date on the phone and on the web at once | The second request has an old `version` and a different date → `VERSION_CONFLICT` with the current value |
| 7 days offline | A Viewer opens statements after 7 days without internet | Balances as of the last sync with MSG-M13.01-11; the lock date cannot be changed offline (`core.common.internet_required`) |
| Module disabled | `agri.harvest` is switched off | `core.ledger` itself cannot be switched off. Lines posted earlier by harvest stay in statements and the trial balance (§2.5) |
| Permission removed | A Viewer loses `core.ledger.ledger.view` while a statement is open | Next refresh returns `FORBIDDEN`; after the menu refresh the app hides PG-A71 balances and clears its cached view |
| Closed period | Statement for November after lock date 30/11 | Allowed: the lock date affects writing, never reading |
| Mixed digits | Lock date typed "৩০/১১/২০২৬" | Parsed as 2026-11-30 |
| Very large values | A business with 500,000 ledger lines asks for the trial balance | One grouped query on INDEX (`business_id`, `account_id`, `entry_date`), answered within 2 s at p95 [PROPOSED, DISC-09]; statements are paged, 100 lines per page |

**10. API**

```
GET /businesses/{b}/accounts?filter[group]=payment&include=balance&as_of=2026-12-09
    core.ledger.account.view; balance needs core.ledger.ledger.view
    Sample: the sample farm's books, read on 10/12/2026 (BR-M13.01-09); cash at the end of 09/12/2026
← 200 [ { "id": "…a1010", "code": "1010", "name_bn": "নগদ টাকা", "name_en": "Cash", "account_type": "asset",
          "subtype": "cash", "group": "payment", "is_payment_account": true, "is_category": false,
          "is_system": true, "status": "active", "balance": "14500.00", "balance_side": "debit" } ]

GET /businesses/{b}/accounts/{id}/statement?date_from=2026-12-01&date_to=2026-12-09&limit=100&cursor=
    core.ledger.ledger.view
← 200 { "account": { "id": "…a1010", "code": "1010", "name_bn": "নগদ টাকা" },
        "opening_balance": "10000.00",
        "lines": [ { "entry_date": "2026-12-05", "voucher_number": "IN-26-K7Q2-0001", "debit": "1000.00", "credit": "0.00",
                     "running_balance": "11000.00", "…": "…" },
                   { "entry_id": "…e02", "entry_date": "2026-12-09", "voucher_id": "…v42",
                     "voucher_number": "SL-26-K7Q2-0042", "description": "বিক্রি: আমন ধান ৫ মণ",
                     "party": null, "debit": "4000.00", "credit": "0.00",
                     "running_balance": "15000.00", "posted_late": false },
                   { "entry_date": "2026-12-09", "voucher_number": "EX-26-K7Q2-0003", "debit": "0.00", "credit": "500.00",
                     "running_balance": "14500.00", "…": "…" },
                   { "entry_date": "2026-12-09", "voucher_number": "EX-26-K7Q2-0003", "debit": "500.00", "credit": "0.00",
                     "running_balance": "15000.00", "…": "…" },
                   { "entry_date": "2026-12-09", "voucher_number": "EX-26-SRV0-0003", "debit": "0.00", "credit": "500.00",
                     "running_balance": "14500.00", "…": "…" } ],
        "closing_balance": "14500.00" }

GET /businesses/{b}/ledger/entries/{id}                      core.ledger.ledger.view
← 200 { "id": "…e02", "entry_date": "2026-12-09", "entry_kind": "original", "source_type": "voucher",
        "source_id": "…v42", "posting_rule": "sale.v1", "total": "9048.00", "posted_late": false,
        "reverses_entry_id": null, "reversed_by_entry_id": null,
        "lines": [ { "line_no": 1, "account_code": "1010", "debit": "4000.00", "credit": "0.00",
                     "party_id": null, "asset_id": null, "operation_id": null, "branch_id": "…br1" } ] }

GET /businesses/{b}/ledger/trial-balance?as_of=2026-12-09     core.ledger.ledger.view
    Sample: the self-contained books of BR-M13.01-05 (entries E1 and E2 only, AC-M13.01-01), not the sample farm
← 200 { "as_of": "2026-12-09",
        "rows": [ { "code": "1010", "name_bn": "নগদ টাকা", "debit": "14000.00", "credit": "0.00" },
                  { "code": "3030", "name_bn": "শুরুর হিসাবের সমন্বয়", "debit": "0.00", "credit": "19500.00" } ],
        "total_debit": "25500.00", "total_credit": "25500.00", "balanced": true }

GET /businesses/{b}/lock-date/preview?lock_date=2026-11-30   core.ledger.lock_date.approve
← 200 { "lock_date": "2026-11-30", "entries_locked": 37,
        "unsynced_devices": [ { "device_code": "M3XR", "member_name": "সেলিম", "last_push_at": "2026-12-05T18:20:00+06:00" } ] }

PUT /businesses/{b}/lock-date                                core.ledger.lock_date.approve (owner only)
→ { "lock_date": "2026-11-30", "reason": null, "version": 12 }
← 200 { "lock_date": "2026-11-30", "previous": null, "entries_locked": 37, "version": 13 }
Errors: VALIDATION_FAILED (lock_date rule too_late; reason rule required), VERSION_CONFLICT,
        FORBIDDEN, BUSINESS_SUSPENDED
```

`entries_locked` counts entries dated after the previous lock date and on or before the new one.

The samples above use two sets of books, not two dates. The account list, the statement and the entry detail show the sample farm (BR-M13.01-09, M13.11 section 5): cash 1010 holds ৳14,500.00 at the end of 09/12/2026, as in the cashbook of M13.02 (Part 4b). The trial balance shows the self-contained example of BR-M13.01-05, which has only the opening entry and one sale, so its cash row is ৳14,000.00 on the same date (as Part 6a §6.4.4, worked example 1).

**11. Audit events:** `core.ledger.lock_date.changed` (old, new, reason, `entries_locked`), `core.ledger.account.archived`, `core.ledger.account.restored`, `core.ledger.trial_balance.unbalanced` (actor `system`; IDs only, no amounts).

**12. AI:** No. AI never changes the chart of accounts or the lock date. AI questions about balances are M36.04, in R2.

**13. Acceptance criteria**

AC-M13.01-01. Given entries E1 and E2 of BR-M13.01-05, when the owner opens the trial balance as of 09/12/2026, then six rows are shown, total debit and total credit are both ৳25,500.00, and MSG-M13.01-06 is shown.

AC-M13.01-02 (negative). Given today is 09/12/2026, when the owner saves lock date 09/12/2026, then the server returns `VALIDATION_FAILED` with rule `too_late` and MSG-M13.01-02, and the lock date is unchanged.

AC-M13.01-03. Given lock date 30/11/2026, when a manager saves an expense dated 28/11/2026 online, then the server returns `PERIOD_LOCKED`; and when a sale dated 28/11/2026 made offline arrives by sync, then its entry is dated 01/12/2026 with `posted_late = true` and the voucher date stays 28/11/2026.

AC-M13.01-04 (concurrency). Given an online expense dated 29/11/2026 and a lock-date change to 30/11/2026 start at the same moment, when both finish, then either the expense is posted on 29/11 and the lock date is 30/11, or the expense was refused with `PERIOD_LOCKED`; there is never an entry dated 29/11 posted after the lock-date change committed.

AC-M13.01-05 (negative). Given Selim has the Data entry role, when he calls the trial balance, then he gets `FORBIDDEN`; and when he calls the account list with `include=balance`, then he gets the accounts without balance fields.

---

### M13.11 · Posting service: one path for every module

**M13.11 · Posting service: one path for every module, with source link and dimensions (party, asset, operation, branch) · MS1 · Core · M13 (`core.ledger`) · depends on M13.01, M02.04, M31.04 · tables `ledger_entries`, `ledger_lines`, `accounts`, `businesses` (`lock_date`, `status`), `branches`, `parties`, `assets`, `operations`, `sync_changes`, `job_runs` (new), `party_balances` (from MS2: defined with M07.01 in Part 3b and updated in the posting transaction by step (j) and by reversals, FR-M07.01-10) · posting rule keys come from `entity_types.rules.posting_rule` of voucher types (Part 1 §5.5)**

**1. Description and user story**

The posting service is the only code that writes the ledger. A module turns its event into a posting request. The service checks it, dates it against the lock date, fills the dimensions, checks that debit equals credit, and writes one ledger entry with its lines inside the caller's database transaction. It also reverses entries and runs a nightly integrity check. Users never see it; they see their sale or expense.

As a module developer, I want one call that posts a balanced entry so that my module never writes ledger tables and every vertical's profit comes from the same query. As a farmer, I want every sale to update my cash, dues and profit at once so that my figures always agree. Example (sample): রহিম sells 5 মণ of আমন ধান to করিম মিয়া for ৳6,000.00 and receives ৳4,000.00 in cash. The sale posts one entry of five lines (section 5).

**2. Input fields** (the `PostingRequest` built by the calling module; never sent by a phone)

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `business_id` | — | uuid | Y | Equals the request's business context (FR-M02.04-01) and the source record's business | — | — | `ledger_entries.business_id`; copied to lines | N (server only) |
| `source_type` | — | enum | Y | `voucher`, `cost_allocation` or `party_merge` [PROPOSED-G4] (BR-M13.11-08) | — | — | Column | N |
| `source_id` | — | uuid | Y | Exists in the source table of the same business | — | One original entry per (business, `source_type`, `source_id`) | Column | N |
| `posting_rule` | — | string | Y | Matches `^[a-z_]+\.v[0-9]+$`; registered by an enabled module's manifest (M31.01) | — | — | Column | N |
| `entry_date` | — | date | Y | Not after today (BR-DATE-01); lock-date handling in BR-M13.11-04 | The document date | — | Column; copied to lines | N |
| `context.channel` | — | enum | Y | `online`, `sync`, `system` | — | — | Decides lock-date handling | N |
| `context.user_id`, `context.device_id` | — | uuid | N (null for `system`) | Active member, device of that user | — | — | `posted_by` | N |
| `voucher_id` | — | uuid | N | A voucher of the same business | — | — | Column | N |
| `description` | — | string | N | At most 250 characters | Supplied by the rule (BR-M13.11-09) | — | Column | N |
| `lines[]` | — | array | Y | 2–500 non-zero lines after zero lines are dropped | — | — | `ledger_lines` rows | N |
| `lines[].account` | — | string | Y | A `template_code` of the business (e.g. "1010") or an account ID of the business | — | — | `account_id` | N |
| `lines[].debit`, `lines[].credit` | — | decimal string | Y | `^\d{1,12}\.\d{2}$`; both ≥ 0; exactly one > 0 on a kept line | "0.00" | — | `numeric(14,2)` | N |
| `lines[].party_id` | — | uuid | Y if the account has `requires_party` | A party of the business | — | — | Column | N |
| `lines[].operation_id` | — | uuid | N | An operation of the business | — | — | Column | N |
| `lines[].asset_id` | — | uuid | N | An asset of the business | From the operation (BR-M13.11-06) | — | Column | N |
| `lines[].branch_id` | — | uuid | N | A branch of the business | The default branch | — | Column | N |
| `lines[].description` | — | string | N | At most 200 characters | — | — | Column | N |

A reversal request carries `entry_id` (an original entry of the business), `reason` (10–250 characters) and `context`.

**3. Workflow and functional requirements**

Posting (always inside the caller's transaction):

1. The calling service (for example Sales in MS3) has already checked membership, module and permission (FR-M02.03-02), validated its document and saved it.
2. It asks its posting rule for lines and calls `PostingService::post()`.
3. The service: (a) asserts an open transaction; (b) locks the business row with `FOR SHARE` and reads `status` and `lock_date`; (c) returns the existing entry if the source is already posted with the same lines; (d) drops zero lines; (e) resolves template codes to account IDs; (f) validates lines and dimensions; (g) fills `asset_id` from the operation and `branch_id` from the default branch; (h) decides `entry_date` and `posted_late`; (i) checks Σ debit = Σ credit; (j) inserts the entry and its lines, and updates `party_balances` for every line with a `party_id` (M07.01); (k) writes a `sync_changes` row (entity `ledger_entry`, module `core.ledger`); (l) returns the result.
4. The caller commits. A deferred constraint trigger checks the balance again at commit (BR-LED-01). Any failure rolls back the document too (BR-POST-01).

Reversal: the calling service (voucher reversal in M13.12, activity cancel in M41.02) calls `PostingService::reverse()`. The service checks that the entry is an original of this business and not yet reversed, dates the reversal (BR-POST-04 or BR-M13.11-04), writes a `reversal` entry with every line's debit and credit swapped and the same dimensions, links it through `reverses_entry_id`, and updates `party_balances` for every line with a `party_id`, with the sides swapped, in the same transaction (M07.01).

Nightly integrity check (02:30 Asia/Dhaka) for each business with entries since the last run: entries whose lines do not balance, entries with fewer than two lines, and whether Σ debit = Σ credit over the whole business. The result is stored in `job_runs`. Any problem raises NTF-10 to Super and Operations admins with business ID and entry IDs only, never amounts.

FR-M13.11-01. The system shall write `ledger_entries` and `ledger_lines` only through the posting service. An architecture test shall fail the build if any class outside the Ledger module references these tables or their models (BR-POST-09).

FR-M13.11-02. The application database role shall have INSERT and SELECT, and no UPDATE, DELETE or TRUNCATE, on `ledger_entries` and `ledger_lines`.

FR-M13.11-03. The service shall refuse to run outside an open database transaction.

FR-M13.11-04. The service shall write at most one original entry per (business, `source_type`, `source_id`). A repeated request with the same normalized lines shall return the existing entry. A repeated request with different lines shall fail with `PostingConflict`, which the caller reports as `SERVER_ERROR` and which raises NTF-10.

FR-M13.11-05. The service shall drop lines whose debit and credit are both zero. If no line remains, it shall write nothing and return an empty result; the calling feature decides whether a document without an entry is allowed (correction to BR-POST-03, listed at the end of this part).

FR-M13.11-06. The service shall refuse the request unless Σ debit equals Σ credit exactly. It shall never add a balancing line by itself.

FR-M13.11-07. The service shall resolve each template code to the business's account with that `template_code`. A missing account shall fail with `PostingAccountMissing`, reported as `SERVER_ERROR` with NTF-10.

FR-M13.11-08. The service shall refuse a line on an account with `requires_party = true` that has no `party_id` (BR-LED-02).

FR-M13.11-09. The service shall refuse any account, party, asset, operation or branch ID that does not belong to the business (FR-M02.04-03).

FR-M13.11-10. The service shall fill `asset_id` from the operation when a line has `operation_id` and no `asset_id` [PROPOSED, OI-52], and shall fill `branch_id` with the default branch when it is empty.

FR-M13.11-11. The service shall apply the lock date by channel as in BR-M13.11-04. The Owner shall be told of every `sync` posting moved past the lock date by the in-app notice NTF-38 (BR-POST-08).

FR-M13.11-12. The service shall accept a posting rule only if the module that registers it is enabled for the business; otherwise it shall fail with `MODULE_DISABLED`. The same applies to reversals.

FR-M13.11-13. A reversal shall be refused if the entry is not an `original` entry, if it is already reversed (UNIQUE on `reverses_entry_id`), or if the reason is missing. A reversal shall never be reversed (BR-POST-05).

FR-M13.11-14. The service shall write the `sync_changes` row in the same transaction as the entry.

FR-M13.11-15. Posting rules shall be versioned. The stored `posting_rule` of an entry shall never change, and a reversal shall swap the stored lines; it shall never recompute them with today's rule.

FR-M13.11-16. The system shall run the integrity check every night and raise NTF-10 for any problem.

FR-M13.11-17. Posting an entry of up to 20 lines shall take at most 50 ms at p95, excluding the caller's own work [PROPOSED, DISC-09].

FR-M13.11-18. The AI module shall have no access to the posting service. An AI draft is posted only when the user confirms it and the voucher feature calls the service (Plan AI rule).

**4. Business rules**

BR-M13.11-01. Rule registration. Each module lists its posting rules in its manifest (M31.01) as rule key → class. The class implements `PostingRule::lines(object $document): array` and returns `PostingLine` objects. It computes amounts with an exact decimal library (for example `brick/math` BigDecimal [PROPOSED]), never with floats. The Ledger module defines the interface; the Sales or Harvest module implements it. Core therefore never references a vertical.

BR-M13.11-02. A rule refers to standard accounts by template code ("1010") and to user-chosen accounts (a bank, a custom heading) by ID. The 26 required system accounts in BR-M04.06-02 (with 5920) always exist, so a standard code is always found.

BR-M13.11-03. Splitting one amount over several lines uses the largest-remainder method: each share is rounded down to 2 decimals, and the leftover paisa go one by one to the lines with the largest remainders; on a tie, the later line gets it. Worked examples:

| Amount | Weights | Shares before rounding | Rounded down | Leftover | Final |
|---|---|---|---|---|---|
| ৳1,000.00 | 1/3 each | 333.333…, 333.333…, 333.333… | 333.33, 333.33, 333.33 | 0.01 to line 3 (tie) | 333.33, 333.33, 333.34 |
| ৳1,234.57 | 50%, 30%, 20% | 617.285, 370.371, 246.914 | 617.28, 370.37, 246.91 | 0.01 to line 1 (remainder 0.005 is largest) | 617.29, 370.37, 246.91 |

Both final rows add up to the amount exactly.

BR-M13.11-04. Lock date by channel (lock date L):

| Channel | Entry date ≤ L | Entry date > L |
|---|---|---|
| `online` | Refused: `PERIOD_LOCKED` | Posted on the entry date |
| `sync` (made offline) | Posted on L + 1 day, `posted_late = true`; the document keeps its own date; the owner gets an in-app notice, NTF-38 (BR-POST-08) | Posted on the entry date |
| `system` (for example cost allocation) | Posted on L + 1 day, `posted_late = true` | Posted on the entry date |
| Reversal (any channel) | Dated L + 1 day | Dated the original entry's date (BR-POST-04) |

Example: L = 30/11/2026. An offline sale dated 28/11/2026 reaches the server on 09/12/2026 → entry date 01/12/2026, `posted_late = true`, MSG-M13.11-01.

BR-M13.11-05. Serialization. Every posting runs `SELECT status, lock_date FROM businesses WHERE id = $1 FOR SHARE`. A lock-date change runs `SELECT … FOR UPDATE` on the same row. A posting that started before the change finishes first; a posting that starts after the change waits and then sees the new lock date. Transactions are short, so the wait is milliseconds.

BR-M13.11-06. Asset from operation [PROPOSED, OI-52]. Example: crop cycle "আমন ২০২৬" runs on plot "উত্তরের জমি" (asset `PL-001`). A sale line with `operation_id` = that cycle and no `asset_id` is stored with `asset_id` = PL-001; the stored value serves queries by `asset_id`. The plot's profit (M33.02) does not rely on it: M33.02 reads the plot from the line's crop cycle at read time, so a cycle moved to another plot (FR-M06.01-06) and a cycle line tagged with a machine still count for the cycle's plot (BR-M33.02-01).

BR-M13.11-07. Business status: `suspended` → `BUSINESS_SUSPENDED` for `online` and `sync`; `system` jobs skip suspended businesses and run after restore. `closed` → refused (no member can reach it).

BR-M13.11-08. Source types in R1 [PROPOSED]: `voucher` (every voucher type in Part 1 §5.5), `cost_allocation` (harvest cost true-up, M13.07, Part 3) and `party_merge` (the `party_merges` row of a party merge, M10.01, Part 4) [PROPOSED-G4; needs the accountant's sign-off]. A new source type needs a code release and the accountant's sign-off.

BR-M13.11-09. Each rule supplies a Bangla entry description, for example "বিক্রি: আমন ধান ৫ মণ". The English form comes from the same message key when the user's language is English.

BR-M13.11-10. Each line amount and the entry total are at most ৳999,999,999,999.99 (BR-NUM-03). `ledger_entries.total` = Σ debit = Σ credit.

BR-M13.11-11. Posting does not check whether an account is archived. Online features cannot pick archived accounts. A sync op made before the archive is posted, and the result is flagged `account_archived` so the owner can review it (BR-M13.01-04).

**5. Ledger and stock effect**

The service writes the ledger for every module. Worked example: sale SL-26-K7Q2-0042 on 09/12/2026, rule `sale.v1` [PROPOSED-G4; the final rule is specified with M12.01 in Part 4]. 5 মণ আমন ধান (ব্রি ধান ৪৯, 200.000 kg) at ৳1,200.00 = ৳6,000.00; cash received ৳4,000.00; due ৳2,000.00 from করিম মিয়া; cost from lot LT-26-K7Q2-0001 at an average of ৳15.2400 per kg (৳609.60 per মণ) = round₂(200.000 × 15.2400) = ৳3,048.00 (BR-M12.01-02). The lot belongs to crop cycle CC-26-K7Q2-0003 "আমন ২০২৬ – উত্তরের জমি" on plot PL-001.

| Line | Account | Debit | Credit | party_id | operation_id | asset_id | branch_id |
|---|---|---|---|---|---|---|---|
| 1 | 1010 নগদ টাকা / Cash | 4,000.00 | | — | — | — | প্রধান |
| 2 | 1100 পাওনা / Receivable | 2,000.00 | | করিম মিয়া | — | — | প্রধান |
| 3 | 4010 ফসল বিক্রি / Crop sales | | 6,000.00 | করিম মিয়া | CC-26-K7Q2-0003 | PL-001 (filled) | প্রধান |
| 4 | 5010 বিক্রিত পণ্যের খরচ / COGS | 3,048.00 | | — | CC-26-K7Q2-0003 | PL-001 (filled) | প্রধান |
| 5 | 1210 ফসল মজুদ / Produce stock | | 3,048.00 | — | CC-26-K7Q2-0003 | PL-001 (filled) | প্রধান |
| | **Total** | **9,048.00** | **9,048.00** | | | | |

Reversal of the same sale, made on 10/12/2026 while the lock date is 30/11/2026, reason "ভুল দাম লেখা হয়েছিল":

| Line | Account | Debit | Credit |
|---|---|---|---|
| 1 | 1010 Cash | | 4,000.00 |
| 2 | 1100 Receivable (করিম মিয়া) | | 2,000.00 |
| 3 | 4010 Crop sales | 6,000.00 | |
| 4 | 5010 COGS | | 3,048.00 |
| 5 | 1210 Produce stock | 3,048.00 | |
| | **Total** | **9,048.00** | **9,048.00** |

The reversal entry is dated 09/12/2026, the original date, because that date is after the lock date (BR-POST-04). Stock: the service writes no stock rows. Stock movements of the same document are written by M09 in the same transaction (§2.2 architecture rule 5).

**6. Status flow:** No status. Entries are append-only. `entry_kind` is `original`, `reversal` or `adjustment`. "Reversed" is derived: an original entry is reversed when a reversal entry points to it. `adjustment` is reserved for `system` postings such as cost allocation.

**7. Permissions:** None of its own. The calling feature checks its own key (for example `core.sales.sale.create` or `core.sales.sale.reverse`) before it calls the service, and the service runs with the caller's context.

**8. Messages** (shown by the calling feature)

| ID | Key | Bangla | English |
|---|---|---|---|
| MSG-M13.11-01 | `core.ledger.posting.posted_late` | {date}-এর হিসাব বন্ধ ছিল, তাই এই এন্ট্রি {posted_date} তারিখে হিসাবে উঠেছে | Accounts for {date} were closed, so this entry was posted on {posted_date} |
| MSG-M13.11-02 | `core.ledger.posting.already_reversed` | এই এন্ট্রি আগেই বাতিল করা হয়েছে | This entry has already been reversed |
| MSG-M13.11-03 | `core.ledger.posting.reversal_not_allowed` | বাতিলের এন্ট্রি আবার বাতিল করা যায় না। নতুন এন্ট্রি দিন। | A reversal cannot be reversed. Make a new entry instead. |
| MSG-M13.11-04 | `core.ledger.posting.reason_required` | বাতিলের কারণ লিখুন (১০–২৫০ অক্ষর) | Give a reason for the reversal (10–250 characters) |
| MSG-M13.11-05 | `core.ledger.posting.failed` | হিসাবে তুলতে সমস্যা হয়েছে, কিছুই সংরক্ষণ হয়নি। আবার চেষ্টা করুন। (কোড: {trace}) | Posting failed and nothing was saved. Please try again. (Code: {trace}) |
| MSG-M13.11-06 | `core.ledger.posting.account_archived` | বন্ধ করা খাত "{account}"-এ একটি পুরনো এন্ট্রি এসেছে। দেখে নিন। | An older entry arrived for the archived account "{account}". Please check it. |

`PERIOD_LOCKED` uses the global key `core.ledger.period_locked` (§3.0.13).

**9. Edge cases**

| Category | Case | Expected behaviour |
|---|---|---|
| Empty data | A harvest with no recorded cost asks for Dr 1210 ৳0.00 / Cr 5900 ৳0.00 | Both lines dropped; no entry; empty result; the harvest feature stores the document without an entry (FR-M13.11-05) |
| Empty data | A rule returns one non-zero line | Refused (fewer than 2 lines); rollback; `SERVER_ERROR` with NTF-10 (rule bug) |
| Duplicates | The same sale op is replayed by sync | The voucher is found first (FR-ID-03); if the service is still called, it returns the existing entry (FR-M13.11-04); one entry only |
| Deleting a referenced record | A party referred to by ledger lines is archived | Lines keep the party; FK `RESTRICT` prevents deletion; a later reversal still carries the party |
| Cancellation | The caller's transaction rolls back after posting (for example a stock check fails) | Entry, lines and `sync_changes` row disappear with it; nothing is left half-written |
| Concurrency | Two managers reverse the same sale at the same second | UNIQUE (`reverses_entry_id`) lets one commit; the other fails and the caller returns `INVALID_TRANSITION` with MSG-M13.11-02 |
| Concurrency | Lock date changes while a sync batch posts | Serialized on the business row (BR-M13.11-05) |
| 7 days offline | 120 entries made over 7 days reach the server, some dated before a lock date set meanwhile | Each op posts in its own transaction; those dated on or before the lock date are posted late (BR-M13.11-04); none is lost |
| Module disabled | `agri.harvest` is switched off between an offline harvest and its sync | The rule's module is disabled → `MODULE_DISABLED`; the op stays in Not sent on the phone (§2.5) |
| Permission removed | A data-entry user loses `core.purchase.purchase.create` | The caller refuses before calling the service (`FORBIDDEN`); the service never checks user permissions |
| Closed period | Online posting dated on the lock date itself | `PERIOD_LOCKED` (dates on or before L are locked) |
| Mixed digits | A rule passes "৪০০০.০০" | Refused: the service accepts only ASCII decimal strings; callers normalize input (BR-TXT-03) before building lines. The test suite covers this |
| Very large values | A line of ৳1,000,000,000,000.00 | Refused: above ৳999,999,999,999.99 (BR-M13.11-10); the caller's own validation should have caught it first |

**10. API** — internal PHP contract; no HTTP endpoint. Ledger data is read through the M13.01 endpoints.

```php
interface PostingService
{
    /** Must run inside DB::transaction(). Returns PostingResult::empty() when every line is zero. */
    public function post(PostingRequest $request): PostingResult;

    /** Reverses an original entry; reason 10–250 characters. */
    public function reverse(string $entryId, string $reason, PostingContext $context): PostingResult;
}

final readonly class PostingRequest
{
    public function __construct(
        public string $businessId,
        public string $sourceType,          // 'voucher' | 'cost_allocation' | 'party_merge'
        public string $sourceId,
        public string $postingRule,         // e.g. 'sale.v1'
        public string $entryDate,           // 'YYYY-MM-DD'
        public PostingContext $context,     // channel: online | sync | system; userId; deviceId
        /** @var list<PostingLine> */ public array $lines,
        public ?string $voucherId = null,
        public ?string $description = null,
    ) {}
}

final readonly class PostingLine
{
    public function __construct(
        public string $account,             // template code '1010' or account UUID
        public string $debit = '0.00',
        public string $credit = '0.00',
        public ?string $partyId = null,
        public ?string $operationId = null,
        public ?string $assetId = null,
        public ?string $branchId = null,
        public ?string $description = null,
    ) {}
}

final readonly class PostingResult
{
    // entryId (null when empty), entryDate, postedLate (bool), flags (e.g. ['account_archived'])
}
```

Exceptions the caller maps to API errors: `PeriodLocked` → `PERIOD_LOCKED`; `ModuleDisabled` → `MODULE_DISABLED`; `BusinessSuspended` → `BUSINESS_SUSPENDED`; `AlreadyReversed` and `ReversalOfReversal` → `INVALID_TRANSITION`; `UnbalancedEntry`, `PostingConflict`, `PostingAccountMissing`, `ForeignReference` → `SERVER_ERROR` with NTF-10 (each means a bug, not a user mistake).

**11. Audit events:** For documents (`source_type = voucher`) the document's own create and reverse events record the `ledger_entry_id`; the service writes no second event. For `cost_allocation` the service writes `core.ledger.entry.posted` and `core.ledger.entry.reversed`. The nightly job writes `core.ledger.integrity.checked` (businesses checked, problems found).

**12. AI:** No. AI cannot reach the posting service (FR-M13.11-18). A confirmed AI draft follows exactly the same path as a typed entry.

**13. Acceptance criteria**

AC-M13.11-01. Given crop cycle "আমন ২০২৬" on plot PL-001, when the sale in section 5 is posted, then one `original` entry with `total` ৳9,048.00 and five lines exists, debit and credit totals are both ৳9,048.00, lines 3, 4 and 5 carry `asset_id` PL-001, and one `sync_changes` row with entity `ledger_entry` was written in the same transaction.

AC-M13.11-02 (negative). Given a test rule that returns Dr ৳6,000.00 and Cr ৳5,999.99, when a document using it is saved, then nothing is saved (neither document nor entry), the API returns `SERVER_ERROR` with MSG-M13.11-05, and NTF-10 is raised.

AC-M13.11-03. Given sale `…v42` is already posted, when the same sync op is replayed, then the business still has exactly one original entry for `…v42`.

AC-M13.11-04 (concurrency). Given an original entry, when two reversal requests run at the same moment, then exactly one reversal entry exists and the other request returns `INVALID_TRANSITION` with MSG-M13.11-02.

AC-M13.11-05 (offline). Given lock date 30/11/2026, when a sale made offline on 28/11/2026 arrives on 09/12/2026, then its entry is dated 01/12/2026 with `posted_late = true`, the voucher date is 28/11/2026, and the owner receives MSG-M13.11-01 in-app (NTF-38).

AC-M13.11-06 (negative). Given a class in the Sales module that inserts into `ledger_lines`, when CI runs, then the architecture test fails; and given the application database role, when it runs `UPDATE ledger_lines SET debit = 0`, then PostgreSQL refuses with a permission error.

---

## 3.6 M22 · Notification (`core.notification`) — MS1 part

| Item | Value |
|---|---|
| Release and milestone | R1 · MS1 (M22.01). M22.02 push and in-app, and M22.03 templates and preferences, are MS2 (Part 3). M22.04–M22.06 are R2. |
| Actors | System (every SMS is sent by the server); Super, Operations and Finance admins (usage) |
| Depends on | M24.01 (settings), LEG-05 (gateway account and sender ID, OI-27) |
| Tables | System: `notifications` (channel `sms`), `notification_templates`, `platform_settings`; links to `otp_requests` |
| Connectivity | Server side only |
| Switch off | Never (always on, §2.2) |

**Settings used by M22.01** (all [PROPOSED])

| `platform_settings` key | Value | Note |
|---|---|---|
| `sms.mode` | `live` in production; `log` in every other environment | FR-M22.01-12; the settings registry refuses `log` in production (SEC-01) |
| `sms.primary_provider` / `sms.secondary_provider` | Provider keys; the secondary may be empty | Vendor not chosen (OI-27, OI-53) |
| `sms.sender_id` | The approved sender ID | LEG-05, AUD A-09 [UNVERIFIED] |
| `sms.daily_cap_segments` | All SMS segments per Dhaka day; shipped as 2,000 [ASSUMPTION — OI-27] | Includes OTP, which also has its own cap `otp.daily_sms_cap` (M01.01) |
| `sms.cost_per_segment_bdt` | From the provider contract; empty until then [ASSUMPTION — OI-27] | Cost report only |
| `sms.otp_failover_after_seconds` | 10 | BR-M22.01-05 |
| `sms.retry_minutes` | 1, 5, 15 | Transactional SMS |
| `sms.max_segments_default` | 2 | Used when a template sets none |
| `sms.test_allowlist` | Mobile hashes of the QA team | Non-production only |

### M22.01 · SMS and OTP gateway

**M22.01 · SMS and OTP gateway · MS1 · Core · M22 (`core.notification`) · depends on M24.01 · tables `notifications` (channel `sms`), `notification_templates`, `otp_requests`, `platform_settings` · no entity type**

**1. Description and user story**

One gateway sends every SMS of the platform: OTP codes (NTF-01) and transactional messages such as staff invites (NTF-02), security alerts (NTF-03), deletion notices (NTF-07) and admin-access notices (NTF-13). It renders the Bangla or English template, counts characters and segments, applies the daily cap, sends through the chosen provider, retries or fails over, records delivery reports and cost, and never stores an OTP code in clear. The vendor is not chosen; the gateway hides it behind an adapter (OI-27).

As a farmer, I want the code SMS to arrive within seconds so that I can finish signing up while I am in the field. Example (sample): রহিম requests a code at 10:00:00 and the SMS "হিসাবডালি কোড: 482915। ৫ মিনিট বৈধ। কাউকে বলবেন না।" reaches his phone at 10:00:06.

As a finance admin, I want to see how many SMS segments we send each day and what they cost so that the OTP cost cap can be set sensibly.

**2. Input fields**

`SmsRequest` (built by the calling feature, never by a phone):

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `template_key` | — | string | Y | An active `notification_templates` row with channel `sms` for the locale | — | — | `notifications.template_key` | N (server only) |
| `locale` | — | enum `bn`, `en` | Y | `bn` or `en` only | The user's locale; `bn` when there is no user | — | `notifications.locale` | N |
| `variables` | — | object | Y | Every variable the template declares is present; each within its `max_length` | — | — | `notifications.payload` (OTP code masked) | N |
| `traffic_class` | — | enum `otp`, `transactional` | Y | `otp` or `transactional` only | — | — | `notifications.traffic_class` (addition) | N |
| `to_user_id` or `to_mobile` | — | uuid or string | Y (one of them) | User exists; or the number passes BR-TXT-04 | — | — | `user_id` or `recipient_hash` + `recipient_last4` (addition); the number itself only inside the encrypted job | N |
| `business_id` | — | uuid | N | A valid UUID of an existing business | — | — | `notifications.business_id` | N |
| `dedupe_key` | — | string | N | At most 120 characters | — | Platform (`notifications.dedupe_key` UNIQUE) | Column | N |
| `otp_request_id` | — | uuid | Y for `otp` | An `otp_requests` row | — | — | Job payload | N |

Admin filters on PG-D19 (SMS usage):

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `date_from`, `date_to` | থেকে / পর্যন্ত — From / To | date | Y | `date_from` ≤ `date_to`; range at most 366 days | Last 30 days | — | Query only | N |
| `traffic_class` | ধরন / Class | select | N | `otp`, `transactional` | All | — | Query only | N |
| `status` | অবস্থা / Status | select | N | Statuses in section 6 | All | — | Query only | N |
| `template_key` | টেমপ্লেট / Template | select | N | Existing key | All | — | Query only | N |

**3. Workflow and functional requirements**

1. A feature calls `SmsSender::send()` with an `SmsRequest`.
2. The gateway loads the active template for (key, `sms`, locale) and checks the variables against the template's `variables` list.
3. It renders the text, chooses the encoding and counts segments (BR-M22.01-01, BR-M22.01-02). If the text exceeds the template's `max_segments`, it shortens the variables marked `truncatable` (BR-M22.01-03); if it still does not fit, it refuses and raises NTF-09.
4. It adds the segments to today's counter atomically and checks the caps (BR-M22.01-06).
5. It inserts the `notifications` row: status `queued`, encoding, segments, recipient hash and last 4 digits, the rendered body with any OTP code replaced by "••••••".
6. It dispatches a job carrying the number in encrypted form: queue `sms-otp` for class `otp`, queue `sms` for `transactional`.
7. The job checks, for an OTP, that its `otp_request` is still the latest and not expired; if not, the row becomes `cancelled`. Otherwise it calls the provider adapter (timeout 8 seconds) and records `sent` with `provider_ref`, or handles the failure (BR-M22.01-05).
8. The provider's delivery report arrives at `POST /webhooks/sms/{provider}`; the row moves to `delivered` or `failed`.

Test mode (`sms.mode = log`), only outside production: the job does not call the provider. It writes the unmasked text to the restricted `sms-test` log of that environment, except for numbers in `sms.test_allowlist`, which are sent for real so QA can test on real phones. These environments hold synthetic data only, and the settings registry refuses `sms.mode` = `log` in production (SEC-01).

FR-M22.01-01. Every SMS shall go through `SmsSender`. An architecture test shall fail the build if any other class uses a provider SDK or HTTP client for SMS.

FR-M22.01-02. Each provider adapter shall implement `send(to, text, encoding, ref)`, `parseDeliveryReport(request)` and `verify(request)`, so a vendor can be added or replaced without changing callers.

FR-M22.01-03. The gateway shall render only active template versions and shall refuse a template with a missing variable.

FR-M22.01-04. The gateway shall compute and store the encoding and the number of segments before sending.

FR-M22.01-05. The gateway shall refuse a message that exceeds its template's `max_segments` after truncation, and shall raise NTF-09.

FR-M22.01-06. The gateway shall enforce the daily segment cap atomically and shall alert admins at 80% and 100% (NTF-09). The SMS of NTF-30, NTF-31 and NTF-34 shall be counted against the cap but never refused by it (BR-NTF-01).

FR-M22.01-07. OTP SMS shall use their own high-priority queue and shall be handed to the provider within 5 seconds of the request at p95 [PROPOSED, DISC-09].

FR-M22.01-08. In production the gateway shall never store or log an OTP code in clear. The stored body always shows "••••••" in its place. The only exception is the test mode outside production, where the restricted `sms-test` log holds the unmasked text; those environments hold synthetic data only, and the settings registry refuses `sms.mode` = `log` in production (SEC-01).

FR-M22.01-09. The gateway shall carry the mobile number only inside the encrypted queue job (Laravel `ShouldBeEncrypted`). `notifications` keeps the user ID, or the number's HMAC and last 4 digits.

FR-M22.01-10. The delivery-report endpoint shall verify each request (provider signature, or a shared secret plus an IP allow-list), shall be idempotent, and shall answer 200 and ignore unknown message IDs.

FR-M22.01-11. The gateway shall retry and fail over as in BR-M22.01-05.

FR-M22.01-12. In every environment other than production, the gateway shall send real SMS only to numbers in `sms.test_allowlist`.

FR-M22.01-13. PG-D19 shall show, per day and class: messages, segments, delivered %, failed by reason, unknown (no report after 24 hours) and cost. The export shall contain no full mobile number.

FR-M22.01-14. The gateway shall record the cost of each sent message as segments × `sms.cost_per_segment_bdt` at the time of sending.

**4. Business rules**

BR-M22.01-01. Encoding: GSM-7 when every character is in the GSM 03.38 basic or extension table (an extension character counts as 2); otherwise UCS-2. Any Bangla character makes the whole message UCS-2.

BR-M22.01-02. Segments: GSM-7 holds 160 characters in one segment, or 153 per part when split; UCS-2 holds 70 in one segment, or 67 per part. Worked examples using হিসাবডালি and HisabDali (9 characters each) with Android's 11-character SMS auto-read hash where applicable (OI-46):

| Text (sample) | Encoding | Characters | Segments |
|---|---|---|---|
| `হিসাবডালি কোড: 482915। ৫ মিনিট বৈধ। কাউকে বলবেন না। FA+9qCX9VSu` | UCS-2 | 63 | 1 |
| `HisabDali code: 482915. Valid 5 min. Do not share it. FA+9qCX9VSu` | GSM-7 | 65 | 1 |
| `রহিম উদ্দিন আপনাকে "রহিম খামার"-এ যোগ দিতে বলেছেন। অ্যাপ নামিয়ে এই নম্বরে লগইন করুন: {a 25-character link}` (`business.invite`) | UCS-2 | 111 | 2 (111 ÷ 67, rounded up) |
| `রহিম উদ্দিন আপনাকে "রহিম খামার"-এ যোগ দিতে বলেছেন। Play Store-এ হিসাবডালি খুঁজে নামিয়ে এই নম্বরে লগইন করুন।` (`business.invite_nolink`) | UCS-2 | 108 | 2 (108 ÷ 67, rounded up) |

These are the final texts of Part 6 §7.5: `otp.code` (NTF-01), and for the staff invite (NTF-02) `business.invite` when `sms.app_link` is set or `business.invite_nolink` while it is empty; the link comes from `sms.app_link` (OI-158), shown here as a 25-character placeholder.

BR-M22.01-03. Truncation. A template's `variables` list marks which variables may be shortened. They are shortened from the end, in list order, with "…", until the text fits. Lengths follow Part 6a §7.5: a variable "cut to N" is N characters long including the mark, that is N − 1 characters plus "…", and a shortened variable keeps at least 10 characters plus "…" (cut to 11). The business name is first cut to 30 (29 characters plus "…", BR-M02.02-03) and is the first variable to be shortened. Example: `business.invite` with the inviter রহিম উদ্দিন (11 characters) and a 25-character link has 101 characters besides the business name, and a 2-segment limit of 134 characters, so the name may use 33 characters. A 40-character business name is cut to 30 and then fits. With a 30-character inviter name the rest takes 120 characters, so the business name is cut further to 14 (13 characters plus "…"), the worst case of `business.invite` in Part 6a §7.5.

BR-M22.01-04. Digits. Numbers inside Bangla texts use Bangla digits (§3.0.13), except the OTP code, which uses ASCII digits so that SMS auto-read and every keyboard work [PROPOSED, OI-46]. The app accepts the code in either digit set (M01.01).

BR-M22.01-05. Retry and failover:

| Class | Timeout or provider error (5xx) | Invalid number or rejected | Gives up |
|---|---|---|---|
| `otp` | Sent once more through the secondary provider after 10 seconds, if one is configured; no retry through the same provider | `failed`, no retry | After 30 seconds in total. The user can ask for a new code after 60 seconds (BR-M01.01-02). |
| `transactional` | Retried after 1, 5 and 15 minutes, through the secondary provider when the primary is marked down | `failed`, no retry | After the third retry: `failed` |

Circuit breaker: 5 failed sends through one provider within 2 minutes mark it down for 5 minutes; traffic moves to the secondary and NTF-09 is raised. Without a secondary, NTF-09 says that OTPs are not going out (MSG-M22.01-04).

BR-M22.01-06. The daily cap counts segments of all classes per Asia/Dhaka day. Example: cap 2,000. At 1,600 segments admins get the 80% alert; at 2,000 an OTP request returns `RATE_LIMITED` with MSG-M01.01-05 (M01.01), and a transactional message is stored as `failed` with reason `daily_cap`. The SMS of NTF-30, NTF-31 and NTF-34 are counted against the cap but never refused by it (BR-NTF-01). The counter resets at 00:00.

BR-M22.01-07. In R1 the platform pays for every SMS. No business is charged, and no SMS cost is posted to any business ledger (business SMS and SMS credit are R2: M22.06, M32.07). **Changed by Part 7 (v0.4):** this now covers OTP and platform messages only. SMS that a business sends to its own parties (M10.05) are paid from the business's SMS balance from R1 (M22.06, M22.07, M32.08; OI-180).

BR-M22.01-08. Delivery reports: delivered → `delivered`; undeliverable, rejected or expired → `failed` with the provider's reason. A message with no report after 24 hours stays `sent` and is counted as "unknown" on PG-D19.

BR-M22.01-09. SMS content: an SMS contains only what its recipient may know. R1 SMS never contain amounts or another person's details beyond the inviter's name and the business name, the minor's name in `otp.guardian` and `security.breach_notice_guardian`, and the recipient's own admin role labels in `admin.access_granted`. The sender ID must be the approved one (LEG-05; AUD A-09 [UNVERIFIED]).

**5. Ledger and stock effect:** None. SMS cost is a platform operating cost, reported on PG-D19; it is not posted to any business ledger.

**6. Status flow** (`notifications.status` for channel `sms`)

| From | To | Who | Condition | Side effects |
|---|---|---|---|---|
| (new) | `queued` | Gateway | Rendered, within the caps | Job dispatched |
| `queued` | `sent` | Job | Provider accepted | `provider_ref`, `sent_at`, `cost_bdt` set |
| `queued` | `failed` | Job | Invalid number, daily cap, or retries used up | `failure_reason` |
| `queued` | `cancelled` | Job | The OTP was superseded or expired before sending (addition to the status list) | No SMS sent |
| `sent` | `delivered` | Delivery report | Provider reports delivery | — |
| `sent` | `failed` | Delivery report | Provider reports failure | `failure_reason` |

`delivered`, `failed` and `cancelled` are final. `read` is not used for SMS.

**7. Permissions**

| Key | Label (BN / EN) | Default platform roles |
|---|---|---|
| `admin.sms.view` | SMS-এর ব্যবহার দেখা / View SMS usage | Super, Operations, Finance |
| `admin.sms.export` | SMS-এর ব্যবহার export / Export SMS usage | Super, Finance |

Changing SMS settings uses `admin.setting.update` (M24.01). Sending needs no user permission; only server code sends.

**8. Messages** (admin and system)

| ID | Key | Bangla | English |
|---|---|---|---|
| MSG-M22.01-01 | `core.notification.sms.cap_warning` | আজকের SMS সীমার {percent}% ব্যবহার হয়েছে ({used}/{cap} segment) | {percent}% of today's SMS limit is used ({used}/{cap} segments) |
| MSG-M22.01-02 | `core.notification.sms.cap_reached` | আজকের SMS সীমা শেষ। রাত ১২টা পর্যন্ত নতুন SMS যাবে না। | Today's SMS limit is used up. No new SMS will go out until midnight. |
| MSG-M22.01-03 | `core.notification.sms.provider_down` | {provider} কাজ করছে না; {fallback} দিয়ে পাঠানো হচ্ছে | {provider} is not working; messages are going through {fallback} |
| MSG-M22.01-04 | `core.notification.sms.no_fallback` | {provider} কাজ করছে না এবং বিকল্প নেই। OTP যাচ্ছে না। | {provider} is not working and there is no fallback. OTPs are not going out. |
| MSG-M22.01-05 | `core.notification.sms.template_too_long` | টেমপ্লেট {template} {segments} segment-এর বেশি হয়ে যাচ্ছে | Template {template} goes over {segments} segments |
| MSG-M22.01-06 | `core.notification.sms.test_mode` | Test mode: {mobile} নম্বরে SMS পাঠানো হয়নি, log-এ লেখা হয়েছে | Test mode: the SMS to {mobile} was not sent; it was written to the log |
| MSG-M22.01-07 | `core.notification.sms.export_ready` | SMS-এর ব্যবহারের ফাইল ডাউনলোডের জন্য তৈরি | The SMS usage file is ready to download |
| MSG-M22.01-08 | `core.notification.sms.empty` | এই সময়ে কোনো SMS পাঠানো হয়নি | No SMS were sent in this period |

**9. Edge cases**

| Category | Case | Expected behaviour |
|---|---|---|
| Empty data | A variable typed by a user (`{business}`, `{inviter}`, `{minor}`) is empty, or shorter than 2 characters after the cleaning of Part 6a FR-NTF-06 | The SMS is sent with the fallback text of that variable from Part 6a BR-NTF-05, for example `{business}` → "একটি ব্যবসা" / "a business". The other fallbacks of that table apply in the same way: an empty `{hash}` is left out with its leading space, an empty `sms.app_link` makes NTF-02 use `business.invite_nolink` (Part 6a §7.6), and an NTF-33 SMS wave cannot be approved while `support.phone` is empty |
| Empty data | A variable with no fallback is missing (a caller bug, for example no `{code}`) | Render refused (FR-M22.01-03); no row, no SMS; the caller gets an exception (`SERVER_ERROR` for the user), logged with its trace ID like every `SERVER_ERROR`; NTF-09 has no kind for it |
| Empty data | PG-D19 for a day with no SMS | MSG-M22.01-08 and zero totals |
| Duplicates | The same `dedupe_key` is sent twice (invite resend tapped twice) | UNIQUE `dedupe_key`: the second call returns the first row; one SMS |
| Duplicates | The provider sends the same delivery report twice | The second is ignored because the status is already final |
| Deleting a referenced record | A user's account is deleted while a security SMS is queued | The job still sends: the number travels encrypted in the job; the row holds only hash and last 4 digits |
| Cancellation | The user taps "আবার পাঠান"; the earlier OTP is still queued | The job finds the request superseded → `cancelled`, no SMS |
| Concurrency | 50 OTP requests in the same second near the cap | `INCRBY` on the day's counter is atomic: exactly the cap goes out; the rest are refused |
| 7 days offline | The farmer's phone has had no data for 7 days | N/A: SMS reaches the SIM over the mobile network; the app's data connection does not matter |
| Module disabled | — | N/A: `core.notification` is always on |
| Permission removed | A finance admin loses `admin.sms.export` while PG-D19 is open | The export button is refused on click (403) and the attempt is audited |
| Closed period | — | N/A: SMS posts nothing to any ledger |
| Mixed digits | Recipient "০১৭১১-০০০০০১"; template variable `{n}` = 3 | Number normalized to `+8801711000001`; `{n}` shown as "৩" in Bangla; the OTP code stays ASCII |
| Very large values | An invite for a business named with 120 characters | The name is first cut to 30 characters (BR-M02.02-03), then shortened further if needed to fit 2 segments (BR-M22.01-03) |

**10. API**

Internal contract:

```php
interface SmsSender
{
    public function send(SmsRequest $request): SmsQueued;   // notification id, encoding, segments
}

final readonly class SmsRequest
{
    public function __construct(
        public string $templateKey,                 // e.g. 'otp.code'
        public string $locale,                      // 'bn' | 'en'
        public array $variables,                    // ['code' => '482915']
        public string $trafficClass,                // 'otp' | 'transactional'
        public ?string $toUserId = null,
        public ?string $toMobile = null,            // E.164 after BR-TXT-04
        public ?string $businessId = null,
        public ?string $dedupeKey = null,
        public ?string $otpRequestId = null,
    ) {}
}
```

Delivery reports:

```
POST /webhooks/sms/{provider}          public; verified per FR-M22.01-10
→ (provider format; shown normalized) { "message_id": "PRV-889911", "status": "DELIVRD", "done_at": "2026-12-09T10:00:07+06:00" }
← 200 { "ok": true }
Errors: 401 when verification fails (logged, no detail returned)
```

Admin actions (PG-D19): view usage (`admin.sms.view`); export CSV of daily totals and masked rows (`admin.sms.export`, background job; the file is kept 24 hours, and each download gets a new signed link valid 10 minutes, §3.0.16).

**11. Audit events:** `core.notification.sms.cap_reached`, `core.notification.sms.provider_failover`, `admin.sms.exported`; setting changes as `admin.setting.updated` (M24.01). Single messages are logged in `notifications`, not in the audit log; OTP sends are audited by M01 (`core.account.otp.sent`).

**12. AI:** No.

**13. Acceptance criteria**

AC-M22.01-01. Given the Bangla OTP template uses হিসাবডালি and the 11-character app hash, when a code is requested, then the stored row has encoding `ucs2`, 63 characters, 1 segment, and its body shows "••••••" instead of the code.

AC-M22.01-02 (negative). Given `sms.daily_cap_segments` = 2,000 and 2,000 segments sent today, when an invite SMS is requested, then the row is stored as `failed` with reason `daily_cap`, no provider call is made, and NTF-09 has been raised at 1,600 and 2,000.

AC-M22.01-03. Given a secondary provider is configured, when the primary times out on an OTP, then the same OTP is sent through the secondary within 10 seconds and the row is `sent` with the secondary's `provider_ref`.

AC-M22.01-04. Given a `sent` row, when the provider reports delivery twice, then the row is `delivered` once and the second report changes nothing.

AC-M22.01-05 (negative). Given staging with `sms.mode = log`, when an OTP is requested for a number not in the allow-list, then no provider call is made and the text appears only in the `sms-test` log.

AC-M22.01-06 (concurrency). Given 1,990 segments used and a cap of 2,000, when 20 one-segment OTPs are requested at the same moment, then exactly 10 are queued and 10 return `RATE_LIMITED`.

---

## 3.7 M24 · Admin Panel (`core.admin`) — MS1 part

| Item | Value |
|---|---|
| Release and milestone | R1 · MS1 (M24.01–M24.03). M24.04 and M24.10 are MS4 (Part 5). M24.05–M24.09 and M24.11 are R2. |
| Actors | Platform admins in the seven roles of §2.1 |
| Depends on | M01 (admin accounts are ordinary accounts), M02, M03, M04, M22.01 |
| Tables | System: `users` (`is_platform_admin`), `roles` (scope `platform`), `role_permissions`, `admin_role_assignments`, `admin_mfa`, `platform_settings`; reads most other tables |
| Technology | Server-rendered panel at `/admin`, Laravel + Blade; desktop-first, Bangla and English labels from translation keys |
| Connectivity | Online only |
| Switch off | Not applicable: platform level |

### M24.01 · Admin login, admin roles and settings

**M24.01 · Admin login, admin roles and platform settings · MS1 · Core · M24 (`core.admin`) · depends on M01.01, M22.01 · tables `users`, `roles` (scope `platform`), `role_permissions`, `admin_role_assignments`, `admin_mfa`, `platform_settings` · no entity type**

**1. Description and user story**

Admins are ordinary registered users who have been given platform access. They sign in to `/admin` with mobile number, password and a time-based code from an authenticator app (TOTP); the second step is mandatory (Plan rule 12, AUD C-04). Super admins grant and remove platform roles and reset a lost authenticator. Platform settings, such as the OTP limits in Part 2a, are changed here with a reason and an audit trail, without a release.

As the product owner (Super admin), I want to give a colleague only the Operations role so that they can help farmers without changing settings. Example (sample): সুমি আক্তার already has an account; the super admin grants her Operations; she enrols her authenticator at her first sign-in.

As the product owner, I want to raise the OTP daily cap from 1,000 to 1,500 during the pilot launch week so that sign-ups are not blocked.

**2. Input fields**

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `mobile` | মোবাইল নম্বর / Mobile number | string | Y (login, grant) | BR-TXT-04; for a grant: an `active` user with a verified number | — | — | Lookup by `users.mobile_hash` | N |
| `password` | পাসওয়ার্ড / Password | string | Y (login) | 1–64 characters | — | — | Compared with `users.password_hash` | N |
| `totp_code` | যাচাই কোড / Verification code | string | Y (login, enrolment, step-up) | 6 digits after digit conversion; valid for the current, previous or next 30-second step; not used before | — | Per admin, per step | `admin_mfa.last_used_step` (addition) | N |
| `recovery_code` | রিকভারি কোড / Recovery code | string | Instead of `totp_code` | Format `XXXXX-XXXXX`; unused; matched against `admin_mfa.recovery_codes_hash` | — | — | The used hash is removed | N |
| `roles[]` | দায়িত্ব / Roles | multi-select | Y (grant) | Keys `super`, `operations`, `support`, `content`, `rollout`, `finance`, `verification` | — | (user, role) | `admin_role_assignments` | N |
| `reason` | কারণ / Reason | string | Y (grant, remove, MFA reset, setting change) | 10–250 characters after BR-TXT-01 | — | — | Audit `changes` | N |
| `setting_key` | সেটিং / Setting | select | Y (setting change) | A key declared in the settings registry (BR-M24.01-04) | — | — | `platform_settings.key` | N |
| `setting_value` | মান / Value | per definition | Y (setting change) | Type, minimum, maximum, list or pattern from the registry; Bangla digits accepted | Current value | — | `platform_settings.value` | N |

**3. Workflow and functional requirements**

Sign in (PG-D01):

1. The admin enters mobile number and password. The server checks the account is `active` and has platform access. A wrong number, a wrong password and a non-admin account all get the same answer (MSG-M24.01-01), so admin accounts cannot be discovered.
2. First sign-in: the page shows a QR code (`otpauth://totp/…`, issuer "HisabDali Admin") and the secret once. The admin enters a code from the authenticator; on success the server stores the encrypted secret, shows 10 recovery codes once, and stores their hashes.
3. Later sign-ins: the admin enters a code, or a recovery code if the phone is lost.
4. The session starts with the limits in BR-M24.01-01. If an IP allow-list is set, a request from any other address gets MSG-M24.01-11.

Step-up: the actions in BR-M24.01-02 need a code entered within the last 10 minutes; otherwise the panel asks for one first (MSG-M24.01-05).

Grant access (PG-D02, Super): enter the person's number → the server finds the account → choose roles → reason → save. The server sets `is_platform_admin = true`, writes the assignments and sends the security SMS NTF-13.

Remove access (PG-D02, Super): remove roles; when none is left, `is_platform_admin = false` and the person's admin sessions end. NTF-13 is sent.

Reset authenticator (PG-D02, Super): for another admin who lost the phone. The secret and recovery codes are cleared, sessions end, NTF-13 is sent; the next sign-in starts enrolment again. A super admin cannot reset their own authenticator; another super admin must do it.

Settings (PG-D03): settings are grouped (Account and OTP, SMS, Business, Location, Sync, Security, Retention, AI). Each row shows the value, the default, the allowed range and the last change. Editing asks for a reason; saving clears the settings cache.

Bootstrap: at the first deployment DevOps runs `php artisan admin:grant {mobile} --role=super` for the two people named in OI-01. The command is audited with actor `system`.

FR-M24.01-01. The system shall open the admin panel only to a user with `is_platform_admin = true` and at least one platform role, after password and TOTP.

FR-M24.01-02. TOTP shall follow RFC 6238: SHA-1, 6 digits, 30-second steps, accepting the previous, current and next step. A code shall be accepted only once (`last_used_step`).

FR-M24.01-03. The system shall issue 10 single-use recovery codes at enrolment, store only their hashes, and let the admin generate a new set after step-up.

FR-M24.01-04. After 5 consecutive wrong passwords or codes, the system shall block admin sign-in for that account for 15 minutes and audit each failure.

FR-M24.01-05. Admin sessions shall be server-side and end after 30 minutes without activity or 12 hours after sign-in [PROPOSED, OI-54].

FR-M24.01-06. The actions in BR-M24.01-02 shall require a code entered within the last 10 minutes.

FR-M24.01-07. R1 shall have exactly the seven seeded platform roles with the permissions in §2.4 and the keys defined in this SRS; admins cannot create platform roles in R1 [PROPOSED].

FR-M24.01-08. The system shall refuse an admin action that leaves fewer than 2 active super admins.

FR-M24.01-09. The system shall grant platform access only to an `active` user with a verified number, and shall send NTF-13 on every grant (roles added to an existing admin included [PROPOSED]), removal and authenticator reset.

FR-M24.01-10. Every platform setting shall be declared in a code registry with type, minimum, maximum, default, group and Bangla and English labels. The system shall refuse unknown keys and values outside the declared range.

FR-M24.01-11. A setting change shall require a reason, write an audit event with the old and new value, and take effect within 60 seconds.

FR-M24.01-12. An optional IP allow-list (`admin.ip_allowlist`, CIDR list; empty means any address) shall apply to the admin panel. The system shall refuse a list that does not contain the editing admin's own address.

FR-M24.01-13. Admin responses shall carry `Strict-Transport-Security`, a restrictive `Content-Security-Policy`, `X-Frame-Options: DENY` and `Cache-Control: no-store`.

FR-M24.01-14. Admin sessions and app or web sessions shall use separate guards; signing in to one never signs in to the other. Admin rights never apply in the business API.

**4. Business rules**

BR-M24.01-01. Admin security values [PROPOSED, OI-54]:

| `platform_settings` key | Value |
|---|---|
| `admin.session_idle_minutes` | 30 |
| `admin.session_absolute_hours` | 12 |
| `admin.step_up_minutes` | 10 |
| `admin.lock_after_failures` / `admin.lock_minutes` | 5 / 15 |
| `admin.ip_allowlist` | Empty (any address) |

BR-M24.01-02. Step-up actions: grant or remove access, reset an authenticator, new recovery codes, change a setting or the IP allow-list, reveal a full mobile number (M24.02), any use of `admin.business.view_books`, approve or unschedule a policy (M24.04), and change a module stage, retire a module, or add or remove pilot businesses (M24.10).

BR-M24.01-03. Super admin count. Example: A and B are the only super admins. A tries to remove B's Super role → refused with MSG-M24.01-07. After C is granted Super, the removal succeeds. When a super admin deletes their own account (M01.05), the deletion is not blocked; if fewer than 2 super admins remain, NTF-13 asks the remaining one to add another.

BR-M24.01-04. Settings registry example:

| Key | Type | Min | Max | Default | Group |
|---|---|---|---|---|---|
| `otp.max_per_mobile_hour` | integer | 1 | 10 | 3 | Account and OTP |
| `otp.daily_sms_cap` | integer | 100 | 100,000 | 1,000 | Account and OTP |
| `sms.daily_cap_segments` | integer | 100 | 200,000 | 2,000 | SMS |
| `admin.session_idle_minutes` | integer | 5 | 120 | 30 | Security |

Entering 20 for `otp.max_per_mobile_hour` is refused with MSG-M24.01-10. The registry lists every key from Part 2a and this part; Part 6 §9 and §10 give the consolidated list.

BR-M24.01-05. A platform admin who also farms uses the app with the same account like anyone else; admin rights never apply there (FR-M24.01-14).

BR-M24.01-06. TOTP window example: a code generated for the step 10:00:00–10:00:29 is accepted from 09:59:30 to 10:00:59. Once used at 10:00:10, the same code is refused at 10:00:20.

**5. Ledger and stock effect:** None.

**6. Status flow**

Platform access (derived from `is_platform_admin` and the assignments):

| From | To | Who | Condition | Side effects |
|---|---|---|---|---|
| (none) | `granted` | Super admin, or the bootstrap command | Active user with a verified number | NTF-13; enrolment at first sign-in |
| `granted` | `granted` (roles changed) | Super admin | FR-M24.01-08 | Next request uses the new roles; NTF-13 when roles are added [PROPOSED] |
| `granted` | `revoked` | Super admin | FR-M24.01-08 | Admin sessions end; NTF-13 |
| `revoked` | `granted` | Super admin | As for a grant | NTF-13 |

Authenticator (`admin_mfa`):

| From | To | Who | Condition | Side effects |
|---|---|---|---|---|
| `not_enrolled` | `enrolled` | The admin | A valid code for the new secret | Recovery codes shown once |
| `enrolled` | `not_enrolled` | Another super admin | Step-up and reason | Sessions end; NTF-13 |

**7. Permissions**

| Key | Label (BN / EN) | Default platform roles |
|---|---|---|
| `admin.admin_user.view` | অ্যাডমিনদের তালিকা দেখা / View admin users | Super |
| `admin.admin_user.update` | অ্যাডমিন দায়িত্ব দেওয়া বা সরানো / Grant or remove admin roles | Super |
| `admin.mfa.reset` | অন্য অ্যাডমিনের যাচাই app রিসেট / Reset another admin's authenticator | Super |
| `admin.setting.view` | প্ল্যাটফর্ম সেটিংস দেখা / View platform settings | Super, Operations, Rollout, Finance |
| `admin.setting.update` | প্ল্যাটফর্ম সেটিংস বদলানো / Change platform settings | Super |

**8. Messages** (admin panel)

| ID | Key | Bangla | English |
|---|---|---|---|
| MSG-M24.01-01 | `core.admin.login.failed` | মোবাইল নম্বর, পাসওয়ার্ড বা কোড ঠিক নেই | The mobile number, password or code is not correct |
| MSG-M24.01-02 | `core.admin.login.locked` | অনেকবার ভুল হয়েছে। {minutes} মিনিট পরে চেষ্টা করুন। | Too many wrong tries. Try again in {minutes} minutes. |
| MSG-M24.01-03 | `core.admin.mfa.enrol` | Authenticator app দিয়ে QR কোডটি scan করে ৬ অঙ্কের কোড দিন | Scan the QR code with an authenticator app and enter the 6-digit code |
| MSG-M24.01-04 | `core.admin.mfa.recovery_codes` | এই ১০টি কোড নিরাপদ জায়গায় রাখুন। প্রতিটি একবারই কাজ করবে। | Keep these 10 codes somewhere safe. Each works once. |
| MSG-M24.01-05 | `core.admin.step_up` | এই কাজের আগে আবার যাচাই কোড দিন | Enter your verification code again before this action |
| MSG-M24.01-06 | `core.admin.access.granted` | {name}-কে {roles} দায়িত্ব দেওয়া হয়েছে | {name} now has the roles {roles} |
| MSG-M24.01-07 | `core.admin.access.last_super` | কমপক্ষে ২ জন সুপার অ্যাডমিন থাকতে হবে | There must be at least 2 super admins |
| MSG-M24.01-08 | `core.admin.access.user_not_found` | এই নম্বরে কোনো সক্রিয় অ্যাকাউন্ট নেই। আগে app-এ অ্যাকাউন্ট খুলতে বলুন। | No active account has this number. Ask the person to sign up in the app first. |
| MSG-M24.01-09 | `core.admin.setting.saved` | {key} এখন {value}। ১ মিনিটের মধ্যে কার্যকর হবে। | {key} is now {value}. It takes effect within 1 minute. |
| MSG-M24.01-10 | `core.admin.setting.out_of_range` | {key}-এর মান {min} থেকে {max}-এর মধ্যে হতে হবে | {key} must be between {min} and {max} |
| MSG-M24.01-11 | `core.admin.ip_blocked` | এই নেটওয়ার্ক থেকে admin panel খোলা যাবে না | The admin panel cannot be opened from this network |
| MSG-M24.01-12 | `core.admin.session.expired` | অনেকক্ষণ কিছু করা হয়নি। আবার লগইন করুন। | You were inactive for a while. Please log in again. |
| MSG-M24.01-13 | `core.admin.ip_allowlist.self_lockout` | এই তালিকায় আপনার নিজের IP ({ip}) নেই; সংরক্ষণ করলে আপনি আটকে যাবেন | Your own IP ({ip}) is not in this list; saving it would lock you out |
| MSG-M24.01-14 | `core.admin.setting.changed_by_other` | {user} {time}-এ এই সেটিং বদলেছেন। আবার খুলে দেখুন। | {user} changed this setting at {time}. Reload and check. |

**9. Edge cases**

| Category | Case | Expected behaviour |
|---|---|---|
| Empty data | First deployment, no admin exists | The bootstrap command creates the two super admins (OI-01); the panel is unusable until then |
| Duplicates | A grant is submitted twice | The PK (user, role) prevents a second row; one audit event; one SMS (`dedupe_key` = grant ID) |
| Deleting a referenced record | An admin deletes their own user account (M01.05) | The deletion completes; access is revoked with the account; BR-M24.01-03 applies to super admins |
| Cancellation | The admin closes the enrolment page before confirming | The pending secret is discarded after 10 minutes; the next sign-in restarts enrolment |
| Concurrency | Two super admins edit the same setting at once | The second save is refused with MSG-M24.01-14 (check on `updated_at`) |
| 7 days offline | — | N/A: the admin panel works online only |
| Module disabled | — | N/A: `core.admin` is platform level and has no on/off switch |
| Permission removed | An Operations admin's role is removed while signed in | The next request re-reads the roles: pages for that role return 403 and the menu shrinks |
| Closed period | — | N/A: no business dates are involved |
| Mixed digits | TOTP "৪৮২৯১৫"; setting value "১৫০০" | Converted to ASCII before checking |
| Very large values | `otp.daily_sms_cap` set to 10,000,000 | Refused above the declared maximum 100,000 (MSG-M24.01-10) |

**10. API:** admin actions only; no public JSON API.

| Action | Page | Permission | Audit event |
|---|---|---|---|
| Sign in, enrol, use a recovery code | PG-D01 | — | `admin.auth.login`, `admin.auth.failed`, `admin.mfa.enrolled`, `admin.mfa.recovery_used` |
| Grant or remove roles | PG-D02 | `admin.admin_user.update` + step-up | `admin.access.granted`, `admin.access.revoked` |
| Reset authenticator | PG-D02 | `admin.mfa.reset` + step-up | `admin.mfa.reset` |
| New recovery codes | PG-D01 (own profile) | Step-up | `admin.mfa.recovery_regenerated` |
| Change a setting or the IP allow-list | PG-D03 | `admin.setting.update` + step-up | `admin.setting.updated` (key, old, new, reason) |
| Bootstrap | CLI `admin:grant` | Server access (DevOps) | `admin.access.granted` with actor `system` |

**11. Audit events:** as in the table above, plus `admin.auth.logout` and `admin.auth.session_expired`.

**12. AI:** No.

**13. Acceptance criteria**

AC-M24.01-01. Given সুমি has an active account and the Operations role but no authenticator, when she signs in with number and password, then she must scan the QR code and enter a valid code, she sees 10 recovery codes once, and the panel shows only the Operations pages.

AC-M24.01-02 (negative). Given an admin enters the right password and a wrong code 5 times in a row, when she tries a sixth time with the right code, then sign-in is refused with MSG-M24.01-02 for 15 minutes and 5 `admin.auth.failed` events exist.

AC-M24.01-03 (negative). Given exactly 2 super admins, when one removes the other's Super role, then the change is refused with MSG-M24.01-07.

AC-M24.01-04. Given `otp.daily_sms_cap` = 1,000, when a super admin changes it to 1,500 with reason "পাইলট শুরুর সপ্তাহ", then within 60 seconds the OTP cap check uses 1,500 and `admin.setting.updated` records 1,000 → 1,500 and the reason.

AC-M24.01-05 (negative). Given a code was accepted at 10:00:10, when the same code is entered again at 10:00:20, then it is refused.

---

### M24.02 · User and business management

**M24.02 · User and business management · MS1 · Core · M24 (`core.admin`) · depends on M24.01, M01.02 (user status), M01.05, M01.06, M02.01 (business status), M02.05 · tables `users`, `user_devices`, `personal_access_tokens`, `memberships`, `businesses`, `business_modules`, `account_security_requests`, `deletion_requests`, `consents` · no entity type**

**1. Description and user story**

Operations and Support admins find a user or a business, see its status, and lock, unlock, sign out, suspend or restore when needed. They see record counts but never a business's amounts, vouchers or balances unless they hold `admin.business.view_books`, which no role has by default (FR-M02.03-R05, OI-17).

As a support admin, I want to find a farmer by mobile number so that I can tell them why they cannot sign in. Example (sample): a farmer calls the helpline; support searches "০১৭১১-০০০০০১" and sees "৫ বার ভুল পাসওয়ার্ড; ০৯/১২/২০২৬ ০৯:১৯ পর্যন্ত বন্ধ".

As an operations admin, I want to suspend a business that sends abusive invites so that the abuse stops while its data stays safe.

**2. Input fields**

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `q` | খুঁজুন / Search | string | Y (search) | 2–100 characters after BR-TXT-01; read as a mobile number, a device code (4–5 characters, Crockford Base32), a UUID, or a name (BR-M24.02-01) | — | — | Query only | N |
| `filter[status]` | অবস্থা / Status | select | N | User or business statuses | All | — | Query only | N |
| `filter[business_type]` | ব্যবসার ধরন / Business type | select | N | Existing type | All | — | Query only | N |
| `filter[location_id]` | এলাকা / Area | uuid | N | A location (district or upazila) | — | — | Query only | N |
| `filter[created_from]`, `filter[created_to]` | তৈরির তারিখ / Created | date | N | from ≤ to | — | — | Query only | N |
| `reason` | কারণ / Reason | string | Y (every action) | 10–250 characters | — | — | Audit `changes` | N |
| `wipe_local_data` | ফোনের ডাটাও মুছুন / Also wipe phone data | bool | Y (force sign-out) | JSON `true` or `false` only | true | — | `user_devices.wipe_business_ids` or `revoked_at` mode | N |

**3. Workflow and functional requirements**

Users (PG-D04):

1. Search shows name, masked number, status, created date, last active date and number of businesses; 25 rows per page.
2. The detail page has tabs: প্রোফাইল (name, masked number, language, area, status and reason, failed sign-ins, `locked_until`), ডিভাইস (model, device code, app build, last seen, revoked), ব্যবসা (memberships with role and status), নিরাপত্তা অনুরোধ (M01.06), মুছে ফেলার অনুরোধ (M01.05), সম্মতি (consents with policy versions, M26.04), কার্যকলাপ (audit events with this user as actor, last 90 days).
3. Actions: lock, unlock, force sign-out, reveal the full number.

Businesses (PG-D05):

1. Search and filters show name, type, owner (masked), upazila, status, members, enabled modules, created date, last sync.
2. The detail page shows profile, members and roles, enabled modules with dates, each member device's last push and pull, record counts (parties, plots, crop cycles, vouchers), and a link to the business's audit log (M02.05).
3. Actions: suspend, restore. Book data stays hidden (FR-M24.02-09).

FR-M24.02-01. The system shall find a user by mobile number by computing the HMAC of the normalized number (BR-TXT-05), never by decrypting stored numbers.

FR-M24.02-02. Admin screens shall show mobile numbers masked. The full number shall be shown only through "সম্পূর্ণ নম্বর দেখুন", which needs `admin.user.reveal_mobile`, step-up and a reason, and is audited every time [PROPOSED, OI-55].

FR-M24.02-03. Lock shall set the user's status to `locked`, revoke every device with the wipe instruction (`DEVICE_REVOKED`, M01.02 status table), and show the admin the wipe warning first.

FR-M24.02-04. Unlock shall set the status to `active` and clear the failure counters; the user then signs in again.

FR-M24.02-05. Force sign-out shall end every device session without changing the status. With `wipe_local_data` the devices get `DEVICE_REVOKED`; without it their tokens expire (`TOKEN_EXPIRED`) and unsent entries are kept, as after a password reset (FR-M01.02-05).

FR-M24.02-06. Suspend shall set the business to `suspended`, after which every write returns `BUSINESS_SUSPENDED` while reads and export continue (§2.5). It shall increase `config_version` so the apps show the banner, and send NTF-11 to the owner and members.

FR-M24.02-07. Restore shall set the business to `active`, increase `config_version` and send NTF-11. Phones then send the entries they held (M25.01 status `held`).

FR-M24.02-08. An admin shall not lock, unlock, sign out or reveal the number of their own account.

FR-M24.02-09. No admin screen shall show vouchers, ledger lines, balances, stock values or party dues unless the admin holds `admin.business.view_books`. Record counts are allowed.

FR-M24.02-10. Every action shall need a reason and write an audit event with the admin, the subject and the reason.

FR-M24.02-11. R1 shall offer no export of user or business lists [PROPOSED].

FR-M24.02-12. A `closed` business (its owner deleted the account, M01.05) shall be shown read-only and cannot be restored in R1.

**4. Business rules**

BR-M24.02-01. How search reads `q`. Example inputs:

| Input | Read as | Match |
|---|---|---|
| "০১৭১১-০০০০০১" | Mobile number | Normalized to `+8801711000001`, HMAC, exact match on users |
| "K7Q2" | Device code | Exact match on `user_devices.device_code`; shows the device's user |
| "0193f1d2-…" | UUID | Exact match on user or business ID |
| "রহিম" | Name | Trigram match on users' and businesses' normalized names, best first |

A device code helps support when a farmer reads a document number such as `SL-26-K7Q2-0042` over the phone.

BR-M24.02-02. What each action does:

| Action | Status change | What the user sees | Message key (user side) |
|---|---|---|---|
| Lock | user → `locked` | Every phone wipes local data and goes to sign-in; sign-in refused | `core.account.login.locked` |
| Unlock | user → `active` | Can sign in again | — |
| Force sign-out, with wipe | none | Every phone wipes and goes to sign-in | — (`DEVICE_REVOKED`) |
| Force sign-out, without wipe | none | Every phone asks for the password; unsent entries are kept | `core.account.session.expired` |
| Suspend | business → `suspended` | Banner on every screen; reads work; writes refused; offline entries wait | `core.business.suspended` |
| Restore | business → `active` | Banner disappears; waiting entries are sent | — |

BR-M24.02-03. Suspension is for abuse, a legal request or a security incident. It is not a billing measure; R2's limited mode (M32.06) is separate.

BR-M24.02-04. Record counts are computed live and never include amounts. Example for "রহিম খামার": parties 14, plots 3, crop cycles 4, vouchers 212.

**5. Ledger and stock effect:** None. Suspension changes no data; it only blocks writes.

**6. Status flow:** No new status. The user statuses are in M01.02 and the business statuses in M02.01 (Part 2a). Transitions made here:

| From | To | Who | Condition | Side effects |
|---|---|---|---|---|
| user `active` | `locked` | Operations or Super | Reason; not own account | All devices `DEVICE_REVOKED` |
| user `locked` | `active` | Operations or Super | Reason | Counters cleared |
| business `active` | `suspended` | Operations or Super | Reason | `BUSINESS_SUSPENDED` on writes; `config_version` + 1; NTF-11 |
| business `suspended` | `active` | Operations or Super | Reason | `config_version` + 1; NTF-11 |

**7. Permissions**

| Key | Label (BN / EN) | Default platform roles |
|---|---|---|
| `admin.user.view` | ব্যবহারকারী দেখা / View users | Super, Operations, Support |
| `admin.user.update` | অ্যাকাউন্ট বন্ধ, খোলা ও সাইন আউট / Lock, unlock and sign out users | Super, Operations |
| `admin.user.reveal_mobile` | সম্পূর্ণ মোবাইল নম্বর দেখা / Reveal a full mobile number | Super, Operations, Support [PROPOSED, OI-55] |
| `admin.business.view` | ব্যবসা দেখা / View businesses | Super, Operations, Support |
| `admin.business.update` | ব্যবসা স্থগিত ও চালু / Suspend and restore businesses | Super, Operations |
| `admin.business.view_books` | ব্যবসার হিসাব দেখা / View a business's books | None by default (OI-17) |

**8. Messages** (admin panel)

| ID | Key | Bangla | English |
|---|---|---|---|
| MSG-M24.02-01 | `core.admin.user.locked` | {name}-এর অ্যাকাউন্ট বন্ধ করা হয়েছে | {name}'s account has been locked |
| MSG-M24.02-02 | `core.admin.user.unlocked` | {name}-এর অ্যাকাউন্ট আবার খোলা হয়েছে | {name}'s account has been unlocked |
| MSG-M24.02-03 | `core.admin.user.signed_out` | {name}-এর {n}টি ডিভাইস থেকে সাইন আউট করা হয়েছে | {name} has been signed out of {n} devices |
| MSG-M24.02-04 | `core.admin.user.wipe_warning` | ফোনের ডাটা মুছলে সেখানে না-পাঠানো এন্ট্রি হারিয়ে যেতে পারে। চালিয়ে যাবেন? | Wiping phone data may lose entries not yet sent from it. Continue? |
| MSG-M24.02-05 | `core.admin.user.self_action` | নিজের অ্যাকাউন্টে এই কাজ করা যাবে না | You cannot do this to your own account |
| MSG-M24.02-06 | `core.admin.user.mobile_revealed` | সম্পূর্ণ নম্বর দেখানো হলো; এটি audit log-এ লেখা হয়েছে | The full number is shown; this has been written to the audit log |
| MSG-M24.02-07 | `core.admin.business.suspended` | {business} স্থগিত করা হয়েছে। মালিক ও কর্মীদের জানানো হয়েছে। | {business} has been suspended. The owner and staff have been told. |
| MSG-M24.02-08 | `core.admin.business.restored` | {business} আবার চালু হয়েছে | {business} is active again |
| MSG-M24.02-09 | `core.admin.search.empty` | এই খোঁজে কোনো ব্যবহারকারী বা ব্যবসা পাওয়া যায়নি | No user or business matches this search |
| MSG-M24.02-10 | `core.admin.business.books_hidden` | ব্যবসার হিসাব দেখার অনুমতি আপনার নেই | You do not have permission to see this business's books |
| MSG-M24.02-11 | `core.admin.business.closed_read_only` | এই ব্যবসা বন্ধ হয়ে গেছে; শুধু দেখা যাবে | This business is closed; it can only be viewed |

**9. Edge cases**

| Category | Case | Expected behaviour |
|---|---|---|
| Empty data | Search with no match | MSG-M24.02-09 |
| Duplicates | Suspend clicked twice | The second sees `suspended` already; no change, one audit event, one NTF-11 |
| Deleting a referenced record | A user with a pending deletion request is locked | Allowed; the deletion still completes on its date (M01.05); the lock does not cancel it |
| Cancellation | The admin opens the suspend dialog and cancels | Nothing changes |
| Concurrency | One admin suspends while another restores the same business | Both run under a row lock; the later commit wins; both are audited; the page shows the final state with who and when |
| 7 days offline | A business is suspended while a staff phone is offline for 7 days | The phone works offline as usual. At sync, pull works and shows the banner; pushed ops are refused with `BUSINESS_SUSPENDED` and kept as `held`; after restore they are sent and applied |
| Module disabled | — | N/A: admin actions are not tied to a business's modules; the business detail shows module states read-only |
| Permission removed | A support admin (no `admin.user.update`) calls lock directly | 403; the button is hidden for that role |
| Closed period | — | N/A: suspension does not touch the lock date or the ledger |
| Mixed digits | Search "০১৭১১০০০০০১" | Normalized and matched like "01711000001" |
| Very large values | Search "রহিম" matches 5,000 users | Paged, 25 per page (up to 100); the admin is asked to add a filter |

**10. API:** admin actions only.

| Action | Page | Permission | Audit event |
|---|---|---|---|
| Search and view a user | PG-D04 | `admin.user.view` | — (viewing is not audited, except reveal) |
| Lock, unlock | PG-D04 | `admin.user.update` | `admin.user.locked`, `admin.user.unlocked` |
| Force sign-out | PG-D04 | `admin.user.update` | `admin.user.signed_out` (with `wipe_local_data`) |
| Reveal full number | PG-D04 | `admin.user.reveal_mobile` + step-up | `admin.user.mobile_revealed` |
| Search and view a business | PG-D05 | `admin.business.view` | — |
| Suspend, restore | PG-D05 | `admin.business.update` | `admin.business.suspended`, `admin.business.restored` |

**11. Audit events:** as in the table; each has the admin, the subject, the reason and the request ID.

**12. AI:** No.

**13. Acceptance criteria**

AC-M24.02-01. Given রহিম's number is 01711000001, when a support admin searches "০১৭১১-০০০০০১", then রহিম is the only result and the number is shown as "•••••••0001".

AC-M24.02-02 (negative). Given a support admin, when she submits a lock for রহিম, then the server answers 403 and রহিম's status is unchanged.

AC-M24.02-03. Given "রহিম খামার" is suspended, when Selim saves a sale online, then he gets `BUSINESS_SUSPENDED` and the banner; when he opens the party list, then it loads; and the owner and Selim have received NTF-11.

AC-M24.02-04 (offline). Given Selim's phone saved 3 entries offline while the business was suspended, when it syncs, then the 3 ops are `held`; and when an admin restores the business and the phone syncs again, then all 3 are applied.

AC-M24.02-05 (negative). Given an operations admin without `admin.business.view_books`, when she opens "রহিম খামার", then she sees counts (vouchers 212) and no amount anywhere on the page.

---

### M24.03 · Location and master data management

**M24.03 · Location and master data management · MS1 · Core · M24 (`core.admin`) · depends on M24.01, M03.01–M03.09, M04.01–M04.04, M31.06 · tables `locations`, `location_links`, `location_proposals`, `location_imports`, `items` (catalogue rows, `business_id IS NULL`), `units`, `unit_conversions`, `product_categories`, `entity_types` (activity types), `platform_settings` (`locations.version`, `master.version`) · no entity type of its own**

**1. Description and user story**

The admin side of M03 and M04: one place to browse, search, edit, import and export the platform's master data. The rules for each kind of data are in M03 and M04 (Part 2a). This feature adds what every master-data screen shares: lists, forms, "used by" counts, change notes, conflict checks, CSV export, and the version numbers that tell phones to refresh.

As a content admin, I want to add a new rice variety so that farmers can pick it without an app update. Example (sample): the admin adds "ব্রি ধান৮৯" under ধান with season রবি (বোরো).

As an operations admin, I want to see how many records use a village before I merge it so that I know who is affected.

**2. Input fields**

Fields shared by every master form (the resource fields themselves are in M03 and M04):

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `change_note` | পরিবর্তনের কারণ / Reason for change | string | Y (create, edit, archive, merge, retire) | 10–250 characters after BR-TXT-01 | — | — | Audit `changes` | N |
| `updated_at` | — (hidden) | timestamp | Y (edit) | Equals the row's current `updated_at` | — | — | Conflict check | N |
| `q` | খুঁজুন / Search | string | N | 1–100 characters after BR-TXT-01 | — | — | Query only | N |
| `per_page` | প্রতি পাতায় / Per page | select | N | 25, 50, 100 | 25 | — | Query only | N |
| `export_scope` | কী export হবে / Export scope | select | Y (export) | `all`, `filtered` | `filtered` | — | Job parameter | N |

**3. Workflow and functional requirements**

| Resource | Page | List columns | Filters | Actions | Rules |
|---|---|---|---|---|---|
| Locations | PG-D06 | Name BN/EN, type, geo code, parent path, status, valid from/to, used-by count | Type, parent, status, has coordinates | Create, edit, rename, move, merge, retire, import, export | M03.01–M03.05, M03.09 |
| Village proposals | PG-D07 | Name, proposed under, proposer (masked), date, nearby matches, status | Status, upazila | Approve, merge, reject | M03.07 |
| Crops and varieties | PG-D08 | Name BN/EN, crop or variety, parent crop, seasons, status, businesses using | Type, status, season | Create, edit, archive, export | M04.01 |
| Catalogue products | PG-D08 | Name, category, base unit, status, businesses using | Category, status | Create, edit, archive, export | M04.02 |
| Units and conversions | PG-D09 | Unit, dimension, factor, scope (platform, location, business, item), valid from | Dimension, scope | Create, add a new factor with a later `valid_from`, export | M04.03 |
| Categories | PG-D10 | Key, name BN/EN, parent, status | Status | Create, edit, archive | M04.02, M04.04 |
| Activity types | PG-D13 | Through entity types and field definitions | — | — | M31.06, M04.04 |

1. The admin opens a list, searches or filters, and opens a row.
2. Edit: the form validates with the same rules as the service (a shared Form Request), shows Bangla and English errors, and shows how Bangla text will be stored after normalization.
3. Archive, merge or retire: the dialog shows the live "used by" counts first.
4. Save: the server checks `updated_at`, saves, writes the audit event with old and new values and the change note, and increases the version number.
5. Export: a background job builds a UTF-8 CSV with BOM (so Excel shows Bangla) and keeps the file 24 hours; each download gets a new signed link valid 10 minutes (§3.0.16).

FR-M24.03-01. Every master list shall offer server-side search with Bangla normalization (BR-TXT-02), filters, sorting and 25, 50 or 100 rows per page.

FR-M24.03-02. Every master form shall use the same validation as the service and API that owns the data.

FR-M24.03-03. Before an archive, merge or retire, the system shall show the live "used by" counts (BR-M24.03-02). A row in use can only be archived, merged or retired; a row is deleted only if nothing refers to it.

FR-M24.03-04. Every create, edit, archive, merge and retire shall require a change note and write an audit event with the old and new values.

FR-M24.03-05. Every change to catalogue items, units, conversions, categories or activity types shall increase `master.version`; every location change increases `locations.version` (M03.06). The sync pull `config` block returns both (`master_version`, `locations_version`).

FR-M24.03-06. `GET /master/*` responses shall carry `ETag: "<master.version>"` and answer `304 Not Modified` to a matching `If-None-Match`.

FR-M24.03-07. The system shall refuse an edit whose `updated_at` differs from the stored one and show who changed the row and when.

FR-M24.03-08. CSV export shall be available for public master lists (locations, crops and varieties, catalogue products, units, categories) and never for village proposals or anything that holds personal data.

FR-M24.03-09. R1 shall have no bulk edit except the location import (M03.05) [PROPOSED].

FR-M24.03-10. A master change shall never rewrite business records: a renamed crop shows its new name everywhere, and an archived unit stays on the records that used it (M04 rules).

**4. Business rules**

BR-M24.03-01. Version example: `master.version` is 41. The admin adds "ব্রি ধান৮৯" → 42. A phone's next pull reports `master_version` 42; the app calls `GET /master/crops?include=varieties` with `If-None-Match: "41"` and gets 200 with the new list. A phone already at 42 gets 304.

BR-M24.03-02. What "used by" counts:

| Resource | Counted references |
|---|---|
| Location | Businesses, assets, parties, users, stock locations, open proposals under it, child locations |
| Crop or variety | Business item copies (`catalog_item_id`), crop cycles (`operations` with that crop) |
| Catalogue product | Business item copies |
| Unit | Items using it as base unit, conversions, voucher lines, stock movements |
| Category | Items in it, child categories |

BR-M24.03-03. Who may change what follows §2.4: locations by Super and Operations; proposals by Super, Operations and Verification; items, units and categories by Super and Content.

BR-M24.03-04. The normalization preview shows the stored form while the admin types. Example: a name typed with the legacy khanda-ta sequence (ত + ্ + ZWJ) is previewed with ৎ (BR-TXT-01).

**5. Ledger and stock effect:** None. Changing a unit factor never changes posted quantities, because each record stores the factor it used (M04.03).

**6. Status flow:** No new status. Location statuses are in §3.3.0 (Part 2a); items, units and categories use `active` ⇄ `archived` (M04).

**7. Permissions**

Keys from Part 2a (`admin.location.view`, `.create`, `.update`, `.import`; `admin.location_proposal.view`, `.approve`; `admin.master.view`, `.create`, `.update`), plus:

| Key | Label (BN / EN) | Default platform roles |
|---|---|---|
| `admin.location.export` | এলাকার তালিকা export / Export locations | Super, Operations |
| `admin.master.export` | মাস্টার ডাটা export / Export master data | Super, Content |

**8. Messages** (admin panel)

| ID | Key | Bangla | English |
|---|---|---|---|
| MSG-M24.03-01 | `core.admin.master.saved` | {name} সংরক্ষিত হয়েছে। ফোনগুলো পরের sync-এ নতুন তালিকা পাবে। | {name} has been saved. Phones get the new list at their next sync. |
| MSG-M24.03-02 | `core.admin.master.in_use` | {name} এখন {count}টি জায়গায় ব্যবহার হচ্ছে; মুছে ফেলা যাবে না, শুধু বন্ধ করা যাবে | {name} is used in {count} places; it cannot be deleted, only archived |
| MSG-M24.03-03 | `core.admin.master.changed_by_other` | {user} {time}-এ এটি বদলেছেন। আবার খুলে দেখুন। | {user} changed this at {time}. Reload and check. |
| MSG-M24.03-04 | `core.admin.master.note_required` | পরিবর্তনের কারণ লিখুন (১০–২৫০ অক্ষর) | Give a reason for the change (10–250 characters) |
| MSG-M24.03-05 | `core.admin.master.export_ready` | CSV ফাইল তৈরি হয়েছে: {rows}টি সারি | The CSV file is ready: {rows} rows |
| MSG-M24.03-06 | `core.admin.master.normalized_preview` | এভাবে সংরক্ষণ হবে: {text} | It will be saved as: {text} |
| MSG-M24.03-07 | `core.admin.master.empty_list` | এখানে এখনো কিছু নেই | Nothing here yet |

**9. Edge cases**

| Category | Case | Expected behaviour |
|---|---|---|
| Empty data | A newly approved upazila has no unions yet | The list shows MSG-M24.03-07; the app picker shows the upazila with no children |
| Duplicates | The admin adds a variety whose normalized name already exists under the same crop | Refused with `core.validation.unique` (catalogue name rule, Part 2a change 14) |
| Deleting a referenced record | Delete unit "বস্তা" used by 120 voucher lines | Refused with MSG-M24.03-02; archive is offered |
| Cancellation | The admin leaves a form without saving | The browser warns about unsaved changes; nothing is saved and no version changes |
| Concurrency | Two content admins edit the same variety | The later save is refused with MSG-M24.03-03 |
| 7 days offline | A phone is offline while `master.version` rises 3 times | Its next pull sees the latest version and downloads the lists once |
| Module disabled | — | N/A: master data is platform level; a business's module states do not affect admin screens |
| Permission removed | A content admin loses `admin.master.update` | Edit buttons disappear on reload; a direct submit gets 403 |
| Closed period | — | N/A: master data has no business date; see section 5 for unit factors |
| Mixed digits | Geo code "৩০" or factor "৪০" typed with Bangla digits | Converted to ASCII before validation |
| Very large values | Export of 100,000 villages | Runs as a background job; the file is kept 24 hours and each download gets a new 10-minute link (MSG-M24.03-05, §3.0.16) |

**10. API**

Admin actions:

| Action | Page | Permission | Audit event |
|---|---|---|---|
| Create, edit, archive locations | PG-D06 | `admin.location.create`, `.update` | `admin.location.created`, `.updated`, `.archived` |
| Export locations | PG-D06 | `admin.location.export` | `admin.location.exported` |
| Create, edit, archive items, units, categories | PG-D08–D10 | `admin.master.create`, `.update` | `admin.master.created`, `.updated`, `.archived` (with `resource`) |
| Export master data | PG-D08–D10 | `admin.master.export` | `admin.master.exported` |

Phone and web side:

```
GET /master/crops?include=varieties          token; header If-None-Match: "41"
← 304 (no body)                              when master.version is still 41
← 200 [ … ]  with header ETag: "42"          after the change
```

The import, merge, retire and proposal actions keep the audit events given in M03.

**11. Audit events:** as in the table; each carries `change_note`, old and new values, and the version number after the change.

**12. AI:** No.

**13. Acceptance criteria**

AC-M24.03-01. Given `master.version` 41, when a content admin adds "ব্রি ধান৮৯" with a change note, then `master.version` is 42, the audit event holds the note, and a phone's next pull reports `master_version` 42 and downloads the crop list once.

AC-M24.03-02 (negative). Given unit "বস্তা" is used by 120 voucher lines, when an admin tries to delete it, then MSG-M24.03-02 is shown with count 120 and the unit still exists.

AC-M24.03-03 (concurrency). Given two admins opened the same variety, when the second saves after the first, then the second save is refused with MSG-M24.03-03 and the first change is kept.

AC-M24.03-04. Given a crops export, when the CSV is opened in Excel, then Bangla names display correctly (UTF-8 with BOM) and the file has no personal data.

---

## 3.8 M25 · Offline Sync (`core.sync`) — MS1 part

| Item | Value |
|---|---|
| Release and milestone | R1 · MS1 (M25.01, M25.07). M25.02, M25.03, M25.05 and M25.06 are MS2 (Part 3). M25.04 is MS3 (Part 4). |
| Actors | Every app user; System |
| Depends on | M01.02 (sign-in), M02.03 (membership, wipe), M31.04 (module check), M31.05 (menu), M31.06 (field definitions) |
| Tables | Server: `user_devices`, `sync_batches`, `sync_op_results`, `sync_changes`, `app_versions`. Phone: the local databases in M25.01. |
| Connectivity | This module is what lets the app work without internet |
| Switch off | Never (always on, §2.2) |

**Why part of sync is in MS1.** The MS1 exit condition (Plan §11) says that switching a module on or off must be respected by "API, menu and sync", and Part 2a already sends village proposals (M03.07) and items (M04.02) through sync. The retrying queue (M25.02) and the full change feed (M25.05) are MS2. This part therefore builds a minimal push and pull in MS1 as part of M25.01, using the §3.0.6 contract, and MS2 completes it. Approval of this move is OI-49.

### M25.01 · Local database and client-side ID

**M25.01 · Local database and client-side ID · MS1 · Core · M25 (`core.sync`) · depends on M01.02, M02.03, M31.04, M31.05, M31.06 · phone tables (Drift on SQLite); server tables `user_devices`, `sync_batches`, `sync_op_results`, `sync_changes` · no entity type**

**1. Description and user story**

The phone keeps its own encrypted database so the farmer can work for at least 7 days without internet. A record made on the phone gets its permanent ID (UUIDv7) and, for documents, its final number on the phone. Each change is saved together with an outbox operation in one local transaction, so nothing is half-saved, and nothing is lost when the app closes, the battery dies or the app is updated. A minimal sender and downloader move the MS1 data (OI-49).

As a farmer in a char area with no network for a week, I want every entry to stay on my phone until it can be sent so that I never have to write it again. Example (sample): on Monday রহিম records a new rice variety and proposes the village "নতুন চর" without internet; the phone's battery dies; on Tuesday the app opens and both are there, marked "পাঠানো হয়নি"; on Thursday at the bazar they are sent.

**2. Input fields** (there is no user form; these are the fields every locally created record and outbox operation carries)

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `id` | — | uuid (v7) | Y | Generated on the phone at creation (FR-ID-02) | — | Platform, per entity | Local primary key; becomes the server primary key | Y |
| `number` | নম্বর / Number | string | Y for numbered documents | Format in §3.0.10, from the local sequence | — | Per business | Local and server column | Y |
| `device_time` | — | timestamp with offset | Y | The phone clock at saving | Now | — | Record and op | Y |
| `op_id` | — | uuid (v7) | Y | A valid UUIDv7 (FR-ID-01), generated on the phone for each op | — | Platform | Outbox | Y |
| `entity` | — | string | Y | An entity registered by a module manifest (M31.01) | — | — | Outbox | Y |
| `action` | — | enum | Y | `create`, `update`, `reverse`, `archive` (§3.0.6) | — | — | Outbox | Y |
| `base_version` | — | integer | Y for `update` | The record's `version` when editing began | — | — | Outbox | Y |
| `payload` | — | JSON | Y | Same body as the online API; at most 256 KB | — | — | Outbox (encrypted database) | Y |
| `payload_schema` | — | integer | Y | The app's API payload version (M25.07) | Constant of the build | — | Outbox | Y |
| `depends_on` | — | uuid list | N | `op_id`s of unsent ops that created records this op refers to | Computed | — | Outbox | Y |
| `local_seq` | — | integer | Y | Increasing number in the business database | Auto | Per business database | Outbox order | Y |

**3. Workflow and functional requirements**

Install and first download:

1. On first launch the app creates `device_uuid` in secure storage and the common database.
2. Sign-in (M01.02) returns the device code, which the app stores.
3. When the user opens a business for the first time, the app creates that business's database and downloads, page by page: the business configuration (menu, permissions, enabled modules, versions), field definitions and entity types, master lists, accounts, business items, ledger entries for the ledger views (M13.01), and the location bundle of the business's upazila. The business opens as soon as the first four are in; the rest continues with a progress bar (BR-M25.01-07).

Saving without internet:

1. The user saves a form. In one SQLite transaction the app writes the record (local state `pending`), takes the next document number if the record has one, writes the outbox op with its `depends_on`, and updates the counters.
2. The screen shows `core.sync.saved_offline` (§3.0.13) and the header badge ⟳ with the number of unsent entries.

Sending (MS1 minimal sender; timed retry and background work are M25.02):

1. When the app starts, when the network comes back, and when the user taps "এখন পাঠান" on PG-A66, the app takes up to 100 ops in `local_seq` order whose dependencies are already applied, and calls `POST /sync/push`.
2. Each result updates its op (section 6): `applied`, `replayed` and `flagged` mark the record as sent and store server values; `rejected` puts it in Not sent with the message, except the answers of FR-M25.04-06, which put it in `conflict` (M25.04); conditions in BR-M25.01-06 put it on hold; a different `record.id` triggers the ID remap (BR-M25.01-04).
3. The app then calls `GET /sync/pull` with its stored cursor and applies the changes and the `config` block.

Wipe: `DEVICE_REVOKED` deletes every business database, every key and the user's data in the common database. A business listed in `wipe_business_ids` is first pushed (ops made before removal are accepted for 72 hours, M02.03), then its database file and key are deleted. Log out follows FR-M01.02-08.

FR-M25.01-01. The phone shall store data in SQLite through Drift, encrypted with SQLCipher (AES-256) from the first release, one random key per database file, kept in Android Keystore-backed secure storage. Keys never leave the phone [PROPOSED].

FR-M25.01-02. The phone shall keep one common database per signed-in user and one database per business per user (`u_<user_id>/b_<business_id>.db`), so that wiping one business deletes one file and its key.

FR-M25.01-03. Every record created on the phone shall get a UUIDv7 at creation as its permanent ID. IDs shall never be reused or changed, except by the server's ID remap (BR-M25.01-04).

FR-M25.01-04. A save shall write the record, its document number and its outbox op in one local transaction; after a crash either all of them exist or none.

FR-M25.01-05. The phone shall assign document numbers at saving from a local sequence per (business, prefix, fiscal year), with its device code (§3.0.10). Numbers are unique, not gap-free: a discarded op leaves a gap [PROPOSED, OI-15].

FR-M25.01-06. The phone shall send ops in `local_seq` order and never before the ops in their `depends_on` are applied.

FR-M25.01-07. The outbox and unsent records shall survive closing the app, restarting the phone and updating the app. No local migration may delete or rewrite outbox rows (M25.07).

FR-M25.01-08. The phone shall store `device_time` with its offset on every record and op; the server stores `server_time` on receipt (§3.0.8).

FR-M25.01-09. The app shall warn when the phone clock differs from the server's `Date` header by more than 5 minutes, and shall keep working.

FR-M25.01-10. The app shall warn when free storage falls below 100 MB and shall block new entries, but not viewing or sending, below 20 MB [PROPOSED].

FR-M25.01-11. The app shall exclude its databases and keys from Android backup [PROPOSED].

FR-M25.01-12. In MS1 the server shall provide `POST /sync/push` and `GET /sync/pull` as in §3.0.6 for the MS1 entities: push `location_proposal` and `item`; pull `business_config`, `field_definition`, `account`, `item`, `ledger_entry` and `location_proposal`. Every op and every pulled entity shall pass the module and permission checks of M31.04 [PROPOSED, OI-49].

FR-M25.01-13. The server shall record every push in `sync_batches` and `sync_op_results`, and shall update `user_devices.last_push_at` and `last_pull_at` (additions).

FR-M25.01-14. The phone shall hold at least 7 days of entries without loss; the test in BR-M25.01-05 proves it.

FR-M25.01-15. The phone shall never compute a total that is posted. Local screens may add numbers for display only; the server computes every posted amount (Plan offline and AI rules).

**4. Business rules**

BR-M25.01-01. A UUIDv7 holds a 48-bit millisecond time and random bits; the app uses a monotonic counter within one millisecond. The time part is never used by any rule, because phone clocks can be wrong. Example: `0193f1c2-7a10-7c3e-9b21-5d0e8f7a1b22`.

BR-M25.01-02. Dependencies. An op depends on every unsent op that created a record it refers to. Example: op 1 proposes village "নতুন চর"; op 2 adds variety "কালিজিরা" (no dependency); op 3, in MS2, saves a plot in "নতুন চর" and depends on op 1. If op 1 is rejected, op 3 returns `DEPENDENCY_REJECTED` and both stay in Not sent.

BR-M25.01-03. Local op states are in section 6. The header badge counts `pending`, `sending`, `held`, `stuck` (M25.02) and `rejected`.

BR-M25.01-04. ID remap. When a result returns a `record.id` different from the op's `id` (catalogue adoption, BR-M04.02-03; duplicate village proposal, FR-M03.07-03), the app replaces the old ID in every local table and in unsent op payloads in one transaction, and keeps a remap row so late references still resolve. Example: offline item `…i77` (a copy of catalogue ইউরিয়া) comes back as `…i40`; local purchase lines and their unsent ops now refer to `…i40`.

BR-M25.01-05. Sizing. 7 days × 200 ops a day = 1,400 ops; at most 4 KB each = at most 5.6 MB, far below the storage warning. The test seeds 1,400 ops on a 2 GB RAM Android 8 phone (FR-UI-10), restarts the app twice, updates it once, and checks that all are sent in order.

BR-M25.01-06. Held, not failed. A result with `MODULE_DISABLED`, `BUSINESS_SUSPENDED`, `TOKEN_EXPIRED` or `APP_VERSION_UNSUPPORTED` puts the op in `held`. Held ops are not shown as errors; they are sent again automatically when the condition clears (module enabled, business restored, user signed in, app updated) [PROPOSED]. A missing consent never holds ops: sync is exempt from `CONSENT_REQUIRED` (FR-M26.04-06).

BR-M25.01-07. First download order: business config → field definitions and entity types → master lists → accounts (the business opens here) → items → ledger entries → location bundle.

BR-M25.01-08. Size limits: one op at most 256 KB; one batch at most 100 ops and 1 MB (§3.0.6). Photos never travel inside ops (§3.0.16).

**5. Ledger and stock effect:** None on the phone. Ops that carry money or stock are posted by the server when they arrive (M13.11), never by the phone.

**6. Status flow** (local outbox op)

| From | To | Who | Condition | Side effects |
|---|---|---|---|---|
| (new) | `pending` | App | Record saved | Badge + 1 |
| `pending` | `sending` | Sender | Online; dependencies applied | — |
| `sending` | `done` | Server result `applied`, `replayed` or `flagged` | — | Record marked sent; flags shown on the record; badge − 1; the op is kept with its payload for `sync.done_keep_days` (7) [PROPOSED, OI-143] |
| `sending` | `done` | Server result `applied` with `merged_fields` | Clean merge (M25.04) | Local record replaced by the merged copy; MSG-M25.04-05 |
| `sending` | `done` (superseded) | Server result | `INVALID_TRANSITION` on a reverse of a reversed voucher, or `applied` with `noop` (M25.04) | MSG-M25.04-06 or -13; nothing asked |
| `done` | `pending` | App | The pull `config` shows a higher `restore_epoch` and the op's server receipt time is on or after `resend_since` (FR-M26.02-12) [PROPOSED, OI-143] | Sent again in its original order |
| `done` | (deleted) | App | `sync.done_keep_days` (7) have passed since it was applied [PROPOSED, OI-143] | Op and payload removed |
| `sending` | `pending` | Sender | Network failure or timeout | Tried again later (M25.02 sets the timing) |
| `sending` | `held` | Server result | Codes in BR-M25.01-06 | Waits |
| `held` | `pending` | App | The condition cleared | — |
| `sending` | `conflict` | Server result | `VERSION_CONFLICT` and the other answers of FR-M25.04-06 (M25.04) | Listed under "মেলাতে হবে"; dependent ops wait; `open_conflicts` + 1 |
| `conflict` | `resolved` | User who made it | Keeps only the current values (M25.04) | Local record replaced by the server copy; dependents continue |
| `conflict` | `pending` | User who made it | Keeps some own values, `recreate` or `keep` (M25.04) | A new or changed op is queued with `resolves_op_id`; the old op closes as `resolved` |
| `conflict` | `discarded` | User who made it, or the Owner on that phone | Confirmed with MSG-M25.01-09 (M25.04) | Local record removed or replaced by the server copy; dependents asked (MSG-M25.01-13) |
| `sending` | `rejected` | Server result | `VALIDATION_FAILED`, `ID_CONFLICT`, `DEPENDENCY_REJECTED`, `FORBIDDEN`, `UNKNOWN_FIELD`, except the answers that FR-M25.04-06 sends to `conflict` | Shown on PG-A66 Not sent |
| `rejected` | `pending` | User | Corrected the record and tapped resend | The corrected op gets a new `op_id`; the record keeps its ID (FR-M25.03-12) |
| `rejected` | `discarded` | User who made it, or the Owner | Confirmed with MSG-M25.01-09 | Local record removed; its number becomes a gap |
| any | (deleted) | App | Wipe or log out | Database file deleted |

From MS2, M25.02 adds the state `stuck`: an op that gets `SERVER_ERROR` 5 times becomes `stuck`, is retried every 6 hours and when the user retries, and can be discarded (Part 3a FR-M25.02-04; its rows are in M25.02 §6).

**7. Permissions:** No new key. Each op is checked against the permission of its own action (FR-M02.03-02); pulled data is limited to what the user's role may view (§3.0.6 scope).

**8. Messages**

| ID | Key | Bangla | English |
|---|---|---|---|
| MSG-M25.01-01 | `core.sync.pending_count` | {n}টি এন্ট্রি এখনো পাঠানো হয়নি | {n} entries are not sent yet |
| MSG-M25.01-02 | `core.sync.all_sent` | সব এন্ট্রি পাঠানো হয়েছে | All entries have been sent |
| MSG-M25.01-03 | `core.sync.rejected` | {n}টি এন্ট্রি পাঠানো যায়নি। দেখে ঠিক করুন। | {n} entries could not be sent. Please check and correct them. |
| MSG-M25.01-04 | `core.sync.held_module` | "{module}" বন্ধ থাকায় {n}টি এন্ট্রি অপেক্ষায় আছে। চালু হলে নিজে থেকেই যাবে। | {n} entries are waiting because "{module}" is turned off. They will go by themselves when it is on again. |
| MSG-M25.01-05 | `core.sync.clock_wrong` | ফোনের সময় ঠিক নেই ({minutes} মিনিট পার্থক্য)। ফোনের Settings থেকে সময় ঠিক করুন। | The phone's clock is wrong by {minutes} minutes. Please correct it in the phone's settings. |
| MSG-M25.01-06 | `core.sync.storage_low` | ফোনে জায়গা কম ({mb} MB)। কিছু ছবি বা app মুছে জায়গা করুন। | The phone is low on space ({mb} MB). Delete some photos or apps to make room. |
| MSG-M25.01-07 | `core.sync.storage_full` | ফোনে জায়গা নেই। নতুন এন্ট্রির আগে জায়গা খালি করুন। আগের এন্ট্রি নিরাপদ আছে। | The phone is full. Free some space before new entries. Your earlier entries are safe. |
| MSG-M25.01-08 | `core.sync.first_download` | প্রথমবার ডাটা নামানো হচ্ছে: {percent}% | Downloading data for the first time: {percent}% |
| MSG-M25.01-09 | `core.sync.discard_confirm` | এই এন্ট্রি ফোন থেকে মুছে যাবে, আর কখনো পাঠানো যাবে না। মুছবেন? | This entry will be removed from the phone and can never be sent. Remove it? |
| MSG-M25.01-10 | `core.sync.db_error` | ফোনের ডাটা খুলতে সমস্যা হয়েছে। app বন্ধ করে আবার খুলুন। না হলে সাপোর্টে জানান (কোড: {trace})। | The phone's data could not be opened. Close and reopen the app. If it continues, contact support (code: {trace}). |
| MSG-M25.01-11 | `core.sync.business_wiped` | "{business}" থেকে আপনাকে সরানো হয়েছে, তাই এই ফোন থেকে সেই ব্যবসার ডাটা মুছে ফেলা হলো | You were removed from "{business}", so its data has been deleted from this phone |
| MSG-M25.01-12 | `core.sync.op_too_large` | এন্ট্রিটি অনেক বড়। কয়েকটি ভাগে দিন। | This entry is too large. Please split it into smaller entries. |
| MSG-M25.01-13 | `core.sync.depends_warning` | এর উপর আরও {n}টি এন্ট্রি নির্ভর করে। এটি মুছলে সেগুলোও মুছতে বা বদলাতে হবে। | {n} other entries depend on this one. Removing it means removing or changing them too. |

**9. Edge cases**

| Category | Case | Expected behaviour |
|---|---|---|
| Empty data | The first download stops at 40% when the network drops | The business opens only if config, definitions, master lists and accounts are in; otherwise PG-A66 shows MSG-M25.01-08 and continues when online |
| Duplicates | A push succeeds but the response is lost; the app sends the same ops again | The server returns the stored results (M25.03); one record each. `replayed` appears only when the op's stored result has expired and the record check of FR-ID-03 finds the record |
| Deleting a referenced record | The user tries to discard a rejected proposal that a plot op depends on | MSG-M25.01-13 first; the proposal cannot be discarded alone; the user removes or edits the dependent ops |
| Cancellation | The app is killed in the middle of a save | The SQLite transaction rolls back; no record, no op, no number used |
| Concurrency | Two phones adopt catalogue "ইউরিয়া" offline | The server keeps one business copy (BR-M04.02-03); the second phone remaps its local ID (BR-M25.01-04) |
| Concurrency | Two quick saves on the same phone | SQLite serializes them; the sequence row is updated inside each transaction, so the numbers differ |
| 7 days offline | 1,400 ops over 7 days, two restarts and one app update | All present; sent in order within one session online (14 batches of 100) |
| Module disabled | The owner switches off `agri.labor` while a staff phone holds 5 attendance ops (MS2 onwards) | Results `MODULE_DISABLED` → `held` with MSG-M25.01-04; sent automatically if the module is switched on again |
| Permission removed | A data-entry user loses `core.master.item.create` while 2 item ops are unsent | Results `FORBIDDEN` → Not sent; ops that depend on them get `DEPENDENCY_REJECTED`; the user may ask the owner or discard them |
| Closed period | Ops dated before a lock date set meanwhile | Applied and posted late (BR-M13.11-04); the record shows the `posted_late` flag |
| Mixed digits | An amount typed "১২,৫০০.৫" | Normalized to "12500.50" before the op is written (BR-TXT-03) |
| Very large values | One entry would make a 400 KB op | Refused on the phone before saving with MSG-M25.01-12 |

**10. API** (MS1 minimal sync; the full contract and all entities follow in M25.05, Part 3)

```
POST /sync/push                                  token; header X-App-Build ≥ min_push_build (M25.07)
→ { "batch_id": "0193f1d5-…-b001", "device_id": "0193f0aa-…-0777", "app_build": 120,
    "ops": [
      { "op_id": "0193f1d5-…-0001", "business_id": "…f001", "entity": "location_proposal", "action": "create",
        "id": "0193f1d5-…-l001", "base_version": null, "device_time": "2026-12-07T09:10:00+06:00",
        "payload_schema": 3, "depends_on": [],
        "payload": { "name_bn": "নতুন চর", "parent_id": "…union-17", "type": "village" } },
      { "op_id": "0193f1d5-…-0002", "business_id": "…f001", "entity": "item", "action": "create",
        "id": "0193f1d5-…-i077", "base_version": null, "device_time": "2026-12-07T09:12:00+06:00",
        "payload_schema": 3, "depends_on": [],
        "payload": { "item_type": "crop_variety", "name_bn": "কালিজিরা", "parent_item_id": "…cat-dhan" } } ] }
← 200 { "results": [
      { "op_id": "0193f1d5-…-0001", "status": "applied", "record": { "id": "0193f1d5-…-l001", "status": "proposed" } },
      { "op_id": "0193f1d5-…-0002", "status": "flagged", "flags": ["duplicate_name"], "record": { "id": "0193f1d5-…-i077" } } ] }
Errors (whole request): UNAUTHENTICATED, TOKEN_EXPIRED, DEVICE_REVOKED, APP_VERSION_UNSUPPORTED, VALIDATION_FAILED (batch over limits)

GET /sync/pull?business_id=…f001&cursor=&limit=500   token
← 200 { "changes": [ { "entity": "account", "action": "upsert", "record": { "id": "…a1010", "code": "1010", "…": "…" } } ],
        "next_cursor": "seq:18342", "has_more": true,
        "config": { "menu_version": 7, "field_definitions_version": 12, "master_version": 42, "locations_version": 5,
                    "enabled_modules": ["core.account", "…", "agri.farm"], "consent_required": [],
                    "resync_entities": [], "server_time": "2026-12-09T10:00:00+06:00" } }
Errors: NOT_FOUND (not a member), TOKEN_EXPIRED. `CONSENT_REQUIRED` is never returned by push or pull (FR-M26.04-06).
```

**11. Audit events:** `core.sync.batch.received` (device, counts by result; no payloads), `core.sync.device.wiped` (written when a phone confirms a wipe). Each applied op is audited by its own feature's event.

**12. AI:** No. AI drafts are online only and never enter the outbox (Plan AI rule).

**13. Acceptance criteria**

AC-M25.01-01 (offline). Given the phone is offline, when রহিম adds variety "কালিজিরা" and the phone restarts, then the variety and its op are still there; after sync the server record has the same `id` the phone created.

AC-M25.01-02 (negative). Given a save is in progress, when the app process is killed before commit, then the local database has neither the record nor the op, and the next document number is still free.

AC-M25.01-03. Given a batch was applied but its response was lost, when the app sends the same batch again, then every result is returned exactly as first stored (FR-M25.03-01, BR-M25.03-01) and the server has one record per op.

AC-M25.01-04 (offline). Given 1,400 ops created over 7 days with two restarts and one app update, when the phone goes online, then all 1,400 are applied in `local_seq` order and the badge shows 0.

AC-M25.01-05. Given 5 ops were `held` with `MODULE_DISABLED`, when the owner switches the module on and the phone pulls the new config, then the 5 ops are sent without user action and applied.

AC-M25.01-06 (negative). Given a copy of a business database file taken from the phone, when it is opened without the key, then it cannot be read; and the file is not part of Android backup.

---

### M25.07 · App version check, local database upgrade and force update

**M25.07 · App version check, local database upgrade and force update · MS1 · Core · M25 (`core.sync`) · depends on M24.01, M25.01 · tables `app_versions`, `user_devices` (`app_build`, `local_schema_version`); phone database schema version · no entity type**

**1. Description and user story**

Every app request carries its build number. The server tells an old app to update; the app upgrades its local database without losing unsent entries; rollout admins set the minimum and latest builds on PG-D17. Work without internet continues on an old build; its entries are sent after the update [PROPOSED, OI-56].

As a farmer, I want the app to update without losing what I entered offline so that I can trust it. Example (sample): রহিম has 12 unsent entries on build 120. Build 125 becomes the minimum. He updates from Play Store; the app upgrades its database from schema 7 to 8 and sends the 12 entries.

As a rollout admin, I want to stop builds older than 125 because they have a sync bug, without stranding entries on those phones.

**2. Input fields** (admin, PG-D17)

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `platform` | প্ল্যাটফর্ম / Platform | select | Y | `android`, `web` | — | PK | `app_versions.platform` | N |
| `min_supported_build` | সর্বনিম্ন চালু সংস্করণ / Minimum supported build | integer | Y | 1–1,000,000; ≤ `latest_build`; ≥ `min_push_build` | Current value | — | Column | N |
| `min_push_build` | এন্ট্রি পাঠাতে সর্বনিম্ন সংস্করণ / Minimum build that may send entries | integer | Y | 1–1,000,000; ≤ `min_supported_build` | Equal to `min_supported_build` | — | Column (addition) | N |
| `latest_build` | সর্বশেষ সংস্করণ / Latest build | integer | Y | 1–1,000,000; ≥ `min_supported_build` | Current value | — | Column | N |
| `message_bn`, `message_en` | বার্তা / Message | text | Y | 10–300 characters each | Standard text (MSG-M25.07-01) | — | Columns | N |
| `store_url` | স্টোরের লিংক / Store link | url | Y (android) | `https://` URL | — | — | Column | N |
| `reason` | কারণ / Reason | string | Y | 10–250 characters | — | — | Audit | N |

On the phone, every request sends `X-App-Build` (§3.0.1), and each database has a schema version.

**3. Workflow and functional requirements**

App start (PG-A01):

1. The app reads its cached version answer. If online, it calls `GET /app/version?platform=android&build=120`.
2. `build < min_supported_build`: the force-update screen with the message and "আপডেট করুন" (Play in-app update, immediate mode; the store link if that fails). If unsent ops exist and `build ≥ min_push_build`, the screen also offers "আগে এন্ট্রি পাঠান", which pushes and then returns to the screen.
3. `min_supported_build ≤ build < latest_build`: a banner once a day, "নতুন সংস্করণ এসেছে", with "পরে".
4. Offline with a cached "update required" answer: the app opens for offline work with a red banner (MSG-M25.07-04). Entries are saved; nothing is sent until the update, except a push when `build ≥ min_push_build`.

Any API answer `426 APP_VERSION_UNSUPPORTED` opens the same force-update screen.

First start after an update:

1. Drift opens each database. If its schema version is lower than the app's, the app copies the file to `.bak` (still encrypted), runs the migrations one version at a time in one transaction, then checks `PRAGMA integrity_check` and that the outbox row count is unchanged.
2. Success: the app continues; the backup is deleted after the next successful push, or after 7 days.
3. Failure: the app restores the backup and shows MSG-M25.07-06 with "আবার চেষ্টা করুন" and a support code. The data stays safe in the backup.

Web: the server sends `X-Web-Build`. When it differs from the loaded page's build, the web panel shows MSG-M25.07-08 and reloads on click. The web panel has no offline data, so nothing is lost.

Admin (PG-D17): the form shows, before saving, how many devices seen in the last 30 days are below the new minimum and below the new push minimum (BR-M25.07-02).

FR-M25.07-01. The server shall compare `X-App-Build` with `min_supported_build` on every request (FR-API-01), except `POST /sync/push`, which accepts builds ≥ `min_push_build`, and `GET /app/version`, which always answers.

FR-M25.07-02. `GET /app/version` shall be public and cacheable for 5 minutes.

FR-M25.07-03. The force-update screen shall block online features but shall leave offline entry possible [PROPOSED, OI-56].

FR-M25.07-04. The app shall use Play in-app updates (immediate when required, flexible when available) and fall back to the store link [PROPOSED].

FR-M25.07-05. Local database migrations shall be versioned, forward-only and one step per schema version, run in a transaction after a file backup, and followed by an integrity check. They may add tables and columns with defaults; they shall never delete or rewrite outbox rows.

FR-M25.07-06. CI shall run every migration path from each schema used by a build ≥ `min_push_build` against sample databases that contain unsent ops.

FR-M25.07-07. The server shall accept every `payload_schema` used by any build ≥ `min_push_build`. Support for an old payload schema may be dropped only after `min_push_build` is raised above every build that uses it.

FR-M25.07-08. The app shall never open a database whose schema version is newer than its own; it shall ask the user to install the latest version.

FR-M25.07-09. The app shall report its build and local schema version at every sync; the server stores them in `user_devices.app_build` and `local_schema_version` (addition).

FR-M25.07-10. The admin form shall refuse `min_push_build > min_supported_build` and `min_supported_build > latest_build`, require a reason, and audit the change.

FR-M25.07-11. The web panel shall reload when `X-Web-Build` changes.

**4. Business rules**

BR-M25.07-01. Decision table with `min_push_build` 118, `min_supported_build` 125, `latest_build` 130:

| Build on the phone | State | Online features | Push of unsent entries |
|---|---|---|---|
| 130 | Current | Yes | Yes |
| 127 | Update available (banner) | Yes | Yes |
| 120 | Update required | No (426) | Yes, then update |
| 115 | Update required | No (426) | No; ops wait until the update |

BR-M25.07-02. Impact preview example: raising `min_supported_build` from 118 to 125 shows "৩১২টি ফোন (গত ৩০ দিনে দেখা) এই সংস্করণের নিচে আছে"; raising `min_push_build` to 125 as well shows how many of those last pushed more than 24 hours ago and may still hold entries.

BR-M25.07-03. Migration example: schema 7 → 8 adds the column `flags` to the local voucher table with default `'[]'`. Outbox rows before: 12; after: 12; integrity check `ok`; backup kept until the next successful push.

BR-M25.07-04. Payload schema example: build 120 sends `payload_schema` 3; build 130 sends 4, which adds an optional field. The server accepts both while `min_push_build` ≤ 120. JSONB keys are never renamed (Plan rule 20), so an old payload is always readable.

**5. Ledger and stock effect:** None.

**6. Status flow:** No stored status. The app's update state (current, update available, update required) is derived from BR-M25.07-01 each time.

**7. Permissions**

| Key | Label (BN / EN) | Default platform roles |
|---|---|---|
| `admin.app_version.view` | app সংস্করণ দেখা / View app versions | Super, Rollout |
| `admin.app_version.update` | app সংস্করণ বদলানো / Change app versions | Super, Rollout |

**8. Messages**

| ID | Key | Bangla | English |
|---|---|---|---|
| MSG-M25.07-01 | `core.sync.update_required` | app-এর এই সংস্করণ আর চলবে না। আপডেট করুন। আপনার এন্ট্রি হারাবে না। | This version of the app no longer works. Please update. Your entries will not be lost. |
| MSG-M25.07-02 | `core.sync.update_available` | নতুন সংস্করণ এসেছে। সময় পেলে আপডেট করুন। | A new version is available. Update when you can. |
| MSG-M25.07-03 | `core.sync.update_push_first` | আপডেটের আগে {n}টি এন্ট্রি পাঠিয়ে নিন | Send your {n} entries before updating |
| MSG-M25.07-04 | `core.sync.update_offline_banner` | আপডেট দরকার। এখন অফলাইনে এন্ট্রি রাখা যাবে; internet পেলে আপডেট করে পাঠান। | An update is needed. You can keep making entries offline; update and send them when you have internet. |
| MSG-M25.07-05 | `core.sync.db_upgrading` | ডাটা নতুন সংস্করণে নেওয়া হচ্ছে… ফোন বন্ধ করবেন না | Moving your data to the new version… do not turn off the phone |
| MSG-M25.07-06 | `core.sync.db_upgrade_failed` | ডাটা নতুন সংস্করণে নিতে সমস্যা হয়েছে। আপনার ডাটা নিরাপদ আছে। আবার চেষ্টা করুন বা সাপোর্টে জানান (কোড: {trace})। | Moving your data to the new version failed. Your data is safe. Try again or contact support (code: {trace}). |
| MSG-M25.07-07 | `core.sync.db_too_new` | এই ফোনের ডাটা app-এর নতুন সংস্করণের। সর্বশেষ app ইনস্টল করুন। | This phone's data belongs to a newer version of the app. Install the latest app. |
| MSG-M25.07-08 | `core.sync.web_reload` | নতুন সংস্করণ এসেছে। পাতাটি আবার লোড করুন। | A new version is available. Please reload the page. |
| MSG-M25.07-09 | `core.admin.app_version.saved` | {platform}: সর্বনিম্ন {min}, পাঠাতে সর্বনিম্ন {push}, সর্বশেষ {latest} সংরক্ষিত | {platform}: minimum {min}, minimum to send {push}, latest {latest} saved |
| MSG-M25.07-10 | `core.admin.app_version.invalid_order` | সংস্করণের ক্রম ঠিক নেই: পাঠাতে সর্বনিম্ন ≤ সর্বনিম্ন ≤ সর্বশেষ হতে হবে | The build numbers are out of order: minimum to send ≤ minimum ≤ latest |

**9. Edge cases**

| Category | Case | Expected behaviour |
|---|---|---|
| Empty data | No `app_versions` row for `android` | The deployment seeder creates it; if missing, the server treats every build as current and raises NTF-10 |
| Duplicates | The migration runs again after a crash halfway | The backup is restored first; migrations are keyed by schema version, so they run once each |
| Deleting a referenced record | An admin raises `min_push_build` above builds that still hold unsent entries | The preview warns (BR-M25.07-02); those phones must update before sending; their ops are kept, never deleted |
| Cancellation | The user taps "পরে" on the update banner | The banner is hidden for 24 hours |
| Concurrency | Two admins change the Android thresholds at once | The later save is refused (check on `updated_at`) with MSG-M24.01-14 |
| 7 days offline | The phone is offline for 7 days while the minimum rises above its build | It keeps working offline with MSG-M25.07-04; when online it gets 426, pushes if allowed, then updates and sends the rest |
| Module disabled | — | N/A: the version check is the same for every business and module |
| Permission removed | A rollout admin loses `admin.app_version.update` | Saving returns 403 |
| Closed period | — | N/A: no business dates |
| Mixed digits | The admin types build "১৩০" | Read as 130 |
| Very large values | Build 5,000,000 entered | Refused above 1,000,000 |

**10. API**

```
GET /app/version?platform=android&build=120      public; cacheable 5 minutes
← 200 { "platform": "android", "build": 120, "state": "update_required",
        "min_supported_build": 125, "min_push_build": 118, "latest_build": 130, "push_allowed": true,
        "message": "app-এর এই সংস্করণ আর চলবে না। আপডেট করুন। আপনার এন্ট্রি হারাবে না।",
        "store_url": "https://play.google.com/store/apps/details?id=<package>" }

Any other endpoint, build below the minimum:
← 426 { "error": { "code": "APP_VERSION_UNSUPPORTED", "message_key": "core.sync.update_required",
                   "message": "…", "min_supported_build": 125, "push_allowed": true, "trace_id": "…" } }
```

Admin action (PG-D17): edit thresholds (`admin.app_version.update`), audit `admin.app_version.updated`.

**11. Audit events:** `admin.app_version.updated` (old and new values, reason, devices below each threshold).

**12. AI:** No.

**13. Acceptance criteria**

AC-M25.07-01. Given thresholds 118 / 125 / 130 and a phone on build 120 with 12 unsent entries, when the app starts online, then the force-update screen shows MSG-M25.07-01 and MSG-M25.07-03; "আগে এন্ট্রি পাঠান" sends all 12; any other API call returns 426.

AC-M25.07-02 (negative). Given the same thresholds and a phone on build 115, when it pushes, then the server answers 426 and the 12 ops stay on the phone as `held`.

AC-M25.07-03. Given build 120 with schema 7 and 12 unsent ops, when build 130 with schema 8 starts, then the migration finishes, the integrity check passes, and the outbox still holds the same 12 ops, which are then sent.

AC-M25.07-04 (negative). Given the admin form, when `min_push_build` 130 and `min_supported_build` 125 are saved, then MSG-M25.07-10 is shown and nothing changes.

AC-M25.07-05 (offline). Given a cached "update required" answer and no internet, when রহিম saves an expense, then it is saved in the outbox and the red banner MSG-M25.07-04 is shown.

---

## 3.9 M26 · Security & Compliance (`core.security`) — MS1 part

| Item | Value |
|---|---|
| Release and milestone | R1 · MS1 (M26.01, M26.04, M26.06). M26.02, M26.03, M26.07 and M26.08 are MS4 (Part 5). M26.05 and M26.09 are R2. |
| Actors | Every user (consent), Owner (party erasure), Super and Operations admins, DevOps |
| Depends on | M01, M24.01, the hosting decision (OI-03, gate G2), the lawyer's answers (LEG-04, LEG-06, LEG-12, LEG-14) |
| Tables | `consents`, `policy_documents`, the encrypted columns of many tables, `job_runs` and `retention_holds` (new) |
| Switch off | Never (always on, §2.2) |

### M26.01 · Sensitive data encryption

**M26.01 · Sensitive data encryption · MS1 · Core · M26 (`core.security`) · depends on M24.01, OI-03 (hosting and key storage) · tables: the encrypted columns in BR-M26.01-01; keys are kept outside the database · no entity type**

**1. Description and user story**

Sensitive personal data is encrypted by the application before it reaches the database. A keyed hash is stored next to it for lookups and uniqueness, and the last 4 digits for display. Passwords and codes are hashed, never encrypted. Logs, error reports and audit entries mask personal data. Keys live outside the database and the code, and are rotated without downtime (Plan rules 7 and 22).

As a farmer, I want my number and my workers' numbers to be unreadable to anyone who gets a copy of the database so that nobody can misuse them. As a DevOps engineer, I want to rotate the encryption key while the app keeps running.

**2. Input fields** (no user form; the protected fields and the configuration)

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `DATA_ENC_KEY` | — | secret | Y | 32 random bytes, base64 | — | — | Secret store (FR-M26.01-04) | N |
| `DATA_ENC_PREVIOUS_KEYS` | — | secret list | N | Each 32 bytes | Empty | — | Secret store | N |
| `LOOKUP_HMAC_KEY` | — | secret | Y | 32 random bytes; different from `DATA_ENC_KEY` | — | — | Secret store | N |
| Protected value (for example `parties.mobile`) | as the owning field | string | as the owning field | As the owning field (for a mobile, BR-TXT-04) | — | As the owning field, through the hash | `*_enc` + `*_hash` + `*_last4` columns (BR-M26.01-01) | As the owning field; on the phone it sits in the encrypted local database (M25.01) |

**3. Workflow and functional requirements**

1. Write: an Eloquent cast encrypts the value (AES-256-GCM [PROPOSED]) with the current key and a key ID in the ciphertext header. In the same save, the cast computes the HMAC-SHA256 of the normalized value with `LOOKUP_HMAC_KEY` and the last 4 characters.
2. Read: only the services in BR-M26.01-03 decrypt.
3. Lookup and uniqueness: always through the hash column.
4. Logs: a log processor and the error-tracking scrubber mask values before they leave the process (BR-M26.01-04).
5. Rotation (at least yearly, or at once when a key may be exposed): DevOps stores the new key in the key escrow before it becomes current (FR-M26.02-05), adds it as current and moves the old one to the previous keys; the `ReencryptColumns` job rewrites rows in batches of 1,000 and records progress in `job_runs`; when it finishes, the old key is removed from the running application. It stays in the key escrow until the last backup that contains ciphertext under it has aged out (BR-M26.02-03). Reading works with either key during the job, so there is no downtime.
6. HMAC key rotation is done only after an exposure: a maintenance job recomputes every hash from the decrypted value; during it, lookups try both keys [PROPOSED].

FR-M26.01-01. The system shall encrypt the columns in BR-M26.01-01 in the application with AES-256-GCM [PROPOSED] before writing them; the database never receives the plain value.

FR-M26.01-02. Each encrypted value that is searched or must be unique shall have an HMAC-SHA256 column computed over the normalized value with a key separate from the encryption key; lookups and unique indexes use only that column.

FR-M26.01-03. Passwords shall be hashed with Argon2id at Laravel's default cost (64 MB memory, 4 iterations) [PROPOSED]; OTP and recovery codes stored only as HMAC or hash; API tokens stored hashed (Sanctum); the app PIN never leaves the phone.

FR-M26.01-04. Keys shall be kept outside the database and the code repository, in the hosting provider's secret manager or an encrypted environment file readable only by the application [BLOCKED-G2]. CI shall run a secret scan that fails the build if a key is committed.

FR-M26.01-05. Key rotation shall work without downtime and run at least once a year [PROPOSED]. The new key shall be stored in the key escrow before it becomes current, and a retired key shall be removed from the running application but kept in the key escrow until the last backup that contains ciphertext under it has aged out (FR-M26.02-05, BR-M26.02-03).

FR-M26.01-06. Logs, error reports and audit `changes` shall show a mobile number only as its last 4 digits, and shall never contain encrypted columns, passwords, PINs, OTP codes, tokens or TOTP secrets.

FR-M26.01-07. No sensitive value shall be stored in JSONB (Plan rule 22). M31.06 refuses a field definition whose key or label marks it as a phone number, national ID or bank or wallet number (BR-M31.06-07).

FR-M26.01-08. Every connection shall use TLS 1.2 or later, with HSTS; the API shall not answer plain HTTP.

FR-M26.01-09. A test shall read the database directly and fail if any column in BR-M26.01-01 holds a value matching a Bangladeshi mobile number.

FR-M26.01-10. Only the services in BR-M26.01-03 shall decrypt; each admin reveal is audited (M24.02).

FR-M26.01-11. R1 shall collect no NID or other national ID number. Any later field that holds one must use this mechanism (Plan rule 7).

**4. Business rules**

BR-M26.01-01. Encrypted columns in R1:

| Table | Encrypted | Hash (lookup) | Shown | Purpose |
|---|---|---|---|---|
| `users` | `mobile_enc` | `mobile_hash` | `mobile_last4` | Sign-in, OTP |
| `parties` | `mobile_enc` | `mobile_hash` | `mobile_last4` | Calling, duplicate check |
| `business_invites` | `mobile_enc` | `mobile_hash` | — | Matching the invite at sign-in |
| `account_security_requests` | `new_mobile_enc` | `new_mobile_hash` | — | Mobile change (M01.06) |
| `consents` | `guardian_mobile_enc` | `guardian_mobile_hash` (addition) | `guardian_mobile_last4` (addition) | Guardian consent (M26.04) |
| `accounts` | `account_ref_enc` | — | `account_ref_last4` | Bank or wallet number (M13.02) |
| `admin_mfa` | `totp_secret_enc` | — | — | Admin second step |

BR-M26.01-02. Normalization before hashing: a mobile number becomes E.164 (`+8801711000001`); a bank or wallet number keeps digits only. So "০১৭১১-০০০০০১" and "+8801711000001" have the same hash.

BR-M26.01-03. Who may decrypt: the SMS job (recipient); the party detail for members with `core.party.party.view`, who need to call the person; the mobile-change and recovery reviews (M01.06); the admin reveal (M24.02); the user's own profile; the data export (M26.07, Part 5).

BR-M26.01-04. Masking examples:

| Before | After |
|---|---|
| `POST /auth/otp mobile=01711000001` | `POST /auth/otp mobile=•••••••0001` |
| `{"password":"dhan2026bd","pin":"2580"}` | `{"password":"[removed]","pin":"[removed]"}` |
| `Authorization: Bearer 1|Xk…` | `Authorization: [removed]` |

BR-M26.01-05. Rotation timeline example: on 1 July 2027 key K2 becomes current and K1 moves to the previous keys; the job re-encrypts 2.4 million values in about 40 minutes; from then on every ciphertext carries K2's ID, and K1 is removed from the running application on 2 July. K1 stays in the key escrow until the last backup that contains K1 ciphertext has aged out (6 months, BR-M26.02-03; FR-M26.02-05).

**5. Ledger and stock effect:** None.

**6. Status flow:** No status. Rotation progress is recorded in `job_runs` (`running` → `succeeded` or `failed`).

**7. Permissions:** None for business users. Revealing a number in the admin panel is `admin.user.reveal_mobile` (M24.02). Key handling is a DevOps duty with server access, not an app permission.

**8. Messages** (admin alerts and the field-definition refusal)

| ID | Key | Bangla | English |
|---|---|---|---|
| MSG-M26.01-01 | `core.security.encryption.rotation_started` | এনক্রিপশন key বদলানো শুরু হয়েছে: {rows}টি তথ্য | Encryption key rotation has started: {rows} values |
| MSG-M26.01-02 | `core.security.encryption.rotation_done` | এনক্রিপশন key বদলানো শেষ হয়েছে | Encryption key rotation has finished |
| MSG-M26.01-03 | `core.security.encryption.decrypt_failed` | একটি সুরক্ষিত তথ্য পড়া যায়নি ({table})। টেকনিক্যাল দলকে জানানো হয়েছে। | A protected value could not be read ({table}). The technical team has been told. |
| MSG-M26.01-04 | `core.security.field.sensitive_refused` | মোবাইল নম্বর, পরিচয়পত্র বা ব্যাংক নম্বরের মতো তথ্য এই ধরনের ঘরে রাখা যাবে না | Data such as mobile, ID or bank numbers cannot be kept in this kind of field |

**9. Edge cases**

| Category | Case | Expected behaviour |
|---|---|---|
| Empty data | A party saved without a mobile number | `mobile_enc`, `mobile_hash` and `mobile_last4` are all NULL (CHECK: all three set or all three NULL) |
| Duplicates | A second active party in the same business with the same number | Refused by the unique hash index (Part 1, `parties`), whichever digit set was typed |
| Deleting a referenced record | A user deletes the account | Number columns and hash set to NULL (M01.05); audit entries keep only the last 4 digits |
| Cancellation | The rotation job is stopped halfway | Each ciphertext carries its key ID, so mixed rows stay readable; the job resumes where it stopped |
| Concurrency | A user edits a party while the rotation job rewrites the same row | The job updates only if `updated_at` is unchanged; skipped rows are retried at the end |
| 7 days offline | The phone holds parties' numbers while offline | They sit in the encrypted local database (M25.01); server-side encryption applies when they arrive |
| Module disabled | — | N/A: `core.security` is always on and encryption does not depend on modules |
| Permission removed | — | N/A: encryption does not depend on permissions; reading the plain value follows BR-M26.01-03 |
| Closed period | — | N/A: no business dates |
| Mixed digits | "০১৭১১০০০০০১" and "+8801711000001" | Same hash after normalization (BR-M26.01-02) |
| Very large values | A bank account number of 34 characters | Accepted up to 34 characters; the ciphertext fits a `text` column |

**10. API** (internal; no HTTP endpoint)

```php
// Model usage
protected function casts(): array
{
    return ['mobile' => EncryptedWithHash::class.':mobile'];   // fills mobile_enc, mobile_hash, mobile_last4
}

interface SensitiveData
{
    public function encrypt(string $plain): string;            // ciphertext with key ID header
    public function decrypt(string $cipher): string;           // tries current, then previous keys
    public function lookupHash(string $kind, string $plain): string;  // normalize, then HMAC-SHA256
}

interface Masker
{
    public function mask(array|string $data): array|string;   // used by logs, error tracking, audit, AI (M36.01)
}
```

**11. Audit events:** `core.security.key.rotated` (actor `system`; rows rewritten, duration), `admin.user.mobile_revealed` (M24.02).

**12. AI:** The `Masker` here is reused by the AI gateway (M36.01, Part 5) to mask text before it is sent to a provider. No AI use in this feature.

**13. Acceptance criteria**

AC-M26.01-01. Given 1,000 users and 5,000 parties with numbers, when a test reads the tables directly, then no column in BR-M26.01-01 contains a value matching `01[3-9]\d{8}` or `\+8801[3-9]\d{8}`.

AC-M26.01-02. Given রহিম's number is stored, when a lookup uses "০১৭১১-০০০০০১", then it finds রহিম through `mobile_hash`.

AC-M26.01-03 (negative). Given a failed OTP request, when the log line is written, then it shows `•••••••0001` and no full number, and a request body with a password shows `[removed]`.

AC-M26.01-04. Given rotation from K1 to K2 is halfway, when the app reads one row of each kind, then both are decrypted correctly; and when the job ends, then every ciphertext carries K2's ID.

AC-M26.01-05 (negative). Given the field-definition editor (M31.06), when an admin adds a text field with key `worker_mobile`, then it is refused with MSG-M26.01-04.

---

### M26.04 · Consent, guardian consent and data delete

**M26.04 · Consent, guardian consent and data delete · MS1 · Core · M26 (`core.security`) · depends on M01.01, M01.05, M22.01, M24.04 (policy pages, MS4; seeded drafts before that) · tables `consents`, `policy_documents`, `otp_requests` (purpose `guardian_consent`, addition), `users`, `deletion_requests`, `parties` (erasure) · no entity type**

**1. Description and user story**

Before an account exists, the user agrees to the terms and the privacy policy, and the agreement is stored with the exact policy version. A user under the guardian age gives a guardian's details, and the guardian confirms with a code sent to the guardian's own phone. When a policy changes in a way that needs new agreement, the app asks again. Consent to AI processing is separate and can be withdrawn at any time. For data deletion, this feature fixes what is erased and what is kept when an account is deleted (the steps run in M01.05), and how a business erases the personal details of a person it recorded (a party) [PROPOSED, OI-60]. The legal basis is the Personal Data Protection Act 2026 as reported in the audit (AUD A-04 [UNVERIFIED]; LEG-12).

As a farmer, I want to see in Bangla what I am agreeing to so that I know how my data is used. Example (sample): রহিম reads the 6-point summary on PG-A05, opens the full privacy policy, and taps "রাজি আছি".

As a 16-year-old who helps on the family farm, I want to sign up with my father's permission so that I can record the work. Example (sample): তানভীর (16) enters his father মোঃ হাসান আলী's number, ০১৭১১০০০০০৯; his father receives a code and tells it to him.

**2. Input fields**

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `consents[].consent_type` | সম্মতির ধরন / Consent type | enum | Y | `terms`, `privacy`, `ai_processing` | — | — | `consents.consent_type` | N |
| `consents[].policy_document_id` | নীতির সংস্করণ / Policy version | uuid | Y | The current published version of that type | — | — | `consents.policy_document_id` | N |
| `consents[].granted` | রাজি / Agree | bool | Y | `terms` and `privacy` must be true at registration | Not ticked | — | `consents.granted` | N |
| `consents[].verification_token` | — (from the guardian's code) | string | Y for an `ai_processing` grant by a minor (`users.is_minor`) through `POST /me/consents` | Purpose `guardian_consent`, bound to the guardian's number on record, unused, 15 minutes; missing → `VALIDATION_FAILED` | — | — | Row stored with `by_guardian = true` | N |
| `is_minor` | আপনার বয়স কি ১৮ বছরের কম? / Are you under 18? | bool | Y | JSON `true` or `false` only | false | — | `users.is_minor` | N |
| `guardian.name` | অভিভাবকের নাম / Guardian's name | string | Y if minor | BR-TXT-06 | — | — | `consents.guardian_name` | N |
| `guardian.mobile` | অভিভাবকের মোবাইল / Guardian's mobile | string | Y if minor | BR-TXT-04; not the user's own number | — | — | `consents.guardian_mobile_enc`, `_hash`, `_last4` | N |
| `guardian.relation` | সম্পর্ক / Relation | select | Y if minor | `father`, `mother`, `brother`, `sister`, `other_relative`, `legal_guardian` | — | — | `consents.guardian_relation` | N |
| `guardian.verification_token` | — (from the guardian's code) | string | Y if minor | Purpose `guardian_consent`, bound to the guardian's number, unused, 15 minutes | — | — | Sets `consents.guardian_verified_at` (addition) | N |
| `confirm_text` (party erasure) | নিশ্চিত করতে "মুছে ফেলুন" লিখুন / Type "delete" to confirm | string | Y | Equals "মুছে ফেলুন" or "delete" | — | — | Not stored | N |

**3. Workflow and functional requirements**

Registration (PG-A05, before PG-A06 in M01.01):

1. The app loads `GET /policies/current?locale=bn` and shows a short Bangla summary of 5–7 points (`policy_documents.summary_bn`, addition) with links to the full terms and privacy policy. The two boxes are not ticked in advance.
2. The question "আপনার বয়স কি ১৮ বছরের কম?" is answered.
3. If yes: guardian name, number and relation → `POST /auth/otp` with purpose `guardian_consent` to the guardian's number (NTF-01 guardian text) → the user types the code the guardian gives → verification token.
4. `POST /auth/register` (M01.01) carries the consents and the guardian block. The server stores the consent rows in the same transaction as the account (FR-M01.01-05).

New policy version:

1. A new version is published with `requires_reconsent = true` (by M24.04 in MS4; by the seeder before that).
2. Every affected user gets NTF-12 (in-app and push). The next pull `config` returns `consent_required: ["privacy"]`. The app shows PG-A05 in re-consent mode, which cannot be skipped.
3. "রাজি আছি" → `POST /me/consents` → new rows → the block ends.
4. A user who does not agree can still send unsent entries, export data (when M26.07 is live), delete the account, or log out.
5. A version with `requires_reconsent = false` is shown once as an in-app notice (MSG-M26.04-09) without blocking.

AI consent: on PG-A68 → "গোপনীয়তা", the switch "AI দিয়ে এন্ট্রি (বিটা)" with its notice. It appears only when `ai.assistant` is enabled for the business (pilot, M24.10). Switching it on or off writes a row; switching off stops AI for that user from the next request. For a minor, switching it on needs the guardian's code (purpose `guardian_consent`), and the row is stored with `by_guardian = true`.

Account deletion: the steps run in M01.05 (Part 2a); BR-M26.04-05 lists what each step erases and keeps.

Party erasure [PROPOSED, OI-60]: on an archived party with zero balance, the owner chooses "ব্যক্তিগত তথ্য মুছুন" and confirms. The party's name becomes "মুছে ফেলা পক্ষ #<last 4 of ID>"; its number, address, notes and `meta` are cleared; `linked_user_id` is set to NULL and any app link ends; `parties.erased_at` is set. An erased party can no longer be edited, restored or merged (FR-M10.01-13). Ledger lines keep the party ID, so balances and history stay correct. The screen action comes with M10 in Part 4; the rule is fixed here.

FR-M26.04-01. The system shall refuse registration unless `terms` and `privacy` are granted for the current published versions (FR-M01.01-06).

FR-M26.04-02. Consent rows shall be append-only: each grant, withdrawal or new agreement is a new row with policy version, channel, device, IP address and time. The application database role shall have no UPDATE or DELETE right on `consents`.

FR-M26.04-03. A user's current consent of a type is the latest row of that type. It is valid if it is granted and refers to the current version, or to an earlier version when no later version required new agreement.

FR-M26.04-04. A user who declares to be under the guardian age shall give guardian details, and the guardian shall confirm by an OTP sent to the guardian's number [PROPOSED, OI-57]. The rows are stored with `by_guardian = true`. The age of 18 is [UNVERIFIED; ASSUMPTION — OI-28].

FR-M26.04-05. Guardian OTPs shall follow the OTP limits of M01.01, counted per guardian number.

FR-M26.04-06. While a required `terms` or `privacy` consent is missing, every authenticated endpoint shall return `CONSENT_REQUIRED` (403), except `/me` (read), `/me/consents`, `/policies/*`, `/auth/logout`, `/sync/push`, `/sync/pull`, `/me/deletion-request` and the export endpoints [PROPOSED, OI-58]. The export endpoints are `/me/exports` and `/me/exports/{id}` (every user), `/businesses/{b}/exports` and `/businesses/{b}/exports/{id}` (Owner, scope `business`; Owner for `audit_log`), and `POST /auth/otp` with purpose `data_export` (public). An outdated `ai_processing` consent (a new `ai_notice` version that needs agreement) blocks only the AI endpoints, with `consent_types: ["ai_processing"]`; every other endpoint keeps working (FR-M24.04-10).

FR-M26.04-07. `ai_processing` consent shall be required before the first AI request (M36, Part 5), shall be withdrawable at any time, and its withdrawal shall take effect at the next AI request.

FR-M26.04-08. Account deletion shall apply the erase-and-keep list in BR-M26.04-05. A test shall check every listed column after a deletion.

FR-M26.04-09. Party erasure shall be allowed only for an archived party with zero balance, by the Owner, with confirmation, and shall change no ledger line [PROPOSED, OI-60]. It shall set `parties.erased_at` and end any app link; an erased party shall not be edited, restored or merged (FR-M10.01-13).

FR-M26.04-10. Policies shall be shown in the user's language. Which language version prevails in law is for the lawyer (LEG-06).

FR-M26.04-11. Until the lawyer approves the R1 policies (LEG-06), only draft policy v0.1 exists and only in development and staging; production registration waits for the approved texts.

**4. Business rules**

BR-M26.04-01. Rows written when রহিম registers on 09/12/2026 (sample):

| consent_type | policy version | granted | by_guardian | channel |
|---|---|---|---|---|
| terms | 1.0 | true | false | app |
| privacy | 1.0 | true | false | app |

BR-M26.04-02. Guardian example: তানভীর (16) enters his father's number ০১৭১১০০০০০৯. The father receives "হিসাবডালি: তানভীর আপনার অনুমতি নিয়ে অ্যাকাউন্ট খুলতে চায়। রাজি থাকলে ৫ মিনিটের মধ্যে কোডটি তাকে দিন: 482915" (template `otp.guardian` of Part 6a §7.5, with the sample values filled in: 109 characters, 2 segments). তানভীর types it; the two consent rows carry `by_guardian = true`, the father's name and relation `father`, his encrypted number and `guardian_verified_at`.

BR-M26.04-03. New-version example: privacy 1.1 with `requires_reconsent = true` is published on 15/01/2027. রহিম's next online pull returns `consent_required: ["privacy"]`. His three entries made offline are pushed and applied. A sale he then tries to save online returns `CONSENT_REQUIRED` until he agrees.

BR-M26.04-04. The summary on PG-A05 states in plain Bangla: what is collected; why; that records the law requires are kept even after deletion; which outside services receive data (from the processor register, BR-M26.06-05); how to export and delete; how to contact the platform.

BR-M26.04-05. What happens to each kind of data when an account is deleted (M01.05):

| Data | Action | Why |
|---|---|---|
| Name, number, password, address, photo of the user | Erased or set to NULL; name becomes "মুছে ফেলা ব্যবহারকারী" | Personal data |
| `users.mobile_last4` | Kept | Links audit entries without identifying the person |
| Consents | Kept unchanged | Proof of consent [ASSUMPTION — OI-20] |
| Audit log | Kept; the actor shows the anonymized name | Legal audit (FR-AUD-03) |
| Businesses the user owned, with their vouchers, ledger, parties and attachments | Kept, closed, reachable by nobody | Transaction records kept 6 years (AUD A-02 [UNVERIFIED]; OI-20) |
| `parties.linked_user_id` in other businesses | Set to NULL | The link identified the user |
| Devices and tokens | Revoked and deleted | — |
| Notifications to the user | Kept until the 1-year retention ends; the body holds no secrets | Operational log |
| AI logs | Already masked; deleted after 90 days (BR-M26.06-02) | — |
| Feedback the user sent (M01.07) | Text, reply, internal note and diagnostics cleared; votes deleted; category, rating, page, module, build and dates kept with `user_id` NULL | Personal data; the counts stay (BR-M01.07-08) |

BR-M26.04-06. Party erasure example: party "করিম মিয়া" (ID ending `7b22`) is archived and owes nothing. After erasure it shows as "মুছে ফেলা পক্ষ #7b22" in old statements; the sale of 09/12/2026 still shows its ৳2,000.00 due line, now settled; the number and address are gone.

**5. Ledger and stock effect:** None. Party erasure changes master data only; every ledger line and its `party_id` stay as they were.

**6. Status flow** (consent state per user and type, derived from the latest row)

| From | To | Who | Condition | Side effects |
|---|---|---|---|---|
| (none) | `granted` | User (or guardian for a minor) | Registration or the AI switch | Row written |
| `granted` | `outdated` | System | A new version with `requires_reconsent` is published | `consent_required` in pull config; API block (FR-M26.04-06) |
| `outdated` | `granted` | User | Agrees to the new version | Block ends |
| `granted` | `withdrawn` | User | Only `ai_processing` can be withdrawn directly; terms and privacy end through account deletion (M01.05) | AI stops |
| `withdrawn` | `granted` | User (or guardian for a minor, with the code of purpose `guardian_consent`) | Switches AI on again | — |

**7. Permissions**

| Key | Label (BN / EN) | Owner | Manager | Data entry | Viewer |
|---|---|---|---|---|---|
| `core.party.party.erase` | পক্ষের ব্যক্তিগত তথ্য মোছা / Erase a party's personal details | ✓ (owner only) | — | — | — |

The key is declared by the `core.party` manifest (Part 4) [PROPOSED, OI-60]. A user's own consents need no permission. Admins see consents read-only on PG-D04 (`admin.user.view`).

**8. Messages**

| ID | Key | Bangla | English |
|---|---|---|---|
| MSG-M26.04-01 | `core.security.consent.summary_title` | আপনার তথ্য কীভাবে ব্যবহার হয় | How your data is used |
| MSG-M26.04-02 | `core.security.consent.accept_label` | আমি শর্ত ও গোপনীয়তা নীতি পড়েছি এবং রাজি আছি | I have read and agree to the terms and the privacy policy |
| MSG-M26.04-03 | `core.security.consent.reconsent_needed` | আমাদের {policy} বদলেছে। চালিয়ে যেতে নতুনটি পড়ে রাজি হোন। আপনার না-পাঠানো এন্ট্রি পাঠানো চলবে। | Our {policy} has changed. Read and accept the new version to continue. Your unsent entries will still be sent. |
| MSG-M26.04-04 | `core.security.consent.guardian_needed` | ১৮ বছরের কম হলে অভিভাবকের অনুমতি লাগবে | If you are under 18, a guardian's permission is needed |
| MSG-M26.04-05 | `core.security.consent.guardian_code_sent` | {mobile} নম্বরে আপনার অভিভাবকের কাছে একটি কোড গেছে। তাঁর কাছ থেকে কোডটি নিন। | A code was sent to your guardian at {mobile}. Ask them for it. |
| MSG-M26.04-06 | `core.security.consent.guardian_same_number` | অভিভাবকের নম্বর আপনার নিজের নম্বর হতে পারবে না | The guardian's number cannot be your own number |
| MSG-M26.04-07 | `core.security.consent.ai_granted` | AI দিয়ে এন্ট্রি চালু হয়েছে। আপনার লেখা AI সেবায় পাঠানোর আগে মোবাইল, পরিচয়পত্র (NID), ব্যাংক ও মোবাইল-ওয়ালেট নম্বর এবং আপনার খাতায় থাকা মানুষের নাম লুকানো হয়; খাতায় নেই এমন নাম লুকানো যায় না। কথা বললে রেকর্ডিংটি লেখায় বদলানোর জন্য একটি সেবায় যায়; রেকর্ডিং রাখা হয় না। লুকানো লেখা ৯০ দিন রাখা হয় এবং মান যাচাইয়ের জন্য আমাদের দল তা পড়ে দেখতে পারে। | AI entry is on. Before your text is sent to the AI service, mobile, ID (NID), bank and mobile-wallet numbers and the names of people in your books are hidden; names that are not in your books cannot be hidden. If you speak, the recording goes to a service that turns it into text; the recording is not kept. The hidden text is kept for 90 days, and our team may read it to check quality. [PROPOSED, OI-150; the lawyer confirms] |
| MSG-M26.04-08 | `core.security.consent.ai_withdrawn` | AI দিয়ে এন্ট্রি বন্ধ হয়েছে। এখন থেকে কিছুই AI সেবায় পাঠানো হবে না। | AI entry is off. Nothing will be sent to the AI service from now on. |
| MSG-M26.04-09 | `core.security.consent.updated_notice` | নীতিমালা হালনাগাদ হয়েছে। দেখতে এখানে চাপুন। | Our policies have been updated. Tap here to read them. |
| MSG-M26.04-10 | `core.security.party.erase_confirm` | "{name}"-এর নাম, নম্বর ও ঠিকানা মুছে যাবে। হিসাব থাকবে, নাম দেখাবে "{new_name}"। মুছবেন? | {name}'s name, number and address will be erased. The accounts stay, shown as "{new_name}". Erase? |
| MSG-M26.04-11 | `core.security.party.erase_has_balance` | এই পক্ষের সাথে এখনো {amount} বাকি আছে। শূন্য হলে তবেই মোছা যাবে। | {amount} is still outstanding with this party. Erase is possible only when it is zero. |
| MSG-M26.04-12 | `core.security.consent.version_changed` | নীতিমালার নতুন সংস্করণ এসেছে। আবার পড়ে রাজি হোন। | A new version of the policy has been published. Please read and accept it again. |

MSG-M26.04-07 is the one text used by both M36.01 and M36.02; the consent sheet text MSG-M36.02-03 carries the same content. The review of masked text by the team is FR-M36.08-12 [PROPOSED, OI-150; the lawyer confirms].

**9. Edge cases**

| Category | Case | Expected behaviour |
|---|---|---|
| Empty data | No published policy exists (new environment) | Registration returns `SERVER_ERROR` with `core.common.server_error` and NTF-10; PG-A05 cannot continue |
| Duplicates | "রাজি আছি" tapped twice | If the latest row already grants the same version, the second call returns 200 and writes no row |
| Deleting a referenced record | An old policy version is replaced | Policy rows are never deleted; consents keep pointing to the version agreed to |
| Cancellation | A minor stops after the guardian's code was sent | Only the OTP row exists; the code expires after 5 minutes; nothing else is stored |
| Concurrency | Privacy 1.1 is published while a user registers with 1.0 on screen | Register refused with MSG-M26.04-12; the app reloads the policies and asks again |
| 7 days offline | New terms are published while the phone is offline for 7 days | The farmer keeps working offline; when online, the entries are pushed first, then PG-A05 blocks other online actions until agreement |
| Module disabled | `ai.assistant` is switched off for the business | The AI consent row stays; no AI request happens; if the module returns, the consent is still valid |
| Permission removed | A manager tries party erasure | `FORBIDDEN` (owner only) |
| Closed period | Party erasure for a party whose lines are in a locked period | Allowed: no ledger line changes |
| Mixed digits | Guardian number typed "০১৭১১০০০০০৯" | Normalized (BR-TXT-04) |
| Very large values | Guardian name of 101 characters | `core.validation.max_length` |

**10. API**

```
GET /policies/current?locale=bn                             public; cacheable 1 hour
← 200 [ { "doc_type": "terms", "id": "…t10", "version": "1.0", "title": "ব্যবহারের শর্ত",
          "summary_points": ["আমরা আপনার নাম ও মোবাইল নম্বর রাখি…", "…"], "url": "/policies/terms/1.0?locale=bn",
          "published_at": "2026-12-01T00:00:00+06:00", "requires_reconsent": true, "change_summary": null },
        { "doc_type": "privacy", "id": "…p10", "version": "1.0", "…": "…" } ]
    Only `published` versions are current (`policy_documents.status`, M24.04). `change_summary` is the
    "what changed" text of M24.04 in the requested locale; null for the first version of a type.

POST /auth/otp                                              public, rate-limited (M01.01)
→ { "mobile": "০১৭১১০০০০০৯", "purpose": "guardian_consent", "device_uuid": "…0777", "for_name": "তানভীর" }
← 202 { "otp_request_id": "…g01", "mobile_masked": "•••••••0009", "expires_in_s": 300, "resend_after_s": 60 }

POST /auth/register   (M01.01 body, guardian part shown)
→ { "…": "…", "is_minor": true,
    "guardian": { "name": "মোঃ হাসান আলী", "mobile": "০১৭১১০০০০০৯", "relation": "father", "verification_token": "vt_g7…" } }

GET /me/consents                                            token
← 200 [ { "consent_type": "privacy", "state": "outdated", "agreed_version": "1.0", "current_version": "1.1" },
        { "consent_type": "ai_processing", "state": "withdrawn" } ]

POST /me/consents                                           token
→ { "consents": [ { "consent_type": "privacy", "policy_document_id": "…p11", "granted": true } ] }
← 201 [ { "consent_type": "privacy", "state": "granted", "agreed_version": "1.1" } ]
→ (a minor, `users.is_minor` = true, switches AI on; the token comes from the guardian's code, purpose `guardian_consent`)
  { "consents": [ { "consent_type": "ai_processing", "policy_document_id": "…n10", "granted": true,
                    "verification_token": "vt_g9…" } ] }
← 201 [ { "consent_type": "ai_processing", "state": "granted", "agreed_version": "1.0", "by_guardian": true } ]
Errors: VALIDATION_FAILED (`verification_token` missing or invalid on a minor's `ai_processing` grant)

Blocked request example:
← 403 { "error": { "code": "CONSENT_REQUIRED", "message_key": "core.security.consent.reconsent_needed",
                   "consent_types": ["privacy"], "trace_id": "…" } }

POST /businesses/{b}/parties/{id}/erase                     core.party.party.erase (owner only; built with M10, Part 4)
→ { "confirm_text": "মুছে ফেলুন" }
← 200 { "id": "…7b22", "name": "মুছে ফেলা পক্ষ #7b22", "status": "archived" }
Errors: VALIDATION_FAILED (confirm_text; balance not zero → MSG-M26.04-11), FORBIDDEN, NOT_FOUND
```

**11. Audit events:** `core.security.consent.granted`, `core.security.consent.withdrawn`, `core.security.consent.reconsented`, `core.security.guardian.verified`, `core.security.party.erased` (party ID only), `core.security.account.anonymized` (from the M01.05 job).

**12. AI:** No. The `ai_processing` consent is a precondition for M36 (Part 5).

**13. Acceptance criteria**

AC-M26.04-01. Given terms 1.0 and privacy 1.0 are published, when রহিম registers and agrees, then two consent rows exist with those versions, `granted = true`, channel `app`, and his device ID.

AC-M26.04-02 (negative). Given the privacy box is not ticked, when register is called, then it returns `VALIDATION_FAILED` with MSG-M01.01-12 and no user exists.

AC-M26.04-03. Given তানভীর answers "under 18", when his father's code is verified and he registers, then both consent rows have `by_guardian = true`, relation `father`, the father's last 4 digits "0009" and `guardian_verified_at` set.

AC-M26.04-04 (negative). Given তানভীর enters his own number as the guardian's, when he asks for the code, then MSG-M26.04-06 is shown and no SMS is sent.

AC-M26.04-05 (offline). Given privacy 1.1 requires new agreement and রহিম has 3 entries made offline, when he comes online, then the 3 entries are pushed and applied, a sale saved online returns `CONSENT_REQUIRED`, and after he agrees the same sale succeeds.

AC-M26.04-06. Given রহিম's deletion takes effect, when the M01.05 job finishes, then every row of BR-M26.04-05 holds the state listed there.

---

### M26.06 · Data classification, hosting location and retention

**M26.06 · Data classification, hosting location and retention period (AI provider and GPS partner included) · MS1 · Core · M26 (`core.security`) · depends on M26.01, M24.01, OI-03 (G2), OI-20 · tables `job_runs` and `retention_holds` (new), every table in the data register · no entity type**

**1. Description and user story**

Every table and column has a written class, retention period and erase action in a data register kept in the code repository; CI refuses a new column without an entry. A nightly job deletes or anonymizes data whose retention has ended, skips anything under a legal hold, and records what it did. A processor register lists every outside service that receives data and what it receives (Plan rule 8). Where data may be hosted, and whether any of it may leave Bangladesh, waits for gate G2 (OI-03). Until then a safe default applies: no real personal data in any environment, and every outside service can be replaced.

As the product owner, I want one list of where each piece of personal data lives and when it is deleted so that I can answer the lawyer and the users. Example: the lawyer asks how long OTP records are kept; the register says 30 days, deleted every night; the last run on 09/12/2026 deleted 1,240 rows.

**2. Input fields**

Data register entry (`docs/data-register.yaml`, changed through code review):

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `table` | টেবিল / Table | string | Y | An existing table | — | (table, column) | YAML | N |
| `column` | কলাম / Column | string | Y | An existing column, or `*` for the whole table | — | (table, column) | YAML | N |
| `class` | শ্রেণি / Class | enum | Y | `public`, `business_confidential`, `personal`, `sensitive_personal`, `secret`, `log` (Part 1 §5.9) | — | — | YAML | N |
| `retention` | কতদিন রাখা হবে / Retention | string | Y | A policy key in BR-M26.06-02 | — | — | YAML | N |
| `erase_action` | মোছার পদ্ধতি / Erase action | enum | Y | `delete`, `anonymize`, `keep` | — | — | YAML | N |
| `processors` | বাইরের সেবা / Processors | list | N | Keys in BR-M26.06-05 | Empty | — | YAML | N |

Legal hold (admin, PG-D21 → "সংরক্ষণকাল"):

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `subject_type` | কার ডাটা / Subject type | select | Y | `user`, `business` | — | — | `retention_holds.subject_type` | N |
| `subject_id` | — | uuid | Y | An existing user or business | — | One active hold per subject | `retention_holds.subject_id` | N |
| `reason` | কারণ / Reason | string | Y | 10–500 characters | — | — | Column | N |
| `review_on` | আবার দেখার তারিখ / Review on | date | Y | Within 90 days | Today + 90 days | — | Column | N |

**3. Workflow and functional requirements**

1. Development: a migration that adds a column also adds its register entry. The CI test `DataRegisterTest` compares the schema after migrations with the register.
2. Nightly at 03:30 Asia/Dhaka (after the M01.05 deletion job at 03:00), the retention job runs each policy in BR-M26.06-02: it selects rows past their period, skips subjects under hold, deletes or anonymizes in batches of 1,000 (each batch one transaction), and records the counts in `job_runs`. A failure raises NTF-10.
3. Closed businesses past their period are listed for the Super admin once a month; nothing is deleted until the Super admin confirms the list (FR-M26.06-05; OI-61).
4. Legal holds: Super or Operations places a hold with a reason; the job skips that subject; a reminder appears when `review_on` passes; release needs a reason.
5. PG-D21 "সংরক্ষণকাল" shows the last run of each policy, rows affected, errors, and the holds.
6. Hosting: the hosting decision (OI-03) is recorded against the checklist in BR-M26.06-06 before any production data exists.

FR-M26.06-01. The repository shall hold a data register that covers every table and column, with class, retention policy, erase action and processors.

FR-M26.06-02. CI shall fail when a column has no register entry, or an entry names a column that does not exist.

FR-M26.06-03. A nightly job shall apply every retention policy in BR-M26.06-02, record each policy's result in `job_runs`, and raise NTF-10 on failure.

FR-M26.06-04. The job shall skip every row of a subject under an active legal hold. It shall also skip audit partitions, log files and `system_alerts` rows inside the log-hold window of a breach incident that is open or was closed less than 30 days ago (FR-M26.08-07). Who may place a hold, and on what grounds, is [PROPOSED, OI-61].

FR-M26.06-05. The job shall never delete part of an active business's ledger, vouchers or stock. A closed business is removed only as a whole, after its retention period, after a Super admin confirms the list, and by a separate maintenance database role that has the delete rights the application role lacks [ASSUMPTION — OI-20].

FR-M26.06-06. The processor register (BR-M26.06-05) shall list every outside service, the data it receives and where it processes it. A new processor needs the product owner's approval and, until G2 is answered, the lawyer's [BLOCKED-G2].

FR-M26.06-07. Until G2 is answered, no real personal data shall be loaded into any environment; development, staging and demos use synthetic data only [PROPOSED].

FR-M26.06-08. The AI provider shall receive only masked text (and audio for transcription), only for pilot businesses, and only from users with `ai_processing` consent (Plan AI rule; M36; LEG-14) [BLOCKED-G2].

FR-M26.06-09. R1 shall use no GPS partner. Coordinates captured by the app (M03.08) are stored only in the platform's own database (OI-43).

FR-M26.06-10. Push messages (M22.02, MS2) shall show no amounts or personal details on the lock screen; details appear after the app opens [PROPOSED].

FR-M26.06-11. Error tracking shall receive only scrubbed events (FR-M26.01-06).

FR-M26.06-12. Deleted data shall disappear from backups when those backups age out; backup retention is set in M26.02 (Part 5).

FR-M26.06-13. Before a policy page is published (M24.04), its data section shall be checked against the register and the processor register [PROPOSED].

**4. Business rules**

BR-M26.06-01. Classes are those of Part 1 §5.9.

BR-M26.06-02. Retention policies (periods [PROPOSED]; legal periods [ASSUMPTION — OI-20]):

| Policy key | Data | Period | Action | Setting |
|---|---|---|---|---|
| `otp` | `otp_requests` | 30 days | Delete | `retention.otp_days` |
| `sync_results` | `sync_op_results`, `sync_batches` | 30 days | Delete | `retention.sync_results_days` |
| `idempotency` | `idempotency_keys` | 24 hours | Delete | — |
| `sync_changes` | `sync_changes` | 90 days | Delete; a phone whose cursor is older gets a full re-download (`resync_entities: ["*"]`) | `retention.sync_changes_days` |
| `ai_logs` | `ai_requests` text and draft; `ai_review_items` note and suggested evaluation case | 90 days | Set text and draft to NULL; keep counts and cost. The same run clears `ai_review_items.note` and `eval_suggestion` and sets `pending` review items of the cleared requests to `expired` | `retention.ai_days` [BLOCKED-G2] |
| `notifications` | `notifications` | 1 year | Delete | `retention.notifications_days` |
| `audit` | `audit_logs` | 6 years | Drop monthly partitions older than the period | `retention.audit_years` |
| `closed_business` | A closed business and all its rows | 6 years after its last entry date | Delete after Super admin confirmation | `retention.business_years` |
| `export_files` | Files of `data_exports` and admin CSV exports | 7 days (admin CSV: 24 hours) | Delete the file, keep the row | `retention.export_file_days` |
| `import_files` | Files of `location_imports` | 1 year | Delete the file, keep the row | `retention.import_file_days` |
| `job_runs` | `job_runs` | 2 years | Delete | — |
| `system_alerts` | `system_alerts` | 1 year | Delete | `retention.system_alerts_days` |
| `restore_tests` | `restore_tests` | 6 years [ASSUMPTION — OI-20] | Delete | — |
| `breach_incidents` | `breach_incidents`, `breach_incident_events`, `breach_incident_subjects` | 6 years after the incident is closed | Never deleted by the nightly job; removed only after Super admin confirmation, as a closed business | — |

BR-M26.06-03. Example run, 09/12/2026 03:30: `otp` 1,240 rows deleted; `sync_results` 18,400; `notifications` 0 (nothing is a year old yet); `ai_logs` 0 (AI starts in MS4). Each result is one `job_runs` row.

BR-M26.06-04. Legal hold example: on 01/12/2026 an operations admin places a hold on a business because of a written request from the authorities, with review on 01/03/2027. When that business reaches its retention end, the purge list leaves it out.

BR-M26.06-05. Processor register for R1:

| Processor | Purpose | Data sent | Personal data | Where | Status |
|---|---|---|---|---|---|
| SMS gateway | OTP, invites, alerts (M22.01) | Mobile number, message text | Yes | Bangladesh operator expected [UNVERIFIED] | Vendor open (OI-27) |
| Firebase Cloud Messaging | Push (M22.02, MS2) | Push token, generic text | Device identifier | Outside Bangladesh | [BLOCKED-G2] |
| Object storage (S3-compatible) | Photos, documents, export files | Files | Yes | Same as hosting | [BLOCKED-G2] |
| Error tracking | Crash and error reports | Scrubbed traces, device model, app build | Minimal | Vendor open | [BLOCKED-G2] |
| AI provider and speech-to-text | AI entry beta (M36, MS4) | Masked text; voice audio for transcription (not stored, Part 1 `ai_requests`) | Masked text; voice is personal | Probably outside Bangladesh | [BLOCKED-G2], pilot only, consent required (DISC-11, LEG-14). When chosen (OI-147), the model provider and the speech-to-text service get separate rows; each is approved through `ai.approved_providers` (FR-M36.01-11) |
| Log store and monitoring | Application logs and metrics (M26.03) | Application logs, metrics, IP addresses | Yes (IP addresses) | Vendor open | Vendor open (OI-140); [BLOCKED-G2] |
| External uptime check | Availability check (M26.03) | Calls `/health/ready` only | No | Vendor open | No personal data |
| Backup storage, if it is a different service from the hosting | Backups (M26.02) | Encrypted backups of everything | Yes | A location allowed by G2 | [BLOCKED-G2] |
| Google Play | App delivery and in-app update | What Google collects as the store | Google's own | Outside Bangladesh | Needed for distribution (LEG-10) |
| GPS partner | — | Nothing in R1 | — | — | Not used (R4) |

BR-M26.06-06. Hosting checklist [BLOCKED-G2]: allowed data location from the G2 answer; encrypted disks and backups; backups in a location allowed by G2; ability to meet RPO 15 minutes and RTO 4 hours (Plan §8); point-in-time recovery or WAL archive storage; write-once (object-lock) storage for backups; a separate account or location for backup copies; an isolated environment for restore tests in an allowed location (M26.02); a secret manager for keys (FR-M26.01-04); full export of data and files without lock-in; cost within the budget. The decision is recorded in Part 6 §10.

**5. Ledger and stock effect:** None. Retention never touches an active business's ledger or stock (FR-M26.06-05).

**6. Status flow**

Legal hold (`retention_holds`):

| From | To | Who | Condition | Side effects |
|---|---|---|---|---|
| (new) | `active` | Super or Operations | Reason; no other active hold on the subject | The job skips the subject |
| `active` | `active` (reviewed) | Super or Operations | Review date passed; new review date | — |
| `active` | `released` | Super or Operations | Reason | The subject is handled by the next run |

Job run (`job_runs.status`): `running` → `succeeded`, `partial` (stopped by the time limit; continues next night) or `failed` (NTF-10).

**7. Permissions**

| Key | Label (BN / EN) | Default platform roles |
|---|---|---|
| `admin.retention.view` | সংরক্ষণকালের ফল দেখা / View retention runs and holds | Super, Operations |
| `admin.retention.hold` | আইনি সংরক্ষণ দেওয়া ও তোলা / Place and release legal holds | Super, Operations |
| `admin.retention.confirm_purge` | বন্ধ ব্যবসার ডাটা মোছা অনুমোদন / Confirm purge of closed businesses | Super |

**8. Messages**

| ID | Key | Bangla | English |
|---|---|---|---|
| MSG-M26.06-01 | `core.security.retention.run_done` | সংরক্ষণকাল শেষ হওয়া ডাটা মোছা হয়েছে: {policy} — {rows}টি সারি | Data past its retention period was removed: {policy} — {rows} rows |
| MSG-M26.06-02 | `core.security.retention.run_failed` | {policy} মোছার কাজ ব্যর্থ হয়েছে। টেকনিক্যাল দলকে জানানো হয়েছে। | The {policy} removal job failed. The technical team has been told. |
| MSG-M26.06-03 | `core.security.retention.hold_placed` | {subject}-এর ডাটা আইনি কারণে রাখা থাকবে; মোছার কাজে বাদ যাবে | {subject}'s data is held for legal reasons and will be skipped by removal jobs |
| MSG-M26.06-04 | `core.security.retention.hold_released` | {subject}-এর আইনি সংরক্ষণ তুলে নেওয়া হয়েছে | The legal hold on {subject} has been released |
| MSG-M26.06-05 | `core.security.retention.hold_review` | {n}টি আইনি সংরক্ষণের পর্যালোচনার তারিখ পার হয়েছে; দেখে নিন | {n} legal holds are past their review date; please check them |
| MSG-M26.06-06 | `core.security.retention.purge_confirm` | {n}টি বন্ধ ব্যবসার সব ডাটা স্থায়ীভাবে মুছে যাবে। নিশ্চিত? | All data of {n} closed businesses will be deleted for good. Are you sure? |
| MSG-M26.06-07 | `core.security.register.missing` | data register-এ {table}.{column} নেই। শ্রেণি ও সংরক্ষণকাল যোগ করুন। | {table}.{column} is missing from the data register. Add its class and retention. |
| MSG-M26.06-08 | `core.security.retention.hold_exists` | {subject}-এর উপর আগেই একটি আইনি সংরক্ষণ চালু আছে | {subject} already has an active legal hold |

**9. Edge cases**

| Category | Case | Expected behaviour |
|---|---|---|
| Empty data | The first night, nothing is past its period | Each policy writes a `job_runs` row with 0 rows; no alert |
| Duplicates | Two scheduler instances start the job together | A PostgreSQL advisory lock lets one run; the other exits at once |
| Deleting a referenced record | A closed business's purge meets FK `RESTRICT` between its tables | The maintenance job deletes in dependency order inside the business (lines before entries, entries before vouchers …); any failure rolls back that business and reports it |
| Cancellation | The Super admin cancels the purge confirmation | Nothing is deleted; the list is offered again next month |
| Concurrency | A user's data export (M26.07) runs while old notifications are deleted | The export reads in a repeatable-read snapshot; the deletion does not change its result |
| 7 days offline | A phone returns after 100 days; its pull cursor is older than the 90-day `sync_changes` horizon | Its unsent ops are pushed first; the pull answers `resync_entities: ["*"]` and the business is downloaded again |
| Module disabled | A business has `agri.labor` switched off | Its labour data is not purged early: switching off hides, never deletes (MOD M31 rule); the normal periods apply |
| Permission removed | An operations admin loses `admin.retention.hold` | Placing or releasing a hold returns 403 |
| Closed period | — | Retention never deletes ledger rows of an active business, so lock dates are never affected |
| Mixed digits | A retention setting typed "৩০" | Read as 30 |
| Very large values | 10 million notification rows are due in one night | Batches of 1,000 with a 50 ms pause; after 2 hours the run stops as `partial` and continues the next night |

**10. API:** no public endpoint. Admin actions and jobs:

| Action or job | Where | Permission | Audit event |
|---|---|---|---|
| View runs and holds | PG-D21 "সংরক্ষণকাল" | `admin.retention.view` | — |
| Place, review, release a hold | PG-D21 | `admin.retention.hold` | `admin.retention.hold_placed`, `admin.retention.hold_reviewed`, `admin.retention.hold_released` |
| Confirm closed-business purge | PG-D21 | `admin.retention.confirm_purge` + step-up | `admin.retention.purge_confirmed` |
| Nightly job `RunRetention` | Scheduler 03:30 | System | `core.security.retention.run` (policy, rows, duration) |
| CI test `DataRegisterTest` | CI | — | — |

**11. Audit events:** as in the table above.

**12. AI:** No. AI logs are one of the retained data kinds (`ai_logs`).

**13. Acceptance criteria**

AC-M26.06-01 (negative). Given a migration adds `parties.whatsapp_note` without a register entry, when CI runs, then `DataRegisterTest` fails with MSG-M26.06-07 naming the column.

AC-M26.06-02. Given OTP rows created 31 days and 29 days ago, when the nightly job runs, then the 31-day row is deleted, the 29-day row stays, and `job_runs` records 1 row for policy `otp`.

AC-M26.06-03 (negative). Given a closed business past its retention period with an active legal hold, when the monthly purge list is built, then the business is not on it.

AC-M26.06-04 (negative). Given a closed business on the purge list, when the Super admin has not confirmed, then none of its rows is deleted.

AC-M26.06-05 (offline). Given a phone with a pull cursor older than 90 days and 4 unsent ops, when it syncs, then the 4 ops are pushed first and the pull answers `resync_entities: ["*"]`.

---

## 3.10 M31 · Module Registry, Business Type & Field Definition (`core.registry`) — MS1 part

| Item | Value |
|---|---|
| Release and milestone | R1 · MS1 (M31.01–M31.06). M31.07 (forms generated from field definitions) is MS2 (Part 3). |
| Actors | Owner (switches modules on and off), Manager (views), Platform admins (Super and Rollout change; Content views; §2.4), Developers (manifests), System |
| Depends on | M02 (roles and permissions). Every other module depends on this one. |
| Tables | `modules`, `module_dependencies`, `business_types`, `business_type_modules`, `business_type_templates`, `business_modules`, `module_rollout_targets`, `entity_types`, `field_definitions`, `platform_settings` (`fields.version`) |
| Switch off | Never (always on, §2.2) |

This module is the base of "all SMEs on one platform" (Plan §1). A new business type (shop, supplier, transport) is added in later releases by new manifests, presets, entity types and field definitions; the core tables and the shared screens do not change (Plan §1 "new module steps"; rules 14, 18, 20 and 23).

### M31.01 · Module catalogue and manifest

**M31.01 · Module catalogue and manifest · MS1 · Core · M31 (`core.registry`) · depends on M02.03 · tables `modules`, `module_dependencies`, `entity_types`, `field_definitions` (declared rows), `role_permissions` (keys only) · no entity type**

**1. Description and user story**

Every module carries one manifest in code. The manifest is the only place that declares what a module adds to the platform: its key and layer, names, dependencies, permissions, menu entries, reports, dashboard cards, platform location metrics, settings, entity types, sync entities, posting rules and billable unit. A deploy command validates every manifest and copies it into the `modules` table, so the permission editor (M02.03), the menu (M31.05), the module switches (M31.03), the sync scope (M31.04) and the report list (M23.06) all read the same source. Admins see the catalogue read-only; it changes only through a release (Plan §1 "new module steps", step 4).

As a developer adding the shop module in R2, I want to declare its screens, permissions and fields in one file so that it appears in the catalogue, the role editor and the menu without any change in core code.

As a rollout admin, I want to see every module with its version, dependencies and stage on PG-D12 so that I know what is live before I choose pilot businesses (M24.10, Part 5).

**2. Input fields** (manifest file `app/Modules/<Module>/module.php`; changed only through code review)

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `key` | — | string | Y | `^(core\|commerce\|ai\|agri\|transport)\.[a-z_]{2,40}$`; prefix equals `layer` | — | Platform | `modules.key` | N |
| `layer` | স্তর / Layer | enum | Y | `core`, `commerce`, `ai`, `agri`, `transport` | — | — | `modules.layer` | N |
| `name_bn`, `name_en` | নাম / Name | string | Y | 2–80 characters each | — | Platform | `modules.name_bn`, `name_en` | N |
| `release` | রিলিজ / Release | enum | Y | `R1`–`R4` | — | — | `modules.release` | N |
| `version` | সংস্করণ / Version | string | Y | Semantic version `MAJOR.MINOR.PATCH` | — | — | `modules.manifest_version` | N |
| `depends_on` | নির্ভরতা / Depends on | key list | N | Existing module keys; no cycle; layer rule BR-M31.01-03 | Empty | — | `module_dependencies` | N |
| `always_on` | সবসময় চালু / Always on | bool | Y | Must match §2.2 | false | — | `modules.is_always_on` | N |
| `permissions[]` | অনুমতি / Permissions | list | N | Each: `key` = `<module key>.<resource>.<action>`; `label_bn`, `label_en`; `owner_only`; `default_roles` (template role keys) | Empty | Platform | `modules.manifest` | N |
| `retired_permissions[]` | বাতিল অনুমতি / Retired permissions | key list | N | Keys once declared by this module | Empty | — | `modules.manifest` | N |
| `menu` | মেনু / Menu | object | N | `tabs`, `quick_entry`, `more`, `web_sidebar`; each entry has `key`, labels, `route`, optional `permission`, `online_only`, `min_app_build`, `sort` | Empty | Route unique per platform | `modules.manifest` | N |
| `reports[]` | রিপোর্ট / Reports | list | N | The entry fields of M23.06 item 2: `key`, `doc_id`, labels, descriptions, `kind`, `scope`, `group`, `permission`, `money_permission`, `export_permission`, `formats`, `requires_modules`, `business_types`, `route_app`, `route_web`, `api`, `offline`, `min_app_build`, `sort`; rules BR-M23.06-02 | Empty | Platform (reports and cards together) | `modules.manifest` | N |
| `cards[]` | — | list | N | The `cards[]` entry fields of M23.06 (M23.03 dashboard); rules BR-M23.06-02 | Empty | Platform (reports and cards together) | `modules.manifest` | N |
| `location_metrics[]` | — | list | N | Each: key, BN and EN labels, unit (`count`, `area_dec`, `qty_base_kg`), dimension (`none`, `crop`, `crop_season`) and the class that returns the value per location and dimension (FR-M23.04-03); key, label and uniqueness rules of BR-M23.06-02 | Empty | Platform | `modules.manifest` | N |
| `settings` | সেটিংস / Settings | field list | N | Field definitions with entity `module_settings`, type = module key (M31.06 rules) | Empty | — | `field_definitions` rows | N |
| `entity_types[]` | ধরন / Entity types | list | N | `entity`, `type_key`, labels, `rules` (M31.06) | Empty | (entity, type_key) | `entity_types` rows | N |
| `sync_entities[]` | sync-এর ধরন / Sync entities | list | N | Entity names; each owned by exactly one module, and for the shared entities `activity`, `voucher`, `asset`, `operation` and `schedule` each type owned by exactly one module (BR-M25.05-01); `direction` (`push`, `pull`, `both`) | Empty | Platform | `modules.manifest` | N |
| `posting_rules[]` | হিসাব-নিয়ম / Posting rules | list | N | Voucher or operation types this module posts through M13.11 | Empty | — | `modules.manifest` | N |
| `billable_unit` | বিলের একক / Billable unit | string | N | Must be null in R1 (billing is R2, M32) | null | — | `modules.manifest` | N |
| `on_enable` | চালু হলে / On enable | class list | N | Idempotent seeders run when a business switches the module on | Empty | — | Code | N |

**3. Workflow and functional requirements**

1. A developer adds or changes `module.php` and raises its `version`.
2. CI runs `php artisan modules:validate`, which applies BR-M31.01-02 to every manifest and fails the build on any error.
3. Each deploy runs `php artisan modules:sync` before the new code takes traffic. In one transaction it upserts `modules` (with the cached `manifest`), replaces `module_dependencies`, upserts the declared entity types and field definitions (M31.06 change rules apply), and refreshes the permission catalogue.
4. If the permission catalogue changed, every business's `config_version` increases by 1 (with a single statement), so phones reload menus and permissions at their next pull.
5. New permission keys of a module that a business already has on are given to that business's Owner role only; other roles get them when the owner ticks them (AC-M02.03-04). At business creation, `default_roles` fill the template roles (FR-M02.03-05).
6. PG-D12 lists the catalogue: key, names, layer, release, version, always on, dependencies, stage (M24.10) and the number of businesses with the module on. Nothing on PG-D12 edits a manifest.

FR-M31.01-01. Every module shall have exactly one manifest in code, and the manifest shall be the only source of the module's key, dependencies, permissions, menu entries, reports, dashboard cards, platform location metrics, settings, entity types, sync entities and posting rules.

FR-M31.01-02. CI shall run the manifest validation in BR-M31.01-02 and fail on any error.

FR-M31.01-03. The deploy shall run `modules:sync`; if it fails, the deploy stops and the previous release keeps running.

FR-M31.01-04. `modules:sync` shall be idempotent: running it twice with the same code changes nothing the second time.

FR-M31.01-05. A permission key shall never be renamed or reused for another meaning. A key no longer needed is moved to `retired_permissions`; it is removed from every role, hidden from the role editor, and stays readable in old audit entries.

FR-M31.01-06. A module key shall never be renamed or deleted; a module that is no longer offered gets release stage `retired` [PROPOSED] and is hidden from switches and presets.

FR-M31.01-07. A change to the permission catalogue or to a menu shall increase every affected business's `config_version`.

FR-M31.01-08. The admin panel shall show the catalogue read-only on PG-D12 (`admin.module.view`); the rollout stage is edited by M24.10 (Part 5).

FR-M31.01-09. In R1 every `billable_unit` shall be null; the billing module (M32, R2) reads it.

FR-M31.01-10. An architecture test shall check that a module's code reads another module's tables only through that module's published services or events (Plan rule 14), and that every route, job and sync entity belongs to a declared module (M31.04).

**4. Business rules**

BR-M31.01-01. Sample manifest (shortened) for `agri.harvest`:

```php
return [
    'key' => 'agri.harvest', 'layer' => 'agri', 'release' => 'R1', 'version' => '1.0.0',
    'name_bn' => 'ফসল তোলা ও লট', 'name_en' => 'Harvest & lots',
    'depends_on' => ['agri.crop_cycle', 'core.inventory'], 'always_on' => false,
    'permissions' => [
        ['key' => 'agri.harvest.harvest.create', 'label_bn' => 'ফসল তোলা লেখা', 'label_en' => 'Record harvests',
         'owner_only' => false, 'default_roles' => ['owner', 'manager', 'data_entry']],
        ['key' => 'agri.harvest.harvest.reverse', 'label_bn' => 'ফসল তোলা বাতিল', 'label_en' => 'Reverse harvests',
         'owner_only' => false, 'default_roles' => ['owner', 'manager']],
    ],
    'menu' => ['quick_entry' => [['key' => 'harvest', 'label_bn' => 'ফসল তোলা', 'label_en' => 'Harvest',
               'route' => '/harvests/new', 'permission' => 'agri.harvest.harvest.create', 'sort' => 80]]],
    'sync_entities' => [['entity' => 'harvest', 'direction' => 'both']],
    'posting_rules' => ['operation:harvest'],
    'billable_unit' => null,
];
```

BR-M31.01-02. Validation rules (each is a CI error):

| Rule | Example of a failure |
|---|---|
| Key matches the pattern and its prefix equals `layer` | `agri.Harvest`; or key `agri.x` with layer `core` |
| Names present in both languages | `name_bn` missing |
| Every `depends_on` key exists | `agri.harvest` depends on `agri.storage`, which no manifest declares |
| No dependency cycle | `agri.farm` → `core.asset` → `agri.farm` |
| Layer rule (BR-M31.01-03) | `core.sales` depends on `agri.farm` |
| Permission key starts with the module key and has three parts | `core.sales.create`; or `agri.harvest` declares `core.sales.sale.reverse` |
| Every `default_roles` entry is a template role key; `owner_only` keys list only `owner` | `default_roles: ['data_entry']` on an `owner_only` key |
| A sync entity is declared by one module only; for the shared entities `activity`, `voucher`, `asset`, `operation` and `schedule` the check applies per type: each type is declared by one module, as BR-M25.05-01 lists them | `item` declared by `core.master` and `core.inventory`; or `voucher` type `sale` declared by two modules |
| Menu `permission` keys exist in some manifest; routes are unique per platform | Two modules declare `/harvests/new` |
| A permission or module key that existed before is still present or retired | `agri.labor.wage.pay` vanished without being retired |
| `always_on` matches §2.2 | `core.ledger` declares `always_on: false` |
| `billable_unit` is null in R1 | `'billable_unit' => 'hectare'` |
| Entries of `reports[]`, `cards[]` and `location_metrics[]` follow the rules of BR-M23.06-02 | `agri.harvest` declares the report key `core.report.yield` |

BR-M31.01-03. Layer rule: a `core` module may depend only on `core` modules; `commerce`, `agri` and `transport` modules may depend on `core` modules and on modules of their own layer; `ai` may depend on `core` only and is reached by other modules through events. No vertical may depend on another vertical (Plan rule 14).

BR-M31.01-04. R1 has the 23 modules of §2.2: 22 business modules, which each business has a `business_modules` row for, plus `core.admin`, which is platform level and never appears in `business_modules`. `core.registry` is one of the business modules and is always on.

**5. Ledger and stock effect:** None. Posting rules are declared here and executed by M13.11.

**6. Status flow** (module release stage, set by M24.10 in Part 5): `internal` → `pilot` → `beta` → `general`; any stage → `retired` [PROPOSED]. Manifests themselves have no status; their version changes with each release.

**7. Permissions**

| Key | Label (BN / EN) | Default platform roles |
|---|---|---|
| `admin.module.view` | মডিউলের তালিকা দেখা / View the module catalogue | Super, Rollout (§2.4) |

The rollout stage keys are defined with M24.10 (Part 5).

**8. Messages** (shown in CI output and on PG-D12)

| ID | Key | Bangla | English |
|---|---|---|---|
| MSG-M31.01-01 | `core.registry.manifest.invalid` | মডিউল {module}-এর manifest-এ ভুল আছে: {rule} | The manifest of module {module} has an error: {rule} |
| MSG-M31.01-02 | `core.registry.manifest.cycle` | মডিউলের নির্ভরতায় চক্র আছে: {path} | The module dependencies contain a cycle: {path} |
| MSG-M31.01-03 | `core.registry.manifest.key_removed` | অনুমতি {key} মুছে ফেলা যাবে না; retired_permissions-এ রাখুন | Permission {key} cannot be removed; move it to retired_permissions |
| MSG-M31.01-04 | `core.registry.manifest.synced` | মডিউলের তালিকা হালনাগাদ হয়েছে: {added}টি নতুন, {changed}টি বদলেছে | The module catalogue was updated: {added} new, {changed} changed |
| MSG-M31.01-05 | `core.registry.manifest.read_only` | মডিউলের তথ্য শুধু নতুন রিলিজে বদলায়; এখানে বদলানো যাবে না | Module details change only with a new release; they cannot be edited here |

**9. Edge cases**

| Category | Case | Expected behaviour |
|---|---|---|
| Empty data | A module declares no permissions and no menu (for example `core.sync`) | Valid; it still appears on PG-D12 and still takes part in dependency checks |
| Duplicates | Two manifests declare the same key | CI fails with MSG-M31.01-01 naming both files |
| Deleting a referenced record | A permission key held by 300 roles is dropped from a manifest | CI fails with MSG-M31.01-03 unless the key is moved to `retired_permissions`; when retired, it is removed from roles in the same `modules:sync` transaction |
| Cancellation | A deploy is stopped after `modules:sync` began | The transaction rolls back; the catalogue stays at the previous release |
| Concurrency | Two app servers run `modules:sync` during a rolling deploy | A PostgreSQL advisory lock lets one run; the other waits and then finds nothing to change (FR-M31.01-04) |
| 7 days offline | A phone offline for 7 days still holds the old permission list | Its ops are checked against the new permissions on arrival; ops needing a retired key are rejected with `FORBIDDEN`; the next pull brings the new menu |
| Module disabled | A manifest changes for a module that a business has switched off | The catalogue updates; the business's switch and data stay as they were |
| Permission removed | A support admin without `admin.module.view` opens PG-D12 | 403 |
| Closed period | — | N/A: no business dates |
| Mixed digits | A manifest version written "১.০.০" | CI fails: versions use ASCII digits |
| Very large values | A manifest with 400 permission keys | Accepted; the role editor groups keys by resource; the cached `manifest` JSONB stays below 1 MB |

**10. API:** no business endpoint. Commands and admin view:

| Command or view | Who | Effect |
|---|---|---|
| `php artisan modules:validate` | CI | Checks BR-M31.01-02; exit code 1 on any error |
| `php artisan modules:sync` | Deploy | Upserts the catalogue; writes audit `core.registry.manifest.synced` |
| PG-D12 catalogue tab | `admin.module.view` | Read-only list and detail of each module |

**11. Audit events:** `core.registry.manifest.synced` (actor `system`; modules added and changed, permission keys added and retired, release version).

**12. AI:** No. Later, the AI gateway (M36) reads which modules a business has on to decide which drafts it may offer.

**13. Acceptance criteria**

AC-M31.01-01. Given the R1 manifests, when `modules:sync` runs on an empty database, then `modules` holds the 23 modules of §2.2 with their dependencies, and a second run changes nothing.

AC-M31.01-02 (negative). Given a branch where `core.sales` declares a dependency on `agri.farm`, when CI runs, then `modules:validate` fails with MSG-M31.01-01 naming the layer rule.

AC-M31.01-03 (negative). Given `agri.labor.wage.pay` is removed from the manifest without being retired, when CI runs, then it fails with MSG-M31.01-03.

AC-M31.01-04. Given a release adds the key `agri.harvest.lot.split`, when it is deployed, then the Owner role of every business with `agri.harvest` on holds the key, no other role does, and every such business's `config_version` has increased by 1.

---

### M31.02 · Business type and default module preset

**M31.02 · Business type and default module preset · MS1 · Core · M31 (`core.registry`) · depends on M31.01, M04.06 · tables `business_types`, `business_type_modules`, `business_type_templates` · no entity type**

**1. Description and user story**

A business type is a named starting point: which modules are on by default, which the owner may add, and which templates (accounts, units, categories, roles) are copied in (M04.06). The owner picks a type when creating a business (PG-A10, M02.01); after that the owner changes modules one by one (M31.03), and the type itself is never changed in R1 [PROPOSED]. In R1 only "কৃষক / খামার" is selectable; shop, supplier and transport appear as "শীঘ্রই" (§5.6).

As a new user, I want to choose "কৃষক / খামার" and get a ready business with the farm modules on so that I can start without settings.

As a rollout admin, I want to change which optional modules a type offers without a release so that a pilot can try `core.document` early.

**2. Input fields**

Business type (admin, PG-D11 "Business types, presets and templates"):

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `key` | — | string | Y | `^[a-z_]{2,40}$`; set by a release, never changed | — | Platform | `business_types.key` | N |
| `name_bn`, `name_en` | নাম / Name | string | Y | 2–80 characters each | — | Platform | Columns | N |
| `status` | অবস্থা / Status | select | Y | `active`, `coming_soon` (BR-M31.02-03) | `coming_soon` | — | `business_types.status` | N |
| `icon` | আইকন / Icon | string | Y | A key from the app's icon set | — | — | `business_types.icon` | N |
| `sort` | ক্রম / Order | integer | Y | 0–999 | 100 | — | `business_types.sort` | N |
| `modules[].module_key` | মডিউল / Module | select | Y | A module whose release is current or earlier | — | (type, module) | `business_type_modules.module_key` | N |
| `modules[].mode` | ধরন / Mode | select | Y | `default`, `optional` | `optional` | — | `business_type_modules.mode` | N |
| `reason` | কারণ / Reason | string | Y | 10–250 characters | — | — | Audit | N |

Owner choice (PG-A10): `business_type_key` (select, required, an `active` type), sent with the business-creation request of M02.01.

**3. Workflow and functional requirements**

1. PG-A10 and the web counterpart in PG-W02 call `GET /business-types` and show one card per type. In R1 Agriculture (`farm`) is selectable. Shop, Supplier and Fleet / Transport (`transport`) are visible as “শীঘ্রই”. Selection requires `active` status.
2. The owner picks an active type. The M02.01 form previews always-on Core and that type's `default_modules` as automatic, with checkboxes for its eligible `optional_modules`. The server resolves the saved module configuration from the current preset at creation.
3. When the business is created (M02.01), the server writes one `business_modules` row for every R1 module except `core.admin` (22 rows, FR-M02.01-03): on for always-on and `default` modules, for the optional modules the owner ticked, and for their dependency closure; off for every other module. It then copies the active templates (M04.06).
4. Super and Rollout admins edit a type's module list and status on PG-D11. Changes apply to businesses created afterwards; existing businesses are never changed by a preset edit (BR-M31.02-02).

FR-M31.02-01. The system shall list business types with status, names and icon, sorted by `sort`, through a public endpoint.

FR-M31.02-02. Business creation shall accept only an `active` type.

FR-M31.02-03. At business creation the system shall write one `business_modules` row per R1 module except `core.admin`, switched on for every always-on module, every `default` module of the type, every optional module the owner ticked and the dependency closure of those, and switched off for all others (FR-M02.01-03).

FR-M31.02-04. A module in rollout stage `internal` or `pilot` shall never be `default` in a preset and shall not be offered as an optional module at business creation (M02.01). After creation it can be switched on only once M24.10 has made the business a rollout target (M31.03) [PROPOSED].

FR-M31.02-05. A type may become `active` only if it has at least one `default` vertical module and an active template of each kind: accounts, units, categories and roles (M04.06).

FR-M31.02-06. A preset change shall affect only businesses created after it. A business's type key shall not change after creation in R1 [PROPOSED].

FR-M31.02-07. Every preset change shall need a reason and shall be audited.

FR-M31.02-08. New business types (shop, supplier, transport) shall be added by a release that brings their manifests and templates; admins cannot create a type key [PROPOSED].

**4. Business rules**

BR-M31.02-01. R1 preset for `farm` (from §5.6):

| Module | Mode | Why |
|---|---|---|
| All always-on modules (§2.2) | On, cannot be switched off | Core |
| `agri.farm`, `agri.crop_cycle`, `agri.labor`, `agri.harvest` | default | The farm verticals |
| `core.inventory`, `core.purchase`, `core.sales`, `core.asset`, `core.operation` | default | Needed by the farm verticals |
| `core.document` | optional | Photos and papers; owner may switch on |
| `ai.assistant` | optional, stage `internal` | Row created off; reaches `pilot` only through M24.10 after the gates (FR-M24.10-04) |

BR-M31.02-02. Example: on 05/12/2026 a rollout admin makes `core.document` default for `farm`. রহিম খামার (created 01/12/2026) keeps `core.document` off; a business created on 06/12/2026 has it on.

BR-M31.02-03. `coming_soon` types are visible but not selectable. Showing them tells R1 users that the platform is for all SMEs, without promising a date [PROPOSED].

**5. Ledger and stock effect:** None. The chart of accounts copied at creation comes from M04.06; opening balances are M13.10 (MS4).

**6. Status flow** (`business_types.status`)

| From | To | Who | Condition | Side effects |
|---|---|---|---|---|
| (release) | `coming_soon` | Release | New type key | Card shows "শীঘ্রই" |
| `coming_soon` | `active` | Super | FR-M31.02-05 met; reason | Type selectable on PG-A10 |
| `active` | `coming_soon` | Super | Reason; no business-creation request in progress needs it | New businesses cannot pick it; existing businesses are not affected |

**7. Permissions**

| Key | Label (BN / EN) | Default platform roles |
|---|---|---|
| `admin.business_type.view` | ব্যবসার ধরন দেখা / View business types | Super, Rollout, Content (§2.4) |
| `admin.business_type.update` | ব্যবসার ধরন ও preset বদলানো / Change business types and presets | Super, Rollout (§2.4) |

Owners need no key to pick a type: the choice is part of business creation (M02.01).

**8. Messages**

| ID | Key | Bangla | English |
|---|---|---|---|
| MSG-M31.02-01 | `core.registry.business_type.title` | আপনার ব্যবসার ধরন বাছুন | Choose your type of business |
| MSG-M31.02-02 | `core.registry.business_type.coming_soon` | শীঘ্রই আসছে | Coming soon |
| MSG-M31.02-03 | `core.registry.business_type.not_available` | এই ধরনের ব্যবসা এখনো খোলা যাবে না | This type of business cannot be created yet |
| MSG-M31.02-04 | `core.admin.business_type.saved` | {type}-এর মডিউল তালিকা সংরক্ষিত। শুধু নতুন ব্যবসায় কাজ করবে। | The module list of {type} has been saved. It applies to new businesses only. |
| MSG-M31.02-05 | `core.admin.business_type.template_missing` | {type} চালু করা যাবে না: {kinds} টেমপ্লেট নেই | {type} cannot be activated: the {kinds} templates are missing |
| MSG-M31.02-06 | `core.admin.business_type.pilot_not_default` | পরীক্ষামূলক মডিউল ডিফল্ট করা যাবে না | A module in testing cannot be a default |

**9. Edge cases**

| Category | Case | Expected behaviour |
|---|---|---|
| Empty data | No type is `active` (fresh environment before seeding) | PG-A10 shows MSG-M31.02-03 for every card and business creation is impossible; the seeder makes `farm` active |
| Duplicates | A module listed twice in one preset | The primary key (type, module) refuses the second row |
| Deleting a referenced record | An admin removes `core.document` from the `farm` preset | Allowed; existing businesses keep their rows and data; new businesses no longer get the row |
| Cancellation | The owner goes back from PG-A10 | Nothing is stored; the type is sent only with the creation request |
| Concurrency | A type becomes `coming_soon` while an owner is filling M02.01 with it | Creation is refused with MSG-M31.02-03; the owner picks again |
| 7 days offline | — | N/A: business creation needs internet (M02.01) |
| Module disabled | A `default` module is later switched off by an owner | Normal M31.03 behaviour; the preset is not involved after creation |
| Permission removed | A rollout admin loses `admin.business_type.update` | Saving returns 403 |
| Closed period | — | N/A: no business dates |
| Mixed digits | The admin types sort "১০" | Read as 10 |
| Very large values | A preset with every module of the catalogue | Accepted if every dependency rule holds and no `internal` or `pilot` module is `default` |

**10. API**

```
GET /business-types?locale=bn                              public; cacheable 1 hour
← 200 [ { "key": "farm", "name": "কৃষক / খামার", "icon": "farm", "status": "active",
          "default_modules": ["agri.farm", "agri.crop_cycle", "agri.labor", "agri.harvest", "core.inventory",
                              "core.purchase", "core.sales", "core.asset", "core.operation"],
          "optional_modules": ["core.document"] },
        { "key": "shop", "name": "দোকান", "icon": "shop", "status": "coming_soon" }, { "key": "supplier", "name": "সরবরাহকারী", "icon": "supplier", "status": "coming_soon" }, { "key": "transport", "name": "গাড়ির বহর / Fleet", "icon": "transport", "status": "coming_soon" } ]
```

`optional_modules` lists only modules at stage `beta` or `general`, so `ai.assistant` (stage `internal` or `pilot`) is left out. Business creation is `POST /businesses` (M02.01) with `business_type_key`. Admin edits on PG-D11 use `admin.business_type.update` and write `admin.business_type.updated`.

**11. Audit events:** `admin.business_type.updated` (old and new module lists, status, reason).

**12. AI:** No.

**13. Acceptance criteria**

AC-M31.02-01. Given the R1 seed, when রহিম creates "রহিম খামার" with type `farm` and ticks no optional module, then `business_modules` has 22 rows: on for every always-on and default module, off for `core.document` and `ai.assistant`.

AC-M31.02-02 (negative). Given Shop, Supplier and Fleet / Transport are `coming_soon`, their cards are unavailable on PG-A10 and PG-W02. A direct `POST /businesses` for any of these keys returns `VALIDATION_FAILED` with MSG-M31.02-03 and creates nothing.

AC-M31.02-03. Given `core.document` becomes default for `farm` on 05/12/2026, when a business is created on 06/12/2026, then its `core.document` row is on, and রহিম খামার's row, created earlier, is still off.

AC-M31.02-04 (negative). Given `ai.assistant` is at stage `pilot`, when a rollout admin tries to make it default for `farm`, then MSG-M31.02-06 is shown and nothing changes.

---

### M31.03 · Module on and off per business, and module settings

**M31.03 · Module on and off per business, and module settings; dependency check · MS1 · Core · M31 (`core.registry`) · depends on M31.01, M31.02, M02.03 · tables `business_modules`, `businesses.config_version`, `field_definitions` (entity `module_settings`) · no entity type**

**1. Description and user story**

The owner switches optional modules on and off on PG-A63 (app) or PG-W21 (web) and fills each module's settings. Switching on also switches on what the module needs; switching off is refused while another switched-on module needs it, and is never possible for an always-on module (FR-M31.03-R01, R02). Switching off hides; it never deletes. Ledger lines already posted stay in every report (MOD M31 rule).

As an owner who stopped renting machines, I want to switch off machinery so that my staff no longer see it, and switch it on again next season with the old records still there.

Example (sample): রহিম switches on `core.document`; the app shows "কাগজ ও ছবি" in More after the next menu refresh. In March he tries to switch off `core.inventory`; the app answers that "ফসল তোলা ও লট" needs it.

**2. Input fields**

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `module_key` | মডিউল / Module | select | Y | A module of the business's type (default or optional), not always-on, release current or earlier; its stage visible to the business (BR-M24.10-02: `pilot` only for rollout targets, `internal` only where `REGISTRY_INTERNAL_VISIBLE` is true, `retired` never) | — | (business, module) | `business_modules.module_key` | N |
| `enabled` | চালু / On | bool | Y | BR-M31.03-01 and BR-M31.03-02 | Current value | — | `business_modules.enabled` | N |
| `confirm_dependencies` | নির্ভর মডিউলও চালু হবে / Also switch on needed modules | bool | Y when the closure adds modules | Must be true to proceed | false | — | Not stored | N |
| `settings.<key>` | from `field_definitions` | from the definition | from the definition | M31.06 rules for entity `module_settings`, type = module key | From the definition | — | `business_modules.settings` (JSONB) | N |
| `version` | — | integer | Y | Equals the current `businesses.config_version` | — | — | Optimistic check | N |

**3. Workflow and functional requirements**

Switch on:

1. PG-A63 lists the business's modules as cards: name, one-line description, switch, "সবসময় চালু" for always-on modules, "বিটা" for stage `beta`, and the modules each one needs.
2. The owner turns a switch on. The app calls `POST /businesses/{b}/modules/{key}/enable` without `confirm_dependencies`.
3. If the dependency closure adds modules that are off, the server answers 409 `MODULE_DEPENDENCY` with the list and nothing changes; the app shows MSG-M31.03-01 and repeats the call with `confirm_dependencies: true`.
4. In one transaction the server switches on the module and its closure, sets `enabled_at` and `enabled_by`, runs each module's `on_enable` seeders, increases `config_version`, and writes the audit entry.
5. Ops held with `MODULE_DISABLED` on phones are released at their next pull (BR-M25.01-06), and the next pull asks for the module's data again (`resync_entities`, M31.04).

Switch off:

1. The owner turns a switch off; the app shows MSG-M31.03-03 with what will be hidden and confirms.
2. The server refuses with 409 `MODULE_DEPENDENCY` if a switched-on module depends on this one (naming them), and with `FORBIDDEN` for an always-on module.
3. Otherwise, in one transaction: `enabled = false`, `disabled_at`, `disabled_by`; `config_version` + 1; audit. From the next request, M31.04 hides the module's routes, data, schedules and notifications.

Settings: the module card's "সেটিংস" opens a form generated from the module's `module_settings` field definitions (M31.07 builds the generic form in MS2; in MS1 the few R1 settings are rendered by the shared field widgets). Saving calls `PATCH /businesses/{b}/modules/{key}`.

FR-M31.03-01. Only the Owner shall switch modules and change module settings (`core.registry.module.update`, owner only, BR-M02.03-01); Manager may view. The only exception is the platform switch-offs of FR-M24.10-07 (target removal, rollback, `pilot` → `internal`, retirement), which set `business_modules.disabled_reason` and are audited with actor `admin`.

FR-M31.03-02. Switching on shall switch on the dependency closure after the owner confirms it (FR-M31.03-R01).

FR-M31.03-03. Switching off shall be refused while any switched-on module of the business depends on it (FR-M31.03-R02), and always for always-on modules (§2.2, OI-06).

FR-M31.03-04. Switching off shall delete nothing. The module's records, attachments and settings stay; ledger lines already posted stay in every ledger report and in the trial balance (M13.01).

FR-M31.03-05. While a module is off, its scheduled tasks shall not run and its notifications shall not be sent; nothing missed is sent later when it is switched on again [PROPOSED].

FR-M31.03-06. Module settings shall be validated against the field definitions of entity `module_settings` and type = module key (M31.06); unknown keys are refused with `UNKNOWN_FIELD`.

FR-M31.03-07. Every switch or settings change shall increase `config_version` by 1 and be audited with old and new values.

FR-M31.03-08. The request shall carry the `config_version` the screen was loaded with; a different current value returns `VERSION_CONFLICT`.

FR-M31.03-09. Switching modules and changing their settings shall need internet; the switch is disabled offline with MSG-M31.03-07.

FR-M31.03-10. A business that is `suspended` shall not change modules (`BUSINESS_SUSPENDED`).

FR-M31.03-11. In R1, switching a module on or off shall be free. When billing arrives (M32, R2), an unpaid bill limits the business (M32.06) and never switches modules off (MOD M31 rule).

**4. Business rules**

BR-M31.03-01. Dependency examples (R1 manifests; §2.2):

| Action | Result |
|---|---|
| Switch on `agri.harvest` while `core.inventory` is off | 409 with `["core.inventory"]`; after confirmation both are on |
| Switch off `core.inventory` while `agri.harvest` is on | Refused: "ফসল তোলা ও লট এটি ব্যবহার করে" |
| Switch off `core.asset` while `agri.farm` is on | Refused (§2.2 "No while M05 is on") |
| Switch off `agri.labor` | Allowed: no switched-on module depends on it |
| Switch off `core.ledger` | Refused: always on |

BR-M31.03-02. What switching off `agri.labor` does (sample, 10/03/2027):

| Area | Effect |
|---|---|
| Menu | "শ্রমিক", "হাজিরা" and the attendance quick entry disappear after the next menu refresh |
| API | Every `agri.labor` route returns `MODULE_DISABLED` |
| Data | Attendance and wage records (`activity` and `voucher` rows whose module is `agri.labor`) and machines (`asset` rows of type `machine`) stay, hidden. Workers are parties of `core.party` and stay visible |
| Ledger | The wage expense lines posted until 10/03/2027 stay in the cashbook, the expense report and the trial balance |
| Crop cycle cost | Labour costs already allocated to crop cycles stay |
| Schedules | Wage reminders stop |
| Phones | Unsent attendance ops become `held` (BR-M25.01-06) |

BR-M31.03-03. Settings example: `core.sales` declares the setting `allow_sale_without_stock` (bool, default false) [PROPOSED]. রহিম turns it on; the JSONB becomes `{"allow_sale_without_stock": true}` and `config_version` 7 → 8.

**5. Ledger and stock effect:** None. Switching modules posts nothing and reverses nothing.

**6. Status flow** (`business_modules.enabled`)

| From | To | Who | Condition | Side effects |
|---|---|---|---|---|
| (business created) | on or off | System | Preset (M31.02) | — |
| off | on | Owner | Dependencies confirmed; business active | Closure switched on; `on_enable` seeders; `config_version` + 1; held ops released; resync |
| on | off | Owner | No switched-on dependant; not always-on; business active | Routes, data, schedules and notifications hidden; `config_version` + 1 |
| on | off | Platform admin through M24.10 | Target removal, rollback, `pilot` → `internal` or retirement (FR-M24.10-07) | As for the Owner's switch-off; `business_modules.disabled_reason` set; audited with actor `admin` |

**7. Permissions**

| Key | Label (BN / EN) | Owner | Manager | Data entry | Viewer |
|---|---|---|---|---|---|
| `core.registry.module.view` | মডিউল দেখা / View modules | ✓ | ✓ | — | — |
| `core.registry.module.update` | মডিউল চালু-বন্ধ ও সেটিংস / Switch modules and change their settings | ✓ (owner only) | — | — | — |

Admins see a business's modules read-only on PG-D05 (`admin.business.view`); they cannot switch them in R1 [PROPOSED].

**8. Messages**

| ID | Key | Bangla | English |
|---|---|---|---|
| MSG-M31.03-01 | `core.registry.module.needs_others` | "{module}" চালু করতে এগুলোও চালু হবে: {list}। চালু করবেন? | Switching on "{module}" will also switch on: {list}. Continue? |
| MSG-M31.03-02 | `core.registry.module.used_by_others` | "{module}" বন্ধ করা যাবে না, কারণ {list} এটি ব্যবহার করে। আগে সেগুলো বন্ধ করুন। | "{module}" cannot be switched off because {list} uses it. Switch those off first. |
| MSG-M31.03-03 | `core.registry.module.disable_confirm` | "{module}" বন্ধ করলে এর মেনু ও এন্ট্রি লুকানো থাকবে, মুছবে না। আগের হিসাব রিপোর্টে থাকবে। বন্ধ করবেন? | Switching off "{module}" hides its menu and entries; nothing is deleted. Past amounts stay in reports. Switch off? |
| MSG-M31.03-04 | `core.registry.module.always_on` | "{module}" সবসময় চালু থাকে; বন্ধ করা যায় না | "{module}" is always on and cannot be switched off |
| MSG-M31.03-05 | `core.registry.module.switched_on` | "{module}" চালু হয়েছে | "{module}" is now on |
| MSG-M31.03-06 | `core.registry.module.switched_off` | "{module}" বন্ধ হয়েছে। আবার চালু করলে সব তথ্য ফিরে আসবে। | "{module}" is now off. Switching it on again brings everything back. |
| MSG-M31.03-07 | `core.registry.module.needs_internet` | মডিউল চালু-বন্ধ করতে internet লাগবে | Switching modules needs internet |
| MSG-M31.03-08 | `core.registry.module.settings_saved` | "{module}"-এর সেটিংস সংরক্ষিত হয়েছে | The settings of "{module}" have been saved |
| MSG-M31.03-09 | `core.registry.module.changed_by_other` | এর মধ্যে অন্য কেউ ব্যবসার সেটিংস বদলেছেন। পাতাটি আবার খুলুন। | Someone else changed the business settings meanwhile. Please reopen the page. |

**9. Edge cases**

| Category | Case | Expected behaviour |
|---|---|---|
| Empty data | A business with no optional modules | PG-A63 shows only always-on and default cards; nothing else to switch |
| Duplicates | "চালু" tapped twice quickly | The second call finds the module already on and returns 200 without a new audit entry or `config_version` change |
| Deleting a referenced record | Switching off `agri.crop_cycle` while open crop cycles exist | Allowed if no switched-on module depends on it; the cycles stay open and hidden; they appear again when it is switched on |
| Cancellation | The owner cancels MSG-M31.03-01 | Nothing changes |
| Concurrency | The owner switches off `agri.labor` on the web while a manager's phone saves attendance online | The attendance request either finished before the switch or returns `MODULE_DISABLED`; no half state |
| Concurrency | The owner changes settings in two tabs | The second save returns `VERSION_CONFLICT` with MSG-M31.03-09 |
| 7 days offline | Staff phone offline for 7 days while `agri.labor` is switched off and on again | Its ops are `held` while it is off and applied after it is on; with the switch back on before the phone returns, they are simply applied |
| Module disabled | Switching off `core.document` while records have photos attached | Photos stay stored and hidden; records of other modules still show "১টি ছবি লুকানো আছে" without opening them |
| Permission removed | A manager calls the enable endpoint | `FORBIDDEN` (owner only) |
| Closed period | Switching off a module whose posted lines lie before the lock date | Allowed; nothing posted changes, so the lock date is not involved |
| Mixed digits | A numeric module setting typed "৩০" | Normalized to 30 before validation |
| Very large values | A dependency closure of 6 modules | All are listed in MSG-M31.03-01 and switched on together |

**10. API**

```
GET /businesses/{b}/modules                                core.registry.module.view
← 200 { "config_version": 7,
        "modules": [ { "key": "agri.labor", "name": "শ্রমিক ও যন্ত্র", "enabled": true, "always_on": false,
                       "stage": "general", "depends_on": ["agri.crop_cycle", "core.operation"],
                       "used_by_enabled": [], "settings": {}, "settings_fields_version": 12 },
                     { "key": "core.ledger", "name": "হিসাব", "enabled": true, "always_on": true, "…": "…" } ] }

POST /businesses/{b}/modules/agri.harvest/enable           core.registry.module.update (owner only)
→ { "version": 7, "confirm_dependencies": false }
← 409 { "error": { "code": "MODULE_DEPENDENCY", "message_key": "core.registry.module.needs_others",
                   "modules": ["core.inventory"], "trace_id": "…" } }
→ { "version": 7, "confirm_dependencies": true }
← 200 { "config_version": 8, "enabled": ["agri.harvest", "core.inventory"] }

POST /businesses/{b}/modules/core.inventory/disable        core.registry.module.update
→ { "version": 8 }
← 409 { "error": { "code": "MODULE_DEPENDENCY", "message_key": "core.registry.module.used_by_others",
                   "modules": ["agri.harvest"], "trace_id": "…" } }

PATCH /businesses/{b}/modules/core.sales                   core.registry.module.update
→ { "version": 8, "settings": { "allow_sale_without_stock": true } }
← 200 { "config_version": 9, "settings": { "allow_sale_without_stock": true } }
Errors: FORBIDDEN (not owner; always-on module), MODULE_DEPENDENCY, VERSION_CONFLICT, UNKNOWN_FIELD, VALIDATION_FAILED, BUSINESS_SUSPENDED
```

**11. Audit events:** `core.registry.module.enabled` (module, closure added), `core.registry.module.disabled`, `core.registry.module.settings_updated` (old and new values).

**12. AI:** No.

**13. Acceptance criteria**

AC-M31.03-01. Given `core.inventory` and `agri.harvest` are off, when the owner switches on `agri.harvest` and confirms MSG-M31.03-01, then both are on, `config_version` increased by exactly 1, and one audit entry lists both modules.

AC-M31.03-02 (negative). Given `agri.harvest` is on, when the owner switches off `core.inventory`, then the answer is 409 `MODULE_DEPENDENCY` naming `agri.harvest` and nothing changes.

AC-M31.03-03. Given ৳12,000.00 of wages were posted through `agri.labor`, when the owner switches it off, then the cashbook and trial balance still show the ৳12,000.00, and attendance routes return `MODULE_DISABLED`.

AC-M31.03-04 (negative). Given a manager signed in, when the manager calls the enable endpoint, then `FORBIDDEN` is returned and the audit log records the attempt.

AC-M31.03-05 (offline). Given the phone is offline, when the owner opens PG-A63, then the switches are disabled with MSG-M31.03-07 and the current states are shown from the cached config.

---

### M31.04 · Server enforcement: API middleware, background jobs and sync scope

**M31.04 · Server enforcement: API middleware, background job and sync scope · MS1 · Core · M31 (`core.registry`) · depends on M31.01, M31.03, M02.03, M25.01 · tables `business_modules`, `modules`, `module_rollout_targets` (read); `sync_changes.module_key` · no entity type**

**1. Description and user story**

The switch on PG-A63 is only a request; this feature is what makes it true everywhere. Every business route, every background job and every sync op and pulled change is checked against the business's enabled modules on the server. The app and the menu hide what is off, but the server never trusts them (Plan rule 15; MS1 exit condition).

As an owner who switched off machinery, I want it to be impossible for an old phone or a direct API call to add machine records, so that what I switch off really is off.

**2. Input fields:** None. The check reads the business ID of the request, the route's declared module and the cached set of enabled modules.

**3. Workflow and functional requirements**

Request (order as in FR-M02.03-02):

1. Authenticate; resolve the business from the route; check membership.
2. `module:<key>` middleware: is the module switched on for this business, and is its stage visible to the business (BR-M24.10-02: a `pilot` module needs a rollout target, an `internal` module is visible only where `REGISTRY_INTERNAL_VISIBLE` is true, a `retired` module never)? If not → `MODULE_DISABLED`.
3. Business suspended → writes return `BUSINESS_SUSPENDED`.
4. Permission check, then `update_own` where it applies.

Job: every business job extends `BusinessJob`, which declares its module. Before running, it re-checks the module; if off, it ends as `skipped` without retry and logs the reason.

Sync push: each op's entity maps to its owning module (M31.01 `sync_entities`); a disabled module gives the op result `rejected` with `MODULE_DISABLED`, which the phone treats as `held` (BR-M25.01-06).

Sync pull: changes are filtered by `sync_changes.module_key` against enabled modules. When a module has been switched on since the phone's last pull, the `config` block lists that module's entities in `resync_entities`, and the phone downloads them from the start. When a module is switched off, the phone hides its local data (it keeps it until a wipe or the module comes back).

Cache: the set of enabled modules is cached per business under the key `(business_id, config_version)`, so a switch takes effect on the next request without waiting for a timeout.

FR-M31.04-01. Every business route shall declare exactly one module through `module:<key>` middleware. An architecture test shall fail if a route under `/businesses/{b}/` has none.

FR-M31.04-02. A request to a route of a switched-off module, or of a module whose stage is not visible to the business under BR-M24.10-02 (a `pilot` module for a business that is not a rollout target, an `internal` module where `REGISTRY_INTERNAL_VISIBLE` is not true, any `retired` module), shall return 403 `MODULE_DISABLED` with the module key and change nothing.

FR-M31.04-03. Always-on modules shall pass the check without a database read.

FR-M31.04-04. Every queued business job shall declare its module, re-check it when it starts, and end as `skipped` (no retry, no failure alert) if the module is off.

FR-M31.04-05. Sync push shall check each op's owning module; ops of a switched-off module get `MODULE_DISABLED` and nothing is written.

FR-M31.04-06. Sync pull shall return only changes of enabled modules and shall set `resync_entities` for modules switched on since the phone's last pull.

FR-M31.04-07. Reports (M23) shall show ledger lines posted by a switched-off module under their accounts as usual; module-specific reports of a switched-off module are hidden.

FR-M31.04-08. Notifications and schedules of a switched-off module shall not be sent or run (FR-M31.03-05).

FR-M31.04-09. The enabled-module cache shall be keyed by `config_version`; no request may use a set older than the business's current `config_version`.

FR-M31.04-10. CI shall generate one test per business route and per sync entity that switches the owning module off and expects `MODULE_DISABLED`.

FR-M31.04-11. A "limited mode" hook (for unpaid bills, M32.06, R2) shall exist in the middleware and always pass in R1 [PROPOSED].

FR-M31.04-12. Cross-module reads inside one request (for example a sale reading items of `core.master`) shall use the owning module's service; a service of a switched-off module returns nothing rather than an error, so that shared screens still load.

**4. Business rules**

BR-M31.04-01. Decision table for one request:

| Member | Module on | Stage visible | Suspended | Permission | Result |
|---|---|---|---|---|---|
| No | — | — | — | — | `NOT_FOUND` |
| Yes | No | — | — | — | `MODULE_DISABLED` |
| Yes | Yes | No (BR-M24.10-02: `pilot` and not a target; `internal` where `REGISTRY_INTERNAL_VISIBLE` is not true; `retired`) | — | — | `MODULE_DISABLED` |
| Yes | Yes | Yes | Yes, write | — | `BUSINESS_SUSPENDED` |
| Yes | Yes | Yes | No | No | `FORBIDDEN` |
| Yes | Yes | Yes | No | Yes | Proceed |

BR-M31.04-02. Example: `agri.labor` is switched off at 10:00. At 10:00:05 a phone online calls `POST /businesses/{b}/attendance` → `MODULE_DISABLED`. At 10:30 the nightly-style wage reminder job for that business starts → `skipped`. At 11:00 an offline phone pushes 5 attendance ops → 5 × `MODULE_DISABLED`, held on the phone. At 12:00 the owner switches it on again; the phone's next pull carries `resync_entities: ["activity", "voucher", "asset"]` for the `activity` and `voucher` rows whose module is `agri.labor` and the `asset` rows of type `machine`, and the 5 held ops are sent and applied. Parties belong to `core.party` and were never hidden.

**5. Ledger and stock effect:** None. Ledger lines already posted are never hidden from ledger reports (FR-M31.04-07).

**6. Status flow:** No status. Jobs that are skipped are recorded with result `skipped` in the queue log.

**7. Permissions:** No new key. This feature enforces the module part of every permission check.

**8. Messages** (the `MODULE_DISABLED` error itself uses `core.registry.module.disabled` from Part 1 §3.0.13)

| ID | Key | Bangla | English |
|---|---|---|---|
| MSG-M31.04-01 | `core.registry.module.enabled` | "{module}" চালু হয়েছে; তথ্য নামানো হচ্ছে | "{module}" has been switched on; its data is downloading |
| MSG-M31.04-02 | `core.registry.module.not_in_pilot` | এই সুবিধা এখন শুধু পরীক্ষামূলক ব্যবসাগুলোর জন্য | This feature is only for businesses in the pilot for now |
| MSG-M31.04-03 | `core.registry.module.hidden_data` | "{module}" বন্ধ থাকায় এর তথ্য লুকানো আছে | This information is hidden because "{module}" is switched off |

**9. Edge cases**

| Category | Case | Expected behaviour |
|---|---|---|
| Empty data | A business has no `business_modules` row for a module (module added in a later release) | Treated as off; the next `modules:sync` adds the row as off (or on, for always-on modules) |
| Duplicates | A held op is sent twice after the module returns | The server returns the stored result of the first send (M25.03); one record. `replayed` appears only when the op's stored result has expired and the record check of FR-ID-03 finds the record |
| Deleting a referenced record | A sale (on) refers to a lot of `agri.harvest` (off) | The sale opens; the lot shows its number with MSG-M31.04-03 instead of a link |
| Cancellation | The owner switches a module on and off within a minute | Each change raises `config_version`; requests follow the current value; phones see only the latest state |
| Concurrency | A job is queued while the module is on and starts after it is switched off | The start-time check skips it (FR-M31.04-04) |
| 7 days offline | A phone returns after 7 days; meanwhile `agri.labor` was switched off | Its labour ops are held; its pull no longer includes labour changes; labour screens hide after the menu refresh |
| Module disabled | A web user has the attendance page open when the module goes off | The next action returns `MODULE_DISABLED`; the page shows `core.registry.module.disabled` (Part 1 §3.0.13) and the sidebar refreshes |
| Permission removed | Module on but the user's role lost the key | `FORBIDDEN` (the module check passed first) |
| Closed period | A held op of a module switched on again is dated before a lock date set meanwhile | Applied and posted late (BR-M13.11-04) |
| Mixed digits | — | N/A: no user input |
| Very large values | 50,000 requests a minute across businesses | The cache check costs one in-memory lookup per request; no database read while `config_version` is unchanged |

**10. API:** No new endpoint. Every business endpoint may return:

```
← 403 { "error": { "code": "MODULE_DISABLED", "message_key": "core.registry.module.disabled",
                   "module": "agri.labor", "trace_id": "…" } }
```

Middleware and job contract (internal):

```php
Route::middleware(['auth:sanctum', 'member', 'module:agri.labor', 'can:agri.labor.attendance.create'])
     ->post('/businesses/{business}/attendance', StoreAttendance::class);

abstract class BusinessJob implements ShouldQueue
{
    abstract public function moduleKey(): string;   // checked at start; off → skipped, no retry
}
```

**11. Audit events:** `core.registry.module.blocked` (sampled: at most one entry per user, module and hour, to show attempts after a switch-off without flooding the log).

**12. AI:** No. M36 uses the same check for `ai.assistant`.

**13. Acceptance criteria**

AC-M31.04-01 (negative). Given `agri.labor` is off, when any `agri.labor` route is called by the owner, then 403 `MODULE_DISABLED` is returned and no row is written.

AC-M31.04-02. Given CI, when the generated tests run, then every business route and sync entity has a test that switches its module off and expects `MODULE_DISABLED`, and a route without module middleware fails the architecture test.

AC-M31.04-03. Given a wage reminder job queued at 09:59 and `agri.labor` switched off at 10:00, when the job starts at 10:01, then it ends as `skipped` and sends nothing.

AC-M31.04-04 (offline). Given a phone with 5 held attendance ops, when the owner switches `agri.labor` on and the phone pulls, then `resync_entities` includes `activity`, `voucher` and `asset` (the rows whose module is `agri.labor` and the machines), parties are not listed, and the 5 ops are applied.

AC-M31.04-05 (concurrency). Given a request in flight when the module is switched off, when it commits, then either it completed before the switch or it returned `MODULE_DISABLED`; no partial write exists.

---

### M31.05 · Server-built menu and screen list (Flutter and web)

**M31.05 · Server-built menu and screen list (Flutter and web) · MS1 · Core · M31 (`core.registry`) · depends on M31.01, M31.03, M02.03, M25.07 · tables `modules.manifest` (menu entries), `business_modules`, `role_permissions`, `businesses.config_version` · no entity type**

**1. Description and user story**

The server builds each user's menu for a business from the enabled modules' manifest entries and the user's permissions, and sends it to the app and the web panel. The app has every screen built in; the menu only decides which ones are shown. A new module whose screens already exist in the app appears without an app update (MOD M31 rule). The format and the sample are in Part 1 §4.2.

As a data-entry worker, I want to see only the entries I am allowed to make so that the app stays simple. Example (sample): করিম (data entry at রহিম খামার) sees quick entries বিক্রি, খরচ, কাজের হিসাব, হাজিরা and ফসল তোলা; he does not see "মডিউল" or "স্টাফ".

**2. Input fields**

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `platform` | — | enum | Y | `app`, `web` | `app` | — | Query | N |
| `X-App-Build` | — | integer | Y for `app` | Header (§3.0.1) | — | — | Header | N |
| `known_routes` | — | not sent | — | The app holds its own route table and ignores unknown routes (FR-M31.05-05) | — | — | App code | Y |

**3. Workflow and functional requirements**

1. The app asks for the menu after sign-in, on business switch, and whenever a pull returns a `menu_version` different from the cached one.
2. The server takes the menu entries of every enabled and visible module, drops entries whose `permission` the user lacks and entries whose `min_app_build` is above the app's build, sorts by `sort`, and returns the result with `menu_version` (= `businesses.config_version`). The response also carries the `reports` and `cards` of M23.06, resolved per user, platform and app build (FR-M23.06-04). The result is cached per (business, role, platform, build band, `config_version`).
3. The app stores the menu in the business database and draws the tabs, quick entry sheet (PG-A15) and More list from it. Offline, the stored menu is used.
4. A route the app does not know (a newer module) is skipped by the app; the server already removes entries above the app's build, so this is a second guard.
5. The web panel loads the same structure for `platform=web` and draws the sidebar (Part 1 §4.2).

FR-M31.05-01. The server shall build the menu per user, business and platform from manifests, enabled modules and the user's permissions; the app shall never decide permissions from its own lists.

FR-M31.05-02. The menu shall carry `menu_version` equal to `businesses.config_version`; the app shall reload it when a pull reports a different value.

FR-M31.05-03. Entries with `online_only: true` shall carry the mark MSG-M31.05-02 and be disabled while offline; a tap on a disabled entry shows `core.common.internet_required` (Part 2a).

FR-M31.05-04. Entries with `min_app_build` above the requesting build shall be left out.

FR-M31.05-05. The app shall skip an entry whose route it does not know and log it once per build for the support team.

FR-M31.05-06. The menu shall be stored on the phone and work offline; with no stored menu (first launch offline) the app shows MSG-M31.05-01.

FR-M31.05-07. Labels shall be sent in both languages; the app shows the user's language and falls back to Bangla.

FR-M31.05-08. A tab with no visible entries shall be left out, except হোম and আরও, which are always present.

FR-M31.05-09. Deep links to a page that is not in the user's menu shall show `core.auth.forbidden` or `core.registry.module.disabled` (Part 1 §3.0.13 and §4.4).

FR-M31.05-10. The response shall support `ETag`; an unchanged menu returns 304.

**4. Business rules**

BR-M31.05-01. Menu per role for রহিম খামার (sample, quick entry only):

| Quick entry | Owner | Manager | Data entry | Viewer |
|---|---|---|---|---|
| বিক্রি, কেনা, খরচ | ✓ | ✓ | ✓ | — |
| টাকা পেলাম, টাকা দিলাম | ✓ | ✓ | — [P] | — |
| কাজের হিসাব, হাজিরা, ফসল তোলা | ✓ | ✓ | ✓ | — |
| বলে এন্ট্রি (AI) | Only if `ai.assistant` is on (pilot) | same | same | — |

The ✓ marks follow the default role permissions of §2.3; an owner who changes a role changes this table for that business.

BR-M31.05-02. Example: `core.document` is switched on (config 7 → 8). The phone's next pull reports `menu_version: 8`; the app fetches the menu and "কাগজ ও ছবি" appears in আরও, with no app update, because build 120 already has the documents screens.

**5. Ledger and stock effect:** None.

**6. Status flow:** No status.

**7. Permissions:** No new key. Any member may read their own menu.

**8. Messages**

| ID | Key | Bangla | English |
|---|---|---|---|
| MSG-M31.05-01 | `core.registry.menu.not_loaded` | মেনু নামানো যায়নি। প্রথমবার internet লাগবে। | The menu could not be loaded. Internet is needed the first time. |
| MSG-M31.05-02 | `core.registry.menu.online_only_mark` | internet লাগবে | Needs internet |
| MSG-M31.05-03 | `core.registry.menu.update_for_feature` | নতুন সুবিধা দেখতে app আপডেট করুন | Update the app to see new features |
| MSG-M31.05-04 | `core.registry.menu.refreshed` | মেনু হালনাগাদ হয়েছে | The menu has been updated |

**9. Edge cases**

| Category | Case | Expected behaviour |
|---|---|---|
| Empty data | A viewer with no create permission | Quick entry button is hidden; tabs হোম, লেনদেন, রিপোর্ট, আরও remain |
| Duplicates | Two modules add entries to the same tab | Both appear, ordered by `sort`; routes are unique by BR-M31.01-02 |
| Deleting a referenced record | A role is deleted and its members are moved to another role (M02.03) | Their next menu follows the new role; `config_version` has increased |
| Cancellation | The menu request is interrupted | The app keeps the stored menu and retries at the next pull |
| Concurrency | The role changes while the user is on a screen that is no longer allowed | The next action returns `FORBIDDEN`; the menu refreshes; the screen closes to হোম |
| 7 days offline | A phone offline for 7 days while the owner switched on `core.document` | The stored menu is used; the new entry appears after the first pull online |
| Module disabled | A module is switched off | Its entries disappear at the next menu refresh; deep links show `core.registry.module.disabled` |
| Permission removed | Data entry loses `core.sales.sale.create` | বিক্রি disappears from quick entry after the refresh; an offline sale made before then is rejected with `FORBIDDEN` on push |
| Closed period | — | N/A: no business dates |
| Mixed digits | — | N/A: no user input |
| Very large values | A business with every R1 module and the owner role: 9 quick entries, 5 tabs, 18 More items | The response is under 20 KB; quick entry shows a scrollable grid |

**10. API**

```
GET /businesses/{b}/menu?platform=app                     token; header X-App-Build: 120; If-None-Match: "m-7-owner-120"
← 304 (unchanged)  or
← 200 ETag "m-8-owner-120"
  { "menu_version": 8, "business_type": "farm",
    "tabs": [ { "key": "home", "label_bn": "হোম", "label_en": "Home", "route": "/home" }, "…" ],
    "quick_entry": [ { "key": "sale", "label_bn": "বিক্রি", "label_en": "Sale", "route": "/vouchers/new/sale",
                       "permission": "core.sales.sale.create", "module": "core.sales" }, "…" ],
    "more": [ { "key": "documents", "label_bn": "কাগজ ও ছবি", "label_en": "Documents", "route": "/documents",
                "module": "core.document" }, "…" ],
    "reports": [ { "key": "core.ledger.profit_loss", "doc_id": "RPT-01", "group": "money", "kind": "report",
                 "label_bn": "লাভ-ক্ষতি", "label_en": "Profit and loss", "route": "/reports/profit-loss",
                 "offline": "local", "export_formats": ["pdf"], "money_visible": true }, "…" ],
    "cards": [ { "key": "core.ledger.period_totals", "widget": "totals", "period_aware": true, "offline": "local",
               "route": "/reports/profit-loss", "money_visible": true }, "…" ],
    "permissions": ["core.sales.sale.create", "…"] }
Errors: NOT_FOUND (not a member), APP_VERSION_UNSUPPORTED
```

The full sample is in Part 1 §4.2. `permissions` lets the app hide buttons inside screens (for example "বাতিল" needs the `reverse` key).

**11. Audit events:** None (read-only).

**12. AI:** No. The AI quick entry is an ordinary menu entry of `ai.assistant`.

**13. Acceptance criteria**

AC-M31.05-01. Given রহিম খামার with the R1 preset, when করিম (data entry) asks for the menu, then quick entry holds exactly the entries ticked for data entry in BR-M31.05-01, and আরও has no "মডিউল" or "স্টাফ".

AC-M31.05-02 (negative). Given a menu entry with `min_app_build: 125`, when build 120 asks for the menu, then the entry is not in the response.

AC-M31.05-03. Given the owner switches on `core.document`, when the phone pulls and sees `menu_version` 8, then it fetches the menu once and "কাগজ ও ছবি" appears without an app update.

AC-M31.05-04 (offline). Given a stored menu and no internet, when the app starts, then the stored menu is shown and the AI entry carries the mark MSG-M31.05-02 and is disabled.

---

### M31.06 · Entity type and field definition; server-side validation

**M31.06 · Entity type and field definition: type list and the label, data type and rules of each JSONB field; server-side validation · MS1 · Core · M31 (`core.registry`) · depends on M31.01, M24.01 · tables `entity_types`, `field_definitions`, `platform_settings` (`fields.version`) · entity types: all (`business`, `asset`, `party`, `item`, `operation`, `activity`, `schedule`, `voucher`, `document`, `module_settings`)**

**1. Description and user story**

The shared tables keep their fixed columns, and each type adds its own fields in a JSONB column (Plan rules 19–22). This feature holds the list of types per entity and, for each JSONB key, its label, data type and rules. The server validates every write against them; the app and the web build forms from them (M31.07, MS2). Platform admins add and change types and fields on PG-D13 within rules that never break stored data or old phones.

As a rollout admin, I want to add the field "বন্যার ঝুঁকি" (flood risk) to the plot type with options ডোবে না, মাঝে মাঝে ডোবে, প্রায় প্রতি বছর ডোবে so that farmers can record it without a new app release.

As a developer, I want every JSONB write to be checked on the server so that no unknown or badly typed value is ever stored.

**2. Input fields** (admin, PG-D13)

Entity type:

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `entity` | কোন তালিকা / Entity | select | Y | One of the ten entities | — | — | `entity_types.entity` | N |
| `type_key` | — | string | Y | `^[a-z][a-z0-9_]{1,39}$`; never changed | — | (business NULL, entity, type_key) | `entity_types.type_key` | N |
| `name_bn`, `name_en` | নাম / Name | string | Y | 2–80 characters each | — | (entity, name_bn) among active types | Columns | N |
| `module_key` | মডিউল / Module | select | Y | Existing module | — | — | `entity_types.module_key` | N |
| `rules` | নিয়ম / Rules | object | N | `statuses`, `transitions`, `number_prefix`, `posting_rule`, `icon` (BR-M31.06-05) | `{}` | — | `entity_types.rules` | N |
| `sort` | ক্রম / Order | integer | Y | 0–999 | 100 | — | `entity_types.sort` | N |

Field definition:

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `entity`, `type_key` | কোন ধরনের / For type | select | Y | An existing type, or `*` for every type of the entity | — | — | Columns | N |
| `field_key` | — | string | Y | `^[a-z][a-z0-9_]{1,39}$`; not a core column name of the entity; BR-M31.06-07 | — | (business NULL, entity, type_key, field_key) | `field_definitions.field_key` | N |
| `label_bn`, `label_en` | লেবেল / Label | string | Y | 2–80 characters each | — | — | Columns | N |
| `help_bn`, `help_en` | সাহায্য / Help | string | N | ≤ 200 characters | — | — | Columns | N |
| `data_type` | ধরন / Data type | select | Y | `text`, `long_text`, `number`, `integer`, `date`, `select`, `multi_select`, `bool`, `unit` | — | — | `field_definitions.data_type` | N |
| `rules.required` | আবশ্যক / Required | bool | N | JSON `true` or `false` only | false | — | `rules` | N |
| `rules.min`, `rules.max` | সর্বনিম্ন, সর্বোচ্চ / Min, max | number | N | min ≤ max; for `number`, `integer`, `date` | — | — | `rules` | N |
| `rules.decimals` | দশমিক / Decimals | integer | N | 0–4; `number` only | 2 | — | `rules` | N |
| `rules.max_length` | সর্বোচ্চ অক্ষর / Max length | integer | N | 1–2,000; `text` ≤ 250 | 100 (`text`), 1,000 (`long_text`) | — | `rules` | N |
| `rules.options[]` | বিকল্প / Options | list | Y for `select`, `multi_select` | Each `key` (`^[a-z0-9_]+$`), `label_bn`, `label_en`, optional `retired`; 2–100 options | — | Key unique within the field | `rules` | N |
| `rules.dimension` | মাপের ধরন / Dimension | select | Y for `unit` | `mass`, `area`, `volume`, `count`, `length` | — | — | `rules` | N |
| `rules.visible_if` | কখন দেখাবে / Visible if | object | N | `{ "field": <key of the same type, or a core column of the entity such as ownership>, "in": [values] }`; a core column of the record may instead be tested with `filled` (visible while the column has a value; R1: a crop cycle's `party_id`, M06.01) | — | — | `rules` | N |
| `rules.system` | হিসাব করা / Computed | bool | N | Set only by a release | false | — | `rules` | N |
| `module_key` | মডিউল / Module | select | Y | Module of the type | — | — | Column | N |
| `sort` | ক্রম / Order | integer | Y | 0–999 | 100 | — | Column | N |
| `reason` | কারণ / Reason | string | Y | 10–250 characters | — | — | Audit | N |

**3. Workflow and functional requirements**

Admin change (PG-D13):

1. The admin opens an entity and type, sees its fields in order with a preview of the generated form, and adds or edits a field.
2. On save, the server checks the change rules (BR-M31.06-03). A refused change explains why with MSG-M31.06-04 or MSG-M31.06-05; a stricter rule is saved with the notice MSG-M31.06-01.
3. A saved change increases `fields.version` (platform-wide) and is audited. Phones receive the new definitions at their next pull (`field_definitions_version` in the pull `config`); the web panel reloads them on the next page load.

Validation of every write (`FieldValidator`, used by the online API and by sync push):

1. Find the active definitions for (entity, type) plus those for (entity, `*`).
2. Unknown key → `UNKNOWN_FIELD` with `core.validation.unknown_field` (Part 1 §3.0.13) and the key; a retired key is still accepted from builds that knew it (BR-M31.06-04).
3. A key whose `visible_if` condition is false is removed before saving.
4. A `system` key sent by the client is ignored; the server computes it.
5. Normalize (digits, spaces) and check type and rules, including `min_field` and `max_field` (BR-M31.07-04); collect every error, then return `VALIDATION_FAILED` with one entry per field.

FR-M31.06-01. Every JSONB column listed in Part 1 §5.3 that holds type fields shall be validated by `FieldValidator` on every write path (API, sync, import, seeders). An architecture test shall fail if a model writes such a column without it.

FR-M31.06-02. Unknown keys shall be refused with `UNKNOWN_FIELD`; nothing of the request is saved.

FR-M31.06-03. `field_key` and `type_key` shall never change. `data_type` shall not change once any record holds a value for the field.

FR-M31.06-04. Select options may be added, relabelled or marked retired, but never deleted or re-keyed. A retired option stays valid on records that hold it and is not offered for new input.

FR-M31.06-05. A rule may become looser at any time. A stricter rule (new `required`, smaller `max`, shorter `max_length`) applies to records created after the change; editing an older record keeps the old rule for that field (BR-M31.06-03) [PROPOSED].

FR-M31.06-06. A field may be retired, not deleted. Retired fields are hidden from forms; stored values stay and are shown read-only on record details.

FR-M31.06-07. Numbers in JSONB shall be stored as JSON numbers rounded to `decimals`, and returned in the API as strings like core amounts (§3.0.4) [PROPOSED].

FR-M31.06-08. Admins may create new types only for entities `document` and `activity`; types that change posting, status flows or stock (voucher, operation, asset, schedule, party, item, business) come only through a release [PROPOSED].

FR-M31.06-09. `GET /registry/entity-types` and `GET /registry/field-definitions` shall return the active definitions for the business's enabled modules, with `fields.version`; the sync pull delivers the same rows as entity `field_definition`.

FR-M31.06-10. Business-specific fields (`field_definitions.business_id` not NULL) shall not be offered in R1 [PROPOSED, OI-59; Plan Q21].

FR-M31.06-11. A field definition whose key or label shows it would hold a mobile number, national ID or bank or wallet number shall be refused (FR-M26.01-07).

FR-M31.06-12. Every change shall need a reason, increase `fields.version` and be audited with old and new definitions.

**4. Business rules**

BR-M31.06-01. Example definition (sample, not in the seed): entity `asset`, type `land`, field `flood_risk`, `select`, options `none` (ডোবে না), `sometimes` (মাঝে মাঝে ডোবে), `yearly` (প্রায় প্রতি বছর ডোবে), not required. A plot saved with `attributes: {"flood_risk": "sometimes"}` passes; `{"flood_risk": "often"}` fails with `core.validation.exists`; `{"flod_risk": "yearly"}` fails with `UNKNOWN_FIELD`.

BR-M31.06-02. `visible_if` example (Part 1 seed): field `lease_from` (date) on `land` is visible if the core column `ownership` is in `["lease"]`. A plot with `ownership: "own"` sent with `lease_from: "2026-07-01"` is saved without that key. Money is never a JSONB field (Plan rule 19); lease rent is a schedule amount (M41.03).

BR-M31.06-03. Stricter rule example: on 01/01/2027 `flood_risk` becomes required. Plots created before then can still be edited without it; new plots must have it; the plot form shows the field as required only for new plots.

BR-M31.06-04. Old phones: suppose an earlier yes/no field `flood_prone` was retired when `flood_risk` replaced it. Build 120 still sends `flood_prone`; the server accepts it from builds ≤ the last build that knew it, stores it, and shows it read-only; newer builds never send it.

BR-M31.06-05. `entity_types.rules` keys: `statuses` (list of status keys with labels), `transitions` (from → to with the permission needed), `number_prefix` (BR-NUM), `posting_rule` (a key of a manifest's `posting_rules`), `icon`. Statuses are stored in the record's `status` column, never in JSONB (MOD M41 rule).

BR-M31.06-06. Data types and their JSON form:

| data_type | JSON stored | Example |
|---|---|---|
| `text`, `long_text` | string, normalized (BR-TXT) | `"উত্তরের জমি"` |
| `number` | number with ≤ `decimals` places | `33.5` |
| `integer` | integer | `12` |
| `date` | string `YYYY-MM-DD` | `"2026-12-09"` |
| `select` | option key | `"sometimes"` |
| `multi_select` | list of option keys, no repeats | `["rabi", "kharif1"]` |
| `bool` | true or false | `true` |
| `unit` | object `{ "value": number, "unit": unit key of the dimension }` | `{ "value": 33, "unit": "decimal" }` |

BR-M31.06-07. Refused field keys and labels (case-insensitive patterns): `mobile`, `phone`, `nid`, `national_id`, `bank_account`, `account_no`, `bkash`, `nagad`, `wallet`, and labels with মোবাইল, ফোন নম্বর, জাতীয় পরিচয়পত্র, এনআইডি, ব্যাংক হিসাব নম্বর. Such data needs an encrypted column through a release (M26.01).

**5. Ledger and stock effect:** None. Posting and stock rules come from code (M13.11) selected by `rules.posting_rule`; a field definition cannot create a posting.

**6. Status flow** (entity type and field definition)

| From | To | Who | Condition | Side effects |
|---|---|---|---|---|
| (new) | active | Super or Rollout admin (release for protected entities) | Rules valid; reason | `fields.version` + 1 |
| active | active (changed) | Super or Rollout admin | Change rules met (FR-M31.06-03 to 05) | `fields.version` + 1 |
| active | retired | Super or Rollout admin | Reason | Hidden from forms; values kept |
| retired | active | Super or Rollout admin | Reason | Shown again |

**7. Permissions**

| Key | Label (BN / EN) | Default platform roles |
|---|---|---|
| `admin.field.view` | ধরন ও ঘর দেখা / View entity types and fields | Super, Rollout, Content (§2.4) |
| `admin.field.update` | ধরন ও ঘর বদলানো / Change entity types and fields | Super, Rollout (§2.4) |

Business users read definitions with membership only; no business key is needed.

**8. Messages**

| ID | Key | Bangla | English |
|---|---|---|---|
| MSG-M31.06-01 | `core.registry.field.stricter_rule` | এই কড়া নিয়ম শুধু নতুন এন্ট্রিতে খাটবে; আগের এন্ট্রি পুরনো নিয়মেই থাকবে | This stricter rule applies to new entries only; existing entries keep the old rule |
| MSG-M31.06-02 | `core.registry.field.saved` | "{label}" সংরক্ষিত। ফোনগুলো পরের sync-এ নতুন ঘর পাবে। | "{label}" has been saved. Phones get the new field at their next sync. |
| MSG-M31.06-03 | `core.registry.field.retired` | "{label}" আর নতুন এন্ট্রিতে আসবে না; পুরনো তথ্য থাকবে | "{label}" will no longer appear in new entries; old values stay |
| MSG-M31.06-04 | `core.registry.field.type_locked` | "{label}"-এ তথ্য আছে, তাই এর ধরন বদলানো যাবে না। নতুন ঘর তৈরি করুন। | "{label}" already holds data, so its type cannot change. Create a new field instead. |
| MSG-M31.06-05 | `core.registry.field.option_locked` | ব্যবহৃত বিকল্প মুছে ফেলা যাবে না; "বাদ" হিসেবে চিহ্নিত করুন | An option in use cannot be deleted; mark it as retired instead |
| MSG-M31.06-06 | `core.registry.field.key_exists` | "{key}" নামে ঘর আগে থেকেই আছে | A field called "{key}" already exists |
| MSG-M31.06-07 | `core.registry.field.release_only` | এই ধরনের তালিকায় নতুন ধরন শুধু নতুন রিলিজে আসে | New types for this entity come only with a new release |
| MSG-M31.06-08 | `core.registry.field.updated_on_phone` | ফর্মে নতুন ঘর এসেছে | New fields have been added to the form |

**9. Edge cases**

| Category | Case | Expected behaviour |
|---|---|---|
| Empty data | A type with no JSONB fields (for example `activity/weeding`) | Its `data` must be `{}`; any key is `UNKNOWN_FIELD` |
| Duplicates | A second field with the same key on the same type, or on `*` and a type | Refused with MSG-M31.06-06 (the unique index covers the type; the validator checks `*` against types) |
| Deleting a referenced record | An admin tries to delete option `yearly` that 2,300 plots hold | Refused with MSG-M31.06-05; it can be retired |
| Cancellation | The admin leaves PG-D13 without saving | Nothing changes |
| Concurrency | Two rollout admins edit the same field | The later save is refused (`updated_at` check) with MSG-M24.03-03 |
| 7 days offline | A phone offline for 7 days saves plots with the old definitions while a field became required | Applied: a stricter rule applies to records created after the change by server time, and BR-M31.06-03 lets offline records created earlier by device time through; the record gets flag `validated_old_rules` [PROPOSED] |
| Module disabled | Fields of a switched-off module's types | Not returned by the definitions endpoint for that business; stored values stay |
| Permission removed | A support admin edits a field | 403 (`admin.field.update` missing) |
| Closed period | — | N/A: definitions have no business dates; records in locked periods are posted records and not edited |
| Mixed digits | A `number` field value "৩৩.৫" | Normalized to 33.5 |
| Very large values | A `long_text` of 5,000 characters, or a JSONB column over 64 KB | `core.validation.max_length`; the whole JSONB value is refused above 64 KB [PROPOSED] |

**10. API**

```
GET /registry/entity-types?business_id=…f001&entity=asset                  member of the business
← 200 { "fields_version": 12,
        "types": [ { "entity": "asset", "type_key": "land", "name_bn": "জমি", "name_en": "Land", "module_key": "agri.farm",
                     "rules": { "statuses": ["active", "archived"], "icon": "land" } } ] }

GET /registry/field-definitions?business_id=…f001&entity=asset&type_key=land   member; ETag "f-12"
← 200 { "fields_version": 12,
        "fields": [ { "field_key": "flood_risk", "label_bn": "বন্যার ঝুঁকি", "label_en": "Flood risk",
                      "data_type": "select", "sort": 40,
                      "rules": { "required": false,
                                 "options": [ { "key": "none", "label_bn": "ডোবে না", "label_en": "Does not flood" },
                                              { "key": "yearly", "label_bn": "প্রায় প্রতি বছর ডোবে", "label_en": "Floods most years" } ] } } ] }

Any write with an unknown key:
← 422 { "error": { "code": "UNKNOWN_FIELD", "message_key": "core.validation.unknown_field",
                   "fields": { "attributes.flod_risk": "unknown" }, "trace_id": "…" } }
```

Admin edits on PG-D13 use `admin.field.update` and write the audit events below.

**11. Audit events:** `admin.entity_type.created`, `admin.entity_type.updated`, `admin.entity_type.retired`, `admin.field.created`, `admin.field.updated`, `admin.field.retired` (old and new definition, reason, `fields.version`).

**12. AI:** No in MS1. The AI draft (M36) is checked by the same `FieldValidator` before the user confirms it.

**13. Acceptance criteria**

AC-M31.06-01. Given the field `flood_risk` on `asset/land`, when a plot is saved with `"sometimes"`, then it is stored, and the API returns it with its key.

AC-M31.06-02 (negative). Given the same definitions, when a plot is saved with `attributes.flod_risk`, then 422 `UNKNOWN_FIELD` is returned naming the key, and nothing is saved.

AC-M31.06-03 (negative). Given 2,300 plots hold option `yearly`, when a rollout admin deletes that option, then MSG-M31.06-05 is shown and the definition is unchanged.

AC-M31.06-04. Given a field becomes required on 01/01/2027, when a plot created in November is edited without it, then the edit is accepted, and a new plot without it is refused.

AC-M31.06-05 (offline). Given a phone holding `fields_version` 11 that saved 3 plots offline before version 12 added a required field, when it pushes, then the 3 plots are applied with flag `validated_old_rules` and the next pull brings version 12.

AC-M31.06-06 (negative). Given the editor, when an admin adds a field with key `worker_nid`, then it is refused with MSG-M26.01-04.

---

## Data dictionary additions and changes in this part

These extend Part 1 §5 and the additions of Part 2a. Later parts use them as if they were in Part 1.

### Changed columns and constraints

| # | Table | Change | Reason |
|---|---|---|---|
| 1 | `notifications` | `user_id` may be NULL. New `recipient_hash char(64) NULL` and `recipient_last4 char(4) NULL`; CHECK (`user_id IS NOT NULL OR recipient_hash IS NOT NULL`) | SMS to a number without an account (invite, guardian OTP) (M22.01) |
| 2 | `notifications` | New `provider varchar(20) NULL`, `encoding varchar(5) NULL` CHECK in ('gsm7','ucs2'), `cost_bdt numeric(10,4) NULL`, `failure_reason varchar(40) NULL`, `traffic_class varchar(15) NULL` CHECK in ('otp','transactional'); CHECK (`channel <> 'sms'` OR (`encoding` and `traffic_class` NOT NULL)) | SMS cost, failover and reports (M22.01) |
| 3 | `notifications` | `status` CHECK adds `cancelled` | OTP superseded before sending (M22.01) |
| 4 | `notification_templates` | New `variables jsonb NOT NULL DEFAULT '{}'` CHECK object: keys are variable names, each value `{ "max_length": n, "truncatable": bool, "order": n }` | Variable check and truncation (BR-M22.01-03) |
| 5 | `otp_requests` | `purpose` CHECK adds `guardian_consent` | M26.04 |
| 6 | `consents` | New `guardian_mobile_hash char(64) NULL`, `guardian_mobile_last4 char(4) NULL`, `guardian_verified_at timestamptz NULL`; `guardian_relation` CHECK in ('father','mother','brother','sister','other_relative','legal_guardian'); CHECK (`by_guardian = false` OR all guardian columns NOT NULL) | M26.04, M26.01 |
| 7 | `policy_documents` | New `summary_bn jsonb NOT NULL DEFAULT '{}'` and `summary_en jsonb NOT NULL DEFAULT '{}'`, each CHECK object `{ "points": [5–7 strings] }` | Short summary on PG-A05 (M26.04) |
| 8 | `parties` | New `erased_at timestamptz NULL`; when set, `name` is the erased label and `mobile_*`, address, notes and `meta` are NULL or empty | Party erasure [PROPOSED, OI-60] (M26.04) |
| 9 | `app_versions` | New `min_push_build integer NOT NULL`; CHECK (`min_push_build <= min_supported_build AND min_supported_build <= latest_build`) | M25.07 |
| 10 | `user_devices` | New `last_push_at timestamptz NULL`, `last_pull_at timestamptz NULL`, `local_schema_version smallint NULL` | M25.01, M25.07 |
| 11 | `ledger_entries` | New `total numeric(14,2) NOT NULL` CHECK (`total > 0`), equal to Σ debit = Σ credit of its lines (checked by the deferred trigger of BR-LED-01) | M13.11 |
| 12 | `ledger_entries` | `source_type` CHECK in ('voucher','cost_allocation','party_merge'); `party_merge` (source = `party_merges.id`) [PROPOSED-G4] | BR-M13.11-08 |
| 13 | `ledger_entries` | New UNIQUE (`reverses_entry_id`) WHERE `reverses_entry_id IS NOT NULL`; new `reason varchar(250) NULL` with CHECK (`entry_kind <> 'reversal' OR reason IS NOT NULL`) | One reversal per entry (FR-M13.11-13) |
| 14 | `admin_mfa` | New `last_used_step bigint NULL` | TOTP code used once (FR-M24.01-02) |
| 15 | `modules` | `rollout_stage` CHECK adds `retired` [PROPOSED] | FR-M31.01-06 |

### New tables

**job_runs** (system log of scheduled jobs; M13.11, M26.01, M26.06)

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

INDEX (`job_key`, `started_at` DESC). Kept 2 years (BR-M26.06-02).

**retention_holds** (step 4: own status and audit; M26.06)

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

UNIQUE (`subject_type`, `subject_id`) WHERE `status = 'active'`.

### Database roles

| Role | Rights | Used by |
|---|---|---|
| `app` | SELECT and INSERT on `ledger_entries`, `ledger_lines`, `stock_movements` [PROPOSED], `consents`, `audit_logs` and `breach_incident_events`; no UPDATE or DELETE on them | Application and queue workers (FR-M13.11-02, FR-M26.04-02, FR-AUD-02, SEC-68) |
| `maintenance` | DELETE on business tables, used only by the closed-business purge after confirmation | FR-M26.06-05 |
| `migrator` | DDL | Deploy migrations only |
| `reporting` | SELECT only on platform aggregate views; RLS bypassed only for those views [PROPOSED] | Platform aggregates (FR-M02.04-05; Part 6 §9.9) |
| `backup` | Replication and backup rights only; credentials not on the application servers [PROPOSED] | Backup tool (FR-M26.02-03; Part 6 §9.9) |

### New `platform_settings` keys

All keys in the settings tables of M22.01 (`sms.*`) and M24.01 (`admin.*`), plus:

| Key | Value [PROPOSED] | Used by |
|---|---|---|
| `ledger.max_lines_per_entry` | 500 | M13.11 |
| `sync.max_ops_per_batch` / `sync.max_batch_mb` / `sync.max_op_kb` | 100 / 1 / 256 | M25.01 |
| `sync.pull_page_size` | 500 | M25.01 |
| `app.clock_skew_warn_seconds` | 300 | M25.01 |
| `app.storage_warn_mb` / `app.storage_block_mb` | 100 / 20 | M25.01 |
| `app.db_backup_keep_days` | 7 | M25.07 |
| `retention.otp_days` / `retention.sync_results_days` / `retention.sync_changes_days` | 30 / 30 / 90 | M26.06 |
| `retention.ai_days` / `retention.notifications_days` | 90 / 365 | M26.06 |
| `retention.audit_years` / `retention.business_years` | 6 / 6 [ASSUMPTION — OI-20] | M26.06 |
| `retention.export_file_days` / `retention.import_file_days` | 7 / 365 | M26.06 |
| `retention.system_alerts_days` | 365, the 1 year of policy `system_alerts` in BR-M26.06-02 (the key and the table come with M26.03 in MS4; Part 5b lists the same key and value) | M26.06, M26.03 |
| `fields.version` | integer, + 1 per field-definition or entity-type change | M31.06 |
| `master.version` | integer, + 1 per master-data change | M24.03 |

### Additions to the conventions in §3.0

| Item | Addition |
|---|---|
| Error codes (§3.0.3) | `CONSENT_REQUIRED` (403, `error.consent_types`; FR-M26.04-06). `MODULE_DEPENDENCY` (409, `error.modules`; M31.03). The `APP_VERSION_UNSUPPORTED` body adds `min_supported_build` and `push_allowed`. |
| Sync push (§3.0.6) | Accepted from builds ≥ `min_push_build`. Each op adds `payload_schema` (integer) and `depends_on` (list of `op_id`). One op at most 256 KB. |
| Sync entities (§3.0.6) | Pull only: `business_config`, `field_definition`, `account`, `ledger_entry`. New op flags: `account_archived` (BR-M13.11-11), `validated_old_rules` (M31.06). |
| Sync pull `config` block | Adds `master_version`, `consent_required`, `resync_entities`, `server_time`. `resync_entities: ["*"]` means download the business again (BR-M26.06-02). |
| Local op states (app only) | `pending`, `sending`, `done`, `held`, `rejected`, `discarded`, `stuck` from M25.02 (Part 3a, FR-M25.02-04), and `conflict` and `resolved` from M25.04 (M25.01 §6). The server never returns `held`, `stuck` or `conflict`; the app sets `held` for the codes in BR-M25.01-06, `stuck` after the fifth `SERVER_ERROR` of an op (FR-M25.02-04) and `conflict` for the answers of FR-M25.04-06. `done` ops are kept `sync.done_keep_days` (7) with their payload [PROPOSED, OI-143]. |
| Response headers | `X-Web-Build` on web panel responses (M25.07). |
| Internal contracts | `PostingService` (M13.11), `SmsSender` (M22.01), `SensitiveData` and `Masker` (M26.01), `FieldValidator` (M31.06), `BusinessJob` and `module:<key>` middleware (M31.04). |
| Message keys | All keys in the Messages tables of this part. `core.registry.module.enabled`, named in Part 1 §2.5, gets its text in M31.04; `core.registry.module.disabled` keeps its Part 1 §3.0.13 text. |

### Permission keys introduced

| Module | Keys |
|---|---|
| `core.ledger` | `account.view`, `ledger.view`, `lock_date.approve`* |
| `core.registry` | `module.view`, `module.update`* |
| `core.party` (declared by its manifest in Part 4) | `party.erase`* [PROPOSED, OI-60] |
| Platform | `admin.admin_user.view`, `admin.admin_user.update`, `admin.mfa.reset`, `admin.setting.view`, `admin.setting.update`, `admin.sms.view`, `admin.sms.export`, `admin.user.view`, `admin.user.reveal_mobile`, `admin.business.view`, `admin.location.export`, `admin.master.export`, `admin.app_version.view`, `admin.app_version.update`, `admin.module.view`, `admin.business_type.view`, `admin.business_type.update`, `admin.field.view`, `admin.field.update`, `admin.retention.view`, `admin.retention.hold`, `admin.retention.confirm_purge` |
| Referenced, defined earlier | `admin.user.update`, `admin.business.update` (Part 2a); `admin.business.view_books` (Part 1 §2.4, held by no role by default) |

\* owner only (BR-M02.03-01).

### Page list additions and changes (§4.3)

| Page | Change |
|---|---|
| PG-A71 (new) | হিসাবের খাতা / Chart of accounts, statement and trial balance · roles O M V (account names for all roles with `core.ledger.account.view`) · M13.01 · Offline: yes, from pulled entries |
| PG-A01 | Force-update states: update required, update available, offline banner; "আগে এন্ট্রি পাঠান"; local database upgrade progress (M25.07) |
| PG-A05 | Guardian step for users under the guardian age; re-consent mode that cannot be skipped (M26.04) |
| PG-A61 | Section "হিসাব বন্ধ": lock date with impact preview and reason (M13.01) |
| PG-A63 | Dependency confirmation, "সবসময় চালু" and "বিটা" labels, module settings (M31.03) |
| PG-A66 | Built in MS1 with M25.01: Not sent and on-hold groups, discard, first-download progress, clock and storage warnings; sub-modules add M25.01 |
| PG-A68 | Section "গোপনীয়তা" with the AI consent switch (M26.04) |
| PG-W21 | Adds "হিসাবের খাতা" (PG-A71 on the web) and the module settings of PG-A63 |
| PG-D02 | Grant and remove platform roles, reset authenticator (M24.01) |
| PG-D03 | Settings registry grouped by area, with range checks (M24.01) |
| PG-D04 | Search by mobile hash, device code or ID; reveal mobile; consents read-only (M24.02, M26.04) |
| PG-D05 | Suspend and restore; record counts only; modules read-only (M24.02, M31.03) |
| PG-D11 | Business types and presets editor with reason (M31.02) |
| PG-D12 | Catalogue tab, read-only (M31.01) |
| PG-D13 | Field editor with change rules and form preview (M31.06) |
| PG-D17 | `min_push_build` and the devices-below-threshold preview (M25.07) |
| PG-D19 | SMS usage, cost, failover and delivery (M22.01) |
| PG-D21 | Tab "সংরক্ষণকাল": retention runs and legal holds (M26.06) |

### Notification IDs reserved (full specification in Part 6 §7)

| ID | Event | Channel | Sub-modules |
|---|---|---|---|
| NTF-09 | SMS daily cap at 80% and 100%; provider marked down or failover; template too long after truncation | Admin in-app | M22.01 |
| NTF-10 | Ledger integrity problem; posting bug (`SERVER_ERROR` from the posting service); failed system job (retention, key rotation); missing `app_versions` row; no published policy | Admin in-app | M13.01, M13.11, M25.07, M26.01, M26.04, M26.06 |
| NTF-11 | Business suspended or restored | In-app and push (owner and members) | M24.02 |
| NTF-12 | New policy version needs acceptance | In-app and push (every affected user) | M26.04 |
| NTF-13 | Platform access granted or removed; roles added to an existing admin [PROPOSED]; authenticator reset; fewer than 2 super admins | SMS | M24.01 |
| NTF-01 (scope) | Now also the guardian consent OTP sent to the guardian's number | SMS | M26.04 |
| NTF-38 | Offline entry posted after the lock date (posted late) | In-app (Owner) | M13.11 |

### Corrections made to Part 1 and Part 2a

Folded into the earlier parts in v0.2; see the correction history (Part 6c, Appendix B, which keeps every row with its fold status).

## New open issues in this part

| OI | Question | Why it matters | Blocks | Options and recommendation | Decision owner | Needed before | Source |
|---|---|---|---|---|---|---|---|
| OI-49 | Build a minimal sync push and pull in MS1 instead of starting sync in MS2? | The MS1 exit condition tests module on/off through sync, and Part 2a sends village proposals and items through sync | M25.01, M03.07, M04.02, MS1 exit | Recommend: yes, minimal push and pull for the MS1 entities in MS1; queue timing, conflicts, the full change feed and wipe stay in MS2 | Product owner | MS1 | Plan §11 vs MOD M25 |
| OI-50 | Approve the lock date rules: owner only; on or before yesterday; a reason when it moves earlier; online entries in a locked period refused; offline entries posted on the day after the lock date and marked `posted_late` | Every report and the accountant's trust depend on it | M13.01, M13.11 | Approve as written | Accountant, product owner | MS1 | Plan rule 3, G4 |
| OI-51 | Are year-end closing entries and a manual journal screen needed in R1? | Accountants may expect both; farmers do not need them | M13.01, M13.11 | Recommend: neither in R1; profit is computed per date range; revisit after the pilot | Accountant | MS3 | New |
| OI-52 | Fill the plot (`asset_id`) on ledger lines from the crop cycle automatically? | Cost per plot reports need it; a wrong plot would mislead | M13.11, M23.01 | Recommend: yes, when the line has an operation and no asset | Accountant | MS2 | New |
| OI-53 | Will a second SMS provider be contracted for OTP failover, and below what delivery rate should admins be alerted? | Sign-in fails for everyone when the only provider is down | M22.01 | Recommend: two providers if the budget allows; alert when fewer than 90% of OTPs in an hour are delivered | Product owner | MS1 | AUD A-09, OI-27 |
| OI-54 | Approve the admin security values: TOTP for every admin, lock after 5 failures for 15 minutes, 30-minute idle and 12-hour sessions, step-up within 10 minutes, at least 2 super admins, optional IP allow-list | Admin access reaches every user's data | M24.01 | Approve as written | Product owner | MS1 | Plan rule 12, AUD C-04 |
| OI-55 | May Support see a user's full mobile number, or only Operations and Super? | Privacy vs speed of help | M24.02 | Recommend: Support may reveal with step-up, a reason and an audit entry each time; review after 3 months | Product owner, lawyer | MS1 | New |
| OI-56 | Approve the old-build rules: builds below the minimum work offline with a banner and may still send entries down to `min_push_build` | Entries on old phones must not be lost, while a buggy build must be stoppable | M25.07 | Approve; keep `min_push_build` at most 2 releases behind the minimum | Product owner | MS1 | New |
| OI-57 | Is a guardian's OTP the right proof of guardian consent? May a minor own a business? | A minor's data needs extra care under the 2026 Act (AUD A-04 [UNVERIFIED]) | M26.04, M02.01 | Recommend: guardian OTP; a minor may be staff but not an owner; lawyer confirms, together with the age in OI-28 | Lawyer, product owner | MS1 | LEG-12, OI-28 |
| OI-58 | Approve the re-consent rule: after a policy change that needs new agreement, online actions stop until the user agrees, but sending unsent entries, export, deletion and log out still work | Blocking protects the platform; blocking sync would lose entries | M26.04 | Approve as written | Lawyer, product owner | MS1 | LEG-06 |
| OI-59 | May a business add its own fields to plots, parties or items in R1? | Flexibility vs comparable reports and simpler forms | M31.06, M31.07 | Recommend: not in R1; collect requests during the pilot | Product owner | MS2 | Plan Q21 |
| OI-60 | May an owner erase a party's personal details (name, number, address) while the accounting history stays? | The person's right to deletion vs the business's legal records | M26.04, M10 | Recommend: allowed for an archived party with zero balance; lawyer confirms | Lawyer, product owner | MS3 | LEG-12 |
| OI-61 | Who may place a legal hold on data, on what grounds, and who approves purging a closed business after its retention period? | Data must not be deleted while a legal matter is open, and must not be kept forever | M26.06 | Recommend: Super or Operations place holds with a written reason; only Super confirms a purge; lawyer confirms the periods (OI-20) | Lawyer, product owner | MS4 | OI-20, AUD A-02 |

---

End of Part 2b. Reply "continue" for Part 3: §3 features for MS2 (27 sub-modules).
