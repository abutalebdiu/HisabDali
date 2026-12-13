# Sync queue, duplicates and conflicts (M25.02, M25.03, M25.04)

Server side, batch 8 (Agent D). The push and pull endpoints, `SyncEntities`
and the writers are Agent C's; this part answers each change through
`Support/SyncInbox::apply()`, keeps the answers (`sync_receipts`), counts
server errors (`sync_failures`), and keeps the changes that need a person
(`sync_conflicts`, page `panel.sync_conflicts.index`, "মেলাতে হবে").

Every number below is a setting under `config('hisabdali.sync.*')`
(`Support/SyncQueueSettings::DEFAULTS`) and is sent to the phone in the pull
config (`SyncQueueSettings::phoneConfig()`); the phone must use the values it
receives, not the defaults written here.

## Queue and retry rules for the phone app

### When to send

1. Start a sender run on: app start; 10 s after a save (one run for several
   quick saves, `after_save_seconds`); a network becoming available; every 15
   minutes in the background while a network is available
   (`background_minutes`, WorkManager with "network connected"); and the
   "এখন পাঠান" button.
2. Only one run at a time on a phone. A trigger during a run queues exactly
   one more run after it (FR-M25.02-02).
3. Background runs show no notification; a run the person started shows
   progress (MSG-M25.02-01).

### What to send, in what order

1. The open business first, then the others by their oldest unsent op
   (BR-M25.02-02).
2. Inside a business: `local_seq` order. Take ops that are `pending`, whose
   `next_try_at` has passed and whose `depends_on` ops are all done.
3. At most 100 ops and 1 MB per batch (`batch_max_ops`, `batch_max_bytes`);
   one op at most 256 KB (`op_max_bytes`). Bodies over 1 KB are gzipped.
4. Repeat until nothing is sendable, then pull up to 10 pages
   (`pull_pages_per_run`); the rest of the pull waits for the next run.
5. Then start the uploads whose attachment record the server has already
   applied (see Uploads).

### Each op

- `client_uuid` (the op id) is made once, when the form opens, and kept
  across Save retries, app restarts and edits before saving. For a create it
  is also the new record's id (FR-ID-02, FR-M25.03-03).
- An update or other action names its record in `record_id` (server id or
  the record's `client_uuid`) and sends `base_version` (the version the phone
  last saw) and `base_values` (the old value of every field it sends). Without
  `base_values` every field that differs from the server becomes a conflict
  (FR-M25.04-05).
- Several unsent updates of one record may be folded into one op before
  sending; the folded op keeps the oldest `base_values`.
- Resend a batch with the same `batch_id` only when the outcome of the first
  send is unknown (no answer). A corrected rejected op gets a new
  `client_uuid`; its record keeps its id (FR-M25.03-12).
- Before saving a voucher or activity, look for a local look-alike
  (BR-M25.03-04: same type, date, amount or quantity, same party or same
  operation; for vouchers without a party the same payment accounts; made by
  another person, or by the same person within 10 minutes) and show
  MSG-M25.03-01 with "তবুও সংরক্ষণ" and "ফিরে যান".

### Answers the server gives per op (SyncInbox)

| status | error_code | Final (kept 30 days, replayed) | What the phone does |
|---|---|---|---|
| `applied` | — | yes | Mark done; store `server_id`, `version`, `record`. `noop: true` = nothing needed changing. `flags` may hold `possible_duplicate` (show "Sent with warning"). `merged_fields` = fields someone else changed that the phone must now take from the pull. |
| `duplicate` | — | yes | Same as applied (`replayed: true`): this op was applied before. |
| `conflict` | `VERSION_CONFLICT` | yes | Keep the op as `conflict`; show the compare screen from `conflict.current`, `conflict.conflicts` (field, base, mine, theirs, changed_by, changed_at) and `conflict.clean_fields`. |
| `rejected` | `NOT_FOUND` | yes | The record was deleted meanwhile: offer "নতুন করে তৈরি করুন" (a new create with a new id) or "আমার বদল বাদ দিন". |
| `rejected` | `INVALID_TRANSITION` | yes | Closed, posted or reversed first. `current` shows the record (and `reversed_by`); a reverse op that lost becomes `superseded`. |
| `rejected` | `VALIDATION_FAILED`, `ID_CONFLICT`, `FORBIDDEN`, `UNKNOWN_ENTITY`, `UNSUPPORTED_ACTION`, `PERIOD_LOCKED`, `INSUFFICIENT_STOCK` | yes | Show `error` (and `errors` per field); the person corrects it and saves again (new `client_uuid`). |
| `rejected` | `MODULE_DISABLED`, `BUSINESS_SUSPENDED`, `BUSINESS_LIMITED` | no | Op `held`; send again when the module or business is back (BR-M25.01-06). |
| `rejected` | `SERVER_ERROR` | no | Op back to `pending`, `server_error_count + 1` (see Retries). Keep `support_code`. |

Only final answers are kept and replayed (FR-M25.03-11). The same
`client_uuid` with a held or server-error answer runs again when it comes
again.

### Retries

1. Network failure, timeout (30 s, `request_timeout_seconds`), HTTP 502, 503
   or 504: ops back to `pending`, `attempts + 1`, `next_try_at` from the retry
   list `retry_seconds` = 30, 60, 120, 300, 900 s, then every 900 s. The list
   starts again from 30 s after any successful push (BR-M25.02-01: a failure
   at 10:00:00 retries at 10:00:30, 10:01:30, 10:03:30, 10:08:30, 10:23:30,
   then every 15 minutes).
2. Whole request `RATE_LIMITED`: wait the `Retry-After` seconds (30 pushes a
   minute per device).
3. Whole request `TOKEN_EXPIRED`: ops `held`, banner MSG-M25.02-08, send
   again after sign-in. `APP_VERSION_UNSUPPORTED`: ops `held`, update screen.
   `DEVICE_REVOKED`: wipe the business data on the phone (M25.01, M25.06).
4. Op `SERVER_ERROR` 5 times (`stuck_after`): the op becomes `stuck`. It is
   retried every 6 hours (`stuck_retry_hours`) and on "আবার চেষ্টা"; ops that
   depend on it wait; all other ops keep going. Show the support code (first
   8 characters of the op id, a dash, the last `trace_id`; the server's
   `support_code` is the same) and raise NTF-16 once on the phone. The server
   lists the same change under "আটকে আছে" on the panel page.
5. Unsent ops and the last successful push older than 72 hours
   (`not_sent_warning_hours`): show MSG-M25.02-05 on the home screen until the
   next successful push.

### Uploads

A separate queue, never inside ops (FR-M25.02-06). One file at a time after
the run's ops, on any network unless "ছবি শুধু Wi-Fi-তে পাঠান" is on. Same
retry list. After 7 days without success (`upload_fail_days`) the row is
`failed`, the record shows "ছবি যায়নি", and NTF-17 is raised on the phone.
An upload failure never blocks or rejects its entry. Timeout per upload 120 s
(`upload_timeout_seconds`).

### Conflicts on the phone

1. The person answers on the compare screen, per field "আমারটা" or
   "এখনকারটা", or for the whole change:
   - "এখনকারটা রাখুন": drop the op locally;
   - "আমারটা রাখুন": send a new update op (new `client_uuid`) with the chosen
     fields, `base_values` = the server's current values, the new
     `base_version`, and `resolves_client_uuid` = the conflicted op's id. The
     server closes its conflict row when that op is applied;
   - "নতুন করে তৈরি করুন" (deleted or closed record): a create op with a new
     id and `resolves_client_uuid`.
2. With each push the phone reports how many conflicts it still holds
   (`open_conflicts`); at 0 the server closes that device's open rows
   (`SyncConflicts::deviceReported`, called by Agent C's push endpoint).
3. A conflict open for 72 hours (`conflict_remind_hours`) reminds its maker
   (NTF-16, server side, hourly job). The same change can also be settled on
   the web panel by its maker or the owner.

## Server rules (for reference)

- One answer per (business, `client_uuid`), kept 30 days (`receipt_days`),
  purged daily. Records keep their own client id check after that (FR-ID-03).
- Conflict classes (BR-M25.04-01): `posted` (vouchers, stock movements,
  ledger entries: never merged, corrected by reversal), `merge_fields`
  (masters and open work: field rule BR-M25.04-02, merge groups such as the
  location fields, merge sets such as party roles) and `no_merge` (business
  settings). An entity in `SyncEntities` may declare `conflict_class`,
  `merge_groups` and `merge_sets`.
- `version` columns: added by migration `2026_12_13_283300` where missing
  (parties, items, unit_conversions, stock_locations, assets, documents,
  attachments); models use `Support/HasSyncVersion` to raise it once per
  saved change.
- Web forms: the `IdempotentRequest` middleware with the partial
  `sync::partials.idempotency_key` saves a money or stock form once however
  often it is sent (FR-M25.03-05, -06).
