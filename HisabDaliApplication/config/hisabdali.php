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
            'manager' => 10,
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
            'moved_to_stock' => ['5900'],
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
            'expense' => ['5175', '5230', '5240', '5910', '5920', '5010', '5900'],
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
                'accounts' => ['1120', '2100', '2110'],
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
        'roles' => ['customer', 'supplier', 'worker', 'landlord', 'lender', 'borrower', 'driver', 'guarantor'],
        'role_modules' => [
            'worker' => ['M07', 'M79'],
            'landlord' => ['M05'],
        ],
        'hidden_roles' => [],
        'role_accounts' => [
            'customer' => ['1100'],
            'supplier' => ['2010'],
            'worker' => ['2020', '1110'],
            'landlord' => ['2010'],
            'lender' => ['2100', '2110'],
            'borrower' => ['1120'],
            'driver' => ['2020', '1110'],
            'guarantor' => [],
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
        'staff_roles' => ['worker'],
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
        'purposes' => ['statement', 'dues_reminder', 'receipt', 'manual'],
        'gateway' => env('HISAB_SMS_GATEWAY', 'log'),
        'sender_id' => NULL,
        'bulksmsbd' => [
            'url' => 'https://bulksmsbd.net/api/smsapi',
            'timeout' => 8,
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

    'sms_purchases' => [
        'quantity_max' => 20,
        'cancel_after_days' => 7,
        'number_prefix' => 'SO',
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
