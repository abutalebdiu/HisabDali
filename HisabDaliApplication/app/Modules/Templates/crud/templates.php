<?php

// M22.01 / M22.03 SMS and notification templates (SRS R1 Part 2b M22.01,
// Part 3a M22.03, Part 6a §7.5; admin page PG-D14, menu "SMS ও নোটিফিকেশন").
// Every text the platform sends (SMS, in-app, push) comes from a template
// with a Bangla and an English text and {placeholders}. Owner's rule: a
// business sends SMS only from an SMS pack bought from HisabDali (provider
// Bulk SMS BD); OTP and security SMS are paid by the platform ("paid_by").
// Generated with the hisab:crud generator (artisan was not available where
// it was built: php /tmp/w/gen.php), then hand-edited (keep when
// regenerating): key and channel are set once; each save makes a new
// version (notification_template_versions) and old versions stay
// viewable and can be brought back; switch on/off in place of delete; the
// SMS length counter (Support/SmsCounter.php and the form script); the
// placeholder check; the preview with sample values.

return [
    'model' => 'NotificationTemplate',
    'table' => 'notification_templates',
    'route' => 'templates',
    'area' => 'admin',
    'module' => 'M22.01',
    'permission' => 'admin.content',
    'order_by' => ['key' => 'asc', 'channel' => 'asc'],

    'fields' => [
        // Stable code such as otp.code or party.dues_reminder. Never renamed.
        'key' => ['type' => 'code', 'max' => 80, 'required' => true, 'editable' => false, 'searchable' => true, 'help' => true],
        'channel' => ['type' => 'select', 'required' => true, 'options' => ['sms', 'in_app', 'push'], 'default' => 'sms', 'editable' => false, 'help' => true],
        'name_bn' => ['type' => 'text', 'max' => 80, 'required' => true, 'searchable' => true],
        'name_en' => ['type' => 'text', 'max' => 80, 'required' => true, 'searchable' => true],
        // Who pays for an SMS: the platform (OTP, security) or the business's SMS pack.
        'paid_by' => ['type' => 'select', 'required' => true, 'options' => ['platform', 'business'], 'default' => 'business', 'help' => true],
        // Allowed {placeholders}, typed as "name, amount, business"; stored as a JSON list.
        'placeholders' => ['type' => 'text', 'max' => 300, 'help' => true, 'list' => false],
        'max_segments' => ['type' => 'integer', 'min' => 1, 'max' => 4, 'default' => 2, 'help' => true, 'list' => false],
        // Needed for in-app messages only.
        'title_bn' => ['type' => 'text', 'max' => 40, 'help' => true, 'list' => false],
        'title_en' => ['type' => 'text', 'max' => 40, 'list' => false],
        'body_bn' => ['type' => 'longtext', 'max' => 2000, 'required' => true, 'searchable' => true, 'list' => false],
        // Empty: the Bangla text is used for English too (FR-M22.03-03).
        'body_en' => ['type' => 'longtext', 'max' => 2000, 'help' => true, 'list' => false],
        'status' => ['type' => 'select', 'options' => ['active', 'off'], 'form' => false, 'default' => 'active'],
    ],

    'labels' => [
        'bn' => [
            'title' => 'SMS ও নোটিফিকেশন',
            'singular' => 'টেমপ্লেট',
            'fields' => [
                'key' => 'কোড',
                'channel' => 'মাধ্যম',
                'name_bn' => 'নাম (বাংলা)',
                'name_en' => 'নাম (ইংরেজি)',
                'paid_by' => 'SMS-এর খরচ কে দেয়',
                'placeholders' => 'যে চিহ্ন বসানো যায়',
                'max_segments' => 'সর্বোচ্চ কয়টা SMS',
                'title_bn' => 'শিরোনাম (বাংলা)',
                'title_en' => 'শিরোনাম (ইংরেজি)',
                'body_bn' => 'লেখা (বাংলা)',
                'body_en' => 'লেখা (ইংরেজি)',
                'status' => 'অবস্থা',
            ],
            'options' => [
                'channel' => ['sms' => 'SMS', 'in_app' => 'অ্যাপের ভেতরে', 'push' => 'ফোনে নোটিফিকেশন'],
                'paid_by' => ['platform' => 'হিসাবডালি (OTP ও নিরাপত্তা)', 'business' => 'ব্যবসার SMS প্যাক থেকে'],
                'status' => ['active' => 'চালু', 'off' => 'বন্ধ'],
            ],
            'help' => [
                'key' => 'ছোট হাতের ইংরেজি অক্ষর, সংখ্যা, _ আর . (যেমন party.dues_reminder)। পরে বদলানো যাবে না।',
                'channel' => 'কোন পথে যাবে। পরে বদলানো যাবে না।',
                'paid_by' => 'OTP আর নিরাপত্তার SMS-এর খরচ হিসাবডালি দেয়। বাকি সব SMS যায় ব্যবসার কেনা SMS প্যাক থেকে।',
                'placeholders' => 'কমা দিয়ে লিখুন, যেমন: name, amount, business। লেখায় {name} এভাবে বসবে।',
                'max_segments' => 'শুধু SMS-এর জন্য। এর বেশি লম্বা হলে সেভ হবে না।',
                'title_bn' => 'শুধু অ্যাপের ভেতরের বার্তায় লাগে।',
                'body_en' => 'খালি রাখলে ইংরেজিতেও বাংলা লেখাটাই যাবে।',
            ],
        ],
        'en' => [
            'title' => 'SMS and notifications',
            'singular' => 'Template',
            'fields' => [
                'key' => 'Code',
                'channel' => 'Channel',
                'name_bn' => 'Name (Bangla)',
                'name_en' => 'Name (English)',
                'paid_by' => 'Who pays for the SMS',
                'placeholders' => 'Allowed placeholders',
                'max_segments' => 'Most SMS parts',
                'title_bn' => 'Title (Bangla)',
                'title_en' => 'Title (English)',
                'body_bn' => 'Text (Bangla)',
                'body_en' => 'Text (English)',
                'status' => 'Status',
            ],
            'options' => [
                'channel' => ['sms' => 'SMS', 'in_app' => 'In the app', 'push' => 'Phone notification'],
                'paid_by' => ['platform' => 'HisabDali (OTP and security)', 'business' => 'The business\'s SMS pack'],
                'status' => ['active' => 'Active', 'off' => 'Off'],
            ],
            'help' => [
                'key' => 'Lower-case English letters, digits, _ and . (for example party.dues_reminder). Cannot be changed later.',
                'channel' => 'How it goes out. Cannot be changed later.',
                'paid_by' => 'HisabDali pays for OTP and security SMS. Every other SMS comes from the SMS pack the business bought.',
                'placeholders' => 'Separate with commas, for example: name, amount, business. In the text write {name}.',
                'max_segments' => 'SMS only. A longer text is not saved.',
                'title_bn' => 'Needed for in-app messages only.',
                'body_en' => 'Leave empty to send the Bangla text in English too.',
            ],
        ],
    ],

    // Two valid records for the generated test.
    'examples' => [
        ['key' => 'party.dues_reminder', 'channel' => 'sms', 'name_bn' => 'বাকির তাগাদা', 'name_en' => 'Dues reminder', 'paid_by' => 'business', 'placeholders' => 'business, amount, phone', 'max_segments' => 2, 'title_bn' => null, 'title_en' => null, 'body_bn' => '{business}: আপনার কাছে বাকি ৳{amount}। সুবিধামতো দিয়ে দিন। ফোন: {phone}', 'body_en' => '{business}: you owe Tk {amount}. Please pay when you can. Phone: {phone}'],
        ['key' => 'billing.payment_received', 'channel' => 'in_app', 'name_bn' => 'টাকা পেয়েছি', 'name_en' => 'Payment received', 'paid_by' => 'platform', 'placeholders' => 'amount, month', 'max_segments' => 1, 'title_bn' => 'টাকা পেয়েছি', 'title_en' => 'Payment received', 'body_bn' => '{month} মাসের ৳{amount} পেয়েছি। ধন্যবাদ।', 'body_en' => 'We received Tk {amount} for {month}. Thank you.'],
    ],
];
