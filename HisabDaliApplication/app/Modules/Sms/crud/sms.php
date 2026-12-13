<?php

// M22.06 Business SMS log "SMS-এর হিসাব" (SRS R1 Part 7 §7.7) and M22.07
// SMS balance (§7.8). Business panel.
// Generated with: php artisan hisab:crud sms (by php /tmp/w/gen.php in the
// build box). Hand-added after generating (keep when regenerating): rows are
// written only by App\Modules\Sms\Support\BusinessSms (no create, edit or
// delete page); the list filters by date, purpose and status; the owner can
// set a sent message's delivery status by hand and a failure within 24 hours
// gives the segments back (BR-M22.06-02); the balance page with the wallet
// entries and the owner's low-balance limit (M22.07) is written by hand.

return [
    'model' => 'SmsMessage',
    'table' => 'sms_messages',
    'route' => 'sms',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M22.06',
    'permission' => 'core.notification.sms',
    'order_by' => ['created_at' => 'desc'],

    'fields' => [
        'mobile' => ['type' => 'mobile', 'required' => true, 'searchable' => true, 'editable' => false],
        'body' => ['type' => 'longtext', 'min' => 1, 'max' => 1000, 'required' => true, 'searchable' => true, 'editable' => false],
        'segments' => ['type' => 'integer', 'min' => 1, 'max' => 15, 'required' => true, 'editable' => false],
        'purpose' => ['type' => 'select', 'options' => ['statement', 'dues_reminder', 'receipt', 'manual'], 'required' => true, 'editable' => false],
        'status' => ['type' => 'select', 'options' => ['queued', 'sent', 'delivered', 'failed', 'no_balance'], 'form' => false, 'default' => 'queued'],
    ],

    'labels' => [
        'bn' => [
            'title' => 'SMS-এর হিসাব',
            'singular' => 'SMS',
            'fields' => ['mobile' => 'মোবাইল', 'body' => 'লেখা', 'segments' => 'কয়টি SMS', 'purpose' => 'কী জন্য', 'status' => 'অবস্থা'],
            'options' => [
                'purpose' => ['statement' => 'লেনদেনের হিসাব', 'dues_reminder' => 'বাকির রিমাইন্ডার', 'receipt' => 'রসিদ', 'manual' => 'নিজে পাঠানো'],
                'status' => ['queued' => 'পাঠানো হচ্ছে', 'sent' => 'পাঠানো হয়েছে', 'delivered' => 'পৌঁছেছে', 'failed' => 'যায়নি', 'no_balance' => 'ব্যালেন্স নেই'],
            ],
        ],
        'en' => [
            'title' => 'SMS log',
            'singular' => 'SMS',
            'fields' => ['mobile' => 'Mobile', 'body' => 'Text', 'segments' => 'SMS count', 'purpose' => 'Purpose', 'status' => 'Status'],
            'options' => [
                'purpose' => ['statement' => 'Statement', 'dues_reminder' => 'Dues reminder', 'receipt' => 'Receipt', 'manual' => 'Sent by hand'],
                'status' => ['queued' => 'Sending', 'sent' => 'Sent', 'delivered' => 'Delivered', 'failed' => 'Not sent', 'no_balance' => 'No balance'],
            ],
        ],
    ],

    // SRS AC-M10.05-01: রহিম gets "আপনার বাকি ৳২,৫০০.০০" (one Bangla segment).
    'examples' => [
        ['mobile' => '01712345678', 'body' => 'রহিম ট্রেডার্স: আপনার বাকি ৳২,৫০০.০০। ধন্যবাদ।', 'segments' => '1', 'purpose' => 'statement'],
        ['mobile' => '01812345678', 'body' => 'Rahim Traders: your due is Tk 1,200.00. Thank you.', 'segments' => '1', 'purpose' => 'dues_reminder'],
    ],

    'menu' => false,
];
