<?php

// M07.04 Own machine running costs: fuel, repair and other costs recorded
// against a machine asset (SRS R1 Part 3b BR-M07.04-08 says these come with
// M13.03 "খরচ" in MS3; built here early at the owner's request, with the
// same posting: Dr 5180 fuel / 5190 repairs / 5290 other with the machine
// as asset_id and the crop cycle as operation_id, Cr the payment account,
// and 2010 Payable for an unpaid part). Business panel.
// Generated with: php artisan hisab:crud machine_costs (by php /tmp/w/gen.php
// in the build box). Hand-added after generating (keep when regenerating):
// the machine picker (assets of type machine), posting through Posting,
// cancel reverses it, no delete.

return [
    'model' => 'MachineCost',
    'table' => 'machinery_costs',
    'route' => 'machine_costs',
    'area' => 'panel',
    'scope' => 'business',
    'permission' => 'agri.labor.machine_use',
    'module' => 'M07.04',
    'order_by' => ['spent_on' => 'desc'],

    'fields' => [
        'cost_kind' => ['type' => 'select', 'options' => ['fuel', 'repair', 'other'], 'required' => true, 'default' => 'fuel'],
        'spent_on' => ['type' => 'date', 'required' => true],
        'qty' => ['type' => 'quantity'],
        'amount' => ['type' => 'money', 'required' => true],
        'paid_amount' => ['type' => 'money_or_zero'],
        'party_id' => ['type' => 'relation', 'model' => 'Party', 'table' => 'parties'],
        'notes' => ['type' => 'text', 'max' => 200, 'searchable' => true],
    ],

    'labels' => [
        'bn' => [
            'title' => 'যন্ত্রের খরচ',
            'singular' => 'যন্ত্রের খরচ',
            'fields' => ['cost_kind' => 'কী খরচ', 'spent_on' => 'তারিখ', 'qty' => 'কত লিটার', 'amount' => 'মোট টাকা', 'paid_amount' => 'এখন দেওয়া', 'party_id' => 'কার কাছ থেকে', 'notes' => 'নোট'],
            'options' => ['cost_kind' => ['fuel' => 'জ্বালানি (তেল)', 'repair' => 'মেরামত', 'other' => 'অন্যান্য']],
        ],
        'en' => [
            'title' => 'Machine costs',
            'singular' => 'Machine cost',
            'fields' => ['cost_kind' => 'Cost', 'spent_on' => 'Date', 'qty' => 'Litres', 'amount' => 'Amount', 'paid_amount' => 'Paid now', 'party_id' => 'From whom', 'notes' => 'Note'],
            'options' => ['cost_kind' => ['fuel' => 'Fuel', 'repair' => 'Repair', 'other' => 'Other']],
        ],
    ],

    'examples' => [
        ['cost_kind' => 'fuel', 'spent_on' => '2026-12-05', 'qty' => '10', 'amount' => '1100', 'paid_amount' => '1100', 'notes' => 'ডিজেল'],
        ['cost_kind' => 'repair', 'spent_on' => '2026-12-06', 'qty' => null, 'amount' => '850', 'paid_amount' => '500', 'notes' => 'বেল্ট বদল'],
    ],

    'menu' => false,
];
