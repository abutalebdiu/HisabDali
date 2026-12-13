<?php

// M07.01 Worker list (SRS R1 Part 3b M07.01). Business panel.
// A worker is a party (M10.01) with the role "worker" (M10.04); this table
// keeps only what the labour module adds to that party: the usual daily
// wage, the skill and the "ছেড়ে দিয়েছে" mark (party_roles has no
// archived_at column, so the worker role's archive lives here).
// Generated with: php artisan hisab:crud workers (by php /tmp/w/gen.php in
// the build box). Hand-added after generating (keep when regenerating):
// add worker = party + role in one transaction, adding the role to an
// existing party, balances from the ledger (2020 by party), month days,
// archive refused while a wage is owed (FR-M07.01-07), restore.

return [
    'model' => 'Worker',
    'table' => 'labour_workers',
    'route' => 'workers',
    'area' => 'panel',
    'scope' => 'business',
    'permission' => 'agri.labor.worker',
    'module' => 'M07.01',
    'order_by' => ['created_at' => 'desc'],

    'fields' => [
        'party_id' => ['type' => 'relation', 'model' => 'Party', 'table' => 'parties', 'required' => true, 'editable' => false],
        'daily_rate' => ['type' => 'money_or_zero', 'help' => true],
        'skill' => ['type' => 'select', 'options' => ['general', 'tilling', 'planting', 'weeding', 'harvesting', 'spraying', 'irrigation', 'sardar'], 'default' => 'general'],
        'note' => ['type' => 'text', 'max' => 200, 'list' => false, 'searchable' => true],
    ],

    'labels' => [
        'bn' => [
            'title' => 'শ্রমিক',
            'singular' => 'শ্রমিক',
            'fields' => ['party_id' => 'নাম', 'daily_rate' => 'দৈনিক মজুরি', 'skill' => 'কী কাজ পারেন', 'note' => 'নোট'],
            'options' => ['skill' => ['general' => 'সব কাজ', 'tilling' => 'চাষ', 'planting' => 'রোপণ', 'weeding' => 'নিড়ানি', 'harvesting' => 'ফসল কাটা', 'spraying' => 'স্প্রে', 'irrigation' => 'সেচ', 'sardar' => 'সর্দার (দল আনেন)']],
            'help' => ['daily_rate' => 'হাজিরার পাতায় এই মজুরি নিজে বসবে; দরকার হলে বদলানো যাবে।'],
        ],
        'en' => [
            'title' => 'Workers',
            'singular' => 'Worker',
            'fields' => ['party_id' => 'Name', 'daily_rate' => 'Daily wage', 'skill' => 'Skill', 'note' => 'Note'],
            'options' => ['skill' => ['general' => 'Any work', 'tilling' => 'Tilling', 'planting' => 'Planting', 'weeding' => 'Weeding', 'harvesting' => 'Harvesting', 'spraying' => 'Spraying', 'irrigation' => 'Irrigation', 'sardar' => 'Group leader']],
            'help' => ['daily_rate' => 'The attendance sheet fills in this wage; it can be changed there.'],
        ],
    ],

    'examples' => [
        ['daily_rate' => '600', 'skill' => 'general', 'note' => 'মাঠের কাজ'],
        ['daily_rate' => '500', 'skill' => 'planting', 'note' => null],
    ],

    'menu' => false, // PanelMenu lists it (farm group)
];
