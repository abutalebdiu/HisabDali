# HisabDali application

The Laravel backend and web app for হিসাবডালি (HisabDali). Features follow the [module plan](../Plan/01_Modules_SubModules.md). So far: Bangla/English pages with a language switch, the stub-based CRUD generator (`php artisan hisab:crud`) and the first module, Units (M04.03), at `/admin/units`. Where every file lives, and how to add a module: [FOLDER_STRUCTURE.md](FOLDER_STRUCTURE.md).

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

## Language

Pages are in Bangla by default (`APP_LOCALE=bn`; set it in your own `.env` too). The বাংলা / English switch in the top bar keeps the choice in the session (`/lang/bn`, `/lang/en`, `App\Http\Middleware\SetLocale`). Every word on a page comes from a language file: `lang/bn/ui.php` and `lang/en/ui.php` for shared words, `lang/<locale>/<module>.php` for each module. Numbers show in Bangla digits on Bangla pages (`App\Support\Display`).

## Website pages (MS1a part 1)

The website shows every service and every business type as available and has no "coming soon" text, because it goes live only after every service is built. In development the form buttons look normal but send nothing. Contact details come from `config/hisabdali.php`, section `site` (`SITE_CONTACT_*` in `.env`). The app link there (`SITE_APP_URL`) is shown nowhere until there is a phone app. What the texts say about charges, return days and paying is read from the settings (`App\Support\Site\ShopFacts`); write no such number into a text.

| Address | Page | Layout |
|---|---|---|
| `/` | Home | `x-layouts.site` |
| `/features`, `/pricing`, `/about`, `/contact`, `/help`, `/terms`, `/privacy` | Inner pages | `x-layouts.site` |
| `/login`, `/register`, `/forgot-password` | Log in, sign up, forgot password | `x-layouts.site` + `x-auth.shell` (same menu and footer as the home page; form card with a green side panel) |
| `/register/setup` | Sign-up step 3: start my own business (type, name, which modules start), only buy, or join with an invitation code | `x-layouts.site` + `x-auth.shell` |
| `/account`, `/account/orders` | My account (businesses, recent orders, addresses) and my orders with a status filter; needs the sample log-in | `x-layouts.site` |
| `/business-types`, `/business-types/{code}` | All 46 business types with search and group filter; one page per type (menus, a day's work, modules) | `x-layouts.site` |
| `/shop`, `/shop/products`, `/shop/products/{slug}`, `/shop/sellers/{slug}` | Shop with sample products: categories, filters, sort, product page, seller page | `x-layouts.shop` |
| `/shop/cart`, `/shop/checkout`, `/shop/orders/{number}`, `/shop/track` | Bag, checkout, order placed, order tracking (sample: the bag lives in the session, nothing is charged or sent) | `x-layouts.shop` |
| `/shop/wishlist`, `/shop/products/{slug}/contact` | Wishlist (session only) and contact a vehicle seller: call, book a viewing or ask a question (sample, nothing is sent) | `x-layouts.shop` |
| `POST /shop/location` | Buyer picks a district; the shop then hides products that don't deliver there and the bag shows the 50/100/150 charge per seller | `x-layouts.shop` |
| `/ads`, `/ads/c/{category}`, `/ads/{slug}`, `/ads/post`, `/account/ads` | Personal ads (M80, opens in R2): home, category with filters, one ad, post an ad (sign-in first; checked, not saved), my ads. SRS Part 8 | `x-layouts.market` |
| `/services`, `/services/c/{category}`, `/services/{slug}`, `/services/providers/{slug}`, `/services/{slug}/book`, `/services/bookings/{number}` | Service booking (M81, opens in R3): kinds, a service with its providers and their own prices, provider profile, booking form (checked, not sent), booking status. SRS Part 8 | `x-layouts.market` |
| `/search?q=&tab=` | One search for shop, ads and services, in three tabs | `x-layouts.market` |
| `/sell` | Sell on HisabDali: how any business lists its products, vehicles included | `x-layouts.site` |
| `/admin/settings/shop` | Shop rules for the HisabDali admin: delivery charge per area (50/100/150 to start), same-upazila rate, per seller or per product, free delivery, sale area per category, vehicle listing fee. Stored in the `settings` table; the shop reads them through `App\Support\Settings\ShopRules` | `x-layouts.admin` |
| `/panel` | Business owner's panel start page (full panel layout comes in MS1a part 2) | `x-layouts.panel` |
| `/admin` | HisabDali admin panel start page; Units at `/admin/units` | `x-layouts.admin` |

Words are in `lang/bn/site.php` and `lang/en/site.php`. Business types are in `app/Support/Site/SiteContent.php` (46 types); service groups are in the language files under `home.services`; sample products are in `app/Support/Site/SampleCatalog.php`. Routes are in `routes/site.php`; the panel and admin routes are in `routes/panel.php` and `routes/admin.php`.

## Automatic CRUD (stubs)

New list-and-form modules are made from a definition in the module folder (`app/Modules/<Module>/crud/`) and the stubs in `stubs/crud/`:

```sh
php artisan hisab:crud units
```

See [crud/README.md](crud/README.md) for the field types and what each file holds.

## Form validation

Every form follows SRS Part 1 §3.0.7 to §3.0.9 and §3.0.13 in the same way:

1. The form request extends `App\Http\Requests\FormRequest`, not Laravel's own class.
2. It lists its fields by kind in `numericFields()`, `mobileFields()` and `textFields()`. Nested fields use `*`, for example `lines.*.qty`. Before validation, numbers typed with Bangla digits are converted to English digits and thousands commas are removed, so `500`, `৫০০` and `১২,৫০০.৫` are all accepted and saved as `500` and `12500.5`. Mobile numbers become `+8801XXXXXXXXX`. Text is trimmed and cleaned (`App\Support\BanglaInput`).
3. Its rules start with `required` or `nullable` and then use a preset from `App\Support\FieldRules`: `money()`, `moneyOrZero()`, `quantity()`, `rate()`, `percent()`, `count()`, `businessDate()` (not after today in Dhaka), `planDate()`, `mobile()`, `personName()`, `shortText()`, `longText()`, `email()`, `oneOf()`. Add `unique` or `exists` rules for fields that point to other records.
4. In Blade, number fields use `<x-form.number>` and mobile fields use `<x-form.mobile>`. Do not use `type="number"`: browsers refuse Bangla digits in it.

Error messages are in `lang/bn/validation.php` (Bangla) and Laravel's English messages; they follow the page language.

`tests/Feature/Fixtures/SampleSaleRequest.php` is a worked example, and `tests/Feature/FormValidationTest.php` shows how to test a form.

Passwords are never listed as text fields. An OTP code goes in `numericFields()` so Bangla digits work there too.

## Tests and code style

```sh
composer test          # runs the test suite against the hisabdali_testing database
vendor/bin/pint --test # checks code style; drop --test to fix it
```

Tests use PostgreSQL, not SQLite, because the plan relies on PostgreSQL features such as `ltree`, `JSONB` and `pg_trgm`. The database settings for tests are in `phpunit.xml`.

GitHub Actions runs the same migrations, style check and tests on every push and pull request that touches this folder (`.github/workflows/tests.yml`).
