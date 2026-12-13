<?php

namespace App\Support\Site;

use App\Support\Settings\ShopRules;
use Illuminate\Support\Arr;

/**
 * Sample shop data for the storefront UI (PG-W30–W36, R2). Nothing here is
 * real: products come from sellers' online listings (M15.11) once Seller
 * Center opens, and the cart and checkout are wired to M17 and M18 then.
 * Prices are in taka with English digits; views show them with Display.
 * Products that need a licence (seed, fertiliser, pesticide, medicine) are
 * left out on purpose (Plan v4, 13 December 2026).
 */
class SampleCatalog
{
    /*
     * Widest sale area per category (M15.13) comes from the admin's shop
     * rules (App\Support\Settings\ShopRules): perishables stay in the
     * seller's own district, vehicles are pickup only. A seller may narrow a
     * listing but not widen it.
     */

    /** Listings the seller narrowed below the category's area. */
    private const NARROWED = ['banana' => 'district', 'guava' => 'division', 'clay-pot' => 'division'];

    /** @return list<array{slug: string, bn: string, en: string, icon: string}> */
    public static function categories(): array
    {
        $rows = [
            ['rice-grain', '🍚', 'চাল ও ডাল', 'Rice and lentils'],
            ['vegetables', '🥬', 'শাকসবজি', 'Vegetables'],
            ['fruits', '🥭', 'ফলমূল', 'Fruits'],
            ['fish-meat', '🐟', 'মাছ ও মাংস', 'Fish and meat'],
            ['dairy-eggs', '🥚', 'দুধ ও ডিম', 'Milk and eggs'],
            ['grocery', '🛒', 'মুদি পণ্য', 'Groceries'],
            ['snacks', '🍬', 'মিষ্টি ও নাস্তা', 'Sweets and snacks'],
            ['household', '🧹', 'ঘরের জিনিস', 'Household'],
            ['farm-tools', '🧺', 'কৃষি সরঞ্জাম', 'Farm tools'],
            ['clothing', '👗', 'কাপড় ও ফ্যাশন', 'Clothing and fashion'],
            ['electronics', '🔌', 'মোবাইল ও ইলেকট্রনিক্স', 'Mobile and electronics'],
            ['books', '📚', 'বই ও স্টেশনারি', 'Books and stationery'],
            ['crafts', '🧶', 'হস্তশিল্প', 'Handicrafts'],
            ['vehicles', '🚚', 'যানবাহন', 'Vehicles'],
        ];

        return array_map(fn (array $r) => ['slug' => $r[0], 'icon' => $r[1], 'bn' => $r[2], 'en' => $r[3], 'scope' => ShopRules::categoryScope($r[0])], $rows);
    }

    /** Sample sellers: slug => names, district (with its division) and the year they joined. */
    public static function sellers(): array
    {
        $rows = [
            ['rahim-traders', '🏪', 'রহিম ট্রেডার্স', 'Rahim Traders', 'naogaon', 2024],
            ['karim-farm', '🌾', 'করিম কৃষি খামার', 'Karim Farm', 'bogura', 2025],
            ['savar-sobji', '🥬', 'সাভার সবজি ঘর', 'Savar Sobji Ghor', 'dhaka', 2025, ['bn' => 'সাভার', 'en' => 'Savar']],
            ['sobuj-dairy', '🐄', 'সবুজ ডেইরি', 'Sobuj Dairy', 'sirajganj', 2024],
            ['amar-bagan', '🥭', 'আমার বাগান', 'Amar Bagan', 'rajshahi', 2025],
            ['padma-fish', '🐟', 'পদ্মা মৎস্য', 'Padma Fish', 'chandpur', 2025],
            ['ma-store', '🛒', 'মা স্টোর', 'Ma Store', 'dhaka', 2023, ['bn' => 'ঢাকা উত্তর সিটি কর্পোরেশন', 'en' => 'Dhaka North City Corporation']],
            ['mishti-mukh', '🍬', 'মিষ্টিমুখ', 'Mishti Mukh', 'tangail', 2024],
            ['krishi-ghor', '🧺', 'কৃষি ঘর', 'Krishi Ghor', 'jashore', 2024],
            ['rupsha-fashion', '👗', 'রূপসা ফ্যাশন', 'Rupsha Fashion', 'khulna', 2025],
            ['tech-point', '📱', 'টেক পয়েন্ট', 'Tech Point', 'dhaka', 2023, ['bn' => 'ঢাকা দক্ষিণ সিটি কর্পোরেশন', 'en' => 'Dhaka South City Corporation']],
            ['alo-library', '📚', 'আলো লাইব্রেরি', 'Alo Library', 'mymensingh', 2024],
            ['nakshi-ghor', '🧶', 'নকশি ঘর', 'Nakshi Ghor', 'kushtia', 2025],
            ['jamuna-motors', '🚚', 'যমুনা মোটরস', 'Jamuna Motors', 'bogura', 2025],
            ['rangpur-rickshaw', '🛺', 'রংপুর রিকশা হাউস', 'Rangpur Rickshaw House', 'rangpur', 2025],
        ];

        $sellers = [];
        foreach ($rows as $r) {
            $district = Locations::district($r[4]);
            $sellers[$r[0]] = [
                'slug' => $r[0], 'icon' => $r[1], 'name' => ['bn' => $r[2], 'en' => $r[3]],
                'district' => $r[4], 'division' => $district['division'],
                'area' => ['bn' => $district['bn'], 'en' => $district['en']], 'since' => $r[5],
                'upazila' => $r[6] ?? null,
            ];
        }

        return $sellers;
    }

    /** @return list<array<string, mixed>> */
    public static function products(): array
    {
        // slug, category, icon, name bn, name en, price, old price, unit bn, unit en, seller, rating, reviews, description bn, description en
        $rows = [
            ['miniket-rice', 'rice-grain', '🍚', 'মিনিকেট চাল', 'Miniket rice', 68, 75, 'কেজি', 'kg', 'rahim-traders', 4.7, 128, 'নতুন মৌসুমের পরিষ্কার মিনিকেট চাল, ৫০ কেজির বস্তাতেও পাওয়া যায়।', 'Clean new-season Miniket rice, also sold in 50 kg sacks.'],
            ['masoor-dal', 'rice-grain', '🫘', 'দেশি মসুর ডাল', 'Local red lentils', 135, null, 'কেজি', 'kg', 'rahim-traders', 4.5, 64, 'দেশি ছোট দানার মসুর ডাল।', 'Small-grain local red lentils.'],
            ['chinigura-rice', 'rice-grain', '🌾', 'চিনিগুঁড়া চাল', 'Chinigura rice', 145, 160, 'কেজি', 'kg', 'rahim-traders', 4.8, 91, 'পোলাও আর বিরিয়ানির জন্য সুগন্ধি চিনিগুঁড়া চাল।', 'Fragrant Chinigura rice for pulao and biryani.'],
            ['potato', 'vegetables', '🥔', 'আলু (ডায়মন্ড)', 'Potatoes (Diamond)', 32, null, 'কেজি', 'kg', 'karim-farm', 4.4, 52, 'হিমাগার থেকে সরাসরি, বস্তা ধরে অর্ডার করা যায়।', 'Straight from cold storage; order by the sack.'],
            ['green-chilli', 'vegetables', '🌶️', 'কাঁচা মরিচ', 'Green chillies', 120, 140, 'কেজি', 'kg', 'karim-farm', 4.6, 37, 'আজ তোলা টাটকা কাঁচা মরিচ।', 'Fresh green chillies picked today.'],
            ['bottle-gourd', 'vegetables', '🥒', 'লাউ', 'Bottle gourd', 70, null, 'টি', 'piece', 'savar-sobji', 4.5, 26, 'সকালে তোলা কচি লাউ।', 'Tender bottle gourd picked this morning.'],
            ['red-spinach', 'vegetables', '🌿', 'লাল শাক', 'Red amaranth', 30, null, 'আঁটি', 'bunch', 'savar-sobji', 4.4, 18, 'টাটকা লাল শাক, ধুয়ে আঁটি বাঁধা।', 'Fresh red amaranth, washed and bunched.'],
            ['tomato', 'vegetables', '🍅', 'দেশি টমেটো', 'Local tomatoes', 60, null, 'কেজি', 'kg', 'karim-farm', 4.3, 29, 'লাল পাকা দেশি টমেটো।', 'Ripe red local tomatoes.'],
            ['mango', 'fruits', '🥭', 'হিমসাগর আম', 'Himsagar mangoes', 120, 150, 'কেজি', 'kg', 'amar-bagan', 4.9, 210, 'রাজশাহীর বাগান থেকে কার্বাইড ছাড়া পাকানো হিমসাগর।', 'Himsagar from Rajshahi orchards, ripened without carbide.'],
            ['banana', 'fruits', '🍌', 'সাগর কলা', 'Sagor bananas', 120, null, 'ডজন', 'dozen', 'amar-bagan', 4.4, 48, 'পাকা সাগর কলা।', 'Ripe Sagor bananas.'],
            ['guava', 'fruits', '🍐', 'থাই পেয়ারা', 'Thai guava', 90, 110, 'কেজি', 'kg', 'amar-bagan', 4.5, 33, 'কচকচে মিষ্টি থাই পেয়ারা।', 'Crunchy sweet Thai guava.'],
            ['hilsa', 'fish-meat', '🐟', 'পদ্মার ইলিশ (১ কেজি সাইজ)', 'Padma hilsa (1 kg size)', 1650, 1800, 'কেজি', 'kg', 'padma-fish', 4.8, 156, 'চাঁদপুর ঘাট থেকে বরফে রাখা টাটকা ইলিশ।', 'Fresh hilsa from Chandpur, kept on ice.'],
            ['rui-fish', 'fish-meat', '🐠', 'রুই মাছ', 'Rui fish', 380, null, 'কেজি', 'kg', 'padma-fish', 4.4, 41, '২-৩ কেজি সাইজের রুই, কেটে দেওয়া যায়।', 'Rui of 2 to 3 kg; can be cut for you.'],
            ['deshi-chicken', 'fish-meat', '🐔', 'দেশি মুরগি', 'Deshi chicken', 650, 700, 'কেজি', 'kg', 'karim-farm', 4.6, 58, 'গ্রামের খোলা জায়গায় পালা দেশি মুরগি।', 'Free-range village chicken.'],
            ['cow-milk', 'dairy-eggs', '🥛', 'গরুর খাঁটি দুধ', 'Fresh cow milk', 90, null, 'লিটার', 'litre', 'sobuj-dairy', 4.7, 87, 'সকালের দোয়ানো দুধ, পানি মেশানো নয়।', 'Morning milk with no water added.'],
            ['farm-eggs', 'dairy-eggs', '🥚', 'ফার্মের ডিম (লাল)', 'Farm eggs (brown)', 145, 155, 'ডজন', 'dozen', 'sobuj-dairy', 4.5, 112, 'বড় আকারের লাল ডিম।', 'Large brown eggs.'],
            ['ghee', 'dairy-eggs', '🧈', 'খাঁটি গাওয়া ঘি', 'Pure cow ghee', 1400, 1550, 'কেজি', 'kg', 'sobuj-dairy', 4.8, 74, 'নিজেদের খামারের দুধ থেকে বানানো ঘি।', 'Ghee made from our own farm milk.'],
            ['soybean-oil', 'grocery', '🫗', 'সয়াবিন তেল (৫ লিটার)', 'Soybean oil (5 litre)', 850, 880, 'বোতল', 'bottle', 'ma-store', 4.5, 66, 'বোতলজাত সয়াবিন তেল।', 'Bottled soybean oil.'],
            ['sugar', 'grocery', '🧂', 'চিনি', 'Sugar', 125, null, 'কেজি', 'kg', 'ma-store', 4.3, 45, 'সাদা দানাদার চিনি।', 'White granulated sugar.'],
            ['mustard-oil', 'grocery', '🫙', 'ঘানি ভাঙা সরিষার তেল', 'Cold-pressed mustard oil', 320, 350, 'লিটার', 'litre', 'ma-store', 4.7, 83, 'কাঠের ঘানিতে ভাঙা খাঁটি সরিষার তেল।', 'Pure mustard oil pressed in a wooden mill.'],
            ['roshogolla', 'snacks', '🍡', 'টাঙ্গাইলের চমচম', 'Tangail chomchom', 450, null, 'কেজি', 'kg', 'mishti-mukh', 4.9, 132, 'পোড়াবাড়ির ঐতিহ্যের চমচম।', 'Chomchom in the Porabari tradition.'],
            ['chanachur', 'snacks', '🥜', 'ঝাল চানাচুর', 'Spicy chanachur', 220, 240, 'কেজি', 'kg', 'mishti-mukh', 4.4, 39, 'বাড়িতে ভাজা ঝাল চানাচুর।', 'Home-fried spicy chanachur.'],
            ['broom', 'household', '🧹', 'নারকেল শলার ঝাড়ু', 'Coconut-leaf broom', 120, null, 'টি', 'piece', 'nakshi-ghor', 4.2, 18, 'শক্ত নারকেল শলার ঝাড়ু।', 'Sturdy coconut-leaf broom.'],
            ['clay-pot', 'household', '🏺', 'মাটির হাঁড়ি সেট', 'Clay pot set', 650, 750, 'সেট', 'set', 'nakshi-ghor', 4.6, 27, 'রান্নার জন্য তিনটা পোড়ামাটির হাঁড়ি।', 'Three terracotta cooking pots.'],
            ['spray-machine', 'farm-tools', '🧴', 'হাতে চালানো স্প্রে মেশিন (১৬ লিটার)', 'Hand sprayer (16 litre)', 1850, 2100, 'টি', 'piece', 'krishi-ghor', 4.5, 44, 'কাঁধে নেওয়ার স্প্রে মেশিন, ৬ মাসের ওয়ারেন্টি।', 'Shoulder sprayer with a 6-month warranty.'],
            ['sickle', 'farm-tools', '🔪', 'কাস্তে', 'Sickle', 180, null, 'টি', 'piece', 'krishi-ghor', 4.3, 22, 'হাতে বানানো লোহার কাস্তে।', 'Hand-made iron sickle.'],
            ['spade', 'farm-tools', '⛏️', 'কোদাল', 'Spade', 450, 500, 'টি', 'piece', 'krishi-ghor', 4.4, 19, 'কাঠের হাতলসহ শক্ত লোহার কোদাল।', 'Strong iron spade with a wooden handle.'],
            ['cotton-saree', 'clothing', '🥻', 'সুতি তাঁতের শাড়ি', 'Cotton handloom saree', 1450, 1700, 'টি', 'piece', 'rupsha-fashion', 4.7, 61, 'আরামদায়ক সুতি তাঁতের শাড়ি, ব্লাউজ পিস সহ।', 'Comfortable cotton handloom saree with blouse piece.'],
            ['panjabi', 'clothing', '👘', 'সুতি পাঞ্জাবি', 'Cotton panjabi', 1250, null, 'টি', 'piece', 'rupsha-fashion', 4.5, 38, 'নরম সুতি কাপড়ের পাঞ্জাবি, সব সাইজ।', 'Soft cotton panjabi in all sizes.'],
            ['lungi', 'clothing', '🧣', 'চেক লুঙ্গি', 'Check lungi', 450, 520, 'টি', 'piece', 'rupsha-fashion', 4.4, 49, 'পাবনার তাঁতের চেক লুঙ্গি।', 'Check lungi from Pabna looms.'],
            ['power-bank', 'electronics', '🔋', 'পাওয়ার ব্যাংক (১০০০০ mAh)', 'Power bank (10000 mAh)', 1350, 1600, 'টি', 'piece', 'tech-point', 4.5, 97, 'দ্রুত চার্জ, ৬ মাসের ওয়ারেন্টি।', 'Fast charging with a 6-month warranty.'],
            ['earphone', 'electronics', '🎧', 'তারের ইয়ারফোন', 'Wired earphones', 350, null, 'টি', 'piece', 'tech-point', 4.2, 54, 'মাইকসহ পরিষ্কার শব্দের ইয়ারফোন।', 'Clear-sound earphones with a mic.'],
            ['led-bulb', 'electronics', '💡', 'LED বাল্ব (১২ ওয়াট)', 'LED bulb (12 watt)', 180, 220, 'টি', 'piece', 'tech-point', 4.6, 143, 'বিদ্যুৎ বাঁচানো উজ্জ্বল LED বাল্ব।', 'Bright, power-saving LED bulb.'],
            ['khata', 'books', '📒', 'হিসাবের খাতা (২০০ পাতা)', 'Account book (200 pages)', 120, null, 'টি', 'piece', 'alo-library', 4.4, 36, 'বাঁধাই করা হিসাবের খাতা।', 'Bound account ledger.'],
            ['pen-pack', 'books', '🖊️', 'বল পেন (১০টার প্যাক)', 'Ball pens (pack of 10)', 100, 120, 'প্যাক', 'pack', 'alo-library', 4.3, 58, 'নীল কালির মসৃণ বল পেন।', 'Smooth blue ball pens.'],
            ['nakshi-kantha', 'crafts', '🧵', 'নকশিকাঁথা', 'Nakshi kantha', 3200, 3800, 'টি', 'piece', 'nakshi-ghor', 4.9, 42, 'হাতে সেলাই করা ঐতিহ্যবাহী নকশিকাঁথা।', 'Traditional hand-stitched nakshi kantha.'],
            ['jute-bag', 'crafts', '👜', 'পাটের ব্যাগ', 'Jute bag', 350, null, 'টি', 'piece', 'nakshi-ghor', 4.5, 67, 'মজবুত পাটের বাজারের ব্যাগ।', 'Strong jute shopping bag.'],
        ];

        $sellers = self::sellers();
        $categories = array_column(self::categories(), 'scope', 'slug');

        $products = array_map(fn (array $r) => [
            'slug' => $r[0], 'category' => $r[1], 'icon' => $r[2], 'kind' => 'item',
            'scope' => self::narrowest($categories[$r[1]], ShopRules::get('seller_may_narrow') ? (self::NARROWED[$r[0]] ?? 'country') : 'country'),
            'name' => ['bn' => $r[3], 'en' => $r[4]],
            'price' => $r[5],
            'old_price' => $r[6],
            'unit' => ['bn' => $r[7], 'en' => $r[8]],
            'seller_slug' => $r[9],
            'seller' => $sellers[$r[9]]['name'],
            'district' => $sellers[$r[9]]['district'],
            'area' => $sellers[$r[9]]['area'],
            'rating' => $r[10],
            'reviews' => $r[11],
            'description' => ['bn' => $r[12], 'en' => $r[13]],
        ], $rows);

        return [...$products, ...self::vehicles($sellers)];
    }

    /**
     * Sample vehicle listings (M15.14): any business may sell one, such as a
     * rice trader's own used pickup. No bag: the buyer calls, sends a
     * message or books a viewing, and the parties do the BRTA transfer.
     * The registration number shows its first part only.
     */
    private static function vehicles(array $sellers): array
    {
        // slug, icon, name bn, name en, price, negotiable, seller, year, km, fuel bn, fuel en, condition bn, condition en, registration, description bn, description en
        $rows = [
            ['pickup-1-ton', '🛻', 'পিকআপ ভ্যান (১ টন)', 'Pickup van (1 ton)', 1150000, true, 'rahim-traders', 2019, 84000, 'ডিজেল', 'Diesel', 'ব্যবহৃত, ভালো', 'Used, good', 'নওগাঁ-ন', 'দোকানের মাল আনা-নেওয়ায় চালানো পিকআপ। কাগজ হালনাগাদ, টায়ার নতুন।', 'Pickup used for the shop\'s deliveries. Papers up to date, new tyres.'],
            ['truck-5-ton', '🚚', 'ট্রাক (৫ টন)', 'Truck (5 ton)', 2850000, true, 'jamuna-motors', 2017, 162000, 'ডিজেল', 'Diesel', 'ব্যবহৃত, চলতি', 'Used, running', 'বগুড়া-ট', 'মাল পরিবহনের ট্রাক, নিয়মিত সার্ভিসিং করা।', 'Goods truck, serviced regularly.'],
            ['private-car', '🚗', 'প্রাইভেট কার (১৫০০ সিসি)', 'Private car (1500 cc)', 1650000, true, 'jamuna-motors', 2016, 98000, 'অকটেন ও সিএনজি', 'Petrol and CNG', 'ব্যবহৃত, ভালো', 'Used, good', 'বগুড়া-গ', 'এক মালিকের গাড়ি, এসি ভালো চলে।', 'One-owner car; air conditioning works well.'],
            ['cng-auto', '🛺', 'সিএনজি অটোরিকশা', 'CNG auto-rickshaw', 480000, true, 'rangpur-rickshaw', 2021, 55000, 'সিএনজি', 'CNG', 'ব্যবহৃত, ভালো', 'Used, good', 'রংপুর-থ', 'রুট পারমিটসহ সিএনজি অটোরিকশা।', 'CNG auto-rickshaw with its route permit.'],
            ['easybike', '🛺', 'ব্যাটারিচালিত অটোরিকশা (ইজিবাইক)', 'Battery auto-rickshaw (easybike)', 185000, false, 'rangpur-rickshaw', 2025, 0, 'ব্যাটারি', 'Battery', 'নতুন', 'New', null, 'নতুন ইজিবাইক, ৫টা ব্যাটারি আর চার্জারসহ।', 'New easybike with 5 batteries and a charger.'],
            ['paddle-rickshaw', '🚲', 'প্যাডেল রিকশা', 'Pedal rickshaw', 38000, false, 'rangpur-rickshaw', 2025, 0, 'নেই (প্যাডেল)', 'None (pedal)', 'নতুন', 'New', null, 'শক্ত লোহার বডি আর রঙিন হুড, হাতে বানানো রিকশা।', 'Hand-built rickshaw with a strong iron body and a painted hood.'],
        ];

        return array_map(fn (array $r) => [
            'slug' => $r[0], 'category' => 'vehicles', 'icon' => $r[1], 'kind' => 'vehicle', 'scope' => 'pickup',
            'name' => ['bn' => $r[2], 'en' => $r[3]],
            'price' => $r[4], 'old_price' => null, 'negotiable' => $r[5],
            'unit' => ['bn' => 'টি', 'en' => 'piece'],
            'seller_slug' => $r[6], 'seller' => $sellers[$r[6]]['name'],
            'district' => $sellers[$r[6]]['district'], 'area' => $sellers[$r[6]]['area'],
            'rating' => null, 'reviews' => 0,
            'vehicle' => [
                'year' => $r[7], 'km' => $r[8],
                'fuel' => ['bn' => $r[9], 'en' => $r[10]],
                'condition' => ['bn' => $r[11], 'en' => $r[12]],
                'registration' => $r[13],
            ],
            'description' => ['bn' => $r[14], 'en' => $r[15]],
        ], $rows);
    }

    /** The narrower of two sale areas. */
    public static function narrowest(string $a, string $b): string
    {
        return array_search($a, Locations::SCOPES, true) <= array_search($b, Locations::SCOPES, true) ? $a : $b;
    }

    /** Whether a listing can be delivered to the buyer's district; true while the district is not known. */
    public static function canReach(array $product, ?string $buyerDistrict): bool
    {
        if ($product['kind'] === 'vehicle') {
            return true;
        }

        return $buyerDistrict === null || Locations::reaches($product['scope'], $product['district'], $buyerDistrict);
    }

    /** Whether the listing goes in the bag (vehicles do not). */
    public static function inBag(array $product): bool
    {
        return $product['kind'] === 'item';
    }

    /** Sort keys for the product list. */
    public const SORTS = ['popular', 'price_low', 'price_high', 'rating'];

    /**
     * Products in a category, matching the search words (Bangla or English
     * name), within a price range and from the given districts, sorted.
     */
    public static function search(?string $category = null, ?string $query = null, array $filters = []): array
    {
        $query = trim((string) $query);
        $min = $filters['min'] ?? null;
        $max = $filters['max'] ?? null;
        $areas = $filters['areas'] ?? [];
        $sellerSlug = $filters['seller'] ?? null;
        $reach = $filters['reach'] ?? null;

        $products = array_values(array_filter(self::products(), function (array $p) use ($category, $query, $min, $max, $areas, $sellerSlug, $reach) {
            if ($reach !== null && ! self::canReach($p, $reach)) {
                return false;
            }
            if ($category && $p['category'] !== $category) {
                return false;
            }
            if ($sellerSlug && $p['seller_slug'] !== $sellerSlug) {
                return false;
            }
            if ($min !== null && $p['price'] < $min) {
                return false;
            }
            if ($max !== null && $p['price'] > $max) {
                return false;
            }
            if ($areas !== [] && ! in_array($p['area']['en'], $areas, true)) {
                return false;
            }
            if ($query !== '') {
                return str_contains(mb_strtolower($p['name']['bn'].' '.$p['name']['en']), mb_strtolower($query));
            }

            return true;
        }));

        $sort = $filters['sort'] ?? 'popular';
        usort($products, match ($sort) {
            'price_low' => fn ($a, $b) => $a['price'] <=> $b['price'],
            'price_high' => fn ($a, $b) => $b['price'] <=> $a['price'],
            'rating' => fn ($a, $b) => ($b['rating'] ?? 0) <=> ($a['rating'] ?? 0),
            default => fn ($a, $b) => $b['reviews'] <=> $a['reviews'],
        });

        return $products;
    }

    /** The districts that sellers are in, for the area filter. */
    public static function areas(): array
    {
        $areas = [];
        foreach (self::sellers() as $seller) {
            $areas[$seller['area']['en']] = $seller['area'];
        }
        ksort($areas);

        return $areas;
    }

    public static function find(string $slug): ?array
    {
        return Arr::first(self::products(), fn (array $p) => $p['slug'] === $slug);
    }

    public static function category(?string $slug): ?array
    {
        return Arr::first(self::categories(), fn (array $c) => $c['slug'] === $slug);
    }

    public static function seller(string $slug): ?array
    {
        return self::sellers()[$slug] ?? null;
    }

    /** Number of products in each category. */
    public static function categoryCounts(): array
    {
        $counts = array_fill_keys(array_column(self::categories(), 'slug'), 0);
        foreach (self::products() as $p) {
            $counts[$p['category']]++;
        }

        return $counts;
    }

    /** Percent off when the product has an old price. */
    public static function discount(array $product): ?int
    {
        return $product['old_price'] ? (int) round(($product['old_price'] - $product['price']) * 100 / $product['old_price']) : null;
    }

    /**
     * The bag from slug => quantity, split into one sub-order per seller
     * (M19.08). Each sub-order's charge follows the admin's shop rules
     * (M19.09): the tier from the seller to the buyer (same upazila when that
     * rate is on, own district, same division, rest of the country), once per
     * sub-order or once per product line, and free when the sub-order reaches
     * the free-delivery amount. Lines that cannot reach the buyer's district
     * are marked and left out of the money; without a district the charge is
     * left open. Unknown products and vehicles are dropped.
     */
    public static function cart(array $items, ?string $buyerDistrict = null, ?string $buyerUpazila = null): array
    {
        $buyerDistrict = Locations::district($buyerDistrict) ? $buyerDistrict : null;
        $groups = [];
        $lines = [];
        foreach ($items as $slug => $qty) {
            $product = self::find((string) $slug);
            if ($product === null || ! self::inBag($product) || $qty < 1) {
                continue;
            }
            $line = ['product' => $product, 'qty' => (int) $qty, 'total' => $product['price'] * $qty, 'reaches' => self::canReach($product, $buyerDistrict)];
            $lines[] = $line;
            $groups[$product['seller_slug']]['lines'][] = $line;
        }

        $freeFrom = ShopRules::freeFrom();
        $perItem = ShopRules::get('basis') === 'item';
        $subtotal = 0;
        $delivery = 0;
        $blocked = 0;
        foreach ($groups as $sellerSlug => &$group) {
            $seller = self::seller($sellerSlug);
            $group['seller'] = $seller;
            $reaching = array_filter($group['lines'], fn (array $l) => $l['reaches']);
            $group['subtotal'] = array_sum(array_column($reaching, 'total'));
            $group['tier'] = $buyerDistrict ? Locations::tier($seller['district'], $buyerDistrict, $seller['upazila'], $buyerUpazila) : null;
            $group['free'] = false;
            $group['delivery'] = null;
            if ($group['tier'] && $reaching !== []) {
                $group['free'] = $freeFrom !== null && $group['subtotal'] >= $freeFrom;
                $group['delivery'] = $group['free'] ? 0 : ShopRules::charge($group['tier']) * ($perItem ? count($reaching) : 1);
            }
            $subtotal += $group['subtotal'];
            $delivery += (int) $group['delivery'];
            $blocked += count(array_filter($group['lines'], fn (array $l) => ! $l['reaches']));
        }
        unset($group);

        return [
            'lines' => $lines, 'groups' => $groups, 'district' => $buyerDistrict,
            'count' => array_sum(array_column(array_filter($lines, fn (array $l) => $l['reaches']), 'qty')), 'subtotal' => $subtotal,
            'delivery' => $buyerDistrict && $lines !== [] ? $delivery : null,
            'blocked' => $blocked,
            'total' => $subtotal + $delivery,
        ];
    }

    /** Sale-area badge text, such as "শুধু বগুড়া জেলায়" (M15.13). */
    public static function scopeLabel(array $product): string
    {
        $district = Locations::district($product['district']);

        return __('site.shop.scope_badges.'.$product['scope'], [
            'district' => self::t($district),
            'division' => self::t(Locations::divisions()[$district['division']]),
        ]);
    }

    /** Vehicle registration with only its first part shown, such as "নওগাঁ-ন-** ****". */
    public static function maskedRegistration(array $product): ?string
    {
        $prefix = $product['vehicle']['registration'] ?? null;

        return $prefix === null ? null : __('site.shop.registration_masked', ['prefix' => $prefix]);
    }

    /** Taka with Bangladeshi grouping: 1150000 becomes "11,50,000". */
    public static function lakhs(int $amount): string
    {
        $digits = (string) $amount;
        if (strlen($digits) <= 3) {
            return $digits;
        }

        return preg_replace('/\B(?=(\d{2})+(?!\d))/', ',', substr($digits, 0, -3)).','.substr($digits, -3);
    }

    /** A bilingual value in the page language. */
    public static function t(array $value): string
    {
        return $value[app()->getLocale()] ?? $value['bn'];
    }
}
