<?php

// M80.01 What a category of ads asks for besides title, price and photos
// (RAM, year, rooms …). A field of a main category is asked in all its
// sub-categories too.
// Generated with: php artisan hisab:crud ad_fields. Hand-added after
// generating (keep when regenerating): the tabs, the category filter, the
// key is unique in the category and the ones above and below it, the choices
// are checked (OptionLines), one in use is switched off and not deleted,
// audit.

return [
    'model' => 'AdField',
    'table' => 'ad_fields',
    'route' => 'ad_fields',
    'area' => 'admin',
    'module' => 'M80.01',
    'permission' => 'admin.ad_setup',
    'menu' => false,
    'order_by' => ['sort' => 'asc', 'label_bn' => 'asc'],

    'fields' => [
        'ad_category_id' => ['type' => 'relation', 'model' => 'AdCategory', 'table' => 'ad_categories', 'required' => true, 'editable' => false],
        'key' => ['type' => 'code', 'max' => 30, 'required' => true, 'editable' => false, 'searchable' => true, 'help' => true],
        'label_bn' => ['type' => 'text', 'max' => 60, 'required' => true, 'searchable' => true],
        'label_en' => ['type' => 'text', 'max' => 60, 'required' => true, 'searchable' => true],
        'type' => ['type' => 'select', 'required' => true, 'options' => ['text', 'number', 'choice', 'yes_no', 'year'], 'default' => 'text', 'editable' => false, 'help' => true],
        'unit_bn' => ['type' => 'text', 'max' => 20, 'help' => true, 'list' => false],
        'unit_en' => ['type' => 'text', 'max' => 20, 'list' => false],
        'choices' => ['type' => 'longtext', 'max' => 5000, 'help' => true, 'list' => false],
        'is_required' => ['type' => 'boolean', 'default' => false, 'help' => true],
        'in_list' => ['type' => 'boolean', 'default' => false, 'help' => true],
        'in_filter' => ['type' => 'boolean', 'default' => false, 'help' => true, 'list' => false],
        'sort' => ['type' => 'integer', 'min' => 0, 'max' => 9999, 'required' => true, 'default' => 100, 'list' => false],
        'is_active' => ['type' => 'boolean', 'default' => true, 'help' => true],
    ],

    'labels' => [
        'bn' => [
            'title' => 'ক্যাটাগরির ঘর',
            'singular' => 'ঘর',
            'fields' => [
                'ad_category_id' => 'ক্যাটাগরি', 'key' => 'কোড', 'label_bn' => 'নাম (বাংলা)', 'label_en' => 'নাম (ইংরেজি)', 'type' => 'ধরন', 'unit_bn' => 'একক (বাংলা)', 'unit_en' => 'একক (ইংরেজি)',
                'choices' => 'কী কী বাছা যাবে', 'is_required' => 'দিতেই হবে', 'in_list' => 'তালিকায় দেখাবে', 'in_filter' => 'খোঁজার সময় ছাঁকা যাবে', 'sort' => 'ক্রম', 'is_active' => 'চালু',
            ],
            'options' => ['type' => ['text' => 'লেখা', 'number' => 'সংখ্যা', 'choice' => 'বেছে নেওয়া', 'yes_no' => 'হ্যাঁ বা না', 'year' => 'সাল']],
            'help' => [
                'key' => 'ছোট হাতের ইংরেজি অক্ষর, সংখ্যা আর _ (যেমন ram)। পরে বদলানো যাবে না।',
                'type' => 'পরে বদলানো যাবে না।',
                'unit_bn' => 'সংখ্যার পরে বসে, যেমন জিবি বা কিমি।',
                'choices' => 'ধরন "বেছে নেওয়া" হলে প্রতি লাইনে একটা: কোড | বাংলা | English, যেমন: petrol | পেট্রোল | Petrol।',
                'is_required' => 'এটা না দিলে বিজ্ঞাপন জমা দেওয়া যাবে না।',
                'in_list' => 'বিজ্ঞাপনের তালিকায় শিরোনামের নিচে।',
                'in_filter' => 'বিজ্ঞাপনের তালিকা আর খোঁজ পাতা চালু হলে লাগবে।',
                'is_active' => 'টিক তুলে দিলে আর জানতে চাওয়া হবে না।',
            ],
        ],
        'en' => [
            'title' => 'Fields of categories',
            'singular' => 'Field',
            'fields' => [
                'ad_category_id' => 'Category', 'key' => 'Code', 'label_bn' => 'Name (Bangla)', 'label_en' => 'Name (English)', 'type' => 'Kind', 'unit_bn' => 'Unit (Bangla)', 'unit_en' => 'Unit (English)',
                'choices' => 'What can be picked', 'is_required' => 'Must be filled in', 'in_list' => 'Shown in the list', 'in_filter' => 'Can be filtered by', 'sort' => 'Order', 'is_active' => 'On',
            ],
            'options' => ['type' => ['text' => 'Words', 'number' => 'Number', 'choice' => 'Pick one', 'yes_no' => 'Yes or no', 'year' => 'Year']],
            'help' => [
                'key' => 'Lower-case English letters, digits and _ (for example ram). Cannot be changed later.',
                'type' => 'Cannot be changed later.',
                'unit_bn' => 'Stands after the number, for example GB or km.',
                'choices' => 'For "Pick one", one on each line: code | Bangla | English, for example: petrol | পেট্রোল | Petrol.',
                'is_required' => 'An ad cannot be sent without it.',
                'in_list' => 'Under the title in the list of ads.',
                'in_filter' => 'Used once the list and the search of ads open.',
                'is_active' => 'Off: it is no longer asked for.',
            ],
        ],
    ],

    'examples' => [
        ['key' => 'strings', 'label_bn' => 'কয়টা তার', 'label_en' => 'Strings', 'type' => 'number', 'unit_bn' => 'টা', 'unit_en' => 'strings', 'is_required' => true, 'in_list' => true, 'in_filter' => false, 'sort' => 10, 'is_active' => true],
        ['key' => 'tone', 'label_bn' => 'সুর', 'label_en' => 'Tone', 'type' => 'text', 'unit_bn' => 'ক', 'unit_en' => 'k', 'is_required' => false, 'in_list' => false, 'in_filter' => true, 'sort' => 20, 'is_active' => false],
    ],
];
