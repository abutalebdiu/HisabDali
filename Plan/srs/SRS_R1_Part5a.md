# Software Requirements Specification

## HisabDali (হিসাবডালি) — Release 1 (SME Core, Agriculture, AI entry beta)

### Part 5a of 6 — §3 Features for MS4: help and feedback, reports and dashboard, policy pages, module rollout

| Item | Value |
|---|---|
| Document | SRS-R1, Part 5a of 6 |
| Version | 0.3, draft for review (corrections folded in v0.2, fold-review fixes in v0.3; see the version history in Part 1) |
| Date | 12 December 2026 (v0.1: 10 December 2026) |
| Builds on | [Part 1](SRS_R1_Part1.md) (OI-01 to OI-31), [Part 2a](SRS_R1_Part2a.md) (OI-32 to OI-48), [Part 2b](SRS_R1_Part2b.md) (OI-49 to OI-61), [Part 3a](SRS_R1_Part3a.md) (OI-62 to OI-72), [Part 3b](SRS_R1_Part3b.md) (OI-73 to OI-91), [Part 4a](SRS_R1_Part4a.md) (OI-92 to OI-110) and [Part 4b](SRS_R1_Part4b.md) (OI-111 to OI-130) |
| Next part | [Part 5b](SRS_R1_Part5b.md): §3 features for MS4, M26 Security & Compliance and M36 AI Assistant |
| Status | Draft. Nothing here is approved until the product owner signs it off (OI-02). |

---

## Coverage of this part

MS4 has 16 sub-modules. They are split at a module boundary: this part covers 8 and Part 5b the other 8. Both parts were written and checked together; Part 5b uses the data dictionary additions of this part.

| Module | Sub-modules in this part | Count | Left for Part 5b |
|---|---|---|---|
| M01 Account & Authentication | M01.07 help, tutorial and feedback | 1 | — |
| M23 Reports & Dashboard | M23.01 crop cost and yield, M23.02 stock, sales, expense and dues, M23.03 dashboard, M23.04 location-wise report, M23.06 report registry | 5 | — |
| M24 Admin Panel | M24.04 policy pages, M24.10 module, business type and rollout management | 2 | — |
| **Total** | | **8** | M26 (4), M36 (4) = 8 |

Together with Part 5b: 16 of 16 MS4 sub-modules. With Parts 2a to 4b, all 115 R1 sub-modules are specified.

## How to read a feature

Same as Parts 2a to 4b. Every feature starts with one header line: **ID · name · milestone · layer · owning module (key) · depends on · tables and entity types used**, followed by the 13 items in this order:

1. Description and user story · 2. Input fields · 3. Workflow and functional requirements · 4. Business rules · 5. Ledger and stock effect · 6. Status flow · 7. Permissions · 8. Messages · 9. Edge cases · 10. API · 11. Audit events · 12. AI · 13. Acceptance criteria

The API, offline, list, money-document and generic-engine conventions are the ones described in Part 4a under "How to read a feature". The sample farm and the **December 2026 storyline** are the ones listed in Part 4a; every storyline figure in this part, including every report figure, is computed from them and agrees with the profit figures of Part 4b. Any other sample is marked "what-if". The pilot upazila is written `<pilot upazila>` (OI-26) and the product name is HisabDali (হিসাবডালি).

Report IDs `RPT-nn` are assigned in the report registry (M23.06) of this part. Part 6 §6 specifies every report in full under the same ID. Notification IDs reserved here are specified fully in Part 6 §7 under the same IDs.

### Postings introduced in this part

None. Reports, the dashboard, help, policy pages and module rollout read data or change configuration; they post nothing (BR-POST-09). Report totals are reconciled to the ledger as stated in each report feature.

---

## 3.33 M01 · Account & Authentication (`core.account`) — MS4 part

| Item | Value |
|---|---|
| Release and milestone | R1 · MS4 (M01.07). M01.01–M01.06 are MS1 (Part 2a). Plan §15 Q9 asks whether M01.07 may move after the pilot to make R1 smaller (OI-131) |
| Actors | Every signed-in user (help, tours, feedback); anyone not signed in (help for the sign-in pages and the helpline card); Content admins (articles), Support admins (feedback), Super (PG-D16) |
| Depends on | M31.05 (page IDs and the module of each page from the server menu), M22.02 and M22.03 (NTF-28 in-app and push), M24.01 (admin sign-in, roles, settings), M24.02 (revealing a number for a call-back), M25.02 (outbox retry rules), M04.05 (Bangla text normalization), M26.06 (retention job) |
| Tables | `help_articles` and `feedback` (Part 1 §5.3 K, with the changes in this part), `platform_settings` (`help.*`, `feedback.*`, `support.*`, `retention.feedback_days`) |
| Connectivity | Help texts and tours work offline from the bundle kept on the phone. Videos need internet. Feedback is written offline and sent by the outbox. Admin pages are online only |
| Switch off | Never (`core.account` is always on, §2.2) |

Module rules that apply to the feature here: help texts are platform content written by content admins without a release, the same for every business, and in both languages; the phone keeps the whole text bundle and refreshes it when `help_version` rises, and never stores videos; tours run on the phone and nothing about them is sent to the server; feedback carries the page, the app build and a fixed list of technical facts, and never carries amounts, names or entry contents; a user sees only their own feedback; support sees a masked number and reveals the full one only through M24.02.

---

### M01.07 · Help, tutorial and feedback

**M01.07 · Help, tutorial and feedback · MS4 · Core · M01 (`core.account`) · depends on M31.05, M22.02, M22.03, M24.01, M24.02, M25.02, M04.05, M26.06 · tables `help_articles`, `feedback`, `platform_settings` (`help.*`, `feedback.*`, `support.*`) · no entity type**

**1. Description and user story**

A farmer who is stuck should find the answer on the same screen, in Bangla, without calling anyone. Every app page that has help shows a "?" in its app bar. It opens short articles written for that page, and an article may link to a short video. The article texts are downloaded once and kept on the phone, so help works in the field without internet; only videos need internet. A first-run tour points at the few things a new user must know: the "+" button, the four tabs and the sync dot. Users can send a problem, an idea or a question from any page. If the phone is offline, the message waits in the phone and goes out by itself later. Support admins read the messages on PG-D16, reply, and the user sees the reply in the app. Content admins write the articles without a release.

As a farmer, I want to tap "?" on the sale form and read how to record a part payment so that I do not have to call my son. Example (sample): on 16/12/2026 রহিম taps "?" on PG-A39 and opens "বাকিতে বা আংশিক টাকায় বিক্রি" while his phone has no internet at the হাট.

As a farmer, I want to report that the memo did not share so that someone fixes it. Example (sample): রহিম sends "মেমো শেয়ার করতে গেলে আটকে যায়" from PG-A42 at 18:40 on 16/12/2026 with no internet; it reaches the server at 07:12 on 17/12/2026 with his app build, the screen and the last 3 error codes, but no amounts or names.

As a support admin, I want to see every new problem with the screen and app build it came from so that I can tell bugs from training needs. Example (sample): support sees 4 reports on PG-A42 from build 121 within one day and passes them to the developers.

As a content admin, I want to publish a corrected article in the afternoon and have phones pick it up at their next sync so that farmers stop following the wrong steps.

**2. Input fields**

Help article (admin, PG-D16 "Help articles"):

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `key` | কী / Key | string | Y | `^[a-z][a-z0-9_.-]{2,59}$`; cannot change once the article has been published | — | Platform | `help_articles.key` (UNIQUE) | N |
| `kind` | ধরন / Kind | select | Y | `article` (সাহায্যের লেখা), `tour_step` (পরিচিতির ধাপ) | `article` | — | `help_articles.kind` (addition) | N |
| `screen_key` | পাতা / Page | select | Y | A page ID of §4.3 and its additions (`^PG-[ADW]\d{2}$`); `PG-D` pages are not allowed (admins do not get in-app help in R1) | — | — | `help_articles.screen_key` | N |
| `module_key` | মডিউল / Module | select | N | An R1 module key (§2.2); the article is hidden for a business where that module is off | NULL (shown everywhere) | — | `help_articles.module_key` (addition) | N |
| `title_bn` | শিরোনাম (বাংলা) / Title (Bangla) | string | Y | `article`: 5–120 characters; `tour_step`: 2–40; BR-TXT-01 | — | — | `help_articles.title_bn` | N |
| `title_en` | শিরোনাম (ইংরেজি) / Title (English) | string | Y | Same lengths as `title_bn` | — | — | `help_articles.title_en` | N |
| `body_bn` | লেখা (বাংলা) / Text (Bangla) | markdown | Y | `article`: 20–10,000 characters; `tour_step`: 10–160 characters, plain text only. Allowed markup: headings `##`, lists, bold, and links to `https://` hosts in `help.link_hosts` or to app routes `app://<route>` declared in a menu (M31.05). No HTML, no images, no tables (BR-M01.07-02) | — | — | `help_articles.body_bn` | N |
| `body_en` | লেখা (ইংরেজি) / Text (English) | markdown | Y | Same as `body_bn` | — | — | `help_articles.body_en` | N |
| `video_url` | ভিডিওর লিংক / Video link | url | N | `article` only; `https://`; host in `help.video_hosts`; ≤ 500 characters | NULL | — | `help_articles.video_url` | N |
| `video_seconds` | ভিডিওর দৈর্ঘ্য (সেকেন্ড) / Video length (seconds) | integer | Y if `video_url` | 5–600; Bangla digits accepted | — | — | `help_articles.video_seconds` (addition) | N |
| `tour_key` | পরিচিতির নাম / Tour | string | Y if `tour_step` | `^[a-z][a-z0-9_]{2,39}$`, e.g. `first_run`, `sale_form_first` | — | — | `help_articles.tour_key` (addition) | N |
| `anchor_key` | কোথায় দেখাবে / Points at | select | Y if `tour_step` | A key from the app's anchor list for that build (BR-M01.07-03), e.g. `home.quick_entry_fab` | — | (tour_key, anchor_key) | `help_articles.anchor_key` (addition) | N |
| `min_app_build` | সর্বনিম্ন app build / Minimum app build | integer | N | 1–999,999 | NULL (every build) | — | `help_articles.min_app_build` (addition) | N |
| `sort` | ক্রম / Order | integer | Y | 0–999; Bangla digits accepted | 100 | — | `help_articles.sort` | N |
| `version` | — | integer | Y on update | Equals the current `help_articles.version` (FR-ID-05) | — | — | `help_articles.version` (addition, [V]) | N |

Feedback (user, PG-A67 "মতামত পাঠান"; also opened from the ⋮ menu of any page as "সমস্যা জানান"):

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `id` | — | uuid | Y | UUIDv7 made on the phone (FR-ID-02); a repeat with the same payload is replayed (FR-ID-03) | — | Platform | `feedback.id` | Y |
| `category` | কী জানাতে চান / What is it about | select (chips) | Y | `bug` "সমস্যা", `idea` "পরামর্শ", `question` "প্রশ্ন" | No chip selected | — | `feedback.category` | Y |
| `message` | আপনার কথা / Your message | long text | Y | 10–1,000 characters after BR-TXT-01. Digits inside the text are kept as typed (BR-TXT-03 applies to numeric fields only) | — | — | `feedback.message` | Y |
| `rating` | অ্যাপটি কেমন লাগছে / How do you like the app | integer (stars) | N | 1–5 | NULL | — | `feedback.rating` | Y |
| `callback_requested` | আমাকে ফোন করে জানাবেন / Please call me back | bool | N | JSON `true` or `false` only [PROPOSED] | false | — | `feedback.callback_requested` (addition) | Y |
| `include_diagnostics` | ফোনের তথ্যও পাঠান / Also send phone details | bool | Y | When true, `diagnostics` is filled by the app (BR-M01.07-05); the user can see the exact values before sending | true | — | Not stored | Y |
| `screen_key` | — (automatic) | string | N | The page ID the form was opened from; `^PG-[AW]\d{2}$` | NULL when opened from PG-A67 | — | `feedback.screen_key` | Y |
| `module_key` | — (automatic) | string | N | The module of that page, taken by the app from the server menu (M31.05) | NULL | — | `feedback.module_key` (addition) | Y |
| `business_id` | — (automatic) | uuid | N | The business selected when the form was opened; ignored (set NULL) if the user is no longer a member on arrival | NULL | — | `feedback.business_id` | Y |
| `device_time` | — (automatic) | timestamptz | Y | ISO 8601 with offset; BR-DATE-01 does not apply (not a business date) | — | — | `feedback.device_time` (addition) | Y |
| `app_build` | — (automatic) | integer | Y | From `X-App-Build` | — | — | `feedback.app_build` | Y |

Article vote ("এই লেখা কি কাজে লেগেছে?" at the end of every article):

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `id` | — | uuid | Y | UUIDv7 from the phone | — | Platform | `feedback.id` | Y |
| `help_article_id` | — | uuid | Y | A published article | — | (user, article): a later vote replaces the earlier one | `feedback.help_article_id` (addition), `category = 'article_vote'` | Y |
| `helpful` | কাজে লেগেছে? / Was this helpful? | bool | Y | JSON `true` or `false` only [PROPOSED] | — | — | `feedback.helpful` (addition) | Y |

Support reply (admin, PG-D16 "Feedback"):

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `reply_text` | উত্তর / Reply | long text | Y (reply) | 2–1,000 characters after BR-TXT-01; must not contain a full mobile number (pattern of BR-TXT-04), to keep numbers out of push previews | — | — | `feedback.reply_text` (addition) | N |
| `internal_note` | ভেতরের নোট / Internal note | long text | N | ≤ 1,000 characters; never shown to the user | NULL | — | `feedback.internal_note` (addition) | N |
| `assigned_to` | দায়িত্বে / Assigned to | select | N | An admin with `admin.feedback.update` | NULL | — | `feedback.assigned_to` (addition) | N |
| `status` | অবস্থা / Status | select | Y | Transitions of item 6 | — | — | `feedback.status` | N |
| `version` | — | integer | Y | Equals the current `feedback.version` | — | — | `feedback.version` (addition, [V]) | N |

**3. Workflow and functional requirements**

Help on a page (app):

1. When the app starts online, and whenever the pull `config` block returns a `help_version` higher than the phone's, the app downloads the help bundle (`GET /help/bundle`) for both languages and replaces its local copy in one step. Videos are never downloaded.
2. Every page shows "?" in its app bar when the local bundle has at least one visible `article` for its page ID (BR-M01.07-01). Tapping it opens the article list for that page; one article opens directly.
3. An article page (P-DETAIL) shows the title, the text and, if there is a video, the button "ভিডিও দেখুন (২ মিনিট · ইন্টারনেট লাগবে)". Without internet the button shows MSG-M01.07-07 instead of opening.
4. At the end of the article the user may answer "এই লেখা কি কাজে লেগেছে? হ্যাঁ / না". The vote is queued like feedback and sent when online.
5. PG-A67 (আরও → সাহায্য ও মতামত) shows, from top to bottom: a search box over the local bundle; "এই পাতার সাহায্য" when opened from a page; all articles grouped by module; "শুরুর পরিচিতি আবার দেখুন"; the helpline card (BR-M01.07-07); "মতামত পাঠান"; "আমার মতামত" with status and replies.
6. Before sign-in, PG-A03, PG-A04, PG-A07 and PG-A09 show a "সাহায্য" link. It opens the articles of those public pages, fetched without a token, plus the helpline card.

Tour (app):

1. The first time a user reaches the home page (PG-A13) after creating or joining a business, the tour `first_run` starts. It shows its steps in `sort` order as coach marks over the element named by `anchor_key`, with "পরের" and "বাদ দিন".
2. Steps whose anchor is not on the screen in this build, or whose `min_app_build` is above the build, are skipped. A tour with no showable step does not start.
3. Finishing or skipping stores "seen" on the phone for that user and tour. Nothing is sent to the server [PROPOSED]. "শুরুর পরিচিতি আবার দেখুন" on PG-A67 replays it.
4. Other tours start the first time the user opens the page of their first step, for example `sale_form_first` on PG-A39.

Feedback (app):

1. The user opens "মতামত পাঠান", or "সমস্যা জানান" from the ⋮ menu of a page, which fills `screen_key` and `module_key`.
2. The user picks a category, writes the message, and may give stars or tick "আমাকে ফোন করে জানাবেন". "ফোনের তথ্যও পাঠান" is on by default; "কী যাবে দেখুন" lists the exact diagnostics.
3. "পাঠান": online, the app calls `POST /me/feedback`. Offline, it stores the request in the phone's outbox with the same `id` and shows `core.sync.saved_offline`. The outbox is sent automatically with the retry schedule of §3.0.6 and survives app updates and restarts (M25.02).
4. The server validates, applies the daily limit, drops a `business_id` the user is no longer a member of, stores the row with status `new` and `server_time = now()`, and writes the audit event.
5. "আমার মতামত" lists the user's own feedback: date, category, the first 60 characters, status and the reply.

Support (admin, PG-D16):

1. The "Feedback" tab is a D-RESOURCE list. Filters: status, category, page, module, app build, date range, district of the business, "ফোন চেয়েছেন". The summary strip shows this week's count by category, the average rating of the last 30 days and the open bugs.
2. Opening a `new` row as a holder of `admin.feedback.update` sets it to `seen`.
3. The detail shows the user's name, the masked number (`•••••••4567`), the business name and upazila, the message, the diagnostics, the article votes count of that user and the history. The full number is shown only through "সম্পূর্ণ নম্বর দেখুন" of M24.02 (`admin.user.reveal_mobile`, step-up, reason, audit; OI-55).
4. "উত্তর দিন" saves `reply_text`, sets `answered`, and sends NTF-28 to the user. "বন্ধ করুন" sets `closed` with or without a reply.
5. The "Help articles" tab lists articles (key, kind, page, module, title, published, votes, helpful %). The form has Bangla and English tabs and a phone-frame preview. "প্রকাশ করুন" and "প্রকাশ বন্ধ করুন" raise `help.version` by 1.

FR-M01.07-01. The system shall serve published help articles by page, kind and locale, and shall serve the articles of public pages (PG-A01 to PG-A09) without a token.

FR-M01.07-02. The system shall raise the platform setting `help.version` by 1 in the same transaction as every publish, unpublish or edit of a published article, and the sync pull `config` block shall return it as `help_version`.

FR-M01.07-03. The app shall keep the whole help bundle of both languages on the phone, replace it only after a complete download, and show help from it without internet.

FR-M01.07-04. The app shall never download or cache a video. A video shall open only when the user taps it while online.

FR-M01.07-05. The app shall hide an article whose `module_key` is off for the selected business, or whose `min_app_build` is above the app build.

FR-M01.07-06. The server shall reject on save any article text that contains HTML, an image, or a link outside `help.link_hosts` and the declared app routes (`VALIDATION_FAILED`, MSG-M01.07-11).

FR-M01.07-07. Tours shall run on the phone from `tour_step` articles. The seen state is kept on the phone only [PROPOSED].

FR-M01.07-08. The app shall let any signed-in user send feedback from PG-A67 and from the ⋮ menu of every app page, and shall queue it offline with a client UUID.

FR-M01.07-09. The server shall accept feedback idempotently by `id` (FR-ID-03) and shall refuse more than `feedback.max_per_user_day` feedback rows per user per Asia/Dhaka day with `RATE_LIMITED`. Article votes do not count towards the limit.

FR-M01.07-10. Diagnostics shall contain only the keys of BR-M01.07-05 and shall never contain amounts, party names, notes or entry contents.

FR-M01.07-11. The user shall be able to switch off "ফোনের তথ্যও পাঠান" before sending. The server shall then store `diagnostics` as `{}`.

FR-M01.07-12. A later vote of the same user on the same article shall replace the earlier vote (one row per user and article).

FR-M01.07-13. Opening a `new` feedback row as a holder of `admin.feedback.update` shall set it to `seen`. Opening it with view rights only changes nothing.

FR-M01.07-14. A reply shall set `answered`, store `replied_by` and `replied_at`, and send NTF-28 (in-app with the reply, push without it).

FR-M01.07-15. Feedback and article edits shall use the `version` check of FR-ID-05. A stale save returns `VERSION_CONFLICT`.

FR-M01.07-16. The user shall see only their own feedback rows (`GET /me/feedback`).

FR-M01.07-17. When an account is deleted (M01.05), the anonymization job shall clear `message`, `reply_text`, `internal_note` and `diagnostics` of that user's feedback, delete their article votes, and keep `category`, `rating`, `screen_key`, `module_key`, `app_build` and the dates for counts, with `user_id` set to NULL (BR-M01.07-08).

FR-M01.07-18. Feedback rows shall be deleted after `retention.feedback_days` by the retention job of M26.06 [PROPOSED].

**4. Business rules**

BR-M01.07-01. An article is visible on a phone when all of these hold:

| Check | Rule | Example (sample) |
|---|---|---|
| Published | `published = true` | A draft about the cash count is not shown |
| Kind | `article` for "?" and PG-A67; `tour_step` only inside a tour | — |
| Page | `screen_key` equals the page's ID | "বাকিতে বা আংশিক টাকায় বিক্রি" (`PG-A39`) shows on the sale form only |
| Module | `module_key` is NULL or on for the selected business | "যন্ত্র ভাড়া দেওয়া" (`agri.labor`) is hidden after রহিম switches `agri.labor` off |
| Build | `min_app_build` is NULL or ≤ the app build | An article for a new button (`min_app_build` 125) is hidden on build 121 |
| Language | The user's language; if a text were missing the other language would be used, but both are required on save | — |

BR-M01.07-02. Allowed article markup: `## heading`, `- list`, `1. list`, `**bold**`, `[text](https://…)` for hosts in `help.link_hosts`, and `[text](app://vouchers/new/sale)` for routes declared in a menu (M31.05). The app renders it with the shared Bangla font. Anything else is refused on save, so a phone never renders untrusted markup.

BR-M01.07-03. Anchor keys are a fixed list in the app code (for example `home.quick_entry_fab`, `nav.transactions`, `nav.farm`, `nav.reports`, `app_bar.sync_state`, `sale.payment_section`). The list for each build is published with the build. PG-D16 offers the keys of the newest build and marks keys older builds lack. Sample `first_run` tour:

| Sort | Anchor | Title (BN) | Text (BN) |
|---|---|---|---|
| 10 | `home.quick_entry_fab` | নতুন এন্ট্রি | বিক্রি, কেনা, খরচ বা কাজ লিখতে এই + বোতাম চাপুন |
| 20 | `nav.transactions` | লেনদেন | সব বিক্রি-কেনা, বাকি খাতা আর ক্যাশবুক এখানে |
| 30 | `nav.farm` | খামার | জমি, ফসলের চক্র, শ্রমিক আর ফসল তোলা এখানে |
| 40 | `nav.reports` | রিপোর্ট | খরচ, লাভ আর বাকির হিসাব এখানে দেখবেন |
| 50 | `app_bar.sync_state` | পাঠানো হয়নি এমন এন্ট্রি | সংখ্যাটি দেখায় কতগুলো এন্ট্রি এখনো সার্ভারে যায়নি। ইন্টারনেট পেলে নিজে থেকেই যাবে। |

BR-M01.07-04. Daily feedback limit. Example: `feedback.max_per_user_day` = 10 [PROPOSED]. রহিম sends 10 messages on 16/12/2026. The 11th, sent at 21:00 the same day, returns `RATE_LIMITED` with MSG-M01.07-06 and stays in the outbox. The app retries after midnight Asia/Dhaka, and it is accepted on 17/12/2026. Votes are not counted.

BR-M01.07-05. Diagnostics, all filled by the app:

| Key | Example | Why |
|---|---|---|
| `app_build` | 121 | Which build |
| `os_version` | "Android 8.1" | Old phones behave differently |
| `device_model` | "SM-J250F" | Screen size problems |
| `locale` | "bn" | Language problems |
| `last_pull_at` | "2026-12-16T07:05:00+06:00" | Sync state |
| `unsent_count` | 3 | Stuck entries |
| `held_count` | 0 | Module switched off (BR-M25.01-06) |
| `last_error_traces` | ["01JEXAMPLE7Q4", "01JEXAMPLE7Q9"] (at most 5) | Lets developers find the server logs |
| `free_storage_mb` | 412 | Storage warnings (M25.01) |

Nothing else is sent: no amounts, no party or worker names, no entry contents, no location.

BR-M01.07-06. Helpful share of an article = yes votes ÷ (yes + no) × 100, rounded half-up to 1 decimal, shown only from 5 votes. Example (sample): "বাকিতে বা আংশিক টাকায় বিক্রি" has 18 "হ্যাঁ" and 2 "না" → 18 ÷ 20 × 100 = 90.0%. An article with 3 votes shows "কম ভোট".

BR-M01.07-07. The helpline card shows `support.phone` and `support.hours_bn` / `support.hours_en` with a "কল করুন" button that opens the phone dialler. If `support.phone` is empty the card is hidden. The number and hours are set by the product owner [ASSUMPTION — OI-132].

BR-M01.07-08. What account deletion does to feedback (adds a row to BR-M26.04-05): message, reply, internal note and diagnostics are cleared; votes are deleted; category, rating, page, module, build and dates stay with `user_id` NULL. Example: after রহিম's deletion takes effect, his bug report of 16/12/2026 still counts as "1 bug on PG-A42, build 121" in the weekly summary, with no text.

BR-M01.07-09. Help texts are platform content, the same for every business. A business cannot write its own articles in R1.

**5. Ledger and stock effect:** None.

**6. Status flow**

Help article (derived from `published` and history):

| From | To | Who | Condition | Side effects |
|---|---|---|---|---|
| (new) | `draft` | Content, Super | Valid fields | — |
| `draft` | `published` | Content, Super | Both languages valid; `tour_step` has `tour_key` and `anchor_key` | `help.version` + 1; audit |
| `published` | `published` (edited) | Content, Super | `version` matches | `help.version` + 1; phones refresh at next pull |
| `published` | `unpublished` | Content, Super | — | `help.version` + 1; hidden on phones after refresh; votes kept |
| `unpublished` | `published` | Content, Super | — | `help.version` + 1 |
| `draft` | (deleted) | Content, Super | Never published | Row deleted; audit |

Feedback (`feedback.status`; article votes have no status):

| From | To | Who | Condition | Side effects |
|---|---|---|---|---|
| (new) | `new` | User (sent) | Valid; under the daily limit | Audit |
| `new` | `seen` | System | Opened by a holder of `admin.feedback.update` | — |
| `new`, `seen` | `answered` | Support, Super | `reply_text` valid | NTF-28 to the user; `replied_by`, `replied_at` |
| `new`, `seen`, `answered` | `closed` | Support, Super | — | None to the user unless a reply was added in the same save |
| `closed` | `seen` | Support, Super | Reopened with an internal note | — |

**7. Permissions**

Business permission keys: none. Help and feedback are for every signed-in user, and public-page help is for everyone.

| Key | Label (BN / EN) | Default platform roles |
|---|---|---|
| `admin.help.view` | সাহায্যের লেখা দেখা / View help articles | Super, Support, Content |
| `admin.help.update` | সাহায্যের লেখা লেখা ও প্রকাশ / Write and publish help articles | Super, Content |
| `admin.feedback.view` | মতামত দেখা / View feedback | Super, Support, Content |
| `admin.feedback.update` | মতামতের উত্তর ও অবস্থা বদল / Reply to feedback and change its status | Super, Support |

This splits the §2.4 row "Help articles and feedback (M01.07): Super V C E · Support V E · Content V C E": Content creates and edits articles, and Support edits feedback.

**8. Messages**

| ID | Key | Bangla | English |
|---|---|---|---|
| MSG-M01.07-01 | `core.account.help.title` | সাহায্য | Help |
| MSG-M01.07-02 | `core.account.help.none_for_page` | এই পাতার জন্য এখনো সাহায্য লেখা হয়নি। নিচে সব বিষয় দেখুন বা আমাদের জানান। | There is no help for this page yet. See all topics below or tell us. |
| MSG-M01.07-03 | `core.account.help.helpful_question` | এই লেখা কি কাজে লেগেছে? | Was this helpful? |
| MSG-M01.07-04 | `core.account.help.vote_thanks` | ধন্যবাদ! আপনার মত আমাদের লেখা ভালো করতে সাহায্য করবে। | Thank you! Your answer helps us improve this text. |
| MSG-M01.07-05 | `core.account.feedback.sent` | ধন্যবাদ! আপনার মতামত পৌঁছেছে। উত্তর এলে এখানে দেখাবে। | Thank you! Your message has arrived. You will see any reply here. |
| MSG-M01.07-06 | `core.account.feedback.daily_limit` | আজ আর মতামত পাঠানো যাবে না। এটি রাখা থাকল, কাল নিজে থেকেই যাবে। | No more messages can be sent today. This one is kept and will go tomorrow. |
| MSG-M01.07-07 | `core.account.help.video_needs_internet` | ভিডিও দেখতে ইন্টারনেট লাগবে। লেখাটি ইন্টারনেট ছাড়াও পড়া যায়। | The video needs internet. The text can be read without it. |
| MSG-M01.07-08 | `core.account.feedback.diagnostics_note` | অ্যাপের সংস্করণ, ফোনের মডেল আর না-পাঠানো এন্ট্রির সংখ্যা যাবে। আপনার হিসাব বা কারও নাম যাবে না। | The app version, phone model and the number of unsent entries will be sent. None of your accounts or anyone's names will be sent. |
| MSG-M01.07-09 | `core.account.feedback.reply_received` | আপনার মতামতের উত্তর এসেছে | You have a reply to your message |
| MSG-M01.07-10 | `core.account.feedback.discard_confirm` | লেখা মতামতটি মুছে যাবে। বের হবেন? | Your message will be lost. Leave? |
| MSG-M01.07-11 | `core.admin.help.markup_not_allowed` | লেখায় এমন কিছু আছে যা দেখানো যাবে না: {what}। শুধু শিরোনাম, তালিকা, মোটা লেখা আর অনুমোদিত লিংক চলবে। | The text contains something that cannot be shown: {what}. Only headings, lists, bold text and allowed links can be used. |
| MSG-M01.07-12 | `core.admin.help.video_host_not_allowed` | এই সাইটের ভিডিও দেওয়া যাবে না। অনুমোদিত সাইট: {hosts} | Videos from this site cannot be used. Allowed sites: {hosts} |
| MSG-M01.07-13 | `core.admin.help.published` | "{title}" প্রকাশিত হয়েছে। ফোনগুলো পরের sync-এ নতুন লেখা পাবে। | "{title}" is published. Phones get it at their next sync. |
| MSG-M01.07-14 | `core.admin.help.unpublished` | "{title}" আর দেখানো হবে না | "{title}" is no longer shown |
| MSG-M01.07-15 | `core.admin.help.key_locked` | একবার প্রকাশিত লেখার কী বদলানো যায় না | The key of an article that has been published cannot be changed |
| MSG-M01.07-16 | `core.admin.feedback.replied` | উত্তর পাঠানো হয়েছে | The reply has been sent |
| MSG-M01.07-17 | `core.admin.feedback.changed_by_other` | {user} এর মধ্যে এই মতামতে কাজ করেছেন। আবার খুলে দেখুন। | {user} has worked on this message meanwhile. Reload and check. |
| MSG-M01.07-18 | `core.admin.feedback.no_full_number_in_reply` | উত্তরে পুরো মোবাইল নম্বর লেখা যাবে না | A full mobile number cannot be written in a reply |
| MSG-M01.07-19 | `core.account.help.tour_replay` | শুরুর পরিচিতি আবার দেখুন | Show the welcome tour again |
| MSG-M01.07-20 | `core.account.help.helpline` | সাহায্য দরকার? ফোন করুন {phone} ({hours}) | Need help? Call {phone} ({hours}) |

Validation errors use the global keys of §3.0.13 (`core.validation.required`, `core.validation.min`, `core.validation.max_length`).

**9. Edge cases**

| Category | Case | Expected behaviour |
|---|---|---|
| Empty data | No article exists for PG-A48 | No "?" on PG-A48. PG-A67 opened from there shows MSG-M01.07-02, all topics and the helpline card |
| Empty data | The app was installed offline and never downloaded the bundle | "?" icons are hidden. PG-A67 shows MSG-M01.07-02 and "ইন্টারনেট পেলে সাহায্য নামবে"; feedback still works through the outbox |
| Duplicates | "পাঠান" double-tapped | The same `id` is sent twice; the second returns the stored row with `meta.replayed = true`; one row, one audit event |
| Duplicates | The outbox re-sends feedback after a lost response | Same as above (FR-ID-03) |
| Duplicates | রহিম votes "হ্যাঁ" and later "না" on the same article | One row; `helpful` becomes false (FR-M01.07-12) |
| Deleting a referenced record | An article with 20 votes is unpublished | Votes stay and still count on PG-D16; phones drop the article at the next bundle refresh |
| Deleting a referenced record | A content admin tries to delete a published article | No delete action exists; only "প্রকাশ বন্ধ করুন". Drafts never published can be deleted |
| Cancellation | The user leaves the feedback form with text typed | MSG-M01.07-10; on "হ্যাঁ" nothing is stored |
| Cancellation | The user taps "বাদ দিন" on step 2 of the tour | Tour marked seen on the phone; replay from PG-A67 |
| Concurrency | Two support admins reply to the same message at once | The second save returns `VERSION_CONFLICT` with MSG-M01.07-17; one NTF-28 only |
| Concurrency | An article is edited while a phone downloads the bundle | The bundle is read in one database snapshot with its `help_version`; the phone gets a consistent set and refreshes again at the next pull |
| 7 days offline | রহিম is offline from 16/12 to 23/12/2026 and sends 3 messages and 2 votes | Help keeps working from the bundle of 16/12. The 5 requests wait in the outbox and are sent on 23/12 with their `device_time`. They are counted against 23/12 for the daily limit, and all fit |
| Module disabled | `agri.labor` is switched off while a labour article is open | The open article stays until the page is left; after the next config refresh labour articles are hidden. Feedback about labour pages is still accepted |
| Permission removed | A support admin loses `admin.feedback.update` while a reply is open | The save returns 403; nothing is sent to the user |
| Permission removed | A staff member is removed from the business after sending feedback offline | The feedback is stored with `business_id` NULL (workflow step 4); the user still sees it in "আমার মতামত" |
| Closed period | — | N/A: help and feedback have no business dates and post nothing |
| Mixed digits | Video length typed "১২০", order "১০" | Read as 120 and 10. Digits typed inside a feedback message stay as typed |
| Very large values | A message of 1,001 characters | The form stops at 1,000 with a counter; the server refuses longer text with `core.validation.max_length` |
| Very large values | 400 published articles | The bundle is sent gzip-compressed in pages of 100 (about 200 KB per page); the phone replaces its copy only after the last page |

**10. API**

App and public:

```
GET /help/bundle?since_version=17                              token (or no token: public pages only)
← 200 { "help_version": 18, "articles": [
          { "id": "…h21", "key": "sale.credit_or_part", "kind": "article", "screen_key": "PG-A39",
            "module_key": "core.sales", "min_app_build": null, "sort": 20,
            "title_bn": "বাকিতে বা আংশিক টাকায় বিক্রি", "title_en": "Selling on credit or part payment",
            "body_bn": "## কখন ব্যবহার করবেন\n- ক্রেতা পুরো টাকা না দিলে…", "body_en": "…",
            "video_url": null, "video_seconds": null },
          { "id": "…h40", "key": "tour.first_run.10", "kind": "tour_step", "screen_key": "PG-A13",
            "tour_key": "first_run", "anchor_key": "home.quick_entry_fab", "sort": 10,
            "title_bn": "নতুন এন্ট্রি", "body_bn": "বিক্রি, কেনা, খরচ বা কাজ লিখতে এই + বোতাম চাপুন", "…": "…" } ],
        "removed_ids": ["…h07"], "next_cursor": null }
A request with since_version equal to the current value returns 200 with empty lists.

POST /me/feedback                                              token
→ { "id": "0193f9a0-1c00-7d10-8a00-00000000fb01", "category": "bug",
    "message": "মেমো শেয়ার করতে গেলে আটকে যায়", "rating": 3, "callback_requested": true,
    "screen_key": "PG-A42", "module_key": "core.sales", "business_id": "…f001",
    "device_time": "2026-12-16T18:40:00+06:00",
    "diagnostics": { "app_build": 121, "os_version": "Android 8.1", "device_model": "SM-J250F", "locale": "bn",
                     "last_pull_at": "2026-12-16T07:05:00+06:00", "unsent_count": 3, "held_count": 0,
                     "last_error_traces": ["01JEXAMPLE7Q4"], "free_storage_mb": 412 } }
← 201 { "id": "…fb01", "status": "new", "created_at": "2026-12-17T07:12:04+06:00" }
Errors: VALIDATION_FAILED (category, message length, rating range, unknown diagnostics key), RATE_LIMITED (MSG-M01.07-06),
        UNAUTHENTICATED, ID_CONFLICT (same id, different payload)

POST /me/feedback                                              token (article vote)
→ { "id": "…fb02", "category": "article_vote", "help_article_id": "…h21", "helpful": true,
    "device_time": "2026-12-16T18:42:00+06:00" }
← 201 { "id": "…fb02", "helpful": true }      (a second vote on …h21 with a new id updates the same row and returns 200)

GET /me/feedback?limit=25                                      token
← 200 { "items": [ { "id": "…fb01", "category": "bug", "message_preview": "মেমো শেয়ার করতে গেলে আটকে যায়",
                     "status": "answered", "reply_text": "আপডেট ১২২-এ ঠিক করা হয়েছে। অ্যাপটি আপডেট করে নিন।",
                     "replied_at": "2026-12-18T11:30:00+06:00", "created_at": "2026-12-17T07:12:04+06:00" } ],
        "next_cursor": null }
```

The sync pull `config` block adds `"help_version": 18` (FR-M01.07-02).

Admin (session, PG-D16):

```
GET   /admin/help-articles?kind=article&screen_key=PG-A39                 admin.help.view
POST  /admin/help-articles                                                admin.help.update
→ { "key": "sale.credit_or_part", "kind": "article", "screen_key": "PG-A39", "module_key": "core.sales",
    "title_bn": "বাকিতে বা আংশিক টাকায় বিক্রি", "title_en": "Selling on credit or part payment",
    "body_bn": "…", "body_en": "…", "sort": 20 }
← 201 { "id": "…h21", "published": false, "version": 1 }
PATCH /admin/help-articles/{id}                                           admin.help.update
→ { "version": 1, "body_bn": "…" }
← 200 { "id": "…h21", "version": 2 }
POST  /admin/help-articles/{id}/publish     → { "version": 2 }            admin.help.update
← 200 { "published": true, "help_version": 18 }
POST  /admin/help-articles/{id}/unpublish   → { "version": 3 }            admin.help.update
DELETE /admin/help-articles/{id}            (drafts never published)      admin.help.update
Errors: VALIDATION_FAILED (MSG-M01.07-11, -12, -15), VERSION_CONFLICT, FORBIDDEN

GET   /admin/feedback?filter[status]=new&filter[category]=bug&filter[screen_key]=PG-A42   admin.feedback.view
GET   /admin/feedback/{id}                  (sets new → seen for holders of admin.feedback.update)
POST  /admin/feedback/{id}/reply                                          admin.feedback.update
→ { "version": 2, "reply_text": "আপডেট ১২২-এ ঠিক করা হয়েছে। অ্যাপটি আপডেট করে নিন।", "close": false }
← 200 { "status": "answered", "replied_at": "2026-12-18T11:30:00+06:00" }
PATCH /admin/feedback/{id}                  → { "version": 3, "status": "closed", "internal_note": "build 122-এ ঠিক" }
Errors: VALIDATION_FAILED (MSG-M01.07-18), VERSION_CONFLICT (MSG-M01.07-17), INVALID_TRANSITION, FORBIDDEN
```

**11. Audit events:** `core.account.feedback.sent` (category, page, build; no message text), `admin.help_article.created`, `admin.help_article.updated` (changed fields), `admin.help_article.published`, `admin.help_article.unpublished`, `admin.help_article.deleted`, `admin.feedback.seen`, `admin.feedback.replied`, `admin.feedback.status_changed` (old and new status), `admin.feedback.assigned`. Article votes are counted, not audited.

**12. AI:** No. AI does not answer help questions or feedback in R1. Questions about one's own accounts are M36.04 (R2).

**13. Acceptance criteria**

AC-M01.07-01 (offline). Given the article "বাকিতে বা আংশিক টাকায় বিক্রি" is published for PG-A39 and রহিম's phone downloaded the bundle at `help_version` 18, when he opens PG-A39 with no internet and taps "?", then the article opens from the phone, and its "ভিডিও দেখুন" button shows MSG-M01.07-07.

AC-M01.07-02 (offline). Given রহিম's phone is offline at 18:40 on 16/12/2026, when he sends a bug report from PG-A42 with diagnostics on, then the app shows `core.sync.saved_offline`, and when the phone comes online at 07:12 on 17/12/2026 the server stores one row with status `new`, `device_time` 2026-12-16T18:40:00+06:00, `screen_key` PG-A42, `app_build` 121, and diagnostics holding only the keys of BR-M01.07-05.

AC-M01.07-03 (negative). Given রহিম has sent 10 feedback messages on 16/12/2026, when he sends an 11th at 21:00, then the server returns `RATE_LIMITED` with MSG-M01.07-06 and stores nothing, and the message is accepted when the outbox retries after 00:00 on 17/12/2026.

AC-M01.07-04 (negative). Given a content admin saves an article whose Bangla text contains `<img src="x.png">`, when the form is saved, then it returns `VALIDATION_FAILED` with MSG-M01.07-11 naming "ছবি" and the article is unchanged.

AC-M01.07-05. Given রহিম's bug report has status `seen`, when a support admin replies "আপডেট ১২২-এ ঠিক করা হয়েছে। অ্যাপটি আপডেট করে নিন।", then the status becomes `answered`, রহিম gets NTF-28 (push without the reply text), and "আমার মতামত" shows the reply.

AC-M01.07-06 (concurrency). Given two support admins opened the same feedback at `version` 2, when both reply, then the first reply is stored, the second gets `VERSION_CONFLICT` with MSG-M01.07-17, and the user receives exactly one NTF-28.

AC-M01.07-07. Given `agri.labor` is switched off for রহিম খামার, when রহিম opens PG-A67, then no article with `module_key` `agri.labor` is listed, and after he switches it on again and the config refreshes, those articles return.

AC-M01.07-08 (negative). Given "ফোনের তথ্যও পাঠান" is switched off, when the feedback is sent, then the stored `diagnostics` is `{}`.

---

---

## 3.34 M23 · Reports & Dashboard (`core.report`)

| Item | Value |
|---|---|
| Release and milestone | R1 · MS4 (M23.01, M23.02, M23.03, M23.04, M23.06). M23.05 is R2. The figures under the reports were built in MS3 (M13.02, M13.04, M13.06, M08.04, M33.02, M10.02); this module lists, groups, exports and checks them |
| Actors | Owner, Manager and Viewer (all reports, the dashboard, exports); Data entry (the dashboard cards and the few reports its keys allow, without amounts); platform admins with `admin.location_report.view` (the location-wise platform report); System (nightly reconciliation and the location statistics job) |
| Depends on | M31.01 and M31.05 (manifests, menus), M02.03 (permissions), M13.01, M13.02, M13.04, M13.06, M13.07 (ledger figures), M10.02 (party ledger), M12.01 and M12.03 (sales), M09.01–M09.04 (stock), M08.04 and M06.04 (crop figures), M41.03 (tasks), M12.04 (the renderer for shared pages), M03 (location tree), M25.05 (offline data), M24.01 (settings) |
| Tables | `report_location_stats` (new, platform). Every other table is read only: `ledger_entries`, `ledger_lines`, `accounts`, `vouchers`, `voucher_lines`, `party_balances`, `stock_movements`, `stock_balances`, `cost_adjustments`, `item_costs`, `lots`, `operations`, `schedule_occurrences`, `locations`, `modules`. Plus `audit_logs` (exports), `job_runs`, and `platform_settings` (`report.*`, `dashboard.*`) |
| Technology | Same server and app as Part 2b. Shared pages (summary sheet, exports) use the renderer of M12.04: an image drawn by the phone, or a headless browser on the server with an open-licence Bangla font [PROPOSED, OI-113]. XLSX and CSV are made on the server. Files go to object storage under the business's prefix behind signed links |
| Connectivity | The dashboard and most reports work offline from the phone's synced data (BR-M23.06-01). Exports, the area report and the admin report need internet |
| Switch off | No: `core.report` cannot be switched off (§2.2). A report leaves the hub when a module it needs is off (FR-M23.06-03) |

Module rules that apply to every feature here:

- **Reports read and never write.** They post nothing, move no stock and change no record. Reading writes no audit event; every export does.
- **Each figure belongs to one feature.**
  - A report shows the figure computed by the feature that owns it (ProfitService, the dues totals, the costing engine, CropResultService) and adds no formula of its own.
  - Every money report reconciles with the ledger to the paisa (BR-M23.06-05).
  - Nothing a business sees is a stored total.
- **All reports share one contract** (BR-M23.06-04): one snapshot with `as_of`, the period presets of M13.06, lines counted on their ledger date, the lock date respected, money as strings, totals over the whole filter, and amounts hidden from users without the money permission. The server refuses what the user may not see; it does not merely hide it.
- **The phone reads offline.** It computes reports from synced data and never adds its own unsent entries; it says so, and shows the time of the last sync.
- **Core names no vertical.** Farm reports are declared by the agri modules through the registry (M23.06). M23.01 keeps its ID, but `agri.harvest` builds it.
- **Platform figures are anonymous.** Platform figures by area show no business or person and no money in R1, and hide every cell made from fewer than `report.location_min_businesses` businesses (M23.04).

---

### M23.01 · Crop cost and yield report

**M23.01 · Crop cost and yield report: hub entry, plot, season and year views, export, and the crop cycle summary sheet · MS4 · Agri · M23 (report; declared and built by `agri.harvest`, M08, under the layer rule) · depends on M08.04, M06.01, M13.07, M13.06, M23.06, M12.04 (renderer), M25.05 · tables `operations`, `vouchers`, `voucher_lines`, `ledger_lines`, `stock_movements`, `lots`, `item_costs`, `assets`, `items` (all read); `audit_logs` (exports) · no entity type**

**1. Description and user story**

M08.04 (MS3) already computes everything a farmer asks about a crop:

- the yield, total and per বিঘা, against the plan;
- the cost per মণ and per বিঘা, and by heading;
- the sales, the profit so far and the crop left with its value;
- on borga land, the landlord's share.

It shows these figures on the cycle detail (PG-A22) and on PG-A56. This feature makes that work a report in MS4:

| Addition | Detail |
|---|---|
| Hub entry | RPT-11 is listed in the hub (M23.06) and opens PG-A56 or the web tab |
| New groupings | `plot`, `season` and `crop_year`, so the farmer can compare a plot's crops in a year, a season's crops, or the same crop across years |
| Export | PDF and Excel of PG-A56 |
| Summary sheet | RPT-12: a one-page sheet for one crop cycle, which the farmer can share with a family member, a lender or an extension officer |

Every figure is still CropResultService of M08.04. This feature adds groupings and output, not formulas.

The report is a farm report. Under the layer rule (Plan §1 rule 2), Core cannot name it, so the `agri.harvest` module declares and builds RPT-11 and RPT-12 through the registry (BR-M23.06-08). The feature keeps its Part 1 ID M23.01 and appears in the M23 chapter, because the hub (M23.06) lists it with the other reports.

As a farmer, I want to compare the cost per মণ of my two Aman plots, so that I know which land to put into Aman next year. Example (storyline state of 09/12/2026, BR-M08.04-04):

- উত্তরের জমি (CC-26-K7Q2-0003) cost ৳609.60 per মণ and made ৳14,760.00;
- নদীর ধারের জমি (CC-26-K7Q2-0005), on borga, cost ৳520.00 per মণ for all the crop and ৳1,040.00 per মণ for the farmer's own half.

As a farmer, I want to send one page about my potato crop to my son in Dhaka, so that he sees what it has cost so far without opening the app.

As an extension officer helping a farmer, I want the yield per বিঘা and the cost per মণ on paper, so that I can compare it with the upazila average. (The officer gets the page from the farmer; officers have no access to the business in R1.)

**2. Input fields**

PG-A56 filters: those of M08.04 (`crop_year`, `season`, `item_id`, `asset_id`, `status`), unchanged, with `group_by` extended:

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `group_by` | একসাথে দেখুন / Group by | select: চক্র, ফসল, জমি, মৌসুম, ফসল বছর | N | `cycle`, `crop` (M08.04), `plot`, `season`, `crop_year` (new) | `cycle` | — | Request only | Y |
| `crop_year` (with `group_by=crop_year`) | ফসল বছর / Crop years | multi-select | N | Up to 5 crop years that have cycles | The current and the previous crop year | — | Request only | Y (within the phone's data) |

Export (PG-A56): `format` (`pdf`, `xlsx`) and `language` (FR-M23.06-09).

Summary sheet (PG-A22 ⋮ "সারাংশ শেয়ার", opens PG-A73):

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `format` | ফাইলের ধরন / File type | select: ছবি, PDF | Y | `png`, `pdf` | `png` | — | Request only | Y |
| `language` | ভাষা / Language | select | Y | `bn`, `en` | The user's UI language | — | Request only | Y |
| `show_money` | টাকার হিসাব দেখান / Show amounts | toggle | N | Offered only to holders of `core.ledger.ledger.view` | On | — | Request only | Y |
| `show_cost_lines` | খরচের খাত দেখান / Show cost headings | toggle | N | Only when `show_money` is on | On | — | Request only | Y |

**3. Workflow and functional requirements**

Report (PG-A56, web PG-W19 tab "ফসলের খরচ ও ফলন"):

1. The user opens "ফসলের খরচ ও ফলন" from the hub (RPT-11), or from the plot or crop screens, which pass their filter.
2. The filter bar of M08.04 shows, with "একসাথে দেখুন". Rows and the total row follow FR-M23.01-01 to -04. Under the table the line "কোনো ফসলে ধরা হয়নি এমন খামারের খরচ" stays (FR-M08.04-16).
3. A row opens the cycle (PG-A22), or the same report filtered to that group.
4. "প্রিন্ট / শেয়ার" (app) or "Excel / PDF" (web) exports what is shown (FR-M23.01-06).

Summary sheet (RPT-12):

1. On PG-A22, ⋮ → "সারাংশ শেয়ার" opens the preview (PG-A73) with the sheet of FR-M23.01-08 and the toggles above.
2. "শেয়ার" passes the file to the Android share sheet. "প্রিন্ট" uses the Android print service. On the web, "PDF" downloads it.

FR-M23.01-01. `GET /businesses/{b}/crop-results` (M08.04) shall accept `group_by` = `plot`, `season` and `crop_year`, in addition to `cycle` and `crop`. Every grouped row shall be computed from the sums of its cycles: Σ area, Σ H, Σ C, Σ sales, Σ profit. Ratios are computed from those sums, never as an average of the cycles' ratios (FR-M08.04-15).

FR-M23.01-02. A `plot` row shall list the plot's cycles that match the filters, with:

- the area as the sum of the cycles' areas, which can exceed the plot's area when the plot carries crops in more than one season;
- the crops grown;
- C, sales and profit so far.

H, yield per area and cost per unit shall be shown only when all the row's cycles grow one crop (varieties of one crop count as one, `items.parent_id`). Otherwise the row shows MSG-M23.01-02 and opens into one sub-row per crop. A cycle whose plot was split or merged later is counted under the plot it was grown on (`operations.asset_id`).

FR-M23.01-03. A `season` row shall be one of খরিফ-২, রবি and খরিফ-১ of the chosen crop year, with sub-rows per crop under the rule of FR-M23.01-02.

FR-M23.01-04. With `group_by=crop_year`, the report shall show one column group per chosen crop year and one row per crop, so that the same crop can be compared across years:

- area, H, yield per বিঘা and cost per মণ;
- profit, to holders of `core.ledger.ledger.view`.

A crop year in which the crop was not grown shows "—". Cost per মণ of different years is compared as recorded, without any price index [PROPOSED].

FR-M23.01-05. Every row shall carry the result mark of FR-M08.04-14, "চলমান" or "চূড়ান্ত". A grouped row is "চূড়ান্ত" only when all its cycles are. The total row of a filter that includes a running cycle shows MSG-M08.04-03.

FR-M23.01-06. Export of PG-A56 shall be `POST /businesses/{b}/crop-results/export`. It shall:

- take the same filters and need `agri.crop_cycle.cycle.export`;
- follow FR-M23.06-09 and FR-M23.06-10;
- leave out the money columns when the user lacks `core.ledger.ledger.view` (FR-M23.06-07).

The XLSX has three sheets:

| Sheet | Contents |
|---|---|
| "সারাংশ" | The rows as shown |
| "খরচের খাত" | Cost by heading for each cycle, as BR-M08.04-02 |
| "হিসাবের নিয়ম" | The formulas of FR-M08.04-03 to -07 in words, the area factor and the crop display unit used |

FR-M23.01-07. Units in the report and its export shall be those of M08.04: yield in the crop display unit (মণ and কেজি) and area in the business's `area_display_unit` with the factor in force today (BR-M04.03-01). The export header shall state the factor, for example "১ বিঘা = ৩৩ শতাংশ".

FR-M23.01-08. The summary sheet (RPT-12) shall hold, on one A4 or A5 page:

| Block | Contents |
|---|---|
| Header | Business name, the cycle's name and code, crop and variety, plot, area, season and crop year, start and harvest dates, status |
| Yield block | H with the by-products, yield per বিঘা and per শতাংশ, against plan |
| Money block (when `show_money` is on) | C, cost per মণ and per বিঘা, the cost by heading (when `show_cost_lines` is on), sales and quantity sold, profit so far with its parts, crop left with its value "খরচ দামে", and "যদি বাকিটা শেষ দামে বিক্রি হয়" when M08.04 shows it |
| Borga block | Landlord's share due, given and still to give; the farmer's own share and its cost per মণ |
| Footer | The result mark ("চলমান" or "চূড়ান্ত"), "হিসাব {time} পর্যন্ত", the name of the user who made it and "হিসাবডালি দিয়ে তৈরি" |

The sheet never shows party names other than the landlord of a borga plot, and never shows a phone number [PROPOSED].

FR-M23.01-09. The app shall make the summary sheet on the phone from local data, online or offline, with the renderer of M12.04 (FR-M12.04-02: the layout is drawn on screen and captured as an image, so Bangla is shaped by the phone; the PDF holds the image).

- The figures are those the phone shows on PG-A22, with "শেষ sync {time}".
- When the phone holds unsent entries of the cycle, the preview shows MSG-M23.01-05, and the sheet says "পাঠানো হয়নি এমন এন্ট্রি বাদে".

The web shall make it on the server with the template renderer of FR-M12.04-03 through `POST …/operations/{id}/summary-sheet`.

FR-M23.01-10. Making or sharing a summary sheet needs `agri.crop_cycle.cycle.view` and `agri.crop_cycle.cycle.export`. The money block needs `core.ledger.ledger.view` as well. A user without the export key sees no "সারাংশ শেয়ার" item, and the server answers `FORBIDDEN` to the web call.

FR-M23.01-11. Sharing shall use only the operating system's share menu or the browser's download and print (FR-M12.04-08). No public link and no message is sent by the platform [PROPOSED].

FR-M23.01-12. Offline, PG-A56 shall compute the grouped views on the phone from the synced data, as M08.04 does. `group_by=crop_year` shall cover only crop years whose cycles are within the phone's data (400 days of ledger entries). An older crop year shows MSG-M13.06-05 for its money columns.

**4. Business rules**

BR-M23.01-01. Grouping rules:

| Grouping | Row | Quantity columns | Ratios |
|---|---|---|---|
| `cycle` (M08.04) | One cycle | Its main crop | Its own |
| `crop` (M08.04) | One crop with its varieties | Σ H | From the sums |
| `plot` | One plot | Only when one crop; else sub-rows per crop | From the sums of each crop |
| `season` | One season of the crop year | Sub-rows per crop | From the sums of each crop |
| `crop_year` | One crop, one column group per year | Σ H per year | From the sums per year |

Money columns (C, sales, profit) add up across crops in every grouping. Quantities never add up across crops.

BR-M23.01-02. Plot and season example (storyline state of 09/12/2026, crop year 2026, season খরিফ-২; figures of BR-M08.04-01, -03 and -04):

`group_by=plot`:

| Plot | Cycles | Area | Crop | H | Yield per বিঘা | C | Cost per মণ | Profit so far | Mark |
|---|---|---|---|---|---|---|---|---|---|
| PL-001 উত্তরের জমি | CC-26-K7Q2-0003 | 33.0000 শতাংশ | ধান (ব্রি ধান ৪৯) | 2,500.000 kg | 2,500.000 kg | 38,100.00 | 609.60 | 14,760.00 | চলমান |
| PL-003 নদীর ধারের জমি | CC-26-K7Q2-0005 | 40.0000 শতাংশ | ধান (বিনা ধান ৭) | 1,200.000 kg | 990.000 kg | 15,600.00 | 520.00 | −7,800.00 | চলমান |
| **Total** | 2 | **73.0000 শতাংশ** | ধান | **3,700.000 kg** | **1,672.603 kg** | **53,700.00** | **580.54** | **6,960.00** | চলমান |

The arithmetic is that of BR-M08.04-04:

- yield per বিঘা = round₃(3,700 × 33 ÷ 73) = 1,672.603 kg;
- cost per মণ = round₂(53,700.00 × 40 ÷ 3,700) = ৳580.54;
- profit = 14,760.00 − 7,800.00 = ৳6,960.00.

`group_by=season` gives one row, খরিফ-২, with the same totals. Both cycles grow ধান, so there is one crop sub-row.

Reconciliation (FR-M08.04-10, BR-M23.06-05):

- CC-0003: income 4010 ৳30,000.00 − 5010 ৳15,048.00 − (C − M) ৳192.00 = ৳14,760.00.
- CC-0005: 5900 credit ৳15,600.00 − C ৳15,600.00 − 5175 ৳7,800.00 = −৳7,800.00.

Each figure equals RPT-01 with `operation_id` and `period=life` for that cycle on 09/12/2026.

BR-M23.01-03. Plot with two crops (what-if, not part of the storyline balances). Suppose that in crop year 2026 PL-001 also carries CC-26-K7Q2-0010 সরিষা (রবি) with H = 300.000 kg, C = ৳9,000.00 and no sale yet. The storyline's CC-26-K7Q2-0011 মসুর ডাল on the same plot is left out of this example; with it, its area, H and C would be added the same way. The plot row, for all seasons, then shows:

- area 33.0000 + 33.0000 = 66.0000 শতাংশ, with MSG-M23.01-03;
- MSG-M23.01-02 in place of H;
- C = 38,100.00 + 9,000.00 = ৳47,100.00.

Its two sub-rows are ধান 2,500.000 kg at ৳609.60 per মণ and সরিষা 300.000 kg at round₂(9,000.00 × 40 ÷ 300) = ৳1,200.00 per মণ.

BR-M23.01-04. Summary sheet example (storyline state of 09/12/2026, CC-26-K7Q2-0003, owner, Bangla, `show_money` and `show_cost_lines` on):

```
রহিম · ফসলের সারাংশ
আমন ২০২৬ – উত্তরের জমি (CC-26-K7Q2-0003) · ব্রি ধান ৪৯ · খরিফ-২ ২০২৬
জমি: উত্তরের জমি, ১ বিঘা (৩৩ শতাংশ) · অবস্থা: শেষ হয়েছে ০৫/১২/২০২৬
শুরু: ০৫/০৭/২০২৬ · ফসল তোলা: ২০/১১/২০২৬, ২৮/১১/২০২৬
ফলন: ২,৫০০ কেজি (৬২ মণ ২০ কেজি) · বিঘায় ৬২ মণ ২০ কেজি · শতাংশে ৭৫.৭৫৮ কেজি · পরিকল্পনার ১০৪%
খড়: ১,৫০০ কেজি
খরচ: ৳৩৮,১০০.০০ · প্রতি মণ ৳৬০৯.৬০ · প্রতি বিঘা ৳৩৮,১০০.০০
  মজুরি ৳১৩,২০০.০০ (৩৫%) · সার ৳৬,৮০০.০০ (১৮%) · যন্ত্র ভাড়া ৳৫,১০০.০০ (১৩%) · সেচ ৳৪,৫০০.০০ (১২%)
  জমি চাষ ৳৩,৬০০.০০ (৯%) · বীজ ও চারা ৳২,৪০০.০০ (৬%) · বালাইনাশক ৳১,৯০০.০০ (৫%) · পরিবহন ৳৬০০.০০ (২%)
বিক্রি: ১,০০০ কেজি (২৫ মণ), ৳৩০,০০০.০০
এখন পর্যন্ত লাভ: ৳১৪,৭৬০.০০ (বিক্রি ৳৩০,০০০.০০ − বিক্রি করা ধানের খরচ ৳১৫,০৪৮.০০ − চক্রে থাকা খরচ ৳১৯২.০০)
ঘরে আছে: ১,৫০০ কেজি (৩৭ মণ ২০ কেজি), খরচ দামে ৳২২,৮৬০.০০
যদি বাকিটা শেষ দামে (মণ ৳১,২০০) বিক্রি হয়: লাভ প্রায় ৳৩৬,৯০০.০০
চলমান হিসাব · হিসাব ০৯/১২/২০২৬ সন্ধ্যা ৬:৪০ পর্যন্ত · তৈরি করেছেন রহিম
হিসাবডালি দিয়ে তৈরি
```

The cost lines add up: 13,200 + 6,800 + 5,100 + 4,500 + 3,600 + 2,400 + 1,900 + 600 = ৳38,100.00 (BR-M08.04-02). Per শতাংশ: round₃(2,500 ÷ 33) = 75.758 kg. The start date is `operations.started_on`; earlier parts do not state it for CC-26-K7Q2-0003, so the example assumes the seedbed of 05/07/2026 (BR-M06.02-02) was its first activity (FR-M06.01-12). The harvest dates are those of HV-26-K7Q2-0001 (20/11) and HV-26-K7Q2-0003, corrected by HV-26-SRV0-0001 with the same date (28/11); a harvest date is listed once. The full line order and the A5 mock-up are BR-M23.01-07 and BR-M23.01-08 in Part 6 §6.15.

With `show_money` off, or for a user without `core.ledger.ledger.view`, the sheet stops after the "খড়" line and adds "বিক্রি: ১,০০০ কেজি (২৫ মণ) · ঘরে আছে: ১,৫০০ কেজি". It keeps the "শুরু" line and the footer.

BR-M23.01-05. Borga sheet (storyline state of 09/12/2026, CC-26-K7Q2-0005). The borga block reads:

- "জমির মালিকের ভাগ (হাসান আলী, ৫০%): পাওনা ৬০০ কেজি, দেওয়া ৬০০ কেজি, বাকি ০ কেজি";
- "আপনার ভাগ: ৬০০ কেজি (১৫ মণ); আপনার ভাগের খরচ প্রতি মণ ৳১,০৪০.০০".

The profit line reads "এখন পর্যন্ত লাভ: −৳৭,৮০০.০০" with MSG-M08.04-06 explaining that the minus is the landlord's half given before any sale (BR-M08.04-03).

BR-M23.01-06. Comparing years (what-if, because the storyline has only crop year 2026). With crop years 2025 and 2026 and season খরিফ-২ chosen (storyline state of 09/12/2026, so only CC-26-K7Q2-0003 and CC-26-K7Q2-0005 count; the potato, সরিষা, মসুর ডাল and Boro cycles CC-26-K7Q2-0007, -0010, -0011 and -0012 are not খরিফ-২ cycles and fall outside the filter), the row ধান shows 2026 with 73.0000 শতাংশ, 3,700.000 kg, 1,672.603 kg per বিঘা and ৳580.54 per মণ. The 2025 column shows "—" when the business has no 2025 cycle, because the books started in 2026.

**5. Ledger and stock effect:** None. Reads only.

**6. Status flow:** No status of its own. The result mark follows FR-M08.04-14.

**7. Permissions:** No new key.

| Action | Keys |
|---|---|
| View PG-A56 and RPT-11 | `agri.crop_cycle.cycle.view` (money with `core.ledger.ledger.view`, M08.04) |
| Export RPT-11 and make or share RPT-12 | `agri.crop_cycle.cycle.export` (Owner, Manager, Viewer) |

A data entry member sees PG-A56 with quantities only and has no export or share action. This follows FR-M08.04-17 for figures; the page-role change is in the tail of this part.

**8. Messages**

| ID | Key | Bangla | English |
|---|---|---|---|
| MSG-M23.01-01 | `agri.harvest.results.empty` | এই বাছাইয়ে কোনো ফসলের চক্র নেই | No crop cycles match these filters |
| MSG-M23.01-02 | `agri.harvest.results.many_crops` | একাধিক ফসল; ফলন ফসল অনুযায়ী আলাদা দেখুন | More than one crop; see yield by crop |
| MSG-M23.01-03 | `agri.harvest.results.area_over_plot` | একই জমিতে কয়েক মৌসুমের চাষ যোগ হয়েছে, তাই জমির মাপের চেয়ে বেশি | Crops of several seasons on the same plot are added, so the area is more than the plot |
| MSG-M23.01-04 | `agri.harvest.results.factor_line` | ১ {area_unit} = {factor} শতাংশ ধরে হিসাব | Computed at 1 {area_unit} = {factor} decimals |
| MSG-M23.01-05 | `agri.harvest.summary.unsent` | এই চক্রের {n}টি এন্ট্রি এখনো পাঠানো হয়নি; সেগুলো ছাড়া হিসাব | {n} entries of this cycle are not sent yet; figures leave them out |
| MSG-M23.01-06 | `agri.harvest.summary.title` | ফসলের সারাংশ | Crop summary |
| MSG-M23.01-07 | `agri.harvest.summary.no_harvest` | এখনো ফসল তোলা হয়নি | Not harvested yet |
| MSG-M23.01-08 | `agri.harvest.results.no_year_data` | {year} সালের কোনো চক্র নেই | No cycles in {year} |
| MSG-M23.01-09 | `agri.harvest.summary.render_failed` | সারাংশ তৈরি করা যায়নি। আবার চেষ্টা করুন। | The summary could not be made. Try again. |

Also used: MSG-M08.04-02, -03, -05, -06, -07, MSG-M13.06-05, MSG-M23.06-04, MSG-M23.06-08.

**9. Edge cases**

| Category | Case | Expected behaviour |
|---|---|---|
| Empty data | A new farm opens PG-A56 | MSG-M23.01-01. Export is disabled. |
| Empty data | A summary sheet of a cycle with no harvest | The yield block shows MSG-M23.01-07, and the money block shows C to date and cost by heading. There is no cost per মণ (MSG-M08.04-02). |
| Duplicates | Two cycles of ব্রি ধান ৪৯ on PL-001 in the same season | The `plot` row adds them as one crop. The `cycle` view lists both (M08.04). |
| Deleting a referenced record | An unused cycle is deleted (M41.01) | It no longer appears. A deleted cycle had no postings, so no total changes. |
| Deleting a referenced record | A plot is archived | Its cycles stay in the report under the archived plot, marked "পুরনো". |
| Cancellation or reversal | HV-26-K7Q2-0002 is reversed (what-if) | CC-0005's H falls to 0, its cost per মণ disappears, and the `plot` and `season` totals are recomputed from the sums. A sheet made earlier shows the old `as_of` and is not changed. |
| Concurrency | A sale from LT-0001 posts while the report is being read | One snapshot (FR-M08.04-18), so H, sales and crop left stay consistent. The next read shows the sale. |
| 7 days offline | The farmer makes a sheet on 21/12 with the phone last synced on 14/12 | The sheet shows "শেষ sync ১৪/১২" and the synced figures. MSG-M23.01-05 is shown when the phone holds unsent entries of the cycle. |
| Module disabled mid-flow | `agri.harvest` is switched off | RPT-11 and RPT-12 leave the hub and PG-A22 at the next menu pull, and the APIs return `MODULE_DISABLED`. The cycle's figures stay in RPT-01 through the ledger. |
| Permission removed | A viewer loses `agri.crop_cycle.cycle.export` while the preview is open | Sharing the file already on the phone still works, because it was made locally. The next web export or summary-sheet call returns `FORBIDDEN`, and the menu item leaves at the next pull. |
| Closed period | A cycle completed in a locked period | Its figures change only through entries posted later, such as sales from its lots, which count on their own dates (BR-POST-08). |
| Mixed digits | Crop year typed "২০২৬" in the web filter | Normalized to 2026 (BR-TXT-03). |
| Very large values | 300 cycles over 5 crop years | Grouping by `crop_year` pages by crop. An export over 5,000 rows is refused (MSG-M23.06-04). |
| Rendering | A Bangla joined letter (for example "ক্ষ") breaks on a phone model | The sheet is an image made by the phone's text engine (FR-M12.04-02). The OI-113 spike covers the phones of the pilot. |

**10. API**

```
GET /businesses/{b}/crop-results?filter[crop_year]=2026&filter[season]=kharif2&group_by=plot&limit=25
                                                    agri.crop_cycle.cycle.view (money: + core.ledger.ledger.view)
← 200 { "group_by": "plot", "as_of": "2026-12-09T18:40:00+06:00",
        "items": [
          { "asset_id": "…pl1", "name": "উত্তরের জমি", "cycles": 1, "area_dec": "33.0000",
            "crops": [ { "crop_item_id": "…c01", "name": "ধান", "qty_base": "2500.000", "yield_per_area_unit_base": "2500.000",
                         "per_crop_unit": "609.60" } ],
            "production_cost": "38100.00", "sales": "30000.00", "profit": "14760.00", "final": false },
          { "asset_id": "…pl3", "name": "নদীর ধারের জমি", "cycles": 1, "area_dec": "40.0000",
            "crops": [ { "crop_item_id": "…c01", "name": "ধান", "qty_base": "1200.000", "yield_per_area_unit_base": "990.000",
                         "per_crop_unit": "520.00" } ],
            "production_cost": "15600.00", "sales": "0.00", "profit": "-7800.00", "final": false } ],
        "totals": { "area_dec": "73.0000", "production_cost": "53700.00", "profit": "6960.00",
                    "crops": [ { "crop_item_id": "…c01", "qty_base": "3700.000", "yield_per_area_unit_base": "1672.603", "per_crop_unit": "580.54" } ],
                    "not_in_any_cycle": "0.00" },
        "area_unit": "bigha", "area_factor": "33.000000", "next_cursor": null }
GET /businesses/{b}/crop-results?group_by=crop_year&filter[crop_year][]=2025&filter[crop_year][]=2026&filter[season]=kharif2
← 200 { "years": ["2025", "2026"], "items": [ { "crop_item_id": "…c01", "name": "ধান",
          "by_year": { "2025": null, "2026": { "area_dec": "73.0000", "qty_base": "3700.000", "per_crop_unit": "580.54", "profit": "6960.00" } } } ] }
POST /businesses/{b}/crop-results/export                 agri.crop_cycle.cycle.export (online)
→ { "filter": { "crop_year": "2026", "season": "kharif2" }, "group_by": "crop", "format": "xlsx", "language": "bn" }
← 200 { "url": "https://…/exports/…/crop-results-2026-kharif2.xlsx", "expires_at": "…", "rows": 1, "sheets": 3 }
POST /businesses/{b}/operations/{id}/summary-sheet       agri.crop_cycle.cycle.view + agri.crop_cycle.cycle.export (web; online)
→ { "format": "pdf", "language": "bn", "show_money": true, "show_cost_lines": true }
← 200 { "url": "https://…/exports/…/CC-26-K7Q2-0003-summary.pdf", "expires_at": "…", "as_of": "2026-12-09T18:40:00+06:00" }
Errors: VALIDATION_FAILED (unknown crop year or season, more than 5 years, group_by, too_many_rows, show_money without
        core.ledger.ledger.view), FORBIDDEN, NOT_FOUND, MODULE_DISABLED, RATE_LIMITED
```

The phone makes RPT-12 from `GET …/operations/{id}/summary` (M08.04) or from its local data, with no call of its own. No sync entity is added.

**11. Audit events:**

- `agri.harvest.crop_results.exported` (filters, format, rows; no amounts);
- `agri.harvest.cycle_summary.downloaded` (cycle, format, language, `show_money`; web only, as `core.sales.memo.downloaded` of M12.04).

A sheet made and shared on the phone is not audited, as with memos.

**12. AI:** No. A later yield insight (R2) would read this report through the registry.

**13. Acceptance criteria**

AC-M23.01-01. Given the storyline state of 09/12/2026, when the owner opens PG-A56 for crop year 2026, season খরিফ-২, `group_by=plot`, then:

- PL-001 shows 2,500.000 kg, ৳609.60 per মণ and ৳14,760.00;
- PL-003 shows 1,200.000 kg, ৳520.00 per মণ and −৳7,800.00;
- the total shows 73.0000 শতাংশ, 3,700.000 kg, 1,672.603 kg per বিঘা, ৳580.54 per মণ and ৳6,960.00, all marked চলমান.

AC-M23.01-02. Given the same state, when CC-0003's profit on the report is compared with RPT-01 for `operation_id` CC-26-K7Q2-0003 and `period=life`, then both show ৳14,760.00.

AC-M23.01-03 (negative). Given a data entry member, when the member opens PG-A56, then:

- the rows have quantities but no `production_cost`, `per_crop_unit`, `sales` or `profit` keys;
- there is no export button;
- `POST …/crop-results/export` returns `FORBIDDEN`.

AC-M23.01-04. Given the what-if of BR-M23.01-03, when PL-001 is shown by plot for all seasons, then:

- its area is 66.0000 শতাংশ with MSG-M23.01-03;
- H shows MSG-M23.01-02;
- C is ৳47,100.00, with sub-rows ধান at ৳609.60 and সরিষা at ৳1,200.00 per মণ.

AC-M23.01-05 (offline). Given রহিম's phone without internet, when রহিম makes the summary sheet of CC-26-K7Q2-0003 as a picture, then the sheet of BR-M23.01-04 is made within 2 s on the reference phone, and the Android share sheet opens.

AC-M23.01-06 (negative). Given a viewer without `core.ledger.ledger.view` who holds the export key, when the viewer calls `POST …/summary-sheet` with `show_money: true`, then `VALIDATION_FAILED` is returned, and with `show_money: false` the sheet has no amounts.

AC-M23.01-07. Given the export of crop year 2026, season খরিফ-২, `group_by=crop`, as XLSX, when the file is opened, then:

- it has the sheets "সারাংশ", "খরচের খাত" and "হিসাবের নিয়ম";
- the row ধান holds the numbers 73, 3700, 53700, 580.54 and 6960 as numeric cells;
- the audit event `agri.harvest.crop_results.exported` is written.

---

### M23.02 · Stock, sales, expense and dues reports

**M23.02 · Stock, sales, expense and dues reports, and export of the trial balance and account statements · MS4 · Core · M23 (`core.report`) · depends on M23.06, M13.06, M13.04, M13.01, M13.07, M12.01, M12.03, M09.01, M09.03, M09.04, M13.12, M25.05 · tables `vouchers`, `voucher_lines`, `ledger_entries`, `ledger_lines`, `accounts`, `stock_movements`, `stock_balances`, `cost_adjustments`, `item_costs`, `items`, `lots`, `stock_locations`, `parties`, `operations`, `assets` (all read); `audit_logs` (exports) · no entity type**

**1. Description and user story**

This feature gives the farmer three lists that the earlier features do not:

- the sales report (RPT-08): what was sold, to whom, at what price, what it cost and what was left;
- the expense report (RPT-09): where the money went, by heading, crop, plot, machine, party or month;
- the stock report (RPT-10): what is in stock on a date, its quantity and value, by item, store, lot or category, and how each item moved in a period.

Together with the dues list of M13.04 (RPT-04, unchanged), they make the four tabs of PG-A57 (মজুদ, বিক্রি, খরচ, বাকি) and the matching tabs of PG-W19.

The feature also adds the export that Part 2b promised for the trial balance (RPT-06) and the account statement (RPT-07) of M13.01, under the new key `core.ledger.ledger.export`.

None of the reports has a formula of its own:

| Report | Reads |
|---|---|
| Sales | The posted sale and sale-return vouchers (M12.01, M12.03) and their ledger lines (rule `sale.v1`) |
| Expense | ProfitService's expense side (FR-M13.06-01) |
| Stock | The stock movements and cost adjustments of M13.07, which add up to the stock accounts |

Each report reconciles with the ledger to the paisa (BR-M23.06-05), and Part 6 §11 tests it.

As a farmer, I want to see every sale of this month with its price and what the paddy cost me, so that I know whether I sold too cheap. Example (storyline): from 01/12 to 21/12/2026 রহিম sold for ৳17,900.00 net. The crop sold had cost ৳9,144.00, so the margin was ৳8,756.00 (BR-M23.02-05).

As a farmer, I want to see where my money went this month by heading, so that I can cut what is not needed. Example (storyline): running costs of ৳7,387.00, of which wages ৳2,350.00 are the largest (BR-M23.02-06).

As a manager, I want to know how much paddy is in the house and what it is worth, so that I can decide how much to sell at the হাট. Example (storyline, 21/12/2026): ব্রি ধান ৪৯ 980 kg worth ৳14,935.20, of which LT-26-K7Q2-0001 holds 200 kg (BR-M23.02-07).

As an owner, I want to send the trial balance and the bKash statement to my accountant as Excel, so that the accountant can check the books.

**2. Input fields** (report filters; nothing is stored)

Common to the three reports: `period`, `from` and `to` as BR-M23.06-04 rule 1; default `this_month`.

Sales report (RPT-08):

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `group_by` | একসাথে দেখুন / Group by | select: ভাউচার, পণ্য, ক্রেতা, ফসলের চক্র, দিন, মাস | Y | `voucher`, `item`, `party`, `operation`, `day`, `month` | `voucher` | — | Request only | Y |
| `filter[party_id]` | ক্রেতা / Buyer | picker | N | A party of the business, or `none` (নগদ ক্রেতা) | All | — | Request only | Y |
| `filter[item_id]` | পণ্য / Item | picker | N | An item of the business | All | — | Request only | Y |
| `filter[item_type]` | পণ্যের ধরন / Item type | select | N | `crop`, `crop_variety`, `input`, `goods`, `service` | All | — | Request only | Y |
| `filter[operation_id]` | ফসলের চক্র / Crop cycle | picker | N | A crop cycle of the business | All | — | Request only | Y |
| `filter[settlement]` | টাকা / Payment | select: সব, পুরো টাকা পেয়েছি, বাকি আছে, দাদন থেকে কাটা | N | `all`, `paid`, `due`, `set_off` | `all` | — | Request only | Y |
| `include_returns` | ফেরত সহ / With returns | toggle | N | JSON `true` or `false` only [PROPOSED] | On | — | Request only | Y |
| `hide_reversed` | বাতিল লুকান / Hide reversed | toggle | N | JSON `true` or `false` only [PROPOSED] | Off | — | Request only | Y |

Expense report (RPT-09):

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `scope` | কোন খরচ / Which costs | select: সব খরচ (লাভ-ক্ষতির মতো) / All costs (as in profit and loss), শুধু চাষ ও চালানোর খরচ / Running costs only | Y | `all` or `running` (BR-M23.02-03) | `running` | — | Request only | Y |
| `group_by` | একসাথে দেখুন / Group by | select: খাত, ফসলের চক্র, জমি বা যন্ত্র, পক্ষ, মাস, ভাউচার | Y | `account`, `operation`, `asset`, `party`, `month`, `voucher` | `account` | — | Request only | Y |
| `filter[account_ids]` | খাত / Headings | multi-select | N | Expense accounts of the business | All | — | Request only | Y |
| `filter[operation_id]` | ফসলের চক্র / Crop cycle | picker | N | An operation of the business, or `none` | All | — | Request only | Y |
| `filter[asset_id]` | জমি, যন্ত্র বা গুদাম / Plot, machine or store | picker | N | An asset of the business, or `none` | All | — | Request only | Y |
| `filter[party_id]` | পক্ষ / Party | picker | N | A party, or `none` | All | — | Request only | Y |

Stock report (RPT-10):

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `view` | দেখার ধরন / View | select: কত আছে, কীভাবে এলো-গেলো | Y | `balance` or `movement` | `balance` | — | Request only | Y (`balance` as of today) |
| `as_of` | যে দিনের হিসাব / As of | date | Y for `balance` | Not after today; not before the business's first entry | Today | — | Request only | Today only; an earlier date needs internet |
| `group_by` | একসাথে দেখুন / Group by | select: পণ্য, গুদাম, লট, শ্রেণি | Y | `item`, `store`, `lot`, `category` | `item` | — | Request only | Y |
| `filter[store_id]` | গুদাম / Store | picker | N | A stock location of the business | All | — | Request only | Y |
| `filter[item_type]` | পণ্যের ধরন / Item type | select | N | `crop`, `crop_variety`, `input`, `goods` | All | — | Request only | Y |
| `filter[item_id]` | পণ্য / Item | picker | Y for `movement` when more than 50 items move | An item of the business | All | — | Request only | Y |
| `filter[low]` | শুধু কম মজুদ / Low only | toggle | N | M09.04 rule | Off | — | Request only | Y |
| `include_zero` | শূন্য মজুদও দেখান / Show zero stock | toggle | N | JSON `true` or `false` only [PROPOSED] | Off | — | Request only | Y |

Export (all three, and RPT-06 and RPT-07): `format` and `language` (FR-M23.06-09).

**3. Workflow and functional requirements**

1. The user opens PG-A57 from the রিপোর্ট tab, or from a registry entry (M23.06). The tabs shown are those the user may see. A tab whose entry is not visible is left out, and a tab whose module is off is left out with it.
2. Each tab shows its filter bar and three to four summary figures. Below them is the list in the chosen grouping, with the total row at the top and the period and "শেষ sync" or `as_of`.
3. A row opens what lies under it:

   | Row | Opens |
   |---|---|
   | A voucher | The voucher (PG-A47) |
   | A group | The same report filtered to that group |
   | An item | Its movement view |
   | A lot | The lot detail (PG-A34) |
   | An account | The account statement (RPT-07) |

4. "প্রিন্ট / শেয়ার" (app) or "Excel / PDF / CSV" (web) exports the list as filtered (FR-M23.06-09). The app opens the file in the preview (PG-A73).
5. On the accounts screen of M13.01, the trial balance and an account statement get an "Excel / PDF" button for holders of `core.ledger.ledger.export`.

FR-M23.02-01. The sales report shall take every posted `sale` and, when `include_returns` is on, every posted `sale_return` voucher whose posting entry has its `entry_date` in the period (BR-M23.06-04 rule 2). A reversed voucher shall show as its original row on its date and its reversal row, with every amount negated, on the reversal's date. `hide_reversed` hides both rows of a pair whose original and reversal both fall in the period.

FR-M23.02-02. For each voucher row the sales report shall show the columns of BR-M23.02-01. Amounts shall be taken from the voucher (`subtotal`, `discount_total`, `total`, payment lines and set-off lines, M12.01) and from its ledger entry (5010 for cost of goods sold, charge lines). They are never recomputed from rates.

FR-M23.02-03. The grouped views shall add up the voucher rows, or the item lines for `group_by=item` and `operation`:

| Grouping | What each row adds up | Row label |
|---|---|---|
| `item` | The item lines | Item name; quantity in the base unit, with the sale unit in brackets when all lines used the same unit |
| `party` | The voucher rows | Party name, or "নগদ ক্রেতা" (MSG-M12.01-13) |
| `operation` | The item lines, by the `operation_id` carried by their income line (FR-M12.01-08) | Cycle; "কোনো চক্র নয়" for lines without a cycle |
| `day`, `month` | The voucher rows, by `entry_date` | The day or the month |

FR-M23.02-04. Cost of goods sold, margin and the margin after selling charges shall be shown only to holders of `core.ledger.ledger.view` (FR-M23.06-07).

FR-M23.02-05. The sales report shall reconcile by BR-M23.02-02.

- Net sales come from voucher rows.
- The ledger check is computed from the lines on 4010, 4020 and 4900 whose entry's source is a `sale` or `sale_return` voucher.
- A line on these accounts from any other source shall be listed under the totals as "অন্য এন্ট্রি" with its amount, so that the report and RPT-01 still agree.

FR-M23.02-06. The expense report shall read the expense side of ProfitService (FR-M13.06-01) for the period:

| Scope | Accounts | Total |
|---|---|---|
| `all` | Every account of type `expense`, in the five sections of FR-M13.06-05 | The expense of RPT-01 |
| `running` | The section "চাষ ও চালানোর খরচ" only | The total of that section in RPT-01 |

The grouped rows add up to the total. Lines without the grouping's dimension go to the row "চক্র ছাড়া", "জমি বা যন্ত্র ছাড়া" or "পক্ষ ছাড়া".

FR-M23.02-07. The expense report's party is the `party_id` of the expense line, else the party of the line's voucher. `group_by=voucher` lists each voucher with its date, number, party, headings and amount. A voucher's lines on several headings make one row with the headings joined.

FR-M23.02-08. The stock report's `balance` view shall give, for each item with stock on `as_of` (or with zero stock when `include_zero` is on):

- the quantity: Σ `qty_base` of its stock movements up to the end of `as_of`, in the item's base unit;
- the average cost on that date from `item_costs` history (M13.07);
- the value: Σ `total_cost` of its movements plus Σ `amount` of its `cost_adjustments` up to that date;
- the low-stock mark of M09.04 for today.

Stock in expired lots is shown on its own row with "মেয়াদ শেষ" and counts in the value, because it is still in the stock account until it is written off (M09.03).

FR-M23.02-09. With `group_by=store` or `lot`, each store or lot row shall show its quantity and a value of round₂(qty × the item's average). The item's value shall be the sum of its rows plus a line "পয়সার হিসাবের পার্থক্য" for any rounding difference, so that the totals stay equal to the ledger (BR-M23.02-04). With `group_by=category`, rows add up the items of each category of M04.04, then the stock account.

FR-M23.02-10. The stock report's `movement` view shall give, for each item in the filter and the period:

- the opening quantity and value;
- one line per movement type (purchase in, harvest in, sale out, use, own use, seed kept, landlord share, damage, count difference, transfer in and out between stores, return, true-up), with quantity and value;
- the closing quantity and value.

A transfer between two stores of the business nets to zero for the item when no store filter is set. With `filter[item_id]`, every movement is listed with its date, voucher and lot.

FR-M23.02-11. The trial balance (RPT-06) and an account statement (RPT-07) shall be exportable through `POST /businesses/{b}/ledger/trial-balance/export` and `POST /businesses/{b}/accounts/{id}/statement/export`. Both take the filters of their `GET` (M13.01), need `core.ledger.ledger.export` and follow FR-M23.06-09 and FR-M23.06-10.

- The trial balance file shows "মিলেছে" or "মেলেনি" with the two totals (FR-M13.01-05).
- The statement file shows the opening balance, each line with its running balance, the closing balance, and the late-posted mark of M13.01.

FR-M23.02-12. The dues tab of PG-A57 shall be RPT-04 exactly as M13.04 specifies it: the same API, filters, ageing, permissions and export. This feature adds only the tab.

FR-M23.02-13. Offline, the three reports shall be computed on the phone (BR-M23.06-04 rule 7):

| Report | Computed from |
|---|---|
| Sales | The synced vouchers and ledger entries |
| Expense | The pulled ledger entries (holders of `core.ledger.ledger.view`, 400 days) |
| Stock, `balance` as of today | `stock_balance` rows and `item_costs` |

A stock date in the past, or a period outside the phone's data, needs internet (`core.common.internet_required`). Exports are online only.

FR-M23.02-14. Every list shall page by `limit` and `cursor` with totals over the whole filter (BR-M23.06-04 rule 5). The first page shall arrive within 2 s at p95 for a business with 5,000 vouchers and 2,000 stock movements in the period [PROPOSED].

**4. Business rules**

BR-M23.02-01. Sales report columns (per voucher row). A sale return row has the same columns with negative amounts.

| Column | BN | Formula |
|---|---|---|
| Date, number, buyer | তারিখ, নম্বর, ক্রেতা | Ledger `entry_date`; voucher number; party or "নগদ ক্রেতা" |
| Goods | কী বিক্রি | Item names and quantities, for example "ব্রি ধান ৪৯ ২০০ কেজি (৫ মণ)" |
| Gross | দাম | `subtotal` = Σ round₂(qty × rate) |
| Discount | ছাড় | `discount_total` |
| Net sales | বিক্রি (ছাড়ের পরে) | `total` = subtotal − discount_total = the credit on 4010 and 4020 of the entry |
| Received now | নগদে বা ব্যাংকে পেলাম | Σ payment lines on payment accounts |
| Set off | দাদন থেকে কাটা | Σ set-off lines on 2110 (M13.05) |
| Due at sale | বাকি রইল | `due_total` = total − received now − set off |
| Still due today | এখনো বাকি | The open amount of this voucher's item in M13.04 today (BR-M13.04-02); blank for a cash sale |
| Cost of goods sold | বিক্রি করা মালের খরচ | Σ (debit − credit) on 5010 of the entry (money permission) |
| Margin | লাভ (খরচ বাদে) | Net sales − cost of goods sold (money permission) |
| Selling charges | বিক্রির খরচ | Σ charge lines (FR-M12.01-11), outside net sales; they are expenses of RPT-09 |
| Margin after charges | বিক্রির খরচ বাদে লাভ | Margin − selling charges (money permission) |

BR-M23.02-02. Sales reconciliation for any period:

- net sales = Σ (credit − debit) on 4010 and 4020 from `sale` entries − Σ (debit − credit) on 4900 from `sale_return` entries, each with their reversals;
- cost of goods sold = Σ (debit − credit) on 5010 from the same entries;
- the voucher totals "received now + set off + due at sale" = net sales.

BR-M23.02-03. Expense report scopes. `running` gives the farmer's usual meaning of খরচ, the money spent on running the farm. `all` also contains:

- cost of goods sold;
- cost moved to stock (a minus amount);
- landlord share, spoilage, donations and count differences.

`all` is what RPT-01 subtracts from income. The report heading names the scope, so the two are never mistaken for each other.

BR-M23.02-04. Stock reconciliation. On any date:

| Stock account | Must equal the value of the items of type |
|---|---|
| 1200 | `input` |
| 1210 | `crop` and `crop_variety` |
| 1220 | `goods` |

M13.07 keeps this true (NTF-10 when not). The report checks it and shows MSG-M23.02-08 when it does not hold.

BR-M23.02-05. Sales report example (storyline, 01/12–21/12/2026, `group_by=voucher`, owner):

| Date | Number | Buyer | Goods | Gross | Discount | Net | Received now | Set off | Due at sale | Still due 21/12 | Cost | Margin | Charges |
|---|---|---|---|---|---|---|---|---|---|---|---|---|---|
| 09/12 | SL-26-K7Q2-0042 | করিম মিয়া | ব্রি ধান ৪৯ 200 kg (5 মণ × ৳1,200.00) | 6,000.00 | 0.00 | 6,000.00 | 4,000.00 | 0.00 | 2,000.00 | 500.00 | 3,048.00 | 2,952.00 | 0.00 |
| 12/12 | SL-26-K7Q2-0043 | মতিন | খড় 500 kg × ৳4.00 | 2,000.00 | 100.00 | 1,900.00 | 1,900.00 | 0.00 | 0.00 | — | 0.00 | 1,900.00 | 150.00 |
| 16/12 | SL-26-K7Q2-0044 | বশির | ব্রি ধান ৪৯ 400 kg (10 মণ × ৳1,000.00) | 10,000.00 | 0.00 | 10,000.00 | 0.00 | 10,000.00 | 0.00 | — | 6,096.00 | 3,904.00 | 0.00 |
| **Total (3)** | | | | **18,000.00** | **100.00** | **17,900.00** | **5,900.00** | **10,000.00** | **2,000.00** | **500.00** | **9,144.00** | **8,756.00** | **150.00** |

Arithmetic:

- Cost: 200 × 15.2400 = ৳3,048.00 and 400 × 15.2400 = ৳6,096.00. খড় has a cost of ৳0.00 (LT-26-K7Q2-0005).
- Received now + set off + due at sale = 5,900.00 + 10,000.00 + 2,000.00 = 17,900.00 = net.
- Margin after charges = 8,756.00 − 150.00 = ৳8,606.00.
- Still due: CL-26-K7Q2-0015 (14/12, ৳1,500.00) left ৳500.00 of SL-0042 open (BR-M13.04-04).

Reconciliation (BR-M23.02-02):

- Cr 4010 = 6,000.00 + 1,900.00 + 10,000.00 = ৳17,900.00 = net sales. There is no 4020 or 4900 line in the period and no "অন্য এন্ট্রি".
- Dr 5010 = 3,048.00 + 6,096.00 = ৳9,144.00, the same as the 5010 line of RPT-01 in BR-M23.03-03.

The same period by item:

| Item | Quantity | Net | Cost | Margin |
|---|---|---|---|---|
| ব্রি ধান ৪৯ | 600 kg (15 মণ) | 16,000.00 | 9,144.00 | 6,856.00 |
| খড় | 500 kg | 1,900.00 | 0.00 | 1,900.00 |
| **Total** | | **17,900.00** | **9,144.00** | **8,756.00** |

By crop cycle, all three item lines come from lots of CC-26-K7Q2-0003 (LT-0001 and LT-0005), so there is one row: CC-26-K7Q2-0003 with ৳17,900.00 net, ৳9,144.00 cost and ৳8,756.00 margin.

BR-M23.02-06. Expense report example (storyline, 01/12–21/12/2026, `scope=running`, `group_by=account`):

| Account | Amount | Lines |
|---|---|---|
| 5100 বীজ ও চারা | 300.00 | Seedbed of CC-26-K7Q2-0012, 20/12 |
| 5110 সার | 550.00 | IU-26-K7Q2-0001, 15/12 |
| 5130 সেচ | 1,800.00 | EX-26-SRV0-0003, 09/12; EX-26-K7Q2-0003 ৳1,500.00 and its reversal (both 09/12) are shown as two rows that cancel |
| 5140 মজুরি | 2,350.00 | 250.00 (12/12) + 1,200.00 (15/12) + 600.00 (16/12) + 300.00 (17/12) |
| 5180 জ্বালানি | 550.00 | EX-26-K7Q2-0004, 12/12 |
| 5190 মেরামত | 1,200.00 | EX-26-K7Q2-0005, 18/12 |
| 5200 পরিবহন | 300.00 | SL-26-K7Q2-0043 van 150.00 (12/12) + EX-26-K7Q2-0005 150.00 (18/12) |
| 5210 ঋণের খরচ ও সুদ | 300.00 | Fee of LR-26-K7Q2-0001, 10/12 |
| 5220 ব্যাংক ও মোবাইল চার্জ | 37.00 | Charge of TR-26-K7Q2-0001, 10/12 |
| **Total** | **7,387.00** | 300 + 550 + 1,800 + 2,350 + 550 + 1,200 + 300 + 300 + 37 |

With `scope=all` the report adds three blocks:

- বিক্রি করা মালের খরচ ৳9,144.00;
- মজুদে যাওয়া খরচ −৳408.00;
- ভাগ, ক্ষতি ও মেলানো ৳10,500.00 (5175 ৳7,800.00, 5230 ৳2,400.00, 5910 ৳300.00).

Total = 7,387.00 + 9,144.00 − 408.00 + 10,500.00 = ৳26,623.00 = the expense of RPT-01 for the period (BR-M23.03-03).

Filtered to CC-26-K7Q2-0012, or to PL-004, the report has one line: 5100 ৳300.00.

BR-M23.02-07. Stock report example (storyline, as of 21/12/2026, `view=balance`, `group_by=item`, owner):

| Item | Type | Quantity | Average | Value | Note |
|---|---|---|---|---|---|
| ব্রি ধান ৪৯ | crop_variety | 980.000 kg | 15.2400 | 14,935.20 | LT-0001 200 kg; LT-SRV0-0001 120 kg; LT-0004 660 kg |
| বিনা ধান ৭ | crop_variety | 600.000 kg | 13.0000 | 7,800.00 | LT-0002 |
| ব্রি ধান ২৮ | crop_variety | 700.000 kg | 30.0000 | 21,000.00 | "লট ছাড়া" |
| খড় | crop | 1,900.000 kg | 0.0000 | 0.00 | LT-0005 1,000 kg; LT-0003 900 kg |
| **1210 ফসল মজুদ** | | | | **43,735.20** | |
| ব্রি ধান ৪৯ (বীজ) | input | 40.000 kg | 15.2400 | 609.60 | |
| ইউরিয়া | input | 180.000 kg | 27.5000 | 4,950.00 | Level 100 kg, not low |
| ম্যালাথিয়ন | input | 1.500 L | 500.0000 | 750.00 | Lot MX-2611 |
| এমওপি | input | 50.000 kg | 20.4858 | 1,024.29 | PU-26-K7Q2-0002 with its van share |
| জিপসাম | input | 20.000 kg | 20.4855 | 409.71 | PU-26-K7Q2-0002 with its van share |
| **1200 উপকরণ মজুদ** | | | | **7,743.60** | |
| **Total stock** | | | | **51,478.80** | 1220: ৳0.00 |

The averages of এমওপি and জিপসাম are their `item_costs` values as M11.01 set them (BR-M11.01-04): 1,024.29 ÷ 50 = 20.4858 and 409.71 ÷ 20 = 20.4855. The values agree: round₂(50 × 20.4858) = 1,024.29 and round₂(20 × 20.4855) = 409.71.

ব্রি ধান ৪৯ by lot, at round₂(qty × 15.2400):

- LT-0001: 200 → 3,048.00;
- LT-SRV0-0001: 120 → 1,828.80;
- LT-0004: 660 → 10,058.40.

The sum is ৳14,935.20, so no rounding line is needed.

Reconciliation to the ledger (BR-M23.02-04):

| Account | Side | Amounts | Total |
|---|---|---|---|
| 1210 | Debit | 24,000.00 (opening ধান ২৮, 01/12) + 37,908.00 (CC-0003 moved to stock: 24,000.00 + 13,500.00 + 408.00) + 15,600.00 (বিনা ধান ৭, CC-0005) | 77,508.00 |
| 1210 | Credit | 12,000.00 (cost of the November sales of CC-0003) + 3,048.00 + 7,800.00 + 2,400.00 + 300.00 + 609.60 + 1,219.20 + 6,096.00 + 300.00 | 33,772.80 |
| 1210 | Balance | 77,508.00 − 33,772.80 | 43,735.20 |
| 1200 | Balance | 2,700.00 + 3,800.00 − 250.00 + 609.60 + 1,434.00 − 550.00 | 7,743.60 |

The ৳13,500.00 of CC-0003 is the harvest that stands, HV-26-SRV0-0001. HV-26-K7Q2-0003 (debit ৳13,500.00) and its reversal (credit ৳13,500.00) cancel and are left out of both sides (BR-M08.01-07), so the gross debit and credit of 1210 in RPT-06 are each ৳13,500.00 higher; the balance is the same. Both balances equal the report.

BR-M23.02-08. Movement example (storyline, ব্রি ধান ৪৯, 01/12–21/12/2026, `view=movement`, `filter[item_id]`):

| Date | Movement | Voucher | Lot | Quantity | Value | Balance kg | Balance ৳ |
|---|---|---|---|---|---|---|---|
| 01/12 | Opening | — | — | | | 1,700.000 | 25,500.00 |
| 05/12 | True-up at completion of CC-0003 | cost adjustment | — | 0.000 | +408.00 | 1,700.000 | 25,908.00 |
| 09/12 | Sale | SL-26-K7Q2-0042 | LT-0001 | −200.000 | −3,048.00 | 1,500.000 | 22,860.00 |
| 10/12 | Seed kept | OU-26-K7Q2-0002 | LT-0004 | −40.000 | −609.60 | 1,460.000 | 22,250.40 |
| 12/12 | Lot split (no change) | — | LT-0004 → LT-SRV0-0001 | 0.000 | 0.00 | 1,460.000 | 22,250.40 |
| 14/12 | Own use | OU-26-K7Q2-0003 | LT-SRV0-0001 | −80.000 | −1,219.20 | 1,380.000 | 21,031.20 |
| 16/12 | Sale | SL-26-K7Q2-0044 | LT-0001 | −400.000 | −6,096.00 | 980.000 | 14,935.20 |
| 21/12 | Closing | | | | | 980.000 | 14,935.20 |

In: +408.00. Out: 720.000 kg and ৳10,972.80 (3,048.00 + 609.60 + 1,219.20 + 6,096.00). Closing: 25,500.00 + 408.00 − 10,972.80 = ৳14,935.20.

BR-M23.02-09. Account statement export (storyline, RPT-07, 1030 বিকাশ, 01/12–21/12/2026, XLSX):

| Date | Voucher | Description | Debit | Credit | Balance |
|---|---|---|---|---|---|
| | | Opening | | | 5,000.00 |
| 10/12 | TR-26-K7Q2-0001 | নগদে পাঠানো ৳2,000.00, খরচ ৳37.00 | | 2,037.00 | 2,963.00 |
| 14/12 | CL-26-K7Q2-0015 | করিম মিয়া থেকে পাওয়া | 1,500.00 | | 4,463.00 |
| 18/12 | EX-26-K7Q2-0005 | মেরামত ও পরিবহন, MC-001 | | 1,350.00 | 3,113.00 |
| 18/12 | WP-26-K7Q2-0004 | জলিলকে মজুরি | | 1,500.00 | 1,613.00 |
| 20/12 | SP-26-K7Q2-0001 | জামালকে দেওয়া | | 1,550.00 | 63.00 |
| | | **Totals and closing** | **1,500.00** | **6,437.00** | **63.00** |

Check: 5,000.00 + 1,500.00 − 6,437.00 = ৳63.00. This is the 1030 balance of the dashboard (BR-M23.03-03). The transfer shows as one line because lines of the same account and dimensions in one entry are summed (FR-M13.11-05).

**5. Ledger and stock effect:** None. All five outputs read; nothing is posted or moved.

**6. Status flow:** No status of its own.

**7. Permissions**

| Key | Label (BN / EN) | Owner | Manager | Data entry | Viewer |
|---|---|---|---|---|---|
| `core.report.sales.view` | বিক্রির রিপোর্ট দেখা / View the sales report | ✓ | ✓ | — | ✓ |
| `core.report.sales.export` | বিক্রির রিপোর্ট প্রিন্ট ও export / Print and export the sales report | ✓ | ✓ | — | ✓ |
| `core.report.expense.view` | খরচের রিপোর্ট দেখা / View the expense report | ✓ | ✓ | — | ✓ |
| `core.report.expense.export` | খরচের রিপোর্ট প্রিন্ট ও export / Print and export the expense report | ✓ | ✓ | — | ✓ |
| `core.report.stock.view` | মজুদের রিপোর্ট দেখা / View the stock report | ✓ | ✓ | — | ✓ |
| `core.report.stock.export` | মজুদের রিপোর্ট প্রিন্ট ও export / Print and export the stock report | ✓ | ✓ | — | ✓ |
| `core.ledger.ledger.export` (declared by `core.ledger`) | রেওয়ামিল ও খতিয়ান প্রিন্ট ও export / Print and export the trial balance and account statements | ✓ | ✓ | — | ✓ |

Money columns also need `core.ledger.ledger.view` (Part 2b). For businesses that already have the modules on when MS4 is released, the new keys go to the Owner role only until the owner ticks them for other roles (Part 2b M31.01 step 5, AC-M02.03-04); new businesses get `default_roles`, which are the roles above. These roles follow the §2.3 row "Profit and loss, all reports, dashboard".

**8. Messages**

| ID | Key | Bangla | English |
|---|---|---|---|
| MSG-M23.02-01 | `core.report.sales.empty` | এই সময়ে কোনো বিক্রি নেই | No sales in this period |
| MSG-M23.02-02 | `core.report.expense.empty` | এই সময়ে কোনো খরচ নেই | No expenses in this period |
| MSG-M23.02-03 | `core.report.stock.empty` | এই দিনে কোনো মজুদ নেই | No stock on this date |
| MSG-M23.02-04 | `core.report.sales.other_entries` | বিক্রির খাতে অন্য এন্ট্রি: ৳{amount} | Other entries on sales accounts: ৳{amount} |
| MSG-M23.02-05 | `core.report.expense.scope_running` | শুধু চাষ ও চালানোর খরচ; লাভ-ক্ষতির পুরো খরচ দেখতে "সব খরচ" বাছুন | Running costs only; choose "All costs" for the full expense of profit and loss |
| MSG-M23.02-06 | `core.report.stock.rounding_line` | পয়সার হিসাবের পার্থক্য | Rounding difference |
| MSG-M23.02-07 | `core.report.stock.past_needs_internet` | আগের দিনের মজুদ দেখতে internet লাগবে | Stock on an earlier date needs internet |
| MSG-M23.02-08 | `core.report.stock.mismatch` | মজুদের দাম খাতার সাথে মেলেনি; আমরা দেখছি | Stock value does not match the books; we are checking |
| MSG-M23.02-09 | `core.report.no_cycle` | চক্র ছাড়া | No crop cycle |
| MSG-M23.02-10 | `core.report.no_asset` | জমি বা যন্ত্র ছাড়া | No plot or machine |
| MSG-M23.02-11 | `core.report.no_party` | পক্ষ ছাড়া | No party |
| MSG-M23.02-12 | `core.report.stock.expired_row` | মেয়াদ শেষ | Expired |
| MSG-M23.02-13 | `core.report.stock.pick_item` | ৫০টির বেশি পণ্য নড়াচড়া করেছে; একটি পণ্য বাছুন | More than 50 items moved; choose one item |

Also used: MSG-M12.01-13 (নগদ ক্রেতা), MSG-M13.06-04, MSG-M13.06-05, MSG-M13.06-17, MSG-M23.06-04, MSG-M23.06-08, `core.common.internet_required`.

**9. Edge cases**

| Category | Case | Expected behaviour |
|---|---|---|
| Empty data | A business with no sale in the period | Totals ৳0.00 and MSG-M23.02-01. Export gives a file with the header and "০টি সারি". |
| Duplicates | The same paddy sale is entered on two phones | Both rows show until one is reversed (FR-M23.02-01). The report does not hide suspected duplicates; the warning belongs to M13.12. |
| Deleting a referenced record | A buyer is merged into another party (M10.01) | Earlier sales show under the voucher's stored party, now the kept party. The merge line is not a sale and does not appear. |
| Deleting a referenced record | An item is archived | Its stock and sales rows remain. It appears in the picker only with "পুরনো" (M04.02). |
| Cancellation or reversal | SL-26-K7Q2-0043 reversed on 22/12/2026 (what-if) | The lock date is 30/11/2026, so the reversal is dated 12/12/2026, the sale's own date (BR-POST-04). The report for 01/12–31/12 shows the original (+1,900.00) and the reversal (−1,900.00, cost 0.00, charge −150.00), both on 12/12. Net sales for the month fall to ৳16,000.00. With `hide_reversed`, both rows disappear. The report for 01/12–21/12, read again after the reversal, also shows ৳16,000.00, because the reversal is dated inside it. |
| Concurrency | A sale is posted while the stock report is being read | The response comes from one snapshot, so quantities and values agree with each other. The new sale shows at the next read. |
| 7 days offline | The phone was offline from 14/12 to 21/12 and holds 2 unsent sales | The sales tab shows the synced sales and MSG-M13.06-04 for the 2 unsent ones, which are not added. Stock as of today uses the last synced balances, also without the unsent sales. |
| Module disabled mid-flow | `core.sales` is switched off | The sales tab leaves at the next menu pull and its API returns `MODULE_DISABLED`. The sales stay in RPT-01 and RPT-06 through the ledger. |
| Permission removed | A viewer loses `core.ledger.ledger.view` | The sales report hides cost and margin and the stock report hides average and value (MSG-M23.06-08). The expense report cannot be computed offline (MSG-M13.06-05). Online it still opens, because it needs only `core.report.expense.view`. |
| Closed period | A report for November 2026 after the lock date 30/11/2026 | Always the same figures. A November sale entered late on 10/12 is counted on 10/12 with MSG-M13.06-17. |
| Mixed digits | Searching an item "ধান ৪৯" or "dhan 49" | Digits are normalized before matching (BR-TXT-03). |
| Very large values | A season with 6,000 sales, exported | Refused with MSG-M23.06-04 (5,000 rows). The user narrows to a month or chooses `group_by=day`. |
| Very large values | A quantity of 99,999,999,999.999 kg | Shown in full with Indian grouping. Sums are unbounded `numeric`. |
| Rounding | Three lots of one item at an average of 15.2433 | Lot values are rounded separately, and the rounding line (MSG-M23.02-06) makes the item total equal to the ledger value. |

**10. API**

```
GET /businesses/{b}/reports/sales?period=custom&from=2026-12-01&to=2026-12-21&group_by=voucher&limit=25
                                                                 core.report.sales.view; cost needs core.ledger.ledger.view
← 200 { "period": { "from": "2026-12-01", "to": "2026-12-21" }, "as_of": "2026-12-21T08:00:00+06:00",
        "money_visible": true, "late_entries": 0,
        "items": [
          { "entry_date": "2026-12-09", "voucher_id": "…v42", "number": "SL-26-K7Q2-0042", "voucher_type": "sale",
            "entry_kind": "original", "party": { "id": "…p12", "name": "করিম মিয়া" },
            "goods": "ব্রি ধান ৪৯ ২০০ কেজি (৫ মণ)", "gross": "6000.00", "discount": "0.00", "net": "6000.00",
            "received": "4000.00", "set_off": "0.00", "due_at_sale": "2000.00", "due_now": "500.00",
            "cogs": "3048.00", "margin": "2952.00", "charges": "0.00" }, "…" ],
        "totals": { "count": 3, "gross": "18000.00", "discount": "100.00", "net": "17900.00", "received": "5900.00",
                    "set_off": "10000.00", "due_at_sale": "2000.00", "due_now": "500.00", "cogs": "9144.00",
                    "margin": "8756.00", "charges": "150.00", "margin_after_charges": "8606.00" },
        "other_entries": "0.00", "next_cursor": null }
GET /businesses/{b}/reports/sales?period=custom&from=2026-12-01&to=2026-12-21&group_by=item
← 200 { "items": [ { "item_id": "…i49", "name": "ব্রি ধান ৪৯", "qty_base": "600.000", "unit": "kg",
                     "net": "16000.00", "cogs": "9144.00", "margin": "6856.00" },
                   { "item_id": "…i90", "name": "খড়", "qty_base": "500.000", "unit": "kg",
                     "net": "1900.00", "cogs": "0.00", "margin": "1900.00" } ], "totals": { "net": "17900.00", "…": "…" } }
GET /businesses/{b}/reports/expenses?period=custom&from=2026-12-01&to=2026-12-21&scope=running&group_by=account
                                                                 core.report.expense.view
← 200 { "scope": "running", "items": [ { "code": "5100", "name_bn": "বীজ ও চারা", "amount": "300.00" },
                                       { "code": "5140", "name_bn": "মজুরি", "amount": "2350.00" }, "…" ],
        "total": "7387.00", "as_of": "2026-12-21T08:00:00+06:00", "next_cursor": null }
GET /businesses/{b}/reports/stock?view=balance&as_of=2026-12-21&group_by=item      core.report.stock.view
← 200 { "as_of": "2026-12-21", "money_visible": true,
        "items": [ { "item_id": "…i49", "name": "ব্রি ধান ৪৯", "item_type": "crop_variety", "stock_account": "1210",
                     "qty_base": "980.000", "unit": "kg", "avg_cost": "15.2400", "value": "14935.20", "low": false }, "…" ],
        "accounts": [ { "code": "1200", "value": "7743.60", "ledger_balance": "7743.60", "matched": true },
                      { "code": "1210", "value": "43735.20", "ledger_balance": "43735.20", "matched": true },
                      { "code": "1220", "value": "0.00", "ledger_balance": "0.00", "matched": true } ],
        "total_value": "51478.80", "next_cursor": null }
GET /businesses/{b}/reports/stock?view=movement&from=2026-12-01&to=2026-12-21&filter[item_id]=…i49
← 200 { "item": { "id": "…i49", "name": "ব্রি ধান ৪৯" }, "opening": { "qty": "1700.000", "value": "25500.00" },
        "lines": [ { "date": "2026-12-05", "kind": "harvest_true_up", "qty": "0.000", "value": "408.00" },
                   { "date": "2026-12-09", "kind": "sale_out", "voucher": "SL-26-K7Q2-0042", "lot": "LT-26-K7Q2-0001",
                     "qty": "-200.000", "value": "-3048.00" }, "…" ],
        "closing": { "qty": "980.000", "value": "14935.20" } }
POST /businesses/{b}/reports/sales/export        core.report.sales.export (online)     → { …filters, "format": "xlsx", "language": "bn" }
POST /businesses/{b}/reports/expenses/export     core.report.expense.export (online)
POST /businesses/{b}/reports/stock/export        core.report.stock.export (online)
POST /businesses/{b}/ledger/trial-balance/export core.ledger.ledger.export (online)    → { "as_of": "2026-12-21", "format": "pdf" }
POST /businesses/{b}/accounts/{id}/statement/export   core.ledger.ledger.export (online)
                                                 → { "date_from": "2026-12-01", "date_to": "2026-12-21", "format": "xlsx" }
← 200 { "url": "https://…/exports/…/1030-2026-12-01-2026-12-21.xlsx", "expires_at": "2026-12-21T08:15:00+06:00", "rows": 5 }
Errors: VALIDATION_FAILED (dates, span, group_by, too_many_rows, format), FORBIDDEN, MODULE_DISABLED, NOT_FOUND, RATE_LIMITED
```

Sync: no new entity. The phone uses `voucher`, `ledger_entry`, `stock_balance`, `item`, `lot` and `party_balance`, which it already pulls.

**11. Audit events:**

- `core.report.sales.exported`, `core.report.expense.exported` and `core.report.stock.exported`;
- `core.ledger.trial_balance.exported` and `core.ledger.account_statement.exported`.

Each carries the filters, format and row count, and no amounts (BR-M23.06-04 rule 10). Reading writes nothing.

**12. AI:** No.

**13. Acceptance criteria**

AC-M23.02-01. Given the storyline entries to 21/12/2026, when the owner opens the sales report for 01/12–21/12/2026 by voucher, then:

- 3 rows show, with net ৳17,900.00, received ৳5,900.00, set off ৳10,000.00, due at sale ৳2,000.00, still due ৳500.00, cost ৳9,144.00 and margin ৳8,756.00;
- net sales equal the 4010 credit of the period.

AC-M23.02-02. Given the same entries, when the sales report is grouped by item, then ব্রি ধান ৪৯ shows 600 kg, ৳16,000.00, cost ৳9,144.00 and margin ৳6,856.00, and খড় shows 500 kg, ৳1,900.00 and margin ৳1,900.00.

AC-M23.02-03 (negative). Given a viewer without `core.ledger.ledger.view` but with `core.report.sales.view`, when the viewer reads the sales report, then `money_visible` is false, the rows have no `cogs`, `margin` or `margin_after_charges` keys, and MSG-M23.06-08 shows.

AC-M23.02-04 (negative). Given a data entry member, when the member calls `GET /businesses/{b}/reports/expenses`, then `FORBIDDEN` is returned.

AC-M23.02-05. Given the same entries, when the expense report is read for 01/12–21/12/2026, then:

- `scope=running` gives ৳7,387.00, with wages ৳2,350.00;
- `scope=all` gives ৳26,623.00, the same as RPT-01's expense for the period.

AC-M23.02-06. Given the stock as of 21/12/2026, when the stock report is read by item, then:

- 1210 items total ৳43,735.20 and 1200 items ৳7,743.60, with `matched: true` against both ledger balances;
- the total is ৳51,478.80;
- ইউরিয়া shows 180.000 kg and `low: false`.

AC-M23.02-07. Given the same stock, when ব্রি ধান ৪৯ is grouped by lot, then LT-0001 shows 200 kg ৳3,048.00, LT-SRV0-0001 120 kg ৳1,828.80 and LT-0004 660 kg ৳10,058.40, with no rounding line.

AC-M23.02-08. Given the movement view of ব্রি ধান ৪৯ for 01/12–21/12/2026, when it is read, then the opening is 1,700.000 kg ৳25,500.00 and the lines are those of BR-M23.02-08, closing at 980.000 kg ৳14,935.20.

AC-M23.02-09. Given an owner with `core.ledger.ledger.export`, when the 1030 statement for 01/12–21/12/2026 is exported as XLSX, then:

- the file has the opening ৳5,000.00, the 5 lines of BR-M23.02-09, debit ৳1,500.00, credit ৳6,437.00 and closing ৳63.00 as numeric cells;
- the audit event `core.ledger.account_statement.exported` is written with no amounts.

AC-M23.02-10 (negative). Given a stock report on a phone with no internet, when the user picks 30/11/2026 as the date, then MSG-M23.02-07 shows and nothing is computed.

AC-M23.02-11 (reversal, what-if). Given the lock date 30/11/2026 and SL-26-K7Q2-0043 reversed on 22/12/2026, when the sales report for 01/12–31/12/2026 is read, then:

- it shows +1,900.00 and −1,900.00, both on 12/12 (the reversal takes the sale's date, BR-POST-04), and net sales of ৳16,000.00;
- the report for 01/12–21/12/2026, read again after the reversal, shows net sales of ৳16,000.00, not ৳17,900.00.

---

### M23.03 · Dashboard

**M23.03 · Dashboard (হোম): money, dues, today's tasks, running crops and low stock on one screen · MS4 · Core · M23 (`core.report`) · depends on M23.06, M13.06, M13.02, M13.04, M13.07, M41.03, M06.01, M09.04, M01.04, M31.05, M25.05 · tables none of its own; reads `ledger_lines`, `accounts`, `party_balances`, `schedule_occurrences`, `schedules`, `operations`, `stock_balances`, `items`, `item_costs` · no entity type**

**1. Description and user story**

The dashboard is the home tab of the app (PG-A13) and the first page of the web panel (PG-W03). It answers in one look the questions a farmer asks every morning:

- How much money do I have?
- Who owes me, and whom do I owe?
- Am I making a profit this month?
- What work is due today, which crops are in the field, and what is running out?

The dashboard computes nothing of its own. Each card is a registry card (BR-M23.06-07) declared by the module that owns its figures. Its figure comes from that module's service:

| Card | Service |
|---|---|
| Income, expense and profit | ProfitService of M13.06 |
| Cash and bank | The payment-account balances of M13.02 |
| পাবো and দেবো | The dues totals of M13.04 |
| Today's tasks | The occurrences of M41.03 |
| Running crops | The crop cycles and cost to date of M06.01 and M13.07 |
| Low stock | The low-stock rule of M09.04 |

So a figure on the dashboard is always the same as the figure on the report it opens. The same definitions give the four figures per business of the combined summary (M01.04, BR-M01.04-02): cash and bank, পাবো, দেবো and this month's profit.

The app draws the dashboard from the data on the phone first, so it opens within 2 s even without internet (Plan §8). When online, it then fetches the server's figures, which replace the phone's.

The web panel shows the same cards and adds two larger charts:

- income and expense by month for the fiscal year;
- dues by age.

As a farmer, I want to open the app and see my money, my dues and this month's result at once, so that I know where I stand before going to the হাট. Example (storyline, 21/12/2026 at 08:00, business "রহিম খামার", owner রহিম):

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

On a narrow phone a card amount that does not fit wraps under its label; it is never shortened to whole taka [PROPOSED]. `{C}` is the cost to date of CC-26-K7Q2-0007, which the storyline does not give in full (BR-M23.03-05). The cash and bank card lists its accounts under the total (FR-M23.03-05; balances in BR-M23.03-03). The test is AC-M23.03-11 in Part 6 §6.9.2. The "মজুদ কম" card is hidden because nothing is low: ইউরিয়া has 180 kg against a level of 100 kg (BR-M09.04-01).

As a manager, I want today's tasks on the first screen, so that I send the workers to the right plot without opening the calendar.

As an owner with two businesses, I want the business switcher to show each business's money, dues and this month's profit, so that I can compare them (M01.04).

**2. Input fields** (dashboard filters; nothing is stored on the server)

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `period` | সময় / Period | select: আজ, এই সপ্তাহ, এই মাস, এই মৌসুম, এই অর্থবছর, নিজে বাছুন | Y | `today`, `this_week`, `this_month`, `this_season`, `this_fy`, `custom` (FR-M13.06-09) | `this_month` | — | The phone's local preference per user and business (`dashboard_period`), not synced | Y (within the downloaded entries, FR-M13.06-10) |
| `from`, `to` | থেকে, পর্যন্ত / From, To | date | Y for `custom` | BR-M23.06-04 rule 1 | — | — | As `period` | Y |
| `fy` (web chart) | অর্থবছর / Fiscal year | select | N | A fiscal year from the business's first entry to the current one | Current fiscal year | — | Request only | N (web) |

Cards cannot be hidden, added or moved by the user in R1 [PROPOSED]. Their order is the registry order (BR-M23.06-07).

**3. Workflow and functional requirements**

App (PG-A13):

1. The home tab opens on the selected business. The top bar shows the business name (tap: PG-A14), the count of unsent entries (M25.05) and the bell (M22.02).
2. The app lists the `cards` of the last menu pull (FR-M23.06-04) and fills each card from the phone's data (FR-M23.03-09). It shows "শেষ sync {time}" when the figures come from the phone.
3. When online, the app calls `GET /businesses/{b}/dashboard` for the chosen period, replaces the figures and shows MSG-M23.03-01 with `as_of`. Pull-to-refresh starts a sync (M25.05) and fetches again.
4. The period chip changes the period of the period-aware card only (the three totals).
5. Each card opens its route, with the period carried to PG-A55:

   | Card | Opens |
   |---|---|
   | Totals | PG-A55, profit and loss, for the same period |
   | Cash and bank | PG-A48 |
   | পাবো or দেবো | PG-A53 on that side |
   | A task | Its occurrence on PG-A24 |
   | A crop | PG-A22 |
   | Low stock | PG-A31 with "শুধু কম মজুদ" |

6. The quick entry button (+) and the bottom tabs come from the menu (M31.05). A viewer sees no + button.

Web (PG-W03): the same cards in two columns, a chart "মাস অনুযায়ী আয় ও খরচ" for the fiscal year (`GET …/dashboard/trend`), and a bar "পাওনা কত পুরনো" with the three ageing buckets of M13.04.

FR-M23.03-01. The dashboard shall show only the cards that M23.06 resolves for the user, business, platform and app build (FR-M23.06-03), in registry order. It shall hold no card list of its own.

FR-M23.03-02. `GET /businesses/{b}/dashboard` shall:

- return every visible card's data, computed in one read-only database snapshot (BR-M23.06-04 rule 3), with `as_of`, the resolved period and `late_entries`;
- accept `cards` (a comma list of card keys) to refresh some cards only;
- answer `FORBIDDEN` when `cards` names a card the user cannot see.

FR-M23.03-03. Each card's provider shall run on its own. When one provider fails, that card shall return `status: "error"` and the screen shall show MSG-M23.03-02 on it. The other cards shall still be returned, and the failure shall be logged with the request's trace ID.

FR-M23.03-04. Card `core.ledger.period_totals` shall show:

- আয় = income, খরচ = expense and লাভ = profit of FR-M13.06-01 for the whole business and the chosen period, from ProfitService;
- a negative profit with the label "ক্ষতি" and its amount in red (MSG-M13.06-02);
- MSG-M13.06-17 when `late_entries` > 0.

The card replaces the label "বিক্রি" of the Part 1 sketch with "আয়", because the figure is all income, not sales only (BR-M23.03-01).

FR-M23.03-05. Card `core.ledger.cash_bank` shall show:

- the total of the balances of the business's payment accounts (`is_payment_account` = true) at the end of the snapshot;
- under it, one row per active payment account, in the order cash, bank, mobile wallet, then code (FR-M13.02-05), with the name, the last 4 digits of the number when there is one, and the balance;
- a balance below zero with a minus sign in red (FR-M13.02-14);
- on the phone, "পাঠানো হয়নি: {amount}" under an account when the phone holds unsent entries for it (FR-M13.02-05).

Its total shall equal the "মোট টাকা" strip of PG-A48.

FR-M23.03-06. Card `core.ledger.dues` shall show two rows, "পাবো ({n} জন)" and "দেবো ({m} জন)", with the amounts and party counts of `totals.receive` and `totals.pay` of `GET …/dues` for today, all groups (M13.04). A party with rows in two groups is counted once. When the "more than 90 days" bucket of পাবো is above ৳0.00, a sub-line shows MSG-M23.03-11.

FR-M23.03-07. Card `core.operation.today_tasks` shall list `pending` occurrences (M41.03) dated today or earlier, oldest first. These are the overdue ones, which stay pending until they become `missed` 3 days after their date (BR-M41.03-04), and today's. The card shall:

- include only the schedule types whose module is on and whose view key the user holds;
- show at most `dashboard.tasks_max` rows, then MSG-M23.03-06 for the rest;
- show on each row the task, the crop and the plot, and for an overdue task MSG-M23.03-05;
- when nothing is due, show MSG-M23.03-03 and, when one exists, the next pending occurrence with MSG-M23.03-04.

Tapping the box of a `crop_task` row opens the activity form prefilled from the task, because a crop task becomes `done` only through an activity (M41.03). Tapping the box of a `reminder` or `lease_due` row marks it done (`POST …/schedule-occurrences/{id}/done`), with the key of that type.

FR-M23.03-08. Card `agri.crop_cycle.running_cycles` shall list crop cycles in `active` or `harvesting`, newest activity first, then by code. It shall show at most `dashboard.cycles_max` rows, then "সব দেখুন ({n})". Each row shows:

- the cycle name, or else the crop and variety;
- the plot;
- the days since `started_on` (MSG-M23.03-08);
- for holders of `core.ledger.ledger.view` only, the production cost to date C (FR-M13.07-05, BR-M06.01-05), the same figure as PG-A22 (OI-80).

With no running cycle the card shows MSG-M23.03-07.

FR-M23.03-09. Card `core.inventory.low_stock` shall list the items that M09.04 marks "মজুদ কম" (usable stock in all stores together at or below `low_stock_qty`), lowest share of the level first. It shows at most `dashboard.low_stock_max` rows and the count of the rest, each with MSG-M23.03-09. It is hidden when no item is low (`empty: hide`).

FR-M23.03-10. Offline, and before the server answers, each card with `offline: local` shall be computed on the phone from the synced data the user may hold:

| Card | Computed from |
|---|---|
| Totals and cash and bank | Pulled ledger entries (`ledger_entry`, 400 days, holders of `core.ledger.ledger.view`), as FR-M13.06-10 and FR-M13.02-05 |
| Dues | `party_balance` rows and ledger lines, as M13.04 |
| Tasks | The phone's occurrences (M41.03) |
| Crops | Pulled operations and their cost lines |
| Low stock | `stock_balance` rows and `items.low_stock_qty` (M09.04) |

The phone's unsent entries are never added in (MSG-M13.06-04). The phone shall keep the last server answer per business and period. When a card cannot be computed on the phone, for example a custom period outside the window, it shall show that copy with MSG-M23.06-03, or MSG-M13.06-05 when there is no copy.

FR-M23.03-11. The phone shall show the home tab from local data within 2 s of opening on the reference phone (Plan §8). `GET …/dashboard` shall answer within 1 s at p95 for a business of 200,000 ledger lines in a year [PROPOSED].

FR-M23.03-12. `GET /me/businesses/summary` (M01.04, M13.06) shall compute its per-business fields as follows:

| Field | Same figure as |
|---|---|
| `cash_bank` | The total of FR-M23.03-05 |
| `receivable`, `payable` | The two amounts of FR-M23.03-06 |
| `profit` (`period=this_month`) | The profit of FR-M23.03-04 |

The fields need `core.report.summary.view` in that business (FR-M01.04-05). The money fields are null for a business where the user lacks `core.ledger.ledger.view` or `core.ledger.dues.view` for the matching field.

FR-M23.03-13. `GET /businesses/{b}/dashboard/trend?fy=` (web) shall return, for each month of the fiscal year (July to June) up to today, the income, expense and profit of FR-M13.06-01. It needs `core.ledger.profit.view`. The months add up to the `this_fy` totals of RPT-01 for the same day.

FR-M23.03-14. Reading the dashboard shall write no audit event and change no data. Marking a reminder done (FR-M23.03-07) is the action of M41.03 and is audited there.

**4. Business rules**

BR-M23.03-01. Card definitions. Each figure is the one named in the source column and must match it to the paisa.

| Card | Figure | Source | As of |
|---|---|---|---|
| আয় · খরচ · লাভ | income, expense, profit for the period | FR-M13.06-01 (RPT-01 totals) | The period's `to` |
| নগদ ও ব্যাংক | Σ balances of payment accounts | FR-M13.02-05 | Now |
| পাবো · দেবো | `totals.receive.amount` and `.parties`; `totals.pay.amount` and `.parties` | FR-M13.04 (RPT-04 totals) | Today |
| আজকের কাজ | Pending occurrences dated today or before | M41.03 | Now |
| চলমান ফসল | Cycles `active` or `harvesting`; C to date | M06.01, FR-M13.07-05 | Now |
| মজুদ কম | Items at or below `low_stock_qty` | M09.04 | Now |

BR-M23.03-02. Reconciliation (BR-M23.06-05). On any day:

- the totals equal RPT-01 for the same period;
- the cash and bank total equals Σ of the payment accounts' balances in RPT-06;
- পাবো and দেবো equal the RPT-04 totals;
- for the combined summary, each row equals that business's own dashboard.

BR-M23.03-03. Storyline example, 21/12/2026 at 08:00, period `this_month` (01/12–21/12). No ledger line is dated 21/12/2026 before 08:00.

Income, from the ledger:

| Account | Lines | Amount |
|---|---|---|
| 4010 Crop sales | SL-26-K7Q2-0042 ৳6,000.00 (09/12) + SL-26-K7Q2-0043 ৳1,900.00 (12/12, after the ৳100.00 discount) + SL-26-K7Q2-0044 ৳10,000.00 (16/12) | 17,900.00 |
| 4030 Machine hire income | IN-26-K7Q2-0001 (05/12) | 1,500.00 |
| 4090 Other income | IN-26-K7Q2-0002 ৳300.00 (10/12) + IN-26-K7Q2-0003 ৳400.00 (14/12) | 700.00 |
| **Income** | | **20,100.00** |

Expense, in the five sections of FR-M13.06-05:

| Section | Account and lines | Amount |
|---|---|---|
| বিক্রি করা মালের খরচ | 5010: ৳3,048.00 (SL-0042) + ৳6,096.00 (SL-0044); SL-0043's খড় at ৳0.00 | 9,144.00 |
| চাষ ও চালানোর খরচ | 5100 ৳300.00 (seedbed of CC-0012, 20/12) | 300.00 |
| | 5110 ৳550.00 (IU-26-K7Q2-0001, CC-0007, 15/12) | 550.00 |
| | 5130 ৳1,800.00 (EX-26-SRV0-0003, CC-0007); EX-26-K7Q2-0003 ৳1,500.00 and its reversal net ৳0.00 | 1,800.00 |
| | 5140 ৳250.00 (আমেনা, 12/12) + ৳1,200.00 (WB-26-K7Q2-0012, 15/12) + ৳600.00 (জলিল, 16/12) + ৳300.00 (জলিল, 17/12) | 2,350.00 |
| | 5180 ৳550.00 (EX-26-K7Q2-0004, MC-001) | 550.00 |
| | 5190 ৳1,200.00 (EX-26-K7Q2-0005, MC-001, 18/12) | 1,200.00 |
| | 5200 ৳150.00 (van of SL-0043) + ৳150.00 (EX-26-K7Q2-0005) | 300.00 |
| | 5210 ৳300.00 (fee of LR-26-K7Q2-0001) | 300.00 |
| | 5220 ৳37.00 (charge of TR-26-K7Q2-0001) | 37.00 |
| | Section total | 7,387.00 |
| মজুদে যাওয়া খরচ | 5900: the true-up of CC-0003 on 05/12 (minus) | −408.00 |
| ভাগ, ক্ষতি ও মেলানো | 5175 ৳7,800.00 (OU-26-K7Q2-0001, CC-0005) + 5230 ৳2,400.00 (damage, 05/12) + 5910 ৳300.00 (stock count) | 10,500.00 |
| **Expense** | 9,144.00 + 7,387.00 − 408.00 + 10,500.00 | **26,623.00** |

Profit = 20,100.00 − 26,623.00 = −৳6,523.00, shown as "ক্ষতি ৳৬,৫২৩.০০".

Profit leaves out IB-26-K7Q2-0001 of 20/12/2026 (৳10,000.00 to the nursery) and the owner money of 11/12 and 14/12, because they are equity. The loans and the advance (asset and liability accounts) and the purchases (stock) are left out the same way.

Cash and bank:

| Account | Balance | Source |
|---|---|---|
| 1010 নগদ টাকা | 27,766.00 | Part 4a cash table, end of 20/12 |
| 1021 ব্যাংক হিসাব (সঞ্চয়) •••• 4521 | 25,000.00 | No December movement |
| 1030 বিকাশ | 63.00 | Part 4a, after 18/12 and 20/12 |
| 1031 নগদ (Nagad) ওয়ালেট | 0.00 | No movement |
| **Total** | **52,829.00** | 27,766.00 + 25,000.00 + 63.00 + 0.00 |

পাবো ৳16,400.00 from 5 parties: করিম মিয়া 500.00, মতিন 400.00 + 8,000.00, নাসির 3,500.00, সোহেল 3,000.00 and কালাম 1,000.00.

দেবো ৳36,800.00 from 7 parties: গ্রাম সমিতি 30,000.00, বাবুল 2,200.00, মজিদ 1,300.00, বাদল 1,250.00, হারুন 1,200.00, জলিল 600.00 and আমেনা 250.00.

Both come from BR-M13.04-04. Nothing is over 90 days old, so MSG-M23.03-11 is not shown.

Reconciliation to the ledger:

- Income ৳20,100.00 = credit − debit of 4010, 4030 and 4090 for 01/12–21/12. No 4020 or 4900 line exists in the period.
- Expense ৳26,623.00 = debit − credit of the expense accounts. 5900 is a credit of ৳408.00, so it counts as −408.00.
- Cash and bank ৳52,829.00 = the RPT-06 balances of 1010, 1021, 1030 and 1031 on 21/12.
- পাবো = 1100 ৳7,400.00 + 1110 ৳1,000.00 + 1120 ৳8,000.00 = ৳16,400.00.
- দেবো = 2010 ৳5,950.00 + 2020 ৳850.00 + 2100 ৳30,000.00 = ৳36,800.00.

BR-M23.03-04. The same month seen on 31/12/2026, after the storyline entries of 22/12 to 31/12:

- Income adds IN-26-K7Q2-0004 (interest from মতিন, 4090, ৳200.00, 28/12): ৳20,100.00 + ৳200.00 = ৳20,300.00.
- Expense adds WB-26-K7Q2-0020 and WB-26-K7Q2-0021 (5140, CC-0007, 22/12 and 23/12, ৳1,200.00 in all): ৳26,623.00 + ৳1,200.00 = ৳27,823.00.
- Profit = 20,300.00 − 27,823.00 = −৳7,523.00.

BR-M23.03-05. Today's tasks and running crops (sample from BR-M06.04-07 and the Part 4a sample farm). On 21/12/2026 at 08:00:

- The irrigation "সেচ দিন" of CC-26-K7Q2-0007, due 20/12/2026, is still pending. The card shows "সেচ দিন · আলু, পুকুর পাড়ের জমি · ১ দিন পার".
- When the irrigation of 21/12/2026 is saved, the occurrence becomes `done` and the card shows MSG-M23.03-03 with "পরের কাজ: আগাছা পরিষ্কার করুন, ২৫/১২".

The running crops card lists the cycles in `active` or `harvesting` on that day:

| Cycle | Plot | Started | Days on 21/12 | Cost to date |
|---|---|---|---|---|
| CC-26-K7Q2-0012 "বোরো ২০২৭ – বাড়ির পেছনের জমি" | PL-004 | 20/12/2026 (seedbed) | 1 | ৳300.00: its only cost line, 5100 of 20/12 |
| CC-26-K7Q2-0007 আলু (ডায়মন্ড) | PL-002 | 20/11/2026 | 31 | C of FR-M13.07-05, the same figure as PG-A22. The storyline does not give all its lines before December, so no amount is shown here. |

The storyline does not fix the status of CC-26-K7Q2-0005, CC-26-K7Q2-0010 and CC-26-K7Q2-0011 on that day. They appear when they are `active` or `harvesting`. The mock-up above and the API sample (`total: 2`) assume that none of the three is; on a farm where they are, the card shows them by FR-M23.03-08. With 3 or more running cycles, the third row and "সব দেখুন" follow FR-M23.03-08.

BR-M23.03-06. Low stock (what-if from BR-M09.04-01, not part of the storyline balances). If another 80 kg of ইউরিয়া had been used on 20/12/2026, stock would be 100.000 kg against a level of 100.000 kg. The card would then appear with "ইউরিয়া: ১০০ কেজি আছে (সীমা ১০০ কেজি)".

BR-M23.03-07. Combined summary (M01.04, BR-M01.04-02, superseding its sample figures). On 21/12/2026 the row of business "রহিম খামার" for owner রহিম shows:

| Field | Value |
|---|---|
| Cash and bank | ৳52,829.00 |
| পাবো | ৳16,400.00 |
| দেবো | ৳36,800.00 |
| Profit this month | −৳6,523.00 |

These are the four figures of BR-M23.03-03. "রহিম নার্সারি" gets its row by the same rules, from its own ledger. Its December entries other than the inter-business transfers are outside the storyline, so its figures are not shown here.

The transfer IB-26-K7Q2-0001 lowers the farm's cash by ৳10,000.00 and raises the nursery's cash by the same amount. It enters neither business's profit (M13.09), and the combined total of cash is unchanged by it.

BR-M23.03-08. Who sees which card, with the Part 1 §2.3 roles:

| Role | Totals | Cash and bank | Dues | Today's tasks | Running crops | Low stock | + |
|---|---|---|---|---|---|---|---|
| Owner | ✓ | ✓ | ✓ | ✓ | ✓ with cost | ✓ | ✓ |
| Manager | ✓ | ✓ | ✓ | ✓ | ✓ with cost | ✓ | ✓ |
| Data entry | — | — | — | ✓ | ✓ without cost | ✓ | ✓ |
| Viewer | ✓ | ✓ | ✓ | ✓ (no tick box) | ✓ with cost | ✓ | — |

This replaces the Part 1 note "Data entry sees only today's tasks and quick entry" [PROPOSED]. Data entry already sees the cycle list and the stock list (PG-A20, PG-A31), so the two cards show nothing new to it.

**5. Ledger and stock effect:** None. The dashboard reads; it posts nothing and moves no stock.

**6. Status flow:** No status of its own. Occurrence statuses belong to M41.03 and cycle statuses to M06.01.

**7. Permissions:** No new key. Each card uses the keys of BR-M23.06-07. The combined summary uses `core.report.summary.view` (Part 2a). The trend chart uses `core.ledger.profit.view`.

**8. Messages**

| ID | Key | Bangla | English |
|---|---|---|---|
| MSG-M23.03-01 | `core.report.dashboard.as_of` | হিসাব {time} পর্যন্ত | Figures as of {time} |
| MSG-M23.03-02 | `core.report.dashboard.card_failed` | এই অংশটি এখন দেখানো যাচ্ছে না। টেনে নামিয়ে আবার চেষ্টা করুন। (কোড: {trace}) | This part cannot be shown now. Pull down to try again. (Code: {trace}) |
| MSG-M23.03-03 | `core.report.dashboard.no_tasks` | আজ কোনো কাজ বাকি নেই | No work is due today |
| MSG-M23.03-04 | `core.report.dashboard.next_task` | পরের কাজ: {task}, {date} | Next task: {task}, {date} |
| MSG-M23.03-05 | `core.report.dashboard.overdue` | {n} দিন পার | {n} days overdue |
| MSG-M23.03-06 | `core.report.dashboard.more` | আরও {n}টি | {n} more |
| MSG-M23.03-07 | `core.report.dashboard.no_cycles` | এখন কোনো ফসল চলছে না | No crop is growing now |
| MSG-M23.03-08 | `core.report.dashboard.days_running` | {n} দিন | {n} days |
| MSG-M23.03-09 | `core.report.dashboard.low_stock_row` | {item}: {qty} {unit} আছে (সীমা {level} {unit}) | {item}: {qty} {unit} left (level {level} {unit}) |
| MSG-M23.03-10 | `core.report.dashboard.parties` | {side} ({n} জন) | {side} ({n} parties) |
| MSG-M23.03-11 | `core.report.dashboard.old_dues` | ৯০ দিনের বেশি পুরনো পাওনা ৳{amount} | ৳{amount} owed to you for more than 90 days |
| MSG-M23.03-12 | `core.report.dashboard.first_entry` | এখনো কোনো লেনদেন নেই। + চেপে প্রথম এন্ট্রি দিন। | No entries yet. Tap + to add the first one. |
| MSG-M23.03-13 | `core.report.dashboard.trend_empty` | এই অর্থবছরে এখনো কোনো আয় বা খরচ নেই | No income or expense in this fiscal year yet |

Also used: MSG-M13.06-02 (ক্ষতি), MSG-M13.06-04, MSG-M13.06-05, MSG-M13.06-17, MSG-M23.06-03, `core.common.internet_required`.

**9. Edge cases**

| Category | Case | Expected behaviour |
|---|---|---|
| Empty data | A new business on its first day | The totals show ৳0.00, cash and bank ৳0.00 with the template accounts, পাবো and দেবো ৳0.00 (০ জন). Tasks show MSG-M23.03-03 and crops MSG-M23.03-07. Low stock is hidden. MSG-M23.03-12 appears above the cards. |
| Duplicates | The same expense is saved twice by owner and manager | Both count in the totals until one is reversed, exactly as in RPT-01. Duplicate warnings belong to the voucher forms (M13.12). |
| Deleting a referenced record | A payment account is archived (balance ৳0.00) | It leaves the card's rows. Its old lines stay in the totals of earlier periods. |
| Deleting a referenced record | A task's schedule is cancelled | Its pending occurrences leave the card at the next sync (M41.03). |
| Cancellation or reversal | SL-26-K7Q2-0043 reversed on 22/12/2026 (what-if) | The reversal is dated 12/12/2026, the sale's own date, because the lock date is 30/11/2026 (BR-POST-04). Seen on 22/12 with `this_month`, income falls by ৳1,900.00 and expense by ৳150.00, the van line. Every period that holds 12/12, 01/12–21/12 among them, shows the same fall when read again. Only figures for dates on or before the lock date never change (BR-M23.06-04 rule 2). |
| Concurrency | সেলিম posts a sale while রহিম's dashboard request is being computed | রহিম's cards come from one snapshot, so either all of them include the sale or none does. The next refresh shows it. |
| 7 days offline | The phone was last synced on 14/12/2026 at 20:00 and is opened on 21/12/2026 | The cards show the figures of the synced entries with "শেষ sync ১৪/১২ রাত ৮:০০", plus MSG-M13.06-04 for the phone's unsent entries, which are not added. Tasks still show, because occurrences were downloaded 60 days ahead (M41.03). |
| Module disabled mid-flow | `core.inventory` is switched off | The low-stock card leaves at the next menu pull. A refresh asking for it gets `MODULE_DISABLED`. The other cards stay. |
| Permission removed | A viewer loses `core.ledger.ledger.view` | The cash and bank card leaves. The running crops card shows no cost. Offline totals show MSG-M13.06-05 (FR-M13.06-10). |
| Closed period | The period is November 2026 (custom) after the lock date 30/11/2026 | The figures never change. A line posted late belongs to its posting date in December and shows MSG-M13.06-17 there. |
| Mixed digits | Custom dates typed "০১/১২/2026" | Normalized (BR-TXT-03). Figures are shown in Bangla digits in Bangla (BR-NUM-04). |
| Very large values | Cash and bank ৳9,99,99,99,999.99 on 10 accounts | The amount wraps under the label with Indian grouping and is never cut. Sums are unbounded `numeric` (FR-M13.06-18). |
| Very large values | 40 tasks due today | 5 rows and MSG-M23.03-06 "আরও ৩৫টি", which opens PG-A24. |
| Failure | The dues provider times out | The dues card shows MSG-M23.03-02 and the other cards show their figures (FR-M23.03-03). |

**10. API**

```
GET /businesses/{b}/dashboard?period=this_month           token (member); cards follow FR-M23.06-03
← 200 { "period": { "key": "this_month", "from": "2026-12-01", "to": "2026-12-21" },
        "as_of": "2026-12-21T08:00:00+06:00", "late_entries": 0,
        "cards": [
          { "key": "core.ledger.period_totals", "status": "ok",
            "data": { "income": "20100.00", "expense": "26623.00", "profit": "-6523.00" } },
          { "key": "core.ledger.cash_bank", "status": "ok",
            "data": { "total": "52829.00", "rows": [
              { "account_id": "…a1010", "code": "1010", "name_bn": "নগদ টাকা", "kind": "cash", "last4": null, "balance": "27766.00" },
              { "account_id": "…a1021", "code": "1021", "name_bn": "ব্যাংক হিসাব (সঞ্চয়)", "kind": "bank", "last4": "4521", "balance": "25000.00" },
              { "account_id": "…a1030", "code": "1030", "name_bn": "বিকাশ", "kind": "mobile_wallet", "last4": null, "balance": "63.00" },
              { "account_id": "…a1031", "code": "1031", "name_bn": "নগদ (Nagad) ওয়ালেট", "kind": "mobile_wallet", "last4": null, "balance": "0.00" } ] } },
          { "key": "core.ledger.dues", "status": "ok",
            "data": { "receive": { "amount": "16400.00", "parties": 5, "91_plus": "0.00" },
                      "pay": { "amount": "36800.00", "parties": 7, "91_plus": "0.00" } } },
          { "key": "core.operation.today_tasks", "status": "ok",
            "data": { "items": [ { "occurrence_id": "…o71", "schedule_type": "crop_task", "title": "সেচ দিন",
                                   "operation": "CC-26-K7Q2-0007", "crop": "আলু", "plot": "পুকুর পাড়ের জমি",
                                   "due_on": "2026-12-20", "days_overdue": 1 } ],
                      "more": 0, "next": null } },
          { "key": "agri.crop_cycle.running_cycles", "status": "ok",
            "data": { "items": [ { "operation_id": "…c12", "code": "CC-26-K7Q2-0012", "name": "বোরো ২০২৭ – বাড়ির পেছনের জমি",
                                   "plot": "বাড়ির পেছনের জমি", "status": "active", "days": 1, "cost_to_date": "300.00" },
                                 { "operation_id": "…c07", "code": "CC-26-K7Q2-0007", "name": "আলু – পুকুর পাড়ের জমি",
                                   "plot": "পুকুর পাড়ের জমি", "status": "active", "days": 31, "cost_to_date": "…" } ],
                      "total": 2 } },
          { "key": "core.inventory.low_stock", "status": "ok", "data": { "items": [], "total": 0 } } ] }
GET /businesses/{b}/dashboard?cards=core.ledger.dues                     refresh one card
GET /businesses/{b}/dashboard?period=custom&from=2026-12-01&to=2026-12-31&cards=core.ledger.period_totals
← 200 { "period": { "key": "custom", "from": "2026-12-01", "to": "2026-12-31" }, "as_of": "2026-12-31T21:00:00+06:00",
        "late_entries": 0,
        "cards": [ { "key": "core.ledger.period_totals", "status": "ok",
                     "data": { "income": "20300.00", "expense": "27823.00", "profit": "-7523.00" } } ] }
GET /businesses/{b}/dashboard/trend?fy=2026                              core.ledger.profit.view (web)
← 200 { "fy": "2026-27", "months": [ { "month": "2026-07", "income": "…", "expense": "…", "profit": "…" }, "…",
                                    { "month": "2026-12", "income": "20100.00", "expense": "26623.00", "profit": "-6523.00" } ],
        "as_of": "2026-12-21T08:00:00+06:00" }
GET /me/businesses/summary?period=this_month                             token; per business core.report.summary.view (M01.04, M13.06)
← 200 { "period": { "from": "2026-12-01", "to": "2026-12-21" },
        "businesses": [ { "id": "…f001", "name": "রহিম খামার", "role_key": "owner", "in_owner_total": true,
                          "cash_bank": "52829.00", "receivable": "16400.00", "payable": "36800.00",
                          "income": "20100.00", "expense": "26623.00", "profit": "-6523.00" }, "…" ], "…": "…" }
Errors: FORBIDDEN (a card in `cards` the user cannot see), MODULE_DISABLED, VALIDATION_FAILED (period, dates, span)
```

Sync: no new entity. The phone reads the entities its cards already pull: `ledger_entry`, `account`, `party_balance`, `schedule_occurrence`, `operation`, `stock_balance`, `item`. The last server answer is kept only on the phone.

**11. Audit events:** None (read only, BR-M23.06-04 rule 11).

**12. AI:** No in R1. An R2 card from the AI module (M36) would be declared through the registry like any other card.

**13. Acceptance criteria**

AC-M23.03-01. Given the storyline entries up to 21/12/2026 08:00, when রহিম (Owner) opens PG-A13 with "এই মাস", then:

- the cards show আয় ৳২০,১০০.০০, খরচ ৳২৬,৬২৩.০০ and ক্ষতি ৳৬,৫২৩.০০ in red;
- নগদ ও ব্যাংক shows ৳৫২,৮২৯.০০ (নগদ ২৭,৭৬৬.০০ · ব্যাংক ২৫,০০০.০০ · বিকাশ ৬৩.০০ · নগদ ওয়ালেট ০.০০);
- পাবো (৫ জন) shows ৳১৬,৪০০.০০ and দেবো (৭ জন) ৳৩৬,৮০০.০০;
- the মজুদ কম card is not shown.

AC-M23.03-02. Given the same state, when the totals card is tapped, then PG-A55 opens for 01/12–21/12/2026 and shows the same three figures. Its accounts view adds up to them: 9,144.00 + 7,387.00 − 408.00 + 10,500.00 = 26,623.00.

AC-M23.03-03 (negative). Given a data entry member, when the member calls `GET /businesses/{b}/dashboard?cards=core.ledger.cash_bank`, then `FORBIDDEN` is returned. A call without `cards` returns only `core.operation.today_tasks`, `agri.crop_cycle.running_cycles` (rows with no `cost_to_date` key) and `core.inventory.low_stock`.

AC-M23.03-04 (offline). Given রহিম's phone synced at 08:00 on 21/12/2026 and then offline, when রহিম saves an expense of ৳200.00 (what-if) and opens the home tab, then:

- the totals still show খরচ ৳২৬,৬২৩.০০ with MSG-M13.06-04 for 1 unsent entry;
- the cash row of 1010 shows "পাঠানো হয়নি: ৳২০০.০০";
- the page opens within 2 s.

AC-M23.03-05. Given the storyline entries to 31/12/2026, when the owner reads the totals for 01/12–31/12/2026, then income is ৳20,300.00, expense ৳27,823.00 and profit −৳7,523.00, the same as RPT-01 for that period.

AC-M23.03-06 (failure). Given the dues provider fails, when the dashboard is read, then the dues card has `status: "error"` and MSG-M23.03-02, and the other five cards return their figures.

AC-M23.03-07. Given the what-if of BR-M23.03-06, when the dashboard is read, then the মজুদ কম card appears with "ইউরিয়া: ১০০ কেজি আছে (সীমা ১০০ কেজি)".

AC-M23.03-08. Given রহিম owns "রহিম খামার" and "রহিম নার্সারি", when `GET /me/businesses/summary?period=this_month` is read on 21/12/2026 at 08:00, then the row of "রহিম খামার" has `cash_bank` 52829.00, `receivable` 16400.00, `payable` 36800.00 and `profit` -6523.00, the same as the cards of AC-M23.03-01.

AC-M23.03-09 (negative). Given `core.inventory` is switched off, when the menu is pulled and `GET …/dashboard?cards=core.inventory.low_stock` is called, then the card is absent from the menu and the call returns `MODULE_DISABLED`.

AC-M23.03-10. Given the sample of BR-M23.03-05, when the irrigation of 21/12/2026 on CC-26-K7Q2-0007 is saved and the dashboard is refreshed, then the task row disappears and MSG-M23.03-03 shows with "পরের কাজ: আগাছা পরিষ্কার করুন, ২৫/১২".

---

### M23.04 · Location-wise report

**M23.04 · Location-wise report: platform figures by area for admins, and a business's own sales and dues by area · MS4 · Core · M23 (`core.report`) · depends on M03 (location tree), M23.06, M23.02, M13.04, M10.01, M31.01, M24.01, M02.03 · tables `report_location_stats` (new), `locations`, `businesses`, `memberships`, `parties`, `party_balances`, `vouchers`, `ledger_lines`, `job_runs` (read); module tables through declared metrics (FR-M23.04-03); `audit_logs` (exports) · no entity type**

**1. Description and user story**

Part 1 left the audience of this report open (Conflict 7, OI-13). The recommendation was platform admins (aggregated, no names) and businesses (their own sales by area). This feature specifies both halves; each half stands alone, so the product owner can drop either at the OI-13 decision.

**Platform report (RPT-15, admin panel PG-D22).**

- Shows how the platform is used by area: division, district, upazila, then union or ward.
- Counts how many businesses are registered and active, how many members they have, and the farm figures declared by the agri modules: plots, crop cycles and harvested quantity, by crop and season.
- Is built for the rollout and operations teams. They use it to see where the pilot has taken root and where support visits are needed.
- Shows no business name, no business ID and no money in R1, and hides every cell made from fewer than `report.location_min_businesses` businesses [PROPOSED, OI-137].
- Comes from a nightly summary table, never from live business data.

**Business report (RPT-14, PG-A57 tab "এলাকা").**

- Shows a business its own net sales and its buyers' dues by the area its buyers live in (`parties.location_id`).
- Answers questions like "কোন গ্রামের ক্রেতারা বেশি কেনেন, আর কোথায় বেশি বাকি পড়ে আছে?"
- Is a cut of RPT-08 and RPT-04 and reconciles with them.

As a rollout admin, I want the number of active farms and their Aman area per union of the pilot upazila, so that I can plan the next field visit. Example (what-if, BR-M23.04-05): in union A of `<pilot upazila>`, 7 farms are active and 11 Aman cycles cover 382 শতাংশ.

As an operations admin, I want the figures to hide small groups, so that nobody can recognise one farmer's business from the report. Example (storyline): a union where only রহিম's two businesses are registered shows "<৫" in every cell.

As a farmer who sells paddy to buyers from several villages, I want my sales and the money still owed, grouped by the buyers' village, so that I know where to go for তাগাদা on হাট day. Example (what-if party locations, storyline amounts): of the ৳7,400.00 that buyers owe, ৳6,500.00 is owed by buyers with no address in the app (BR-M23.04-06).

**2. Input fields** (filters; nothing is typed in and stored)

Platform report (PG-D22):

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `period_kind` | সময়ের ধরন / Period kind | select: মাস, মৌসুম, ফসল বছর | Y | `month`, `season`, `crop_year` | `crop_year` | — | Request only | N (admin web) |
| `period_key` | সময় / Period | select | Y | An existing key of that kind: `2026-12`, `2026-kharif2`, `2026` | The current one | — | Request only | N |
| `parent_id` | এলাকা / Area | location picker (division → district → upazila) | N | An active location of type division, district, upazila, city_corporation or pourashava | Bangladesh (all divisions) | — | Request only | N |
| `level` | কোন স্তরে / Level | select | Y | One level below `parent_id`: division, district, upazila, union, ward | The level below `parent_id` | — | Request only | N |
| `business_type` | ব্যবসার ধরন / Business type | select | N | A `business_types` key | All | — | Request only | N |
| `metrics` | কী দেখবেন / Metrics | multi-select | Y | Keys of BR-M23.04-02 visible for the business type | `businesses_total`, `businesses_active`, `members` | — | Request only | N |
| `dimension` | ফসল / Crop | select | N | A catalogue crop (`items` with no business, M04.01), for crop metrics | All crops (one row per crop) | — | Request only | N |

Business report (PG-A57 tab "এলাকা", PG-W19):

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `period`, `from`, `to` | সময় / Period | as BR-M23.06-04 rule 1 | Y | BR-M23.06-04 rule 1: `period` is one of `today`, `this_week`, `this_month`, `this_season`, `this_fy`, `custom`; a custom span of at most `report.profit_max_years` years; `to` not after today; `to` ≥ `from` [PROPOSED] | `this_month` | — | Request only | N |
| `level` | কোন স্তরে / Level | select: গ্রাম বা মহল্লা, ইউনিয়ন বা ওয়ার্ড, উপজেলা, জেলা | Y | `village`, `union`, `upazila`, `district` (union also covers ward; village also covers mahalla) | `union` | — | Request only | N |
| `filter[group]` | কারা / Parties | select: ক্রেতা, সব | N | `customer` or `all`. Every sale gives its party the role `customer` (FR-M12.01-04, FR-M10.04-03), so `all` differs only by also counting parties whose `customer` role was closed later; in the storyline both give the same rows | `all` | — | Request only | N |

**3. Workflow and functional requirements**

Platform (nightly and PG-D22):

1. At `report.location_stats_hour` (02:00) the job `report:location-stats` rebuilds the rows of `report_location_stats` for the periods of FR-M23.04-04 in one transaction per period. A run is recorded in `job_runs`.
2. An admin with `admin.location_report.view` opens PG-D22.
   - It shows the filters and a table with one row per area at the chosen level, one column per metric, a total row for the parent area and the time of the last rebuild.
   - Tapping an area moves one level down.
   - A crop metric opens one row per crop.
3. "Excel" or "CSV" exports the table as shown (with `admin.location_report.export`).

Business (PG-A57 tab "এলাকা"): the tab shows the period, the level, and a list of areas with net sales, number of buyers and money still owed. It has a total row and the rows "এলাকা জানা নেই" and "নগদ ক্রেতা". Tapping an area lists its parties with their sales and dues, which open the party ledger (RPT-05).

FR-M23.04-01. The platform report shall read only `report_location_stats`. No request from PG-D22 shall read business tables.

FR-M23.04-02. The nightly job shall compute, for each period of FR-M23.04-04 and each business type, every metric of BR-M23.04-02 per location at every level from division down to union and ward. It shall add each business's figures to the location of the business and to all its ancestors (`locations.path`). It shall write one row per location, business type, metric and dimension with:

- the value;
- the number of distinct businesses that contributed (`business_count`).

It writes no business ID.

FR-M23.04-03. Metrics that are not Core shall be declared by their modules in the manifest key `location_metrics[]` (M31.01):

- key, BN and EN labels, unit (`count`, `area_dec`, `qty_base_kg`) and dimension (`none`, `crop`, `crop_season`);
- the class that returns, for one business and one period, the value per location and dimension.

Core calls each class of a module that is on for the business, and names none of them (Plan §1 rule 2). CI applies the key, label and uniqueness rules of BR-M23.06-02 to these entries.

FR-M23.04-04. The job shall rebuild:

| Period kind | Periods rebuilt |
|---|---|
| `month` | The current month and the last `report.location_months_back` months |
| `season` | The current and the previous season |
| `crop_year` | The current and the previous crop year |

Older rows stay as last computed [PROPOSED]. A rebuild replaces all rows of the period in one transaction, so readers never see half a period.

FR-M23.04-05. Location rules:

- A business counts in the location of `businesses.location_id`. A business that gave only its upazila (OI-36) counts in the upazila total and in no union row.
- A plot, a cycle or a harvest counts in the location of its plot (`assets.location_id`), else in the business's.
- A location with status `merged` or `retired` is followed through `replaced_by_id` to its current location at rebuild time, so every rebuilt period uses today's boundaries [PROPOSED, OI-39].
- A location of type `village` or `mahalla` is counted in its union or ward. The report never goes below union or ward (BR-M23.04-03).

FR-M23.04-06. A cell shall be suppressed when its `business_count` is below `report.location_min_businesses`.

- The API returns `null` with `suppressed: true`, the screen shows "<৫" (MSG-M23.04-02), and the export writes "<5".
- When exactly one area of a parent is suppressed for a metric, the area with the next smallest `business_count` shall also be suppressed for that metric. This stops the hidden value being worked out from the parent total (BR-M23.04-04).
- The parent total is shown when its own `business_count` reaches the threshold.

FR-M23.04-07. The platform report shall hold no money in R1. Money aggregates by area (sales, costs) wait for OI-137 [PROPOSED].

FR-M23.04-08. Only closed and suspended businesses with no activity in the period are left out. Test and demo businesses are always left out (`businesses.exclude_from_stats` = true, set by an admin with `admin.business.update`) [PROPOSED].

- A business counts as active in a period when it has at least one posted entry (`ledger_entries` or `activities`) or one sync push dated within the last `report.location_active_days` days of the period.
- For a month or season still running, the end is today.

FR-M23.04-09. PG-D22 and its API shall need `admin.location_report.view`. Export shall need `admin.location_report.export` and follow FR-M23.06-09 and FR-M23.06-10, with formats `xlsx` and `csv` only and the suppression of FR-M23.04-06. Each export writes `admin.location_report.exported`.

FR-M23.04-10. If the nightly job fails, or has not finished by 06:00, the system shall raise NTF-10 to Super and Operations admins. PG-D22 shall keep showing the last complete rebuild with its time (MSG-M23.04-04).

FR-M23.04-11. The business report (RPT-14) shall group, for the period:

| Column | Source | Grouped by |
|---|---|---|
| Net sales | RPT-08 voucher rows (FR-M23.02-01) | The location of the voucher's party at the chosen level |
| Money owed | The party's 1100 balance at the end of the period (M13.04) | The same |

Two more rows complete the list:

| Row | Contents |
|---|---|
| "নগদ ক্রেতা" | Sales without a party |
| "এলাকা জানা নেই" | Parties without `location_id`, or whose location is not inside the chosen level |

Number of buyers = distinct parties with a sale in the period.

FR-M23.04-12. The business report shall reconcile:

- the total of net sales = RPT-08 net sales for the same period (BR-M23.02-02);
- the total of money owed = the 1100 balance on the end date (BR-M13.04-04).

A party's location is read as it is now. Moving a party to another village moves its old sales too [PROPOSED].

FR-M23.04-13. RPT-14 shall need `core.report.area.view`, with export by `core.report.area.export` (pdf, xlsx, csv). It shall be online only in R1, because the phone does not hold the location tree above the business's own area [PROPOSED].

FR-M23.04-14. The platform report shall answer within 2 s at p95 for any level. The nightly job shall finish within 60 minutes for 100,000 businesses [PROPOSED].

**4. Business rules**

BR-M23.04-01. Audience split (OI-13) [PROPOSED]:

| Part | Who | What | Names | Money |
|---|---|---|---|---|
| RPT-15 platform report | Admins with `admin.location_report.view`: Super, Operations, Rollout, Finance (§2.4) | Counts and farm quantities by area | Never | None in R1 (OI-137) |
| RPT-14 business report | Owner, Manager, Viewer of that business | Its own sales and dues by its parties' areas | Its own parties only | Its own money |

BR-M23.04-02. Platform metrics in R1:

| Metric key | Label (BN / EN) | Declared by | Unit | Dimension | Rule |
|---|---|---|---|---|---|
| `businesses_total` | নিবন্ধিত ব্যবসা / Registered businesses | `core.report` | count | none | Businesses not closed at the period's end |
| `businesses_active` | সচল ব্যবসা / Active businesses | `core.report` | count | none | FR-M23.04-08 |
| `members` | সদস্য / Members | `core.report` | count | none | Active memberships of those businesses at the period's end; a person in two businesses counts twice |
| `agri.farm.plots` | জমি (টুকরা) / Plots | `agri.farm` | count | none | Active plots at the period's end |
| `agri.farm.plot_area` | জমির মাপ / Plot area | `agri.farm` | area_dec | none | Σ plot area in শতাংশ |
| `agri.crop_cycle.cycles` | ফসলের চক্র / Crop cycles | `agri.crop_cycle` | count | crop_season | Cycles of the period by the period rule below, not deleted |
| `agri.crop_cycle.cycle_area` | চাষের জমি / Area under crop | `agri.crop_cycle` | area_dec | crop_season | Σ `operations.area_dec` of those cycles |
| `agri.harvest.harvest_qty` | তোলা ফসল / Harvested quantity | `agri.harvest` | qty_base_kg | crop | Σ main-line `qty_base` of posted, non-reversed harvests of the period by the period rule below (FR-M08.04-02) |

A crop dimension is the catalogue crop of the business item (`items.catalog_item_id` of the crop, or of the variety's parent). A crop the business made itself counts under "অন্যান্য ফসল" (none in R1 if OI-41 is approved).

Period rule for crop metrics [PROPOSED]. For `season` and `crop_year` periods, a cycle belongs to the period of its own `season_key` and `crop_year` (BR-M06.01-02), not to the date window, and `agri.harvest.harvest_qty` counts the harvests of those cycles whatever their date. For `month` periods, a cycle counts in the month of `started_on` and a harvest in the month of its date. Example: CC-26-K7Q2-0003 (crop year 2026, খরিফ-২, seedbed 05/07/2026, harvests 20/11 and 28/11) counts in খরিফ-২ 2026 and in crop year 2026 with all its harvests, although 05/07 and November fall outside the খরিফ-২ window; by month it counts as a cycle in the month of its `started_on` and as harvests in November 2026.

BR-M23.04-03. Levels. The report goes from division to union or ward. It never shows villages, because a village often holds only a few farms [PROPOSED]. City corporations and pourashavas sit under their district or upazila as in the location tree (M03).

BR-M23.04-04. Suppression example (what-if). Upazila `<pilot upazila>`, crop year 2026, metric `businesses_active`, `report.location_min_businesses` = 5:

| Union | Active farms | Shown | Why |
|---|---|---|---|
| A | 7 | ৭ | — |
| B | 6 | <৫ | Secondary suppression: C is the only other hidden area, and B is the next smallest |
| C | 3 | <৫ | Below 5 |
| D | 9 | ৯ | — |
| **Upazila** | **25** | **২৫** | 25 businesses, above 5 |

Without the secondary suppression, C could be worked out as 25 − 7 − 6 − 9 = 3.

Storyline: if রহিম's two businesses, "রহিম খামার" and "রহিম নার্সারি", were the only ones in their union, every metric of that union would show "<৫". Their figures would still count in the upazila total.

BR-M23.04-05. Crop rows (what-if). Same upazila, crop year 2026, union A, `dimension` = ধান, season খরিফ-২:

- `agri.crop_cycle.cycles` = 11 from 7 businesses;
- `agri.crop_cycle.cycle_area` = 382.0000 শতাংশ;
- `agri.harvest.harvest_qty` = 9,840.000 kg.

Had CC-26-K7Q2-0003 and CC-26-K7Q2-0005 been in union A, they would have added 2 cycles, 73.0000 শতাংশ (33 + 40) and 3,700.000 kg (2,500 + 1,200) to these figures (BR-M08.04-04). The report shows only the sums, never the two cycles.

BR-M23.04-06. Business report example (storyline amounts with what-if party locations). Period 01/12–21/12/2026, `level=union`. Suppose that করিম মিয়া and মতিন live in ইউনিয়ন A (the farm's own union), that বশির lives in the upazila town (`<pilot upazila>` পৌরসভা), and that নাসির and সোহেল have no address in the app. These locations are not part of the storyline.

| Area | Buyers with a sale | Net sales | Money owed on 21/12 (1100) |
|---|---|---|---|
| ইউনিয়ন A | 2 (করিম মিয়া ৳6,000.00, মতিন ৳1,900.00) | 7,900.00 | 900.00 (500.00 + 400.00) |
| `<pilot upazila>` পৌরসভা | 1 (বশির) | 10,000.00 | 0.00 |
| এলাকা জানা নেই | 0 | 0.00 | 6,500.00 (নাসির 3,500.00 + সোহেল 3,000.00) |
| নগদ ক্রেতা | 0 | 0.00 | — |
| **Total** | **3** | **17,900.00** | **7,400.00** |

Reconciliation (FR-M23.04-12):

- 7,900.00 + 10,000.00 = ৳17,900.00 = RPT-08 net sales (BR-M23.02-05);
- 900.00 + 6,500.00 = ৳7,400.00 = the 1100 balance on 21/12/2026 (BR-M13.04-04).

The loan to মতিন (1120) and কালাম's advance (1110) are not sales dues and stay out, as the column says "ক্রেতার বাকি".

**5. Ledger and stock effect:** None. RPT-14 reads the ledger. RPT-15 reads module data through the nightly job and writes only `report_location_stats`.

**6. Status flow:** No status. A rebuild is a `job_runs` row: `running` → `succeeded` or `failed` (Part 2b).

**7. Permissions**

Business keys (declared by `core.report`):

| Key | Label (BN / EN) | Owner | Manager | Data entry | Viewer |
|---|---|---|---|---|---|
| `core.report.area.view` | এলাকা অনুযায়ী বিক্রি ও বাকি দেখা / View sales and dues by area | ✓ | ✓ | — | ✓ |
| `core.report.area.export` | এলাকার রিপোর্ট প্রিন্ট ও export / Print and export the area report | ✓ | ✓ | — | ✓ |

Platform keys (§2.4 row "Location-wise platform report (M23.04, OI-13)"):

| Key | Super | Operations | Support | Content | Rollout | Finance | Verification |
|---|---|---|---|---|---|---|---|
| `admin.location_report.view` | ✓ | ✓ | — | — | ✓ | ✓ | — |
| `admin.location_report.export` | ✓ | ✓ | — | — | — | ✓ | — |

Setting `businesses.exclude_from_stats` needs `admin.business.update` (Super, Operations; Part 2b) [PROPOSED].

**8. Messages**

| ID | Key | Bangla | English |
|---|---|---|---|
| MSG-M23.04-01 | `core.report.area.title_platform` | এলাকাভিত্তিক প্ল্যাটফর্ম রিপোর্ট | Location-wise platform report |
| MSG-M23.04-02 | `core.report.area.suppressed` | <৫ (অল্প ব্যবসা, তাই দেখানো হয়নি) | <5 (too few businesses to show) |
| MSG-M23.04-03 | `core.report.area.no_names` | এই রিপোর্টে কোনো ব্যবসা বা মানুষের নাম নেই; ৫টির কম ব্যবসার ঘর লুকানো থাকে | This report has no business or personal names; cells of fewer than 5 businesses are hidden |
| MSG-M23.04-04 | `core.report.area.stale` | শেষ হালনাগাদ {time}; আজকের হিসাব এখনো তৈরি হয়নি | Last updated {time}; today's figures are not ready yet |
| MSG-M23.04-05 | `core.report.area.unknown_area` | এলাকা জানা নেই | Area not known |
| MSG-M23.04-06 | `core.report.area.unknown_hint` | {n} জন পক্ষের ঠিকানা নেই; পক্ষের তথ্যে এলাকা দিলে এখানে ঠিক জায়গায় দেখাবে | {n} parties have no address; add their area to show them in the right place |
| MSG-M23.04-07 | `core.report.area.dues_column` | ক্রেতার বাকি | Owed by buyers |
| MSG-M23.04-08 | `core.report.area.empty` | এই সময়ে কোনো বিক্রি বা বাকি নেই | No sales or dues in this period |
| MSG-M23.04-09 | `core.report.area.other_crops` | অন্যান্য ফসল | Other crops |
| MSG-M23.04-10 | `core.report.area.lowest_level` | এর নিচের স্তর দেখানো হয় না | Lower levels are not shown |

Also used: MSG-M23.06-02, MSG-M23.06-04, MSG-M12.01-13 (নগদ ক্রেতা), `core.common.internet_required`.

**9. Edge cases**

| Category | Case | Expected behaviour |
|---|---|---|
| Empty data | A district with no registered business | The row shows 0 for `businesses_total` with `business_count` 0. A zero count shows "০", because it reveals nobody. Every other metric is suppressed. |
| Empty data | A business with no sale or due in the period opens "এলাকা" | MSG-M23.04-08 with totals ৳0.00. |
| Duplicates | One person owns two farms in the same union | Two businesses count. `members` counts the person once per business (BR-M23.04-02). |
| Deleting a referenced record | A union is merged into another by gazette (M03.09) | At the next rebuild its businesses count under the new union for every rebuilt period. Frozen older periods keep the old union until they are rebuilt by hand (`php artisan report:location-stats --period=…`, Super). |
| Deleting a referenced record | A party with sales is archived | Its sales still count under its location. |
| Cancellation or reversal | A harvest is reversed after the rebuild | The next nightly rebuild removes it from `harvest_qty`. Until then, PG-D22 shows the earlier figure with its rebuild time. |
| Concurrency | An admin reads while the job rebuilds the same period | The rebuild replaces the period's rows in one transaction, so the admin sees either the old or the new rows, never a mix. |
| 7 days offline | A farm's phone was offline all week | Its entries reach the server when it syncs, and the next rebuild counts them on their own dates, inside the months it rebuilds. The farm counts as active when a dated entry falls within the active window. |
| Module disabled mid-flow | `agri.harvest` is switched off for a business | From the next rebuild that business adds nothing to `agri.harvest.harvest_qty` for any rebuilt period [PROPOSED]. Core metrics still count it. |
| Module disabled mid-flow | `core.sales` is switched off in a business | RPT-14 leaves its hub and its API returns `MODULE_DISABLED`. |
| Permission removed | A Rollout admin's role is removed while PG-D22 is open | The next call returns `FORBIDDEN` (admin session, M24.01). |
| Closed period | A crop year whose months are older than `report.location_months_back` | Its month rows are frozen. Season and crop-year rows are rebuilt for the current and previous ones only. |
| Mixed digits | An admin searches "উপজেলা ২" or a BBS code "47" | Digits are normalized before matching names and `geo_code` (BR-TXT-03). |
| Very large values | 100,000 businesses and 8 metrics | About 5,000 locations × 3 levels × 8 metrics × crops per period stay well within the table and its indexes. The job batches businesses 1,000 at a time. |
| Privacy | An admin narrows to a union with one business and one crop | Every cell from fewer than 5 businesses shows "<৫", in the export too. No filter can show a business ID or name. |

**10. API**

```
GET /admin/reports/location?period_kind=crop_year&period_key=2026&parent_id=…upz&level=union&business_type=farm
    &metrics=businesses_total,businesses_active,members                       admin.location_report.view
← 200 { "period": { "kind": "crop_year", "key": "2026" }, "parent": { "id": "…upz", "name_bn": "<pilot upazila>", "type": "upazila" },
        "level": "union", "computed_at": "2026-12-21T02:41:00+06:00", "min_businesses": 5,
        "rows": [
          { "location_id": "…u01", "name_bn": "ইউনিয়ন A", "values": {
              "businesses_total": { "value": "8", "suppressed": false },
              "businesses_active": { "value": "7", "suppressed": false },
              "members": { "value": "15", "suppressed": false } } },
          { "location_id": "…u03", "name_bn": "ইউনিয়ন C", "values": {
              "businesses_total": { "value": null, "suppressed": true },
              "businesses_active": { "value": null, "suppressed": true },
              "members": { "value": null, "suppressed": true } } }, "…" ],
        "total": { "businesses_active": { "value": "25", "suppressed": false }, "…": "…" } }
GET /admin/reports/location?period_kind=season&period_key=2026-kharif2&parent_id=…u01&level=union
    &metrics=agri.crop_cycle.cycles,agri.crop_cycle.cycle_area,agri.harvest.harvest_qty&dimension=…crop_dhan
← 200 { "rows": [ { "location_id": "…u01", "dimension": { "crop": "ধান", "season": "kharif2" }, "values": {
          "agri.crop_cycle.cycles": { "value": "11", "suppressed": false },
          "agri.crop_cycle.cycle_area": { "value": "382.0000", "unit": "area_dec", "suppressed": false },
          "agri.harvest.harvest_qty": { "value": "9840.000", "unit": "kg", "suppressed": false } } } ] }
POST /admin/reports/location/export                                       admin.location_report.export
→ { "period_kind": "crop_year", "period_key": "2026", "parent_id": "…upz", "level": "union", "metrics": [ "…" ], "format": "xlsx" }
← 200 { "url": "https://…/admin-exports/location-2026-…xlsx", "expires_at": "…", "rows": 4 }
GET /businesses/{b}/reports/by-area?period=custom&from=2026-12-01&to=2026-12-21&level=union     core.report.area.view
← 200 { "period": { "from": "2026-12-01", "to": "2026-12-21" }, "level": "union", "as_of": "2026-12-21T08:00:00+06:00",
        "items": [ { "location_id": "…own", "name_bn": "ইউনিয়ন A", "buyers": 2, "net_sales": "7900.00", "owed": "900.00" },
                   { "location_id": "…pou", "name_bn": "<pilot upazila> পৌরসভা", "buyers": 1, "net_sales": "10000.00", "owed": "0.00" },
                   { "location_id": null, "key": "unknown", "buyers": 0, "net_sales": "0.00", "owed": "6500.00", "parties_without_area": 2 },
                   { "location_id": null, "key": "cash_buyer", "buyers": 0, "net_sales": "0.00", "owed": null } ],
        "totals": { "net_sales": "17900.00", "owed": "7400.00", "buyers": 3 } }
GET /businesses/{b}/reports/by-area/parties?location_id=…own&period=…   core.report.area.view
POST /businesses/{b}/reports/by-area/export                               core.report.area.export (online)
Errors: VALIDATION_FAILED (level not below parent, unknown period key, metric not available), FORBIDDEN, MODULE_DISABLED,
        RATE_LIMITED
```

New table `report_location_stats` (platform, no `business_id`, no RLS by business; read only by the admin API):

| Column | Type | Null | Default | Key / check | Notes |
|---|---|---|---|---|---|
| id | bigint | N | identity | PK | |
| period_kind | varchar(10) | N | | CHECK in ('month','season','crop_year') | |
| period_key | varchar(16) | N | | | `2026-12`, `2026-kharif2`, `2026` |
| location_id | uuid | N | | FK locations | Current location after FR-M23.04-05 |
| location_type | varchar(20) | N | | As `locations.type` | Copied for filtering |
| business_type_key | varchar(40) | N | | FK business_types | |
| metric | varchar(60) | N | | | Key of BR-M23.04-02 |
| dimension | varchar(80) | N | '' | | `crop:<catalog item id>`, `crop:<id>|season:kharif2`, or empty |
| value | numeric(18,4) | N | | CHECK ≥ 0 | Count, area or kg |
| business_count | integer | N | | CHECK ≥ 0 | Distinct contributing businesses |
| computed_at | timestamptz | N | | | Rebuild time |

UNIQUE (period_kind, period_key, location_id, business_type_key, metric, dimension); INDEX (period_kind, period_key, location_type, metric). Rows are replaced per period by the job, and nothing else writes them.

Sync: none. RPT-14 is online only. RPT-15 lives in the admin panel.

**11. Audit events:**

- `admin.location_report.exported` (admin, filters, format, rows);
- `core.report.sales_by_area.exported` (business, filters, format, rows; no amounts);
- `admin.business.settings_updated` when `exclude_from_stats` changes.

The nightly job writes its `job_runs` row, not an audit event.

**12. AI:** No.

**13. Acceptance criteria**

AC-M23.04-01. Given the what-if of BR-M23.04-04, when a Rollout admin opens PG-D22 for crop year 2026 at union level in `<pilot upazila>`, then:

- unions A and D show ৭ and ৯ active farms;
- B and C show "<৫";
- the upazila total shows ২৫;
- MSG-M23.04-03 is shown.

AC-M23.04-02 (negative). Given a Support admin, when the admin calls `GET /admin/reports/location`, then `FORBIDDEN` is returned. Given a Rollout admin, when the admin calls the export, then `FORBIDDEN` is returned.

AC-M23.04-03 (negative, privacy). Given any filter, when the API answers, then no response field holds a business ID, business name, party or user, and every cell with `business_count` below 5 has `value: null`.

AC-M23.04-04. Given the storyline amounts and the what-if party locations of BR-M23.04-06, when রহিম opens the "এলাকা" tab for 01/12–21/12/2026 at union level, then:

- ইউনিয়ন A shows ৳7,900.00 and ৳900.00;
- `<pilot upazila>` পৌরসভা shows ৳10,000.00 and ৳0.00;
- "এলাকা জানা নেই" shows ৳6,500.00 with MSG-M23.04-06 (2 parties);
- the totals are ৳17,900.00 and ৳7,400.00, equal to RPT-08 and the 1100 balance.

AC-M23.04-05 (negative). Given a data entry member, when the member calls `GET /businesses/{b}/reports/by-area`, then `FORBIDDEN` is returned.

AC-M23.04-06. Given a union merged into another (`replaced_by_id`) on 15/12/2026, when the job rebuilds crop year 2026, then the businesses of the old union count under the new one, and no row is written for the old union in that period.

AC-M23.04-07 (failure). Given the nightly job fails at 02:30, when 06:00 passes, then Super and Operations admins get NTF-10, and PG-D22 shows the previous rebuild with MSG-M23.04-04.

AC-M23.04-08. Given a test business with `exclude_from_stats` = true in union A, when the job runs, then that business adds nothing to any metric or `business_count`.

---

### M23.06 · Report registry: verticals add their own reports and dashboard cards

**M23.06 · Report registry: verticals add their own reports and dashboard cards · MS4 · Core · M23 (`core.report`) · depends on M31.01, M31.03, M31.04, M31.05, M02.03, M25.05, M13.01, M13.06 · tables `modules` (cached `manifest`, keys `reports[]` and `cards[]`), `business_modules`, `role_permissions`, `memberships`, `admin_role_assignments` (all read); `audit_logs` (export events) · no entity type**

**1. Description and user story**

The report registry is how the reports hub (PG-A54, PG-W19), the dashboard (PG-A13, PG-W03), the business switcher (PG-A14) and the admin catalogue (PG-D12) find every report and dashboard card without Core knowing any vertical (Plan §1, structure rule 2: "Core কোনো vertical-এর নাম জানবে না"). Each module declares in its manifest (M31.01) the reports and cards it offers. The deploy command copies them into the module catalogue with the rest of the manifest. At run time the server resolves, for one business, one user, one platform and one app build, which entries that user may see. The result travels with the server-built menu (M31.05), so the app needs no update when a module is switched on or off.

The registry also fixes two things every registered report must follow:

- **The common report contract (BR-M23.06-04):** periods, one database snapshot, `as_of`, money as strings, totals over the whole filter, export, audit, and money columns hidden from users without the money permission.
- **The ledger reconciliation rule** of each money report (BR-M23.06-05).

It gives every R1 report and document an SRS ID (RPT-01 to RPT-19). Part 6 §6 details each report under the same ID.

This feature declares no report of its own and posts nothing.

As a farmer, I want the রিপোর্ট tab to list only the reports that apply to my farm and that I am allowed to open, so that I do not tap into "অনুমতি নেই" screens. Example (sample): on 21/12/2026 রহিম, owner of "রহিম খামার", sees 13 reports in 5 groups. A data entry member of the same farm sees 3: বাকি খাতা, ফসলের খরচ ও ফলন (quantities only) and পরিকল্পনা বনাম কাজ (BR-M23.06-06).

As the developer of a later vertical, I want to add a report and a dashboard card by declaring them in my module's manifest, so that no Core code changes and the report appears only for businesses that use my module. Example (illustration only; R3 is out of scope): the transport module declares `transport.vehicle.income` "গাড়ি অনুযায়ী আয়"; a farm without transport never sees it.

As a rollout admin, I want to see which reports and cards each module brings, with their permissions, so that I can check a module before its pilot (M24.10).

**2. Input fields**

Manifest entries are written in code and change only through code review (M31.01). Nothing here is typed in a screen.

`reports[]` entry:

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `key` | রিপোর্টের key / Report key | string | Y | `^[a-z]+\.[a-z_]+\.[a-z_]+$`, 5–80 characters, starts with the declaring module's key | — | Platform (reports and cards together) | `modules.manifest` | N |
| `doc_id` | SRS নম্বর / SRS ID | string | N | `^RPT-\d{2}$` | — | Platform | `modules.manifest` | N |
| `label_bn`, `label_en` | নাম / Name | string | Y | 2–60 characters each after BR-TXT-01 | — | — | `modules.manifest` | N |
| `description_bn`, `description_en` | এক লাইনে / One line | string | N | At most 120 characters each | Empty | — | `modules.manifest` | N |
| `kind` | ধরন / Kind | enum | Y | `report` (listed in the hub) or `document` (opened from its record, never listed) | `report` | — | `modules.manifest` | N |
| `scope` | কার জন্য / Scope | enum | Y | `business`, `user` (across the user's businesses) or `platform` (admin panel) | `business` | — | `modules.manifest` | N |
| `group` | দল / Group | enum | Y | A key of BR-M23.06-03; `platform` only with scope `platform`, `summary` only with scope `user` | — | — | `modules.manifest` | N |
| `permission` | দেখার অনুমতি / View permission | key | Y for scope `business` and `platform` | Declared in some manifest. Scope `platform` needs an `admin.*` key. Scope `user` uses the per-business key of its rows. | — | — | `modules.manifest` | N |
| `money_permission` | টাকা দেখার অনুমতি / Money permission | key | N | Declared in some manifest | Null (no money columns are hidden) | — | `modules.manifest` | N |
| `export_permission` | প্রিন্ট ও export-এর অনুমতি / Export permission | key | N | Declared in some manifest | Null (no export) | — | `modules.manifest` | N |
| `formats` | ফাইলের ধরন / File types | list | Y when `export_permission` is set | Subset of `pdf`, `xlsx`, `csv`, `png`, `text`. `png` and `text` only for `document`. | Empty | — | `modules.manifest` | N |
| `requires_modules` | আর যা চালু থাকতে হবে / Also needs modules | key list | N | Existing module keys. A Core entry may name only Core modules; a vertical entry may name Core modules and modules of its own vertical (BR-M31.01-03). | Empty | — | `modules.manifest` | N |
| `business_types` | ব্যবসার ধরন / Business types | key list | N | Existing `business_types` keys | Empty (all types) | — | `modules.manifest` | N |
| `route_app`, `route_web` | পর্দা / Screen | string | N | A route the app or web declares (M31.05) | — | Per platform | `modules.manifest` | N |
| `api` | API | string | Y for `report` | `GET` path under `/businesses/{b}/` (scope `business`), `/me/` (scope `user`) or `/admin/` (scope `platform`) | — | — | `modules.manifest` | N |
| `offline` | Internet ছাড়া / Offline | enum | Y | `local` (computed on the phone from synced data), `last_copy` (the last server copy with its time) or `none` | `none` | — | `modules.manifest` | N |
| `min_app_build` | সর্বনিম্ন app build / Lowest app build | integer | N | 1–999999 | 1 | — | `modules.manifest` | N |
| `sort` | ক্রম / Order | integer | N | 0–9999 | 500 | — | `modules.manifest` | N |

`cards[]` entry (dashboard, M23.03):

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `key` | কার্ডের key / Card key | string | Y | As `reports[].key` | — | Platform (reports and cards together) | `modules.manifest` | N |
| `label_bn`, `label_en` | নাম / Name | string | Y | 2–40 characters each | — | — | `modules.manifest` | N |
| `permission` | দেখার অনুমতি / View permission | key | N | Declared in some manifest | Null: any active member; the provider filters its own rows | — | `modules.manifest` | N |
| `money_permission` | টাকা দেখার অনুমতি / Money permission | key | N | Declared in some manifest | Null | — | `modules.manifest` | N |
| `widget` | ধরন / Widget | enum | Y | `totals` (up to 3 figures side by side), `amount_rows` (label and amount per row), `list` (rows with a title and a sub-line) | — | — | `modules.manifest` | N |
| `period_aware` | সময় অনুযায়ী / Follows the period | bool | N | JSON `true` or `false` only [PROPOSED] | false | — | `modules.manifest` | N |
| `max_rows` | সর্বোচ্চ সারি / Most rows | integer | Y for `list` | 1–10; the platform setting named in BR-M23.06-07 overrides it | 3 | — | `modules.manifest` | N |
| `empty` | খালি হলে / When empty | enum | Y | `hide` or `show` (with the card's empty message) | `show` | — | `modules.manifest` | N |
| `offline` | Internet ছাড়া / Offline | enum | Y | `local` or `last_copy` | `last_copy` | — | `modules.manifest` | N |
| `route_app`, `route_web` | চাপলে যেখানে যাবে / Opens | string | N | A declared route | — | — | `modules.manifest` | N |
| `requires_modules`, `business_types`, `min_app_build`, `sort` | — | — | N | As in `reports[]` | As in `reports[]` | — | `modules.manifest` | N |

Hub filters (PG-A54, PG-W19):

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `group` | দল / Group | chips | N | A group key the list contains | All | — | Screen only | Y |
| `q` | রিপোর্ট খুঁজুন / Find a report | text | N | 1–40 characters after BR-TXT-01; matches the Bangla and English names | — | — | Screen only | Y |

**3. Workflow and functional requirements**

Declaring (developer, release time):

1. The module's manifest lists its `reports[]` and `cards[]` beside its permissions and menu (M31.01).
2. CI runs `php artisan modules:validate`, which applies the BR-M23.06-02 rules in addition to BR-M31.01-02. Any error fails the build.
3. `modules:sync` caches the entries in `modules.manifest` and the server loads them into memory at start-up. PG-D12 gets a tab "রিপোর্ট ও কার্ড" (read only).

Using (app):

1. Every menu pull (M31.05) returns `reports` and `cards`, resolved by FR-M23.06-03. The app stores them with `menu_version`.
2. The রিপোর্ট tab (PG-A54) shows the `report` entries in their groups (BR-M23.06-03), each with name, one-line description and, when `offline` is `local`, the badge of MSG-M23.06-10.
3. Tapping an entry opens `route_app` with the report's default filters.
4. Offline:
   - entries with `offline` = `local` open and compute on the phone;
   - entries with `last_copy` show the last server copy with MSG-M23.06-03;
   - entries with `none` are shown grey with MSG-M23.06-02.
5. "প্রিন্ট / শেয়ার" on a report sends its filters to the report's export call. The file opens in the report preview (PG-A73). From there it is shared through Android's share sheet or printed through the Android print service.
6. The dashboard (PG-A13) shows the `cards` (M23.03).

Using (web): PG-W19 lists the same entries from `GET /businesses/{b}/reports` in a left column. "Excel" and "PDF" buttons appear only for the formats the user may export.

Platform: the admin panel lists the `platform` entries the admin may open (PG-D22 in R1). The business switcher (PG-A14) shows the `user` entry RPT-16.

FR-M23.06-01. Every report listed in a hub, every dashboard card and every user-level or platform report shall come from a manifest `reports[]` or `cards[]` entry. The hub, the dashboard and the admin catalogue shall hold no list of their own. No Core class shall name a vertical module, report or card; an architecture test shall fail the build otherwise (Plan §1 rule 2).

FR-M23.06-02. CI shall reject a manifest whose entries break any rule of BR-M23.06-02, with MSG-M31.01-01 naming the rule and the entry.

FR-M23.06-03. An entry shall be visible to a user in a business only when all of the following hold:

- (a) its declaring module and every key in `requires_modules` are on for the business (M31.03);
- (b) `business_types` is empty or contains the business's type;
- (c) the user holds `permission` in that business, or `permission` is null and the user is an active member;
- (d) the app's `X-App-Build` is at least `min_app_build` (the web always qualifies).

A `platform` entry needs instead the admin key in `permission`. Visible entries are ordered by group (BR-M23.06-03), then `sort`, then `key`.

FR-M23.06-04. The menu response of M31.05 shall carry the resolved `reports` and `cards`. Each entry gives:

- `key`, `doc_id`, the labels, `group`, `kind` and the route;
- `offline`;
- `export_formats`: only the formats the user may export, or empty;
- `money_visible`: whether the user holds `money_permission`, or true when it is null.

A change of modules, roles or permissions already raises `menu_version` (FR-M31.05-02), so the lists follow it. No sync entity is added.

FR-M23.06-05. `GET /businesses/{b}/reports` shall return the same resolved `report` entries and their groups for the web. `GET /admin/reports` shall return the catalogue (all entries of all modules, with their rules) to holders of `admin.module.view`.

FR-M23.06-06. A call to the API of an entry the user may not see shall be refused by the server, never only hidden (FR-M02.03-R07): `MODULE_DISABLED` when a module in (a) is off, otherwise `FORBIDDEN`.

FR-M23.06-07. When an entry has `money_permission` and the user lacks it:

- the report's API shall leave out every money key, as M08.04 does;
- its export shall leave out the money columns;
- the response shall carry `money_visible: false`;
- the screen shall show MSG-M23.06-08 once above the table.

FR-M23.06-08. Every `report` entry's API shall follow the report contract of BR-M23.06-04. A new report that cannot follow a rule of it shall say so in its own feature and name the rule.

FR-M23.06-09. Export shall be one call, `POST <api>/export`, with the report's filters plus `format` and `language`. It shall:

- need the entry's `export_permission` and internet;
- refuse a format not in `formats` (MSG-M23.06-11);
- refuse more than `report.export_max_rows` rows with `VALIDATION_FAILED`, rule `too_many_rows` (MSG-M23.06-04);
- make the file synchronously and store it in object storage under the business's prefix;
- return a signed URL that expires after `report.export_url_minutes`;
- have the file deleted after `report.export_retention_hours`;
- allow at most `report.export_per_user_hour` exports per user per hour, then `RATE_LIMITED`;
- write the audit event of BR-M23.06-04.

The export endpoints already specified for RPT-01, RPT-03, RPT-04 and RPT-05 keep their paths and are this call, with the method `POST` and the body above (FR-M13.06-12, FR-M13.02-09, FR-M13.04-11, FR-M10.02-11).

FR-M23.06-10. Export files shall carry a header with:

- the business name;
- the report title;
- the filters in words and the period;
- `as_of`;
- the name of the user who made it;
- "পৃষ্ঠা {n} / {m}" on PDFs.

The footer shall read "হিসাবডালি দিয়ে তৈরি".

| Format | Rules |
|---|---|
| PDF | A4 portrait (landscape when there are more than 7 columns), with an embedded Bangla font. Bangla shaping must be correct; this is proven in the spike of OI-113 before MS4. |
| XLSX | Money and quantities as numeric cells with 2 and 3 decimals and Indian grouping (BR-NUM-04). Dates as date cells. One sheet per table. |
| CSV | UTF-8 with BOM, ASCII digits, plain numbers (`6000.00`). |

FR-M23.06-11. The export language shall be the `language` sent, else the user's UI language. `document` entries default to the business's `document_language` (M12.04).

FR-M23.06-12. PG-D12 shall show, per module, a tab "রিপোর্ট ও কার্ড" listing every entry with:

- `doc_id`, key, names and kind;
- scope, the permission keys and `requires_modules`;
- formats and offline mode;
- the number of businesses where the declaring module is on.

Nothing on the tab can be edited (MSG-M31.01-05).

FR-M23.06-13. For every money report, an automated test shall check its BR-M23.06-05 reconciliation on the Part 6 §11 test data. A nightly job at `report.reconcile_hour` shall check it again [PROPOSED]:

- **Scope:** every business with entries posted since the last run.
- **Periods:** the previous day and the current month.
- **On a difference:** it shall write the audit event `core.report.reconcile.failed`, with the report, the business, the period and the two figures, and raise NTF-10 to the admins (scope added in this part). The notice carries only the report, the business ID and the period; the two figures stay in the audit event (FR-M26.03-15, FR-NTF-19 in Part 6). The business sees nothing until an admin has looked [PROPOSED, OI-138].

FR-M23.06-14. `user` entries (RPT-16) shall appear only on the business switcher (PG-A14, PG-W02). `document` entries shall never be listed in a hub; each opens from its record (a memo from its voucher, a crop cycle summary from PG-A22).

FR-M23.06-15. Resolving the lists for one request shall read the in-memory catalogue and the request's already loaded modules and permissions. It shall add no more than 20 ms at p95 to the menu call [PROPOSED].

**4. Business rules**

BR-M23.06-01. R1 report catalogue. These are the SRS IDs; Part 6 §6 details each under the same ID. "Local" offline means computed on the phone from synced data; for ledger-based reports, only within the 400-day window and only for holders of `core.ledger.ledger.view` (FR-M13.06-10). Documents (kind `document`) open from their record.

| RPT | Key | Name (BN / EN) | Feature that owns the figures | Declared by (module) | Kind · scope · group | Screens | API | View · money · export permission | Formats | Offline |
|---|---|---|---|---|---|---|---|---|---|---|
| RPT-01 | `core.ledger.profit_loss` | লাভ-ক্ষতি / Profit and loss (business, crop cycle, plot, machine, store) | M13.06 | `core.ledger` | report · business · money | PG-A55, PG-W19 | `GET /businesses/{b}/reports/profit-loss` | `core.ledger.profit.view` · — · `core.ledger.profit.export` | pdf, xlsx | Local |
| RPT-02 | `core.asset.profit_by_asset` | সম্পদ অনুযায়ী লাভ-ক্ষতি / Profit by plot, machine and store | M33.02 | `core.asset` | report · business · money | PG-A19, PG-A28, PG-W04, PG-W09; hub opens PG-A55 split by plot | `GET /businesses/{b}/assets/{id}/profit-loss` | `core.ledger.profit.view` and the asset type's view key · — · `core.ledger.profit.export` (through RPT-01 with the split) | pdf, xlsx | Local |
| RPT-03 | `core.ledger.cashbook` | ক্যাশবুক / Cashbook | M13.02 | `core.ledger` | report · business · money | PG-A48, PG-W17 | `GET /businesses/{b}/cashbook` | `core.ledger.ledger.view` · — · `core.ledger.cashbook.export` | pdf, xlsx | Local |
| RPT-04 | `core.ledger.dues` | পাওনা-দেনা / Receivables and payables, with ageing | M13.04 | `core.ledger` | report · business · parties | PG-A53, PG-A57 tab "বাকি", PG-W17 | `GET /businesses/{b}/dues` | `core.ledger.dues.view` · — · `core.ledger.dues.export` | csv, pdf | Local |
| RPT-05 | `core.party.ledger` | বাকি খাতা ও হিসাবের কাগজ / Party ledger and statement | M10.02 | `core.party` | report · business · parties | PG-A38, PG-W12 (the hub opens the party list) | `GET /businesses/{b}/parties/{id}/ledger` | `core.party.ledger.view` · — · `core.party.ledger.export` | pdf, text | Local |
| RPT-06 | `core.ledger.trial_balance` | রেওয়ামিল / Trial balance | M13.01 (view); export M23.02 | `core.ledger` | report · business · money | M13.01 accounts screen (PG-A48 "রেওয়ামিল", PG-W17) | `GET /businesses/{b}/ledger/trial-balance` | `core.ledger.ledger.view` · — · `core.ledger.ledger.export` (new) | pdf, xlsx | Local |
| RPT-07 | `core.ledger.account_statement` | খাতের খতিয়ান / Account statement | M13.01 (view); export M23.02 | `core.ledger` | report · business · money | M13.01 accounts screen | `GET /businesses/{b}/accounts/{id}/statement` | `core.ledger.ledger.view` · — · `core.ledger.ledger.export` | pdf, xlsx | Local |
| RPT-08 | `core.report.sales` | বিক্রির রিপোর্ট / Sales report | M23.02 | `core.report`, requires `core.sales` | report · business · trade | PG-A57 tab "বিক্রি", PG-W19 | `GET /businesses/{b}/reports/sales` | `core.report.sales.view` · `core.ledger.ledger.view` (cost and margin) · `core.report.sales.export` | pdf, xlsx, csv | Local |
| RPT-09 | `core.report.expense` | খরচের রিপোর্ট / Expense report | M23.02 | `core.report` | report · business · money | PG-A57 tab "খরচ", PG-W19 | `GET /businesses/{b}/reports/expenses` | `core.report.expense.view` · — · `core.report.expense.export` | pdf, xlsx, csv | Local |
| RPT-10 | `core.report.stock` | মজুদের রিপোর্ট / Stock report | M23.02 | `core.report`, requires `core.inventory` | report · business · trade | PG-A57 tab "মজুদ", PG-W19 | `GET /businesses/{b}/reports/stock` | `core.report.stock.view` · `core.ledger.ledger.view` (cost and value) · `core.report.stock.export` | pdf, xlsx, csv | Local (as of today) |
| RPT-11 | `agri.harvest.crop_results` | ফসলের খরচ ও ফলন / Crop cost and yield | M08.04; hub entry and export M23.01 | `agri.harvest` | report · business · farm | PG-A56, PG-W19 | `GET /businesses/{b}/crop-results` | `agri.crop_cycle.cycle.view` · `core.ledger.ledger.view` · `agri.crop_cycle.cycle.export` | pdf, xlsx | Local |
| RPT-12 | `agri.harvest.cycle_summary` | ফসলের চক্রের সারাংশ / Crop cycle summary sheet | M23.01 | `agri.harvest` | document · business · farm | PG-A22 ⋮ "সারাংশ শেয়ার" → PG-A73 | `GET /businesses/{b}/operations/{id}/summary` (data); `POST /businesses/{b}/operations/{id}/summary-sheet` (web file) | `agri.crop_cycle.cycle.view` · `core.ledger.ledger.view` · `agri.crop_cycle.cycle.export` | pdf, png | Local (made on the phone) |
| RPT-13 | `agri.crop_cycle.plan_vs_actual` | পরিকল্পনা বনাম কাজ / Crop calendar: planned vs actual | M06.04 | `agri.crop_cycle` | report · business · farm | PG-A24, PG-A22, PG-W07 | `GET /businesses/{b}/operations/{id}/plan-vs-actual`; export `POST /businesses/{b}/operations/{id}/plan-vs-actual/export` (FR-M06.04-17) | `agri.crop_cycle.schedule.view` · — · `agri.crop_cycle.schedule.export` | pdf, xlsx | Local |
| RPT-14 | `core.report.sales_by_area` | এলাকা অনুযায়ী বিক্রি ও পাওনা / Sales and receivables by area [PROPOSED, OI-13] | M23.04 | `core.report`, requires `core.sales` | report · business · area | PG-A57 tab "এলাকা", PG-W19 | `GET /businesses/{b}/reports/by-area` | `core.report.area.view` · — · `core.report.area.export` | pdf, xlsx, csv | None |
| RPT-15 | `core.report.platform_by_location` | এলাকাভিত্তিক প্ল্যাটফর্ম রিপোর্ট / Location-wise platform report | M23.04 | `core.report` | report · platform · platform | PG-D22 | `GET /admin/reports/location` | `admin.location_report.view` · — · `admin.location_report.export` | xlsx, csv | — (admin web) |
| RPT-16 | `core.report.combined_summary` | সব ব্যবসা মিলিয়ে / Combined summary of the user's businesses | M01.04, M13.06; card figures M23.03 | `core.report` | report · user · summary | PG-A14, PG-W02 | `GET /me/businesses/summary` | `core.report.summary.view` in each business · — · none | — | Last copy |
| RPT-17 | `core.sales.memo` | বিক্রির মেমো, টাকা পাওয়ার রসিদ, ফেরতের রসিদ / Sale memo, money receipt, return receipt | M12.04 | `core.sales` | document · business · trade | PG-A42 | `GET /businesses/{b}/vouchers/{id}/memo` | `core.sales.memo.share` and the voucher type's view key · — · `core.sales.memo.share` | pdf, png | Local (made on the phone) |
| RPT-18 | `core.purchase.memo` | কেনার মেমো / Purchase memo | M11.01 (figures); layout and endpoint in Part 6 §6, made by the M12.04 renderer | `core.purchase` | document · business · trade | PG-A43 detail, PG-W14 | `GET /businesses/{b}/vouchers/{id}/memo` (voucher types `purchase`, `supplier_payment`, `purchase_return`) | the voucher type's view key · — · `core.purchase.memo.share` [PROPOSED] | pdf, png | Local (made on the phone) |
| RPT-19 | `agri.labor.wage_slip` | মজুরির কাগজ / Wage slip | M07.02, M07.03 (figures); layout and endpoint in Part 6 §6, made by the M12.04 renderer | `agri.labor` | document · business · parties | PG-A26, PG-A27, PG-A42, PG-W08 (FR-M07.03-16, -17) | `GET /businesses/{b}/workers/{party_id}/wage-slip?from=…&to=…` [PROPOSED] | `agri.labor.attendance.view` and `agri.labor.wage.view` · — · `agri.labor.wage_slip.share` [PROPOSED] | pdf, png | Local (made on the phone) |

Lists that already have their own export, such as vouchers (M13.12), activities, harvests, lots, other uses and parties, are lists, not registry reports. They keep their own export keys.

BR-M23.06-02. CI rules for entries. Each is a build error; MSG-M31.01-01 names the rule.

| Rule | Example of a failure |
|---|---|
| Key matches the pattern and starts with the declaring module's key | `agri.harvest` declares `core.report.yield` |
| Key unique across all reports and cards | `core.ledger.dues` declared as a report by `core.ledger` and as a card by `core.report` |
| Labels present in both languages | `label_en` missing |
| `permission`, `money_permission` and `export_permission` exist in some manifest; a `platform` entry uses an `admin.*` key; a `business` entry never does | `export_permission: core.report.sales.print` not declared |
| `formats` set exactly when `export_permission` is set; `png` and `text` only for `document` | An `xlsx` format with no export permission |
| Layer rule on `requires_modules`: a Core entry names only Core modules; a vertical entry names Core modules and its own vertical's modules | `core.report.sales` requires `agri.harvest` |
| `api` prefix matches the scope | A `user` entry with `/businesses/{b}/…` |
| `route_app` and `route_web` are declared routes, and unique per platform among entries | Two reports with `/reports/sales` |
| `doc_id`, when set, is unique | Two entries with RPT-08 |
| `group` allowed for the scope | Group `platform` with scope `business` |

BR-M23.06-03. Groups and their order [PROPOSED]:

| Group | BN / EN label | Message key | Order | Used by |
|---|---|---|---|---|
| `money` | টাকা-পয়সা / Money | `core.report.group.money` | 10 | RPT-01, RPT-02, RPT-03, RPT-06, RPT-07, RPT-09 |
| `trade` | কেনা-বেচা ও মজুদ / Sales and stock | `core.report.group.trade` | 20 | RPT-08, RPT-10 |
| `parties` | বাকি ও পক্ষ / Dues and parties | `core.report.group.parties` | 30 | RPT-04, RPT-05 |
| `farm` | খামার / Farm | `core.report.group.farm` | 40 | RPT-11, RPT-13 |
| `area` | এলাকা / Area | `core.report.group.area` | 50 | RPT-14 |
| `summary` | সব ব্যবসা / All businesses | `core.report.group.summary` | 60 | RPT-16 (shown on PG-A14) |
| `platform` | প্ল্যাটফর্ম / Platform | `core.report.group.platform` | 70 | RPT-15 (admin) |

A group with no visible entry is not shown. The group label "খামার" belongs to the group key, not to a module, so Core still names no vertical.

BR-M23.06-04. The report contract. Every `report` entry follows it.

| # | Rule | Source |
|---|---|---|
| 1 | Period presets `today`, `this_week`, `this_month`, `this_season`, `this_fy`, `custom`, resolved in Asia/Dhaka exactly as FR-M13.06-09; a custom span of at most `report.profit_max_years` years; `to` not after today; `to` ≥ `from` | M13.06 |
| 2 | A ledger line counts on its `entry_date`. A line posted late counts on the date it was posted, and the response gives `late_entries` (their count) so the screen can show MSG-M13.06-17. Figures for dates on or before the lock date never change. | BR-POST-08, FR-M13.06-02 |
| 3 | One read-only database snapshot per response, so that rows always add up to the totals; the response carries `as_of` | FR-M13.06-16 |
| 4 | Money and quantities as strings (`"6000.00"`, `"200.000"`); sums as unbounded `numeric`, never stored | FR-API-03, FR-M13.06-18 |
| 5 | Totals cover the whole filter, not the page; lists page by `limit` (default 25, at most 100) and `cursor` | §3.0.4 |
| 6 | Reversed records stay visible: the original on its date and the reversal as its own row on its own date, unless the report's `hide_reversed` filter hides both | FR-M10.02-08 |
| 7 | On the phone: the figures come from synced data, with "শেষ sync {time}" and the count of this phone's unsent entries, which are never added in (MSG-M13.06-04); a period outside the phone's data needs internet (MSG-M13.06-05) | FR-M13.06-10 |
| 8 | Money columns are left out for users without `money_permission` (FR-M23.06-07) | M08.04 |
| 9 | Labels of rows and sections come from message keys; numbers are shown with Bangla digits in Bangla (BR-NUM-04) | §3.0.13 |
| 10 | Export through FR-M23.06-09; audit event `<report key>.exported` with filters, format, row count and no amounts. Events already named by their features keep their names: `core.ledger.profit.exported`, `core.ledger.dues.exported`, `core.ledger.cashbook.exported`, `core.party.ledger.exported` | FR-AUD-01 |
| 11 | Reading a report writes no audit event | M13.06 |
| 12 | A business of 200,000 ledger lines in a year gets its first page within 2 s at p95 on the server [PROPOSED] | FR-M13.06-17 |

BR-M23.06-05. Reconciliation rule of each money report. Each must hold to the paisa for any period. Part 6 §11 tests each rule.

| Report | Must equal | Ledger side |
|---|---|---|
| RPT-01 income and expense | Σ (credit − debit) on `income` accounts; Σ (debit − credit) on `expense` accounts | FR-M13.06-01 |
| RPT-02 one asset | Its row in the RPT-01 split by plot, machine or store | FR-M33.02-13 |
| RPT-03 closing per account | The account's balance on that day | FR-M13.02-06 |
| RPT-04 totals per group | The balances of 1100, 2010, 2020 with 1110, 1120, 2100 and 2110 | BR-M13.04-04 |
| RPT-05 closing | Σ `party_balances.balance` of the party's accounts | FR-M10.02-02 |
| RPT-06 | Σ debit balances = Σ credit balances | FR-M13.01-05 |
| RPT-07 closing | The account's balance on the end date | M13.01 |
| RPT-08 net sales; cost of goods sold | Σ (credit − debit) on 4010 and 4020 less Σ (debit − credit) on 4900; Σ (debit − credit) on 5010 for sale and sales-return vouchers | BR-M23.02-02 |
| RPT-09 total | Scope `all`: the expense of RPT-01 for the same period. Scope `running`: the "চাষ ও চালানোর খরচ" section total of RPT-01 (FR-M13.06-05) | BR-M23.02-03 |
| RPT-10 value per stock account | The balances of 1200, 1210 and 1220 on the date | BR-M23.02-04 |
| RPT-11 profit of a cycle | RPT-01 for that `operation_id` over the cycle's life | FR-M08.04-10 |
| RPT-14 sales column total; receivable column total | RPT-08 net sales for the period; the 1100 balance on the end date | FR-M23.04-12 |
| Dashboard money cards | RPT-01 totals for the period; Σ of payment accounts; RPT-04 totals | BR-M23.03-02 |

BR-M23.06-06. Resolution example (storyline, 21/12/2026). In business "রহিম খামার", every R1 module is on except `ai.assistant`, and the roles are the Part 1 §2.3 templates.

| User | Role | Hub (count) | Cards |
|---|---|---|---|
| রহিম | Owner | টাকা-পয়সা: RPT-01, RPT-02, RPT-03, RPT-06, RPT-07, RPT-09 · কেনা-বেচা ও মজুদ: RPT-08, RPT-10 · বাকি ও পক্ষ: RPT-04, RPT-05 · খামার: RPT-11, RPT-13 · এলাকা: RPT-14 (13) | All 6 of BR-M23.06-07 |
| সেলিম | Manager | The same 13 | All 6 |
| A viewer | Viewer | The same 13 | All 6 |
| A data entry member | Data entry | বাকি ও পক্ষ: RPT-05 · খামার: RPT-11 (quantities only, as M08.04), RPT-13 (3) | আজকের কাজ, চলমান ফসল (without cost), মজুদ কম (3) |

What-if: the owner switches `core.sales` off.

- RPT-08 and RPT-14 leave every hub at the next menu pull. `GET …/reports/sales` then returns `MODULE_DISABLED`.
- RPT-04 still lists buyers' dues, because the money is still owed (M13.04).
- The dashboard is unchanged.

In the admin panel, an operations admin sees RPT-15 only.

BR-M23.06-07. Dashboard card catalogue (rendered by M23.03):

| Card key | Name (BN / EN) | Declared by | Permission | Money permission | Widget | Follows the period | Offline | Opens | Order | When empty |
|---|---|---|---|---|---|---|---|---|---|---|
| `core.ledger.period_totals` | আয়, খরচ, লাভ / Income, expense, profit | `core.ledger` (M13.06) | `core.ledger.profit.view` | — | totals | Yes | Local | PG-A55 | 10 | Show (৳0.00) |
| `core.ledger.cash_bank` | নগদ ও ব্যাংক / Cash and bank | `core.ledger` (M13.02) | `core.ledger.ledger.view` | — | amount_rows | No | Local | PG-A48 | 20 | Show |
| `core.ledger.dues` | পাবো ও দেবো / To receive and to pay | `core.ledger` (M13.04) | `core.ledger.dues.view` | — | amount_rows | No | Local | PG-A53 | 30 | Show |
| `core.operation.today_tasks` | আজকের কাজ / Today's tasks | `core.operation` (M41.03) | Null (each occurrence filtered by its schedule type's view key) | — | list, `dashboard.tasks_max` | No | Local | PG-A24 | 40 | Show |
| `agri.crop_cycle.running_cycles` | চলমান ফসল / Crops growing now | `agri.crop_cycle` (M06.01) | `agri.crop_cycle.cycle.view` | `core.ledger.ledger.view` (cost so far) | list, `dashboard.cycles_max` | No | Local | PG-A22 (row), PG-A20 ("সব") | 50 | Show |
| `core.inventory.low_stock` | মজুদ কম / Low stock | `core.inventory` (M09.04) | `core.inventory.stock.view` | — | list, `dashboard.low_stock_max` | No | Local | PG-A31 with "শুধু কম মজুদ" | 60 | Hide |

BR-M23.06-08. A vertical adds a report (illustration only; R3 is out of scope). The R3 transport module would declare:

```php
'reports' => [[
  'key' => 'transport.vehicle.income', 'label_bn' => 'গাড়ি অনুযায়ী আয়', 'label_en' => 'Income by vehicle',
  'kind' => 'report', 'scope' => 'business', 'group' => 'money',
  'permission' => 'core.ledger.profit.view', 'export_permission' => 'core.ledger.profit.export',
  'formats' => ['pdf', 'xlsx'], 'api' => '/businesses/{b}/reports/profit-loss?group_by=vehicle',
  'route_app' => '/reports/vehicle-income', 'offline' => 'local', 'sort' => 30 ]],
```

The farm business never sees it, because `transport.vehicle` is off there. No Core file changes. The `group_by=vehicle` value would be added to M13.06 by the same release, through the asset key of M33.02.

The R1 declaration of RPT-11 by `agri.harvest`:

```php
'reports' => [[
  'key' => 'agri.harvest.crop_results', 'doc_id' => 'RPT-11',
  'label_bn' => 'ফসলের খরচ ও ফলন', 'label_en' => 'Crop cost and yield',
  'description_bn' => 'প্রতি মণের খরচ, ফলন আর লাভ', 'description_en' => 'Cost per maund, yield and profit',
  'kind' => 'report', 'scope' => 'business', 'group' => 'farm',
  'permission' => 'agri.crop_cycle.cycle.view', 'money_permission' => 'core.ledger.ledger.view',
  'export_permission' => 'agri.crop_cycle.cycle.export', 'formats' => ['pdf', 'xlsx'],
  'api' => '/businesses/{b}/crop-results', 'route_app' => '/reports/crop-results', 'route_web' => '/reports/crop-results',
  'offline' => 'local', 'sort' => 10 ]],
```

**5. Ledger and stock effect:** None. The registry decides who sees what; it reads no figure and posts nothing.

**6. Status flow:** No status. Entries live in code, and a release changes them (M31.01). Visibility is computed per request (FR-M23.06-03) and is never stored.

**7. Permissions:** This feature adds no key of its own. Each entry names the keys it needs (BR-M23.06-01, BR-M23.06-07). The admin tab on PG-D12 uses `admin.module.view` (existing, M31.01). The report and export keys introduced for RPT-06 to RPT-15 are listed with M23.01, M23.02 and M23.04 and in the tail of this part.

**8. Messages**

| ID | Key | Bangla | English |
|---|---|---|---|
| MSG-M23.06-01 | `core.report.hub.empty` | আপনার দেখার মতো কোনো রিপোর্ট এই ব্যবসায় নেই | There are no reports you can open in this business |
| MSG-M23.06-02 | `core.report.hub.needs_internet` | এই রিপোর্ট দেখতে internet লাগবে | This report needs internet |
| MSG-M23.06-03 | `core.report.hub.last_copy` | {time}-এর হিসাব; internet পেলে হালনাগাদ হবে | Figures as of {time}; they update when internet is available |
| MSG-M23.06-04 | `core.report.export.too_many_rows` | একবারে সর্বোচ্চ {max}টি সারি নামানো যায়, এখানে {rows}টি। সময় বা বাছাই ছোট করুন। | At most {max} rows can be exported at once; this has {rows}. Narrow the period or the filters. |
| MSG-M23.06-05 | `core.report.export.ready` | ফাইল তৈরি: {file}। {minutes} মিনিটের মধ্যে নামিয়ে নিন। | The file is ready: {file}. Download it within {minutes} minutes. |
| MSG-M23.06-06 | `core.report.export.failed` | ফাইল তৈরি করা যায়নি। একটু পরে আবার চেষ্টা করুন। (কোড: {trace}) | The file could not be made. Try again later. (Code: {trace}) |
| MSG-M23.06-07 | `core.report.export.link_expired` | লিংকের মেয়াদ শেষ। আবার ফাইল তৈরি করুন। | The link has expired. Make the file again. |
| MSG-M23.06-08 | `core.report.money_hidden` | টাকার অঙ্ক দেখার অনুমতি আপনার নেই, তাই শুধু পরিমাণ দেখানো হলো | You may not see amounts, so only quantities are shown |
| MSG-M23.06-09 | `core.report.hub.update_app` | এই রিপোর্ট দেখতে app হালনাগাদ করুন | Update the app to open this report |
| MSG-M23.06-10 | `core.report.hub.offline_badge` | internet ছাড়াও চলে | Works without internet |
| MSG-M23.06-11 | `core.report.export.format_not_allowed` | এই রিপোর্ট {format} হিসেবে নামানো যায় না | This report cannot be exported as {format} |
| MSG-M23.06-12 | `core.report.hub.entry_gone` | এই রিপোর্ট এখন আপনার জন্য খোলা নেই | This report is no longer open to you |
| MSG-M23.06-13 | `core.report.hub.search_empty` | "{q}" নামে কোনো রিপোর্ট পাওয়া যায়নি | No report found for "{q}" |

Also used: MSG-M31.01-01 (CI), MSG-M31.01-05 (catalogue read only), MSG-M13.06-04, MSG-M13.06-05, MSG-M13.06-17, `core.common.internet_required`, `core.auth.forbidden`, `core.registry.module.disabled`.

**9. Edge cases**

| Category | Case | Expected behaviour |
|---|---|---|
| Empty data | A data entry member in a business with `agri.crop_cycle` off and no party-ledger right | No `report` entry is visible. The রিপোর্ট tab leaves that member's menu (M31.05 drops a tab with no entries). A deep link to PG-A54 shows MSG-M23.06-01. |
| Empty data | A new business with no entries opens a visible report | The report shows its own empty message, for example MSG-M13.06-01. The registry is not involved. |
| Duplicates | Two manifests declare the same key, or a key is both a report and a card | CI fails (BR-M23.06-02). Nothing reaches production. |
| Duplicates | The export button is tapped twice | Two files are made and both count towards `report.export_per_user_hour`. The app disables the button until the first answer arrives. Exports are reads, so no idempotency key is needed. |
| Deleting a referenced record | A release removes a report entry whose key appears in old audit events | The audit events stay, with the key as text. The entry leaves every hub at the next menu pull; a phone still holding it gets MSG-M23.06-12 from its API. |
| Cancellation or reversal | N/A | The registry holds no records; reversals belong to the reports' sources. |
| Concurrency | The owner removes `core.report.sales.view` from a viewer while the viewer has the sales report open | The viewer's next call returns `FORBIDDEN`. The next menu pull removes the entry. A file already downloaded stays with the viewer, and its export is in the audit log. |
| 7 days offline | A phone offline for 7 days opens the hub | It lists the entries of the last menu pull. `local` entries open with "শেষ sync". RPT-14 is grey with MSG-M23.06-02. An entry the user lost meanwhile still opens locally until the next pull; the server refuses its export, and its figures were already on the phone. |
| Module disabled mid-flow | `core.inventory` is switched off while PG-A57 "মজুদ" is open on the web | The next call returns `MODULE_DISABLED` with `core.registry.module.disabled`. The tab disappears at the next menu load. Stock figures stay in RPT-01 and RPT-06 through the ledger. |
| Permission removed | `core.ledger.ledger.view` is removed from a viewer who keeps `core.report.stock.view` | RPT-10 still opens, without cost and value columns (FR-M23.06-07, MSG-M23.06-08). The money cards leave that viewer's dashboard. |
| Closed period | A report is exported for 01/11/2026–30/11/2026 after the lock date 30/11/2026 | The same figures every time (BR-M23.06-04 rule 2). The file header shows the lock date. |
| Mixed digits | Hub search "রিপোর্ট ২" or "report 2" | Digits are normalized (BR-TXT-03) before matching names; no report has a digit in its name, so MSG-M23.06-13. |
| Very large values | A manifest with 40 reports and 20 cards, or an export of 12,000 rows | The catalogue loads in memory (FR-M23.06-15). The export is refused with MSG-M23.06-04 naming 5,000 and 12,000. |
| Version | App build 120; a report declares `min_app_build` 130 | The entry is left out of build 120's menu. A deep link shows MSG-M23.06-09. |

**10. API**

```
GET /businesses/{b}/menu?platform=app            token (member); X-App-Build: 120     (M31.05, now with reports and cards)
← 200 { "menu_version": 9, "business_type": "farm", "tabs": [ "…" ], "quick_entry": [ "…" ],
        "reports": [
          { "key": "core.ledger.profit_loss", "doc_id": "RPT-01", "group": "money", "kind": "report",
            "label_bn": "লাভ-ক্ষতি", "label_en": "Profit and loss", "route": "/reports/profit-loss",
            "offline": "local", "export_formats": ["pdf"], "money_visible": true },
          { "key": "core.report.sales_by_area", "doc_id": "RPT-14", "group": "area", "kind": "report",
            "label_bn": "এলাকা অনুযায়ী বিক্রি ও পাওনা", "label_en": "Sales and receivables by area",
            "route": "/reports/by-area", "offline": "none", "export_formats": ["pdf"], "money_visible": true }, "…" ],
        "cards": [
          { "key": "core.ledger.period_totals", "widget": "totals", "period_aware": true, "offline": "local",
            "route": "/reports/profit-loss", "money_visible": true },
          { "key": "core.inventory.low_stock", "widget": "list", "max_rows": 3, "empty": "hide", "offline": "local",
            "route": "/stock?low=1", "money_visible": true }, "…" ],
        "permissions": [ "…" ] }
GET /businesses/{b}/reports                      token (member)
← 200 { "groups": [ { "key": "money", "label_bn": "টাকা-পয়সা", "label_en": "Money", "count": 6 },
                    { "key": "trade", "label_bn": "কেনা-বেচা ও মজুদ", "label_en": "Sales and stock", "count": 2 }, "…" ],
        "items": [ { "key": "core.report.sales", "doc_id": "RPT-08", "group": "trade", "kind": "report",
                     "label_bn": "বিক্রির রিপোর্ট", "label_en": "Sales report",
                     "description_bn": "কবে, কাকে, কী, কত দামে বিক্রি হলো", "route": "/reports/sales",
                     "export_formats": ["pdf", "xlsx", "csv"], "money_visible": true }, "…" ],
        "menu_version": 9 }
POST /businesses/{b}/reports/sales/export        core.report.sales.export (online)      (the shape of every export, FR-M23.06-09)
→ { "period": "custom", "from": "2026-12-01", "to": "2026-12-21", "group_by": "voucher", "format": "xlsx", "language": "bn" }
← 200 { "url": "https://…/exports/…/sales-2026-12-01-2026-12-21.xlsx", "expires_at": "2026-12-21T18:15:00+06:00",
        "rows": 3, "file_name": "sales-2026-12-01-2026-12-21.xlsx" }
GET /admin/reports?module=agri.harvest           admin.module.view
← 200 { "items": [ { "key": "agri.harvest.crop_results", "doc_id": "RPT-11", "kind": "report", "scope": "business",
                     "group": "farm", "permission": "agri.crop_cycle.cycle.view", "money_permission": "core.ledger.ledger.view",
                     "export_permission": "agri.crop_cycle.cycle.export", "formats": ["pdf", "xlsx"],
                     "requires_modules": [], "offline": "local", "min_app_build": 1, "businesses_module_on": 14 },
                   { "key": "agri.harvest.cycle_summary", "doc_id": "RPT-12", "kind": "document", "…": "…" } ],
        "cards": [] }
Errors: FORBIDDEN, MODULE_DISABLED (calls to a hidden report's API), VALIDATION_FAILED (export: rule too_many_rows,
        format not allowed), RATE_LIMITED (export), APP_VERSION_UNSUPPORTED
```

**11. Audit events:**

- Each export: `<report key>.exported`, for example `core.report.sales.exported`, with filters, format, rows and no amounts. Events already named by their own features keep their names (BR-M23.06-04 rule 10).
- `core.registry.manifest.synced` (M31.01) now also lists the reports and cards added and removed.
- `core.report.reconcile.failed` (actor `system`): report key, business, period, report figure and ledger figure.

**12. AI:** No. The R2 question-answer feature (M36.04) will read reports only through this registry and the user's permissions.

**13. Acceptance criteria**

AC-M23.06-01. Given business "রহিম খামার" with every R1 module on except `ai.assistant`, when রহিম (Owner) pulls the menu on 21/12/2026, then:

- `reports` holds the 13 entries of BR-M23.06-06 in the groups টাকা-পয়সা (6), কেনা-বেচা ও মজুদ (2), বাকি ও পক্ষ (2), খামার (2) and এলাকা (1);
- `cards` holds the 6 cards of BR-M23.06-07 in their order.

AC-M23.06-02 (negative). Given a data entry member of the same business, when the member calls `GET /businesses/{b}/reports/sales`, then `FORBIDDEN` is returned, and the member's hub lists only RPT-05, RPT-11 (with `money_visible: false`) and RPT-13.

AC-M23.06-03. Given the owner switches `core.sales` off, when the next menu pull is made, then:

- RPT-08 and RPT-14 are absent;
- `GET …/reports/sales` returns `MODULE_DISABLED`;
- RPT-04 still lists করিম মিয়া's ৳500.00 due.

AC-M23.06-04 (negative). Given a manifest in which `core.report.sales` lists `agri.harvest` in `requires_modules`, when CI runs, then the build fails with MSG-M31.01-01 naming the layer rule and the key.

AC-M23.06-05 (negative). Given `report.export_max_rows` = 5,000, when a sales export would contain 12,000 rows, then `VALIDATION_FAILED` with rule `too_many_rows` and MSG-M23.06-04 ("৫,০০০", "১২,০০০") is returned, no file is made and no audit event is written.

AC-M23.06-06 (offline). Given a phone offline since its last menu pull, when রহিম opens the রিপোর্ট tab, then RPT-01 opens with figures from synced entries and "শেষ sync", and RPT-14 is grey with MSG-M23.06-02.

AC-M23.06-07 (concurrency). Given a viewer whose `core.report.sales.view` is removed while the viewer is reading the sales report on the web, when the viewer changes a filter, then the call returns `FORBIDDEN` and the next menu load no longer lists RPT-08.

AC-M23.06-08. Given a viewer without `core.ledger.ledger.view` who holds `core.report.stock.view`, when the viewer opens RPT-10, then the response has `money_visible: false` and no `avg_cost` or `value` keys, the screen shows MSG-M23.06-08 once, and an export has no value column.

AC-M23.06-09 (negative). Given app build 120 and an entry with `min_app_build` 130, when the menu is pulled, then the entry is absent, and opening its deep link shows MSG-M23.06-09.

---

## 3.35 M24 · Admin Panel (`core.admin`) — MS4 part

| Item | Value |
|---|---|
| Release and milestone | R1 · MS4 (M24.04, M24.10). M24.01–M24.03 are MS1 (Part 2b). M24.05–M24.09 and M24.11 are R2 |
| Actors | Super admin (approves policies, retires modules), Content admin (writes policies), Rollout admin (module stages and pilot businesses); every user and owner receives the effects (re-consent through M26.04, pilot offers through M31.03); System (scheduled publishing, notifications) |
| Depends on | M24.01 (admin sign-in, step-up, settings), M26.04 (consents and the re-consent flow), M26.06 (data register and processor register), M31.01–M31.05 (catalogue, presets, module switches, enforcement, menus), M22.02 and M22.03 (notifications), M01.07 (feedback counts per module) |
| Tables | `policy_documents`, `consents` (read), `users` (read), `modules`, `module_rollout_targets`, `business_modules`, `business_types`, `business_type_modules`, `businesses` (`config_version`), `locations` (read), `platform_settings` (`policy.*`, `rollout.*`) |
| Technology | As Part 2b: server-rendered admin panel at `/admin`, Filament [PROPOSED], desktop-first. Policies are also served as public JSON for the app and as a public web page (PG-W23) |
| Connectivity | Admin pages are online only. Policy texts are cached in the app (PG-A69) |
| Switch off | Not applicable: platform level |

Module rules that apply to every feature here:

- Every change needs a reason and writes an audit event with the old and new values.
- Publishing a policy, changing a module's stage, retiring a module, and adding or removing pilot businesses need step-up (BR-M24.01-02, extended in the tail of this part).
- A published policy version is never edited or deleted, because consents point to it.
- The platform never switches a module on for a business: it only makes the module available. It switches a module off only in the cases listed in FR-M24.10-07, and nothing is deleted when it does.
- The AI module stays at `internal` until G7 and the AI part of G2 are both answered (Plan §14), and goes beyond `pilot` only when `rollout.ai_beyond_pilot_allowed` is true [BLOCKED-G2], whatever an admin tries.

---

### M24.04 · Policy pages (terms, privacy)

**M24.04 · Policy pages: terms of use, privacy policy and AI notice · MS4 · Core · M24 (`core.admin`) · depends on M24.01, M26.04, M26.06, M22.02, M22.03 · tables `policy_documents`, `consents` (read), `users` (read), `platform_settings` (`policy.*`) · no entity type**

**1. Description and user story**

Every user agrees to the terms of use and the privacy policy when signing up (M26.04), and a user who switches on AI entry agrees to the AI notice. This feature is how those texts are written, checked, approved and published. A content admin writes a new version in Bangla and English, with a 5–7 point plain-Bangla summary and a short "what changed" note. A super admin who did not write it compares it with the live version and approves it, either at once or for a set date and time, after recording the lawyer's approval (LEG-06). When the version goes live, the previous one is kept as `superseded`, never changed or deleted, because consents point to the exact version agreed to. If the new version needs fresh agreement, every affected user is asked again (M26.04 re-consent). The current and past versions are public in the app (PG-A69) and on a public web page (PG-W23), which app stores ask for [UNVERIFIED — LEG-10].

R1 has three document types: `terms`, `privacy` and `ai_notice` (Part 1 §5.3). Return and refund policies (LEG-06) belong to the marketplace in R2 and are not offered here.

As a content admin, I want to prepare privacy 1.1 in both languages with its summary so that farmers can read in a minute what changed. Example (sample): on 10/01/2027 the content admin drafts privacy 1.1, adding the SMS provider to the list of outside services, with the change note "কোন বাইরের সেবা আপনার নম্বর পায় তার তালিকায় SMS পাঠানোর সেবা যোগ হয়েছে".

As the product owner (Super admin), I want to approve a policy only after the lawyer has approved it, and to choose when it takes effect, so that users are not asked to agree to unchecked text. Example (sample): on 12/01/2027 the super admin records the lawyer's reference "LEG-06/2027-01", approves privacy 1.1 for 15/01/2027 00:00 and it goes live then; রহিম is asked to agree at his next online sync (BR-M26.04-03).

As a farmer, I want to read the privacy policy I agreed to, even offline, so that I can check what happens to my data.

**2. Input fields** (admin, PG-D15)

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `doc_type` | নীতির ধরন / Policy type | select | Y | `terms`, `privacy`, `ai_notice` | — | — | `policy_documents.doc_type` | N |
| `version` | সংস্করণ / Version | string | Y | `^\d{1,2}\.\d{1,2}$` after Bangla-digit conversion; numerically greater than every existing version of the type (BR-M24.04-02); cannot change after submit | Suggested: current + 0.1 | (doc_type, version) | `policy_documents.version` | N |
| `title_bn` | শিরোনাম (বাংলা) / Title (Bangla) | string | Y | 2–120 characters; BR-TXT-01 | Copied from the current version | — | `policy_documents.title_bn` | N |
| `title_en` | শিরোনাম (ইংরেজি) / Title (English) | string | Y | 2–120 characters | Copied | — | `policy_documents.title_en` | N |
| `body_bn` | পূর্ণ লেখা (বাংলা) / Full text (Bangla) | markdown | Y | 200–50,000 characters. Allowed markup as BR-M01.07-02 (headings, lists, bold, links to `https://` hosts in `policy.link_hosts` or to `/policies/…`); no HTML, images or tables | Copied | — | `policy_documents.body_bn` | N |
| `body_en` | পূর্ণ লেখা (ইংরেজি) / Full text (English) | markdown | Y | Same as `body_bn` | Copied | — | `policy_documents.body_en` | N |
| `summary_bn.points[]` | সারসংক্ষেপ (বাংলা) / Summary (Bangla) | list of strings | Y | 5–7 points, each 10–160 characters (Part 2b change 7) | Copied | — | `policy_documents.summary_bn` | N |
| `summary_en.points[]` | সারসংক্ষেপ (ইংরেজি) / Summary (English) | list of strings | Y | Same number of points as `summary_bn` | Copied | — | `policy_documents.summary_en` | N |
| `change_summary_bn` | কী বদলেছে (বাংলা) / What changed (Bangla) | text | Y except for the first version of a type | 10–500 characters | — | — | `policy_documents.change_summary_bn` (addition) | N |
| `change_summary_en` | কী বদলেছে (ইংরেজি) / What changed (English) | text | Y except for the first version | 10–500 characters | — | — | `policy_documents.change_summary_en` (addition) | N |
| `requires_reconsent` | আবার সম্মতি লাগবে / Needs new agreement | bool | Y | Must be true when the major number increases, and for the first version of a type (BR-M24.04-03) | true for a major change, else false | — | `policy_documents.requires_reconsent` | N |
| `legal_approval_ref` | আইনজীবীর অনুমোদনের সূত্র / Lawyer's approval reference | string | Y to submit when `POLICY_REQUIRE_LEGAL_REF` is true (production) | 5–120 characters, e.g. "LEG-06/2027-01" | — | — | `policy_documents.legal_approval_ref` (addition) | N |
| `legal_approved_on` | অনুমোদনের তারিখ / Approved on | date | Y with `legal_approval_ref` | ≤ today (Asia/Dhaka); DD/MM/YYYY | — | — | `policy_documents.legal_approved_on` (addition) | N |
| `register_checked` | তথ্য-তালিকার সাথে মিলিয়ে দেখা হয়েছে / Checked against the data register | bool | Y to submit `privacy` and `ai_notice` | Must be true; the form shows the current data register and processor register of M26.06 beside the text (FR-M26.06-13) | false | — | `policy_documents.register_checked_by`, `register_checked_at` (additions) | N |
| `publish_at` | কখন কার্যকর / Takes effect | datetime | N (approve only) | Empty = now; otherwise from now + 5 minutes to now + `policy.max_schedule_days` days; Asia/Dhaka shown, stored UTC | Empty | — | `policy_documents.published_at` | N |
| `review_note` | মন্তব্য / Review note | text | Y to reject | 10–500 characters | — | — | `policy_documents.review_note` (addition) | N |
| `reason` | কারণ / Reason | text | Y to approve, unschedule or delete a draft | 10–250 characters | — | — | Audit `changes` | N |
| `edit_version` | — | integer | Y on every change | Equals the current `policy_documents.edit_version` (FR-ID-05; named `edit_version` because `version` holds the policy version) | — | — | `policy_documents.edit_version` (addition) | N |

The app pages (PG-A05, PG-A69) and the public web page (PG-W23) have no input; PG-A69 has a version picker.

**3. Workflow and functional requirements**

Write and submit (Content or Super, PG-D15):

1. The list shows, per type, the live version, its date and the number of users whose current consent is for it, and any open version (draft, in review, scheduled).
2. "নতুন সংস্করণ" creates a draft that copies the live version's titles, texts and summaries and suggests the next minor version. Only one open version per type may exist (BR-M24.04-04).
3. The admin edits. "দেখুন" opens a preview in a phone frame and in a desktop frame, rendered exactly as PG-A69 and PG-W23 will render it. "অ্যাপে দেখুন" creates a preview link valid for 24 hours that opens PG-A69 in preview mode on a phone signed in as a platform admin.
4. "অনুমোদনে পাঠান" runs every check of item 2 and BR-M24.04-05. On success the status becomes `in_review`, the texts are frozen, and NTF-29 goes to every super admin except the submitter.

Review and approve (Super, PG-D15):

5. The review page shows the live version and the new one side by side, with changed paragraphs marked, in both languages, plus the summaries, the change note, the lawyer's reference and the register check.
6. "অনুমোদন দিন" needs step-up (BR-M24.01-02, extended by this feature), a reason, and an approver who is not the submitter and not the last editor (BR-M24.04-06). With an empty `publish_at` the version is published at once (step 8). Otherwise its status becomes `scheduled`.
7. "ফেরত পাঠান" needs a review note and returns the version to `draft`; the submitter sees the note. "সময়সূচি বাতিল" on a `scheduled` version returns it to `in_review`.

Publish (system, at once or by the job `policy.publish_due`, every minute):

8. In one transaction, the live version of the type becomes `superseded` (`superseded_at` = now), the new one becomes `published` (`published_at` = now for an immediate publish, or the scheduled time), and `policy.version` increases by 1.
9. If `requires_reconsent` is true, the server queues NTF-12 to every affected user (BR-M24.04-07) in batches. From that moment the sync pull `config` of those users returns `consent_required` with the type, and the M26.04 re-consent flow applies. If it is false, the server queues the non-blocking in-app notice (MSG-M26.04-09, NTF-12 scope note in the tail).
10. If the scheduled job cannot publish (for example a database error), it retries every minute for 30 minutes and then raises NTF-10 to Super admins; the old version stays live.

Read (app PG-A69, web PG-W23):

11. PG-A69 shows the live version of the chosen type: title, version, "কার্যকর: ১৫/০১/২০২৭", the summary points, then the full text. "আগের সংস্করণ" lists past versions with dates; each opens read-only with the label "পুরনো সংস্করণ". The app caches the live versions it last fetched and shows them offline with the line "সর্বশেষ দেখা হয়েছে: {date}".
12. PG-W23 (`https://<web-host>/policies/{doc_type}` and `/policies/{doc_type}/{version}`) shows the same content without sign-in, in the language chosen by `?locale=` (default Bangla), and links to the account deletion page PG-W22.

FR-M24.04-01. The system shall let holders of `admin.policy.update` create, edit and submit policy versions of type `terms`, `privacy` and `ai_notice`, and holders of `admin.policy.approve` approve, schedule, reject and unschedule them.

FR-M24.04-02. A version shall be editable only while `draft`. From `in_review` on, its texts, summaries, version number and `requires_reconsent` shall not change; a correction needs "ফেরত পাঠান" (back to draft) or a new version.

FR-M24.04-03. A published or superseded version shall never be updated or deleted. Only drafts that were never submitted may be deleted.

FR-M24.04-04. At most one version per type shall be `published`, and at most one per type shall be open (`draft`, `in_review` or `scheduled`). Both are enforced by partial unique indexes.

FR-M24.04-05. The system shall refuse a submit that fails any check of BR-M24.04-05 and name every failed check.

FR-M24.04-06. Approval shall require `admin.policy.approve`, step-up, a reason, and an approver who is neither the submitter nor the last editor of the texts.

FR-M24.04-07. Publishing shall supersede the previous live version and publish the new one in one transaction, and shall raise `policy.version` by 1.

FR-M24.04-08. A scheduled version shall be published by the job within 60 seconds after `published_at`. The job shall be idempotent: a version already `published` is left alone.

FR-M24.04-09. When a version with `requires_reconsent = true` is published, the system shall send NTF-12 to every affected user (BR-M24.04-07), at most once per user and version (`dedupe_key` `NTF-12:{policy_document_id}:{user_id}:{channel}`).

FR-M24.04-10. The current consent state of each user shall follow FR-M26.04-03 against the new live version. For `terms` and `privacy`, a missing consent blocks online actions as FR-M26.04-06 says. For `ai_notice`, an outdated `ai_processing` consent blocks only the AI endpoints (`CONSENT_REQUIRED` with `consent_types: ["ai_processing"]`, M36.02); every other endpoint keeps working (BR-M24.04-08).

FR-M24.04-11. The public endpoints shall return only `published` and `superseded` versions. Drafts, versions in review and scheduled versions shall be visible only to admins and in signed preview links.

FR-M24.04-12. The app shall cache the live versions of the three types and show them offline on PG-A69.

FR-M24.04-13. The system shall raise NTF-10 to Super admins when a type has no published version in production (NTF-10 scope of Part 2b, M26.04), when a scheduled publish has failed for 30 minutes, and when `ai.assistant` is at stage `pilot` or later with rollout targets but no `ai_notice` is published (M24.10).

FR-M24.04-14. When the deployment configuration `POLICY_REQUIRE_LEGAL_REF` is true, a version shall not be submitted without `legal_approval_ref` and `legal_approved_on`. It is true in production and is not a platform setting, so no admin can change it there. In development and staging it may be false, so draft policy v0.1 can be tested (FR-M26.04-11).

FR-M24.04-15. Every action in item 6 shall write an audit event with the policy type, version, actor and reason.

**4. Business rules**

BR-M24.04-01. Policy types in R1:

| `doc_type` | Bangla title (sample) | Agreed through | Who is affected by a new version |
|---|---|---|---|
| `terms` | ব্যবহারের শর্ত | Registration (`consents.consent_type = 'terms'`) | Every user whose status is not `deleted` |
| `privacy` | গোপনীয়তা নীতি | Registration (`privacy`) | Every user whose status is not `deleted` |
| `ai_notice` | AI দিয়ে এন্ট্রি: তথ্য কীভাবে যায় | The AI switch on PG-A68 (`ai_processing`) | Users whose current `ai_processing` consent is `granted` |

BR-M24.04-02. Version order compares major, then minor, as numbers. Examples: 1.10 > 1.9; 2.0 > 1.12. A new privacy version after 1.0 may be 1.1 or 2.0, never 1.0 or 0.9 (MSG-M24.04-03).

BR-M24.04-03. New agreement [PROPOSED]:

| Change | `requires_reconsent` |
|---|---|
| First version of a type | Always true |
| Major number goes up (1.x → 2.0) | Must be true |
| Minor number goes up (1.0 → 1.1) | Chosen by the approver; recommended true when what is collected, why, who receives it (processors) or how long it is kept changes |

Whether a particular change legally needs new agreement, and how long before it takes effect users must be told, is for the lawyer [UNVERIFIED — LEG-06, LEG-12; OI-133].

BR-M24.04-04. One open version per type. Example: privacy 1.1 is `scheduled` for 15/01/2027. A content admin who tries to start privacy 1.2 on 13/01/2027 gets MSG-M24.04-04. After 1.1 goes live, 1.2 can be started. Terms 1.1 can be drafted at the same time, because it is another type.

BR-M24.04-05. Submit checks:

| # | Check | Message |
|---|---|---|
| 1 | Titles, full texts and summaries present in both languages; lengths as item 2 | `core.validation.*` |
| 2 | Same number of summary points in both languages, 5–7 | MSG-M24.04-05 |
| 3 | Version higher than every existing version of the type | MSG-M24.04-03 |
| 4 | `change_summary_*` present (not the first version) | `core.validation.required` |
| 5 | `requires_reconsent` true where BR-M24.04-03 requires it | MSG-M24.04-06 |
| 6 | Markup allowed (BR-M01.07-02) | MSG-M01.07-11 |
| 7 | `legal_approval_ref` and date present when `POLICY_REQUIRE_LEGAL_REF` is true | MSG-M24.04-07 |
| 8 | `register_checked` for `privacy` and `ai_notice` | MSG-M24.04-08 |

BR-M24.04-06. Two people. Example: the content admin সুমি writes privacy 1.1 and submits it. Super admin A approves. If super admin A had edited the text after সুমি, A could not approve it, and super admin B would have to. With the minimum of 2 super admins (FR-M24.01-08), an approver always exists.

BR-M24.04-07. Affected users and the cost of the notice. Example (sample, what-if): on 15/01/2027 the platform has 1,240 users who are not deleted. Privacy 1.1 with `requires_reconsent = true` goes live at 00:00. The job queues 1,240 in-app notifications and 1,240 pushes in batches of 500 [PROPOSED]. Pushes sent between 22:00 and 07:00 wait until 07:00 (quiet hours, OI-68). No SMS is sent, so the notice costs no SMS credit. For an `ai_notice` 1.1, only the users whose AI consent is `granted`, for example 37 pilot users, are notified.

BR-M24.04-08. What a user can do before agreeing again:

| Live version needing agreement | Blocked until the user agrees | Still allowed |
|---|---|---|
| `terms` or `privacy` | Every online action except the list in FR-M26.04-06 | Sending unsent entries, pull, export, deletion, log out (OI-58) |
| `ai_notice` | AI requests only | Everything else |

BR-M24.04-09. Supersede example (sample): privacy 1.0 published 01/12/2026. Privacy 1.1 is approved on 12/01/2027 for 15/01/2027 00:00. At 00:00:20 on 15/01/2027 the job finds it, and in one transaction 1.0 becomes `superseded` with `superseded_at` 2027-01-15T00:00:20+06:00, 1.1 becomes `published` with `published_at` 2027-01-15T00:00:00+06:00, and `policy.version` goes from 4 to 5. রহিম's consent row for 1.0 is unchanged and still points to 1.0.

**5. Ledger and stock effect:** None.

**6. Status flow** (`policy_documents.status`, addition)

| From | To | Who | Condition | Side effects |
|---|---|---|---|---|
| (new) | `draft` | Content, Super | No other open version of the type | — |
| `draft` | (deleted) | Content, Super | Never submitted; reason | Row deleted; audit |
| `draft` | `in_review` | Content, Super | BR-M24.04-05 passes | Texts frozen; `submitted_by`, `submitted_at`; NTF-29 |
| `in_review` | `draft` | Super (reject); the submitter (withdraw) | Review note for a reject | Texts editable again |
| `in_review` | `scheduled` | Super | FR-M24.04-06; `publish_at` in the future | `approved_by`, `approved_at`, `published_at` |
| `in_review` | `published` | Super | FR-M24.04-06; `publish_at` empty | Step 8 and 9 of item 3 |
| `scheduled` | `in_review` | Super | Before `published_at`; reason | `published_at` cleared |
| `scheduled` | `published` | System (job) | `published_at` reached | Step 8 and 9 of item 3 |
| `published` | `superseded` | System | The next version of the type is published | `superseded_at` |

`superseded` is final. Versions are never edited after `in_review` and never deleted after submission.

**7. Permissions**

| Key | Label (BN / EN) | Default platform roles |
|---|---|---|
| `admin.policy.view` | নীতিমালা দেখা / View policies | Super, Content |
| `admin.policy.update` | নীতিমালা লেখা ও অনুমোদনে পাঠানো / Write and submit policies | Super, Content |
| `admin.policy.approve` | নীতিমালা অনুমোদন ও প্রকাশ / Approve and publish policies | Super |

This matches §2.4 "Policy pages (M24.04): Super V C E A · Content V C E". Business permission keys: none. Reading policies needs no permission.

**8. Messages**

| ID | Key | Bangla | English |
|---|---|---|---|
| MSG-M24.04-01 | `core.admin.policy.draft_created` | {type} {version}-এর খসড়া তৈরি হয়েছে | A draft of {type} {version} has been created |
| MSG-M24.04-02 | `core.admin.policy.submitted` | {type} {version} অনুমোদনের জন্য পাঠানো হয়েছে | {type} {version} has been sent for approval |
| MSG-M24.04-03 | `core.admin.policy.version_not_higher` | সংস্করণ {current}-এর চেয়ে বড় হতে হবে | The version must be higher than {current} |
| MSG-M24.04-04 | `core.admin.policy.open_version_exists` | {type}-এর {version} এখনো খোলা আছে ({status})। আগে সেটি শেষ করুন। | {type} {version} is still open ({status}). Finish it first. |
| MSG-M24.04-05 | `core.admin.policy.summary_mismatch` | বাংলা ও ইংরেজি সারসংক্ষেপে সমান সংখ্যক (৫–৭টি) পয়েন্ট লাগবে | The Bangla and English summaries need the same number of points (5–7) |
| MSG-M24.04-06 | `core.admin.policy.reconsent_required` | প্রধান সংস্করণ বা প্রথম সংস্করণে "আবার সম্মতি লাগবে" চালু রাখতে হবে | "Needs new agreement" must be on for a first or major version |
| MSG-M24.04-07 | `core.admin.policy.legal_ref_missing` | আইনজীবীর অনুমোদনের সূত্র ও তারিখ ছাড়া পাঠানো যাবে না | It cannot be sent without the lawyer's approval reference and date |
| MSG-M24.04-08 | `core.admin.policy.register_not_checked` | তথ্য-তালিকা ও বাইরের সেবার তালিকার সাথে মিলিয়ে দেখে টিক দিন | Check the text against the data register and the processor register, then tick |
| MSG-M24.04-09 | `core.admin.policy.same_person` | যিনি লিখেছেন বা শেষবার বদলেছেন, তিনি অনুমোদন দিতে পারবেন না | The person who wrote or last changed it cannot approve it |
| MSG-M24.04-10 | `core.admin.policy.scheduled` | {type} {version} কার্যকর হবে {datetime}-এ | {type} {version} takes effect at {datetime} |
| MSG-M24.04-11 | `core.admin.policy.published` | {type} {version} এখন চালু। {count} জন ব্যবহারকারীকে জানানো হচ্ছে। | {type} {version} is now live. {count} users are being notified. |
| MSG-M24.04-12 | `core.admin.policy.returned` | {type} {version} ফেরত পাঠানো হয়েছে: {note} | {type} {version} was sent back: {note} |
| MSG-M24.04-13 | `core.admin.policy.locked` | পাঠানো বা প্রকাশিত সংস্করণ বদলানো যায় না। নতুন সংস্করণ করুন। | A submitted or published version cannot be changed. Make a new version. |
| MSG-M24.04-14 | `core.admin.policy.schedule_out_of_range` | সময় এখন থেকে ৫ মিনিট থেকে {days} দিনের মধ্যে হতে হবে | The time must be between 5 minutes and {days} days from now |
| MSG-M24.04-15 | `core.admin.policy.changed_by_other` | {user} এর মধ্যে এটি বদলেছেন। আবার খুলে দেখুন। | {user} changed it meanwhile. Reload and check. |
| MSG-M24.04-16 | `core.security.policy.effective_from` | কার্যকর: {date} | In effect from: {date} |
| MSG-M24.04-17 | `core.security.policy.old_version` | পুরনো সংস্করণ — এখন চালু নয় | Old version — no longer in effect |
| MSG-M24.04-18 | `core.security.policy.cached_on` | ইন্টারনেট নেই। সর্বশেষ দেখা হয়েছে: {date} | No internet. Last checked: {date} |
| MSG-M24.04-19 | `core.security.policy.what_changed` | কী বদলেছে: {summary} | What changed: {summary} |
| MSG-M24.04-20 | `core.admin.policy.submitted_for_you` | {user} {type} {version} অনুমোদনের জন্য পাঠিয়েছেন | {user} has sent {type} {version} for your approval |

MSG-M24.04-19 is shown on PG-A05 in re-consent mode above the summary, and in the body of NTF-12.

**9. Edge cases**

| Category | Case | Expected behaviour |
|---|---|---|
| Empty data | Production before the first approved policy | No version is published; registration fails as in M26.04 (NTF-10); PG-D15 shows "এখনো কোনো নীতি চালু নেই" for each type |
| Empty data | `ai.assistant` has pilot targets but no `ai_notice` is published | The AI switch on PG-A68 cannot be turned on (no version to agree to); NTF-10 to Super (FR-M24.04-13) |
| Duplicates | "অনুমোদন দিন" double-clicked | The second request finds the status already `scheduled` or `published` and returns `INVALID_TRANSITION`; one audit event, one batch of NTF-12 (dedupe key) |
| Duplicates | Two drafts of privacy started at once by two content admins | The partial unique index lets one commit; the other gets MSG-M24.04-04 |
| Deleting a referenced record | An admin tries to delete privacy 1.0, which 1,240 consents point to | No delete action exists for submitted versions (FR-M24.04-03) |
| Cancellation | The approver cancels the schedule of privacy 1.1 on 14/01/2027 | Status back to `in_review`, `published_at` cleared; nothing was sent to users |
| Cancellation | A content admin withdraws a version in review | Back to `draft`; the approver's notification is marked done |
| Concurrency | Two super admins approve the same version within one second | One commits; the other gets `INVALID_TRANSITION` with the current status |
| Concurrency | রহিম registers with privacy 1.0 on screen at 00:00:10 on 15/01/2027, while 1.1 goes live at 00:00:20 | His registration commits with 1.0 first, and at his next pull he is asked for 1.1; or it arrives after the switch and is refused with MSG-M26.04-12 (M26.04) |
| 7 days offline | রহিম is offline from 12/01 to 19/01/2027 while privacy 1.1 goes live on 15/01 | He keeps working offline and PG-A69 shows the cached 1.0 with MSG-M24.04-18. On 19/01 his entries are pushed first, then PG-A05 asks for 1.1 (AC-M26.04-05) |
| Module disabled | `ai.assistant` is switched off for রহিম খামার when ai_notice 1.1 goes live | রহিম is still affected if his AI consent is `granted`; the notice reaches him, and he agrees whenever he next uses AI |
| Permission removed | A content admin loses `admin.policy.update` while editing | The next save returns 403; the draft keeps the last saved text |
| Closed period | — | N/A: policies have no business dates and post nothing |
| Mixed digits | Version typed "১.১"; scheduled time "১৫/০১/২০২৭ ০০:০০" | Read as 1.1 and 2027-01-15 00:00 Asia/Dhaka |
| Very large values | A Bangla text of 50,001 characters | Refused with `core.validation.max_length` |
| Very large values | 100,000 affected users | NTF-12 is queued in batches of 500; the publish itself is one short transaction and does not wait for the notifications |

**10. API**

Public and app:

```
GET /policies/current?locale=bn                     public; cacheable 1 hour (M26.04; now also returns change_summary)
← 200 [ { "doc_type": "privacy", "id": "…p11", "version": "1.1", "title": "গোপনীয়তা নীতি",
          "summary_points": ["…", "…", "…", "…", "…", "…"],
          "change_summary": "কোন বাইরের সেবা আপনার নম্বর পায় তার তালিকায় SMS পাঠানোর সেবা যোগ হয়েছে",
          "published_at": "2027-01-15T00:00:00+06:00", "requires_reconsent": true,
          "url": "/policies/privacy/1.1?locale=bn" }, { "doc_type": "terms", "…": "…" } ]

GET /policies/privacy/versions?locale=bn            public
← 200 [ { "version": "1.1", "status": "published", "published_at": "2027-01-15T00:00:00+06:00" },
        { "version": "1.0", "status": "superseded", "published_at": "2026-12-01T00:00:00+06:00",
          "superseded_at": "2027-01-15T00:00:20+06:00" } ]

GET /policies/privacy/1.1?locale=bn                 public; JSON for the app, HTML at the same path on the web host (PG-W23)
← 200 { "doc_type": "privacy", "version": "1.1", "title": "গোপনীয়তা নীতি", "body": "## আমরা কী তথ্য রাখি\n…",
        "summary_points": ["…"], "published_at": "2027-01-15T00:00:00+06:00", "status": "published" }
Errors: NOT_FOUND (unknown type or version, or a version that is not published or superseded)
```

Admin (session, PG-D15):

```
GET   /admin/policies?doc_type=privacy                                   admin.policy.view
POST  /admin/policies                                                    admin.policy.update
→ { "doc_type": "privacy", "version": "1.1" }      (copies the live version's texts)
← 201 { "id": "…p11", "status": "draft", "edit_version": 1 }
PATCH /admin/policies/{id}                                               admin.policy.update (draft only)
→ { "edit_version": 1, "body_bn": "…", "change_summary_bn": "…", "legal_approval_ref": "LEG-06/2027-01",
    "legal_approved_on": "2027-01-11", "register_checked": true }
← 200 { "id": "…p11", "edit_version": 2 }
POST  /admin/policies/{id}/preview-link                                  admin.policy.view
← 201 { "url": "app://policies/preview?token=pv_…", "expires_at": "2027-01-11T15:00:00+06:00" }
POST  /admin/policies/{id}/submit        → { "edit_version": 2 }         admin.policy.update
← 200 { "status": "in_review" }
POST  /admin/policies/{id}/approve                                       admin.policy.approve + step-up
→ { "edit_version": 3, "publish_at": "2027-01-15T00:00:00+06:00", "reason": "আইনজীবী অনুমোদিত, এক মাসের নোটিশ" }
← 200 { "status": "scheduled", "published_at": "2027-01-15T00:00:00+06:00" }
POST  /admin/policies/{id}/reject        → { "edit_version": 3, "review_note": "সারসংক্ষেপের ৩ নম্বর পয়েন্ট সহজ করুন" }
POST  /admin/policies/{id}/unschedule    → { "edit_version": 4, "reason": "আইনজীবী আরেকটি বাক্য বদলাতে বলেছেন" }
POST  /admin/policies/{id}/withdraw      → { "edit_version": 3 }         (the submitter)
DELETE /admin/policies/{id}              → { "reason": "ভুল করে খোলা হয়েছিল" }   (never-submitted drafts)
Errors: VALIDATION_FAILED (BR-M24.04-05 list, MSG-M24.04-14; a second open version of the type, MSG-M24.04-04),
        FORBIDDEN (no permission; MSG-M24.04-09), INVALID_TRANSITION, VERSION_CONFLICT (MSG-M24.04-15)
```

**11. Audit events:** `admin.policy.draft_created`, `admin.policy.updated` (changed fields), `admin.policy.draft_deleted`, `admin.policy.submitted`, `admin.policy.withdrawn`, `admin.policy.rejected` (note), `admin.policy.approved` (publish time, reason), `admin.policy.unscheduled`, `core.security.policy.published` (actor `system` for a scheduled publish, `admin` for an immediate one; type, version, `requires_reconsent`, affected user count), `core.security.policy.superseded`.

**12. AI:** No. AI never writes or changes policy text. The `ai_notice` type is the notice users agree to before AI entry (M26.04, M36.02).

**13. Acceptance criteria**

AC-M24.04-01. Given privacy 1.0 is live since 01/12/2026 and privacy 1.1 with `requires_reconsent = true` was approved on 12/01/2027 for 15/01/2027 00:00, when the job runs at 00:00:20 on 15/01/2027, then 1.1 is `published` with `published_at` 2027-01-15T00:00:00+06:00, 1.0 is `superseded`, `policy.version` has risen by 1, every user who is not deleted has exactly one NTF-12 in-app notification, and রহিম's next online pull returns `consent_required: ["privacy"]`.

AC-M24.04-02 (negative). Given the content admin সুমি submitted privacy 1.1 and super admin A edited nothing, when সুমি, who also holds the Super role, tries to approve it, then the answer is `FORBIDDEN` with MSG-M24.04-09 and the status stays `in_review`.

AC-M24.04-03 (negative). Given privacy 1.1 exists, when a content admin creates a privacy draft with version "১.১", then it is refused with MSG-M24.04-03 because 1.1 is not higher than 1.1.

AC-M24.04-04 (negative). Given a privacy 1.1 draft with `register_checked` false in production, when it is submitted, then the answer is `VALIDATION_FAILED` listing MSG-M24.04-08 and the status stays `draft`.

AC-M24.04-05 (concurrency). Given privacy 1.1 is `in_review`, when two super admins approve it within one second, then exactly one approval is stored, the other gets `INVALID_TRANSITION`, and NTF-12 is queued once per user.

AC-M24.04-06 (offline). Given রহিম opened PG-A69 online on 12/01/2027 and his phone is offline from then until 19/01/2027, when he opens PG-A69 on 17/01/2027, then the app shows privacy 1.0 with MSG-M24.04-18 and the date 12/01/2027, and when he comes online on 19/01/2027 his unsent entries are pushed and PG-A05 asks him to agree to 1.1, showing MSG-M24.04-19.

AC-M24.04-07. Given ai_notice 1.1 with `requires_reconsent = true` goes live and 37 users have `ai_processing` granted, when it is published, then exactly those 37 users get NTF-12, an AI request from one of them returns `CONSENT_REQUIRED` with `consent_types: ["ai_processing"]`, and a sale saved online by the same user succeeds.

---

---

### M24.10 · Module, business type and rollout management

**M24.10 · Module, business type and rollout management: a new module goes to pilot businesses first · MS4 · Core · M24 (`core.admin`) · depends on M24.01, M31.01, M31.02, M31.03, M31.04, M31.05, M22.02, M01.07 (feedback counts) · tables `modules` (`rollout_stage`), `module_rollout_targets`, `business_modules`, `business_types`, `business_type_modules`, `businesses` (`config_version`, `status`, `location_id`), `locations`, `platform_settings` (`rollout.*`) · no entity type**

**1. Description and user story**

A new module, or a risky one such as AI entry, must not reach every business on the day it is deployed. Plan §1 ("new module steps", step 8) sets the order: first a few pilot businesses, then beta, then everyone. This feature is the admin tool for that order. Each module has a release stage (`internal` → `pilot` → `beta` → `general`, and `retired`), declared in Part 2b (M31.01) and changed only here. At `pilot` a module is offered only to the businesses on its target list. The rollout admin builds that list one business at a time or by area, for example every farm in `<pilot upazila>`. A target's owner gets a notice and decides whether to switch the module on (M31.03). The platform never switches a module on for a business. At `beta` every business whose type offers the module may switch it on, marked "বিটা". At `general` the label goes. When a pilot goes wrong, the admin can take a business off the list or step the module back. That hides the module and its data and deletes nothing. The same screens show each business type's preset (M31.02) and how far each module has spread, so the rollout admin sees the whole platform configuration in one place.

In R1 this tool is used mainly for `ai.assistant` (M36). It starts at `internal`. It goes to `pilot` only when the AI proof of concept has passed (G7) and the AI part of G2 (data transfer abroad, LEG-14) is answered, because until then AI stays off (Plan §14). At `pilot` it runs only on the consent-and-pilot basis of FR-M26.06-08, and it cannot go beyond `pilot` while `rollout.ai_beyond_pilot_allowed` is false (G2) (MOD M26 and M36 rules).

As a rollout admin, I want to offer AI entry to the farms in the pilot upazila only so that its quality and cost can be measured before anyone else uses it. Example (sample): on 05/01/2027 the rollout admin moves `ai.assistant` to `pilot` and adds the farm businesses of `<pilot upazila>`, রহিম খামার among them. রহিম gets "বলে এন্ট্রি (বিটা) পরীক্ষামূলকভাবে আপনার ব্যবসায় চালু করা যাবে".

As a rollout admin, I want to stop the pilot at one farm whose owner complains, without touching his records, so that he can go on working as before.

As the product owner, I want the move from pilot to beta to need written evidence so that a module is not opened to everyone on a whim.

**2. Input fields** (admin, PG-D12 "Rollout" tab; PG-D11 shows the stage beside each preset module)

Stage change:

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `module_key` | মডিউল / Module | path | Y | An existing module except the always-on ones (`is_always_on = true` modules stay `general`) and `core.admin` | — | — | `modules.key` | N |
| `to_stage` | নতুন ধাপ / New stage | select | Y | A transition allowed by item 6 and BR-M24.10-03 | — | — | `modules.rollout_stage` | N |
| `expected_stage` | — (from the screen) | string | Y | Equals the current `rollout_stage`; otherwise `VERSION_CONFLICT` | — | — | Optimistic check | N |
| `reason` | কারণ / Reason | text | Y | 10–250 characters after BR-TXT-01 | — | — | Audit `changes`; `modules.stage_reason` (addition) | N |
| `evidence_note` | প্রমাণ / Evidence | long text | Y for `pilot` → `beta` and `beta` → `general` | 10–1,000 characters: what the pilot showed, open defects, sign-off (BR-M24.10-04) | — | — | Audit `changes` | N |
| `keep_current` | যাদের চালু আছে তাদের রাখুন / Keep it for businesses using it | bool | Y for `beta` → `pilot` | JSON `true` or `false` only; otherwise `VALIDATION_FAILED` [PROPOSED] | true | — | Not stored | N |
| `confirm_count` | সংখ্যা লিখে নিশ্চিত করুন / Type the number to confirm | integer | Y when businesses will lose the module (retire; `beta` → `pilot` with `keep_current` false; `pilot` → `internal`) | Equals the number the server computed in the preview; Bangla digits accepted | — | — | Not stored | N |

Targets:

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `business_ids[]` | ব্যবসা / Businesses | multi-select (search by business name, business ID, owner's masked number or device code) | One of `business_ids` or `location_id` | 1–`rollout.max_bulk_targets` IDs; each eligible (BR-M24.10-05) | — | (module, business) | `module_rollout_targets.business_id` | N |
| `location_id` | এলাকা / Area | location picker (PG-A12 component) | One of the two | A location of any level; businesses whose `location_id` is that location or below it (M03 tree) | — | — | Not stored; `module_rollout_targets.source = 'location'` (addition) | N |
| `business_type_key` | ব্যবসার ধরন / Business type | select | Y with `location_id` | An `active` type whose preset lists the module | `farm` | — | Not stored | N |
| `note` | নোট / Note | text | N | ≤ 250 characters | — | — | `module_rollout_targets.note` (addition) | N |
| `preview_token` | — | string | Y with `location_id` | From the preview call; valid 10 minutes; same module, area and type | — | — | Not stored | N |
| `remove_reason` | সরানোর কারণ / Reason for removal | text | Y to remove | 10–250 characters | — | — | Audit `changes` | N |

**3. Workflow and functional requirements**

Initial stages:

1. The first R1 deploy seeds every R1 module at `general`, except `ai.assistant`, which starts at `internal` (BR-M24.10-01). A module that a later release adds starts at `internal`, the column default. A manifest cannot set a stage (M31.01).

Move a module along (PG-D12, Rollout tab):

2. The tab shows, per module: stage, since when, by whom, the reason, the counts of BR-M24.10-07, and the allowed next stages. A stage button opens a form with the fields of item 2 and a preview: which businesses gain the option, which lose the module, and how many `config_version` changes will follow.
3. Save needs step-up (BR-M24.01-02, extended here). In one transaction the server checks the transition and its guard (BR-M24.10-03), sets `rollout_stage`, `stage_changed_at`, `stage_changed_by` and `stage_reason`, applies the side effects of item 6, and raises `config_version` by 1 for every affected business. For many businesses this is one statement per 5,000 businesses, inside the same transaction.
4. Owners who gain the option (targets at `internal` → `pilot`) get NTF-27 "offered". Owners who lose a module that was on get NTF-27 "ended". Both are queued after commit.

Choose pilot businesses (Rollout tab → "পরীক্ষার ব্যবসা"):

5. The target list shows business name, upazila, owner (masked number), date added, by whom, source (manual, area, rollback), note, and whether the module is on there.
6. "যোগ করুন": either pick businesses one by one, or choose an area and a business type and press "দেখুন". The preview (`POST …/targets/preview`) returns the eligible count, the count already on the list, and the ineligible ones with their reasons (BR-M24.10-05). It also returns a `preview_token`.
7. "নিশ্চিত করুন" adds the eligible businesses in one transaction, skips the rest, raises each added business's `config_version` by 1, and, when the stage is `pilot`, queues NTF-27 "offered" to each owner. At `internal` the list is kept for later and nothing is sent.
8. The owner sees the module card on PG-A63 with the label "পরীক্ষামূলক" and switches it on through M31.03. If the owner never does, the module stays off.

Take a business off the list:

9. "সরান" asks for a reason. If the module is off at that business, the row is deleted and nothing else happens. If it is on, the server, in one transaction, refuses when another switched-on module of the business depends on it (MSG-M24.10-06). Otherwise it deletes the target row, sets the `business_modules` row to `enabled = false` with `disabled_at`, `disabled_by` = the admin's user ID and `disabled_reason = 'rollout_removed'` (addition), raises `config_version`, and queues NTF-27 "ended". The data stays and is hidden (M31.04).

Business types and presets (PG-D11, M31.02):

10. PG-D11 shows each module of a preset with its stage. A `pilot` or `internal` module cannot be `default` (FR-M31.02-04). A `retired` module is shown struck through and is ignored at business creation. When a module reaches `general`, PG-D11 shows a hint that it may now be made `default`; changing the preset stays an M31.02 action with its own reason and audit.

FR-M24.10-01. Only this feature shall change `modules.rollout_stage`, and only through the transitions of item 6.

FR-M24.10-02. The visibility of a module to a business shall follow BR-M24.10-02, enforced by M31.04 on every route, job and sync op. The menu (M31.05), the module list of PG-A63 (M31.03) and the business-type API (M31.02) shall show the same result.

FR-M24.10-03. `internal` modules shall be visible only where the deployment configuration `REGISTRY_INTERNAL_VISIBLE` is true (development and staging). It shall be false in production and shall not be a platform setting that admins can change.

FR-M24.10-04. The system shall refuse `ai.assistant` (and any module of layer `ai`) going from `internal` to `pilot` while `rollout.ai_pilot_allowed` [BLOCKED-G7] or `rollout.ai_beyond_pilot_allowed` [BLOCKED-G2] is false (Plan §14; FR-M26.06-08), and going beyond `pilot` while `rollout.ai_beyond_pilot_allowed` is false [BLOCKED-G2]. Both settings default to false and are changed by a super admin with a reason (M24.01) that cites the gate answer.

FR-M24.10-05. A business shall be added as a target only if it is eligible under BR-M24.10-05. A bulk add shall add every eligible business, skip the others, and report both counts.

FR-M24.10-06. The platform shall never switch a module on for a business. Making a business a target only makes the module available. The owner switches it on through M31.03.

FR-M24.10-07. Removing a target whose module is on, a `beta` → `pilot` step with `keep_current` false, a `pilot` → `internal` step and a retirement shall switch the module off for each affected business (`disabled_reason` set), raise `config_version`, delete no data, and send NTF-27 "ended" to each affected owner. These are the only cases in which the platform switches a module off for a business (correction to FR-M31.03-01 in the tail).

FR-M24.10-08. Such a switch-off shall be refused for a business where another switched-on module depends on the module, naming the dependants. For a stage change, the whole change is refused and the preview lists those businesses.

FR-M24.10-09. A `beta` → `pilot` step with `keep_current` true shall add every business that has the module on as a target (`source = 'rollback'`) in the same transaction, so that no business loses a module it uses.

FR-M24.10-10. A stage change shall check `expected_stage` and return `VERSION_CONFLICT` if another admin changed the stage meanwhile.

FR-M24.10-11. `pilot` → `beta` and `beta` → `general` shall require `evidence_note`. Retirement shall require `admin.module.retire` (Super) and `confirm_count`.

FR-M24.10-12. Every stage change, target addition and target removal shall be audited with the reason and the counts, and shall need step-up.

FR-M24.10-13. A bulk addition shall be limited to `rollout.max_bulk_targets` businesses per action and shall need a `preview_token` no older than 10 minutes.

FR-M24.10-14. The targets of a module shall be kept, read-only, after the module moves past `pilot`, so that a later rollback can use them.

FR-M24.10-15. The system shall raise NTF-10 to Super and Rollout admins when a module has been at `pilot` with no target for 7 days, and when `ai.assistant` is at `pilot` or later with targets but no published `ai_notice` (FR-M24.04-13).

**4. Business rules**

BR-M24.10-01. Stages at R1 launch [PROPOSED]:

| Module | Stage at the first production deploy | Why |
|---|---|---|
| Every R1 module of §2.2 except `ai.assistant` (`core.admin` is platform level and is never offered to a business) | `general` | They are the R1 product the pilot tests. The R1 pilot itself is one upazila because sign-ups happen there, not because of module stages |
| `ai.assistant` | `internal` | Waits for G7 (DISC-11 PoC) and the AI part of G2 (Plan §14), and then goes to `pilot` for chosen businesses only |

BR-M24.10-02. Who sees a module (decision used by M31.03, M31.04 and M31.05):

| Stage | Production: which businesses may have it | Offered at business creation (M31.02) | Label on PG-A63 | `default` in a preset allowed |
|---|---|---|---|---|
| `internal` | None (staging and development: all, FR-M24.10-03) | No | "ভেতরের পরীক্ষা" (staging only) | No |
| `pilot` | Targets only | No | "পরীক্ষামূলক" | No |
| `beta` | Every business whose type's preset lists the module | Yes, as optional | "বিটা" | Yes |
| `general` | Same as `beta` | Yes | None | Yes |
| `retired` | None | No | Hidden | No (ignored) |

A business "may have" a module when it is listed above. It has the module only when its `business_modules.enabled` is also true.

BR-M24.10-03. Allowed transitions and their guards:

| From → To | Who | Guard | What happens to businesses |
|---|---|---|---|
| `internal` → `pilot` | Rollout, Super | Layer `ai`: `rollout.ai_pilot_allowed` and `rollout.ai_beyond_pilot_allowed` both true | Targets already listed are offered (NTF-27) |
| `pilot` → `beta` | Rollout, Super | `evidence_note`; layer `ai`: `rollout.ai_beyond_pilot_allowed` true | Every business of a listing type may now switch it on |
| `beta` → `general` | Rollout, Super | `evidence_note`; same AI guard | Label removed |
| `general` → `beta` | Rollout, Super | Reason | Label "বিটা" returns; nothing else |
| `beta` → `pilot` | Rollout, Super | `keep_current` true: none. `keep_current` false: `confirm_count` | true: users become targets (FR-M24.10-09). false: switched off for every non-target business that has it on |
| `pilot` → `internal` | Rollout, Super | `confirm_count` | Switched off for every business that has it on |
| any → `retired` | Super | No module that is not retired depends on it; `confirm_count` | Switched off for every business that has it on; hidden from presets |

There is no way back from `retired` in R1. A retired module comes back only with a release.

BR-M24.10-04. Evidence for promotion. The note should name the pilot's measures that the Plan asks for (Plan §13: for AI, the share of drafts confirmed unchanged, the wrong-draft rate and the monthly cost per business, from M36.08 and M36.07), open critical defects, and who agreed. Sample: "৩১টি ব্যবসা, ৬ সপ্তাহ; ৮২% draft না বদলে confirm (M36.08); ব্যবসাপ্রতি মাসিক খরচ সীমার মধ্যে (M36.07); critical defect ০; product owner রাজি, ২০/০২/২০২৭". The numbers that make a pilot pass are not in the sources [ASSUMPTION — OI-134].

BR-M24.10-05. Eligibility of a target:

| Check | Not eligible when | Reason shown |
|---|---|---|
| Business status | `suspended` or `closed` | "স্থগিত বা বন্ধ ব্যবসা" |
| Business type | Its type's preset does not list the module | "এই ধরনের ব্যবসায় এই মডিউল নেই" |
| Stage | The module is `beta`, `general` or `retired` | "এখন পরীক্ষার তালিকা লাগে না" |
| Already a target | A row exists | Counted as "আগে থেকেই আছে", not an error |

Example (sample, what-if): the area preview for `ai.assistant`, area `<pilot upazila>`, type `farm` returns 214 farm businesses: 212 eligible, 1 suspended and 1 already on the list (রহিম খামার, added by hand on 05/01/2027). Confirming adds 211 rows and queues 211 NTF-27.

BR-M24.10-06. `config_version` effects. Example (sample): রহিম খামার is at `config_version` 41. It is added as a target of `ai.assistant` → 42. রহিম switches it on (M31.03) → 43. The admin removes the target → 44, and the module is off. Every change makes the phones reload the menu at their next pull (M31.05).

BR-M24.10-07. Adoption counts on the Rollout tab, per module:

| Count | Formula | Example (sample, what-if, `ai.assistant` on 20/02/2027) |
|---|---|---|
| Targets | Rows in `module_rollout_targets` | 212 |
| On | `business_modules` rows with `enabled = true` | 31 |
| Take-up | On ÷ Targets × 100, half-up to 1 decimal (for `beta` and `general`: On ÷ businesses that may have it) | 31 ÷ 212 × 100 = 14.6% |
| Switched off in 30 days | Rows with `disabled_at` in the last 30 days and `disabled_reason` NULL (owner's choice) | 4 |
| Feedback in 30 days | `feedback` rows with this `module_key` (M01.07), by category | bug 6 · idea 9 · question 3 |

Quality and cost of AI entry are on PG-D18 (M36.07, M36.08). Error rates are on the monitoring dashboards (M26.03).

BR-M24.10-08. Removal keeps everything except availability. Example (sample): রহিম খামার has `ai.assistant` on since 06/01/2027 and has confirmed 25 AI drafts. On 02/02/2027 the rollout admin removes it with the reason "মালিক নিজে বন্ধ করতে বলেছেন, ফোনে কথা হয়েছে". The 25 vouchers stay posted and unchanged (they are ordinary vouchers with `origin = 'ai'`). রহিম's `ai_processing` consent row stays (M26.04 edge case). The AI button disappears after the menu refresh, and an AI request returns `MODULE_DISABLED`.

**5. Ledger and stock effect:** None. Stages and targets change availability only. Ledger lines posted by a module that becomes unavailable stay in every report (FR-M31.04-07).

**6. Status flow** (`modules.rollout_stage`; transition guards in BR-M24.10-03)

| From | To | Who | Condition | Side effects |
|---|---|---|---|---|
| (release) | `internal` | Release (`modules:sync`) | New module | — |
| (R1 seed) | `general` | Seeder | BR-M24.10-01 | — |
| `internal` | `pilot` | Rollout, Super | AI guard (G7 and G2: both settings true) | Targets offered; NTF-27 |
| `pilot` | `beta` | Rollout, Super | Evidence; AI guard (G2) | `config_version` + 1 for all businesses of listing types |
| `beta` | `general` | Rollout, Super | Evidence; AI guard | Same |
| `general` | `beta` | Rollout, Super | Reason | Same |
| `beta` | `pilot` | Rollout, Super | `keep_current` choice | Users kept as targets, or switched off with NTF-27 |
| `pilot` | `internal` | Rollout, Super | `confirm_count` | Switched off for every business that has it on; NTF-27 |
| any | `retired` | Super | No live dependant; `confirm_count` | Switched off everywhere; hidden; NTF-27 |

Target rows have no status: a business is on the list or not, and the history is in the audit log.

**7. Permissions**

| Key | Label (BN / EN) | Default platform roles |
|---|---|---|
| `admin.module.view` (existing, M31.01) | মডিউলের তালিকা দেখা / View the module catalogue | Super, Rollout |
| `admin.module.rollout` | মডিউলের ধাপ ও পরীক্ষার ব্যবসা বদলানো / Change module stages and pilot businesses | Super, Rollout |
| `admin.module.retire` | মডিউল বাতিল করা / Retire a module | Super |

This matches §2.4 "Modules and rollout (M31.01, M24.10): Super V E · Rollout V E", with retirement kept for Super [PROPOSED]. Business keys: none new. The owner still needs `core.registry.module.update` to switch a pilot module on (M31.03).

**8. Messages**

| ID | Key | Bangla | English |
|---|---|---|---|
| MSG-M24.10-01 | `core.admin.rollout.stage_changed` | "{module}" এখন {stage} ধাপে। {count}টি ব্যবসায় পরিবর্তন যাচ্ছে। | "{module}" is now at stage {stage}. {count} businesses are being updated. |
| MSG-M24.10-02 | `core.admin.rollout.transition_not_allowed` | "{module}" {from} থেকে সরাসরি {to} ধাপে নেওয়া যায় না | "{module}" cannot go directly from {from} to {to} |
| MSG-M24.10-03 | `core.admin.rollout.ai_gate_closed` | AI মডিউল এই ধাপে নেওয়া যাবে না: {gate}-এর উত্তর এখনো আসেনি ({setting} বন্ধ) | The AI module cannot move to this stage: {gate} has not been answered yet ({setting} is off) |
| MSG-M24.10-04 | `core.admin.rollout.evidence_needed` | ধাপ বাড়াতে পরীক্ষার ফল ও কে রাজি হয়েছেন তা লিখুন | To promote, write what the pilot showed and who agreed |
| MSG-M24.10-05 | `core.admin.rollout.confirm_count_mismatch` | নিশ্চিত করতে {count} লিখুন। এতগুলো ব্যবসায় মডিউলটি বন্ধ হবে। | Type {count} to confirm. The module will be switched off in that many businesses. |
| MSG-M24.10-06 | `core.admin.rollout.dependants_on` | {business}-এ "{module}"-এর উপর নির্ভর করা {list} চালু আছে; আগে সেগুলো বন্ধ করতে বলুন | In {business}, {list} depends on "{module}" and is on; ask the owner to switch those off first |
| MSG-M24.10-07 | `core.admin.rollout.targets_added` | {added}টি ব্যবসা যোগ হয়েছে; {skipped}টি বাদ গেছে | {added} businesses added; {skipped} skipped |
| MSG-M24.10-08 | `core.admin.rollout.target_removed` | {business} পরীক্ষার তালিকা থেকে সরানো হয়েছে{switched_off} | {business} has been removed from the pilot list{switched_off} |
| MSG-M24.10-09 | `core.admin.rollout.bulk_limit` | একবারে সর্বোচ্চ {max}টি ব্যবসা যোগ করা যায়; এলাকা ছোট করুন | At most {max} businesses can be added at once; choose a smaller area |
| MSG-M24.10-10 | `core.admin.rollout.preview_expired` | তালিকা দেখার পর ১০ মিনিট পার হয়েছে। আবার "দেখুন" চাপুন। | More than 10 minutes have passed since the preview. Press "Preview" again. |
| MSG-M24.10-11 | `core.admin.rollout.changed_by_other` | {user} এর মধ্যে "{module}"-এর ধাপ বদলেছেন ({stage})। আবার খুলে দেখুন। | {user} changed the stage of "{module}" meanwhile ({stage}). Reload and check. |
| MSG-M24.10-12 | `core.admin.rollout.dependent_not_retired` | "{module}" বাতিল করা যাবে না, কারণ {list} এটি ব্যবহার করে | "{module}" cannot be retired because {list} uses it |
| MSG-M24.10-13 | `core.registry.module.stage_pilot` | পরীক্ষামূলক | Pilot |
| MSG-M24.10-14 | `core.registry.module.stage_beta` | বিটা | Beta |
| MSG-M24.10-15 | `core.registry.module.stage_internal` | ভেতরের পরীক্ষা | Internal test |
| MSG-M24.10-16 | `core.registry.rollout.offered` | "{module}" পরীক্ষামূলকভাবে আপনার ব্যবসা "{business}"-এ চালু করা যাবে। আরও → মডিউল থেকে চালু করুন। | "{module}" can now be switched on for your business "{business}" as a pilot. Go to More → Modules to switch it on. |
| MSG-M24.10-17 | `core.registry.rollout.ended` | "{module}" এখন আর "{business}"-এ চালু নেই। আগের সব তথ্য রাখা আছে। | "{module}" is no longer available in "{business}". All earlier records are kept. |
| MSG-M24.10-18 | `core.admin.rollout.not_eligible` | এই ব্যবসা যোগ করা যাবে না: {reason} | This business cannot be added: {reason} |
| MSG-M24.10-19 | `core.admin.rollout.no_targets_warning` | "{module}" পরীক্ষামূলক ধাপে আছে কিন্তু কোনো ব্যবসা যোগ করা হয়নি; কেউ এটি দেখছে না | "{module}" is at the pilot stage but no business has been added; nobody can see it |

MSG-M24.10-16 and -17 are the in-app texts of NTF-27. Its push texts carry no business name (tail).

**9. Edge cases**

| Category | Case | Expected behaviour |
|---|---|---|
| Empty data | `ai.assistant` moved to `pilot` with no target | Allowed; nobody sees it; MSG-M24.10-19 on the tab; NTF-10 after 7 days (FR-M24.10-15) |
| Empty data | An area with no farm business | Preview returns 0 eligible; "নিশ্চিত করুন" is disabled |
| Duplicates | রহিম খামার is in a bulk add and was added by hand before | Skipped and counted as "আগে থেকেই আছে"; one row (PK module, business); no second NTF-27 |
| Duplicates | "সংরক্ষণ" on a stage change double-clicked | The second request has a stale `expected_stage` and gets `VERSION_CONFLICT`, or finds the same stage and returns 200 with no change and no audit event |
| Deleting a referenced record | Removing a target where the module is on and confirmed AI vouchers exist | Module switched off (FR-M24.10-07); vouchers untouched (BR-M24.10-08) |
| Deleting a referenced record | A target business is closed (owner deleted the account, M01.05) | The target row stays and is ignored; it is not counted in take-up; a closed business cannot be added again |
| Cancellation | The admin closes the bulk preview without confirming | Nothing is stored; the `preview_token` expires after 10 minutes |
| Concurrency | রহিম taps "চালু" on PG-A63 at the same second as the admin removes his business | An advisory lock on (module, business) orders them. Either the switch-on commits and the removal then switches it off with NTF-27, or the removal commits and the switch-on gets `MODULE_DISABLED` with MSG-M31.04-02. No half state |
| Concurrency | Two rollout admins change the stage of the same module | The first commits; the second gets `VERSION_CONFLICT` with MSG-M24.10-11 |
| 7 days offline | A pilot farm's phone is offline for 7 days while the business is removed from the list (what-if: a module that works offline) | Its ops of that module are rejected with `MODULE_DISABLED` on arrival and held on the phone (BR-M25.01-06); they are applied if the business is added again and the owner switches the module on. `ai.assistant` itself is online only, so it has no offline ops |
| Module disabled | The owner switched the pilot module off himself while still a target | He stays a target and may switch it on again; removal later only deletes the target row |
| Permission removed | A rollout admin loses `admin.module.rollout` with the stage form open | Save returns 403; nothing changes |
| Closed period | — | N/A: no business dates; nothing is posted or reversed |
| Mixed digits | `confirm_count` typed "২১২"; business ID search with Bangla digits in the masked number | Converted to 212; the number search normalizes digits (BR-TXT-04) |
| Very large values | An area preview of 5,000 businesses with `rollout.max_bulk_targets` = 1,000 | Preview shows 5,000 and MSG-M24.10-09; confirm is disabled until a smaller area is chosen |
| Very large values | `beta` → `general` touching 50,000 businesses | One transaction updates `config_version` in statements of 5,000; phones reload the menu over their normal pulls |

**10. API**

Admin (session, PG-D12, PG-D11):

```
GET  /admin/modules/ai.assistant/rollout                                   admin.module.view
← 200 { "key": "ai.assistant", "stage": "pilot", "stage_changed_at": "2027-01-05T10:00:00+06:00",
        "stage_changed_by": "…a01", "stage_reason": "DISC-11 PoC পাস; G7 ও G2-এর উত্তর এসেছে",
        "allowed_next": ["beta", "internal", "retired"],
        "guards": { "rollout.ai_pilot_allowed": true, "rollout.ai_beyond_pilot_allowed": true },
        "counts": { "targets": 212, "on": 31, "take_up_pct": "14.6", "switched_off_30d": 4,
                    "feedback_30d": { "bug": 6, "idea": 9, "question": 3 } } }

POST /admin/modules/ai.assistant/stage                                     admin.module.rollout + step-up
→ { "expected_stage": "internal", "to_stage": "pilot", "reason": "DISC-11 PoC পাস; G7 ও G2-এর উত্তর এসেছে" }
← 200 { "stage": "pilot", "businesses_offered": 1, "config_versions_raised": 1 }
The same call (what-if) while rollout.ai_pilot_allowed is true and rollout.ai_beyond_pilot_allowed is still false:
← 422 { "error": { "code": "VALIDATION_FAILED", "message_key": "core.admin.rollout.ai_gate_closed",
                   "fields": { "to_stage": [ { "rule": "gate", "params": { "gate": "G2", "setting": "rollout.ai_beyond_pilot_allowed" } } ] },
                   "trace_id": "…" } }

POST /admin/modules/ai.assistant/targets/preview                           admin.module.rollout
→ { "location_id": "…u517", "business_type_key": "farm" }
← 200 { "eligible": 212, "already": 1, "ineligible": [ { "business_id": "…f093", "reason": "suspended" } ],
        "preview_token": "rp_…", "expires_at": "2027-01-05T10:20:00+06:00" }

POST /admin/modules/ai.assistant/targets                                   admin.module.rollout + step-up
→ { "location_id": "…u517", "business_type_key": "farm", "preview_token": "rp_…", "note": "পাইলট উপজেলা" }
← 200 { "added": 211, "skipped": 2 }
→ { "business_ids": ["…f001"], "note": "প্রথম পরীক্ষা, মালিক রাজি" }
← 200 { "added": 1, "skipped": 0 }

DELETE /admin/modules/ai.assistant/targets/…f001                           admin.module.rollout + step-up
→ { "reason": "মালিক নিজে বন্ধ করতে বলেছেন, ফোনে কথা হয়েছে" }
← 200 { "removed": true, "switched_off": true, "config_version": 44 }

GET  /admin/modules/ai.assistant/targets?filter[enabled]=true&limit=50     admin.module.view
Errors: VALIDATION_FAILED (MSG-M24.10-02, -03, -04, -05, -09, -10, -18), VERSION_CONFLICT (MSG-M24.10-11),
        MODULE_DEPENDENCY (MSG-M24.10-06, -12), FORBIDDEN (no permission; retire without admin.module.retire)
```

App (existing endpoint of M31.03; what changes):

```
GET /businesses/…f001/modules                                              core.registry.module.view
← 200 { "config_version": 42,
        "modules": [ { "key": "ai.assistant", "name": "বলে এন্ট্রি", "enabled": false, "always_on": false,
                       "stage": "pilot", "stage_label": "পরীক্ষামূলক", "depends_on": ["core.business", "core.ledger", "core.registry"], "…": "…" } ] }
```

The same call for a farm business that is not a target does not list `ai.assistant`. Its `POST …/modules/ai.assistant/enable` returns 403 `MODULE_DISABLED` with MSG-M31.04-02.

**11. Audit events:** `admin.module.stage_changed` (from, to, reason, evidence note, counts of businesses offered and switched off), `admin.module.targets_added` (count, area, type, note, business IDs), `admin.module.target_removed` (business, reason, `was_enabled`), `admin.module.retired`, and `core.registry.module.disabled` written for each business the platform switched off (actor `admin`, `disabled_reason`). Changes of `rollout.ai_pilot_allowed` and `rollout.ai_beyond_pilot_allowed` are `admin.setting.updated` (M24.01).

**12. AI:** No. AI never changes stages or targets. This feature decides which businesses can use AI entry (M36.02).

**13. Acceptance criteria**

AC-M24.10-01 (negative). Given `ai.assistant` is at `internal` and `rollout.ai_pilot_allowed` is false, when a rollout admin moves it to `pilot`, then the answer is `VALIDATION_FAILED` with MSG-M24.10-03 naming G7, and the stage stays `internal`. With `rollout.ai_pilot_allowed` true and `rollout.ai_beyond_pilot_allowed` false, the same move gets the same answer naming G2 (FR-M24.10-04).

AC-M24.10-02. Given `ai.assistant` is at `pilot` and রহিম খামার (`config_version` 41) is eligible, when the rollout admin adds it, then a target row exists, `config_version` is 42, রহিম gets NTF-27 with MSG-M24.10-16, `GET /businesses/…f001/modules` lists `ai.assistant` with `stage_label` "পরীক্ষামূলক" and `enabled` false, and the module is off until রহিম switches it on through M31.03.

AC-M24.10-03 (negative). Given `ai.assistant` is at `pilot` and a what-if farm business "করিম খামার" is not a target, when its owner calls `POST /businesses/{b}/modules/ai.assistant/enable`, then the answer is 403 `MODULE_DISABLED` with MSG-M31.04-02 and nothing changes.

AC-M24.10-04. Given রহিম খামার has `ai.assistant` on and 25 confirmed AI vouchers, when the admin removes the target with a reason, then `business_modules.enabled` is false with `disabled_reason` `rollout_removed`, `config_version` is raised by 1, রহিম gets NTF-27 with MSG-M24.10-17, the 25 vouchers and their ledger entries are unchanged, and an AI request from রহিম returns `MODULE_DISABLED`.

AC-M24.10-05 (negative). Given `ai.assistant` is at `pilot` and `rollout.ai_beyond_pilot_allowed` is false, when the admin moves it to `beta` with an evidence note, then the answer is `VALIDATION_FAILED` with MSG-M24.10-03 naming G2.

AC-M24.10-06 (concurrency). Given two rollout admins have the stage form of `ai.assistant` open at `pilot`, when both save `to_stage` `internal` within one second, then one change is stored and the other gets `VERSION_CONFLICT` with MSG-M24.10-11; each affected business gets one NTF-27.

AC-M24.10-07. Given a module at `beta` is on in 58 businesses, 12 of them targets from the pilot, when the admin steps it back to `pilot` with `keep_current` true, then all 58 are targets (46 with `source` `rollback`), none is switched off, and every other business of a listing type no longer sees the module.

AC-M24.10-08 (negative). Given the area preview was made at 10:00, when the admin confirms at 10:11, then the answer is `VALIDATION_FAILED` with MSG-M24.10-10 and no row is added.

---

---

## Data dictionary additions and changes in this part

### Changed columns and constraints

| # | Table | Change | Reason |
|---|---|---|---|
| 1 | `help_articles` | New `kind varchar(10) NOT NULL DEFAULT 'article'` CHECK in ('article','tour_step'); `module_key varchar(60) NULL` FK `modules`; `tour_key varchar(40) NULL`; `anchor_key varchar(60) NULL`; `min_app_build integer NULL` CHECK (≥ 1); `video_seconds smallint NULL` CHECK (5–600); `first_published_at timestamptz NULL` (the key is locked once set); [V] `version`. `key` UNIQUE. CHECK (`kind <> 'tour_step'` OR (`tour_key` IS NOT NULL AND `anchor_key` IS NOT NULL)); CHECK (`video_url` IS NULL OR (`kind = 'article'` AND `video_seconds` IS NOT NULL)); UNIQUE (`tour_key`, `anchor_key`) WHERE `kind = 'tour_step'`; INDEX (`screen_key`) WHERE `published` | Pages, modules, tours and videos (M01.07) |
| 2 | `feedback` | `category` CHECK adds `article_vote`. New `help_article_id uuid NULL` FK `help_articles` and `helpful boolean NULL`; CHECK ((`category = 'article_vote'`) = (`help_article_id` IS NOT NULL AND `helpful` IS NOT NULL)); UNIQUE (`user_id`, `help_article_id`) WHERE `category = 'article_vote'`. `message` NULL only for votes: CHECK ((`category = 'article_vote'`) = (`message` IS NULL)) | Article votes are one row per user and article (FR-M01.07-12) |
| 3 | `feedback` | `status` CHECK becomes in ('new','seen','answered','closed') and is NULL for votes: CHECK ((`category = 'article_vote'`) = (`status` IS NULL)); CHECK (`status <> 'answered'` OR `reply_text` IS NOT NULL) | Status flow of M01.07 |
| 4 | `feedback` | New `module_key varchar(60) NULL`, `callback_requested boolean NOT NULL DEFAULT false`, `diagnostics jsonb NOT NULL DEFAULT '{}'` CHECK object (keys of BR-M01.07-05 only; a log, D-10), `device_time timestamptz NULL`, `reply_text varchar(1000) NULL`, `replied_by uuid NULL` FK `users`, `replied_at timestamptz NULL`, `internal_note varchar(1000) NULL`, `assigned_to uuid NULL` FK `users`, [V] `version`. INDEX (`status`, `created_at`), INDEX (`user_id`, `created_at`), INDEX (`module_key`, `created_at`) | M01.07 |
| 5 | `feedback` | `user_id` may be NULL (after account deletion, BR-M01.07-08) | Anonymization |
| 6 | `policy_documents` | New `status varchar(12) NOT NULL DEFAULT 'draft'` CHECK in ('draft','in_review','scheduled','published','superseded'); `edit_version integer NOT NULL DEFAULT 1` (optimistic lock; `version` already holds the policy version); `change_summary_bn varchar(500) NULL`, `change_summary_en varchar(500) NULL`; `legal_approval_ref varchar(120) NULL`, `legal_approved_on date NULL`; `register_checked_by uuid NULL` FK `users`, `register_checked_at timestamptz NULL`; `submitted_by uuid NULL`, `submitted_at timestamptz NULL`, `approved_by uuid NULL`, `approved_at timestamptz NULL` (FK `users`); `review_note varchar(500) NULL`; `superseded_at timestamptz NULL`. `doc_type` CHECK in ('terms','privacy','ai_notice'). `published_at` holds the scheduled time while `scheduled` | M24.04 |
| 7 | `policy_documents` | UNIQUE (`doc_type`) WHERE `status = 'published'`; UNIQUE (`doc_type`) WHERE `status` IN ('draft','in_review','scheduled'); CHECK (`status` NOT IN ('scheduled','published','superseded') OR (`published_at` IS NOT NULL AND `approved_by` IS NOT NULL)); a trigger refuses any change of `version`, titles, bodies, summaries, change summaries or `requires_reconsent` when the old `status` is not `draft`, and any DELETE of a row whose `submitted_at` is set | Published texts never change (FR-M24.04-02, -03, -04) |
| 8 | `modules` | New `stage_changed_at timestamptz NULL`, `stage_changed_by uuid NULL` FK `users`, `stage_reason varchar(250) NULL`. The R1 seed sets `rollout_stage` as in BR-M24.10-01 | M24.10 |
| 9 | `module_rollout_targets` | New `source varchar(10) NOT NULL DEFAULT 'manual'` CHECK in ('manual','location','rollback'), `note varchar(250) NULL`; INDEX (`business_id`) | M24.10 |
| 10 | `business_modules` | New `disabled_reason varchar(20) NULL` CHECK in ('rollout_removed','rollback','pilot_ended','retired'); NULL when the owner switched it off | Platform switch-offs (FR-M24.10-07) |
| 11 | `modules` (`manifest` jsonb, M31.01) | The manifest key `reports[]` gains the fields of M23.06 item 2: `doc_id`, `kind`, `scope`, `group`, `money_permission`, `export_permission`, `formats`, `requires_modules`, `business_types`, `route_app`, `route_web`, `api`, `offline`, `min_app_build`, `sort`. New keys `cards[]` (M23.06) and `location_metrics[]` (M23.04). `modules:validate` applies BR-M23.06-02 to all three | Registry of reports, cards and platform metrics (M23.06, M23.04) |
| 12 | `businesses` | New `exclude_from_stats boolean NOT NULL DEFAULT false`, set only through the admin API with `admin.business.update`. A plain column, not a `settings` key, because the nightly job filters on it (Part 1 D-2) | Test and demo businesses are left out of the platform report (FR-M23.04-08) |

No other column changes. Every report reads existing columns.

### New tables

One new platform table, `report_location_stats` (below). Preview tokens of M24.10 and policy preview links of M24.04 are kept in the cache with their expiry, not in tables.

**report_location_stats** (platform figures by area for the admin report; M23.04). Ladder step 4: it holds many rows per location, period and metric, rebuilt nightly. No business owns it, and it carries no `business_id`, so it cannot live in a shared business table.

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

UNIQUE (`period_kind`, `period_key`, `location_id`, `business_type_key`, `metric`, `dimension`); INDEX (`period_kind`, `period_key`, `location_type`, `metric`). Only the job `report:location-stats` writes it; only the admin API reads it.

### New `platform_settings` keys

| Key | Value [PROPOSED] | Used by |
|---|---|---|
| `help.version` | Integer; + 1 per publish, unpublish or edit of a published article | M01.07 |
| `help.video_hosts` | Empty list: videos off until the product owner names the allowed hosts | M01.07 |
| `help.link_hosts` | The platform's own web host only | M01.07 |
| `feedback.max_per_user_day` | 10 | M01.07 |
| `support.phone` | Empty: the helpline card is hidden [ASSUMPTION — OI-132]. Validation: at most 11 digits after spaces and "+880" are removed [PROPOSED]; an NTF-33 SMS wave cannot be approved while it is empty or longer (Part 6, BR-NTF-05) | M01.07 |
| `support.hours_bn` / `support.hours_en` | Empty | M01.07 |
| `retention.feedback_days` | 730 | M01.07, M26.06 |
| `policy.version` | Integer; + 1 per publish | M24.04 |
| `policy.max_schedule_days` | 90 | M24.04 |
| `policy.link_hosts` | The platform's own web host only | M24.04 |
| `policy.notify_batch_size` | 500 | M24.04 |
| `rollout.ai_pilot_allowed` | false [BLOCKED-G7] | M24.10 |
| `rollout.ai_beyond_pilot_allowed` | false [BLOCKED-G2] | M24.10 |
| `rollout.max_bulk_targets` | 1,000 | M24.10 |
| `rollout.pilot_no_target_alert_days` | 7 | M24.10 |

Deployment configuration, not platform settings (no admin can change them): `REGISTRY_INTERNAL_VISIBLE` (true in development and staging, false in production; FR-M24.10-03) and `POLICY_REQUIRE_LEGAL_REF` (true in production; FR-M24.04-14).

| Key | Value [PROPOSED] | Used by |
|---|---|---|
| `report.export_url_minutes` | 15 (minutes; a whole number from 5 to 60 [PROPOSED]) | How long the signed download link of an export stays valid. Used by every export call of FR-M23.06-09: the registry calls of M23.01, M23.02, M23.04 and M06.04 (FR-M06.04-17), and the calls that keep their own paths, RPT-01 (FR-M13.06-12), RPT-03 (FR-M13.02-09), RPT-04 (FR-M13.04-11) and RPT-05 (FR-M10.02-11). Also used by the party list export (FR-M10.01-14). Not used by M26.07 data-export links (FR-M26.07-11) or file links (§3.0.16, FR-M34.01-05), which stay at 10 minutes (Part 6 §9.6). Until v0.2 these links had a fixed 15 minutes |
| `report.export_retention_hours` | 24 | M23.06 |
| `report.export_per_user_hour` | 30 | M23.06 |
| `report.reconcile_hour` | 3 (03:00 Asia/Dhaka) | M23.06 |
| `report.location_stats_hour` | 2 (02:00 Asia/Dhaka) | M23.04 |
| `report.location_min_businesses` | 5 | M23.04 |
| `report.location_active_days` | 30 | M23.04 |
| `report.location_months_back` | 13 | M23.04 |
| `dashboard.tasks_max` | 5 | M23.03 |
| `dashboard.cycles_max` | 3 | M23.03 |
| `dashboard.low_stock_max` | 3 | M23.03 |

Existing keys used unchanged: `report.export_max_rows` (5,000) and `report.profit_max_years` (5).

### Additions to the conventions in §3.0

| Item | Addition |
|---|---|
| Sync pull `config` block (§3.0.6) | Adds `help_version` (M01.07). The phone downloads the help bundle when it rises |
| User-level outbox | Requests that are not business sync ops (feedback and article votes, M01.07) are queued on the phone with a client UUIDv7 as `id`, survive app updates, are sent with the retry schedule of §3.0.6, and are idempotent by FR-ID-03 |
| Platform content markup | Help articles and policies use the same small Markdown subset (BR-M01.07-02): headings, lists, bold and allowed links; no HTML, images or tables |
| Step-up (BR-M24.01-02) | Adds: approve or unschedule a policy (M24.04); change a module stage, retire a module, add or remove pilot businesses (M24.10) |
| Module visibility by stage | BR-M24.10-02 is the "stage visible" column of the M31.04 decision table for every stage |
| `CONSENT_REQUIRED` (§3.0.3 as extended in Part 2b) | With `consent_types: ["ai_processing"]` it is returned only by AI endpoints (FR-M24.04-10) |
| Public web paths | `/policies/{doc_type}` and `/policies/{doc_type}/{version}` on the web host (PG-W23), beside `/account/delete` (PG-W22) |
| Message keys | All keys in the Messages tables of M01.07, M24.04 and M24.10 |
| Report contract | Every listed report follows BR-M23.06-04: period presets of FR-M13.06-09; ledger lines on their `entry_date`; late lines on their posting date with `late_entries`; one snapshot and `as_of`; money and quantities as strings; totals over the whole filter; reversals as their own rows; offline figures without unsent entries; money keys left out without the money permission (`money_visible: false`) |
| Export contract | `POST <report api>/export` with the report's filters plus `format` and `language`; online only; synchronous; signed URL valid `report.export_url_minutes`; file kept `report.export_retention_hours`; at most `report.export_per_user_hour` per user, then `RATE_LIMITED`; more than `report.export_max_rows` rows gives `VALIDATION_FAILED` with rule `too_many_rows`; a format the report does not offer gives `VALIDATION_FAILED` with rule `format_not_allowed`; audit `<report key>.exported` without amounts (FR-M23.06-09) |
| Export files | Header with business, title, filters in words, period, `as_of` and the user; footer "হিসাবডালি দিয়ে তৈরি"; PDF A4 with an embedded Bangla font; XLSX with numeric cells, 2 and 3 decimals and Indian grouping; CSV UTF-8 with BOM and plain ASCII numbers (FR-M23.06-10) |
| Card responses | A dashboard card that fails returns `status: "error"` and does not fail the response (FR-M23.03-03) |
| Small-cell rule | Any platform figure by area hides a cell of fewer than `report.location_min_businesses` businesses, and its next smallest sibling when it is the only hidden one (FR-M23.04-06) |
| Reconciliation | Each money report has a ledger rule (BR-M23.06-05), tested in Part 6 §11 and checked nightly (FR-M23.06-13) |
| Global error codes | None new |
| Message keys | All keys in the Messages tables of M23.01, M23.02, M23.03, M23.04 and M23.06 |

### Additions to the M25.05 sync entity list

None. Help, feedback, policies and rollout are not business sync entities. The help bundle and feedback use user-level endpoints. The `config` block carries `help_version`, and the existing `config_version` carries every stage and target change.

None. The menu pull of M31.05 carries the resolved `reports` and `cards`; their changes follow `menu_version`. The phone keeps the last dashboard answer per business and period on the phone only. Reports read entities that are already synced.

### Permission keys introduced

| Module | Keys |
|---|---|
| — | None. Help, feedback, policies and pilot offers need no business permission. Switching a pilot module on still needs the existing `core.registry.module.update` (owner only) |
| `core.report` | `core.report.sales.view`, `core.report.sales.export`, `core.report.expense.view`, `core.report.expense.export`, `core.report.stock.view`, `core.report.stock.export`, `core.report.area.view`, `core.report.area.export`: each Owner ✓, Manager ✓, Data entry —, Viewer ✓ |
| `core.ledger` | `core.ledger.ledger.export` (trial balance and account statements): Owner ✓, Manager ✓, Data entry —, Viewer ✓ |
| `core.purchase` | `core.purchase.memo.share` (RPT-18 purchase memo) [PROPOSED]: Owner ✓, Manager ✓, Data entry ✓, Viewer — (as `core.sales.memo.share`) |
| `agri.labor` | `agri.labor.wage_slip.share` (RPT-19 wage slip) [PROPOSED]: Owner ✓, Manager ✓, Data entry —, Viewer — |

For businesses that already have the modules on when MS4 is released, the new keys go to the Owner role only until the owner ticks them for other roles (Part 2b M31.01 step 5, AC-M02.03-04); new businesses get `default_roles`, which are the roles above. They follow the §2.3 row "Profit and loss, all reports, dashboard".

### Platform (admin) permission keys introduced

| Key | Super | Operations | Support | Content | Rollout | Finance | Verification |
|---|---|---|---|---|---|---|---|
| `admin.help.view` | ✓ | — | ✓ | ✓ | — | — | — |
| `admin.help.update` | ✓ | — | — | ✓ | — | — | — |
| `admin.feedback.view` | ✓ | — | ✓ | ✓ | — | — | — |
| `admin.feedback.update` | ✓ | — | ✓ | — | — | — | — |
| `admin.policy.view` | ✓ | — | — | ✓ | — | — | — |
| `admin.policy.update` | ✓ | — | — | ✓ | — | — | — |
| `admin.policy.approve` | ✓ | — | — | — | — | — | — |
| `admin.module.rollout` | ✓ | — | — | — | ✓ | — | — |
| `admin.module.retire` | ✓ | — | — | — | — | — | — |

Referenced, defined earlier: `admin.module.view`, `admin.business_type.view`, `admin.business_type.update` (Part 2b, M31), `admin.user.reveal_mobile` (Part 2b, M24.02), `admin.setting.update` (Part 2b, M24.01).

| `admin.location_report.view` | ✓ | ✓ | — | — | ✓ | ✓ | — |
| `admin.location_report.export` | ✓ | ✓ | — | — | — | ✓ | — |

These follow §2.4 "Location-wise platform report (M23.04, OI-13)": Super V X, Operations V X, Rollout V, Finance V X.

### Page list additions and changes (§4.3)

| Page | Change |
|---|---|
| PG-A67 | Built in MS4: help by page and module from the phone's bundle, local search, tour replay, helpline card, feedback form with a preview of the diagnostics, "আমার মতামত" with replies. Offline: reading help and writing feedback yes; videos no (M01.07) |
| PG-A03, PG-A04, PG-A07, PG-A09 | "সাহায্য" link to the articles of public pages and the helpline card (M01.07) |
| Every app page | "?" in the app bar when the page has help; ⋮ → "সমস্যা জানান" (M01.07) |
| PG-A13 | First-run tour (M01.07) |
| PG-A05 | In re-consent mode shows "কী বদলেছে" (MSG-M24.04-19) above the summary (M24.04) |
| PG-A63 | Labels "পরীক্ষামূলক" (pilot) and "ভেতরের পরীক্ষা" (internal, staging only) beside "বিটা"; a pilot module is listed only for its target businesses (M24.10) |
| PG-A69 | Version, "কার্যকর" date, summary, full text, past versions, cached copy offline with the date last checked; preview mode for admins (M24.04) |
| PG-W23 (new) | নীতিমালা / Policies · public web page `/policies/{doc_type}` and `/policies/{doc_type}/{version}`, no sign-in, `?locale=bn` or `en`, links to PG-W22 · Pub · M24.04 · online only |
| PG-D11 | Stage shown beside each module of a preset; hint when a `general` module could become default (M24.10) |
| PG-D12 | New "Rollout" tab: stage changes with guards and previews, pilot business list with area add and removal, adoption counts (M24.10) |
| PG-D15 | Policy versions per type: draft editor with phone and desktop previews, submit checks, side-by-side review, approve now or on a date, reject, unschedule (M24.04) |
| PG-D16 | Two tabs: help articles (editor, phone preview, publish, votes) and the feedback inbox (filters, reply, close, notes, assignment) (M01.07) |
| PG-A73 (new) | রিপোর্টের প্রিভিউ ও শেয়ার / Report preview and share · P-DETAIL · roles: any member who may export the report shown · M23.06, M23.01 · Offline: yes for pages made on the phone (RPT-12); exports need internet. Shows the file, its size and its expiry, with "শেয়ার" (Android share sheet) and "প্রিন্ট" (Android print service) |
| PG-A13 | Cards from the registry in the order of BR-M23.06-07; first card labels আয়, খরচ, লাভ or ক্ষতি; the low-stock card is hidden when empty; Data entry sees the cards its keys allow (BR-M23.03-08); "হিসাব {time} পর্যন্ত" |
| PG-A54 | Roles O M V → all members; each member sees only the entries its keys allow. Groups of BR-M23.06-03, search, offline badge |
| PG-A56 | Roles O M V → all members; Data entry sees quantities only (FR-M08.04-17). "একসাথে দেখুন" adds জমি, মৌসুম and ফসল বছর; export (M23.01) |
| PG-A57 | Tabs মজুদ, বিক্রি, খরচ, বাকি (M23.02; বাকি is RPT-04 of M13.04) and এলাকা (M23.04, online only) |
| PG-A22 | ⋮ "সারাংশ শেয়ার" opens PG-A73 with RPT-12 (M23.01) |
| PG-A48, PG-W17 | "Excel / PDF" for the trial balance and an account statement (`core.ledger.ledger.export`, M23.02) |
| PG-A14, PG-W02 | Figures per business defined by M23.03 (FR-M23.03-12) |
| PG-W03 | Same cards as PG-A13, plus "মাস অনুযায়ী আয় ও খরচ" for the fiscal year and "পাওনা কত পুরনো" |
| PG-W19 | One tab per registry report the user may see; "Excel", "PDF" and "CSV" only for the formats the user may export |
| PG-D12 | New read-only tab "রিপোর্ট ও কার্ড" (M23.06, `admin.module.view`) |
| PG-D22 | Specified by M23.04: filters, levels from division to union or ward, suppressed cells, export |

### Notification IDs reserved (full specification in Part 6 §7)

| ID | Event | Channel | Sub-modules |
|---|---|---|---|
| NTF-27 | Pilot offer: a business became a target of a `pilot` module (when added, or when the module moves from `internal` to `pilot`). Pilot ended: the platform switched a module off for the business (target removed, rollback, `pilot` → `internal`, retirement). To the owner. Templates `rollout.offered` and `rollout.ended`; dedupe subject `{module_key}:{business_id}:{kind}:{config_version}` | In-app with the module and business names (MSG-M24.10-16, -17); push without the business name ("হিসাবডালি: নতুন সুবিধা পরীক্ষার জন্য তৈরি" / "হিসাবডালি: একটি সুবিধা বন্ধ হয়েছে"); group `system` | M24.10, M22.02 |
| NTF-28 | Feedback answered (to the user who sent it); template `feedback.replied`; dedupe subject `{feedback_id}:{replied_at}` | In-app with the reply text; push without it ("হিসাবডালি: আপনার মতামতের উত্তর এসেছে"); group `system` | M01.07, M22.02 |
| NTF-29 | A policy version was submitted for approval (to every super admin except the submitter) | Admin in-app | M24.04 |
| NTF-12 (scope) | Now also the non-blocking notice of a version with `requires_reconsent = false` (in-app only, MSG-M26.04-09). Audience by BR-M24.04-01; queued in batches of `policy.notify_batch_size`; body adds MSG-M24.04-19 | In-app; push only when agreement is needed | M24.04 |
| NTF-10 (scope) | Now also: a scheduled policy publish failed for 30 minutes; `ai.assistant` has targets but no published `ai_notice`; a `pilot` module has had no target for 7 days | Admin in-app | M24.04, M24.10 |
| NTF-10 (scope) | Now also: a money report did not reconcile with the ledger in the nightly check (report, business ID and period only; the two figures stay in the audit event `core.report.reconcile.failed`, FR-NTF-19); the location statistics job failed or had not finished by 06:00 | Admin in-app | M23.06, M23.04 |

No new notification ID. The dashboard and reports notify nobody.

### Corrections made to earlier parts

Folded into the earlier parts in v0.2; see the correction history (Part 6c, Appendix B, which keeps every row with its fold status).

## New open issues in this part

| OI | Question | Why it matters | Blocks | Options and recommendation | Decision owner | Needed before | Source |
|---|---|---|---|---|---|---|---|
| OI-131 | Plan Q9: may M01.07, M05.04, M07.04, M09.04, M13.05 and M23.04 move after the pilot to make R1 smaller? | MS4 carries the pilot; each of these adds build and test time. For M01.07, feedback is how the pilot hears farmers | M01.07, M05.04, M07.04, M09.04, M13.05, M23.04; MS4 plan | (a) keep all in R1 as specified; (b) for M01.07, keep feedback and the helpline card and move articles, videos and tours after the pilot. Recommend (a), with (b) as the fallback if MS4 is late. The other sub-modules are decided one by one | Product owner | Before MS4 starts | Plan Q9 |
| OI-132 | Which support channel will the pilot have: a helpline number, its hours, and who answers? | Farmers who cannot type need a voice channel; the helpline card and call-backs (M01.07) need a number and people | M01.07 (BR-M01.07-07), UAT | Recommend: one helpline number answered in office hours by the support admin during the pilot; the card stays hidden until it is set | Product owner | MS4 | New |
| OI-133 | Which policy changes need new agreement from users, how long before a new version takes effect must users be told, and which language version prevails? | Asking too often annoys farmers; asking too rarely may break the 2026 Act [UNVERIFIED] | M24.04 (BR-M24.04-03, `publish_at`), M26.04 (FR-M26.04-10) | (a) effect at publish, no notice period; (b) a fixed notice period, set through `publish_at`. The design supports both. Recommend: the lawyer decides, together with the R1 policy texts | Lawyer, product owner | MS4 | LEG-06, LEG-12 |
| OI-134 | What pilot results allow a module, AI entry in particular, to move from pilot to beta and then to general? | Without agreed numbers the evidence note is opinion, and AI could be opened too early or kept closed too long | M24.10 (BR-M24.10-04), M36.07, M36.08, MS4 exit | Recommend: the product owner sets the targets before the pilot starts. For AI: share of drafts confirmed unchanged, wrong-draft rate, monthly cost per business (Plan §13), and no open critical defect | Product owner | MS4 | Plan §13, Plan Q12 |
| OI-135 | Who writes and checks the R1 help articles and tour texts, and are videos needed for the pilot? | Wrong help misleads farmers; videos take time to make and data to watch | M01.07 | Recommend: the content admin writes articles for the most used pages before the pilot and checks them with a few pilot farmers; videos are optional in R1 | Product owner | MS4 | New |
| OI-136 | May a user attach a screenshot to feedback? | Screenshots show problems quickly, but can show the business's accounts to support, while no admin may see books by default (OI-17) | M01.07 | Recommend: not in R1; collect the need during the pilot | Product owner, lawyer | MS4 | New (suggestion) |
| OI-137 | May the platform location report show money totals by area (sales, cost per মণ), and is 5 businesses the right minimum cell? | Area prices and costs would help extension work and partners. But they are business data, the privacy policy (M26.04, M24.04) may need to cover such use, and small areas can reveal one farm [UNVERIFIED legal] | M23.04 (FR-M23.04-06, -07) | (a) no money in R1, minimum 5 businesses; (b) money with a minimum of 10 and a privacy-policy clause; (c) money only from businesses that opt in. Recommend (a) | Product owner, legal adviser | MS4 | M23.04 |
| OI-138 | When the nightly check finds a report that does not match the ledger, should the business be told, and how? | Telling the owner builds trust but may alarm about an internal fault. Silence hides a wrong figure the owner may act on | M23.06 (FR-M23.06-13) | (a) admins only, fix within a day, then tell the owner if a figure they saw was wrong; (b) a banner on the affected report at once; (c) both. Recommend (a) for the pilot | Product owner, tech lead | MS4 | M23.06 |

---

End of Part 5a. [Part 5b](SRS_R1_Part5b.md), delivered with this part, continues MS4 with M26 Security & Compliance and M36 AI Assistant.
