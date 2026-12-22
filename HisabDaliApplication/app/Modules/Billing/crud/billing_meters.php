<?php

// M32.02 Add-on by use: what is counted on top of the monthly plan fee
// (people, outlets, vehicles). Generated with: php artisan hisab:crud
// billing_meters (by /tmp/w/gen.php in the build box, same builder and stubs).
// Hand-added after generating (keep when regenerating): no add and no delete
// (each meter needs a counter in App\Modules\Billing\Support\MeterCounters;
// the migration writes the rows); price in paisa; business_types; switched
// off until the admin turns one on; every change audited.

return [
    'model' => 'BillingMeter',
    'table' => 'billing_meters',
    'route' => 'billing_meters',
    'area' => 'admin',
    'module' => 'M32.02',
    'permission' => 'admin.billing.plan',
    'order_by' => ['sort' => 'asc'],

    'fields' => [
        'key' => ['type' => 'code', 'max' => 30, 'required' => true, 'unique' => true, 'editable' => false, 'searchable' => true, 'form' => false],
        'name_bn' => ['type' => 'text', 'max' => 60, 'required' => true, 'searchable' => true],
        'name_en' => ['type' => 'text', 'max' => 60, 'required' => true, 'searchable' => true],
        'price' => ['type' => 'money_or_zero', 'required' => true, 'help' => true],
        'free_units' => ['type' => 'integer', 'min' => 0, 'max' => 9999, 'required' => true, 'default' => 0, 'help' => true],
        'basis' => ['type' => 'select', 'options' => ['peak', 'prorate'], 'required' => true, 'default' => 'peak'],
        'enabled' => ['type' => 'boolean'],
    ],

    'labels' => [
        'bn' => [
            'title' => 'ব্যবহার অনুযায়ী অ্যাড-অন',
            'singular' => 'অ্যাড-অন',
            'fields' => ['key' => 'কোড', 'name_bn' => 'নাম (বাংলা)', 'name_en' => 'নাম (ইংরেজি)', 'price' => 'প্রতিটির মাসিক দাম (৳)', 'free_units' => 'কয়টা পর্যন্ত বিনামূল্যে', 'basis' => 'কীভাবে গোনা হবে', 'enabled' => 'চালু'],
            'options' => ['basis' => ['peak' => 'মাসের সর্বোচ্চ সংখ্যা', 'prorate' => 'যত দিন ছিল তত দিনের (prorate)']],
            'help' => ['price' => 'প্ল্যানের ফি-র উপরে, বিনামূল্যের সংখ্যার বেশি হলে প্রতিটির জন্য।', 'free_units' => 'প্ল্যানে আলাদা সংখ্যা দেওয়া থাকলে সেটাই খাটবে।'],
        ],
        'en' => [
            'title' => 'Add-ons by use',
            'singular' => 'Add-on',
            'fields' => ['key' => 'Code', 'name_bn' => 'Name (Bangla)', 'name_en' => 'Name (English)', 'price' => 'Monthly price each (৳)', 'free_units' => 'Free up to', 'basis' => 'How it is counted', 'enabled' => 'On'],
            'options' => ['basis' => ['peak' => 'Highest number in the month', 'prorate' => 'Only the days it was used (prorated)']],
            'help' => ['price' => 'On top of the plan fee, for each one above the free number.', 'free_units' => 'A number set on the plan wins over this one.'],
        ],
    ],

    'examples' => [
        ['name_bn' => 'অতিরিক্ত ব্যবহারকারী', 'name_en' => 'Extra user', 'price' => '30.00', 'free_units' => 2, 'basis' => 'peak', 'enabled' => false],
        ['name_bn' => 'অতিরিক্ত শাখা', 'name_en' => 'Extra outlet', 'price' => '150.00', 'free_units' => 1, 'basis' => 'peak', 'enabled' => false],
    ],

    'menu' => false,
];
