<?php

// M29.01 What is priced: a crop (and its variety) or an animal, fish, egg,
// milk or other product, and the unit people tell its price in.
// Generated with: php artisan hisab:crud price_subjects. Hand-added after
// generating (keep when regenerating): the variety has to be one of the
// crop, the unit cannot change to another kind (kg to piece) once a price
// was told, one with prices is switched off and not deleted, audit.

return [
    'model' => 'PriceSubject',
    'table' => 'price_subjects',
    'route' => 'price_subjects',
    'area' => 'admin',
    'module' => 'M29.01',
    'permission' => 'admin.market_price',
    'menu' => false,
    'order_by' => ['position' => 'asc', 'name_bn' => 'asc'],

    'fields' => [
        'key' => ['type' => 'code', 'max' => 60, 'required' => true, 'unique' => true, 'editable' => false, 'searchable' => true, 'help' => true],
        'sort_of' => ['type' => 'select', 'options' => ['crop', 'animal', 'fish', 'egg', 'milk', 'other'], 'required' => true, 'default' => 'crop'],
        'crop_id' => ['type' => 'relation', 'model' => 'Crop', 'table' => 'crops', 'required' => false, 'help' => true, 'list' => false],
        'crop_variety_id' => ['type' => 'relation', 'model' => 'CropVariety', 'table' => 'crop_varieties', 'required' => false, 'help' => true, 'list' => false],
        'name_bn' => ['type' => 'text', 'min' => 2, 'max' => 100, 'required' => true, 'searchable' => true],
        'name_en' => ['type' => 'text', 'min' => 2, 'max' => 100, 'required' => true, 'searchable' => true],
        'unit' => ['type' => 'select', 'options' => ['kg', 'maund', 'piece', 'hali', 'hundred', 'litre'], 'required' => true, 'default' => 'kg', 'help' => true],
        'grades' => ['type' => 'longtext', 'max' => 300, 'required' => false, 'help' => true, 'list' => false],
        'position' => ['type' => 'integer', 'min' => 0, 'max' => 9999, 'default' => 0, 'list' => false],
        'is_active' => ['type' => 'boolean', 'default' => true, 'help' => true],
    ],

    'labels' => [
        'bn' => [
            'title' => 'যেসব পণ্যের দাম রাখা হয়',
            'singular' => 'পণ্য',
            'fields' => [
                'key' => 'কোড', 'sort_of' => 'ধরন', 'crop_id' => 'ফসল', 'crop_variety_id' => 'জাত', 'name_bn' => 'নাম (বাংলা)', 'name_en' => 'নাম (ইংরেজি)',
                'unit' => 'যে এককে দাম বলা হয়', 'grades' => 'মান (প্রতি লাইনে একটা)', 'position' => 'ক্রম', 'is_active' => 'চালু',
            ],
            'options' => [
                'sort_of' => ['crop' => 'ফসল', 'animal' => 'গরু, ছাগল, হাঁস-মুরগি', 'fish' => 'মাছ', 'egg' => 'ডিম', 'milk' => 'দুধ', 'other' => 'অন্য কিছু'],
                'unit' => ['kg' => 'কেজি', 'maund' => 'মণ (৪০ কেজি)', 'piece' => 'পিস', 'hali' => 'হালি (৪টি)', 'hundred' => '১০০টি', 'litre' => 'লিটার'],
            ],
            'help' => [
                'key' => 'ছোট ইংরেজি অক্ষর, যেমন potato বা rice_coarse। ফাইলে এই কোড লেখা যায়। পরে বদলানো যায় না।',
                'crop_id' => 'ফসল হলে তালিকা থেকে বাছুন, তাহলে কৃষক নিজের ফসলের দাম আগে দেখেন।',
                'crop_variety_id' => 'শুধু এক জাতের দাম হলে। খালি রাখলে সব জাতের জন্য।',
                'unit' => 'মণ আর কেজির দাম একটা থেকে আরেকটা নিজে থেকে হিসাব হয়।',
                'grades' => 'যেমন মাঝারি, মোটা, চিকন। প্রথমটা সাধারণ মান, পেজের হিসাবে শুধু সেটার দাম ধরা হয়।',
                'is_active' => 'বন্ধ করলে মানুষ আর দেখেন না, পুরোনো দাম থেকে যায়।',
            ],
        ],
        'en' => [
            'title' => 'What is priced',
            'singular' => 'Product',
            'fields' => [
                'key' => 'Code', 'sort_of' => 'Kind', 'crop_id' => 'Crop', 'crop_variety_id' => 'Variety', 'name_bn' => 'Name (Bangla)', 'name_en' => 'Name (English)',
                'unit' => 'Unit its price is told in', 'grades' => 'Grades (one a line)', 'position' => 'Order', 'is_active' => 'On',
            ],
            'options' => [
                'sort_of' => ['crop' => 'Crop', 'animal' => 'Cattle, goats, poultry', 'fish' => 'Fish', 'egg' => 'Eggs', 'milk' => 'Milk', 'other' => 'Something else'],
                'unit' => ['kg' => 'Kg', 'maund' => 'Maund (40 kg)', 'piece' => 'Piece', 'hali' => 'Hali (4 pieces)', 'hundred' => '100 pieces', 'litre' => 'Litre'],
            ],
            'help' => [
                'key' => 'Small English letters, like potato or rice_coarse. This code can be used in files. It cannot be changed later.',
                'crop_id' => 'For a crop, pick it from the list, so a farmer sees the prices of the own crops first.',
                'crop_variety_id' => 'Only when the price is of one variety. Leave empty for all.',
                'unit' => 'Prices for a maund and for a kg are turned into each other.',
                'grades' => 'Like medium, coarse, fine. The first one is the usual grade, and only its prices count in the figures.',
                'is_active' => 'When off, people no longer see it. Old prices stay.',
            ],
        ],
    ],

    'examples' => [
        ['key' => 'potato_red', 'sort_of' => 'crop', 'name_bn' => 'লাল আলু (নমুনা)', 'name_en' => 'Red potato (sample)', 'unit' => 'maund', 'position' => 10, 'is_active' => true],
        ['key' => 'egg_brown', 'sort_of' => 'egg', 'name_bn' => 'লাল ডিম (নমুনা)', 'name_en' => 'Brown eggs (sample)', 'unit' => 'hali', 'position' => 20, 'is_active' => true],
    ],
];
