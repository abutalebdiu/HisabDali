<?php

// M50.05 Notices of a building (flat_notices). Pages /panel/flat_notices.
// Generated with: php artisan hisab:crud flat_notices. Changed by hand after that (batch 31; keep when regenerating): Support\Notices is the only
// writer, a notice is taken down and not deleted, a block is chosen from those of the flats, the page of one notice with paper, words to copy and
// SMS, and beside it the reminders of dues (Support\Reminders) and the monthly accounts (Support\MonthAccounts). Only with module M50.

return [
    'model' => 'FlatNotice',
    'table' => 'flat_notices',
    'route' => 'flat_notices',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M50.05',
    'permission' => 'community.building.notice',
    'menu' => false,
    'order_by' => ['from_on' => 'desc'],

    'fields' => [
        'title' => ['type' => 'text', 'min' => 3, 'max' => 120, 'required' => true, 'searchable' => true, 'help' => true],
        'body' => ['type' => 'longtext', 'max' => 2000, 'required' => true, 'list' => false, 'searchable' => true],
        'audience' => ['type' => 'select', 'options' => ['all', 'owners', 'tenants', 'block', 'owing'], 'required' => true, 'default' => 'all', 'help' => true],
        'block' => ['type' => 'text', 'max' => 40, 'list' => false],
        'from_on' => ['type' => 'date', 'required' => true],
        'until_on' => ['type' => 'date', 'help' => true],
    ],

    'labels' => [
        'bn' => [
            'title' => 'নোটিশ', 'singular' => 'নোটিশ',
            'fields' => ['title' => 'শিরোনাম', 'body' => 'নোটিশের কথা', 'audience' => 'কাদের জন্য', 'block' => 'কোন ভবন বা ব্লক', 'from_on' => 'কবে থেকে', 'until_on' => 'কবে পর্যন্ত'],
            'options' => ['audience' => ['all' => 'সবাই', 'owners' => 'শুধু মালিক', 'tenants' => 'শুধু ভাড়াটিয়া', 'block' => 'এক ভবন বা ব্লকের সবাই', 'owing' => 'যেসব ফ্ল্যাটের বাকি আছে']],
            'help' => ['title' => 'যেমন: শুক্রবার পানি থাকবে না', 'audience' => 'SMS পাঠালে এঁদের কাছেই যাবে।', 'until_on' => 'শেষ দিন না থাকলে খালি রাখুন।'],
        ],
        'en' => [
            'title' => 'Notices', 'singular' => 'Notice',
            'fields' => ['title' => 'Title', 'body' => 'Words of the notice', 'audience' => 'For whom', 'block' => 'Which building or block', 'from_on' => 'From', 'until_on' => 'Until'],
            'options' => ['audience' => ['all' => 'Everybody', 'owners' => 'Owners only', 'tenants' => 'Tenants only', 'block' => 'Everybody of one building or block', 'owing' => 'Flats that owe something']],
            'help' => ['title' => 'For example: no water on Friday', 'audience' => 'An SMS goes to these people.', 'until_on' => 'Leave it empty when there is no last day.'],
        ],
    ],

    'examples' => [
        ['title' => 'শুক্রবার পানি থাকবে না', 'body' => 'ট্যাংক পরিষ্কার করা হবে।', 'audience' => 'all', 'from_on' => '2026-12-25'],
        ['title' => 'লিফটের সার্ভিসিং', 'body' => 'সকাল ১০টা থেকে ১২টা লিফট বন্ধ থাকবে।', 'audience' => 'owners', 'from_on' => '2026-12-26'],
    ],
];
