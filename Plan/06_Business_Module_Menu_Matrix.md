# HisabDali: Business type × Module × Menu matrix

Draft v2.0 · 13 December 2026 · Owner: Softech Bangladesh

This file turns the review draft *HisabDali Business × Module × Sub-module × Menu Matrix v1.0* (13 December 2026) into a plan document, checked against [Modules and sub-modules](01_Modules_SubModules.md) and [Project Plan v4](02_Project_Plan_v4.md). Where the two disagree, the module plan wins and the difference is listed in section 8. Decisions D1 and D2 (13 December 2026) have been applied to the module plan. Menu labels are proposed UI names only; the sub-module IDs in the module plan stay the source of truth.

Web stack: Laravel + Blade, decided 13 December 2026 (Plan v4 §7, decision ঘ৪). The sidebar is rendered on the server in Blade.

## 1. Global rules

- **Always on (cannot be turned off):** M01, M02, M03, M04, M10, M13, M22, M23, M24, M25, M26, M31, M32. This matches the module plan. These are platform services, not 13 sidebar items: security, sign-in, admin, offline sync and billing can be background or system pages. M24 is for platform admins only and never shows in a business sidebar.
- **Onboarding:** register the owner account → create the business (name, type, location) → load the business-type preset → show recommended and optional features → check dependencies, plan limits and role permissions → save the activation for that business → build the sidebar from the enabled menu registry. A customer or supplier does not need an account; a name-only party is valid (M10).
- **Settings → Features:** the owner or an admin can turn on more eligible modules later. Turning one off hides its menus and blocks new entries, but keeps the history. Dependencies and pending work can block a turn-off or ask for confirmation. A module is never deleted because it was turned off.
- **Core versus optional:** an owner cannot turn off security, tenant isolation, identity, accounting posting, audit or the party base. A business may hide screens it does not use while the services behind them stay on.

## 2. Business type presets

"Own module" is the vertical module for that type. "Turned on at signup" is the review draft's recommendation plus every module that the module plan says it needs (hard dependencies), so a preset never starts in a broken state. The last column says what changed.

**D1 (decided 13 December 2026):** three links in the module plan are now optional: M13 Accounting → M09 Inventory, M41 Operation → M33 Asset Register and M34 Documents → M33 Asset Register. They work together when both modules are on, but turning on one no longer turns on the other. So a mosque or a private tutor does not get Inventory or Asset Register. The module plan's dependency column marks these as ঐচ্ছিক.

| Business type | Own module | Turned on at signup | Optional add-ons | Change from the review draft |
|---|---|---|---|---|
| কৃষি / Farm | M05, M06, M07, M08 | M09, M11, M12, M33, M41 | M14, M15, M27, M28, M29, M30, M34, M36, M79 | Added M41 (needed by M06) |
| সাধারণ দোকান / Retail | — | M09, M11, M12, M14 | M15, M16, M17, M18, M19, M21, M33, M34, M36, M79 | None |
| Supplier / Wholesale | — | M09, M11, M12 | M14, M15, M16, M17, M18, M19, M34, M36, M79 | None |
| Transport (CNG, auto, rent-a-car, truck, bus) | M37, M38 | M33, M34, M41 | M09, M36, M39, M40, M79 | Added M41 (needed by M37, M38) |
| Salon / Beauty Parlour | M42 | M09, M12, M14, M41 | M33, M36, M79 | Added M09, M12, M14 (needed by M12, M14, M42) |
| Laundry / Dry Cleaning | M43 | M09, M12, M14, M41 | M36, M79 | Added M09, M12, M14 (needed by M12, M14, M43) |
| Travel Agency / Hajj / Umrah | M44 | M34, M41 | M36, M79 | None |
| Construction Contractor | M45 | M09, M33, M41 | M34, M36, M79 | None |
| Printing Press | M46 | M09, M41 | M14, M36, M79 | None |
| Freelancer / IT Agency | M47 | M34, M41 | M36, M79 | Added M34 (needed by M47) |
| Garage / Workshop | M84 | M09, M12, M34, M41 | M14, M15, M33, M36, M79 | New type (owner, 13 December 2026), R4 like the other verticals. Customers' vehicles only; own vehicles stay in Transport (M37), home appliance repair in Repair & home service |
| Mosque | M48 | M09, M33, M34, M35, M41 | M36, M79 | Added M09, M33, M34, M35 (needed by M35, M48) |
| Cooperative / Association | M49 | M41 | M33, M34, M36, M79 | None |
| Apartment Owners' Association | M50 | M33, M41 | M34, M36, M79 | Added M33 (needed by M50) |
| Club / NGO / Trust | M51 | M41 | M33, M34, M36, M79 | None |
| Personal Finance | M52 | M41 | M33, M34, M36 | None |
| Family Budget | M53 | M41, M52 | M36 | None |
| Mess | M54 | M41 | M36 | None |
| Landlord / Property Rental | M55 | M33, M34, M41 | M36 | Added M34 (needed by M55) |
| Personal Assistant | M56 | M34, M36, M41 | — | Added M34, M36 (needed by M56) |
| Poultry Farm | M57 | M05, M09, M33, M41 | M15, M36, M79 | Added M05, M33 (needed by M05, M57) |
| Dairy Farm | M58 | M05, M09, M33, M41 | M15, M36, M79 | Added M05, M33 (needed by M05, M58) |
| Fish Farm / Hatchery | M85 | M05, M09, M41 | M15, M36, M79 | New type (owner, 13 December 2026), R4 like the other verticals. M85 needs M05 for ponds and M41 for culture cycles; M30 stays as it is |
| Cattle Fattening | M59 | M09, M33, M41 | M05, M15, M36, M79 | Added M33 (needed by M59) |
| Feed / Vet Medicine Shop | M60 | M09, M11, M12, M14, M34 | M15, M36, M79 | Added M34 (needed by M60) |
| Rice Mill / Cold Storage | M61 | M09, M34, M41 | M15, M36, M79 | Added M34 (needed by M61) |
| Clothing / Tailoring | M62 | M09, M12, M14, M41 | M15, M34, M36, M79 | Added M12 (needed by M14) |
| Mobile / Electronics | M63 | M09, M12, M14, M34, M41 | M15, M36, M79 | Added M12, M34 (needed by M14, M63) |
| Hardware / Building Materials | M64 | M09, M11, M12, M14 | M15, M36, M79 | None |
| Mobile Banking Agent | M65 | M41 | M36 | None |
| Books / Stationery | M66 | M09, M12, M14 | M15, M36, M79 | Added M12 (needed by M14) |
| Pharmacy | M83 | M09, M11, M12, M14, M34 | M15, M36, M79 | New type (owner, 13 December 2026), R4 like the other verticals. M34 holds the drug licence. Medicine is a restricted category, so Seller Center listings stay off until the licence and legal approval (M15.02, M15.12) |
| Bakery / Sweets | M67 | M09, M12, M14, M41 | M15, M36, M79 | Added M12 (needed by M14) |
| Catering / Decorator / Community Center | M68 | M09, M33, M41 | M34, M36, M79 | None |
| Hotel / Guest House / Resort | M69 | M09, M12, M14, M33, M41 | M36, M79 | Added M09, M12, M14 (needed by M12, M14, M69) |
| Restaurant / Food Hotel | M82 | M09, M12, M14, M41 | M15, M33, M34, M36, M79 | New type (owner, 13 December 2026), R4 like the other verticals. M14 is the only POS; M82 adds tables, kitchen slips and recipes to it |
| Small Factory | M70 | M09, M11, M12, M41 | M15, M33, M36, M79 | None |
| Furniture Workshop | M71 | M09, M12, M14, M41 | M15, M36, M79 | Added M12, M14 (needed by M14, M71) |
| Brick Kiln | M72 | M09, M34, M41 | M15, M36, M79 | Added M34 (needed by M72) |
| School / Madrasa | M73 | M41 | M36, M79 | None |
| Coaching Center | M74 | M41 | M36, M79 | None |
| Private Tutor | M75 | M41 | M36 | None |
| Doctor Chamber | M76 | M41 | M36, M79 | None |
| Diagnostic Center | M77 | M09, M41 | M36, M79 | None |
| Vet Clinic | M78 | M09, M12, M14, M41 | M36, M79 | Added M12, M14 (needed by M14, M78) |
| Repair & home service | — | M09, M12, M41, M81 | M14, M15, M33, M34, M36, M79 | New type (owner, 13 December 2026); the type and M81 service booking both open in R3, whole country, not earlier |

Notes on the presets:

- **HR & Payroll (M79)** is an optional add-on for every type that usually has staff. It is left out for personal finance, family budget, mess, personal assistant, private tutor, landlord and mobile banking agent, but any business can still turn it on.
- **Transport now turns on M41.** M37, M38 and M39 all depend on M41 in the module plan, and the review draft left it out. The Farm preset had the same gap (M06 needs M41).
- **Personal Assistant needs M36 AI,** which is only on for pilot businesses at first (M24.10). Until AI is open to all, this type should stay hidden.

## 3. Module → sub-module → menu matrix

"Plan sub-modules" gives the ID range and count from the module plan; the names are there. The menu labels come from the review draft and are UI labels only. Labels that repeat another module's menu have been removed (see section 5).

| ID | Module (plan name) | Plan sub-modules | Menu labels from the review draft (UI only) | Notes |
|---|---|---|---|---|
| M01 | Account & Authentication | M01.01–M01.07 (7) | Profile · Public ID · Login & Security · Sessions · Account Recovery | No sub-module for **Public ID**. M01.04 multi-role, M01.06 number change and M01.07 help have no menu yet. |
| M02 | Business & Permission | M02.01–M02.05 (5) | Business Profile · Branches · Staff Invite · Roles · Permissions · Audit Log | No **Branches** sub-module in M02; branches are M14.04 (shops) for now. |
| M03 | Location | M03.01–M03.09 (9) | Address Book · Region Selector · Location Search | No **Address Book**; addresses are part of M01.03 profile. M03 is mostly a lookup service, not a menu. |
| M04 | Master Data | M04.01–M04.06 (6) | Items & Categories · Units · Income/Expense Heads · Templates | **Templates** = M04.06 (chart of accounts by business type). Crop and variety (M04.01) have no label. |
| M05 | Farm & Land | M05.01–M05.04 (4) | Farms · Plots · Land Ownership/Lease · Land Documents | Matches the plan. |
| M06 | Crop Cycle & Activity | M06.01–M06.04 (4) | Crop Seasons · Crop Plans · Activities · Input Usage · Crop Calendar | Matches the plan. |
| M07 | Labor & Machinery | M07.01–M07.04 (4) | Workers · Attendance · Wage · Machinery · Machine Hire | **Machinery** and **Machine Hire** are both M07.04. Advances (M07.03) have no label. |
| M08 | Harvest | M08.01–M08.05 (5) | Harvest Entry · Yield · Grading · Harvest Stock · Crop Profit | Matches the plan. |
| M09 | Inventory | M09.01–M09.05 (5) | Products · Opening Stock · Stock In/Out · Adjustments · Stock Reports | Batch, lot and expiry (M09.03), low-stock alert (M09.04) and reservation (M09.05) have no label. **Stock Reports** belong to M23.02. |
| M10 | Party: Supplier, Customer ও অন্যান্য | M10.01–M10.06 (6) | Customers · Suppliers · Other Parties · Party Roles · Due Ledger · Link Requests · Due Reminders · Credit Limits | **Due Reminders** (M10.05) sends the SMS statement after a purchase and, if the business wants, reminders to collect dues; it can be turned on or off per party (decision ঘ৭). **Credit Limits** is M10.06. |
| M11 | Purchase | M11.01–M11.04 (4) | Purchase Orders · Purchases · Purchase Returns · Supplier Payments | No **Purchase Orders** in the plan; purchases are cash, credit or part paid (M11.01). |
| M12 | Sales | M12.01–M12.09 (9) | Quotations · Sales Orders · Sales Invoices · Delivery Challans · Sales Returns · Customer Collections · Price Lists · Print Templates | **Quotations** and **Sales Orders** are M12.07; a quotation becomes an order and then an invoice. Discounts (M12.05) sit inside the invoice and POS screens, so they get no menu. **Delivery Challans** is M12.09, **Price Lists** M12.06 and **Print Templates** M12.08 (invoice, memo and money receipt layouts, letterhead). Memo and PDF share (M12.04) has no label. |
| M13 | Accounting & Finance | M13.01–M13.20 (20) | Cash & Bank · Vouchers · Journal · Ledger · Receivables · Payables · Expenses · Recurring Bills · Meter Readings · Petty Cash · Cheques & PDC · Bank Reconciliation · VAT (Mushak) · Zakat · Year-End Close · Financial Reports | Loans and dadon (M13.05), owner's money (M13.09) and instalments (M13.10) have no label. The plan keeps double entry in the background (M13.01), so **Journal** and **Ledger** should be accountant-only. **Recurring Bills** (M13.13, added 13 December 2026) holds templates for rent, electricity, internet and other bills, makes a draft or payable on each due date with a reminder first, and marks it paid; bill photos attach to any expense. **Meter Readings** is M13.14. Added on 13 December 2026: **Cheques & PDC** (M13.15), **Bank Reconciliation** (M13.16), **Petty Cash** (M13.17), **VAT (Mushak)** (M13.18, off unless the business is VAT registered), **Zakat** (M13.19, R4) and **Year-End Close** (M13.20, accountant or owner only). |
| M14 | Shop / POS | M14.01–M14.06 (6) | POS Counter · Barcode · Sales Hold · Receipt · Shift Close | No **Sales Hold** sub-module. Retail and wholesale price (M14.03) takes prices from the M12.06 price lists. Many shops (M14.04) has no label. M14 is the only POS (see section 5). |
| M15 | Seller Center | M15.01–M15.14 (14) | Seller Profile · Listings · Seller Orders · Seller Settlement | Seller verification (M15.01) and licence (M15.02) have no label, and they are legal must-haves before selling. Added 13 December 2026 under **Listings**: an "online" switch beside each stock item (M15.09), bulk and Excel listing (M15.10), a separate online listing record linked to the basic stock product, with long description, up to 10 photos, specifications, variants, delivery weight and size, and category mapping (M15.11; the basic product in M09 stays light for POS and the offline app), and listing status with admin review and auto-pause when stock runs out (M15.12). The admin review queue is a platform admin screen, not in a business sidebar. |
| M16 | Storefront & Catalog | M16.01–M16.06 (6) | Storefront · Catalog · Pricing · Product Visibility | Plan sub-modules are home, search, product page, wishlist and bulk quote. **Pricing** is M15.05, and **Product Visibility** is the listing status in M15.12 (added 13 December 2026). |
| M17 | Cart, Checkout & Order | M17.01–M17.08 (8) | Cart · Checkout · Orders · Order Status · Cancellation | Matches the plan. |
| M18 | Payment & Settlement | M18.01–M18.12 (12) | Payment Methods · Payment Tracking · Settlement · Refunds | Commission, escrow, COD reconciliation and VAT (M18.02, .04, .07, .12) have no label. Live payment waits on the payment licence (G1). |
| M19 | Delivery | M19.01–M19.09 (9) | Delivery Zones · Dispatch · Tracking · Proof of Delivery | Delivery agents (M19.05–.07) and courier (M19.04) have no label. Added 13 December 2026: delivery charge tiers (M19.08) and the admin shop rules page `/admin/settings/shop` (M19.09). |
| M20 | Review, Support & Dispute | M20.01–M20.04 (4) | Reviews · Tickets · Disputes · Resolutions | Matches the plan. |
| M21 | Promotion | M21.01–M21.03 (3) | Coupons · Campaigns · Discounts · Promotion Reports | Featured listing (M21.03) has no label. **Promotion Reports** has no sub-module. |
| M22 | Notification | M22.01–M22.07 (7) | In-app Alerts · SMS Templates · SMS Balance · Notification History | The plan has SMS and push, not email, so **SMS/Email Templates** should read **SMS Templates**. **SMS Balance** (M22.06, M22.07) shows the balance, every SMS sent and its parts, and the low-balance alert; with no balance, SMS stops and in-app reminders go on. |
| M23 | Reports & Dashboard | M23.01–M23.07 (7) | Dashboard · Sales Reports · Purchase Reports · Due Reports · Profit & Loss | Matches the plan. |
| M24 | Admin Panel | M24.01–M24.12 (12) | Platform Users · Business Types · Approvals · SMS Packs · System Settings | Platform admin only, never in a business sidebar. The plan has 12 sub-modules (payments, payouts, couriers, policy pages and more). **SMS Packs** (M24.12) sets packs, price per SMS and gateway cost, approves manual top-ups and masking requests, and adds free SMS for the pilot. |
| M25 | Offline Sync | M25.01–M25.07 (7) | Offline Queue · Sync Status · Conflict Resolution | Offline is for the Flutter app. The Blade web panel has no offline queue, so these are app screens or admin pages. |
| M26 | Security & Compliance | M26.01–M26.10 (10) | Security Logs · Consent · Data Import · Data Export · Compliance Controls | **Data Import** (M26.10) loads items, opening stock, parties, old dues and opening balances from Excel or CSV. |
| M27 | AI কৃষি পরামর্শ | M27.01–M27.04 (3) | Crop Advice · Disease Assistance · Advisory History | Matches the plan. |
| M28 | আবহাওয়া ও Crop Alert | M28.01–M28.02 (2) | Weather · Crop Alerts · Alert Preferences | Matches the plan. |
| M29 | বাজার দর / হাট দর | M29.01–M29.02 (2) | Market Rates · Local Markets · Price Trends | **Price Trends** has no sub-module. |
| M30 | গবাদি পশু ও মাছ চাষ | M30.01–M30.02 (2) | Animal/Fish Units · Feed · Health · Growth · Sales | Plan name is গবাদি পশু ও মাছ চাষ; the review calls it Livestock & Fish. The plan has only 2 sub-modules here, and **Feed**, **Health**, **Growth** and **Sales** overlap M57–M59. |
| M31 | Module Registry, Business Type & Field Definition | M31.01–M31.07 (7) | Business Type Presets · Module Catalog · Feature Toggles · Dependencies · Custom Fields · Menu Registry | **Custom Fields** is off for the MVP (decision ঘ১০). |
| M32 | Subscription & Billing | M32.01–M32.13 (13) | Plans · Subscription · Trial · Buy SMS · Invoices · Renewals · Feature Limits | **Feature Limits** = M32.02 (billable units, now an optional add-on on top of the base fee). **Subscription** and **Trial** show each business's plan, trial dates and status (M32.10). Fee system settings, price rules and the multi-business discount (M32.09, M32.11, M32.13) are admin screens under M24.11. **Buy SMS** (M32.08, R1) is where a business buys an SMS pack; a business needs SMS balance to send SMS reminders (decided 13 December 2026). |
| M33 | Asset Register | M33.01–M33.05 (5) | Assets · Assignment · Depreciation · Maintenance | Income and expense per asset (M33.02) has no label. |
| M34 | Documents & Expiry | M34.01–M34.04 (4) | Documents · Expiry Alerts · Attachments | Expiry dashboard (M34.04) and document types (M34.03) have no label. |
| M35 | QR ও Public Page | M35.01–M35.04 (4) | QR Codes · Public Profiles · Verification | Crop lot traceability (M35.03) has no label. |
| M36 | AI Assistant | M36.01–M36.08 (8) | AI Entry · Ask About Reports · Recommendations · AI History | Matches the plan. |
| M37 | Vehicle & Driver | M37.01–M37.06 (6) | Vehicles · Drivers · Vehicle Documents · Driver Assignment | Service and parts (M37.05) and accidents and fines (M37.06) have no label. |
| M38 | Daily Collection (জমা ও আদায়) | M38.01–M38.06 (6) | Daily Deposit · Arrears · Collections · Driver Settlement | Matches the plan. |
| M39 | Rent ও Trip | M39.01–M39.04 (4) | Bookings · Rent Check-in/out · Trips · Trip Expenses · Settlement | Matches the plan. |
| M40 | Fleet Add-on | M40.01–M40.04 (4) | Fleet Dashboard · Fleet Maintenance · Fleet Analytics | None of the labels match. The plan has GPS (M40.01), fuel log (M40.02), city bus sheet (M40.03) and EV charging (M40.04). |
| M41 | Operation, Activity ও Schedule | M41.01–M41.03 (3) | Operations · Activities · Task Schedule · Reminders | Plan name is Operation, Activity ও Schedule; the review shortens it. |
| M42 | Salon ও Beauty Parlour | M42.01–M42.06 (6) | Services · Appointments · Staff Commission · Service Billing | **Service Billing** is M42.03 and runs on M14 POS. Cosmetics stock (M42.05) and customer history (M42.06) have no label. |
| M43 | Laundry ও Dry Cleaning | M43.01–M43.06 (6) | Pickup Orders · Item Tracking · Processing · Delivery · Billing | Matches the plan. |
| M44 | Travel Agency, হজ্জ ও ওমরাহ | M44.01–M44.06 (6) | Packages · Bookings · Passenger Documents · Installments | Air tickets (M44.04), package profit (M44.05) and travel dates (M44.06) have no label. |
| M45 | Construction Contractor (ঠিকাদার) | M45.01–M45.06 (6) | Projects · BOQ · Work Progress · Material Usage · Contractor Bills | No **BOQ** or **Work Progress** in the plan. Labour attendance (M45.03) has no label. |
| M46 | Printing Press | M46.01–M46.05 (5) | Print Quotations · Job Orders · Production Stages · Delivery | Paper and ink stock (M46.04) and outside work (M46.05) have no label. |
| M47 | Freelancer ও IT Agency | M47.01–M47.06 (6) | Clients · Projects · Milestones · Timesheets · Invoices | No **Milestones** or **Timesheets** in the plan. Marketplace fees (M47.03), team payments (M47.04) and domain and hosting renewals (M47.05) have no label. |
| M48 | মসজিদ ব্যবস্থাপনা | M48.01–M48.07 (7) | Donors · Donations · Expense Funds · Committee · Announcements | No **Announcements** sub-module. Imam and muazzin pay (M48.03), public accounts (M48.06) and mosque assets (M48.07) have no label. |
| M49 | সমিতি ও সমবায় | M49.01–M49.06 (6) | Members · Contributions · Dues · Meetings · Fund Reports | Plan name is সমিতি ও সমবায়. Loans (M49.03, off until the legal check) and profit sharing (M49.05) have no label. |
| M50 | Apartment Owners' Association | M50.01–M50.06 (6) | Units · Owners · Service Charges · Maintenance · Collections | Reserve fund (M50.04), notices (M50.05) and the gate and visitor book (M50.06) have no label. |
| M51 | Club, NGO ও Trust | M51.01–M51.05 (5) | Members/Beneficiaries · Donations · Programs · Fund Accounting | **Beneficiaries** has no sub-module and would hold sensitive data. Annual report (M51.05) has no label. |
| M52 | Personal Finance | M52.01–M52.06 (6) | Income · Expenses · Personal Accounts · Budget · Net Worth | No **Net Worth** sub-module. Savings goals (M52.03) and money lent or borrowed (M52.04) have no label. |
| M53 | Family Budget | M53.01–M53.05 (5) | Family Members · Shared Budget · Expense Split · Reports | Matches the plan. |
| M54 | Mess Management | M54.01–M54.06 (6) | Members · Meal Entry · Bazar · Meal Rate · Monthly Settlement | Matches the plan. |
| M55 | Landlord ও বাড়িভাড়া | M55.01–M55.06 (6) | Properties · Units · Tenants · Rent Schedule · Collections | Plan name is Landlord ও বাড়িভাড়া. Utilities (M55.04), deposit refund (M55.05) and repairs (M55.06) have no label. |
| M56 | Personal Assistant | M56.01–M56.05 (5) | Tasks · Reminders · Documents · Personal Calendar | Matches the plan. |
| M57 | Poultry Farm | M57.01–M57.06 (6) | Flocks · Feed · Mortality · Vaccination · Egg/Bird Sales | Matches the plan. |
| M58 | Dairy Farm | M58.01–M58.06 (6) | Animals · Milk Production · Feed · Health · Milk Sales | Matches the plan. |
| M59 | Cattle Fattening (গরু মোটাতাজাকরণ) | M59.01–M59.05 (5) | Animal Batches · Purchase · Feed Cost · Weight · Sales | Matches the plan. |
| M60 | Feed ও Vet Medicine Shop | M60.01–M60.05 (5) | Batch/Expiry | **Stock**, **Purchase**, **POS** and **Returns** repeat M09, M11, M14 and M12, so they are dropped. Credit to farmers (M60.02), company dues (M60.03) and licence (M60.05) have no label. |
| M61 | Rice Mill ও Cold Storage | M61.01–M61.05 (5) | Intake · Processing/Storage · Lot Tracking · Charges · Dispatch | Loans against stored sacks (M61.04) have no label. |
| M62 | Clothing ও Tailoring | M62.01–M62.05 (5) | Variants/Sizes · Measurements · Tailoring Orders · Fittings · Delivery | Tailor wages (M62.04) have no label. |
| M63 | Mobile ও Electronics Shop | M63.01–M63.05 (5) | IMEI/Serial · Warranty · Repair Orders | **POS** and **Returns** repeat M14 and M12, so they are dropped. Used phones (M63.04) and instalment sales (M63.05) have no label. |
| M64 | Hardware ও Building Materials | M64.01–M64.05 (5) | Material Catalog · Units · Bulk Quotes · Delivery · Credit Sales | **Material Catalog** and **Units** repeat M09 and M04.03. Company price changes (M64.04) have no label. |
| M65 | Mobile Banking Agent | M65.01–M65.05 (5) | Float Ledger · Cash In/Out Records · Commissions · Reconciliation | Flexiload and recharge (M65.04) and the low float alert (M65.05) have no label. The module only records; it never moves money. |
| M66 | Books ও Stationery | M66.01–M66.04 (4) | Titles/SKUs · School Orders | **Inventory** and **POS** repeat M09 and M14, so they are dropped. Season demand (M66.04) has no label. |
| M67 | Bakery ও মিষ্টির দোকান | M67.01–M67.05 (5) | Recipes · Production Batch · Shelf Life · Waste | **POS** repeats M14, so it is dropped. **Shelf Life** and **Waste** have no sub-module. Event orders (M67.03), outlet supply (M67.04) and artisan wages (M67.05) have no label. |
| M68 | Catering, Decorator ও Community Center | M68.01–M68.06 (6) | Event Booking · Menu/Package · Procurement · Staff · Event Billing | Matches the plan. |
| M69 | Hotel, Guest House ও Resort | M69.01–M69.06 (6) | Rooms · Reservations · Check-in/out · Guest Billing · Housekeeping | No **Housekeeping** sub-module. Online agent commission (M69.05) has no label. |
| M70 | Small Factory (ছোট কারখানা) | M70.01–M70.05 (5) | BOM · Production Orders · Raw Materials · Finished Goods · Costing | Labour attendance (M70.03) and buyer orders (M70.05) have no label. |
| M71 | Furniture Workshop | M71.01–M71.04 (4) | Design/Quote · Work Orders · Material Cutting · Delivery · Installments | Matches the plan. |
| M72 | Brick Kiln (ইটভাটা) | M72.01–M72.05 (5) | Production Lots · Fuel/Labor · Stock · Dispatch · Costing | Environment clearance (M72.05) has no label. |
| M73 | School ও Madrasa | M73.01–M73.06 (6) | Students · Classes · Fee Setup · Fee Collection · Attendance | **Attendance** has no sub-module in M73 (it is in M74). Guardian SMS (M73.03) and teacher pay (M73.04) have no label. |
| M74 | Coaching Center | M74.01–M74.05 (5) | Batches · Students · Class Schedule · Fees · Attendance | Matches the plan. |
| M75 | Private Tutor | M75.01–M75.04 (4) | Students · Sessions · Monthly Fees · Payment Tracking | Matches the plan. |
| M76 | Doctor Chamber | M76.01–M76.04 (4) | Appointments · Patient Queue · Visit Billing · Follow-up | Matches the plan. |
| M77 | Diagnostic Center | M77.01–M77.05 (5) | Tests · Sample Collection · Lab Workflow · Reports · Billing | No **Sample Collection** or **Lab Workflow** sub-module. Referring doctors (M77.03) and reagent stock (M77.04) have no label. |
| M78 | Vet Clinic | M78.01–M78.04 (4) | Animal Patients · Visits · Vaccination · Medicines · Billing | Matches the plan. |
| M79 | HR ও Payroll | M79.01–M79.11 (11) | Employees · Attendance · Leave · Salary Structure · Payroll · Advances & Loans · Payslips · Bonus · Staff Dues | Added 13 December 2026, not in the review draft. Optional for any business with staff. Salary, NID and attendance are personal data: only the owner and roles with an HR permission see them, and staff see only their own payslip. **Bonus** covers festival bonus (M79.08). Tax, provident fund and final settlement (M79.10, M79.11) come later in R4. |
| M80 | ব্যক্তিগত বিজ্ঞাপন (Classifieds) | M80.01–M80.18 (18) | Post an Ad · My Ads · Saved Searches · Ad Settings (admin) | Added 13 December 2026, not in the review draft; labels are proposed. For anyone, with or without a business; a business can post items it does not stock. Same category list as the shop (M04.02) and one shared search (M16.02). All ad fees start off. See Plan/07. |
| M81 | সেবা বুকিং (Home Service) | M81.01–M81.16 (16) | Services · My Prices · Bookings · Quotes · Earnings · Service Settings (admin) | Added 13 December 2026, not in the review draft; labels are proposed. Providers set their own prices and buyers pick the provider. Turned on at signup for the Repair & home service type; other types can add it. A booking opens a job card (M41). See Plan/08. |
| M82 | Restaurant ও খাবারের হোটেল | M82.01–M82.05 (5) | Menu · Tables & Orders · Kitchen Slips · Recipes · Daily Market & Waste · Day Close | Added 13 December 2026, not in the review draft; labels are proposed. Billing and payment use M14 POS; VAT (yes or no, and the percent) and the service charge (fixed amount or percent, value typed by the owner) are the owner's settings per business (owner, 13 December 2026); recipes take raw material out of M09 stock. |
| M83 | ফার্মেসি (ঔষধের দোকান) | M83.01–M83.05 (5) | Medicines · Generic Search · Batch & Expiry · Company Dues · Licences | Added 13 December 2026, not in the review draft; labels are proposed. Selling is in M14 POS with a small thermal receipt. No prescription or controlled-drug register (owner, 13 December 2026). |
| M84 | Garage ও Workshop | M84.01–M84.05 (5) | Customer Vehicles · Job Cards · Parts & Labour Bill · Mechanics · Service Reminders | Added 13 December 2026, not in the review draft; labels are proposed. A job card is an M41 operation. Mechanic commission type is the owner's setting per business: fixed amount or percent, with the value typed in, e.g. 5, 10 or 15% (owner, 13 December 2026). |
| M85 | মাছ চাষ ও হ্যাচারি | M85.01–M85.06 (6) | Ponds · Culture Cycles · Feed & Treatment · Harvest & Sales · Hatchery · Cycle Profit | Added 13 December 2026, not in the review draft; labels are proposed. Ponds are M05 plots. |

## 4. Menu rendering and feature activation rules

| Rule | Expected behaviour |
|---|---|
| Tenant scope | Every business has its own set of enabled modules. Switching business rebuilds the menu. |
| Business preset | A preset is a starting recommendation, not a fixed limit. |
| Module hierarchy | Module → sub-module → menu item → named route or action → permission key. |
| Turn on | Check the plan entitlement, that the module is released, its dependencies and the owner's permission. Then set it up and show its menus. |
| Turn off | Block new writes; keep the data and read-only history where the law or the accounts need it. |
| Permission | An enabled module does not give a staff member access. Each action needs a role permission. |
| Billing | Platform admin turns the whole fee system on or off (M32.09; off during the R1 pilot). When on, each business pays its own monthly base fee after a trial (default 1 month, once per business), and admin decides which business types, plans and modules carry a fee (M32.11). Core modules and the admin's free list cost nothing. A paid module needs an entitlement; turning it on shows the price and asks first, and never charges silently. After an unpaid trial or month: grace period, then view and export only; data is never deleted. |
| Data integrity | Turning a feature off never deletes or reverses stock, invoices or ledger entries. |
| Cross-business | One person can own many businesses (for example a farm and a CNG). Each has its own preset, toggles, data and permissions. |
| Party linking | Registered and name-only parties use the same ledger. Linking needs consent and does not change balances. |
| Future verticals | A new business type should reuse modules first. Add a vertical module only for a truly different workflow. |
| Unreleased modules | R4 verticals stay hidden until they are built. Never show a feature as working before it is. |

## 5. One POS for every business

The review draft listed both M14 Shop / POS and a POS menu inside M60 Feed / Vet, M63 Mobile, M66 Books and M67 Bakery. This file picks one approach: **M14 is the only POS.** A vertical adds its own fields and screens to M14 (for example IMEI on the bill line in M63, or lot and expiry in M60), and it does not get a second POS, stock, purchase or returns menu. This matches the module plan: M60 and M63 depend on M14 and have no POS sub-module of their own. Salon (M42), Laundry (M43), Hotel (M69) and Vet Clinic (M78) bill through M14 too, which is why their presets now include M14 and M12.

## 6. Marketplace dependencies (M15–M21)

- **M16 Storefront does depend on M15 Seller Center** in the module plan (M16 needs M03, M04 and M15), so the review draft's note was right.
- The module plan had a loop: M15 needed M17 and M18, M17 needs M16, and M16 needs M15. So turning on any one of M15–M19 or M21 turned on all of M15–M19, plus M34 for the seller's licence.
- **D2 (decided 13 December 2026):** the loop is broken. M16 Storefront → M15 Seller Center stays one-way. The links M15 → M17 Cart and M15 → M18 Payment are now optional, so turning on Storefront brings only Seller Center and Documents (M34, for the licence), and a shop can open a simple catalog first. Cart and checkout (M17) still need M16, and payment (M18) still needs M17 and M19.
- Live online payment (M18) waits on the payment licence question (G1 in the audit). Until then, only cash on delivery can be offered.

## 7. Proposed tables

| Table | Key columns and purpose |
|---|---|
| `business_types` | id, code, name, status |
| `modules` | id, code (M01…), name, layer, is_system, status |
| `submodules` | id, module_id, code (M01.01…), name, status |
| `feature_menus` | id, submodule_id, parent_id, label, route_name, icon, sort_order, permission_key |
| `business_type_module_presets` | business_type_id, module_id, recommended, default_enabled |
| `module_dependencies` | module_id, requires_module_id, dependency_type (hard or soft, see D1) |
| `business_modules` | business_id, module_id, enabled, enabled_at, enabled_by |
| `business_feature_overrides` | business_id, submodule_id, enabled (for sub-module toggles) |
| `role_permissions` | business role × permission key |
| `billing_settings` | fee_system_enabled, enabled_at, default_trial_days (30), grace_days (7), invoice_mode (per_owner default, or per_business), currency |
| `plans` | id, code, name, base_monthly_price, status |
| `subscription_entitlements` | plan × module or sub-module: included or paid add-on, add-on price, limits |
| `price_rules` | id, business_type_id (null = all), plan_id (null = all), module_id (null = base fee), monthly_price, trial_days, valid_from, valid_to, priority |
| `free_modules` | module_id, reason (core modules are always free; admin adds others) |
| `business_subscriptions` | business_id, owner_id, plan_id, status (trial, active, grace, limited, cancelled), trial_started_at, trial_ends_at, trial_used, current_period_start, current_period_end, grace_ends_at |
| `multi_business_discounts` | min_businesses, discount_percent, active |
| `platform_invoices`, `platform_invoice_lines` | invoice: owner_id, business_id (null when combined), period, total, VAT, status; line: business_id, module_id or base fee, amount, discount |
| `feature_activation_audit` | business_id, module_id, actor, old_state, new_state, timestamp |

These belong to M31 (module registry, presets, per-business toggles and server checks) and M32 (entitlements). Check them against the ERD before building.

**Design note:** keep a manifest or registry with stable keys and named routes. Render the Blade sidebar on the server, with Alpine.js only for small interactions. Always enforce activation and permission in middleware, policies and services, not only by hiding menu items. The Flutter app gets the same menu from the server (M31.05).

## 8. Differences from the review draft and the module plan

- **Module names:** the review draft shortens or renames some modules. The plan names are used in section 3: M10 Party: Supplier, Customer ও অন্যান্য (draft: Party Management), M30 গবাদি পশু ও মাছ চাষ (Livestock & Fish), M31 Module Registry, Business Type & Field Definition (Module Registry & Fields), M41 Operation, Activity ও Schedule (Operation & Schedule), M49 সমিতি ও সমবায় (Association & Cooperative), M55 Landlord ও বাড়িভাড়া (Landlord & Rent).
- **Presets in the module plan's own table** used to differ (its Supplier type turned on M14 and M15 at signup, and its Farm type offered M15 but not M27–M30). On 13 December 2026 that table was replaced with the 41 presets in section 2, so the two now match. The same day the owner added a 42nd type, Repair & home service, to both tables. Later that day the owner added four more types (Restaurant, Pharmacy, Garage, Fish farm and hatchery, M82–M85), so both tables now have 46.
- **Menu labels with no sub-module:** Public ID, Branches, Address Book, Purchase Orders, Sales Hold, Product Visibility, Promotion Reports, Price Trends, BOQ, Work Progress, Milestones, Timesheets, Announcements, Beneficiaries, Net Worth, Shelf Life, Waste, Housekeeping, Sample Collection and Lab Workflow, plus every M40 label. Either add sub-modules for them or drop the labels.
- **Sub-modules with no menu label:** listed per module in section 3. The ones that matter most are legal: seller verification and licence (M15.01, M15.02), licences in M60.05 and M72.05, and loans in M49.03 (off until the legal check).
- **Email:** the plan sends SMS and push only, so the M22 label is SMS Templates.
- **Custom fields:** listed as a menu in M31, but off for the MVP (decision ঘ১০).
- **Offline:** M25 is for the Flutter app. The Blade web panel works online only.
- **Rahim example (section 9):** with the old loop, turning on Storefront also turned on M17–M19. After D2 it brings only M15 and M34.

## 9. Example: turning on a feature later

Rahim registers and creates a retail shop. He accepts M09 Inventory, M11 Purchase, M12 Sales and M14 POS, and skips Seller Center and Storefront. His sidebar shows Dashboard, Customers and Suppliers, Inventory, Purchases, Sales and POS, Dues, Accounting, Reports and Settings.

Two months later he turns on Storefront. The system checks M16's dependencies and shows him what else comes with it: M15 Seller Center and M34 Documents (for his trade licence). Cart, payment and delivery stay off until he chooses online orders. It checks his plan, asks for an upgrade if one is needed, and then adds the new menus. His earlier sales and dues stay as they were.

## 10. Review checklist

- [ ] Confirm the business type labels, and which types need their own preset instead of one general type.
- [ ] Confirm which modules are on at signup and which are optional (section 2).
- [x] D1: M13 → M09, M41 → M33 and M34 → M33 are optional (decided 13 December 2026).
- [x] D2: loop broken; M15 → M17 and M15 → M18 are optional (decided 13 December 2026).
- [ ] Decide whether toggles are per module only or also per sub-module (recommended: both, with dependency checks).
- [ ] Have a lawyer or HR expert check M79's default leave, festival bonus and final settlement rules against the Bangladesh Labour Act.
- [ ] Have a VAT consultant check M13.18's VAT rates, exemptions and Mushak form formats against current NBR rules before it is built (Plan G9).
- [ ] Have a scholar review M13.19's Zakat calculation method before it is built (Plan G10).
- [x] Pick the SMS provider: Bulk SMS BD (decided 13 December 2026).
- [ ] Check SMS gateway and masking rules (BTRC, Bulk SMS BD's price and terms, Bangla SMS part counting) before SMS packs go on sale (Plan G11).
- [ ] Confirm sidebar names and the permission for each menu action.
- [ ] Add sub-modules for the labels in section 8, or drop those labels.
- [ ] Keep R4 verticals hidden until they are built.
- [x] Billing model: a fee per business with a default 1-month trial, a global on/off switch and dynamic prices by business type, plan and module (decided 13 December 2026).
- [x] Set the starting prices, grace days and multi-business discount steps (Plan question 15, decided 13 December 2026: base fee ৳0 / ৳199 / ৳399 / ৳799 per business per month, 7 grace days, 10% off the 2nd business and 20% off the 3rd and later; all admin-changeable).
- [x] Who can sell on the marketplace (Plan question 16, decided 13 December 2026): anyone; all legal products; restricted categories stay off until licensed. Seller Center is now an optional add-on for every business type that keeps stock (16 types; added for Farm, Poultry, Dairy, Cattle Fattening, Rice Mill, Bakery, Small Factory, Furniture and Brick Kiln; 20 with the four types added later the same day).
- [ ] Set the marketplace commission rate and decide whether it is on top of the monthly fee (Plan question 1).
- [ ] Check the regulated verticals (health, pharmacy, MFS agent, travel and Hajj, cooperatives, marketplace payments) with a lawyer before production.
- [x] Replace the Vue and Inertia references in the plan with the Laravel + Blade decision (done 13 December 2026).
