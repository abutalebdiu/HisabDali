<?php

// M04.03 Unit conversions (SRS R1 Part 2a M04.03, Part 1 §5.3 "unit_conversions").
// How much one মণ, বিঘা, কাঠা, হালি ... is in its dimension's base unit
// (কেজি, শতাংশ, পিস ...). Admin page PG-D09: values for the whole country
// (platform) and for one district or upazila (location). Businesses set
// their own value in the panel (page "এককের মাপ", owner only) and an item's
// bag size stays on the product form.
// Generated with: php artisan hisab:crud unit_conversions. Hand-added after
// generating (keep when regenerating): a value is never edited or deleted;
// "নতুন মাপ" adds a row with a later valid_from (FR-M04.03-04), the show page
// lists the history, the guard ranges come from config/hisabdali.php, the
// target unit is always the base unit of the unit's dimension, the district
// is picked from the 64 districts, and the business / item columns.

return [
    'model' => 'UnitConversion',
    // Read by products, sales, plots and the business panel, so the model stays in app/Models.
    'shared_model' => true,
    'table' => 'unit_conversions',
    'route' => 'unit_conversions',
    'area' => 'admin',
    'module' => 'M04.03',
    'permission' => 'admin.master_data',
    'order_by' => ['valid_from' => 'desc'],

    'fields' => [
        // A unit that is not the base of its dimension (মণ, বিঘা ...); package units are set per item.
        'from_unit_id' => ['type' => 'relation', 'model' => 'Unit', 'table' => 'units', 'required' => true, 'help' => true],
        // numeric(18,6) in the SRS; 1 from unit = factor × base unit.
        'factor' => ['type' => 'rate', 'required' => true, 'help' => true],
        // Admin: whole country or one area. Business and item rows come from the panel and the product form.
        'scope' => ['type' => 'select', 'required' => true, 'options' => ['platform', 'location'], 'default' => 'platform', 'help' => true],
        // Needed for an area value. A district key until the M03 locations table exists.
        'district' => ['type' => 'code', 'max' => 30, 'help' => true, 'searchable' => true],
        // Leave empty for the whole district.
        'upazila' => ['type' => 'text', 'max' => 60, 'help' => true, 'list' => false, 'searchable' => true],
        'valid_from' => ['type' => 'date', 'required' => true, 'help' => true],
    ],

    'labels' => [
        'bn' => [
            'title' => 'একক বদলের মাপ',
            'singular' => 'মাপ',
            'fields' => [
                'from_unit_id' => 'একক',
                'factor' => 'কত মূল একক',
                'scope' => 'কার জন্য',
                'district' => 'জেলা',
                'upazila' => 'উপজেলা',
                'valid_from' => 'কবে থেকে',
            ],
            'options' => [
                'scope' => ['platform' => 'সারা দেশ', 'location' => 'একটি এলাকা'],
            ],
            'help' => [
                'from_unit_id' => 'যে এককের মাপ বসাবেন, যেমন মণ বা বিঘা। মূল একক (কেজি, শতাংশ) আর বস্তা/প্যাকেট এখানে নেই।',
                'factor' => '১ এককে কত মূল একক, যেমন ১ মণ = ৪০ কেজি হলে ৪০ লিখুন।',
                'scope' => 'সারা দেশের জন্য, নাকি একটি জেলা বা উপজেলার জন্য।',
                'district' => 'এলাকার মাপ হলে জেলা বাছুন।',
                'upazila' => 'খালি রাখলে পুরো জেলার জন্য।',
                'valid_from' => 'এই দিন থেকে নতুন হিসাবে এই মাপ চলবে। আগের লেনদেনে পুরনো মাপই থাকবে।',
            ],
        ],
        'en' => [
            'title' => 'Unit conversions',
            'singular' => 'Conversion',
            'fields' => [
                'from_unit_id' => 'Unit',
                'factor' => 'How many base units',
                'scope' => 'For',
                'district' => 'District',
                'upazila' => 'Upazila',
                'valid_from' => 'From',
            ],
            'options' => [
                'scope' => ['platform' => 'Whole country', 'location' => 'One area'],
            ],
            'help' => [
                'from_unit_id' => 'The unit to set, for example maund or bigha. Base units (kg, decimal) and bag/packet are not listed here.',
                'factor' => 'How many base units make one, for example 40 if 1 maund = 40 kg.',
                'scope' => 'For the whole country, or for one district or upazila.',
                'district' => 'Pick the district for an area value.',
                'upazila' => 'Leave empty for the whole district.',
                'valid_from' => 'New entries use this value from this day. Earlier entries keep the old value.',
            ],
        ],
    ],

    // Sample rows for the generated test (SRS Part 1 "Units and conversions", BR-M04.03-01).
    'examples' => [
        ['factor' => '40', 'scope' => 'platform', 'district' => null, 'upazila' => null, 'valid_from' => '2000-01-01'],
        ['factor' => '33', 'scope' => 'location', 'district' => 'dhaka', 'upazila' => 'সাভার', 'valid_from' => '2026-12-01'],
    ],
];
