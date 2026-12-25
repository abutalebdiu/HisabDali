<?php

// M55.06 Holding tax, land tax and other yearly papers of a house.
// Generated with: php artisan hisab:crud rent_taxes. Changed by hand after that (batch 34; keep when regenerating): office, number and words are
// encrypted, the parts (day, sum, paid with which entry) are a table of their own, Support\Taxes is the only writer.

return [
    'model' => 'RentTax',
    'table' => 'rent_taxes',
    'route' => 'rent_taxes',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M55.06',
    'permission' => 'home.rent.tax',
    'menu' => false,
    'order_by' => ['created_at' => 'desc'],

    'fields' => [
        'kind' => ['type' => 'select', 'options' => ['holding', 'land', 'licence', 'insurance', 'other'], 'required' => true, 'default' => 'holding'],
        'year' => ['type' => 'text', 'max' => 20, 'required' => true, 'searchable' => true],
        'office' => ['type' => 'text', 'max' => 120, 'list' => false],
        'number' => ['type' => 'text', 'max' => 60, 'list' => false],
        'words' => ['type' => 'longtext', 'max' => 500, 'list' => false],
    ],

    'labels' => [
        'bn' => ['title' => 'হোল্ডিং ট্যাক্স ও খাজনা', 'singular' => 'ট্যাক্স',
            'fields' => ['kind' => 'কীসের', 'year' => 'কোন বছরের', 'office' => 'কোন অফিস', 'number' => 'হোল্ডিং বা কাগজের নম্বর', 'words' => 'নোট'],
            'options' => ['kind' => ['holding' => 'হোল্ডিং ট্যাক্স', 'land' => 'খাজনা (ভূমি উন্নয়ন কর)', 'licence' => 'ট্রেড লাইসেন্স', 'insurance' => 'বীমা', 'other' => 'অন্য']]],
        'en' => ['title' => 'Holding tax and land tax', 'singular' => 'Tax',
            'fields' => ['kind' => 'What for', 'year' => 'For which year', 'office' => 'Which office', 'number' => 'Holding number or number of the paper', 'words' => 'Note'],
            'options' => ['kind' => ['holding' => 'Holding tax', 'land' => 'Land tax', 'licence' => 'Trade licence', 'insurance' => 'Insurance', 'other' => 'Other']]],
    ],

    'examples' => [
        ['kind' => 'holding', 'year' => '২০২৬-২৭', 'office' => 'পৌরসভা'],
        ['kind' => 'land', 'year' => '১৪৩৩', 'office' => 'ভূমি অফিস'],
    ],
];
