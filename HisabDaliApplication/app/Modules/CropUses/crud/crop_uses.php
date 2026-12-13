<?php

// M08.05 Other use of crop (ফসলের অন্য ব্যবহার): own use, seed kept,
// landlord's share, donation, spoilage (SRS R1 Part 4a M08.05; pages
// /panel/crop-uses, PG-A30 and PG-W10). Business panel, farm area.
// Generated with: php artisan hisab:crud crop_uses. Hand-added after
// generating (keep when regenerating): one crop_other_use voucher (prefix
// OU, rule crop_other_use.v1) per save, one use kind for all its lines
// (voucher meta use_kind, line meta use_kind / seed_item_id / lot_id as
// stand-ins for the new voucher_lines columns); the server costs every
// line at the moving average, the movement type and the posting follow
// the kind (BR-M08.05-01); seed kept makes "{item} (বীজ)" when no seed item
// exists (items.seed_of_item_id); no edit: reverse with a reason, or
// "ঠিক করুন" (reverse and save again in one transaction).

return [
    'model' => 'Voucher',
    'table' => 'vouchers',
    'route' => 'crop_uses',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M08.05',
    'permission' => 'agri.harvest.other_use',
    'order_by' => ['voucher_date' => 'desc'],

    'fields' => [
        'use_kind' => ['type' => 'select', 'options' => ['own_use', 'seed_kept', 'landlord_share', 'donation', 'spoilage'], 'required' => true, 'default' => 'own_use'],
        'voucher_date' => ['type' => 'date', 'required' => true],
        'operation_id' => ['type' => 'relation', 'model' => 'Operation', 'table' => 'operations', 'label' => 'title', 'list' => false],
        'party_id' => ['type' => 'relation', 'model' => 'Party', 'table' => 'parties', 'list' => false],
        'item_id' => ['type' => 'relation', 'model' => 'Item', 'table' => 'items', 'required' => true],
        'qty' => ['type' => 'quantity', 'required' => true],
        'stock_location_id' => ['type' => 'relation', 'model' => 'StockLocation', 'table' => 'stock_locations', 'label' => 'name', 'required' => true],
        'number' => ['type' => 'code', 'max' => 30, 'form' => false, 'searchable' => true],
        'notes' => ['type' => 'longtext', 'max' => 500, 'list' => false],
    ],

    'labels' => [
        'bn' => [
            'title' => 'ফসলের অন্য ব্যবহার',
            'singular' => 'ফসলের অন্য ব্যবহার',
            'fields' => [
                'use_kind' => 'কী করলেন',
                'voucher_date' => 'তারিখ',
                'operation_id' => 'কোন চক্রের ভাগ',
                'party_id' => 'কাকে দিলেন',
                'item_id' => 'ফসল',
                'qty' => 'পরিমাণ',
                'stock_location_id' => 'কোন গুদাম থেকে',
                'number' => 'নম্বর',
                'notes' => 'কারণ বা নোট',
            ],
            'options' => [
                'use_kind' => ['own_use' => 'নিজে খাওয়া', 'seed_kept' => 'বীজ রাখা', 'landlord_share' => 'জমির মালিকের ভাগ', 'donation' => 'দান', 'spoilage' => 'নষ্ট'],
            ],
        ],
        'en' => [
            'title' => 'Other use of crop',
            'singular' => 'Other use of crop',
            'fields' => [
                'use_kind' => 'What was done',
                'voucher_date' => 'Date',
                'operation_id' => 'For which crop cycle',
                'party_id' => 'Given to',
                'item_id' => 'Crop',
                'qty' => 'Quantity',
                'stock_location_id' => 'From store',
                'number' => 'Number',
                'notes' => 'Reason or note',
            ],
            'options' => [
                'use_kind' => ['own_use' => 'Own use', 'seed_kept' => 'Kept as seed', 'landlord_share' => "Landlord's share", 'donation' => 'Donation', 'spoilage' => 'Spoilage'],
            ],
        ],
    ],
    'examples' => [
        ['use_kind' => 'own_use', 'voucher_date' => '2026-12-14', 'qty' => '2'],
        ['use_kind' => 'donation', 'voucher_date' => '2026-12-15', 'qty' => '0.5'],
    ],

    'menu' => false, // PanelMenu links "ফসলের অন্য ব্যবহার" in the farm group (reported to the lead)
];
