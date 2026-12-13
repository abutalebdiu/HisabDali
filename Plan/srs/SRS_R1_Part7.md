# Software Requirements Specification

## HisabDali (হিসাবডালি) — Release 1

### Part 7 — Sub-modules added to R1 by module plan v4.2 and v4.3

| Item | Value |
|---|---|
| Version | 0.4, 13 December 2026 |
| Why this part exists | Module plan v4.2 and v4.3 (Plan/01, Dec 12–13) moved or added 14 sub-modules into Release 1 after Parts 1 to 6 were written. None of them had input fields or validation rules. This part gives each one its fields, validation, rules, messages, edge cases and acceptance criteria, in the same form as Parts 2 to 5. |
| Sub-modules | M10.05, M10.06, M12.05, M13.13, M13.14, M13.17, M22.06, M22.07, M24.12, M26.10, M32.04, M32.08, M32.09, M32.10 |
| Milestones | MS3: M10.05, M10.06, M12.05, M13.13, M13.17, M22.06, M22.07, M24.12, M26.10, M32.04, M32.08. MS4: M13.14, M32.09, M32.10 |
| Status | Every rule here is [PROPOSED] until OI-02 approves it, like the rest of this SRS. Questions OI-176 to OI-183 (§7.15): the product owner decided six on 13 December 2026; OI-180 and OI-181 wait for outside approval. |
| Common rules | All fields follow Part 1 §3.0.7 to §3.0.9: Bangla and English digits are both accepted in every number, amount, date and mobile field and are stored as ASCII (BR-TXT-03); money 0.01 to 999,999,999,999.99 (2 decimals) where it must be positive; quantity 0.001 to 99,999,999,999.999 (3 decimals); rate and unit cost 0.0000 to 9,999,999,999.9999 (4 decimals); percentages 0 to 100 (2 decimals); business dates not after today in Asia/Dhaka (BR-DATE-01) and after the lock date online; mobiles by BR-TXT-04; text by BR-TXT-01; files by §3.0.16. A field below that says "money", "quantity", "rate" or "percent" uses that rule unless it says otherwise. Messages use the global keys of §3.0.13 unless a key is listed. |

### What changes elsewhere

| Where | Change |
|---|---|
| Part 1 §1.4 | R1 scope grows from 115 to 129 sub-modules (these 14). |
| Part 1 §2.2 | New module key `core.billing` for M32 (Core, platform and business, cannot be switched off). |
| Part 1 chart of accounts | New 1130 স্টাফের হাতে অগ্রিম / Staff cash advance (asset, advance, Sys, Pty) for M13.17 (OI-178, decided). No separate sales discount account: discount reduces sales income (OI-176, decided). |
| Part 1 voucher types | `recurring_bill` is not a new type: a bill makes an ordinary `expense` (EX) voucher. Staff advance and settlement reuse `transfer`, `expense` and two new types: `staff_advance` স্টাফকে অগ্রিম, prefix SV, and `staff_settlement` স্টাফের হিসাব মেলানো, prefix SS, module `core.ledger`, party required (M13.17). |
| Part 2b BR-M22.01-07 | "In R1 the platform pays for every SMS" now applies only to OTP and platform messages. SMS that a business sends to its parties (M10.05) are paid from the business's SMS balance (M22.06, M22.07, M32.08) from R1. |
| Part 6a §8.4 | M22.06 and M32.04 move from R2 to R1 (only what this part specifies; the bKash API payment M32.05 stays R2). |

---

## 7.1 M10.05 · SMS statement and dues reminder

**M10.05 · SMS statement and dues reminder · MS3 · Core · M10 (`core.party`) · depends on M10.01, M10.02, M22.03, M22.06, M22.07, M32.08 · tables `parties` (new columns `sms_statement`, `sms_opt_out`), `businesses.settings` (`dues_reminder.*`), `sms_messages` (M22.06)**

**1. Description and user story**

After a sale on credit, a payment received or once a month, the business can send the party an SMS with what they owe. It can also remind parties whose dues are old. SMS goes only while the business has SMS balance; without balance the owner gets an in-app reminder list instead, so nothing is lost.

As a shop owner, I want রহিম to get an SMS "আপনার বাকি ৳২,৫০০" after each credit sale, so that he never disputes the amount later.

**2. Input fields**

Party form additions (PG-A37):

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `sms_statement` | লেনদেনের পরে SMS / SMS after each transaction | bool | Y | JSON `true` or `false`; only settable when the party has a mobile | `true` when the party has a mobile | — | `parties.sms_statement` | Y |
| `sms_opt_out` | SMS নিতে চান না / Does not want SMS | bool | Y | `true` or `false`; when `true` no SMS of any kind goes to this party, whatever the other settings say | `false` | — | `parties.sms_opt_out` | Y |

Business dues-reminder settings (PG-A60 settings, owner only):

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `dues_reminder.enabled` | বাকির reminder / Dues reminder | bool | Y | `true` or `false` | `false` | — | `businesses.settings` | N |
| `dues_reminder.mode` | কখন পাঠাবে / When to send | enum | Y if enabled | `day_of_month` (মাসের নির্দিষ্ট দিনে) or `aged` (বাকি পুরনো হলে) | `aged` | — | `businesses.settings` | N |
| `dues_reminder.day_of_month` | মাসের কত তারিখে / Day of month | integer | Y if mode `day_of_month` | 1 to 28 | 1 | — | `businesses.settings` | N |
| `dues_reminder.min_age_days` | কত দিনের পুরনো বাকি / Due older than (days) | integer | Y if mode `aged` | 7 to 365 | 30 | — | `businesses.settings` | N |
| `dues_reminder.min_amount` | কমপক্ষে কত বাকি / Minimum due | money | Y if enabled | 1.00 to 999,999,999,999.99 | 100.00 | — | `businesses.settings` | N |
| `dues_reminder.repeat_days` | আবার কত দিন পরে / Repeat after (days) | integer | Y if enabled | 7 to 90; at most one reminder per party in this many days | 15 | — | `businesses.settings` | N |
| `monthly_statement.enabled` | মাস শেষের হিসাব / Month-end statement | bool | Y | `true` or `false` | `false` | — | `businesses.settings` | N |
| `monthly_statement.channel` | কীভাবে / How | enum | Y if enabled | `sms` (short text) or `link` (SMS with a link to the M10.02 statement page) | `sms` | — | `businesses.settings` | N |

Send now (from the party list, PG-A36):

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `party_ids[]` | কাকে / To | multi-select | Y | 1 to 500 active parties of the business, each with a mobile that passes BR-TXT-04, `sms_opt_out` false and a due above ৳0.00 (parties that fail are listed and skipped, not refused) | Parties ticked in the list | — | — | N |
| `template_key` | বার্তা / Message | select | Y | An active `notification_templates` row with channel `sms`, locale `bn`, purpose `dues_reminder` or `statement` (M22.03) | `dues_reminder` | — | `sms_messages.template_key` | N |
| `cost_seen` | খরচ / Cost shown | integer | Y | The total segments the preview showed; if the server's count differs, it returns the new preview (MSG-M10.05-04) instead of sending | — | — | — | N |

**3. Business rules**

BR-M10.05-01. An SMS is sent only when the business's SMS balance holds at least the message's segments (M22.07). Otherwise no SMS is sent, nothing is deducted and the owner gets one in-app item "SMS balance নেই, N জনকে reminder যায়নি" with the list.

BR-M10.05-02. SMS go at any time of day or night, as soon as they are due; there are no quiet hours (OI-179, decided 13 December 2026).

BR-M10.05-03. The text holds only the business name, the party's due from `party_balances` at sending time, the date and the business's contact number; never item details or other parties. Amounts use Bangla digits (BR-NUM-04).

BR-M10.05-04. A party gets at most one dues reminder in `repeat_days`, and never one when its due is below `min_amount` at sending time.

BR-M10.05-05. Statement after a transaction is queued only for a `posted` voucher (sale, collection, sale return) of a party with `sms_statement` true; a reversed voucher does not send a second SMS.

**4. Permissions**

`core.party.reminder.create` (send now; O M), `core.party.reminder.update` (settings; O). Party form fields follow `core.party.party.update`.

**5. Messages**

| ID | Key | Bangla | English |
|---|---|---|---|
| MSG-M10.05-01 | `core.party.reminder.no_mobile` | {name}-এর মোবাইল নম্বর নেই, তাই SMS যাবে না | {name} has no mobile number, so no SMS will go |
| MSG-M10.05-02 | `core.party.reminder.no_balance` | SMS balance নেই। SMS কিনুন, না হলে শুধু app-এ মনে করিয়ে দেওয়া হবে | No SMS balance. Buy SMS, or only an in-app reminder will be shown |
| MSG-M10.05-03 | `core.party.reminder.preview` | {count} জনকে SMS যাবে, খরচ {segments}টি SMS | SMS will go to {count} people, using {segments} SMS |
| MSG-M10.05-04 | `core.party.reminder.cost_changed` | খরচ বদলেছে, আবার দেখে পাঠান | The cost has changed; check and send again |

**6. Edge cases**

| Category | Case | Expected behaviour |
|---|---|---|
| Mixed digits | Day of month "১৫" | Stored 15 |
| Very large values | `party_ids` of 501 | `core.validation.max` |
| Empty data | Reminder on with no mode | `core.validation.required` on `mode` |
| Out of range | Day of month 31 | `core.validation.max` (28, so every month has the day) |
| Balance runs out | 40 SMS balance, 60 parties | The first 40 parties by oldest due get SMS; the other 20 go to the in-app list (BR-M10.05-01) |

**7. Acceptance criteria**

AC-M10.05-01. Given রহিম with mobile ০১৭১২৩৪৫৬৭৮, `sms_statement` true and SMS balance 100, when a credit sale of ৳2,500.00 is posted at 14:00, then one SMS with "৳২,৫০০.০০" is sent, and the balance becomes 99 (Bangla text of one segment).

AC-M10.05-02. Given balance 0, when the reminder job runs, then no SMS is sent and the owner sees the list of parties who were not reminded.

---

## 7.2 M10.06 · Credit limit and dues age

**M10.06 · Credit limit and dues age · MS3 · Core · M10 (`core.party`) · depends on M10.01, M10.02, M12.01, M13.11 · tables `parties` (new columns `credit_limit`, `credit_days`), `vouchers.flags` (`over_credit_limit`)**

**1. Description and user story**

The owner can set how much each party may owe and in how many days they should pay. A sale that would take a party over the limit shows a warning; a user with the override key can go on with a reason. A list groups dues by age (0–30, 31–60, 61–90, over 90 days).

**2. Input fields**

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `credit_limit` | সর্বোচ্চ বাকি / Credit limit | money | N | Empty = no limit; 0.00 = no credit at all; otherwise 0.00 to 999,999,999,999.99 | Empty | — | `parties.credit_limit` | Y |
| `credit_days` | কত দিনে শোধ / Days to pay | integer | N | Empty, or 0 to 365 | Empty | — | `parties.credit_days` | Y |
| `override_reason` (on a sale) | কেন সীমার বেশি / Why over the limit | string | Y when overriding | 3 to 200 characters after BR-TXT-01 | — | — | `vouchers.flags.over_credit_limit.reason` | Y |
| `as_of` (age list) | কোন তারিখ পর্যন্ত / As of | date | Y | Not after today (BR-DATE-01) | Today | — | — | Y |
| `bucket` (age list) | বয়স / Age | multi-select | N | `0_30`, `31_60`, `61_90`, `over_90` | All | — | — | Y |

**3. Business rules**

BR-M10.06-01. The check uses the party's due after the sale = balance on 1100 before the sale + this sale's due. If it is above `credit_limit`, the save shows MSG-M10.06-01. Without `core.party.credit_limit.approve` the sale cannot be saved with a due; the user can take full payment instead. With it, the user enters `override_reason` and the voucher gets the flag `over_credit_limit`.

BR-M10.06-02. Offline the check uses the phone's balance and is marked "আনুমানিক"; the server never refuses a synced sale for the limit, it only adds the flag (Part 1 §3.0.6: synced facts are not rejected for soft rules).

BR-M10.06-03. Age of a due = days from the voucher date of the oldest unpaid part, using first-in-first-out of payments over the party's 1100 lines. A party is "late" when that age is above `credit_days`.

**4. Permissions**

Setting the limit: `core.party.party.update`. Override: `core.party.credit_limit.approve` (O; can be given to M). Age list: `core.party.ledger.view`.

**5. Messages**

| ID | Key | Bangla | English |
|---|---|---|---|
| MSG-M10.06-01 | `core.party.credit_limit.exceeded` | {name}-এর বাকি হবে {due}, সীমা {limit} | {name}'s due will be {due}; the limit is {limit} |
| MSG-M10.06-02 | `core.party.credit_limit.late` | {name}-এর বাকি {days} দিন পুরনো | {name}'s due is {days} days old |

**6. Edge cases**

| Category | Case | Expected behaviour |
|---|---|---|
| Mixed digits | Limit "৫০,০০০" | Stored 50000.00 |
| Zero | Limit 0.00 | Any due is over the limit; a fully paid sale is fine |
| Negative | Limit "-১০০" | `core.validation.min` |
| Very large values | Days 400 | `core.validation.max` |
| Empty reason | Override with reason "ok" (2 characters) | `core.validation.min_length` |

**7. Acceptance criteria**

AC-M10.06-01. Given করিম owes ৳9,000.00 with limit ৳10,000.00, when a Data entry user saves a sale with ৳2,000.00 due, then MSG-M10.06-01 shows "বাকি হবে ৳১১,০০০.০০" and the save with due is blocked.

---

## 7.3 M12.05 · Discount

**M12.05 · Discount by line or bill, amount or percent · MS3 · Core · M12 (`core.sales`) · depends on M12.01, M13.12, M02.03 · tables `voucher_lines` (new `discount_type`, `discount_value`, `line_discount`), `vouchers` (new `discount_type`, `discount_value`), `roles.settings` (`max_discount_percent`)**

**1. Description and user story**

A sale can have a discount on a line, on the whole bill, or both, as an amount or a percentage. Each role has a highest discount it may give.

**2. Input fields**

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `lines[].discount_type` | ছাড়ের ধরন / Discount type | enum | N | `amount` or `percent` | `amount` | — | `voucher_lines.discount_type` | Y |
| `lines[].discount_value` | ছাড় / Discount | money or percent | N | For `amount`: 0.00 up to the line amount; for `percent`: 0 to 100, 2 decimals | 0 | — | `voucher_lines.discount_value` | Y |
| `discount_type` | বিলে ছাড়ের ধরন / Bill discount type | enum | N | `amount` or `percent` | `amount` | — | `vouchers.discount_type` | Y |
| `discount_value` | বিলে ছাড় / Bill discount | money or percent | N | For `amount`: 0.00 up to the subtotal after line discounts; for `percent`: 0 to 100 | 0 | — | `vouchers.discount_value` | Y |
| `max_discount_percent` (role editor) | সর্বোচ্চ ছাড় % / Highest discount % | percent | Y | 0 to 100, 2 decimals. The Owner sets it for each role and can change it at any time (`core.business.role.update`); the Owner role is always 100 and cannot be changed | Owner 100 (fixed); Manager 20; Data entry 5; Viewer 0 (starting values the Owner can change, OI-177) | — | `roles.settings` | N |

**3. Business rules**

BR-M12.05-01. The server computes `line_discount` = round₂ of the amount or of line amount × percent ÷ 100, then `discount_total` = Σ line discounts + the bill discount computed on the subtotal after line discounts. Clients never send `discount_total`; a sent value is `VALIDATION_FAILED` with rule `server_computed`.

BR-M12.05-02. Discount percent of the voucher = `discount_total` ÷ (subtotal before any discount) × 100. If it is above the user's role `max_discount_percent`, the save is refused with MSG-M12.05-01, online and offline (the phone has the role).

BR-M12.05-03. Ledger: discount reduces sales income as in BR-M12.01-03 (`sale.v1`): income is posted at the amount after discount, and there is no separate discount account (OI-176, decided 13 December 2026). Reports still show `discount_total` from the voucher.

**4. Messages**

| ID | Key | Bangla | English |
|---|---|---|---|
| MSG-M12.05-01 | `core.sales.discount.over_role_limit` | আপনি সর্বোচ্চ {max}% ছাড় দিতে পারেন | You can give at most {max}% discount |
| MSG-M12.05-02 | `core.sales.discount.over_amount` | ছাড় দামের চেয়ে বেশি হতে পারবে না | The discount cannot be more than the price |

**5. Edge cases**

| Category | Case | Expected behaviour |
|---|---|---|
| Mixed digits | Percent "১০.৫" | 10.50 |
| Too many decimals | Percent 10.555 | `core.validation.decimals` |
| Over 100% | Percent 120 | `core.validation.max` |
| Amount above line | Line ৳500.00, discount ৳600.00 | MSG-M12.05-02 |

**6. Acceptance criteria**

AC-M12.05-01. Given a Data entry user (limit 5%), when they save a ৳1,000.00 sale with ৳60.00 discount, then it is refused with "আপনি সর্বোচ্চ ৫% ছাড় দিতে পারেন"; with ৳50.00 it saves and `discount_total` = 50.00.

---

## 7.4 M13.13 · Recurring expenses and bills

**M13.13 · Recurring expenses and bills · MS3 · Core · M13 (`core.ledger`) · depends on M13.03, M13.12, M10.01, M22.02, §3.0.16 · tables `recurring_bills` (new), `recurring_bill_runs` (new), `vouchers` (type `expense`)**

**1. Description and user story**

The owner sets up bills that come again and again: rent, electricity, gas, water, internet, mobile, service charge. On the due day the app makes an expense draft (or a payable to the party), reminds before the last date, and posts the payment when it is marked paid.

**2. Input fields**

Bill template (PG-A70, new):

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `name` | বিলের নাম / Bill name | string | Y | 2 to 80 characters after BR-TXT-01 | From `bill_kind` | Active bills of the business | `recurring_bills.name` | Y |
| `bill_kind` | ধরন / Kind | enum | Y | `rent`, `electricity`, `gas`, `water`, `internet`, `mobile`, `service_charge`, `other` | — | — | `recurring_bills.bill_kind` | Y |
| `expense_account_id` | খাত / Expense heading | select | Y | An active account of type expense of the business | By kind (rent → 5170 or a new rent heading; others → 5290) | — | `recurring_bills.expense_account_id` | Y |
| `party_id` | কাকে দিতে হয় / Paid to | picker | N; Y when `auto_create` = `payable` | An active party of the business with role `supplier` or `landlord` | — | — | `recurring_bills.party_id` | Y |
| `frequency` | কত দিন পর পর / How often | enum | Y | `monthly`, `quarterly`, `yearly`, `every_n_days` | `monthly` | — | `recurring_bills.frequency` | Y |
| `interval_days` | কত দিন পর পর / Every N days | integer | Y if `every_n_days` | 1 to 365 | 30 | — | `recurring_bills.interval_days` | Y |
| `day_of_month` | মাসের কত তারিখে / Day of month | integer | Y unless `every_n_days` | 1 to 28 | 1 | — | `recurring_bills.day_of_month` | Y |
| `month_of_year` | কোন মাসে / Month | integer | Y if `yearly` | 1 to 12 | The start month | — | `recurring_bills.month_of_year` | Y |
| `starts_on` | শুরু / Starts | date | Y | Plan date, on or after 2000-01-01; may be in the future | Today | — | `recurring_bills.starts_on` | Y |
| `ends_on` | শেষ / Ends | date | N | ≥ `starts_on` (`core.validation.not_before_field`) | Empty (no end) | — | `recurring_bills.ends_on` | Y |
| `amount_kind` | অঙ্ক / Amount | enum | Y | `fixed` (প্রতিবার একই) or `variable` (প্রতিবার বদলায়) | `fixed` | — | `recurring_bills.amount_kind` | Y |
| `amount` | টাকা / Amount | money | Y if `fixed` | 0.01 to 999,999,999,999.99 | — | — | `recurring_bills.amount` | Y |
| `estimated_amount` | আনুমানিক / Estimate | money | N | 0.01 to 999,999,999,999.99; only for `variable` | — | — | `recurring_bills.estimated_amount` | Y |
| `due_after_days` | কত দিনের মধ্যে দিতে হয় / Due within (days) | integer | Y | 0 to 60 | 7 | — | `recurring_bills.due_after_days` | Y |
| `remind_before_days` | কত দিন আগে মনে করাবে / Remind before (days) | integer | Y | 0 to 30; not more than `due_after_days` (`core.validation.max`) | 3 | — | `recurring_bills.remind_before_days` | Y |
| `auto_create` | নিজে থেকে কী হবে / What to make | enum | Y | `draft` (খরচের খসড়া) or `payable` (পাওনাদারের কাছে দেনা) | `draft` | — | `recurring_bills.auto_create` | Y |
| `payment_account_id` | সাধারণত কোথা থেকে দেন / Usually paid from | select | N | An active payment account (cash, bank, bKash, Nagad) of the business | 1010 | — | `recurring_bills.payment_account_id` | Y |
| `active` | চালু / Active | bool | Y | `true` or `false` | `true` | — | `recurring_bills.active` | Y |

Mark a bill paid (PG-A71, new):

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `run_id` | কোন বিল / Which bill | uuid | Y | A `recurring_bill_runs` row of the business with status `due` or `overdue` | — | — | — | Y |
| `amount` | কত দিলেন / Amount paid | money | Y | 0.01 to 999,999,999,999.99; for a `payable` run, at most what is still due on it | The run's amount | — | `vouchers.total` | Y |
| `paid_on` | কবে দিলেন / Paid on | date | Y | Business date (BR-DATE-01); not before the run's bill date (`core.validation.not_before_field`) | Today | — | `vouchers.voucher_date` | Y |
| `payment_account_id` | কোথা থেকে / Paid from | select | Y | An active payment account | The template's account | — | Payment line | Y |
| `attachments[]` | বিলের ছবি বা PDF / Bill photo or PDF | file | N | 0 to 3 files by §3.0.16 | — | — | `attachments` | Y |
| `note` | নোট / Note | string | N | ≤ 200 characters | — | — | `vouchers.notes` | Y |

**3. Business rules**

BR-M13.13-01. A run is made on each due date from `starts_on` until `ends_on`: for `monthly` on `day_of_month`, for `quarterly` every 3 months from the start month, for `yearly` on `month_of_year`/`day_of_month`, for `every_n_days` every `interval_days`. Runs are made by the server job at 06:00 Asia/Dhaka; a phone offline shows due runs from its local copy.

BR-M13.13-02. `draft` runs make an unsaved expense draft that the user confirms; nothing posts until it is saved. `payable` runs post an `expense` voucher with the whole amount due to the party on 2010 (variable bills only after the user types the amount).

BR-M13.13-03. Reminder (M22.02, in-app and push) `remind_before_days` before the last date; again on the last date if unpaid; the run turns `overdue` the day after.

BR-M13.13-04. Changing a template changes future runs only; runs already made keep their amount.

**4. Messages**

| ID | Key | Bangla | English |
|---|---|---|---|
| MSG-M13.13-01 | `core.ledger.bill.due_soon` | {name}-এর বিল {date}-এর মধ্যে দিতে হবে | The {name} bill is due by {date} |
| MSG-M13.13-02 | `core.ledger.bill.overdue` | {name}-এর বিল {date}-এ দেওয়ার কথা ছিল | The {name} bill was due on {date} |
| MSG-M13.13-03 | `core.ledger.bill.need_party` | দেনা হিসেবে রাখতে কাকে দিতে হয় তা দিন | Choose who is paid to keep it as a payable |

**5. Edge cases**

| Category | Case | Expected behaviour |
|---|---|---|
| Mixed digits | Rent "১৫,০০০" | 15000.00 |
| Day 30 or 31 | Day of month 31 | `core.validation.max` (28) |
| End before start | `ends_on` before `starts_on` | `core.validation.not_before_field` |
| Reminder too early | Due within 2 days, remind 5 days before | `core.validation.max` on `remind_before_days` |
| Paid twice | A run already paid | `VALIDATION_FAILED`, rule `run_status` |

**6. Acceptance criteria**

AC-M13.13-01. Given a fixed rent bill of ৳15,000.00 on day 5 with `auto_create` = `payable` and party মালিক রফিক, when 05/01/2027 comes, then an EX voucher of ৳15,000.00 due to রফিক is posted and a reminder shows on 09/01/2027 (3 days before the 12th).

---

## 7.5 M13.14 · Utility meter reading

**M13.14 · Utility meter reading and prepaid recharge · MS4 · Core · M13 (`core.ledger`) · depends on M13.13, M13.03 · tables `meters` (new), `meter_readings` (new), `vouchers` (type `expense` for a recharge)**

**1. Description and user story**

The business records electricity, gas or water meters, including sub-meters for shops, flats or rooms. Each reading gives the units used and an estimated bill; a prepaid meter's recharge is an expense.

**2. Input fields**

Meter:

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `name` | মিটারের নাম / Meter name | string | Y | 2 to 80 characters | — | Active meters of the business | `meters.name` | Y |
| `utility` | কিসের / Utility | enum | Y | `electricity`, `gas`, `water` | `electricity` | — | `meters.utility` | Y |
| `meter_no` | মিটার নম্বর / Meter no. | string | N | 1 to 30 characters: letters, digits, "-" and "/"; Bangla digits stored as ASCII (BR-TXT-03) | — | Business and utility | `meters.meter_no` | Y |
| `kind` | ধরন / Kind | enum | Y | `postpaid` or `prepaid` | `postpaid` | — | `meters.kind` | Y |
| `parent_meter_id` | মূল মিটার / Main meter | select | N | An active meter of the same business and utility; not itself; a sub-meter cannot have sub-meters (depth at most 2) | — | — | `meters.parent_meter_id` | Y |
| `unit` | একক / Unit | enum | Y | By utility: electricity `kwh`; gas `m3`; water `m3` or `litre` | By utility | — | `meters.unit` | Y |
| `unit_price` | প্রতি এককের দাম / Price per unit | rate | N | 0.0000 to 9,999,999,999.9999 | — | — | `meters.unit_price` | Y |
| `fixed_charge` | মাসিক স্থির খরচ / Fixed monthly charge | money | N | 0.00 to 999,999,999,999.99 | 0.00 | — | `meters.fixed_charge` | Y |
| `vat_percent` | ভ্যাট % / VAT % | percent | N | 0 to 100 | 0 | — | `meters.vat_percent` | Y |
| `recurring_bill_id` | কোন বিলের সাথে / Linked bill | select | N | An active M13.13 bill of the business with `bill_kind` equal to the utility, `amount_kind` `variable` | — | One meter per bill | `meters.recurring_bill_id` | Y |

Reading:

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `meter_id` | মিটার / Meter | select | Y | An active postpaid or prepaid meter of the business | — | — | `meter_readings.meter_id` | Y |
| `reading_on` | কবে / Date | date | Y | Business date (BR-DATE-01); after the meter's last reading date | Today | Meter and date | `meter_readings.reading_on` | Y |
| `reading_value` | রিডিং / Reading | quantity | Y | 0.000 to 99,999,999,999.999; at least the last reading unless `meter_reset` is true | — | — | `meter_readings.reading_value` | Y |
| `meter_reset` | মিটার বদলানো বা শূন্য থেকে / Meter replaced or reset | bool | Y | `true` or `false` | `false` | — | `meter_readings.meter_reset` | Y |
| `photo` | মিটারের ছবি / Meter photo | file | N | One image by §3.0.16 | — | — | `attachments` | Y |

Prepaid recharge:

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `meter_id` | মিটার / Meter | select | Y | An active `prepaid` meter | — | — | Voucher dimension | Y |
| `amount` | কত টাকা / Amount | money | Y | 0.01 to 999,999,999,999.99 | — | — | `vouchers.total` | Y |
| `units_added` | কত একক / Units added | quantity | N | 0.001 to 99,999,999,999.999 | — | — | `meter_readings` (recharge row) | Y |
| `recharged_on` | কবে / Date | date | Y | Business date | Today | — | `vouchers.voucher_date` | Y |
| `payment_account_id` | কোথা থেকে / Paid from | select | Y | An active payment account | 1010 | — | Payment line | Y |
| `token_no` | Token নম্বর / Token no. | string | N | 1 to 30 characters, digits and "-" after digit conversion | — | — | `meter_readings.token_no` | Y |

**3. Business rules**

BR-M13.14-01. Units used = this reading − the previous reading (or this reading alone when `meter_reset` is true). Estimated bill = round₂(units × `unit_price`) + `fixed_charge`, plus VAT at `vat_percent`. Sub-meter units are shown against the main meter; their sum above the main meter's units shows MSG-M13.14-02.

BR-M13.14-02. A reading whose units are more than 3 times the average of the last three periods shows MSG-M13.14-01 and saves only after the user confirms.

BR-M13.14-03. Readings post nothing to the ledger. A linked variable bill (M13.13) gets the estimate as its amount suggestion. A recharge posts an `expense` voucher (EX) on the bill's heading or 5290.

**4. Messages**

| ID | Key | Bangla | English |
|---|---|---|---|
| MSG-M13.14-01 | `core.ledger.meter.unusual` | এবার {units} একক, আগের গড় {avg}। ঠিক আছে? | This time {units} units, the earlier average is {avg}. Is it right? |
| MSG-M13.14-02 | `core.ledger.meter.sub_over_main` | ছোট মিটারগুলোর মোট মূল মিটারের চেয়ে বেশি | The sub-meters add up to more than the main meter |
| MSG-M13.14-03 | `core.ledger.meter.reading_lower` | রিডিং আগেরটার চেয়ে কম। মিটার বদলেছে হলে টিক দিন | The reading is lower than the last one. Tick if the meter was replaced |

**5. Edge cases**

| Category | Case | Expected behaviour |
|---|---|---|
| Mixed digits | Reading "১২৩৪৫.৬" | 12345.600 |
| Lower reading | 12,000 after 12,345 | MSG-M13.14-03, refused unless `meter_reset` |
| Same day | Two readings on one date | `core.validation.unique` |
| Loop | Main meter set to its own sub-meter | `VALIDATION_FAILED`, rule `meter_tree` |

**6. Acceptance criteria**

AC-M13.14-01. Given a meter at 12,345.000 kWh with ৳8.5000 per unit and ৳150.00 fixed, when a reading of 12,445.000 is saved, then units are 100.000 and the estimate is ৳1,000.00.

---

## 7.6 M13.17 · Petty cash and staff cash

**M13.17 · Petty cash and cash with staff · MS3 · Core · M13 (`core.ledger`) · depends on M13.02, M13.03, M13.08, M10.04 · tables `accounts` (petty cash as a payment account), `petty_cash_settings` (new), `vouchers` (types `transfer`, `expense`, `staff_advance`, `staff_settlement`)**

**1. Description and user story**

A business keeps a small cash box for daily costs, topped up to a fixed amount, and gives staff money in advance for costs, which they settle with receipts and the change. The owner sees who holds how much.

**2. Input fields**

Petty cash box:

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `name` | নাম / Name | string | Y | 2 to 80 characters | খুচরা খরচের ক্যাশ | Business | `accounts.name_bn` (subtype `cash`, under 1010) | N |
| `custodian_member_id` | কার কাছে থাকে / Kept by | select | Y | An active member of the business | The owner | — | `petty_cash_settings.custodian_member_id` | N |
| `float_amount` | নির্দিষ্ট অঙ্ক / Fixed amount | money | Y | 0.01 to 999,999,999,999.99 | — | — | `petty_cash_settings.float_amount` | N |
| `low_alert_amount` | কম হলে জানাও / Alert below | money | N | 0.00 up to less than `float_amount` | 20% of the float | — | `petty_cash_settings.low_alert_amount` | N |

Top up (a `transfer`, M13.08 form with these defaults): `from_account_id` an active payment account other than the petty cash; `amount` money 0.01 up to the from-account's balance online (default `float_amount` − current balance; if that is 0 or less, MSG-M13.17-03).

Staff advance (`staff_advance`, SV):

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `party_id` | কাকে / To whom | picker | Y | An active party of the business with role `worker` (OI-178) | — | — | Voucher party | Y |
| `amount` | কত টাকা / Amount | money | Y | 0.01 to 999,999,999,999.99 | — | — | `vouchers.total` | Y |
| `from_account_id` | কোথা থেকে / From | select | Y | An active payment account (petty cash included) | Petty cash if it exists | — | Payment line | Y |
| `given_on` | কবে / Date | date | Y | Business date | Today | — | `vouchers.voucher_date` | Y |
| `purpose` | কিসের জন্য / Purpose | string | Y | 2 to 200 characters | — | — | `vouchers.notes` | Y |

Settlement (`staff_settlement`, SS):

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `advance_id` | কোন অগ্রিম / Which advance | uuid | Y | A `posted` SV voucher of the business with an unsettled balance | — | — | `vouchers.ref_voucher_id` | Y |
| `lines[]` | খরচের তালিকা / Costs | list | Y unless all money is returned | 0 to 50 lines | — | — | Account lines | Y |
| `lines[].expense_account_id` | খাত / Heading | select | Y in a row | An active expense account | — | — | `voucher_lines.account_id` | Y |
| `lines[].amount` | টাকা / Amount | money | Y in a row | 0.01 to 999,999,999,999.99 | — | — | `voucher_lines.amount` | Y |
| `lines[].receipt` | রসিদ / Receipt | file | N | One file by §3.0.16 | — | — | `attachments` | Y |
| `lines[].note` | নোট / Note | string | N | ≤ 200 characters | — | — | `voucher_lines.notes` | Y |
| `returned_amount` | ফেরত দিল / Returned | money | N | 0.00 up to (advance balance − Σ lines) | The difference when positive | — | Payment line in | Y |
| `extra_paid` | বেশি খরচ দিলাম / Paid the extra | money | N | 0.00 up to (Σ lines − advance balance) | The difference when positive | — | Payment line out | Y |
| `return_account_id` | কোথায় / Into or from | select | Y if returned or extra > 0 | An active payment account | Petty cash | — | Payment line | Y |
| `settled_on` | কবে / Date | date | Y | Business date; not before the advance date | Today | — | `vouchers.voucher_date` | Y |

**3. Business rules**

BR-M13.17-01. Advance posts Dr 1130 (party) / Cr from-account. Settlement posts Dr each expense heading / Cr 1130 (party), plus Dr return account / Cr 1130 for money returned, or Dr 1130 / Cr payment account for extra paid. After settlement the advance balance may stay above 0 (part settled); it never goes below 0.

BR-M13.17-02. Σ lines + `returned_amount` − `extra_paid` must equal the advance balance when the user ticks "পুরো হিসাব মিলেছে"; otherwise the remainder stays open on 1130.

BR-M13.17-03. When the petty cash balance falls below `low_alert_amount`, the custodian and the owner get one in-app alert until it is topped up.

**4. Messages**

| ID | Key | Bangla | English |
|---|---|---|---|
| MSG-M13.17-01 | `core.ledger.petty.low` | খুচরা ক্যাশে আছে {amount}, আবার ভরুন | Petty cash has {amount}; top it up |
| MSG-M13.17-02 | `core.ledger.staff.open_advance` | {name}-এর হাতে এখনো {amount} অগ্রিম আছে | {name} still holds an advance of {amount} |
| MSG-M13.17-03 | `core.ledger.petty.already_full` | খুচরা ক্যাশ নির্দিষ্ট অঙ্কে আছে | Petty cash is already at its fixed amount |

**5. Edge cases**

| Category | Case | Expected behaviour |
|---|---|---|
| Mixed digits | Advance "২,০০০" | 2000.00 |
| Over-return | Advance ৳2,000, costs ৳1,500, returned ৳800 | `core.validation.max` on `returned_amount` (৳500) |
| Alert above float | Float ৳5,000, alert ৳6,000 | `core.validation.max` |
| No worker role | Advance to a party who is only a customer | `core.validation.exists` |

**6. Acceptance criteria**

AC-M13.17-01. Given an advance of ৳2,000.00 to সুমন, when he settles ৳1,450.00 of costs and returns ৳550.00 to petty cash, then 1130 for সুমন is ৳0.00 and petty cash is up by ৳550.00.

---

## 7.7 M22.06 · Business SMS log and deduction

**M22.06 · Business SMS log, cost preview, delivery and refund · MS3 · Core · M22 (`core.notification`) · depends on M22.01, M22.03, M22.07 · tables `sms_messages` (new), `sms_balance_ledger` (new)**

**1. Description**

Every SMS a business sends (M10.05 and later modules) is logged with its segments, is charged to the business's SMS balance before sending, and is refunded if the gateway reports failure.

**2. Input fields** (made by the sending module, not typed)

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `to_mobile` | — | string | Y | BR-TXT-04 | — | — | `sms_messages.to_mobile` (encrypted, BR-TXT-05) | N |
| `body` | — | string | Y | 1 to 1,000 characters after the template is filled | — | — | `sms_messages.body` | N |
| `segments` | — | integer | Y | Server computed: GSM-7 text 160 characters for one part, 153 per part after; any Bangla or other Unicode text 70 for one part, 67 per part after; 1 to 15 | — | — | `sms_messages.segments` | N |
| `source_type`, `source_id` | — | string, uuid | Y | A known source (for example `dues_reminder`, a voucher) of the same business | — | One SMS per source and party for statements | `sms_messages` | N |

**3. Business rules**

BR-M22.06-01. Before sending, the server takes `segments` from the balance in one transaction (`sms_balance_ledger` row `debit`); if the balance is short, the SMS is not sent (BR-M22.07-02).

BR-M22.06-02. A message the gateway reports as failed within 24 hours gets its segments back (`refund` row). Delivered or unknown after 24 hours stays charged.

BR-M22.06-03. Only transactional texts (statement, dues, receipts) are sent; promotional text needs a separate decision (G11, LEG-05).

---

## 7.8 M22.07 · SMS balance, low-balance alert, stop at zero

**M22.07 · SMS balance and low alert · MS3 · Core · M22 (`core.notification`) · depends on M22.06, M32.08 · tables `sms_balances` (new), `businesses.settings` (`sms.low_balance_alert`)**

**2. Input fields**

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `sms.low_balance_alert` | কত SMS বাকি থাকলে জানাবে / Alert when SMS left falls to | integer | Y | 0 to 100,000 (0 = no alert) | 50 | — | `businesses.settings` | N |

The balance itself is read-only: `sms_balances.balance` integer ≥ 0, changed only by `sms_balance_ledger` rows (`purchase`, `grant`, `debit`, `refund`, `expire`).

**3. Business rules**

BR-M22.07-01. The balance can never go below 0 (database CHECK).

BR-M22.07-02. When a message needs more segments than the balance holds, it is not sent and the in-app reminder or notification is shown instead (BR-M10.05-01).

BR-M22.07-03. One alert (in-app and push to the owner) when the balance crosses `low_balance_alert` going down, and one when it reaches 0. No new alert until a purchase or grant lifts it above the threshold.

**4. Messages**

| ID | Key | Bangla | English |
|---|---|---|---|
| MSG-M22.07-01 | `core.notification.sms.low` | SMS balance কমে {count}টি হয়েছে | SMS balance is down to {count} |
| MSG-M22.07-02 | `core.notification.sms.empty` | SMS balance শেষ। এখন শুধু app-এ মনে করানো হবে | SMS balance is used up. Reminders now show in the app only |

---

## 7.9 M24.12 · SMS packs, prices and grants (admin)

**M24.12 · SMS packs and prices · MS3 · Core · M24 (`core.admin`) · depends on M22.06, M32.08 · tables `sms_packs` (new), `platform_settings` (`sms.*`), `sms_grants` (new), `sms_sender_ids` (new)**

**2. Input fields**

Pack (PG-D40, new):

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `name_bn`, `name_en` | নাম / Name | string | Y | 2 to 60 characters each | — | Active packs | `sms_packs` | N |
| `sms_count` | কয়টি SMS / SMS count | integer | Y | 1 to 1,000,000 | — | Active packs (one pack per count) | `sms_packs.sms_count` | N |
| `price` | দাম / Price | money | Y | 0.01 to 999,999,999,999.99; price ÷ count must be at least the gateway cost per segment, else MSG-M24.12-01 and the save needs `platform.billing.price.approve` | — | — | `sms_packs.price` | N |
| `valid_days` | কত দিন চলবে / Valid for (days) | integer | Y | 0 to 3,650 (0 = never expires) | 0 | — | `sms_packs.valid_days` | N |
| `sort` | ক্রম / Order | integer | N | 0 to 999 | 0 | — | `sms_packs.sort` | N |
| `active` | চালু / Active | bool | Y | `true` or `false` | `true` | — | `sms_packs.active` | N |

Gateway cost (platform settings): `sms.cost_per_segment_nonmasking` and `sms.cost_per_segment_masking`, rate 0.0000 to 100.0000; `sms.masking_monthly_fee` money 0.00 to 999,999.99. These replace the empty price of OI-27 once the Bulk SMS BD contract is signed; the starting values in Plan/02 are proposals.

Free grant:

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `business_id` | কোন ব্যবসা / Business | picker | Y | An active business | — | — | `sms_grants.business_id` | N |
| `sms_count` | কয়টি / How many | integer | Y | 1 to 100,000 | — | — | `sms_grants.sms_count` | N |
| `reason` | কেন / Reason | string | Y | 3 to 200 characters | — | — | `sms_grants.reason` | N |

Sender ID (masking) review:

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `sender_id` | Sender ID | string | Y | 3 to 11 characters, English letters, digits and space only, at least one letter (OI-181) | — | Platform (approved IDs) | `sms_sender_ids.sender_id` | N |
| `documents[]` | কাগজ / Documents | file | Y | 1 to 5 files by §3.0.16 (trade licence and the form the provider asks for) | — | — | `attachments` | N |
| `decision` | সিদ্ধান্ত / Decision | enum | Y (admin) | `approved` or `rejected` | — | — | `sms_sender_ids.status` | N |
| `reject_reason` | কেন বাতিল / Why rejected | string | Y if rejected | 3 to 200 characters | — | — | `sms_sender_ids.reject_reason` | N |

**3. Business rules**

BR-M24.12-01. A price change applies to new orders only; open orders keep their price.

BR-M24.12-02. A grant adds a `grant` row to the business's SMS balance at once, and is audited (`platform.billing.sms_grant.created`).

**4. Permissions**

`platform.billing.price.update` (Finance), `platform.billing.price.approve` (Super), `platform.billing.sms_grant.create` (Finance, Support), `platform.billing.sender_id.approve` (Verification).

**5. Messages**

| ID | Key | Bangla | English |
|---|---|---|---|
| MSG-M24.12-01 | `platform.billing.price.below_cost` | প্রতি SMS-এর দাম খরচের চেয়ে কম ({price} < {cost}) | The price per SMS is below cost ({price} < {cost}) |

---

## 7.10 M26.10 · Import from Excel or CSV

**M26.10 · Data import · MS3 · Core · M26 (`core.security`) · depends on M09.01, M10.01, M13.08, M04.02 · tables `imports` (new), `import_rows` (new), and the tables of each target form**

**1. Description and user story**

An owner who kept records in Excel can bring in items and opening stock, parties and old dues, or account opening balances. The app gives a template, matches the columns, shows every wrong row, and imports all or nothing. An import can be undone.

**2. Input fields**

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `kind` | কী আনবেন / What to import | enum | Y | `items_opening_stock`, `parties_opening_dues`, `account_opening_balances` | — | — | `imports.kind` | N |
| `file` | ফাইল / File | file | Y | `.xlsx` or `.csv` (CSV in UTF-8); at most 5 MB; 1 to 5,000 data rows; first sheet only for Excel | — | — | `imports.file` (deleted after 30 days) | N |
| `column_map` | কোন কলাম কী / Column matching | object | Y | Every required column of the kind is matched to exactly one file column; one file column is used once | Matched by header name in Bangla or English | — | `imports.column_map` | N |
| `opening_date` | শুরুর হিসাবের তারিখ / Opening date | date | Y | Business date (BR-DATE-01); after the lock date | Today | — | Opening vouchers | N |
| `store_id` | কোন গুদাম / Store | select | Y for `items_opening_stock` | An active store of the business | The main store | — | Opening lines | N |
| `preview_token` | — | string | Y on confirm | The token of the last preview of this import, issued at most 30 minutes ago, with 0 error rows | — | — | — | N |

Each row is checked with the same rules as the form it replaces:

| Kind | Column | Rule |
|---|---|---|
| Items | Item name | 1 to 120 characters (M04.02); an existing item is matched by name, else created |
| Items | Unit | An active unit of M04 (Bangla or English name) |
| Items | Quantity | Quantity rule; Bangla digits accepted |
| Items | Price per unit | Rate rule (0.0000 to 9,999,999,999.9999) |
| Parties | Name | BR-TXT-06 |
| Parties | Mobile | Empty, or BR-TXT-04; not the mobile of another party of the business or of another row |
| Parties | Role | `customer`, `supplier`, `worker`, `landlord`, `lender` or `borrower` (Bangla names accepted) |
| Parties | Due | Money 0.00 to 999,999,999,999.99 |
| Parties | Side | "পাবো" or "দেবো" (also `debit` or `credit`) |
| Accounts | Account | A `template_code` or name of an active account allowed for opening balances (M13.08) |
| Accounts | Amount, side | As parties |

**3. Business rules**

BR-M26.10-01. Preview shows each row with its result: ok, will create, or error with the column and the message key. Confirm is allowed only with 0 errors; the whole import runs in one transaction, so it posts all rows or none.

BR-M26.10-02. Undo is allowed within 7 days if no later voucher uses a created item or party: it reverses the opening vouchers and archives the records it created. Otherwise MSG-M26.10-03 lists what blocks it.

BR-M26.10-03. Formulas in Excel cells are read as their saved values; a cell starting with "=", "+", "-" or "@" in a text column is stored with a leading apostrophe removed and never evaluated (CSV injection).

**4. Permissions**

`core.security.import.create` and `core.security.import.reverse` (O only).

**5. Messages**

| ID | Key | Bangla | English |
|---|---|---|---|
| MSG-M26.10-01 | `core.security.import.row_error` | সারি {row}: {field} — {message} | Row {row}: {field} — {message} |
| MSG-M26.10-02 | `core.security.import.has_errors` | {count}টি সারিতে ভুল আছে। ঠিক করে আবার দিন | {count} rows have errors. Fix them and upload again |
| MSG-M26.10-03 | `core.security.import.cannot_undo` | ফেরত নেওয়া যাবে না, পরে এগুলো ব্যবহার হয়েছে: {list} | Cannot undo; these were used later: {list} |

**6. Edge cases**

| Category | Case | Expected behaviour |
|---|---|---|
| Mixed digits | Quantity "১২৫.৫", due "১২,৫০০" | 125.500 and 12500.00 |
| Very large file | 5,001 rows or 6 MB | `core.validation.max` before reading the rows |
| Duplicate in file | Two rows with mobile ০১৭১২৩৪৫৬৭৮ | Both rows error, `core.validation.unique` |
| Wrong encoding | CSV in ANSI with broken Bangla | MSG-M26.10-02 with "UTF-8 এ save করুন" |

---

## 7.11 M32.04 · Manual payment check (R1: SMS packs only)

**M32.04 · Manual payment check · MS3 · Core · M32 (`core.billing`) · depends on M32.08 · tables `payment_claims` (new)**

**2. Input fields**

Business side:

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `order_id` | কোন অর্ডার / Order | uuid | Y | An `awaiting_payment` order (M32.08) of the business | — | One open claim per order | `payment_claims.order_id` | N |
| `method` | কীভাবে দিলেন / Paid by | enum | Y | `bkash`, `nagad`, `bank` | `bkash` | — | `payment_claims.method` | N |
| `sender_account` | কোন নম্বর বা account থেকে / From number or account | string | Y | For `bkash`, `nagad`: BR-TXT-04; for `bank`: 6 to 20 digits after digit conversion | — | — | `payment_claims.sender_account` (encrypted) | N |
| `txn_id` | Transaction ID | string | Y | After digit conversion, spaces removed and stored in capitals: `bkash` exactly 10 letters and digits (`^[A-Z0-9]{10}$`); `nagad` exactly 8 letters and digits (`^[A-Z0-9]{8}$`); `bank` 4 to 30 letters, digits and "-" (OI-182) | — | Method across the platform | `payment_claims.txn_id` | N |
| `amount_paid` | কত দিলেন / Amount paid | money | Y | 0.01 to 999,999,999,999.99 | The order total | — | `payment_claims.amount_paid` | N |
| `paid_on` | কবে / Date | date | Y | Not after today; not more than 1 day before the order was made | Today | — | `payment_claims.paid_on` | N |
| `screenshot` | ছবি / Screenshot | file | N | One image by §3.0.16 | — | — | `attachments` | N |

Admin side: `decision` enum `approved`, `rejected`; `reject_reason` 3 to 200 characters, required when rejected; `amount_received` money, required when approved and must equal the order total, unless the admin ticks "কম বা বেশি পাওয়া গেছে" and writes a note of 3 to 200 characters.

**3. Business rules**

BR-M32.04-01. The same `txn_id` and method cannot be claimed twice on the platform (MSG-M32.04-01).

BR-M32.04-03. The bKash and Nagad lengths come from public sample messages, not from the providers' documents. If a real payment's ID does not fit, the admin can still approve the claim by typing the ID from the provider statement, and the rule is corrected (OI-182).

BR-M32.04-02. Approval and the balance it adds (M32.08) happen in one transaction; the business gets an in-app and push notice.

**4. Messages**

| ID | Key | Bangla | English |
|---|---|---|---|
| MSG-M32.04-01 | `core.billing.payment.txn_used` | এই Transaction ID আগেই দেওয়া হয়েছে | This transaction ID was already used |
| MSG-M32.04-03 | `core.billing.payment.txn_format` | {method}-এর Transaction ID {length} অক্ষরের হয়, SMS থেকে copy করে দিন | A {method} transaction ID has {length} characters; copy it from the SMS |
| MSG-M32.04-02 | `core.billing.payment.rejected` | আপনার payment যাচাই হয়নি: {reason} | Your payment was not confirmed: {reason} |

---

## 7.12 M32.08 · Buy an SMS pack

**M32.08 · SMS pack purchase · MS3 · Core · M32 (`core.billing`) · depends on M24.12, M32.04, M22.07 · tables `sms_orders` (new), `sms_balance_ledger`**

**2. Input fields**

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `pack_id` | কোন pack / Pack | select | Y | An active pack (M24.12) | The smallest pack | — | `sms_orders.pack_id` | N |
| `quantity` | কয়টি pack / How many packs | integer | Y | 1 to 20 | 1 | — | `sms_orders.quantity` | N |
| `total` | মোট / Total | money | — | Server computed: pack price × quantity at order time; a client value is refused (`server_computed`) | — | — | `sms_orders.total` | N |

**3. Business rules**

BR-M32.08-01. An order is `awaiting_payment` until M32.04 approves it, then `paid` and the SMS are added at once; `cancelled` after 7 days without a claim.

BR-M32.08-02. The business gets a money receipt (PDF) with the order number `SO-<YY>-<SEQ>` from a platform sequence. The VAT invoice is M32.03 (R2).

BR-M32.08-03. Only the Owner can buy (`core.billing.sms.create`).

---

## 7.13 M32.09 · Fee system settings (platform admin)

**M32.09 · Fee system settings · MS4 · Core · M32 (`core.billing`) · tables `platform_settings` (`billing.*`), `audit_log`**

**2. Input fields**

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `billing.enabled` | Fee system চালু / Fee system on | bool | Y | `true` or `false`; turning it on needs `confirm_text` | `false` (pilot) | — | `platform_settings` | N |
| `confirm_text` | নিশ্চিত করুন / Confirm | string | Y when turning on | Equals "চালু করুন" or "turn on" | — | — | — | N |
| `billing.trial_days` | Trial কত দিন / Trial days | integer | Y | 0 to 365 | 30 | — | `platform_settings` | N |
| `billing.grace_days` | Grace কত দিন / Grace days | integer | Y | 0 to 60 | 7 | — | `platform_settings` | N |
| `billing.invoice_mode` | Invoice কীভাবে / Invoice mode | enum | Y | `per_owner` (default, one invoice per owner, a line per business) or `per_business` | `per_owner` | — | `platform_settings` | N |
| `billing.free_module_keys[]` | সবসময় বিনামূল্যে / Always free modules | multi-select | N | Existing module keys; every `core.*` key that cannot be switched off is always free and not shown | — | — | `platform_settings` | N |
| `change_reason` | কেন বদলালেন / Reason | string | Y | 3 to 200 characters | — | — | `audit_log` | N |

**3. Business rules**

BR-M32.09-01. A change to `trial_days` or `grace_days` applies to trials and grace periods that start after the change; running ones keep their dates.

BR-M32.09-02. Every change is audited with the old and new value (`platform.billing.settings.updated`) and needs `platform.billing.settings.update` (Super, Finance).

---

## 7.14 M32.10 · Trial and subscription per business

**M32.10 · Trial and subscription state per business · MS4 · Core · M32 (`core.billing`) · tables `business_subscriptions` (new)**

**2. Input fields** (admin)

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `new_trial_ends_on` | নতুন শেষ তারিখ / New trial end | date | Y (extend) | After the current trial end; at most today + 365 days; only while status is `trial` or `grace` | — | — | `business_subscriptions.trial_ends_on` | N |
| `reason` | কেন / Reason | string | Y | 3 to 200 characters | — | — | `audit_log` | N |

**3. Business rules**

BR-M32.10-01. When a business is created while `billing.enabled` is true, or when billing is turned on for existing businesses, the row gets `trial_starts_on` = that day and `trial_ends_on` = + `trial_days`. `trial_used_at` is set and never cleared, so a business gets one trial.

BR-M32.10-02. Status flow: `trial` → `active` (paid) or `grace` (trial over, unpaid); `grace` → `active` or `limited` (after `grace_days`); `limited` → `active` on payment; any → `closed` when the business is closed. `limited` keeps view and export and stops new entries (M32.06). Data is never deleted because of billing.

BR-M32.10-03. Status changes only by these events or an admin extension; there is no free-text status edit.

---

## 7.15 Open items added by this part

| ID | Question | Why it matters | Affects | Decision (13 December 2026) |
|---|---|---|---|---|
| OI-176 | Should discount post to its own heading 4910 (sale.v2) or keep reducing income (sale.v1)? | Plan M12.05 asks for a separate heading; Part 4b posts it net | M12.05, M12.01 | Decided: discount reduces sales income (sale.v1); no 4910 |
| OI-177 | Who sets each role's discount limit? | Proposals with no source | M12.05 | Decided: the Owner sets and changes it for each role; the Owner role always has 100% |
| OI-178 | Staff advances use a party with role `worker` and new account 1130, until M79 HR (R2) adds staff records | Staff are members, not parties, in R1 | M13.17 | Decided: yes |
| OI-179 | SMS quiet hours and the dues reminder repeat | Proposals; check with users and the provider | M10.05 | Decided: no quiet hours, SMS always on; repeat stays an Owner setting (default 15 days) |
| OI-180 | Business SMS paid by the business in R1 changes BR-M22.01-07; legal check of transactional SMS to parties (G11, LEG-05) | Cost owner moves from platform to business | M10.05, M22.06 | Open: the product owner will get the approval |
| OI-181 | Sender ID length and character rules | Set by BTRC and the provider (G11) | M24.12 | Open: the product owner will get the approval |
| OI-182 | Exact bKash, Nagad and bank transaction ID formats | Not in the providers' public documents | M32.04 | Set from public sample messages: bKash 10, Nagad 8 letters and digits, bank 4 to 30; confirm with the first real payments (BR-M32.04-03) |
| OI-183 | Import undo window (7 days) and row limit (5,000) | Proposals | M26.10 | Decided: keep 7 days and 5,000 rows |
