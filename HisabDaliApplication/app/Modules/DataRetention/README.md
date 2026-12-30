# DataRetention (M26.06) and sensitive fields (M26.01)

## Data classes and retention (M26.06)

`/admin/data-retention` lists the data classes of SRS Part 1 §5.9: what each holds, how sensitive it is, where it is hosted, how many months it is kept, what happens at the end (delete, anonymise, keep for the law), the legal basis and the outside services it goes to. Every change needs a reason and is kept in `data_class_changes` (before and after) and in the audit log. Classes are never deleted. `DataClassSeeder` loads 15 classes from the SRS and skips keys that exist.

Other modules read the rules with `App\Support\Privacy\Retention`:

```php
Retention::for('otp')?->cutoff();               // older rows are past their period (Asia/Dhaka)
Retention::for('otp')?->isExpired($createdAt);
Retention::months('notifications', 12);         // fallback when the class is missing
Retention::sendingTo('ai_provider');            // classes sent to that service
```

An unknown class gives `null`: keep the data. `keep_for_law` never expires; `retention_months = null` means "while the account or business exists".

### The job of the night (batch 49)

`Support\RetentionJob::run()` (04:50 Asia/Dhaka, schedule `data-retention`) goes through the register `Support\Keepers`: class → table → what happens when its rows are old. It starts as a rehearsal that only counts. A super admin switches the deleting on at `/admin/data-retention/plan` after looking at a list, with an authenticator code and a reason (`RetentionMode`). Every run is kept in `retention_runs` and `retention_run_lines`.

- A new table of a class: its name in `DataClassSeeder` and a line in `Keepers` (KeepersTest fails without it). A class whose rows live with their record, and the books, have one line for all.
- A job of a module that deletes by age asks for its day and leaves out what is on hold:

```php
$before = Retention::before('messages', now()->subMonths($own));   // the module's own day, or a later one when the class is shorter and the deleting is on
Retention::free(AdLook::query(), 'messages', people: ['user_id'])->where('created_at', '<', $before)->delete();
```

- A shorter period waits `wait_days` (`Periods`); a longer one, "keep for the law" and a hold count at once.
- Holds (`/admin/data-retention/holds`, `Support\Holds`): a business, a person or a class; no end by itself. Those of a data breach (M26.08) count too. A hold does not stop a person who deletes their own account (SRS M26.08, edge cases).
- The audit log cannot be deleted by the app (trigger `audit_logs_no_update_delete`); after 6 years the admin of the server does it with separate rights.
- Not built: deleting a whole closed business (only listed; none is due before 2032), and the SRS's register of every single column.

## Sensitive fields (M26.01)

One list in `config('hisabdali.security.sensitive_fields')` says which field of which table is protected:

```php
'parties' => [
    'mobile' => ['kind' => 'mobile', 'hash' => true, 'last4' => true, 'export' => 'mask'],
],
```

- `kind`: `mobile` (stored as +880...), `nid`, `bank_account` (digits only for the hash), `secret`, `text`.
- `hash`: adds `<field>_hash`, an HMAC-SHA256 for lookups and unique indexes.
- `last4`: adds `<field>_last4` for screens.
- `export`: `mask` (default), `drop`, or `plain` (only in the person's own data export).

The encrypted value is kept in `<field>_enc` as `k:<key id>:<AES-256-GCM>`. Keys: `DATA_ENC_KEY`, `DATA_ENC_PREVIOUS_KEYS` (comma separated, for rotation) and `LOOKUP_HMAC_KEY`. Without them (local and tests only) both fall back to `APP_KEY`.

### Adopting it on a model

1. Add the field to the list in config.
2. Migration: add `<field>_enc` (text), `<field>_hash` (string 64, unique where the old column was unique) and `<field>_last4` (string 4).
3. Data step: for each row, set `$model->mobile = $row->mobile` through the model (or `SensitiveData::encrypt` / `lookupHash` / `SensitiveFields::last4` in chunks), then drop the plain column in a later migration.
4. Add `use EncryptsSensitive;` to the model. Code that reads `$model->mobile` keeps working. Replace `where('mobile', $x)` with `whereSensitive('mobile', $x)`, and use `maskedSensitive('mobile')` on screens.
5. Exports pass rows through `SensitiveFields::forExport($table, $row)`.

The trait hides the `_enc` and `_hash` columns, so they never reach JSON and the audit diff leaves them out.
