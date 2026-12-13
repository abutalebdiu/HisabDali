<?php

// M03.07 New village proposals (SRS R1 Part 2a M03.07, admin page PG-D07).
// A business member who cannot find a village or mahalla proposes it from
// the panel; the HisabDali admin approves it (the village is made), merges
// it into a village that already exists, or rejects it with a reason.
// Generated with: php artisan hisab:crud villages. Hand-added after
// generating (keep when regenerating): no add, edit or delete for the admin;
// a pending queue with approve / merge / reject buttons; the panel form
// (routes/panel/village_proposals.php) with district → upazila → union
// drop-downs from the M03.06 API; the duplicate check by normalized Bangla
// name under the same union; the daily limit per person.

return [
    'model' => 'VillageProposal',
    'table' => 'village_proposals',
    'route' => 'villages',
    'area' => 'admin',
    'module' => 'M03.07',
    'permission' => 'admin.village',
    'order_by' => ['created_at' => 'asc'],

    'fields' => [
        // The union, pourashava or ward the village is in.
        'union_id' => ['type' => 'relation', 'model' => 'Union', 'table' => 'unions', 'required' => true],
        'type' => ['type' => 'select', 'required' => true, 'options' => ['village', 'mahalla'], 'default' => 'village'],
        'name_bn' => ['type' => 'text', 'max' => 100, 'required' => true, 'searchable' => true],
        'name_en' => ['type' => 'text', 'max' => 100, 'searchable' => true],
        // M03.08: optional, both or none; numeric(9,6) by hand.
        'lat' => ['type' => 'rate', 'list' => false],
        'lng' => ['type' => 'rate', 'list' => false],
        // Set by the admin's buttons.
        'status' => ['type' => 'select', 'options' => ['pending', 'approved', 'merged', 'rejected'], 'form' => false, 'default' => 'pending'],
    ],

    'labels' => [
        'bn' => [
            'title' => 'গ্রামের প্রস্তাব',
            'singular' => 'প্রস্তাব',
            'fields' => [
                'union_id' => 'ইউনিয়ন বা ওয়ার্ড',
                'type' => 'ধরন',
                'name_bn' => 'গ্রামের নাম',
                'name_en' => 'ইংরেজিতে (ঐচ্ছিক)',
                'lat' => 'অক্ষাংশ',
                'lng' => 'দ্রাঘিমাংশ',
                'status' => 'অবস্থা',
            ],
            'options' => [
                'type' => ['village' => 'গ্রাম', 'mahalla' => 'মহল্লা'],
                'status' => ['pending' => 'অপেক্ষায়', 'approved' => 'অনুমোদিত', 'merged' => 'একত্র করা', 'rejected' => 'বাতিল'],
            ],
            'help' => [],
        ],
        'en' => [
            'title' => 'Village proposals',
            'singular' => 'Proposal',
            'fields' => [
                'union_id' => 'Union or ward',
                'type' => 'Kind',
                'name_bn' => 'Village name',
                'name_en' => 'In English (optional)',
                'lat' => 'Latitude',
                'lng' => 'Longitude',
                'status' => 'Status',
            ],
            'options' => [
                'type' => ['village' => 'Village', 'mahalla' => 'Mahalla'],
                'status' => ['pending' => 'Waiting', 'approved' => 'Approved', 'merged' => 'Merged', 'rejected' => 'Rejected'],
            ],
            'help' => [],
        ],
    ],

    'examples' => [
        ['type' => 'village', 'name_bn' => 'নতুন চর', 'name_en' => 'Notun Char', 'lat' => null, 'lng' => null],
        ['type' => 'mahalla', 'name_bn' => 'পূর্ব পাড়া', 'name_en' => null, 'lat' => null, 'lng' => null],
    ],
];
