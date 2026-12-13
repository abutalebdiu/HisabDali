<?php

// M26.04 Consent and guardian consent (SRS R1 Part 2b M26.04; app page
// PG-A68 → "গোপনীয়তা", on the website "আমার সম্মতি" at /account/consents).
// Append-only consent rows: terms and privacy with the exact policy version
// (from the Policies module), the optional AI-entry consent and the optional
// marketing consent; a minor's optional consent needs the guardian's code.
// Generated with: php artisan hisab:crud consents. Hand-added after
// generating (keep when regenerating): no edit or delete (a withdrawal is a
// new row, FR-M26.04-02); the page lives in the website's account area
// (routes/site/privacy.php); current state per type (granted, outdated,
// withdrawn, missing, FR-M26.04-03); guardian code (OTP stand-in); the
// person's own data requests (copy or delete) sent from the same page.

return [
    'model' => 'Consent',
    'table' => 'consents',
    'route' => 'consents',
    'area' => 'panel',
    'menu' => false,
    'module' => 'M26.04',
    'order_by' => ['created_at' => 'desc'],

    'fields' => [
        'consent_type' => ['type' => 'select', 'options' => ['terms', 'privacy', 'ai_processing', 'marketing'], 'required' => true],
        'policy_version' => ['type' => 'text', 'max' => 5, 'searchable' => true],
        'granted' => ['type' => 'boolean'],
        'by_guardian' => ['type' => 'boolean', 'form' => false],
        'guardian_name' => ['type' => 'name', 'list' => false],
        'guardian_relation' => ['type' => 'select', 'options' => ['father', 'mother', 'brother', 'sister', 'other_relative', 'legal_guardian'], 'list' => false],
        'channel' => ['type' => 'select', 'options' => ['app', 'web'], 'form' => false, 'default' => 'web'],
    ],

    'labels' => [
        'bn' => [
            'title' => 'আমার সম্মতি',
            'singular' => 'সম্মতি',
            'fields' => [
                'consent_type' => 'সম্মতির ধরন',
                'policy_version' => 'নীতির সংস্করণ',
                'granted' => 'রাজি',
                'by_guardian' => 'অভিভাবকের অনুমতিতে',
                'guardian_name' => 'অভিভাবকের নাম',
                'guardian_relation' => 'সম্পর্ক',
                'channel' => 'কোথা থেকে',
            ],
            'options' => [
                'consent_type' => ['terms' => 'ব্যবহারের শর্ত', 'privacy' => 'গোপনীয়তা নীতি', 'ai_processing' => 'AI দিয়ে এন্ট্রি', 'marketing' => 'অফার ও খবর'],
                'guardian_relation' => ['father' => 'বাবা', 'mother' => 'মা', 'brother' => 'ভাই', 'sister' => 'বোন', 'other_relative' => 'অন্য আত্মীয়', 'legal_guardian' => 'আইনগত অভিভাবক'],
                'channel' => ['app' => 'অ্যাপ', 'web' => 'ওয়েবসাইট'],
            ],
            'help' => [],
        ],
        'en' => [
            'title' => 'My consents',
            'singular' => 'Consent',
            'fields' => [
                'consent_type' => 'Consent type',
                'policy_version' => 'Policy version',
                'granted' => 'Agreed',
                'by_guardian' => 'With guardian permission',
                'guardian_name' => "Guardian's name",
                'guardian_relation' => 'Relation',
                'channel' => 'From',
            ],
            'options' => [
                'consent_type' => ['terms' => 'Terms of use', 'privacy' => 'Privacy policy', 'ai_processing' => 'AI entry', 'marketing' => 'Offers and news'],
                'guardian_relation' => ['father' => 'Father', 'mother' => 'Mother', 'brother' => 'Brother', 'sister' => 'Sister', 'other_relative' => 'Other relative', 'legal_guardian' => 'Legal guardian'],
                'channel' => ['app' => 'App', 'web' => 'Website'],
            ],
            'help' => [],
        ],
    ],

    'examples' => [
        ['consent_type' => 'terms', 'policy_version' => '1.0', 'granted' => true, 'guardian_name' => null, 'guardian_relation' => null],
        ['consent_type' => 'ai_processing', 'policy_version' => '1.0', 'granted' => false, 'guardian_name' => null, 'guardian_relation' => null],
    ],
];
