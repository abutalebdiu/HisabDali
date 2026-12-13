<?php

namespace App\Support\Site;

/**
 * Sample personal ads (M80) for the MS1a screens. Nothing here is real and
 * nothing is saved: posting an ad checks the form and shows "under review".
 * Ads go live in R2 (MS9) with M80.01–M80.11.
 *
 * Owner's decisions (13 December 2026): anyone with an account can post, no
 * business needed; a business may post items it does not stock; number and
 * chat both; every ad is reviewed before it goes live; 60-day life; all ad
 * fees start off and the admin sets them.
 */
class SampleAds
{
    /** Ad life in days (M80.10, admin setting). */
    public const LIFE_DAYS = 60;

    /** Condition options (M80.01). Which ones a category shows is set by the admin. */
    public const CONDITIONS = ['new', 'like_new', 'good', 'fair', 'reconditioned'];

    /** Categories that ask for the condition. */
    private const NO_CONDITION = ['property', 'animals', 'ac', 'appliance', 'mobile-computer', 'electric', 'plumbing', 'shifting', 'tuition'];

    /** Price types: a fixed price, per month (rent), "from" (service ads). */
    public const PRICE_TYPES = ['total', 'per_month', 'from'];

    public static function conditionsFor(string $category): array
    {
        return in_array($category, self::NO_CONDITION, true) ? [] : self::CONDITIONS;
    }

    /** @return array<string, array> slug => ad */
    public static function ads(): array
    {
        // slug, category, icon, title bn, title en, price, price type, negotiable, condition, district, area bn, area en,
        // days ago, poster bn, poster en, poster kind (person/business), verified, member since, photos, top, urgent,
        // details [[bn label, en label, bn value, en value]], description bn, description en
        $rows = [
            ['samsung-a54-used', 'electronics', '📱', 'Samsung Galaxy A54 (৮/২৫৬)', 'Samsung Galaxy A54 (8/256)', 31500, 'total', true, 'like_new', 'dhaka', 'মিরপুর', 'Mirpur', 0,
                'সাকিব হাসান', 'Sakib Hasan', 'person', true, 2025, 5, true, false,
                [['ব্র্যান্ড', 'Brand', 'Samsung', 'Samsung'], ['মডেল', 'Model', 'Galaxy A54', 'Galaxy A54'], ['RAM / স্টোরেজ', 'RAM / storage', '৮ জিবি / ২৫৬ জিবি', '8 GB / 256 GB'], ['ওয়ারেন্টি', 'Warranty', '৩ মাস বাকি', '3 months left'], ['বক্স ও চার্জার', 'Box and charger', 'আছে', 'Yes']],
                '৮ মাস ব্যবহার করা, কোনো দাগ নেই। বক্স, চার্জার আর রসিদ সাথে দেব। সামনাসামনি দেখে নেবেন।', 'Used for 8 months, no scratches. Box, charger and receipt included. See it in person.'],
            ['walton-fridge', 'household', '🧊', 'Walton ফ্রিজ ২৫২ লিটার', 'Walton fridge 252 litre', 18000, 'total', true, 'good', 'gazipur', 'টঙ্গী', 'Tongi', 1,
                'নাসরিন আক্তার', 'Nasrin Akter', 'person', false, 2026, 3, false, true,
                [['ব্র্যান্ড', 'Brand', 'Walton', 'Walton'], ['ধারণক্ষমতা', 'Capacity', '২৫২ লিটার', '252 litre'], ['কতদিন ব্যবহার', 'Used for', '২ বছর', '2 years']],
                'বাসা বদলের কারণে বিক্রি। ঠান্ডা ঠিক আছে, কোনো সমস্যা নেই।', 'Selling because we are moving. Cools well, no problems.'],
            ['honda-livo-2023', 'vehicles', '🏍️', 'Honda Livo ১১০ (২০২৩)', 'Honda Livo 110 (2023)', 128000, 'total', true, 'good', 'chattogram', 'হালিশহর', 'Halishahar', 2,
                'রুবেল দাশ', 'Rubel Das', 'person', true, 2024, 6, false, false,
                [['সাল', 'Year', '২০২৩', '2023'], ['চলেছে', 'Run', '১২,৪০০ কিমি', '12,400 km'], ['সিসি', 'Engine', '১১০ সিসি', '110 cc'], ['কাগজ', 'Papers', 'রেজিস্ট্রেশন, ট্যাক্স টোকেন হালনাগাদ', 'Registration and tax token up to date'], ['নম্বর', 'Number', 'চট্ট মেট্রো ল-১১-XXXX', 'Chatto Metro La-11-XXXX']],
                'প্রথম মালিক, কোনো দুর্ঘটনা হয়নি। নিয়মিত সার্ভিস করা।', 'First owner, never in an accident. Serviced regularly.'],
            ['toyota-axio-2016', 'vehicles', '🚗', 'Toyota Axio (২০১৬, হাইব্রিড)', 'Toyota Axio (2016, hybrid)', 1850000, 'total', true, 'reconditioned', 'dhaka', 'উত্তরা', 'Uttara', 4,
                'মাহমুদ রহমান', 'Mahmud Rahman', 'person', true, 2023, 8, true, false,
                [['সাল', 'Year', '২০১৬ (রেজি. ২০১৯)', '2016 (reg. 2019)'], ['চলেছে', 'Run', '৬৮,০০০ কিমি', '68,000 km'], ['জ্বালানি', 'Fuel', 'হাইব্রিড, অকটেন', 'Hybrid, octane'], ['গিয়ার', 'Gear', 'অটো', 'Automatic'], ['নম্বর', 'Number', 'ঢাকা মেট্রো গ-৩৪-XXXX', 'Dhaka Metro Ga-34-XXXX']],
                'সব কাগজ হালনাগাদ। শুধু ব্যক্তিগত ব্যবহারে চালানো।', 'All papers up to date. Driven for personal use only.'],
            ['flat-rent-mirpur', 'property', '🏢', '২ বেডরুমের ফ্ল্যাট ভাড়া, মিরপুর ১০', '2-bedroom flat for rent, Mirpur 10', 18000, 'per_month', false, null, 'dhaka', 'মিরপুর ১০', 'Mirpur 10', 0,
                'জাহানারা বেগম', 'Jahanara Begum', 'person', false, 2026, 6, false, false,
                [['কে দিচ্ছেন', 'Posted by', 'মালিক', 'Owner'], ['রুম / বাথ', 'Beds / baths', '২ / ২', '2 / 2'], ['মাপ', 'Size', '৯৫০ বর্গফুট', '950 sq ft'], ['তলা', 'Floor', '৫ম (লিফট আছে)', '5th (lift)'], ['কবে থেকে', 'From', 'জানুয়ারি ২০২৭', 'January 2027'], ['কার জন্য', 'For', 'পরিবার', 'Family'], ['অগ্রিম', 'Advance', '২ মাস', '2 months']],
                'গ্যাস, পানি আর সার্ভিস চার্জ আলাদা। মেট্রো স্টেশন ৫ মিনিট হাঁটা।', 'Gas, water and service charge are extra. Metro station 5 minutes on foot.'],
            ['land-savar-5-katha', 'property', '🌳', '৫ কাঠা জমি বিক্রি, সাভার', '5 katha land for sale, Savar', 4500000, 'total', true, null, 'dhaka', 'সাভার', 'Savar', 6,
                'আব্দুল করিম', 'Abdul Karim', 'person', false, 2025, 4, false, false,
                [['কে দিচ্ছেন', 'Posted by', 'মালিক', 'Owner'], ['মাপ', 'Size', '৫ কাঠা', '5 katha'], ['রাস্তা', 'Road', '২০ ফুট পাকা রাস্তা', '20 ft paved road']],
                'নামজারি হয়েছে। কাগজপত্র ক্রেতা নিজে যাচাই করবেন।', 'Mutation done. Buyers check the papers themselves.'],
            ['cow-sahiwal', 'animals', '🐄', 'শাহিওয়াল গাভী (দুধ দেয়)', 'Sahiwal cow (in milk)', 145000, 'total', true, null, 'sirajganj', 'শাহজাদপুর', 'Shahjadpur', 3,
                'হাবিবুর রহমান', 'Habibur Rahman', 'person', false, 2026, 4, false, false,
                [['জাত', 'Breed', 'শাহিওয়াল ক্রস', 'Sahiwal cross'], ['বয়স', 'Age', '৪ বছর', '4 years'], ['দুধ', 'Milk', 'দিনে ১২ লিটার', '12 litres a day']],
                'সুস্থ গাভী, টিকা দেওয়া। খামারে এসে দেখে নেবেন।', 'Healthy cow, vaccinated. Come to the farm to see her.'],
            ['office-table-used', 'household', '🪑', 'অফিসের টেবিল ও চেয়ার (৪ সেট)', 'Office tables and chairs (4 sets)', 22000, 'total', true, 'good', 'dhaka', 'মতিঝিল', 'Motijheel', 5,
                'রহিম ট্রেডার্স', 'Rahim Traders', 'business', true, 2024, 4, false, false,
                [['উপকরণ', 'Material', 'বোর্ড ও স্টিল', 'Board and steel'], ['সংখ্যা', 'Quantity', '৪ সেট', '4 sets']],
                'অফিস বদলের কারণে পুরোনো আসবাব বিক্রি।', 'Selling old furniture because the office is moving.'],
            ['hp-laptop', 'electronics', '💻', 'HP ProBook ল্যাপটপ (i5, ১১তম)', 'HP ProBook laptop (i5, 11th gen)', 42000, 'total', true, 'good', 'rajshahi', 'বোয়ালিয়া', 'Boalia', 2,
                'তানভীর আহমেদ', 'Tanvir Ahmed', 'person', false, 2025, 4, false, false,
                [['প্রসেসর', 'Processor', 'Core i5 ১১তম', 'Core i5 11th gen'], ['RAM / SSD', 'RAM / SSD', '১৬ জিবি / ৫১২ জিবি', '16 GB / 512 GB'], ['ব্যাটারি', 'Battery', '৩ ঘণ্টা চলে', 'Lasts 3 hours']],
                'অফিসে ব্যবহার করা, ভালো অবস্থায়।', 'Used at work, in good condition.'],
            ['power-tiller', 'farm-tools', '🚜', 'পাওয়ার টিলার (ব্যবহৃত)', 'Power tiller (used)', 95000, 'total', true, 'fair', 'bogura', 'শেরপুর', 'Sherpur', 7,
                'মোস্তফা কামাল', 'Mostafa Kamal', 'person', false, 2026, 3, false, false,
                [['ক্ষমতা', 'Power', '১২ হর্সপাওয়ার', '12 HP'], ['কতদিন ব্যবহার', 'Used for', '৩ মৌসুম', '3 seasons']],
                'চালু অবস্থায় আছে, ইঞ্জিন ভালো।', 'Runs fine, engine in good shape.'],
            ['electrician-uttara', 'electric', '💡', 'ইলেকট্রিকের কাজ, বাসা ও অফিস (উত্তরা)', 'Electrical work for homes and offices (Uttara)', 500, 'from', false, null, 'dhaka', 'উত্তরা', 'Uttara', 1,
                'জসিম উদ্দিন', 'Jashim Uddin', 'person', true, 2025, 2, false, false,
                [['এলাকা', 'Areas', 'উত্তরা, তুরাগ, দক্ষিণখান', 'Uttara, Turag, Dakshinkhan'], ['অভিজ্ঞতা', 'Experience', '১০ বছর', '10 years'], ['কখন', 'When', 'প্রতিদিন সকাল ৯টা থেকে রাত ৯টা', 'Every day, 9 am to 9 pm']],
                'ওয়্যারিং, ফ্যান, লাইট, সুইচ, IPS লাগানো। শুধু যোগাযোগের বিজ্ঞাপন; বুক করতে চাইলে "সেবা" অংশ দেখুন।', 'Wiring, fans, lights, switches, IPS fitting. Contact-only ad; to book, see the Services section.'],
            ['math-tutor-sylhet', 'tuition', '🎓', 'এসএসসি গণিত ও বিজ্ঞান পড়াই (সিলেট)', 'SSC maths and science tutor (Sylhet)', 4000, 'per_month', true, null, 'sylhet', 'জিন্দাবাজার', 'Zindabazar', 3,
                'ফারহানা ইসলাম', 'Farhana Islam', 'person', false, 2026, 1, false, false,
                [['শ্রেণি', 'Classes', '৮ম থেকে ১০ম', 'Class 8 to 10'], ['কতদিন', 'Days', 'সপ্তাহে ৪ দিন', '4 days a week']],
                'শাবিপ্রবির ছাত্রী, ৩ বছরের অভিজ্ঞতা।', 'University student with 3 years of experience.'],
        ];

        $ads = [];
        foreach ($rows as $r) {
            $district = Locations::district($r[9]);
            $ads[$r[0]] = [
                'slug' => $r[0], 'category' => $r[1], 'icon' => $r[2], 'title' => ['bn' => $r[3], 'en' => $r[4]],
                'price' => $r[5], 'price_type' => $r[6], 'negotiable' => $r[7], 'condition' => $r[8],
                'district' => $r[9], 'district_name' => ['bn' => $district['bn'], 'en' => $district['en']],
                'area' => ['bn' => $r[10], 'en' => $r[11]], 'days' => $r[12],
                'poster' => ['bn' => $r[13], 'en' => $r[14]], 'poster_kind' => $r[15], 'verified' => $r[16], 'since' => $r[17],
                'photos' => $r[18], 'top' => $r[19], 'urgent' => $r[20],
                'details' => array_map(fn ($d) => ['label' => ['bn' => $d[0], 'en' => $d[1]], 'value' => ['bn' => $d[2], 'en' => $d[3]]], $r[21]),
                'description' => ['bn' => $r[22], 'en' => $r[23]],
            ];
        }

        return $ads;
    }

    public static function find(string $slug): ?array
    {
        return self::ads()[$slug] ?? null;
    }

    /** Ads in a category, matching words, district; TOP ads first, then newest (M80.04, M80.11). */
    public static function search(?string $category = null, ?string $query = null, array $filters = []): array
    {
        $query = mb_strtolower(trim((string) $query));
        $district = $filters['district'] ?? null;
        $condition = $filters['condition'] ?? null;
        $min = $filters['min'] ?? null;
        $max = $filters['max'] ?? null;

        $ads = array_values(array_filter(self::ads(), function (array $a) use ($category, $query, $district, $condition, $min, $max) {
            if ($category && $a['category'] !== $category) {
                return false;
            }
            if ($district && $a['district'] !== $district) {
                return false;
            }
            if ($condition && $a['condition'] !== $condition) {
                return false;
            }
            if ($min !== null && $a['price'] < $min) {
                return false;
            }
            if ($max !== null && $a['price'] > $max) {
                return false;
            }

            if ($query === '') {
                return true;
            }
            // Words match the title or the category name, so "মোবাইল" finds every phone ad.
            $cat = MarketCategories::find($a['category']);

            return str_contains(mb_strtolower($a['title']['bn'].' '.$a['title']['en'].' '.($cat['bn'] ?? '').' '.($cat['en'] ?? '')), $query);
        }));

        $sort = $filters['sort'] ?? 'new';
        usort($ads, match ($sort) {
            'price_low' => fn ($a, $b) => $a['price'] <=> $b['price'],
            'price_high' => fn ($a, $b) => $b['price'] <=> $a['price'],
            default => fn ($a, $b) => [$b['top'], $a['days']] <=> [$a['top'], $b['days']],
        });

        return $ads;
    }

    public static function counts(): array
    {
        $counts = [];
        foreach (self::ads() as $a) {
            $counts[$a['category']] = ($counts[$a['category']] ?? 0) + 1;
        }

        return $counts;
    }

    /** The signed-in person's own ads, with their state (M80.09). */
    public static function mine(): array
    {
        $states = [
            'samsung-a54-used' => ['live', 214, 9, 58],
            'walton-fridge' => ['review', 0, 0, 60],
            'hp-laptop' => ['sold', 96, 4, 0],
            'office-table-used' => ['expired', 41, 1, 0],
        ];
        $out = [];
        foreach ($states as $slug => [$state, $views, $chats, $left]) {
            $out[] = self::find($slug) + ['state' => $state, 'views' => $views, 'chats' => $chats, 'days_left' => $left];
        }

        return $out;
    }

    /** Price as shown: Bangladeshi grouping, "/month" or "from" by type. */
    public static function priceLabel(array $ad): string
    {
        $amount = '৳'.\App\Support\Display::number(SampleCatalog::lakhs($ad['price']));

        return match ($ad['price_type']) {
            'per_month' => __('market.ads.per_month', ['amount' => $amount]),
            'from' => __('market.ads.price_from', ['amount' => $amount]),
            default => $amount,
        };
    }

    public static function age(int $days): string
    {
        return $days === 0 ? __('market.ads.today') : __('market.ads.days_ago', ['days' => \App\Support\Display::number($days)]);
    }
}
