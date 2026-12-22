<?php

namespace App\Modules\Classifieds\Database\Seeders;

use App\Models\ProductCategory;
use App\Modules\Classifieds\Models\AdBrand;
use App\Modules\Classifieds\Models\AdCategory;
use App\Modules\Classifieds\Models\AdConditionSet;
use App\Modules\Classifieds\Models\AdField;
use App\Modules\Classifieds\Models\AdModel;
use Illuminate\Database\Seeder;

/**
 * M80.01 The starting categories of personal ads (Plan 07 §4 without jobs)
 * with their conditions, fields, well-known brands and models. The admin
 * keeps them from then on: running it again adds only categories that are not
 * there (matched by key), each with its own fields and brands, and never
 * brings back what an admin deleted or changed.
 *
 * Of a model only what is generally known is filled in (the engine class a
 * motorcycle is sold by, the memory of a phone that has only one size); the
 * rest stays empty for the poster. Vehicles use the words of the shop's
 * vehicles (M15.14), so that both can be searched together later (M80.16).
 * Added by hand (batch 19).
 */
class AdCategorySeeder extends Seeder
{
    private const FUEL = "petrol | পেট্রল | Petrol\noctane | অকটেন | Octane\ndiesel | ডিজেল | Diesel\ncng | সিএনজি | CNG\nlpg | এলপিজি | LPG\nhybrid | হাইব্রিড | Hybrid\nbattery | ব্যাটারি | Battery";

    private const PAPER = "yes | আছে | Yes\nno | নেই | No\nnone | লাগে না | Not needed";

    private const BODY = "no_mark | কোনো দাগ নেই | No marks\nsmall_marks | হালকা দাগ আছে | Small marks\nmarks | বেশ দাগ আছে | Many marks\nscreen_broken | স্ক্রিন ফাটা | Cracked screen\nrepaired | মেরামত করা | Repaired";

    private const WARRANTY = "none | নেই | None\nrunning | এখনো আছে | Still running";

    private const FURNISHED = "no | ফার্নিচার ছাড়া | Unfurnished\nsome | কিছু ফার্নিচার আছে | Partly furnished\nfull | ফার্নিচারসহ | Furnished";

    private const GAS = "line | লাইনের গ্যাস | Line gas\ncylinder | সিলিন্ডার | Cylinder\nnone | নেই | None";

    private const FOR_WHOM = "any | যে কেউ | Anyone\nfamily | পরিবার | Family\nbachelor | ব্যাচেলর | Bachelors\nwomen | শুধু মহিলা | Women only";

    public function run(): void
    {
        foreach ($this->conditions() as [$key, $bn, $en, $options]) {
            AdConditionSet::query()->firstOrCreate(['key' => $key], ['name_bn' => $bn, 'name_en' => $en, 'choices' => $options]);
        }

        $sets = AdConditionSet::query()->pluck('id', 'key');
        $sort = 0;

        foreach ($this->categories() as $main) {
            $parent = $this->category($main, null, $sort += 10, $sets->all());
            $under = 0;

            foreach ($main['children'] ?? [] as $child) {
                $this->category($child, $parent, $under += 10, $sets->all());
            }
        }
    }

    /** @param array<string, mixed> $c @param array<string, string> $sets */
    private function category(array $c, ?AdCategory $parent, int $sort, array $sets): AdCategory
    {
        $row = AdCategory::query()->firstOrCreate(['key' => $c['key']], [
            'parent_id' => $parent?->getKey(), 'name_bn' => $c['bn'], 'name_en' => $c['en'], 'icon' => $c['icon'] ?? null, 'kind' => $c['kind'] ?? $parent?->kind ?? 'goods',
            'limit_group' => $c['group'] ?? null, 'min_photos' => $c['photos'] ?? null, 'condition_set_id' => isset($c['set']) ? $sets[$c['set']] : null,
            'price_types' => $c['prices'] ?? [], 'words' => $c['words'] ?? null, 'note_bn' => $c['note'][0] ?? null, 'note_en' => $c['note'][1] ?? null,
            'product_category_id' => isset($c['shop']) ? ProductCategory::query()->where('key', $c['shop'])->value('id') : null, 'sort' => $sort, 'is_active' => true,
        ]);

        if (! $row->wasRecentlyCreated) {
            return $row;
        }

        foreach ($c['fields'] ?? [] as $i => $f) {
            [$key, $bn, $en, $type] = $f;
            AdField::query()->create([
                'ad_category_id' => $row->getKey(), 'key' => $key, 'label_bn' => $bn, 'label_en' => $en, 'type' => $type, 'choices' => $f['options'] ?? null, 'unit_bn' => $f['unit'][0] ?? null, 'unit_en' => $f['unit'][1] ?? null,
                'is_required' => $f['need'] ?? false, 'in_list' => $f['list'] ?? false, 'in_filter' => $f['filter'] ?? false,
                // Those of a sub-category come first; notes that fit everything stand last.
                'sort' => $f['sort'] ?? ($parent === null ? 500 : 0) + ($i + 1) * 10, 'is_active' => true,
            ]);
        }

        foreach ($c['brands'] ?? [] as $name => $models) {
            [$en, $bn] = explode('|', $name);
            $brand = AdBrand::query()->create(['ad_category_id' => $row->getKey(), 'name_en' => $en, 'name_bn' => $bn, 'is_active' => true]);

            foreach ($models as $model => $specs) {
                // A model without known facts is only a name in the list.
                [$model, $specs] = is_int($model) ? [$specs, []] : [$model, $specs];
                (new AdModel)->forceFill(['ad_brand_id' => $brand->getKey(), 'name' => $model, 'specs' => array_map(strval(...), $specs), 'is_active' => true])->save();
            }
        }

        return $row;
    }

    /** @return list<array{0: string, 1: string, 2: string, 3: string}> */
    private function conditions(): array
    {
        $used = "like_new | ব্যবহৃত: প্রায় নতুন | Used: like new\ngood | ব্যবহৃত: ভালো | Used: good\nfair | ব্যবহৃত: চলনসই | Used: fair";

        return [
            ['none', 'অবস্থা লাগে না', 'No condition', ''],
            ['only_new', 'শুধু নতুন', 'Only new', 'new | নতুন, খোলা হয়নি | New, unopened'],
            ['goods', 'নতুন ও ব্যবহৃত', 'New and used', "new | নতুন | New\n".$used],
            ['devices', 'নতুন, রিকন্ডিশনড ও ব্যবহৃত', 'New, reconditioned and used', "new | নতুন | New\nreconditioned | রিকন্ডিশনড | Reconditioned\n".$used],
            ['vehicles', 'যানবাহন', 'Vehicles', "new | নতুন | New\nused_abroad | বিদেশে ব্যবহৃত (রিকন্ডিশনড) | Used abroad (reconditioned)\nused_here | দেশে ব্যবহৃত | Used in Bangladesh"],
            ['property', 'বাড়ি ও ফ্ল্যাট', 'Homes and flats', "new_built | নতুন তৈরি | Newly built\nold | পুরোনো | Older\nbuilding | তৈরি হচ্ছে | Being built"],
        ];
    }

    /** @return list<array<string, mixed>> */
    private function categories(): array
    {
        $usedFor = ['used_for', 'কতদিন ব্যবহার করেছেন', 'Used for how long', 'text', 'sort' => 900];
        $problem = ['problem', 'কোনো সমস্যা থাকলে', 'Any problem', 'text', 'sort' => 910];
        $warranty = ['warranty', 'ওয়ারেন্টি', 'Warranty', 'choice', 'options' => self::WARRANTY];
        $body = ['body', 'বাইরের অবস্থা', 'Outside', 'choice', 'options' => self::BODY];
        $ram = ['ram', 'RAM', 'RAM', 'number', 'unit' => ['জিবি', 'GB'], 'list' => true, 'filter' => true];
        $storage = ['storage', 'স্টোরেজ', 'Storage', 'number', 'unit' => ['জিবি', 'GB'], 'list' => true, 'filter' => true];
        $screen = ['screen', 'স্ক্রিন', 'Screen', 'number', 'unit' => ['ইঞ্চি', 'inch'], 'list' => true, 'filter' => true];
        $year = ['made_year', 'কোন সালের', 'Year', 'year', 'need' => true, 'list' => true, 'filter' => true];
        $km = ['km', 'কত কিমি চলেছে', 'Run', 'number', 'unit' => ['কিমি', 'km'], 'list' => true, 'filter' => true];
        $fuel = ['fuel', 'জ্বালানি', 'Fuel', 'choice', 'options' => self::FUEL, 'need' => true, 'filter' => true];
        $gear = ['gear', 'গিয়ার', 'Gear', 'choice', 'options' => "manual | ম্যানুয়াল | Manual\nauto | অটো | Automatic", 'filter' => true];
        $cc = ['cc', 'ইঞ্জিন', 'Engine', 'number', 'unit' => ['সিসি', 'cc'], 'list' => true, 'filter' => true];
        $papers = [
            ['registration', 'নিবন্ধন (রেজিস্ট্রেশন)', 'Registration', 'choice', 'options' => self::PAPER, 'need' => true, 'filter' => true],
            ['fitness', 'ফিটনেস', 'Fitness', 'choice', 'options' => self::PAPER], ['tax_token', 'ট্যাক্স টোকেন', 'Tax token', 'choice', 'options' => self::PAPER],
            ['past', 'আগে কী হয়েছে', 'Its past', 'choice', 'options' => "first_owner | প্রথম মালিক | First owner\nsecond_owner | দ্বিতীয় বা তার পরের মালিক | Second owner or later\nneeds_repair | মেরামত লাগবে | Needs repair\naccident | দুর্ঘটনার পরে মেরামত করা | Repaired after an accident"],
        ];
        $noPlate = ['গাড়ির পুরো নম্বর লিখবেন না। কাগজ ছাড়া গাড়ি দেওয়া যাবে না।', 'Do not write the full number plate. No vehicles without papers.'];
        $size = ['size_sqft', 'মাপ', 'Size', 'number', 'unit' => ['বর্গফুট', 'sq ft'], 'list' => true, 'filter' => true];
        $from = ['free_from', 'কোন মাস থেকে', 'Free from', 'text'];
        $advance = ['advance_months', 'অগ্রিম', 'Advance', 'number', 'unit' => ['মাস', 'months']];
        $whom = ['for_whom', 'কার জন্য', 'For whom', 'choice', 'options' => self::FOR_WHOM, 'need' => true, 'list' => true, 'filter' => true];
        $rooms = [
            ['beds', 'শোবার ঘর', 'Bedrooms', 'number', 'need' => true, 'list' => true, 'filter' => true], ['baths', 'বাথরুম', 'Bathrooms', 'number', 'list' => true, 'filter' => true], ['balconies', 'বারান্দা', 'Balconies', 'number'],
            ['floor', 'কত তলায়', 'Floor', 'text'], $size, ['furnished', 'ফার্নিচার', 'Furniture', 'choice', 'options' => self::FURNISHED, 'filter' => true],
            ['lift', 'লিফট', 'Lift', 'yes_no'], ['parking', 'গাড়ি রাখার জায়গা', 'Parking', 'yes_no'], ['gas', 'গ্যাস', 'Gas', 'choice', 'options' => self::GAS],
        ];
        $included = ['included', 'ভাড়ার সাথে যা আছে', 'Included in the rent', 'text'];
        $land = [
            ['land_size', 'কতটুকু', 'How much', 'number', 'need' => true, 'list' => true], ['land_unit', 'কোন মাপে', 'Measured in', 'choice', 'options' => "shotok | শতাংশ | Decimal\nkatha | কাঠা | Katha\nbigha | বিঘা | Bigha\nacre | একর | Acre", 'need' => true, 'list' => true],
            ['mouza', 'মৌজা', 'Mouza', 'text'], ['plot_no', 'দাগ নম্বর', 'Plot number', 'text'], ['papers_clear', 'কাগজ পরিষ্কার (আপনার নিজের কথা)', 'Papers are clear (your own word)', 'yes_no'],
        ];
        $rent = ['per_month'];
        $sale = ['total'];
        $power = ['power', 'ক্ষমতা', 'Power', 'text'];

        return [
            ['key' => 'mobiles', 'icon' => '📱', 'bn' => 'মোবাইল ও ট্যাবলেট', 'en' => 'Mobiles and tablets', 'group' => 'mobile', 'photos' => 1, 'set' => 'devices', 'prices' => $sale, 'shop' => 'electronics',
                'words' => 'মোবাইল এক্সেসরিজ', 'note' => ['লক করা বা হারানো ফোন দেওয়া যাবে না।', 'No locked or lost phones.'],
                'fields' => [['colour', 'রং', 'Colour', 'text'], $warranty, ['box', 'বক্স ও চার্জার আছে', 'With box and charger', 'yes_no'], $usedFor, $problem],
                'children' => [
                    ['key' => 'mobile_phones', 'bn' => 'মোবাইল ফোন', 'en' => 'Mobile phones', 'words' => 'মোবাইল, ফোন, স্মার্টফোন, বাটন ফোন, mobile, phone, smartphone, iphone, আইফোন, galaxy, redmi', 'fields' => [$ram, $storage, $body], 'brands' => $this->phones()],
                    ['key' => 'tablets', 'bn' => 'ট্যাবলেট', 'en' => 'Tablets', 'words' => 'ট্যাবলেট, ট্যাব, tablet, tab, ipad, আইপ্যাড', 'fields' => [$ram, $storage, $body],
                        'brands' => ['Apple|অ্যাপল' => ['iPad', 'iPad Air', 'iPad mini', 'iPad Pro'], 'Samsung|স্যামসাং' => ['Galaxy Tab A8', 'Galaxy Tab A9', 'Galaxy Tab S9'], 'Lenovo|লেনোভো' => [], 'Xiaomi|শাওমি' => [], 'Huawei|হুয়াওয়ে' => [], 'Walton|ওয়ালটন' => []]],
                    ['key' => 'smart_watches', 'bn' => 'স্মার্টওয়াচ', 'en' => 'Smart watches', 'words' => 'স্মার্টওয়াচ, স্মার্ট ওয়াচ, smartwatch, smart watch',
                        'brands' => ['Apple|অ্যাপল' => ['Watch SE', 'Watch Ultra'], 'Samsung|স্যামসাং' => ['Galaxy Watch 4', 'Galaxy Watch 5', 'Galaxy Watch 6'], 'Xiaomi|শাওমি' => [], 'Huawei|হুয়াওয়ে' => [], 'Amazfit|অ্যামাজফিট' => []]],
                    ['key' => 'mobile_accessories', 'bn' => 'মোবাইলের এক্সেসরিজ', 'en' => 'Mobile accessories', 'set' => 'goods', 'words' => 'চার্জার, কভার, হেডফোন, ইয়ারফোন, ইয়ারবাড, পাওয়ার ব্যাংক, charger, cover, earphone, earbuds, power bank'],
                ]],
            ['key' => 'electronics', 'icon' => '💻', 'bn' => 'ইলেকট্রনিক্স', 'en' => 'Electronics', 'group' => 'electronics', 'photos' => 1, 'set' => 'devices', 'prices' => $sale, 'shop' => 'electronics',
                'words' => 'ইলেকট্রনিক্স', 'fields' => [$warranty, $usedFor, $problem],
                'children' => [
                    ['key' => 'laptops', 'bn' => 'ল্যাপটপ ও কম্পিউটার', 'en' => 'Laptops and computers', 'words' => 'ল্যাপটপ, কম্পিউটার, ডেস্কটপ, মনিটর, পিসি, laptop, computer, desktop, monitor, macbook, pc',
                        'fields' => [['processor', 'প্রসেসর', 'Processor', 'text', 'list' => true], $ram, $storage, $screen],
                        'brands' => ['HP|এইচপি' => ['ProBook', 'EliteBook', 'Pavilion'], 'Dell|ডেল' => ['Inspiron', 'Latitude', 'XPS'], 'Lenovo|লেনোভো' => ['ThinkPad', 'IdeaPad', 'Legion'], 'Asus|আসুস' => ['VivoBook', 'ZenBook'], 'Acer|এসার' => ['Aspire', 'Swift'], 'Apple|অ্যাপল' => ['MacBook Air', 'MacBook Pro', 'iMac'], 'MSI|এমএসআই' => [], 'Walton|ওয়ালটন' => [], 'Samsung|স্যামসাং' => []]],
                    ['key' => 'tvs', 'bn' => 'টিভি', 'en' => 'TVs', 'words' => 'টিভি, টেলিভিশন, tv, television', 'fields' => [$screen, ['smart', 'স্মার্ট টিভি', 'Smart TV', 'yes_no', 'filter' => true]],
                        'brands' => ['Samsung|স্যামসাং' => [], 'LG|এলজি' => [], 'Sony|সনি' => ['Bravia'], 'Walton|ওয়ালটন' => [], 'Vision|ভিশন' => [], 'Singer|সিঙ্গার' => [], 'Xiaomi|শাওমি' => [], 'TCL|টিসিএল' => [], 'Haier|হায়ার' => []]],
                    ['key' => 'audio', 'bn' => 'অডিও', 'en' => 'Audio', 'words' => 'স্পিকার, সাউন্ড বক্স, হোম থিয়েটার, অ্যামপ্লিফায়ার, speaker, sound box, home theater, amplifier', 'brands' => ['Sony|সনি' => [], 'JBL|জেবিএল' => [], 'Bose|বোস' => [], 'Samsung|স্যামসাং' => [], 'Walton|ওয়ালটন' => []]],
                    ['key' => 'cameras', 'bn' => 'ক্যামেরা', 'en' => 'Cameras', 'words' => 'ক্যামেরা, লেন্স, ডিএসএলআর, camera, lens, dslr, gopro, drone, ড্রোন', 'brands' => ['Canon|ক্যানন' => [], 'Nikon|নিকন' => [], 'Sony|সনি' => [], 'Fujifilm|ফুজিফিল্ম' => [], 'GoPro|গোপ্রো' => [], 'DJI|ডিজেআই' => []]],
                    ['key' => 'games', 'bn' => 'গেম', 'en' => 'Games', 'words' => 'গেম, প্লেস্টেশন, playstation, xbox, nintendo, ps4, ps5', 'brands' => ['Sony|সনি' => ['PlayStation 4', 'PlayStation 5'], 'Microsoft|মাইক্রোসফট' => ['Xbox One', 'Xbox Series S', 'Xbox Series X'], 'Nintendo|নিনটেন্ডো' => ['Switch']]],
                    ['key' => 'electronic_parts', 'bn' => 'যন্ত্রাংশ', 'en' => 'Parts', 'words' => 'হার্ড ডিস্ক, গ্রাফিক্স কার্ড, মাদারবোর্ড, রাউটার, প্রিন্টার, hard disk, ssd, graphics card, motherboard, router, printer, keyboard, কিবোর্ড'],
                ]],
            ['key' => 'vehicles', 'icon' => '🚗', 'bn' => 'যানবাহন', 'en' => 'Vehicles', 'group' => 'vehicles', 'photos' => 3, 'set' => 'vehicles', 'prices' => $sale, 'shop' => 'vehicles', 'note' => $noPlate,
                'words' => 'গাড়ি, গাড়ী, যানবাহন, vehicle',
                'children' => [
                    ['key' => 'cars', 'bn' => 'কার', 'en' => 'Cars', 'words' => 'কার, প্রাইভেট কার, জিপ, car, private car, jeep, suv', 'fields' => [$year, $km, $fuel, $gear, $cc, ...$papers], 'brands' => $this->cars()],
                    ['key' => 'motorcycles', 'bn' => 'মোটরসাইকেল ও স্কুটার', 'en' => 'Motorcycles and scooters', 'words' => 'মোটরসাইকেল, মোটর সাইকেল, বাইক, স্কুটার, স্কুটি, হোন্ডা, motorcycle, motorbike, bike, scooter, scooty', 'fields' => [$year, $km, $cc, ...$papers], 'brands' => $this->motorcycles()],
                    ['key' => 'bicycles', 'bn' => 'সাইকেল', 'en' => 'Bicycles', 'set' => 'goods', 'words' => 'সাইকেল, বাইসাইকেল, bicycle, cycle', 'note' => ['গিয়ার আর চাকার অবস্থা লিখুন।', 'Say how the gears and the tyres are.'],
                        'fields' => [['has_gear', 'গিয়ার আছে', 'With gears', 'yes_no', 'filter' => true], $usedFor], 'brands' => ['Veloce|ভেলোস' => [], 'Duranta|দুরন্ত' => [], 'Phoenix|ফিনিক্স' => [], 'Core|কোর' => [], 'Hero|হিরো' => []]],
                    ['key' => 'auto_rickshaws', 'bn' => 'অটোরিকশা ও ইজিবাইক', 'en' => 'Auto-rickshaws and easy bikes', 'words' => 'অটোরিকশা, অটো রিকশা, ইজিবাইক, ইজি বাইক, রিকশা, auto rickshaw, easy bike, rickshaw', 'fields' => [$year, $km, $fuel, ...$papers], 'brands' => ['Bajaj|বাজাজ' => ['RE'], 'TVS|টিভিএস' => ['King'], 'Piaggio|পিয়াজিও' => ['Ape']]],
                    ['key' => 'buses', 'bn' => 'বাস ও মাইক্রোবাস', 'en' => 'Buses and microbuses', 'words' => 'বাস, মাইক্রো, মাইক্রোবাস, মিনিবাস, bus, micro, microbus, minibus, hiace', 'fields' => [$year, $km, $fuel, ['seats', 'সিট', 'Seats', 'number', 'list' => true], $cc, ...$papers],
                        'brands' => ['Toyota|টয়োটা' => ['Hiace', 'Coaster', 'Noah'], 'Nissan|নিসান' => ['Caravan', 'Urvan'], 'Hino|হিনো' => [], 'Ashok Leyland|অশোক লেল্যান্ড' => [], 'Tata|টাটা' => []]],
                    ['key' => 'trucks', 'bn' => 'ট্রাক ও পিকআপ', 'en' => 'Trucks and pickups', 'words' => 'ট্রাক, পিকআপ, কাভার্ড ভ্যান, truck, pickup, covered van', 'fields' => [$year, $km, $fuel, ['carries', 'কত টন টানে', 'Carries', 'number', 'unit' => ['টন', 'ton'], 'list' => true], ...$papers],
                        'brands' => ['Tata|টাটা' => ['Ace', 'LPT 1615'], 'Ashok Leyland|অশোক লেল্যান্ড' => ['Dost'], 'Isuzu|ইসুজু' => [], 'Eicher|আইশার' => [], 'Mahindra|মাহিন্দ্রা' => ['Bolero Pickup'], 'Hino|হিনো' => [], 'Mitsubishi|মিতসুবিশি' => ['Canter']]],
                    ['key' => 'tractors', 'bn' => 'ট্রাক্টর ও কৃষি যান', 'en' => 'Tractors and farm vehicles', 'words' => 'ট্রাক্টর, কম্বাইন হারভেস্টার, tractor, harvester', 'fields' => [$year, ['hp', 'শক্তি', 'Power', 'number', 'unit' => ['হর্সপাওয়ার', 'HP'], 'list' => true], ['registration', 'নিবন্ধন (রেজিস্ট্রেশন)', 'Registration', 'choice', 'options' => self::PAPER]],
                        'brands' => ['Mahindra|মাহিন্দ্রা' => [], 'TAFE|টাফে' => [], 'Sonalika|সোনালিকা' => [], 'Massey Ferguson|ম্যাসি ফার্গুসন' => [], 'John Deere|জন ডিয়ার' => [], 'Kubota|কুবোটা' => [], 'Eicher|আইশার' => []]],
                    ['key' => 'vehicle_parts', 'bn' => 'গাড়ির যন্ত্রাংশ', 'en' => 'Vehicle parts', 'photos' => 1, 'set' => 'devices', 'words' => 'টায়ার, গাড়ির ব্যাটারি, হেলমেট, tyre, tire, car battery, helmet', 'note' => ['কোন গাড়িতে লাগে, লিখুন।', 'Say which vehicle it fits.']],
                ]],
            ['key' => 'property', 'icon' => '🏠', 'bn' => 'বাড়ি ও জমি', 'en' => 'Homes and land', 'group' => 'property', 'photos' => 3, 'set' => 'property', 'prices' => ['total', 'per_month'], 'words' => 'প্রপার্টি, property',
                'note' => ['দলিল আর নামজারি মিলিয়ে নেওয়া ক্রেতার কাজ। বাসার নম্বর বিজ্ঞাপনে দেবেন না।', 'Buyers check deeds and mutation themselves. Leave the house number out of the ad.'],
                'fields' => [['who', 'কে দিচ্ছেন', 'Posted by', 'choice', 'options' => "owner | মালিক | Owner\nagent | দালাল বা এজেন্ট | Agent\ndeveloper | ডেভেলপার | Developer", 'need' => true, 'list' => true, 'filter' => true, 'sort' => 5]],
                'children' => [
                    ['key' => 'rent_homes', 'bn' => 'ভাড়া: বাসা ও ফ্ল্যাট', 'en' => 'To rent: homes and flats', 'prices' => $rent, 'words' => 'বাসা ভাড়া, ফ্ল্যাট ভাড়া, বাড়ি ভাড়া, ভাড়া হবে, টু লেট, to let, house rent, flat rent, flat for rent', 'fields' => [...$rooms, $whom, $from, $advance, $included]],
                    ['key' => 'rent_rooms', 'bn' => 'ভাড়া: রুম ও সাবলেট', 'en' => 'To rent: rooms and sublets', 'prices' => $rent, 'words' => 'রুম ভাড়া, সাবলেট, room rent, sublet', 'fields' => [$whom, ['furnished', 'ফার্নিচার', 'Furniture', 'choice', 'options' => self::FURNISHED], $from, $advance, $included]],
                    ['key' => 'rent_mess', 'bn' => 'ভাড়া: মেস ও হোস্টেল', 'en' => 'To rent: mess and hostels', 'prices' => $rent, 'words' => 'মেস, হোস্টেল, সিট ভাড়া, mess, hostel, seat rent', 'fields' => [$whom, ['meals', 'খাবার আছে', 'With meals', 'yes_no'], $from, $advance, $included]],
                    ['key' => 'rent_shops', 'bn' => 'ভাড়া: দোকান ও অফিস', 'en' => 'To rent: shops and offices', 'prices' => $rent, 'words' => 'দোকান ভাড়া, অফিস ভাড়া, shop rent, office rent', 'fields' => [$size, ['floor', 'কত তলায়', 'Floor', 'text'], $from, $advance]],
                    ['key' => 'rent_warehouses', 'bn' => 'ভাড়া: গুদাম', 'en' => 'To rent: warehouses', 'prices' => $rent, 'words' => 'গুদাম ভাড়া, গোডাউন, godown, warehouse', 'fields' => [$size, ['truck_way', 'ট্রাক ঢোকে', 'A truck gets in', 'yes_no'], $from, $advance]],
                    ['key' => 'sale_flats', 'bn' => 'বিক্রি: ফ্ল্যাট', 'en' => 'For sale: flats', 'prices' => $sale, 'words' => 'ফ্ল্যাট বিক্রি, অ্যাপার্টমেন্ট, flat sale, flat for sale, apartment', 'fields' => [...$rooms, ['papers_clear', 'কাগজ পরিষ্কার (আপনার নিজের কথা)', 'Papers are clear (your own word)', 'yes_no']]],
                    ['key' => 'sale_houses', 'bn' => 'বিক্রি: বাড়ি', 'en' => 'For sale: houses', 'prices' => $sale, 'words' => 'বাড়ি বিক্রি, house for sale, house sale', 'fields' => [['beds', 'শোবার ঘর', 'Bedrooms', 'number', 'list' => true, 'filter' => true], ['floors', 'কত তলা বাড়ি', 'Floors', 'number'], ...$land]],
                    ['key' => 'sale_land', 'bn' => 'বিক্রি: জমি ও প্লট', 'en' => 'For sale: land and plots', 'prices' => $sale, 'set' => 'none', 'words' => 'জমি, জমি বিক্রি, প্লট, কাঠা, land, plot, land for sale', 'fields' => [...$land, ['road', 'রাস্তা কত ফুট', 'Road', 'number', 'unit' => ['ফুট', 'feet']]]],
                    ['key' => 'sale_farm_land', 'bn' => 'বিক্রি: কৃষিজমি', 'en' => 'For sale: farm land', 'prices' => $sale, 'set' => 'none', 'words' => 'কৃষিজমি, কৃষি জমি, ধানি জমি, farm land', 'fields' => $land],
                    ['key' => 'sale_shops', 'bn' => 'বিক্রি: দোকান ও অফিস', 'en' => 'For sale: shops and offices', 'prices' => $sale, 'words' => 'দোকান বিক্রি, অফিস বিক্রি, shop for sale, office for sale', 'fields' => [$size, ['floor', 'কত তলায়', 'Floor', 'text'], ['papers_clear', 'কাগজ পরিষ্কার (আপনার নিজের কথা)', 'Papers are clear (your own word)', 'yes_no']]],
                ]],
            ['key' => 'home', 'icon' => '🛋️', 'bn' => 'ঘর, ফার্নিচার ও ঘরের যন্ত্র', 'en' => 'Home, furniture and appliances', 'group' => 'other', 'photos' => 1, 'set' => 'goods', 'prices' => $sale, 'shop' => 'household', 'words' => 'ঘরের জিনিস', 'fields' => [$usedFor, $problem],
                'children' => [
                    ['key' => 'furniture', 'bn' => 'ফার্নিচার', 'en' => 'Furniture', 'words' => 'ফার্নিচার, আসবাব, খাট, সোফা, আলমারি, টেবিল, চেয়ার, ওয়ারড্রোব, furniture, bed, sofa, almirah, table, chair, wardrobe',
                        'fields' => [['material', 'কী দিয়ে তৈরি', 'Made of', 'choice', 'options' => "wood | কাঠ | Wood\nboard | বোর্ড | Board\nsteel | স্টিল বা লোহা | Steel or iron\nbamboo | বাঁশ বা বেত | Bamboo or cane\nplastic | প্লাস্টিক | Plastic\nother | অন্য কিছু | Something else", 'list' => true, 'filter' => true], ['size', 'মাপ', 'Size', 'text']]],
                    ['key' => 'fridges', 'bn' => 'ফ্রিজ', 'en' => 'Fridges', 'words' => 'ফ্রিজ, রেফ্রিজারেটর, ডিপ ফ্রিজ, fridge, refrigerator, freezer', 'fields' => [['litres', 'কত লিটার', 'Holds', 'number', 'unit' => ['লিটার', 'litres'], 'list' => true, 'filter' => true], $warranty],
                        'brands' => ['Walton|ওয়ালটন' => [], 'Samsung|স্যামসাং' => [], 'LG|এলজি' => [], 'Singer|সিঙ্গার' => [], 'Vision|ভিশন' => [], 'Sharp|শার্প' => [], 'Haier|হায়ার' => [], 'Minister|মিনিস্টার' => [], 'Marcel|মার্সেল' => [], 'Hitachi|হিটাচি' => []]],
                    ['key' => 'acs', 'bn' => 'এসি', 'en' => 'Air conditioners', 'words' => 'এসি, এয়ার কন্ডিশনার, ac, air conditioner', 'fields' => [['tons', 'কত টন', 'Size', 'number', 'unit' => ['টন', 'ton'], 'need' => true, 'list' => true, 'filter' => true], ['inverter', 'ইনভার্টার', 'Inverter', 'yes_no', 'filter' => true], $warranty],
                        'brands' => ['Gree|গ্রি' => [], 'General|জেনারেল' => [], 'Walton|ওয়ালটন' => [], 'Samsung|স্যামসাং' => [], 'LG|এলজি' => [], 'Midea|মাইডিয়া' => [], 'Haier|হায়ার' => [], 'Singer|সিঙ্গার' => [], 'Daikin|ডাইকিন' => [], 'Panasonic|প্যানাসনিক' => []]],
                    ['key' => 'washing_machines', 'bn' => 'ওয়াশিং মেশিন', 'en' => 'Washing machines', 'words' => 'ওয়াশিং মেশিন, washing machine', 'fields' => [['kilos', 'কত কেজি', 'Takes', 'number', 'unit' => ['কেজি', 'kg'], 'list' => true, 'filter' => true], $warranty],
                        'brands' => ['Samsung|স্যামসাং' => [], 'LG|এলজি' => [], 'Walton|ওয়ালটন' => [], 'Singer|সিঙ্গার' => [], 'Haier|হায়ার' => [], 'Whirlpool|ওয়ার্লপুল' => []]],
                    ['key' => 'kitchen', 'bn' => 'রান্নাঘর', 'en' => 'Kitchen', 'words' => 'চুলা, ওভেন, ব্লেন্ডার, রাইস কুকার, হাঁড়ি, stove, oven, blender, rice cooker'],
                    ['key' => 'lighting', 'bn' => 'আলো ও ফ্যান', 'en' => 'Lights and fans', 'words' => 'ফ্যান, লাইট, ঝাড়বাতি, আইপিএস, fan, light, ips'],
                    ['key' => 'decor', 'bn' => 'সাজসজ্জা', 'en' => 'Decoration', 'words' => 'পর্দা, কার্পেট, শোপিস, curtain, carpet, showpiece'],
                ]],
            ['key' => 'fashion', 'icon' => '👗', 'bn' => 'পোশাক ও ফ্যাশন', 'en' => 'Clothes and fashion', 'group' => 'other', 'photos' => 1, 'set' => 'goods', 'prices' => $sale, 'shop' => 'clothing', 'words' => 'পোশাক, ফ্যাশন, fashion', 'fields' => [['size', 'সাইজ', 'Size', 'text', 'list' => true]],
                'children' => [
                    ['key' => 'men', 'bn' => 'ছেলেদের', 'en' => 'Men', 'words' => 'পাঞ্জাবি, শার্ট, প্যান্ট, লুঙ্গি, panjabi, shirt, pant'], ['key' => 'women', 'bn' => 'মেয়েদের', 'en' => 'Women', 'words' => 'শাড়ি, থ্রি পিস, বোরকা, saree, three piece, borka'],
                    ['key' => 'watches', 'bn' => 'ঘড়ি', 'en' => 'Watches', 'words' => 'ঘড়ি, হাতঘড়ি, watch'], ['key' => 'bags', 'bn' => 'ব্যাগ', 'en' => 'Bags', 'words' => 'ব্যাগ, bag'], ['key' => 'shoes', 'bn' => 'জুতা', 'en' => 'Shoes', 'words' => 'জুতা, স্যান্ডেল, shoe, sandal'],
                    ['key' => 'jewellery', 'bn' => 'গয়না', 'en' => 'Jewellery', 'words' => 'গয়না, আংটি, চুড়ি, jewellery, ring', 'note' => ['সোনা বা রুপা হলে ক্যারেট আর ওজন লিখুন।', 'For gold or silver write the carat and the weight.']],
                ]],
            ['key' => 'beauty', 'icon' => '🧴', 'bn' => 'সৌন্দর্য ও ব্যক্তিগত যত্ন', 'en' => 'Beauty and personal care', 'group' => 'other', 'photos' => 1, 'set' => 'only_new', 'prices' => $sale, 'words' => 'কসমেটিক্স, মেকআপ, পারফিউম, ক্রিম, cosmetics, makeup, perfume, cream',
                'note' => ['শুধু নতুন, খোলা হয়নি এমন জিনিস।', 'Only new, unopened things.'], 'fields' => [['bsti', 'BSTI নিবন্ধন আছে', 'BSTI registered', 'choice', 'options' => self::PAPER, 'need' => true, 'list' => true], ['expires', 'মেয়াদ কবে শেষ', 'Best before', 'text']]],
            ['key' => 'kids', 'icon' => '🧸', 'bn' => 'শিশুর জিনিস', 'en' => 'Things for children', 'group' => 'other', 'photos' => 1, 'set' => 'goods', 'prices' => $sale, 'words' => 'শিশু, বাচ্চা, baby', 'fields' => [['age', 'কত বয়সের জন্য', 'For which age', 'text', 'list' => true]],
                'children' => [
                    ['key' => 'toys', 'bn' => 'খেলনা', 'en' => 'Toys', 'words' => 'খেলনা, toy'], ['key' => 'strollers', 'bn' => 'স্ট্রলার ও দোলনা', 'en' => 'Strollers and cradles', 'words' => 'স্ট্রলার, দোলনা, stroller, cradle'], ['key' => 'kids_clothes', 'bn' => 'শিশুর পোশাক', 'en' => 'Clothes for children', 'words' => 'বাচ্চাদের পোশাক, শিশুর পোশাক, baby dress'],
                ]],
            ['key' => 'hobby', 'icon' => '📚', 'bn' => 'শখ, খেলাধুলা ও বই', 'en' => 'Hobbies, sports and books', 'group' => 'other', 'photos' => 1, 'set' => 'goods', 'prices' => $sale, 'shop' => 'stationery', 'words' => 'শখ, খেলাধুলা, hobby',
                'children' => [
                    ['key' => 'books', 'bn' => 'বই', 'en' => 'Books', 'words' => 'বই, উপন্যাস, book, novel', 'fields' => [['writer', 'লেখক', 'Writer', 'text', 'list' => true]]], ['key' => 'instruments', 'bn' => 'বাদ্যযন্ত্র', 'en' => 'Musical instruments', 'words' => 'গিটার, হারমোনিয়াম, তবলা, কিবোর্ড পিয়ানো, guitar, harmonium, tabla, piano'],
                    ['key' => 'sports', 'bn' => 'খেলার সরঞ্জাম', 'en' => 'Sports gear', 'words' => 'ক্রিকেট ব্যাট, ফুটবল, ব্যাডমিন্টন, cricket bat, football, badminton'], ['key' => 'gym', 'bn' => 'ব্যায়ামের যন্ত্র', 'en' => 'Fitness machines', 'words' => 'ট্রেডমিল, ডাম্বেল, ব্যায়ামের সাইকেল, treadmill, dumbbell'],
                ]],
            ['key' => 'farm', 'icon' => '🚜', 'bn' => 'কৃষি ও খামার', 'en' => 'Farming', 'group' => 'other', 'photos' => 1, 'set' => 'goods', 'prices' => $sale, 'shop' => 'farm_tools', 'words' => 'কৃষি, খামার, farm', 'fields' => [$usedFor, $problem],
                'note' => ['লাইসেন্স ছাড়া বীজ, সার বা কীটনাশক দেওয়া যাবে না।', 'No seeds, fertiliser or pesticide without a licence.'],
                'children' => [
                    ['key' => 'farm_machines', 'bn' => 'কৃষি যন্ত্র', 'en' => 'Farm machines', 'words' => 'পাওয়ার টিলার, ধান মাড়াই, স্প্রে মেশিন, power tiller, thresher, sprayer', 'fields' => [$power]], ['key' => 'pumps', 'bn' => 'সেচের পাম্প', 'en' => 'Irrigation pumps', 'words' => 'সেচ পাম্প, শ্যালো মেশিন, পানির পাম্প, water pump, shallow machine', 'fields' => [$power]],
                    ['key' => 'plants', 'bn' => 'গাছ ও চারা', 'en' => 'Plants and saplings', 'set' => 'none', 'words' => 'চারা, গাছের চারা, টব, sapling, plant'], ['key' => 'farm_gear', 'bn' => 'খামারের সরঞ্জাম', 'en' => 'Farm gear', 'words' => 'ইনকিউবেটর, খাঁচা, দুধ দোহন মেশিন, incubator, cage, milking machine'],
                ]],
            ['key' => 'animals', 'icon' => '🐄', 'bn' => 'পশুপাখি', 'en' => 'Animals and birds', 'group' => 'other', 'photos' => 1, 'set' => 'none', 'prices' => $sale, 'words' => 'পশু, পাখি, animal', 'note' => ['বন্যপ্রাণী ও বুনো পাখি দেওয়া যাবে না।', 'No wild animals or wild birds.'],
                'children' => [
                    ['key' => 'cows', 'bn' => 'গরু ও মহিষ', 'en' => 'Cows and buffaloes', 'words' => 'গরু, গাভী, ষাঁড়, বাছুর, মহিষ, cow, bull, calf, buffalo', 'fields' => [...$this->animal(), ['milk', 'দিনে দুধ', 'Milk a day', 'number', 'unit' => ['লিটার', 'litres'], 'list' => true]]],
                    ['key' => 'goats', 'bn' => 'ছাগল ও ভেড়া', 'en' => 'Goats and sheep', 'words' => 'ছাগল, খাসি, ভেড়া, goat, sheep', 'fields' => $this->animal()], ['key' => 'poultry', 'bn' => 'হাঁস-মুরগি', 'en' => 'Poultry', 'words' => 'মুরগি, হাঁস, কবুতর, কোয়েল, chicken, duck, pigeon, quail', 'fields' => $this->animal()],
                    ['key' => 'pets', 'bn' => 'পোষা প্রাণী', 'en' => 'Pets', 'words' => 'বিড়াল, কুকুর, অ্যাকুরিয়াম, খরগোশ, cat, dog, aquarium, rabbit', 'fields' => $this->animal()],
                    ['key' => 'animal_gear', 'bn' => 'পশুর খাদ্য ও সরঞ্জাম', 'en' => 'Feed and gear', 'set' => 'goods', 'words' => 'খড়, গোখাদ্য, ভুসি, পাখির খাঁচা, cattle feed, bird cage'],
                ]],
            ['key' => 'business', 'icon' => '🏭', 'bn' => 'ব্যবসার যন্ত্র ও সরঞ্জাম', 'en' => 'Business machines and gear', 'group' => 'other', 'photos' => 1, 'set' => 'devices', 'prices' => $sale, 'words' => 'ব্যবসার যন্ত্র, মেশিনারি, machinery', 'fields' => [$power, $usedFor, $problem],
                'children' => [
                    ['key' => 'shop_fridges', 'bn' => 'দোকানের ফ্রিজ ও শোকেস', 'en' => 'Shop fridges and showcases', 'words' => 'শোকেস ফ্রিজ, আইসক্রিম ফ্রিজ, দোকানের ফ্রিজ, showcase'], ['key' => 'machines', 'bn' => 'মেশিন', 'en' => 'Machines', 'words' => 'সেলাই মেশিন, মেশিন, sewing machine, machine'],
                    ['key' => 'generators', 'bn' => 'জেনারেটর', 'en' => 'Generators', 'words' => 'জেনারেটর, generator'], ['key' => 'office', 'bn' => 'অফিসের জিনিস', 'en' => 'Office things', 'words' => 'অফিসের টেবিল, অফিসের চেয়ার, ফটোকপি মেশিন, office table, office chair, photocopier'],
                ]],
            ['key' => 'services', 'icon' => '🛠️', 'bn' => 'কাজ ও সেবা', 'en' => 'Work and services', 'kind' => 'service', 'group' => 'services', 'photos' => 1, 'set' => 'none', 'prices' => ['from', 'total'], 'words' => 'সেবা, সার্ভিস, service',
                'note' => ['ডাক্তার, আইনজীবীর মতো লাইসেন্স লাগে এমন কাজ হলে লাইসেন্সের কথা বিবরণে লিখুন।', 'For work that needs a licence, such as a doctor or a lawyer, say so in the description.'],
                'fields' => [['areas', 'কোন কোন এলাকায় যান', 'Areas you serve', 'text', 'need' => true, 'list' => true], ['hours', 'কখন পাওয়া যায়', 'When', 'text'], ['experience', 'কত বছরের অভিজ্ঞতা', 'Experience', 'number', 'unit' => ['বছর', 'years'], 'list' => true]],
                'children' => [
                    ['key' => 'repair', 'bn' => 'মেরামত', 'en' => 'Repairs', 'words' => 'মেরামত, এসি সার্ভিস, ফ্রিজ মেরামত, মোবাইল সার্ভিসিং, repair, ac service, servicing'], ['key' => 'building', 'bn' => 'ঘর তৈরি ও রং', 'en' => 'Building and painting', 'words' => 'রাজমিস্ত্রি, রং মিস্ত্রি, টাইলস, রঙের কাজ, mason, painter, tiles work'],
                    ['key' => 'electric_plumbing', 'bn' => 'ইলেকট্রিক ও প্লাম্বিং', 'en' => 'Electrical work and plumbing', 'words' => 'ইলেকট্রিক মিস্ত্রি, ইলেকট্রিশিয়ান, ওয়্যারিং, প্লাম্বার, স্যানিটারি, electrician, wiring, plumber'], ['key' => 'moving', 'bn' => 'বাসা বদল', 'en' => 'House moving', 'words' => 'বাসা বদল, বাসা শিফটিং, house shifting, moving'],
                    ['key' => 'cleaning', 'bn' => 'পরিষ্কার', 'en' => 'Cleaning', 'words' => 'পরিষ্কার, ক্লিনিং, cleaning'], ['key' => 'tuition', 'bn' => 'টিউশন ও কোচিং', 'en' => 'Tuition and coaching', 'prices' => ['per_month', 'from'], 'words' => 'টিউশন, পড়াই, কোচিং, গৃহশিক্ষক, টিউটর, tuition, tutor, coaching', 'fields' => [['classes', 'কোন শ্রেণি ও বিষয়', 'Classes and subjects', 'text', 'need' => true, 'list' => true]]],
                    ['key' => 'events', 'bn' => 'ইভেন্ট ও ডেকোরেশন', 'en' => 'Events and decoration', 'words' => 'ডেকোরেটর, বিয়ের স্টেজ, ইভেন্ট, decorator, event, wedding'], ['key' => 'photography', 'bn' => 'ছবি ও ভিডিও', 'en' => 'Photos and video', 'words' => 'ফটোগ্রাফি, ভিডিও এডিটিং, photography, videography'],
                    ['key' => 'car_rental', 'bn' => 'গাড়ি ভাড়া', 'en' => 'Car hire', 'words' => 'গাড়ি ভাড়া, মাইক্রো ভাড়া, rent a car, car rental'], ['key' => 'other_services', 'bn' => 'অন্যান্য সেবা', 'en' => 'Other services', 'words' => 'দর্জি, রাঁধুনি, tailor, cook'],
                ]],
            ['key' => 'other', 'icon' => '📦', 'bn' => 'অন্যান্য', 'en' => 'Everything else', 'group' => 'other', 'photos' => 1, 'set' => 'goods', 'prices' => $sale, 'shop' => 'other'],
        ];
    }

    /** @return list<array<int|string, mixed>> */
    private function animal(): array
    {
        return [['breed', 'জাত', 'Breed', 'text', 'list' => true], ['age', 'বয়স', 'Age', 'text', 'list' => true], ['weight', 'আনুমানিক ওজন', 'Weight, about', 'number', 'unit' => ['কেজি', 'kg']], ['vaccinated', 'টিকা দেওয়া', 'Vaccinated', 'yes_no']];
    }

    /** @return array<string, array<int|string, mixed>> */
    private function phones(): array
    {
        $gb = fn (int $n) => ['ram' => $n];

        return [
            'Samsung|স্যামসাং' => ['Galaxy A05s', 'Galaxy A14', 'Galaxy A15', 'Galaxy A25', 'Galaxy A34', 'Galaxy A35', 'Galaxy A54', 'Galaxy A55', 'Galaxy M14', 'Galaxy S21', 'Galaxy S22' => $gb(8), 'Galaxy S23' => $gb(8), 'Galaxy S24' => $gb(8), 'Galaxy S24 Ultra' => $gb(12)],
            'Apple|অ্যাপল' => ['iPhone X' => $gb(3), 'iPhone XR' => $gb(3), 'iPhone 11' => $gb(4), 'iPhone 12' => $gb(4), 'iPhone 13' => $gb(4), 'iPhone 13 Pro' => $gb(6), 'iPhone 14' => $gb(6), 'iPhone 14 Pro' => $gb(6), 'iPhone 15' => $gb(6), 'iPhone 15 Pro' => $gb(8), 'iPhone 16' => $gb(8)],
            'Xiaomi|শাওমি' => ['Redmi 12', 'Redmi 13C', 'Redmi Note 10', 'Redmi Note 11', 'Redmi Note 12', 'Redmi Note 13', 'Poco X5', 'Poco X6'],
            'Realme|রিয়েলমি' => ['C53', 'C55', 'C67', 'Narzo 50'], 'Oppo|অপো' => ['A17', 'A18', 'A58', 'Reno 8', 'Reno 10'], 'Vivo|ভিভো' => ['Y17s', 'Y21', 'Y27', 'V27', 'V29'],
            'Infinix|ইনফিনিক্স' => ['Hot 30', 'Hot 40', 'Note 30'], 'Tecno|টেকনো' => ['Spark 10', 'Spark 20', 'Camon 20'], 'OnePlus|ওয়ানপ্লাস' => [], 'Google|গুগল' => ['Pixel 6', 'Pixel 7', 'Pixel 8'], 'Nokia|নোকিয়া' => ['105', '3310'],
            'Walton|ওয়ালটন' => [], 'Symphony|সিম্ফনি' => [], 'itel|আইটেল' => [], 'Motorola|মটোরোলা' => [], 'Huawei|হুয়াওয়ে' => [], 'Honor|অনার' => [],
        ];
    }

    /** @return array<string, array<int|string, mixed>> */
    private function cars(): array
    {
        return [
            'Toyota|টয়োটা' => ['Allion', 'Aqua' => ['fuel' => 'hybrid', 'gear' => 'auto'], 'Axio', 'C-HR', 'Corolla', 'Fielder', 'Harrier', 'Land Cruiser Prado', 'Noah', 'Passo', 'Premio', 'Prius' => ['fuel' => 'hybrid', 'gear' => 'auto'], 'Probox', 'Rush', 'Vitz'],
            'Honda|হোন্ডা' => ['Civic', 'CR-V', 'Fit', 'Grace', 'Vezel'], 'Nissan|নিসান' => ['Juke', 'Sunny', 'X-Trail'], 'Mitsubishi|মিতসুবিশি' => ['Lancer', 'Outlander', 'Pajero', 'Xpander'], 'Suzuki|সুজুকি' => ['Alto', 'Swift', 'Wagon R'],
            'Hyundai|হুন্দাই' => ['Creta', 'Tucson'], 'Kia|কিয়া' => ['Sportage'], 'Mazda|মাজদা' => ['Axela', 'CX-5'], 'Proton|প্রোটন' => ['Saga', 'X70'], 'Haval|হাভাল' => [], 'MG|এমজি' => [], 'Mercedes-Benz|মার্সিডিজ' => [], 'BMW|বিএমডব্লিউ' => [], 'Tata|টাটা' => [],
        ];
    }

    /** The engine class each one is sold by. @return array<string, array<int|string, mixed>> */
    private function motorcycles(): array
    {
        $cc = fn (int $n) => ['cc' => $n];

        return [
            'Honda|হোন্ডা' => ['Dio' => $cc(110), 'Livo' => $cc(110), 'Shine' => $cc(125), 'SP 125' => $cc(125), 'X-Blade' => $cc(160), 'CB Hornet 160R' => $cc(160)],
            'Yamaha|ইয়ামাহা' => ['Saluto' => $cc(125), 'FZS' => $cc(150), 'Fazer' => $cc(150), 'MT-15' => $cc(155), 'R15' => $cc(155)],
            'Suzuki|সুজুকি' => ['Hayate', 'Gixxer' => $cc(155), 'Gixxer SF' => $cc(155)],
            'Bajaj|বাজাজ' => ['CT 100' => $cc(100), 'Platina 100' => $cc(100), 'Discover 125' => $cc(125), 'Pulsar 150' => $cc(150), 'Pulsar NS160' => $cc(160)],
            'Hero|হিরো' => ['HF Deluxe' => $cc(100), 'Splendor Plus' => $cc(100), 'Glamour' => $cc(125), 'Hunk' => $cc(150)],
            'TVS|টিভিএস' => ['XL 100' => $cc(100), 'Metro Plus' => $cc(110), 'Raider 125' => $cc(125), 'Apache RTR 160' => $cc(160)],
            'Royal Enfield|রয়েল এনফিল্ড' => ['Classic 350' => $cc(350), 'Hunter 350' => $cc(350), 'Meteor 350' => $cc(350)],
            'Runner|রানার' => [], 'Keeway|কিওয়ে' => [], 'Lifan|লিফান' => [], 'Vespa|ভেসপা' => [],
        ];
    }
}
