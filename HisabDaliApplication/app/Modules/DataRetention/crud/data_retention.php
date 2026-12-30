<?php

// M26.06 Data classification, hosting location and retention (SRS R1 Part
// 2b M26.06, Part 1 §5.9, admin page PG-D21 "সংরক্ষণকাল"). One row per
// class of data (account, financial records, location/GPS, messages, AI
// inputs, audit log, documents ...): how sensitive it is, where it is
// hosted, how many months it is kept, what happens at the end, the legal
// basis and the outside services (processors) it goes to. Seeded from the
// SRS (BR-M26.06-02, BR-M26.06-05, §5.9). Other modules read it through
// App\Support\Privacy\Retention::for($classKey).
// Generated with the hisab:crud generator (artisan was not available where
// it was built: php /tmp/w/gen.php), then hand-edited (keep when
// regenerating): no delete; the key is set once; a reason on every save and
// a history row with who, when and the values before and after
// (data_class_changes), also written to the audit log; the sensitivity and
// partner chips.

return [
    'model' => 'DataClass',
    'table' => 'data_classes',
    'route' => 'data_retention',
    'area' => 'admin',
    'module' => 'M26.06',
    'permission' => 'admin.settings',
    'menu' => false,
    'order_by' => ['sort' => 'asc', 'key' => 'asc'],

    'fields' => [
        // Stable code other modules read (Retention::for('otp')). Never renamed.
        'key' => ['type' => 'code', 'max' => 40, 'required' => true, 'unique' => true, 'editable' => false, 'searchable' => true, 'help' => true],
        'name_bn' => ['type' => 'text', 'max' => 80, 'required' => true, 'searchable' => true],
        'name_en' => ['type' => 'text', 'max' => 80, 'required' => true, 'searchable' => true],
        // Part 1 §5.9 classes.
        'sensitivity' => ['type' => 'select', 'required' => true, 'options' => ['public', 'business_confidential', 'personal', 'sensitive_personal', 'secret', 'log'], 'default' => 'personal', 'help' => true],
        // Which tables hold it, as text: "otp_requests, sync_batches".
        'tables' => ['type' => 'text', 'max' => 16000, 'searchable' => true, 'list' => false, 'help' => true],
        'hosting_location' => ['type' => 'text', 'max' => 150, 'required' => true, 'help' => true],
        // Empty: kept while the account or business exists.
        'retention_months' => ['type' => 'integer', 'min' => 1, 'max' => 1200, 'help' => true],
        'end_action' => ['type' => 'select', 'required' => true, 'options' => ['delete', 'anonymise', 'keep_for_law'], 'default' => 'delete', 'help' => true],
        'legal_basis' => ['type' => 'longtext', 'max' => 1000, 'required' => true, 'list' => false, 'help' => true],
        'partners' => ['type' => 'checkboxes', 'options' => ['sms_provider', 'ai_provider', 'gps_partner', 'push_service', 'object_storage', 'error_tracking', 'log_store', 'backup_storage', 'app_store'], 'list' => false, 'help' => true],
        'sort' => ['type' => 'integer', 'min' => 0, 'max' => 32767, 'required' => true, 'default' => 100, 'list' => false],
    ],

    'labels' => [
        'bn' => [
            'title' => 'ডাটার শ্রেণি ও সংরক্ষণকাল',
            'singular' => 'ডাটার শ্রেণি',
            'fields' => [
                'key' => 'কোড',
                'name_bn' => 'নাম (বাংলা)',
                'name_en' => 'নাম (ইংরেজি)',
                'sensitivity' => 'কতটা সংবেদনশীল',
                'tables' => 'কোন টেবিলে থাকে',
                'hosting_location' => 'কোথায় রাখা হয়',
                'retention_months' => 'কত মাস রাখা হবে',
                'end_action' => 'সময় শেষে কী হবে',
                'legal_basis' => 'আইনি ভিত্তি ও নোট',
                'partners' => 'বাইরের কোন সেবায় যায়',
                'sort' => 'ক্রম',
            ],
            'options' => [
                'sensitivity' => [
                    'public' => 'সবার জন্য খোলা', 'business_confidential' => 'ব্যবসার গোপন', 'personal' => 'ব্যক্তিগত',
                    'sensitive_personal' => 'সংবেদনশীল ব্যক্তিগত', 'secret' => 'গোপন চাবি ও কোড', 'log' => 'লগ',
                ],
                'end_action' => ['delete' => 'মুছে ফেলা', 'anonymise' => 'নাম-পরিচয় মুছে রাখা', 'keep_for_law' => 'আইনের জন্য রাখা'],
                'partners' => [
                    'sms_provider' => 'SMS সেবা', 'ai_provider' => 'AI সেবা', 'gps_partner' => 'GPS পার্টনার',
                    'push_service' => 'পুশ নোটিফিকেশন', 'object_storage' => 'ফাইল রাখার জায়গা', 'error_tracking' => 'ভুল খোঁজার সেবা',
                    'log_store' => 'লগ ও নজরদারি', 'backup_storage' => 'ব্যাকআপের জায়গা', 'app_store' => 'Google Play',
                ],
            ],
            'help' => [
                'key' => 'ছোট হাতের ইংরেজি অক্ষর, সংখ্যা আর _ (যেমন otp)। অন্য মডিউল এই কোড দিয়ে পড়ে, পরে বদলানো যাবে না।',
                'sensitivity' => 'সংবেদনশীল ব্যক্তিগত তথ্য (মোবাইল, NID, ব্যাংক নম্বর) এনক্রিপ্ট করে রাখা হয়।',
                'tables' => 'কমা দিয়ে টেবিলের নাম, যেমন: otp_requests, sync_batches।',
                'hosting_location' => 'দেশ আর সেবাদাতা, যেমন: বাংলাদেশ, নিজস্ব সার্ভার।',
                'retention_months' => 'খালি রাখলে: অ্যাকাউন্ট বা ব্যবসা যতদিন আছে ততদিন।',
                'end_action' => 'সময় শেষে রাতের কাজ এটা করবে। আইনের জন্য রাখা ডাটা মোছা হয় না।',
                'legal_basis' => 'কেন রাখা হয়, কোন আইন বা নিয়মে, আর কোনো বিশেষ কথা।',
                'partners' => 'এই ডাটার কিছু অংশ যেসব বাইরের সেবায় যায়।',
            ],
        ],
        'en' => [
            'title' => 'Data classes and retention',
            'singular' => 'Data class',
            'fields' => [
                'key' => 'Code',
                'name_bn' => 'Name (Bangla)',
                'name_en' => 'Name (English)',
                'sensitivity' => 'Sensitivity',
                'tables' => 'Tables',
                'hosting_location' => 'Where it is hosted',
                'retention_months' => 'Kept for (months)',
                'end_action' => 'At the end',
                'legal_basis' => 'Legal basis and notes',
                'partners' => 'Outside services it goes to',
                'sort' => 'Sort order',
            ],
            'options' => [
                'sensitivity' => [
                    'public' => 'Public', 'business_confidential' => 'Business confidential', 'personal' => 'Personal',
                    'sensitive_personal' => 'Sensitive personal', 'secret' => 'Secrets', 'log' => 'Logs',
                ],
                'end_action' => ['delete' => 'Delete', 'anonymise' => 'Anonymise', 'keep_for_law' => 'Keep for the law'],
                'partners' => [
                    'sms_provider' => 'SMS provider', 'ai_provider' => 'AI provider', 'gps_partner' => 'GPS partner',
                    'push_service' => 'Push service', 'object_storage' => 'File storage', 'error_tracking' => 'Error tracking',
                    'log_store' => 'Logs and monitoring', 'backup_storage' => 'Backup storage', 'app_store' => 'Google Play',
                ],
            ],
            'help' => [
                'key' => 'Lower-case English letters, digits and _ (for example otp). Other modules read it by this code; cannot be changed later.',
                'sensitivity' => 'Sensitive personal data (mobile, NID, bank numbers) is stored encrypted.',
                'tables' => 'Table names separated by commas, for example: otp_requests, sync_batches.',
                'hosting_location' => 'Country and provider, for example: Bangladesh, own server.',
                'retention_months' => 'Leave empty for: as long as the account or business exists.',
                'end_action' => 'What the nightly job does at the end. Data kept for the law is not deleted.',
                'legal_basis' => 'Why it is kept, under which law or rule, and any special note.',
                'partners' => 'Outside services that receive some of this data.',
            ],
        ],
    ],

    'examples' => [
        ['key' => 'otp', 'name_bn' => 'OTP কোড', 'name_en' => 'OTP codes', 'sensitivity' => 'secret', 'tables' => 'otp_requests', 'hosting_location' => 'বাংলাদেশ, নিজস্ব সার্ভার', 'retention_months' => 1, 'end_action' => 'delete', 'legal_basis' => 'শুধু সাইন-ইন যাচাইয়ের জন্য; ৩০ দিন পরে প্রতি রাতে মোছা হয়।', 'partners' => ['sms_provider'], 'sort' => 10],
        ['key' => 'gps_points', 'name_bn' => 'জমির GPS', 'name_en' => 'Plot GPS points', 'sensitivity' => 'personal', 'tables' => 'plots', 'hosting_location' => 'বাংলাদেশ, নিজস্ব সার্ভার', 'retention_months' => null, 'end_action' => 'anonymise', 'legal_basis' => 'জমির মাপের জন্য; R1-এ কোনো GPS পার্টনার নেই।', 'partners' => [], 'sort' => 20],
    ],
];
