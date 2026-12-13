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

    // Batch 2 (M04.04, M04.06, M13.01/11, M31.05/06, M01.05/06, M26.01/04/06, M25.01/07).
    'ledger' => [
        'type_templates' => [
            'farm' => 'farm', 'poultry' => 'farm', 'dairy' => 'farm', 'fish' => 'farm', 'cattle' => 'farm',
            'retail' => 'shop', 'supplier' => 'shop', 'feed' => 'shop', 'clothing' => 'shop', 'electronics' => 'shop',
            'hardware' => 'shop', 'mfs_agent' => 'shop', 'books' => 'shop', 'pharmacy' => 'shop',
            'salon' => 'service', 'laundry' => 'service', 'travel' => 'service', 'construction' => 'service',
            'freelancer' => 'service', 'garage' => 'service', 'repair' => 'service', 'catering' => 'service',
            'hotel' => 'service', 'restaurant' => 'service', 'school' => 'service', 'coaching' => 'service',
            'tutor' => 'service', 'doctor' => 'service', 'diagnostic' => 'service', 'vet' => 'service',
        ], // any other type uses default_template
        'default_template' => 'general',
        'custom_ranges' => ['cash' => [1011, 1019], 'bank' => [1021, 1029], 'mobile_wallet' => [1032, 1039], 'income' => [4100, 4899], 'expense' => [5300, 5899]],
        'head_bands' => ['income' => [4000, 4099], 'expense' => [5000, 5299]],
        'max_lines' => 500,
        'max_amount_paisa' => 99999999999999,
        'manual_journal' => true,
        'manual_lines_max' => 20,
        'reason' => [10, 250],
        'name' => [2, 80],
        'statement_per_page' => 100,
        'journal_per_page' => 25,
        'fiscal_year_start_month' => 7,
    ],
    'entity_types' => [
        'admin_creatable' => ['document', 'activity'],
        'reason' => [10, 250],
        'options' => [2, 100],
        'default_decimals' => 2,
        'max_length' => ['text' => [100, 250], 'long_text' => [1000, 2000]],
        'max_json_bytes' => 65536,
        'history_rows' => 20,
        'default_module' => ['document' => 'M34', 'activity' => 'M41'],
        'core_columns' => [],
        'storage' => [
            'business' => ['table' => 'businesses', 'column' => 'settings', 'type_column' => 'type'],
        ],
        'sensitive_keys' => ['mobile', 'phone', 'nid', 'national_id', 'bank_account', 'account_no', 'bkash', 'nagad', 'wallet'],
        'sensitive_labels' => ['মোবাইল', 'ফোন নম্বর', 'জাতীয় পরিচয়পত্র', 'এনআইডি', 'ব্যাংক হিসাব নম্বর', 'mobile number', 'phone number', 'national id', 'nid number', 'bank account'],
    ],
    'app_menu' => [
        'item_modules' => [
            'home' => 'M23', 'items' => 'M09', 'parties' => 'M10', 'cash' => 'M13', 'heads' => 'M13', 'expenses' => 'M13', 'reports' => 'M23',
            'business' => 'M02', 'villages' => 'M03', 'staff' => 'M02', 'roles' => 'M02', 'audit' => 'M02', 'modules' => 'M31',
        ],
    ],
    'account_security' => [
        'otp' => ['ttl_seconds' => 300, 'max_attempts' => 5, 'resend_seconds' => 60, 'per_number_hour' => 3, 'per_number_day' => 5, 'per_ip_hour' => 20, 'daily_cap' => null, 'log_in_local' => true],
        'devices_per_page' => 25,
        'deletion_grace_days' => 30,
        'deletion_confirm_words' => ['মুছে ফেলুন', 'delete'],
        'deleted_name' => 'মুছে ফেলা ব্যবহারকারী',
    ],
    'number_change' => ['hold_hours' => 72, 'recovery_valid_days' => 7, 'dormant_days' => 180, 'cooldown_days' => 7, 'claim_note_max' => 500, 'review_note_min' => 10, 'review_note_max' => 500, 'per_page' => 25],
    'privacy' => ['ai_notice_version' => '1.0', 'reconsent_on_new_version' => true, 'request_due_days' => ['export' => 30, 'delete' => 30], 'refuse_reason_min' => 10, 'refuse_reason_max' => 500, 'note_max' => 500, 'per_page' => 25],
    'app_versions' => ['reason' => [10, 250], 'max_build' => 1000000, 'cache_seconds' => 300],
    // M33 Assets (batch 3). Ownerships per type when entity_types.rules has none;
    // code prefix per type ("MC-001"); party role asked for a held asset.
    'assets' => [
        'per_page' => 20,
        'code_digits' => 3,
        'code_prefixes' => ['land' => 'PL', 'pond' => 'PD', 'machine' => 'MC', 'vehicle' => 'VH', 'building' => 'BL', 'animal_group' => 'AG', 'equipment' => 'EQ', '*' => 'AS'],
        'ownerships' => ['land' => ['own', 'lease', 'borga'], 'pond' => ['own', 'lease'], '*' => ['own', 'hired']],
        'counterparty_roles' => ['lease' => 'landlord', 'borga' => 'landlord', 'hired' => 'supplier'],
        'reason_required' => ['sold', 'retired'],
        'reason' => [3, 250],
        'closed_operation_statuses' => ['completed', 'abandoned', 'cancelled', 'closed'],
        'open_schedule_statuses' => ['active', 'paused'],
    ],

    // M34.01 Documents and photos. Quota 1 GB per business and 30 days to
    // restore are OI-65 assumptions; change here.
    'documents' => [
        'per_page' => 20,
        'disk' => 'local',
        'max_kb' => 10240,
        'mimes' => ['jpg', 'jpeg', 'png', 'webp', 'pdf'],
        'max_files' => 10,
        'max_photos' => 5,
        'restore_days' => 30,
        'quota_bytes' => 1073741824,
        'quota_warn_percent' => 80,
    ],

    // M05 Farm and land. expected_papers: document types a plot should have
    // per ownership (BR-M05.04-01, unverified with farmers).
    'farm' => [
        'facts' => ['farming_since', 'family_workers', 'usual_market', 'farm_note'],
        'farming_since_min' => 1940,
        'main_crops_days' => 365,
        'main_crops_max' => 3,
        'planned_cycle_statuses' => ['planned'],
        'running_cycle_statuses' => ['active', 'harvesting'],
        'export_max_rows' => 5000,
        'expected_papers' => [
            'own' => [['land_deed'], ['khatian', 'porcha'], ['mutation'], ['land_tax_receipt']],
            'lease' => [['lease_agreement']],
            'borga' => [['borga_agreement']],
        ],
        'lease' => [
            'ending_notice_days' => 30,
            'open_end_years' => 3,
            'remind_before_days' => 7,
            'remind_max' => 30,
        ],
    ],

    // Batch 3 (MS2). Each module also has these values as DEFAULTS in its
    // Support/*Settings class; what is here wins. Change them here.
    'stock' => [
        'default_store' => [
            'name' => 'বাড়ি',
            'kind' => 'home',
        ],
        'field_store_name' => 'মাঠ',
        'store_name' => [2, 80],
        'reason' => [5, 200],
        'reverse_reason' => [10, 250],
        'max_opening_lines' => 50,
        'prefixes' => [
            'opening' => 'OB',
            'adjustment' => 'SA',
            'harvest' => 'HV',
        ],
        'web_device_code' => 'SRV0',
        'allow_negative_stock' => false,
        'crop_display_unit' => 'maund',
        'stock_accounts' => [
            'farm' => [
                'produce' => '1210',
                'input' => '1200',
                'goods' => '1220',
            ],
            'shop' => [
                'produce' => '1220',
                'input' => '1220',
                'goods' => '1200',
            ],
            'service' => [
                'produce' => '1200',
                'input' => '1200',
                'goods' => '1200',
            ],
            'general' => [
                'produce' => '1200',
                'input' => '1200',
                'goods' => '1200',
            ],
        ],
        'accounts' => [
            'opening_equity' => '3030',
            'damage' => '5230',
            'count_difference' => '5910',
            'crop_cost_moved' => '5900',
        ],
        'not_production_cost' => ['5175', '5230', '5240', '5910', '5920'],
        'count_unposted_activity_costs' => false,
        'over_plan_warning_pct' => 150,
        'harvest_reason' => [10, 250],
        'card_per_page' => 50,
    ],

    'operations' => [
        'schedule' => [
            'horizon_days' => 60,
            'missed_after_days' => 3,
            'generate_time' => '01:30',
            'reminder_time' => '07:00',
            'match_window_days' => 7,
            'max_preview' => 5,
            'max_occurrences_per_run' => 400,
        ],
        'crop_cycle' => [
            'season_windows' => [
                'kharif2' => '07-16',
                'rabi' => '10-16',
                'kharif1' => '03-16',
            ],
            'budget_warn_pct' => 90,
            'irrigation_hours_warn' => 24,
            'name_template' => '{crop} {season} {year} – {plot}',
        ],
        'calendar' => [
            'on_time_days' => 2,
            'projection_days' => 365,
            'max_range_days' => 92,
            'per_page' => 100,
        ],
        'code_device' => 'SRV0',
        'prefixes' => [
            'crop_cycle' => 'CC',
            'trip' => 'TR',
            'rental_booking' => 'RB',
            'job_card' => 'JC',
        ],
        'fallback_flow' => [
            'statuses' => ['planned', 'active', 'completed', 'cancelled'],
            'transitions' => [
                [
                    'from' => 'planned',
                    'to' => 'active',
                ],
                [
                    'from' => 'active',
                    'to' => 'completed',
                ],
                [
                    'from' => 'planned',
                    'to' => 'cancelled',
                ],
                [
                    'from' => 'active',
                    'to' => 'cancelled',
                ],
                [
                    'from' => 'completed',
                    'to' => 'active',
                ],
            ],
            'final' => ['completed', 'cancelled'],
        ],
        'final_statuses' => ['completed', 'abandoned', 'cancelled', 'closed'],
        'close_schedule_status' => [
            'completed' => 'completed',
            'abandoned' => 'cancelled',
            'cancelled' => 'cancelled',
            'closed' => 'completed',
        ],
        'auto_start' => [
            'crop_cycle' => [
                'from' => 'planned',
                'to' => 'active',
            ],
        ],
        'permission_prefix' => [
            'crop_cycle' => 'agri.crop_cycle.cycle',
        ],
        'activity_permission_prefix' => [
            'crop_cycle' => 'agri.crop_cycle.activity',
        ],
        'hooks' => [
            'crop_cycle' => 'App\\Modules\\CropCycles\\Support\\CropCycleHook',
        ],
        'expense_heads' => [
            'farm' => [
                'land_preparation' => '5160',
                'seedbed' => '5100',
                'sowing' => '5100',
                'transplanting' => '5100',
                'irrigation' => '5130',
                'fertilizer' => '5110',
                'pesticide' => '5120',
                'weeding' => '5140',
                'labour_attendance' => '5140',
                'machine_use' => '5150',
                'other' => '5290',
            ],
        ],
        'expense_head_default' => '5290',
        'payment_account_default' => '1010',
        'reason' => [10, 250],
        'notes_max' => 500,
        'own_edit_same_day' => true,
    ],

    'labour' => [
        'module' => 'M07',
        'accounts' => [
            'wages' => '5140',
            'wages_payable' => '2020',
            'advance' => '1110',
            'default_payment' => '1010',
        ],
        'portions' => [
            'full' => 1,
            'half' => 0.5,
        ],
        'max_daily_rate' => 99999.99,
        'max_headcount' => 50,
        'max_contract_amount' => 9999999.99,
        'sheet_max_rows' => 300,
        'closed_operation_statuses' => ['completed', 'abandoned', 'cancelled', 'closed'],
        'reason' => [10, 250],
        'week_starts_on' => 6,
        'skills' => ['general', 'tilling', 'planting', 'weeding', 'harvesting', 'spraying', 'irrigation', 'sardar'],
        'recent_rows' => 31,
    ],

    'machinery' => [
        'module' => 'M07',
        'hire_in_accounts' => [
            'tilling' => '5160',
            'irrigation' => '5130',
            'carrying' => '5200',
            'others' => '5150',
        ],
        'hire_out_account' => '4030',
        'payable' => '2010',
        'receivable' => '1100',
        'default_payment' => '1010',
        'cost_accounts' => [
            'fuel' => '5180',
            'repair' => '5190',
            'other' => '5290',
        ],
        'work_kinds' => ['tilling', 'irrigation', 'threshing', 'harvesting', 'spraying', 'carrying', 'other'],
        'work_kind_from_machine' => [
            'power_tiller' => 'tilling',
            'tractor' => 'tilling',
            'pump' => 'irrigation',
            'thresher' => 'threshing',
            'harvester' => 'harvesting',
            'sprayer' => 'spraying',
            'other' => 'other',
        ],
        'charge_bases' => ['hour', 'area', 'day', 'fixed'],
        'max_hours_per_entry' => 24,
        'max_days_per_entry' => 366,
        'rented_ownerships' => ['lease', 'hired'],
        'closed_operation_statuses' => ['completed', 'abandoned', 'cancelled', 'closed'],
        'max_rate' => 9999999999.9999,
        'max_amount' => 999999999999.99,
        'recent_rows' => 20,
    ],

    'data_retention' => ['reason' => [10, 250], 'max_months' => 1200],
    'security' => [
        'data_key' => env('DATA_ENC_KEY'),
        'previous_keys' => env('DATA_ENC_PREVIOUS_KEYS', ''),
        'lookup_key' => env('LOOKUP_HMAC_KEY'),
        'sensitive_fields' => [
            'users' => ['mobile' => ['kind' => 'mobile', 'hash' => true, 'last4' => true, 'export' => 'mask']],
            'parties' => ['mobile' => ['kind' => 'mobile', 'hash' => true, 'last4' => true, 'export' => 'mask']],
            'memberships' => ['mobile' => ['kind' => 'mobile', 'hash' => true, 'last4' => true, 'export' => 'mask']],
            'platform_admins' => ['mobile' => ['kind' => 'mobile', 'hash' => true, 'last4' => true, 'export' => 'mask']],
            'accounts' => ['account_ref' => ['kind' => 'bank_account', 'hash' => false, 'last4' => true, 'export' => 'mask']],
            'admin_mfa' => ['secret' => ['kind' => 'secret', 'hash' => false, 'last4' => false, 'export' => 'drop']],
            'consents' => ['guardian_mobile' => ['kind' => 'mobile', 'hash' => true, 'last4' => true, 'export' => 'mask']],
            'employees' => ['nid' => ['kind' => 'nid', 'hash' => true, 'last4' => true, 'export' => 'drop']],
        ],
    ],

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
