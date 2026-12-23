<?php

/*
 * M38.06 The dues of drivers by age in the list of reports, and the
 * statement of one driver (module key transport.collection), read by
 * App\Modules\Reports\Support\ReportRegistry with every other module's
 * reports.php. Added by hand (batch 24).
 */

return [
    'module' => 'transport.collection',
    'reports' => [
        [
            'key' => 'transport.collection.dues',
            'label_bn' => 'চালকদের বাকি', 'label_en' => 'What drivers owe',
            'description_bn' => 'কোন চালকের কত বাকি, কত দিনের, শেষ কবে জমা দিয়েছেন।',
            'description_en' => 'What each driver owes, for how long, and when the last deposit came.',
            'kind' => 'report', 'scope' => 'business', 'group' => 'parties',
            'permission' => 'transport.collection.deposit.view', 'money_permission' => null,
            'export_permission' => 'core.report.report.export', 'formats' => ['pdf', 'xlsx', 'csv'],
            'requires_modules' => ['transport.collection'],
            'route_web' => 'panel.driver_ledger.index', 'offline' => 'none', 'sort' => 60,
        ],
        [
            // Opened from the page of a driver, not listed: its page needs one.
            'key' => 'transport.collection.driver_book',
            'label_bn' => 'চালকের খাতা', 'label_en' => 'Account of a driver',
            'description_bn' => 'একজন চালকের সব জমা, বাকি ও ছাড়, তারিখ ধরে।',
            'description_en' => 'Every due, deposit and let-off of one driver, by day.',
            'kind' => 'document', 'scope' => 'business', 'group' => 'parties',
            'permission' => 'transport.collection.deposit.view', 'money_permission' => null,
            'export_permission' => 'core.report.report.export', 'formats' => ['xlsx', 'csv'],
            'requires_modules' => ['transport.collection'],
            'route_web' => null, 'offline' => 'none', 'sort' => 61,
        ],
    ],
];
