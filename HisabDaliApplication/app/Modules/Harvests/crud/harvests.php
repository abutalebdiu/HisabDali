<?php

// M08.01 / M08.03 Harvest entries (ফসল তোলা) of one business (SRS R1 Part 3b
// M08.01, M08.03; pages /panel/harvests). Business panel, farm area.
// Generated with: php artisan hisab:crud harvests. Hand-added after
// generating (keep when regenerating): one crop line per row (the contract
// of batch 3; the SRS voucher with several lines is entered as several
// rows); number HV-YY-SRV0-NNNN; the main crop item comes from the cycle's
// crop/variety and is made on first use, by-products are typed by name and
// valued at zero (MSG-M13.07-05); saving makes a harvest_in stock movement
// and the entry Dr stock / Cr 5900 at the crop cost estimate
// (BR-M13.07-07) with the cycle and plot on the ledger lines; the first
// harvest moves the cycle from planned/active to harvesting; no edit, only
// reverse and correct (MSG-M08.01-08); grade and moisture in attributes
// through CustomFields "voucher/harvest"; landlord share shown
// (MSG-M08.01-02); over-plan warning (MSG-M08.01-03).

return [
    'model' => 'Harvest',
    'table' => 'harvests',
    'route' => 'harvests',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M08.01',
    'permission' => 'agri.harvest.harvest',
    'order_by' => ['harvested_on' => 'desc'],

    'fields' => [
        'operation_id' => ['type' => 'relation', 'model' => 'Operation', 'table' => 'operations', 'label' => 'title', 'required' => true],
        'harvested_on' => ['type' => 'date', 'required' => true],
        'line_role' => ['type' => 'select', 'options' => ['main', 'by_product'], 'required' => true, 'default' => 'main', 'help' => true],
        'qty' => ['type' => 'quantity', 'required' => true],
        'stock_location_id' => ['type' => 'relation', 'model' => 'StockLocation', 'table' => 'stock_locations', 'label' => 'name', 'required' => true],
        'number' => ['type' => 'code', 'max' => 30, 'form' => false, 'searchable' => true],
        'notes' => ['type' => 'longtext', 'max' => 500, 'list' => false],
    ],

    'labels' => [
        'bn' => [
            'title' => 'ফসল তোলা',
            'singular' => 'ফসল তোলার এন্ট্রি',
            'fields' => [
                'operation_id' => 'ফসলের চক্র',
                'harvested_on' => 'তোলার তারিখ',
                'number' => 'নম্বর',
                'line_role' => 'কী ফসল',
                'qty' => 'পরিমাণ',
                'stock_location_id' => 'কোথায় রাখলেন',
                'notes' => 'নোট',
            ],
            'options' => [
                'line_role' => ['main' => 'মূল ফসল', 'by_product' => 'উপজাত (খড়, ভুসি)'],
            ],
            'help' => [
                'line_role' => 'চক্রের ফসল (যেমন ধান) মূল ফসল; খড় বা ভুসি উপজাত, এর খরচ শূন্য ধরা হয়।',
            ],
        ],
        'en' => [
            'title' => 'Harvests',
            'singular' => 'Harvest entry',
            'fields' => [
                'operation_id' => 'Crop cycle',
                'harvested_on' => 'Harvest date',
                'number' => 'Number',
                'line_role' => 'Which crop',
                'qty' => 'Quantity',
                'stock_location_id' => 'Kept at',
                'notes' => 'Notes',
            ],
            'options' => [
                'line_role' => ['main' => 'Main crop', 'by_product' => 'By-product (straw, husk)'],
            ],
            'help' => [
                'line_role' => 'The cycle\'s crop (such as paddy) is the main crop; straw or husk is a by-product, costed at zero.',
            ],
        ],
    ],
    'examples' => [
        ['harvested_on' => '2026-12-10', 'line_role' => 'main', 'qty' => '20'],
        ['harvested_on' => '2026-12-10', 'line_role' => 'by_product', 'qty' => '1500'],
    ],

    'menu' => false, // PanelMenu links "ফসল তোলা" in the farm group (reported to the lead)
];
