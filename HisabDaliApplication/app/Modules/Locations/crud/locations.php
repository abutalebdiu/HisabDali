<?php

// M03.01–M03.04, M03.08, M03.09 Locations (SRS R1 Part 2a §3.3, admin page PG-D06).
// Bangladesh from division down to village: divisions → districts →
// upazilas (upazila, thana, city corporation) → unions (union, pourashava,
// ward) → villages (village, mahalla). One table per level (lead's choice
// for MS1; the SRS has one "locations" table with a type column).
// Generated with: php artisan hisab:crud locations (this definition, the
// upazila level as the example). Hand-added after generating (keep when
// regenerating): one controller and one form for all five levels, browse by
// level with a breadcrumb, add a child under the open place, search across
// levels, merge / retire / restore in place of delete (M03.09), the JSON
// API for dependent drop-downs (M03.06), and the models of all five levels
// in app/Models (Division, District, Upazila, Union, Village).

return [
    'model' => 'Upazila',
    // Read by businesses, parties, unit conversions and later modules, so the models stay in app/Models.
    'shared_model' => true,
    'table' => 'upazilas',
    'route' => 'locations',
    'area' => 'admin',
    'module' => 'M03.02',
    'permission' => 'admin.location',
    'order_by' => ['name_bn' => 'asc'],

    'fields' => [
        // The place above: a district for an upazila (a division for a district, and so on).
        'district_id' => ['type' => 'relation', 'model' => 'District', 'table' => 'districts', 'required' => true, 'editable' => false],
        'type' => ['type' => 'select', 'required' => true, 'options' => ['upazila', 'thana', 'city_corporation'], 'default' => 'upazila'],
        // Must hold a Bangla letter; unique among active places under the same parent (BR-M03-02).
        'name_bn' => ['type' => 'text', 'max' => 100, 'required' => true, 'searchable' => true],
        'name_en' => ['type' => 'text', 'max' => 100, 'searchable' => true],
        // BBS geo code, digits only, starts with the parent's code (MSG-M03.01-06).
        'geo_code' => ['type' => 'code', 'max' => 20, 'searchable' => true, 'help' => true],
        // M03.08: centre point, optional, both or none; numeric(9,6) by hand.
        'lat' => ['type' => 'rate', 'list' => false, 'help' => true],
        'lng' => ['type' => 'rate', 'list' => false, 'help' => true],
        'valid_from' => ['type' => 'date', 'list' => false, 'help' => true],
        // Set by the merge / retire / restore buttons (M03.09), never by the form.
        'status' => ['type' => 'select', 'options' => ['active', 'merged', 'retired'], 'form' => false, 'default' => 'active'],
    ],

    'labels' => [
        'bn' => [
            'title' => 'জেলা, উপজেলা, ইউনিয়ন',
            'singular' => 'এলাকা',
            'fields' => [
                'district_id' => 'জেলা',
                'type' => 'ধরন',
                'name_bn' => 'নাম (বাংলা)',
                'name_en' => 'নাম (ইংরেজি)',
                'geo_code' => 'জিও কোড',
                'lat' => 'অক্ষাংশ',
                'lng' => 'দ্রাঘিমাংশ',
                'valid_from' => 'কবে থেকে চালু',
                'status' => 'অবস্থা',
            ],
            'options' => [
                'type' => ['upazila' => 'উপজেলা', 'thana' => 'থানা', 'city_corporation' => 'সিটি কর্পোরেশন'],
                'status' => ['active' => 'চালু', 'merged' => 'একত্র করা', 'retired' => 'বাতিল'],
            ],
            'help' => [
                'geo_code' => 'BBS-এর কোড, শুধু অঙ্ক। উপরের এলাকার কোড দিয়ে শুরু হবে।',
                'lat' => 'ঐচ্ছিক। এলাকার মাঝখানের অবস্থান, যেমন ২৩.৮৪৫৬০০।',
                'lng' => 'ঐচ্ছিক। অক্ষাংশ দিলে এটাও দিন, যেমন ৯০.২৫৭০০০।',
                'valid_from' => 'গেজেট অনুযায়ী যেদিন থেকে এলাকাটি চালু।',
            ],
        ],
        'en' => [
            'title' => 'Districts, upazilas, unions',
            'singular' => 'Place',
            'fields' => [
                'district_id' => 'District',
                'type' => 'Kind',
                'name_bn' => 'Name (Bangla)',
                'name_en' => 'Name (English)',
                'geo_code' => 'Geo code',
                'lat' => 'Latitude',
                'lng' => 'Longitude',
                'valid_from' => 'In force from',
                'status' => 'Status',
            ],
            'options' => [
                'type' => ['upazila' => 'Upazila', 'thana' => 'Thana', 'city_corporation' => 'City corporation'],
                'status' => ['active' => 'Active', 'merged' => 'Merged', 'retired' => 'Retired'],
            ],
            'help' => [
                'geo_code' => 'BBS code, digits only. Starts with the code of the place above.',
                'lat' => 'Optional. The centre of the place, for example 23.845600.',
                'lng' => 'Optional. Give it together with the latitude, for example 90.257000.',
                'valid_from' => 'The day the place starts, as in the gazette.',
            ],
        ],
    ],

    // Sample rows for the generated test.
    'examples' => [
        ['type' => 'upazila', 'name_bn' => 'সাভার', 'name_en' => 'Savar', 'geo_code' => '302672', 'lat' => '23.858300', 'lng' => '90.266700', 'valid_from' => '2000-01-01'],
        ['type' => 'upazila', 'name_bn' => 'ধামরাই', 'name_en' => 'Dhamrai', 'geo_code' => '302614', 'lat' => null, 'lng' => null, 'valid_from' => '2000-01-01'],
    ],
];
