<?php

// M46.02 Machines of a printing press. Definition for: php artisan hisab:crud press_machines. Changed by hand after that:
// written by Support\Rates, sizes in thousandths of an inch behind the page, prices in paisa and empty until the press
// writes them, waste in 1/100 of a percent, out of use instead of delete, one form view, the sample list.

return [
    'model' => 'PressMachine',
    'table' => 'press_machines',
    'route' => 'press_machines',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M46.02',
    'permission' => 'service.press.rate',
    'menu' => false,
    'order_by' => ['sort' => 'asc', 'name' => 'asc'],

    'fields' => [
        'name' => ['type' => 'text', 'min' => 2, 'max' => 80, 'required' => true, 'searchable' => true, 'help' => true],
        'max_width' => ['type' => 'quantity', 'required' => true, 'help' => true],
        'max_height' => ['type' => 'quantity', 'required' => true],
        'min_width' => ['type' => 'quantity', 'list' => false, 'help' => true],
        'min_height' => ['type' => 'quantity', 'list' => false],
        'colours' => ['type' => 'integer', 'min' => 1, 'max' => 12, 'required' => true, 'default' => 1, 'help' => true],
        'plate_price' => ['type' => 'money_or_zero', 'help' => true],
        'run_price' => ['type' => 'money_or_zero', 'help' => true],
        'ink_price' => ['type' => 'money_or_zero', 'help' => true],
        'setup_sheets' => ['type' => 'integer', 'min' => 0, 'max' => 5000, 'help' => true],
        'waste' => ['type' => 'percent', 'help' => true],
        'sort' => ['type' => 'integer', 'min' => 0, 'max' => 9999, 'list' => false, 'default' => 0],
        'active' => ['type' => 'boolean', 'default' => true, 'form' => false],
    ],

    'labels' => [
        'bn' => [
            'title' => 'ছাপার মেশিন', 'singular' => 'মেশিন',
            'fields' => ['name' => 'মেশিনের নাম', 'max_width' => 'সবচেয়ে বড় শিট, চওড়া (ইঞ্চি)', 'max_height' => 'সবচেয়ে বড় শিট, লম্বা (ইঞ্চি)', 'min_width' => 'সবচেয়ে ছোট শিট, চওড়া (ইঞ্চি)', 'min_height' => 'সবচেয়ে ছোট শিট, লম্বা (ইঞ্চি)', 'colours' => 'একবারে কয় রং', 'plate_price' => 'এক প্লেটের খরচ (টাকা)', 'run_price' => 'হাজার ছাপের খরচ (টাকা)', 'ink_price' => 'হাজার ছাপে এক রঙের কালি (টাকা)', 'setup_sheets' => 'সেট করতে নষ্ট শিট', 'waste' => 'চলতে নষ্ট (%)', 'sort' => 'তালিকায় ক্রম', 'active' => 'চালু'],
            'help' => ['name' => 'যেমন: এক কালার অফসেট, ডিজিটাল প্রিন্টার', 'max_width' => 'মেশিনে যত বড় শিট ঢোকে', 'min_width' => 'না জানলে খালি রাখুন', 'colours' => 'শিট একবার চালালে কয় রং ছাপে', 'plate_price' => 'প্লেট লাগে না এমন মেশিনে ০ লিখুন', 'run_price' => 'শিট একবার মেশিনে গেলে এক ছাপ। বিদ্যুৎ আর চালানোর খরচসহ।', 'ink_price' => 'কালির দাম ছাপার খরচের ভেতরে ধরা থাকলে ০ লিখুন', 'setup_sheets' => 'প্রতি সেট প্লেটে মেশিন মেলাতে যত ছাপার শিট লাগে', 'waste' => 'একশ শিটে যত শিট নষ্ট হয়'],
        ],
        'en' => [
            'title' => 'Printing machines', 'singular' => 'Machine',
            'fields' => ['name' => 'Name of the machine', 'max_width' => 'Largest sheet, width (inch)', 'max_height' => 'Largest sheet, length (inch)', 'min_width' => 'Smallest sheet, width (inch)', 'min_height' => 'Smallest sheet, length (inch)', 'colours' => 'Colours in one pass', 'plate_price' => 'Cost of one plate (taka)', 'run_price' => 'Cost of 1,000 impressions (taka)', 'ink_price' => 'Ink of one colour for 1,000 impressions (taka)', 'setup_sheets' => 'Sheets wasted when setting up', 'waste' => 'Waste while running (%)', 'sort' => 'Place in the list', 'active' => 'In use'],
            'help' => ['name' => 'For example: one colour offset, digital printer', 'max_width' => 'The largest sheet the machine takes', 'min_width' => 'Leave it empty if you do not know', 'colours' => 'How many colours are printed when a sheet goes through once', 'plate_price' => 'Write 0 for a machine without plates', 'run_price' => 'A sheet going through once is one impression. With electricity and running costs.', 'ink_price' => 'Write 0 if the ink is part of the cost of printing', 'setup_sheets' => 'Printing sheets needed to set the machine for each set of plates', 'waste' => 'Sheets wasted out of a hundred'],
        ],
    ],

    'examples' => [
        ['name' => 'এক কালার অফসেট', 'max_width' => '18', 'max_height' => '23', 'colours' => 1, 'sort' => 1],
        ['name' => 'চার কালার অফসেট', 'max_width' => '23', 'max_height' => '36', 'colours' => 4, 'sort' => 2],
    ],
];
