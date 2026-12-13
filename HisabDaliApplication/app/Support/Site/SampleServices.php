<?php

namespace App\Support\Site;

use App\Support\Display;

/**
 * Sample service booking data (M81) for the MS1a screens. Nothing is saved
 * or sent; booking makes a sample number only. Service booking opens in R3
 * (MS10) for the whole country, all categories at once (owner, 13 December
 * 2026).
 *
 * Owner's decisions: each provider sets their own price (admin limits are
 * optional and off at the start); the buyer picks the provider; the price
 * seen at booking is locked; the provider confirms within 30 minutes
 * (default) or the buyer picks someone else and cancelling is free; the
 * platform never assigns a provider by itself; police clearance optional,
 * warranty 7 days (both admin settings).
 */
class SampleServices
{
    /** Minutes a provider has to confirm (M81.14 setting). */
    public const CONFIRM_MINUTES = 30;

    /** Default warranty days (M81.14 setting). */
    public const WARRANTY_DAYS = 7;

    /** Price types (M81.01): fixed price, visit charge then a quote, by the hour. */
    public const PRICE_TYPES = ['fixed', 'visit_quote', 'hourly'];

    /** Time slots offered on the booking form. */
    public const SLOTS = ['09-11', '11-13', '14-16', '16-18', '18-20'];

    /** Booking steps, in order (M81.06). */
    public const STEPS = ['requested', 'confirmed', 'on_the_way', 'started', 'done'];

    /** @return array<string, array> slug => service */
    public static function services(): array
    {
        // slug, category, icon, name bn, name en, price type, minutes, warranty days,
        // options [[key, bn, en]], includes bn|en, excludes bn|en
        $rows = [
            ['ac-basic-service', 'ac', '❄️', 'এসি বেসিক সার্ভিস', 'AC basic service', 'fixed', 60, 7,
                [['1-1.5', '১ থেকে ১.৫ টন', '1 to 1.5 ton'], ['2', '২ টন', '2 ton']],
                'ফিল্টার ধোয়া|কয়েল পরিষ্কার|গ্যাসের চাপ দেখা|পানি পড়া দেখা', 'Filter wash|Coil cleaning|Gas pressure check|Water leak check',
                'গ্যাস ভরা|যন্ত্রাংশ', 'Gas refill|Parts'],
            ['ac-gas-charge', 'ac', '🧯', 'এসি গ্যাস চার্জ', 'AC gas charge', 'fixed', 90, 30,
                [['1-1.5', '১ থেকে ১.৫ টন', '1 to 1.5 ton'], ['2', '২ টন', '2 ton']],
                'লিক খোঁজা ও ঠিক করা|পুরো গ্যাস ভরা', 'Find and fix leaks|Full gas refill',
                'কম্প্রেসর মেরামত', 'Compressor repair'],
            ['ac-repair', 'ac', '🔧', 'এসি মেরামত', 'AC repair', 'visit_quote', 120, 7,
                [['check', 'দেখে quote', 'Check and quote']],
                'সমস্যা খোঁজা|quote দেওয়া, আপনি মানলে কাজ', 'Find the fault|A quote; work starts once you agree',
                'যন্ত্রাংশের দাম quote-এ আলাদা', 'Parts are priced in the quote'],
            ['fridge-repair', 'appliance', '🧊', 'ফ্রিজ মেরামত', 'Fridge repair', 'visit_quote', 120, 7,
                [['check', 'দেখে quote', 'Check and quote']],
                'সমস্যা খোঁজা|quote দেওয়া', 'Find the fault|A quote',
                'যন্ত্রাংশের দাম quote-এ আলাদা', 'Parts are priced in the quote'],
            ['tv-wall-mount', 'tv', '📺', 'টিভি দেয়ালে লাগানো', 'TV wall mounting', 'fixed', 45, 7,
                [['32-43', '৩২ থেকে ৪৩ ইঞ্চি', '32 to 43 inch'], ['50-65', '৫০ থেকে ৬৫ ইঞ্চি', '50 to 65 inch']],
                'দেয়ালে ছিদ্র ও স্ট্যান্ড লাগানো|তার গুছানো', 'Drilling and fitting the bracket|Tidying cables',
                'স্ট্যান্ডের দাম', 'The bracket itself'],
            ['mobile-screen', 'mobile-computer', '📱', 'মোবাইলের স্ক্রিন বদল', 'Mobile screen replacement', 'fixed', 60, 30,
                [['android', 'অ্যান্ড্রয়েড (সাধারণ)', 'Android (standard)'], ['iphone', 'আইফোন', 'iPhone']],
                'স্ক্রিন বদল|পরীক্ষা করে দেওয়া', 'Screen replacement|Tested before handover',
                'পানিতে পড়া ফোন', 'Water-damaged phones'],
            ['laptop-service', 'mobile-computer', '💻', 'ল্যাপটপ সার্ভিস ও সফটওয়্যার', 'Laptop service and software', 'fixed', 90, 7,
                [['clean', 'ভেতরে পরিষ্কার ও থার্মাল পেস্ট', 'Inside cleaning and thermal paste'], ['windows', 'Windows সেটআপ', 'Windows setup']],
                'পরিষ্কার|পরীক্ষা', 'Cleaning|Testing',
                'লাইসেন্সের দাম|যন্ত্রাংশ', 'Licence cost|Parts'],
            ['fan-light-fitting', 'electric', '💡', 'ফ্যান ও লাইট লাগানো', 'Fan and light fitting', 'fixed', 30, 7,
                [['fan', 'সিলিং ফ্যান (প্রতিটা)', 'Ceiling fan (each)'], ['light', 'লাইট (প্রতিটা)', 'Light (each)']],
                'লাগানো ও চালু করে দেখানো', 'Fitting and testing',
                'ফ্যান বা লাইটের দাম', 'The fan or light itself'],
            ['wiring', 'electric', '🔌', 'ওয়্যারিং ও MCB', 'Wiring and MCB', 'visit_quote', 120, 7,
                [['check', 'দেখে quote', 'Check and quote']],
                'লাইন পরীক্ষা|quote দেওয়া', 'Line check|A quote',
                'তার ও যন্ত্রাংশের দাম quote-এ', 'Wire and parts are in the quote'],
            ['tap-basin', 'plumbing', '🚰', 'কল ও বেসিন', 'Taps and basins', 'fixed', 45, 7,
                [['tap', 'কল বদল (প্রতিটা)', 'Tap replacement (each)'], ['basin', 'বেসিন লাগানো', 'Basin fitting']],
                'লাগানো ও লিক পরীক্ষা', 'Fitting and leak check',
                'কল বা বেসিনের দাম', 'The tap or basin itself'],
            ['bathroom-cleaning', 'cleaning', '🧽', 'বাথরুম গভীর পরিষ্কার', 'Bathroom deep cleaning', 'fixed', 90, 2,
                [['1', '১টা বাথরুম', '1 bathroom'], ['2', '২টা বাথরুম', '2 bathrooms']],
                'টাইলস, কমোড, বেসিন, আয়না|দাগ তোলা', 'Tiles, toilet, basin, mirror|Stain removal',
                'পানির ট্যাংক', 'Water tank'],
            ['house-shifting', 'shifting', '📦', 'বাসা বদল', 'House shifting', 'visit_quote', 240, 0,
                [['bachelor', 'ব্যাচেলর', 'Bachelor'], ['family', 'পরিবার', 'Family']],
                'প্যাকিং|গাড়ি|ওঠানো-নামানো', 'Packing|Vehicle|Loading and unloading',
                'ফার্নিচার খোলা ও লাগানো আলাদা', 'Furniture dismantling and fitting is extra'],
        ];

        $services = [];
        foreach ($rows as $r) {
            $split = fn (string $s) => explode('|', $s);
            $services[$r[0]] = [
                'slug' => $r[0], 'category' => $r[1], 'icon' => $r[2], 'name' => ['bn' => $r[3], 'en' => $r[4]],
                'price_type' => $r[5], 'minutes' => $r[6], 'warranty' => $r[7],
                'options' => array_map(fn ($o) => ['key' => $o[0], 'bn' => $o[1], 'en' => $o[2]], $r[8]),
                'includes' => ['bn' => $split($r[9]), 'en' => $split($r[10])],
                'excludes' => ['bn' => $split($r[11]), 'en' => $split($r[12])],
            ];
        }

        return $services;
    }

    /** @return array<string, array> slug => provider */
    public static function providers(): array
    {
        // slug, icon, name bn, name en, kind (solo/shop), district, areas bn, areas en, rating, reviews, jobs,
        // verified, police clearance, since, about bn, about en, visit charge, prices [service => [option => price]], next free slot
        $rows = [
            ['cool-care', '❄️', 'কুল কেয়ার এসি সার্ভিস', 'Cool Care AC Service', 'shop', 'dhaka', 'মিরপুর, পল্লবী, কাফরুল', 'Mirpur, Pallabi, Kafrul', 4.8, 312, 540, true, true, 2021,
                'এসি আর ফ্রিজের দোকান, ৬ জন technician।', 'AC and fridge shop with 6 technicians.', 300,
                ['ac-basic-service' => ['1-1.5' => 800, '2' => 1000], 'ac-gas-charge' => ['1-1.5' => 3500, '2' => 4200], 'ac-repair' => ['check' => 0], 'fridge-repair' => ['check' => 0]], '11-13'],
            ['rahat-technician', '🧰', 'রাহাত হোসেন', 'Rahat Hossain', 'solo', 'dhaka', 'মিরপুর, শেওড়াপাড়া, আগারগাঁও', 'Mirpur, Shewrapara, Agargaon', 4.6, 88, 140, true, false, 2024,
                'একা কাজ করি, ৮ বছরের অভিজ্ঞতা।', 'I work on my own; 8 years of experience.', 200,
                ['ac-basic-service' => ['1-1.5' => 700, '2' => 900], 'ac-repair' => ['check' => 0], 'fan-light-fitting' => ['fan' => 250, 'light' => 120], 'wiring' => ['check' => 0]], '09-11'],
            ['frost-solution', '🧊', 'ফ্রস্ট সলিউশন', 'Frost Solution', 'shop', 'dhaka', 'উত্তরা, তুরাগ, বিমানবন্দর', 'Uttara, Turag, Airport', 4.5, 141, 260, true, true, 2022,
                'এসি, ফ্রিজ আর ওয়াশিং মেশিন।', 'AC, fridge and washing machines.', 350,
                ['ac-basic-service' => ['1-1.5' => 900, '2' => 1100], 'ac-gas-charge' => ['1-1.5' => 3800, '2' => 4500], 'fridge-repair' => ['check' => 0]], '14-16'],
            ['screen-doctor', '📱', 'স্ক্রিন ডক্টর', 'Screen Doctor', 'shop', 'dhaka', 'ধানমন্ডি, মোহাম্মদপুর, লালমাটিয়া', 'Dhanmondi, Mohammadpur, Lalmatia', 4.7, 205, 410, true, false, 2023,
                'মোবাইল আর ল্যাপটপ, দোকানে বা বাসায়।', 'Phones and laptops, in the shop or at home.', 150,
                ['mobile-screen' => ['android' => 2800, 'iphone' => 9500], 'laptop-service' => ['clean' => 1200, 'windows' => 800]], '16-18'],
            ['pani-fix', '🚰', 'পানি ফিক্স প্লাম্বিং', 'Pani Fix Plumbing', 'shop', 'chattogram', 'হালিশহর, আগ্রাবাদ, পাহাড়তলী', 'Halishahar, Agrabad, Pahartali', 4.4, 63, 120, true, false, 2025,
                'কল, বেসিন, পানির লাইন আর মোটর।', 'Taps, basins, water lines and motors.', 200,
                ['tap-basin' => ['tap' => 350, 'basin' => 900]], '09-11'],
            ['jhakjhake', '🧽', 'ঝকঝকে ক্লিনিং', 'Jhakjhake Cleaning', 'shop', 'dhaka', 'গুলশান, বনানী, বারিধারা, বাড্ডা', 'Gulshan, Banani, Baridhara, Badda', 4.6, 97, 230, true, true, 2024,
                'প্রশিক্ষিত দল, নিজের যন্ত্র ও কেমিক্যাল।', 'Trained team with its own tools and chemicals.', 0,
                ['bathroom-cleaning' => ['1' => 1200, '2' => 2200]], '11-13'],
            ['tv-point-sylhet', '📺', 'টিভি পয়েন্ট', 'TV Point', 'shop', 'sylhet', 'জিন্দাবাজার, আম্বরখানা, উপশহর', 'Zindabazar, Ambarkhana, Upashahar', 4.3, 39, 75, false, false, 2026,
                'টিভি লাগানো আর ইলেকট্রিকের কাজ।', 'TV fitting and electrical work.', 150,
                ['tv-wall-mount' => ['32-43' => 600, '50-65' => 900], 'fan-light-fitting' => ['fan' => 200, 'light' => 100]], '18-20'],
            ['moving-bd', '🚚', 'মুভিং বিডি', 'Moving BD', 'shop', 'dhaka', 'ঢাকার সব এলাকা', 'All of Dhaka', 4.5, 54, 90, true, true, 2023,
                'পিকআপ আর কাভার্ড ভ্যান, প্যাকিং দল।', 'Pickups and covered vans with a packing team.', 500,
                ['house-shifting' => ['bachelor' => 0, 'family' => 0]], '09-11'],
        ];

        $providers = [];
        foreach ($rows as $r) {
            $district = Locations::district($r[5]);
            $providers[$r[0]] = [
                'slug' => $r[0], 'icon' => $r[1], 'name' => ['bn' => $r[2], 'en' => $r[3]], 'kind' => $r[4],
                'district' => $r[5], 'district_name' => ['bn' => $district['bn'], 'en' => $district['en']],
                'areas' => ['bn' => $r[6], 'en' => $r[7]], 'rating' => $r[8], 'reviews' => $r[9], 'jobs' => $r[10],
                'verified' => $r[11], 'police' => $r[12], 'since' => $r[13], 'about' => ['bn' => $r[14], 'en' => $r[15]],
                'visit_charge' => $r[16], 'prices' => $r[17], 'next_slot' => $r[18],
            ];
        }

        return $providers;
    }

    public static function find(string $slug): ?array
    {
        return self::services()[$slug] ?? null;
    }

    public static function provider(string $slug): ?array
    {
        return self::providers()[$slug] ?? null;
    }

    public static function inCategory(?string $category, ?string $query = null): array
    {
        $query = mb_strtolower(trim((string) $query));

        return array_values(array_filter(self::services(), fn (array $s) => (! $category || $s['category'] === $category)
            && ($query === '' || str_contains(mb_strtolower($s['name']['bn'].' '.$s['name']['en'].' '.implode(' ', array_intersect_key(MarketCategories::find($s['category']) ?? [], ['bn' => 1, 'en' => 1]))), $query))));
    }

    /** Providers who offer a service, optionally in one district, sorted by price, rating or jobs (buyer's choice, M81.05). */
    public static function providersFor(string $service, ?string $district = null, string $sort = 'rating'): array
    {
        $list = array_values(array_filter(self::providers(), fn (array $p) => isset($p['prices'][$service]) && (! $district || $p['district'] === $district)));
        usort($list, match ($sort) {
            'price' => fn ($a, $b) => self::lowest($a, $service) <=> self::lowest($b, $service),
            'jobs' => fn ($a, $b) => $b['jobs'] <=> $a['jobs'],
            default => fn ($a, $b) => [$b['rating'], $b['reviews']] <=> [$a['rating'], $a['reviews']],
        });

        return $list;
    }

    /** A provider's lowest option price for a service (0 means visit then quote). */
    public static function lowest(array $provider, string $service): int
    {
        $prices = $provider['prices'][$service] ?? [];

        return $prices ? min($prices) : 0;
    }

    /** "From" price for a service across all providers, for the service cards. */
    public static function fromPrice(string $service): int
    {
        $all = array_filter(array_map(fn ($p) => isset($p['prices'][$service]) ? self::lowest($p, $service) : null, self::providers()), fn ($v) => $v !== null);

        return $all ? min($all) : 0;
    }

    public static function counts(): array
    {
        $counts = [];
        foreach (self::services() as $s) {
            $counts[$s['category']] = ($counts[$s['category']] ?? 0) + 1;
        }

        return $counts;
    }

    /** Price as shown for one option of one provider. */
    public static function priceLabel(array $service, array $provider, ?string $option = null): string
    {
        if ($service['price_type'] === 'visit_quote' || self::lowest($provider, $service['slug']) === 0) {
            return __('market.services.visit_then_quote', ['amount' => '৳'.Display::number(number_format($provider['visit_charge']))]);
        }
        $price = $option !== null ? ($provider['prices'][$service['slug']][$option] ?? null) : self::lowest($provider, $service['slug']);

        return $option !== null ? '৳'.Display::number(number_format((int) $price)) : __('market.ads.price_from', ['amount' => '৳'.Display::number(number_format((int) $price))]);
    }

    /** A sample booking, as the status page would show it after the provider confirmed. */
    public static function sampleBooking(string $number = 'SB-261213-0472', array $input = []): array
    {
        $service = self::find($input['service'] ?? 'ac-basic-service');
        $provider = self::provider($input['provider'] ?? 'cool-care');
        $option = $input['option'] ?? $service['options'][0]['key'];
        $qty = (int) ($input['quantity'] ?? 2);
        $unit = $provider['prices'][$service['slug']][$option] ?? 0;

        return [
            'number' => $number, 'service' => $service, 'provider' => $provider, 'option' => $option, 'quantity' => $qty,
            'unit_price' => $unit, 'estimate' => $unit * $qty, 'visit_charge' => $service['price_type'] === 'visit_quote' ? $provider['visit_charge'] : 0,
            'date' => $input['date'] ?? '2026-12-15', 'slot' => $input['slot'] ?? '11-13',
            'district' => $input['district'] ?? 'dhaka', 'area' => $input['area'] ?? 'মিরপুর ১০',
            'step' => $input['step'] ?? 'confirmed',
        ];
    }

    /** Sample booking numbers look like SB-YYMMDD-NNNN. */
    public static function makeNumber(): string
    {
        return 'SB-'.date('ymd').'-'.str_pad((string) random_int(1, 9999), 4, '0', STR_PAD_LEFT);
    }
}
