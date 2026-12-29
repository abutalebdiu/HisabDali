<?php

// M69.02 Bookings of a hotel. Definition for: php artisan hisab:crud hotel_stays.
// Changed by hand after that (batch 41; keep when regenerating): only the list and the plain fields started here. A booking is a process: written by
// Support\Stays under a lock (rooms, nights), with an operation of the same id and prices copied night by night; money is read from the vouchers.

return [
    'model' => 'HotelStay',
    'table' => 'hotel_stays',
    'route' => 'hotel_stays',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M69.02',
    'permission' => 'service.hotel.booking',
    'menu' => false,
    'order_by' => ['arrive_on' => 'asc'],

    'fields' => [
        'arrive_on' => ['type' => 'date', 'required' => true],
        'leave_on' => ['type' => 'date', 'required' => true],
        'adults' => ['type' => 'integer', 'min' => 1, 'max' => 1000, 'default' => 1],
        'children' => ['type' => 'integer', 'min' => 0, 'max' => 1000, 'default' => 0],
        'agent_ref' => ['type' => 'text', 'max' => 60, 'searchable' => true, 'list' => false],
        'note' => ['type' => 'longtext', 'max' => 500, 'list' => false],
    ],

    'labels' => [
        'bn' => ['title' => 'বুকিং ও ক্যালেন্ডার', 'singular' => 'বুকিং', 'fields' => ['arrive_on' => 'কবে আসবেন', 'leave_on' => 'কবে যাবেন', 'adults' => 'বড় কত জন', 'children' => 'শিশু কত জন', 'agent_ref' => 'এজেন্টের বুকিং নম্বর', 'note' => 'নোট']],
        'en' => ['title' => 'Bookings and calendar', 'singular' => 'Booking', 'fields' => ['arrive_on' => 'Arrives on', 'leave_on' => 'Leaves on', 'adults' => 'Adults', 'children' => 'Children', 'agent_ref' => 'Booking number of the agent', 'note' => 'Note']],
    ],

    'examples' => [
        ['arrive_on' => '2027-01-24', 'leave_on' => '2027-01-26', 'adults' => 2, 'children' => 1, 'agent_ref' => null, 'note' => null],
        ['arrive_on' => '2027-01-28', 'leave_on' => '2027-01-29', 'adults' => 1, 'children' => 0, 'agent_ref' => 'AB-1234', 'note' => 'রাত ১০টার পরে আসবেন'],
    ],
];
