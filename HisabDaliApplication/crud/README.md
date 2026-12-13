# Automatic CRUD from stubs

Definitions now live inside each module: `app/Modules/<Module>/crud/<name>.php`. This folder keeps only this guide.

Every list-and-form module in HisabDali is made the same way: write one definition file in the module's `crud/` folder, then run

```sh
php artisan hisab:crud units          # makes the files, skips files that already exist
php artisan hisab:crud units --dry    # only lists the files
php artisan hisab:crud units --force  # overwrites (hand edits in those files are lost)
php artisan migrate
php artisan test --filter=UnitCrudTest
```

The command reads `app/Modules/<Module>/crud/<name>.php` and fills the stubs in `stubs/crud/`. Change a stub to change every module made after that.

## What it makes

Everything goes in the module's own folder, `app/Modules/<Module>/` (`<Module>` is the folder the definition sits in):

| File | What it is |
|---|---|
| `Models/<Model>.php` | Eloquent model with UUID key (SRS D-4), fillable fields, casts, starting values and a `search()` scope |
| `Database/Migrations/..._create_<table>_table.php` | Table with column sizes from SRS D-9; PostgreSQL CHECK for drop-down fields |
| `Requests/<Model>Request.php` | Validation with `App\Support\FieldRules`; Bangla digits converted first; unique checks; fields that are set once |
| `Controllers/<Model>Controller.php` | List with search and pages, add, view, edit, delete (refused with a message if another record uses it) |
| `routes/<area>/<route>.php` | `Route::resource`, loaded by `routes/<area>.php`: URL `/<area>/<route>`, route names `<area>.<route>.*` |
| `views/<route>/` | `index`, `create`, `edit`, `show` and the shared `_form`, named `<module>::<route>.index` and so on |
| `lang/bn/<route>.php`, `lang/en/<route>.php` | Every label, option and help text in Bangla and English (keys `<route>.*`) |
| `Tests/<Model>CrudTest.php` | 10 standard tests: list, search, add, Bangla digits, required, unique, view, edit, locked fields, delete, language |

With `'shared_model' => true` the model goes in `app/Models` and the migration in `database/migrations`, for a table other modules use too. `<area>` is `panel` (the business owner's panel) or `admin` (the HisabDali admin panel), from the definition's `area` key. `App\Providers\ModuleServiceProvider` loads each module's views, lang files and migrations, and the module appears in that area's side menu by itself (`App\Support\Crud\Menu`). See [../FOLDER_STRUCTURE.md](../FOLDER_STRUCTURE.md) for the whole layout.

## Definition

See `app/Modules/Units/crud/units.php` for a full example. Top level: `model`, `table`, `route`, `area` (`panel` or `admin`, default `panel`), `module` (SRS code), `per_page` (leave out to use `hisabdali.lists.per_page`), `order_by`, `fields`, `labels` (`bn` and `en`: `title`, `singular`, `fields`, `options`, `help`), `examples` (two valid records for the test). Set `'menu' => false` to keep it out of the side menu.

Each field has a `type` and these optional keys: `required`, `unique`, `editable` (false = set once, never changed), `searchable`, `list` (false = not a list column), `default`, `help`, `max`, `min`, `options` (drop-downs).

| type | Rule (FieldRules) | Column | Input |
|---|---|---|---|
| `text` | `shortText(max)` | varchar(max, default 255) | text |
| `name` | `personName()` | varchar(100) | text |
| `code` | lower-case a-z, 0-9, _ ; `max` (default 20) | varchar | text |
| `longtext` | `longText(max)` | text | textarea |
| `email` | `email()` | varchar(255) | email |
| `mobile` | `mobile()`, stored as +8801XXXXXXXXX | varchar(20) | mobile |
| `money` / `money_or_zero` | `money()` / `moneyOrZero()` | numeric(14,2) | number, 2 decimals |
| `quantity` | `quantity()` | numeric(14,3) | number, 3 decimals |
| `rate` | `rate()` | numeric(14,4) | number, 4 decimals |
| `percent` | `percent()` | numeric(5,2) | number |
| `integer` | `count(min, max)` | smallint if max ≤ 32767, else integer | number, no decimals |
| `date` | `businessDate()` (not after today in Dhaka) | date | date |
| `plan_date` | `planDate()` | date | date |
| `select` | `oneOf(options)` + DB CHECK | varchar(20) | drop-down |
| `boolean` | `boolean`, unticked = false | boolean | tick box |

Number fields accept `৫০০` and `500` alike and are stored with English digits; pages in Bangla show them in Bangla digits (`App\Support\Display`).

## After generating

Rules the generator cannot know go in the generated files by hand, marked "Added by hand". For units: `UnitRequest::after()` (one base unit per dimension) and two statements in the migration. Do not run `--force` on a module with hand edits; copy the new parts in instead.
