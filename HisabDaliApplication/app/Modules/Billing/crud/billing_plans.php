<?php

// M32.01 Plans: price, what each plan includes (entitlement) and who may take
// it. Generated with: php artisan hisab:crud billing_plans (by /tmp/w/gen.php
// in the build box, which runs the same builder and stubs).
// Hand-added after generating (keep when regenerating): price kept in paisa;
// module_mode + module_keys (which modules a plan opens), blocked_parts
// (sub-modules left out), included (free units per add-on meter: people,
// outlets, vehicles), business_types (who may take the plan); archive and
// restore in place of delete; every change audited; owners told when a price
// changes. The starting four plans are written by the migration.

return [
    'model' => 'BillingPlan',
    'table' => 'billing_plans',
    'route' => 'billing_plans',
    'area' => 'admin',
    'module' => 'M32.01',
    'permission' => 'admin.billing.plan',
    'order_by' => ['sort' => 'asc'],

    'fields' => [
        'key' => ['type' => 'code', 'max' => 30, 'required' => true, 'unique' => true, 'editable' => false, 'searchable' => true, 'help' => true],
        'name_bn' => ['type' => 'text', 'max' => 30, 'required' => true, 'searchable' => true],
        'name_en' => ['type' => 'text', 'max' => 30, 'required' => true, 'searchable' => true],
        'price' => ['type' => 'money_or_zero', 'required' => true, 'help' => true],
        'note_bn' => ['type' => 'text', 'max' => 200, 'required' => false, 'list' => false],
        'note_en' => ['type' => 'text', 'max' => 200, 'required' => false, 'list' => false],
        'module_mode' => ['type' => 'select', 'options' => ['all', 'list'], 'required' => true, 'default' => 'all', 'list' => false],
        'sort' => ['type' => 'integer', 'min' => 0, 'max' => 999, 'required' => true, 'default' => 0, 'list' => false],
    ],

    'labels' => [
        'bn' => [
            'title' => 'প্ল্যান',
            'singular' => 'প্ল্যান',
            'fields' => ['key' => 'কোড', 'name_bn' => 'নাম (বাংলা)', 'name_en' => 'নাম (ইংরেজি)', 'price' => 'মাসিক ফি (৳)', 'note_bn' => 'কার জন্য (বাংলা)', 'note_en' => 'কার জন্য (ইংরেজি)', 'module_mode' => 'কোন মডিউল খোলা', 'sort' => 'ক্রম'],
            'options' => ['module_mode' => ['all' => 'সব মডিউল', 'list' => 'শুধু বেছে নেওয়া মডিউল']],
            'help' => ['key' => 'ছোট হাতের ইংরেজি অক্ষর, সংখ্যা ও _; পরে বদলানো যায় না।', 'price' => 'প্রতি ব্যবসা প্রতি মাসে। বিনামূল্যে হলে ০। নতুন দাম পরের ইনভয়েস থেকে খাটবে।'],
        ],
        'en' => [
            'title' => 'Plans',
            'singular' => 'Plan',
            'fields' => ['key' => 'Code', 'name_bn' => 'Name (Bangla)', 'name_en' => 'Name (English)', 'price' => 'Monthly fee (৳)', 'note_bn' => 'Who it is for (Bangla)', 'note_en' => 'Who it is for (English)', 'module_mode' => 'Open modules', 'sort' => 'Order'],
            'options' => ['module_mode' => ['all' => 'Every module', 'list' => 'Only the chosen modules']],
            'help' => ['key' => 'Lower-case letters, digits and _; cannot be changed later.', 'price' => 'Per business per month. 0 for a free plan. A new price counts from the next invoice.'],
        ],
    ],

    'examples' => [
        ['key' => 'dealer', 'name_bn' => 'ডিলার', 'name_en' => 'Dealer', 'price' => '499.00', 'module_mode' => 'all', 'sort' => 50],
        ['key' => 'school', 'name_bn' => 'স্কুল', 'name_en' => 'School', 'price' => '0', 'module_mode' => 'all', 'sort' => 60],
    ],

    'menu' => false,
];
