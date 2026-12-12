# হিসাবডালি (HisabDali) — Requirement Audit ও Online Research

28 November 2026 · যাচাই করা হয়েছে: মূল ClickUp PDF, v2 module list, v2 plan, v2 task CSV (২৫১ task) · ফল: [Module v3](archive/v3/01_Modules_SubModules.md), [Plan v3](archive/v3/02_Project_Plan_v3.md), [Tasks](03_ClickUp_Tasks.csv), [পরিবর্তিত task](04_ClickUp_Changes_v3.csv)

> আইন, কর ও নিয়ন্ত্রণ সংক্রান্ত অংশ web research থেকে নেওয়া প্রাথমিক তথ্য, আইনি পরামর্শ নয়। বেশিরভাগ উৎস secondary। কাজে লাগানোর আগে গেজেট, কর্তৃপক্ষ বা আইনজীবী থেকে নিশ্চিত করতে হবে।

## সারাংশ

- মূল PDF-এর requirement-গুলো v2-তে আছে। সমস্যা পাওয়া গেছে নিয়মের ফাঁক, ক্রমের ভুল, আর বাইরের বাস্তবতার সাথে অমিলে।
- মোট **৩৪টি issue**: Critical ৬, High ১৫, Medium ১৩।
- Module-এ পরিবর্তন: sub-module ১৪১ → ১৬৬, task ২৫১ → ২৯৭।
- সবচেয়ে জরুরি তিনটি: (১) seller-এর টাকা platform ধরতে পারবে কিনা, (২) stock ও খরচ হিসাবের নিয়ম, (৩) বালাইনাশক ও সার online বিক্রির শর্ত।

**প্রমাণের ধরন:** `মূল` = নিয়ম বা শর্তের নথি নিজে পড়া · `secondary` = সংবাদ, আইন-ব্যাখ্যা বা search সারাংশ · `বিশ্লেষণ` = document ও CSV মিলিয়ে পাওয়া

## মূল requirement coverage

| মূল PDF-এর বিষয় | v3-তে কোথায় |
|---|---|
| Account, access, বাংলা UI, recovery | M01, M02 |
| Farm, plot, মালিকানা/লিজ | M05 |
| Crop cycle ও সব activity, harvest | M06, M07, M08 |
| Supplier, purchase, বাকি | M10, M11 |
| বিক্রি, customer, আদায় | M10, M12 |
| Cashbook, আয়-খরচ, লাভ-ক্ষতি | M13 |
| Stock movement | M09 |
| Report ও dashboard | M23 |
| API, access control, audit, backup | M02, M26 |
| QA: isolation, slow network, double submit, restore, pilot | QA ও REL task, M26 |
| Later: POS, AI, আবহাওয়া, marketplace | M14, M27, M28, M15–M21 |
| Database: MySQL | ব্যবহারকারীর সিদ্ধান্তে PostgreSQL |

## ক. আইন ও নিয়ন্ত্রণ

| ID | মাত্রা | সমস্যা ও কী পাওয়া গেল | প্রমাণ | কী করা হলো |
|---|---|---|---|---|
| A-01 | Critical | v2 ধরে নিয়েছিল platform টাকা পেয়ে seller-কে payout দেবে। Payment and Settlement Systems Act 2024 অনুযায়ী license ছাড়া payment service দেওয়া যায় না; September 2026-এ Bangladesh Bank ২২টি unlicensed aggregator-এর নাম প্রকাশ করেছে। 2023-এর escrow guideline-এ delivery-র পরে seller টাকা পায় ([1], [2])। 2025-এর **draft** PSO regulation: licensed PSO merchant-এর পক্ষে টাকা ধরতে পারে; escrow ছাড়া settlement ৫ কার্যদিবসের বেশি নয়; নগদ settlement নয় ([3])। Platform-এর নিজের ক্ষেত্রে কী প্রযোজ্য তা পরিষ্কার নয়। | secondary; draft মূল | M18.08 যোগ (provider split অথবা অনুমোদিত payout); LEG-03 আগে, ERD তার উপর নির্ভরশীল |
| A-02 | Critical | Digital Commerce Operation Guidelines 2021-এর দায়িত্ব plan-এ ছিল না: একই শহরে ৫ দিন, বাইরে ১০ দিনে delivery; complaint ৭২ ঘণ্টায়; review platform মুছতে পারবে না; লেনদেনের record ৬ বছর; seller-কে ১০ দিনে টাকা; personal তথ্য নেওয়ার আগে consent; BB অনুমতি ছাড়া voucher/wallet নয় ([4])। ৪৮ ঘণ্টায় handover, escrow ছাড়া অগ্রিম সর্বোচ্চ ১০%, refund ৭২ ঘণ্টা–১০ দিন ([5])। পরে সংশোধন হয়েছে কিনা যাচাই হয়নি। | secondary | M17.07 যোগ; M20.01 MS6-এ; M16.03, M18.06, M20.03, M21.01 নিয়ম; LEG-11 |
| A-03 | Critical | বালাইনাশকে wholesale, retail, **advertisement** আলাদা license; প্রতিটি premises-এর আলাদা license; wholesale license থেকে retail license ছাড়া কাউকে বিক্রি নয়; label-এ registration নম্বর, batch, expiry; খাবার বা পশুখাদ্যের সংস্পর্শে পরিবহন নয় ([6])। এই Rules 1971 Ordinance-এর অধীনে; 2018 Act-এর পরে কোনটি চালু তা যাচাই হয়নি ([7])। Online বিক্রি নিয়ে আলাদা বিধান পাওয়া যায়নি। | মূল (1985 Rules, 2010 সংশোধন) | M15.02, M04.02, M19.01, M21.03 বদল; category default বন্ধ; LEG-02 বিস্তৃত |
| A-04 | High | Personal Data Protection Act 2026 (Act 63): ID, আর্থিক ও location তথ্য personal data; consent, সংশোধন, portability, delete, breach জানানো। কিছু ধারা প্রায় May 2027 পর্যন্ত স্থগিত। কোন data দেশে রাখতে হবে তা নিয়ে উৎস **পরস্পরবিরোধী** ([8], [9])। v2-তে consent ছিল MS4-এ, export, breach ও hosting সিদ্ধান্ত ছিল না। | secondary | M26.04 → MS1; M26.06, M26.07, M26.08; LEG-12 |
| A-05 | High | Payout সূত্রে VAT ও উৎসে কর ছিল না। FY 2026-27-এ e-commerce platform উৎসে কর কাটার তালিকায় আছে বলে জানা যায়; commission-এর VAT হার নিয়ে উৎস বিরোধী (৫% / ১৫%) ([10], [11])। | secondary, বিরোধী | M18.12; LEG-09 |
| A-06 | High | সার বিতরণ dealer নীতিতে (2025, পরে 2026 সংস্করণের খবর) dealer এলাকা-বাঁধা ও সরকারি দামের ব্যবস্থা ([12], [13])। Online বিক্রি করা যাবে কিনা পাওয়া যায়নি। | secondary | ভর্তুকির সার default বন্ধ; সর্বোচ্চ দাম field (M04.02) |
| A-07 | Medium | বীজ ব্যবসায় National Seed Board-এর dealer registration লাগে; ছোট কৃষকের স্থানীয় বিক্রিতে ছাড় আছে ([14])। | secondary | M15.02-এ বীজ license |
| A-08 | Medium | ওজন-পরিমাপ আইন metric ভিত্তিক। শুধু মণ বা সেরে দাম দেখানো বৈধ কিনা 2018 Act থেকে নিশ্চিত করা যায়নি ([15], [16])। বাজারে মণ সাধারণত ৪০ কেজি, ঐতিহাসিক মান ৩৭.৩২ কেজি ([17])। | অযাচাই | বিক্রির কাগজে metric; মণ default বদলানোযোগ্য (M04.03) |
| A-09 | Medium | Masking SMS sender ID-র জন্য নিবন্ধিত প্রতিষ্ঠান ও trade license লাগে বলে জানা যায়; OTP/transaction ছাড়া SMS বাংলায় দেওয়ার নিয়মের উল্লেখ আছে ([18], [19])। | secondary | LEG-05-এ LEG-01 নির্ভরতা ও sender ID আবেদন |
| A-10 | Medium | Google Play-তে developer verification, account delete-এর in-app পথ ও web link লাগে ([20], [21])। Organization account-এ D-U-N-S নিতে সময় লাগে; নতুন personal account-এ closed test শর্ত ([22])। | official ও secondary | LEG-10 (MS0); M01.05, APP-02 |
| A-11 | Medium | বেসরকারি প্রতিষ্ঠানের জন্য NID যাচাই API পাওয়া নিশ্চিত নয় ([23], [24])। | secondary, বিরোধী | M15.01: manual review-ই মূল পথ |

## খ. Business নিয়ম ও ক্রম

| ID | মাত্রা | সমস্যা | প্রমাণ | কী করা হলো |
|---|---|---|---|---|
| B-01 | Critical | M09.02-তে "stock ঋণাত্মক হবে না", অথচ offline sync-এ ঘাটতি হতে পারে। Sync reject করলে আসল লেনদেন হারাবে। | বিশ্লেষণ | Server entry আটকাবে; offline লেনদেন গ্রহণ ও "ঘাটতি" চিহ্ন (M09.02, M25.04) |
| B-02 | Critical | Stock valuation ও ফসলের খরচের নিয়ম ছিল না। Input কেনা ও ব্যবহার দুবার খরচ ধরা পড়তে পারে; বিক্রির লাভ বের হবে না। | বিশ্লেষণ | M13.07, DISC-10 |
| B-03 | High | MS2-তে crop-wise cost চাওয়া হয়েছিল, কিন্তু ledger ও stock ছিল MS3-এ। | বিশ্লেষণ, script | M13.01 → MS1; M09.01/02 → MS2; M08.04 → MS3 |
| B-04 | Critical | COD marketplace MS6-এ, কিন্তু seller ledger MS7-এ, দেনার limit MS8-এ, আর seller দেনা শোধ করার কোনো পথ ছিল না। | বিশ্লেষণ | M18.05 → MS6; M18.09 |
| B-05 | High | MS6-এ seller order নেওয়ার screen ছিল না; complaint ছিল MS7-এ; agent management (MS7) agent চালুর (MS8) আগে। | বিশ্লেষণ | M15.08; M20.01 → MS6; M24.07–09 ভাগ |
| B-06 | High | Order-এ seller reject, সময়সীমা, delivery ব্যর্থ হলে পরের ধাপ, আংশিক delivery, ওজনের পার্থক্য ছিল না। Payment ও delivery একই status-এ ছিল। | বিশ্লেষণ | M17.07, M17.08, M17.03 |
| B-07 | High | Handover-এ stock out, কিন্তু বিক্রির হিসাব delivery-তে; মাঝখানে পণ্য হিসাবের বাইরে থাকত। | বিশ্লেষণ | "পথে থাকা stock" (M09.05) |
| B-08 | High | Payout-এ gateway fee, courier-এর COD ও return charge, VAT, কর, coupon-এর দায় ছিল না। | বিশ্লেষণ, courier শর্ত | সূত্র সংশোধন (Plan §৫); M18.05, M19.04 |
| B-09 | High | v2-তে বীজ ও ভারী পণ্যে courier "হ্যাঁ"। Steadfast বিপজ্জনক পণ্য নেয় না, তরল ও ভঙ্গুর পণ্যের ক্ষতিপূরণ দেয় না ([25])। Pathao Parcel শর্তে (2019) খাবার, তরল, পচনশীল, বিষাক্ত পণ্য ও ৩ কেজির বেশি নিষিদ্ধ ([26]); তবে Pathao Courier page-এ ভারী parcel-এর দাম আছে ([27])। | মূল | Delivery matrix বদল; M19.01, M19.04 |
| B-10 | High | COD order প্রত্যাখ্যান ও ভুয়া order-এর ব্যবস্থা ছিল না ([28])। হারের নির্ভরযোগ্য সংখ্যা পাওয়া যায়নি। | secondary | M18.10 |
| B-11 | High | নিজে খাওয়া, বীজ রাখা, জমির মালিকের ভাগ, একই plot-এ একাধিক ফসল, একাধিক harvest, ফসলে মজুরি ও দাদন শোধ ধরা হয়নি। | বিশ্লেষণ (সাক্ষাৎকারে যাচাই) | M08.05; M06.01, M07.02, M08.01, M13.05 |
| B-12 | High | Cash/bank-এর opening balance, account transfer ও charge, মালিকের টাকা তোলা, নিজের farm–shop লেনদেন, হিসাব বন্ধ করা ছিল না। | বিশ্লেষণ | M13.08, M13.09, M13.01 |
| B-13 | Medium | শুরু থেকেই online payment ও COD চাওয়া হয়েছে, অথচ ঝুঁকি অংশে "COD আগে চালু" লেখা ছিল। | বিশ্লেষণ | MS6 সীমিত COD pilot; public launch-এ দুটোই; ব্যতিক্রম হলে আলাদা সিদ্ধান্ত |

## গ. Technology, নিরাপত্তা ও task

| ID | মাত্রা | সমস্যা | প্রমাণ | কী করা হলো |
|---|---|---|---|---|
| C-01 | High | Offline-এ শুধু পাঠানোর কথা ছিল: server sync API-র task, নিচে নামানো, delete, device encryption, shared phone, পুরনো app version ছিল না। Queue ছিল MS3-এ, farm screen MS2-তে। | বিশ্লেষণ, script | M25.05–07; M25.02/03 → MS2 |
| C-02 | High | অব্যবহৃত SIM প্রায় ১২ মাস পরে নতুন কেউ পেতে পারে ([29]); শুধু OTP-তে পুরনো account খুলে যাবে। | secondary | M01.06, M01.02 |
| C-03 | High | আসল টাকার লেনদেন MS7-এ, security review MS9-এ। | বিশ্লেষণ | M26.09 (MS7) |
| C-04 | Medium | Admin-এ দ্বিতীয় ধাপের login ও OTP অপব্যবহারে খরচ-সীমা ছিল না। | বিশ্লেষণ | M24.01, M22.01 |
| C-05 | Medium | `pg_trgm` database-এর locale অনুযায়ী অক্ষর চেনে; ভুল locale-এ বাংলা search কাজ নাও করতে পারে ([30], [31])। বাংলায় একই অক্ষরের একাধিক Unicode রূপ ও বাংলা অঙ্ক আলাদা করে সামলাতে হবে। | secondary ও বিশ্লেষণ | M04.05, FND-06 |
| C-06 | Medium | PDF library-তে যুক্তাক্ষর ভাঙতে পারে; thermal printer-এ বাংলা image হিসেবে ছাপতে হতে পারে ([32], [33])। | secondary | APP-03; M12.04, M14.02 |
| C-07 | Medium | 2026-এ নতুন upazila অনুমোদন হয়েছে ([34], [35])। City ward থানার ভেতরে পরিষ্কারভাবে পড়ে না ([36]), তাই v2-র City → Thana → Ward tree ঠিক নয়। | secondary | M03.09, M03.02 |
| C-08 | Medium | Speed, সর্বনিম্ন phone, backup-এর সময়সীমা ও hosting বাছাইয়ের task ছিল না। | বিশ্লেষণ | DISC-09, LEG-12; Plan §৭ |
| C-09 | Medium | Master data ও consent-এর user screen task ছিল না; R1-এ সাহায্য বা feedback ছিল না। | script, বিশ্লেষণ | M04 ও M26.04 screen task; M01.07 |
| C-10 | Medium | Module নির্ভরতা বাদ ছিল (যেমন M15 → M17/M18, M18 → M19)। | বিশ্লেষণ | সারাংশ table সংশোধন |

## বিবেচনায় রাখার বিষয় (module বদলায়নি)

- BBS survey-র খবরে প্রায় ৭৫% household-এ smartphone, প্রায় ৫৯% ব্যক্তি internet ব্যবহার করেন ([37])। Shared phone ও অন্যের সাহায্যে entry সাক্ষাৎকারে যাচাই করুন।
- সরকার Farmer Card-এর জন্য কৃষক database করছে ([38])। যুক্ত হওয়ার API আছে কিনা যাচাই হয়নি; প্রয়োজন ছাড়া এই নম্বর সংগ্রহ না করাই ভালো।
- Folder-এর নামে "AI Base", কিন্তু AI আছে R3-এ। এটি ইচ্ছাকৃত কিনা ঠিক করুন।

## যা নিশ্চিত করা যায়নি

1. Platform seller-এর পক্ষে online বা নগদ টাকা নিতে পারবে কিনা; কোন gateway split settlement দেবে।
2. Data দেশে রাখার চূড়ান্ত বিধান (গেজেটের পাঠ পড়া হয়নি)।
3. বালাইনাশক, সার ও বীজ online বিক্রির বর্তমান নিয়ম; 2018 Act-এর অধীনে চালু rules।
4. Digital Commerce Guidelines-এর পরবর্তী সংশোধন।
5. VAT ও উৎসে করের হার।
6. গ্রামের নির্ভরযোগ্য সরকারি তালিকা (BBS census-এর district report দেখা বাকি)।
7. Courier-দের বর্তমান লিখিত শর্ত (বিশেষ করে কৃষিপণ্য)।
8. ClickUp CSV import-এর আচরণ।

## Sources

1. [Observer: ২২টি unlicensed payment platform](https://observerbd.com/news/596040)
2. [Daily Star: merchant acquiring ও escrow guideline](https://www.thedailystar.net/business/economy/news/e-commerce-face-more-scrutiny-bb-makes-rules-stop-fraud-3428806)
3. [Bangladesh Bank: PSO Regulation 2025 draft](https://www.bb.org.bd/aboutus/draftguinotification/guideline/PSO_Regulation.pdf)
4. [VDB Loi: Digital Commerce Guidelines briefing](https://vdb-loi.com/wp-content/uploads/2021/10/Bangladesh-New-Rules-for-E-Commerce-Marketplaces-Need-to-Register-Deliver-within-5-or-10-days.pdf)
5. [bdnews24 (2021): ৪৮ ঘণ্টায় handover](https://bdnews24.com/business/bangladesh-orders-e-commerce-firms-to-release-products-in-48-hours)
6. [Pesticide Rules 1985 ও 2010 সংশোধন (FAOLEX)](https://faolex.fao.org/docs/pdf/bgd164988.pdf)
7. [Pesticides Act 2018](https://leap.unep.org/en/countries/bd/national-legislation/pesticides-act-2018-no-24-2018-law)
8. [Personal Data Protection Act 2026: গবেষণা প্রবন্ধ](https://pdfs.semanticscholar.org/f4fe/9049104e124d7f5a8a7f56d4fae089a12ee8.pdf)
9. [Data protection: আইন-ব্যাখ্যা](https://meheruba.com/data-protection-law-in-bangladesh/)
10. [KPMG: Finance Bill 2026](https://assets.kpmg.com/content/dam/kpmg/bd/pdf/Salient_features_of_Finance_Bill_2026(Tax-and_VAT).pdf)
11. [VAT হার 2026-27](https://bdadvocacy.com/guides/vat-rates-by-sector-bangladesh/)
12. [Daily Star: সার dealer নীতি](https://online-d11.thedailystar.net/business/news/govt-unifies-fertiliser-distribution-new-dealer-policy-4046556)
13. [BSS: সার বিতরণ নীতি 2025](https://www.bssnews.net/news/331989)
14. [Seeds Act 2018](https://leap.unep.org/en/countries/bd/national-legislation/seeds-act-2018-no-6-2018-law)
15. [Weights and Measures Ordinance 1982 (পুরনো)](https://bdlaws.minlaw.gov.bd/act-624.html)
16. [Weights and Measures Standards Act 2018](https://leap.unep.org/en/countries/bd/national-legislation/weights-and-measures-standards-act-2018-act-no-56-2018)
17. [Maund](https://en.wikipedia.com/wiki/Maund)
18. [Bangladesh A2P SMS guide](https://sbstelecom.co.uk/blog/2026/03/23/enterprise-sms-bangladesh/)
19. [A2P SMS content নিয়ম](https://www.dianahost.com/a2p-bulk-sms-prohibited-content-bangladesh/)
20. [Google Play: account deletion](https://support.google.com/googleplay/android-developer/answer/13327111)
21. [Android developer verification](https://developer.android.com/developer-verification/guides/pdf-guides/pdc-guide.pdf)
22. [Play publishing requirements](https://primetestlab.com/blog/google-play-publishing-requirements-2026)
23. [NID verification: চ্যালেঞ্জ](https://polygontechnology.io/navigating-nid-verification-challenge-in-bangladesh/)
24. [Identity verification in Bangladesh](https://didit.me/solutions/countries/bangladesh/)
25. [Steadfast terms](https://www.steadfast.com.bd/terms-and-condition)
26. [Pathao Parcel terms](https://pathao.com/bn/terms-of-service-parcel-2/)
27. [Pathao Courier](https://pathao.com/bn/courier/)
28. [Observer: COD প্রত্যাখ্যান](https://observerbd.com/news/588969)
29. [Daily Star: SIM recycling ১২ মাস](https://www.thedailystar.net/business/news/inactive-sim-recycling-period-reduced-12-months-3778861)
30. [PostgreSQL pg_trgm](https://access.crunchydata.com/documentation/postgresql18/18.6/pgtrgm.html)
31. [pg_trgm ও non-ASCII locale](https://github.com/19-84/redd-archiver/pull/119)
32. [bangla_pdf package](https://pub.dev/packages/bangla_pdf)
33. [thermal_unicode_print](https://pub.dev/packages/thermal_unicode_print)
34. [Daily Star: নতুন upazila (May 2026)](https://www.thedailystar.net/news/governance/news/govt-approves-bogura-city-corporation-five-new-upazilas-four-districts-4170111)
35. [Daily Sun: আরও তিন upazila](https://www.daily-sun.com/bangladesh/883489/govt-approves-three-new-upazilas-one-police-station)
36. [Thanas of Bangladesh](https://en.wikipedia.org/wiki/Thanas_of_Bangladesh)
37. [TBS: BBS internet ও mobile ব্যবহার](https://www.tbsnews.net/bangladesh/telecom/internet-mobile-phone-use-rises-bangladesh-bbs-1548361)
38. [BSS: Farmer Card database](https://www.bssnews.net/at-a-glance/411627)
