# Software Requirements Specification

## HisabDali (হিসাবডালি) — Release 1 (SME Core, Agriculture, AI entry beta)

### Part 2a of 6 — §3 Features for MS1: M01 Account, M02 Business and permission, M03 Location, M04 Master data

| Item | Value |
|---|---|
| Document | SRS-R1, Part 2a of 6 |
| Version | 0.3, draft for review (corrections folded in v0.2, fold-review fixes in v0.3; see the version history in Part 1) |
| Date | 12 December 2026 (v0.1: 9 December 2026) |
| Builds on | [Part 1](SRS_R1_Part1.md): conventions §3.0, roles §2, pages §4, data dictionary §5, open issues OI-01 to OI-31 |
| Next part | Part 2b: M13.01, M13.11, M22.01, M24.01–M24.03, M25.01, M25.07, M26.01, M26.04, M26.06, M31.01–M31.06 |
| Status | Draft. Nothing here is approved until the product owner signs it off (OI-02). |

---

## Coverage of this part

MS1 has 43 sub-modules. Part 2 is split at a module boundary: this part covers the 26 sub-modules of M01–M04; Part 2b covers the other 17. M01.07 is MS4 and is in Part 5.

| Module | Sub-modules in this part | Count |
|---|---|---|
| M01 Account & Authentication | M01.01, M01.02, M01.03, M01.04, M01.05, M01.06 | 6 |
| M02 Business & Permission | M02.01, M02.02, M02.03, M02.04, M02.05 | 5 |
| M03 Location | M03.01, M03.02, M03.03, M03.04, M03.05, M03.06, M03.07, M03.08, M03.09 | 9 |
| M04 Master Data | M04.01, M04.02, M04.03, M04.04, M04.05, M04.06 | 6 |
| **Total** | | **26** |

## How to read a feature

Every feature starts with one header line: **ID · name · milestone · layer · owning module (key) · depends on · tables and entity types used**. It then has the 13 items the prompt requires, always in this order:

1. Description and user story · 2. Input fields · 3. Workflow and functional requirements · 4. Business rules · 5. Ledger and stock effect · 6. Status flow · 7. Permissions · 8. Messages · 9. Edge cases · 10. API · 11. Audit events · 12. AI · 13. Acceptance criteria

Shorthand used in this part:

| Item | Meaning |
|---|---|
| API paths | Relative to `/api/v1`. Every response uses the §3.0.2 envelope; samples show only `data`. Error codes are from §3.0.3 plus the additions at the end of this part. |
| `→` and `←` | `→` is the request body, `←` is the response status and body. IDs are shortened with `…` in samples. |
| Admin actions | The admin panel is server-rendered (Laravel + Blade); it calls the same service classes and has no public JSON API. Admin features are written as actions with a permission key `admin.<resource>.<action>`, the page ID and the audit event. |
| Web | The web business panel calls the same endpoints through its own session (§3.0.1). A workflow lists web steps only where they differ from the app. |
| Offline | "Offline: Y" means the field can be created or edited on the phone without internet and is sent by sync (§3.0.6). |
| Sample data | Names, numbers, villages and amounts are samples. The pilot upazila is open (OI-26) and is written `<pilot upazila>`. Mobile numbers in samples use the 01711-00000x range and are not real. |
| NTF IDs | Notification IDs reserved here (NTF-01 to NTF-08) are specified fully in Part 6 §7 under the same IDs. |

Settings with values marked [PROPOSED] are stored in `platform_settings` so an admin can change them without a release (every change is audited, §3.0.14).

---
## 3.1 M01 · Account & Authentication (`core.account`)

| Item | Value |
|---|---|
| Release and milestone | R1 · MS1 (M01.01–M01.06); M01.07 is MS4 (Part 5) |
| Actors | Every user; platform admins for reviews (M24.02, Part 2b) |
| Depends on | M22.01 SMS (Part 2b), M26.04 consent (Part 2b) |
| Tables | System tables only: `users`, `user_devices`, `personal_access_tokens`, `otp_requests`, `consents`, `deletion_requests`, `account_security_requests` (new, see additions). No shared table and no entity type. |
| Connectivity | Every M01 action needs internet (PLAN offline rule), except unlocking the app with the PIN. |
| Switch off | Never (always on, §2.2) |

**Settings used by M01** (all [PROPOSED], approval OI-32)

| `platform_settings` key | Value | Used by |
|---|---|---|
| `otp.length` | 6 digits | M01.01, M01.02, M01.05, M01.06 |
| `otp.ttl_seconds` | 300 | same |
| `otp.max_verify_attempts` | 5 per code | same |
| `otp.resend_after_seconds` | 60 | same |
| `otp.max_per_mobile_hour` / `otp.max_per_mobile_day` | 3 / 5 | same |
| `otp.max_per_ip_hour` / `otp.max_per_device_day` | 20 / 10 | same |
| `otp.daily_sms_cap` | Set by the product owner; shipped as 1,000 [ASSUMPTION — OI-27] | same |
| `auth.verification_token_minutes` | 15 | same |
| `auth.password_min_length` / `auth.password_max_length` | 8 / 64 | M01.01, M01.02 |
| `auth.lock_after_failures` | 5 consecutive failures → 15-minute lock | M01.02 |
| `auth.hard_lock_after_failures_24h` | 10 failures in 24 hours → status `locked` until OTP recovery | M01.02 |
| `auth.token_idle_days` | 60, sliding | M01.02 |
| `auth.web_session_idle_hours` | 12; 30 days with "remember this browser" | M01.02 |
| `auth.pin_length` | 4–6 digits | M01.01, M01.02 |
| `auth.pin_wait_after` / `auth.pin_password_after` | 5 wrong PINs → 60-second wait; 10 → password needed | M01.02, M25.06 |
| `auth.app_lock_after_minutes` | 5 minutes in background | M01.02 |
| `auth.dormant_after_days` | 180 | M01.06 |
| `auth.mobile_change_hold_hours` | 72 | M01.06 |
| `auth.recovery_approval_valid_days` | 7 | M01.06 |
| `account.deletion_grace_days` | 30 | M01.05 |

The dormant limit is 180 days because operators may give an unused number to someone else after about 12 months (AUD C-02 [UNVERIFIED]). Accounts must be protected well before that.

### M01.01 · Mobile + OTP registration

**M01.01 · Mobile + OTP registration · MS1 · Core · M01 (`core.account`) · depends on M22.01, M26.04, M25.07 · tables `users`, `user_devices`, `personal_access_tokens`, `otp_requests`, `consents` · no entity type**

**1. Description and user story**

A new user creates an account with a Bangladeshi mobile number proved by a one-time code (OTP), gives consent, and sets a password and an app PIN.

As a farmer, I want to sign up with my mobile number so that I can keep my farm accounts on my phone. Example (sample): রহিম উদ্দিন, a farmer in `<pilot upazila>`, installs the app, enters ০১৭১১০০০০০১, types the code from the SMS, accepts the terms and privacy policy, and sets a password and the PIN ২৫৮০.

**2. Input fields**

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `mobile` | মোবাইল নম্বর / Mobile number | string | Y | BR-TXT-04 after Bangla-digit conversion | — | Platform, among accounts holding a number (`mobile_hash`) | Columns `users.mobile_enc`, `mobile_hash`, `mobile_last4` | N |
| `code` | কোড / Code | string | Y | Exactly 6 digits after digit conversion | — | — | `otp_requests.code_hash` (HMAC only) | N |
| `name` | আপনার নাম / Your name | string | Y | BR-TXT-06 (2–100 characters) | — | — | `users.name` | N |
| `password` | পাসওয়ার্ড / Password | string | Y | BR-M01.01-08 | — | — | `users.password_hash` (Argon2id) | N |
| `password_confirm` | আবার পাসওয়ার্ড / Repeat password | string | Y | Equals `password` | — | — | Not stored | N |
| `pin`, `pin_confirm` | PIN / PIN | string | Y (app only) | BR-M01.01-09; both equal | — | Per device | Device only: salted PBKDF2-SHA256 hash in encrypted local storage; never sent to the server [PROPOSED] | N |
| `locale` | ভাষা / Language | enum `bn`, `en` | Y | `bn` or `en` only [PROPOSED] | Choice on PG-A02, else `bn` | — | `users.locale` | N |
| `is_minor` | আপনার বয়স কি ১৮ বছরের কম? / Are you under 18? | bool | Y | JSON `true` or `false` only [PROPOSED] | false | — | `users.is_minor` | N |
| `guardian` | অভিভাবকের তথ্য / Guardian details | object | If `is_minor` | As M26.04 (Part 2b) | — | — | `consents.guardian_*` columns | N |
| `consents[]` | সম্মতি / Consent | array | Y | Terms and privacy granted, for the current published versions (M26.04) | — | — | `consents` rows | N |
| `device` | — (sent by the app) | object | Y | `device_uuid` UUID; `platform` `android` or `web`; `model`, `os_version` ≤ 60 characters; `app_build` integer; `push_token` optional | — | (user, `device_uuid`) | `user_devices` | N |

**3. Workflow and functional requirements**

App (PG-A01 → A02 → A03 → A04 → A05 → A06 → A70 or A10):

1. PG-A01 checks the app build (M25.07). On the first launch, PG-A02 asks the language.
2. PG-A03: the user types the number and taps "পরের ধাপ". The app normalizes and validates it. Without internet it shows MSG-M01.01-11 and stops.
3. The app calls `POST /auth/otp` with purpose `register`. The server sends the SMS (NTF-01) unless a limit in BR-M01.01-04 applies.
4. PG-A04: the user types the code. Android SMS auto-read may fill it when the SMS carries the app hash [PROPOSED, OI-46]. The app calls `POST /auth/otp/verify` and receives a verification token and `account_exists`.
5. If an account exists: status `active` or `locked` → PG-A07 with the number filled in; `dormant` → the M01.06 path; a pending deletion → PG-A07 with the cancel-deletion banner (M01.05).
6. If no account exists: PG-A05 consent (M26.04), then PG-A06 name, password and PIN.
7. The app calls `POST /auth/register`. The server creates the account and returns a device token.
8. The app stores the token and the PIN hash in encrypted storage. If invites are pending for this number it opens PG-A70 (M02.02); otherwise PG-A10 business type.

Web (PG-W01): steps 2–7 without PIN and device code. The web session is a cookie (§3.0.1). After sign-up, present a pending staff invitation when applicable. Otherwise open PG-W02 at the business-type step, followed by business details and the automatic and optional module choices (M02.01, M31.02).

Offline: not available.

FR-M01.01-01. The system shall send an OTP only after the number passes BR-TXT-04 and the limits in BR-M01.01-04.

FR-M01.01-02. The system shall give the same response to an OTP request whether or not an account exists for the number.

FR-M01.01-03. The system shall accept a code once, before it expires, and within 5 attempts; a resend shall invalidate the earlier code.

FR-M01.01-04. The system shall issue a verification token bound to the number hash, purpose and device UUID, valid 15 minutes and usable once.

FR-M01.01-05. On register, the system shall in one transaction create the user (status `active`, `mobile_verified_at` = now), the consent rows, the device with a new device code and the device token. If any step fails, nothing is saved.

FR-M01.01-06. The system shall refuse registration unless terms and privacy consent are granted for the current published policy versions.

FR-M01.01-07. The app shall never send the PIN to the server.

FR-M01.01-08. The system shall require an `Idempotency-Key` header on register and return the first response for a repeated key (FR-ID-04).

**4. Business rules**

BR-M01.01-01. The OTP is 6 digits from a cryptographic random generator. Only an HMAC-SHA256 of the code, keyed with a server secret and the request ID, is stored.

BR-M01.01-02. A code lives 300 seconds. 5 wrong tries end it. "আবার পাঠান" is enabled 60 seconds after the last send.

BR-M01.01-03. The device code has 4 characters from the Crockford Base32 alphabet (0–9 and A–Z without I, L, O, U), chosen at random and unique on the platform; a collision is retried. There are 32⁴ = 1,048,576 codes. When half are used, an admin alert fires and new devices get 5 characters [PROPOSED, OI-15].

BR-M01.01-04. Send limits: per number 3 an hour and 5 a day; per IP address 20 an hour; per device 10 a day; plus the platform daily cap. Worked example: a number receives codes at 10:00, 10:12 and 10:30. A request at 10:40 is refused with `Retry-After: 1200` (20 minutes, until 11:00). At 11:01 a code can be sent again.

BR-M01.01-05. Daily cap: at 80% of `otp.daily_sms_cap` admins get an alert (NTF-08). At 100% every OTP request returns `RATE_LIMITED` with MSG-M01.01-05 until 00:00 Asia/Dhaka [ASSUMPTION — OI-27].

BR-M01.01-06. The verify response reveals `account_exists` only after the code is proved, so the number owner alone learns it.

BR-M01.01-07. A user who answers "under 18" must give guardian details and guardian consent (M26.04). The age of 18 is [UNVERIFIED; ASSUMPTION — OI-28].

BR-M01.01-08. Password: 8–64 characters, any letters, digits or symbols; it must not equal the mobile number digits, must not be one character repeated, and must not be in a list of the 10,000 most common passwords [PROPOSED, OI-32]. Example: `01711000001` and `aaaaaaaa` are refused; `dhan2026bd` is accepted.

BR-M01.01-09. PIN: 4–6 digits after digit conversion; not one digit repeated (১১১১); not a straight run up or down (১২৩৪, ৯৮৭৬); not the last 4 digits of the user's mobile number. Example: for ০১৭১১০০০০০১ the PIN ০০০১ is refused; ২৫৮০ is accepted.

**5. Ledger and stock effect:** None.

**6. Status flow:** An OTP has no status column; its state is derived: `issued` → `consumed` (verified) · `expired` (lifetime passed) · `exhausted` (5 failures) · `superseded` (a resend). A new user starts as `active`; the user status table is in M01.02.

**7. Permissions:** None. Public endpoints, protected by the rate limits in BR-M01.01-04.

**8. Messages**

| ID | Key | Bangla | English |
|---|---|---|---|
| MSG-M01.01-01 | `core.account.otp.sent` | {mobile} নম্বরে ৬ অঙ্কের কোড পাঠানো হয়েছে | A 6-digit code was sent to {mobile} |
| MSG-M01.01-02 | `core.account.otp.invalid` | কোড মেলেনি। আর {n} বার চেষ্টা করতে পারবেন। | The code did not match. {n} tries left. |
| MSG-M01.01-03 | `core.account.otp.expired` | কোডের মেয়াদ শেষ। নতুন কোড নিন। | The code has expired. Request a new one. |
| MSG-M01.01-04 | `core.account.otp.too_many` | অনেকবার চেষ্টা হয়েছে। {minutes} মিনিট পরে আবার চেষ্টা করুন। | Too many attempts. Try again in {minutes} minutes. |
| MSG-M01.01-05 | `core.account.otp.daily_cap` | এখন কোড পাঠানো যাচ্ছে না। কিছুক্ষণ পরে চেষ্টা করুন। | Codes cannot be sent right now. Please try later. |
| MSG-M01.01-06 | `core.account.registration.done` | অ্যাকাউন্ট তৈরি হয়েছে | Your account has been created |
| MSG-M01.01-07 | `core.account.registration.exists` | এই নম্বরে আগেই অ্যাকাউন্ট আছে। লগইন করুন। | An account already exists for this number. Please log in. |
| MSG-M01.01-08 | `core.account.password.weak` | পাসওয়ার্ড অন্তত ৮ অক্ষরের হবে, আর সহজে আন্দাজ করা যায় এমন হবে না | The password needs at least 8 characters and must not be easy to guess |
| MSG-M01.01-09 | `core.account.pin.weak` | PIN ৪ থেকে ৬ অঙ্কের হবে; ১১১১ বা ১২৩৪-এর মতো সহজ PIN চলবে না | The PIN must have 4 to 6 digits; simple PINs like 1111 or 1234 are not allowed |
| MSG-M01.01-10 | `core.account.pin.mismatch` | দুটি PIN মেলেনি | The two PINs do not match |
| MSG-M01.01-11 | `core.common.internet_required` | এই কাজের জন্য internet লাগবে | Internet is needed for this |
| MSG-M01.01-12 | `core.account.consent.required` | চালিয়ে যেতে শর্ত ও গোপনীয়তা নীতিতে সম্মতি দিন | Accept the terms and privacy policy to continue |

**9. Edge cases**

| Category | Case | Expected behaviour |
|---|---|---|
| Empty data | No number, or an empty code | Button stays disabled; the server answers `core.validation.required` if called |
| Duplicates | Double tap on "পরের ধাপ" | The button is disabled until the answer; a second request inside 60 s returns the same `otp_request_id` and sends no SMS |
| Duplicates | Register sent twice (slow network) | Same `Idempotency-Key` → the first response is replayed; one user only |
| Deleting a referenced record | — | N/A: nothing refers to an account that does not yet exist |
| Cancellation | The user leaves after the code | Nothing is stored except the OTP row; the verification token expires after 15 minutes |
| Concurrency | Two phones verify the same number and both register within one second | The unique `mobile_hash` index allows one; the other gets `VALIDATION_FAILED` with MSG-M01.01-07 |
| 7 days offline | — | N/A: registration needs internet; the app says so (MSG-M01.01-11) |
| Module disabled | — | N/A: `core.account` is always on |
| Permission removed | — | N/A: public flow |
| Closed period | — | N/A: no dated money record |
| Mixed digits | "০১৭১১-000 ০০১" | Normalized to `+8801711000001`; code "৪৮২৯১৫" equals "482915" |
| Very large values | 101-character name; 65-character password; 14-digit number | `core.validation.max_length` or `core.validation.mobile_invalid`; nothing sent |

**10. API**

```
POST /auth/otp                                   public, rate-limited
→ { "mobile": "০১৭১১০০০০০১", "purpose": "register", "device_uuid": "0193f0aa-…-0777" }
← 202 { "otp_request_id": "0193f1d0-…-0001", "mobile_masked": "•••••••0001", "expires_in_s": 300, "resend_after_s": 60 }
Errors: VALIDATION_FAILED (mobile), RATE_LIMITED (Retry-After header)

POST /auth/otp/verify                            public
→ { "otp_request_id": "0193f1d0-…-0001", "code": "৪৮২৯১৫" }
← 200 { "verification_token": "vt_9f2c…", "expires_in_s": 900, "account_exists": false, "account_status": null }
Errors: VALIDATION_FAILED (fields.code rule = otp_invalid | otp_expired | otp_exhausted, params.attempts_left)

POST /auth/register                              public; header Idempotency-Key
→ { "verification_token": "vt_9f2c…", "name": "রহিম উদ্দিন", "password": "dhan2026bd", "locale": "bn",
    "is_minor": false, "guardian": null,
    "consents": [ { "consent_type": "terms", "policy_document_id": "0193…-t1", "granted": true },
                  { "consent_type": "privacy", "policy_document_id": "0193…-p1", "granted": true } ],
    "device": { "device_uuid": "0193f0aa-…-0777", "platform": "android", "model": "sample-model",
                "os_version": "Android 13", "app_build": 120, "push_token": "fcm…" } }
← 201 { "user": { "id": "0193f1d2-…-00a1", "name": "রহিম উদ্দিন", "mobile_masked": "•••••••0001", "locale": "bn", "status": "active" },
        "device": { "id": "0193f1d2-…-00d1", "device_code": "K7Q2" },
        "token": "1|Xk…", "token_idle_days": 60, "pending_invites": 0, "next": "business_type" }
Errors: VALIDATION_FAILED, RATE_LIMITED, APP_VERSION_UNSUPPORTED
```

**11. Audit events:** `core.account.otp.sent` (masked number, purpose), `core.account.otp.failed`, `core.account.otp.limited`, `core.account.user.registered`, `core.account.device.registered`, `core.security.consent.granted` (written by M26.04).

**12. AI:** No. AI never creates accounts.

**13. Acceptance criteria**

AC-M01.01-01. Given no account exists for 01711000001, when the user enters "০১৭১১০০০০০১", types the received code, sets name "রহিম উদ্দিন", password "dhan2026bd" and PIN ২৫৮০, and accepts terms and privacy, then one user exists with status `active` and `mobile_last4` "0001", one device with a 4-character code, two consent rows, and the app opens PG-A10.

AC-M01.01-02 (negative). Given a code was sent at 10:00:00, when the correct code is entered at 10:05:01, then the server returns `VALIDATION_FAILED` with rule `otp_expired` and MSG-M01.01-03, and no user is created.

AC-M01.01-03 (negative). Given codes were sent to a number at 10:00, 10:12 and 10:30, when a fourth is requested at 10:40, then the server returns `RATE_LIMITED` with `Retry-After: 1200` and no SMS is sent.

AC-M01.01-04 (concurrency). Given two phones have each verified a code for 01711000002, when both call register within one second, then exactly one user exists and the other phone shows MSG-M01.01-07.

AC-M01.01-05 (offline). Given the phone has no internet, when the user taps "পরের ধাপ" on PG-A03, then the app shows MSG-M01.01-11 and sends no request.

---

### M01.02 · Login (password/PIN) and account recovery

**M01.02 · Login and account recovery · MS1 · Core · M01 (`core.account`) · depends on M01.01, M22.01, M25.06 (PIN lock, Part 3) · tables `users`, `user_devices`, `personal_access_tokens`, `otp_requests` · no entity type**

**1. Description and user story**

A user signs in with mobile number and password on a new phone or on the web, unlocks the app with a PIN on a phone already signed in, and gets access back with an OTP when the password is forgotten. Password for sign-in and PIN for unlock is the design recommended in OI-12 [ASSUMPTION — OI-12].

As a farmer who bought a new phone, I want to sign in with my number and password so that my farm data comes to the new phone. Example: রহিম signs in on a new phone, sets the PIN ২৫৮০ for that phone, and the app downloads "রহিম খামার".

**2. Input fields**

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `mobile` | মোবাইল নম্বর / Mobile number | string | Y | BR-TXT-04 | Last number used on this device | — | Lookup by `users.mobile_hash` | N |
| `password` | পাসওয়ার্ড / Password | string | Y | 1–64 characters (rules apply only when setting one) | — | — | Compared with `users.password_hash` | N |
| `remember_browser` | এই ব্রাউজার মনে রাখুন / Remember this browser | bool | N (web only) | JSON `true` or `false` only [PROPOSED] | false | — | Session lifetime | N |
| `new_password`, `new_password_confirm` | নতুন পাসওয়ার্ড / New password | string | Y (reset, change) | BR-M01.01-08; both equal; must differ from the current one | — | — | `users.password_hash` | N |
| `current_password` | বর্তমান পাসওয়ার্ড / Current password | string | Y (change) | Must match | — | — | — | N |
| `pin` | PIN | string | Y (unlock) | 4–6 digits | — | Per device | Checked on the device only | Y (unlock works offline) |
| `verification_token` | — (from OTP verify) | string | Y (reset, dormant sign-in) | Valid, unused, purpose `recover` or `dormant_unlock` | — | — | — | N |
| `device` | — | object | Y (app) | As M01.01 | — | (user, `device_uuid`) | `user_devices` | N |

**3. Workflow and functional requirements**

Sign in on a new phone (PG-A07):

1. The user enters number and password; the app calls `POST /auth/login` with the device block.
2. Success: the server registers the device if new (new device code), issues a device token and returns the user's businesses and pending invites.
3. If this phone has no PIN for this user, the app asks for one (the PIN part of PG-A06).
4. The app opens the last used business, or PG-A14 if there are several, and starts the first full download (M25.01).
5. Wrong password: `INVALID_CREDENTIALS` and the counters in BR-M01.02-02. Locked: `ACCOUNT_LOCKED` with the unlock time. Dormant: `ACCOUNT_DORMANT` with `next = "otp"`; the app requests an OTP with purpose `dormant_unlock`, verifies it, and repeats the login with the verification token (M01.06).

Unlock on a known phone (PG-A08):

1. The app shows PG-A08 at start and after 5 minutes in the background.
2. The PIN is checked on the phone. After 5 wrong PINs the pad waits 60 seconds; after 10, the app needs the password, which needs internet (link "পাসওয়ার্ড দিয়ে খুলুন").

Forgotten password (PG-A09):

1. Number → OTP with purpose `recover` → verify.
2. Status `active` or `locked`: new password → `POST /auth/password/reset`. The server sets the new hash, clears the counters, sets status `active`, signs in this device, marks the tokens of all other devices expired, and sends the security SMS (NTF-03).
3. Status `dormant`: an OTP alone is not enough; the M01.06 review path applies.

Change password (PG-A60): current and new password → `PUT /me/password`. Other devices' tokens expire; this device stays signed in; NTF-03 is sent.

Log out (আরও → লগআউট): if any business on the phone has unsent entries, a dialog shows the count with "আগে পাঠান" and "মুছে লগআউট করুন". The app then calls `POST /auth/logout` and deletes all local business data and the PIN hash [PROPOSED].

Web (PG-W01): number and password; a session cookie, idle limit 12 hours, or 30 days with "remember this browser". No PIN on the web.

FR-M01.02-01. The system shall sign in a user only with the correct password for an account in status `active`, or `dormant` with a valid `dormant_unlock` verification token.

FR-M01.02-02. The system shall answer a wrong number or a wrong password with the same error and message.

FR-M01.02-03. The system shall bind every app token to one `user_devices` row and reject it from any other device ID (`UNAUTHENTICATED`).

FR-M01.02-04. The system shall expire an app token after 60 days without use and return `TOKEN_EXPIRED`; the app shall keep unsent entries and push them after the user signs in again.

FR-M01.02-05. After a password reset or change, the system shall expire the tokens of every other device of the user, without the wipe instruction that `DEVICE_REVOKED` carries.

FR-M01.02-06. The app shall check the PIN on the phone and apply the waits in BR-M01.02-05 without contacting the server.

FR-M01.02-07. The system shall update `users.last_active_at` at most once an hour per user on any authenticated request or sync.

FR-M01.02-08. On log out, the app shall delete all local business data and the PIN hash after warning about unsent entries.

**4. Business rules**

BR-M01.02-01. The failure message never says which of number or password was wrong.

BR-M01.02-02. Lock counters. Worked example: 5 wrong passwords between 09:00 and 09:04 → locked until 09:19 (`locked_until`). A correct login at 09:20 resets the consecutive count, but the 24-hour count stays at 5. Five more failures before 09:00 the next day → status `locked`; only OTP recovery (PG-A09) unlocks.

BR-M01.02-03. Token idle limit: last use on 1 October 2026 → the token is valid through 30 November 2026. Entries made offline do not extend it, because the server does not see them. On 1 December the app gets `TOKEN_EXPIRED`, asks for the password, and then pushes the unsent entries.

BR-M01.02-04. A reset never deletes data on other phones. Their unsent entries stay and are pushed after sign-in.

BR-M01.02-05. PIN attempts on the phone: wrong PIN 1–4 → message with tries left; 5th → 60-second wait; 10th → password required. A correct PIN resets the count.

BR-M01.02-06. A locked account can still receive an OTP for `recover`.

**5. Ledger and stock effect:** None.

**6. Status flow** (`users.status`; this is the master table for M01)

| From | To | Who | Condition | Side effects |
|---|---|---|---|---|
| (new) | `active` | User | Registration (M01.01) | Device and token created |
| `active` | `locked` | System | 10 failed logins in 24 hours | Login refused; existing tokens keep working until they expire |
| `active` | `locked` | Admin (M24.02) | Abuse or user request | All tokens revoked (`DEVICE_REVOKED`) |
| `locked` | `active` | User | OTP recovery with a new password | Counters cleared; NTF-03 |
| `locked` | `active` | Admin (M24.02) | Admin unlock | Audit with reason |
| `active` | `dormant` | System (nightly job 02:00 Asia/Dhaka) | `last_active_at` older than 180 days | None; data kept |
| `dormant` | `active` | User | Password + OTP, or an approved recovery request (M01.06) | NTF-03 |
| `active`, `locked`, `dormant` | `deleted` | System | Deletion grace period ended (M01.05) | Anonymized |

Any other change returns `INVALID_TRANSITION`.

**7. Permissions:** None for the user (own account). Admin lock and unlock use `admin.user.update` (M24.02, Part 2b).

**8. Messages**

| ID | Key | Bangla | English |
|---|---|---|---|
| MSG-M01.02-01 | `core.account.login.failed` | মোবাইল নম্বর বা পাসওয়ার্ড ঠিক নেই | The mobile number or password is not correct |
| MSG-M01.02-02 | `core.account.login.locked_for` | অনেকবার ভুল হয়েছে। {minutes} মিনিট পরে চেষ্টা করুন। | Too many wrong tries. Try again in {minutes} minutes. |
| MSG-M01.02-03 | `core.account.login.locked` | অ্যাকাউন্ট বন্ধ আছে। "পাসওয়ার্ড ভুলে গেছি" দিয়ে খুলুন। | The account is locked. Use "Forgot password" to open it. |
| MSG-M01.02-04 | `core.account.login.dormant` | অনেকদিন ব্যবহার হয়নি। নিরাপত্তার জন্য আপনার নম্বরে একটি কোড পাঠানো হচ্ছে। | This account has not been used for a long time. For safety, a code is being sent to your number. |
| MSG-M01.02-05 | `core.account.login.welcome` | স্বাগতম, {name} | Welcome, {name} |
| MSG-M01.02-06 | `core.account.password.reset_done` | নতুন পাসওয়ার্ড সেট হয়েছে। অন্য ফোনে আবার লগইন করতে হবে। | Your new password is set. Other phones must log in again. |
| MSG-M01.02-07 | `core.account.password.changed` | পাসওয়ার্ড বদলানো হয়েছে | Your password has been changed |
| MSG-M01.02-08 | `core.account.password.current_wrong` | বর্তমান পাসওয়ার্ড ঠিক নেই | The current password is not correct |
| MSG-M01.02-09 | `core.account.password.same_as_old` | নতুন পাসওয়ার্ড আগেরটার মতো হতে পারবে না | The new password must differ from the old one |
| MSG-M01.02-10 | `core.account.pin.wrong` | PIN ঠিক নেই। আর {n} বার চেষ্টা করতে পারবেন। | Wrong PIN. {n} tries left. |
| MSG-M01.02-11 | `core.account.pin.wait` | {seconds} সেকেন্ড পরে আবার চেষ্টা করুন | Try again in {seconds} seconds |
| MSG-M01.02-12 | `core.account.pin.password_needed` | অনেকবার ভুল PIN। পাসওয়ার্ড দিয়ে খুলুন (internet লাগবে)। | Too many wrong PINs. Open with your password (internet needed). |
| MSG-M01.02-13 | `core.account.session.expired` | নিরাপত্তার জন্য আবার পাসওয়ার্ড দিন। না-পাঠানো এন্ট্রি হারাবে না। | For safety, enter your password again. Unsent entries are kept. |
| MSG-M01.02-14 | `core.account.logout.unsent` | {n}টি এন্ট্রি এখনো পাঠানো হয়নি। লগআউট করলে মুছে যাবে। | {n} entries are not sent yet. Logging out will delete them. |

**9. Edge cases**

| Category | Case | Expected behaviour |
|---|---|---|
| Empty data | Empty password | Button disabled; server `core.validation.required` |
| Duplicates | Login tapped twice | Second request uses the same device UUID; the server returns a new token and deletes the first token for that device, so only one is valid |
| Duplicates | Reset submitted twice | The verification token is single use; the second call gets `VALIDATION_FAILED` with rule `token_used`, and the app shows the first result |
| Deleting a referenced record | User deleted (M01.05) while a phone is offline | At next contact the phone gets `DEVICE_REVOKED` and wipes |
| Cancellation | The user cancels recovery after the OTP | Nothing changes; the token expires in 15 minutes |
| Concurrency | Password reset on phone A while phone B is syncing | B's next request gets `TOKEN_EXPIRED`; B's unsent ops stay queued and are pushed after sign-in |
| 7 days offline | A farmer works 7 days offline | PIN unlock works offline; the token (60-day idle limit) is still valid when the phone reconnects |
| 7 days offline | PIN forgotten while offline | After 10 wrong PINs the app needs the password, which needs internet; entries already saved stay on the phone |
| Module disabled | — | N/A: always on |
| Permission removed | Staff removed from a business while signed in | Sign-in still works; that business disappears (§2.5) |
| Closed period | — | N/A |
| Mixed digits | Number "+৮৮০১৭১১০০০০০১" | Normalized; login works |
| Very large values | 10 MB string in the password field | Request body limit (1 MB) → HTTP 413 with `VALIDATION_FAILED`; nothing hashed |

**10. API**

```
POST /auth/login                                 public, rate-limited (10/min per IP)
→ { "mobile": "01711000001", "password": "dhan2026bd", "verification_token": null,
    "device": { "device_uuid": "0193f0bb-…-0888", "platform": "android", "model": "sample-model", "os_version": "Android 12", "app_build": 120 } }
← 200 { "user": { "id": "0193f1d2-…-00a1", "name": "রহিম উদ্দিন", "locale": "bn", "status": "active" },
        "device": { "id": "0193f2aa-…-00d2", "device_code": "M3XR" }, "token": "2|Pq…", "token_idle_days": 60,
        "businesses": [ { "id": "0193e000-…-f001", "name": "রহিম খামার", "role_key": "owner" } ], "pending_invites": 0 }
Errors: INVALID_CREDENTIALS, ACCOUNT_LOCKED (meta.locked_until), ACCOUNT_DORMANT (error.next = "otp" | "review"), RATE_LIMITED

POST /auth/logout                                token
← 204
Errors: UNAUTHENTICATED

POST /auth/password/reset                        public; header Idempotency-Key
→ { "verification_token": "vt_77ab…", "new_password": "notun-dhan-27", "device": { … } }
← 200 { "user": { … }, "device": { … }, "token": "3|Lm…" }
Errors: VALIDATION_FAILED, ACCOUNT_DORMANT (next = "review")

PUT /me/password                                 token
→ { "current_password": "dhan2026bd", "new_password": "notun-dhan-27" }
← 200 { "password_changed_at": "2026-12-09T10:15:00+06:00", "other_devices_signed_out": 1 }
Errors: VALIDATION_FAILED (current_password, new_password)
```

**11. Audit events:** `core.account.user.logged_in`, `core.account.user.login_failed`, `core.account.user.locked`, `core.account.user.unlocked`, `core.account.user.password_reset`, `core.account.user.password_changed`, `core.account.user.logged_out`, `core.account.device.registered`.

**12. AI:** No.

**13. Acceptance criteria**

AC-M01.02-01. Given রহিম's account is active with password "dhan2026bd", when he signs in on a new phone, then a new `user_devices` row with a new device code exists, a token is returned, PG-A06 asks for a PIN, and the download of "রহিম খামার" starts.

AC-M01.02-02 (negative). Given 4 wrong passwords at 09:00–09:03, when a 5th wrong password is sent at 09:04, then the server returns `ACCOUNT_LOCKED` with `locked_until` 09:19 and MSG-M01.02-02 shows "১৫ মিনিট"; a correct password at 09:10 is also refused.

AC-M01.02-03 (concurrency). Given রহিম is signed in on phones A and B and B holds 3 unsent entries, when he resets the password on A, then B's next sync returns `TOKEN_EXPIRED`, B shows MSG-M01.02-13, and after B signs in with the new password the 3 entries are applied.

AC-M01.02-04 (offline). Given the phone has been offline for 7 days, when রহিম enters PIN ২৫৮০, then the app opens without contacting the server; after 10 wrong PINs it shows MSG-M01.02-12.

---

### M01.03 · Profile and address

**M01.03 · Profile and address · MS1 · Core · M01 (`core.account`) · depends on M03.06 (location picker), M34 attachments service · tables `users`, `attachments` (owner type `user`) · no entity type**

**1. Description and user story**

A user keeps a name, language, photo and home address. The address uses the location tree down to village (M03) plus a free text line.

As a farmer, I want my name and village in my profile so that my staff and my memos show the right details. Example: রহিম sets his address to `<sample village>`, `<pilot upazila>`, and "উত্তর পাড়া, মসজিদের পাশে".

**2. Input fields**

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `name` | নাম / Name | string | Y | BR-TXT-06 | From registration | — | `users.name` | N |
| `locale` | ভাষা / Language | enum `bn`, `en` | Y | `bn` or `en` only [PROPOSED] | Current | — | `users.locale` | N (the app's display language changes at once on the phone) |
| `location_id` | এলাকা / Area | uuid | N | An `active` or the user's own `proposed` location (M03.07) of any level | — | — | `users.location_id` | N |
| `address_line` | বাড়ির ঠিকানা / House address | string | N | ≤ 250 characters after BR-TXT-01 | — | — | `users.address_line` | N |
| `photo_attachment_id` | ছবি / Photo | uuid | N | An uploaded attachment owned by this user; JPEG, PNG or WebP | — | — | `users.photo_attachment_id` (addition) | N |
| `mobile` | মোবাইল / Mobile | — | — | Read-only, shown masked; changed only through M01.06 | — | — | — | — |

**3. Workflow and functional requirements**

1. PG-A59 loads `GET /me`. Without internet it shows the cached profile read-only with "Internet লাগবে" on the save button.
2. The user edits fields; the location picker is PG-A12.
3. Photo: the app resizes it (§3.0.16), calls `POST /me/attachments` for an upload URL, uploads, then sends the attachment ID with the profile.
4. Save calls `PATCH /me`. The server validates, saves and returns the profile.

Web: same in the user menu.

FR-M01.03-01. The system shall let a user read and change only their own profile.

FR-M01.03-02. The system shall store the lowest location level the user picks; higher levels come from the location path.

FR-M01.03-03. The system shall use `users.locale` for messages, SMS and push texts sent to that user.

FR-M01.03-04. When the photo changes, the system shall soft-delete the previous photo attachment and remove its file after 30 days [PROPOSED].

**4. Business rules**

BR-M01.03-01. Changing the profile name changes how the user appears in staff lists and the audit log. It never changes party names stored by businesses (a party is the business's own record, M10).

BR-M01.03-02. Profile edits are last-write-wins, because only the owner of the account edits them; each change is audited with old and new values [PROPOSED].

**5. Ledger and stock effect:** None.

**6. Status flow:** No status.

**7. Permissions:** None (own profile only).

**8. Messages**

| ID | Key | Bangla | English |
|---|---|---|---|
| MSG-M01.03-01 | `core.account.profile.saved` | প্রোফাইল সংরক্ষিত হয়েছে | Profile saved |
| MSG-M01.03-02 | `core.account.profile.photo_too_large` | ছবিটি ১০ MB-এর বেশি। ছোট ছবি দিন। | The photo is larger than 10 MB. Choose a smaller one. |

**9. Edge cases**

| Category | Case | Expected behaviour |
|---|---|---|
| Empty data | Name cleared | `core.validation.required` |
| Duplicates | Save tapped twice | Second identical PATCH changes nothing; one audit event only when values changed |
| Deleting a referenced record | The chosen village is later merged (M03.09) | The profile keeps the old ID; display follows `replaced_by_id` to the new name |
| Cancellation | Back without saving | Nothing changes; an uploaded but unused photo is removed by a nightly cleanup after 24 hours |
| Concurrency | Edits from phone and web at the same time | Last write wins; both are audited |
| 7 days offline | — | N/A: profile editing is online only; the cached profile is shown |
| Module disabled | — | N/A |
| Permission removed | — | N/A |
| Closed period | — | N/A |
| Mixed digits | Address "বাড়ি নং ১২/B" | Stored as typed after BR-TXT-01; digits in free text are not converted |
| Very large values | 251-character address | `core.validation.max_length` |

**10. API**

```
GET /me                                          token
← 200 { "id": "0193f1d2-…-00a1", "name": "রহিম উদ্দিন", "mobile_masked": "•••••••0001", "locale": "bn",
        "location": { "id": "0193…-v001", "label_bn": "<sample village>, <union>, <pilot upazila>, <district>" },
        "address_line": "উত্তর পাড়া, মসজিদের পাশে", "photo_url": "https://…signed…", "status": "active" }

PATCH /me                                        token
→ { "name": "রহিম উদ্দিন মিয়া", "location_id": "0193…-v001", "address_line": "উত্তর পাড়া" }
← 200 { …same shape as GET /me… }
Errors: VALIDATION_FAILED

POST /me/attachments                             token
→ { "mime": "image/jpeg", "size_bytes": 182400, "sha256": "9b1e…" }
← 201 { "attachment_id": "0193…-at01", "upload_url": "https://…", "expires_in_s": 600 }
Errors: VALIDATION_FAILED (mime, size)
```

**11. Audit events:** `core.account.profile.updated` (changed fields with old and new values), `core.account.profile.photo_changed`.

**12. AI:** No.

**13. Acceptance criteria**

AC-M01.03-01. Given রহিম's profile has no address, when he picks `<sample village>` and saves, then `users.location_id` is that village and GET /me returns the full path label.

AC-M01.03-02 (negative). Given the profile form, when the name is "র" (1 character), then the server returns `VALIDATION_FAILED` for `name` with `core.validation.min` and nothing is saved.

AC-M01.03-03. Given the locale is `bn`, when the user switches to `en`, then the next server message and the next SMS to this user are in English.

---

### M01.04 · Multi-role and role switch

**M01.04 · Multi-role and role switch · MS1 · Core · M01 (`core.account`) · depends on M02.01, M02.03, M31.05 (menu) · tables `memberships`, `roles`, `businesses`; ledger read for the combined summary · no entity type**

**1. Description and user story**

One user can hold a role in several businesses (owner of one, staff in another) and switch between them. In R1 a "role" comes from a membership: switching role means switching business. Buyer, shop, driver and agent roles arrive with their releases [ASSUMPTION — OI-11]. A read-only combined summary shows all the user's businesses together (Plan rule 2).

As a farmer who also helps his brother's farm, I want to switch between my farm and my brother's farm so that each set of books stays separate. Example: রহিম is Owner of "রহিম খামার" and Data entry in "করিম এগ্রো" (sample). He switches from the app bar.

**2. Input fields**

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `business_id` (selection) | ব্যবসা / Business | uuid | Y | An active membership of the user | Last used on this device | — | Device setting only | Y |

**3. Workflow and functional requirements**

1. The app bar shows the current business name with ▾. Tapping opens PG-A14.
2. PG-A14 lists the businesses from `GET /me/businesses` (cached for offline use): name, business type, the user's role, and a dot if that business has unsent entries.
3. Tapping a business switches the local database partition, the menu (M31.05) and the sync queue view to it. No server call is needed.
4. "সব ব্যবসা মিলিয়ে" opens the combined summary from `GET /me/businesses/summary` (online; offline shows the last copy with its time).
5. "নতুন ব্যবসা" starts M02.01.

Web: PG-W02 after login and the switcher in the top bar. The selected business is part of every URL.

FR-M01.04-01. The system shall return, for the signed-in user, every business with an active membership, with the role key and labels.

FR-M01.04-02. The app shall keep each business's local data separate and show only the selected business's data on every screen except the combined summary.

FR-M01.04-03. The app shall keep pushing unsent entries of every business in the background, whichever business is selected.

FR-M01.04-04. The combined summary shall be read-only: it shall offer no create, edit or reverse action.

FR-M01.04-05. The combined summary shall include figures only for businesses where the user has `core.report.summary.view`; other businesses are listed with "—". Its total row "নিজের ব্যবসা মিলিয়ে" shall add only the businesses whose `owner_user_id` is the user; a business the user does not own keeps its own row (with figures when the user holds `core.report.summary.view` there, and MSG-M13.06-14) and is never added to the total [PROPOSED, OI-127].

**4. Business rules**

BR-M01.04-01. The role that applies is always the role of the business in the request path (FR-M02.03-R01).

BR-M01.04-02. Combined summary figures per business are defined in FR-M23.03-12 (Part 5): cash and bank, পাবো (receivable), দেবো (payable), and this month's profit. The total row "নিজের ব্যবসা মিলিয়ে" adds only the businesses whose `owner_user_id` is the user (FR-M01.04-05) [PROPOSED, OI-127]. Example (storyline, 21/12/2026, BR-M23.03-07):

| Business | Role | Cash and bank | পাবো | দেবো | Profit this month |
|---|---|---|---|---|---|
| রহিম খামার | Owner | ৳52,829.00 | ৳16,400.00 | ৳36,800.00 | −৳6,523.00 |
| করিম এগ্রো | Data entry | — | — | — | — |

In the storyline রহিম also owns "রহিম নার্সারি" (M13.09); its row comes from its own ledger by the same rules, and "নিজের ব্যবসা মিলিয়ে" adds the rows of "রহিম খামার" and "রহিম নার্সারি". "করিম এগ্রো" is never added: if রহিম were its Manager with `core.report.summary.view`, its row would show figures with MSG-M13.06-14 and still stay out of the total.

BR-M01.04-03. Until the ledger has vouchers (MS3), the figures are ৳0.00; the page still works.

**5. Ledger and stock effect:** None (read only).

**6. Status flow:** No status. Membership statuses are in M02.03.

**7. Permissions**

| Key | Label (BN / EN) | Default roles |
|---|---|---|
| `core.report.summary.view` | সব ব্যবসার সারাংশ দেখা / View combined summary | Owner, Manager, Viewer (declared by the M23 manifest) |

**8. Messages**

| ID | Key | Bangla | English |
|---|---|---|---|
| MSG-M01.04-01 | `core.account.business.switched` | এখন দেখছেন: {business} | Now showing: {business} |
| MSG-M01.04-02 | `core.account.summary.read_only` | এটি শুধু দেখার জন্য। প্রতিটি ব্যবসার হিসাব আলাদা। | This is for viewing only. Each business keeps its own accounts. |
| MSG-M01.04-03 | `core.account.summary.stale` | শেষ হালনাগাদ: {time} | Last updated: {time} |
| MSG-M01.04-04 | `core.account.business.not_downloaded` | এই ব্যবসার তথ্য এখনো ফোনে আসেনি। Internet চালু করুন। | This business's data is not on the phone yet. Turn on internet. |

**9. Edge cases**

| Category | Case | Expected behaviour |
|---|---|---|
| Empty data | User has no business | PG-A14 shows only "নতুন ব্যবসা" and pending invites |
| Duplicates | Double tap on a business | Switching is local and idempotent |
| Deleting a referenced record | The user is removed from the business currently selected | At next contact the wipe runs (M02.03); the app switches to another business or to PG-A10 |
| Cancellation | User closes PG-A14 | Selection unchanged |
| Concurrency | Owner changes the user's role while the user is in that business | Next request uses the new role; the menu refreshes when `menu_version` changes (M02.03) |
| 7 days offline | Switching between two downloaded businesses offline | Works; each business keeps its own queue |
| 7 days offline | A business never downloaded | MSG-M01.04-04 |
| Module disabled | `core.report` cannot be switched off | N/A |
| Permission removed | `core.report.summary.view` removed | That business shows "—" in the summary at next load |
| Closed period | — | N/A |
| Mixed digits | — | N/A: no input |
| Very large values | A user with 40 memberships | The list pages by 25 (§3.0.4); the summary computes at most 25 businesses per call [PROPOSED] |

**10. API**

```
GET /me/businesses                               token
← 200 [ { "id": "0193e000-…-f001", "name": "রহিম খামার", "business_type": "farm", "role_key": "owner",
          "role_name_bn": "মালিক", "status": "active", "menu_version": 7 },
        { "id": "0193e000-…-f002", "name": "করিম এগ্রো", "business_type": "farm", "role_key": "data_entry",
          "role_name_bn": "ডাটা এন্ট্রি", "status": "active", "menu_version": 3 } ]

GET /me/businesses/summary?period=this_month     token; figures per business need core.report.summary.view
    period = this_month (default), this_season, this_fy, or custom with from and to
← 200 { "period": { "from": "2026-12-01", "to": "2026-12-21" },
        "businesses": [
          { "id": "…f001", "name": "রহিম খামার", "role_key": "owner", "in_owner_total": true,
            "cash_bank": "52829.00", "receivable": "16400.00", "payable": "36800.00",
            "income": "20100.00", "expense": "26623.00", "profit": "-6523.00" },
          { "id": "…f004", "name": "রহিম নার্সারি", "role_key": "owner", "in_owner_total": true, "…": "…" },
          { "id": "…f002", "name": "করিম এগ্রো", "role_key": "data_entry", "in_owner_total": false,
            "cash_bank": null, "receivable": null, "payable": null, "income": null, "expense": null, "profit": null } ],
        "owner_total": { "businesses": 2, "…": "…" },
        "inter_business": { "difference": "0.00", "matched": true },
        "as_of": "2026-12-21T08:00:00+06:00" }
```

The row of "রহিম খামার" is the storyline row of BR-M23.03-07. The nursery's December figures are outside the storyline, so its row and `owner_total` are shortened with `…`. The per-business fields are defined in FR-M23.03-12 (Part 5); the periods, `income`, `expense`, `in_owner_total`, `owner_total` and the inter-business check `inter_business` in M13.06 (Part 4).

**11. Audit events:** None for switching (it is local). Reading the combined summary writes no audit event.

**12. AI:** No.

**13. Acceptance criteria**

AC-M01.04-01. Given রহিম is Owner of "রহিম খামার" and Data entry of "করিম এগ্রো", when he opens PG-A14, then both appear with their roles, and selecting "করিম এগ্রো" shows only its data and its Data entry menu.

AC-M01.04-02 (negative). Given রহিম lacks `core.report.summary.view` in "করিম এগ্রো", when he opens the combined summary, then that row shows "—" and the total equals রহিম খামার's figures only.

AC-M01.04-03 (offline). Given both businesses are downloaded and the phone is offline, when রহিম saves an expense in "রহিম খামার", switches to "করিম এগ্রো" and saves an activity, then each entry is queued under its own business and both are applied to the right business at the next sync.

---

### M01.05 · Device and session management, and account delete

**M01.05 · Device/session management and account delete · MS1 · Core · M01 (`core.account`) · depends on M01.02, M02.03, M26.07 (export, MS4) · tables `user_devices`, `personal_access_tokens`, `deletion_requests`, `users`, `memberships`, `businesses` · no entity type**

**1. Description and user story**

A user sees every phone and browser signed in to the account and can sign any of them out. A user can delete the account from the app or from a public web page (Google Play rule, AUD A-10 [UNVERIFIED]). Deletion waits 30 days and can be cancelled in that time. Records the law requires are kept without the person's identity (MOD M01 rule, Plan rule 9).

As a farmer who lost a phone, I want to sign that phone out so that nobody can see my accounts. Example: রহিম signs out his old phone "M3XR" from his new phone.

**2. Input fields**

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `device_id` | ডিভাইস / Device | uuid | Y (sign out) | A device of this user, not the current one, not revoked | — | — | `user_devices.revoked_at` | N |
| `verification_token` | — | string | Y (delete) | OTP purpose `delete_account`, valid, unused | — | — | — | N |
| `reason` | কেন মুছতে চান? / Why delete? | select | N | `not_useful`, `privacy`, `other_app`, `other` | — | — | `deletion_requests.reason` (addition) | N |
| `confirm_text` | নিশ্চিত করতে "মুছে ফেলুন" লিখুন / Type "delete" to confirm | string | Y (delete) | Equals "মুছে ফেলুন" or "delete" | — | — | Not stored | N |

**3. Workflow and functional requirements**

Devices (PG-A60 → নিরাপত্তা):

1. `GET /me/devices` lists devices: model, platform, device code, last seen, "এই ফোন" marker.
2. "সাইন আউট" on another device opens a confirmation (FR-UI-08): "ঐ ফোনে না-পাঠানো এন্ট্রি থাকলে সেগুলো মুছে যাবে।"
3. `DELETE /me/devices/{id}` sets `revoked_at`, deletes its tokens, and sets the wipe flag. At its next contact that phone gets `DEVICE_REVOKED` and deletes all local data.

Delete account in the app (PG-A68):

1. The page lists the effects: the user's own businesses close; staff in them lose access; records the law requires are kept without name or number; the user can cancel within 30 days. If M26.07 is live, it offers the data export first.
2. OTP with purpose `delete_account` → verify → `confirm_text` → `POST /me/deletion-request`.
3. The server creates `deletion_requests` (status `requested`, `effective_at` = now + 30 days), sends NTF-07 by SMS, and notifies active members of the user's own businesses in-app.
4. The user stays signed in. Every screen shows a banner "অ্যাকাউন্ট মুছে ফেলা হবে {date}-এ" with "বাতিল করুন".

Delete from the web (PG-W22, public page `/account/delete`, new in this part): number → OTP → reason → confirm. Same request.

On `effective_at` (nightly job, 03:00 Asia/Dhaka), in one transaction per user:

1. Owned businesses: status `closed`, `closed_at` set; all memberships in them `removed`; their data kept but reachable by no user (retention OI-20).
2. Memberships in other businesses: `removed`.
3. User: status `deleted`, `deleted_at` and `anonymized_at` set; `name` = "মুছে ফেলা ব্যবহারকারী"; `mobile_hash`, `mobile_enc`, `password_hash`, `location_id`, `address_line`, `photo_attachment_id` set to NULL; `mobile_last4` kept for the audit trail.
4. All devices revoked; all tokens deleted; the profile photo file deleted.
5. `parties.linked_user_id` pointing to the user set to NULL in every business.
6. Consents and audit logs kept unchanged (legal proof); the audit actor shows the anonymized name.
7. `deletion_requests.status` = `completed`; NTF-07 completion SMS sent to the number before it is erased from the record.

FR-M01.05-01. The system shall list only the user's own devices and never show a token value.

FR-M01.05-02. The system shall refuse to sign out the current device through this endpoint (use log out).

FR-M01.05-03. The system shall offer account deletion both in the app and on a public web page.

FR-M01.05-04. The system shall cancel a pending deletion only by an explicit cancel action from a signed-in session; signing in alone does not cancel it.

FR-M01.05-05. The system shall run the anonymization steps above in one transaction per user and shall not delete any voucher, ledger, stock or audit row.

FR-M01.05-06. After completion, the same mobile number shall be free to register a new account, which shall see none of the old data.

**4. Business rules**

BR-M01.05-01. Grace period 30 days [PROPOSED, OI-32]. Example: requested 9 December 2026 10:00 → `effective_at` 8 January 2027 10:00; the job on 9 January 2027 at 03:00 completes it.

BR-M01.05-02. An owner whose business has other active members is warned on PG-A68 that those members lose access. R1 has no ownership transfer [OI-34].

BR-M01.05-03. Only one open deletion request per user. A new request while one is open returns the open one.

**5. Ledger and stock effect:** None. Closing a business posts nothing; balances remain as they were.

**6. Status flow** (`deletion_requests.status`)

| From | To | Who | Condition | Side effects |
|---|---|---|---|---|
| (new) | `requested` | User | OTP verified, confirm text correct | NTF-07; members notified; banner shown |
| `requested` | `cancelled` | User | Before `effective_at` | Banner removed; NTF-07 in-app to the members who were told of the request |
| `requested` | `completed` | System | `effective_at` passed | Anonymization steps; user status `deleted` (M01.02 table) |

`user_devices` has no status column: a device is active while `revoked_at` is NULL.

**7. Permissions:** None (own account). Admin view of deletion requests is M26.07/PG-D21 (`admin.deletion_request.view`).

**8. Messages**

| ID | Key | Bangla | English |
|---|---|---|---|
| MSG-M01.05-01 | `core.account.device.signed_out` | {device} থেকে সাইন আউট করা হয়েছে | {device} has been signed out |
| MSG-M01.05-02 | `core.account.device.sign_out_warning` | ঐ ফোনে না-পাঠানো এন্ট্রি থাকলে সেগুলো মুছে যাবে। সাইন আউট করবেন? | Unsent entries on that phone will be deleted. Sign it out? |
| MSG-M01.05-03 | `core.account.device.current` | এই ফোন থেকে বের হতে লগআউট ব্যবহার করুন | Use Log out to sign out this phone |
| MSG-M01.05-04 | `core.account.deletion.requested` | {date} তারিখে অ্যাকাউন্ট মুছে যাবে। এর আগে বাতিল করতে পারবেন। | Your account will be deleted on {date}. You can cancel before then. |
| MSG-M01.05-05 | `core.account.deletion.cancelled` | অ্যাকাউন্ট মুছে ফেলা বাতিল হয়েছে | Account deletion has been cancelled |
| MSG-M01.05-06 | `core.account.deletion.owner_warning` | আপনার ব্যবসায় {n} জন কর্মী আছেন। অ্যাকাউন্ট মুছলে তাঁরা আর ঢুকতে পারবেন না। | Your business has {n} staff members. They will lose access when your account is deleted. |
| MSG-M01.05-07 | `core.account.deletion.confirm_text` | নিশ্চিত করতে "মুছে ফেলুন" লিখুন | Type "delete" to confirm |

**9. Edge cases**

| Category | Case | Expected behaviour |
|---|---|---|
| Empty data | Only one device | The list shows it as "এই ফোন" with no sign-out button |
| Duplicates | Delete request sent twice | BR-M01.05-03: the open request is returned |
| Deleting a referenced record | Parties in other businesses link to the user | `linked_user_id` set to NULL; the parties and their ledgers stay |
| Cancellation | Cancel on day 29 | Status `cancelled`; nothing anonymized |
| Concurrency | Sign out device B while B is pushing a batch | B's batch already in progress finishes; B's next request gets `DEVICE_REVOKED` |
| 7 days offline | A signed-out phone comes online after 7 days with 12 unsent entries | It gets `DEVICE_REVOKED`; the 12 entries are deleted (the warning said so) |
| Module disabled | — | N/A |
| Permission removed | — | N/A |
| Closed period | — | N/A |
| Mixed digits | Confirm text typed with extra spaces | Trimmed before comparing |
| Very large values | A user with 30 devices | The list pages by 25 |

**10. API**

```
GET /me/devices                                  token
← 200 [ { "id": "…00d2", "platform": "android", "model": "sample-model", "device_code": "M3XR",
          "last_seen_at": "2026-12-01T19:02:00+06:00", "current": false },
        { "id": "…00d3", "platform": "android", "device_code": "T9KD", "last_seen_at": "2026-12-09T10:21:00+06:00", "current": true } ]

DELETE /me/devices/{device_id}                   token
← 204
Errors: NOT_FOUND, VALIDATION_FAILED (current device)

POST /me/deletion-request                        token; header Idempotency-Key
→ { "verification_token": "vt_d31…", "reason": "privacy", "confirm_text": "মুছে ফেলুন" }
← 201 { "id": "…dr01", "status": "requested", "effective_at": "2027-01-08T10:00:00+06:00" }

DELETE /me/deletion-request                      token (cancel)
← 200 { "id": "…dr01", "status": "cancelled" }

POST /public/account-deletion                    public web page PG-W22 (OTP first via POST /auth/otp purpose delete_account)
→ { "verification_token": "vt_…", "reason": "other" }
← 201 { "status": "requested", "effective_at": "…" }
```

**11. Audit events:** `core.account.device.revoked`, `core.account.deletion.requested`, `core.account.deletion.cancelled`, `core.account.deletion.completed`, `core.business.business.closed` (per owned business).

**12. AI:** No.

**13. Acceptance criteria**

AC-M01.05-01. Given রহিম is signed in on phones "M3XR" and "T9KD", when he signs out "M3XR" from "T9KD", then "M3XR" has `revoked_at` set and its next request gets `DEVICE_REVOKED`.

AC-M01.05-02. Given a deletion request with `effective_at` 8 January 2027 10:00, when the job runs on 9 January 2027 at 03:00, then the user's status is `deleted`, `mobile_hash` is NULL, "রহিম খামার" is `closed`, all its vouchers and ledger lines still exist, and a new registration with 01711000001 succeeds as a new user.

AC-M01.05-03 (negative). Given the user is on PG-A68, when the confirm text is "ok", then the request is refused with MSG-M01.05-07 and no deletion request exists.

AC-M01.05-04 (offline). Given phone "M3XR" was signed out while offline with 12 unsent entries, when it reconnects, then it receives `DEVICE_REVOKED` and deletes all local data.

---

### M01.06 · Mobile number change and recycled-SIM protection

**M01.06 · Mobile change and recycled-SIM protection · MS1 · Core · M01 (`core.account`) · depends on M01.02, M22.01, M24.02 (review) · tables `users`, `otp_requests`, `account_security_requests` (new) · no entity type**

**1. Description and user story**

A user can move the account to a new number. Because operators can give a long-unused number to someone else (AUD C-02 [UNVERIFIED]), an OTP alone never opens an account that has been dormant, and a person who now holds a recycled number can ask to have it released from the old account.

As a farmer who changed SIM, I want to move my account to my new number so that I keep my books. Example: রহিম moves from ০১৭১১০০০০০১ to ০১৭১১০০০০০৩ while he still has the old SIM.

**2. Input fields**

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `password` | পাসওয়ার্ড / Password | string | Y (change) | Must match | — | — | — | N |
| `old_number_available` | পুরনো সিম কি হাতে আছে? / Do you still have the old SIM? | bool | Y (change) | JSON `true` or `false` only [PROPOSED] | true | — | Decides path A or B | N |
| `new_mobile` | নতুন মোবাইল নম্বর / New mobile number | string | Y (change, release) | BR-TXT-04; not used by another account | — | Platform | `users.mobile_*` after completion; `account_security_requests.new_mobile_enc/hash` while pending | N |
| `verification_token_old` | — | string | Y (path A) | OTP purpose `change_mobile_old` to the current number | — | — | — | N |
| `verification_token_new` | — | string | Y (change, release) | OTP purpose `change_mobile_new` or `number_release` to the new number | — | — | — | N |
| `claim_note` | আপনার কথা লিখুন / Tell us more | string | N (review requests) | ≤ 500 characters | — | — | `account_security_requests.claim_note` | N |

**3. Workflow and functional requirements**

Path A, old SIM available (PG-A60 → "মোবাইল নম্বর বদল"):

1. Password → OTP to the current number (`change_mobile_old`) → new number → OTP to the new number (`change_mobile_new`).
2. `POST /me/mobile-change`. The server updates the number at once, expires the tokens of the user's other devices, sends NTF-03 to both numbers, and keeps this device signed in.

Path B, old SIM lost:

1. Password → new number → OTP to the new number.
2. The server creates `account_security_requests` (`mobile_change`, status `pending`, `effective_at` = now + 72 hours), sends NTF-03 by SMS to the old number and by push to all signed-in devices.
3. Any signed-in device of the user can cancel it during the 72 hours.
4. A job applies it when `effective_at` passes, if still pending; then as path A step 2.

Dormant account:

1. A nightly job sets `dormant` when `last_active_at` is older than 180 days (M01.02 table).
2. Sign-in to a dormant account needs the password and an OTP (`dormant_unlock`); success sets `active`.
3. If the password is forgotten, the OTP recovery is refused with `ACCOUNT_DORMANT` and `next = "review"`. The app offers "সাহায্য চাই", which creates a `dormant_recovery` request with the claim note. An admin reviews it in PG-D04 [OI-33]. On approval, the user may reset the password with a fresh OTP within 7 days.

Number release (the new holder of a recycled number, from PG-A07 or PG-A09):

1. The person proves the number with an OTP (`number_release`).
2. If the account on that number is `dormant`, a `number_release` request is created for admin review. If it is `active` or `locked`, the request is refused with MSG-M01.06-07.
3. On approval, the old account keeps status `dormant`, its `mobile_hash` becomes NULL and `mobile_released_at` is set. The person can now register a new account with that number. The old owner can only get back in through a support review with a new number.

FR-M01.06-01. The system shall change the account number only after proof of the password and of the new number.

FR-M01.06-02. The system shall apply a change without proof of the old number only after a 72-hour hold, with notice to the old number and to all signed-in devices, and shall let any signed-in device cancel it.

FR-M01.06-03. The system shall never sign in or reset a dormant account with an OTP alone.

FR-M01.06-04. The system shall create review requests only after the requester proves the number with an OTP, and shall limit them to one open request per number.

FR-M01.06-05. The system shall refuse a number release for an account that is not dormant.

**4. Business rules**

BR-M01.06-01. Dormant after 180 days without activity [PROPOSED, OI-32]. Example: last activity 12 June 2026 → dormant from the job run on 10 December 2026 (180 days later is 9 December).

BR-M01.06-02. Hold for path B: 72 hours. Example: requested 9 December 2026 10:00 → applied after 12 December 2026 10:00 if not cancelled.

BR-M01.06-03. An approved dormant recovery is valid for 7 days. After that a new request is needed.

BR-M01.06-04. Evidence for reviews is decided in OI-33. Until then the reviewer checklist is: the business name, the union or village, the name of one party or plot, and a call-back to a staff member if any. The reviewer records which checks passed in `review_note` [ASSUMPTION — OI-33].

**5. Ledger and stock effect:** None.

**6. Status flow** (`account_security_requests.status`)

| From | To | Who | Condition | Side effects |
|---|---|---|---|---|
| (new) | `pending` | User or claimant | OTP proved | NTF-03 (mobile change); admin queue (reviews) |
| `pending` | `cancelled` | User (any signed-in device) | Before completion | NTF-03 "বাতিল হয়েছে" |
| `pending` | `completed` | System | `mobile_change` and hold passed | Number updated; other devices' tokens expired |
| `pending` | `approved` | Admin (`admin.account_request.approve`) | Review passed | Dormant recovery or release allowed; NTF-03 by SMS to the number that made the request |
| `pending` | `rejected` | Admin | Review failed | NTF-03 by SMS to the number that made the request |
| `approved` | `completed` | System | Recovery done or release applied | — |
| `approved` | `expired` | System | 7 days passed without use | — |

**7. Permissions**

| Key | Label (BN / EN) | Default platform roles |
|---|---|---|
| `admin.account_request.view` | নিরাপত্তা অনুরোধ দেখা / View account security requests | Super, Operations, Support |
| `admin.account_request.approve` | নিরাপত্তা অনুরোধ অনুমোদন / Approve or reject account security requests | Super, Operations |

**8. Messages**

| ID | Key | Bangla | English |
|---|---|---|---|
| MSG-M01.06-01 | `core.account.mobile.changed` | মোবাইল নম্বর বদলানো হয়েছে | Your mobile number has been changed |
| MSG-M01.06-02 | `core.account.mobile.change_pending` | {date} তারিখে নতুন নম্বর চালু হবে। আপনি না করে থাকলে এখনই বাতিল করুন। | The new number becomes active on {date}. If this was not you, cancel now. |
| MSG-M01.06-03 | `core.account.mobile.in_use` | এই নম্বরে অন্য একটি অ্যাকাউন্ট আছে | Another account uses this number |
| MSG-M01.06-04 | `core.account.dormant.review_needed` | অনেকদিন ব্যবহার না হওয়া অ্যাকাউন্ট শুধু কোড দিয়ে খোলা যায় না। সাহায্যের অনুরোধ পাঠান। | An account unused for a long time cannot be opened with a code alone. Send a help request. |
| MSG-M01.06-05 | `core.account.request.received` | অনুরোধ পেয়েছি। যাচাই করে SMS-এ জানাব। | Request received. We will check and tell you by SMS. |
| MSG-M01.06-06 | `core.account.request.approved` | অনুরোধ অনুমোদিত। ৭ দিনের মধ্যে নতুন পাসওয়ার্ড দিন। | Request approved. Set a new password within 7 days. |
| MSG-M01.06-07 | `core.account.release.refused_active` | এই নম্বরে একটি সক্রিয় অ্যাকাউন্ট আছে। নম্বর ছাড়ানো যাবে না। | An active account uses this number. It cannot be released. |
| MSG-M01.06-08 | `core.account.request.open_exists` | এই নম্বরের একটি অনুরোধ এখনো খোলা আছে | A request for this number is still open |

**9. Edge cases**

| Category | Case | Expected behaviour |
|---|---|---|
| Empty data | New number empty | `core.validation.required` |
| Duplicates | Path B submitted twice | FR-M01.06-04: the open request is returned |
| Deleting a referenced record | The account is deleted while a change is pending | The request becomes `cancelled` at deletion |
| Cancellation | Owner cancels path B on hour 70 | Status `cancelled`; the number does not change |
| Concurrency | Two people claim the same new number | The unique index on `mobile_hash` lets only the first completion through; the second gets MSG-M01.06-03 |
| 7 days offline | Phone offline during the 72-hour hold | Push arrives later; the SMS to the old number already warned; the change is applied on time |
| Module disabled | — | N/A |
| Permission removed | Admin loses `admin.account_request.approve` mid-review | The approve action is refused; the request stays `pending` |
| Closed period | — | N/A |
| Mixed digits | New number with Bangla digits | Normalized (BR-TXT-04) |
| Very large values | 501-character claim note | `core.validation.max_length` |

**10. API**

```
POST /me/mobile-change                           token; header Idempotency-Key
→ { "password": "notun-dhan-27", "verification_token_old": "vt_o1…", "verification_token_new": "vt_n1…", "new_mobile": "01711000003" }
← 200 { "status": "completed", "mobile_masked": "•••••••0003" }
→ (path B) { "password": "…", "verification_token_old": null, "verification_token_new": "vt_n1…", "new_mobile": "01711000003" }
← 202 { "request_id": "…sr01", "status": "pending", "effective_at": "2026-12-12T10:00:00+06:00" }
Errors: VALIDATION_FAILED (password, new_mobile in use), RATE_LIMITED

DELETE /me/security-requests/{id}                token (cancel)
← 200 { "status": "cancelled" }

POST /auth/security-requests                     public; verification token proves the number
→ { "verification_token": "vt_r1…", "type": "dormant_recovery", "claim_note": "আমার ব্যবসার নাম রহিম খামার, গ্রাম <sample village>" }
← 202 { "request_id": "…sr02", "status": "pending" }
Errors: VALIDATION_FAILED, RATE_LIMITED, INVALID_TRANSITION (409, number release for an account that is not dormant, MSG-M01.06-07), VALIDATION_FAILED with MSG-M01.06-08 (open request exists)
```

Admin actions (PG-D04, tab "নিরাপত্তা অনুরোধ"): list with filters type and status; open; approve or reject with `review_note` (required, 10–500 characters). Permission keys above.

**11. Audit events:** `core.account.mobile.change_requested`, `core.account.mobile.changed`, `core.account.mobile.change_cancelled`, `core.account.user.dormant`, `core.account.security_request.created`, `core.account.security_request.approved`, `core.account.security_request.rejected`, `core.account.mobile.released`.

**12. AI:** No.

**13. Acceptance criteria**

AC-M01.06-01. Given রহিম has both SIMs, when he completes path A from 01711000001 to 01711000003, then `mobile_last4` is "0003", login with 01711000003 works, login with 01711000001 fails, and his other phone gets `TOKEN_EXPIRED`.

AC-M01.06-02 (negative). Given an account dormant since 1 June 2026, when someone verifies an OTP for its number and calls password reset, then the server returns `ACCOUNT_DORMANT` with `next = "review"` and the password is unchanged.

AC-M01.06-03. Given a path B request at 9 December 2026 10:00, when no device cancels it, then at 12 December 2026 10:00 or later the job sets the new number and the request is `completed`.

AC-M01.06-04 (negative). Given an `active` account on 01711000004, when another person requests a number release for it, then the request is refused with MSG-M01.06-07 and no request row is created.

---
## 3.2 M02 · Business & Permission (`core.business`)

| Item | Value |
|---|---|
| Release and milestone | R1 · MS1 (all five sub-modules) |
| Actors | Every business owner; staff |
| Depends on | M01 Account, M31 Registry (Part 2b), M04.06 templates |
| Tables | Shared: `businesses` (`settings` JSONB). Step 4: `branches`. System: `roles`, `role_permissions`, `memberships`, `business_invites`, `business_modules`, `audit_logs`. |
| Entity types | `business` / `farm` (settings fields, §5.5) |
| Switch off | Never (always on, §2.2) |

### M02.01 · Business profile and several businesses per user

**M02.01 · Business profile; one user, several businesses · MS1 · Core · M02 (`core.business`) · depends on M01.01, M03.06, M04.06, M31.02, M31.03 · tables `businesses` (shared), `branches`, `roles`, `role_permissions`, `memberships`, `business_modules`, `accounts` · entity type `business/farm`**

**1. Description and user story**

A signed-in user creates a business of an active business type, gives it a name and an area, and gets the default modules, roles, chart of accounts and branch in one step. The user can create more businesses later; each keeps its own books (Plan rule 2).

As a farmer, I want to create my farm as a business so that its accounts stay apart from my brother's shop that I also help with. Example: রহিম creates "রহিম খামার", type কৃষক / খামার, in `<sample village>`, `<pilot upazila>`.

**2. Input fields**

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `id` | — (app) | uuid | Y | UUIDv7 made by the client | — | Platform | `businesses.id` | N |
| `business_type_key` | ব্যবসার ধরন / Business type | select | Y | A business type with status `active` (R1: `farm` only) | `farm` | — | Column | N |
| `name` | ব্যবসার নাম / Business name | string | Y | 2–120 characters after BR-TXT-01 | "{user name}-এর খামার" | Per owner, case-insensitive, among businesses not `closed` | Column | N |
| `location_id` | এলাকা / Area | uuid | Y | An `active` location, or the user's own `proposed` one; level upazila or lower [ASSUMPTION — OI-36] | The user's profile location | — | Column | N |
| `address_line` | ঠিকানা / Address | string | N | ≤ 250 characters | — | — | Column | N |
| `lat`, `lng` | GPS অবস্থান / GPS location | decimal | N | M03.08 rules | — | — | Columns (addition) | N |
| `settings.document_language` | মেমোর ভাষা / Document language | select | Y | `bn`, `en` | `bn` | — | JSONB `settings`, ladder step 2 | N |
| `settings.reversal_needs_owner_approval` | বাতিলে মালিকের অনুমোদন / Reversal needs owner approval | bool | N | JSON `true` or `false` only [PROPOSED] | false | — | JSONB step 2 | N |
| `settings.low_stock_alert` | মজুদ কমলে জানাও / Low-stock alert | bool | N | JSON `true` or `false` only [PROPOSED] | true | — | JSONB step 2 | N |
| `settings.crop_display_unit` | ফসল দেখানোর একক / Unit to show crops in | unit | N | A unit of dimension `mass` | `maund` | — | JSONB step 2 (field definition added in this part) | N |
| `settings.area_display_unit` | জমি দেখানোর একক / Unit to show land in | unit | N | A unit of dimension `area` with a factor for this business | `decimal` | — | JSONB step 2 (added) | N |
| `optional_modules[]` | আরও চালু করুন / Also turn on | multi-select | N | Only eligible optional modules in the selected type's current preset (FR-M31.02-04). R1 Agriculture offers `core.document`. | [] | — | `business_modules` | N |

The `settings` keys are `field_definitions` rows with entity `business`, type `farm`; the form for them is generated (M31.07).

**3. Workflow and functional requirements**

Create (app PG-A10 → PG-A11):

1. PG-A10 lists types from M31.02. In R1 only Agriculture / Farm can be selected. Shop, Supplier and Fleet / Transport show “শীঘ্রই”. Choose one type for each new business.
2. PG-A11 asks for the name, area (PG-A12) and optional address. Show always-on Core and preset defaults as already selected. Eligible optional modules start unchecked. In R1 Agriculture, Documents is optional and AI is managed through the pilot rollout.
3. Submit `business_type_key`, business details and the checked `optional_modules` to `POST /businesses`. The server validates the current preset, resolves automatic modules and dependencies in the creation transaction, and returns the saved configuration (FR-M02.01-03).
4. The app stores the business, downloads its configuration (menu, field definitions, accounts) and opens the dashboard.

Edit (PG-A61, Owner): name, area, address, settings → `PATCH /businesses/{id}` with `version`.

Web: PG-W02 uses the same two steps after sign-up and under “নতুন ব্যবসা” for another business. PG-W21 → Modules lets the Owner change eligible modules after creation (M31.03).

Offline: not available; creating needs the server to seed the books (PLAN offline rule).

FR-M02.01-01. The system shall let any signed-in user create a business of an `active` type, up to the limit in BR-M02.01-01.

FR-M02.01-02. The system shall make the creating user the Owner through an `active` membership with the system role `owner`.

FR-M02.01-03. The system shall create, in one transaction: the business; one default branch "প্রধান"; the owner role and the template roles with their permissions (M04.06); the owner membership; one `business_modules` row for every R1 module (default modules and always-on modules enabled with their dependencies, optional modules disabled unless chosen); the module on-enable seeds (for example the chart of accounts, M04.06 and M13.01); the `sync_changes` rows; and the audit events. If any step fails, nothing is saved.

FR-M02.01-04. The system shall validate every `settings` key against `field_definitions` and reject unknown keys with `UNKNOWN_FIELD`. `settings` keys of `agri.farm` shall be refused here with `VALIDATION_FAILED` and MSG-M05.01-07; they are written only through `PATCH /businesses/{b}/farm-profile` with `agri.farm.farm.update` (M05.01).

FR-M02.01-05. The system shall reject an edit whose `version` differs from the current one with `VERSION_CONFLICT`.

FR-M02.01-06. The system shall not allow the business type to change after creation [PROPOSED].

**4. Business rules**

BR-M02.01-01. A user may own at most 10 businesses that are not `closed` [PROPOSED, OI-32].

BR-M02.01-02. Name uniqueness is per owner. Example: রহিম already owns "রহিম খামার"; creating "রহিম  খামার" (two spaces) or "রহিম খামার " is refused because normalization makes them equal. His brother may also own a business named "রহিম খামার".

BR-M02.01-03. What creation seeds for type `farm`:

| Rows | Source | Count |
|---|---|---|
| `businesses` | Request | 1 |
| `branches` | Default "প্রধান", `is_default = true`, same location | 1 |
| `roles`, `role_permissions` | System role `owner` plus template roles `manager`, `data_entry`, `viewer` (M04.06 kind `roles`) | 4 roles |
| `memberships` | Owner | 1 |
| `business_modules` | Business type defaults, always-on modules, dependencies | 22 (one per R1 module key in §2.2 except `core.admin`) |
| `accounts` | Chart template v1 (§5.6, M04.06) | 46 |
| `stock_locations` | On-enable seed of `core.inventory` (built in MS2): default store "বাড়ি" | 1, once M09 exists |

BR-M02.01-04. A module whose rollout stage is `internal` or `pilot` is never enabled at creation, even if listed as optional. The AI module `ai.assistant` is never switched on by the platform: M24.10 (Part 5) only makes a business a rollout target, and the owner then switches the module on through M31.03 (FR-M24.10-06).

BR-M02.01-05. Changing the business location does not change the location of plots, parties or stores already recorded.

BR-M02.01-06. `lock_date` is set in M13.01 (Part 2b), not here.

**5. Ledger and stock effect:** None. Accounts are created with no balance; opening balances are M13.08 (Part 4).

**6. Status flow** (`businesses.status`)

| From | To | Who | Condition | Side effects |
|---|---|---|---|---|
| (new) | `active` | User | Creation | Seeds in BR-M02.01-03 |
| `active` | `suspended` | Admin (M24.02, `admin.business.update`) | Reason given | All writes return `BUSINESS_SUSPENDED`; reads and export continue (§2.5) |
| `suspended` | `active` | Admin | Reason given | Writes allowed again |
| `active`, `suspended` | `closed` | System (owner account deleted, M01.05) or admin | — | All memberships `removed`; data kept read-only for no user (retention OI-20) |

`closed` is final in R1. Closing a business by the owner without deleting the account is not in R1 [OI-35].

**7. Permissions**

| Key | Label (BN / EN) | Owner | Manager | Data entry | Viewer |
|---|---|---|---|---|---|
| `core.business.profile.view` | ব্যবসার তথ্য দেখা / View business profile | ✓ | ✓ | ✓ | ✓ |
| `core.business.profile.update` | ব্যবসার তথ্য বদলানো / Edit business profile | ✓ (owner only) | — | — | — |
| `core.business.settings.update` | ব্যবসার সেটিংস বদলানো / Change business settings | ✓ (owner only) | — | — | — |

Creating a business needs no business permission; it is a user-level action.

**8. Messages**

| ID | Key | Bangla | English |
|---|---|---|---|
| MSG-M02.01-01 | `core.business.business.created` | "{name}" তৈরি হয়েছে | "{name}" has been created |
| MSG-M02.01-02 | `core.business.business.updated` | ব্যবসার তথ্য সংরক্ষিত হয়েছে | Business details saved |
| MSG-M02.01-03 | `core.business.business.name_exists` | এই নামে আপনার আরেকটি ব্যবসা আছে | You already have a business with this name |
| MSG-M02.01-04 | `core.business.business.limit` | সর্বোচ্চ {max}টি ব্যবসা খোলা যায় | You can have at most {max} businesses |
| MSG-M02.01-05 | `core.business.business.type_unavailable` | এই ধরনের ব্যবসা এখনো চালু হয়নি | This business type is not available yet |
| MSG-M02.01-06 | `core.business.business.location_level` | অন্তত উপজেলা পর্যন্ত এলাকা বাছুন | Choose the area down to at least the upazila |
| MSG-M02.01-07 | `core.business.business.version_conflict` | অন্য কেউ এর মধ্যে তথ্য বদলেছেন। নতুন তথ্য দেখে আবার চেষ্টা করুন। | Someone changed these details meanwhile. Check the latest and try again. |

**9. Edge cases**

| Category | Case | Expected behaviour |
|---|---|---|
| Empty data | Name empty | `core.validation.required` |
| Duplicates | Create tapped twice | Same client `id` → FR-ID-03 replay; one business |
| Duplicates | Same name, same owner | MSG-M02.01-03 |
| Deleting a referenced record | The chosen village is merged later | The business keeps the ID; display follows `replaced_by_id` (M03.09) |
| Cancellation | User leaves PG-A11 | Nothing created |
| Concurrency | Owner edits the name on phone and web at once | Second save returns `VERSION_CONFLICT` with the current record |
| 7 days offline | — | N/A: create and edit are online only; the cached profile is shown |
| Module disabled | — | N/A: `core.business` is always on |
| Permission removed | Manager opens PG-A61 | Read-only view; save hidden; a direct call returns `FORBIDDEN` |
| Closed period | — | N/A: no dated money record |
| Mixed digits | Name "খামার ২" vs "খামার 2" | Stored as typed; they are different names (free text digits are not converted) |
| Very large values | 121-character name | `core.validation.max_length` |

**10. API**

```
POST /businesses                                 token
→ { "id": "0193e000-…-f001", "business_type_key": "farm", "name": "রহিম খামার", "location_id": "0193…-v001",
    "address_line": "উত্তর পাড়া", "settings": { "document_language": "bn" }, "optional_modules": ["core.document"] }
← 201 { "business": { "id": "0193e000-…-f001", "name": "রহিম খামার", "business_type": "farm", "status": "active", "version": 1,
                      "settings": { "document_language": "bn", "reversal_needs_owner_approval": false, "low_stock_alert": true,
                                    "crop_display_unit": "maund", "area_display_unit": "decimal" } },
        "role_key": "owner", "enabled_modules": ["core.account", "core.business", "…", "agri.farm", "core.document"], "menu_version": 1 }
Errors: VALIDATION_FAILED, UNKNOWN_FIELD, RATE_LIMITED (creation limit 5 per user per day)

GET /businesses/{business_id}                    core.business.profile.view
← 200 { "id": "…f001", "name": "রহিম খামার", "location": { "id": "…v001", "label_bn": "…" }, "lock_date": null, "version": 1, "settings": { … } }

PATCH /businesses/{business_id}                  core.business.profile.update (and core.business.settings.update for settings)
→ { "version": 1, "name": "রহিম উদ্দিন খামার", "settings": { "document_language": "en" } }
← 200 { …business with "version": 2… }
Errors: FORBIDDEN, VALIDATION_FAILED (also for an `agri.farm` key in `settings`, MSG-M05.01-07: use PATCH /businesses/{b}/farm-profile, M05.01), UNKNOWN_FIELD, VERSION_CONFLICT, BUSINESS_SUSPENDED
```

**11. Audit events:** `core.business.business.created`, `core.business.business.updated`, `core.business.business.settings_updated`, `core.registry.module.enabled` (one per enabled module), `core.business.business.suspended`, `core.business.business.restored`, `core.business.business.closed`.

**12. AI:** No.

**13. Acceptance criteria**

AC-M02.01-01. Given রহিম has no business, when he creates "রহিম খামার" of type `farm` in `<sample village>`, then one business, one branch "প্রধান", 4 roles, his Owner membership, 22 `business_modules` rows and 46 accounts exist, and GET /me/businesses lists it with role `owner`.

AC-M02.01-02 (negative). Given রহিম owns "রহিম খামার", when he creates another business named "রহিম খামার ", then the server returns `VALIDATION_FAILED` with MSG-M02.01-03 and nothing is created.

AC-M02.01-03 (negative). Given the business is at version 2, when a PATCH arrives with version 1, then the server returns `VERSION_CONFLICT` with the version 2 record and nothing changes.

AC-M02.01-04 (failure). Given the chart template is broken (an account with an unknown parent), when a business is created, then the server returns `SERVER_ERROR` and no business, role, membership or module row exists.

---

### M02.02 · Staff invite

**M02.02 · Staff invite · MS1 · Core · M02 (`core.business`) · depends on M01.01, M22.01, M02.03 · tables `business_invites`, `memberships`, `roles` · no entity type**

**1. Description and user story**

The Owner invites a person by mobile number and gives a role. The person accepts in the app after signing in or registering with that number and becomes a member.

As a farm owner, I want to invite my farm manager so that he can record daily work. Example: রহিম invites "সেলিম মিয়া", ০১৭১১০০০০০৫, as Data entry. Selim installs the app, registers, sees the invite and accepts it.

**2. Input fields**

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `name` | নাম / Name | string | Y | BR-TXT-06 | — | — | `business_invites.name` | N |
| `mobile` | মোবাইল নম্বর / Mobile number | string | Y | BR-TXT-04; not the owner's number; not an active member's number | — | One `pending` invite per number per business | `mobile_enc`, `mobile_hash` | N |
| `role_id` | ভূমিকা / Role | uuid | Y | A role of this business, not `owner` | `data_entry` | — | `business_invites.role_id` | N |

**3. Workflow and functional requirements**

Invite (PG-A62, Owner):

1. "আমন্ত্রণ" → name, number, role → `POST /businesses/{id}/invites`.
2. The server creates the invite (`pending`, expires in 7 days) and sends NTF-02 by SMS, with the app link when `sms.app_link` is set (BR-M02.02-03).
3. The list shows pending invites with "আবার পাঠান" and "বাতিল".

Accept (PG-A70, invited person):

1. After sign-in or registration, the server returns `pending_invites`. The app shows PG-A70 for each: business name, inviter, role.
2. "গ্রহণ" → `POST /me/invites/{id}/accept`. The server checks that the signed-in user's `mobile_hash` equals the invite's, creates the membership, and marks the invite `accepted`. The Owner gets NTF-04 in-app.
3. The app starts the first download of that business.
4. "না" → `POST /me/invites/{id}/decline` → `declined`; NTF-04 to the Owner.

Web: PG-W21 staff page (Owner); accepting is also possible after web login.

Offline: not available.

FR-M02.02-01. The system shall accept an invite only for a signed-in user whose verified mobile hash equals the invite's mobile hash.

FR-M02.02-02. The system shall keep at most one `pending` invite per mobile number per business.

FR-M02.02-03. The system shall expire an invite 7 days after it was last sent [PROPOSED].

FR-M02.02-04. The system shall refuse an invite for the owner's own number or for a number that already has an active membership in the business.

FR-M02.02-05. The system shall never let an invite grant the `owner` role.

**4. Business rules**

BR-M02.02-01. Limits [PROPOSED, OI-45]: 10 new invites per business per day; 3 resends per invite. Example: the 11th invite on 9 December returns `RATE_LIMITED` until 00:00 on 10 December.

BR-M02.02-02. A resend sends a new SMS and moves `expires_at` to 7 days from the resend.

BR-M02.02-03. The SMS (NTF-02) must fit in 2 Unicode segments (134 characters); the business name is first cut to 30 characters with "…" and, if the text is still too long, is the first variable to be shortened further [PROPOSED]. The template is `business.invite` when the setting `sms.app_link` is set and `business.invite_nolink` when it is empty; `{link}` is the value of `sms.app_link` (Part 6 §7.5, OI-158). Bangla texts:

- `business.invite`: {inviter} আপনাকে "{business}"-এ যোগ দিতে বলেছেন। অ্যাপ নামিয়ে এই নম্বরে লগইন করুন: {link}
- `business.invite_nolink`: {inviter} আপনাকে "{business}"-এ যোগ দিতে বলেছেন। Play Store-এ {app} খুঁজে নামিয়ে এই নম্বরে লগইন করুন।

BR-M02.02-04. A person can be a member of any number of businesses; an invite never removes another membership.

**5. Ledger and stock effect:** None.

**6. Status flow** (`business_invites.status`)

| From | To | Who | Condition | Side effects |
|---|---|---|---|---|
| (new) | `pending` | Owner | Valid invite | NTF-02 SMS |
| `pending` | `pending` | Owner (resend) | Resends < 3 | New SMS; new expiry |
| `pending` | `accepted` | Invited person | Mobile matches; not expired | Membership `active`; NTF-04 |
| `pending` | `declined` | Invited person | — | NTF-04 |
| `pending` | `revoked` | Owner | — | The person no longer sees it |
| `pending` | `expired` | System (hourly job) | `expires_at` passed | — |

**7. Permissions**

| Key | Label (BN / EN) | Owner | Manager | Data entry | Viewer |
|---|---|---|---|---|---|
| `core.business.invite.view` | আমন্ত্রণ দেখা / View invites | ✓ | ✓ | — | — |
| `core.business.invite.create` | আমন্ত্রণ পাঠানো / Send invites | ✓ (owner only) | — | — | — |
| `core.business.invite.delete` | আমন্ত্রণ বাতিল / Revoke invites | ✓ (owner only) | — | — | — |

Accepting or declining needs no business permission.

**8. Messages**

| ID | Key | Bangla | English |
|---|---|---|---|
| MSG-M02.02-01 | `core.business.invite.sent` | {name}-কে আমন্ত্রণ পাঠানো হয়েছে | Invite sent to {name} |
| MSG-M02.02-02 | `core.business.invite.already_member` | এই নম্বরের মানুষটি আগেই এই ব্যবসায় আছেন | The person with this number is already in this business |
| MSG-M02.02-03 | `core.business.invite.pending_exists` | এই নম্বরে একটি আমন্ত্রণ অপেক্ষায় আছে | An invite to this number is already waiting |
| MSG-M02.02-04 | `core.business.invite.accepted` | আপনি এখন {business}-এর {role} | You are now {role} in {business} |
| MSG-M02.02-05 | `core.business.invite.expired` | আমন্ত্রণের মেয়াদ শেষ। মালিককে আবার পাঠাতে বলুন। | The invite has expired. Ask the owner to send it again. |
| MSG-M02.02-06 | `core.business.invite.wrong_number` | আমন্ত্রণটি অন্য নম্বরের জন্য | This invite is for a different number |
| MSG-M02.02-07 | `core.business.invite.limit` | আজ আর আমন্ত্রণ পাঠানো যাবে না। কাল চেষ্টা করুন। | No more invites can be sent today. Try tomorrow. |
| MSG-M02.02-08 | `core.business.invite.self` | নিজেকে আমন্ত্রণ করা যায় না | You cannot invite yourself |

**9. Edge cases**

| Category | Case | Expected behaviour |
|---|---|---|
| Empty data | No roles except owner exist | Cannot happen: template roles are seeded (M02.01) |
| Duplicates | Invite tapped twice | FR-M02.02-02: MSG-M02.02-03 on the second |
| Duplicates | Accept tapped twice | Second call returns the existing membership (idempotent) |
| Deleting a referenced record | The role of a pending invite is deleted | Not allowed while a pending invite uses it (M02.03 rule) |
| Cancellation | Owner revokes after the person already accepted | `INVALID_TRANSITION`; remove the member instead (M02.03) |
| Concurrency | Owner revokes while the person accepts | Row lock on the invite; whichever commits first wins; the other gets `INVALID_TRANSITION` |
| 7 days offline | — | N/A: online only |
| Module disabled | — | N/A: always on |
| Permission removed | — | N/A: owner only |
| Closed period | — | N/A |
| Mixed digits | Number typed "০১৭১১ ০০০ ০০৫" | Normalized |
| Very large values | Business name of 120 characters in the SMS | Cut to 30 characters (BR-M02.02-03) |

**10. API**

```
POST /businesses/{business_id}/invites           core.business.invite.create
→ { "name": "সেলিম মিয়া", "mobile": "01711000005", "role_id": "…r-data-entry" }
← 201 { "id": "…inv1", "name": "সেলিম মিয়া", "mobile_masked": "•••••••0005", "role_key": "data_entry", "status": "pending",
        "expires_at": "2026-12-16T10:30:00+06:00", "resend_count": 0 }
Errors: FORBIDDEN, VALIDATION_FAILED, RATE_LIMITED

GET /businesses/{business_id}/invites?filter[status]=pending   core.business.invite.view
POST /businesses/{business_id}/invites/{invite_id}/resend      core.business.invite.create
DELETE /businesses/{business_id}/invites/{invite_id}           core.business.invite.delete    ← 200 { "status": "revoked" }

GET /me/invites                                  token
← 200 [ { "id": "…inv1", "business": { "id": "…f001", "name": "রহিম খামার" }, "invited_by": "রহিম উদ্দিন", "role_name_bn": "ডাটা এন্ট্রি" } ]
POST /me/invites/{invite_id}/accept              token     ← 200 { "membership_id": "…m02", "business_id": "…f001", "role_key": "data_entry" }
POST /me/invites/{invite_id}/decline             token     ← 200 { "status": "declined" }
Errors: VALIDATION_FAILED (wrong number, expired), INVALID_TRANSITION
```

**11. Audit events:** `core.business.invite.created`, `core.business.invite.resent`, `core.business.invite.revoked`, `core.business.invite.accepted`, `core.business.invite.declined`, `core.business.invite.expired`, `core.business.member.joined`.

**12. AI:** No.

**13. Acceptance criteria**

AC-M02.02-01. Given রহিম owns "রহিম খামার", when he invites "সেলিম মিয়া" 01711000005 as Data entry and Selim registers with that number and accepts, then Selim has an active membership with role `data_entry`, the invite is `accepted`, and রহিম sees an in-app notice.

AC-M02.02-02 (negative). Given an invite for 01711000005, when a user signed in with 01711000006 calls accept, then the server returns `VALIDATION_FAILED` with MSG-M02.02-06 and no membership is created.

AC-M02.02-03 (negative). Given 10 invites were sent today, when an 11th is sent, then `RATE_LIMITED` is returned and no SMS is sent.

AC-M02.02-04 (concurrency). Given a pending invite, when the owner revokes and the person accepts within the same second, then exactly one of the two succeeds and the invite has a single final status.

---

### M02.03 · Role and permission

**M02.03 · Role and permission (per module; the list comes from module manifests) · MS1 · Core · M02 (`core.business`) · depends on M31.01 (manifests), M31.05 (menu), M25.06 (wipe, Part 3) · tables `roles`, `role_permissions`, `memberships`, `user_devices.wipe_business_ids`, `businesses.config_version` (addition) · no entity type**

**1. Description and user story**

The Owner manages members and roles: changes a member's role, removes a member, and builds custom roles from the permission keys that the enabled modules declare. Every request is checked against the member's role. New module permissions appear in the role editor automatically and are given to nobody except the Owner (MOD M02 rule).

As a farm owner, I want my manager to record sales but not see owner money so that I control what each person does. Example: রহিম makes a custom role "হিসাব সহকারী" with sale, collection and expense create permissions only.

**2. Input fields**

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `role.name_bn` | ভূমিকার নাম / Role name (Bangla) | string | Y | 2–60 characters | — | Per business, case-insensitive | `roles.name_bn` | N |
| `role.name_en` | Role name (English) | string | N | 2–60 characters | Same as Bangla | — | `roles.name_en` | N |
| `role.permissions[]` | অনুমতি / Permissions | multi-select | Y | 1 or more keys from the permission catalogue of this business; no `owner_only` key | — | — | `role_permissions` rows | N |
| `role.version` | — | integer | Y (update) | Current version | — | — | `roles.version` (addition) | N |
| `membership.role_id` | ভূমিকা / Role | uuid | Y (change role) | A role of this business, not `owner` | — | — | `memberships.role_id` | N |
| `removal_reason` | কারণ / Reason | string | N | ≤ 250 characters | — | — | Audit only | N |

**3. Workflow and functional requirements**

Members (PG-A62, Owner): the list shows each member with role and joined date. "ভূমিকা বদল" → pick role → `PATCH …/members/{id}`. "বাদ দিন" → confirmation (FR-UI-08) → `DELETE …/members/{id}`.

Roles (PG-A62 → ভূমিকা; the web role editor PG-W21 has a checklist): role list with member counts; "নতুন ভূমিকা" or edit → name and a checklist of permission keys grouped by module, labels in the user's language, owner-only keys not shown → save.

Leave (any staff member, আরও → ব্যবসা ছাড়ুন): confirmation → `POST …/leave`.

Removal effects (owner removes, member leaves, or the business closes):

1. The membership becomes `removed`; the user's requests to this business fail at once (`NOT_FOUND`, FR-M02.03-02 step 1).
2. The business ID is added to `wipe_business_ids` of every device of that user.
3. At the next contact the device first pushes its unsent ops for that business. The server applies ops whose `device_time` is before `removed_at`, if they arrive within 72 hours of removal, and rejects the rest [ASSUMPTION — OI-29].
4. The server then returns the wipe instruction; the app deletes that business's local data and shows how many entries were not accepted (refines §2.5).

Permission check on every request (FR-M02.03-02).

FR-M02.03-01. The system shall build the permission catalogue of a business from the manifests of its enabled modules, with Bangla and English labels and the `owner_only` mark.

FR-M02.03-02. For every business route, background job and sync op, the system shall decide in this order: (1) the user has an `active` membership, else `NOT_FOUND`; (2) the module that owns the permission key is enabled, else `MODULE_DISABLED`; (3) the business is not suspended for writes, else `BUSINESS_SUSPENDED`; (4) the role is `owner`, or the key is in the role's permissions, else `FORBIDDEN`; (5) for `update_own`, the record was created by the user, is unposted, and was created on the same Dhaka date, else `FORBIDDEN`.

FR-M02.03-03. The system shall give the system role `owner` every key of every enabled module, including keys added by modules enabled later.

FR-M02.03-04. The system shall not grant a newly added module's keys to any existing role other than `owner`.

FR-M02.03-05. When a business is created, the system shall fill the template roles from each manifest's `default_roles` for each key (matching §2.3).

FR-M02.03-06. The system shall refuse to put an `owner_only` key in any role other than `owner`.

FR-M02.03-07. The system shall refuse to delete a role that an active membership or a pending invite uses, and shall refuse to edit or delete the `owner` role.

FR-M02.03-08. The system shall increase `businesses.config_version` whenever modules, roles, role permissions or memberships of the business change; the sync pull returns it as `menu_version`, and the app reloads the menu and permissions when it changes.

FR-M02.03-09. The system shall not let the Owner remove themself or change their own role.

**4. Business rules**

BR-M02.03-01. Owner-only keys [PROPOSED, OI-14]: `core.business.profile.update`, `core.business.settings.update`, `core.business.invite.create`, `core.business.invite.delete`, `core.business.member.update`, `core.business.member.delete`, `core.business.role.create`, `core.business.role.update`, `core.business.role.delete`, `core.business.audit_log.export`, `core.registry.module.update` (M31.03), `core.ledger.lock_date.approve` (M13.01), `core.ledger.voucher.approve` (owner approval of reversal requests when `reversal_needs_owner_approval` is on; flow in FR-M13.12-15 to FR-M13.12-17, Part 4) [PROPOSED, OI-115], and keys marked `owner_only` in later manifests (for example M13.09 owner money, M26.07 business export).

BR-M02.03-02. A new action `update_own` is added to §3.0.12: it allows editing a record the user created, still unposted, on the same Dhaka date (FR-M02.03-R08). Example: Selim (Data entry) created an activity at 09:00 on 9 December; he may edit it until 23:59 on 9 December; on 10 December the edit returns `FORBIDDEN`.

BR-M02.03-03. At most 20 roles per business, including the 4 seeded ones [PROPOSED].

BR-M02.03-04. Worked example of the check (FR-M02.03-02): Selim (Data entry) calls `POST /businesses/f001/vouchers` for a sale. Membership active ✓ → `core.sales` enabled ✓ → business active ✓ → `core.sales.sale.create` in role `data_entry` ✓ → allowed. The same call for `owner_contribution` → `core.ledger.owner_money.create` not in role → `FORBIDDEN`.

**5. Ledger and stock effect:** None. Entries made by a removed member stay; they were posted under the member's user ID.

**6. Status flow** (`memberships.status`)

| From | To | Who | Condition | Side effects |
|---|---|---|---|---|
| (new) | `active` | System | Business created (owner) or invite accepted | `config_version` +1 |
| `active` | `removed` | Owner | Not the owner's own membership | Wipe flag on the member's devices; NTF-05 to the member; `config_version` +1 |
| `active` | `removed` | Member (leave) | Not the owner | Same; NTF-04 to the owner |
| `active` | `removed` | System | Business closed or member's account deleted | Same |

A removed person can be invited again; acceptance creates a new membership row. Roles have no status; they are created, edited or deleted under FR-M02.03-07.

**7. Permissions**

| Key | Label (BN / EN) | Owner | Manager | Data entry | Viewer |
|---|---|---|---|---|---|
| `core.business.member.view` | কর্মী দেখা / View members | ✓ | ✓ | — | — |
| `core.business.member.update` | কর্মীর ভূমিকা বদল / Change a member's role | ✓ (owner only) | — | — | — |
| `core.business.member.delete` | কর্মী বাদ দেওয়া / Remove a member | ✓ (owner only) | — | — | — |
| `core.business.role.view` | ভূমিকা দেখা / View roles | ✓ | ✓ | — | — |
| `core.business.role.create` | ভূমিকা তৈরি / Create roles | ✓ (owner only) | — | — | — |
| `core.business.role.update` | ভূমিকা বদল / Edit roles | ✓ (owner only) | — | — | — |
| `core.business.role.delete` | ভূমিকা মুছে ফেলা / Delete roles | ✓ (owner only) | — | — | — |

Leaving a business needs no permission.

**8. Messages**

| ID | Key | Bangla | English |
|---|---|---|---|
| MSG-M02.03-01 | `core.business.member.role_changed` | {name}-এর ভূমিকা এখন {role} | {name}'s role is now {role} |
| MSG-M02.03-02 | `core.business.member.removed` | {name}-কে ব্যবসা থেকে বাদ দেওয়া হয়েছে | {name} has been removed from the business |
| MSG-M02.03-03 | `core.business.member.remove_confirm` | {name} আর এই ব্যবসার কিছু দেখতে পারবেন না। তাঁর ফোনের এই ব্যবসার তথ্য মুছে যাবে। | {name} will no longer see anything in this business. This business's data on their phone will be deleted. |
| MSG-M02.03-04 | `core.business.member.left` | আপনি {business} ছেড়ে দিয়েছেন | You have left {business} |
| MSG-M02.03-05 | `core.business.member.wiped` | {business} থেকে আপনাকে বাদ দেওয়া হয়েছে। {n}টি এন্ট্রি গ্রহণ করা যায়নি। | You were removed from {business}. {n} entries could not be accepted. |
| MSG-M02.03-06 | `core.business.role.saved` | ভূমিকা সংরক্ষিত হয়েছে | Role saved |
| MSG-M02.03-07 | `core.business.role.in_use` | এই ভূমিকায় {n} জন আছেন। আগে তাঁদের অন্য ভূমিকা দিন। | {n} people have this role. Give them another role first. |
| MSG-M02.03-08 | `core.business.role.owner_locked` | মালিকের ভূমিকা বদলানো যায় না | The owner role cannot be changed |
| MSG-M02.03-09 | `core.business.role.limit` | সর্বোচ্চ {max}টি ভূমিকা রাখা যায় | You can have at most {max} roles |
| MSG-M02.03-10 | `core.business.role.owner_only_key` | "{permission}" শুধু মালিকের জন্য | "{permission}" is for the owner only |
| MSG-M02.03-11 | `core.business.member.owner_self` | মালিক নিজেকে বাদ দিতে পারেন না | The owner cannot remove themself |

**9. Edge cases**

| Category | Case | Expected behaviour |
|---|---|---|
| Empty data | Role saved with no permission | `core.validation.required` on `permissions` |
| Duplicates | Remove tapped twice | Second call finds the membership `removed` → returns 200 with the same result |
| Duplicates | Role name used twice | `core.validation.unique` |
| Deleting a referenced record | Delete a role used by 2 members | MSG-M02.03-07 |
| Cancellation | Owner re-invites a removed member | New invite and, on accept, a new membership; the old one stays `removed` |
| Concurrency | Owner removes Selim while Selim's phone pushes 5 ops | Ops already in a transaction finish; later ops follow step 3 of the removal effects |
| 7 days offline | Selim was offline 7 days and was removed on day 2; he made 6 entries on day 1 and 4 on days 3–7 | Arriving on day 8 (more than 72 hours after removal): all 10 rejected, wiped, MSG-M02.03-05 shows 10 [ASSUMPTION — OI-29] |
| Module disabled | `agri.labor` switched off | Its keys stay on roles but have no effect; they disappear from the editor until it is on again |
| Permission removed | `core.sales.sale.create` removed from Data entry while Selim is on the sale form | Save online → `FORBIDDEN`; offline → the op is rejected at sync and shown in Not sent |
| Closed period | — | N/A |
| Mixed digits | Role name "সহকারী ২" | Stored as typed |
| Very large values | A role with all 140 R1 keys | Allowed (no limit on keys per role) |

**10. API**

```
GET /businesses/{business_id}/permission-catalogue        core.business.role.view
← 200 [ { "module_key": "core.sales", "module_name_bn": "বিক্রি",
          "permissions": [ { "key": "core.sales.sale.create", "label_bn": "বিক্রি লেখা", "label_en": "Record sales", "owner_only": false } ] } ]

GET /businesses/{business_id}/roles                       core.business.role.view
POST /businesses/{business_id}/roles                      core.business.role.create
→ { "name_bn": "হিসাব সহকারী", "name_en": "Accounts helper", "permissions": ["core.sales.sale.create", "core.sales.collection.create", "core.ledger.expense.create"] }
← 201 { "id": "…r05", "key": "custom_hisab_sohokari", "version": 1, "permissions": [ … ] }
PATCH /businesses/{business_id}/roles/{role_id}           core.business.role.update     → { "version": 1, "permissions": [ … ] }
DELETE /businesses/{business_id}/roles/{role_id}          core.business.role.delete
Errors: FORBIDDEN, VALIDATION_FAILED, VERSION_CONFLICT

GET /businesses/{business_id}/members                     core.business.member.view
PATCH /businesses/{business_id}/members/{membership_id}   core.business.member.update   → { "role_id": "…r05" }
DELETE /businesses/{business_id}/members/{membership_id}  core.business.member.delete   → { "reason": "কাজ ছেড়ে দিয়েছেন" }
POST /businesses/{business_id}/leave                      member (not owner)
GET /businesses/{business_id}/me/permissions              member
← 200 { "role_key": "data_entry", "menu_version": 8, "permissions": ["core.sales.sale.create", "agri.crop_cycle.activity.update_own", "…"] }
```

Custom role keys are `custom_` plus a slug of the English or transliterated name, made unique with a number suffix.

**11. Audit events:** `core.business.role.created`, `core.business.role.updated` (added and removed keys), `core.business.role.deleted`, `core.business.member.role_changed`, `core.business.member.removed`, `core.business.member.left`, `core.sync.wipe.sent`, `core.sync.wipe.done`.

**12. AI:** No. The AI tool layer uses the same check (FR-M02.03-02) for the user who asks.

**13. Acceptance criteria**

AC-M02.03-01. Given role "হিসাব সহকারী" with `core.sales.sale.create` only, when a member with that role records a sale, then it is accepted; when the same member records an expense, then `FORBIDDEN` is returned.

AC-M02.03-02 (negative). Given the owner role, when anyone sends PATCH for it, then MSG-M02.03-08 is returned and nothing changes.

AC-M02.03-03 (offline). Given Selim's phone has 3 unsent ops made before his removal, when the phone syncs 10 hours after removal, then the 3 ops are applied, the local data of "রহিম খামার" is wiped, and MSG-M02.03-05 shows ০ entries not accepted.

AC-M02.03-04. Given a new module is enabled in "রহিম খামার", when the owner opens the role editor, then its keys appear unticked for every role except Owner, and `menu_version` has increased.

---

### M02.04 · Data isolation

**M02.04 · Data isolation · MS1 · Core · M02 (`core.business`) · depends on M02.03 · applies to every table with `business_id` (all shared tables and step-4 tables) · no entity type**

**1. Description and user story**

Every business record belongs to one business. No request, job, sync op, file, cache entry, search or report may read or change another business's data (Plan rule 1, rule 2).

As a farmer, I want to be sure nobody outside my business can see my accounts so that I can trust the app. Example: রহিম is Owner of "রহিম খামার" (B1) and Data entry in "করিম এগ্রো" (B2). Asking B2's URL for a party that belongs to B1 returns "not found".

**2. Input fields:** None of its own. It governs `business_id` in the path and every reference ID in request bodies.

**3. Workflow and functional requirements**

FR-M02.04-01. The system shall take the business only from the path (`/businesses/{business_id}/…`) or, for sync, from each op's `business_id`, and never from a body field or a header.

FR-M02.04-02. Every Eloquent model with a `business_id` column shall use a shared `BelongsToBusiness` scope that adds `business_id = :current` to every query; an architecture test shall fail the build if a model with that column lacks it.

FR-M02.04-03. The system shall check that every reference ID in a request body (`party_id`, `item_id`, `asset_id`, `operation_id`, `account_id`, `lot_id`, `stock_location_id`, `role_id` …) belongs to the same business, and answer a foreign ID with `VALIDATION_FAILED` and `core.validation.exists`. The one exception is `counterpart_business_id` of an inter-business transfer (M13.09, Part 4): it is checked against the caller's own owner memberships, not against the path business's data, and a business the caller does not own returns `VALIDATION_FAILED` with MSG-M13.09-09 [PROPOSED, OI-126].

FR-M02.04-04. The system shall answer a request for a record ID of another business with `NOT_FOUND`, never `FORBIDDEN`, so the record's existence is not revealed.

FR-M02.04-05. Each database transaction shall run `SET LOCAL app.business_id = '<uuid>'`; row-level security policies on business tables shall allow only rows with that `business_id` [PROPOSED]. The one exception is `InterBusinessService` (M13.09, Part 4), the only code allowed to set it twice in one transaction: first the giving business, then the receiving business (Part 4 additions to §3.0) [PROPOSED, OI-126]. The migration role and the reporting role for platform aggregates bypass RLS and are not used by request code.

FR-M02.04-06. Every queued job shall carry the `business_id` and set the same context before touching data.

FR-M02.04-07. Object-storage keys shall start with `b/<business_id>/`; a download URL shall be signed only after the permission check (§3.0.16).

FR-M02.04-08. Cache keys and search indexes shall include the `business_id`.

FR-M02.04-09. Error messages, logs and traces shall never contain data from another business; logs mask personal data.

FR-M02.04-10. The combined summary (M01.04) and any user-level view across businesses shall run one query per allowed business through a read-only service, and shall never join business tables across businesses.

FR-M02.04-11. A platform admin shall reach business books only through `admin.business.view_books` (FR-M02.03-R05).

FR-M02.04-12. The test suite shall include an isolation test generated from the route list: for every business route, a user of business A calls it with business B's IDs and must get `NOT_FOUND` or `VALIDATION_FAILED`, and B's data must be unchanged.

**4. Business rules**

BR-M02.04-01. Worked example: B1 party "করিম মিয়া" has ID `…p01`. রহিম calls `GET /businesses/B2/parties/…p01` → 404. Selim (member of B1 only) calls `POST /businesses/B1/vouchers` with `party_id` of a B2 party → 422 with `core.validation.exists` on `party_id`.

BR-M02.04-02. Inter-business transfers (M13.09, Part 4) post two separate vouchers, one in each business, by the same owner; neither reads the other's ledger.

**5. Ledger and stock effect:** None of its own. Ledger and stock rows carry `business_id` and are covered by FR-M02.04-02 and FR-M02.04-05.

**6. Status flow:** No status.

**7. Permissions:** No new keys. Uses `admin.business.view_books` (Part 1 §2.4).

**8. Messages**

| ID | Key | Bangla | English |
|---|---|---|---|
| MSG-M02.04-01 | `core.common.not_found` | পাওয়া যায়নি | Not found |
| MSG-M02.04-02 | `core.validation.exists` | বাছাই করা {field} পাওয়া যায়নি | The selected {field} was not found |

**9. Edge cases**

| Category | Case | Expected behaviour |
|---|---|---|
| Empty data | Path without a business ID on a business route | 404 (route not matched) |
| Duplicates | A sync op whose client UUID already exists in another business | UUIDs are global primary keys, so the insert fails; the server returns `ID_CONFLICT` and writes `core.security.cross_business_attempt` |
| Deleting a referenced record | — | N/A: isolation does not delete |
| Cancellation | — | N/A |
| Concurrency | Two requests for two businesses on the same connection pool | `SET LOCAL` is per transaction, so contexts never mix; tested with parallel requests |
| 7 days offline | A phone pushes ops for two businesses in one batch | Each op is checked against its own `business_id` and membership |
| Module disabled | — | Covered by FR-M02.03-02 step 2 |
| Permission removed | Membership removed between two ops of one batch | Later ops get `NOT_FOUND` for that business (removal rules M02.03) |
| Closed period | — | N/A |
| Mixed digits | — | N/A |
| Very large values | A request listing 500 IDs, one of them foreign | The whole request fails with `VALIDATION_FAILED` naming the foreign field index |

**10. API:** No endpoints of its own; applies to all. Error behaviour: `NOT_FOUND` (404) for foreign records; `VALIDATION_FAILED` (422) with `core.validation.exists` for foreign references. One exception: `counterpart_business_id` of an inter-business transfer (`POST /businesses/{b}/inter-business`, M13.09, Part 4b) is checked against the caller's own owner memberships, not against the path business's data; a business the caller does not own returns `VALIDATION_FAILED` (422) with MSG-M13.09-09, never `NOT_FOUND` and never `core.validation.exists`, so the existence of other businesses is not revealed (FR-M02.04-03; Part 4b FR-M13.09-05 and the note under M13.09 item 10).

**11. Audit events:** `core.security.cross_business_attempt` (actor, path, the foreign ID's entity; written when FR-M02.04-03 or FR-M02.04-04 fires for an ID that exists in another business).

**12. AI:** The AI tool layer passes the business from the path into every tool call; a tool can never take a business ID from the model's output (Plan §6 AI rule). Specified in Part 5.

**13. Acceptance criteria**

AC-M02.04-01. Given রহিম is Owner of B1 and a member of B2, when he requests B1's party `…p01` through B2's path, then the response is 404 and the audit log has `core.security.cross_business_attempt`.

AC-M02.04-02 (negative). Given RLS is enabled and the context is B1, when a raw SQL `SELECT * FROM parties` runs inside the request, then only B1's parties are returned.

AC-M02.04-03 (concurrency). Given 50 parallel requests alternating between B1 and B2 for the same user, when they run, then every response contains only its own business's rows.

AC-M02.04-04. Given the CI pipeline, when a new model with `business_id` lacks the scope, then the architecture test fails the build.

---

### M02.05 · Audit log

**M02.05 · Audit log · MS1 · Core · M02 (`core.business`) · depends on M02.03 · tables `audit_logs`, `data_exports` (scope `audit_log`, addition) · no entity type**

**1. Description and user story**

The system records who did what and when (§3.0.14, FR-AUD-01 to FR-AUD-03). The Owner and the Manager can read their business's log; the Owner can export it. Admins see the whole log in PG-D20.

As a farm owner, I want to see who reversed a sale so that I can ask about it. Example: রহিম filters the log by "বাতিল" and sees that Selim reversed sale SL-26-K7Q2-0042 on 9 December at 16:10 with the reason "ভুল দাম".

**2. Input fields** (filters)

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `date_from`, `date_to` | তারিখ থেকে / তারিখ পর্যন্ত · From / To | date | N | From ≤ To; range ≤ 366 days | Last 7 days | — | Query only | N |
| `actor_user_id` | কে করেছেন / Done by | uuid | N | A current or former member | — | — | Query only | N |
| `event_group` | ধরন / Kind | select | N | `auth`, `business`, `member`, `module`, `master`, `money`, `stock`, `farm`, `sync`, `ai`, `export` | All | — | Query only | N |
| `subject_type`, `subject_id` | কোন রেকর্ড / Record | string, uuid | N | Known type | — | — | Query only | N |

**3. Workflow and functional requirements**

1. Web PG-W21 → অডিট লগ. The app has no audit page in R1 (Part 1 page list).
2. The list shows newest first: time, who, what (Bangla label from `audit.event.<event>`), record link, and the changed fields as old → new.
3. Export (Owner): `POST …/audit-logs/export` queues a CSV for the current filters. When the file is ready or the export has failed, NTF-32 (in-app and push) tells the Owner; the ready notice opens the export. The file stays downloadable for 24 hours; each tap on the notice or on the export in the list gets a new signed link valid 10 minutes, after a fresh permission check (FR-M02.05-07).

FR-M02.05-01. The system shall write the audit event for a business change in the same database transaction as the change, so a rolled-back change leaves no event.

FR-M02.05-02. The system shall write authentication and security events (failed login, OTP sent, cross-business attempt) in their own transaction, so they are kept even when the request fails.

FR-M02.05-03. For each applied sync op, the system shall write one audit event with `device_id` and the op's `device_time` in `changes.meta`.

FR-M02.05-04. The system shall mask sensitive values in `changes`: mobile numbers to the last 4 digits, encrypted fields as "••••"; passwords, PINs, OTPs and tokens are never written.

FR-M02.05-05. The business log view shall show only events with that `business_id`; user-level events (login, profile) are not shown to the business.

FR-M02.05-06. The application database role shall have INSERT and SELECT but not UPDATE or DELETE on `audit_logs` (FR-AUD-02).

FR-M02.05-07. An audit-log export file shall stay downloadable for 24 hours after it becomes `ready`; the download link itself shall not last 24 hours. Each request for the file (a tap on the NTF-32 notice or on the export in the list, `GET …/exports/{export_id}`) shall check `core.business.audit_log.export` again and return a new signed URL valid 10 minutes, as for every export (§3.0.16; Part 5b FR-M26.07-11 and its additions to §3.0, "Exports").

**4. Business rules**

BR-M02.05-01. Retention 6 years [ASSUMPTION — OI-20]; monthly partitions older than the retention are dropped by a job that itself writes an audit event.

BR-M02.05-02. Export limit: 100,000 rows per file; a larger range must be split by date [PROPOSED].

BR-M02.05-03. Removed members still appear by name in old events; deleted users appear as "মুছে ফেলা ব্যবহারকারী" (M01.05).

**5. Ledger and stock effect:** None.

**6. Status flow:** Audit rows have no status. The export file uses `data_exports.status`: `queued` → `ready` → `expired` (the file, 24 hours after `ready` for audit exports; each download link lasts 10 minutes, FR-M02.05-07), or `queued` → `failed`.

**7. Permissions**

| Key | Label (BN / EN) | Owner | Manager | Data entry | Viewer |
|---|---|---|---|---|---|
| `core.business.audit_log.view` | অডিট লগ দেখা / View audit log | ✓ | ✓ | — | — |
| `core.business.audit_log.export` | অডিট লগ ডাউনলোড / Export audit log | ✓ (owner only) | — | — | — |

Admin: `admin.audit_log.view`, `admin.audit_log.export` (PG-D20; Super, Operations per §2.4).

**8. Messages**

| ID | Key | Bangla | English |
|---|---|---|---|
| MSG-M02.05-01 | `core.business.audit_log.empty` | এই সময়ে কোনো কাজের রেকর্ড নেই | No activity recorded in this period |
| MSG-M02.05-02 | `core.business.audit_log.export_queued` | ফাইল তৈরি হচ্ছে। তৈরি হলে জানানো হবে। | The file is being prepared. You will be told when it is ready. |
| MSG-M02.05-03 | `core.business.audit_log.export_ready` | অডিট লগের ফাইল তৈরি। ২৪ ঘণ্টার মধ্যে নামিয়ে নিন। | The audit log file is ready. Download it within 24 hours. |
| MSG-M02.05-04 | `core.business.audit_log.range_too_long` | এক বারে সর্বোচ্চ ৩৬৬ দিনের লগ দেখা যায় | You can view at most 366 days at a time |

**9. Edge cases**

| Category | Case | Expected behaviour |
|---|---|---|
| Empty data | No events in range | MSG-M02.05-01 |
| Duplicates | A replayed sync op (`replayed`) | No second audit event |
| Deleting a referenced record | Subject record archived | The event still links to it; the detail shows "আর্কাইভ করা" |
| Cancellation | Export requested then the user leaves | The file is still made and expires after 24 hours |
| Concurrency | Two exports at once by the owner | Both are made; at most 2 running per business [PROPOSED] |
| 7 days offline | Ops made over 7 days arrive together | Each event has `created_at` = server time and `device_time` in `changes.meta`, so the view can show both |
| Module disabled | Events of a disabled module | Still shown (the log is history) |
| Permission removed | Manager loses `audit_log.view` | Next call `FORBIDDEN` |
| Closed period | — | N/A: the log is not a dated accounting record |
| Mixed digits | — | N/A: filters are pickers |
| Very large values | Range with 2 million events | The list pages by cursor; export refuses over 100,000 rows with `VALIDATION_FAILED` |

**10. API**

```
GET /businesses/{business_id}/audit-logs?filter[date_from]=2026-12-01&filter[date_to]=2026-12-09&filter[event_group]=money&limit=25
                                                          core.business.audit_log.view
← 200 [ { "id": 98213, "created_at": "2026-12-09T16:10:04+06:00", "event": "core.sales.sale.reversed",
          "label_bn": "বিক্রি বাতিল করেছেন", "actor": { "id": "…a5", "name": "সেলিম মিয়া" }, "device_code": "T9KD",
          "subject": { "type": "voucher", "id": "…v42", "label": "SL-26-K7Q2-0042" },
          "changes": { "status": ["posted", "reversed"], "reversal_reason": [null, "ভুল দাম"] } } ]

POST /businesses/{business_id}/audit-logs/export          core.business.audit_log.export
→ { "filter": { "date_from": "2026-12-01", "date_to": "2026-12-09" } }
← 202 { "export_id": "…ex1", "status": "queued" }
GET /businesses/{business_id}/exports?filter[scope]=audit_log&limit=5
                                                          permission of the export's scope: core.business.audit_log.export for audit_log,
                                                          core.security.business_data.export for business (M26.07)
GET /businesses/{business_id}/exports/{export_id}         permission of the export's scope, as above   ← 200 { "status": "ready", "download_url": "https://…signed…", "url_expires_at": "…" }
```

The `/businesses/{business_id}/exports` resource serves both audit-log exports (this feature) and business exports (M26.07, item 10 there). Each `GET …/exports/{export_id}` on a `ready` audit export signs a new `download_url`, valid 10 minutes (`url_expires_at`); the file itself expires 24 hours after it became `ready` (FR-M02.05-07).

**11. Audit events:** `core.business.audit_log.exported`. Reading the log is not itself logged.

**12. AI:** No. AI actions are logged with `actor_type = ai` for drafts and `user` for confirmations (Part 5).

**13. Acceptance criteria**

AC-M02.05-01. Given Selim reversed SL-26-K7Q2-0042 at 16:10 on 9 December, when রহিম filters money events for 9 December, then one event shows "সেলিম মিয়া", "বিক্রি বাতিল করেছেন", status posted → reversed and reason "ভুল দাম".

AC-M02.05-02 (negative). Given a sale save that fails at posting, when the transaction rolls back, then no `core.sales.sale.created` event exists.

AC-M02.05-03 (negative). Given the application database role, when it runs `UPDATE audit_logs SET event = 'x'`, then PostgreSQL refuses with a permission error.

AC-M02.05-04 (offline). Given an activity made offline at 09:00 on 2 December and synced on 9 December, when the log is viewed, then the event shows server time 9 December and device time 2 December 09:00.

---
## 3.3 M03 · Location (`core.location`)

| Item | Value |
|---|---|
| Release and milestone | R1 · MS1 (all nine sub-modules) |
| Actors | Every user (pick, search, propose); platform admins (import, edit, approve) |
| Depends on | None (MOD); uses M04.05 text rules |
| Tables | System: `locations`, `location_links`, `location_proposals`, `location_imports` (new). Platform data: no `business_id`. |
| Referenced by | `users`, `businesses`, `branches`, `parties`, `assets`, `stock_locations`, `unit_conversions` (scope `location`) |
| Switch off | Never (always on) |

### 3.3.0 Rules shared by all M03 features

**Location types and parents** (Plan §5)

| `type` | Bangla | Allowed parent types | Shown in the address picker |
|---|---|---|---|
| `division` | বিভাগ | none | Level 1 |
| `district` | জেলা | `division` | Level 2 |
| `upazila` | উপজেলা | `district` | Level 3 |
| `city_corporation` | সিটি কর্পোরেশন | `district` | Level 3 |
| `metro_thana` | মেট্রো থানা | `district` [ASSUMPTION — OI-38] | No; linked to city wards through `location_links` |
| `union` | ইউনিয়ন | `upazila` | Level 4 |
| `pourashava` | পৌরসভা | `upazila` | Level 4 |
| `ward` | ওয়ার্ড | `union`, `pourashava`, `city_corporation` | Level 5 (level 4 under a city corporation) |
| `village` | গ্রাম | `union`, `ward` [ASSUMPTION — OI-37] | Lowest |
| `mahalla` | মহল্লা | `ward` | Lowest |

**Admin location form** (PG-D06, used by M03.01–M03.04 and M03.09)

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `type` | স্তর / Level | select | Y | One of the types above | — | — | `locations.type` | N |
| `parent_id` | উপরের এলাকা / Parent | uuid | Y except division | An `active` location of an allowed parent type | — | — | `locations.parent_id` | N |
| `name_bn` | নাম (বাংলা) / Name (Bangla) | string | Y | 1–100 characters after BR-TXT-01; must contain at least one Bangla letter (U+0980–U+09FF) | — | Active siblings of the same type (BR-M03-02) | `locations.name_bn` | N |
| `name_en` | নাম (ইংরেজি) / Name (English) | string | Y for division, district, upazila, city corporation; else N | ≤ 100 Latin characters | — | — | `locations.name_en` | N |
| `geo_code` | জিও কোড / Geo code | string | Y for division to union, pourashava and city corporation; N for ward, village, mahalla | Digits only, ≤ 20; when the parent has a code, it must start with the parent's code if the source uses nested codes | — | Per type | `locations.geo_code` | N |
| `lat`, `lng` | অক্ষাংশ, দ্রাঘিমাংশ / Latitude, longitude | decimal | N | M03.08 bounds | — | — | `locations.lat`, `lng` | N |
| `valid_from` | কার্যকর তারিখ / Effective from | date | N | A valid date, not later than today in Asia/Dhaka (BR-DATE-01) [PROPOSED] | Today | — | `locations.valid_from` | N |

**Shared rules**

BR-M03-01. Locations are platform data. Any signed-in user may read `active` locations. Only admins, the import (M03.05) and user proposals (M03.07) create them.

BR-M03-02. Two `active` locations of the same type under the same parent cannot have the same normalized `name_bn`. Where real places share a name, the admin adds a distinguishing word, for example "চরপাড়া (পূর্ব)" [PROPOSED].

BR-M03-03. `path` is set by a database trigger on insert and on parent change: the parent's path plus this row's ID without hyphens. Moving a location updates the path of its whole subtree in the same transaction.

BR-M03-04. Every insert or update takes a new value from the sequence `locations_change_seq` into `locations.change_seq` (addition); devices use it to download changes (M03.06).

BR-M03-05. Display label, lowest level first, without the division: "{village}, {union}, {upazila}, {district}" in the user's language, falling back to the other language (FR-UI-13).

BR-M03-06. Lists sort by `name_bn` with the ICU Bangla collation (`bn-x-icu`) in Bangla and by `name_en` in English [PROPOSED; MS1 spike with AUD C-05].

BR-M03-07. Records store the lowest location the user picked; higher levels come from `path` (Plan §5).

**Location status flow** (master table for M03)

| From | To | Who | Condition | Side effects |
|---|---|---|---|---|
| (new) | `active` | Admin or import | Valid row | `change_seq` set |
| (new) | `proposed` | User (M03.07) | Valid proposal | Usable only by the proposer's businesses and profile |
| `proposed` | `active` | Admin (`admin.location_proposal.approve`) | Approved | Visible to all |
| `proposed` | `merged` | Admin | Merged into an existing location | `replaced_by_id` = target |
| `proposed` | `retired` | Admin | Rejected | `replaced_by_id` = the parent union or ward |
| `active` | `merged` | Admin (M03.09) | Merged into another location | `valid_to` set; `replaced_by_id` = target; children moved |
| `active` | `retired` | Admin (M03.09) | Abolished or split | `valid_to` set; `replaced_by_id` set when one successor exists |
| `retired` | `active` | Admin | Undo, only while `replaced_by_id` is NULL | `valid_to` cleared |

Any other change returns `INVALID_TRANSITION`. Rows are never deleted.

**Admin permissions** (§2.4)

| Key | Label (BN / EN) | Super | Operations | Support | Verification |
|---|---|---|---|---|---|
| `admin.location.view` | এলাকা দেখা / View locations | ✓ | ✓ | ✓ | ✓ |
| `admin.location.create` | এলাকা যোগ / Add locations | ✓ | ✓ | — | — |
| `admin.location.update` | এলাকা বদল (নাম, স্থান, একত্র, অবসর) / Edit, move, merge, retire | ✓ | ✓ | — | — |
| `admin.location.import` | এলাকা import / Import locations | ✓ | ✓ | — | — |
| `admin.location_proposal.view` | গ্রামের প্রস্তাব দেখা / View village proposals | ✓ | ✓ | ✓ | ✓ |
| `admin.location_proposal.approve` | প্রস্তাব অনুমোদন বা একত্র / Approve, merge or reject proposals | ✓ | ✓ | — | ✓ |

**Shared read API** (any signed-in user; responses are cacheable for 1 hour)

```
GET /locations?type=division
GET /locations?parent_id={id}[&type=upazila]
GET /locations/{id}                       → the row with its ancestors and display label
GET /locations/search?q=…[&type=…][&within={id}][&limit=20]      (M03.06)
GET /locations/changes?since_seq=…&limit=1000                     (M03.06)
GET /locations/bundle?within={upazila_id}                         (M03.06)
```

Admin actions use PG-D06 and PG-D07 (no public JSON API).

### M03.01 · Division and District

**M03.01 · Division and District · MS1 · Core · M03 (`core.location`) · depends on none · table `locations` (types `division`, `district`) · no entity type**

**1. Description and user story**

The top two levels of every address. They come from the import (M03.05); admins may correct them in PG-D06. The app ships with both lists built in.

As a farmer, I want to pick my district from a short list so that I do not have to type it. Example (sample): the user taps "<sample division>" and then "<sample district>".

**2. Input fields:** the admin location form in §3.3.0 with `type` limited to `division` or `district`; `geo_code` and `name_en` are required.

**3. Workflow and functional requirements**

1. Import or admin entry creates the rows.
2. A build step exports divisions and districts into the app as a bundled file with its `change_seq`; the app updates it from the changes feed (M03.06).
3. Picker (PG-A12) level 1 lists divisions; choosing one lists its districts. The search box searches all districts.

FR-M03.01-01. The app shall contain every `active` division and district at install time and shall work offline for these levels.

FR-M03.01-02. The system shall refuse a district whose parent is not an `active` division.

FR-M03.01-03. The picker shall allow choosing a division or district as the final answer only where the form allows that level (for example, a party address may stop at district; a business may not, OI-36).

**4. Business rules:** BR-M03-01 to BR-M03-07. A division has no parent; a district's parent is a division. Example of nested codes (not real codes): division `99`, district `9901`.

**5. Ledger and stock effect:** None.

**6. Status flow:** As the location status table (§3.3.0).

**7. Permissions:** `admin.location.view`, `admin.location.create`, `admin.location.update` (§3.3.0). Users need none to read.

**8. Messages**

| ID | Key | Bangla | English |
|---|---|---|---|
| MSG-M03.01-01 | `core.location.saved` | এলাকা সংরক্ষিত হয়েছে | Location saved |
| MSG-M03.01-02 | `core.location.parent_invalid` | {type}-এর উপরে {parent_types} থাকতে হবে | A {type} must be under a {parent_types} |
| MSG-M03.01-03 | `core.location.name_exists` | এই এলাকার নিচে একই নামের {type} আছে | A {type} with this name already exists here |
| MSG-M03.01-04 | `core.location.name_not_bangla` | বাংলা নাম বাংলা অক্ষরে লিখুন | Write the Bangla name in Bangla letters |
| MSG-M03.01-05 | `core.location.geo_code_exists` | এই জিও কোড অন্য {type}-এর | This geo code belongs to another {type} |
| MSG-M03.01-06 | `core.location.geo_code_prefix` | জিও কোড উপরের এলাকার কোড ({parent_code}) দিয়ে শুরু হবে | The geo code must start with the parent's code ({parent_code}) |

**9. Edge cases**

| Category | Case | Expected behaviour |
|---|---|---|
| Empty data | Database has no divisions (fresh install) | The picker shows "এলাকার তালিকা এখনো লোড হয়নি" and the admin dashboard warns; MS1 exit requires the import |
| Duplicates | Same district entered twice | MSG-M03.01-03 or MSG-M03.01-05 |
| Deleting a referenced record | Admin wants to remove a district | Not allowed; retire or merge only (M03.09) |
| Cancellation | Admin cancels the form | Nothing saved |
| Concurrency | Two admins edit the same district | Last save wins; both audited [PROPOSED] |
| 7 days offline | Picker offline | Works from the bundled list |
| Module disabled | — | N/A: always on |
| Permission removed | Support admin tries to edit | Action hidden; direct call refused |
| Closed period | — | N/A |
| Mixed digits | Geo code typed "৯৯০১" | Converted to `9901` |
| Very large values | 101-character name | `core.validation.max_length` |

**10. API**

```
GET /locations?type=division
← 200 [ { "id": "…d099", "type": "division", "name_bn": "<sample division>", "name_en": "Sample", "geo_code": "99", "status": "active" } ]
GET /locations?parent_id=…d099&type=district
← 200 [ { "id": "…z9901", "type": "district", "name_bn": "<sample district>", "geo_code": "9901", "parent_id": "…d099" } ]
```

**11. Audit events:** `core.location.location.created`, `core.location.location.updated`.

**12. AI:** No.

**13. Acceptance criteria**

AC-M03.01-01. Given the import loaded all divisions and districts, when a new user opens PG-A12 offline, then all divisions are listed, and choosing one lists only its districts.

AC-M03.01-02 (negative). Given an admin adds a district whose parent is a district, when saving, then MSG-M03.01-02 is shown and nothing is saved.

AC-M03.01-03. Given an admin renames a district, when phones next fetch changes, then the new name shows in every address that uses that district.

---

### M03.02 · Upazila, Thana and City Corporation

**M03.02 · Upazila / Thana / City Corporation · MS1 · Core · M03 (`core.location`) · depends on M03.01 · tables `locations` (types `upazila`, `city_corporation`, `metro_thana`), `location_links` · no entity type**

**1. Description and user story**

The third level. Under a district, rural areas are upazilas and cities are city corporations. Metro thanas (police areas in cities) cross ward boundaries, so they are linked to wards many-to-many and are not a level in the address picker (Plan §5, AUD C-07). New upazilas created in 2026 arrive through the import (Plan §5).

As a farmer, I want to find my upazila under my district so that my farm's area is right. Example: the user chooses `<pilot upazila>` under "<sample district>".

**2. Input fields:** the admin location form with `type` `upazila`, `city_corporation` or `metro_thana`, plus:

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `linked_ward_ids[]` | যে ওয়ার্ডগুলো এই থানায় / Wards in this thana | multi-select | N (metro thana only) | Wards of city corporations in the same district | — | (metro thana, ward) | `location_links` | N |

**3. Workflow and functional requirements**

1. Import or admin entry creates the rows; for metro thanas the admin or the import sets the linked wards.
2. Picker level 3 shows two groups under the district: "উপজেলা" and "সিটি কর্পোরেশন".
3. Detail screens of a city address may show the thana(s) of its ward as an extra line.

FR-M03.02-01. The system shall refuse an upazila, city corporation or metro thana whose parent is not an `active` district.

FR-M03.02-02. The system shall refuse a link between a metro thana and a ward of a different district.

FR-M03.02-03. The address picker shall not show metro thanas as a level.

FR-M03.02-04. `GET /locations/{ward_id}` for a city ward shall return its linked metro thanas.

**4. Business rules:** shared rules; a ward may link to several metro thanas and a metro thana to many wards. Example (sample): ward ১২ of "<sample city corporation>" links to thanas A and B; its label is "ওয়ার্ড ১২, <sample city corporation>, <sample district>" with "থানা: A, B" as a second line.

**5. Ledger and stock effect:** None.

**6. Status flow:** As §3.3.0. Links have no status; they are added or removed by admins, and each change is audited.

**7. Permissions:** admin keys in §3.3.0.

**8. Messages:** MSG-M03.01-01 to MSG-M03.01-06, plus:

| ID | Key | Bangla | English |
|---|---|---|---|
| MSG-M03.02-01 | `core.location.link_other_district` | অন্য জেলার ওয়ার্ড এই থানার সাথে যুক্ত করা যাবে না | A ward of another district cannot be linked to this thana |

**9. Edge cases**

| Category | Case | Expected behaviour |
|---|---|---|
| Empty data | A district with no upazila yet | Picker shows "এই জেলার উপজেলা এখনো যোগ হয়নি" and offers "আমার এলাকা নেই" only at village level, so the user stops at district where the form allows |
| Duplicates | Same upazila imported twice | Matched by geo code; second time it is "unchanged" |
| Deleting a referenced record | Remove a ward link | Allowed; old addresses do not store the thana, so nothing breaks |
| Cancellation | — | Nothing saved |
| Concurrency | Import applies while an admin edits the same upazila | The import's transaction locks the rows; the admin's save after it sees the new values or gets a stale-form warning |
| 7 days offline | Upazilas of the user's district | Bundled with the app (levels 1–3) |
| Module disabled | — | N/A |
| Permission removed | — | Action refused |
| Closed period | — | N/A |
| Mixed digits | Ward name "ওয়ার্ড 12" vs "ওয়ার্ড ১২" | Admin form converts digits in ward names to Bangla digits in `name_bn` and ASCII in `name_en` [PROPOSED] |
| Very large values | A metro thana linked to 200 wards | Allowed |

**10. API**

```
GET /locations?parent_id=…z9901
← 200 [ { "id": "…u990101", "type": "upazila", "name_bn": "<pilot upazila>", "geo_code": "990101" },
        { "id": "…c990190", "type": "city_corporation", "name_bn": "<sample city corporation>", "geo_code": "990190" } ]
GET /locations/…w0012
← 200 { "id": "…w0012", "type": "ward", "name_bn": "ওয়ার্ড ১২", "ancestors": [ … ], "metro_thanas": [ { "id": "…t01", "name_bn": "থানা A" } ] }
```

**11. Audit events:** `core.location.location.created`, `core.location.location.updated`, `core.location.link.added`, `core.location.link.removed`.

**12. AI:** No.

**13. Acceptance criteria**

AC-M03.02-01. Given "<sample district>" has 1 upazila and 1 city corporation, when the user picks the district, then both appear in separate groups.

AC-M03.02-02 (negative). Given a metro thana in district X, when an admin links a ward of district Y, then MSG-M03.02-01 is shown and no link is saved.

AC-M03.02-03. Given ward ১২ links to two thanas, when GET /locations for that ward is called, then both thanas are returned.

---

### M03.03 · Union, Pourashava and Ward

**M03.03 · Union / Pourashava and Ward · MS1 · Core · M03 (`core.location`) · depends on M03.02 · table `locations` (types `union`, `pourashava`, `ward`) · no entity type**

**1. Description and user story**

The fourth and fifth levels: unions and pourashavas under an upazila, and wards under a union, a pourashava or a city corporation.

As a farmer, I want to choose my union so that the list of villages becomes short. Example: the user chooses `<sample union>` under `<pilot upazila>`.

**2. Input fields:** the admin location form with `type` `union`, `pourashava` or `ward`. Wards: `name_bn` holds the ward number in words or digits ("৩ নং ওয়ার্ড"); `geo_code` is optional.

**3. Workflow and functional requirements**

1. Import or admin entry creates the rows.
2. The app downloads these levels with the upazila bundle (M03.06) the first time an upazila is chosen, and for the business's own upazila during the first full download.
3. Picker level 4 lists unions and pourashavas of the upazila in two groups; level 5 lists wards. Under a union, choosing a ward is optional: the picker shows the union's villages directly with a "ওয়ার্ড অনুযায়ী" filter [PROPOSED].

FR-M03.03-01. The system shall refuse a union or pourashava whose parent is not an `active` upazila, and a ward whose parent is not an `active` union, pourashava or city corporation.

FR-M03.03-02. The picker shall let the user skip the ward level under a union (OI-37).

**4. Business rules:** shared rules. Ward names under one parent must differ (BR-M03-02). Example: two wards named "৩ নং ওয়ার্ড" under the same union are refused.

**5. Ledger and stock effect:** None.

**6. Status flow:** As §3.3.0.

**7. Permissions:** admin keys in §3.3.0.

**8. Messages:** MSG-M03.01-01 to MSG-M03.01-06.

**9. Edge cases**

| Category | Case | Expected behaviour |
|---|---|---|
| Empty data | A union with no wards loaded | The picker goes straight to villages (FR-M03.03-02) |
| Duplicates | Same union under two upazilas in the source | Different parents and codes: both kept; the import flags same-name pairs in the same district for review |
| Deleting a referenced record | A pourashava upgraded to a city corporation | M03.09: the old row retires with `replaced_by_id`; wards move |
| Cancellation | — | Nothing saved |
| Concurrency | As M03.02 | As M03.02 |
| 7 days offline | Levels 4–6 of a cached upazila | Work offline; another upazila needs internet once |
| Module disabled | — | N/A |
| Permission removed | — | Action refused |
| Closed period | — | N/A |
| Mixed digits | "3 নং ওয়ার্ড" | `name_bn` stored as "৩ নং ওয়ার্ড" (digits converted in names, [PROPOSED]) |
| Very large values | A union with 60 wards | Allowed; the picker searches |

**10. API**

```
GET /locations?parent_id=…u990101
← 200 [ { "id": "…n01", "type": "union", "name_bn": "<sample union>", "geo_code": "99010101" },
        { "id": "…p01", "type": "pourashava", "name_bn": "<sample pourashava>", "geo_code": "99010190" } ]
GET /locations?parent_id=…n01&type=ward
← 200 [ { "id": "…nw3", "type": "ward", "name_bn": "৩ নং ওয়ার্ড" } ]
```

**11. Audit events:** `core.location.location.created`, `core.location.location.updated`.

**12. AI:** No.

**13. Acceptance criteria**

AC-M03.03-01. Given `<pilot upazila>` has 2 unions and 1 pourashava, when the user picks the upazila, then the picker shows them in two groups.

AC-M03.03-02 (negative). Given an admin creates a ward under an upazila, when saving, then MSG-M03.01-02 is shown.

AC-M03.03-03 (offline). Given the upazila bundle is cached, when the phone is offline, then unions, wards and villages of that upazila can be picked.

---

### M03.04 · Village and Mahalla

**M03.04 · Village / Mahalla · MS1 · Core · M03 (`core.location`) · depends on M03.03 · table `locations` (types `village`, `mahalla`) · no entity type**

**1. Description and user story**

The lowest level: villages in rural areas, mahallas in towns and cities. The source list of villages is not yet chosen (Plan §5, OI-40); the pilot upazila's villages are loaded first and checked by hand (OI-26). Missing villages are proposed by users (M03.07).

As a farmer, I want to choose my village so that my farm and my buyers' addresses are exact. Example: the user picks "চরপাড়া" (sample) under `<sample union>`.

**2. Input fields:** the admin location form with `type` `village` or `mahalla`; `geo_code` optional (BBS mauza or village code where the source has one); `name_en` optional.

**3. Workflow and functional requirements**

1. Import (M03.05) per upazila, admin entry, or approved user proposals create the rows.
2. The picker lists villages of the chosen union (or ward), sorted by BR-M03-06, with search; the last row is "আমার গ্রাম নেই" (M03.07).

FR-M03.04-01. The system shall refuse a village whose parent is not an `active` union or ward, and a mahalla whose parent is not an `active` ward.

FR-M03.04-02. Where a village has no geo code, the system shall identify it in imports by its parent and normalized `name_bn` (M03.05).

FR-M03.04-03. The picker shall show the user's own `proposed` villages with the label "প্রস্তাবিত".

**4. Business rules:** shared rules. Example: "চরপাড়া" and "চর পাড়া" under the same union normalize differently (space) and are both allowed; the proposal screen warns about similar names (M03.07) to avoid such near-duplicates.

**5. Ledger and stock effect:** None.

**6. Status flow:** As §3.3.0.

**7. Permissions:** admin keys in §3.3.0.

**8. Messages:** MSG-M03.01-01 to MSG-M03.01-06.

**9. Edge cases**

| Category | Case | Expected behaviour |
|---|---|---|
| Empty data | A union with no villages loaded | The picker shows only "আমার গ্রাম নেই" and the option to stop at the union where the form allows |
| Duplicates | Same village imported twice without code | Matched by parent and normalized name: "unchanged" |
| Deleting a referenced record | Village used by 40 parties is retired | Rows stay; parties keep the ID; editing them asks to choose again (M03.09) |
| Cancellation | — | Nothing saved |
| Concurrency | Admin approves a proposal with the same name as a village just imported | The second write fails BR-M03-02; the admin merges instead |
| 7 days offline | Choosing a village in the cached upazila | Works |
| Module disabled | — | N/A |
| Permission removed | — | Action refused |
| Closed period | — | N/A |
| Mixed digits | Village "চর ২" | Stored as "চর ২" |
| Very large values | A union with 300 villages | Picker lists by 50 with search |

**10. API**

```
GET /locations?parent_id=…n01&type=village
← 200 [ { "id": "…v001", "type": "village", "name_bn": "চরপাড়া", "name_en": "Charpara", "status": "active" },
        { "id": "…v077", "type": "village", "name_bn": "নতুন চর", "status": "proposed", "proposed_by_me": true } ]
```

**11. Audit events:** `core.location.location.created`, `core.location.location.updated`.

**12. AI:** No.

**13. Acceptance criteria**

AC-M03.04-01. Given `<sample union>` has 25 villages, when the user opens its village list, then 25 appear in Bangla alphabetical order with "আমার গ্রাম নেই" last.

AC-M03.04-02 (negative). Given an admin creates a mahalla under a union, when saving, then MSG-M03.01-02 is shown.

AC-M03.04-03. Given the user proposed "নতুন চর", when another user opens the same union's list, then "নতুন চর" is not shown to them.

---

### M03.05 · Location data import

**M03.05 · Data import (Bangla and English names, geo code) · MS1 · Core · M03 (`core.location`) · depends on M03.01–M03.04 · tables `locations`, `location_imports` (new) · no entity type**

**1. Description and user story**

Admins load and refresh the location tree from the latest gazette and BBS lists (Plan §5) as CSV files, see a difference report, and apply it as one change.

As an operations admin, I want to compare the new BBS list with what we have before applying it so that no village disappears by mistake. Example: the admin uploads the villages of `<pilot upazila>`; the report shows 212 new, 3 renamed, 0 moved, 7 missing.

**2. Input fields**

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `level_type` | স্তর / Level | select | Y | One location type; one type per file | — | — | `location_imports.level_type` | N |
| `scope_location_id` | কোন এলাকার মধ্যে / Within | uuid | Y for union and lower; else N | An `active` location above the level | — (whole country) | — | `location_imports.scope_location_id` | N |
| `source` | উৎস / Source | select | Y | `bbs`, `gazette`, `admin` | — | — | `location_imports.source` | N |
| `source_note` | উৎসের বিবরণ / Source details | string | Y | 5–250 characters (edition, date, link) | — | — | `location_imports.source_note` | N |
| `file` | CSV file | file | Y | UTF-8 (BOM allowed); ≤ 20 MB; ≤ 100,000 rows; header row exactly as below [PROPOSED] | — | File SHA-256 per level and scope (same file twice is refused) | Object storage; `location_imports.file_key` | N |

CSV columns:

| Column | Req | Rule |
|---|---|---|
| `type` | Y | Equals `level_type` |
| `geo_code` | As the admin form | Digits |
| `parent_geo_code` | Y unless `parent_name_bn` is given | Parent's code |
| `parent_name_bn` | When the parent has no code | Matched under the scope by normalized name |
| `name_bn` | Y | As the admin form |
| `name_en` | As the admin form | |
| `lat`, `lng` | N | M03.08 bounds |
| `valid_from` | N | `YYYY-MM-DD` |

Sample row (not real codes): `village,,99010101,,চরপাড়া,Charpara,24.851234,89.371234,2026-07-01`

**3. Workflow and functional requirements**

1. PG-D06 → "Import" → the form → upload. Status `uploaded`.
2. A queued job validates every row and builds the difference against the database within the scope. Status `ready` with counts, or `invalid` with a row-error file.
3. The admin reviews counts and samples and can download the full difference CSV (columns: change, row, key, old values, new values).
4. "Apply" → status `applying` → one database transaction → `applied`, or `failed` with the error (nothing changed).
5. "Missing" rows are only listed. The admin may select them and retire them through M03.09 as a separate action.

FR-M03.05-01. The system shall match rows by (`type`, `geo_code`) when a code exists, else by (`type`, parent, normalized `name_bn`).

FR-M03.05-02. The system shall classify each row as `new`, `renamed` (names differ), `moved` (parent differs), `unchanged` or `error`, and each database row in the scope that is absent from the file as `missing`.

FR-M03.05-03. The system shall refuse to apply a file that has any `error` row [PROPOSED].

FR-M03.05-04. Applying shall insert new rows as `active` with `source` from the form, update names, move parents with their subtrees (BR-M03-03), set `change_seq` on every changed row, and write one audit event per changed row plus one for the import, all in one transaction.

FR-M03.05-05. The system shall never retire, merge or delete a location as part of an import.

FR-M03.05-06. After applying, the system shall increase `platform_settings.locations.version`, so phones fetch changes at their next sync.

**4. Business rules**

BR-M03.05-01. Worked difference example (sample, villages of `<pilot upazila>`, 600 rows in the file, 395 villages in the database within the scope):

| Change | Count | Action on apply |
|---|---|---|
| New | 212 | Insert |
| Renamed | 3 | Update names; old names kept in the audit log |
| Moved | 0 | — |
| Unchanged | 385 | — |
| Error | 0 | — |
| Missing (in database, not in file) | 7 | None; listed for review (2 are user-approved villages, 5 from an earlier import) |

Check: file rows 212 + 3 + 0 + 385 + 0 = 600; database rows in scope 3 + 0 + 385 + 7 = 395.

BR-M03.05-02. Row errors: unknown parent, parent of a wrong type, duplicate key inside the file, Bangla name without Bangla letters, coordinates outside the bounds, `type` not equal to `level_type`, a geo code that belongs to another type.

BR-M03.05-03. Only one import may be `applying` at a time on the platform.

**5. Ledger and stock effect:** None.

**6. Status flow** (`location_imports.status`)

| From | To | Who | Condition | Side effects |
|---|---|---|---|---|
| (new) | `uploaded` | Admin | File accepted | Validation job queued |
| `uploaded` | `validating` | System | Job starts | — |
| `validating` | `ready` | System | No row errors | Counts and difference file stored |
| `validating` | `invalid` | System | Any row error | Error file stored |
| `ready` | `applying` | Admin (`admin.location.import`) | No other import applying | Apply job queued |
| `applying` | `applied` | System | Transaction committed | Version increased; audit |
| `applying` | `failed` | System | Transaction failed | Nothing changed; error stored |
| `failed` | `applying` | Admin | Retry | — |
| `ready`, `invalid`, `failed` | `cancelled` | Admin | — | File kept 90 days |

**7. Permissions:** `admin.location.import` (Super, Operations).

**8. Messages**

| ID | Key | Bangla | English |
|---|---|---|---|
| MSG-M03.05-01 | `core.location.import.ready` | তুলনা তৈরি: নতুন {new}, নাম বদল {renamed}, স্থান বদল {moved}, অনুপস্থিত {missing} | Comparison ready: new {new}, renamed {renamed}, moved {moved}, missing {missing} |
| MSG-M03.05-02 | `core.location.import.invalid` | {count}টি সারিতে ভুল আছে। ভুলের ফাইল নামিয়ে ঠিক করুন। | {count} rows have errors. Download the error file and fix them. |
| MSG-M03.05-03 | `core.location.import.applied` | Import সম্পন্ন হয়েছে | The import has been applied |
| MSG-M03.05-04 | `core.location.import.failed` | Import হয়নি, কিছুই বদলায়নি। কারণ: {reason} | The import failed; nothing was changed. Reason: {reason} |
| MSG-M03.05-05 | `core.location.import.busy` | আরেকটি import চলছে। শেষ হলে চেষ্টা করুন। | Another import is running. Try when it finishes. |
| MSG-M03.05-06 | `core.location.import.same_file` | এই ফাইলটি আগেই আপলোড হয়েছে | This file was already uploaded |

**9. Edge cases**

| Category | Case | Expected behaviour |
|---|---|---|
| Empty data | File with only the header | `invalid`: "কোনো সারি নেই" |
| Duplicates | Same file uploaded twice | MSG-M03.05-06 |
| Deleting a referenced record | A used village is "missing" from the new file | Not touched by the import (FR-M03.05-05) |
| Cancellation | Admin cancels a `ready` import | Status `cancelled`; nothing applied |
| Concurrency | Two admins press Apply | BR-M03.05-03: the second gets MSG-M03.05-05 |
| 7 days offline | Phones offline during an import | They fetch the changes when back (M03.06) |
| Module disabled | — | N/A |
| Permission removed | Admin loses `admin.location.import` while `ready` | Apply refused |
| Closed period | — | N/A |
| Mixed digits | Codes with Bangla digits in the CSV | Converted before matching |
| Very large values | 100,001 rows or 21 MB | Refused at upload; split the file by district |

**10. API:** admin action only (PG-D06 Import tab). Background jobs: `ValidateLocationImport`, `ApplyLocationImport` (queue `imports`, one worker).

**11. Audit events:** `core.location.import.uploaded`, `core.location.import.applied`, `core.location.import.failed`, `core.location.import.cancelled`, and per changed row `core.location.location.created`, `core.location.location.renamed`, `core.location.location.moved`.

**12. AI:** No.

**13. Acceptance criteria**

AC-M03.05-01. Given the sample file of BR-M03.05-01, when the admin applies it, then 212 villages are added, 3 are renamed, the 7 missing rows are unchanged, and `locations.version` increased by 1.

AC-M03.05-02 (negative). Given a file in which one row's parent code does not exist, when validated, then the status is `invalid`, the error file names that row, and Apply is not offered.

AC-M03.05-03 (failure). Given a database error in the middle of applying, when the job fails, then no row of the file is in the database and the status is `failed`.

---

### M03.06 · Dependent dropdown and search API

**M03.06 · Dependent dropdown and search API · MS1 · Core · M03 (`core.location`) · depends on M03.01–M03.04, M04.05 · table `locations`; device cache · no entity type**

**1. Description and user story**

The location picker (PG-A12) and every address field use one API: children of a location, search by name, and download of changes for offline use.

As a data-entry worker, I want to type the first letters of a village and pick it so that I can save a party's address quickly, even offline. Example: typing "চর" shows "চরপাড়া, <sample union>, <pilot upazila>".

**2. Input fields**

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `q` | খুঁজুন / Search | string | Y (search) | 1–50 characters after BR-TXT-01; at least 1 Bangla or 2 Latin characters (§3.0.4) | — | — | Query only | Y (cached data) |
| `type` | স্তর / Level | select | N | A location type | All picker levels | — | Query only | Y |
| `within` | এর মধ্যে / Within | uuid | N | An active location | — | — | Query only | Y |
| `parent_id` | উপরের এলাকা / Parent | uuid | Y (children) | Any location | — | — | Query only | Y |
| `since_seq` | — | integer | Y (changes) | ≥ 0 | 0 | — | Query only | N |

**3. Workflow and functional requirements**

1. PG-A12 opens with a search box and the drill-down list; the starting level is the division list, or the user's own upazila if the form has one.
2. Typing searches (debounced 300 ms). Online: server search. Offline: search in the device cache.
3. Choosing a row returns the ID and the display label to the calling form.

Device cache:

1. The app ships with levels 1–3 (FR-M03.01-01).
2. During the first full download of a business, the app fetches the bundle of the business's upazila; the picker fetches another upazila's bundle the first time the user opens it online.
3. Each sync pull compares `locations.version` in the `config` block; if it changed, the app calls `/locations/changes` and applies them.

FR-M03.06-01. The search shall normalize the query (BR-TXT-01, digit conversion, lower case for Latin) and match `name_bn` and `name_en` by prefix and by trigram similarity ≥ 0.3 [PROPOSED].

FR-M03.06-02. The search shall rank exact matches first, then prefix matches, then by similarity, then by level (higher levels first), and return at most `limit` (default 20, maximum 50) rows, each with its display label.

FR-M03.06-03. The search shall return `active` rows and, for the requesting user only, their own `proposed` rows.

FR-M03.06-04. `/locations/changes` shall return every row with `change_seq` greater than `since_seq`, including merged and retired rows with `replaced_by_id`, ordered by `change_seq`, with `next_since_seq`.

FR-M03.06-05. The app's offline search shall use the same normalization and ranking as the server (shared test vectors, M04.05).

FR-M03.06-06. The search shall answer within 300 ms at the 95th percentile with the full village list loaded [PROPOSED; DISC-09].

**4. Business rules**

BR-M03.06-01. Worked ranking example, query "চর" within `<pilot upazila>`: "চর" (a village with exactly that name, exact) → "চরপাড়া" (prefix) → "চর ভবানীপুর" (prefix) → "উত্তর চর" (similarity 0.4).

BR-M03.06-02. Rate limit: 60 search calls per minute per user.

BR-M03.06-03. Bundle size budget for one upazila: ≤ 500 KB compressed [PROPOSED].

**5. Ledger and stock effect:** None.

**6. Status flow:** No status of its own.

**7. Permissions:** Any signed-in user.

**8. Messages**

| ID | Key | Bangla | English |
|---|---|---|---|
| MSG-M03.06-01 | `core.location.search.none` | কিছু পাওয়া যায়নি | Nothing found |
| MSG-M03.06-02 | `core.location.search.offline_partial` | Internet নেই। শুধু ফোনে থাকা এলাকা খোঁজা হচ্ছে। | No internet. Searching only the areas saved on this phone. |
| MSG-M03.06-03 | `core.location.bundle.needed` | এই উপজেলার গ্রামের তালিকা আনতে একবার internet লাগবে | Internet is needed once to get this upazila's villages |
| MSG-M03.06-04 | `core.location.changed_notice` | এই এলাকাটি বদলেছে: এখন "{new_label}" | This area has changed: now "{new_label}" |

**9. Edge cases**

| Category | Case | Expected behaviour |
|---|---|---|
| Empty data | No match | MSG-M03.06-01 with "আমার গ্রাম নেই" |
| Duplicates | Two villages with the same name in different unions | Both shown with their union in the label |
| Deleting a referenced record | A cached village is merged | The changes feed marks it merged; the picker hides it; forms that show it display MSG-M03.06-04 |
| Cancellation | User closes the picker | Form unchanged |
| Concurrency | Changes arrive while the picker is open | Applied after it closes |
| 7 days offline | Search for a village in an uncached upazila | MSG-M03.06-02 and MSG-M03.06-03 |
| Module disabled | — | N/A |
| Permission removed | — | N/A |
| Closed period | — | N/A |
| Mixed digits | "ওয়ার্ড 3" finds "৩ নং ওয়ার্ড" | Digits are converted before matching |
| Very large values | `q` of 51 characters | `core.validation.max_length` |

**10. API**

```
GET /locations/search?q=চর&within=…u990101&limit=20
← 200 [ { "id": "…v001", "type": "village", "name_bn": "চরপাড়া", "label_bn": "চরপাড়া, <sample union>, <pilot upazila>, <sample district>", "status": "active" } ]

GET /locations/changes?since_seq=10450&limit=1000
← 200 { "rows": [ { "id": "…v077", "status": "active", "name_bn": "নতুন চর", "parent_id": "…n01", "change_seq": 10451, "replaced_by_id": null } ],
        "next_since_seq": 10451, "has_more": false }

GET /locations/bundle?within=…u990101
← 200 (gzip) { "locations_version": 37, "max_change_seq": 10451, "rows": [ … unions, pourashavas, wards, villages, mahallas … ] }
Errors: VALIDATION_FAILED, RATE_LIMITED
```

**11. Audit events:** None (reads).

**12. AI:** Not used in R1: no R1 AI draft has a location field, and a new party from a draft is prefilled with the name only (FR-M36.02-14).

**13. Acceptance criteria**

AC-M03.06-01. Given villages "চর", "চরপাড়া" and "উত্তর চর" in `<pilot upazila>`, when the user searches "চর", then they are returned in that order.

AC-M03.06-02 (offline). Given the upazila bundle is cached and the phone is offline, when the user searches "চরপা", then "চরপাড়া" is found within 1 second on the reference phone (FR-UI-10).

AC-M03.06-03. Given an admin merged village A into B, when a phone with `since_seq` before the merge calls `/locations/changes`, then A is returned with status `merged` and `replaced_by_id` = B.

AC-M03.06-04 (negative). Given a query of 51 characters, when searched, then `VALIDATION_FAILED` is returned.

---

### M03.07 · Propose a new village; admin approves or merges

**M03.07 · New village proposal → admin approve or merge · MS1 · Core · M03 (`core.location`) · depends on M03.04, M03.06, M24 (PG-D07) · tables `locations` (status `proposed`), `location_proposals` · no entity type**

**1. Description and user story**

A user who cannot find a village or mahalla proposes it. It can be used at once by that user's businesses and profile; an admin later approves it, merges it into an existing one, or rejects it (Plan §5).

As a farmer whose village is missing, I want to add it so that I can still save my plot's address. Example: রহিম proposes "নতুন চর" under `<sample union>` while offline in the field; he uses it for a plot at once.

**2. Input fields**

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `id` | — (app) | uuid | Y | UUIDv7 from the client (also the new location's ID) | — | Platform | `locations.id`; `location_proposals.location_id` | Y |
| `type` | ধরন / Kind | select | Y | `village` or `mahalla` | `village` | — | `locations.type` | Y |
| `parent_location_id` | কোন ইউনিয়ন বা ওয়ার্ডে / In which union or ward | uuid | Y | Village: an `active` union or ward; mahalla: an `active` ward | The level chosen in the picker | — | `locations.parent_id`, `location_proposals.parent_location_id` | Y |
| `name_bn` | গ্রামের নাম / Village name | string | Y | As the admin form | Text typed in the search box | User's own pending proposals under the same parent | `locations.name_bn` | Y |
| `name_en` | ইংরেজিতে (ঐচ্ছিক) / In English (optional) | string | N | ≤ 100 Latin characters | — | — | `locations.name_en` | Y |
| `lat`, `lng` | এখানকার অবস্থান / Location here | decimal | N | M03.08 | — | — | `locations.lat`, `lng` | Y |

**3. Workflow and functional requirements**

App (PG-A12):

1. The user taps "আমার গ্রাম নেই". The app shows up to 5 similar names under the same parent ("এটা কি আপনার গ্রাম?"), from the cache or server.
2. "না, নতুন গ্রাম যোগ করি" → the form → save. The app stores the location locally as `proposed` and queues a sync op (entity `location_proposal`, action `create`). The form that opened the picker receives the new location at once.
3. At sync the server creates the `locations` row (status `proposed`, `source = user_proposal`) and the `location_proposals` row (`pending`).

Admin (PG-D07):

1. Queue of pending proposals, oldest first: name, parent path, proposer (name, masked number), how many records use it, similar existing names (trigram ≥ 0.4 in the same upazila), map pin if GPS exists.
2. Approve (names may be corrected): location `active`, proposal `approved`.
3. Merge: choose the existing location → proposed row `merged` with `replaced_by_id`; proposal `merged`.
4. Reject: note required → proposed row `retired` with `replaced_by_id` = its parent; proposal `rejected`.
5. NTF-06 in-app to the proposer with the result.

FR-M03.07-01. The system shall make a proposed location usable immediately by the proposer, in the proposer's profile and in the businesses where the proposer is a member, and invisible to other users until approved.

FR-M03.07-02. The system shall accept a proposal offline through sync and treat a repeated op as a replay (FR-ID-03).

FR-M03.07-03. The system shall return the user's existing pending proposal, instead of a new one, when the same user proposes the same normalized name under the same parent.

FR-M03.07-04. On merge or reject, the system shall not rewrite records that refer to the proposed location; they resolve through `replaced_by_id` (M03.09).

FR-M03.07-05. The system shall refuse a sixth proposal by the same user on the same Dhaka date [PROPOSED].

**4. Business rules**

BR-M03.07-01. Members of the proposer's businesses who see a record with a proposed location see its name with the label "প্রস্তাবিত".

BR-M03.07-02. Approval keeps the same ID, so no record changes.

BR-M03.07-03. Example: "নতুন চর" is used by 1 plot and 2 parties of "রহিম খামার". The admin merges it into "চর নতুনপাড়া". The plot and parties still store `…v077`; every screen now shows "চর নতুনপাড়া".

**5. Ledger and stock effect:** None.

**6. Status flow**

`locations.status` for proposals: see §3.3.0 (`proposed` → `active`, `merged`, `retired`).

`location_proposals.status`:

| From | To | Who | Condition | Side effects |
|---|---|---|---|---|
| (new) | `pending` | User | Valid proposal | Location `proposed` |
| `pending` | `approved` | Admin | — | Location `active`; NTF-06 |
| `pending` | `merged` | Admin | Target chosen | Location `merged`; NTF-06 |
| `pending` | `rejected` | Admin | Note 10–250 characters | Location `retired`; NTF-06 |

**7. Permissions:** any signed-in user may propose. Admin: `admin.location_proposal.view`, `admin.location_proposal.approve`.

**8. Messages**

| ID | Key | Bangla | English |
|---|---|---|---|
| MSG-M03.07-01 | `core.location.proposal.similar` | এটা কি আপনার গ্রাম? | Is this your village? |
| MSG-M03.07-02 | `core.location.proposal.saved` | "{name}" যোগ হয়েছে। যাচাইয়ের পরে সবার জন্য চালু হবে। | "{name}" has been added. It becomes available to everyone after checking. |
| MSG-M03.07-03 | `core.location.proposal.approved` | আপনার প্রস্তাবিত "{name}" অনুমোদিত হয়েছে | Your proposed "{name}" has been approved |
| MSG-M03.07-04 | `core.location.proposal.merged` | "{name}" এখন "{target}" নামে দেখানো হবে | "{name}" will now be shown as "{target}" |
| MSG-M03.07-05 | `core.location.proposal.rejected` | "{name}" গ্রহণ করা যায়নি: {note}। এলাকাটি আবার বেছে নিন। | "{name}" was not accepted: {note}. Please choose the area again. |
| MSG-M03.07-06 | `core.location.proposal.limit` | আজ আর নতুন গ্রাম যোগ করা যাবে না | You cannot add more villages today |

**9. Edge cases**

| Category | Case | Expected behaviour |
|---|---|---|
| Empty data | Name empty | `core.validation.required` |
| Duplicates | Same user proposes "নতুন চর" twice offline | FR-M03.07-03 at sync: the second op returns the first location; the app replaces its local ID through the response (`record.id`) |
| Duplicates | Two users propose the same village | Two proposals; the admin approves one and merges the other into it |
| Deleting a referenced record | Rejecting a proposal used by records | Records resolve to the parent union or ward; editing them asks for a new choice |
| Cancellation | User cancels the proposal form | Nothing saved |
| Concurrency | Two admins act on the same proposal | Row lock; the second gets `INVALID_TRANSITION` |
| 7 days offline | Proposal made on day 1, plot saved with it on day 2, both synced on day 7 | The proposal op is sent first (order safety); both applied |
| Module disabled | — | N/A |
| Permission removed | Proposer removed from the business that used it | The location stays; that business's members still see it on the records |
| Closed period | — | N/A |
| Mixed digits | "চর ২" | Stored as typed after normalization |
| Very large values | 101-character name | `core.validation.max_length` |

**10. API**

```
POST /sync/push  (op)  entity "location_proposal", action "create"
payload { "id": "0193f3aa-…-v077", "type": "village", "parent_location_id": "…n01", "name_bn": "নতুন চর", "lat": "24.861234", "lng": "89.381234" }
result  { "status": "applied", "record": { "id": "…v077", "status": "proposed" } }

POST /location-proposals                         token (online form; same payload)
← 201 { "location": { "id": "…v077", "status": "proposed", "label_bn": "নতুন চর, <sample union>, …" }, "proposal": { "id": "…lp1", "status": "pending" } }
GET /me/location-proposals                       token
Errors: VALIDATION_FAILED, RATE_LIMITED
```

The sync op carries the `business_id` of the business selected on the phone; it is used for routing only, because locations are platform data.

**11. Audit events:** `core.location.proposal.created`, `core.location.proposal.approved`, `core.location.proposal.merged`, `core.location.proposal.rejected`.

**12. AI:** No.

**13. Acceptance criteria**

AC-M03.07-01 (offline). Given রহিম is offline, when he proposes "নতুন চর" and saves a plot in it, then both are on the phone; after sync the location is `proposed`, the plot refers to it, and another user cannot find it.

AC-M03.07-02. Given the proposal is merged into "চর নতুনপাড়া", when রহিম opens the plot, then the address shows "চর নতুনপাড়া" and the plot's stored `location_id` is unchanged.

AC-M03.07-03 (negative). Given রহিম made 5 proposals today, when he submits a sixth online, then MSG-M03.07-06 is shown and nothing is saved.

---

### M03.08 · GPS coordinate (optional)

**M03.08 · GPS coordinate (optional) · MS1 · Core · M03 (`core.location`) · depends on M03.06 · tables `locations` (`lat`, `lng`), `businesses` and `assets` (`lat`, `lng`, additions), `location_proposals` · no entity type**

**1. Description and user story**

A user may capture the phone's GPS position for a business, a plot (M05.02, Part 3) or a proposed village, and the picker may suggest the nearest villages. Admins may store a centre point for any location. GPS is always optional.

As a farmer, I want to save where my plot is so that I can find it on a map later. Example: রহিম stands in his plot and taps "এখানকার অবস্থান"; the app saves 24.861234, 89.381234.

**2. Input fields**

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `lat` | অক্ষাংশ / Latitude | decimal(9,6) | N | 20.500000–26.700000 [PROPOSED] | — | — | Column on the owning table | Y |
| `lng` | দ্রাঘিমাংশ / Longitude | decimal(9,6) | N | 88.000000–92.700000 [PROPOSED] | — | — | Column on the owning table | Y |
| `accuracy_m` | — (from the phone) | integer | N | ≥ 0 | — | — | Not stored; used for the warning | Y |

`lat` and `lng` are always both set or both empty.

**3. Workflow and functional requirements**

1. A form shows "এখানকার অবস্থান নিন". On the first tap the app explains why and asks the Android location permission.
2. The app reads one fix (timeout 20 seconds). If accuracy is worse than 100 m it shows MSG-M03.08-02 with "আবার চেষ্টা" and "এটাই রাখুন" [PROPOSED].
3. In the picker, if a fix is available, the app suggests up to 3 active villages in the cached upazila whose centre points are within 5 km, nearest first (haversine distance) [PROPOSED].

FR-M03.08-01. The app shall request location permission only when the user taps the GPS button, never at start-up.

FR-M03.08-02. The system shall refuse coordinates outside the bounds, or only one of the pair, with `VALIDATION_FAILED`.

FR-M03.08-03. The system shall store coordinates with 6 decimals and show them with 5.

FR-M03.08-04. A captured coordinate shall never change the record's `location_id` by itself; the user chooses the area.

**4. Business rules**

BR-M03.08-01. Distance formula: d = 2R·asin(√(sin²(Δφ/2) + cos φ₁·cos φ₂·sin²(Δλ/2))), R = 6,371 km. Example: from 24.861234, 89.381234 to a village centre at 24.880000, 89.390000 → Δφ = 0.018766°, Δλ = 0.008766° → d ≈ 2.27 km, so it is suggested.

BR-M03.08-02. GPS is personal data when tied to a person's plot or home [UNVERIFIED, AUD A-04; OI-43]. It is not shown outside the business and is excluded from platform reports.

**5. Ledger and stock effect:** None.

**6. Status flow:** No status.

**7. Permissions:** the permission of the form that owns the record (for example `core.business.profile.update`, or the plot permission in Part 3). Admin centre points: `admin.location.update`.

**8. Messages**

| ID | Key | Bangla | English |
|---|---|---|---|
| MSG-M03.08-01 | `core.location.gps.why` | জমি বা ব্যবসার জায়গা মনে রাখতে ফোনের অবস্থান লাগবে। শুধু আপনি চাইলে নেওয়া হবে। | The phone's location is needed to remember where the plot or business is. It is taken only when you ask. |
| MSG-M03.08-02 | `core.location.gps.low_accuracy` | অবস্থান প্রায় {meters} মিটার এদিক-ওদিক হতে পারে। খোলা জায়গায় গিয়ে আবার চেষ্টা করুন। | The location may be off by about {meters} metres. Try again in an open place. |
| MSG-M03.08-03 | `core.location.gps.denied` | অবস্থানের অনুমতি দেওয়া হয়নি। চাইলে সেটিংস থেকে চালু করুন। | Location permission was not given. You can turn it on in Settings. |
| MSG-M03.08-04 | `core.location.gps.out_of_bounds` | এই অবস্থান বাংলাদেশের বাইরে মনে হচ্ছে | This location seems to be outside Bangladesh |
| MSG-M03.08-05 | `core.location.gps.nearby` | কাছের গ্রাম | Villages nearby |

**9. Edge cases**

| Category | Case | Expected behaviour |
|---|---|---|
| Empty data | No GPS taken | Fields stay empty; nothing required |
| Duplicates | Button tapped twice | The second fix replaces the first before save |
| Deleting a referenced record | — | N/A: coordinates refer to nothing |
| Cancellation | User clears the coordinates | Both set to NULL on save |
| Concurrency | Two devices set a plot's GPS | Follows the record's `version` rule (FR-ID-05) |
| 7 days offline | GPS in the field without internet | Works (GPS needs no internet); saved with the record |
| Module disabled | — | N/A |
| Permission removed | Android permission revoked later | MSG-M03.08-03 on the next tap |
| Closed period | — | N/A |
| Mixed digits | Coordinates typed by an admin with Bangla digits | Converted |
| Very large values | lat 91.0 | MSG-M03.08-04 |

**10. API:** no endpoint of its own; `lat` and `lng` are fields of `POST/PATCH /businesses`, the plot API (Part 3) and the proposal op (M03.07), all as strings: `"lat": "24.861234"`.

**11. Audit events:** part of the owning record's update event (masked to 3 decimals in the audit log [PROPOSED]).

**12. AI:** No.

**13. Acceptance criteria**

AC-M03.08-01 (offline). Given no internet, when রহিম captures GPS on the plot form and saves, then the plot holds the coordinates and they reach the server at sync.

AC-M03.08-02 (negative). Given an admin enters lat 91.000000, when saving, then MSG-M03.08-04 is shown.

AC-M03.08-03. Given a fix at 24.861234, 89.381234 and a village centre 2.27 km away, when the picker opens, then that village is in the "কাছের গ্রাম" list.

---

### M03.09 · Administrative changes with version

**M03.09 · Administrative changes: new, moved and merged areas (with version) · MS1 · Core · M03 (`core.location`) · depends on M03.01–M03.05 · table `locations` (`status`, `valid_from`, `valid_to`, `replaced_by_id`, `change_seq`) · no entity type**

**1. Description and user story**

Areas change: new upazilas are created, unions move, pourashavas become city corporations, villages merge. The system records each change so that old addresses and reports still work (MOD M03 rule) [PROPOSED handling, OI-39].

As an operations admin, I want to merge two unions as the gazette says so that new entries use the new union and old records still show correctly. Example (sample): Union A is merged into Union B from 1 July 2026.

**2. Input fields** (PG-D06 change actions)

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `action` | পরিবর্তন / Change | select | Y | `rename`, `move`, `merge`, `split`, `retire`, `restore` | — | — | Decides the steps | N |
| `target_id` | কোন এলাকায় একত্র / Merge into | uuid | Y for merge | An `active` location of the same type | — | — | `replaced_by_id` | N |
| `new_parent_id` | নতুন উপরের এলাকা / New parent | uuid | Y for move | Allowed parent type | — | — | `parent_id` | N |
| `move_children` | নিচের এলাকাগুলোও সরাও / Move child areas too | bool | Y for merge | `true` or `false` only [PROPOSED] | true | — | Children's `parent_id` | N |
| `successors[]` | নতুন এলাকাগুলো / New areas | list | Y for split | 2 or more new locations of the same type (admin form) | — | — | New rows | N |
| `effective_date` | কার্যকর তারিখ / Effective date | date | Y | A valid date, not later than today in Asia/Dhaka (BR-DATE-01) [PROPOSED] | Today | — | `valid_from` (new rows), `valid_to` = effective date − 1 (old rows) | N |
| `reason` | কারণ বা গেজেট / Reason or gazette ref | string | Y | 5–250 characters | — | — | Audit | N |

**3. Workflow and functional requirements**

| Action | Steps (one transaction) |
|---|---|
| Rename | Update `name_bn` and/or `name_en`; old names kept in the audit log |
| Move | Update `parent_id`; recompute the subtree's paths (BR-M03-03) |
| Merge | Source: status `merged`, `valid_to`, `replaced_by_id` = target; if `move_children`, children move under the target |
| Split | Create the successors (`valid_from`); source: status `retired`, `valid_to`, `replaced_by_id` NULL; the admin then moves each child to a successor (move action or import) |
| Retire | Status `retired`, `valid_to`; `replaced_by_id` optional |
| Restore | Only a `retired` row with `replaced_by_id` NULL: status `active`, `valid_to` cleared |

FR-M03.09-01. The system shall never delete a location or rewrite records that refer to it.

FR-M03.09-02. The system shall resolve a referenced location for display through `replaced_by_id` until it reaches an `active` row, and show MSG-M03.06-04 on detail screens when the stored and current locations differ.

FR-M03.09-03. Pickers shall show only `active` rows (and the user's own `proposed` rows).

FR-M03.09-04. When a user edits a record whose location is `retired` with no successor, the form shall require a new choice before saving.

FR-M03.09-05. Reports that group by area shall group by the resolved current location and its current path [PROPOSED, OI-39].

FR-M03.09-06. Every change shall set `change_seq` on all affected rows, including children whose path changed.

FR-M03.09-07. The system shall refuse a merge into a location that is itself `merged` or `retired`, and a merge that would create a cycle of `replaced_by_id`.

**4. Business rules**

BR-M03.09-01. Worked example (sample): Union A (12 villages, used by 30 parties) merges into Union B from 1 July 2026 with `move_children = true`. Result: A is `merged`, `valid_to` 30 June 2026, `replaced_by_id` = B; the 12 villages are now under B (paths updated); the 30 parties still point to their villages, so their labels now read "…, Union B, …". A party that pointed to Union A itself shows Union B through `replaced_by_id`.

BR-M03.09-02. Chains are followed to at most 10 steps; a longer chain is a data error reported to admins.

BR-M03.09-03. `valid_from` and `valid_to` record the legal dates; the change takes effect in the system when saved [PROPOSED].

**5. Ledger and stock effect:** None. Ledger rows do not store locations.

**6. Status flow:** the location status table in §3.3.0 is the master table.

**7. Permissions:** `admin.location.update` (Super, Operations).

**8. Messages**

| ID | Key | Bangla | English |
|---|---|---|---|
| MSG-M03.09-01 | `core.location.change.done` | পরিবর্তন সংরক্ষিত হয়েছে। {count}টি এলাকা হালনাগাদ হয়েছে। | Change saved. {count} areas were updated. |
| MSG-M03.09-02 | `core.location.change.target_invalid` | যে এলাকায় একত্র করছেন সেটি সক্রিয় নয় | The area you are merging into is not active |
| MSG-M03.09-03 | `core.location.change.choose_again` | আগের এলাকাটি আর নেই। নতুন এলাকা বাছুন। | The earlier area no longer exists. Choose a new area. |
| MSG-M03.09-04 | `core.location.change.cycle` | এই একত্রীকরণে চক্র তৈরি হয় | This merge would create a loop |

**9. Edge cases**

| Category | Case | Expected behaviour |
|---|---|---|
| Empty data | Merge a union with no villages | Allowed; only the union changes |
| Duplicates | Same merge submitted twice | The second finds the source `merged` → `INVALID_TRANSITION` |
| Deleting a referenced record | Retire a village used by 40 records | Allowed; records keep it; FR-M03.09-04 on edit |
| Cancellation | Undo a merge | Not supported directly; the admin restores by a new move and a new location if needed [PROPOSED] |
| Concurrency | A phone saves a party with village V while V is being merged | The party is saved with V; it resolves to the target |
| 7 days offline | Phone offline for 7 days during a merge | Changes feed updates the cache; queued records keep their IDs and resolve after sync |
| Module disabled | — | N/A |
| Permission removed | — | Action refused |
| Closed period | — | N/A |
| Mixed digits | — | N/A |
| Very large values | Move an upazila with 400 villages | One transaction; 401 rows get a new `change_seq` |

**10. API:** admin actions only (PG-D06 "পরিবর্তন" menu on a location). Users see the effects through `/locations/changes`.

**11. Audit events:** `core.location.location.renamed`, `core.location.location.moved`, `core.location.location.merged`, `core.location.location.split`, `core.location.location.retired`, `core.location.location.restored`, each with the reason.

**12. AI:** No.

**13. Acceptance criteria**

AC-M03.09-01. Given the example in BR-M03.09-01, when the merge is saved, then Union A is `merged`, its 12 villages have parent B, and a party in one of those villages shows "Union B" in its address.

AC-M03.09-02 (negative). Given Union B is `retired`, when an admin merges Union A into B, then MSG-M03.09-02 is shown and nothing changes.

AC-M03.09-03. Given a party whose village was retired without a successor, when a user edits the party, then the form shows MSG-M03.09-03 and does not save until a new area is chosen.

---
### M03.10 · Location taken once and reused

**M03.10 · Location taken once and reused · MS1 · Core · M03 (`core.location`) · depends on M03.02, M03.06, M03.08, M01.03 · tables `users` (`location_id`), `user_addresses` (new), `businesses` (`location_id`), `parties` (`location_id`) · no entity type · added by the owner on 13 December 2026**

**1. Description and user story**

The person gives their district and upazila once, at sign-up. Every later form that needs an area starts from it, and the person changes it only where it differs. Saved addresses (home, shop, office) are picked with one tap at checkout and booking.

As a shop owner in Paba, Rajshahi, I want my area filled in when I open my business, add a customer, post an ad or order something, so that I don't type it again each time. Example: রহিম signs up with রাজশাহী / পবা. When he opens "রহিম ট্রেডার্স" the business area already shows "পবা, রাজশাহী" with a "বদলান" link, and he only types the business name.

**2. Input fields**

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `district` | জেলা / District | select | Y at sign-up | One of the 64 active districts (M03.01) | — | — | Resolved into `users.location_id` | Y |
| `upazila` | উপজেলা / সিটি কর্পোরেশন · Upazila / City Corporation | select (dependent) | Y at sign-up | An active upazila, thana or city corporation under the chosen district (M03.02, M03.06); free text is not accepted | — | — | `users.location_id` (upazila level, or lower if the person adds union and village later) | Y |
| `label` | নাম / Label | select + text | Y per saved address | বাসা, দোকান, অফিস or own label, 1–30 characters [PROPOSED] | বাসা | Per user | `user_addresses.label` | Y |
| `address_line` | ঠিকানা / Address | text | N for the profile, Y for delivery | 5–300 characters | — | — | `user_addresses.address_line` | Y |
| `is_default` | মূল ঠিকানা / Default | toggle | N | Exactly one default per user | First saved address | Per user | `user_addresses.is_default` | Y |

**3. Workflow and functional requirements**

1. Sign-up (PG-W01, PG-A03) asks district, then upazila from that district's list. "তালিকায় না পেলে সবচেয়ে কাছেরটা বাছুন" sits under it; the person may add union and village later in the profile (M03.07 proposals).
2. Each form below opens with the area filled in and a "বদলান" link or an "অন্য ঠিকানা" choice.

| Where | Filled in from | Can change |
|---|---|---|
| New business (PG-W02, PG-A11, M02.01) | The owner's profile area | Yes, per business |
| New customer or supplier (M10.01) | The business area (district and upazila only) | Yes |
| Seller's own district for sale area and delivery tier (M15.13, M19.08) | The business area | Only by changing the business area |
| Service provider's work area (M81.03) | The business area | Yes, more areas can be added |
| Ad posting (M80.02) | The profile area | Yes, per ad |
| Checkout (M17.02) and service booking (M81.04) | The default saved address; the list of saved addresses above the fields | Yes: pick another saved one or "অন্য ঠিকানা" |
| Shop, ads and services search (M16.06, M80.04, M81.05) | The profile area (signed in) or the district picked in the top bar | Yes: "সব জেলা" shows the whole country |

FR-M03.10-01. The system shall take district and upazila at sign-up from M03 lists and store the upazila's `location_id` on the user; it shall not accept a typed upazila name.

FR-M03.10-02. Each form in the table above shall pre-fill its area from the stated source and show where it came from ("আপনার ঠিকানা থেকে নেওয়া").

FR-M03.10-03. A change made on one form shall change only that record. It shall not change the profile area unless the person ticks "আমার মূল ঠিকানাও বদলান" [PROPOSED].

FR-M03.10-04. Checkout and booking shall list the person's saved addresses with the default one chosen; picking one shall fill district, upazila and address line, and every field stays editable. A new address typed there may be saved with one tick.

FR-M03.10-05. GPS stays optional and follows M03.08: permission is asked only when the person taps "এখানকার অবস্থান নিন", and a coordinate never changes the chosen district or upazila (FR-M03.08-04).

FR-M03.10-06. Public pages (ads, shop listings, seller and provider pages) shall show only district and upazila, and for ads the area text the poster typed. The full address line and GPS shall be shown only to the seller or provider of that order or booking, and only while it is open plus 30 days [PROPOSED].

**4. Business rules**

BR-M03.10-01. Pre-filled values are suggestions copied at the moment the form opens; later changes to the profile do not move existing businesses, parties, ads or orders.

BR-M03.10-02. When M03.09 merges or moves an area, every stored `location_id` follows the version rules of M03.09; saved addresses are treated like party addresses.

BR-M03.10-03. A saved address line is personal data (M26.06). It is not used in platform reports; reports use district and upazila only.

**5. Ledger and stock effect:** None.

**6. Status flow:** No status. A saved address can be deleted; a delivered order keeps a copy of the address it used.

**7. Permissions:** the person's own profile (`core.user.profile.update`); business area `core.business.profile.update`; party area the party permission (M10).

**8. Messages**

| Code | Bangla | English |
|---|---|---|
| MSG-M03.10-01 | এই জেলার তালিকা থেকে উপজেলা বাছুন। | Pick an upazila from this district's list. |
| MSG-M03.10-02 | আপনার ঠিকানা থেকে নেওয়া | Taken from your address |
| MSG-M03.10-03 | পুরো ঠিকানা শুধু বিক্রেতা বা সেবাদাতা দেখবে, এই অর্ডার বা বুকিংয়ের কাজে। | Only the seller or service provider sees the full address, for this order or booking. |

**9. Edge cases**

| Case | Input | Expected |
|---|---|---|
| Upazila not in the list | A new upazila not yet imported | Person picks the nearest; admin adds it through M03.09; the person can change later |
| District changed after upazila | District → Naogaon while upazila is Paba | Upazila clears and its list reloads |
| No saved address | First order | Fields filled from the profile area, address line empty |
| Signed out | Shop or services | Top-bar district (M16.06) is used; nothing is saved |

**10. API:** `GET /me` returns the profile area; `GET/POST/PATCH/DELETE /me/addresses` for saved addresses; forms read their defaults from these.

**11. Audit events:** `core.user.address.created`, `core.user.address.updated`, `core.user.address.deleted`.

**12. AI:** No.

**13. Acceptance criteria**

AC-M03.10-01. Given রহিম signed up with রাজশাহী / পবা, when he opens a new business, then its area shows "পবা, রাজশাহী" and saving without changes stores that `location_id`.

AC-M03.10-02. Given two saved addresses (বাসা in ঢাকা, দোকান in নওগাঁ), when রহিম picks দোকান at checkout, then district, upazila and address line change to the দোকান address and the delivery charges are worked out again.

AC-M03.10-03 (negative). Given district রাজশাহী, when the request sends upazila "মিরপুর", then MSG-M03.10-01 is shown and nothing is saved.

---
## 3.4 M04 · Master Data (`core.master`)

| Item | Value |
|---|---|
| Release and milestone | R1 · MS1 (all six sub-modules) |
| Actors | Platform admins (Content, Rollout) manage the platform lists; every business uses them and may add its own items and varieties |
| Depends on | M03 Location (regional unit values) |
| Tables | Shared: `items` (`attributes` JSONB), `entity_types`, `field_definitions`. Step 4: `units`, `unit_conversions`, `product_categories`, `accounts` (categories, owned by M13). System: `business_type_templates`. |
| Entity types | Item field definitions use entity `item` with `type_key` = `item_type` (`crop`, `crop_variety`, `input`, `goods`, `service`) |
| Module rule | A new vertical adds its own master set (categories, খাত, units). Core tables get no vertical-specific column (MOD M04 rule). |
| Switch off | Never (always on) |

### M04.01 · Crop, variety and season

**M04.01 · Crop, variety, season (agriculture set) · MS1 · Core · M04 (`core.master`) · depends on M04.02, M04.03 · tables `items` (types `crop`, `crop_variety`), `field_definitions` (`operation/crop_cycle/season` options) · entity `item/crop`, `item/crop_variety`**

**1. Description and user story**

The platform keeps a catalogue of crops and their varieties, and the list of seasons. A business uses catalogue crops and may add its own varieties [ASSUMPTION — OI-24]. The full catalogue source is open (OI-24); §5.6 has the sample.

As a farmer, I want to pick "ধান → ব্রি ধান ২৯" when I start a crop cycle so that my yield reports group correctly. Example: রহিম adds the local variety "কালিজিরা (স্থানীয়)" under ধান because it is not in the list.

**2. Input fields**

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `id` | — | uuid | Y | UUIDv7 (client for business varieties) | — | Platform | `items.id` | Y (business) |
| `item_type` | ধরন / Kind | select | Y | `crop` or `crop_variety`; businesses may create only `crop_variety` [PROPOSED, OI-41] | `crop_variety` | — | Column | Y |
| `parent_id` | ফসল / Crop | uuid | Y for variety | A `crop` from the catalogue or this business | — | — | Column | Y |
| `name_bn` | নাম / Name | string | Y | 1–120 characters after BR-TXT-01 | — | Catalogue: unique per type (database); business: BR-M04.02-04 | Column | Y |
| `name_en` | ইংরেজি নাম / English name | string | N (Y for catalogue rows) | ≤ 120 | — | — | Column | Y |
| `catalog_key` | — (admin) | string | Y for catalogue rows | `^[a-z][a-z0-9_]*$`, ≤ 40, never renamed | — | Catalogue | Column (addition) | N |
| `category_id` | — | uuid | Y | Category `crop` | `crop` | — | Column | Y |
| `base_unit_id` | মূল একক / Base unit | unit | Y | Dimension `mass` | `kg` | — | Column | Y |
| `attributes.seasons` | কোন মৌসুমে হয় / Seasons grown | multi_select | N | Options `rabi`, `kharif1`, `kharif2` | — | — | JSONB step 2 (field definition added) | Y |
| `attributes.duration_days` | জীবনকাল (দিন) / Days to harvest | integer | N (variety) | 20–400 | — | — | JSONB step 2 (added) | Y |

Season list (`field_definitions` row `operation / crop_cycle / season`, options): values `rabi`, `kharif1`, `kharif2` are fixed keys (Plan rule 20); admins may edit only their labels.

**3. Workflow and functional requirements**

Admin (PG-D08): add or edit catalogue crops and varieties; archive; edit season labels (PG-D13).

App and web: the crop picker (crop cycle form M06.01, harvest, sale) lists crops, then varieties under the chosen crop, catalogue and business rows together. "নতুন জাত যোগ" opens a short form (name, optional days to harvest); offline allowed.

FR-M04.01-01. The system shall show catalogue crops and varieties to every business, plus the business's own varieties, in one list sorted by BR-M03-06.

FR-M04.01-02. The system shall let a business create a `crop_variety` under any crop, and shall not let it create a `crop` [PROPOSED, OI-41].

FR-M04.01-03. The system shall provide a helper `season_for(date)` used as the default season in forms: 16 October–15 March `rabi`; 16 March–15 July `kharif1`; 16 July–15 October `kharif2` [PROPOSED, OI-47].

FR-M04.01-04. For crops whose catalogue key is `rice` (and their varieties), season labels shall show the rice season name: "রবি (বোরো)", "খরিফ-১ (আউশ)", "খরিফ-২ (আমন)" [PROPOSED, OI-47].

FR-M04.01-05. The season-year label shall be the start year for `kharif1` and `kharif2`, and "start year–next year" for `rabi`. Example: a rabi cycle starting 9 December 2026 → "রবি ২০২৬-২৭"; an aman cycle starting 20 July 2026 → "খরিফ-২ (আমন) ২০২৬".

**4. Business rules**

BR-M04.01-01. Base unit for every crop is kg; the business setting `crop_display_unit` (default মণ) decides how quantities are shown (M04.03).

BR-M04.01-02. A variety inherits the crop's category and base unit; they cannot differ.

BR-M04.01-03. A catalogue crop or variety is used by a business through the catalogue reference rule (BR-M04.02-03).

**5. Ledger and stock effect:** None.

**6. Status flow** (`items.status`, master table for M04.01 and M04.02)

| From | To | Who | Condition | Side effects |
|---|---|---|---|---|
| (new) | `active` | Admin (catalogue) or business user | Valid | — |
| `active` | `archived` | Admin or business Owner/Manager | — | Hidden from pickers; history unchanged |
| `archived` | `active` | Same | No active item with the same normalized name and type in the scope | Back in pickers |

**7. Permissions**

| Key | Label (BN / EN) | Owner | Manager | Data entry | Viewer |
|---|---|---|---|---|---|
| `core.master.item.view` | পণ্য ও ফসল দেখা / View items and crops | ✓ | ✓ | ✓ | ✓ |
| `core.master.item.create` | পণ্য বা জাত যোগ / Add items or varieties | ✓ | ✓ | ✓ | — |
| `core.master.item.update` | পণ্য বদল বা আর্কাইভ / Edit or archive items | ✓ | ✓ | — | — |

Admin: `admin.master.view` (Super, Operations, Support, Content), `admin.master.create` and `admin.master.update` (Super, Content).

**8. Messages**

| ID | Key | Bangla | English |
|---|---|---|---|
| MSG-M04.01-01 | `core.master.variety.added` | "{name}" জাত যোগ হয়েছে | Variety "{name}" added |
| MSG-M04.01-02 | `core.master.variety.parent_required` | কোন ফসলের জাত তা বাছুন | Choose the crop this variety belongs to |
| MSG-M04.01-03 | `core.master.crop.business_not_allowed` | নতুন ফসল যোগ করা যায় না; জাত যোগ করুন বা সাহায্যে জানান | New crops cannot be added; add a variety or tell support |

**9. Edge cases**

| Category | Case | Expected behaviour |
|---|---|---|
| Empty data | A crop with no variety | Picker allows the crop alone |
| Duplicates | Two staff add "কালিজিরা" offline | Both accepted; the second is flagged `duplicate_name` (BR-M04.02-04) |
| Deleting a referenced record | Admin archives a catalogue variety used by businesses | Hidden from new pickers; existing records keep it |
| Cancellation | User closes the new-variety form | Nothing saved |
| Concurrency | Admin edits a catalogue variety while a business adopts it | The adoption copies the values committed at that moment |
| 7 days offline | Variety added offline and used in a crop cycle | The item op is sent before the cycle op; both applied |
| Module disabled | `agri.crop_cycle` off | Crops stay visible as items (harvest and sales use them) |
| Permission removed | Viewer tries to add a variety | `FORBIDDEN` |
| Closed period | — | N/A |
| Mixed digits | "ব্রি ধান 29" vs "ব্রি ধান ২৯" | Catalogue names use Bangla digits; search converts digits, so both find it |
| Very large values | `duration_days` = 900 | `core.validation.max` |

**10. API**

```
GET /master/crops?include=varieties                       token (catalogue; cacheable)
← 200 [ { "id": "…c-rice", "catalog_key": "rice", "name_bn": "ধান", "name_en": "Rice",
          "varieties": [ { "id": "…v-bri29", "catalog_key": "bri_dhan_29", "name_bn": "ব্রি ধান ২৯", "attributes": { "seasons": ["rabi"] } } ] } ]

POST /businesses/{business_id}/items                      core.master.item.create (also by sync, entity "item")
→ { "id": "0193f4…-i31", "item_type": "crop_variety", "parent_id": "…c-rice", "name_bn": "কালিজিরা (স্থানীয়)",
    "attributes": { "seasons": ["kharif2"], "duration_days": 140 } }
← 201 { "id": "0193f4…-i31", "parent_id": "0193f4…-i30", "status": "active", "version": 1, "flags": [] }
```

In the response, `parent_id` is the business copy of the catalogue crop "ধান" (BR-M04.02-03).

**11. Audit events:** `core.master.item.created`, `core.master.item.updated`, `core.master.item.archived`, `core.master.item.adopted`; admin: `admin.master.item.created`, `admin.master.item.updated`.

**12. AI:** No direct use. The AI draft (Part 5) may match a spoken crop name to this list; it never creates items.

**13. Acceptance criteria**

AC-M04.01-01. Given the catalogue has ধান with 4 varieties, when রহিম adds "কালিজিরা (স্থানীয়)", then his picker shows 5 varieties under ধান and another business still sees 4.

AC-M04.01-02 (negative). Given a business user, when they send `item_type = crop`, then MSG-M04.01-03 is returned.

AC-M04.01-03. Given a date of 9 December 2026 and the crop ধান, when the crop cycle form opens, then the default season is `rabi` shown as "রবি (বোরো)" and the season-year label is "২০২৬-২৭".

---

### M04.02 · Product category and product master

**M04.02 · Product category and product master (all verticals; agriculture categories are one set) · MS1 · Core · M04 (`core.master`) · depends on M04.03 · tables `product_categories`, `items` (shared), `field_definitions` (`item/input`) · entity `item/*`**

**1. Description and user story**

Categories group items. The platform keeps a catalogue of common items (inputs such as ইউরিয়া, crops); a business uses catalogue items and creates its own. Inputs may carry a registration number, a restricted mark and a government maximum price (MOD M04 rule). The item screens of the app (PG-A32) arrive with M09.01 in MS2; this feature delivers the rules, the catalogue admin and the API.

As a farmer, I want to pick "ইউরিয়া" from a list so that I do not misspell it and my reports add up. Example: রহিম picks catalogue "ইউরিয়া" in his first purchase; the business gets its own copy, linked to the catalogue.

**2. Input fields**

Category (admin, PG-D10):

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `key` | — | string | Y | `^[a-z][a-z0-9_]*$`, ≤ 40, never renamed | — | Platform | `product_categories.key` | N |
| `name_bn`, `name_en` | নাম / Name | string | Y | 1–80 | — | — | Columns | N |
| `parent_id` | উপরের শ্রেণি / Parent | uuid | N | An active category | — | — | Column | N |
| `vertical_key` | — | select | Y | `core`, `agri` | `core` | — | Column | N |
| `is_restricted` | নিয়ন্ত্রিত / Restricted | bool | Y | `true` or `false` only [PROPOSED] | false | — | Column | N |
| `requires_registration` | নিবন্ধন নম্বর লাগে / Needs registration no. | bool | Y | `true` or `false` only [PROPOSED] | false | — | Column | N |

Item (business or catalogue):

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `id` | — | uuid | Y | UUIDv7 | — | Platform | `items.id` | Y |
| `item_type` | ধরন / Kind | select | Y | `input`, `goods`, `service` (crops: M04.01) | `input` | — | Column | Y |
| `name_bn` | নাম / Name | string | Y | 1–120 | — | BR-M04.02-04 | Column | Y |
| `name_en` | ইংরেজি নাম / English name | string | N | ≤ 120 | — | — | Column | Y |
| `category_id` | শ্রেণি / Category | uuid | Y | An active platform category | `other` | — | Column | Y |
| `base_unit_id` | মূল একক / Base unit | unit | Y | Any base unit; cannot change once used (BR-M04.02-02) | `kg` | — | Column | Y (until used) |
| `track_stock` | মজুদ রাখা / Keep stock | bool | Y | `false` required for `service` | true | — | Column | Y |
| `registration_no` | নিবন্ধন নম্বর / Registration no. | string | N (shown when the category needs it) | ≤ 60 | — | — | Column | Y |
| `max_price` | সরকারি সর্বোচ্চ দাম / Govt maximum price | money | N | 0.01–999,999,999,999.99 | — | — | Column | N (admin catalogue only) |
| `max_price_unit_id` | কোন এককে / Per unit | unit | If `max_price` | An `active` unit; required when `max_price` is set [PROPOSED] | — | — | Column | N |
| `low_stock_qty` | কম হলে জানাও / Alert at or below | quantity | N | ≥ 0, base unit | — | — | Column (used by M09.04) | Y |
| `attributes.brand` | ব্র্যান্ড / Brand | text | N | ≤ 60 | — | — | JSONB step 2 (`item/input`) | Y |
| `attributes.pack_size` | প্যাকেটের মাপ / Pack size | text | N | ≤ 30 | — | — | JSONB step 2 | Y |
| `version` | — | integer | Y (update) | FR-ID-05 | — | — | Column | Y |

**3. Workflow and functional requirements**

Admin: PG-D10 categories; PG-D08 catalogue items (with `catalog_key`, registration number and maximum price where a source exists, OI-25).

Business (PG-A32 in MS2; any item picker from MS1 API): the picker lists the business's items and the catalogue items it has not yet used, with "নতুন পণ্য" at the end. Creating, editing or archiving works offline and syncs (entity `item`).

FR-M04.02-01. The system shall return to a business its own active items plus active catalogue items without a business copy, marking the latter `catalog: true`.

FR-M04.02-02. When any create or update (online or sync) refers to a catalogue item ID, the system shall, inside the same transaction, find or create the business copy (`catalog_item_id` = that ID) under a row lock on (business, catalogue item), and store the copy's ID in the record (BR-M04.02-03).

FR-M04.02-03. The system shall copy `is_restricted` from the category when an item is created or its category changes.

FR-M04.02-04. The system shall refuse a change of `base_unit_id` after any stock movement or voucher line refers to the item.

FR-M04.02-05. The system shall refuse `track_stock = true` for `service` items.

**4. Business rules**

BR-M04.02-01. A business copy takes the catalogue item's names, category, base unit, registration number and attributes at the moment of adoption; later catalogue edits do not change the copy [PROPOSED]. The copy does not take `max_price`; the purchase warning reads the catalogue item's (BR-M04.02-05).

BR-M04.02-02. Example of the base-unit lock: "ইউরিয়া" has base unit kg and one purchase of 50 kg. Changing the base unit to বস্তা is refused; the user adds an item-level conversion 1 বস্তা = 50 kg instead (M04.03).

BR-M04.02-03. Catalogue reference rule, worked example: offline, রহিম's phone records a purchase line with `item_id` = catalogue "ইউরিয়া" (`…cat-urea`). At sync the server finds no copy in "রহিম খামার", creates copy `…i40` with `catalog_item_id = …cat-urea`, and saves the line with `item_id = …i40`. The pull sends `…i40`; the app then hides the catalogue row and uses `…i40`. A second phone that also used `…cat-urea` offline gets the same copy `…i40`, because the copy is unique per (business, catalogue item).

BR-M04.02-04. Name uniqueness for business items is a service rule, not a database constraint: an online create or rename is refused when an active item of the same type in the business has the same normalized name; an item created offline that arrives with a duplicate name is accepted, and the sync result is `flagged` with `duplicate_name` so the owner can archive one [PROPOSED, OI-48]. Catalogue rows keep a database unique index.

BR-M04.02-05. The maximum price for a purchase is the item's `max_price` with its `max_price_unit_id` or, when the item's `max_price` is empty, its catalogue item's. If the purchase rate converted to that unit exceeds it, the purchase form warns but does not block (applied in M11.01, FR-M11.01-09, Part 4).

BR-M04.02-06. Restricted categories (pesticide) affect only R2 online sale; in R1 a farmer may buy and use them on the farm.

**5. Ledger and stock effect:** None. Items are master data.

**6. Status flow:** items: the table in M04.01. Categories: `active` ⇄ `archived` by admins; a category with active items cannot be archived.

**7. Permissions:** item keys as in M04.01. Admin: `admin.master.*` (categories and catalogue).

**8. Messages**

| ID | Key | Bangla | English |
|---|---|---|---|
| MSG-M04.02-01 | `core.master.item.saved` | "{name}" সংরক্ষিত হয়েছে | "{name}" saved |
| MSG-M04.02-02 | `core.master.item.name_exists` | এই নামে একটি পণ্য আগেই আছে | An item with this name already exists |
| MSG-M04.02-03 | `core.master.item.duplicate_flag` | একই নামের দুটি পণ্য তৈরি হয়েছে। একটি আর্কাইভ করুন। | Two items with the same name were created. Archive one of them. |
| MSG-M04.02-04 | `core.master.item.unit_locked` | এই পণ্যের লেনদেন আছে, তাই মূল একক বদলানো যাবে না | This item has transactions, so its base unit cannot change |
| MSG-M04.02-05 | `core.master.item.service_no_stock` | সেবার মজুদ রাখা যায় না | A service cannot have stock |
| MSG-M04.02-06 | `core.master.item.archived` | "{name}" আর্কাইভ হয়েছে | "{name}" has been archived |
| MSG-M04.02-07 | `core.master.category.in_use` | এই শ্রেণিতে পণ্য আছে, তাই আর্কাইভ করা যাবে না | This category has items, so it cannot be archived |

**9. Edge cases**

| Category | Case | Expected behaviour |
|---|---|---|
| Empty data | Business has no own items | Picker shows catalogue items only |
| Duplicates | Double tap on save | Same client ID → replay |
| Duplicates | Two phones adopt the same catalogue item offline | One copy (BR-M04.02-03) |
| Deleting a referenced record | Archive an item with stock | Allowed; stock and history stay; picker hides it; M09 reports still show it |
| Cancellation | — | Unsaved form discarded |
| Concurrency | Two devices edit the same item | `VERSION_CONFLICT` for the later one; offline: rejected op in Not sent with both versions |
| 7 days offline | 3 new items and 20 purchases using them over 7 days | Items are sent first; all applied |
| Module disabled | `core.inventory` off | Items still exist for sales and purchases; stock screens hidden |
| Permission removed | Data entry loses `item.create` while offline | Item op rejected; dependent ops `DEPENDENCY_REJECTED` and kept in Not sent |
| Closed period | — | N/A |
| Mixed digits | "ইউরিয়া ৪৬%" | Stored as typed |
| Very large values | `max_price` = 1,000,000,000,000.00 | `core.validation.max` |

**10. API**

```
GET /businesses/{business_id}/items?filter[item_type]=input&q=ইউরি      core.master.item.view
← 200 [ { "id": "…cat-urea", "catalog": true, "name_bn": "ইউরিয়া", "category_key": "fertilizer", "base_unit": "kg" },
        { "id": "…i41", "catalog": false, "catalog_item_id": null, "name_bn": "ইউরিয়া (দোকানের)", "base_unit": "kg", "version": 2 } ]

POST /businesses/{business_id}/items                       core.master.item.create
→ { "id": "0193f4…-i42", "item_type": "input", "name_bn": "জৈব সার (ভার্মি)", "category_id": "…cat-fert", "base_unit_id": "…u-kg",
    "attributes": { "brand": "স্থানীয়", "pack_size": "২৫ কেজি" } }
← 201 { "id": "0193f4…-i42", "is_restricted": false, "status": "active", "version": 1 }

PATCH /businesses/{business_id}/items/{item_id}            core.master.item.update     → { "version": 1, "low_stock_qty": "20.000" }
POST /businesses/{business_id}/items/{item_id}/archive     core.master.item.update
POST /businesses/{business_id}/items/{item_id}/unarchive   core.master.item.update
Errors: FORBIDDEN, VALIDATION_FAILED, UNKNOWN_FIELD, VERSION_CONFLICT
```

**11. Audit events:** `core.master.item.created`, `core.master.item.updated`, `core.master.item.archived`, `core.master.item.unarchived`, `core.master.item.adopted`; admin: `admin.master.category.created`, `admin.master.category.updated`, `admin.master.item.created`, `admin.master.item.updated`.

**12. AI:** No direct use (see M04.01).

**13. Acceptance criteria**

AC-M04.02-01 (offline). Given two phones of "রহিম খামার" each record a purchase of catalogue "ইউরিয়া" offline, when both sync, then the business has exactly one copy of ইউরিয়া and both purchase lines refer to it.

AC-M04.02-02 (negative). Given "ইউরিয়া" has a purchase, when the owner changes its base unit to বস্তা, then MSG-M04.02-04 is returned and nothing changes.

AC-M04.02-03. Given category `pesticide` is restricted, when a business creates the item "ম্যালাথিয়ন (sample)" in it, then `is_restricted` is true.

AC-M04.02-04 (concurrency). Given an item at version 1, when phone A and phone B both change `low_stock_qty` from version 1, then the first is applied and the second gets `VERSION_CONFLICT`.

---

### M04.03 · Unit and conversion

**M04.03 · Unit and conversion (kg, মণ, বস্তা, হালি, শতাংশ, কাঠা, বিঘা; regional) · MS1 · Core · M04 (`core.master`) · depends on M03 (regional scope) · tables `units`, `unit_conversions` · no entity type**

**1. Description and user story**

Units and their conversion factors to each dimension's base unit. Factors can be set for the platform, for a location (for example an upazila's বিঘা), for a business, or for one item (for example a 50 kg bag of rice). A মণ is 40 kg by default and changeable; sale documents also show metric quantities (MOD M04 rule, AUD A-08 [UNVERIFIED]).

As a farmer, I want to enter land in বিঘা and rice in মণ so that the app speaks my language, while the books stay in kg and শতাংশ. Example: রহিম's area counts 1 বিঘা as 33 শতাংশ; his plot of 2 বিঘা is stored as 66 শতাংশ.

**2. Input fields**

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `unit_key` | একক / Unit | select | Y | A unit with a non-base dimension member (e.g. `maund`, `bigha`, `katha`, `bag`) | — | — | `unit_conversions.from_unit_id` | N |
| `factor` | কত {base} / How many {base} | decimal(18,6) | Y | > 0; within the guard range below | Current resolved value | — | `unit_conversions.factor` | N |
| `scope` | কার জন্য / For | select | Y | Business user: `business` or `item`; admin: `platform` or `location` | `business` | (from unit, scope, location, business, item, valid_from) | Column | N |
| `item_id` | কোন পণ্যের / Which item | uuid | Y for `item` scope | An item of this business | — | — | Column | N |
| `location_id` | কোন এলাকার / Which area | uuid | Y for `location` scope (admin) | An active upazila or district | — | — | Column | N |
| `valid_from` | কবে থেকে / From | date | Y | ≥ the latest existing `valid_from` for the same key | Today | — | Column | N |

Guard ranges [PROPOSED; OI-05, OI-42]:

| Unit | Base | Allowed factor |
|---|---|---|
| মণ (`maund`) | kg | 30–50 |
| বিঘা (`bigha`) | শতাংশ | 10–200 |
| কাঠা (`katha`) | শতাংশ | 0.5–10 |
| বস্তা (`bag`), প্যাকেট (`packet`) | the item's base unit | 0.001–1,000 |
| Others (admin) | as dimension | > 0 |

**3. Workflow and functional requirements**

Business (PG-A61 section "একক", Owner): rows for মণ, বিঘা, কাঠা showing the value in force and its source ("সারা দেশ", "আপনার উপজেলা", "আপনার ব্যবসা"); "বদলান" sets a business value. Item form (PG-A32): "১ বস্তা = ? কেজি".

Admin (PG-D09): units list; platform and location conversions (for example বিঘা = 33 শতাংশ for `<pilot upazila>`, value from OI-05).

Phones download the resolved factors with the business configuration and use them offline.

FR-M04.03-01. The system shall resolve a factor in the order item → business → nearest location (walking up from the business's location) → platform, using the row with the latest `valid_from` on or before the record's date (BR-UNIT-01).

FR-M04.03-02. When no factor resolves, the unit shall be disabled in pickers for that item or plot with MSG-M04.03-03.

FR-M04.03-03. Every record that converts a quantity shall store the entered quantity, the unit, the factor used and the base quantity (BR-NUM-02); a later factor change never changes stored records.

FR-M04.03-04. A change of factor shall create a new row with a new `valid_from`; existing rows are never updated.

FR-M04.03-05. Sale documents (memo, statement) shall show every non-metric quantity with its metric equivalent: "৫ মণ (২০০ কেজি)".

FR-M04.03-06. Area values shall be converted to শতাংশ with 4 decimals: `area_dec = round₄(value × factor)`.

**4. Business rules**

BR-M04.03-01. Worked resolution example (sample) for "রহিম খামার" in `<pilot upazila>`:

| Unit | Item | Business | Upazila | Platform | Used |
|---|---|---|---|---|---|
| মণ | — | 42 kg (set 1 Dec 2026) | — | 40 kg | 42 kg |
| বিঘা | — | — | 33 শতাংশ | — | 33 শতাংশ |
| কাঠা | — | — | — | — | none: disabled |
| বস্তা of ইউরিয়া | 50 kg | — | — | — | 50 kg |

BR-M04.03-02. Plot example: 2 বিঘা × 33 = `area_dec` 66.0000 শতাংশ. Sale example with the 42 kg মণ: 5 মণ × 42 = 210.000 kg; memo shows "৫ মণ (২১০ কেজি)".

BR-M04.03-03. A business change of মণ applies to new entries from `valid_from`; a sale dated 30 November entered on 9 December still uses 40 kg because its date is before the 1 December row.

**5. Ledger and stock effect:** None directly. Stock movements store `qty_base` and `factor` (§5.3 F).

**6. Status flow:** No status. Conversions are versioned by `valid_from`.

**7. Permissions**

| Key | Label (BN / EN) | Owner | Manager | Data entry | Viewer |
|---|---|---|---|---|---|
| `core.master.unit_conversion.update` | এককের মাপ ঠিক করা / Set unit values | ✓ (owner only) | — | — | — |

Item-scope conversions use `core.master.item.update`. Admin: `admin.master.update`.

**8. Messages**

| ID | Key | Bangla | English |
|---|---|---|---|
| MSG-M04.03-01 | `core.master.unit.saved` | {date} থেকে ১ {unit} = {factor} {base} | From {date}, 1 {unit} = {factor} {base} |
| MSG-M04.03-02 | `core.master.unit.out_of_range` | ১ {unit} সাধারণত {min} থেকে {max} {base} হয়। মানটি আবার দেখুন। | 1 {unit} is usually {min} to {max} {base}. Check the value. |
| MSG-M04.03-03 | `core.master.unit.no_factor` | এই এককের মাপ ঠিক করা নেই | This unit's value is not set |
| MSG-M04.03-04 | `core.master.unit.history_kept` | আগের লেনদেনে পুরনো মাপই থাকবে | Earlier entries keep the old value |

**9. Edge cases**

| Category | Case | Expected behaviour |
|---|---|---|
| Empty data | No বিঘা value anywhere | বিঘা disabled with MSG-M04.03-03 |
| Duplicates | Same business value saved twice for the same date | The unique key refuses the second; the app treats it as saved |
| Deleting a referenced record | Remove the business মণ value | Not possible; set a new value equal to the platform value |
| Cancellation | — | N/A |
| Concurrency | Owner changes মণ while a phone records a sale offline | The phone uses its cached factor; the sale stores that factor; the server accepts it as entered (stored factor wins) [PROPOSED] |
| 7 days offline | Factors cached for offline use | Work; refreshed at next sync |
| Module disabled | — | N/A |
| Permission removed | Manager tries to set মণ | `FORBIDDEN` |
| Closed period | Factor change with `valid_from` on or before the lock date | Allowed: factors are not postings, and posted records keep their stored factors |
| Mixed digits | "৪২" | 42 |
| Very large values | মণ = 400 | MSG-M04.03-02; refused |

**10. API**

```
GET /master/units                                          token (cacheable)
← 200 [ { "key": "maund", "name_bn": "মণ", "dimension": "mass", "is_base": false }, … ]

GET /businesses/{business_id}/units                        core.master.item.view
← 200 { "factors": [ { "unit": "maund", "base": "kg", "factor": "42.000000", "source": "business", "valid_from": "2026-12-01" },
                     { "unit": "bigha", "base": "decimal", "factor": "33.000000", "source": "location", "location_id": "…u990101" },
                     { "unit": "katha", "base": "decimal", "factor": null, "source": null } ],
        "item_factors": [ { "item_id": "…i40", "unit": "bag", "factor": "50.000000" } ] }

PUT /businesses/{business_id}/unit-conversions             core.master.unit_conversion.update (item scope: core.master.item.update)
→ { "unit_key": "maund", "scope": "business", "factor": "42", "valid_from": "2026-12-01" }
← 200 { "unit": "maund", "factor": "42.000000", "valid_from": "2026-12-01" }
Errors: FORBIDDEN, VALIDATION_FAILED (range, valid_from)
```

**11. Audit events:** `core.master.unit_conversion.set` (unit, scope, old and new factor, `valid_from`); admin: `admin.master.unit_conversion.set`.

**12. AI:** No. The AI draft converts nothing; the server converts with these factors (Plan §6 AI rule).

**13. Acceptance criteria**

AC-M04.03-01. Given the factors in BR-M04.03-01, when রহিম saves a plot of "২ বিঘা", then `area_value` 2, `area_unit` bigha and `area_dec` 66.0000 are stored.

AC-M04.03-02 (negative). Given the owner enters মণ = 400 kg, when saving, then MSG-M04.03-02 is shown and nothing is saved.

AC-M04.03-03. Given মণ changed from 40 to 42 kg on 1 December, when a sale dated 30 November of 5 মণ is entered on 9 December, then its base quantity is 200.000 kg.

AC-M04.03-04 (negative). Given no কাঠা value resolves, when the plot form opens, then কাঠা is shown disabled with MSG-M04.03-03.

---

### M04.04 · Activity type and income/expense category

**M04.04 · Activity type, income and expense category (defaults by business type) · MS1 · Core · M04 (`core.master`) · depends on M31.06 (entity types), M04.06, M13.01 (accounts) · tables `entity_types` (entity `activity`), `accounts` (`is_category`) · entity `activity/*`**

**1. Description and user story**

Activity types (সেচ, সার দেওয়া …) are platform entity types, switched on with their module. Income and expense categories (খাত) are accounts marked `is_category`, seeded from the business type's chart template; a business may add its own খাত.

As a farmer, I want my own expense heading for the night guard so that I can see that cost separately. Example: রহিম adds the খাত "পাহারাদার খরচ"; it gets code 5300.

**2. Input fields**

Activity types are maintained by admins through M31.06 (Part 2b) with the seed in §5.5; businesses add none in R1 [PROPOSED, OI-41]; the type `other` with a required `title` covers anything else.

Business category:

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `account_type` | আয় না খরচ / Income or expense | select | Y | `income`, `expense` | `expense` | — | `accounts.account_type` | N |
| `name_bn` | খাতের নাম / Category name | string | Y | 2–80 | — | Per business and type, case-insensitive, active | `accounts.name_bn` | N |
| `name_en` | English name | string | N | 2–80 | Same as Bangla | — | `accounts.name_en` | N |
| `code` | — (server) | string | — | Next free code: expense 5300–5899, income 4100–4899 [PROPOSED-G4] | — | Per business | `accounts.code` | N |

**3. Workflow and functional requirements**

1. Expense and income forms (PG-A46, Part 4) list categories: the template's `is_category` accounts and the business's own, sorted by the template order, then by name.
2. "নতুন খাত" (Owner, Manager) → name → `POST /businesses/{id}/categories` (online).
3. Rename or archive a business-created category from the same list.

FR-M04.04-01. The system shall show an activity type only when its `module_key` is enabled for the business.

FR-M04.04-02. The system shall create a business category as an `accounts` row with `is_category = true`, `is_system = false`, `subtype` `income` or `expense`, `normal_balance` credit or debit, and the next free code in the range.

FR-M04.04-03. The system shall refuse to rename or archive a template account (`template_code` set) or a system account.

FR-M04.04-04. Archiving a category shall hide it from pickers and keep every posted line on it.

**4. Business rules**

BR-M04.04-01. Code assignment example: the business has custom expense codes 5300 and 5301; the next is 5302. When 5899 is used, the API returns MSG-M04.04-03.

BR-M04.04-02. Template codes never use the custom ranges, so template additions (M04.06) never collide.

BR-M04.04-03. Default categories by business type come only from the template (M04.06). R1 has the `farm` template (§5.6).

**5. Ledger and stock effect:** None at creation. Later postings to a category follow M13.03 (Part 4).

**6. Status flow** (`accounts.status` for categories)

| From | To | Who | Condition | Side effects |
|---|---|---|---|---|
| (new) | `active` | Owner, Manager | Valid | Pulled to phones |
| `active` | `archived` | Owner, Manager | Not template, not system | Hidden from pickers |
| `archived` | `active` | Owner, Manager | No active category with the same name and type | Back in pickers |

Activity types: `entity_types` rows are retired by admins (`retired_at`), never deleted.

**7. Permissions**

| Key | Label (BN / EN) | Owner | Manager | Data entry | Viewer |
|---|---|---|---|---|---|
| `core.ledger.category.view` | খাত দেখা / View categories | ✓ | ✓ | ✓ | ✓ |
| `core.ledger.category.create` | খাত যোগ / Add categories | ✓ | ✓ | — | — |
| `core.ledger.category.update` | খাত বদল বা আর্কাইভ / Rename or archive categories | ✓ | ✓ | — | — |

These keys belong to the M13 manifest (`core.ledger`).

**8. Messages**

| ID | Key | Bangla | English |
|---|---|---|---|
| MSG-M04.04-01 | `core.ledger.category.created` | "{name}" খাত যোগ হয়েছে | Category "{name}" added |
| MSG-M04.04-02 | `core.ledger.category.locked` | এই খাতটি তালিকার মূল খাত; বদলানো বা আর্কাইভ করা যায় না | This is a standard category; it cannot be renamed or archived |
| MSG-M04.04-03 | `core.ledger.category.range_full` | আর নতুন খাত যোগ করা যাবে না। পুরনো খাত আবার ব্যবহার করুন। | No more categories can be added. Reuse an existing one. |
| MSG-M04.04-04 | `core.ledger.category.name_exists` | এই নামে একটি খাত আছে | A category with this name exists |

**9. Edge cases**

| Category | Case | Expected behaviour |
|---|---|---|
| Empty data | Business has only template categories | Picker shows them |
| Duplicates | "পাহারাদার খরচ" added twice | MSG-M04.04-04 |
| Deleting a referenced record | Archive a category with posted expenses | Allowed; reports still show its totals |
| Cancellation | — | N/A |
| Concurrency | Two managers add categories at once | Codes are assigned under a row lock on the business; both get different codes |
| 7 days offline | Adding a category offline | Not allowed (MSG-M01.01-11); existing ones work offline |
| Module disabled | `agri.labor` off | Its activity types (`labour_attendance`, `machine_use`) disappear from pickers |
| Permission removed | — | `FORBIDDEN` |
| Closed period | — | N/A: creating a category posts nothing |
| Mixed digits | "খরচ ২" | Stored as typed |
| Very large values | 81-character name | `core.validation.max_length` |

**10. API**

```
GET /businesses/{business_id}/categories?filter[account_type]=expense          core.ledger.category.view
← 200 [ { "id": "…a5110", "code": "5110", "name_bn": "সার", "template": true }, { "id": "…a5300", "code": "5300", "name_bn": "পাহারাদার খরচ", "template": false } ]

POST /businesses/{business_id}/categories                                     core.ledger.category.create
→ { "account_type": "expense", "name_bn": "পাহারাদার খরচ" }
← 201 { "id": "…a5300", "code": "5300", "name_bn": "পাহারাদার খরচ", "status": "active", "version": 1 }
PATCH /businesses/{business_id}/categories/{account_id}                       core.ledger.category.update    → { "version": 1, "name_bn": "রাতের পাহারা" }
POST /businesses/{business_id}/categories/{account_id}/archive                core.ledger.category.update

GET /businesses/{business_id}/activity-types                                  any member
← 200 [ { "type_key": "irrigation", "name_bn": "সেচ", "default_unit": "hour", "module_key": "agri.crop_cycle" }, … ]
```

**11. Audit events:** `core.ledger.category.created`, `core.ledger.category.renamed`, `core.ledger.category.archived`, `core.ledger.category.restored`.

**12. AI:** The AI draft (Part 5) may choose a category from this list for an expense; the user confirms it. AI never creates a category.

**13. Acceptance criteria**

AC-M04.04-01. Given "রহিম খামার" has no custom expense category, when the owner adds "পাহারাদার খরচ", then an account with code 5300, `is_category` true and `normal_balance` debit exists and appears in the expense picker.

AC-M04.04-02 (negative). Given the template category 5110 সার, when the owner tries to rename it, then MSG-M04.04-02 is returned.

AC-M04.04-03. Given `agri.labor` is switched off, when the activity form opens, then `labour_attendance` and `machine_use` are not offered.

---

### M04.05 · Bangla input standard

**M04.05 · Bangla input: Unicode normalization, Bangla digits, Bangla months and seasons · MS1 · Core · M04 (`core.master`) · depends on none · applies to every text, number, date and mobile field; no table of its own · no entity type**

**1. Description and user story**

One shared standard for Bangla text, digits, numbers and dates on the server, the app and the web, so that search, uniqueness and totals behave the same everywhere (Plan rule 10, AUD C-05). §3.0.7–§3.0.9 hold the rules; this feature makes them buildable and testable.

As a farmer, I want to type amounts in Bangla digits and find "করিম" however I typed it so that the app works the way I write. Example: "১২,৫০০.৫" is accepted as 12,500.50; "করিম" typed on two different keyboards is found by one search.

**2. Input fields:** none of its own. The language choice is M01.01 (`locale`). The standard governs these input kinds:

| Input kind | Rule | Where |
|---|---|---|
| Free text (names, notes, addresses) | BR-TXT-01 | All forms |
| Numbers (money, quantity, rate, area) | BR-TXT-03; decimals per §3.0.7 | All forms |
| Mobile | BR-TXT-04 | M01, M02.02, M10 |
| Codes and keys (OTP, PIN, geo code) | Digit conversion only | M01, M03 |
| Passwords | NFC only; no trimming or space collapsing [PROPOSED] | M01 |
| Search queries | BR-TXT-02 | All lists |

**3. Workflow and functional requirements**

FR-M04.05-01. The server shall apply the normalization to every string input in one HTTP middleware, before validation, except fields listed as passwords.

FR-M04.05-02. The app and the web shall apply the same normalization before saving locally and before sending, using a shared library with the same behaviour (`BanglaText` in PHP, `bangla_text` in Dart, a TypeScript port for the web).

FR-M04.05-03. A single test-vector file (`bangla_vectors.json`) shall run in the CI of all three code bases; any difference fails the build.

FR-M04.05-04. Numeric fields shall accept Bangla digits as typed and show them back in the user's language; the stored and sent value uses ASCII digits.

FR-M04.05-05. Display functions shall format money, quantities and dates per §3.0.7 and §3.0.8 in the user's language.

FR-M04.05-06. A function `bangla_date(date)` shall return day, month and year of the revised Bangladesh calendar (§5.6, OI-19) using the algorithm in BR-M04.05-02.

FR-M04.05-07. The MS1 spike shall prove on the production database settings that `pg_trgm` treats Bangla letters as word characters and that ICU Bangla sorting works (BR-TXT-02, AUD C-05); MS1 does not exit otherwise (Plan MS1 exit).

**4. Business rules**

BR-M04.05-01. Test vectors (the start of `bangla_vectors.json`):

| # | Kind | Input | Output | Rule |
|---|---|---|---|---|
| 1 | Text | "  রহিম   উদ্দিন  " | "রহিম উদ্দিন" | Trim and collapse spaces |
| 2 | Text | "রহিম" + U+200B + "উদ্দিন" | "রহিমউদ্দিন" | Zero-width space removed |
| 3 | Text | ত + ্ + ZWJ (U+09A4 U+09CD U+200D) | ৎ (U+09CE) | Legacy khanda-ta |
| 4 | Text | য় as one code point (U+09DF) | U+09AF U+09BC | NFC decomposes U+09DF (a composition exclusion); both typed forms become equal |
| 5 | Text | ো typed as U+09C7 U+09BE | U+09CB | NFC composes |
| 6 | Text | ৌ typed as U+09C7 U+09D7 | U+09CC | NFC composes |
| 7 | Number | "১২,৫০০.৫" | 12500.5 (money stored 12500.50) | Digits and commas |
| 8 | Number | "১২.৫.৩" | Error `core.validation.number` | Two decimal points |
| 9 | Number | "১,২৩,৪৫৬.৭৮৯" in a money field | Error `core.validation.decimals` | More than 2 decimals |
| 10 | Mobile | "০১৭১১-০০০ ০০১" | +8801711000001 | BR-TXT-04 |
| 11 | Mobile | "+৮৮০ ১৭১১ ০০০০০১" | +8801711000001 | BR-TXT-04 |
| 12 | Mobile | "01211000001" | Error `core.validation.mobile_invalid` | Operator digit must be 3–9 |
| 13 | Money display (bn) | 1234567.89 | ৳১২,৩৪,৫৬৭.৮৯ | BR-NUM-04 |
| 14 | Money display (en) | 1234567.89 | ৳12,34,567.89 | BR-NUM-04 |
| 15 | Quantity display (bn) | 200.000 / 12.500 | ২০০ / ১২.৫ | Trailing zeros hidden |
| 16 | Date (bn) | 2026-12-09 | ০৯/১২/২০২৬ · ২৪ অগ্রহায়ণ ১৪৩৩ | §3.0.8 |
| 17 | Bangla date | 2027-04-14 | ১ বৈশাখ ১৪৩৪ | New year |
| 18 | Bangla date | 2028-02-29 | ১৬ ফাল্গুন ১৪৩৪ | Leap year |
| 19 | Bangla date | 2028-03-15 | ১ চৈত্র ১৪৩৪ | চৈত্র always starts 15 March |
| 20 | Search | "করিম " vs "করিম" | Equal | Same normalization on both sides |

BR-M04.05-02. Bangla date algorithm: if the date is on or after 14 April of its year Y, the Bangla year is Y − 593 and the year starts on 14 April Y; otherwise the year is Y − 594 and it started on 14 April Y − 1. Month lengths from বৈশাখ: 31, 31, 31, 31, 31, 31, 30, 30, 30, 30, ফাল্গুন (30 if the February inside that Bangla year is in a Gregorian leap year, else 29), 30. Worked example, 9 December 2026: the year started 14 April 2026 (১৪৩৩); 9 December is day index 239 from 14 April (0-based); the first 7 months total 31 × 6 + 30 = 216 days, so the date is in the 8th month (অগ্রহায়ণ), day 239 − 216 + 1 = ২৪.

BR-M04.05-03. Free-text digits are never converted (an address "বাড়ি ১২/B" stays as typed); only fields of numeric, mobile or code kind convert digits.

**5. Ledger and stock effect:** None.

**6. Status flow:** No status.

**7. Permissions:** None.

**8. Messages**

| ID | Key | Bangla | English |
|---|---|---|---|
| MSG-M04.05-01 | `core.validation.number` | {field}-এ সঠিক সংখ্যা লিখুন | Enter a valid number in {field} |
| MSG-M04.05-02 | `core.validation.decimals` | {field}-এ দশমিকের পরে সর্বোচ্চ {n} ঘর | {field} can have at most {n} decimal places |

**9. Edge cases**

| Category | Case | Expected behaviour |
|---|---|---|
| Empty data | Field with only spaces | Becomes empty → `core.validation.required` if required |
| Duplicates | "করিম" and "করিম " as two party names | Equal after normalization; the uniqueness rule of that entity applies |
| Deleting a referenced record | — | N/A |
| Cancellation | — | N/A |
| Concurrency | — | N/A: pure functions |
| 7 days offline | Entries normalized on the phone and again on the server | Same result (FR-M04.05-03); a difference would fail CI before release |
| Module disabled | — | N/A |
| Permission removed | — | N/A |
| Closed period | — | N/A |
| Mixed digits | "১2,৫00" | 12500 |
| Very large values | "৯৯৯,৯৯৯,৯৯৯,৯৯৯.৯৯" in a money field | Accepted (BR-NUM-03 maximum); one more digit → `core.validation.max` |

**10. API:** no endpoint. Behaviour applies to every endpoint. The vector file is versioned in the repository.

**11. Audit events:** None. Audit stores normalized values.

**12. AI:** The AI gateway (Part 5) normalizes the transcript with the same library before masking and before matching names.

**13. Acceptance criteria**

AC-M04.05-01. Given the vector file, when the PHP, Dart and TypeScript test suites run, then all 20 vectors pass in all three.

AC-M04.05-02. Given a party "করিম" saved with য়/ো typed in decomposed form on one phone, when another phone searches with the precomposed form, then the party is found.

AC-M04.05-03 (negative). Given a money field, when "১২.৫.৩" is entered, then MSG-M04.05-01 is shown and the form does not save.

AC-M04.05-04. Given 9 December 2026, when a memo is shown in Bangla, then the date line reads "০৯/১২/২০২৬" and the second line "২৪ অগ্রহায়ণ ১৪৩৩".

---

### M04.06 · Templates by business type: chart of accounts, categories, units and roles

**M04.06 · Chart of accounts, category and unit templates by business type · MS1 · Core · M04 (`core.master`) · depends on M31.02, M13.01 · tables `business_type_templates`, `accounts`, `roles` · no entity type**

**1. Description and user story**

Each business type has versioned templates: chart of accounts, product categories, display units and staff roles. A new business is set up from the active versions (M02.01). Later versions add to existing businesses but never rename or remove anything [PROPOSED, OI-44]. The `farm` chart is [PROPOSED-G4] and needs the accountant's approval (OI-04).

As a rollout admin, I want to add a "ড্রোন স্প্রে খরচ" heading to the farm template so that every farm gets it without a code release. Example: template `farm/accounts` v2 adds account 5250; all existing farms receive it in the next additions run.

**2. Input fields** (admin, PG-D11)

| Field key | Label (BN / EN) | Type | Req | Validation | Default | Unique scope | Stored as | Offline |
|---|---|---|---|---|---|---|---|---|
| `business_type_key` | ব্যবসার ধরন / Business type | select | Y | Existing type | — | — | Column | N |
| `kind` | ধরন / Kind | select | Y | `accounts`, `categories`, `units`, `roles` | — | — | Column | N |
| `version` | — | integer | — | Next number per (type, kind) | — | (type, kind, version) | Column | N |
| `payload` | — | JSON | Y | Schema per kind (BR-M04.06-01) | Copy of the active version | — | Column `payload` (configuration list, no amounts) | N |
| `change_note` | পরিবর্তনের কারণ / Reason | string | Y | 10–500 | — | — | Audit | N |
| `approval_note` | অনুমোদন / Approval reference | string | Y to activate `accounts` | 10–250 (who approved, when; G4) | — | — | Audit | N |

**3. Workflow and functional requirements**

1. The admin opens the active version, edits it as a draft (structured editor with a JSON view), and saves. The server validates the payload.
2. "Activate" makes the draft the active version; the previous one becomes superseded.
3. For `accounts` and `categories`, "Add to existing businesses" queues a job that adds the new rows to every business of that type.

FR-M04.06-01. The system shall validate the payload against the schema for its kind before saving a draft.

FR-M04.06-02. The system shall keep exactly one active version per (type, kind).

FR-M04.06-03. Business creation shall use the active versions at that moment and record the version used in the audit event.

FR-M04.06-04. The additions job shall insert, for each business of the type, every template account whose `template_code` is not present, and shall never update or archive an existing account.

FR-M04.06-05. Activating an `accounts` version shall require an approval note [PROPOSED-G4].

FR-M04.06-06. Role templates shall list role keys and names only; their permissions come from the manifests' `default_roles` (FR-M02.03-05). A change applies to new businesses only.

**4. Business rules**

BR-M04.06-01. Payload schemas:

| Kind | Shape (sample) | Checks |
|---|---|---|
| `accounts` | `[{"code":"1010","name_bn":"নগদ টাকা","name_en":"Cash","type":"asset","subtype":"cash","parent_code":null,"flags":["payment","system"]}, …]` | Codes unique, 4 digits, outside the ranges kept for user-created accounts (BR-M13.01-03): 1011–1019, 1021–1029, 1032–1039, 4100–4899 and 5300–5899; parent exists; type and subtype valid (§5.6 list); the required system accounts are present (BR-M04.06-02) |
| `categories` | `["crop","seed","fertilizer","pesticide","fuel","spare","packaging","other"]` | Keys exist in `product_categories` |
| `units` | `{"display":{"crop":"maund","input":"kg","area":"decimal"},"pickers":{"mass":["kg","maund","gram","quintal","ton"],"area":["decimal","katha","bigha","acre","hectare"]}}` | Unit keys exist; display units in their picker list |
| `roles` | `[{"key":"manager","name_bn":"ম্যানেজার","name_en":"Manager"},{"key":"data_entry",…},{"key":"viewer",…}]` | Keys unique; not `owner` |

BR-M04.06-02. The 26 required system accounts for `farm` (from §5.6): 1010, 1100, 1110, 1120, 1200, 1210, 1220, 2010, 2020, 2100, 2110, 3010, 3020, 3030, 3040, 4010, 4900, 5010, 5140, 5175, 5220, 5230, 5240, 5900, 5910, 5920. The posting rules in Parts 3–4 refer to them by code.

BR-M04.06-03. `normal_balance` is derived: asset, expense, contra_income, drawings → debit; liability, equity, income, contra_expense, opening_equity, inter_business → credit.

BR-M04.06-04. Example of an additions run: v2 adds 5250 "ড্রোন স্প্রে খরচ". 1,200 farms exist; 1,200 rows are inserted with `template_code = 5250`; a farm that already has 5250 (impossible by the range rule) would be skipped and reported.

**5. Ledger and stock effect:** None. New accounts start with no balance.

**6. Status flow** (template version; derived from `active` and `activated_at`)

| From | To | Who | Condition | Side effects |
|---|---|---|---|---|
| (new) | `draft` | Admin (`admin.template.update`) | Payload valid | — |
| `draft` | `active` | Admin | Approval note for `accounts` | Previous active → `superseded` |
| `active` | `superseded` | System | Another version activated | — |
| `draft` | (deleted) | Admin | Never activated | Only drafts may be deleted |

**7. Permissions**

| Key | Label (BN / EN) | Super | Rollout | Content | Others |
|---|---|---|---|---|---|
| `admin.template.view` | টেমপ্লেট দেখা / View templates | ✓ | ✓ | ✓ | — |
| `admin.template.update` | টেমপ্লেট বদল ও চালু / Edit and activate templates | ✓ | ✓ | — | — |
| `admin.template.apply` | চালু ব্যবসায় যোগ / Add to existing businesses | ✓ | ✓ | — | — |

**8. Messages**

| ID | Key | Bangla | English |
|---|---|---|---|
| MSG-M04.06-01 | `core.master.template.invalid` | টেমপ্লেটে ভুল আছে: {details} | The template has errors: {details} |
| MSG-M04.06-02 | `core.master.template.activated` | {type}/{kind} সংস্করণ {version} চালু হয়েছে | {type}/{kind} version {version} is now active |
| MSG-M04.06-03 | `core.master.template.approval_needed` | হিসাবের তালিকা চালু করতে হিসাবরক্ষকের অনুমোদনের তথ্য দিন | Enter the accountant's approval to activate a chart of accounts |
| MSG-M04.06-04 | `core.master.template.applied` | {count}টি ব্যবসায় {rows}টি নতুন খাত যোগ হয়েছে | {rows} new accounts added to {count} businesses |

**9. Edge cases**

| Category | Case | Expected behaviour |
|---|---|---|
| Empty data | A business type with no `accounts` template | Business creation for that type is refused (`SERVER_ERROR` with the admin alert NTF-10, kind `template_missing`); types are activated only with all four kinds |
| Duplicates | Additions job run twice | Second run inserts nothing (FR-M04.06-04) |
| Deleting a referenced record | A v2 draft removes account 5240 | Validation refuses: required system account missing |
| Cancellation | Draft abandoned | Deleted or left as draft; no effect |
| Concurrency | Two admins edit drafts of the same kind | Both drafts kept as separate versions; only one can be active |
| 7 days offline | — | N/A: admin only; phones receive new accounts at the next pull |
| Module disabled | — | N/A |
| Permission removed | — | Action refused |
| Closed period | New account added to a business whose lock date has passed | Allowed: adding an account posts nothing |
| Mixed digits | Code "৫২৫০" in the editor | Converted to 5250 |
| Very large values | Template with 2,000 accounts | Refused above 500 accounts [PROPOSED] |

**10. API:** admin actions only (PG-D11). Background job `ApplyTemplateAdditions` (queue `default`, per business in batches of 100, each business in its own transaction).

**11. Audit events:** `admin.template.draft_saved`, `admin.template.activated` (with approval note), `admin.template.applied`; per business `core.ledger.account.created` with `source = template`.

**12. AI:** No.

**13. Acceptance criteria**

AC-M04.06-01. Given `farm/accounts` v1 is active, when a farm business is created, then it has 46 accounts whose `template_code` equals the template codes, and the audit event records v1.

AC-M04.06-02 (negative). Given a draft that lacks account 5900, when the admin saves it, then MSG-M04.06-01 names 5900 and the draft is not saved.

AC-M04.06-03. Given v2 adds 5250 and is activated with an approval note, when "Add to existing businesses" runs for 3 farms, then each farm has account 5250 and no other account changed.

AC-M04.06-04 (negative). Given an `accounts` draft, when the admin activates it without an approval note, then MSG-M04.06-03 is shown and v1 stays active.

---
## Data dictionary additions and changes in this part

These extend Part 1 §5. Later parts use them as if they were in Part 1.

### Changed columns and constraints

| # | Table | Change | Reason |
|---|---|---|---|
| 1 | `users` | `mobile_hash` may be NULL; the unique index becomes UNIQUE (`mobile_hash`) WHERE `mobile_hash IS NOT NULL` (replaces "where `deleted_at` IS NULL") | Number release and deletion free the number (M01.05, M01.06) |
| 2 | `users` | `mobile_enc` may be NULL only when `status = 'deleted'`: CHECK (`status = 'deleted' OR mobile_enc IS NOT NULL`) | Anonymization (M01.05) |
| 3 | `users` | New `mobile_released_at timestamptz NULL` | M01.06 |
| 4 | `users` | New `photo_attachment_id uuid NULL REFERENCES attachments(id)` | M01.03 |
| 5 | `otp_requests` | `purpose` CHECK adds `delete_account`, `number_release` | M01.05, M01.06 |
| 6 | `business_invites` | `status` CHECK adds `declined`; new `resend_count smallint NOT NULL DEFAULT 0` CHECK 0–3; `token_hash` may be NULL | M02.02 |
| 7 | `businesses` | New `lat`, `lng numeric(9,6) NULL`, CHECK both NULL or both set and inside 20.5–26.7 / 88.0–92.7 | M03.08 |
| 8 | `businesses` | New `config_version integer NOT NULL DEFAULT 1`; returned as `menu_version` | M02.03 |
| 9 | `assets` | New `lat`, `lng numeric(9,6) NULL`, same CHECK | M03.08 (used by M05.02) |
| 10 | `roles` | Add [V] `version` | M02.03 optimistic edits |
| 11 | `locations` | New `change_seq bigint NOT NULL DEFAULT nextval('locations_change_seq')`, INDEX (`change_seq`); a trigger sets a new value on every update | M03.06 changes feed |
| 12 | `items` | New `catalog_key varchar(40) NULL`, UNIQUE WHERE `business_id IS NULL` | Stable catalogue identity for seeders (§5.8) and rules such as FR-M04.01-04 |
| 13 | `items` | New UNIQUE (`business_id`, `catalog_item_id`) WHERE `catalog_item_id IS NOT NULL` | One business copy per catalogue item (BR-M04.02-03) |
| 14 | `items` | Name uniqueness: UNIQUE (`item_type`, `lower(name_bn)`) WHERE `business_id IS NULL AND status = 'active'` for the catalogue; for business rows a plain INDEX (`business_id`, `item_type`, `lower(name_bn)`) and the service rule BR-M04.02-04 | Offline duplicates (OI-48) |
| 15 | `data_exports` | `scope` CHECK adds `audit_log` | M02.05 |
| 16 | `deletion_requests` | New `reason varchar(20) NULL` CHECK in (`not_useful`, `privacy`, `other_app`, `other`) | M01.05 |

### New tables

**account_security_requests** (step 4: own status and security audit; M01.06)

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

**location_imports** (step 4: own status and audit; M03.05)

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

### New `field_definitions` seed rows

| Entity | type_key | field_key | Label BN | Label EN | data_type | rules | Module | Sort |
|---|---|---|---|---|---|---|---|---|
| item | crop | `seasons` | কোন মৌসুমে হয় | Seasons grown | multi_select | options `rabi`, `kharif1`, `kharif2` | core.master | 10 |
| item | crop_variety | `seasons` | কোন মৌসুমে হয় | Seasons grown | multi_select | same | core.master | 10 |
| item | crop_variety | `duration_days` | জীবনকাল (দিন) | Days to harvest | integer | min 20; max 400 | core.master | 20 |
| business | farm | `crop_display_unit` | ফসল দেখানোর একক | Unit to show crops in | unit | dimension mass; default maund | core.business | 40 |
| business | farm | `area_display_unit` | জমি দেখানোর একক | Unit to show land in | unit | dimension area; default decimal | core.business | 50 |

### New `platform_settings` keys

All M01 keys in the table at the start of §3.1, plus:

| Key | Value [PROPOSED] | Used by |
|---|---|---|
| `business.max_owned_per_user` | 10 | M02.01 |
| `business.max_created_per_day` | 5 | M02.01 |
| `invite.ttl_days` / `invite.max_per_business_day` / `invite.max_resends` | 7 / 10 / 3 | M02.02 |
| `role.max_per_business` | 20 | M02.03 |
| `removal.accept_ops_hours` | 72 [ASSUMPTION — OI-29] | M02.03 |
| `audit.export_max_rows` | 100,000 | M02.05 |
| `locations.version` | integer, +1 per applied import or admin change | M03.06 |
| `location.max_proposals_per_user_day` | 5 | M03.07 |
| `location.import_max_rows` / `location.import_max_mb` | 100,000 / 20 | M03.05 |
| `gps.max_accuracy_m` / `gps.nearby_km` | 100 / 5 | M03.08 |
| `template.max_accounts` | 500 | M04.06 |

### Additions to the conventions in §3.0

| Item | Addition |
|---|---|
| Error codes (§3.0.3) | `INVALID_CREDENTIALS` (401, wrong number or password); `ACCOUNT_LOCKED` (423, `meta.locked_until`); `ACCOUNT_DORMANT` (403, `error.next` = `otp` or `review`). A body over 1 MB returns HTTP 413 with `VALIDATION_FAILED`. |
| Permission actions (§3.0.12) | `update_own`: edit a record the user created, still unposted, on the same Dhaka date (BR-M02.03-02). |
| Module manifest | Each permission key declares `owner_only` (bool) and `default_roles` (template role keys). |
| Sync entities (§3.0.6) | `location_proposal` (create); `item` (create, update, archive). New op flag: `duplicate_name`. |
| Sync pull `config` block | Adds `locations_version`. |
| Message keys | All keys in the Messages tables of this part, including `core.common.internet_required` and `core.common.not_found`. |

### Permission keys introduced

| Module | Keys |
|---|---|
| `core.business` | `profile.view`, `profile.update`*, `settings.update`*, `invite.view`, `invite.create`*, `invite.delete`*, `member.view`, `member.update`*, `member.delete`*, `role.view`, `role.create`*, `role.update`*, `role.delete`*, `audit_log.view`, `audit_log.export`* |
| `core.master` | `item.view`, `item.create`, `item.update`, `unit_conversion.update`* |
| `core.ledger` | `category.view`, `category.create`, `category.update` |
| `core.report` | `summary.view` |
| Referenced, defined later | `core.registry.module.update`* (Part 2b), `core.ledger.lock_date.approve`* (Part 2b), `core.ledger.owner_money.create`* (Part 4), `core.ledger.voucher.approve`* (Part 4) |
| Platform | `admin.user.update`, `admin.business.update`, `admin.account_request.view`, `admin.account_request.approve`, `admin.deletion_request.view`, `admin.audit_log.view`, `admin.audit_log.export`, `admin.location.view`, `admin.location.create`, `admin.location.update`, `admin.location.import`, `admin.location_proposal.view`, `admin.location_proposal.approve`, `admin.master.view`, `admin.master.create`, `admin.master.update`, `admin.template.view`, `admin.template.update`, `admin.template.apply` |

\* owner only (BR-M02.03-01).

### Page list additions and changes (§4.3)

| Page | Change |
|---|---|
| PG-A06 | On first registration also asks the user's name (M01.01) |
| PG-A09 | Adds "সাহায্য চাই" for dormant accounts and "এই নম্বরটি এখন আমার" for number release (M01.06) |
| PG-A61 | Adds section "একক": মণ, বিঘা, কাঠা values with their source (M04.03) |
| PG-D04 | Adds tab "নিরাপত্তা অনুরোধ" (M01.06) |
| PG-W22 (new) | অ্যাকাউন্ট মুছুন / Delete account, public web page `/account/delete` (M01.05; Google Play rule, AUD A-10 [UNVERIFIED]) |

### Notification IDs reserved (full specification in Part 6 §7)

| ID | Event | Channel | Sub-modules |
|---|---|---|---|
| NTF-01 | OTP code, with the purpose-specific texts `otp.code_change_mobile`, `otp.code_delete` and `otp.code_export` (purpose `data_export`, M26.07) | SMS | M01.01, M01.02, M01.05, M01.06, M26.07 |
| NTF-02 | Staff invite | SMS | M02.02 |
| NTF-03 | Security alert: password reset or changed; mobile change requested, done or cancelled; account review (dormant recovery, number release) approved or rejected, by SMS to the number that made the request | SMS and push | M01.02, M01.06 |
| NTF-04 | Invite accepted or declined; member left | In-app (owner) | M02.02, M02.03 |
| NTF-05 | Removed from a business; role changed | In-app and push (member) | M02.03 |
| NTF-06 | Village proposal approved, merged or rejected | In-app (proposer) | M03.07 |
| NTF-07 | Account deletion requested and completed; deletion cancelled (in-app to the members who were told of the request) | SMS and in-app | M01.05 |
| NTF-08 | OTP daily cap at 80% and 100%; device-code space at 50% | Admin in-app | M01.01 |

### Corrections made to Part 1

Folded into the earlier parts in v0.2; see the correction history (Part 6c, Appendix B, which keeps every row with its fold status).

## New open issues in this part

| OI | Question | Why it matters | Blocks | Options and recommendation | Decision owner | Needed before | Source |
|---|---|---|---|---|---|---|---|
| OI-32 | Approve the account and access values: OTP 6 digits, 5 minutes, 3 per hour and 5 per day; password 8–64; lock after 5 and 10 failures; token idle 60 days; PIN 4–6 digits; dormant after 180 days; 72-hour hold; 30-day deletion grace; at most 10 businesses per user | Security, SMS cost and usability for farmers | M01, M02.01 | Approve as listed, then tune after the pilot | Product owner | MS1 | Plan rule 12, new |
| OI-33 | What evidence lets support reopen a dormant account or release a recycled number, and who reviews? | An OTP alone must not open an old account (AUD C-02 [UNVERIFIED]) | M01.06 | Recommend: Operations reviews with the checklist in BR-M01.06-04; the lawyer confirms the record-keeping | Product owner, lawyer | MS1 | AUD C-02 |
| OI-34 | When an owner with active staff deletes the account, close the business (current design) or transfer ownership? | Staff lose access; R1 has no transfer feature | M01.05 | Recommend: close in R1; ownership transfer as a suggestion for R2 | Product owner | MS1 | New |
| OI-35 | Should an owner be able to close a business without deleting the account? | Not in any sub-module | M02.01 | Suggestion only; recommend after the pilot | Product owner | MS4 | New (suggestion) |
| OI-36 | Lowest location level a business must give | Reports by area and pilot targeting | M02.01 | Recommend: upazila required; union or village encouraged | Product owner | MS1 | New |
| OI-37 | Is a village under a union or under a union ward? | Plan §5 shows Union → Ward → Village; source lists often have no ward | M03.03, M03.04 | Recommend: allow both parents | Product owner | MS1 | Plan §5 |
| OI-38 | Parent of a metro thana: district or city corporation? | Tree shape | M03.02 | Recommend: district, with ward links | Product owner | MS1 | Plan §5 |
| OI-39 | Approve change handling: rename and move in place; merge and retire keep old rows with `replaced_by_id`; reports group by today's tree | Old reports would show today's names and boundaries | M03.09, M23.04 | Approve | Product owner | MS1 | M03.09 |
| OI-40 | Who obtains the gazette and BBS files (villages included), which edition, and may they be used freely? | The import has no data without them | M03.05, MS1 exit | Recommend: operations lead obtains the pilot district first | Product owner | MS1 | Plan §5 |
| OI-41 | May businesses add their own crops, activity types and product categories in R1? | Keeps reports comparable vs flexibility | M04.01, M04.02, M04.04 | Recommend: no new crops, activity types or categories; varieties, items and expense খাত yes | Product owner | MS1 | New |
| OI-42 | Is the মণ value one per business, or per item or market (for example 42 kg for paddy in some হাট)? | Wrong quantities and prices | M04.03 | Recommend: business value plus optional item value; guard range 30–50 kg | Product owner | MS1 | AUD A-08 |
| OI-43 | May the GPS of plots and businesses be collected and stored, and with which consent? | Location is personal data under the 2026 Act (AUD A-04 [UNVERIFIED]) | M03.08, M05.02 | Recommend: optional, explained at capture, covered by the privacy policy; lawyer confirms | Lawyer | MS2 | LEG-12 |
| OI-44 | When a template changes, add the new accounts to existing businesses automatically, or ask each owner? | Consistency vs owner control | M04.06 | Recommend: add automatically, never rename or remove | Accountant | MS3 | New |
| OI-45 | Send staff invites by SMS (cost) or only show them when the person signs in? | SMS cost and reach | M02.02 | Recommend: SMS, limited to 10 per business per day and 3 resends | Product owner | MS1 | New |
| OI-46 | Should Android SMS auto-read be enabled for HisabDali OTP messages? | OTP SMS must fit one segment with the approved locale name and hash | M01.01, NTF-01 | Brand decided: HisabDali (হিসাবডালি). Enable auto-read after a signed Android build passes the OTP smoke test. Keep manual OTP entry available. | Product owner | MS1 | Plan Q20 |
| OI-47 | Confirm the season date ranges and the rice season labels (বোরো = রবি, আউশ = খরিফ-১, আমন = খরিফ-২) | Default season and yield grouping | M04.01, M06.01 | Confirm with an agronomist from DAE or the pilot | Product owner | MS2 | New |
| OI-48 | Items with the same name created offline on two phones: accept and flag, or reject? | Rejecting blocks the entries that use the item | M04.02 | Recommend: accept and flag `duplicate_name`; a merge tool later | Product owner | MS2 | New |

---

End of Part 2a. Reply "continue" for Part 2b: §3 features for MS1 — M13.01 and M13.11 Ledger and posting service, M22.01 SMS, M24.01–M24.03 Admin, M25.01 and M25.07 Sync foundation, M26.01, M26.04 and M26.06 Security and compliance, M31.01–M31.06 Module registry.
