# Build notes — Portal, staff and admin users (MS1b)

Status: built in the app, not yet run against a database. Only `php -l` ran in the build
environment; no migrations, artisan or tests were run there.

These notes list where the first build differs from the SRS text, so the SRS and the code
can be brought back in line once the owner confirms.

## Where the build differs from the SRS

| # | SRS says | Build does | Why |
|---|---|---|---|
| BN-01 | Staff invites have their own table (M02.02) | Invites are rows in `memberships` with `status = invited`, `invite_expires_at`, `invite_resends` | One table for a person's place in a business; invite → active is a status change |
| BN-02 | Admin role assignments in `admin_role_assignments` (M24.01) | `platform_admins.roles` is a JSON list of role keys | Few admins, few roles; easy to move to a table later |
| BN-03 | Invite permission key `core.business.invite.create` | `core.business.member.create` covers invite | Inviting is how a member is added |
| BN-04 | "Deactivate" a staff member | Status `removed` ("বন্ধ"), with a required reason; can be invited again | Same effect; keeps history |
| BN-05 | Invite SMS is sent | Invite SMS text is built and shown as a preview; sending waits for the SMS provider (Bulk SMS BD) setup | Provider and sender ID not approved yet |
| BN-06 | Accepting an invite | Needs a verified mobile (`mobile_verified_at`) on the account | Stops someone accepting for a number they don't hold |
| BN-07 | 10 invites per business per day (OI-45) | Counted from invites whose `invite_expires_at` was set today, so resends count too | Simple and stops SMS abuse |
| BN-08 | M02.02: staff joins only by SMS invite and "যোগ দিন" | Adding staff works without SMS (owner's rule, 13 Dec 2026): (1) the owner types the number and checks it; only "account exists / no account" is shown, never a name. (2) Account exists: only an invite, no password; the person taps "এই দোকানে যোগ দিন" after log in. (3) No account: the owner may give a temporary password in person; the account is made with `must_change_password`, the person is active staff at once and must set their own password before anything else opens (RequirePasswordChange). (4) Or no password: the invite waits for the number; on sign-up the invite is tied to the account, and with a verified number it becomes active on its own. A verified sign-up may take over an owner-made account never opened (`added_by`, still must change). SMS invite is optional, only with SMS balance. The owner never sets, sees or changes an existing account's password. | Shops without SMS balance can still add staff |
| BN-09 | M10.01: the earlier balance (আগের হিসাব) is posted as an `opening_balance` voucher through M13.08, balances read from `party_balances` | Until the ledger (M13) is built, one earlier balance is kept on the party row (`opening_side` receive/pay, `opening_amount`, `opening_date` default today, `opening_note` default "পুরনো খাতা থেকে"), set only on create; the party's balance and the list totals use it. Merge, erase, export and the full ledger (M10.02) wait for M13. Opening rows need `core.party.party.create` for now (no `core.ledger.opening.create` key yet). `village` is free text until the M03.06 location picker. Roles follow modules: worker with M07 or M79, landlord with M05 (M10.04). `core.party.party.delete` is now Owner-only (FR-M10.01-09). | When M13.08 lands, move each row into one opening voucher and drop the columns |
| BN-10 | M02.01 settings in `businesses.settings` | Built as written: `document_language` (bn), `reversal_needs_owner_approval` (off), `low_stock_alert` (on); name unique per owner after trimming and lower-casing; type read-only; max 10 businesses noted on the page (OI-32, not yet enforced at setup) | — |

## Admin dashboard (redesign, 13 Dec 2026)

PG-A01 now shows: 6 KPI cards with trend and sparkline (users, businesses, new signups, HisabDali's own fee income behind `admin.report.view`, paid subscriptions, SMS balance), a 12-month signups and income chart, businesses by plan, recent signups, the review queue, top business types, system status, support tickets and quick actions. Signups, income, plans, queue, status and tickets are sample figures until those modules exist. No business's books are shown (FR-M24.02-09).

## Defaults used for the open decisions (to confirm)

| Open item | Default built |
|---|---|
| OI-14 role templates | Manager, Data entry, Viewer (owner is fixed, not a role) |
| OI-12 login | Password on the web; PIN only to unlock the phone app (later) |
| OI-54 admin security | TOTP for every admin; 5 wrong tries lock for 15 minutes; 30-minute idle and 12-hour session limit; at least 2 super admins |
| OI-45 invites | SMS invite, 10 per day per business, 3 resends per invite |
| OI-17 admin and books | No admin role can open a business's books |
| OI-55 support and mobile numbers | Support sees masked numbers; a full number needs step-up, a reason and an audit entry (step-up screen not built yet) |
| OI-01 second super admin | Sample record "দ্বিতীয় অ্যাডমিন" in local demo data only; real person to be named |

## Not verified yet

- BN-08 takeover and auto-join with a verified number wait for the real OTP: in MS1a the OTP is a sample, so `otpVerified()` is false, a sign-up on an owner-made number is refused, and auto-join stays a pending invite.
- The number check tells whether any number has an account; the create page has no own rate limit yet (consider throttle on panel.staff.create).

- Route middleware order: `OpenBusiness` is placed before `SubstituteBindings` with
  `prependToPriorityList`. Needs a real run to confirm business-scoped route binding.
- Feature tests for portal access, staff, roles, admin access and TOTP are written but not run.
