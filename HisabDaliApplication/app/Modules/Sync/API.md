# Sync API (M25.05 pull and push, M31.04 server checks)

Written by hand in batch 8 (Agent C). The phone app is not in this repository; this
file is the contract it codes against. Applying a pushed change (idempotency,
conflicts, the "to be matched" page) is Agent D's `SyncInbox`; see its docblock.

All three endpoints sit in the panel group (`auth` + `business`), answer JSON only and
go through `SyncApiGuard`.

| Method | URL | Route name | What |
|---|---|---|---|
| POST | `/panel/api/sync/push` | `panel.api_sync_push` | Send changes made on the phone |
| GET | `/panel/api/sync/pull` | `panel.api_sync_pull` | Get changes made elsewhere |
| GET | `/panel/api/sync/status` | `panel.api_sync_status` | Business state, this device, what may be pulled and pushed |

## Requests: headers and session

| Header | Needed | Meaning |
|---|---|---|
| `Accept: application/json` | Y | Errors come as JSON |
| `Content-Type: application/json` | push | A push must be a JSON body (`sync.require_json`) |
| `X-XSRF-TOKEN` | push | The panel group runs the web CSRF check: send the `XSRF-TOKEN` cookie value back in this header (Laravel decrypts it). No exemption is asked for. |
| `X-Device-Id` | phone | The device UUID from sign-in (`user_devices.device_uuid`). Also read from `device_uuid` / `device_id` in the body. A signed-out device gets 401 `DEVICE_REVOKED`. |
| `X-App-Build`, `X-App-Platform` | phone | Build number and `android` / `ios`. A push from a build below `app_versions.min_push_build` gets 426 `APP_VERSION_UNSUPPORTED` with the version answer of `GET /panel/app-version` (`panel.app_version_check`). Without a build (the web) no version check is made. |
| `X-Business-Id` or `?business=` | N | The business to sync. It must be the one the panel opens for this person; a business the person is not an active member of answers 404 `NOT_FOUND`. `?business=` also switches the open business (OpenBusiness). |

## Errors (§3.0.3 shape)

Every error that stops a whole request:

```json
{ "error": { "code": "MODULE_DISABLED", "message_key": "core.registry.module.disabled",
             "message": "এই সুবিধা এই ব্যবসায় বন্ধ আছে", "module": "core.sync", "trace_id": "01JF…" } }
```

| Code | HTTP | When |
|---|---|---|
| `UNAUTHENTICATED` | 401 | Not signed in (Laravel's own 401 when the session is gone) |
| `DEVICE_REVOKED` | 401 | This device was signed out (M01.05, M25.06) |
| `NOT_FOUND` | 404 | Not a member of the business named; a record that is not there (per op) |
| `MODULE_DISABLED` | 403 | Module off or not reaching this business (pilot); per op: held on the phone |
| `BUSINESS_SUSPENDED` | 403 | Push to a suspended or closed business |
| `BUSINESS_LIMITED` | 403 | Push while the free limit is reached, only when `sync.block_push_when_limited` (FR-M31.04-11 hook; off in R1) |
| `FORBIDDEN` | 403 | Per op: the role lacks the action's key |
| `VALIDATION_FAILED` | 422 | Bad body, batch too big, unreadable cursor; per op: the form's rules (`errors` per field) |
| `UNKNOWN_ENTITY` | 422 | Per op: not a synced entity |
| `UNSUPPORTED_ACTION` | 422 | Per op: the entity cannot take that action from the phone |
| `ID_CONFLICT` | 409 | Per op: the same client id came before with other data (FR-ID-03) |
| `VERSION_CONFLICT` | 409 | Per op: status `conflict` (M25.04) |
| `INVALID_TRANSITION` | 409 | Per op: status not reachable, record closed or still referred to, already reversed |
| `PERIOD_LOCKED` | 409 | Per op: a service that posts only online refused a locked date |
| `INSUFFICIENT_STOCK` | 409 | Per op: stock would go below zero (not for a sale: it is kept and marked as a shortage) |
| `DEPENDENCY_REJECTED` | 409 | Per op: an op it `depends_on` in this batch was not applied |
| `APP_VERSION_UNSUPPORTED` | 426 | Push from a build that may no longer push |
| `RATE_LIMITED` | 429 | More than `sync.push_rate_per_minute` (30) pushes or `pull_rate_per_minute` (60) pulls a minute per person and device; `Retry-After` header |
| `SERVER_ERROR` | 500 | Per op: unexpected; not final, send again later (`trace_id`, `support_code`) |

Per-op codes come inside the push result (`status: "rejected"`, `error_code`, `error`), not as the HTTP status.

## POST /panel/api/sync/push

Either shape. The contract shape:

```json
{ "device_uuid": "0193fa00-…-0777", "pending_ops": 3, "open_conflicts": 0,
  "changes": [
    { "entity": "party", "op": "create", "client_uuid": "0193fa11-…-p001",
      "client_time": "2026-12-16T17:20:00+06:00",
      "data": { "name": "রহিম মিয়া", "mobile": "01711000789", "roles": ["customer"] } },
    { "entity": "party", "op": "update", "client_uuid": "0193fa11-…-o002", "record_id": "0193fa11-…-p001",
      "base_version": 1, "base_values": { "mobile": "01711000789" }, "data": { "mobile": "01911000789" },
      "depends_on": ["0193fa11-…-p001"] },
    { "entity": "operation", "op": "update", "client_uuid": "0193fa11-…-o003", "record_id": "…cc03",
      "base_version": 4, "data": { "status": "harvesting", "on": "2026-12-16" } },
    { "entity": "voucher", "op": "delete", "client_uuid": "0193fa11-…-o004", "record_id": "…v77",
      "data": { "reason": "ভুল দামে লেখা হয়েছিল" } } ] }
```

The SRS §3.0.6 shape (`ops`, `op_id`, `action`, `id`, `payload`, `device_time`) is accepted as well:

```json
{ "batch_id": "0193fa…b031", "device_id": "…0777", "app_build": 132,
  "ops": [ { "op_id": "0193fa…o01", "entity": "operation", "action": "transition", "id": "…cc03",
             "base_version": 4, "device_time": "2026-12-16T17:20:00+06:00", "depends_on": [],
             "payload": { "to": "harvesting" } } ] }
```

Rules:

* **IDs.** A create is keyed by the record's own UUID (`client_uuid`, or `id` in the SRS shape): the
  server keeps it as the record's id or `client_uuid`, so later ops and other phones use the same
  id. Every other op is keyed by its op id (`client_uuid` / `op_id`) and names its record in
  `record_id` / `id`. Sending the same op again returns the first answer (`duplicate`).
* **Actions.** `create`, `update`, `delete` (contract) and also `archive`, `reverse`, `transition`
  (SRS). The contract shape writes them as: archive = `update` with `data.status = "archived"`
  (and `reason`); transition = `update` with `data.status = <to>` and optional `on`, `reason`;
  reverse = `delete` of a voucher or harvest with `data.reason`. A status change carries nothing
  else (`VALIDATION_FAILED status_alone`).
* **base_version.** Send the version the phone holds on every update, archive and transition. Without
  it the server cannot tell a clean change from a conflict, and every changed field is matched by
  hand (M25.04).
* **Payload** = the online form's body (FR-M25.05-02): money in taka (`"1250.50"`), dates `Y-m-d`,
  Bangla digits accepted. The same validation runs; the web's warnings (area, overlap, over-plan)
  never refuse an op.
  The body of a `voucher` create is `voucher_type` plus the body of that type's form: `sale`, `collection`,
  `sale_return` (plus `sale_id`), `expense`, `income`, `purchase`, `supplier_payment`, `account_transfer`,
  `owner_money` (`in` or `out`; to another business only online). No `_form` or `token` is needed, and
  keys the form does not know are dropped. Example:

  ```json
  { "entity": "voucher", "op": "create", "client_uuid": "0193fa11-…-v001",
    "data": { "voucher_type": "expense", "voucher_date": "2026-12-22",
              "lines": [ { "account_id": "…5130", "amount": "১৫০০", "description": "সেচের পানি" } ],
              "payments": [ { "account_id": "…1010", "amount": "500" } ], "party_id": "…p001" } }
  ```
* **Order.** Ops are applied in the order sent. `depends_on` lists op ids (or create ids) of this
  batch; if one of them was not applied, this op is `DEPENDENCY_REJECTED`.
* **Limits.** At most `sync.batch_max_ops` (100) ops and `sync.batch_max_bytes` (1 MB) per request,
  else 422 for the whole batch.
* **Checks per op, in order:** entity known and action allowed for it; the record's module on
  (`MODULE_DISABLED`, the phone holds the op); the business open for writes; the action's key for
  this record (voucher type, asset type, operation type) — then SyncInbox (idempotency, conflict,
  the writer through the owning module's service).

Answer (200):

```json
{ "batch_id": "0193fa…b031", "server_time": "2026-12-16T17:21:00+06:00",
  "results": [
    { "op_id": "0193fa11-…-p001", "entity": "party", "action": "create",
      "client_uuid": "0193fa11-…-p001", "status": "applied", "server_id": "0193fa11-…-p001", "version": 1,
      "error": null, "error_code": null, "conflict": null, "flags": [], "noop": false, "replayed": false },
    { "op_id": "0193fa11-…-o009", "entity": "stock_location", "action": "create",
      "status": "rejected", "error_code": "MODULE_DISABLED", "error": "এই সুবিধা এই ব্যবসায় বন্ধ আছে",
      "module": "core.inventory", "held": true } ] }
```

`status`: `applied` | `duplicate` | `conflict` | `rejected`. Further fields from SyncInbox:
`errors` (per field), `merged_fields`, `current` (INVALID_TRANSITION), `trace_id` and `support_code`
(SERVER_ERROR), `conflict` (VERSION_CONFLICT details).

Entities and actions the phone may push (more come from module `sync.php` manifests):

| Entity | Actions | Key |
|---|---|---|
| `party` | create, update, archive | `core.party.party.create` / `.update` |
| `item` | create, update, archive | `core.inventory.item.create` / `.update` |
| `location_proposal` | create | any member (own proposals) |
| `stock_location` | create, update, archive | `core.inventory.stock.store` |
| `asset` | create, update, archive, delete | the asset type's keys (M33.01) |
| `operation` (crop cycles) | create, update, transition, delete | `agri.crop_cycle.cycle.*`; a transition also needs the key its step names |
| `activity` | create, update, transition (`cancelled`) | `agri.crop_cycle.activity.create` / `.update` or `.update_own` / `.reverse` |
| `voucher` | create, reverse | the voucher type's keys (sale, collection, sale_return, purchase, supplier_payment, expense, income, account_transfer, owner_money …) |
| `harvest` | create, reverse | `agri.harvest.harvest.create` / `.reverse` |
| `meter_reading` | create, delete (the newest only) | `core.ledger.meter.reading` / `.update` |

## GET /panel/api/sync/pull

| Query | Default | Meaning |
|---|---|---|
| `since` (or `cursor`) | empty | The `next_since` of the last page; empty = first download. Opaque: store and send back, never read it. |
| `limit` | 500 | 50–500 changes per page (`sync.pull_limit`) |
| `entities` | all | `a,b` — re-download only these (after `resync_entities`), from an empty cursor, beside the normal feed |
| `format` | — | `srs` = `changes` as one list of `{entity, action: upsert|delete, record|id}` |

Answer (200):

```json
{ "changes": { "party": [ { "id": "…p001", "name": "রহিম মিয়া", "version": 2, "all_roles": [ … ], "updated_at": "…" } ],
               "voucher": [ { "id": "…", "voucher_type": "sale", "lines": [ … ] } ] },
  "deletes": { "operation": ["…cc09"] },
  "server_time": "2026-12-16T17:21:00+06:00",
  "next_since": "eJyrVkpLz…", "next_cursor": "eJyrVkpLz…", "has_more": false,
  "config": { "enabled_modules": ["core.party", "agri.crop_cycle", …],
              "entities": ["business_config", "member", "account", "party", …],
              "resync_entities": [], "purge_entities": [], "hidden_entities": [],
              "history_from": "2025-11-11", "server_time": "…",
              "settings": { "retry_seconds": [ … ], "background_minutes": 15, "batch_max_ops": 100, … },
              "messages": { "core.sync.history_online": "2025-11-11-এর আগের তথ্য দেখতে internet লাগবে" } } }
```

* Apply a page and store `next_since` in one local transaction (FR-M25.05-09). Keep pulling while
  `has_more` is true. Rows are upserts by `id`; `deletes` are ids to remove.
* Only entities whose module is on and whose view key the person holds are read; vouchers by their
  type's view key, assets and operations by their type's keys, owner-money entries only for the Owner.
* `resync_entities`: download these from scratch (`entities=…`, empty `since`) — gained a view key
  or a module came back. `["*"]` = the cursor is older than `sync.tombstone_days` (90): push unsent
  ops, then download the whole business again (MSG-M25.05-02).
* `purge_entities`: the role lost the view key — delete local rows and their unsent ops after
  MSG-M25.05-03.
* `hidden_entities`: the module was switched off — keep the rows, hide them (MSG-M31.04-03).
* History entities (vouchers, ledger entries, stock movements, activities, harvests, attendance,
  wage payments, machine use, meter readings, cash counts, closed operations) cover
  `history_from` onward (`sync.history_days`, 400). Older data is read online (MSG-M25.05-04).
* Download order: config and definitions, masters, balances and open work, history; one entity is
  read to its end before the next begins.
* A cursor that cannot be read: 422 `VALIDATION_FAILED` — push unsent ops, then start again with an empty `since`.

## GET /panel/api/sync/status

```json
{ "server_time": "…",
  "business": { "id": "…f001", "name": "…", "status": "active", "limited": false, "push_allowed": true, "push_block": null },
  "device": { "device_uuid": "…0777", "last_pull_at": "…", "last_full_pull_at": "…", "last_push_at": "…",
              "last_push_counts": { "applied": 4, "duplicate": 0, "conflict": 0, "rejected": 1 }, "pending_ops": 3 },
  "open_conflicts": 0,
  "entities": { "party": { "module": "core.party", "tier": 1, "history": false, "push": ["create", "update", "archive"], "schema": 1 } },
  "history_from": "2025-11-11", "settings": { … } }
```

`push` lists the actions that need no record type; type-dependent actions (vouchers, assets) are
checked per op.

## Stand-ins and limits (batch 8)

* The SRS feed is `sync_changes` with `(txid, seq)` and a `pg_snapshot_xmin` horizon. That needs
  every module to write the feed in its own transaction, which this batch may not change. Pull uses
  keyset positions on each table's `updated_at` (ledger entries `posted_at`, stock movements
  `created_at`) and `id`, waits `sync.pull_lag_seconds` (2) for transactions to finish, sends
  soft-deleted rows and `sync_tombstones` as deletes. A transaction longer than the lag that commits
  an older `updated_at` can be missed until the record changes again; the cursor is opaque so the
  feed can be swapped without a phone change.
* Every voucher a phone may push posts on the sync channel (sales, collections, returns, expense
  and income since batch 21), so a locked date is posted late with the flag `posted_late`
  (FR-M25.05-08) and a sale is never refused for lack of stock. Services that post only online
  (crop-cycle hooks) still answer `PERIOD_LOCKED`.
* Pulled only for now (no writer yet): attendance, wage payments, machine use, workers, schedules,
  documents, loans, cash counts, unit conversions, lots.
