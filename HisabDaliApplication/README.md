# HisabDali application

The Laravel backend and web app for হিসাবডালি (HisabDali). It is still the base Laravel 13 install; features follow the [module plan](../Plan/01_Modules_SubModules.md).

## Requirements

- PHP 8.4.1 or newer, with the `pdo_pgsql`, `mbstring`, `intl` and `bcmath` extensions. `composer.json` says `^8.3`, but the locked Symfony 8 packages need 8.4.1.
- Composer 2
- PostgreSQL 18
- Node.js 20 or newer, for Vite and Tailwind

## First run

1. Create two PostgreSQL databases: `hisabdali` for the app and `hisabdali_testing` for tests.
2. From this folder, copy the environment file and fill in your database user and password:

   ```sh
   cp .env.example .env
   ```

3. Install everything, generate the app key, migrate and build the assets:

   ```sh
   composer run setup
   ```

4. Start the app, queue worker, logs and Vite together:

   ```sh
   composer run dev
   ```

   The app runs at http://localhost:8000.

## Form validation

Every form follows SRS Part 1 §3.0.7 to §3.0.9 and §3.0.13 in the same way:

1. The form request extends `App\Http\Requests\FormRequest`, not Laravel's own class.
2. It lists its fields by kind in `numericFields()`, `mobileFields()` and `textFields()`. Nested fields use `*`, for example `lines.*.qty`. Before validation, numbers typed with Bangla digits are converted to English digits and thousands commas are removed, so `500`, `৫০০` and `১২,৫০০.৫` are all accepted and saved as `500` and `12500.5`. Mobile numbers become `+8801XXXXXXXXX`. Text is trimmed and cleaned (`App\Support\BanglaInput`).
3. Its rules start with `required` or `nullable` and then use a preset from `App\Support\FieldRules`: `money()`, `moneyOrZero()`, `quantity()`, `rate()`, `percent()`, `count()`, `businessDate()` (not after today in Dhaka), `planDate()`, `mobile()`, `personName()`, `shortText()`, `longText()`, `email()`, `oneOf()`. Add `unique` or `exists` rules for fields that point to other records.
4. In Blade, number fields use `<x-form.number>` and mobile fields use `<x-form.mobile>`. Do not use `type="number"`: browsers refuse Bangla digits in it.

Error messages are in `lang/bn/validation.php` (Bangla) and Laravel's English messages. Set `APP_LOCALE=bn` to show them in Bangla.

`tests/Feature/Fixtures/SampleSaleRequest.php` is a worked example, and `tests/Feature/FormValidationTest.php` shows how to test a form.

Passwords are never listed as text fields. An OTP code goes in `numericFields()` so Bangla digits work there too.

## Tests and code style

```sh
composer test          # runs the test suite against the hisabdali_testing database
vendor/bin/pint --test # checks code style; drop --test to fix it
```

Tests use PostgreSQL, not SQLite, because the plan relies on PostgreSQL features such as `ltree`, `JSONB` and `pg_trgm`. The database settings for tests are in `phpunit.xml`.

GitHub Actions runs the same migrations, style check and tests on every push and pull request that touches this folder (`.github/workflows/tests.yml`).
