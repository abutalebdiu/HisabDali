<?php

// HisabDali's own settings, all in one file. Code reads them with
// config('hisabdali.<section>.<key>'), never from a number written in a
// class. Values the HisabDali admin can change while the app runs (shop
// rules) are saved in the settings table from /admin/settings and fall back
// to the starting values here.
//
// HisabDali-র সব সেটিং এক জায়গায়। কোডে সংখ্যা লেখা থাকে না, এখান থেকে পড়ে।

return [

    // Public website (was config/site.php). Until the admin panel (M24.04)
    // manages them, they come from .env. A contact detail left empty is not
    // shown on the contact page.
    'site' => [
        // Play Store link of the Android app; set it when the app is published.
        'app_url' => env('SITE_APP_URL', '#'),

        'contact' => [
            'address' => env('SITE_CONTACT_ADDRESS', ''),
            'phone' => env('SITE_CONTACT_PHONE', ''),
            'email' => env('SITE_CONTACT_EMAIL', ''),
        ],
    ],

    // Lists in the panels.
    'lists' => [
        'per_page' => 20,
    ],

    // Business profile (M02).
    'business' => [
        // How many businesses one owner can add.
        'max_per_owner' => 10,
        // Free days before the monthly fee starts.
        'trial_days' => 30,
        // Starting values of a new business's own settings.
        'settings' => [
            'document_language' => 'bn',
            'reversal_needs_owner_approval' => false,
            'low_stock_alert' => true,
        ],
    ],

    // Staff and roles (M02.03, M02.04).
    'staff' => [
        // Days an invitation stays open.
        'invite_days' => 7,
        // Times an owner can send one invitation again.
        'max_resends' => 3,
        // Invitations one business can send in a day.
        'daily_invites' => 10,
        // Roles one business can have, the owner role included.
        'max_roles' => 20,
    ],

    // Products and stock (M09.01).
    'items' => [
        // Allowed size of a larger unit, by unit key: 1 maund is 30 to 50 kg.
        'pack_range' => ['maund' => [30, 50]],
        // Any other larger unit.
        'pack_default_range' => [0.001, 1000],
    ],

    // Unit conversions (M04.03): 1 মণ = ? কেজি, 1 বিঘা = ? শতাংশ ...
    'units' => [
        // Allowed value by unit key (SRS M04.03 guard ranges, OI-05, OI-42).
        'factor_ranges' => [
            'maund' => [30, 50],
            'bigha' => [10, 200],
            'katha' => [0.5, 10],
        ],
        // Any other unit: above 0 and at most this.
        'factor_max' => 1000000,
        // Units a business owner can set for the business (page "এককের মাপ").
        'business_units' => ['maund', 'bigha', 'katha'],
    ],

    // Signing in.
    // Batch 1 admin modules (13 Dec 2026). Every value here can be changed later.
    'locations' => [
        'geo_code_required' => ['division', 'district'],
        'name_en_required' => ['division', 'district', 'upazila'],
        'lat_range' => [20.5, 26.7],
        'lng_range' => [88.0, 92.7],
        'children_per_page' => 50,
        'admin_search_limit' => 50,
        'search_limit' => 20,
        'search_limit_max' => 50,
        'search_max_length' => 50,
        'api_per_minute' => 60,
        'api_children_max' => 500,
        'chain_max' => 10,
        'reason_min' => 5,
        'reason_max' => 250,
    ],
    'villages' => ['daily_limit' => 5, 'note_min' => 10, 'note_max' => 250, 'similar_max' => 5],
    'admin_users' => ['per_page' => 25, 'reason_min' => 10, 'reason_max' => 250, 'reveal_needs_code' => true, 'activity_days' => 90],
    'admin_businesses' => ['per_page' => 25, 'reason_min' => 10, 'reason_max' => 250],
    'audit' => ['per_page' => 25, 'default_days' => 7, 'max_range_days' => 366, 'retention_years' => 6, 'export_max_rows' => 100000],
    'crops' => ['default_unit' => 'kg', 'unit_dimensions' => ['mass', 'count'], 'duration_days' => [20, 400]],
    'business_types' => ['reason' => [10, 250]],
    'modules' => ['reason' => [10, 250]],
    'templates' => [
        'max_segments_default' => 2,
        'max_segments_limit' => 4,
        'max_placeholders' => 15,
        'push_max_chars' => 120,
        'in_app_max_chars' => 500,
    ],
    'policies' => ['body_min' => 100, 'body_max' => 50000],

    'auth' => [
        // Wrong passwords on the website before a wait.
        'site_max_tries' => 5,
    ],

    // HisabDali admin panel.
    'admin' => [
        // Active super admins that must always remain.
        'min_supers' => 2,
        // Wrong passwords or codes before the admin sign-in is blocked.
        'max_tries' => 5,
        // How long that block lasts, in seconds (15 minutes).
        'block_seconds' => 900,
        // Recovery codes given when an admin sets up the authenticator app.
        'recovery_codes' => 10,
        // Signed out after this many idle minutes.
        'idle_minutes' => 30,
        // Signed out this many hours after signing in, even when busy.
        'max_hours' => 12,
    ],

    // Shop delivery and listing rules (M19.08, M19.09, M15.13, M15.14).
    // Starting values only: the admin changes them at /admin/settings/shop.
    'shop' => [
        'charges' => ['upazila' => 30, 'district' => 50, 'division' => 100, 'country' => 150],
        'upazila_enabled' => false,
        'basis' => 'order',
        'free_enabled' => false,
        'free_min' => 1000,
        'seller_may_narrow' => true,
        'category_scope' => [
            'vegetables' => 'district', 'fish-meat' => 'district', 'dairy-eggs' => 'district',
            'snacks' => 'division', 'vehicles' => 'pickup',
        ],
        'vehicle_fee_enabled' => false,
        'vehicle_fee' => 500,
        'vehicle_days' => 30,
    ],

];
