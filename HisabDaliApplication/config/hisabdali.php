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
        // M31.03 /panel/modules offers every built module of the business's type (on from the start or optional, business_types),
        // and beside those these, whatever the type.
        'owner_modules' => ['M35', 'M37', 'M38', 'M39', 'M79', 'M81'],
        // And only for a type of business that starts without them: a transport business may keep its own parts in stock (M37.05, batch 24)
        // and fuel (M40, batch 25); a farmer has advice, weather, market prices, animals and fish (M27 to M30, batch 25; Plan/06).
        'owner_modules_by_type' => ['transport' => ['M09', 'M40'], 'farm' => ['M27', 'M28', 'M29', 'M30']],
        // Batch 49. The own modules of a type stay on, but these may go off: a farm without day labour or harvest lots,
        // a transport business without the daily deposit.
        'own_modules_can_go' => ['farm' => ['M07', 'M08'], 'transport' => ['M38']],
        // Cannot go off alone, with the reason (lang business_modules.fixed): M41 has no pages of its own, other parts write their days with it.
        'fixed_modules' => ['M41' => 'base'],
        // Off closes every page, link and menu line behind these permissions (App\Support\Access\Access), on top of the module: middleware
        // that the newer modules carry.
        'module_doors' => ['M05' => ['agri.farm.'], 'M07' => ['agri.labor.'], 'M08' => ['agri.harvest.'], 'M09' => ['core.inventory.'], 'M11' => ['core.purchase.'],
            'M12' => ['core.sales.'], 'M14' => ['commerce.pos.'], 'M33' => ['core.asset.'], 'M34' => ['core.document.'], 'M36' => ['ai.assistant.entry.'], // questions say themselves that the AI is off; use and credit stay readable
            'M37' => ['transport.vehicle.'], 'M38' => ['transport.collection.'], 'M39' => ['transport.rental.', 'transport.trip.'],
            'M40' => ['transport.fleet.', 'transport.city_bus.', 'transport.charging.'], 'M81' => ['commerce.service.']],
        // Batch 51: with sales or purchases switched off by the owner nothing new is written, but these stay open while there are papers of
        // that kind (ModuleRegistry\Support\OldPapers): old dues are paid, old papers looked at. menu = its lines, only while money is owed.
        'module_doors_stay' => [
            'M12' => ['vouchers' => ['sale', 'collection', 'sale_return'], 'menu' => ['sales', 'collections'],
                'keys' => ['core.sales.sale.view', 'core.sales.sale.export', 'core.sales.memo.share', 'core.sales.collection.view', 'core.sales.collection.create', 'core.sales.collection.reverse', 'core.sales.collection.export']],
            'M11' => ['vouchers' => ['purchase', 'supplier_payment', 'purchase_return'], 'menu' => ['purchases', 'supplier_payments'],
                'keys' => ['core.purchase.purchase.view', 'core.purchase.purchase.export', 'core.purchase.supplier_payment.create', 'core.purchase.supplier_payment.reverse']],
        ],
        // These have pages that carry only a permission: a business whose list never named the module (no row) goes on with them as before.
        'module_open_without_row' => ['M05', 'M08', 'M09', 'M11', 'M12', 'M33', 'M34'],
        // Modules whose own pages take or pay money through sales (M12) or purchases (M11) though the plan does not call it a need:
        // while one of them is on, those two stay open and cannot go off.
        'modules_also_need' => ['M15' => ['M12'], 'M40' => ['M12'], 'M46' => ['M11', 'M12'], 'M59' => ['M12'], 'M61' => ['M11', 'M12'], 'M72' => ['M12'], 'M85' => ['M12'],
            'M63' => ['M11'], 'M82' => ['M11']], // used phones and the daily market are bought through the purchases
        // Works without this one too: the farm advice has its entries and its expert when the AI is not there.
        'modules_can_do_without' => ['M27' => ['M36']],
        // Settings of a module that the owner chooses (business_modules.settings, ModuleSettings::get). 'from' is the starting value.
        // Only what some code reads; what has a page of its own already is a link (module_setting_links).
        'module_settings' => [
            'M06' => [
                'budget_warn_pct' => ['type' => 'int', 'from' => 'operations.crop_cycle.budget_warn_pct', 'min' => 50, 'max' => 99, 'unit' => ['%', '%'],
                    'label' => ['ফসলের বাজেটের কত ভাগ খরচ হলে সাবধান করবে', 'Warn when this much of a crop budget is spent'],
                    'help' => ['৫০ থেকে ৯৯। ১০০ ভাগ হলে সব সময় লাল দেখায়।', '50 to 99. At 100 it is always shown in red.']],
            ],
            'M08' => [
                'over_plan_warning_pct' => ['type' => 'int', 'from' => 'stock.over_plan_warning_pct', 'min' => 110, 'max' => 500, 'unit' => ['%', '%'],
                    'label' => ['পরিকল্পনার কত ভাগের বেশি ফসল লিখলে জিজ্ঞেস করবে', 'Ask when a harvest is above this part of the plan'],
                    'help' => ['১১০ থেকে ৫০০। ভুল অঙ্ক ধরতে কাজে লাগে।', '110 to 500. It catches slips in the figure.']],
            ],
            'M09' => [
                'allow_negative_stock' => ['type' => 'bool', 'from' => 'stock.allow_negative_stock',
                    'label' => ['স্টকে না থাকলেও বিক্রি বা ব্যবহার লেখা যাবে', 'Allow a sale or use when the stock does not show enough'],
                    'help' => ['চালু থাকলে স্টক শূন্যের নিচে যেতে পারে; কেনা লিখলে ঠিক হয়ে যায়। অনলাইন অর্ডারের জন্য রাখা মাল নেওয়া যায় না।', 'When on, the stock may go below zero until the purchase is written. Goods kept for online orders cannot be taken.']],
            ],
            'M11' => [
                'charge_add_to_cost_default' => ['type' => 'bool', 'from' => 'purchases.charge_add_to_cost_default',
                    'label' => ['ভ্যান ভাড়ার মতো খরচ শুরুতেই মালের দামে যোগ থাকবে', 'Van fare and the like start as part of the cost of the goods'],
                    'help' => ['কেনা লেখার সময় প্রতিবার বদলানো যায়।', 'You can still change it on each purchase.']],
            ],
            'M33' => [
                'remind_days' => ['type' => 'int', 'from' => 'asset_care.remind_days', 'min' => 0, 'max' => 60, 'unit' => ['দিন', 'days'],
                    'label' => ['সার্ভিসের কত দিন আগে মনে করাবে', 'Days before a service to be reminded'],
                    'help' => ['নতুন সার্ভিস লেখার ফর্মে এই সংখ্যা থাকবে; আগেরগুলো বদলায় না।', 'The form of a new service starts with this; services written before do not change.']],
            ],
        ],
        // The page the card of a part that is on leads to: route and permission.
        'module_first_pages' => [
            'M07' => ['panel.attendance.index', 'agri.labor.attendance.view'], 'M08' => ['panel.harvests.index', 'agri.harvest.harvest.view'], 'M09' => ['panel.items.index', 'core.inventory.item.view'],
            'M11' => ['panel.purchases.index', 'core.purchase.purchase.view'], 'M12' => ['panel.sales.index', 'core.sales.sale.view'], 'M14' => ['panel.pos.index', 'commerce.pos.sale.create'],
            'M15' => ['panel.seller.show', 'commerce.seller.profile.view'], 'M33' => ['panel.assets.index', 'core.asset.asset.view'], 'M34' => ['panel.documents.index', 'core.document.document.view'],
            'M35' => ['panel.qr_codes.index', 'core.qr.code.view'], 'M36' => ['panel.ai_drafts.create', 'ai.assistant.entry.create'], 'M79' => ['panel.employees.index', 'hr.employee.view'],
            'M81' => ['panel.service_provider.show', 'commerce.service.profile.view'],
        ],
        // Pages where the owner already sets the rules of a module: route => words (lang business_modules.links).
        'module_setting_links' => [
            'M09' => ['panel.lots.alerts' => 'stock_alerts'],
            'M12' => ['panel.sales.settings' => 'sales', 'panel.quotations.settings' => 'quotations'],
            'M14' => ['panel.pos.settings' => 'pos'],
            'M34' => ['panel.documents.expiry_settings' => 'expiry'],
            'M36' => ['panel.ai_usage.show' => 'ai_usage'],
        ],
        // Starting values of a new business's own settings.
        'settings' => [
            'document_language' => 'bn',
            'reversal_needs_owner_approval' => false,
            'low_stock_alert' => true,
            // Warn this many days before a lot expires (M09.03; 0 = off).
            'expiry_alert_days' => 30,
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
        // Units that are no base unit of their kind but can be the unit a product is kept in (batch 29): sand and stone by the
        // cubic foot, paper by the sheet. Nothing is worked out into kilos by itself.
        'more_bases' => ['cft', 'sheet', 'yard'],
        // Batch 38 (M64.01): cement by the bag, pipe and wood by the foot, only where the module is on.
        // Batch 45 (M77.04): a reagent by the ml: thousandths of a litre are too coarse for one test.
        'more_bases_of' => ['M64' => ['bag', 'foot'], 'M77' => ['ml'], 'M82' => ['plate'] /* batch 46 */],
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
        // Two upazilas of a district whose centres are nearer than this (about 500 m) may be one place written twice (batch 51).
        'twin_degrees' => 0.005,
        'reason_min' => 5,
        'reason_max' => 250,
        // Batch 50: where the names of the drop-downs are kept (null = the app's cache, a file when that is the database) and for how long.
        'cache_store' => env('LOCATIONS_CACHE_STORE'),
        'cache_minutes' => 60,
        // Batch 50 (M03.05): the import. A job that did not start or end in these minutes is taken up again by the scheduler; files go after file_days.
        'import' => [
            'max_kb' => 20480, 'max_rows' => 100000, 'note_min' => 5, 'note_max' => 250, 'per_page' => 25, 'samples' => 5, 'disk' => 'local',
            'queue' => 'imports', 'job_minutes' => 30, 'requeue_minutes' => 2, 'file_days' => 90,
        ],
    ],
    'villages' => ['daily_limit' => 5, 'note_min' => 10, 'note_max' => 250, 'similar_max' => 5],
    'admin_users' => ['per_page' => 25, 'reason_min' => 10, 'reason_max' => 250, 'reveal_needs_code' => true, 'activity_days' => 90],
    'admin_businesses' => ['per_page' => 25, 'reason_min' => 10, 'reason_max' => 250],
    'audit' => ['per_page' => 25, 'default_days' => 7, 'max_range_days' => 366, 'retention_years' => 6, 'export_max_rows' => 100000],
    'crops' => ['default_unit' => 'kg', 'unit_dimensions' => ['mass', 'count'], 'duration_days' => [20, 400]],
    'business_types' => ['reason' => [10, 250]],
    // impact_names: names shown when a narrower rollout takes a module away; pilot_found: businesses a search for the pilot shows (M24.10, batch 49).
    'modules' => ['reason' => [10, 250], 'impact_names' => 20, 'pilot_found' => 20],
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
            'personal' => 'home', 'family' => 'home', // batch 32 (M52, M53)
            'mess' => 'home', 'landlord' => 'home', // batch 33 (M54, M55)
            'assistant' => 'home', // batch 34 (M56)
        ], // any other type uses default_template
        'default_template' => 'general',
        'custom_ranges' => ['cash' => [1011, 1019], 'bank' => [1021, 1029], 'mobile_wallet' => [1032, 1079], 'income' => [4100, 4899], 'expense' => [5300, 5899]],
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
        // Codes by SMS (batch 19). daily_cap, per_number_* and per_ip_hour are only where the admin's own limits start (/admin/code_sms).
        'otp' => ['ttl_seconds' => 300, 'max_attempts' => 5, 'resend_seconds' => 60, 'per_number_hour' => 3, 'per_number_day' => 5, 'per_ip_hour' => 20, 'daily_cap' => 1000, 'warn_percent' => 80, 'log_in_local' => true],
        // Passwords nobody may pick, besides the own mobile number and one letter repeated (BR-M01.01-08).
        'weak_passwords' => ['12345678', '123456789', '1234567890', '0123456789', '87654321', '11223344', '12341234', '12344321', 'password', 'password1', 'password123', 'passw0rd', 'qwertyui', 'qwerty123', 'qwertyuiop', 'asdfghjkl', 'asdf1234', 'abcd1234', 'abc12345', 'abcdefgh', 'iloveyou', 'bangladesh', 'bangladesh1', 'hisabdali', 'hisabdali123', 'admin123', 'admin1234', 'welcome1', '1q2w3e4r', 'a1b2c3d4', 'zxcvbnm1', 'sunshine', 'princess', 'football'],
        'code_sms_per_page' => 25,
        'devices_per_page' => 25,
        'deletion_grace_days' => 30,
        'deletion_confirm_words' => ['মুছে ফেলুন', 'delete'],
        'deleted_name' => 'মুছে ফেলা ব্যবহারকারী',
    ],
    'number_change' => ['hold_hours' => 72, 'recovery_valid_days' => 7, 'dormant_days' => 180, 'cooldown_days' => 7, 'claim_note_max' => 500, 'review_note_min' => 10, 'review_note_max' => 500, 'per_page' => 25],
    'privacy' => ['ai_notice_version' => '1.0', 'reconsent_on_new_version' => true, 'request_due_days' => ['export' => 30, 'delete' => 30], 'refuse_reason_min' => 10, 'refuse_reason_max' => 500, 'note_max' => 500, 'per_page' => 25,
        // Batch 49: days somebody under 18 may go on until the guardian's code is there; minutes until a page looks again whether something has to be asked (Privacy\Middleware\AskFirst).
        'guardian_grace_days' => 14, 'look_again_minutes' => 10],
    'app_versions' => ['reason' => [10, 250], 'max_build' => 1000000, 'cache_seconds' => 300],
    // M33 Assets (batch 3). Ownerships per type when entity_types.rules has none;
    // code prefix per type ("MC-001"); party role asked for a held asset.
    'assets' => [
        'per_page' => 20,
        'code_digits' => 3,
        'code_prefixes' => ['land' => 'PL', 'pond' => 'PD', 'machine' => 'MC', 'vehicle' => 'VH', 'building' => 'BL', 'animal' => 'AN', 'animal_group' => 'AG', 'equipment' => 'EQ', 'flat' => 'FL', 'rent_house' => 'BH', 'rent_unit' => 'BU', 'hotel_room' => 'HR', 'event_gear' => 'EK', '*' => 'AS'],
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
        // Batch 50: photos on an entry (M13.13, M13.17, M41.02). most: how many a record takes; besides these a settlement takes one receipt for each cost.
        // voucher_types: which vouchers take a receipt => the key to write one. pdf: where a bill may be a PDF. side: the longest side in pixels that is kept.
        'record_photos' => [
            'most' => ['activity' => 5, 'bill_run' => 3, 'voucher' => 5],
            'pdf' => ['bill_run', 'voucher'],
            'max_kb' => 10240,
            'side' => 1600,
            'reason' => [3, 200],
            'voucher_types' => ['expense' => 'core.ledger.expense.create', 'staff_settlement' => 'core.ledger.staff.settle'],
        ],
        // M34.02 to M34.04: expiry reminders and the expiry page.
        'expiry' => [
            // Reminder days when neither the owner nor the paper's type says otherwise.
            'remind_days' => [30, 7, 1],
            'max_days' => 365,
            'max_steps' => 6,
            // Starting choices of a business. In-app is always on; push follows each person's own notification choices.
            'business' => ['enabled' => true, 'ended' => true, 'sms' => false, 'email' => false],
            // A paper that ended longer ago than this gets no "it has ended" notice.
            'ended_catch_up_days' => 30,
            'reminder_permission' => 'core.document.document.update',
            // One SMS a day for all papers of a business; this many are named in it.
            'sms_max_papers' => 1,
            'email_max_papers' => 20,
            'within_days' => [7, 30, 60, 90],
            'soon_days' => 30,
            'per_page' => 30,
            'card_max' => 5,
            'export_max_rows' => 5000,
            // Daily job, Asia/Dhaka.
            'job_time' => '07:40',
        ],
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
            'opening' => 'OS',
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
            // Batch 21: a date of these types is settled on its own page, not ticked off; the daily target of a driver is nobody's task (M38.01).
            'own_page' => ['home_saving_pay', 'home_saving_end', 'loan_due', 'instalment_due', 'asset_service', 'animal_care', 'care_task', 'dairy_breeding', 'travel_due', 'event_day', 'vet_vaccine', 'garage_service'],
            // Batch 27: these have a notice of their own (TravelBookings\Support\DueNews), so the morning job leaves them out.
            // Batch 35: care_task (days of a vaccine plan, CarePlans\Support\CareNews): one notice for all of a farm.
            // Batch 35: dairy_breeding (heat, check, dry off and calving of a cow, DairyBreeding\Support\BreedingNews).
            // Batch 40: event_day (the day of a booked event, EventBookings\Support\EventNews).
            // Batch 45: vet_vaccine (the next day of a vaccine at a vet clinic, VetVaccines\Support\VaccineNews).
            // Batch 47: garage_service (the next service of a customer's vehicle, GarageReminders\Support\ServiceNews).
            'own_news' => ['travel_due', 'care_task', 'dairy_breeding', 'event_day', 'vet_vaccine', 'garage_service'],
            // Batch 30: regular subscriptions of a mosque and savings of an association (RegularDues\Support\DuePlans); private, and their days are worked out, not kept.
            'quiet_types' => ['daily_target', 'subscription', 'saving', 'member_loan', 'flat_charge', 'flat_reserve', 'flat_extra', 'my_task', 'class_time', 'chamber_time'],
            // Batch 43 (M74.01): class_time, when a batch of a coaching centre has its lessons (EduBatches\Support\Lessons): worked out, not kept.
            'no_days' => ['subscription', 'saving', 'member_loan', 'flat_charge', 'flat_reserve', 'flat_extra', 'class_time', 'chamber_time'], // chamber_time: hours of a doctor's chamber (batch 44, M76.01)
            // Which news a due date sends in the morning (ReminderJob); types not named here are counted in one line a day.
            'news' => ['home_saving_pay' => 'home.saving_pay', 'home_saving_end' => 'home.saving_end', 'loan_due' => 'loan.due', 'lease_due' => 'lease.due', 'instalment_due' => 'instalment.due', 'asset_service' => 'asset.service_due', 'animal_care' => 'livestock.care'],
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
            // TP since batch 26: TR is the prefix of account transfers.
            'trip' => 'TP',
            'rental_booking' => 'RB',
            'job_card' => 'JC',
            'instalment_purchase' => 'KS',
            'flock' => 'FB',
            'fish_cycle' => 'FC',
            'appointment' => 'AT',
            // Batch 27.
            'laundry_order' => 'LO',
            'travel_group' => 'TG',
            'travel_booking' => 'TV',
            // Batch 28.
            'contract_project' => 'PJ',
            'press_job' => 'JB',
            // Batch 29.
            'freelance_project' => 'FP',
            // Batch 30 (M48.04).
            'mosque_project' => 'MJ',
            // Batch 31 (M50.04, M51.03).
            'building_work' => 'BW',
            'club_program' => 'KP',
            'home_saving' => 'HS', // batch 32 (M52.03)
            'mill_run' => 'ML', 'tailor_order' => 'TO', // batch 37 (M61.01, M62.02)
            'repair_ticket' => 'MR', // batch 38 (M63.03)
            'event_booking' => 'EV', // batch 40 (M68.01)
            'gear_hire' => 'GH', 'hotel_stay' => 'HT', 'factory_order' => 'FY', // batch 41 (M68.05, M69.02, M70.02)
            'furniture_order' => 'UO', 'brick_season' => 'BJ', // batch 42 (M71.01, M72.01)
            'coaching_batch' => 'CY', // batch 43 (M74.01); CB is an order of AI credits
            'tuition' => 'TN', // batch 44 (M75.01)
            'chamber_place' => 'HB', // batch 45 (M76.04)
            'garage_job' => 'GC', 'hatch_run' => 'HY', // batch 47 (M84.02, M85.05)
        ],
        // Prefixes a type had before: those numbers stay, and the counter goes on after them.
        'old_prefixes' => ['trip' => ['TR']],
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
        'final_statuses' => ['completed', 'abandoned', 'cancelled', 'closed', 'no_show', 'delivered'],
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
            'trip' => 'transport.trip.trip',
            'rental_booking' => 'transport.rental.booking',
            'flock' => 'agri.livestock.unit',
            'fish_cycle' => 'agri.livestock.unit',
            'appointment' => 'service.salon.appointment',
            'laundry_order' => 'service.laundry.order',
            'travel_group' => 'service.travel.package',
            'travel_booking' => 'service.travel.booking',
            'contract_project' => 'service.contractor.project',
            'press_job' => 'service.press.job',
            'freelance_project' => 'service.freelance.project',
            'mosque_project' => 'community.mosque.cost',
            'building_work' => 'community.building.cost',
            'club_program' => 'community.club.program',
            'home_saving' => 'home.personal.saving', // batch 32 (M52.03)
            'mill_run' => 'agri.rice_mill.mill', 'tailor_order' => 'commerce.tailoring.order', // batch 37
            'repair_ticket' => 'commerce.phone_shop.repair', // batch 38 (M63.03)
            'event_booking' => 'service.events.booking', // batch 40 (M68.01)
            'gear_hire' => 'service.events.hire', 'hotel_stay' => 'service.hotel.booking', 'factory_order' => 'commerce.factory.order', // batch 41
            'furniture_order' => 'commerce.furniture.order', 'brick_season' => 'commerce.brick.season', // batch 42
            'coaching_batch' => 'education.coaching.batch', // batch 43
            'tuition' => 'education.tutor.student', // batch 44
            'chamber_place' => 'health.chamber.place', // batch 45
            'garage_job' => 'service.garage.job', 'hatch_run' => 'agri.fishery.hatchery', // batch 47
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
        // M07.03 (batch 50): an advance above so many days of the daily wage is asked about again; days after which a wage still owed
        // and an advance still out are marked on the list.
        'advance_warn_days' => 30,
        'dues_old_days' => 14,
        'advance_old_days' => 60,
        // NTF-20 (batch 51): when the reminder of the pay day goes, Dhaka time.
        'pay_day_time' => '07:00',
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

    // Batch 4 (MS2): vouchers, purchases, sales, loans, profit and loss, cash book, income and expense, dues.
    'vouchers' => [
        'types' => [
            'opening_balance' => 'App\\Modules\\Vouchers\\Support\\Types\\OpeningBalanceType',
            'account_transfer' => 'App\\Modules\\Vouchers\\Support\\Types\\AccountTransferType',
            'owner_money' => 'App\\Modules\\Vouchers\\Support\\Types\\OwnerMoneyType',
            'inter_business' => 'App\\Modules\\Vouchers\\Support\\Types\\InterBusinessType',
            'purchase' => 'App\\Modules\\Purchases\\Support\\Types\\PurchaseType',
            'purchase_return' => 'App\\Modules\\Purchases\\Support\\Types\\PurchaseReturnType',
            'supplier_payment' => 'App\\Modules\\Purchases\\Support\\Types\\SupplierPaymentType',
            'sale' => 'App\\Modules\\Sales\\Support\\Types\\SaleType',
            'sale_return' => 'App\\Modules\\Sales\\Support\\Types\\SaleReturnType',
            'collection' => 'App\\Modules\\Sales\\Support\\Types\\CollectionType',
            'expense' => 'App\\Modules\\IncomeExpense\\Support\\Types\\ExpenseType',
            'income' => 'App\\Modules\\IncomeExpense\\Support\\Types\\IncomeType',
            'cash_count' => 'App\\Modules\\Cashbook\\Support\\Types\\CashCountType',
            'loan_received' => 'App\\Modules\\Loans\\Support\\Types\\LoanReceivedType',
            'loan_repayment' => 'App\\Modules\\Loans\\Support\\Types\\LoanRepaymentType',
            'loan_given' => 'App\\Modules\\Loans\\Support\\Types\\LoanGivenType',
            'loan_collected' => 'App\\Modules\\Loans\\Support\\Types\\LoanCollectedType',
            'staff_advance' => 'App\\Modules\\PettyCash\\Support\\Types\\StaffAdvanceType',
            'staff_settlement' => 'App\\Modules\\PettyCash\\Support\\Types\\StaffSettlementType',
            // Batch 21: buying a thing in instalments (M13.10); a driver's day and what he hands in (M38.01, M38.02).
            'asset_purchase' => 'App\\Modules\\Instalments\\Support\\Types\\AssetPurchaseType',
            'asset_instalment' => 'App\\Modules\\Instalments\\Support\\Types\\AssetInstalmentType',
            'daily_due' => 'App\\Modules\\DailyDeposits\\Support\\Types\\DailyDueType',
            'daily_deposit' => 'App\\Modules\\DailyDeposits\\Support\\Types\\DailyDepositType',
            // Batch 22: what a driver is let off, and what will never come (M38.04).
            'daily_waiver' => 'App\\Modules\\DailyDeposits\\Support\\Types\\DailyWaiverType',
            // Batch 32 (M52.03).
            'home_saving' => 'App\\Modules\\HomeSavings\\Support\\Types\\HomeSavingType',
            'home_saving_back' => 'App\\Modules\\HomeSavings\\Support\\Types\\HomeSavingBackType',
            'loan_let_off' => 'App\\Modules\\HomeLending\\Support\\Types\\LoanLetOffType',
            'daily_write_off' => 'App\\Modules\\DailyDeposits\\Support\\Types\\DailyWriteOffType',
            // Batch 24 (M37.06): what an accident or a fine costs, the driver's part, and money from an insurer or the other side.
            'incident_cost' => 'App\\Modules\\VehicleIncidents\\Support\\Types\\IncidentCostType',
            'incident_share' => 'App\\Modules\\VehicleIncidents\\Support\\Types\\IncidentShareType',
            'incident_recovery' => 'App\\Modules\\VehicleIncidents\\Support\\Types\\IncidentRecoveryType',
            // Batch 23 (M81.11): HisabDali's fee in a service bill, what of a bill is let off, and that fee handed on to HisabDali.
            'service_fee' => 'App\\Modules\\ServiceBooks\\Support\\Types\\ServiceFeeType',
            'service_let_off' => 'App\\Modules\\ServiceBooks\\Support\\Types\\ServiceLetOffType',
            'service_fee_paid' => 'App\\Modules\\ServiceBooks\\Support\\Types\\ServiceFeePaidType',
            // Batch 24 (M39.04): the freight of a trip, money of its customer, and what less was paid than agreed.
            'trip_freight' => 'App\\Modules\\Trips\\Support\\Types\\TripFreightType',
            'trip_receipt' => 'App\\Modules\\Trips\\Support\\Types\\TripReceiptType',
            'trip_reduction' => 'App\\Modules\\Trips\\Support\\Types\\TripReductionType',
            // Batch 24 (M39.03): a rented vehicle: money in, the security deposit, the bill, the deposit settled, rent given back.
            'rental_receipt' => 'App\\Modules\\Rentals\\Support\\Types\\RentalReceiptType',
            'rental_deposit' => 'App\\Modules\\Rentals\\Support\\Types\\RentalDepositType',
            'rental_invoice' => 'App\\Modules\\Rentals\\Support\\Types\\RentalInvoiceType',
            'rental_deposit_back' => 'App\\Modules\\Rentals\\Support\\Types\\RentalDepositBackType',
            'rental_refund' => 'App\\Modules\\Rentals\\Support\\Types\\RentalRefundType',
            // Batch 27 (M44.03): bookings of a travel agency.
            'travel_receipt' => 'App\\Modules\\TravelBookings\\Support\\Types\\TravelReceiptType',
            'travel_refund' => 'App\\Modules\\TravelBookings\\Support\\Types\\TravelRefundType',
            'travel_income' => 'App\\Modules\\TravelBookings\\Support\\Types\\TravelIncomeType',
            // Batch 28 (M44.05): a cost of a group, the costs taken in when it leaves, and what of a cost comes back or is lost.
            'travel_cost' => 'App\\Modules\\TravelCosts\\Support\\Types\\TravelCostType',
            'travel_cost_done' => 'App\\Modules\\TravelCosts\\Support\\Types\\TravelCostDoneType',
            'travel_cost_back' => 'App\\Modules\\TravelCosts\\Support\\Types\\TravelCostBackType',
            // Batch 24 (M37.05): parts out of the own stock put into a vehicle.
            'vehicle_parts' => 'App\\Modules\\VehicleCosts\\Support\\VehiclePartsType',
            // Batch 26 (M40.03): the day of a city bus, its income shared among the owners, and money given to one of them.
            'bus_day' => 'App\\Modules\\CityBus\\Support\\Types\\BusDayType',
            'bus_share' => 'App\\Modules\\CityBus\\Support\\Types\\BusShareType',
            'bus_owner_pay' => 'App\\Modules\\CityBus\\Support\\Types\\BusOwnerPayType',
            // Batch 25 (M40.02): fuel out of the own stock into a vehicle.
            'vehicle_fuel' => 'App\\Modules\\FuelLogs\\Support\\Types\\VehicleFuelType',
            // Batch 26 (M40.04): a night's charging of one vehicle, or its bill of a month.
            'charge_bill' => 'App\\Modules\\ChargingGarage\\Support\\Types\\ChargeBillType',
            // Batch 26 (M42.03): packages and membership cards of a salon.
            'salon_package' => 'App\\Modules\\SalonPackages\\Support\\Types\\SalonPackageType',
            'salon_package_use' => 'App\\Modules\\SalonPackages\\Support\\Types\\SalonPackageUseType',
            'salon_package_end' => 'App\\Modules\\SalonPackages\\Support\\Types\\SalonPackageEndType',
            'salon_package_back' => 'App\\Modules\\SalonPackages\\Support\\Types\\SalonPackageBackType',
            // Batch 48 (M81.16): yearly contracts of services.
            'service_plan' => 'App\\Modules\\ServicePlans\\Support\\Types\\ServicePlanType',
            'service_plan_pay' => 'App\\Modules\\ServicePlans\\Support\\Types\\ServicePlanPayType',
            'service_plan_visit' => 'App\\Modules\\ServicePlans\\Support\\Types\\ServicePlanVisitType',
            'service_plan_end' => 'App\\Modules\\ServicePlans\\Support\\Types\\ServicePlanEndType',
            // Batch 50 (M07.03): money between a farm and its workers.
            'wage_advance' => 'App\\Modules\\Labour\\Support\\Types\\WageAdvanceType',
            'advance_return' => 'App\\Modules\\Labour\\Support\\Types\\AdvanceReturnType',
            'wage_payment' => 'App\\Modules\\Labour\\Support\\Types\\WagePaymentType',
            'salon_card' => 'App\\Modules\\SalonPackages\\Support\\Types\\SalonCardType',
            'salon_card_back' => 'App\\Modules\\SalonPackages\\Support\\Types\\SalonCardBackType',
            // Batch 27 (M44.04): air tickets sold, and given back.
            'air_ticket' => 'App\\Modules\\AirTickets\\Support\\Types\\AirTicketType',
            'air_ticket_refund' => 'App\\Modules\\AirTickets\\Support\\Types\\AirTicketRefundType',
            // Batch 28 (M45.05): bills of a contractor, the client's money, securities.
            'con_bill' => 'App\\Modules\\ConBills\\Support\\Types\\ConBillType',
            'con_receipt' => 'App\\Modules\\ConBills\\Support\\Types\\ConReceiptType',
            'con_security' => 'App\\Modules\\ConBills\\Support\\Types\\ConSecurityType',
            'con_settle' => 'App\\Modules\\ConBills\\Support\\Types\\ConSettleType',
            // Batch 29 (M46.04, M46.05): paper and ink used on a printing job; bills of printing work done outside.
            'press_use' => 'App\\Modules\\PressStock\\Support\\Types\\PressUseType',
            'press_outside' => 'App\\Modules\\PressOutside\\Support\\Types\\PressOutsideType',
            // Batch 29 (M47.04): work of the team of a freelancer, and money given for it.
            'free_team' => 'App\\Modules\\FreeTeam\\Support\\Types\\FreeTeamType',
            'free_team_pay' => 'App\\Modules\\FreeTeam\\Support\\Types\\FreeTeamPayType',
            // Batch 30 (M48.03).
            'mosque_wage' => 'App\\Modules\\MosquePay\\Support\\Types\\MosqueWageType',
            'mosque_wage_pay' => 'App\\Modules\\MosquePay\\Support\\Types\\MosqueWagePayType',
            // Batch 30 (M49.01): admission fee and shares of a member of an association.
            'coop_join' => 'App\\Modules\\CoopMembers\\Support\\Types\\CoopJoinType',
            'coop_share_back' => 'App\\Modules\\CoopMembers\\Support\\Types\\CoopShareBackType',
            'coop_loan_let' => 'App\\Modules\\CoopLoans\\Support\\Types\\CoopLoanLetType', // batch 30 (M49.03)
            // Batch 30 (M49.02): savings of the members of an association, taken and paid back.
            'coop_saving' => 'App\\Modules\\CoopSavings\\Support\\Types\\CoopSavingType',
            'coop_saving_back' => 'App\\Modules\\CoopSavings\\Support\\Types\\CoopSavingBackType',
            // Batch 31 (M49.05): the profit of a year shared out by an association, and what is given of it.
            'coop_profit' => 'App\\Modules\\CoopProfit\\Support\\Types\\CoopProfitType',
            'coop_profit_pay' => 'App\\Modules\\CoopProfit\\Support\\Types\\CoopProfitPayType',
            // Batch 31 (M50.02): what the flats of a building pay.
            'flat_charge' => 'App\\Modules\\FlatCharges\\Support\\Types\\FlatChargeType',
            // Batch 29 (M47.02): invoices of a freelancer and the money of the clients.
            'free_invoice' => 'App\\Modules\\FreeInvoices\\Support\\Types\\FreeInvoiceType',
            'free_receipt' => 'App\\Modules\\FreeInvoices\\Support\\Types\\FreeReceiptType',
            // Batch 29 (M47.03): money out of a wallet of a freelancer, its fees and corrections.
            'free_withdraw' => 'App\\Modules\\FreeMoney\\Support\\Types\\FreeWithdrawType',
            'free_wallet' => 'App\\Modules\\FreeMoney\\Support\\Types\\FreeWalletType',
            // Batch 30 (M48.05): money of one fund of a mosque becomes money of another.
            'fund_move' => 'App\\Modules\\Funds\\Support\\Types\\FundMoveType',
            // Batch 30 (M48.02): money given to a mosque.
            'mosque_donation' => 'App\\Modules\\MosqueDonations\\Support\\Types\\MosqueDonationType',
            'club_gift' => 'App\\Modules\\ClubGifts\\Support\\Types\\ClubGiftType', // batch 31 (M51.02)
            'family_cost' => 'App\\Modules\\Family\\Support\\Types\\FamilyCostType', // batch 32 (M53.02)
            'family_give' => 'App\\Modules\\Family\\Support\\Types\\FamilyGiveType',
            // Batch 33 (M54): the accounts of the members of a mess.
            'mess_give' => 'App\\Modules\\MessMoney\\Support\\Types\\MessGiveType',
            'mess_own_cost' => 'App\\Modules\\MessMoney\\Support\\Types\\MessOwnCostType',
            'mess_back' => 'App\\Modules\\MessMoney\\Support\\Types\\MessBackType',
            'mess_share' => 'App\\Modules\\MessMoney\\Support\\Types\\MessShareType',
            'mess_start' => 'App\\Modules\\MessMoney\\Support\\Types\\MessStartType',
            // Batch 34 (M55.03 to M55.05): what a tenant owes and the advance held.
            'rent_bill' => 'App\\Modules\\RentMoney\\Support\\Types\\RentBillType',
            'rent_take' => 'App\\Modules\\RentMoney\\Support\\Types\\RentTakeType',
            'rent_advance' => 'App\\Modules\\RentMoney\\Support\\Types\\RentAdvanceType',
            'rent_advance_back' => 'App\\Modules\\RentMoney\\Support\\Types\\RentAdvanceBackType',
            'rent_set_off' => 'App\\Modules\\RentMoney\\Support\\Types\\RentSetOffType',
            'rent_let_off' => 'App\\Modules\\RentMoney\\Support\\Types\\RentLetOffType',
            'rent_back' => 'App\\Modules\\RentMoney\\Support\\Types\\RentBackType',
            'rent_start' => 'App\\Modules\\RentMoney\\Support\\Types\\RentStartType',
            'rent_move' => 'App\\Modules\\RentMoney\\Support\\Types\\RentMoveType',
            // Batch 25 (M30.02): feed, medicine or lime out of the own stock for animals and fish.
            'livestock_use' => 'App\\Modules\\Livestock\\Support\\LivestockUseType',
            'party_set_off' => 'App\\Modules\\SetOffs\\Support\\PartySetOffType', // batch 35 (M57.06, M13.05)
            'advance_back' => 'App\\Modules\\BuyerAdvances\\Support\\AdvanceBackType', // batch 36 (M59.04)
            'supplier_bonus' => 'App\\Modules\\CompanyDues\\Support\\SupplierBonusType', // batch 36 (M60.03)
            'mill_run' => 'App\\Modules\\MillRuns\\Support\\MillRunType', // batch 37 (M61.01)
            'lender_money' => 'App\\Modules\\SackAdvances\\Support\\LenderMoneyType', // batch 37 (M61.04)
            'tailor_wage' => 'App\\Modules\\TailorWages\\Support\\Types\\TailorWageType', // batch 38 (M62.04)
            'tailor_wage_pay' => 'App\\Modules\\TailorWages\\Support\\Types\\TailorWagePayType',
            'mfs_entry' => 'App\\Modules\\MfsEntries\\Support\\Types\\MfsEntryType', // batch 39 (M65.02, M65.04)
            'mfs_commission' => 'App\\Modules\\MfsEntries\\Support\\Types\\MfsCommissionType', // batch 39 (M65.03)
            'recharge_load' => 'App\\Modules\\MfsEntries\\Support\\Types\\RechargeLoadType', // batch 39 (M65.04)
            'bake_run' => 'App\\Modules\\BakeBatches\\Support\\BakeRunType', // batch 40 (M67.02)
            'baker_wage' => 'App\\Modules\\BakerWages\\Support\\Types\\BakerWageType', // batch 40 (M67.05)
            'baker_wage_pay' => 'App\\Modules\\BakerWages\\Support\\Types\\BakerWagePayType', // batch 40 (M67.05)
            'event_use' => 'App\\Modules\\EventCosts\\Support\\EventUseType', // batch 40 (M68.04)
            'gear_deposit' => 'App\\Modules\\GearHires\\Support\\Types\\GearDepositType', // batch 41 (M68.05)
            'gear_deposit_back' => 'App\\Modules\\GearHires\\Support\\Types\\GearDepositBackType', // batch 41 (M68.05)
            'hotel_agent_due' => 'App\\Modules\\HotelAgents\\Support\\HotelAgentDueType', // batch 41 (M69.05)
            'factory_run' => 'App\\Modules\\FactoryOrders\\Support\\FactoryRunType', // batch 41 (M70.02)
            'factory_wage' => 'App\\Modules\\WorkWages\\Support\\Types\\FactoryWageType', // batch 42 (M70.03)
            'factory_wage_pay' => 'App\\Modules\\WorkWages\\Support\\Types\\FactoryWagePayType', // batch 42 (M70.03)
            'furniture_wage' => 'App\\Modules\\WorkWages\\Support\\Types\\FurnitureWageType', // batch 42 (M71.03)
            'furniture_wage_pay' => 'App\\Modules\\WorkWages\\Support\\Types\\FurnitureWagePayType', // batch 42 (M71.03)
            'brick_wage' => 'App\\Modules\\WorkWages\\Support\\Types\\BrickWageType', // batch 42 (M72.03)
            'brick_wage_pay' => 'App\\Modules\\WorkWages\\Support\\Types\\BrickWagePayType', // batch 42 (M72.03)
            'brick_dadon_off' => 'App\\Modules\\BrickDadons\\Support\\DadonOffType', // batch 42 (M72.03)
            'brick_use' => 'App\\Modules\\BrickCosts\\Support\\BrickUseType', // batch 42 (M72.02)
            'furniture_run' => 'App\\Modules\\FurnitureMakes\\Support\\FurnitureRunType', // batch 42 (M71.02)
            'furniture_use' => 'App\\Modules\\FurnitureMakes\\Support\\FurnitureUseType', // batch 42 (M71.01)
            'brick_stock' => 'App\\Modules\\BrickGoods\\Support\\BrickStockType', // batch 43 (M72.04)
            'brick_worth' => 'App\\Modules\\BrickGoods\\Support\\BrickWorthType', // batch 44
            'school_fee' => 'App\\Modules\\EduFees\\Support\\Types\\SchoolFeeType', // batch 43 (M73.02)
            'coaching_fee' => 'App\\Modules\\EduFees\\Support\\Types\\CoachingFeeType', // batch 43 (M74.02)
            'school_wage' => 'App\\Modules\\MosquePay\\Support\\Types\\SchoolWageType', // batch 43 (M73.04)
            'school_wage_pay' => 'App\\Modules\\MosquePay\\Support\\Types\\SchoolWagePayType', // batch 43 (M73.04)
            'tutor_fee' => 'App\\Modules\\EduFees\\Support\\Types\\TutorFeeType', // batch 44 (M75.02)
            'coaching_pay' => 'App\\Modules\\EduPay\\Support\\Types\\CoachingPayType', // batch 44 (M74.04)
            'coaching_pay_out' => 'App\\Modules\\EduPay\\Support\\Types\\CoachingPayOutType', // batch 44 (M74.04)
            'chamber_fee' => 'App\\Modules\\ChamberFees\\Support\\ChamberFeeType', // batch 44 (M76.02)
            'chamber_wage' => 'App\\Modules\\MosquePay\\Support\\Types\\ChamberWageType', // batch 44 (M76.03)
            'chamber_wage_pay' => 'App\\Modules\\MosquePay\\Support\\Types\\ChamberWagePayType', // batch 44 (M76.03)
            'diag_receipt' => 'App\\Modules\\DiagBills\\Support\\DiagReceiptType', // batch 45 (M77.02)
            'diag_refund' => 'App\\Modules\\DiagBills\\Support\\DiagRefundType', // batch 45 (M77.02)
            'diag_reagent' => 'App\\Modules\\DiagReagents\\Support\\ReagentUseType', // batch 45 (M77.04)
            'referral_fee' => 'App\\Modules\\DiagReferrers\\Support\\ReferralFeeType', // batch 45 (M77.03)
            'referral_fee_pay' => 'App\\Modules\\DiagReferrers\\Support\\ReferralFeePayType', // batch 45 (M77.03)
            'dish_use' => 'App\\Modules\\DishUses\\Support\\DishUseType', // batch 46 (M82.03)
            'med_return' => 'App\\Modules\\MedReturns\\Support\\MedReturnType', // batch 46 (M83.04)
            'med_return_end' => 'App\\Modules\\MedReturns\\Support\\MedReturnEndType', // batch 46 (M83.04)
            'garage_wage' => 'App\\Modules\\WorkWages\\Support\\Types\\GarageWageType', // batch 47 (M84.04)
            'garage_wage_pay' => 'App\\Modules\\WorkWages\\Support\\Types\\GarageWagePayType', // batch 47 (M84.04)
            'hatch_use' => 'App\\Modules\\Hatchery\\Support\\HatchUseType', // batch 47 (M85.05)
            'school_gift' => 'App\\Modules\\SchoolGifts\\Support\\SchoolGiftType', // batch 43 (M73.05)
            'livestock_purchase' => 'App\\Modules\\LivestockBooks\\Support\\Types\\LivestockPurchaseType',
            'livestock_sale' => 'App\\Modules\\LivestockBooks\\Support\\Types\\LivestockSaleType',
            'livestock_home_use' => 'App\\Modules\\LivestockBooks\\Support\\Types\\LivestockHomeUseType',
            // Batch 25 (M33.05): the cost of an asset put in the books, its depreciation, and an asset sold, given up or lost.
            'asset_cost' => 'App\\Modules\\Depreciation\\Support\\Types\\AssetCostType',
            'depreciation' => 'App\\Modules\\Depreciation\\Support\\Types\\DepreciationType',
            'asset_disposal' => 'App\\Modules\\Depreciation\\Support\\Types\\AssetDisposalType',
            // Batch 26 (M42.04, M42.05): commission of a salon's staff, money given of it, and cosmetics used on customers.
            'salon_commission' => 'App\\Modules\\SalonCommission\\Support\\Types\\SalonCommissionType',
            'salon_commission_paid' => 'App\\Modules\\SalonCommission\\Support\\Types\\SalonCommissionPaidType',
            'salon_use' => 'App\\Modules\\SalonSupplies\\Support\\SalonUseType',
            'input_use' => 'App\\Modules\\InputUse\\Support\\InputUseType',
            'crop_other_use' => 'App\\Modules\\CropUses\\Support\\CropUseType',
            // Batch 26 (M79.10): tax kept from salaries and deposited, money into and out of the provident fund, gratuity set aside.
            'staff_tax_deposit' => 'App\\Modules\\StaffFunds\\Support\\Types\\StaffTaxDepositType',
            'staff_fund_in' => 'App\\Modules\\StaffFunds\\Support\\Types\\StaffFundInType',
            'staff_fund_out' => 'App\\Modules\\StaffFunds\\Support\\Types\\StaffFundOutType',
            'gratuity_set' => 'App\\Modules\\StaffFunds\\Support\\Types\\GratuitySetType',
            // Batch 26 (M13.19): zakat given out of the money of the business.
            'zakat_paid' => 'App\\Modules\\Zakat\\Support\\Types\\ZakatPaidType',
            // Batch 27 (M43.05): what a laundry pays for clothes that cannot be found or were spoilt.
            'laundry_claim' => 'App\\Modules\\LaundryClaims\\Support\\Types\\LaundryClaimType',
            'laundry_refund' => 'App\\Modules\\LaundryBills\\Support\\Types\\LaundryRefundType',
            // Batch 28 (M45.04): materials used on a contractor's site, or missing there.
            'con_material' => 'App\\Modules\\ConMaterials\\Support\\Types\\ConMaterialType',
        ],
        'prefixes' => [
            'opening_balance' => 'OB',
            'account_transfer' => 'TR',
            'owner_money' => 'OM',
            'inter_business' => 'IB',
            'purchase' => 'PU',
            'purchase_return' => 'PR',
            'supplier_payment' => 'SP',
            'sale' => 'SL',
            'sale_return' => 'SR',
            'collection' => 'CL',
            'expense' => 'EX',
            'income' => 'IN',
            'cash_count' => 'CA',
            'loan_received' => 'LR',
            'loan_repayment' => 'LP',
            'loan_given' => 'LG',
            'loan_collected' => 'LC',
            'staff_advance' => 'SV',
            'staff_settlement' => 'SS',
            'asset_purchase' => 'AP',
            'asset_instalment' => 'AI',
            'daily_due' => 'DD',
            'daily_deposit' => 'DP',
            'daily_waiver' => 'DW',
            'home_saving' => 'HJ', 'home_saving_back' => 'HO', 'loan_let_off' => 'LW', // batch 32 (M52.03, M52.04)
            'daily_write_off' => 'DB',
            'incident_cost' => 'VI',
            'incident_share' => 'VS',
            'incident_recovery' => 'VR',
            'service_fee' => 'SF',
            'service_let_off' => 'SD',
            'service_fee_paid' => 'SG',
            'trip_freight' => 'TF',
            'trip_receipt' => 'TC',
            'trip_reduction' => 'TD',
            'rental_receipt' => 'RC',
            'rental_deposit' => 'RD',
            'rental_invoice' => 'RI',
            'rental_deposit_back' => 'RF',
            'rental_refund' => 'RM',
            'travel_receipt' => 'TM', 'travel_refund' => 'TK', 'travel_income' => 'TI',
            'travel_cost' => 'TB', 'travel_cost_done' => 'TJ', 'travel_cost_back' => 'TQ',
            'vehicle_parts' => 'VP',
            'asset_cost' => 'AC',
            'depreciation' => 'DE',
            'asset_disposal' => 'AX',
            'vehicle_fuel' => 'VF',
            'bus_day' => 'BD',
            'bus_share' => 'BO',
            'bus_owner_pay' => 'BY',
            'charge_bill' => 'BC',
            'salon_package' => 'PK',
            'salon_package_use' => 'PV',
            'salon_package_end' => 'PE',
            'salon_package_back' => 'PB',
            'service_plan' => 'YC',
            'service_plan_pay' => 'YM',
            'service_plan_visit' => 'YV',
            'service_plan_end' => 'YE',
            'wage_advance' => 'WA', 'advance_return' => 'AR', 'wage_payment' => 'WY', // batch 50 (M07.03); WP is that of a factory
            'salon_card' => 'MF',
            'salon_card_back' => 'MB',
            'air_ticket' => 'TT',
            'air_ticket_refund' => 'TU',
            'con_bill' => 'WB', 'con_receipt' => 'WR', 'con_security' => 'WS', 'con_settle' => 'WT',
            'press_use' => 'WU', 'press_outside' => 'WO', // batch 29 (M46.04, M46.05)
            'free_team' => 'FT', 'free_team_pay' => 'FE',
            'mosque_wage' => 'MW', 'mosque_wage_pay' => 'MP', // batch 30 (M48.03)
            'coop_join' => 'GJ', 'coop_share_back' => 'GB', // batch 30 (M49.01)
            'coop_loan_let' => 'GX', // batch 30 (M49.03)
            'coop_saving' => 'GS', 'coop_saving_back' => 'GW', // batch 30 (M49.02)
            'coop_profit' => 'GP', 'coop_profit_pay' => 'GD', // batch 31 (M49.05)
            'flat_charge' => 'HC', // batch 31 (M50.02)
            'free_invoice' => 'FV', 'free_receipt' => 'FR',
            'free_withdraw' => 'FW', 'free_wallet' => 'FX',
            'fund_move' => 'MV',
            'mosque_donation' => 'MD', // batch 30 (M48.02)
            'club_gift' => 'NC', // batch 31 (M51.02)
            'family_cost' => 'FA', // batch 32 (M53.02)
            'family_give' => 'FG',
            'mess_give' => 'EG', 'mess_own_cost' => 'EO', 'mess_back' => 'EB', 'mess_share' => 'EH', 'mess_start' => 'ET', // batch 33 (M54)
            'rent_bill' => 'BR', 'rent_take' => 'BK', 'rent_advance' => 'BA', 'rent_advance_back' => 'BF', 'rent_set_off' => 'BS', 'rent_let_off' => 'BN', 'rent_back' => 'BG', 'rent_start' => 'BT', 'rent_move' => 'BM', // batch 34 (M55)
            'livestock_use' => 'LU',
            'party_set_off' => 'KT', // batch 35
            'advance_back' => 'KF', 'supplier_bonus' => 'KB', // batch 36
            'mill_run' => 'MN', 'lender_money' => 'KL', // batch 37
            'tailor_wage' => 'DM', 'tailor_wage_pay' => 'DT', // batch 38 (M62.04)
            'mfs_entry' => 'AE', 'mfs_commission' => 'AK', 'recharge_load' => 'AL', // batch 39 (M65)
            'bake_run' => 'AU', 'baker_wage' => 'AV', 'baker_wage_pay' => 'AW', 'event_use' => 'AZ', // batch 40 (M67, M68)
            'gear_deposit' => 'GE', 'gear_deposit_back' => 'GF', 'hotel_agent_due' => 'HG', 'factory_run' => 'FN', // batch 41 (M68, M69, M70)
            'factory_wage' => 'WG', 'factory_wage_pay' => 'WP', 'furniture_wage' => 'UG', 'furniture_wage_pay' => 'UP', 'brick_wage' => 'XG', 'brick_wage_pay' => 'XP', 'brick_dadon_off' => 'DJ', 'brick_use' => 'BX', 'furniture_run' => 'FU', 'furniture_use' => 'FM', // batch 42 (M70, M71, M72)
            'brick_worth' => 'BV', // batch 44
            'brick_stock' => 'BQ', 'school_fee' => 'EF', 'coaching_fee' => 'EZ', 'school_wage' => 'EW', 'school_wage_pay' => 'EY', 'school_gift' => 'EN', // batch 43 (M72, M73, M74)
            'tutor_fee' => 'EU', 'coaching_pay' => 'ED', 'coaching_pay_out' => 'CS', 'chamber_fee' => 'HF', 'chamber_wage' => 'HW', 'chamber_wage_pay' => 'CM', // batch 44 (M74, M75, M76)
            'diag_receipt' => 'DF', 'diag_refund' => 'DK', 'diag_reagent' => 'DV', 'referral_fee' => 'DH', 'referral_fee_pay' => 'DY', // batch 45 (M77)
            'dish_use' => 'RU', 'med_return' => 'RK', 'med_return_end' => 'RG', // batch 46 (M82, M83)
            'garage_wage' => 'GM', 'garage_wage_pay' => 'GY', 'hatch_use' => 'HU', // batch 47 (M84, M85)
            'livestock_purchase' => 'LB',
            'livestock_sale' => 'LS',
            'livestock_home_use' => 'LH',
            'salon_commission' => 'CO',
            'salon_commission_paid' => 'CP',
            'salon_use' => 'SU',
            'input_use' => 'IU',
            'crop_other_use' => 'OU',
            'staff_tax_deposit' => 'TX',
            'staff_fund_in' => 'FI',
            'staff_fund_out' => 'FO',
            'gratuity_set' => 'GR',
            'zakat_paid' => 'ZK',
            'laundry_claim' => 'LM', // batch 27 (M43.05)
            'con_material' => 'WM', // batch 28 (M45.04)
            'laundry_refund' => 'LX',
        ],
        'owner_money_prefixes' => [
            'in' => 'OC',
            'out' => 'OD',
        ],
        'web_device_code' => 'SRV0',
        'sequence_digits' => 4,
        'reason' => [10, 250],
        'max_lines' => 499,
        'per_page' => 25,
        'list_default_days' => 31,
        'owner_only_reverse' => false,
        'opening_party_codes' => ['1100', '1110', '2010', '2020'],
        'opening_rows_max' => 60,
        'view_keys' => [
            'opening_balance' => 'core.ledger.opening.view',
            'account_transfer' => 'core.ledger.transfer.view',
            'owner_money' => 'core.ledger.owner_money.view',
            'inter_business' => 'core.ledger.inter_business.view',
            'purchase' => 'core.purchase.purchase.view',
            'purchase_return' => 'core.purchase.purchase.view',
            'supplier_payment' => 'core.purchase.purchase.view',
            'sale' => 'core.sales.sale.view',
            'sale_return' => 'core.sales.sale.view',
            'collection' => 'core.sales.collection.view',
            'expense' => 'core.ledger.expense.view',
            'income' => 'core.ledger.income.view',
            'cash_count' => 'core.ledger.ledger.view',
            'loan_received' => 'core.ledger.loan.view',
            'loan_repayment' => 'core.ledger.loan.view',
            'loan_given' => 'core.ledger.loan.view',
            'loan_collected' => 'core.ledger.loan.view',
            'staff_advance' => 'core.ledger.staff.view',
            'staff_settlement' => 'core.ledger.staff.view',
            'asset_purchase' => 'core.ledger.instalment.view',
            'asset_instalment' => 'core.ledger.instalment.view',
            'daily_due' => 'transport.collection.deposit.view',
            'daily_deposit' => 'transport.collection.deposit.view',
            'salon_package' => 'service.salon.package.view',
            'salon_package_use' => 'service.salon.package.view',
            'salon_package_end' => 'service.salon.package.view',
            'salon_package_back' => 'service.salon.package.view',
            'service_plan' => 'commerce.service.plan.view',
            'service_plan_pay' => 'commerce.service.plan.view',
            'service_plan_visit' => 'commerce.service.plan.view',
            'service_plan_end' => 'commerce.service.plan.view',
            'wage_advance' => 'agri.labor.wage.view', 'advance_return' => 'agri.labor.wage.view', 'wage_payment' => 'agri.labor.wage.view', // batch 50 (M07.03)
            'salon_card' => 'service.salon.package.view',
            'salon_card_back' => 'service.salon.package.view',
            // Their page shows what the airline took: only for who may see the buying price (M44.04).
            'air_ticket' => 'service.travel.ticket.cost',
            'air_ticket_refund' => 'service.travel.ticket.cost',
            'con_bill' => 'service.contractor.bill.view', 'con_receipt' => 'service.contractor.bill.view', 'con_security' => 'service.contractor.bill.view', 'con_settle' => 'service.contractor.bill.view',
            'press_use' => 'service.press.estimate.cost', 'press_outside' => 'service.press.outside.bill', // batch 29 (M46.04, M46.05)
            'free_team' => 'service.freelance.team.view', 'free_team_pay' => 'service.freelance.team.view',
            'mosque_wage' => 'community.mosque.pay.view', 'mosque_wage_pay' => 'community.mosque.pay.view', // batch 30 (M48.03)
            'coop_join' => 'community.association.member.view', 'coop_share_back' => 'community.association.member.view', // batch 30 (M49.01)
            'coop_loan_let' => 'community.association.loan.view', // batch 30 (M49.03)
            'coop_saving' => 'community.association.saving.view', 'coop_saving_back' => 'community.association.saving.view', // batch 30 (M49.02)
            'coop_profit' => 'community.association.profit.view', 'coop_profit_pay' => 'community.association.profit.view', // batch 31 (M49.05)
            'flat_charge' => 'community.building.charge.view', // batch 31 (M50.02)
            'free_invoice' => 'service.freelance.invoice.view', 'free_receipt' => 'service.freelance.invoice.view',
            'free_withdraw' => 'service.freelance.wallet.view', 'free_wallet' => 'service.freelance.wallet.view',
            'fund_move' => 'community.mosque.fund.view',
            'mosque_donation' => 'community.mosque.donation.view', // batch 30 (M48.02)
            'club_gift' => 'community.club.gift.view', // batch 31 (M51.02)
            // Batch 32 (M53.02): with the books, not with home.family.spend.view, which a member who sees only the own costs holds too.
            'family_cost' => 'home.personal.money.view',
            'family_give' => 'home.personal.money.view',
            'mess_give' => 'home.mess.cost.view', 'mess_own_cost' => 'home.mess.cost.view', 'mess_back' => 'home.mess.account.view', 'mess_share' => 'home.mess.account.view', 'mess_start' => 'home.mess.account.view', // batch 33 (M54)
            'rent_bill' => 'home.rent.bill.view', 'rent_take' => 'home.rent.bill.view', 'rent_advance' => 'home.rent.advance.view', 'rent_advance_back' => 'home.rent.advance.view', 'rent_set_off' => 'home.rent.advance.view', 'rent_let_off' => 'home.rent.bill.view', 'rent_back' => 'home.rent.advance.view', 'rent_start' => 'home.rent.advance.view', 'rent_move' => 'home.rent.advance.view', // batch 34 (M55)
            'daily_waiver' => 'transport.collection.deposit.view',
            'home_saving' => 'home.personal.saving.view', 'home_saving_back' => 'home.personal.saving.view', 'loan_let_off' => 'home.personal.lending.view', // batch 32 (M52.03, M52.04)
            'daily_write_off' => 'transport.collection.deposit.view',
            'incident_cost' => 'transport.vehicle.incident.view',
            'incident_share' => 'transport.vehicle.incident.view',
            'incident_recovery' => 'transport.vehicle.incident.view',
            'service_fee' => 'commerce.service.money.view',
            'service_let_off' => 'commerce.service.money.view',
            'service_fee_paid' => 'commerce.service.money.view',
            'trip_freight' => 'transport.trip.trip.view',
            'trip_receipt' => 'transport.trip.trip.view',
            'trip_reduction' => 'transport.trip.trip.view',
            'rental_receipt' => 'transport.rental.booking.view',
            'rental_deposit' => 'transport.rental.booking.view',
            'rental_invoice' => 'transport.rental.booking.view',
            'rental_deposit_back' => 'transport.rental.booking.view',
            'rental_refund' => 'transport.rental.booking.view',
            'travel_receipt' => 'service.travel.booking.view', 'travel_refund' => 'service.travel.booking.view', 'travel_income' => 'service.travel.booking.view',
            'travel_cost' => 'service.travel.cost.view', 'travel_cost_done' => 'service.travel.cost.view', 'travel_cost_back' => 'service.travel.cost.view',
            'vehicle_parts' => 'transport.vehicle.cost.view',
            'asset_cost' => 'core.asset.depreciation.view',
            'depreciation' => 'core.asset.depreciation.view',
            'asset_disposal' => 'core.asset.depreciation.view',
            'vehicle_fuel' => 'transport.fleet.fuel.view',
            'bus_day' => 'transport.city_bus.sheet.view',
            'bus_share' => 'transport.city_bus.share.view',
            'bus_owner_pay' => 'transport.city_bus.share.view',
            'charge_bill' => 'transport.charging.log.view',
            'livestock_use' => 'agri.livestock.unit.view',
            'party_set_off' => 'core.ledger.loan.view', // batch 35
            'advance_back' => 'core.sales.collection.view', 'supplier_bonus' => 'core.purchase.purchase.view', // batch 36
            'mill_run' => 'agri.rice_mill.mill.view', 'lender_money' => 'agri.rice_mill.advance.view', // batch 37
            'tailor_wage' => 'commerce.tailoring.wage.view', 'tailor_wage_pay' => 'commerce.tailoring.wage.view', // batch 38
            'mfs_entry' => 'commerce.mfs_agent.commission.view', 'mfs_commission' => 'commerce.mfs_agent.commission.view', 'recharge_load' => 'commerce.mfs_agent.commission.view', // batch 39: their lines tell the commission
            'bake_run' => 'commerce.bakery.recipe.view', 'baker_wage' => 'commerce.bakery.wage.view', 'baker_wage_pay' => 'commerce.bakery.wage.view', 'event_use' => 'service.events.cost.view', // batch 40
            'gear_deposit' => 'service.events.hire.view', 'gear_deposit_back' => 'service.events.hire.view', 'hotel_agent_due' => 'service.hotel.agent.view', 'factory_run' => 'commerce.factory.bom.view', // batch 41
            'factory_wage' => 'commerce.factory.wage.view', 'factory_wage_pay' => 'commerce.factory.wage.view', 'furniture_wage' => 'commerce.furniture.wage.view', 'furniture_wage_pay' => 'commerce.furniture.wage.view', 'brick_wage' => 'commerce.brick.wage.view', 'brick_wage_pay' => 'commerce.brick.wage.view', 'brick_dadon_off' => 'commerce.brick.dadon.view', 'brick_use' => 'commerce.brick.cost.view', 'furniture_run' => 'commerce.furniture.cost.view', 'furniture_use' => 'commerce.furniture.cost.view', // batch 42
            'brick_worth' => 'commerce.brick.cost.view', // batch 44
            'brick_stock' => 'commerce.brick.cost.view', 'school_fee' => 'education.school.fee.view', 'coaching_fee' => 'education.coaching.fee.view', 'school_wage' => 'education.school.pay.view', 'school_wage_pay' => 'education.school.pay.view', 'school_gift' => 'education.school.gift.view', // batch 43
            'tutor_fee' => 'education.tutor.fee.view', 'coaching_pay' => 'education.coaching.pay.view', 'coaching_pay_out' => 'education.coaching.pay.view', 'chamber_fee' => 'health.chamber.fee.view', 'chamber_wage' => 'health.chamber.pay.view', 'chamber_wage_pay' => 'health.chamber.pay.view', // batch 44
            'diag_receipt' => 'health.diagnostic.bill.view', 'diag_refund' => 'health.diagnostic.bill.view', 'diag_reagent' => 'health.diagnostic.reagent.view', 'referral_fee' => 'health.diagnostic.referrer.view', 'referral_fee_pay' => 'health.diagnostic.referrer.view', // batch 45
            'dish_use' => 'service.restaurant.recipe.view', 'med_return' => 'commerce.pharmacy.return.view', 'med_return_end' => 'commerce.pharmacy.return.view', // batch 46
            'garage_wage' => 'service.garage.wage.view', 'garage_wage_pay' => 'service.garage.wage.view', 'hatch_use' => 'agri.fishery.hatchery.view', // batch 47
            'livestock_purchase' => 'agri.livestock.profit.view',
            'livestock_sale' => 'agri.livestock.profit.view',
            'livestock_home_use' => 'agri.livestock.profit.view',
            'salon_commission' => 'service.salon.commission.view',
            'salon_commission_paid' => 'service.salon.commission.view',
            'salon_use' => 'service.salon.supply.view',
            'input_use' => 'agri.crop_cycle.activity.view',
            'crop_other_use' => 'agri.harvest.other_use.view',
            'staff_tax_deposit' => 'hr.fund.view',
            'staff_fund_in' => 'hr.fund.view',
            'staff_fund_out' => 'hr.fund.view',
            'gratuity_set' => 'hr.fund.view',
            'zakat_paid' => 'core.ledger.zakat.view',
            'laundry_claim' => 'service.laundry.claim.view', // batch 27 (M43.05)
            'con_material' => 'service.contractor.material.view', // batch 28 (M45.04)
            'laundry_refund' => 'service.laundry.bill.view',
        ],
        'owner_types' => [
            'owner_money' => 'core.ledger.owner_money.reverse',
            'inter_business' => 'core.ledger.inter_business.reverse',
        ],
        'ledger_view_key' => 'core.ledger.ledger.view',
        'accounts' => [
            'opening_equity' => '3030',
            'owner_capital' => '3010',
            'owner_drawings' => '3020',
            'inter_business' => '3040',
            'charges' => '5220',
        ],
    ],

    'purchases' => [
        'max_lines' => 100,
        'form_rows' => 3,
        'form_rows_step' => 3,
        'charge_rows' => 2,
        'payment_rows' => 2,
        'charge_add_to_cost_default' => true,
        'charge_description_default' => 'ভ্যান ভাড়া',
        'charge_description' => [2, 80],
        'charge_expense_account' => [
            'farm' => '5200',
            'shop' => '5120',
            'service' => '5120',
            'general' => '5120',
        ],
        'non_stock_expense_account' => '5290',
        'accounts' => [
            'payable' => '2010',
            'receivable' => '1100',
            'cash' => '1010',
            'count_difference' => '5910',
        ],
        'fixed_asset_subtype' => 'fixed_asset',
        'memo_no_max' => 40,
        'memo_repeat_days' => 365,
        'notes_max' => 500,
        'reverse_reason' => [10, 250],
        'return_reason' => [5, 200],
        'batch_max' => 30,
        'expiry_warn_days' => 30,
        'recent_purchases' => 5,
        'default_pay_mode' => 'full',
        'export_max_rows' => 5000,
    ],

    'sales' => [
        'max_item_lines' => 100,
        'max_payment_lines' => 5,
        'max_charge_lines' => 5,
        'form_item_rows' => 3,
        'reverse_reason' => [10, 250],
        'return_reason' => [5, 200],
        'kg_per_maund' => [40, 45],
        'maund_unit_key' => 'maund',
        'discount_limits' => [
            'manager' => 20,
            'data_entry' => 5,
            'viewer' => 0,
        ],
        'discount_limit_other_roles' => 0,
        'accounts' => [
            'receivable' => '1100',
            'sales_returns' => '4900',
            'cogs' => '5010',
            'cash' => '1010',
            'charge' => '5200',
        ],
        'income_accounts' => [
            'farm' => [
                'produce' => '4010',
                'input' => '4020',
                'goods' => '4020',
                'service' => '4020',
            ],
            'shop' => [
                'produce' => '4010',
                'input' => '4010',
                'goods' => '4010',
                'service' => '4020',
            ],
            'service' => [
                'produce' => '4020',
                'input' => '4020',
                'goods' => '4020',
                'service' => '4010',
            ],
            'general' => [
                'produce' => '4010',
                'input' => '4010',
                'goods' => '4010',
                'service' => '4010',
            ],
        ],
        'cycle_from_last_harvest' => true,
        'memo' => [
            'footer' => 'কেনার জন্য ধন্যবাদ',
            'show_total_due' => true,
            'link_days' => 7,
            'max_lines_per_page' => 25,
            'web_rate_per_minute' => 30,
            'footer_max' => 120,
        ],
    ],

    // M12.07 Quotation, estimate and sales order (app/Modules/Quotations, batch 9).
    'quotations' => [
        // Days a new quotation stays valid (valid_until = date + days). The owner may
        // change it per business on the quotation settings page [default to confirm].
        'valid_days' => 15,
        // The owner may choose 1–365 days.
        'valid_days_range' => [1, 365],
        // Terms printed under a new quotation; the owner writes their own on the settings page.
        'terms' => '',
        'terms_max' => 1000,
        'notes_max' => 500,
        // Item lines on one quotation, and empty rows the form starts with.
        'max_item_lines' => 100,
        'form_item_rows' => 3,
        // Number series per business: PREFIX-YY-DEVICE-NNNN, like vouchers (fiscal year July).
        'prefixes' => ['quotation' => 'QT', 'estimate' => 'ES', 'order' => 'OR'],
        // Characters in a reason to reject or cancel.
        'reason' => [3, 200],
        // Days a shared quotation link works (signed URL), and views per minute per IP.
        'link_days' => 15,
        'web_rate_per_minute' => 30,
        // SMS: purpose key in sms_messages, longest text the preview allows.
        'sms_purpose' => 'quotation',
        'sms_max_chars' => 480,
        // Mark draft/sent quotations past valid_until as expired when a list or page is read
        // (the daily job in routes/console.php does the same for every business).
        'expire_on_read' => true,
        // Show the estimated VAT on a quotation when M13.18 VAT is on for the business.
        'show_vat_estimate' => true,
        'per_page' => 25,
    ],

    // M12.09 Delivery challan (app/Modules/Challans, batch 9). A challan never moves stock.
    'challans' => [
        // Number series per business: DC-YY-DEVICE-NNNN (like vouchers).
        'prefix' => 'DC',
        // Lines on one challan.
        'max_lines' => 100,
        // Field limits.
        'name_max' => 100,
        'address_max' => 300,
        'vehicle_max' => 150,
        'notes_max' => 500,
        // Characters in a reason to cancel.
        'reason' => [3, 200],
        // The receiver's signature or photo: private disk, largest file in KB, file kinds [default to confirm].
        'proof_disk' => 'local',
        'proof_max_kb' => 2048,
        'proof_mimes' => ['jpg', 'jpeg', 'png', 'webp', 'pdf'],
        'per_page' => 25,
    ],

    // M12.06 Price lists (batch 9). App\Modules\PriceLists\Support\PriceListSettings.
    // Lists, their rates and customers are the business's own data (tables price_lists, price_list_lines,
    // price_list_parties); these are the rules and limits.
    'price_lists' => [
        // The four kinds of price list (plan M12.06).
        'kinds' => ['retail', 'wholesale', 'dealer', 'special'],
        // When a customer is on more than one list valid that day, the first kind here wins
        // (most specific first) [default to confirm].
        'party_kind_order' => ['special', 'dealer', 'wholesale', 'retail'],
        // With no list given and no list of the customer's own, the default list of the asked kind is
        // used; when that kind has no rate for the item, fall back to the default retail list
        // [default to confirm].
        'fallback_to_retail' => true,
        // The kind used when nobody says which (sale form, contract 2).
        'default_kind' => 'retail',
        // Field limits.
        'name' => [2, 80],
        'notes_max' => 500,
        // Lines on one list, and empty rows the rate editor starts with.
        'max_lines' => 2000,
        'empty_rows' => 5,
        // Lists per page.
        'per_page' => 25,
    ],

    // M14 Shop / POS (batch 9): M14.01 bill, M14.02 barcode and receipt, M14.03 retail / wholesale
    // price, M14.04 outlets. App\Modules\Pos\Support\PosSettings. The owner's own choice
    // businesses.settings "pos_auto_print" wins over auto_print (no settings page for it yet).
    'pos' => [
        // The outlet made the first time a business opens the POS with none [default to confirm].
        'default_outlet_name' => 'মূল দোকান',
        // M14.04: an outlet with no staff list is open to everyone who may use the POS;
        // false = only the owner and the listed staff [default to confirm].
        'open_when_no_staff' => true,
        // Field limits.
        'name' => [2, 80],
        'address_max' => 200,
        // M14.01 bill: lines and money lines (split payment) on one bill.
        'max_lines' => 100,
        'max_payment_lines' => 4,
        // The price kinds the POS switch offers (M14.03); dealer and special lists reach a bill through
        // the customer's own list.
        'kinds' => ['retail', 'wholesale'],
        // After saving, open the receipt and start printing [default to confirm].
        'auto_print' => true,
        // M14.02 receipt: paper sizes; the outlet picks one, the receipt page may switch.
        'papers' => ['thermal80', 'thermal58', 'a5', 'a4'], // 58 mm: batch 46
        'default_paper' => 'thermal80',
        // M14.02 barcode labels (Code 128, drawn as SVG on the server, no package).
        'labels' => [
            'max_total' => 500,
            'max_copies' => 100,
            'rows' => 10,
            // Label size in millimetres and the bar height; sheet = A4 grid, roll = one label per page.
            'width_mm' => 50,
            'height_mm' => 30,
            'bar_height' => 40,
            'module_px' => 1.4,
            'layouts' => ['sheet', 'roll'],
            'default_layout' => 'sheet',
            'show_price' => true,
            'show_business' => true,
        ],
        // Outlets per page.
        'per_page' => 25,
        // M14.05 shift / daily closing (batch 10). The owner's own choices are in businesses.settings
        // (pos_shift_required, pos_shift_tolerance_paisa, pos_auto_print, pos_offline_enabled).
        'shift_required' => false,         // a bill needs an open shift [default to confirm]
        'shift_tolerance_paisa' => 1000,   // a difference above ৳10.00 needs a written reason [default to confirm]
        'shift' => [
            'tolerance_max_paisa' => 1000000, // the highest tolerance the owner may set
            'post_difference' => true,        // through a cash count (M13.02); false = only written on the shift
            'notify_difference' => true,      // to the people who may reopen a shift
            'reason' => [10, 250],
            'note_max' => 250,
            'number_prefix' => 'SH',
            'number_digits' => 5,
            'per_page' => 25,
        ],
        // M14.06 selling while the internet is down (batch 10).
        'offline_enabled' => true,
        'offline' => [
            'batch' => 20,                 // bills sent in one go
            'retry_seconds' => 30,
            'queue_max' => 500,            // bills one browser keeps waiting at most
            'cache_hours' => 72,           // how long the counter page opens without internet
            'catalogue_minutes' => 10,     // prices, stock and customers are read again this often
            'timeout_seconds' => 15,       // wait this long for an answer, then keep the bill in the browser
            'max_age_days' => 30,          // an older device date counts as a wrong clock [default to confirm]
            'clock_ahead_minutes' => 10,
            'catalogue_max' => 5000,       // items sent to the browser or phone
            'per_page' => 25,
        ],
        'stock_conflict' => [
            'note' => [3, 250],
            'per_page' => 25,
        ],
    ],

    // Batch 10: seller verification, licences, store page (M15.01-03) and product moderation (M24.05).
    'sellers' => [
        // The module switch every seller page needs (M31.03).
        'module' => 'M15',
        // What each kind of seller must give: private papers (sellers.papers.*) and licence types (M15.02).
        // A farmer or a person takes the short step: photo and NID only.
        'kinds' => [
            'farmer' => ['papers' => ['photo', 'nid_front', 'nid_back'], 'licences' => []],
            'person' => ['papers' => ['photo', 'nid_front', 'nid_back'], 'licences' => []],
            'shop' => ['papers' => ['photo', 'nid_front', 'nid_back'], 'licences' => ['trade']],
            'supplier' => ['papers' => ['photo', 'nid_front', 'nid_back', 'tin'], 'licences' => ['trade']],
            'factory' => ['papers' => ['photo', 'nid_front', 'nid_back', 'tin'], 'licences' => ['trade']],
        ],
        // Starting kind by business type; any other type starts as "shop".
        'kind_by_type' => ['supplier' => 'supplier', 'farm' => 'farmer', 'poultry' => 'farmer', 'dairy' => 'farmer', 'cattle' => 'farmer', 'fish' => 'farmer', 'factory' => 'factory'],
        'number_prefix' => 'SE',
        'number_pad' => 5,
        // Bangladesh NID numbers have 10 (smart card), 13 or 17 digits.
        'nid_lengths' => [10, 13, 17],
        // The consent text the seller ticks; a new version asks again at the next submit.
        'consent_version' => '2026-12',
        // Private papers: encrypted on this disk; a replaced file is deleted after paper_keep_days.
        'paper_disk' => 'local',
        'paper_max_kb' => 5120,
        'paper_mimes' => ['jpg', 'jpeg', 'png', 'webp', 'pdf'],
        'photo_mimes' => ['jpg', 'jpeg', 'png', 'webp'],
        'paper_keep_days' => 90,
        // Admin reasons, characters.
        'reason' => [5, 500],
        // Full NID and mobile on the admin page only after a fresh authenticator code.
        'reveal_needs_code' => true,

        // M15.02: remind this many days before a licence ends, and the longest licence we accept, years.
        'licence_remind_days' => [30, 7, 1],
        'licence_max_years' => 10,
        // M34 document type of a licence paper; any other type is kept as "other" with its name as title.
        'document_kinds' => ['trade' => 'trade_license', 'pesticide' => 'pesticide_license', 'seed' => 'seed_license', 'fertilizer' => 'fertilizer_license', 'drug' => 'drug_license'],
        // Buying wholesale in this licence type needs the buyer's own licence of this scale (M17 asks Licences::mayBuyWholesale).
        'wholesale_buyer_scale' => ['pesticide' => 'retail'],
        'job_time' => '07:20',

        // M24.05: closed online until an active "needs a licence" rule for the category has legal permission (G3).
        // Categories the admin marks "restricted" (M04.02) are closed the same way.
        'closed_categories' => ['pesticide', 'seed', 'fertilizer', 'medicine'],

        // M15.03 store page.
        'about_max' => 1000,
        'reserved_slugs' => ['admin', 'api', 'panel', 'shop', 'store', 'stores', 'hisabdali', 'help', 'support', 'login', 'new', 'edit'],
        'image_max_kb' => 3072,
        'image_mimes' => ['jpg', 'jpeg', 'png', 'webp'],
        'image_max_side' => 6000,
        // Longest side after we shrink it, pixels.
        'logo_side' => 400,
        'cover_side' => 1600,
        'web_rate_per_minute' => 60,
        'per_page' => 20,
    ],

    // M12.08 Print templates and letterhead (batch 9). App\Modules\PrintTemplates\Support\PrintTemplateSettings.
    // A business's own choices are its templates (table print_templates); these are the limits and the
    // fallbacks used when a business has no template.
    'print_templates' => [
        'per_page' => 20,
        // Templates one business can keep.
        'max_per_business' => 20,
        // Signature lines on one template, and the length of one label.
        'max_signatures' => 4,
        'signature_label_max' => 40,
        // Paper when the business has no template for that document [default to confirm].
        'default_paper' => [
            'invoice' => 'a4',
            'memo' => 'thermal80',
            'receipt' => 'thermal80',
            'quotation' => 'a4',
            'challan' => 'a4',
            'tax_invoice' => 'a4',
        ],
        // Signature lines when the business has no template [default to confirm].
        'default_signatures' => [
            'bn' => ['গ্রহীতার সই', 'বিক্রেতার সই'],
            'en' => ["Receiver's signature", "Seller's signature"],
        ],
        // Documents that show signature lines when there is no template (a small receipt has none).
        'signature_doc_types' => ['invoice', 'quotation', 'challan', 'tax_invoice'],
        // Logo upload: private disk, drawn inline (data URI) on print pages and shared links.
        'logo' => [
            'disk' => 'local',
            'max_kb' => 300,
            'mimes' => ['png', 'jpg', 'jpeg', 'webp'],
            // Shown height on paper (mm); thermal receipts use the smaller one.
            'height_mm' => 18,
            'thermal_height_mm' => 12,
        ],
    ],

    // M13.15 Cheque register and post-dated cheques (batch 9). App\Modules\Cheques\Support\ChequeSettings.
    // Nothing is posted to the bank until a cheque clears.
    'cheques' => [
        'per_page' => 25,
        // Reminder N days before the cheque date (and again on the date) [default to confirm: 3].
        'remind_days_before' => 3,
        // "Due this week" on the PDC list = today and the next N-1 days [default to confirm: 7].
        'week_days' => 7,
        // Which money accounts a cheque can go into / be drawn on [default to confirm: bank only].
        'account_subtypes' => ['bank'],
        // A cheque cannot clear before the date written on it [default to confirm: true].
        'no_clear_before_cheque_date' => true,
        // A cheque is valid this many months from its date (Bangladesh banks: 6) [default to confirm].
        'valid_months' => 6,
        // Reason length for bounce and cancel.
        'reason' => [5, 250],
        // The same cheque number twice from one bank (not cancelled) is refused.
        'unique_number_per_bank' => true,
        // Optional bank charge on a bounce, posted as an expense from our bank account
        // [default to confirm: off]. Account by code: 5220 ব্যাংক ও মোবাইল চার্জ (5290 if missing).
        'bounce_charge' => [
            'enabled' => false,
            'expense_account' => '5220',
            'fallback_account' => '5290',
        ],
        // Optional photo of the cheque (private disk, shown through a route that checks the right).
        'photo' => [
            'disk' => 'local',
            'max_kb' => 2048,
            'mimes' => ['jpg', 'jpeg', 'png', 'webp'],
        ],
    ],

    /*
     * M13.18 VAT (মূসক), batch 9 package D. Read by App\Modules\Vat\Support\VatSettings.
     * Owner choices live in businesses.settings ("bin" and "vat"). All rates, kinds,
     * account codes and form numbers are defaults TO CONFIRM with a VAT consultant.
     */
    'vat' => [
        'enabled_by_default' => false,
        'registration_default' => 'none',
        'can_enable' => ['registered'],
        'prices_include_vat' => false,
        'purchase_vat' => true,
        'default_rates' => [
            ['name_bn' => 'সাধারণ হার ১৫%', 'name_en' => 'Standard 15%', 'kind' => 'standard', 'percent' => '15.00'],
            ['name_bn' => 'কম হার ১০%', 'name_en' => 'Reduced 10%', 'kind' => 'reduced', 'percent' => '10.00'],
            ['name_bn' => 'কম হার ৭.৫%', 'name_en' => 'Reduced 7.5%', 'kind' => 'reduced', 'percent' => '7.50'],
            ['name_bn' => 'কম হার ৫%', 'name_en' => 'Reduced 5%', 'kind' => 'reduced', 'percent' => '5.00'],
            ['name_bn' => 'অব্যাহতি', 'name_en' => 'Exempt', 'kind' => 'exempt', 'percent' => '0.00'],
            ['name_bn' => 'শূন্য হার (রপ্তানি)', 'name_en' => 'Zero-rated (export)', 'kind' => 'zero', 'percent' => '0.00'],
        ],
        'zero_percent_kinds' => ['exempt', 'zero'],
        'accounts' => ['output' => '2050', 'input' => '1150'],
        'account_rows' => [
            'output' => ['code' => '2050', 'name_bn' => 'আউটপুট ভ্যাট (দেয়)', 'name_en' => 'Output VAT payable', 'type' => 'liability', 'subtype' => 'payable'],
            'input' => ['code' => '1150', 'name_bn' => 'ইনপুট ভ্যাট (রেয়াত)', 'name_en' => 'Input VAT credit', 'type' => 'asset', 'subtype' => 'advance'],
        ],
        'bin_digits' => [9, 13],
        'forms' => ['tax_invoice' => '6.3', 'purchase_register' => '6.1', 'sales_register' => '6.2', 'return' => '9.1'],
        'tax_invoice' => ['paper' => 'a4', 'show_supplementary_duty' => true],
        'signer_max' => 80,
        'items_per_page' => 50,
    ],

    'loans' => [
        'kinds' => [
            'borrowing' => [
                'account' => '2100',
                'prefix' => 'LN',
                'direction' => 'taken',
                'role' => 'lender',
                'crop' => false,
            ],
            'dadan_taken' => [
                'account' => '2110',
                'prefix' => 'DN',
                'direction' => 'taken',
                'role' => 'lender',
                'crop' => true,
            ],
            'lending' => [
                'account' => '1120',
                'prefix' => 'LD',
                'direction' => 'given',
                'role' => 'borrower',
                'crop' => false,
            ],
            'dadan_given' => [
                'account' => '1120',
                'prefix' => 'DG',
                'direction' => 'given',
                'role' => 'borrower',
                'crop' => true,
            ],
        ],
        'tabs' => [
            'taken' => ['borrowing'],
            'dadan' => ['dadan_taken', 'dadan_given'],
            'given' => ['lending'],
        ],
        'interest_expense_account' => '5210',
        'interest_income_account' => '4090',
        'collect_cost_account' => '5220',
        'opening_equity_account' => '3030',
        'payment_account_default' => '1010',
        'opening_enabled' => true,
        'plan_freqs' => ['once', 'weekly', 'monthly'],
        'max_instalments' => 520,
        'default_remind_before_days' => 3,
        'remind_before_max' => 30,
        'schedule_type' => 'loan_due',
        'missed_after_days' => 3,
        'due_soon_days' => 7,
        'name_template' => '{party} – {kind} {date}',
        'name' => [2, 120],
        'terms_max' => 200,
        'notes_max' => 500,
        'reason' => [10, 250],
        'per_page' => 25,
        'export_max_rows' => 5000,
    ],

    'profit_loss' => [
        'presets' => ['today', 'this_week', 'this_month', 'this_season', 'this_fy', 'custom'],
        'default_preset' => 'this_fy',
        'combined_presets' => ['this_month', 'this_season', 'this_fy', 'custom'],
        'max_years' => 5,
        'group_by' => ['none', 'operation', 'plot', 'machine', 'store'],
        'asset_groups' => [
            'plot' => ['land', 'pond'],
            'machine' => ['machine', 'vehicle', 'equipment'],
            'store' => ['building'],
        ],
        'cycle_type' => 'crop_cycle',
        'sections' => [
            'cogs' => ['5010'],
            'moved_to_stock' => ['5900', '5901'],
            'share_loss_count' => ['5175', '5230', '5240', '5910'],
        ],
        'top_costs' => 5,
        'export_max_rows' => 5000,
        'split_rows' => 200,
        'inter_business_account' => '3040',
    ],


    'cashbook' => [
        'kinds' => ['cash', 'bank', 'mobile_wallet'],
        'parents' => [
            'cash' => '1010',
            'bank' => '1020',
            'mobile_wallet' => '1030',
        ],
        'main_cash' => '1010',
        'name' => [2, 80],
        'name_en_max' => 80,
        'bank_number_digits' => [6, 20],
        'reason' => [10, 250],
        'difference_account' => '5920',
        'denominations' => [1000, 500, 200, 100, 50, 20, 10, 5, 2, 1],
        'denomination_count_max' => 9999,
        'voucher_type' => 'cash_count',
        'range_max_days' => 92,
        'week_starts_on' => 6,
        'counts_per_page' => 25,
        'owner_only_types' => ['owner_money', 'inter_business'],
    ],
    'income_expense' => [
        'max_lines' => 20,
        'max_payments' => 3,
        'max_total_paisa' => 99999999999999,
        'not_offered' => [
            'expense' => ['5175', '5230', '5240', '5910', '5920', '5010', '5900', '5901'],
            'income' => ['4900'],
        ],
        'due_account' => [
            'expense' => '2010',
            'income' => '1100',
        ],
        'due_role' => [
            'expense' => 'supplier',
            'income' => 'customer',
        ],
        'default_payment' => '1010',
        'hints' => [
            'stock_hint' => ['5100', '5110', '5120', '5180'],
            'wage_hint' => ['5140'],
            'sale_hint' => ['4010'],
        ],
        'reason' => [10, 250],
        'receipt_max' => 40,
        'notes_max' => 500,
        'description_max' => 200,
        'activity_days' => 120,
        'activity_options_max' => 100,
        'per_page' => 25,
        'machine_types' => ['machine', 'vehicle', 'equipment'],
    ],
    'receivables' => [
        'groups' => [
            'customer' => [
                'accounts' => ['1100'],
                'one_row_per_account' => false,
            ],
            'supplier' => [
                'accounts' => ['2010'],
                'one_row_per_account' => false,
            ],
            'wages' => [
                'accounts' => ['2020', '1110'],
                'one_row_per_account' => false,
            ],
            'loans' => [
                'accounts' => ['1120', '2100', '2110', '2120'],
                'one_row_per_account' => true,
            ],
        ],
        'ageing_days' => [30, 90],
        'per_page' => 50,
        'per_page_max' => 100,
        'q_max' => 50,
        'sorts' => ['amount_desc', 'oldest_first', 'name'],
        'default_sort' => 'amount_desc',
        'opening_type' => 'opening_balance',
        'reminder_groups' => ['customer', 'loans'],
    ],

    // Batch 5 (MS3): party roles, credit and dues SMS, recurring bills, petty cash, business SMS, SMS packs and purchases, imports.
    'parties' => [
        'find_min_digits' => 3, 'find_most' => 8, 'find_per_minute' => 60, // batch 51: a person found by the number on a form
        'roles' => ['customer', 'supplier', 'worker', 'landlord', 'lender', 'borrower', 'driver', 'guarantor', 'member', 'donor', 'tenant', 'guardian'],
        // Worker: the owner, 29 Dec 2026: a clothing shop (M62) without HR too, a bakery (M67) and a caterer (M68) only with HR (M79).
        'role_modules' => [
            'worker' => ['M07', 'M79', 'M42', 'M43', 'M45', 'M47', 'M62'], 'member' => ['M48', 'M49', 'M50', 'M51', 'M54'], 'donor' => ['M48', 'M51', 'M73'], 'tenant' => ['M55'], 'guardian' => ['M73', 'M74', 'M75'],
            'landlord' => ['M05'],
        ],
        'hidden_roles' => [],
        'role_accounts' => [
            'customer' => ['1100'],
            'supplier' => ['2010', '2120'],
            'worker' => ['2020', '1110'],
            'landlord' => ['2010'],
            'lender' => ['2100', '2110', '2120', '2240'], // 2240 his money passed on by a cold storage (batch 37)
            'borrower' => ['1120'],
            // Batch 24 (M39.04): not while he still has road money.
            'driver' => ['2020', '1110', '1130'],
            'guarantor' => [],
            // Batch 30 (M49.01): a member of an association while the society holds his savings or shares.
            'member' => ['2200', '3060', '2210', '2230'], // 2210 shared profit not paid out yet (batch 31), 2230 the account with a mess (batch 33)
            'tenant' => ['1100', '2140'], // batch 33 (M55)
            'guardian' => ['1100'], // batch 43 (M73, M74)
        ],
        'credit' => [
            'account' => '1100',
            'max_days' => 365,
            'reason' => [3, 200],
            'age_buckets' => [30, 60, 90],
        ],
        'sms' => [
            'statement_on_paid_sale' => false,
            'statement_types' => ['sale', 'collection', 'sale_return'],
            'max_parties' => 500,
            'missed_list_days' => 30,
            'locale' => 'bn',
        ],
        'reminder' => [
            'enabled' => false,
            'mode' => 'aged',
            'day_of_month' => 1,
            'min_age_days' => 30,
            'min_amount' => 100,
            'repeat_days' => 15,
        ],
        'reminder_ranges' => [
            'day_of_month' => [1, 28],
            'min_age_days' => [7, 365],
            'repeat_days' => [7, 90],
        ],
        'monthly_statement' => [
            'enabled' => false,
            'channel' => 'sms',
        ],
        // Batch 50 (M10.05): the link in a statement SMS: days it works (as a shared memo), days and lines it shows, looks in a minute from one address.
        'statement_link' => ['days' => 7, 'shows_days' => 90, 'rows' => 100, 'per_minute' => 300, 'wrong_per_minute' => 20],
    ],

    'recurring_bills' => [
        'name' => [2, 80],
        'interval_days' => [1, 365],
        'day_of_month' => [1, 28],
        'due_after_days' => [0, 60],
        'remind_before_days' => [0, 30],
        'note_max' => 200,
        'default_interval_days' => 30,
        'default_day_of_month' => 1,
        'default_due_after_days' => 7,
        'default_remind_before_days' => 3,
        'payment_account_default' => '1010',
        'party_roles' => ['supplier', 'landlord'],
        'payable_role' => 'supplier',
        'payable_account' => '2010',
        'default_accounts' => [
            // Batch 34 (M56.01): a home; school 5190, an instalment 5210.
            'home' => ['rent' => '5100', 'electricity' => '5110', 'gas' => '5110', 'water' => '5110', 'internet' => '5150', 'mobile' => '5150', 'school' => '5190', 'instalment' => '5210', '*' => '5290'],
            'farm' => [
                'rent' => '5170',
                '*' => '5290',
            ],
            'shop' => [
                'rent' => '5100',
                'electricity' => '5110',
                'internet' => '5150',
                'mobile' => '5150',
                '*' => '5290',
            ],
            'service' => [
                'rent' => '5100',
                'electricity' => '5110',
                'gas' => '5110',
                'internet' => '5150',
                'mobile' => '5150',
                '*' => '5290',
            ],
            'general' => [
                'rent' => '5100',
                'electricity' => '5110',
                'gas' => '5110',
                'water' => '5110',
                'internet' => '5150',
                'mobile' => '5150',
                '*' => '5290',
            ],
        ],
        'catch_up_max' => 3,
        'job_time' => '06:00',
        'per_page' => 25,
        'runs_on_page' => 24,
        'due_list_max' => 50,
    ],

    'petty_cash' => [
        'name' => [2, 80],
        'default_name_bn' => 'খুচরা খরচের ক্যাশ',
        'default_name_en' => 'Petty cash',
        'low_alert_percent' => 20,
        'advance_account' => '1130',
        'advance_account_name_bn' => 'স্টাফের হাতে অগ্রিম',
        'advance_account_name_en' => 'Staff cash advance',
        // Batch 24 (M39.04): a driver takes money along for the road.
        'staff_roles' => ['worker', 'driver'],
        'purpose' => [2, 200],
        'settlement_lines_max' => 50,
        'note_max' => 200,
        'prefixes' => [
            'staff_advance' => 'SV',
            'staff_settlement' => 'SS',
        ],
        'job_time' => '07:00',
        'per_page' => 25,
        'history_rows' => 30,
    ],

    'sms_business' => [
        'low_balance_alert' => 50,
        'low_balance_alert_max' => 100000,
        'max_body' => 1000,
        'max_segments' => 15,
        'refund_hours' => 24,
        'max_credit' => 20000000,
        'per_page' => 25,
        'entries_per_page' => 25,
        'purposes' => ['statement', 'dues_reminder', 'receipt', 'manual', 'document_expiry', 'order_update', 'door_code', 'payslip', 'daily_deposit', 'crop_alert', 'salon_reminder', 'laundry_ready', 'tailor_ready', 'repair_ready', 'travel_reminder', 'coop_statement', 'meeting_notice', 'flat_notice', 'flat_dues', 'mess_account', 'rent_account', 'fee_dues', 'fee_receipt', 'class_absent', 'chamber_serial', 'diag_ready', 'vet_vaccine', 'garage_ready', 'garage_service'],
        'gateway' => env('HISAB_SMS_GATEWAY', 'log'),
        // The approved sender ID, or the number the company gave (batch 19: from .env).
        'sender_id' => env('HISAB_SMS_SENDER_ID'),
        'bulksmsbd' => [
            'url' => 'https://bulksmsbd.net/api/smsapi',
            'timeout' => 8,
            // Never written here: the key stands in .env on the server only.
            'api_key' => env('BULKSMSBD_API_KEY'),
        ],
    ],

    'sms_packs' => [
        'name_min' => 2,
        'name_max' => 60,
        'count_max' => 1000000,
        'valid_days_max' => 3650,
        'sort_max' => 999,
        'gateway_cost' => [
            'cost_per_segment_nonmasking' => '0.3500',
            'cost_per_segment_masking' => '0.5500',
            'masking_monthly_fee' => '500.00',
        ],
        'cost_max' => 100,
        'fee_max' => 999999.99,
        'grant_max' => 100000,
        'reason_min' => 3,
        'reason_max' => 200,
        'business_search_max' => 20,
        'sender_id_min' => 3,
        'sender_id_max' => 11,
        'sender_id_regex' => '/^(?=.*[A-Za-z])[A-Za-z0-9 ]+$/',
        'files_min' => 1,
        'files_max' => 5,
        'file_max_kb' => 10240,
        'file_mimes' => ['jpg', 'jpeg', 'png', 'webp', 'pdf'],
        'disk' => 'local',
    ],

    // M32.07 AI credit. The first four are starting values the admin changes at /admin/ai_credit_settings.
    'ai_credits' => [
        'selling' => true,
        'default_cost' => 1,
        'costs' => ['photo_draft' => 2, 'crop_photo' => 2, 'ad_writer' => 2],
        'low_balance_alert' => 10,
        'cost_range' => [1, 100],
        'low_balance_range' => [0, 10000],
        'name_min' => 2,
        'name_max' => 60,
        'credits_max' => 100000,
        'sort_max' => 999,
        'quantity_max' => 10,
        'cancel_after_days' => 7,
        'number_prefix' => 'CB',
        'number_pad' => 5,
        'grant_max' => 10000,
        'reason' => [3, 200],
        'business_search_max' => 20,
        'use_days' => 14,
        'entries_per_page' => 20,
        'cost_months' => 2,
    ],
    'sms_purchases' => [
        'quantity_max' => 20,
        'cancel_after_days' => 7,
        'number_prefix' => 'SK',
        'number_pad' => 5,
        'methods' => ['bkash', 'nagad', 'bank'],
        'txn_patterns' => [
            'bkash' => '/^[A-Z0-9]{10}$/',
            'nagad' => '/^[A-Z0-9]{8}$/',
            'bank' => '/^[A-Z0-9-]{4,30}$/',
        ],
        'txn_lengths' => [
            'bkash' => '10',
            'nagad' => '8',
            'bank' => '4-30',
        ],
        'txn_admin_pattern' => '/^[A-Z0-9-]{4,30}$/',
        'bank_account_min' => 6,
        'bank_account_max' => 20,
        'paid_before_order_days' => 1,
        'reason_min' => 3,
        'reason_max' => 200,
        'screenshot_max_kb' => 10240,
        'screenshot_mimes' => ['jpg', 'jpeg', 'png', 'webp'],
        'disk' => 'local',
        'pay_to' => [
            'bkash' => NULL,
            'nagad' => NULL,
            'bank' => NULL,
        ],
        'support_mobile' => NULL,
    ],

    'imports' => [
        'max_kb' => 5120,
        'max_rows' => 5000,
        'extensions' => ['csv', 'xlsx'],
        'max_columns' => 40,
        'max_cell_chars' => 500,
        'xlsx_max_part_bytes' => 52428800,
        'undo_days' => 7,
        'preview_minutes' => 30,
        'file_keep_days' => 30,
        'disk' => 'local',
        'folder' => 'imports',
        'per_page' => 25,
        'preview_per_page' => 100,
        'undo_reason' => [10, 250],
        'error_list_max' => 20,
        'blocker_list_max' => 5,
        'new_item_type' => 'goods',
        'new_item_category' => 'other',
        'party_accounts' => [
            'default' => [
                'receive' => '1100',
                'pay' => '2010',
            ],
            'worker' => [
                'receive' => '1110',
                'pay' => '2020',
            ],
        ],
        'side_words' => [
            'receive' => [
                'পাবো',
                'পাব',
                'পাবে',
                'পাওনা',
                'আছে',
                'debit',
                'dr',
                'receive',
                'receivable',
                'get',
                'held',
            ],
            'pay' => ['দেবো', 'দেব', 'দিবো', 'দেনা', 'credit', 'cr', 'pay', 'payable', 'owe'],
        ],
        'role_words' => [
            'customer' => ['কাস্টমার', 'খদ্দের', 'গ্রাহক', 'buyer'],
            'supplier' => ['সাপ্লায়ার', 'মহাজন', 'vendor', 'seller'],
            'worker' => ['কামলা', 'মজুর', 'কর্মী', 'labour', 'labor'],
            'landlord' => ['জমিওয়ালা'],
            'lender' => ['পাওনাদার'],
            'borrower' => ['দেনাদার'],
        ],
        'header_aliases' => [
            'items_opening_stock' => [
                'name' => ['পণ্য', 'পণ্যের নাম', 'মাল', 'item', 'product', 'item name'],
                'unit' => ['একক', 'মাপ', 'unit'],
                'qty' => ['পরিমাণ', 'মজুদ', 'স্টক', 'quantity', 'qty', 'stock'],
                'rate' => ['দাম', 'কেনা দাম', 'একক দাম', 'price', 'rate', 'cost', 'unit price'],
                'sell_price' => [
                    'বিক্রির দাম',
                    'বিক্রয় মূল্য',
                    'sell price',
                    'sale price',
                    'mrp',
                ],
            ],
            'parties_opening_dues' => [
                'name' => ['নাম', 'পার্টি', 'name', 'party'],
                'mobile' => ['মোবাইল', 'ফোন', 'মোবাইল নম্বর', 'mobile', 'phone'],
                'role' => ['ভূমিকা', 'ধরন', 'role', 'type'],
                'due' => ['বাকি', 'টাকা', 'পরিমাণ', 'due', 'amount', 'balance'],
                'side' => ['পাবো না দেবো', 'পাবো/দেবো', 'side', 'dr/cr'],
                'village' => ['গ্রাম', 'এলাকা', 'village', 'area'],
            ],
            'account_opening_balances' => [
                'account' => ['হিসাব', 'খাত', 'কোড', 'account', 'code', 'account code'],
                'amount' => ['টাকা', 'পরিমাণ', 'ব্যালেন্স', 'amount', 'balance'],
                'side' => ['পাবো না দেবো', 'আছে না দেবো', 'side', 'dr/cr'],
            ],
        ],
    ],

    // Batch 6 (MS3/MS4): reports and dashboard, meters, discounts, fees and trials, help and feedback.
    'report' => [
        'groups' => [
            'money' => [
                'order' => 10,
                'bn' => 'টাকা-পয়সা',
                'en' => 'Money',
            ],
            'trade' => [
                'order' => 20,
                'bn' => 'কেনা-বেচা ও মজুদ',
                'en' => 'Sales and stock',
            ],
            'parties' => [
                'order' => 30,
                'bn' => 'বাকি ও পক্ষ',
                'en' => 'Dues and parties',
            ],
            'farm' => [
                'order' => 40,
                'bn' => 'খামার',
                'en' => 'Farm',
            ],
            'area' => [
                'order' => 50,
                'bn' => 'এলাকা',
                'en' => 'Area',
            ],
            'summary' => [
                'order' => 60,
                'bn' => 'সব ব্যবসা',
                'en' => 'All businesses',
            ],
            'platform' => [
                'order' => 70,
                'bn' => 'প্ল্যাটফর্ম',
                'en' => 'Platform',
            ],
        ],
        'scope_groups' => [
            'business' => ['money', 'trade', 'parties', 'farm', 'area'],
            'user' => ['summary'],
            'platform' => ['platform'],
        ],
        'presets' => ['today', 'yesterday', 'this_week', 'this_month', 'last_month', 'this_year', 'this_fy', 'custom'],
        'default_preset' => 'this_month',
        'max_years' => 5,
        'formats' => ['pdf', 'xlsx', 'csv'],
        'document_formats' => ['pdf', 'png', 'text'],
        'export_max_rows' => 5000,
        'export_per_user_hour' => 30,
        'label_length' => [2, 60],
        'card_label_length' => [2, 40],
        'description_max' => 120,
        'sort_range' => [0, 9999],
        'search_max' => 40,
        'module_codes' => [
            'core.account' => 'M01',
            'core.business' => 'M02',
            'core.location' => 'M03',
            'core.master' => 'M04',
            'core.inventory' => 'M09',
            'core.party' => 'M10',
            'core.purchase' => 'M11',
            'core.sales' => 'M12',
            'core.ledger' => 'M13',
            'core.notification' => 'M22',
            'core.report' => 'M23',
            'core.admin' => 'M24',
            'core.sync' => 'M25',
            'core.security' => 'M26',
            'core.registry' => 'M31',
            'core.billing' => 'M32',
            'core.asset' => 'M33',
            'core.document' => 'M34',
            'core.qr' => 'M35',
            'core.operation' => 'M41',
            'agri.farm' => 'M05',
            'agri.crop_cycle' => 'M06',
            'agri.labor' => 'M07',
            'agri.harvest' => 'M08',
            'agri.fish' => 'M30',
            'agri.advice' => 'M27',
            'agri.weather' => 'M28',
            'agri.market' => 'M29',
            'agri.livestock' => 'M30',
            'commerce.feed_shop' => 'M60', // batch 36
            'agri.rice_mill' => 'M61', 'commerce.tailoring' => 'M62', // batch 37
            'commerce.phone_shop' => 'M63', 'commerce.hardware' => 'M64', // batch 38
            'commerce.mfs_agent' => 'M65', 'commerce.book_shop' => 'M66', // batch 39
            'commerce.bakery' => 'M67', 'service.events' => 'M68', // batch 40
            'service.hotel' => 'M69', 'commerce.factory' => 'M70', // batch 41
            'commerce.furniture' => 'M71', 'commerce.brick' => 'M72', // batch 42
            'education.school' => 'M73', 'education.coaching' => 'M74', // batch 43
            'education.tutor' => 'M75', 'health.chamber' => 'M76', // batch 44
            'health.diagnostic' => 'M77', 'health.vet' => 'M78', // batch 45
            'service.restaurant' => 'M82', 'commerce.pharmacy' => 'M83', // batch 46
            'service.garage' => 'M84', 'agri.fishery' => 'M85', // batch 47
            'transport.fleet' => 'M40',
            'transport.city_bus' => 'M40',
            'transport.charging' => 'M40',
            'service.salon' => 'M42',
            'service.laundry' => 'M43',
            'service.travel' => 'M44',
            'service.contractor' => 'M45',
            'service.press' => 'M46',
            'service.freelance' => 'M47',
            'community.mosque' => 'M48',
            'community.association' => 'M49',
            'community.building' => 'M50',
            'community.club' => 'M51',
            // Batch 32.
            'home.personal' => 'M52',
            'home.family' => 'M53',
            // Batch 33.
            'home.mess' => 'M54',
            'home.rent' => 'M55',
            'home.assistant' => 'M56', // batch 34
            'ai.assistant' => 'M36',
        ],
    ],

    'dashboard' => [
        'tasks_max' => 5,
        'cycles_max' => 3,
        'low_stock_max' => 5,
        'recent_max' => 5,
        'max_rows_setting' => [
            'core.report.low_stock' => 'low_stock_max',
            'core.report.recent_vouchers' => 'recent_max',
        ],
        'default_preset' => 'this_month',
        'presets' => ['today', 'yesterday', 'this_week', 'this_month', 'last_month', 'this_year', 'this_fy', 'custom'],
        'sales_types' => ['sale'],
        'expense_types' => ['expense'],
        'recent_skip_types' => ['opening_balance'],
    ],

    'core_reports' => [
        'per_page' => 25,
        'per_page_max' => 100,
        'sales_group_by' => ['voucher', 'item', 'party', 'operation', 'day', 'month'],
        'sales_default_group' => 'voucher',
        'expense_group_by' => ['account', 'operation', 'asset', 'party', 'month', 'voucher'],
        'expense_default_group' => 'account',
        'expense_scopes' => ['running', 'all'],
        'expense_default_scope' => 'running',
        'stock_views' => ['balance', 'movement'],
        'stock_default_view' => 'balance',
        'stock_group_by' => ['item', 'store', 'category'],
        'stock_default_group' => 'item',
        'movement_max_items' => 50,
        'item_types' => [
            'crop' => 'produce',
            'crop_variety' => 'produce',
            'input' => 'input',
            'goods' => 'goods',
            'service' => 'service',
        ],
    ],

    'crop_reports' => [
        'group_by' => ['cycle', 'crop', 'plot', 'season', 'crop_year'],
        'default_group_by' => 'cycle',
        'default_statuses' => ['active', 'harvesting', 'completed'],
        'max_crop_years' => 5,
        'display_unit' => 'maund',
        'display_unit_kg' => 40,
        'export_max_rows' => 5000,
        'running_statuses' => ['active', 'harvesting'],
        'card_rows' => 3,
        'business_types' => ['farm'],
    ],

    'location_report' => [
        'stats_time' => '02:00',
        'min_businesses' => 5,
        'active_days' => 30,
        'months_back' => 13,
        'excluded_statuses' => ['closed', 'deleted'],
        'excluded_types' => [],
        'default_metrics' => ['businesses_total', 'businesses_active', 'members'],
        'batch' => 1000,
        'business_levels' => ['village', 'union', 'upazila', 'district'],
        'business_default_level' => 'village',
        'export_max_rows' => 5000,
    ],

    'meters' => [
        'name' => [2, 80],
        'meter_no_max' => 30,
        'token_no_max' => 30,
        'units' => [
            'electricity' => ['kwh'],
            'gas' => ['m3'],
            'water' => ['m3', 'litre'],
        ],
        'unusual_factor' => 3,
        'unusual_periods' => 3,
        'max_depth' => 2,
        'recharge_account' => '5290',
        'payment_account_default' => '1010',
        'per_page' => 25,
        'readings_on_page' => 24,
    ],

    'discounts' => [
        'check_each_line' => false,
        'max_percent' => 100,
        'owner_percent' => 100,
        'report' => [
            'per_page' => 25,
            'people_max' => 50,
        ],
    ],

    'billing' => [
        'enabled' => false,
        'trial_days' => 30,
        'grace_days' => 7,
        'invoice_mode' => 'per_owner',
        'free_module_keys' => [],
        'plans' => [
            [
                'key' => 'free',
                'name_bn' => 'ফ্রি',
                'name_en' => 'Free',
                'price_paisa' => 0,
            ],
            [
                'key' => 'basic',
                'name_bn' => 'বেসিক',
                'name_en' => 'Basic',
                'price_paisa' => 19900,
            ],
            [
                'key' => 'standard',
                'name_bn' => 'স্ট্যান্ডার্ড',
                'name_en' => 'Standard',
                'price_paisa' => 39900,
            ],
            [
                'key' => 'pro',
                'name_bn' => 'প্রো',
                'name_en' => 'Pro',
                'price_paisa' => 79900,
            ],
        ],
        // M32.13 more than one business of one owner: percent off from the 2nd, from the 3rd and so on.
        'multi_discount_enabled' => true,
        'discount_steps' => [['from' => 2, 'percent' => 10], ['from' => 3, 'percent' => 20]],
        // M32.11 paying several months at once: percent off, or months free.
        'terms' => [
            ['months' => 6, 'percent' => 10, 'free_months' => 0],
            ['months' => 12, 'percent' => 0, 'free_months' => 2],
        ],
        // M32.12 days before the trial ends, and M32.06 days before the extra time ends, on which the owner is told.
        'trial_remind_days' => [7, 3, 1],
        'grace_remind_days' => [1],
        // The same reminders by SMS, paid by HisabDali and never from the business's own SMS balance.
        'remind_sms' => true,
        'invoice_modes' => ['per_owner', 'per_business'],
        'trial_days_range' => [0, 365],
        'grace_days_range' => [0, 60],
        'discount_range' => [0, 100],
        'plan_price_max' => 100000,
        'plan_name_max' => 30,
        'confirm_words' => ['চালু করুন', 'turn on'],
        'reason' => [3, 200],
        'extend_max_days' => 365,
        'always_free_keys' => [
            'core.business',
            'core.party',
            'core.ledger',
            'core.notification',
            'core.billing',
            'core.security',
            'core.report',
        ],
        'warn_days' => 7,
        'ending_within' => [7, 15, 30],
        'per_page' => 25,
        'job_time' => '00:30',
        // Batch 10 (M32.01 to M32.03, M24.11). Starting values the admin changes: VAT on the fee (0 until the
        // tax adviser confirms the rate) and who the invoice is from.
        'vat_percent' => 0,
        'issuer_name' => 'হিসাবডালি (HisabDali)',
        'issuer_address' => '',
        'issuer_bin' => '',
        // Limits and switches.
        'bin_pattern' => '/^\d{9}(-?\d{4})?$/',
        'issuer_name_max' => 100,
        'issuer_address_max' => 200,
        'trial_all_modules' => true,      // everything is open during the trial
        // Seeing and taking out one's own data is never blocked by a plan.
        'always_allowed_actions' => ['view', 'export', 'print', 'view_members'],
        'invoice_prefix' => 'HI',
        'invoice_pad' => 5,
        'trial_invoice_days_before' => 7, // the first invoice; the monthly one comes on the 1st [default to confirm]
        'short_first_days' => 10,         // so few days left in the month: the next month is on the same invoice
        'round_fee_to' => 100,            // paisa: whole taka
        'admin_methods' => ['bkash', 'nagad', 'bank', 'cash'],
        'count_time' => '23:45',
        'invoice_time' => '00:50',
        'overview_rows' => 10,
        // ---- Batch 11 (M32.06, M32.11 to M32.13).
        // Most rows of discount steps, months at once and reminder days the admin may give.
        'discount_steps_max' => 5,
        'terms_max' => 5,
        'term_months_range' => [2, 36],
        'remind_days_max' => 5,
        'remind_days_range' => [0, 30],
        // A dearer price is announced at least this many days before it counts (Plan/01 M32: owners hear of it first).
        'price_notice_days' => 7,
        // More time from the admin for a business in its extra time or limited: at most today + this many days.
        'more_time_max_days' => 30,
        // The reminder job, Asia/Dhaka (after the invoice job; not in the night, because it sends SMS).
        'remind_time' => '09:10',
        // What still works while a business is limited (M32.06): paying, SMS and AI credit, switching business,
        // notices, one's own data copy, the phone's own sync answers and locking a lost phone.
        'limited_routes' => [
            'panel.subscription.*', 'panel.sms_purchases.*', 'panel.ai_credits.store', 'panel.ai_credits.pay', 'panel.ai_credits.cancel', 'panel.ai_credits.online',
            'panel.switch', 'panel.feedback.*', 'panel.notifications.*', 'panel.api_notifications.*', 'panel.data_exports.*',
            'panel.api_sync_*', 'panel.staff_devices.*', 'panel.seller_store.edit', 'panel.parties.statement_link_stop', // the last: a page outside is closed whenever its owner wants (batch 50)
        ],
        // Pages that only lead to a new entry or a change: they show the "limited" page instead of a form that cannot be saved.
        'limited_form_routes' => ['panel.*.create', 'panel.*.edit'],
    ],

    'help' => [
        'help' => [
            'video_hosts' => [],
            'link_hosts' => ['hisabdali.com', 'www.hisabdali.com'],
            'title' => [
                'article' => [5, 120],
                'tour_step' => [2, 40],
            ],
            'body' => [
                'article' => [20, 10000],
                'tour_step' => [10, 160],
            ],
            'video_seconds' => [5, 600],
            'url_max' => 500,
            'sort' => [0, 999],
            'default_sort' => 100,
            'max_app_build' => 999999,
            'bundle_page_size' => 100,
            'per_page' => 25,
            'min_votes_for_share' => 5,
            'first_tour' => 'first_run',
            'anchor_keys' => [
                'home.quick_entry_fab',
                'nav.transactions',
                'nav.farm',
                'nav.reports',
                'app_bar.sync_state',
                'sale.payment_section',
            ],
        ],
        'feedback' => [
            'max_per_user_day' => 10,
            'day_timezone' => 'Asia/Dhaka',
            'message' => [10, 1000],
            'reply' => [2, 1000],
            'note_max' => 1000,
            'preview_chars' => 60,
            'per_page' => 25,
            'api_limit' => 25,
            'api_max_limit' => 100,
            'diagnostics_keys' => [
                'app_build',
                'os_version',
                'device_model',
                'locale',
                'last_pull_at',
                'unsent_count',
                'held_count',
                'last_error_traces',
                'free_storage_mb',
            ],
            'max_error_traces' => 5,
            'rating_days' => 30,
        ],
        'support' => [
            'phone' => env('HISAB_SUPPORT_PHONE'),
            'hours_bn' => null,
            'hours_en' => null,
        ],
    ],

    // Batch 7 (MS4/MS5): lots and expiry, in-app notifications, backup and monitoring, own data copy, breach response, AI assistant.
    // Batch 27: two kinds of paper of one business never begin with the same letters. Papers made before keep their
    // number (new prefix => old ones), are found by it, and the counter goes on after them: read by App\Support\Numbering\Highest.
    // DE depreciation (DN is a loan taken as dadan), LA split lot (SA stock adjustment), SE seller (SL sale),
    // SK bought SMS and OR sales order (SO order of the online shop), CB bought AI credits (AC cost of an asset).
    // Batch 28: OS opening stock (OB opening balance), EA advance to an employee (SA stock adjustment), EP payment to an employee and
    // PS page of a service provider (SP payment to a supplier), AX asset that went out (AD advertisement), PA bought ad package (AP asset).
    'number_series' => [
        'old_prefixes' => ['DE' => ['DN'], 'LA' => ['SA'], 'SE' => ['SL'], 'SK' => ['SO'], 'OR' => ['SO'], 'CB' => ['AC'],
            'OS' => ['OB'], 'EA' => ['SA'], 'EP' => ['SP'], 'PS' => ['SP'], 'AX' => ['AD'], 'PA' => ['AP']],
    ],

    'lots' => [
        'prefix' => 'LT',
        'split_prefix' => 'LA',
        'lot_no_max' => 30,
        'lot_no_pattern' => '/^[A-Za-z0-9\\-\\/]{1,30}$/',
        'expiry_max_years' => 10,
        'expiry_alert_days' => 30,
        'expiry_alert_days_max' => 180,
        'low_stock_alert' => true,
        'low_stock_repeat_hours' => 24,
        'notify_types' => [
            'lot_expiring' => 'stock.lot_expiring',
            'lot_expired' => 'stock.lot_expired',
            'low_stock' => 'stock.low',
        ],
        'new_lot_types' => ['opening', 'harvest_in', 'purchase_in', 'adjust_in', 'sale_return_in', 'seed_keep_in', 'process_in'],
        'sources' => [
            'harvest_in' => 'harvest',
            'purchase_in' => 'purchase',
            'opening' => 'opening',
            'adjust_in' => 'adjust',
            'sale_return_in' => 'return',
            'seed_keep_in' => 'other',
            'process_in' => 'other', // batch 37
        ],
        'grades' => ['a', 'b', 'c'],
        'moisture' => [0, 100],
        'notes_max' => 250,
        'split_notes_max' => 500,
        'reverse_reason' => [10, 250],
        'per_page' => 25,
        'movements_per_page' => 50,
        'picker_max' => 50,
        'card_max' => 5,
        'alerts_shown' => 50,
    ],

    // Batch 11: online allotment, reservation and goods on the way (M09.05).
    'online_stock' => [
        'hold_minutes' => 30,             // an unpaid order keeps its goods this long (Plan/02)
        'hold_minutes_max' => 1440,
        // The shop counter: refuse = open stock only; free = also goods no order asked for; allow = always, the owner is told [default to confirm].
        'shop_rule' => 'refuse',
        'shop_rules' => ['refuse', 'free', 'allow'],
        'always_through' => ['adjust_out', 'damage_out'], // it already happened
        'transit_store_name' => 'পথে থাকা পণ্য',
        'reason' => [5, 250],
        'items_per_page' => 25,
        'per_page' => 25,
        'expire_batch' => 500,
    ],

    'notifications' => [
        'timezone' => 'Asia/Dhaka',
        'quiet_hours' => [
            'start' => '22:00',
            'end' => '07:00',
        ],
        'daily_push_limit' => 10,
        'summary_delay_minutes' => 30,
        'push_ttl_hours' => 24,
        'push_retry_minutes' => [1, 5, 15],
        'push_max_chars' => 120,
        'in_app_max_chars' => 500,
        'in_app_long_types' => ['security.breach_notice', 'security.breach_owner_parties', 'security.account'],
        'title_max_chars' => 120,
        'lock_safe_vars' => ['app', 'n', 'count', 'days'],
        'push_driver' => 'log',
        'fanout_chunk' => 100,
        'retention_days' => 365,
        'per_page' => 30,
        'bell_items' => 5,
        'api_limit' => 30,
        'api_max_limit' => 100,
        'groups' => ['reminders', 'stock', 'team', 'system', 'security'],
        'locked_groups' => ['security'],
        'default_type' => [
            'ntf' => null,
            'group' => 'system',
            'permission' => null,
            'module' => 'core.notification',
            'urgent' => false,
            'push' => true,
            'push_template' => null,
        ],
        'types' => [
            'security.notice' => [
                'ntf' => 'NTF-03',
                'group' => 'security',
                'permission' => null,
                'module' => 'core.notification',
                'urgent' => true,
                'push' => true,
                'push_template' => null,
            ],
            // M26.08 (batch 49): the notice after a data breach, the one to an owner about parties of the business, and the news of an incident to admins.
            'security.breach_notice' => ['ntf' => 'NTF-33', 'group' => 'security', 'permission' => null, 'module' => 'core.notification', 'urgent' => true, 'push' => true, 'push_template' => null],
            'security.breach_owner_parties' => ['ntf' => 'NTF-33', 'group' => 'security', 'permission' => null, 'module' => 'core.notification', 'urgent' => true, 'push' => true, 'push_template' => 'security.breach_notice'],
            'security.breach_admin' => ['ntf' => 'NTF-34', 'group' => 'security', 'permission' => null, 'module' => 'core.notification', 'urgent' => true, 'push' => true, 'push_template' => null],
            // A note about the person's own account (Notice::inApp: export ready, number changed, answer to a data request). Added by hand (batch 49).
            'security.account' => ['ntf' => 'NTF-03', 'group' => 'security', 'permission' => null, 'module' => 'core.notification', 'urgent' => true, 'push' => true, 'push_template' => null],
            'team.removed' => [
                'ntf' => 'NTF-05',
                'group' => 'team',
                'permission' => null,
                'module' => 'core.business',
                'urgent' => true,
                'push' => true,
                'push_template' => null,
                'allow_non_member' => true,
            ],
            'staff.invite' => [
                'ntf' => 'NTF-04',
                'group' => 'team',
                'permission' => null,
                'module' => 'core.business',
                'urgent' => false,
                'push' => true,
                'push_template' => null,
                'allow_non_member' => true,
            ],
            'business.suspended' => [
                'ntf' => 'NTF-11',
                'group' => 'system',
                'permission' => 'core.business.profile.view',
                'module' => 'core.business',
                'urgent' => true,
                'push' => true,
                'push_template' => null,
            ],
            'reminder.task_due' => [
                'ntf' => 'NTF-14',
                'group' => 'reminders',
                'permission' => 'core.operation.reminder.view',
                'module' => 'core.operation',
                'urgent' => false,
                'push' => true,
                'push_template' => 'reminder.task_push',
            ],
            'reminder.tasks_today' => [
                'ntf' => 'NTF-14',
                'group' => 'reminders',
                'permission' => 'core.operation.reminder.view',
                'module' => 'core.operation',
                'urgent' => false,
                'push' => true,
                'push_template' => 'reminder.task_push',
            ],
            'stock.shortage' => [
                'ntf' => 'NTF-15',
                'group' => 'stock',
                'permission' => 'core.inventory.stock.adjust',
                'module' => 'core.inventory',
                'urgent' => false,
                'push' => true,
                'push_template' => 'stock.news_push',
            ],
            'stock.lot_expiring' => [
                'ntf' => 'NTF-21',
                'group' => 'stock',
                'permission' => 'core.inventory.stock.adjust',
                'module' => 'core.inventory',
                'urgent' => false,
                'push' => true,
                'push_template' => 'stock.news_push',
            ],
            'stock.lot_expired' => [
                'ntf' => 'NTF-21',
                'group' => 'stock',
                'permission' => 'core.inventory.stock.adjust',
                'module' => 'core.inventory',
                'urgent' => false,
                'push' => true,
                'push_template' => 'stock.news_push',
            ],
            'stock.low' => [
                'ntf' => 'NTF-22',
                'group' => 'stock',
                'permission' => 'core.inventory.stock.adjust',
                'module' => 'core.inventory',
                'urgent' => false,
                'push' => true,
                'push_template' => 'stock.news_push',
            ],
            'reminder.payment_due' => [
                'ntf' => 'NTF-18',
                'group' => 'reminders',
                'permission' => 'core.ledger.loan.create',
                'module' => 'core.ledger',
                'urgent' => false,
                'push' => true,
                'push_template' => 'reminder.payment_push',
            ],
            // Batch 21: dates of loans, leases, instalments, bills and services; until now these were only written in the log.
            'loan.due' => ['ntf' => 'NTF-18', 'group' => 'reminders', 'permission' => 'core.ledger.loan.view', 'module' => 'core.ledger', 'urgent' => false, 'push' => true, 'push_template' => null],
            'lease.due' => ['ntf' => 'NTF-18', 'group' => 'reminders', 'permission' => 'agri.farm.lease.view', 'module' => 'agri.farm', 'urgent' => false, 'push' => true, 'push_template' => null],
            'instalment.due' => ['ntf' => 'NTF-18', 'group' => 'reminders', 'permission' => 'core.ledger.instalment.view', 'module' => 'core.ledger', 'urgent' => false, 'push' => true, 'push_template' => null],
            'bill.due' => ['ntf' => 'NTF-18', 'group' => 'reminders', 'permission' => 'core.ledger.bill.view', 'module' => 'core.ledger', 'urgent' => false, 'push' => true, 'push_template' => null],
            'asset.service_due' => ['ntf' => 'NTF-14', 'group' => 'reminders', 'permission' => 'core.asset.service.view', 'module' => null, 'urgent' => false, 'push' => true, 'push_template' => null],
            // Batch 25 (M30.02): the next day of a vaccine or worming, the expected day of a birth.
            'livestock.care' => ['ntf' => null, 'group' => 'reminders', 'permission' => 'agri.livestock.unit.view', 'module' => 'agri.livestock', 'urgent' => false, 'push' => true, 'push_template' => null],
            // M13.20 (batch 21): entries that came late into a closed year; who may close it.
            'year_close.late' => ['ntf' => null, 'group' => 'system', 'permission' => 'core.ledger.year.close', 'module' => 'core.ledger', 'urgent' => false, 'push' => true, 'push_template' => null],
            // M13.15 cheque reminders (batch 9): N days before the cheque date, and on the date.
            'cheques.due_soon' => ['ntf' => 'NTF-18', 'group' => 'reminders', 'permission' => 'core.ledger.cheque.view', 'module' => 'core.ledger', 'urgent' => false, 'push' => true, 'push_template' => null],
            'cheques.due_today' => ['ntf' => 'NTF-18', 'group' => 'reminders', 'permission' => 'core.ledger.cheque.view', 'module' => 'core.ledger', 'urgent' => false, 'push' => true, 'push_template' => null],
            // Batch 10: M14.05 a drawer short or over by more than the tolerance; M14.06 an offline bill sold more than the stock.
            'pos.shift_difference' => ['ntf' => 'NTF-38', 'group' => 'system', 'permission' => 'commerce.pos.shift.reopen', 'module' => 'commerce.pos', 'urgent' => false, 'push' => true, 'push_template' => null],
            'pos.stock_conflict' => ['ntf' => 'NTF-39', 'group' => 'stock', 'permission' => 'commerce.pos.stock_conflict.view', 'module' => 'commerce.pos', 'urgent' => false, 'push' => true, 'push_template' => null],
            // M15.01, M15.02 seller verification and licences (batch 10). Decisions always arrive; permission null = owner only.
            'seller.decision' => ['ntf' => null, 'group' => 'system', 'permission' => null, 'module' => 'core.notification', 'urgent' => false, 'push' => true, 'push_template' => null],
            'seller.licence_decision' => ['ntf' => null, 'group' => 'system', 'permission' => null, 'module' => 'core.notification', 'urgent' => false, 'push' => true, 'push_template' => null],
            'seller.licence_expiring' => ['ntf' => null, 'group' => 'reminders', 'permission' => 'commerce.seller.licence.view', 'module' => 'commerce.seller', 'urgent' => false, 'push' => true, 'push_template' => null],
            'seller.licence_expired' => ['ntf' => null, 'group' => 'reminders', 'permission' => 'commerce.seller.licence.view', 'module' => 'commerce.seller', 'urgent' => false, 'push' => true, 'push_template' => null],
            // M15.12 (batch 12): the admin approved, refused, stopped or gave back an online product.
            'listing.decision' => ['ntf' => null, 'group' => 'system', 'permission' => 'commerce.seller.listing.update', 'module' => 'commerce.seller', 'urgent' => false, 'push' => true, 'push_template' => null],
            // M15.08 online orders (batch 12): the people who see orders, at once.
            'order.new' => ['ntf' => null, 'group' => 'system', 'permission' => 'commerce.seller.order.view', 'module' => 'commerce.seller', 'urgent' => true, 'push' => true, 'push_template' => null],
            'order.buyer_cancelled' => ['ntf' => null, 'group' => 'system', 'permission' => 'commerce.seller.order.view', 'module' => 'commerce.seller', 'urgent' => true, 'push' => true, 'push_template' => null],
            'order.buyer_got' => ['ntf' => null, 'group' => 'system', 'permission' => 'commerce.seller.order.view', 'module' => 'commerce.seller', 'urgent' => false, 'push' => true, 'push_template' => null],
            'order.late' => ['ntf' => null, 'group' => 'system', 'permission' => 'commerce.seller.order.view', 'module' => 'commerce.seller', 'urgent' => false, 'push' => true, 'push_template' => null],
            'order.timed_out' => ['ntf' => null, 'group' => 'system', 'permission' => 'commerce.seller.order.view', 'module' => 'commerce.seller', 'urgent' => false, 'push' => true, 'push_template' => null],
            'order.return_asked' => ['ntf' => null, 'group' => 'system', 'permission' => 'commerce.seller.order.view', 'module' => 'commerce.seller', 'urgent' => false, 'push' => true, 'push_template' => null],
            // Batch 14 (M18.09): near or over the limit, products off and back, invoices, payments checked.
            'commission.dues' => ['ntf' => null, 'group' => 'system', 'permission' => 'commerce.seller.dues.view', 'module' => 'commerce.seller', 'urgent' => false, 'push' => true, 'push_template' => null],
            // Batch 15 (M20.01): complaints; the seller, the one who complained, HisabDali's admins.
            'complaint.for_seller' => ['ntf' => null, 'group' => 'system', 'permission' => 'commerce.seller.order.view', 'module' => 'commerce.seller', 'urgent' => false, 'push' => true, 'push_template' => null],
            // Batch 23 (M81.15): a complaint about a service, for the provider's people.
            'complaint.for_provider' => ['ntf' => null, 'group' => 'system', 'permission' => 'commerce.service.booking.view', 'module' => 'commerce.service', 'urgent' => false, 'push' => true, 'push_template' => null],
            'complaint.for_buyer' => ['ntf' => null, 'group' => 'system', 'permission' => null, 'module' => 'core.notification', 'urgent' => false, 'push' => true, 'push_template' => null, 'allow_non_member' => true],
            // Batch 19 (M80.02): an admin took a personal ad down.
            'ad.for_poster' => ['ntf' => null, 'group' => 'system', 'permission' => null, 'module' => 'core.notification', 'urgent' => false, 'push' => true, 'push_template' => null, 'allow_non_member' => true],
            // Batch 20: somebody who asked about an ad (M80.05, M80.06).
            'ad.for_buyer' => ['ntf' => null, 'group' => 'system', 'permission' => null, 'module' => 'core.notification', 'urgent' => false, 'push' => true, 'push_template' => null, 'allow_non_member' => true],
            // Batch 20 (M80.08): reports have hidden an ad; for the admins who decide.
            'ad.for_support' => ['ntf' => null, 'group' => 'system', 'permission' => null, 'module' => 'core.notification', 'urgent' => false, 'push' => true, 'push_template' => null, 'allow_non_member' => true],
            // Batch 20: somebody wrote from the contact page or asked for a service; for the admins.
            'site_message.for_support' => ['ntf' => null, 'group' => 'system', 'permission' => null, 'module' => 'core.notification', 'urgent' => false, 'push' => true, 'push_template' => null, 'allow_non_member' => true],
            // Batch 22 (M38.03): in the evening, who handed in nothing or less and what is owed in all.
            // Batch 24 (M39.01): vehicles that go out tomorrow, and those that are not back in time.
            'rental.due' => ['ntf' => null, 'group' => 'reminders', 'permission' => 'transport.rental.booking.view', 'module' => 'transport.rental', 'urgent' => false, 'push' => true, 'push_template' => null],
            // Batch 26 (M42.02): in the morning, how many are booked today with you or in the salon.
            'salon.day' => ['ntf' => null, 'group' => 'reminders', 'permission' => 'service.salon.appointment.view', 'module' => 'service.salon', 'urgent' => false, 'push' => true, 'push_template' => null],
            // Batch 27 (M43.03): in the morning, how many orders are to be ready today and how many are over their day.
            // Batch 27 (M43.06): the SMS of a laundry are used up, so nobody is told by SMS that the clothes are ready.
            'laundry.sms_empty' => ['ntf' => null, 'group' => 'system', 'permission' => 'service.laundry.sms.manage', 'module' => 'service.laundry', 'urgent' => false, 'push' => true, 'push_template' => null],
            // Batch 38 (M64.03): deliveries to sites that are due today or late, in the morning; no names.
            'bake_order.day' => ['ntf' => null, 'group' => 'reminders', 'permission' => 'commerce.bakery.order.view', 'module' => 'commerce.bakery', 'urgent' => false, 'push' => true, 'push_template' => null], // batch 40 (M67.03)
            'publisher_return.soon' => ['ntf' => null, 'group' => 'reminders', 'permission' => 'commerce.book_shop.season.view', 'module' => 'commerce.book_shop', 'urgent' => false, 'push' => true, 'push_template' => null], // batch 40 (M66.04)
            'school_order.day' => ['ntf' => null, 'group' => 'reminders', 'permission' => 'commerce.book_shop.school.view', 'module' => 'commerce.book_shop', 'urgent' => false, 'push' => true, 'push_template' => null], // batch 39 (M66.03)
            'gear_hire.day' => ['ntf' => null, 'group' => 'reminders', 'permission' => 'service.events.hire.view', 'module' => 'service.events', 'urgent' => false, 'push' => true, 'push_template' => null], // batch 41 (M68.05)
            'event.day' => ['ntf' => null, 'group' => 'reminders', 'permission' => 'service.events.booking.view', 'module' => 'service.events', 'urgent' => false, 'push' => true, 'push_template' => null], // batch 40 (M68.01)
            'hotel.day' => ['ntf' => null, 'group' => 'reminders', 'permission' => 'service.hotel.booking.view', 'module' => 'service.hotel', 'urgent' => false, 'push' => true, 'push_template' => null], // batch 41 (M69.02): how many arrive and leave today; no name
            'hotel.form_d' => ['ntf' => null, 'group' => 'reminders', 'permission' => 'service.hotel.guest.manage', 'module' => 'service.hotel', 'urgent' => false, 'push' => true, 'push_template' => null], // batch 41 (M69.03): form D of a foreign guest is not marked as sent; no name
            // Batch 39 (M64.04): prices of a company that came into force by themselves this morning.
            'price_change.applied' => ['ntf' => null, 'group' => 'reminders', 'permission' => 'core.inventory.item.view', 'module' => 'commerce.hardware', 'urgent' => false, 'push' => true, 'push_template' => null],
            'site_delivery.day' => ['ntf' => null, 'group' => 'reminders', 'permission' => 'commerce.hardware.delivery.view', 'module' => 'commerce.hardware', 'urgent' => false, 'push' => true, 'push_template' => null],
            // Batch 37 (M62.03): how many trials and deliveries a tailor has today; and the SMS of the shop are used up, so nobody is told that the clothes are ready.
            'tailor.day' => ['ntf' => null, 'group' => 'reminders', 'permission' => 'commerce.tailoring.work.manage', 'module' => 'commerce.tailoring', 'urgent' => false, 'push' => true, 'push_template' => null],
            // Batch 38 (M62.05): the day before a season of the shop begins, and the day after it has ended.
            'tailor.season' => ['ntf' => null, 'group' => 'reminders', 'permission' => 'commerce.tailoring.season.manage', 'module' => 'commerce.tailoring', 'urgent' => false, 'push' => true, 'push_template' => null],
            'tailor.sms_empty' => ['ntf' => null, 'group' => 'system', 'permission' => 'commerce.tailoring.sms.manage', 'module' => 'commerce.tailoring', 'urgent' => false, 'push' => true, 'push_template' => null],
            // Batch 38 (M63.03): how many repairs are due, late or not collected; and the SMS of the shop are used up, so nobody is told that a repair is ready.
            'repair.day' => ['ntf' => null, 'group' => 'reminders', 'permission' => 'commerce.phone_shop.repair.work', 'module' => 'commerce.phone_shop', 'urgent' => false, 'push' => true, 'push_template' => null],
            'repair.sms_empty' => ['ntf' => null, 'group' => 'system', 'permission' => 'commerce.phone_shop.sms.manage', 'module' => 'commerce.phone_shop', 'urgent' => false, 'push' => true, 'push_template' => null],
            // Batch 30 (M49.04): the SMS of an association are used up, so the monthly accounts of its members stand still.
            'coop.sms_empty' => ['ntf' => null, 'group' => 'system', 'permission' => 'community.association.passbook.sms', 'module' => 'community.association', 'urgent' => false, 'push' => true, 'push_template' => null],
            // Batch 31 (M50.05): the monthly reminder about dues of flats stopped for want of SMS.
            'building.sms_empty' => ['ntf' => null, 'group' => 'system', 'permission' => 'community.building.notice.send', 'module' => 'community.building', 'urgent' => false, 'push' => true, 'push_template' => null],
            // Batch 43 (M73.03, M74.02): the SMS of a school or a coaching centre are used up, so none go to guardians.
            'school.sms_empty' => ['ntf' => null, 'group' => 'system', 'permission' => 'education.school.message.send', 'module' => 'education.school', 'urgent' => false, 'push' => true, 'push_template' => null],
            'tutor.sms_empty' => ['ntf' => null, 'group' => 'system', 'permission' => 'education.tutor.message.send', 'module' => 'education.tutor', 'urgent' => false, 'push' => true, 'push_template' => null], // batch 44 (M75.04)
            // Batch 44 (M75.04): the morning of a fee date, for the tutor himself: at how many places, no name and no sum.
            'tutor.fee_day' => ['ntf' => null, 'group' => 'reminders', 'permission' => 'education.tutor.fee.view', 'module' => 'education.tutor', 'urgent' => false, 'push' => true, 'push_template' => null],
            'vet.vaccine_day' => ['ntf' => null, 'group' => 'reminders', 'permission' => 'health.vet.vaccine.view', 'module' => 'health.vet', 'urgent' => false, 'push' => true, 'push_template' => null], // batch 45 (M78.03): how many vaccines are due today at a vet clinic, once a day, never a name
            'vet.sms_empty' => ['ntf' => null, 'group' => 'system', 'permission' => 'health.vet.message.send', 'module' => 'health.vet', 'urgent' => false, 'push' => true, 'push_template' => null], // batch 45 (M78.03): SMS before a vaccine day do not go, the SMS are used up
            'garage.service' => ['ntf' => null, 'group' => 'reminders', 'permission' => 'service.garage.reminder.view', 'module' => 'service.garage', 'urgent' => false, 'push' => true, 'push_template' => null], // batch 47 (M84.05): how many next services are due today in a garage, once a day, never a name
            'garage.sms_empty' => ['ntf' => null, 'group' => 'system', 'permission' => 'service.garage.reminder.manage', 'module' => 'service.garage', 'urgent' => false, 'push' => true, 'push_template' => null], // batch 47 (M84.05): SMS to customers of a garage stand still
            'chamber.sms_empty' => ['ntf' => null, 'group' => 'system', 'permission' => 'health.chamber.hours.manage', 'module' => 'health.chamber', 'urgent' => false, 'push' => true, 'push_template' => null], // batch 44 (M76.01): SMS on serials do not go, the SMS are used up
            'diag.sms_empty' => ['ntf' => null, 'group' => 'system', 'permission' => 'health.diagnostic.bill.manage', 'module' => 'health.diagnostic', 'urgent' => false, 'push' => true, 'push_template' => null], // batch 45 (M77.05): SMS on papers do not go, the SMS are used up
            'coaching.sms_empty' => ['ntf' => null, 'group' => 'system', 'permission' => 'education.coaching.message.send', 'module' => 'education.coaching', 'urgent' => false, 'push' => true, 'push_template' => null],
            'laundry.day' => ['ntf' => null, 'group' => 'reminders', 'permission' => 'service.laundry.work.manage', 'module' => 'service.laundry', 'urgent' => false, 'push' => true, 'push_template' => null],
            // Batch 33 (M54.06): a member's account of a finished month, for the member alone; no sum in it.
            'mess.month_ready' => ['ntf' => null, 'group' => 'system', 'permission' => 'home.mess.own.view', 'module' => 'home.mess', 'urgent' => false, 'push' => true, 'push_template' => null],
            // Batch 34 (M56.02, M56.04): a paper of a person comes to its last day, a special day comes; without a name.
            'my.paper' => ['ntf' => null, 'group' => 'reminders', 'permission' => 'home.assistant.paper.view', 'module' => 'home.assistant', 'urgent' => false, 'push' => true, 'push_template' => null],
            'my.day' => ['ntf' => null, 'group' => 'reminders', 'permission' => 'home.assistant.day.view', 'module' => 'home.assistant', 'urgent' => false, 'push' => true, 'push_template' => null],
            // Batch 35 (M57.02): a running flock without a line of today, in the evening.
            'poultry.evening' => ['ntf' => null, 'group' => 'reminders', 'permission' => 'agri.livestock.record.create', 'module' => 'agri.livestock', 'urgent' => false, 'push' => true, 'push_template' => null],
            'fish.lease_end' => ['ntf' => null, 'group' => 'reminders', 'permission' => 'agri.fishery.lease.view', 'module' => 'agri.fishery', 'urgent' => false, 'push' => true, 'push_template' => null], // batch 47 (M85.01)
            'fish.evening' => ['ntf' => null, 'group' => 'reminders', 'permission' => 'agri.livestock.record.create', 'module' => 'agri.fishery', 'urgent' => false, 'push' => true, 'push_template' => null], // batch 47 (M85.03)
            // Batch 36 (M60.02): farmers whose collection day is today; (M59.04): the day before a buyer takes a booked animal.
            // Batch 37 (M61.04): advances against sacks to pay back tomorrow, once for all.
            'sack_advance.due' => ['ntf' => null, 'group' => 'reminders', 'permission' => 'agri.rice_mill.advance.view', 'module' => 'agri.rice_mill', 'urgent' => false, 'push' => true, 'push_template' => null],
            // Batch 36 (M60.03): purchases come to their last day to pay a company, once a day for all.
            'company.due' => ['ntf' => null, 'group' => 'reminders', 'permission' => 'commerce.feed_shop.company.view', 'module' => 'M60', 'urgent' => false, 'push' => true, 'push_template' => null],
            'company.due_medicine' => ['ntf' => null, 'group' => 'reminders', 'permission' => 'commerce.pharmacy.company.view', 'module' => 'M83', 'urgent' => false, 'push' => true, 'push_template' => null], // batch 46 (M83.04)
            'feed_shop.expiry' => ['ntf' => null, 'group' => 'reminders', 'permission' => 'core.inventory.stock.adjust', 'module' => 'commerce.feed_shop', 'urgent' => false, 'push' => true, 'push_template' => null], // batch 37 (M60.04)
            'feed_shop.collect' => ['ntf' => null, 'group' => 'reminders', 'permission' => 'commerce.feed_shop.credit.view', 'module' => 'M60', 'urgent' => false, 'push' => true, 'push_template' => null],
            'furniture.plan_due' => ['ntf' => null, 'group' => 'reminders', 'permission' => 'commerce.furniture.plan.view', 'module' => 'commerce.furniture', 'urgent' => false, 'push' => true, 'push_template' => null], // batch 42 (M71.04): the same for a furniture workshop
            'furniture.day' => ['ntf' => null, 'group' => 'reminders', 'permission' => 'commerce.furniture.order.view', 'module' => 'commerce.furniture', 'urgent' => false, 'push' => true, 'push_template' => null], // batch 42 (M71.01): how many orders are due today or late; no name
            'phone_shop.plan_due' => ['ntf' => null, 'group' => 'reminders', 'permission' => 'commerce.phone_shop.plan.view', 'module' => 'commerce.phone_shop', 'urgent' => false, 'push' => true, 'push_template' => null], // batch 38 (M63.05): instalments of customers that are due today or late
            'cold.season' => ['ntf' => null, 'group' => 'reminders', 'permission' => 'agri.rice_mill.storage.view', 'module' => 'agri.rice_mill', 'urgent' => false, 'push' => true, 'push_template' => null], // batch 37 (M61.03): the last day of a season of the cold storage
            'phone_shop.numbers' => ['ntf' => null, 'group' => 'reminders', 'permission' => 'commerce.phone_shop.serial.manage', 'module' => 'commerce.phone_shop', 'urgent' => false, 'push' => true, 'push_template' => null], // batch 38 (M63.01): a sale without its IMEI numbers
            'phone_shop.claims' => ['ntf' => null, 'group' => 'reminders', 'permission' => 'commerce.phone_shop.warranty.view', 'module' => 'commerce.phone_shop', 'urgent' => false, 'push' => true, 'push_template' => null], // batch 38 (M63.02): long at a service centre
            'cattle.booking' => ['ntf' => null, 'group' => 'reminders', 'permission' => 'agri.livestock.money.create', 'module' => 'agri.livestock', 'urgent' => false, 'push' => true, 'push_template' => null],
            // Batch 35 (M58.02): the milk of a time of the day is not written, in the evening.
            'dairy.milk' => ['ntf' => null, 'group' => 'reminders', 'permission' => 'agri.livestock.record.create', 'module' => 'agri.livestock', 'urgent' => false, 'push' => true, 'push_template' => null],
            // Batch 51 (M58.05): a round to daily customers that is not written, in the evening.
            'dairy.round' => ['ntf' => null, 'group' => 'reminders', 'permission' => 'agri.livestock.milk.deliver', 'module' => 'agri.livestock', 'urgent' => false, 'push' => true, 'push_template' => null],
            // Batch 36 (M59.03): so many days since the last weighing of a fattening farm, once after each weighing.
            'fat.weigh' => ['ntf' => null, 'group' => 'reminders', 'permission' => 'agri.livestock.record.create', 'module' => 'agri.livestock', 'urgent' => false, 'push' => true, 'push_template' => null],
            // Batch 39 (M65.05, M65.02): a float or the drawer of an agent is below its limit; the day has entries and is not matched yet.
            'mfs.low' => ['ntf' => null, 'group' => 'reminders', 'permission' => 'commerce.mfs_agent.float.view', 'module' => 'commerce.mfs_agent', 'urgent' => false, 'push' => true, 'push_template' => null],
            'mfs.day' => ['ntf' => null, 'group' => 'reminders', 'permission' => 'commerce.mfs_agent.day.close', 'module' => 'commerce.mfs_agent', 'urgent' => false, 'push' => true, 'push_template' => null],
            // Batch 49 (M24.10): a module may be tried here, or its rollout no longer reaches this business.
            'module.pilot_offered' => ['ntf' => 'NTF-27', 'group' => 'system', 'permission' => null, 'module' => 'core.notification', 'urgent' => false, 'push' => true, 'push_template' => null],
            'module.rollout_removed' => ['ntf' => 'NTF-27', 'group' => 'system', 'permission' => null, 'module' => 'core.notification', 'urgent' => false, 'push' => true, 'push_template' => null],
            // Batch 51 (M07.02, NTF-20): the pay day of farm workers, in the morning: how many are owed, no sum and no name.
            'labour.pay_day' => ['ntf' => 'NTF-20', 'group' => 'reminders', 'permission' => 'agri.labor.wage.pay', 'module' => 'agri.labor', 'urgent' => false, 'push' => true, 'push_template' => null],
            'transport.evening' => ['ntf' => null, 'group' => 'system', 'permission' => 'transport.collection.deposit.view', 'module' => 'transport.collection', 'urgent' => false, 'push' => true, 'push_template' => null],
            // Batch 24 (M37.06): the last day to pay a fine comes near; a driver's part of an accident, for the driver who may see the own account.
            'transport.fine' => ['ntf' => null, 'group' => 'reminders', 'permission' => 'transport.vehicle.incident.view', 'module' => 'transport.vehicle', 'urgent' => false, 'push' => true, 'push_template' => null],
            'transport.driver_share' => ['ntf' => null, 'group' => 'system', 'permission' => null, 'module' => 'core.notification', 'urgent' => false, 'push' => true, 'push_template' => null, 'allow_non_member' => true],
            // Batch 22: a booking of a service, for the provider's people and for the buyer (M81.04, M81.05); a business let in as a provider or not (M81.02).
            'service.for_provider' => ['ntf' => null, 'group' => 'system', 'permission' => 'commerce.service.booking.view', 'module' => 'commerce.service', 'urgent' => true, 'push' => true, 'push_template' => null],
            'service.for_buyer' => ['ntf' => null, 'group' => 'system', 'permission' => null, 'module' => 'core.notification', 'urgent' => true, 'push' => true, 'push_template' => null, 'allow_non_member' => true],
            // Batch 24 (M81.12): ratings, marks and objections, for the provider's people and for the buyer.
            'service.rating' => ['ntf' => null, 'group' => 'system', 'permission' => 'commerce.service.booking.view', 'module' => 'commerce.service', 'urgent' => false, 'push' => true, 'push_template' => null],
            'service.my_rating' => ['ntf' => null, 'group' => 'system', 'permission' => null, 'module' => 'core.notification', 'urgent' => false, 'push' => true, 'push_template' => null, 'allow_non_member' => true],
            // Batch 23: what a provider without a shop owes HisabDali (M81.09); with a shop it is commission.dues.
            'service.dues' => ['ntf' => null, 'group' => 'system', 'permission' => 'commerce.service.money.view', 'module' => 'commerce.service', 'urgent' => false, 'push' => true, 'push_template' => null],
            'service.provider_state' => ['ntf' => null, 'group' => 'system', 'permission' => 'commerce.service.profile.manage', 'module' => 'commerce.service', 'urgent' => false, 'push' => true, 'push_template' => null],
            // Batch 23: a category goes over the month's budget (M23.07); somebody wrote from the page behind a QR code (M35.04).
            // Batch 25 (M33.05): a period is over and its depreciation is not written.
            'asset.depreciation' => ['ntf' => null, 'group' => 'reminders', 'permission' => 'core.asset.depreciation.post', 'module' => 'core.asset', 'urgent' => false, 'push' => true, 'push_template' => null],
            // Batch 26 (M13.19): the day a person chose for zakat has come; for that person only, without a figure.
            'zakat.due' => ['ntf' => null, 'group' => 'reminders', 'permission' => null, 'module' => 'core.notification', 'urgent' => false, 'push' => true, 'push_template' => null],
            // Batch 28 (M46.01): in the morning, how many jobs of a press are to be handed over today and how many are late.
            'press.day' => ['ntf' => null, 'group' => 'reminders', 'permission' => 'service.press.job.manage', 'module' => 'service.press', 'urgent' => false, 'push' => true, 'push_template' => null],
            // Batch 29 (M48.01): the planned end of a committee comes near; nobody's name is in it.
            'community.committee_end' => ['ntf' => null, 'group' => 'reminders', 'permission' => 'community.mosque.committee.view', 'module' => 'community.mosque', 'urgent' => false, 'push' => true, 'push_template' => null],
            // Batch 31 (M49.06): the same for an association, a building and a club; and, for all four, in the morning how many decisions have their last day.
            'community.association.committee_end' => ['ntf' => null, 'group' => 'reminders', 'permission' => 'community.association.committee.view', 'module' => 'community.association', 'urgent' => false, 'push' => true, 'push_template' => null],
            'community.building.committee_end' => ['ntf' => null, 'group' => 'reminders', 'permission' => 'community.building.committee.view', 'module' => 'community.building', 'urgent' => false, 'push' => true, 'push_template' => null],
            'community.club.committee_end' => ['ntf' => null, 'group' => 'reminders', 'permission' => 'community.club.committee.view', 'module' => 'community.club', 'urgent' => false, 'push' => true, 'push_template' => null],
            'community.mosque.decision_due' => ['ntf' => null, 'group' => 'reminders', 'permission' => 'community.mosque.meeting.manage', 'module' => 'community.mosque', 'urgent' => false, 'push' => true, 'push_template' => null],
            'community.association.decision_due' => ['ntf' => null, 'group' => 'reminders', 'permission' => 'community.association.meeting.manage', 'module' => 'community.association', 'urgent' => false, 'push' => true, 'push_template' => null],
            'community.building.decision_due' => ['ntf' => null, 'group' => 'reminders', 'permission' => 'community.building.meeting.manage', 'module' => 'community.building', 'urgent' => false, 'push' => true, 'push_template' => null],
            'community.club.decision_due' => ['ntf' => null, 'group' => 'reminders', 'permission' => 'community.club.meeting.manage', 'module' => 'community.club', 'urgent' => false, 'push' => true, 'push_template' => null],
            // Batch 29 (M47.01): the own clock runs since more than 12 hours; for that person only.
            'freelance.clock_open' => ['ntf' => null, 'group' => 'reminders', 'permission' => 'service.freelance.time.record', 'module' => 'service.freelance', 'urgent' => false, 'push' => true, 'push_template' => null],
            // Batch 32 (M52.03, M52.04): days of savings and of money lent or borrowed at home; never a name, a bank or a sum.
            // Batch 34 (M56.03): a task whose time has come; it never says which.
            'my_tasks.due' => ['ntf' => null, 'group' => 'reminders', 'permission' => 'home.assistant.task.view', 'module' => 'home.assistant', 'urgent' => false, 'push' => true, 'push_template' => null],
            'home.saving_pay' => ['ntf' => null, 'group' => 'reminders', 'permission' => 'home.personal.saving.view', 'module' => 'home.personal', 'urgent' => false, 'push' => true, 'push_template' => null],
            'home.saving_end' => ['ntf' => null, 'group' => 'reminders', 'permission' => 'home.personal.saving.view', 'module' => 'home.personal', 'urgent' => false, 'push' => true, 'push_template' => null],
            // Batch 33 (M54.03): the evening before a bazar turn, to who has it; names nobody else.
            'mess.turn' => ['ntf' => null, 'group' => 'reminders', 'permission' => 'home.mess.own.view', 'module' => 'home.mess', 'urgent' => false, 'push' => true, 'push_template' => null],
            // Batch 34 (M55.06): the day of a holding tax or land tax; names no house and no sum.
            'rent.tax' => ['ntf' => null, 'group' => 'reminders', 'permission' => 'home.rent.tax.view', 'module' => 'home.rent', 'urgent' => false, 'push' => true, 'push_template' => null],
            'home.loan_due' => ['ntf' => null, 'group' => 'reminders', 'permission' => 'home.personal.lending.view', 'module' => 'home.personal', 'urgent' => false, 'push' => true, 'push_template' => null],
            // Batch 34 (M55.02): a term that ends, a rent that may rise; no name and no sum.
            'rent.term' => ['ntf' => null, 'group' => 'reminders', 'permission' => 'home.rent.agreement.view', 'module' => 'home.rent', 'urgent' => false, 'push' => true, 'push_template' => null],
            'rent.rise' => ['ntf' => null, 'group' => 'reminders', 'permission' => 'home.rent.agreement.view', 'module' => 'home.rent', 'urgent' => false, 'push' => true, 'push_template' => null],
            // Batch 33 (M54.06): somebody runs the mess from now on; to that person only, without a name or a sum.
            'mess.manager' => ['ntf' => null, 'group' => 'system', 'permission' => 'home.mess.own.view', 'module' => 'home.mess', 'urgent' => false, 'push' => true, 'push_template' => null],
            // Batch 33 (M53.03, M53.05): a family; without a sum, a heading or a name.
            'family.year' => ['ntf' => null, 'group' => 'reminders', 'permission' => 'home.family.year.view', 'module' => 'home.family', 'urgent' => false, 'push' => true, 'push_template' => null],
            'family.summary' => ['ntf' => null, 'group' => 'reminders', 'permission' => 'home.family.summary.view', 'module' => 'home.family', 'urgent' => false, 'push' => true, 'push_template' => null],
            // Batch 34 (M55.03): time to make the bills of a month, and some rent is late; no name and no sum.
            'rent.bill_time' => ['ntf' => null, 'group' => 'reminders', 'permission' => 'home.rent.bill.record', 'module' => 'home.rent', 'urgent' => false, 'push' => true, 'push_template' => null],
            'rent.late' => ['ntf' => null, 'group' => 'reminders', 'permission' => 'home.rent.bill.view', 'module' => 'home.rent', 'urgent' => false, 'push' => true, 'push_template' => null],
            'factory.late' => ['ntf' => null, 'group' => 'reminders', 'permission' => 'commerce.factory.order.view', 'module' => 'commerce.factory', 'urgent' => false, 'push' => true, 'push_template' => null], // batch 41 (M70.02)
            'factory.buyer_due' => ['ntf' => null, 'group' => 'reminders', 'permission' => 'commerce.factory.buyer.view', 'module' => 'commerce.factory', 'urgent' => false, 'push' => true, 'push_template' => null], // batch 42 (M70.05): how many deliveries to buyers are due today or late; no name
            'bakery.shelf' => ['ntf' => null, 'group' => 'reminders', 'permission' => 'commerce.bakery.batch.view', 'module' => 'commerce.bakery', 'urgent' => false, 'push' => true, 'push_template' => null], // batch 40 (M67.02)
            'budget.over' => ['ntf' => null, 'group' => 'reminders', 'permission' => 'core.report.budget.view', 'module' => 'core.report', 'urgent' => false, 'push' => true, 'push_template' => null],
            // Batch 27 (M44.03): instalments of travellers that are due or late, one notice a day.
            // Batch 28 (M44.06): groups that leave soon and how many papers are not in order; no SMS left for the reminders to customers.
            'travel.ahead' => ['ntf' => null, 'group' => 'reminders', 'permission' => 'service.travel.booking.view', 'module' => 'service.travel', 'urgent' => false, 'push' => true, 'push_template' => null],
            'travel.sms_empty' => ['ntf' => null, 'group' => 'system', 'permission' => 'service.travel.reminder.manage', 'module' => 'service.travel', 'urgent' => false, 'push' => true, 'push_template' => null],
            'travel.instalment_due' => ['ntf' => null, 'group' => 'reminders', 'permission' => 'service.travel.booking.view', 'module' => 'service.travel', 'urgent' => false, 'push' => true, 'push_template' => null],
            // Batch 28 (M45.05): a bank guarantee that ends soon; once a month how many retentions and securities are late.
            'con.guarantee_end' => ['ntf' => null, 'group' => 'reminders', 'permission' => 'service.contractor.bill.view', 'module' => 'service.contractor', 'urgent' => false, 'push' => true, 'push_template' => null],
            'con.retention_due' => ['ntf' => null, 'group' => 'reminders', 'permission' => 'service.contractor.bill.view', 'module' => 'service.contractor', 'urgent' => false, 'push' => true, 'push_template' => null],
            // Batch 29 (M47.05): a domain or hosting of a client ends soon; no client and no price in it.
            'freelance.renewal' => ['ntf' => null, 'group' => 'reminders', 'permission' => 'service.freelance.renewal.view', 'module' => 'service.freelance', 'urgent' => false, 'push' => true, 'push_template' => null],
            // Batch 29 (M47.02): an invoice of a freelancer that was due the day before; no client and no sum in it.
            'freelance.invoice_late' => ['ntf' => null, 'group' => 'reminders', 'permission' => 'service.freelance.invoice.view', 'module' => 'service.freelance', 'urgent' => false, 'push' => true, 'push_template' => null],
            // Batch 25 (M28.02): work of the crop calendar and dangers of the weather, one notice an evening; the SMS of the business are used up.
            'crop.alert' => ['ntf' => null, 'group' => 'reminders', 'permission' => 'agri.weather.forecast.view', 'module' => 'agri.weather', 'urgent' => false, 'push' => true, 'push_template' => null],
            'crop.sms_empty' => ['ntf' => null, 'group' => 'system', 'permission' => 'agri.weather.alert.manage', 'module' => 'agri.weather', 'urgent' => false, 'push' => true, 'push_template' => null],
            // Batch 26 (M42.06): the SMS of a salon are used up, so its reminders stand still.
            'salon.sms_empty' => ['ntf' => null, 'group' => 'system', 'permission' => 'service.salon.reminder.manage', 'module' => 'service.salon', 'urgent' => false, 'push' => true, 'push_template' => null],
            // Batch 25 (M28.01): the weather service refuses, does not answer or has had its calls of the day; for the admins who may change it.
            'weather.trouble' => ['ntf' => null, 'group' => 'system', 'permission' => null, 'module' => 'core.notification', 'urgent' => false, 'push' => true, 'push_template' => null, 'allow_non_member' => true],
            // Batch 25 (M40.02): fuel of vehicles that is worth comparing once more; one a day at most.
            // Batch 26 (M40.03): a running bus has no sheet for yesterday.
            'bus.sheet_missing' => ['ntf' => null, 'group' => 'reminders', 'permission' => 'transport.city_bus.sheet.create', 'module' => 'transport.city_bus', 'urgent' => false, 'push' => true, 'push_template' => null],
            'fuel.unusual' => ['ntf' => null, 'group' => 'reminders', 'permission' => 'transport.fleet.fuel.view', 'module' => 'transport.fleet', 'urgent' => false, 'push' => true, 'push_template' => null],
            // Batch 26 (M40.04): customers of the charging garage who pay by the month have no bill yet; once a month.
            'charging.unbilled' => ['ntf' => null, 'group' => 'reminders', 'permission' => 'transport.charging.log.create', 'module' => 'transport.charging', 'urgent' => false, 'push' => true, 'push_template' => null],
            // Batch 24 (M36.06): new things in the books to look at again; one a day at most, each person only what the person may see.
            // Batch 25 (M27.04): an expert wrote about a question of the farm; for the experts: a new question, a reply, one that waits too long.
            'farm_case.answer' => ['ntf' => null, 'group' => 'system', 'permission' => 'agri.advice.case.view', 'module' => 'agri.advice', 'urgent' => false, 'push' => true, 'push_template' => null],
            'farm_case.for_expert' => ['ntf' => null, 'group' => 'system', 'permission' => null, 'module' => 'core.notification', 'urgent' => false, 'push' => true, 'push_template' => null, 'allow_non_member' => true],
            'book.warning' => ['ntf' => null, 'group' => 'reminders', 'permission' => 'core.report.warning.view', 'module' => 'core.report', 'urgent' => false, 'push' => true, 'push_template' => null],
            // Batch 24 (M38.06): a driver and the own account; a driver says that a day does not match.
            'driver.account' => ['ntf' => null, 'group' => 'system', 'permission' => null, 'module' => 'core.notification', 'urgent' => false, 'push' => true, 'push_template' => null, 'allow_non_member' => true],
            'driver.note' => ['ntf' => null, 'group' => 'system', 'permission' => 'transport.collection.driver_view.manage', 'module' => 'transport.collection', 'urgent' => false, 'push' => true, 'push_template' => null],
            // Batch 25 (M29.02): prices a person follows; for that person only, once a day.
            'market.price' => ['ntf' => null, 'group' => 'reminders', 'permission' => 'agri.market.price.view', 'module' => 'agri.market', 'urgent' => false, 'push' => true, 'push_template' => null],
            'qr.message' => ['ntf' => null, 'group' => 'system', 'permission' => 'core.qr.message.view', 'module' => 'core.qr', 'urgent' => false, 'push' => true, 'push_template' => null],
            // A provider's page was sent, for the admins who decide (M81.02).
            'service.for_support' => ['ntf' => null, 'group' => 'system', 'permission' => null, 'module' => 'core.notification', 'urgent' => false, 'push' => true, 'push_template' => null, 'allow_non_member' => true],
            // Batch 22 (M80.13): the check of who somebody is, for the person and for the admins; (M80.12) packages of ads for a business.
            'identity.for_person' => ['ntf' => null, 'group' => 'system', 'permission' => null, 'module' => 'core.notification', 'urgent' => false, 'push' => true, 'push_template' => null, 'allow_non_member' => true],
            // Batch 25 (M27.03): an entry waits for a check, came back, must be checked again, or a farmer says something is wrong.
            'farm_knowledge.for_admin' => ['ntf' => null, 'group' => 'system', 'permission' => null, 'module' => 'core.notification', 'urgent' => false, 'push' => true, 'push_template' => null, 'allow_non_member' => true],
            'identity.for_support' => ['ntf' => null, 'group' => 'system', 'permission' => null, 'module' => 'core.notification', 'urgent' => false, 'push' => true, 'push_template' => null, 'allow_non_member' => true],
            'ad_package.for_business' => ['ntf' => null, 'group' => 'system', 'permission' => 'commerce.ads.package.view', 'module' => 'core.notification', 'urgent' => false, 'push' => true, 'push_template' => null],
            // Batch 17 (M15.14): the days and the fee of a vehicle in the shop; who comes to see it, for the seller and the buyer.
            'big_listing.days' => ['ntf' => null, 'group' => 'system', 'permission' => 'commerce.seller.listing.view', 'module' => 'commerce.seller', 'urgent' => false, 'push' => true, 'push_template' => null],
            // Batch 18 (M21.03): a product in front was approved, refused, stopped, ended or may not be shown.
            'featured.for_seller' => ['ntf' => null, 'group' => 'system', 'permission' => 'commerce.seller.featured.view', 'module' => 'commerce.seller', 'urgent' => false, 'push' => true, 'push_template' => null],
            // Batch 18 (M22.05): HisabDali to everybody in a place; an important one cannot be switched off and comes at once, news only in the app.
            'area.important' => ['ntf' => null, 'group' => 'security', 'permission' => null, 'module' => 'core.notification', 'urgent' => true, 'push' => true, 'push_template' => null, 'allow_non_member' => true],
            'area.news' => ['ntf' => null, 'group' => 'system', 'permission' => null, 'module' => 'core.notification', 'urgent' => false, 'push' => false, 'push_template' => null, 'allow_non_member' => true],
            'area.for_admin' => ['ntf' => null, 'group' => 'system', 'permission' => null, 'module' => 'core.notification', 'urgent' => false, 'push' => true, 'push_template' => null, 'allow_non_member' => true],
            // Batch 18 (M26.05): the security review before launch wants a signature, soon ends, or found something grave.
            'launch.for_admin' => ['ntf' => null, 'group' => 'system', 'permission' => null, 'module' => 'core.notification', 'urgent' => true, 'push' => true, 'push_template' => null, 'allow_non_member' => true],
            'viewing.for_seller' => ['ntf' => null, 'group' => 'system', 'permission' => 'commerce.seller.order.view', 'module' => 'commerce.seller', 'urgent' => false, 'push' => true, 'push_template' => null],
            'viewing.for_buyer' => ['ntf' => null, 'group' => 'system', 'permission' => null, 'module' => 'core.notification', 'urgent' => false, 'push' => true, 'push_template' => null, 'allow_non_member' => true],
            'complaint.for_support' => ['ntf' => null, 'group' => 'system', 'permission' => null, 'module' => 'core.notification', 'urgent' => false, 'push' => true, 'push_template' => null, 'allow_non_member' => true],
            // Batch 17 (M20.04): a message of the other side (one until they look), a talk reported to HisabDali.
            'chat.for_seller' => ['ntf' => null, 'group' => 'system', 'permission' => 'commerce.seller.chat.view', 'module' => 'commerce.seller', 'urgent' => false, 'push' => true, 'push_template' => null],
            'chat.for_buyer' => ['ntf' => null, 'group' => 'system', 'permission' => null, 'module' => 'core.notification', 'urgent' => false, 'push' => true, 'push_template' => null, 'allow_non_member' => true],
            'chat.for_support' => ['ntf' => null, 'group' => 'system', 'permission' => null, 'module' => 'core.notification', 'urgent' => false, 'push' => true, 'push_template' => null, 'allow_non_member' => true],
            // Batch 17 (M16.05): price offers and bulk requests, whose turn it is.
            'offer.for_seller' => ['ntf' => null, 'group' => 'system', 'permission' => 'commerce.seller.offer.view', 'module' => 'commerce.seller', 'urgent' => false, 'push' => true, 'push_template' => null],
            'offer.for_buyer' => ['ntf' => null, 'group' => 'system', 'permission' => null, 'module' => 'core.notification', 'urgent' => false, 'push' => true, 'push_template' => null, 'allow_non_member' => true],
            // Batch 16 (M20.02): disputes; the seller, the buyer, the admins who may decide.
            'dispute.for_seller' => ['ntf' => null, 'group' => 'system', 'permission' => 'commerce.seller.order.view', 'module' => 'commerce.seller', 'urgent' => true, 'push' => true, 'push_template' => null],
            'dispute.for_buyer' => ['ntf' => null, 'group' => 'system', 'permission' => null, 'module' => 'core.notification', 'urgent' => false, 'push' => true, 'push_template' => null, 'allow_non_member' => true],
            'dispute.for_support' => ['ntf' => null, 'group' => 'system', 'permission' => null, 'module' => 'core.notification', 'urgent' => false, 'push' => true, 'push_template' => null, 'allow_non_member' => true],
            // Batch 17 (M20.03): reviews; the seller, the buyer, the admins who decide, and the reminder in the app only. (M16.04): saved products.
            'review.for_seller' => ['ntf' => null, 'group' => 'system', 'permission' => 'commerce.seller.order.view', 'module' => 'commerce.seller', 'urgent' => false, 'push' => true, 'push_template' => null],
            'review.for_buyer' => ['ntf' => null, 'group' => 'system', 'permission' => null, 'module' => 'core.notification', 'urgent' => false, 'push' => true, 'push_template' => null, 'allow_non_member' => true],
            'review.for_support' => ['ntf' => null, 'group' => 'system', 'permission' => null, 'module' => 'core.notification', 'urgent' => false, 'push' => true, 'push_template' => null, 'allow_non_member' => true],
            'review.remind' => ['ntf' => null, 'group' => 'system', 'permission' => null, 'module' => 'core.notification', 'urgent' => false, 'push' => false, 'push_template' => null, 'allow_non_member' => true],
            // Batch 19 (M79.07): a payslip is ready; the employee with a login.
            'payroll.slip' => ['ntf' => null, 'group' => 'team', 'permission' => null, 'module' => 'hr', 'urgent' => false, 'push' => true, 'push_template' => null],
            // Batch 19 (M79.03, M79.06, M79.09): leave, advances and pay of employees; who decides, and the employee with a login.
            'leave.for_office' => ['ntf' => null, 'group' => 'team', 'permission' => 'hr.leave.manage', 'module' => 'hr', 'urgent' => false, 'push' => true, 'push_template' => null],
            'leave.for_employee' => ['ntf' => null, 'group' => 'team', 'permission' => null, 'module' => 'hr', 'urgent' => false, 'push' => true, 'push_template' => null],
            'staff_money.for_office' => ['ntf' => null, 'group' => 'team', 'permission' => 'hr.salary.pay', 'module' => 'hr', 'urgent' => false, 'push' => true, 'push_template' => null],
            // Batch 26 (M79.11): the last day to pay a final settlement comes near or is over; never whose or how much.
            'staff_leaving.pay_due' => ['ntf' => null, 'group' => 'reminders', 'permission' => 'hr.leaving.view', 'module' => 'hr', 'urgent' => false, 'push' => true, 'push_template' => null],
            // Batch 26 (M79.10): the last day to deposit tax kept from salaries comes near or is over; never how much.
            'staff_fund.tax_due' => ['ntf' => null, 'group' => 'reminders', 'permission' => 'hr.fund.pay', 'module' => 'hr', 'urgent' => false, 'push' => true, 'push_template' => null],
            'staff_money.for_employee' => ['ntf' => null, 'group' => 'team', 'permission' => null, 'module' => 'hr', 'urgent' => false, 'push' => true, 'push_template' => null],
            // Batch 24 (M80.15): new ads for a search somebody keeps.
            'ad.search' => ['ntf' => null, 'group' => 'system', 'permission' => null, 'module' => 'core.notification', 'urgent' => false, 'push' => true, 'push_template' => null, 'allow_non_member' => true],
            'wishlist.news' => ['ntf' => null, 'group' => 'system', 'permission' => null, 'module' => 'core.notification', 'urgent' => false, 'push' => false, 'push_template' => null, 'allow_non_member' => true],
            // Batch 17 (M19.04): news of parcels at couriers, for the seller.
            'parcel.for_seller' => ['ntf' => null, 'group' => 'system', 'permission' => 'commerce.seller.order.view', 'module' => 'commerce.seller', 'urgent' => false, 'push' => true, 'push_template' => null],
            // Batch 17 (M19.05 to M19.07): delivery agents; the agent, the seller, the admins who decide about agents.
            'agent.for_agent' => ['ntf' => null, 'group' => 'system', 'permission' => null, 'module' => 'core.notification', 'urgent' => true, 'push' => true, 'push_template' => null, 'allow_non_member' => true],
            'agent.for_seller' => ['ntf' => null, 'group' => 'system', 'permission' => 'commerce.seller.order.view', 'module' => 'commerce.seller', 'urgent' => false, 'push' => true, 'push_template' => null],
            'agent.for_support' => ['ntf' => null, 'group' => 'system', 'permission' => null, 'module' => 'core.notification', 'urgent' => false, 'push' => true, 'push_template' => null, 'allow_non_member' => true],
            // Batch 18 (M35.02): HisabDali stopped a QR code, or allows it again.
            'qr_code.for_owner' => ['ntf' => null, 'group' => 'system', 'permission' => 'core.qr.code.view', 'module' => 'core.qr', 'urgent' => false, 'push' => true, 'push_template' => null],
            // Batch 15 (M18.03, M18.04): a payment a person must look at; money paid online that was sent to the seller.
            'payment.for_finance' => ['ntf' => null, 'group' => 'system', 'permission' => null, 'module' => 'core.notification', 'urgent' => true, 'push' => true, 'push_template' => null, 'allow_non_member' => true],
            'order.money_sent' => ['ntf' => null, 'group' => 'system', 'permission' => 'commerce.seller.dues.view', 'module' => 'commerce.seller', 'urgent' => false, 'push' => true, 'push_template' => null],
            'order.change_answered' => ['ntf' => null, 'group' => 'system', 'permission' => 'commerce.seller.order.view', 'module' => 'commerce.seller', 'urgent' => false, 'push' => true, 'push_template' => null],
            'order.for_buyer' => ['ntf' => null, 'group' => 'system', 'permission' => null, 'module' => 'core.notification', 'urgent' => false, 'push' => true, 'push_template' => null, 'allow_non_member' => true],
            // M32.03 fee invoices, M32.01 plan prices (batch 10): the owner.
            'billing.invoice_issued' => ['ntf' => null, 'group' => 'system', 'permission' => null, 'module' => 'core.billing', 'urgent' => false, 'push' => true, 'push_template' => null],
            'billing.invoice_paid' => ['ntf' => null, 'group' => 'system', 'permission' => null, 'module' => 'core.billing', 'urgent' => false, 'push' => true, 'push_template' => null],
            'billing.payment_rejected' => ['ntf' => null, 'group' => 'system', 'permission' => null, 'module' => 'core.billing', 'urgent' => false, 'push' => true, 'push_template' => null],
            'billing.price_changed' => ['ntf' => null, 'group' => 'system', 'permission' => null, 'module' => 'core.billing', 'urgent' => false, 'push' => true, 'push_template' => null],
            // Batch 11: the extra time, the limit, and a free plan after the trial (M32.06, M32.12).
            'billing.trial_free' => ['ntf' => null, 'group' => 'system', 'permission' => null, 'module' => 'core.billing', 'urgent' => false, 'push' => false, 'push_template' => null],
            'billing.grace' => ['ntf' => null, 'group' => 'system', 'permission' => null, 'module' => 'core.billing', 'urgent' => false, 'push' => true, 'push_template' => null],
            'billing.limited' => ['ntf' => null, 'group' => 'system', 'permission' => null, 'module' => 'core.billing', 'urgent' => false, 'push' => true, 'push_template' => null],
            // Batch 11: paper expiry (M34.02), online stock (M09.05), AI credit (M32.07).
            'document.expiring' => ['ntf' => null, 'group' => 'reminders', 'permission' => null, 'module' => 'core.notification', 'urgent' => false, 'push' => true, 'push_template' => null],
            'document.expired' => ['ntf' => null, 'group' => 'reminders', 'permission' => null, 'module' => 'core.notification', 'urgent' => false, 'push' => true, 'push_template' => null],
            // M09.05 (batch 11): the online quantity shrank because the store fell; goods kept for an order are short.
            'online_stock.cut' => ['ntf' => null, 'group' => 'stock', 'permission' => 'core.inventory.online.update', 'module' => 'core.inventory', 'urgent' => false, 'push' => true, 'push_template' => 'stock.news_push'],
            'online_stock.reserved_short' => ['ntf' => null, 'group' => 'stock', 'permission' => 'core.inventory.online.update', 'module' => 'core.inventory', 'urgent' => false, 'push' => true, 'push_template' => 'stock.news_push'],
            'ai.credit_low' => ['ntf' => null, 'group' => 'system', 'permission' => null, 'module' => 'core.notification', 'urgent' => false, 'push' => true, 'push_template' => null],
            'ai.credit_added' => ['ntf' => null, 'group' => 'system', 'permission' => null, 'module' => 'core.notification', 'urgent' => false, 'push' => true, 'push_template' => null],
            'ai.credit_payment_problem' => ['ntf' => null, 'group' => 'system', 'permission' => null, 'module' => 'core.notification', 'urgent' => false, 'push' => true, 'push_template' => null],
            'recurring_bills.due_soon' => [
                'ntf' => 'NTF-18',
                'group' => 'reminders',
                'permission' => 'core.ledger.bill.view',
                'module' => 'core.ledger',
                'urgent' => false,
                'push' => true,
                'push_template' => 'reminder.payment_push',
            ],
            'party.dues_not_sent' => [
                'ntf' => null,
                'group' => 'reminders',
                'permission' => 'core.party.reminder.create',
                'module' => 'core.party',
                'urgent' => false,
                'push' => true,
                'push_template' => null,
            ],
            'petty_cash.low' => [
                'ntf' => null,
                'group' => 'system',
                'permission' => 'core.ledger.petty.view',
                'module' => 'core.ledger',
                'urgent' => false,
                'push' => true,
                'push_template' => null,
            ],
            'sms.balance_low' => [
                'ntf' => null,
                'group' => 'system',
                'permission' => 'core.billing.sms.create',
                'module' => 'core.notification',
                'urgent' => false,
                'push' => true,
                'push_template' => null,
            ],
            'sms.balance_empty' => [
                'ntf' => null,
                'group' => 'system',
                'permission' => 'core.billing.sms.create',
                'module' => 'core.notification',
                'urgent' => false,
                'push' => true,
                'push_template' => null,
            ],
            'billing.trial_ending' => [
                'ntf' => null,
                'group' => 'system',
                'permission' => null,
                'module' => 'core.billing',
                'urgent' => false,
                'push' => true,
                'push_template' => 'billing.trial_ending',
            ],
            'billing.payment_received' => [
                'ntf' => null,
                'group' => 'system',
                'permission' => null,
                'module' => 'core.billing',
                'urgent' => false,
                'push' => true,
                'push_template' => null,
            ],
            'feedback.replied' => [
                'ntf' => 'NTF-28',
                'group' => 'system',
                'permission' => null,
                'module' => 'core.notification',
                'urgent' => false,
                'push' => true,
                'push_template' => null,
                'allow_non_member' => true,
            ],
            'sync.conflict_waiting' => [
                'ntf' => 'NTF-16',
                'group' => 'system',
                'permission' => null,
                'module' => 'core.business',
                'urgent' => false,
                'push' => true,
                'push_template' => null,
            ],
            'party.link_request' => [
                'ntf' => 'NTF-23',
                'group' => 'team',
                'permission' => null,
                'module' => 'core.party',
                'urgent' => false,
                'push' => true,
                'push_template' => null,
                'allow_non_member' => true,
            ],
            'party.link_number' => ['ntf' => null, 'group' => 'team', 'permission' => 'core.party.party.link', 'module' => 'core.party', 'urgent' => false, 'push' => true, 'push_template' => null],
            'party.link_accepted' => [
                'ntf' => 'NTF-23',
                'group' => 'team',
                'permission' => 'core.party.party.link',
                'module' => 'core.party',
                'urgent' => false,
                'push' => true,
                'push_template' => null,
            ],
            'ai.limit_warning' => [
                'ntf' => 'NTF-36',
                'group' => 'system',
                'permission' => 'ai.assistant.usage.view_members',
                'module' => 'ai.assistant',
                'urgent' => false,
                'push' => true,
                'push_template' => null,
            ],
            'privacy.export_ready' => [
                'ntf' => 'NTF-32',
                'group' => 'system',
                'permission' => null,
                'module' => 'core.notification',
                'urgent' => false,
                'push' => true,
                'push_template' => null,
                'allow_non_member' => true,
            ],
            'test' => [
                'ntf' => 'TEST',
                'group' => 'system',
                'permission' => null,
                'module' => 'core.notification',
                'urgent' => false,
                'push' => true,
                'push_template' => null,
                'allow_non_member' => true,
            ],
        ],
    ],

    'system_health' => [
        'backup_command' => null,
        'backup_connection' => 'pgsql',
        'backup_dir' => env('HISAB_BACKUP_DIR') ?: 'backups',
        'backup_timeout_seconds' => 3600,
        'backup_location_label' => 'এই সার্ভার',
        // Batch 49 (M26.02): this server's own nightly backup; what each line means stands in SystemHealth\Support\HealthSettings.
        'backup' => [
            'on' => env('HISAB_BACKUP'),
            'time' => '01:10',
            'files' => true,
            'files_full_days' => 7,
            'files_keep_days' => 35,
            'skip_paths' => ['private/exports', 'private/tmp', 'private/livewire-tmp'],
            'skip_rows_of' => ['cache', 'cache_locks', 'sessions'],
            'keep' => ['daily' => 35, 'weekly' => 0, 'monthly' => 6],
            'free_mb' => 1024,
            'lock_hours' => 6,
            'key' => env('HISAB_BACKUP_KEY'),
            'old_keys' => env('HISAB_BACKUP_OLD_KEYS'),
            'far_disk' => env('HISAB_BACKUP_DISK'),
            'far_dir' => 'hisabdali-backup',
            'pg_dump' => env('HISAB_PG_DUMP'),
            'pg_restore' => env('HISAB_PG_RESTORE'),
            'tar' => env('HISAB_TAR'),
            'restore_test' => env('HISAB_RESTORE_TEST'),
            'restore_time' => '04:00',
            'sample_files' => 50,
            'sample_businesses' => 20,
            'audit_days' => 7,
        ],
        'infra' => [
            'base_schedule' => '0 2 * * *',
            'wal_archive_timeout_s' => 300,
            'pitr_days' => 14,
            'daily_keep_days' => 35,
            'monthly_keep_months' => 6,
            'immutable_days' => 14,
            'storage_copy' => 'replication',
        ],
        'rpo_minutes' => 15,
        'rto_minutes' => 240,
        'per_page' => 25,
        'notes_max' => 2000,
        'check_note_max' => 500,
        'reason_min' => 10,
        'reason_max' => 500,
        'health_token_header' => 'X-Health-Token',
        'evaluator_stale_seconds' => 180,
        'ready_disk_max_pct' => 98,
        'disks' => [
            'app' => null,
        ],
        'metrics_keep_minutes' => 70,
        'latency_excluded_routes' => ['*.export', '*.export.*', '*.upload', '*.upload.*', 'sync.*', 'api.sync.*', '*.ai.*', 'health.*'],
        'latency_buckets_ms' => [50, 100, 200, 300, 500, 750, 1000, 1500, 2000, 3000, 5000, 8000, 15000, 30000],
        'slow_request_ms' => 3000,
        'request_log' => true,
        'log_channel' => 'monitor',
        'alert_channel' => 'alerts',
        'count_tables' => [
            'users',
            'businesses',
            'memberships',
            'parties',
            'items',
            'accounts',
            'ledger_entries',
            'ledger_lines',
            'vouchers',
            'voucher_lines',
            'stock_entries',
            'audit_logs',
        ],
        'alerts_keep_days' => 365,
        'uptime_target_pct' => 99.5,
        'maintenance_windows' => [],
        'alerts_per_page' => 25,
        'health_token' => env('HISAB_HEALTH_TOKEN'),
        'thresholds' => [],
        'oncall_admin_ids' => [],
    ],

    'data_exports' => [
        'personal_per_day' => 3,
        'business_per_day' => 3,
        'max_downloads' => 5,
        'link_minutes' => 10,
        'file_days' => 7,
        'job_time_limit_minutes' => 120,
        'requeue_after_minutes' => 10,
        'queue' => 'exports',
        'part_max_mb' => 1024,
        'sheet_max_rows' => 1000000,
        'xlsx_max_total_rows' => 3000000,
        'batch_rows' => 5000,
        'bytes_per_line' => 1024,
        'disk' => 'local',
        'folder' => 'exports',
        'notifications_days' => 365,
        'ai_days' => 90,
        'otp_purpose' => 'data_export',
        'failure_alert_per_hour' => 3,
        'list_last' => 5,
        'per_page' => 25,
        'admin_reason' => [10, 250],
        'party_accounts' => ['1100', '1110', '1120', '2010', '2020', '2100', '2110', '2120'],
        'summary_accounts' => ['1100', '1110', '1120', '1200', '1210', '1220', '2010', '2020', '2100', '2110', '2120'],
        'extra_tables' => [
            'loans' => 'core.ledger',
            'cash_counts' => 'core.ledger',
            'stock_entries' => 'core.inventory',
            'stock_entry_lines' => 'core.inventory',
            'labour_workers' => 'agri.labor',
            'labour_attendances' => 'agri.labor',
            'labour_wage_payments' => 'agri.labor',
            'machinery_uses' => 'agri.labor',
            'harvests' => 'agri.harvest',
            'meters' => 'core.party',
            'meter_readings' => 'core.party',
            'recurring_bills' => 'core.ledger',
        ],
        'reveal' => [
            'personal' => ['users.mobile', 'zakat_sheets.data', 'zakat_payments.data'],
            'business' => ['parties.mobile', 'accounts.account_ref', 'zakat_sheets.data', 'zakat_payments.data', 'my_days.data', 'home_savings.data', 'home_tax_sheets.data', 'family_year_plans.data', 'family_remits.data', 'family_month_words.data', 'mess_managers.data', 'rent_houses.data', 'rent_units.data', 'rent_tenancies.data', 'rent_repairs.data', 'rent_taxes.data', 'rent_tax_parts.data', 'my_tasks.data', 'rent_bills.data', 'rent_charges.data', 'rent_agreements.data', 'rent_agreement_rents.data', 'edu_students.name'],
        ],
        'never_columns' => [
            'password',
            'remember_token',
            'push_token',
            'session_hash',
            'secret',
            'recovery_codes',
            'token',
            'code_hash',
            'otp_hash',
            'device_uuid',
        ],
    ],

    'breach' => [
        'report_deadline_hours' => env('HISAB_BREACH_REPORT_HOURS'),
        'reminder_percents' => [50, 75, 90],
        'notice_batch_per_minute' => 1000,
        'notice_retries' => 3,
        // SMS a day for breach notices; minutes before an SMS that failed is tried again; seconds one round may send; SMS sent while the admin waits for the page.
        'sms_daily_cap' => 5000,
        'sms_retry_minutes' => [5, 30, 120],
        'sms_round_seconds' => 50,
        'sms_at_press' => 5,
        'csv_max_rows' => 100000,
        'query_window_max_days' => 366,
        'log_hold_before_hours' => 24,
        'log_hold_unknown_days' => 7,
        'log_hold_after_close_days' => 30,
        'keep_years' => 6,
        'targets' => [
            'triage_hours' => 4,
            'contain_hours' => 8,
            'decision_hours' => 48,
        ],
        'per_page' => 25,
        'disk' => 'local',
        'folder' => 'breaches',
        'party_names_max' => 20,
    ],

    'ai' => [
        'enabled' => true,
        'features' => [
            'entry_draft' => true,
            'photo_draft' => true,   // M36.03
            'dues_reminder' => true, // M36.05
            'question' => true,      // M36.04
            'ad_writer' => false,    // M80.17 (batch 48): an ad written from its pictures; off for the same reasons
            'ad_reply' => false,     // M80.17: an answer in a talk about an ad
            'crop_photo' => false,   // M27.01 (batch 25): off until the admin switches it on; pictures cost money and need HISAB_AI_PICTURES
        ],
        'default_monthly_requests' => 300,
        'max_requests_per_user_day' => 50,
        'max_requests_per_user_minute' => 6,
        'warn_percent' => 80,
        'platform_monthly_budget_usd' => null,
        'budget_warn_percent' => 80,
        'price_input_per_million_usd' => null,
        'price_output_per_million_usd' => null,
        'usd_to_bdt' => null,
        'provider' => env('HISAB_AI_PROVIDER', 'fake'),
        'approved_providers' => ['fake', 'http'],
        'http' => [
            'url' => env('HISAB_AI_URL'),
            'key' => env('HISAB_AI_KEY'),
            'model' => env('HISAB_AI_MODEL'),
            // M36.03: photos leave the server only when this is true (gate G2: a photo cannot be masked).
            'pictures' => env('HISAB_AI_PICTURES', false),
            // Another model for photos; empty = the same one.
            'picture_model' => env('HISAB_AI_PICTURE_MODEL'),
        ],
        // One call with pictures (M36.03): how many, size of each after shrinking, kinds, and its own longer wait.
        'pictures' => ['max' => 3, 'max_kb' => 2048, 'mimes' => ['image/jpeg'], 'timeout_seconds' => 25],
        'module_key' => 'ai.assistant',
        'require_consent' => true,
        'budget_required_in_production' => true,
        'max_input_chars' => 500,
        'llm_timeout_seconds' => 6,
        'circuit' => [
            'failures' => 5,
            'window_seconds' => 120,
            'open_seconds' => 300,
        ],
        'replay_hours' => 24,
        'log_text' => true,
        'log_days' => 90,
        'mask' => [
            'account_words' => [
                'অ্যাকাউন্ট',
                'একাউন্ট',
                'হিসাব নম্বর',
                'হিসাব নং',
                'ব্যাংক',
                'a/c',
                'account',
            ],
            'name_honorifics' => [
                'মিয়া',
                'মিঞা',
                'ভাই',
                'ভাইয়া',
                'সাহেব',
                'সাব',
                'আপা',
                'বুবু',
                'চাচা',
                'মামা',
                'কাকা',
                'দাদা',
                'দা',
                'ভাবী',
                'ভাবি',
                'বাবু',
            ],
            'name_stopwords' => [
                'মোঃ',
                'মোছাঃ',
                'শেখ',
                'মিয়া',
                'উদ্দিন',
                'আলী',
                'বেগম',
                'খাতুন',
            ],
            'max_candidates' => 5,
            'max_names' => 5000,
        ],
        'prompt' => [
            'key_max' => 40,
            'body_min' => 20,
            'body_max' => 20000,
            'notes_max' => 500,
            'reason' => [10, 250],
        ],
        'prompt_keys' => ['entry_draft', 'photo_draft', 'dues_reminder', 'question', 'crop_photo', 'ad_writer', 'ad_reply'],
        'override' => [
            'max' => 100000,
            'months_ahead' => 12,
            'reason' => [10, 250],
        ],
        'settings_reason' => [10, 250],
        'ranges' => [
            'default_monthly_requests' => [0, 100000],
            'max_requests_per_user_day' => [1, 1000],
            'max_requests_per_user_minute' => [1, 60],
            'warn_percent' => [50, 99],
            'budget_warn_percent' => [50, 99],
            'platform_monthly_budget_usd' => [0, 1000000],
            'price_per_million_usd' => [0, 1000],
            'usd_to_bdt' => [1, 1000],
        ],
        'low_percent' => 10,
        'usage_months' => 24,
        'per_page' => 25,
        'timezone' => 'Asia/Dhaka',
    ],

    // Questions about the books (M36.04, batch 16); read by App\Modules\AiQuestions\Support\AiQuestionSettings.
    'ai_questions' => [
        // Days a question stays in the asker's own list; the daily job deletes older ones.
        'history_days' => 90,
        'per_page' => 15,
        // Letters of a question and of what was not right.
        'max_chars' => 300,
        'note_max' => 300,
        // Rows of an answer's table, and names to pick from when several fit.
        'rows' => 5,
        'choices' => 8,
        // "Due soon" looks so many days ahead.
        'soon_days' => 7,
        // The time an answer is about when the question names none.
        'default_period' => 'this_month',
        // Example questions shown.
        'examples' => 6,
        'send_per_minute' => 20,
    ],

    'ai_drafts' => [
        'draft_types' => ['sale', 'purchase', 'expense', 'collection', 'income', 'supplier_payment'],
        'max_input_chars' => 500,
        'draft_ttl_hours' => 24,
        'history_days' => 30,
        'max_lines' => [
            'sale' => 10,
            'purchase' => 10,
            'expense' => 5,
            'income' => 5,
            'payments' => 3,
        ],
        'max_candidates' => 3,
        'match_auto' => 0.6,
        'match_margin' => 0.15,
        'match_candidate' => 0.45,
        'name_honorifics' => [
            'ভাই',
            'ভাইয়া',
            'সাহেব',
            'সাব',
            'মিয়া',
            'মিঞা',
            'চাচা',
            'কাকা',
            'মামা',
            'দা',
            'দাদা',
            'বাবু',
            'আপা',
            'ভাবি',
            'বু',
        ],
        'case_endings' => ['দের', 'য়ের', 'এর', 'ের', 'কে', 'রে', 'র', 'ে'],
        'unit_words' => [
            'মণ' => 'maund',
            'মন' => 'maund',
            'maund' => 'maund',
            'কেজি' => 'kg',
            'কিলো' => 'kg',
            'kg' => 'kg',
            'বস্তা' => 'bag',
            'bag' => 'bag',
            'লিটার' => 'litre',
            'litre' => 'litre',
            'liter' => 'litre',
            'পিস' => 'piece',
            'টা' => 'piece',
            'টি' => 'piece',
            'piece' => 'piece',
            'হালি' => 'hali',
            'টন' => 'ton',
            'গ্রাম' => 'gram',
            'ডজন' => 'dozen',
        ],
        'account_words' => [
            'cash' => [
                'নগদ টাকা',
                'নগদ টাকায়',
                'ক্যাশ',
                'হাতে হাতে',
                'হাতে',
                'cash',
            ],
            'bkash' => ['বিকাশে', 'বিকাশ', 'bkash'],
            'nagad_wallet' => ['নগদ ওয়ালেট', 'নগদ নম্বরে', 'নগদ অ্যাপে', 'nagad'],
            'nagad_word' => ['নগদে', 'নগদ'],
            'bank' => ['ব্যাংকে', 'ব্যাংক', 'চেকে', 'bank'],
        ],
        'account_codes' => [
            'cash' => '1010',
            'bkash' => '1030',
            'nagad_wallet' => '1031',
        ],
        'paid_full_words' => [
            'পুরো টাকা',
            'সব টাকা',
            'পুরো দাম',
            'নগদে বেচলাম',
            'নগদে বিক্রি',
            'নগদে কিনলাম',
        ],
        'paid_none_words' => [
            'বাকিতে',
            'বাকি রাখলাম',
            'পরে দেবে',
            'পরে দেব',
            'পরে দিব',
            'পুরোটা বাকি',
        ],
        'large_amount_paisa' => 10000000,
        'max_past_days' => 366,
        'timeout_seconds' => 20,
        'per_page' => 25,
        'log_days' => 90,
        'user_reasons' => [
            'wrong_kind',
            'wrong_amount',
            'wrong_quantity',
            'wrong_party',
            'wrong_item',
            'wrong_date',
            'not_understood',
            'changed_mind',
            'other',
        ],
        'system_reasons' => ['superseded', 'timeout', 'consent_withdrawn', 'module_off'],
        // M36.03 (batch 11): entry draft from a photo of a receipt, memo or challan.
        'photo' => [
            'max_pages' => 3,             // at most ai.pictures.max
            'max_kb' => 8192,             // the upload
            'mimes' => ['jpg', 'jpeg', 'png', 'webp'],
            'upload_max_side' => 6000,
            'keep_side' => 2000,          // kept and sent: a new JPEG without EXIF
            'quality' => 82,
            'disk' => 'local',            // encrypted
            'papers' => [
                'receipt' => ['purchase', 'expense', 'supplier_payment'],
                'memo' => ['sale', 'collection'],
                'challan' => ['purchase'],
                'unsure' => ['purchase', 'expense', 'sale', 'collection', 'supplier_payment', 'income'],
            ],
            'max_lines' => ['sale' => 20, 'purchase' => 20],
            'text_max' => 2000,
            'unit_words' => ['pcs' => 'piece', 'pc' => 'piece', 'ltr' => 'litre', 'lt' => 'litre', 'gm' => 'গ্রাম', 'g' => 'গ্রাম', 'dz' => 'ডজন', 'doz' => 'ডজন', 'mon' => 'maund', 'মণঃ' => 'maund'],
            'notice_version' => '2026-12',
            'timeout_seconds' => 25,
            'unused_keep_days' => 7,      // photos of a draft nobody saved [default to confirm]
            'similar_max' => 3,
            'target_ms' => 20000,         // M36.08 time target for photos
        ],
        'quality' => [
            'window_days' => 7,
            'min_sample' => 30,
            'min_unchanged_rate' => 60.0,
            'max_failure_rate' => 10.0,
            'canary_gap' => 10.0,
            'target_ms' => 5000,
            'max_period_days' => 92,
            'cache_minutes' => 10,
            'weeks_shown' => 8,
        ],
        'review' => [
            'weekly_sample_size' => 50,
            'discarded_share' => 40.0,
            'edited_share' => 40.0,
            'random_share' => 20.0,
            'skip_reason' => [10, 250],
            'note_max' => 500,
            'eval_max' => 1000,
            'max_error_fields' => 20,
            'per_page' => 25,
        ],
    ],

    // Batch 8 (MS1-MS3): profile and roles, device protection, server-built forms, offline sync, input use, other crop use, party links.
    'profile' => [
        'photo_max_kb' => 10240,
        'photo_mimes' => ['image/jpeg', 'image/png', 'image/webp'],
        'disk' => 'local',
        'photo_keep_days' => 30,
        'unused_photo_hours' => 24,
        'address_max' => 250,
        'location_levels' => ['district', 'upazila', 'union', 'village'],
        'businesses_per_page' => 25,
        'summary_max_businesses' => 25,
        'summary_presets' => ['this_month', 'this_season', 'this_fy', 'custom'],
        'summary_default' => 'this_month',
        'summary_key' => 'core.report.summary.view',
        'audit_switch' => false,
    ],

    'device_protection' => [
        'policy' => [
            'pin_required' => true,
            'pin_length' => [4, 6],
            'lock_after_minutes_options' => [1, 5, 15],
            'lock_after_minutes_default' => 5,
            'biometric_allowed' => true,
            'biometric_class' => 'strong',
            'biometric_fail_limit' => 3,
            'pin_wait_after' => 5,
            'pin_wait_seconds' => 60,
            'pin_password_after' => 10,
            'secure_screens' => true,
            'photos_private' => true,
            'max_accounts_per_phone' => 2,
            'wipe_wait_hours' => 72,
            'integrity_blocks' => false,
        ],
        'lost_phone_after_hours' => 24,
        'integrity_verdicts' => ['ok', 'rooted', 'emulator', 'unknown'],
        'reason' => [0, 200],
        'admin_reason' => [10, 200],
        'per_page' => 25,
    ],

    'forms' => [
        'schema_version' => 1,
        'more_after' => 4,
        'chips_max' => 5,
        'draft_days' => 7,
        'cache_seconds' => 600,
        'web_renderer' => 'schema',
        'bundle_max_types' => 200,
        'max_fields' => 100,
    ],

    'sync' => [
        'history_days' => 400,
        'tombstone_days' => 90,
        'pull_limit' => [50, 500],
        'pull_lag_seconds' => 2,
        'push_rate_per_minute' => 30,
        'pull_rate_per_minute' => 60,
        'block_push_when_limited' => false,
        'require_json' => true,
        'default_platform' => 'android',
        'entities' => [],
        'disabled_entities' => [],
        'retry_seconds' => [30, 60, 120, 300, 900],
        'background_minutes' => 15,
        'after_save_seconds' => 10,
        'request_timeout_seconds' => 30,
        'upload_timeout_seconds' => 120,
        'stuck_after' => 5,
        'stuck_retry_hours' => 6,
        'not_sent_warning_hours' => 72,
        'pull_pages_per_run' => 10,
        'batch_max_ops' => 100,
        'batch_max_bytes' => 1048576,
        'op_max_bytes' => 262144,
        'upload_fail_days' => 7,
        'conflict_remind_hours' => 72,
        'duplicate_window_minutes' => 10,
        'auto_merge' => true,
        'receipt_days' => 30,
        'web_key_hours' => 24,
        'web_key_wait_seconds' => 3,
        'closed_keep_days' => 180,
        'final_statuses' => ['reversed', 'cancelled', 'closed', 'completed', 'abandoned'],
        'per_page' => 25,
        'conflict_classes' => [
            'voucher' => 'posted',
            'stock_movement' => 'posted',
            'ledger_entry' => 'posted',
            'party' => 'merge_fields',
            'item' => 'merge_fields',
            'unit_conversion' => 'merge_fields',
            'stock_location' => 'merge_fields',
            'lot' => 'merge_fields',
            'asset' => 'merge_fields',
            'operation' => 'merge_fields',
            'activity' => 'merge_fields',
            'schedule' => 'merge_fields',
            'document' => 'merge_fields',
            'attachment' => 'merge_fields',
            'crop_task_template' => 'merge_fields',
            'location_proposal' => 'merge_fields',
            'business' => 'no_merge',
            'business_settings' => 'no_merge',
            'module_settings' => 'no_merge',
        ],
        'merge_groups' => [
            '*' => [
                'location' => ['location_id', 'address_line', 'address', 'village', 'village_id', 'gps', 'lat', 'lng'],
            ],
            'asset' => [
                'area' => ['area_value', 'area_unit_id', 'area_dec', 'area_factor'],
                'lease_terms' => ['lease_terms'],
            ],
            'activity' => [
                'wage' => ['party_id', 'qty', 'headcount', 'day_portion', 'pay_basis', 'rate', 'rate_paisa'],
                'charge' => ['charge'],
            ],
            'operation' => [
                'plan_dates' => ['planned_start_on', 'planned_end_on'],
            ],
            'item' => [
                'lots' => ['track_lots', 'track_expiry'],
            ],
        ],
        'merge_sets' => [
            'party' => [
                'roles' => 'role_key',
            ],
        ],
        'mobile_fields' => ['mobile', 'phone', 'mobile_number'],
        'no_party_types' => ['account_transfer', 'owner_money', 'cash_count', 'inter_business'],
        'lookalike_scan_max' => 500,
        'entity_permissions' => [
            'party' => [
                'create' => 'core.party.party.create',
                'update' => 'core.party.party.update',
                'delete' => 'core.party.party.delete',
            ],
            'item' => [
                'create' => 'core.inventory.item.create',
                'update' => 'core.inventory.item.update',
            ],
            'asset' => [
                'create' => 'core.asset.asset.create',
                'update' => 'core.asset.asset.update',
                'delete' => 'core.asset.asset.delete',
            ],
            'activity' => [
                'create' => 'agri.crop_cycle.activity.create',
                'update' => 'agri.crop_cycle.activity.update',
            ],
        ],
        'clear_keys' => [
            'activity' => 'agri.crop_cycle.activity.create',
            'party' => 'core.party.party.create',
        ],
        'notify_type' => 'sync.conflict_waiting',
    ],

    'input_use' => [
        'activity_types' => ['seedbed', 'sowing', 'transplanting', 'irrigation', 'fertilizer', 'pesticide'],
        'crop_as_seed_types' => ['seedbed', 'sowing', 'transplanting'],
        'max_lines' => 20,
        'blank_rows' => 3,
        'suggested_categories' => [
            'seedbed' => ['seed'],
            'sowing' => ['seed'],
            'transplanting' => ['seed'],
            'fertilizer' => ['fertilizer'],
            'pesticide' => ['pesticide'],
            'irrigation' => ['fuel'],
        ],
        'category_accounts' => [
            'seed' => '5100',
            'fertilizer' => '5110',
            'pesticide' => '5120',
            'fuel' => '5180',
            'spare_parts' => '5190',
            'packaging' => '5290',
            'other' => '5290',
        ],
        'crop_seed_account' => '5100',
        'default_account' => '5290',
        'per_page' => 25,
    ],

    'crop_uses' => [
        'kinds' => [
            'own_use' => [
                'movement' => 'own_use_out',
                'account' => '3020',
                'dims' => 'none',
            ],
            'seed_kept' => [
                'movement' => 'seed_keep_out',
                'account' => '1200',
                'dims' => 'none',
            ],
            'landlord_share' => [
                'movement' => 'landlord_share_out',
                'account' => '5175',
                'dims' => 'voucher',
            ],
            'donation' => [
                'movement' => 'donation_out',
                'account' => '5240',
                'dims' => 'lot',
            ],
            'spoilage' => [
                'movement' => 'damage_out',
                'account' => '5230',
                'dims' => 'lot',
            ],
        ],
        'seed_in_movement' => 'seed_keep_in',
        'credit_account' => '1210',
        'max_lines' => 30,
        'blank_rows' => 2,
        'spoilage_reason' => [5, 200],
        'notes_max' => 500,
        'seed_suffix' => ' (বীজ)',
        'seed_category' => 'seed',
        'default_unit' => 'maund',
        'per_page' => 25,
        'export_max_rows' => 5000,
    ],

    'party_links' => [
        'requests_per_day' => 20,
        'request_days' => 30,
        'statement_codes' => ['1100', '2010'],
        'user_page_size' => 50,
        'statement_days' => 90,
        'statement_rows' => 200,
        'expire_at' => '01:00',
    ],

    // M26.06. The job of the night (batch 49), read by App\Modules\DataRetention\Support\RetentionSettings: it only counts until a super admin
    // switches the deleting on at /admin/data-retention/plan. The periods are not here: the admin keeps them per class of data.
    'data_retention' => [
        'reason' => [10, 250],
        'max_months' => 1200,
        'job_time' => '04:50',
        'batch' => 1000,
        'pause_ms' => 50,
        'limit_minutes' => 120,
        'lock_seconds' => 5,
        'statement_seconds' => 300,
        // A shorter period waits so many days before any job obeys it; a longer one counts at once.
        'wait_days' => 1,
        'soon_days' => 30,
        // The deleting is switched on with a list not older than this.
        'list_days' => 2,
        'runs_months' => 24,
        'hold_days' => 90,
    ],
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
            'seller_profiles' => [
                'full_name' => ['kind' => 'text', 'hash' => false, 'last4' => false, 'export' => 'drop'],
                'nid' => ['kind' => 'nid', 'hash' => true, 'last4' => true, 'export' => 'drop'],
                'mobile' => ['kind' => 'mobile', 'hash' => true, 'last4' => true, 'export' => 'mask'],
                'address' => ['kind' => 'text', 'hash' => false, 'last4' => false, 'export' => 'drop'],
            ],
            // Batch 17 (M19.05): delivery agents.
            'delivery_agents' => [
                'nid' => ['kind' => 'nid', 'hash' => true, 'last4' => true, 'export' => 'drop'],
                'birth_date' => ['kind' => 'text', 'hash' => false, 'last4' => false, 'export' => 'drop'],
                'relative_mobile' => ['kind' => 'mobile', 'hash' => false, 'last4' => true, 'export' => 'mask'],
            ],
            // Batch 22 (M80.13): who asked for the verified mark.
            'identity_checks' => [
                'name' => ['kind' => 'text', 'hash' => false, 'last4' => false, 'export' => 'drop'],
                'nid' => ['kind' => 'nid', 'hash' => true, 'last4' => true, 'export' => 'drop'],
                'birth_date' => ['kind' => 'text', 'hash' => false, 'last4' => false, 'export' => 'drop'],
            ],
            // Batch 23 (M81.10): the number of a police clearance or a trade licence of a provider of services.
            'service_provider_papers' => ['number' => ['kind' => 'text', 'hash' => false, 'last4' => false, 'export' => 'drop']],
            // Batch 48 (M81.16): trade licence or registration number of an office that books services.
            'service_offices' => ['registration_no' => ['kind' => 'text', 'hash' => false, 'last4' => false, 'export' => 'drop']],
            'admin_mfa' => ['secret' => ['kind' => 'secret', 'hash' => false, 'last4' => false, 'export' => 'drop']],
            'consents' => ['guardian_mobile' => ['kind' => 'mobile', 'hash' => true, 'last4' => true, 'export' => 'mask']],
            // Batch 19: why somebody was away, and why they needed money.
            'hr_leaves' => ['reason' => ['kind' => 'text', 'hash' => false, 'last4' => false, 'export' => 'drop']],
            'staff_advances' => ['reason' => ['kind' => 'text', 'hash' => false, 'last4' => false, 'export' => 'drop']],
            // Batch 26 (M79.10): what an employee told for their tax, and the sum of a month's tax, which shows it.
            'staff_tax_cards' => [
                'category' => ['kind' => 'text', 'hash' => false, 'last4' => false, 'export' => 'drop'],
                'dependants' => ['kind' => 'text', 'hash' => false, 'last4' => false, 'export' => 'drop'],
                'tin' => ['kind' => 'text', 'hash' => false, 'last4' => true, 'export' => 'drop'],
            ],
            'staff_tax_rows' => ['sums' => ['kind' => 'text', 'hash' => false, 'last4' => false, 'export' => 'drop']],
            // Batch 26 (M79.11): what is noted about somebody leaving a job.
            'staff_leavings' => ['note' => ['kind' => 'text', 'hash' => false, 'last4' => false, 'export' => 'drop']],
            'employees' => [
                'nid' => ['kind' => 'nid', 'hash' => true, 'last4' => true, 'export' => 'drop'],
                'emergency_mobile' => ['kind' => 'mobile', 'hash' => false, 'last4' => true, 'export' => 'mask'],
            ],
            // Batch 21 (M37.02): drivers and who stands guarantee for them.
            'drivers' => [
                'nid' => ['kind' => 'nid', 'hash' => true, 'last4' => true, 'export' => 'drop'],
                'licence' => ['kind' => 'text', 'hash' => true, 'last4' => true, 'export' => 'drop'],
                'birth_date' => ['kind' => 'text', 'hash' => false, 'last4' => false, 'export' => 'drop'],
                'address' => ['kind' => 'text', 'hash' => false, 'last4' => false, 'export' => 'drop'],
                'emergency_mobile' => ['kind' => 'mobile', 'hash' => false, 'last4' => true, 'export' => 'mask'],
            ],
            'driver_guarantors' => ['nid' => ['kind' => 'nid', 'hash' => true, 'last4' => true, 'export' => 'drop']],
            // Batch 26 (M13.19): every figure of a sheet of zakat, and what was given to whom.
            'zakat_sheets' => ['data' => ['kind' => 'text', 'hash' => false, 'last4' => false, 'export' => 'drop']],
            'zakat_payments' => ['data' => ['kind' => 'text', 'hash' => false, 'last4' => false, 'export' => 'drop']],
            // Batch 32 (M52.03): name, bank, number, sums and words of a saving of a home.
            'home_savings' => ['data' => ['kind' => 'text', 'hash' => false, 'last4' => false, 'export' => 'drop']],
            // Batch 33 (M54.06): the paper of a change of manager of a mess: sums, names and words.
            'mess_managers' => ['data' => ['kind' => 'text', 'hash' => false, 'last4' => false, 'export' => 'drop']],
            // Batch 33 (M53.03 to M53.05): the lines of a year's budget, what is known of money from abroad, the word of the head for a month.
            'family_year_plans' => ['data' => ['kind' => 'text', 'hash' => false, 'last4' => false, 'export' => 'drop']],
            'family_remits' => ['data' => ['kind' => 'text', 'hash' => false, 'last4' => false, 'export' => 'drop']],
            'family_month_words' => ['data' => ['kind' => 'text', 'hash' => false, 'last4' => false, 'export' => 'drop']],
            // Batch 32 (M52.06): everything a person writes for the income tax return.
            'home_tax_sheets' => ['data' => ['kind' => 'text', 'hash' => false, 'last4' => false, 'export' => 'drop']],
            // Batch 34 (M56.03): what a task says.
            'my_tasks' => ['data' => ['kind' => 'text', 'hash' => false, 'last4' => false, 'export' => 'drop']],
            // Batch 33 (M55.01): address, rent asked for, meters and words of what is let; words about a tenant; NID and who to call.
            // Batch 34 (M56.02, M56.04): whose paper, its words and number (the number is never exported); name, year and words of a special day.
            'my_papers' => ['data' => ['kind' => 'text', 'hash' => false, 'last4' => false, 'export' => 'drop'], 'number' => ['kind' => 'text', 'hash' => false, 'last4' => true, 'export' => 'drop']],
            'my_days' => ['data' => ['kind' => 'text', 'hash' => false, 'last4' => false, 'export' => 'drop']],
            'rent_houses' => ['data' => ['kind' => 'text', 'hash' => false, 'last4' => false, 'export' => 'drop']],
            'rent_units' => ['data' => ['kind' => 'text', 'hash' => false, 'last4' => false, 'export' => 'drop']],
            'rent_tenancies' => ['data' => ['kind' => 'text', 'hash' => false, 'last4' => false, 'export' => 'drop']],
            // Batch 43 (M73.01, M74.02): the name of a student, mostly a child.
            // Batch 44 (M76.01): name and mobile of a patient of a chamber, or of a diagnostic centre (batch 45), kept only while /admin/chamber_patients is open for them; mobile_hash is written by ChamberPatients\Support\Patients.
            'chamber_patients' => ['data' => ['kind' => 'text', 'hash' => false, 'last4' => false, 'export' => 'drop']],
            'edu_students' => ['name' => ['kind' => 'text', 'hash' => false, 'last4' => false, 'export' => 'drop']],
            // Batch 34 (M55.03, M55.04): lines of the bills to tenants; what is charged for a unit.
            'rent_bills' => ['data' => ['kind' => 'text', 'hash' => false, 'last4' => false, 'export' => 'drop']],
            'rent_charges' => ['data' => ['kind' => 'text', 'hash' => false, 'last4' => false, 'export' => 'drop']],
            'rent_agreements' => ['data' => ['kind' => 'text', 'hash' => false, 'last4' => false, 'export' => 'drop']], // batch 34 (M55.02)
            'rent_agreement_rents' => ['data' => ['kind' => 'text', 'hash' => false, 'last4' => false, 'export' => 'drop']],
            // Batch 34 (M55.06): what has to be mended and the sum asked from a tenant; office, number and sums of holding tax and land tax.
            'rent_repairs' => ['data' => ['kind' => 'text', 'hash' => false, 'last4' => false, 'export' => 'drop']],
            'rent_taxes' => ['data' => ['kind' => 'text', 'hash' => false, 'last4' => false, 'export' => 'drop']],
            'rent_tax_parts' => ['data' => ['kind' => 'text', 'hash' => false, 'last4' => false, 'export' => 'drop']],
            // Batch 38 (M63.04): NID of who sold a used phone to a shop.
            'used_phone_papers' => ['nid' => ['kind' => 'nid', 'hash' => false, 'last4' => true, 'export' => 'drop']],
            // Batch 51 (M50.06): who came to a building, the mobile, and the words beside a late change.
            'gate_visits' => ['name' => ['kind' => 'text', 'hash' => false, 'last4' => false, 'export' => 'drop'], 'mobile' => ['kind' => 'mobile', 'hash' => false, 'last4' => false, 'export' => 'drop'], 'reason' => ['kind' => 'text', 'hash' => false, 'last4' => false, 'export' => 'drop']],
            // Batch 41 (M69.03): name, from, to and relation of a hotel guest; number, visa and last day of an identity paper (kept only while /admin/hotel_papers is open).
            'hotel_guests' => ['data' => ['kind' => 'text', 'hash' => false, 'last4' => false, 'export' => 'drop']],
            'hotel_guest_papers' => ['number' => ['kind' => 'text', 'hash' => false, 'last4' => true, 'export' => 'drop'], 'data' => ['kind' => 'text', 'hash' => false, 'last4' => false, 'export' => 'drop']],
            'rent_tenant_papers' => [
                'nid' => ['kind' => 'nid', 'hash' => false, 'last4' => true, 'export' => 'drop'],
                'emergency_mobile' => ['kind' => 'mobile', 'hash' => false, 'last4' => true, 'export' => 'mask'],
                'data' => ['kind' => 'text', 'hash' => false, 'last4' => false, 'export' => 'drop'],
            ],
            // Batch 26 (M42.06): what a salon has to take care of with a customer (health data).
            'salon_customers' => ['care' => ['kind' => 'text', 'hash' => false, 'last4' => false, 'export' => 'drop']],
            // Batch 27 (M44.02): who travels with an agency: numbers of passport, visa and hajj, birth day, mobiles, vaccine, health.
            'travellers' => [
                'birth_on' => ['kind' => 'text', 'hash' => false, 'last4' => false, 'export' => 'drop'],
                'mobile' => ['kind' => 'mobile', 'hash' => false, 'last4' => true, 'export' => 'mask'],
                'emergency_mobile' => ['kind' => 'mobile', 'hash' => false, 'last4' => true, 'export' => 'mask'],
                'passport' => ['kind' => 'text', 'hash' => true, 'last4' => true, 'export' => 'drop'],
                'visa' => ['kind' => 'text', 'hash' => false, 'last4' => true, 'export' => 'drop'],
                'vaccine_kind' => ['kind' => 'text', 'hash' => false, 'last4' => false, 'export' => 'drop'],
                'vaccine_on' => ['kind' => 'text', 'hash' => false, 'last4' => false, 'export' => 'drop'],
                'vaccine_until' => ['kind' => 'text', 'hash' => false, 'last4' => false, 'export' => 'drop'],
                'hajj_prereg' => ['kind' => 'text', 'hash' => false, 'last4' => true, 'export' => 'drop'],
                'hajj_tracking' => ['kind' => 'text', 'hash' => false, 'last4' => true, 'export' => 'drop'],
                'health_note' => ['kind' => 'text', 'hash' => false, 'last4' => false, 'export' => 'drop'],
            ],
            // Batch 23 (M35.04): the number somebody gave for a call back.
            'qr_messages' => ['mobile' => ['kind' => 'mobile', 'hash' => false, 'last4' => true, 'export' => 'mask']],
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

    // Batch 12: online products (M15.04, M15.05, M15.09 to M15.13). How many first products of a seller the admin
    // looks at is 'shop.review_first' below, changed at /admin/settings/shop.
    'listings' => [
        'per_page' => 20,
        'max_variants' => 30,
        'max_tiers' => 5,
        'max_specs' => 20,
        'spec_label_max' => 60,
        'spec_value_max' => 200,
        // Photos: how many, how big, and the longest side kept, pixels.
        'min_photos' => 1,
        'max_photos' => 10,
        'photo_max_kb' => 5120,
        'photo_mimes' => ['jpg', 'jpeg', 'png', 'webp'],
        'photo_max_side' => 8000,
        'photo_side' => 1200,
        'thumb_side' => 400,
        // Before it goes live: a description of at least this many characters.
        'min_description' => 10,
        // The area a new listing starts with, by category slug (Plan M15.13); any other category: the whole country.
        'start_scope' => [
            'vegetables' => 'district', 'fruits' => 'district', 'fish-meat' => 'district', 'dairy-eggs' => 'district', 'snacks' => 'division',
        ],
        'review_reason' => [5, 500],
        // Minutes the list of sellers that may sell is kept.
        'sellers_cache_seconds' => 60,
        // Bulk pages (M15.10).
        'bulk_max' => 200,
        'web_rate_per_minute' => 120,
        'refresh_time' => '00:20',
    ],

    // Batch 12: the shop's pages for visitors (M16.01), App\Modules\Storefront\Support\StorefrontSettings.
    'storefront' => [
        // The sample products of the website's first pages. Not given: shown everywhere but in production.
        'sample_products' => env('HISAB_SHOP_SAMPLES'),
        'per_page' => 48,
        // How many the front page shows of each block, and how many category rows it has.
        'home_new' => 8,
        'home_popular' => 8,
        'home_deals' => 4,
        'home_rows' => 4,
        'home_row_products' => 4,
        'home_sellers' => 6,
        'home_vehicles' => 4,
        'related' => 4,
        // Seconds the counts beside the categories and what lists need to know of the sellers are kept.
        'counts_cache_seconds' => 60,
        // M16.02: how many words of one search are looked at.
        'search_words' => 8,
        // M16.03: "only 5 kg left" when this many units of the row or fewer can be bought; 0 = never said.
        'few_left' => 10,
        // Banners: how big a picture may be, the longest side kept (pixels), and how many run together.
        'banner_max_kb' => 4096,
        'banner_mimes' => ['jpg', 'jpeg', 'png', 'webp'],
        'banner_max_side' => 8000,
        'banner_side' => 1600,
        'home_banners' => 5,
        'banners_per_page' => 20,
        // Pictures one visitor may ask for in a minute (a list page has many).
        'picture_rate_per_minute' => 600,
    ],

    // Saved addresses of a person (M03.10, batch 13); read by App\Modules\Addresses\Support\AddressSettings.
    'addresses' => [
        // Addresses one person may keep.
        'max' => 10,
        // Names offered; any other name may be typed.
        'labels' => [
            ['bn' => 'বাসা', 'en' => 'Home'],
            ['bn' => 'দোকান', 'en' => 'Shop'],
            ['bn' => 'অফিস', 'en' => 'Office'],
        ],
        'label_max' => 30,
        // Shortest and longest address line (at most 300).
        'line' => [5, 300],
    ],

    // An online order in the buyer's own books (M17.06, batch 13); read by App\Modules\BuyerEntries\Support\BuyerEntrySettings.
    'buyer_entries' => [
        // Heading of an expense: the first of these codes the buyer's business has (5290 Other expenses).
        'expense_accounts' => ['5290'],
        // Heading of money that comes back for one (4090 Other income).
        'refund_accounts' => ['4090'],
        // Category of a new product when the seller's category is not used any more.
        'new_item_category' => 'other',
    ],

    // The bag and the checkout (M17.01, M17.02); read by App\Modules\ShopOrders. Added by hand (batch 13).
    'shop_orders' => [
        // HD-261222-0001, the buyer's whole order; the number starts again every day.
        'number_prefix' => 'HD',
        'number_pad' => 4,
        // Different products one bag can hold.
        'cart_lines' => 50,
        // Orders on one page of "My orders" and of the admin's list.
        'per_page' => 15,
        // Orders sent a minute from one address, and new looks at the charge while the form is filled in.
        'place_per_minute' => 10,
        'quote_per_minute' => 60,
    ],

    // Seller's online orders, delivery and pickup page (M15.06, M15.08); read by App\Modules\SellerOrders\Support\SellerOrderSettings.
    'seller_orders' => [
        // SO-26-000001, one series for all of HisabDali.
        'number_prefix' => 'SO',
        'number_pad' => 6,
        'per_page' => 20,
        // Lines in one order.
        'max_lines' => 50,
        // How an order may be paid; the online ways come with M18.
        'payment_methods' => ['cod'],
        // Heading of the delivery charge in the seller's books by chart template: a shop has its own, the others use other income.
        'delivery_income_accounts' => ['shop' => '4030', 'other' => '4090'],
        // Shortest and longest reason for refusing or cancelling (at most 300).
        'reason' => [3, 300],
        // The longest time a seller may need to get goods ready, hours.
        'ready_hours_max' => 336,
        // Orders one run of the time-limit job looks at.
        'deadline_batch' => 500,
        // The public status page: tries a minute from one address.
        'status_per_minute' => 10,
    ],

    // Delivery by the seller and pickup (batch 14); the admin's own limits are in 'shop' below.
    'delivery' => [
        // M19.02, M19.03 (batch 14). Digits of the code the buyer says; the shortest and longest reason for finishing without it.
        'code_length' => 4,
        'why' => [5, 300],
        // How many days ahead the seller may come again.
        'next_try_days' => 14,
        // New codes an hour from one address.
        'new_codes_per_hour' => 10,
        // The buyer is reminded so many hours before goods packed for pickup go back on sale.
        'remind_hours' => 24,
        'remind_batch' => 500,
        'per_page' => 25,
        // The admin's list of orders finished without a code looks back so many days.
        'no_code_days' => 90,
        // M19.01: the highest courier limit the admin may type, kg.
        'courier_kg_max' => 10000,
    ],

    // The security test before real money (M26.09, batch 16); the starting values of the days, the admin changes them at /admin/payment_security.
    // The other keys have their defaults in PaymentSecurity\Support\SecuritySettings.
    'payment_security' => [
        'valid_days' => 180,
        'sign_days' => 365,
        // The super admins hear so many days before the test ends; admins who can let money go must be so many.
        'remind_days' => [14, 3, 1],
        'min_admins' => 2,
    ],

    // The security review before the shop opens to everybody (M26.05, batch 18); the starting values of the days, the admin changes them at
    // /admin/launch_review/settings. The other keys have their defaults in LaunchReview\Support\LaunchSettings.
    'launch_review' => [
        // Batch 51: addresses of proxies in front of the server, with commas; empty = the header X-Forwarded-For of nobody is believed (LaunchReview\Support\Proxies).
        'trusted_proxies' => env('HISAB_TRUSTED_PROXIES', ''),
        'valid_days' => 180,
        'due_critical' => 1,
        'due_high' => 7,
        'due_medium' => 30,
        'due_low' => 90,
        // What the server saw may be so many hours old when somebody signs.
        'fresh_hours' => 24,
        'remind_days' => [14, 3, 1],
        'job_time' => '08:20',
    ],

    // Paying online (M18.03, M18.04, batch 15); the gateways, their keys, limits and switches are the admin's (/admin/payment_gateways),
    // all off at the start. The other keys have their defaults in OnlinePayments\Support\OnlinePaymentSettings.
    'online_payments' => [
        // The pretend gateway, to look at the whole way on your own computer; it never works in production.
        'test_gateway' => env('HISAB_TEST_GATEWAY', false),
        // Seconds to wait for a gateway's answer; new tries to pay a minute from one address.
        'timeout' => 30,
        'tries_per_minute' => 10,
        // The job asks about a payment nobody came back from after so many minutes, for so many hours.
        'check_after' => 3,
        'check_hours' => 24,
    ],

    // Safe deals between two people about an ad (M80.18, batch 48): starting values, a super admin changes them at /admin/safe_deals/settings.
    // They cannot be on without a legal opinion, a payment company that itself keeps the money, and the two sums, which nobody proposes here.
    'safe_deals' => [
        'on' => false,
        'verified' => true,
        'fee_on' => false,
        'out' => ['property', 'services', 'vehicles', 'animals'],
        'answer_hours' => 24,
        'pay_hours' => 24,
        'hand_days' => 3,
        'arrive_days' => 7,
        'look_hours' => 48,
        'remind_hours' => 12,
        'appeal_hours' => 48,
        'return_days' => 7,
        // Before money goes to a new account of a seller.
        'account_hours' => 48,
    ],

    // Payouts to sellers (M18.08, M18.11, batch 16): starting values, the admin changes them at /admin/seller_payouts/settings.
    'payouts' => [
        'two_people' => true,
        'auto_make' => true,
        'min_taka' => 100,
        'offset_dues' => false,
        'wait_hours' => 48,
        'job_time' => '08:00',
    ],

    // Bank reconciliation (M13.16, batch 15); the other keys have their defaults in BankRecon\Support\ReconSettings.
    'bank_recon' => [
        // A line of the bank and an entry may be so many days apart; with the same cheque or transaction number so many.
        'match_days' => 5,
        'match_days_ref' => 60,
        // Entries so many days older than the statement are still looked at.
        'look_back_days' => 90,
        'max_kb' => 5120,
        'max_rows' => 3000,
        'max_days' => 366,
        'per_page' => 20,
        // Headings offered first for a charge and for interest.
        'charge_account' => '5220',
        'interest_account' => '4090',
    ],

    // Whom to remind first (M36.05, batch 15); more in DuesAssist\Support\DuesAssistSettings.
    'dues_assist' => [
        // Points for the order: the most for the largest due, for a due of full_days; and for a promise not kept, later than the
        // days given, over the credit limit.
        'points' => ['amount' => 40, 'age' => 30, 'broken' => 20, 'late' => 10, 'over' => 10],
        'full_days' => 90,
        // Reminded within so many days: wait.
        'wait_days' => 7,
        'tone_days' => ['firm' => 90, 'plain' => 30],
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
        // M15.12: the first this many online products of a new seller are looked at by the admin before buyers see them.
        'review_first' => 5,
        // M17.07 (batch 13) time limits of an order. Hours a seller has to answer before it is marked late; hours after
        // which an unanswered order is called off by itself (0 = never).
        'answer_hours' => 24,
        'cancel_hours' => 48,
        // Days to reach the buyer: in the seller's own district, and further away. Not sent by then: called off by itself
        // while cancel_unsent is on; on the way: marked late and shown to the admin.
        'near_days' => 5,
        'far_days' => 10,
        'cancel_unsent' => true,
        // Days goods packed for pickup wait for the buyer.
        'pickup_days' => 5,
        // M17.04: days in which wrong or damaged goods can be sent back, whatever the product's own rule says (the owner,
        // 30 December 2026: 7, before it was 3). The shop's texts read it (App\Support\Site\ShopFacts).
        'wrong_days' => 7,
        // Orders without signing in, and how many open orders one mobile number may have (0 = no limit).
        'guest_orders' => true,
        'max_open_orders' => 5,
        // Batch 14. M17.08: up to this percent less than ordered may be packed without asking the buyer (they pay less);
        // more or dearer always needs their yes, within so many hours.
        'weight_less' => 5,
        'change_hours' => 24,
        // M18.10: the most one order may cost when it is paid at the door, taka (0 = no limit); without signing in; and
        // after how many parcels not taken in how many days a number can only fetch its goods from the shop (0 = never).
        'cod_max' => 50000,
        'cod_guest_max' => 10000,
        'cod_refused' => 3,
        'cod_refused_days' => 180,
        // M19.02, M19.03: the buyer's code at the door and at the counter, how many wrong tries, how often the seller
        // comes again, and how many more days goods packed for pickup may be kept.
        'door_code' => true,
        'door_code_tries' => 5,
        'delivery_tries' => 3,
        'pickup_more_days' => 3,
        // Batch 15. M19.08: heavy goods cost more to send: above so many kg of one seller's parcel, taka for every started kg,
        // by how far it goes. Off until the admin switches it on; heavy_when_free = it is paid also when delivery is free.
        'heavy_enabled' => false,
        'heavy_from_kg' => 10,
        'heavy_district' => 2,
        'heavy_division' => 5,
        'heavy_country' => 8,
        'heavy_when_free' => true,
        // M18.03, M18.04: minutes an order waits for its online payment; days after the buyer has the goods before the money goes to
        // the seller; hours within which money goes back to the buyer.
        'unpaid_minutes' => 30,
        'release_days' => 3,
        'refund_hours' => 72,
    ],

    // What is told about an online order (M22.04, batch 15). The first two are only where the admin's own settings start
    // (/admin/order_messages), where every SMS starts off.
    'order_messages' => [
        // SMS about one seller's order at most, whoever pays, and SMS HisabDali pays in one day (0 = no limit).
        'max_per_order' => 5,
        'daily_max' => 500,
        // SMS one run of the job sends, and minutes after which one that was being sent counts as failed.
        'batch' => 100,
        'stuck_minutes' => 10,
        'per_page' => 25,
        // Letters of a title, of the words in the app and of an SMS; an admin's reason (least, most).
        'title_max' => 100,
        'body_max' => 400,
        'sms_max' => 300,
        'reason' => [3, 200],
    ],

    // The seller's dashboard (M15.07, batch 15).
    'seller_dashboard' => [
        // Up to so many days it is drawn by day, up to so many by week, else by month.
        'by_day' => 31,
        'by_week' => 120,
        // Best products shown.
        'products' => 5,
    ],

    // The front pages (M24.06, batch 15): the most products and sellers the admin can pick. What is set there is the settings row
    // "home.content" (/admin/home_content); without it both pages are as they were made.
    'home_content' => ['products' => 8, 'sellers' => 6],

    // Vehicles and big machines (M15.14, batch 17). The first ten are only where the admin's own settings start
    // (/admin/big_listings/settings); read by App\Modules\BigListings\Support\BigSettings. The fee and its days: 'shop' above.
    'big_listings' => [
        // Days one stays in the shop while there is no fee (0 = without end), and days before the end when the seller hears it.
        'free_days' => 0,
        'end_notice_days' => 3,
        // The seller's number only for people with an account, and how many one person may see in a day.
        'call_login' => 1,
        'call_per_day' => 20,
        // Coming to see it: also without an account; days ahead, hours before, minutes for one visit, open ones of a person.
        'guest_viewings' => 1,
        'days_ahead' => 30,
        'notice_hours' => 3,
        'slot_minutes' => 60,
        'max_open' => 5,
        // Hours before the time when both are reminded.
        'remind_hours' => 3,
        'per_page' => 20,
        // The oldest year of make the form takes.
        'year_from' => 1950,
        'note_max' => 500,
        'answer_max' => 300,
        'send_per_minute' => 10,
        // Months after which a visit that is over is deleted.
        'keep_months' => 6,
    ],

    // Complaints (M20.01, batch 15). The first six are only where the admin's own settings start (/admin/complaints/settings);
    // read by App\Modules\Complaints\Support\ComplaintSettings.
    'complaints' => [
        // Hours in which one must be settled (Digital Commerce Guidelines 2021), and in which the seller must answer first.
        'due_hours' => 72,
        'seller_hours' => 24,
        // Days without the buyer's answer before it closes, to open it again, and after an order is over to complain about it.
        'silent_days' => 7,
        'reopen_days' => 7,
        'after_days' => 30,
        'max_open' => 5,
        'number_prefix' => 'CT',
        'number_pad' => 6,
        'per_page' => 25,
        // Letters of a message and of a decision; pictures: how many, how big, the longest side kept.
        'body' => [5, 2000],
        'note' => [3, 500],
        'photos' => 3,
        'photo_kb' => 6144,
        'photo_side' => 1600,
        'photo_mimes' => ['jpg', 'jpeg', 'png', 'webp'],
        'send_per_minute' => 10,
    ],

    // M80.17 (batch 48) The writing help for ads and answers; every other value has its default in App\Modules\AdWriter\Support\AdWriterSettings.
    'ad_writer' => [
        'words_max' => 300,
        'messages' => 6,
        'keep_days' => 90,
        'job_time' => '03:55',
    ],

    // Personal ads (M80.02, M80.03, batch 19). These are only where the admin's own settings start (/admin/ads/settings); the other keys
    // (sizes, letters, thresholds of the photo warnings) have their defaults in App\Modules\Classifieds\Support\AdSettings. No fee is here.
    'ads' => [
        'open' => 1,
        // M80.17 (batch 48): the AI help HisabDali pays for people without a business: off and without a number.
        'ai_free_on' => 0,
        'ai_person_month' => 0,
        'ai_all_day' => 0,
        'ai_shown' => 0,
        // Free ads of one person in so many days, by the group of the category (Plan 07 §8).
        'limits_on' => 1,
        'limit_days' => 30,
        'free_mobile' => 2,
        'free_electronics' => 3,
        'free_vehicles' => 1,
        'free_property' => 2,
        'free_services' => 3,
        'free_other' => 5,
        'life_days' => 60,
        'max_photos' => 10,
        'max_drafts' => 10,
        'draft_days' => 60,
        // On top of the words the shop does not take (/admin/moderation_rules), which hold for ads as well.
        'banned_words' => 'তলোয়ার, রামদা, sword, সিম ক্লোন, sim clone, গিফট কার্ড, gift card, এমএলএম, mlm, ঋণ দেওয়া হয়, লোন দেওয়া হয়, instant loan, এসকর্ট, escort, পাসপোর্ট বিক্রি, ভোটার আইডি, চোরাই, চুরির, stolen, লক করা ফোন, আইক্লাউড লক, icloud lock, icloud locked, কাগজ ছাড়া গাড়ি, কাগজ ছাড়া বাইক, without papers',
        // Things and work that need a licence: not refused, but marked for the admin.
        'check_words' => 'বীজ, সার, কীটনাশক, বালাইনাশক, seeds, fertilizer, fertiliser, pesticide, ওষুধ, medicine, ডাক্তার, আইনজীবী, উকিল, doctor, lawyer, advocate',
        // The date of the first version of the rules; a change by the admin moves both on.
        'rules_version' => 1,
        'rules_on' => '2026-12-22',
        // Batch 20 (M80.04 to M80.11, M80.14): the other starting values are in AdSettings::EDITABLE; those an owner asks about first stand here too.
        'review_hours' => 2,
        'report_hide' => 3,
        'report_hours' => 4,
        'renew_days' => 7,
        'warn_days' => 3,
        // One photo: kilobytes, and the longest side kept of the big and the small one. The server's own limits (upload_max_filesize,
        // post_max_size, max_file_uploads) must let a few of them through at once.
        'photo_kb' => 5120,
        'photo_side' => 1600,
        'thumb_side' => 480,
        'send_per_minute' => 30,
        // When untouched drafts are deleted, each night.
        'job_time' => '03:40',
    ],

    // Price offers and bulk quotes (M16.05, batch 17). These are only where the admin's own settings start
    // (/admin/price_offers/settings); the other keys have their defaults in App\Modules\PriceOffers\Support\PriceOfferSettings.
    // Which prices can be talked about is each seller's choice and starts off.
    'price_offers' => [
        'enabled' => true,
        // How often a buyer may name a price in one offer; hours to answer, and to order at an agreed price.
        'max_rounds' => 3,
        'offer_hours' => 48,
        'buy_hours' => 48,
        // One buyer: running at a time, new ones a day.
        'max_open' => 10,
        'per_day' => 20,
    ],

    // What people send from the contact page and the service pages (batch 20), worked on at /admin/site_messages. Read by App\Modules\SiteMessages\Support\SiteMessages.
    'site_messages' => [
        // The page promises an answer within so many hours; later ones are marked.
        'answer_hours' => 24,
        // From one mobile number in a day.
        'per_day' => 5,
        // Months after it was closed, then a message is deleted, each night at job_time (Asia/Dhaka).
        'keep_months' => 12,
        'job_time' => '04:10',
    ],

    // Getting in touch about personal ads (M80.05, M80.06, batch 20). Switches, how many a day and months kept are the admin's
    // (AdSettings); the size of a message and messages a minute are those of shop_chats below. Read by App\Modules\AdChats\Support\AdChatRules.
    'ad_chats' => [
        // Days after an ad is over in which the two can still write in their talk.
        'after_days' => 30,
        // Prices one person may name for one ad in a day.
        'offers_per_day' => 5,
        // Days after which a wish to be called ends by itself and the number is not shown any more.
        'call_days' => 14,
        // Ads one person may keep.
        'saves_max' => 200,
        // The nightly deletion of old talks (Asia/Dhaka).
        'job_time' => '03:50',
    ],

    // Messages of buyers and shops (M20.04, batch 17). These are only where the admin's own settings start
    // (/admin/shop_chats/settings); the other keys have their defaults in App\Modules\ShopChats\Support\ChatSettings.
    'shop_chats' => [
        'enabled' => true,
        // Mobile numbers, e-mails and links before there is an order: allow, warn or hide.
        'contacts' => 'warn',
        // Words of the blocked products stop a message.
        'check_words' => true,
        // Messages of one person a minute, new talks of one buyer a day, months a talk is kept, seconds between looks for new ones.
        'per_minute' => 10,
        'new_per_day' => 20,
        'keep_months' => 12,
        'poll_seconds' => 8,
    ],

    // Money handed over by couriers and delivery people (M18.07, batch 16): days after which it is late, by kind of carrier, are only
    // where the admin's own settings start (/admin/cod_remits/settings). Headings of couriers' files and the other keys have their
    // defaults in App\Modules\CodRemits\Support\CodRemitSettings.
    'cod_remits' => [
        'late_courier' => 7,
        'late_own' => 1,
        'late_agent' => 3,
        'late_other' => 3,
        'number_prefix' => 'CR',
        'number_pad' => 6,
        'per_page' => 25,
        // Orders of one remit, and a courier's file.
        'max_lines' => 300,
        'max_kb' => 5120,
        'max_rows' => 2000,
    ],

    // Courier companies (M19.04, batch 17): how we talk to their servers; what differs by company the admin writes at /admin/couriers.
    // Read by App\Modules\Couriers\Support\CourierSettings.
    'couriers' => [
        'urls' => [
            'steadfast' => ['live' => 'https://portal.packzy.com/api/v1'],
            'pathao' => ['live' => 'https://api-hermes.pathao.com', 'sandbox' => 'https://courier-api-sandbox.pathao.com'],
        ],
        // Seconds to wait; minutes between two looks at one parcel, parcels in one run, days after which we stop asking.
        'timeout' => 20,
        'look_minutes' => 60,
        'look_batch' => 200,
        'look_days' => 60,
        'notices_per_minute' => 120,
        'per_page' => 25,
        'max_grams' => 1000000,
        'area_rows' => 2000,
        'area_kb' => 1024,
        // Days the admin's delivery desk (M24.09) looks back at first.
        'desk_days' => 30,
    ],

    // Messages to the owner from the page behind a QR code (M35.04, batch 23). The limits and days are only where the admin's own
    // settings start (/admin/qr_messages/settings); the other keys have their defaults in
    // App\Modules\QrMessages\Support\QrMessageSettings.
    'qr_messages' => [
        'enabled' => true,
        // New messages in a day to one code, from one network, from one account; lines of a sender without an answer.
        'per_code' => 30,
        'per_network' => 20,
        'per_account' => 10,
        'per_talk' => 5,
        // Closed by itself after so many days without a word; deleted so many months after closing, each night at job_time (Asia/Dhaka).
        'close_days' => 90,
        'keep_months' => 12,
        'job_time' => '04:20',
        // May people write before the owner decided? Codes from before batch 23 are off in any case.
        'start_on' => false,
        // Letters of a message (least, most).
        'body' => [5, 500],
    ],

    // QR codes and their public pages (M35.01 to M35.03, batch 18). The first seven are only where the admin's own settings start
    // (/admin/qr_codes/settings); read by App\Modules\QrCodes\Support\QrSettings.
    'qr_codes' => [
        // Stickers side by side and below each other on an A4 page, by size; the most stickers in one print.
        'small_cols' => 5,
        'small_rows' => 7,
        'medium_cols' => 3,
        'medium_rows' => 5,
        'large_cols' => 2,
        'large_rows' => 3,
        'max_stickers' => 300,
        // Millimetres: the empty edge of the page, between stickers, and the smallest picture a phone reads easily.
        'page_margin' => 8,
        'gap' => 2,
        'min_side' => 18,
        // What a page shows before the owner decides, where it differs from App\Modules\QrCodes\Support\QrFields::FIELDS,
        // for example ['business' => ['shop' => false]]. The mobile number and the address start hidden.
        'starts' => [],
        // Kinds of papers (document_types.group_key) whose "in time" may be shown.
        'paper_groups' => ['licence', 'tax', 'vehicle'],
        // Days in the figures of a code.
        'chart_days' => 30,
        // Openings of public pages, and typed numbers, from one network address in a minute.
        'web_per_minute' => 120,
        'find_per_minute' => 20,
        'per_page' => 25,
    ],

    // Delivery agents (M19.05 to M19.07, batch 17). Up to 'max_zones' only where the admin's own settings start
    // (/admin/delivery_agents/settings); read by App\Modules\Agents\Support\AgentSettings. The service starts off.
    'agents' => [
        'enabled' => 0,
        // Hours to answer an offer, and to fetch the goods after taking it.
        'offer_hours' => 3,
        'fetch_hours' => 24,
        // Where an approval starts: most cash in hand (taka) and jobs at a time.
        'cash_limit' => 5000,
        'jobs_limit' => 5,
        // Fee in whole taka inside one union, one upazila, one district; more for each started kg above free_kg.
        'fee_union' => 30,
        'fee_upazila' => 40,
        'fee_district' => 60,
        'free_kg' => 5,
        'per_kg' => 5,
        // Percent of the fee for goods that came back.
        'back_percent' => 0,
        'confirm_days' => 2,
        'min_age' => 18,
        'max_zones' => 5,
        // The heaviest parcel of each kind of transport, kg.
        'transports' => ['foot' => 5, 'bicycle' => 15, 'motorcycle' => 30, 'van' => 200, 'pickup' => 1000],
        'per_page' => 25,
        'photo_kb' => 6144,
        // Wrong codes before the seller has to take a new one.
        'code_tries' => 5,
    ],

    // Disputes (M20.02, batch 16). The first nine are only where the admin's own settings start (/admin/disputes/settings); read by
    // App\Modules\Disputes\Support\DisputeSettings. Pictures follow 'complaints' above.
    'disputes' => [
        // Hours the seller has to answer and HisabDali to decide; days to appeal (0 = none), to give money back, and to say it did not come.
        'answer_hours' => 48,
        'decide_hours' => 72,
        'appeal_days' => 3,
        'pay_days' => 3,
        'confirm_days' => 7,
        // Days after a refused return or a closed complaint in which one can start; when a return is late (hours to answer, days to finish);
        // days the buyer has to send goods back after a decision.
        'ask_days' => 7,
        'return_answer_hours' => 48,
        'return_finish_days' => 7,
        'send_days' => 7,
        'number_prefix' => 'DS',
        'number_pad' => 6,
        'per_page' => 25,
        // Letters of a message and of a decision (least, most).
        'body' => [5, 2000],
        'note' => [5, 1000],
        'send_per_minute' => 10,
    ],

    // Verified reviews (M20.03, batch 17). The first four are only where the admin's own settings start (/admin/reviews/settings); the
    // other keys have their defaults in App\Modules\ShopReviews\Support\ReviewSettings.
    'shop_reviews' => [
        // Days after getting the goods to review them, and after writing to change it; reviews needed to show the average.
        'write_days' => 60,
        'edit_days' => 7,
        'shown_from' => 3,
        // Days after getting the goods when the buyer is reminded once, in the app only; 0 = never. When the job runs (Asia/Dhaka).
        'remind_days' => 3,
        'job_time' => '10:15',
        // Photos of a review: how many, how big, the longest side kept.
        'photos' => 3,
        'photo_kb' => 6144,
        'photo_side' => 1600,
        'send_per_minute' => 10,
    ],

    // Offers and coupons (M21.01, M21.02, batch 18): only where the admin's own settings start (/admin/promotions/settings); the
    // other keys have their defaults in App\Modules\ShopOffers\Support\PromotionSettings. HisabDali's own coupons cost it money: off.
    'promotions' => [
        'offers_on' => true,
        'coupons_on' => true,
        'platform_coupons_on' => false,
        // Most percent off with one offer or coupon, and the longest run in days.
        'max_percent' => 70,
        'max_days' => 90,
        // Of one shop at a time; uses of one coupon by one buyer.
        'max_offers' => 20,
        'max_coupons' => 20,
        'uses_per_buyer' => 1,
    ],

    // Products in front in the shop (M21.03, batch 18): only where the admin's own settings start (/admin/featured/settings); off, and
    // without prices. The other keys have their defaults in App\Modules\Featured\Support\FeaturedSettings.
    'featured' => [
        'on' => false,
        'sell' => false,
        // How many are shown at once in each place; when there are more they take turns.
        'slots_home' => 4,
        'slots_category' => 3,
        'slots_search' => 3,
        'days_min' => 3,
        'days_max' => 30,
    ],

    // Messages to everybody in a place (M22.05, batch 18). The first five are only where the admin's own settings start
    // (/admin/area_messages/settings); SMS cost money and start off. The other keys: App\Modules\AreaMessages\Support\AreaSettings.
    'area_messages' => [
        'sms_important' => false,
        'sms_news' => false,
        'sms_per_day' => 500,
        'sms_parts_max' => 3,
        'keep_months' => 12,
        // People told in one wave, and SMS in one wave; a wave a minute.
        'batch' => 200,
        'sms_batch' => 100,
    ],

    // Saved products (M16.04, batch 17). The first three are only where the admin's own settings start (/admin/wishlists); read by
    // App\Modules\Wishlists\Support\WishlistSettings.
    'wishlists' => [
        // How many one person can keep; percent a price must fall before they are told; 0 = nobody is told anything.
        'max' => 100,
        'drop_percent' => 5,
        'tell_news' => 1,
        // Hours between two notes about one product.
        'quiet_hours' => 24,
        'send_per_minute' => 60,
    ],

    // Services of assets and who has them (M33.03, M33.04, batch 21); read by App\Modules\AssetCare\Support\AssetCareSettings, which has
    // the defaults of the other keys.
    'asset_care' => [
        // Asset types a service plan is offered for, and that can be in somebody's care. Land is neither.
        'service_types' => ['vehicle', 'machine', 'equipment', 'building', 'store', 'pond', 'other'],
        'holder_types' => ['vehicle', 'machine', 'equipment', 'building', 'store', 'animal_group', 'pond', 'other'],
        // What the meter counts at the start of a form.
        'meter' => ['vehicle' => 'km', 'machine' => 'hour', 'equipment' => 'hour'],
        // Usual services to start from: name (lang asset_care.suggest) => [every, day|week|month, every so much, km|hour]. Only starting
        // values, the book of the maker counts.
        'suggest' => [
            'vehicle' => [
                'engine_oil' => [2, 'month', 3000, 'km'], 'filters' => [6, 'month', 10000, 'km'], 'brake' => [6, 'month', 10000, 'km'], 'tyre' => [6, 'month', 10000, 'km'],
                'gear_oil' => [12, 'month', 20000, 'km'], 'battery' => [6, 'month', null, null], 'gas_cylinder' => [60, 'month', null, null], 'wash' => [1, 'week', null, null],
            ],
            'machine' => ['engine_oil' => [6, 'month', 100, 'hour'], 'filters' => [6, 'month', 50, 'hour'], 'belt' => [6, 'month', null, null], 'pump' => [12, 'month', null, null], 'battery' => [6, 'month', null, null]],
            'equipment' => ['general' => [6, 'month', null, null], 'cleaning' => [1, 'month', null, null]],
            'building' => ['water_tank' => [6, 'month', null, null], 'electric' => [12, 'month', null, null], 'paint' => [36, 'month', null, null]],
            'store' => ['pests' => [3, 'month', null, null], 'electric' => [12, 'month', null, null]],
            'pond' => ['pump' => [12, 'month', null, null]],
            'other' => ['general' => [6, 'month', null, null]],
        ],
        // Days before the date people hear of it, at the start of a form.
        'remind_days' => 3,
        // More than this between two readings is a slip of the finger.
        'most_a_day' => ['km' => 1500, 'hour' => 24],
        // The average use is taken over so many days, when the readings span at least the second number.
        'average_days' => 90,
        'average_least_days' => 7,
        // Heading of the cost by chart template (Ledger ChartTemplates); the person can pick another one.
        'repair_accounts' => ['farm' => '5190', '*' => '5160'],
        // Service plans one asset can have at a time.
        'plans_max' => 30,
        // Hours ahead an asset can be given from.
        'give_ahead_hours' => 24,
        // Daily job, Asia/Dhaka: km or hours reached before the day (the days themselves are told by the job of 07:00).
        'job_time' => '07:05',
        'per_page' => 25,
    ],

    // Fuel and mileage of vehicles (M40.02, batch 25); read by App\Modules\FuelLogs\Support\FuelSettings, which has the defaults of the
    // other keys. The first three are only where a business's own rules start (/panel/fuel_logs/settings).
    'fuel_logs' => [
        // A round that goes so many percent less far than usual is told; half of it, when it comes twice in a row.
        'warn_percent' => 20,
        // One notice a day in the app, from this hour on.
        'notice' => 1,
        'notice_hour' => 20,
        // An expense written before is offered from so many days around the fill; the same sum within so few days is asked about.
        'link_days' => 15,
        'double_days' => 3,
        // Two fills of the same tank within so many minutes.
        'close_minutes' => 60,
    ],

    // M40.04 The charging garage (batch 26): where a business's own rules start (/panel/charging/settings); read by
    // App\Modules\ChargingGarage\Support\ChargingSettings, which has the defaults of the other keys. Prices have no start.
    'charging' => [
        // A night so many days ago can still be written; until this hour of the day the sheet of the evening before opens.
        'back_days' => 7,
        'turn_hour' => 12,
        // One notice in the app when monthly bills are missing, from this day of the next month on.
        'notice' => 1,
        'notice_day' => 5,
        // Most units of one vehicle in one night.
        'units_max' => 200,
    ],

    // M30.02 Animals, groups and ponds (batch 25). The rest and what the keys mean: App\Modules\Livestock\Support\LivestockSettings.
    'livestock' => [
        // Headings of the books by kind of record.
        'accounts' => ['feed' => '5981', 'treatment' => '5982', 'vaccine' => '5982', 'worming' => '5982', 'water' => '5982', 'breeding' => '5982'],
        // Deaths of one day of so many percent, of a flock of so many or more: the page says to tell the livestock office.
        'deaths' => ['pct' => 2, 'least' => 50],
        // How many days before a vaccine or a birth the first news comes, when the person says nothing else.
        'remind_days' => 1,
        'wait_max_days' => 365,
        'sheet_max' => 60,
        'photo_kb' => 8192,
        'per_page' => 25,
    ],

    // Repairs, parts and costs of vehicles (M37.05, batch 24); read by App\Modules\VehicleCosts\Support\VehicleCostSettings, which has the
    // defaults of the other keys.
    'vehicle_costs' => [
        // Rows of parts on one repair: bought now, out of the own stock, and how many stand open at the start.
        'part_rows' => 12,
        'stock_rows' => 8,
        'open_rows' => 3,
        // The same part in the same vehicle again within so many days is shown.
        'repeat_days' => 90,
        // Fewer km than this between two readings say nothing about the cost of one km.
        'km_least' => 100,
        // What the headings of each chart (Ledger ChartTemplates) are; the rest is "other". Headings of a business's own go by the words
        // in their name (VehicleCostSettings, words).
        'accounts' => [
            'farm' => ['5190' => 'repair', '5180' => 'fuel'],
            'shop' => ['5160' => 'repair', '5180' => 'papers'],
            'service' => ['5160' => 'repair'],
            'general' => ['5160' => 'repair', '5180' => 'fuel'],
        ],
        // Months one page can cover, and how far back the months go.
        'spans' => [1, 3, 12],
        'back_months' => 60,
        'per_page' => 25,
    ],

    // Vehicles, their papers and who drives them (M37.01, M37.03, M37.04, batch 21). "papers" (what each kind has to have; the rest is not
    // asked for), "refuse_over" and the hours are only where a business's own rules start (/panel/vehicle_papers/settings); read by
    // App\Modules\Vehicles\Support\VehicleSettings, which has the defaults of the other keys. What the law asks was not checked by a lawyer.
    'vehicles' => [
        'papers' => [
            'cng' => ['vehicle_registration', 'fitness', 'tax_token', 'route_permit', 'driving_license'],
            'auto' => ['vehicle_registration', 'fitness', 'tax_token', 'route_permit', 'driving_license'],
            'easybike' => [],
            'motorcycle' => ['vehicle_registration', 'tax_token', 'driving_license'],
            'car' => ['vehicle_registration', 'fitness', 'tax_token', 'driving_license'],
            'micro' => ['vehicle_registration', 'fitness', 'tax_token', 'driving_license'],
            'bus' => ['vehicle_registration', 'fitness', 'tax_token', 'route_permit', 'driving_license'],
            'truck' => ['vehicle_registration', 'fitness', 'tax_token', 'route_permit', 'driving_license'],
            'pickup' => ['vehicle_registration', 'fitness', 'tax_token', 'route_permit', 'driving_license'],
            'van' => [],
            'boat' => [],
            'other' => [],
        ],
        // 1 = a duty is refused when the fitness or the licence is over; 0 = only said.
        'refuse_over' => 0,
        // Hours of a shift nobody wrote hours for; a night ends on the next day.
        'day_from' => '06:00',
        'day_to' => '18:00',
        'night_from' => '18:00',
        'night_to' => '06:00',
        // A substitute drives at most this many days in one go.
        'substitute_days' => 60,
        'per_page' => 25,
        'photo_kb' => 6144,
    ],

    // Drivers (M37.02, batch 21); read by App\Modules\Drivers\Support\Drivers, which has the defaults of the other keys.
    'drivers' => [
        'least_age' => 18,
        'guarantors' => 2,
        'photo_kb' => 6144,
        // Months after a driver left when NID, licence number and pictures are deleted, unless money is still open; 0 = never by itself.
        'purge_months' => 12,
        'job_time' => '03:25',
        'per_page' => 25,
    ],

    // Accidents and fines of vehicles (M37.06, batch 24); read by App\Modules\VehicleIncidents\Support\IncidentSettings, which has the defaults of the other keys.
    'vehicle_incidents' => [
        // Pictures of one incident, and the weight of one.
        'photos' => 10,
        'photo_kb' => 8192,
        // Days before the last day of a fine on which the business is told in the app; -1 = once when it is over.
        'remind_days' => [3, 1, 0, -1],
        'job_time' => '08:40',
    ],

    // The end of the fiscal year (M13.20, batch 21); read by App\Modules\YearClose\Support\YearCloseSettings.
    // The first month of the year is ledger.fiscal_year_start_month until a business picks its own.
    'year_close' => [
        'capital_account' => '3010',       // profit or loss goes here
        'drawings_account' => '3020',      // stays as it is, only shown
        'cash_count_days' => [7, 45],      // a cash count so many days before or after the last day counts for the year
        'stock_count_days' => [30, 45],    // the same for a count of goods
        'named' => 5,                      // examples named under one check
        'years_shown' => 20,
        'late_per_page' => 25,
        'reason' => [10, 250],             // letters of the reason for opening a year again
        'note_max' => 250,
        'job_time' => '09:15',             // notice of entries that came late (Asia/Dhaka)
    ],

    // Things bought in instalments and the page of all instalments (M13.10, batch 21); read by
    // App\Modules\Instalments\Support\InstalmentSettings, which has the defaults of the other keys.
    'instalments' => [
        // How often: 1 to so many weeks or months between two instalments.
        'freqs' => ['weekly' => 4, 'monthly' => 12],
        'max_count' => 520,
        'max_years' => 30,
        'default_count' => 12,
        // Whole taka when the sum does not divide; the last instalment takes what is left over.
        'whole_taka' => true,
        'default_remind_before_days' => 3,
        'remind_before_max' => 30,
        // Types of a thing that can be added with its name on the same form; a plot is added on its own page first.
        'new_asset_types' => ['vehicle', 'machine', 'equipment', 'building', 'other'],
        // The list: days ahead, when "soon" begins, and the months with sums.
        'days_ahead' => 30,
        'due_soon_days' => 7,
        'months' => 6,
        'per_page' => 25,
    ],

    // Trips of trucks and buses (M39.04, batch 24), read by App\Modules\Trips\Support\TripSettings, which has the defaults of the other keys (weights, how many trips are compared).
    'trips' => [
        // Costs may still be written so many days after a trip ended.
        'cost_days' => 30,
        'kg_per_maund' => 40,
        // Which heading a cost of the road goes to, by chart template; "all" for those not named there. [To confirm with the accountant.]
        'cost_heads' => [
            'all' => ['fuel' => '5120', 'toll' => '5120', 'ferry' => '5120', 'food' => '5290', 'loading' => '5140', 'driver_pay' => '5140', 'helper_pay' => '5140', 'commission' => '5120', 'other' => '5290'],
            'general' => ['fuel' => '5180', 'food' => '5130'],
            'farm' => ['fuel' => '5180', 'toll' => '5200', 'ferry' => '5200', 'commission' => '5200'],
            'shop' => ['food' => '5170'],
        ],
    ],

    // The monthly budget (M23.07, batch 23), read by App\Modules\Budgets\Support\BudgetSettings, which has the defaults of the other keys. The
    // first three are only where a business starts (/panel/budgets/settings): a notice in the app (no SMS), and at how many percent of a budget.
    'budgets' => [
        'notice' => 1,
        'first' => 80,
        'second' => 100,
        'job_time' => '20:30',
        // An expense dated last month still warns until this day of the new month.
        'late_days' => 7,
        'ahead_months' => 12,
        'back_months' => 24,
        'average_months' => 3,
        // The guess for the end of the month: from this day on, and only for a heading with cost on so many days.
        'pace_from_day' => 5,
        'pace_days' => 3,
    ],

    // Renting out vehicles (M39.01, batch 24): where the rules of a business start (/panel/rentals/settings); read by App\Modules\Rentals\Support\RentalSettings, which has the fixed limits.
    'rentals' => [
        'gap_minutes' => 60,
        'half_hours' => 6,
        'advance_percent' => 0,
        'fuel_by' => 'customer',
        'paper' => 'a4',
        'notice' => 1,
        // How far back a rental can still be written, how far ahead, and the longest one, in days.
        'back_days' => 31,
        'ahead_days' => 365,
        'longest_days' => 365,
        // The notice about tomorrow goes from this hour on; a late vehicle is told after so many minutes, between these hours.
        'news_hour' => 18,
        'late_minutes' => 30,
        'day_from' => 7,
        'day_to' => 22,
    ],

    // Warnings about the books (M36.06, batch 24), read by App\Modules\BookWarnings\Support\WarningSettings. Rules and sums of the server, no AI service.
    // "start" is only where a business begins (/panel/book_warnings/settings): which topics, one notice a day in the app (no SMS), how strict.
    'book_warnings' => [
        'start' => ['expense' => 1, 'deposit' => 1, 'stock' => 1, 'cash' => 1, 'notice' => 1, 'level' => 'usual'],
        // Sums in paisa. An expense: so many times the usual one of its heading, at least this much, and at least so many earlier ones to know the usual;
        // the same twice from this sum on; written so many days after its day. A deposit: short on so many of the last days, a day being short under this
        // percent of what was due (of the own usual day for who brings what there is); a vehicle under this percent of its kind. A count off by so many
        // percent and this value; spoiled or lost: so many times the usual month; sold so many percent under cost; value of stock and cash off by this much.
        'levels' => [
            'loose' => ['expense_times' => 5, 'expense_least' => 500000, 'expense_entries' => 8, 'twice_least' => 100000, 'late_days' => 90, 'late_least' => 100000, 'short_days' => 5, 'short_percent' => 70, 'own_percent' => 50,
                'vehicle_percent' => 50, 'count_percent' => 20, 'count_least' => 200000, 'loss_times' => 5, 'loss_least' => 500000, 'under_percent' => 10, 'under_least' => 50000, 'value_least' => 100000, 'cash_least' => 50000],
            'usual' => ['expense_times' => 3, 'expense_least' => 100000, 'expense_entries' => 5, 'twice_least' => 20000, 'late_days' => 30, 'late_least' => 20000, 'short_days' => 3, 'short_percent' => 90, 'own_percent' => 70,
                'vehicle_percent' => 70, 'count_percent' => 10, 'count_least' => 50000, 'loss_times' => 3, 'loss_least' => 100000, 'under_percent' => 2, 'under_least' => 10000, 'value_least' => 10000, 'cash_least' => 10000],
            'strict' => ['expense_times' => 2, 'expense_least' => 50000, 'expense_entries' => 4, 'twice_least' => 5000, 'late_days' => 14, 'late_least' => 5000, 'short_days' => 2, 'short_percent' => 100, 'own_percent' => 85,
                'vehicle_percent' => 85, 'count_percent' => 5, 'count_least' => 10000, 'loss_times' => 2, 'loss_least' => 30000, 'under_percent' => 0, 'under_least' => 2000, 'value_least' => 1000, 'cash_least' => 2000],
        ],
        // The usual expense: of these months, unless a sum as big was there so often before. Kinds of vouchers that are looked at as expenses and as sales.
        'months' => 6,
        'usual_big' => 2,
        'expense_types' => ['expense'],
        'sale_types' => ['sale'],
        // A new business writes its old costs in: nothing about old dates in its first days.
        'start_days' => 30,
        // Deposits: the last days looked at; yesterday counts from this hour on; the own usual day out of so many days with at least so many deposits.
        'deposit_window' => 7,
        'deposit_ready_hour' => 12,
        'own_days' => 60,
        'own_entries' => 10,
        // Vehicles: days looked at, days one must have run, and others of its kind to hold it against.
        'vehicle_days' => 30,
        'vehicle_ran' => 10,
        'vehicle_others' => 2,
        // Stock: spoiled or lost in so many days against so many such months before, items that are there so long; sold under cost in so many days; more items below zero than this are one warning.
        'loss_days' => 30,
        'loss_months' => 6,
        'loss_item_days' => 60,
        'under_days' => 14,
        'stock_many' => 10,
        'cash_kinds' => ['cash', 'mobile_wallet'],
        // The first look goes back so many days; at most so many new ones of a kind at a time, so many that last, and so many big entries compared.
        'first_days' => 30,
        'per_look' => 10,
        'per_lasting' => 20,
        'candidates' => 200,
        'overlap_minutes' => 10,
        // Said to be right and still so: told again after so many days. "Tell me no more" lasts so long. Settled ones are kept so long.
        'again_days' => 14,
        'mute_days' => 90,
        'keep_days' => 365,
        // The button; the night in pieces.
        'looks_per_hour' => 6,
        'job_from' => '01:10',
        'job_until' => '05:50',
        'job_batch' => 200,
        'job_seconds' => 240,
        'per_page' => 20,
        'card_rows' => 4,
    ],

    // The daily deposit of drivers (M38, batch 21). The first three are only where a business's own rules start (/panel/daily_deposits/settings);
    // read by App\Modules\DailyDeposits\Support\DailySettings, which has the defaults of the other keys.
    'daily_deposits' => [
        // Days back that can still be written; an SMS to the driver for each deposit (paid by the business, so off); paper of the receipt.
        'back_days' => 7,
        'sms' => 0,
        'paper' => 'thermal80',
        // Batch 22, also only where a business starts: the notice of the evening (in the app, no SMS) and its hour; asking why a past day is written
        // now, and the hour until which yesterday is still fine; the most a member may let off, in paisa (null: one day's due at a time, three in 30 days).
        'notice' => 1,
        'notice_hour' => 21,
        'late_ask' => 1,
        'late_until' => 10,
        'waiver_max' => null,
        'waiver_month_max' => null,
        // When the due of the day is posted (also when the list of the day is opened).
        'job_time' => '06:00',
        'back_days_max' => 60,
        'ahead_days' => 365,
        'rows_max' => 300,
        'waiver_days' => 30,
        'waiver_month_dues' => 3,
        'late_per_page' => 50,
        'sms_batch' => 60,
        // An SMS that could not go for so many hours is left out.
        'sms_late_hours' => 20,
    ],

    // The checked store of farming knowledge (M27.03, batch 25). The first four are changed at /admin/farm_knowledge/settings.
    'farm_knowledge' => [
        // Checked again after so many months; the admins hear of it so many days before the day.
        'check_months' => 12,
        'remind_days' => 30,
        'photos_max' => 6,
        // "Something is wrong here", so many a day from one business.
        'reports_a_day' => 5,
        'per_page' => 20,
        'panel_page' => 12,
        'photo_side' => 1200,
        'photo_small' => 240,
        'photo_kb' => 8192,
        'treatments_max' => 8,
        'sources_max' => 6,
        // Reports that were looked at are deleted after so many months.
        'report_months' => 12,
        'job_time' => '07:10',
    ],

    // Zakat (M13.19, batch 26), read by App\Modules\Zakat\Support\ZakatSettings, which has the defaults of the other keys. Source: Prothom Alo,
    // 15 March 2024, Shaykh Muhammad Usman Gani; muslimbangla.com article 1136 (both looked up on 23 December 2026). To be confirmed by a scholar
    // (Plan G10): until the admin writes the name and the day at /admin/zakat/settings every sheet says that nobody has. No price of gold or silver here.
    'zakat' => [
        // Hundredths of a bhori: 7.5 bhori (87.48 g) of gold, 52.5 bhori (612.36 g) of silver.
        'nisab' => ['gold' => 750, 'silver' => 5250],
        // Hundredths of a percent: when a lunar year is over, and by a solar year.
        'rates' => ['lunar' => 250, 'solar' => 258],
        // Days until the reminder of the next year.
        'year_days' => 354,
    ],

    // Questions to a farm expert and pictures of crops (M27.01, M27.04, batch 25): starting values of /admin/farm_cases/settings, read by
    // App\Modules\FarmCases\Support\CaseSettings. New questions are taken only when "open" is on and somebody holds the role of the farm expert.
    'farm_cases' => [
        'open' => 0,
        'open_max' => 3,
        'per_month' => 10,
        'answer_hours' => 48,
        'outcome_days' => 14,
        'quiet_days' => 30,
        'keep_photo_months' => 12,
        'photo_keep_days' => 180,
        'photo_per_day' => 20,
    ],

    // Crop alerts (M28.02, batch 25), read by App\Modules\CropAlerts\Support\AlertSettings, which has the defaults of every key: where a
    // business's own rules start (/panel/weather/alerts/settings), and the dangers. A danger without a task of the crop calendar: for which
    // crops (keys or groups; none = all), in which stage (running, ready, drying, seedbed, flowering), on which warnings of the forecast (the
    // limits of those are at /admin/weather), looked at so many days ahead, told again after so many days. The first rule that names a storm for
    // a crop counts. Only weather and "have a look": never a medicine. An agronomist has to confirm the list.
    'crop_alerts' => [
        'hour' => 18,
        'ahead' => 3,
        'late_days' => 3,
        'sms' => 0,
        'sms_day' => 2,
        'sms_month' => 30,
        // Ready to cut: harvesting, or the planned end is so many days away; lies to dry: harvested in so many days.
        'ready_days' => 7,
        'dry_days' => 4,
        // Rice may be in flower between so many days before its planned end.
        'flowering' => [20, 40],
        'dangers' => [
            'harvest_rain' => ['when' => 'ready', 'warnings' => ['storm', 'heavy_rain'], 'ahead' => 3],
            'drying_rain' => ['when' => 'drying', 'groups' => ['rice', 'grain', 'pulse', 'oilseed', 'spice', 'fibre'], 'warnings' => ['storm', 'heavy_rain'], 'work' => 'drying', 'ahead' => 2],
            'storm' => ['when' => 'running', 'warnings' => ['storm'], 'ahead' => 2],
            'cold' => ['when' => 'running', 'crops' => ['potato', 'tomato'], 'warnings' => ['cold', 'fog'], 'ahead' => 2, 'again_days' => 3],
            'seedbed_cold' => ['when' => 'seedbed', 'crops' => ['rice'], 'seasons' => ['rabi'], 'warnings' => ['cold'], 'ahead' => 2, 'again_days' => 3],
            'heat_flower' => ['when' => 'flowering', 'crops' => ['rice'], 'warnings' => ['heat'], 'ahead' => 2, 'again_days' => 3],
        ],
    ],

    // Reminders to the customers of a salon (M42.06, batch 26), read by App\Modules\SalonReminders\Support\ReminderSettings, which has the
    // defaults of every key. The first three are where a business starts (/panel/salon_reminders/rules): SMS off, so many messages a day and a month.
    'salon_reminders' => [
        'sms' => 0,
        'sms_day' => 30,
        'sms_month' => 500,
        // Hours in which an SMS may go, and one message a customer in so many days besides those about a booking.
        'sms_from' => 9,
        'sms_until' => 21,
        'gap_days' => 7,
        // "Came back": so many days after a message.
        'back_days' => 14,
    ],

    // Reminders of a travel agency (M44.06, batch 28); read by App\Modules\TravelReminders\Support\ReminderSettings, which has the same values and a few more. SMS are
    // off at the start: they cost the business money. Each business sets the first block at /panel/travel_reminders/settings; days are before the day in question, 0 = not.
    'travel_reminders' => [
        // One notice a day in the app, on these days before a departure; papers that end within so many days are on the page.
        'notice' => 1, 'step_1' => 30, 'step_2' => 7, 'step_3' => 1, 'ending_days' => 60,
        // The agency makes the visa itself; days before departure and before an instalment on which the customer is told.
        'visa_ours' => 1, 'departure_days' => 3, 'papers_days' => 30, 'due_days' => 3,
        'sms' => 0, 'sms_day' => 50, 'sms_month' => 500,
        // Hours in which an SMS may go, and the hour of the notice.
        'sms_from' => 9, 'sms_until' => 21, 'notice_time' => '08:20',
    ],

    // SMS to customers of a laundry (M43.06, batch 27); read by App\Modules\LaundrySms\Support\ReadySettings, which has the same values and a few more. Off at the
    // start: it costs the business money. Each business sets the first five at /panel/laundry_sms/settings.
    'laundry_sms' => [
        'sms' => 0,
        'sms_day' => 50,
        'sms_month' => 1000,
        // Days after which clothes that nobody fetched are in the list again, two times at most; 0 = not.
        'first_days' => 7,
        'second_days' => 15,
        // Hours in which an SMS may go.
        'sms_from' => 9,
        'sms_until' => 21,
    ],

    // Depreciation of assets (M33.05, batch 25); read by App\Modules\Depreciation\Support\DepreciationSettings, which has the same values and a few more.
    // Month or year, the first year and the notice are set by each business at /panel/depreciation/settings.
    'depreciation' => [
        // Rates that are proposed, in hundredths of a percent a year. Source: PwC Worldwide Tax Summaries, Bangladesh (rates for the tax). The accountant decides.
        'proposals' => ['building' => 500, 'furniture' => 1000, 'machinery' => 1000, 'motor_vehicle' => 1000, 'vehicle_hire' => 2000, 'computer' => 2500, 'farm_machine' => 1000],
        // An expense of an asset within so many percent of its cost looks like its price.
        'price_near' => 10,
        // The notice about a period that is over: when, and only so many days after its last one.
        'news_time' => '09:10',
        'news_days' => 20,
    ],

    // The weather (M28, batch 25). The service, its key and all switches are set at /admin/weather; nothing is asked until a key is there.
    'weather' => [
        // Where the forecast of a place is asked for: the point of the upazila, else of the district (M03.08), else this one: the district
        // town, to about a kilometre. Used for nothing else.
        'district_points' => [
            'dhaka' => [23.81, 90.41], 'faridpur' => [23.61, 89.84], 'gazipur' => [24.00, 90.42], 'gopalganj' => [23.01, 89.83], 'kishoreganj' => [24.44, 90.78], 'madaripur' => [23.17, 90.20],
            'manikganj' => [23.86, 90.00], 'munshiganj' => [23.54, 90.53], 'narayanganj' => [23.62, 90.50], 'narsingdi' => [23.92, 90.72], 'rajbari' => [23.76, 89.64], 'shariatpur' => [23.21, 90.35],
            'tangail' => [24.25, 89.92], 'bandarban' => [22.20, 92.22], 'brahmanbaria' => [23.96, 91.11], 'chandpur' => [23.23, 90.66], 'chattogram' => [22.34, 91.82], 'coxsbazar' => [21.44, 91.98],
            'cumilla' => [23.46, 91.18], 'feni' => [23.02, 91.40], 'khagrachhari' => [23.11, 91.98], 'lakshmipur' => [22.94, 90.84], 'noakhali' => [22.87, 91.10], 'rangamati' => [22.65, 92.17],
            'bogura' => [24.85, 89.37], 'joypurhat' => [25.10, 89.02], 'naogaon' => [24.80, 88.94], 'natore' => [24.41, 88.98], 'chapainawabganj' => [24.60, 88.27], 'pabna' => [24.00, 89.24],
            'rajshahi' => [24.37, 88.60], 'sirajganj' => [24.45, 89.70], 'bagerhat' => [22.66, 89.79], 'chuadanga' => [23.64, 88.85], 'jashore' => [23.17, 89.21], 'jhenaidah' => [23.54, 89.17],
            'khulna' => [22.82, 89.55], 'kushtia' => [23.90, 89.12], 'magura' => [23.49, 89.42], 'meherpur' => [23.76, 88.63], 'narail' => [23.17, 89.50], 'satkhira' => [22.72, 89.07],
            'barguna' => [22.16, 90.12], 'barishal' => [22.70, 90.37], 'bhola' => [22.69, 90.65], 'jhalokati' => [22.64, 90.20], 'patuakhali' => [22.36, 90.33], 'pirojpur' => [22.58, 89.97],
            'habiganj' => [24.38, 91.41], 'moulvibazar' => [24.48, 91.77], 'sunamganj' => [25.07, 91.40], 'sylhet' => [24.89, 91.87], 'dinajpur' => [25.63, 88.64], 'gaibandha' => [25.33, 89.54],
            'kurigram' => [25.81, 89.64], 'lalmonirhat' => [25.91, 89.45], 'nilphamari' => [25.93, 88.86], 'panchagarh' => [26.34, 88.55], 'rangpur' => [25.75, 89.25], 'thakurgaon' => [26.03, 88.46],
            'jamalpur' => [24.92, 89.95], 'mymensingh' => [24.75, 90.41], 'netrokona' => [24.88, 90.73], 'sherpur' => [25.02, 90.02],
        ],
    ],

    // Giving a rented vehicle and taking it back (M39.02, batch 24). The first four are only where a business's own rules start
    // (/panel/rental_handovers/settings); read by App\Modules\RentalHandovers\Support\HandoverSettings, which has the defaults of the other keys.
    'rental_handovers' => [
        // Things that are looked at on both sides; names are in the language files.
        'things' => ['spare_wheel', 'jack', 'tools', 'papers', 'first_aid', 'mats', 'ac', 'horn', 'lights'],
        'own_things' => [],
        // Coming back so many minutes late costs nothing; what an eighth of a tank costs in paisa (null: typed each time).
        'grace_minutes' => 30,
        'fuel_eighth_paisa' => null,
        // Days back a handover can still be written.
        'back_days' => 31,
        // Pictures of one side; they go so many months after the vehicle came back, while money is open after the second number.
        'photos_max' => 12,
        'photo_kb' => 8192,
        'photo_side' => 1600,
        'photo_months' => 6,
        'photo_months_open' => 18,
        'job_time' => '03:40',
    ],

    // The account of each driver (M38.06, batch 24), read by App\Modules\DriverLedger\Support\LedgerSettings.
    'driver_ledger' => [
        // Ages of dues in days (the last column is what is older); over how many past days full deposits are counted.
        'ages' => [7, 30, 90],
        'full_days' => 30,
        // Days a driver sees of the own account.
        'own_days' => 90,
        // How often it can be opened for one driver in so many days; notes "does not match" of a driver a day.
        'opens' => 3,
        'opens_days' => 30,
        'notes_a_day' => 5,
        // Closed looks and settled notes are deleted after so many months, by the job of the night.
        'keep_months' => 12,
        'job_time' => '01:15',
    ],

    // Service booking (M81, batch 22): starting values of /admin/settings/services, read by App\Modules\ServiceCatalog\Support\ServiceSettings
    // (which holds the default of every key). The limits and the SMS start off: a limit needs a number first, an SMS costs HisabDali money.
    'services' => [
        // M81 New bookings are taken (0 = the pages stay, nobody can book).
        'open' => 1,
        // Minutes a provider has to answer; how far ahead a day can be picked; a slot begins at least so many hours from now.
        'confirm_minutes' => 30,
        'days_ahead' => 30,
        'lead_hours' => 2,
        'quantity_max' => 10,
        'slots' => ['09-11', '11-13', '14-16', '16-18', '18-20'],
        'warranty_days' => 7,
        'photos_max' => 5,
        // Bookings (M81.04, M81.05), read by App\Modules\ServiceBookings\Support\BookingRules, which has the defaults of every key.
        'booking' => [
            // Bookings of one person that are still ahead, and new ones in a day.
            'open_per_person' => 5,
            'per_day' => 10,
            // The minutes a provider has to answer count only between these hours of the day.
            'answer_from' => '08:00',
            'answer_to' => '22:00',
            // Pictures of what is wrong are deleted so many months after the day of the work.
            'photos_months' => 6,
            // The job itself (M81.06, batch 23): "on my way" at most so many hours before the slot; the buyer's start code shows so many minutes before it.
            'depart_hours' => 3,
            'code_minutes' => 60,
            // The buyer may say that nobody came so many minutes after the slot began, and has so many days to pick another time.
            'no_show_minutes' => 60,
            'pick_days' => 3,
            // Nobody wrote anything: a reminder so many hours after the slot's end, closed after so many days.
            'remind_hours' => 2,
            'close_days' => 3,
            // Days after the work in which the two still see each other's number; the warranty counts when it is longer.
            'contact_days' => 7,
            // Quotes (M81.07): lines of one, quotes of a job, and the most one can come to in paisa.
            'quote_lines' => 30,
            'quotes_max' => 20,
            'quote_most' => 1000000000,
        ],
        // Batch 23. What costs somebody money is off and has no number until the admin gives one (/admin/settings/services).
        'commission_on' => 0,
        'commission_percent' => null,
        'commission_base' => 'labour',
        'buyer_fee_on' => 0,
        'buyer_fee_paisa' => null,
        'job_fee_on' => 0,
        'job_fee_paisa' => null,
        'monthly_fee_on' => 0,
        'monthly_fee_paisa' => null,
        'cancel_fee_on' => 0,
        'cancel_free_hours' => 2,
        'cancel_paisa' => null,
        'visit_in_quote' => 0,
        'online_on' => 0,
        // Money of a bill paid online may go to the provider so many days after it was paid (0 = at once); a complaint holds it longer. Not on the form.
        'online_release_days' => 1,
        // Changing the time: how often a buyer may, and how many hours before the slot.
        'moves_max' => 2,
        'moves_hours' => 2,
        // Joining (M81.10): the verified mark and the skill check are needed; police clearance optional or required.
        'nid_needed' => 1,
        'skill_needed' => 1,
        'police_rule' => 'optional',
        // Checks of a provider (M81.10), read by App\Modules\ServiceProviders\Support\ProviderRules, which has the defaults of every key.
        'provider' => [
            // A police clearance counts so many months from its date; a newer one is asked for so many days before that, where it is needed.
            'police_months' => 12,
            'police_ask_days' => 30,
            // Who was let in before a rule became stricter has so many days to catch up, and hears of it so many days before the end.
            'grace_days' => 60,
            'grace_tell_days' => 14,
            // Days a picture and its number stay after a yes (police clearance, trade licence), and after a no.
            'keep_paper_days' => 30,
            'keep_refused_days' => 7,
        ],
        // Codes at the start and the end of a job (M81.06), and hours to answer a complaint (Plan 08: 2 days).
        'codes_on' => 1,
        'code_tries' => 5,
        'complaint_hours' => 48,
    ],

    // The verified mark (M80.13, batch 22): starting values of /admin/identity_checks/settings, read by
    // App\Modules\IdentityChecks\Support\IdentitySettings (which holds the default of every key, the sizes of the pictures too).
    'identity_checks' => [
        // New ones are taken in; so many tries of one person in 30 days; the answer within so many hours.
        'open' => 1,
        'tries' => 3,
        'answer_hours' => 48,
        // Days until the pictures go after a yes, and everything after a no or the end of a mark.
        'keep_verified_days' => 30,
        'keep_refused_days' => 7,
    ],

    // Packages of ads for shops and dealers (M80.12, batch 22): how many months can be bought at once. The switch, the reminder
    // and the hours of the lifts are settings of the admin (/admin/settings/ads), the packages with their prices stand in ad_packages.
    'ad_packages' => [
        'months' => [1, 3, 6, 12],
    ],

    // Membership of services (M81.16, batch 48), read by App\Modules\ServiceMembers\Support\MemberSettings (which has the default of every key). Where /admin/service_members/settings starts: off, no price.
    // Then the fixed ones: days an order waits for its money, days before the end the reminder goes, the highest percent a provider can type and the highest price in taka (guards against a slip of the finger).
    'service_members' => ['open' => 0, 'price_paisa' => null, 'months' => 12, 'no_fee' => 0, 'provider_off' => 0, 'order_days' => 7, 'remind_days' => 7, 'percent_max' => 50, 'price_max' => 1000000, 'months_max' => 36, 'per_page' => 25, 'job_time' => '09:10'],

    // Employees and attendance (M79.01, M79.02, batch 18). The first seven are only where a business's own rules start
    // (/panel/hr_settings); read by App\Modules\Hr\Support\HrSettings, which has the defaults of the other keys.
    'hr' => [
        'weekly_off' => ['fri'],
        // Days in which a past day can be changed; minutes late, and percent of the shift worked, that make it half a day; minutes after
        // the shift from which time is extra.
        'edit_days' => 7,
        'half_late_minutes' => 120,
        'half_work_percent' => 60,
        'over_after' => 30,
        // Employees mark themselves with their own login; with the number shown at the shop.
        'self_check' => 0,
        'self_code' => 1,
        'number_prefix' => 'E',
        'number_pad' => 4,
        'per_page' => 25,
        'photo_kb' => 6144,
        // The number at the shop: minutes it stands, wrong tries, minutes to wait after them.
        'code_minutes' => 5,
        'code_tries' => 5,
        'code_wait' => 15,
        // Hours after the shift in which "I am leaving" can still be pressed; the longest day.
        'open_hours' => 6,
        'longest_hours' => 20,
        'sheet_max' => 500,
    ],

    // Leave (M79.03, batch 19). The first three are only where a business's own rules start (/panel/hr_leave/settings), "kinds" what its
    // list of leave starts with (Labour Act 2006, read on secondary pages, not checked by a lawyer; names in lang hr_leave.start_kinds);
    // read by App\Modules\HrLeave\Support\LeaveSettings and LeaveKinds, which have the defaults of the other keys.
    'leave' => [
        'self_request' => 1,
        // More than is left: warn or refuse. A day marked "leave" without a leave written: with pay (1) or not (0).
        'over' => 'warn',
        'unnamed_paid' => 1,
        'kinds' => [
            'casual' => ['paid' => true, 'days_a_year' => 10, 'part_year' => true],
            'sick' => ['paid' => true, 'days_a_year' => 14, 'paper_after' => 2],
            // One day for every 18 days of work, after a year; kept up to 60 days (the law: 60 in a shop or office, 40 in a factory).
            'annual' => ['paid' => true, 'worked_days' => 18, 'after_months' => 12, 'carry' => true, 'carry_most' => 60],
            'maternity' => ['paid' => true, 'days_a_year' => 120, 'most_at_once' => 120, 'half_days' => false, 'count_off' => true],
            'unpaid' => ['paid' => false],
        ],
        // How long ago a leave may have begun, and how far ahead it may lie, in days.
        'back_days' => 120,
        'ahead_days' => 400,
        'waiting_max' => 5,
        'paper_kb' => 6144,
        'per_page' => 25,
    ],

    // Tax on salary, provident fund and gratuity (M79.10, batch 26), read by App\Modules\StaffFunds\Support\FundSettings, which has the
    // starting values of the other keys. Read on 23 December 2026: Labour Act 2006 with Act 43 of 2026 on bdlaws.minlaw.gov.bd (s. 2(10),
    // s. 14(3), s. 264); days to deposit the tax: mihcm.com. NO LAWYER OR ACCOUNTANT HAS LOOKED AT THEM. The tax rates themselves are no
    // config: they are years at /admin/salary_tax_years.
    'staff_funds' => [
        // Hundredths of a percent of the basic pay that s. 264 names; other values warn.
        'pf_law_bp' => [700, 800],
        'gratuity_law' => ['days' => 30, 'long_days' => 45, 'long_after' => 10],
        // Kept tax is deposited so many days after the month; of June: kept by the 20th within 7 days, later the next day.
        'deposit_days' => 14,
        'june_until' => 20,
        'june_days' => 7,
        'june_late_days' => 1,
        'news_days' => 3,
        'news_time' => '10:10',
    ],

    // Leaving a job: final settlement and certificates (M79.11, batch 26). "rules" are read of the Bangladesh Labour Act 2006 with the
    // amendment Act 43 of 2026 on bdlaws.minlaw.gov.bd (acts 952 and 1672) on 23 Dec 2026; NO LAWYER HAS LOOKED AT THEM (state to_confirm).
    // Each business may write its own days beside them (/panel/staff_leaving/settings). notice = days; years = from so many full years on,
    // days of pay for each full year; null = we do not know the figure: nothing is proposed, a person types the sum.
    // Read by App\Modules\StaffLeaving\Support\{LeavingSettings,LeavingRules}, which have the defaults of the other keys.
    'staff_leaving' => [
        'rules_state' => 'to_confirm',
        'rules_source' => 'bdlaws.minlaw.gov.bd, act 952 and act 1672',
        'rules_read_on' => '2026-12-23',
        'rules' => [
            'resigned' => ['section' => '27', 'notice_from' => 'worker', 'notice' => ['permanent_monthly' => 60, 'permanent_other' => 60, 'temporary_monthly' => 30, 'temporary_other' => 14], 'years' => [0 => 7, 3 => 15, 10 => 30], 'permanent_only' => true, 'gratuity' => true],
            'terminated' => ['section' => '26', 'notice_from' => 'business', 'notice' => ['permanent_monthly' => 120, 'permanent_other' => 60], 'years' => [0 => 30], 'permanent_only' => true, 'gratuity' => true],
            'no_work' => ['section' => '20', 'notice_from' => 'business', 'notice' => ['permanent_monthly' => 30, 'permanent_other' => 30], 'years' => [0 => 30], 'permanent_only' => false, 'gratuity' => true],
            'health' => ['section' => '22', 'notice_from' => null, 'notice' => [], 'years' => [0 => 30], 'permanent_only' => false, 'gratuity' => true],
            'misconduct' => ['section' => '23(3)', 'notice_from' => null, 'notice' => [], 'years' => [0 => 15], 'permanent_only' => false, 'gratuity' => false],
            'died' => ['section' => '19', 'notice_from' => null, 'notice' => [], 'years' => [0 => null], 'permanent_only' => false, 'gratuity' => true],
            'retired' => ['section' => '2(10)', 'notice_from' => null, 'notice' => [], 'years' => [], 'permanent_only' => false, 'gratuity' => true],
            'contract_over' => ['section' => '2(10)', 'notice_from' => null, 'notice' => [], 'years' => [], 'permanent_only' => false, 'gratuity' => true],
            'agreed' => ['section' => '2(10)', 'notice_from' => null, 'notice' => [], 'years' => [], 'permanent_only' => false, 'gratuity' => true],
        ],
        // Working days after the last day in which everything is to be paid (section 30).
        'pay_within_days' => 30,
        'job_time' => '08:40',
    ],

    // Advances and pay of employees (M79.06, M79.09, batch 19). The first three are only where a business's own rules start
    // (/panel/staff_advances/settings); read by App\Modules\StaffMoney\Support\StaffMoneySettings, which has the defaults of the other keys.
    'staff_money' => [
        // Employees ask for an advance with their own login.
        'self_ask' => 0,
        // Most that somebody may have out, percent of a month's pay (0 = no limit), and whether more is refused or only said.
        'limit_percent' => 100,
        'over' => 'warn',
        'months_max' => 60,
        'people_max' => 300,
        'waiting_max' => 2,
        'per_page' => 25,
    ],

    // Salary, payslips and bonuses (M79.04 to M79.08, batch 19). Only values to start with, each business sets its own
    // (/panel/payroll_settings). They follow what we read of the Bangladesh Labour Act 2006 and Rules 2015; no lawyer has looked at them.
    'payroll' => [
        // A day away costs the month's pay divided by: calendar (days of the month), thirty, working (working days), none.
        'absence_by' => 'calendar',
        'cut_from' => 'gross',
        'cut_half' => 1,
        // So many late days cost one day; 0 = never.
        'late_days' => 0,
        // A working day nobody marked: paid (with a warning) or absent.
        'not_marked' => 'paid',
        // An hour of overtime: basic / 208, twice (hundredths).
        'day_hours' => 8,
        'month_hours' => 208,
        'over_times' => 200,
        // Percent of the pay, 0 = no limit; taka a month, 0 = no warning.
        'fine_max_percent' => 10,
        'minimum_taka' => 0,
        // Bonus: months in the job; percent of the basic a festival bonus is warned about.
        'bonus_min_months' => 12,
        'festival_max_percent' => 100,
        // Who checked a sheet does not approve it while somebody else could; working days in which to pay.
        'two_people' => 1,
        'pay_within_days' => 7,
        'accounts' => ['wages' => '5140', 'payable' => '2020', 'advance' => '1110'],
        'max_taka' => 10000000,
        'per_page' => 24,
        // Employees in one entry of the books (three lines each); SMS sent at one press.
        'entry_people' => 150,
        'sms_batch' => 100,
    ],

    // Commission on online sales (M18, batch 14). The first seven are only where the admin's own settings start
    // (/admin/commission/settings); everything that costs a seller money starts off.
    'commission' => [
        'enabled' => false,
        // VAT on the commission, and tax at source of the price of the goods, percent.
        'vat_percent' => '0',
        'tax_percent' => '0',
        // Taka a seller may owe (0 = no limit), the percent of it at which they are warned, and the days over it before their
        // products are not shown.
        'due_limit' => 2000,
        'warn_percent' => 80,
        'limit_days' => 3,
        // Days to pay a monthly invoice, and how many days before the end the seller hears of it again.
        'pay_days' => 7,
        'remind_days' => 2,
        // Invoice numbers: CI-26-000001. When the daily job runs (Asia/Dhaka).
        'number_prefix' => 'CI',
        'number_pad' => 6,
        'job_time' => '01:10',
        'per_page' => 25,
        // An admin's reason, characters (least, most), and the most extra time given at once, days.
        'reason' => [3, 200],
        'extra_days_max' => 90,
    ],

    // Market prices (M29.01, batch 25): the class of a service that gives prices (Support\Sources\PriceSource); none is built in.
    'market_prices' => ['source' => null],

    // A salon or parlour (M42, batch 26). "defaults" is where a salon's own settings start (businesses.settings "salon",
    // App\Modules\SalonServices\Support\SalonSettings); the hours of the week start at 10:00 to 20:00 every day. The rest is fixed.
    'salon' => [
        'defaults' => [
            // Minutes between two starting times, days one can book ahead, minutes late before a visit counts as "did not come",
            // chairs in use at one time (0 = not limited).
            'slot_minutes' => 15,
            'ahead_days' => 30,
            'grace_minutes' => 15,
            'chairs' => 0,
            // M42.05: cosmetics a service uses up, when a bill is written: ask, auto (by itself) or off.
            'supplies' => 'ask',
        ],
        'kinds' => ['hair', 'beard', 'face', 'skin', 'nails', 'makeup', 'bridal', 'massage', 'henna', 'other'],
        'for_whom' => ['women', 'men', 'children', 'all'],
        // Minutes a service can take, services in one package (least, most).
        'minutes' => [5, 720],
        'package_parts' => [2, 20],
        'slot_choices' => [5, 10, 15, 20, 30, 60],
        'per_page' => 50,
        // The list to start from ("নমুনা তালিকা থেকে নিন"): names and usual minutes, never a price.
        'samples' => [
            'haircut_men' => ['bn' => 'চুল কাটা (পুরুষ)', 'en' => 'Hair cut (men)', 'kind' => 'hair', 'for' => 'men', 'minutes' => 30],
            'haircut_women' => ['bn' => 'চুল কাটা (নারী)', 'en' => 'Hair cut (women)', 'kind' => 'hair', 'for' => 'women', 'minutes' => 40],
            'haircut_child' => ['bn' => 'বাচ্চার চুল কাটা', 'en' => 'Hair cut (children)', 'kind' => 'hair', 'for' => 'children', 'minutes' => 25],
            'hair_colour' => ['bn' => 'চুল রং করা', 'en' => 'Hair colour', 'kind' => 'hair', 'for' => 'all', 'minutes' => 90],
            'hair_wash' => ['bn' => 'চুল ধোয়া ও শুকানো', 'en' => 'Hair wash and dry', 'kind' => 'hair', 'for' => 'all', 'minutes' => 20],
            'hair_spa' => ['bn' => 'হেয়ার স্পা', 'en' => 'Hair spa', 'kind' => 'hair', 'for' => 'all', 'minutes' => 60],
            'hair_rebond' => ['bn' => 'চুল রিবন্ডিং', 'en' => 'Hair rebonding', 'kind' => 'hair', 'for' => 'women', 'minutes' => 240],
            'shave' => ['bn' => 'শেভ', 'en' => 'Shave', 'kind' => 'beard', 'for' => 'men', 'minutes' => 15],
            'beard_trim' => ['bn' => 'দাড়ি ছাঁটা', 'en' => 'Beard trim', 'kind' => 'beard', 'for' => 'men', 'minutes' => 15],
            'facial' => ['bn' => 'ফেসিয়াল', 'en' => 'Facial', 'kind' => 'face', 'for' => 'all', 'minutes' => 60],
            'face_clean' => ['bn' => 'মুখ পরিষ্কার', 'en' => 'Face clean-up', 'kind' => 'face', 'for' => 'all', 'minutes' => 30],
            'eyebrow' => ['bn' => 'ভ্রু প্লাক', 'en' => 'Eyebrow threading', 'kind' => 'face', 'for' => 'women', 'minutes' => 10],
            'waxing' => ['bn' => 'ওয়াক্সিং', 'en' => 'Waxing', 'kind' => 'skin', 'for' => 'women', 'minutes' => 45],
            'manicure' => ['bn' => 'ম্যানিকিউর', 'en' => 'Manicure', 'kind' => 'nails', 'for' => 'women', 'minutes' => 40],
            'pedicure' => ['bn' => 'পেডিকিউর', 'en' => 'Pedicure', 'kind' => 'nails', 'for' => 'women', 'minutes' => 45],
            'party_makeup' => ['bn' => 'পার্টি মেকআপ', 'en' => 'Party make-up', 'kind' => 'makeup', 'for' => 'women', 'minutes' => 60],
            'saree' => ['bn' => 'শাড়ি পরানো', 'en' => 'Draping a saree', 'kind' => 'makeup', 'for' => 'women', 'minutes' => 20],
            'head_massage' => ['bn' => 'মাথা মালিশ', 'en' => 'Head massage', 'kind' => 'massage', 'for' => 'all', 'minutes' => 20],
            'mehedi' => ['bn' => 'হাতে মেহেদি', 'en' => 'Henna on hands', 'kind' => 'henna', 'for' => 'women', 'minutes' => 60],
        ],
    ],

    /*
    | M43 The laundry (batch 27). defaults: what each laundry can set for itself (App\Modules\LaundryPrices\Support\LaundrySettings);
    | the parts of the laundry add their own keys. Everything that costs a customer money starts empty.
    */
    'laundry' => [
        'defaults' => [
            // M43.02: rules of the express charge, closed days of the week (0 = Sunday), the hour clothes are ready, terms on the
            // receipt in the owner's own words, months that pictures stay after the clothes were given back.
            'express_rules' => [],
            'closed_days' => [],
            'ready_hour' => '18:00',
            'terms' => '',
            'photo_months' => 3,
            'items' => [],
            // M43.03: steps of the work in the laundry's own order (of marks, wash, dry, iron, pack), days after which clothes that
            // are ready count as not collected. M43.04: months the address and mobile stay on a trip that is over.
            'work_steps' => ['wash', 'iron', 'pack'],
            'uncollected_days' => 7,
            'trip_keep_months' => 6,
            // M43.05: the laundry's own rule for clothes that cannot be found or were spoilt, none at the start: at most so many times
            // the price of the work; rows of months (up to this age) and percent of what they were worth.
            'claim_times' => null,
            'claim_ages' => [],
        ],
        // M43.03, M43.04 (LaundryWork, LaundryTrips): hours of the line in the morning (from, before), orders on one part of the board,
        // least and most of what is set, stops of one person a day, days a trip can be planned ahead.
        'news_hours' => [8, 12],
        'board_max' => 60,
        'uncollected_range' => [1, 90],
        'trip_keep_range' => [1, 24],
        'trip_stops_max' => 60,
        'trip_ahead' => 60,
        'areas_max' => 100,
        // M43.05 (LaundryClaims): most times the price of the work, rows by age, months a picture stays after a claim is closed.
        'claim_times_max' => 100,
        'claim_ages_max' => 5,
        'claim_photo_months' => 12,
        // Limits (least, most).
        'garment_pieces' => [1, 20],
        'work_days' => [0, 60],
        'garments_max' => 300,
        'works_max' => 12,
        'express_rules_max' => 5,
        'express_hours' => [1, 168],
        'photo_months_range' => [1, 24],
        'terms_max' => 1500,
        'lines_max' => 40,
        'pieces_max' => 300,
        'kilo_max' => 500,
        'due_days_max' => 90,
        'photos' => 5,
        'photo_side' => 1280,
        'per_page' => 30,
        // Names to start from ("নমুনা তালিকা থেকে নিন"), never a price. pieces: tags for one of it.
        'garments' => [
            'shirt' => ['bn' => 'শার্ট', 'en' => 'Shirt', 'pieces' => 1],
            'tshirt' => ['bn' => 'টি-শার্ট', 'en' => 'T-shirt', 'pieces' => 1],
            'pant' => ['bn' => 'প্যান্ট', 'en' => 'Trousers', 'pieces' => 1],
            'panjabi' => ['bn' => 'পাঞ্জাবি', 'en' => 'Panjabi', 'pieces' => 1],
            'pajama' => ['bn' => 'পায়জামা', 'en' => 'Pajama', 'pieces' => 1],
            'lungi' => ['bn' => 'লুঙ্গি', 'en' => 'Lungi', 'pieces' => 1],
            'saree' => ['bn' => 'শাড়ি', 'en' => 'Saree', 'pieces' => 1],
            'blouse' => ['bn' => 'ব্লাউজ', 'en' => 'Blouse', 'pieces' => 1],
            'salwar_kameez' => ['bn' => 'সালোয়ার কামিজ', 'en' => 'Salwar kameez', 'pieces' => 2],
            'orna' => ['bn' => 'ওড়না', 'en' => 'Orna', 'pieces' => 1],
            'borka' => ['bn' => 'বোরকা', 'en' => 'Borka', 'pieces' => 1],
            'school_uniform' => ['bn' => 'স্কুল ড্রেস', 'en' => 'School uniform', 'pieces' => 2],
            'suit' => ['bn' => 'স্যুট', 'en' => 'Suit', 'pieces' => 2],
            'coat' => ['bn' => 'কোট', 'en' => 'Coat', 'pieces' => 1],
            'sherwani' => ['bn' => 'শেরওয়ানি', 'en' => 'Sherwani', 'pieces' => 1],
            'sweater' => ['bn' => 'সোয়েটার', 'en' => 'Sweater', 'pieces' => 1],
            'jacket' => ['bn' => 'জ্যাকেট', 'en' => 'Jacket', 'pieces' => 1],
            'shawl' => ['bn' => 'শাল', 'en' => 'Shawl', 'pieces' => 1],
            'towel' => ['bn' => 'তোয়ালে', 'en' => 'Towel', 'pieces' => 1],
            'bedsheet' => ['bn' => 'বিছানার চাদর', 'en' => 'Bed sheet', 'pieces' => 1],
            'pillow_cover' => ['bn' => 'বালিশের কভার', 'en' => 'Pillow cover', 'pieces' => 1],
            'blanket' => ['bn' => 'কম্বল', 'en' => 'Blanket', 'pieces' => 1],
            'quilt' => ['bn' => 'লেপ', 'en' => 'Quilt', 'pieces' => 1],
            'curtain' => ['bn' => 'পর্দা', 'en' => 'Curtain', 'pieces' => 1],
        ],
        'works' => [
            'wash' => ['bn' => 'ধোয়া', 'en' => 'Wash', 'unit' => 'piece', 'days' => 2],
            'iron' => ['bn' => 'ইস্ত্রি', 'en' => 'Iron', 'unit' => 'piece', 'days' => 1],
            'wash_iron' => ['bn' => 'ধোয়া ও ইস্ত্রি', 'en' => 'Wash and iron', 'unit' => 'piece', 'days' => 2],
            'dry_wash' => ['bn' => 'ড্রাই ওয়াশ', 'en' => 'Dry wash', 'unit' => 'piece', 'days' => 3],
            'wash_kilo' => ['bn' => 'কেজি হিসাবে ধোয়া', 'en' => 'Wash by the kilo', 'unit' => 'kg', 'days' => 2],
        ],
    ],

    // Bookings and instalments of a travel agency (M44.03, batch 27), read by App\Modules\TravelBookings\Support\BookingSettings: limits, no figure of money.
    'travel_bookings' => [
        'max_people' => 60,
        'max_dues' => 36,
        'ahead_days' => 1100,
        'due_soon_days' => 7,
        'months' => 6,
        'notice_time' => '08:10',
    ],

    // Air tickets (M44.04, batch 27): travellers on one form, and how many days ahead the list "travelling soon" looks.
    'air_tickets' => ['max_rows' => 9, 'soon_days' => 7],

    // A travel agency (M44, batch 27). "defaults" is where an agency's own settings start (businesses.settings "travel",
    // App\Modules\TravelPackages\Support\TravelSettings). None of the figures is a rule of the software: they only warn.
    'travel' => [
        'defaults' => [
            // Numbers and last days of the agency's registrations: written by the agency itself.
            'agency_no' => null, 'agency_until' => null, 'tour_no' => null, 'tour_until' => null, 'hajj_no' => null, 'hajj_until' => null, 'umrah_no' => null, 'umrah_until' => null,
            // Passport: months it has to be valid after the day of departure (blog.wego.com, not an official source: to be confirmed).
            'passport_months' => 6,
            // Vaccine: days before departure; years a certificate counts, of a conjugate vaccine and of any other
            // (moh.gov.sa, health rules for Umrah 1447H/2026: to be confirmed).
            'vaccine_days' => 10,
            'vaccine_years' => 5,
            'vaccine_years_other' => 3,
            // Months after the last journey when papers and numbers of a traveller come on the list to be deleted.
            'keep_months' => 12,
            // Bookings (M44.03): income by itself when a group leaves; one notice a day about instalments, and so many days before one is due.
            'booking_income_auto' => true,
            'booking_notice' => true,
            'booking_remind_days' => 0,
        ],
        // Least and most of what an agency sets.
        'ranges' => ['passport_months' => [0, 24], 'vaccine_days' => [0, 60], 'vaccine_years' => [1, 10], 'vaccine_years_other' => [1, 10], 'keep_months' => [1, 60]],
        'days' => [1, 365],
        'seats' => [1, 2000],
        'max_prices' => 20,
        'max_lines' => 30,
        // M44.06 (batch 28): a group comes together at most so many days before it leaves.
        'gather_before' => 10,
        'per_page' => 20,
    ],

    // Batch 29 (M47.04): the team of a freelancer (FreeTeam\Support\TeamSettings). No rate is proposed. The most of an hour and of a sum are in taka.
    'free_team' => ['per_page' => 30, 'pay_max' => 100, 'rows_on_page' => 30, 'max_hour' => 100000, 'max_sum' => 100000000],
    // Batch 31 (M51.01, M51.02): people and gifts of a club (ClubPeople\Support\ClubSettings). home = names of the own country, which is no country of a donor from abroad.
    'club' => ['per_page' => 50, 'sheet_max' => 100, 'pick_max' => 300, 'parts_max' => 12, 'report_days' => 30, 'renew_months' => 6, 'papers' => ['thermal80', 'a5'], 'home' => ['বাংলাদেশ', 'bangladesh', 'bd', 'bangla desh']],

    // Batch 46 (M83.01, M83.03): App\Modules\MedGoods\Support\MedSettings. Batch and expiry on the receipt start off.
    'med_goods' => ['paste_max' => 500, 'pack_max' => 1000, 'search_most' => 30, 'brands_most' => 20, 'receipt_lots' => false],
    // Batch 30 (M48.02): donations of a mosque (MosqueDonations\Support\DonationSettings). Fewer names than counters_wanted under a counted box are asked back once.
    'mosque_donations' => ['per_page' => 50, 'sheet_max' => 100, 'pick_max' => 300, 'boxes_max' => 20, 'counters_wanted' => 2, 'counters_max' => 4, 'papers' => ['thermal80', 'a5']],
    // Batch 30 (M48.03): pay at a mosque without M79 (MosquePay\Support\PaySettings). No pay is proposed. The most of a month is in taka; grades_hint false = no hint on grades.
    'mosque_pay' => ['per_page' => 30, 'pay_max' => 100, 'rows_on_page' => 36, 'max_month' => 1000000, 'months_back' => 24, 'grades_hint' => true],
    // Batch 30 (M48.07): assets and waqf land of a mosque (MosqueAssets\Support\AssetsSettings). max_sum in taka; look_months: a thing not looked at for so long is told on the page.
    'mosque_assets' => ['per_page' => 50, 'look_max' => 300, 'incomes_on_page' => 12, 'max_sum' => 100000000, 'look_months' => 12],
    // Batch 29 (M47.05): renewals of clients (FreeRenewals\Support\RenewalSettings). Words of the kinds: lang free_renewals.kinds. The days of the reminder are a setting of the business (freelance.defaults).
    'free_renewals' => [
        'kinds' => ['domain', 'hosting', 'ssl', 'email', 'maintenance', 'software', 'other'],
        // The first view: over, or over within so many days.
        'soon_days' => 60,
        'per_page' => 30,
        'max_months' => 120,
        'max_days' => 365,
        'max_steps' => 6,
        // Something that ended longer ago gets no notice.
        'ended_catch_up_days' => 30,
        'notice_time' => '08:35',
    ],

    // A freelancer or an IT agency (M47, batch 29). "defaults" are the starting values a business may change (businesses.settings
    // "freelance", FreeProjects\Support\FreeSettings); the rest are fixed limits. Each part of M47 adds its own keys.
    'freelance' => [
        'defaults' => [
            // M47.01 (FreeProjects, FreeTime): a member sees only his or her own projects; hours are approved before they come on an invoice; round_minutes: none (0), 5, 15 or 30, up, on the invoice only.
            'own_projects' => false,
            'approve_first' => false,
            'round_minutes' => 0,
            // M47.06: what the tax adviser said, in words; nothing follows from it.
            'adviser_words' => null,
            'adviser_name' => null,
            'adviser_on' => null,
            // M47.02 (FreeInvoices): days until an invoice is due; how to pay, in the business's own words, on papers in Bangla and in English; one notice in the app the day after it was due.
            'invoice_due_days' => 15,
            'invoice_pay_bn' => null,
            'invoice_pay_en' => null,
            'invoice_late_notice' => true,
            // M47.05 (FreeRenewals): told in the app so many days before the last day of a domain or hosting, and when it is over.
            'renewal_notice' => true,
            'renewal_days' => [30, 7, 1],
        ],
        // M47.02: when the notice of late invoices goes, and how many days back a missed one is still told.
        'late_time' => '09:10',
        'late_back_days' => 7,
        // Code => sign; all with 2 places.
        'currencies' => ['BDT' => '৳', 'USD' => '$', 'EUR' => '€', 'GBP' => '£', 'AUD' => 'A$', 'CAD' => 'C$'],
        // M47.03 (FreeMoney): names of wallets to choose from; another name may be typed. No key and no link to them.
        'wallet_names' => ['Upwork', 'Fiverr', 'Freelancer.com', 'Payoneer', 'Wise'],
        // Where a project came from. Names in lang free_projects.sources.
        'sources' => ['direct', 'upwork', 'fiverr', 'other'],
        'round_minutes' => [0, 5, 15, 30],
        // A clock that runs longer is asked about and never counted by itself.
        'clock_hours' => 12,
        // How far back a member may write hours.
        'time_back_days' => 60,
        'milestones_max' => 60, 'people_max' => 30,
        'per_page' => 20,
    ],

    // Batch 28 (M45): a contractor. "defaults" are the starting values of what a contractor sets for itself (businesses.settings
    // "contractor", ConProjects\Support\ProjectSettings); the rest are fixed limits. Each part of M45 adds its own keys.
    // Running bills of a contractor (M45.05, batch 28): pieces of work on one bill, rows on a page, when the notices go, and the second time a guarantee is told, in days before its end.
    'con_bills' => ['max_lines' => 30, 'per_page' => 25, 'job_time' => '08:40', 'last_step_days' => 7],
    'contractor' => [
        'defaults' => [
            // M45.01: a member sees only the sites he or she looks after; points the cost may be ahead of the work before the page says so.
            'own_sites' => false,
            'progress_warn' => 10,
            // M45.04 (ConMaterials): goods sent to a site count as used the same moment.
            'materials_used_at_once' => false,
            // M45.05 (ConBills): what a client takes off as VAT and income tax: apart, cost, or null while the accountant has not decided; days before a guarantee ends; notices in the app.
            'bill_vat_as' => null,
            'bill_tax_as' => null,
            'guarantee_days' => 30,
            'security_notice' => true,
        ],
        // M45.02 (ConCosts): what the time of a hired machine is counted in; suppliers and items in a picker. M45.04: rows on a form of goods.
        'machine_per' => ['hour', 'day', 'trip', 'month'],
        'material_rows' => 6,
        'material_rows_max' => 40,
        'items_max' => 500,
        // M45.05 is App\Modules\ConBills\Support\BillSettings (con_bills below).
        // Least and most of what a contractor sets.
        'ranges' => ['progress_warn' => [1, 50]],
        'defects_months' => [1, 60],
        'retention_percent' => [0, 50],
        'per_page' => 20,
    ],

    // A printing press (M46, batch 28). "defaults" is where a press's own settings start (businesses.settings "press",
    // App\Modules\PressRates\Support\PressSettings): what it earns and pays is empty until the press writes it. The gap
    // between two pieces and the rounding are only starting values. "samples" are names and sizes, never a price.
    'press' => [
        'defaults' => ['profit_bp' => null, 'round_paisa' => 100, 'labour_job_paisa' => null, 'labour_hour_paisa' => null, 'gap' => '0.125', 'full_thousand' => false, 'day_notice' => true, 'item_id' => null,
            // Batch 29 (M46.03): consent to a proof, advance and delivery. No percent of advance is proposed.
            'proof_check' => 'ask', 'proof_late_days' => 2, 'delivery_late_days' => 1, 'advance_bp' => null, 'advance_warn' => false, 'ask_due' => true],
        // Batch 29 (M46.03): the usual steps a press can take over with one press. 'proof' = the customer has to agree first.
        'steps_max' => 30, 'job_steps_max' => 20, 'delivery_back_days' => 60, 'delivery_days' => 7,
        'steps' => [
            ['bn' => 'ডিজাইন', 'en' => 'Design'],
            ['bn' => 'প্রুফ', 'en' => 'Proof'],
            ['bn' => 'প্লেট', 'en' => 'Plates', 'proof' => true],
            ['bn' => 'ছাপা', 'en' => 'Printing', 'proof' => true],
            ['bn' => 'ল্যামিনেশন বা বাঁধাই', 'en' => 'Lamination or binding'],
            ['bn' => 'কাটিং', 'en' => 'Cutting'],
            ['bn' => 'প্যাকিং', 'en' => 'Packing'],
        ],
        'papers_max' => 200, 'machines_max' => 30, 'finishes_max' => 60,
        // M46.04 (batch 29): units of ink, plates and chemicals, and names to choose from (no price, no amount).
        'goods_units' => ['kg', 'litre', 'piece'],
        'goods_samples' => [
            'ink' => ['unit' => 'kg', 'bn' => ['কালো কালি', 'সায়ান কালি', 'ম্যাজেন্টা কালি', 'হলুদ কালি', 'লাল কালি', 'সবুজ কালি'], 'en' => ['Black ink', 'Cyan ink', 'Magenta ink', 'Yellow ink', 'Red ink', 'Green ink']],
            'plate' => ['unit' => 'piece', 'bn' => ['পিএস প্লেট', 'সিটিপি প্লেট'], 'en' => ['PS plate', 'CTP plate']],
            'chemical' => ['unit' => 'litre', 'bn' => ['ফাউন্টেন সলিউশন', 'প্লেট ডেভেলপার', 'রোলার ওয়াশ', 'আঠা'], 'en' => ['Fountain solution', 'Plate developer', 'Roller wash', 'Glue']],
        ],
        // Goods with a box of their own on the form of what was used; the others stand behind one more press.
        'use_rows' => 12, 'use_rows_max' => 200,
        // M46.05 (batch 29): work given outside, beside the works of the press's own price list; rows of one paper.
        'outside_kinds' => [
            'lamination' => ['bn' => 'ল্যামিনেশন', 'en' => 'Lamination'],
            'binding' => ['bn' => 'বাঁধাই', 'en' => 'Binding'],
            'plate' => ['bn' => 'প্লেট বানানো', 'en' => 'Making plates'],
            'die' => ['bn' => 'ডাই কাটিং', 'en' => 'Die cutting'],
            'screen' => ['bn' => 'স্ক্রিন প্রিন্ট', 'en' => 'Screen printing'],
            'number' => ['bn' => 'নম্বরিং', 'en' => 'Numbering'],
            'print' => ['bn' => 'ছাপা', 'en' => 'Printing'],
        ],
        'outside_rows' => 6,
        'ream' => 500,
        'side_max' => 120,
        'gap_max' => 2,
        'round_steps' => [1, 100, 500, 1000, 5000, 10000],
        'cuts_max' => 6,
        'quantities' => 3,
        'quantity_max' => 10000000,
        'pages_max' => 3000, 'leaves_max' => 1000, 'copies_max' => 10, 'colours_max' => 8,
        'finish_rows' => 8, 'own_rows' => 6,
        'due_days_max' => 365,
        'per_page' => 30,
        'news_hours' => [7, 12],
        // Sizes behind the buttons of the estimate page.
        'presets' => [
            'card' => ['width' => '3.5', 'height' => '2', 'unit' => 'in'],
            'a6' => ['width' => '105', 'height' => '148', 'unit' => 'mm'],
            'a5' => ['width' => '148', 'height' => '210', 'unit' => 'mm'],
            'a4' => ['width' => '210', 'height' => '297', 'unit' => 'mm'],
            'a3' => ['width' => '297', 'height' => '420', 'unit' => 'mm'],
            'legal' => ['width' => '8.5', 'height' => '14', 'unit' => 'in'],
        ],
        'samples' => [
            'papers' => [
                'news' => ['bn' => 'নিউজপ্রিন্ট', 'en' => 'Newsprint', 'gsm' => 49, 'width' => '23', 'height' => '36', 'price_per' => 'ream'],
                'offset_70' => ['bn' => 'অফসেট', 'en' => 'Offset', 'gsm' => 70, 'width' => '23', 'height' => '36', 'price_per' => 'ream'],
                'offset_80' => ['bn' => 'অফসেট', 'en' => 'Offset', 'gsm' => 80, 'width' => '23', 'height' => '36', 'price_per' => 'ream'],
                'offset_small' => ['bn' => 'অফসেট', 'en' => 'Offset', 'gsm' => 80, 'width' => '20', 'height' => '30', 'price_per' => 'ream'],
                'art_120' => ['bn' => 'আর্ট পেপার', 'en' => 'Art paper', 'gsm' => 120, 'width' => '23', 'height' => '36', 'price_per' => 'ream'],
                'art_150' => ['bn' => 'আর্ট পেপার', 'en' => 'Art paper', 'gsm' => 150, 'width' => '23', 'height' => '36', 'price_per' => 'ream'],
                'card_250' => ['bn' => 'আর্ট কার্ড', 'en' => 'Art card', 'gsm' => 250, 'width' => '22', 'height' => '28', 'price_per' => 'sheet'],
                'card_300' => ['bn' => 'আর্ট কার্ড', 'en' => 'Art card', 'gsm' => 300, 'width' => '22', 'height' => '28', 'price_per' => 'sheet'],
                'sticker' => ['bn' => 'স্টিকার পেপার', 'en' => 'Sticker paper', 'gsm' => 80, 'width' => '20', 'height' => '30', 'price_per' => 'sheet'],
            ],
            'machines' => [
                'one' => ['bn' => 'এক কালার অফসেট', 'en' => 'One colour offset', 'max_width' => '18', 'max_height' => '23', 'colours' => 1],
                'two' => ['bn' => 'দুই কালার অফসেট', 'en' => 'Two colour offset', 'max_width' => '18', 'max_height' => '23', 'colours' => 2],
                'four' => ['bn' => 'চার কালার অফসেট', 'en' => 'Four colour offset', 'max_width' => '23', 'max_height' => '36', 'colours' => 4],
                'digital' => ['bn' => 'ডিজিটাল প্রিন্টার', 'en' => 'Digital printer', 'max_width' => '13', 'max_height' => '19', 'colours' => 4],
            ],
            'finishes' => [
                'gloss' => ['bn' => 'গ্লসি লেমিনেশন', 'en' => 'Glossy lamination', 'basis' => 'sqin'],
                'matt' => ['bn' => 'ম্যাট লেমিনেশন', 'en' => 'Matt lamination', 'basis' => 'sqin'],
                'cut' => ['bn' => 'কাটিং', 'en' => 'Cutting', 'basis' => 'job'],
                'die' => ['bn' => 'ডাই কাটিং', 'en' => 'Die cutting', 'basis' => 'thousand'],
                'fold' => ['bn' => 'ভাঁজ', 'en' => 'Folding', 'basis' => 'thousand'],
                'pin' => ['bn' => 'পিন বাঁধাই', 'en' => 'Stapled binding', 'basis' => 'piece'],
                'perfect' => ['bn' => 'আঠা বাঁধাই', 'en' => 'Glued binding', 'basis' => 'piece'],
                'number' => ['bn' => 'নম্বর বসানো', 'en' => 'Numbering', 'basis' => 'thousand'],
                'perforate' => ['bn' => 'ছেঁড়ার দাগ (পারফোরেশন)', 'en' => 'Perforation', 'basis' => 'thousand'],
            ],
        ],
    ],

    // A mosque (M48, batch 29), later also an association, a building or a club. "defaults" is where its own settings start
    // (businesses.settings "community", App\Modules\CommunityPeople\Support\CommunitySettings). Names of the posts: lang committees.posts.
    'community' => [
        'defaults' => ['end_notice' => true, 'end_days' => 30],
        'per_page' => 50,
        'bulk_max' => 200,
        'number_max' => 999999,
        'end_days_max' => 180,
        'seats_max' => 100,
        'pick_max' => 200,
        'news_hours' => [7, 12],
        'posts' => ['president', 'vice_president', 'secretary', 'joint_secretary', 'treasurer', 'member'],
        // A second person in one of these is a question.
        'single_posts' => ['president', 'secretary', 'treasurer'],
        // A hint on the page of a managing committee, never a check: BSS of 21 January 2026 on the policy of 2025 (gazette 19 January 2026); the text itself was not seen, to be confirmed. null = no hint.
        'usual_people' => 15,
    ],

    // Batch 30 (M48.06): the accounts of a mosque behind its QR code (MosquePublic). Months strangers can choose besides the newest one, months offered in the panel, and openings from one network address in a minute.
    'mosque_public' => ['earlier_months' => 12, 'panel_months' => 24, 'web_per_minute' => 60],

    // Meetings and decisions (M49.06, batch 31) of an association, a mosque, a building and a club; "defaults" is where the own settings start (businesses.settings "meetings", App\Modules\Meetings\Support\MeetingSettings).
    'meetings' => [
        // SMS costs the business its balance: off. How many of a hundred must come by the own rules: null = no rule.
        'defaults' => ['sms' => false, 'decision_news' => true, 'quorum_general' => null, 'quorum_committee' => null],
        'per_page' => 30,
        'list_max' => 800,
        'points_max' => 40,
        'decisions_max' => 100,
        'number_max' => 99999,
        'sms_hours' => [9, 20],
        'news_hours' => [7, 12],
        'news_back_days' => 3,
        // Section 17 of the Cooperative Societies Act 2001, only for general meetings of a registered cooperative and only a warning; read in a summary of the official text, to be confirmed by a lawyer. [up to so many members, one of so many must come]
        'quorum_law' => [[100, 3], [999, 4], [null, 5]],
        // Section 18: an elected committee has so many years; the planned end day that is proposed for a registered cooperative. To be confirmed too.
        'committee_years' => 3,
    ],

    // An association or cooperative (M49, batch 30). "defaults" is where its own settings start (businesses.settings "association",
    // App\Modules\CoopMembers\Support\CoopSettings); a key that is not here is not kept. What costs a member money starts empty (null).
    'association' => [
        'defaults' => [
            // M49.01: kind of society (registered, unregistered, licence), admission fee and shares (paisa; share_prices: [{from, paisa}]).
            'kind' => null, 'reg_number' => null, 'reg_on' => null, 'licence_words' => null,
            'fee_paisa' => null, 'share_prices' => [], 'shares_least' => null, 'shares_most' => null, 'share_parts' => false,
            // M49.04: the account by SMS once a month to every member who agreed; paid from the business's own SMS balance.
            'sms_monthly' => false,
            // M49.02 (CoopSavings), paisa: the usual saving; the fine (kind day or month, days late before it, a most, a reason when it is left out); above which sum another login must say yes to paying back; SMS about what has not come, paid by the business. All off at the start.
            'saving_usual_paisa' => null, 'saving_freq' => null,
            'fine_kind' => null, 'fine_paisa' => null, 'fine_after' => 0, 'fine_most_paisa' => null, 'fine_reason' => false,
            'back_approve_paisa' => null, 'remind_sms' => false,
        ],
        'per_page' => 50,
        'groups_max' => 60,
        'shares_max' => 100000,
        // Taka that can be typed for one fee or one share.
        'money_max' => 10000000,
        // Section 15 of the Cooperative Societies Act 2001: nobody holds more than a fifth of all shares. A warning only; to be confirmed by a lawyer.
        'fifth' => 5,
        // M49.04: members one press can send to; the day of the month and the hours of the monthly SMS.
        'sms_max' => 500,
        'sms_day' => 1,
        'sms_hours' => [9, 20],
    ],

    // Batch 31 (M50): the association of a building (Flats\Support\FlatSettings). defaults = what a building sets for itself, businesses.settings "building"; paisa. Whatever costs somebody money starts empty or off.
    'building' => [
        'defaults' => [
            // M50.02 (FlatCharges): the last day of the month to pay (1 to 28, null = the end of the month), words under a bill; what was set last (way equal, size or own; for a flat, for a square foot, for the reserve fund); the fine for a month that is late, and a most for one payment.
            'last_day' => null, 'bill_words' => null,
            'charge_way' => null, 'charge_paisa' => null, 'charge_rate_paisa' => null, 'reserve_paisa' => null,
            'fine_paisa' => null, 'fine_most_paisa' => null,
            // M50.06 (GateBook, batch 51): the gate book is off until the owner or manager switches it on; days a line is kept (null = gate_book.days) and whom a visitor may ask.
            'gate_on' => false, 'gate_days' => null, 'gate_ask' => null,
        ],
        'per_page' => 50,
        'flats_max' => 300,
        // Flats made in one go; owners, or tenants, of one flat at a time.
        'many_max' => 200,
        'people_max' => 2,
        // Taka that can be typed for one flat; months a flat may pay ahead.
        'money_max' => 10000000,
        'ahead_months' => 24,
    ],

    // Batch 51 (M50.06): the gate and visitor book of a building (GateBook\Support\GateBook): days a line is kept at the start, least and most; hours that "came at" may lie back; hours
    // after which a line without a time out counts as out; people on one line; whole mobiles one person may look at in an hour.
    'gate_book' => ['days' => 30, 'days_min' => 7, 'days_max' => 180, 'back_hours' => 12, 'open_hours' => 24, 'people_max' => 50, 'per_page' => 50, 'numbers_per_hour' => 20],

    // Batch 31 (M49.05): sharing the profit of an association (CoopProfit\Support\ProfitSettings). "law": section 34 of the Cooperative Societies Act 2001, for a registered
    // cooperative only, in hundredths of a percent; looked up on 24 December 2026, to be confirmed by a lawyer. "losses": how much of what is left goes against losses of earlier years.
    'coop_profit' => [
        'law' => ['reserve' => 1500, 'bad' => 1000, 'dev' => 300, 'other_most' => 1000, 'losses' => 5000],
        // Lines on one voucher (more members make a second one), and members on one page of paying out.
        'chunk' => 400,
        'per_page' => 100,
    ],

    // Batch 30 (M48.05): funds a mosque keeps apart (Funds\Support\Funds). "forms" are the voucher types and postings whose web form may carry the field fund_id.
    'funds' => [
        'forms' => ['expense', 'income', 'account_transfer', 'asset_purchase', 'asset_cost', 'supplier_payment', 'purchase', 'collection', 'staff_payment', 'staff_advance_pay', 'staff_advance', 'asset_instalment', 'mosque_wage_pay',
            // Batch 32: loans (M13.05); a cheque that is cleared (M13.15) is a collection or supplier_payment.
            'loan_given', 'loan_received', 'loan_collected', 'loan_repayment',
            // Batch 43 (M73.04): pay of teachers and staff.
            'school_wage_pay',
            // Batch 44 (M76.03): pay of assistants of a chamber (a chamber has no funds; the page is the same).
            'chamber_wage_pay'],
        // Types that stand on the fund of the voucher they answer, when their form names none.
        'follows' => ['staff_settlement', 'purchase_return'],
        // Forms that ask for their own yes when a zakat fund pays.
        'own_yes' => ['mosque_wage_pay', 'school_wage_pay', 'chamber_wage_pay'],
        // The heading zakat is meant for: no question there.
        'zakat_heads' => ['5978'],
        'max' => 30,
    ],

    // Batch 28 (M45.03): labour of a contractor (ConLabour\Support\ConLabourSettings). No wage and no hour is proposed. The words of the trades: lang con_labour.trades.
    'con_labour' => [
        'trades' => ['mason', 'helper', 'rod', 'carpenter', 'painter', 'electrician', 'plumber', 'tiles', 'welder', 'earthwork', 'sardar', 'general'],
        // Who was on the site in these days is filled in on the next sheet.
        'look_back_days' => 7,
        'gang_lines' => 4,
        'max_gang_lines' => 30,
        'max_headcount' => 200,
        'max_overtime_hours' => 16,
        'per_page' => 30,
        'pay_max' => 200,
    ],

    // M53: most people of one family.
    // Batch 33: lines of a year's budget at most, the levels it warns at (percent); time on the 1st at which members hear that last month's summary is there; purposes
    // of money from abroad at most, and the hint about the government's incentive: words and source only, nothing is worked out with it.
    'family' => ['members_max' => 30, 'year_lines_max' => 40, 'year_warn' => ['first' => 80, 'second' => 100], 'year_job_time' => '20:40', 'summary_time' => '09:10', 'remit_purposes_max' => 8,
        'remit_currencies' => ['SAR', 'AED', 'QAR', 'KWD', 'OMR', 'BHD', 'MYR', 'SGD', 'USD', 'EUR', 'GBP', 'JPY', 'KRW'],
        'remit_incentive_hint' => ['percent' => '2.5', 'day' => '2026-06-11']],

    // Batch 32 (M52.01, M52.02, M52.05): the pages of the own book (HomeMoney\Support\HomeMoneySettings has all of them): headings shown as big tiles and how many days "most used"
    // looks back; more rows of a shopping list; entries and days ahead on the first page; pictures of receipts; names offered for a new wallet; rows of a first budget.
    'home_money' => ['tiles' => 8, 'tile_days' => 90, 'more_lines' => 9, 'recent' => 15, 'soon_days' => 14, 'soon_max' => 6, 'per_page' => 50, 'export_max' => 5000, 'photo_kb' => 8192, 'photo_side' => 1600,
        'wallet_names' => ['Rocket', 'Upay', 'Tap', 'CellFin'], 'budget_rows' => 8],

    // Batch 34 (M56.03, M56.05): the to-do list and writing by speaking. "morning" is the hour of a reminder without a time, "evening" that of "the evening before"; no reminder is
    // worked out for the hours between quiet_from and quiet_until, and one that is late by more than catch_up_hours does not come any more.
    'my_tasks' => ['title_max' => 120, 'words_max' => 500, 'list_max' => 40, 'steps_max' => 20, 'open_max' => 500, 'every_max' => 60, 'done_days' => 30, 'soon_days' => 7, 'ahead_days' => 60,
        'morning' => '09:00', 'evening' => '20:00', 'quiet_from' => '23:00', 'quiet_until' => '06:00', 'catch_up_hours' => 6],
    // Words by which a spoken sentence is read (MyVoice\Support\Reader), in their plain form: endings such as "এ", "র", "কে" are known. "headings" are codes of the chart of a home.
    // parts: the hour that "সকালে" or "বিকালে" stands for when no hour was said.
    'my_voice' => [
        'max' => 500, 'items_max' => 5, 'keep_minutes' => 60, 'per_minute' => 30,
        'parts' => ['dawn' => '06:00', 'morning' => '09:00', 'noon' => '13:00', 'afternoon' => '16:30', 'evening' => '18:30', 'night' => '21:00'],
        'verbs' => [
            'spent' => ['দিলাম', 'দিছি', 'দিয়েছি', 'দিয়েছিলাম', 'দিয়ে', 'দিলো', 'কিনলাম', 'কিনেছি', 'কিনছি', 'কিনেছিলাম', 'খরচ', 'লাগলো', 'লাগল', 'লেগেছে', 'লাগছে', 'গেলো', 'গেল', 'গেছে', 'খেলাম', 'খেয়েছি', 'আনলাম', 'এনেছি', 'করলাম', 'করেছি', 'করালাম', 'পাঠালাম', 'পাঠিয়েছি', 'নিয়েছে', 'নিল', 'নিলো', 'paid', 'spent', 'bought'],
            'got' => ['পেলাম', 'পেয়েছি', 'পাইলাম', 'পাইছি', 'পেয়েছিলাম', 'আয়', 'এসেছে', 'এলো', 'আসলো', 'আসছে', 'ঢুকেছে', 'got', 'received', 'income'],
            'past' => ['ছিল', 'হলো', 'হল'],
            'loan' => ['ধার', 'হাওলাত', 'ঋণ', 'লোন', 'কর্জ', 'ফেরত', 'loan'],
        ],
        'headings' => [
            'expense' => [
                '5130' => ['বাজার', 'কাঁচাবাজার', 'মুদি', 'চাল', 'ডাল', 'তেল', 'মাছ', 'মাংস', 'মুরগি', 'গরুর মাংস', 'ডিম', 'দুধ', 'সবজি', 'তরকারি', 'আলু', 'পেঁয়াজ', 'ফল', 'চিনি', 'আটা', 'লবণ', 'মসলা', 'খাবার', 'নাস্তা', 'চা', 'হোটেল', 'রেস্টুরেন্ট', 'মিষ্টি', 'রুটি', 'বিস্কুট', 'পানির বোতল', 'bazar', 'lunch'],
                '5120' => ['রিকশা', 'রিক্সা', 'রিকশা ভাড়া', 'গাড়ি ভাড়া', 'গাড়িভাড়া', 'বাস ভাড়া', 'বাসভাড়া', 'বাস', 'সিএনজি', 'অটো', 'উবার', 'পাঠাও', 'ট্রেন', 'লঞ্চ', 'মেট্রো', 'মেট্রোরেল', 'যাতায়াত', 'টিকিট', 'cng', 'uber', 'bus'],
                '5170' => ['ডাক্তার', 'ওষুধ', 'ঔষধ', 'ঔষুধ', 'হাসপাতাল', 'ক্লিনিক', 'চিকিৎসা', 'ফার্মেসি', 'রক্ত পরীক্ষা', 'এক্সরে', 'ডাক্তারের ফি', 'doctor'],
                '5190' => ['স্কুল', 'স্কুলের বেতন', 'কলেজ', 'কলেজের বেতন', 'বই', 'খাতা', 'কলম', 'কোচিং', 'টিউশন', 'টিউটর', 'প্রাইভেট', 'মাদ্রাসা', 'পরীক্ষার ফি', 'ভর্তি', 'school'],
                '5110' => ['বিদ্যুৎ', 'বিদ্যুৎ বিল', 'কারেন্ট', 'কারেন্ট বিল', 'গ্যাস', 'গ্যাস বিল', 'পানির বিল', 'ওয়াসা', 'ডেসকো', 'তিতাস', 'সিলিন্ডার'],
                '5150' => ['মোবাইল', 'মোবাইল রিচার্জ', 'রিচার্জ', 'ফ্লেক্সি', 'ফ্লেক্সিলোড', 'ইন্টারনেট', 'ইন্টারনেট বিল', 'ওয়াইফাই', 'ওয়াইফাই বিল', 'এমবি', 'wifi', 'recharge'],
                '5100' => ['বাসাভাড়া', 'বাসা ভাড়া', 'ঘরভাড়া', 'ঘর ভাড়া', 'বাড়িভাড়া', 'বাড়ি ভাড়া', 'মেস ভাড়া'],
                '5140' => ['বুয়া', 'বুয়ার বেতন', 'দারোয়ান', 'দারোয়ানের বেতন', 'ড্রাইভারের বেতন', 'কাজের লোক', 'মজুরি', 'মিস্ত্রির মজুরি'],
                '5160' => ['মেরামত', 'মিস্ত্রি', 'সারাই', 'সারালাম', 'প্লাম্বার', 'ইলেকট্রিশিয়ান'],
                '5180' => ['পেট্রোল', 'অকটেন', 'ডিজেল', 'সিএনজি গ্যাস', 'গাড়ির তেল', 'বাইকের তেল'],
                '5200' => ['কাপড়', 'জামা', 'জামাকাপড়', 'শাড়ি', 'লুঙ্গি', 'পাঞ্জাবি', 'জুতা', 'শার্ট', 'প্যান্ট', 'সেলুন', 'চুল', 'সাবান', 'শ্যাম্পু', 'কসমেটিকস'],
                '5250' => ['ঈদ', 'পূজা', 'বিয়ে', 'বিয়ের দাওয়াত', 'দাওয়াত', 'জন্মদিনের কেক', 'কেক'],
                '5260' => ['বেড়ানো', 'ঘুরতে', 'কক্সবাজার', 'ট্যুর', 'রিসোর্ট'],
                '5270' => ['দান', 'সদকা', 'ছদকা', 'মসজিদ', 'মসজিদে দান', 'এতিমখানা', 'ভিক্ষা', 'উপহার', 'গিফট'],
            ],
            // Money that comes in: said with "পেলাম"; the words of income_only say it alone.
            'income' => ['4030' => ['বেতন', 'ভাতা', 'সেলারি', 'salary', 'পেনশন'], '4050' => ['ভাড়া', 'বাড়িভাড়া', 'বাসাভাড়া'], '4080' => ['উপহার', 'গিফট', 'সাহায্য', 'সালামি'], '4060' => ['ধান', 'ফসল'], '4040' => ['ব্যবসা', 'টিউশনি', 'ফি'], '4070' => ['বিদেশ', 'রেমিট্যান্স']],
            'income_only' => ['4030' => ['বোনাস', 'আমার বেতন'], '4010' => ['বিক্রি', 'বেচলাম', 'বিক্রি করলাম'], '4090' => ['সুদ পেলাম', 'লাভ পেলাম']],
        ],
    ],

    // Batch 34 (M56.01): days before the last day to pay when a new bill reminds; months looked ahead in the list; how long before its date a bill can be marked as paid.
    'my_bills' => ['remind_start' => 3, 'early_pay_days' => 62, 'history' => 24],
    // Batch 34 (M56.02): the own papers (MyPapers\Support\Papers): most of them, pictures of one, "ends soon" in days, days before the last day by kind (others: by the type of M34).
    'my_papers' => ['most' => 200, 'pictures' => 4, 'photo_kb' => 8192, 'photo_side' => 1800, 'mimes' => ['jpg', 'jpeg', 'png', 'webp', 'pdf'], 'soon_days' => 90, 'job_time' => '08:30', 'late_days' => 30, 'remind' => ['passport' => [90, 30, 7]]],
    // Batch 34 (M56.04): special days (MyDays\Support\Days): days before to choose from, and those ticked on a new one.
    'my_days' => ['remind' => [0, 1, 7], 'remind_start' => [0, 1], 'most' => 500, 'job_time' => '08:30', 'year_from' => 1900],

    // Batch 32 (M52, M53): a person's own book and a family's (Home\Support\Home). "types" are the types of business that are a home: their words are kept encrypted
    // (Home\Support\HomeWords) and AI reads nothing of them until the owner says yes (Home\Support\HomeAi).
    'home' => [
        'types' => ['personal', 'family'],
        // Batch 33: a mess (M54) and a landlord (M55) keep the same promise about words and AI, with menus of their own.
        'private_types' => ['personal', 'family', 'mess', 'landlord', 'assistant'], // assistant: batch 34 (M56)
        // Entries looked through when somebody searches for a word in the notes, which are encrypted and cannot be searched by the database.
        'search_max' => 5000,
    ],

    // Batch 32 (M52.03): savings of a home (HomeSavings\Support\SavingDays): notices this many days before the last day, and on the day itself; before a day to pay in;
    // months looked ahead on the page; instalments not written yet that the page shows at most.
    'home_savings' => ['remind_days' => [30, 7], 'pay_remind_days' => 1, 'soon_months' => 12, 'missing_max' => 12],

    // Batch 32 (M52.04): money lent and borrowed at home, over the loans of M13.05 (HomeLending\Support\Lending).
    'home_lending' => ['remind_before_days' => 3, 'parts_max' => 36],

    // Batch 32 (M52.06): lists for the income tax return of a person (HomeTax\Support\TaxForm). Lines are those of NBR's form "IT-11GA (2023)" with IT-10BB and
    // IT-10B; the map only proposes a line for a heading by its code, the person can choose another. No tax, rate or limit stands here.
    'home_tax' => [
        // Years before the running one that can be opened.
        'back_years' => 6,
        // Things typed by hand in one list, and empty rows offered for new ones.
        'things_max' => 100,
        'blank_rows' => 3,
        'tax_head' => '5973',
        'income' => ['4030' => '1', '4050' => '2', '4060' => '3', '4040' => '4', '4987' => '6', '4070' => 'ask', '4080' => 'ask', '4988' => 'ask', '4989' => 'ask', 'other' => '7'],
        // out = line 4b of IT-10B: losses that are not in IT-10BB.
        'costs' => ['5130' => '1', '5200' => '1', '5140' => '1', '5170' => '1', '5100' => '2', '5120' => '3', '5180' => '3', '5110' => '4', '5150' => '4', '5190' => '5', '5260' => '6', '5250' => '7', '5270' => '7',
            '5973' => '8', '5210' => '9', '5974' => 'out', 'other' => '1'],
        // Group of Wealth::of(), with the kind after the dot where it matters.
        'assets' => ['money.bank' => 'k1', 'money.cash' => 'k2', 'money' => 'k3', 'savings.dps' => 'f2', 'savings.certificate' => 'f2', 'savings.fdr' => 'f4', 'savings' => 'f6', 'lent' => 'f3', 'other' => 'j'],
        'debts' => ['borrowed' => 'db', 'other' => 'dc'],
    ],

    // Batch 33 (M54): limits of a mess (Mess\Support\MessSettings has all of them): people, rooms, seats of a room, taka that can be typed at once, most meals of one kind for one person on a day (hundredths), days back that can be written.
    'mess' => ['members_max' => 200, 'rooms_max' => 100, 'seats_max' => 12, 'money_max' => 10000000, 'per_page' => 50, 'meals_max' => 1000, 'back_days' => 62, 'turn_news' => ['19:00', '22:30'], 'sms_hours' => [9, 20]], // sms_hours: hours of the day in which accounts go by SMS (M54.06)

    // Batch 35 (M57.01, M57.02): a poultry farm (PoultryFlocks\Support\PoultrySettings has all of them): days back that the evening sheet takes, kilos in a bag until the farm says its own,
    // percent below the day before at which feed or water of a bird is called low, and the evening notice of a day not written (in the app; a farm can switch it off).
    'poultry' => ['back_days' => 7, 'bag_kg' => 50, 'drop_pct' => 25, 'sheet_max' => 40, 'table_days' => 60, 'blank_days' => 31, 'notice_on' => true, 'notice_time' => '20:00'],

    // Batch 47 (M85.01, M85.02): ponds, leases and cycles of a fish farm (FishPonds\Support\PondSettings and FishCycles\Support\CycleSettings have all of them): units a size is typed in,
    // ponds added at once, days before the news of the end of a lease and its hour, days a payment is reminded before; rows of fish on a form, ended cycles in the list. No stocking density stands here.
    'fish_ponds' => ['units' => ['decimal', 'bigha', 'acre', 'katha', 'hectare'], 'many_max' => 30, 'end_days' => 30, 'news_time' => '09:25', 'remind_days' => 7],
    'fish_cycles' => ['rows' => 3, 'rows_max' => 10, 'finished_shown' => 20, 'days_shown' => 30],

    // Batch 47 (M85.03): the daily pages of a fish farm (FishDaily\Support\FishDailySettings has all of them): days back the sheet takes, ponds on a sheet, the word in the
    // evening, lines of the empty sheet, how old work on an empty pond may be to be offered to its next cycle.
    'fish_daily' => ['back_days' => 7, 'sheet_max' => 40, 'notice_on' => true, 'notice_time' => '20:00', 'blank_days' => 31, 'before_days' => 180],
    'fish_profit' => ['shown' => 24, 'papers_max' => 30], // batch 48 (M85.06)

    // Batch 35 (M57.04, M57.05): eggs, sales and profit of a poultry farm (PoultryEggs\Support\EggSettings has all of them): pieces in the measures eggs are counted and
    // priced in, days back that the sheet of eggs takes, how far back eggs sold at once are shared over the flocks, flocks side by side.
    'poultry_eggs' => ['units' => ['tray' => 30, 'dozen' => 12, 'hali' => 4, 'hundred' => 100, 'piece' => 1], 'back_days' => 7, 'shared_days' => 30, 'compared' => 6],

    // Batch 35 (M57.03): plans of vaccines (CarePlans\Support\CareSettings has all of them): lines of a plan, days the page of what is due looks ahead, days of one course of medicine,
    // and how many days ahead an open day of the same name counts as given; the hour of the one notice a day.
    'care_plans' => ['steps_max' => 40, 'ahead_days' => 30, 'course_max' => 30, 'answer_ahead_days' => 30, 'remind_days' => 1, 'notice_time' => '07:05'],

    // Batch 35 (M58.04): feed and treatment of a dairy farm (DairyCosts\Support\DairyCostSettings has all of them): days back that can be written on the sheet of feed, days a treatment stays on the page of ill cows.
    'dairy_costs' => ['back_days' => 60, 'ill_days' => 30],

    // Batch 36 (M60.02): days after a farmer's own sale the money is expected, days of "this week" on the list, lines of the small sale form, the morning notice of a collection day and its hour (FarmerCredits\Support\FarmerSettings has all of them).
    'farmer_credits' => ['collect_days' => 7, 'week_days' => 7, 'lines' => 6, 'notice' => 1, 'notice_time' => '08:10'],

    // Batch 36 (M59.04): animals on one sale, and the hour of the notice the day before a booked animal is taken (FatSales\Support\FatSaleSettings has all of them).
    'fat_sales' => ['animals_max' => 20, 'notice' => 1, 'notice_time' => '18:10'],

    // Batch 35 (M57.06): days after the end of a flock that the list of feed dealers says the account is still open, and kilos in a bag to begin with.
    'feed_dealers' => ['remind_days' => 30, 'bag_kg' => 50],

    // Batch 35 (M58.03): days of a cow (DairyBreeding\Support\BreedingSettings says what each means and where it is from).
    'dairy_breeding' => ['heat_days' => 21, 'heat_from' => 18, 'heat_to' => 24, 'check_days' => 35, 'due_days' => 282, 'due_spread' => 10, 'dry_days' => 60, 'rest_days' => 60, 'news_days' => [15, 3], 'news_hour' => 7],

    // Batch 35 (M58.01, M58.02): a dairy farm (DairyCows\Support\DairySettings has all of them): months of a calf, percent below her own average at which the page says "less today", the evening notice of milk not written
    // (in the app; these three a farm may change), pictures of a cow, most litres of a cow at one time, days back that milk may be written, days of her own average and how many of them must be written, days of her line, hour of the notice.
    'dairy' => ['heifer_months' => 12, 'drop_pct' => 25, 'notice' => 1, 'photos' => 6, 'litre_max' => 60, 'back_days' => 60, 'own_days' => 7, 'own_least' => 3, 'curve_days' => 60, 'news_time' => '21:00'],

    // Batch 36 (M59.01, M59.03): a fattening farm (FatCattle\Support\FatSettings has all of them): the notice in the app when so many days have passed since the last weighing (these two a farm may change)
    // and its hour, animals on one buying form (at once, at most), kilos and inches above which a figure is a slip of the finger, days back a weight may be written, and when the page
    // says that one grew less than the others: days between the two weighings, animals of a kind, percent of the average of the others.
    'fat_cattle' => ['weigh_notice' => 1, 'weigh_days' => 30, 'news_time' => '08:20', 'rows' => 3, 'rows_max' => 20, 'kg_max' => 2000, 'inch_max' => 150, 'back_days' => 365, 'judge_days' => 14, 'judge_least' => 3, 'slow_pct' => 50],

    // Batch 36 (M58.05): daily milk customers, rounds and bills (MilkCustomers\Support\MilkSettings says what each means).
    'milk_customers' => ['litre_max' => 5000, 'back_days' => 60, 'customers_max' => 500, 'bill_days' => 92],

    // Batch 33 (M55): limits of a landlord (Properties\Support\RentSettings has all of them): houses, units, tenants at a time in a unit that is shared, days ahead a tenant may be written,
    // taka that can be typed as rent asked for; papers of a tenant: digits of an NID, size of a picture (KB, longest side).
    'rent' => ['per_page' => 50, 'houses_max' => 100, 'units_max' => 500, 'shared_max' => 12, 'ahead_days' => 60, 'agree_ahead_days' => 180, 'term_steps' => [60, 30, 7], 'rise_days' => 30, 'term_news_time' => '09:20', 'rent_max' => 10000000, 'nid_lengths' => [10, 13, 17], 'photo_kb' => 8192, 'photo_side' => 1600],

    // Batch 36 (M59.02, M59.05, M58.06): costs of fattening (FatCosts\Support\FatCostSettings): most days a wage or bill is shared over. Profit of fattening (FatProfit\Support\FatProfitSettings): the accounts
    // shown as labour, by chart of accounts. Profit by cow (CowProfit\Support\CowProfitSettings): whole months in milk in a row in which a cow cost more than she brought in, before the page says so.
    'fat_costs' => ['share_days_max' => 366],
    'fat_profit' => ['labour' => ['farm' => ['5140'], 'general' => ['5140']]],
    'cow_profit' => ['hint_months' => 3],

    // Batch 36 (M60.03): companies of a feed shop (CompanyDues\Support\CompanySettings has all of them): the notice in the app so many days before the last day to pay a purchase and its hour,
    // most days to pay that can be typed, days of the longest target.
    'company_dues' => ['notice_on' => true, 'notice_days' => 3, 'notice_time' => '09:25', 'pay_days_max' => 365, 'target_days_max' => 366],

    // Batch 37 (M62.01): clothes with sizes (ClothGoods\Support\ClothSettings has all of them): sizes to tick on the form, most items made at one press, days without a sale after which one is called slow.
    'cloth_goods' => ['sizes' => ['letters' => ['S', 'M', 'L', 'XL', 'XXL'], 'numbers' => ['38', '40', '42', '44', '46'], 'kids' => ['20', '22', '24', '26', '28', '30', '32', '34', '36']], 'most_at_once' => 60, 'slow_days' => 60],

    // Batch 37 (M61.04): advances of licensed lenders against sacks (SackAdvances\Support\AdvanceSettings has all of them): the notice in the app so many days before the day to pay back, and its hour;
    // days ahead and back a day may be written. Whether it is open at all stands in sack_advance_permits, never here.
    'sack_advances' => ['notice_days' => 1, 'notice_time' => '09:35', 'ahead_days' => 730, 'back_days' => 730],

    // Batch 37 (M61.02, M61.03): a cold storage (ColdRooms\Support\ColdSettings has all of them): rent before the sacks leave, the notice in the app so many days before the last day of a season and on the day after it (these three a storage
    // may change), its hour, sacks on one form, days back that can be written, farmers billed at one press. rent_ceiling: the highest rent of a kilo in paisa with its last day; source: Prothom Alo, 12 September 2026
    // (prothomalo.com/business/economics/kkbol0cvjr), notice of the Department of Agricultural Marketing of 31 August 2026; the words are lang cold_seasons.ceiling. After its last day nothing is shown; put the next one here.
    'cold_storage' => ['rent_first' => 1, 'notice' => 1, 'notice_days' => 15, 'news_time' => '08:35', 'per_page' => 50, 'sacks_max' => 100000, 'back_days' => 365, 'bills_at_once' => 100,
        'rent_ceiling' => ['goods' => ['আলু', 'potato'], 'paisa' => 600, 'until' => '2026-12-31']],

    // Batch 37 (M62.02, M62.03): a tailor (TailorMeasures\Support\TailorSettings has all of them and says what each means). defaults: what a shop may change itself. garments: the starting
    // list with the places to measure (words: lang tailor_measures.places), never a price. sms: SMS when clothes are ready (TailorSms\Support\ReadySettings), off at the start: it costs money.
    'tailoring' => [
        'defaults' => ['measure_months' => 24, 'closed_days' => [], 'day_orders' => 0, 'fitting_days' => 15, 'terms' => '', 'items' => []],
        'keep_measures' => 5, 'lines_max' => 15, 'pieces_max' => 100, 'due_days_max' => 365, 'news_hours' => [8, 11],
        'garments' => [
            'panjabi' => ['bn' => 'পাঞ্জাবি', 'en' => 'Panjabi', 'days' => 7, 'places' => ['length', 'chest', 'belly', 'shoulder', 'sleeve', 'sleeve_open', 'collar', 'hem']],
            'pyjama' => ['bn' => 'পায়জামা', 'en' => 'Pyjama', 'days' => 5, 'places' => ['length', 'waist', 'hip', 'thigh', 'leg_open', 'rise']],
            'shirt' => ['bn' => 'শার্ট', 'en' => 'Shirt', 'days' => 5, 'places' => ['length', 'chest', 'belly', 'shoulder', 'sleeve', 'sleeve_open', 'collar']],
            'pants' => ['bn' => 'প্যান্ট', 'en' => 'Trousers', 'days' => 7, 'places' => ['length', 'waist', 'hip', 'thigh', 'knee', 'leg_open', 'rise']],
            'salwar' => ['bn' => 'সালোয়ার', 'en' => 'Salwar', 'days' => 5, 'places' => ['length', 'waist', 'hip', 'leg_open', 'rise']],
            'kameez' => ['bn' => 'কামিজ', 'en' => 'Kameez', 'days' => 7, 'places' => ['length', 'chest', 'waist', 'hip', 'shoulder', 'sleeve', 'sleeve_open', 'armhole', 'neck_front', 'neck_back', 'hem', 'slit']],
            'blouse' => ['bn' => 'ব্লাউজ', 'en' => 'Blouse', 'days' => 5, 'places' => ['length', 'chest', 'under_bust', 'waist', 'shoulder', 'sleeve', 'sleeve_open', 'armhole', 'neck_front', 'neck_back']],
            'borka' => ['bn' => 'বোরকা', 'en' => 'Borka', 'days' => 7, 'places' => ['length', 'chest', 'waist', 'hip', 'shoulder', 'sleeve', 'sleeve_open', 'hem', 'cap']],
        ],
        'sms' => ['sms' => 0, 'sms_day' => 50, 'sms_month' => 1000],
    ],

    // Batch 37 (M60.04): a feed shop hears of goods that go out of date (ExpiryWatch\Support\WatchSettings): days before the day on the packet by kind of good, where a shop
    // starts (it may change them), one more word shortly before the end, most days that can be typed, tabs of the list.
    'expiry_watch' => ['days' => ['feed' => 15, 'medicine' => 60, 'vaccine' => 60, 'supplement' => 60], 'again_days' => 7, 'days_max' => 365, 'within' => [30, 60, 90], 'per_page' => 50],

    // Batch 37 (M60.05, M61.05): the papers a shop, mill or cold storage usually has, by what it does (kinds of document_types, in the order of the page), and how many days before the
    // end renewal may be asked for where a source says it (Licences\Support\LicenceList). What the sources say is in lang licences.law.
    'licences' => [
        'papers' => [
            'feed' => ['drug_license', 'feed_license', 'trade_license'],
            'mill' => ['agri_market_license', 'food_grain_license', 'trade_license', 'fire_license', 'boiler_certificate', 'environment_clearance'],
            'storage' => ['agri_market_license', 'trade_license', 'fire_license', 'environment_clearance'],
            'kiln' => ['kiln_license', 'environment_clearance', 'trade_license', 'fire_license'], // batch 43 (M72.05)
            'clinic' => ['drug_license', 'trade_license'], // batch 45 (M78)
            'pharmacy' => ['drug_license', 'trade_license'], // batch 46 (M83.05)
            'hatchery' => ['fish_hatchery_registration'], // batch 47 (M85.05): only while he has a hatchery
            'fish_farm' => ['fish_farm_registration'], // batch 47 (M85)
        ],
        'renew_from_days' => ['drug_license' => 90],
        'renew_by_days' => ['kiln_license' => 30, 'fish_hatchery_registration' => 30], // batch 43: at least 30 days before the end (act of 2013 on brick kilns, section 9(6))
        'law' => ['drug_license' => ['feed', 'clinic', 'pharmacy'], 'feed_license' => ['feed'], 'agri_market_license' => ['mill', 'storage'], 'kiln_license' => ['kiln'], 'environment_clearance' => ['kiln'], 'fish_hatchery_registration' => ['hatchery'], 'fish_farm_registration' => ['fish_farm']],
    ],

    // Batch 47 (M85.05): a hatchery (Hatchery\Support\HatchSettings has all of them and says what each means): rows on a form of sale, figures above which a number is a slip of the finger, rows of a
    // list, and the heading each kind of cost stands on (to confirm with the accountant). No dose, no number of eggs, no survival and no price is here or anywhere.
    'hatchery' => ['sale_rows' => 3, 'sale_rows_max' => 12, 'brood_max' => 100000, 'gram_max' => 100000000, 'piece_max' => 2000000000, 'per_kg_max' => 1000000, 'hours_max' => 2000, 'per_page' => 25, 'list_max' => 300,
        'headings' => ['hormone' => '5982', 'medicine' => '5982', 'feed' => '5981', 'brood' => '5980', 'labour' => '5140', 'carriage' => '5200', 'oxygen' => '5290', 'electricity' => '5290', 'other' => '5290']],

    // Batch 37 (M61.01): a rice mill (MillRuns\Support\MillSettings has all of them): kilos and sacks above which a figure is a slip of the finger, highest moisture and days of drying that can be
    // typed, by-products on one form, earlier runs his own average is made of, days ahead a run can be noted. What the business does and the usual allowance are its own (/panel/mill_settings).
    'rice_mill' => ['kg_max' => 10000000, 'sacks_max' => 100000, 'moisture_max' => 60, 'days_max' => 60, 'beside_max' => 12, 'average_of' => 50, 'plan_days' => 60],

    // Batch 38 (M64): a shop of building materials (BuildGoods\Support\BuildSettings has all of them and says what each means). rod_kg_metre: kilos of one metre of rod by size in mm, bar reckoner of
    // Rahim Super Extreme Ltd (rahimgroup.com.bd/rahim-super-extreme-ltd), seen 26 Dec 2026; a start value that each shop can change for its own goods, like the kilos of a bag of cement.
    'building_materials' => [
        'rod_kg_metre' => ['8' => '0.395', '10' => '0.617', '12' => '0.888', '16' => '1.578', '20' => '2.466', '22' => '2.984', '25' => '3.853', '28' => '4.834', '32' => '6.313', '40' => '9.865'],
        'metre_of_foot' => '0.3048', 'cement_kg_bag' => '50', 'lines' => 8, 'choices_max' => 400, 'untied_max' => 60, 'news_hours' => [7, 11], 'plan_days' => 90, 'per_page' => 50,
    ],

    // Batch 38 (M62.04): wages of tailors by the piece (TailorWages\Support\WageSettings has all of them): tailors and pieces of one reckoning, the most for one piece and for one sum in taka
    // (above it a figure is a slip of the finger), pieces shown at once. No wage is proposed.
    'tailor_wages' => ['per_page' => 30, 'people_max' => 60, 'pieces_max' => 2000, 'max_rate' => 100000, 'max_sum' => 1000000, 'pieces_on_page' => 100],

    // Batch 38 (M62.05): seasons of a clothes shop (EidSeasons\Support\SeasonSettings has all of them): most percent off a price (as promotions of the online shop), longest season in days, most
    // discounts of one, how far ahead one can be typed, goods in a list, hours of the notice. Days of a festival are typed by the shop, never reckoned.
    'eid_seasons' => ['max_percent' => 70, 'days_max' => 120, 'discounts_max' => 60, 'ahead_days' => 400, 'per_page' => 20, 'left_max' => 50, 'items_max' => 3000, 'news_hours' => [9, 12]],

    // Batch 38 (M63.04): used phones (UsedPhones\Support\UsedSettings has all of them). defaults: ask_paper null = the shop is asked once whether it wants to keep the NID of who sells a phone to it (nothing is kept until it says yes);
    // paper_months: after so many months such a paper goes by itself, each night at job_time. Both a shop can set itself. No law or figure of an office is behind the 24.
    'used_phones' => ['defaults' => ['ask_paper' => null, 'paper_months' => 24], 'paper_months_range' => [1, 60], 'warranty_days_max' => 365, 'photo_kb' => 6144, 'photo_side' => 1400, 'job_time' => '04:50', 'per_page' => 30],

    // Batch 38 (M63.05): selling by instalments (SalePlans\Support\PlanSettings has all of them): most instalments of a plan, goods on one form, days ahead that are shown as coming, when the notice in the app goes. No percent and no price is proposed anywhere.
    'sale_plans' => ['count_max' => 60, 'lines' => 3, 'soon_days' => 7, 'remind_days' => 1, 'remind_max' => 7, 'news_time' => '08:40', 'per_page' => 30],

    // Batch 38 (M63.03): a repair table (Repairs\Support\RepairSettings has all of them and says what each means). defaults: what a shop may change itself. faults: the chips a new shop
    // starts with (Bangla, English). sms: SMS when a repair is ready (RepairSms\Support\ReadySettings), off at the start: it costs money.
    'repairs' => [
        'defaults' => ['ask_yes' => 1, 'warranty_days' => 0, 'collect_days' => 30, 'terms' => '', 'items' => []],
        'warranty_days_max' => 730, 'collect_days_max' => 365, 'terms_max' => 1000, 'faults_max' => 40, 'parts_max' => 30, 'due_days_max' => 365, 'price_max_taka' => 9999999,
        'waits_days' => 7, 'waits_long_days' => 30, 'imei_months' => 24, 'per_page' => 30, 'board_max' => 40, 'news_hours' => [8, 11],
        'faults' => [['ডিসপ্লে', 'Display'], ['ব্যাটারি', 'Battery'], ['চার্জ হয় না', 'Does not charge'], ['পানি পড়েছে', 'Water got in'], ['সফটওয়্যার', 'Software'], ['অন্য', 'Other']],
        'sms' => ['sms' => 0, 'sms_day' => 50, 'sms_month' => 1000],
    ],

    // Batch 38 (M63.01, M63.02): numbers and warranties of a phone shop (PhoneGoods\Support\ShopSettings has all of them): an IMEI or serial has to be given when selling, days at a service centre that count as
    // late (these two a shop may change); hour of the notice, rows of a list, numbers written at one press, numbers of one good offered to pick from, longest warranty.
    'phone_goods' => ['ask_number' => 1, 'center_days' => 15, 'news_time' => '09:40', 'per_page' => 50, 'numbers_at_once' => 200, 'list_most' => 300, 'warranty_months_max' => 240, 'replace_days_max' => 365],

    // Batch 39 (M66.01, M66.02): a shop of books and stationery (BookGoods\Support\BookSettings): days without a sale after which a good is called slow, rows of the sheet for many goods, most quick keys, rows of the list of what sells.
    'book_shop' => ['slow_days' => 90, 'sheet_rows' => 20, 'keys_max' => 60, 'top_rows' => 100],

    // Batch 39 (M65): an agent of mobile banking (MfsFloats\Support\MfsSettings has all of them, the companies in words too): sums on the buttons, most of one entry and of a total in taka (a guard against a slip of
    // the finger, no law), minutes in which a person may take back his own last entry, days back a total can be written, and whether and when he is reminded that the day is not matched. No rate and no limit of a company.
    'mfs_agent' => ['chips' => [500, 1000, 2000, 5000], 'recharge_chips' => [20, 50, 100, 200], 'entry_max' => 500000, 'total_max' => 10000000, 'undo_minutes' => 10, 'back_days' => 31, 'remind' => 1, 'remind_time' => '21:30'],

    // Batch 40 (M67.03): orders for events (BakeOrders\Support\OrderSettings has all of them): days ahead marked soon and days of "the week", how far ahead a day may be typed, goods with a box on the form, rows for others, rows
    // on a page, hours of the morning notice.
    'bake_orders' => ['soon_days' => 2, 'week_days' => 7, 'ahead_days' => 400, 'goods_shown' => 60, 'goods_max' => 1000, 'free_rows' => 3, 'per_page' => 30, 'news_hours' => [6, 11]],

    // Batch 40 (M67.04): goods to shops and own outlets (BakeSupplies\Support\SupplySettings): days back a stop can still be written, sales looked through for goods that come back, most of one good at one stop, rows for other
    // goods, rows on a page. No price, no days to pay and no credit limit is proposed.
    'bake_supplies' => ['back_days' => 7, 'sales_back' => 200, 'qty_max' => 100000, 'free_rows' => 2, 'per_page' => 30],

    // Batch 39 (M66.03): orders of schools (SchoolOrders\Support\SchoolSettings has all of them): goods on one book list, rows the form starts with, rows for goods on no list, goods offered to
    // choose from, most pupils of a class (against a typing slip), days that count as soon, hours of the morning notice, orders on a page.
    'school_orders' => ['list_lines' => 60, 'list_rows' => 12, 'free_rows' => 5, 'goods_max' => 3000, 'pupils_max' => 5000, 'soon_days' => 3, 'news_hours' => [7, 11], 'per_page' => 30],

    // Batch 39 (M65.03, M65.04): commission of an agent and recharge (MfsCommissions\Support\CommissionSettings has all of them): highest rate that can be typed in percent, most of one sum that came later and
    // of one purchase of balance in taka. Guards against a slip of the finger; no rate of a company is proposed anywhere.
    'mfs_commissions' => ['percent_max' => 20, 'sum_max' => 1000000, 'load_max' => 1000000, 'per_page' => 30],

    // Batch 39 (M64.04): new prices of companies (PriceChanges\Support\ChangeSettings has all of them): most goods on one form, days ahead a price can be planned, hours of the morning notice, quotations shown on one page.
    'price_changes' => ['rows_max' => 150, 'ahead_days' => 180, 'news_hours' => [7, 11], 'quotes_max' => 50, 'per_page' => 30],

    // Batch 39 (M64.05): quotations for big orders (BuildQuotes\Support\QuoteSettings has all of them): days a price is held when nobody says (a shop can write others on each quotation), longest, days before
    // the end that count as "soon over", lines of the form at the start, added at one press and at most.
    'build_quotes' => ['hold_days' => 7, 'hold_days_max' => 90, 'soon_days' => 2, 'lines' => 8, 'lines_more' => 6, 'lines_max' => 40, 'per_page' => 30],

    // Batch 40 (M67.01, M67.02): a bakery or sweet shop (BakeGoods\Support\BakeSettings has all of them): rows a recipe starts with and at most, rows for a good without a recipe, most of one good on a day and
    // most days a good keeps (guards against a slip of the finger), days back the end of a day can be written, hours of the morning notice of goods past their days, rows on a page. No shelf life, recipe or price.
    'bakery' => ['recipe_rows' => 8, 'recipe_max' => 40, 'free_rows' => 4, 'qty_max' => 1000000, 'shelf_max' => 1000, 'close_days' => 1, 'news_hours' => [7, 11], 'per_page' => 30],

    // Menu and recipes of a restaurant (M82.01, M82.03, batch 46): numbers only; no price, no portion and no recipe is proposed.
    'rest_menu' => ['units' => ['plate', 'piece'], 'raw_units' => ['kg', 'litre', 'piece'], 'sizes_max' => 6, 'paste_max' => 300, 'price_max' => 1000000, 'recipe_rows' => 8, 'recipe_max' => 40, 'qty_max' => 100000, 'cut_max' => 100, 'without_days' => 30],

    // Batch 40 (M68.01, M68.03): bookings of events (EventBookings\Support\EventSettings has all of them): days before an event the notice in the app goes at the start (a business may change it), its hours, how
    // far ahead and back a booking can be written, most guests (a guard against a slip of the finger), bookings on a page. control_guests: the Guest Control Order 1984 speaks of more guests than this, as told by a
    // lawyer in Prothom Alo, 27 June 2026 (prothomalo.com/lifestyle/8fnhk2qjh0); only a line on the page, to be confirmed. Rules on advance and calling off are typed by each business, none is proposed.
    'event_bookings' => ['remind_days' => 2, 'news_hours' => [7, 11], 'ahead_days' => 1100, 'back_days' => 60, 'guests_max' => 100000, 'control_guests' => 100, 'per_page' => 30],

    // Batch 40 (M67.05): wages of the makers of a bakery (BakerWages\Support\WageSettings has all of them): most of one rate and of one sum by hand or payment in taka (guards against a slip of the
    // finger), several who made one batch at most, the largest share of one. No wage is proposed by the software.
    'baker_wages' => ['max_rate' => 100000, 'max_sum' => 1000000, 'makers_max' => 10, 'share_max' => 100, 'per_page' => 30],

    // Batch 40 (M68.04): costs and teams of events (EventCosts\Support\CostSettings has all of them): rows of a bazar and of own goods on the form, rows of a list to buy at most, days back and ahead
    // that events are offered on the forms, most of one sum in taka (a guard against a slip of the finger). No price is proposed by the software.
    'event_costs' => ['bazar_rows' => 8, 'bazar_max' => 60, 'use_rows' => 6, 'buy_max' => 150, 'back_days' => 90, 'ahead_days' => 400, 'max_sum' => 10000000, 'per_page' => 30],

    // Batch 40 (M66.04): the season of a book shop and returns to publishers (BookSeasons\Support\SeasonSettings has all of them): goods on a page of the plan, longest season in days (the same days a year before must
    // not run into it), most planned of one good and highest "percent more" (guards against a slip of the finger), days before a publisher's last day of return the app says so and its hours, lines of purchases of one
    // supplier looked at for a return. No terms of any publisher are proposed.
    'book_seasons' => ['plan_rows' => 50, 'per_page' => 30, 'days_max' => 366, 'plan_max' => 1000000, 'more_max' => 500, 'notice_days' => 7, 'news_hours' => [7, 11], 'lines_max' => 3000],

    // Batch 41 (M69.01, M69.02): rooms and bookings of a hotel (HotelRooms\Support\HotelSettings has all of them): most kinds, rooms, rooms at one press and prices, highest price of a night in taka (guards against a
    // slip of the finger), how far ahead and back a booking can be written, most nights, rooms and people of one, days on a page of the calendar, hours of the morning notice. No price and no hour is proposed.
    'hotel' => ['types_max' => 100, 'rooms_max' => 1000, 'many_max' => 100, 'rates_max' => 300, 'price_max' => 10000000, 'ahead_days' => 730, 'back_days' => 60, 'nights_max' => 365, 'rooms_per_stay' => 50, 'people_max' => 1000, 'calendar_days' => 14, 'per_page' => 30, 'news_hours' => [7, 11]],

    // Batch 41 (M69.03): desk and guest book of a hotel (HotelGuests\Support\GuestSettings has all of them): hours after which a foreign guest without "form D sent" is pointed out in the app (the rule as printed says
    // 24 hours, Registration of Foreigners Rules 1966, rule 15; a lawyer has to confirm it), rows on the check-in form at the start, guests of one stay at most, longest list in days, rows on a page. How many days an
    // identity paper is kept is written by a super admin with the lawyer's opinion (/admin/hotel_papers), never here.
    'hotel_guests' => ['form_d_hours' => 18, 'rows' => 2, 'guests_max' => 40, 'list_days' => 92, 'per_page' => 50, 'photo_kb' => 8192, 'photo_side' => 1600],

    // Batch 41 (M68.05): things of a decorator and lending them for rent (EventGears\Support\GearSettings has all of them): days of the strip on the page of things, most things and most of one, most taka of one
    // price (guards against a slip of the finger), how far ahead and back a hire can be written, its longest time in days, hours of the morning notice. No rent, price or deposit is proposed.
    'event_gears' => ['strip_days' => 14, 'gears_max' => 200, 'qty_max' => 1000000, 'rate_max' => 10000000, 'ahead_days' => 1100, 'back_days' => 60, 'days_max' => 365, 'news_hours' => [7, 11], 'per_page' => 30],

    // Batch 41 (M69.04): bills of guests (HotelBills\Support\BillSettings has all of them): goods with a box of their own on the page "on the room", rows for others and for services, rows of the rules on calling off,
    // most of one line and highest price in taka (guards against a slip of the finger), days back that say what goes to rooms often. No price, advance or percent is proposed: a hotel types its own.
    'hotel_bills' => ['goods_shown' => 60, 'goods_rows' => 3, 'service_rows' => 2, 'rules_rows' => 6, 'qty_max' => 10000, 'price_max' => 10000000, 'often_days' => 60],

    // Batch 41 (M70.01, M70.02): a small factory (FactoryGoods\Support\FactorySettings has all of them): rows a list of materials starts with and at most, rows where what was used is typed without a list, most of one
    // good in an order, highest percent lost on the way and days ahead of an order (guards against a slip of the finger), hours of the morning notice of late orders, rows on a page. No material, waste rate or price.
    'factory' => ['bom_rows' => 8, 'bom_max' => 40, 'free_rows' => 4, 'qty_max' => 1000000, 'loss_max' => 100, 'ahead_days' => 730, 'news_hours' => [7, 11], 'per_page' => 30],

    // Batch 42 (M71.01): quotes and orders for furniture (FurnitureOrders\Support\FurnitureSettings has all of them): most kinds of furniture on one order and most of one, pictures of an order with their longest side
    // and size, highest price of one in taka (guards against a slip of the finger), rows on a page, hours of the morning notice. No price, advance or percent is proposed: a workshop types its own.
    'furniture_orders' => ['pieces_max' => 30, 'qty_max' => 5000, 'photos' => 4, 'photo_side' => 1600, 'photo_kb' => 8192, 'price_max' => 100000000, 'per_page' => 30, 'news_hours' => [7, 11]],

    // Batch 42 (M72.03): money given ahead at a brick kiln (BrickDadons\Support\DadonSettings has all of them): most taka at once and for a thousand bricks (guards against a slip of the finger), days back it can be
    // written, most people of a sardar, loans one settling can name. No sum, rate or share of wages to take off is proposed.
    'brick_dadons' => ['max_sum' => 5000000, 'max_rate' => 100000, 'back_days' => 400, 'people_max' => 2000, 'loans_max' => 90],

    // Batch 43 (M74.01): batches and lessons of a coaching centre (EduBatches\Support\BatchSettings has all of them): against a slip of the finger most seats and days ahead or back something can be written, rooms and subjects offered while
    // typing, rows on a page, days ahead offered for a lesson that is off or moved. No number of students, lessons or hours is proposed.
    'edu_batches' => ['seats_max' => 1000, 'ahead_days' => 1100, 'back_days' => 1100, 'rooms_shown' => 30, 'per_page' => 30, 'days_shown' => 28],

    // Batch 42 (M70.05): orders of buyers of a factory (FactoryBuyers\Support\BuyerSettings has all of them): days ahead a delivery can be planned (a guard against a slip of the finger), goods with a box of their own
    // on the form, goods offered at most, rows for others, rows on a page, orders on the page of deliveries, hours of the morning notice. No price, advance or discount is proposed.
    'factory_buyers' => ['ahead_days' => 730, 'goods_shown' => 40, 'goods_max' => 1000, 'free_rows' => 3, 'per_page' => 30, 'due_max' => 200, 'news_hours' => [7, 11]],

    // Batch 42 (M71.02, M71.04): wood and showroom of a furniture workshop (FurnitureGoods\Support\FurnitureSettings has all of them): rows a paper of measured wood starts with and at most, rows of a form of sawing or making, against a slip
    // of the finger the longest piece in feet, the widest side in inches, pieces of one row and most of one good, days the showroom looks back, rows on a page. No price, no size and no loss of sawing is proposed.
    'furniture' => ['tally_rows' => 6, 'tally_max' => 100, 'make_rows' => 5, 'make_max' => 40, 'length_max' => 100, 'inch_max' => 500, 'pieces_max' => 5000, 'qty_max' => 100000, 'sold_days' => 30, 'per_page' => 30],

    // Batch 42 (M72.01, M72.02): a brick kiln (BrickSeasons\Support\BrickSettings has all of them): most bricks in one entry (a guard against a slip of the finger), days ahead a season is planned, days shown on the
    // page of a season before "all", rows on a page, rows of goods on the form of coal burnt. No price, no wage, no number of bricks a day and no coal for a thousand bricks is proposed.
    'brick' => ['qty_max' => 10000000, 'ahead_days' => 730, 'days' => 14, 'per_page' => 30, 'use_rows' => 3],

    // Batch 43 (M72.04): bricks sorted by class (BrickGoods\Support\GoodsSettings has all of them): sortings on a page. No rate and no worth of a
    // thousand bricks is proposed; what a kiln reckons a thousand at is its own (businesses.settings brick.worth_paisa).
    'brick_goods' => ['per_page' => 30],

    // Batch 42 (M70.03, M71.03, M72.03): wages of a factory, a furniture workshop and a brick kiln (WorkWages\Support\WageSettings has all of them): most of one rate and of one sum in taka and most pieces of one
    // entry (guards against a slip of the finger), several who did one piece of work, the largest share of one, months of the attendance book that are looked at, rows on a page. No wage is proposed.
    'work_wages' => ['max_rate' => 100000, 'max_sum' => 1000000, 'qty_max' => 100000000, 'makers_max' => 10, 'share_max' => 100, 'months_back' => 12, 'per_page' => 30],

    // Batch 47 (M84.02): job cards of a garage (GarageJobs\Support\Settings): the rules a garage starts with (no work without the customer's yes, asked again for any increase), then most problems, lines and usual
    // work, the highest price in taka, days ahead a vehicle may be promised, days back a card may be written, rows of a list and of the mechanic's page.
    'garage_jobs' => ['defaults' => ['ask_yes' => 1, 'more_kind' => 'any', 'more_value' => '0', 'look_words' => '', 'slip_words' => ''], 'problems_max' => 15, 'lines_max' => 80, 'works_max' => 200, 'price_max_taka' => 9999999, 'promise_days_max' => 365, 'back_days_max' => 60, 'per_page' => 30, 'board_max' => 60],

    // Batch 47 (M84.04): mechanics of a garage (GarageMechanics\Support\MechanicSettings): most taka a fixed commission for one work can be (guards against a slip of the finger), people on one work, the largest
    // share, rows of a month on one page. No figure of a commission is proposed.
    'garage_mechanics' => ['fixed_max' => 100000, 'hands_max' => 6, 'share_max' => 100, 'rows_max' => 500],

    // Batch 44 (M74.03, M75.03): attendance and the book of days taught (EduDays\Support\DaySettings has all of them): days back anybody may write (older ones: who runs the batches, or the tutor), days of not coming one after the
    // other until the office is told, days looked at for it, minutes until an SMS goes by itself, extra lessons of a batch on one day, students on that list, months of the sheet.
    'edu_days' => ['back_days' => 7, 'in_a_row' => 3, 'look_back' => 45, 'sms_after' => 30, 'extra_max' => 4, 'missing_max' => 100, 'months_back' => 36],

    // Batch 43 (M73.01, M74.02): students of a school, madrasa or coaching centre (EduStudents\Support\EduSettings has all of them): the text of the consent that is shown now (a new text gets a new version), months
    // after leaving until a name is taken off by itself with its limits (24, an assumption to be confirmed), names searched at once, rows on a page, rows of a pasted list, days ahead of an admission.
    'edu_students' => ['consent_version' => '2026-12-2', 'consent_version_school' => '2026-12-1', 'wipe_months' => 24, 'wipe_min' => 6, 'wipe_max' => 120, 'search_max' => 3000, 'per_page' => 50, 'bulk_max' => 100, 'ahead_days' => 120, 'seats_max' => 1000],

    // Batch 44 (M74.04): pay of teachers of a coaching centre (EduPay\Support\PaySettings has all of them): the most for one class or student and the most added or taken off by hand in taka (a guard against a slip of the finger),
    // months back a month can be reckoned. No pay is proposed.
    'edu_pay' => ['per_page' => 30, 'pay_max' => 100, 'rows_on_page' => 24, 'max_rate' => 100000, 'max_more' => 1000000, 'months_back' => 24],

    // Batch 43 (M73.03): SMS to guardians (EduMessages\Support\MessageSettings has all of them): SMS in one go, guardians and students without consent shown on the page, hours in which SMS go, days on which the
    // monthly one still tries, longest own words, children told in one SMS, last SMS on the page of a student. Every switch starts off: each SMS costs the institution.
    'edu_messages' => ['sms_max' => 300, 'list_max' => 300, 'without_max' => 100, 'sms_hours' => [9, 20], 'tries' => 3, 'words_max' => 100, 'children' => 4, 'last' => 5],

    // Batch 44 (M76.01): patients, hours and serials of a doctor's chamber (ChamberPatients\Support\ChamberSettings has all of them): the text of the consent that is shown now (a new text gets a new version), the most
    // months a super admin can write in the gate, days ahead and back a serial can be given for, hours in which SMS go and those of the evening before. Every SMS starts off; no hours, no number of patients, no minutes
    // and no months are proposed.
    // Batch 45: diag_consent_version is the text of a diagnostic centre (lang diag_patients.consent).
    'chamber' => ['places_max' => 10 /* batch 45: chambers of one doctor */, 'consent_version' => '2026-12-1', 'diag_consent_version' => '2026-12-2', 'keep_months_max' => 240, 'per_page' => 50, 'ahead_days' => 180, 'back_days' => 31, 'day_max' => 500, 'book_days' => 14, 'coming_days' => 90, 'sms_hours' => [8, 22], 'evening_hours' => [18, 21]],

    // Batch 45 (M77.05): papers of a diagnostic centre (DiagReady\Support\ReadySettings has all of them): days for which papers that were handed over stay in the list, minutes between the last tick and the SMS that goes by
    // itself, days after which papers that are ready get none by itself any more, hours in which SMS go. Every SMS starts off.
    'diag_ready' => ['per_page' => 30, 'by_test_max' => 500, 'handed_days' => 7, 'wait_minutes' => 30, 'fresh_days' => 2, 'sms_hours' => [9, 21], 'sms_max' => 300],

    // Batch 44 (M76.02): visit fees of a doctor's chamber (ChamberFees\Support\VisitFeeSettings has all of them): the most for one visit in taka (a guard against a slip of the finger), days back that the list "not taken yet" looks,
    // the longest rule in days, rows on a page. No fee is proposed; how much less the desk may take is a setting of the chamber and starts at nothing.
    'chamber_fees' => ['money_max' => 100000, 'unpaid_days' => 7, 'within_max' => 365, 'per_page' => 50],

    // Batch 45 (M77.01, M77.02): tests and bills of a diagnostic centre (DiagTests\Support\Tests, DiagBills\Support\DiagBillSettings have all of them): the most for one test in taka and the most hours until its papers
    // (guards against a slip of the finger), tests of a centre, lines pasted at once, tests of one bill, days that papers can be promised ahead. No price and no discount stands here.
    'diag_tests' => ['price_max' => 1000000, 'hours_max' => 2160, 'tests_max' => 1000, 'paste_max' => 200, 'per_page' => 50],
    'diag_bills' => ['tests_max' => 50, 'ready_days' => 90, 'per_page' => 50],

    // Batch 45 (M78.03): vaccines of a vet clinic (VetVaccines\Support\SmsRules has all of them): SMS before the day start off; before = days before (1 to 7), hours in which they go, SMS of one run, the hour of
    // the notice in the app, days the list looks ahead. After how long a vaccine is given again stands nowhere here: that is the clinic's own list.
    'vet_sms' => ['sms' => 0, 'before' => 1, 'sms_day' => 50, 'sms_month' => 1000, 'before_max' => 7, 'sms_from' => 9, 'sms_until' => 21, 'sms_batch' => 20, 'notice_time' => '08:00', 'ahead_days' => 30],
    // Batch 47 (M84.05): SMS of a garage to its customers (GarageReminders\Support\SmsRules has all of them): both switches off, days and limits empty until the owner types them; hours, minutes
    // "ready" waits after the press, days after which it is not sent any more, hour of the notice in the app, hour at which the guesses by km are worked out anew.
    'garage_sms' => ['ready' => 0, 'service' => 0, 'before' => null, 'sms_day' => null, 'sms_month' => null, 'before_max' => 30, 'sms_day_max' => 500, 'sms_month_max' => 10000, 'sms_from' => 9, 'sms_until' => 20, 'ready_wait_minutes' => 5, 'ready_late_days' => 3, 'notice_time' => '08:05', 'refresh_time' => '01:20'],

    // Batch 43 (M73.02, M74.02): fees of students (EduFees\Support\FeeSettings has all of them): most of one fee or receipt in taka (a guard against a slip of the finger), months paid ahead at most, months back a month
    // can be set, students one press can ask, students a search shows, fees on one receipt, rows on a page; "start" is what a business begins with: until which day of a month its fee is expected (10, to be confirmed)
    // and that a month is set by itself on its first day once a monthly fee has a sum. No fee and no discount is proposed.
    'edu_fees' => ['money_max' => 1000000, 'ahead_max' => 12, 'back_months' => 12, 'ask_max' => 3000, 'found_max' => 40, 'lines_max' => 200, 'per_page' => 30, 'start' => ['due_day' => 10, 'auto' => true]],
];
