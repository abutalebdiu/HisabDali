<?php

// M24.04 Policy pages (SRS R1 Part 5a M24.04, admin page PG-D15, menu
// "নীতিমালা ও সাহায্য"). Terms, privacy, refund and SMS policy, each in
// Bangla and English as simple Markdown, with a version number. One row per
// version: a new version starts as a draft; publishing it makes the old live
// version "superseded" (kept, never changed or deleted), because people
// agreed to that exact text.
// Generated with the hisab:crud generator (artisan was not available where
// it was built: php /tmp/w/gen.php), then hand-edited (keep when
// regenerating): one page per type on the list, "নতুন সংস্করণ" copies the
// live text and suggests the next version, only a draft is edited or
// deleted, publish in one transaction, the Markdown preview, the read
// helper for the website (Support/PolicyPages.php).

return [
    'model' => 'PolicyDocument',
    'table' => 'policy_documents',
    'route' => 'policies',
    'area' => 'admin',
    'module' => 'M24.04',
    'permission' => 'admin.content',
    'order_by' => ['doc_type' => 'asc', 'created_at' => 'desc'],

    'fields' => [
        'doc_type' => ['type' => 'select', 'required' => true, 'options' => ['terms', 'privacy', 'refund', 'sms_policy'], 'editable' => false, 'help' => true],
        // "1.0", "1.1", "2.0": higher than every earlier version of the type (BR-M24.04-02).
        'version' => ['type' => 'code', 'max' => 5, 'required' => true, 'searchable' => true, 'help' => true],
        'title_bn' => ['type' => 'text', 'max' => 120, 'required' => true, 'searchable' => true],
        'title_en' => ['type' => 'text', 'max' => 120, 'required' => true, 'searchable' => true],
        'body_bn' => ['type' => 'longtext', 'max' => 50000, 'required' => true, 'help' => true, 'list' => false],
        'body_en' => ['type' => 'longtext', 'max' => 50000, 'required' => true, 'list' => false],
        'change_summary_bn' => ['type' => 'longtext', 'max' => 500, 'help' => true, 'list' => false],
        'change_summary_en' => ['type' => 'longtext', 'max' => 500, 'list' => false],
        // Batch 49, by hand: a tick, and which lawyer saw it (its own small form on the page of a version).
        'requires_reconsent' => ['type' => 'boolean', 'default' => true, 'list' => false],
        'status' => ['type' => 'select', 'options' => ['draft', 'published', 'superseded'], 'form' => false, 'default' => 'draft'],
    ],

    'labels' => [
        'bn' => [
            'title' => 'নীতিমালা',
            'singular' => 'নীতি',
            'fields' => [
                'doc_type' => 'কোন নীতি',
                'version' => 'সংস্করণ',
                'title_bn' => 'শিরোনাম (বাংলা)',
                'title_en' => 'শিরোনাম (ইংরেজি)',
                'body_bn' => 'পূর্ণ লেখা (বাংলা)',
                'body_en' => 'পূর্ণ লেখা (ইংরেজি)',
                'change_summary_bn' => 'কী বদলেছে (বাংলা)',
                'change_summary_en' => 'কী বদলেছে (ইংরেজি)',
                'status' => 'অবস্থা',
            ],
            'options' => [
                'doc_type' => ['terms' => 'ব্যবহারের শর্ত', 'privacy' => 'গোপনীয়তা নীতি', 'refund' => 'টাকা ফেরতের নীতি', 'sms_policy' => 'SMS নীতি'],
                'status' => ['draft' => 'খসড়া', 'published' => 'চালু', 'superseded' => 'পুরনো'],
            ],
            'help' => [
                'doc_type' => 'পরে বদলানো যাবে না।',
                'version' => 'যেমন ১.০, ১.১, ২.০। আগের সব সংস্করণের চেয়ে বড় হতে হবে।',
                'body_bn' => 'সহজ Markdown: ## শিরোনাম, - তালিকা, **মোটা লেখা**, [লিংক](https://...)। ছবি, টেবিল বা HTML চলবে না।',
                'change_summary_bn' => 'প্রথম সংস্করণ ছাড়া বাকিগুলোতে লাগবে। ২-১ লাইনে লিখুন কী বদলেছে।',
            ],
        ],
        'en' => [
            'title' => 'Policies',
            'singular' => 'Policy',
            'fields' => [
                'doc_type' => 'Policy',
                'version' => 'Version',
                'title_bn' => 'Title (Bangla)',
                'title_en' => 'Title (English)',
                'body_bn' => 'Full text (Bangla)',
                'body_en' => 'Full text (English)',
                'change_summary_bn' => 'What changed (Bangla)',
                'change_summary_en' => 'What changed (English)',
                'status' => 'Status',
            ],
            'options' => [
                'doc_type' => ['terms' => 'Terms of use', 'privacy' => 'Privacy policy', 'refund' => 'Refund policy', 'sms_policy' => 'SMS policy'],
                'status' => ['draft' => 'Draft', 'published' => 'Live', 'superseded' => 'Old'],
            ],
            'help' => [
                'doc_type' => 'Cannot be changed later.',
                'version' => 'For example 1.0, 1.1, 2.0. Must be higher than every earlier version.',
                'body_bn' => 'Simple Markdown: ## heading, - list, **bold**, [link](https://...). No pictures, tables or HTML.',
                'change_summary_bn' => 'Needed for every version except the first. Say in a line or two what changed.',
            ],
        ],
    ],

    'examples' => [
        ['doc_type' => 'terms', 'version' => '1.0', 'title_bn' => 'ব্যবহারের শর্ত', 'title_en' => 'Terms of use', 'body_bn' => "## ১. সেবা\n\nহিসাবডালি ব্যক্তি ও ব্যবসার হিসাব রাখার অনলাইন সেবা। নিজের মোবাইল নম্বর দিয়ে অ্যাকাউন্ট খুলতে হবে, আর পাসওয়ার্ড নিজের কাছে গোপন রাখতে হবে।", 'body_en' => "## 1. The service\n\nHisabDali is an online service for keeping personal and business accounts. Open the account with your own mobile number and keep your password to yourself.", 'change_summary_bn' => null, 'change_summary_en' => null],
        ['doc_type' => 'privacy', 'version' => '1.0', 'title_bn' => 'গোপনীয়তা নীতি', 'title_en' => 'Privacy policy', 'body_bn' => "## ১. কী তথ্য রাখি\n\nমোবাইল নম্বর, নাম, এলাকা আর আপনি যে হিসাব লেখেন। শুধু আপনাকে সেবা দিতে রাখি, বিজ্ঞাপনের জন্য বিক্রি করি না।", 'body_en' => "## 1. What we keep\n\nYour mobile number, name, area and the accounts you record. We keep it only to serve you and never sell it for advertising.", 'change_summary_bn' => null, 'change_summary_en' => null],
    ],
];
