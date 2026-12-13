<?php

// M07.04 Machinery hire and cost: one use of a machine (SRS R1 Part 3b
// M07.04, BR-M07.04-01): own use (hours only), hired in (a cost of the crop
// cycle, owed to the machine's owner for the unpaid part) or hired out
// (machine hire income). Business panel.
// Generated with: php artisan hisab:crud machine_uses (by php /tmp/w/gen.php
// in the build box). Hand-added after generating (keep when regenerating):
// the charge (by hour, area, day or fixed), the account from the kind of
// work (BR-M07.04-03), posting through Posting (expense.v1 / income.v1),
// the party's supplier or customer role (FR-M07.04-12), edit replaces the
// posting, cancel reverses it, kind of use locked after saving.

return [
    'model' => 'MachineUse',
    'table' => 'machinery_uses',
    'route' => 'machine_uses',
    'area' => 'panel',
    'scope' => 'business',
    'permission' => 'agri.labor.machine_use',
    'module' => 'M07.04',
    'order_by' => ['used_on' => 'desc'],

    'fields' => [
        'use_kind' => ['type' => 'select', 'options' => ['own_use', 'hire_in', 'hire_out'], 'required' => true, 'default' => 'hire_in', 'editable' => false],
        'used_on' => ['type' => 'date', 'required' => true],
        'party_id' => ['type' => 'relation', 'model' => 'Party', 'table' => 'parties'],
        'work_kind' => ['type' => 'select', 'options' => ['tilling', 'irrigation', 'threshing', 'harvesting', 'spraying', 'carrying', 'other'], 'required' => true, 'default' => 'tilling'],
        'work' => ['type' => 'text', 'max' => 80, 'searchable' => true],
        'hours' => ['type' => 'quantity'],
        'charge_basis' => ['type' => 'select', 'options' => ['hour', 'area', 'day', 'fixed'], 'default' => 'hour'],
        'charge_qty' => ['type' => 'quantity'],
        'rate' => ['type' => 'rate'],
        'amount' => ['type' => 'money_or_zero'],
        'paid_amount' => ['type' => 'money_or_zero'],
        'notes' => ['type' => 'longtext', 'max' => 500, 'list' => false],
    ],

    'labels' => [
        'bn' => [
            'title' => 'যন্ত্রের ব্যবহার ও ভাড়া',
            'singular' => 'যন্ত্রের ব্যবহার',
            'fields' => ['use_kind' => 'কীভাবে ব্যবহার', 'used_on' => 'তারিখ', 'party_id' => 'যন্ত্রের মালিক বা ভাড়াটে', 'work_kind' => 'কাজের ধরন', 'work' => 'কী কাজ', 'hours' => 'কত ঘণ্টা', 'charge_basis' => 'ভাড়া কীভাবে', 'charge_qty' => 'কত জমি বা কত দিন', 'rate' => 'দর', 'amount' => 'মোট ভাড়া', 'paid_amount' => 'এখন দেওয়া বা পাওয়া', 'notes' => 'নোট'],
            'options' => [
                'use_kind' => ['own_use' => 'নিজের কাজে', 'hire_in' => 'ভাড়া করা যন্ত্র', 'hire_out' => 'অন্যকে ভাড়া'],
                'work_kind' => ['tilling' => 'চাষ', 'irrigation' => 'সেচ', 'threshing' => 'মাড়াই', 'harvesting' => 'ফসল কাটা', 'spraying' => 'স্প্রে', 'carrying' => 'মাল বহন', 'other' => 'অন্যান্য'],
                'charge_basis' => ['hour' => 'ঘণ্টা হিসাবে', 'area' => 'জমি হিসাবে', 'day' => 'দিন হিসাবে', 'fixed' => 'চুক্তিতে'],
            ],
        ],
        'en' => [
            'title' => 'Machine use and hire',
            'singular' => 'Machine use',
            'fields' => ['use_kind' => 'How used', 'used_on' => 'Date', 'party_id' => 'Machine owner or hirer', 'work_kind' => 'Kind of work', 'work' => 'Work done', 'hours' => 'Hours', 'charge_basis' => 'Charged by', 'charge_qty' => 'Area or days charged', 'rate' => 'Rate', 'amount' => 'Total hire', 'paid_amount' => 'Paid or received now', 'notes' => 'Note'],
            'options' => [
                'use_kind' => ['own_use' => 'Own use', 'hire_in' => 'Hired in', 'hire_out' => 'Hired out'],
                'work_kind' => ['tilling' => 'Tilling', 'irrigation' => 'Irrigation', 'threshing' => 'Threshing', 'harvesting' => 'Harvesting', 'spraying' => 'Spraying', 'carrying' => 'Carrying', 'other' => 'Other'],
                'charge_basis' => ['hour' => 'By the hour', 'area' => 'By area', 'day' => 'By the day', 'fixed' => 'Fixed'],
            ],
        ],
    ],

    'examples' => [
        ['use_kind' => 'hire_in', 'used_on' => '2026-12-05', 'work_kind' => 'tilling', 'work' => 'দুই চাষ', 'hours' => '3', 'charge_basis' => 'hour', 'charge_qty' => null, 'rate' => '800', 'amount' => '2400', 'paid_amount' => '1000', 'notes' => null],
        ['use_kind' => 'own_use', 'used_on' => '2026-12-06', 'work_kind' => 'irrigation', 'work' => 'নালা কাটা', 'hours' => '2.5', 'charge_basis' => null, 'charge_qty' => null, 'rate' => null, 'amount' => null, 'paid_amount' => null, 'notes' => null],
    ],

    'menu' => false,
];
