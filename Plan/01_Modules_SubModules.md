# হিসাবডালি (HisabDali) — Module ও Sub-module

Version 4 · Draft · 9 December 2026 · আগের version: Module v3 (পুরনো version, repo-তে নেই) · সাথের document: [Project Plan v4](02_Project_Plan_v4.md), [Audit report](00_Audit_Report.md), [ClickUp tasks (v3)](03_ClickUp_Tasks.csv)

- **Layer:** Core = সব SME-র জন্য · Commerce = দোকান ও marketplace · AI = সব business-এর জন্য · কৃষি / Transport / সেবা / সমিতি / ব্যক্তিগত / দোকান / খাবার / উৎপাদন / শিক্ষা / স্বাস্থ্য = vertical pack
- **R1** = SME Core, কৃষি ও AI entry · **R2** = Commerce ও Billing · **R3** = Transport · **R4** = পরে
- **MS0–MS11** = milestone (বিস্তারিত Project Plan-এ)
- **নির্ভরতা** = module-টি সম্পূর্ণ করতে যে module লাগে। "ঐচ্ছিক" লেখা module চালু থাকলে একসাথে কাজ করে, কিন্তু চালু করতে লাগে না, আর নিজে থেকে চালুও হয় না (সিদ্ধান্ত, 13 December 2026; [matrix](06_Business_Module_Menu_Matrix.md))
- **v4** column: খালি = v3-এর মতোই। Module ID বদলানো হয়নি, তাই ClickUp task-এর module field ঠিক থাকবে।
- মোট 85 module, 530 sub-module (v3-এর তুলনায় 11টি module ও 68টি sub-module নতুন, 26টি বদলানো, 1টি সরানো; v4.1-এ নতুন ৩৭টি business type-এর জন্য M42–M78: 37টি module ও 197টি sub-module যোগ, সব R4; 13 December 2026-এ সব business-এর জন্য M79 HR ও Payroll: ১১টি sub-module; নিয়মিত খরচ ও বিলের জন্য M13.13 ও M13.14; v4.3-এ প্রতিদিনের ছোট কাজের জন্য ১৪টি: M10.05/06, M12.05–09, M13.15–20, M26.10; তারপর SMS balance-এর জন্য M22.07, M24.12, M32.08, আর M22.06 ও M32.04 R2 থেকে R1-এ; business প্রতি fee ও trial-এর জন্য M32.09–13; v4.4-এ e-commerce-এ সহজ listing-এর জন্য M15.09–12; এলাকা, যানবাহন আর delivery-র নিয়মের জন্য M15.13–14, M16.06, M19.08–09; 13 December 2026-এ ব্যক্তিগত বিজ্ঞাপনের জন্য M80: ১৮টি sub-module; সেবা বুকিংয়ের জন্য M81: ১৬টি sub-module; একই দিনে আরও ৪টা business type-এর জন্য M82 রেস্টুরেন্ট (৫), M83 ফার্মেসি (৫), M84 Garage (৫), M85 মাছ চাষ ও হ্যাচারি (৬): ২১টি sub-module, সব R4; ঠিকানা একবার নিয়ে সব জায়গায় বসানোর জন্য M03.10 (R1))
- v4-এর নতুন অংশ (Core-এর generic module, data model, Billing, AI layer, Transport pack) পুরোটাই প্রস্তাব
- Data model: ১২টা সার্বজনীন table সব vertical ব্যবহার করবে, type-ভিত্তিক তথ্য থাকবে JSONB-এ ([Plan §৭](02_Project_Plan_v4.md), [Architecture page](architecture/index.html#data))। নিচে "সার্বজনীন table ও মালিক module" দেখুন।

## সারাংশ

| ID | Module | Layer | Release | Milestone | নির্ভরতা |
|---|---|---|---|---|---|
| M01 | Account & Authentication | Core | R1 | MS1, MS4 | M22 |
| M02 | Business & Permission | Core | R1 | MS1 | M01, M31 |
| M03 | Location | Core | R1 | MS1 | — |
| M04 | Master Data | Core | R1 | MS1 | M03 |
| M09 | Inventory | Core | R1, R2 | MS2, MS3, MS6 | M02, M04 |
| M10 | Party: Supplier, Customer ও অন্যান্য | Core | R1 | MS3 | M02, M03, M22, M32 |
| M11 | Purchase | Core | R1 | MS3 | M09, M10, M13 |
| M12 | Sales | Core | R1, R2 | MS3, MS5 | M09, M10, M13 |
| M13 | Accounting & Finance | Core | R1, R2, R3, R4 | MS1–MS5, MS7, MS10, পরে | M02, M04 (ঐচ্ছিক: M09, M33) |
| M22 | Notification | Core | R1, R2 | MS1, MS2, MS3, MS6, MS9 | — |
| M23 | Reports & Dashboard | Core | R1, R2, R3 | MS4, MS7, MS11 | M13, M31 |
| M24 | Admin Panel | Core | R1, R2 | MS1, MS3–MS8 | M01, M02 |
| M25 | Offline Sync | Core | R1 | MS1, MS2, MS3 | M01, M02, M31 |
| M26 | Security & Compliance | Core | R1, R2 | MS1, MS3, MS4, MS7, MS9 | M01, M02 |
| M31 | Module Registry, Business Type & Field Definition | Core | R1 | MS1, MS2 | M02 |
| M32 | Subscription & Billing | Core | R1, R2 | MS3, MS4, MS5, MS7 | M13, M22, M31 |
| M33 | Asset Register | Core | R1, R3, R4 | MS2, MS3, MS10, পরে | M02, M13, M31 |
| M34 | Documents & Expiry | Core | R1, R2 | MS2, MS5 | M02, M22 (ঐচ্ছিক: M33) |
| M35 | QR ও Public Page | Core | R2, R3 | MS9, MS11 | M09, M33, M34 |
| M41 | Operation, Activity ও Schedule | Core | R1 | MS2 | M02, M13, M22, M31 (ঐচ্ছিক: M33) |
| M79 | HR ও Payroll | Core | R2, R4 | MS9, পরে | M02, M10, M13, M22 (ঐচ্ছিক: M41) |
| M36 | AI Assistant | AI | R1, R2, R3 | MS4–MS7, MS11 | M02, M13, M31 |
| M14 | Shop / POS | Commerce | R2 | MS5 | M09, M12, M13 |
| M80 | ব্যক্তিগত বিজ্ঞাপন (Classifieds) | Commerce | R2, R3, R4 | MS9, MS10, MS11, পরে | M02, M03, M22, M26 (ঐচ্ছিক: M18, M32, M36) |
| M81 | সেবা বুকিং (Home Service) | Commerce | R3, R4 | MS10, MS11, পরে | M02, M03, M10, M22, M41 (ঐচ্ছিক: M09, M13, M18, M32, M80) |
| M15 | Seller Center | Commerce | R2 | MS5, MS6, MS7, MS9 | M02, M03, M09, M34 (ঐচ্ছিক: M17, M18) |
| M16 | Storefront & Catalog | Commerce | R2 | MS6, MS9 | M03, M04, M15 |
| M17 | Cart, Checkout & Order | Commerce | R2 | MS6 | M03, M09, M16 |
| M18 | Payment & Settlement | Commerce | R2 | MS6, MS7, MS8 | M13, M17, M19 |
| M19 | Delivery | Commerce | R2 | MS6, MS8 | M03, M17 |
| M20 | Review, Support & Dispute | Commerce | R2 | MS6, MS7, MS9 | M01, M17 |
| M21 | Promotion | Commerce | R2 | MS9 | M16, M17 |
| M05 | Farm & Land | কৃষি | R1 | MS2 | M02, M03, M04, M33 |
| M06 | Crop Cycle & Activity | কৃষি | R1 | MS2, MS3 | M04, M05, M09, M41 |
| M07 | Labor & Machinery | কৃষি | R1 | MS2, MS3 | M05, M06, M13, M33 |
| M08 | Harvest | কৃষি | R1 | MS2, MS3 | M06, M09, M13 |
| M27 | AI কৃষি পরামর্শ | কৃষি | R4 | পরে | M04, M06, M36 |
| M28 | আবহাওয়া ও Crop Alert | কৃষি | R4 | পরে | M03, M06, M22 |
| M29 | বাজার দর / হাট দর | কৃষি | R4 | পরে | M03, M04 |
| M30 | গবাদি পশু ও মাছ চাষ | কৃষি | R4 | পরে | M05 |
| M37 | Vehicle & Driver | Transport | R3 | MS10, MS11 | M10, M33, M34, M41 |
| M38 | Daily Collection (জমা ও আদায়) | Transport | R3 | MS10, MS11 | M13, M22, M37, M41 |
| M39 | Rent ও Trip | Transport | R3 | MS11 | M10, M13, M37, M41 |
| M40 | Fleet Add-on | Transport | R4 | পরে | M37, M38 |
| M42 | Salon ও Beauty Parlour | সেবা | R4 | পরে | M10, M13, M14, M22, M41 |
| M43 | Laundry ও Dry Cleaning | সেবা | R4 | পরে | M10, M13, M14, M22, M41 |
| M44 | Travel Agency, হজ্জ ও ওমরাহ | সেবা | R4 | পরে | M10, M13, M22, M34, M41 |
| M45 | Construction Contractor (ঠিকাদার) | সেবা | R4 | পরে | M09, M10, M13, M33, M41 |
| M46 | Printing Press | সেবা | R4 | পরে | M09, M10, M13, M41 |
| M47 | Freelancer ও IT Agency | সেবা | R4 | পরে | M10, M13, M34, M41 |
| M48 | মসজিদ ব্যবস্থাপনা | সমিতি | R4 | পরে | M10, M13, M22, M33, M35, M41 |
| M49 | সমিতি ও সমবায় | সমিতি | R4 | পরে | M10, M13, M22, M41 |
| M50 | Apartment Owners' Association | সমিতি | R4 | পরে | M10, M13, M22, M33, M41 |
| M51 | Club, NGO ও Trust | সমিতি | R4 | পরে | M10, M13, M22, M41 |
| M52 | Personal Finance | ব্যক্তিগত | R4 | পরে | M10, M13, M22, M41 |
| M53 | Family Budget | ব্যক্তিগত | R4 | পরে | M13, M22, M41, M52 |
| M54 | Mess Management | ব্যক্তিগত | R4 | পরে | M10, M13, M22, M41 |
| M55 | Landlord ও বাড়িভাড়া | ব্যক্তিগত | R4 | পরে | M10, M13, M22, M33, M34, M41 |
| M56 | Personal Assistant | ব্যক্তিগত | R4 | পরে | M22, M34, M36, M41 |
| M57 | Poultry Farm | কৃষি | R4 | পরে | M05, M09, M13, M22, M41 |
| M58 | Dairy Farm | কৃষি | R4 | পরে | M05, M09, M10, M13, M33, M41 |
| M59 | Cattle Fattening (গরু মোটাতাজাকরণ) | কৃষি | R4 | পরে | M09, M10, M13, M33, M41 |
| M60 | Feed ও Vet Medicine Shop | কৃষি | R4 | পরে | M09, M10, M11, M12, M14, M34 |
| M61 | Rice Mill ও Cold Storage | কৃষি | R4 | পরে | M09, M10, M13, M34, M41 |
| M62 | Clothing ও Tailoring | দোকান | R4 | পরে | M09, M10, M14, M22, M41 |
| M63 | Mobile ও Electronics Shop | দোকান | R4 | পরে | M09, M10, M14, M34, M41 |
| M64 | Hardware ও Building Materials | দোকান | R4 | পরে | M09, M10, M11, M12, M14 |
| M65 | Mobile Banking Agent | দোকান | R4 | পরে | M13, M22, M41 |
| M66 | Books ও Stationery | দোকান | R4 | পরে | M09, M10, M14 |
| M67 | Bakery ও মিষ্টির দোকান | খাবার | R4 | পরে | M09, M10, M14, M41 |
| M68 | Catering, Decorator ও Community Center | খাবার | R4 | পরে | M09, M10, M13, M33, M41 |
| M69 | Hotel, Guest House ও Resort | খাবার | R4 | পরে | M10, M13, M14, M33, M41 |
| M70 | Small Factory (ছোট কারখানা) | উৎপাদন | R4 | পরে | M09, M10, M11, M12, M13, M41 |
| M71 | Furniture Workshop | উৎপাদন | R4 | পরে | M09, M10, M14, M41 |
| M72 | Brick Kiln (ইটভাটা) | উৎপাদন | R4 | পরে | M09, M10, M13, M34, M41 |
| M73 | School ও Madrasa | শিক্ষা | R4 | পরে | M10, M13, M22, M41 |
| M74 | Coaching Center | শিক্ষা | R4 | পরে | M10, M13, M22, M41 |
| M75 | Private Tutor | শিক্ষা | R4 | পরে | M10, M13, M22, M41 |
| M76 | Doctor Chamber | স্বাস্থ্য | R4 | পরে | M10, M13, M22, M41 |
| M77 | Diagnostic Center | স্বাস্থ্য | R4 | পরে | M09, M10, M13, M22, M41 |
| M78 | Vet Clinic | স্বাস্থ্য | R4 | পরে | M09, M10, M14, M41 |
| M82 | Restaurant ও খাবারের হোটেল | খাবার | R4 | পরে | M09, M10, M12, M14, M41 |
| M83 | ফার্মেসি (ঔষধের দোকান) | দোকান | R4 | পরে | M09, M10, M11, M12, M14, M34 |
| M84 | Garage ও Workshop | সেবা | R4 | পরে | M09, M10, M12, M34, M41 |
| M85 | মাছ চাষ ও হ্যাচারি | কৃষি | R4 | পরে | M05, M09, M10, M13, M41 |

## Business type ও default module (প্রস্তাব)

Onboarding-এ user ব্যবসার ধরন বাছবে, আর সেই অনুযায়ী কিছু module আগে থেকেই চালু থাকবে। পরে Settings → Module থেকে চালু বা বন্ধ করা যাবে।

| Business type | নিজের module | Default চালু | ইচ্ছা করলে চালু | Release |
|---|---|---|---|---|
| কৃষি / Farm | M05, M06, M07, M08 | M09, M11, M12, M33, M41 | M14, M15, M27, M28, M29, M30, M34, M36, M79 | R1 |
| সাধারণ দোকান / Retail | — | M09, M11, M12, M14 | M15, M16, M17, M18, M19, M21, M33, M34, M36, M79 | R2 |
| Supplier / Wholesale | — | M09, M11, M12 | M14, M15, M16, M17, M18, M19, M34, M36, M79 | R2 |
| Transport (CNG, auto, rent-a-car, truck, bus) | M37, M38 | M33, M34, M41 | M09, M36, M39, M40, M79 | R3 |
| Salon / Beauty Parlour | M42 | M09, M12, M14, M41 | M33, M36, M79 | R4 |
| Laundry / Dry Cleaning | M43 | M09, M12, M14, M41 | M36, M79 | R4 |
| Travel Agency / Hajj / Umrah | M44 | M34, M41 | M36, M79 | R4 |
| Construction Contractor | M45 | M09, M33, M41 | M34, M36, M79 | R4 |
| Printing Press | M46 | M09, M41 | M14, M36, M79 | R4 |
| Freelancer / IT Agency | M47 | M34, M41 | M36, M79 | R4 |
| Garage ও Workshop (owner, 13 December 2026) | M84 | M09, M12, M34, M41 | M14, M15, M33, M36, M79 | R4 |
| Mosque | M48 | M09, M33, M34, M35, M41 | M36, M79 | R4 |
| Cooperative / Association | M49 | M41 | M33, M34, M36, M79 | R4 |
| Apartment Owners' Association | M50 | M33, M41 | M34, M36, M79 | R4 |
| Club / NGO / Trust | M51 | M41 | M33, M34, M36, M79 | R4 |
| Personal Finance | M52 | M41 | M33, M34, M36 | R4 |
| Family Budget | M53 | M41, M52 | M36 | R4 |
| Mess | M54 | M41 | M36 | R4 |
| Landlord / Property Rental | M55 | M33, M34, M41 | M36 | R4 |
| Personal Assistant | M56 | M34, M36, M41 | — | R4 |
| Poultry Farm | M57 | M05, M09, M33, M41 | M15, M36, M79 | R1 |
| Dairy Farm | M58 | M05, M09, M33, M41 | M15, M36, M79 | R1 |
| মাছ চাষ ও হ্যাচারি / Fish farm & hatchery (owner, 13 December 2026) | M85 | M05, M09, M41 | M15, M36, M79 | R4 |
| Cattle Fattening | M59 | M09, M33, M41 | M05, M15, M36, M79 | R4 |
| Feed / Vet Medicine Shop | M60 | M09, M11, M12, M14, M34 | M15, M36, M79 | R4 |
| Rice Mill / Cold Storage | M61 | M09, M34, M41 | M15, M36, M79 | R4 |
| Clothing / Tailoring | M62 | M09, M12, M14, M41 | M15, M34, M36, M79 | R4 |
| Mobile / Electronics | M63 | M09, M12, M14, M34, M41 | M15, M36, M79 | R4 |
| মেরামত ও হোম সার্ভিস / Repair & home service (owner, 13 December 2026) | — | M09, M12, M41, M81 | M14, M15, M33, M34, M36, M79 | R3 |
| Hardware / Building Materials | M64 | M09, M11, M12, M14 | M15, M36, M79 | R4 |
| Mobile Banking Agent | M65 | M41 | M36 | R4 |
| Books / Stationery | M66 | M09, M12, M14 | M15, M36, M79 | R4 |
| ফার্মেসি / Pharmacy (owner, 13 December 2026) | M83 | M09, M11, M12, M14, M34 | M15, M36, M79 | R4 |
| Bakery / Sweets | M67 | M09, M12, M14, M41 | M15, M36, M79 | R4 |
| Catering / Decorator / Community Center | M68 | M09, M33, M41 | M34, M36, M79 | R4 |
| Hotel / Guest House / Resort | M69 | M09, M12, M14, M33, M41 | M36, M79 | R4 |
| রেস্টুরেন্ট ও খাবারের হোটেল / Restaurant (owner, 13 December 2026) | M82 | M09, M12, M14, M41 | M15, M33, M34, M36, M79 | R4 |
| Small Factory | M70 | M09, M11, M12, M41 | M15, M33, M36, M79 | R4 |
| Furniture Workshop | M71 | M09, M12, M14, M41 | M15, M36, M79 | R4 |
| Brick Kiln | M72 | M09, M34, M41 | M15, M36, M79 | R4 |
| School / Madrasa | M73 | M41 | M36, M79 | R4 |
| Coaching Center | M74 | M41 | M36, M79 | R4 |
| Private Tutor | M75 | M41 | M36 | R4 |
| Doctor Chamber | M76 | M41 | M36, M79 | R4 |
| Diagnostic Center | M77 | M09, M41 | M36, M79 | R4 |
| Vet Clinic | M78 | M09, M12, M14, M41 | M36, M79 | R4 |

প্রতিটা preset-এ module-এর নির্ভরতা (ঐচ্ছিক বাদে) আগে থেকেই ধরা আছে। কারণ ও menu-র বিস্তারিত: [Business type × module × menu matrix](06_Business_Module_Menu_Matrix.md)।

- **মেরামত ও হোম সার্ভিস (owner-এর সিদ্ধান্ত, 13 December 2026):** AC, টিভি, ফ্রিজ, ইলেকট্রনিক্স, ইলেকট্রিক ও প্লাম্বিংয়ের দোকান আর একা technician-এর জন্য। নিজের module নেই; job card (M41), parts stock (M09), বিল (M12) আর সেবা বুকিং (M81) একসাথে চালু। দোকানে parts বিক্রি করলে POS (M14) চালু করা যায়। ধরনটা আর সেবা বুকিং দুটোই R3-এ একসাথে চালু হবে, আগে নয় (owner, 13 December 2026)।
- **আরও ৪টা ধরন (owner-এর সিদ্ধান্ত, 13 December 2026):** রেস্টুরেন্ট ও খাবারের হোটেল (M82), ফার্মেসি (M83), Garage ও Workshop (M84), মাছ চাষ ও হ্যাচারি (M85)। চারটাই R4, বাকি vertical-এর মতো। মোট ৪৬টি business type।
- **সবসময় চালু থাকবে, বন্ধ করা যাবে না:** M01–M04, M10, M13, M22–M26, M31, M32।
- **AI (M36):** pilot-এ নির্বাচিত business-এ চালু হবে (M24.10)। পরে যেকোনো business চালু করতে পারবে।
- **একই user-এর একাধিক business:** যেমন farm আর CNG। প্রতিটা business-এর type ও module আলাদা।

## সার্বজনীন table ও মালিক module (প্রস্তাব; ERD-তে চূড়ান্ত)

প্রতিটা সার্বজনীন table-এর একটাই মালিক module। অন্য module সেই table-এ সরাসরি লিখবে না, মালিক module-এর service দিয়ে লিখবে। Column আর JSONB-এর নিয়ম Plan §৭-এ আছে।

| Table | JSONB column | মালিক | কারা ব্যবহার করে (উদাহরণ) |
|---|---|---|---|
| `businesses` | `settings` | M02 | সবাই |
| `parties`, `party_roles` | `meta` | M10 | M07.01 শ্রমিক, M11, M12, M37.02 driver, M38, M39 |
| `assets` | `attributes` | M33 | M05.02 জমি, M07.04 যন্ত্র, M35, M37.01 গাড়ি |
| `items`, `stock_movements` | `attributes` | M04, M09 | M06.03, M08.02, M11, M12, M14, M37.05 |
| `operations` | `meta` | M41 | M06.01 crop cycle, M39 booking ও trip |
| `activities` | `data` | M41 | M06.02, M37.06 |
| `schedules` | `rule` | M41 | M06.04, M10.05, M13.10, M13.13, M13.15, M33.03, M34.02, M38.01 |
| `vouchers`, `voucher_lines` | `meta` | M13.12 | M11, M12 (quotation, order ও challan সহ), M14, M38.02, M39.03 |
| `ledger_entries`, `ledger_lines` | নেই | M13 | সবাই, শুধু M13.11 দিয়ে |
| `documents`, `attachments` | `data` / নেই | M34 | M05.04, M13.13 বিলের ছবি, M15.02, M37.04 |
| `entity_types`, `field_definitions` | `rules` | M31 | সবাই |
| `employees`, `attendance`, `leaves`, `payroll_runs`, `staff_advances` | `meta` | M79 | M07.02/03, M42.04, M48.03, M73.04 আর অন্য vertical-এর মজুরি |

অনলাইন listing-এর নিজস্ব table থাকবে (M15: `listings`, `listing_images`, `listing_variants`; প্রতিটা listing একটা বা একাধিক `items`-এর সাথে যুক্ত), যাতে basic `items` হালকা থাকে। Order, payment, settlement আর delivery-র নিজস্ব table থাকবে (M17–M19), কারণ এদের জটিল status আর আইনি audit লাগে। টাকার ঘটনা ঘটলে (যেমন delivery বা payment) এগুলো M13.12-এর voucher তৈরি করবে; ঠিক কোন ধাপে, তা হিসাবরক্ষকের সাথে ঠিক হবে।

## ক. SME Core

### M01 · Account & Authentication

মোবাইল নম্বর দিয়ে account ও login

- **Release:** R1
- **Actor:** সব user
- **নির্ভরতা:** M22 Notification

| ID | Sub-module | Release | Milestone | v4 |
|---|---|---|---|---|
| M01.01 | Mobile + OTP registration; জেলা ও উপজেলা (তালিকা থেকে) একবার নেওয়া (M03.10) | R1 | MS1 | নিয়ম যোগ |
| M01.02 | Login (password/PIN) ও account recovery | R1 | MS1 |  |
| M01.03 | Profile ও ঠিকানা; সেভ করা ঠিকানা (বাসা, দোকান…), একটা মূল ঠিকানা (M03.10) | R1 | MS1 | নিয়ম যোগ |
| M01.04 | Multi-role (Farmer, Shop, Supplier, Transport owner, Driver, Buyer, Delivery Agent) ও role switch | R1 | MS1 | নাম/পরিধি বদল |
| M01.05 | Device/session management ও account delete | R1 | MS1 |  |
| M01.06 | মোবাইল নম্বর পরিবর্তন ও পুনরায় বিক্রি হওয়া SIM থেকে account সুরক্ষা | R1 | MS1 |  |
| M01.07 | সাহায্য, tutorial ও feedback | R1 | MS4 |  |

**মূল নিয়ম:**

- Registration-এর সময়েই consent নেওয়া হবে।
- BTRC-র নিয়মে operator অব্যবহৃত নম্বর প্রায় ১২ মাস পরে অন্যকে দিতে পারে। তাই দীর্ঘদিন বন্ধ account শুধু OTP দিয়ে খুলবে না।
- Account delete in-app ও web link দুই জায়গা থেকেই করা যাবে। আইনত যে লেনদেন রাখতে হয়, সেগুলো পরিচয় সরিয়ে রাখা হবে।

### M02 · Business & Permission

যেকোনো ধরনের business, staff ও অনুমতি

- **Release:** R1
- **Actor:** সব business owner, Staff
- **নির্ভরতা:** M01 Account & Authentication, M31 Module Registry

| ID | Sub-module | Release | Milestone | v4 |
|---|---|---|---|---|
| M02.01 | Business profile (business type M31 থেকে); এক user-এর একাধিক business | R1 | MS1 | নাম/পরিধি বদল |
| M02.02 | Staff invite | R1 | MS1 |  |
| M02.03 | Role ও permission (module অনুযায়ী; permission-এর তালিকা module manifest থেকে) | R1 | MS1 | নিয়ম যোগ |
| M02.04 | Data isolation | R1 | MS1 |  |
| M02.05 | Audit log | R1 | MS1 |  |

**মূল নিয়ম (v4):**

- প্রতিটি business record-এ `business_id` থাকবে। প্রতিটা business-এর হিসাব আলাদা; একই user-এর combined summary শুধু দেখার জন্য।
- নতুন module যোগ হলে তার permission আপনা থেকেই role-এর তালিকায় আসবে। কাউকে দেওয়া হবে কিনা, তা owner ঠিক করবে।

### M03 · Location

বিভাগ থেকে গ্রাম পর্যন্ত এলাকা; সব ঠিকানা এর সাথে join

- **Release:** R1
- **Actor:** সব user, Platform admin
- **নির্ভরতা:** নেই

| ID | Sub-module | Release | Milestone | v4 |
|---|---|---|---|---|
| M03.01 | Division ও District | R1 | MS1 |  |
| M03.02 | Upazila / Thana / City Corporation | R1 | MS1 |  |
| M03.03 | Union / Pourashava ও Ward | R1 | MS1 |  |
| M03.04 | Village / Mahalla | R1 | MS1 |  |
| M03.05 | Data import (বাংলা/English নাম, geo code) | R1 | MS1 |  |
| M03.06 | Dependent dropdown ও search API | R1 | MS1 |  |
| M03.07 | নতুন গ্রাম প্রস্তাব → admin approve/merge | R1 | MS1 |  |
| M03.08 | GPS coordinate (optional) | R1 | MS1 |  |
| M03.09 | প্রশাসনিক পরিবর্তন: নতুন, স্থানান্তরিত ও একত্র করা এলাকা (version সহ) | R1 | MS1 |  |
| M03.10 | ঠিকানা একবার নেওয়া, সব জায়গায় বসানো: রেজিস্ট্রেশনে জেলা আর উপজেলা (তালিকা থেকে); ব্যবসা খোলা, নতুন গ্রাহক বা সরবরাহকারী, বিক্রেতার নিজ জেলা, সেবাদাতার এলাকা, বিজ্ঞাপন, checkout ও বুকিং আর খোঁজের filter-এ নিজে থেকে বসে, প্রতিটা জায়গায় "বদলান" বা "অন্য ঠিকানা"; সেভ করা ঠিকানা থেকে বাছাই; ঐচ্ছিক GPS বোতাম (M03.08); অন্যরা শুধু জেলা ও উপজেলা দেখে | R1 | MS1 | নতুন (owner, 13 December 2026) |

**মূল নিয়ম:**

- City corporation-এর ward আর থানার সীমানা একে অন্যকে ছেদ করতে পারে। তাই ward ও থানার link many-to-many।
- এলাকা বদলালেও পুরনো ঠিকানা ও report ভাঙবে না।
- **ঠিকানা একবার (owner-এর সিদ্ধান্ত, 13 December 2026):** রেজিস্ট্রেশনে জেলা আর উপজেলা একবার নেওয়া হবে, উপজেলা জেলার তালিকা থেকে বাছাই (হাতে লেখা নয়)। এরপর যেখানে এলাকা লাগে সেখানে এটা নিজে থেকে বসে, আর পাশে "বদলান" থাকে:
  - নতুন ব্যবসা: ব্যবসার এলাকা owner-এর ঠিকানা থেকে (M02.01, M31.02)।
  - নতুন গ্রাহক বা সরবরাহকারী: এলাকা শুরুতে ব্যবসার জেলা ও উপজেলা (M10.01)।
  - বিক্রেতার "নিজ জেলা" (M15.13, M19.08) আর সেবাদাতার কাজের এলাকা (M81.03) ব্যবসার ঠিকানা থেকে।
  - বিজ্ঞাপন দেওয়া (M80.02): জেলা ও উপজেলা ঠিকানা থেকে।
  - Checkout (M17.02) ও সেবা বুকিং (M81.04): সেভ করা ঠিকানা (বাসা, দোকান…) থেকে এক চাপে, অথবা "অন্য ঠিকানা"।
  - দোকান, বিজ্ঞাপন আর সেবার খোঁজ শুরুতে নিজের জেলায়; "সব জেলা" বাছলে সারা দেশ।
- মূল ব্যবস্থা dropdown, কারণ সবার ফোনে GPS ঠিক কাজ করে না। GPS শুধু ঐচ্ছিক বোতাম "এখানকার অবস্থান নিন"; অনুমতি চাওয়া হবে বোতাম চাপলে, app খোলার সময় নয় (M03.08)। GPS নিজে থেকে জেলা বা উপজেলা বদলায় না।
- গোপনীয়তা: বিজ্ঞাপন, দোকান আর সেবার পাতায় অন্যরা শুধু জেলা ও উপজেলা (আর বিজ্ঞাপনে নিজের লেখা এলাকা) দেখে। পুরো ঠিকানা আর GPS দেখে শুধু সেই অর্ডার বা বুকিংয়ের বিক্রেতা বা সেবাদাতা।

### M04 · Master Data

পণ্য, unit, category ও খাত; vertical অনুযায়ী আলাদা set

- **Release:** R1
- **Actor:** Platform admin (ব্যবস্থাপনা), সব user (ব্যবহার)
- **নির্ভরতা:** M03 Location

| ID | Sub-module | Release | Milestone | v4 |
|---|---|---|---|---|
| M04.01 | Crop, variety, season (কৃষি vertical-এর set) | R1 | MS1 | নাম/পরিধি বদল |
| M04.02 | Product category ও product master (সব vertical-এর; কৃষি category একটি set); দোকান, বিজ্ঞাপন (M80) আর সেবা (M81) এই একই category তালিকা ব্যবহার করে, প্রতিটা category কোন অংশে চলবে admin ঠিক করে | R1 | MS1 | নিয়ম যোগ |
| M04.03 | Unit ও conversion (কেজি, মণ, বস্তা, হালি, শতাংশ, কাঠা, বিঘা — এলাকাভেদে ভিন্ন) | R1 | MS1 |  |
| M04.04 | Activity type, income/expense category (business type অনুযায়ী default) | R1 | MS1 | নিয়ম যোগ |
| M04.05 | বাংলা input মান: Unicode normalize, বাংলা অঙ্ক, বাংলা মাস ও মৌসুম | R1 | MS1 |  |
| M04.06 | Business type অনুযায়ী chart of accounts, category ও unit-এর template | R1 | MS1 | নতুন |

**মূল নিয়ম (v4):**

- বালাইনাশক, বীজ ও সারের ক্ষেত্রে registration নম্বর, restricted চিহ্ন ও সরকারি সর্বোচ্চ দাম রাখা হবে।
- মণ default ৪০ কেজি, তবে বদলানো যাবে। বিক্রির কাগজে metric পরিমাণও থাকবে।
- নতুন vertical নিজের master set (category, খাত, unit) যোগ করবে। Core-এর table-এ কোনো vertical-এর জন্য আলাদা column যোগ হবে না।

### M09 · Inventory

সব business-এর একক stock; পরে online বিক্রির ভিত্তি

- **Release:** R1, R2
- **Actor:** Farmer, Shop owner, Supplier, Transport owner (parts), Staff
- **নির্ভরতা:** M02 Business & Permission, M04 Master Data

| ID | Sub-module | Release | Milestone | v4 |
|---|---|---|---|---|
| M09.01 | Warehouse/store, item, opening stock | R1 | MS2 |  |
| M09.02 | Stock movement: in, out, transfer, adjust, damage | R1 | MS2 |  |
| M09.03 | Batch/lot ও expiry | R1 | MS3 |  |
| M09.04 | Low-stock alert | R1 | MS3 |  |
| M09.05 | Online বরাদ্দ, reservation ও পথে থাকা stock | R2 | MS6 |  |

**মূল নিয়ম:**

- Server-এ সরাসরি entry দিয়ে stock ঋণাত্মক করা যাবে না।
- Offline-এ আসলেই ঘটে যাওয়া লেনদেন বাতিল হবে না; "ঘাটতি" চিহ্ন দিয়ে মেলাতে হবে।
- Transport-এর parts stock-ও এই module দিয়ে চলবে; আলাদা inventory বানানো হবে না।

### M10 · Party: Supplier, Customer ও অন্যান্য

যাদের সাথে লেনদেন হয় (customer, supplier, শ্রমিক, driver, জামিনদার), তাদের তালিকা ও বাকি খাতা

- **Release:** R1
- **Actor:** সব business owner, Staff
- **নির্ভরতা:** M02 Business & Permission, M03 Location, M22 Notification (SMS statement ও reminder), M32 Subscription & Billing (SMS balance)

| ID | Sub-module | Release | Milestone | v4 |
|---|---|---|---|---|
| M10.01 | Contact ও opening balance; এলাকা শুরুতে ব্যবসার জেলা ও উপজেলা (M03.10) | R1 | MS3 | নিয়ম যোগ |
| M10.02 | বাকি খাতা (party ledger) | R1 | MS3 |  |
| M10.03 | Platform account-এর সাথে link | R1 | MS3 |  |
| M10.04 | Party role: customer, supplier, শ্রমিক, driver, জামিনদার; একজনের একাধিক role | R1 | MS3 | নতুন |
| M10.05 | SMS statement ও বাকির reminder: কেনার পরে statement (party অনুযায়ী চালু বা বন্ধ, default চালু); business চাইলে নির্দিষ্ট দিনে বা বাকি পুরনো হলে আদায়ের reminder; মাস শেষের বাকির হিসাব SMS-এ বা link-এ; বাংলা template (M22.03); SMS যাবে শুধু business-এর কেনা SMS balance থাকলে (M32.08), না থাকলে app-এর ভেতরে reminder | R1 | MS3 | নতুন (v4.3) |
| M10.06 | বাকির সীমা (credit limit): party অনুযায়ী সর্বোচ্চ বাকি আর কত দিনে শোধ; সীমা পার হলে বিক্রি (M12, M14) ও order-এ সতর্কতা, অনুমতি থাকলে override; বাকির বয়স অনুযায়ী তালিকা (৩০, ৬০, ৯০ দিনের বেশি) | R1 | MS3 | নতুন (v4.3) |

**মূল নিয়ম (v4.3):**

- SMS statement ও reminder সিদ্ধান্ত ঘ৭ মেনে চলবে: business প্রতিটা party-র জন্য চালু বা বন্ধ করবে; কেনার পরে statement default চালু থাকবে, আদায়ের reminder যাবে business চাইলে। SMS যাবে M22.01 দিয়ে, আর প্রতিটা SMS business-এর SMS balance থেকে কাটবে (M22.06)। SMS reminder পেতে business-কে HisabDali থেকে SMS কিনতে হবে (M32.08; product owner-এর সিদ্ধান্ত, 13 December 2026)। Balance শূন্য হলে SMS যাবে না, কিন্তু app-এর ভেতরের reminder চলবে। Reminder-এর সময় চলবে M41.03-এর schedule engine-এ।
- বাকির সীমা পার হলে default-এ শুধু সতর্কতা দেখাবে; business চাইলে "বিক্রি আটকাও" setting দিতে পারবে। Override কে করল, তা log-এ থাকবে। Offline-এ device-এর শেষ sync-এর বাকি দিয়ে যাচাই হবে।

### M11 · Purchase

পণ্য ও উপকরণ কেনা

- **Release:** R1
- **Actor:** সব business owner, Staff
- **নির্ভরতা:** M09 Inventory, M10 Party, M13 Accounting & Finance

| ID | Sub-module | Release | Milestone | v4 |
|---|---|---|---|---|
| M11.01 | Purchase: cash / credit / আংশিক | R1 | MS3 |  |
| M11.02 | Supplier payment | R1 | MS3 |  |
| M11.03 | Purchase return | R1 | MS3 |  |
| M11.04 | Auto stock-in | R1 | MS3 |  |

### M12 · Sales

ফসল ও পণ্য বিক্রি (offline)

- **Release:** R1, R2
- **Actor:** সব business owner, Staff
- **নির্ভরতা:** M09 Inventory, M10 Party, M13 Accounting & Finance

| ID | Sub-module | Release | Milestone | v4 |
|---|---|---|---|---|
| M12.01 | ফসল ও পণ্য বিক্রি: cash / credit / আংশিক | R1 | MS3 |  |
| M12.02 | Collection | R1 | MS3 |  |
| M12.03 | Sales return | R1 | MS3 |  |
| M12.04 | Memo / PDF share | R1 | MS3 |  |
| M12.05 | ছাড় (discount): পণ্য অনুযায়ী বা পুরো bill-এ, শতাংশে বা টাকায়; role অনুযায়ী ছাড়ের সীমা; ছাড় ledger-এ আলাদা খাতে | R1 | MS3 | নতুন (v4.3) |
| M12.06 | দামের তালিকা (price list): খুচরা, পাইকারি, dealer বা বিশেষ দাম; customer বা customer group অনুযায়ী তালিকা; মেয়াদসহ দাম; বিক্রি ও POS-এ নিজে থেকে বসে (M14.03 এটাই ব্যবহার করে) | R2 | MS5 | নতুন (v4.3) |
| M12.07 | Quotation, estimate ও sales order: দামের প্রস্তাব, মেয়াদ, PDF বা SMS-এ পাঠানো; গ্রাহক রাজি হলে order, তারপর এক click-এ invoice; অগ্রিম নেওয়া; সব business-এর জন্য (M46.02, M64.05 এটাই ব্যবহার করে) | R2 | MS5 | নতুন (v4.3) |
| M12.08 | Print template ও letterhead: invoice, memo আর money receipt-এর format (A4, A5, 80mm thermal); logo, ঠিকানা, TIN ও BIN, header ও footer, সইয়ের জায়গা; বাংলা বা English; business নিজের template বাছবে | R2 | MS5 | নতুন (v4.3) |
| M12.09 | Delivery challan: invoice বা order থেকে দাম ছাড়া চালান; চালান নম্বর; আংশিক delivery; গ্রহণকারীর সই বা ছবি | R2 | MS5 | নতুন (v4.3) |

**মূল নিয়ম (v4.3):**

- Quotation, sales order আর challan M13.12-এর voucher type, কিন্তু quotation ও order ledger বা stock-এ post হয় না; invoice হলে তবেই post হয়।
- Stock কোনটা কমাবে, তা business setting: invoice আগে হলে invoice stock কমাবে, challan শুধু কাগজ; challan আগে হলে challan stock কমাবে, পরের invoice শুধু টাকার হিসাব। একই পণ্য দুবার কমবে না।
- ছাড় বিক্রির দাম থেকে বাদ যাবে আর ledger-এ "দেওয়া ছাড়" খাতে থাকবে। ছাড়ের পরে দাম কেনা দামের নিচে গেলে সতর্কতা দেখাবে।
- দাম বসার ক্রম: customer-এর বিশেষ দাম, তারপর তার group-এর তালিকা, তারপর পণ্যের সাধারণ দাম। হাতে দাম বদলাতে role-এর অনুমতি লাগবে।
- R1-এ memo SMS আর screen-এ থাকবে (ঘ১১)। বাংলা PDF ও printer-এর template (M12.08) আসবে R2-তে, বাংলা PDF-এর test পাস করার পরে।

### M13 · Accounting & Finance

সব vertical-এর জন্য একটাই ledger: আয়-ব্যয়, পাওনা-দেনা, লাভ-ক্ষতি

- **Release:** R1, R2, R3, R4
- **Actor:** সব business owner, Staff
- **নির্ভরতা:** M02 Business & Permission, M04 Master Data · ঐচ্ছিক: M09 Inventory (Inventory চালু থাকলে stock valuation-এর posting হবে; মসজিদ বা tutor-এর মতো business-এ Inventory লাগবে না), M33 Asset Register (চালু থাকলে যাকাতের হিসাবে সম্পদ সেখান থেকে আসবে)

| ID | Sub-module | Release | Milestone | v4 |
|---|---|---|---|---|
| M13.01 | Double-entry ledger (পেছনে চলবে, UI সহজ) | R1 | MS1 |  |
| M13.02 | Cash, bank, bKash, Nagad account ও দৈনিক cashbook | R1 | MS3 |  |
| M13.03 | আয়/খরচ (crop cycle, asset বা অন্য উৎসের সাথে link) | R1 | MS3 | নিয়ম যোগ |
| M13.04 | পাওনা/দেনা | R1 | MS3 |  |
| M13.05 | ঋণ / দাদন tracking | R1 | MS3 |  |
| M13.06 | Profit/Loss: business, asset, crop cycle ও shop অনুযায়ী আলাদা; personal combined view | R1 | MS3 | নাম/পরিধি বদল |
| M13.07 | Stock valuation ও ফসলের খরচ হিসাবের নিয়ম | R1 | MS2 |  |
| M13.08 | Opening balance ও এক account থেকে আরেক account-এ transfer (charge সহ) | R1 | MS3 |  |
| M13.09 | মালিকের টাকা তোলা/দেওয়া ও নিজের দুই business-এর মধ্যে লেনদেন | R1 | MS3 |  |
| M13.10 | কিস্তির schedule: asset কিস্তিতে কেনা, ঋণ পরিশোধ, আগাম reminder | R3 | MS10 | নতুন |
| M13.11 | Posting service: সব module একই পথে entry দেবে; source link ও dimension (party, asset, operation, branch) | R1 | MS1 | নতুন |
| M13.12 | সার্বজনীন voucher: বিক্রি, কেনা, POS bill, দৈনিক জমা, invoice একই table-এ type অনুযায়ী; type-ভিত্তিক তথ্য JSONB-এ | R1 | MS3 | নতুন |
| M13.13 | নিয়মিত খরচ ও বিল: template (দোকান বা অফিস ভাড়া, বিদ্যুৎ, গ্যাস, পানি, internet, mobile, service charge, অন্যান্য), খাত, পাওনাদার (M10 party), কত দিন পর পর (মাসিক, ত্রৈমাসিক, বার্ষিক বা নির্দিষ্ট দিন), অঙ্ক নির্দিষ্ট না পরিবর্তনশীল; নির্দিষ্ট দিনে খরচের draft বা দেনা নিজে থেকে তৈরি; শেষ তারিখের আগে reminder; "পরিশোধ হয়েছে" mark করলে cash, bank, bKash বা Nagad থেকে post; বিলের ছবি বা PDF যোগ | R1 | MS3 | নতুন (v4.2) |
| M13.14 | Utility meter reading: বিদ্যুৎ, গ্যাস বা পানির meter; আগের ও এখনকার reading, ব্যবহৃত unit, unit-এর দাম থেকে বিলের আনুমানিক অঙ্ক; prepaid meter-এর recharge; একাধিক meter বা sub-meter (দোকান, flat, room অনুযায়ী) | R1 | MS4 | নতুন (v4.2) |
| M13.15 | Cheque register ও post-dated cheque (PDC): পাওয়া ও দেওয়া cheque (ব্যাংক, নম্বর, তারিখ, party); জমার তারিখের আগে reminder; জমা, clear, bounce বা ফেরতের status; clear হলে তবেই bank-এ post, bounce হলে বাকি আবার ওঠে | R2 | MS5 | নতুন (v4.3) |
| M13.16 | Bank reconciliation: bank statement (CSV বা Excel) তোলা বা হাতে entry; ledger-এর সাথে মেলানো (নিজে থেকে প্রস্তাব, user confirm); bank charge ও সুদের entry; মিলেছে ও মেলেনি এমন তালিকা | R2 | MS7 | নতুন (v4.3) |
| M13.17 | Petty cash ও staff-এর হাতের cash: আলাদা petty cash account, নির্দিষ্ট অঙ্কে আবার ভরা; staff-কে খরচের অগ্রিম, রসিদ দিয়ে হিসাব মেলানো ও বাকি ফেরত; staff অনুযায়ী কার হাতে কত cash | R1 | MS3 | নতুন (v4.3) |
| M13.18 | VAT (মূসক): পণ্য বা সেবা অনুযায়ী VAT হার ও ধরন (সাধারণ, কম হার, অব্যাহতি); বিক্রি ও কেনার invoice-এ VAT; tax invoice (মূসক ৬.৩); কেনা ও বিক্রির register (মূসক ৬.১, ৬.২); মাসিক return-এর সারাংশ (মূসক ৯.১) ও export; business setting-এ VAT চালু বা বন্ধ | R2 | MS5 | নতুন (v4.3) |
| M13.19 | যাকাত হিসাব: বছরে একবার যাকাতযোগ্য সম্পদ (cash, bank, বিক্রির জন্য রাখা stock, পাওনা, সোনা-রূপা) থেকে দেনা বাদ, নিসাব যাচাই, ২.৫% হিসাব; ব্যক্তিগত ও business আলাদা; যাকাত দেওয়ার entry | R4 | পরে | নতুন (v4.3) |
| M13.20 | বছর শেষের হিসাব বন্ধ (year-end close): অর্থবছর (default জুলাই থেকে জুন) বন্ধের আগে check (খোলা draft, না-মেলা cash বা bank); আয়-ব্যয় থেকে লাভ বা ক্ষতি মূলধনে; পরের বছরের opening balance; বন্ধ বছরে entry বন্ধ; শুধু অনুমতিপ্রাপ্ত role log রেখে আবার খুলতে পারবে | R3 | MS10 | নতুন (v4.3) |

**মূল নিয়ম (v4):**

- Input কেনা হলে তা stock সম্পদ, খরচ নয়। ব্যবহার করলে crop cycle-এর খরচ হয়, আর বিক্রি করলে cost of goods sold।
- প্রস্তাবিত valuation পদ্ধতি weighted average; হিসাবরক্ষকের সাথে চূড়ান্ত হবে।
- বন্ধ করা হিসাব-সময়ে কোনো নতুন পরিবর্তন করা যাবে না। অর্থবছর জুলাই থেকে জুন ধরা যাবে।
- কোনো module নিজে ledger table-এ লিখবে না। সবাই M13.11 দিয়ে post করবে, আর প্রতিটা entry-তে তার উৎস (`source_type`, `source_id`) থাকবে।
- Ledger line-এ চারটা dimension column থাকবে: `party_id`, `asset_id`, `operation_id` (crop cycle, trip, booking, job card; M41) আর `branch_id`। টাকা আর dimension কখনো JSON-এ থাকবে না। কোনো vertical নতুন dimension চাইলে আগে দেখা হবে সেটা operation বা asset দিয়ে হয় কিনা। চূড়ান্ত গঠন ERD-তে ঠিক হবে।
- বিক্রি, কেনা, POS, জমা আর invoice-এর জন্য কোনো module নিজের voucher table বানাবে না; সবাই M13.12-এর voucher type ব্যবহার করবে।
- Transport-এর জমা, ছাড় ও আদায়-অযোগ্য পাওনার হিসাব Plan §৬-এ দেওয়া আছে; হিসাবরক্ষকের অনুমোদন লাগবে।
- **নিয়মিত খরচ (M13.13):** template-এর schedule চলবে M41.03-এর schedule engine-এ। এই engine (`schedules` table আর job) platform service হিসেবে সব business-এর জন্য চালু থাকে, M41-এর operation screen বন্ধ থাকলেও; তাই M13 আর M41-এর উপর নির্ভর করে না। নির্দিষ্ট অঙ্কের template-এ দেনা বা খরচের draft নিজে থেকে তৈরি হবে; পরিবর্তনশীল অঙ্কে (যেমন বিদ্যুৎ বিল) draft তৈরি হবে, user অঙ্ক বসিয়ে confirm করবে। কোনো খরচ user-এর confirm বা template-এর "নিজে post করো" setting ছাড়া post হবে না। একই মাসের draft দুবার তৈরি হবে না।
- খরচের entry-তে বিলের ছবি বা PDF M34-এর `attachments` table-এ থাকবে; শুধু attachment-এর জন্য M34 module চালু থাকতে হবে না। রসিদের ছবি থেকে draft M36.03 দিয়ে।
- বেতন নিয়মিত খরচ হলেও M13.13-এ নয়, M79-এ হবে।
- **Cheque (M13.15):** পাওয়া cheque clear না হওয়া পর্যন্ত party-র বাকি কমবে, কিন্তু টাকা থাকবে "হাতে থাকা cheque" account-এ, bank-এ নয়। Clear হলে bank-এ যাবে। Bounce হলে উল্টো entry হবে, বাকি আবার উঠবে, আর bank charge আলাদা খরচ হবে। দেওয়া cheque-এর জন্যও একই নিয়ম।
- **Bank reconciliation (M13.16):** মেলানো নিজে কিছু post করবে না; শুধু user confirm করা bank charge বা সুদ post হবে।
- **Petty cash (M13.17):** petty cash একটা আলাদা cash account (M13.02)। Staff-এর হাতের খরচের অগ্রিম সেই staff party-র (M10) কাছে পাওনা হিসেবে থাকবে, রসিদ দিলে খরচে যাবে। এটা M79.06-এর বেতনের অগ্রিম থেকে আলাদা।
- **VAT (M13.18):** VAT হার, অব্যাহতি, কম হার আর মূসক ফর্মের নাম ও format build-এর আগে NBR-এর বর্তমান নিয়ম (মূল্য সংযোজন কর ও সম্পূরক শুল্ক আইন ২০১২, বিধিমালা আর চলতি অর্থবছরের SRO) দেখে VAT পরামর্শক বা হিসাবরক্ষক যাচাই করবেন (Plan G9)। হার code-এ লেখা থাকবে না, table-এ থাকবে, যাতে বাজেটে হার বদলালে শুধু data বদলাতে হয়। HisabDali return জমা দেবে না; হিসাব আর export দেবে, জমা business নিজে দেবে। VAT-এ নিবন্ধিত নয় এমন business-এ VAT বন্ধ থাকবে।
- **যাকাত (M13.19):** হিসাবের পদ্ধতি (কোন সম্পদ ধরা হবে, নিসাব সোনা না রূপা দিয়ে, stock কেনা না বিক্রির দামে, পাওনা ও দেনা কীভাবে ধরা হবে, business ও ব্যক্তিগত কীভাবে আলাদা) build-এর আগে একজন আলেম বা ইসলামি অর্থনীতির বিশেষজ্ঞ যাচাই করবেন (Plan G10)। App ফতোয়া দেবে না; হিসাব প্রস্তাব হিসেবে দেখাবে, user প্রতিটা অঙ্ক বদলাতে পারবে। সোনা-রূপার দাম user বসাবে।
- **বছর শেষের হিসাব বন্ধ (M13.20):** উপরের "বন্ধ হিসাব-সময়ে পরিবর্তন নয়" নিয়ম এটা দিয়ে কার্যকর হবে। বন্ধ বছরে ভুল পাওয়া গেলে পরের বছরে সংশোধনী entry হবে। Offline device থেকে বন্ধ বছরের entry sync হলে বাতিল হবে না, আলাদা তালিকায় যাবে, যাতে owner ঠিক করতে পারে।

### M22 · Notification

SMS, push ও in-app বার্তা

- **Release:** R1, R2
- **Actor:** সব user, Platform admin
- **নির্ভরতা:** নেই

| ID | Sub-module | Release | Milestone | v4 |
|---|---|---|---|---|
| M22.01 | SMS ও OTP gateway (provider: Bulk SMS BD, সিদ্ধান্ত 13 December 2026) | R1 | MS1 | provider ঠিক (v4.3) |
| M22.02 | Push ও in-app notification | R1 | MS2 |  |
| M22.03 | বাংলা template ও preference | R1 | MS2 |  |
| M22.04 | Order ও payment notification | R2 | MS6 |  |
| M22.05 | এলাকাভিত্তিক বার্তা | R2 | MS9 |  |
| M22.06 | Business-এর পাঠানো SMS-এর log ও SMS balance থেকে কাটা: প্রতিটা SMS কত part (বাংলা বা Unicode আর লম্বা বার্তা একাধিক part), পাঠানোর আগে খরচ দেখানো, delivery status, ব্যর্থ হলে balance ফেরত | R1 | MS3 | release R2 → R1 (v4.3) |
| M22.07 | SMS balance দেখা, কম balance-এর সতর্কতা (সীমা business ঠিক করবে) আর balance শূন্য হলে SMS বন্ধ; তখন app-এর ভেতরের reminder ও notification চলবে | R1 | MS3 | নতুন (v4.3) |

**মূল নিয়ম (v4.3):**

- Balance কাটবে শুধু business-এর পাঠানো SMS-এ: party-কে statement, reminder, রসিদ আর vertical-এর SMS। Platform-এর নিজের SMS (OTP, account-এর বার্তা, platform-এর বিল) business-এর balance থেকে কাটবে না।
- Part গণনা: সাধারণ English (GSM-7) এক part-এ ১৬০ অক্ষর, লম্বা হলে প্রতি part ১৫৩; বাংলা বা অন্য Unicode এক part-এ ৭০, লম্বা হলে প্রতি part ৬৭। চূড়ান্ত নিয়ম provider Bulk SMS BD-র নিয়ম দেখে ঠিক হবে (Plan G11)।
- পাঠানোর আগে balance যাচাই হবে। একসাথে অনেক SMS পাঠালে আগে মোট part ও খরচ দেখাবে। Balance-এর প্রতিটা যোগ-বিয়োগ (কেনা, কাটা, ফেরত, admin-এর যোগ) log-এ থাকবে, আর balance কখনো ঋণাত্মক হবে না।
- Offline-এ তৈরি SMS sync হলে তখন balance দেখে পাঠানো হবে; balance না থাকলে SMS যাবে না, app-এ জানাবে।

### M23 · Reports & Dashboard

হিসাব ও অগ্রগতি দেখা

- **Release:** R1, R2, R3
- **Actor:** সব business owner, Platform admin
- **নির্ভরতা:** M13 Accounting & Finance, M31 Module Registry (প্রতিটি vertical নিজের report যোগ করে)

| ID | Sub-module | Release | Milestone | v4 |
|---|---|---|---|---|
| M23.01 | Crop cost ও yield | R1 | MS4 |  |
| M23.02 | Stock, sales, খরচ, বাকি | R1 | MS4 |  |
| M23.03 | Dashboard | R1 | MS4 |  |
| M23.04 | Location-wise report | R1 | MS4 |  |
| M23.05 | Order, commission, settlement report | R2 | MS7 |  |
| M23.06 | Report registry: vertical নিজের report ও dashboard card যোগ করবে | R1 | MS4 | নতুন |
| M23.07 | মাসিক বাজেট ও বেশি খরচের সতর্কতা | R3 | MS11 | নতুন |

### M24 · Admin Panel

Platform পরিচালনা (Laravel + Blade admin)

- **Release:** R1, R2
- **Actor:** Platform admin
- **নির্ভরতা:** M01 Account & Authentication, M02 Business & Permission

| ID | Sub-module | Release | Milestone | v4 |
|---|---|---|---|---|
| M24.01 | Admin login, admin role ও settings | R1 | MS1 |  |
| M24.02 | User ও business management | R1 | MS1 |  |
| M24.03 | Location ও master data management | R1 | MS1 |  |
| M24.04 | Policy page (terms, privacy) | R1 | MS4 |  |
| M24.05 | Seller approval ও product moderation | R2 | MS5 |  |
| M24.06 | Banner ও homepage content | R2 | MS6 |  |
| M24.07 | Order management ও commission দেনা | R2 | MS6 |  |
| M24.08 | Payment, payout ও reconciliation management | R2 | MS7 |  |
| M24.09 | Delivery agent ও courier management | R2 | MS8 |  |
| M24.10 | Module, business type ও rollout management (নতুন module আগে pilot business-এ চালু) | R1 | MS4 | নতুন |
| M24.11 | Plan, subscription, platform invoice ও বকেয়া management; দামের নিয়ম, trial বাড়ানো ও একাধিক business-এর ছাড়ের screen (fee system-এর switch R1-এ M32.09-এ) | R2 | MS5 | নতুন |
| M24.12 | SMS pack ও দাম: pack (যেমন ৫০০, ১০০০, ৫০০০ SMS), প্রতি SMS-এর দাম, gateway-এর (Bulk SMS BD) খরচ ও মার্জিন; manual top-up approve; pilot বা promo-তে বিনা মূল্যে SMS যোগ (log সহ); business-এর masking sender ID-এর আবেদন ও অনুমোদন (G11 অনুযায়ী) | R1 | MS3 | নতুন (v4.3) |

### M25 · Offline Sync

Internet ছাড়া entry ও পরে sync

- **Release:** R1
- **Actor:** সব business owner, Staff
- **নির্ভরতা:** M01 Account & Authentication, M02 Business & Permission, M31 Module Registry

| ID | Sub-module | Release | Milestone | v4 |
|---|---|---|---|---|
| M25.01 | Local database ও client-side ID | R1 | MS1 |  |
| M25.02 | Sync queue ও retry | R1 | MS2 |  |
| M25.03 | Duplicate রোধ | R1 | MS2 |  |
| M25.04 | Conflict rule | R1 | MS3 |  |
| M25.05 | Server sync API: প্রথম download, পরিবর্তন ও delete (শুধু চালু module-এর data, সাথে menu ও `field_definitions`) | R1 | MS2 | নিয়ম যোগ |
| M25.06 | Device data সুরক্ষা ও shared phone | R1 | MS2 |  |
| M25.07 | App version যাচাই, local database upgrade ও force update | R1 | MS1 |  |

**মূল নিয়ম (v4):**

- Sync দুই দিকেই চলবে: device থেকে পাঠানো এবং server থেকে নামানো।
- Sync engine MS2-তে তৈরি হবে, কারণ farm screen তখনই offline-এ লাগবে।
- কোনো module বন্ধ থাকলে তার data device-এ নামবে না। Module আবার চালু করলে পরের sync-এ data নামবে।

### M26 · Security & Compliance

নিরাপত্তা, backup ও আইনি বাধ্যবাধকতা

- **Release:** R1, R2
- **Actor:** Platform admin, DevOps
- **নির্ভরতা:** M01 Account & Authentication, M02 Business & Permission

| ID | Sub-module | Release | Milestone | v4 |
|---|---|---|---|---|
| M26.01 | Sensitive data encryption | R1 | MS1 |  |
| M26.02 | Backup ও restore test | R1 | MS4 |  |
| M26.03 | Monitoring ও logging | R1 | MS4 |  |
| M26.04 | Consent, অভিভাবক সম্মতি ও data delete | R1 | MS1 |  |
| M26.05 | Marketplace launch-এর আগে security review | R2 | MS9 |  |
| M26.06 | Data শ্রেণিবিভাগ, hosting location ও সংরক্ষণকাল (AI provider ও GPS partner সহ) | R1 | MS1 | নিয়ম যোগ |
| M26.07 | User-এর নিজের data export | R1 | MS4 |  |
| M26.08 | Data breach response ও কর্তৃপক্ষকে জানানো | R1 | MS4 |  |
| M26.09 | Live payment চালুর আগে security test | R2 | MS7 |  |
| M26.10 | Excel বা CSV থেকে data import: পণ্য ও opening stock (M09), party ও পুরনো বাকি (M10), account-এর opening balance (M13); template download, column মেলানো, ভুল সারি দেখানো, preview-এর পরে confirm; পুরো file একসাথে import হবে বা কিছুই হবে না, পরে ফেরত নেওয়া যাবে | R1 | MS3 | নতুন (v4.3) |

**মূল নিয়ম (v4):**

- Data কোথায় রাখা হবে, তা আইনি উত্তর পাওয়ার পরে MS1-এ hosting বাছাইয়ের আগে ঠিক হবে।
- লেনদেনের record কমপক্ষে ৬ বছর রাখতে হবে ধরে design করা হবে; আইনজীবী নিশ্চিত করবেন।
- AI-কে কোন data পাঠানো হবে, তা G2 (LEG-14) অনুযায়ী ঠিক হবে। উত্তর না আসা পর্যন্ত AI শুধু pilot-এ, consent নিয়ে চলবে।
- **Import (M26.10):** শুধু চালু module-এর data import হবে। টাকার সব entry M13.11 posting service দিয়ে post হবে। নাম ও ফোন নম্বর দিয়ে মিল খুঁজে একই party বা পণ্য দুবার তৈরি হবে না। বড় file background job-এ চলবে, আর কে কখন কী import করল, তা log-এ থাকবে।

### M31 · Module Registry, Business Type & Field Definition

কোন business-এ কোন module চালু, আর প্রতিটা type-এর কোন field আছে, সেটা ঠিক করে; "সব SME এক platform-এ" এর ভিত্তি

- **Release:** R1
- **Actor:** Business owner (চালু/বন্ধ), Platform admin (catalog, preset ও field definition)
- **নির্ভরতা:** M02 Business & Permission

| ID | Sub-module | Release | Milestone | v4 |
|---|---|---|---|---|
| M31.01 | Module catalog ও manifest: key, layer, নাম, নির্ভরতা, permission, menu, report, billable unit | R1 | MS1 | নতুন |
| M31.02 | Business type ও default module preset; onboarding-এ বাছাই | R1 | MS1 | নতুন |
| M31.03 | Business অনুযায়ী module চালু/বন্ধ ও settings; নির্ভরতা যাচাই | R1 | MS1 | নতুন |
| M31.04 | Server-এ যাচাই: API middleware, background job ও sync scope | R1 | MS1 | নতুন |
| M31.05 | Server থেকে menu ও screen-এর তালিকা (Flutter ও web) | R1 | MS1 | নতুন |
| M31.06 | Entity type ও field definition: type-এর তালিকা (asset, party, operation, voucher, activity, document), প্রতিটা JSONB field-এর label, ধরন ও নিয়ম; server-এ validation | R1 | MS1 | নতুন |
| M31.07 | `field_definitions` থেকে server-driven form (Flutter ও web); offline-এর জন্য device-এ sync | R1 | MS2 | নতুন |

**মূল নিয়ম:**

- Module বন্ধ করলে data মুছবে না, শুধু লুকানো থাকবে। আগের ledger entry report-এ থেকেই যাবে।
- Core module বন্ধ করা যাবে না।
- কোনো module চালু করলে সেটা যেসব module-এর উপর নির্ভর করে সেগুলোও চালু হবে, আর user-কে তা জানানো হবে।
- Billing বকেয়া থাকলে module বন্ধ হবে না; business সীমিত mode-এ যাবে (M32.06)।
- App-এ নতুন module যোগ করতে app update লাগবে না, যদি সেই module-এর screen app-এ আগে থেকেই থাকে।
- নতুন type বা field যোগ করা seed data, migration নয়; platform admin তা admin panel থেকেও করতে পারবে।
- JSONB key-এর নাম কখনো বদলাবে না। নতুন key যোগ হবে, আর পুরনোটা `retired_at` দিয়ে অবসরে যাবে।
- টাকা, পরিমাণ, FK, status আর সংবেদনশীল তথ্য field definition হিসেবে JSONB-এ রাখা যাবে না (Plan §৭ নিয়ম ১৯–২২)।
- `business_id` খালি থাকলে field সবার জন্য। Business নিজের field যোগ করতে পারবে কিনা, তা Plan প্রশ্ন ২১-এর উত্তরের পরে ঠিক হবে।

### M32 · Subscription & Billing

Platform-এর নিজের আয়: plan, মাসিক bill, SMS ও AI credit

- **Release:** R1 (SMS pack কেনা: M32.04, M32.08; fee system-এর switch ও trial: M32.09, M32.10), R2 (টাকা নেওয়া ও বাকিটা; R3 R2-র আগে শুরু হলে R3-এর সাথে)
- **Actor:** Business owner, Platform admin (finance)
- **নির্ভরতা:** M13 Accounting & Finance, M22 Notification, M31 Module Registry; automatic payment-এ M18.03

| ID | Sub-module | Release | Milestone | v4 |
|---|---|---|---|---|
| M32.01 | Plan, trial ও বিনামূল্যের স্তর (admin থেকে বদলানো যাবে); plan অনুযায়ী কোন module বা sub-module থাকবে (entitlement) | R2 | MS5 | নতুন |
| M32.02 | ব্যবহার অনুযায়ী ঐচ্ছিক add-on: module অনুযায়ী billable unit (active গাড়ি, outlet, staff ইত্যাদি); business-এর মাসিক মূল fee-র উপরে, admin চালু করলে তবেই; মাসের সর্বোচ্চ সংখ্যা, prorate | R2 | MS5 | নতুন; মূল fee-র add-on (v4.3) |
| M32.03 | Platform invoice (VAT সহ) ও payment history; invoice mode admin setting: owner-এর সব business মিলিয়ে একটা invoice, প্রতিটা business আলাদা লাইনে (default), অথবা প্রতি business আলাদা invoice | R2 | MS5 | নতুন; invoice mode (v4.3) |
| M32.04 | Manual payment যাচাই (bKash বা bank-এর reference, admin approve); R1-এ SMS pack কেনার জন্য | R1 | MS3 | নতুন; release R2 → R1 (v4.3) |
| M32.05 | App-এর ভেতরে bKash বা gateway-এ automatic payment | R2 | MS7 | নতুন |
| M32.06 | বকেয়া ও trial শেষে টাকা না দিলে: grace period (admin ঠিক করবে), তারপর সীমিত mode (দেখা ও export চলবে, নতুন entry বন্ধ); টাকা দিলে সাথে সাথে আবার চালু | R2 | MS5 | নতুন; trial শেষ যোগ (v4.3) |
| M32.07 | AI credit কেনা ও কাটা (SMS-এর অংশ M32.08-এ) | R2 | MS5 | নতুন; SMS অংশ আলাদা (v4.3) |
| M32.08 | SMS pack কেনা: admin-এর ঠিক করা pack ও দাম (M24.12) থেকে app বা web-এ কেনা; R1-এ manual payment (M32.04), R2 থেকে app-এর ভেতরে automatic (M32.05); কেনার history, money receipt বা invoice; payment যাচাই হলে balance সাথে সাথে যোগ | R1 | MS3 | নতুন (v4.3) |
| M32.09 | Fee system-এর সাধারণ setting (platform admin): পুরো fee system চালু বা বন্ধ; default trial-এর মেয়াদ (১ মাস); grace period-এর দিন; invoice mode; সবসময় বিনামূল্যের module-এর তালিকা | R1 | MS4 | নতুন (v4.3) |
| M32.10 | Business অনুযায়ী trial ও subscription: business তৈরি হলে (বা fee system চালু হলে) trial শুরু ও শেষের তারিখ; একটা business একবারই trial পাবে; status (trial, চালু, grace, সীমিত, বন্ধ); admin trial বাড়াতে পারবে, log সহ | R1 | MS4 | নতুন (v4.3) |
| M32.11 | দামের নিয়ম, পুরোটা dynamic: business type, plan ও module অনুযায়ী মাসিক মূল fee, module-এর আলাদা দাম ও trial-এর মেয়াদ; কোন নিয়ম কবে থেকে কবে পর্যন্ত; সবচেয়ে নির্দিষ্ট নিয়ম আগে খাটবে | R2 | MS5 | নতুন (v4.3) |
| M32.12 | Trial শেষের reminder: শেষ হওয়ার ৭, ৩ আর ১ দিন আগে app-এ, push-এ ও SMS-এ (platform-এর নিজের SMS, business-এর balance থেকে কাটবে না); শেষের দিনে কী হবে, তা জানানো | R2 | MS5 | নতুন (v4.3) |
| M32.13 | একাধিক business-এর ছাড়: একজন owner-এর কয়টা business-এ fee চালু, তার উপর ছাড়ের ধাপ (admin setting, default বন্ধ) | R2 | MS5 | নতুন (v4.3) |

**মূল নিয়ম:**

- Pilot-এর সময় সব বিনামূল্যে, SMS ছাড়া।
- **শুরুর দাম (Plan প্রশ্ন ১৫, 13 December 2026; সব admin বদলাতে পারবে):** মূল fee প্রতি business প্রতি মাসে ৳০ (ব্যক্তিগত, পরিবার, কৃষক, মসজিদ ও মাদ্রাসা), ৳১৯৯ (ছোট), ৳৩৯৯ (মাঝারি), ৳৭৯৯ (বড়); add-on: অতিরিক্ত user ৳৩০, outlet ৳১৫০, গাড়ি ৳৫০; grace period ৭ দিন; একাধিক business-এর ছাড় দ্বিতীয়টায় ১০%, পরেরগুলোতে ২০%। পুরো টেবিল আর উৎস Plan-এর "শুরুর দাম"-এ।
- **Fee-র মডেল (সিদ্ধান্ত, 13 December 2026):** user যতগুলো business চালু করবে, প্রতিটার জন্য আলাদা fee। প্রতিটা business default ১ মাস trial পাবে, তারপর মাসিক মূল fee দেবে (prepaid, সিদ্ধান্ত গ৩)। গাড়ি, outlet বা staff অনুযায়ী fee (M32.02) শুধু ঐচ্ছিক add-on, admin চাইলে।
- **Fee system-এর switch (M32.09):** platform admin পুরো fee system চালু বা বন্ধ করবে। বন্ধ থাকলে কাউকে bill হবে না আর trial গোনা হবে না; R1 pilot-এ বন্ধ থাকবে। চালু করার দিন যেসব business আগে থেকে আছে, তারা সেদিন থেকে default trial পাবে; পরে তৈরি business trial পাবে তৈরির দিন থেকে। SMS pack (M32.08) এই switch-এর উপর নির্ভর করে না।
- **কোথায় fee খাটবে (M32.11):** চালু থাকলে admin ঠিক করবে fee সব business type আর সব module-এ খাটবে, নাকি কয়েকটায়। দাম বের করার ক্রম: (১) business type আর plan দুটোই মেলে এমন নিয়ম, (২) শুধু plan, (৩) শুধু business type, (৪) সাধারণ default। চালু থাকা paid module-এর দাম (থাকলে) মূল fee-র সাথে যোগ হবে। Core module (M01–M04, M10, M13, M22–M26, M31, M32) আর admin-এর "বিনামূল্যে" তালিকার module-এর কোনো দাম নেই। কোনো business type-এর দাম ০ রাখা যাবে (যেমন কৃষকের নিজের হিসাব, সিদ্ধান্ত গ২)।
- **Trial (M32.10):** trial-এর মেয়াদ business type বা plan অনুযায়ী আলাদা হতে পারে; না থাকলে default ১ মাস। একটা business একবারই trial পাবে। একই owner একই type-এর business মুছে আবার খুললে নতুন trial পাবে না, যদি না admin দেয়।
- **Trial শেষে (M32.06, M32.12):** ৭, ৩ ও ১ দিন আগে reminder। টাকা না দিলে grace period, তারপর সীমিত mode: দেখা ও export চলবে, নতুন entry বন্ধ। কোনো অবস্থাতেই data মুছবে না।
- **দাম বদলালে:** নতুন দাম পরের মাসের bill থেকে খাটবে, আর owner-দের আগে জানানো হবে। চলতি মাসের bill বদলাবে না।
- **Invoice (M32.03):** default হলো owner-এর সব business মিলিয়ে মাসে একটা invoice, প্রতিটা business আলাদা লাইনে, যাতে owner একবারে দিতে পারে আর প্রতিটা business-এর ledger-এ নিজের অংশ "software খরচ" হিসেবে যায়। Admin চাইলে প্রতি business আলাদা invoice করতে পারবে।
- **SMS (সিদ্ধান্ত, 13 December 2026):** SMS reminder ও statement পেতে business-কে HisabDali থেকে SMS pack কিনতে হবে (M32.08)। প্রতিটা SMS তার balance থেকে কাটবে (M22.06)। Pilot-এ admin বিনা মূল্যে কিছু SMS দিতে পারবে (M24.12)। Plan-এর সাথে default-এ কোনো SMS নেই; admin চাইলে কোনো plan-এ দিতে পারবে। শুরুর pack: ১০০টা ৳৫০, ৫০০টা ৳২০০, ১,০০০টা ৳৩৮০, ৫,০০০টা ৳১,৮০০; masking প্রতি অংশ ৳০.৭০ (সিদ্ধান্ত গ৫, Plan প্রশ্ন ১৫)।
- SMS ও AI credit শুধু platform-এর নিজের সেবার জন্য। এটা ফেরত দেওয়া বা অন্যকে দেওয়া যাবে না, এবং wallet হিসেবেও কাজ করবে না। নিয়মটা G6 (LEG-13) অনুযায়ী চূড়ান্ত হবে।
- Subscription-এর আয় platform-এর নিজের হিসাবে থাকবে। Seller-এর commission ledger (M18) থেকে এটা আলাদা।
- User চাইলে subscription fee আর SMS pack-এর দাম তার নিজের ledger-এ "software খরচ" বা "SMS খরচ" হিসেবে আপনা থেকে entry হবে।
- টাকা বাকি থাকলেও user-এর data কখনো মুছবে না বা export আটকাবে না।

### M33 · Asset Register

জমি, গাড়ি, যন্ত্র — সব ধরনের asset একই জায়গায়; asset অনুযায়ী লাভ-ক্ষতি

- **Release:** R1, R3, R4
- **Actor:** সব business owner, Staff
- **নির্ভরতা:** M02 Business & Permission, M13 Accounting & Finance, M31 Module Registry (field definition)

| ID | Sub-module | Release | Milestone | v4 |
|---|---|---|---|---|
| M33.01 | Asset base: ধরন, পরিচয়, মালিকানা (নিজস্ব/লিজ/বর্গা/ভাড়ায় নেওয়া), কেনার দাম ও তারিখ, ছবি; type অনুযায়ী তথ্য `attributes` JSONB-এ (জমি, গাড়ি, যন্ত্র) | R1 | MS2 | নতুন |
| M33.02 | Asset অনুযায়ী আয়-খরচ ও লাভ (ledger dimension) | R1 | MS3 | নতুন |
| M33.03 | Service ও maintenance schedule, reminder | R3 | MS10 | নতুন |
| M33.04 | Asset কার দায়িত্বে: staff বা party-কে assign, সময় সহ | R3 | MS10 | নতুন |
| M33.05 | Depreciation (হিসাবরক্ষকের নিয়মে) | R4 | পরে | নতুন |

**মূল নিয়ম:**

- জমির plot (M05.02), গাড়ি (M37.01) আর যন্ত্র (M07.04) একই `assets` table-এর row, `asset_type` অনুযায়ী। তাই plot-ভিত্তিক আর গাড়ি-ভিত্তিক লাভ একই report থেকে আসবে।
- আলাদা extension table (যেমন `vehicles`) হবে শুধু Plan §৭-এর সিঁড়ির ধাপ ৪-এর শর্ত মিললে।
- গাড়ির registration নম্বরের মতো প্রায়ই খোঁজা key generated column হবে, আর business-এর ভেতরে unique থাকবে।
- Service ও maintenance schedule (M33.03) M41.03-এর schedule engine ব্যবহার করবে।
- লিজ বা বর্গা নেওয়া জমি হিসাবের খাতায় সম্পদ নয়; register-এ শুধু কাজের সুবিধার জন্য থাকবে।

### M34 · Documents & Expiry

সব document ও তার মেয়াদ; শেষ হওয়ার আগে reminder

- **Release:** R1, R2
- **Actor:** সব business owner, Staff, Platform admin (verification)
- **নির্ভরতা:** M02 Business & Permission, M22 Notification · ঐচ্ছিক: M33 Asset Register (asset-এর document রাখতে)

| ID | Sub-module | Release | Milestone | v4 |
|---|---|---|---|---|
| M34.01 | Business, asset, party ও staff-এর document ও ছবি রাখা | R1 | MS2 | নতুন |
| M34.02 | মেয়াদ ও reminder (SMS, push, email; কত দিন আগে জানাবে তা settings-এ) | R2 | MS5 | নতুন |
| M34.03 | Document type catalog: trade license, TIN, BIN, বালাইনাশক/বীজ/সার license, fitness, tax token, insurance, route permit, driving license | R2 | MS5 | নতুন |
| M34.04 | মেয়াদ dashboard (মেয়াদ শেষ, শিগগির শেষ হবে) | R2 | MS5 | নতুন |

**মূল নিয়ম:**

- M05.04 (farm-এর document) আর M15.02 (seller-এর license) এই module ব্যবহার করবে।
- File থাকবে object storage-এ; metadata ও মালিকানা PostgreSQL-এ।

### M35 · QR ও Public Page

Business, asset বা lot-এর QR; scan করলে যাচাইয়ের page

- **Release:** R2, R3
- **Actor:** Business owner, সাধারণ মানুষ (scan করে)
- **নির্ভরতা:** M09 Inventory, M33 Asset Register, M34 Documents & Expiry

| ID | Sub-module | Release | Milestone | v4 |
|---|---|---|---|---|
| M35.01 | Business, asset ও lot-এর QR তৈরি ও sticker print | R2 | MS9 | নতুন |
| M35.02 | Public যাচাই page; কী দেখাবে তা owner ঠিক করবে | R2 | MS9 | নতুন |
| M35.03 | ফসলের lot traceability: এলাকা, harvest তারিখ, farm (owner রাজি থাকলে) | R2 | MS9 | নতুন |
| M35.04 | QR থেকে owner-কে নাম-পরিচয় গোপন রেখে বার্তা, অভিযোগ ও হারানো জিনিসের খবর | R3 | MS11 | নতুন |

**মূল নিয়ম:**

- মোবাইল নম্বর ও ঠিকানা default-এ লুকানো থাকবে।
- Public বার্তায় spam ঠেকাতে সীমা থাকবে।

### M41 · Operation, Activity ও Schedule

সব vertical-এর কাজের চক্র (crop cycle, trip, ভাড়া, job card), কাজের log আর নিয়মিত কাজের schedule এক জায়গায়

- **Release:** R1
- **Actor:** সব business owner, Staff
- **নির্ভরতা:** M02 Business & Permission, M13 Accounting & Finance, M22 Notification, M31 Module Registry · ঐচ্ছিক: M33 Asset Register (গাড়ি, room বা যন্ত্রের মতো asset-এর সাথে operation যুক্ত করতে)

| ID | Sub-module | Release | Milestone | v4 |
|---|---|---|---|---|
| M41.01 | Operation: crop cycle, trip, ভাড়ার booking, job card একই table-এ type অনুযায়ী; status, শুরু ও শেষ, asset ও party-র link; ledger-এ `operation_id` dimension | R1 | MS2 | নতুন |
| M41.02 | Activity log: type অনুযায়ী কাজের record (সেচ, সার, গাড়ির service, দুর্ঘটনা, কাজের ধাপ); তথ্য JSONB-এ, ছবি, offline entry | R1 | MS2 | নতুন |
| M41.03 | Schedule ও reminder engine: নিয়ম JSONB-এ (crop calendar, কিস্তি, দৈনিক target, service reminder, নিয়মিত বিল M13.13); নির্দিষ্ট সময়ে task, পাওনা বা reminder তৈরি | R1 | MS2 | নতুন |

**মূল নিয়ম:**

- M06 (crop cycle ও activity), M13.10 (কিস্তি), M33.03 (service), M34.02 (মেয়াদের reminder), M37.06 (দুর্ঘটনা), M38.01 (দৈনিক target) আর M39 (booking ও trip) এই module ব্যবহার করবে; নিজের আলাদা table বানাবে না।
- প্রতিটা operation type-এর status-এর তালিকা আর field থাকবে M31.06-এ। Status নিজে column, JSONB নয়।
- `operations` table-এর মূল গঠন MS1-এ M13.11-এর সাথেই তৈরি হবে, যাতে ledger line-এ শুরু থেকেই `operation_id` থাকে। Screen ও workflow আসবে MS2-এ।
- Schedule থেকে টাকার পাওনা তৈরি হলে (যেমন নির্দিষ্ট দৈনিক target) তা M13.11 দিয়েই post হবে; schedule নিজে ledger-এ লিখবে না।
- একই schedule job একাধিকবার চললেও একই পাওনা বা reminder দুবার তৈরি হবে না।

### M79 · HR ও Payroll

সব ধরনের business-এর কর্মচারী, হাজিরা, ছুটি, বেতন, অগ্রিম ও payslip এক জায়গায় (ঐচ্ছিক module; যাদের staff আছে তারা চালু করবে)

- **Release:** R2, R4
- **Actor:** Business owner, হিসাবরক্ষক, HR-এর দায়িত্বে থাকা staff; কর্মচারী শুধু নিজের তথ্য দেখবে
- **নির্ভরতা:** M02 Business & Permission, M10 Party, M13 Accounting & Finance, M22 Notification · ঐচ্ছিক: M41 Operation, Activity ও Schedule (shift ও duty roster-এর জন্য)

| ID | Sub-module | Release | Milestone | v4 |
|---|---|---|---|---|
| M79.01 | কর্মচারীর profile: নাম, মোবাইল, পদ, যোগদানের তারিখ, বেতনের ধরন, জরুরি যোগাযোগ; NID ঐচ্ছিক; কর্মচারী M10 party (role: staff), চাইলে M02-এর login-এর সাথে link | R2 | MS9 | নতুন (v4.2) |
| M79.02 | হাজিরা: দৈনিক উপস্থিত, অনুপস্থিত, দেরি, অর্ধদিবস; একসাথে অনেকের entry; app থেকে check-in; shift (M41 চালু থাকলে) | R2 | MS9 | নতুন (v4.2) |
| M79.03 | ছুটি: ছুটির ধরন (নৈমিত্তিক, অসুস্থতা, বার্ষিক, মাতৃত্ব ইত্যাদি), বছরের বরাদ্দ ও বাকি, আবেদন ও অনুমোদন | R2 | MS9 | নতুন (v4.2) |
| M79.04 | বেতন কাঠামো: মাসিক, দৈনিক, ঘণ্টা, পিস রেট বা commission; মূল বেতন, বাড়িভাড়া, চিকিৎসা ও অন্যান্য ভাতা; overtime-এর হার; কাটার নিয়ম | R2 | MS9 | নতুন (v4.2) |
| M79.05 | মাসিক বেতন প্রস্তুত: হাজিরা, ছুটি, overtime, commission (যেমন M42.04) আর অগ্রিমের কিস্তি থেকে হিসাব; যাচাই ও অনুমোদন; অনুমোদনের পরে M13.11 দিয়ে বেতনের খরচ ও দেনা post | R2 | MS9 | নতুন (v4.2) |
| M79.06 | অগ্রিম ও staff ঋণ: অগ্রিম দেওয়া, মাসে মাসে বেতন থেকে কাটা, বাকি হিসাব | R2 | MS9 | নতুন (v4.2) |
| M79.07 | Payslip: বাংলা ও English PDF, SMS-এ সারাংশ; কর্মচারী app-এ নিজের payslip দেখবে | R2 | MS9 | নতুন (v4.2) |
| M79.08 | উৎসব ভাতা ও অন্যান্য bonus: ঈদ, পূজা বা অন্য উৎসব; নিয়ম অনুযায়ী হিসাব, বেতনের সাথে বা আলাদা | R2 | MS9 | নতুন (v4.2) |
| M79.09 | কর্মচারীর দেনা-পাওনা খাতা: বেতন বাকি, অগ্রিম, পরিশোধ (cash, bank, bKash, Nagad); কর্মচারী অনুযায়ী statement | R2 | MS9 | নতুন (v4.2) |
| M79.10 | বেতনের উৎসে কর (TDS), provident fund ও gratuity: বড় business-এর জন্য | R4 | পরে | নতুন (v4.2) |
| M79.11 | চাকরি ছাড়ার শেষ পাওনা (final settlement) ও অভিজ্ঞতার সনদ | R4 | পরে | নতুন (v4.2) |

**মূল নিয়ম:**

- **Personal data:** বেতন, NID, ঠিকানা, হাজিরা আর ছুটির কারণ কর্মচারীর ব্যক্তিগত তথ্য। শুধু owner আর যাকে `hr.salary.view` বা `hr.employee.view` permission দেওয়া আছে, সে দেখবে (M02.03)। কর্মচারী শুধু নিজের হাজিরা, ছুটি আর payslip দেখবে। NID encrypt থাকবে (M26.01), আর এই data M26.06-এর শ্রেণিবিভাগে "সংবেদনশীল"। কে কার বেতন দেখল বা বদলাল, তা audit log-এ থাকবে (M02.05)।
- অনুমোদিত বেতন আর বদলানো যাবে না; ভুল হলে পরের মাসে adjustment বা reversal voucher। বেতন post হয় শুধু M13.11 দিয়ে।
- **M02-এর সাথে সম্পর্ক:** M02-এর staff মানে app-এ login আর permission। M79-এর কর্মচারী মানে বেতনভোগী মানুষ। একজন কর্মচারীর login না-ও থাকতে পারে, আর একজন login-ধারী (যেমন হিসাবরক্ষক) কর্মচারী না-ও হতে পারেন। দুটো ঐচ্ছিকভাবে link করা যায়।
- **M07-এর সাথে সম্পর্ক:** M79 হলো M07-এর হাজিরা, মজুরি আর অগ্রিমের সাধারণ রূপ। M07 কৃষির দিনমজুরের সহজ screen হিসেবে থাকবে (R1)। M79 চালু হলে M07.02 আর M07.03 একই হাজিরা ও অগ্রিমের table-এ লিখবে, যার মালিক তখন M79; তাই একজন শ্রমিককে মাসিক বেতনে আনতে নতুন করে entry লাগবে না।
- **Vertical-এর সাথে সম্পর্ক:** M79 চালু থাকলে এগুলো নিজের বেতনের হিসাব আলাদা রাখবে না, M79 ব্যবহার করবে: M42.04 staff commission, M45.03 শ্রমিকের হাজিরা, M48.03 ইমাম ও মুয়াজ্জিনের বেতন, M62.04 দর্জির মজুরি, M67.05 কারিগরের মজুরি, M70.03 শ্রমিকের হাজিরা, M71.03 কারিগরের মজুরি, M72.03 সর্দার ও শ্রমিক, M73.04 শিক্ষক ও কর্মচারী, M74.04 শিক্ষকের সম্মানী, M76.03 assistant-এর বেতন। M79 চালু না থাকলে vertical-এর নিজের সহজ screen চলবে।
- ছুটির দিন, উৎসব ভাতা আর শেষ পাওনার default নিয়ম বাংলাদেশ শ্রম আইন ২০০৬ (সংশোধনসহ) দেখে ঠিক হবে; business নিজের নিয়ম বসাতে পারবে। Default মান release-এর আগে আইনজীবী বা HR বিশেষজ্ঞ যাচাই করবেন।

### M80 · ব্যক্তিগত বিজ্ঞাপন (Classifieds)

Business না থাকলেও যে কেউ নিজের নতুন বা পুরোনো জিনিস (মোবাইল, ফার্নিচার, মোটরসাইকেল ইত্যাদি) বিজ্ঞাপন দিয়ে বিক্রি করবে, বিক্রয়.কম-এর মতো; ক্রেতা ফোন, chat বা দাম প্রস্তাব দিয়ে যোগাযোগ করে সামনাসামনি কেনে। দেশের ও বাইরের ১০টা বিজ্ঞাপন সাইট দেখে বানানো; বিস্তারিত ও খোলা সিদ্ধান্ত: Plan/07_Classifieds_Plan.md

- **Release:** R2, R3, R4
- **Actor:** যেকোনো নিবন্ধিত মানুষ (বিক্রেতা ও ক্রেতা), business (ঐচ্ছিক), platform admin ও moderator
- **নির্ভরতা:** M02 Business & Permission (অ্যাকাউন্ট), M03 Location, M22 Notification, M26 Security & Compliance · ঐচ্ছিক: M18 Payment & Settlement ও M32 Subscription & Billing (fee), M36 AI Assistant। দোকানের M15–M17-এর উপর নির্ভর করে না
- **Account (owner, 13 December 2026):** ব্যবসা না থাকলেও শুধু account খুলে (মোবাইল OTP) যে কেউ বিজ্ঞাপন দিতে পারবে; M02-এর শুধু account অংশ লাগে, business খোলা লাগে না।

| ID | Sub-module | Release | Milestone | v4 |
|---|---|---|---|---|
| M80.01 | Category (M04.02-এর একই তালিকা থেকে), উপ-category, category-র field আর অবস্থার সেট (নতুন, ব্যবহৃত: প্রায় নতুন/ভালো/চলনসই, রিকন্ডিশনড; যানবাহনে নতুন/বিদেশে ব্যবহৃত/দেশে ব্যবহৃত) admin বানায়; ব্র্যান্ড ও model তালিকা, model বাছলে spec নিজে বসে | R2 | MS9 | নতুন (owner, 13 December 2026) |
| M80.02 | বিজ্ঞাপন দেওয়া (যে কেউ, business লাগে না; মোবাইল OTP): শিরোনাম থেকে category প্রস্তাব, field, দাম, আলোচনা সাপেক্ষ, exchange সম্ভব, এলাকা (বিভাগ → জেলা → উপজেলা → এলাকা), যোগাযোগের পছন্দ, খসড়া, দেখে নিন; এক বিজ্ঞাপনে এক জিনিস | R2 | MS9 | নতুন (owner, 13 December 2026) |
| M80.03 | ছবি: ১–১০টা (admin ২০ পর্যন্ত), যানবাহন ও বাড়িতে অন্তত ৩টা; ছোট করা, HisabDali-র ছাপ; আগে ব্যবহৃত ছবি ধরা; ছবিতে নম্বর, logo, watermark, screenshot নয় | R2 | MS9 | নতুন (owner, 13 December 2026) |
| M80.04 | তালিকা ও খোঁজ: এলাকা (শুরুতে ক্রেতার জেলা), দাম, অবস্থা, category-র field, যাচাইকৃত বিক্রেতা, মালিক না দালাল অনুযায়ী filter; সাজানো; বাজারের দামের পরিসর | R2 | MS9 | নতুন (owner, 13 December 2026) |
| M80.05 | বিজ্ঞাপনের পাতা ও বিক্রেতার পাতা (কবে থেকে, শেষ online, অন্য বিজ্ঞাপন); নম্বর দেখা শুধু লগইন ও OTP যাচাই করা ক্রেতার জন্য, বিক্রেতা নম্বর লুকিয়ে শুধু chat রাখতে পারে; দাম প্রস্তাব, কল ব্যাক চাওয়া, WhatsApp; ব্যাগ ও checkout নেই | R2 | MS9 | নতুন (owner, 13 December 2026) |
| M80.06 | Chat: বিজ্ঞাপন অনুযায়ী কথোপকথন, দুজনের নম্বর লুকানো, ছবি, তৈরি উত্তর, block, রিপোর্ট; link, আগাম টাকা বা OTP-র কথা এলে সতর্কবার্তা | R2 | MS9 | নতুন (owner, 13 December 2026) |
| M80.07 | যাচাই: শুরুতে সব বিজ্ঞাপন admin দেখে live করে (লক্ষ্য ২ ঘণ্টা), category অনুযায়ী সাথে সাথে live করার switch; নিজে থেকে ধরা (নিষিদ্ধ শব্দ, একই ছবি বা শিরোনাম, অবাস্তব দাম, নম্বর বা link); ঠিক করা বাতিলের কারণ; সম্পাদনার পরে আবার যাচাই | R2 | MS9 | নতুন (owner, 13 December 2026) |
| M80.08 | রিপোর্ট (লগইন করে, কারণসহ; ৩টা রিপোর্টে লুকানো, admin ৪ ঘণ্টায় দেখে), নিষিদ্ধ জিনিসের তালিকা, একই বিজ্ঞাপন বারবার দিলে ধাপে ধাপে শাস্তি (২৪ ঘণ্টা নিচে → ৭ দিন নিচে → ৭ দিন লুকানো → ১ বছর বন্ধ), ব্যবহারকারী বন্ধ | R2 | MS9 | নতুন (owner, 13 December 2026) |
| M80.09 | আমার বিজ্ঞাপন: সম্পাদনা, বিক্রি হয়েছে, বন্ধ, ৭ দিনে একবার ফ্রি নবায়ন (উপরে ওঠে), মেয়াদ শেষের ৩ দিন আগে SMS, এক ক্লিকে আবার দেওয়া; পরিসংখ্যান (দেখা, নম্বর দেখা, chat); বিক্রি হলে বাড়ির হিসাবে আয় লেখা (ঐচ্ছিক) | R2 | MS9 | নতুন (owner, 13 December 2026) |
| M80.10 | ফ্রি সীমা ও মেয়াদ: category গ্রুপ অনুযায়ী প্রতি ৩০ দিনে ফ্রি সংখ্যা, spam ঠেকাতে (শুরু: মোবাইল ২, ইলেকট্রনিক্স ৩, যানবাহন ১, বাড়ি-জমি ২, সেবা ৩, বাকি ৫; admin চালু/বন্ধ ও বদলায়); সীমা পূর্ণ হলে খসড়া; বাড়তি বিজ্ঞাপন কেনা (শুরুতে বন্ধ, অঙ্ক admin বসায়); মেয়াদ ৬০ দিন | R2 | MS9 | নতুন (owner, 13 December 2026) |
| M80.11 | টাকার সুবিধা: উপরে তুলুন, TOP, জরুরি ও হাইলাইট, হোমপেজ স্পটলাইট; সব শুরুতে বন্ধ, চালু করা আর অঙ্ক (category ও জেলা অনুযায়ী) owner admin setting-এ বসাবেন; bKash/Nagad (M18), আয় M32-এ | R2 | MS9 | নতুন (owner, 13 December 2026) |
| M80.12 | দোকান ও dealer প্যাকেজ: মাসিক, বেশি বিজ্ঞাপন, নিজে নিজে উপরে ওঠা, কয়েকটা TOP, পরিসংখ্যান, দোকানের পাতা; category ও জেলা অনুযায়ী | R3 | MS10 | নতুন (owner, 13 December 2026) |
| M80.13 | যাচাইকৃত চিহ্ন: NID-এর ছবি ও selfie, admin যাচাই; NID encrypt, কখনো দেখায় না (M26.01); যাচাইকৃতরা তালিকায় একটু উপরে | R3 | MS10 | নতুন (owner, 13 December 2026) |
| M80.14 | বিজ্ঞাপনের admin setting (/admin/settings/ads): প্রতিটা fee ও সুবিধা আলাদা চালু/বন্ধ (শুরুতে সব বন্ধ) আর অঙ্ক, ফ্রি সীমা, মেয়াদ, নবায়ন, ছবির সংখ্যা, শাস্তির ধাপ, যাচাইয়ের নিয়ম; অঙ্ক না বসিয়ে চালু করা যায় না; শুরুর মানে ফেরান | R2 | MS9 | নতুন (owner, 13 December 2026) |
| M80.15 | খোঁজ সংরক্ষণ ও নতুন বিজ্ঞাপনের alert (SMS, notification); বিক্রেতার rating ও মতামত | R3 | MS11 | নতুন (owner, 13 December 2026) |
| M80.16 | যানবাহন দুই জায়গায়: শোরুম ও দোকানের গাড়ি দোকানে (M15.14), ব্যক্তির গাড়ি বিজ্ঞাপনে, একই গাড়ির field; যানবাহন খুঁজলে দুটোই আসে, filter শোরুম / ব্যক্তি | R2 | MS9 | নতুন (owner, 13 December 2026) |
| M80.17 | ছবি থেকে AI দিয়ে বিজ্ঞাপন লেখা ও দামের প্রস্তাব, chat-এ "এখনো আছে?"-এর তৈরি উত্তর (M36) | R4 | পরে | নতুন (owner, 13 December 2026) |
| M80.18 | নিরাপদ লেনদেন: ক্রেতার টাকা HisabDali-তে ধরে রাখা, জিনিস পেলে বিক্রেতা পায় (আইন ও Bangladesh Bank-এর নিয়ম দেখে) | R4 | পরে | নতুন (owner, 13 December 2026) |

**মূল নিয়ম:**

- HisabDali বিজ্ঞাপনের টাকা ধরে রাখে না (M80.18 চালু হওয়ার আগে); লেনদেন ক্রেতা আর বিক্রেতার নিজের।
- Category, field, অবস্থার সেট, নিষিদ্ধ জিনিস, বাতিলের কারণ, ফ্রি সীমা, মেয়াদ আর সব fee admin বদলাতে পারবে; কোনো সংখ্যা code-এ বাঁধা থাকবে না।
- **Owner-এর সিদ্ধান্ত (13 December 2026):** বাড়ি-জমি আর সেবার বিজ্ঞাপন শুরু থেকেই থাকবে (চাকরি পরে); বিজ্ঞাপনের সব টাকার সুবিধা শুরুতে বন্ধ, কখন চালু হবে আর কত টাকা, owner admin setting-এ ঠিক করবেন।
- **যানবাহন (owner, 13 December 2026):** শোরুম ও দোকানের গাড়ি দোকানেই (M15.14), ব্যক্তির গাড়ি বিজ্ঞাপনে (M80.16)।
- **বাকি সিদ্ধান্ত (owner, 13 December 2026):** বিজ্ঞাপন দোকানের পাশে আলাদা অংশ; business-ও বিজ্ঞাপন দিতে পারবে; শুরু থেকে নম্বর আর chat দুটোই; শুরুতে সব বিজ্ঞাপন আগে যাচাই; মেয়াদ ৬০ দিন (admin বদলাবে); release R2 (MS9)।
- প্রতিটা বিজ্ঞাপন আর chat-এ প্রতারণার সতর্কবার্তা; বিক্রেতার নম্বর লগইন ও OTP ছাড়া দেখায় না।
- বিজ্ঞাপনের platform-এর আইনি দায় আর বাড়ি-জমির বিজ্ঞাপনের নিয়ম release-এর আগে আইনজীবী দেখবেন।

### M81 · সেবা বুকিং (Home Service)

বাসায় AC সার্ভিস, টিভি, ফ্রিজ বা মোবাইল মেরামত, ইলেকট্রিক, প্লাম্বিং, পরিষ্কার, বাসা বদলের লোক দিন আর সময় বেছে বুক করা, Sheba.xyz-এর মতো; সেবাদাতা HisabDali-র business হলে কাজ নিজে থেকে তার হিসাবে ওঠে। বিস্তারিত ও খোলা সিদ্ধান্ত: Plan/08_Marketplace_and_Service_Booking_Plan.md

- **Release:** R3, R4
- **Actor:** ক্রেতা, সেবাদাতা (একা technician বা business), platform admin ও dispatcher
- **নির্ভরতা:** M02 Business & Permission, M03 Location, M10 Party, M22 Notification, M41 Operation, Activity ও Schedule (job card) · ঐচ্ছিক: M09 Inventory (parts), M13 Accounting & Finance, M18 Payment & Settlement, M32 Subscription & Billing (commission), M80 (সেবার বিজ্ঞাপনে "বুক করুন")

| ID | Sub-module | Release | Milestone | v4 |
|---|---|---|---|---|
| M81.01 | সেবার category (M04.02-এর একই তালিকা থেকে), সেবা আর option (যেমন AC basic, jet wash, gas charge টন অনুযায়ী); কী থাকছে/থাকছে না, সময়, warranty দিন; দামের ধরন: ঠিক দাম, visit charge তারপর quote, ঘণ্টা, কয়েকজনের quote | R3 | MS10 | নতুন (owner, 13 December 2026) |
| M81.02 | সেবাদাতার নিজের দাম: প্রতিটা option, visit charge, মজুরি আর parts-এর দাম সেবাদাতা নিজে বসায়, ক্রেতার জন্য প্রকাশ্য; admin চাইলে category অনুযায়ী সর্বনিম্ন/সর্বোচ্চ ও পরামর্শ দাম (শুরুতে বন্ধ); দাম বদলালে শুধু নতুন বুকিংয়ে, বুকিংয়ের দাম পাকা | R3 | MS10 | নতুন (owner, 13 December 2026) |
| M81.03 | চালু এলাকা (জেলা/উপজেলা অনুযায়ী) আর সেবাদাতার কাজের এলাকা | R3 | MS10 | নতুন (owner, 13 December 2026) |
| M81.04 | বুকিং: option ও সংখ্যা, ঠিকানা, খালি দিন ও সময়, সেবাদাতা বাছাই (M81.05), সমস্যার কথা ও ছবি, আনুমানিক বিল | R3 | MS10 | নতুন (owner, 13 December 2026) |
| M81.05 | সেবাদাতা বাছাই: ক্রেতা ওই এলাকা ও সময়ে খালি সেবাদাতাদের দাম, rating, কাজের সংখ্যা, দূরত্ব আর যাচাইকৃত চিহ্ন দেখে নিজে বাছে (দাম, rating বা কাছের অনুযায়ী সাজানো); সেবাদাতা নির্দিষ্ট সময়ে (শুরুতে ৩০ মিনিট) নিশ্চিত করে, না করলে ক্রেতাকে SMS আর অন্যজন বাছার সুযোগ; platform নিজে কাজ দেয় না | R3 | MS10 | নতুন (owner, 13 December 2026) |
| M81.06 | অবস্থা ও ট্র্যাকিং: নেওয়া → সেবাদাতা নিশ্চিত → রওনা → শুরু (OTP) → quote অনুমোদন → শেষ (OTP) → বিল; প্রতিটায় SMS | R3 | MS10 | নতুন (owner, 13 December 2026) |
| M81.07 | দেখে quote: visit charge, parts + মজুরির আলাদা লাইন, ক্রেতা app-এ অনুমোদন দিলে কাজ, না দিলে শুধু visit charge | R3 | MS10 | নতুন (owner, 13 December 2026) |
| M81.08 | বাতিল ও সময় বদল: কত ঘণ্টা আগে ফ্রি, তারপর charge (শুরুতে বন্ধ), সেবাদাতা নিশ্চিত না করলে সবসময় ফ্রি, সর্বোচ্চ ২ বার সময় বদল | R3 | MS10 | নতুন (owner, 13 December 2026) |
| M81.09 | বিল ও টাকা: কাজের পরে cash, bKash, Nagad; রসিদ; commission চালু থাকলে cash-এর ক্ষেত্রে সেবাদাতার দেনা জমে, online-এ কেটে রাখা (M18) | R3 | MS10 | নতুন (owner, 13 December 2026) |
| M81.10 | সেবাদাতা যোগ দেওয়া ও যাচাই: একা technician বা HisabDali business; NID, ছবি, সেবা, অভিজ্ঞতা, এলাকা; দক্ষতা যাচাই; police clearance ঐচ্ছিক বা বাধ্যতামূলক (admin setting, শুরুতে ঐচ্ছিক); যাচাইকৃত চিহ্ন | R3 | MS10 | নতুন (owner, 13 December 2026) |
| M81.11 | সেবাদাতার panel ও app: নিজের দাম, খালি সময়, কাজের তালিকা, রওনা/শুরু/শেষ, quote, টাকা নেওয়া, আয় ও HisabDali-র পাওনা; বুকিং থেকে নিজে job card (M41), parts stock থেকে বাদ (M09), আয় ও বাকি (M13) | R3 | MS10 | নতুন (owner, 13 December 2026) |
| M81.12 | Rating দুই দিকে; সর্বনিম্ন rating, নিচে নামলে বন্ধ বা প্রশিক্ষণ; বারবার না এলে শাস্তি, মাসে কয়েকটা ফ্রি বাতিল | R3 | MS11 | নতুন (owner, 13 December 2026) |
| M81.13 | Warranty (category অনুযায়ী দিন, মজুরি ও HisabDali-র মাধ্যমে কেনা parts), অভিযোগ ২ দিনে দেখা, ফ্রি আবার আসা, ক্ষতিপূরণের সীমা (শুরুতে বন্ধ), বাসা বদল ও দামি যন্ত্রে জিনিসের তালিকায় সই | R3 | MS11 | নতুন (owner, 13 December 2026) |
| M81.14 | সেবার admin setting (/admin/settings/services): commission, ক্রেতার fee, সেবাদাতার fee, দামের সীমা ও পরামর্শ দাম, visit charge-এর সীমা, নিশ্চিত করার সময়, category চালু/বন্ধ, police clearance ঐচ্ছিক/বাধ্যতামূলক, বাতিল, warranty, rating, চালু এলাকা; টাকার সব সুবিধা শুরুতে বন্ধ, অঙ্ক owner বসাবেন | R3 | MS10 | নতুন (owner, 13 December 2026) |
| M81.15 | Admin-এর বুকিংয়ের board (নিশ্চিত না হওয়া বুকিং), সেবাদাতার আবেদন আর অভিযোগের সারি | R3 | MS10 | নতুন (owner, 13 December 2026) |
| M81.16 | Membership আর AC-র বার্ষিক রক্ষণাবেক্ষণ চুক্তি; অফিস ও প্রতিষ্ঠানের account | R4 | পরে | নতুন (owner, 13 December 2026) |

**মূল নিয়ম:**

- সেবার বিজ্ঞাপন (M80-এর "সেবা" category) আর সেবা বুকিং আলাদা: বিজ্ঞাপনে শুধু যোগাযোগ, বুকিংয়ে ঠিক দাম, সময়, ট্র্যাকিং, warranty আর অভিযোগ। M81-এ যাচাই হওয়া সেবাদাতার বিজ্ঞাপনে "বুক করুন" দেখায়।
- দোকান, বিজ্ঞাপন আর সেবা একটাই category তালিকা আর একটাই খোঁজ ব্যবহার করবে (owner-এর সিদ্ধান্ত, 13 December 2026); ফলাফল তিন ট্যাবে (দোকান, বিজ্ঞাপন, সেবা), প্রতিটায় কোথা থেকে তার চিহ্ন; admin প্রতিটা category-তে ঠিক করবে কোন অংশে চলবে।
- টাকার সব সুবিধা (commission, fee, বাতিলের charge, ক্ষতিপূরণ) owner-এর নিয়মে শুরুতে বন্ধ, অঙ্ক admin setting-এ।
- **দাম (owner-এর সিদ্ধান্ত, 13 December 2026):** প্রতিটা সেবাদাতা নিজের দাম বসাবে; admin-এর সীমা ও পরামর্শ দাম ঐচ্ছিক, শুরুতে বন্ধ।
- **সেবাদাতা বাছাই (owner-এর সিদ্ধান্ত, 13 December 2026):** ক্রেতা দাম আর rating দেখে নিজে বাছবে; platform নিজে কাজ দেবে না।
- **শুরু (owner-এর সিদ্ধান্ত, 13 December 2026):** R3-এ সারা দেশে আর সব category একসাথে চালু; admin চাইলে M81.03-এ কোনো জেলা বা উপজেলা আর M81.14-এ কোনো category বন্ধ রাখতে পারবে।
- **Business type (owner-এর সিদ্ধান্ত, 13 December 2026):** নতুন "মেরামত ও হোম সার্ভিস" ধরন বাছলে M81-এ সেবাদাতা হিসেবে যোগ দেওয়ার পথ খোলা থাকে; অন্য ধরনের business-ও (যেমন M63 মোবাইল, M42 পার্লার) M81 চালু করতে পারে।
- সেবাদাতারা স্বাধীন; HisabDali platform। এই শর্ত, ক্ষতিপূরণের দায় আর ক্রেতা অধিকার সংরক্ষণ আইন ২০০৯ release-এর আগে আইনজীবী দেখবেন।

## খ. AI Layer

### M36 · AI Assistant

সব business-এর জন্য বাংলায় AI: entry, রসিদ, প্রশ্ন-উত্তর

- **Release:** R1, R2, R3
- **Actor:** সব business owner, Staff (permission অনুযায়ী)
- **নির্ভরতা:** M02 Business & Permission, M13 Accounting & Finance, M31 Module Registry; credit-এর জন্য M32

| ID | Sub-module | Release | Milestone | v4 |
|---|---|---|---|---|
| M36.01 | AI gateway: provider বদলানো যায়, prompt version, log, business অনুযায়ী খরচ-সীমা, ব্যক্তিগত তথ্য mask | R1 | MS4 | নতুন |
| M36.02 | বাংলায় লিখে বা বলে entry-র draft (খরচ, বিক্রি, কেনা, জমা) → user confirm | R1 | MS4 | নতুন (M27.02 থেকে সরানো, পরিধি বড়) |
| M36.03 | রসিদ, memo ও চালানের ছবি থেকে entry-র draft | R2 | MS5 | নতুন |
| M36.04 | হিসাব নিয়ে প্রশ্ন-উত্তর (শুধু পড়বে; user-এর permission অনুযায়ী) | R2 | MS7 | নতুন |
| M36.05 | বাকি আদায়ের বার্তার draft; কাকে আগে মনে করাতে হবে | R2 | MS6 | নতুন |
| M36.06 | অস্বাভাবিক খরচ, কম জমা ও stock গরমিলের সতর্কতা | R3 | MS11 | নতুন |
| M36.07 | AI ব্যবহার মাপা ও business অনুযায়ী মাসিক সীমা | R1 | MS4 | নতুন |
| M36.08 | মান যাচাই: কতগুলো draft বদলাতে হলো, ভুলের নমুনা review | R1 | MS4 | নতুন |

**মূল নিয়ম:**

- AI নিজে কখনো post, edit বা delete করবে না। AI শুধু draft দেবে; user confirm করলে তবেই সেটা M13.11 দিয়ে post হবে।
- টাকার হিসাব ও যোগফল server করবে। AI শুধু data খোঁজার tool ব্যবহার করবে, নিজে কোনো গণনা করবে না।
- AI-এর tool layer-এ `business_id` আর user-এর permission server যাচাই করবে। এই নিরাপত্তা prompt-এর উপর ছেড়ে দেওয়া হবে না।
- Provider-এর কাছে পাঠানোর আগে NID, মোবাইল নম্বর ইত্যাদি mask করা হবে। কোন data বাইরে যাবে, তা G2 (LEG-14) অনুযায়ী ঠিক হবে।
- Internet না থাকলে AI চলবে না, কিন্তু app-এর বাকি অংশ offline-এ চলবে।
- M36.02 MS4-এ থাকবে কিনা, তা G7 (DISC-11 PoC)-এর ফল দেখে ঠিক হবে। PoC ব্যর্থ হলে এটা R2-তে যাবে।

## গ. Commerce

### M14 · Shop / POS

যেকোনো দোকানের counter বিক্রি

- **Release:** R2
- **Actor:** Shop owner, Supplier, Staff
- **নির্ভরতা:** M09 Inventory, M12 Sales, M13 Accounting & Finance

| ID | Sub-module | Release | Milestone | v4 |
|---|---|---|---|---|
| M14.01 | POS bill | R2 | MS5 |  |
| M14.02 | Barcode ও receipt print | R2 | MS5 |  |
| M14.03 | খুচরা/পাইকারি দাম (M12.06-এর দামের তালিকা থেকে) | R2 | MS5 | নিয়ম যোগ |
| M14.04 | একাধিক shop/branch | R2 | MS5 |  |
| M14.05 | Daily closing | R2 | MS5 |  |
| M14.06 | Offline POS sync ও stock conflict rule | R2 | MS5 |  |

**মূল নিয়ম (v4):**

- POS শুধু কৃষি-উপকরণের দোকানের জন্য নয়, যেকোনো দোকানের জন্য। পণ্যের category আসবে M04.02-এর set থেকে। এতে R2-এর সাথে "দোকান" নিজেই একটা vertical হয়ে যায়।

### M15 · Seller Center

পণ্য বিক্রি করে এমন যেকোনো business-এর (কৃষক, খামার, দোকান, supplier, কারখানা) online বিক্রির ব্যবস্থা

- **Release:** R2
- **Actor:** Farmer, Shop owner, Supplier, Platform admin
- **নির্ভরতা:** M02 Business & Permission, M03 Location, M09 Inventory, M34 Documents & Expiry · ঐচ্ছিক: M17 Cart, Checkout & Order, M18 Payment & Settlement (online order ও settlement চালু হলে)। M16 Storefront → M15 একমুখী; M15 আর M17 বা M18-এর উপর নির্ভর করে না, তাই আগে শুধু catalog খোলা যায়

| ID | Sub-module | Release | Milestone | v4 |
|---|---|---|---|---|
| M15.01 | Verification: কৃষকের NID (সহজ ধাপ); দোকান/supplier-এর trade license ইত্যাদি | R2 | MS5 |  |
| M15.02 | License: ধরন, দোকান/premises ও মেয়াদ (বালাইনাশক, বীজ, সার); document M34-এ | R2 | MS5 | নিয়ম যোগ |
| M15.03 | Store page | R2 | MS5 |  |
| M15.04 | Inventory থেকে listing, online quantity বরাদ্দ | R2 | MS6 |  |
| M15.05 | দাম, minimum order, wholesale tier | R2 | MS6 |  |
| M15.06 | Delivery area, charge, pickup সময় | R2 | MS6 |  |
| M15.07 | Seller order ও earning dashboard | R2 | MS7 |  |
| M15.08 | Seller order গ্রহণ, বাতিল, packing ও হস্তান্তর | R2 | MS6 |  |
| M15.09 | এক click-এ অনলাইনে দেওয়া: stock-এর পণ্য তালিকায় প্রতিটা পণ্যের পাশে "অনলাইনে দিন" button; চাপলে সেই basic পণ্যের সাথে যুক্ত একটা draft listing (M15.11) তৈরি হয়, নাম, unit, category আর দাম (M12.06) নিজে থেকে বসে; seller ছবি ও বিবরণ দিয়ে live করে; online quantity বরাদ্দ M15.04 ও M09.05 দিয়ে | R2 | MS6 | নতুন (v4.4) |
| M15.10 | Bulk listing: অনেক পণ্য একসাথে বাছাই করে draft listing তৈরি, অনেক listing একসাথে live বা বন্ধ করা, অনলাইনের দাম ও online quantity একসাথে বদলানো; Excel বা CSV থেকে listing (M26.10-এর import ব্যবহার করে) | R2 | MS6 | নতুন (v4.4) |
| M15.11 | অনলাইন listing-এর আলাদা record, basic পণ্যের (M09) সাথে যুক্ত: অনলাইনের নাম, বিস্তারিত বিবরণ, ১০টা পর্যন্ত ছবি (ছোট করে রাখা), specification, marketplace category, delivery-র ওজন ও মাপ, minimum order, return-এর নিয়ম; size, রং বা ওজনের প্রতিটা variant আলাদা stock পণ্য, একটা listing-এ একসাথে দেখায়; দাম basic পণ্য থেকে আসে, চাইলে অনলাইনের আলাদা দাম | R2 | MS6 | নতুন (v4.4) |
| M15.12 | Listing-এর অবস্থা ও যাচাই: draft, যাচাইয়ে, live, বন্ধ, বাতিল (কারণসহ); নতুন seller-এর প্রথম listing-গুলো আর সীমাবদ্ধ category platform admin দেখে; stock শূন্য হলে নিজে থেকে বন্ধ, stock এলে আবার live; basic পণ্য বন্ধ বা মুছলে listing নিজে থেকে বন্ধ; দাম বা stock বদলালে listing-এ সাথে সাথে বদলায় | R2 | MS6 | নতুন (v4.4) |
| M15.13 | Listing-এর বিক্রির এলাকা: নিজ জেলা, নিজ বিভাগ, সারা দেশ, অথবা শুধু pickup। Category থেকে শুরুর মান আসবে (সবজি, ফল, মাছ, মাংস, দুধ, ডিম → নিজ জেলা); admin প্রতিটা category-র সবচেয়ে বড় এলাকা ঠিক করবে, seller তার চেয়ে ছোট এলাকা বাছতে পারবে, বড় নয় | R2 | MS6 | নতুন (owner, 13 December 2026) |
| M15.14 | বড় জিনিসের listing (ট্রাক, পিকআপ, কার, মাইক্রো, বাস, মোটরসাইকেল, রিকশা, অটোরিকশা, ইজিবাইক, বড় যন্ত্র): ব্যাগে যায় না; "বিক্রেতাকে কল করুন", "বার্তা পাঠান" আর "দেখতে আসার সময় নিন"। গাড়ির তথ্য: ধরন, ব্র্যান্ড, মডেল, সাল, কত কিমি চলেছে, জ্বালানি, নতুন/পুরোনো, কাগজপত্র আছে কিনা (registration, fitness, tax token)। Registration নম্বর পুরো দেখাবে না। দাম "আলোচনা সাপেক্ষ" দেওয়া যাবে। মালিকানা বদল (BRTA) ক্রেতা আর বিক্রেতার নিজের কাজ; HisabDali টাকা ধরে রাখবে না | R2 | MS9 | নতুন (owner, 13 December 2026) |

**মূল নিয়ম:**

- License দোকান বা premises অনুযায়ী, আর ধরন অনুযায়ী (retail/wholesale) হবে।
- আইনি অনুমতি না আসা পর্যন্ত restricted category বন্ধ থাকবে।
- **কে বিক্রি করতে পারবে (Plan প্রশ্ন ১৬, 13 December 2026):** যে কেউ। আইনে বৈধ সব পণ্য বিক্রি করা যাবে; সীমাবদ্ধ category (বালাইনাশক, বীজ, সার, ওষুধ ইত্যাদি) license ও আইনি অনুমতি না আসা পর্যন্ত বন্ধ থাকবে। Stock রাখে এমন সব business type-এ Seller Center ঐচ্ছিক add-on; কোনো ব্যক্তি নিজের নামে একটা ছোট দোকান business খুলে বিক্রি করতে পারবে। Fee সেই business-এর plan অনুযায়ী (M32)।
- **Basic পণ্য আর অনলাইন listing আলাদা (v4.4, 13 December 2026):** basic পণ্য (M04.02, M09) হালকা থাকবে: নাম, unit, category, barcode, কেনা-বেচার দাম আর stock। POS, বিক্রি আর offline app শুধু এটাই ব্যবহার করবে; এতে বড় বিবরণ বা অনেক ছবি থাকবে না। অনলাইনের বাড়তি তথ্য আর ছবি থাকবে basic পণ্যের সাথে যুক্ত আলাদা listing record-এ (M15.11)। আলাদা করে পণ্য তৈরি করতে হবে না: stock সবসময় basic পণ্য থেকে আসবে, তাই POS আর অনলাইন একই stock ব্যবহার করবে। Listing-এর ছবি offline app-এ sync হবে না। Listing-এর জন্য internet লাগবে; offline-এ শুরু করলে draft হয়ে থাকবে।
- নতুন seller-এর প্রথম কয়েকটা listing (সংখ্যা admin ঠিক করবে) আর সীমাবদ্ধ category-র সব listing admin যাচাইয়ের পরে live হবে; বাকিগুলো সাথে সাথে live হবে, তবে admin পরে বন্ধ করতে পারবে (M15.12)।

### M16 · Storefront & Catalog

ক্রেতার পণ্য খোঁজা ও দেখা

- **Release:** R2
- **Actor:** Buyer (guest সহ)
- **নির্ভরতা:** M03 Location, M04 Master Data, M15 Seller Center

| ID | Sub-module | Release | Milestone | v4 |
|---|---|---|---|---|
| M16.01 | Home, category, banner | R2 | MS6 |  |
| M16.02 | Search/filter: জেলা, উপজেলা, ইউনিয়ন, দাম, seller type, কাছাকাছি; একটাই খোঁজ, ফলাফল তিন ট্যাবে: দোকান, বিজ্ঞাপন (M80), সেবা (M81) | R2 | MS6 |  |
| M16.03 | Product page: harvest date, expiry, stock | R2 | MS6 |  |
| M16.04 | Wishlist | R2 | MS9 |  |
| M16.05 | দরদাম / bulk quote | R2 | MS9 |  |
| M16.06 | ক্রেতার এলাকা: নিবন্ধনে জেলা ও উপজেলা নেওয়া হবে; লগইন ছাড়া দোকানের উপরে "ডেলিভারি: জেলা" বাছাই (মনে রাখা হবে)। তালিকা, খোঁজা আর পণ্যের পাতায় শুধু সেই এলাকায় যায় এমন পণ্য; "সব দেখান" দিলে বাকিগুলো ধূসর হয়ে "আপনার এলাকায় যায় না" লেখা থাকবে, ব্যাগে নেওয়া যাবে না। Checkout-এ ঠিকানা বদলালে আবার মেলানো হবে | R2 | MS6 | নতুন (owner, 13 December 2026) |

### M17 · Cart, Checkout & Order

Order নেওয়া থেকে শেষ পর্যন্ত

- **Release:** R2
- **Actor:** Buyer, Seller
- **নির্ভরতা:** M03 Location, M09 Inventory, M16 Storefront & Catalog

| ID | Sub-module | Release | Milestone | v4 |
|---|---|---|---|---|
| M17.01 | Multi-seller cart → seller অনুযায়ী sub-order | R2 | MS6 |  |
| M17.02 | Address ও delivery option; সেভ করা ঠিকানা থেকে বাছাই বা "অন্য ঠিকানা" (M03.10) | R2 | MS6 | নিয়ম যোগ |
| M17.03 | Stock reserve ও order status | R2 | MS6 |  |
| M17.04 | Cancel ও return | R2 | MS6 |  |
| M17.05 | Invoice | R2 | MS6 |  |
| M17.06 | Seller-এর sales ও buyer-এর purchase হিসাবে auto entry | R2 | MS6 |  |
| M17.07 | Seller response ও delivery-র সময়সীমা, auto-cancel | R2 | MS6 |  |
| M17.08 | ওজন/মানের পার্থক্য ও আংশিক delivery/return | R2 | MS6 |  |

**মূল নিয়ম:**

- Payment status আর delivery status আলাদা থাকবে।
- প্রতিটা ধাপে সময়সীমা থাকবে। সময় পার হলে order cancel হবে বা উপরে escalate হবে।

### M18 · Payment & Settlement

টাকা নেওয়া, commission ও seller payout

- **Release:** R2
- **Actor:** Buyer, Seller, Delivery agent, Platform admin (finance)
- **নির্ভরতা:** M13 Accounting & Finance, M17 Cart, Checkout & Order, M19 Delivery

| ID | Sub-module | Release | Milestone | v4 |
|---|---|---|---|---|
| M18.01 | COD record (কার হাতে টাকা) | R2 | MS6 |  |
| M18.02 | Commission rule | R2 | MS6 |  |
| M18.03 | bKash, Nagad, card (gateway) | R2 | MS7 |  |
| M18.04 | Escrow: licensed provider-এ hold → delivery confirm → release | R2 | MS7 |  |
| M18.05 | Seller পাওনা/দেনা ledger | R2 | MS6 |  |
| M18.06 | Refund ও gateway reconciliation | R2 | MS7 |  |
| M18.07 | COD reconciliation (seller, courier, agent) | R2 | MS8 |  |
| M18.08 | Settlement mode: provider-এর split settlement অথবা অনুমোদিত payout | R2 | MS7 |  |
| M18.09 | Seller commission দেনা জমা, limit ও listing বন্ধ | R2 | MS6 |  |
| M18.10 | COD ঝুঁকি নিয়ন্ত্রণ: limit, প্রত্যাখ্যান history | R2 | MS6 |  |
| M18.11 | Seller payout | R2 | MS7 |  |
| M18.12 | VAT, উৎসে কর ও commission invoice | R2 | MS6 |  |

**মূল নিয়ম:**

- Platform কোনো টাকা নিজের কাছে রাখবে কিনা, তা লিখিত আইনি উত্তর পাওয়ার পরে ঠিক হবে (M18.08)।
- MS6 থেকেই seller-এর পাওনা/দেনা ledger চালু থাকবে।
- Wallet, gift card বা cash voucher থাকবে না।
- Gateway integration (M18.03) subscription-এর automatic payment-এও (M32.05) ব্যবহার হবে।

### M19 · Delivery

চার ধরনের delivery

- **Release:** R2
- **Actor:** Seller, Buyer, Delivery agent, Platform admin
- **নির্ভরতা:** M03 Location, M17 Cart, Checkout & Order

| ID | Sub-module | Release | Milestone | v4 |
|---|---|---|---|---|
| M19.01 | Delivery rule: পচনশীল, ভারী, বালাইনাশক পণ্যে কোন পদ্ধতি চলবে | R2 | MS6 |  |
| M19.02 | Seller নিজে delivery (OTP proof) | R2 | MS6 |  |
| M19.03 | Buyer pickup | R2 | MS6 |  |
| M19.04 | Courier: parcel, tracking, area mapping, COD remit | R2 | MS8 |  |
| M19.05 | Agent নিবন্ধন ও union/upazila zone | R2 | MS8 |  |
| M19.06 | Agent assignment ও OTP/photo proof | R2 | MS8 |  |
| M19.07 | Agent cash জমা ও আয় | R2 | MS8 |  |
| M19.08 | Delivery charge-এর ধাপ (admin ঠিক করবে): বিক্রেতার জেলার ভেতরে ৳৫০, একই বিভাগে ৳১০০, সারা দেশে ৳১৫০ (শুরুর মান)। বিক্রেতার জেলা আর ক্রেতার ঠিকানার জেলা মিলিয়ে ধাপ ঠিক হবে; প্রতিটা seller-এর sub-order-এ আলাদা charge। ঢাকার ভেতরে/বাইরে ভাগ থাকবে না। ভারী পণ্যে ওজন অনুযায়ী বাড়তি (admin ঠিক করবে) | R2 | MS6 | নতুন (owner, 13 December 2026) |
| M19.09 | দোকানের নিয়মের admin setting (/admin/settings/shop): ধাপের charge; একই উপজেলায় কম charge (চালু/বন্ধ, শুরুতে বন্ধ, ৳৩০); charge প্রতি seller-এর অর্ডারে একবার না প্রতিটা পণ্যে (শুরুতে একবার); ফ্রি delivery (চালু/বন্ধ, শুরুতে বন্ধ, ৳১০০০ থেকে); category অনুযায়ী সবচেয়ে বড় বিক্রির এলাকা (M15.13); seller এলাকা ছোট করতে পারবে কি না (শুরুতে পারবে); যানবাহন listing fee (চালু/বন্ধ, শুরুতে বন্ধ, ৳৫০০, ৩০ দিন; M15.14)। বড় এলাকার charge ছোট এলাকার চেয়ে কম রাখা যাবে না। সংরক্ষণ করলেই দোকান, ব্যাগ আর checkout নতুন নিয়মে চলে; "শুরুর মানে ফেরান" বোতাম থাকবে | R2 | MS6 | নতুন (owner, 13 December 2026) |

**মূল নিয়ম:**

- কোন পণ্য courier নেবে না আর ওজনের সীমা কত, তা প্রতিটা courier অনুযায়ী রাখা হবে।
- **এলাকা আর charge (owner, 13 December 2026):** প্রতিটা listing-এর বিক্রির এলাকা আছে (M15.13); ক্রেতার ঠিকানা সেই এলাকার বাইরে হলে order নেওয়া যাবে না। এলাকা মেলানো হবে M03 location-এর জেলা আর বিভাগ দিয়ে। Charge-এর ধাপ নিজ জেলা / নিজ বিভাগ / সারা দেশ (M19.08), admin বদলাতে পারবে।
- এক order-এ কয়েকজন seller থাকলে প্রতিটা seller-এর অংশ আলাদা মেলানো হবে; যে অংশ ক্রেতার এলাকায় যায় না, সেটা checkout-এর আগে সরাতে বলা হবে।
- **নিয়ম admin-এর হাতে (owner, 13 December 2026):** একই উপজেলায় কম charge, charge একবার না প্রতিটা পণ্যে, ফ্রি delivery-র সীমা, category-র বিক্রির এলাকা আর যানবাহন listing fee, সব admin setting (M19.09) থেকে বদলানো যাবে। শুরুর মান: ৳৫০/১০০/১৫০, প্রতি seller-এর অর্ডারে একবার, বাকি সব বন্ধ। ফ্রি delivery-র হিসাব প্রতিটা seller-এর অংশ ধরে।
- বালাইনাশক খাবার বা পশুখাদ্যের সাথে একসাথে পাঠানো যাবে না।

### M20 · Review, Support & Dispute

আস্থা ও অভিযোগ নিষ্পত্তি

- **Release:** R2
- **Actor:** Buyer, Seller, Platform admin (support)
- **নির্ভরতা:** M01 Account & Authentication, M17 Cart, Checkout & Order

| ID | Sub-module | Release | Milestone | v4 |
|---|---|---|---|---|
| M20.01 | Complaint ticket | R2 | MS6 |  |
| M20.02 | Dispute ও return approval | R2 | MS7 |  |
| M20.03 | Verified review/rating | R2 | MS9 |  |
| M20.04 | Buyer–seller chat | R2 | MS9 |  |

**মূল নিয়ম:**

- COD marketplace চালু হওয়ার সময় (MS6) থেকেই complaint করা যাবে, ৭২ ঘণ্টার timer সহ।
- আসল review platform গোপনে মুছতে পারবে না।

### M21 · Promotion

Offer ও প্রচার

- **Release:** R2
- **Actor:** Seller, Platform admin
- **নির্ভরতা:** M16 Storefront & Catalog, M17 Cart, Checkout & Order

| ID | Sub-module | Release | Milestone | v4 |
|---|---|---|---|---|
| M21.01 | Coupon | R2 | MS9 |  |
| M21.02 | Offer | R2 | MS9 |  |
| M21.03 | Featured listing | R2 | MS9 |  |

## ঘ. Vertical: কৃষি

### M05 · Farm & Land

Farm ও জমির তথ্য

- **Release:** R1
- **Actor:** Farmer, Staff
- **নির্ভরতা:** M02 Business & Permission, M03 Location, M04 Master Data, M33 Asset Register

| ID | Sub-module | Release | Milestone | v4 |
|---|---|---|---|---|
| M05.01 | Farm profile | R1 | MS2 |  |
| M05.02 | Plot: পরিমাণ, unit, location (M33 asset, type = land) | R1 | MS2 | নিয়ম যোগ |
| M05.03 | নিজস্ব / লিজ / বর্গা (ভাগের হিসাব) | R1 | MS2 |  |
| M05.04 | ছবি ও document (M34 ব্যবহার করে) | R1 | MS2 | নিয়ম যোগ |

### M06 · Crop Cycle & Activity

মৌসুমভিত্তিক চাষ ও কাজের record

- **Release:** R1
- **Actor:** Farmer, Staff
- **নির্ভরতা:** M04 Master Data, M05 Farm & Land, M09 Inventory, M41 Operation, Activity ও Schedule

| ID | Sub-module | Release | Milestone | v4 |
|---|---|---|---|---|
| M06.01 | Season plan, crop cycle (M41 operation), status workflow | R1 | MS2 | নিয়ম যোগ |
| M06.02 | জমি প্রস্তুতি, বপন, সেচ, সার, বালাইনাশক activity (M41 activity log) | R1 | MS2 | নিয়ম যোগ |
| M06.03 | Stock থেকে input ব্যবহার → auto stock-out ও খরচ | R1 | MS3 |  |
| M06.04 | Crop calendar (M41 schedule), reminder, planned vs actual | R1 | MS2 | নিয়ম যোগ |

**মূল নিয়ম (v4):**

- Crop cycle একটা M41 operation (type = crop cycle)। তাই crop cycle-এর খরচ ও লাভ ledger line-এর `operation_id` থেকে আসবে, আলাদা হিসাব রাখতে হবে না।

### M07 · Labor & Machinery

শ্রমিক, মজুরি ও যন্ত্রের খরচ

- **Release:** R1
- **Actor:** Farmer, Staff
- **নির্ভরতা:** M05 Farm & Land, M06 Crop Cycle & Activity, M13 Accounting & Finance, M33 Asset Register

| ID | Sub-module | Release | Milestone | v4 |
|---|---|---|---|---|
| M07.01 | শ্রমিক তালিকা (M10 party, role: শ্রমিক) | R1 | MS2 |  |
| M07.02 | হাজিরা ও মজুরি | R1 | MS2 |  |
| M07.03 | অগ্রিম ও বাকি মজুরি | R1 | MS3 |  |
| M07.04 | Machinery ভাড়া ও খরচ; নিজের যন্ত্র M33 asset হিসেবে | R1 | MS2 | নিয়ম যোগ |

M79 HR ও Payroll চালু থাকলে M07.02 আর M07.03 তার হাজিরা ও অগ্রিমের table ব্যবহার করবে (M79-এর "মূল নিয়ম" দেখুন)।

### M08 · Harvest

ফসল সংগ্রহ ও stock-এ নেওয়া

- **Release:** R1
- **Actor:** Farmer, Staff
- **নির্ভরতা:** M06 Crop Cycle & Activity, M09 Inventory, M13 Accounting & Finance

| ID | Sub-module | Release | Milestone | v4 |
|---|---|---|---|---|
| M08.01 | Harvest entry, grade/quality | R1 | MS2 |  |
| M08.02 | Lot তৈরি → auto stock-in | R1 | MS3 |  |
| M08.03 | Storage location | R1 | MS2 |  |
| M08.04 | Yield ও crop-wise cost | R1 | MS3 |  |
| M08.05 | ফসলের অন্য ব্যবহার: নিজে খাওয়া, বীজ রাখা, জমির মালিকের ভাগ, দান, নষ্ট | R1 | MS3 |  |

**মূল নিয়ম:**

- এক crop cycle-এ একাধিক harvest হতে পারে।
- বিক্রি ছাড়া অন্য কারণে ফসল কমলে, কারণসহ stock-out entry দিতে হবে।

### M27 · AI কৃষি পরামর্শ

রোগ শনাক্ত ও পরামর্শ; M36-এর AI gateway ব্যবহার করবে

- **Release:** R4
- **Actor:** Farmer, Agronomy expert
- **নির্ভরতা:** M04 Master Data, M06 Crop Cycle & Activity, M36 AI Assistant

| ID | Sub-module | Release | Milestone | v4 |
|---|---|---|---|---|
| M27.01 | ছবি দেখে রোগের প্রাথমিক ধারণা | R4 | পরে | release R3 → R4 |
| M27.03 | যাচাই করা কৃষি তথ্যভান্ডার | R4 | পরে | release R3 → R4 |
| M27.04 | Expert-এর কাছে পাঠানো | R4 | পরে | release R3 → R4 |

M27.02 (বাংলা voice assistant) M36.02-তে সরানো হয়েছে।

### M28 · আবহাওয়া ও Crop Alert

আবহাওয়া ও সময়মতো সতর্কতা

- **Release:** R4
- **Actor:** Farmer
- **নির্ভরতা:** M03 Location, M06 Crop Cycle & Activity, M22 Notification

| ID | Sub-module | Release | Milestone | v4 |
|---|---|---|---|---|
| M28.01 | Forecast integration | R4 | পরে | release R3 → R4 |
| M28.02 | Crop calendar alert (SMS/push) | R4 | পরে | release R3 → R4 |

### M29 · বাজার দর / হাট দর

এলাকাভিত্তিক বাজার দাম

- **Release:** R4
- **Actor:** Farmer, Buyer, Platform admin
- **নির্ভরতা:** M03 Location, M04 Master Data

| ID | Sub-module | Release | Milestone | v4 |
|---|---|---|---|---|
| M29.01 | দাম সংগ্রহ | R4 | পরে | release R3 → R4 |
| M29.02 | এলাকাভিত্তিক দাম ও trend | R4 | পরে | release R3 → R4 |

### M30 · গবাদি পশু ও মাছ চাষ

চাহিদা যাচাই করার পরে সিদ্ধান্ত

- **Release:** R4
- **Actor:** Farmer
- **নির্ভরতা:** M05 Farm & Land

| ID | Sub-module | Release | Milestone | v4 |
|---|---|---|---|---|
| M30.01 | চাহিদা যাচাই | R4 | পরে | release R3 → R4 |
| M30.02 | পশু/পুকুর, খাদ্য, চিকিৎসা, উৎপাদন record | R4 | পরে | release R3 → R4 |

## ঙ. Vertical: Transport (প্রাথমিক; DISC-12-এর পরে চূড়ান্ত)

CNG, auto-rickshaw, ইজিবাইক, rent-a-car, truck ও bus-এর মালিকদের জন্য। Sub-module-গুলো প্রাথমিক; owner-দের সাক্ষাৎকার (DISC-12) নেওয়ার পরে বদলাতে পারে।

### M37 · Vehicle & Driver

গাড়ি, driver ও তাদের document

- **Release:** R3
- **Actor:** Transport owner, Staff
- **নির্ভরতা:** M10 Party, M33 Asset Register, M34 Documents & Expiry, M41 Operation, Activity ও Schedule

| ID | Sub-module | Release | Milestone | v4 |
|---|---|---|---|---|
| M37.01 | গাড়ির profile (M33 asset, type = vehicle): ধরন (CNG, auto, ইজিবাইক, bike, car, micro, bus, truck), registration নম্বর | R3 | MS10 | নতুন |
| M37.02 | Driver profile ও KYC: NID, driving license, জামিনদার, ছবি (encrypted) | R3 | MS10 | নতুন |
| M37.03 | Driver ও গাড়ির assignment, shift | R3 | MS10 | নতুন |
| M37.04 | গাড়ির document ও মেয়াদ (M34: fitness, tax token, insurance, route permit) | R3 | MS10 | নতুন |
| M37.05 | Service, parts ও মেরামতের খরচ (M33.03, M09) | R3 | MS11 | নতুন |
| M37.06 | দুর্ঘটনা ও জরিমানা (M41 activity): ছবি, খরচ ledger-এ, driver-এর দায় | R3 | MS11 | নতুন |

### M38 · Daily Collection (জমা ও আদায়)

Driver-এর দৈনিক জমা, বাকি ও ছাড়

- **Release:** R3
- **Actor:** Transport owner, Staff, Driver (শুধু দেখা, প্রস্তাব)
- **নির্ভরতা:** M13 Accounting & Finance, M22 Notification, M37 Vehicle & Driver, M41 Operation, Activity ও Schedule

| ID | Sub-module | Release | Milestone | v4 |
|---|---|---|---|---|
| M38.01 | Driver অনুযায়ী দৈনিক target: নির্দিষ্ট বা পরিবর্তনশীল (M41 schedule) | R3 | MS10 | নতুন |
| M38.02 | দিনের তালিকা থেকে দ্রুত জমা entry; SMS ও print receipt | R3 | MS10 | নতুন |
| M38.03 | বাকি পরের দিনে carry forward; জমা না দিলে পুরো দিনের বাকি | R3 | MS10 | নতুন |
| M38.04 | ছাড় ও আদায়-অযোগ্য ঘোষণা (ledger-এ আলাদা লাইন; G4) | R3 | MS10 | নতুন |
| M38.05 | পেছনের তারিখের entry চিহ্নিত ও audit log | R3 | MS10 | নতুন |
| M38.06 | Driver ledger ও বাকি report; driver নিজের হিসাব দেখবে (প্রস্তাব) | R3 | MS11 | নতুন |

**মূল নিয়ম:**

- হিসাব কীভাবে হবে তা Plan §৬ "Transport-এর হিসাব"-এ আছে, হিসাবরক্ষকের অনুমোদন সাপেক্ষে।
- জমা entry offline-এ দেওয়া যাবে। একই দিনে একজন driver একাধিকবার জমা দিতে পারবে।
- AI entry (M36.02) এখানেও কাজ করবে, যেমন "রহিম ৭০০ দিল, ২০০ বাকি"।
- নির্দিষ্ট target-এর দিনে দিনের শুরুর পাওনা M41.03-এর schedule তৈরি করবে, আর জমা সেই পাওনা কমাবে। জমা একটা M13.12 voucher।

### M39 · Rent ও Trip

Rent-a-car-এর ভাড়া ও truck/bus-এর trip হিসাব

- **Release:** R3
- **Actor:** Transport owner, Staff
- **নির্ভরতা:** M10 Party, M13 Accounting & Finance, M37 Vehicle & Driver, M41 Operation, Activity ও Schedule

| ID | Sub-module | Release | Milestone | v4 |
|---|---|---|---|---|
| M39.01 | ভাড়ার booking (ঘণ্টা বা দিন), customer, অগ্রিম ও security deposit | R3 | MS11 | নতুন |
| M39.02 | গাড়ি দেওয়া-নেওয়ার checklist: odometer, তেল, ছবি | R3 | MS11 | নতুন |
| M39.03 | ভাড়ার invoice, আদায় ও deposit ফেরত | R3 | MS11 | নতুন |
| M39.04 | Truck/bus trip হিসাব: ভাড়া (trip বা টন অনুযায়ী), চালান নম্বর, trip-এর খরচ ও লাভ | R3 | MS11 | নতুন |

**মূল নিয়ম:**

- Security deposit আয় নয়। এটা ফেরত দিতে হবে এমন দেনা হিসেবে থাকবে।
- ভাড়ার booking আর truck/bus-এর trip দুটোই M41 operation। তাই প্রতিটা booking বা trip-এর লাভ ledger line-এর `operation_id` থেকে আসবে।

### M40 · Fleet Add-on

চাহিদা যাচাই করার পরে সিদ্ধান্ত

- **Release:** R4
- **Actor:** Transport owner
- **নির্ভরতা:** M37 Vehicle & Driver, M38 Daily Collection

| ID | Sub-module | Release | Milestone | v4 |
|---|---|---|---|---|
| M40.01 | GPS partner integration: live location ও আগের পথ (partner-এর API ও চুক্তি) | R4 | পরে | নতুন |
| M40.02 | তেলের log ও mileage | R4 | পরে | নতুন |
| M40.03 | City bus: দৈনিক sheet, supervisor-এর টিকিট বিক্রি, মালিকদের মধ্যে আয় ভাগ | R4 | পরে | নতুন |
| M40.04 | EV charging garage: battery charging-এর বিল | R4 | পরে | নতুন |

## ঙ১. Vertical: সেবা (প্রাথমিক; সাক্ষাৎকারের পরে চূড়ান্ত)

Salon, laundry, travel agency, ঠিকাদার, printing press আর freelancer বা IT agency-র জন্য। এদের বেশিরভাগ তথ্য Core-এর table-এই বসে: গ্রাহক = party (M10), কাজ বা order = operation (M41), বিল = voucher (M13), কিস্তি ও reminder = schedule (M41.03)। নতুন vertical যোগ করার শর্ত (Plan §১) মেনে তবেই build হবে।

### M42 · Salon ও Beauty Parlour

সেবার বিল, appointment আর staff-এর commission

- **Release:** R4
- **Actor:** Salon owner, Staff
- **নির্ভরতা:** M10 Party, M13 Accounting & Finance, M14 Shop / POS, M22 Notification, M41 Operation, Activity ও Schedule

| ID | Sub-module | Release | Milestone | v4 |
|---|---|---|---|---|
| M42.01 | সেবার তালিকা ও দাম: চুল কাটা, facial, bridal package; সময়কাল | R4 | পরে | নতুন (v4.1) |
| M42.02 | Appointment ও serial: আগাম booking, walk-in queue, staff অনুযায়ী slot (M41 operation) | R4 | পরে | নতুন (v4.1) |
| M42.03 | সেবার বিল (M14 POS), package ও membership card | R4 | পরে | নতুন (v4.1) |
| M42.04 | Staff commission: সেবা অনুযায়ী % বা নির্দিষ্ট টাকা, মাসিক হিসাব | R4 | পরে | নতুন (v4.1) |
| M42.05 | Cosmetics-এর stock ও সেবায় ব্যবহারের হিসাব (M09) | R4 | পরে | নতুন (v4.1) |
| M42.06 | গ্রাহকের সেবার ইতিহাস ও reminder SMS (M22) | R4 | পরে | নতুন (v4.1) |

### M43 · Laundry ও Dry Cleaning

কাপড় গ্রহণ, tag, প্রস্তুতের অবস্থা আর delivery

- **Release:** R4
- **Actor:** Laundry owner, Staff
- **নির্ভরতা:** M10 Party, M13 Accounting & Finance, M14 Shop / POS, M22 Notification, M41 Operation, Activity ও Schedule

| ID | Sub-module | Release | Milestone | v4 |
|---|---|---|---|---|
| M43.01 | কাপড় গ্রহণ: item অনুযায়ী tag নম্বর, কাজের ধরন (ধোয়া, ইস্ত্রি, dry wash), ছবি | R4 | পরে | নতুন (v4.1) |
| M43.02 | Item অনুযায়ী দামের তালিকা ও জরুরি delivery-র charge | R4 | পরে | নতুন (v4.1) |
| M43.03 | Order-এর অবস্থা: গ্রহণ → কাজ চলছে → প্রস্তুত → delivery (M41) | R4 | পরে | নতুন (v4.1) |
| M43.04 | বাসা থেকে pickup ও home delivery | R4 | পরে | নতুন (v4.1) |
| M43.05 | অগ্রিম, বাকি, আর হারানো বা নষ্ট কাপড়ের ক্ষতিপূরণ | R4 | পরে | নতুন (v4.1) |
| M43.06 | কাপড় প্রস্তুত হলে গ্রাহককে SMS (M22) | R4 | পরে | নতুন (v4.1) |

### M44 · Travel Agency, হজ্জ ও ওমরাহ

Package, যাত্রী, কিস্তি আর ticket বিক্রির হিসাব

- **Release:** R4
- **Actor:** Agency owner, Staff
- **নির্ভরতা:** M10 Party, M13 Accounting & Finance, M22 Notification, M34 Documents & Expiry, M41 Operation, Activity ও Schedule

| ID | Sub-module | Release | Milestone | v4 |
|---|---|---|---|---|
| M44.01 | Package: হজ্জ, ওমরাহ, tour; দাম, তারিখ, seat সংখ্যা | R4 | পরে | নতুন (v4.1) |
| M44.02 | যাত্রীর profile ও document: passport, visa, টিকার মেয়াদ (M34; encrypted) | R4 | পরে | নতুন (v4.1) |
| M44.03 | Booking ও কিস্তিতে টাকা জমা (M13.10) | R4 | পরে | নতুন (v4.1) |
| M44.04 | Air ticket বিক্রি: কেনা দাম, বিক্রির দাম, airline বা consolidator-এর কাছে দেনা | R4 | পরে | নতুন (v4.1) |
| M44.05 | Package অনুযায়ী লাভ-ক্ষতি; বাতিল ও refund | R4 | পরে | নতুন (v4.1) |
| M44.06 | যাত্রার তারিখ আর document-এর মেয়াদের reminder | R4 | পরে | নতুন (v4.1) |

**মূল নিয়ম:**

- হজ্জ ও ওমরাহ agency-র license আর ticket বিক্রির শর্ত আইনজীবীর কাছে যাচাই করতে হবে।
- Passport ও visa-র তথ্য personal data (Audit A-04); যতটুকু দরকার ততটুকুই রাখা হবে।

### M45 · Construction Contractor (ঠিকাদার)

Project বা site অনুযায়ী খরচ, শ্রমিক আর running bill

- **Release:** R4
- **Actor:** Contractor, Site manager
- **নির্ভরতা:** M09 Inventory, M10 Party, M13 Accounting & Finance, M33 Asset Register, M41 Operation, Activity ও Schedule

| ID | Sub-module | Release | Milestone | v4 |
|---|---|---|---|---|
| M45.01 | Project ও site: কাজের নাম, client, চুক্তির মূল্য, শুরু ও শেষ (M41 operation) | R4 | পরে | নতুন (v4.1) |
| M45.02 | Site অনুযায়ী খরচ: material, শ্রমিক, যন্ত্রের ভাড়া (ledger-এর operation dimension) | R4 | পরে | নতুন (v4.1) |
| M45.03 | শ্রমিকের হাজিরা ও দৈনিক মজুরি; সর্দারের মাধ্যমে ঠিকা শ্রমিক | R4 | পরে | নতুন (v4.1) |
| M45.04 | Site অনুযায়ী material stock ও site-এ পাঠানো (M09) | R4 | পরে | নতুন (v4.1) |
| M45.05 | Running bill, client-এর payment, জামানত (retention) ও security money | R4 | পরে | নতুন (v4.1) |
| M45.06 | Project অনুযায়ী লাভ-ক্ষতি | R4 | পরে | নতুন (v4.1) |

**মূল নিয়ম:** সরকারি কাজের বিল থেকে উৎসে কাটা VAT ও AIT কীভাবে ধরা হবে, তা হিসাবরক্ষক ঠিক করবেন।

### M46 · Printing Press

Job order, খরচের হিসাব আর কাগজের stock

- **Release:** R4
- **Actor:** Press owner, Staff
- **নির্ভরতা:** M09 Inventory, M10 Party, M13 Accounting & Finance, M41 Operation, Activity ও Schedule

| ID | Sub-module | Release | Milestone | v4 |
|---|---|---|---|---|
| M46.01 | Job order: কাজের ধরন, size, কাগজ, রং, পরিমাণ, delivery-র তারিখ (M41) | R4 | পরে | নতুন (v4.1) |
| M46.02 | Job অনুযায়ী দামের হিসাব (quotation, M12.07 দিয়ে): কাগজ, plate, কালি, মজুরি | R4 | পরে | নতুন (v4.1) |
| M46.03 | অগ্রিম, proof অনুমোদন ও delivery | R4 | পরে | নতুন (v4.1) |
| M46.04 | কাগজ ও কালির stock: ream ও sheet একক (M09) | R4 | পরে | নতুন (v4.1) |
| M46.05 | বাইরে করানো কাজ (binding, lamination) ও তাদের দেনা | R4 | পরে | নতুন (v4.1) |

### M47 · Freelancer ও IT Agency

Client, project, invoice আর বিদেশি আয়

- **Release:** R4
- **Actor:** Freelancer, Agency owner
- **নির্ভরতা:** M10 Party, M13 Accounting & Finance, M34 Documents & Expiry, M41 Operation, Activity ও Schedule

| ID | Sub-module | Release | Milestone | v4 |
|---|---|---|---|---|
| M47.01 | Client ও project: নির্দিষ্ট দাম বা ঘণ্টা অনুযায়ী (M41 operation) | R4 | পরে | নতুন (v4.1) |
| M47.02 | Invoice ও আদায়; বিদেশি মুদ্রা (USD) আর টাকায় রূপান্তরের হার | R4 | পরে | নতুন (v4.1) |
| M47.03 | Marketplace (Upwork, Fiverr) fee ও withdrawal fee আলাদা খরচ হিসেবে | R4 | পরে | নতুন (v4.1) |
| M47.04 | Team member ও subcontractor-এর পারিশ্রমিক | R4 | পরে | নতুন (v4.1) |
| M47.05 | Client-এর domain ও hosting renewal-এর reminder (M34, M41.03) | R4 | পরে | নতুন (v4.1) |
| M47.06 | Project অনুযায়ী লাভ; remittance আয়ের তথ্য (কর ছাড় কর পরামর্শক যাচাই করবেন) | R4 | পরে | নতুন (v4.1) |

### M84 · Garage ও Workshop

গ্রাহকের গাড়ির ইতিহাস, job card, parts আর মজুরি মিলিয়ে বিল, মেকানিকের কাজ

- **Release:** R4
- **Actor:** মালিক, মেকানিক, Staff
- **নির্ভরতা:** M09 Inventory, M10 Party, M12 Sales, M34 Documents & Expiry, M41 Operation, Activity ও Schedule

| ID | Sub-module | Release | Milestone | v4 |
|---|---|---|---|---|
| M84.01 | গ্রাহকের গাড়ি: registration নম্বর, ধরন (bike, CNG, car, truck), model, km; গাড়ি অনুযায়ী আগের সব কাজ | R4 | পরে | নতুন (v4.5) |
| M84.02 | Job card (M41 operation): সমস্যা, আনুমানিক খরচ, গ্রাহকের সম্মতি, কাজের অবস্থা, গাড়ি ফেরত | R4 | পরে | নতুন (v4.5) |
| M84.03 | Parts (M09) আর মজুরি মিলিয়ে বিল (M12); বাইরের দোকান থেকে আনা parts-এর দাম বিলে যোগ | R4 | পরে | নতুন (v4.5) |
| M84.04 | মেকানিক অনুযায়ী কাজ আর মজুরি বা কমিশন; কমিশনের ধরন owner-এর setting: নির্দিষ্ট টাকা না শতাংশ, অঙ্ক owner টাইপ করবে (যেমন ৫, ১০ বা ১৫%) | R4 | পরে | নতুন (v4.5) |
| M84.05 | কাজের warranty (M34) আর পরের service-এর reminder, তারিখ বা km ধরে (M41.03, M22) | R4 | পরে | নতুন (v4.5) |

**মূল নিয়ম:** নিজের গাড়ির হিসাব Transport (M37) দিয়ে, অন্যের গাড়ি মেরামত এই module দিয়ে। বাসার জিনিস মেরামত "মেরামত ও হোম সার্ভিস" ধরনে থাকবে। মেকানিকের কমিশন (owner-এর সিদ্ধান্ত, 13 December 2026): প্রতিটা business-এর setting-এ ধরন বেছে নেবে, নির্দিষ্ট টাকা না শতাংশ, আর অঙ্কটা নিজে টাইপ করবে (যেমন ৫, ১০ বা ১৫%)। পরে আলাদা করে কিছু যোগ করতে হবে না।

## ঙ২. Vertical: সমিতি ও প্রতিষ্ঠান (প্রাথমিক; সাক্ষাৎকারের পরে চূড়ান্ত)

মসজিদ, সমিতি বা সমবায়, apartment-এর মালিক সমিতি আর club, NGO বা trust-এর জন্য। চারটাতেই সদস্য আর নিয়মিত চাঁদা লাগে, তাই Plan-এর "দুবার দরকার হলে তবেই generic" নিয়মে সদস্য = party (M10) আর চাঁদা = schedule (M41.03) হবে; নতুন table নয়। Fund অনুযায়ী আলাদা হিসাব ledger-এর dimension দিয়ে হবে।

### M48 · মসজিদ ব্যবস্থাপনা

দান, চাঁদা, বেতন, খরচ আর স্বচ্ছ হিসাব

- **Release:** R4
- **Actor:** কমিটি, হিসাবরক্ষক
- **নির্ভরতা:** M10 Party, M13 Accounting & Finance, M22 Notification, M33 Asset Register, M35 QR ও Public Page, M41 Operation, Activity ও Schedule

| ID | Sub-module | Release | Milestone | v4 |
|---|---|---|---|---|
| M48.01 | কমিটি, সদস্য ও দাতার তালিকা | R4 | পরে | নতুন (v4.1) |
| M48.02 | দান ও চাঁদা আদায়: মাসিক চাঁদা, জুমার দানবাক্স, বিশেষ দান; রসিদ | R4 | পরে | নতুন (v4.1) |
| M48.03 | ইমাম, মুয়াজ্জিন ও খাদেমের বেতন | R4 | পরে | নতুন (v4.1) |
| M48.04 | খরচ: বিদ্যুৎ, পানি, মেরামত (নিয়মিত বিল M13.13 দিয়ে); নির্মাণ বা সংস্কার project (M41) | R4 | পরে | নতুন (v4.1) |
| M48.05 | Fund আলাদা রাখা: সাধারণ, নির্মাণ, যাকাত, এতিম | R4 | পরে | নতুন (v4.1) |
| M48.06 | Public হিসাব: কমিটির অনুমোদনে মাসিক আয়-ব্যয় QR page-এ (M35) | R4 | পরে | নতুন (v4.1) |
| M48.07 | মসজিদের সম্পদ ও ওয়াকফ জমির তালিকা ও দলিল (M33, M34) | R4 | পরে | নতুন (v4.1) |

**মূল নিয়ম:** Public page-এ দাতার নাম শুধু তার সম্মতিতে দেখানো হবে; নাহলে "বেনামী"।

### M49 · সমিতি ও সমবায়

সদস্যের সঞ্চয়, ঋণ, কিস্তি আর লভ্যাংশ

- **Release:** R4
- **Actor:** সমিতির সভাপতি, সম্পাদক, হিসাবরক্ষক; সদস্য (শুধু নিজের হিসাব দেখা, প্রস্তাব)
- **নির্ভরতা:** M10 Party, M13 Accounting & Finance, M22 Notification, M41 Operation, Activity ও Schedule

| ID | Sub-module | Release | Milestone | v4 |
|---|---|---|---|---|
| M49.01 | সদস্য, ভর্তি ফি ও শেয়ার | R4 | পরে | নতুন (v4.1) |
| M49.02 | সাপ্তাহিক বা মাসিক সঞ্চয় জমা, বকেয়া ও জরিমানা | R4 | পরে | নতুন (v4.1) |
| M49.03 | ঋণ: আবেদন, অনুমোদন, কিস্তির schedule, আদায় (M13.10); আইনি যাচাইয়ের পরে চালু | R4 | পরে | নতুন (v4.1) |
| M49.04 | সদস্য অনুযায়ী ledger ও passbook; SMS-এ statement (M22) | R4 | পরে | নতুন (v4.1) |
| M49.05 | বছর শেষে মুনাফা বা লভ্যাংশ বণ্টন | R4 | পরে | নতুন (v4.1) |
| M49.06 | সভা, সিদ্ধান্ত (রেজুলেশন) ও কমিটি | R4 | পরে | নতুন (v4.1) |

**মূল নিয়ম:**

- সদস্যদের কাছ থেকে সঞ্চয় নেওয়া আর ঋণ দেওয়া ক্ষুদ্রঋণ কার্যক্রম হলে MRA-র license লাগতে পারে; নিবন্ধিত সমবায় সমিতির নিয়ম আলাদা। কোনটা কোন সমিতির ক্ষেত্রে খাটে, তা আইনজীবী যাচাই করবেন (নতুন LEG task লাগবে)। যাচাইয়ের আগে M49.03 চালু হবে না।
- Platform কখনো সমিতির টাকা ধরবে না; শুধু হিসাব রাখবে।

### M50 · Apartment Owners' Association (ভবন ব্যবস্থাপনা)

Flat অনুযায়ী service charge, সাধারণ খরচ আর reserve fund

- **Release:** R4
- **Actor:** কমিটি, ম্যানেজার; flat মালিক বা ভাড়াটিয়া (শুধু নিজের বিল দেখা, প্রস্তাব)
- **নির্ভরতা:** M10 Party, M13 Accounting & Finance, M22 Notification, M33 Asset Register, M41 Operation, Activity ও Schedule

| ID | Sub-module | Release | Milestone | v4 |
|---|---|---|---|---|
| M50.01 | Flat, মালিক ও ভাড়াটিয়ার তালিকা (flat = M33 asset) | R4 | পরে | নতুন (v4.1) |
| M50.02 | Flat অনুযায়ী মাসিক service charge, বকেয়া ও জরিমানা | R4 | পরে | নতুন (v4.1) |
| M50.03 | সাধারণ খরচ: গার্ড, পরিচ্ছন্নতা কর্মী, lift, generator, বিদ্যুৎ ও পানি (নিয়মিত বিল M13.13, meter M13.14; বেতন M79) | R4 | পরে | নতুন (v4.1) |
| M50.04 | Reserve fund ও বড় মেরামতের project | R4 | পরে | নতুন (v4.1) |
| M50.05 | Notice ও SMS reminder; সব সদস্যকে মাসিক হিসাব | R4 | পরে | নতুন (v4.1) |
| M50.06 | Gate ও visitor-এর খাতা (পরে, চাহিদা দেখে) | R4 | পরে | নতুন (v4.1) |

### M51 · Club, NGO ও Trust

সদস্যের চাঁদা, দান, project আর বার্ষিক হিসাব

- **Release:** R4
- **Actor:** কমিটি, হিসাবরক্ষক
- **নির্ভরতা:** M10 Party, M13 Accounting & Finance, M22 Notification, M41 Operation, Activity ও Schedule

| ID | Sub-module | Release | Milestone | v4 |
|---|---|---|---|---|
| M51.01 | সদস্য ও মাসিক বা বার্ষিক চাঁদা | R4 | পরে | নতুন (v4.1) |
| M51.02 | দান ও অনুদান: দাতা অনুযায়ী | R4 | পরে | নতুন (v4.1) |
| M51.03 | Project বা অনুষ্ঠান অনুযায়ী খরচ (M41) | R4 | পরে | নতুন (v4.1) |
| M51.04 | Fund অনুযায়ী হিসাব: নির্দিষ্ট কাজের জন্য দেওয়া টাকা আলাদা | R4 | পরে | নতুন (v4.1) |
| M51.05 | বার্ষিক প্রতিবেদন ও audit-এর জন্য export | R4 | পরে | নতুন (v4.1) |

**মূল নিয়ম:** বিদেশি অনুদান নিলে NGO Affairs Bureau-র নিয়ম প্রযোজ্য; এই অংশ আইনজীবী যাচাই করবেন।

## চ. পরের vertical-এর তালিকা (চাহিদা যাচাই সাপেক্ষে)

নতুন vertical যোগ করার শর্ত Plan §১-এ আছে। নিচের তালিকা শুধু ধারণা দেওয়ার জন্য; এখানে কোনো module-এর ID দেওয়া হয়নি।

| Vertical | Core ও Commerce থেকে যা পাবে | নতুন যা লাগবে | মন্তব্য |
|---|---|---|---|
| দোকান (যেকোনো পণ্য) | M09–M14, M13, M36 | পণ্যের generic category set (M04.02) | R2-এর POS দিয়েই প্রায় তৈরি |
| Garage ও workshop (এখন business type, M84) | M09, M10, M13.12, M14, M33, M34, M41 (job card = operation, mechanic = party, warranty = document, service reminder = schedule) | Manifest, commission-এর posting rule, কয়েকটা screen ও report; নতুন table লাগে না | Transport-এর পাশের ব্যবসা; ধাপগুলো Plan §১-এ |
| গাড়ির showroom | M13, M16, M33, M35 | গাড়ি অনুযায়ী ক্রয়-বিক্রয়ের খরচ, import/LC, commission | |
| ঔষধের দোকান (এখন business type, M83) | M09 (lot, expiry), M14, M34 | Drug license, generic নাম | আইনি শর্ত যাচাই লাগবে |
| রেস্টুরেন্ট ও খাবার (এখন business type, M82) | M09, M14 | Table/order, recipe অনুযায়ী stock | |

## ছ. Vertical: ব্যক্তিগত ও পরিবার (প্রাথমিক; সাক্ষাৎকারের পরে চূড়ান্ত)

একজন মানুষ বা একটা পরিবারের নিজের হিসাব। Plan-এ প্রতিটা business আলাদা; এখানে "ব্যক্তিগত" একটা business type, তাই একই account-এ ব্যবসার পাশে নিজের হিসাবও থাকবে (M13.06-এর personal combined view)। স্বাস্থ্য বা টাকার মতো তথ্য encrypted থাকবে, আর কোনো ব্যক্তিগত হিসাব AI-কে পাঠানো হবে user চালু করলে তবেই।

### M52 · Personal Finance

নিজের আয়, খরচ, budget, সঞ্চয় আর ধার

- **Release:** R4
- **Actor:** ব্যক্তি
- **নির্ভরতা:** M10 Party, M13 Accounting & Finance, M22 Notification, M41 Operation, Activity ও Schedule

| ID | Sub-module | Release | Milestone | v4 |
|---|---|---|---|---|
| M52.01 | আয় ও খরচের entry: খাত অনুযায়ী (বাজার, ভাড়া, যাতায়াত, চিকিৎসা, শিক্ষা) | R4 | পরে | নতুন (v4.1) |
| M52.02 | মাসিক budget ও খাত অনুযায়ী সীমা; সীমা পার হলে alert | R4 | পরে | নতুন (v4.1) |
| M52.03 | সঞ্চয়ের লক্ষ্য: DPS, FDR, সঞ্চয়পত্র; মেয়াদের reminder (M41.03) | R4 | পরে | নতুন (v4.1) |
| M52.04 | কাকে ধার দিলাম, কার কাছ থেকে নিলাম; ফেরতের তারিখ (M10 party) | R4 | পরে | নতুন (v4.1) |
| M52.05 | Cash, bank, bKash ও Nagad-এর আলাদা balance আর তাদের মধ্যে transfer | R4 | পরে | নতুন (v4.1) |
| M52.06 | মাসিক ও বার্ষিক report; আয়কর রিটার্নের জন্য export | R4 | পরে | নতুন (v4.1) |

### M53 · Family Budget

পরিবারের যৌথ হিসাব আর সদস্য অনুযায়ী খরচ

- **Release:** R4
- **Actor:** পরিবারের প্রধান, সদস্য
- **নির্ভরতা:** M13 Accounting & Finance, M22 Notification, M41 Operation, Activity ও Schedule, M52 Personal Finance

| ID | Sub-module | Release | Milestone | v4 |
|---|---|---|---|---|
| M53.01 | পরিবার তৈরি ও সদস্য যোগ; কে কী দেখতে আর লিখতে পারবে | R4 | পরে | নতুন (v4.1) |
| M53.02 | যৌথ খরচ আর সদস্য অনুযায়ী খরচ আলাদা | R4 | পরে | নতুন (v4.1) |
| M53.03 | সন্তানের শিক্ষা, চিকিৎসা, উৎসবের মতো খাতে বছরের budget | R4 | পরে | নতুন (v4.1) |
| M53.04 | বিদেশ থেকে আসা remittance ও তার খরচের হিসাব | R4 | পরে | নতুন (v4.1) |
| M53.05 | মাসের শেষে পরিবারের summary | R4 | পরে | নতুন (v4.1) |

### M54 · Mess Management

মেসের meal, বাজার, ভাড়া আর বিল ভাগ

- **Release:** R4
- **Actor:** মেস manager, সদস্য
- **নির্ভরতা:** M10 Party, M13 Accounting & Finance, M22 Notification, M41 Operation, Activity ও Schedule

| ID | Sub-module | Release | Milestone | v4 |
|---|---|---|---|---|
| M54.01 | সদস্য, room ও seat; ভর্তি ও চলে যাওয়ার তারিখ | R4 | পরে | নতুন (v4.1) |
| M54.02 | প্রতিদিনের meal count: সদস্য নিজে বা manager লিখবে; অতিথির meal | R4 | পরে | নতুন (v4.1) |
| M54.03 | বাজারের পালা ও বাজারের খরচ; কে কত টাকা দিল | R4 | পরে | নতুন (v4.1) |
| M54.04 | মাস শেষে meal rate = মোট বাজার ÷ মোট meal; সদস্য অনুযায়ী পাওনা বা ফেরত | R4 | পরে | নতুন (v4.1) |
| M54.05 | ভাড়া, বিদ্যুৎ, গ্যাস, internet, বুয়ার বেতন সমানভাবে বা seat অনুযায়ী ভাগ (বিল আসে M13.13 থেকে, তারপর ভাগ) | R4 | পরে | নতুন (v4.1) |
| M54.06 | সদস্যের হিসাব SMS-এ বা app-এ; manager বদল হলে হিসাব হস্তান্তর | R4 | পরে | নতুন (v4.1) |

### M55 · Landlord ও বাড়িভাড়া

ভাড়াটিয়া, মাসিক ভাড়া, অগ্রিম আর utility বিল

- **Release:** R4
- **Actor:** বাড়িওয়ালা, Caretaker
- **নির্ভরতা:** M10 Party, M13 Accounting & Finance, M22 Notification, M33 Asset Register, M34 Documents & Expiry, M41 Operation, Activity ও Schedule

| ID | Sub-module | Release | Milestone | v4 |
|---|---|---|---|---|
| M55.01 | বাড়ি, flat বা দোকান (M33 asset) আর ভাড়াটিয়া (M10 party) | R4 | পরে | নতুন (v4.1) |
| M55.02 | চুক্তি: ভাড়া, অগ্রিম, বছরে ভাড়া বাড়ার হার, মেয়াদ (M34 document) | R4 | পরে | নতুন (v4.1) |
| M55.03 | মাসিক ভাড়া আদায়, বকেয়া ও রসিদ (SMS বা print) | R4 | পরে | নতুন (v4.1) |
| M55.04 | বিদ্যুৎ, গ্যাস, পানি, service charge আলাদা বিল (flat অনুযায়ী sub-meter M13.14; মাসিক বিল M13.13-এর schedule) | R4 | পরে | নতুন (v4.1) |
| M55.05 | অগ্রিম ফেরতযোগ্য দেনা হিসেবে; চলে যাওয়ার সময় সমন্বয় | R4 | পরে | নতুন (v4.1) |
| M55.06 | মেরামত খরচ ও বাড়ি অনুযায়ী লাভ-ক্ষতি; holding tax-এর reminder | R4 | পরে | নতুন (v4.1) |

**মূল নিয়ম:**

- অগ্রিম আয় নয়, ফেরতযোগ্য দেনা (Plan §৬-এর rent-a-car deposit-এর মতো)।
- ভাড়াটিয়ার NID বা ছবি রাখলে encrypted থাকবে; যতটুকু দরকার ততটুকুই।

### M56 · Personal Assistant

বিল, মেয়াদ, কাজের তালিকা আর reminder এক জায়গায়

- **Release:** R4
- **Actor:** ব্যক্তি
- **নির্ভরতা:** M22 Notification, M34 Documents & Expiry, M36 AI Assistant, M41 Operation, Activity ও Schedule

| ID | Sub-module | Release | Milestone | v4 |
|---|---|---|---|---|
| M56.01 | বিলের তারিখ: বিদ্যুৎ, গ্যাস, internet, স্কুলের বেতন, কিস্তি; আগাম reminder (M13.13-এর template ও reminder ব্যবহার করে) | R4 | পরে | নতুন (v4.1) |
| M56.02 | Document-এর মেয়াদ: NID, passport, driving license, বীমা (M34); শুধু মেয়াদ ও ছবি, নম্বর ঐচ্ছিক ও encrypted | R4 | পরে | নতুন (v4.1) |
| M56.03 | কাজের তালিকা (to-do) ও নিয়মিত কাজ (M41.03 schedule) | R4 | পরে | নতুন (v4.1) |
| M56.04 | জন্মদিন ও বিশেষ দিনের reminder | R4 | পরে | নতুন (v4.1) |
| M56.05 | বাংলায় মুখে বলে reminder বা খরচ লেখা (M36) | R4 | পরে | নতুন (v4.1) |

## জ. Vertical: কৃষি ও প্রাণিসম্পদ (অতিরিক্ত) (প্রাথমিক; সাক্ষাৎকারের পরে চূড়ান্ত)

M30-এ পশু ও মাছের শুধু দুই লাইন আছে। নিচের module-গুলো আলাদা ব্যবসা হিসেবে; M30 যেমন আছে তেমনই থাকবে, চাহিদা যাচাইয়ের পরে এগুলোর সাথে মেলানো হবে।

### M57 · Poultry Farm

Batch অনুযায়ী খাদ্য, মৃত্যু, টিকা আর কেজিপ্রতি খরচ

- **Release:** R4
- **Actor:** খামারি, Staff
- **নির্ভরতা:** M05 Farm & Land, M09 Inventory, M13 Accounting & Finance, M22 Notification, M41 Operation, Activity ও Schedule

| ID | Sub-module | Release | Milestone | v4 |
|---|---|---|---|---|
| M57.01 | Batch বা flock: বাচ্চা তোলার তারিখ, সংখ্যা, জাত (broiler, layer, sonali) (M41 operation) | R4 | পরে | নতুন (v4.1) |
| M57.02 | দৈনিক খাদ্য, পানি, মৃত্যু ও ওজন | R4 | পরে | নতুন (v4.1) |
| M57.03 | টিকা ও ঔষধের schedule ও reminder (M41.03) | R4 | পরে | নতুন (v4.1) |
| M57.04 | ডিম উৎপাদন (layer) ও বিক্রি | R4 | পরে | নতুন (v4.1) |
| M57.05 | Batch অনুযায়ী খরচ, FCR ও কেজিপ্রতি খরচ; বিক্রির পরে লাভ | R4 | পরে | নতুন (v4.1) |
| M57.06 | Feed dealer-এর কাছে বাকি ও দাদন | R4 | পরে | নতুন (v4.1) |

### M58 · Dairy Farm

গাভী অনুযায়ী দুধ, প্রজনন, খাদ্য আর বিক্রি

- **Release:** R4
- **Actor:** খামারি, Staff
- **নির্ভরতা:** M05 Farm & Land, M09 Inventory, M10 Party, M13 Accounting & Finance, M33 Asset Register, M41 Operation, Activity ও Schedule

| ID | Sub-module | Release | Milestone | v4 |
|---|---|---|---|---|
| M58.01 | গাভী ও বাছুরের profile (M33 asset): জাত, বয়স, ছবি, tag | R4 | পরে | নতুন (v4.1) |
| M58.02 | গাভী অনুযায়ী দৈনিক দুধ (সকাল ও বিকাল) | R4 | পরে | নতুন (v4.1) |
| M58.03 | প্রজনন: কৃত্রিম প্রজনন, গর্ভ, বাচ্চা দেওয়ার সম্ভাব্য তারিখ | R4 | পরে | নতুন (v4.1) |
| M58.04 | খাদ্য ও চিকিৎসার খরচ; টিকার reminder | R4 | পরে | নতুন (v4.1) |
| M58.05 | দুধ বিক্রি: দৈনিক গ্রাহক, মিষ্টির দোকান বা সংগ্রহকারী; মাসিক বিল | R4 | পরে | নতুন (v4.1) |
| M58.06 | গাভী অনুযায়ী লাভ-ক্ষতি | R4 | পরে | নতুন (v4.1) |

### M59 · Cattle Fattening (গরু মোটাতাজাকরণ)

কোরবানির জন্য পশু কেনা, পালন আর বিক্রি

- **Release:** R4
- **Actor:** খামারি
- **নির্ভরতা:** M09 Inventory, M10 Party, M13 Accounting & Finance, M33 Asset Register, M41 Operation, Activity ও Schedule

| ID | Sub-module | Release | Milestone | v4 |
|---|---|---|---|---|
| M59.01 | পশু কেনা: হাট, দাম, ওজন, ছবি (M33 asset) | R4 | পরে | নতুন (v4.1) |
| M59.02 | পশু অনুযায়ী খাদ্য, চিকিৎসা ও শ্রমের খরচ | R4 | পরে | নতুন (v4.1) |
| M59.03 | মাসিক ওজন ও বৃদ্ধি | R4 | পরে | নতুন (v4.1) |
| M59.04 | বিক্রি: হাট, online বা খামার থেকে; ক্রেতার অগ্রিম | R4 | পরে | নতুন (v4.1) |
| M59.05 | পশু অনুযায়ী খরচ বনাম বিক্রি | R4 | পরে | নতুন (v4.1) |

### M60 · Feed ও Vet Medicine Shop

পশুখাদ্য আর পশুর ঔষধের দোকান

- **Release:** R4
- **Actor:** দোকানদার, Staff
- **নির্ভরতা:** M09 Inventory, M10 Party, M11 Purchase, M12 Sales, M14 Shop / POS, M34 Documents & Expiry

| ID | Sub-module | Release | Milestone | v4 |
|---|---|---|---|---|
| M60.01 | পশুখাদ্য ও ঔষধ: lot, মেয়াদ, কোম্পানি (M09) | R4 | পরে | নতুন (v4.1) |
| M60.02 | খামারিকে বাকিতে বিক্রি; batch বিক্রির পরে আদায়ের তারিখ | R4 | পরে | নতুন (v4.1) |
| M60.03 | কোম্পানির কাছে dealer-এর দেনা ও target | R4 | পরে | নতুন (v4.1) |
| M60.04 | মেয়াদ শেষ হওয়ার আগে alert | R4 | পরে | নতুন (v4.1) |
| M60.05 | License ও মেয়াদ (M34) | R4 | পরে | নতুন (v4.1) |

**মূল নিয়ম:** পশুর ঔষধ বিক্রির license-এর শর্ত আইনজীবী যাচাই করবেন।

### M61 · Rice Mill ও Cold Storage

ধান থেকে চাল, আর সংরক্ষণের ভাড়া

- **Release:** R4
- **Actor:** মিল বা storage মালিক, Staff
- **নির্ভরতা:** M09 Inventory, M10 Party, M13 Accounting & Finance, M34 Documents & Expiry, M41 Operation, Activity ও Schedule

| ID | Sub-module | Release | Milestone | v4 |
|---|---|---|---|---|
| M61.01 | ধান কেনা ও চাতালে শুকানো; ধান থেকে চাল, কুঁড়া, খুদের হিসাব (M41 operation) | R4 | পরে | নতুন (v4.1) |
| M61.02 | Cold storage: কৃষক অনুযায়ী বস্তা, lot, room; slip নম্বর | R4 | পরে | নতুন (v4.1) |
| M61.03 | বস্তাপ্রতি ভাড়া ও মৌসুম শেষে আদায় | R4 | পরে | নতুন (v4.1) |
| M61.04 | বস্তার বিপরীতে কৃষককে অগ্রিম (licensed lender-এর মাধ্যমে, Softech টাকা দেবে না) | R4 | পরে | নতুন (v4.1) |
| M61.05 | বিদ্যুৎ, শ্রমিক ও মেরামতের খরচ; license (M34) | R4 | পরে | নতুন (v4.1) |

### M85 · মাছ চাষ ও হ্যাচারি

পুকুর বা ঘের অনুযায়ী পোনা, খাদ্য, মাছ ধরা আর বিক্রি; হ্যাচারিতে রেণু ও পোনা

- **Release:** R4
- **Actor:** মাছচাষি, হ্যাচারি মালিক, Staff
- **নির্ভরতা:** M05 Farm & Land, M09 Inventory, M10 Party, M13 Accounting & Finance, M41 Operation, Activity ও Schedule

| ID | Sub-module | Release | Milestone | v4 |
|---|---|---|---|---|
| M85.01 | পুকুর বা ঘের (M05 plot): আয়তন, নিজের না লিজ, লিজের মেয়াদ ও টাকা | R4 | পরে | নতুন (v4.5) |
| M85.02 | চাষের চক্র (M41 operation): পোনা ছাড়ার তারিখ, প্রজাতি, সংখ্যা বা ওজন, কোথা থেকে কেনা | R4 | পরে | নতুন (v4.5) |
| M85.03 | দৈনিক খাদ্য, ঔষধ, চুন ও সার; নমুনা ওজন আর মৃত্যু | R4 | পরে | নতুন (v4.5) |
| M85.04 | মাছ ধরা ও বিক্রি: আড়ত, পাইকার বা খুচরা; আড়তদারের কাছে বাকি ও কমিশন | R4 | পরে | নতুন (v4.5) |
| M85.05 | হ্যাচারি: ব্রুড মাছ, রেণু ও পোনা উৎপাদন আর বিক্রি | R4 | পরে | নতুন (v4.5) |
| M85.06 | চক্র অনুযায়ী খরচ, খাদ্য রূপান্তর হার (FCR), কেজিপ্রতি খরচ ও লাভ | R4 | পরে | নতুন (v4.5) |

**মূল নিয়ম:** M30-এর মাছের লাইন যেমন আছে তেমন থাকবে; আলাদা ব্যবসা হিসেবে মাছ চাষ এই module দিয়ে চলবে (owner, 13 December 2026)। পোনা বা খাদ্যের মান নিয়ে কোনো সরকারি নিয়ম রাখতে হবে কি না, যাচাই সাপেক্ষে।

## ঝ. Vertical: খুচরা দোকান (বিশেষ) (প্রাথমিক; সাক্ষাৎকারের পরে চূড়ান্ত)

সাধারণ দোকান M14 POS দিয়েই চলবে। নিচের দোকানগুলোর এমন কিছু লাগে যা সাধারণ POS-এ নেই।

### M62 · Clothing ও Tailoring

Size ও রঙের stock, আর দর্জির order

- **Release:** R4
- **Actor:** দোকানদার, দর্জি
- **নির্ভরতা:** M09 Inventory, M10 Party, M14 Shop / POS, M22 Notification, M41 Operation, Activity ও Schedule

| ID | Sub-module | Release | Milestone | v4 |
|---|---|---|---|---|
| M62.01 | পণ্যের variant: size, রং, design; variant অনুযায়ী stock | R4 | পরে | নতুন (v4.1) |
| M62.02 | দর্জির order: মাপ (গ্রাহক অনুযায়ী সংরক্ষিত), কাপড়, delivery-র তারিখ (M41) | R4 | পরে | নতুন (v4.1) |
| M62.03 | অগ্রিম, trial ও delivery; প্রস্তুত হলে SMS | R4 | পরে | নতুন (v4.1) |
| M62.04 | দর্জির মজুরি: পিস অনুযায়ী | R4 | পরে | নতুন (v4.1) |
| M62.05 | ঈদ মৌসুমের বিক্রি ও ছাড় | R4 | পরে | নতুন (v4.1) |

### M63 · Mobile ও Electronics Shop

IMEI বা serial, warranty আর মেরামত

- **Release:** R4
- **Actor:** দোকানদার, Technician
- **নির্ভরতা:** M09 Inventory, M10 Party, M14 Shop / POS, M34 Documents & Expiry, M41 Operation, Activity ও Schedule

| ID | Sub-module | Release | Milestone | v4 |
|---|---|---|---|---|
| M63.01 | IMEI বা serial অনুযায়ী stock ও বিক্রি | R4 | পরে | নতুন (v4.1) |
| M63.02 | Warranty: বিক্রির তারিখ, মেয়াদ, কোম্পানির service center (M34) | R4 | পরে | নতুন (v4.1) |
| M63.03 | মেরামতের ticket: সমস্যা, parts, technician, অবস্থা (M41 job) | R4 | পরে | নতুন (v4.1) |
| M63.04 | পুরনো phone কেনা-বেচা ও exchange | R4 | পরে | নতুন (v4.1) |
| M63.05 | কিস্তিতে বিক্রি (M13.10) | R4 | পরে | নতুন (v4.1) |

### M64 · Hardware ও Building Materials

রড, সিমেন্ট, ইট আর ঠিকাদারকে বাকি

- **Release:** R4
- **Actor:** দোকানদার, Staff
- **নির্ভরতা:** M09 Inventory, M10 Party, M11 Purchase, M12 Sales, M14 Shop / POS

| ID | Sub-module | Release | Milestone | v4 |
|---|---|---|---|---|
| M64.01 | একক রূপান্তর: টন ও কেজি, বস্তা, হাজার ইট, ফুট (M04.03) | R4 | পরে | নতুন (v4.1) |
| M64.02 | ঠিকাদার ও গ্রাহককে site অনুযায়ী বাকিতে বিক্রি | R4 | পরে | নতুন (v4.1) |
| M64.03 | Site-এ সরাসরি delivery ও গাড়ি ভাড়া | R4 | পরে | নতুন (v4.1) |
| M64.04 | কোম্পানির দাম পরিবর্তনের log | R4 | পরে | নতুন (v4.1) |
| M64.05 | বড় order-এর quotation (M12.07 দিয়ে) | R4 | পরে | নতুন (v4.1) |

### M65 · Mobile Banking Agent

bKash ও Nagad agent-এর float, cash আর commission

- **Release:** R4
- **Actor:** Agent, Staff
- **নির্ভরতা:** M13 Accounting & Finance, M22 Notification, M41 Operation, Activity ও Schedule

| ID | Sub-module | Release | Milestone | v4 |
|---|---|---|---|---|
| M65.01 | Provider অনুযায়ী e-money float আর হাতের cash আলাদা balance | R4 | পরে | নতুন (v4.1) |
| M65.02 | Cash in ও cash out-এর দৈনিক entry; দিনের শেষে মিলানো | R4 | পরে | নতুন (v4.1) |
| M65.03 | Provider অনুযায়ী commission | R4 | পরে | নতুন (v4.1) |
| M65.04 | Flexiload ও recharge বিক্রি | R4 | পরে | নতুন (v4.1) |
| M65.05 | Float কম হলে alert | R4 | পরে | নতুন (v4.1) |

**মূল নিয়ম:** Agent provider-এর নিয়মে চলে; HisabDali শুধু agent-এর নিজের হিসাব রাখবে, কোনো লেনদেন করবে না বা গ্রাহকের তথ্য নেবে না।

### M66 · Books ও Stationery

অনেক ছোট পণ্য আর স্কুলের মৌসুমি order

- **Release:** R4
- **Actor:** দোকানদার
- **নির্ভরতা:** M09 Inventory, M10 Party, M14 Shop / POS

| ID | Sub-module | Release | Milestone | v4 |
|---|---|---|---|---|
| M66.01 | বই: লেখক, প্রকাশক, শ্রেণি, edition | R4 | পরে | নতুন (v4.1) |
| M66.02 | অনেক ছোট পণ্যের দ্রুত বিক্রি ও barcode (M14.02) | R4 | পরে | নতুন (v4.1) |
| M66.03 | স্কুল বা প্রতিষ্ঠানের order ও বাকি | R4 | পরে | নতুন (v4.1) |
| M66.04 | বছরের শুরুর মৌসুমি stock ও প্রকাশককে ফেরত | R4 | পরে | নতুন (v4.1) |

### M83 · ফার্মেসি (ঔষধের দোকান)

Brand ও generic নাম, batch ও মেয়াদ, পাতা ধরে বিক্রি আর drug license

- **Release:** R4
- **Actor:** দোকানদার, Staff
- **নির্ভরতা:** M09 Inventory, M10 Party, M11 Purchase, M12 Sales, M14 Shop / POS, M34 Documents & Expiry

| ID | Sub-module | Release | Milestone | v4 |
|---|---|---|---|---|
| M83.01 | ঔষধের তালিকা: brand, generic নাম, শক্তি, ধরন (tablet, syrup, injection), কোম্পানি; generic দিয়ে খুঁজে অন্য brand দেখা | R4 | পরে | নতুন (v4.5) |
| M83.02 | Batch ও মেয়াদ (M09 lot): আগে মেয়াদ শেষ হবে এমন batch আগে বিক্রি; মেয়াদ শেষের আগে alert; মেয়াদোত্তীর্ণ batch বিক্রি বন্ধ | R4 | পরে | নতুন (v4.5) |
| M83.03 | বাক্স, পাতা বা পিস ধরে বিক্রি (M04.03 unit); POS-এ দ্রুত বিক্রি (M14) আর thermal printer-এ ছোট রসিদ (M14.02) | R4 | পরে | নতুন (v4.5) |
| M83.04 | কোম্পানি বা ডিস্ট্রিবিউটর থেকে কেনা, তাদের কাছে বাকি; মেয়াদোত্তীর্ণ ঔষধ ফেরত বা বদল | R4 | পরে | নতুন (v4.5) |
| M83.05 | Drug license ও trade license-এর মেয়াদ (M34); ঔষধ সীমাবদ্ধ category, তাই license ও আইনি অনুমতি না আসা পর্যন্ত online দোকানে ঔষধের listing বন্ধ (M15.02, M15.12) | R4 | পরে | নতুন (v4.5) |

**মূল নিয়ম (owner-এর সিদ্ধান্ত, 13 December 2026):** HisabDali শুধু পণ্য বিক্রির হিসাব রাখবে। Prescription বা নিয়ন্ত্রিত ঔষধের আলাদা খাতা থাকবে না; বিক্রিতে POS-এর সাধারণ রসিদই যথেষ্ট। Drug license রাখা আর online-এ ঔষধ listing license ছাড়া বন্ধ থাকার নিয়ম আগের মতোই।

## ঞ. Vertical: খাবার ও আতিথেয়তা (প্রাথমিক; সাক্ষাৎকারের পরে চূড়ান্ত)

নিচের চারটা আলাদা ধরনের ব্যবসা। রেস্টুরেন্ট (M82) 13 December 2026-এ যোগ হয়েছে (owner)।

### M67 · Bakery ও মিষ্টির দোকান

দৈনিক উৎপাদন, নষ্ট আর order

- **Release:** R4
- **Actor:** মালিক, কারিগর
- **নির্ভরতা:** M09 Inventory, M10 Party, M14 Shop / POS, M41 Operation, Activity ও Schedule

| ID | Sub-module | Release | Milestone | v4 |
|---|---|---|---|---|
| M67.01 | Recipe অনুযায়ী কাঁচামালের ব্যবহার (ময়দা, চিনি, দুধ) | R4 | পরে | নতুন (v4.1) |
| M67.02 | দৈনিক উৎপাদন ও বিক্রি; দিনের শেষে নষ্ট বা ফেরত | R4 | পরে | নতুন (v4.1) |
| M67.03 | অনুষ্ঠানের অগ্রিম order ও delivery | R4 | পরে | নতুন (v4.1) |
| M67.04 | দোকান বা outlet-এ supply ও বাকি | R4 | পরে | নতুন (v4.1) |
| M67.05 | কারিগরের মজুরি | R4 | পরে | নতুন (v4.1) |

### M68 · Catering, Decorator ও Community Center

অনুষ্ঠানের booking, অগ্রিম আর hall-এর calendar

- **Release:** R4
- **Actor:** মালিক, Manager
- **নির্ভরতা:** M09 Inventory, M10 Party, M13 Accounting & Finance, M33 Asset Register, M41 Operation, Activity ও Schedule

| ID | Sub-module | Release | Milestone | v4 |
|---|---|---|---|---|
| M68.01 | Hall-এর calendar ও booking: তারিখ, shift, অতিথির সংখ্যা (M41 operation) | R4 | পরে | নতুন (v4.1) |
| M68.02 | Menu বা decoration package ও দাম | R4 | পরে | নতুন (v4.1) |
| M68.03 | অগ্রিম, বাকি ও বাতিলের নিয়ম | R4 | পরে | নতুন (v4.1) |
| M68.04 | অনুষ্ঠান অনুযায়ী খরচ: বাজার, বাবুর্চি, শ্রমিক, ভাড়া করা জিনিস | R4 | পরে | নতুন (v4.1) |
| M68.05 | Decorator-এর জিনিসপত্র (M33 asset) ও ভাড়ায় দেওয়া | R4 | পরে | নতুন (v4.1) |
| M68.06 | অনুষ্ঠান অনুযায়ী লাভ-ক্ষতি | R4 | পরে | নতুন (v4.1) |

### M69 · Hotel, Guest House ও Resort

Room booking, check-in, check-out আর অতিথির বিল

- **Release:** R4
- **Actor:** মালিক, Front desk
- **নির্ভরতা:** M10 Party, M13 Accounting & Finance, M14 Shop / POS, M33 Asset Register, M41 Operation, Activity ও Schedule

| ID | Sub-module | Release | Milestone | v4 |
|---|---|---|---|---|
| M69.01 | Room ও ধরন (M33 asset); দিনভিত্তিক দাম | R4 | পরে | নতুন (v4.1) |
| M69.02 | Booking ও availability calendar (M41) | R4 | পরে | নতুন (v4.1) |
| M69.03 | Check-in, check-out ও অতিথির খাতা | R4 | পরে | নতুন (v4.1) |
| M69.04 | অতিথির বিল: room, খাবার, laundry; অগ্রিম | R4 | পরে | নতুন (v4.1) |
| M69.05 | Online travel agent-এর commission | R4 | পরে | নতুন (v4.1) |
| M69.06 | Occupancy ও আয়ের report | R4 | পরে | নতুন (v4.1) |

**মূল নিয়ম:** অতিথির পরিচয়পত্রের তথ্য রাখার শর্ত আইনজীবী যাচাই করবেন; রাখলে encrypted থাকবে।

### M82 · Restaurant ও খাবারের হোটেল

টেবিল ও order, রান্নাঘরের slip, রেসিপি অনুযায়ী কাঁচামাল আর দিন শেষের হিসাব

- **Release:** R4
- **Actor:** মালিক, Manager, Waiter, Cashier
- **নির্ভরতা:** M09 Inventory, M10 Party, M12 Sales, M14 Shop / POS, M41 Operation, Activity ও Schedule

| ID | Sub-module | Release | Milestone | v4 |
|---|---|---|---|---|
| M82.01 | Menu: খাবার, দাম, পরিমাণ (half, full), category; POS-এর একই item তালিকা (M14) | R4 | পরে | নতুন (v4.5) |
| M82.02 | টেবিল ও order: টেবিলে বসে, parcel বা delivery; রান্নাঘরে order slip (KOT); order বদল ও বাতিল | R4 | পরে | নতুন (v4.5) |
| M82.03 | রেসিপি অনুযায়ী কাঁচামাল: খাবার বিক্রি হলে stock থেকে কাঁচামাল কমে (M09); প্রতি plate-এর খরচ | R4 | পরে | নতুন (v4.5) |
| M82.04 | প্রতিদিনের বাজার কেনা আর নষ্ট বা ফেলে দেওয়া খাবার | R4 | পরে | নতুন (v4.5) |
| M82.05 | বিল: ছাড়, VAT ও service charge (owner-এর setting; service charge নির্দিষ্ট টাকা বা শতাংশ), টেবিল ভাগ করে বিল, cash, card ও bKash; waiter অনুযায়ী বিক্রি আর দিন শেষের হিসাব | R4 | পরে | নতুন (v4.5) |

**মূল নিয়ম:**

- **VAT ও service charge (owner-এর সিদ্ধান্ত, 13 December 2026):** business খোলার সময় বা পরে settings-এ owner ঠিক করবে VAT লাগবে কি না, আর লাগলে কত শতাংশ। Service charge লাগলে owner তার ধরন বেছে নেবে, নির্দিষ্ট টাকা না শতাংশ, আর অঙ্কটা টাইপ করবে (যেমন ৫, ১০ বা ১৫%)। দুটোই প্রতিটা business-এর নিজের setting, বিলে আলাদা লাইনে দেখাবে। HisabDali নিজে কোনো হার ঠিক করে দেবে না।
- খাবার পৌঁছানোর app-এর order আর তাদের কমিশন আলাদা হিসাবে রাখা হবে কি না, খোলা প্রশ্ন।

## ট. Vertical: উৎপাদন ও ছোট শিল্প (প্রাথমিক; সাক্ষাৎকারের পরে চূড়ান্ত)

### M70 · Small Factory (ছোট কারখানা)

কাঁচামাল থেকে পণ্য, উৎপাদন খরচ আর পিস রেটের মজুরি

- **Release:** R4
- **Actor:** মালিক, Supervisor
- **নির্ভরতা:** M09 Inventory, M10 Party, M11 Purchase, M12 Sales, M13 Accounting & Finance, M41 Operation, Activity ও Schedule

| ID | Sub-module | Release | Milestone | v4 |
|---|---|---|---|---|
| M70.01 | পণ্যের উপকরণ তালিকা (BOM): কোন পণ্যে কতটা কাঁচামাল | R4 | পরে | নতুন (v4.1) |
| M70.02 | উৎপাদন order: কাঁচামাল খরচ, উৎপাদিত পণ্য, নষ্ট (M41 operation) | R4 | পরে | নতুন (v4.1) |
| M70.03 | শ্রমিকের হাজিরা ও পিস অনুযায়ী মজুরি | R4 | পরে | নতুন (v4.1) |
| M70.04 | পণ্য অনুযায়ী উৎপাদন খরচ (weighted average, M13.07) | R4 | পরে | নতুন (v4.1) |
| M70.05 | Buyer-এর order ও delivery | R4 | পরে | নতুন (v4.1) |

### M71 · Furniture Workshop

গ্রাহকের order, কাঠের stock আর কারিগর

- **Release:** R4
- **Actor:** মালিক, কারিগর
- **নির্ভরতা:** M09 Inventory, M10 Party, M14 Shop / POS, M41 Operation, Activity ও Schedule

| ID | Sub-module | Release | Milestone | v4 |
|---|---|---|---|---|
| M71.01 | গ্রাহকের order: design, মাপ, কাঠ, দাম, অগ্রিম (M41 job) | R4 | পরে | নতুন (v4.1) |
| M71.02 | কাঠ, বোর্ড ও হার্ডওয়্যারের stock (ঘনফুট একক) | R4 | পরে | নতুন (v4.1) |
| M71.03 | কারিগরের মজুরি: দৈনিক বা কাজ অনুযায়ী | R4 | পরে | নতুন (v4.1) |
| M71.04 | Showroom-এর প্রস্তুত পণ্য বিক্রি ও কিস্তি | R4 | পরে | নতুন (v4.1) |

### M72 · Brick Kiln (ইটভাটা)

মৌসুমি উৎপাদন, কয়লা ও মাটির খরচ আর শ্রমিকের দাদন

- **Release:** R4
- **Actor:** মালিক, Manager
- **নির্ভরতা:** M09 Inventory, M10 Party, M13 Accounting & Finance, M34 Documents & Expiry, M41 Operation, Activity ও Schedule

| ID | Sub-module | Release | Milestone | v4 |
|---|---|---|---|---|
| M72.01 | মৌসুম (M41 operation): কাঁচা ইট তৈরি, পোড়ানো, প্রস্তুত ইট | R4 | পরে | নতুন (v4.1) |
| M72.02 | কয়লা, মাটি ও পরিবহন খরচ | R4 | পরে | নতুন (v4.1) |
| M72.03 | সর্দার ও শ্রমিকের দাদন এবং মৌসুম শেষে সমন্বয় | R4 | পরে | নতুন (v4.1) |
| M72.04 | ইটের শ্রেণি (১ নম্বর, ২ নম্বর, পিকেট) অনুযায়ী stock ও বিক্রি | R4 | পরে | নতুন (v4.1) |
| M72.05 | পরিবেশ ছাড়পত্র ও লাইসেন্সের মেয়াদ (M34) | R4 | পরে | নতুন (v4.1) |

**মূল নিয়ম:** শ্রমিকের দাদন ঋণ হিসেবে লেখা হবে; এর আইনি দিক আইনজীবী দেখবেন।

## ঠ. Vertical: শিক্ষা (প্রাথমিক; সাক্ষাৎকারের পরে চূড়ান্ত)

শিক্ষার্থীদের বেশিরভাগ শিশু, তাই তাদের তথ্য যতটুকু দরকার ততটুকুই রাখা হবে, আর অভিভাবকের সম্মতি লাগবে (Audit A-04)।

### M73 · School ও Madrasa

শিক্ষার্থীর বেতন, বকেয়া, শিক্ষকের বেতন আর পরীক্ষার ফি

- **Release:** R4
- **Actor:** প্রধান শিক্ষক, হিসাবরক্ষক; অভিভাবক (শুধু দেখা, প্রস্তাব)
- **নির্ভরতা:** M10 Party, M13 Accounting & Finance, M22 Notification, M41 Operation, Activity ও Schedule

| ID | Sub-module | Release | Milestone | v4 |
|---|---|---|---|---|
| M73.01 | শিক্ষার্থী, শ্রেণি, শাখা ও অভিভাবক (M10 party) | R4 | পরে | নতুন (v4.1) |
| M73.02 | মাসিক বেতন, ভর্তি ও পরীক্ষার ফি; বকেয়া ও ছাড় | R4 | পরে | নতুন (v4.1) |
| M73.03 | অভিভাবককে SMS-এ বকেয়া ও রসিদ | R4 | পরে | নতুন (v4.1) |
| M73.04 | শিক্ষক ও কর্মচারীর বেতন | R4 | পরে | নতুন (v4.1) |
| M73.05 | খরচ ও দান; লিল্লাহ বোর্ডিং বা এতিমখানার আলাদা fund | R4 | পরে | নতুন (v4.1) |
| M73.06 | শ্রেণি অনুযায়ী আয় ও বকেয়ার report | R4 | পরে | নতুন (v4.1) |

### M74 · Coaching Center

Batch, মাসিক ফি আর উপস্থিতি

- **Release:** R4
- **Actor:** মালিক, শিক্ষক
- **নির্ভরতা:** M10 Party, M13 Accounting & Finance, M22 Notification, M41 Operation, Activity ও Schedule

| ID | Sub-module | Release | Milestone | v4 |
|---|---|---|---|---|
| M74.01 | Batch ও সময়সূচি (M41 schedule) | R4 | পরে | নতুন (v4.1) |
| M74.02 | শিক্ষার্থী ভর্তি ও মাসিক ফি; বকেয়া | R4 | পরে | নতুন (v4.1) |
| M74.03 | উপস্থিতি ও অভিভাবককে SMS | R4 | পরে | নতুন (v4.1) |
| M74.04 | শিক্ষকের সম্মানী: ক্লাস বা শিক্ষার্থী অনুযায়ী | R4 | পরে | নতুন (v4.1) |
| M74.05 | ভাড়া ও অন্যান্য খরচ; batch অনুযায়ী লাভ | R4 | পরে | নতুন (v4.1) |

### M75 · Private Tutor

ছাত্র, মাসিক বেতন আর না পাওয়া টাকা

- **Release:** R4
- **Actor:** গৃহশিক্ষক
- **নির্ভরতা:** M10 Party, M13 Accounting & Finance, M22 Notification, M41 Operation, Activity ও Schedule

| ID | Sub-module | Release | Milestone | v4 |
|---|---|---|---|---|
| M75.01 | ছাত্র ও অভিভাবক; সপ্তাহে কত দিন | R4 | পরে | নতুন (v4.1) |
| M75.02 | মাসিক বেতন ও আদায়; বকেয়া | R4 | পরে | নতুন (v4.1) |
| M75.03 | কোন দিন পড়ানো হলো তার খাতা | R4 | পরে | নতুন (v4.1) |
| M75.04 | বেতনের তারিখে অভিভাবককে নম্র reminder (চালু বা বন্ধ করা যাবে) | R4 | পরে | নতুন (v4.1) |

## ড. Vertical: স্বাস্থ্য (প্রাথমিক; সাক্ষাৎকারের পরে চূড়ান্ত)

রোগীর তথ্য স্বাস্থ্য-তথ্য, তাই সবচেয়ে সংবেদনশীল (Audit A-04)। প্রথম সংস্করণে শুধু serial, বিল ও হিসাব থাকবে; prescription বা রিপোর্ট রাখার আগে আইনজীবী যাচাই করবেন, আর রাখলে encrypted থাকবে।

### M76 · Doctor Chamber

Serial, visit fee আর রোগীর তালিকা

- **Release:** R4
- **Actor:** ডাক্তার, Assistant
- **নির্ভরতা:** M10 Party, M13 Accounting & Finance, M22 Notification, M41 Operation, Activity ও Schedule

| ID | Sub-module | Release | Milestone | v4 |
|---|---|---|---|---|
| M76.01 | রোগীর serial ও appointment; SMS-এ serial নম্বর (M41) | R4 | পরে | নতুন (v4.1) |
| M76.02 | নতুন ও পুরনো রোগীর fee; report দেখানোর fee | R4 | পরে | নতুন (v4.1) |
| M76.03 | দৈনিক আয় ও assistant-এর বেতন | R4 | পরে | নতুন (v4.1) |
| M76.04 | একাধিক chamber-এর আলাদা হিসাব | R4 | পরে | নতুন (v4.1) |

### M77 · Diagnostic Center

Test-এর বিল, ডাক্তারের commission আর রিপোর্ট delivery

- **Release:** R4
- **Actor:** মালিক, Reception, হিসাবরক্ষক
- **নির্ভরতা:** M09 Inventory, M10 Party, M13 Accounting & Finance, M22 Notification, M41 Operation, Activity ও Schedule

| ID | Sub-module | Release | Milestone | v4 |
|---|---|---|---|---|
| M77.01 | Test-এর তালিকা ও দাম | R4 | পরে | নতুন (v4.1) |
| M77.02 | রোগীর বিল, ছাড় ও অগ্রিম | R4 | পরে | নতুন (v4.1) |
| M77.03 | রেফার করা ডাক্তারের commission | R4 | পরে | নতুন (v4.1) |
| M77.04 | Reagent ও kit-এর stock ও মেয়াদ (M09) | R4 | পরে | নতুন (v4.1) |
| M77.05 | রিপোর্ট প্রস্তুত হলে SMS; রিপোর্টের file আইনি যাচাইয়ের পরে | R4 | পরে | নতুন (v4.1) |

### M78 · Vet Clinic

পশুর রেকর্ড, চিকিৎসা আর ঔষধ বিক্রি

- **Release:** R4
- **Actor:** ভেটেরিনারি ডাক্তার
- **নির্ভরতা:** M09 Inventory, M10 Party, M14 Shop / POS, M41 Operation, Activity ও Schedule

| ID | Sub-module | Release | Milestone | v4 |
|---|---|---|---|---|
| M78.01 | মালিক ও পশুর profile: প্রজাতি, বয়স | R4 | পরে | নতুন (v4.1) |
| M78.02 | চিকিৎসার visit ও fee | R4 | পরে | নতুন (v4.1) |
| M78.03 | টিকার schedule ও reminder (M41.03) | R4 | পরে | নতুন (v4.1) |
| M78.04 | ঔষধ বিক্রি (M14) ও খামারে গিয়ে চিকিৎসার charge | R4 | পরে | নতুন (v4.1) |

## কে কোথায় কী পাবে

| Role | Flutter app (একটাই) | Web |
|---|---|---|
| Farmer | Farm, crop, খরচ, stock, বিক্রি, AI entry | Business panel |
| Shop / Supplier | POS, stock, order, document | Business panel |
| Transport owner | গাড়ি, driver, দৈনিক জমা, ভাড়া, trip, খরচ | Business panel |
| Driver (প্রস্তাব) | নিজের জমা ও বাকি দেখা | — |
| সেবার মালিক (salon, laundry, agency, ঠিকাদার, press, freelancer) | Appointment বা job, বিল, খরচ, staff | Business panel |
| সমিতি বা কমিটির হিসাবরক্ষক | চাঁদা, দান, বেতন, খরচ, fund | Business panel |
| সদস্য (প্রস্তাব) | নিজের চাঁদা, সঞ্চয়, বিল বা ঋণ দেখা | — |
| ব্যক্তি বা পরিবার | নিজের আয়-খরচ, budget, মেস, ভাড়া, reminder | — |
| অভিভাবক বা মেসের সদস্য (প্রস্তাব) | শুধু নিজের বকেয়া ও রসিদ দেখা | — |
| Buyer | Browse, order, tracking | Storefront |
| Delivery agent | Task, OTP, cash | — |
| কর্মচারী (প্রস্তাব, M79 চালু থাকলে) | নিজের হাজিরা, ছুটির আবেদন, payslip ও দেনা-পাওনা দেখা | — |
| Platform admin | — | Admin panel (module, billing সহ) |

App-এর menu server থেকে আসবে (M31.05)। User শুধু তার business-এ চালু থাকা module দেখবে।

## Build order

| Milestone | Release | Sub-module |
|---|---|---|
| MS1a | R1 | UI prototype, তিন ভাগে (Plan v4 Delivery approach)। ভাগ ১ website: M24.04 (নীতিমালা), M01.01/02 (login, নিবন্ধন, পাসওয়ার্ড উদ্ধারের পাতা), M16.01/02 (দোকানের পাতা, শুধু দেখার জন্য; পুরো কাজ MS6-এ)। ভাগ ২ dashboard layout: গ্রাহকের ও admin-এর আলাদা layout, menu, top bar, notification (M22.02-এর তালিকা পাতা), M23.03 (dashboard), M01.03 (প্রোফাইল), পাসওয়ার্ড বদল, থিম বদল। ভাগ ৩ CRUD একে একে: M04.03 (একক ও একক বদলের মাপ), M04.02 (ক্যাটাগরি), M04.01 (পণ্য), M02.01 (ব্যবসার তথ্য); প্রতিটার চারটা পাতা আগে, অনুমোদনের পরে সংরক্ষণ, বদলানো ও মুছে ফেলা একসাথে |
| MS1 | R1 | M01.01/02/03/04/05/06, M02 (সব), M03 (সব), M04 (সব), M13.01/11, M22.01, M24.01/02/03, M25.01/07, M26.01/04/06, M31.01/02/03/04/05/06 |
| MS2 | R1 | M05 (সব), M06.01/02/04, M07.01/02/04, M08.01/03, M09.01/02, M13.07, M22.02/03, M25.02/03/05/06, M31.07, M33.01, M34.01, M41 (সব) |
| MS3 | R1 | M06.03, M07.03, M08.02/04/05, M09.03/04, M10 (সব), M11 (সব), M12.01/02/03/04/05, M13.02/03/04/05/06/08/09/12/13/17, M22.06/07, M24.12, M25.04, M26.10, M32.04/08, M33.02 |
| MS4 | R1 | M01.07, M13.14, M23.01/02/03/04/06, M24.04/10, M26.02/03/07/08, M32.09/10, M36.01/02/07/08 |
| MS5 | R2 | M12.06/07/08/09, M13.15/18, M14 (সব), M15.01/02/03, M24.05/11, M32.01/02/03/06/07/11/12/13, M34.02/03/04, M36.03 |
| MS6 | R2 | M09.05, M15.04/05/06/08/09/10/11/12/13, M16.01/02/03/06, M17 (সব), M18.01/02/05/09/10/12, M19.01/02/03/08/09, M20.01, M22.04, M24.06/07, M36.05 |
| MS7 | R2 | M13.16, M15.07, M18.03/04/06/08/11, M20.02, M23.05, M24.08, M26.09, M32.05, M36.04 |
| MS8 | R2 | M18.07, M19.04/05/06/07, M24.09 |
| MS9 | R2 | M15.14, M16.04/05, M20.03/04, M21 (সব), M22.05, M26.05, M35.01/02/03, M79.01–09, M80.01–11/14/16 |
| MS10 | R3 | M13.10/20, M33.03/04, M37.01/02/03/04, M38.01/02/03/04/05, M80.12/13, M81.01–11/14/15 |
| MS11 | R3 | M23.07, M35.04, M36.06, M37.05/06, M38.06, M39 (সব), M80.15, M81.12/13 |
| পরে | R4 | M27.01/03/04, M28 (সব), M29 (সব), M30 (সব), M33.05, M40 (সব), M13.19, M79.10/11, M42–M78, M82–M85 (সব; প্রতিটা vertical Plan §১-এর শর্ত মিললে), M80.17/18, M81.16 |

R3 যদি R2-র আগে শুরু হয়, তাহলে M32 (MS7-এর M32.05 বাদে) ও M34.02/03/04 MS10-এ চলে আসবে।
