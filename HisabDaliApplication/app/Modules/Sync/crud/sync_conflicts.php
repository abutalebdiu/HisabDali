<?php

// M25.02 / M25.03 / M25.04 Changes that need a person (SRS R1 Part 3a M25.02,
// M25.03; Part 4b M25.04). Business panel page "মেলাতে হবে": changes from a
// phone that met another person's change (conflict, with both versions),
// changes the server could not take (failed, with a support code) and
// look-alike entries flagged "একই রকম এন্ট্রি".
// Generated with: php artisan hisab:crud sync_conflicts. Hand-added after
// generating (keep when regenerating): no create, edit or delete page — rows
// are written by SyncInbox; the list has three tabs (conflicts, failed,
// look-alikes); the detail page shows "আপনি দিয়েছিলেন · এখন আছে" per field
// with "আমারটা রাখুন" / "এখনকারটা রাখুন" and closes the row; failed changes
// can be marked "দেখা হয়েছে"; a look-alike flag is cleared with
// "দুটোই ঠিক আছে" (audited).

return [
    'model' => 'SyncConflict',
    'table' => 'sync_conflicts',
    'route' => 'sync_conflicts',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M25.04',
    'permission' => 'core.sync.conflict',
    'order_by' => ['created_at' => 'desc'],

    'fields' => [
        'entity' => ['type' => 'code', 'max' => 40, 'required' => true, 'searchable' => true],
        'kind' => ['type' => 'select', 'required' => true, 'options' => ['fields', 'deleted', 'closed'], 'default' => 'fields'],
        'status' => ['type' => 'select', 'required' => true, 'options' => ['open', 'resolved', 'discarded'], 'default' => 'open'],
        'reason' => ['type' => 'text', 'max' => 60, 'list' => false],
    ],

    'labels' => [
        'bn' => [
            'title' => 'মেলাতে হবে',
            'singular' => 'বদল',
            'fields' => [
                'entity' => 'কী',
                'kind' => 'ধরন',
                'status' => 'অবস্থা',
                'reason' => 'কারণ',
            ],
            'options' => [
                'kind' => ['fields' => 'একই ঘর দুজন বদলেছেন', 'deleted' => 'মুছে ফেলা হয়েছে', 'closed' => 'বন্ধ হয়ে গেছে'],
                'status' => ['open' => 'মেলানো বাকি', 'resolved' => 'মেলানো হয়েছে', 'discarded' => 'বাদ দেওয়া হয়েছে'],
            ],
        ],
        'en' => [
            'title' => 'To be matched',
            'singular' => 'Change',
            'fields' => [
                'entity' => 'What',
                'kind' => 'Kind',
                'status' => 'Status',
                'reason' => 'Reason',
            ],
            'options' => [
                'kind' => ['fields' => 'Same field changed by two people', 'deleted' => 'Deleted meanwhile', 'closed' => 'Closed meanwhile'],
                'status' => ['open' => 'Waiting', 'resolved' => 'Matched', 'discarded' => 'Dropped'],
            ],
        ],
    ],
    'examples' => [
        ['entity' => 'party', 'kind' => 'fields', 'status' => 'open', 'reason' => null],
        ['entity' => 'item', 'kind' => 'deleted', 'status' => 'open', 'reason' => null],
    ],

    'menu' => false, // PanelMenu links it (reported to the lead)
];
