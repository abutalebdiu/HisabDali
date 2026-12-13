# ফোল্ডার কাঠামো / Folder structure

HisabDali-র তিনটি অংশ আছে, আর প্রতিটি ফাইল যে অংশের, সেই অংশের ফোল্ডারে থাকে।
HisabDali has three areas, and every file sits in the folder of the area it belongs to.

| অংশ / Area | ঠিকানা / URL | কে ব্যবহার করে / Who uses it |
|---|---|---|
| `site` | `/`, `/features`, `/shop`, `/login` … | সবাই: পাবলিক ওয়েবসাইট / Everyone: the public website |
| `panel` | `/panel/...` | ব্যবসার মালিক ও স্টাফ / Business owners and their staff |
| `admin` | `/admin/...` | HisabDali-র নিজস্ব অ্যাডমিন / HisabDali's own admins |

## গাছ / Tree

প্রতিটি মডিউলের সব কোড এক ফোল্ডারে: `app/Modules/<Module>/`। বাইরে থাকে শুধু তিন অংশের খোলস (লেআউট, ড্যাশবোর্ড, লগইন) আর যেসব জিনিস অনেক মডিউল একসাথে ব্যবহার করে।
All of a module's code sits in one folder, `app/Modules/<Module>/`. Outside it are only the shell of the three areas (layouts, dashboards, sign-in) and the things many modules share.

```text
HisabDaliApplication/
├── app/
│   ├── Modules/                 প্রতিটি মডিউল এক ফোল্ডারে / one folder per module
│   │   ├── Business/            ব্যবসার প্রোফাইল / business profile (M02.01)
│   │   ├── Staff/               স্টাফ ও রোল / staff and roles (M02.02, M02.03)
│   │   ├── Parties/             পার্টি / customers and suppliers (M10.01)
│   │   ├── Items/               পণ্য ও স্টক / products and stock (M09.01)
│   │   ├── Units/  Admins/      অ্যাডমিন: একক, অ্যাডমিন ইউজার / admin: units, admin users
│   │   ├── Settings/            অ্যাডমিনের সব সেটিং পেজ / every admin settings page
│   │   └── <Module>/            একটি মডিউলের ভেতরে / inside one module:
│   │       ├── crud/<name>.php          hisab:crud সংজ্ঞা / definition
│   │       ├── Controllers/  Requests/  Models/
│   │       ├── Database/Migrations/  Database/Seeders/
│   │       ├── routes/panel/<route>.php   (বা / or routes/admin/)
│   │       ├── views/<route>/            index, _form, create, edit, show
│   │       ├── lang/bn/<route>.php  lang/en/<route>.php
│   │       └── Tests/
│   ├── Models/          সবার ব্যবহৃত মডেল / shared models (User, Business, Membership, Role, Unit …)
│   ├── Http/
│   │   ├── Controllers/ Site/ (ওয়েবসাইট), Panel/ ও Admin/ (ড্যাশবোর্ড, লগইন), LocaleController
│   │   ├── Requests/    FormRequest (ভিত্তি / base), Concerns/ (বাংলা অঙ্ক), Site/, Admin/
│   │   └── Middleware/
│   ├── Providers/ModuleServiceProvider.php   মডিউলের view, lang, migration লোড করে / loads them
│   ├── Rules/
│   └── Support/
│       ├── Modules/     মডিউল খোঁজে / finds modules (Modules::all, routeFiles, crudDefinitions)
│       ├── Crud/        CRUD জেনারেটর ও সাইড মেনু / generator and side menu
│       └── Site/  Access/  Business/  FieldRules, BanglaInput, Display
├── config/hisabdali.php সব সেটিং এক জায়গায় / every HisabDali setting in one file
├── stubs/crud/          জেনারেটরের ছাঁচ / generator templates
├── database/
│   ├── migrations/      শুধু সবার ব্যবহৃত টেবিল / shared tables only
│   └── seeders/         DatabaseSeeder, UnitSeeder, PortalDemoSeeder
├── lang/bn/  lang/en/   ui, site, panel, admin … (মডিউলের বাইরের শব্দ / words outside modules)
├── resources/views/
│   ├── components/      layouts (site, shop, panel, admin), form, auth
│   ├── site/            ওয়েবসাইটের পেজ / website pages
│   ├── panel/  admin/   শুধু home ও খোলস / only home and the shell
│   └── partials/
├── routes/
│   ├── web.php          site.php, panel.php, admin.php লোড করে / loads the three
│   ├── panel.php        প্রতিটি মডিউলের routes/panel/*.php লোড করে / loads every module's panel routes
│   └── admin.php        প্রতিটি মডিউলের routes/admin/*.php লোড করে / loads every module's admin routes
└── tests/               Unit/ (জেনারেটর, নিয়ম), Feature/ (সাইট, প্রবেশাধিকার, ভাষা)
```

## নিয়ম / Rules

1. **একটি মডিউল, একটি ফোল্ডার / One module, one folder.** Items-এর সব: `app/Modules/Items/` — সংজ্ঞা, কন্ট্রোলার, রিকোয়েস্ট, মডেল, মাইগ্রেশন, রাউট, ভিউ, ভাষা, টেস্ট।
2. **নাম বদলায় না / Names stay the same:** route নাম `panel.items.index`, lang key `items.title`, URL `/panel/items`। ভিউয়ের নাম মডিউলের নামে: `items::items.index`।
3. **কোন মডেল কোথায় / Where a model goes:** শুধু এই মডিউলের মডেল মডিউলের `Models/`-এ, টেবিল `Database/Migrations/`-এ। অনেক মডিউলের ব্যবহৃত মডেল (Unit, Role, Membership …) `app/Models`-এ, সংজ্ঞায় `'shared_model' => true`।
   A model only this module uses goes in its `Models/`; a model several modules use stays in `app/Models` (`'shared_model' => true` in the definition).
4. **কোডে সংখ্যা নয়, সেটিং / Settings, not numbers in code:** সীমা, দিন, চার্জ — সব `config/hisabdali.php`-এ, পড়া হয় `config('hisabdali.…')` দিয়ে। অ্যাডমিন যেগুলো চালু অবস্থায় বদলায়, সেগুলোর পেজ `Settings` মডিউলে।
   Limits, days and charges live in `config/hisabdali.php`; pages where the admin changes them live in the `Settings` module.
5. **পেজে লেখা শব্দ শুধু lang ফাইলে / Words on a page live only in lang files**, বাংলা আর ইংরেজি দুটোতেই একই key।
6. **নিজ হাতে যোগ করা কোডে "Added by hand" লিখুন / Mark hand-written additions "Added by hand"**, আর সেই মডিউলে `--force` চালাবেন না।

## নতুন মডিউল যোগ করা / Adding a module

1. `app/Modules/<Module>/crud/<name>.php` বানান (`app/Modules/Units/crud/units.php` দেখে)। `'area' => 'panel'` বা `'admin'` দিন, তারপর ফিল্ড আর বাংলা/ইংরেজি লেবেল লিখুন।
   Make `app/Modules/<Module>/crud/<name>.php` (copy units), set `'area'`, then fill in the fields and labels.
2. চালান / Run:

   ```sh
   php artisan hisab:crud <name> --dry   # কোন ফাইল হবে দেখুন / see the files
   php artisan hisab:crud <name>         # ফাইল বানান / make them
   php artisan migrate
   php artisan test --filter=<Model>CrudTest
   ```

3. মডিউলটি নিজেই লোড হয় (রাউট, ভিউ, ভাষা, মাইগ্রেশন) আর সেই অংশের সাইড মেনুতে দেখা যায়। জেনারেটর যে নিয়ম জানে না, সেটা Request-এর `after()`-এ হাতে লিখুন।
   The module loads by itself (routes, views, lang, migrations) and shows in that area's side menu. Rules the generator can't know go in the Request's `after()` by hand.

ফিল্ডের ধরন আর প্রতিটি ফাইলের কাজ: [crud/README.md](crud/README.md)।
Field types and what each file holds: [crud/README.md](crud/README.md).
