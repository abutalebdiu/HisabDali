<?php

// M24.05 Product moderation: the platform's list of blocked and restricted
// products. A rule matches words in the product's name or description, a
// product category, or a barcode, and either blocks the product, asks for
// a licence type (M15.02) or sends it to the admin first. Every online
// listing is checked against it (App\Modules\Sellers\Support\ListingPolicy).
// Generated with: php artisan hisab:crud moderation_rules. Hand-added after
// generating (keep when regenerating): which fields each kind of rule
// needs, the "legal permission has come" switch with its own reason, audit,
// and the box to try a product name.

$types = ['trade', 'pesticide', 'seed', 'fertilizer', 'drug', 'vet_drug', 'food', 'other'];

return [
    'model' => 'ModerationRule',
    'table' => 'moderation_rules',
    'route' => 'moderation_rules',
    'area' => 'admin',
    'module' => 'M24.05',
    'permission' => 'admin.moderation',
    'order_by' => ['action' => 'asc', 'title_bn' => 'asc'],

    'fields' => [
        'title_bn' => ['type' => 'text', 'max' => 100, 'required' => true, 'searchable' => true],
        'title_en' => ['type' => 'text', 'max' => 100, 'required' => true, 'searchable' => true, 'list' => false],
        'match_type' => ['type' => 'select', 'options' => ['words', 'category', 'barcode'], 'required' => true, 'default' => 'words'],
        'terms' => ['type' => 'longtext', 'max' => 2000, 'searchable' => true, 'help' => true],
        'category_id' => ['type' => 'relation', 'model' => 'ProductCategory', 'table' => 'product_categories', 'help' => true, 'list' => false],
        'action' => ['type' => 'select', 'options' => ['block', 'licence', 'review'], 'required' => true, 'default' => 'block'],
        'licence_type' => ['type' => 'select', 'options' => $types, 'required' => false, 'help' => true, 'list' => false],
        'reason_bn' => ['type' => 'text', 'max' => 250, 'required' => true, 'list' => false],
        'reason_en' => ['type' => 'text', 'max' => 250, 'required' => true, 'list' => false],
        'is_active' => ['type' => 'boolean', 'default' => true],
        'lawyer_checked' => ['type' => 'boolean', 'default' => false, 'help' => true],
        'legal_open' => ['type' => 'boolean', 'default' => false, 'form' => false],
    ],

    'labels' => [
        'bn' => [
            'title' => 'নিষিদ্ধ ও নিয়ন্ত্রিত পণ্য',
            'singular' => 'পণ্যের নিয়ম',
            'fields' => [
                'title_bn' => 'নিয়মের নাম (বাংলা)', 'title_en' => 'নিয়মের নাম (ইংরেজি)', 'match_type' => 'কী দেখে মিলবে', 'terms' => 'শব্দ বা বারকোড',
                'category_id' => 'ক্যাটাগরি', 'action' => 'মিললে কী হবে', 'licence_type' => 'কোন লাইসেন্স লাগবে',
                'reason_bn' => 'বিক্রেতাকে যা দেখাবে (বাংলা)', 'reason_en' => 'বিক্রেতাকে যা দেখাবে (ইংরেজি)',
                'is_active' => 'চালু', 'lawyer_checked' => 'আইনজীবী দেখেছেন', 'legal_open' => 'আইনি অনুমতি এসেছে',
            ],
            'options' => [
                'match_type' => ['words' => 'নাম বা বিবরণের শব্দ', 'category' => 'ক্যাটাগরি', 'barcode' => 'বারকোড'],
                'action' => ['block' => 'বিক্রি বন্ধ', 'licence' => 'লাইসেন্স লাগবে', 'review' => 'আগে অ্যাডমিন দেখবেন'],
                'licence_type' => ['trade' => 'ট্রেড লাইসেন্স', 'pesticide' => 'বালাইনাশকের লাইসেন্স', 'seed' => 'বীজ ডিলারের নিবন্ধন', 'fertilizer' => 'সার ডিলারের নিবন্ধন', 'drug' => 'ড্রাগ লাইসেন্স', 'vet_drug' => 'পশুর ওষুধের লাইসেন্স', 'food' => 'খাদ্য ব্যবসার লাইসেন্স', 'other' => 'অন্য লাইসেন্স'],
            ],
            'help' => [
                'terms' => 'কমা দিয়ে আলাদা করুন, বাংলা আর ইংরেজি দুটোই দিন। যেমন: পিস্তল, বন্দুক, pistol, gun',
                'category_id' => 'শুধু "ক্যাটাগরি" বাছলে লাগবে।',
                'licence_type' => 'শুধু "লাইসেন্স লাগবে" বাছলে লাগবে।',
                'lawyer_checked' => 'আইনজীবীর সাথে মিলিয়ে নেওয়ার পর টিক দিন।',
            ],
        ],
        'en' => [
            'title' => 'Blocked and restricted products',
            'singular' => 'Product rule',
            'fields' => [
                'title_bn' => 'Rule name (Bangla)', 'title_en' => 'Rule name (English)', 'match_type' => 'What it looks at', 'terms' => 'Words or barcodes',
                'category_id' => 'Category', 'action' => 'What happens', 'licence_type' => 'Licence needed',
                'reason_bn' => 'Shown to the seller (Bangla)', 'reason_en' => 'Shown to the seller (English)',
                'is_active' => 'On', 'lawyer_checked' => 'Checked by a lawyer', 'legal_open' => 'Legal permission has come',
            ],
            'options' => [
                'match_type' => ['words' => 'Words in the name or description', 'category' => 'Category', 'barcode' => 'Barcode'],
                'action' => ['block' => 'Not allowed', 'licence' => 'Needs a licence', 'review' => 'Admin looks first'],
                'licence_type' => ['trade' => 'Trade licence', 'pesticide' => 'Pesticide licence', 'seed' => 'Seed dealer registration', 'fertilizer' => 'Fertiliser dealer registration', 'drug' => 'Drug licence', 'vet_drug' => 'Animal medicine licence', 'food' => 'Food business licence', 'other' => 'Another licence'],
            ],
            'help' => [
                'terms' => 'Separate with commas and give both Bangla and English, for example: পিস্তল, বন্দুক, pistol, gun',
                'category_id' => 'Only when you choose "Category".',
                'licence_type' => 'Only when you choose "Needs a licence".',
                'lawyer_checked' => 'Tick it after a lawyer has gone through this rule.',
            ],
        ],
    ],

    'examples' => [
        ['title_bn' => 'অস্ত্র', 'title_en' => 'Weapons', 'match_type' => 'words', 'terms' => 'পিস্তল, বন্দুক, pistol, gun', 'action' => 'block', 'reason_bn' => 'অস্ত্র বিক্রি করা যায় না।', 'reason_en' => 'Weapons cannot be sold.', 'is_active' => true],
        ['title_bn' => 'প্রাচীন জিনিস', 'title_en' => 'Antiques', 'match_type' => 'words', 'terms' => 'প্রত্নবস্তু, antique', 'action' => 'review', 'reason_bn' => 'এই পণ্য আগে আমরা দেখব।', 'reason_en' => 'We look at this product first.', 'is_active' => true],
    ],

    'menu' => false, // AdminMenu links it with its own permission (shared.md)
];
