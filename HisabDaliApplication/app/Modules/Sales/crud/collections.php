<?php

// M12.02 Collections (টাকা পেলাম) from buyers of one business (SRS R1 Part 4b
// M12.02; pages /panel/collections). Business panel, trade area.
// Generated with: php artisan hisab:crud collections. Hand-added after
// generating (do not run with --force, the model is the shared
// App\Models\Voucher): a collection is a voucher of type "collection" with
// one or more payment lines, posted Dr money accounts / Cr 1100 for the
// buyer; it may be set against open sales (allocation kept in the voucher's
// meta, the dues stay FIFO by party); the buyers who owe are listed first;
// more than owed asks first (MSG-M12.02-02, -03); no edit, only reverse.

return [
    'model' => 'Voucher',
    'shared_model' => true,
    'table' => 'vouchers',
    'route' => 'collections',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M12.02',
    'permission' => 'core.sales.collection',
    'order_by' => ['voucher_date' => 'desc'],

    'fields' => [
        'party_id' => ['type' => 'relation', 'model' => 'Party', 'table' => 'parties', 'label' => 'name', 'required' => true],
        'voucher_date' => ['type' => 'date', 'required' => true],
        'number' => ['type' => 'code', 'max' => 30, 'form' => false, 'searchable' => true],
        'notes' => ['type' => 'longtext', 'max' => 500, 'list' => false],
    ],

    'labels' => [
        'bn' => [
            'title' => 'টাকা পেলাম',
            'singular' => 'টাকা পাওয়া',
            'fields' => [
                'party_id' => 'কার কাছ থেকে',
                'voucher_date' => 'তারিখ',
                'number' => 'নম্বর',
                'notes' => 'নোট',
            ],
        ],
        'en' => [
            'title' => 'Money received',
            'singular' => 'Collection',
            'fields' => [
                'party_id' => 'From whom',
                'voucher_date' => 'Date',
                'number' => 'Number',
                'notes' => 'Note',
            ],
        ],
    ],
    'examples' => [
        ['voucher_date' => '2026-12-14'],
        ['voucher_date' => '2026-12-15'],
    ],

    'menu' => false, // PanelMenu links "টাকা পেলাম" in the trade group (reported to the lead)
];
