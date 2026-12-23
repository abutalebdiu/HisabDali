# Software Requirements Specification

## HisabDali (হিসাবডালি) — Release 2 and 3

### Part 8 — Personal ads (M80) and service booking (M81): website pages and form rules

| Item | Value |
|---|---|
| Version | 0.1, 13 December 2026 |
| Why this part exists | Module plan v4.4 (Plan/01, Plan/07, Plan/08, Dec 13) added M80 personal ads (R2, MS9) and M81 service booking (R3, MS10). The MS1a website now has sample pages for both. This part lists those pages, gives the two forms (post an ad, book a service) their fields and validation in the same form as Part 7, and records what the sample pages leave for later. |
| Sub-modules covered | M80.01 to M80.05, M80.07, M80.09, M80.10 (pages and the ad form); M81.01, M81.03 to M81.06, M81.08, M81.10, M81.12 (pages and the booking form) |
| Pages | PG-P24 to PG-P35 (§8.1), added to Part 1 §4.3 |
| Code (services) | since batch 22: modules `App\Modules\ServiceCatalog`, `ServiceProviders`, `ServiceBookings` (they replaced `SampleServices` and `BookingRequest`); the verified mark `IdentityChecks`, packages of ads `AdPackages` |
| Code | personal ads since batches 19 and 20: modules `App\Modules\Classifieds` (posting, lists, pages), `AdReview`, `AdChats`, `AdBoosts` (they replaced `AdPostRequest` and the sample pages); what the service form sends: module `App\Modules\SiteMessages` (a request HisabDali calls back about, where nobody works yet); `App\Support\Site\MarketCategories`, `SampleAds`, controllers `AdController`, `ServiceController`, `SearchController`, views `resources/views/site/ads`, `site/services`, `site/search.blade.php`, texts `lang/*/market.php` |
| Status | Every rule here is [PROPOSED] until OI-02 approves it, like the rest of this SRS. The owner's decisions of 13 December 2026 (Plan/07 and Plan/08) are marked "(owner)". New questions OI-184 to OI-186 are in §8.7. |
| Common rules | Part 1 §3.0.7 to §3.0.9 apply: Bangla and English digits are both accepted in every number, date and mobile field and stored as ASCII (BR-TXT-03); mobiles by BR-TXT-04 and stored as +8801XXXXXXXXX; text by BR-TXT-01 (trimmed, invisible characters removed); files by §3.0.16. |

### What changes elsewhere

| Where | Change |
|---|---|
| Part 1 §4.3 | Public pages PG-P24 to PG-P35 added (§8.1 here). |
| Part 1 §4.4 | New layout W-MARKET: logo, one search box, shop / ads / services tabs, account, sample note, footer. The shop layout (W-STORE) shows the same three tabs. |
| Plan/01 M04.02 | One category list for shop, ads and services. Each category carries where it runs (`shop`, `ads`, `services`) and a group (`goods`, `service`). The admin screen to set this (M80.14, M81.14) is not built in MS1a. |

---

## 8.1 Pages

| ID | Page (BN / EN) and what it holds | Sub-modules | Release (MS1a state) | Route |
|---|---|---|---|---|
| PG-P24 | বিজ্ঞাপন / Ads home: hero with "post an ad", goods and property categories, work and service ad categories (with a link to Services), TOP ads, newest ads, safety tips | M80.04 | R2 (built in batch 20) | `GET /ads` `ads.index` |
| PG-P25 | বিজ্ঞাপনের category / Ads in a category: count, "post an ad here", filters (district, condition, min and max price in Bangla or English digits, sort: newest, lowest, highest), TOP first, other categories | M80.04 | R2 (built in batch 20) | `GET /ads/c/{category}` `ads.category` |
| PG-P26 | একটা বিজ্ঞাপন / One ad: photos, TOP and urgent marks, price with "negotiable", place and age, condition, category details, description, seller card (personal or business, member since, verified mobile), show number (signed-in only), chat, make an offer, save, report, safety box, similar ads | M80.05 | R2 (built in batch 20) | `GET /ads/{slug}` `ads.show` |
| PG-P27 | বিজ্ঞাপন দিন / Post an ad: five steps (what, details and price, photos, where, contact), rules box, review note (§8.3). Signed-out visitors go to log-in first | M80.02, M80.03, M80.07 | R2 (built in batch 19) | `GET/POST /ads/post` `ads.create`, `ads.store` |
| PG-P28 | আমার বিজ্ঞাপন / My ads: each ad with its state (live, being checked, sold, expired), views, chats, days left; edit, mark as sold, renew; notice after posting | M80.09, M80.10 | R2 (built in batches 19 and 20) | `GET /account/ads` `account.ads` |
| PG-P29 | সেবা / Services home: hero with a service search, kinds of service with counts, popular services with "from" prices, how it works in four steps, join as a provider | M81.01, M81.05 | R3 (built in batch 22) | `GET /services` `services.index` |
| PG-P30 | সেবার category / Services in one kind, then the other kinds | M81.01 | R3 (built in batch 22) | `GET /services/c/{category}` `services.category` |
| PG-P31 | সেবা ও সেবাদাতা / One service and its providers: options, included and not included, time, warranty, quote note for visit-then-quote services; district filter (default: the buyer's saved district) and sort (rating, price, jobs); each provider with own price per option, rating, reviews, jobs, verified, police clearance, next free slot and a Book button | M81.01, M81.03, M81.05 | R3 (built in batch 22) | `GET /services/{slug}` `services.show` |
| PG-P32 | সেবাদাতার প্রোফাইল / Provider profile: kind (solo or shop), areas, since, badges, about, visit charge, next free time, confirm time, own price for each service with Book, reviews | M81.10, M81.12 | R3 (built in batch 22) | `GET /services/providers/{slug}` `services.provider` |
| PG-P33 | বুকিং / Book a service: five steps (what, where, when, provider, you and payment), promises box (§8.4) | M81.04, M81.05 | R3 (built in batch 22) | `GET/POST /services/{slug}/book` `services.book`, `services.book.store` |
| PG-P34 | বুকিংয়ের অবস্থা / Booking status: number SB-YYMMDD-NNNN, five steps, what happens now, provider, date and slot, locked price and estimate, change provider, cancel | M81.06, M81.08 | R3 (batch 22; the steps after confirming come with M81.06) | `GET /services/bookings/{number}` `services.booking` |
| PG-P35 | খোঁজ / One search: one box for shop, ads and services (owner); three tabs with counts; opens on the first tab with results; product, ad and service cards look different | M04.02, M80.04, M81.01 | R2 (shop, ads), R3 (services) | `GET /search?q=&tab=` `search` |

**Look and feel.** Shop is green, ads violet, services teal, so a buyer can always tell which part they are in. Every page works at 390 px wide (one column, tabs scroll sideways, forms full width) and on desktop.

---

## 8.2 Who can do what

| Action | Who | Rule |
|---|---|---|
| See ads, services, providers, search | Anyone | No log-in needed |
| See a seller's number, chat, offer, save, report | Signed-in user | M80.05: the number is shown only to signed-in buyers with a verified mobile; the seller can hide it and keep chat only |
| Post an ad | Signed-in user with a verified mobile; no business needed (owner) | A business may also post; its ads show "business ad" |
| Book a service | Anyone, with name and mobile (OI-185) | The provider sees the full address only after confirming |
| Edit, mark sold, renew | The ad's owner | An edited ad is checked again (M80.07) |

---

## 8.3 M80.02, M80.03 · Post an ad (PG-P27)

**1. Description and user story**

Anyone with an account can post one item per ad. The ad is checked by an admin before it goes live (owner; target 2 hours) and stays live for 60 days (M80.10).

As a person moving house, I want to sell my used fridge from my phone in a few minutes, so that buyers near me can call me.

**2. Input fields**

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Stored as |
|---|---|---|---|---|---|---|
| `category` | Category | enum | Y | One of the categories that run in `ads` (MarketCategories::in('ads')) | from `?category=` | `ads.category_id` |
| `title` | শিরোনাম / Title | string | Y | 10 to 70 characters after BR-TXT-01; must not hold 6 or more digits in a row (after Bangla digits are converted) or a link (`http:`, `https:`, `www.`) (BR-M80.02-03) | — | `ads.title` |
| `condition` | অবস্থা / Condition | enum | Y for categories with conditions | `new`, `like_new`, `good`, `fair`, `reconditioned`; must be empty for land and flats, animals and service ads (SampleAds::NO_CONDITION) | — | `ads.condition` |
| `price` | দাম (টাকা) / Price (Tk) | integer | Y | After digit conversion and comma removal: whole taka, 1 to 999,999,999 | — | `ads.price` |
| `price_type` | দামের ধরন / Price type | enum | Y | `total`, `per_month`, `from`; `per_month` only for property and tuition; `from` only for service-group categories (BR-M80.02-02, OI-184) | `total` | `ads.price_type` |
| `negotiable` | দাম আলোচনা সাপেক্ষ / Negotiable | bool | N | `true` or `false` | `false` | `ads.negotiable` |
| `description` | বিবরণ / Description | text | Y | 20 to 4,000 characters | — | `ads.description` |
| `photos[]` | ছবি / Photos | files | Y | At least 1, at least 3 for vehicles and property; at most 10 (admin can raise to 20, M80.14); each JPG, PNG or WebP, at most 5 MB | — | `ad_photos` |
| `district` | জেলা / District | enum | Y | One of the 64 districts | buyer's saved district | `ads.district_id` |
| `area` | এলাকা / Area | string | Y | 1 to 60 characters | — | `ads.area` |
| `name` | আপনার নাম / Your name | string | Y | Person name rule (BR-TXT-02) | account name | `ads.contact_name` |
| `mobile` | মোবাইল নম্বর / Mobile | mobile | Y | BR-TXT-04; must be the account's verified mobile or verified by OTP | account mobile | `ads.contact_mobile` |
| `contact` | যোগাযোগের উপায় / How to contact | enum | Y | `phone_chat` or `chat` | `phone_chat` | `ads.contact_mode` |
| `rules` | বিজ্ঞাপনের নিয়ম / Ad rules | bool | Y | Must be ticked (`accepted`) | unticked | not stored (the time is logged) |

**3. Business rules**

- BR-M80.02-01. Price digits: `২৫০০০`, `25000`, `২৫,০০০` and `25,000` all store as 25000. A price with a decimal point is refused.
- BR-M80.02-02. Price type must fit the category: "per month" for flats, land and property to rent and for tuition; "from" for work and service ads. Others use "total".
- BR-M80.02-03. No contact details in the title. The check is done after digit conversion, so `০১৭১২৩৪৫৬৭৮` is caught too. Model numbers such as "A54 128GB" pass.
- BR-M80.03-01. Photo count depends on the category (vehicles, property: 3 or more). Photos with phone numbers, logos or screenshots are rejected at review (M80.07), not by the form.
- BR-M80.07-01. Every new or edited ad goes to review. It is live only after an admin approves it, or by itself for known sellers in a category where the admin allows it (off at the start). Rejection gives one of the fixed reasons.
- BR-M80.10-01. An ad lives 60 days, then expires; the owner can renew it (free once every 7 days, M80.09). Free-ad limits per 30 days (M80.10) are checked before saving; over the limit the ad is kept as a draft.
- BR-M80.11-01. TOP, urgent and highlight are paid features, all off at the start (owner); the form shows none of them until the admin turns one on.

**4. Messages** (`lang/*/market.php`)

| Key | BN | EN |
|---|---|---|
| `market.post.errors.per_month` | "প্রতি মাসে" দাম শুধু বাসা ভাড়া, জমি-বাড়ি আর টিউশনে চলবে। | A "per month" price is only for flats to rent, property and tuition. |
| `market.post.errors.from` | "থেকে শুরু" দাম শুধু কাজ ও সেবার বিজ্ঞাপনে চলবে। | A "starting from" price is only for work and service ads. |
| `market.post.errors.title_contact` | শিরোনামে ফোন নম্বর বা লিংক দেওয়া যাবে না। এগুলো যোগাযোগের ঘরে দিন। | The title cannot hold a phone number or a link. Put those in the contact fields. |
| `market.post.sent` | বিজ্ঞাপন জমা হয়েছে। দেখে নিয়ে চালু করা হবে। | Your ad was sent and will go live after a check. |
| `market.post.login_first` | বিজ্ঞাপন দিতে আগে লগইন করুন। … | Log in to post an ad. … |

Other errors use the global validation messages with the field names of `market.post.fields`.

**5. Edge cases**

| Case | Result |
|---|---|
| Price typed `২৫,০০০` | Stored 25000 |
| Price `0` or `-500` | Refused: at least 1 |
| Title "ফ্রিজ বিক্রি 01712345678" or with `০১৭১২৩৪৫৬৭৮` | Refused: title_contact |
| Category "land" with a condition sent | Refused: condition must be empty |
| Vehicle with 2 photos | Refused: at least 3 photos |
| 11 photos | Refused: at most 10 |
| A 6 MB photo or a PDF | Refused for that photo |
| Signed-out visitor opens /ads/post | Sent to log-in with login_first, back to the form after |
| Signed-out POST to /ads/post | 403 |

**6. Acceptance criteria**

1. A signed-in user fills the five steps with Bangla digits and sees "sent"; the ad shows on My ads as "being checked".
2. Each refusal in §8.3.5 shows its message under the field, with the other answers kept.
3. Only categories that run in ads appear in the category list, grouped as goods and service ads.
4. On a 390 px screen every field is full width and the submit button is reachable without sideways scrolling.

---

## 8.4 M81.04, M81.05 · Book a service (PG-P33)

**1. Description and user story**

The buyer picks the service option and quantity, the address, a date and time slot, and the provider themself (owner: the platform never assigns). The price shown is locked for this booking (M81.02). The provider confirms within 30 minutes (admin setting); if not, the buyer gets an SMS and picks someone else, free (M81.05, M81.08).

As a flat owner in Mirpur, I want to compare three AC technicians' prices and ratings and book one for tomorrow morning, so that I am not stuck with whoever comes.

**2. Input fields**

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Stored as |
|---|---|---|---|---|---|---|
| `option` | ধরন / Option | enum | Y | One of this service's option keys | first option | `bookings.option_key` |
| `quantity` | কতগুলো / Quantity | integer | Y | After digit conversion 1 to 10 (OI-186) | 1 | `bookings.quantity` |
| `district` | জেলা / District | enum | Y | One of the 64 districts; the service must be open there (M81.03) | buyer's saved district, else Dhaka | `bookings.district_id` |
| `area` | এলাকা / Area | string | Y | 1 to 60 characters | — | `bookings.area` |
| `address` | পুরো ঠিকানা / Full address | text | Y | 10 to 300 characters; shown to the provider only after confirming | — | `bookings.address` |
| `date` | তারিখ / Date | date | Y | `YYYY-MM-DD` after digit conversion; today to today + 30 days, Asia/Dhaka (OI-186) | — | `bookings.date` |
| `slot` | সময় / Time | enum | Y | `09-11`, `11-13`, `14-16`, `16-18`, `18-20` (OI-186) | `11-13` | `bookings.slot` |
| `problem` | সমস্যার কথা / Problem | text | N | 0 to 500 characters | — | `bookings.problem` |
| `provider` | সেবাদাতা / Provider | enum | Y | An active provider who offers this service in `district` (BR-M81.05-01) | `?provider=` or the top-rated | `bookings.provider_id` |
| `name` | আপনার নাম / Your name | string | Y | Person name rule (BR-TXT-02) | account name | `bookings.buyer_name` |
| `mobile` | মোবাইল নম্বর / Mobile | mobile | Y | BR-TXT-04; OTP when not signed in (OI-185) | account mobile | `bookings.buyer_mobile` |
| `payment` | কাজের পরে কীভাবে দেবেন / Pay after the work by | enum | Y | `cash`, `bkash`, `nagad` | `cash` | `bookings.payment_method` |

**3. Business rules**

- BR-M81.05-01. The provider must offer the service in the chosen district; otherwise the error `market.book.errors.provider_area` shows and the list reloads for that district.
- BR-M81.02-01. The unit price shown on the provider row is copied into the booking and does not change if the provider edits prices later. Visit-then-quote services lock the visit charge; the quote comes later (M81.07).
- BR-M81.05-02. The provider has 30 minutes (admin setting, M81.14) to confirm. Past that the booking shows "pick someone else" and cancelling is free.
- BR-M81.08-01. Cancelling is always free while the provider has not confirmed. A late-cancel charge exists as an admin setting, off at the start. The time can be changed at most twice.
- BR-M81.06-01. Steps: requested → confirmed → on the way → started → done. In R3 "started" and "done" each need the buyer's OTP, and the quote approval sits between them for visit-then-quote (M81.06, M81.07); the MS1a page shows the five main steps only.
- BR-M81.09-01. Payment is after the work, to the provider; the booking records how.

**4. Messages**

| Key | BN | EN |
|---|---|---|
| `market.book.errors.provider_area` | এই সেবাদাতা আপনার জেলায় এই সেবা দেন না। তালিকা থেকে অন্য কাউকে বাছুন। | This provider does not offer this service in your district. Pick another from the list. |
| `market.book.sent` | বুকিং পাঠানো হয়েছে। সেবাদাতা নিশ্চিত করলে SMS যাবে। | Booking sent. You get an SMS when the provider confirms. |

**5. Edge cases**

| Case | Result |
|---|---|
| Quantity `২` | Stored 2 |
| Quantity `0` or `11` | Refused: 1 to 10 |
| Date typed `২০২৬-১২-১৫` | Read as 2026-12-15 |
| Date yesterday, or 31 days ahead | Refused |
| Provider from Chattogram while district is Dhaka | Refused: provider_area |
| Option key from another service | Refused |
| District with no provider for this service | The provider step says so and the Book button cannot be sent without a provider |

**6. Acceptance criteria**

1. From a service page, Book on a provider opens the form with that provider chosen.
2. A valid booking shows the status page with a number SB-YYMMDD-NNNN and the step "sent".
3. Each refusal in §8.4.5 shows its message with the other answers kept.
4. The provider rows show each provider's own price for the chosen option; for visit-then-quote services the visit charge.

---

## 8.5 One search (PG-P35)

- One text box on every market page searches shop products, personal ads and services at once (owner). Bangla and English words both match; Bangla digits are converted.
- Results are in three tabs with counts. With no tab chosen, the first tab with results opens; a tab with no results says so and, on Ads, offers "post an ad".
- An ad never appears in the shop tab and a product never in the ads tab; vehicles from showrooms stay in the shop and personal vehicles in ads (M80.16).

## 8.6 What the MS1a pages leave for later

| Item | Where it belongs |
|---|---|
| Admin screen to set where each category runs, ad fees and limits, service settings | M80.14 `/admin/settings/ads` (built in batch 20), M81.14 `/admin/settings/services` (built in batch 23) |
| Chat, show number, offer, save and report buttons (go to log-in) | M80.05, M80.06, M80.08 (R2), built in batch 20 |
| Area as division → district → upazila → area, "exchange possible", brand and model lists | M80.01, M80.02 (R2), built in batch 19 |
| Distance sort for providers (needs the buyer's location) | M81.05 (R3) |
| Quote approval and OTP at start and end of a job | M81.06, M81.07 (R3), built in batch 23 |
| Provider sign-up and the provider panel | M81.10, M81.11 (R3), built in batch 23 |
| Ad safety page, provider terms page, boost (TOP) payment page | M80.08 and M80.11 (built in batch 20), M81.10 (built in batch 23) |

## 8.7 Open questions

| ID | Question | Proposed answer |
|---|---|---|
| OI-184 | Which categories may use "per month" and "from" prices? | "Per month": flats, land and property to rent, and tuition. "From": work and service ads. Everything else "total". |
| OI-185 | Can someone book a service without an account? | Batch 22: the form can be filled in signed out; booking needs a short sign-up, whose SMS code proves the number, and what was filled in is kept. Proposed before: yes, with name and mobile and a one-time OTP; the account is made in the background so they can see their bookings. |
| OI-186 | Booking window, slots and quantity | Up to 30 days ahead; five 2-hour slots from 9 am to 8 pm; quantity 1 to 10. In R3 each provider's own free times replace the fixed slots (M81.11). All three as admin settings. |
