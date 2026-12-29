<?php

// M68.01 Bookings of events. Definition for: php artisan hisab:crud event_bookings.
// Changed by hand after that (batch 40; keep when regenerating): only the list and the plain fields started here. A booking is a process: written by
// Support\Bookings under a lock (hall, day, shift), with an operation of the same id, copied prices, and money that is read from the vouchers.

return [
    'model' => 'EventBooking',
    'table' => 'event_bookings',
    'route' => 'event_bookings',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M68.01',
    'permission' => 'service.events.booking',
    'menu' => false,
    'order_by' => ['event_on' => 'asc'],

    'fields' => [
        'title' => ['type' => 'text', 'max' => 120, 'required' => true, 'searchable' => true],
        'event_on' => ['type' => 'date', 'required' => true, 'list' => true],
        'guests' => ['type' => 'integer', 'min' => 0, 'max' => 100000, 'list' => true],
        'held_until' => ['type' => 'date', 'help' => true],
        'note' => ['type' => 'longtext', 'max' => 500, 'list' => false],
    ],

    'labels' => [
        'bn' => [
            'title' => 'ক্যালেন্ডার ও বুকিং', 'singular' => 'বুকিং',
            'fields' => ['title' => 'কিসের অনুষ্ঠান', 'event_on' => 'অনুষ্ঠানের দিন', 'guests' => 'কত অতিথি আসবেন', 'held_until' => 'কত তারিখ পর্যন্ত ধরে রাখবেন', 'note' => 'নোট'],
            'help' => ['held_until' => 'এর মধ্যে পাকা না হলে তারিখটা আবার খালি হয়ে যায়।'],
        ],
        'en' => [
            'title' => 'Calendar and bookings', 'singular' => 'Booking',
            'fields' => ['title' => 'What event', 'event_on' => 'Day of the event', 'guests' => 'Guests expected', 'held_until' => 'Hold the date until', 'note' => 'Note'],
            'help' => ['held_until' => 'If it is not booked by then, the date is free again.'],
        ],
    ],

    'examples' => [
        ['title' => 'হাসান সাহেবের মেয়ের বিয়ে', 'event_on' => '2027-02-12', 'guests' => 350, 'held_until' => null, 'note' => null],
        ['title' => 'নববর্ষের মিলাদ', 'event_on' => '2027-02-14', 'guests' => 120, 'held_until' => '2027-01-20', 'note' => null],
    ],
];
