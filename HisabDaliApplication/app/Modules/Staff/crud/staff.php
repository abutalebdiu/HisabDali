<?php

// M02.02 Staff and invites (SRS R1 Part 2a, PG-W21 "Staff" tab).
// Business panel. One row per person per business: invited -> active ->
// removed. The invite lives on the same row (build note in
// Plan/srs/SRS_R1_Part2a.md: invites merged into memberships).
// Generated with: php artisan hisab:crud staff. Hand-added after generating
// (keep when regenerating): user_id, invited_by, invite dates and resend
// count, removed reason, the invite SMS (sample), resend, stop and restore,
// the Owner row that can't be changed.

return [
    'model' => 'Membership',
    // Used by other modules too, so the model stays in app/Models.
    'shared_model' => true,
    'table' => 'memberships',
    'route' => 'staff',
    'area' => 'panel',
    'scope' => 'business',
    'permission' => 'core.business.member',
    'module' => 'M02.02',
    'order_by' => ['status' => 'asc', 'name' => 'asc'],

    'fields' => [
        'name' => ['type' => 'name', 'required' => true, 'searchable' => true],
        // The invite goes to this number; it can't change after the invite.
        'mobile' => ['type' => 'mobile', 'required' => true, 'unique' => true, 'editable' => false, 'searchable' => true, 'help' => true],
        'role_id' => ['type' => 'relation', 'model' => 'Role', 'table' => 'roles', 'required' => true, 'help' => true],
        'status' => ['type' => 'select', 'options' => ['invited', 'active', 'removed'], 'form' => false, 'default' => 'invited'],
    ],

    'labels' => [
        'bn' => [
            'title' => 'কর্মী',
            'singular' => 'কর্মী',
            'fields' => [
                'name' => 'নাম',
                'mobile' => 'মোবাইল নম্বর',
                'role_id' => 'ভূমিকা',
                'status' => 'অবস্থা',
            ],
            'options' => [
                'status' => ['invited' => 'আমন্ত্রণ পাঠানো', 'active' => 'চালু', 'removed' => 'বন্ধ'],
            ],
            'help' => [
                'mobile' => 'এই নম্বরে SMS-এ আমন্ত্রণ যাবে। আমন্ত্রণের পরে নম্বর বদলানো যায় না।',
                'role_id' => 'ভূমিকা ঠিক করে কর্মী কী দেখবে আর কী করতে পারবে। পরে বদলানো যায়।',
            ],
            // Hand-added messages (kept when the definition is regenerated).
            'intro' => 'আপনার দোকান বা ব্যবসায় যারা কাজ করেন তাদের যোগ করুন। প্রত্যেকে নিজের মোবাইল নম্বরে লগইন করবেন, আর ভূমিকা অনুযায়ী দেখবেন ও কাজ করবেন।',
            'filters' => ['all' => 'সবাই', 'active' => 'চালু', 'invited' => 'আমন্ত্রণ', 'removed' => 'বন্ধ'],
            'badge' => ['owner' => 'মালিক', 'expired' => 'মেয়াদ শেষ'],
            'invite' => 'কর্মী যোগ করুন',
            'invite_title' => 'নতুন কর্মীকে আমন্ত্রণ',
            'invite_intro' => 'নাম, মোবাইল নম্বর আর ভূমিকা দিন। এই নম্বরে SMS-এ আমন্ত্রণ যাবে, ৭ দিন পর্যন্ত কাজ করবে। তিনি হিসাবডালিতে লগইন করে "যোগ দিন" চাপলেই কাজ শুরু।',
            'send_invite' => 'আমন্ত্রণ পাঠান',
            'sms_preview' => 'SMS-এ যা যাবে',
            'sms_text' => 'হিসাবডালি: :business আপনাকে ":role" হিসেবে যোগ দিতে বলেছে। hisabdali.com-এ এই নম্বরে লগইন করে আমন্ত্রণটা নিন। ৭ দিন পর্যন্ত।',
            'sms_sample' => 'নমুনা: এখনো SMS যায় না, SMS যুক্ত হলে যাবে।',
            'role_can' => 'যা পারবেন: :list',
            'role_about' => ['manager' => 'মালিকের কাজ ছাড়া সব: বিক্রি, কেনা, স্টক, হিসাব, রিপোর্ট। কর্মী আর ভূমিকা শুধু দেখতে পারবেন।', 'data_entry' => 'বিক্রি, কেনা, খরচ, পার্টি আর পণ্য লিখতে পারবেন। রিপোর্ট আর টাকার হিসাব দেখবেন না।', 'viewer' => 'শুধু দেখতে পারবেন, কিছু লিখতে বা বদলাতে পারবেন না।'],
            'role_keys' => ':count / :total অনুমতি',
            'role_help_link' => 'ভূমিকা আর অনুমতি দেখুন',
            'invited' => ':name-কে আমন্ত্রণ পাঠানো হয়েছে। :days দিন পর্যন্ত কাজ করবে।',
            'resent' => ':name-কে আবার আমন্ত্রণ পাঠানো হয়েছে।',
            'resend' => 'আবার পাঠান',
            'resend_left' => 'আর :count বার পাঠানো যাবে',
            'resend_limit' => 'একটা আমন্ত্রণ :max বারের বেশি আবার পাঠানো যায় না। বাতিল করে নতুন করে পাঠান।',
            'cancel_invite' => 'আমন্ত্রণ বাতিল',
            'invite_cancelled' => ':name-এর আমন্ত্রণ বাতিল হয়েছে।',
            'stop' => 'কাজ বন্ধ করুন',
            'stop_title' => ':name-এর কাজ বন্ধ করবেন?',
            'stop_effect' => 'বন্ধ করলে তিনি এই ব্যবসা আর খুলতে পারবেন না। তিনি যা যা লিখেছেন সব থেকে যাবে। পরে চাইলে আবার আমন্ত্রণ পাঠাতে পারবেন।',
            'stop_reason' => 'কারণ (ইচ্ছা হলে)',
            'stopped' => ':name-এর কাজ বন্ধ হয়েছে।',
            'invite_again' => 'আবার আমন্ত্রণ পাঠান',
            'owner_locked' => 'মালিকের সারি আর আপনার নিজের সারি এখানে বদলানো যায় না।',
            'already_member' => 'এই নম্বর আগে থেকেই এই ব্যবসায় আছে বা আমন্ত্রণ পেয়েছে।',
            'daily_limit' => 'আজ :max জনকে আমন্ত্রণ পাঠানো হয়ে গেছে। কাল আবার পাঠাতে পারবেন।',
            'expires' => 'আমন্ত্রণ :date পর্যন্ত',
            'expired_note' => 'আমন্ত্রণের মেয়াদ শেষ। আবার পাঠান।',
            'joined' => 'যোগ দিয়েছেন :date',
            'invited_by' => 'আমন্ত্রণ দিয়েছেন :name',
            'stopped_on' => 'বন্ধ হয়েছে :date',
            'none_yet' => 'এখনো আপনি একা। প্রথম কর্মীকে আমন্ত্রণ পাঠান।',
        ],
        'en' => [
            'title' => 'Staff',
            'singular' => 'Staff member',
            'fields' => [
                'name' => 'Name',
                'mobile' => 'Mobile number',
                'role_id' => 'Role',
                'status' => 'Status',
            ],
            'options' => [
                'status' => ['invited' => 'Invited', 'active' => 'Active', 'removed' => 'Stopped'],
            ],
            'help' => [
                'mobile' => 'The invite goes to this number by SMS. The number can\'t change after the invite.',
                'role_id' => 'The role decides what this person sees and can do. You can change it later.',
            ],
            // Hand-added messages (kept when the definition is regenerated).
            'intro' => 'Add the people who work in your shop or business. Each signs in with their own mobile number and sees and does what their role allows.',
            'filters' => ['all' => 'Everyone', 'active' => 'Active', 'invited' => 'Invited', 'removed' => 'Stopped'],
            'badge' => ['owner' => 'Owner', 'expired' => 'Expired'],
            'invite' => 'Add staff',
            'invite_title' => 'Invite a staff member',
            'invite_intro' => 'Give a name, mobile number and role. An SMS invite goes to this number and works for 7 days. They start once they sign in to HisabDali and tap "Join".',
            'send_invite' => 'Send invite',
            'sms_preview' => 'The SMS will say',
            'sms_text' => 'HisabDali: :business invited you to join as ":role". Sign in at hisabdali.com with this number to take the invite. Valid 7 days.',
            'sms_sample' => 'Sample: SMS does not go out yet; it will once SMS is connected.',
            'role_can' => 'Can: :list',
            'role_about' => ['manager' => 'Everything except owner tasks: sales, purchases, stock, accounts, reports. Can only view staff and roles.', 'data_entry' => 'Records sales, purchases, expenses, parties and products. No reports or money totals.', 'viewer' => 'Can only look; can\'t record or change anything.'],
            'role_keys' => ':count of :total permissions',
            'role_help_link' => 'See roles and permissions',
            'invited' => 'Invite sent to :name. It works for :days days.',
            'resent' => 'Invite sent to :name again.',
            'resend' => 'Send again',
            'resend_left' => ':count more sends left',
            'resend_limit' => 'An invite can be sent again at most :max times. Cancel it and send a new one.',
            'cancel_invite' => 'Cancel invite',
            'invite_cancelled' => 'The invite to :name was cancelled.',
            'stop' => 'Stop access',
            'stop_title' => 'Stop :name\'s access?',
            'stop_effect' => 'They will no longer be able to open this business. Everything they entered stays. You can invite them again later.',
            'stop_reason' => 'Reason (optional)',
            'stopped' => ':name\'s access was stopped.',
            'invite_again' => 'Invite again',
            'owner_locked' => 'The owner\'s row and your own row can\'t be changed here.',
            'already_member' => 'This number is already in this business or has an invite.',
            'daily_limit' => 'You have sent :max invites today. You can send more tomorrow.',
            'expires' => 'Invite valid until :date',
            'expired_note' => 'The invite has expired. Send it again.',
            'joined' => 'Joined :date',
            'invited_by' => 'Invited by :name',
            'stopped_on' => 'Stopped :date',
            'none_yet' => 'It is just you so far. Invite your first staff member.',
        ],
    ],

    'examples' => [
        ['name' => 'করিম মিয়া', 'mobile' => '01712345678'],
        ['name' => 'সালমা আক্তার', 'mobile' => '01812345678'],
    ],
];
