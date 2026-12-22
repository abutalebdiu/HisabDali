<?php

// M80.10, M80.11 What it costs to lift an ad or to post one more than is
// free, by category and district; the most exact row counts
// (App\Modules\AdBoosts\Support\AdPrices).
// Generated with: php artisan hisab:crud ad_prices. Hand-added after
// generating (keep when regenerating): the tabs and the feature filter, the
// price kept in paisa, days only for what runs for days, one row for the
// same things, the last general price stays while its switch is on, only
// admin.settings.update may change prices, audit.

return [
    'model' => 'AdPrice',
    'table' => 'ad_prices',
    'route' => 'ad_prices',
    'area' => 'admin',
    'module' => 'M80.11',
    'permission' => 'admin.ad_order',
    'menu' => false,
    'order_by' => ['feature' => 'asc'],

    'fields' => [
        'feature' => ['type' => 'select', 'options' => ['extra', 'bump', 'top', 'urgent', 'highlight', 'spotlight'], 'required' => true, 'editable' => false],
        'ad_category_id' => ['type' => 'relation', 'model' => 'AdCategory', 'table' => 'ad_categories', 'required' => false, 'help' => true],
        'district' => ['type' => 'code', 'max' => 30, 'required' => false, 'searchable' => true, 'help' => true],
        'days' => ['type' => 'integer', 'min' => 1, 'max' => 365, 'required' => false, 'help' => true],
        'price' => ['type' => 'money', 'required' => true, 'help' => true],
        'is_active' => ['type' => 'boolean', 'default' => true, 'help' => true],
    ],

    'labels' => [
        'bn' => [
            'title' => 'বিজ্ঞাপনের দাম',
            'singular' => 'দাম',
            'fields' => ['feature' => 'কীসের দাম', 'ad_category_id' => 'ক্যাটাগরি', 'district' => 'জেলা', 'days' => 'কত দিন', 'price' => 'দাম (টাকা)', 'is_active' => 'চালু'],
            'options' => ['feature' => ['extra' => 'বাড়তি একটা বিজ্ঞাপন', 'bump' => 'উপরে তুলুন', 'top' => 'TOP', 'urgent' => 'জরুরি চিহ্ন', 'highlight' => 'হাইলাইট', 'spotlight' => 'প্রথম পাতায়']],
            'help' => [
                'ad_category_id' => 'খালি রাখলে সব ক্যাটাগরিতে খাটে। নির্দিষ্ট ক্যাটাগরির দাম থাকলে সেখানে সেটাই চলে।',
                'district' => 'খালি রাখলে সব জেলায় খাটে।',
                'days' => 'TOP, জরুরি, হাইলাইট আর প্রথম পাতার জন্য লিখুন, যেমন ৭ বা ৩০। বাড়তি বিজ্ঞাপন আর উপরে তোলায় খালি রাখুন।',
                'price' => 'ওই পুরো সময়ের জন্য একবারের দাম।',
                'is_active' => 'টিক তুলে দিলে এই দাম আর খাটে না। আগে কেনা জিনিস যেমন ছিল থাকবে।',
            ],
        ],
        'en' => [
            'title' => 'Prices of ads',
            'singular' => 'Price',
            'fields' => ['feature' => 'Price for', 'ad_category_id' => 'Category', 'district' => 'District', 'days' => 'Days', 'price' => 'Price (Tk)', 'is_active' => 'On'],
            'options' => ['feature' => ['extra' => 'One more ad', 'bump' => 'Lift to the top once', 'top' => 'TOP', 'urgent' => 'Urgent mark', 'highlight' => 'Highlight', 'spotlight' => 'On the front page']],
            'help' => [
                'ad_category_id' => 'Empty: every category. Where a category has its own price, that one counts.',
                'district' => 'Empty: every district.',
                'days' => 'For TOP, urgent, highlight and the front page, for example 7 or 30. Leave it empty for one more ad and for lifting once.',
                'price' => 'Once, for the whole time.',
                'is_active' => 'Off: this price does not count any more. What was bought stays as it is.',
            ],
        ],
    ],

    'examples' => [
        ['feature' => 'top', 'days' => 7, 'price' => '150.00', 'is_active' => true],
        ['feature' => 'urgent', 'days' => 14, 'price' => '80.00', 'is_active' => true],
    ],
];
