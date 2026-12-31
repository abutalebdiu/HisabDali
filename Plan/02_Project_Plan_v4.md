# হিসাবডালি (HisabDali) — Project Plan v4

Draft · 9 December 2026 · ব্র্যান্ড চূড়ান্ত · ১১ ডিসেম্বর ২০২৬ · আগের version: Plan v3 (পুরনো version, repo-তে নেই), Plan v2 (পুরনো version, repo-তে নেই)
সাথের document: [Module ও Sub-module v4](01_Modules_SubModules.md) · [Audit report](00_Audit_Report.md) · [ClickUp tasks (v3)](03_ClickUp_Tasks.csv) · [v3-এর পরিবর্তিত task](04_ClickUp_Changes_v3.csv)

`প্রস্তাব` চিহ্নিত বিষয় অনুমোদন বাকি। আইনি তথ্য প্রাথমিক; উৎস ও যাচাইয়ের মাত্রা Audit report-এ।

Product owner-এর সিদ্ধান্ত (9 December 2026): platform শুধু কৃষির জন্য থাকবে না, সব SME এক জায়গায় আসবে। কৃষি থাকবে প্রথম vertical হিসেবে। v4-এ এই সিদ্ধান্ত বাস্তবায়নের যে গঠন দেওয়া হয়েছে (SME Core, Vertical Pack, Billing, AI layer, Transport), তার পুরোটাই প্রস্তাব।

একই দিনে পরে data model যোগ হয়েছে: ১২টা সার্বজনীন table, column আর JSONB-এর মধ্যে বাছাইয়ের নিয়ম, ledger-এ `operation_id`, আর নতুন Core module M41 (§৭)। এর ছবি, flowchart আর screen-এর খসড়া আছে [Architecture page](architecture/index.html)-এ।

## কাজ শুরুর আগে যে উত্তর লাগবে

| Gate | প্রশ্ন | Task | উত্তর না এলে আটকায় |
|---|---|---|---|
| G1 | Seller-এর টাকা কে ধরবে; platform কি তা নিতে পারবে | LEG-03 (MS0) | ERD-র payment অংশ, M18 |
| G2 | Data কোথায় রাখা যাবে; দেশের বাইরের AI provider-এ ব্যবসার data পাঠানো যাবে কিনা | LEG-04, LEG-12, LEG-14 (MS0) | Hosting, database setup, M36 |
| G3 | বালাইনাশক, সার ও বীজ online বিক্রির শর্ত | LEG-02 (MS0) | M15.02, restricted category |
| G4 | Stock valuation, ফসলের খরচ ও বর্গার নিয়ম; (R3) driver-এর জমা, ছাড় ও আদায়-অযোগ্য পাওনার হিসাব | DISC-10 (MS0); R3-এর অংশ MS10-এর আগে | Ledger ও costing; M38.04 |
| G5 | Commission-এর VAT ও উৎসে কর | LEG-09 (MS5) | MS6 শুরু |
| G6 | Subscription fee-র VAT ও invoice; SMS ও AI credit আগে বিক্রি করার নিয়ম | LEG-13 (SMS-এর অংশ MS3-এর আগে, বাকিটা MS4) | M32.08 SMS বিক্রি (MS3), M32, টাকা নেওয়া শুরু |
| G7 | বাংলা voice আর রসিদের ছবিতে AI কতটা ঠিক কাজ করে, আর খরচ কত (PoC) | DISC-11 (MS0–MS1) | M36.02 MS4-এ থাকবে কিনা |
| G8 | Transport ব্যবসার আসল কাজ, দাম ও pilot owner | DISC-12 (MS10-এর আগে) | R3 শুরু |
| G9 | Business-এর VAT: হার, অব্যাহতি আর মূসক ফর্মের format NBR-এর বর্তমান নিয়মে ঠিক আছে কিনা (VAT পরামর্শক) | নতুন task (MS5-এর আগে) | M13.18 |
| G10 | যাকাত হিসাবের পদ্ধতি (আলেম বা ইসলামি অর্থনীতির বিশেষজ্ঞের যাচাই) | নতুন task (M13.19-এর আগে) | M13.19 |
| G11 | SMS gateway ও masking (provider Bulk SMS BD, সিদ্ধান্ত 13 December 2026): business-এর নামে masking sender ID দেওয়া যাবে কিনা, BTRC-র নিয়ম (transactional ও promotional SMS, পাঠানোর সময়, DND), Bulk SMS BD-র দাম, শর্ত আর বাংলা SMS-এর part গণনা | LEG-05 (MS1); masking-এর অংশ MS3-এর আগে | M22.06, M24.12, M32.08 |

## Product vision

Mobile-first ও বাংলা-first একটি SaaS platform, যেখানে বাংলাদেশের যেকোনো ছোট ও মাঝারি ব্যবসা (SME) এক account-এ হিসাব, stock, staff আর দৈনন্দিন কাজ চালাবে:

- **SME Core সবার জন্য একই:** double-entry হিসাব, বাকি খাতা, stock, কেনা-বেচা, asset, document ও মেয়াদ, SMS, report।
- **Vertical Pack ব্যবসার ধরন অনুযায়ী:** প্রথমে কৃষি, তারপর দোকান (R2-এর POS দিয়ে), তারপর Transport, আর পরে অন্যান্য vertical।
- **AI সবার জন্য:** বাংলায় লিখে বা বলে entry, রসিদের ছবি থেকে entry, আর হিসাব নিয়ে প্রশ্ন।
- **Marketplace:** কৃষক, দোকান ও supplier online-এ বিক্রি করবে; ক্রেতা এলাকা অনুযায়ী পণ্য খুঁজে order করবে, online বা cash on delivery-তে দাম দেবে।

একজন user একাধিক business চালাতে পারবে (যেমন farm আর CNG)। প্রতিটার হিসাব আলাদা থাকবে; সবগুলো মিলিয়ে একটা summary শুধু দেখার জন্য থাকবে।

## আয়ের মডেল (প্রস্তাব)

| উৎস | কার কাছ থেকে | কখন থেকে |
|---|---|---|
| Subscription: প্রতি business-এ মাসিক মূল fee, default ১ মাস trial-এর পরে; গাড়ি, outlet বা staff অনুযায়ী fee ঐচ্ছিক add-on | যে business type ও module-এ admin fee চালু করবে | টাকা নেওয়া R2 MS5 (R3 আগে এলে R3); fee system-এর switch ও trial R1 MS4, pilot-এ switch বন্ধ |
| Marketplace commission | Seller | R2 MS6 |
| SMS pack (SMS reminder পেতে কিনতে হবে) | সব business | R1 MS3 |
| AI credit | সব business | R2 MS5 |
| কৃষকের মূল হিসাব | বিনামূল্যে | — |

প্রতি business আলাদা fee আর default ১ মাস trial ঠিক হয়েছে (13 December 2026); পুরো fee system admin চালু বা বন্ধ করবে, আর কোন business type, plan বা module-এ কত দাম, তা admin dynamic-ভাবে ঠিক করবে (M32.09–13)। শুরুর দাম, grace period আর একাধিক business-এর ছাড় নিচের টেবিলে ঠিক হয়েছে (প্রশ্ন ১৫, 13 December 2026)। এগুলো শুরুর মান: সব admin panel থেকে বদলানো যাবে (M24.12, M32.09, M32.11, M32.13), code বদলাতে হবে না। Pilot-এর সময় DISC-13-এ যাচাই করে দরকার হলে বদলানো হবে।

### শুরুর দাম (প্রস্তাবিত default, admin বদলাতে পারবে)

**১. প্রতি business-এর মাসিক মূল fee** (১ মাস trial-এর পরে, prepaid):

| স্তর | কোন ধরনের business | মাসিক fee | যত user সাথে |
|---|---|---|---|
| বিনামূল্যে | ব্যক্তিগত ও পরিবারের হিসাব, কৃষকের নিজের হিসাব, মসজিদ, মাদ্রাসা ও দাতব্য প্রতিষ্ঠান | ৳০ | ২ |
| ছোট | মেস, সমিতি, ছোট দোকান, ছোট সেবা (সেলুন, দর্জি, মেরামত), এক outlet-এর ব্যবসা | ৳১৯৯ | ২ |
| মাঝারি | Dealer, ফার্মেসি, রেস্টুরেন্ট, supplier, coaching, ছোট transport (৫টা গাড়ি পর্যন্ত) | ৳৩৯৯ | ৫ |
| বড় | পাইকারি, কারখানা, হোটেল, স্কুল, ক্লিনিক, বড় transport | ৳৭৯৯ | ১৫ |

কোন business type কোন স্তরে, তা admin business type অনুযায়ী ঠিক করবে (M32.11)। একসাথে ৬ মাস দিলে ১০% ছাড়, ১২ মাস দিলে ২ মাস বিনামূল্যে।

**২. ঐচ্ছিক add-on** (admin যে type-এ চালু করবে, M32.02):

| Add-on | মাসিক দাম |
|---|---|
| স্তরের বাইরে প্রতি অতিরিক্ত user বা staff login | ৳৩০ |
| প্রতি অতিরিক্ত outlet বা branch | ৳১৫০ |
| Transport-এ ৫টার বেশি হলে প্রতি অতিরিক্ত গাড়ি | ৳৫০ |

**৩. SMS pack** (কিনতে হবে; plan-এর সাথে কোনো SMS default-এ নেই, admin চাইলে কোনো plan-এ দিতে পারবে):

| Pack | দাম | প্রতি SMS |
|---|---|---|
| ১০০ SMS | ৳৫০ | ৳০.৫০ |
| ৫০০ SMS | ৳২০০ | ৳০.৪০ |
| ১,০০০ SMS | ৳৩৮০ | ৳০.৩৮ |
| ৫,০০০ SMS | ৳১,৮০০ | ৳০.৩৬ |

একটা "SMS" মানে একটা অংশ: ইংরেজিতে ১৬০ অক্ষর, বাংলায় ৭০ অক্ষর; লম্বা হলে একাধিক অংশ কাটবে (M22)। Pack-এর মেয়াদ ১ বছর। Masking (নিজের নামে sender ID) প্রতি অংশ ৳০.৭০, আর provider-এর এককালীন masking fee business দেবে (G11 অনুযায়ী)। Platform Bulk SMS BD থেকে এক লাখের ধাপে কিনবে, যাতে খরচ প্রতি SMS ৳০.২৮–০.৩২ থাকে আর সবচেয়ে বড় pack-এও লাভ থাকে।

**৪. অন্য নিয়ম:**

| বিষয় | শুরুর মান |
|---|---|
| Trial | প্রতি business ১ মাস, একবার (ঠিক হয়েছে আগেই) |
| Grace period | trial বা মাস শেষের পরে ৭ দিন, তারপর সীমিত mode (দেখা ও export চলবে) |
| একাধিক business-এর ছাড় | একই owner-এর দ্বিতীয় paid business-এ মূল fee-তে ১০%, তৃতীয় ও পরেরগুলোতে ২০%; add-on আর SMS-এ ছাড় নেই |
| Payment | Prepaid, মাসের শুরুতে, bKash বা Nagad-এ; শুরুতে manual যাচাই (M32.04) |

**এই সংখ্যাগুলো কোথা থেকে** (দেখা হয়েছে 13 December 2026):

| সংখ্যা | ভিত্তি |
|---|---|
| ৳১৯৯ / ৳৩৯৯ / ৳৭৯৯ | Decision Questions-এর গ১-এ dealer-এর দাম অনুমান ৳৩০০–৫০০ আর test-এর তিনটা দাম ৳২০০, ৳৪০০, ৳৮০০। বাজারে: bdstall.com-এ Sunshine IT-এর "Inventory POS Billing Software" মাসিক ৳৫০০; hisabplus.com/pricing-এ HisabPlus বছরে ৳১০,০০০ (৫ user, এক branch) থেকে ৳২০,০০০ (সীমাহীন), মানে মাসে প্রায় ৳৮৩৩–১,৬৬৭। ছোট দোকানের জন্য এদের চেয়ে কম রাখা হলো। |
| বিনামূল্যের স্তর | গ২ (কৃষকের হিসাব সবসময় বিনামূল্যে)। TallyKhata-র নিজের site-এ (tallykhata.com) কোনো subscription দাম দেখানো নেই; Hishabee-র site-এ (hishabee.io) ৭ দিনের free trial লেখা, কিন্তু দাম দেওয়া নেই। |
| SMS pack | Bulk SMS BD-র দাম (bulksmsbd.com, যার sign-up link bulksmsbd.net-এ যায়): non-masking ১,০০০টায় ৳০.৩৫, ২০,০০০টায় ৳০.৩২, এক লাখে ৳০.২৮; masking ৳০.৫৫ থেকে ৳০.৪৮, আর masking fee ৳৫০০। তুলনার জন্য sms.bd/Pricing-এ non-masking ৳০.৩১–০.৪০, masking ৳০.৫৫–০.৬৪; sms.automas.com.bd-তে masking ৳০.৫৩–০.৫৭, মেয়াদ ১ বছর। |
| Add-on, grace, ছাড়, ৬/১২ মাসের ছাড় | কোনো বাজার-উৎস নেই; নিজস্ব প্রস্তাব, pilot-এ যাচাই হবে। Dokan নামে বাংলাদেশি কোনো app-এর প্রকাশ্য দাম পাওয়া যায়নি (dokan.co একটা WordPress plugin, আলাদা জিনিস)। |

## Delivery approach

আগে Core আর একটি vertical ঠিকমতো দাঁড় করানো হবে, তারপর পরের vertical। Database design শুরু থেকেই সব vertical, e-commerce আর billing মাথায় রেখে করা হবে। কিন্তু code লেখা হবে শুধু যে vertical এখন চলছে তার জন্য। প্রতিটা release আসল ব্যবহারকারী দিয়ে pilot করার পরে বড় পরিসরে যাবে।

| Release | বিষয় | Sub-module |
|---|---|---|
| R1 | SME Core, কৃষি vertical, AI entry (beta) — web ও Flutter app; ঠিকানা একবার নিয়ে সব জায়গায় বসানো (M03.10) | ১৩০ |
| R2 | Commerce (যেকোনো দোকানের POS, marketplace, payment, delivery), subscription billing চালু, সব business-এর জন্য HR ও Payroll (M79), quotation, challan, cheque, VAT ও bank reconciliation, business প্রতি fee, এক click-এ ও একসাথে অনেক পণ্যের online listing, বিক্রির এলাকা ও delivery charge-এর admin নিয়ম, ব্যক্তিগত বিজ্ঞাপন (M80) | ১২১ |
| R3 | Transport vertical — R2-র আগে বা সমান্তরালে শুরু হতে পারে (প্রশ্ন ১৪); বছর শেষের হিসাব বন্ধ; সেবা বুকিং (M81) সারা দেশে, নতুন "মেরামত ও হোম সার্ভিস" ধরনসহ; বিজ্ঞাপনের alert ও rating | ৪১ |
| R4 (পরে) | AI কৃষি পরামর্শ, আবহাওয়া, বাজার দর, পশু ও মাছ, fleet add-on, নতুন ৪১টি business type-এর vertical (M42–M78, M82–M85), M79-এর কর ও শেষ পাওনা, যাকাত হিসাব, বিজ্ঞাপনে AI ও নিরাপদ লেনদেন (M80.17/18), সেবার membership (M81.16), নতুন vertical | ২৩৮ |

### UI-first ধাপ (সিদ্ধান্ত, 13 December 2026)

Product owner-এর সিদ্ধান্ত: logic লেখার আগে screen দাঁড় করানো হবে, তিনটা ভাগে, এই ক্রমে। এই পুরো ধাপের নাম **MS1a UI prototype** (§১১); এটা MS1 Foundation-এর আগে।

**ভাগ ১ · Website-এর সব পাতা (MS1a-1)**
- Public পাতা: হোম, সুবিধা ও ব্যবসার ধরন, দাম, আমাদের সম্পর্কে, যোগাযোগ, সাহায্য, নীতিমালা (শর্ত, গোপনীয়তা)।
- ঢোকার পাতা: login, নিবন্ধন ও OTP, পাসওয়ার্ড ভুলে গেলে।
- দোকানের (e-commerce) পাতা: দোকানের হোম, পণ্যের তালিকা, পণ্যের বিস্তারিত; নমুনা পণ্য দিয়ে, শুধু দেখার জন্য। পুরো e-commerce (cart, order, payment) R2 (M15–M21)।
- এক layout: উপরে logo, menu, ভাষা বদল, login ও নিবন্ধনের বোতাম; নিচে footer।
- **ওয়েবসাইটে "শীঘ্রই" কিছু নেই (owner-এর সিদ্ধান্ত, 13 December 2026):** সব সেবা তৈরি হওয়ার পরেই ওয়েবসাইট live হবে, তাই সব সেবা আর সব ব্যবসার ধরন চালু হিসেবে দেখায়। ওয়েবসাইটে "শীঘ্রই চালু হবে", "শীঘ্রই আসছে", "Coming soon", "প্রস্তাবিত", "খসড়া" বা কোন release-এ আসবে, এমন কোনো লেখা থাকবে না। Form-এর বোতাম সাধারণ বোতামের মতো দেখায়; development-এ চাপলে কিছু পাঠায় না।
- প্রতিটা পাতার অংশ (13 December 2026-এ অনুমোদিত, owner পরে দেখবেন):

| পাতা | অংশ |
|---|---|
| হোম | hero (হিসাবডালি কী করে, "শুরু করুন" বোতাম), সব সেবা (module-এর দল অনুযায়ী), সব ব্যবসার ধরন, কীভাবে শুরু করবেন (৩ ধাপ), মূল সুবিধা, দামের ঝলক, app download, footer |
| সুবিধা ও ব্যবসার ধরন | module অনুযায়ী সব সেবা, সব ব্যবসার ধরন চালু হিসেবে |
| দাম | বিনামূল্যে / ৳১৯৯ / ৳৩৯৯ / ৳৭৯৯ স্তর, ১ মাস trial, add-on, SMS pack, প্রশ্নোত্তর |
| আমাদের সম্পর্কে | আমরা কারা, লক্ষ্য, কীভাবে কাজ করি |
| যোগাযোগ | ঠিকানা, ফোন, ইমেইল (admin থেকে বসবে), বার্তার form |
| সাহায্য | খোঁজার ঘর, বিষয় অনুযায়ী লেখা, প্রশ্নোত্তর |
| নীতিমালা | শর্তাবলি আর গোপনীয়তা, দুটো আলাদা পাতা (আইনি লেখা LEG-06-এ চূড়ান্ত) |
| Login, নিবন্ধন ও OTP, পাসওয়ার্ড ভুলে গেলে | তিনটা form পাতা |
| দোকান | দোকানের হোম, পণ্যের তালিকা (ক্যাটাগরি ও খোঁজা), পণ্যের বিস্তারিত (নমুনা পণ্য) |

**ভাগ ২ · Dashboard-এর layout, দুটো আলাদা (MS1a-2)**
- **গ্রাহকের dashboard (business panel):** ব্যবসার মালিক ও কর্মীদের জন্য।
- **Admin dashboard:** হিসাবডালি platform চালানোর জন্য; আলাদা রং ও আলাদা menu, যাতে দুটো গুলিয়ে না যায়।
- দুটোতেই: বাঁয়ে sidebar menu (খোলা/বন্ধ করা যায়, মোবাইলে ঢাকা থাকে), উপরে top bar (ব্যবসা বদল শুধু গ্রাহকের দিকে, খোঁজা, ভাষা বদল, notification ঘণ্টা, প্রোফাইল menu), notification-এর তালিকা, dashboard-এর হোম (নমুনা সংখ্যা ও chart)।
- প্রোফাইল, সেটিং, পাসওয়ার্ড বদল, **থিম বদল** (আলো/অন্ধকার mode আর মূল রং বাছাই)।
- গ্রাহকের menu ব্যবসার ধরন আর চালু module অনুযায়ী (SRS §4.2, M31.05); admin menu SRS §4.2-এর admin group অনুযায়ী।
- এই ভাগের form-গুলোও (প্রোফাইল, পাসওয়ার্ড, থিম) শুধু দেখার জন্য; থিম আর ভাষা বদল বাদে কিছু সংরক্ষণ হবে না।

**ভাগ ৩ · CRUD module একে একে (MS1a-3)**
১. **প্রতিটা module-এর চারটা পাতা:** তালিকা (index), বিস্তারিত (show), নতুন যোগের form (create), বদলানোর form (edit)।
২. **Form-এ database-এর সব ঘর:** SRS §5.3-এর table থেকে user যত ঘর নিজে দেয়, সব ঠিক ধরনের ইনপুটে। প্রতিটা ঘরের পাশে নিয়ম: দরকারি হলে লাল *, সর্বোচ্চ অক্ষর, সংখ্যার সীমা, সাহায্য-লেখা। Edit form-এ seeder-এর নমুনা মান ভরা; যে ঘর পরে বদলানো যায় না সেটা বন্ধ।
৩. **প্রথমে যা চলবে না:** সংরক্ষণ বোতাম দেখতে সাধারণ, কিন্তু চাপলে কিছু সংরক্ষণ হয় না (development-এর নিয়ম; পাতায় "শীঘ্রই" লেখা নেই); মুছে ফেলার বোতাম নেই; dynamic loading ও download নেই।
৪. **অনুমোদনের পরে একসাথে চালু:** কোনো module-এর চারটা পাতা owner অনুমোদন দিলে সেই module-এর `store`, `update`, `destroy` একসাথে চালু: definition-এ তিনটা action যোগ, generator আবার চালানো, server-এর ভ্যালিডেশন ও ডাটাবেসের নিয়ম, ফিচার টেস্ট পাস। অন্য module তখনো বন্ধ থাকতে পারে।
৫. **Module-এর ক্রম:** master data আগে (একক, একক বদলের মাপ, ক্যাটাগরি, পণ্য), তারপর ব্যবসার তথ্য, তারপর বাকি R1 module Build order (Module list) অনুযায়ী।

**তিন ভাগেই একই নিয়ম**
- PostgreSQL, শুরু থেকেই আসল table ও migration (SRS §5); নমুনা data seeder থেকে (নমুনা ব্যবসা "রহিম খামার")।
- সব পাতা বাংলা ও ইংরেজিতে; ভাষা বদল সব layout-এ।
- Code module ধরে; CRUD code stub দিয়ে একসাথে (`php artisan hisab:crud`, §৭)।
- প্রতিটা ভাগ (আর ভাগ ৩-এ প্রতিটা module) শেষে পাতার তালিকা, form-এর ঘরের সংখ্যা, route আর screenshot-সহ একটা PDF; owner "ঠিক আছে" বললে পরের কাজ।

**Form-এ কতগুলো ঘর (প্রাথমিক গণনা, SRS §5.3 থেকে; system-এর ঘর যেমন id, সময়, hash বাদ):**

| পাতা | Table | Form-এ ঘর | ঘরগুলো |
|---|---|---|---|
| প্রোফাইল | `users` | ৫ (মোবাইল শুধু দেখায়) | ছবি, নাম, এলাকা, ঠিকানা, ভাষা |
| পাসওয়ার্ড বদল | `users` | ৩ | বর্তমান পাসওয়ার্ড, নতুন পাসওয়ার্ড, আবার নতুন পাসওয়ার্ড |
| Login | `users` | ২ | মোবাইল, পাসওয়ার্ড |
| পাসওয়ার্ড ভুলে গেলে | `users` | ৩ ধাপে ৪ | মোবাইল → OTP → নতুন পাসওয়ার্ড ও আবার |
| ব্যবসার তথ্য | `businesses` | ৮ | নাম, ব্যবসার ধরন (শুধু নতুনের সময়), এলাকা, ঠিকানা, মানচিত্রে অবস্থান (lat, lng), মুদ্রা, অর্থবছর শুরুর মাস, হিসাব বন্ধের তারিখ |
| একক | `units` | ৮ (তৈরি হয়ে গেছে) | কোড, নাম বাংলা/ইংরেজি, চিহ্ন বাংলা/ইংরেজি, মাপের ধরন, মূল একক, ক্রম |
| একক বদলের মাপ | `unit_conversions` | ৮ | কোন একক, কোন এককে, গুণ, প্রযোজ্য (platform/এলাকা/ব্যবসা/পণ্য), এলাকা, ব্যবসা, পণ্য, কবে থেকে; শেষ তিনটা প্রযোজ্য অনুযায়ী দেখায় |
| ক্যাটাগরি | `product_categories` | ৯ | মূল ক্যাটাগরি, vertical, কোড, নাম বাংলা/ইংরেজি, নিষেধাজ্ঞা আছে, নিবন্ধন লাগে, ক্রম, অবস্থা |
| পণ্য | `items` | ১৪, সাথে ধরন অনুযায়ী বাড়তি ঘর | ধরন, ক্যাটাগরি, মূল পণ্য, নাম বাংলা/ইংরেজি, মূল একক, stock রাখা, lot রাখা, মেয়াদ রাখা, নিবন্ধন নম্বর, সর্বোচ্চ দাম, দামের একক, কম stock-এর সীমা, অবস্থা; `attributes` (JSONB)-এর ঘর `field_definitions` থেকে |

SRS Part 2a–7-এর প্রতিটা sub-module-এর field টেবিল মিলিয়ে generator-এর definition লেখার সময় এই গণনা চূড়ান্ত হবে।

## ১. Platform-এর গঠন

```
┌ AI Layer ─── M36: বাংলা voice/text entry · রসিদের ছবি · হিসাব নিয়ে প্রশ্ন ┐
├ Vertical ─── কৃষি: M05–M08, M27–M30 │ Transport: M37–M40 │ পরে: অন্যান্য ┤
├ Commerce ─── POS M14 · Seller M15 · Storefront M16 · Order M17 ·          ┤
│              Payment M18 · Delivery M19 · Review M20 · Promotion M21      │
├ SME Core ─── Account M01 · Business M02 · Location M03 · Master M04 ·     ┤
│              Inventory M09 · Party M10 · Purchase M11 · Sales M12 ·       │
│              Ledger M13 · Notification M22 · Report M23 · Admin M24 ·     │
│              Offline M25 · Security M26 · Module Registry M31 ·           │
│              Billing M32 · Asset M33 · Document M34 · QR M35 ·            │
│              Operation, Activity ও Schedule M41 · HR ও Payroll M79        │
└────────────────────────────────────────────────────────────────────────┘
```

**নিয়ম**

1. Vertical শুধু Core, Commerce ও AI ব্যবহার করবে। এক vertical আরেক vertical-এর code বা table ব্যবহার করবে না।
2. Core কোনো vertical-এর নাম জানবে না। প্রতিটা vertical নিজের menu, permission, report, billable unit ও ledger posting Core-এর registry-তে নিবন্ধন করবে।
3. টাকার সব ঘটনা M13-এর একই posting service দিয়ে ledger-এ যাবে: ফসল বিক্রি, POS bill, driver-এর জমা, trip-এর ভাড়া সবই। ফলে report, বাকি, লাভ-ক্ষতি আর AI সব vertical-এ একইভাবে চলবে।
4. "দুবার দরকার হলে তবেই generic" — কোনো জিনিস শুধু তখনই generic বানানো হবে, যখন অন্তত দুটো vertical-এর সেটা লাগে। যেমন asset (জমি ও গাড়ি) বা document (license ও fitness)। আন্দাজের উপর generic বানানো হবে না।
5. প্রতিটা business-এর হিসাব আলাদা থাকবে।

### Business type ও default module (প্রস্তাব)

Onboarding-এ user ব্যবসার ধরন বাছবে, আর সেই অনুযায়ী কিছু module আগে থেকেই চালু থাকবে। পরে Settings → Module থেকে চালু বা বন্ধ করা যাবে। বন্ধ করলে data মুছবে না; module শুধু লুকানো থাকবে, আর আগের entry report-এ থেকে যাবে।

| Business type | Default চালু | Release |
|---|---|---|
| কৃষক / Farm | Farm, crop, শ্রমিক, harvest, stock, কেনা-বেচা, asset, operation ও schedule | R1 |
| দোকান (যেকোনো পণ্য) | Stock, কেনা-বেচা, POS | R2 |
| Supplier / পাইকার | Stock, কেনা-বেচা (POS ও seller center ইচ্ছা করলে) | R2 |
| Transport | Asset, document, operation ও schedule, গাড়ি ও driver, দৈনিক জমা | R3 |
| সেবা (salon, laundry, travel agency, ঠিকাদার, printing press, freelancer) | Appointment বা job order, সেবার বিল, staff commission, খরচ (M42–M47) | R4 |
| সমিতি ও প্রতিষ্ঠান (মসজিদ, সমিতি, apartment সমিতি, club, NGO, trust) | সদস্য, চাঁদা ও দান, বেতন, খরচ, fund-ভিত্তিক হিসাব (M48–M51) | R4 |
| ব্যক্তিগত ও পরিবার (নিজের হিসাব, পরিবার, মেস, বাড়িওয়ালা, personal assistant) | আয়-খরচ, budget, meal rate, ভাড়া আদায়, reminder (M52–M56) | R4 |
| খামার ও কৃষি-ব্যবসা (poultry, dairy, গরু মোটাতাজাকরণ, পশুখাদ্যের দোকান, rice mill ও cold storage) | Batch বা পশু অনুযায়ী খরচ, উৎপাদন, বাকি (M57–M61) | R4 |
| বিশেষ দোকান (কাপড় ও দর্জি, mobile ও electronics, hardware, MFS agent, বই) | Variant বা IMEI stock, মেরামত, float, বাকি (M62–M66) | R4 |
| খাবার ও আতিথেয়তা (bakery, catering ও community center, hotel) | উৎপাদন, booking, অতিথির বিল (M67–M69) | R4 |
| উৎপাদন (ছোট কারখানা, furniture, ইটভাটা) | BOM, উৎপাদন order, পিস রেট, দাদন (M70–M72) | R4 |
| শিক্ষা ও স্বাস্থ্য (school, madrasa, coaching, গৃহশিক্ষক, chamber, diagnostic, vet) | ফি, বকেয়া, serial, বিল, commission (M73–M78) | R4 |

সবসময় চালু থাকবে: account, business, location, party, ledger, notification, report, offline, security, registry, billing। ৪৬টা business type-এর module ধরে preset [Module list](01_Modules_SubModules.md)-এ আর [Business type × module × menu matrix](06_Business_Module_Menu_Matrix.md)-এ আছে।

### নতুন vertical যোগ করার শর্ত (প্রস্তাব)

1. অন্তত ২০ জন ব্যবসায়ীর সাক্ষাৎকার নেওয়া হয়েছে, আর তাদের কাজের flow লেখা আছে।
2. ৫ থেকে ১০টি business pilot করতে রাজি হয়েছে।
3. Reuse map তৈরি হয়েছে: প্রতিটা ধারণা কোন সার্বজনীন table-এ বসে (§৭), আর যা বসে না তার জন্য নতুন table কেন লাগবে তা লেখা আছে।
4. Billable unit ও দাম ঠিক হয়েছে।
5. Team-এর হাতে সময় আছে, আর চলমান release-এর pilot পাস করেছে।

পরের vertical হতে পারে এমনগুলোর তালিকা (garage, showroom, ঔষধের দোকান, রেস্টুরেন্ট) Module list-এর §চ-তে আছে।

### নতুন module যোগ করার ধাপ (প্রস্তাব)

1. **যাচাই:** সাক্ষাৎকার, pilot business আর billable unit ঠিক করা (উপরের শর্ত ১, ২, ৪)।
2. **Reuse map:** প্রতিটা ধারণা কোন সার্বজনীন table-এ বসে তা ঠিক করা। নতুন table লাগবে শুধু সিঁড়ির ধাপ ৪-এর শর্ত মিললে (§৭)।
3. **Type ও field:** `entity_types` আর `field_definitions`-এ row যোগ করা। এটা seed data, migration নয়।
4. **Manifest:** key, নির্ভরতা, permission, menu, report আর billable unit এক file-এ লেখা।
5. **Posting rule:** প্রতিটা voucher type-এর Dr আর Cr ঠিক করা। হিসাবরক্ষক অনুমোদন দেবেন, আর তার test লিখতে হবে।
6. **Screen:** সাধারণ form `field_definitions` থেকে আপনা থেকে তৈরি হবে। বিশেষ screen Flutter-এ আলাদা বানাতে হবে।
7. **Test:** architecture test, module বন্ধ অবস্থার test, reconciliation আর offline sync।
8. **Rollout:** M24.10 থেকে প্রথমে pilot business-এ, তারপর beta, তারপর সবাই; সবশেষে billing চালু।

Admin panel থেকে deploy ছাড়াই করা যাবে: নতুন type-এর field, document type, business type-এর default module, plan ও দাম, rollout, বাংলা label। Code ও release লাগবে: নতুন screen flow, posting rule, বাইরের integration, নতুন report query, জটিল validation, আর ধাপ ২-এ যা কোনো table-এ বসেনি।

উদাহরণ হিসেবে, Garage vertical-এ নতুন table লাগে না:

- **আগের table-এ বসে:** mechanic = party, গ্রাহকের গাড়ি = asset, job card = operation, parts = stock movement, bill = voucher, warranty = document, service reminder = schedule।
- **নতুন যা লাগে:** manifest, commission-এর posting rule, কয়েকটা screen আর report।

### Transport-এ প্রতিযোগী থেকে শেখা

amar-auto.com 9 December 2026-এ দেখা হয়েছে। এটা CNG, auto, rent-a-car, bus, truck, garage ও showroom মালিকদের জন্য বাংলা app। এতে ৩২টি module আছে, যা settings থেকে চালু বা বন্ধ করা যায়। মাসে সর্বোচ্চ কতগুলো গাড়ি active ছিল তা ধরে postpaid bill হয়, আর bKash-এ পরিশোধ করা যায়। Android ও web-এ চলে, offline sync আছে, কিন্তু কোনো AI নেই।

- **যা নেওয়া হলো:** business type অনুযায়ী default module, data না মুছে module বন্ধ করা, unit অনুযায়ী billing, দৈনিক জমা আর বাকি carry forward।
- **আমাদের পার্থক্য:** AI দিয়ে entry ও প্রশ্ন-উত্তর, এক account-এ farm, shop আর transport একসাথে, marketplace, আর গ্রাম পর্যন্ত location।
- **নিয়ম:** feature-এর ধারণা নেওয়া যাবে, কিন্তু ওদের নাম, লেখা, screenshot বা UI নকল করা যাবে না।

## ২. v3 থেকে পরিবর্তন

| বিষয় | v3 | v4 |
|---|---|---|
| পরিধি | কৃষক ও কৃষি-ব্যবসা | সব SME; কৃষি প্রথম vertical |
| গঠন | ৩০ module, একই স্তরে | SME Core, Commerce, Vertical, AI layer |
| Module চালু/বন্ধ | নেই | M31 Module Registry, business type অনুযায়ী preset |
| আয় | শুধু marketplace commission | এর সাথে subscription ও SMS/AI credit (M32) |
| Asset | Farm plot ও machinery আলাদা | M33 generic asset; জমি, গাড়ি ও যন্ত্র একই table-এ, type অনুযায়ী |
| Data model | Module অনুযায়ী table | ১২টা সার্বজনীন table; type-ভিত্তিক তথ্য JSONB-এ, `field_definitions` দিয়ে নিয়ন্ত্রিত (§৭) |
| কাজের চক্র | শুধু crop cycle | M41 operation: crop cycle, trip, ভাড়া, job card একই table-এ |
| Document | শুধু seller license (M15.02) | M34-এ সব document ও মেয়াদের reminder |
| AI | R3-এ কৃষি পরামর্শ | M36 সবার জন্য: R1-এ entry (beta), R2-এ রসিদ ও প্রশ্ন-উত্তর |
| Ledger | Double-entry | এর সাথে সব module-এর জন্য একটি posting service; party, asset, operation ও branch dimension |
| দ্বিতীয় vertical | নেই | R3 Transport (M37–M40) |
| আগের R3 | AI, আবহাওয়া, বাজার দর, পশু-মাছ | এখন R4 (পরে) |
| POS | কৃষি-উপকরণের দোকান | যেকোনো দোকান |
| পরিমাণ | ৩০ module, ১৬৬ sub-module (R1 ৯২) | ৪১ module, ২৩৩ sub-module (R1 ১১৫); 13 December 2026 পর্যন্ত বেড়ে ৮৫ module, ৫৩০ sub-module (R1 ১৩০) |

যা বদলায়নি: Laravel + PostgreSQL, web ও একটাই Flutter app, গ্রাম পর্যন্ত location, ধাপে ধাপে release ও pilot, online payment ও COD, চার ধরনের delivery, আর v3-এর হিসাব, stock, order ও টাকার সব নিয়ম।

## ৩. Release scope

### Release 1 — SME Core, কৃষি ও AI entry

| Area | Deliverable | Module |
|---|---|---|
| Account ও access | OTP registration, consent, recovery, নম্বর পরিবর্তন, role, সাহায্য | M01, M02 |
| Module registry | Business type, default module, চালু/বন্ধ, server থেকে menu, rollout | M31.01–05, M24.10 |
| Data-র ভিত্তি | Entity type, `field_definitions` ও তা থেকে form; operation, activity, schedule; সার্বজনীন voucher | M31.06/07, M41, M13.12 |
| Location | বিভাগ থেকে গ্রাম; এলাকা পরিবর্তনের version | M03 |
| Master data | পণ্য, unit conversion, বাংলা input মান, business type অনুযায়ী template | M04 |
| Farm ও জমি | Farm, plot (asset), নিজস্ব/লিজ/বর্গা | M05, M33.01 |
| Crop cycle | কাজের record, শ্রমিক, যন্ত্র, harvest, নিজের ব্যবহার ও ভাগ | M06, M07, M08 |
| Inventory | Movement ledger, lot, expiry | M09 |
| কেনা-বেচা | Party (role সহ), cash/credit, বাকি, ছাড়, বাকির সীমা, SMS statement ও বাকির reminder | M10, M11, M12.01–05 |
| Finance | Posting service, ledger, cashbook, costing, ঋণ, transfer, মালিকের টাকা, লাভ-ক্ষতি (asset অনুযায়ীও); নিয়মিত খরচ ও বিল (ভাড়া, বিদ্যুৎ, internet) নিজে থেকে draft ও reminder, বিলের ছবি, meter reading; petty cash ও staff-এর হাতের cash | M13, M33.02 |
| Document | Farm ও business-এর document রাখা | M34.01 |
| AI entry (beta) | বাংলায় লিখে বা বলে খরচ-বিক্রির draft; confirm করলে post; শুধু pilot-এর একাংশে | M36.01/02/07/08 |
| Report | Crop cost/yield, বিক্রি, খরচ, বাকি, dashboard, report registry | M23 |
| Platform | Notification, admin, offline sync, security, data export, পুরনো খাতা Excel বা CSV থেকে import | M22, M24, M25, M26 |
| Fee system-এর ভিত্তি | Admin-এর fee system switch (pilot-এ বন্ধ), default trial ১ মাস, grace-এর দিন, বিনামূল্যের module-এর তালিকা; প্রতি business-এর trial-এর তারিখ ও status | M32.09/10 |
| SMS pack | SMS reminder পেতে business HisabDali থেকে SMS কিনবে; manual payment যাচাই, balance, প্রতি SMS-এ কাটা, কম balance-এর সতর্কতা; balance শূন্য হলে শুধু app-এর ভেতরে reminder | M22.06/07, M24.12, M32.04/08 |

v3-এর তুলনায় R1-এ ২৩টি sub-module বেড়েছে। এর ৮টি MS1-এর foundation (registry, field definition, posting service, template), আর ৫টি data-র ভিত্তি (form, operation, activity, schedule, voucher)। এগুলো থাকলে পরে প্রতিটা নতুন vertical বানাতে খরচ কম হবে। AI entry যদি G7-এর PoC-তে পাস না করে, তাহলে R2-তে চলে যাবে।

### Release 2 — Commerce ও Billing

| Area | Deliverable | Module |
|---|---|---|
| Shop | যেকোনো দোকানের POS, barcode, একাধিক shop, daily closing | M14 |
| বিক্রির কাগজ ও হিসাব | দামের তালিকা, quotation থেকে order ও invoice, delivery challan, print template ও letterhead; cheque ও PDC, bank reconciliation, VAT (মূসক) invoice ও register | M12.06–09, M13.15/16/18 |
| Staff ও বেতন | যেকোনো business-এর কর্মচারী, হাজিরা, ছুটি, বেতন, অগ্রিম, উৎসব ভাতা ও payslip; বেতন M13-এ post হয়; বেতনের তথ্য শুধু অনুমতিপ্রাপ্ত role দেখে | M79.01–09 |
| Seller | Verification, premises অনুযায়ী license, stock থেকে এক click-এ বা একসাথে অনেক পণ্যের listing, basic পণ্য থেকে আলাদা listing record-এ বিবরণ, অনেক ছবি ও variant, listing যাচাই, order সামলানো | M15 |
| Storefront | Browse, এলাকা অনুযায়ী search, বাংলায় দরকারি তথ্য | M16 |
| Order | Multi-seller cart, সময়সীমা, ওজনের পার্থক্য, return | M17 |
| Payment | COD, gateway, escrow, seller দেনা, payout, VAT/কর, ঝুঁকি নিয়ন্ত্রণ | M18 |
| Delivery | Seller নিজে, pickup, courier, নিজস্ব agent | M19 |
| আস্থা | Complaint (MS6 থেকে), dispute, review, chat | M20 |
| প্রচার | Discount coupon, offer, featured listing | M21 |
| Billing | প্রতি business মাসিক মূল fee; business type, plan ও module অনুযায়ী dynamic দাম ও trial; trial শেষের reminder; একাধিক business-এর ছাড়; owner-এর মিলিত invoice; ঐচ্ছিক usage add-on; প্রথমে manual payment, পরে bKash-এ automatic; বকেয়ায় সীমিত mode; AI credit | M32, M24.11 |
| Document-এর মেয়াদ | Reminder, document type catalog, dashboard | M34.02–04 |
| AI | রসিদের ছবি থেকে entry, বাকি আদায়ের বার্তা, হিসাব নিয়ে প্রশ্ন | M36.03–05 |
| QR | Business ও lot-এর QR, public page, ফসলের traceability | M35.01–03 |

Marketplace-এ যে কেউ আইনে বৈধ সব পণ্য বিক্রি করতে পারবে; সীমাবদ্ধ category license ও আইনি অনুমতি না আসা পর্যন্ত বন্ধ (প্রশ্ন ১৬, 13 December 2026)। Stock রাখে এমন সব business type-এ Seller Center ঐচ্ছিক।

### Release 3 — Transport

| Area | Deliverable | Module |
|---|---|---|
| গাড়ি ও driver | গাড়ি (asset), driver KYC, assignment, document-এর মেয়াদ, service খরচ, দুর্ঘটনা | M37, M33.03/04 |
| দৈনিক জমা | Target, entry, বাকি carry forward, ছাড়/আদায়-অযোগ্য, receipt, driver ledger | M38 |
| ভাড়া ও trip | Rent-a-car booking, checklist, deposit, invoice; truck/bus trip-এর হিসাব | M39 |
| হিসাব | কিস্তিতে গাড়ি কেনা, বাজেট, অস্বাভাবিক জমার সতর্কতা; সব business-এর বছর শেষের হিসাব বন্ধ | M13.10/20, M23.07, M36.06 |
| QR | গাড়ির QR থেকে নাম-গোপন বার্তা ও অভিযোগ | M35.04 |
| Billing | প্রতি active গাড়ির জন্য মাসিক bill (প্রস্তাব) | M32.02 |

Transport-এ payment license (G1) লাগে না, তাই এটা দিয়ে আগে আয় শুরু করা সম্ভব। R3 যদি R2-র আগে শুরু হয়, তাহলে M32 (billing) আর M34.02–04 R3-এর সাথে আসবে। সিদ্ধান্ত বাকি আছে প্রশ্ন ১৪-তে।

### Release 4 (পরে)

M27 AI কৃষি পরামর্শ · M28 আবহাওয়া ও crop alert · M29 বাজার দর · M30 গবাদি পশু ও মাছ · M33.05 depreciation · M79.10/11 বেতনের কর, PF ও শেষ পাওনা · M40 fleet add-on (GPS partner, city bus, charging garage) · সেবা vertical M42–M47 (salon, laundry, travel agency, ঠিকাদার, printing press, freelancer) · সমিতি ও প্রতিষ্ঠান vertical M48–M51 (মসজিদ, সমিতি, apartment সমিতি, club, NGO, trust; সমিতির ঋণ অংশ MRA license-এর আইনি যাচাইয়ের পরে) · ব্যক্তিগত ও পরিবার M52–M56 · খামার ও কৃষি-ব্যবসা M57–M61 · বিশেষ দোকান M62–M66 · খাবার ও আতিথেয়তা M67–M69 · উৎপাদন M70–M72 · শিক্ষা M73–M75 · স্বাস্থ্য M76–M78 (রোগীর তথ্য রাখার আগে আইনি যাচাই) · §১-এর শর্ত মেনে নতুন vertical। Load testing, caching, read replica বা partitioning করা হবে শুধু মেপে দেখে দরকার প্রমাণ হলে।

## ৪. User ও role

| Role | কাজ |
|---|---|
| Farmer | Farm-এর হিসাব, ফসল বিক্রি, input কেনা |
| Shop owner / Supplier | Stock, POS, কেনা-বেচা, online বিক্রি (যেকোনো পণ্যের দোকান) |
| Transport owner | গাড়ি, driver, দৈনিক জমা, ভাড়া, trip, খরচ |
| Driver (প্রস্তাব) | নিজের জমা ও বাকি দেখা; entry দেবে owner বা staff |
| Staff | Owner যে module ও অনুমতি দেবে সেই অনুযায়ী |
| Buyer (সাধারণ, পাইকার, কৃষক বা দোকান) | পণ্য খোঁজা, order, payment |
| Delivery agent | নির্দিষ্ট ইউনিয়ন বা উপজেলায় delivery ও cash জমা |
| Platform admin | Operation, finance, billing, support, verification, content, module rollout — প্রত্যেকের আলাদা অনুমতি আর দ্বিতীয় ধাপের login |

একজন user একাধিক role রাখতে পারবে। Business record থাকবে business-এর নামে।

## ৫. Location structure

```
Division → District ┬─ Upazila ┬─ Union      → Ward → Village
                    │          └─ Pourashava → Ward → Mahalla
                    └─ City Corporation      → Ward → Mahalla

Metro Thana  ⇄  Ward   (আলাদা link table, many-to-many)
```

- `locations`: `id, parent_id, type, name_bn, name_en, geo_code, path (ltree), lat, lng, status, valid_from, valid_to, replaced_by_id`
- সবচেয়ে নিচের যে স্তর জানা আছে, তার `location_id` রাখা হবে; উপরের স্তরগুলো `path` থেকে পাওয়া যাবে।
- Location-এর সাথে যুক্ত হবে: ঠিকানা, farm, plot, business, listing, delivery zone, agent zone, report, এলাকাভিত্তিক notification।
- উপরের স্তরে delivery zone দিলে তার নিচের সব এলাকা তার মধ্যে পড়বে। Order-এ ঠিকানার snapshot রাখা হবে।
- Courier-দের area ID-র জন্য আলাদা mapping থাকবে।
- 2026-এ নতুন upazila আর একটি city corporation অনুমোদিত হয়েছে, আর উৎসভেদে মোট সংখ্যা আলাদা। Import-এর সময় সর্বশেষ গেজেট আর BBS তালিকা থেকে মেলাতে হবে; BBS-এর metro থানার code-ও map করতে হবে।
- গ্রামের তালিকার জন্য BBS census report এখনো দেখা হয়নি। User নতুন গ্রাম প্রস্তাব করবে, admin approve বা merge করবে। Pilot উপজেলা আগে যাচাই করা হবে।

## ৬. মূল business flow

### সব vertical থেকে হিসাব

```
Vertical-এর ঘটনা (ফসল বিক্রি · POS bill · driver-এর জমা · trip-এর ভাড়া · AI draft confirm)
  → Module service: module চালু আছে? permission আছে? validation
  → M13 posting service: double-entry, উৎসের link, dimension (party, asset, operation, branch)
  → Party-র বাকি · asset অনুযায়ী লাভ-ক্ষতি · report · AI-এর প্রশ্ন-উত্তর
```

### Inventory থেকে হিসাব

```
Harvest / Purchase → Inventory (lot) → Listing (বরাদ্দ) → Order (reserve)
  → Seller গ্রহণ → Packing (আসল ওজন) → Handover (stock "পথে")
  → Delivery প্রমাণ → stock out + বিক্রি ও কেনার entry + cost of goods sold
  → Commission, VAT/কর → Settlement
```

### Stock rule

**মোট stock = খোলা + online বরাদ্দ (খালি) + reserve + পথে**

- POS আর online একই inventory ব্যবহার করবে। POS ও offline বিক্রি হবে শুধু খোলা stock থেকে।
- বরাদ্দ বাড়াতে internet লাগবে, আর server খোলা stock যাচাই করবে।
- Cancel হলে reserve মুক্ত হবে; delivery হলে stock out; delivery ব্যর্থ হলে বা return এলে stock ফেরত আসবে অথবা damage হিসেবে যাবে।
- Server-এ সরাসরি entry দিয়ে stock ঋণাত্মক করা যাবে না।
- Offline-এ ঘটে যাওয়া লেনদেন বাতিল হবে না। ঘাটতি হলে খালি বরাদ্দ কমবে আর seller-কে জানানো হবে। Reserve-এও ঘাটতি হলে order flag হবে।
- মোট সংখ্যা হাতে edit করা যাবে না; সব পরিবর্তন movement entry দিয়ে হবে।

### খরচ হিসাবের নিয়ম (প্রস্তাব; DISC-10-এ হিসাবরক্ষকের অনুমোদন)

| ঘটনা | হিসাব |
|---|---|
| বীজ, সার কেনা | Stock সম্পদ; খরচ নয় |
| Stock থেকে ব্যবহার | সেই মূল্য crop cycle-এ যাবে, একবারই |
| মজুরি, যন্ত্র, সেচ, লিজ, ঋণের charge | Crop cycle-এর খরচ |
| Harvest | Cycle-এর খরচ lot-গুলোর মধ্যে ভাগ হবে; আংশিক harvest-এ আনুমানিক, cycle শেষে চূড়ান্ত |
| বিক্রি | Cost of goods sold (weighted average) |
| নিজে খাওয়া, বীজ রাখা, মালিকের ভাগ, নষ্ট | কারণসহ আলাদা লাইন |
| ঘরের খরচের জন্য টাকা তোলা | মালিকের হিসাব; ব্যবসার খরচ নয় |
| নিজের farm আর shop-এর মধ্যে লেনদেন | দুই খাতায় একবার করে |

### Transport-এর হিসাব (প্রস্তাব; G4-এ হিসাবরক্ষকের অনুমোদন)

| ঘটনা | হিসাব |
|---|---|
| নির্দিষ্ট target-এর দিন শুরু | গাড়ির ভাড়া আয়, আর driver-এর কাছে সেই টাকা পাওনা |
| পরিবর্তনশীল target-এ জমা | যতটুকু জমা হলো, ততটুকুই আয় |
| জমা | Cash বা bKash বাড়বে, driver-এর কাছে পাওনা কমবে |
| ছাড় | আয় কমবে (ছাড় হিসেবে আলাদা লাইন) |
| আদায়-অযোগ্য ঘোষণা | অনাদায়ী পাওনার খরচ |
| তেল, parts, মেরামত | সেই গাড়ির (asset) খরচ |
| কিস্তিতে গাড়ি কেনা | Asset আর কিস্তির দেনা; সুদ বা charge আলাদা খরচ |
| দুর্ঘটনার জরিমানা বা ক্ষতি | গাড়ির খরচ; দায় driver-এর হলে তার কাছে পাওনা |
| Rent-a-car-এর security deposit | আয় নয়; ফেরতযোগ্য দেনা |

### Subscription billing flow (প্রস্তাব)

```
Fee system চালু (admin) → business তৈরি → trial (default ১ মাস; একবারই)
  → শেষের ৭, ৩, ১ দিন আগে reminder → plan বাছাই → মাসিক মূল fee
    (business type, plan ও module-এর নিয়ম থেকে; ঐচ্ছিক add-on: billable unit, মাসের সর্বোচ্চ সংখ্যা, prorate;
     একাধিক business-এর ছাড়)
  → invoice (VAT সহ; default owner-এর সব business এক invoice-এ, business অনুযায়ী লাইন)
  → payment (শুরুতে manual যাচাই, পরে bKash-এ automatic)
  → trial শেষে বা মাসের fee না দিলে grace period → সীমিত mode: দেখা ও export চলবে, নতুন entry বন্ধ
  → কোনো অবস্থাতেই data মুছবে না বা আটকে যাবে না
```

Subscription-এর আয় platform-এর নিজের হিসাবে যাবে, marketplace commission (M18) থেকে আলাদা। User চাইলে fee তার নিজের ledger-এ "software খরচ" হিসেবে entry হবে।

### AI rule

- AI নিজে কখনো post, edit বা delete করবে না। AI শুধু draft দেবে, আর user confirm করলে তবেই সেটা M13 posting service দিয়ে post হবে।
- টাকার হিসাব আর যোগফল server করবে। AI শুধু data খোঁজার tool ব্যবহার করবে, নিজে কোনো গণনা করবে না।
- AI-এর tool layer-এ `business_id` আর user-এর permission server যাচাই করবে। এই নিরাপত্তা prompt-এর উপর ছেড়ে দেওয়া হবে না।
- Provider-এর কাছে পাঠানোর আগে NID, মোবাইল নম্বর ইত্যাদি mask করা হবে। কোন data বাইরে যাবে, তা G2-এর উত্তর অনুযায়ী ঠিক হবে।
- Internet না থাকলে AI চলবে না, কিন্তু app-এর বাকি অংশ offline-এ চলবে।
- প্রতিটা business-এর জন্য মাসিক AI সীমা থাকবে। Pilot-এ বিনামূল্যে, পরে credit (M32.07) দিয়ে।
- মাপা হবে: কতগুলো draft কোনো বদল ছাড়াই confirm হলো, আর প্রতি business-এ খরচ কত।

### Order status

| ধরন | মান |
|---|---|
| Delivery | `placed` → `confirmed` → `packed` → `handed_over` → `delivered` → `completed` |
| ব্যতিক্রম | `rejected` · `cancelled` · `delivery_failed` → আবার চেষ্টা বা `returned_to_seller` · `partially_delivered` · `return_requested` → `returned` · `disputed` |
| Payment | `unpaid` · `held` (online) · `collected` (COD) · `refund_due` · `refunded` |
| Settlement | `pending` · `due` · `settled` |

Online order-এর টাকা `held` না হওয়া পর্যন্ত সেটা `placed` হবে না। `completed` মানে return-এর সময় শেষ হয়েছে আর কোনো dispute নেই। Pickup-এর ক্ষেত্রে `handed_over` আর `delivered` একই সময়ে হবে।

### সময়সীমা (admin থেকে বদলানো যাবে)

| ধাপ | সীমা | ভিত্তি |
|---|---|---|
| Online payment না হলে reserve মুক্ত | ৩০ মিনিট | প্রস্তাব |
| Seller-এর গ্রহণ বা বাতিল | ১২ ঘণ্টা | প্রস্তাব |
| Delivery-র কাছে handover | Payment-এর ৪৮ ঘণ্টার মধ্যে | Guideline 2021 (secondary) |
| Delivery | একই শহরে ৫ দিন, বাইরে ১০ দিন; পচনশীল পণ্যে আরও কম | Guideline 2021 |
| Complaint নিষ্পত্তি | ৭২ ঘণ্টা | Guideline 2021 |
| দিতে না পারলে refund | ৭২ ঘণ্টা থেকে ১০ দিন; গেজেট দেখে চূড়ান্ত | Guideline 2021 (secondary) |
| Seller-কে টাকা | ১০ দিনের মধ্যে, অন্য চুক্তি না থাকলে | Guideline 2021 |

Escrow ছাড়া অগ্রিম ১০%-এর সীমা, আর delivery charge অগ্রিম নেওয়া যাবে কিনা, তা আইনজীবীর কাছ থেকে নিশ্চিত করতে হবে।

### টাকার flow

| Mode | কীভাবে | শর্ত |
|---|---|---|
| A (আগে বিবেচনা) | Licensed provider escrow-তে টাকা ধরে রাখে, seller আর platform commission আলাদা করে দেয় | Provider-কে split দিতে পারতে হবে |
| B | Platform টাকা পেয়ে seller-কে payout দেয় | শুধু লিখিত আইনি অনুমোদন পেলে |

| অবস্থা | টাকা প্রথমে যায় | Commission | Delivery-র প্রমাণ |
|---|---|---|---|
| Online | Provider-এর escrow | Mode A-তে provider ভাগ করে; B-তে payout থেকে কাটা হয় | OTP / courier status |
| COD: seller বা pickup | Seller | Seller-এর দেনা; জমা দিয়ে (MS6) বা payout থেকে সমন্বয় করে (MS7) | OTP |
| COD: courier | Courier থেকে seller বা platform (G1 অনুযায়ী) | সেই অনুযায়ী কাটা হবে বা দেনা থাকবে | Courier status ও remit report |
| COD: agent | Agent থেকে seller বা platform (G1 অনুযায়ী) | সেই অনুযায়ী; agent fee আলাদা | OTP / photo ও cash জমা |

প্রস্তাবিত হিসাব:

> Seller-এর পাওনা = চূড়ান্ত পণ্যমূল্য + delivery charge (seller নিজে দিলে) − seller-এর discount − commission − commission-এর VAT − gateway fee − courier-এর COD/return/অতিরিক্ত charge − উৎসে কর − refund − আগের দেনা

- প্রতিটা বাদের হার আর তার দায় কার, তা order-এ সংরক্ষিত থাকবে। কোনোটা প্রযোজ্য না হলে শূন্য ধরা হবে।
- Platform-এর coupon-এর টাকা platform দেবে।
- দেনা limit পার হলে listing বন্ধ হবে। Dispute থাকলে সেই sub-order-এর টাকা আটকে থাকবে।
- কোনো "wallet" থাকবে না, শুধু পাওনা-দেনার ledger।
- COD-তে যাচাই করা মোবাইল নম্বর, order-প্রতি limit আর প্রত্যাখ্যানের history রাখা হবে।

### Delivery rule (প্রস্তাব)

| পণ্যের ধরন | Seller | Pickup | Courier | Agent |
|---|---|---|---|---|
| পচনশীল (সবজি, ফল) | কাছের এলাকা | হ্যাঁ | না, যদি না courier লিখিতভাবে রাজি হয় | কাছের এলাকা |
| ভারী বা bulk (বস্তা) | হ্যাঁ | হ্যাঁ | Courier-এর ওজন সীমা ও rate অনুযায়ী | বহন ক্ষমতা অনুযায়ী |
| খাবার, তরল | হ্যাঁ | হ্যাঁ | Courier অনুযায়ী; অনেক শর্তে বাদ পড়ে বা ক্ষতিপূরণ মেলে না | হ্যাঁ |
| বালাইনাশক | G3 পর্যন্ত বন্ধ | G3-এর পরে (licensed দোকান থেকে pickup আগে বিবেচনা) | না | G3 পর্যন্ত বন্ধ |
| প্যাকেট বীজ, যন্ত্রপাতি | হ্যাঁ | হ্যাঁ | হ্যাঁ, courier-এর শর্তে | হ্যাঁ |

**বিক্রির এলাকা আর charge (owner, 13 December 2026):** প্রতিটা listing নিজ জেলা, নিজ বিভাগ বা সারা দেশে বিক্রি হবে, অথবা শুধু pickup (M15.13); সবজির মতো পচনশীল পণ্যে শুরু থেকে নিজ জেলা। ক্রেতা নিবন্ধনে বা দোকানের উপরে নিজের জেলা বাছবে, আর শুধু সেখানে যায় এমন পণ্য দেখবে (M16.06)। Delivery charge-এর ধাপ: নিজ জেলা ৳৫০, নিজ বিভাগ ৳১০০, সারা দেশ ৳১৫০, admin বদলাতে পারবে (M19.08)। গাড়ি আর বড় যন্ত্রের listing ব্যাগে যায় না; ক্রেতা বিক্রেতাকে কল বা বার্তা দেবে (M15.14)।

### Offline rule

- **Offline-এ চলবে:** farm entry, কাজের record, খরচ, কেনা-বেচা, (R2) POS, (R3) দৈনিক জমা।
- **Internet লাগবে:** registration, listing, বরাদ্দ, checkout, payment, license যাচাই, AI, subscription payment।
- Post হওয়া টাকা ও stock-এর entry শুধু যোগ হবে; ভুল হলে reversal দিতে হবে।
- একই entry বারবার sync হলেও record একটাই থাকবে। Device-এর সময় আর server-এর সময় দুটোই রাখা হবে।
- প্রথমে পুরো download হবে, তারপর শুধু পরিবর্তন আর delete নামবে। বন্ধ module-এর data device-এ নামবে না।
- Local data encrypted থাকবে আর PIN দিয়ে বন্ধ থাকবে। বাদ দেওয়া staff-এর device থেকে পরের sync-এ data মুছে যাবে।
- App update হলেও না-পাঠানো entry হারাবে না।

## ৭. Technology ও architecture rule

| স্তর | প্রস্তাব |
|---|---|
| Backend | Laravel 13 (PHP 8.3+), modular monolith |
| Database | PostgreSQL 18: `ltree`, `NUMERIC`, `JSONB`, `pg_trgm`, UUIDv7, row lock; দরকার হলে পরে PostGIS |
| API | REST `/api/v1`, Sanctum; web ও mobile একই service class ব্যবহার করবে |
| Web | Laravel + Blade (server-rendered; Tailwind, দরকার হলে Alpine.js)। Storefront, business panel আর admin সবই Blade-এ; Inertia, Vue বা Filament নয় (সিদ্ধান্ত, 13 December 2026) |
| Code generation | নিজের stub (`stubs/crud/*.stub`) আর `php artisan hisab:crud <name>`: একটা definition (`crud/<name>.php`) থেকে model, migration, FormRequest, controller, route, বাংলা/ইংরেজি Blade পাতা, ভাষা-ফাইল আর test। Definition-এ `actions` দিয়ে ঠিক হবে কোন action তৈরি হবে; MS1a-তে `index`, `show`, `create`, `edit` (form দেখা যায়, সংরক্ষণ বন্ধ); একটা module-এর পাতা অনুমোদিত হলে সেই module-এর `store`, `update`, `destroy` একসাথে চালু (সিদ্ধান্ত, 13 December 2026) |
| Mobile | Flutter, Riverpod, Dio, Drift |
| AI | Provider-নিরপেক্ষ gateway (M36.01); provider ও model DISC-11-এ বাছাই হবে |
| অন্যান্য | Redis queue, S3-compatible object storage, FCM, SMS gateway |

**Module-এর folder**

```
app/Modules/
  Core/       Account, Business, Location, MasterData, Inventory, Party, Purchase,
              Sales, Ledger, Notification, Report, Admin, Sync, Security,
              ModuleRegistry, Billing, Asset, Document, Qr, Operation
  Commerce/   Pos, Seller, Storefront, Order, Payment, Delivery, Review, Promotion
  AI/         Assistant
  Agri/       Farm, CropCycle, Labor, Harvest
  Transport/  Fleet, Collection, RentTrip
```

প্রতিটা module-এর একটা manifest থাকবে: key, layer, নাম (বাংলা/English), নির্ভরতা, permission, menu, report, billable unit ও settings schema।

**Data model (প্রস্তাব; ERD-তে চূড়ান্ত)**

যেকোনো ব্যবসার তথ্য ঘুরেফিরে কয়েক রকম: মানুষ, জিনিস, পণ্য, একটা কাজের চক্র, লেনদেনের কাগজ আর টাকার হিসাব। প্রতিটার জন্য একটা করে সার্বজনীন table থাকবে, যা সব vertical ব্যবহার করবে। গাড়ির model বা মাটির ধরনের মতো যে তথ্য শুধু এক ধরনের row-এ থাকে, তা যাবে সেই table-এর JSONB column-এ।

| সার্বজনীন table | JSONB column | কী থাকে | মালিক module |
|---|---|---|---|
| `businesses` | `settings` | Business ও branch-এর setting | M02 |
| `parties`, `party_roles` | `meta` | Customer, supplier, শ্রমিক, আড়তদার, driver, জামিনদার, mechanic | M10 |
| `assets` | `attributes` | জমির plot, পাম্প, দোকানঘর, গাড়ি, যন্ত্র, গ্রাহকের গাড়ি | M33 |
| `items`, `stock_movements` | `attributes` | বীজ, সার, ফসলের lot, দোকানের পণ্য, parts | M04, M09 |
| `operations` | `meta` | Crop cycle, trip, ভাড়ার booking, job card | M41 |
| `vouchers`, `voucher_lines` | `meta` | বিক্রি, কেনা, POS bill, দৈনিক জমা, ভাড়ার invoice, service bill | M13.12 |
| `ledger_entries`, `ledger_lines` | নেই | সব টাকার হিসাব | M13 |
| `activities` | `data` | সেচ, সার দেওয়া, stock গণনা, গাড়ির service, দুর্ঘটনা, কাজের ধাপ | M41 |
| `documents` | `data` | দলিল, খতিয়ান, trade license, fitness, tax token, warranty | M34 |
| `schedules` | `rule` | Crop calendar, দাদন ও কিস্তি, দৈনিক target, service reminder | M41 |
| `attachments` | নেই | ছবি ও file-এর metadata (file থাকে object storage-এ) | M34 |
| `entity_types`, `field_definitions` | `rules` | প্রতিটা type-এর JSONB field: label, ধরন, নিয়ম | M31 |

এর বাইরে যে table থাকবে:

- **Registry ও billing:** `modules`, `business_type_presets`, `business_modules (business_id, module_key, enabled, settings JSONB, enabled_at, disabled_at)`, `subscriptions`, `billing_meters`, `platform_invoices`, `credit_ledger`
- **AI:** `ai_requests (business_id, user_id, feature, model, tokens, cost, result_status)`
- **Commerce-এর নিজস্ব table:** order, payment, settlement, delivery। এগুলোর নিজস্ব জটিল status আর আইনি audit আছে, তাই এরা নিচের সিঁড়ির ধাপ ৪-এ পড়ে।
- **System table:** user ও auth, location, sync log, audit log

**Column না JSONB: চার ধাপের সিঁড়ি**

1. **সাধারণ column:** সব type-এ লাগে; join, filter, sort বা unique করতে হয়; টাকা, পরিমাণ, তারিখ, status, FK। যেমন `business_id`, `cost`।
2. **JSONB:** শুধু এক type-এর বৈশিষ্ট্য, মূলত দেখানোর জন্য। নতুন field মানে `field_definitions`-এ নতুন row, migration নয়। যেমন গাড়ির `model`, জমির `soil`।
3. **Generated column ও index:** JSONB-এর যে key প্রায়ই খোঁজা হয়, sort হয় বা unique হতে হবে। যেমন গাড়ির `reg_no` (business-এর ভেতরে unique), জমির `area_dec`।
4. **আলাদা table:** নিজস্ব জটিল status, ১:N অনেক row, অন্য table থেকে FK, বা আইনি audit। যেমন order, payment, settlement।

নিচ থেকে উপরে ওঠা একটা migration-এই হয়ে যায়, কিন্তু উপর থেকে নামা কঠিন। তাই ধাপ ২ দিয়ে শুরু হবে, আর দরকার প্রমাণ হলে উপরে তোলা হবে। এই কারণে জমির plot আর গাড়ির জন্য এখনই আলাদা `farm_plots` বা `vehicles` table হবে না; সেগুলো `assets`-এর row, type অনুযায়ী।

**Ledger line-এর dimension**

`ledger_lines`-এ কোনো JSON থাকবে না। টাকা থাকবে `NUMERIC(14,2)`-এ, আর চারটা dimension column থাকবে:

- `party_id`: কার কাছে কত বাকি
- `asset_id`: জমি বা গাড়ি অনুযায়ী লাভ
- `operation_id`: crop cycle, trip বা job card-এর লাভ
- `branch_id`: শাখা অনুযায়ী হিসাব

Entry-তে `source_type` আর `source_id` থাকবে, যাতে বোঝা যায় কোন voucher থেকে এসেছে। এতে যেকোনো vertical-এর লাভ একই query দিয়ে বের হবে।

`assets`, `field_definitions` আর `ledger_lines`-এর প্রস্তাবিত DDL আছে [Architecture page](architecture/index.html#data)-এ।

**বাধ্যতামূলক নিয়ম**

1. প্রতিটা business record-এ `business_id` থাকবে; ownership আর permission server-এ যাচাই হবে।
2. প্রতিটা business-এর হিসাব আলাদা থাকবে (farm, shop, transport); combined summary শুধু দেখার জন্য।
3. টাকা, stock আর balance-এর পরিবর্তন database transaction-এর ভেতরে, double-entry-তে হবে। Edit বা delete নয়, শুধু reversal। বন্ধ হওয়া সময়ের হিসাব বদলাবে না।
4. টাকা ও পরিমাণ `NUMERIC`-এ রাখা হবে; floating point নয়।
5. Order আর payment API-তে idempotency key থাকবে। Gateway-এর callback server থেকে যাচাই হবে।
6. ছবি আর document থাকবে object storage-এ; metadata আর ownership PostgreSQL-এ।
7. NID আর অন্যান্য সংবেদনশীল তথ্য encrypted থাকবে, log-এ mask করা থাকবে।
8. Personal data-র শ্রেণি, কোথায় রাখা হবে আর কতদিন, তা লিখিত থাকবে। বাইরের service (storage, push, SMS, error tracking, AI provider, GPS partner) এর আওতায় পড়বে।
9. আইনত যে লেনদেন রাখতে হয়, account delete হলেও সেগুলো পরিচয় সরিয়ে রাখা হবে।
10. বাংলা input Unicode normalize করা হবে আর বাংলা অঙ্ক রূপান্তর করা হবে। Database UTF-8 locale-এ থাকবে; search আগে test করা হবে।
11. বাংলা PDF আর receipt আসল device ও printer-এ test করা হবে।
12. OTP-তে সংখ্যা আর খরচের সীমা থাকবে; admin-এ দ্বিতীয় ধাপের login থাকবে।
13. Hosting বাছাই হবে data location, active user, workload, backup আর budget দেখে।
14. Core আর Commerce-এর code কোনো vertical-এর namespace ব্যবহার করবে না, আর এক vertical আরেক vertical-কে ব্যবহার করবে না। CI-তে architecture test (Pest `arch()` বা Deptrac) দিয়ে এটা আটকানো হবে।
15. প্রতিটা route আর background job-এ module চালু আছে কিনা server যাচাই করবে (`module:<key>` middleware আর service-এ check)।
16. Module বন্ধ করলে data মুছবে না। Billing বকেয়া থাকলেও data export বন্ধ হবে না।
17. AI §৬-এর নিয়ম মেনে চলবে; AI-এর লেখা কিছুই সরাসরি database-এ যাবে না।
18. Flutter app একটাই থাকবে। Menu আর screen আসবে server-এর module তালিকা থেকে। প্রতিটা vertical যোগ হওয়ার পর app-এর size মেপে দেখা হবে।
19. টাকা, পরিমাণ, FK, status আর হিসাবের তারিখ কখনো JSONB-এ থাকবে না; এগুলো আসল column হবে, দরকারমতো CHECK সহ।
20. প্রতিটা JSONB key `field_definitions`-এ নিবন্ধিত থাকবে। Server সেই নিয়মে validate করবে আর অজানা key নেবে না। Key-এর নাম কখনো বদলানো হবে না; নতুন key যোগ করে পুরনোটা `retired_at` দিয়ে অবসরে পাঠানো হবে, কারণ পুরনো row আর offline phone পুরনো key-ই পাঠাবে।
21. JSONB-এর যে key প্রায়ই খোঁজা হয়, sort হয় বা unique হতে হবে, তার জন্য generated column আর index থাকবে। Index ছাড়া JSONB দিয়ে বড় report চলবে না।
22. NID, মোবাইল নম্বরের মতো সংবেদনশীল তথ্য সাধারণ JSONB-এ থাকবে না; সেগুলো নিয়ম ৭ মেনে encrypted column-এ থাকবে।
23. নতুন table তৈরি হবে শুধু সিঁড়ির ধাপ ৪-এর শর্ত মিললে। কেন লাগল, তা সেই vertical-এর reuse map-এ লেখা থাকবে।

## ৮. Non-functional target (প্রস্তাব; DISC-09-এ চূড়ান্ত)

| বিষয় | লক্ষ্য |
|---|---|
| সর্বনিম্ন phone | Android 8 |
| App download size | সব vertical মিলিয়েও ৩০ MB-এর মধ্যে |
| Offline | ৭ দিনের entry, কিছু না হারিয়ে |
| সাধারণ screen | Local data থেকে ২ সেকেন্ডের মধ্যে |
| AI draft | Online-এ ৫ সেকেন্ডের মধ্যে |
| AI খরচ | প্রতি business-এ মাসিক সীমা; সংখ্যাটা DISC-11-এ ঠিক হবে |
| Backup | সর্বোচ্চ ১৫ মিনিটের data হারাতে পারে; ৪ ঘণ্টার মধ্যে আবার চালু |
| Uptime | মাসে ৯৯.৫% |

## ৯. ClickUp workspace setup

**ClickUp Space-এর পরিকল্পিত নাম** — HisabDali

**List (১৬টি):** Product & Discovery · UX/UI · Backend & Database · Location & Master Data · Module Registry & Billing · Web Frontend · Mobile App · AI · Marketplace & Order · Payment & Delivery · Transport · Admin · QA & Security · Compliance · Release & Operations · Later Releases

**Status flow:** Backlog → Ready → In Progress → Code Review → QA → Blocked → Done

**Task field:** Owner, priority, estimate, milestone, dependency, acceptance criteria, test notes, release tag, layer tag (core, commerce, ai, agri, transport)

**Definition of Done:** acceptance criteria পূরণ হয়েছে; validation আর authorization আছে; mobile screen যাচাই হয়েছে; code review আর QA পাস করেছে; documentation update হয়েছে; কোনো critical বা high defect নেই। টাকা বা stock বদলায় এমন কাজে reconciliation test পাস করতে হবে। নতুন module-এ manifest আর architecture test থাকতে হবে।

**CSV import**

- v4-এর task CSV এখনো তৈরি হয়নি। [03_ClickUp_Tasks.csv](03_ClickUp_Tasks.csv) আর [04_ClickUp_Changes_v3.csv](04_ClickUp_Changes_v3.csv) এখনো v3 অনুযায়ী।
- v3-এর R3 tag-এর ১০টি task (M27–M30) v4-এ R4। এর মধ্যে M27.02-এর task যাবে M36.02-তে।
- নতুন ৬৮টি sub-module আর DISC-11/12/13 ও LEG-13/14/15-এর task আলাদা CSV-তে আসবে।
- ClickUp-এর official CSV format যাচাই করা হয়নি, তাই প্রথমে ৫–১০টি row দিয়ে test করুন।

## ১০. Team (প্রস্তাবিত ৭–৮ জন)

| Role | জন | প্রধান দায়িত্ব |
|---|---|---|
| Product owner / lead | ১ | Scope, সাক্ষাৎকার, priority, acceptance, আইনি follow-up, release ও vertical-এর সিদ্ধান্ত |
| Backend / database | ২ | ERD, registry, posting service, API, business rule, authorization, sync API, payment ও courier integration, admin panel, AI gateway |
| Web (Laravel Blade) | ১ | Storefront, business panel, dashboard, বাংলা UX |
| Flutter | ১–২ | App, server থেকে আসা menu, offline sync, notification, device testing |
| UI/UX | ১ (part time হতে পারে) | Flow, বাংলা-first screen, prototype test, business type অনুযায়ী onboarding |
| QA / DevOps | ১ | Test, security, staging, backup, monitoring, release, business type অনুযায়ী test matrix |
| বাইরের পরামর্শক | প্রয়োজনে | আইনজীবী, কর পরামর্শক, হিসাবরক্ষক |

R1 ৯২ থেকে বেড়ে ১১৫ sub-module হয়েছে। R2 আর R3 একসাথে চালাতে হলে আরও ১ জন backend আর ১ জন Flutter লাগবে; নাহলে একটা শেষ হওয়ার পরে আরেকটা শুরু হবে। Estimate করার পরে team আর সময় যাচাই করতে হবে।

## ১১. Milestone

তারিখ discovery-র পরে estimate করা হবে। প্রতিটা milestone-এর পুরো sub-module তালিকা Module list-এর Build order-এ আছে।

| Milestone | Release | v4-এ যা যোগ হলো | Exit condition |
|---|---|---|---|
| MS0 Discovery | R1 | DISC-11 AI PoC শুরু; LEG-14 | PRD আর scope অনুমোদিত; pilot উপজেলা ঠিক; G1–G4 ও G2-এর AI অংশের উত্তর পাওয়া গেছে |
| MS1a UI prototype | R1 | UI-first ধাপ (Delivery approach): ভাগ ১ website, ভাগ ২ দুই dashboard layout, ভাগ ৩ CRUD module একে একে | ভাগ ১: website-এর সব পাতা (public, login, নিবন্ধন, পাসওয়ার্ড ভুলে গেলে, দোকানের নমুনা পাতা) বাংলা ও ইংরেজিতে খোলে। ভাগ ২: গ্রাহকের ও admin-এর আলাদা dashboard layout, sidebar menu, top bar, notification, প্রোফাইল, সেটিং, পাসওয়ার্ড বদল আর থিম বদল (আলো/অন্ধকার, রং) কাজ করে। ভাগ ৩: প্রতিটা module-এর চারটা পাতা সব ঘর ও নিয়মসহ খোলে; অনুমোদিত module-এর store/update/delete একসাথে চালু আর ফিচার টেস্ট পাস। প্রতিটা ভাগ owner PDF দেখে অনুমোদন দিয়েছেন |
| MS1 Foundation | R1 | M31.01–06, M13.11, M04.06 | Auth, consent, location, ledger, posting service, registry, field definition, API, web ও app shell, admin তৈরি; একটা module চালু/বন্ধ করলে API, menu ও sync সেটা মানে; অজানা JSONB key server ফেরত দেয়; architecture test CI-তে চলে; বাংলা search ও PDF test পাস |
| MS2 Farm workflow | R1 | M31.07, M33.01, M34.01, M41 (সব) | Farm থেকে harvest পর্যন্ত entry offline-এ চলে আর sync হয়; plot asset হিসেবে থাকে, আর তার form `field_definitions` থেকে তৈরি হয়; crop cycle একটা operation |
| MS3 Stock ও হিসাব | R1 | M10.04/05/06, M12.05, M13.12, M13.13, M13.17, M22.06/07, M24.12, M26.10, M32.04/08, M33.02 | Stock, কেনা-বেচা, বাকি, খরচ মেলে; সব লেনদেন সার্বজনীন voucher-এ; crop cycle (operation) আর plot অনুযায়ী লাভ মেলে |
| MS4 R1 pilot | R1 | M13.14, M23.06, M24.10, M32.09/10, M36.01/02/07/08, DISC-13, LEG-13 | Report, QA, restore, monitoring ঠিক আছে; একটি উপজেলায় pilot চলে; AI entry beta-র মান ও খরচ মাপা হয়েছে; দাম নিয়ে pilot user-দের মত নেওয়া হয়েছে |
| MS5 Shop, Seller ও Billing | R2 | M12.06–09, M13.15/18, M32.01–03/06/07/11–13, M34.02–04, M36.03, M24.11 | POS-এর হিসাব ঠিক; seller ও license যাচাই হয়; trial → invoice → payment → সীমিত mode পুরোটা test পাস |
| MS6 COD marketplace (সীমিত pilot) | R2 | M36.05 | Order → delivery → COD আর দেনা মেলে; সময়সীমা ও complaint চলে; কোনো oversell নেই |
| MS7 Online payment | R2 | M13.16, M32.05, M36.04 | Live-এর আগে security test হয়েছে; payment, refund, payout আর subscription-এর automatic payment মেলে |
| MS8 Courier ও agent | R2 | — | চার পদ্ধতিতেই COD reconciliation মেলে |
| MS9 Launch | R2 | M15.14, M35.01–03, M79.01–09, M80.01–11/14/16 | Pilot ও security review পাস; online ও COD দুটো নিয়েই public launch |
| MS10 Transport foundation | R3 | DISC-12, LEG-15, M13.10, M13.20, M33.03/04, M37.01–04, M38.01–05, M80.12/13, M81.01–11/14/15 | ৫–১০ জন owner-এর এক মাসের দৈনিক জমা, বাকি আর খরচ মেলে |
| MS11 Transport pilot | R3 | M23.07, M35.04, M36.06, M37.05/06, M38.06, M39, M80.15, M81.12/13 | Pilot পাস; প্রতি গাড়ির bill চলে; pilot owner-দের অন্তত অর্ধেক টাকা দিতে রাজি |

R3 যদি R2-র আগে শুরু হয়, তাহলে MS10 শুরু হবে MS4-এর পরেই। সেক্ষেত্রে M32 (M32.05 বাদে) আর M34.02–04 MS10-এ চলে আসবে।

## ১২. আইনি ও business prerequisite

| বিষয় | করণীয় | Task | কখনের আগে |
|---|---|---|---|
| Platform কোম্পানি | Trade license, TIN, BIN/VAT, DBID | LEG-01 | MS5 |
| Payment license ও escrow | Split settlement, টাকা রাখা আর COD সংগ্রহ নিয়ে লিখিত উত্তর; merchant account | LEG-03, LEG-07 | উত্তর MS1-এর আগে; account MS7-এর আগে |
| Digital commerce-এর দায়িত্ব | বর্তমান guideline মেলানো, compliance officer | LEG-11 | MS6 |
| কৃষি উপকরণ | Premises license, বিজ্ঞাপনের license, সার ও বীজের শর্ত | LEG-02 | MS5 |
| Data সুরক্ষা | গেজেট পড়া: consent, export, delete, breach, data কোথায় রাখা যাবে | LEG-04, LEG-12 | MS1 |
| কর | VAT, উৎসে কর, invoice | LEG-09 | MS6 |
| Business-এর VAT | ব্যবহারকারী business-এর VAT হার, অব্যাহতি আর মূসক ফর্মের format NBR-এর বর্তমান নিয়মে যাচাই (M13.18, G9) | নতুন | MS5 |
| SMS | Gateway account (Bulk SMS BD), sender ID; business-এর masking, BTRC-র নিয়ম, বাংলা SMS-এর part গণনা (G11) | LEG-05 | MS1; masking MS3 |
| App store | Organization account, D-U-N-S, verification | LEG-10 | MS4 |
| Policy page | Terms, privacy, return ও refund | LEG-06 | MS4 |
| Courier | Merchant account, API, কৃষিপণ্য নিয়ে লিখিত শর্ত | LEG-08 | MS8 |
| SaaS subscription | Subscription fee-র VAT ও invoice; SMS/AI credit আগে বিক্রি; subscription terms | LEG-13 | MS5; SMS pack বিক্রির অংশ MS3 |
| AI provider | দেশের বাইরের AI service-এ ব্যবসার data পাঠানো যাবে কিনা; provider-এর data রাখার শর্ত; user consent | LEG-14 | MS4 (AI beta) |
| Transport | Driver-এর NID ও license রাখা; (R4) GPS partner-এর সাথে চুক্তি | LEG-15 | MS10 |

অনুমোদন পেতে সময় লাগে, তাই MS0 থেকেই আবেদন শুরু করতে হবে।

## ১৩. Success measure

**Platform (সব release-এ):** business type অনুযায়ী active business, প্রতি business-এ কতগুলো module চালু, সাপ্তাহিক active ব্যবহার, একাধিক business চালানো user-এর সংখ্যা।

**R1:** onboarding শেষ করার হার, সাপ্তাহিক active farmer, crop cycle-এর সংখ্যা, প্রতি cycle-এ activity, বিক্রি-কেনার reconciliation, কাজ শেষ করতে কত সময় লাগে, sync ব্যর্থতার হার, মেলানো বাকি stock ঘাটতি, pilot feedback, critical defect।

**AI:** কতগুলো draft কোনো বদল ছাড়াই confirm হলো, ভুল draft-এর হার, প্রতি business-এ মাসিক খরচ, AI entry দেওয়া user-দের retention।

**R2:** active seller, listing, order-এর সংখ্যা, সময়সীমার মধ্যে handover ও delivery, cancel আর COD প্রত্যাখ্যানের হার, ৭২ ঘণ্টায় complaint নিষ্পত্তি, dispute-এর হার, payout ও COD reconciliation (লক্ষ্য ১০০% মিল), oversell (লক্ষ্য শূন্য)। Billing: trial থেকে paid হওয়ার হার, মাসিক আয়, বকেয়া, churn।

**R3:** active গাড়ির সংখ্যা, দৈনিক জমা entry কতটা নিয়মিত, বাকি আদায়ের হার, pilot owner-দের মধ্যে কতজন paid হলো।

## ১৪. ঝুঁকি

| ঝুঁকি | করণীয় |
|---|---|
| "সব SME" বলতে গিয়ে scope অনেক বড় হয়ে যাওয়া | এক সময়ে একটাই vertical; নতুন vertical-এর শর্ত (§১); R1 pilot পার না হলে R2 বা R3 শুরু নয় |
| Core বেশি generic হয়ে যাওয়া, অথবা কৃষির সাথে বাঁধা থেকে যাওয়া | "দুবার দরকার হলে তবেই generic"; Transport-এর জানা চাহিদা দিয়ে ERD review |
| JSONB-এ এলোমেলো key জমে যাওয়া, report ধীর হয়ে যাওয়া | §৭-এর নিয়ম ১৯–২৩: প্রতিটা key `field_definitions`-এ নিবন্ধিত, server validation, key-এর নাম বদল নিষেধ, প্রায়ই খোঁজা key-এ generated column ও index; প্রতি milestone-এ ধীর query-এর তালিকা দেখা |
| Payment license বা escrow না পাওয়া | MS0-এ উত্তর নেওয়া; দুই mode-এর design; দেরি হলে Transport (R3) আগে এনে আয় শুরু করা যায় |
| আইনি বাধা (কৃষি উপকরণ) | উত্তর না আসা পর্যন্ত restricted category বন্ধ |
| হিসাবে ভুল | Costing ও transport-এর হিসাবের নিয়ম আগে অনুমোদন; উদাহরণ দিয়ে test |
| AI ভুল entry দেওয়া | শুধু draft আর confirm; মান মাপা; খারাপ হলে registry থেকে বন্ধ করা যাবে |
| AI-এর খরচ বেশি হওয়া | Business অনুযায়ী সীমা, credit, ছোট কাজে সস্তা model |
| AI-এর মাধ্যমে data দেশের বাইরে যাওয়া | G2 / LEG-14; mask; উত্তর না এলে AI বন্ধ থাকবে |
| একটা app বড় ও জটিল হয়ে যাওয়া | Server থেকে menu, size-এর বাজেট, business type অনুযায়ী test matrix |
| কেউ subscription না নেওয়া | Pilot-এ দাম যাচাই (DISC-13); কৃষকের মূল হিসাব বিনামূল্যে; marketplace commission আলাদা আয় |
| Transport-এ আগে থেকে প্রতিষ্ঠিত প্রতিযোগী | AI, একাধিক business আর marketplace দিয়ে পার্থক্য; DISC-12-এ খোঁজা কেন owner-রা app বদলাবে |
| Offline sync জটিল | Append-only, client ID, idempotency; MS2 থেকে test |
| Oversell | বরাদ্দ, row lock, আলাদা test |
| COD-এর টাকা আটকে থাকা বা প্রত্যাখ্যান | টাকা কার হাতে তা ঠিক রাখা, limit, দৈনিক reconciliation, history |
| Courier কৃষিপণ্য না নেওয়া | Seller, pickup আর agent-কে মূল পথ ধরা |
| গ্রামের data অসম্পূর্ণ | Pilot এলাকা যাচাই, প্রস্তাব আর approval |
| বাংলা search বা print ভেঙে যাওয়া | MS1-এ প্রমাণ করা |

## ১৫. ধরে নেওয়া বিষয় ও খোলা প্রশ্ন

**ধরে নেওয়া হয়েছে:** ক্রেতা মানে সাধারণ ক্রেতা, পাইকার, কৃষক ও দোকান; platform commission নেবে; প্রথম vertical কৃষি; দ্বিতীয় vertical Transport (প্রস্তাব)।

**প্রশ্ন ও সিদ্ধান্ত**

1. Commission-এর হার কত, কোন পণ্যে কত?
2. Delivery charge কে ঠিক করবে? Courier-এর আসল charge বেশি হলে বাড়তি টাকা কে দেবে?
3. Return-এর সময়সীমা কত? পচনশীল পণ্যে কী নিয়ম? ব্যর্থ delivery-র খরচ কার?
4. কোন payment provider ব্যবহার হবে, আর তারা split settlement দিতে পারে কিনা?
5. COD order limit আর commission দেনা limit কত?
6. দুর্বল network-এ agent কীভাবে delivery-র প্রমাণ দেবে?
7. Pilot উপজেলা কোনটি?
8. দরদাম আর পাইকারি quote কি MS9-এর আগেই লাগবে?
9. R1 ছোট করতে হলে এগুলো কি pilot-এর পরে যেতে পারে: M01.07, M05.04, M07.04, M09.04, M13.05, M23.04?
10. Stock valuation weighted average-এ চলবে? ওজনে কত পার্থক্য পর্যন্ত buyer-এর অনুমোদন ছাড়া মেনে নেওয়া যাবে?
11. Online payment দেরি হলে শুধু COD দিয়ে public launch করবেন, নাকি অপেক্ষা করবেন? (বর্তমান পরিকল্পনা: দুটো একসাথে)
12. AI entry R1 pilot-এ রাখা হবে কি, G7-এর PoC পাস করলে? (v4-এর প্রস্তাব: হ্যাঁ, beta হিসেবে)
13. Subsidy-র সার আর বালাইনাশক বাদ দিয়ে marketplace launch করা চলবে?
14. R3 (Transport) কখন হবে: R2-র আগে, সমান্তরালে, নাকি পরে?
15. ~~দাম কত হবে? কৃষকের মূল হিসাব কি বিনামূল্যে থাকবে? দোকান, supplier ও transport-এর billable unit আর মাসিক দাম কত? Trial কত দিনের? Postpaid না prepaid?~~ **ঠিক হয়েছে (13 December 2026):** শুরুর মান "আয়ের মডেল"-এর "শুরুর দাম" টেবিলে: মূল fee ৳০ / ৳১৯৯ / ৳৩৯৯ / ৳৭৯৯, ১ মাস trial, ৭ দিন grace, দ্বিতীয় business-এ ১০% আর পরেরগুলোতে ২০% ছাড়, SMS pack ৳০.৩৬–০.৫০ প্রতি SMS, prepaid। Billable unit হলো business; user, outlet আর গাড়ি add-on। সব admin বদলাতে পারবে।
16. ~~Marketplace-এ শুধু কৃষিপণ্য আর উপকরণ থাকবে, নাকি সব দোকানের সব পণ্য?~~ **ঠিক হয়েছে (13 December 2026):** যে কেউ বিক্রি করতে পারবে, আইনে বৈধ সব পণ্য; সীমাবদ্ধ category (বালাইনাশক, বীজ, সার, ওষুধ ইত্যাদি) license ও আইনি অনুমতি না আসা পর্যন্ত বন্ধ। Stock রাখে এমন সব business type-এ Seller Center ঐচ্ছিক। সহজ listing: M15.09–12।
17. দ্বিতীয় vertical কি Transport-ই হবে, নাকি দোকান/retail বা অন্য কিছু?
18. সব plan-এ সব feature থাকবে, নাকি plan অনুযায়ী feature আলাদা হবে?
19. Driver-কে app-এ login দেওয়া হবে কি?
20. **চূড়ান্ত ব্র্যান্ড** — বাংলা হিসাবডালি, ইংরেজি HisabDali। একই ব্র্যান্ড সব ব্যবসার ধরনে প্রযোজ্য। ট্যাগলাইন (1 January 2027 থেকে; ব্যক্তি, পরিবার আর কৃষকের হিসাবও বোঝায়) — *জীবনের সব হিসাব, এক ডালিতে।* English tagline (প্রস্তাব) — *All of life's accounts, in one place.* Logo — ডালি, তিনটা দণ্ড আর পাতা (`HisabDaliApplication/public/brand/icon.svg`)।
21. Business নিজে custom field যোগ করতে পারবে কি (যেমন দোকানের পণ্যে নিজের একটা ঘর)? পারলে কোন release-এ, আর কোন plan-এ?
