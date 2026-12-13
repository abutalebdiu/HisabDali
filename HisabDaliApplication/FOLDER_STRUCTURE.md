# ফোল্ডার কাঠামো / Folder structure

HisabDali-র তিনটি অংশ আছে, আর প্রতিটি ফাইল যে অংশের, সেই অংশের ফোল্ডারে থাকে।
HisabDali has three areas, and every file sits in the folder of the area it belongs to.

| অংশ / Area | ঠিকানা / URL | কে ব্যবহার করে / Who uses it |
|---|---|---|
| `site` | `/`, `/features`, `/shop`, `/login` … | সবাই: পাবলিক ওয়েবসাইট / Everyone: the public website |
| `panel` | `/panel/...` | ব্যবসার মালিক ও স্টাফ / Business owners and their staff |
| `admin` | `/admin/...` | HisabDali-র নিজস্ব অ্যাডমিন / HisabDali's own admins |

## গাছ / Tree

```text
HisabDaliApplication/
├── app/
│   ├── Http/
│   │   ├── Controllers/
│   │   │   ├── Site/      ওয়েবসাইটের পেজ / website pages (Page, AuthPage, Shop)
│   │   │   ├── Panel/     মালিকের প্যানেলের মডিউল / owner's panel modules
│   │   │   ├── Admin/     অ্যাডমিন প্যানেলের মডিউল / admin modules (UnitController)
│   │   │   └── LocaleController.php   ভাষা বদল / language switch
│   │   ├── Requests/
│   │   │   ├── Panel/  Admin/          প্রতিটি ফর্মের যাচাই / validation per form
│   │   │   ├── FormRequest.php         সব ফর্মের ভিত্তি / base for every form
│   │   │   └── Concerns/               বাংলা অঙ্ক রূপান্তর / Bangla digit handling
│   │   └── Middleware/                 SetLocale
│   ├── Models/          সব টেবিলের মডেল, দুই অংশেই এক / one model per table, shared
│   ├── Rules/           নিজস্ব যাচাই নিয়ম / custom validation rules
│   └── Support/
│       ├── Crud/        CRUD জেনারেটর ও সাইড মেনু / generator and side menu
│       ├── Site/        ওয়েবসাইটের তালিকা ও নমুনা পণ্য / website lists, sample products
│       └── FieldRules, BanglaInput, Display   যাচাই ও বাংলা দেখানো / rules, Bangla display
├── crud/                প্রতিটি মডিউলের সংজ্ঞা / one definition per module (units.php)
├── stubs/crud/          জেনারেটরের ছাঁচ / generator templates
├── database/
│   ├── migrations/      টেবিল / tables
│   └── seeders/         শুরুর ডেটা / starting data (UnitSeeder)
├── lang/
│   ├── bn/  en/         ui.php (সাধারণ শব্দ), site.php (ওয়েবসাইট), <module>.php
├── resources/views/
│   ├── components/
│   │   ├── layouts/     site, shop, panel, admin
│   │   ├── form/        x-form.text, number, mobile, select, checkbox …
│   │   └── auth/        x-auth.shell, x-auth.input (লগইন, নিবন্ধন, পাসওয়ার্ড ভুলে গেলে / sign-in pages)
│   ├── partials/        head, ui-styles (সব লেআউটে এক / shared by every layout)
│   ├── site/            ওয়েবসাইটের পেজ / website pages (+ auth/, shop/, partials/)
│   ├── panel/           home + প্রতিটি মডিউলের ফোল্ডার / one folder per module
│   └── admin/           home + units/ (index, _form, create, edit, show)
├── routes/
│   ├── web.php          শুধু নিচের তিনটি ফাইল লোড করে / only loads the three below
│   ├── site.php
│   ├── panel.php  →  panel/<module>.php
│   └── admin.php  →  admin/<module>.php   (admin/units.php)
└── tests/
    ├── Unit/            জেনারেটর ও নিয়মের টেস্ট / generator and rule tests
    └── Feature/
        ├── Site/  Panel/  Admin/       অংশ অনুযায়ী টেস্ট / tests by area
        └── LocaleTest, FormValidationTest
```

## নিয়ম / Rules

1. **একটি মডিউল, একই নাম সব জায়গায় / One module, one name everywhere.** Units-এর জন্য: `crud/units.php`, `Admin/UnitController`, `Admin/UnitRequest`, `routes/admin/units.php`, `views/admin/units/`, `lang/*/units.php`, `Feature/Admin/UnitCrudTest`।
2. **Route নাম অংশ দিয়ে শুরু / Route names start with the area:** `admin.units.index`, `panel.home`, `shop.index`। URL-ও তাই: `/admin/units`।
3. **Model, migration আর lang ফাইলে অংশের ফোল্ডার নেই / no area folder**, কারণ একই টেবিল দুই অংশই ব্যবহার করতে পারে / because both areas can use the same table.
4. **পেজে লেখা শব্দ শুধু lang ফাইলে / Words on a page live only in lang files**, বাংলা আর ইংরেজি দুটোতেই একই key।
5. **নিজ হাতে যোগ করা কোডে "Added by hand" লিখুন / Mark hand-written additions "Added by hand"**, আর সেই মডিউলে `--force` চালাবেন না।

## নতুন মডিউল যোগ করা / Adding a module

1. `crud/units.php` কপি করে `crud/<name>.php` বানান। `'area' => 'panel'` বা `'admin'` দিন, তারপর ফিল্ড আর বাংলা/ইংরেজি লেবেল লিখুন।
   Copy `crud/units.php` to `crud/<name>.php`, set `'area'`, then fill in the fields and the Bangla/English labels.
2. চালান / Run:

   ```sh
   php artisan hisab:crud <name> --dry   # কোন ফাইল হবে দেখুন / see the files
   php artisan hisab:crud <name>         # ফাইল বানান / make them
   php artisan migrate
   php artisan test --filter=<Model>CrudTest
   ```

3. মডিউলটি সেই অংশের সাইড মেনুতে নিজেই দেখা যাবে। জেনারেটর যে নিয়ম জানে না (যেমন দুই ফিল্ডের মিল), সেটা Request-এর `after()`-এ হাতে লিখুন।
   The module shows in that area's side menu by itself. Rules the generator can't know go in the Request's `after()` by hand.

ফিল্ডের ধরন আর প্রতিটি ফাইলের কাজ: [crud/README.md](crud/README.md)।
Field types and what each file holds: [crud/README.md](crud/README.md).
