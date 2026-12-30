<?php

// M81.16 Yearly contracts a provider of services offers (service_plans): "4
// visits a year for one AC". Pages /panel/service_plans. Business panel,
// module M81. Batch 48. Generated with: php artisan hisab:crud service_plans.
// Hand-added after generating (keep when regenerating): the service and its
// option from what the provider offers, money in paisa, a price from so many
// units on, words of each visit line by line, draft/on/off with the gate of
// providers and the limits of the admin, an admin's stop, off instead of
// delete once somebody asked for it, permission commerce.service.plan.manage
// on every write, the model in ServicePlans\Models.

return [
    'model' => 'ServicePlan',
    'table' => 'service_plans',
    'route' => 'service_plans',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M81.16',
    'permission' => 'commerce.service.plan',
    'order_by' => ['name' => 'asc'],

    'fields' => [
        'name' => ['type' => 'text', 'min' => 2, 'max' => 80, 'required' => true, 'searchable' => true],
        'service' => ['type' => 'text', 'max' => 80, 'required' => true, 'list' => false],
        'work' => ['type' => 'longtext', 'max' => 1000, 'required' => true, 'list' => false],
        'not_included' => ['type' => 'longtext', 'max' => 500, 'list' => false],
        'months' => ['type' => 'integer', 'min' => 1, 'max' => 36, 'required' => true],
        'visits' => ['type' => 'integer', 'min' => 1, 'max' => 52, 'required' => true],
        'price' => ['type' => 'money', 'required' => true],
        'tier_from' => ['type' => 'integer', 'min' => 2, 'max' => 500, 'list' => false],
        'tier_price' => ['type' => 'money', 'list' => false],
        'pay_parts' => ['type' => 'integer', 'min' => 1, 'max' => 36, 'list' => false],
        'callouts' => ['type' => 'integer', 'min' => 0, 'max' => 52, 'list' => false],
        'labour_percent' => ['type' => 'percent', 'list' => false],
        'parts_percent' => ['type' => 'percent', 'list' => false],
        'state' => ['type' => 'select', 'options' => ['draft', 'on', 'off'], 'required' => true, 'default' => 'draft'],
    ],

    'labels' => [
        'bn' => [
            'title' => 'বার্ষিক চুক্তির প্যাকেজ',
            'singular' => 'প্যাকেজ',
            'fields' => [
                'name' => 'প্যাকেজের নাম', 'service' => 'কোন সেবার জন্য', 'work' => 'প্রতি ভিজিটে কী কী করবেন', 'not_included' => 'কী কী এর মধ্যে নেই', 'months' => 'কত মাসের চুক্তি', 'visits' => 'মোট কতবার যাবেন',
                'price' => 'একটার জন্য পুরো চুক্তির দাম', 'tier_from' => 'কয়টা থেকে অন্য দাম', 'tier_price' => 'তখন একটার দাম', 'pay_parts' => 'কয় ভাগে টাকা দেওয়া যাবে', 'callouts' => 'মাঝে সমস্যা হলে বিনা খরচে কতবার যাবেন',
                'labour_percent' => 'অন্য কাজের মজুরিতে ছাড় (%)', 'parts_percent' => 'পার্টসে ছাড় (%)', 'state' => 'অবস্থা',
            ],
            'options' => ['state' => ['draft' => 'খসড়া', 'on' => 'চালু', 'off' => 'বন্ধ']],
            'help' => [
                'name' => 'যেমন: এসির সারা বছরের দেখাশোনা',
                'work' => 'এক লাইনে একটা কাজ লিখুন।',
                'not_included' => 'যেমন: গ্যাস, পার্টস। আগে লেখা থাকলে পরে কথা কাটাকাটি হয় না।',
                'price' => 'একটা এসি বা একটা মেশিনের জন্য, সব ভিজিট মিলিয়ে।',
                'tier_from' => 'বেশি নিলে দাম কম হলে লিখুন। না হলে খালি রাখুন।',
                'pay_parts' => 'খালি বা ১ মানে একবারে।',
                'callouts' => 'না গেলে খালি রাখুন।',
            ],
        ],
        'en' => [
            'title' => 'Packages for yearly contracts',
            'singular' => 'Package',
            'fields' => [
                'name' => 'Name of the package', 'service' => 'For which service', 'work' => 'What you do at each visit', 'not_included' => 'What is not in it', 'months' => 'Months of the contract', 'visits' => 'Visits in all',
                'price' => 'Price of the whole contract for one unit', 'tier_from' => 'Another price from how many units', 'tier_price' => 'Price for one unit then', 'pay_parts' => 'Can be paid in how many parts', 'callouts' => 'Free call-outs in between',
                'labour_percent' => 'Off labour of other work (%)', 'parts_percent' => 'Off parts (%)', 'state' => 'State',
            ],
            'options' => ['state' => ['draft' => 'Draft', 'on' => 'On', 'off' => 'Off']],
            'help' => [
                'name' => 'For example: AC care for the whole year',
                'work' => 'One job on each line.',
                'not_included' => 'For example: gas, parts. Written first, it saves an argument later.',
                'price' => 'For one AC or one machine, all visits together.',
                'tier_from' => 'Only if more units cost less for each. Otherwise leave it empty.',
                'pay_parts' => 'Empty or 1 means all at once.',
                'callouts' => 'Leave it empty if there are none.',
            ],
        ],
    ],
    'examples' => [
        ['name' => 'নমুনা: এসির সারা বছরের দেখাশোনা', 'service' => '', 'work' => 'ফিল্টার ধোয়া', 'months' => '12', 'visits' => '4', 'price' => '2000', 'state' => 'draft'],
        ['name' => 'নমুনা: পানির ফিল্টারের দেখাশোনা', 'service' => '', 'work' => 'ফিল্টার বদল', 'months' => '6', 'visits' => '2', 'price' => '900', 'state' => 'draft'],
    ],

    'menu' => false, // the entry stands in App\Support\Panel\PanelMenu
];
