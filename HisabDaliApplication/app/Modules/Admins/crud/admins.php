<?php

// M24.01 Admin users and platform roles (SRS R1 Part 2b, PG-D02). HisabDali staff who work in
// /admin. A person gets admin access when an existing account (by mobile)
// is given one or more platform roles (App\Support\Access\PlatformRoles).
// Generated with: php artisan hisab:crud admins. Hand-added after generating
// (keep when regenerating): user_id, the reason rule (10+ characters), "at
// least 2 super admins stay", stop / restore, authenticator reset.

return [
    'model' => 'PlatformAdmin',
    // Used by other modules too, so the model stays in app/Models.
    'shared_model' => true,
    'table' => 'platform_admins',
    'route' => 'admins',
    'area' => 'admin',
    'permission' => 'admin.admin_user',
    'module' => 'M24.01',
    'order_by' => ['status' => 'asc', 'name' => 'asc'],

    'fields' => [
        // Must belong to an existing account; filled from that account.
        'mobile' => ['type' => 'mobile', 'required' => true, 'unique' => true, 'editable' => false, 'searchable' => true, 'help' => true],
        'name' => ['type' => 'name', 'form' => false, 'searchable' => true],
        'roles' => ['type' => 'checkboxes', 'required' => true, 'options' => ['super', 'operations', 'support', 'content', 'rollout', 'finance', 'verification', 'agronomist'], 'help' => true],
        // Why this person gets (or loses) access; kept with the change log.
        'reason' => ['type' => 'text', 'max' => 250, 'required' => true, 'list' => false, 'help' => true],
        'status' => ['type' => 'select', 'options' => ['active', 'inactive'], 'form' => false, 'default' => 'active'],
    ],

    'labels' => [
        'bn' => [
            'title' => 'অ্যাডমিন ব্যবহারকারী',
            'singular' => 'অ্যাডমিন',
            'fields' => [
                'mobile' => 'মোবাইল নম্বর',
                'name' => 'নাম',
                'roles' => 'ভূমিকা',
                'reason' => 'কারণ',
                'status' => 'অবস্থা',
            ],
            'options' => [
                'roles' => [
                    'super' => 'সুপার অ্যাডমিন',
                    'operations' => 'অপারেশনস',
                    'support' => 'সাপোর্ট',
                    'content' => 'কনটেন্ট',
                    'rollout' => 'রোলআউট',
                    'finance' => 'ফাইন্যান্স',
                    'verification' => 'যাচাই',
                    'agronomist' => 'কৃষি বিশেষজ্ঞ',
                ],
                'status' => ['active' => 'চালু', 'inactive' => 'বন্ধ'],
            ],
            'help' => [
                'mobile' => 'এই নম্বরে আগে থেকেই হিসাবডালি অ্যাকাউন্ট থাকতে হবে।',
                'roles' => 'যত কম দরকার তত কম দিন। সুপার অ্যাডমিন সব পারে।',
                'reason' => 'কেন এই সুযোগ দিচ্ছেন, অন্তত ১০ অক্ষরে। পরিবর্তনের খাতায় থাকবে।',
            ],
            // Hand-added messages (kept when the definition is regenerated).
            'intro' => 'হিসাবডালির যারা অ্যাডমিন প্যানেলে কাজ করেন। সব সময় অন্তত ২ জন সুপার অ্যাডমিন থাকতে হয়।',
            'grant' => 'অ্যাডমিন সুযোগ দিন',
            'granted' => ':name-কে অ্যাডমিন সুযোগ দেওয়া হয়েছে। প্রথম লগইনে তিনি authenticator app যুক্ত করবেন।',
            'no_account' => 'এই নম্বরে চালু কোনো অ্যাকাউন্ট নেই। আগে hisabdali.com-এ অ্যাকাউন্ট খুলতে হবে।',
            'min_supers' => 'অন্তত :min জন চালু সুপার অ্যাডমিন থাকতে হয়। আগে আরেকজনকে সুপার অ্যাডমিন করুন।',
            'not_self' => 'নিজের অ্যাডমিন সুযোগ নিজে বদলানো যায় না। আরেকজন সুপার অ্যাডমিন করবেন।',
            'stop' => 'সুযোগ বন্ধ করুন',
            'restore' => 'আবার চালু করুন',
            'stopped' => ':name-এর অ্যাডমিন সুযোগ বন্ধ হয়েছে।',
            'restored' => ':name-এর অ্যাডমিন সুযোগ আবার চালু হয়েছে।',
            'mfa' => 'Authenticator',
            'mfa_linked' => 'যুক্ত',
            'mfa_not_linked' => 'এখনো যুক্ত হয়নি',
            'mfa_reset_button' => 'Authenticator রিসেট',
            'mfa_reset' => ':name-এর authenticator রিসেট হয়েছে। পরের লগইনে নতুন করে যুক্ত করবেন।',
            'what_they_can' => 'যা যা পারবেন',
            'granted_by' => 'সুযোগ দিয়েছেন',
            'last_login' => 'শেষ লগইন',
        ],
        'en' => [
            'title' => 'Admin users',
            'singular' => 'Admin',
            'fields' => [
                'mobile' => 'Mobile number',
                'name' => 'Name',
                'roles' => 'Roles',
                'reason' => 'Reason',
                'status' => 'Status',
            ],
            'options' => [
                'roles' => [
                    'super' => 'Super admin',
                    'operations' => 'Operations',
                    'support' => 'Support',
                    'content' => 'Content',
                    'rollout' => 'Rollout',
                    'finance' => 'Finance',
                    'verification' => 'Verification',
                    'agronomist' => 'Farm expert',
                ],
                'status' => ['active' => 'Active', 'inactive' => 'Stopped'],
            ],
            'help' => [
                'mobile' => 'This number must already have a HisabDali account.',
                'roles' => 'Give as little as the work needs. A super admin can do everything.',
                'reason' => 'Why this access is given, at least 10 characters. Kept in the change log.',
            ],
            // Hand-added messages (kept when the definition is regenerated).
            'intro' => 'HisabDali staff who work in the admin panel. There must always be at least 2 super admins.',
            'grant' => 'Give admin access',
            'granted' => ':name now has admin access. They link an authenticator app at first sign-in.',
            'no_account' => 'No active account has this number. They need a hisabdali.com account first.',
            'min_supers' => 'There must be at least :min active super admins. Make someone else a super admin first.',
            'not_self' => 'You can\'t change your own admin access. Another super admin will do it.',
            'stop' => 'Stop access',
            'restore' => 'Give access back',
            'stopped' => ':name\'s admin access was stopped.',
            'restored' => ':name\'s admin access is back on.',
            'mfa' => 'Authenticator',
            'mfa_linked' => 'Linked',
            'mfa_not_linked' => 'Not linked yet',
            'mfa_reset_button' => 'Reset authenticator',
            'mfa_reset' => ':name\'s authenticator was reset. They link a new one at next sign-in.',
            'what_they_can' => 'What they can do',
            'granted_by' => 'Given by',
            'last_login' => 'Last sign-in',
        ],
    ],

    'examples' => [
        ['mobile' => '01711000021', 'roles' => ['support'], 'reason' => 'সাপোর্ট টিমে নতুন যোগ দিয়েছেন'],
        ['mobile' => '01711000022', 'roles' => ['content', 'rollout'], 'reason' => 'কনটেন্ট আর রোলআউট দেখবেন'],
    ],
];
