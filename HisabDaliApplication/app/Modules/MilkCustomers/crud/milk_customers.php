<?php

// M58.05 The people who take milk every day.
// Generated with: php artisan hisab:crud milk_customers. Changed by hand after that (batch 36; keep when regenerating): the person is
// party_id (unique in the farm, chosen or a new name), Support\Customers is the only writer, the list stands in the order of the round
// with the price and what is owed, and the page of a customer (prices from a day on, days without milk, bills) is written by hand.

return [
    'model' => 'MilkCustomer',
    'table' => 'milk_customers',
    'route' => 'milk_customers',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M58.05',
    'permission' => 'agri.livestock.milk',
    'menu' => false,
    'order_by' => ['round_no' => 'asc'],

    'fields' => [
        'kind' => ['type' => 'select', 'options' => ['house', 'shop', 'collector', 'other']],
        'morning_litre' => ['type' => 'quantity', 'max' => 2000],
        'evening_litre' => ['type' => 'quantity', 'max' => 2000],
        'round_no' => ['type' => 'integer', 'min' => 1, 'max' => 9999],
        'starts_on' => ['type' => 'date'],
        'stopped_on' => ['type' => 'date', 'list' => false],
        'note' => ['type' => 'text', 'max' => 200, 'list' => false, 'searchable' => true],
    ],

    'labels' => [
        'bn' => ['title' => 'দুধের গ্রাহক', 'singular' => 'গ্রাহক', 'fields' => ['kind' => 'কেমন গ্রাহক', 'morning_litre' => 'সকালে কত লিটার', 'evening_litre' => 'বিকালে কত লিটার', 'round_no' => 'রোজের পথে কত নম্বরে', 'starts_on' => 'কবে থেকে নেন', 'stopped_on' => 'কবে থেকে আর নেন না', 'note' => 'নোট'],
            'options' => ['kind' => ['house' => 'বাসা', 'shop' => 'মিষ্টির দোকান', 'collector' => 'দুধ সংগ্রহকারী', 'other' => 'অন্য']]],
        'en' => ['title' => 'Milk customers', 'singular' => 'Customer', 'fields' => ['kind' => 'Kind of customer', 'morning_litre' => 'Litres in the morning', 'evening_litre' => 'Litres in the evening', 'round_no' => 'Place on the round', 'starts_on' => 'Takes milk since', 'stopped_on' => 'No more milk from', 'note' => 'Note'],
            'options' => ['kind' => ['house' => 'House', 'shop' => 'Sweet shop', 'collector' => 'Milk collector', 'other' => 'Other']]],
    ],

    'examples' => [
        ['kind' => 'house', 'morning_litre' => 1, 'round_no' => 1],
        ['kind' => 'shop', 'morning_litre' => 10, 'evening_litre' => 8, 'round_no' => 2],
    ],
];
