<?php

// M01.07 In-app help articles and tour steps (SRS R1 Part 5a M01.07, admin
// page PG-D16 tab "Help articles"; Part 1 §5.3 "help_articles" with the
// Part 5a additions). One row per article or tour step, written for one app
// or web page (screen_key PG-A.. / PG-W..), in Bangla and English, published
// by content admins without a release. Every publish, unpublish or edit of a
// published article raises the platform counter help.version (FR-M01.07-02).
// Generated with the hisab:crud generator (artisan was not available where it
// was built: php /tmp/w/gen.php), then hand-edited (keep when regenerating):
// the table is the existing help_articles of the Policies module (M24.04
// website help centre), extended by this module's migration instead of a new
// table; publish / unpublish buttons instead of a status field on the form;
// the key is locked once published; tour-step lengths; allowed markup
// (BR-M01.07-02); video hosts; version check (FR-ID-05); votes and helpful %.

return [
    'model' => 'AppHelpArticle',
    'table' => 'help_articles',
    'route' => 'app_help',
    'area' => 'admin',
    'module' => 'M01.07',
    'permission' => 'admin.content',
    'menu' => false,
    'order_by' => ['screen_key' => 'asc', 'sort' => 'asc'],

    'fields' => [
        'key' => ['type' => 'code', 'max' => 60, 'required' => true, 'unique' => true, 'searchable' => true, 'help' => true],
        'kind' => ['type' => 'select', 'required' => true, 'options' => ['article', 'tour_step'], 'default' => 'article', 'help' => true],
        'screen_key' => ['type' => 'code', 'max' => 10, 'required' => true, 'searchable' => true, 'help' => true],
        'module_key' => ['type' => 'code', 'max' => 60, 'help' => true, 'list' => false],
        'title_bn' => ['type' => 'text', 'max' => 120, 'required' => true, 'searchable' => true],
        'title_en' => ['type' => 'text', 'max' => 120, 'required' => true, 'searchable' => true, 'list' => false],
        'body_bn' => ['type' => 'longtext', 'max' => 10000, 'required' => true, 'help' => true, 'list' => false],
        'body_en' => ['type' => 'longtext', 'max' => 10000, 'required' => true, 'list' => false],
        'video_url' => ['type' => 'text', 'max' => 500, 'help' => true, 'list' => false],
        'video_seconds' => ['type' => 'integer', 'min' => 5, 'max' => 600, 'list' => false],
        'tour_key' => ['type' => 'code', 'max' => 40, 'help' => true, 'list' => false],
        'anchor_key' => ['type' => 'code', 'max' => 60, 'help' => true, 'list' => false],
        'min_app_build' => ['type' => 'integer', 'min' => 1, 'max' => 999999, 'help' => true, 'list' => false],
        'sort' => ['type' => 'integer', 'min' => 0, 'max' => 999, 'required' => true, 'default' => 100],
        'status' => ['type' => 'select', 'required' => true, 'options' => ['draft', 'published'], 'default' => 'draft', 'form' => false],
    ],

    'labels' => [
        'bn' => [
            'title' => 'অ্যাপের সাহায্য',
            'singular' => 'সাহায্যের লেখা',
            'fields' => [
                'key' => 'কী',
                'kind' => 'ধরন',
                'screen_key' => 'পাতা',
                'module_key' => 'মডিউল',
                'title_bn' => 'শিরোনাম (বাংলা)',
                'title_en' => 'শিরোনাম (ইংরেজি)',
                'body_bn' => 'লেখা (বাংলা)',
                'body_en' => 'লেখা (ইংরেজি)',
                'video_url' => 'ভিডিওর লিংক',
                'video_seconds' => 'ভিডিওর দৈর্ঘ্য (সেকেন্ড)',
                'tour_key' => 'পরিচিতির নাম',
                'anchor_key' => 'কোথায় দেখাবে',
                'min_app_build' => 'সর্বনিম্ন app build',
                'sort' => 'ক্রম',
                'status' => 'অবস্থা',
            ],
            'options' => [
                'kind' => ['article' => 'সাহায্যের লেখা', 'tour_step' => 'পরিচিতির ধাপ'],
                'status' => ['draft' => 'খসড়া', 'published' => 'প্রকাশিত'],
            ],
            'help' => [
                'key' => 'ছোট হাতের ইংরেজি, যেমন sale.credit_or_part। প্রকাশের পর বদলানো যায় না।',
                'kind' => 'পাতার "?"-এ দেখানোর লেখা, নাকি শুরুর পরিচিতির একটি ধাপ।',
                'screen_key' => 'যে পাতার জন্য লেখা, যেমন PG-A39। অ্যাডমিন পাতা (PG-D) চলবে না।',
                'module_key' => 'খালি রাখলে সব ব্যবসায় দেখাবে। মডিউল দিলে সেটা বন্ধ থাকলে লুকানো থাকবে।',
                'body_bn' => 'সহজ লেখা: ## শিরোনাম, - তালিকা, **মোটা লেখা**, অনুমোদিত লিংক। HTML, ছবি, টেবিল চলবে না।',
                'video_url' => 'https:// দিয়ে শুরু, অনুমোদিত সাইটের লিংক। ভিডিও শুধু ইন্টারনেটে চলে।',
                'tour_key' => 'পরিচিতির ধাপের জন্য, যেমন first_run।',
                'anchor_key' => 'অ্যাপের কোন বোতামের ওপর দেখাবে, যেমন home.quick_entry_fab।',
                'min_app_build' => 'খালি রাখলে সব build-এ দেখাবে।',
            ],
        ],
        'en' => [
            'title' => 'In-app help',
            'singular' => 'Help article',
            'fields' => [
                'key' => 'Key',
                'kind' => 'Kind',
                'screen_key' => 'Page',
                'module_key' => 'Module',
                'title_bn' => 'Title (Bangla)',
                'title_en' => 'Title (English)',
                'body_bn' => 'Text (Bangla)',
                'body_en' => 'Text (English)',
                'video_url' => 'Video link',
                'video_seconds' => 'Video length (seconds)',
                'tour_key' => 'Tour',
                'anchor_key' => 'Points at',
                'min_app_build' => 'Minimum app build',
                'sort' => 'Order',
                'status' => 'Status',
            ],
            'options' => [
                'kind' => ['article' => 'Help article', 'tour_step' => 'Tour step'],
                'status' => ['draft' => 'Draft', 'published' => 'Published'],
            ],
            'help' => [
                'key' => 'Lower-case English, for example sale.credit_or_part. Cannot change once published.',
                'kind' => 'A text for the page\'s "?", or one step of the welcome tour.',
                'screen_key' => 'The page it is written for, for example PG-A39. Admin pages (PG-D) are not allowed.',
                'module_key' => 'Leave empty to show it in every business. With a module, it is hidden where that module is off.',
                'body_bn' => 'Simple text: ## heading, - list, **bold**, allowed links. No HTML, pictures or tables.',
                'video_url' => 'Starts with https:// on an allowed site. Videos play only with internet.',
                'tour_key' => 'For a tour step, for example first_run.',
                'anchor_key' => 'Which button of the app it points at, for example home.quick_entry_fab.',
                'min_app_build' => 'Leave empty for every build.',
            ],
        ],
    ],

    'examples' => [
        ['key' => 'sale.credit_or_part', 'kind' => 'article', 'screen_key' => 'PG-A39', 'module_key' => 'core.sales', 'title_bn' => 'বাকিতে বা আংশিক টাকায় বিক্রি', 'title_en' => 'Selling on credit or part payment', 'body_bn' => "## কখন ব্যবহার করবেন\n- ক্রেতা পুরো টাকা না দিলে পাওয়া টাকার ঘরে যা দিলেন তা লিখুন।", 'body_en' => "## When to use it\n- If the buyer does not pay in full, type what they paid.", 'video_url' => null, 'video_seconds' => null, 'tour_key' => null, 'anchor_key' => null, 'min_app_build' => null, 'sort' => 20, 'status' => 'draft'],
        ['key' => 'tour.first_run.10', 'kind' => 'tour_step', 'screen_key' => 'PG-A13', 'module_key' => null, 'title_bn' => 'নতুন এন্ট্রি', 'title_en' => 'New entry', 'body_bn' => 'বিক্রি, কেনা, খরচ বা কাজ লিখতে এই + বোতাম চাপুন', 'body_en' => 'Tap this + button to record a sale, purchase, expense or work', 'video_url' => null, 'video_seconds' => null, 'tour_key' => 'first_run', 'anchor_key' => 'home.quick_entry_fab', 'min_app_build' => null, 'sort' => 10, 'status' => 'draft'],
    ],
];
