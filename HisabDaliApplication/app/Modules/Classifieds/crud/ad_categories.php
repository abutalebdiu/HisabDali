<?php

// M80.01 Categories of personal ads (Plan 07 §4), two levels. Kept apart from
// product_categories (M04.02), from which every business picks for its goods:
// rooms to rent, cows and services would stand in that list. One that is also
// a category of the shop is linked to it (product_category_id) and takes no
// ads while the admin has taken "ads" away there or archived it.
// A sub-category left empty in conditions, price kinds, photos and free group
// follows the one above it.
// Generated with: php artisan hisab:crud ad_categories. Hand-added after
// generating (keep when regenerating): the tabs of the pages of ads, the
// keys of this page (admin.ad_setup.*), the tree on the list, one level only,
// one in use is switched off and not deleted, audit.

return [
    'model' => 'AdCategory',
    'table' => 'ad_categories',
    'route' => 'ad_categories',
    'area' => 'admin',
    'module' => 'M80.01',
    'permission' => 'admin.ad_setup',
    'menu' => false,
    'order_by' => ['sort' => 'asc', 'name_bn' => 'asc'],

    'fields' => [
        'key' => ['type' => 'code', 'max' => 40, 'required' => true, 'unique' => true, 'editable' => false, 'searchable' => true, 'help' => true, 'list' => false],
        'name_bn' => ['type' => 'text', 'max' => 80, 'required' => true, 'searchable' => true],
        'name_en' => ['type' => 'text', 'max' => 80, 'required' => true, 'searchable' => true],
        'parent_id' => ['type' => 'relation', 'model' => 'AdCategory', 'table' => 'ad_categories', 'help' => true],
        'icon' => ['type' => 'text', 'max' => 16, 'help' => true, 'list' => false],
        'kind' => ['type' => 'select', 'required' => true, 'options' => ['goods', 'service'], 'default' => 'goods', 'help' => true],
        'limit_group' => ['type' => 'select', 'options' => ['mobile', 'electronics', 'vehicles', 'property', 'services', 'other'], 'help' => true],
        'min_photos' => ['type' => 'integer', 'min' => 1, 'max' => 20, 'help' => true, 'list' => false],
        'condition_set_id' => ['type' => 'relation', 'model' => 'AdConditionSet', 'table' => 'ad_condition_sets', 'help' => true, 'list' => false],
        'price_types' => ['type' => 'checkboxes', 'options' => ['total', 'per_month', 'from'], 'help' => true, 'list' => false],
        'words' => ['type' => 'longtext', 'max' => 2000, 'help' => true, 'list' => false],
        'note_bn' => ['type' => 'text', 'max' => 300, 'help' => true, 'list' => false],
        'note_en' => ['type' => 'text', 'max' => 300, 'list' => false],
        'product_category_id' => ['type' => 'relation', 'model' => 'ProductCategory', 'table' => 'product_categories', 'help' => true, 'list' => false],
        'sort' => ['type' => 'integer', 'min' => 0, 'max' => 9999, 'required' => true, 'default' => 100],
        'is_active' => ['type' => 'boolean', 'default' => true, 'help' => true],
        // Batch 20 (migration 2026_12_25_100100): M80.10 and M80.07.
        'life_days' => ['type' => 'integer', 'min' => 1, 'max' => 365, 'help' => true, 'list' => false],
        'auto_live' => ['type' => 'boolean', 'default' => false, 'help' => true, 'list' => false],
    ],

    'labels' => [
        'bn' => [
            'title' => 'বিজ্ঞাপনের ক্যাটাগরি',
            'singular' => 'ক্যাটাগরি',
            'fields' => [
                'key' => 'কোড', 'name_bn' => 'নাম (বাংলা)', 'name_en' => 'নাম (ইংরেজি)', 'parent_id' => 'উপরের ক্যাটাগরি', 'icon' => 'ছোট ছবি (ইমোজি)',
                'kind' => 'জিনিস না সেবা', 'limit_group' => 'ফ্রি সীমার দল', 'min_photos' => 'কমপক্ষে কয়টা ছবি', 'condition_set_id' => 'অবস্থার তালিকা', 'price_types' => 'কোন কোন দাম চলবে',
                'words' => 'শিরোনামের কোন শব্দে এই ক্যাটাগরি', 'note_bn' => 'ফর্মে একটা কথা (বাংলা)', 'note_en' => 'ফর্মে একটা কথা (ইংরেজি)',
                'product_category_id' => 'দোকানের কোন ক্যাটাগরি', 'sort' => 'ক্রম', 'is_active' => 'চালু', 'life_days' => 'বিজ্ঞাপন কত দিন চালু থাকবে', 'auto_live' => 'পুরোনো ভালো বিক্রেতার বিজ্ঞাপন সাথে সাথে চালু',
            ],
            'options' => [
                'kind' => ['goods' => 'জিনিস বা সম্পত্তি', 'service' => 'কাজ ও সেবা'],
                'limit_group' => ['mobile' => 'মোবাইল', 'electronics' => 'ইলেকট্রনিক্স', 'vehicles' => 'যানবাহন', 'property' => 'বাড়ি ও জমি', 'services' => 'সেবা', 'other' => 'বাকি সব'],
                'price_types' => ['total' => 'মোট দাম', 'per_month' => 'প্রতি মাসে', 'from' => 'থেকে শুরু'],
            ],
            'help' => [
                'key' => 'ছোট হাতের ইংরেজি অক্ষর, সংখ্যা আর _ (যেমন mobile_phones)। পরে বদলানো যাবে না।',
                'parent_id' => 'খালি রাখলে এটা নিজেই মূল ক্যাটাগরি। শুধু মূল ক্যাটাগরির নিচে রাখা যায়।',
                'icon' => 'একটা ইমোজি দিন, যেমন 📱।',
                'kind' => 'উপ-ক্যাটাগরি সব সময় উপরেরটার মতো।',
                'limit_group' => 'একজন কয়টা ফ্রি বিজ্ঞাপন দিতে পারবেন, এই দল ধরে গোনা হয়। খালি রাখলে উপরের ক্যাটাগরির মতো।',
                'min_photos' => 'খালি রাখলে উপরের ক্যাটাগরির মতো; সেখানেও খালি হলে ১টা।',
                'condition_set_id' => 'নতুন, ব্যবহৃত, এসব। খালি রাখলে উপরের ক্যাটাগরির মতো।',
                'price_types' => 'কিছু না বাছলে উপরের ক্যাটাগরির মতো।',
                'words' => 'কমা দিয়ে লিখুন, যেমন: মোবাইল, ফোন, iphone। শিরোনামে শব্দটা থাকলে এই ক্যাটাগরি আগে দেখানো হয়।',
                'note_bn' => 'যেমন: লাইসেন্স ছাড়া বীজ, সার বা কীটনাশক দেওয়া যাবে না।',
                'product_category_id' => 'দোকানেও থাকলে বাছুন। ওই ক্যাটাগরি থেকে "বিজ্ঞাপন" তুলে নিলে বা আর্কাইভ করলে এখানেও নতুন বিজ্ঞাপন বন্ধ হয়।',
                'is_active' => 'টিক তুলে দিলে নতুন বিজ্ঞাপন দেওয়া যাবে না। আগের বিজ্ঞাপন যেমন ছিল থাকবে।',
                'life_days' => 'খালি রাখলে উপরের ক্যাটাগরির মতো; সেখানেও খালি হলে সাধারণ নিয়মের দিন।',
                'auto_live' => '"বিজ্ঞাপনের সেটিং" পাতায় এই সুবিধা চালু থাকলেই কাজ করে। কোনো সন্দেহ থাকলে বিজ্ঞাপন আগের মতোই যাচাইয়ে আসে। উপরের ক্যাটাগরিতে টিক থাকলে নিচেরগুলোতেও খাটে।',
            ],
        ],
        'en' => [
            'title' => 'Ad categories',
            'singular' => 'Category',
            'fields' => [
                'key' => 'Code', 'name_bn' => 'Name (Bangla)', 'name_en' => 'Name (English)', 'parent_id' => 'Category above', 'icon' => 'Small picture (emoji)',
                'kind' => 'Goods or service', 'limit_group' => 'Group for free ads', 'min_photos' => 'Fewest photos', 'condition_set_id' => 'List of conditions', 'price_types' => 'Which prices are allowed',
                'words' => 'Words in a title that mean this category', 'note_bn' => 'A line on the form (Bangla)', 'note_en' => 'A line on the form (English)',
                'product_category_id' => 'Category of the shop', 'sort' => 'Order', 'is_active' => 'On', 'life_days' => 'Days an ad stays live', 'auto_live' => 'Ads of known good sellers go live at once',
            ],
            'options' => [
                'kind' => ['goods' => 'Goods or property', 'service' => 'Work and services'],
                'limit_group' => ['mobile' => 'Mobiles', 'electronics' => 'Electronics', 'vehicles' => 'Vehicles', 'property' => 'Homes and land', 'services' => 'Services', 'other' => 'Everything else'],
                'price_types' => ['total' => 'Total price', 'per_month' => 'Per month', 'from' => 'Starting from'],
            ],
            'help' => [
                'key' => 'Lower-case English letters, digits and _ (for example mobile_phones). Cannot be changed later.',
                'parent_id' => 'Leave empty for a main category. Only a main category can stand above another.',
                'icon' => 'One emoji, for example 📱.',
                'kind' => 'A sub-category always follows the one above it.',
                'limit_group' => 'How many free ads one person may post is counted by this group. Empty: like the category above.',
                'min_photos' => 'Empty: like the category above; if that is empty too, 1.',
                'condition_set_id' => 'New, used and so on. Empty: like the category above.',
                'price_types' => 'None ticked: like the category above.',
                'words' => 'Separate with commas, for example: mobile, phone, iphone. When a title holds one, this category is suggested first.',
                'note_bn' => 'For example: no seeds, fertiliser or pesticide without a licence.',
                'product_category_id' => 'Pick one if the shop has it too. When "Ads" is taken away there or it is archived, new ads stop here as well.',
                'is_active' => 'Off: no new ads. Ads already posted stay as they are.',
                'life_days' => 'Empty: like the category above; if that is empty too, the general rule.',
                'auto_live' => 'Works only while this is switched on in the settings of ads. Anything doubtful still waits for a look. A tick on the category above holds here too.',
            ],
        ],
    ],

    'examples' => [
        ['key' => 'music_shop', 'name_bn' => 'গানের জিনিস', 'name_en' => 'Music things', 'icon' => '🎸', 'kind' => 'goods', 'limit_group' => 'other', 'min_photos' => 2, 'price_types' => ['total'], 'words' => 'গিটার, guitar', 'note_bn' => 'শুধু ভালো জিনিস', 'note_en' => 'Good things only', 'sort' => 210, 'is_active' => true],
        ['key' => 'garden', 'name_bn' => 'বাগান', 'name_en' => 'Garden', 'icon' => '🌳', 'kind' => 'service', 'limit_group' => 'services', 'min_photos' => 1, 'price_types' => ['from'], 'words' => 'বাগান, garden', 'note_bn' => 'ফুলের গাছ', 'note_en' => 'Flowers', 'sort' => 220, 'is_active' => true],
    ],
];
