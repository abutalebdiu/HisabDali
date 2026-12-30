<?php

// M84.01 Vehicles of customers of a garage (/panel/garage_vehicles). Definition for: php artisan hisab:crud garage_vehicles. Changed by
// hand after that (batch 47): written by Support\Vehicles (one key for a number, the owner and his days, the change log), the owner is
// picked or typed in the same form, gone away instead of delete, a page of its own with the earlier work.

return [
    'model' => 'GarageVehicle',
    'table' => 'garage_vehicles',
    'route' => 'garage_vehicles',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M84.01',
    'permission' => 'service.garage.vehicle',
    'menu' => false,
    'order_by' => ['updated_at' => 'desc'],

    'fields' => [
        'reg_no' => ['type' => 'text', 'max' => 40, 'searchable' => true, 'help' => true],
        'name' => ['type' => 'text', 'max' => 80, 'searchable' => true, 'help' => true],
        'kind' => ['type' => 'select', 'options' => ['motorcycle', 'cng', 'auto', 'car', 'micro', 'pickup', 'truck', 'bus', 'tractor', 'other'], 'required' => true, 'default' => 'motorcycle'],
        'model' => ['type' => 'text', 'max' => 80, 'searchable' => true],
        'year' => ['type' => 'integer', 'min' => 1950, 'max' => 2100, 'list' => false],
        'colour' => ['type' => 'text', 'max' => 30, 'list' => false],
        'driver' => ['type' => 'text', 'max' => 60, 'list' => false, 'help' => true],
        'note' => ['type' => 'longtext', 'max' => 500, 'list' => false],
        'state' => ['type' => 'select', 'options' => ['on', 'away'], 'default' => 'on', 'form' => false],
    ],

    'labels' => [
        'bn' => [
            'title' => 'গ্রাহকের গাড়ি',
            'singular' => 'গাড়ি',
            'fields' => ['reg_no' => 'গাড়ির নম্বর', 'name' => 'নিজের কথায় চেনার নাম', 'kind' => 'কোন ধরনের', 'model' => 'কোম্পানি ও মডেল', 'year' => 'কত সালের', 'colour' => 'রং', 'driver' => 'চালকের নাম', 'note' => 'নোট', 'state' => 'অবস্থা'],
            'help' => ['reg_no' => 'যেমন: ঢাকা মেট্রো-ল ১২-৩৪৫৬। নম্বর না থাকলে খালি রাখুন।', 'name' => 'নম্বর না থাকলে লিখুন, যেমন: সাদা পিকআপ, রহিম ভাই।', 'driver' => 'শুধু নাম। মোবাইল নম্বর লিখবেন না।'],
            'options' => ['kind' => ['motorcycle' => 'মোটরসাইকেল', 'cng' => 'সিএনজি', 'auto' => 'অটোরিকশা/ইজিবাইক', 'car' => 'প্রাইভেট কার', 'micro' => 'মাইক্রোবাস', 'pickup' => 'পিকআপ', 'truck' => 'ট্রাক', 'bus' => 'বাস', 'tractor' => 'ট্রাক্টর', 'other' => 'অন্য'], 'state' => ['on' => 'আসে', 'away' => 'আর আসে না']],
        ],
        'en' => [
            'title' => 'Customer vehicles',
            'singular' => 'Vehicle',
            'fields' => ['reg_no' => 'Registration number', 'name' => 'A name in your own words', 'kind' => 'Kind', 'model' => 'Make and model', 'year' => 'Year', 'colour' => 'Colour', 'driver' => 'Name of the driver', 'note' => 'Note', 'state' => 'State'],
            'help' => ['reg_no' => 'For example: Dhaka Metro-LA 12-3456. Leave it empty when there is no number.', 'name' => 'Write one when there is no number, for example: white pickup, Rahim.', 'driver' => 'Only the name. No mobile number, please.'],
            'options' => ['kind' => ['motorcycle' => 'Motorcycle', 'cng' => 'CNG', 'auto' => 'Auto-rickshaw/easy bike', 'car' => 'Car', 'micro' => 'Microbus', 'pickup' => 'Pickup', 'truck' => 'Truck', 'bus' => 'Bus', 'tractor' => 'Tractor', 'other' => 'Other'], 'state' => ['on' => 'Comes here', 'away' => 'Comes no more']],
        ],
    ],

    'examples' => [
        ['reg_no' => 'ঢাকা মেট্রো-ল ১২-৩৪৫৬', 'kind' => 'motorcycle', 'model' => 'Honda CB Shine'],
        ['name' => 'সাদা পিকআপ, নমুনা', 'kind' => 'pickup'],
    ],
];
