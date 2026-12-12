# হিসাবডালি (HisabDali) — সিদ্ধান্তের প্রশ্ন ও আনুমানিক উত্তর

Draft · 13 December 2026 · Owner: Softech Bangladesh · সাথের document: [Project Plan v4](02_Project_Plan_v4.md), [Audit report](00_Audit_Report.md), [Module v4](01_Modules_SubModules.md)

প্রতিটা প্রশ্নের পাশে একটা **আনুমানিক উত্তর** আছে। এগুলো প্রস্তাব, চূড়ান্ত নয়। পড়ে "সিদ্ধান্ত" ঘরে লিখুন: ✔ মানলাম · ✎ বদলাব (কী) · ? আরও তথ্য লাগবে।

**আস্থা:** উচ্চ = plan, audit বা সাধারণ নিয়ম থেকে পরিষ্কার · মাঝারি = যুক্তিসংগত অনুমান · কম = interview, আইনজীবী বা হিসাবরক্ষক ছাড়া বলা যায় না

## কেন এই list

13 December-এর review-এ (investor-এর চোখে দেখা) মূল সমস্যা ছিল:

- কোনো customer interview হয়নি (DISC-01 এখনো Backlog), অথচ ৪১টা module আর ২৩৩টা sub-module লেখা হয়ে গেছে।
- এক product-এ পাঁচটা ব্যবসা: কৃষির হিসাব, সব দোকানের POS, marketplace, delivery আর transport।
- R1-এর user (কৃষক) টাকা দেবে না; প্রথম আয় R2-তে, অন্তত ১২ মাস পরে।
- Free হিসাবের app (TallyKhata, Hishabee) আর কৃষি-প্রতিষ্ঠান (iFarmer, WeGro) plan-এ বিশ্লেষণ করা হয়নি।
- Marketplace-এর payment license (G1) আর বালাইনাশক ও সারের প্রশ্ন (G3) এখনো খোলা।

প্রস্তাবিত পথ: **একটা paying customer (কৃষি উপকরণের dealer), একটা কাজ (ফসল-মৌসুমের বাকির হিসাব), ৯০ দিনে প্রমাণ।** নিচের উত্তরগুলো এই পথ ধরে দেওয়া। অন্য পথ বাছলে উত্তর বদলাবে।

## এই সপ্তাহে যে ৫টা সিদ্ধান্ত লাগবে

| # | সিদ্ধান্ত | প্রস্তাব | প্রশ্ন |
|---|---|---|---|
| ১ | প্রথম customer কে | কৃষি উপকরণের dealer ও খুচরা দোকান | ক১ |
| ২ | Plan v4-এর build থামানো | হ্যাঁ; interview শেষ না হওয়া পর্যন্ত নতুন code নয় | ক৭ |
| ৩ | আলাদা team ও budget | ৩–৪ জন পুরো সময়; ৬ মাসের খরচের সীমা | ঙ১, ঙ২ |
| ৪ | Interview শুরু | এই মাসেই, Boro মৌসুমে | খ১ |
| ৫ | কোন ফল দেখলে এগোবেন | মাস ৬-এ ২০+ dealer নিজের টাকায় দিচ্ছে কিনা | খ৪ |

## ক. Strategy ও scope

| # | প্রশ্ন | আনুমানিক উত্তর | আস্থা | সিদ্ধান্ত |
|---|---|---|---|---|
| ক১ | প্রথম টাকা-দেওয়া customer কে? | **কৃষি উপকরণের dealer ও খুচরা দোকান** (বীজ, সার, বালাইনাশক)। এরা কৃষককে বাকিতে বিক্রি করে, ফসল উঠলে আদায় করে, হাতে খাতা রাখে, license থাকায় খুঁজে পাওয়া সহজ, আর টাকা দেওয়ার সামর্থ্য আছে। বিকল্প ১: Transport owner — গাড়িপ্রতি টাকা দেওয়ার অভ্যাস আছে, কিন্তু amar-auto আগে থেকেই আছে। বিকল্প ২: Plan v4 যেমন আছে — সুপারিশ নয়। | মাঝারি | |
| ক২ | কৃষক কি সরাসরি user হবে? | **না, dealer-এর মাধ্যমে।** কৃষক free; dealer-এর খাতায় customer হিসেবে থাকবে, SMS-এ statement পাবে। প্রতিটা dealer নিজের কৃষকদের নিয়ে আসবে, তাই গ্রামে গ্রামে কৃষক খুঁজতে হবে না। কৃষকের নিজের app পরে, চাহিদা দেখা গেলে। | মাঝারি | |
| ক৩ | "সব SME" positioning এখন রাখবেন? | ব্র্যান্ড হিসাবডালি থাকবে, সব ব্যবসায় চলে। কিন্তু launch-এর বার্তা আর product শুধু dealer-এর জন্য। "সব ব্যবসার হিসাব" থাকবে long-term vision-এ। | উচ্চ | |
| ক৪ | TallyKhata বা Hishabee ছেড়ে dealer কেন আসবে? | অনুমান: ফসল-মৌসুম অনুযায়ী বাকি (আদায়ের তারিখ harvest-এ), কৃষকভিত্তিক মৌসুমের statement, lot, expiry ও license, সারের সরকারি দাম, কোম্পানির কাছে dealer-এর নিজের দেনা। এগুলো generic app-এ নেই। **Interview-এর প্রথম প্রশ্ন এটাই।** Dealer যদি বলে "TallyKhata-তেই চলে যায়", তাহলে ক১ বদলাতে হবে। | কম | |
| ক৫ | Marketplace (R2) কখন? | **এখন বন্ধ।** Dealer-এর পথ প্রমাণ হলে (খ৪) তারপর ভাবা হবে। এতে G1, G3 আর delivery-র ঝুঁকি এড়ানো যায়। | উচ্চ | |
| ক৬ | Transport (R3) কখন? | **পরে।** ক১-এ dealer ব্যর্থ হলে এটাই প্রথম বিকল্প। | মাঝারি | |
| ক৭ | Plan v4, SRS আর ClickUp task-এর কী হবে? | Archive করুন, মুছবেন না; long-term reference হিসেবে থাকবে। নতুন ৫–৬ পাতার MVP PRD আর ৪০–৬০টা task-এর নতুন CSV। কী থাকছে আর কী বাদ, তা ঘ১ ও ঘ২-এ। | উচ্চ | |
| ক৮ | AI কি MVP-তে থাকবে? | **না।** Interview-এ হাতে-কলমে test করুন: dealer মুখে বলবে, team-এর কেউ entry দেবে। খুব চাহিদা থাকলে MVP-র পরে। তখন পর্যন্ত G2-র AI অংশও লাগবে না। | উচ্চ | |
| ক৯ | Generic platform (module registry, `field_definitions`, ১২টা সার্বজনীন table) এখন বানাবেন? | **না।** Plan-এর নিজের নিয়ম: "দুবার দরকার হলে তবেই generic"। রাখবেন: `business_id`, double-entry ledger, append-only, offline sync, টাকায় NUMERIC। দ্বিতীয় vertical এলে তখন refactor। | উচ্চ | |

## খ. যাচাই ও pilot

| # | প্রশ্ন | আনুমানিক উত্তর | আস্থা | সিদ্ধান্ত |
|---|---|---|---|---|
| খ১ | কতজনের সাক্ষাৎকার, কবে? | ৩০ জন dealer বা দোকানি আর ১৫ জন কৃষক, ২টা জেলায়, ৩ সপ্তাহে। এখন Boro মৌসুমে বাকি দেওয়া চলছে, তাই আসল আচরণ দেখার ভালো সময়। তবে dealer ব্যস্ত, তাই প্রতিটা ২০–৩০ মিনিটে রাখুন। মূল প্রশ্ন: বাকি কীভাবে লেখেন, বছরে কত টাকা আদায় হয় না, এখন কোনো app ব্যবহার করেন কিনা, মাসে কত দেবেন। | উচ্চ | |
| খ২ | Pilot কোথায় (Plan প্রশ্ন ৭)? | যেখানে Softech-এর পরিচিত dealer বা লোক আছে, সেটাই প্রথম পছন্দ। তা না হলে যেখানে input বেশি ব্যবহার হয় (যেমন সবজি-প্রধান যশোর বা ধান-প্রধান বগুড়া; শুধু উদাহরণ)। একটা উপজেলায় ঘন pilot করুন, ছড়িয়ে নয়। | মাঝারি | |
| খ৩ | MVP কবে চালু? | Interview ৩ সপ্তাহ, build ৮–১০ সপ্তাহ: মার্চ ২০২৭-এর মাঝামাঝি থেকে শেষ। এপ্রিল–মে-তে Boro ফসল ওঠে, তখনই বাকি আদায় হয়; তার আগে চালু হলে product-এর সবচেয়ে বড় test পাবেন। Dealer-এর খাতার পুরনো বাকি app-এ তুলতে field person-এর সাহায্য লাগবে। | মাঝারি | |
| খ৪ | কী দেখলে আরও টাকা ঢালবেন (go/no-go)? | মাস ৬-এ: ২০+ dealer নিজের টাকায় টানা ৩ মাস দিচ্ছে; ৬০%+ dealer প্রতি সপ্তাহে ব্যবহার করছে; dealer-প্রতি গড়ে ৫০+ কৃষকের হিসাব; ১টা lender বা input কোম্পানি pilot-এ রাজি। না হলে ক১-এর বিকল্পে যান অথবা থামান। সংখ্যাগুলো অনুমান। | মাঝারি | |
| খ৫ | Pilot-এ কি free দেবেন? | প্রথম মাস free, দ্বিতীয় মাস থেকে টাকা নেবেন। কেউ না দিলে সেটাই সবচেয়ে দরকারি তথ্য। Plan v4-এ পুরো pilot free ছিল; তাতে কেউ টাকা দেবে কিনা মাপা যায় না। | মাঝারি | |

## গ. আয় ও দাম

| # | প্রশ্ন | আনুমানিক উত্তর | আস্থা | সিদ্ধান্ত |
|---|---|---|---|---|
| গ১ | Dealer-এর মাসিক দাম কত (Plan প্রশ্ন ১৫)? | অনুমান ৳৩০০–৫০০/মাস। Interview-এ তিনটা দাম test করুন: ৳২০০, ৳৪০০, ৳৮০০। মৌসুমি plan-ও দেখুন (৬ মাস একসাথে, ছাড়সহ), কারণ dealer-এর হাতে টাকা আসে ফসলের পরে। | কম | ✔ শুরুর মান (admin বদলাতে পারবে): ছোট ৳১৯৯, মাঝারি (dealer) ৳৩৯৯, বড় ৳৭৯৯ প্রতি business প্রতি মাস; ৬ মাসে ১০% ছাড়, ১২ মাসে ২ মাস বিনামূল্যে। বিস্তারিত ও উৎস Plan-এর "শুরুর দাম" টেবিলে (13 December 2026) |
| গ২ | Free plan থাকবে? | কৃষকের জন্য সবসময় free। Dealer-এর জন্য free plan নয়, ৩০ দিনের trial। TallyKhata free; তাই free দিয়ে নয়, কম দাম আর পরিষ্কার পার্থক্য দিয়ে লড়তে হবে। | মাঝারি | ✔ প্রতিটা business default ১ মাস trial পাবে, তারপর মাসিক fee; admin business type বা plan অনুযায়ী trial বদলাতে আর কোনো type-এর দাম ০ রাখতে পারবে (13 December 2026) |
| গ৩ | Prepaid না postpaid? | Prepaid, bKash-এ। শুরুতে manual যাচাই, পরে automatic (Plan-এর M32-এর মতো)। | মাঝারি | ✔ Prepaid, মাসের শুরুতে, bKash বা Nagad-এ; শুরুতে manual যাচাই (13 December 2026) |
| গ৪ | Plan অনুযায়ী feature আলাদা হবে (Plan প্রশ্ন ১৮)? | শুরুতে একটাই plan। ৫০+ paying dealer হলে তখন tier। | উচ্চ | ✔ পুরোটা dynamic: platform admin fee system চালু বা বন্ধ করবে, আর business type, plan ও module অনুযায়ী দাম ও trial ঠিক করবে; শুরুতে একটাই plan দিয়ে চালু করা যাবে (13 December 2026) |
| গ৫ | কৃষকের SMS-এর খরচ কে দেবে? | Subscription-এ মাসে নির্দিষ্ট সংখ্যক SMS ধরা থাকবে (যেমন ২০০টা); বেশি লাগলে SMS credit কিনবে। Dealer-প্রতি SMS খরচ subscription-এর ২০%-এর নিচে রাখুন। | মাঝারি | ✔ SMS reminder পেতে business-কে HisabDali থেকে SMS pack কিনতে হবে; balance শেষ হলে শুধু app-এর ভেতরে reminder (13 December 2026)। Plan-এর সাথে default-এ কোনো SMS নেই, admin চাইলে দিতে পারবে; pack ১০০টা ৳৫০ থেকে ৫,০০০টা ৳১,৮০০ (প্রশ্ন ১৫) |
| গ৬ | Subscription ছাড়া বড় আয় কোথা থেকে? | (১) Input কোম্পানি: dealer-এর বিক্রি ও stock-এর তথ্য, dealer credit program। (২) Licensed lender (ব্যাংক, MRA-licensed MFI, NBFI): dealer-এর stock বা কৃষকের input loan-এর জন্য fee। Softech কখনো টাকা ধরবে না; lender সরাসরি দেবে। এক মৌসুমের data হলে কথা শুরু করুন (মাস ৪–৬)। | কম | |
| গ৭ | Dealer কি কৃষকের data lender-কে দিতে রাজি হবে? | অনুমান: শুধু তখন, যখন dealer নিজে লাভ পাবে (যেমন stock-এর জন্য loan) আর কৃষক আলাদাভাবে consent দেবে। Interview-এ জিজ্ঞাসা করুন। | কম | |
| গ৮ | Marketplace commission কত (Plan প্রশ্ন ১)? | এখন দরকার নেই (ক৫)। | উচ্চ | |

## ঘ. Product ও technology

| # | প্রশ্ন | আনুমানিক উত্তর | আস্থা | সিদ্ধান্ত |
|---|---|---|---|---|
| ঘ১ | MVP-তে কী থাকবে? | OTP ও PIN login; dealer-এর business; পণ্য (বীজ, সার, বালাইনাশক; lot ও expiry); কেনা এবং supplier ও কোম্পানির কাছে দেনা; বাকিতে বিক্রি; কৃষকের খাতা (নাম, ফোন, গ্রাম); ফসল-মৌসুম অনুযায়ী আদায়ের তারিখ; জমা নেওয়া; পুরনো খাতার বাকি দ্রুত তোলা (opening balance); SMS statement ও reminder; দৈনিক cash ও বাকির report; license ও expiry-র reminder; offline। মোটামুটি M01–M04, M09–M12, M13-এর ছোট অংশ, M22-এর SMS আর M25। | মাঝারি | |
| ঘ২ | এখন কী বাদ যাবে? | Farm ও crop cycle (M05–M08), POS (M14), marketplace (M15–M21), transport (M37–M40), AI (M36), QR, asset, document vault, module registry, `field_definitions`, dealer-এর web panel। | উচ্চ | |
| ঘ৩ | কোন platform-এ? | শুধু Android (Flutter)। Admin-এর জন্য internal web (Laravel + Blade)। Dealer-এর web panel আর iOS পরে। | উচ্চ | |
| ঘ৪ | Stack বদলাবেন? | না। Laravel, PostgreSQL আর Flutter থাকবে। | উচ্চ | ✔ Laravel + Blade (web ও admin), PostgreSQL, Flutter। Inertia, Vue ও Filament বাদ (13 December 2026) |
| ঘ৫ | Offline কতটা? | সব entry offline-এ চলবে। একটা দোকানে সর্বোচ্চ ২টা device; শুধু নতুন entry যোগ হবে, ভুল হলে reversal। একাধিক device-এর conflict জটিল, তাই শুরুতে সীমিত রাখুন। | মাঝারি | |
| ঘ৬ | Location কতদূর? | বিভাগ → জেলা → উপজেলা → ইউনিয়ন list থেকে বাছাই; গ্রাম লিখে দেবে (list পরে)। Plan-এর গ্রাম পর্যন্ত import এখন লাগবে না। | মাঝারি | |
| ঘ৭ | কৃষককে SMS কি সবসময় যাবে? | Dealer প্রতিটা কৃষকের জন্য চালু বা বন্ধ করবে। কেনার পরে statement default চালু থাকবে; আদায়ের reminder যাবে dealer চাইলে। জোর করে reminder গেলে dealer আর কৃষকের সম্পর্ক খারাপ হতে পারে। | মাঝারি | |
| ঘ৮ | Stock valuation কীভাবে (Plan প্রশ্ন ১০)? | Weighted average। হিসাবরক্ষক একবার দেখে নেবেন (DISC-10, ছোট আকারে)। | উচ্চ | |
| ঘ৯ | Login কতটা নিরাপদ হবে (Audit C-02)? | OTP, ৪–৬ অঙ্কের PIN, আর device-এর সাথে বাঁধা। নতুন device-এ OTP-র সাথে PIN লাগবে, তাই পুরনো SIM অন্যের হাতে গেলেও account খুলবে না। | উচ্চ | |
| ঘ১০ | Business নিজে custom field যোগ করতে পারবে (Plan প্রশ্ন ২১)? | না, MVP-তে নয়। | উচ্চ | |
| ঘ১১ | Receipt বা PDF? | প্রথমে SMS আর screen-এ। বাংলা PDF আর printer পরে, যাতে Audit C-06-এর ঝুঁকি এখন না নিতে হয়। | মাঝারি | |

## ঙ. Company, team ও টাকা

| # | প্রশ্ন | আনুমানিক উত্তর | আস্থা | সিদ্ধান্ত |
|---|---|---|---|---|
| ঙ১ | Team কি client project-এর সাথে ভাগ হবে? | **না।** ৩–৪ জন পুরো সময়: ১ জন backend, ১ জন Flutter, ১ জন product ও field (interview আর onboarding), আর আংশিক QA ও design। Team ভাগ হয়ে গেলে নিজের product সাধারণত পিছিয়ে পড়ে। | উচ্চ | |
| ঙ২ | Go/no-go পর্যন্ত Softech কত খরচ করবে? | ৬ মাসের সীমা: team-এর বেতন, আর field, SMS, hosting ও আইনজীবীর খরচ। আগে থেকে একটা টাকার অঙ্ক আর তারিখ লিখে রাখুন। | মাঝারি | |
| ঙ৩ | Field-এ কে যাবে? | একজন product বা field person। প্রথম ২০ জন dealer-কে সে নিজে onboard করবে। Dealer app download করে নিজে শিখবে না; সামনাসামনি দেখাতে হবে। | উচ্চ | |
| ঙ৪ | চূড়ান্ত সিদ্ধান্ত কে নেবে? | একজন নির্দিষ্ট product owner, যার মূল কাজ এটাই। | উচ্চ | |
| ঙ৫ | Product কি Softech-এর অধীনে থাকবে, নাকি আলাদা কোম্পানি হবে? | শুরুতে Softech-এর product হিসেবে ("হিসাবডালি — Softech Bangladesh")। বাইরের investor নিতে চাইলে আলাদা কোম্পানি করতে হবে, কারণ investor সাধারণত software company-র ভেতরের product-এ সরাসরি টাকা দেয় না। | মাঝারি | |
| ঙ৬ | বাইরের investor কবে? | খ৪-এর শর্ত পূরণ হলে, এক মৌসুমের data নিয়ে; মোটামুটি ২০২৭-এর শেষে। তার আগে Softech-এর টাকায়। | মাঝারি | |
| ঙ৭ | Softech-এর পরিচিতির মধ্যে কি input কোম্পানি বা dealer আছে? | এর উত্তর আপনারাই জানেন। থাকলে সেখান থেকেই প্রথম interview আর pilot শুরু করুন। | — | |

## চ. আইন ও কাগজপত্র

| # | প্রশ্ন | আনুমানিক উত্তর | আস্থা | সিদ্ধান্ত |
|---|---|---|---|---|
| চ১ | Payment license (G1) লাগবে? | MVP-তে না। Softech শুধু নিজের subscription-এর টাকা নেবে, অন্যের টাকা ধরবে না। | উচ্চ | |
| চ২ | Data কোথায় থাকবে (G2)? | আইনজীবীকে একটা নির্দিষ্ট প্রশ্ন করুন: PDPA 2026 অনুযায়ী বিদেশি cloud region (Singapore বা Mumbai) চলবে কিনা। উত্তর না আসা পর্যন্ত কম data নিন (নাম, ফোন, গ্রাম, বাকি); NID নয়। | কম | |
| চ৩ | বালাইনাশক ও সারের নিয়ম (G3) কি আটকাবে? | MVP-তে না। Softech কিছু বিক্রি করছে না; dealer শুধু নিজের বিক্রি লিখছে। উল্টো, license আর expiry-র reminder বিক্রির একটা যুক্তি হবে। | উচ্চ | |
| চ৪ | Subscription-এর VAT (G6)? | কর পরামর্শকের কাছে নিশ্চিত করুন। ততদিন দাম VAT-সহ ধরে নিন; এটাই নিরাপদ অনুমান। | কম | |
| চ৫ | কৃষকের consent কীভাবে নেবেন? | প্রথম SMS-এ জানানো আর বন্ধ করার উপায় দেওয়া। Lender-এর সাথে data share করতে আলাদা, স্পষ্ট consent লাগবে। আইনজীবী একবার দেখে নেবেন। | কম | |
| চ৬ | SMS sender ID (Audit A-09)? | Softech-এর নামে এখনই "HisabDali" masking-এর আবেদন করুন; অনুমোদনে সময় লাগে। | উচ্চ | |
| চ৭ | Google Play account (Audit A-10)? | Softech Bangladesh-এর organization account, D-U-N-S সহ। এখনই শুরু করুন। | উচ্চ | |
| চ৮ | Privacy policy, terms আর account delete? | MVP launch-এর আগে লাগবে (Play-র শর্ত)। ছোট রাখুন, বাংলায় লিখুন। | উচ্চ | |

## Plan v4-এর ২১টা খোলা প্রশ্ন কোথায় গেল

| Plan v4-এর প্রশ্ন | এই list-এ |
|---|---|
| ১ commission | গ৮ |
| ২–৬, ৮, ১১, ১৩, ১৬ (marketplace, delivery, payment, COD) | ক৫; এখন সিদ্ধান্ত লাগবে না |
| ৭ pilot উপজেলা | খ২ |
| ৯ R1 ছোট করা | ঘ১, ঘ২; এর চেয়ে অনেক বেশি বাদ |
| ১০ stock valuation | ঘ৮; ওজনের পার্থক্যের প্রশ্ন marketplace-এর সাথে পরে |
| ১২ AI | ক৮ |
| ১৪, ১৭ transport ও দ্বিতীয় vertical | ক৬ |
| ১৫ দাম | গ১–গ৩ |
| ১৮ plan অনুযায়ী feature | গ৪ |
| ১৯ driver login | ক৬; transport-এর সাথে পরে |
| ২০ brand | ঠিক হয়ে গেছে; ক৩ |
| ২১ custom field | ঘ১০ |

## সিদ্ধান্তের পরে

1. ক১, ঙ১ আর ঙ২ চূড়ান্ত হলে MVP PRD লেখা।
2. নতুন ClickUp CSV (৪০–৬০টা task); পুরনো CSV archive।
3. Interview guide (খ১) আর ৩ সপ্তাহের schedule।
