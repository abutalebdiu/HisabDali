<?php

// M33.01 Asset register (SRS R1 Part 3a M33.01): land, machines, ponds,
// vehicles, buildings, animal groups, equipment and other things the
// business uses to produce. Business panel /panel/assets.
// Generated with: php artisan hisab:crud assets (run here through the
// owner's generator script, artisan not available), then hand-edited:
// the server-made code per type (BR-M33.01-01, asset_code_sequences), type
// tabs from entity_types 'asset', the type fields in "attributes" through
// CustomFields (M31.06), ownership with the counterparty party
// (FR-M33.01-04), cost as information only (BR-M33.01-04, nothing posted),
// archive / sell / retire with a reason, restore, and delete only when
// nothing refers to the asset (FR-M33.01-07). Land plots open the Farm
// module's plot pages (M05.02). Do not run "hisab:crud assets --force".

return [
    'model' => 'Asset',
    // Plots, operations, activities, stock and the ledger refer to assets, so the model stays in app/Models.
    'shared_model' => true,
    'table' => 'assets',
    'route' => 'assets',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M33.01',
    'permission' => 'core.asset.asset',
    'order_by' => ['code' => 'asc'],

    'fields' => [
        'asset_type' => ['type' => 'select', 'required' => true, 'options' => ['land', 'pond', 'machine', 'vehicle', 'building', 'animal', 'animal_group', 'equipment', 'other'], 'editable' => false],
        // Server-made: PL-001, MC-001 ... (BR-M33.01-01).
        'code' => ['type' => 'code', 'max' => 20, 'form' => false, 'searchable' => true],
        'name' => ['type' => 'text', 'min' => 2, 'max' => 100, 'required' => true, 'searchable' => true],
        'ownership' => ['type' => 'select', 'required' => true, 'options' => ['own', 'lease', 'borga', 'hired'], 'default' => 'own'],
        'owner_party_id' => ['type' => 'relation', 'model' => 'Party', 'table' => 'parties', 'list' => false],
        'purchase_date' => ['type' => 'date', 'list' => false],
        'purchase_cost_paisa' => ['type' => 'money_or_zero', 'list' => false],
        'notes' => ['type' => 'longtext', 'max' => 500, 'list' => false],
        'status' => ['type' => 'select', 'options' => ['active', 'sold', 'retired', 'archived'], 'form' => false, 'default' => 'active'],
    ],

    'labels' => [
        'bn' => [
            'title' => 'সম্পদ',
            'singular' => 'সম্পদ',
            'fields' => [
                'asset_type' => 'ধরন', 'code' => 'কোড', 'name' => 'নাম', 'ownership' => 'কীভাবে আছে',
                'owner_party_id' => 'কার কাছ থেকে', 'purchase_date' => 'কবে থেকে', 'purchase_cost_paisa' => 'কেনার দাম',
                'notes' => 'নোট', 'status' => 'অবস্থা',
            ],
            'options' => [
                'asset_type' => ['land' => 'জমি', 'pond' => 'পুকুর', 'machine' => 'যন্ত্র', 'vehicle' => 'গাড়ি', 'building' => 'ঘর বা গুদাম', 'animal' => 'পশু', 'animal_group' => 'পশুর দল', 'equipment' => 'সরঞ্জাম', 'other' => 'অন্যান্য'],
                'ownership' => ['own' => 'নিজের', 'lease' => 'লিজ নেওয়া', 'borga' => 'বর্গা নেওয়া', 'hired' => 'ভাড়া নেওয়া'],
                'status' => ['active' => 'চালু', 'sold' => 'বিক্রি হয়েছে', 'retired' => 'বাতিল', 'archived' => 'বন্ধ'],
            ],
        ],
        'en' => [
            'title' => 'Assets',
            'singular' => 'Asset',
            'fields' => [
                'asset_type' => 'Type', 'code' => 'Code', 'name' => 'Name', 'ownership' => 'Held as',
                'owner_party_id' => 'From whom', 'purchase_date' => 'Since', 'purchase_cost_paisa' => 'Purchase cost',
                'notes' => 'Note', 'status' => 'Status',
            ],
            'options' => [
                'asset_type' => ['land' => 'Land', 'pond' => 'Pond', 'machine' => 'Machine', 'vehicle' => 'Vehicle', 'building' => 'Building or store', 'animal' => 'Animal', 'animal_group' => 'Animal group', 'equipment' => 'Equipment', 'other' => 'Other'],
                'ownership' => ['own' => 'Own', 'lease' => 'Leased in', 'borga' => 'Borga (sharecropped)', 'hired' => 'Rented in'],
                'status' => ['active' => 'Active', 'sold' => 'Sold', 'retired' => 'Retired', 'archived' => 'Archived'],
            ],
        ],
    ],

    'examples' => [
        ['asset_type' => 'machine', 'name' => 'পাওয়ার টিলার', 'ownership' => 'own'],
        ['asset_type' => 'machine', 'name' => 'সেচ পাম্প', 'ownership' => 'own'],
    ],

    'menu' => false, // the panel menu (PanelMenu) lists it
];
