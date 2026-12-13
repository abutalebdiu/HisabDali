<?php

// M24.04 Help articles (admin page PG-D15, tab "সাহায্য"; public help
// centre PG-P04). Short how-to articles in Bangla and English, grouped by
// topic, in the order of "sort". Only published articles show on the site.
// Generated with the hisab:crud generator (artisan was not available where
// it was built: php /tmp/w/gen.php), then hand-edited (keep when
// regenerating): topic tabs on the list, publish and back-to-draft, the
// Markdown preview, the read helper for the website
// (Support/HelpArticles.php).

return [
    'model' => 'HelpArticle',
    'table' => 'help_articles',
    'route' => 'help_articles',
    'area' => 'admin',
    'module' => 'M24.04',
    'permission' => 'admin.content',
    'order_by' => ['category' => 'asc', 'sort' => 'asc'],

    'fields' => [
        'category' => ['type' => 'select', 'required' => true, 'options' => ['getting_started', 'sales', 'stock', 'agri', 'account', 'billing'], 'default' => 'getting_started'],
        'title_bn' => ['type' => 'text', 'max' => 120, 'required' => true, 'searchable' => true],
        'title_en' => ['type' => 'text', 'max' => 120, 'required' => true, 'searchable' => true],
        'body_bn' => ['type' => 'longtext', 'max' => 20000, 'required' => true, 'help' => true, 'searchable' => true, 'list' => false],
        'body_en' => ['type' => 'longtext', 'max' => 20000, 'required' => true, 'list' => false],
        'sort' => ['type' => 'integer', 'min' => 0, 'max' => 32767, 'required' => true, 'default' => 0],
        'status' => ['type' => 'select', 'required' => true, 'options' => ['draft', 'published'], 'default' => 'draft', 'help' => true],
    ],

    'labels' => [
        'bn' => [
            'title' => 'সাহায্যের লেখা',
            'singular' => 'সাহায্যের লেখা',
            'fields' => [
                'category' => 'বিষয়',
                'title_bn' => 'শিরোনাম (বাংলা)',
                'title_en' => 'শিরোনাম (ইংরেজি)',
                'body_bn' => 'লেখা (বাংলা)',
                'body_en' => 'লেখা (ইংরেজি)',
                'sort' => 'ক্রম',
                'status' => 'অবস্থা',
            ],
            'options' => [
                'category' => ['getting_started' => 'শুরু করা', 'sales' => 'বেচা-কেনা ও বাকি', 'stock' => 'স্টক', 'agri' => 'কৃষি', 'account' => 'অ্যাকাউন্ট ও নিরাপত্তা', 'billing' => 'দাম ও টাকা দেওয়া'],
                'status' => ['draft' => 'খসড়া', 'published' => 'চালু'],
            ],
            'help' => [
                'body_bn' => 'সহজ Markdown: ## শিরোনাম, - তালিকা, **মোটা লেখা**, [লিংক](https://...)। ছবি, টেবিল বা HTML চলবে না।',
                'status' => 'শুধু চালু লেখা ওয়েবসাইটের সাহায্য পাতায় দেখাবে।',
            ],
        ],
        'en' => [
            'title' => 'Help articles',
            'singular' => 'Help article',
            'fields' => [
                'category' => 'Topic',
                'title_bn' => 'Title (Bangla)',
                'title_en' => 'Title (English)',
                'body_bn' => 'Text (Bangla)',
                'body_en' => 'Text (English)',
                'sort' => 'Sort order',
                'status' => 'Status',
            ],
            'options' => [
                'category' => ['getting_started' => 'Getting started', 'sales' => 'Sales, purchases and dues', 'stock' => 'Stock', 'agri' => 'Farming', 'account' => 'Account and security', 'billing' => 'Pricing and payment'],
                'status' => ['draft' => 'Draft', 'published' => 'Live'],
            ],
            'help' => [
                'body_bn' => 'Simple Markdown: ## heading, - list, **bold**, [link](https://...). No pictures, tables or HTML.',
                'status' => 'Only live articles show on the website\'s help page.',
            ],
        ],
    ],

    'examples' => [
        ['category' => 'getting_started', 'title_bn' => 'অ্যাকাউন্ট খোলা', 'title_en' => 'Creating an account', 'body_bn' => 'মোবাইল নম্বর দিন, SMS-এ আসা ৬ অঙ্কের OTP দিয়ে যাচাই করুন, তারপর পাসওয়ার্ড দিন।', 'body_en' => 'Enter your mobile number, confirm it with the 6-digit OTP sent by SMS, then set a password.', 'sort' => 10, 'status' => 'published'],
        ['category' => 'billing', 'title_bn' => 'SMS প্যাক কেনা', 'title_en' => 'Buying SMS packs', 'body_bn' => 'বাকির তাগাদা আর জানানোর SMS পাঠাতে হিসাবডালি থেকে SMS প্যাক কিনুন। মেয়াদ ১ বছর।', 'body_en' => 'Buy an SMS pack from HisabDali to send dues reminders and notices. Packs last one year.', 'sort' => 30, 'status' => 'draft'],
    ],
];
