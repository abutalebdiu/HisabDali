<?php

// M40.04 Vehicles that are charged at the garage at night (/panel/charging/vehicles), each with
// the customer it belongs to, or a vehicle of the business itself. Generated with:
// php artisan hisab:crud charging_vehicles. Hand-added after generating (keep when regenerating):
// the customer found or made by mobile (GarageVehicles), a vehicle of the business (asset_id, no
// bill), "is not here any more" instead of delete, the pages under /panel/charging, its charges.
// Added by hand (batch 26).

return [
    'model' => 'ChargingVehicle',
    'table' => 'charging_vehicles',
    'route' => 'charging_vehicles',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M40.04',
    'permission' => 'transport.charging',
    'order_by' => ['name' => 'asc'],

    'fields' => [
        'name' => ['type' => 'text', 'min' => 1, 'max' => 80, 'required' => true, 'searchable' => true],
        'kind' => ['type' => 'select', 'options' => ['easybike', 'auto', 'erickshaw', 'van', 'other'], 'required' => true, 'default' => 'easybike'],
        'party_id' => ['type' => 'relation', 'model' => 'Party', 'table' => 'parties', 'label' => 'name'],
        'bill_by' => ['type' => 'select', 'options' => ['charge', 'unit', 'month'], 'required' => true, 'default' => 'charge'],
        'batteries' => ['type' => 'integer', 'min' => 1, 'max' => 50, 'list' => false],
        'regular' => ['type' => 'boolean', 'default' => true],
        'note' => ['type' => 'text', 'max' => 200, 'list' => false],
    ],

    'labels' => [
        'bn' => [
            'title' => 'গ্যারেজের গাড়ি',
            'singular' => 'গাড়ি',
            'fields' => ['name' => 'গাড়ির নাম বা নম্বর', 'kind' => 'ধরন', 'party_id' => 'গ্রাহক', 'bill_by' => 'কিসের হিসাবে টাকা', 'batteries' => 'কয় সেট ব্যাটারি', 'regular' => 'রোজ আসে', 'note' => 'নোট'],
            'options' => [
                'kind' => ['auto' => 'ব্যাটারি অটোরিকশা', 'easybike' => 'ইজিবাইক', 'erickshaw' => 'ব্যাটারি রিকশা', 'van' => 'ব্যাটারি ভ্যান', 'other' => 'অন্য গাড়ি'],
                'bill_by' => ['charge' => 'প্রতি চার্জ', 'unit' => 'ইউনিট মেপে', 'month' => 'মাসিক'],
            ],
        ],
        'en' => [
            'title' => 'Vehicles of the garage',
            'singular' => 'Vehicle',
            'fields' => ['name' => 'Name or number', 'kind' => 'Kind', 'party_id' => 'Customer', 'bill_by' => 'Charged by', 'batteries' => 'Battery sets', 'regular' => 'Comes every night', 'note' => 'Note'],
            'options' => [
                'kind' => ['auto' => 'Battery auto-rickshaw', 'easybike' => 'Easy bike', 'erickshaw' => 'Battery rickshaw', 'van' => 'Battery van', 'other' => 'Another vehicle'],
                'bill_by' => ['charge' => 'By the charge', 'unit' => 'By the unit', 'month' => 'By the month'],
            ],
        ],
    ],

    'examples' => [
        ['name' => 'লাল ইজিবাইক', 'kind' => 'easybike', 'bill_by' => 'charge', 'regular' => true],
        ['name' => 'নীল অটো', 'kind' => 'auto', 'bill_by' => 'month', 'regular' => true],
    ],

    'menu' => false,
];
