<?php

namespace App\Modules\ServiceCatalog\Database\Seeders;

use App\Modules\ServiceCatalog\Models\ServiceCategory;
use App\Modules\ServiceCatalog\Models\ServiceItem;
use App\Modules\ServiceCatalog\Models\ServiceOption;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * M81.01 The starting list of services (Plan 08 part 4), for every
 * environment. No prices: each provider sets its own. The admin keeps the list
 * from then on: running it again adds only what is not there (by slug), and
 * neither changes nor brings back what an admin changed, switched off or
 * deleted. Added by hand (batch 22).
 */
class ServiceCatalogSeeder extends Seeder
{
    private const FIXED = ServiceItem::FIXED;

    private const QUOTE = ServiceItem::VISIT_QUOTE;

    private const HOURLY = ServiceItem::HOURLY;

    public function run(): void
    {
        DB::transaction(function () {
            $deleted = DB::table('audit_logs')->whereIn('event', ['platform.service_items.deleted', 'platform.service_categories.deleted'])->pluck('meta')
                ->map(fn ($meta) => json_decode((string) $meta, true)['slug'] ?? null)->filter()->flip();
            $place = 0;

            foreach ($this->kinds() as $slug => [$icon, $bn, $en, $warranty, $items]) {
                $place += 10;
                $kind = ServiceCategory::query()->where('slug', $slug)->first();

                if ($kind === null) {
                    if ($deleted->has($slug)) {
                        continue;
                    }

                    $kind = ServiceCategory::query()->create(['slug' => $slug, 'icon' => $icon, 'name_bn' => $bn, 'name_en' => $en, 'warranty_days' => $warranty, 'position' => $place,
                        // M81.13 (batch 24): a move does not begin before both agreed on what is moved.
                        'goods_list' => $slug === 'shifting']);
                }

                $there = ServiceItem::query()->whereIn('slug', array_column($items, 0))->pluck('slug')->flip();

                foreach ($items as $i => $item) {
                    if (! $there->has($item[0]) && ! $deleted->has($item[0])) {
                        $this->item($kind, $item, ($i + 1) * 10);
                    }
                }
            }
        });
    }

    /** @param array<int, mixed> $row slug, icon, bn, en, price type, minutes, warranty (null = its kind's), options [[bn, en]], includes bn, en, excludes bn, en */
    private function item(ServiceCategory $kind, array $row, int $position): void
    {
        $lines = fn (string $text) => $text === '' ? null : str_replace('|', "\n", $text);
        $item = ServiceItem::query()->create([
            'service_category_id' => $kind->getKey(), 'slug' => $row[0], 'icon' => $row[1], 'name_bn' => $row[2], 'name_en' => $row[3], 'price_type' => $row[4], 'minutes' => $row[5], 'warranty_days' => $row[6],
            'includes_bn' => $lines($row[8]), 'includes_en' => $lines($row[9]), 'excludes_bn' => $lines($row[10]), 'excludes_en' => $lines($row[11]), 'position' => $position,
        ]);

        foreach ($row[7] as $i => [$bn, $en]) {
            ServiceOption::query()->create(['service_item_id' => $item->getKey(), 'name_bn' => $bn, 'name_en' => $en, 'position' => ($i + 1) * 10]);
        }
    }

    /** slug => icon, name bn, name en, warranty days (null = the setting), services @return array<string, array{0: string, 1: string, 2: string, 3: ?int, 4: list<array<int, mixed>>}> */
    private function kinds(): array
    {
        $ton = [['১ থেকে ১.৫ টন', '1 to 1.5 ton'], ['২ টন', '2 ton']];
        // Nearly every repair starts like this: somebody comes, looks and says what it costs.
        $look = ['সমস্যা খোঁজা|কত লাগবে জানানো, আপনি মানলে কাজ', 'Finding the fault|Telling you the cost; work starts once you agree'];
        $parts = ['যন্ত্রাংশের দাম', 'The price of parts'];

        return [
            'ac' => ['❄️', 'এসি সার্ভিস ও মেরামত', 'AC service and repair', null, [
                ['ac-basic-service', '❄️', 'এসি বেসিক সার্ভিস', 'AC basic service', self::FIXED, 60, null, $ton, 'ফিল্টার ধোয়া|কয়েল পরিষ্কার|গ্যাসের চাপ দেখা|পানি পড়া দেখা', 'Filter wash|Coil cleaning|Gas pressure check|Water leak check', 'গ্যাস ভরা|যন্ত্রাংশ', 'Gas refill|Parts'],
                ['ac-master-service', '🧼', 'এসি মাস্টার সার্ভিস', 'AC master service', self::FIXED, 120, null, $ton, 'ভেতর ও বাইরের ইউনিট খুলে ধোয়া|ফিল্টার ও কয়েল পরিষ্কার|গ্যাসের চাপ দেখা', 'Taking the inside and outside units apart and washing them|Filter and coil cleaning|Gas pressure check', 'গ্যাস ভরা|যন্ত্রাংশ', 'Gas refill|Parts'],
                ['ac-jet-wash', '💦', 'এসি জেট ওয়াশ', 'AC jet wash', self::FIXED, 75, null, $ton, 'পানির চাপ দিয়ে কয়েল ও ফ্যান ধোয়া|ফিল্টার ধোয়া', 'Washing coil and fan with a water jet|Filter wash', 'গ্যাস ভরা|যন্ত্রাংশ', 'Gas refill|Parts'],
                ['ac-water-leak', '💧', 'এসির পানি পড়া ঠিক করা', 'AC water leak', self::FIXED, 60, null, [['প্রতিটা এসি', 'Each AC']], 'পানির লাইন ও ট্রে পরিষ্কার|পরীক্ষা করে দেখানো', 'Cleaning the drain line and tray|Testing it with you', 'নতুন পাইপ বা যন্ত্রাংশ', 'New pipe or parts'],
                ['ac-gas-charge', '🧯', 'এসি গ্যাস চার্জ', 'AC gas charge', self::FIXED, 90, 30, $ton, 'লিক খোঁজা|গ্যাস ভরা ও চাপ দেখা', 'Finding leaks|Gas refill and pressure check', 'কম্প্রেসর মেরামত|বড় লিক মেরামত', 'Compressor repair|Repair of big leaks'],
                ['ac-installation', '🔩', 'এসি লাগানো', 'AC installation', self::FIXED, 180, null, $ton, 'ভেতর ও বাইরের ইউনিট বসানো|পাইপ ও তার জোড়া|চালু করে দেখানো', 'Fitting the inside and outside units|Joining pipe and wire|Testing it with you', 'বাড়তি পাইপ, তার ও স্ট্যান্ড', 'Extra pipe, wire and stand'],
                ['ac-removal', '📤', 'এসি খোলা', 'AC removal', self::FIXED, 90, 0, $ton, 'গ্যাস আটকে রেখে খোলা|ইউনিট নামিয়ে দেওয়া', 'Locking the gas and taking it off|Bringing the units down', 'অন্য বাসায় নেওয়া|আবার লাগানো', 'Moving it to another home|Fitting it again'],
                ['ac-repair', '🔧', 'এসি মেরামত', 'AC repair', self::QUOTE, 120, null, [], ...$look, ...$parts],
            ]],
            'appliance' => ['🧊', 'ফ্রিজ ও ঘরের যন্ত্র', 'Fridge and home appliances', null, [
                ['fridge-repair', '🧊', 'ফ্রিজ মেরামত', 'Fridge repair', self::QUOTE, 120, null, [], ...$look, ...$parts],
                ['washing-machine-repair', '🧺', 'ওয়াশিং মেশিন মেরামত', 'Washing machine repair', self::QUOTE, 90, null, [], ...$look, ...$parts],
                ['oven-repair', '🍲', 'ওভেন মেরামত', 'Oven repair', self::QUOTE, 60, null, [], ...$look, ...$parts],
                ['geyser-service', '🚿', 'গিজার লাগানো ও মেরামত', 'Geyser fitting and repair', self::QUOTE, 90, null, [['নতুন লাগানো', 'Fitting a new one'], ['মেরামত', 'Repair']], ...$look, ...$parts],
                ['water-filter-service', '🥤', 'পানির ফিল্টার সার্ভিস', 'Water filter service', self::FIXED, 45, null, [['ফিল্টার বদলানো', 'Changing the filters'], ['নতুন লাগানো', 'Fitting a new one']], 'খুলে পরিষ্কার|লাগিয়ে পরীক্ষা', 'Taking apart and cleaning|Fitting and testing', 'নতুন ফিল্টারের দাম', 'The price of new filters'],
            ]],
            'tv' => ['📺', 'টিভি লাগানো ও মেরামত', 'TV fitting and repair', null, [
                ['tv-wall-mount', '📺', 'টিভি দেয়ালে লাগানো', 'TV wall mounting', self::FIXED, 45, null, [['৩২ থেকে ৪৩ ইঞ্চি', '32 to 43 inch'], ['৫০ থেকে ৬৫ ইঞ্চি', '50 to 65 inch']], 'দেয়ালে ছিদ্র ও স্ট্যান্ড লাগানো|তার গুছানো', 'Drilling and fitting the bracket|Tidying cables', 'স্ট্যান্ডের দাম', 'The bracket itself'],
                ['tv-repair', '🛠️', 'টিভি মেরামত', 'TV repair', self::QUOTE, 90, null, [['ছবি বা স্ক্রিন', 'Picture or screen'], ['শব্দ', 'Sound'], ['চালু হয় না', 'Does not start']], ...$look, ...$parts],
            ]],
            'mobile-computer' => ['💻', 'মোবাইল ও কম্পিউটার মেরামত', 'Mobile and computer repair', null, [
                ['mobile-screen', '📱', 'মোবাইলের স্ক্রিন বদল', 'Mobile screen replacement', self::QUOTE, 60, 30, [['অ্যান্ড্রয়েড', 'Android'], ['আইফোন', 'iPhone']], 'মডেল দেখে দাম জানানো|স্ক্রিন বদল ও পরীক্ষা, আপনি মানলে', 'Telling you the price for your model|Changing and testing the screen once you agree', 'স্ক্রিনের দাম', 'The screen itself'],
                ['mobile-battery', '🔋', 'মোবাইলের ব্যাটারি বা চার্জের সমস্যা', 'Mobile battery or charging problem', self::QUOTE, 45, null, [['ব্যাটারি', 'Battery'], ['চার্জের জায়গা', 'Charging port']], ...$look, ...$parts],
                ['laptop-service', '💻', 'ল্যাপটপ ও কম্পিউটার সার্ভিস', 'Laptop and computer service', self::FIXED, 90, null, [['ভেতরে পরিষ্কার ও থার্মাল পেস্ট', 'Inside cleaning and thermal paste'], ['সফটওয়্যার সেটআপ', 'Software setup']], 'কাজটা করা|পরীক্ষা করে দেওয়া', 'Doing the work|Testing it', 'লাইসেন্সের দাম|যন্ত্রাংশ', 'Licence cost|Parts'],
                ['cctv-installation', '📹', 'সিসিটিভি ক্যামেরা লাগানো', 'CCTV camera fitting', self::FIXED, 60, null, [['প্রতিটা ক্যামেরা', 'Each camera']], 'ক্যামেরা বসানো|মোবাইলে দেখার সেটআপ', 'Fitting the camera|Setting it up on your phone', 'ক্যামেরা, তার ও রেকর্ডারের দাম', 'Camera, cable and recorder'],
                ['printer-repair', '🖨️', 'প্রিন্টার মেরামত', 'Printer repair', self::QUOTE, 60, null, [], ...$look, ...$parts],
            ]],
            'electric' => ['💡', 'ইলেকট্রিকের কাজ', 'Electrical work', null, [
                ['fan-light-fitting', '💡', 'ফ্যান ও লাইট লাগানো', 'Fan and light fitting', self::FIXED, 30, null, [['সিলিং ফ্যান (প্রতিটা)', 'Ceiling fan (each)'], ['লাইট (প্রতিটা)', 'Light (each)']], 'লাগানো ও চালু করে দেখানো', 'Fitting and testing', 'ফ্যান বা লাইটের দাম', 'The fan or light itself'],
                ['switch-socket', '🔌', 'সুইচ, সকেট ও MCB', 'Switch, socket and MCB', self::FIXED, 30, null, [['সুইচ বা সকেট (প্রতিটা)', 'Switch or socket (each)'], ['MCB (প্রতিটা)', 'MCB (each)']], 'পুরোনোটা খুলে নতুন লাগানো|পরীক্ষা', 'Taking off the old one and fitting the new one|Testing', 'সুইচ, সকেট বা MCB-র দাম', 'The switch, socket or MCB itself'],
                ['wiring', '⚡', 'বাসার ওয়্যারিং', 'House wiring', self::QUOTE, 120, null, [], ...$look, 'তার ও অন্য জিনিসের দাম', 'Wire and other things'],
                ['ips-service', '🔋', 'আইপিএস লাগানো ও মেরামত', 'IPS fitting and repair', self::QUOTE, 90, null, [['নতুন লাগানো', 'Fitting a new one'], ['মেরামত', 'Repair']], ...$look, 'আইপিএস, ব্যাটারি ও যন্ত্রাংশের দাম', 'IPS, battery and parts'],
                ['electrician-hourly', '🧰', 'ঘণ্টা হিসাবে ইলেকট্রিশিয়ান', 'Electrician by the hour', self::HOURLY, 60, null, [['একজন ইলেকট্রিশিয়ান', 'One electrician']], 'ছোটখাটো কাজ, এক ঘণ্টা করে', 'Small jobs, hour by hour', 'জিনিসপত্রের দাম', 'Materials'],
            ]],
            'plumbing' => ['🚰', 'প্লাম্বিং', 'Plumbing', null, [
                ['tap-basin', '🚰', 'কল ও বেসিন', 'Taps and basins', self::FIXED, 45, null, [['কল বদল (প্রতিটা)', 'Tap replacement (each)'], ['বেসিন লাগানো', 'Basin fitting']], 'লাগানো ও লিক পরীক্ষা', 'Fitting and leak check', 'কল বা বেসিনের দাম', 'The tap or basin itself'],
                ['toilet-fitting', '🚽', 'কমোড ও ফ্ল্যাশ', 'Toilet and flush', self::FIXED, 90, null, [['কমোড লাগানো', 'Toilet fitting'], ['ফ্ল্যাশ ঠিক করা', 'Flush repair']], 'লাগানো বা ঠিক করা|লিক পরীক্ষা', 'Fitting or repair|Leak check', 'কমোড, ফ্ল্যাশ ও যন্ত্রাংশের দাম', 'Toilet, flush and parts'],
                ['water-line-repair', '🔧', 'পানির লাইন মেরামত', 'Water line repair', self::QUOTE, 120, null, [], ...$look, 'পাইপ ও অন্য জিনিসের দাম', 'Pipes and other things'],
                ['water-pump', '⚙️', 'পানির মোটর লাগানো ও মেরামত', 'Water pump fitting and repair', self::QUOTE, 120, null, [['নতুন লাগানো', 'Fitting a new one'], ['মেরামত', 'Repair']], ...$look, 'মোটর ও যন্ত্রাংশের দাম', 'Pump and parts'],
            ]],
            'cleaning' => ['🧽', 'ঘর পরিষ্কার', 'Home cleaning', 2, [
                ['bathroom-cleaning', '🧽', 'বাথরুম গভীর পরিষ্কার', 'Bathroom deep cleaning', self::FIXED, 90, null, [['১টা বাথরুম', '1 bathroom'], ['২টা বাথরুম', '2 bathrooms']], 'টাইলস, কমোড, বেসিন, আয়না|দাগ তোলা', 'Tiles, toilet, basin, mirror|Stain removal', 'পানির ট্যাংক', 'Water tank'],
                ['kitchen-cleaning', '🍳', 'রান্নাঘর গভীর পরিষ্কার', 'Kitchen deep cleaning', self::FIXED, 120, null, [['ছোট রান্নাঘর', 'Small kitchen'], ['বড় রান্নাঘর', 'Big kitchen']], 'চুলা, টাইলস, সিংক|তেলের দাগ তোলা', 'Stove, tiles, sink|Grease removal', 'কেবিনেটের ভেতর|চিমনি খোলা', 'Inside of cabinets|Taking the chimney apart'],
                ['home-cleaning', '🏠', 'পুরো বাসা পরিষ্কার', 'Whole home cleaning', self::FIXED, 300, null, [['১,০০০ বর্গফুট পর্যন্ত', 'Up to 1,000 sq ft'], ['১,০০০ থেকে ১,৫০০ বর্গফুট', '1,000 to 1,500 sq ft'], ['১,৫০০ থেকে ২,০০০ বর্গফুট', '1,500 to 2,000 sq ft']], 'মেঝে, জানালা, দরজা|বাথরুম ও রান্নাঘর', 'Floors, windows, doors|Bathrooms and kitchen', 'সোফা ও কার্পেট|ভারী জিনিস সরানো', 'Sofas and carpets|Moving heavy things'],
                ['sofa-carpet-cleaning', '🛋️', 'সোফা ও কার্পেট পরিষ্কার', 'Sofa and carpet cleaning', self::FIXED, 90, null, [['সোফার প্রতিটা সিট', 'Each sofa seat'], ['কার্পেট (প্রতিটা)', 'Carpet (each)']], 'ধুলা টানা|শ্যাম্পু করে ধোয়া', 'Vacuuming|Shampoo wash', 'ছেঁড়া সেলাই', 'Mending tears'],
                ['water-tank-cleaning', '🛢️', 'পানির ট্যাংক পরিষ্কার', 'Water tank cleaning', self::FIXED, 120, null, [['১,০০০ লিটার পর্যন্ত', 'Up to 1,000 litres'], ['১,০০০ লিটারের বেশি', 'More than 1,000 litres']], 'পানি বের করে ভেতরে ঘষা|জীবাণুমুক্ত করা', 'Emptying and scrubbing|Disinfecting', 'লাইন মেরামত', 'Line repair'],
            ]],
            'shifting' => ['📦', 'বাসা বদল', 'House shifting', 0, [
                ['house-shifting', '📦', 'বাসা বদল', 'House shifting', self::QUOTE, 240, null, [['ব্যাচেলর', 'Bachelor'], ['পরিবার', 'Family']], 'আগে দেখে দাম জানানো|প্যাকিং, গাড়ি, ওঠানো-নামানো, আপনি মানলে', 'A price after a look|Packing, vehicle, loading and unloading once you agree', 'ফার্নিচার খোলা ও লাগানো আলাদা', 'Taking furniture apart and fitting it is extra'],
                ['office-shifting', '🏢', 'অফিস বদল', 'Office shifting', self::QUOTE, 480, null, [], 'আগে দেখে দাম জানানো|প্যাকিং, গাড়ি, ওঠানো-নামানো, আপনি মানলে', 'A price after a look|Packing, vehicle, loading and unloading once you agree', 'এসি খোলা ও লাগানো আলাদা', 'Taking off and fitting ACs is extra'],
            ]],
            'parlour' => ['💄', 'বাসায় পার্লার', 'Parlour at home', 0, [
                ['facial', '🧖', 'ফেসিয়াল', 'Facial', self::FIXED, 60, null, [['সাধারণ', 'Regular'], ['স্পেশাল', 'Special']], 'পরিষ্কার, স্ক্রাব, মাসাজ ও প্যাক', 'Cleaning, scrub, massage and pack', 'চুল ও মেকআপ', 'Hair and make-up'],
                ['mehendi', '🌿', 'মেহেদি', 'Mehendi', self::FIXED, 90, null, [['এক হাত', 'One hand'], ['দুই হাত', 'Both hands']], 'মেহেদি ও নকশা', 'Mehendi and design', '', ''],
                ['bridal-makeup', '👰', 'বিয়ের সাজ', 'Bridal make-up', self::FIXED, 180, null, [['গায়ে হলুদ', 'Gaye holud'], ['বিয়ে বা বৌভাত', 'Wedding or reception']], 'মেকআপ ও চুল|শাড়ি পরানো', 'Make-up and hair|Draping the sari', 'গয়না ও ফুল', 'Jewellery and flowers'],
                ['mens-grooming', '💈', 'ছেলেদের চুল ও দাড়ি', 'Haircut and shave for men', self::FIXED, 45, null, [['চুল কাটা', 'Haircut'], ['চুল ও দাড়ি', 'Haircut and shave']], 'চুল কাটা, পরিষ্কার করা', 'Cutting and cleaning up', 'চুলে রং', 'Hair colour'],
            ]],
            'home-repair' => ['🛠️', 'রং, কাঠ ও ঘরের কাজ', 'Paint, wood and home repairs', null, [
                ['painting', '🎨', 'বাসা রং করা', 'House painting', self::QUOTE, 480, null, [], 'মাপ নিয়ে দাম জানানো|দেয়াল ঘষা ও রং, আপনি মানলে', 'A price after measuring|Rubbing down and painting once you agree', 'রঙের দাম', 'The paint itself'],
                ['carpenter', '🪚', 'কাঠমিস্ত্রি', 'Carpenter', self::QUOTE, 120, null, [], ...$look, 'কাঠ ও অন্য জিনিসের দাম', 'Wood and other things'],
                ['thai-glass', '🪟', 'থাই ও গ্লাসের কাজ', 'Thai and glass work', self::QUOTE, 120, null, [], ...$look, 'গ্লাস ও ফ্রেমের দাম', 'Glass and frame'],
                ['pest-control', '🪳', 'পোকা দমন', 'Pest control', self::QUOTE, 120, null, [['তেলাপোকা ও পিঁপড়া', 'Cockroaches and ants'], ['ছারপোকা', 'Bed bugs'], ['উইপোকা', 'Termites']], 'দেখে দাম জানানো|ওষুধ দেওয়া, আপনি মানলে', 'A price after a look|Treatment once you agree', 'ঘরের জিনিস সরানো', 'Moving things in the house'],
            ]],
        ];
    }
}
