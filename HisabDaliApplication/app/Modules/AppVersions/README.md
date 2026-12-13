# AppVersions (M25.07) and client IDs (M25.01)

## App versions (M25.07)

Two tables:

- `app_releases`: every build that was shipped (platform, version name, build, local schema version, force update, release date, notes in bn and en, status draft / live / withdrawn). Admin list at `/admin/app-versions`.
- `app_versions`: one row per platform with the three thresholds of SRS PG-D17: `min_push_build <= min_supported_build <= latest_build`, plus the update message (bn, en) and the store link. Edited at `/admin/app-versions/platform/{android|ios|web}/edit`.

A release that is saved as **live** raises `latest_build`; a live release with **force update** also raises `min_supported_build`. Thresholds are never lowered by a release, and `min_push_build` is only changed by hand. Every change needs a reason and is written to the audit log (`admin.app_version.release_added`, `release_updated`, `updated`).

### Version check

`App\Modules\AppVersions\Support\VersionCheck::answer($platform, $build, $schema = null)` follows BR-M25.07-01:

| build | state | action |
|---|---|---|
| `>= latest_build` | `current` | `ok` |
| `>= min_supported_build` | `update_available` | `update_suggested` |
| below | `update_required` | `update_required` |

`push_allowed` is true when `build >= min_push_build`. With no row for a platform the answer is `current`. With `schema` the answer also has `db_schema_state` (`ok`, `too_new`, `upgrade_with_update`).

Endpoint now: `GET /panel/app-version?platform=android&build=104&schema=2` (route `panel.app_version_check`, signed in). The build can also come in the `X-App-Build` header, and Bangla digits are accepted. Errors are `422 {"error":{"code":"VALIDATION_FAILED",...}}`. The SRS endpoint `GET /app/version` is public, so the app can ask before sign-in; it needs a line in `routes/web.php` (see the batch report).

## Client IDs (M25.01, FR-ID-03)

Records made on a phone while offline get their ID on the phone. When the phone sends the same record again (a retry after a lost answer), the server must give back the first copy, not make a second one.

### Table

```php
use App\Support\Sync\ClientId;

Schema::create('sales', function (Blueprint $table) {
    $table->uuid('id')->primary();
    $table->foreignUuid('business_id')->constrained();
    ClientId::addColumns($table);                  // client_uuid + unique (business_id, client_uuid)
    // ClientId::addColumns($table, hash: true);   // also client_hash (sha256 of the payload)
});
```

### Model

```php
use App\Support\Sync\HasClientId;

class Sale extends Model
{
    use HasClientId;

    // protected string $clientIdColumn = 'id';   // when the client's UUID is the primary key (SRS)
    // protected function clientIdScope(): ?string { return 'business_id'; }
    // protected function clientHashColumn(): ?string { return 'client_hash'; }
}

$sale = Sale::findOrCreateByClientId($businessId, $clientUuid, $attributes);
$sale->wasRecentlyCreated;   // false when this was a replay
```

Rules (FR-ID-03):

- New ID: the record is created.
- Same ID with the same values: **replayed**; the first copy is returned and nothing is written.
- Same ID with different values: `App\Support\Sync\ClientIdConflict` (`ID_CONFLICT`, message `app_versions.id_conflict`); `->toError()` gives the API error body.
- Two requests at the same time: the unique index stops the second insert; it is caught and handled as a replay or a conflict.
- The ID must be a UUID (`ClientId::assertValid`). Records made on the web get a UUIDv7 by themselves.
- Values are compared with the stored hash when the model has a hash column, otherwise through the model's own casts (dates, decimals, enums).
