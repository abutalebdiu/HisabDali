<?php

// M05.02–M05.04 Plots (SRS R1 Part 3b): a plot is an asset of type "land"
// (M33.01), so this definition is a view of the assets table. Business
// panel /panel/plots (PG-A17 list, PG-A18 form, PG-A19 detail).
// Generated with: php artisan hisab:crud plots (through the owner's
// generator script), then hand-edited: area in the farmer's unit kept in
// শতাংশ (area_dec, FR-M05.02-03), the land type fields (M31.07), lease
// terms on the plot with the rent as a lease_due schedule (M05.03), borga
// share, the paper checklist (M05.04), "পুরনো মাপে" recompute and CSV
// export. The model is App\Models\Asset. Do not run "hisab:crud plots --force".

return [
    'model' => 'Asset',
    'shared_model' => true,
    'table' => 'assets',
    'route' => 'plots',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M05.02',
    'permission' => 'agri.farm.plot',
    'order_by' => ['code' => 'asc'],

    'fields' => [
        'code' => ['type' => 'code', 'max' => 20, 'form' => false, 'searchable' => true],
        'name' => ['type' => 'text', 'min' => 2, 'max' => 100, 'required' => true, 'searchable' => true],
        'area_value' => ['type' => 'quantity', 'required' => true],
        'area_unit' => ['type' => 'select', 'required' => true, 'options' => ['decimal', 'katha', 'bigha', 'acre', 'hectare', 'sqft'], 'default' => 'decimal'],
        'ownership' => ['type' => 'select', 'required' => true, 'options' => ['own', 'lease', 'borga'], 'default' => 'own'],
        'owner_party_id' => ['type' => 'relation', 'model' => 'Party', 'table' => 'parties', 'list' => false],
        'address' => ['type' => 'text', 'max' => 250, 'list' => false],
        'status' => ['type' => 'select', 'options' => ['active', 'archived'], 'form' => false, 'default' => 'active'],
    ],

    'labels' => [
        'bn' => [
            'title' => 'জমি',
            'singular' => 'জমি',
            'fields' => ['code' => 'কোড', 'name' => 'জমির নাম', 'area_value' => 'জমির পরিমাণ', 'area_unit' => 'একক', 'ownership' => 'কীভাবে আছে', 'owner_party_id' => 'জমির মালিক', 'address' => 'ঠিকানা', 'status' => 'অবস্থা'],
            'options' => [
                'area_unit' => ['decimal' => 'শতাংশ', 'katha' => 'কাঠা', 'bigha' => 'বিঘা', 'acre' => 'একর', 'hectare' => 'হেক্টর', 'sqft' => 'বর্গফুট'],
                'ownership' => ['own' => 'নিজের', 'lease' => 'লিজ নেওয়া', 'borga' => 'বর্গা নেওয়া'],
                'status' => ['active' => 'চালু', 'archived' => 'বন্ধ'],
            ],
        ],
        'en' => [
            'title' => 'Plots',
            'singular' => 'Plot',
            'fields' => ['code' => 'Code', 'name' => 'Plot name', 'area_value' => 'Area', 'area_unit' => 'Unit', 'ownership' => 'Held as', 'owner_party_id' => 'Landlord', 'address' => 'Address', 'status' => 'Status'],
            'options' => [
                'area_unit' => ['decimal' => 'Decimal', 'katha' => 'Katha', 'bigha' => 'Bigha', 'acre' => 'Acre', 'hectare' => 'Hectare', 'sqft' => 'Square feet'],
                'ownership' => ['own' => 'Own', 'lease' => 'Leased in', 'borga' => 'Borga (sharecropped)'],
                'status' => ['active' => 'Active', 'archived' => 'Archived'],
            ],
        ],
    ],

    'examples' => [
        ['name' => 'উত্তরের জমি', 'area_value' => '33', 'area_unit' => 'decimal', 'ownership' => 'own'],
        ['name' => 'পুকুর পাড়ের জমি', 'area_value' => '40', 'area_unit' => 'decimal', 'ownership' => 'own'],
    ],

    'menu' => false,
];
