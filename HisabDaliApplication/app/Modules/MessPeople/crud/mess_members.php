<?php

// M54.01 Members of a mess (mess_members). Pages /panel/mess_members.
// Generated with: php artisan hisab:crud mess_members. Changed by hand after that (batch 33; keep when regenerating): the model stands in
// app/Modules/Mess (all parts of the mess read it), the table is made there too, name and mobile stand in the party (M10), Support\Members is
// the only writer, and coming, leaving, coming back, seat, login and many at once are steps of their own. Only with module M54.

return [
    'model' => 'MessMember',
    'table' => 'mess_members',
    'route' => 'mess_members',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M54.01',
    'permission' => 'home.mess.member',
    'menu' => false,
    'order_by' => ['joined_on' => 'desc'],

    'fields' => [
        'name' => ['type' => 'text', 'min' => 2, 'max' => 100, 'required' => true, 'searchable' => true],
        'mobile' => ['type' => 'text', 'max' => 20, 'help' => true],
        'joined_on' => ['type' => 'date', 'required' => true, 'help' => true],
        'seat_id' => ['type' => 'text', 'list' => false],
        'eats' => ['type' => 'boolean', 'default' => true],
        'sms_ok' => ['type' => 'boolean', 'list' => false, 'help' => true],
    ],

    'labels' => [
        'bn' => [
            'title' => 'মেসের সদস্য', 'singular' => 'সদস্য',
            'fields' => ['name' => 'নাম', 'mobile' => 'মোবাইল', 'joined_on' => 'কবে এসেছেন', 'seat_id' => 'সিট', 'eats' => 'মেসে খান', 'sms_ok' => 'হিসাব SMS-এ চান'],
            'help' => ['mobile' => 'না দিলেও চলবে। দিলে একই মানুষকে দুবার লেখা হবে না।', 'joined_on' => 'এই দিন থেকে মিল ও খরচের ভাগ ধরা হয়।', 'sms_ok' => 'সদস্য নিজে রাজি হলে তবেই টিক দিন।'],
        ],
        'en' => [
            'title' => 'Members of the mess', 'singular' => 'Member',
            'fields' => ['name' => 'Name', 'mobile' => 'Mobile', 'joined_on' => 'Came on', 'seat_id' => 'Seat', 'eats' => 'Eats in the mess', 'sms_ok' => 'Wants the account by SMS'],
            'help' => ['mobile' => 'Can be left empty. With it the same person is never written twice.', 'joined_on' => 'Meals and parts in the costs count from this day.', 'sms_ok' => 'Tick this only when the member agreed.'],
        ],
    ],

    'examples' => [
        ['name' => 'রফিক', 'joined_on' => '2026-11-01'],
        ['name' => 'করিম', 'joined_on' => '2026-11-01'],
    ],
];
