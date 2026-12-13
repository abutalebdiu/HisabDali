<?php

// M13.14 Utility meters (মিটার) of one business: electricity, gas and water
// meters and their sub-meters for shops, flats or rooms (SRS R1 Part 7 §7.5;
// pages /panel/meters). Business panel, accounts area.
// Generated with: php artisan hisab:crud meters. Hand-added after generating
// (keep when regenerating): readings and prepaid recharges in
// meter_readings (MeterReadings service; a recharge is an ordinary `expense`
// EX voucher through the engine), the sub-meter tree (depth 2, same
// utility), the unit allowed by utility, the link to one variable M13.13 bill
// (the estimate becomes that bill's amount suggestion), money in paisa,
// switch off instead of delete.

return [
    'model' => 'Meter',
    'table' => 'meters',
    'route' => 'meters',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M13.14',
    'permission' => 'core.ledger.meter',
    'order_by' => ['name' => 'asc'],

    'fields' => [
        'name' => ['type' => 'text', 'min' => 2, 'max' => 80, 'required' => true, 'searchable' => true],
        'utility' => ['type' => 'select', 'options' => ['electricity', 'gas', 'water'], 'required' => true, 'default' => 'electricity'],
        'meter_no' => ['type' => 'text', 'max' => 30, 'searchable' => true],
        'kind' => ['type' => 'select', 'options' => ['postpaid', 'prepaid'], 'required' => true, 'default' => 'postpaid'],
        'parent_meter_id' => ['type' => 'relation', 'model' => 'Meter', 'table' => 'meters', 'label' => 'name', 'list' => false],
        'unit' => ['type' => 'select', 'options' => ['kwh', 'm3', 'litre'], 'required' => true, 'default' => 'kwh'],
        'unit_price' => ['type' => 'rate'],
        'fixed_charge' => ['type' => 'money_or_zero', 'list' => false],
        'vat_percent' => ['type' => 'percent', 'list' => false],
        'recurring_bill_id' => ['type' => 'relation', 'model' => 'RecurringBill', 'table' => 'recurring_bills', 'label' => 'name', 'list' => false],
        'active' => ['type' => 'boolean', 'default' => true],
    ],

    'labels' => [
        'bn' => [
            'title' => 'মিটার',
            'singular' => 'মিটার',
            'fields' => [
                'name' => 'মিটারের নাম',
                'utility' => 'কিসের',
                'meter_no' => 'মিটার নম্বর',
                'kind' => 'ধরন',
                'parent_meter_id' => 'মূল মিটার',
                'unit' => 'একক',
                'unit_price' => 'প্রতি এককের দাম',
                'fixed_charge' => 'মাসিক স্থির খরচ',
                'vat_percent' => 'ভ্যাট %',
                'recurring_bill_id' => 'কোন বিলের সাথে',
                'active' => 'চালু',
            ],
            'options' => [
                'utility' => ['electricity' => 'বিদ্যুৎ', 'gas' => 'গ্যাস', 'water' => 'পানি'],
                'kind' => ['postpaid' => 'পোস্টপেইড (মাস শেষে বিল)', 'prepaid' => 'প্রিপেইড (আগে রিচার্জ)'],
                'unit' => ['kwh' => 'কিলোওয়াট-ঘণ্টা (ইউনিট)', 'm3' => 'ঘনমিটার', 'litre' => 'লিটার'],
            ],
        ],
        'en' => [
            'title' => 'Meters',
            'singular' => 'Meter',
            'fields' => [
                'name' => 'Meter name',
                'utility' => 'Utility',
                'meter_no' => 'Meter no.',
                'kind' => 'Kind',
                'parent_meter_id' => 'Main meter',
                'unit' => 'Unit',
                'unit_price' => 'Price per unit',
                'fixed_charge' => 'Fixed monthly charge',
                'vat_percent' => 'VAT %',
                'recurring_bill_id' => 'Linked bill',
                'active' => 'Active',
            ],
            'options' => [
                'utility' => ['electricity' => 'Electricity', 'gas' => 'Gas', 'water' => 'Water'],
                'kind' => ['postpaid' => 'Postpaid (bill after use)', 'prepaid' => 'Prepaid (recharge first)'],
                'unit' => ['kwh' => 'Kilowatt-hour (unit)', 'm3' => 'Cubic metre', 'litre' => 'Litre'],
            ],
        ],
    ],
    'examples' => [
        ['name' => 'দোকানের বিদ্যুৎ মিটার', 'utility' => 'electricity', 'meter_no' => 'DPDC-1042', 'kind' => 'postpaid', 'unit' => 'kwh', 'unit_price' => '8.5', 'fixed_charge' => '150', 'vat_percent' => '5'],
        ['name' => 'পানির মিটার', 'utility' => 'water', 'meter_no' => 'W-77', 'kind' => 'postpaid', 'unit' => 'm3', 'unit_price' => '15', 'fixed_charge' => '0', 'vat_percent' => '0'],
    ],

    'menu' => false, // PanelMenu links "মিটার" in the accounts group (reported to the lead)
];
