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

## Tests and code style

```sh
composer test          # runs the test suite against the hisabdali_testing database
vendor/bin/pint --test # checks code style; drop --test to fix it
```

Tests use PostgreSQL, not SQLite, because the plan relies on PostgreSQL features such as `ltree`, `JSONB` and `pg_trgm`. The database settings for tests are in `phpunit.xml`.

GitHub Actions runs the same migrations, style check and tests on every push and pull request that touches this folder (`.github/workflows/tests.yml`).
