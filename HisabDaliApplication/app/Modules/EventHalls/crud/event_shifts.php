<?php

// M68.01 The shifts of a day in which a hall is given. Definition for: php artisan hisab:crud event_shifts.
// Changed by hand after that (batch 40; keep when regenerating): written by Support\Shifts, no page of its own for the list (it stands under
// the halls), the usual names at one press, hours typed as HH:MM, a used shift is switched off instead of deleted.

return [
    'model' => 'EventShift',
    'table' => 'event_shifts',
    'route' => 'event_shifts',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M68.01',
    'permission' => 'service.events.package',
    'menu' => false,
    'order_by' => ['sort' => 'asc'],

    'fields' => [
        'name' => ['type' => 'text', 'max' => 40, 'required' => true, 'searchable' => true],
        'from_time' => ['type' => 'text', 'max' => 5],
        'to_time' => ['type' => 'text', 'max' => 5, 'help' => true],
        'whole_day' => ['type' => 'boolean', 'default' => false, 'help' => true],
        'sort' => ['type' => 'integer', 'min' => 0, 'max' => 9999, 'default' => 0, 'list' => false],
        'is_active' => ['type' => 'boolean', 'default' => true],
    ],

    'labels' => [
        'bn' => ['title' => 'শিফট', 'singular' => 'শিফট', 'fields' => ['name' => 'শিফটের নাম', 'from_time' => 'কখন শুরু', 'to_time' => 'কখন শেষ', 'whole_day' => 'সারাদিন', 'sort' => 'তালিকায় কত নম্বরে', 'is_active' => 'চালু'],
            'help' => ['to_time' => 'রাত ১২টার পরের সময় লিখলে পরের দিন ধরা হয়।', 'whole_day' => 'সারাদিনের বুকিং থাকলে সেদিন ওই হলে আর কোনো শিফট নেওয়া যায় না।']],
        'en' => ['title' => 'Shifts', 'singular' => 'Shift', 'fields' => ['name' => 'Name of the shift', 'from_time' => 'From', 'to_time' => 'To', 'whole_day' => 'The whole day', 'sort' => 'Place in the list', 'is_active' => 'In use'],
            'help' => ['to_time' => 'An hour past midnight counts to the next day.', 'whole_day' => 'With a booking of the whole day no other shift of that hall can be taken that day.']],
    ],

    'examples' => [
        ['name' => 'দুপুর', 'from_time' => '11:00', 'to_time' => '16:00', 'whole_day' => false, 'sort' => 1, 'is_active' => true],
        ['name' => 'রাত', 'from_time' => '18:00', 'to_time' => '23:30', 'whole_day' => false, 'sort' => 2, 'is_active' => true],
    ],
];
