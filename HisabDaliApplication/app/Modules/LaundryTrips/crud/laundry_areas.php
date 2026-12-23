<?php

// M43.04 Areas a laundry fetches clothes from and brings them to, with what that costs there; none at the start.
// Definition for: php artisan hisab:crud laundry_areas. Changed by hand after that: what is free from which sum, out
// of use instead of delete, the module and the permissions of trips. The money is taka here and paisa on a trip.

return [
    'model' => 'LaundryArea',
    'table' => 'laundry_areas',
    'route' => 'laundry_areas',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M43.04',
    'permission' => 'service.laundry.trip',
    'menu' => false,
    'order_by' => ['sort' => 'asc', 'name' => 'asc'],

    'fields' => [
        'name' => ['type' => 'text', 'max' => 100, 'required' => true, 'unique' => true, 'searchable' => true, 'help' => true],
        'fee' => ['type' => 'money_or_zero', 'required' => true, 'help' => true],
        'free_from' => ['type' => 'money', 'help' => true],
        'sort' => ['type' => 'integer', 'min' => 0, 'max' => 9999, 'required' => true, 'default' => 0, 'list' => false, 'help' => true],
        'active' => ['type' => 'boolean', 'default' => true],
    ],

    'labels' => [
        'bn' => [
            'title' => 'এলাকা ও আনা-নেওয়ার চার্জ',
            'singular' => 'এলাকা',
            'fields' => ['name' => 'এলাকার নাম', 'fee' => 'একবার যাওয়ার চার্জ (৳)', 'free_from' => 'কাপড়ের কত টাকা থেকে ফ্রি', 'sort' => 'তালিকায় ক্রম', 'active' => 'চালু'],
            'help' => ['name' => 'যেমন রোড ৫, বাজার পাড়া।', 'fee' => 'চার্জ না নিলে ০ লিখুন।', 'free_from' => 'কাপড়ের কাজের দাম এত বা এর বেশি হলে চার্জ লাগবে না। খালি রাখলে সব সময় চার্জ লাগবে।', 'sort' => 'ছোট সংখ্যা আগে আসে।'],
        ],
        'en' => [
            'title' => 'Areas and charges for fetching and bringing',
            'singular' => 'Area',
            'fields' => ['name' => 'Name of the area', 'fee' => 'Charge for one trip (৳)', 'free_from' => 'Free from this sum of the clothes', 'sort' => 'Order in the list', 'active' => 'In use'],
            'help' => ['name' => 'For example Road 5, Bazar Para.', 'fee' => 'Write 0 if you take nothing.', 'free_from' => 'If the work on the clothes costs this much or more, the trip is free. Left empty, the charge is always taken.', 'sort' => 'Smaller numbers come first.'],
        ],
    ],

    'examples' => [
        ['name' => 'বাজার পাড়া', 'fee' => 40, 'free_from' => 1000, 'sort' => 1],
        ['name' => 'রোড ৫', 'fee' => 60, 'free_from' => 1500, 'sort' => 2],
    ],
];
